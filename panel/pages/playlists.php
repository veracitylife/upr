<?php
declare(strict_types=1);
require_once '/usr/local/dpr/lib/config.php';
require_once '/usr/local/dpr/lib/layout.php';
upr_require_login();

$pls      = upr_playlists();
$folders  = upr_folders();
$ad       = upr_conf_read(UPR_AUTODJ_CONF);
$activePl = preg_replace('/\.lst$/', '', basename((string)($ad['playlistfile'] ?? '')));
$sel = (string)($_GET['p'] ?? '');
if ($sel === '' || !isset($pls[$sel])) {
    $sel = ($activePl !== '' && isset($pls[$activePl])) ? $activePl : (string)array_key_first($pls);
}
$tracks = $sel !== '' ? upr_playlist_tracks($sel) : [];

upr_layout_top('Playlists', 'playlists.php', 'Build, order and switch what the AutoDJ plays');
?>
<div class="tabs">
  <a href="manage.php">Manage Radio</a>
  <a href="playlists.php" class="active">Playlists</a>
  <a href="schedule.php">Scheduled List</a>
  <a href="intervals.php">Playlist Intervals</a>
  <a href="autodj.php">Manage AutoDJ</a>
</div>

<div class="split" style="grid-template-columns:360px 1fr">
  <div class="card">
    <h3>Playlists</h3>
    <table>
      <?php if (!$pls): ?><tr><td class="muted">No playlists yet.</td></tr><?php endif; ?>
      <?php foreach ($pls as $n => $p): ?>
      <tr>
        <td>
          <a href="playlists.php?p=<?= urlencode((string)$n) ?>" style="color:<?= $n === $sel ? '#fff' : 'var(--txt)' ?>;font-weight:<?= $n === $sel ? '600' : '400' ?>"><?= upr_h((string)$n) ?></a>
          <?php if (strcasecmp((string)$n, $activePl) === 0): ?><span class="pill on" style="margin-left:6px">live</span><?php endif; ?>
        </td>
        <td style="text-align:right" class="muted small"><?= (int)$p['count'] ?><?= $p['missing'] ? ' <span class="err">(' . (int)$p['missing'] . ' missing)</span>' : '' ?></td>
        <td style="width:1%"><button class="btn sm ghost" data-act="pl-set-active" data-arg="<?= upr_h((string)$n) ?>" data-confirm="Make <?= upr_h((string)$n) ?> the playlist AutoDJ plays? It restarts AutoDJ.">Play</button></td>
      </tr>
      <?php endforeach; ?>
    </table>
    <div style="margin-top:16px">
      <label class="f">New playlist</label>
      <div style="display:flex;gap:8px">
        <input type="text" id="newpl" placeholder="Name (letters, numbers, dash)">
        <button class="btn red" id="newpl-btn">Create</button>
      </div>
      <div class="help">Empty playlists do nothing until you add tracks.</div>
    </div>
  </div>

  <div class="card">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:10px">
      <h3 style="margin:0"><?= upr_h($sel !== '' ? $sel : 'No playlist') ?> <span class="muted small">(<?= count($tracks) ?> tracks)</span></h3>
      <div style="display:flex;gap:8px;flex-wrap:wrap">
        <select id="folder-pick" style="max-width:220px">
          <option value="">Add from folder&hellip;</option>
          <?php foreach ($folders as $f => $cnt): ?>
          <option value="<?= upr_h((string)$f) ?>"><?= upr_h((string)$f) ?> (<?= (int)$cnt ?>)</option>
          <?php endforeach; ?>
        </select>
        <button class="btn sm" id="add-folder-btn">Add</button>
        <?php if ($sel !== ''): ?>
        <button class="btn sm red" data-act="pl-delete" data-arg="<?= upr_h($sel) ?>" data-confirm="Delete the playlist <?= upr_h($sel) ?>? The music files stay on disk.">Delete</button>
        <?php endif; ?>
      </div>
    </div>

    <?php if (!$tracks): ?>
      <p class="muted">This playlist is empty. Use Add from folder to fill it.</p>
    <?php else: ?>
    <p class="help" style="margin:0 0 8px">Drag the handle to reorder. Press Save order when you are happy with the list.</p>
    <table class="drag" id="track-table">
      <thead><tr><th style="width:26px"></th><th style="width:40px">#</th><th>Track</th><th style="width:80px"></th></tr></thead>
      <tbody>
      <?php $i = 0; foreach ($tracks as $t): $i++; ?>
        <tr draggable="true" data-path="<?= upr_h($t['path']) ?>">
          <td class="handle">&#8942;&#8942;</td>
          <td class="muted"><?= $i ?></td>
          <td><div class="nm"><?= upr_h($t['name']) ?></div><div class="pth"><?= upr_h(dirname($t['path'])) ?><?= $t['exists'] ? '' : ' <span class="err">(missing)</span>' ?></div></td>
          <td><button class="btn sm ghost track-del" type="button">Remove</button></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <div style="margin-top:14px;display:flex;gap:10px;align-items:center">
      <button class="btn red" id="save-order" type="button">Save order</button>
      <span class="muted small" id="order-state"></span>
    </div>
    <?php endif; ?>
  </div>
</div>

<script>
(function(){
  var PL = <?= json_encode($sel) ?>;
  var newBtn = document.getElementById('newpl-btn');
  if (newBtn) newBtn.onclick = function(){
    var n = document.getElementById('newpl').value.trim();
    if(!n) return;
    uprApi('pl-create',{name:n}).then(function(j){
      uprToast(j.msg,'good');
      setTimeout(function(){ location.href='playlists.php?p='+encodeURIComponent(n); },600);
    }).catch(function(e){ uprToast(e.message,'bad'); });
  };
  var addBtn = document.getElementById('add-folder-btn');
  if (addBtn) addBtn.onclick = function(){
    var f = document.getElementById('folder-pick').value;
    if(!f) return uprToast('Pick a folder first','bad');
    uprApi('pl-add-from-folder',{name:PL,folder:f}).then(function(j){
      uprToast(j.msg,'good'); setTimeout(function(){ location.reload(); },700);
    }).catch(function(e){ uprToast(e.message,'bad'); });
  };

  var tb = document.querySelector('#track-table tbody');
  if(!tb) return;
  var dirty = false, dragRow = null;
  function markDirty(){ dirty = true; var el=document.getElementById('order-state'); if(el) el.textContent='Unsaved changes'; }
  tb.addEventListener('dragstart', function(e){
    var tr = e.target.closest('tr'); if(!tr) return;
    dragRow = tr; tr.classList.add('dragging'); e.dataTransfer.effectAllowed='move';
    try{ e.dataTransfer.setData('text/plain','x'); }catch(_){}
  });
  tb.addEventListener('dragend', function(){
    if(dragRow){ dragRow.classList.remove('dragging'); dragRow=null; }
    Array.prototype.forEach.call(tb.querySelectorAll('tr'), function(r){ r.classList.remove('drop-hint'); });
  });
  tb.addEventListener('dragover', function(e){
    e.preventDefault();
    var tr = e.target.closest('tr');
    if(!tr || tr===dragRow) return;
    Array.prototype.forEach.call(tb.querySelectorAll('tr'), function(r){ r.classList.remove('drop-hint'); });
    tr.classList.add('drop-hint');
    var rect = tr.getBoundingClientRect();
    var before = (e.clientY - rect.top) < rect.height/2;
    tb.insertBefore(dragRow, before ? tr : tr.nextSibling);
    markDirty();
  });
  tb.addEventListener('click', function(e){
    var b = e.target.closest('.track-del'); if(!b) return;
    var tr = b.closest('tr'); tr.parentNode.removeChild(tr); markDirty();
  });
  var save = document.getElementById('save-order');
  if (save) save.onclick = function(){
    var paths = Array.prototype.map.call(tb.querySelectorAll('tr'), function(r){ return r.getAttribute('data-path'); });
    uprApi('pl-save-tracks',{name:PL,paths:paths}).then(function(j){
      dirty=false; document.getElementById('order-state').textContent='Saved'; uprToast(j.msg,'good');
    }).catch(function(e){ uprToast(e.message,'bad'); });
  };
  window.addEventListener('beforeunload', function(e){ if(dirty){ e.preventDefault(); e.returnValue=''; } });
})();
</script>
<?php upr_layout_bottom();
