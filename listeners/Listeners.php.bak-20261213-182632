<?php
/**
 * DPR / UPR shared listener module.
 *
 * One engine-agnostic reader for a station's listener roster (Icecast or
 * SHOUTcast DNAS), plus GeoLite2 lookup and the map payload shape that
 * disruptarian.com/api/listener-locations.php already serves, so a panel on
 * either engine can feed the existing map front end unchanged.
 *
 * No extensions beyond curl (streams fallback), no composer.
 */

const DPR_GEO_CITY = '/usr/share/GeoIP/GeoLite2-City.mmdb';
const DPR_GEO_COUNTRY = '/usr/share/GeoIP/GeoLite2-Country.mmdb';

function dpr_http(string $url, ?string $user = null, ?string $pass = null, int $timeout = 5): ?string
{
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => $timeout,
            CURLOPT_FOLLOWLOCATION => false,
        ]);
        if ($user !== null && $user !== '') {
            curl_setopt($ch, CURLOPT_HTTPAUTH, CURLAUTH_BASIC);
            curl_setopt($ch, CURLOPT_USERPWD, $user . ':' . (string)$pass);
        }
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ($body !== false && $code >= 200 && $code < 300) ? (string)$body : null;
    }
    $header = ($user !== null && $user !== '')
        ? 'Authorization: Basic ' . base64_encode($user . ':' . (string)$pass) . "\r\n"
        : '';
    $ctx = stream_context_create(['http' => ['timeout' => $timeout, 'ignore_errors' => true, 'header' => $header]]);
    $body = @file_get_contents($url, false, $ctx);
    return $body === false ? null : (string)$body;
}

function dpr_xml_tag(string $block, string $tag): string
{
    $q = preg_quote($tag, '#');
    if (preg_match('#<' . $q . '>(.*?)</' . $q . '>#s', $block, $m)) {
        return trim(html_entity_decode($m[1], ENT_QUOTES | ENT_XML1));
    }
    return '';
}

/**
 * Icecast: GET /admin/listclients?mount=/stream with basic auth.
 * Returns rows: id, ip, useragent, connected, protocol.
 */
function dpr_listeners_icecast(array $station): array
{
    $host = (string)($station['host'] ?? '127.0.0.1');
    $port = (int)($station['port'] ?? 8000);
    $mount = (string)($station['mount'] ?? '/stream');
    $url = sprintf('http://%s:%d/admin/listclients?mount=%s', $host, $port, rawurlencode($mount));
    $xml = dpr_http($url, $station['admin_user'] ?? null, $station['admin_pass'] ?? null);
    if ($xml === null) {
        return [];
    }
    $rows = [];
    if (preg_match_all('#<listener\b[^>]*>(.*?)</listener>#s', $xml, $blocks)) {
        foreach ($blocks[1] as $block) {
            $rows[] = [
                'id' => dpr_xml_tag($block, 'id'),
                'ip' => dpr_xml_tag($block, 'ip'),
                'useragent' => dpr_xml_tag($block, 'useragent'),
                'connected' => (int)dpr_xml_tag($block, 'connected'),
                'protocol' => dpr_xml_tag($block, 'protocol'),
            ];
        }
    }
    return $rows;
}

/**
 * SHOUTcast DNAS: admin.cgi?sid=1&mode=viewxml&page=3.
 * Behind the .htaccess relay HOSTNAME is always 127.0.0.1 and the real
 * address arrives in <XFF>, so XFF wins when present.
 */
function dpr_listeners_shoutcast(array $station): array
{
    $host = (string)($station['host'] ?? '127.0.0.1');
    $port = (int)($station['admin_port'] ?? ($station['portbase'] ?? 8000));
    $pass = (string)($station['admin_pass'] ?? '');
    $url = sprintf('http://%s:%d/admin.cgi?sid=1&mode=viewxml&page=3&pass=%s', $host, $port, rawurlencode($pass));
    $xml = dpr_http($url);
    if ($xml === null) {
        return [];
    }
    $rows = [];
    if (preg_match_all('#<LISTENER>(.*?)</LISTENER>#s', $xml, $blocks)) {
        foreach ($blocks[1] as $block) {
            $hostname = dpr_xml_tag($block, 'HOSTNAME');
            $xff = dpr_xml_tag($block, 'XFF');
            $rows[] = [
                'id' => dpr_xml_tag($block, 'UID'),
                'ip' => $xff !== '' ? $xff : $hostname,
                'useragent' => dpr_xml_tag($block, 'USERAGENT'),
                'connected' => (int)dpr_xml_tag($block, 'CONNECTTIME'),
                'protocol' => 'http',
            ];
        }
    }
    return $rows;
}

/** Roster for any configured station. */
function dpr_listeners(array $station): array
{
    return strtolower((string)($station['engine'] ?? 'icecast')) === 'shoutcast'
        ? dpr_listeners_shoutcast($station)
        : dpr_listeners_icecast($station);
}

/** One mmdblookup path, e.g. ['country','names','en']. Empty string when absent. */
function dpr_mmdb(string $ip, array $path, string $db = DPR_GEO_CITY): string
{
    if (!is_file($db) || !function_exists('exec')) {
        return '';
    }
    if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
        return '';
    }
    $cmd = 'mmdblookup --file ' . escapeshellarg($db) . ' --ip ' . escapeshellarg($ip);
    foreach ($path as $key) {
        $cmd .= ' ' . escapeshellarg((string)$key);
    }
    $cmd .= ' 2>/dev/null';
    $out = [];
    $code = 0;
    @exec($cmd, $out, $code);
    if ($code !== 0 || !$out) {
        return '';
    }
    $flat = implode("\n", $out);
    if (preg_match('/"((?:[^"\\\\]|\\\\.)*)"\s*<utf8_string>/', $flat, $m)) {
        return $m[1];
    }
    if (preg_match('/^\s*(-?[0-9]+(?:\.[0-9]+)?)\s*<double>/m', $flat, $m)) {
        return $m[1];
    }
    return '';
}

/** Geolocate one listener address. Coordinates are rounded for privacy. */
function dpr_listener_geo(string $ip): array
{
    $country = dpr_mmdb($ip, ['country', 'names', 'en']);
    $code = dpr_mmdb($ip, ['country', 'iso_code']);
    $city = dpr_mmdb($ip, ['city', 'names', 'en']);
    $region = dpr_mmdb($ip, ['subdivisions', '0', 'names', 'en']);
    $lat = dpr_mmdb($ip, ['location', 'latitude']);
    $lon = dpr_mmdb($ip, ['location', 'longitude']);
    if ($country === '' && $code !== '') {
        $country = dpr_mmdb($ip, ['country', 'names', 'en'], DPR_GEO_COUNTRY);
    }
    return [
        'ip' => $ip,
        'country' => $country,
        'country_code' => $code,
        'city' => $city,
        'region' => $region,
        'lat' => $lat === '' ? null : round((float)$lat, 1),
        'lng' => $lon === '' ? null : round((float)$lon, 1),
    ];
}

function dpr_listener_state(string $file): array
{
    $blank = [
        'unique' => [],
        'recent' => [],
        'countries' => [],
        'cities' => [],
        'started_at' => gmdate('c'),
        'total_tunes' => 0,
    ];
    if (!is_file($file)) {
        return $blank;
    }
    $state = json_decode((string)@file_get_contents($file), true);
    return is_array($state) ? array_merge($blank, $state) : $blank;
}

function dpr_listener_state_save(string $file, array $state): void
{
    $dir = dirname($file);
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $tmp = $file . '.tmp';
    if (@file_put_contents($tmp, json_encode($state, JSON_UNESCAPED_SLASHES)) !== false) {
        @rename($tmp, $file);
    }
}

function dpr_top(array $counts, int $limit): array
{
    $out = [];
    foreach ($counts as $name => $count) {
        $out[] = ['name' => (string)$name, 'count' => (int)$count];
    }
    usort($out, static fn(array $a, array $b): int => ($b['count'] <=> $a['count']) ?: strcasecmp($a['name'], $b['name']));
    return array_slice($out, 0, $limit);
}

/**
 * Build the map payload for a station and persist the running totals.
 * Same keys as disruptarian.com/api/listener-locations.php.
 */
function dpr_listener_payload(array $rows, string $stateFile): array
{
    // PHP 8.4 on this box ships serialize_precision=100, which prints
    // rounded coordinates as 143.1999999999999886. Shortest round-trip
    // form keeps the map payload readable and stable.
    ini_set("serialize_precision", "-1");
    $state = dpr_listener_state($stateFile);
    $now = gmdate('c');
    $grouped = [];
    $total = 0;
    foreach ($rows as $row) {
        $ip = (string)($row['ip'] ?? '');
        if ($ip === '') {
            continue;
        }
        $geo = dpr_listener_geo($ip);
        $total++;
        $id = (string)($row['id'] ?? $ip);
        $state['unique'][$id] = true;
        $country = $geo['country'] !== '' ? $geo['country'] : 'Unknown country';
        $city = $geo['city'] !== '' ? $geo['city'] : 'Near ' . $country;
        if ($geo['lat'] !== null && $geo['lng'] !== null) {
            $key = $geo['lat'] . ',' . $geo['lng'] . '|' . $city;
            if (!isset($grouped[$key])) {
                $grouped[$key] = ['lat' => $geo['lat'], 'lng' => $geo['lng'], 'country' => $country, 'city' => $city, 'count' => 0];
            }
            $grouped[$key]['count']++;
        }
        $state['countries'][$country] = (int)($state['countries'][$country] ?? 0) + 1;
        $state['cities'][$city] = (int)($state['cities'][$city] ?? 0) + 1;
        if ($geo['country_code'] !== '') {
            $state['recent'][$id] = ['country' => $country, 'city' => $city, 'at' => $now];
        }
    }
    if (count($state['recent']) > 200) {
        $state['recent'] = array_slice($state['recent'], -200, null, true);
    }
    $locations = array_values($grouped);
    usort($locations, static fn(array $a, array $b): int => ($b['count'] <=> $a['count']) ?: strcasecmp($a['country'], $b['country']));
    dpr_listener_state_save($stateFile, $state);
    return [
        'ok' => true,
        'generated_at' => $now,
        'stale' => false,
        'privacy' => 'Coordinates are rounded and listener IP addresses and player details are not returned.',
        'total_listeners' => $total,
        'location_count' => count($locations),
        'locations' => $locations,
        'recent_listeners' => array_values($state['recent']),
        'measurement_started_at' => (string)($state['started_at'] ?? $now),
        'total_tunes' => (int)($state['total_tunes'] ?? 0),
        'unique_listeners' => count($state['unique']),
        'top_countries' => dpr_top($state['countries'], 10),
        'top_cities' => dpr_top($state['cities'], 20),
    ];
}

/** Station config from an Icecast XML written by dr-provision. */
function dpr_station_from_icecast_xml(string $file): array
{
    $xml = (string)@file_get_contents($file);
    $port = 0;
    if (preg_match('#<listen-socket>.*?<port>(\d+)</port>#s', $xml, $m)) {
        $port = (int)$m[1];
    }
    $mount = '/stream';
    if (preg_match('#<mount>\s*([^<\s]+)\s*</mount>#', $xml, $m)) {
        $mount = trim($m[1]);
    }
    return [
        'engine' => 'icecast',
        'host' => '127.0.0.1',
        'port' => $port,
        'mount' => $mount,
        'admin_user' => preg_match('#<admin-user>([^<]*)</admin-user>#', $xml, $m) ? trim($m[1]) : '',
        'admin_pass' => preg_match('#<admin-password>([^<]*)</admin-password>#', $xml, $m) ? trim($m[1]) : '',
    ];
}

/** Station config from a WHMSonic sc_serv.conf. */
function dpr_station_from_sc_conf(string $file, string $passFile = ''): array
{
    $conf = (string)@file_get_contents($file);
    $get = static function (string $key) use ($conf): string {
        return preg_match('/^' . preg_quote($key, '/') . '\s*=\s*(.*)$/mi', $conf, $m) ? trim($m[1], " \t\r\n\"") : '';
    };
    $pass = ($passFile !== '' && is_file($passFile)) ? trim((string)@file_get_contents($passFile)) : '';
    if ($pass === '') {
        $pass = $get('adminpassword');
    }
    $portbase = (int)($get('portbase') ?: 8000);
    return [
        'engine' => 'shoutcast',
        'host' => '127.0.0.1',
        'portbase' => $portbase,
        'admin_port' => $portbase,
        'admin_pass' => $pass,
    ];
}
