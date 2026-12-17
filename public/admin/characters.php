<?php
// 🧍 Characters: upload your own 3D characters (Blender / Blockbench → .glb), look at them in 3D, set size / turn / animations.
require __DIR__ . '/../_boot.php';
$admin = require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    header('Content-Type: application/json; charset=utf-8');
    $json = function (array $a, int $code = 200) { http_response_code($code); echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; };
    $do = (string) ($_POST['do'] ?? ''); $id = (string) ($_POST['id'] ?? '');
    if ($do === 'up_begin') {
        $name = mb_substr(trim((string) ($_POST['name'] ?? 'model.glb')), 0, 80); $size = (int) ($_POST['size'] ?? 0);
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!in_array($ext, ['glb', 'gltf'], true)) $json(['error' => 'Use a .glb file (Blender: File → Export → glTF 2.0 → glTF Binary). Blockbench: File → Export → Export glTF Model.'], 400);
        if ($size <= 0 || $size > 30 * 1048576) $json(['error' => 'The model must be smaller than 30 MB.'], 400);
        $up = 'u' . bin2hex(random_bytes(5));
        file_put_contents(ch_dir('parts') . "/{$up}.json", json_encode(['name' => $name, 'size' => $size, 'ext' => $ext]));
        $json(['id' => $up]);
    }
    if ($do === 'up_part') {
        if (!preg_match('/^u[a-f0-9]{10}$/', $id) || !is_file($meta = ch_dir('parts') . "/{$id}.json")) $json(['error' => 'Unknown upload'], 400);
        $m = json_decode((string) file_get_contents($meta), true); $part = ch_dir('parts') . "/{$id}.part";
        $off = (int) ($_POST['off'] ?? -1); clearstatcache(); $have = is_file($part) ? filesize($part) : 0;
        if ($off !== $have) $json(['error' => 'wrong piece', 'have' => $have], 409);
        $f = $_FILES['blob'] ?? null;
        if (!$f || $f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name']) || $f['size'] > 8 * 1048576) $json(['error' => 'The piece did not arrive'], 400);
        file_put_contents($part, file_get_contents($f['tmp_name']), FILE_APPEND | LOCK_EX);
        clearstatcache(); $have = filesize($part);
        if ($have < (int) $m['size']) $json(['have' => $have]);
        @unlink($meta);
        if ($err = ch_valid($part, $m['ext'])) { @unlink($part); $json(['error' => $err, 'fatal' => true], 400); }
        $cid = 'c' . bin2hex(random_bytes(5));
        rename($part, ch_dir('files') . "/{$cid}.{$m['ext']}");
        $c = ch_add($cid, $m['ext'], $m['name'], $have);
        $json(['have' => $have, 'done' => true, 'char' => $c]);
    }
    $l = ch_list(); $k = null; foreach ($l as $i => $c) if ($c['id'] === $id) $k = $i;
    if ($k === null) $json(['error' => 'Unknown character'], 400);
    if ($do === 'save') {
        $c = &$l[$k];
        $c['name'] = mb_substr(trim((string) ($_POST['name'] ?? $c['name'])), 0, 40) ?: $c['name'];
        $c['on'] = !empty($_POST['on']);
        $c['scale'] = max(0.2, min(4.0, (float) ($_POST['scale'] ?? 1)));
        $c['rot'] = ((int) ($_POST['rot'] ?? 0) % 360 + 360) % 360;
        $c['lift'] = max(-2.0, min(2.0, (float) ($_POST['lift'] ?? 0)));
        $c['h'] = max(0.0, (float) ($_POST['h'] ?? 0));
        $c['anims'] = array_slice(array_values(array_filter(array_map(fn ($x) => mb_substr((string) $x, 0, 60), (array) json_decode((string) ($_POST['anims'] ?? '[]'), true)))), 0, 40);
        foreach (['idle', 'run', 'kick'] as $a) { $v = (string) ($_POST[$a] ?? ''); $c[$a] = in_array($v, $c['anims'], true) ? $v : ''; }
        $c['games'] = array_values(array_intersect(array_keys(CH_GAMES), (array) json_decode((string) ($_POST['games'] ?? '[]'), true)));
        $c['ver'] = time();
        $png = (string) ($_POST['thumb'] ?? '');
        if (preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', $png, $mm) && strlen($mm[1]) < 2000000) { file_put_contents(ch_dir('thumbs') . "/{$id}.png", base64_decode($mm[1])); $c['thumb'] = true; }
        unset($c); ch_save($l);
        $json(['ok' => true]);
    }
    if ($do === 'del') { @unlink(ch_file($l[$k])); @unlink(ch_dir('thumbs') . "/{$id}.png"); unset($l[$k]); ch_save($l); $json(['ok' => true]); }
    $json(['error' => 'unknown'], 400);
}

$list = ch_list();
$sel = (string) ($_GET['id'] ?? ($list ? end($list)['id'] : ''));
page_start('Characters', 'chars', $admin);
?>
<div class="page-head"><div>
  <h1>🧍 Characters</h1>
  <p class="muted">Your own 3D characters from Blender or Blockbench. Upload a <b>.glb</b>, look at it in 3D, set its size and turn — later the games give them to the players.</p>
</div></div>

<div class="cl-grid">
<aside class="card cl-lib">
  <label class="cl-drop" id="clDrop"><input type="file" id="clFile" accept=".glb,.gltf" hidden>
    <b>⬆ Upload a 3D character</b><small class="muted">.glb or .gltf · up to 30 MB<br>tap or drop the file here</small></label>
  <div class="vl-bar" id="clBar" hidden><i></i><span></span></div>
  <div class="cl-list">
    <?php foreach (array_reverse($list) as $c): ?>
      <a class="cl-it <?= $c['id'] === $sel ? 'on' : '' ?> <?= $c['on'] ? '' : 'off' ?>" href="?id=<?= e($c['id']) ?>">
        <span class="cl-th"><?= $c['thumb'] ? '<img src="/api/charfile.php?id=' . e($c['id']) . '&thumb=1&v=' . (int) ($c['ver'] ?? 0) . '" alt="">' : '🧍' ?></span>
        <span><?= e($c['name']) ?><small class="muted"><?= $c['size'] >= 1048576 ? round($c['size'] / 1048576, 1) . ' MB' : max(1, round($c['size'] / 1024)) . ' KB' ?><?= $c['on'] ? '' : ' · off' ?></small></span></a>
    <?php endforeach; if (!$list): ?><p class="muted small">No characters yet.</p><?php endif; ?>
  </div>
  <details class="small"><summary>How to export</summary>
    <p><b>Blender:</b> File → Export → <b>glTF 2.0</b> → Format: <b>glTF Binary (.glb)</b> → tick <i>Include: Selected Objects</i> if you want only the character → Animation ✅ if it has animations.</p>
    <p><b>Blockbench:</b> File → Export → <b>Export glTF Model</b> → tick <i>Embed textures</i> → save as <b>.glb</b>.</p>
    <p>Character facing <b>forward (−Y in Blender / front in Blockbench)</b>, feet on the ground. You can fix size and turn here.</p>
  </details>
</aside>

<section class="card cl-ed">
  <?php $c = $sel !== '' ? ch_find($sel) : null; if (!$c): ?>
    <div class="cl-empty">⬅ Upload your first character — it shows here in 3D.</div>
  <?php else: ?>
    <div class="cl-view" id="clView"><div class="cl-msg" id="clMsg">⏳ loading the model…</div>
      <div class="cl-tools"><button type="button" id="vRef" class="on" title="show a normal player next to it">👤 Player size</button><button type="button" id="vSpin">🔄 Spin</button><button type="button" id="vBg">🎨 Background</button></div></div>
    <div class="cl-form">
      <label class="field"><span>Name</span><input id="fName" value="<?= e($c['name']) ?>" maxlength="40"></label>
      <label class="check"><input type="checkbox" id="fOn" <?= $c['on'] ? 'checked' : '' ?>> <span>Use this character in the games</span></label>
      <label class="field"><span>Size <b id="oScale"></b></span><input type="range" id="fScale" min="0.2" max="3" step="0.05" value="<?= e((string) $c['scale']) ?>"></label>
      <label class="field"><span>Turn <b id="oRot"></b></span><input type="range" id="fRot" min="0" max="345" step="15" value="<?= (int) $c['rot'] ?>"></label>
      <label class="field"><span>Up / down <b id="oLift"></b></span><input type="range" id="fLift" min="-1" max="1" step="0.02" value="<?= e((string) $c['lift']) ?>"></label>
      <div class="cl-anim" id="clAnim"></div>
      <div class="field"><span>Games</span><div class="cl-games"><?php foreach (CH_GAMES as $g => $gn): ?><label class="check"><input type="checkbox" data-g="<?= $g ?>" <?= in_array($g, $c['games'], true) ? 'checked' : '' ?>> <span><?= e($gn) ?></span></label><?php endforeach; ?></div></div>
      <div class="cl-btns"><button class="btn btn-green" id="fSave" type="button">💾 Save</button> <button class="btn btn-ghost btn-sm" id="fDel" type="button">🗑 Delete</button> <a class="btn btn-ghost btn-sm" href="/api/charfile.php?id=<?= e($c['id']) ?>" download="<?= e($c['name']) ?>.<?= e($c['ext']) ?>">⬇ Download</a></div>
      <p class="muted small" id="clInfo"></p>
    </div>
  <?php endif; ?>
</section>
</div>

<style>
.cl-grid{display:grid;grid-template-columns:280px 1fr;gap:14px}@media(max-width:860px){.cl-grid{grid-template-columns:1fr}}
.cl-drop{display:flex;flex-direction:column;align-items:center;gap:4px;padding:18px;border:2px dashed #3b4f86;border-radius:12px;cursor:pointer;text-align:center}.cl-drop.over{border-color:#22c55e;background:rgba(34,197,94,.08)}
.cl-list{display:flex;flex-direction:column;gap:6px;margin:12px 0}
.cl-it{display:flex;gap:10px;align-items:center;padding:6px;border:1px solid #2a3a6a;border-radius:10px;color:inherit;text-decoration:none}.cl-it.on{border-color:#2563eb;background:rgba(37,99,235,.12)}.cl-it.off{opacity:.6}
.cl-it small{display:block}.cl-th{width:52px;height:52px;border-radius:8px;background:#0b1024;display:flex;align-items:center;justify-content:center;font-size:24px;overflow:hidden;flex:none}.cl-th img{width:100%;height:100%;object-fit:contain}
.cl-ed{display:grid;grid-template-columns:1fr 300px;gap:14px}@media(max-width:1100px){.cl-ed{grid-template-columns:1fr}}
.cl-view{position:relative;height:min(70vh,560px);min-height:340px;border-radius:12px;overflow:hidden;background:#141b35}.cl-view canvas{display:block;width:100%!important;height:100%!important;touch-action:none}
.cl-msg{position:absolute;inset:0;display:flex;align-items:center;justify-content:center;text-align:center;padding:20px;pointer-events:none}
.cl-tools{position:absolute;left:8px;bottom:8px;display:flex;gap:6px;flex-wrap:wrap}.cl-tools button{padding:6px 10px;border-radius:8px;border:1px solid rgba(255,255,255,.2);background:rgba(0,0,0,.45);color:#fff;font-weight:700;cursor:pointer}.cl-tools button.on{background:#2563eb}
.cl-form{display:flex;flex-direction:column;gap:8px}.cl-form input[type=range]{width:100%}
.cl-games{display:flex;flex-direction:column;gap:4px;margin-top:4px}
.cl-anim{display:flex;flex-direction:column;gap:6px}.cl-anim select{width:100%}
.cl-empty{grid-column:1/-1;padding:60px 20px;text-align:center;opacity:.7}
</style>

<script>
(() => {   // ⬆ upload in pieces
  const csrf = <?= json_encode(csrf_token()) ?>, $ = (id) => document.getElementById(id), PART = 4 * 1048576;
  const post = async (d, file) => { const f = new FormData(); f.append('csrf', csrf); Object.entries(d).forEach(([k, v]) => f.append(k, v)); if (file) f.append('blob', file, 'part');
    const r = await fetch('characters.php', { method: 'POST', body: f, credentials: 'same-origin' }); return r.json().catch(() => ({ error: 'The website did not answer (' + r.status + ')' })); };
  window.CL_POST = post;
  const up = async (file) => {
    const bar = $('clBar'), show = (p, t) => { bar.hidden = false; bar.querySelector('i').style.width = p + '%'; bar.querySelector('span').textContent = t; };
    try {
      const b = await post({ do: 'up_begin', name: file.name, size: String(file.size) }); if (b.error) throw new Error(b.error);
      let off = 0, tries = 0, last = null;
      while (off < file.size) {
        const r = await post({ do: 'up_part', id: b.id, off: String(off) }, file.slice(off, off + PART));
        if (r.error) { if (r.have !== undefined) { off = r.have; continue; } if (r.fatal || ++tries > 4) throw new Error(r.error); await new Promise((z) => setTimeout(z, 2500)); continue; }
        tries = 0; off = r.have; last = r; show(Math.round(off / file.size * 100), `⬆ ${Math.round(off / file.size * 100)}%`);
      }
      show(100, '✅ Uploaded'); location.href = 'characters.php?id=' + last.char.id;
    } catch (e) { show(0, '⚠️ ' + e.message); }
  };
  const inp = $('clFile'), drop = $('clDrop');
  inp.addEventListener('change', () => inp.files[0] && up(inp.files[0]));
  ['dragover', 'dragenter'].forEach((ev) => drop.addEventListener(ev, (e) => { e.preventDefault(); drop.classList.add('over'); }));
  ['dragleave', 'drop'].forEach((ev) => drop.addEventListener(ev, () => drop.classList.remove('over')));
  drop.addEventListener('drop', (e) => { e.preventDefault(); const f = e.dataTransfer.files[0]; if (f) up(f); });
})();
</script>
<?php if ($c): ?>
<script type="importmap">{ "imports": { "three": "/game/vendor/three.module.js" } }</script>
<script type="module">
import * as THREE from 'three';
import { GLTFLoader } from '/game/vendor/GLTFLoader.js';
import { OrbitControls } from '/game/vendor/OrbitControls.js';
import { RoomEnvironment } from '/game/vendor/RoomEnvironment.js';
const C = <?= json_encode($c, JSON_UNESCAPED_UNICODE) ?>, $ = (id) => document.getElementById(id), post = window.CL_POST;
const PLAYER_H = 1.8;   // a normal game player is this tall — the character is fitted to it, then “Size” makes it bigger/smaller
const view = $('clView');
const renderer = new THREE.WebGLRenderer({ antialias: true, preserveDrawingBuffer: true, alpha: true });
renderer.setPixelRatio(Math.min(2, devicePixelRatio)); renderer.outputColorSpace = THREE.SRGBColorSpace; renderer.toneMapping = THREE.ACESFilmicToneMapping;
view.prepend(renderer.domElement);
const scene = new THREE.Scene();
const BGS = [0x141b35, 0x2b2f3a, 0xdfe6f0, 0x3f8f4a, null]; let bgi = 0;
scene.background = new THREE.Color(BGS[0]);
scene.environment = new THREE.PMREMGenerator(renderer).fromScene(new RoomEnvironment(), 0.04).texture;
const sun = new THREE.DirectionalLight(0xffffff, 1.6); sun.position.set(3, 6, 4); scene.add(sun, new THREE.AmbientLight(0xffffff, 0.35));
const cam = new THREE.PerspectiveCamera(35, 1, 0.05, 200); cam.position.set(2.6, 1.8, 4.2);
const ctl = new OrbitControls(cam, renderer.domElement); ctl.target.set(0, 0.9, 0); ctl.enableDamping = true;
const grid = new THREE.GridHelper(8, 16, 0x4b5b8f, 0x2a3561); scene.add(grid);
const ground = new THREE.Mesh(new THREE.CircleGeometry(4, 48), new THREE.MeshStandardMaterial({ color: 0x1d2647, roughness: 1, transparent: true, opacity: .55 })); ground.rotation.x = -Math.PI / 2; ground.position.y = -0.001; scene.add(ground);
// 👤 a plain “normal player” for size comparison
const ref = new THREE.Group();
const rm = new THREE.MeshStandardMaterial({ color: 0x9fb3ff, transparent: true, opacity: .35 });
const rb = new THREE.Mesh(new THREE.CapsuleGeometry(0.28, PLAYER_H - 0.56, 6, 16), rm); rb.position.y = PLAYER_H / 2; ref.add(rb); ref.position.x = -1.1; scene.add(ref);
const holder = new THREE.Group(); scene.add(holder);
let model = null, base = 1, mixer = null, clips = [], action = null, spin = false, rawH = 0;
const resize = () => { const w = view.clientWidth, h = view.clientHeight; renderer.setSize(w, h, false); cam.aspect = w / h; cam.updateProjectionMatrix(); };
addEventListener('resize', resize); resize();
const fit = (h) => {   // keep the whole character in view (same viewing direction)
  h = Math.max(PLAYER_H, h);
  const dir = cam.position.clone().sub(ctl.target).normalize();
  ctl.target.set(0, h * 0.5, 0); cam.position.copy(ctl.target).addScaledVector(dir, h * 2.3);
};
const apply = () => {
  const s = +$('fScale').value, r = +$('fRot').value, l = +$('fLift').value;
  $('oScale').textContent = '×' + s.toFixed(2); $('oRot').textContent = r + '°'; $('oLift').textContent = l.toFixed(2);
  holder.scale.setScalar(base * s); holder.rotation.y = r * Math.PI / 180; holder.position.y = l;
  fit(PLAYER_H * s + l);
  if (model) $('clInfo').textContent = `In the game: ${(PLAYER_H * s).toFixed(2)} m tall (a normal player is ${PLAYER_H} m) · ${clips.length} animation(s)`;
};
['fScale', 'fRot', 'fLift'].forEach((id) => $(id).addEventListener('input', apply));
const play = (name) => { if (!mixer) return; if (action) action.fadeOut(0.2); const clip = clips.find((c) => c.name === name); action = clip ? mixer.clipAction(clip).reset().fadeIn(0.2).play() : null; };
new GLTFLoader().load(`/api/charfile.php?id=${C.id}&v=${C.ver || 0}`, (g) => {
  model = g.scene;
  model.traverse((o) => { if (o.isMesh) { o.castShadow = true; if (o.material && o.material.map) o.material.map.anisotropy = 4; } });
  const box = new THREE.Box3().setFromObject(model), size = box.getSize(new THREE.Vector3()), mid = box.getCenter(new THREE.Vector3());
  rawH = size.y || 1;
  model.position.set(-mid.x, -box.min.y, -mid.z);   // centre it, feet on the ground
  base = PLAYER_H / rawH;
  holder.add(model);
  clips = g.animations || [];
  if (clips.length) mixer = new THREE.AnimationMixer(model);
  const box2 = $('clAnim');
  if (clips.length) {
    const opt = (sel) => `<option value="">— none (the game moves it) —</option>` + clips.map((c) => `<option ${c.name === sel ? 'selected' : ''}>${c.name.replace(/</g, '&lt;')}</option>`).join('');
    box2.innerHTML = ['idle', 'run', 'kick'].map((a) => `<label class="field"><span>${{ idle: '🧍 Standing', run: '🏃 Running', kick: '🦵 Kick' }[a]} animation</span><select data-a="${a}">${opt(C[a])}</select></label>`).join('');
    box2.querySelectorAll('select').forEach((s) => s.addEventListener('change', () => play(s.value)));
    play(C.idle || clips[0].name);
  } else box2.innerHTML = '<p class="muted small">No animations inside — the game will move the whole character (jump, lean) by itself.</p>';
  $('clMsg').remove(); apply();
}, (p) => { if (p.total) $('clMsg').textContent = `⏳ loading ${Math.round(p.loaded / p.total * 100)}%`; },
(e) => { $('clMsg').textContent = '⚠️ This model could not be opened: ' + (e.message || e) + '. Export it again as .glb.'; });
const clock = new THREE.Clock();
renderer.setAnimationLoop(() => { const d = clock.getDelta(); if (mixer) mixer.update(d); if (spin) holder.rotation.y += d * 0.8; ctl.update(); renderer.render(scene, cam); });
$('vRef').addEventListener('click', (e) => { ref.visible = !ref.visible; e.target.classList.toggle('on', ref.visible); });
$('vSpin').addEventListener('click', (e) => { spin = !spin; e.target.classList.toggle('on', spin); if (!spin) apply(); });
$('vBg').addEventListener('click', () => { bgi = (bgi + 1) % BGS.length; scene.background = BGS[bgi] === null ? null : new THREE.Color(BGS[bgi]); grid.visible = ground.visible = BGS[bgi] !== null; });
const thumb = () => {   // a square picture for the list: front view, no helpers, see-through background
  const keep = [scene.background, ref.visible, grid.visible, ground.visible, cam.position.clone(), holder.rotation.y];
  scene.background = null; ref.visible = grid.visible = ground.visible = false; holder.rotation.y = +$('fRot').value * Math.PI / 180;
  const box = new THREE.Box3().setFromObject(holder), mid = box.getCenter(new THREE.Vector3()), h = box.getSize(new THREE.Vector3()).y;
  const tc = new THREE.PerspectiveCamera(30, 1, 0.05, 200); tc.position.set(mid.x, mid.y + h * 0.05, mid.z + h * 2.1); tc.lookAt(mid);
  const rt = renderer.getSize(new THREE.Vector2()); renderer.setSize(256, 256, false); renderer.render(scene, tc);
  const url = renderer.domElement.toDataURL('image/png');
  renderer.setSize(rt.x, rt.y, false);
  [scene.background, ref.visible, grid.visible, ground.visible] = keep; holder.rotation.y = keep[5];
  return url;
};
$('fSave').addEventListener('click', async () => {
  const b = $('fSave'); b.disabled = true; b.textContent = '⏳';
  const d = { do: 'save', id: C.id, name: $('fName').value, on: $('fOn').checked ? 1 : '', scale: $('fScale').value, rot: $('fRot').value, lift: $('fLift').value, h: String(rawH),
    anims: JSON.stringify(clips.map((c) => c.name)), games: JSON.stringify([...document.querySelectorAll('[data-g]:checked')].map((x) => x.dataset.g)) };
  document.querySelectorAll('[data-a]').forEach((s) => { d[s.dataset.a] = s.value; });
  if (model) d.thumb = thumb();
  const j = await post(d); b.disabled = false; b.textContent = '💾 Save';
  if (j.error) return alert(j.error); location.reload();
});
$('fDel').addEventListener('click', async () => { if (!confirm('Delete this character?')) return; const j = await post({ do: 'del', id: C.id }); if (j.error) return alert(j.error); location.href = 'characters.php'; });
</script>
<?php endif; ?>
<?php page_end();
