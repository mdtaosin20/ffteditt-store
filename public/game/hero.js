// 🧍 FF T EDITT hero (the owner's own character, red style): built once from simple shapes, merged per material
// (few draw calls), then copied for every player. Parts: body (torso, hoodie, head, hair), two legs, two arms —
// each leg / arm is its own piece so the game can swing it like before.
// Sizes are in "hero units"; the game scales them (K) to its players.
import * as THREE from 'three';

const tex = (w, h, f) => { const S = 2, c = document.createElement('canvas'); c.width = w * S; c.height = h * S; const g = c.getContext('2d'); g.scale(S, S); f(g, w, h); const t = new THREE.CanvasTexture(c); t.colorSpace = THREE.SRGBColorSpace; t.anisotropy = 8; return t; };
const rbox = (w, h, d, r = 0.08) => {
  const s = new THREE.Shape(), x = -w / 2, y = -h / 2;
  s.moveTo(x + r, y); s.lineTo(x + w - r, y); s.quadraticCurveTo(x + w, y, x + w, y + r); s.lineTo(x + w, y + h - r); s.quadraticCurveTo(x + w, y + h, x + w - r, y + h);
  s.lineTo(x + r, y + h); s.quadraticCurveTo(x, y + h, x, y + h - r); s.lineTo(x, y + r); s.quadraticCurveTo(x, y, x + r, y);
  const g = new THREE.ExtrudeGeometry(s, { depth: Math.max(0.001, d - 2 * r * 0.8), bevelEnabled: true, bevelThickness: r * 0.8, bevelSize: r * 0.8, bevelSegments: 3, curveSegments: 6 });
  g.translate(0, 0, -(d - 2 * r * 0.8) / 2); return g;
};

// merge the meshes of a group into one mesh per material (positions baked)
function bake(group) {
  group.updateMatrixWorld(true);
  const by = new Map();
  group.traverse((o) => { if (!o.isMesh) return; const k = o.material.uuid; if (!by.has(k)) by.set(k, { mat: o.material, list: [] }); by.get(k).list.push(o); });
  const out = [];
  for (const { mat, list } of by.values()) {
    const pos = [], nor = [], uv = [];
    for (const m of list) {
      let g = m.geometry.index ? m.geometry.toNonIndexed() : m.geometry.clone();
      g.applyMatrix4(m.matrixWorld);
      pos.push(g.attributes.position.array); nor.push(g.attributes.normal.array);
      uv.push(g.attributes.uv ? g.attributes.uv.array : new Float32Array(g.attributes.position.count * 2));
    }
    const cat = (arrs) => { const n = arrs.reduce((a, b) => a + b.length, 0), r = new Float32Array(n); let o = 0; for (const a of arrs) { r.set(a, o); o += a.length; } return r; };
    const geo = new THREE.BufferGeometry();
    geo.setAttribute('position', new THREE.BufferAttribute(cat(pos), 3)); geo.setAttribute('normal', new THREE.BufferAttribute(cat(nor), 3)); geo.setAttribute('uv', new THREE.BufferAttribute(cat(uv), 2));
    geo.computeBoundingSphere();
    const mesh = new THREE.Mesh(geo, mat); mesh.castShadow = true; mesh.receiveShadow = true; out.push(mesh);
  }
  return out;
}

export function makeHeroKit(name = 'FF T EDITT') {
  name = String(name || 'FF T EDITT').slice(0, 16);
  const M = (c, o = {}) => new THREE.MeshStandardMaterial({ color: c, roughness: 0.7, ...o });
  const skin = M('#f3d4bd', { roughness: 0.5 }), black = M('#17171a', { roughness: 0.65 }), hoodM = M('#141417', { roughness: 0.8 }), red = M('#d4141c', { roughness: 0.5 }),
    white = M('#f3f3f3', { roughness: 0.45 }), silver = M('#c9ccd2', { metalness: 0.9, roughness: 0.25 }), hair = M('#121216', { roughness: 0.4 }), hair2 = M('#22222a', { roughness: 0.4 }),
    dark1 = M('#1c1c20'), dark2 = M('#2a2a30'), hem = M('#101013'), lace = M('#111111'), pocket = M('#1d1d21');
  const heart = (g, x, y, s, fill) => { g.save(); g.translate(x, y); g.scale(s, s); g.beginPath(); g.moveTo(0, 30); g.bezierCurveTo(-55, -10, -30, -55, 0, -25); g.bezierCurveTo(30, -55, 55, -10, 0, 30); g.closePath(); g.fillStyle = fill; g.fill(); g.restore(); };
  const crown = (g, x, y, s, col) => { g.save(); g.translate(x, y); g.scale(s, s); g.fillStyle = col; g.beginPath(); g.moveTo(-40, 16); g.lineTo(-46, -20); g.lineTo(-20, 0); g.lineTo(0, -30); g.lineTo(20, 0); g.lineTo(46, -20); g.lineTo(40, 16); g.closePath(); g.fill(); g.fillRect(-40, 21, 80, 8); for (const [px, py] of [[-46, -24], [0, -35], [46, -24]]) { g.beginPath(); g.arc(px, py, 6, 0, 7); g.fill(); } g.fillStyle = '#17171a'; for (const px of [-20, 0, 20]) { g.beginPath(); g.arc(px, 6, 4, 0, 7); g.fill(); } g.restore(); };
  const chestT = tex(512, 512, (g) => {
    crown(g, 256, 120, 1.3, '#f2f2f2');
    heart(g, 380, 150, 1.3, '#e3222b'); g.save(); g.strokeStyle = '#fff'; g.lineWidth = 4; for (let i = -2; i <= 2; i++) { g.beginPath(); g.moveTo(350 + i * 12, 110); g.lineTo(380 + i * 12, 190); g.stroke(); } g.restore(); heart(g, 380, 150, 0.7, '#1a1a1a');
    g.fillStyle = '#ffffff'; g.textAlign = 'center'; let fs = 104; do { g.font = `italic 900 ${fs}px Impact, Arial Black, sans-serif`; fs -= 2; } while (fs > 30 && g.measureText(name).width > 420); g.fillText(name, 256, 290);   // the name on the chest (editable, shrinks to fit)
    heart(g, 256, 345, 0.75, '#e3222b');
  });
  const flamesT = tex(256, 512, (g, w, h) => { g.fillStyle = '#121214'; g.fillRect(0, 0, w, h);
    for (let k = 0; k < 7; k++) { const x = k * 40 - 10, grd = g.createLinearGradient(0, h, 0, h * 0.35); grd.addColorStop(0, '#ff2a16'); grd.addColorStop(0.6, '#d10f12'); grd.addColorStop(1, 'rgba(160,0,0,0)');
      g.fillStyle = grd; g.beginPath(); g.moveTo(x, h); g.quadraticCurveTo(x - 10, h * 0.7, x + 18, h * (0.38 + (k % 3) * 0.06)); g.quadraticCurveTo(x + 10, h * 0.65, x + 44, h * 0.6); g.quadraticCurveTo(x + 40, h * 0.8, x + 46, h); g.closePath(); g.fill(); }
    g.fillStyle = '#121214'; g.fillRect(0, h * 0.9, w, h * 0.1); });
  const cargoT = tex(256, 512, (g, w, h) => { g.fillStyle = '#141416'; g.fillRect(0, 0, w, h); for (let k = 0; k < 900; k++) { g.fillStyle = `rgba(255,255,255,${Math.random() * 0.06})`; g.fillRect(Math.random() * w, Math.random() * h, 2, 2); }
    g.strokeStyle = '#2b2b30'; g.lineWidth = 4; g.strokeRect(40, h * 0.5, w - 80, h * 0.22);
    g.strokeStyle = '#c4121a'; g.lineWidth = 12; g.lineCap = 'round'; g.beginPath(); g.moveTo(70, h * 0.28); g.lineTo(190, h * 0.42); g.moveTo(190, h * 0.28); g.lineTo(70, h * 0.42); g.stroke();
    g.lineWidth = 8; g.beginPath(); g.ellipse(100, h * 0.62, 26, 14, -0.4, 0, 7); g.stroke(); g.beginPath(); g.ellipse(156, h * 0.62, 26, 14, 0.4, 0, 7); g.stroke(); g.fillStyle = '#c4121a'; g.fillRect(118, h * 0.6, 20, 16);
    g.beginPath(); g.moveTo(118, h * 0.63); g.lineTo(100, h * 0.72); g.moveTo(138, h * 0.63); g.lineTo(156, h * 0.72); g.stroke(); });
  const faceT = tex(256, 256, (g) => {   // (the eyes are separate meshes, so they can look around and blink)
    g.strokeStyle = '#141414'; g.lineWidth = 6; g.lineCap = 'round'; g.beginPath(); g.arc(128, 150, 26, 0.25 * Math.PI, 0.75 * Math.PI); g.stroke();
    g.lineWidth = 4; for (const s of [-1, 1]) { g.beginPath(); g.moveTo(128 + s * 26, 92); g.lineTo(128 + s * 54, 90); g.stroke(); } });
  const dMat = (t) => new THREE.MeshStandardMaterial({ map: t, transparent: true, roughness: 0.8, polygonOffset: true, polygonOffsetFactor: -2 });
  const chestM = dMat(chestT), flamesM = dMat(flamesT), cargoD = dMat(cargoT), faceM = dMat(faceT), cargoM = new THREE.MeshStandardMaterial({ map: cargoT, roughness: 0.85 });
  const add = (p, geo, mat, x = 0, y = 0, z = 0) => { const m = new THREE.Mesh(geo, mat); m.position.set(x, y, z); p.add(m); return m; };
  const decal = (p, w, h, mat, x, y, z, ry = 0) => { const m = add(p, new THREE.PlaneGeometry(w, h), mat, x, y, z); m.rotation.y = ry; return m; };

  // ---- body (torso + head + hair), around (0,0,0) at the feet
  const body = new THREE.Group();
  add(body, rbox(1.12, 1.2, 0.62, 0.1), black, 0, 2.25, 0);
  decal(body, 0.96, 0.96, chestM, 0, 2.27, 0.315);
  add(body, rbox(1.14, 0.14, 0.64, 0.05), black, 0, 1.68, 0);
  add(body, rbox(0.5, 0.24, 0.05, 0.04), pocket, 0, 1.84, 0.32);
  const hd = add(body, new THREE.TorusGeometry(0.36, 0.13, 10, 20), hoodM, 0, 2.86, -0.08); hd.rotation.x = Math.PI / 2.4; hd.scale.set(1.15, 1, 1);
  add(body, new THREE.TorusGeometry(0.3, 0.045, 6, 20, Math.PI), red, 0, 2.9, 0.07).rotation.x = -Math.PI / 2.3;
  for (const s of [-1, 1]) add(body, new THREE.CylinderGeometry(0.018, 0.018, 0.26, 6), white, s * 0.12, 2.72, 0.33);
  const head = new THREE.Group(); head.position.set(0, 3.42, 0); body.add(head);
  add(head, rbox(0.9, 0.86, 0.86, 0.2), skin);
  decal(head, 0.82, 0.82, faceM, 0, -0.04, 0.435);
  const capm = add(head, new THREE.SphereGeometry(0.6, 24, 14, 0, Math.PI * 2, 0, Math.PI * 0.5), hair, 0, 0.3, -0.03); capm.scale.set(1.12, 0.62, 1.1);
  const bk = add(head, new THREE.SphereGeometry(0.6, 20, 14), hair, 0, 0.1, -0.22); bk.scale.set(1.08, 0.78, 0.72);
  for (const s of [-1, 1]) for (let i = 0; i < 4; i++) { const st = add(head, new THREE.ConeGeometry(0.14, 0.44, 4), i % 2 ? hair2 : hair, s * 0.67, 0.2 - i * 0.04, 0.3 - i * 0.22); st.scale.z = 0.45; st.rotation.set(Math.PI - 0.15, s * Math.PI / 2, s * 0.25); }
  const strand = (x, y, z, rx, ry, rz, len = 0.5, wid = 0.17, m = hair) => { const st = add(head, new THREE.ConeGeometry(wid * 1.35, len, 8, 1), m, x, y, z); st.scale.z = 0.62; st.rotation.set(rx, ry, rz); return st; };
  for (let row = 0; row < 4; row++) for (let i = 0; i < 13; i++) {
    const a = Math.PI * 0.02 + (i / 12) * Math.PI * 0.96 + row * 0.04, r = 0.66 + row * 0.01, x = Math.cos(a) * r, z = -Math.sin(a) * r * 0.9 - 0.06, y = 0.52 - row * 0.2;
    strand(x, y, z, Math.PI + (-0.3 + Math.sin(a) * 0.45), -a + Math.PI / 2, Math.cos(a) * 0.45, 0.48 + row * 0.05, 0.2, (i + row) % 3 ? hair : hair2);
  }
  for (const [x, z, sc] of [[-0.25, 0.05, 1], [0.22, 0, 1.05], [0, -0.25, 1.1], [-0.05, 0.22, 0.9], [0.3, -0.28, 0.9], [-0.32, -0.25, 0.95]]) { const f = add(head, new THREE.SphereGeometry(0.3, 14, 10), hair, x, 0.58, z); f.scale.set(sc, 0.62 * sc, sc); }
  for (let i = 0; i < 9; i++) { const a = (i / 9) * Math.PI * 2 + 0.3, r = 0.2 + (i % 3) * 0.1; strand(Math.cos(a) * r * 1.3, 0.74, Math.sin(a) * r * 1.3 - 0.05, -0.25 + Math.sin(a) * 0.8, 0, -Math.cos(a) * 0.8, 0.42, 0.16, i % 3 ? hair : hair2); }
  [[-0.46, 0.3, 0.6, 0.35], [-0.28, 0.28, 0.63, 0.2], [-0.08, 0.27, 0.64, 0.05], [0.12, 0.27, 0.64, -0.12], [0.32, 0.29, 0.62, -0.28], [0.5, 0.32, 0.56, -0.45]].forEach(([x, y, z, rz], i) => strand(x, y, z, Math.PI - 0.35, 0, rz + 0.25, 0.46 + (i % 2) * 0.08, 0.15, i % 2 ? hair2 : hair));
  for (const s of [-1, 1]) strand(s * 0.64, 0.05, 0.3, Math.PI - 0.1, 0, s * 0.15, 0.44, 0.12);

  // ---- one leg (pivot at the hip, y = 1.7 → 0), s = -1 left / 1 right
  const leg = (s) => {
    const g = new THREE.Group(), y0 = -1.7;
    add(g, rbox(0.56, 1.3, 0.6, 0.08), cargoM, 0, 1.05 + y0, 0);
    decal(g, 0.5, 1.22, cargoD, 0, 1.06 + y0, 0.305); decal(g, 0.5, 1.22, cargoD, 0, 1.06 + y0, -0.305, Math.PI);
    add(g, rbox(0.08, 0.42, 0.36, 0.04), dark1, s * 0.3, 0.95 + y0, 0.02); add(g, rbox(0.09, 0.06, 0.38, 0.02), dark2, s * 0.3, 1.15 + y0, 0.02);
    add(g, rbox(0.6, 0.05, 0.64, 0.02), red, 0, 0.66 + y0, 0);
    add(g, rbox(0.59, 0.18, 0.63, 0.06), hem, 0, 0.47 + y0, 0);
    for (let i = 0; i < 12; i++) { const t = i / 11, l = add(g, new THREE.TorusGeometry(0.04, 0.013, 5, 10), silver, s * (0.08 + t * 0.24), 1.62 - t * 0.55 - Math.sin(t * Math.PI) * 0.12 + y0, 0.32 - t * 0.26); l.rotation.set(i % 2 ? Math.PI / 2 : 0, s * 0.6, 0); }
    add(g, rbox(0.6, 0.36, 0.82, 0.12), red, 0, 0.27 + y0, 0.08);
    add(g, rbox(0.62, 0.13, 0.88, 0.06), white, 0, 0.07 + y0, 0.09);
    add(g, rbox(0.5, 0.22, 0.3, 0.1), white, 0, 0.23 + y0, 0.4);
    for (let i = 0; i < 4; i++) add(g, new THREE.BoxGeometry(0.3, 0.03, 0.035), lace, 0, 0.36 + i * 0.045 + y0, 0.27 - i * 0.07);
    return g;
  };
  // ---- one arm (pivot at the shoulder)
  const arm = (s) => {
    const a = new THREE.Group();
    add(a, rbox(0.52, 1.05, 0.56, 0.08), black, 0, -0.48, 0);
    decal(a, 0.5, 0.7, flamesM, 0, -0.64, 0.285); decal(a, 0.5, 0.7, flamesM, 0, -0.64, -0.285, Math.PI);
    decal(a, 0.54, 0.7, flamesM, s * 0.265, -0.64, 0, s * Math.PI / 2); decal(a, 0.54, 0.7, flamesM, -s * 0.265, -0.64, 0, -s * Math.PI / 2);
    add(a, rbox(0.54, 0.12, 0.58, 0.04), red, 0, -1.02, 0);
    add(a, rbox(0.42, 0.36, 0.46, 0.1), skin, 0, -1.24, 0);
    return a;
  };
  const kit = { body: bake(body), legL: bake(leg(-1)), legR: bake(leg(1)), armL: bake(arm(-1)), armR: bake(arm(1)),
    // where things are, in hero units
    hip: { x: 0.3, y: 1.7 }, shoulder: { x: 0.83, y: 2.82 }, eye: { x: 0.128, y: 3.41, z: 0.45 }, top: 4.35 };
  for (const k of ['body', 'legL', 'legR', 'armL', 'armR']) for (const m of kit[k]) m.geometry.computeBoundingBox();
  return kit;
}
