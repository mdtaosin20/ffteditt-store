// 🧱 Block characters (Admin → Block Studio): soft rounded block people, R15 (arms and legs bend like rubber at the elbow / knee,
// the body bends at the waist) or R6 (classic: 6 solid parts). Every part has its own colour. Used by the panel and by the games.
// The character faces +z, stands with its feet on y = 0. 1 unit = 1 stud; it is 5.4 units tall.
import * as THREE from 'three';
import { mergeVertices } from '/game/vendor/BufferGeometryUtils.js';

// every part that has its own colour. Arms and legs have two: the top half (sleeve / shorts) and the bottom half (skin / socks).
// L = the character's own left (+x)
export const PARTS = ['head', 'hair', 'body', 'armL', 'armLlow', 'armR', 'armRlow', 'legL', 'legLlow', 'legR', 'legRlow'];
export const PART_NAMES = { head: 'মাথা', hair: 'চুল', body: 'শরীর', armL: 'বাম হাত ↑', armLlow: 'বাম হাত ↓', armR: 'ডান হাত ↑', armRlow: 'ডান হাত ↓',
  legL: 'বাম পা ↑', legLlow: 'বাম পা ↓', legR: 'ডান পা ↑', legRlow: 'ডান পা ↓' };
export const DEFAULT_COLORS = { head: '#f1c27d', hair: '#3b2a1e', body: '#d94848', armL: '#d94848', armLlow: '#f1c27d', armR: '#d94848', armRlow: '#f1c27d',
  legL: '#2f4f8f', legLlow: '#2f4f8f', legR: '#2f4f8f', legRlow: '#2f4f8f' };
export const HAIR = { none: 'নেই', short: 'ছোট', fringe: 'সামনে ঝুলানো', spiky: 'খাড়া', long: 'লম্বা', bun: 'খোঁপা', cap: 'টুপি' };
/** colours saved by the first version (one colour per arm / leg) → two halves */
export function fixColors(c = {}) {
  const o = Object.assign({}, c);
  for (const k of ['armL', 'armR', 'legL', 'legR']) if (o[k] && !o[k + 'low']) o[k + 'low'] = o[k];
  return Object.assign({}, DEFAULT_COLORS, o.hair ? {} : { hair: DEFAULT_COLORS.hair }, o);
}
export const BLOCK_H = 5.4;

/** a box with round edges, cut into thin slices along its height (so it can bend smoothly); its top at y = top */
function soft(w, h, d, r, top, slices = 2) {
  let g = new THREE.BoxGeometry(w, h, d, 4, slices, 4); g.deleteAttribute('uv'); g.deleteAttribute('normal');
  const p = g.attributes.position, v = new THREE.Vector3(), c = new THREE.Vector3(), hw = [w / 2 - r, h / 2 - r, d / 2 - r];
  for (let i = 0; i < p.count; i++) {
    v.fromBufferAttribute(p, i); c.set(Math.max(-hw[0], Math.min(hw[0], v.x)), Math.max(-hw[1], Math.min(hw[1], v.y)), Math.max(-hw[2], Math.min(hw[2], v.z)));
    const n = v.clone().sub(c); if (n.lengthSq() > 1e-12) v.copy(c).add(n.setLength(r)); p.setXYZ(i, v.x, v.y + top - h / 2, v.z);
  }
  g = mergeVertices(g); g.computeVertexNormals(); return g;
}

/* ---------- faces drawn here (used when the Faces library has none) ---------- */
const DRAWN = {};
export function drawnFace(k) {
  if (DRAWN[k]) return DRAWN[k];
  const c = document.createElement('canvas'); c.width = c.height = 256; const g = c.getContext('2d'); g.lineCap = 'round'; g.lineJoin = 'round'; g.strokeStyle = g.fillStyle = '#1d1d1f';
  const eye = (x, y, rx = 13, ry = 19) => { g.beginPath(); g.ellipse(x, y, rx, ry, 0, 0, 7); g.fill(); };
  g.lineWidth = 9;
  if (k === 'happy') { g.beginPath(); g.arc(92, 118, 18, Math.PI * 1.1, Math.PI * 1.9); g.stroke(); g.beginPath(); g.arc(164, 118, 18, Math.PI * 1.1, Math.PI * 1.9); g.stroke(); g.beginPath(); g.moveTo(96, 156); g.quadraticCurveTo(128, 200, 160, 156); g.stroke(); }
  else if (k === 'kick' || k === 'angry') { eye(94, 118, 12, 15); eye(162, 118, 12, 15); g.beginPath(); g.moveTo(70, 82); g.lineTo(114, 100); g.moveTo(186, 82); g.lineTo(142, 100); g.stroke(); g.beginPath(); g.moveTo(104, 178); g.quadraticCurveTo(128, 162, 152, 178); g.stroke(); }
  else if (k === 'surprise' || k === 'wow') { eye(92, 106, 15, 22); eye(164, 106, 15, 22); g.beginPath(); g.ellipse(128, 176, 14, 18, 0, 0, 7); g.stroke(); }
  else if (k === 'shock') { g.fillStyle = '#fff'; g.beginPath(); g.arc(92, 104, 24, 0, 7); g.arc(164, 104, 24, 0, 7); g.fill(); g.fillStyle = '#1d1d1f'; eye(92, 104, 8, 8); eye(164, 104, 8, 8); g.beginPath(); g.ellipse(128, 182, 20, 28, 0, 0, 7); g.fill(); }
  else if (k === 'sad') { eye(92, 114); eye(164, 114); g.beginPath(); g.moveTo(104, 182); g.quadraticCurveTo(128, 160, 152, 182); g.stroke(); g.fillStyle = '#4aa3ff'; g.beginPath(); g.ellipse(80, 150, 7, 12, 0, 0, 7); g.fill(); }
  else if (k === 'smirk') { eye(92, 112); g.beginPath(); g.moveTo(150, 112); g.lineTo(180, 108); g.stroke(); g.beginPath(); g.moveTo(104, 168); g.quadraticCurveTo(136, 184, 160, 160); g.stroke(); }
  else { eye(92, 110); eye(164, 110); g.beginPath(); g.moveTo(110, 170); g.lineTo(146, 170); g.stroke(); }
  const t = new THREE.CanvasTexture(c); t.colorSpace = THREE.SRGBColorSpace; DRAWN[k] = t; return t;
}

/* ---------- the character ---------- */
const mat = (c) => new THREE.MeshStandardMaterial({ color: c, roughness: 0.62 });
const joint = (x, y, z) => { const o = new THREE.Group(); o.position.set(x, y, z); return o; };

/** build one character: {rig: 'r15' | 'r6', colors: {head, body, armL, armR, legL, legR}}. Returns {root, B, meshes, H, kind, setColor, setFace} */
export function buildBlock(opt = {}) {
  const kind = opt.rig === 'r6' ? 'r6' : 'r15', r15 = kind === 'r15', C = fixColors(opt.colors || {});
  const root = new THREE.Group(), B = {}, meshes = [], bendy = [], mats = {}, twoTone = [];
  const tag = (m, part) => { m.userData.part = part; m.castShadow = true; m.receiveShadow = true; meshes.push(m); if (!m.userData.two) (mats[part] ||= []).push(m.material); return m; };
  const solid = (g, part) => tag(new THREE.Mesh(g, mat(C[part])), part);
  // a two-colour piece (arm / leg): the colour of each point comes from which half it is in
  const paintTwo = (g, split, top, low) => {
    const p = g.attributes.position, a = new Float32Array(p.count * 3), ct = new THREE.Color(C[top]), cl = new THREE.Color(C[low]);
    for (let i = 0; i < p.count; i++) { const c = p.getY(i) >= split ? ct : cl; a.set([c.r, c.g, c.b], i * 3); }
    g.setAttribute('color', new THREE.BufferAttribute(a, 3));
  };
  /** one soft piece bending between two joints a → b: a smooth blend of `band` around b */
  const bend = (g, a, b, at, band, part, upper, opt2) => {
    const p = g.attributes.position, n = p.count, si = new Uint16Array(n * 4), sw = new Float32Array(n * 4);
    for (let i = 0; i < n; i++) { const t = Math.min(1, Math.max(0, (at + band - p.getY(i)) / (2 * band))), w = t * t * (3 - 2 * t); si[i * 4 + 1] = 1; sw[i * 4] = upper ? w : 1 - w; sw[i * 4 + 1] = upper ? 1 - w : w; }
    g.setAttribute('skinIndex', new THREE.Uint16BufferAttribute(si, 4)); g.setAttribute('skinWeight', new THREE.Float32BufferAttribute(sw, 4));
    const two = opt2 && opt2.split !== undefined;
    if (two) paintTwo(g, opt2.split, part, part + 'low');
    const m = new THREE.SkinnedMesh(g, two ? new THREE.MeshStandardMaterial({ vertexColors: true, roughness: 0.62 }) : mat(C[part])); m.frustumCulled = false;
    if (two) { m.userData.two = { split: opt2.split, top: part, low: part + 'low' }; twoTone.push(m); }
    bendy.push([m, a, b]); return tag(m, part);
  };
  /** a solid two-colour piece (R6 arms / legs) */
  const solidTwo = (g, part, split) => { paintTwo(g, split, part, part + 'low'); const m = new THREE.Mesh(g, new THREE.MeshStandardMaterial({ vertexColors: true, roughness: 0.62 })); m.userData.two = { split, top: part, low: part + 'low' }; twoTone.push(m); return tag(m, part); };
  B.hips = joint(0, 2, 0); root.add(B.hips);
  let topY;
  if (!r15) { B.chest = B.hips; B.hips.add(solid(soft(2, 2, 1, 0.12, 2), 'body')); topY = 2; }
  else { B.chest = joint(0, 0.75, 0); B.hips.add(B.chest); B.hips.add(bend(soft(2, 2, 1, 0.16, 2, 20), B.hips, B.chest, 0.75, 0.5, 'body', true)); topY = 1.25; }
  B.neck = joint(0, topY, 0); B.chest.add(B.neck);
  B.neck.add(solid(soft(1.2, 1.2, 1.2, r15 ? 0.22 : 0.14, 1.2, 4), 'head'));
  B.neck.add(solid(soft(0.72, 0.5, 0.62, 0.12, 0.2, 2), 'head'));   // a short neck: head and body always meet
  B.face = new THREE.Mesh(new THREE.PlaneGeometry(1.05, 1.05), new THREE.MeshBasicMaterial({ map: opt.face || drawnFace('normal'), transparent: true, depthWrite: false }));
  B.face.position.set(0, 0.62, 0.602); B.face.renderOrder = 2; B.neck.add(B.face);
  // 💇 hair (on the head, so it moves with it)
  const hairOn = (g, x = 0, y = 0, z = 0) => { const m = solid(g, 'hair'); m.position.set(x, y, z); B.neck.add(m); return m; };
  const hs = opt.hair || 'none', cap = () => hairOn(soft(1.3, 0.46, 1.3, 0.2, 1.38, 3));
  if (hs === 'short') { cap(); hairOn(soft(1.3, 0.62, 0.22, 0.08, 1.24), 0, 0, -0.56); }
  if (hs === 'fringe') { cap(); hairOn(soft(1.3, 0.7, 0.22, 0.08, 1.24), 0, 0, -0.56); const f = hairOn(soft(0.9, 0.28, 0.18, 0.08, 1.2), -0.18, 0, 0.6); f.rotation.z = 0.18; }
  if (hs === 'spiky') { cap(); for (let i = 0; i < 7; i++) { const k = new THREE.Mesh(new THREE.ConeGeometry(0.2, 0.55, 6), mat(C.hair)); k.position.set(-0.45 + (i % 4) * 0.3 + (i > 3 ? 0.15 : 0), 1.52, i > 3 ? -0.2 : 0.15); k.rotation.z = (i % 4 - 1.5) * -0.2; tag(k, 'hair'); B.neck.add(k); } }
  if (hs === 'long') { cap(); hairOn(soft(1.36, 1.7, 0.3, 0.12, 1.3), 0, 0, -0.58); for (const s of [1, -1]) hairOn(soft(0.2, 1.15, 1.1, 0.08, 1.3), s * 0.66, 0, -0.05); }
  if (hs === 'bun') { cap(); hairOn(soft(1.3, 0.6, 0.22, 0.08, 1.24), 0, 0, -0.56); const bun = new THREE.Mesh(new THREE.SphereGeometry(0.34, 20, 14), mat(C.hair)); bun.position.set(0, 1.45, -0.55); tag(bun, 'hair'); B.neck.add(bun); }
  if (hs === 'cap') { hairOn(soft(1.32, 0.5, 1.32, 0.22, 1.42, 3)); const brim = hairOn(soft(1.0, 0.1, 0.62, 0.05, 1.0), 0, 0, 0.84); brim.position.y = 0.04; }
  for (const s of [1, -1]) {
    const S = s > 0 ? 'L' : 'R';
    const sh = joint(s * 1.5, topY - 0.5, 0); B.chest.add(sh); B['arm' + S] = sh;
    const hp = joint(s * 0.5, 0, 0); B.hips.add(hp); B['leg' + S] = hp;
    // the legs start a little INSIDE the body, so the waist never opens when they swing
    if (!r15) { sh.add(solidTwo(soft(1, 2, 1, 0.12, 0.5, 24), 'arm' + S, -0.5)); hp.add(solidTwo(soft(0.98, 2.3, 0.96, 0.12, 0.3, 26), 'leg' + S, -1.0)); continue; }
    const el = new THREE.Bone(); el.position.set(0, -0.5, 0); sh.add(el); B['elbow' + S] = el;
    sh.add(bend(soft(1, 2, 1, 0.24, 0.5, 24), sh, el, -0.5, 0.42, 'arm' + S, false, { split: -0.5 }));
    const kn = new THREE.Bone(); kn.position.set(0, -1.0, 0); hp.add(kn); B['knee' + S] = kn;
    hp.add(bend(soft(0.98, 2.35, 0.96, 0.24, 0.35, 26), hp, kn, -1.0, 0.42, 'leg' + S, false, { split: -1.0 }));
  }
  root.updateMatrixWorld(true);
  for (const [m, a, b] of bendy) m.bind(new THREE.Skeleton([a, b]), m.matrixWorld);
  return {
    root, B, meshes, kind, H: BLOCK_H, size: new THREE.Vector3(4, BLOCK_H, 1.2), cur: {},
    setColor(part, c) {
      C[part] = c; for (const m of mats[part] || []) m.color.set(c);
      for (const m of twoTone) { const t = m.userData.two; if (t.top === part || t.low === part) paintTwo(m.geometry, t.split, t.top, t.low), m.geometry.attributes.color.needsUpdate = true; }
    },
    setFace(tex) { if (tex && B.face.material.map !== tex) { B.face.material.map = tex; B.face.material.needsUpdate = true; } },
  };
}

/* ---------- moves: each gives target turns (radians); the body eases toward them ---------- */
const sm = (a, b, x) => { const t = Math.min(1, Math.max(0, (x - a) / (b - a))); return t * t * (3 - 2 * t); };
export const MOVES = {
  idle: { name: 'দাঁড়ানো', mood: 'normal', f: (t) => { const b = Math.sin(t * 1.6); return { y: b * 0.03, armL: [0, 0, 0.06 + b * 0.02], armR: [0, 0, -0.06 - b * 0.02], elbowL: [-0.08, 0, 0], elbowR: [-0.08, 0, 0], neck: [0, Math.sin(t * 0.5) * 0.15, 0] }; } },
  walk: { name: 'হাঁটা', mood: 'normal', f: (t) => { const a = Math.sin(t * 6), c = Math.abs(Math.cos(t * 6));
    return { y: c * 0.08, legL: [-a * 0.65, 0, 0], legR: [a * 0.65, 0, 0], kneeL: [Math.max(0, a) * 0.7 + 0.05, 0, 0], kneeR: [Math.max(0, -a) * 0.7 + 0.05, 0, 0],
      armL: [a * 0.55, 0, 0.05], armR: [-a * 0.55, 0, -0.05], elbowL: [-0.25 - Math.max(0, -a) * 0.3, 0, 0], elbowR: [-0.25 - Math.max(0, a) * 0.3, 0, 0], chest: [0, a * 0.06, 0] }; } },
  run: { name: 'দৌড়', mood: 'kick', f: (t) => { const a = Math.sin(t * 10), c = Math.abs(Math.cos(t * 10));
    return { y: c * 0.25, lean: 0.18, legL: [-a * 1.05, 0, 0], legR: [a * 1.05, 0, 0], kneeL: [Math.max(0, a) * 1.5 + 0.25, 0, 0], kneeR: [Math.max(0, -a) * 1.5 + 0.25, 0, 0],
      armL: [a * 1.0, 0, 0.08], armR: [-a * 1.0, 0, -0.08], elbowL: [-1.3, 0, 0], elbowR: [-1.3, 0, 0], chest: [0.05, a * 0.12, 0] }; } },
  wave: { name: 'হাত নাড়া', mood: 'happy', f: (t) => { const w = Math.sin(t * 8);
    return { armR: [0, 0, -2.6], elbowR: [0, 0, -0.35 + w * 0.45], armRwave: w, armL: [0, 0, 0.08], elbowL: [-0.15, 0, 0], neck: [0, -0.15, -0.1] }; } },
  jump: { name: 'লাফ', mood: 'surprise', f: (tt) => { const t = tt % 1.6, crouch = t < 0.35 ? sm(0, 0.35, t) : t < 0.5 ? 1 - sm(0.35, 0.5, t) : t > 1.2 ? (1 - sm(1.2, 1.55, t)) * 0.8 : 0;
    const air = t > 0.45 && t < 1.25 ? Math.sin((t - 0.45) / 0.8 * Math.PI) : 0;
    return { y: air * 1.5 - crouch * 0.45, crouch, legL: [-crouch * 0.9 - air * 0.3, 0, 0.05], legR: [-crouch * 0.9 - air * 0.3, 0, -0.05], kneeL: [crouch * 1.7 + air * 0.6, 0, 0], kneeR: [crouch * 1.7 + air * 0.6, 0, 0],
      armL: [crouch * 0.7, 0, 0.1 + air * 2.5], armR: [crouch * 0.7, 0, -0.1 - air * 2.5], elbowL: [-0.3 - air * 0.4, 0, 0], elbowR: [-0.3 - air * 0.4, 0, 0], lean: crouch * 0.25 }; } },
  kick: { name: 'কিক', mood: 'kick', f: (tt) => { const t = tt % 1.8, back = sm(0, 0.55, t) * (1 - sm(0.55, 0.75, t)), fwd = sm(0.55, 0.78, t) * (1 - sm(1.1, 1.6, t));
    return { legR: [back * 0.8 - fwd * 1.5, 0, 0], kneeR: [back * 1.6 + fwd * 0.05, 0, 0], legL: [0.05, 0, 0], kneeL: [0.15, 0, 0],
      armL: [-back * 0.4 + fwd * 0.6, 0, 0.35], armR: [back * 0.5 - fwd * 0.5, 0, -0.35], elbowL: [-0.6, 0, 0], elbowR: [-0.5, 0, 0], lean: -fwd * 0.12, chest: [0, back * 0.25 - fwd * 0.2, 0] }; } },
  dance: { name: 'নাচ', mood: 'happy', f: (t) => { const a = Math.sin(t * 5), b = Math.sin(t * 2.5);
    return { y: -Math.abs(a) * 0.12, spin: b * 0.35, chest: [0, 0, a * 0.12], armL: [0, 0, 1.4 + a * 0.9], armR: [0, 0, -1.4 + a * 0.9], elbowL: [-1.0 - b * 0.5, 0, 0], elbowR: [-1.0 + b * 0.5, 0, 0],
      legL: [-Math.max(0, a) * 0.6, 0, 0.05], legR: [-Math.max(0, -a) * 0.6, 0, -0.05], kneeL: [Math.max(0, a) * 1.1, 0, 0], kneeR: [Math.max(0, -a) * 1.1, 0, 0], neck: [0, 0, -a * 0.2] }; } },
};
const JOINTS = ['legL', 'legR', 'kneeL', 'kneeR', 'armL', 'armR', 'elbowL', 'elbowR', 'neck', 'chest'];
/** R6 has no elbows / knees: the whole arm or leg takes the swing */
function forR6(p) {
  const q = { ...p };
  if (p.armRwave !== undefined) q.armR = [0, 0, -2.6 + p.armRwave * 0.45];
  if (p.crouch) { for (const s of ['L', 'R']) q['leg' + s] = [(p['leg' + s] || [0, 0, 0])[0] * 0.4, 0, (p['leg' + s] || [0, 0, 0])[2]]; q.y = (p.y || 0) * 0.6; }
  return q;
}
/** one frame of a move on a block character (smoothly easing from wherever it is) */
export function playMove(ch, move, t, dt) {
  const mv = MOVES[move] || MOVES.idle; let p = mv.f(t); if (ch.kind === 'r6') p = forR6(p);
  const k = 1 - Math.exp(-dt * 14), B = ch.B;
  for (const n of JOINTS) if (B[n] && B[n] !== B.hips) { const o = B[n].rotation, g = p[n] || [0, 0, 0]; o.x += (g[0] - o.x) * k; o.y += (g[1] - o.y) * k; o.z += (g[2] - o.z) * k; }
  B.hips.position.y += ((2 + (p.y || 0)) - B.hips.position.y) * (move === 'jump' ? 0.6 : k);
  B.hips.rotation.x += ((p.lean || 0) - B.hips.rotation.x) * k;
  B.hips.rotation.y += ((p.spin || 0) - B.hips.rotation.y) * k;
  return mv.mood;
}
