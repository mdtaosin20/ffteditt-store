// 🦴 Rig Studio — the app screens: 1 Import · 2 Bones · 3 Face · 4 Pose & test (+ save / send to the panel)
import { THREE, H0, BONES, MIRROR, NICE, NICE_RBX, RIGS, MOVES, parseFile, bake, prepare, autoJoints, buildRig, applyPose, moveClip, clipFromData, retarget, testFace, putFace, removeFace, autoFace, skinColour, colourAt, exportGlb } from './core.js';

const VERSION = '1.0';
const $ = (s, r = document) => r.querySelector(s);
const app = $('#app');
const esc = (s) => String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
let toastT = 0;
const toast = (t, ms = 2400) => { const e = $('#toast'); e.textContent = t; e.classList.add('show'); clearTimeout(toastT); toastT = setTimeout(() => e.classList.remove('show'), ms); };
const busy = (t) => { let b = $('.busy'); if (!t) { b && b.remove(); return; } if (!b) { b = document.createElement('div'); b.className = 'busy'; b.innerHTML = '<i></i><span></span>'; document.body.appendChild(b); } b.querySelector('span').textContent = t; };
const tick = () => new Promise((r) => setTimeout(r, 30));

/* ---------- storage (IndexedDB: survives closing the app) ---------- */
const DB = (() => {
  let db = null;
  const open = () => db ? Promise.resolve(db) : new Promise((ok, no) => { const r = indexedDB.open('rigstudio', 1); r.onupgradeneeded = () => r.result.createObjectStore('chars', { keyPath: 'id' }); r.onsuccess = () => { db = r.result; ok(db); }; r.onerror = () => no(r.error); });
  const tx = (mode, f) => open().then((d) => new Promise((ok, no) => { const t = d.transaction('chars', mode), s = t.objectStore('chars'), r = f(s); t.oncomplete = () => ok(r && r.result); t.onerror = () => no(t.error); }));
  return { all: () => tx('readonly', (s) => s.getAll()), get: (id) => tx('readonly', (s) => s.get(id)), put: (c) => tx('readwrite', (s) => s.put(c)), del: (id) => tx('readwrite', (s) => s.delete(id)) };
})();
const setting = (k, v) => { try { if (v === undefined) return localStorage.getItem('rs_' + k) || ''; localStorage.setItem('rs_' + k, v); } catch (e) { return ''; } return v; };

/* ---------- 3D view (one renderer, moved into the screen that needs it) ---------- */
const R = new THREE.WebGLRenderer({ antialias: true, alpha: true, preserveDrawingBuffer: true });
R.setPixelRatio(Math.min(2, window.devicePixelRatio || 1)); R.outputColorSpace = THREE.SRGBColorSpace;
const scene = new THREE.Scene();
scene.add(new THREE.HemisphereLight('#ffffff', '#3a4466', 2.3));
const sun = new THREE.DirectionalLight('#ffffff', 1.5); sun.position.set(1.5, 3, 4); scene.add(sun);
const back = new THREE.DirectionalLight('#9fb4ff', 0.6); back.position.set(-2, 2, -3); scene.add(back);
const floor = new THREE.Mesh(new THREE.CircleGeometry(0.75, 48), new THREE.MeshBasicMaterial({ color: '#000', transparent: true, opacity: 0.22 })); floor.rotation.x = -Math.PI / 2; floor.position.y = 0.001; scene.add(floor);
const cam = new THREE.PerspectiveCamera(30, 1, 0.01, 60);
const camS = { yaw: 0, pitch: 0.06, dist: 4.4, ty: 0.9 };
const placeCam = () => { const { yaw, pitch, dist, ty } = camS; cam.position.set(Math.sin(yaw) * Math.cos(pitch) * dist, ty + Math.sin(pitch) * dist, Math.cos(yaw) * Math.cos(pitch) * dist); cam.lookAt(0, ty, 0); };
let view = null, ov = null, ovg = null, vw = 1, vh = 1;
const ro = new ResizeObserver(() => fit());
function attach(el) {
  view = el; el.prepend(R.domElement);
  ov = document.createElement('canvas'); ov.className = 'ov'; el.appendChild(ov); ovg = ov.getContext('2d');
  ro.disconnect(); ro.observe(el); fit();
}
function fit() { if (!view) return; vw = view.clientWidth || 1; vh = view.clientHeight || 1; R.setSize(vw, vh, false); cam.aspect = vw / vh; cam.updateProjectionMatrix(); const d = Math.min(2, devicePixelRatio || 1); ov.width = vw * d; ov.height = vh * d; ovg.setTransform(d, 0, 0, d, 0, 0); }
const toScreen = (v) => { const p = v.clone().project(cam); return [(p.x + 1) / 2 * vw, (1 - p.y) / 2 * vh, p.z]; };
const rayAt = (x, y) => { const r = new THREE.Raycaster(); r.setFromCamera(new THREE.Vector2(x / vw * 2 - 1, -(y / vh) * 2 + 1), cam); return r; };
const onPlane = (x, y, point) => { const n = cam.getWorldDirection(new THREE.Vector3()), pl = new THREE.Plane().setFromNormalAndCoplanarPoint(n, point), out = new THREE.Vector3(); return rayAt(x, y).ray.intersectPlane(pl, out) ? out : null; };

/* ---------- state ---------- */
let C = null;            // the open character (saved record)
let prepInfo = {};       // what prepare() found: own bones? arms brought down?
let parts = null, srcCache = new Map(), rig = null, shown = null, playing = null, playT = 0, mixer = null, selected = 'LeftForeArm', selB = '', faceKind = 'normal', mirror = true, picking = false;
let loopOn = false, last = 0;
const STEP_NAMES = { 2: 'Bones', 3: 'Face', 4: 'Pose & test' };

function loop(t) {
  if (!loopOn) return;
  const dt = Math.min(0.05, (t - last) / 1000 || 0); last = t;
  if (rig && playing) {
    playT += dt;
    if (playing.mixer) playing.mixer.update(dt);
    else applyPose(rig, MOVES[playing.name].f(playT % MOVES[playing.name].len), {});
  }
  placeCam(); R.render(scene, cam); drawOverlay();
  requestAnimationFrame(loop);
}
const startLoop = () => { if (!loopOn) { loopOn = true; last = performance.now(); requestAnimationFrame(loop); } };
const stopLoop = () => { loopOn = false; };

function show(obj) { if (shown) scene.remove(shown); shown = obj; if (obj) scene.add(obj); }

/* =========================== 1 · IMPORT (the list) =========================== */
async function home() {
  stopLoop(); show(null); rig = null; C = null; playing = null;
  const list = (await DB.all()).sort((a, b) => b.updated - a.updated);
  app.innerHTML = `<div class="top"><b>🦴 Rig Studio</b><span class="st">My characters</span><button class="ic" id="set" title="Settings">⚙️</button></div>
    <label class="drop"><input type="file" id="file" accept=".glb,.gltf,.fbx,.obj" hidden><b>➕ Import a 3D character</b><small>.glb · .gltf · .fbx · .obj (one file, textures inside)</small></label>
    <div class="list">${list.map((c) => { const st = !c.joints ? ['w', 'Bones?'] : !c.face ? ['w', 'Face?'] : ['', '✓ Ready'];
      return `<button class="card" data-id="${c.id}"><img src="${c.thumb || ''}" alt=""><div><b>${esc(c.name)}</b><small>${c.joints ? '21 bones' : 'bones not checked yet'}${c.face ? ' · face set' : ''} · ${c.mode === 'smooth' ? 'Smooth skin' : 'Roblox style'}${c.moves && c.moves.length ? ' · ' + c.moves.length + ' Mixamo move(s)' : ''}</small></div><span class="tag ${st[0]}">${st[1]}</span></button>`; }).join('') || '<p class="empty">No characters yet — import one above.</p>'}</div>
    <p class="note">Tap a character to open it. Hold it to rename or delete.</p><div class="pad"></div>`;
  $('#set').onclick = settings;
  $('#file').onchange = async (e) => { const f = e.target.files[0]; if (f) await importFile(f); };
  app.querySelectorAll('.card').forEach((b) => {
    let hold = 0, held = false;
    b.addEventListener('pointerdown', () => { held = false; hold = setTimeout(() => { held = true; manage(b.dataset.id); }, 600); });
    ['pointerup', 'pointerleave', 'pointercancel'].forEach((ev) => b.addEventListener(ev, () => clearTimeout(hold)));
    b.addEventListener('click', () => { if (!held) open(b.dataset.id); });
    b.addEventListener('contextmenu', (e) => { e.preventDefault(); });
  });
}
async function importFile(f) {
  busy('Reading ' + f.name + '…'); await tick();
  try {
    const buf = await f.arrayBuffer();
    const src = await parseFile(buf, f.name); bake(src.scene, 0);   // check it opens
    const c = { id: 'c' + Date.now().toString(36) + Math.random().toString(36).slice(2, 6), name: f.name.replace(/\.[^.]+$/, '').slice(0, 40) || 'Character', ext: f.name.split('.').pop().toLowerCase(), file: buf, rot: 0, joints: null, mode: 'roblox', face: null, skin: '', moves: [], thumb: '', step: 2, updated: Date.now() };
    await DB.put(c); busy(); open(c.id);
  } catch (e) { busy(); toast('⚠️ ' + (e.message || e), 5000); }
}
async function manage(id) {
  const c = await DB.get(id); if (!c) return;
  sheet(`<h3>${esc(c.name)}</h3><label class="fld"><span>Name</span><input id="nm" value="${esc(c.name)}" maxlength="40"></label>
    <div class="btns" style="padding:0"><button class="btn y" id="ok">Save name</button><button class="btn r" id="del">🗑 Delete</button></div>`, (s) => {
    $('#ok', s).onclick = async () => { c.name = $('#nm', s).value.trim() || c.name; c.updated = Date.now(); await DB.put(c); s.remove(); home(); };
    $('#del', s).onclick = async () => { if (!$('#del', s).dataset.sure) { $('#del', s).dataset.sure = 1; $('#del', s).textContent = 'Tap again to delete'; return; } await DB.del(id); s.remove(); home(); };
  });
}
function sheet(html, init) {
  const s = document.createElement('div'); s.className = 'sheet'; s.innerHTML = `<div>${html}</div>`; document.body.appendChild(s);
  s.addEventListener('click', (e) => { if (e.target === s) s.remove(); }); init && init(s); return s;
}
function settings() {
  sheet(`<h3>⚙️ Settings</h3>
    <label class="fld"><span>Your panel's address</span><input id="url" placeholder="https://ffteditt.store" value="${esc(setting('url') || 'https://ffteditt.store')}"></label>
    <label class="fld"><span>Rig Studio key (Admin panel → Characters → 🦴 Rig Studio key)</span><input id="key" type="password" autocomplete="off" value="${esc(setting('key'))}"></label>
    <div class="btns" style="padding:0"><button class="btn" id="test">🔌 Test</button><button class="btn y" id="save">Save</button></div>
    <p class="note" style="padding:10px 0 0">The key lets this app put characters into your panel. Keep it secret (don't show it in screenshots). Rig Studio ${VERSION}</p>`, (s) => {
    const save = () => { setting('url', $('#url', s).value.trim().replace(/\/+$/, '')); setting('key', $('#key', s).value.trim()); };
    $('#save', s).onclick = () => { save(); s.remove(); toast('✅ Saved'); };
    $('#test', s).onclick = async () => { save(); try { const j = await panel({ do: 'ping' }); toast(j.ok ? '✅ Connected to the panel' : '⚠️ ' + (j.error || 'No answer'), 4000); } catch (e) { toast('⚠️ ' + e.message, 5000); } };
  });
}
async function panel(fields, blob) {
  const url = setting('url'), key = setting('key'); if (!url || !key) throw new Error('Set the panel address and the key in ⚙️ Settings first');
  const f = new FormData(); f.append('key', key); for (const k in fields) f.append(k, fields[k]); if (blob) f.append('blob', blob, 'part');
  const r = await fetch(url + '/api/rigup.php', { method: 'POST', body: f });
  return r.json().catch(() => ({ error: 'The panel did not answer (' + r.status + ')' }));
}

/* =========================== editor (steps 2–4) =========================== */
async function open(id) {
  C = await DB.get(id); if (!C) return home();
  busy('Opening ' + C.name + '…'); await tick();
  try {
    let src = srcCache.get(C.id); if (!src) { src = await parseFile(C.file, C.name + '.' + C.ext); srcCache.set(C.id, src); }
    const pr = prepare(src, C.rot || 0); parts = pr.parts; prepInfo = pr;
    if (!C.joints || C.prepV !== 3) { C.joints = pr.joints; if (pr.ownSkin) C.mode = 'own'; C.type = pr.kind || C.type || 'r15'; C.prepV = 3; C.step = 2; C.face = null; C.pose = {}; await save(); }   // (characters opened by an older version: find the joints again)
    if (!RIGS[C.type]) C.type = 'r15';
    if (C.mode === 'own' && !pr.ownSkin) C.mode = 'smooth';
  } catch (e) { busy(); toast('⚠️ ' + (e.message || e), 5000); return home(); }
  busy();
  step(C.step || 2);
}
async function save(thumb) {
  C.updated = Date.now();
  if (thumb && rig) { C.thumb = shot(160); }
  await DB.put(C);
}
function shot(px) {   // a small picture of the character from the front
  const keep = { ...camS }; Object.assign(camS, { yaw: 0.35, pitch: 0.08, dist: 4.2, ty: 0.9 });
  const w = R.domElement.width, h = R.domElement.height; R.setSize(px, px, false); cam.aspect = 1; cam.updateProjectionMatrix(); placeCam(); floor.visible = false; R.render(scene, cam);
  const url = R.domElement.toDataURL('image/jpeg', 0.85); floor.visible = true; Object.assign(camS, keep); fit(); return url;
}
function head(n) {
  return `<div class="top"><button class="ic" id="back" title="Back">‹</button><b>${esc(C.name)}</b><span class="st">Step ${n} of 4 · ${STEP_NAMES[n]}</span></div>
    <div class="steps">${[1, 2, 3, 4].map((i) => `<i class="${i <= n ? 'on' : ''}"></i>`).join('')}</div>`;
}
function rebuild() {
  rig = buildRig(parts, C.joints, C.mode || 'roblox', C.type || 'r15');
  show(rig.root);
}
async function step(n) {
  playing = null; picking = false; C.step = n; await save();
  if (n === 2) return stepBones();
  if (n === 3) return stepFace();
  return stepPose();
}

/* ---------- 2 · BONES ---------- */
let bakedView = null;
function stepBones() {
  rig = null;
  const g = new THREE.Group(); for (const p of parts) { const mats = (Array.isArray(p.mats) ? p.mats : [p.mats]).map((m) => { const c = m.clone(); c.transparent = true; c.opacity = 0.55; c.depthWrite = false; return c; }); g.add(new THREE.Mesh(p.g, Array.isArray(p.mats) ? mats : mats[0])); }
  bakedView = g; show(g);
  Object.assign(camS, { yaw: 0, pitch: 0.06, dist: 4.4, ty: 0.9 });
  app.innerHTML = head(2) + `<div class="view" id="v"><span class="lbl">${prepInfo.kind ? (prepInfo.kind === 'r6' ? '🟥 Roblox R6 parts found' : '🟦 Roblox R15 parts found') : prepInfo.own ? '🦴 Its own bones were found and used' : '🤖 Found by itself'}${prepInfo.turned ? ' · turned to face you' : ''}${prepInfo.lowered ? ' · arms brought down' : ''} — drag a dot to fix it</span></div>
    <div class="seg" id="views"><button data-y="0" class="on">Front</button><button data-y="90">Side</button><button data-y="180">Back</button><button data-y="turn">↻ Turn model</button></div>
    <div class="seg" id="rtype">${['r15', 'r6', 'full'].map((t) => `<button data-t="${t}" class="${C.type === t ? 'on' : ''}">${{ r15: '🟦 R15', r6: '🟥 R6', full: '🦴 Full 21' }[t]}</button>`).join('')}</div>
    <p class="note" id="rnote"></p>
    <div class="chips" id="chips"></div>
    <label class="chk"><input type="checkbox" id="mir" ${mirror ? 'checked' : ''}> 🪞 Mirror: moving a left joint moves the right one too</label>
    <div class="seg" id="mode">${prepInfo.ownSkin ? `<button data-m="own" class="${C.mode === 'own' ? 'on' : ''}">🦴 Its own skin</button>` : ''}<button data-m="roblox" class="${C.mode === 'roblox' || !C.mode ? 'on' : ''}">🧱 Roblox style</button><button data-m="smooth" class="${C.mode === 'smooth' ? 'on' : ''}">🫧 Smooth skin</button></div>
    <p class="note">${prepInfo.ownSkin ? '🦴 uses the bends the character came with (best when it already had bones). ' : ''}🧱 every part turns like a block at its joint (best for blocky characters). 🫧 soft bends at elbows and knees (best for round characters).</p>
    <div class="btns"><button class="btn" id="auto">🤖 Auto again</button><button class="btn y" id="next">Next ➜</button></div><div class="pad"></div>`;
  attach($('#v')); startLoop(); wireView('bones');
  $('#back').onclick = () => home();
  $('#views').onclick = async (e) => {
    const b = e.target.closest('button'); if (!b) return;
    if (b.dataset.y === 'turn') { C.rot = ((C.rot || 0) + 90) % 360; busy('Turning…'); await tick(); const src = srcCache.get(C.id); const pr = prepare(src, C.rot); parts = pr.parts; prepInfo = pr; C.joints = pr.joints; busy(); await save(); stepBones(); toast('↻ Turned 90° — the face should look at you in Front'); return; }
    camS.yaw = +b.dataset.y * Math.PI / 180; $('#views').querySelectorAll('button').forEach((x) => x.classList.toggle('on', x === b));
  };
  const chips = () => {
    const T = RIGS[C.type]; if (!T.bones.some((x) => x[2] === selected)) selected = T.bones[3] ? T.bones[3][2] : 'Neck';
    $('#chips').innerHTML = T.bones.map(([n, , j]) => `<button data-b="${j}" class="${j === selected ? 'on' : ''}">${C.type === 'full' ? NICE[j] : NICE_RBX[n] || n}</button>`).join('');
    $('#rnote').textContent = { r15: '🟦 R15 — Roblox\'s 15 parts: arms bend at the elbow, legs at the knee, hands and feet turn. Best for videos.', r6: '🟥 R6 — classic Roblox: 6 parts (head, torso, 2 arms, 2 legs). Arms and legs swing straight, no elbows or knees.', full: '🦴 Full 21 — the Mixamo skeleton (neck, chest, shoulders and toes too). For Mixamo moves and other apps.' }[C.type];
  };
  chips();
  $('#rtype').onclick = async (e) => { const b = e.target.closest('button'); if (!b) return; C.type = b.dataset.t; C.pose = {}; $('#rtype').querySelectorAll('button').forEach((x) => x.classList.toggle('on', x === b)); chips(); await save(); };
  $('#chips').onclick = (e) => { const b = e.target.closest('button'); if (!b) return; selected = b.dataset.b; $('#chips').querySelectorAll('button').forEach((x) => x.classList.toggle('on', x === b)); };
  $('#mir').onchange = (e) => { mirror = e.target.checked; };
  $('#mode').onclick = async (e) => { const b = e.target.closest('button'); if (!b) return; C.mode = b.dataset.m; $('#mode').querySelectorAll('button').forEach((x) => x.classList.toggle('on', x === b)); await save(); };
  $('#auto').onclick = async () => { busy('Finding the joints…'); await tick(); const pr = prepare(srcCache.get(C.id), C.rot || 0); parts = pr.parts; prepInfo = pr; C.joints = pr.joints; busy(); await save(); stepBones(); toast('🤖 Joints placed again'); };
  $('#next').onclick = async () => { busy('Building the skeleton…'); await tick(); rebuild(); busy(); if (!C.face) { C.face = autoFace(C.joints); C.skin = ''; } step(3); };
}

/* ---------- 3 · FACE ---------- */
let faceZ = 0;
function stepFace() {
  if (!rig) rebuild();
  applyPose(rig, {}, {});
  Object.assign(camS, { yaw: 0, pitch: 0.02, dist: 2.0, ty: C.face.y });
  app.innerHTML = head(3) + `<div class="view" id="v"><span class="lbl">Drag the box onto the face · corners = size · drag the eyes and the mouth</span></div>
    <label class="chk"><input type="checkbox" id="fon" ${C.face.on ? 'checked' : ''}> 😀 Put the game's changing faces on this character</label>
    <div class="tests f6" id="ex">${['normal', 'kick', 'surprise', 'happy', 'shock', 'sad'].map((k, i) => `<button data-k="${k}" class="${k === faceKind ? 'on' : ''}">${['😐', '😤', '😮', '😄', '😱', '😢'][i]}</button>`).join('')}</div>
    <div class="sl"><label><span>Face size</span><b id="fsv"></b></label><input type="range" id="fs" min="0.4" max="1.8" step="0.01" value="1"></div>
    <label class="chk"><input type="checkbox" id="cov" ${C.face.cover !== false ? 'checked' : ''}> Hide the model's own face (skin layer)</label>
    <div class="row2">Skin colour <input type="color" id="skin"><button class="btn" id="pick" style="flex:none;padding:8px 10px">💧 Tap the head</button><button class="btn" id="sauto" style="flex:none;padding:8px 10px">↺ Auto</button></div>
    <div class="btns"><button class="btn" id="prev">↩ Bones</button><button class="btn" id="fauto">🤖 Auto box</button><button class="btn y" id="next">Next ➜</button></div><div class="pad"></div>`;
  attach($('#v')); startLoop();
  const base = { w: C.face.w, h: C.face.h };
  const redo = () => {
    applyPose(rig, {}, {});
    if (!C.skin) C.skinAuto = skinColour(rig, C.face);
    $('#skin').value = C.skin || C.skinAuto || '#e9c27b';
    putFace(rig, C.face, testFace(faceKind), C.skin || C.skinAuto);
    const r = rayAt(0, 0); r.set(new THREE.Vector3(C.face.x, C.face.y, 5), new THREE.Vector3(0, 0, -1)); const h = r.intersectObjects(rig.meshes, false)[0]; faceZ = h ? h.point.z : 0.1;
  };
  redo();
  const fs = $('#fs'), fsv = $('#fsv'); fsv.textContent = '×1.00';
  fs.oninput = () => { const k = +fs.value; C.face.w = base.w * k; C.face.h = base.h * k; fsv.textContent = '×' + k.toFixed(2); };
  fs.onchange = async () => { redo(); await save(); };
  $('#fon').onchange = async (e) => { C.face.on = e.target.checked; redo(); await save(); };
  $('#cov').onchange = async (e) => { C.face.cover = e.target.checked; redo(); await save(); };
  $('#ex').onclick = (e) => { const b = e.target.closest('button'); if (!b) return; faceKind = b.dataset.k; $('#ex').querySelectorAll('button').forEach((x) => x.classList.toggle('on', x === b)); redo(); };
  $('#skin').oninput = (e) => { C.skin = e.target.value; };
  $('#skin').onchange = async () => { redo(); await save(); };
  $('#sauto').onclick = async () => { C.skin = ''; redo(); await save(); toast('↺ Skin colour taken from the head'); };
  $('#pick').onclick = () => { picking = true; toast('💧 Tap the head where its colour is right (not on the face)'); };
  $('#fauto').onclick = async () => { C.face = autoFace(C.joints); base.w = C.face.w; base.h = C.face.h; fs.value = 1; fsv.textContent = '×1.00'; camS.ty = C.face.y; redo(); await save(); };
  $('#prev').onclick = () => step(2);
  $('#next').onclick = async () => { await save(true); step(4); };
  $('#back').onclick = async () => { await save(true); home(); };
  wireView('face', redo);
}

/* ---------- 4 · POSE & TEST ---------- */
function stepPose() {
  if (!rig) rebuild();
  C.pose = C.pose || {};
  applyPose(rig, {}, C.pose);
  putFace(rig, C.face, testFace(faceKind), C.skin || C.skinAuto);
  Object.assign(camS, { yaw: 0.5, pitch: 0.12, dist: 4.4, ty: 0.9 });
  const moves = C.moves || [];
  app.innerHTML = head(4) + `<div class="view" id="v"><span class="lbl">Tap a joint, then drag it (or the sliders) to bend · drag elsewhere to turn · pinch to zoom</span></div>
    <div class="chips" id="sel"><b style="font-size:13px;align-self:center">${RIGS[C.type].label} · Joint:</b> <button class="on" id="selb"></button></div>
    <div class="sl"><label><span>Bend (forward / back)</span><b id="v0"></b></label><input type="range" id="r0" min="-180" max="180" step="1"></div>
    <div class="sl"><label><span>Side (out / in)</span><b id="v2"></b></label><input type="range" id="r2" min="-180" max="180" step="1"></div>
    <div class="sl"><label><span>Twist</span><b id="v1"></b></label><input type="range" id="r1" min="-180" max="180" step="1"></div>
    <div class="tests" id="tests">${['kick', 'jump', 'wave', 'run', 'dance'].map((k, i) => `<button data-m="${k}">${['🦵', '🦘', '👋', '🏃', '💃'][i]}<small>${MOVES[k].label}</small></button>`).join('')}</div>
    <div class="moves" id="mv">${moves.map((m, i) => `<div><span>🎬 ${esc(m.name)}</span><button data-p="${i}">▶</button><button data-x="${i}">✖</button></div>`).join('')}</div>
    <div class="btns"><label class="btn"><input type="file" id="mix" accept=".fbx,.glb,.gltf" hidden>🎬 + Mixamo move</label><button class="btn" id="stand">↺ Stand</button></div>
    <div class="btns"><button class="btn g" id="dl">💾 Save .glb</button><button class="btn b" id="up">⬆ Send to panel</button></div>
    <div class="btns"><button class="btn" id="prev">↩ Face</button></div>
    <p class="note">The bends here are only to test. The games move the character themselves (kick, jump, cheer…). Saved inside the .glb: the 21 bones, the skin, the face spot, the 5 test moves and your Mixamo moves.</p><div class="pad"></div>`;
  attach($('#v')); startLoop();
  if (!rig.bones[selB]) selB = (rig.list.find((x) => /ForeArm|LowerArm/.test(x[0])) || rig.list.find((x) => /Arm/.test(x[0])) || rig.list[0])[0];
  const sliders = () => { const r = C.pose[selB] || [0, 0, 0]; for (const i of [0, 1, 2]) { $('#r' + i).value = Math.round(r[i] * 180 / Math.PI); $('#v' + i).textContent = Math.round(r[i] * 180 / Math.PI) + '°'; } $('#selb').textContent = boneLabel(selB); };
  sliders();
  for (const i of [0, 1, 2]) $('#r' + i).oninput = (e) => { stopPlay(); const r = (C.pose[selB] ||= [0, 0, 0]); r[i] = +e.target.value * Math.PI / 180; $('#v' + i).textContent = e.target.value + '°'; applyPose(rig, {}, C.pose); };
  for (const i of [0, 1, 2]) $('#r' + i).onchange = () => save();
  $('#tests').onclick = (e) => { const b = e.target.closest('button'); if (!b) return; const on = playing && playing.name === b.dataset.m; stopPlay(); if (!on) { playing = { name: b.dataset.m }; playT = 0; b.classList.add('on'); } };
  $('#mv').onclick = async (e) => {
    const p = e.target.closest('[data-p]'), x = e.target.closest('[data-x]');
    if (p) { stopPlay(); const d = C.moves[+p.dataset.p], m = new THREE.AnimationMixer(rig.root); m.clipAction(clipFromData(d, rig)).play(); playing = { mixer: m, name: d.name }; playT = 0; }
    if (x) { C.moves.splice(+x.dataset.x, 1); await save(); stepPose(); }
  };
  $('#mix').onchange = async (e) => {
    const f = e.target.files[0]; if (!f) return; busy('Copying the move onto your character…'); await tick();
    try {
      const src = await parseFile(await f.arrayBuffer(), f.name);
      if (!src.clips.length) throw new Error('This file has no animation. On Mixamo: pick a move → Download → Format FBX, Skin: Without Skin.');
      const add = async (i) => {
        busy('Copying the move onto your character…'); await tick();
        try { const d = retarget(src, rig, i); if (d.name === 'Mixamo move' || !d.name) d.name = f.name.replace(/\.[^.]+$/, '').slice(0, 30); (C.moves ||= []).push(d); await save(); busy(); stepPose(); toast('🎬 Added: ' + d.name); }
        catch (err) { busy(); toast('⚠️ ' + (err.message || err), 6000); }
      };
      busy();
      if (src.clips.length === 1) return add(0);
      sheet('<h3>🎬 Which move?</h3>' + src.clips.map((c, i) => `<button class="btn" style="width:100%;margin:4px 0" data-i="${i}">${esc(c.name || 'Move ' + (i + 1))} · ${c.duration.toFixed(1)} s</button>`).join(''), (sh) => {
        sh.querySelectorAll('[data-i]').forEach((b) => { b.onclick = () => { sh.remove(); add(+b.dataset.i); }; });
      });
    } catch (err) { busy(); toast('⚠️ ' + (err.message || err), 6000); }
  };
  $('#stand').onclick = async () => { stopPlay(); C.pose = {}; applyPose(rig, {}, C.pose); sliders(); await save(); };
  $('#dl').onclick = () => finish('save');
  $('#up').onclick = () => finish('send');
  $('#prev').onclick = () => { stopPlay(); step(3); };
  $('#back').onclick = async () => { stopPlay(); await save(true); home(); };
  wireView('pose', null, sliders);
}
function stopPlay() {
  if (playing && playing.mixer) playing.mixer.stopAllAction();
  playing = null; document.querySelectorAll('#tests button').forEach((b) => b.classList.remove('on'));
  if (rig) applyPose(rig, {}, C.pose || {});
}
async function finish(how) {
  stopPlay(); busy('Making the .glb…'); await tick();
  let bytes;
  try {
    const clips = ['kick', 'jump', 'wave', 'run', 'dance'].map(moveClip).concat(C.moves || []);
    bytes = await exportGlb(rig, { mode: C.mode, face: C.face, skin: C.skin || C.skinAuto || '' }, clips);   // (the rig type travels in rig.type)
  } catch (e) { busy(); toast('⚠️ ' + (e.message || e), 6000); return; }
  finally { applyPose(rig, {}, C.pose || {}); putFace(rig, C.face, testFace(faceKind), C.skin || C.skinAuto); }
  const name = (C.name || 'character').replace(/[^\w\- ]+/g, '').trim() + '.glb';
  if (how === 'save') {
    busy();
    if (window.AndroidBridge && AndroidBridge.saveFile) {   // the APK saves it into Downloads
      let s = ''; for (let i = 0; i < bytes.length; i += 0x8000) s += String.fromCharCode.apply(null, bytes.subarray(i, i + 0x8000));
      AndroidBridge.saveFile(name, btoa(s)); toast('💾 Saved to Downloads: ' + name, 4000); return;
    }
    const a = document.createElement('a'); a.href = URL.createObjectURL(new Blob([bytes], { type: 'model/gltf-binary' })); a.download = name; document.body.appendChild(a); a.click(); setTimeout(() => { URL.revokeObjectURL(a.href); a.remove(); }, 4000);
    toast('💾 ' + name + ' (' + (bytes.length / 1048576).toFixed(1) + ' MB)', 4000); return;
  }
  // ⬆ send to the panel in small pieces
  try {
    const b = await panel({ do: 'begin', name, size: String(bytes.length), cid: C.panelId || '' }); if (b.error) throw new Error(b.error);
    const PART = 1.5 * 1048576; let off = 0;
    while (off < bytes.length) {
      busy('⬆ Sending to the panel… ' + Math.round(off / bytes.length * 100) + '%');
      const r = await panel({ do: 'part', id: b.id, off: String(off) }, new Blob([bytes.subarray(off, off + PART)]));
      if (r.error) { if (r.have !== undefined) { off = r.have; continue; } throw new Error(r.error); }
      off = r.have; if (r.done) { busy(); toast('✅ In the panel: Admin → Characters → ' + (r.name || name), 5000); C.panelId = r.cid; await save(); return; }
    }
  } catch (e) { busy(); toast('⚠️ ' + (e.message || e), 6000); }
}

/* ---------- touch / mouse on the 3D view ---------- */
const boneLabel = (n) => C.type === 'full' ? NICE[n] || n : NICE_RBX[n] || n;
/** the dots on the view: in Bones = the joints of the chosen rig type (by our joint names), in Pose = the rig's own bones */
function dots() {
  if (mode === 'pose' && rig) return rig.list.map(([n, p]) => ({ k: n, pk: p, pos: rig.bones[n].getWorldPosition(new THREE.Vector3()), bend: /ForeArm|LowerArm|LowerLeg|^(Left|Right)Leg$/.test(n), on: n === selB }));
  const T = RIGS[C.type || 'r15'], jOf = Object.fromEntries(T.bones.map(([n, , j]) => [n, j]));
  return T.bones.map(([n, p, j]) => ({ k: j, pk: p ? jOf[p] : null, pos: new THREE.Vector3(...C.joints[j]), bend: /ForeArm|^(Left|Right)Leg$/.test(j), on: j === selected }));
}
function faceRect() {   // the face box on screen
  const f = C.face, a = toScreen(new THREE.Vector3(f.x - f.w / 2, f.y + f.h / 2, faceZ)), b = toScreen(new THREE.Vector3(f.x + f.w / 2, f.y - f.h / 2, faceZ));
  return { x0: a[0], y0: a[1], x1: b[0], y1: b[1] };
}
let mode = 'bones';
function wireView(m, onFaceDone, onSelect) {
  mode = m;
  const el = view, pts = new Map(); let drag = null, pinch0 = 0, dist0 = 0;
  const pos = (e) => { const r = el.getBoundingClientRect(); return [e.clientX - r.left, e.clientY - r.top]; };
  el.onpointerdown = (e) => {
    el.setPointerCapture(e.pointerId); const [x, y] = pos(e); pts.set(e.pointerId, [x, y]);
    if (pts.size === 2) { const [a, b] = [...pts.values()]; pinch0 = Math.hypot(a[0] - b[0], a[1] - b[1]); dist0 = camS.dist; drag = null; return; }
    if (picking && rig) {   // 💧 colour from the tapped spot
      const h = rayAt(x, y).intersectObjects(rig.meshes, false)[0]; picking = false;
      if (h) { C.skin = '#' + colourAt(h).getHexString(); onFaceDone && onFaceDone(); save(); toast('💧 Skin colour taken'); }
      return;
    }
    if (m === 'face' && C.face) {
      const r = faceRect(), f = C.face, near = (px, py) => Math.hypot(px - x, py - y) < 26;
      const eye = (i) => [r.x0 + (0.5 + f.eyes[i][0]) * (r.x1 - r.x0), r.y0 + f.eyes[i][1] * (r.y1 - r.y0)], mouth = [r.x0 + (0.5 + f.mouth[0]) * (r.x1 - r.x0), r.y0 + f.mouth[1] * (r.y1 - r.y0)];
      if (near(...eye(0))) drag = { k: 'eye', i: 0 }; else if (near(...eye(1))) drag = { k: 'eye', i: 1 }; else if (near(...mouth)) drag = { k: 'mouth' };
      else if ([[r.x0, r.y0], [r.x1, r.y0], [r.x0, r.y1], [r.x1, r.y1]].some((c) => near(...c))) drag = { k: 'size' };
      else if (x > r.x0 && x < r.x1 && y > r.y0 && y < r.y1) drag = { k: 'move', at: onPlane(x, y, new THREE.Vector3(f.x, f.y, faceZ)), fx: f.x, fy: f.y };
      else drag = { k: 'orbit', x, y, yaw: camS.yaw, pitch: camS.pitch };
      return;
    }
    // the nearest joint dot
    let best = null, bd = 28;
    for (const d0 of dots()) { const s = toScreen(d0.pos), d = Math.hypot(s[0] - x, s[1] - y); if (d < bd) { bd = d; best = d0.k; } }
    if (best) {
      if (m === 'bones') { selected = best; document.querySelectorAll('#chips button').forEach((b) => b.classList.toggle('on', b.dataset.b === best)); } else selB = best;
      onSelect && onSelect();
      drag = m === 'bones' ? { k: 'joint', n: best } : { k: 'bend', n: best, x, y, r: (C.pose[best] || [0, 0, 0]).slice() };
      if (m === 'pose') stopPlay();
    } else drag = { k: 'orbit', x, y, yaw: camS.yaw, pitch: camS.pitch };
  };
  el.onpointermove = (e) => {
    if (!pts.has(e.pointerId)) return; const [x, y] = pos(e); pts.set(e.pointerId, [x, y]);
    if (pts.size === 2) { const [a, b] = [...pts.values()], d = Math.hypot(a[0] - b[0], a[1] - b[1]); camS.dist = THREE.MathUtils.clamp(dist0 * pinch0 / Math.max(10, d), 0.8, 9); return; }
    if (!drag) return;
    if (drag.k === 'orbit') { camS.yaw = drag.yaw - (x - drag.x) * 0.01; camS.pitch = THREE.MathUtils.clamp(drag.pitch + (y - drag.y) * 0.006, -0.6, 1.2); }
    if (drag.k === 'joint') {
      const p = onPlane(x, y, new THREE.Vector3(...C.joints[drag.n])); if (!p) return;
      C.joints[drag.n] = [p.x, p.y, p.z];
      const mn = MIRROR(drag.n); if (mirror && mn) C.joints[mn] = [-p.x, p.y, p.z];
      if (['Hips', 'Spine', 'Spine1', 'Neck', 'Head'].includes(drag.n)) C.joints[drag.n][0] = mirror ? 0 : p.x;
    }
    if (drag.k === 'bend') {
      const r = (C.pose[drag.n] ||= [0, 0, 0]); r[0] = drag.r[0] + (y - drag.y) * 0.012; r[2] = drag.r[2] + (x - drag.x) * 0.012 * (Math.cos(camS.yaw) >= 0 ? 1 : -1);
      applyPose(rig, {}, C.pose); onSelect && onSelect();
    }
    if (drag.k === 'move') { const p = onPlane(x, y, new THREE.Vector3(drag.fx, drag.fy, faceZ)); if (p && drag.at) { C.face.x = drag.fx + p.x - drag.at.x; C.face.y = drag.fy + p.y - drag.at.y; } }
    if (drag.k === 'size') { const p = onPlane(x, y, new THREE.Vector3(C.face.x, C.face.y, faceZ)); if (p) { C.face.w = Math.max(0.03, Math.abs(p.x - C.face.x) * 2); C.face.h = Math.max(0.03, Math.abs(p.y - C.face.y) * 2); } }
    if (drag.k === 'eye' || drag.k === 'mouth') {
      const r = faceRect(), u = (x - r.x0) / (r.x1 - r.x0) - 0.5, v = (y - r.y0) / (r.y1 - r.y0);
      if (drag.k === 'eye') { C.face.eyes[drag.i] = [THREE.MathUtils.clamp(u, -0.5, 0.5), THREE.MathUtils.clamp(v, 0, 1)]; C.face.eyes[1 - drag.i] = [-C.face.eyes[drag.i][0], C.face.eyes[drag.i][1]]; }
      else C.face.mouth = [THREE.MathUtils.clamp(u, -0.5, 0.5), THREE.MathUtils.clamp(v, 0, 1)];
    }
  };
  const up = (e) => {
    pts.delete(e.pointerId);
    if (drag && ['joint', 'bend', 'move', 'size', 'eye', 'mouth'].includes(drag.k)) { if (['move', 'size'].includes(drag.k) && onFaceDone) onFaceDone(); save(); }
    if (!pts.size) drag = null;
  };
  el.onpointerup = up; el.onpointercancel = up;
  el.onwheel = (e) => { e.preventDefault(); camS.dist = THREE.MathUtils.clamp(camS.dist * (1 + Math.sign(e.deltaY) * 0.08), 0.8, 9); };
}

/* ---------- the dots and lines on top of the 3D view ---------- */
function drawOverlay() {
  if (!ovg) return; ovg.clearRect(0, 0, vw, vh); if (!C) return;
  if (mode === 'face' && C.face) {
    const r = faceRect(), f = C.face; ovg.setLineDash([8, 6]); ovg.lineWidth = 2.5; ovg.strokeStyle = '#ffd43b'; ovg.strokeRect(r.x0, r.y0, r.x1 - r.x0, r.y1 - r.y0); ovg.setLineDash([]);
    ovg.fillStyle = '#ffd43b'; for (const [x, y] of [[r.x0, r.y0], [r.x1, r.y0], [r.x0, r.y1], [r.x1, r.y1]]) ovg.fillRect(x - 7, y - 7, 14, 14);
    const at = (u, v) => [r.x0 + (0.5 + u) * (r.x1 - r.x0), r.y0 + v * (r.y1 - r.y0)];
    ovg.lineWidth = 3; ovg.strokeStyle = '#38bdf8'; for (const e of f.eyes) { const [x, y] = at(...e); ovg.beginPath(); ovg.arc(x, y, 11, 0, 7); ovg.stroke(); }
    const [mx, my] = at(...f.mouth); ovg.strokeStyle = '#ff8fa3'; ovg.beginPath(); ovg.ellipse(mx, my, 22, 9, 0, 0, 7); ovg.stroke();
    return;
  }
  const D = dots(), P = {}; for (const d of D) P[d.k] = toScreen(d.pos);
  ovg.lineCap = 'round'; ovg.lineWidth = 4; ovg.strokeStyle = mode === 'pose' ? 'rgba(255,212,59,.55)' : '#ffd43b';
  for (const d of D) if (d.pk && P[d.pk]) { ovg.beginPath(); ovg.moveTo(P[d.pk][0], P[d.pk][1]); ovg.lineTo(P[d.k][0], P[d.k][1]); ovg.stroke(); }
  for (const d of D) {
    const n = d.k, bend = d.bend, on = d.on, r = on ? 10 : bend ? 8 : 6;
    ovg.beginPath(); ovg.arc(P[n][0], P[n][1], r, 0, 7); ovg.fillStyle = on ? '#ff4d6d' : bend ? '#ff8fa3' : '#fff'; ovg.fill(); ovg.lineWidth = 2.5; ovg.strokeStyle = '#0b1126'; ovg.stroke();
    if (on) { ovg.setLineDash([6, 5]); ovg.strokeStyle = '#ff4d6d'; ovg.lineWidth = 2; ovg.beginPath(); ovg.arc(P[n][0], P[n][1], 20, 0, 7); ovg.stroke(); ovg.setLineDash([]); }
  }
  ovg.lineWidth = 4; ovg.strokeStyle = mode === 'pose' ? 'rgba(255,212,59,.55)' : '#ffd43b';
}

window.addEventListener('error', (e) => toast('⚠️ ' + e.message, 5000));
home();
