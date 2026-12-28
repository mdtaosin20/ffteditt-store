// 🧍 Your own 3D characters in the games (Admin → Characters).
// A character is usually ONE solid model with no bones (AI-made / Blockbench). autoRig() finds its legs, body, arms and head
// by its shape and gives it bones that turn exactly like the game's own players (leg.rotation.x = kick, arm.rotation.z = raise),
// so the games' kick / jump / wave / look animations work on any character. Eyes (tapped once in Admin) blink.
// 😀 Faces (Admin → Faces): a face picture is projected onto the head's own surface (it bends with it), over a soft skin layer that hides
// the model's old face, and changes with the moment of the game (waiting / kick / near / won / missed / lost).
import * as THREE from 'three';
import { GLTFLoader } from '/game/vendor/GLTFLoader.js';
import { DecalGeometry } from '/game/vendor/DecalGeometry.js';
import { buildBlock, drawnFace } from '/game/blockchar.js?v=2';   // 🧱 Block Studio characters

export const PLAYER_H = 1.8;          // Admin's "normal player" height (m)
export const GAME_H = 3.25;           // the same player in the games' units (feet → top of the hair)

/** 🦴 bones for a standing character. opt = {hip, neck, torso} (0-1 of its height / half width) to fix a wrong guess */
export function autoRig(src, opt = {}) {
  src.updateMatrixWorld(true);
  const parts = [];
  src.traverse((o) => { if (o.isMesh && o.geometry && o.geometry.attributes.position) parts.push(o); });
  if (!parts.length) return null;
  const box = new THREE.Box3().setFromObject(src);
  const size = box.getSize(new THREE.Vector3()), min = box.min, H = size.y || 1;
  const cx = (box.min.x + box.max.x) / 2, cz = (box.min.z + box.max.z) / 2;
  const pos = [];
  for (const m of parts) {
    const p = m.geometry.attributes.position, v = new THREE.Vector3();
    for (let i = 0; i < p.count; i++) { v.fromBufferAttribute(p, i).applyMatrix4(m.matrixWorld); pos.push(v.x - cx, (v.y - min.y) / H, v.z - cz); }
  }
  const memo = opt._memo;   // the same character again (another player): the measuring is not done twice
  let A = memo && memo.A;
  if (!A) {
    // the shape is measured on points spread evenly over the SURFACE (vertices alone leave big holes on flat sides)
    const B = 40, band = Array.from({ length: B }, () => []);
    {
      const tris = [], A = [];
      let tot = 0, off = 0;
      for (const m of parts) {
        const g = m.geometry, n = g.attributes.position.count, idx = g.index ? g.index.array : null, T = idx ? idx.length / 3 : n / 3;
        for (let t = 0; t < T; t++) {
          const a = off + (idx ? idx[t * 3] : t * 3), b2 = off + (idx ? idx[t * 3 + 1] : t * 3 + 1), c = off + (idx ? idx[t * 3 + 2] : t * 3 + 2);
          const ux = pos[b2 * 3] - pos[a * 3], uy = (pos[b2 * 3 + 1] - pos[a * 3 + 1]) * H, uz = pos[b2 * 3 + 2] - pos[a * 3 + 2];
          const vx = pos[c * 3] - pos[a * 3], vy = (pos[c * 3 + 1] - pos[a * 3 + 1]) * H, vz = pos[c * 3 + 2] - pos[a * 3 + 2];
          const ar = Math.hypot(uy * vz - uz * vy, uz * vx - ux * vz, ux * vy - uy * vx) / 2;
          if (ar > 0) { tot += ar; tris.push(a, b2, c); A.push(tot); }
        }
        off += n;
      }
      const S = 40000;
      for (let k = 0; k < S && A.length; k++) {
        let r = Math.random() * tot, lo = 0, hi = A.length - 1; while (lo < hi) { const mid = (lo + hi) >> 1; if (A[mid] < r) lo = mid + 1; else hi = mid; }
        let u = Math.random(), v = Math.random(); if (u + v > 1) { u = 1 - u; v = 1 - v; }
        const [a, b2, c] = [tris[lo * 3], tris[lo * 3 + 1], tris[lo * 3 + 2]];
        const x = pos[a * 3] + u * (pos[b2 * 3] - pos[a * 3]) + v * (pos[c * 3] - pos[a * 3]);
        const f = pos[a * 3 + 1] + u * (pos[b2 * 3 + 1] - pos[a * 3 + 1]) + v * (pos[c * 3 + 1] - pos[a * 3 + 1]);
        band[Math.min(B - 1, Math.max(0, Math.floor(f * B)))].push(x);
      }
    }
    const width = band.map((xs) => { let m = 0; for (const x of xs) m = Math.max(m, Math.abs(x)); return m; });
    const sorted = band.map((xs) => xs.map(Math.abs).sort((a, c) => a - c));
    // legs: a gap in the middle (nothing near x = 0)
    const gapAt = (b) => sorted[b].length >= 8 && sorted[b][0] > (width[b] || 1) * 0.08;
    let gapTop = 0; for (let b = 0; b < B * 0.65; b++) if (gapAt(b)) gapTop = (b + 1) / B; else if (gapTop && b / B > gapTop + 0.05) break;
    // arms: where the shape suddenly gets much wider (the hands hanging down)
    let armBottom = 1; for (let b = 2; b < B * 0.7; b++) if (width[b] > width[b - 1] * 1.4 && width[b] > (width[0] || 1e-6) * 1.3) { armBottom = b / B; break; }
    // neck: the narrowest band in the top part
    let neck = opt.neck;
    if (neck == null) { let best = 1e9, nb = Math.floor(B * 0.8); for (let b = Math.floor(B * 0.6); b < B - 2; b++) if (band[b].length && width[b] < best * 0.97) { best = width[b]; nb = b; } neck = nb / B; }
    // hips: just above the legs' gap (a long gap = real legs; a short one = a toy: a bit higher, never above the hands)
    let hip = opt.hip;
    if (hip == null) hip = gapTop >= 0.35 ? gapTop + 0.03 : gapTop > 0 ? Math.min(gapTop + 0.12, armBottom) : 0.42;
    hip = Math.max(0.08, Math.min(hip, neck - 0.12));
    // body half width: at chest height the biggest empty space between the middle and the outside (between body and arm)
    // …found band by band (a body is often wider or narrower at the shoulders): in each height band the side-distances split into
    // groups with empty space between them — the inner group is the body (or legs), the next one out is the arm / hand
    const half = size.x / 2 || 1, gthr = half * 0.03;
    const edgeAt = new Array(B).fill(null), found = [];
    for (let b = Math.max(0, Math.floor(armBottom * B) - 1); b < Math.floor(neck * B); b++) {
      const xs = sorted[b]; if (xs.length < 12) continue;
      for (let q = 1; q < xs.length; q++) if (xs[q] - xs[q - 1] > gthr && xs[q - 1] > half * 0.2) { edgeAt[b] = (xs[q] + xs[q - 1]) / 2; if (b / B >= hip) found.push(edgeAt[b]); break; }
    }
    found.sort((a, c) => a - c);
    let torso = opt.torso != null ? opt.torso * half : (found.length ? found[Math.floor(found.length / 2)] : size.x * 0.3);
    const manualTorso = opt.torso != null;
    for (let b = 0; b < B; b++) if (manualTorso || edgeAt[b] == null) {
      if (manualTorso) { edgeAt[b] = torso; continue; }
      let d = 1; while (d < B && edgeAt[b - d] == null && edgeAt[b + d] == null) d++;
      edgeAt[b] = edgeAt[b + d] ?? edgeAt[b - d] ?? torso;
    }
    A = { B, neck, hip, torso, edgeAt, armBottom };
    if (memo) memo.A = A;
  }
  const { B, neck, hip, torso, edgeAt, armBottom } = A;
  const shoulderY = neck - 0.03;
  const Y = (f) => f * H;
  const root = new THREE.Bone();
  const hips = new THREE.Bone(); hips.position.set(0, Y(hip), 0); root.add(hips);
  const spine = new THREE.Bone(); hips.add(spine);
  const head = new THREE.Bone(); head.position.set(0, Y(neck) - Y(hip), 0); spine.add(head);
  const legOff = Math.max(torso * 0.45, size.x * 0.08);
  const legL = new THREE.Bone(); legL.position.set(-legOff, 0, 0); hips.add(legL);
  const legR = new THREE.Bone(); legR.position.set(legOff, 0, 0); hips.add(legR);
  const armL = new THREE.Bone(); armL.position.set(-torso, Y(shoulderY) - Y(hip), 0); spine.add(armL);
  const armR = new THREE.Bone(); armR.position.set(torso, Y(shoulderY) - Y(hip), 0); spine.add(armR);
  const bones = [root, hips, spine, head, legL, legR, armL, armR];
  const BI = { spine: 2, head: 3, legL: 4, legR: 5, armL: 6, armR: 7 };
  const soft = 0.03, ramp = (x, e, s = soft) => Math.min(1, Math.max(0, (x - (e - s)) / (2 * s)));
  const wSoft = (size.x / 2) * 0.03;
  const group = new THREE.Group(); group.add(root); group.updateMatrixWorld(true);
  const skeleton = new THREE.Skeleton(bones), meshes = [];
  let k = 0;
  for (const m of parts) {
    const g = m.geometry.clone(); g.applyMatrix4(m.matrixWorld); g.translate(-cx, -min.y, -cz);
    const n = g.attributes.position.count, si = new Uint16Array(n * 4), sw = new Float32Array(n * 4);
    for (let i = 0; i < n; i++, k++) {
      const x = pos[k * 3], f = pos[k * 3 + 1], side = x < 0 ? 'L' : 'R', w = {}, ax = Math.abs(x);
      const add = (b, v) => { if (v > 1e-4) w[b] = (w[b] || 0) + v; };
      const bb = Math.min(B - 1, Math.max(0, Math.floor(f * B))), eg = edgeAt[bb];
      const out = f >= armBottom - 0.02 && f < neck + 0.02 ? Math.min(1, Math.max(0, (ax - eg) / wSoft)) : 0;   // out at the side = arm (also a hand hanging beside the legs)
      const up = Math.max(ramp(f, hip), out);
      add(BI['leg' + side], 1 - up);
      const arm = out * (1 - ramp(f, neck + 0.02, 0.02));
      add(BI['arm' + side], arm);
      const hd = up * ramp(f, neck) * (1 - arm);
      add(BI.head, hd);
      add(BI.spine, Math.max(0, up - arm - hd));
      const list = Object.entries(w).sort((a, c) => c[1] - a[1]).slice(0, 4), tot = list.reduce((s, e) => s + e[1], 0) || 1;
      if (!list.length) { si[i * 4] = BI.spine; sw[i * 4] = 1; }
      list.forEach(([b, v], j) => { si[i * 4 + j] = +b; sw[i * 4 + j] = v / tot; });
    }
    g.setAttribute('skinIndex', new THREE.Uint16BufferAttribute(si, 4));
    g.setAttribute('skinWeight', new THREE.Float32BufferAttribute(sw, 4));
    const mat = Array.isArray(m.material) ? m.material.map((x) => x.clone()) : m.material.clone();
    const sm = new THREE.SkinnedMesh(g, mat); sm.castShadow = true; sm.receiveShadow = true; sm.frustumCulled = false;
    group.add(sm); sm.updateMatrixWorld(true); sm.bind(skeleton, new THREE.Matrix4()); meshes.push(sm);
  }
  return { group, meshes, BI, root, hips, spine, head, legL, legR, armL, armR, H, size, cut: { hip, neck, torso: torso / (size.x / 2 || 1) } };
}

/** 🎨 show the parts in colour (legs blue · body green · arms orange · head yellow) — Admin's check */
export function paintParts(rig, on) {
  const C = { 2: [0.1, 0.5, 0.2], 3: [0.62, 0.5, 0.05], 4: [0.08, 0.25, 0.7], 5: [0.08, 0.25, 0.7], 6: [0.7, 0.28, 0.05], 7: [0.7, 0.28, 0.05], 0: [0.5, 0.5, 0.5], 1: [0.5, 0.5, 0.5] };
  for (const m of rig.meshes) {
    if (!on) { if (m.userData.mat0) { m.material = m.userData.mat0; delete m.userData.mat0; } continue; }
    const si = m.geometry.attributes.skinIndex, sw = m.geometry.attributes.skinWeight, n = si.count, col = new Float32Array(n * 3);
    for (let i = 0; i < n; i++) { const c = [0, 0, 0]; for (let j = 0; j < 4; j++) { const b = si.getComponent(i, j), w = sw.getComponent(i, j); for (let q = 0; q < 3; q++) c[q] += (C[b] || [1, 1, 1])[q] * w; } col.set(c, i * 3); }
    m.geometry.setAttribute('color', new THREE.BufferAttribute(col, 3));
    if (!m.userData.mat0) m.userData.mat0 = m.material;
    m.material = new THREE.MeshStandardMaterial({ vertexColors: true, roughness: 1, envMapIntensity: 0.15, toneMapped: false });
  }
}

/** 👀 eyelids on the tapped eye spots (points / normals are in the rig's space ÷ its height) — they blink by themselves */
export function addEyes(rig, ch) {
  const eyes = Array.isArray(ch.eyes) ? ch.eyes : [];
  const lids = [];
  if (!eyes.length) return lids;
  const H = rig.H, r = Math.max(0.004, (ch.eye_size || 0.03) * H);
  const mat = new THREE.MeshStandardMaterial({ color: ch.lid || '#d8b35a', roughness: 0.7, side: THREE.DoubleSide });
  const headAt = new THREE.Vector3(); rig.head.getWorldPosition(headAt); rig.group.worldToLocal(headAt);
  let next = performance.now() + 1500 + Math.random() * 2500;
  for (const e of eyes) {
    const p = new THREE.Vector3(...e.p).multiplyScalar(H), nrm = new THREE.Vector3(...(e.n || [0, 0, 1])).normalize();
    const lid = new THREE.Mesh(new THREE.CircleGeometry(r, 20), mat);
    lid.position.copy(p).addScaledVector(nrm, H * 0.004).sub(headAt);
    lid.lookAt(lid.position.clone().add(nrm));   // facing out of the face (head bone has no turn at rest)
    lid.scale.y = 0.001; lid.renderOrder = 2;
    rig.head.add(lid); lids.push(lid);
  }
  // blink: every 2-5 s, 0.15 s (driven by the drawing itself, so it needs no game code)
  lids[0].onBeforeRender = () => {
    const t = performance.now();
    if (t > next + 150) next = t + 2000 + Math.random() * 3000;
    const k = t > next ? Math.sin(Math.min(1, (t - next) / 150) * Math.PI) : 0;
    for (const l of lids) l.scale.y = Math.max(0.001, k);
  };
  return lids;
}

/* ---------- 😀 expression faces ---------- */
export const FACE_EXPR = ['normal', 'kick', 'surprise', 'happy', 'shock', 'sad'];
const FACE_FALL = { normal: ['normal'], kick: ['kick', 'normal'], surprise: ['surprise', 'shock', 'normal'], happy: ['happy', 'normal'], shock: ['shock', 'surprise', 'sad', 'normal'], sad: ['sad', 'shock', 'normal'] };
const texCache = new Map();
export const faceTex = (url) => {
  if (!texCache.has(url)) { const t = new THREE.TextureLoader().load(url); t.colorSpace = THREE.SRGBColorSpace; t.anisotropy = 4; texCache.set(url, t); }
  return texCache.get(url);
};
let softTex = null;
const soft = () => {   // white in the middle, see-through at the edge: the skin layer has no visible border
  if (softTex) return softTex;
  const c = document.createElement('canvas'); c.width = c.height = 256; const g = c.getContext('2d');
  const gr = g.createRadialGradient(128, 128, 40, 128, 128, 128); gr.addColorStop(0, '#fff'); gr.addColorStop(0.45, '#fff'); gr.addColorStop(1, 'rgba(255,255,255,0)');
  g.fillStyle = gr; g.fillRect(0, 0, 256, 256); softTex = new THREE.CanvasTexture(c); return softTex;
};
const pixCan = new WeakMap();
function texPixel(mat, uv) {   // the colour of the model's picture at a uv spot (null = no picture)
  const img = mat && mat.map && mat.map.image; if (!img || !uv || !img.width) return null;
  let c = pixCan.get(img);
  if (!c) { c = document.createElement('canvas'); c.width = img.width; c.height = img.height; c.getContext('2d', { willReadFrequently: true }).drawImage(img, 0, 0); pixCan.set(img, c); }
  const y = mat.map.flipY ? 1 - uv.y : uv.y, X = Math.min(img.width - 1, Math.max(0, Math.floor((uv.x % 1 + 1) % 1 * img.width))), Y = Math.min(img.height - 1, Math.max(0, Math.floor((y % 1 + 1) % 1 * img.height)));
  const d = c.getContext('2d').getImageData(X, Y, 1, 1).data; return [d[0], d[1], d[2]];
}
const matOf = (h) => { const o = h.object; return Array.isArray(o.material) ? o.material[h.face ? h.face.materialIndex : 0] : (o.userData.mat0 || o.material); };
/** 🎨 the surface's own colour at a hit (no light): picture × material colour × vertex colour — a THREE.Color (linear) or null */
export function surfaceColor(h) {
  const m = matOf(h); if (!m) return null;
  const px = texPixel(m, h.uv), c = px ? new THREE.Color().setRGB(px[0] / 255, px[1] / 255, px[2] / 255, THREE.SRGBColorSpace) : new THREE.Color(1, 1, 1);
  if (m.color) c.multiply(m.color);
  const va = h.object.geometry.attributes.color;
  if (m.vertexColors && va && h.face) { const v = new THREE.Color(0, 0, 0); for (const k of [h.face.a, h.face.b, h.face.c]) v.r += va.getX(k) / 3, v.g += va.getY(k) / 3, v.b += va.getZ(k) / 3; c.multiply(v); }
  return c;
}
/** the colour that shows up most often (similar colours count together), averaged */
function mostCommon(cols) {   // cols: THREE.Color or {c, w} (w = how much that spot counts)
  if (!cols.length) return null;
  const bins = new Map();
  for (const x of cols) { const c = x.isColor ? x : x.c, w = x.isColor ? 1 : x.w, s = c.clone().convertLinearToSRGB(), key = [s.r, s.g, s.b].map((v) => Math.round(v * 10)).join(',');
    const b = bins.get(key) || { n: 0, m: 0, c: new THREE.Color(0, 0, 0) }; b.n += w; b.m++; b.c.add(c); bins.set(key, b); }
  let best = null; for (const b of bins.values()) if (!best || b.n > best.n) best = b;
  return best.c.multiplyScalar(1 / best.m);
}
const triIds = (g, t) => { const idx = g.index; return idx ? [idx.getX(t * 3), idx.getX(t * 3 + 1), idx.getX(t * 3 + 2)] : [t * 3, t * 3 + 1, t * 3 + 2]; };
function triColor(m, ids, t) {   // a triangle's own colour (as surfaceColor, at its middle)
  const g = m.geometry, grp = g.groups.find((x) => t * 3 >= x.start && t * 3 < x.start + x.count), uvA = g.attributes.uv;
  let uv = null; if (uvA) { uv = new THREE.Vector2(); for (const i of ids) uv.x += uvA.getX(i) / 3, uv.y += uvA.getY(i) / 3; }
  return surfaceColor({ object: m, face: { a: ids[0], b: ids[1], c: ids[2], materialIndex: grp ? grp.materialIndex : 0 }, uv });
}
const colDist = (a, b) => { const x = a.clone().convertLinearToSRGB(), y = b.clone().convertLinearToSRGB(); return Math.hypot(x.r - y.r, x.g - y.g, x.b - y.b); };
/** 🧽 the model's OWN face made of little blocks standing out of the head (eyes, a smile): under the new face they would poke through.
 *  A bit inside the face area whose colour is not the skin, with the skin's surface right behind it, is one of them.
 *  Returns Map(mesh number → Set(triangle numbers)) */
function faceStickers(meshes, o) {
  const tris = [], hide = new Map(), W = o.headW, ray = new THREE.Ray(), hp = new THREE.Vector3();
  meshes.forEach((m, mi) => {
    const g = m.geometry, n = (g.index ? g.index.count : g.attributes.position.count) / 3; if (n > 300000) return;
    const v = [new THREE.Vector3(), new THREE.Vector3(), new THREE.Vector3()];
    for (let t = 0; t < n; t++) {
      const ids = triIds(g, t); for (let k = 0; k < 3; k++) m.getVertexPosition(ids[k], v[k]).applyMatrix4(m.matrixWorld);
      const c = v[0].clone().add(v[1]).add(v[2]).multiplyScalar(1 / 3);
      if (c.y < o.bot - W * 0.1 || c.y > o.top + W * 0.1 || Math.abs(c.dot(o.right) - o.offX) > W * 0.8 || c.dot(o.front) < o.depth - W * 1.3) continue;
      const nrm = new THREE.Vector3().subVectors(v[1], v[0]).cross(new THREE.Vector3().subVectors(v[2], v[0])); if (nrm.lengthSq() < 1e-24) continue;
      tris.push({ m, mi, t, ids, a: v[0].clone(), b: v[1].clone(), c: v[2].clone(), cen: c, nrm: nrm.normalize(), col: undefined });
    }
  });
  const col = (x) => (x.col === undefined ? (x.col = triColor(x.m, x.ids, x.t)) : x.col);
  for (const x of tris) {
    if (Math.abs(x.cen.dot(o.right) - o.offX) > W * 0.55 || x.cen.y < o.bot || x.cen.y > o.top || x.cen.dot(o.front) < o.depth - W * 0.5) continue;
    const cx = col(x); if (!cx || colDist(cx, o.skin) < 0.15) continue;   // (skin-coloured bits stay)
    // the head's skin surface just behind it, or just in front of it (a block half sunk in the head: its sides and back are inside)
    let found = false;
    for (const [sg, j] of [[-1, 0], [1, 0], [-1, 1], [1, 1]]) {   // (j: a hair to the side, in case the line runs right along an edge)
      ray.set(x.cen.clone().addScaledVector(o.front, 0.002 * W * sg).addScaledVector(o.right, 0.004 * W * j).add(new THREE.Vector3(0, 0.003 * W * j, 0)), sg > 0 ? o.front.clone() : o.front.clone().negate());
      for (const y of tris) {
        if (y === x || y.nrm.dot(o.front) < 0.3) continue;   // (only a surface that faces the front: the head under the block)
        if (!ray.intersectTriangle(y.a, y.b, y.c, false, hp) || hp.distanceTo(ray.origin) > 0.3 * W) continue;
        const cy = col(y); if (cy && colDist(cy, o.skin) < 0.15) { found = true; break; }
      }
      if (found) break;
    }
    if (found) { if (!hide.has(x.mi)) hide.set(x.mi, new Set()); hide.get(x.mi).add(x.t); }
  }
  // (safety: the head itself must still be there in the middle of the face — otherwise nothing is hidden)
  for (const [dx, dy] of [[0, 0], [-0.2, 0], [0.2, 0], [0, 0.2], [0, -0.2]]) {
    ray.set(new THREE.Vector3(0, (o.bot + o.top) / 2 + dy * (o.top - o.bot), 0).addScaledVector(o.right, o.offX + dx * W).addScaledVector(o.front, o.depth + W), o.front.clone().negate());
    if (!tris.some((y) => !(hide.get(y.mi) || new Set()).has(y.t) && ray.intersectTriangle(y.a, y.b, y.c, false, hp))) return new Map();
  }
  return hide;
}
/** the same mesh without some triangles (they become empty points): for the decals, and to hide the model's old 3D face */
function withoutTris(g, set) {
  const n = (g.index ? g.index.count : g.attributes.position.count) / 3, arr = new (g.attributes.position.count > 65535 ? Uint32Array : Uint16Array)(n * 3);
  for (let t = 0; t < n; t++) { const ids = triIds(g, t), gone = set.has(t); for (let k = 0; k < 3; k++) arr[t * 3 + k] = gone ? ids[0] : ids[k]; }
  const g2 = new THREE.BufferGeometry(); for (const k in g.attributes) g2.setAttribute(k, g.attributes[k]);
  g2.morphAttributes = g.morphAttributes; g2.morphTargetsRelative = g.morphTargetsRelative; for (const x of g.groups) g2.addGroup(x.start, x.count, x.materialIndex);
  g2.setIndex(new THREE.BufferAttribute(arr, 1)); g2.boundingBox = g.boundingBox; g2.boundingSphere = g.boundingSphere; return g2;
}
/** where the face goes on this character (measured once per character + settings) */
function facePlace(rig, fs, rotDeg, memo) {
  const bx = fs.box && fs.box.w > 0 ? fs.box : null;   // 🦴 a face box drawn in the Rig Studio app (parts of the height)
  const key = 'face:' + [fs.y, fs.x, fs.s, rotDeg, bx ? [bx.x, bx.y, bx.w, bx.h].join('/') : ''].join(',');
  if (memo && memo[key]) return memo[key];
  const g = rig.group, par = g.parent, keep = [g.position.clone(), g.quaternion.clone(), g.scale.clone()];
  if (par) par.remove(g); g.position.set(0, 0, 0); g.quaternion.identity(); g.scale.setScalar(1); g.updateMatrixWorld(true);
  const H = rig.H, neckY = rig.cut.neck * H, r = (rotDeg || 0) * Math.PI / 180;
  const front = new THREE.Vector3(-Math.sin(r), 0, Math.cos(r)), right = new THREE.Vector3(Math.cos(r), 0, Math.sin(r)), far = Math.max(rig.size.x, rig.size.z, H) * 2;
  const rc = new THREE.Raycaster(), meshes = rig.meshes;
  const shoot = (o, dir) => { rc.set(o, dir); return rc.intersectObjects(meshes, false)[0] || null; };
  const side = (sg, y) => shoot(new THREE.Vector3(0, y, 0).addScaledVector(right, sg * far), right.clone().multiplyScalar(-sg));
  // 🎩 where the head itself ends: going up from the neck, a hat's brim or big hair makes the outline suddenly wider,
  //    and a fringe or a cap's peak sticks out in front — once the head has been going for a while, that is not the head any more
  //    …and where it starts: the neck bone can sit inside the body, so the body's top (wider) or a thin neck (narrower) comes first
  let top = H, bot = neckY;
  if (!bx) {
    const N = 40, step = (H - neckY) / N; let start = null, pw = 0, pd = null;
    for (let k = 1; k < N; k++) {
      const y = neckY + k * step, a = side(1, y), b = side(-1, y);
      if (!a || !b) { if (start != null) { top = y - step / 2; break; } continue; }
      const w = a.point.dot(right) - b.point.dot(right), f = shoot(new THREE.Vector3(0, y, 0).addScaledVector(front, far), front.clone().negate()), d = f ? f.point.dot(front) : null;
      if (start == null) start = y;
      else if (w > pw * 1.25) { if (y - start < 0.5 * pw) start = y; else { top = y - step / 2; break; } }   // (a thin neck → the head: the head starts here)
      else if (w < pw * 0.8 && y - start < 0.6 * pw) start = y;   // (the body's top → the head: the head starts here)
      else if (d != null && pd != null && d - pd > 0.15 * pw && y - start >= 0.6 * pw) { top = y - step / 2; break; }
      pw = w; pd = d;
    }
    if (start != null) bot = Math.max(neckY, start - step / 2);
    if (top - bot < 0.25 * (H - neckY)) { top = H; bot = neckY; }   // (nothing sensible found: the old way)
  }
  let headH = bx ? bx.h * H * 1.12 / 0.92 : Math.max(1e-4, top - bot);
  const cy = bx ? bx.y * H : (bot + top) / 2 + (fs.y || 0) * headH;
  const sideX = (sg) => { const h = shoot(new THREE.Vector3(0, cy, 0).addScaledVector(right, sg * far), right.clone().multiplyScalar(-sg)); return h ? h.point.dot(right) : sg * rig.size.x * 0.15; };
  const headW = bx ? bx.w * H / 0.88 : Math.max(headH * 0.4, Math.abs(sideX(1) - sideX(-1)));
  const offX = bx ? bx.x * H : (fs.x || 0) * headW;
  const at = (dx, dy) => shoot(new THREE.Vector3(0, cy + dy, 0).addScaledVector(right, offX + dx).addScaledVector(front, far), front.clone().negate());
  const hit = at(0, 0);
  let out = null;
  if (hit) {
    // skin colour: the head's own colour (picture × material colour × vertex colour) at many spots around the lower EDGE of the face
    // and on the cheeks — not the middle (the model's old face) and not the top (a hat, a cap, hair). The hands vote too
    // (they are mostly bare skin). The most common colour wins.
    const pts = [];
    for (const [rr, n] of [[0.47, 32], [0.42, 24]]) for (let k = 0; k < n; k++) { const a = k / n * Math.PI * 2; if (Math.sin(a) > 0.35) continue; pts.push(at(Math.cos(a) * headW * rr, Math.sin(a) * headH * rr)); }
    for (const sg of [1, -1]) for (const dy of [-0.25, -0.12, 0, 0.1]) pts.push(side(sg, cy + dy * headH));
    const cols = pts.filter((h) => h && h.point.y > bot + headH * 0.05 && h.point.y < top).map(surfaceColor).filter(Boolean).map((c) => ({ c, w: 1 }));
    for (const hb of rig.hands || []) {   // 🖐 just below the wrist, from the front
      const p = hb.getWorldPosition(new THREE.Vector3()), h = shoot(p.clone().add(new THREE.Vector3(0, -0.035 * H, 0)).addScaledVector(front, far), front.clone().negate());
      const c = h && h.point.y < p.y + 0.02 * H && h.point.y > p.y - 0.12 * H ? surfaceColor(h) : null;
      if (c) cols.push({ c, w: Math.max(2, cols.length * 0.2) });
    }
    const skin = mostCommon(cols);
    const hide = skin ? faceStickers(meshes, { bot, top, offX, right, front, headW, depth: hit.point.dot(front), skin }) : new Map();
    const n = hit.face ? hit.face.normal.clone().transformDirection(hit.object.matrixWorld).normalize() : front.clone();
    if (n.dot(front) < 0.3) n.copy(front);   // a slanted spot: project straight from the front
    const ori = new THREE.Euler().setFromRotationMatrix(new THREE.Matrix4().lookAt(hit.point.clone().add(n), hit.point, new THREE.Vector3(0, 1, 0)));
    const inv = new THREE.Matrix4().copy(rig.head.matrixWorld).invert();
    // (the bits of the head that turn away from the front are left out: there the picture would be pulled long, like it sticks out)
    const mi = meshes.indexOf(hit.object), proj = hide.has(mi) ? Object.assign(new THREE.Mesh(withoutTris(hit.object.geometry, hide.get(mi))), { matrixWorld: hit.object.matrixWorld.clone() }) : hit.object;
    const mk = (size, min) => { const geo = new DecalGeometry(proj, hit.point, ori, size), N = geo.attributes.normal, keep = [];
      for (let t = 0; t < N.count / 3; t++) { let d = 0; for (let k = t * 3; k < t * 3 + 3; k++) d += N.getX(k) * n.x + N.getY(k) * n.y + N.getZ(k) * n.z; if (d / 3 >= min) keep.push(t * 3, t * 3 + 1, t * 3 + 2); }
      if (keep.length < N.count) geo.setIndex(keep);
      geo.applyMatrix4(inv); return geo; };
    const s = fs.s || 1;
    const hm = matOf(hit);
    out = { hide, skin, mat: { metalness: (hm && hm.metalness) || 0, emissive: hm && hm.emissive ? hm.emissive.clone().multiplyScalar(hm.emissiveIntensity ?? 1) : null, env: (hm && hm.envMapIntensity) ?? 1 }, patch: mk(new THREE.Vector3(headW * 0.98 * s, headH * 0.92 * s, headW * 0.7), 0.2), face: mk(new THREE.Vector3(headW * 0.88 * s, headW * 0.88 * s, headW * 0.7), 0.3), rough: (hit.object.material && hit.object.material.roughness) ?? 0.7 };
  }
  g.position.copy(keep[0]); g.quaternion.copy(keep[1]); g.scale.copy(keep[2]); if (par) par.add(g); g.updateMatrixWorld(true);
  if (memo) memo[key] = out;
  return out;
}
/** 😀 put a face on the head. faces = {normal:[url…], kick:[…], …} (Admin → Faces). Returns {set(expr)} or null (no faces / switched off) */
export function addFace(rig, ch, faces, memo) {
  const fs = Object.assign({ on: true, y: 0, x: 0, s: 1, skin: '', cover: true }, ch.face || {});
  if (!fs.on || !faces) return null;
  const all = FACE_EXPR.flatMap((e) => faces[e] || []);
  if (!all.length) return null;
  const pl = facePlace(rig, fs, ch.rot || 0, memo);
  if (!pl) return null;
  // this player's faces: one from each group (another mix every time a team is built)
  const mine = {};
  for (const e of FACE_EXPR) { const L = faces[e] || []; if (L.length) mine[e] = L[Math.floor(Math.random() * L.length)]; }
  const urlOf = (e) => { for (const x of FACE_FALL[e] || [e]) if (mine[x]) return mine[x]; return mine.normal || all[0]; };
  Object.values(mine).forEach(faceTex);   // start loading now, so they are ready when the moment comes
  if (fs.cover && pl.hide) pl.hide.forEach((set, mi) => { const m = rig.meshes[mi]; if (m && set.size) m.geometry = withoutTris(m.geometry, set); });   // 🧽 (this player's copy only)
  if (fs.cover) {
    const col = fs.skin ? new THREE.Color(fs.skin) : pl.skin ? pl.skin.clone() : new THREE.Color('#e9c27b');
    const pm = new THREE.MeshStandardMaterial({ map: soft(), color: col, transparent: true, depthWrite: false, polygonOffset: true, polygonOffsetFactor: -2, polygonOffsetUnits: -2, roughness: pl.rough, metalness: pl.mat.metalness, envMapIntensity: pl.mat.env });
    if (pl.mat.emissive) pm.emissive.copy(pl.mat.emissive);   // the same shine and glow as the head itself
    const patch = new THREE.Mesh(pl.patch, pm); patch.renderOrder = 2; patch.frustumCulled = false; rig.head.add(patch);
  }
  const fm = new THREE.MeshStandardMaterial({ map: faceTex(urlOf('normal')), transparent: true, depthWrite: false, polygonOffset: true, polygonOffsetFactor: -4, polygonOffsetUnits: -4, roughness: pl.rough, metalness: pl.mat.metalness, envMapIntensity: pl.mat.env });
  const mesh = new THREE.Mesh(pl.face, fm); mesh.renderOrder = 3; mesh.frustumCulled = false; rig.head.add(mesh);
  let cur = 'normal';
  const skinHex = fs.skin || (pl.skin ? '#' + pl.skin.getHexString() : '');
  return { mesh, mine, skinHex, get: () => cur, set(e) { if (e === cur) return; cur = e; fm.map = faceTex(urlOf(e)); } };
}
/** which face a player shows at time t of a play: kicking 😤 · ball close to the cup 😮 · after the touch: winner 😄, the others 😱 then 😢 */
export function faceMood({ t, kicks = [], touchT = null, won = false, back = false }) {
  if (back || t == null || !Number.isFinite(t)) return 'normal';
  for (const k of kicks) if (t > k - 0.35 && t < k + 0.3) return 'kick';
  if (touchT != null && t >= touchT) return won ? 'happy' : t - touchT < 0.9 ? 'shock' : 'sad';
  if (touchT != null && t > touchT - 0.7) return 'surprise';
  return 'normal';
}

const loader = new GLTFLoader();
const cache = new Map();   // url → Promise<gltf>
export const loadModel = (url) => { if (!cache.has(url)) cache.set(url, new Promise((ok, no) => loader.load(url, ok, undefined, no))); return cache.get(url); };

// 🎉 after the cup is touched every player celebrates in his OWN way: a different style each (shuffled every round)
export const CHEERS = ['hop', 'star', 'pump', 'spin', 'plane', 'lasso', 'sway', 'disco'];
export const CHEER_NAMES = { hop: 'পা ফাঁক লাফ', star: 'স্টার জাম্প', pump: 'হাঁটু তোলা + ঘুষি', spin: 'ঘুরে লাফ', plane: 'উড়োজাহাজ', lasso: 'হাত ঘোরানো', sway: 'দুই হাত দোলানো', disco: 'ডিস্কো' };
const cheerSm = (a, b, x) => { const t = Math.min(1, Math.max(0, (x - a) / (b - a))); return t * t * (3 - 2 * t); };
/** the pose of style `k`, `s` seconds after the touch, for player `i`. Turns in radians; per side: [0] = the -x side, [1] = the +x side.
 *  arm: [swing (− = forward / up the front), out (raise to the side: 2.5 = over the head), elbow bend, turn about the upright]
 *  leg: [swing (− = forward), out (apart), knee bend] · y: lift (× the player's height) · spin / lean / roll: the whole body */
export function cheerPose(k, s, i) {
  const P = { y: 0, spin: 0, lean: 0, roll: 0, arm: [[0, 0, 0.2, 0], [0, 0, 0.2, 0]], leg: [[0, 0, 0.1], [0, 0, 0.1]] }, one = i % 2;
  if (k === 'star') {   // ⭐ jumping jacks: arms up + legs wide, then together, a small hop each time
    const ph = s * 7 + i * 1.1, open = (1 - Math.cos(ph)) / 2, air = Math.abs(Math.sin(ph));
    P.y = air * 0.07;
    for (const d of [0, 1]) { P.arm[d] = [0, 0.2 + open * 2.8, 0.12, 0]; P.leg[d] = [0, 0.04 + open * 0.42, 0.12 + (1 - air) * 0.35]; }
  } else if (k === 'pump') {   // 👊 running on the spot with high knees, one fist punching the sky
    const ph = s * 11 + i, a = Math.sin(ph), pu = Math.max(0, Math.sin(s * 8 + i));
    P.y = 0.01 + Math.abs(Math.cos(ph)) * 0.045; P.lean = 0.05; P.spin = Math.sin(s * 2.5 + i) * 0.25;
    P.leg[0] = [-1.2 * Math.max(0, a), 0.06, 0.1 + 1.9 * Math.max(0, a)]; P.leg[1] = [-1.2 * Math.max(0, -a), 0.06, 0.1 + 1.9 * Math.max(0, -a)];
    P.arm[one] = [-(2.3 + 0.6 * pu), 0.25, 1.1 * (1 - pu), 0]; P.arm[1 - one] = [(one ? a : -a) * 0.8, 0.12, 1.3, 0];
  } else if (k === 'spin') {   // 🌀 crouch, jump, a whole turn in the air, land soft
    const C = 1.3, u = ((s + i * 0.37) % C) / C;
    const air = u > 0.2 && u < 0.8 ? Math.sin((u - 0.2) / 0.6 * Math.PI) : 0, crouch = u < 0.2 ? Math.sin(u / 0.2 * Math.PI) : u > 0.8 ? Math.sin((u - 0.8) / 0.2 * Math.PI) * 0.8 : 0;
    P.y = air * 0.22 - crouch * 0.04; P.spin = Math.PI * 2 * cheerSm(0.24, 0.78, u); P.lean = crouch * 0.18;
    for (const d of [0, 1]) { P.arm[d] = [crouch * 0.7, 0.25 + air * 2.4, 0.3 + air * 0.6, 0]; P.leg[d] = [-air * 0.55 - crouch * 0.45, 0.06, air * 1.2 + crouch * 1.1]; }
  } else if (k === 'plane') {   // ✈️ arms out like wings, tilting and turning, quick little steps
    const r = Math.sin(s * 3.6 + i), st = Math.sin(s * 12 + i);
    P.roll = r * 0.2; P.spin = Math.sin(s * 1.5 + i) * 0.8; P.lean = 0.14; P.y = Math.abs(Math.cos(s * 12 + i)) * 0.03;
    P.arm[0] = [0, 1.5 - r * 0.15, 0.05, 0]; P.arm[1] = [0, 1.5 + r * 0.15, 0.05, 0];
    P.leg[0] = [-0.55 * Math.max(0, st), 0.05, 0.1 + 0.9 * Math.max(0, st)]; P.leg[1] = [-0.55 * Math.max(0, -st), 0.05, 0.1 + 0.9 * Math.max(0, -st)];
  } else if (k === 'lasso') {   // 🔄 one arm whirls round over the head (like a shirt), the other hand on the hip, bouncing
    const b = Math.abs(Math.sin(s * 8 + i));
    P.y = b * 0.04; P.spin = Math.sin(s * 2 + i) * 0.4;
    P.arm[one] = [0, 2.8, 0.3, s * 13]; P.arm[1 - one] = [0.15, 0.6, 1.5, 0];
    for (const d of [0, 1]) P.leg[d] = [-0.1 - (1 - b) * 0.15, 0.1, 0.2 + (1 - b) * 0.35];
  } else if (k === 'sway') {   // 🙌 both arms up, swaying left and right together, knees bouncing
    const w = Math.sin(s * 4 + i), b = Math.abs(Math.sin(s * 8 + i));
    P.roll = w * 0.08; P.y = b * 0.025;
    P.arm[0] = [0, 2.75 + w * 0.45, 0.15, 0]; P.arm[1] = [0, 2.75 - w * 0.45, 0.15, 0];
    for (const d of [0, 1]) P.leg[d] = [0, 0.1, 0.15 + (1 - b) * 0.25];
  } else if (k === 'disco') {   // 🕺 one arm points up high, then down across the body; the other hand on the hip
    const d5 = Math.sin(s * 4.5 + i), o = (d5 + 1) / 2, b = Math.abs(Math.sin(s * 9 + i));
    P.spin = d5 * 0.3; P.y = b * 0.02;
    P.arm[one] = [-0.5 * (1 - o), -0.4 + 2.8 * o, 0.05, 0]; P.arm[1 - one] = [0.25, 0.55, 1.6, 0];
    for (const d of [0, 1]) P.leg[d] = [d === one ? -0.3 * (1 - o) : 0, 0.1, 0.2 + b * 0.3];
  } else {   // 🦘 hop: legs apart in the air, one knee tucks higher (they swap every hop), arms up
    const ph = s * 9 + i * 1.3, hop = Math.abs(Math.sin(ph)), land = 1 - hop, hi = Math.sin(ph) >= 0 ? 0 : 1;
    P.y = hop * 0.17; P.spin = Math.sin(s * 5 + i) * 0.35; P.lean = land * 0.08;
    for (const d of [0, 1]) { const up = hop * (d === hi ? 1 : 0.4);
      P.arm[d] = [0, 2.5 + Math.sin(ph * 2 + d) * 0.35, 0.3 + hop * 0.3, 0];
      P.leg[d] = [-(0.15 + 0.75 * up) + land * 0.1, 0.12 + 0.3 * hop, 0.25 + 1.3 * up + land * 0.35]; }
  }
  return P;
}
/** a fresh mix of styles for one round (no two players the same while there are enough styles) */
export function cheerMix() { const a = CHEERS.slice(); for (let j = a.length - 1; j > 0; j--) { const r = Math.floor(Math.random() * (j + 1)); [a[j], a[r]] = [a[r], a[j]]; } return a; }
// the flag / card / name above a player are flat sheets right in its group: they stay put (still easy to read), the rest turns with the cheer
function cheerBody(pl) {
  if (pl.body) return pl.body;
  const b = new THREE.Group(); b.name = 'cheerBody';
  for (const o of pl.p.children.slice()) if (!(o.isSprite || (o.isMesh && o.geometry && o.geometry.type === 'PlaneGeometry'))) b.add(o);
  pl.p.add(b); return (pl.body = b);
}
/** 🎉 put game player `pl` (p, legL/R, armL/R and, for a character, its rig) in cheer style `k`; `go` 0…1 blends it in / out */
export function cheer(pl, k, s, i, go) {
  const P = cheerPose(k, s, i), H = GAME_H * (pl.p.scale.y || 1), arms = [pl.armL, pl.armR], legs = [pl.legL, pl.legR];
  pl.p.position.y = P.y * H * go; pl.p.rotation.set(0, 0, 0); cheerBody(pl).rotation.set(P.lean * go, P.spin * go, P.roll * go);
  for (const d of [0, 1]) {   // the games' L side is the -x side: "out" turns it the other way round
    const sg = d ? 1 : -1, a = P.arm[d], l = P.leg[d];
    if (arms[d]) arms[d].rotation.set(a[0] * go, a[3] * sg * go, a[1] * sg * go);
    if (legs[d]) legs[d].rotation.set(l[0] * go, 0, l[1] * sg * go);
  }
  if (pl.rig) { pl.rig.tuck = [P.leg[0][2] * go, P.leg[1][2] * go]; pl.rig.bend = [P.arm[0][2] * go, P.arm[1][2] * go]; }
}
/** the cheer is over (a new play / the rewind): the body stands straight again, the knees and elbows follow the legs and arms again */
export function cheerEnd(pl) {
  pl.p.rotation.x = 0; pl.p.rotation.z = 0; if (pl.body) pl.body.rotation.set(0, 0, 0);
  for (const o of [pl.armL, pl.armR, pl.legL, pl.legR]) if (o) { o.rotation.y = 0; o.rotation.z = 0; }
  if (pl.rig) pl.rig.tuck = pl.rig.bend = null;
}

/** one character, ready to stand in for a player: fitted to the game's player height, its size / turn / lift from Admin */
/** 🦴 a character made in the Rig Studio app already has 21 bones (Mixamo names). Use them: the games turn the same 4 bones as always
 *  (legs + arms), and the elbows / knees / chest follow by themselves, so kicks and jumps look less stiff. */
export function isStudio(scene) { let y = false; scene.traverse((o) => { if (o.userData && o.userData.rigStudio) y = true; }); return y; }
/** 🦴 a file that already has a skeleton the games can turn directly: bones named like Mixamo (Hips, LeftArm…) or Roblox R15 / R6
 *  (LowerTorso, LeftUpperArm… / Torso, "Left Arm"…) that stand straight at rest (no turned bones). Returns 'full' | 'r15' | 'r6' or null */
export function ownSkeleton(scene) {
  const names = new Set(); let straight = true, skinned = false;
  scene.traverse((o) => { if (o.isSkinnedMesh) skinned = true; if (o.isBone) { names.add(String(o.name).toLowerCase().replace(/[^a-z0-9]/g, '')); if (Math.abs(o.quaternion.w) < 0.999) straight = false; } });
  if (!skinned || !straight) return null;
  const has = (...n) => n.every((x) => names.has(x));
  if (has('hips', 'leftarm', 'rightarm', 'leftupleg', 'rightupleg', 'head')) return 'full';
  if (has('lowertorso', 'leftupperarm', 'rightupperarm', 'leftupperleg', 'rightupperleg', 'head')) return 'r15';
  if (has('torso', 'leftarm', 'rightarm', 'leftleg', 'rightleg', 'head')) return 'r6';
  return null;
}
// the bones each Rig Studio rig type uses (🦴 Full 21 = Mixamo names, 🟦 R15 / 🟥 R6 = Roblox names; "Left Arm" is loaded as "Left_Arm")
const STUDIO_NAMES = {
  full: { Hips: 'Hips', Spine: 'Spine', Neck: 'Neck', Head: 'Head', LeftArm: 'LeftArm', RightArm: 'RightArm', LeftForeArm: 'LeftForeArm', RightForeArm: 'RightForeArm', LeftUpLeg: 'LeftUpLeg', RightUpLeg: 'RightUpLeg', LeftLeg: 'LeftLeg', RightLeg: 'RightLeg', LeftFoot: 'LeftFoot', RightFoot: 'RightFoot' },
  r15: { Hips: 'LowerTorso', Spine: 'UpperTorso', Neck: 'Head', Head: 'Head', LeftArm: 'LeftUpperArm', RightArm: 'RightUpperArm', LeftForeArm: 'LeftLowerArm', RightForeArm: 'RightLowerArm', LeftUpLeg: 'LeftUpperLeg', RightUpLeg: 'RightUpperLeg', LeftLeg: 'LeftLowerLeg', RightLeg: 'RightLowerLeg', LeftFoot: 'LeftFoot', RightFoot: 'RightFoot' },
  r6: { Hips: 'Torso', Spine: 'Torso', Neck: 'Head', Head: 'Head', LeftArm: 'Left Arm', RightArm: 'Right Arm', LeftUpLeg: 'Left Leg', RightUpLeg: 'Right Leg' },
};
export function studioRig(scene, kind) {
  const c = scene.clone(true), byName = {}, meshes = [];
  let type = kind || 'full'; scene.traverse((o) => { if (o.userData && o.userData.rigStudio && o.userData.rigStudio.rig) type = o.userData.rigStudio.rig; });
  const key = (n) => String(n).toLowerCase().replace(/[^a-z0-9]/g, '');
  c.traverse((o) => { if (o.isBone) byName[key(o.name)] = o; });
  c.traverse((o) => { if (o.isSkinnedMesh) { o.bind(new THREE.Skeleton(o.skeleton.bones.map((b) => byName[key(b.name)]), o.skeleton.boneInverses), o.bindMatrix); o.frustumCulled = false; o.castShadow = true; meshes.push(o); } });
  const N = STUDIO_NAMES[type] || STUDIO_NAMES.full, B = {};
  for (const k in N) if (byName[key(N[k])]) B[k] = byName[key(N[k])];
  if (!B.Hips || !B.LeftArm || !B.RightUpLeg || !B.Head) return null;
  const group = new THREE.Group(); group.add(c); group.updateMatrixWorld(true);
  const box = new THREE.Box3(); for (const m of meshes) { m.geometry.computeBoundingBox(); box.union(m.geometry.boundingBox.clone().applyMatrix4(m.matrixWorld)); }
  const size = box.getSize(new THREE.Vector3()), H = size.y || 1.8, w = (b) => b.getWorldPosition(new THREE.Vector3());
  c.position.y -= box.min.y;
  // the games' legL / armL are on the -x side (the character's right)
  const rig = { hands: ['lefthand', 'righthand'].map((k) => byName[k]).filter(Boolean), group, meshes, root: B.Hips, hips: B.Hips, spine: B.Spine || B.Hips, head: B.Head, legL: B.RightUpLeg, legR: B.LeftUpLeg, armL: B.RightArm, armR: B.LeftArm, H, size, studio: B, type,
    cut: { hip: (w(B.Hips).y - box.min.y) / H, neck: (w(B.Neck || B.Head).y - box.min.y) / H, torso: Math.abs(w(B.LeftArm).x) / (size.x / 2 || 1) } };
  // the elbows, knees and chest follow the 4 bones the games move (every frame, just before the picture is made)
  const up = group.updateMatrixWorld.bind(group), cl = THREE.MathUtils.clamp;
  group.updateMatrixWorld = (force) => {
    // (🎉 while cheering, rig.tuck / rig.bend give the knees / elbows directly: [the games' L side, R side])
    if (rig.follow !== false) for (const [th, kn, ft, gi] of [['LeftUpLeg', 'LeftLeg', 'LeftFoot', 1], ['RightUpLeg', 'RightLeg', 'RightFoot', 0]]) if (B[kn]) {
      const a = B[th].rotation.x;   // leg swung back (+) → the knee bends; swung forward → it straightens for the kick
      B[kn].rotation.x = rig.tuck ? rig.tuck[gi] : cl(a * 1.25, 0, 1.6) + 0.04; if (B[ft]) B[ft].rotation.x = rig.tuck ? 0 : -cl(a * 0.35, -0.3, 0.5);
    }
    if (rig.follow !== false) for (const [ar, fa, gi] of [['LeftArm', 'LeftForeArm', 1], ['RightArm', 'RightForeArm', 0]]) if (B[fa]) {
      const a = B[ar].rotation; B[fa].rotation.x = rig.bend ? -rig.bend[gi] : -cl(0.18 + Math.abs(a.x) * 0.45 + Math.abs(a.z) * 0.25, 0, 1.5);
    }
    up(force);
  };
  return rig;
}

/** 🧱 a Block Studio character (made in the panel, no file): smooth R15 or classic R6 */
function makeBlock(ch, faces) {
  const bc = buildBlock({ rig: ch.block.rig, colors: ch.block.colors, hair: ch.block.hair }), B = bc.B, group = new THREE.Group(); group.add(bc.root);
  // the games' legL / armL are on the -x side (the character's right)
  const rig = { group, meshes: bc.meshes, root: B.hips, hips: B.hips, spine: B.chest, head: B.neck, legL: B.legR, legR: B.legL, armL: B.armR, armR: B.armL, H: bc.H, size: bc.size, block: bc,
    cut: { hip: 2 / bc.H, neck: 4 / bc.H, torso: 0.5 } };
  if (bc.kind === 'r15') {   // the knees and elbows follow the 4 parts the games turn (every frame, just before the picture)
    const up = group.updateMatrixWorld.bind(group), cl = THREE.MathUtils.clamp;
    group.updateMatrixWorld = (force) => {
      for (const sd of ['L', 'R']) {
        const gi = sd === 'L' ? 1 : 0;   // (the block's L side is the games' R side; 🎉 rig.tuck / rig.bend: knees / elbows set by the cheer)
        const a = B['leg' + sd].rotation.x; B['knee' + sd].rotation.x = rig.tuck ? rig.tuck[gi] : cl(a * 1.25, 0, 1.6) + 0.04;
        const r = B['arm' + sd].rotation; B['elbow' + sd].rotation.x = rig.bend ? -rig.bend[gi] : -cl(0.18 + Math.abs(r.x) * 0.45 + Math.abs(r.z) * 0.25, 0, 1.5);
      }
      up(force);
    };
  }
  // 😀 the face: its own chosen face when calm; the Faces library (a mix per player) or the drawn faces for the other moments
  const fixed = ch.block.face ? faceTex(ch.block.face) : null, mine = {};
  if (faces) for (const e of FACE_EXPR) { const L = faces[e] || []; if (L.length) mine[e] = L[Math.floor(Math.random() * L.length)]; }
  const texOf = (e) => { if (e === 'normal' && fixed) return fixed; for (const x of FACE_FALL[e] || [e]) if (mine[x]) return faceTex(mine[x]); return drawnFace(e); };
  let cur = ''; const face = { mine, get: () => cur, set(e) { if (e === cur) return; cur = e; bc.setFace(texOf(e)); } }; face.set('normal');
  const s = GAME_H / bc.H * (ch.scale || 1);   // as tall as a normal player (Block Studio → size)
  const holder = new THREE.Group(); group.scale.setScalar(s); group.rotation.y = (ch.rot || 0) * Math.PI / 180; holder.add(group);
  return { holder, rig, face, top: bc.H * s };
}

export function makeCharacter(gltf, ch, faces) {
  if (ch && ch.block) return makeBlock(ch, faces);
  const key = JSON.stringify(ch.rig || {}); gltf.userData.rigMemo = gltf.userData.rigMemo || {}; const memo = gltf.userData.rigMemo[key] = gltf.userData.rigMemo[key] || {};
  if (gltf.userData.studio === undefined) gltf.userData.studio = isStudio(gltf.scene) ? 'studio' : ownSkeleton(gltf.scene);   // its own bones when it has usable ones
  const rig = (gltf.userData.studio && studioRig(gltf.scene, gltf.userData.studio === 'studio' ? null : gltf.userData.studio)) || autoRig(gltf.scene.clone(true), Object.assign({}, ch.rig || {}, { _memo: memo }));
  if (!rig) return null;
  const face = addFace(rig, ch, faces, memo);   // 😀 a face picture (it has its own eyes: no blinking lids then)
  if (!face) addEyes(rig, ch);
  const s = (rig.studio ? GAME_H / rig.H : Math.min(GAME_H / rig.H, 1.75 / (rig.size.x || 1))) * (ch.scale || 1);   // as tall as a player (a model without bones: never wider than the room between two players)
  const holder = new THREE.Group();
  rig.group.scale.setScalar(s); rig.group.rotation.y = (ch.rot || 0) * Math.PI / 180; rig.group.position.y = (ch.lift || 0) * GAME_H / PLAYER_H;
  holder.add(rig.group);
  return { holder, rig, face, top: rig.H * s + (ch.lift || 0) * GAME_H / PLAYER_H };
}

/* ---------- the games: which character stands at each flag (menu → 🧍 PLAYERS) ---------- */
export function charKit(game, opt = {}) {
  const KEY = 'fft_chars_' + game;
  let st = { on: false, slots: [], faces: true };
  try { st = Object.assign(st, JSON.parse(localStorage.getItem(KEY) || '{}')); } catch (e) { /* ignore */ }
  const save = () => { try { localStorage.setItem(KEY, JSON.stringify(st)); } catch (e) { /* ignore */ } };
  let list = [], models = new Map(), readyCbs = [], faces = null;
  const kit = {
    list: () => list,
    on: () => st.on && list.length > 0,
    pick(i) { if (!kit.on()) return null; const id = st.slots[i]; return list.find((c) => c.id === id) ? id : null; },
    /** the rigged character for slot i (null = the normal player: off, not chosen or still loading) */
    make(i) {
      const id = kit.pick(i); if (!id) return null;
      const g = models.get(id); if (!g) return null;
      return makeCharacter(g, list.find((c) => c.id === id), st.faces !== false ? faces : null);
    },
    /** 😀 set a player's face for this moment (see faceMood) — players without a face picture are skipped */
    mood(pl, m) { if (pl && pl.face) pl.face.set(typeof m === 'string' ? m : faceMood(m)); },
    hasFaces: () => !!faces && FACE_EXPR.some((e) => (faces[e] || []).length),
    onReady(cb) { readyCbs.push(cb); },
  };
  const fire = () => readyCbs.forEach((cb) => { try { cb(); } catch (e) { console.error(e); } });
  const loadChosen = () => {
    if (!kit.on()) return;
    const ids = [...new Set(st.slots.filter((id) => list.find((c) => c.id === id)))];
    let left = ids.filter((id) => !models.has(id)).length;
    if (ui.msg) ui.msg.textContent = left ? `⏳ loading ${left} character(s)…` : '';
    ids.forEach((id) => { if (models.has(id)) return; const c = list.find((x) => x.id === id);
      if (c.block) { models.set(id, { block: true }); left--; return; }   // 🧱 built here, nothing to download
      loadModel(c.url).then((g) => { models.set(id, g); if (--left <= 0 && ui.msg) ui.msg.textContent = ''; fire(); })
        .catch(() => { if (ui.msg) ui.msg.textContent = '⚠️ ' + c.name + ' could not be loaded'; }); });
    if (!left) fire();
  };

  // ---- the menu part (put into the game's menu card, before START) ----
  const ui = {};
  const css = `.ck3{border:1px solid #2a3a70;border-radius:12px;padding:10px;margin:8px 0;background:#0e1530}
  .ck3 h4{margin:0 0 6px;color:#ffd43b;font:800 15px system-ui,sans-serif}.ck3 .seg{display:flex;gap:4px;background:#0b1230;border-radius:10px;padding:3px;margin-bottom:8px}
  .ck3 .seg button{flex:1;border:0;border-radius:8px;padding:8px 4px;background:transparent;color:#9fb0d6;font:700 13px system-ui,sans-serif;cursor:pointer}.ck3 .seg button.on{background:#f5b400;color:#1a1400}
  .ck3 .sl{display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:6px}.ck3 .it{display:flex;align-items:center;gap:6px;background:#0b1230;border:1px solid #2a3a70;border-radius:10px;padding:4px 6px}
  .ck3 .it img{width:30px;height:40px;object-fit:contain;border-radius:6px;background:#141b35;flex:none}.ck3 .it span{font:600 11px system-ui,sans-serif;color:#9fb0d6;display:block}
  .ck3 .it select{width:100%;background:#121a35;color:#fff;border:1px solid #2a3a70;border-radius:6px;padding:3px;font-size:12px}.ck3 .bt{display:flex;gap:6px;margin-top:8px}
  .ck3 .bt button{flex:1;border:1px solid #2f4290;border-radius:9px;background:#1d2a5a;color:#fff;padding:7px;font:700 12px system-ui,sans-serif;cursor:pointer}.ck3 .m{font:12px system-ui,sans-serif;color:#9fb0d6;margin-top:6px}`;
  const slotsInfo = () => (opt.slots ? opt.slots() : []);   // [{label}] — one per player
  const thumb = (id) => { const c = list.find((x) => x.id === id); return c && c.thumbUrl ? c.thumbUrl : c && c.thumb ? `/api/charfile.php?id=${c.id}&thumb=1&v=${c.v || 0}` : ''; };
  const draw = () => {
    if (!ui.box) return;
    const S = slotsInfo();
    if (!list.length) {   // nothing uploaded for this game yet: say where to do it
      ui.box.innerHTML = `<h4>🧍 PLAYERS</h4><div class="seg"><button class="on">Normal players</button><button disabled style="opacity:.45">My 3D characters</button></div>
        <div class="m">No 3D characters for this game yet — Admin panel → <b>🧱 Block Studio</b> → make one and tick <b>🎮 use in the games</b> (or <b>Characters</b> → upload a .glb).</div>`;
      ui.msg = null; return;
    }
    ui.box.innerHTML = `<h4>🧍 PLAYERS</h4><div class="seg"><button data-m="0" class="${st.on ? '' : 'on'}">Normal players</button><button data-m="1" class="${st.on ? 'on' : ''}">My 3D characters</button></div>`
      + (st.on ? `<div class="sl">${S.map((s, i) => `<label class="it"><img src="${thumb(st.slots[i]) || 'data:,'}" alt=""><div style="flex:1;min-width:0"><span>${s.label}</span><select data-i="${i}"><option value="">— normal player —</option>${list.map((c) => `<option value="${c.id}" ${st.slots[i] === c.id ? 'selected' : ''}>${c.name.replace(/</g, '&lt;')}</option>`).join('')}</select></div></label>`).join('')}</div>
        <div class="bt"><button data-b="rnd">🎲 Random</button><button data-b="all">👯 Same for all</button></div>`
        + (kit.hasFaces() ? `<div class="seg" style="margin:8px 0 0"><button data-f="1" class="${st.faces !== false ? 'on' : ''}">😀 Faces that change</button><button data-f="0" class="${st.faces !== false ? '' : 'on'}">Their own face</button></div>` : '') : '') + '<div class="m"></div>';
    ui.msg = ui.box.querySelector('.m');
    ui.box.querySelectorAll('[data-m]').forEach((b) => b.addEventListener('click', () => { st.on = b.dataset.m === '1'; if (st.on && !st.slots.some(Boolean)) rnd(); save(); draw(); loadChosen(); fire(); }));
    ui.box.querySelectorAll('select[data-i]').forEach((s) => s.addEventListener('change', () => { st.slots[+s.dataset.i] = s.value; save(); draw(); loadChosen(); fire(); }));
    ui.box.querySelectorAll('[data-f]').forEach((b) => b.addEventListener('click', () => { st.faces = b.dataset.f === '1'; save(); draw(); fire(); }));
    const rb = ui.box.querySelector('[data-b=rnd]'); if (rb) rb.addEventListener('click', () => { rnd(); save(); draw(); loadChosen(); fire(); });
    const ab = ui.box.querySelector('[data-b=all]'); if (ab) ab.addEventListener('click', () => { const id = st.slots.find(Boolean) || (list[0] && list[0].id); st.slots = slotsInfo().map(() => id); save(); draw(); loadChosen(); fire(); });
  };
  const rnd = () => { const ids = list.map((c) => c.id).sort(() => Math.random() - 0.5); st.slots = slotsInfo().map((_, i) => ids[i % ids.length]); };
  kit.redraw = draw;   // the game calls it when the number of players / the flags change
  const facesP = fetch('/api/faces.php', { cache: 'no-store' }).then((r) => r.json()).then((j) => { faces = j.faces || null; }).catch(() => { /* no faces */ });
  fetch('/api/chars.php?game=' + encodeURIComponent(game), { cache: 'no-store' }).then((r) => r.json()).then(async (j) => {
    list = (j.chars || []);
    await facesP;
    const card = document.querySelector('.menu > .card');
    if (!card) return;
    const stl = document.createElement('style'); stl.textContent = css; document.head.appendChild(stl);
    ui.box = document.createElement('div'); ui.box.className = 'ck3';
    // near the TOP of the menu (right under 🔒 Lock / 🖥️ Desktop), so it is seen at once
    const bar = card.querySelector('.mt-bar'), h1 = card.querySelector('h1');
    const after = bar || (h1 && h1.nextElementSibling) || null;
    if (after && after.parentNode === card) after.after(ui.box); else card.prepend(ui.box);
    draw(); loadChosen();
  }).catch(() => { /* offline: normal players */ });
  return kit;
}
