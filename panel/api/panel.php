<?php
/******* UPR panel JSON API. Every write action lives here. *******/
declare(strict_types=1);
/* UPR_WHM shim: when served from /dprpanel/ (WHM), take the account from the session. */
$__sn = (string)($_SERVER['SCRIPT_NAME'] ?? '');
if (!defined('UPR_WHM') && strpos($__sn, '/dprpanel/') === 0) {
    define('UPR_WHM', 1);
    define('UPR_BASE', '/dprpanel/');
    @session_name('dprpanel_whm');
    @session_start();
    if (!empty($_SESSION['upr_whm_acct'])) define('UPR_ACCOUNT', (string)$_SESSION['upr_whm_acct']);
}
require_once '/usr/local/dpr/lib/config.php';
require_once '/usr/local/dpr/lib/layout.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (session_status() !== PHP_SESSION_ACTIVE) { session_name(defined('UPR_WHM') ? 'dprpanel_whm' : 'dprpanel'); session_start(); }
upr_require_login(true);

$raw = file_get_contents('php://input') ?: '';
$in  = json_decode($raw, true);
if (!is_array($in)) $in = $_POST;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $tok = $_SERVER['HTTP_X_CSRF'] ?? ($in['_csrf'] ?? '');
    if (!hash_equals($_SESSION['upr_csrf'] ?? '', (string)$tok)) {
        http_response_code(403); echo json_encode(['error' => 'Bad CSRF token. Reload the page.']); exit;
    }
}

$action = (string)($in['action'] ?? '');
$arg    = (string)($in['arg'] ?? '');
$isDj   = ($_SESSION[UPR_SESSION_KEY] ?? '') === 'dj';
function ok(array $p = []): void { echo json_encode(array_merge(['ok'=>true], $p)); exit; }
function bad(string $m, int $code = 400): void { http_response_code($code); echo json_encode(['error'=>$m]); exit; }

/* One save guard: the DJ account cannot touch system settings. */
$adminOnly = ['save-manage','save-settings','svc-dnas','svc-autodj','save-dj','del-dj','rotate-log','kick-all',
              'ban-ip','unban-ip','set-title','set-cover','save-widget','set-authhash','dbg',
              'save-autodj','save-interval','del-interval','save-schedule','del-schedule','restart-all','clear-cache'];
if ($isDj && in_array($action, $adminOnly, true)) bad('The DJ account cannot change station settings.', 403);

try {
switch ($action) {

case 'status':
    ok(['status' => upr_status(), 'history' => upr_history(15),
        'autodj' => upr_active(UPR_SVC_AUTODJ), 'dnas' => upr_active(UPR_SVC_DNAS),
        'engine' => UPR_ENGINE, 'mount' => UPR_STREAM_MOUNT]);   /* P3 engine bridge */

case 'svc-dnas':
    if (!in_array($arg, ['start','stop','restart'], true)) bad('Bad action');
    [$rc,$out] = upr_ctl(UPR_SVC_DNAS, $arg);
    usleep(900000);
    ok(['msg' => 'Stream ' . $arg . 'ed. ' . (upr_active(UPR_SVC_DNAS) ? 'Stream is running.' : 'Stream is stopped.'), 'rc'=>$rc, 'out'=>$out]);

case 'svc-autodj':
    if (!in_array($arg, ['start','stop','restart'], true)) bad('Bad action');
    [$rc,$out] = upr_ctl(UPR_SVC_AUTODJ, $arg);
    usleep(900000);
    ok(['msg' => 'AutoDJ ' . $arg . 'ed. ' . (upr_active(UPR_SVC_AUTODJ) ? 'AutoDJ is running.' : 'AutoDJ is stopped.'), 'rc'=>$rc, 'out'=>$out]);

case 'restart-all':
    upr_ctl(UPR_SVC_DNAS, 'restart'); sleep(1); upr_ctl(UPR_SVC_AUTODJ, 'restart'); sleep(2);
    ok(['msg'=>'Stream and AutoDJ restarted.']);

case 'refresh':
    ok(['msg' => 'Refreshed.', 'reload'=>true, 'delay'=>10]);

/* ---------- Manage Radio ---------- */
case 'save-manage':
    $f = $in['fields'] ?? [];
    $map = ['name'=>'name','genre'=>'genre','url'=>'url','maxuser'=>'maxuser','streamtitle'=>'streamtitle',
            'streambackuptitle'=>'streambackuptitle','publicserver'=>'publicserver','password'=>'password',
            'adminpassword'=>'adminpassword','streammovedurl'=>'streammovedurl','songhistory'=>'songhistory','yport'=>'yport'];
    $ch = [];
    foreach ($map as $k => $key) {
        if (!array_key_exists($k, $f)) continue;
        $v = trim((string)$f[$k]);
        if ($v === '') continue;
        if ($k === 'maxuser' && (!ctype_digit($v) || (int)$v < 1)) bad('Max listeners must be a whole number above zero.');
        if (in_array($k, ['password','adminpassword'], true) && strlen($v) < 6) bad('Passwords must be at least 6 characters.');
        $ch[$key] = $v;
    }
    if (isset($ch['password'], $ch['adminpassword']) && $ch['password'] === $ch['adminpassword']) {
        bad('The DJ password and the admin password must be different. The server refuses identical pairs.');
    }
    if (!$ch) bad('Nothing to save.');
    if (!upr_conf_write(UPR_DNAS_CONF, $ch)) bad('Could not write the config file.');
    upr_ctl(UPR_SVC_DNAS, 'restart'); sleep(1); upr_ctl(UPR_SVC_AUTODJ, 'restart');
    ok(['msg' => 'Saved. Stream and AutoDJ restarted to apply it.']);

case 'set-title':
    $t = trim((string)($in['title'] ?? ''));
    if ($t === '') bad('Type a song title first.');
    $ch = ['songtitle' => null];
    // DNAS metadata: set stream title through admin CGI
    $r = upr_admin('mode=updinfo&song=' . rawurlencode($t));
    if ($r === null) bad('The stream did not answer. Is it running?');
    ok(['msg' => 'On-air title set to: ' . $t]);

case 'kick-all':
    $r = upr_admin('mode=kickall');
    ok(['msg' => 'All listeners kicked.']);

case 'ban-ip':
    if (UPR_ENGINE === 'icecast') bad('IP bans are written by the SHOUTcast server. On Icecast the address goes in the station config.');
    $ip = trim((string)($in['ip'] ?? ''));
    if (!filter_var($ip, FILTER_VALIDATE_IP)) bad('That is not a valid IP address.');
    $f = UPR_RADIO_DIR . '/sc_serv.bannedip.conf';
    $cur = is_file($f) ? (string)file_get_contents($f) : "bannedips=\n";
    $lines = preg_split('/\r?\n/', trim($cur));
    $found = false;
    foreach ($lines as $i => $l) {
        if (stripos($l, 'bannedips=') === 0) { $lines[$i] = rtrim($l, ',') . ($l === 'bannedips=' ? '' : ',') . $ip; $found = true; }
    }
    if (!$found) $lines[] = 'bannedips=' . $ip;
    file_put_contents($f, implode("\n", $lines) . "\n");
    upr_admin('mode=banip');
    ok(['msg' => 'Banned ' . $ip . ' on the stream.']);

case 'rotate-log':
    $__r = upr_admin('mode=rip&rip=' . rawurlencode($arg !== '' ? $arg : 'all'));
    if ($__r === 'UNSUPPORTED') bad('Log rotation is a SHOUTcast command. Restart the stream instead.');
    ok(['msg' => 'Log rotated.']);

case 'clear-cache':
    $__r = upr_admin('mode=clearcache');
    if ($__r === 'UNSUPPORTED') bad('The cache command is SHOUTcast only.');
    ok(['msg' => 'Server cache cleared.']);

case 'set-authhash':
    $h = trim((string)($in['authhash'] ?? ''));
    if ($h === '' || strlen($h) < 8) bad('That authhash looks too short.');
    upr_conf_write(UPR_DNAS_CONF, ['streamauthhash_1' => $h]);
    upr_ctl(UPR_SVC_DNAS, 'restart');
    ok(['msg' => 'Authhash saved; stream restarted. Directory listing status is on the Manage Radio page.']);

/* ---------- Playlists ---------- */
case 'pl-create':
    $n = preg_replace('/[^A-Za-z0-9_\-]/', '', (string)($in['name'] ?? ''));
    if ($n === '') bad('Use letters, numbers, dash or underscore for the playlist name.');
    $f = UPR_PLAYLIST_DIR . '/' . $n . '.lst';
    if (is_file($f)) bad('A playlist called ' . $n . ' already exists.');
    if (@touch($f) === false) bad('Could not create the playlist file.');
    @chmod($f, 0664); @chown($f, UPR_ACCOUNT_RESOLVED);
    ok(['msg' => 'Playlist ' . $n . ' created.']);

case 'pl-delete':
    $n = basename((string)($in['name'] ?? ''));
    $f = UPR_PLAYLIST_DIR . '/' . $n . '.lst';
    if (!is_file($f)) bad('No such playlist.');
    $active = upr_conf_read(UPR_AUTODJ_CONF)['playlistfile'] ?? '';
    if (basename($active) === $n . '.lst') bad('That playlist is the one AutoDJ is playing. Switch AutoDJ to another playlist first.');
    unlink($f);
    ok(['msg' => 'Playlist ' . $n . ' deleted.']);

case 'pl-save-tracks':
    $n = basename((string)($in['name'] ?? ''));
    $paths = $in['paths'] ?? [];
    if (!is_array($paths)) bad('Bad track list.');
    $f = UPR_PLAYLIST_DIR . '/' . $n . '.lst';
    if (!is_file($f)) bad('No such playlist.');
    @copy($f, $f . '.bak-' . date('Ymd-His'));
    $clean = [];
    foreach ($paths as $p) {
        $p = trim((string)$p);
        if ($p === '') continue;
        if (strpos($p, UPR_MUSIC_DIR . '/') !== 0) { $p = UPR_MUSIC_DIR . '/' . ltrim(str_replace('..', '', $p), '/'); }
        $clean[] = $p;
    }
    if (@file_put_contents($f, implode("\n", $clean) . "\n") === false) bad('Could not write the playlist.');
    ok(['msg' => 'Order saved (' . count($clean) . ' tracks).']);

case 'pl-add-from-folder':
    $n = basename((string)($in['name'] ?? ''));
    $folder = basename((string)($in['folder'] ?? ''));
    $f = UPR_PLAYLIST_DIR . '/' . $n . '.lst';
    if (!is_file($f)) bad('No such playlist.');
    $files = upr_folder_files($folder);
    if (!$files) bad('That folder has no audio in it.');
    $existing = array_map('trim', file($f, FILE_IGNORE_NEW_LINES) ?: []);
    $existing = array_filter($existing);
    $added = 0;
    foreach ($files as $f1) {
        $full = UPR_MUSIC_DIR . '/' . $folder . '/' . $f1['file'];
        if (in_array($full, $existing, true)) continue;
        $existing[] = $full; $added++;
    }
    @copy($f, $f . '.bak-' . date('Ymd-His'));
    file_put_contents($f, implode("\n", $existing) . "\n");
    ok(['msg' => 'Added ' . $added . ' tracks from ' . $folder . '.']);

case 'pl-set-active':
    $n = basename((string)($in['name'] ?? ''));
    $f = UPR_PLAYLIST_DIR . '/' . $n . '.lst';
    if (!is_file($f)) bad('No such playlist.');
    upr_conf_write(UPR_AUTODJ_CONF, ['playlistfile' => $f]);
    upr_ctl(UPR_SVC_AUTODJ, 'restart'); sleep(1);
    ok(['msg' => 'AutoDJ is now playing ' . $n . '.']);

case 'pl-remove-track':
    $n = basename((string)($in['name'] ?? ''));
    $idx = (int)($in['idx'] ?? -1);
    $f = UPR_PLAYLIST_DIR . '/' . $n . '.lst';
    if (!is_file($f) || $idx < 0) bad('Bad request.');
    $lines = file($f, FILE_IGNORE_NEW_LINES);
    if (!isset($lines[$idx])) bad('Track not found.');
    array_splice($lines, $idx, 1);
    @copy($f, $f . '.bak-' . date('Ymd-His'));
    file_put_contents($f, implode("\n", $lines) . "\n");
    ok(['msg' => 'Track removed.']);

/* ---------- Files ---------- */
case 'file-delete':
    $folder = basename((string)($in['folder'] ?? ''));
    $file   = basename((string)($in['file'] ?? ''));
    $f = UPR_MUSIC_DIR . '/' . $folder . '/' . $file;
    if (!is_file($f)) bad('File not found.');
    unlink($f);
    ok(['msg' => 'Deleted ' . $file . '. Playlists that list it will skip it.']);

case 'folder-create':
    $n = preg_replace('/[^A-Za-z0-9_\- ]/', '', (string)($in['name'] ?? ''));
    $n = trim($n);
    if ($n === '') bad('Give the folder a name.');
    $d = UPR_MUSIC_DIR . '/' . $n;
    if (is_dir($d)) bad('That folder exists.');
    if (!@mkdir($d, 0775)) bad('Could not create the folder.');
    @chown($d, UPR_ACCOUNT_RESOLVED);
    ok(['msg' => 'Folder ' . $n . ' created.']);

/* ---------- AutoDJ ---------- */
case 'save-autodj':
    $f = $in['fields'] ?? [];
    $allowed = ['bitrate'=>'bitrate','samplerate'=>'samplerate','channels'=>'channels','shuffle'=>'shuffle',
                'xfade'=>'xfade','xfadethreshold'=>'xfadethreshold','streamtitle'=>'streamtitle','genre'=>'genre',
                'streamurl'=>'streamurl','public'=>'public','applyreplaygain'=>'applyreplaygain',
                'djport'=>'djport','autodumpsourcetime'=>'autodumpsourcetime'];
    $ch = [];
    foreach ($allowed as $k => $key) {
        if (!array_key_exists($k, $f)) continue;
        $v = trim((string)$f[$k]);
        if ($v === '') continue;
        foreach (['bitrate','samplerate','channels','xfade','xfadethreshold','djport','autodumpsourcetime'] as $num) {
            if ($k === $num && !ctype_digit($v)) bad($k . ' must be a number.');
        }
        $ch[$key] = $v;
    }
    if (!$ch) bad('Nothing to save.');
    upr_conf_write(UPR_AUTODJ_CONF, $ch);
    upr_ctl(UPR_SVC_AUTODJ, 'restart'); sleep(1);
    ok(['msg' => 'AutoDJ settings saved and applied.']);

/* ---------- Scheduled List ---------- */
case 'save-schedule':
    $s = upr_state();
    $id = (string)($in['id'] ?? '');
    $row = [
        'id'       => $id !== '' ? $id : bin2hex(random_bytes(4)),
        'name'     => trim((string)($in['name'] ?? 'Schedule')),
        'playlist' => basename((string)($in['playlist'] ?? '')),
        'type'     => in_array(($in['type'] ?? 'standard'), ['standard','interval','introoutro'], true) ? $in['type'] : 'standard',
        'start'    => (string)($in['start'] ?? ''),
        'end'      => (string)($in['end'] ?? ''),
        'mode'     => in_array(($in['mode'] ?? 'shuffle'), ['shuffle','ordered','loop'], true) ? $in['mode'] : 'shuffle',
        'jingle'   => trim((string)($in['jingle'] ?? '')),
        'repeat'   => in_array(($in['repeat'] ?? 'once'), ['once','daily','weekly','always'], true) ? $in['repeat'] : 'once',
        'active'   => !empty($in['active']),
        'created'  => date('c'),
    ];
    if ($row['playlist'] === '') bad('Pick a playlist.');
    $found = false;
    foreach ($s['schedules'] as $i => $ex) { if ($ex['id'] === $row['id']) { $s['schedules'][$i] = $row; $found = true; break; } }
    if (!$found) $s['schedules'][] = $row;
    upr_state_save($s);
    ok(['msg' => 'Schedule saved.']);

case 'del-schedule':
    $s = upr_state();
    $s['schedules'] = array_values(array_filter($s['schedules'], static fn($x) => ($x['id'] ?? '') !== $arg));
    upr_state_save($s);
    ok(['msg' => 'Schedule removed.']);

/* ---------- Intervals ---------- */
case 'save-interval':
    $s = upr_state();
    $row = [
        'id'       => (string)($in['id'] ?? '') ?: bin2hex(random_bytes(4)),
        'every'    => max(1, (int)($in['every'] ?? 1)),
        'unit'     => in_array(($in['unit'] ?? 'songs'), ['songs','minutes'], true) ? $in['unit'] : 'songs',
        'playlist' => basename((string)($in['playlist'] ?? '')),
        'stype'    => in_array(($in['stype'] ?? 'standard'), ['standard','interval','introoutro'], true) ? $in['stype'] : 'interval',
        'active'   => !empty($in['active']),
    ];
    if ($row['playlist'] === '') bad('Pick a playlist for the interval.');
    $found = false;
    foreach ($s['jingles'] as $i => $ex) { if (($ex['id'] ?? '') === $row['id']) { $s['jingles'][$i] = $row; $found = true; break; } }
    if (!$found) $s['jingles'][] = $row;
    upr_state_save($s);
    ok(['msg' => 'Playlist interval saved.']);

case 'del-interval':
    $s = upr_state();
    $s['jingles'] = array_values(array_filter($s['jingles'], static fn($x) => ($x['id'] ?? '') !== $arg));
    upr_state_save($s);
    ok(['msg' => 'Interval removed.']);

/* ---------- DJs ---------- */
case 'save-dj':
    $s = upr_state();
    $u = preg_replace('/[^A-Za-z0-9_.\-]/', '', (string)($in['user'] ?? ''));
    if ($u === '' || strlen($u) < 3) bad('DJ name needs at least 3 letters or numbers.');
    $row = [
        'id'       => (string)($in['id'] ?? '') ?: bin2hex(random_bytes(4)),
        'user'     => $u,
        'name'     => trim((string)($in['name'] ?? $u)),
        'port'     => max(1, (int)($in['port'] ?? 8000)),
        'active'   => !empty($in['active']),
        'created'  => date('c'),
    ];
    $pw = (string)($in['password'] ?? '');
    if ($pw !== '') {
        if (strlen($pw) < 6) bad('DJ passwords must be at least 6 characters.');
        $row['hash'] = password_hash($pw, PASSWORD_DEFAULT);
    }
    $found = false;
    foreach ($s['djs'] ?? [] as $i => $ex) { if ($ex['id'] === $row['id']) {
        $row['hash'] = $row['hash'] ?? ($ex['hash'] ?? '');
        $s['djs'][$i] = $row; $found = true; break; } }
    if (!$found) { if (empty($row['hash'])) bad('Set a password for the new DJ.'); $s['djs'][] = $row; }
    upr_state_save($s);
    ok(['msg' => 'DJ ' . $u . ' saved.']);

case 'del-dj':
    $s = upr_state();
    $s['djs'] = array_values(array_filter($s['djs'] ?? [], static fn($x) => ($x['id'] ?? '') !== $arg));
    upr_state_save($s);
    ok(['msg' => 'DJ removed.']);

/* ---------- Widgets / covers / live ---------- */
case 'save-widget':
    $s = upr_state();
    $k = preg_replace('/[^a-z0-9_\-]/', '', (string)($in['key'] ?? 'default'));
    $s['widgets'][$k] = [
        'title'   => trim((string)($in['title'] ?? 'Utah Pirate Radio')),
        'subtitle'=> trim((string)($in['subtitle'] ?? '')),
        'theme'   => in_array(($in['theme'] ?? 'dark'), ['dark','light','transparent','red','gold'], true) ? $in['theme'] : 'dark',
        'cover'   => (string)($in['cover'] ?? ''),
        'accent'  => preg_match('/^#[0-9a-f]{6}$/i', (string)($in['accent'] ?? '')) ? $in['accent'] : '#e0453b',
        'autoplay'=> !empty($in['autoplay']),
        'show_cover' => !empty($in['show_cover']),
    ];
    upr_state_save($s);
    ok(['msg' => 'Widget saved.']);

case 'save-live':
    $s = upr_state();
    $s['live'] = [
        'yt_url'        => trim((string)($in['yt_url'] ?? '')),
        'yt_enabled'    => !empty($in['yt_enabled']),
        'fb_url'        => trim((string)($in['fb_url'] ?? '')),
        'fb_enabled'    => !empty($in['fb_enabled']),
        'dj_widget'     => !empty($in['dj_widget']),
        'voice_pro'     => in_array(($in['voice_pro'] ?? 'off'), ['off','subtle','aggressive'], true) ? $in['voice_pro'] : 'off',
        'mic'           => !empty($in['mic']),
        'change_title'  => !empty($in['change_title']),
    ];
    upr_state_save($s);
    ok(['msg' => 'Live settings saved.']);

case 'set-cover':
    $s = upr_state();
    if (isset($_FILES['cover']) || isset($_FILES['file'])) {
        $up = $_FILES['cover'] ?? $_FILES['file'];
        $slot = preg_replace('/[^a-z0-9]/', '', (string)($in['slot'] ?? 'main'));
        if ($up['error'] !== UPLOAD_ERR_OK) bad('Upload failed (code ' . $up['error'] . ').');
        if ($up['size'] > 3 * 1024 * 1024) bad('Keep cover images under 3 MB.');
        $info = @getimagesize($up['tmp_name']);
        if (!$info || !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true)) bad('Use a PNG, JPEG, GIF or WebP image.');
        $ext = image_type_to_extension($info[2], false);
        $dir = UPR_STATE_DIR . '/covers';
        if (!is_dir($dir)) @mkdir($dir, 0775, true);
        $name = $slot . '-' . date('YmdHis') . '.' . $ext;
        if (!move_uploaded_file($up['tmp_name'], $dir . '/' . $name)) bad('Could not store the image.');
        $s['covers'][$slot] = $name;
        upr_state_save($s);
        ok(['msg' => 'Cover image saved.', 'reload' => false, 'src' => 'api/cover.php?slot=' . $slot]);
    }
    bad('No file arrived.');

case 'clear-cover':
    $s = upr_state();
    unset($s['covers'][$arg]);
    upr_state_save($s);
    ok(['msg' => 'Cover cleared.']);

case 'save-settings':
    $s = upr_state();
    $s['settings'] = [
        'title'      => trim((string)($in['title'] ?? 'Utah Pirate Radio')),
        'timezone'   => trim((string)($in['timezone'] ?? 'UTC')),
        'refresh'    => max(3, min(60, (int)($in['refresh'] ?? 10))),
        'station_url'=> trim((string)($in['station_url'] ?? UPR_PUBLIC_URL)),
    ];
    upr_state_save($s);
    ok(['msg' => 'Panel settings saved.']);

case 'dbg':
    $m = (string)($in['mode'] ?? '');
    if (!in_array($m, ['enable','disable'], true)) bad('Bad debug mode.');
    upr_admin('mode=dbg&dip=' . ($m === 'enable' ? 'all' : 'none'));
    ok(['msg' => 'Debugging ' . $m . 'd.']);

default:
    bad('Unknown action: ' . $action, 404);
}
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
