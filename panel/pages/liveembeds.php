<?php
declare(strict_types=1);
require_once '/usr/local/dpr/lib/config.php';
require_once '/usr/local/dpr/lib/layout.php';
upr_require_login();

$state = upr_state();
$L = array_merge(['yt_url'=>'','yt_enabled'=>false,'fb_url'=>'','fb_enabled'=>false,
                  'dj_widget'=>false,'voice_pro'=>'off','mic'=>false,'change_title'=>false],
                 (array)($state['live'] ?? []));
$stream = UPR_PUBLIC_URL . '/listen/stream';

function upr_yt_id(string $u): string {
    if (preg_match('~(?:v=|youtu\.be/|live/|embed/)([A-Za-z0-9_-]{11})~', $u, $m)) return $m[1];
    return '';
}
upr_layout_top('Live Streams', 'liveembeds.php', 'YouTube and Facebook simulcast, DJ widget, microphone');
?>
<div class="grid g2">
  <div class="card">
    <h3>Live stream links</h3>
    <div class="form">
      <div class="full"><label class="f">YouTube live URL</label><input id="l-yt" placeholder="https://youtube.com/watch?v=..." value="<?= upr_h($L['yt_url']) ?>"></div>
      <div><label class="f">Show YouTube</label><label class="check"><input type="checkbox" id="l-yt-on" <?= !empty($L['yt_enabled']) ? 'checked' : '' ?>> Enabled</label></div>
      <div class="full"><label class="f">Facebook live URL</label><input id="l-fb" placeholder="https://facebook.com/.../videos/..." value="<?= upr_h($L['fb_url']) ?>"></div>
      <div><label class="f">Show Facebook</label><label class="check"><input type="checkbox" id="l-fb-on" <?= !empty($L['fb_enabled']) ? 'checked' : '' ?>> Enabled</label></div>
      <div><label class="f">Show Live DJ widget</label><label class="check"><input type="checkbox" id="l-dj" <?= !empty($L['dj_widget']) ? 'checked' : '' ?>> Enabled</label></div>
      <div><label class="f">Allow microphone</label><label class="check"><input type="checkbox" id="l-mic" <?= !empty($L['mic']) ? 'checked' : '' ?>> Enabled</label></div>
      <div><label class="f">Change song title on air</label><label class="check"><input type="checkbox" id="l-title" <?= !empty($L['change_title']) ? 'checked' : '' ?>> Enabled</label></div>
      <div><label class="f">Voice processing</label><select id="l-vp">
        <?php foreach (['off'=>'Off','subtle'=>'Subtle','aggressive'=>'Aggressive'] as $k=>$v): ?><option value="<?= $k ?>" <?= ($L['voice_pro'] ?? 'off') === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?>
      </select><div class="help">Applied by the encoder when a DJ connects.</div></div>
    </div>
    <div style="margin-top:16px"><button class="btn red" onclick="uprSaveLive()">Save live settings</button></div>
  </div>

  <div class="card">
    <h3>Embeds</h3>
    <?php $yt = upr_yt_id((string)$L['yt_url']); ?>
    <label class="f">YouTube</label>
    <?php if ($yt !== ''): ?>
      <div style="aspect-ratio:16/9;background:#000;border-radius:8px;overflow:hidden;margin-bottom:8px">
        <iframe width="100%" height="100%" src="https://www.youtube.com/embed/<?= upr_h($yt) ?>" frameborder="0" allowfullscreen></iframe></div>
      <textarea rows="3" readonly style="width:100%;font:12px ui-monospace,monospace" onclick="this.select()">&lt;iframe width="640" height="360" src="https://www.youtube.com/embed/<?= upr_h($yt) ?>" frameborder="0" allowfullscreen&gt;&lt;/iframe&gt;</textarea>
    <?php else: ?><p class="muted small">Add a YouTube live URL to get the embed code.</p><?php endif; ?>
    <label class="f" style="margin-top:14px">Facebook</label>
    <?php if (!empty($L['fb_url'])): ?>
      <textarea rows="3" readonly style="width:100%;font:12px ui-monospace,monospace" onclick="this.select()">&lt;div class="fb-video" data-href="<?= upr_h($L['fb_url']) ?>" data-show-text="false"&gt;&lt;/div&gt;&lt;script async defer src="https://connect.facebook.net/en_US/sdk.js#xfbml=1&amp;version=v18.0"&gt;&lt;/script&gt;</textarea>
    <?php else: ?><p class="muted small">Add a Facebook live URL to get the embed code.</p><?php endif; ?>
    <label class="f" style="margin-top:14px">Audio only</label>
    <textarea rows="2" readonly style="width:100%;font:12px ui-monospace,monospace" onclick="this.select()">&lt;audio controls src="<?= upr_h($stream) ?>"&gt;&lt;/audio&gt;</textarea>
  </div>
</div>
<script>
function uprSaveLive(){
  uprApi('save-live', {
    yt_url: document.getElementById('l-yt').value,
    yt_enabled: document.getElementById('l-yt-on').checked ? 1 : 0,
    fb_url: document.getElementById('l-fb').value,
    fb_enabled: document.getElementById('l-fb-on').checked ? 1 : 0,
    dj_widget: document.getElementById('l-dj').checked ? 1 : 0,
    mic: document.getElementById('l-mic').checked ? 1 : 0,
    change_title: document.getElementById('l-title').checked ? 1 : 0,
    voice_pro: document.getElementById('l-vp').value
  }).then(function(j){ uprToast(j.msg || 'Saved','good'); setTimeout(function(){ location.reload(); }, 700); })
    .catch(function(e){ uprToast(e.message,'bad'); });
}
</script>
<?php upr_layout_bottom();
