<?php
/*******
 * Utah Pirate Radio control panel - shared library (server-wide).
 * One copy serves every cPanel account that has a WHMSonic radio.
 * Reads and writes the same files WHMSonic uses.
 * Installed 2026-12-13. Root-owned, never writable by accounts.
 *******/
declare(strict_types=1);

/* ---------- account resolution ---------- */
function upr_is_radio_user(string $u): bool {
    if (!preg_match('/^[a-z0-9_]{1,32}$/i', $u)) return false;
    return (is_dir("/home/$u/radio") && is_file("/home/$u/radio/sc_serv.conf"))
        || is_file("/etc/dradio/stations/$u.json");   /* P3 engine bridge */
}
function upr_account(): string {
    static $a = null;
    if ($a !== null) return $a;
    if (defined('UPR_ACCOUNT') && UPR_ACCOUNT !== '') { $a = (string)UPR_ACCOUNT; return $a; }
    foreach (['REMOTE_USER','CPANEL_USER'] as $k) {
        $v = (string)($_SERVER[$k] ?? (getenv($k) ?: ''));
        if ($v !== '' && upr_is_radio_user($v)) { $a = $v; return $a; }
    }
    if (function_exists('posix_geteuid')) {
        $p = @posix_getpwuid(posix_geteuid());
        if ($p && $p['name'] !== 'root' && upr_is_radio_user($p['name'])) { $a = $p['name']; return $a; }
    }
    return $a = '';
}

/* ---------- config file read / write ---------- */
function upr_conf_read(string $path): array {
    $out = [];
    if (!is_readable($path)) return $out;
    foreach (file($path, FILE_IGNORE_NEW_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === ';' || $line[0] === '#') continue;
        $pos = strpos($line, '=');
        if ($pos === false) continue;
        $k = strtolower(trim(substr($line, 0, $pos)));
        $out[$k] = trim(substr($line, $pos + 1));
    }
    return $out;
}
function upr_conf_write(string $path, array $changes): bool {
    if (!is_file($path)) return false;
    $lines = @file($path, FILE_IGNORE_NEW_LINES);
    if ($lines === false) return false;
    $bak = $path . '.bak-' . date('Ymd-His');
    @copy($path, $bak);
    $seen = [];
    foreach ($lines as $i => $line) {
        $t = trim($line);
        if ($t === '' || $t[0] === ';' || $t[0] === '#') continue;
        $pos = strpos($t, '=');
        if ($pos === false) continue;
        $k = strtolower(trim(substr($t, 0, $pos)));
        if (!array_key_exists($k, $changes)) continue;
        $seen[$k] = true;
        $lines[$i] = ($changes[$k] === null) ? null : $k . '=' . $changes[$k];
    }
    foreach ($changes as $k => $v) {
        if (!isset($seen[$k]) && $v !== null) $lines[] = $k . '=' . $v;
    }
    $lines = array_values(array_filter($lines, static fn($l) => $l !== null));
    $tmp = $path . '.tmp' . getmypid();
    if (@file_put_contents($tmp, implode("\n", $lines) . "\n") === false) return false;
    @chmod($tmp, 0664);
    return @rename($tmp, $path);
}

/* ---------- service control through the setuid helper ---------- */
function upr_ctl(string $unit, string $action): array {
    if (!in_array($action, ['start','stop','restart','status'], true)) return [1,'bad action'];
    /* P3 engine bridge */
    $__w = ($unit === UPR_SVC_AUTODJ) ? 'autodj' : 'dnas';
    $__r = upr_engine_ctl($__w, $action);
    if ($__r !== null) return $__r;
    $acct = UPR_ACCOUNT_RESOLVED;
    if ($acct === '') return [1, 'no account'];
    $which = ($unit === UPR_SVC_AUTODJ) ? 'autodj' : 'dnas';
    $out = []; $rc = 0;
    $cmd = '/usr/bin/sudo -n /usr/local/sbin/upr-ctl ' . escapeshellarg($acct) . ' ' . $which . ' ' . escapeshellarg($action) . ' 2>&1';
    exec($cmd, $out, $rc);
    return [$rc, implode("\n", $out)];
}
function upr_active(string $unit): bool {
    /* P3 engine bridge */
    $__e = upr_engine_active(($unit === UPR_SVC_AUTODJ) ? 'autodj' : 'dnas');
    if ($__e !== null) return $__e;
    $out=[]; $rc=0;
    exec('/usr/bin/systemctl is-active ' . escapeshellarg($unit) . ' 2>/dev/null', $out, $rc);
    return trim(implode('', $out)) === 'active';
}
function upr_http(string $url, int $timeout = 5): ?string {
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => min(3, $timeout),
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 3,
            CURLOPT_ENCODING       => '',
            CURLOPT_USERAGENT      => 'UPR-Panel/1.0',
        ]);
        $r = curl_exec($ch);
        curl_close($ch);
        return ($r === false) ? null : (string)$r;
    }
    $p = parse_url($url);
    if (!$p || empty($p['host'])) return null;
    $port = (int)($p['port'] ?? 80);
    $fp = @fsockopen($p['host'], $port, $en, $es, min(3, $timeout));
    if (!$fp) return null;
    $path = ($p['path'] ?? '/') . (isset($p['query']) ? '?' . $p['query'] : '');
    fwrite($fp, "GET {$path} HTTP/1.0\r\nHost: {$p['host']}\r\nConnection: close\r\n\r\n");
    stream_set_timeout($fp, $timeout);
    $out = stream_get_contents($fp);
    fclose($fp);
    if ($out === false) return null;
    $pos = strpos($out, "\r\n\r\n");
    return $pos === false ? $out : substr($out, $pos + 4);
}
function upr_admin(string $query): ?string {
    /* P3 engine bridge */
    if (upr_engine_name() === 'icecast') return upr_engine_admin($query);
    $pass = upr_admin_pass();
    if ($pass === '') return null;
    $url  = 'http://' . UPR_DNAS_HOST . ':' . UPR_DNAS_PORT . '/admin.cgi?pass=' . rawurlencode($pass) . ($query !== '' ? '&' . $query : '');
    return upr_http($url, 6);
}

/* ---------- live status ---------- */
function upr_status(): array {
    /* P3 engine bridge */
    $__s = upr_engine_status();
    if ($__s !== null) return $__s;
    $r = ['ok'=>false,'listeners'=>0,'peak'=>0,'unique'=>0,'max'=>0,'bitrate'=>0,
          'title'=>'','on_air'=>false,'source'=>'none','uptime'=>0,'server'=>'SHOUTcast'];
    $body = upr_http('http://' . UPR_DNAS_HOST . ':' . UPR_DNAS_PORT . '/7.html');
    if ($body !== null) {
        $txt = trim(strip_tags($body));
        $p = array_map('trim', explode(',', $txt));
        if (count($p) >= 7) {
            $r['on_air']    = (($p[1] ?? '0') !== '0');
            $r['peak']      = (int)($p[2] ?? 0);
            $r['max']       = (int)($p[3] ?? 0);
            $r['unique']    = (int)($p[4] ?? 0);
            $r['bitrate']   = (int)($p[5] ?? 0);
            $r['title']     = (string)($p[6] ?? '');
            $r['ok'] = true; $r['source'] = '7html';
        }
    }
    $adm = upr_admin('');
    if ($adm !== null) {
        if (preg_match('/Server Listeners:\s*(\d+)/i', $adm, $m)) $r['listeners'] = (int)$m[1];
        if (preg_match('/Peak Server Listeners:\s*(\d+)/i', $adm, $m)) $r['peak'] = (int)$m[1];
        if (preg_match('/Unique Listeners:\s*(\d+)/i', $adm, $m))      $r['unique'] = (int)$m[1];
        if (preg_match('/var i=(\d+);/', $adm, $m))                    $r['uptime'] = (int)$m[1];
        $r['ok'] = true;
    }
    if ($r['listeners'] === 0 && !empty($r['unique'])) $r['listeners'] = $r['unique'];
    return $r;
}

function upr_history(int $limit = 20): array {
    /* P3 engine bridge */
    $__h = upr_engine_history($limit);
    if ($__h !== null) return $__h;
    $html = upr_http('http://' . UPR_DNAS_HOST . ':' . UPR_DNAS_PORT . '/played.html');
    if ($html === null) return [];
    $out = [];
    if (preg_match_all('/<td[^>]*>(\d{1,2}:\d{2}:\d{2}|\d{1,2}:\d{2})<\/td>\s*<td[^>]*>(.*?)<\/td>/s', $html, $mm, PREG_SET_ORDER)) {
        foreach ($mm as $row) {
            $title = trim(html_entity_decode(strip_tags($row[2]), ENT_QUOTES));
            if ($title === '') continue;
            $out[] = ['time' => trim($row[1]), 'title' => $title];
            if (count($out) >= $limit) break;
        }
    }
    return $out;
}

/* ---------- library ---------- */
function upr_playlists(): array {
    $out = [];
    foreach (glob(UPR_PLAYLIST_DIR . '/*.lst') ?: [] as $f) {
        $name = basename($f, '.lst');
        $n = 0; $bad = 0;
        $fh = @fopen($f, 'r');
        if ($fh) {
            while (($l = fgets($fh)) !== false) {
                $l = trim($l);
                if ($l === '' || $l[0] === '#') continue;
                $n++;
                if (!is_file($l)) $bad++;
            }
            fclose($fh);
        }
        $out[$name] = ['count'=>$n, 'missing'=>$bad, 'mtime'=>filemtime($f), 'file'=>$f];
    }
    ksort($out);
    return $out;
}
function upr_playlist_tracks(string $name): array {
    $f = UPR_PLAYLIST_DIR . '/' . basename($name) . '.lst';
    if (!is_file($f)) return [];
    $out = [];
    foreach (file($f, FILE_IGNORE_NEW_LINES) as $i => $l) {
        $l = trim($l);
        if ($l === '' || $l[0] === '#') continue;
        $out[] = ['idx'=>$i, 'path'=>$l, 'name'=>basename($l), 'exists'=>is_file($l)];
    }
    return $out;
}
function upr_folders(): array {
    $out = [];
    foreach (glob(UPR_MUSIC_DIR . '/*', GLOB_ONLYDIR) ?: [] as $d) {
        $n = 0;
        foreach (glob($d . '/*.{mp3,MP3,m4a,ogg,flac,wav}', GLOB_BRACE) ?: [] as $_) $n++;
        $out[basename($d)] = $n;
    }
    ksort($out);
    return $out;
}
function upr_folder_files(string $folder): array {
    $d = UPR_MUSIC_DIR . '/' . basename($folder);
    if (!is_dir($d)) return [];
    $out = [];
    foreach (glob($d . '/*.{mp3,MP3,m4a,ogg,flac,wav}', GLOB_BRACE) ?: [] as $f) {
        $out[] = ['file'=>basename($f), 'size'=>filesize($f), 'mtime'=>filemtime($f)];
    }
    usort($out, static fn($a,$b) => strcasecmp($a['file'], $b['file']));
    return $out;
}

/* ---------- panel state (schedules, widgets, covers, live) ---------- */
function upr_state_default(): array {
    return ['schedules'=>[], 'widgets'=>['default'=>['title'=>'Utah Pirate Radio','theme'=>'dark']],
            'covers'=>[], 'jingles'=>[], 'intervals'=>[], 'live'=>[], 'settings'=>[]];
}
function upr_state(): array {
    if (!is_file(UPR_STATE_FILE)) return upr_state_default();
    $j = json_decode((string)@file_get_contents(UPR_STATE_FILE), true);
    if (!is_array($j)) return upr_state_default();
    return array_merge(upr_state_default(), $j);
}
function upr_state_save(array $s): bool {
    if (!is_dir(UPR_STATE_DIR)) @mkdir(UPR_STATE_DIR, 0775, true);
    return @file_put_contents(UPR_STATE_FILE, json_encode($s, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)) !== false;
}

/* ---------- misc ---------- */
function upr_h(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function upr_admin_pass(): string { return upr_conf_read(UPR_DNAS_CONF)['adminpassword'] ?? ''; }
function upr_src_pass(): string { return upr_conf_read(UPR_DNAS_CONF)['password'] ?? ''; }
function upr_fmt_uptime(int $s): string {
    if ($s <= 0) return '--';
    $d = intdiv($s, 86400); $h = intdiv($s % 86400, 3600); $m = intdiv($s % 3600, 60);
    return ($d ? "{$d}d " : '') . sprintf('%02d:%02d', $h, $m);
}
function upr_csrf(): string {
    if (session_status() !== PHP_SESSION_ACTIVE) { @session_name(defined('UPR_WHM') ? 'dprpanel_whm' : 'dprpanel'); @session_start(); }
    if (empty($_SESSION['upr_csrf'])) $_SESSION['upr_csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['upr_csrf'];
}
function upr_csrf_check(): void {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $t = (string)($_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF'] ?? '');
        if (!hash_equals($_SESSION['upr_csrf'] ?? '', $t)) { http_response_code(403); echo 'csrf'; exit; }
    }
}
function upr_require_login(bool $json = false): void {
    if (session_status() !== PHP_SESSION_ACTIVE) { session_name(defined('UPR_WHM') ? 'dprpanel_whm' : 'dprpanel'); session_start(); }
    $acct = UPR_ACCOUNT_RESOLVED;
    if ($acct === '') {
        if ($json) { http_response_code(400); echo json_encode(['error'=>'This cPanel account has no WHMSonic radio.']); }
        else {
            http_response_code(400);
            echo '<!doctype html><meta charset="utf-8"><title>No radio</title>'
               . '<body style="font:16px/1.5 system-ui,sans-serif;background:#0e1218;color:#e7ecf3;padding:48px">'
               . '<h2>No radio on this account</h2><p>This cPanel account does not have a WHMSonic radio set up yet.</p>'
               . '<p><a style="color:#7aa7ff" href="/frontend/jupiter/index.html">Back to cPanel</a></p></body>';
        }
        exit;
    }
    /* cPanel and WHM have already authenticated the person who may see this account. */
    $_SESSION[UPR_SESSION_KEY] = $acct;
}

/* ---------- boot: resolve the account, then pin every path ---------- */
require_once __DIR__ . '/engine-bridge.php';   /* P3 engine bridge */
$uprAcct = upr_account();
if (!defined('UPR_ACCOUNT')) define('UPR_ACCOUNT', $uprAcct);
define('UPR_ACCOUNT_RESOLVED', $uprAcct);
define('UPR_HOME',       $uprAcct !== '' ? '/home/' . $uprAcct : '');
define('UPR_RADIO_DIR',  UPR_HOME . '/radio');
define('UPR_DNAS_CONF',  UPR_RADIO_DIR . '/sc_serv.conf');
define('UPR_AUTODJ_CONF',UPR_RADIO_DIR . '/autodj/sc_trans.conf');
define('UPR_PLAYLIST_DIR',UPR_RADIO_DIR . '/playlist');
define('UPR_MUSIC_DIR',  UPR_RADIO_DIR . '/musicbase');
define('UPR_SCHED_DIR',  UPR_RADIO_DIR . '/autodj/playlists');
define('UPR_JINGLE_DIR', UPR_RADIO_DIR . '/jingles');
define('UPR_STATE_DIR',  UPR_RADIO_DIR . '/.upr-panel');
define('UPR_STATE_FILE', UPR_STATE_DIR . '/panel.json');
define('UPR_SVC_DNAS',   $uprAcct . '-scserv');
define('UPR_SVC_AUTODJ', $uprAcct . '-autodj');
if (!defined('UPR_BASE')) define('UPR_BASE', '/frontend/jupiter/dprpanel/');
$uprConf = upr_conf_read(UPR_DNAS_CONF);
define('UPR_DNAS_HOST', '127.0.0.1');
$uprStation = upr_station();   /* P3 engine bridge */
define('UPR_ENGINE',       $uprStation ? $uprStation->engine : 'shoutcast');
define('UPR_STREAM_MOUNT', ($uprStation && $uprStation->mount !== '') ? $uprStation->mount : '');
define('UPR_DNAS_PORT', (int)($uprStation->port ?? 0) ?: ((int)($uprConf['portbase'] ?? 0) ?: 9300));
define('UPR_PUBLIC_URL', rtrim((string)($uprConf['url'] ?? ''), '/') ?: (upr_engine_public_url() ?? 'https://utahpirateradio.com'));
define('UPR_SESSION_KEY', 'upr_panel_user');
