<?php
declare(strict_types=1);
require_once '/usr/local/dpr/lib/config.php';
require_once '/usr/local/dpr/lib/layout.php';
upr_require_login();

$slots = ['main'=>'Now playing cover','backup'=>'Backup cover','custom'=>'Custom cover'];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    upr_csrf_check();
    $slot = preg_replace('/[^a-z0-9]/', '', (string)($_POST['slot'] ?? 'main')) ?: 'main';
    $act  = (string)($_POST['do'] ?? 'upload');
    if ($act === 'clear') {
        $s = upr_state(); unset($s['covers'][$slot]); upr_state_save($s);
        flash_set('good', 'Cover cleared.');
    } else {
        $up = $_FILES['image'] ?? null;
        if (!$up || ($up['error'] ?? 1) !== UPLOAD_ERR_OK) {
            flash_set('bad', 'No image arrived. Try again with a PNG, JPEG, GIF or WebP under 3 MB.');
        } elseif (($up['size'] ?? 0) > 3 * 1024 * 1024) {
            flash_set('bad', 'Keep cover images under 3 MB.');
        } else {
            $info = @getimagesize($up['tmp_name']);
            $okTypes = [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_GIF, IMAGETYPE_WEBP];
            if (!$info || !in_array($info[2], $okTypes, true)) {
                flash_set('bad', 'That file is not a PNG, JPEG, GIF or WebP image.');
            } else {
                $dir = UPR_STATE_DIR . '/covers';
                if (!is_dir($dir)) @mkdir($dir, 0775, true);
                $ext  = image_type_to_extension($info[2], false);
                $name = $slot . '-' . date('YmdHis') . '.' . $ext;
                if (@move_uploaded_file($up['tmp_name'], $dir . '/' . $name)) {
                    $s = upr_state();
                    $s['covers'][$slot] = $name;
                    upr_state_save($s);
                    flash_set('good', 'Cover saved for ' . $slot . '.');
                } else {
                    flash_set('bad', 'Could not store the image. Check that the radio folder is writable.');
                }
            }
        }
    }
    header('Location: covers.php'); exit;
}

$state = upr_state();
$covers = $state['covers'] ?? [];
upr_layout_top('Cover Images', 'covers.php', 'Artwork shown by the player and the now playing panel');
?>
<div class="grid g3">
<?php foreach ($slots as $slot => $label): ?>
  <div class="card">
    <h3><?= upr_h($label) ?></h3>
    <div style="width:100%;aspect-ratio:1;border-radius:10px;background:#0b0f14 center/cover no-repeat;border:1px solid var(--line2);margin-bottom:12px;background-image:url('<?= upr_h(UPR_BASE) ?>api/cover.php?slot=<?= upr_h($slot) ?>&t=<?= time() ?>')"></div>
    <form method="post" enctype="multipart/form-data" action="covers.php">
      <input type="hidden" name="_csrf" value="<?= upr_csrf() ?>">
      <input type="hidden" name="slot" value="<?= upr_h($slot) ?>">
      <input type="hidden" name="do" value="upload">
      <label class="f">Upload image</label>
      <input type="file" name="image" accept="image/png,image/jpeg,image/gif,image/webp" required>
      <div class="help">Square art works best. Max 3 MB.</div>
      <div style="margin-top:12px;display:flex;gap:8px">
        <button class="btn red" type="submit">Save cover</button>
      </div>
    </form>
    <?php if (!empty($covers[$slot])): ?>
    <form method="post" action="covers.php" style="margin-top:8px">
      <input type="hidden" name="_csrf" value="<?= upr_csrf() ?>">
      <input type="hidden" name="slot" value="<?= upr_h($slot) ?>">
      <input type="hidden" name="do" value="clear">
      <button class="btn ghost" type="submit" onclick="return confirm('Remove this cover?')">Remove</button>
    </form>
    <?php endif; ?>
  </div>
<?php endforeach; ?>
</div>
<div class="card" style="margin-top:14px">
  <h3>Where covers show</h3>
  <p class="help">The main cover appears on the Dashboard and in the player widget when "Show cover art" is on. The backup cover is used when the main one is missing. The custom cover is free for your site.</p>
</div>
<?php upr_layout_bottom();
