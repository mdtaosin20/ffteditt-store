// 🟩 Block fields for every kick game: bright toy floors with little raised squares (one tile = 8 × 8 squares,
// with a soft 2 × 2 checker). Drawn here (not photos), so the floor repeats with no join at any size.
// window.FFT_BLOCK.list = the kinds in menu order · .info[kind].name · .tile(kind, px) = a square canvas tile.
(function () {
  var B = {
    green:  { name: '🟩 Green',  base: '#8fe31c', alt: '#87d81a', line: 'rgba(60,140,0,.45)',   fill: 'rgba(160,255,60,.10)' },
    sand:   { name: '🏜️ Sand',   base: '#e2ab50', alt: '#d8a148', line: 'rgba(150,100,30,.5)',  fill: 'rgba(255,220,150,.12)' },
    snow:   { name: '❄️ Snow',   base: '#e8f0f8', alt: '#dce5ee', line: 'rgba(110,145,190,.6)', fill: 'rgba(255,255,255,.25)' },
    lava:   { name: '🌋 Lava',   base: '#4a2220', alt: '#4a2220', line: 'rgba(0,0,0,.75)',      fill: 'rgba(0,0,0,.3)', lava: true },
    pink:   { name: '🩷 Pink',   base: '#ff74ad', alt: '#f46ca4', line: 'rgba(190,50,110,.5)',  fill: 'rgba(255,200,225,.12)' },
    grey:   { name: '🩶 Grey',   base: '#a3a3a3', alt: '#9a9a9a', line: 'rgba(80,80,85,.5)',    fill: 'rgba(255,255,255,.08)' },
    blue:   { name: '🟦 Blue',   base: '#0a8fe6', alt: '#1a9bea', line: 'rgba(0,70,170,.5)',    fill: 'rgba(160,220,255,.10)' },
    purple: { name: '🟪 Purple', base: '#9939f5', alt: '#8c35ec', line: 'rgba(80,15,190,.55)',  fill: 'rgba(220,180,255,.10)' },
    brown:  { name: '🟫 Brown',  base: '#9e5e32', alt: '#955830', line: 'rgba(90,45,15,.55)',   fill: 'rgba(255,200,150,.08)' }
  };
  var cache = {};
  function rr(g, x, y, w, h, r) { g.beginPath(); g.moveTo(x + r, y); g.arcTo(x + w, y, x + w, y + h, r); g.arcTo(x + w, y + h, x, y + h, r); g.arcTo(x, y + h, x, y, r); g.arcTo(x, y, x + w, y, r); g.closePath(); }
  // 🌋 dark rock in cells, with glowing cracks between them (the cells wrap around, so the tile has no edge)
  function lava(P) {
    var c = document.createElement('canvas'); c.width = c.height = P; var g = c.getContext('2d'), im = g.createImageData(P, P), d = im.data;
    var s = 1234567, rnd = function () { s = (s * 16807) % 2147483647; return s / 2147483647; };
    var N = 11, px = [], py = [], tone = [];
    for (var i = 0; i < N; i++) { px.push(rnd()); py.push(rnd()); tone.push(0.7 + rnd() * 0.45); }
    for (var y = 0; y < P; y++) for (var x = 0; x < P; x++) {
      var u = x / P, v = y / P, d1 = 9, d2 = 9, id = 0;
      for (var k = 0; k < N; k++) for (var ox = -1; ox <= 1; ox++) for (var oy = -1; oy <= 1; oy++) {
        var dx = u - px[k] - ox, dy = v - py[k] - oy, dd = dx * dx + dy * dy;
        if (dd < d1) { d2 = d1; d1 = dd; id = k; } else if (dd < d2) d2 = dd;
      }
      var e = Math.sqrt(d2) - Math.sqrt(d1), crack = Math.exp(-Math.pow(e / 0.012, 2)), warm = Math.exp(-e / 0.05) * 0.35;
      var t = tone[id] * (0.9 + 0.2 * Math.sin(x * 0.9 + y * 0.7) * Math.sin(x * 0.31 - y * 0.53));
      var r = 52 * t + 190 * warm, gg = 24 * t + 40 * warm, b = 22 * t;
      r = r + (255 - r) * crack; gg = gg + (120 + 110 * crack - gg) * crack; b = b + (30 - b) * crack;
      var o = (y * P + x) * 4; d[o] = r; d[o + 1] = gg; d[o + 2] = b; d[o + 3] = 255;
    }
    g.putImageData(im, 0, 0); return c;
  }
  function tile(kind, P) {
    kind = B[kind] ? kind : 'green'; P = P || 768;
    var key = kind + P; if (cache[key]) return cache[key];
    var t = B[kind], c = document.createElement('canvas'); c.width = c.height = P;
    var g = c.getContext('2d'), w = 256, h = w / 2;
    if (t.lava) g.drawImage(lava(Math.min(P, 384)), 0, 0, P, P);
    g.scale(P / w, P / w);
    if (!t.lava) { g.fillStyle = t.base; g.fillRect(0, 0, w, w); g.fillStyle = t.alt; g.fillRect(0, 0, h, h); g.fillRect(h, h, h, h); }
    var st = w / 8, r = 4;
    for (var i = 0; i < 8; i++) for (var j = 0; j < 8; j++) {
      var x = i * st + st * 0.2, y = j * st + st * 0.2, dd = st * 0.6;
      rr(g, x, y, dd, dd, r); g.fillStyle = t.fill; g.fill(); g.lineWidth = 2.5; g.strokeStyle = t.line; g.stroke();
      g.beginPath(); g.moveTo(x + r, y + 1.5); g.lineTo(x + dd - r, y + 1.5); g.strokeStyle = 'rgba(255,255,255,' + (t.lava ? 0.08 : 0.35) + ')'; g.lineWidth = 1.5; g.stroke();
    }
    cache[key] = c; return c;
  }
  // a small picture of a field in perspective (for the field picker); '' = the normal striped grass
  function thumb(kind, w, h) {
    var c = document.createElement('canvas'), S = 2; c.width = w * S; c.height = h * S; var g = c.getContext('2d'); g.scale(S, S);
    var T = kind ? tile(kind, 256) : null, y = 0, rh = 3, row = 0;
    g.fillStyle = kind ? B[kind].base : '#55b553'; g.fillRect(0, 0, w, h);
    while (y < h) {
      if (T) { var tw = 8 * rh * 1.25, sy = (row % 8) * 32, x0 = w / 2 - Math.ceil(w / 2 / tw) * tw; for (var x = x0; x < w; x += tw) g.drawImage(T, 0, sy, 256, 32, x, y, tw + 0.5, rh + 0.5); }
      else { g.fillStyle = Math.floor(row / 3) % 2 ? '#5fbf5d' : '#4fae4d'; g.fillRect(0, y, w, rh + 0.5); }
      y += rh; rh *= 1.09; row++;
    }
    if (!kind) { g.strokeStyle = 'rgba(255,255,255,.9)'; g.lineWidth = 2; g.beginPath(); g.ellipse(w / 2, h * 0.62, w * 0.36, h * 0.2, 0, 0, Math.PI * 2); g.stroke(); }
    return c;
  }
  // 🟩 the field picker: a button with the chosen field's picture; tap it → all fields as pictures; tap one → it is used.
  // It drives the game's own (hidden) <select id="blockField">, so every game keeps its own saving and switching.
  function picker(sel) {
    if (!sel || sel.dataset.picker) return; sel.dataset.picker = '1'; sel.style.display = 'none';
    var lab = sel.closest('label'); if (lab && lab.firstElementChild) lab.firstElementChild.textContent = '🟩 Field';
    var name = function (k) { return k ? B[k].name : '⚽ Normal'; };
    var btn = document.createElement('button'); btn.type = 'button';
    btn.style.cssText = 'display:flex;align-items:center;gap:12px;width:100%;padding:8px;border-radius:14px;border:2px solid #ffd43b;background:#16204a;color:#fff;text-align:left;cursor:pointer;margin-top:4px';
    var draw = function () {
      btn.innerHTML = '';
      var im = thumb(sel.value, 120, 76); im.style.cssText = 'width:120px;height:76px;border-radius:9px;flex:none';
      var t = document.createElement('div'); t.innerHTML = '<div style="font-weight:800;font-size:18px"></div><div style="font-size:13px;color:#9fb0d6;margin-top:4px">tap to change ›</div>';
      t.firstChild.textContent = name(sel.value); btn.append(im, t);
    };
    draw(); sel.after(btn); sel.addEventListener('change', draw);
    btn.addEventListener('click', function (e) {
      e.preventDefault(); e.stopPropagation();
      var ov = document.createElement('div');
      ov.style.cssText = 'position:fixed;inset:0;z-index:2147483000;background:rgba(3,6,20,.78);display:flex;align-items:center;justify-content:center;padding:14px';
      var box = document.createElement('div');
      box.style.cssText = 'background:#141b3a;border:1px solid #2a3a6a;border-radius:20px;padding:16px;width:100%;max-width:520px;max-height:92vh;overflow:auto;color:#fff;font-family:inherit';
      box.innerHTML = '<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:12px"><b style="font-size:20px">Choose the field</b><button type="button" data-x style="background:none;border:0;color:#9fb0d6;font-size:26px;cursor:pointer;line-height:1">✕</button></div><div data-g style="display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px"></div>';
      var grid = box.querySelector('[data-g]');
      [''].concat(Object.keys(B)).forEach(function (k) {
        var on = sel.value === k, cell = document.createElement('button'); cell.type = 'button';
        cell.style.cssText = 'position:relative;padding:0;border-radius:12px;border:' + (on ? '4px solid #ffd43b' : '2px solid #2a3a6a') + ';background:#0f1530;color:#fff;cursor:pointer;overflow:hidden';
        var im = thumb(k, 150, 112); im.style.cssText = 'display:block;width:100%;height:auto';
        var lb = document.createElement('div'); lb.style.cssText = 'padding:6px 2px;font-weight:700;font-size:14px'; lb.textContent = name(k);
        cell.append(im, lb);
        if (on) { var ck = document.createElement('div'); ck.textContent = '✓'; ck.style.cssText = 'position:absolute;top:6px;right:6px;width:26px;height:26px;border-radius:50%;background:#ffd43b;color:#141b3a;font-weight:900;display:flex;align-items:center;justify-content:center'; cell.append(ck); }
        cell.addEventListener('click', function (ev) { ev.stopPropagation(); sel.value = k; sel.dispatchEvent(new Event('change')); ov.remove(); });
        grid.append(cell);
      });
      box.querySelector('[data-x]').addEventListener('click', function (ev) { ev.stopPropagation(); ov.remove(); });
      ov.addEventListener('click', function (ev) { ev.stopPropagation(); if (ev.target === ov) ov.remove(); });
      ['pointerdown', 'touchstart', 'mousedown'].forEach(function (t) { ov.addEventListener(t, function (ev) { ev.stopPropagation(); }); });
      ov.append(box); document.body.append(ov);
    });
  }
  window.FFT_BLOCK = { list: Object.keys(B), info: B, tile: tile, thumb: thumb, picker: picker };
})();
