<?php
// 👥 Player Kick: every player and his photo in one place — saved on the website, so every phone and computer shows the same.
require __DIR__ . '/../_boot.php';
$admin = require_login();
$d = pk_load();
page_start('Players & photos', 'players', $admin);
?>
<link rel="stylesheet" href="/assets/digital.css?v=1">
<style>
.pk-k{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px;margin:10px 0 14px}.pk-k>div{background:#111a3a;border:1px solid #24305e;border-radius:12px;padding:10px 12px}.pk-k small{display:block;font-size:12px;opacity:.75}.pk-k b{font-size:22px}
.pk-add{display:flex;gap:8px;flex-wrap:wrap}.pk-add input,.pk-add select,.pk-f input{background:#0b1024;color:#e5e7eb;border:1px solid #2a3a6a;border-radius:8px;padding:9px;font-size:14px}
.pk-add input#pkName{flex:1 1 100%;min-width:0}.pk-add select{flex:1 1 auto;min-width:0}.pk-add input#pkNum{width:70px;flex:none}
.pk-btn{background:#2563eb;color:#fff;border:none;border-radius:8px;padding:9px 16px;font-weight:700;font-size:14px;cursor:pointer}.pk-h1{font-size:24px;margin:4px 0 2px}
.pk-f{display:flex;gap:8px;align-items:center;margin:4px 0 12px;flex-wrap:wrap}.pk-f input{flex:1;min-width:160px}
.pk-chip{border:1px solid #2a3a6a;background:transparent;color:#e5e7eb;border-radius:20px;padding:6px 12px;font-size:13px;cursor:pointer}.pk-chip.on{background:#2563eb;border-color:#2563eb}
.pk-g{display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:12px}
.pk-p{background:#111a3a;border:1px solid #24305e;border-radius:14px;overflow:hidden;display:flex;flex-direction:column}
.pk-ph{height:200px;background:linear-gradient(#334155,#1e293b) center/cover no-repeat;position:relative;display:flex;align-items:center;justify-content:center;font-size:34px;color:#64748b}
.pk-ph .n{position:absolute;top:6px;right:6px;background:#0b1024cc;border-radius:6px;padding:2px 7px;font-size:12px;color:#e5e7eb}
.pk-ph .ai{position:absolute;top:6px;left:6px;background:#7c3aed;border-radius:6px;padding:2px 6px;font-size:11px;color:#fff}
.pk-p input.pk-nm{display:block;margin:8px 8px 0;background:transparent;border:1px solid transparent;color:#fff;font-weight:700;font-size:15px;padding:3px 4px;border-radius:6px;width:calc(100% - 16px);box-sizing:border-box;min-width:0;height:auto}.pk-p input.pk-nm:focus{border-color:#2a3a6a;background:#0b1024}
.pk-cn{padding:2px 12px 6px;font-size:12px;opacity:.75;display:flex;gap:6px;align-items:center}.pk-p .pk-cn input{width:46px;min-width:0;height:auto;background:#0b1024;color:#e5e7eb;border:1px solid #2a3a6a;border-radius:6px;padding:2px 4px;font-size:12px}
.pk-bs{display:flex;gap:6px;padding:0 8px 8px;margin-top:auto}.pk-bs button{flex:1;border:1px solid #2a3a6a;background:#16203f;color:#fff;border-radius:8px;padding:7px 0;font-size:15px;cursor:pointer}
.pk-bs .g{background:linear-gradient(135deg,#7c3aed,#2563eb);border:none}.pk-bs .x{flex:.6;color:#f87171}
.pk-gen{position:fixed;inset:0;background:#000a;display:flex;align-items:center;justify-content:center;z-index:999;padding:14px}.pk-gen[hidden]{display:none}
.pk-gen>div{background:#151f45;border:2px solid #7c3aed;border-radius:16px;padding:14px;max-width:420px;width:100%;max-height:92vh;overflow:auto}
.pk-gen h3{margin:0 0 6px}.pk-gen textarea,.pk-gen input{width:100%;box-sizing:border-box;background:#0b1024;color:#fff;border:1px solid #2a3a6a;border-radius:8px;padding:9px;font-size:14px}
.pk-gen img{display:block;width:200px;height:300px;object-fit:cover;border-radius:12px;margin:10px auto}
.pk-row{display:flex;gap:8px;margin-top:10px}.pk-row button{flex:1;padding:10px;border-radius:10px;border:1px solid #2a3a6a;background:#16203f;color:#fff;font-weight:600;cursor:pointer}.pk-row .ok{background:#16a34a;border:none}
.pk-msg{font-size:13px;margin-top:8px;color:#fbbf24}
</style>

<div class="dg">
  <h1 class="pk-h1">👥 প্লেয়ার ও ছবি</h1>
  <p class="muted">Player Kick-এর সব প্লেয়ার। এখানে একবার বসালে সব ফোনে আর কম্পিউটারে দেখাবে।</p>

  <div class="pk-k"><div><small>মোট প্লেয়ার</small><b id="kAll">–</b></div><div><small>📷 ছবি আছে</small><b id="kPh">–</b></div><div><small>💰 AI খরচ</small><b id="kUsd">$<?= number_format((float) (setting_get('img_spend') ?? 0), 2) ?></b></div></div>

  <section class="card"><h2 style="margin-top:0">➕ নতুন প্লেয়ার</h2>
    <div class="pk-add"><input id="pkName" maxlength="20" placeholder="নাম"><select id="pkC"></select><input id="pkNum" type="number" min="1" max="99" value="10"><button class="pk-btn" id="pkAdd" type="button">➕ যোগ</button></div>
  </section>

  <div class="pk-f"><input id="pkFind" placeholder="🔎 খোঁজো…"><button class="pk-chip on" data-f="all" type="button">সব</button><button class="pk-chip" data-f="none" type="button">ছবি নেই</button></div>
  <div class="pk-g" id="pkGrid"><p class="muted">⏳ …</p></div>
  <input type="file" id="pkFile" accept="image/*" hidden>
</div>

<div class="pk-gen" id="pkGen" hidden><div id="pkGenIn"></div></div>

<script type="module">
import { PLAYERS } from '/playerkick/players.js?v=2';
const $ = (id) => document.getElementById(id);
const esc = (s) => String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const SRV = <?= json_encode(['roster' => $d['roster'], 'photos' => (object) array_map(fn ($p) => ['v' => (int) $p['v'], 'ai' => !empty($p['ai'])], $d['photos'])], JSON_UNESCAPED_UNICODE) ?>;
let roster = Array.isArray(SRV.roster) && SRV.roster.length ? SRV.roster : PLAYERS.map((p) => ({ ...p }));
const photos = SRV.photos || {};
let filter = 'all', fileFor = null;
const api = async (url, body) => { try { const r = await fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) }); return await r.json(); } catch (e) { return { error: 'No connection.' }; } };
const pk = (b) => api('/admin/pk_api.php', b), ig = (b) => api('/admin/imggen.php', b);

// countries (the same list as the game)
let C = [], CN = {};
try { C = (await (await fetch('/flags/flags.json?v=2')).json()).countries || []; } catch (e) { C = []; }
C.forEach((c) => { CN[c.code] = c.name; });
const flag = (code) => /^[a-z]{2}$/.test(code) ? String.fromCodePoint(...[...code.toUpperCase()].map((ch) => 0x1F1E6 + ch.charCodeAt(0) - 65)) : '🏳️';
$('pkC').innerHTML = [...C].sort((a, b) => a.name.localeCompare(b.name)).map((c) => `<option value="${c.code}">${flag(c.code)} ${esc(c.name)}</option>`).join('');
$('pkC').value = 'ar';

let saveT = 0;
const saveRoster = (now) => { clearTimeout(saveT); const go = async () => { const r = await pk({ do: 'roster', roster }); if (r.error) alert(r.error); }; if (now) return go(); saveT = setTimeout(go, 600); };
if (!Array.isArray(SRV.roster) || !SRV.roster.length) saveRoster(true);   // first time: the game's 100 players go to the website

const draw = () => {
  const q = $('pkFind').value.trim().toLowerCase();
  $('kAll').textContent = roster.length; $('kPh').textContent = roster.filter((p) => photos[p.id]).length;
  const list = roster.filter((p) => (!q || p.name.toLowerCase().includes(q)) && (filter === 'all' || !photos[p.id]));
  $('pkGrid').innerHTML = list.map((p) => { const ph = photos[p.id];
    return `<div class="pk-p" data-id="${esc(p.id)}">
      <div class="pk-ph" style="${ph ? `background-image:url('/api/pkphoto.php?id=${encodeURIComponent(p.id)}&v=${ph.v}')` : ''}">${ph ? '' : '?'}<span class="n">#${p.n}</span>${ph && ph.ai ? '<span class="ai">✨ AI</span>' : ''}</div>
      <input class="pk-nm" maxlength="20" value="${esc(p.name)}">
      <div class="pk-cn">${flag(p.c)} ${esc(CN[p.c] || p.c)} · # <input class="pk-n" type="number" min="1" max="99" value="${p.n}"></div>
      <div class="pk-bs"><button type="button" data-a="photo" title="ছবি বসাও">📷</button><button type="button" class="g" data-a="ai" title="AI দিয়ে ছবি">✨</button><button type="button" class="x" data-a="del" title="মুছে দাও">🗑</button></div></div>`; }).join('') || '<p class="muted">কেউ নেই।</p>';
};
draw();

$('pkFind').addEventListener('input', draw);
document.querySelectorAll('.pk-chip').forEach((b) => b.addEventListener('click', () => { filter = b.dataset.f; document.querySelectorAll('.pk-chip').forEach((x) => x.classList.toggle('on', x === b)); draw(); }));
$('pkAdd').addEventListener('click', () => {
  const name = $('pkName').value.trim().toUpperCase().slice(0, 20); if (!name) return;
  const n = Math.round(Number($('pkNum').value));
  roster.unshift({ id: 'u' + Date.now().toString(36), name, c: $('pkC').value, n: n >= 1 && n <= 99 ? n : 10, mine: true });
  $('pkName').value = ''; $('pkFind').value = ''; saveRoster(true); draw();
});
$('pkGrid').addEventListener('change', (e) => {
  const card = e.target.closest('.pk-p'); if (!card) return; const p = roster.find((x) => x.id === card.dataset.id);
  if (e.target.classList.contains('pk-nm')) { const v = e.target.value.trim().toUpperCase().slice(0, 20); if (v) p.name = v; e.target.value = p.name; saveRoster(); }
  if (e.target.classList.contains('pk-n')) { const v = Math.round(Number(e.target.value)); if (v >= 1 && v <= 99) p.n = v; e.target.value = p.n; saveRoster(); draw(); }
});
// a picture → smaller jpeg → website
const toJpeg = async (src) => {
  const im = await createImageBitmap(src instanceof Blob ? src : await (await fetch(src)).blob()), s = Math.min(1, 640 / Math.max(im.width, im.height));
  const c = document.createElement('canvas'); c.width = Math.round(im.width * s); c.height = Math.round(im.height * s); c.getContext('2d').drawImage(im, 0, 0, c.width, c.height);
  return c.toDataURL('image/jpeg', 0.88);
};
const putPhoto = async (id, src, ai) => {
  const r = await pk({ do: 'photo', id, data: await toJpeg(src), ai });
  if (r.error) { alert(r.error); return false; }
  photos[id] = { v: r.v, ai }; draw(); return true;
};
$('pkGrid').addEventListener('click', async (e) => {
  const b = e.target.closest('button[data-a]'); if (!b) return;
  const id = b.closest('.pk-p').dataset.id, p = roster.find((x) => x.id === id);
  if (b.dataset.a === 'photo') { fileFor = id; $('pkFile').click(); }
  if (b.dataset.a === 'ai') openGen(p);
  if (b.dataset.a === 'del') {
    if (roster.length <= 6) { alert('অন্তত ৬ জন প্লেয়ার রাখতে হবে।'); return; }
    if (!confirm(`${p.name} মুছে দেব?`)) return;
    roster = roster.filter((x) => x.id !== id); delete photos[id]; await saveRoster(true); draw();
  }
});
$('pkFile').addEventListener('change', async () => {
  const f = $('pkFile').files[0], id = fileFor; $('pkFile').value = ''; if (!f || !id) return;
  try { await putPhoto(id, f, false); } catch (err) { alert('এটা ছবি না।'); }
});

// ✨ one photo at a time (cheaper)
let genFor = null, genSrc = null;
const G = $('pkGen'), GI = $('pkGenIn');
const close = () => { G.hidden = true; GI.innerHTML = ''; };
G.addEventListener('click', (e) => { if (e.target === G) close(); });
const openGen = async (p) => {
  genFor = p; genSrc = null; G.hidden = false; GI.innerHTML = '<p>⏳ …</p>';
  const st = await ig({ do: 'status' });
  if (st.error) { GI.innerHTML = `<h3>✨ AI ছবি</h3><div class="pk-msg">⚠️ ${esc(st.error)}</div><div class="pk-row"><button type="button" data-g="close">বন্ধ</button></div>`; return; }
  if (!st.key) {
    GI.innerHTML = `<h3>✨ OpenAI (ChatGPT) key</h3><p class="muted small">platform.openai.com → API keys → Create → এখানে একবার বসাও। key তোমার ওয়েবসাইটে লুকানো থাকবে — কখনো চ্যাটে দিও না।</p>
      <input id="gKey" type="password" placeholder="sk-…" autocomplete="off"><div class="pk-row"><button type="button" data-g="close">বাতিল</button><button type="button" class="ok" data-g="key">💾 Key রাখো</button></div><div class="pk-msg"></div>`;
    return;
  }
  GI.innerHTML = `<h3>✨ AI ছবি — ${esc(p.name)}</h3>
    <p class="muted small">কেমন দেখতে হবে (জার্সির রং, চুল, দাড়ি, বয়স…)। AI একজন কাল্পনিক খেলোয়াড় বানায় — কোনো আসল মানুষের মুখ নকল করে না।</p>
    <textarea id="gDesc" rows="3">${esc(CN[p.c] || p.c)} national team shirt colours, number ${p.n} on the chest, short dark hair, about 25 years old</textarea>
    <div id="gImg"></div>
    <div class="pk-row"><button type="button" data-g="close">বাতিল</button><button type="button" class="ok" data-g="gen">✨ ছবি বানাও</button></div>
    <div class="pk-msg" id="gMsg">💰 একটা ছবি ≈ $0.02–0.05 (তোমার OpenAI key থেকে)${st.spent ? ' · এ পর্যন্ত ≈ $' + st.spent.toFixed(2) : ''}</div>`;
};
GI.addEventListener('click', async (e) => {
  const b = e.target.closest('button[data-g]'); if (!b) return;
  const g = b.dataset.g, msg = GI.querySelector('.pk-msg');
  if (g === 'close') return close();
  if (g === 'key') { const k = $('gKey').value.trim(); if (!k) return; b.disabled = true; const r = await ig({ do: 'key', key: k }); b.disabled = false; if (r.error) { msg.textContent = '⚠️ ' + r.error; return; } openGen(genFor); return; }
  if (g === 'gen') {
    b.disabled = true; b.textContent = '⏳ বানাচ্ছে… (২০–৬০ সেকেন্ড)'; $('gImg').innerHTML = '';
    const r = await ig({ do: 'gen', desc: $('gDesc').value, n: 1 });
    b.disabled = false; b.textContent = '🔁 আরেকটা বানাও';
    if (r.error) { msg.textContent = '⚠️ ' + r.error; if (r.badkey) setTimeout(() => openGen(genFor), 2500); return; }
    genSrc = (r.images || [])[0]; if (!genSrc) { msg.textContent = '⚠️ ছবি আসেনি — আবার চেষ্টা করো।'; return; }
    $('gImg').innerHTML = `<img src="${genSrc}" alt="">`;
    msg.textContent = `পছন্দ হলে ✅ রাখো · এই ছবি ≈ $${(r.usd || 0).toFixed(3)}`;
    $('kUsd').textContent = '$' + ((parseFloat($('kUsd').textContent.slice(1)) || 0) + (r.usd || 0)).toFixed(2);
    if (!GI.querySelector('[data-g="keep"]')) GI.querySelector('.pk-row').insertAdjacentHTML('beforeend', '<button type="button" class="ok" data-g="keep">✅ রাখো</button>');
    return;
  }
  if (g === 'keep' && genSrc && genFor) { b.disabled = true; if (await putPhoto(genFor.id, genSrc, true)) close(); else b.disabled = false; }
});
</script>
<?php page_end();
