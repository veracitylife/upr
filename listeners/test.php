<?php
require __DIR__ . '/Listeners.php';

$stateDir = '/var/lib/dpr-listeners';
@mkdir($stateDir, 0775, true);

$sc = dpr_station_from_sc_conf('/home/utahpradio/radio/sc_serv.conf', '/home/disruptarian/.dnas-adminpass');
echo "=== SHOUTCAST station config ===\n";
var_export($sc);
echo "\n";
$rows = dpr_listeners($sc);
echo "rows=" . count($rows) . "\n";
if ($rows) { echo json_encode($rows[0], JSON_PRETTY_PRINT) . "\n"; }
$payload = dpr_listener_payload($rows, $stateDir . '/utahpradio.json');
echo "=== SHOUTCAST payload ===\n";
echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";

$ice = dpr_station_from_icecast_xml('/etc/dradio/icecast/test1.xml');
echo "\n=== ICEAST station config ===\n";
var_export($ice);
echo "\n";
$rows2 = dpr_listeners($ice);
echo "rows=" . count($rows2) . "\n";
if ($rows2) { echo json_encode($rows2[0], JSON_PRETTY_PRINT) . "\n"; }
$payload2 = dpr_listener_payload($rows2, $stateDir . '/test1.json');
echo "=== ICEAST payload ===\n";
echo json_encode($payload2, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
