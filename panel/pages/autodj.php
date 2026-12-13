<?php
declare(strict_types=1);
require_once '/usr/local/dpr/lib/config.php';
require_once '/usr/local/dpr/lib/layout.php';
upr_require_login();

$ad = upr_conf_read(UPR_AUTODJ_CONF);
$auto = upr_active(UPR_SVC_AUTODJ);
$st = upr_status();
$pls = upr_playlists();
$current = basename((string)($ad['playlistfile'] ?? ''));
$bitrate = (int)($ad['bitrate'] ?? 128000);

upr_layout_top('Manage AutoDJ', 'autodj.php', 'Encoder settings and AutoDJ service');
?>
<div class="tabs">
  <a href="manage.php">Manage Radio</a>
  <a href="playlists.php">Playlists</a>
  <a href="schedule.php">Scheduled List</a>
  <a href="intervals.php">Playlist Intervals</a>
  <a href="autodj.php" class="active">Manage AutoDJ</a>
</div>

<div class="grid g3">
  <div class="card stat <?= $auto ? 'green' : 'red' ?>">
    <h3>AutoDJ service</h3>
    <div class="big" data-live="autodj"><?= $auto ? 'running' : 'stopped' ?></div>
    <div class="lbl">sc_trans &middot; port <?= (int)($ad['djport'] ?? 5000) ?></div>
  </div>
  <div class="card stat">
    <h3>Encoder</h3>
    <div class="big"><?= (int)round($bitrate / 1000) ?>k</div>
    <div class="lbl"><?= upr_h((string)($ad['encoder'] ?? 'mp3')) ?> &middot; <?= upr_h((string)($ad['samplerate'] ?? '44100')) ?> Hz &middot; <?= upr_h((string)($ad['channels'] ?? '2')) ?> ch</div>
  </div>
  <div class="card stat gold">
    <h3>Playing</h3>
    <div class="big" style="font-size:20px"><?= upr_h(preg_replace('/\.lst$/', '', $current) ?: 'none') ?></div>
    <div class="lbl">Playlist file</div>
  </div>
</div>

<div class="split" style="margin-top:14px">
  <form class="card" id="adj-form">
    <h3>AutoDJ settings</h3>
    <div class="form">
      <div><label class="f">Bitrate</label>
        <select name="bitrate" id="a-bitrate">
          <?php foreach ([64000,96000,112000,128000,160000,192000,256000] as $b): ?>
          <option value="<?= $b ?>" <?= $bitrate === $b ? 'selected' : '' ?>><?= (int)($b/1000) ?> kbps</option>
          <?php endforeach; ?>
        </select>
      </div>
      <div><label class="f">Sample rate</label>
        <select name="samplerate" id="a-samplerate">
          <?php foreach ([22050,32000,44100,48000] as $r): ?>
          <option value="<?= $r ?>" <?= (string)($ad['samplerate'] ?? '44100') === (string)$r ? 'selected' : '' ?>><?= $r ?> Hz</option>
          <?php endforeach; ?>
        </select>
      </div>
      <div><label class="f">Channels</label>
        <select name="channels" id="a-channels">
          <option value="1" <?= (string)($ad['channels'] ?? '2') === '1' ? 'selected' : '' ?>>Mono</option>
          <option value="2" <?= (string)($ad['channels'] ?? '2') === '2' ? 'selected' : '' ?>>Stereo</option>
        </select>
      </div>
      <div><label class="f">Shuffle</label>
        <select name="shuffle" id="a-shuffle">
          <?php foreach (['off'=>'Off (in order)','linear'=>'Linear','randomize'=>'Randomize'] as $v=>$l): ?>
          <option value="<?= $v ?>" <?= (string)($ad['shuffle'] ?? 'randomize') === $v ? 'selected' : '' ?>><?= $l ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div><label class="f">Crossfade (seconds)</label><input type="number" id="a-xfade" min="0" max="30" value="<?= (int)($ad['xfade'] ?? 6) ?>"></div>
      <div><label class="f">Crossfade threshold</label><input type="number" id="a-xfadethreshold" min="0" max="100" value="<?= (int)($ad['xfadethreshold'] ?? 20) ?>"></div>
      <div><label class="f">Stream title</label><input type="text" id="a-streamtitle" value="<?= upr_h((string)($ad['streamtitle'] ?? '')) ?>"></div>
      <div><label class="f">Genre</label><input type="text" id="a-genre" value="<?= upr_h((string)($ad['genre'] ?? '')) ?>"></div>
      <div class="full"><label class="f">Stream URL</label><input type="text" id="a-streamurl" value="<?= upr_h((string)($ad['streamurl'] ?? '')) ?>"></div>
      <div><label class="f">DJ port</label><input type="number" id="a-djport" min="1" max="65535" value="<?= (int)($ad['djport'] ?? 5000) ?>"></div>
      <div><label class="f">Source timeout (seconds)</label><input type="number" id="a-autodumpsourcetime" min="5" max="600" value="<?= (int)($ad['autodumpsourcetime'] ?? 30) ?>"></div>
      <div><label class="check"><input type="checkbox" id="a-public" <?= (string)($ad['public'] ?? '1') === '1' ? 'checked' : '' ?>> List in SHOUTcast directory</label></div>
      <div><label class="check"><input type="checkbox" id="a-applyreplaygain" <?= (string)($ad['applyreplaygain'] ?? '0') === '1' ? 'checked' : '' ?>> Apply replay gain</label></div>
    </div>
    <div style="margin-top:16px"><button class="btn red" type="submit">Save and apply</button></div>
  </form>

  <div>
    <div class="card">
      <h3>Service control</h3>
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px">
        <button class="btn green" data-act="svc-autodj" data-arg="start">Start AutoDJ</button>
        <button class="btn red" data-act="svc-autodj" data-arg="restart" data-confirm="Restart the AutoDJ? Listeners hear a short gap.">Restart AutoDJ</button>
        <button class="btn" data-act="svc-autodj" data-arg="stop" data-confirm="Stop the AutoDJ? The stream goes silent.">Stop AutoDJ</button>
        <button class="btn" data-act="restart-all" data-confirm="Restart stream and AutoDJ together?">Restart both</button>
      </div>
    </div>
    <div class="card" style="margin-top:14px">
      <h3>Playlist in use</h3>
      <p class="muted small" style="margin:0 0 10px">Switch what plays right now. Schedules and intervals can override this on their own timers.</p>
      <select id="a-playlist" style="margin-bottom:10px">
        <?php foreach ($pls as $n => $p): ?>
        <option value="<?= upr_h((string)$n) ?>" <?= $current === $n . '.lst' ? 'selected' : '' ?>><?= upr_h((string)$n) ?> (<?= (int)$p['count'] ?>)</option>
        <?php endforeach; ?>
      </select>
      <button class="btn" id="a-setpl">Play this playlist</button>
    </div>
    <div class="card" style="margin-top:14px">
      <h3>Live DJ</h3>
      <p class="muted small" style="margin:0">A live DJ connects to port <strong><?= (int)($ad['djport'] ?? 5000) ?></strong> with the DJ password from Manage Radio. AutoDJ pauses while the source is connected.</p>
    </div>
  </div>
</div>

<script>
(function(){
  function v(id){ return document.getElementById(id); }
  document.getElementById('adj-form').onsubmit = function(e){
    e.preventDefault();
    uprApi('save-autodj',{fields:{
      bitrate:v('a-bitrate').value, samplerate:v('a-samplerate').value, channels:v('a-channels').value,
      shuffle:v('a-shuffle').value, xfade:v('a-xfade').value, xfadethreshold:v('a-xfadethreshold').value,
      streamtitle:v('a-streamtitle').value, genre:v('a-genre').value, streamurl:v('a-streamurl').value,
      djport:v('a-djport').value, autodumpsourcetime:v('a-autodumpsourcetime').value,
      public:v('a-public').checked?'1':'0', applyreplaygain:v('a-applyreplaygain').checked?'1':'0'
    }}).then(function(j){ uprToast(j.msg,'good'); setTimeout(function(){ location.reload(); },900); })
      .catch(function(err){ uprToast(err.message,'bad'); });
  };
  document.getElementById('a-setpl').onclick = function(){
    var n = document.getElementById('a-playlist').value;
    if(!n) return;
    if(!confirm('Switch AutoDJ to '+n+'? It restarts.')) return;
    uprApi('pl-set-active',{name:n}).then(function(j){ uprToast(j.msg,'good'); setTimeout(function(){ location.reload(); },900); })
      .catch(function(err){ uprToast(err.message,'bad'); });
  };
})();
</script>
<?php upr_layout_bottom();
