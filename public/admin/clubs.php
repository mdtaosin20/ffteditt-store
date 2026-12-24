<?php
// 🛡️ Club Kick: every club, its kit colours and (if you want) its logo — saved on the website, so every phone and computer shows the same.
require __DIR__ . '/../_boot.php';
$admin = require_login();
$d = ck_load();
page_start('Clubs (Club Kick)', 'clubs', $admin);
?>
<style>
.ck-top{display:flex;gap:8px;flex-wrap:wrap;margin:8px 0 14px}.ck-top a,.ck-top button{background:#16203f;color:#fff;border:1px solid #2a3a6a;border-radius:10px;padding:9px 14px;font-weight:700;font-size:14px;cursor:pointer;text-decoration:none}
.ck-top .p{background:#2563eb;border-color:#2563eb}.ck-n{font-size:13px;opacity:.8;margin:4px 0 10px;line-height:1.6}
.ck-g{display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:12px}
.ck-c{background:#111a3a;border:1px solid #24305e;border-radius:14px;padding:10px;display:flex;flex-direction:column;gap:7px}.ck-c.off{opacity:.5}
.ck-b{height:110px;border-radius:10px;background:#fff;display:flex;align-items:center;justify-content:center;overflow:hidden;position:relative;border:3px solid #fff}
.ck-b img{max-width:100%;max-height:100%;object-fit:contain}.ck-b .lg{position:absolute;top:4px;left:4px;background:#16a34a;color:#fff;font-size:11px;border-radius:6px;padding:1px 6px}
.ck-tag{background:#0a0e1e;color:#fff;text-align:center;font-weight:900;font-size:13px;border-radius:6px;padding:3px}
.ck-c input[type=text]{width:100%;box-sizing:border-box;background:#0b1024;color:#e5e7eb;border:1px solid #2a3a6a;border-radius:8px;padding:7px;font-size:14px;min-width:0}
.ck-r{display:flex;gap:6px;align-items:center;font-size:12px;flex-wrap:wrap}.ck-r input[type=color]{width:34px;height:28px;border:1px solid #2a3a6a;border-radius:6px;background:none;padding:1px;flex:none}
.ck-bs{display:flex;gap:6px}.ck-bs button,.ck-bs label{flex:1;text-align:center;border:1px solid #2a3a6a;background:#16203f;color:#fff;border-radius:8px;padding:7px 0;font-size:13px;cursor:pointer}
.ck-bs .x{flex:.5;color:#f87171}.ck-save{position:sticky;bottom:10px;margin-top:14px;display:flex;gap:10px;align-items:center;background:#0b1024ee;border:1px solid #2a3a6a;border-radius:12px;padding:10px}
.ck-zip{background:#111a3a;border:1px solid #2563eb;border-radius:14px;padding:12px;margin:0 0 14px}.ck-zip code{background:#0b1024;padding:1px 5px;border-radius:5px}
.ck-zb{background:#2563eb;color:#fff;border:0;border-radius:10px;padding:9px 14px;font-weight:700;font-size:14px;cursor:pointer}.ck-zb.g{background:#16203f;border:1px solid #2a3a6a}
#ckList{background:#0b1024;border-radius:10px;padding:10px;font-size:13px;max-height:320px;overflow:auto;margin:10px 0 0;white-space:pre-wrap}
.ck-save button{background:#16a34a;color:#fff;border:0;border-radius:10px;padding:11px 18px;font-weight:800;font-size:15px;cursor:pointer}#ckMsg{font-size:13px;font-weight:700;color:#fbbf24}
</style>
<h1 style="margin:4px 0 2px">🛡️ ক্লাব — Club Kick</h1>
<p class="ck-n">এখানের ক্লাবগুলোই Club Kick গেমে আসে। প্রতিটা ক্লাবের নাম, ছোট নাম (বোর্ডের নিচে লেখা), জার্সির রঙ বদলাতে পারো। <b>লোগো</b> দিলে খেলোয়াড়ের মাথার উপরের বোর্ডে লোগো বসবে, না দিলে ক্লাবের দুই রঙ দেখাবে। বদলের পর নিচের <b>💾 সেভ</b> চাপো।</p>
<div class="ck-top">
  <a class="p" href="/clubkick/" target="_blank" rel="noopener">⚽ গেম খোলো ↗</a>
  <button type="button" id="ckAdd">➕ নতুন ক্লাব</button>
  <button type="button" id="ckReset">↺ শুরুর ৫০টা ক্লাব</button>
</div>
<div class="ck-zip">
  <b>📦 সব লোগো একসাথে (ZIP)</b>
  <p class="ck-n" style="margin:4px 0 8px">লোগোগুলো একটা ZIP-এ ভরে এখানে দাও (বা অনেকগুলো ছবি একসাথে বেছে নাও)। <b>ফাইলের নাম = ক্লাবের ছোট নাম</b>, যেমন <code>RMA.png</code>, <code>BAR.png</code> (পুরো নামও চলবে: <code>Real Madrid.png</code>)। মাপ: চারকোনা, <b>512×512</b> (কমপক্ষে 256), স্বচ্ছ ব্যাকগ্রাউন্ডের <b>PNG</b> সবচেয়ে সুন্দর।</p>
  <div style="display:flex;gap:8px;flex-wrap:wrap"><label class="ck-zb">📦 ZIP / ছবি বেছে নাও<input type="file" id="ckZip" accept=".zip,application/zip,image/png,image/jpeg,image/webp" multiple hidden></label><button type="button" class="ck-zb g" id="ckNames">📄 ফাইলের নামের তালিকা</button></div>
  <p class="ck-n" style="margin:12px 0 6px">✨ লোগো নেই? প্রতিটা ক্লাবের রঙে <b>নিজস্ব নতুন প্রতীক</b> বানানোর AI প্রম্পট (কোনো ক্লাবের লোগোর নকল না — প্রতিটা লাইনের শুরুতে ফাইলের নাম):</p>
  <div style="display:flex;gap:8px;flex-wrap:wrap"><button type="button" class="ck-zb" id="ckPdl">⬇️ প্রম্পট ডাউনলোড (.txt)</button><button type="button" class="ck-zb g" id="ckPcp">📋 সব প্রম্পট কপি</button></div>
  <pre id="ckList" hidden></pre>
</div>
<div class="ck-g" id="ckG"></div>
<div class="ck-save"><button type="button" id="ckSave">💾 সেভ</button><span id="ckMsg"></span></div>
<script>
(() => {
  let C = <?= json_encode($d['roster'], JSON_UNESCAPED_UNICODE) ?>, L = <?= json_encode((object) $d['logos']) ?>;
  const $ = (s) => document.querySelector(s), esc = (s) => String(s).replace(/[&<>"']/g, (c) => '&#' + c.charCodeAt(0) + ';');
  const api = async (b) => { try { const r = await fetch('ck_api.php', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(b) }); return await r.json(); } catch (e) { return { error: 'ইন্টারনেট দেখো' }; } };
  const msg = (t) => { $('#ckMsg').textContent = t; };
  const board = (c) => L[c.id] ? `<img src="/api/cklogo.php?id=${encodeURIComponent(c.id)}&v=${L[c.id].v}" alt=""><span class="lg">লোগো</span>`
    : `<div style="width:100%;height:100%;background:linear-gradient(135deg,${c.c1} 50%,${c.c2} 50%)"></div>`;
  const draw = () => {
    $('#ckG').innerHTML = C.map((c, i) => `<div class="ck-c ${c.on ? '' : 'off'}" data-i="${i}">
      <div class="ck-b">${board(c)}</div><div class="ck-tag">${esc(c.s)}</div>
      <input type="text" data-k="name" value="${esc(c.name)}" maxlength="22" placeholder="ক্লাবের নাম">
      <div class="ck-r"><span>ছোট নাম</span><input type="text" data-k="s" value="${esc(c.s)}" maxlength="4" style="width:70px;flex:none;text-transform:uppercase"></div>
      <div class="ck-r"><span>জার্সি</span><input type="color" data-k="c1" value="${c.c1}"><span>২য় রঙ</span><input type="color" data-k="c2" value="${c.c2}"><span>প্যান্ট</span><input type="color" data-k="c3" value="${c.c3}"></div>
      <div class="ck-r"><label><input type="checkbox" data-k="st" ${c.st ? 'checked' : ''}> ডোরাকাটা জার্সি</label><label><input type="checkbox" data-k="on" ${c.on ? 'checked' : ''}> গেমে চালু</label></div>
      <div class="ck-bs"><label>🖼 লোগো<input type="file" accept="image/png,image/jpeg,image/webp" hidden data-up></label>${L[c.id] ? '<button type="button" data-dl>লোগো মুছো</button>' : ''}<button type="button" class="x" data-del title="ক্লাব মুছো">🗑</button></div>
    </div>`).join('');
  };
  draw();
  $('#ckG').addEventListener('input', (e) => {
    const card = e.target.closest('.ck-c'), k = e.target.dataset.k; if (!card || !k) return;
    const c = C[+card.dataset.i]; c[k] = e.target.type === 'checkbox' ? e.target.checked : k === 's' ? e.target.value.toUpperCase() : e.target.value;
    if (k === 'c1' || k === 'c2') card.querySelector('.ck-b').innerHTML = board(c);
    if (k === 's') card.querySelector('.ck-tag').textContent = c.s;
    if (k === 'on') card.classList.toggle('off', !c.on);
    msg('⚠️ সেভ করা হয়নি — 💾 সেভ চাপো');
  });
  $('#ckG').addEventListener('click', async (e) => {
    const card = e.target.closest('.ck-c'); if (!card) return; const c = C[+card.dataset.i];
    if (e.target.closest('[data-del]')) { if (!confirm(c.name + ' মুছে দেব?')) return; C.splice(+card.dataset.i, 1); draw(); msg('⚠️ সেভ করা হয়নি — 💾 সেভ চাপো'); }
    if (e.target.closest('[data-dl]')) { const r = await api({ do: 'dellogo', id: c.id }); if (r.ok) { delete L[c.id]; draw(); msg('✅ লোগো মুছে গেছে'); } else msg('⚠️ ' + r.error); }
  });
  // 🖼 a logo: made smaller here (max 512 px, the see-through parts stay), then sent
  const putLogo = async (c, blob) => {
    const im = new Image(); im.src = URL.createObjectURL(blob); await im.decode().catch(() => {});
    if (!im.naturalWidth) return 'এটা ছবি না';
    const k = Math.min(1, 512 / Math.max(im.naturalWidth, im.naturalHeight)), cv = document.createElement('canvas');
    cv.width = Math.round(im.naturalWidth * k); cv.height = Math.round(im.naturalHeight * k); cv.getContext('2d').drawImage(im, 0, 0, cv.width, cv.height);
    URL.revokeObjectURL(im.src);
    const r = await api({ do: 'logo', id: c.id, data: cv.toDataURL('image/png') });
    if (r.ok) { L[c.id] = { v: r.v }; return null; } return r.error || 'error';
  };
  $('#ckG').addEventListener('change', async (e) => {
    if (!e.target.matches('[data-up]') || !e.target.files[0]) return;
    const c = C[+e.target.closest('.ck-c').dataset.i]; msg('⏳ লোগো যাচ্ছে…');
    await api({ do: 'roster', clubs: C });   // a new club must exist before its logo
    const err = await putLogo(c, e.target.files[0]); draw();
    msg(err ? '⚠️ ' + err : '✅ ' + c.name + '-এর লোগো বসেছে');
  });
  // 📦 a ZIP (opened here in the browser) or many pictures at once: the file name says which club (short name, id or full name)
  const unzip = async (file) => {
    const buf = new Uint8Array(await file.arrayBuffer()), dv = new DataView(buf.buffer), out = [];
    let e = buf.length - 22; while (e >= 0 && dv.getUint32(e, true) !== 0x06054b50) e--;
    if (e < 0) throw new Error('ZIP খোলা গেল না');
    let p = dv.getUint32(e + 16, true); const n = dv.getUint16(e + 10, true);
    for (let k = 0; k < n && dv.getUint32(p, true) === 0x02014b50; k++) {
      const meth = dv.getUint16(p + 10, true), size = dv.getUint32(p + 20, true), nl = dv.getUint16(p + 28, true), lo = dv.getUint32(p + 42, true);
      const name = new TextDecoder().decode(buf.subarray(p + 46, p + 46 + nl)); p += 46 + nl + dv.getUint16(p + 30, true) + dv.getUint16(p + 32, true);
      if (name.endsWith('/') || name.includes('__MACOSX') || !/\.(png|jpe?g|webp)$/i.test(name)) continue;
      const st = lo + 30 + dv.getUint16(lo + 26, true) + dv.getUint16(lo + 28, true), raw = buf.slice(st, st + size);
      let data = null;
      if (meth === 0) data = raw;
      else if (meth === 8) data = new Uint8Array(await new Response(new Blob([raw]).stream().pipeThrough(new DecompressionStream('deflate-raw'))).arrayBuffer());
      if (data) out.push({ name: name.split('/').pop(), blob: new Blob([data]) });
    }
    return out;
  };
  const norm = (x) => String(x).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^a-z0-9]/g, '');
  const findClub = (fname) => { const k = norm(fname.replace(/\.[a-z]+$/i, '')); return C.find((c) => norm(c.s) === k || norm(c.id) === k || norm(c.name) === k); };
  $('#ckZip').addEventListener('change', async (e) => {
    const files = [...e.target.files]; e.target.value = ''; if (!files.length) return;
    let items = [];
    try { for (const f of files) items = items.concat(/\.zip$/i.test(f.name) || f.type.includes('zip') ? await unzip(f) : [{ name: f.name, blob: f }]); }
    catch (er) { return msg('⚠️ ' + er.message); }
    if (!items.length) return msg('⚠️ ZIP-এ কোনো ছবি পাওয়া গেল না');
    msg('⏳ সেভ হচ্ছে…'); const r0 = await api({ do: 'roster', clubs: C }); if (!r0.ok) return msg('⚠️ ' + r0.error);
    let ok = 0; const miss = [], bad = [];
    for (let i = 0; i < items.length; i++) {
      const it = items[i], c = findClub(it.name); msg(`⏳ ${i + 1}/${items.length} — ${it.name}`);
      if (!c) { miss.push(it.name); continue; }
      const err = await putLogo(c, it.blob); if (err) bad.push(it.name + ' (' + err + ')'); else ok++;
    }
    draw();
    msg(`✅ ${ok}টা লোগো বসেছে` + (miss.length ? ` · ⚠️ নাম মেলেনি: ${miss.join(', ')}` : '') + (bad.length ? ` · ⚠️ ${bad.join(', ')}` : ''));
  });
  // ✨ prompts for original emblems in each club's colours (no club logo, no text) — downloaded as a .txt or copied
  const CN = { '#ffffff': 'white', '#111111': 'black', '#febe10': 'gold', '#a50044': 'deep garnet', '#004d98': 'royal blue', '#da291c': 'red', '#c8102e': 'red', '#f6eb61': 'yellow', '#6cabdd': 'sky blue', '#1c2c5b': 'navy', '#dc052d': 'red', '#004170': 'navy', '#ffd700': 'yellow', '#1e3a8a': 'blue', '#f7b5cd': 'pink', '#231f20': 'black', '#034694': 'blue', '#ef0107': 'red', '#fb090b': 'red', '#0068a8': 'blue', '#cb3524': 'red', '#fde100': 'yellow', '#132257': 'navy', '#005bac': 'blue', '#c4122e': 'red', '#103f79': 'blue', '#f3b229': 'gold', '#e30613': 'red', '#a90432': 'dark red', '#fdb912': 'orange-yellow', '#ffed00': 'yellow', '#0a1f5c': 'navy', '#e83030': 'red', '#00428c': 'blue', '#008057': 'green', '#d2122e': 'red', '#12a0d7': 'light blue', '#8e1f2f': 'maroon', '#f0bc42': 'orange-gold', '#2faee0': 'light blue', '#e32221': 'red', '#fdd116': 'yellow', '#018749': 'green', '#1b458f': 'blue', '#87d8f7': 'light sky blue', '#d71920': 'red', '#670e36': 'claret', '#95bfe5': 'light blue', '#7a263a': 'claret', '#1bb1e7': 'sky blue', '#003399': 'blue', '#006437': 'green', '#00245d': 'navy', '#ed1c24': 'red', '#e21b22': 'red', '#dd0741': 'red', '#e51b22': 'red' };
  const SYM = ['a five-pointed star', 'a double chevron', 'a stylised football', 'a lightning bolt', 'three diagonal stripes', 'a bold ring', 'a pair of wings', 'a mountain peak', 'three waves', 'a diamond', 'sun rays', 'a flame', 'a shooting star', 'an arrow pointing up', 'a circle with a dot in the middle', 'two crossed lines', 'a hexagon', 'a tower silhouette (simple geometric)', 'a crescent shape', 'a bolt inside a circle'];
  const SHP = ['shield', 'round', 'shield with a pointed bottom', 'rounded square'];
  const prompts = () => C.map((c, i) => {
    let main = c.c1, sec = c.c2; if (main === '#ffffff') { main = c.c2; sec = '#ffffff'; }
    return `${c.s}.png — Original football team emblem, flat vector style, ${SHP[i % 4]} badge, main color ${CN[main] || main} (${main}), second color ${CN[sec] || sec}, one simple symbol: ${SYM[i % SYM.length]}, no text, no letters, no numbers, not a copy of any real club logo, centered, transparent background, 512x512, clean sharp edges`;
  }).join('\n\n') + '\n';
  $('#ckPdl').onclick = () => {
    const a = document.createElement('a'); a.href = URL.createObjectURL(new Blob([prompts()], { type: 'text/plain;charset=utf-8' })); a.download = 'club-emblem-prompts.txt';
    document.body.appendChild(a); a.click(); a.remove(); setTimeout(() => URL.revokeObjectURL(a.href), 5000); msg('⬇️ ডাউনলোড হয়েছে — ফোনের Downloads / Recent-এ দেখো');
  };
  $('#ckPcp').onclick = async () => {
    try { await navigator.clipboard.writeText(prompts()); msg('📋 ' + C.length + 'টা প্রম্পট কপি হয়েছে'); }
    catch (e) { const el = $('#ckList'); el.hidden = false; el.textContent = prompts(); msg('📋 কপি হলো না — নিচের লেখাটা চেপে ধরে কপি করো'); }
  };
  $('#ckNames').onclick = () => { const el = $('#ckList'); el.hidden = !el.hidden; el.textContent = C.map((c) => `${c.s}.png  →  ${c.name}`).join('\n'); };
  $('#ckAdd').onclick = () => { const n = prompt('নতুন ক্লাবের নাম?'); if (!n || !n.trim()) return;
    let id = n.toLowerCase().replace(/[^a-z0-9]/g, '').slice(0, 30) || 'club'; while (C.some((x) => x.id === id)) id += '1';
    C.push({ id, name: n.trim(), s: n.replace(/[^A-Za-z]/g, '').slice(0, 3).toUpperCase() || 'CLB', c1: '#ffffff', c2: '#111111', c3: '#111111', st: false, on: true }); draw(); msg('⚠️ রঙ ঠিক করে 💾 সেভ চাপো'); scrollTo(0, document.body.scrollHeight); };
  $('#ckReset').onclick = async () => { if (!confirm('শুরুর ৫০টা ক্লাবে ফিরে যাব? নিজের যোগ করা ক্লাব মুছে যাবে (শুরুর ক্লাবগুলোর লোগো থাকবে)।')) return; const r = await api({ do: 'reset' }); if (r.ok) location.reload(); else msg('⚠️ ' + r.error); };
  $('#ckSave').onclick = async () => { msg('⏳ সেভ হচ্ছে…'); const r = await api({ do: 'roster', clubs: C }); msg(r.ok ? '✅ সেভ হয়েছে — গেম খুললেই নতুনগুলো আসবে' : '⚠️ ' + r.error); };
})();
</script>
<?php page_end();
