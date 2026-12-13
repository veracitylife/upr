<?php
declare(strict_types=1);
require_once '/usr/local/dpr/lib/config.php';
require_once '/usr/local/dpr/lib/layout.php';
upr_require_login();

$s = upr_state();
$djs = $s['djs'] ?? [];
$ad = upr_conf_read(UPR_AUTODJ_CONF);
$djPort = (int)($ad['djport'] ?? 5000);

upr_layout_top('DJ Accounts', 'djs.php', 'Who can connect and go live');
?>
<div class="card">
  <h3>DJ accounts</h3>
  <table>
    <thead><tr><th>DJ</th><th>Name</th><th>Port</th><th>Password</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php if (!$djs): ?><tr><td colspan="6" class="muted">No DJ accounts yet.</td></tr><?php endif; ?>
    <?php foreach ($djs as $d): ?>
      <tr>
        <td class="nm"><?= upr_h((string)($d['user'] ?? '')) ?></td>
        <td class="muted"><?= upr_h((string)($d['name'] ?? '')) ?></td>
        <td class="muted small"><?= (int)($d['port'] ?? 0) ?></td>
        <td class="muted small"><?= !empty($d['hash']) ? 'set' : 'not set' ?></td>
        <td><span class="pill <?= !empty($d['active']) ? 'on' : 'off' ?>"><?= !empty($d['active']) ? 'active' : 'off' ?></span></td>
        <td style="text-align:right;white-space:nowrap">
          <button class="btn sm ghost" type="button" data-edit="<?= upr_h((string)($d['id'] ?? '')) ?>">Edit</button>
          <button class="btn sm ghost" data-act="del-dj" data-arg="<?= upr_h((string)($d['id'] ?? '')) ?>" data-confirm="Remove this DJ account?">Delete</button>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <div class="help" style="margin-top:10px">The live source password every DJ connects with is the DJ password on Manage Radio. These records track who has one and on which port.</div>
</div>

<div class="split" style="margin-top:14px">
  <form class="card" id="dj-form">
    <h3 id="dj-form-title">Add a DJ</h3>
    <input type="hidden" name="id" id="dj-id" value="">
    <div class="form">
      <div><label class="f">Login name</label><input type="text" id="dj-user" placeholder="djname" autocomplete="off"></div>
      <div><label class="f">Display name</label><input type="text" id="dj-name" placeholder="DJ Name"></div>
      <div><label class="f">Port</label><input type="number" id="dj-port" min="1" max="65535" value="<?= $djPort ?>"></div>
      <div><label class="f">Password</label><input type="password" id="dj-pass" placeholder="Leave blank to keep" autocomplete="new-password"></div>
      <div class="full"><label class="check"><input type="checkbox" id="dj-active" checked> Active</label></div>
    </div>
    <div style="margin-top:16px;display:flex;gap:8px">
      <button class="btn red" type="submit">Save DJ</button>
      <button class="btn ghost" type="button" id="dj-reset">New DJ</button>
    </div>
  </form>

  <div class="card">
    <h3>Connection details for a DJ</h3>
    <?php $ad = upr_icecast_autodj(); $isIce = $ad !== null; ?>
    <?php if ($isIce): $hp = (int)($ad['harbor_port'] ?? 0); $lp = (string)($ad['live_pass'] ?? ''); ?>
    <table>
      <tr><td class="muted">Server</td><td><?= upr_h(upr_public_host()) ?></td></tr>
      <tr><td class="muted">Port</td><td><?= $hp > 0 ? $hp : 'not set' ?></td></tr>
      <tr><td class="muted">Mount</td><td><code>/live</code></td></tr>
      <tr><td class="muted">Password</td><td><code><?= $lp !== '' ? upr_h($lp) : 'not set' ?></code></td></tr>
      <tr><td class="muted">Encoder</td><td class="muted small">Icecast source: butt, Mixxx, OBS or any Icecast encoder</td></tr>
    </table>
    <p class="muted small" style="margin:12px 0 0">AutoDJ hands the stream over the moment a DJ connects and takes it back when the DJ leaves. Nothing to stop or start by hand.</p>
    <?php else: ?>
    <table>
      <tr><td class="muted">Server</td><td><?= upr_h(upr_public_host()) ?></td></tr>
      <tr><td class="muted">Port</td><td><?= $djPort ?></td></tr>
      <tr><td class="muted">Password</td><td class="muted small">the DJ password from Manage Radio</td></tr>
      <tr><td class="muted">Encoder</td><td class="muted small">SHOUTcast source (SC2 / butt / Mixxx)</td></tr>
    </table>
    <p class="muted small" style="margin:12px 0 0">AutoDJ pauses by itself when a live source connects, and resumes after the source disconnects.</p>
    <?php endif; ?>
  </div>
</div>

<script>
(function(){
  var rows = <?= json_encode(array_values($djs)) ?>;
  var f = {id:document.getElementById('dj-id'),user:document.getElementById('dj-user'),name:document.getElementById('dj-name'),
           port:document.getElementById('dj-port'),pass:document.getElementById('dj-pass'),active:document.getElementById('dj-active')};
  function reset(){ f.id.value=''; f.user.value=''; f.name.value=''; f.pass.value=''; f.port.value='<?= $djPort ?>'; f.active.checked=true; document.getElementById('dj-form-title').textContent='Add a DJ'; }
  document.getElementById('dj-reset').onclick = reset;
  document.querySelectorAll('[data-edit]').forEach(function(b){
    b.onclick = function(){
      var r = rows.filter(function(x){ return String(x.id)===String(b.getAttribute('data-edit')); })[0];
      if(!r) return;
      f.id.value=r.id||''; f.user.value=r.user||''; f.name.value=r.name||''; f.port.value=r.port||'<?= $djPort ?>';
      f.pass.value=''; f.active.checked=!!r.active;
      document.getElementById('dj-form-title').textContent='Edit DJ';
      document.getElementById('dj-form').scrollIntoView({behavior:'smooth',block:'center'});
    };
  });
  document.getElementById('dj-form').onsubmit = function(e){
    e.preventDefault();
    uprApi('save-dj',{id:f.id.value,user:f.user.value.trim(),name:f.name.value.trim(),
      port:parseInt(f.port.value||'8000',10),password:f.pass.value,active:f.active.checked})
      .then(function(j){ uprToast(j.msg,'good'); setTimeout(function(){ location.reload(); },700); })
      .catch(function(err){ uprToast(err.message,'bad'); });
  };
})();
</script>
<?php upr_layout_bottom();
