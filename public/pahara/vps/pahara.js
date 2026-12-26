// 🛡️ FFT Pahara — the VPS program (runs as a systemd service: pahara).
// Every minute: 1) runs the website's auto check (so it works every minute, not every 10),
//               2) asks the website for new alerts and sends them to the phones (Web Push),
//               3) if the website does not answer for 5 minutes → "🔴 site down" (and "🟢 back" later).
//               4) 🎞️ cuts the frames of new videos with ffmpeg (instead of the hosting),
//               5) 💬 sends the queued comment replies one by one, 45-100 s apart (nothing waits on the hosting),
//               6) 💾 takes a backup of the website's data every night at 3:30 AM (keeps 7).
// It only WATCHES and helps: it never posts a video, never deletes anything on the website.
'use strict';
const fs = require('fs');
const path = require('path');
const { execFile } = require('child_process');
const webpush = require('web-push');

const DIR = __dirname;
const CFG = JSON.parse(fs.readFileSync(path.join(DIR, 'config.json'), 'utf8'));   // { site, token }
const VER = 3;   // the website shows it, so the owner knows when to run the install command again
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
  if (CFG.testHttp) url = url.replace('https://127.0.0.1', 'http://127.0.0.1');   // (only the local test setup)
  const c = new AbortController(); const t = setTimeout(() => c.abort(new Error('timeout')), ms);
  try { return await fetch(url, { ...opt, signal: c.signal, headers: { 'User-Agent': 'FFT-Pahara-VPS', 'Content-Type': 'application/json', Connection: 'close', ...(opt.headers || {}) } }); }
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
  const u = `${CFG.site}/api/pahara.php?do=poll&k=${CFG.token}&since=${S.last}&vapid=${S.vapid.publicKey}&down=${downMinutes()}&v=${VER}`;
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
    if (j.job) frames(j.job);
    if (j.drip > 0) drip();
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

// 🎞️ frames: download the video, cut 3 frames for the AI (512 px) + 8 small ones for Video Insights (240 px), send them back
const TMP = path.join(DIR, 'tmp'); fs.mkdirSync(TMP, { recursive: true });
const run = (bin, args, ms = 120000) => new Promise((ok, no) => execFile(bin, args, { timeout: ms, maxBuffer: 4 << 20 }, (e, out) => (e ? no(e) : ok(String(out)))));
let framing = false;
async function frames(job) {
  if (framing) return; framing = true;
  const vid = path.join(TMP, job.id + '.mp4'); const made = [];
  try {
    const r = await get(job.url, 600000); if (!r.ok) throw new Error('video HTTP ' + r.status);
    fs.writeFileSync(vid, Buffer.from(await r.arrayBuffer()));
    let dur = parseFloat(await run('ffprobe', ['-v', 'error', '-show_entries', 'format=duration', '-of', 'csv=p=0', vid]).catch(() => '0')) || 0;
    const cut = async (at, w, q, name) => { const f = path.join(TMP, name); made.push(f);
      await run('ffmpeg', ['-y', '-ss', at.toFixed(2), '-i', vid, '-frames:v', '1', '-vf', `scale=${w}:-2`, '-q:v', String(q), f]).catch(() => {});
      return fs.existsSync(f) && fs.statSync(f).size > 500 ? fs.readFileSync(f).toString('base64') : null; };
    const out = { id: job.id, ai: [], keep: [], dur: Math.round(dur * 10) / 10 };
    const D = dur > 0 ? dur : 10;
    if (job.ai) for (const [i, p] of [0.15, 0.5, 0.85, -1].entries()) { const b = await cut(p < 0 ? Math.max(0.5, D - 1) : Math.max(0.5, D * p), 512, 5, `${job.id}_a${i}.jpg`); if (b) out.ai.push(b); }   // -1 = 1 second before the end (the END text)
    if (job.keep && dur > 0) for (const [i, p] of [0.02, 0.12, 0.25, 0.4, 0.55, 0.7, 0.85, 0.97].entries()) { const b = await cut(dur * p, 240, 6, `${job.id}_k${i}.jpg`); if (b) out.keep.push(b); }
    const s2 = await get(`${CFG.site}/api/pahara.php?do=frames&k=${CFG.token}`, 60000, { method: 'POST', body: JSON.stringify(out) });
    log('frames', job.id, 'ai', out.ai.length, 'keep', out.keep.length, 'HTTP', s2.status);
  } catch (e) { log('frames failed', job.id, e.message); }
  finally { for (const f of [vid, ...made]) fs.rmSync(f, { force: true }); framing = false; }
}

// 💬 the queued comment replies: one now, the next 45-100 s later (randomly), until none are left or the daily limit is reached
let dripping = false;
async function drip() {
  if (dripping) return; dripping = true;
  try {
    for (let n = 0; n < 60; n++) {
      const r = await get(`${CFG.site}/api/pahara.php?do=drip&k=${CFG.token}`, 60000, { method: 'POST', body: '{}' });
      const j = r.ok ? await r.json() : {};
      if (j.sent) log('reply sent,', j.left, 'left'); else if (j.err) log('reply not sent:', j.err);
      if (!j.left || j.busy || j.limit) break;
      await new Promise((ok) => setTimeout(ok, (45 + Math.random() * 55) * 1000));
    }
  } catch (e) { log('replies failed', e.message); }
  finally { dripping = false; }
}

// 💾 the nightly backup: 3:30 AM Bangladesh time (and once right after the first start); the newest 7 are kept
const BK = path.join(DIR, 'backups'); fs.mkdirSync(BK, { recursive: true });
let backing = false;
async function backup(force) {
  const bd = new Date(Date.now() + 6 * 3600000); const day = bd.toISOString().slice(0, 10);   // the date in Bangladesh
  const h = bd.getUTCHours() + bd.getUTCMinutes() / 60;
  const due = force || (h >= 3.5 && h < 9 && S.backupDay !== day);   // from 3:30 AM (later the same morning if the VPS was off)
  if (backing || !due || Date.now() - (S.backupFailAt || 0) < 10 * 60000) return;   // after a failure: again in 10 minutes
  backing = true;
  try {
    const r = await get(`${CFG.site}/api/pahara.php?do=backup&k=${CFG.token}`, 600000);
    if (!r.ok) throw new Error('HTTP ' + r.status);
    const buf = Buffer.from(await r.arrayBuffer());
    if (buf.length < 100 || buf.slice(0, 2).toString() !== 'PK') throw new Error('not a zip');
    const f = path.join(BK, `ffteditt-${day}.zip`); fs.writeFileSync(f + '.tmp', buf); fs.renameSync(f + '.tmp', f); fs.chmodSync(f, 0o600);
    const all = fs.readdirSync(BK).filter((x) => /^ffteditt-.*\.zip$/.test(x)).sort();
    for (const old of all.slice(0, Math.max(0, all.length - 7))) fs.rmSync(path.join(BK, old), { force: true });
    S.backupDay = day; save();
    await get(`${CFG.site}/api/pahara.php?do=backup_done&k=${CFG.token}`, 30000, { method: 'POST', body: JSON.stringify({ size: buf.length, kept: Math.min(all.length, 7) }) });
    log('backup saved', f, Math.round(buf.length / 1024), 'KB');
  } catch (e) { log('backup failed', e.message); S.backupFailAt = Date.now(); save(); }
  finally { backing = false; }
}

async function minute() { await poll(); tick(); backup(!S.backupDay && !!S.cron); }   // the first backup right after the first start
log('FFT Pahara started for', CFG.site);
minute();
setInterval(minute, CFG.every || 60000);
