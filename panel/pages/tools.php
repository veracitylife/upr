<?php
declare(strict_types=1);
require_once '/usr/local/dpr/lib/config.php';
require_once '/usr/local/dpr/lib/layout.php';
upr_require_login();

$dnas = upr_active(UPR_SVC_DNAS);
$auto = upr_active(UPR_SVC_AUTODJ);
$conf = upr_conf_read(UPR_DNAS_CONF);

$logs = [
    'sc_serv.log' => UPR_RADIO_DIR . '/sc_serv.log',
    'autodj.log'  => UPR_RADIO_DIR . '/autodj/autodj.log',
    'sc_w3c.log'  => UPR_RADIO_DIR . '/sc_w3c.log',
];
$pick = (string)($_GET['log'] ?? 'sc_serv.log');
if (!isset($logs[$pick])) $pick = 'sc_serv.log';

$tail = '';
$lp = $logs[$pick];
if (is_file($lp) && is_readable($lp)) {
    $sz = (int)@filesize($lp);
    $fh = @fopen($lp, 'rb');
    if ($fh) {
        if ($sz > 40000) @fseek($fh, $sz - 40000);
        $tail = (string)@fread($fh, 40000);
        @fclose($fh);
        $tail = htmlspecialchars($tail, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

$free = @disk_free_space(UPR_RADIO_DIR);
$fmtBytes = static function (int $b): string {
    if ($b >= 1073741824) return number_format($b / 1073741824, 2) . ' GB';
    if ($b >= 1048576)    return number_format($b / 1048576, 1) . ' MB';
    if ($b >= 1024)       return number_format($b / 1024, 0) . ' KB';
    return $b . ' B';
};

$dnasUp = '--';
$autoUp = '--';
foreach ([UPR_SVC_DNAS => 'dnasUp', UPR_SVC_AUTODJ => 'autoUp'] as $unit => $var) {
    $o = []; $rc = 0;
    exec('/usr/bin/systemctl show -p ActiveEnterTimestamp --value ' . escapeshellarg($unit) . ' 2>/dev/null', $o, $rc);
    $ts = trim(implode('', $o));
    if ($ts !== '' && $ts !== 'n/a') { $t = strtotime($ts); if ($t) $$var = date('M j, H:i', $t); }
}

upr_layout_top('System Tools', 'tools.php', 'Services, logs and diagnostics for this radio');
?>
<div class="grid g2">
  <div class="card">
    <h3>Services</h3>
    <table>
      <tr><td>Stream server (DNAS)</td><td style="text-align:right"><span class="pill <?= $dnas ? 'on' : 'off' ?>"><?= $dnas ? 'running' : 'stopped' ?></span></td></tr>
      <tr><td>&nbsp;&nbsp;<span class="muted">up since</span></td><td style="text-align:right" class="muted"><?= upr_h($dnasUp) ?></td></tr>
      <tr><td>AutoDJ (sc_trans)</td><td style="text-align:right"><span class="pill <?= $auto ? 'on' : 'off' ?>"><?= $auto ? 'running' : 'stopped' ?></span></td></tr>
      <tr><td>&nbsp;&nbsp;<span class="muted">up since</span></td><td style="text-align:right" class="muted"><?= upr_h($autoUp) ?></td></tr>
      <tr><td>Port</td><td style="text-align:right" class="muted"><?= (int)UPR_DNAS_PORT ?></td></tr>
    </table>
    <div style="margin-top:14px;display:flex;gap:8px;flex-wrap:wrap">
      <button class="btn sm <?= $dnas ? 'red' : 'green' ?>" data-act="svc-dnas" data-arg="<?= $dnas ? 'restart' : 'start' ?>" data-confirm="<?= $dnas ? 'Restart the stream? Listeners drop for a few seconds.' : '' ?>"><?= $dnas ? 'Restart stream' : 'Start stream' ?></button>
      <button class="btn sm" data-act="svc-dnas" data-arg="stop" data-confirm="Stop the stream? Everyone is disconnected.">Stop stream</button>
      <button class="btn sm <?= $auto ? 'red' : 'green' ?>" data-act="svc-autodj" data-arg="<?= $auto ? 'restart' : 'start' ?>" data-confirm="<?= $auto ? 'Restart AutoDJ?' : '' ?>"><?= $auto ? 'Restart AutoDJ' : 'Start AutoDJ' ?></button>
      <button class="btn sm" data-act="svc-autodj" data-arg="stop" data-confirm="Stop AutoDJ? The stream goes silent.">Stop AutoDJ</button>
    </div>
    <div style="margin-top:10px">
      <button class="btn red" data-act="restart-all" data-confirm="Restart both services? Listeners drop briefly and the current song restarts.">Restart everything</button>
    </div>
  </div>

  <div class="card">
    <h3>Stream server tools</h3>
    <p class="help">These talk to the live SHOUTcast server. They only work while the stream is running.</p>
    <div style="display:flex;flex-direction:column;gap:8px;margin-top:10px">
      <button class="btn" data-act="kick-all" data-confirm="Disconnect every listener right now?">Kick all listeners</button>
      <button class="btn" data-act="clear-cache">Clear server cache</button>
      <button class="btn" data-act="rotate-log" data-arg="all">Rotate logs</button>
    </div>
  </div>
</div>

<div class="grid g2" style="margin-top:14px">
  <div class="card">
    <h3>Ban an IP address</h3>
    <form id="ban-form">
      <label class="f">IP address</label>
      <input type="text" id="ban-ip" placeholder="203.0.113.7" autocomplete="off">
      <div style="margin-top:10px"><button class="btn red" type="submit">Ban on the stream</button></div>
    </form>
    <div class="help" style="margin-top:10px">Writes the address to the server's banned list and tells the live server to apply it. Unban by editing the list on the Manage Radio page.</div>
  </div>

  <div class="card">
    <h3>System</h3>
    <table>
      <tr><th>Panel account</th><td style="text-align:right"><?= upr_h(UPR_ACCOUNT_RESOLVED) ?></td></tr>
      <tr><th>PHP</th><td style="text-align:right"><?= upr_h(PHP_VERSION) ?></td></tr>
      <tr><th>Radio folder</th><td style="text-align:right" class="muted"><?= upr_h(UPR_RADIO_DIR) ?></td></tr>
      <tr><th>Free on disk</th><td style="text-align:right"><?= $free === false ? '--' : $fmtBytes((int)$free) ?></td></tr>
      <tr><th>Station name</th><td style="text-align:right"><?= upr_h((string)($conf['name'] ?? '')) ?></td></tr>
    </table>
  </div>
</div>

<div class="card" style="margin-top:14px">
  <h3>Log viewer</h3>
  <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:10px">
    <?php foreach (array_keys($logs) as $name): ?>
      <a class="btn sm <?= $name === $pick ? 'red' : 'ghost' ?>" href="tools.php?log=<?= urlencode($name) ?>"><?= upr_h($name) ?></a>
    <?php endforeach; ?>
    <a class="btn sm ghost" href="tools.php?log=<?= urlencode($pick) ?>">Refresh</a>
  </div>
  <pre style="margin:0;max-height:420px;overflow:auto;background:var(--bg2);border:1px solid var(--line);border-radius:8px;padding:12px;font-size:12px;line-height:1.45;white-space:pre-wrap;word-break:break-word"><?= $tail !== '' ? $tail : 'Log is empty or not readable.' ?></pre>
</div>

<script>
(function(){
  var f = document.getElementById('ban-form');
  if (f) f.addEventListener('submit', function(e){
    e.preventDefault();
    var ip = document.getElementById('ban-ip').value.trim();
    if (!ip) return;
    uprApi('ban-ip', {ip: ip}).then(function(j){ uprToast(j.msg || 'Banned', 'good'); })
      .catch(function(err){ uprToast(err.message, 'bad'); });
  });
})();
</script>
<?php upr_layout_bottom();
