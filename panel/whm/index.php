<?php
declare(strict_types=1);
/* WHM companion: every station on this server, whichever engine runs it. */
require_once '/usr/local/dpr/lib/engine-bridge.php';   /* P3 engine bridge */

$rows = [];
$err  = '';

$unitOn = static function (?string $unit): bool {
    if ($unit === null || $unit === '') {
        return false;
    }
    $o  = [];
    $rc = 0;
    exec('/usr/bin/systemctl is-active ' . escapeshellarg($unit) . ' 2>/dev/null', $o, $rc);
    return trim(implode('', $o)) === 'active';
};

if (!upr_engine_layer()) {
    $err = 'The engine layer is not installed. Run installers/install-panel.sh on this server.';
} else {
    foreach (Registry::all() as $acct => $st) {
        $a = Registry::adapter($st);
        try {
            $s = $a->status();
        } catch (\Throwable) {
            $s = [];
        }
        $song  = trim((string) ($s['song'] ?? ''));
        $name  = trim((string) ($s['title'] ?? ''));
        $rows[] = [
            'acct'      => $acct,
            'name'      => $name !== '' ? $name : $acct,
            'engine'    => $st->engine,
            'port'      => $st->port,
            'active'    => $unitOn($st->unit),
            'auto'      => $unitOn($st->autodjUnit),
            'listeners' => (int) ($s['listeners'] ?? 0),
            'title'     => $song !== '' ? $song : $name,
        ];
    }
}

usort($rows, static fn($a, $b) => strcmp($a['acct'], $b['acct']));
$h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?><!DOCTYPE html><html lang="en"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Disruptarian Radio Panel - WHM</title>
<style>
:root{--bg:#0e1218;--bg2:#141a22;--line:#22303f;--txt:#e7ecf3;--dim:#8a99ab;--gold:#e8b93b;--green:#33c481;--red:#e05555}
*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--txt);font:15px/1.5 system-ui,-apple-system,Segoe UI,Roboto,sans-serif;padding:32px}
h1{font-size:21px;margin:0 0 4px}.sub{color:var(--dim);margin-bottom:22px;font-size:13px}
table{width:100%;border-collapse:collapse;background:var(--bg2);border:1px solid var(--line);border-radius:10px;overflow:hidden}
th,td{padding:11px 14px;text-align:left;border-bottom:1px solid var(--line);font-size:14px}th{color:var(--dim);font-weight:600;font-size:12px;text-transform:uppercase;letter-spacing:.04em}
tr:last-child td{border-bottom:0}
a{color:#7aa7ff;text-decoration:none}a:hover{text-decoration:underline}
.pill{display:inline-block;padding:2px 9px;border-radius:20px;font-size:12px;font-weight:600}
.on{background:rgba(51,196,129,.16);color:var(--green)}.off{background:rgba(224,85,85,.14);color:var(--red)}
.btn{display:inline-block;padding:7px 13px;border-radius:7px;background:#2a3a4d;color:var(--txt);font-size:13px;font-weight:600}
.btn:hover{background:#34475e;text-decoration:none}.muted{color:var(--dim)}.empty{padding:26px;color:var(--dim);text-align:center}
.tag{display:inline-block;padding:2px 8px;border-radius:5px;background:#1d2836;color:var(--dim);font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.04em}
</style></head><body>
<h1>Disruptarian Radio Panel</h1>
<div class="sub">Every radio on this server, SHOUTcast or Icecast. Open any account's panel as root. Companion to the WHMSonic plugin.</div>
<?php if ($err !== ''): ?>
  <table><tr><td class="empty"><?= $h($err) ?></td></tr></table>
<?php elseif (!$rows): ?>
  <table><tr><td class="empty">No radios found on this server yet.</td></tr></table>
<?php else: ?>
<table>
<thead><tr><th>Account</th><th>Station</th><th>Engine</th><th>Port</th><th>Stream</th><th>AutoDJ</th><th>Listeners</th><th>Now playing</th><th></th></tr></thead>
<tbody>
<?php foreach ($rows as $r): ?>
<tr>
  <td><strong><?= $h($r['acct']) ?></strong></td>
  <td><?= $h($r['name']) ?></td>
  <td><span class="tag"><?= $h($r['engine']) ?></span></td>
  <td class="muted"><?= (int) $r['port'] ?></td>
  <td><span class="pill <?= $r['active'] ? 'on' : 'off' ?>"><?= $r['active'] ? 'ON' : 'OFF' ?></span></td>
  <td><span class="pill <?= $r['auto'] ? 'on' : 'off' ?>"><?= $r['auto'] ? 'ON' : 'OFF' ?></span></td>
  <td><?= (int) $r['listeners'] ?></td>
  <td class="muted" style="max-width:280px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= $h($r['title']) ?></td>
  <td><a class="btn" href="/dprpanel/dashboard.php?acct=<?= urlencode($r['acct']) ?>">Open panel</a></td>
</tr>
<?php endforeach; ?>
</tbody></table>
<?php endif; ?>
<p style="margin-top:20px"><a href="/whmsonic/main.php">WHMSonic admin</a></p>
</body></html>
