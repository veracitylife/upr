<?php
declare(strict_types=1);

/**
 * verify-p8.php - live DJ harbor.
 *
 *   php tools/verify-p8.php          panel wiring and port checks
 *   php tools/verify-p8.php --live   also push a test source through the harbor
 *
 * Proves that an Icecast station has a harbor port that is really listening,
 * that the panel shows a DJ how to connect to it, that a live source takes the
 * stream over, and that the AutoDJ comes back when the source leaves.
 */

$PLUGIN = '/usr/local/cpanel/base/frontend/jupiter/dprpanel';
$PHP    = PHP_BINARY;
$ACCT   = 'test1';
$SACCT  = 'utahpradio';
$live   = in_array('--live', $argv, true);

$fail = 0;
function line(string $s): void { fwrite(STDOUT, $s . "\n"); }
function check(bool $ok, string $what, string $detail = ''): void
{
    global $fail;
    if (!$ok) { $fail++; }
    line(($ok ? '  PASS  ' : '  FAIL  ') . $what . ($detail !== '' ? '  [' . $detail . ']' : ''));
}
function render(string $page, string $acct): array
{
    global $PHP, $PLUGIN;
    $cmd = sprintf(
        'cd %s && REMOTE_USER=%s REQUEST_METHOD=GET %s -d error_reporting=E_ALL -d display_errors=1 %s 2>&1',
        escapeshellarg($PLUGIN), escapeshellarg($acct), escapeshellarg($PHP),
        escapeshellarg($PLUGIN . '/' . $page)
    );
    $out  = (string) shell_exec($cmd);
    $errs = [];
    foreach (['Fatal error','Parse error','Warning:','Notice:','Deprecated:','Uncaught'] as $n) {
        if (str_contains($out, $n)) { $errs[] = $n; }
    }
    return [$out, $errs];
}
function listening(int $port): bool
{
    $s = @fsockopen('127.0.0.1', $port, $e, $m, 0.5);
    if ($s !== false) { fclose($s); return true; }
    return false;
}

line('Disruptarian Radio - live DJ harbor verification');
line('');

/* ------------------------------------------------------------------ settings */
$settingsFile = '/var/lib/dradio/' . $ACCT . '/autodj/autodj.json';
$s = is_readable($settingsFile) ? json_decode((string) file_get_contents($settingsFile), true) : [];
line('1. the station has a harbor port and password');
check(is_array($s), 'the AutoDJ settings exist', $settingsFile);
$port = (int) ($s['harbor_port'] ?? 0);
$pass = (string) ($s['live_pass'] ?? '');
check($port > 0, 'a harbor port is allocated', (string) $port);
check((bool) preg_match('/^[a-f0-9]{16,64}$/', $pass), 'a live password is set');

/* --------------------------------------------------------------- port is open */
line('');
line('2. the harbor is really listening');
check($port > 0 && listening($port), 'the port accepts connections', (string) $port);

/* ---------------------------------------------------------------- generated script */
line('');
line('3. the generated script routes the harbor ahead of the AutoDJ');
$liq = (string) @file_get_contents('/var/lib/dradio/' . $ACCT . '/autodj/autodj.liq');
check(str_contains($liq, 'input.harbor'), 'the script declares a harbor');
check(str_contains($liq, 'port=' . $port . ','), 'it uses the allocated port');
check((bool) preg_match('/fallback\(track_sensitive=false, \[live, radio\]\)/', $liq), 'live wins over the AutoDJ in the fallback');

/* ------------------------------------------------------------- panel wiring */
line('');
line('4. the panel tells a DJ how to connect');
[$ice, $e1] = render('djs.php', $ACCT);
check($e1 === [], 'the Icecast page has no errors', implode(',', $e1));
check(str_contains($ice, 'Icecast source'), 'it names an Icecast encoder');
check(str_contains($ice, '<code>/live</code>'), 'it shows the mount');
check($port > 0 && str_contains($ice, '<td>' . $port . '</td>'), 'it shows the harbor port');
check($pass !== '' && str_contains($ice, $pass), 'it shows the live password');
[$sc, $e2] = render('djs.php', $SACCT);
check($e2 === [], 'the SHOUTcast page has no errors', implode(',', $e2));
check(str_contains($sc, 'SHOUTcast source'), 'a SHOUTcast station still shows its own details');
check(!str_contains($sc, 'Icecast source'), 'it does not show harbor details it does not have');

/* ------------------------------------------------------------------ live push */
if ($live) {
    line('');
    line('5. a live source takes over, and the AutoDJ returns');
    // The switchover is written to the Liquidsoap log, so read the log rather
    // than the title: a live harbor source has no track title of its own.
    $log = static function () use ($ACCT): string {
        return (string) shell_exec('docker logs --since 3m dradio-autodj-' . escapeshellarg($ACCT) . ' 2>&1');
    };
    $mark = $log();
    $ff = sprintf(
        'timeout 14 ffmpeg -nostdin -re -f lavfi -i %s -ac 2 -c:a libmp3lame -b:a 128k '
        . '-content_type audio/mpeg -f mp3 %s >/tmp/p8-live.log 2>&1 &',
        escapeshellarg('sine=frequency=440:sample_rate=44100'),
        escapeshellarg('icecast://source:' . $pass . '@127.0.0.1:' . $port . '/live')
    );
    shell_exec($ff);
    sleep(9);
    $mid = $log();
    $took = str_contains($mid, 'Switch to input.harbor');
    check($took, 'the live source took the stream over');
    check(str_contains($mid, 'Decoding'), 'the harbor decoded the live source');
    // The harbor drains its buffer before it releases the stream, so poll for
    // the switch back rather than assuming one fixed delay.
    $back = false;
    for ($i = 0; $i < 10; $i++) {
        sleep(3);
        $after = $log();
        if (preg_match('/Switch to (?!input\.harbor)/', substr($after, strlen($mid))) === 1) {
            $back = true;
            break;
        }
    }
    check($back, 'the AutoDJ came back after the source left');
}

line('');
line($fail === 0 ? 'ALL CHECKS PASSED' : $fail . ' CHECK(S) FAILED');
exit($fail === 0 ? 0 : 1);
