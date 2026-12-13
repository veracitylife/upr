<?php
declare(strict_types=1);

/**
 * P3 verification harness.
 *
 *   php verify-p3.php status <account> [--legacy]
 *   php verify-p3.php pages  <account>
 *
 * --legacy hides the engine layer, forcing the old SHOUTcast-only code, so
 * the two runs can be compared line by line.
 */

$mode   = $argv[1] ?? 'status';
$acct   = $argv[2] ?? 'utahpradio';
$legacy = in_array('--legacy', $argv, true);

define('UPR_ACCOUNT', $acct);
if ($legacy) {
    define('UPR_ENGINE_DIR', '/nonexistent-engine');
}
$_SERVER['REMOTE_USER']    = $acct;
$_SERVER['REQUEST_METHOD'] = 'GET';

require '/usr/local/dpr/lib/config.php';

if ($mode === 'status') {
    printf("== %s  legacy=%s ==\n", $acct, $legacy ? 'yes' : 'no');
    printf("engine=%s port=%d mount=%s url=%s\n", UPR_ENGINE, UPR_DNAS_PORT, UPR_STREAM_MOUNT, UPR_PUBLIC_URL);

    $t0 = microtime(true);
    $s  = upr_status();
    printf("status %dms: %s\n", (int) round((microtime(true) - $t0) * 1000), json_encode($s));

    $t0 = microtime(true);
    $h  = upr_history(3);
    printf("history %dms: %s\n", (int) round((microtime(true) - $t0) * 1000), json_encode($h));

    printf("active dnas=%s autodj=%s\n",
        var_export(upr_active(UPR_SVC_DNAS), true),
        var_export(upr_active(UPR_SVC_AUTODJ), true));
    exit(0);
}

if ($mode === 'pages') {
    $dir   = '/usr/local/cpanel/base/frontend/jupiter/dprpanel';
    $bad   = 0;
    $files = glob($dir . '/*.php') ?: [];
    sort($files);
    $n = 0;
    foreach ($files as $f) {
        $name = basename($f);
        if ($name === 'index.php') {
            continue;
        }
        $n++;
        $cmd = sprintf(
            'cd %s && REMOTE_USER=%s REQUEST_METHOD=GET %s -d error_reporting=E_ALL -d display_errors=1 %s 2>&1',
            escapeshellarg($dir),
            escapeshellarg($acct),
            escapeshellarg(PHP_BINARY),
            escapeshellarg($f)
        );
        $out = shell_exec($cmd) ?? '';
        $err = '';
        if (preg_match_all('/^(?:PHP )?(?:Warning|Fatal error|Notice|Deprecated|Parse error).*$/mi', $out, $m)) {
            $err = implode(' | ', array_slice($m[0], 0, 3));
        }
        if (str_contains($out, 'No radio on this account')) {
            $err = trim($err . ' no-radio page');
        }
        $len = strlen($out);
        if ($err !== '' || $len < 500) {
            $bad++;
            printf("FAIL %-18s %6d bytes  %s\n", $name, $len, $err);
        } else {
            printf("ok   %-18s %6d bytes\n", $name, $len);
        }
    }
    printf("\n%s: %d pages, %d failed\n", $acct, $n, $bad);
    exit($bad === 0 ? 0 : 1);
}

fwrite(STDERR, "usage: verify-p3.php status|pages <account> [--legacy]\n");
exit(2);
