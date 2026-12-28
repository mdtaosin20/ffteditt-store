// 🦴 Rig Studio core: load any 3D character, find its 21 joints, give it a skeleton (Mixamo names), bend it, test moves,
// copy Mixamo moves onto it, put a face spot on it, and save it as one .glb that the FFTEdit games understand.
import * as THREE from 'three';
import { GLTFLoader } from 'three/examples/jsm/loaders/GLTFLoader.js';
import { FBXLoader } from 'three/examples/jsm/loaders/FBXLoader.js';
import { OBJLoader } from 'three/examples/jsm/loaders/OBJLoader.js';
import { GLTFExporter } from 'three/examples/jsm/exporters/GLTFExporter.js';
import { DecalGeometry } from 'three/examples/jsm/geometries/DecalGeometry.js';

export { THREE };
export const H0 = 1.8;   // every character is made 1.8 m tall here (the games size it again)

// the 21 bones: name, parent
export const BONES = [
  ['Hips', null], ['Spine', 'Hips'], ['Spine1', 'Spine'], ['Neck', 'Spine1'], ['Head', 'Neck'],
  ['LeftShoulder', 'Spine1'], ['LeftArm', 'LeftShoulder'], ['LeftForeArm', 'LeftArm'], ['LeftHand', 'LeftForeArm'],
  ['RightShoulder', 'Spine1'], ['RightArm', 'RightShoulder'], ['RightForeArm', 'RightArm'], ['RightHand', 'RightForeArm'],
  ['LeftUpLeg', 'Hips'], ['LeftLeg', 'LeftUpLeg'], ['LeftFoot', 'LeftLeg'], ['LeftToeBase', 'LeftFoot'],
  ['RightUpLeg', 'Hips'], ['RightLeg', 'RightUpLeg'], ['RightFoot', 'RightLeg'], ['RightToeBase', 'RightFoot'],
];
export const PARENT = Object.fromEntries(BONES);
export const KIDS = {}; for (const [n, p] of BONES) if (p) (KIDS[p] ||= []).push(n);
export const MIRROR = (n) => n.startsWith('Left') ? 'Right' + n.slice(4) : n.startsWith('Right') ? 'Left' + n.slice(5) : null;
export const NICE = { Hips: 'Hips', Spine: 'Spine', Spine1: 'Chest', Neck: 'Neck', Head: 'Head', LeftShoulder: 'L shoulder', LeftArm: 'L arm', LeftForeArm: 'L elbow', LeftHand: 'L hand',
  RightShoulder: 'R shoulder', RightArm: 'R arm', RightForeArm: 'R elbow', RightHand: 'R hand', LeftUpLeg: 'L hip', LeftLeg: 'L knee', LeftFoot: 'L ankle', LeftToeBase: 'L toes',
  RightUpLeg: 'R hip', RightLeg: 'R knee', RightFoot: 'R ankle', RightToeBase: 'R toes' };
/* 🟦 R15 and 🟥 R6: the Roblox rigs. Each bone: [Roblox name, parent, the joint (of our 21) where it turns] + which of our 21 parts it takes */
const side = (n, f) => [n, ...['Left', 'Right'].flatMap((s) => f(s))];
export const RIGS = {
  r15: { label: 'R15', bones: [['LowerTorso', null, 'Hips'], ['UpperTorso', 'LowerTorso', 'Spine'], ['Head', 'UpperTorso', 'Neck'],
    ...['Left', 'Right'].flatMap((s) => [[s + 'UpperArm', 'UpperTorso', s + 'Arm'], [s + 'LowerArm', s + 'UpperArm', s + 'ForeArm'], [s + 'Hand', s + 'LowerArm', s + 'Hand'],
      [s + 'UpperLeg', 'LowerTorso', s + 'UpLeg'], [s + 'LowerLeg', s + 'UpperLeg', s + 'Leg'], [s + 'Foot', s + 'LowerLeg', s + 'Foot']])],
    of: (n) => ({ Hips: 'LowerTorso', Spine: 'UpperTorso', Spine1: 'UpperTorso', Neck: 'Head', Head: 'Head' }[n] || n.replace(/Shoulder$/, '!').replace(/(Left|Right)!/, 'UpperTorso')
      .replace(/(Left|Right)Arm$/, '$1UpperArm').replace(/(Left|Right)ForeArm$/, '$1LowerArm').replace(/(Left|Right)UpLeg$/, '$1UpperLeg').replace(/(Left|Right)Leg$/, '$1LowerLeg').replace(/(Left|Right)ToeBase$/, '$1Foot')) },
  r6: { label: 'R6', bones: [['Torso', null, 'Hips'], ['Head', 'Torso', 'Neck'], ['Left Arm', 'Torso', 'LeftArm'], ['Right Arm', 'Torso', 'RightArm'], ['Left Leg', 'Torso', 'LeftUpLeg'], ['Right Leg', 'Torso', 'RightUpLeg']],
    of: (n) => /^(Hips|Spine|Spine1|LeftShoulder|RightShoulder)$/.test(n) ? 'Torso' : /^(Neck|Head)$/.test(n) ? 'Head' : /^Left(Arm|ForeArm|Hand)$/.test(n) ? 'Left Arm' : /^Right(Arm|ForeArm|Hand)$/.test(n) ? 'Right Arm' : n.startsWith('Left') ? 'Left Leg' : 'Right Leg' },
  full: { label: 'Full 21', bones: BONES.map(([n, p]) => [n, p, n]), of: (n) => n },
};
export const NICE_RBX = { LowerTorso: 'Lower torso', UpperTorso: 'Upper torso', Head: 'Head', Torso: 'Torso', LeftUpperArm: 'L upper arm', LeftLowerArm: 'L elbow', LeftHand: 'L hand', RightUpperArm: 'R upper arm', RightLowerArm: 'R elbow', RightHand: 'R hand',
  LeftUpperLeg: 'L upper leg', LeftLowerLeg: 'L knee', LeftFoot: 'L foot', RightUpperLeg: 'R upper leg', RightLowerLeg: 'R knee', RightFoot: 'R foot', 'Left Arm': 'L arm', 'Right Arm': 'R arm', 'Left Leg': 'L leg', 'Right Leg': 'R leg' };
void side;
const CHAIN = (n) => n.startsWith('LeftShoulder') || /^Left(Arm|ForeArm|Hand)$/.test(n) ? 'armL' : /^Right(Shoulder|Arm|ForeArm|Hand)$/.test(n) ? 'armR'
  : /^Left(UpLeg|Leg|Foot|ToeBase)$/.test(n) ? 'legL' : /^Right(UpLeg|Leg|Foot|ToeBase)$/.test(n) ? 'legR' : 'body';

/* ---------------- loading ---------------- */
export async function parseFile(buf, name) {
  const ext = (name.split('.').pop() || '').toLowerCase();
  if (ext === 'glb' || ext === 'gltf') { const g = await new GLTFLoader().parseAsync(ext === 'gltf' ? new TextDecoder().decode(buf) : buf, ''); return { scene: g.scene, clips: g.animations || [] }; }
  if (ext === 'fbx') { const o = new FBXLoader().parse(buf, ''); return { scene: o, clips: o.animations || [] }; }
  if (ext === 'obj') { const o = new OBJLoader().parse(new TextDecoder().decode(buf)); return { scene: o, clips: [] }; }
  throw new Error('Use a .glb, .gltf, .fbx or .obj file');
}

/** every mesh → one plain geometry in "model space": standing on y=0, centred, facing +z (after `rot`), 1.8 m tall */
export function bake(scene, rot = 0) {
  scene.updateMatrixWorld(true);
  const parts = [], v = new THREE.Vector3();
  scene.traverse((o) => {
    if (!o.isMesh || !o.geometry || !o.geometry.attributes.position) return;
    const src = o.geometry, g = new THREE.BufferGeometry(), pos = src.attributes.position, out = new Float32Array(pos.count * 3);
    for (let i = 0; i < pos.count; i++) { v.fromBufferAttribute(pos, i); if (o.isSkinnedMesh) o.applyBoneTransform(i, v); v.applyMatrix4(o.matrixWorld); out.set([v.x, v.y, v.z], i * 3); }
    g.setAttribute('position', new THREE.BufferAttribute(out, 3));
    for (const k of ['uv', 'color']) if (src.attributes[k]) g.setAttribute(k, src.attributes[k].clone());
    if (src.index) g.setIndex(src.index.clone());
    for (const gr of src.groups) g.addGroup(gr.start, gr.count, gr.materialIndex);
    const mats = (Array.isArray(o.material) ? o.material : [o.material]).map((m) => {
      if (m.isMeshStandardMaterial) return m.clone();
      const s = new THREE.MeshStandardMaterial({ color: m.color ? m.color.clone() : 0xffffff, map: m.map || null, transparent: !!m.transparent, opacity: m.opacity ?? 1, vertexColors: !!m.vertexColors, roughness: 0.75, metalness: 0, side: m.side });
      s.name = m.name; return s;
    });
    parts.push({ g, mats: Array.isArray(o.material) ? mats : mats[0], src: o, name: o.name || (o.parent && o.parent.name) || '' });
  });
  if (!parts.length) throw new Error('No 3D shape found in this file');
  const box = new THREE.Box3(); for (const p of parts) { p.g.computeBoundingBox(); box.union(p.g.boundingBox); }
  const m = new THREE.Matrix4().makeRotationY(rot * Math.PI / 180);
  const box2 = new THREE.Box3(); for (const p of parts) { p.g.applyMatrix4(m); p.g.computeBoundingBox(); box2.union(p.g.boundingBox); }
  const c = box2.getCenter(new THREE.Vector3()), s = H0 / Math.max(1e-6, box2.max.y - box2.min.y);
  for (const p of parts) { p.g.translate(-c.x, -box2.min.y, -c.z); p.g.scale(s, s, s); p.g.computeVertexNormals(); p.g.computeBoundingBox(); }
  parts.M = new THREE.Matrix4().makeScale(s, s, s).multiply(new THREE.Matrix4().makeTranslation(-c.x, -box2.min.y, -c.z)).multiply(m);   // file space → our space
  return parts;
}

/* ---------------- 🦴 characters that already have bones (Mixamo, Unreal, VRoid, Blender…) ---------------- */
const ALIAS = {
  Hips: ['hips', 'pelvis', 'jbipchips', 'root_hips', 'hip', 'lowertorso'], Spine: ['spine', 'spine01', 'jbipcspine', 'spine_01', 'uppertorso'], Spine1: ['spine2', 'chest', 'spine1', 'spine02', 'jbipcchest', 'upperchest', 'spine03'],
  Neck: ['neck', 'neck01', 'jbipcneck'], Head: ['head', 'jbipchead'],
  LeftShoulder: ['leftshoulder', 'claviclel', 'shoulderl', 'lshoulder', 'jbiplshoulder'], LeftArm: ['leftarm', 'upperarml', 'leftupperarm', 'larm', 'arml', 'jbiplupperarm', 'upperarm_l'],
  LeftForeArm: ['leftforearm', 'lowerarml', 'leftlowerarm', 'forearml', 'lforearm', 'jbipllowerarm'], LeftHand: ['lefthand', 'handl', 'lhand', 'jbiplhand'],
  LeftUpLeg: ['leftupleg', 'thighl', 'leftupperleg', 'upperlegl', 'lthigh', 'jbiplupperleg'], LeftLeg: ['leftlowerleg', 'leftleg', 'calfl', 'lowerlegl', 'shinl', 'lcalf', 'jbipllowerleg'],
  LeftFoot: ['leftfoot', 'footl', 'lfoot', 'jbiplfoot'], LeftToeBase: ['lefttoebase', 'balll', 'lefttoes', 'toel', 'toesl', 'jbipltoebase'],
};
for (const k of Object.keys(ALIAS)) if (k.startsWith('Left')) ALIAS['Right' + k.slice(4)] = ALIAS[k].map((a) => a.replace(/^left/, 'right').replace(/l$/, 'r').replace(/^l(?=[a-z])/, 'r').replace('jbipl', 'jbipr'));
const bnorm = (s) => s.toLowerCase().replace(/^.*mixamorig[0-9]*[:_]?/, '').replace(/[.\s:_-]/g, '');
/** our 21 names → the file's own bones (or null when the file has no usable skeleton) */
export function findSkeleton(scene) {
  const all = {}; scene.traverse((o) => { if (o.isBone || (o.type === 'Object3D' && /hip|spine|arm|leg/i.test(o.name))) { const k = bnorm(o.name); if (k && !all[k]) all[k] = o; } });
  const map = {};
  for (const [n] of BONES) for (const a of [bnorm(n), ...ALIAS[n].map(bnorm)]) if (all[a]) { map[n] = all[a]; break; }
  for (const need of ['Hips', 'LeftArm', 'RightArm', 'LeftForeArm', 'RightForeArm', 'LeftUpLeg', 'RightUpLeg', 'LeftLeg', 'RightLeg', 'Head']) if (!map[need]) return null;
  return map;
}
const armsOut = (J) => { for (const s of ['Left', 'Right']) { const a = new THREE.Vector3(...J[s + 'Arm']), h = new THREE.Vector3(...J[s + 'Hand']), d = h.sub(a).normalize(); if (d.y > -0.9) return true; } return false; };   // more than ~25° away from hanging down
const DOWN = (s) => new THREE.Vector3(s * Math.sin(0.15), -Math.cos(0.15), 0);   // hanging, 9° away from the body
/* ---------------- 🟦 Roblox characters made of named parts (R15: LeftUpperArm…, R6: "Left Arm"…) ---------------- */
const RBX15 = { lowertorso: 'Hips', uppertorso: 'Spine1', head: 'Head', leftupperarm: 'LeftArm', leftlowerarm: 'LeftForeArm', lefthand: 'LeftHand', rightupperarm: 'RightArm', rightlowerarm: 'RightForeArm', righthand: 'RightHand',
  leftupperleg: 'LeftUpLeg', leftlowerleg: 'LeftLeg', leftfoot: 'LeftFoot', rightupperleg: 'RightUpLeg', rightlowerleg: 'RightLeg', rightfoot: 'RightFoot' };
const RBX6 = { torso: 'Spine1', head: 'Head', leftarm: 'LeftArm', rightarm: 'RightArm', leftleg: 'LeftUpLeg', rightleg: 'RightUpLeg' };
const pnorm = (s) => String(s || '').toLowerCase().replace(/\.\d+$/, '').replace(/[^a-z]/g, '');
/** which Roblox rig the file's part names (or bone names) show: 'r15', 'r6' or null */
export function robloxKind(scene, parts) {
  const names = new Set(); scene.traverse((o) => names.add(pnorm(o.name))); if (parts) for (const p of parts) names.add(pnorm(p.name));
  const n15 = Object.keys(RBX15).filter((k) => names.has(k)).length, n6 = Object.keys(RBX6).filter((k) => names.has(k)).length;
  return n15 >= 8 ? 'r15' : n6 >= 5 && !names.has('uppertorso') ? 'r6' : null;
}
/** joints from the boxes of the Roblox parts (where the pieces meet) */
function rbxJoints(parts, kind, J) {
  const T = kind === 'r15' ? RBX15 : RBX6, box = {};
  for (const p of parts) { const k = pnorm(p.name); if (T[k]) { p.rbx = T[k]; p.g.computeBoundingBox(); box[k] = box[k] ? box[k].union(p.g.boundingBox) : p.g.boundingBox.clone(); } }
  const c = (b) => b.getCenter(new THREE.Vector3()), h = (b) => b.max.y - b.min.y, mid = (a, b) => (a + b) / 2;
  const set = (n, x, y, z) => { J[n] = [x, y, z]; };
  if (kind === 'r15') {
    const lt = box.lowertorso, ut = box.uppertorso, hd = box.head;
    if (lt) { const q = c(lt); set('Hips', q.x, q.y, q.z); if (ut) set('Spine', q.x, mid(lt.max.y, ut.min.y), q.z); }
    if (ut) { const q = c(ut); set('Spine1', q.x, q.y, q.z); set('Neck', q.x, hd ? mid(ut.max.y, hd.min.y) : ut.max.y, q.z); }
    if (hd) { const q = c(hd); set('Head', q.x, hd.min.y + h(hd) * 0.3, q.z); }
    for (const s of ['left', 'right']) {
      const S = s === 'left' ? 'Left' : 'Right', ua = box[s + 'upperarm'], la = box[s + 'lowerarm'], hn = box[s + 'hand'], ul = box[s + 'upperleg'], ll = box[s + 'lowerleg'], ft = box[s + 'foot'];
      if (ua) { const q = c(ua), w = Math.min(ua.max.x - ua.min.x, ua.max.z - ua.min.z); set(S + 'Arm', q.x, ua.max.y - Math.min(h(ua) * 0.3, w * 0.5), q.z); }
      if (ua && la) { const q = c(la); set(S + 'ForeArm', q.x, mid(ua.min.y, la.max.y), q.z); }
      if (la && hn) { const q = c(hn); set(S + 'Hand', q.x, mid(la.min.y, hn.max.y), q.z); }
      if (ul) { const q = c(ul); set(S + 'UpLeg', q.x, ul.max.y - h(ul) * 0.12, q.z); }
      if (ul && ll) { const q = c(ll); set(S + 'Leg', q.x, mid(ul.min.y, ll.max.y), q.z); }
      if (ll && ft) { const q = c(ft); set(S + 'Foot', q.x, mid(ll.min.y, ft.max.y), q.z); set(S + 'ToeBase', q.x, ft.min.y + h(ft) * 0.3, ft.max.z - (ft.max.z - ft.min.z) * 0.25); }
      if (J[S + 'Arm'] && J.Spine1) set(S + 'Shoulder', mid(J[S + 'Arm'][0], J.Spine1[0]), J[S + 'Arm'][1], J[S + 'Arm'][2]);
    }
  } else {
    const t = box.torso, hd = box.head;
    if (t) { const q = c(t); set('Hips', q.x, t.min.y + h(t) * 0.25, q.z); set('Spine', q.x, t.min.y + h(t) * 0.5, q.z); set('Spine1', q.x, t.min.y + h(t) * 0.75, q.z); set('Neck', q.x, t.max.y, q.z); }
    if (hd) { const q = c(hd); set('Head', q.x, hd.min.y + h(hd) * 0.3, q.z); }
    for (const s of ['left', 'right']) {
      const S = s === 'left' ? 'Left' : 'Right', a = box[s + 'arm'], l = box[s + 'leg'];
      if (a) { const q = c(a); set(S + 'Arm', q.x, a.max.y - h(a) * 0.25, q.z); set(S + 'ForeArm', q.x, a.min.y + h(a) * 0.45, q.z); set(S + 'Hand', q.x, a.min.y + h(a) * 0.12, q.z); }
      if (a && J.Spine1) set(S + 'Shoulder', mid(J[S + 'Arm'][0], J.Spine1[0]), J[S + 'Arm'][1], J[S + 'Arm'][2]);
      if (l) { const q = c(l); set(S + 'UpLeg', q.x, l.max.y - h(l) * 0.04, q.z); set(S + 'Leg', q.x, l.min.y + h(l) * 0.5, q.z); set(S + 'Foot', q.x, l.min.y + h(l) * 0.1, q.z); set(S + 'ToeBase', q.x, l.min.y + h(l) * 0.03, l.max.z - (l.max.z - l.min.z) * 0.2); }
    }
  }
  return J;
}
/** open a file for rigging: arms brought down if they are spread (T-pose / A-pose), joints from the file's own bones if it has them */
export function prepare(src, rot = 0) {
  const scene = src.scene; scene.updateMatrixWorld(true);
  const map = findSkeleton(scene), keep = [];
  let lowered = false, own = !!map;
  if (map) {
    const w = (o) => o.getWorldPosition(new THREE.Vector3());
    for (const s of ['Left', 'Right']) {
      const arm = map[s + 'Arm'], fore = map[s + 'ForeArm'], hand = map[s + 'Hand'] || fore, dir = w(hand).sub(w(arm)).normalize();
      if (dir.y > -0.9) {   // spread arms: turn the upper arm (and straighten the elbow) so the arm hangs
        // "outward" = from the body to this shoulder, flat (works whichever way the file's character faces)
        const out = w(arm).sub(w(map.Hips)); out.y = 0; if (out.lengthSq() < 1e-8) out.set(s === 'Left' ? 1 : -1, 0, 0); out.normalize();
        const down = new THREE.Vector3(0, -Math.cos(0.15), 0).addScaledVector(out, Math.sin(0.15));
        for (const b of [arm, fore]) keep.push([b, b.quaternion.clone()]);
        const turnTo = (bone, from, to) => { const q = new THREE.Quaternion().setFromUnitVectors(from, to), pw = bone.parent.getWorldQuaternion(new THREE.Quaternion()), bw = bone.getWorldQuaternion(new THREE.Quaternion()); bone.quaternion.copy(pw.clone().invert().multiply(q).multiply(bw)); scene.updateMatrixWorld(true); };
        turnTo(arm, w(fore).sub(w(arm)).normalize(), down);
        if (hand !== fore) turnTo(fore, w(hand).sub(w(fore)).normalize(), down);
        lowered = true;
      }
    }
  }
  // 🧭 which way does it face? Its own bones tell: the left hip must end up on +x (then the face looks at +z, the front)
  let face = 0;
  const kind = robloxKind(scene);
  if (!map && kind) {   // Roblox parts: the left arm must end up on +x
    const ctr = (want) => { const b = new THREE.Box3(); scene.traverse((o) => { if (o.isMesh && want.includes(pnorm(o.name || (o.parent && o.parent.name)))) b.expandByObject(o); }); return b.isEmpty() ? null : b.getCenter(new THREE.Vector3()); };
    const L = ctr(['leftupperarm', 'leftlowerarm', 'lefthand', 'leftarm']), R = ctr(['rightupperarm', 'rightlowerarm', 'righthand', 'rightarm']);
    if (L && R) { const l = L.sub(R); face = Math.round(Math.atan2(l.z, l.x) * 180 / Math.PI); }
  }
  if (map) {
    const l = map.LeftUpLeg.getWorldPosition(new THREE.Vector3()).sub(map.RightUpLeg.getWorldPosition(new THREE.Vector3()));
    if (Math.hypot(l.x, l.z) > 1e-6) face = Math.round(Math.atan2(l.z, l.x) * 180 / Math.PI);
  }
  const parts = bake(scene, rot + face);
  let J = null;
  if (map) {   // the file's own joint spots, moved into our space
    J = autoJoints(parts);
    for (const [n] of BONES) if (map[n]) J[n] = map[n].getWorldPosition(new THREE.Vector3()).applyMatrix4(parts.M).toArray();
    // Mixamo's Spine2 sits high: keep our chest between the spine and the neck; feet / toes from the file when present
    if (!map.Spine1 || J.Spine1[1] >= J.Neck[1]) J.Spine1 = [J.Neck[0], J.Spine[1] + (J.Neck[1] - J.Spine[1]) * 0.6, J.Neck[2]];
    for (const s of ['Left', 'Right']) if (!map[s + 'Shoulder']) J[s + 'Shoulder'] = [(J[s + 'Arm'][0] + J.Spine1[0]) / 2, J[s + 'Arm'][1], J[s + 'Arm'][2]];
  }
  // the file's own skin weights, moved onto our 21 bones (fingers → hand, Spine2 → chest, …): the best bends there are
  let ownSkin = false;
  if (map) {
    const back = new Map(); for (const n in map) back.set(map[n], n);
    const ours = (b) => { for (let x = b; x; x = x.parent) if (back.has(x)) return back.get(x); return 'Hips'; };
    const IDX = Object.fromEntries(BONES.map(([n], i) => [n, i]));
    for (const p of parts) {
      const o = p.src; if (!o || !o.isSkinnedMesh || !o.geometry.attributes.skinIndex) continue;
      const si0 = o.geometry.attributes.skinIndex, sw0 = o.geometry.attributes.skinWeight, n = si0.count, to = o.skeleton.bones.map((b) => IDX[ours(b)]);
      const si = new Uint16Array(n * 4), sw = new Float32Array(n * 4);
      for (let i = 0; i < n; i++) {
        const acc = {}; for (let k = 0; k < 4; k++) { const w = sw0.getComponent(i, k); if (w > 0) { const t = to[si0.getComponent(i, k)] ?? 0; acc[t] = (acc[t] || 0) + w; } }
        const e = Object.entries(acc).sort((a, b) => b[1] - a[1]).slice(0, 4), sum = e.reduce((a, [, w]) => a + w, 0) || 1;
        for (let k = 0; k < 4; k++) { si[i * 4 + k] = e[k] ? +e[k][0] : 0; sw[i * 4 + k] = e[k] ? e[k][1] / sum : (k === 0 ? 1 : 0); }
      }
      p.own = { si, sw }; ownSkin = true;
    }
  }
  for (const [b, q] of keep) b.quaternion.copy(q);
  scene.updateMatrixWorld(true);
  if (!J && kind) { J = rbxJoints(parts, kind, autoJoints(parts)); return { parts, joints: J, lowered: false, own: false, ownSkin: false, turned: face, kind }; }
  if (!J) {
    J = autoJoints(parts);
    if (armsOut(J)) {   // a model without bones in T-pose: bend its arms down with a quick soft rig, then use that as the shape
      const tmp = buildRig(parts, J, 'smooth');
      for (const s of [1, -1]) { const b = tmp.bones[s > 0 ? 'LeftArm' : 'RightArm'], f = tmp.bones[s > 0 ? 'LeftForeArm' : 'RightForeArm'];
        const d = new THREE.Vector3(...J[s > 0 ? 'LeftForeArm' : 'RightForeArm']).sub(new THREE.Vector3(...J[s > 0 ? 'LeftArm' : 'RightArm'])).normalize();
        b.quaternion.setFromUnitVectors(d, DOWN(s)); }
      tmp.root.updateMatrixWorld(true);
      const newParts = tmp.meshes.map((m) => { const g = new THREE.BufferGeometry(), a = m.geometry.attributes.position, out = new Float32Array(a.count * 3), v = new THREE.Vector3();
        for (let i = 0; i < a.count; i++) { v.fromBufferAttribute(a, i); m.applyBoneTransform(i, v); out.set([v.x, v.y, v.z], i * 3); }
        g.setAttribute('position', new THREE.BufferAttribute(out, 3)); for (const k of ['uv', 'color']) if (m.geometry.attributes[k]) g.setAttribute(k, m.geometry.attributes[k]);
        if (m.geometry.index) g.setIndex(m.geometry.index); for (const gr of m.geometry.groups) g.addGroup(gr.start, gr.count, gr.materialIndex); g.computeVertexNormals(); g.computeBoundingBox();
        return { g, mats: m.material }; });
      newParts.M = parts.M;
      const J2 = {}; for (const [n] of BONES) J2[n] = tmp.bones[n].getWorldPosition(new THREE.Vector3()).toArray();
      return { parts: newParts, joints: J2, lowered: true, own: false, ownSkin: false };
    }
  }
  return { parts, joints: J, lowered, own, ownSkin, turned: face, kind };
}

/* ---------------- 🤖 automatic joints ---------------- */
// Looks at the shape in thin horizontal slices: where the head narrows into the neck, where the arms leave the body,
// where the legs split. Works for standing characters with arms down, A-pose or T-pose.
export function autoJoints(parts) {
  const P = []; for (const p of parts) { const a = p.g.attributes.position; for (let i = 0; i < a.count; i++) P.push([a.getX(i), a.getY(i), a.getZ(i)]); }
  // surface samples (triangles) so big flat faces count too
  const S = []; let seed = 12345; const rnd = () => ((seed = (seed * 1103515245 + 12345) >>> 0) / 4294967296);   // same result every time
  for (const p of parts) {
    const a = p.g.attributes.position, idx = p.g.index, n = idx ? idx.count : a.count, A = new THREE.Vector3(), B = new THREE.Vector3(), C = new THREE.Vector3();
    for (let t = 0; t < n; t += 3) {
      const i0 = idx ? idx.getX(t) : t, i1 = idx ? idx.getX(t + 1) : t + 1, i2 = idx ? idx.getX(t + 2) : t + 2;
      A.fromBufferAttribute(a, i0); B.fromBufferAttribute(a, i1); C.fromBufferAttribute(a, i2);
      const area = new THREE.Vector3().subVectors(B, A).cross(new THREE.Vector3().subVectors(C, A)).length() / 2, k = Math.min(40, Math.ceil(area / 0.0004));
      for (let j = 0; j < k; j++) { let u = rnd(), w = rnd(); if (u + w > 1) { u = 1 - u; w = 1 - w; } S.push([A.x + (B.x - A.x) * u + (C.x - A.x) * w, A.y + (B.y - A.y) * u + (C.y - A.y) * w, A.z + (B.z - A.z) * u + (C.z - A.z) * w]); }
    }
  }
  const pts = S.length > 2000 ? S : P.concat(S);
  const H = H0, N = 90, bw = H / N;
  const band = (lo, hi, f = () => true) => pts.filter((q) => q[1] >= lo && q[1] < hi && f(q));
  const W = []; for (let i = 0; i < N; i++) { const b = band(i * bw, (i + 1) * bw); let mn = 0, mx = 0; for (const q of b) { mn = Math.min(mn, q[0]); mx = Math.max(mx, q[0]); } W.push(b.length ? mx - mn : 0); }
  const width = Math.max(...W);
  const tpose = width > H * 0.72;
  // neck: the narrowest slice in the upper part (between 70% and 92% of the height)
  let neckI = Math.round(N * 0.8), best = 1e9;
  for (let i = Math.round(N * 0.68); i < Math.round(N * 0.93); i++) { const w = W[i] * (1 + Math.abs(i - N * 0.8) / N * 0.6); if (W[i] > 0 && w < best) { best = w; neckI = i; } }
  const neckY = (neckI + 0.5) * bw;
  // legs: lowest slice where the body is still one piece (no gap in the middle)
  const gapAt = (i) => { const b = band(i * bw, (i + 1) * bw); if (b.length < 6) return false; const xs = b.map((q) => q[0]).sort((a, c) => a - c); const mid = xs.filter((x) => Math.abs(x) < width * 0.04).length; return mid === 0 && xs[0] < 0 && xs[xs.length - 1] > 0; };
  let hipI = Math.round(N * 0.45);
  for (let i = 2; i < Math.round(N * 0.62); i++) if (gapAt(i)) hipI = i + 1;
  const hipY = Math.min(neckY - H * 0.15, Math.max(H * 0.42, (hipI + 0.5) * bw + H * 0.03));   // (blocky shorts are often one piece: the hip is never below 42%)
  // torso half-width at the chest: the middle cluster of the slice just under the shoulders
  const chest = band(neckY - H * 0.12, neckY - H * 0.05).map((q) => q[0]).sort((a, c) => a - c);
  let tor = width * 0.25;
  if (chest.length > 10) {   // split into clusters by gaps: the one around x=0 is the body
    const gaps = []; for (let i = 1; i < chest.length; i++) if (chest[i] - chest[i - 1] > H * 0.012) gaps.push([chest[i - 1], chest[i]]);
    const l = gaps.filter((g) => g[1] <= 0).pop(), r = gaps.find((g) => g[0] >= 0);
    const L = l ? l[1] : chest[0], R = r ? r[0] : chest[chest.length - 1];
    tor = Math.max(H * 0.06, (R - L) / 2);
    if (!l && !r) tor = Math.min(tor, width * (tpose ? 0.12 : 0.3));
  }
  const J = {};
  const zMid = (lo, hi, f) => { const b = band(lo, hi, f); if (!b.length) return 0; const zs = b.map((q) => q[2]).sort((a, c) => a - c); return (zs[0] + zs[zs.length - 1]) / 2; };
  const zb = zMid(hipY, neckY, (q) => Math.abs(q[0]) < tor);
  J.Hips = [0, hipY, zb];
  J.Spine = [0, hipY + (neckY - hipY) * 0.3, zb];
  J.Spine1 = [0, hipY + (neckY - hipY) * 0.68, zb];
  J.Neck = [0, neckY, zMid(neckY - bw, neckY + bw, () => true)];
  J.Head = [0, neckY + (H - neckY) * 0.22, J.Neck[2]];
  for (const s of [1, -1]) {
    const side = s > 0 ? 'Left' : 'Right';
    const shY = neckY - (neckY - hipY) * 0.12;
    if (tpose) {
      const arm = pts.filter((q) => q[0] * s > tor * 1.1 && q[1] > hipY);
      const tip = arm.reduce((m, q) => Math.max(m, q[0] * s), tor * 1.5);
      const ay = arm.length ? arm.reduce((m, q) => m + q[1], 0) / arm.length : shY;
      J[side + 'Shoulder'] = [s * tor * 0.45, shY, zb];
      J[side + 'Arm'] = [s * tor * 1.05, ay, zb];
      J[side + 'Hand'] = [s * (tor + (tip - tor) * 0.85), ay, zb];
      J[side + 'ForeArm'] = [(J[side + 'Arm'][0] + J[side + 'Hand'][0]) / 2, ay, zb];
    } else {
      const arm = pts.filter((q) => q[0] * s > tor * 1.02 && q[1] < neckY && q[1] > H * 0.15);
      const xs = arm.map((q) => q[0] * s).sort((a, c) => a - c);
      const ax = xs.length ? (xs[Math.floor(xs.length * 0.1)] + xs[Math.floor(xs.length * 0.9)]) / 2 : tor + H * 0.05;
      const bottom = arm.length ? Math.min(...arm.map((q) => q[1])) : hipY - H * 0.05;
      const az = zMid(bottom, neckY, (q) => q[0] * s > tor * 1.02);
      J[side + 'Shoulder'] = [s * tor * 0.45, shY, zb];
      J[side + 'Arm'] = [s * ax, shY - H * 0.01, az];
      J[side + 'Hand'] = [s * ax, bottom + (shY - bottom) * 0.14, az];
      J[side + 'ForeArm'] = [s * ax, (J[side + 'Arm'][1] + J[side + 'Hand'][1]) / 2 + H * 0.01, az];
    }
    const leg = pts.filter((q) => q[0] * s > 0 && q[1] < hipY - H * 0.02);
    const lx = leg.length ? leg.reduce((m, q) => m + q[0] * s, 0) / leg.length : tor * 0.5;
    const toe = leg.filter((q) => q[1] < H * 0.06), front = toe.length ? Math.max(...toe.map((q) => q[2])) : 0.1, back = toe.length ? Math.min(...toe.map((q) => q[2])) : 0;
    const lz = zMid(H * 0.12, hipY - H * 0.05, (q) => q[0] * s > 0);
    J[side + 'UpLeg'] = [s * lx, hipY - H * 0.015, lz];
    J[side + 'Foot'] = [s * lx, Math.min(H * 0.07, hipY * 0.16), lz];
    J[side + 'Leg'] = [s * lx, (J[side + 'UpLeg'][1] + J[side + 'Foot'][1]) / 2, lz + 0.004];
    J[side + 'ToeBase'] = [s * lx, H * 0.025, back + (front - back) * 0.75];
  }
  return J;
}

/* ---------------- 🦴 skeleton + skin ---------------- */
const segOf = (J, n) => {   // the bone's line: from its joint to its child (or a short tip)
  const a = new THREE.Vector3(...J[n]);
  const kid = { Hips: 'Spine', Spine: 'Spine1', Spine1: 'Neck', Neck: 'Head', LeftShoulder: 'LeftArm', LeftArm: 'LeftForeArm', LeftForeArm: 'LeftHand', RightShoulder: 'RightArm', RightArm: 'RightForeArm', RightForeArm: 'RightHand',
    LeftUpLeg: 'LeftLeg', LeftLeg: 'LeftFoot', LeftFoot: 'LeftToeBase', RightUpLeg: 'RightLeg', RightLeg: 'RightFoot', RightFoot: 'RightToeBase' }[n];
  if (kid) return [a, new THREE.Vector3(...J[kid])];
  if (n === 'Head') return [a, new THREE.Vector3(a.x, H0, a.z)];
  if (n.endsWith('Hand')) { const f = new THREE.Vector3(...J[n.replace('Hand', 'ForeArm')]); return [a, a.clone().add(a.clone().sub(f).multiplyScalar(0.6))]; }
  if (n.endsWith('ToeBase')) return [a, a.clone().add(new THREE.Vector3(0, 0, 0.06))];
  return [a, a.clone().add(new THREE.Vector3(0, 0.05, 0))];
};
const segDist = (p, [a, b], out) => { const ab = b.clone().sub(a), t = THREE.MathUtils.clamp(p.clone().sub(a).dot(ab) / Math.max(1e-9, ab.lengthSq()), 0, 1); if (out) out.t = t; return p.distanceTo(a.clone().addScaledVector(ab, t)); };

/** build the rigged character: SkinnedMeshes + 21 bones. mode 'roblox' (every point follows one bone) or 'smooth' (soft bends) */
export function buildRig(parts, J, mode = 'roblox', type = 'full') {
  const root = new THREE.Group(); root.name = 'Character';
  const bones = {};
  for (const [n, p] of BONES) {
    const b = new THREE.Bone(); b.name = n; bones[n] = b;
    const at = new THREE.Vector3(...J[n]); if (p) at.sub(new THREE.Vector3(...J[p]));
    b.position.copy(at); if (p) bones[p].add(b);
  }
  root.add(bones.Hips); root.updateMatrixWorld(true);
  const list = BONES.map(([n]) => bones[n]), skeleton = new THREE.Skeleton(list), IDX = Object.fromEntries(BONES.map(([n], i) => [n, i]));
  const segs = Object.fromEntries(BONES.map(([n]) => [n, segOf(J, n)]));
  // thickness of the limbs and the body (for picking which bone a point belongs to)
  const len = (a, b) => new THREE.Vector3(...J[a]).distanceTo(new THREE.Vector3(...J[b]));
  const armR = Math.max(0.035, len('LeftArm', 'LeftForeArm') * 0.42), legR = Math.max(0.05, Math.abs(J.LeftUpLeg[0] - J.RightUpLeg[0]) * 0.55);
  const torR = Math.max(0.08, Math.abs(J.LeftArm[0]) - armR * 1.05), headR = Math.max(0.06, (H0 - J.Neck[1]) * 0.55);
  const R = (n) => (/Hand$/.test(n) ? armR * 1.35 : /ForeArm$/.test(n) ? armR * 1.15 : 0) || ({ armL: armR, armR: armR, legL: legR, legR: legR }[CHAIN(n)] || (n === 'Head' ? headR : n === 'Neck' ? torR * 0.5 : torR));
  const CH = { body: ['Hips', 'Spine', 'Spine1', 'Neck', 'Head'], armL: ['LeftArm', 'LeftForeArm', 'LeftHand'], armR: ['RightArm', 'RightForeArm', 'RightHand'], legL: ['LeftUpLeg', 'LeftLeg', 'LeftFoot', 'LeftToeBase'], legR: ['RightUpLeg', 'RightLeg', 'RightFoot', 'RightToeBase'] };
  const hipY = J.Hips[1], neckY = J.Neck[1];
  // for choosing the limb, the upper arm's line starts a bit ABOVE the shoulder joint (the top of the arm block belongs to the arm)
  const segC = { ...segs }; for (const a of ['LeftArm', 'RightArm']) segC[a] = [segs[a][0].clone().add(new THREE.Vector3(0, armR * 1.1, 0)), segs[a][1]];
  // how wide each leg really is (measured at the knee, where the hands don't reach): anything further out above the knee is not leg
  const legOut = { legL: 0, legR: 0 };
  for (const part of parts) { const a = part.g.attributes.position; for (let i = 0; i < a.count; i++) { const y = a.getY(i), x = a.getX(i); if (Math.abs(y - J.LeftLeg[1]) < 0.04) { if (x > 0) legOut.legL = Math.max(legOut.legL, x); else legOut.legR = Math.max(legOut.legR, -x); } } }
  const p = new THREE.Vector3(), o = {};
  const meshes = [];
  for (const part of parts) {
    if (part.rbx && IDX[part.rbx] !== undefined) {   // 🟦 a Roblox part (LeftUpperArm, Torso…): the whole piece follows its bone
      const g = part.g.clone(), n = g.attributes.position.count, si = new Uint16Array(n * 4), sw = new Float32Array(n * 4);
      for (let i = 0; i < n; i++) { si[i * 4] = IDX[part.rbx]; sw[i * 4] = 1; }
      g.setAttribute('skinIndex', new THREE.Uint16BufferAttribute(si, 4)); g.setAttribute('skinWeight', new THREE.Float32BufferAttribute(sw, 4));
      const sm = new THREE.SkinnedMesh(g, Array.isArray(part.mats) ? part.mats.map((m) => m.clone()) : part.mats.clone()); sm.name = part.name || 'Body' + meshes.length; sm.frustumCulled = false;
      root.add(sm); sm.bind(skeleton, new THREE.Matrix4()); meshes.push(sm); continue;
    }
    if (mode === 'own' && part.own) {   // 🦴 the file's own skin (moved onto our bones)
      const g = part.g.clone();
      g.setAttribute('skinIndex', new THREE.Uint16BufferAttribute(part.own.si.slice(), 4)); g.setAttribute('skinWeight', new THREE.Float32BufferAttribute(part.own.sw.slice(), 4));
      const sm = new THREE.SkinnedMesh(g, Array.isArray(part.mats) ? part.mats.map((m) => m.clone()) : part.mats.clone()); sm.name = 'Body' + meshes.length; sm.frustumCulled = false;
      root.add(sm); sm.bind(skeleton, new THREE.Matrix4()); meshes.push(sm); continue;
    }
    // 🧱 Roblox style: every triangle belongs to ONE bone (the mesh is cut at the joints, so nothing stretches)
    const md = mode === 'own' ? 'smooth' : mode;   // (a part without its own skin: soft weights)
    const g = md === 'smooth' || !part.g.index ? part.g.clone() : part.g.toNonIndexed(), pos = g.attributes.position, n = pos.count;
    const si = new Uint16Array(n * 4), sw = new Float32Array(n * 4);
    // connected pieces (blocky characters are made of separate blocks): a piece that clearly belongs to one limb stays on it
    const pieceOf = pieces(g), pieceChain = new Map();
    for (let i = 0; i < n; i++) {
      p.fromBufferAttribute(pos, i);
      // which chain: closest "thick line", with the simple rules: under the hips = legs (or a hanging hand), above the neck = head
      let bestC = 'body', bd = 1e9;
      for (const c in CH) {
        if (c.startsWith('leg') && (p.y > hipY + 0.02 || (legOut[c] && p.y > J.LeftLeg[1] && (c === 'legL' ? p.x : -p.x) > legOut[c] * 1.04 + 0.01))) continue;
        if (c === 'body' && p.y < hipY - 0.06 && Math.abs(p.x) > 0.02) continue;
        if (c.startsWith('arm') && p.y > neckY + 0.03) continue;
        for (const b of CH[c]) { const d = segDist(p, segC[b]) - R(b); if (d < bd) { bd = d; bestC = c; } }
      }
      const k = pieceOf[i]; const m = pieceChain.get(k) || {}; m[bestC] = (m[bestC] || 0) + 1; pieceChain.set(k, m);
      si[i * 4] = Object.keys(CH).indexOf(bestC);   // (temporary)
    }
    const chainOf = new Int8Array(n);
    const pieceSize = new Map(); for (let i = 0; i < n; i++) pieceSize.set(pieceOf[i], (pieceSize.get(pieceOf[i]) || 0) + 1);
    const pieceWin = new Map();
    for (const [k, m] of pieceChain) { const tot = Object.values(m).reduce((a, b) => a + b, 0), [c, cnt] = Object.entries(m).sort((a, b) => b[1] - a[1])[0]; if (cnt / tot > 0.9 && pieceSize.get(k) < n * 0.35) pieceWin.set(k, c); }
    for (let i = 0; i < n; i++) {
      p.fromBufferAttribute(pos, i);
      const chain = pieceWin.get(pieceOf[i]) || Object.keys(CH)[si[i * 4]];
      chainOf[i] = Object.keys(CH).indexOf(chain);
      // the bone inside the chain: the nearest line; the body is cut by height
      let b0;
      if (chain === 'body') b0 = p.y >= J.Head[1] - (J.Head[1] - neckY) * 0.6 ? (p.y >= neckY + (J.Head[1] - neckY) * 0.4 ? 'Head' : 'Neck') : p.y >= J.Spine1[1] ? 'Spine1' : p.y >= J.Spine[1] ? 'Spine' : 'Hips';
      else { let bd = 1e9; for (const b of CH[chain]) { const d = segDist(p, segs[b]); if (d < bd) { bd = d; b0 = b; } } }
      const W = { [b0]: 1 };
      if (md === 'smooth') {   // soft blend across the joint at each end of the bone
        const blend = (child, parent, width) => {
          const [a, b] = segs[child], ax = b.clone().sub(a).normalize(), t = p.clone().sub(a).dot(ax);
          const w = THREE.MathUtils.smoothstep(t, -width, width);
          return w;
        };
        const par = PARENT[b0], kid = (KIDS[b0] || []).find((k) => CHAIN(k) === CHAIN(b0) || (b0 === 'Spine1' && k === 'Neck'));
        const width = (CHAIN(b0) === 'body' ? 0.06 : CHAIN(b0).startsWith('arm') ? armR * 0.9 : legR * 0.7);
        if (par && !(b0 === 'Head' && false)) {
          const parent = b0.endsWith('Arm') && !b0.endsWith('ForeArm') ? 'Spine1' : par;   // the arm blends into the chest, not the small shoulder bone
          const w = blend(b0, parent, width); if (w < 1) { W[b0] = w; W[parent] = (W[parent] || 0) + 1 - w; }
        }
        if (kid) { const w = blend(kid, b0, width); if (w > 0) { const keep = W[b0]; W[b0] = keep * (1 - w); W[kid] = (W[kid] || 0) + keep * w; } }
      }
      const e = Object.entries(W).filter(([, w]) => w > 0.001).sort((a, b) => b[1] - a[1]).slice(0, 4), sum = e.reduce((a, [, w]) => a + w, 0);
      for (let k = 0; k < 4; k++) { si[i * 4 + k] = e[k] ? IDX[e[k][0]] : 0; sw[i * 4 + k] = e[k] ? e[k][1] / sum : 0; }
    }
    if (md === 'smooth' && g.index) {   // 🫧 an arm (or leg) glued along its side to the body: open that seam, so the limb can lift away without
      // pulling a sheet of skin with it. Near the shoulder / hip joint the skin stays joined (that is where it should bend).
      const idx = g.index, keep = [], ks = Object.keys(CH), at = (b) => new THREE.Vector3(...J[b]), q = new THREE.Vector3();
      const root = { armL: [at('LeftArm'), armR * 0.9], armR: [at('RightArm'), armR * 0.9], legL: [at('LeftUpLeg'), legR * 1.1], legR: [at('RightUpLeg'), legR * 1.1] };
      for (let t = 0; t < idx.count; t += 3) {
        const a = idx.getX(t), b = idx.getX(t + 1), c = idx.getX(t + 2), cs = new Set([chainOf[a], chainOf[b], chainOf[c]]);
        if (cs.size > 1) {
          const limbs = [...cs].map((x) => ks[x]).filter((x) => x !== 'body');
          const near = limbs.length === 1 && [a, b, c].some((v) => q.fromBufferAttribute(pos, v).distanceTo(root[limbs[0]][0]) < root[limbs[0]][1]);   // two limbs glued (hand on the thigh): always cut
          if (!near) continue;
        }
        keep.push(a, b, c);
      }
      g.setIndex(keep);
    }
    if (md !== 'smooth') {   // each triangle: the bone most of its corners chose
      for (let t = 0; t + 2 < n; t += 3) {
        const a = si[t * 4], b = si[(t + 1) * 4], c = si[(t + 2) * 4], win = a === b || a === c ? a : b === c ? b : a;
        for (let k = 0; k < 3; k++) { si[(t + k) * 4] = win; sw[(t + k) * 4] = 1; for (let j = 1; j < 4; j++) { si[(t + k) * 4 + j] = 0; sw[(t + k) * 4 + j] = 0; } }
      }
    }
    g.setAttribute('skinIndex', new THREE.Uint16BufferAttribute(si, 4));
    g.setAttribute('skinWeight', new THREE.Float32BufferAttribute(sw, 4));
    const mats = Array.isArray(part.mats) ? part.mats.map((m) => m.clone()) : part.mats.clone();
    const sm = new THREE.SkinnedMesh(g, mats); sm.name = 'Body' + meshes.length; sm.frustumCulled = false;
    root.add(sm); sm.bind(skeleton, new THREE.Matrix4());
    meshes.push(sm);
  }
  skeleton.calculateInverses();
  const r21 = { root, bones, skeleton, meshes, J, type: 'full', list: RIGS.full.bones };
  return type === 'full' || !RIGS[type] ? r21 : toType(r21, type);
}
/** the same character on the R15 / R6 bones: every point's weights go to the Roblox part that holds it (elbows, knees… merge in R6) */
function toType(r, type) {
  const T = RIGS[type], root = new THREE.Group(); root.name = 'Character';
  const bones = {};
  for (const [n, p, j] of T.bones) { const b = new THREE.Bone(); b.name = n; bones[n] = b; const at = new THREE.Vector3(...r.J[j]); if (p) at.sub(new THREE.Vector3(...r.J[T.bones.find((x) => x[0] === p)[2]])); b.position.copy(at); if (p) bones[p].add(b); }
  root.add(bones[T.bones[0][0]]); root.updateMatrixWorld(true);
  const list = T.bones.map(([n]) => bones[n]), skeleton = new THREE.Skeleton(list), TI = Object.fromEntries(T.bones.map(([n], i) => [n, i]));
  const map = BONES.map(([n]) => TI[T.of(n)] ?? 0);
  const meshes = [];
  for (const m of r.meshes) {
    const g = m.geometry, si = g.attributes.skinIndex, sw = g.attributes.skinWeight, n = si.count, a = new Uint16Array(n * 4), w = new Float32Array(n * 4);
    for (let i = 0; i < n; i++) {
      const acc = {}; for (let k = 0; k < 4; k++) { const x = sw.getComponent(i, k); if (x > 0) { const t = map[si.getComponent(i, k)]; acc[t] = (acc[t] || 0) + x; } }
      const e = Object.entries(acc).sort((p, q) => q[1] - p[1]).slice(0, 4), sum = e.reduce((s2, [, x]) => s2 + x, 0) || 1;
      for (let k = 0; k < 4; k++) { a[i * 4 + k] = e[k] ? +e[k][0] : 0; w[i * 4 + k] = e[k] ? e[k][1] / sum : (k === 0 ? 1 : 0); }
    }
    const g2 = g.clone(); g2.setAttribute('skinIndex', new THREE.Uint16BufferAttribute(a, 4)); g2.setAttribute('skinWeight', new THREE.Float32BufferAttribute(w, 4));
    const sm = new THREE.SkinnedMesh(g2, m.material); sm.name = m.name; sm.frustumCulled = false; root.add(sm); sm.bind(skeleton, new THREE.Matrix4()); meshes.push(sm);
  }
  skeleton.calculateInverses();
  return { root, bones, skeleton, meshes, J: r.J, type, list: T.bones };
}

/** connected pieces of a mesh (points at the same spot count as joined) */
function pieces(g) {
  const pos = g.attributes.position, n = pos.count, par = new Int32Array(n); for (let i = 0; i < n; i++) par[i] = i;
  const f = (x) => { while (par[x] !== x) { par[x] = par[par[x]]; x = par[x]; } return x; };
  const u = (a, b) => { a = f(a); b = f(b); if (a !== b) par[a] = b; };
  const key = new Map();
  for (let i = 0; i < n; i++) { const k = Math.round(pos.getX(i) * 2000) + ',' + Math.round(pos.getY(i) * 2000) + ',' + Math.round(pos.getZ(i) * 2000); if (key.has(k)) u(i, key.get(k)); else key.set(k, i); }
  const idx = g.index, m = idx ? idx.count : n;
  for (let t = 0; t < m; t += 3) { const a = idx ? idx.getX(t) : t, b = idx ? idx.getX(t + 1) : t + 1, c = idx ? idx.getX(t + 2) : t + 2; u(a, b); u(b, c); }
  const out = new Int32Array(n); for (let i = 0; i < n; i++) out[i] = f(i); return out;
}

/* ---------------- 🏃 built-in test moves (the same kind the games use; elbows and knees bend) ---------------- */
const S = Math.sin, C = Math.cos;
export const MOVES = {
  stand: { label: 'Stand', len: 1, f: () => ({}) },
  kick: { label: 'Kick', len: 1.4, f: (t) => {
    const k = t < 0.55 ? -THREE.MathUtils.smoothstep(t, 0, 0.55) * 0.0 + THREE.MathUtils.smoothstep(t, 0, 0.55) * 0.9 : t < 0.8 ? 0.9 - (t - 0.55) / 0.25 * 2.3 : -1.4 + THREE.MathUtils.smoothstep(t, 0.8, 1.4) * 1.4;
    const knee = t < 0.55 ? THREE.MathUtils.smoothstep(t, 0, 0.55) * 1.6 : t < 0.75 ? 1.6 * (1 - (t - 0.55) / 0.2) : 0.15 * (1 - THREE.MathUtils.smoothstep(t, 0.8, 1.4));
    return { RightUpLeg: [k, 0, 0], RightLeg: [Math.max(0, knee), 0, 0], LeftLeg: [0.15, 0, 0], LeftUpLeg: [-0.1, 0, 0], LeftArm: [-k * 0.4, 0, 0.35], LeftForeArm: [-0.6, 0, 0], RightArm: [k * 0.3, 0, -0.35], RightForeArm: [-0.5, 0, 0], Spine: [0.05 - k * 0.06, 0, 0] };
  } },
  jump: { label: 'Jump', len: 1.2, f: (t) => {
    const crouch = t < 0.3 ? THREE.MathUtils.smoothstep(t, 0, 0.3) : t < 0.45 ? 1 - (t - 0.3) / 0.15 : t > 0.95 ? (1 - (t - 0.95) / 0.25) * 0.7 * (t < 1.2 ? 1 : 0) : 0;
    const air = t > 0.42 && t < 0.98 ? S((t - 0.42) / 0.56 * Math.PI) : 0, up = air > 0 ? 1 : 0;
    return { _y: air * 0.35 - crouch * 0.12, LeftUpLeg: [-crouch * 1.0 - air * 0.5, 0, 0], RightUpLeg: [-crouch * 1.0 - air * 0.5, 0, 0], LeftLeg: [crouch * 1.8 + air * 0.9, 0, 0], RightLeg: [crouch * 1.8 + air * 0.9, 0, 0],
      LeftFoot: [-crouch * 0.8, 0, 0], RightFoot: [-crouch * 0.8, 0, 0], LeftArm: [crouch * 0.6, 0, up * 2.6 * air + 0.1], RightArm: [crouch * 0.6, 0, -up * 2.6 * air - 0.1], LeftForeArm: [-0.4 - air * 0.4, 0, 0], RightForeArm: [-0.4 - air * 0.4, 0, 0], Spine: [crouch * 0.35, 0, 0] };
  } },
  wave: { label: 'Wave', len: 1.6, f: (t) => ({ RightArm: [0, 0, -2.5], RightForeArm: [0, 0, -0.5 + S(t * Math.PI * 2 / 0.8) * 0.6], RightHand: [0, 0, S(t * 7.85) * 0.2], LeftForeArm: [-0.2, 0, 0], Head: [0, 0, -0.12], Neck: [0, S(t * 3.9) * 0.1, 0] }) },
  run: { label: 'Run', len: 0.7, f: (t) => { const a = S(t / 0.7 * Math.PI * 2);
    return { _y: Math.abs(C(t / 0.7 * Math.PI * 2)) * 0.06, LeftUpLeg: [-a * 0.9, 0, 0], RightUpLeg: [a * 0.9, 0, 0], LeftLeg: [Math.max(0, a) * 1.5 + 0.2, 0, 0], RightLeg: [Math.max(0, -a) * 1.5 + 0.2, 0, 0],
      LeftArm: [a * 0.9, 0, 0.12], RightArm: [-a * 0.9, 0, -0.12], LeftForeArm: [-1.2, 0, 0], RightForeArm: [-1.2, 0, 0], Spine: [0.18, 0, 0], Spine1: [0, a * 0.12, 0] }; } },
  dance: { label: 'Dance', len: 1.6, f: (t) => { const a = S(t / 1.6 * Math.PI * 4), b = S(t / 1.6 * Math.PI * 2);
    return { _y: -Math.abs(a) * 0.05, Hips: [0, b * 0.3, 0], Spine: [0, 0, a * 0.12], LeftArm: [0, 0, 1.2 + a * 0.8], RightArm: [0, 0, -1.2 + a * 0.8], LeftForeArm: [-1.0 - b * 0.5, 0, 0], RightForeArm: [-1.0 + b * 0.5, 0, 0],
      LeftUpLeg: [-Math.max(0, a) * 0.7, 0, 0], RightUpLeg: [-Math.max(0, -a) * 0.7, 0, 0], LeftLeg: [Math.max(0, a) * 1.2, 0, 0], RightLeg: [Math.max(0, -a) * 1.2, 0, 0], Head: [0, 0, -a * 0.2] }; } },
};
/** put a pose on the bones: {Bone: [x,y,z] radians} on top of the manual pose */
export function applyPose(rig, pose, manual = {}) {   // pose: by our 21 joints · manual: by the rig's own bone names
  for (const [n, , j] of rig.list) { const b = rig.bones[n], m = manual[n] || [0, 0, 0], q = pose[j] || [0, 0, 0]; b.rotation.set(m[0] + q[0], m[1] + q[1], m[2] + q[2]); }
  const r0 = rig.list[0]; rig.bones[r0[0]].position.set(rig.J[r0[2]][0], rig.J[r0[2]][1] + (pose._y || 0), rig.J[r0[2]][2]);
}
/** a test move → an animation clip (30 frames a second), saved inside the .glb so other apps can play it too */
export function moveClip(name) {
  const mv = MOVES[name], fps = 30, n = Math.round(mv.len * fps) + 1, times = [], q = {}, y = [];
  const e = new THREE.Euler(), Q = new THREE.Quaternion();
  for (let i = 0; i < n; i++) {
    const t = i / fps; times.push(t); const p = mv.f(Math.min(t, mv.len));
    for (const [b] of BONES) { const r = p[b] || [0, 0, 0]; Q.setFromEuler(e.set(r[0], r[1], r[2])); (q[b] ||= []).push(Q.x, Q.y, Q.z, Q.w); }
    y.push(p._y || 0);
  }
  return { name: mv.label, times, q, y };
}
export function clipFromData(d, rig) {   // (moves are kept by our 21 joints; each rig bone takes the turn of its joint)
  const tracks = []; for (const [n, , j] of rig.list) if (d.q[j]) tracks.push(new THREE.QuaternionKeyframeTrack(n + '.quaternion', d.times, d.q[j]));
  const r0 = rig.list[0], H = rig.J[r0[2]];
  if (d.y) { const v = []; for (let i = 0; i < d.times.length; i++) v.push(H[0] + (d.x ? d.x[i] : 0), H[1] + d.y[i], H[2] + (d.z ? d.z[i] : 0)); tracks.push(new THREE.VectorKeyframeTrack(r0[0] + '.position', d.times, v)); }
  return new THREE.AnimationClip(d.name, -1, tracks);
}

/* ---------------- 🎬 Mixamo (or any humanoid) moves → our bones ---------------- */
const norm = (s) => s.toLowerCase().replace(/^.*mixamorig[:_]?/, '').replace(/[^a-z0-9]/g, '');
/** take the first animation of a humanoid file (Mixamo FBX "without skin" is perfect) and copy it onto our 21 bones */
export function retarget(src, rig, clipIndex = 0) {
  const clip = src.clips[clipIndex]; if (!clip) throw new Error('This file has no animation');
  const obj = src.scene; obj.updateMatrixWorld(true);
  const by = {}; obj.traverse((o) => { if (o.isBone || o.type === 'Object3D' || o.isGroup) { const k = norm(o.name); if (k && !by[k]) by[k] = o; } });
  const map = {};
  for (const [n] of BONES) { let k = norm(n); if (n === 'Spine1' && by.spine2) k = 'spine2'; if (by[k]) map[n] = by[k]; }
  for (const need of ['Hips', 'LeftArm', 'RightArm', 'LeftUpLeg', 'RightUpLeg']) if (!map[need]) throw new Error('Not a humanoid skeleton (no ' + need + ' bone). Use a Mixamo move (FBX).');
  // rest pose of the source (before the clip plays) and the direction of each bone
  const restQ = {}, dirS = {}, w = new THREE.Vector3(), w2 = new THREE.Vector3();
  for (const n in map) restQ[n] = map[n].getWorldQuaternion(new THREE.Quaternion());
  const kidOf = (n) => (KIDS[n] || []).find((k) => CHAIN(k) === CHAIN(n) || (n === 'Spine1' && k === 'Neck') || (n === 'Hips' && k === 'Spine'));
  for (const n in map) {
    const k = kidOf(n);
    if (k && map[k]) { map[n].getWorldPosition(w); map[k].getWorldPosition(w2); dirS[n] = w2.sub(w).normalize().clone(); }
  }
  const dirT = {}; for (const [n] of BONES) { const k = kidOf(n); if (k) dirT[n] = new THREE.Vector3(...rig.J[k]).sub(new THREE.Vector3(...rig.J[n])).normalize(); }
  const align = {};   // turns our bone so it points like the source bone at rest
  for (const [n, p] of BONES) align[n] = dirS[n] && dirT[n] ? new THREE.Quaternion().setFromUnitVectors(dirT[n], dirS[n]) : (p && align[p] ? align[p].clone() : new THREE.Quaternion());
  align.Hips = new THREE.Quaternion(); align.Spine = new THREE.Quaternion();   // the body keeps standing straight
  const hipRest = map.Hips.getWorldPosition(new THREE.Vector3()), floor = (() => { const b = new THREE.Box3().setFromObject(obj); return b.min.y; })();
  const scale = (rig.J.Hips[1]) / Math.max(1e-6, hipRest.y - floor);
  const mixer = new THREE.AnimationMixer(obj), act = mixer.clipAction(clip); act.play();
  const fps = 30, n = Math.max(2, Math.round(clip.duration * fps) + 1), times = [], q = {}, x = [], y = [], z = [];
  const world = {}, Q = new THREE.Quaternion();
  for (let i = 0; i < n; i++) {
    const t = Math.min(clip.duration, i / fps); mixer.setTime(t); obj.updateMatrixWorld(true); times.push(t);
    for (const [b, p] of BONES) {
      let wq;
      if (map[b]) { wq = map[b].getWorldQuaternion(new THREE.Quaternion()).multiply(restQ[b].clone().invert()).multiply(align[b]); }
      else wq = p ? world[p].clone() : new THREE.Quaternion();
      world[b] = wq;
      const local = p ? world[p].clone().invert().multiply(wq) : wq;
      (q[b] ||= []).push(local.x, local.y, local.z, local.w);
    }
    map.Hips.getWorldPosition(w); x.push((w.x - hipRest.x) * scale); y.push((w.y - hipRest.y) * scale); z.push((w.z - hipRest.z) * scale);
  }
  mixer.stopAllAction();
  return { name: (clip.name || 'Move').replace(/^mixamo\.com$/i, 'Mixamo move').slice(0, 30), times, q, x, y, z };
}

/* ---------------- 😀 face spot ---------------- */
const faceCanvas = {};
/** simple built-in test faces (drawn here, so the app works without the internet) */
export function testFace(kind) {
  if (faceCanvas[kind]) return faceCanvas[kind];
  const c = document.createElement('canvas'); c.width = c.height = 256; const g = c.getContext('2d'); g.lineCap = 'round'; g.fillStyle = g.strokeStyle = '#111';
  const eye = (x, y, r = 18) => { g.beginPath(); g.ellipse(x, y, r * 0.75, r, 0, 0, 7); g.fill(); };
  if (kind === 'normal') { eye(88, 100); eye(168, 100); g.lineWidth = 12; g.beginPath(); g.arc(128, 150, 40, 0.25 * Math.PI, 0.75 * Math.PI); g.stroke(); }
  if (kind === 'kick') { eye(88, 108, 15); eye(168, 108, 15); g.lineWidth = 12; g.beginPath(); g.moveTo(60, 70); g.lineTo(112, 88); g.moveTo(196, 70); g.lineTo(144, 88); g.stroke(); g.beginPath(); g.moveTo(92, 182); g.lineTo(164, 182); g.stroke(); }
  if (kind === 'surprise') { eye(88, 96, 22); eye(168, 96, 22); g.lineWidth = 12; g.beginPath(); g.ellipse(128, 180, 20, 28, 0, 0, 7); g.stroke(); }
  if (kind === 'happy') { g.lineWidth = 12; g.beginPath(); g.arc(88, 108, 20, Math.PI * 1.1, Math.PI * 1.9); g.stroke(); g.beginPath(); g.arc(168, 108, 20, Math.PI * 1.1, Math.PI * 1.9); g.stroke(); g.beginPath(); g.moveTo(76, 146); g.quadraticCurveTo(128, 230, 180, 146); g.closePath(); g.fill(); }
  if (kind === 'shock') { g.fillStyle = '#fff'; g.beginPath(); g.arc(88, 96, 26, 0, 7); g.arc(168, 96, 26, 0, 7); g.fill(); g.fillStyle = '#111'; eye(88, 96, 9); eye(168, 96, 9); g.beginPath(); g.ellipse(128, 186, 26, 38, 0, 0, 7); g.fill(); }
  if (kind === 'sad') { eye(88, 108); eye(168, 108); g.lineWidth = 12; g.beginPath(); g.arc(128, 200, 40, 1.2 * Math.PI, 1.8 * Math.PI); g.stroke(); g.fillStyle = '#4aa3ff'; g.beginPath(); g.ellipse(70, 145, 8, 14, 0, 0, 7); g.fill(); }
  const t = new THREE.CanvasTexture(c); t.colorSpace = THREE.SRGBColorSpace; faceCanvas[kind] = t; return t;
}
/** project a face picture onto the head (it bends with the head's shape), with a soft skin layer under it to hide the old face */
export function putFace(rig, face, tex, skin) {
  removeFace(rig);
  if (!face || !face.on) return null;
  rig.root.updateMatrixWorld(true);
  const rc = new THREE.Raycaster(), o = new THREE.Vector3(face.x, face.y, 5);
  rc.set(o, new THREE.Vector3(0, 0, -1)); const hit = rc.intersectObjects(rig.meshes, false)[0];
  if (!hit) return null;
  const ori = new THREE.Euler(0, 0, 0), inv = rig.bones.Head.matrixWorld.clone().invert(), depth = Math.max(face.w, face.h) * 0.9;
  const mk = (w, h) => { const g = new DecalGeometry(hit.object, hit.point, ori, new THREE.Vector3(w, h, depth)); g.applyMatrix4(inv); return g; };
  const out = [];
  if (face.cover !== false) {
    const c = document.createElement('canvas'); c.width = c.height = 128; const g = c.getContext('2d'), gr = g.createRadialGradient(64, 64, 22, 64, 64, 64); gr.addColorStop(0, '#fff'); gr.addColorStop(0.5, '#fff'); gr.addColorStop(1, 'rgba(255,255,255,0)'); g.fillStyle = gr; g.fillRect(0, 0, 128, 128);
    const m = new THREE.MeshStandardMaterial({ map: new THREE.CanvasTexture(c), color: new THREE.Color(skin || '#e9c27b'), transparent: true, depthWrite: false, polygonOffset: true, polygonOffsetFactor: -2, polygonOffsetUnits: -2, roughness: 0.75 });
    const p = new THREE.Mesh(mk(face.w * 1.12, face.h * 1.12), m); p.renderOrder = 2; p.name = 'FaceSkin'; rig.bones.Head.add(p); out.push(p);
  }
  const fm = new THREE.MeshStandardMaterial({ map: tex, transparent: true, depthWrite: false, polygonOffset: true, polygonOffsetFactor: -4, polygonOffsetUnits: -4, roughness: 0.75 });
  const f = new THREE.Mesh(mk(face.w, face.h), fm); f.renderOrder = 3; f.name = 'FacePreview'; rig.bones.Head.add(f); out.push(f);
  rig.faceMeshes = out; return out;
}
export function removeFace(rig) { for (const m of rig.faceMeshes || []) m.parent && m.parent.remove(m); rig.faceMeshes = []; }
/** a first guess for the face box: the front of the head */
export function autoFace(J) {
  const neck = J.Neck[1], hh = H0 - neck;
  return { on: true, x: 0, y: neck + hh * 0.45, w: hh * 0.62, h: hh * 0.56, eyes: [[-0.22, 0.38], [0.22, 0.38]], mouth: [0, 0.75], cover: true };
}
/** the surface's own colour where a ray hit it (picture × material colour) */
export function colourAt(h) {
  const m = Array.isArray(h.object.material) ? h.object.material[h.face ? h.face.materialIndex : 0] : h.object.material;
  const c = new THREE.Color(1, 1, 1), img = m && m.map && m.map.image;
  if (img && h.uv && img.width) {
    let cv = img.__rsCanvas;
    if (!cv) { cv = document.createElement('canvas'); cv.width = img.width; cv.height = img.height; cv.getContext('2d', { willReadFrequently: true }).drawImage(img, 0, 0); try { img.__rsCanvas = cv; } catch (e) { /* frozen */ } }
    const y = m.map.flipY ? 1 - h.uv.y : h.uv.y, d = cv.getContext('2d').getImageData(Math.floor(((h.uv.x % 1) + 1) % 1 * (img.width - 1)), Math.floor(((y % 1) + 1) % 1 * (img.height - 1)), 1, 1).data;
    c.setRGB(d[0] / 255, d[1] / 255, d[2] / 255, THREE.SRGBColorSpace);
  }
  if (m && m.color) c.multiply(m.color);
  return c;
}
/** the head's colour around the face box (for the skin layer): the most common colour of a ring of spots */
export function skinColour(rig, face) {
  rig.root.updateMatrixWorld(true);
  const rc = new THREE.Raycaster(), bins = new Map();
  for (const r of [0.62, 0.72]) for (let k = 0; k < 24; k++) {
    const a = k / 24 * Math.PI * 2; rc.set(new THREE.Vector3(face.x + Math.cos(a) * face.w * r, face.y + Math.sin(a) * face.h * r, 5), new THREE.Vector3(0, 0, -1));
    const h = rc.intersectObjects(rig.meshes, false)[0]; if (!h || h.point.y < rig.J.Neck[1]) continue;
    const c = colourAt(h), s = c.clone().convertLinearToSRGB(), key = [s.r, s.g, s.b].map((v) => Math.round(v * 10)).join(',');
    const b = bins.get(key) || { n: 0, c: new THREE.Color(0, 0, 0) }; b.n++; b.c.add(c); bins.set(key, b);
  }
  let best = null; for (const b of bins.values()) if (!best || b.n > best.n) best = b;
  return best ? '#' + best.c.multiplyScalar(1 / best.n).getHexString() : '#e9c27b';
}

/* ---------------- 💾 save ---------------- */
/** the finished character as one .glb: bones, skin, the test moves + your Mixamo moves, the face box in "extras" */
export async function exportGlb(rig, meta, clipsData) {
  removeFace(rig); applyPose(rig, {}, {});
  rig.root.userData.rigStudio = { v: 2, rig: rig.type, bones: rig.type === 'full' ? 'mixamo' : 'roblox-' + rig.type, mode: meta.mode, face: meta.face, skin: meta.skin || '', height: H0, joints: rig.J };
  const clips = clipsData.map((d) => clipFromData(d, rig));
  // colour pictures without see-through parts are saved as JPEG (a much smaller file)
  for (const m of rig.meshes.flatMap((x) => Array.isArray(x.material) ? x.material : [x.material])) if (m.map && !m.transparent && !(m.alphaTest > 0)) m.map.userData.mimeType = 'image/jpeg';
  const out = await new GLTFExporter().parseAsync(rig.root, { binary: true, animations: clips, onlyVisible: true });
  return new Uint8Array(out);
}
