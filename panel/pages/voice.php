<?php
declare(strict_types=1);
require_once '/usr/local/dpr/lib/config.php';
require_once '/usr/local/dpr/lib/layout.php';
require_once '/usr/local/dpr/lib/tts.php';
upr_require_login();

$dir = UPR_JINGLE_DIR;
if (!is_dir($dir)) @mkdir($dir, 0775, true);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    upr_csrf_check();
    $do = (string)($_POST['do'] ?? '');
    if ($do === 'delete') {
        $f = basename((string)($_POST['file'] ?? ''));
        if (preg_match('/^voice-[A-Za-z0-9._-]+\.mp3$/', $f) && is_file($dir . '/' . $f)) {
            @unlink($dir . '/' . $f);
            flash_set('good', 'Removed ' . $f . '.');
        } else {
            flash_set('bad', 'That clip is not there.');
        }
    } else {
        $text  = trim((string)($_POST['text'] ?? ''));
        $voice = (string)($_POST['voice'] ?? '');
        $speed = (float)($_POST['speed'] ?? 1.0);
        $label = trim((string)($_POST['label'] ?? ''));
        $r = dpr_tts_speak($text, $voice, $speed);
        if (!$r['ok']) {
            flash_set('bad', (string)$r['error']);
        } else {
            $slug = $label !== '' ? $label : implode('-', array_slice(preg_split('/\s+/', $text) ?: [], 0, 6));
            $slug = strtolower(preg_replace('/[^A-Za-z0-9]+/', '-', $slug) ?? '');
            $slug = trim(substr(trim($slug, '-'), 0, 40), '-');
            if ($slug === '') $slug = 'announcement';
            $name = 'voice-' . $slug . '-' . date('Ymd-His') . '.mp3';
            if (@file_put_contents($dir . '/' . $name, $r['audio']) !== false) {
                @chmod($dir . '/' . $name, 0644);
                flash_set('good', 'Created ' . $name . ' (' . number_format(strlen($r['audio']) / 1024) . ' KB).');
            } else {
                flash_set('bad', 'The audio was made but could not be saved to the jingles folder.');
            }
        }
    }
    header('Location: voice.php');
    exit;
}

$cfg    = dpr_tts_config();
$online = $cfg['enabled'] && $cfg['url'] !== '';
$voices = $online ? dpr_tts_voices() : [];
$online = $online && $voices !== [];

$clips = [];
foreach (glob($dir . '/voice-*.mp3') ?: [] as $f) {
    $clips[] = ['name' => basename($f), 'size' => filesize($f), 'mtime' => filemtime($f)];
}
usort($clips, static fn($a, $b) => $b['mtime'] <=> $a['mtime']);

$preferred = '';
foreach (['af_heart', 'af_bella', 'am_michael', 'bf_emma'] as $want) {
    if (in_array($want, $voices, true)) { $preferred = $want; break; }
}
if ($preferred === '' && $voices) $preferred = $voices[0];

upr_layout_top('Voice Pro', 'voice.php', 'Turn a written script into a station announcement');
?>
<?php if (!$online): ?>
<div class="card">
  <h3>Voice service not available</h3>
  <p class="help">The panel could not reach a text-to-speech service, so clips cannot be generated right now.</p>
  <p class="help">Endpoint configured: <code><?= upr_h($cfg['url'] !== '' ? $cfg['url'] : 'none') ?></code></p>
  <p class="help">Set a url in <code>/etc/dradio/tts.json</code>, or run <code>dradio-tts-discover</code> as root to pick up a local Kokoro container.</p>
</div>
<?php else: ?>
<div class="grid g2">
  <form class="card" method="post" action="voice.php">
    <h3>Write the script</h3>
    <input type="hidden" name="_csrf" value="<?= upr_csrf() ?>">
    <input type="hidden" name="do" value="speak">
    <label class="f">What should it say</label>
    <textarea name="text" rows="5" required maxlength="2000" placeholder="You are listening to Disruptarian Radio."></textarea>
    <div class="help">Up to 2000 characters. Numbers and abbreviations are spoken as written.</div>
    <label class="f">Voice</label>
    <select name="voice">
      <?php foreach ($voices as $v): ?>
      <option value="<?= upr_h($v) ?>"<?= $v === $preferred ? ' selected' : '' ?>><?= upr_h($v) ?></option>
      <?php endforeach; ?>
    </select>
    <label class="f">Speed</label>
    <input type="number" name="speed" value="1.0" min="0.5" max="2.0" step="0.05">
    <label class="f">Name (optional)</label>
    <input type="text" name="label" maxlength="40" placeholder="station-id">
    <div style="margin-top:14px"><button class="btn red" type="submit">Generate clip</button></div>
  </form>
  <div class="card">
    <h3>Where clips go</h3>
    <p class="help">Each clip is saved as <code>voice-*.mp3</code> in <code><?= upr_h($dir) ?></code>, the same folder as your jingles.</p>
    <p class="help">Point a <a href="intervals.php">Playlist Interval</a> at a clip to have the AutoDJ play it between songs, at a fixed time, or as an intro or outro.</p>
    <p class="help">Voices offered: <strong><?= count($voices) ?></strong></p>
  </div>
</div>
<?php endif; ?>
<div class="card" style="margin-top:14px">
  <h3>Generated clips (<?= count($clips) ?>)</h3>
  <?php if (!$clips): ?><p class="muted">Nothing generated yet.</p><?php else: ?>
  <table><thead><tr><th>Clip</th><th style="width:250px">Listen</th><th style="width:90px">Size</th><th style="width:150px">Created</th><th style="width:70px"></th></tr></thead><tbody>
  <?php foreach ($clips as $c): ?>
    <tr>
      <td><?= upr_h($c['name']) ?></td>
      <td><audio controls preload="none" style="width:100%" src="<?= upr_h(UPR_BASE) ?>api/voice.php?play=<?= rawurlencode($c['name']) ?>"></audio></td>
      <td><?= number_format($c['size'] / 1024) ?> KB</td>
      <td><?= date('Y-m-d H:i', $c['mtime']) ?></td>
      <td><form method="post" action="voice.php" onsubmit="return confirm('Delete this clip?')">
        <input type="hidden" name="_csrf" value="<?= upr_csrf() ?>"><input type="hidden" name="do" value="delete">
        <input type="hidden" name="file" value="<?= upr_h($c['name']) ?>"><button class="btn ghost sm" type="submit">Delete</button></form></td>
    </tr>
  <?php endforeach; ?></tbody></table>
  <?php endif; ?>
</div>
<?php upr_layout_bottom();
