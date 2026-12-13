<?php
declare(strict_types=1);
require_once '/usr/local/dpr/lib/config.php';
require_once '/usr/local/dpr/lib/layout.php';
upr_require_login();

$s = upr_state();
$pls = upr_playlists();
$schedules = $s['schedules'] ?? [];
usort($schedules, static fn($a, $b) => strcmp((string)($a['start'] ?? ''), (string)($b['start'] ?? '')));

$jingles = [];
foreach (glob(UPR_JINGLE_DIR . '/*.{mp3,MP3,m4a,ogg,wav}', GLOB_BRACE) ?: [] as $f) $jingles[] = basename($f);

upr_layout_top('Scheduled List', 'schedule.php', 'Time windows that switch the AutoDJ playlist');
?>
<div class="tabs">
  <a href="manage.php">Manage Radio</a>
  <a href="playlists.php">Playlists</a>
  <a href="schedule.php" class="active">Scheduled List</a>
  <a href="intervals.php">Playlist Intervals</a>
  <a href="autodj.php">Manage AutoDJ</a>
</div>

<div class="card">
  <h3>Active schedules</h3>
  <table>
    <thead><tr><th>Name</th><th>Playlist</th><th>Type</th><th>Start</th><th>End</th><th>Mode</th><th>Jingle</th><th>Repeat</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php if (!$schedules): ?>
      <tr><td colspan="10" class="muted">No schedules yet. Add one below.</td></tr>
    <?php endif; ?>
    <?php foreach ($schedules as $row): ?>
      <tr>
        <td class="nm"><?= upr_h((string)($row['name'] ?? '')) ?></td>
        <td><?= upr_h((string)($row['playlist'] ?? '')) ?></td>
        <td class="muted small"><?= upr_h((string)($row['type'] ?? 'standard')) ?></td>
        <td class="muted small"><?= upr_h((string)($row['start'] ?? '')) ?></td>
        <td class="muted small"><?= upr_h((string)($row['end'] ?? '')) ?></td>
        <td class="muted small"><?= upr_h((string)($row['mode'] ?? '')) ?></td>
        <td class="muted small"><?= upr_h((string)($row['jingle'] ?? '')) ?></td>
        <td class="muted small"><?= upr_h((string)($row['repeat'] ?? '')) ?></td>
        <td><span class="pill <?= !empty($row['active']) ? 'on' : 'off' ?>"><?= !empty($row['active']) ? 'active' : 'off' ?></span></td>
        <td style="text-align:right;white-space:nowrap">
          <button class="btn sm ghost" type="button" data-edit="<?= upr_h((string)($row['id'] ?? '')) ?>">Edit</button>
          <button class="btn sm ghost" data-act="del-schedule" data-arg="<?= upr_h((string)($row['id'] ?? '')) ?>" data-confirm="Remove this schedule?">Delete</button>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <div class="help" style="margin-top:10px">The panel's scheduler checks these every minute and switches the AutoDJ playlist when a window opens or closes. Daily and weekly repeat use the clock times from Start and End.</div>
</div>

<div class="card" style="margin-top:14px">
  <h3 id="form-title">Add a schedule</h3>
  <form id="sch-form">
    <input type="hidden" name="id" id="sch-id" value="">
    <div class="form">
      <div><label class="f">Name</label><input type="text" name="name" id="sch-name" placeholder="Friday night show"></div>
      <div><label class="f">Playlist</label>
        <select name="playlist" id="sch-playlist">
          <?php foreach ($pls as $n => $p): ?><option value="<?= upr_h((string)$n) ?>"><?= upr_h((string)$n) ?> (<?= (int)$p['count'] ?>)</option><?php endforeach; ?>
        </select>
      </div>
      <div><label class="f">Type</label>
        <select name="type" id="sch-type">
          <option value="standard">Standard (play this playlist)</option>
          <option value="interval">Interval (insert between songs)</option>
          <option value="introoutro">Intro / Outro jingle</option>
        </select>
      </div>
      <div><label class="f">Play mode</label>
        <select name="mode" id="sch-mode">
          <option value="shuffle">Shuffle</option>
          <option value="ordered">In order</option>
          <option value="loop">Loop one track</option>
        </select>
      </div>
      <div><label class="f">Start</label><input type="datetime-local" name="start" id="sch-start"></div>
      <div><label class="f">End</label><input type="datetime-local" name="end" id="sch-end"></div>
      <div><label class="f">Jingle (optional)</label>
        <select name="jingle" id="sch-jingle">
          <option value="">None</option>
          <?php foreach ($jingles as $j): ?><option value="<?= upr_h($j) ?>"><?= upr_h($j) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div><label class="f">Repeat</label>
        <select name="repeat" id="sch-repeat">
          <option value="once">Once</option>
          <option value="daily">Every day</option>
          <option value="weekly">Every week</option>
          <option value="always">Always</option>
        </select>
      </div>
      <div class="full"><label class="check"><input type="checkbox" name="active" id="sch-active" checked> Active</label></div>
    </div>
    <div style="margin-top:16px;display:flex;gap:8px">
      <button class="btn red" type="submit">Save schedule</button>
      <button class="btn ghost" type="button" id="sch-reset">New schedule</button>
    </div>
  </form>
</div>

<script>
(function(){
  var rows = <?= json_encode(array_values($schedules)) ?>;
  var f = {
    id:document.getElementById('sch-id'), name:document.getElementById('sch-name'),
    playlist:document.getElementById('sch-playlist'), type:document.getElementById('sch-type'),
    mode:document.getElementById('sch-mode'), start:document.getElementById('sch-start'),
    end:document.getElementById('sch-end'), jingle:document.getElementById('sch-jingle'),
    repeat:document.getElementById('sch-repeat'), active:document.getElementById('sch-active')
  };
  function reset(){
    f.id.value=''; f.name.value=''; f.start.value=''; f.end.value=''; f.jingle.value='';
    f.active.checked=true; f.type.value='standard'; f.mode.value='shuffle'; f.repeat.value='once';
    document.getElementById('form-title').textContent='Add a schedule';
  }
  document.getElementById('sch-reset').onclick = reset;
  document.querySelectorAll('[data-edit]').forEach(function(b){
    b.onclick = function(){
      var id = b.getAttribute('data-edit');
      var r = rows.filter(function(x){ return String(x.id)===String(id); })[0];
      if(!r) return;
      f.id.value = r.id || ''; f.name.value = r.name || '';
      if(r.playlist) f.playlist.value = r.playlist;
      f.type.value = r.type || 'standard'; f.mode.value = r.mode || 'shuffle';
      f.start.value = r.start || ''; f.end.value = r.end || '';
      if(r.jingle) f.jingle.value = r.jingle;
      f.repeat.value = r.repeat || 'once'; f.active.checked = !!r.active;
      document.getElementById('form-title').textContent = 'Edit schedule';
      document.getElementById('sch-form').scrollIntoView({behavior:'smooth',block:'center'});
    };
  });
  document.getElementById('sch-form').onsubmit = function(e){
    e.preventDefault();
    uprApi('save-schedule',{
      id:f.id.value, name:f.name.value.trim() || 'Schedule',
      playlist:f.playlist.value, type:f.type.value, mode:f.mode.value,
      start:f.start.value, end:f.end.value, jingle:f.jingle.value,
      repeat:f.repeat.value, active:f.active.checked
    }).then(function(j){ uprToast(j.msg,'good'); setTimeout(function(){ location.reload(); },700); })
      .catch(function(err){ uprToast(err.message,'bad'); });
  };
})();
</script>
<?php upr_layout_bottom();
