<?php
declare(strict_types=1);

function upr_nav_items(): array {
    return [
        'STATION' => [
            'station.php'     => 'Station Setup',
            'dashboard.php'   => 'Dashboard',
            'manage.php'      => 'Manage Radio',
            'playlists.php'   => 'Playlists',
            'schedule.php'    => 'Scheduled List',
            'intervals.php'   => 'Playlist Intervals',
            'autodj.php'      => 'Manage AutoDJ',
            'files.php'       => 'Music Files',
        ],
        'ON AIR & DJ' => [
            'djs.php'         => 'DJ Accounts',
            'live.php'        => 'Live Settings',
            'jingles.php'     => 'Jingles / IDs / AD',
            'voice.php'       => 'Voice Pro',
        ],
        'WIDGETS & EMBEDS' => [
            'widgets.php'     => 'Player Widgets',
            'liveembeds.php'  => 'Live Streams',
            'covers.php'      => 'Cover Images',
        ],
        'ACCOUNT' => [
            'settings.php'    => 'Settings',
            'stats.php'       => 'Statistics',
            'tools.php'       => 'System Tools',
        ],
    ];
}

function upr_layout_top(string $title, string $active, string $sub = ''): void {
    $st = upr_status();
    $auto = upr_active(UPR_SVC_AUTODJ);
    $base = UPR_BASE;
    ?><!DOCTYPE html><html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= upr_h($title) ?> - <?= upr_h($st['title'] ?: 'Radio') ?></title>
<base href="<?= upr_h($base) ?>">
<link rel="stylesheet" href="<?= upr_h($base) ?>assets/panel.css">
<script>window.UPR={csrf:<?= json_encode(upr_csrf()) ?>,api:<?= json_encode($base . 'api/panel.php') ?>,base:<?= json_encode($base) ?>,acct:<?= json_encode(UPR_ACCOUNT_RESOLVED) ?>,title:<?= json_encode($st['title'] ?: 'Radio') ?>};</script>
</head><body><div class="app">
<aside class="side">
  <div class="brand">
    <h1><?= upr_h($st['title'] ?: 'Radio') ?></h1>
    <div class="live"><span class="dot <?= $st['on_air'] ? 'on' : 'off' ?>"></span> <?= $st['on_air'] ? 'On Air' : 'Off Air' ?> &middot; <?= (int)$st['listeners'] ?> listening</div>
    <div class="small muted" style="margin-top:6px"><?= upr_h(UPR_ACCOUNT_RESOLVED) ?> &middot; port <?= (int)UPR_DNAS_PORT ?></div>
  </div>
  <nav class="nav">
<?php foreach (upr_nav_items() as $grp => $items): ?>
    <div class="grp"><?= upr_h($grp) ?></div>
<?php   foreach ($items as $href => $label): ?>
    <a href="<?= upr_h($base . $href) ?>" <?= $href === $active ? 'class="active"' : '' ?>><?= upr_h($label) ?></a>
<?php   endforeach; endforeach; ?>
  </nav>
  <div class="sidefoot">
    AutoDJ: <span style="color:<?= $auto ? 'var(--green)' : 'var(--red2)' ?>"><?= $auto ? 'running' : 'stopped' ?></span>
    <?php if (defined('UPR_WHM')): ?><a href="/dprpanel/index.php">All radios</a><?php else: ?><a href="/frontend/jupiter/index.html">cPanel</a><?php endif; ?>
  </div>
</aside>
<main class="main">
<div class="topbar">
  <div><h2><?= upr_h($title) ?></h2><?php if ($sub !== ''): ?><div class="sub"><?= upr_h($sub) ?></div><?php endif; ?></div>
  <div style="display:flex;gap:8px;flex-wrap:wrap"><?php upr_top_actions(); ?></div>
</div>
<?php flash_render();
}

function upr_top_actions(): void {
    $svc = upr_active(UPR_SVC_DNAS);
    $stream = UPR_PUBLIC_URL . '/listen/stream';
    ?>
    <button class="btn sm" onclick="uprCopy('<?= upr_h($stream) ?>')">Copy stream URL</button>
    <?php if ($svc): ?><button class="btn sm red" data-act="svc-dnas" data-arg="restart" data-confirm="Restart the stream? Listeners drop for a few seconds.">Restart stream</button>
    <?php else: ?><button class="btn sm green" data-act="svc-dnas" data-arg="start">Start stream</button><?php endif; ?>
    <?php
}

function upr_layout_bottom(): void {
    ?>
</main></div>
<script src="<?= upr_h(UPR_BASE) ?>assets/panel.js"></script>
</body></html><?php
}

function flash_set(string $type, string $msg): void {
    if (session_status() !== PHP_SESSION_ACTIVE) { @session_name(defined('UPR_WHM') ? 'dprpanel_whm' : 'dprpanel'); @session_start(); }
    $_SESSION['upr_flash'] = ['t'=>$type, 'm'=>$msg];
}
function flash_render(): void {
    if (session_status() !== PHP_SESSION_ACTIVE) { @session_name(defined('UPR_WHM') ? 'dprpanel_whm' : 'dprpanel'); @session_start(); }
    if (empty($_SESSION['upr_flash'])) return;
    $f = $_SESSION['upr_flash']; unset($_SESSION['upr_flash']);
    $cls = $f['t'] === 'good' ? 'good' : ($f['t'] === 'bad' ? 'bad' : 'info');
    echo '<div class="flash ' . $cls . '">' . upr_h($f['m']) . '</div>';
}
