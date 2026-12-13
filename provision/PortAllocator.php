<?php
declare(strict_types=1);

/**
 * Port allocation for Disruptarian Radio stations.
 *
 * One Icecast process per station, each bound to its own loopback port.
 * The allocator never hands out a port a station record already claims, and
 * it also skips anything already listening, so a hand-started process or a
 * leftover from a crashed station cannot cause a collision.
 */
final class PortAllocator
{
    public const BASE = 8001;
    public const MAX  = 8999;

    public function __construct(
        private readonly string $stationDir = '/etc/dradio/stations',
    ) {
    }

    /** Ports already claimed by station records: port => account. */
    public function claimed(): array
    {
        $ports = [];
        foreach (glob($this->stationDir . '/*.json') ?: [] as $f) {
            $j = json_decode((string) @file_get_contents($f), true);
            if (!is_array($j)) {
                continue;
            }
            if (isset($j['port'])) {
                $ports[(int) $j['port']] = basename($f, '.json');
            }
            // A station's live DJ harbor is its own listening port too, so the
            // allocator must never hand it to another station.
            if (isset($j['harbor_port'])) {
                $ports[(int) $j['harbor_port']] = basename($f, '.json');
            }
        }
        ksort($ports);
        return $ports;
    }

    /** True when something is already accepting connections on the port. */
    public function listening(int $port): bool
    {
        $s = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.25);
        if ($s !== false) {
            fclose($s);
            return true;
        }
        return false;
    }

    /** First port in range that is neither claimed nor in use. */
    public function next(): int
    {
        $claimed = $this->claimed();
        for ($p = self::BASE; $p <= self::MAX; $p++) {
            if (isset($claimed[$p]) || $this->listening($p)) {
                continue;
            }
            return $p;
        }
        throw new RuntimeException(
            'No free port in range ' . self::BASE . '-' . self::MAX
        );
    }
}
