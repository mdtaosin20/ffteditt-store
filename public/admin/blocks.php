<?php
// 🧱 Block Studio: make block characters (a colour for every part, a face, R15 or R6), upload ready characters, and watch them
// stand, walk, run, wave, jump, kick and dance. Ticked ones go to the games (menu → 🧍 PLAYERS).
require __DIR__ . '/../_boot.php';
$admin = require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    header('Content-Type: application/json; charset=utf-8');
    $json = function (array $a, int $code = 200) { http_response_code($code); echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; };
    $do = (string) ($_POST['do'] ?? ''); $id = (string) ($_POST['id'] ?? '');
    if ($do === 'save') {
        $in = (array) json_decode((string) ($_POST['data'] ?? '{}'), true);
        $l = bl_list(); $k = null; foreach ($l as $i => $b) if ($b['id'] === $id) $k = $i;
        $b = bl_clean($in, $k !== null ? $l[$k] : null);
        $png = (string) ($_POST['thumb'] ?? '');
        if (preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', $png, $m) && strlen($m[1]) < 3000000) { file_put_contents(bl_dir('thumbs') . "/{$b['id']}.png", base64_decode($m[1])); $b['thumb'] = true; }
        if ($k !== null) $l[$k] = $b; else $l[] = $b;
        bl_save($l); $json(['ok' => true, 'id' => $b['id']]);
    }
    if ($do === 'del') {
        $l = array_values(array_filter(bl_list(), fn ($b) => $b['id'] !== $id)); @unlink(bl_dir('thumbs') . "/{$id}.png"); bl_save($l); $json(['ok' => true]);
    }
    if ($do === 'mark_up') {   // an uploaded character shows in Block Studio too
        $l = ch_list(); foreach ($l as &$c) if ($c['id'] === $id) $c['bs'] = 1; unset($c); ch_save($l); $json(['ok' => true]);
    }
    $json(['error' => 'unknown'], 400);
}

$blocks = array_reverse(bl_list());
$ups = array_values(array_filter(array_reverse(ch_list()), fn ($c) => !empty($c['bs']) || !empty($c['studio'])));
$sel = (string) ($_GET['id'] ?? ''); $cid = (string) ($_GET['c'] ?? ''); $new = isset($_GET['new']);
$b = $sel !== '' ? bl_find($sel) : null; $up = $cid !== '' ? ch_find($cid) : null;
$editing = $new || $b || $up;
$facesNormal = array_slice(array_values(array_filter(fc_list(), fn ($f) => !empty($f['on']) && ($f['expr'] ?? '') === 'normal')), 0, 30);
page_start('Block Studio', 'blocks', $admin);
?>
<style>
.bs-top{display:flex;gap:10px;flex-wrap:wrap;margin-bottom:12px}.bs-top .btn{flex:1;min-width:200px;justify-content:center;font-size:16px;padding:14px}
.bs-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:10px}
.bs-card{display:block;background:#111a3a;border:1px solid #23306a;border-radius:16px;overflow:hidden;color:inherit;text-decoration:none}
.bs-card img,.bs-card .ph{width:100%;aspect-ratio:1/1.05;object-fit:cover;display:block;background:linear-gradient(#7fb7e6,#cfe6f7 60%,#6aa84f 60%)}
.bs-card .ph{display:flex;align-items:center;justify-content:center;font-size:42px}
.bs-card b{display:block;padding:8px 10px 0;font-size:15px}.bs-card small{display:block;padding:3px 10px 10px;color:#9fb0d6;font-size:12.5px}
.tg{display:inline-block;font-size:11px;padding:1px 7px;border-radius:8px;background:#1d4ed8;color:#fff;margin-right:4px}.tg.r6{background:#b91c1c}.tg.gm{background:#15803d}.tg.up{background:#6d28d9}
.bs-h{margin:16px 0 8px;font-size:16px}
.bs-ed{display:grid;grid-template-columns:minmax(0,1.2fr) minmax(0,1fr);gap:14px;align-items:start}@media(max-width:860px){.bs-ed{grid-template-columns:1fr}}
.bs-view{position:relative;border-radius:18px;overflow:hidden;height:min(62vh,560px);background:linear-gradient(#7fb7e6,#cfe6f7 55%,#d9ecf8);touch-action:none}
.bs-view canvas{display:block;width:100%;height:100%}
.bs-seg{position:absolute;top:10px;left:50%;transform:translateX(-50%);display:flex;gap:3px;background:rgba(20,33,61,.86);padding:4px;border-radius:12px}
.bs-seg button{border:0;border-radius:9px;padding:8px 12px;font:700 14px system-ui,sans-serif;background:transparent;color:#dbe4ff;cursor:pointer}.bs-seg button.on{background:#f5a524;color:#1b1300}
.bs-hint{position:absolute;top:58px;left:50%;transform:translateX(-50%);font-size:12px;background:rgba(20,33,61,.7);color:#fff;padding:3px 9px;border-radius:9px;white-space:nowrap}
.bs-moves{position:absolute;left:8px;right:8px;bottom:8px;display:flex;gap:5px;overflow-x:auto;background:rgba(20,33,61,.88);border:2px solid #e3b341;border-radius:14px;padding:5px}
.bs-moves button{flex:1 0 auto;border:0;border-radius:10px;min-height:40px;padding:0 12px;font:700 14px system-ui,sans-serif;background:#2a3a63;color:#eef2ff;cursor:pointer}.bs-moves button.on{background:#f5a524;color:#1b1300}
.bs-side h3{margin:4px 0 8px;font-size:15px}
.bs-parts{display:flex;flex-wrap:wrap;gap:6px}.bs-parts button{display:flex;align-items:center;gap:6px;padding:7px 11px;border-radius:20px;background:#16204a;border:1px solid #2f4290;color:#fff;font-size:14px;cursor:pointer}
.bs-parts button.on{border:2px solid #ffd43b;background:#23306a}.bs-parts i{width:16px;height:16px;border-radius:50%;display:inline-block;border:1px solid #0008}
.bs-pal{display:flex;flex-wrap:wrap;gap:8px;margin:10px 0 4px;align-items:center}.bs-pal button{width:32px;height:32px;border-radius:50%;border:2px solid #0b1126;cursor:pointer;padding:0}.bs-pal button.on{outline:3px solid #ffd43b}
.bs-pal input[type=color]{width:40px;height:34px;border:0;background:none;padding:0;cursor:pointer}
.bs-chk{display:flex;gap:14px;flex-wrap:wrap;font-size:14px;margin:6px 0}.bs-chk label{display:flex;gap:6px;align-items:center}
.bs-faces{display:flex;gap:6px;overflow-x:auto;padding-bottom:4px}.bs-faces button{flex:none;width:46px;height:46px;border-radius:10px;border:2px solid transparent;background:#e4e2dc;padding:2px;cursor:pointer}
.bs-faces button.on{border-color:#ffd43b}.bs-faces img{width:100%;height:100%;object-fit:contain}
.bs-row{display:flex;gap:8px;margin-top:12px}.bs-row .btn{flex:1;justify-content:center}
</style>

<?php if (!$editing): ?>
<div class="page-head"><div>
  <h1>🧱 Block Studio</h1>
  <p class="muted">Make block characters (a colour for every part, a face, 15 rig or 6 rig), or upload ready ones — and watch them walk, run, wave, jump, kick and dance. Ticked characters appear in the games' 🧍 PLAYERS menu.</p>
</div></div>
<div class="bs-top">
  <a class="btn btn-blue" href="?new=1">🎨 নতুন ক্যারেক্টার বানাও</a>
  <label class="btn btn-ghost" style="cursor:pointer"><input type="file" id="bsUp" accept=".glb,.gltf" hidden>⬆ ক্যারেক্টার আপলোড (.glb)</label>
</div>
<div class="vl-bar" id="bsBar" hidden><i></i><span></span></div>
<p class="muted small">.fbx / .obj, or a character without bones? Open it in <a href="/rigstudio/" target="_blank">🦴 Rig Studio</a> first (it adds the 15 or 6 rig) → ⬆ Send to panel — it shows up here.</p>

<h2 class="bs-h">🎨 বানানো ক্যারেক্টার (<?= count($blocks) ?>)</h2>
<div class="bs-grid">
  <?php foreach ($blocks as $x): ?>
    <a class="bs-card" href="?id=<?= e($x['id']) ?>"><?= !empty($x['thumb']) ? '<img loading="lazy" src="/api/blockthumb.php?id=' . e($x['id']) . '&v=' . (int) $x['ver'] . '" alt="">' : '<span class="ph">🧱</span>' ?>
      <b><?= e($x['name']) ?></b><small><span class="tg <?= $x['rig'] === 'r6' ? 'r6' : '' ?>"><?= strtoupper($x['rig']) ?></span><?= !empty($x['on']) ? '<span class="tg gm">🎮 গেমে</span>' : '' ?></small></a>
  <?php endforeach; if (!$blocks): ?><p class="muted">এখনো কিছু বানানো হয়নি — উপরে “🎨 নতুন ক্যারেক্টার বানাও” চাপুন।</p><?php endif; ?>
</div>
<?php if ($ups): ?>
<h2 class="bs-h">⬆ আপলোড করা (<?= count($ups) ?>)</h2>
<div class="bs-grid">
  <?php foreach ($ups as $c): ?>
    <a class="bs-card" href="?c=<?= e($c['id']) ?>"><?= !empty($c['thumb']) ? '<img loading="lazy" src="/api/charfile.php?id=' . e($c['id']) . '&thumb=1&v=' . (int) ($c['ver'] ?? 0) . '" alt="">' : '<span class="ph">🧍</span>' ?>
      <b><?= e($c['name']) ?></b><small><span class="tg up">আপলোড</span><?= $c['on'] ? '<span class="tg gm">🎮 গেমে</span>' : '' ?></small></a>
  <?php endforeach; ?>
</div>
<?php endif; ?>
<script>
(() => {
  const csrf = <?= json_encode(csrf_token()) ?>, PART = 1.5 * 1048576, bar = document.getElementById('bsBar');
  const post = async (url, d, file) => { const f = new FormData(); f.append('csrf', csrf); Object.entries(d).forEach(([k, v]) => f.append(k, v)); if (file) f.append('blob', file, 'part');
    const r = await fetch(url, { method: 'POST', body: f, credentials: 'same-origin' }); return r.json().catch(() => ({ error: 'The website did not answer (' + r.status + ')' })); };
  const show = (p, t) => { bar.hidden = false; bar.querySelector('i').style.width = p + '%'; bar.querySelector('span').textContent = t; };
  document.getElementById('bsUp').addEventListener('change', async (e) => {
    const file = e.target.files[0]; if (!file) return;
    try {
      const b = await post('characters.php', { do: 'up_begin', name: file.name, size: String(file.size) }); if (b.error) throw new Error(b.error);
      let off = 0, last = null;
      while (off < file.size) { const r = await post('characters.php', { do: 'up_part', id: b.id, off: String(off) }, file.slice(off, off + PART)); if (r.error) { if (r.have !== undefined) { off = r.have; continue; } throw new Error(r.error); } off = r.have; last = r; show(Math.round(off / file.size * 100), '⬆ ' + Math.round(off / file.size * 100) + '%'); }
      await post('blocks.php', { do: 'mark_up', id: last.char.id }); show(100, '✅'); location.href = 'blocks.php?c=' + last.char.id;
    } catch (err) { show(0, '⚠️ ' + err.message); }
  });
})();
</script>

<?php else:
  $data = $b ?: ['id' => '', 'name' => '', 'rig' => 'r15', 'colors' => null, 'face' => '', 'on' => true];
  $upData = $up ? ['id' => $up['id'], 'name' => $up['name'], 'url' => '/api/charfile.php?id=' . $up['id'] . '&v=' . (int) ($up['ver'] ?? $up['added']), 'scale' => (float) $up['scale'], 'rot' => (int) $up['rot'], 'lift' => (float) $up['lift'],
    'rig' => (object) ($up['rig'] ?? []), 'eyes' => $up['eyes'] ?? [], 'eye_size' => (float) ($up['eye_size'] ?? 0.03), 'lid' => (string) ($up['lid'] ?? ''), 'face' => ch_face($up), 'on' => !empty($up['on'])] : null;
?>
<div class="page-head"><div>
  <h1><a href="blocks.php" style="text-decoration:none">‹</a> <?= $up ? e($up['name']) : ($b ? e($b['name']) : '🎨 নতুন ক্যারেক্টার') ?></h1>
  <p class="muted"><?= $up ? 'An uploaded character — its moves here are the ones the games use. Size, turn and face spot: Admin → Characters.' : 'Tap a part (or the 3D body) and pick a colour. Watch the moves, then 💾 Save.' ?></p>
</div></div>
<div class="bs-ed">
  <div class="bs-view" id="bsView">
    <?php if (!$up): ?><div class="bs-seg" id="bsRig"><button data-r="r15">১৫ রিগ (R15)</button><button data-r="r6">৬ রিগ (R6)</button></div><?php endif; ?>
    <div class="bs-hint">টেনে ঘোরাও · দুই আঙুলে জুম</div>
    <div class="bs-moves" id="bsMoves"></div>
  </div>
  <div class="bs-side card">
    <?php if (!$up): ?>
    <h3>🎨 কোন অংশে কী রং</h3>
    <div class="bs-parts" id="bsParts"></div>
    <div class="bs-pal" id="bsPal"></div>
    <div class="bs-chk"><label><input type="checkbox" id="bsSameA" checked> দুই হাত একই রং</label><label><input type="checkbox" id="bsSameL" checked> দুই পা একই রং</label></div>
    <p class="muted small" style="margin:2px 0 0">↑ = উপরের অর্ধেক (হাতা / হাফপ্যান্ট) · ↓ = নিচের অর্ধেক (হাত / পা)</p>
    <h3 style="margin-top:14px">💇 চুল</h3>
    <div class="bs-parts" id="bsHair"></div>
    <div class="sl" style="margin-top:12px"><label class="field"><span>গেমে সাইজ <b id="bsScV"></b></span><input type="range" id="bsSc" min="0.6" max="1.4" step="0.05"></label></div>
    <h3 style="margin-top:14px">😀 মুখ <small class="muted">(গেমে মুহূর্ত অনুযায়ী মুখ বদলায়; এটা শান্ত অবস্থার মুখ)</small></h3>
    <div class="bs-faces" id="bsFaces"></div>
    <label class="field" style="margin-top:12px"><span>নাম</span><input class="input" id="bsName" maxlength="40" placeholder="Red Runner"></label>
    <label class="bs-chk"><input type="checkbox" id="bsOn"> 🎮 গেমগুলোতে এই ক্যারেক্টার ব্যবহার করো</label>
    <div class="bs-row"><button class="btn btn-green" id="bsSave" type="button">💾 সেভ</button><?php if ($b): ?><button class="btn btn-ghost" id="bsDel" type="button">🗑</button><?php endif; ?></div>
    <p class="muted small" id="bsMsg"></p>
    <?php else: ?>
    <p class="muted small" id="bsInfo">⏳</p>
    <div class="bs-row"><a class="btn btn-ghost" href="characters.php?id=<?= e($up['id']) ?>">⚙️ Characters-এ খোলো</a></div>
    <?php endif; ?>
  </div>
</div>
<script type="importmap">{ "imports": { "three": "/game/vendor/three.module.js" } }</script>
<script type="module">
import * as THREE from 'three';
import { buildBlock, playMove, MOVES, PARTS, PART_NAMES, HAIR, fixColors, drawnFace } from '/game/blockchar.js?v=2';
import { loadModel, makeCharacter } from '/game/chars3d.js?v=11';
{
  const csrf = <?= json_encode(csrf_token()) ?>, $ = (id) => document.getElementById(id);
  const DATA = <?= json_encode($data, JSON_UNESCAPED_UNICODE) ?>, UP = <?= json_encode($upData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
  const FACES = <?= json_encode(array_map(fn ($f) => $f['id'], $facesNormal)) ?>;
  const st = { rig: DATA.rig || 'r15', colors: fixColors(DATA.colors || {}), hair: DATA.hair || 'short', scale: DATA.scale || 1, face: DATA.face || '', name: DATA.name || '', on: DATA.on !== false, part: 'body', move: 'idle' };

  // ---------- the stage: sky, grass, a round stage with a gold edge, soft shadows ----------
  const view = $('bsView'), R = new THREE.WebGLRenderer({ antialias: true, alpha: true, preserveDrawingBuffer: true });
  R.setPixelRatio(Math.min(2, devicePixelRatio || 1)); R.shadowMap.enabled = true; R.shadowMap.type = THREE.PCFSoftShadowMap; R.outputColorSpace = THREE.SRGBColorSpace; view.prepend(R.domElement);
  const scene = new THREE.Scene(); scene.fog = new THREE.Fog('#cfe6f7', 40, 90);
  scene.add(new THREE.HemisphereLight('#ffffff', '#5a7a4a', 1.6));
  const sun = new THREE.DirectionalLight('#fff6e6', 2.2); sun.position.set(6, 12, 8); sun.castShadow = true; sun.shadow.mapSize.set(2048, 2048);
  Object.assign(sun.shadow.camera, { left: -8, right: 8, top: 8, bottom: -8, near: 1, far: 40 }); sun.shadow.bias = -0.0005; scene.add(sun);
  const grass = new THREE.Mesh(new THREE.PlaneGeometry(200, 200), new THREE.MeshStandardMaterial({ color: '#6aa84f', roughness: 1 })); grass.rotation.x = -Math.PI / 2; grass.receiveShadow = true; scene.add(grass);
  const stage = new THREE.Mesh(new THREE.CylinderGeometry(7, 7, 0.2, 64), new THREE.MeshStandardMaterial({ color: '#a3abb7', roughness: 0.9 })); stage.position.y = 0.1; stage.receiveShadow = true; scene.add(stage);
  const rim = new THREE.Mesh(new THREE.TorusGeometry(7, 0.12, 12, 96), new THREE.MeshStandardMaterial({ color: '#e3b341', metalness: 0.3, roughness: 0.4 })); rim.rotation.x = Math.PI / 2; rim.position.y = 0.2; scene.add(rim);
  const cam = new THREE.PerspectiveCamera(32, 1, 0.1, 200), V = { yaw: 0.45, pitch: 0.16, dist: 19, ty: 2.6 };
  const place = () => { cam.position.set(Math.sin(V.yaw) * Math.cos(V.pitch) * V.dist, V.ty + Math.sin(V.pitch) * V.dist, Math.cos(V.yaw) * Math.cos(V.pitch) * V.dist); cam.lookAt(0, V.ty, 0); };
  const fit = () => { const w = view.clientWidth, h = view.clientHeight; R.setSize(w, h, false); cam.aspect = w / h; cam.fov = w < h ? 40 : 30; cam.updateProjectionMatrix(); };
  new ResizeObserver(fit).observe(view); fit();

  // ---------- the character ----------
  let ch = null, upRig = null, upClips = null, clipOn = false, T = 0;
  const holder = new THREE.Group(); holder.position.y = 0.2; scene.add(holder);
  let ownFace = null;   // the face chosen from the Faces library (shown when calm)
  const rebuild = () => {
    holder.clear(); ownFace = st.face ? new THREE.TextureLoader().load('/api/facefile.php?id=' + st.face) : null; if (ownFace) ownFace.colorSpace = THREE.SRGBColorSpace;
    ch = buildBlock({ rig: st.rig, colors: st.colors, hair: st.hair, face: ownFace || drawnFace('normal') }); holder.add(ch.root);
  };
  // moves on an uploaded character: the same moves, on the 4 parts the games turn (its elbows / knees follow if it has them)
  const upMove = (p, dt) => { const k = 1 - Math.exp(-dt * 14), map = { legR: upRig.legL, legL: upRig.legR, armR: upRig.armL, armL: upRig.armR };
    for (const n in map) { const o = map[n] && map[n].rotation; if (!o) continue; const g = p[n] || [0, 0, 0]; o.x += (g[0] - o.x) * k; o.y += (g[1] - o.y) * k; o.z += (g[2] - o.z) * k; }
    if (upRig.head) { const g = p.neck || [0, 0, 0]; upRig.head.rotation.y += (g[1] - upRig.head.rotation.y) * k; } };
  if (UP) {
    const faces = await fetch('/api/faces.php').then((r) => r.json()).then((j) => j.faces).catch(() => null);
    const g = await loadModel(UP.url); const made = makeCharacter(g, UP, faces);
    upRig = made.rig; const s = 5.4 / (made.top || 5.4); made.holder.scale.setScalar(s); holder.add(made.holder); ch = { up: true, face: made.face };
    const T = { full: 'Full 21', r15: '15 রিগ (R15)', r6: '6 রিগ (R6)' }[made.rig.type || 'full'];
    $('bsInfo').textContent = !made.rig.studio ? '🤖 This file has no usable bones: they were found by themselves (arms and legs swing straight, like 6 rig). For 15 rig bends, rig it in Rig Studio.'
      : (g.userData.studio === 'studio' ? '🦴 Bones from Rig Studio — ' : '🦴 Its own bones were found and used — ') + T + '. Elbows and knees bend.';
    // its own moves (inside the file) can be played too
    if (g.animations && g.animations.length) {
      const rest = []; made.rig.group.traverse((o) => { if (o.isBone) rest.push([o, o.quaternion.clone(), o.position.clone()]); });
      upClips = { mixer: new THREE.AnimationMixer(made.rig.group), rest, list: g.animations };
      upClips.html = g.animations.map((c, i) => `<button data-clip="${i}">🎬 ${c.name.replace(/</g, '')}</button>`).join('');
    }
  } else rebuild();

  // ---------- controls ----------
  $('bsMoves').innerHTML = Object.entries(MOVES).map(([k, m]) => `<button data-m="${k}" class="${k === st.move ? 'on' : ''}">${m.name}</button>`).join('') + (upClips ? upClips.html : '');   // (+ the file's own moves)
  $('bsMoves').addEventListener('click', (e) => {
    const b = e.target.closest('button'); if (!b) return; for (const x of $('bsMoves').children) x.classList.toggle('on', x === b); T = 0;
    if (upClips) { upClips.mixer.stopAllAction(); for (const [o, q, p] of upClips.rest) { o.quaternion.copy(q); o.position.copy(p); } }
    if (b.dataset.clip !== undefined) { clipOn = true; upRig.follow = false; upClips.mixer.clipAction(upClips.list[+b.dataset.clip]).reset().play(); st.move = 'idle'; return; }
    clipOn = false; if (upRig) upRig.follow = true; st.move = b.dataset.m;
  });
  if (!UP) {
    const rigBtns = () => { for (const x of $('bsRig').children) x.classList.toggle('on', x.dataset.r === st.rig); }; rigBtns();
    $('bsRig').addEventListener('click', (e) => { const b = e.target.closest('button'); if (!b) return; st.rig = b.dataset.r; rigBtns(); rebuild(); });
    const PAL = ['#d94848', '#f5a524', '#ffd43b', '#f1c27d', '#8d5a3b', '#22c55e', '#2f9e6a', '#4aa3ff', '#2f4f8f', '#7b4ae2', '#ff6bb5', '#ffffff', '#b9c4d2', '#26313f'];
    const parts = () => { $('bsParts').innerHTML = PARTS.filter((p) => p !== 'hair' || st.hair !== 'none').map((p) => `<button data-p="${p}" class="${p === st.part ? 'on' : ''}"><i style="background:${st.colors[p]}"></i>${PART_NAMES[p]}</button>`).join('');
      $('bsPal').innerHTML = PAL.map((c) => `<button data-c="${c}" style="background:${c}" class="${st.colors[st.part] === c ? 'on' : ''}" title="${c}"></button>`).join('') + `<input type="color" id="bsCustom" value="${st.colors[st.part]}" title="any colour">`;
      $('bsCustom').addEventListener('input', (e) => paint(e.target.value)); };
    const paint = (c) => {
      const twin = { armL: 'armR', armR: 'armL', legL: 'legR', legR: 'legL', armLlow: 'armRlow', armRlow: 'armLlow', legLlow: 'legRlow', legRlow: 'legLlow' }[st.part], same = st.part.startsWith('arm') ? $('bsSameA').checked : $('bsSameL').checked;
      st.colors[st.part] = c; ch.setColor(st.part, c); if (twin && same) { st.colors[twin] = c; ch.setColor(twin, c); }
      for (const b of $('bsParts').children) b.querySelector('i').style.background = st.colors[b.dataset.p];
      for (const b of $('bsPal').querySelectorAll('[data-c]')) b.classList.toggle('on', b.dataset.c === c);
    };
    $('bsParts').addEventListener('click', (e) => { const b = e.target.closest('button'); if (!b) return; st.part = b.dataset.p; parts(); });
    $('bsPal').addEventListener('click', (e) => { const b = e.target.closest('[data-c]'); if (b) paint(b.dataset.c); });
    parts();
    $('bsFaces').innerHTML = `<button data-f="" class="${st.face ? '' : 'on'}" title="drawn"><img src="${drawnFace('normal').image.toDataURL()}" alt=""></button>` + FACES.map((f) => `<button data-f="${f}" class="${st.face === f ? 'on' : ''}"><img loading="lazy" src="/api/facefile.php?id=${f}" alt=""></button>`).join('');
    $('bsFaces').addEventListener('click', (e) => { const b = e.target.closest('button'); if (!b) return; st.face = b.dataset.f; for (const x of $('bsFaces').children) x.classList.toggle('on', x === b); rebuild(); });
    const hairs = () => { $('bsHair').innerHTML = Object.entries(HAIR).map(([k, n]) => `<button data-h="${k}" class="${k === st.hair ? 'on' : ''}">${n}</button>`).join(''); };
    hairs(); $('bsHair').addEventListener('click', (e) => { const b = e.target.closest('button'); if (!b) return; st.hair = b.dataset.h; hairs(); rebuild(); if (st.hair !== 'none') { st.part = 'hair'; parts(); } });
    const sc = () => { $('bsScV').textContent = '×' + (+st.scale).toFixed(2) + (Math.abs(st.scale - 1) < 0.01 ? ' (সাধারণ খেলোয়াড়ের সমান)' : ''); };
    $('bsSc').value = st.scale; sc(); $('bsSc').addEventListener('input', (e) => { st.scale = +e.target.value; sc(); });
    $('bsName').value = st.name; $('bsOn').checked = st.on;
    $('bsSave').addEventListener('click', async () => {
      st.name = $('bsName').value.trim(); st.on = $('bsOn').checked;
      const f = new FormData(); f.append('csrf', csrf); f.append('do', 'save'); f.append('id', DATA.id || '');
      f.append('data', JSON.stringify({ name: st.name, rig: st.rig, colors: st.colors, hair: st.hair, scale: st.scale, face: st.face, on: st.on })); f.append('thumb', shot());
      $('bsMsg').textContent = '⏳'; const r = await fetch('blocks.php', { method: 'POST', body: f, credentials: 'same-origin' }).then((x) => x.json()).catch(() => ({ error: 'no answer' }));
      if (r.error) { $('bsMsg').textContent = '⚠️ ' + r.error; return; }
      $('bsMsg').textContent = '✅ Saved' + (st.on ? ' — it is in the games\' 🧍 PLAYERS menu now' : ''); if (!DATA.id) location.replace('blocks.php?id=' + r.id);
    });
    if ($('bsDel')) $('bsDel').addEventListener('click', async () => { if (!confirm('Delete this character?')) return; const f = new FormData(); f.append('csrf', csrf); f.append('do', 'del'); f.append('id', DATA.id); await fetch('blocks.php', { method: 'POST', body: f, credentials: 'same-origin' }); location.href = 'blocks.php'; });
    // tap a part of the body to choose it
    var tapPart = (x, y) => { const r = new THREE.Raycaster(); r.setFromCamera(new THREE.Vector2(x / view.clientWidth * 2 - 1, -(y / view.clientHeight) * 2 + 1), cam);
      const h = r.intersectObjects(ch.meshes, false)[0]; if (h && h.object.userData.part) { st.part = h.object.userData.part; parts(); } };
  }
  // a small picture for the list (front, a little from the side)
  function shot() {
    const keep = { ...V }; Object.assign(V, { yaw: 0.35, pitch: 0.1, dist: 15.5, ty: 2.8 }); const w = R.domElement.width, h = R.domElement.height;
    R.setSize(240, 252, false); cam.aspect = 240 / 252; cam.fov = 36; cam.updateProjectionMatrix(); place(); R.render(scene, cam);
    const url = R.domElement.toDataURL('image/png'); Object.assign(V, keep); fit(); void w; void h; return url;
  }

  // ---------- drag to turn, pinch / wheel to zoom, tap to choose a part ----------
  const P = new Map(); let d0 = 0, dist0 = 0, last = null, moved = 0;
  view.addEventListener('pointerdown', (e) => { if (e.target.closest('button')) return; view.setPointerCapture(e.pointerId); P.set(e.pointerId, [e.clientX, e.clientY]); moved = 0; if (P.size === 2) { const [a, b] = [...P.values()]; d0 = Math.hypot(a[0] - b[0], a[1] - b[1]); dist0 = V.dist; } last = [e.clientX, e.clientY]; });
  view.addEventListener('pointermove', (e) => { if (!P.has(e.pointerId)) return; P.set(e.pointerId, [e.clientX, e.clientY]);
    if (P.size === 2) { const [a, b] = [...P.values()]; V.dist = Math.min(40, Math.max(7, dist0 * d0 / Math.max(10, Math.hypot(a[0] - b[0], a[1] - b[1])))); return; }
    moved += Math.abs(e.clientX - last[0]) + Math.abs(e.clientY - last[1]); V.yaw -= (e.clientX - last[0]) * 0.008; V.pitch = Math.min(1.2, Math.max(-0.1, V.pitch + (e.clientY - last[1]) * 0.005)); last = [e.clientX, e.clientY]; });
  const end = (e) => { if (P.has(e.pointerId) && P.size === 1 && moved < 6 && typeof tapPart === 'function') { const r = view.getBoundingClientRect(); tapPart(e.clientX - r.left, e.clientY - r.top); } P.delete(e.pointerId); if (P.size === 1) last = [...P.values()][0]; };
  view.addEventListener('pointerup', end); view.addEventListener('pointercancel', (e) => P.delete(e.pointerId));
  view.addEventListener('wheel', (e) => { e.preventDefault(); V.dist = Math.min(40, Math.max(7, V.dist * (1 + Math.sign(e.deltaY) * 0.08))); }, { passive: false });

  // ---------- every frame ----------
  let prev = performance.now();
  const frame = (now) => {
    const dt = Math.min(0.05, (now - prev) / 1000); prev = now; T += dt;
    if (ch && !ch.up) { const mood = playMove(ch, st.move, T, dt); ch.setFace(mood === 'normal' && ownFace ? ownFace : drawnFace(mood)); }
    else if (upRig && clipOn) upClips.mixer.update(dt);
    else if (upRig) { upMove(MOVES[st.move].f(T), dt); if (ch.face) ch.face.set(MOVES[st.move].mood); }
    place(); R.render(scene, cam); requestAnimationFrame(frame);
  };
  requestAnimationFrame(frame);
}
</script>
<?php endif; ?>
<?php page_end();
