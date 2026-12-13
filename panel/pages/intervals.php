<?php
declare(strict_types=1);
require_once '/usr/local/dpr/lib/config.php';
require_once '/usr/local/dpr/lib/layout.php';
upr_require_login();

$s = upr_state();
$pls = upr_playlists();
$intervals = $s['jingles'] ?? [];
$ad = upr_conf_read(UPR_AUTODJ_CONF);

upr_layout_top('Playlist Intervals', 'intervals.php', 'Drop another playlist in every so many songs or minutes');
?>
<div class="tabs">
  <a href="manage.php">Manage Radio</a>
  <a href="playlists.php">Playlists</a>
  <a href="schedule.php">Scheduled List</a>
  <a href="intervals.php" class="active">Playlist Intervals</a>
  <a href="autodj.php">Manage AutoDJ</a>
</div>

<div class="card">
  <h3>Intervals</h3>
  <table>
    <thead><tr><th>Playlist</th><th>Every</th><th>Type</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php if (!$intervals): ?>
      <tr><td colspan="5" class="muted">No intervals yet. Add one below.</td></tr>
    <?php endif; ?>
    <?php foreach ($intervals as $row): ?>
      <tr>
        <td class="nm"><?= upr_h((string)($row['playlist'] ?? '')) ?></td>
        <td class="muted"><?= (int)($row['every'] ?? 1) ?> <?= upr_h((string)($row['unit'] ?? 'songs')) ?></td>
        <td class="muted small"><?= upr_h((string)($row['stype'] ?? 'interval')) ?></td>
        <td><span class="pill <?= !empty($row['active']) ? 'on' : 'off' ?>"><?= !empty($row['active']) ? 'active' : 'off' ?></span></td>
        <td style="text-align:right;white-space:nowrap">
          <button class="btn sm ghost" type="button" data-edit="<?= upr_h((string)($row['id'] ?? '')) ?>">Edit</button>
          <button class="btn sm ghost" data-act="del-interval" data-arg="<?= upr_h((string)($row['id'] ?? '')) ?>" data-confirm="Remove this interval?">Delete</button>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <div class="help" style="margin-top:10px">The scheduler builds a merged playlist from the base playlist plus these inserts and points AutoDJ at it. Song counts are exact; minute counts are converted using the average track length from the base playlist.</div>
</div>

<div class="card" style="margin-top:14px">
  <h3 id="form-title">Add an interval</h3>
  <form id="int-form">
    <input type="hidden" name="id" id="int-id" value="">
    <div class="form">
      <div><label class="f">Playlist to insert</label>
        <select name="playlist" id="int-playlist">
          <?php foreach ($pls as $n => $p): ?><option value="<?= upr_h((string)$n) ?>"><?= upr_h((string)$n) ?> (<?= (int)$p['count'] ?>)</option><?php endforeach; ?>
        </select>
      </div>
      <div><label class="f">Every</label><input type="number" name="every" id="int-every" min="1" value="5"></div>
      <div><label class="f">Unit</label>
        <select name="unit" id="int-unit">
          <option value="songs">Songs</option>
          <option value="minutes">Minutes</option>
        </select>
      </div>
      <div><label class="f">Type</label>
        <select name="stype" id="int-stype">
          <option value="interval">Interval playlist</option>
          <option value="standard">Standard playlist</option>
          <option value="introoutro">Intro / Outro</option>
        </select>
      </div>
      <div class="full"><label class="check"><input type="checkbox" name="active" id="int-active" checked> Active</label></div>
    </div>
    <div style="margin-top:16px;display:flex;gap:8px">
      <button class="btn red" type="submit">Save interval</button>
      <button class="btn ghost" type="button" id="int-reset">New interval</button>
    </div>
  </form>
  <div class="help" style="margin-top:10px">Base playlist AutoDJ uses: <strong><?= upr_h(basename((string)($ad['playlistfile'] ?? 'none'))) ?></strong></div>
</div>

<script>
(function(){
  var rows = <?= json_encode(array_values($intervals)) ?>;
  var f = {
    id:document.getElementById('int-id'), playlist:document.getElementById('int-playlist'),
    every:document.getElementById('int-every'), unit:document.getElementById('int-unit'),
    stype:document.getElementById('int-stype'), active:document.getElementById('int-active')
  };
  function reset(){ f.id.value=''; f.every.value='5'; f.unit.value='songs'; f.stype.value='interval'; f.active.checked=true; document.getElementById('form-title').textContent='Add an interval'; }
  document.getElementById('int-reset').onclick = reset;
  document.querySelectorAll('[data-edit]').forEach(function(b){
    b.onclick = function(){
      var id = b.getAttribute('data-edit');
      var r = rows.filter(function(x){ return String(x.id)===String(id); })[0];
      if(!r) return;
      f.id.value = r.id || '';
      if(r.playlist) f.playlist.value = r.playlist;
      f.every.value = r.every || 5; f.unit.value = r.unit || 'songs';
      f.stype.value = r.stype || 'interval'; f.active.checked = !!r.active;
      document.getElementById('form-title').textContent = 'Edit interval';
      document.getElementById('int-form').scrollIntoView({behavior:'smooth',block:'center'});
    };
  });
  document.getElementById('int-form').onsubmit = function(e){
    e.preventDefault();
    uprApi('save-interval',{
      id:f.id.value, playlist:f.playlist.value, every:parseInt(f.every.value||'1',10),
      unit:f.unit.value, stype:f.stype.value, active:f.active.checked
    }).then(function(j){ uprToast(j.msg,'good'); setTimeout(function(){ location.reload(); },700); })
      .catch(function(err){ uprToast(err.message,'bad'); });
  };
})();
</script>
<?php upr_layout_bottom();
