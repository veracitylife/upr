<?php
declare(strict_types=1);

/**
 * Serves one generated Voice Pro clip to a signed-in panel user.
 *
 * The jingles folder lives inside the account home and is not web-reachable, so
 * the preview player goes through here instead. Only voice-*.mp3 is served, and
 * the name is reduced to a basename before any path is built.
 */
require_once '/usr/local/dpr/lib/config.php';
require_once '/usr/local/dpr/lib/layout.php';
upr_require_login(true);

$f = basename((string)($_GET['play'] ?? ''));
if (!preg_match('/^voice-[A-Za-z0-9._-]+\.mp3$/', $f)) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Bad clip name.';
    exit;
}
$path = UPR_JINGLE_DIR . '/' . $f;
if (!is_file($path) || !is_readable($path)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'No such clip.';
    exit;
}
header('Content-Type: audio/mpeg');
header('Content-Length: ' . filesize($path));
header('Cache-Control: private, max-age=60');
header('Content-Disposition: inline; filename="' . $f . '"');
readfile($path);
