<?php
declare(strict_types=1);
require_once '/usr/local/dpr/lib/config.php';
require_once '/usr/local/dpr/lib/layout.php';
upr_require_login();
$c = upr_conf_read(UPR_DNAS_CONF);
$st = upr_status();
$dnas = upr_active(UPR_SVC_DNAS);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    upr_csrf_check();
    $save = $_POST['save'] ?? '';
    if ($save === 'manage') {
        $ch = [];
        foreach (['name','genre','url','maxuser','streamtitle','publicserver','streammovedurl','songhistory','yport'] as $k) {
            if (isset($_POST[$k]) && trim((string)$_POST[$k]) !== '') $ch[$k] = trim((string)$_POST[$k]);
        }
        if (isset($_POST['password']) && $_POST['password'] !== '') {
            if (strlen($_POST['password']) < 6) { flash_set('bad','DJ password must be at least 6 characters.'); goto done; }
            $ch['password'] = $_POST['password'];
        }
        if (isset($_POST['adminpassword']) && $_POST['adminpassword'] !== '') {
            if (strlen($_POST['adminpassword']) < 6) { flash_set('bad','Admin password must be at least 6 characters.'); goto done; }
            $ch['adminpassword'] = $_POST['adminpassword'];
        }
        $newDj = $ch['password'] ?? $c['password'] ?? '';
        $newAd = $ch['adminpassword'] ?? $c['adminpassword'] ?? '';
        if ($newDj !== '' && $newDj === $newAd) { flash_set('bad','DJ and admin passwords must differ. The server refuses identical pairs.'); goto done; }
        if (upr_conf_write(UPR_DNAS_CONF, $ch)) {
            upr_ctl(UPR_SVC_DNAS,'restart'); sleep(1); upr_ctl(UPR_SVC_AUTODJ,'restart');
            flash_set('good','Saved. Stream and AutoDJ restarted.');
        } else flash_set('bad','Could not write sc_serv.conf.');
    } elseif ($save === 'authhash') {
        $h = trim((string)($_POST['authhash'] ?? ''));
        if (strlen($h) < 8) { flash_set('bad','Authhash looks too short.'); goto done; }
        upr_conf_write(UPR_DNAS_CONF, ['streamauthhash_1' => $h]);
        upr_ctl(UPR_SVC_DNAS,'restart'); sleep(1);
        flash_set('good','Authhash saved; stream restarted.');
    }
    done:
    header('Location: manage.php'); exit;
}

$pub = $st['on_air'] && (($c['publicserver'] ?? '') === 'always');
upr_layout_top('Manage Radio', 'manage.php', 'Station identity, limits, ports and passwords');
?>
<div class="tabs">
  <a href="manage.php" class="active">General</a>
  <a href="manage.php#passwords">Passwords</a>
  <a href="manage.php#directory">Directory</a>
  <a href="manage.php#danger">Admin actions</a>
</div>

<div class="split">
<form method="post" class="card">
  <input type="hidden" name="_csrf" value="<?= upr_csrf() ?>"><input type="hidden" name="save" value="manage">
  <h3>Station identity</h3>
  <div class="form">
    <div class="full"><label class="f">Station name</label><input type="text" name="name" value="<?= upr_h($c['name'] ?? '') ?>"></div>
    <div><label class="f">Genre</label><input type="text" name="genre" value="<?= upr_h($c['genre'] ?? '') ?>"></div>
    <div><label class="f">Website URL</label><input type="url" name="url" value="<?= upr_h($c['url'] ?? '') ?>"></div>
    <div><label class="f">Stream title</label><input type="text" name="streamtitle" value="<?= upr_h($c['streamtitle'] ?? '') ?>"></div>
    <div><label class="f">Fallback title</label><input type="text" name="streambackuptitle" value="<?= upr_h($c['streambackuptitle'] ?? '') ?>"></div>
    <div><label class="f">Max listeners</label><input type="number" name="maxuser" min="1" value="<?= upr_h($c['maxuser'] ?? '') ?>"><div class="help">How many people can listen at once.</div></div>
    <div><label class="f">Song history size</label><input type="number" name="songhistory" min="0" value="<?= upr_h($c['songhistory'] ?? '20') ?>"></div>
    <div><label class="f">Directory listing</label>
      <select name="publicserver">
        <?php foreach (['always'=>'Always public','never'=>'Never public','streamon'=>'Public when on air'] as $v=>$l): ?>
        <option value="<?= $v ?>" <?= ($c['publicserver'] ?? '') === $v ? 'selected' : '' ?>><?= $l ?></option>
        <?php endforeach; ?>
      </select></div>
    <div><label class="f">Moved-to URL</label><input type="url" name="streammovedurl" value="<?= upr_h($c['streammovedurl'] ?? '') ?>"><div class="help">Tells listeners where to go if this stream leaves SHOUTcast.</div></div>
  </div>
  <div style="margin-top:16px"><button class="btn red" type="submit">Save and restart</button></div>
</form>

<div>
<form method="post" class="card" id="passwords">
  <input type="hidden" name="_csrf" value="<?= upr_csrf() ?>"><input type="hidden" name="save" value="manage">
  <h3>Passwords</h3>
  <label class="f">DJ / source password</label>
  <input type="password" name="password" placeholder="Leave blank to keep current" autocomplete="new-password">
  <div class="help">What a live DJ or the AutoDJ uses to send audio.</div>
  <div style="margin-top:14px"><label class="f">Admin password</label>
  <input type="password" name="adminpassword" placeholder="Leave blank to keep current" autocomplete="new-password"></div>
  <div class="help">What this panel and the DNAS admin use. Must differ from the DJ password.</div>
  <div style="margin-top:16px"><button class="btn red" type="submit">Change passwords</button></div>
</form>

<form method="post" class="card" style="margin-top:14px" id="directory">
  <input type="hidden" name="_csrf" value="<?= upr_csrf() ?>"><input type="hidden" name="save" value="authhash">
  <h3>Directory listing</h3>
  <div style="display:flex;gap:12px;align-items:center;margin-bottom:10px">
    <span class="pill <?= $pub ? 'on' : 'wait' ?>"><?= $pub ? 'Listed publicly' : 'Not listed' ?></span>
    <span class="muted small">Status: <?= upr_h($st['source']) ?> &middot; <?= $st['on_air'] ? 'source connected' : 'no source' ?></span>
  </div>
  <label class="f">Authhash (from shoutcast.com)</label>
  <input type="text" name="authhash" value="<?= upr_h($c['streamauthhash_1'] ?? '') ?>" placeholder="Paste your authhash">
  <div class="help">Needed to appear in the SHOUTcast directory. Get it from shoutcast.com, then paste it here.</div>
  <div style="margin-top:14px"><button class="btn" type="submit">Save authhash</button></div>
</form>
</div>
</div>

<div class="card" style="margin-top:14px" id="danger">
  <h3>Admin actions</h3>
  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:10px">
    <button class="btn" data-act="svc-dnas" data-arg="restart" data-confirm="Restart the stream?">Restart stream</button>
    <button class="btn" data-act="rotate-log" data-arg="all">Rotate all logs</button>
    <button class="btn" data-act="clear-cache">Clear server cache</button>
    <button class="btn red" data-act="kick-all" data-confirm="Disconnect every listener now?">Kick all listeners</button>
  </div>
  <div style="margin-top:16px;display:flex;gap:8px;align-items:center;flex-wrap:wrap">
    <input type="text" id="banip" placeholder="142.250.0.1" style="max-width:220px;padding:9px 11px;background:var(--bg);border:1px solid var(--line2);border-radius:6px;color:var(--txt)">
    <button class="btn" onclick="const v=document.getElementById('banip').value.trim(); if(!v)return; if(!confirm('Ban '+v+' from the stream?'))return; uprApi('ban-ip',{ip:v}).then(j=>uprToast(j.msg,'good')).catch(e=>uprToast(e.message,'bad'));">Ban IP</button>
    <span class="muted small">Blocks a listener IP on the stream.</span>
  </div>
</div>
<?php upr_layout_bottom();
