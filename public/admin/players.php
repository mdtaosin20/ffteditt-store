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
.pk-nmw{display:flex;align-items:center;gap:4px;margin:8px 8px 0}
.pk-nmw input.pk-nm{margin:0!important;flex:1;min-width:0;width:auto!important}
.pk-cp{flex:none;width:34px;height:30px;border-radius:8px;border:1px solid #334155;background:#1e2a4a;color:#fff;font-size:15px;cursor:pointer;padding:0}
.pk-cp:hover{border-color:#ffd24a}
.pk-cpok{margin:2px 10px 0;color:#4ade80;font-size:12px;font-weight:700}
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
.pk-bl{display:flex;flex-direction:column;gap:8px;margin-top:10px}.pk-bi{display:flex;gap:10px;align-items:center;background:#0d1530;border:1px solid #1e2a4f;border-radius:10px;padding:7px}
.pk-bi.ok{border-color:#1f5a3a}.pk-bi.no{border-color:#6b5a1a}.pk-bi.done{opacity:.55}.pk-bi img{width:48px;height:60px;object-fit:cover;border-radius:6px;flex:none}
.pk-bi .t{flex:1;min-width:0}.pk-bi .t div{font-size:12px;opacity:.75;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.pk-bi select{width:100%;margin-top:4px;background:#0b1024;color:#e5e7eb;border:1px solid #2a3a6a;border-radius:6px;padding:5px;font-size:13px}
.pk-bi .s{font-size:18px;flex:none}
</style>

<div class="dg">
  <h1 class="pk-h1">👥 প্লেয়ার ও ছবি</h1>
  <p class="muted">Player Kick-এর সব প্লেয়ার। এখানে একবার বসালে সব ফোনে আর কম্পিউটারে দেখাবে।</p>

  <div class="pk-k"><div><small>মোট প্লেয়ার</small><b id="kAll">–</b></div><div><small>📷 ছবি আছে</small><b id="kPh">–</b></div><div><small>💰 AI খরচ</small><b id="kUsd">$<?= number_format((float) (setting_get('img_spend') ?? 0), 2) ?></b></div></div>

  <section class="card"><h2 style="margin-top:0">➕ নতুন প্লেয়ার</h2>
    <div class="pk-add"><input id="pkName" maxlength="20" placeholder="নাম"><select id="pkC"></select><input id="pkNum" type="number" min="1" max="99" value="10"><button class="pk-btn" id="pkAdd" type="button">➕ যোগ</button></div>
  </section>

  <section class="card"><h2 style="margin-top:0">📁 একসাথে অনেক ছবি</h2>
    <p class="muted small" style="margin:0 0 8px">ফাইলের নাম প্লেয়ারের নামে রাখো (যেমন <code>messi.jpg</code>, <code>neymar.png</code>) — ছবি বেছে নাও, অথবা সব ছবি একটা <b>ZIP</b> ফাইলে দাও। ছবিগুলো নিজে থেকেই ঠিক প্লেয়ারের ঘরে যাবে; না মিললে নিচে বেছে দিও।</p>
    <div style="display:flex;gap:8px;flex-wrap:wrap"><button class="pk-btn" id="pkBulkBtn" type="button">📁 ছবি বেছে নাও</button><button class="pk-btn" id="pkZipBtn" type="button" style="background:#7c3aed">🗜️ ZIP ফাইল দাও</button></div>
    <input type="file" id="pkBulk" accept="image/*" multiple hidden>
    <input type="file" id="pkZip" accept=".zip,application/zip,application/x-zip-compressed" hidden>
    <div id="pkBulkList"></div>
  </section>

  <div class="pk-f"><input id="pkFind" placeholder="🔎 খোঁজো…"><button class="pk-chip on" data-f="all" type="button">সব</button><button class="pk-chip" data-f="none" type="button">ছবি নেই</button></div>
  <div class="pk-g" id="pkGrid"><p class="muted">⏳ …</p></div>
  <input type="file" id="pkFile" accept="image/*" hidden>
</div>

<div class="pk-gen" id="pkGen" hidden><div id="pkGenIn"></div></div>

<script type="module">
import { PLAYERS } from '/playerkick/players.js?v=3';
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
      <div class="pk-nmw"><input class="pk-nm" maxlength="20" value="${esc(p.name)}"><button type="button" class="pk-cp" data-a="copy" title="নাম কপি করো">📋</button></div>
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
  if (b.dataset.a === 'copy') {   // 📋 the name to the clipboard (works on phones too, also without https clipboard access)
    const t = p.name; let ok = false;
    try { await navigator.clipboard.writeText(t); ok = true; } catch (_) {
      const ta = document.createElement('textarea'); ta.value = t; ta.setAttribute('readonly', ''); ta.style.cssText = 'position:fixed;top:0;left:0;opacity:0';
      document.body.appendChild(ta); ta.select(); ta.setSelectionRange(0, t.length); try { ok = document.execCommand('copy'); } catch (_) {} ta.remove();
    }
    const w = b.closest('.pk-nmw'); w.parentNode.querySelectorAll('.pk-cpok').forEach((x) => x.remove());
    const m = document.createElement('div'); m.className = 'pk-cpok'; m.textContent = ok ? '✓ কপি হয়েছে' : '⚠️ কপি হয়নি — নাম চেপে ধরে কপি করো'; if (!ok) m.style.color = '#f87171';
    w.after(m); b.textContent = ok ? '✅' : '📋';
    clearTimeout(b._t); b._t = setTimeout(() => { b.textContent = '📋'; m.remove(); }, 2000);
    return;
  }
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

// 📁 many photos at once: the file name says who it is (messi.jpg → MESSI)
const norm = (t) => String(t).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/\.[a-z0-9]+$/, '').replace(/[^a-z0-9]/g, '');
const guess = (file) => {
  const k = norm(file).replace(/\d+$/, ''); if (k.length < 3) return '';
  const exact = roster.filter((p) => norm(p.id) === k || norm(p.name) === k);
  if (exact.length === 1) return exact[0].id;
  const part = roster.filter((p) => { const n = norm(p.name); return (n.length >= 4 && k.includes(n)) || (k.length >= 4 && n.includes(k)) || (norm(p.id).length >= 4 && k.includes(norm(p.id))); });
  return part.length === 1 ? part[0].id : '';
};
let bulk = [];
const opts = (sel) => '<option value="">— কোন প্লেয়ার? —</option>' + [...roster].sort((a, b) => a.name.localeCompare(b.name)).map((p) => `<option value="${esc(p.id)}"${p.id === sel ? ' selected' : ''}>${esc(p.name)}${photos[p.id] ? ' (ছবি আছে → বদলাবে)' : ''}</option>`).join('');
const drawBulk = () => {
  if (!bulk.length) { $('pkBulkList').innerHTML = ''; return; }
  const ready = bulk.filter((x) => x.id && !x.done).length, dup = {}; bulk.forEach((x) => { if (x.id && !x.done) dup[x.id] = (dup[x.id] || 0) + 1; });
  $('pkBulkList').innerHTML = `<div class="pk-bl">${bulk.map((x, i) => `<div class="pk-bi ${x.done ? 'done' : x.id ? 'ok' : 'no'}" data-i="${i}"><img src="${x.url}" alt="">
      <div class="t"><div>${esc(x.file.name)}</div>${x.done ? `<b>✅ ${esc((roster.find((p) => p.id === x.id) || {}).name || '')}</b>` : `<select class="pk-bs-sel">${opts(x.id)}</select>${x.id && dup[x.id] > 1 ? '<div style="color:#fbbf24">⚠️ একই প্লেয়ারে একাধিক ছবি — শেষেরটা থাকবে</div>' : ''}`}</div>
      <span class="s">${x.done ? '✅' : x.err ? '⚠️' : x.id ? '🟢' : '🟡'}</span></div>`).join('')}</div>
    <div class="pk-row"><button type="button" id="pkBulkClear">বাতিল</button><button type="button" class="ok" id="pkBulkGo" ${ready ? '' : 'disabled'}>✅ ${ready}টা ছবি বসাও</button></div>
    <div class="pk-msg" id="pkBulkMsg">${bulk.filter((x) => !x.id && !x.done).length ? '🟡 হলুদগুলোর নাম মেলেনি — নিচে প্লেয়ার বেছে দাও (না দিলে বাদ যাবে)।' : ''}</div>`;
};
const takeFiles = (files) => {
  bulk.forEach((x) => URL.revokeObjectURL(x.url));
  bulk = files.slice(0, 300).map((f) => ({ file: f, url: URL.createObjectURL(f), id: guess(f.name), done: false }));
  drawBulk();
};
$('pkBulkBtn').addEventListener('click', () => $('pkBulk').click());
$('pkBulk').addEventListener('change', () => { takeFiles([...$('pkBulk').files]); $('pkBulk').value = ''; });

// 🗜️ a ZIP of photos: opened right here in the browser (nothing extra on the server), then the same name matching
const IMG = { jpg: 'image/jpeg', jpeg: 'image/jpeg', png: 'image/png', webp: 'image/webp', gif: 'image/gif' };
const unzip = async (file) => {
  const buf = new Uint8Array(await file.arrayBuffer()), dv = new DataView(buf.buffer);
  let e = -1; for (let i = buf.length - 22; i >= Math.max(0, buf.length - 65600); i--) if (dv.getUint32(i, true) === 0x06054b50) { e = i; break; }
  if (e < 0) throw new Error('This is not a ZIP file.');
  let n = dv.getUint16(e + 10, true), off = dv.getUint32(e + 16, true); const out = [], dec = new TextDecoder();
  for (let k = 0; k < n && out.length < 300; k++) {
    if (dv.getUint32(off, true) !== 0x02014b50) break;
    const method = dv.getUint16(off + 10, true), csize = dv.getUint32(off + 20, true), usize = dv.getUint32(off + 24, true);
    const nl = dv.getUint16(off + 28, true), xl = dv.getUint16(off + 30, true), cl = dv.getUint16(off + 32, true), lh = dv.getUint32(off + 42, true);
    const path = dec.decode(buf.subarray(off + 46, off + 46 + nl)); off += 46 + nl + xl + cl;
    const name = path.split('/').pop(), ext = (name.split('.').pop() || '').toLowerCase();
    if (!name || path.includes('__MACOSX') || name.startsWith('.') || !IMG[ext] || usize > 15 * 1048576) continue;   // folders, Mac leftovers, non-pictures, huge files
    const start = lh + 30 + dv.getUint16(lh + 26, true) + dv.getUint16(lh + 28, true), raw = buf.subarray(start, start + csize);
    let data;
    if (method === 0) data = raw;
    else if (method === 8) data = new Uint8Array(await new Response(new Blob([raw]).stream().pipeThrough(new DecompressionStream('deflate-raw'))).arrayBuffer());
    else continue;
    out.push(new File([data], name, { type: IMG[ext] }));
  }
  return out;
};
$('pkZipBtn').addEventListener('click', () => $('pkZip').click());
$('pkZip').addEventListener('change', async () => {
  const f = $('pkZip').files[0]; $('pkZip').value = ''; if (!f) return;
  $('pkBulkList').innerHTML = '<div class="pk-msg">⏳ ZIP খুলছে…</div>';
  try {
    const files = await unzip(f);
    if (!files.length) { $('pkBulkList').innerHTML = '<div class="pk-msg">⚠️ ZIP-এর ভেতরে কোনো ছবি (jpg / png / webp) পাওয়া যায়নি।</div>'; return; }
    takeFiles(files);
  } catch (err) { $('pkBulkList').innerHTML = `<div class="pk-msg">⚠️ ZIP খোলা গেল না: ${esc(err.message || err)}</div>`; }
});
$('pkBulkList').addEventListener('change', (e) => { const sel = e.target.closest('.pk-bs-sel'); if (!sel) return; bulk[+sel.closest('.pk-bi').dataset.i].id = sel.value; drawBulk(); });
$('pkBulkList').addEventListener('click', async (e) => {
  if (e.target.id === 'pkBulkClear') { bulk.forEach((x) => URL.revokeObjectURL(x.url)); bulk = []; drawBulk(); return; }
  if (e.target.id !== 'pkBulkGo') return;
  const todo = bulk.filter((x) => x.id && !x.done); let n = 0, bad = 0;
  e.target.disabled = true;
  for (const x of todo) {
    $('pkBulkMsg').textContent = `⏳ বসাচ্ছে… ${n + 1} / ${todo.length}`;
    try { const r = await pk({ do: 'photo', id: x.id, data: await toJpeg(x.file), ai: false }); if (r.error) { x.err = r.error; bad++; } else { photos[x.id] = { v: r.v, ai: false }; x.done = true; } } catch (err) { x.err = 'ছবি না'; bad++; }
    n++;
  }
  draw(); drawBulk();
  $('pkBulkMsg').textContent = `✅ ${n - bad}টা ছবি বসেছে` + (bad ? ` · ⚠️ ${bad}টা হয়নি (ছবি না বা অনেক বড়)` : '') + ' — সব ফোনে দেখাবে।';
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
    <textarea id="gDesc" rows="3">${esc(CN[p.c] || p.c)} national team shirt colours, number ${p.n} on the chest</textarea>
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
