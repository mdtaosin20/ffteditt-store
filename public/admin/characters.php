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
    if ($do === 'rigkey') $json(['key' => ch_rig_key(!empty($_POST['new']))]);   // 🦴 the Rig Studio app's key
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
        // 🦴 auto-rig: only the cuts the owner moved by hand (empty = found by itself) · 👀 the two tapped eye spots
        $rig = (array) json_decode((string) ($_POST['rig'] ?? '{}'), true); $c['rig'] = [];
        foreach (['hip' => [0.05, 0.8], 'neck' => [0.3, 0.97], 'torso' => [0.1, 1.0]] as $k => [$lo, $hi]) if (isset($rig[$k]) && is_numeric($rig[$k])) $c['rig'][$k] = round(max($lo, min($hi, (float) $rig[$k])), 3);
        $eyes = (array) json_decode((string) ($_POST['eyes'] ?? '[]'), true); $c['eyes'] = [];
        foreach (array_slice($eyes, 0, 2) as $e) if (isset($e['p']) && count((array) $e['p']) === 3) $c['eyes'][] = ['p' => array_map(fn ($v) => round(max(-2, min(2, (float) $v)), 4), array_values((array) $e['p'])), 'n' => array_map(fn ($v) => round(max(-1, min(1, (float) $v)), 3), array_values((array) ($e['n'] ?? [0, 0, 1])))];
        $c['eye_size'] = round(max(0.005, min(0.12, (float) ($_POST['eye_size'] ?? 0.03))), 3);
        $c['lid'] = preg_match('/^#[0-9a-f]{6}$/i', (string) ($_POST['lid'] ?? '')) ? (string) $_POST['lid'] : '';
        $fc = (array) json_decode((string) ($_POST['face'] ?? '{}'), true);   // 😀 where the expression faces sit
        $old = (array) ($c['face'] ?? []);
        $c['face'] = ['on' => !empty($fc['on']), 'y' => round(max(-0.4, min(0.4, (float) ($fc['y'] ?? 0))), 3), 'x' => round(max(-0.3, min(0.3, (float) ($fc['x'] ?? 0))), 3),
            's' => round(max(0.4, min(1.8, (float) ($fc['s'] ?? 1))), 3), 'cover' => !isset($fc['cover']) || !empty($fc['cover']), 'skin' => preg_match('/^#[0-9a-f]{6}$/i', (string) ($fc['skin'] ?? '')) ? (string) $fc['skin'] : ''];
        if (!empty($old['box'])) $c['face']['box'] = $old['box'];   // 🦴 the Rig Studio face box stays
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
  <details class="small cl-rs"><summary>🦴 Rig Studio key (for the app)</summary>
    <p class="muted">The Rig Studio app sends finished characters (21 bones, face spot) straight here. In the app: ⚙️ Settings → your panel's address <b><?= e((isset($_SERVER['HTTP_HOST']) ? 'https://' . $_SERVER['HTTP_HOST'] : '')) ?></b> and this key. Keep it secret.</p>
    <div class="cl-btn2"><input id="rsKey" class="input" type="password" readonly value="" style="flex:1;min-width:0"><button type="button" class="btn btn-ghost btn-sm" id="rsShow">👁 Show</button><button type="button" class="btn btn-blue btn-sm" id="rsCopy">📋 Copy</button></div>
    <p><button type="button" class="btn btn-ghost btn-sm" id="rsNew">↻ New key</button> <small class="muted">(the old key stops working)</small></p>
  </details>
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
      <div class="cl-rig">
        <b>🦴 Moves in the games (auto-rig)</b>
        <p class="muted small" id="rigMsg">The games find the legs, body, arms and head by themselves and move them like the normal players (kick, jump, wave, look around).</p>
        <label class="check cl-auto"><input type="checkbox" id="rColor" checked> <span>Show the parts in colour <small class="muted">(legs 🟦 · body 🟩 · arms 🟧 · head 🟨)</small></span></label>
        <label class="field cl-auto"><span>Hips — legs start here <b id="oHip"></b></span><input type="range" id="rHip" min="0.05" max="0.8" step="0.005"></label>
        <label class="field cl-auto"><span>Neck — head starts here <b id="oNeck"></b></span><input type="range" id="rNeck" min="0.3" max="0.97" step="0.005"></label>
        <label class="field cl-auto"><span>Arms — how far out from the body <b id="oTorso"></b></span><input type="range" id="rTorso" min="0.1" max="1" step="0.005"></label>
        <div class="cl-btn2 cl-auto"><button type="button" class="btn btn-ghost btn-sm" id="rAuto">↺ Auto (found by itself)</button></div>
        <div class="cl-btn2" id="rTest"><button type="button" data-t="kick">🦵 Kick</button><button type="button" data-t="jump">🙌 Jump</button><button type="button" data-t="wave">👋 Wave</button><button type="button" data-t="look">👀 Look</button><button type="button" data-t="" class="on">🧍 Stand</button></div>
        <b style="margin-top:6px">👀 Eyes (to blink)</b>
        <p class="muted small" id="eyeMsg"></p>
        <div class="cl-btn2"><button type="button" class="btn btn-blue btn-sm" id="eSet">👆 Tap the 2 eyes</button><button type="button" class="btn btn-ghost btn-sm" id="eClr">✖ No eyes</button></div>
        <label class="field"><span>Eyelid size <b id="oEye"></b></span><input type="range" id="eSize" min="0.005" max="0.1" step="0.001"></label>
        <b style="margin-top:6px">😀 Face (expressions)</b>
        <p class="muted small" id="faceMsg">⏳</p>
        <label class="check" id="fcOnL"><input type="checkbox" id="fcOn"> <span>Put the changing faces on this character</span></label>
        <div id="fcCtl" class="cl-face">
          <div class="cl-btn2" id="fcTest"><?php foreach (FC_EXPR as $k => [$em, $tt]): ?><button type="button" data-e="<?= $k ?>" title="<?= e($tt) ?>" class="<?= $k === 'normal' ? 'on' : '' ?>"><?= $em ?></button><?php endforeach; ?><button type="button" data-e="new" title="other faces">🎲</button></div>
          <label class="field"><span>Face up / down <b id="oFy"></b></span><input type="range" id="fcY" min="-0.4" max="0.4" step="0.01"></label>
          <label class="field"><span>Face sideways <b id="oFx"></b></span><input type="range" id="fcX" min="-0.3" max="0.3" step="0.01"></label>
          <label class="field"><span>Face size <b id="oFs"></b></span><input type="range" id="fcS" min="0.4" max="1.8" step="0.02"></label>
          <label class="check"><input type="checkbox" id="fcCover"> <span>Hide the model's own face (skin layer)</span></label>
          <div class="field"><span>Skin colour <small class="muted" id="fcSkinT"></small></span><div class="cl-btn2"><input type="color" id="fcSkin"><button type="button" class="btn btn-blue btn-sm" id="fcPick">💧 Tap the head</button><button type="button" class="btn btn-ghost btn-sm" id="fcSkinAuto">↺ Auto</button></div></div>
        </div>
      </div>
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
.cl-rig{display:flex;flex-direction:column;gap:6px;border-top:1px solid #2a3a6a;padding-top:10px;margin-top:4px}.cl-btn2{display:flex;gap:6px;flex-wrap:wrap}
#rTest button,#fcTest button{padding:6px 9px;border-radius:8px;border:1px solid #2f4290;background:#16204a;color:#fff;font-weight:700;cursor:pointer}#rTest button.on,#fcTest button.on{background:#2563eb}
.cl-face{display:flex;flex-direction:column;gap:6px}#fcTest button{font-size:18px;padding:4px 8px}
.cl-view.tap canvas{cursor:crosshair}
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
  // 🦴 Rig Studio key
  const rk = $('rsKey'), getKey = async (fresh) => { const r = await post({ do: 'rigkey', new: fresh ? '1' : '' }); if (r.key) rk.value = r.key; return r.key; };
  $('rsShow').addEventListener('click', async () => { if (!rk.value) await getKey(false); rk.type = rk.type === 'password' ? 'text' : 'password'; });
  $('rsCopy').addEventListener('click', async () => { const k = rk.value || await getKey(false); try { await navigator.clipboard.writeText(k); $('rsCopy').textContent = '✅ Copied'; } catch (e) { rk.type = 'text'; rk.select(); } });
  $('rsNew').addEventListener('click', async () => { if (!confirm('Make a new key? The app needs the new one then.')) return; await getKey(true); rk.type = 'text'; });
})();
</script>
<?php if ($c): ?>
<script type="importmap">{ "imports": { "three": "/game/vendor/three.module.js" } }</script>
<script type="module">
import * as THREE from 'three';
import { GLTFLoader } from '/game/vendor/GLTFLoader.js';
import { OrbitControls } from '/game/vendor/OrbitControls.js';
import { RoomEnvironment } from '/game/vendor/RoomEnvironment.js';
import { autoRig, paintParts, addEyes, addFace, surfaceColor, isStudio, ownSkeleton, studioRig } from '/game/chars3d.js?v=10';
const C = <?= json_encode($c + ['facecfg' => ch_face($c)], JSON_UNESCAPED_UNICODE) ?>, $ = (id) => document.getElementById(id), post = window.CL_POST;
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
  src = g.scene;
  src.traverse((o) => { if (o.isMesh) { o.castShadow = true; if (o.material && o.material.map) o.material.map.anisotropy = 4; } });
  const box = new THREE.Box3().setFromObject(src);
  rawH = box.getSize(new THREE.Vector3()).y || 1;
  base = PLAYER_H / rawH;
  rebuild();   // 🦴 shown with its bones: exactly what the games will move
  clips = g.animations || [];
  const box2 = $('clAnim');
  if (clips.length) {
    const opt = (sel) => `<option value="">— none (the game moves it) —</option>` + clips.map((c) => `<option ${c.name === sel ? 'selected' : ''}>${c.name.replace(/</g, '&lt;')}</option>`).join('');
    box2.innerHTML = ['idle', 'run', 'kick'].map((a) => `<label class="field"><span>${{ idle: '🧍 Standing', run: '🏃 Running', kick: '🦵 Kick' }[a]} animation</span><select data-a="${a}">${opt(C[a])}</select></label>`).join('');
    box2.querySelectorAll('select').forEach((s) => s.addEventListener('change', () => play(s.value)));
    box2.insertAdjacentHTML('beforeend', '<p class="muted small">The games move it with the auto-rig below (same moves as the normal players).</p>');
  } else box2.innerHTML = '';
  $('clMsg').remove(); apply();
}, (p) => { if (p.total) $('clMsg').textContent = `⏳ loading ${Math.round(p.loaded / p.total * 100)}%`; },
(e) => { $('clMsg').textContent = '⚠️ This model could not be opened: ' + (e.message || e) + '. Export it again as .glb.'; });
const clock = new THREE.Clock();
// ---------- 🦴 auto-rig + 👀 eyes ----------
let src = null, own, rig = null, test = '', man = Object.assign({}, C.rig || {}), eyes = Array.isArray(C.eyes) ? C.eyes.slice() : [], lid = C.lid || '', tapping = false, rbT = 0;
$('eSize').value = C.eye_size || 0.03;
function rebuild() {
  if (!src) return;
  if (rig) { holder.remove(rig.group); }
  // 🦴 a file with its own usable skeleton (Rig Studio, Mixamo-style, R15 / R6): the games use those bones, so show exactly that
  if (own === undefined) own = isStudio(src) ? 'studio' : ownSkeleton(src);
  rig = own ? studioRig(src, own === 'studio' ? null : own) : autoRig(src.clone(true), man);
  if (!rig) { $('rigMsg').textContent = '⚠️ No model parts found.'; return; }
  holder.add(rig.group); model = rig.group;
  for (const el of document.querySelectorAll('.cl-auto')) el.hidden = !!own;
  if (!own) {
    for (const [k, id] of [['hip', 'rHip'], ['neck', 'rNeck'], ['torso', 'rTorso']]) { $(id).value = rig.cut[k]; $('o' + id.slice(1)).textContent = Math.round(rig.cut[k] * 100) + '%' + (man[k] != null ? ' ✋' : ' ✨'); }
    paintParts(rig, $('rColor').checked);
  }
  face = $('fcOn').checked ? addFace(rig, { face: faceCfg(), rot: +$('fRot').value }, faces, {}) : null;   // 😀 the face picture (then no blinking lids)
  if (face) { face.set(faceExpr); if (!fset.skin) $('fcSkin').value = face.skinHex || '#e9c27b'; }
  else addEyes(rig, { eyes, eye_size: +$('eSize').value, lid: lid || '#d8b35a' });
  faceUi();
  $('oEye').textContent = (+$('eSize').value * 100).toFixed(1) + '%';
  $('eyeMsg').textContent = eyes.length === 2 ? '✅ Eyes set — they blink in the games.' + (lid ? '' : '') : eyes.length === 1 ? '👆 Now tap the other eye.' : 'Not set: the character just won\'t blink (everything else moves). Tap “Tap the 2 eyes”, then each eye once.';
  $('rigMsg').textContent = own ? '🦴 This file has its own bones (' + ({ studio: 'from Rig Studio', full: 'Full 21', r15: '15 rig (R15)', r6: '6 rig (R6)' }[own] || own) + ') — the games use them, nothing to set here. Elbows and knees bend.'
    : Object.keys(man).length ? '✋ You moved some lines by hand. ↺ Auto puts them back.' : '✨ Found by itself. If a colour is on the wrong part, move the lines below.';
  apply();
}
const later = () => { clearTimeout(rbT); rbT = setTimeout(rebuild, 120); };
// ---------- 😀 face ----------
let faces = null, face = null, faceExpr = 'normal';
const fset = Object.assign({ on: true, y: 0, x: 0, s: 1, cover: true, skin: '' }, C.facecfg || {});
$('fcOn').checked = fset.on; $('fcY').value = fset.y; $('fcX').value = fset.x; $('fcS').value = fset.s; $('fcCover').checked = fset.cover; if (fset.skin) $('fcSkin').value = fset.skin;
const faceCfg = () => ({ on: $('fcOn').checked, y: +$('fcY').value, x: +$('fcX').value, s: +$('fcS').value, cover: $('fcCover').checked, skin: fset.skin, box: fset.box });
function faceUi() {
  const n = faces ? Object.values(faces).reduce((a, l) => a + l.length, 0) : 0;
  $('oFy').textContent = Math.round(+$('fcY').value * 100) + '%'; $('oFx').textContent = Math.round(+$('fcX').value * 100) + '%'; $('oFs').textContent = '×' + (+$('fcS').value).toFixed(2);
  $('fcSkinT').textContent = fset.skin ? '(chosen by you)' : '(taken from the head by itself)';
  $('fcCtl').hidden = !n || !$('fcOn').checked; $('fcOnL').hidden = !n;
  $('faceMsg').innerHTML = faces === null ? '⏳' : !n ? 'No faces yet — upload some in <a href="faces.php">😀 Faces</a> first.'
    : !$('fcOn').checked ? 'Off: this character keeps its own face in the games (and blinks if the eyes are set).'
    : face ? '✅ In the games the face changes by itself: waiting 😐 · kick 😤 · near the cup 😮 · won 😄 · missed 😱 · lost 😢. Tap one to see it.' : '⚠️ The face spot was not found on this model — move “Neck” or the face sliders.';
}
fetch('/api/faces.php', { cache: 'no-store' }).then((r) => r.json()).then((j) => { faces = j.faces || {}; rebuild(); }).catch(() => { faces = {}; faceUi(); });
['fcY', 'fcX', 'fcS'].forEach((id) => $(id).addEventListener('input', () => { faceUi(); later(); }));
['fcOn', 'fcCover'].forEach((id) => $(id).addEventListener('change', later));
$('fRot').addEventListener('input', () => { if ($('fcOn').checked) later(); });
$('fcSkin').addEventListener('input', () => { fset.skin = $('fcSkin').value; later(); });
$('fcSkinAuto').addEventListener('click', () => { fset.skin = ''; later(); });
$('fcTest').querySelectorAll('button').forEach((b) => b.addEventListener('click', () => {
  if (b.dataset.e === 'new') { rebuild(); return; }   // 🎲 another face from each group
  faceExpr = b.dataset.e; $('fcTest').querySelectorAll('button').forEach((x) => x.classList.toggle('on', x === b)); if (face) face.set(faceExpr);
}));
[['rHip', 'hip'], ['rNeck', 'neck'], ['rTorso', 'torso']].forEach(([id, k]) => $(id).addEventListener('input', () => { man[k] = +$(id).value; $('o' + id.slice(1)).textContent = Math.round(man[k] * 100) + '% ✋'; later(); }));
$('rAuto').addEventListener('click', () => { man = {}; rebuild(); });
$('rColor').addEventListener('change', () => rig && !own && paintParts(rig, $('rColor').checked));
$('eSize').addEventListener('input', later);
$('rTest').querySelectorAll('button').forEach((b) => b.addEventListener('click', () => { test = b.dataset.t; $('rTest').querySelectorAll('button').forEach((x) => x.classList.toggle('on', x === b)); if (!test) testMove(0, true); }));
function testMove(t, reset) {   // the same kind of moves the games make
  if (!rig) return;
  const R = rig, y0 = R.root.userData.y0 ??= R.root.position.y;   // (bones from the file: the hips are not at 0)
  if (reset || !test) { [R.legL, R.legR, R.armL, R.armR, R.head, R.spine].forEach((b) => b.rotation.set(0, 0, 0)); R.root.position.y = y0; if (!test) return; }
  const s = Math.sin(t * 5);
  [R.legL, R.legR, R.armL, R.armR, R.head, R.spine].forEach((b) => b.rotation.set(0, 0, 0)); R.root.position.y = y0;
  if (test === 'kick') { const a = Math.max(0, Math.sin(t * 3)); R.legR.rotation.x = -1.2 * a; R.legL.rotation.x = 0.25 * a; R.armL.rotation.x = 0.6 * a; R.armR.rotation.x = -0.6 * a; }
  if (test === 'jump') { const h = Math.abs(Math.sin(t * 3.5)); R.root.position.y = y0 + h * rig.H * 0.15; R.armL.rotation.z = -2.5 * h; R.armR.rotation.z = 2.5 * h; R.legL.rotation.x = R.legR.rotation.x = -0.3 * h; }
  if (test === 'wave') { R.armR.rotation.z = 2.6 + s * 0.35; R.head.rotation.z = -0.12; }
  if (test === 'look') { R.head.rotation.y = Math.sin(t * 1.6) * 0.6; R.head.rotation.x = Math.sin(t * 0.9) * 0.15; }
}
// 👆 eyes: tap each eye once (a tap = press and let go without dragging)
const ray = new THREE.Raycaster(); let downAt = null, texCan = null;
const hitAt = (cx, cy) => { const r = renderer.domElement.getBoundingClientRect(); ray.setFromCamera(new THREE.Vector2((cx - r.left) / r.width * 2 - 1, -((cy - r.top) / r.height) * 2 + 1), cam); return rig ? ray.intersectObjects(rig.meshes, false)[0] : null; };
const texColor = (hit) => {   // the colour of the model's picture at that spot (for the eyelid: the skin around the eye)
  const m = Array.isArray(hit.object.material) ? hit.object.material[0] : (hit.object.userData.mat0 || hit.object.material);
  const img = m && m.map && m.map.image; if (!img || !hit.uv) return m && m.color ? m.color.getHexString() : null;
  if (!texCan || texCan.img !== img) { texCan = document.createElement('canvas'); texCan.width = img.width; texCan.height = img.height; texCan.getContext('2d', { willReadFrequently: true }).drawImage(img, 0, 0); texCan.img = img; }
  const uv = hit.uv.clone(); if (m.map.flipY !== false) uv.y = 1 - uv.y;
  const d = texCan.getContext('2d').getImageData(Math.min(img.width - 1, Math.max(0, Math.floor(uv.x * img.width))), Math.min(img.height - 1, Math.max(0, Math.floor(uv.y * img.height))), 1, 1).data;
  return [d[0], d[1], d[2]];
};
renderer.domElement.addEventListener('pointerdown', (e) => { downAt = [e.clientX, e.clientY]; });
let picking = false;   // 💧 take the skin colour from the spot you tap on the head
$('fcPick').addEventListener('click', () => { picking = !picking; view.classList.toggle('tap', picking); $('fcPick').textContent = picking ? '✋ Stop' : '💧 Tap the head'; if (picking) $('faceMsg').textContent = '💧 Tap the head where its colour is right (not on the face) — the skin layer takes that colour.'; });
renderer.domElement.addEventListener('pointerup', (e) => {
  if (!picking || !downAt || Math.hypot(e.clientX - downAt[0], e.clientY - downAt[1]) > 8) return;
  const h = hitAt(e.clientX, e.clientY); if (!h) return;
  const c = surfaceColor(h); if (!c) return;
  fset.skin = '#' + c.getHexString(); $('fcSkin').value = fset.skin;
  picking = false; view.classList.remove('tap'); $('fcPick').textContent = '💧 Tap the head'; later();
});
renderer.domElement.addEventListener('pointerup', (e) => {
  if (!tapping || !downAt || Math.hypot(e.clientX - downAt[0], e.clientY - downAt[1]) > 8) return;
  const h = hitAt(e.clientX, e.clientY); if (!h) return;
  const p = holder.worldToLocal(h.point.clone()).divideScalar(rig.H), n = (h.face ? h.face.normal.clone() : new THREE.Vector3(0, 0, 1)).normalize();
  if (eyes.length >= 2) eyes = [];
  eyes.push({ p: [p.x, p.y, p.z].map((v) => +v.toFixed(4)), n: [n.x, n.y, n.z].map((v) => +v.toFixed(3)) });
  // skin colour around the eye: 8 spots around the tap, the middle brightness wins
  const cols = [];
  for (let k = 0; k < 8; k++) { const a = k / 8 * Math.PI * 2, hh = hitAt(e.clientX + Math.cos(a) * 16, e.clientY + Math.sin(a) * 16); const c = hh && texColor(hh); if (Array.isArray(c)) cols.push(c); }
  if (cols.length) { cols.sort((a, b) => (a[0] + a[1] + a[2]) - (b[0] + b[1] + b[2])); const c = cols[Math.floor(cols.length * 0.6)]; lid = '#' + c.map((v) => v.toString(16).padStart(2, '0')).join(''); }
  if (eyes.length === 2) { tapping = false; view.classList.remove('tap'); $('eSet').textContent = '👆 Tap the 2 eyes'; }
  rebuild();
});
$('eSet').addEventListener('click', () => { tapping = !tapping; view.classList.toggle('tap', tapping); if (tapping) { eyes = []; $('rColor').checked = false; rebuild(); holder.rotation.y = 0; spin = false; } $('eSet').textContent = tapping ? '✋ Stop' : '👆 Tap the 2 eyes'; $('eyeMsg').textContent = tapping ? '👆 Turn the model to its face, then tap the left eye and the right eye.' : $('eyeMsg').textContent; });
$('eClr').addEventListener('click', () => { eyes = []; lid = ''; rebuild(); });
renderer.setAnimationLoop(() => { const d = clock.getDelta(); if (mixer) mixer.update(d); if (spin) holder.rotation.y += d * 0.8; testMove(clock.elapsedTime); ctl.update(); renderer.render(scene, cam); });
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
    anims: JSON.stringify(clips.map((c) => c.name)), games: JSON.stringify([...document.querySelectorAll('[data-g]:checked')].map((x) => x.dataset.g)),
    rig: JSON.stringify(man), eyes: JSON.stringify(eyes), eye_size: $('eSize').value, lid, face: JSON.stringify(faceCfg()) };
  document.querySelectorAll('[data-a]').forEach((s) => { d[s.dataset.a] = s.value; });
  if (rig) { if (!own) paintParts(rig, false); testMove(0, true); d.thumb = thumb(); if (!own) paintParts(rig, $('rColor').checked); }
  const j = await post(d); b.disabled = false; b.textContent = '💾 Save';
  if (j.error) return alert(j.error); location.reload();
});
$('fDel').addEventListener('click', async () => { if (!confirm('Delete this character?')) return; const j = await post({ do: 'del', id: C.id }); if (j.error) return alert(j.error); location.href = 'characters.php'; });
</script>
<?php endif; ?>
<?php page_end();
