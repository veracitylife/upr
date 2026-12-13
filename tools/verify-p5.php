<?php
declare(strict_types=1);

/**
 * verify-p5.php - engine chooser and self-service creation.
 *
 *   php tools/verify-p5.php            run every check
 *   php tools/verify-p5.php --acct X   only the page render for one account
 *
 * Renders station.php as three different kinds of account and asserts the
 * right branch appears with no PHP notices, then checks the API bootstrap.
 * Run as root on the server.
 */

$PLUGIN = '/usr/local/cpanel/base/frontend/jupiter/dprpanel';
$PHP    = PHP_BINARY;
$only   = '';
for ($i = 1; $i < $argc; $i++) {
    if ($argv[$i] === '--acct') {
        $only = (string) ($argv[++$i] ?? '');
    }
}

$fail = 0;
function line(string $s): void
{
    fwrite(STDOUT, $s . "\n");
}
function check(bool $ok, string $what, string $detail = ''): void
{
    global $fail;
    if (!$ok) {
        $fail++;
    }
    line(($ok ? '  PASS  ' : '  FAIL  ') . $what . ($detail !== '' ? '  [' . $detail . ']' : ''));
}

/** Render one page as an account and return [html, errors]. */
function render(string $page, string $acct): array
{
    global $PHP, $PLUGIN;
    $cmd = sprintf(
        'cd %s && REMOTE_USER=%s REQUEST_METHOD=GET %s -d error_reporting=E_ALL -d display_errors=1 %s 2>&1',
        escapeshellarg($PLUGIN),
        escapeshellarg($acct),
        escapeshellarg($PHP),
        escapeshellarg($PLUGIN . '/' . $page)
    );
    $out = (string) shell_exec($cmd);
    $errs = [];
    foreach (['Fatal error', 'Parse error', 'Warning:', 'Notice:', 'Deprecated:', 'Uncaught'] as $needle) {
        if (str_contains($out, $needle)) {
            $errs[] = $needle;
        }
    }

    return [$out, $errs];
}

/** First real cPanel account with no radio of any kind. */
function stationless_account(): string
{
    foreach (glob('/home/*', GLOB_ONLYDIR) ?: [] as $d) {
        $a = basename($d);
        if (strlen($a) < 2 || $a[0] === '.' || $a === 'virtfs') { continue; }
        if (is_dir($d . '/radio')) { continue; }
        if (posix_getpwnam($a) === false) { continue; }
        return $a;
    }
    return '';
}

$noStation = stationless_account();

line('Disruptarian Radio - P5 verification');
line('');

/* ---------------------------------------------------------------- page render */
$cases = [
    // account           branch         must contain
    ['utahpradio', 'SHOUTcast radio', 'Your station runs on SHOUTcast'],
    ['drtest2',    'Icecast station', 'Your station'],
    [$noStation,   'no station',      'Choose your engine'],
];
if ($only !== '') {
    $cases = array_values(array_filter($cases, static fn($c) => $c[0] === $only));
}

line('1. station.php renders the right branch for each account');
foreach ($cases as [$acct, $label, $needle]) {
    [$html, $errs] = render('station.php', $acct);
    $ok = $errs === [] && str_contains($html, $needle);
    check($ok, "{$acct} ({$label})", implode(',', $errs) . ($ok ? '' : ' missing: ' . $needle));
}

/* ------------------------------------------------------------- create button */
line('');
line('2. the create path is offered only where it should be');
[$html] = render('station.php', $noStation);
check(str_contains($html, 'Create my Icecast station'), 'a stationless account sees the create button');
check(str_contains($html, 'station.php'), 'the page points at the station API');
[$html] = render('station.php', 'utahpradio');
check(!str_contains($html, 'Create my Icecast station'), 'a SHOUTcast account is not offered a second station');
[$html] = render('station.php', 'drtest2');
check(!str_contains($html, 'Create my Icecast station'), 'an existing Icecast account is not offered another');

/* -------------------------------------------------------------------- API boot */
line('');
line('3. api/station.php boots and resolves the account');
$cmd = sprintf(
    'cd %s && REMOTE_USER=drtest2 REQUEST_METHOD=GET %s -d error_reporting=E_ALL -d display_errors=1 %s 2>&1',
    escapeshellarg($PLUGIN . '/api'),
    escapeshellarg($PHP),
    escapeshellarg($PLUGIN . '/api/station.php')
);
$out = (string) shell_exec($cmd);
$j   = json_decode(trim($out), true);
check(is_array($j) && isset($j['error']), 'the API answers JSON, not a crash', substr(trim($out), 0, 90));
check(is_array($j) && str_contains((string) $j['error'], 'Unknown action'), 'a bare request is refused as an unknown action');

/* ------------------------------------------------------------------- page sweep */
line('');
line('4. every panel page still renders on both engines');
foreach (['utahpradio', 'drtest2'] as $acct) {
    $bad = [];
    foreach (glob($PLUGIN . '/*.php') as $f) {
        $name = basename($f);
        if ($name === 'index.php') {
            continue;   // a redirect, no body by design
        }
        [$html, $errs] = render($name, $acct);
        if ($errs !== [] || $html === '') {
            $bad[] = $name . '(' . implode(',', $errs) . ')';
        }
    }
    check($bad === [], "all pages render for {$acct}", implode(' ', $bad));
}

line('');
line($fail === 0 ? 'ALL CHECKS PASSED' : $fail . ' CHECK(S) FAILED');
exit($fail === 0 ? 0 : 1);
