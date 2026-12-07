// 🔢 Number Buddy — an original FFTEdit footballer: a big number on the shirt (front and back) is the only marking.
import * as THREE from 'three';

const tex = (w, h, f) => { const c = document.createElement('canvas'); c.width = w; c.height = h; f(c.getContext('2d'), w, h); const t = new THREE.CanvasTexture(c); t.colorSpace = THREE.SRGBColorSpace; t.anisotropy = 4; return t; };
const rbox = (w, h, d, r = 0.08) => { r = Math.min(r, w / 2 - 0.001, h / 2 - 0.001);
  const s = new THREE.Shape(), x = -w / 2, y = -h / 2;
  s.moveTo(x + r, y); s.lineTo(x + w - r, y); s.quadraticCurveTo(x + w, y, x + w, y + r); s.lineTo(x + w, y + h - r); s.quadraticCurveTo(x + w, y + h, x + w - r, y + h);
  s.lineTo(x + r, y + h); s.quadraticCurveTo(x, y + h, x, y + h - r); s.lineTo(x, y + r); s.quadraticCurveTo(x, y, x + r, y);
  const b = Math.min(r, d / 2) * 0.8; const g = new THREE.ExtrudeGeometry(s, { depth: d - 2 * b, bevelEnabled: true, bevelSize: b, bevelThickness: b, bevelSegments: 3, curveSegments: 6 });
  g.translate(0, 0, -(d - 2 * b) / 2); g.computeVertexNormals(); return g; };
const M = (c, o = {}) => new THREE.MeshStandardMaterial({ color: c, roughness: 0.65, ...o });
const add = (p, geo, mat, x = 0, y = 0, z = 0) => { const m = new THREE.Mesh(geo, mat); m.position.set(x, y, z); m.castShadow = true; m.receiveShadow = true; p.add(m); return m; };

export const KITS = [
  { shirt: '#e63946', trim: '#ffffff', shorts: '#1d1d2b', boots: '#ffd60a', hair: '#2a1a10' },
  { shirt: '#1d6fe8', trim: '#ffd60a', shorts: '#ffffff', boots: '#ff4d6d', hair: '#111111' },
  { shirt: '#ffd60a', trim: '#1d1d2b', shorts: '#1d1d2b', boots: '#00c2ff', hair: '#5b3a1e' },
  { shirt: '#18b26b', trim: '#ffffff', shorts: '#0f3d2a', boots: '#ff8c1a', hair: '#c98a3a' },
  { shirt: '#8b5cf6', trim: '#ffffff', shorts: '#2b1d4a', boots: '#7cff4d', hair: '#111111' },
  { shirt: '#ff8c1a', trim: '#1d1d2b', shorts: '#ffffff', boots: '#1d6fe8', hair: '#2a1a10' },
  { shirt: '#ffffff', trim: '#e63946', shorts: '#e63946', boots: '#1d1d2b', hair: '#5b3a1e' },
  { shirt: '#111827', trim: '#22d3ee', shorts: '#111827', boots: '#f472b6', hair: '#d9a066' },
  { shirt: '#ec4899', trim: '#ffffff', shorts: '#3b0a24', boots: '#facc15', hair: '#111111' },
  { shirt: '#06b6d4', trim: '#0f172a', shorts: '#0f172a', boots: '#f97316', hair: '#2a1a10' },
];
const SKINS = ['#f1c9a5', '#d9a57b', '#a86b45', '#f6d7bd', '#c58c5c', '#7a4a2b'];

const shirtTex = (k, num, back) => tex(512, 512, (g, w, h) => {
  g.fillStyle = k.shirt; g.fillRect(0, 0, w, h);
  g.fillStyle = 'rgba(255,255,255,.07)'; for (let x = 0; x < w; x += 64) g.fillRect(x, 0, 32, h);   // soft fabric stripes
  if (!back) { g.fillStyle = k.trim; g.beginPath(); g.moveTo(186, 0); g.lineTo(256, 92); g.lineTo(326, 0); g.lineTo(296, 0); g.lineTo(256, 56); g.lineTo(216, 0); g.fill(); }   // V collar
  else { g.fillStyle = k.trim; g.fillRect(170, 0, 172, 22); }
  g.fillStyle = k.trim; g.fillRect(0, 0, 26, h); g.fillRect(w - 26, 0, 26, h);   // side stripes
  const t = String(num); let fs = back ? 330 : 280; g.font = `900 ${fs}px Arial Black, Impact, sans-serif`; while (g.measureText(t).width > 420) { fs -= 10; g.font = `900 ${fs}px Arial Black, Impact, sans-serif`; }
  g.textAlign = 'center'; g.textBaseline = 'middle'; g.lineJoin = 'round';
  const light = ['#ffffff', '#ffd60a', '#06b6d4'].includes(k.shirt);
  g.lineWidth = 26; g.strokeStyle = light ? '#1d1d2b' : '#1d1d2b'; g.strokeText(t, w / 2, back ? h * 0.52 : h * 0.6);
  g.fillStyle = light ? k.trim === '#ffffff' ? '#e63946' : k.trim : '#ffffff'; g.fillText(t, w / 2, back ? h * 0.52 : h * 0.6);
});
const faceTex = () => tex(256, 256, (g, w, h) => {
  g.clearRect(0, 0, w, h);
  for (const x of [82, 174]) {   // big friendly eyes
    g.fillStyle = '#ffffff'; g.beginPath(); g.ellipse(x, 118, 34, 42, 0, 0, 7); g.fill();
    g.fillStyle = '#2a1a10'; g.beginPath(); g.ellipse(x + 4, 126, 23, 29, 0, 0, 7); g.fill();
    g.fillStyle = '#ffffff'; g.beginPath(); g.arc(x + 12, 110, 9, 0, 7); g.fill(); g.beginPath(); g.arc(x - 4, 140, 4.5, 0, 7); g.fill();
  }
  g.strokeStyle = '#2a1a10'; g.lineCap = 'round'; g.lineWidth = 11; g.beginPath(); g.moveTo(48, 62); g.quadraticCurveTo(82, 46, 114, 60); g.moveTo(142, 60); g.quadraticCurveTo(174, 46, 208, 62); g.stroke();   // brows
  g.fillStyle = '#7a2a2a'; g.beginPath(); g.moveTo(96, 186); g.quadraticCurveTo(128, 236, 160, 186); g.closePath(); g.fill();   // open grin
  g.fillStyle = '#ffffff'; g.fillRect(102, 186, 52, 10);
  g.fillStyle = 'rgba(255,120,120,.35)'; g.beginPath(); g.arc(44, 176, 18, 0, 7); g.fill(); g.beginPath(); g.arc(212, 176, 18, 0, 7); g.fill();   // cheeks
});

// one Number Buddy: returns { root, legL, legR, armL, armR, top }
export function makeNumKid(i, num) {
  const k = KITS[i % KITS.length], skinC = SKINS[i % SKINS.length];
  const skin = M(skinC), shirt = M(k.shirt), trim = M(k.trim), shorts = M(k.shorts), boot = M(k.boots, { roughness: 0.35 }), hair = M(k.hair, { roughness: 0.55 }), white = M('#ffffff');
  const front = new THREE.MeshStandardMaterial({ map: shirtTex(k, num, false), roughness: 0.65 }), back = new THREE.MeshStandardMaterial({ map: shirtTex(k, num, true), roughness: 0.65 });
  const root = new THREE.Group();
  // body (the shirt) — front and back carry the number
  const torso = add(root, new THREE.BoxGeometry(1.2, 1.25, 0.66), [shirt, shirt, shirt, shirt, front, back], 0, 2.3, 0);
  add(root, rbox(1.26, 0.12, 0.7, 0.05), trim, 0, 2.95, 0);   // collar band
  add(root, rbox(1.22, 0.36, 0.68, 0.1), shorts, 0, 1.6, 0);   // shorts waist
  // head
  const head = new THREE.Group(); head.position.set(0, 3.55, 0); root.add(head);
  add(head, rbox(1.0, 0.95, 0.92, 0.28), skin);
  const face = new THREE.Mesh(new THREE.PlaneGeometry(0.9, 0.9), new THREE.MeshStandardMaterial({ map: faceTex(), transparent: true, roughness: 0.8 })); face.position.set(0, -0.02, 0.475); head.add(face);
  add(head, rbox(0.14, 0.2, 0.12, 0.05), skin, -0.53, 0, 0); add(head, rbox(0.14, 0.2, 0.12, 0.05), skin, 0.53, 0, 0);   // ears
  // hair: a round cap with a big front swoop
  add(head, rbox(1.06, 0.34, 0.98, 0.16), hair, 0, 0.42, -0.02);
  const sw = add(head, rbox(0.62, 0.3, 0.5, 0.14), hair, 0.16, 0.6, 0.2); sw.rotation.z = -0.35;
  add(head, rbox(1.08, 0.13, 1.0, 0.05), white, 0, 0.26, 0);   // sweatband
  add(head, rbox(1.08, 0.13, 1.0, 0.05), M(k.trim === '#ffffff' ? k.shirt : k.trim), 0, 0.26, 0).scale.set(1.001, 0.4, 1.001);
  // arms (pivot at the shoulder)
  const arm = (side) => { const a = new THREE.Group(); a.position.set(side * 0.78, 2.85, 0); root.add(a);
    add(a, rbox(0.42, 0.5, 0.46, 0.12), shirt, 0, -0.2, 0);   // short sleeve
    add(a, rbox(0.44, 0.08, 0.48, 0.03), trim, 0, -0.44, 0);
    add(a, rbox(0.32, 0.6, 0.34, 0.12), skin, 0, -0.78, 0);
    add(a, rbox(0.36, 0.12, 0.38, 0.05), white, 0, -0.98, 0);   // wristband
    add(a, rbox(0.34, 0.22, 0.36, 0.11), skin, 0, -1.14, 0); return a; };
  // legs (pivot at the hip)
  const leg = (side) => { const l = new THREE.Group(); l.position.set(side * 0.3, 1.5, 0); root.add(l);
    add(l, rbox(0.5, 0.4, 0.6, 0.12), shorts, 0, -0.12, 0);
    add(l, rbox(0.36, 0.3, 0.4, 0.1), skin, 0, -0.45, 0);   // knee
    add(l, rbox(0.4, 0.62, 0.44, 0.12), shirt, 0, -0.85, 0);   // sock
    add(l, rbox(0.42, 0.08, 0.46, 0.03), trim, 0, -0.66, 0); add(l, rbox(0.42, 0.08, 0.46, 0.03), trim, 0, -0.8, 0);
    add(l, rbox(0.46, 0.28, 0.72, 0.12), boot, 0, -1.3, 0.1);   // boot
    add(l, rbox(0.48, 0.06, 0.74, 0.03), white, 0, -1.43, 0.1);   // sole
    return l; };
  const armL = arm(-1), armR = arm(1), legL = leg(-1), legR = leg(1);
  return { root, armL, armR, legL, legR, head, top: 4.15 };
}
