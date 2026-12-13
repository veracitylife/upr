<?php
declare(strict_types=1);
require_once '/usr/local/dpr/lib/config.php';
require_once '/usr/local/dpr/lib/layout.php';
upr_require_login();

$folders = upr_folders();
$sel = (string)($_GET['f'] ?? '');
if ($sel === '' || !isset($folders[$sel])) $sel = (string)array_key_first($folders);
$files = $sel !== '' ? upr_folder_files($sel) : [];
$totalBytes = 0;
foreach ($files as $f) $totalBytes += (int)$f['size'];

function upr_bytes(int $b): string {
    if ($b >= 1073741824) return round($b / 1073741824, 2) . ' GB';
    if ($b >= 1048576) return round($b / 1048576, 1) . ' MB';
    if ($b >= 1024) return round($b / 1024) . ' KB';
    return $b . ' B';
}

upr_layout_top('Music Files', 'files.php', 'Folders, uploads and cleanup');
?>
<div class="split" style="grid-template-columns:320px 1fr">
  <div class="card">
    <h3>Folders</h3>
    <table>
      <?php if (!$folders): ?><tr><td class="muted">No music folders yet.</td></tr><?php endif; ?>
      <?php foreach ($folders as $n => $cnt): ?>
      <tr>
        <td><a href="files.php?f=<?= urlencode((string)$n) ?>" style="color:<?= $n === $sel ? '#fff' : 'var(--txt)' ?>"><?= upr_h((string)$n) ?></a></td>
        <td style="text-align:right" class="muted small"><?= (int)$cnt ?> files</td>
      </tr>
      <?php endforeach; ?>
    </table>
    <div style="margin-top:16px">
      <label class="f">New folder</label>
      <div style="display:flex;gap:8px">
        <input type="text" id="newfolder" placeholder="Folder name">
        <button class="btn red" id="newfolder-btn">Create</button>
      </div>
    </div>
  </div>

  <div class="card">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:10px">
      <h3 style="margin:0"><?= upr_h($sel !== '' ? $sel : 'No folder') ?> <span class="muted small">(<?= count($files) ?> files &middot; <?= upr_bytes($totalBytes) ?>)</span></h3>
    </div>

    <div class="dropzone" id="dz" style="margin-bottom:14px">
      <input type="file" id="upfile" accept=".mp3,.m4a,.ogg,.flac,.wav" style="display:none">
      <div style="font:600 15px 'Oswald',sans-serif;color:#fff;margin-bottom:4px">Upload audio</div>
      <div class="small">Drop an MP3 here or click to pick one. Files land in <strong><?= upr_h($sel ?: 'pick a folder') ?></strong>.</div>
      <div class="small" id="upstate" style="margin-top:8px"></div>
    </div>

    <table>
      <thead><tr><th>File</th><th style="width:90px">Size</th><th style="width:150px">Added</th><th style="width:70px"></th></tr></thead>
      <tbody>
      <?php if (!$files): ?><tr><td colspan="4" class="muted">This folder is empty.</td></tr><?php endif; ?>
      <?php foreach ($files as $f): ?>
        <tr>
          <td class="nm"><?= upr_h($f['file']) ?></td>
          <td class="muted small"><?= upr_bytes((int)$f['size']) ?></td>
          <td class="muted small"><?= date('M j, Y', (int)$f['mtime']) ?></td>
          <td><button class="btn sm ghost" data-act="file-delete" data-extra="<?= upr_h(json_encode(['folder'=>$sel,'file'=>$f['file']])) ?>" data-confirm="Delete <?= upr_h($f['file']) ?> from disk? Playlists that list it will skip it.">Delete</button></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<script>
(function(){
  var FOLDER = <?= json_encode($sel) ?>;
  var CSRF = (window.UPR && UPR.csrf) || '';
  document.getElementById('newfolder-btn').onclick = function(){
    var n = document.getElementById('newfolder').value.trim();
    if(!n) return;
    uprApi('folder-create',{name:n}).then(function(j){
      uprToast(j.msg,'good'); setTimeout(function(){ location.href='files.php?f='+encodeURIComponent(n); },700);
    }).catch(function(e){ uprToast(e.message,'bad'); });
  };

  var dz = document.getElementById('dz'), inp = document.getElementById('upfile'), out = document.getElementById('upstate');
  if(!FOLDER){ inp.disabled = true; return; }
  dz.onclick = function(){ inp.click(); };
  dz.addEventListener('dragover', function(e){ e.preventDefault(); dz.classList.add('hover'); });
  dz.addEventListener('dragleave', function(){ dz.classList.remove('hover'); });
  dz.addEventListener('drop', function(e){
    e.preventDefault(); dz.classList.remove('hover');
    if(e.dataTransfer.files && e.dataTransfer.files.length) send(e.dataTransfer.files[0]);
  });
  inp.onchange = function(){ if(inp.files && inp.files[0]) send(inp.files[0]); };

  function send(file){
    var fd = new FormData();
    fd.append('action','file-upload');
    fd.append('folder',FOLDER);
    fd.append('file',file);
    out.textContent = 'Uploading ' + file.name + ' (' + Math.round(file.size/1048576*10)/10 + ' MB)...';
    fetch('api/panel.php',{method:'POST',credentials:'same-origin',headers:{'X-CSRF':CSRF},body:fd})
      .then(function(r){ return r.text(); })
      .then(function(t){
        var j; try{ j = JSON.parse(t); }catch(e){ throw new Error('Bad response: '+t.slice(0,160)); }
        if(j.error) throw new Error(j.error);
        out.textContent = j.msg || 'Uploaded';
        setTimeout(function(){ location.reload(); }, 800);
      })
      .catch(function(e){ out.textContent = ''; uprToast(e.message,'bad'); });
  }
})();
</script>
<?php upr_layout_bottom();
