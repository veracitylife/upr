<?php
declare(strict_types=1);

/**
 * test-p5-api.php - drive api/station.php end to end for one account.
 *
 *   php tools/test-p5-api.php <account>
 *
 * Loads the real API in-process with a pre-set session and POST body, so the
 * CSRF check, the account resolution and the root helpers are all exercised
 * exactly as they are in cPanel. Creates a station, reads it back, removes it.
 * The account must not already have a station.
 */

$acct = (string) ($argv[1] ?? '');
if ($acct === '' || !preg_match('/^[a-z0-9_-]{1,32}$/i', $acct)) {
    fwrite(STDERR, "usage: test-p5-api.php <account>\n");
    exit(2);
}

$PLUGIN = '/usr/local/cpanel/base/frontend/jupiter/uprpanel';
$fail   = 0;

function check(bool $ok, string $what, string $detail = ''): void
{
    global $fail;
    if (!$ok) {
        $fail++;
    }
    echo ($ok ? '  PASS  ' : '  FAIL  ') . $what . ($detail !== '' ? '  [' . $detail . ']' : '') . "\n";
}

/**
 * Call the API. Returns [decoded, raw].
 * The API exits after answering, so each call runs in a child process.
 */
function api(string $acct, array $post, string $method = 'POST'): array
{
    global $PLUGIN;
    $code = <<<'PHP'
$acct = $argv[1];
$post = json_decode($argv[2], true) ?: [];
@session_name('uprpanel');
@session_start();
$_SESSION['upr_csrf'] = 'test-token';
$_SERVER['REQUEST_METHOD'] = $argv[3];
$_SERVER['REMOTE_USER']    = $acct;
$_SERVER['SCRIPT_NAME']    = '/frontend/jupiter/uprpanel/api/station.php';
$_SERVER['HTTP_HOST']      = 'panel.test';
$_SERVER['HTTP_X_CSRF']    = 'test-token';
$_POST = $post;
$_GET  = [];
require $argv[4] . '/api/station.php';
PHP;
    $tmp = tempnam(sys_get_temp_dir(), 'p5');
    file_put_contents($tmp, "<?php\n" . $code);
    $cmd = sprintf(
        '%s -d error_reporting=E_ALL -d display_errors=1 %s %s %s %s %s 2>&1',
        escapeshellarg(PHP_BINARY),
        escapeshellarg($tmp),
        escapeshellarg($acct),
        escapeshellarg(json_encode($post)),
        escapeshellarg($method),
        escapeshellarg($PLUGIN)
    );
    $raw = (string) shell_exec($cmd);
    @unlink($tmp);

    return [json_decode(trim($raw), true), trim($raw)];
}

echo "P5 API test for {$acct}\n\n";

[$j, $raw] = api($acct, [], 'GET');
check(is_array($j) && ($j['error'] ?? '') === 'Unknown action.', 'API answers JSON for a bare call', $raw);

[$j, $raw] = api($acct, ['action' => 'status']);
check(is_array($j) && ($j['ok'] ?? false) === true, 'status returns ok', $raw);
check(isset($j['selfservice']['enabled']), 'status reports the self-service policy');
check(array_key_exists('blocker', $j) && ($j['blocker'] ?? '') === '', 'this account may create a station', (string) ($j['blocker'] ?? ''));

[$j, $raw] = api($acct, ['action' => 'create-station', 'engine' => 'icecast']);
$created = is_array($j) && ($j['ok'] ?? false) === true && !empty($j['station']['port']);
check($created, 'create-station builds the station', $raw);

if ($created) {
    check((string) ($j['station']['account'] ?? '') === $acct, 'the record belongs to the account');
    check((string) ($j['station']['engine'] ?? '') === 'icecast', 'the record names Icecast');
    check((int) ($j['station']['port'] ?? 0) > 0, 'the record has a port');
}

[$j, $raw] = api($acct, ['action' => 'create-station', 'engine' => 'icecast']);
check(is_array($j) && ($j['error'] ?? '') !== '', 'a second create is refused', $raw);

[$j, $raw] = api($acct, ['action' => 'remove-station', 'purge' => true]);
check(is_array($j) && ($j['ok'] ?? false) === true, 'remove-station cleans up', $raw);

[$j, $raw] = api($acct, ['action' => 'status']);
check(is_array($j) && array_key_exists('station', $j) && $j['station'] === null, 'the station is gone', $raw);

echo "\n" . ($fail === 0 ? 'ALL CHECKS PASSED' : $fail . ' CHECK(S) FAILED') . "\n";
exit($fail === 0 ? 0 : 1);
