// 🔒 Lock settings + 🖥️ Desktop version — for the games' menu (Player / Cup / Club / Hero / Number / Action Kick).
//  - Lock: while it is on, scrolling over the menu can never move a slider, a list or a tick box (on a phone a finger
//    that scrolls often lands on a slider and changes it). START still works. Remembered for each game.
//  - Desktop version: the page is shown like a computer's website (1280 wide, menu in two columns), like Chrome's
//    "Desktop site" — fixed in place (no zoom, also not when typing a number). Remembered for all the games. The game picture keeps its shape.
(() => {
  const KEY_LOCK = 'fft_lock_' + location.pathname.split('/')[1];
  const KEY_DESK = 'fft_desktop';
  const get = (k) => { try { return localStorage.getItem(k) === '1'; } catch (e) { return false; } };
  const set = (k, on) => { try { localStorage.setItem(k, on ? '1' : '0'); } catch (e) {} };

  // 🖥️ desktop: done at once (before the page is laid out)
  const desk = get(KEY_DESK);
  if (desk) {
    const apply = () => { let m = document.querySelector('meta[name=viewport]'); if (!m) { m = document.createElement('meta'); m.name = 'viewport'; document.head.appendChild(m); } m.content = 'width=1280, user-scalable=no'; };   // fixed: typing a number never zooms in, pinching never zooms
    if (document.querySelector('meta[name=viewport]')) apply(); else document.addEventListener('DOMContentLoaded', apply);
  }

  const css = `
  .mt-bar{display:flex;gap:8px;margin:0 0 12px;flex-wrap:wrap}
  .mt-sw{flex:1 1 150px;display:flex;align-items:center;justify-content:space-between;gap:10px;padding:10px 12px;border-radius:12px;border:1px solid #2a4a9a;background:#0f1838;color:#fff;font:700 15px/1.2 system-ui,sans-serif;cursor:pointer;user-select:none;-webkit-tap-highlight-color:transparent}
  .mt-sw small{display:block;font-weight:500;font-size:11.5px;color:#9fb0d6;margin-top:2px}
  .mt-sw i{flex:none;position:relative;width:44px;height:26px;border-radius:13px;background:#33406a;transition:background .15s}
  .mt-sw i:after{content:"";position:absolute;top:3px;left:3px;width:20px;height:20px;border-radius:50%;background:#fff;transition:left .15s}
  .mt-sw.on{border-color:#f5b400;background:#2a220a}
  .mt-sw.on i{background:#f5b400} .mt-sw.on i:after{left:21px}
  .mt-sw.d.on{border-color:#3ddc97;background:#0c2a1f} .mt-sw.d.on i{background:#3ddc97}
  .card.mt-locked .mt-x{opacity:.5;filter:saturate(.6)}
  .card.mt-locked input:not(.mt-keep),.card.mt-locked select,.card.mt-locked textarea{pointer-events:none}
  .mt-toast{position:fixed;left:50%;bottom:22px;transform:translateX(-50%);z-index:99999;background:#2a220a;color:#ffd54a;border:1px solid #f5b400;border-radius:12px;padding:10px 16px;font:700 14px system-ui,sans-serif;box-shadow:0 8px 24px rgba(0,0,0,.5);opacity:0;transition:opacity .2s;pointer-events:none;max-width:90vw;text-align:center}
  .mt-toast.show{opacity:1}
  @media (min-width:760px){.card>.mt-bar{grid-column:1}}`;   // left column, so the settings stay beside CONTROL (a full-width row pushed them all below it)

  const KEEP = new Set(['go', 'install']);   // these keep working while locked
  const isSetting = (el, card) => {
    if (!el || !card.contains(el) || el.closest('.mt-bar')) return false;
    const b = el.closest('button'); if (b) return !KEEP.has(b.id);
    return !!el.closest('input,select,textarea,label,.teams [role=button],.teams .pick,.teams .t');
  };

  function start() {
    const card = document.querySelector('.menu > .card'); if (!card || card.querySelector('.mt-bar')) return;
    const st = document.createElement('style'); st.textContent = css; document.head.appendChild(st);
    const bar = document.createElement('div'); bar.className = 'mt-bar';
    bar.innerHTML = '<div class="mt-sw l" role="switch" tabindex="0"><span>🔒 Lock settings<small>scrolling can\'t change anything</small></span><i></i></div>'
      + '<div class="mt-sw d" role="switch" tabindex="0"><span>🖥️ Desktop version<small>like a computer\'s website</small></span><i></i></div>';
    const h1 = card.querySelector('h1'); (h1 && h1.nextElementSibling ? h1.nextElementSibling : card.firstChild).after(bar);
    const toast = document.createElement('div'); toast.className = 'mt-toast'; document.body.appendChild(toast);
    let tt = 0; const say = (t) => { toast.textContent = t; toast.classList.add('show'); clearTimeout(tt); tt = setTimeout(() => toast.classList.remove('show'), 1800); };

    const lsw = bar.querySelector('.l'), dsw = bar.querySelector('.d');
    const mark = () => { for (const el of card.querySelectorAll(':scope > *:not(.mt-bar):not(h1):not(.btns):not(.app)')) el.classList.add('mt-x'); };
    const lock = (on, tell) => {
      card.classList.toggle('mt-locked', on); lsw.classList.toggle('on', on); lsw.setAttribute('aria-checked', on);
      lsw.querySelector('span').firstChild.textContent = on ? '🔒 Settings locked' : '🔓 Lock settings';
      if (on) mark(); set(KEY_LOCK, on);
      if (tell) say(on ? '🔒 Locked — scrolling can\'t change the settings now' : '🔓 Unlocked — you can change the settings');
    };
    lock(get(KEY_LOCK), false);
    dsw.classList.toggle('on', desk); dsw.setAttribute('aria-checked', desk);

    lsw.addEventListener('click', () => lock(!card.classList.contains('mt-locked'), true));
    dsw.addEventListener('click', () => { set(KEY_DESK, !desk); say(!desk ? '🖥️ Desktop version…' : '📱 Phone version…'); setTimeout(() => location.reload(), 350); });
    for (const sw of [lsw, dsw]) sw.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); sw.click(); } });

    // while locked: no tap, drag, wheel or key can change a setting (START still works)
    const block = (e) => {
      if (!card.classList.contains('mt-locked') || !isSetting(e.target, card)) return;
      e.preventDefault(); e.stopPropagation();
      if (e.type === 'click') say('🔒 Settings are locked — tap “Settings locked” at the top to change them');
    };
    // (touches themselves are not blocked, so the finger can still scroll the menu from anywhere — the controls just don't react)
    for (const t of ['click', 'keydown', 'input', 'change']) card.addEventListener(t, block, { capture: true });
    card.addEventListener('wheel', (e) => { if (card.classList.contains('mt-locked') && e.target.closest && e.target.closest('input,select')) e.target.blur(); }, { capture: true, passive: true });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
