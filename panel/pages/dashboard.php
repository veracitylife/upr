<?php
declare(strict_types=1);
require_once '/usr/local/upr/lib/config.php';
require_once '/usr/local/upr/lib/layout.php';
upr_require_login();

$st    = upr_status();
$hist  = upr_history(15);
$conf  = upr_conf_read(UPR_DNAS_CONF);
$ad     = upr_conf_read(UPR_AUTODJ_CONF);
$pls   = upr_playlists();
$active = basename($ad['playlistfile'] ?? '');
$active = preg_replace('/\.lst$/', '', $active);
$dnas  = upr_active(UPR_SVC_DNAS);
$auto  = upr_active(UPR_SVC_AUTODJ);
$totalTracks = 0; foreach ($pls as $p) $totalTracks += $p['count'];
$onAir = $st['on_air'];

upr_layout_top('Dashboard', 'dashboard.php', 'Live view of ' . ($conf['name'] ?? 'Utah Pirate Radio'));
?>
<div class="grid g4">
  <div class="card stat <?= $onAir ? 'green' : 'red' ?>">
    <h3>Status</h3>
    <div class="big"><span data-live="state"><?= $onAir ? 'On Air' : 'Off Air' ?></span></div>
    <div class="lbl">Uptime <span data-live="uptime"><?= upr_fmt_uptime((int)$st['uptime']) ?></span></div>
  </div>
  <div class="card stat gold">
    <h3>Listeners</h3>
    <div class="big"><span data-live="listeners"><?= (int)$st['listeners'] ?></span> <span style="font-size:17px;color:var(--dim2)">/ <?= (int)$st['max'] ?></span></div>
    <div class="lbl">Peak <span data-live="peak"><?= (int)$st['peak'] ?></span> &middot; Unique <span data-live="unique"><?= (int)$st['unique'] ?></span></div>
    <div class="bar"><i data-live="bar" style="width:<?= $st['max'] ? min(100, round($st['listeners']/$st['max']*100)) : 0 ?>%"></i></div>
  </div>
  <div class="card stat">
    <h3>Bitrate</h3>
    <div class="big" data-live="bitrate"><?= $st['bitrate'] ? (int)$st['bitrate'] . ' kbps' : '--' ?></div>
    <div class="lbl"><?= upr_h($ad['encoder'] ?? 'mp3') ?>/<?= upr_h($ad['samplerate'] ?? '44100') ?> &middot; <?= upr_h($ad['channels'] ?? '2') ?> ch</div>
  </div>
  <div class="card stat">
    <h3>Library</h3>
    <div class="big"><?= count($pls) ?></div>
    <div class="lbl"><?= $totalTracks ?> track entries &middot; <?= count(upr_folders()) ?> folders</div>
  </div>
</div>

<div class="grid g2" style="margin-top:14px">
  <div class="card">
    <h3>Now Playing</h3>
    <div class="nowplay">
      <div class="cover" id="np-cover" style="background-image:url('api/cover.php?slot=main&t=<?= time() ?>')"></div>
      <div class="npmeta">
        <div class="t" data-live="title"><?= upr_h($st['title'] ?: 'Nothing playing') ?></div>
        <div class="s">AutoDJ: <strong style="color:inherit" data-live="autodj"><?= $auto ? 'running' : 'stopped' ?></strong> &middot; Playlist: <strong style="color:var(--gold)"><?= upr_h($active ?: 'none') ?></strong></div>
        <div class="s" style="margin-top:6px">Source is <span class="eq"><i></i><i></i><i></i><i></i></span> live</div>
      </div>
    </div>
    <div style="display:flex;gap:8px;margin-top:16px;flex-wrap:wrap">
      <button class="btn red" data-act="svc-dnas" data-arg="restart" data-confirm="Restart the stream? Listeners drop for a few seconds.">Restart stream</button>
      <button class="btn" data-act="svc-autodj" data-arg="<?= $auto ? 'restart' : 'start' ?>"><?= $auto ? 'Restart AutoDJ' : 'Start AutoDJ' ?></button>
      <a class="btn ghost" href="manage.php" style="border-color:var(--line2)">Manage Radio</a>
    </div>
    <div class="help" style="margin-top:12px">Public stream: <a href="<?= UPR_PUBLIC_URL ?>/listen/stream" target="_blank" rel="noopener"><?= UPR_PUBLIC_URL ?>/listen/stream</a></div>
  </div>

  <div class="card">
    <h3>Recent Songs</h3>
    <table><tbody id="upr-history">
      <?php if (!$hist): ?><tr><td class="muted">No song history yet.</td></tr><?php endif; ?>
      <?php foreach ($hist as $h): ?>
        <tr><td class="muted" style="width:80px"><?= upr_h($h['time']) ?></td><td><?= upr_h($h['title']) ?></td></tr>
      <?php endforeach; ?>
    </tbody></table>
  </div>
</div>

<div class="grid g3" style="margin-top:14px">
  <div class="card">
    <h3>Services</h3>
    <table>
      <tr><td>Stream server (DNAS)</td><td style="text-align:right"><span class="pill <?= $dnas ? 'on' : 'off' ?>"><?= $dnas ? 'running' : 'stopped' ?></span></td></tr>
      <tr><td>AutoDJ (sc_trans)</td><td style="text-align:right"><span class="pill <?= $auto ? 'on' : 'off' ?>"><?= $auto ? 'running' : 'stopped' ?></span></td></tr>
      <tr><td>Port</td><td style="text-align:right" class="muted"><?= (int)($conf['portbase'] ?? 9300) ?></td></tr>
      <tr><td>Max listeners</td><td style="text-align:right" class="muted"><?= (int)($conf['maxuser'] ?? 0) ?></td></tr>
      <tr><td>Directory listing</td><td style="text-align:right"><span class="pill <?= (($conf['publicserver'] ?? '') === 'always') ? 'on' : 'wait' ?>"><?= upr_h($conf['publicserver'] ?? 'never') ?></span></td></tr>
    </table>
    <div style="margin-top:12px;display:flex;gap:8px;flex-wrap:wrap">
      <a class="btn sm" href="tools.php">System tools</a>
      <a class="btn sm" href="stats.php">Statistics</a>
    </div>
  </div>
  <div class="card">
    <h3>Playlists</h3>
    <table>
      <?php $i=0; foreach ($pls as $n => $p): if ($i++ >= 6) break; ?>
      <tr><td><a href="playlists.php?p=<?= urlencode($n) ?>" style="color:var(--txt)"><?= upr_h($n) ?></a>
        <?php if (strcasecmp($n,$active)===0): ?><span class="pill on" style="margin-left:6px">live</span><?php endif; ?></td>
        <td style="text-align:right" class="muted"><?= $p['count'] ?> tracks<?= $p['missing'] ? ' <span class="err">(' . $p['missing'] . ' missing)</span>' : '' ?></td></tr>
      <?php endforeach; ?>
    </table>
    <div style="margin-top:12px"><a class="btn sm" href="playlists.php">All playlists</a></div>
  </div>
  <div class="card">
    <h3>Quick Set On-Air Title</h3>
    <form id="title-form">
      <label class="f">Song / show title now on air</label>
      <input type="text" name="title" id="title-in" value="<?= upr_h($st['title']) ?>" placeholder="Artist - Song">
      <div style="margin-top:10px;display:flex;gap:8px">
        <button class="btn red" type="submit">Update title</button>
        <button class="btn ghost" type="button" data-act="kick-all" data-confirm="Disconnect every listener?">Kick all</button>
      </div>
    </form>
    <div class="help" style="margin-top:10px">Changes the metadata every player shows. AutoDJ overwrites it with the next track.</div>
  </div>
</div>

<script>
document.getElementById('title-form').addEventListener('submit', function(e){
  e.preventDefault();
  const t = document.getElementById('title-in').value.trim();
  if(!t) return;
  uprApi('set-title',{title:t}).then(j=>{ uprToast(j.msg,'good'); setTimeout(()=>location.reload(), 800); })
    .catch(err=>uprToast(err.message,'bad'));
});
</script>
<?php upr_layout_bottom();
