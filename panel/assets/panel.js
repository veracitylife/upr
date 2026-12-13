(function(){
'use strict';
const CSRF = (window.UPR && UPR.csrf) || '';

function api(action, data){
  const body = Object.assign({action:action}, data||{});
  return fetch('api/panel.php', {
    method:'POST', credentials:'same-origin',
    headers:{'Content-Type':'application/json','X-CSRF':CSRF},
    body:JSON.stringify(body)
  }).then(async r=>{
    const t = await r.text();
    let j; try{ j = JSON.parse(t); }catch(e){ throw new Error('Bad response: '+t.slice(0,180)); }
    if(!r.ok || j.error) throw new Error(j.error || ('HTTP '+r.status));
    return j;
  });
}
window.uprApi = api;

window.uprCopy = function(text){
  if(navigator.clipboard && navigator.clipboard.writeText){
    navigator.clipboard.writeText(text).then(()=>toast('Copied to clipboard','good'),()=>fallback(text));
  } else fallback(text);
  function fallback(t){
    const ta=document.createElement('textarea'); ta.value=t; document.body.appendChild(ta);
    ta.select(); try{document.execCommand('copy'); toast('Copied','good');}catch(e){toast('Copy failed: '+t,'bad');}
    ta.remove();
  }
};

let tt;
function toast(msg, kind){
  let el = document.getElementById('upr-toast');
  if(!el){
    el = document.createElement('div'); el.id='upr-toast';
    el.style.cssText='position:fixed;right:18px;bottom:18px;z-index:9999;padding:11px 16px;border-radius:8px;'+
      'font:600 14px/1.4 sans-serif;box-shadow:0 4px 18px rgba(0,0,0,.5);max-width:380px;transition:.2s;opacity:0;transform:translateY(8px)';
    document.body.appendChild(el);
  }
  el.textContent = msg;
  el.style.background = kind==='bad' ? '#3a1512' : (kind==='good' ? '#0f2f1b' : '#161c26');
  el.style.color = kind==='bad' ? '#ff8f86' : (kind==='good' ? '#7fe0a3' : '#e7ecf3');
  el.style.border = '1px solid ' + (kind==='bad' ? '#e0453b55' : (kind==='good' ? '#37c26b55' : '#2f394755'));
  requestAnimationFrame(()=>{el.style.opacity='1';el.style.transform='translateY(0)';});
  clearTimeout(tt);
  tt = setTimeout(()=>{el.style.opacity='0';el.style.transform='translateY(8px)';}, 3600);
}
window.uprToast = toast;

/* global action buttons: data-act + data-arg */
document.addEventListener('click', function(e){
  const b = e.target.closest('[data-act]');
  if(!b) return;
  const act = b.getAttribute('data-act');
  const arg = b.getAttribute('data-arg') || '';
  const confirmMsg = b.getAttribute('data-confirm');
  if(confirmMsg && !confirm(confirmMsg)) return;
  if(b.tagName==='A' && !act) return;
  e.preventDefault();
  const wasDisabled = b.disabled;
  b.disabled = true;
  const orig = b.textContent; b.textContent = 'Working...';
  const payload = {arg:arg};
  let extra = b.getAttribute('data-extra');
  if(extra){ try{ Object.assign(payload, JSON.parse(extra)); }catch(_){} }
  api(act, payload).then(j=>{
    toast(j.msg || 'Done', 'good');
    if(j.reload !== false){ setTimeout(()=>location.reload(), j.delay || 700); }
  }).catch(err=>{
    toast(err.message, 'bad');
    b.disabled = wasDisabled; b.textContent = orig;
  });
});

/* ---- live status polling ---- */
function fmtUptime(s){
  if(!s) return '--';
  const d=Math.floor(s/86400), h=Math.floor(s%86400/3600), m=Math.floor(s%3600/60);
  return (d?d+'d ':'')+String(h).padStart(2,'0')+':'+String(m).padStart(2,'0');
}
function paintLive(j){
  const set = (sel, val) => { document.querySelectorAll(sel).forEach(el=>{ el.textContent = val; }); };
  const s = j.status;
  if(!s) return;
  set('[data-live=listeners]', s.listeners);
  set('[data-live=peak]', s.peak);
  set('[data-live=unique]', s.unique);
  set('[data-live=max]', s.max);
  set('[data-live=bitrate]', s.bitrate ? s.bitrate+' kbps' : '--');
  set('[data-live=uptime]', fmtUptime(s.uptime));
  set('[data-live=title]', s.title || 'Nothing playing');
  const dots = document.querySelectorAll('[data-live=dot]');
  dots.forEach(d=>{ d.className = 'dot ' + (s.on_air ? 'on' : 'off'); });
  const bars = document.querySelectorAll('[data-live=bar]');
  const pct = s.max ? Math.min(100, Math.round(s.listeners / s.max * 100)) : 0;
  bars.forEach(b=>{ b.style.width = pct + '%'; });
  const st = document.querySelectorAll('[data-live=state]');
  st.forEach(el=>{ el.textContent = s.on_air ? 'On Air' : 'Off Air'; });
  if(j.history && j.history.length){
    const list = document.getElementById('upr-history');
    if(list){
      list.innerHTML = j.history.map(h=>'<tr><td class="muted" style="width:80px">'+esc(h.time)+'</td><td>'+esc(h.title)+'</td></tr>').join('');
    }
  }
  const svc = document.querySelectorAll('[data-live=autodj]');
  svc.forEach(el=>{ el.textContent = j.autodj ? 'running' : 'stopped'; el.style.color = j.autodj ? 'var(--green)' : 'var(--red2)'; });
  document.title = (s.on_air ? '\u25B6 ' : '') + (window.UPR.title||'Utah Pirate Radio') + (s.title ? ' - ' + s.title : '');
}
function esc(s){ return String(s).replace(/[&<>"']/g, c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])); }
function poll(){
  api('status').then(paintLive).catch(()=>{});
}
window.uprPaintLive = paintLive;
if(document.querySelector('[data-live]')){
  poll();
  setInterval(poll, 10000);
}

/* ---- smooth volume slider display ---- */
document.querySelectorAll('input[data-out]').forEach(sl=>{
  const out = document.getElementById(sl.getAttribute('data-out'));
  if(!out) return;
  const upd = ()=> out.textContent = sl.value + (sl.getAttribute('data-suffix')||'');
  sl.addEventListener('input', upd); upd();
});
})();
