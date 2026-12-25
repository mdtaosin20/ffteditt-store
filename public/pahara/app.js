// 🛡️ FFT Pahara — the phone app. It reads the watchman's checks from the website and turns on notifications
// (the VPS sends them). The key comes once from the admin panel's "📱 Open on this phone" link and stays on this phone.
(() => {
  const $ = (s) => document.querySelector(s);
  const BN = (s) => String(s).replace(/\d/g, (d) => '০১২৩৪৫৬৭৮৯'[d]);
  const esc = (s) => String(s ?? '').replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const clock = (t) => { const d = new Date(t * 1000); let h = d.getHours(); const ap = h >= 12 ? 'PM' : 'AM'; h = h % 12 || 12; return `${h}:${String(d.getMinutes()).padStart(2, '0')} ${ap}`; };
  const when = (t) => { const d = new Date(t * 1000), n = new Date(); const y = new Date(n); y.setDate(n.getDate() - 1);
    if (d.toDateString() === n.toDateString()) return clock(t);
    if (d.toDateString() === y.toDateString()) return 'গতকাল ' + clock(t);
    return BN(d.getDate()) + ' ' + ['জানু', 'ফেব্রু', 'মার্চ', 'এপ্রিল', 'মে', 'জুন', 'জুলাই', 'আগস্ট', 'সেপ্টে', 'অক্টো', 'নভে', 'ডিসে'][d.getMonth()] + ' ' + clock(t); };
  const ago = (t, now) => { const m = Math.max(0, Math.round((now - t) / 60)); return m < 1 ? 'এইমাত্র' : m < 60 ? BN(m) + ' মিনিট আগে' : m < 1440 ? BN(Math.round(m / 60)) + ' ঘণ্টা আগে' : BN(Math.round(m / 1440)) + ' দিন আগে'; };
  const toast = (t) => { const e = $('#toast'); e.textContent = t; e.style.display = 'block'; clearTimeout(e._t); e._t = setTimeout(() => { e.style.display = 'none'; }, 3200); };

  // 🔑 the key: from the admin panel link (#t=…), then kept on this phone
  const NATIVE = window.PaharaNative || null;   // inside the Android APK: notifications come from the app itself
  let K = ''; try { K = localStorage.getItem('ph_k') || ''; } catch (_) { /* ignore */ }
  const hm = location.hash.match(/t=([a-f0-9]{32,})/i);
  window.addEventListener('hashchange', () => { if (/t=[a-f0-9]{32,}/i.test(location.hash)) location.reload(); });   // the admin link opened in a tab that was already open
  if (hm) { K = hm[1]; try { localStorage.setItem('ph_k', K); } catch (_) { /* ignore */ } history.replaceState(null, '', '/pahara/'); }

  const api = async (d, body) => {
    const r = await fetch(`/api/pahara.php?do=${d}${d === 'status' && body === 'fresh' ? '&fresh=1' : ''}`, { method: body && body !== 'fresh' ? 'POST' : 'GET', headers: { 'X-Pahara-Key': K, 'Content-Type': 'application/json' }, body: body && body !== 'fresh' ? JSON.stringify(body) : undefined, cache: 'no-store' });
    if (r.status === 403) throw new Error('key');
    return r.json();
  };

  if ('serviceWorker' in navigator) navigator.serviceWorker.register('/pahara/sw.js', { scope: '/pahara/' }).catch(() => {});
  navigator.serviceWorker && navigator.serviceWorker.addEventListener('message', (e) => { if (e.data === 'refresh') load(); });

  if (!K) {
    $('#app').innerHTML = `<div class="connect"><img src="/pahara/icon-192.png" alt=""><h2>🛡️ FFT Pahara</h2>
      <p>এই ফোনটা এখনো যুক্ত হয়নি।<br><br>কম্পিউটার বা এই ফোনে <b>অ্যাডমিন প্যানেল → 🛡️ পাহারাদার</b> খোলো, তারপর <b>“📱 এই ফোনে অ্যাপ খোলো”</b> চাপো।</p></div>`;
    return;
  }

  let S = null, tab = (location.hash.replace('#', '') || 'now');
  const LV = { bad: 'বড় সমস্যা', warn: 'ছোট সমস্যা', ok: 'ঠিক হয়েছে', report: 'রিপোর্ট', test: 'টেস্ট', down: 'সাইট বন্ধ', idea: 'পরের ভিডিও' };
  const alertCard = (e) => `<div class="al ${esc(e.lvl)}"><span class="t">${when(e.at)}</span><b>${esc(e.title)}</b>${esc(e.body)}</div>`;

  const pages = {
    now() {
      const bad = S.checks.filter((c) => c.state === 'bad').length, warn = S.checks.filter((c) => c.state === 'warn').length;
      const st = bad ? 'bad' : warn ? 'warn' : 'ok';
      const vpsAge = S.vps_seen ? S.now - S.vps_seen : 1e9;
      const big = st === 'ok' ? ['✅', 'সব ঠিক আছে', `${BN(S.checks.length)}টা যাচাইয়ের ${BN(S.checks.length)}টাই সবুজ`]
        : st === 'bad' ? ['🚨', `${BN(bad + warn)}টা সমস্যা`, 'নিচে লাল দাগ দেওয়াগুলো আগে দেখো'] : ['⚠️', `${BN(warn)}টা ছোট সমস্যা`, 'নিচে হলুদ দাগ দেওয়াগুলো দেখো'];
      const idea = S.events.find((e) => e.lvl === 'idea');   // 🎬 the plan for the next video, always on top
      return (idea ? `<div class="sec">🎬 পরের ভিডিও কী বানাবে</div>${alertCard(idea)}` : '') + `<div class="big ${st}"><span class="e">${big[0]}</span><div><b>${big[1]}</b><small>${big[2]}</small></div></div>
        <div class="k"><div><b>${BN(S.stats.videos)}</b>আজ ভিডিও</div><div><b>${BN(S.stats.replies)}</b>রিপ্লাই</div><div><b>$${S.stats.ai.toFixed(2)}</b>AI খরচ</div></div>
        <div class="k" style="margin-top:8px"><div><b style="font-size:15px">${S.stats.next ? when(S.stats.next) : '—'}</b>পরের পোস্ট</div>
          <div><b style="font-size:15px;color:${vpsAge < 300 ? 'var(--ok)' : 'var(--bad)'}">${vpsAge < 300 ? 'চালু' : S.vps_seen ? 'সাড়া নেই' : 'যুক্ত হয়নি'}</b>VPS</div>
          <div><b style="font-size:15px">${S.stats.last_tick ? ago(S.stats.last_tick, S.now) : '—'}</b>শেষ অটো চেক</div></div>
        <div class="sec">✅ এখনকার যাচাই</div>
        <div class="card">${S.checks.map((c) => `<div class="chk"><span>${esc(c.label)}</span><span class="pill p-${c.state}">${esc(c.note)}</span></div>`).join('')}</div>
        <div class="sec">🔔 সাম্প্রতিক সতর্কতা</div>
        ${S.events.filter((e) => e.lvl !== 'report' && e.lvl !== 'idea').slice(0, 5).map(alertCard).join('') || '<div class="empty">এখনো কোনো সতর্কতা নেই 🎉</div>'}`;
    },
    alerts() {
      const ev = S.events.filter((e) => e.lvl !== 'report');
      return `<div class="sec">🔔 সব সতর্কতা (শেষ ${BN(ev.length)}টা)</div>` + (ev.map(alertCard).join('') || '<div class="empty">এখনো কোনো সতর্কতা নেই 🎉</div>');
    },
    report() {
      const ev = S.events.filter((e) => e.lvl === 'report');
      return `<div class="sec">📊 সকালের রিপোর্ট</div>` + (ev.map(alertCard).join('') || `<div class="empty">প্রথম রিপোর্ট আসবে কাল ${esc(S.cfg.report_at)}-এ (${clock(Date.parse('2000-01-01T' + S.cfg.report_at + ':00') / 1000)})</div>`);
    },
    set() {
      if (NATIVE) return `<div class="sec">🔔 নোটিফিকেশন</div>
        <div class="note" style="color:var(--ok)">📲 এটা APK অ্যাপ — নোটিফিকেশন অ্যাপ নিজেই আনে, প্রতি মিনিটে দেখে।</div>
        <button class="btn" id="bPush">⚙️ নোটিফিকেশন আর ব্যাটারির সেটিং</button>
        <button class="btn g" id="bTest">📨 টেস্ট বার্তা পাঠাও</button>` + setRest();
      const perm = 'Notification' in window ? Notification.permission : 'none';
      const on = perm === 'granted' && S.subs > 0;
      return `<div class="sec">🔔 নোটিফিকেশন</div>
        ${on ? '<div class="note" style="color:var(--ok)">✅ এই ফোনে নোটিফিকেশন চালু আছে।</div>' : '<div class="note">অ্যাপ বন্ধ থাকলেও সতর্কতা পেতে নিচের বাটন চাপো, তারপর <b>Allow</b> দাও।</div>'}
        <button class="btn" id="bPush">${on ? '🔄 আবার যুক্ত করো' : '🔔 নোটিফিকেশন চালু করো'}</button>
        <button class="btn g" id="bTest">📨 টেস্ট বার্তা পাঠাও</button>
        ${!S.vapid ? '<div class="note" style="color:var(--warn)">⚠️ VPS এখনো যুক্ত হয়নি — অ্যাডমিন প্যানেলের পাহারাদার পেজ থেকে VPS-এর ইনস্টল কমান্ড চালাও। তারপর নোটিফিকেশন চালু করা যাবে।</div>' : ''}` + setRest();
    },
  };
  const setRest = () => `
        <div class="sec">⚙️ কোন কোন সতর্কতা</div>
        <div class="card">
          <div class="row"><span>🚨 জরুরি (দুইবার পোস্ট, না যাওয়া, সাইট বন্ধ)</span><input type="checkbox" class="sw" data-c="urgent" ${S.cfg.urgent ? 'checked' : ''}></div>
          <div class="row"><span>⚠️ ছোট (টাইটেল দেরি, কমেন্ট আটকে)</span><input type="checkbox" class="sw" data-c="minor" ${S.cfg.minor ? 'checked' : ''}></div>
          <div class="row"><span>☀️ সকালের রিপোর্ট</span><input type="checkbox" class="sw" data-c="report" ${S.cfg.report ? 'checked' : ''}></div>
          <div class="row"><span>⏰ রিপোর্টের সময়</span><input type="time" id="rAt" value="${esc(S.cfg.report_at)}"></div>
        </div>
        <div class="note">সাইট বন্ধ হওয়ার খবর সবসময় আসবে — ওটা VPS নিজে পাঠায়।</div>
        <button class="btn r" id="bOut">🔌 এই ফোন থেকে সংযোগ মুছে দাও</button>`;

  const NAV = [['now', '🏠', 'এখন'], ['alerts', '🔔', 'সতর্কতা'], ['report', '📊', 'রিপোর্ট'], ['set', '⚙️', 'সেটিং']];
  const draw = () => {
    if (!S) return;
    const openN = S.open || 0;
    $('#app').innerHTML = `<div class="top"><button class="rf" id="bRf">🔄</button><h1><img src="/pahara/icon-192.png" alt="">FFT Pahara</h1>
      <small>শেষ যাচাই: ${S.checked ? clock(S.checked) : '—'} · প্রতি ৫ মিনিটে</small></div>
      <div class="pg on">${pages[tab] ? pages[tab]() : pages.now()}</div>
      <nav class="nav">${NAV.map(([id, ic, t]) => `<button data-t="${id}" class="${tab === id ? 'on' : ''}"><span class="${id === 'alerts' && openN ? 'dot' : ''}">${ic}${id === 'alerts' && openN ? `<i>${BN(openN)}</i>` : ''}</span>${t}</button>`).join('')}</nav>`;
    document.querySelectorAll('.nav button').forEach((b) => b.onclick = () => { tab = b.dataset.t; history.replaceState(null, '', '#' + tab); draw(); scrollTo(0, 0); });
    $('#bRf').onclick = () => load(true);
    if (tab === 'set') {
      $('#bPush').onclick = NATIVE ? () => NATIVE.settings() : enablePush;
      $('#bTest').onclick = async () => { await api('test', {}); toast('📨 পাঠানো হয়েছে — ১ মিনিটের মধ্যে নোটিফিকেশন আসবে'); };
      document.querySelectorAll('[data-c]').forEach((x) => x.onchange = async () => { const r = await api('cfg', { [x.dataset.c]: x.checked }); S.cfg = r.cfg; toast('💾 সেভ হয়েছে'); });
      $('#rAt').onchange = async (e) => { const r = await api('cfg', { report_at: e.target.value }); S.cfg = r.cfg; toast('💾 রিপোর্ট আসবে ' + clock(Date.parse('2000-01-01T' + r.cfg.report_at + ':00') / 1000) + '-এ'); };
      $('#bOut').onclick = () => { if (!confirm('এই ফোন থেকে পাহারাদারের সংযোগ মুছে দেব?')) return; try { localStorage.removeItem('ph_k'); } catch (_) { /* ignore */ } if (NATIVE) return NATIVE.disconnect(); location.reload(); };
    }
  };

  const b64 = (s) => { const p = '='.repeat((4 - s.length % 4) % 4), r = atob((s + p).replace(/-/g, '+').replace(/_/g, '/')); return Uint8Array.from([...r].map((c) => c.charCodeAt(0))); };
  async function enablePush() {
    try {
      if (!('serviceWorker' in navigator) || !('PushManager' in window)) return toast('এই ব্রাউজারে নোটিফিকেশন চলে না — Chrome দিয়ে খোলো');
      if (!S.vapid) return toast('আগে VPS যুক্ত করতে হবে (অ্যাডমিন প্যানেল → পাহারাদার)');
      if (await Notification.requestPermission() !== 'granted') return toast('নোটিফিকেশনের অনুমতি দেওয়া হয়নি — ফোনের Settings থেকে চালু করো');
      const reg = await navigator.serviceWorker.ready;
      let sub = await reg.pushManager.getSubscription();
      if (sub) await sub.unsubscribe();
      sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: b64(S.vapid) });
      const r = await api('sub', { sub: sub.toJSON() });
      if (!r.ok) throw new Error('save');
      toast('✅ নোটিফিকেশন চালু হয়েছে'); load();
    } catch (e) { toast('⚠️ চালু করা গেল না: ' + (e.message || e)); }
  }

  async function load(fresh) {
    try { S = await api('status', fresh ? 'fresh' : undefined); draw(); if (fresh) toast('🔄 নতুন করে যাচাই করা হলো'); }
    catch (e) {
      if (e.message === 'key') { try { localStorage.removeItem('ph_k'); } catch (_) { /* ignore */ } $('#app').innerHTML = '<div class="connect"><h2>🔑 সংযোগ বাতিল</h2><p>অ্যাডমিন প্যানেল থেকে আবার “📱 এই ফোনে অ্যাপ খোলো” চাপো।</p></div>'; return; }
      if (!S) $('#app').innerHTML = '<div class="connect"><h2>📡 সাইটে পৌঁছানো যাচ্ছে না</h2><p>ইন্টারনেট দেখো। সাইট বন্ধ হলে VPS নিজেই নোটিফিকেশন পাঠাবে।</p></div>';
      else toast('📡 সাইটে পৌঁছানো যাচ্ছে না');
    }
  }
  load(); setInterval(() => { if (!document.hidden) load(); }, 60000);
  document.addEventListener('visibilitychange', () => { if (!document.hidden) load(); });
})();
