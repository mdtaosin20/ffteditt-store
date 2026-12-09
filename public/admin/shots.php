<?php
// 🖼 Screenshots & background remover: pictures in folders; the background is removed in the browser (AI or one colour).
require __DIR__ . '/../_boot.php';
// 📸 the games ask for a token to save a picture here (only when the owner is logged in in this browser)
if (isset($_GET['token'])) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    if (!has_admin() || !current_admin()) { http_response_code(401); echo '{}'; exit; }
    echo json_encode(['csrf' => csrf_token()]); exit;
}
$admin = require_login();

// a picture (or a whole folder as .zip) — only for the logged-in owner
if (isset($_GET['view'])) {
    $p = shots_file_path((string) $_GET['view'], (string) ($_GET['f'] ?? ''));
    if ($p === null) { http_response_code(404); exit; }
    $mime = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp'][strtolower(pathinfo($p, PATHINFO_EXTENSION))];
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . filesize($p));
    header('Cache-Control: private, max-age=86400');
    if (!empty($_GET['dl'])) header('Content-Disposition: attachment; filename="' . basename($p) . '"');
    readfile($p);
    exit;
}
if (isset($_GET['zip'])) {
    $slug = (string) $_GET['zip'];
    $files = shots_files($slug);
    if (!$files || !class_exists('ZipArchive')) { http_response_code(404); exit; }
    $tmp = tempnam(sys_get_temp_dir(), 'shz');
    $z = new ZipArchive();
    $z->open($tmp, ZipArchive::OVERWRITE);
    foreach ($files as $f) $z->addFile(shots_file_path($slug, $f['name']), $f['name']);
    $z->close();
    header('Content-Type: application/zip');
    header('Content-Length: ' . filesize($tmp));
    header('Content-Disposition: attachment; filename="' . $slug . '.zip"');
    readfile($tmp);
    @unlink($tmp);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    header('Content-Type: application/json; charset=utf-8');
    $do = (string) ($_POST['do'] ?? '');
    $slug = (string) ($_POST['folder'] ?? '');
    if ($do === 'list') {
        echo json_encode(['folders' => shots_folders(), 'files' => $slug !== '' ? shots_files($slug) : []]); exit;
    }
    if ($do === 'upload') {
        if ($slug !== '' && shots_folder_path($slug) === null && trim((string) ($_POST['fname'] ?? '')) !== '') $slug = (string) shots_folder_make((string) $_POST['fname']);   // (a game's folder that was deleted comes back)
        $f = $_FILES['pic'] ?? null;
        if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK) { echo json_encode(['error' => 'The upload did not arrive (too big?).']); exit; }
        if ($f['size'] > 25 * 1024 * 1024) { echo json_encode(['error' => 'Pictures up to 25 MB.']); exit; }
        echo json_encode(shots_save($slug, $f['tmp_name'], (string) ($_POST['name'] ?? $f['name']))); exit;
    }
    if ($do === 'del') {
        $p = shots_file_path($slug, (string) ($_POST['file'] ?? ''));
        echo json_encode($p !== null && @unlink($p) ? ['ok' => true] : ['error' => 'Could not delete.']); exit;
    }
    if ($do === 'mkfolder') {
        $s = shots_folder_make((string) ($_POST['name'] ?? ''));
        echo json_encode($s !== null ? ['ok' => true, 'slug' => $s] : ['error' => 'Give the folder a name (letters or numbers).']); exit;
    }
    if ($do === 'rmfolder') {
        echo json_encode(shots_folder_delete($slug) ? ['ok' => true] : ['error' => 'Could not delete the folder.']); exit;
    }
    echo json_encode(['error' => 'unknown']); exit;
}

page_start('Screenshots', 'shots', $admin);
?>
<div class="page-head">
  <div>
    <h1>🖼 Screenshots &amp; Background remover</h1>
    <p class="muted">Keep your game pictures in folders. ✂️ removes the background with AI, 🎨 removes one colour (fast, best for plain backgrounds). Everything runs in your browser — free, no key needed.</p>
  </div>
</div>

<div class="sh-wrap">
  <aside class="card sh-side">
    <h3>📁 Folders</h3>
    <div id="shFolders"></div>
    <button class="btn btn-ghost" id="shNew" type="button">＋ New folder</button>
  </aside>
  <section class="sh-main">
    <div class="card sh-drop" id="shDrop">
      <div>⬆ Drop pictures here or <label class="sh-pick">choose files<input type="file" id="shFile" accept="image/png,image/jpeg,image/webp" multiple hidden></label> → saved into <b id="shCur">…</b></div>
      <div class="sh-acts">
        <a class="btn btn-green" id="shZip" href="#">⬇ Download all (.zip)</a>
        <button class="btn btn-danger" id="shRmF" type="button">🗑 Delete this folder</button>
      </div>
      <div class="sh-msg" id="shMsg"></div>
    </div>
    <div class="sh-grid" id="shGrid"></div>
  </section>
</div>

<div class="sh-modal" id="shCol" hidden>
  <div class="card sh-mbox">
    <h3>🎨 Remove one colour</h3>
    <p class="muted small">Tap the background on the picture to choose the colour. “Only the outside” keeps the same colour inside the characters (white eyes, white shorts…).</p>
    <div class="sh-cv"><canvas id="shCv"></canvas></div>
    <div class="sh-row">
      <label>Colour <span id="shSw" class="sh-sw"></span></label>
      <label>How close: <b id="shTolV">40</b><input type="range" id="shTol" min="0" max="160" value="40"></label>
      <label>Where <select id="shWhere"><option value="edge">Only the outside (touching the edges)</option><option value="all">This colour everywhere</option></select></label>
    </div>
    <div class="sh-acts"><button class="btn btn-blue" id="shColSave" type="button">💾 Save as a new picture</button><button class="btn btn-ghost" id="shColX" type="button">Cancel</button></div>
  </div>
</div>

<style>
.sh-wrap{display:flex;gap:16px;align-items:flex-start}
.sh-side{width:240px;flex:none;position:sticky;top:12px}
.sh-side h3{margin:0 0 10px}
.sh-f{display:flex;justify-content:space-between;padding:9px 10px;border-radius:10px;cursor:pointer;margin-bottom:4px}
.sh-f:hover{background:rgba(255,255,255,.06)}.sh-f.on{background:#2a4a9a;color:#fff}
.sh-f span{opacity:.7}
.sh-main{flex:1;min-width:0}
.sh-drop{border:2px dashed #3b4a85;text-align:center}
.sh-drop.over{border-color:#ffd43b;background:rgba(255,212,59,.06)}
.sh-pick{color:#ffd43b;font-weight:800;cursor:pointer;text-decoration:underline}
.sh-acts{display:flex;gap:8px;justify-content:center;flex-wrap:wrap;margin-top:12px}
.sh-msg{margin-top:8px;min-height:1.2em;font-weight:700}
.sh-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(190px,1fr));gap:12px;margin-top:14px}
.sh-card{background:rgba(255,255,255,.04);border:1px solid rgba(255,255,255,.1);border-radius:12px;padding:8px}
.sh-ck,.sh-cv{background-color:#fff;background-image:linear-gradient(45deg,#ccc 25%,transparent 25%),linear-gradient(-45deg,#ccc 25%,transparent 25%),linear-gradient(45deg,transparent 75%,#ccc 75%),linear-gradient(-45deg,transparent 75%,#ccc 75%);background-size:16px 16px;background-position:0 0,0 8px,8px -8px,-8px 0;border-radius:8px}
.sh-ck{height:190px;display:flex;align-items:center;justify-content:center;overflow:hidden}
.sh-ck img{max-width:100%;max-height:100%}
.sh-nm{font-size:12px;opacity:.8;margin:6px 0;word-break:break-all}
.sh-b{display:flex;gap:6px;flex-wrap:wrap}
.sh-b button,.sh-b a{padding:6px 9px;border-radius:8px;border:1px solid rgba(255,255,255,.15);background:rgba(255,255,255,.06);color:inherit;font-weight:700;cursor:pointer;text-decoration:none;font-size:13px}
.sh-b .ai{background:#ffd43b;color:#111;border:0}
.sh-modal{position:fixed;inset:0;background:rgba(0,0,0,.7);z-index:50;display:flex;align-items:center;justify-content:center;padding:12px}
.sh-modal[hidden]{display:none}
.sh-mbox{max-width:760px;width:100%;max-height:96vh;overflow:auto}
.sh-cv{display:flex;justify-content:center;padding:6px}
.sh-cv canvas{max-width:100%;max-height:55vh;cursor:crosshair}
.sh-row{display:flex;gap:12px;flex-wrap:wrap;align-items:center;margin-top:10px}
.sh-row label{display:flex;gap:6px;align-items:center}
.sh-sw{display:inline-block;width:26px;height:26px;border-radius:6px;border:2px solid #fff}
@media (max-width:760px){.sh-wrap{flex-direction:column;align-items:stretch}.sh-side{width:auto;position:static}}
</style>
<script type="module">
const csrf = <?= json_encode(csrf_token()) ?>, $ = (id) => document.getElementById(id);
const esc = (s) => String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
let folders = [], files = [], cur = (() => { try { return localStorage.getItem('fft_shots_folder') || ''; } catch (e) { return ''; } })();
let busyBtn = null;   // the ✂️ button that is working shows the progress too (on a phone the message at the top is out of sight)
const msg = (t, bad) => { $('shMsg').textContent = t; $('shMsg').style.color = bad ? '#f87171' : '#ffd43b'; if (busyBtn && t) { busyBtn.textContent = bad ? '❌ failed' : '⏳ ' + (t.match(/\d+%/) || ['working…'])[0]; } };
const post = async (data, file) => {
  const fd = new FormData(); fd.append('csrf', csrf); for (const [k, v] of Object.entries(data)) fd.append(k, v);
  if (file) fd.append('pic', file, data.name || file.name || 'picture.png');
  const r = await fetch('shots.php', { method: 'POST', body: fd, credentials: 'same-origin' });
  return r.json();
};
const url = (f, dl) => `shots.php?view=${encodeURIComponent(cur)}&f=${encodeURIComponent(f.name)}&t=${f.t}${dl ? '&dl=1' : ''}`;

const load = async () => {
  const j = await post({ do: 'list', folder: cur });
  folders = j.folders || [];
  if (!folders.find((f) => f.slug === cur)) { cur = folders[0] ? folders[0].slug : ''; if (cur) return load(); }
  files = j.files || [];
  try { localStorage.setItem('fft_shots_folder', cur); } catch (e) { /* ignore */ }
  $('shFolders').innerHTML = folders.map((f) => `<div class="sh-f ${f.slug === cur ? 'on' : ''}" data-s="${esc(f.slug)}">${esc(f.name)} <span>${f.count}</span></div>`).join('');
  const cf = folders.find((f) => f.slug === cur);
  $('shCur').textContent = cf ? cf.name : '—';
  $('shZip').href = `shots.php?zip=${encodeURIComponent(cur)}`; $('shZip').style.display = files.length ? '' : 'none';
  $('shGrid').innerHTML = files.length ? files.map((f, i) => `<div class="sh-card"><div class="sh-ck"><img loading="lazy" src="${url(f)}" alt=""></div>
    <div class="sh-nm">${esc(f.name)} · ${(f.size / 1024 / 1024).toFixed(1)} MB</div>
    <div class="sh-b"><button class="ai" data-ai="${i}" type="button">✂️ AI</button><button data-col="${i}" type="button">🎨</button><a href="${url(f, 1)}">⬇</a><button data-del="${i}" type="button">🗑</button></div></div>`).join('')
    : '<p class="muted">No pictures in this folder yet — add some above.</p>';
};

$('shFolders').addEventListener('click', (e) => { const d = e.target.closest('[data-s]'); if (d) { cur = d.dataset.s; msg(''); load(); } });
$('shNew').addEventListener('click', async () => { const n = prompt('Name of the new folder:'); if (!n) return; const j = await post({ do: 'mkfolder', name: n }); if (j.error) return msg(j.error, 1); cur = j.slug; load(); });
$('shRmF').addEventListener('click', async () => { const cf = folders.find((f) => f.slug === cur); if (!cf) return;
  if (!confirm(`Delete the folder “${cf.name}”${cf.count ? ` and its ${cf.count} picture(s)` : ''}?`)) return; const j = await post({ do: 'rmfolder', folder: cur }); if (j.error) return msg(j.error, 1); cur = ''; load(); });

// ⬆ upload
const upload = async (list) => {
  let n = 0;
  for (const f of list) { msg(`Uploading ${++n} of ${list.length}…`); const j = await post({ do: 'upload', folder: cur, name: f.name }, f); if (j.error) { msg(`${f.name}: ${j.error}`, 1); return load(); } }
  msg(`✓ ${list.length} picture(s) saved.`); load();
};
$('shFile').addEventListener('change', () => { const l = [...$('shFile').files]; $('shFile').value = ''; if (l.length) upload(l); });
const drop = $('shDrop');
['dragenter', 'dragover'].forEach((t) => drop.addEventListener(t, (e) => { e.preventDefault(); drop.classList.add('over'); }));
['dragleave', 'drop'].forEach((t) => drop.addEventListener(t, (e) => { e.preventDefault(); drop.classList.remove('over'); }));
drop.addEventListener('drop', (e) => { const l = [...e.dataTransfer.files].filter((f) => /^image\//.test(f.type)); if (l.length) upload(l); });

const saveCanvas = (cv, name) => new Promise((res) => cv.toBlob(async (b) => { const j = await post({ do: 'upload', folder: cur, name }, b); res(j); }, 'image/png'));
const baseName = (n) => n.replace(/\.[a-z0-9]+$/i, '');

// ✂️ AI background removal (BiRefNet lite, MIT licence) — runs in this browser; the model is downloaded once and kept by the browser
let seg = null, stage = '';
const loadAI = async () => {
  if (seg) return seg;
  stage = 'loading the AI library'; msg('Loading the AI (only the first time takes a while)…');
  let T;
  try { T = await import('https://cdn.jsdelivr.net/npm/@huggingface/transformers@3/dist/transformers.min.js'); }
  catch (e) { T = await import('https://cdn.jsdelivr.net/npm/@huggingface/transformers@3/+esm'); }
  const prog = (p) => { if (p.status === 'progress' && p.total) msg(`Downloading the AI model… ${Math.round((p.loaded / p.total) * 100)}%`); };
  stage = 'loading the AI model'; const tries = [];
  if (navigator.gpu) tries.push({ device: 'webgpu', dtype: 'fp16' }, { device: 'webgpu', dtype: 'fp32' });
  tries.push({ device: 'wasm', dtype: 'fp16' }, { device: 'wasm', dtype: 'fp32' });
  let last;
  for (const t of tries) {
    try { seg = await T.pipeline('background-removal', 'onnx-community/BiRefNet_lite-ONNX', { ...t, progress_callback: prog }); return seg; }
    catch (e) { last = e; }
  }
  throw last;
};
const aiCut = async (f, btn) => {
  busyBtn = btn; btn.disabled = true; btn.textContent = '⏳ starting…'; $('shMsg').scrollIntoView({ behavior: 'smooth', block: 'center' });
  try {
    const s = await loadAI();
    stage = 'cutting the picture'; msg('✂️ Removing the background… (on a phone this can take 10–40 seconds)');
    const out = await s(new URL(url(f), location.href).href);
    const img = Array.isArray(out) ? out[0] : out;
    const cv = img.toCanvas ? img.toCanvas() : (() => { const c = document.createElement('canvas'); c.width = img.width; c.height = img.height; c.getContext('2d').putImageData(new ImageData(new Uint8ClampedArray(img.data), img.width, img.height), 0, 0); return c; })();
    const j = await saveCanvas(cv, baseName(f.name) + '_cut.png');
    if (j.error) return msg(j.error, 1);
    busyBtn = null; msg(`✓ Saved as ${j.name} (next to the original)`); load();
  } catch (e) { console.error(e); const why = e && e.message ? e.message : String(e); msg(`The AI stopped while ${stage}: ${why.slice(0, 140)}${/memory|alloc|abort|^\d+$/i.test(why) ? ' — the phone ran out of memory; try on a computer' : ''}`, 1); busyBtn = null; }
};

// 🎨 remove one colour (flood from the edges, or everywhere)
let colImg = null, colFile = null, pick = [255, 255, 255];
const cv = $('shCv'), g = cv.getContext('2d', { willReadFrequently: true });
const drawCol = () => {
  if (!colImg) return;
  g.clearRect(0, 0, cv.width, cv.height); g.drawImage(colImg, 0, 0);
  const id = g.getImageData(0, 0, cv.width, cv.height), d = id.data, W = cv.width, H = cv.height, tol = Number($('shTol').value), t2 = tol * tol;
  const near = (i) => { const r = d[i] - pick[0], gg = d[i + 1] - pick[1], b = d[i + 2] - pick[2]; return r * r + gg * gg + b * b <= t2; };
  const kill = new Uint8Array(W * H);
  if ($('shWhere').value === 'all') { for (let p = 0; p < W * H; p++) if (near(p * 4)) kill[p] = 1; }
  else {
    const st = []; const push = (p) => { if (!kill[p] && near(p * 4)) { kill[p] = 1; st.push(p); } };
    for (let x = 0; x < W; x++) { push(x); push((H - 1) * W + x); } for (let y = 0; y < H; y++) { push(y * W); push(y * W + W - 1); }
    while (st.length) { const p = st.pop(), x = p % W; if (x > 0) push(p - 1); if (x < W - 1) push(p + 1); if (p >= W) push(p - W); if (p < W * (H - 1)) push(p + W); }
  }
  for (let p = 0; p < W * H; p++) {
    if (kill[p]) { d[p * 4 + 3] = 0; continue; }
    const x = p % W;   // a soft edge: half see-through next to the removed part
    if ((x > 0 && kill[p - 1]) || (x < W - 1 && kill[p + 1]) || (p >= W && kill[p - W]) || (p < W * (H - 1) && kill[p + W])) d[p * 4 + 3] = Math.min(d[p * 4 + 3], 150);
  }
  g.putImageData(id, 0, 0);
  $('shSw').style.background = `rgb(${pick.join(',')})`; $('shTolV').textContent = tol;
};
const openCol = (f) => {
  colFile = f; colImg = new Image();
  colImg.onload = () => { const s = Math.min(1, 2400 / Math.max(colImg.width, colImg.height)); cv.width = Math.round(colImg.width * s); cv.height = Math.round(colImg.height * s);
    g.drawImage(colImg, 0, 0, cv.width, cv.height); const c = g.getImageData(1, 1, 1, 1).data; pick = [c[0], c[1], c[2]];
    const im2 = document.createElement('canvas'); im2.width = cv.width; im2.height = cv.height; im2.getContext('2d').drawImage(colImg, 0, 0, cv.width, cv.height); colImg = im2; drawCol(); };
  colImg.src = url(f); $('shCol').hidden = false;
};
cv.addEventListener('click', (e) => { const r = cv.getBoundingClientRect(), x = Math.floor((e.clientX - r.left) * cv.width / r.width), y = Math.floor((e.clientY - r.top) * cv.height / r.height);
  const c = colImg.getContext('2d').getImageData(x, y, 1, 1).data; pick = [c[0], c[1], c[2]]; drawCol(); });
$('shTol').addEventListener('input', drawCol); $('shWhere').addEventListener('change', drawCol);
$('shColX').addEventListener('click', () => { $('shCol').hidden = true; });
$('shColSave').addEventListener('click', async () => { const j = await saveCanvas(cv, baseName(colFile.name) + '_nobg.png'); $('shCol').hidden = true; if (j.error) return msg(j.error, 1); msg(`✓ Saved as ${j.name}`); load(); });

$('shGrid').addEventListener('click', async (e) => {
  const b = e.target.closest('button'); if (!b) return;
  if (b.dataset.ai) { if (busyBtn) return msg('Wait — one picture is still being cut.'); aiCut(files[+b.dataset.ai], b); }
  if (b.dataset.col) openCol(files[+b.dataset.col]);
  if (b.dataset.del) { const f = files[+b.dataset.del]; if (!confirm(`Delete ${f.name}?`)) return; const j = await post({ do: 'del', folder: cur, file: f.name }); if (j.error) msg(j.error, 1); load(); }
});
load();
</script>
<?php page_end();
