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
if (($station['engine'] ?? '') === 'icecast' && !empty($station['config']) && is_file($station['config'])) {
    $station = array_merge($station, dpr_station_from_icecast_xml((string)$station['config']));
}

// State (unique listeners, running country totals) lives beside the station
// so the account that owns it can write it without extra permissions.
$stateDir = rtrim((string)($station['base_dir'] ?? ''), '/') . '/state';
if ($stateDir === '/state') {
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
