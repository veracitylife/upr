<?php
declare(strict_types=1);

require_once __DIR__ . '/PortAllocator.php';

/**
 * AutoDJ for Disruptarian Radio Icecast stations.
 *
 * An AutoDJ is a Liquidsoap process that feeds the station's own Icecast mount
 * using source_pass, exactly as a live DJ would. Listeners cannot tell which
 * one is driving, so starting the AutoDJ and stopping it is seamless.
 *
 * Everything it needs lives under the station's base_dir:
 *
 *   <base>/music/                 media library, walked recursively
 *   <base>/jingles/               optional jingles / IDs / ads
 *   <base>/autodj/autodj.json     settings (this class owns the file)
 *   <base>/autodj/library.m3u     generated index of music/
 *   <base>/autodj/jingles.m3u     generated index of jingles/
 *   <base>/autodj/schedule.m3u    scheduled block, written by the panel
 *   <base>/autodj/autodj.liq      generated Liquidsoap script
 *   /etc/dradio/autodj/<acct>.env unit environment
 *
 * Runtime:
 *   docker  the official Liquidsoap image, which is the project's own
 *           supported distribution. Default.
 *   native  a locally built binary, for hosts that package Liquidsoap.
 *
 * The image is Debian-built (glibc 2.37) and will not run on AlmaLinux 9
 * (glibc 2.34), so the binary cannot simply be copied out of the image.
 * A native RPM build is the packaging path; the runtime flag means switching
 * to it later needs no code change.
 */
final class AutoDj
{
    /** Extensions Liquidsoap can decode. */
    private const AUDIO_EXT = [
        'mp3', 'm4a', 'm4b', 'aac', 'ogg', 'oga', 'opus', 'flac',
        'wav', 'wma', 'aiff', 'aif', 'mp2', 'mpc', 'spx', 'wv',
    ];

    public function __construct(
        private readonly string $stationDir = '/etc/dradio/stations',
        private readonly string $envDir     = '/etc/dradio/autodj',
        private readonly string $image      = 'ghcr.io/savonet/liquidsoap:v2.2.5',
        private readonly string $nativeBin  = '/opt/disruptarian-radio/stack/liquidsoap/bin/liquidsoap',
        private readonly string $unitPrefix = 'dradio-autodj@',
    ) {
    }

    /** @return array<string,mixed>|null */
    public function record(string $account): ?array
    {
        $p = $this->stationDir . '/' . $this->clean($account) . '.json';
        if (!is_readable($p)) {
            return null;
        }
        $j = json_decode((string) file_get_contents($p), true);

        return is_array($j) ? $j : null;
    }

    /** @return array<string,mixed> */
    public function settings(array $rec): array
    {
        $path = $this->paths($rec)['settings'];
        $saved = is_readable($path)
            ? (json_decode((string) file_get_contents($path), true) ?: [])
            : [];

        return $saved + [
            'enabled'       => true,
            'runtime'       => 'docker',
            'bitrate'       => 128,
            'playlist_mode' => 'randomize',
            'crossfade'     => 3,
            'jingle_every'  => 6,
            'harbor_port'   => 0,
            'live_pass'     => '',
            'name'          => (string) ($rec['account'] ?? 'Disruptarian Radio'),
            'description'   => 'Disruptarian Radio',
            'genre'         => 'Various',
            'url'           => (string) ($rec['public_url'] ?? ''),
        ];
    }

    /**
     * Saves a settings patch, keeping the station's files owned by its account.
     *
     * @param array<string,mixed> $patch
     * @return array<string,mixed> the settings after the patch
     */
    public function saveSettings(array $rec, array $patch): array
    {
        $p = $this->paths($rec);
        $s = array_replace($this->settings($rec), $patch);

        // Never let a bad value reach the generated script.
        $s['bitrate']      = max(32, min(320, (int) $s['bitrate']));
        $s['crossfade']    = max(0.0, min(12.0, (float) $s['crossfade']));
        $s['jingle_every'] = max(0, min(100, (int) $s['jingle_every']));
        $s['playlist_mode'] = in_array($s['playlist_mode'], ['randomize', 'normal'], true)
            ? $s['playlist_mode'] : 'randomize';
        $s['runtime'] = in_array($s['runtime'], ['docker', 'native'], true)
            ? $s['runtime'] : 'docker';

        // A live DJ connects to its own harbor port. Allocate once and keep it,
        // so the connection details a DJ saved never change on a later save.
        $s['harbor_port'] = (int) $s['harbor_port'];
        if ($s['harbor_port'] < 1) {
            $s['harbor_port'] = $this->allocateHarbor();
        }
        if (!is_string($s['live_pass']) || !preg_match('/^[a-f0-9]{16,64}$/', $s['live_pass'])) {
            $s['live_pass'] = bin2hex(random_bytes(12));
        }

        $this->ensureDirs($rec);
        if (file_put_contents($p['settings'], json_encode($s, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n") === false) {
            throw new RuntimeException('Could not write ' . $p['settings']);
        }
        $this->chown($rec, $p['settings'], 0644);

        return $s;
    }

    /**
     * Builds library.m3u and jingles.m3u from the media folders.
     *
     * @return array{music:int,jingles:int}
     */
    public function scan(array $rec): array
    {
        $p = $this->paths($rec);
        $this->ensureDirs($rec);

        $music = $this->walk($p['music']);
        $jing  = $this->walk($p['jingles']);

        // Shuffle so a fresh library does not always start at the same track.
        shuffle($music);

        $this->writeList($rec, $p['library'], $music);
        $this->writeList($rec, $p['jingles_m3u'], $jing);

        return ['music' => count($music), 'jingles' => count($jing)];
    }

    /**
     * Writes settings, library index, generated script and unit environment,
     * then optionally (re)starts the unit.
     *
     * @param array<string,mixed> $patch
     * @return array<string,mixed>
     */
    public function install(array $rec, array $patch = [], bool $start = true): array
    {
        $s = $this->saveSettings($rec, $patch);
        $counts = $this->scan($rec);
        $p = $this->paths($rec);

        if (file_put_contents($p['script'], $this->liquidsoapScript($rec, $s)) === false) {
            throw new RuntimeException('Could not write ' . $p['script']);
        }
        // 0640 root:<account>: the script holds the source password, and the
        // AutoDJ process runs as the account so it can still read it.
        $this->chown($rec, $p['script'], 0640);

        if (file_put_contents($p['env'], $this->envFile($rec, $s)) === false) {
            throw new RuntimeException('Could not write ' . $p['env']);
        }
        @chmod($p['env'], 0644);

        $this->installUnit();
        $this->run('systemctl daemon-reload');

        if ($start && $s['enabled']) {
            // The unit is oneshot, so enable --now does nothing to a running
            // container. Restart when it is already up, or the regenerated
            // script (new harbor port, new bitrate) never takes effect.
            $unit = escapeshellarg($this->unit($rec));
            $this->run('systemctl enable ' . $unit);
            exec('/usr/bin/systemctl is-active --quiet ' . $unit, $o, $rc);
            $this->run(($rc === 0 ? 'systemctl restart ' : 'systemctl start ') . $unit);
        }

        return $s + ['tracks' => $counts['music'], 'jingles' => $counts['jingles']];
    }

    public function start(array $rec): void
    {
        $this->run('systemctl start ' . escapeshellarg($this->unit($rec)));
    }

    public function stop(array $rec): void
    {
        // Tolerate a unit that is not running.
        exec('systemctl stop ' . escapeshellarg($this->unit($rec)) . ' 2>&1', $o, $rc);
    }

    public function restart(array $rec): void
    {
        $this->run('systemctl restart ' . escapeshellarg($this->unit($rec)));
    }

    public function active(array $rec): bool
    {
        // The unit stays active after a oneshot start, so ask the launcher
        // whether the container is actually running right now.
        $out = [];
        $rc  = 0;
        exec('/usr/local/sbin/dradio-autodj-run ' . escapeshellarg($this->clean((string) $rec['account']))
            . ' status 2>/dev/null', $out, $rc);

        return $rc === 0;
    }

    /** Removes the unit, env and generated files. Media is left alone. */
    public function remove(array $rec): void
    {
        exec('systemctl disable --now ' . escapeshellarg($this->unit($rec)) . ' 2>&1', $o, $rc);
        $p = $this->paths($rec);
        @unlink($p['env']);
        @unlink($p['script']);
        @unlink($p['settings']);
        @unlink($p['library']);
        @unlink($p['jingles_m3u']);
        @unlink($p['schedule']);
        exec('systemctl daemon-reload 2>&1', $o2, $rc2);
    }

    /**
     * Current library sizes, read from the generated playlists.
     *
     * @return array{tracks:int,jingles:int}
     */
    public function counts(array $rec): array
    {
        $p = $this->paths($rec);
        $n = static function (string $f): int {
            if (!is_readable($f)) {
                return 0;
            }
            $lines = file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
            $lines = array_filter($lines, static fn (string $l) => !str_starts_with(trim($l), '#'));

            return count($lines);
        };

        return ['tracks' => $n($p['library']), 'jingles' => $n($p['jingles_m3u'])];
    }

    public function unit(array $rec): string
    {
        return $this->unitPrefix . $this->clean((string) $rec['account']) . '.service';
    }

    /**
     * @return array<string,string>
     */
    public function paths(array $rec): array
    {
        $base = rtrim((string) $rec['base_dir'], '/');
        $acct = $this->clean((string) $rec['account']);

        return [
            'music'      => $base . '/music',
            'jingles'    => $base . '/jingles',
            'dir'        => $base . '/autodj',
            'settings'   => $base . '/autodj/autodj.json',
            'library'    => $base . '/autodj/library.m3u',
            'jingles_m3u' => $base . '/autodj/jingles.m3u',
            'schedule'   => $base . '/autodj/schedule.m3u',
            'script'     => $base . '/autodj/autodj.liq',
            'env'        => $this->envDir . '/' . $acct . '.env',
        ];
    }

    private function ensureDirs(array $rec): void
    {
        $p = $this->paths($rec);
        foreach ([$p['music'], $p['jingles'], $p['dir'], $this->envDir] as $d) {
            if (!is_dir($d) && !@mkdir($d, 0755, true) && !is_dir($d)) {
                throw new RuntimeException("Could not create {$d}");
            }
        }
        // An empty schedule playlist must exist, or Liquidsoap logs a resolve
        // error on every start even though it correctly falls through.
        if (!is_file($p['schedule'])) {
            file_put_contents($p['schedule'], "#EXTM3U\n");
        }

        $runAs = (string) ($rec['run_as'] ?? 'dradio');
        $this->run('chown -R ' . escapeshellarg($runAs . ':' . $runAs) . ' '
            . escapeshellarg($p['music']) . ' ' . escapeshellarg($p['jingles'])
            . ' ' . escapeshellarg($p['dir']));
        $this->run('chmod 0755 ' . escapeshellarg($p['music']) . ' ' . escapeshellarg($p['jingles']));
    }

    /** @return list<string> absolute paths of decodable audio files */
    private function walk(string $dir): array
    {
        if (!is_dir($dir)) {
            return [];
        }
        $out = [];
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );
        foreach ($it as $f) {
            if (!$f->isFile()) {
                continue;
            }
            if (in_array(strtolower($f->getExtension()), self::AUDIO_EXT, true)) {
                $out[] = $f->getPathname();
            }
        }
        sort($out);

        return $out;
    }

    /** @param list<string> $files */
    private function writeList(array $rec, string $path, array $files): void
    {
        $body = $files === [] ? '' : implode("\n", array_map(
            static fn (string $f) => str_replace(["\r", "\n"], '', $f),
            $files
        )) . "\n";
        if (file_put_contents($path, "#EXTM3U\n" . $body) === false) {
            throw new RuntimeException("Could not write {$path}");
        }
        $this->chown($rec, $path, 0644);
    }

    /**
     * The generated Liquidsoap script.
     *
     * Order matters: scheduled block, then library, then jingles on a weight,
     * then crossfade, then mksafe so an empty library still holds the mount
     * open with silence instead of dropping listeners.
     */
    private function liquidsoapScript(array $rec, array $s): string
    {
        $p    = $this->paths($rec);
        $acct = (string) $rec['account'];
        $port = (int) $rec['port'];
        $mode = (string) $s['playlist_mode'];

        $l = static fn (string $v): string => '"' . str_replace(
            ['\\', '"', "\n", "\r"],
            ['\\\\', '\\"', ' ', ' '],
            $v
        ) . '"';

        $lines = [];
        $lines[] = '# Disruptarian Radio AutoDJ - ' . $acct;
        $lines[] = '# Generated by dr-provision. Edits to this file are overwritten.';
        $lines[] = '';
        $lines[] = 'settings.log.level := 3';
        $lines[] = 'settings.server.telnet := false';
        $lines[] = '';
        $lines[] = 'music = playlist(';
        $lines[] = '  id="music",';
        $lines[] = '  mode=' . $l($mode) . ',';
        $lines[] = '  reload_mode="watch",';
        $lines[] = '  ' . $l($p['library']);
        $lines[] = ')';
        $lines[] = '';
        $lines[] = 'scheduled = playlist(';
        $lines[] = '  id="scheduled",';
        $lines[] = '  mode="normal",';
        $lines[] = '  reload_mode="watch",';
        $lines[] = '  ' . $l($p['schedule']);
        $lines[] = ')';
        $lines[] = '';
        $lines[] = 'jingles = playlist(';
        $lines[] = '  id="jingles",';
        $lines[] = '  mode="randomize",';
        $lines[] = '  reload_mode="watch",';
        $lines[] = '  ' . $l($p['jingles_m3u']);
        $lines[] = ')';
        $lines[] = '';
        $lines[] = '# A scheduled block wins while it has tracks; otherwise the library plays.';
        $lines[] = 'core = fallback(track_sensitive=false, [scheduled, music])';
        $lines[] = '';

        $every = (int) $s['jingle_every'];
        if ($every > 0) {
            $lines[] = '# One jingle per ' . $every . ' tracks, between tracks only.';
            $lines[] = 'radio = random(weights=[' . $every . ', 1], [core, jingles])';
        } else {
            $lines[] = 'radio = core';
        }
        $lines[] = '';

        $xf = (float) $s['crossfade'];
        if ($xf > 0) {
            $lines[] = 'radio = crossfade(duration=' . rtrim(rtrim(number_format($xf, 2, '.', ''), '0'), '.') . '., radio)';
            $lines[] = '';
        }

        $lines[] = '# A live DJ connecting to the harbor takes over the stream, and the';
        $lines[] = '# AutoDJ returns on its own when the DJ disconnects.';
        $lines[] = 'live = input.harbor(';
        $lines[] = '  "live",';
        $lines[] = '  port=' . (int) $s['harbor_port'] . ',';
        $lines[] = '  password=' . $l((string) $s['live_pass']) . ',';
        $lines[] = '  buffer=3.';
        $lines[] = ')';
        $lines[] = 'radio = fallback(track_sensitive=false, [live, radio])';
        $lines[] = '';
        $lines[] = '# Holds the mount open with silence when the library is empty.';
        $lines[] = 'radio = mksafe(radio)';
        $lines[] = '';
        $lines[] = 'output.icecast(';
        $lines[] = '  %mp3(bitrate=' . (int) $s['bitrate'] . '),';
        $lines[] = '  id="icecast",';
        $lines[] = '  host="127.0.0.1",';
        $lines[] = '  port=' . $port . ',';
        $lines[] = '  password=' . $l((string) $rec['source_pass']) . ',';
        $lines[] = '  mount=' . $l((string) ($rec['mount'] ?? '/stream')) . ',';
        $lines[] = '  name=' . $l((string) $s['name']) . ',';
        $lines[] = '  description=' . $l((string) $s['description']) . ',';
        $lines[] = '  genre=' . $l((string) $s['genre']) . ',';
        $lines[] = '  url=' . $l((string) $s['url']) . ',';
        $lines[] = '  public=false,';
        $lines[] = '  radio';
        $lines[] = ')';
        $lines[] = '';

        return implode("\n", $lines);
    }

    private function envFile(array $rec, array $s): string
    {
        $p     = $this->paths($rec);
        $runAs = (string) ($rec['run_as'] ?? 'dradio');
        $uid   = $this->idOf($runAs, '-u');
        $gid   = $this->idOf($runAs, '-g');

        return implode("\n", [
            '# Generated by dr-provision for station ' . $rec['account'] . '.',
            'DR_ACCOUNT=' . $rec['account'],
            'DR_BASE=' . rtrim((string) $rec['base_dir'], '/'),
            'DR_CONFIG=' . $p['script'],
            'DR_UID=' . $uid,
            'DR_GID=' . $gid,
            'DR_RUNTIME=' . $s['runtime'],
            'DR_IMAGE=' . $this->image,
            'DR_NATIVE=' . $this->nativeBin,
            '',
        ]);
    }

    /** Installs the unit template once, from the repo copy when present. */
    private function installUnit(): void
    {
        $dst = '/etc/systemd/system/' . $this->unitPrefix . '.service';
        $src = dirname(__DIR__) . '/units/' . $this->unitPrefix . '.service';
        if (is_file($src)) {
            copy($src, $dst);
            @chmod($dst, 0644);
        } elseif (!is_file($dst)) {
            throw new RuntimeException("Missing unit template {$this->unitPrefix}.service");
        }
    }

    private function chown(array $rec, string $path, int $mode): void
    {
        $runAs = (string) ($rec['run_as'] ?? 'dradio');
        @chown($path, $runAs);
        @chgrp($path, $runAs);
        @chmod($path, $mode);
        // chown() follows the account only if it exists; fall back to shell so
        // a numeric owner is still applied when the name lookup is restricted.
        if (is_file($path) && fileowner($path) !== $this->idOf($runAs, '-u')) {
            exec('chown ' . escapeshellarg($runAs . ':' . $runAs) . ' ' . escapeshellarg($path) . ' 2>&1');
            exec('chmod ' . decoct($mode) . ' ' . escapeshellarg($path) . ' 2>&1');
        }
    }

    private function idOf(string $user, string $flag): string
    {
        $out = [];
        $rc  = 0;
        exec('id ' . $flag . ' ' . escapeshellarg($user) . ' 2>/dev/null', $out, $rc);
        $v = trim((string) ($out[0] ?? ''));

        return ctype_digit($v) ? $v : '0';
    }

    /** First free port in the live-harbor range. */
    private function allocateHarbor(): int
    {
        $alloc   = new PortAllocator();
        $claimed = $alloc->claimed();
        for ($p = 9001; $p <= 9999; $p++) {
            if (isset($claimed[$p]) || $alloc->listening($p)) {
                continue;
            }
            return $p;
        }
        throw new RuntimeException('No free harbor port in 9001-9999');
    }

    private function clean(string $a): string
    {
        $c = preg_replace('/[^a-z0-9_\-]/i', '', $a) ?? '';
        if ($c === '' || strlen($c) > 32) {
            throw new InvalidArgumentException('Bad account name.');
        }

        return strtolower($c);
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
