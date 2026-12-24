// 🛡️ FFT Pahara — the VPS program (runs as a systemd service: pahara).
// Every minute: 1) runs the website's auto check (so it works every minute, not every 10),
//               2) asks the website for new alerts and sends them to the phones (Web Push),
//               3) if the website does not answer for 5 minutes → "🔴 site down" (and "🟢 back" later).
// It only WATCHES: it never posts, deletes or changes anything on the website.
'use strict';
const fs = require('fs');
const path = require('path');
const webpush = require('web-push');

const DIR = __dirname;
const CFG = JSON.parse(fs.readFileSync(path.join(DIR, 'config.json'), 'utf8'));   // { site, token }
const SF = path.join(DIR, 'state.json');
const BN = (s) => String(s).replace(/\d/g, (d) => '০১২৩৪৫৬৭৮৯'[d]);
const log = (...a) => console.log(new Date().toISOString(), ...a);

let S = {};
try { S = JSON.parse(fs.readFileSync(SF, 'utf8')); } catch (_) { /* first start */ }
S = Object.assign({ last: 0, subs: [], cron: '', fails: 0, downSince: 0, downAlerted: false, downLog: [], vapid: null }, S);
const save = () => { fs.writeFileSync(SF + '.tmp', JSON.stringify(S)); fs.renameSync(SF + '.tmp', SF); };
if (!S.vapid) { S.vapid = webpush.generateVAPIDKeys(); save(); log('new VAPID keys made'); }
webpush.setVapidDetails(/^https:\/\//.test(CFG.site) ? CFG.site : 'mailto:pahara@ffteditt.store', S.vapid.publicKey, S.vapid.privateKey);

async function get(url, ms, opt = {}) {
  const c = new AbortController(); const t = setTimeout(() => c.abort(new Error('timeout')), ms);
  try { return await fetch(url, { ...opt, signal: c.signal, headers: { 'User-Agent': 'FFT-Pahara-VPS', 'Content-Type': 'application/json', ...(opt.headers || {}) } }); }
  finally { clearTimeout(t); }
}

// 📨 one alert to every phone
async function push(ev) {
  const payload = JSON.stringify({ id: ev.id || 0, lvl: ev.lvl, title: ev.title, body: ev.body, tag: ev.key ? 'ph-' + ev.key : undefined, tab: ev.lvl === 'report' ? 'report' : 'alerts' });
  for (const sub of [...S.subs]) {
    try { await webpush.sendNotification(sub, payload, { TTL: 86400, urgency: ev.lvl === 'bad' || ev.lvl === 'down' ? 'high' : 'normal' }); }
    catch (e) {
      log('push failed', e.statusCode || e.message);
      if (e.statusCode === 404 || e.statusCode === 410) {   // that phone turned notifications off / reinstalled → forget it
        S.subs = S.subs.filter((s) => s.endpoint !== sub.endpoint);
        get(`${CFG.site}/api/pahara.php?do=unsub&k=${CFG.token}`, 15000, { method: 'POST', body: JSON.stringify({ endpoint: sub.endpoint }) }).catch(() => {});
      }
    }
  }
}

const downMinutes = () => {   // minutes the site did not answer in the last 24 h
  const from = Date.now() - 86400000; S.downLog = S.downLog.filter(([, b]) => b > from);
  return Math.round(S.downLog.reduce((m, [a, b]) => m + (b - Math.max(a, from)), 0) / 60000);
};

async function poll() {
  const u = `${CFG.site}/api/pahara.php?do=poll&k=${CFG.token}&since=${S.last}&vapid=${S.vapid.publicKey}&down=${downMinutes()}`;
  try {
    const r = await get(u, 30000);
    if (r.status === 403) { log('the VPS key is wrong — make a new install command in the admin panel'); return; }
    if (!r.ok) throw new Error('HTTP ' + r.status);
    const j = await r.json();
    if (S.downSince) {   // it answers again
      const mins = Math.max(1, Math.round((Date.now() - S.downSince) / 60000));
      S.downLog.push([S.downSince, Date.now()]);
      if (S.downAlerted) await push({ lvl: 'ok', title: '🟢 সাইট আবার চালু', body: `ffteditt.store আবার সাড়া দিচ্ছে (বন্ধ ছিল প্রায় ${BN(mins)} মিনিট)।`, key: 'site' });
      S.downSince = 0; S.downAlerted = false;
    }
    S.fails = 0; S.subs = Array.isArray(j.subs) ? j.subs : S.subs; S.cron = j.cron || S.cron;
    for (const ev of j.events || []) await push(ev);
    S.last = Math.max(S.last, j.last || 0);
    save();
  } catch (e) {
    S.fails++; if (!S.downSince) S.downSince = Date.now();
    log('site did not answer', S.fails, e.message);
    if (S.fails >= 5 && !S.downAlerted) {
      S.downAlerted = true;
      await push({ lvl: 'down', title: '🔴 ওয়েবসাইট বন্ধ!', body: `ffteditt.store ${BN(S.fails)} মিনিট ধরে সাড়া দিচ্ছে না। (${e.message})`, key: 'site' });
    }
    save();
  }
}

let ticking = false;
async function tick() {   // the website's auto check (the website itself makes sure two never run at once)
  if (!S.cron || ticking) return;
  ticking = true;
  try { const r = await get(S.cron, 290000); log('auto check', r.status); } catch (e) { log('auto check failed', e.message); }
  finally { ticking = false; }
}

async function minute() { await poll(); tick(); }
log('FFT Pahara started for', CFG.site);
minute();
setInterval(minute, CFG.every || 60000);
