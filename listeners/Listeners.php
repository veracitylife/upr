<?php
/**
 * DPR / UPR shared listener module.
 *
 * One engine-agnostic reader for a station's listener roster (Icecast or
 * SHOUTcast DNAS v1/v2), plus GeoLite2 lookup and the map payload shape that
 * disruptarian.com/api/listener-locations.php already serves, so a panel on
 * either engine can feed the existing map front end unchanged.
 *
 * Privacy: the payload is aggregates only. No IP address, user agent or
 * player detail leaves this module, and coordinates are rounded.
 *
 * No extensions beyond curl (streams fallback), no composer.
 */

const DPR_GEO_CITY = '/usr/share/GeoIP/GeoLite2-City.mmdb';
const DPR_GEO_COUNTRY = '/usr/share/GeoIP/GeoLite2-Country.mmdb';
const DPR_GEO_TTL = 21600; // seconds a cached geolocation is reused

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

    // Streams fallback. ignore_errors keeps the body of a 4xx/5xx response,
    // so the status line has to be checked or an error page parses as a roster.
    $header = ($user !== null && $user !== '')
        ? 'Authorization: Basic ' . base64_encode($user . ':' . (string)$pass) . "\r\n"
        : '';
    $ctx = stream_context_create(['http' => ['timeout' => $timeout, 'ignore_errors' => true, 'header' => $header]]);
    $body = @file_get_contents($url, false, $ctx);
    if ($body === false) {
        return null;
    }
    if (isset($http_response_header[0]) && preg_match('#^HTTP/\S+\s+(\d{3})#', $http_response_header[0], $m)) {
        $status = (int)$m[1];
        if ($status < 200 || $status >= 300) {
            return null;
        }
    }
    return (string)$body;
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
 *
 * A listener normally arrives as a child-element block. Some builds emit a
 * self-closing tag instead, which would otherwise drop that listener silently,
 * so both shapes are handled and attributes are read for the self-closing one.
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
    if (!preg_match_all('#<listener\b([^>]*?)(?:/>|>(.*?)</listener>)#s', $xml, $sets, PREG_SET_ORDER)) {
        return [];
    }
    foreach ($sets as $set) {
        $attrs = (string)($set[1] ?? '');
        $block = (string)($set[2] ?? '');
        if ($block === '') {
            $attr = static function (string $name) use ($attrs): string {
                return preg_match('#\b' . preg_quote($name, '#') . '\s*=\s*"([^"]*)"#i', $attrs, $a) ? $a[1] : '';
            };
            $rows[] = [
                'id' => $attr('id'),
                'ip' => $attr('ip'),
                'useragent' => $attr('useragent'),
                'connected' => (int)$attr('connected'),
                'protocol' => $attr('protocol'),
            ];
            continue;
        }
        $rows[] = [
            'id' => dpr_xml_tag($block, 'id'),
            'ip' => dpr_xml_tag($block, 'ip'),
            'useragent' => dpr_xml_tag($block, 'useragent'),
            'connected' => (int)dpr_xml_tag($block, 'connected'),
            'protocol' => dpr_xml_tag($block, 'protocol'),
        ];
    }
    return $rows;
}

/**
 * SHOUTcast listener XML. Works for DNAS v2 (sid=1) and v1 (no sid).
 * Behind the .htaccess relay HOSTNAME is always 127.0.0.1 and the real
 * address arrives in <XFF>, so XFF wins when present. DNAS v1 has no XFF
 * field and puts the real address in HOSTNAME, which the same fallback covers.
 */
function dpr_parse_shoutcast_listeners(string $xml): array
{
    if (!preg_match_all('#<LISTENER>(.*?)</LISTENER>#s', $xml, $blocks)) {
        return [];
    }
    $rows = [];
    foreach ($blocks[1] as $block) {
        $hostname = dpr_xml_tag($block, 'HOSTNAME');
        $xff = dpr_xml_tag($block, 'XFF');
        $ip = $xff !== '' ? $xff : $hostname;
        $uid = dpr_xml_tag($block, 'UID');
        $rows[] = [
            // An empty <UID> must fall back to the address, or every such
            // listener collapses into one entry in the unique count.
            'id' => $uid !== '' ? $uid : $ip,
            'ip' => $ip,
            'useragent' => dpr_xml_tag($block, 'USERAGENT'),
            'connected' => (int)dpr_xml_tag($block, 'CONNECTTIME'),
            'protocol' => 'http',
        ];
    }
    return $rows;
}

function dpr_listeners_shoutcast(array $station): array
{
    $host = (string)($station['host'] ?? '127.0.0.1');
    $port = (int)($station['admin_port'] ?? ($station['portbase'] ?? 8000));
    $pass = (string)($station['admin_pass'] ?? '');

    // DNAS v2 wants sid; v1 has no sid and ignores it on some builds, so try
    // v2 first and fall back to the v1 URL shape when that yields no roster.
    foreach ([true, false] as $useSid) {
        $url = sprintf(
            'http://%s:%d/admin.cgi?%smode=viewxml&page=3&pass=%s',
            $host,
            $port,
            $useSid ? 'sid=1&' : '',
            rawurlencode($pass)
        );
        $xml = dpr_http($url);
        if ($xml === null || $xml === '') {
            continue;
        }
        $rows = dpr_parse_shoutcast_listeners($xml);
        if ($rows) {
            return $rows;
        }
    }
    return [];
}

/** Roster for any configured station. */
function dpr_listeners(array $station): array
{
    return strtolower((string)($station['engine'] ?? 'icecast')) === 'shoutcast'
        ? dpr_listeners_shoutcast($station)
        : dpr_listeners_icecast($station);
}

/**
 * One mmdblookup call for the whole record, flattened to 'a/b/c' => value.
 *
 * mmdblookup prints a two-space-indented tree; a line ending in ':' is a key
 * at that depth, a line ending in '<type>' is a value. Array elements are
 * indexed 0,1,2 in the path, which is enough for subdivisions[0].
 *
 * Calling once instead of once per field matters: at 100 listeners the old
 * shape forked 600 processes per poll.
 */
function dpr_mmdb_record(string $ip, string $db = DPR_GEO_CITY): array
{
    if (!is_file($db) || !function_exists('exec')) {
        return [];
    }
    if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
        return [];
    }
    $cmd = 'mmdblookup --file ' . escapeshellarg($db) . ' --ip ' . escapeshellarg($ip) . ' 2>/dev/null';
    $out = [];
    $code = 0;
    @exec($cmd, $out, $code);
    if ($code !== 0 || !$out) {
        return [];
    }

    $flat = [];
    $path = [];
    $arrays = [];
    foreach ($out as $line) {
        $t = trim($line);
        if ($t === '') {
            continue;
        }
        $indent = strlen($line) - strlen(ltrim($line));
        $depth = intdiv($indent, 2);

        if ($t === '{') {
            // An object opening directly inside an array is element N.
            if (isset($arrays[$depth - 1])) {
                $path = array_slice($path, 0, $depth, true);
                $path[$depth] = (string)$arrays[$depth - 1];
                $arrays[$depth - 1]++;
            }
            continue;
        }
        if ($t === '}') {
            $path = array_slice($path, 0, $depth, true);
            continue;
        }
        if ($t === '[') {
            $arrays[$depth] = 0;
            continue;
        }
        if ($t === ']') {
            unset($arrays[$depth]);
            continue;
        }
        if (preg_match('/^"((?:[^"\\\\]|\\\\.)*)"\s*:\s*$/', $t, $m)) {
            $path = array_slice($path, 0, $depth, true);
            $path[$depth] = $m[1];
            continue;
        }
        if (preg_match('/^(.*?)\s*<([a-z0-9_]+)>$/', $t, $m)) {
            $value = $m[1];
            if ($m[2] === 'utf8_string' && strlen($value) >= 2 && $value[0] === '"' && substr($value, -1) === '"') {
                $value = strtr(substr($value, 1, -1), ['\\\\' => '\\', '\\"' => '"']);
            }
            $key = [];
            foreach ($path as $d => $k) {
                if ($d < $depth) {
                    $key[$d] = $k;
                }
            }
            if (!$key) {
                continue;
            }
            ksort($key);
            $flat[implode('/', $key)] = $value;
        }
    }
    return $flat;
}

/**
 * Geolocate one listener address. Coordinates are rounded for privacy.
 * The address itself is deliberately not part of the result, so a caller
 * cannot leak it by accident.
 */
function dpr_listener_geo(string $ip): array
{
    $rec = dpr_mmdb_record($ip);
    $country = (string)($rec['country/names/en'] ?? '');
    $code = (string)($rec['country/iso_code'] ?? '');
    $city = (string)($rec['city/names/en'] ?? '');
    $region = (string)($rec['subdivisions/0/names/en'] ?? '');
    $lat = (string)($rec['location/latitude'] ?? '');
    $lon = (string)($rec['location/longitude'] ?? '');
    if ($country === '' && is_file(DPR_GEO_COUNTRY)) {
        $alt = dpr_mmdb_record($ip, DPR_GEO_COUNTRY);
        $country = (string)($alt['country/names/en'] ?? '');
        if ($code === '') {
            $code = (string)($alt['country/iso_code'] ?? '');
        }
    }
    return [
        'country' => $country,
        'country_code' => $code,
        'city' => $city,
        'region' => $region,
        'lat' => $lat === '' ? null : round((float)$lat, 1),
        'lng' => $lon === '' ? null : round((float)$lon, 1),
    ];
}

/** Geolocation cache, keyed by a hash so the file never holds addresses. */
function dpr_geo_cache_load(string $file): array
{
    if (!is_file($file)) {
        return [];
    }
    $raw = json_decode((string)@file_get_contents($file), true);
    return is_array($raw) ? $raw : [];
}

function dpr_geo_cache_save(string $file, array $cache): void
{
    if (count($cache) > 4000) {
        $cache = array_slice($cache, -2000, null, true);
    }
    $tmp = $file . '.tmp';
    if (@file_put_contents($tmp, json_encode($cache, JSON_UNESCAPED_SLASHES)) !== false) {
        @rename($tmp, $file);
    }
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
    $raw = (string)@file_get_contents($file);
    $state = json_decode($raw, true);
    if (is_array($state)) {
        return array_merge($blank, $state);
    }
    // An unreadable state file used to reset the measurement window with no
    // trace. Keep a copy for inspection and log it instead of failing silently.
    if ($raw !== '') {
        @file_put_contents($file . '.corrupt-' . gmdate('YmdHis'), $raw);
        error_log('dpr_listener_state: unreadable state ' . $file . ', copy preserved');
    }
    return $blank;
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
 *
 * The endpoint is world-callable, so the read-modify-write of the state file
 * runs under an exclusive lock: two concurrent polls would otherwise
 * double-count countries and cities.
 */
function dpr_listener_payload(array $rows, string $stateFile): array
{
    $lock = null;
    $dir = dirname($stateFile);
    if (is_dir($dir) && is_writable($dir)) {
        $lock = @fopen($stateFile . '.lock', 'c');
        if ($lock) {
            @flock($lock, LOCK_EX);
        }
    }
    try {
        return dpr_listener_payload_locked($rows, $stateFile);
    } finally {
        if ($lock) {
            @flock($lock, LOCK_UN);
            @fclose($lock);
        }
    }
}

function dpr_listener_payload_locked(array $rows, string $stateFile): array
{
    // PHP 8.4 on this box ships serialize_precision=100, which prints
    // rounded coordinates as 143.1999999999999886. Shortest round-trip
    // form keeps the map payload readable and stable.
    ini_set('serialize_precision', '-1');

    $state = dpr_listener_state($stateFile);
    $now = gmdate('c');
    $nowTs = time();

    $geoCacheFile = dirname($stateFile) . '/geo-cache.json';
    $geoCache = dpr_geo_cache_load($geoCacheFile);
    $geoDirty = false;

    $grouped = [];
    $cityTotals = [];
    $total = 0;
    foreach ($rows as $row) {
        $ip = (string)($row['ip'] ?? '');
        if ($ip === '') {
            continue;
        }
        $h = hash('sha256', $ip);
        if (isset($geoCache[$h]['g']) && ($nowTs - (int)($geoCache[$h]['t'] ?? 0)) < DPR_GEO_TTL) {
            $geo = (array)$geoCache[$h]['g'];
        } else {
            $geo = dpr_listener_geo($ip);
            $geoCache[$h] = ['g' => $geo, 't' => $nowTs];
            $geoDirty = true;
        }

        $total++;
        $id = (string)($row['id'] ?? '');
        if ($id === '') {
            $id = $ip;
        }
        $state['unique'][$id] = true;

        $country = ($geo['country'] ?? '') !== '' ? (string)$geo['country'] : 'Unknown country';
        $city = ($geo['city'] ?? '') !== '' ? (string)$geo['city'] : 'Near ' . $country;
        if ($geo['lat'] !== null && $geo['lng'] !== null) {
            $key = $geo['lat'] . ',' . $geo['lng'] . '|' . $city;
            if (!isset($grouped[$key])) {
                $grouped[$key] = ['lat' => $geo['lat'], 'lng' => $geo['lng'], 'country' => $country, 'city' => $city, 'region' => (string)($geo['region'] ?? ''), 'count' => 0];
            }
            $grouped[$key]['count']++;
            $cityTotals[$city] = (int)($cityTotals[$city] ?? 0) + 1;
        }
        $state['countries'][$country] = (int)($state['countries'][$country] ?? 0) + 1;
        $state['cities'][$city] = (int)($state['cities'][$city] ?? 0) + 1;
        if (($geo['country_code'] ?? '') !== '') {
            $state['recent'][$id] = ['country' => $country, 'city' => $city, 'at' => $now];
        }
    }

    if (count($state['recent']) > 200) {
        $state['recent'] = array_slice($state['recent'], -200, null, true);
    }
    if (count($state['unique']) > 5000) {
        $state['unique'] = array_slice($state['unique'], -5000, null, true);
    }

    $locations = dpr_listener_privacy_pass(array_values($grouped), $cityTotals);
    usort($locations, static fn(array $a, array $b): int => ($b['count'] <=> $a['count']) ?: strcasecmp($a['country'], $b['country']));

    dpr_listener_state_save($stateFile, $state);
    if ($geoDirty) {
        dpr_geo_cache_save($geoCacheFile, $geoCache);
    }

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

/**
 * Degrade singleton cities to region precision.
 *
 * A city holding exactly one listener across the whole roster is a town, and
 * naming it pins a person. GeoLite2-City carries no population field, so
 * listener count is the only size signal available. A singleton group keeps its
 * place on the map at 0-decimal coordinates (about 110 km) but loses the town
 * name, which is what makes it recognisable. Groups with two or more listeners
 * are left alone: a shared place is not identifying.
 *
 * @param array<int,array<string,mixed>> $locations
 * @param array<string,int>              $cityTotals
 * @return array<int,array<string,mixed>>
 */
function dpr_listener_privacy_pass(array $locations, array $cityTotals): array
{
    foreach ($locations as $i => $loc) {
        $city = (string)($loc['city'] ?? '');
        if (($cityTotals[$city] ?? 0) > 1) {
            unset($locations[$i]['region']);
            continue;
        }
        $region = trim((string)($loc['region'] ?? ''));
        $locations[$i]['city'] = $region !== '' ? $region : (string)($loc['country'] ?? '');
        $locations[$i]['lat'] = ($loc['lat'] ?? null) === null ? null : round((float)$loc['lat'], 0);
        $locations[$i]['lng'] = ($loc['lng'] ?? null) === null ? null : round((float)$loc['lng'], 0);
        unset($locations[$i]['region']);
    }
    return $locations;
}
