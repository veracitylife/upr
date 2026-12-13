<?php
declare(strict_types=1);

/**
 * Disruptarian Radio - engine abstraction.
 *
 * The panel talks to this layer and never to a streaming server directly.
 * Adding an engine means adding one adapter class; no page changes.
 */

final class Station
{
    public function __construct(
        public readonly string $name,        // station key, usually the account name
        public readonly string $account,     // owning account
        public readonly string $engine,      // 'shoutcast' | 'icecast'
        public readonly string $host,        // usually 127.0.0.1
        public readonly int $port,           // stream port
        public readonly string $mount,       // '/stream' for icecast, '' for shoutcast
        public readonly string $adminUser,
        public readonly string $adminPass,
        public readonly string $sourcePass,
        public readonly ?string $unit,       // systemd unit for the stream server
        public readonly ?string $autodjUnit,
        public readonly string $baseDir,
    ) {
    }

    public function baseUrl(): string
    {
        return "http://{$this->host}:{$this->port}";
    }

    public function streamUrl(): string
    {
        return $this->baseUrl() . ($this->mount !== '' ? $this->mount : '/');
    }
}

interface EngineAdapter
{
    public function engine(): string;

    /** Normalised live state. See status() shape in each adapter. */
    public function status(): array;

    /** Current listeners, one row each. Empty when the engine cannot list them. */
    public function listeners(): array;

    public function setTitle(string $title): bool;

    public function kick(string $listenerId): bool;

    /** @return array{ok:bool,message:string} */
    public function control(string $action): array;

    public function health(): bool;
}

/** One HTTP fetch, cURL only: allow_url_fopen is Off on this box. */
function dr_http(string $url, int $timeout = 5, ?string $user = null, ?string $pass = null, array $headers = []): ?string
{
    if (!function_exists('curl_init')) {
        return null;
    }
    $ch = curl_init($url);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_CONNECTTIMEOUT => min(3, $timeout),
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 3,
        CURLOPT_ENCODING       => '',
        CURLOPT_USERAGENT      => 'DisruptarianRadio/1.0',
    ];
    if ($user !== null) {
        $opts[CURLOPT_HTTPAUTH] = CURLAUTH_BASIC;
        $opts[CURLOPT_USERPWD]  = $user . ':' . $pass;
    }
    if ($headers) {
        $opts[CURLOPT_HTTPHEADER] = $headers;
    }
    curl_setopt_array($ch, $opts);
    $r = curl_exec($ch);
    curl_close($ch);
    return ($r === false) ? null : (string) $r;
}

final class Registry
{
    /**
     * Station for an account. SHOUTcast stations are described by the
     * WHMSonic config that already exists on disk; Icecast stations by a
     * registry record under /etc/dradio/stations.
     */
    public static function forAccount(string $account): ?Station
    {
        $account = preg_replace('/[^a-z0-9_\-]/i', '', $account) ?? '';
        if ($account === '') {
            return null;
        }

        $ice = "/etc/dradio/stations/{$account}.json";
        if (is_readable($ice)) {
            $j = json_decode((string) file_get_contents($ice), true);
            if (is_array($j) && ($j['engine'] ?? '') === 'icecast') {
                return new Station(
                    name:        $account,
                    account:     $account,
                    engine:      'icecast',
                    host:        $j['host'] ?? '127.0.0.1',
                    port:        (int) ($j['port'] ?? 0),
                    mount:       $j['mount'] ?? '/stream',
                    adminUser:   $j['admin_user'] ?? 'admin',
                    adminPass:   $j['admin_pass'] ?? '',
                    sourcePass:  $j['source_pass'] ?? '',
                    unit:        $j['unit'] ?? "dradio@{$account}.service",
                    autodjUnit:  $j['autodj_unit'] ?? "dradio-autodj@{$account}.service",
                    baseDir:     $j['base_dir'] ?? "/var/lib/dradio/{$account}",
                );
            }
        }

        $conf = "/home/{$account}/radio/sc_serv.conf";
        if (is_readable($conf)) {
            $c = self::parseConf($conf);
            return new Station(
                name:       $account,
                account:    $account,
                engine:     'shoutcast',
                host:       '127.0.0.1',
                port:       (int) ($c['portbase'] ?? 0),
                mount:      '',
                adminUser:  'admin',
                adminPass:  $c['adminpassword'] ?? '',
                sourcePass: $c['password'] ?? '',
                unit:       "{$account}-scserv.service",
                autodjUnit: "{$account}-autodj.service",
                baseDir:    "/home/{$account}/radio",
            );
        }

        return null;
    }

    /** Every station this server knows about. */
    public static function all(): array
    {
        $out = [];
        foreach (glob('/home/*/radio/sc_serv.conf') ?: [] as $f) {
            $acct = basename(dirname(dirname($f)));
            if ($s = self::forAccount($acct)) {
                $out[$acct] = $s;
            }
        }
        foreach (glob('/etc/dradio/stations/*.json') ?: [] as $f) {
            $acct = basename($f, '.json');
            if ($s = self::forAccount($acct)) {
                $out[$acct] = $s;
            }
        }
        return $out;
    }

    public static function adapter(Station $s): EngineAdapter
    {
        return match ($s->engine) {
            'icecast'   => new IcecastAdapter($s),
            default     => new ShoutcastAdapter($s),
        };
    }

    /** key=value reader for SHOUTcast / WHMSonic configs. */
    public static function parseConf(string $path): array
    {
        $out = [];
        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === ';' || $line[0] === '#') {
                continue;
            }
            $pos = strpos($line, '=');
            if ($pos === false) {
                continue;
            }
            $k = trim(substr($line, 0, $pos));
            $v = trim(substr($line, $pos + 1), " \t\"'");
            $out[strtolower($k)] = $v;
        }
        return $out;
    }
}
