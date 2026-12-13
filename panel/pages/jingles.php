<?php
declare(strict_types=1);
require_once '/usr/local/dpr/lib/config.php';
require_once '/usr/local/dpr/lib/layout.php';
upr_require_login();

$dir = UPR_JINGLE_DIR;
if (!is_dir($dir)) @mkdir($dir, 0775, true);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    upr_csrf_check();
    $do = (string)($_POST['do'] ?? '');
    if ($do === 'delete') {
        $f = basename((string)($_POST['file'] ?? ''));
        if ($f !== '' && is_file($dir . '/' . $f)) { @unlink($dir . '/' . $f); flash_set('good', 'Removed ' . $f . '.'); }
        else flash_set('bad', 'That file is not there.');
    } else {
        $up = $_FILES['audio'] ?? null;
        $allowed = ['mp3','wav','ogg','m4a','aac'];
        if (!$up || ($up['error'] ?? 1) !== UPLOAD_ERR_OK) {
            flash_set('bad', 'No audio arrived.');
        } elseif (($up['size'] ?? 0) > 25 * 1024 * 1024) {
            flash_set('bad', 'Keep jingles under 25 MB.');
        } else {
            $ext = strtolower(pathinfo((string)$up['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, $allowed, true)) {
                flash_set('bad', 'Use MP3, WAV, OGG, M4A or AAC.');
            } else {
                $base = preg_replace('/[^A-Za-z0-9._ -]/', '', pathinfo((string)$up['name'], PATHINFO_FILENAME));
                $base = trim($base) === '' ? 'jingle' : trim($base);
                $name = $base . '.' . $ext;
                $n = 1;
                while (is_file($dir . '/' . $name)) { $name = $base . '-' . (++$n) . '.' . $ext; }
                if (@move_uploaded_file($up['tmp_name'], $dir . '/' . $name)) flash_set('good', 'Added ' . $name . '.');
                else flash_set('bad', 'Could not store the file.');
            }
        }
    }
    header('Location: jingles.php'); exit;
}

$files = [];
foreach (glob($dir . '/*.{mp3,MP3,wav,ogg,m4a,aac}', GLOB_BRACE) ?: [] as $f) {
    $files[] = ['name'=>basename($f), 'size'=>filesize($f), 'mtime'=>filemtime($f)];
}
usort($files, static fn($a,$b) => strcasecmp($a['name'], $b['name']));
$state = upr_state();
$ivs = (array)($state['intervals'] ?? []);
upr_layout_top('Jingles / IDs / AD', 'jingles.php', 'Station IDs, ad spots and intro or outro clips');
?>
<div class="grid g2">
  <form class="card" method="post" enctype="multipart/form-data" action="jingles.php">
    <h3>Add a jingle</h3>
    <input type="hidden" name="_csrf" value="<?= upr_csrf() ?>">
    <input type="hidden" name="do" value="upload">
    <label class="f">Audio file</label>
    <input type="file" name="audio" accept="audio/mpeg,audio/wav,audio/ogg,audio/mp4" required>
    <div class="help">MP3, WAV, OGG, M4A or AAC up to 25 MB. Files land in <?= upr_h($dir) ?>.</div>
    <div style="margin-top:14px"><button class="btn red" type="submit">Upload</button></div>
  </form>
  <div class="card">
    <h3>How they play</h3>
    <p class="help">Point a Playlist Interval at one of these files and the AutoDJ plays it between songs, at a fixed clock time, or as an intro or outro.</p>
    <p class="help">Intervals configured: <strong><?= count($ivs) ?></strong> &middot; <a href="intervals.php">Playlist Intervals</a></p>
  </div>
</div>
<div class="card" style="margin-top:14px">
  <h3>Library (<?= count($files) ?>)</h3>
  <?php if (!$files): ?><p class="muted">No jingles yet.</p><?php else: ?>
  <table><thead><tr><th>File</th><th style="width:90px">Size</th><th style="width:150px">Added</th><th style="width:70px"></th></tr></thead><tbody>
  <?php foreach ($files as $f): ?>
    <tr><td><?= upr_h($f['name']) ?></td><td><?= number_format($f['size']/1048576, 2) ?> MB</td><td><?= date('Y-m-d H:i', $f['mtime']) ?></td>
      <td><form method="post" action="jingles.php" onsubmit="return confirm('Delete this jingle?')">
        <input type="hidden" name="_csrf" value="<?= upr_csrf() ?>"><input type="hidden" name="do" value="delete">
        <input type="hidden" name="file" value="<?= upr_h($f['name']) ?>"><button class="btn ghost sm" type="submit">Delete</button></form></td></tr>
  <?php endforeach; ?></tbody></table>
  <?php endif; ?>
</div>
<?php upr_layout_bottom();
