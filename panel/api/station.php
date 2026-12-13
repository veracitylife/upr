<?php
declare(strict_types=1);

/**
 * Station setup API.
 *
 * Separate from api/panel.php on purpose: that endpoint requires an existing
 * radio, and this one must work for an account that has none yet.
 *
 * Every write goes through a root helper that re-checks the caller, so this
 * file never decides on its own whether an action is allowed.
 */
$__sn = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
if (!defined('UPR_WHM') && strpos($__sn, '/dprpanel/') === 0) {
    define('UPR_WHM', 1);
    define('UPR_BASE', '/dprpanel/');
    @session_name('dprpanel_whm');
    @session_start();
    if (!empty($_SESSION['upr_whm_acct'])) {
        define('UPR_ACCOUNT', (string) $_SESSION['upr_whm_acct']);
    }
}
require_once '/usr/local/dpr/lib/config.php';
require_once '/usr/local/dpr/lib/selfservice.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_name(defined('UPR_WHM') ? 'dprpanel_whm' : 'dprpanel');
    @session_start();
}

function ss_ok(array $p = []): void
{
    echo json_encode(array_merge(['ok' => true], $p));
    exit;
}
function ss_bad(string $m, int $code = 400): void
{
    http_response_code($code);
    echo json_encode(['error' => $m]);
    exit;
}

$raw = file_get_contents('php://input') ?: '';
$in  = json_decode($raw, true);
if (!is_array($in)) {
    $in = $_POST;
}
$action = (string) ($in['action'] ?? '');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $tok = $_SERVER['HTTP_X_CSRF'] ?? ($in['_csrf'] ?? '');
    if (!hash_equals($_SESSION['upr_csrf'] ?? '', (string) $tok)) {
        ss_bad('Bad CSRF token. Reload the page.', 403);
    }
}

/* WHM staff work on a named account; a cPanel account is always itself. */
$acct = upr_login_user();
if (defined('UPR_WHM')) {
    $want = (string) ($_SESSION['upr_whm_acct'] ?? ($_GET['acct'] ?? ''));
    if ($want !== '' && preg_match('/^[a-z0-9_-]{1,32}$/i', $want)) {
        $acct = $want;
    }
}
if ($acct === '') {
    ss_bad('This session has no cPanel account. Sign in to cPanel and open the panel again.', 403);
}

switch ($action) {

    case 'status':
        $rec = upr_ss_record($acct);
        ss_ok([
            'account'     => $acct,
            'station'     => $rec,
            'shoutcast'   => upr_ss_has_shoutcast($acct),
            'selfservice' => upr_selfservice(),
            'blocker'     => $rec ? '' : upr_ss_blocker($acct, 'icecast'),
        ]);

    case 'create-station':
        $engine = strtolower((string) ($in['engine'] ?? 'icecast'));
        if (!in_array($engine, ['icecast', 'shoutcast'], true)) {
            ss_bad('Unknown engine.');
        }
        $blocker = upr_ss_blocker($acct, $engine);
        if ($blocker !== '') {
            ss_bad($blocker, 409);
        }
        $out = [];
        $rc  = 0;
        exec('/usr/bin/sudo -n /usr/local/sbin/dradio-create '
            . escapeshellarg($acct)
            . ' --engine ' . escapeshellarg($engine)
            . ' --json 2>&1', $out, $rc);
        $body = json_decode(trim(implode("\n", $out)), true);
        if ($rc !== 0 || !is_array($body) || empty($body['ok'])) {
            ss_bad(trim(implode(' ', $out)) ?: 'The station could not be created.', 500);
        }
        ss_ok(['msg' => 'Your station is ready.', 'station' => upr_ss_record($acct)]);

    case 'remove-station':
        $rec = upr_ss_record($acct);
        if ($rec === null) {
            ss_bad('This account has no Disruptarian Radio station.', 404);
        }
        $purge = !empty($in['purge']) ? ' --purge' : '';
        $out   = [];
        $rc    = 0;
        exec('/usr/bin/sudo -n /usr/local/sbin/dradio-remove '
            . escapeshellarg($acct) . $purge . ' --json 2>&1', $out, $rc);
        $body = json_decode(trim(implode("\n", $out)), true);
        if ($rc !== 0 || !is_array($body) || empty($body['ok'])) {
            ss_bad(trim(implode(' ', $out)) ?: 'The station could not be removed.', 500);
        }
        ss_ok(['msg' => 'Station removed.']);

    default:
        ss_bad('Unknown action.');
}
