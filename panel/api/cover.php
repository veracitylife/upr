<?php
declare(strict_types=1);
require_once '/usr/local/upr/lib/config.php';
if (session_status() !== PHP_SESSION_ACTIVE) { session_name(defined('UPR_WHM') ? 'uprpanel_whm' : 'uprpanel'); session_start(); }
$slot = preg_replace('/[^a-z0-9]/', '', (string)($_GET['slot'] ?? 'main')) ?: 'main';
$s = upr_state();
$f = $s['covers'][$slot] ?? '';
$path = UPR_STATE_DIR . '/covers/' . basename($f);
if ($f === '' || !is_file($path)) {
    header('Content-Type: image/svg+xml');
    echo '<svg xmlns="http://www.w3.org/2000/svg" width="96" height="96"><rect width="96" height="96" fill="#1a2029"/><text x="48" y="52" font-size="11" fill="#616c7c" text-anchor="middle" font-family="sans-serif">NO COVER</text></svg>';
    exit;
}
$info = @getimagesize($path);
$types = [IMAGETYPE_PNG=>'image/png', IMAGETYPE_JPEG=>'image/jpeg', IMAGETYPE_GIF=>'image/gif', IMAGETYPE_WEBP=>'image/webp'];
header('Content-Type: ' . ($types[$info[2] ?? 0] ?? 'application/octet-stream'));
header('Cache-Control: public, max-age=300');
header('Content-Length: ' . filesize($path));
readfile($path);
