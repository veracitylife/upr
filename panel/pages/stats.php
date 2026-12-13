<?php
declare(strict_types=1);
require_once '/usr/local/upr/lib/config.php';
require_once '/usr/local/upr/lib/layout.php';
upr_require_login();

$fmtBytes = static function (int $b): string {
    if ($b >= 1073741824) return number_format($b / 1073741824, 2) . ' GB';
    if ($b >= 1048576)    return number_format($b / 1048576, 1) . ' MB';
    if ($b >= 1024)       return number_format($b / 1024, 0) . ' KB';
    return $b . ' B';
};

$st      = upr_status();
$conf    = upr_conf_read(UPR_DNAS_CONF);
$ad      = upr_conf_read(UPR_AUTODJ_CONF);
$hist    = upr_history(50);
$pls     = upr_playlists();
$folders = upr_folders();
$active  = preg_replace('/\.lst$/', '', basename((string)($ad['playlistfile'] ?? '')));

$libBytes = 0; $libCount = 0;
foreach (glob(UPR_MUSIC_DIR . '/*/*.{mp3,MP3,m4a,ogg,flac,wav}', GLOB_BRACE) ?: [] as $f) {
    $libBytes += (int)@filesize($f); $libCount++;
}
$radioBytes = 0;
if (is_dir(UPR_RADIO_DIR)) {
    try {
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(UPR_RADIO_DIR, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );
        foreach ($it as $f) { if ($f->isFile()) $radioBytes += (int)$f->getSize(); }
    } catch (Throwable $e) { $radioBytes = 0; }
}
$free = @disk_free_space(UPR_RADIO_DIR);
$totalTracks = 0; foreach ($pls as $p) { $totalTracks += (int)$p['count']; }

upr_layout_top('Statistics', 'stats.php', 'Playback history, library size and listener numbers');
?>
<div class="grid g4">
  <div class="card stat <?= $st['on_air'] ? 'green' : 'red' ?>">
    <h3>Uptime</h3>
    <div class="big" data-live="uptime"><?= upr_fmt_uptime((int)$st['uptime']) ?></div>
    <div class="lbl"><?= $st['on_air'] ? 'On air now' : 'Off air' ?></div>
  </div>
  <div class="card stat gold">
    <h3>Listeners now</h3>
    <div class="big"><span data-live="listeners"><?= (int)$st['listeners'] ?></span> <span style="font-size:17px;color:var(--dim2)">/ <?= (int)$st['max'] ?></span></div>
    <div class="lbl">Peak <span data-live="peak"><?= (int)$st['peak'] ?></span></div>
  </div>
  <div class="card stat">
    <h3>Unique listeners</h3>
    <div class="big" data-live="unique"><?= (int)$st['unique'] ?></div>
    <div class="lbl">Since this stream started</div>
  </div>
  <div class="card stat">
    <h3>Bitrate</h3>
    <div class="big" data-live="bitrate"><?= $st['bitrate'] ? (int)$st['bitrate'] . ' kbps' : '--' ?></div>
    <div class="lbl"><?= upr_h((string)($ad['encoder'] ?? 'mp3')) ?>/<?= upr_h((string)($ad['samplerate'] ?? '44100')) ?></div>
  </div>
</div>

<div class="grid g2" style="margin-top:14px">
  <div class="card">
    <h3>Song history <span class="muted" style="font-weight:400;font-size:12px">(last <?= count($hist) ?>)</span></h3>
    <div style="max-height:430px;overflow:auto">
      <table><tbody>
      <?php if (!$hist): ?><tr><td class="muted">No song history yet.</td></tr><?php endif; ?>
      <?php foreach ($hist as $h): ?>
        <tr><td class="muted" style="width:84px;white-space:nowrap"><?= upr_h((string)$h['time']) ?></td><td><?= upr_h((string)$h['title']) ?></td></tr>
      <?php endforeach; ?>
      </tbody></table>
    </div>
  </div>
  <div class="card">
    <h3>Storage</h3>
    <table>
      <tr><th>Music library</th><td style="text-align:right"><?= $fmtBytes($libBytes) ?></td></tr>
      <tr><th>Audio files</th><td style="text-align:right"><?= (int)$libCount ?></td></tr>
      <tr><th>Whole radio folder</th><td style="text-align:right"><?= $fmtBytes($radioBytes) ?></td></tr>
      <tr><th>Free on disk</th><td style="text-align:right"><?= $free === false ? '--' : $fmtBytes((int)$free) ?></td></tr>
      <tr><th>Playlists</th><td style="text-align:right"><?= count($pls) ?></td></tr>
      <tr><th>Track entries</th><td style="text-align:right"><?= (int)$totalTracks ?></td></tr>
      <tr><th>Music folders</th><td style="text-align:right"><?= count($folders) ?></td></tr>
    </table>
  </div>
</div>

<div class="grid g2" style="margin-top:14px">
  <div class="card">
    <h3>Playlists</h3>
    <table>
      <thead><tr><th>Playlist</th><th style="text-align:right">Tracks</th><th style="text-align:right">Missing</th></tr></thead>
      <tbody>
      <?php foreach ($pls as $n => $p): ?>
        <tr>
          <td><a href="playlists.php?p=<?= urlencode((string)$n) ?>" style="color:var(--txt)"><?= upr_h((string)$n) ?></a>
            <?php if (strcasecmp((string)$n, (string)$active) === 0): ?><span class="pill on" style="margin-left:6px">live</span><?php endif; ?></td>
          <td style="text-align:right"><?= (int)$p['count'] ?></td>
          <td style="text-align:right"><?= $p['missing'] ? '<span class="err">' . (int)$p['missing'] . '</span>' : '<span class="muted">0</span>' ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div class="card">
    <h3>Music folders</h3>
    <div style="max-height:430px;overflow:auto">
      <table><tbody>
      <?php foreach ($folders as $n => $c): ?>
        <tr><td><?= upr_h((string)$n) ?></td><td style="text-align:right" class="muted"><?= (int)$c ?> files</td></tr>
      <?php endforeach; ?>
      <?php if (!$folders): ?><tr><td class="muted">No music folders yet.</td></tr><?php endif; ?>
      </tbody></table>
    </div>
  </div>
</div>
<?php upr_layout_bottom();
