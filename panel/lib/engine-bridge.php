<?php
declare(strict_types=1);

/**
 * Disruptarian Radio - panel to engine bridge.
 *
 * The panel keeps one UI for every streaming engine. Pages and the JSON API
 * call upr_status(), upr_history(), upr_ctl(), upr_active() and upr_admin()
 * exactly as they always did; this file routes those calls through the engine
 * layer when a station record exists for the account. With no station record
 * the legacy SHOUTcast code in config.php runs unchanged, so an existing
 * WHMSonic radio behaves exactly as before.
 *
 * Installed by installers/install-panel.sh. Root-owned, never account-writable.
 */

if (!defined('UPR_ENGINE_DIR')) {
    define('UPR_ENGINE_DIR', '/usr/local/dpr/engine');
}

/** Load the engine layer once. False when it is not installed. */
function upr_engine_layer(): bool
{
    static $ok = null;
    if ($ok !== null) {
        return $ok;
    }
    $dir  = rtrim(UPR_ENGINE_DIR, '/');
    $need = ['Engine.php', 'ShoutcastAdapter.php', 'IcecastAdapter.php'];
    foreach ($need as $f) {
        if (!is_file("{$dir}/{$f}")) {
            return $ok = false;
        }
    }
    require_once "{$dir}/Engine.php";
    require_once "{$dir}/ShoutcastAdapter.php";
    require_once "{$dir}/IcecastAdapter.php";

    return $ok = class_exists('Registry');
}

/** Station for the current account, or null when this account has none. */
function upr_station(): ?Station
{
    static $done = false;
    static $st   = null;
    if ($done) {
        return $st;
    }
    $done = true;
    if (!upr_engine_layer()) {
        return null;
    }
    $acct = defined('UPR_ACCOUNT_RESOLVED') ? UPR_ACCOUNT_RESOLVED : '';
    if ($acct === '') {
        return null;
    }

    return $st = Registry::forAccount($acct);
}

function upr_adapter(): ?EngineAdapter
{
    static $done = false;
    static $a    = null;
    if ($done) {
        return $a;
    }
    $done = true;
    $st   = upr_station();

    return $a = $st ? Registry::adapter($st) : null;
}

/** 'shoutcast', 'icecast', or 'none'. */
function upr_engine_name(): string
{
    $st = upr_station();

    return $st ? $st->engine : 'none';
}

function upr_engine_is(string $engine): bool
{
    return upr_engine_name() === $engine;
}

/** Public station URL when the station record names one, else null. */
function upr_engine_public_url(): ?string
{
    $st = upr_station();
    if (!$st || $st->engine !== 'icecast') {
        return null;
    }
    $f = "/etc/dradio/stations/{$st->account}.json";
    if (!is_readable($f)) {
        return null;
    }
    $j = json_decode((string) file_get_contents($f), true);
    $u = is_array($j) ? trim((string) ($j['public_url'] ?? '')) : '';

    return $u !== '' ? rtrim($u, '/') : null;
}

/**
 * Live state in the panel's own shape. Returns null to mean "use the legacy
 * SHOUTcast path", so a missing or broken engine layer never breaks a page.
 */
function upr_engine_status(): ?array
{
    $a = upr_adapter();
    if (!$a) {
        return null;
    }
    try {
        $s = $a->status();
    } catch (\Throwable) {
        return null;
    }
    if (!is_array($s)) {
        return null;
    }

    $listeners = (int) ($s['listeners'] ?? 0);
    $unique    = (int) ($s['unique'] ?? $listeners);
    $song      = trim((string) ($s['song'] ?? ''));
    $name      = trim((string) ($s['title'] ?? ''));

    return [
        'ok'        => true,
        'listeners' => $listeners,
        'peak'      => (int) ($s['peak'] ?? 0),
        'unique'    => $unique,
        'max'       => (int) ($s['max'] ?? 0),
        'bitrate'   => (int) ($s['bitrate'] ?? 0),
        'title'     => $song !== '' ? $song : $name,
        'on_air'    => (bool) ($s['online'] ?? false),
        'source'    => ($s['engine'] ?? '') === 'icecast' ? 'icecast' : '7html',
        'uptime'    => (int) ($s['uptime'] ?? 0),
        'server'    => ($s['engine'] ?? '') === 'icecast' ? 'Icecast' : 'SHOUTcast',
        'engine'    => (string) ($s['engine'] ?? ''),
        'station'   => $name,
    ];
}

/** Played history in the panel's shape: [['time'=>..,'title'=>..], ...]. */
function upr_engine_history(int $limit = 20): ?array
{
    $a = upr_adapter();
    if (!$a) {
        return null;
    }
    try {
        $s = $a->status();
    } catch (\Throwable) {
        return null;
    }

    $out = [];
    foreach ((array) ($s['history'] ?? []) as $row) {
        $t = trim((string) ($row['playedat'] ?? $row['time'] ?? ''));
        $n = trim((string) ($row['title'] ?? ''));
        if ($n === '') {
            continue;
        }
        $out[] = ['time' => $t, 'title' => $n];
        if (count($out) >= $limit) {
            break;
        }
    }

    return $out;
}

/**
 * Service control for 'dnas' or 'autodj'. Returns [rc, output], or null when
 * the legacy SHOUTcast path should handle it.
 */
function upr_engine_ctl(string $which, string $action): ?array
{
    $st = upr_station();
    if (!$st || $st->engine !== 'icecast') {
        return null;
    }
    if (!in_array($action, ['start', 'stop', 'restart', 'status'], true)) {
        return [1, 'bad action'];
    }

    $helper = '/usr/local/sbin/dradio-ctl';
    if (!is_executable($helper)) {
        return [1, 'The station helper is not installed.'];
    }
    $cmd = '/usr/bin/sudo -n ' . escapeshellarg($helper)
        . ' ' . escapeshellarg($st->account)
        . ' ' . escapeshellarg($action)
        . ' ' . escapeshellarg($which === 'autodj' ? 'autodj' : 'dnas')
        . ' 2>&1';

    $out = [];
    $rc  = 0;
    exec($cmd, $out, $rc);

    return [$rc, trim(implode("\n", $out)) ?: ($rc === 0 ? 'Done.' : 'Command failed.')];
}

/** is-active for 'dnas' or 'autodj'. Null means "use the legacy path". */
/**
 * The station's AutoDJ settings for an Icecast station, including the live
 * harbor port and password. Null on SHOUTcast, which has no harbor.
 *
 * @return array<string,mixed>|null
 */
function upr_icecast_autodj(): ?array
{
    $st = upr_station();
    if (!$st || $st->engine !== 'icecast') {
        return null;
    }
    $acct = preg_replace('/[^a-z0-9_\-]/i', '', UPR_ACCOUNT_RESOLVED) ?? '';
    if ($acct === '') {
        return null;
    }
    $recFile = '/etc/dradio/stations/' . strtolower($acct) . '.json';
    if (!is_readable($recFile)) {
        return null;
    }
    $rec = json_decode((string) file_get_contents($recFile), true);
    if (!is_array($rec)) {
        return null;
    }
    $base = rtrim((string) ($rec['base_dir'] ?? ''), '/');
    $file = $base . '/autodj/autodj.json';
    $s    = is_readable($file) ? json_decode((string) file_get_contents($file), true) : [];

    return is_array($s) ? $s : [];
}

/** Host name a DJ should connect to. */
function upr_public_host(): string
{
    $h = parse_url(UPR_PUBLIC_URL, PHP_URL_HOST);
    if (is_string($h) && $h !== '' && $h !== '127.0.0.1' && $h !== 'localhost') {
        return $h;
    }
    $n = gethostname();
    return is_string($n) && $n !== '' ? $n : 'localhost';
}

function upr_engine_active(string $which): ?bool
{
    $st = upr_station();
    if (!$st || $st->engine !== 'icecast') {
        return null;
    }
    $unit = $which === 'autodj' ? $st->autodjUnit : $st->unit;
    if ($unit === null) {
        return false;
    }
    $out = [];
    $rc  = 0;
    exec('/usr/bin/systemctl is-active ' . escapeshellarg($unit) . ' 2>/dev/null', $out, $rc);

    return trim(implode('', $out)) === 'active';
}

/**
 * Legacy admin.cgi commands, routed to the adapter. Returns the body the
 * caller expects, 'UNSUPPORTED' when this engine has no equivalent, or null
 * when the command failed. Never falls back to a SHOUTcast endpoint.
 */
function upr_engine_admin(string $query): ?string
{
    $st = upr_station();
    if (!$st || $st->engine !== 'icecast') {
        return null;
    }
    $a = upr_adapter();
    if (!$a) {
        return null;
    }

    if (preg_match('/(?:^|&)mode=updinfo/', $query)) {
        parse_str($query, $q);
        return $a->setTitle((string) ($q['song'] ?? '')) ? 'OK' : null;
    }
    if (preg_match('/(?:^|&)mode=kickall/', $query)) {
        return $a->kick('') ? 'OK' : 'UNSUPPORTED';
    }

    return 'UNSUPPORTED';
}
