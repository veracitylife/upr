<?php
declare(strict_types=1);

require_once __DIR__ . '/Engine.php';

/**
 * Icecast adapter.
 *
 * Reads /admin/stats with basic auth. Icecast 2.5 answers JSON when asked,
 * 2.4 only answers XML, so both are parsed into the same shape.
 */
final class IcecastAdapter implements EngineAdapter
{
    public function __construct(private readonly Station $s)
    {
    }

    public function engine(): string
    {
        return 'icecast';
    }

    public function status(): array
    {
        $base = [
            'engine'    => 'icecast',
            'online'    => false,
            'title'     => '',
            'song'      => '',
            'genre'     => '',
            'bitrate'   => 0,
            'listeners' => 0,
            'peak'      => 0,
            'max'       => 0,
            'history'   => [],
        ];

        $url = $this->s->baseUrl() . '/admin/stats?mount=' . rawurlencode($this->s->mount);

        // JSON first (2.5+), then XML (2.4).
        $json = dr_http($url, 5, $this->s->adminUser, $this->s->adminPass, ['Accept: application/json']);
        if ($json !== null) {
            $j = json_decode($json, true);
            $src = $j['icestats']['source'] ?? null;
            if (is_array($src)) {
                if (isset($src[0]) && is_array($src[0])) {
                    $src = $src[0];
                }
                return $this->fromArray($src, $base);
            }
        }

        $xml = dr_http($url, 5, $this->s->adminUser, $this->s->adminPass);
        if ($xml !== null && stripos($xml, '<icestats') !== false) {
            $doc = @simplexml_load_string($xml);
            if ($doc !== false && isset($doc->source)) {
                $node = $doc->source;
                if (isset($node[0])) {
                    $node = $node[0];
                }
                $a = [];
                foreach ($node->children() as $child) {
                    $a[$child->getName()] = trim((string) $child);
                }
                return $this->fromArray($a, $base);
            }
        }

        return $base;
    }

    private function fromArray(array $src, array $base): array
    {
        $bitrate = (int) ($src['bitrate'] ?? 0);
        if ($bitrate === 0 && !empty($src['audio_info'])) {
            if (preg_match('/bitrate=(\d+)/', (string) $src['audio_info'], $m)) {
                $bitrate = (int) $m[1];
            }
        }

        $title = trim((string) ($src['title'] ?? ''));
        $song  = $title;
        $name  = trim((string) ($src['server_name'] ?? ''));
        if ($name === 'Unspecified name') {
            $name = '';
        }
        if ($title !== '' && $name !== '' && str_starts_with($title, $name)) {
            $song = trim(substr($title, strlen($name)), " \t-");
        }

        return [
            'engine'    => 'icecast',
            'online'    => true,
            'title'     => $name,
            'song'      => $song,
            'genre'     => trim((string) ($src['genre'] ?? '')),
            'bitrate'   => $bitrate,
            'listeners' => (int) ($src['listeners'] ?? 0),
            'peak'      => (int) ($src['listener_peak'] ?? 0),
            'max'       => (int) ($src['max_listeners'] ?? 0),
            'history'   => [],
        ] + $base;
    }

    public function listeners(): array
    {
        // Icecast does not publish a per-listener roster on /admin/stats.
        return [];
    }

    public function setTitle(string $title): bool
    {
        $url = $this->s->baseUrl() . '/admin/metadata?mount=' . rawurlencode($this->s->mount)
            . '&mode=updinfo&song=' . rawurlencode($title);
        $r = dr_http($url, 5, $this->s->adminUser, $this->s->adminPass);
        if ($r === null) {
            return false;
        }
        // Icecast answers with an HTML page saying the update was successful.
        $body = strtolower($r);
        return str_contains($body, 'ok')
            || str_contains($body, 'success')
            || str_contains($body, 'updated');
    }

    public function kick(string $listenerId): bool
    {
        return false;
    }

    public function control(string $action): array
    {
        $unit = $this->s->unit;
        if ($unit === null) {
            return ['ok' => false, 'message' => 'No service unit registered for this station.'];
        }
        if (!in_array($action, ['start', 'stop', 'restart'], true)) {
            return ['ok' => false, 'message' => "Unsupported action: {$action}"];
        }

        $helper = '/usr/local/sbin/dradio-ctl';
        $cmd = is_executable($helper)
            ? 'sudo -n ' . escapeshellarg($helper) . ' ' . escapeshellarg($this->s->name) . ' ' . escapeshellarg($action) . ' 2>&1'
            : 'systemctl ' . escapeshellarg($action) . ' ' . escapeshellarg($unit) . ' 2>&1';

        $out = [];
        $rc = 0;
        exec($cmd, $out, $rc);
        return [
            'ok'      => $rc === 0,
            'message' => trim(implode("\n", $out)) ?: ($rc === 0 ? 'Done.' : 'Command failed.'),
        ];
    }

    public function health(): bool
    {
        return $this->status()['online'] === true;
    }
}
