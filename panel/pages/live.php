<?php
declare(strict_types=1);
require_once '/usr/local/dpr/lib/config.php';
require_once '/usr/local/dpr/lib/layout.php';
upr_require_login();

$s = upr_state();
$live = array_merge([
  'yt_url'=>'', 'yt_enabled'=>false, 'fb_url'=>'', 'fb_enabled'=>false,
  'dj_widget'=>false, 'voice_pro'=>'off', 'mic'=>false, 'change_title'=>false,
], $s['live'] ?? []);

upr_layout_top('Live Settings', 'live.php', 'On-air extras for live shows and live streams');
?>
<form class="card" id="live-form">
  <h3>On-air extras</h3>
  <div class="split">
    <div>
      <div class="form" style="grid-template-columns:1fr">
        <div>
          <label class="check"><input type="checkbox" id="l-djwidget" <?= !empty($live['dj_widget']) ? 'checked' : '' ?>> Show Live DJ widget on the site</label>
          <div class="help">Adds the DJ avatar and now-playing bar while a live source is connected.</div>
        </div>
        <div>
          <label class="check"><input type="checkbox" id="l-mic" <?= !empty($live['mic']) ? 'checked' : '' ?>> Enable say-microphone requests</label>
          <div class="help">Lets listeners send a short mic request to the live DJ.</div>
        </div>
        <div>
          <label class="check"><input type="checkbox" id="l-changetitle" <?= !empty($live['change_title']) ? 'checked' : '' ?>> Let the DJ change the on-air song title</label>
          <div class="help">The DJ session can push its own title to every player.</div>
        </div>
        <div>
          <label class="f">Voice processing</label>
          <select id="l-voice">
            <?php foreach (['off'=>'Off','subtle'=>'Subtle','aggressive'=>'Aggressive'] as $v=>$l): ?>
            <option value="<?= $v ?>" <?= ($live['voice_pro'] ?? 'off') === $v ? 'selected' : '' ?>><?= $l ?></option>
            <?php endforeach; ?>
          </select>
          <div class="help">Applies to the live DJ source only, never to AutoDJ tracks.</div>
        </div>
      </div>
    </div>
    <div>
      <label class="f">YouTube live URL</label>
      <input type="url" id="l-yt" value="<?= upr_h((string)$live['yt_url']) ?>" placeholder="https://youtube.com/watch?v=...">
      <label class="check" style="margin-top:10px"><input type="checkbox" id="l-yton" <?= !empty($live['yt_enabled']) ? 'checked' : '' ?>> Show YouTube live on the site</label>
      <div style="margin-top:16px">
        <label class="f">Facebook live URL</label>
        <input type="url" id="l-fb" value="<?= upr_h((string)$live['fb_url']) ?>" placeholder="https://facebook.com/.../videos/...">
        <label class="check" style="margin-top:10px"><input type="checkbox" id="l-fbon" <?= !empty($live['fb_enabled']) ? 'checked' : '' ?>> Show Facebook live on the site</label>
      </div>
    </div>
  </div>
  <div style="margin-top:18px"><button class="btn red" type="submit">Save live settings</button></div>
</form>

<div class="card" style="margin-top:14px">
  <h3>Quick on-air title</h3>
  <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
    <input type="text" id="live-title" placeholder="Artist - Song" style="max-width:340px">
    <button class="btn" id="live-title-btn">Set title</button>
    <span class="muted small">Pushes the title to every player right away. AutoDJ replaces it on the next track.</span>
  </div>
</div>

<script>
(function(){
  function chk(id){ return document.getElementById(id).checked; }
  document.getElementById('live-form').onsubmit = function(e){
    e.preventDefault();
    uprApi('save-live',{
      yt_url:document.getElementById('l-yt').value.trim(), yt_enabled:chk('l-yton'),
      fb_url:document.getElementById('l-fb').value.trim(), fb_enabled:chk('l-fbon'),
      dj_widget:chk('l-djwidget'), voice_pro:document.getElementById('l-voice').value,
      mic:chk('l-mic'), change_title:chk('l-changetitle')
    }).then(function(j){ uprToast(j.msg,'good'); }).catch(function(err){ uprToast(err.message,'bad'); });
  };
  document.getElementById('live-title-btn').onclick = function(){
    var t = document.getElementById('live-title').value.trim();
    if(!t) return uprToast('Type a title first','bad');
    uprApi('set-title',{title:t}).then(function(j){ uprToast(j.msg,'good'); }).catch(function(err){ uprToast(err.message,'bad'); });
  };
})();
</script>
<?php upr_layout_bottom();