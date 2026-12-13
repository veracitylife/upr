<?php
declare(strict_types=1);

require_once __DIR__ . '/PortAllocator.php';
require_once __DIR__ . '/IcecastConfig.php';

/**
 * Creates, inspects and removes Disruptarian Radio stations.
 *
 * A station is four things on disk plus one systemd unit:
 *   /etc/dradio/stations/<account>.json   registry record (the panel reads this)
 *   /etc/dradio/icecast/<account>.xml     generated Icecast config
 *   <base_dir>/logs                       per-station logs
 *   <base_dir>/music                      media root for AutoDJ
 *   dradio@<account>.service              the Icecast process for that station
 *
 * Two ownership models:
 *
 *   system   base_dir /var/lib/dradio/<account>, unit runs as the shared
 *            'dradio' service user. Used for test stations and for any
 *            station that has no matching account on the box.
 *
 *   account  base_dir /home/<account>/radio, unit runs as that account via a
 *            per-station systemd drop-in. This is what a customer station is:
 *            the panel, the uploads and the logs are all the account's own,
 *            and one account cannot read another's files.
 *
 * The account model is chosen automatically when /home/<account> exists, or
 * explicitly with --run-as / --base-dir.
 */
final class StationProvisioner
{
    public function __construct(
        private readonly string $stationDir = '/etc/dradio/stations',
        private readonly string $confDir    = '/etc/dradio/icecast',
        private readonly string $stateDir   = '/var/lib/dradio',
        private readonly string $unitPrefix = 'dradio@',
        private readonly string $runUser    = 'dradio',
    ) {
    }

    /** @return array<string,mixed> station record */
    public function provision(string $account, array $opts = []): array
    {
        $account = $this->cleanAccount($account);

        if (is_file($this->stationDir . "/{$account}.json")) {
            throw new RuntimeException("Station '{$account}' already exists.");
        }

        [$runAs, $baseDir, $owned] = $this->resolveOwner($account, $opts);

        $alloc = new PortAllocator($this->stationDir);
        $port  = isset($opts['port']) ? (int) $opts['port'] : $alloc->next();

        if ($alloc->listening($port)) {
            throw new RuntimeException("Port {$port} is already in use.");
        }
        if (isset($alloc->claimed()[$port])) {
            throw new RuntimeException("Port {$port} is already claimed by another station.");
        }

        $sourcePass = $opts['source_pass'] ?? $this->password();
        $adminPass  = $opts['admin_pass']  ?? $this->password();
        $relayPass  = $this->password();

        foreach (['', '/logs', '/music', '/web'] as $sub) {
            $this->run('mkdir -p ' . escapeshellarg($baseDir . $sub));
        }
        $this->run('mkdir -p ' . escapeshellarg($this->stationDir) . ' ' . escapeshellarg($this->confDir));

        $cfg = new IcecastConfig(
            account:    $account,
            port:       $port,
            sourcePass: $sourcePass,
            adminPass:  $adminPass,
            relayPass:  $relayPass,
            baseDir:    $baseDir,
            hostname:   $opts['hostname'] ?? 'localhost',
            maxListeners: (int) ($opts['max_listeners'] ?? 100),
        );

        $xmlPath = $this->confDir . "/{$account}.xml";
        if (file_put_contents($xmlPath, $cfg->xml()) === false) {
            throw new RuntimeException("Could not write {$xmlPath}");
        }
        @chmod($xmlPath, 0640);

        // The station user owns its tree so Icecast can write logs and the
        // panel can write uploads. The config stays root-owned and read-only
        // to that group: it holds the passwords.
        $this->run('chown -R ' . escapeshellarg($runAs . ':' . $runAs) . ' '
            . escapeshellarg($baseDir));
        $this->run('chown root:' . escapeshellarg($runAs) . ' ' . escapeshellarg($xmlPath));
        $this->run('chmod 0640 ' . escapeshellarg($xmlPath));

        // Account-owned stations need the unit to run as that account.
        $this->writeDropIn($account, $runAs);

        $record = [
            'engine'       => 'icecast',
            'account'      => $account,
            'host'         => '127.0.0.1',
            'port'         => $port,
            'mount'        => '/stream',
            'admin_user'   => 'admin',
            'admin_pass'   => $adminPass,
            'source_pass'  => $sourcePass,
            'relay_pass'   => $relayPass,
            'unit'         => $this->unitPrefix . $account . '.service',
            'autodj_unit'  => 'dradio-autodj@' . $account . '.service',
            'base_dir'     => $baseDir,
            'config'       => $xmlPath,
            'run_as'       => $runAs,
            'account_owned' => $owned,
            'hostname'     => $opts['hostname'] ?? 'localhost',
            'public_url'   => (string) ($opts['public_url'] ?? ''),
            'created_at'   => date('c'),
        ];

        $jsonPath = $this->stationDir . "/{$account}.json";
        if (file_put_contents($jsonPath, json_encode($record, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n") === false) {
            throw new RuntimeException("Could not write {$jsonPath}");
        }
        // Readable by the owning account: the panel runs as that account and
        // resolves its station from this file.
        $this->run('chown root:' . escapeshellarg($runAs) . ' ' . escapeshellarg($jsonPath));
        $this->run('chmod 0640 ' . escapeshellarg($jsonPath));

        $this->run('systemctl daemon-reload');
        $this->run('systemctl enable --now ' . escapeshellarg($record['unit']));

        // Give Icecast a moment, then confirm it actually came up.
        $ok = false;
        for ($i = 0; $i < 20; $i++) {
            usleep(250000);
            if ($alloc->listening($port)) {
                $ok = true;
                break;
            }
        }
        if (!$ok) {
            $this->run('systemctl stop ' . escapeshellarg($record['unit']));
            throw new RuntimeException(
                "Icecast did not start on port {$port}. Check {$baseDir}/logs/error.log"
            );
        }

        $record['status'] = 'running';
        return $record;
    }

    /** @return array<string,mixed>|null */
    public function record(string $account): ?array
    {
        $p = $this->stationDir . '/' . $this->cleanAccount($account) . '.json';
        if (!is_readable($p)) {
            return null;
        }
        $j = json_decode((string) file_get_contents($p), true);
        return is_array($j) ? $j : null;
    }

    /** @return list<array<string,mixed>> */
    public function all(): array
    {
        $out = [];
        foreach (glob($this->stationDir . '/*.json') ?: [] as $f) {
            $j = json_decode((string) file_get_contents($f), true);
            if (is_array($j)) {
                $j['status'] = $this->unitActive((string) $j['unit']) ? 'running' : 'stopped';
                $out[] = $j;
            }
        }
        usort($out, static fn ($a, $b) => ($a['port'] ?? 0) <=> ($b['port'] ?? 0));
        return $out;
    }

    public function unitActive(string $unit): bool
    {
        $out = [];
        $rc  = 0;
        exec('systemctl is-active ' . escapeshellarg($unit) . ' 2>/dev/null', $out, $rc);
        return trim((string) ($out[0] ?? '')) === 'active';
    }

    public function start(string $account): void
    {
        $r = $this->require_($account);
        $this->run('systemctl start ' . escapeshellarg($r['unit']));
    }

    public function stop(string $account): void
    {
        $r = $this->require_($account);
        $this->run('systemctl stop ' . escapeshellarg($r['unit']));
    }

    public function restart(string $account): void
    {
        $r = $this->require_($account);
        $this->run('systemctl restart ' . escapeshellarg($r['unit']));
    }

    /** Removes the unit and config, keeps the music and logs unless $purge. */
    public function deprovision(string $account, bool $purge = false): void
    {
        $r = $this->require_($account);
        $this->run('systemctl disable --now ' . escapeshellarg($r['unit']));
        $this->removeDropIn($account);
        @unlink($this->confDir . "/{$account}.xml");
        @unlink($this->stationDir . "/{$account}.json");
        $this->run('systemctl daemon-reload');
        if ($purge) {
            $this->run('rm -rf ' . escapeshellarg((string) $r['base_dir']));
        }
    }

    /**
     * Works out which user owns the station and where its files live.
     *
     * @return array{0:string,1:string,2:bool} [run_as, base_dir, account_owned]
     */
    private function resolveOwner(string $account, array $opts): array
    {
        $home = '/home/' . $account;

        $runAs = isset($opts['run_as']) && $opts['run_as'] !== ''
            ? $this->cleanAccount((string) $opts['run_as'])
            : (is_dir($home) ? $account : $this->runUser);

        $owned = $runAs !== $this->runUser;

        if ($owned && !$this->userExists($runAs)) {
            throw new RuntimeException("No such user '{$runAs}'.");
        }

        $baseDir = isset($opts['base_dir']) && $opts['base_dir'] !== ''
            ? rtrim((string) $opts['base_dir'], '/')
            : ($owned ? $home . '/radio' : $this->stateDir . '/' . $account);

        // A station may only live in its owner's home or in the service state
        // dir. That stops a typo from pointing a station at /etc or at another
        // account's home.
        $allowed = $owned
            ? [$home . '/', $this->stateDir . '/']
            : [$this->stateDir . '/'];

        if (!str_starts_with($baseDir, '/') || str_contains($baseDir, '..')) {
            throw new InvalidArgumentException("Base dir must be an absolute path without '..': {$baseDir}");
        }
        $ok = false;
        foreach ($allowed as $prefix) {
            if (str_starts_with($baseDir . '/', $prefix)) {
                $ok = true;
                break;
            }
        }
        if (!$ok) {
            throw new InvalidArgumentException(
                "Base dir {$baseDir} is outside the allowed roots (" . implode(', ', $allowed) . ').'
            );
        }

        return [$runAs, $baseDir, $owned];
    }

    private function userExists(string $user): bool
    {
        $out = [];
        $rc  = 0;
        exec('id -u ' . escapeshellarg($user) . ' 2>/dev/null', $out, $rc);

        return $rc === 0 && trim((string) ($out[0] ?? '')) !== '';
    }

    /**
     * Per-station override so dradio@<account>.service runs as that account.
     * ProtectHome must come off, or systemd hides /home from the process.
     */
    private function writeDropIn(string $account, string $runAs): void
    {
        $dir = $this->dropInDir($account);
        if ($runAs === $this->runUser) {
            $this->removeDropIn($account);
            return;
        }
        $this->run('mkdir -p ' . escapeshellarg($dir));
        $body = "[Service]\n"
            . "User={$runAs}\n"
            . "Group={$runAs}\n"
            . "ProtectHome=false\n";
        $file = $dir . '/override.conf';
        if (file_put_contents($file, $body) === false) {
            throw new RuntimeException("Could not write {$file}");
        }
        @chmod($file, 0644);
    }

    private function removeDropIn(string $account): void
    {
        $dir = $this->dropInDir($account);
        if (is_dir($dir)) {
            $this->run('rm -rf ' . escapeshellarg($dir));
        }
    }

    private function dropInDir(string $account): string
    {
        return '/etc/systemd/system/' . $this->unitPrefix . $account . '.service.d';
    }

    private function require_(string $account): array
    {
        $r = $this->record($account);
        if ($r === null) {
            throw new RuntimeException("No station '{$account}'.");
        }
        return $r;
    }

    private function cleanAccount(string $account): string
    {
        $a = preg_replace('/[^a-z0-9_\-]/i', '', $account) ?? '';
        if ($a === '' || strlen($a) > 32) {
            throw new InvalidArgumentException('Account must be 1-32 chars of letters, digits, _ or -.');
        }
        return strtolower($a);
    }

    private function password(): string
    {
        return bin2hex(random_bytes(12));
    }

    private function run(string $cmd): void
    {
        $out = [];
        $rc  = 0;
        exec($cmd . ' 2>&1', $out, $rc);
        if ($rc !== 0) {
            throw new RuntimeException("Command failed ({$rc}): {$cmd}\n" . implode("\n", $out));
        }
    }
}
