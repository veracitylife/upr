<?php
declare(strict_types=1);

/**
 * Listener map endpoint for a Disruptarian Radio station.
 *
 * GET /listeners/api.php?station=<account>
 *
 * Returns the same JSON shape disruptarian.com/api/listener-locations.php
 * serves, so the existing map front end needs no change. Aggregates only:
 * no IP addresses, no player strings.
 */
require __DIR__ . '/Listeners.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: public, max-age=20');
header('Access-Control-Allow-Origin: *');

$name = strtolower(trim((string)($_GET['station'] ?? '')));
if (!preg_match('/^[a-z0-9][a-z0-9_-]{0,31}$/', $name)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'station parameter required']);
    exit;
}

$file = '/etc/dradio/stations/' . $name . '.json';
if (!is_file($file) || !is_readable($file)) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'unknown station']);
    exit;
}

$station = json_decode((string)file_get_contents($file), true);
if (!is_array($station)) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'station record unreadable']);
    exit;
}

// The generated Icecast XML is the source of truth for port and admin login.
// The path comes from a record on disk, so it is only trusted inside /etc/dradio:
// without that check a writable station record could point at any file.
$cfg = (string)($station['config'] ?? '');
if (($station['engine'] ?? '') === 'icecast' && $cfg !== '') {
    if (!str_starts_with($cfg, '/etc/dradio/')) {
        error_log('listeners/api: station ' . $name . ' config outside /etc/dradio, ignored');
    } elseif (!is_file($cfg)) {
        error_log('listeners/api: station ' . $name . ' config missing: ' . $cfg);
    } else {
        $parsed = dpr_station_from_icecast_xml($cfg);
        // Keep the stored login when the XML carries none. A blank parsed
        // password used to overwrite a good one and 401 every poll.
        if (($parsed['admin_pass'] ?? '') === '') {
            unset($parsed['admin_pass']);
            error_log('listeners/api: station ' . $name . ' Icecast XML has no admin-password');
        }
        if (($parsed['admin_user'] ?? '') === '') {
            unset($parsed['admin_user']);
        }
        if ((int)($parsed['port'] ?? 0) === 0) {
            unset($parsed['port']);
            error_log('listeners/api: station ' . $name . ' Icecast XML has no listen port');
        }
        $station = array_merge($station, $parsed);
    }
}

if (($station['engine'] ?? '') === 'icecast' && (string)($station['admin_pass'] ?? '') === '') {
    // Loud in the log, quiet to the caller: the map contract says a broken
    // station returns a valid zero payload, never a fatal.
    error_log('listeners/api: station ' . $name . ' has no Icecast admin password; roster will be empty');
}

// State (unique listeners, running country totals) lives beside the station
// so the account that owns it can write it without extra permissions.
// base_dir comes from a record on disk and is used to build a write path, so
// only the two locations provisioning actually creates are accepted.
$baseDir = rtrim((string)($station['base_dir'] ?? ''), '/');
$stateDir = '';
if ($baseDir !== '' && (str_starts_with($baseDir, '/home/') || str_starts_with($baseDir, '/var/lib/dradio/'))) {
    $stateDir = $baseDir . '/state';
} elseif ($baseDir !== '') {
    error_log('listeners/api: station ' . $name . ' base_dir outside allowed roots, using temp: ' . $baseDir);
}
if ($stateDir === '') {
    $stateDir = sys_get_temp_dir() . '/dpr-listeners';
}
if (!is_dir($stateDir)) {
    @mkdir($stateDir, 0775, true);
}
$stateFile = $stateDir . '/listeners.json';
if (!is_dir($stateDir) || !is_writable($stateDir)) {
    $stateFile = sys_get_temp_dir() . '/dpr-listeners-' . $name . '.json';
}

echo json_encode(dpr_listener_payload(dpr_listeners($station), $stateFile), JSON_UNESCAPED_SLASHES);
