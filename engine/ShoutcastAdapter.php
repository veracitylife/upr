<?php
declare(strict_types=1);

require_once __DIR__ . '/Engine.php';

/**
 * SHOUTcast DNAS adapter.
 *
 * The admin.cgi?mode=viewxml endpoint redirects on this DNAS build, so status
 * comes from the two endpoints that are known to work here: /7.html for the
 * live figures and the admin page for the listener totals, with /played.html
 * for history.
 */
final class ShoutcastAdapter implements EngineAdapter
{
    public function __construct(private readonly Station $s)
    {
    }

    public function engine(): string
    {
        return 'shoutcast';
    }

    private function admin(string $query = ''): ?string
    {
        if ($this->s->adminPass === '') {
            return null;
        }
        $url = $this->s->baseUrl() . '/admin.cgi?pass=' . rawurlencode($this->s->adminPass)
            . ($query !== '' ? '&' . $query : '');
        return dr_http($url, 6);
    }

    public function status(): array
    {
        $r = [
            'engine'    => 'shoutcast',
            'online'    => false,
            'title'     => '',
            'song'      => '',
            'genre'     => '',
            'bitrate'   => 0,
            'listeners' => 0,
            'peak'      => 0,
            'max'       => 0,
            'unique'    => 0,
            'uptime'    => 0,
            'history'   => [],
        ];

        // 7.html: listeners,status,peak,max,unique,bitrate,title
        $seven = dr_http($this->s->baseUrl() . '/7.html', 6);
        if ($seven !== null) {
            $parts = array_map('trim', explode(',', trim(strip_tags($seven))));
            if (count($parts) >= 7) {
                $r['listeners'] = (int) $parts[0];
                $r['online']    = ($parts[1] ?? '0') !== '0';
                $r['peak']      = (int) $parts[2];
                $r['max']       = (int) $parts[3];
                $r['unique']    = (int) $parts[4];
                $r['bitrate']   = (int) $parts[5];
                $r['song']      = (string) $parts[6];
            }
        }

        $adm = $this->admin();
        if ($adm !== null) {
            if (preg_match('/Server Listeners:\s*(\d+)/i', $adm, $m))       { $r['listeners'] = (int) $m[1]; }
            if (preg_match('/Peak Server Listeners:\s*(\d+)/i', $adm, $m))  { $r['peak'] = (int) $m[1]; }
            if (preg_match('/Unique Listeners:\s*(\d+)/i', $adm, $m))       { $r['unique'] = (int) $m[1]; }
            if (preg_match('/var i=(\d+);/', $adm, $m))                     { $r['uptime'] = (int) $m[1]; }
        }

        if ($r['listeners'] === 0 && $r['unique'] > 0) {
            $r['listeners'] = $r['unique'];
        }

        $played = dr_http($this->s->baseUrl() . '/played.html', 6);
        if ($played !== null
            && preg_match_all('/<td[^>]*>(\d{1,2}:\d{2}:\d{2}|\d{1,2}:\d{2})<\/td>\s*<td[^>]*>(.*?)<\/td>/s', $played, $mm, PREG_SET_ORDER)) {
            foreach ($mm as $row) {
                $r['history'][] = [
                    'playedat' => trim($row[1]),
                    'title'    => trim(html_entity_decode(strip_tags($row[2]), ENT_QUOTES)),
                ];
            }
        }

        return $r;
    }

    public function listeners(): array
    {
        // DNAS exposes no per-listener roster.
        return [];
    }

    public function setTitle(string $title): bool
    {
        $r = $this->admin('mode=updinfo&song=' . rawurlencode($title));
        return $r !== null && stripos($r, 'ok') !== false;
    }

    public function kick(string $listenerId): bool
    {
        $r = $this->admin('mode=kickall');
        return $r !== null;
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
