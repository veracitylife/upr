<?php
declare(strict_types=1);
require_once '/usr/local/upr/lib/config.php';
require_once '/usr/local/upr/lib/layout.php';
upr_require_login();

$state = upr_state();
$widgets = $state['widgets'] ?? [];
$sel = preg_replace('/[^a-z0-9_\-]/', '', (string)($_GET['key'] ?? 'default')) ?: 'default';
$w = $widgets[$sel] ?? ['title'=>'Utah Pirate Radio','subtitle'=>'','theme'=>'dark','accent'=>'#e0453b','autoplay'=>false,'show_cover'=>true];
$stream = UPR_PUBLIC_URL . '/listen/stream';
$status = UPR_PUBLIC_URL . '/listen/status-json.xsl';

function upr_widget_code(array $w, string $stream, string $status): string {
    $t  = htmlspecialchars($w['title'] ?? 'Radio', ENT_QUOTES);
    $s  = htmlspecialchars($w['subtitle'] ?? '', ENT_QUOTES);
    $ac = preg_match('/^#[0-9a-f]{6}$/i', (string)($w['accent'] ?? '')) ? $w['accent'] : '#e0453b';
    $bg = ($w['theme'] ?? 'dark') === 'light' ? '#ffffff' : (($w['theme'] ?? '') === 'transparent' ? 'transparent' : '#12161d');
    $fg = ($w['theme'] ?? 'dark') === 'light' ? '#12161d' : '#e7ecf3';
    $auto = !empty($w['autoplay']) ? ' autoplay' : '';
    return '<div id="upr-player" style="max-width:420px;background:' . $bg . ';color:' . $fg . ';border:1px solid #2a3341;border-radius:12px;padding:14px;font:14px/1.4 system-ui,sans-serif">'
         . '<div style="font-weight:700;font-size:16px;margin-bottom:2px">' . $t . '</div>'
         . ($s !== '' ? '<div style="opacity:.7;font-size:12px;margin-bottom:10px">' . $s . '</div>' : '')
         . '<div id="upr-now" style="font-size:13px;opacity:.85;margin-bottom:10px">Loading...</div>'
         . '<audio id="upr-audio" controls' . $auto . ' preload="none" style="width:100%" src="' . $stream . '"></audio>'
         . '<div style="margin-top:8px;font-size:12px;opacity:.6"><span id="upr-listeners">0</span> listening</div>'
         . '<script>(function(){var s=' . json_encode($status) . ';function u(){fetch(s,{cache:"no-store"}).then(function(r){return r.json()}).then(function(j){var d=j;if(Array.isArray(j))d=j[0];if(!d)return;var t=(d.songtitle||d.title||"").trim();if(t)document.getElementById("upr-now").textContent=t;var l=(d.currentlisteners!==undefined?d.currentlisteners:(d.listeners||0));document.getElementById("upr-listeners").textContent=l;}).catch(function(){})}u();setInterval(u,15000);})();</script>'
         . '</div>';
}

$code = upr_widget_code($w, $stream, $status);
upr_layout_top('Player Widgets', 'widgets.php', 'Embeddable HTML5 player for any site');
?>
<div class="grid g2">
  <form class="card" onsubmit="return uprSaveWidget(event)">
    <h3>Widget settings</h3>
    <div class="form">
      <div><label class="f">Widget key</label><input id="w-key" value="<?= upr_h($sel) ?>"><div class="help">A short name, letters and dashes.</div></div>
      <div><label class="f">Theme</label><select id="w-theme">
        <?php foreach (['dark','light','transparent','red','gold'] as $t): ?><option value="<?= $t ?>" <?= ($w['theme'] ?? '') === $t ? 'selected' : '' ?>><?= ucfirst($t) ?></option><?php endforeach; ?>
      </select></div>
      <div class="full"><label class="f">Title</label><input id="w-title" value="<?= upr_h($w['title'] ?? '') ?>"></div>
      <div class="full"><label class="f">Subtitle</label><input id="w-sub" value="<?= upr_h($w['subtitle'] ?? '') ?>"></div>
      <div><label class="f">Accent colour</label><input id="w-accent" value="<?= upr_h($w['accent'] ?? '#e0453b') ?>"></div>
      <div><label class="f">Options</label>
        <label class="check"><input type="checkbox" id="w-auto" <?= !empty($w['autoplay']) ? 'checked' : '' ?>> Autoplay</label>
        <label class="check"><input type="checkbox" id="w-cover" <?= !empty($w['show_cover']) ? 'checked' : '' ?>> Show cover art</label>
      </div>
    </div>
    <div style="margin-top:16px"><button class="btn red" type="submit">Save widget</button></div>
  </form>

  <div class="card">
    <h3>Embed code</h3>
    <p class="help">Paste this into any page. It plays <?= upr_h($stream) ?> and updates the song title by itself.</p>
    <textarea id="w-code" rows="12" style="width:100%;font:12px/1.5 ui-monospace,monospace;background:#0b0f14;color:#cfe0ff;border:1px solid var(--line2);border-radius:8px;padding:10px" readonly><?= upr_h($code) ?></textarea>
    <div style="margin-top:10px;display:flex;gap:8px;flex-wrap:wrap">
      <button class="btn" type="button" onclick="uprCopy(document.getElementById('w-code').value)">Copy embed code</button>
      <button class="btn ghost" type="button" onclick="uprCopy('<?= upr_h($stream) ?>')">Copy stream URL</button>
      <a class="btn ghost" style="border-color:var(--line2)" href="<?= upr_h($stream) ?>" target="_blank" rel="noopener">Test stream</a>
    </div>
  </div>
</div>

<div class="card" style="margin-top:14px">
  <h3>Saved widgets</h3>
  <?php if (!$widgets): ?><p class="muted">None yet. Save one above.</p><?php else: ?>
  <table><thead><tr><th>Key</th><th>Title</th><th>Theme</th><th></th></tr></thead><tbody>
  <?php foreach ($widgets as $k => $x): ?>
    <tr><td><?= upr_h((string)$k) ?></td><td><?= upr_h($x['title'] ?? '') ?></td><td><?= upr_h($x['theme'] ?? '') ?></td>
      <td><a href="widgets.php?key=<?= urlencode((string)$k) ?>">Edit</a></td></tr>
  <?php endforeach; ?></tbody></table>
  <?php endif; ?>
</div>

<script>
function uprSaveWidget(e){
  e.preventDefault();
  uprApi('save-widget', {
    key: document.getElementById('w-key').value,
    title: document.getElementById('w-title').value,
    subtitle: document.getElementById('w-sub').value,
    theme: document.getElementById('w-theme').value,
    accent: document.getElementById('w-accent').value,
    autoplay: document.getElementById('w-auto').checked ? 1 : 0,
    show_cover: document.getElementById('w-cover').checked ? 1 : 0
  }).then(function(j){ uprToast(j.msg || 'Saved','good'); setTimeout(function(){ location.href = 'widgets.php?key=' + encodeURIComponent(document.getElementById('w-key').value); }, 600); })
    .catch(function(err){ uprToast(err.message,'bad'); });
  return false;
}
</script>
<?php upr_layout_bottom();
