<?php
declare(strict_types=1);
require_once '/usr/local/upr/lib/config.php';
require_once '/usr/local/upr/lib/layout.php';
upr_require_login();

$state = upr_state();
$S = array_merge(['title'=>upr_conf_read(UPR_DNAS_CONF)['name'] ?? 'Radio',
                  'timezone'=>'UTC','refresh'=>10,'station_url'=>UPR_PUBLIC_URL],
                 (array)($state['settings'] ?? []));
$conf = upr_conf_read(UPR_DNAS_CONF);
$stream = UPR_PUBLIC_URL . '/listen/stream';
upr_layout_top('Settings', 'settings.php', 'Panel preferences for this account');
?>
<div class="grid g2">
  <div class="card">
    <h3>Panel</h3>
    <div class="form">
      <div class="full"><label class="f">Panel title</label><input id="s-title" value="<?= upr_h((string)$S['title']) ?>"></div>
      <div><label class="f">Time zone</label><input id="s-tz" value="<?= upr_h((string)$S['timezone']) ?>"><div class="help">Used for schedule times, for example Asia/Singapore.</div></div>
      <div><label class="f">Live refresh (seconds)</label><input id="s-refresh" type="number" min="3" max="60" value="<?= (int)$S['refresh'] ?>"></div>
      <div class="full"><label class="f">Station web address</label><input id="s-url" value="<?= upr_h((string)$S['station_url']) ?>"></div>
    </div>
    <div style="margin-top:16px"><button class="btn red" onclick="uprSaveSettings()">Save settings</button></div>
  </div>

  <div class="card">
    <h3>This radio</h3>
    <table>
      <tr><th>Account</th><td><?= upr_h(UPR_ACCOUNT_RESOLVED) ?></td></tr>
      <tr><th>Station name</th><td><?= upr_h($conf['name'] ?? '') ?></td></tr>
      <tr><th>Port</th><td><?= (int)UPR_DNAS_PORT ?></td></tr>
      <tr><th>Stream URL</th><td><a href="<?= upr_h($stream) ?>" target="_blank" rel="noopener"><?= upr_h($stream) ?></a></td></tr>
      <tr><th>Max listeners</th><td><?= upr_h($conf['maxuser'] ?? '') ?></td></tr>
      <tr><th>Directory</th><td><?= upr_h($conf['publicserver'] ?? '') ?></td></tr>
      <tr><th>Radio folder</th><td><?= upr_h(UPR_RADIO_DIR) ?></td></tr>
    </table>
    <p class="help" style="margin-top:12px">Station name, limits and passwords live in <a href="manage.php">Manage Radio</a>. This page only changes panel preferences.</p>
  </div>
</div>
<script>
function uprSaveSettings(){
  uprApi('save-settings', {
    title: document.getElementById('s-title').value,
    timezone: document.getElementById('s-tz').value,
    refresh: document.getElementById('s-refresh').value,
    station_url: document.getElementById('s-url').value
  }).then(function(j){ uprToast(j.msg || 'Saved','good'); })
    .catch(function(e){ uprToast(e.message,'bad'); });
}
</script>
<?php upr_layout_bottom();
