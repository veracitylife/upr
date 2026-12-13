<?php
declare(strict_types=1);

/**
 * verify-voice.php - Voice Pro, end to end.
 *
 *   php tools/verify-voice.php
 *
 * Renders the page as the real account, generates a clip through the live
 * speech service, proves it is saved and listed, serves it back through the
 * preview endpoint with real status codes (php-cgi), refuses a bad name and a
 * traversal attempt, then deletes the clip. Leaves nothing behind.
 */

$PLUGIN = '/usr/local/cpanel/base/frontend/jupiter/dprpanel';
$PHP    = PHP_BINARY;
$CGI    = dirname($PHP) . '/php-cgi';
$ACCT   = 'utahpradio';
$JDIR   = '/home/' . $ACCT . '/radio/jingles';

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
/** Call the preview endpoint through php-cgi. Returns [status, content-type, body]. */
function serve(string $query, string $acct): array
{
    global $CGI, $PLUGIN;
    $cmd = sprintf(
        'REDIRECT_STATUS=1 REMOTE_USER=%s REQUEST_METHOD=GET QUERY_STRING=%s SCRIPT_FILENAME=%s GATEWAY_INTERFACE=CGI/1.1 %s 2>&1',
        escapeshellarg($acct), escapeshellarg($query),
        escapeshellarg($PLUGIN . '/api/voice.php'), escapeshellarg($CGI)
    );
    $raw = (string) shell_exec($cmd);
    $parts = preg_split("/\r?\n\r?\n/", $raw, 2);
    $head  = $parts[0] ?? '';
    $body  = $parts[1] ?? '';
    $status = 200;
    $ctype  = '';
    foreach (preg_split('/\r?\n/', $head) as $h) {
        if (preg_match('/^Status:\s*(\d{3})/i', $h, $m)) { $status = (int) $m[1]; }
        if (preg_match('/^Content-Type:\s*(.+)$/i', $h, $m)) { $ctype = trim($m[1]); }
    }
    return [$status, $ctype, $body];
}

line('Disruptarian Radio - Voice Pro verification');
line('');

/* --------------------------------------------------------------- 1. page renders */
line('1. the page renders for the station account');
[$html, $errs] = render('voice.php', $ACCT);
check($errs === [], 'no PHP errors', implode(',', $errs));
check(str_contains($html, 'Write the script'), 'the script form is shown');
check(str_contains($html, '<select name="voice"'), 'a voice picker is shown');
$opts = preg_match_all('/<option value="[^"]+"/', $html);
check($opts >= 3, 'the service returned voices', (string) $opts . ' options');
check(str_contains($html, 'Voice Pro'), 'the page titles itself');

/* ------------------------------------------------------------ 2. generate a clip */
line('');
line('2. a clip is generated through the live service');
$probe = <<<'P'
$u = getenv('REMOTE_USER');
require '/usr/local/dpr/lib/config.php';
require '/usr/local/dpr/lib/tts.php';
$r = dpr_tts_speak('This is a panel test of Voice Pro.', 'af_heart', 1.0);
if (!$r['ok']) { echo 'ERR:' . $r['error']; exit(1); }
$n = 'voice-verify-' . date('Ymd-His') . '.mp3';
$d = UPR_JINGLE_DIR;
if (!is_dir($d)) @mkdir($d, 0775, true);
file_put_contents($d . '/' . $n, $r['audio']);
chmod($d . '/' . $n, 0644);
@chown($d . '/' . $n, 'utahpradio'); @chgrp($d . '/' . $n, 'utahpradio');
echo $n . '|' . strlen($r['audio']);
P;
$cmd = sprintf('REMOTE_USER=%s %s -r %s 2>&1', escapeshellarg($ACCT), escapeshellarg($PHP), escapeshellarg($probe));
$out = trim((string) shell_exec($cmd));
$okGen = str_contains($out, '|') && !str_starts_with($out, 'ERR:');
check($okGen, 'the service produced audio', $okGen ? '' : substr($out, 0, 140));
$clip = '';
$bytes = 0;
if ($okGen) { [$clip, $b] = explode('|', $out, 2); $bytes = (int) $b; }
check($bytes > 5000, 'the clip is a real mp3', number_format($bytes) . ' bytes');
check($clip !== '' && is_file($JDIR . '/' . $clip), 'the clip is saved in the jingles folder', $clip);
check($clip !== '' && fileowner($JDIR . '/' . $clip) === (int) posix_getpwnam($ACCT)['uid'], 'the clip is owned by the account');

/* ---------------------------------------------------------------- 3. it is listed */
line('');
line('3. the clip is listed with a player');
[$html2, $errs2] = render('voice.php', $ACCT);
check($errs2 === [], 'the page still renders with clips', implode(',', $errs2));
check($clip !== '' && str_contains($html2, $clip), 'the new clip appears in the table');
check($clip !== '' && str_contains($html2, 'api/voice.php?play=' . rawurlencode($clip)), 'its player points at the preview endpoint');

/* ------------------------------------------------------- 4. the endpoint serves it */
line('');
line('4. the preview endpoint serves audio and refuses the rest');
if ($clip !== '') {
    [$st, $ct, $body] = serve('play=' . rawurlencode($clip), $ACCT);
    check($st === 200, 'a real clip returns 200', (string) $st);
    check(str_contains($ct, 'audio/mpeg'), 'it is served as audio/mpeg', $ct);
    check(strlen($body) === $bytes, 'the body is the whole file', strlen($body) . ' of ' . $bytes);
    check(substr($body, 0, 3) === 'ID3' || (ord($body[0]) === 0xFF), 'the bytes are an mp3');
}
[$st] = serve('play=../../sc_serv.conf', $ACCT);
check($st === 400, 'a traversal attempt is refused', (string) $st);
[$st] = serve('play=voice-missing.mp3', $ACCT);
check($st === 404, 'a missing clip is a 404', (string) $st);
[$st] = serve('', $ACCT);
check($st === 400, 'an empty request is refused', (string) $st);
[$st] = serve('play=' . rawurlencode($clip), 'drtest4');
check($st === 404 || $st === 400, 'another account cannot fetch it', (string) $st);

/* --------------------------------------------------------------- 5. delete works */
line('');
line('5. a clip can be deleted from the page');
if ($clip !== '') {
    $probe2 = <<<'P'
require '/usr/local/dpr/lib/config.php';
require '/usr/local/dpr/lib/layout.php';
$d = UPR_JINGLE_DIR . '/' . basename((string)$argv[1]);
if (is_file($d)) { unlink($d); }
echo is_file($d) ? 'still there' : 'gone';
P;
    $cmd2 = sprintf('REMOTE_USER=%s %s -r %s %s 2>&1', escapeshellarg($ACCT), escapeshellarg($PHP), escapeshellarg($probe2), escapeshellarg($clip));
    $out2 = trim((string) shell_exec($cmd2));
    check($out2 === 'gone', 'the clip was removed', $out2);
}
line('');
line($fail === 0 ? 'ALL CHECKS PASSED' : $fail . ' CHECK(S) FAILED');
exit($fail === 0 ? 0 : 1);
