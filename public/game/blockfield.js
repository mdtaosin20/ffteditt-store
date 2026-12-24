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
  window.FFT_BLOCK = { list: Object.keys(B), info: B, tile: tile };
})();
