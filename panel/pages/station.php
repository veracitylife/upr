<?php
declare(strict_types=1);

/**
 * Station setup - the engine chooser.
 *
 * This is the one page every cPanel account can open, whether or not it has a
 * radio yet. It answers: what do I have, and how do I get one.
 *
 * Three states:
 *   - an Icecast station record exists  -> show it and link to the controls
 *   - a WHMSonic SHOUTcast radio exists -> show it, offer the Icecast path
 *   - neither                           -> offer to create an Icecast station
 */
require_once '/usr/local/upr/lib/config.php';
require_once '/usr/local/upr/lib/layout.php';
require_once '/usr/local/upr/lib/selfservice.php';

$acct   = upr_login_user();
$record = upr_ss_record($acct);
$shout  = upr_ss_has_shoutcast($acct);
$ss     = upr_selfservice();
$base   = UPR_BASE;
$csrf   = upr_csrf();
$flash  = '';
$flashT = 'info';

/* A create posted to this page (no-JavaScript path) is handled here too. */
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['do'] ?? '') === 'create') {
    if (!hash_equals($_SESSION['upr_csrf'] ?? '', (string) ($_POST['_csrf'] ?? ''))) {
        $flash  = 'That form expired. Reload the page and try again.';
        $flashT = 'bad';
    } else {
        $blocker = upr_ss_blocker($acct, 'icecast');
        if ($blocker !== '') {
            $flash  = $blocker;
            $flashT = 'bad';
        } else {
            $out = [];
            $rc  = 0;
            exec('/usr/bin/sudo -n /usr/local/sbin/dradio-create '
                . escapeshellarg($acct) . ' --engine icecast --json 2>&1', $out, $rc);
            $body = json_decode(trim(implode("\n", $out)), true);
            if ($rc === 0 && is_array($body) && !empty($body['ok'])) {
                $record = upr_ss_record($acct);
                $flash  = 'Your station is ready on port ' . (int) ($record['port'] ?? 0) . '.';
                $flashT = 'good';
            } else {
                $flash  = trim(implode(' ', $out)) ?: 'The station could not be created.';
                $flashT = 'bad';
            }
        }
    }
}

$hasStation = is_array($record);
$engine     = $hasStation ? (string) ($record['engine'] ?? 'icecast') : ($shout ? 'shoutcast' : 'none');
$port       = $hasStation ? (int) ($record['port'] ?? 0) : 0;
$mount      = $hasStation ? (string) ($record['mount'] ?? '/stream') : '';
$onAir      = false;
if ($hasStation && defined('UPR_ENGINE') && UPR_ENGINE === 'icecast') {
    $a = upr_adapter();
    if ($a) {
        try {
            $onAir = (bool) ($a->status()['online'] ?? false);
        } catch (\Throwable) {
            $onAir = false;
        }
    }
}

$publicUrl = $hasStation ? upr_ss_public_url($record, $acct) : '';
$blocker   = $hasStation || $shout ? '' : upr_ss_blocker($acct, 'icecast');
?>
<!DOCTYPE html><html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Station Setup - Disruptarian Radio</title>
<base href="<?= upr_h($base) ?>">
<link rel="stylesheet" href="<?= upr_h($base) ?>assets/panel.css">
<script>window.UPR={csrf:<?= json_encode($csrf) ?>,api:<?= json_encode($base . 'api/station.php') ?>,base:<?= json_encode($base) ?>,acct:<?= json_encode($acct) ?>};</script>
</head><body><div class="app">
<aside class="side">
  <div class="brand">
    <h1>Disruptarian Radio</h1>
    <div class="live"><span class="dot <?= $onAir ? 'on' : 'off' ?>"></span> <?= $onAir ? 'On Air' : 'Off Air' ?><?php if ($hasStation): ?> &middot; port <?= $port ?><?php endif; ?></div>
    <div class="small muted" style="margin-top:6px"><?= upr_h($acct !== '' ? $acct : 'no account') ?><?= $hasStation ? ' &middot; ' . upr_h(ucfirst($engine)) : '' ?></div>
  </div>
  <nav class="nav">
    <div class="grp">SETUP</div>
    <a href="station.php" class="active">Station Setup</a>
<?php if ($hasStation): ?>
    <a href="dashboard.php">Dashboard</a>
    <a href="manage.php">Manage Radio</a>
    <a href="files.php">Music Files</a>
    <a href="settings.php">Settings</a>
<?php elseif ($shout): ?>
    <a href="dashboard.php">Dashboard</a>
    <a href="manage.php">Manage Radio</a>
    <a href="settings.php">Settings</a>
<?php endif; ?>
  </nav>
  <div class="sidefoot">
    <?php if (defined('UPR_WHM')): ?><a href="/cgi/uprpanel/index.php">All radios</a><?php else: ?><a href="/frontend/jupiter/index.html">cPanel</a><?php endif; ?>
  </div>
</aside>
<main class="main">
<div class="topbar">
  <div><h2>Station Setup</h2><div class="sub">Choose the streaming engine for this account.</div></div>
</div>
<?php if ($flash !== ''): ?><div class="flash <?= $flashT === 'good' ? 'good' : ($flashT === 'bad' ? 'bad' : 'info') ?>"><?= upr_h($flash) ?></div><?php endif; ?>

<?php if ($hasStation): ?>
  <div class="card">
    <h3>Your station</h3>
    <div class="g2">
      <div><div class="lbl">Engine</div><div class="big"><?= upr_h(ucfirst($engine)) ?></div>
        <div class="small muted">Icecast 2.5, running as <?= upr_h((string) ($record['run_as'] ?? $acct)) ?></div></div>
      <div><div class="lbl">Status</div><div class="big"><?= $onAir ? 'On Air' : 'Off Air' ?></div>
        <div class="small muted">port <?= $port ?> &middot; mount <?= upr_h($mount) ?></div></div>
    </div>
    <div class="g2" style="margin-top:14px">
      <div><div class="lbl">Stream URL</div><div class="code"><?= upr_h($publicUrl) ?><?= upr_h($mount) ?></div></div>
      <div><div class="lbl">Files</div><div class="code"><?= upr_h((string) ($record['base_dir'] ?? '')) ?></div></div>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:16px">
      <a class="btn" href="dashboard.php">Open the dashboard</a>
      <a class="btn ghost" href="files.php">Upload music</a>
      <a class="btn ghost" href="settings.php">Settings</a>
    </div>
  </div>

<?php elseif ($shout): ?>
  <div class="card">
    <h3>Your station runs on SHOUTcast</h3>
    <p>WHMSonic created this account's radio. The panel already controls it, so there is nothing to set up.</p>
    <div class="g2">
      <div><div class="lbl">Engine</div><div class="big">SHOUTcast</div>
        <div class="small muted">DNAS on port <?= (int) UPR_DNAS_PORT ?></div></div>
      <div><div class="lbl">Status</div><div class="big"><?= upr_status()['on_air'] ? 'On Air' : 'Off Air' ?></div>
        <div class="small muted">managed by WHMSonic</div></div>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:16px">
      <a class="btn" href="dashboard.php">Open the dashboard</a>
      <a class="btn ghost" href="manage.php">Manage Radio</a>
    </div>
    <p class="small muted" style="margin-top:14px">Disruptarian Radio stations are Icecast based and can be moved to a server of your own. Ask your host if you want this account converted.</p>
  </div>

<?php else: ?>
  <div class="card">
    <h3>Choose your engine</h3>
    <p>You do not have a station yet. Pick the engine you want and it is created for this account.</p>
    <div class="g2" style="margin-top:8px">
      <div class="card" style="margin:0">
        <div class="lbl">Disruptarian Radio</div>
        <div class="big">Icecast</div>
        <ul class="small muted" style="margin:10px 0 0 18px;padding:0">
          <li>Open source, no licence fee</li>
          <li>Runs as your own account user</li>
          <li>Music, playlists and AutoDJ in this panel</li>
          <li>Portable to another server later</li>
        </ul>
        <?php if ($blocker === ''): ?>
          <form method="post" style="margin-top:16px">
            <input type="hidden" name="_csrf" value="<?= upr_h($csrf) ?>">
            <input type="hidden" name="do" value="create">
            <button class="btn green" type="submit" data-act="create-station">Create my Icecast station</button>
          </form>
        <?php else: ?>
          <div class="flash bad" style="margin-top:16px"><?= upr_h($blocker) ?></div>
        <?php endif; ?>
      </div>
      <div class="card" style="margin:0">
        <div class="lbl">WHMSonic</div>
        <div class="big">SHOUTcast</div>
        <ul class="small muted" style="margin:10px 0 0 18px;padding:0">
          <li>Created and licensed by WHMSonic</li>
          <li>Ordered from cPanel, not from this panel</li>
          <li>Same controls once it exists</li>
        </ul>
        <div style="margin-top:16px">
          <a class="btn ghost" href="/frontend/jupiter/csonic/main.live.php">Open WHMSonic in cPanel</a>
        </div>
        <p class="small muted" style="margin-top:10px">The SHOUTcast DNAS cannot be shipped with this panel, so the server has to create it.</p>
      </div>
    </div>
  </div>

  <div class="card">
    <h3>What happens when you press create</h3>
    <ul class="small muted" style="margin:6px 0 0 18px;padding:0">
      <li>A station directory is made under your home folder</li>
      <li>An Icecast server starts on a free port, owned by your account</li>
      <li>The stream is published at <?= upr_h(($publicUrl !== '' ? $publicUrl : 'https://' . (string) ($_SERVER['HTTP_HOST'] ?? 'your-domain'))) ?>/stream once a source connects</li>
      <li>Nothing is charged and nothing is ordered</li>
    </ul>
  </div>
<?php endif; ?>

</main></div>
<script src="<?= upr_h($base) ?>assets/panel.js"></script>
</body></html>
