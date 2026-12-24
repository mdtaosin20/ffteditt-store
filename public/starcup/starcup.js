/* Star Cup — 2D canvas game.
   Same pattern as Cup Kick / Player Kick: pick stars, pick the winner in
   advance, press START, all kick at once, balls roll and crash into each
   other, the first ball to touch the cup wins. Self-contained, no libraries.
   The stars are drawn as chunky blocky voxel-style players with canvas
   shapes — each with his own jersey, shorts, socks, skin, hair and number,
   plus a small portrait card above his head. No image files needed. */
(function () {
  'use strict';

  var W = 540, H = 960;
  var canvas = document.getElementById('c');
  var ctx = canvas.getContext('2d');

  var $ = function (id) { return document.getElementById(id); };

  /* ---------- players ---------- */
  var DEFAULTS = [
    { name: 'Messi', color: '#38bdf8', num: 10, skin: '#e8b88a', hair: '#1f2937', hairStyle: 'beard', shirt: 'stripes', c1: '#7dd3fc', c2: '#ffffff', shorts: '#1d4ed8', socks: '#7dd3fc' },
    { name: 'Neymar', color: '#facc15', num: 10, skin: '#8d5a2b', hair: '#111827', hairStyle: 'curly', shirt: 'solid', c1: '#facc15', c2: '#16a34a', shorts: '#1d4ed8', socks: '#facc15' },
    { name: 'Ronaldo', color: '#ef4444', num: 7, skin: '#d9a06b', hair: '#111827', hairStyle: 'short', shirt: 'solid', c1: '#dc2626', c2: '#16a34a', shorts: '#dc2626', socks: '#dc2626' },
    { name: 'Lamine Yamal', color: '#a855f7', num: 19, skin: '#6b4226', hair: '#111827', hairStyle: 'afro', shirt: 'split', c1: '#dc2626', c2: '#1d4ed8', shorts: '#1d4ed8', socks: '#dc2626' },
    { name: 'Mbappe', color: '#3b82f6', num: 9, skin: '#7a4a21', hair: '#111827', hairStyle: 'short', shirt: 'solid', c1: '#1e3a8a', c2: '#ffffff', shorts: '#1e3a8a', socks: '#1e3a8a' },
    { name: 'Haaland', color: '#f97316', num: 9, skin: '#f2c79b', hair: '#fde68a', hairStyle: 'long', shirt: 'solid', c1: '#f97316', c2: '#ffffff', shorts: '#f97316', socks: '#f97316' },
    { name: 'Salah', color: '#dc2626', num: 11, skin: '#8d5a2b', hair: '#111827', hairStyle: 'curly', shirt: 'solid', c1: '#dc2626', c2: '#ffffff', shorts: '#dc2626', socks: '#dc2626' },
    { name: 'Kane', color: '#e5e7eb', num: 9, skin: '#f2c79b', hair: '#d4a017', hairStyle: 'short', shirt: 'solid', c1: '#f8fafc', c2: '#1d4ed8', shorts: '#1e3a8a', socks: '#f8fafc' },
    { name: 'Bellingham', color: '#f8fafc', num: 5, skin: '#6b4226', hair: '#111827', hairStyle: 'curly', shirt: 'solid', c1: '#f8fafc', c2: '#facc15', shorts: '#f8fafc', socks: '#f8fafc' },
    { name: 'Vinicius', color: '#facc15', num: 7, skin: '#5a3a1a', hair: '#111827', hairStyle: 'curly', shirt: 'solid', c1: '#f8fafc', c2: '#facc15', shorts: '#1e3a8a', socks: '#f8fafc' }
  ];
  var EXTRA_NAMES = ['Salah', 'Kane', 'Bellingham', 'Vinicius', 'Pedri', 'Saka', 'Son', 'Griezmann', 'Lewandowski', 'De Bruyne'];

  var state = {
    players: [],          // {name,color,x,y,scale,kickT}
    balls: [],            // {x,y,vx,vy,r,player,kicked,delay,dead}
    winner: 0,            // index into players
    phase: 'menu',        // menu | playing | won
    place: 'night',
    speed: 1, within: 2, mess: 4, size: 1, ballR: 13,
    sound: true, kvol: 1, loop: false,
    time: 0, winT: 0, winnerName: '',
    confetti: [], flakes: [],
    trophy: { x: 270, y: 640, r: 62 }
  };

  /* ---------- sound (Web Audio, made in code) ---------- */
  var AC = null;
  function audio() {
    if (!state.sound) return null;
    try {
      if (!AC) AC = new (window.AudioContext || window.webkitAudioContext)();
      if (AC.state === 'suspended') AC.resume();
      return AC;
    } catch (e) { return null; }
  }
  function thump(vol) {
    var ac = audio(); if (!ac) return;
    var o = ac.createOscillator(), g = ac.createGain();
    o.type = 'sine'; o.frequency.setValueAtTime(160, ac.currentTime);
    o.frequency.exponentialRampToValueAtTime(55, ac.currentTime + 0.12);
    g.gain.setValueAtTime(0.5 * vol * state.kvol, ac.currentTime);
    g.gain.exponentialRampToValueAtTime(0.001, ac.currentTime + 0.14);
    o.connect(g); g.connect(ac.destination); o.start(); o.stop(ac.currentTime + 0.15);
  }
  function winJingle() {
    var ac = audio(); if (!ac) return;
    [523, 659, 784, 1047].forEach(function (f, i) {
      var o = ac.createOscillator(), g = ac.createGain();
      o.type = 'triangle'; o.frequency.value = f;
      var t = ac.currentTime + i * 0.13;
      g.gain.setValueAtTime(0.0001, t);
      g.gain.exponentialRampToValueAtTime(0.35 * state.kvol, t + 0.02);
      g.gain.exponentialRampToValueAtTime(0.001, t + 0.35);
      o.connect(g); g.connect(ac.destination); o.start(t); o.stop(t + 0.4);
    });
  }

  /* ---------- places ---------- */
  var PLACES = {
    night:  { sky: ['#050914', '#0b1e4b'], ground: ['#1d7a33', '#146127'], glow: true,  label: 'Night stadium' },
    day:    { sky: ['#7ec8f7', '#cfeeff'], ground: ['#3aa845', '#2b8a35'], glow: false, label: 'Day stadium' },
    sunset: { sky: ['#ff9a3d', '#7b2d8b'], ground: ['#4a8a3a', '#356b2a'], glow: false, label: 'Sunset stadium' },
    beach:  { sky: ['#8fd8f2', '#e8f7ff'], ground: ['#e8c97a', '#d9b45c'], glow: false, label: 'Beach' },
    snow:   { sky: ['#b8c9dd', '#eef4fb'], ground: ['#eef4fb', '#dbe7f5'], glow: false, label: 'Snow' },
    street: { sky: ['#3a4356', '#141a26'], ground: ['#5a6478', '#454f63'], glow: true,  label: 'Street court' }
  };
  function pickPlace() {
    var v = $('place').value;
    if (v === 'rand') {
      var keys = Object.keys(PLACES);
      return keys[Math.floor(Math.random() * keys.length)];
    }
    return PLACES[v] ? v : 'night';
  }

  /* ---------- menu ---------- */
  function buildTeams() {
    var n = parseInt($('np').value, 10) || 6;
    var box = $('teams'); box.innerHTML = '';
    var keep = state.players.slice(0, n);
    state.players = [];
    for (var i = 0; i < n; i++) {
      var d = keep[i] || DEFAULTS[i % DEFAULTS.length];
      state.players.push({ name: d.name, color: d.color, num: d.num, skin: d.skin, hair: d.hair, hairStyle: d.hairStyle, shirt: d.shirt, c1: d.c1, c2: d.c2, shorts: d.shorts, socks: d.socks });
      (function (idx, def) {
        var div = document.createElement('div');
        div.className = 'team';
        var dot = document.createElement('span');
        dot.className = 'dot'; dot.style.background = def.color;
        dot.textContent = String(idx + 1);
        var inp = document.createElement('input');
        inp.type = 'text'; inp.maxLength = 16; inp.value = def.name;
        inp.setAttribute('aria-label', 'Player ' + (idx + 1) + ' name');
        inp.addEventListener('input', function () {
          state.players[idx].name = inp.value.trim() || def.name;
          buildWinOptions();
        });
        div.appendChild(dot); div.appendChild(inp); box.appendChild(div);
      })(i, d);
    }
    if (state.winner >= n) state.winner = 0;
    buildWinOptions();
    layoutPlayers();
  }
  function buildWinOptions() {
    var sel = $('win'); var cur = state.winner;
    sel.innerHTML = '';
    state.players.forEach(function (p, i) {
      var o = document.createElement('option');
      o.value = String(i); o.textContent = (i + 1) + '. ' + p.name;
      sel.appendChild(o);
    });
    sel.value = String(Math.min(cur, state.players.length - 1));
    state.winner = parseInt(sel.value, 10) || 0;
  }
  function layoutPlayers() {
    var n = state.players.length;
    state.players.forEach(function (p, i) {
      var t = n === 1 ? 0.5 : i / (n - 1);
      p.x = 52 + t * (W - 104);
      // curved line: the ends come forward (lower on screen)
      p.y = 305 + Math.pow(Math.abs(t - 0.5) * 2, 2) * 85;
      p.scale = (0.92 + (p.y - 305) / 390 * 0.28) * state.size;
      p.kickT = 0;
    });
  }

  /* ---------- game flow ---------- */
  function startGame() {
    state.place = pickPlace();
    $('lookInfo').textContent = 'Place: ' + PLACES[state.place].label;
    state.speed = parseFloat($('speed').value) || 1;
    state.within = parseFloat($('within').value) || 2;
    state.mess = parseInt($('mess').value, 10) || 0;
    state.size = parseFloat($('size').value) || 1;
    state.ballR = parseInt($('ball').value, 10) || 13;
    state.sound = $('snd').checked;
    state.kvol = parseFloat($('kvol').value) || 0;
    state.loop = $('loop').checked;
    state.winner = parseInt($('win').value, 10) || 0;
    $('w1').textContent = $('t1').value;
    $('w2').textContent = $('t2').value;
    $('words').className = 'words st-' + ($('tstyle').value || 'classic');
    $('wm').textContent = $('chan').value || '';
    $('answer').textContent = '';
    layoutPlayers();
    state.balls = state.players.map(function (p, i) {
      return {
        x: p.x, y: p.y + 62 * p.scale, vx: 0, vy: 0,
        r: state.ballR, player: i, kicked: false,
        delay: Math.random() * state.within, dead: false
      };
    });
    state.confetti = [];
    state.time = 0; state.winT = 0; state.winnerName = '';
    state.phase = 'playing';
    $('menu').hidden = true;
    $('tap').hidden = false;
    audio();
  }
  function showMenu() {
    state.phase = 'menu';
    $('menu').hidden = false;
    $('tap').hidden = true;
    layoutPlayers();
  }
  function declareWinner() {
    var p = state.players[state.winner];
    state.winnerName = p.name;
    state.phase = 'won';
    state.winT = 0;
    $('answer').textContent = 'Winner: ' + p.name + ' — ' + ($('t3').value || 'Comment below 👇');
    winJingle();
    for (var i = 0; i < 90; i++) {
      state.confetti.push({
        x: 40 + Math.random() * (W - 80), y: -20 - Math.random() * 160,
        vx: (Math.random() - 0.5) * 60, vy: 60 + Math.random() * 120,
        c: ['#ffd21a', '#ef4444', '#3b82f6', '#22c55e', '#a855f7'][i % 5],
        s: 5 + Math.random() * 7, r: Math.random() * Math.PI
      });
    }
  }

  /* ---------- physics ---------- */
  function kickBall(b) {
    var p = state.players[b.player];
    var dx = state.trophy.x - b.x, dy = state.trophy.y - b.y;
    var base = Math.atan2(dy, dx);
    var spread = [0.10, 0.18, 0.32, 0.48, 0.68][state.mess] || 0.32;
    // the chosen winner is aimed true; everyone else sprays wide
    var jitter = (b.player === state.winner)
      ? (Math.random() - 0.5) * 0.10
      : (Math.random() - 0.5) * 2 * spread;
    var ang = base + jitter;
    var sp = (250 + Math.random() * 60) * state.speed;
    b.vx = Math.cos(ang) * sp; b.vy = Math.sin(ang) * sp;
    b.kicked = true;
    p.kickT = 1;
    thump(0.7);
  }
  function step(dt) {
    state.time += dt;
    var i, j, b, p;
    for (i = 0; i < state.players.length; i++) {
      if (state.players[i].kickT > 0) state.players[i].kickT = Math.max(0, state.players[i].kickT - dt * 3);
    }
    if (state.phase === 'playing') {
      for (i = 0; i < state.balls.length; i++) {
        b = state.balls[i];
        if (!b.kicked) {
          if (state.time >= b.delay) kickBall(b);
          continue;
        }
        // gentle homing for the chosen winner so the picked winner really wins
        if (b.player === state.winner) {
          var dx = state.trophy.x - b.x, dy = state.trophy.y - b.y;
          var d = Math.sqrt(dx * dx + dy * dy) || 1;
          b.vx += (dx / d) * 34 * dt; b.vy += (dy / d) * 34 * dt;
        } else {
          // everyone else is pushed around (and away from) the cup so they miss it
          var nx = b.x - state.trophy.x, ny = b.y - state.trophy.y;
          var nd = Math.sqrt(nx * nx + ny * ny) || 1;
          if (nd < 115) {
            var push = (115 - nd) * 2.2 * dt;
            b.vx += (-ny / nd) * push * 14; b.vy += (nx / nd) * push * 14;
          }
          if (nd < 95) {
            b.vx += (nx / nd) * 900 * dt; b.vy += (ny / nd) * 900 * dt;
          }
        }
        b.x += b.vx * dt; b.y += b.vy * dt;
        b.vx *= (1 - 0.32 * dt); b.vy *= (1 - 0.32 * dt);
        // side walls
        if (b.x < b.r + 6) { b.x = b.r + 6; b.vx = Math.abs(b.vx) * 0.6; thump(0.3); }
        if (b.x > W - b.r - 6) { b.x = W - b.r - 6; b.vx = -Math.abs(b.vx) * 0.6; thump(0.3); }
        if (b.y < 150) { b.y = 150; b.vy = Math.abs(b.vy) * 0.5; }
        if (b.y > H - b.r - 4) { b.y = H - b.r - 4; b.vy = -Math.abs(b.vy) * 0.5; }
        // nudge a stalled ball so the game never freezes
        var sp2 = Math.sqrt(b.vx * b.vx + b.vy * b.vy);
        if (sp2 < 26) {
          var tx = state.trophy.x - b.x, ty = state.trophy.y - b.y;
          var td = Math.sqrt(tx * tx + ty * ty) || 1;
          b.vx += (tx / td) * 90 * dt * 10; b.vy += (ty / td) * 90 * dt * 10;
        }
        // touch the cup?
        var cx = b.x - state.trophy.x, cy = b.y - state.trophy.y;
        if (Math.sqrt(cx * cx + cy * cy) < state.trophy.r + b.r * 0.4) {
          if (b.player === state.winner) { declareWinner(); return; }
          // a non-winner brushed the cup: bounce it away
          var cd = Math.sqrt(cx * cx + cy * cy) || 1;
          b.vx = (cx / cd) * 160; b.vy = (cy / cd) * 160 - 40;
        }
      }
      // ball-ball collisions — messier = harder crashes
      var bounce = [0.35, 0.55, 0.75, 0.9, 1.0][state.mess] || 0.75;
      for (i = 0; i < state.balls.length; i++) {
        for (j = i + 1; j < state.balls.length; j++) {
          var a = state.balls[i], c = state.balls[j];
          if (!a.kicked || !c.kicked) continue;
          var dx2 = c.x - a.x, dy2 = c.y - a.y;
          var dist = Math.sqrt(dx2 * dx2 + dy2 * dy2);
          var min = a.r + c.r;
          if (dist > 0 && dist < min) {
            var ux = dx2 / dist, uy = dy2 / dist;
            var overlap = (min - dist) / 2;
            a.x -= ux * overlap; a.y -= uy * overlap;
            c.x += ux * overlap; c.y += uy * overlap;
            var rel = (c.vx - a.vx) * ux + (c.vy - a.vy) * uy;
            if (rel < 0) {
              var imp = -rel * bounce;
              a.vx -= imp * ux; a.vy -= imp * uy;
              c.vx += imp * ux; c.vy += imp * uy;
              var jit = [0, 6, 18, 34, 55][state.mess] || 18;
              a.vx += (Math.random() - 0.5) * jit; a.vy += (Math.random() - 0.5) * jit;
              c.vx += (Math.random() - 0.5) * jit; c.vy += (Math.random() - 0.5) * jit;
              if (Math.abs(rel) > 60) thump(0.5);
            }
          }
        }
      }
      // failsafe: if nothing has won after 12 s, fire the winner straight at the cup
      if (state.time > 12) {
        var w = state.balls[state.winner];
        var fx = state.trophy.x - w.x, fy = state.trophy.y - w.y;
        var fd = Math.sqrt(fx * fx + fy * fy) || 1;
        w.vx = (fx / fd) * 420; w.vy = (fy / fd) * 420;
        state.time = 0;
      }
    } else if (state.phase === 'won') {
      state.winT += dt;
      state.confetti.forEach(function (cf) {
        cf.x += cf.vx * dt; cf.y += cf.vy * dt; cf.r += dt * 3;
      });
      if (state.loop && state.winT > 3.5) startGame();
    }
    // snow flakes drift in the snow stadium
    if (state.place === 'snow') {
      if (state.flakes.length < 60 && Math.random() < 0.4) {
        state.flakes.push({ x: Math.random() * W, y: -6, vy: 30 + Math.random() * 40, s: 2 + Math.random() * 3 });
      }
      state.flakes.forEach(function (f) { f.y += f.vy * dt; });
      state.flakes = state.flakes.filter(function (f) { return f.y < H + 10; });
    }
  }

  /* ---------- drawing ---------- */
  function rr(x, y, w, h, r) {
    ctx.beginPath();
    ctx.moveTo(x + r, y);
    ctx.arcTo(x + w, y, x + w, y + h, r);
    ctx.arcTo(x + w, y + h, x, y + h, r);
    ctx.arcTo(x, y + h, x, y, r);
    ctx.arcTo(x, y, x + w, y, r);
    ctx.closePath();
  }
  var BLOCK = ''; try { var bv = localStorage.getItem('fft_starcup_block') || ''; BLOCK = bv === '1' ? 'green' : bv === '0' ? '' : bv; } catch (e) { /* ignore */ }
  if (BLOCK && !(window.FFT_BLOCK && window.FFT_BLOCK.info[BLOCK])) BLOCK = '';
  var blockPics = {};
  // the floor in perspective: each row of squares is one row of the flat tile (/game/blockfield.js), rows get bigger toward the camera
  function blockGround() {
    if (blockPics[BLOCK]) return blockPics[BLOCK];
    var c = document.createElement('canvas'), gh = H - 230, S = 2; c.width = W * S; c.height = gh * S;
    var g = c.getContext('2d'); g.scale(S, S);
    var T = window.FFT_BLOCK.tile(BLOCK, 256), info = window.FFT_BLOCK.info[BLOCK];
    g.fillStyle = info.base; g.fillRect(0, 0, W, gh);
    var y = 0, rh = 7, row = 0;
    while (y < gh) {
      var tw = 8 * rh * 1.25, sy = (row % 8) * 32, x0 = W / 2 - Math.ceil(W / 2 / tw) * tw;
      for (var x = x0; x < W; x += tw) g.drawImage(T, 0, sy, 256, 32, x, y, tw + 0.5, rh + 0.5);
      y += rh; rh *= 1.045; row++;
    }
    var fade = g.createLinearGradient(0, 0, 0, 40); fade.addColorStop(0, info.lava ? 'rgba(20,8,8,0.6)' : 'rgba(255,255,255,0.25)'); fade.addColorStop(1, 'rgba(255,255,255,0)'); g.fillStyle = fade; g.fillRect(0, 0, W, 40);   // soft far edge
    blockPics[BLOCK] = c; return c;
  }
  function drawBackground() {
    var pl = PLACES[state.place] || PLACES.night;
    var g = ctx.createLinearGradient(0, 0, 0, H);
    g.addColorStop(0, pl.sky[0]); g.addColorStop(0.42, pl.sky[1]); g.addColorStop(0.42, pl.ground[0]); g.addColorStop(1, pl.ground[1]);
    ctx.fillStyle = g; ctx.fillRect(0, 0, W, H);
    // stands: two tiers of colourful mosaic crowd
    ctx.fillStyle = 'rgba(0,0,0,0.4)'; ctx.fillRect(0, 138, W, 92);
    var cols = ['#ffd21a', '#fff', '#f87171', '#60a5fa', '#4ade80', '#f472b6', '#fb923c', '#a78bfa'];
    var k;
    for (k = 0; k < 520; k++) {
      ctx.fillStyle = cols[k % cols.length];
      ctx.globalAlpha = 0.55 + (k % 3) * 0.18;
      ctx.fillRect((k * 37) % W, 146 + ((k * 53) % 76), 5, 5);
    }
    ctx.globalAlpha = 1;
    // STAR CUP banner across the stands
    ctx.fillStyle = '#1e2a6b';
    ctx.fillRect(28, 108, W - 56, 36);
    ctx.strokeStyle = '#ffd21a'; ctx.lineWidth = 3; ctx.strokeRect(28, 108, W - 56, 36);
    ctx.fillStyle = '#ffd21a'; ctx.font = '900 26px Inter,system-ui,sans-serif';
    ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
    ctx.fillText('\u2605 STAR CUP \u2605', 270, 127);
    for (k = 0; k < 14; k++) {
      ctx.fillStyle = cols[k % cols.length];
      ctx.fillRect(36 + k * 34, 112, 5, 5);
      ctx.fillRect(36 + k * 34, 135, 5, 5);
    }
    // floodlights at night / street
    if (pl.glow) {
      [[36, 52], [504, 52]].forEach(function (p) {
        ctx.strokeStyle = '#cbd5e1'; ctx.lineWidth = 5;
        ctx.beginPath(); ctx.moveTo(p[0], p[1] + 58); ctx.lineTo(p[0], p[1]); ctx.stroke();
        ctx.fillStyle = '#fff7cc';
        for (var i = 0; i < 4; i++) {
          ctx.beginPath(); ctx.arc(p[0] - 18 + i * 12, p[1] - 6, 6, 0, Math.PI * 2); ctx.fill();
        }
        var lg = ctx.createRadialGradient(p[0], p[1], 4, p[0], p[1], 120);
        lg.addColorStop(0, 'rgba(255,244,180,0.5)'); lg.addColorStop(1, 'rgba(255,244,180,0)');
        ctx.fillStyle = lg; ctx.beginPath(); ctx.arc(p[0], p[1], 120, 0, Math.PI * 2); ctx.fill();
      });
    }
    if (state.place === 'day') {
      ctx.fillStyle = '#fff7ae'; ctx.beginPath(); ctx.arc(452, 66, 30, 0, Math.PI * 2); ctx.fill();
    }
    // 🟩 block field (menu switch): bright green with little raised squares, getting bigger toward the camera (no field lines)
    if (BLOCK) { ctx.drawImage(blockGround(), 0, 230); }
    else {
      // pitch stripes + lines
      ctx.fillStyle = 'rgba(255,255,255,0.07)';
      for (var s = 0; s < 6; s++) if (s % 2 === 0) ctx.fillRect(0, 240 + s * 122, W, 122);
      ctx.strokeStyle = 'rgba(255,255,255,0.55)'; ctx.lineWidth = 3;
      ctx.beginPath(); ctx.moveTo(0, 235); ctx.lineTo(W, 235); ctx.stroke();
      ctx.beginPath(); ctx.ellipse(270, 640, 150, 46, 0, 0, Math.PI * 2); ctx.stroke();
    }
    // snow flakes
    ctx.fillStyle = '#fff';
    state.flakes.forEach(function (f) { ctx.beginPath(); ctx.arc(f.x, f.y, f.s, 0, Math.PI * 2); ctx.fill(); });
  }
  function drawCharacter(p, idx) {
    var x = p.x, y = p.y, s = p.scale;
    var kit = p;
    ctx.save(); ctx.translate(x, y); ctx.scale(s, s);
    // shadow
    ctx.fillStyle = 'rgba(0,0,0,0.3)';
    ctx.beginPath(); ctx.ellipse(0, 96, 30, 7, 0, 0, Math.PI * 2); ctx.fill();
    var kick = p.kickT;
    function block(bx, by, bw, bh, col) { ctx.fillStyle = col; ctx.fillRect(bx, by, bw, bh); }
    // legs: socks + blocky shoes — front leg swings when kicking
    block(-16, 52, 13, 22, kit.socks); block(3, 52, 13, 22, kit.socks);
    if (kick > 0) {
      ctx.save(); ctx.translate(10, 54); ctx.rotate(-0.9 * kick);
      block(-6, 0, 13, 22, kit.socks);
      block(-8, 22, 17, 9, '#111827'); block(-8, 22, 17, 3, '#fff');
      ctx.restore();
      block(-18, 74, 17, 9, '#111827'); block(-18, 74, 17, 3, '#fff');
    } else {
      block(-18, 74, 17, 9, '#111827'); block(-18, 74, 17, 3, '#fff');
      block(1, 74, 17, 9, '#111827'); block(1, 74, 17, 3, '#fff');
    }
    // shorts — chunky block
    block(-27, 36, 54, 18, kit.shorts);
    block(-27, 36, 54, 3, 'rgba(255,255,255,0.25)');
    // arms: shirt sleeves + skin, chunky blocks
    block(-34, 6, 12, 20, kit.c1); block(22, 6, 12, 20, kit.c1);
    block(-34, 26, 12, 18, kit.skin); block(22, 26, 12, 18, kit.skin);
    // torso: blocky voxel jersey
    if (kit.shirt === 'stripes') {
      for (var st = 0; st < 6; st++) block(-27 + st * 9, 4, 9, 50, st % 2 === 0 ? kit.c1 : kit.c2);
    } else if (kit.shirt === 'split') {
      block(-27, 4, 27, 50, kit.c1); block(0, 4, 27, 50, kit.c2);
    } else {
      block(-27, 4, 54, 50, kit.c1);
      block(-27, 4, 54, 5, kit.c2);
    }
    // side shading for a 3D block look
    block(19, 4, 8, 50, 'rgba(0,0,0,0.18)');
    block(-27, 4, 4, 50, 'rgba(255,255,255,0.18)');
    // shirt number
    ctx.fillStyle = '#fff'; ctx.font = '900 20px Inter,system-ui,sans-serif';
    ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
    ctx.strokeStyle = 'rgba(0,0,0,0.45)'; ctx.lineWidth = 3;
    ctx.strokeText(String(kit.num || (idx + 1)), 0, 32);
    ctx.fillText(String(kit.num || (idx + 1)), 0, 32);
    // head: chunky square block
    block(-21, -34, 42, 38, kit.skin);
    block(13, -34, 8, 38, 'rgba(0,0,0,0.14)');
    block(-21, -34, 42, 4, 'rgba(255,255,255,0.15)');
    // hair by style
    if (kit.hairStyle === 'afro') {
      block(-24, -46, 48, 16, kit.hair);
      block(-24, -38, 6, 12, kit.hair); block(18, -38, 6, 12, kit.hair);
    } else if (kit.hairStyle === 'long') {
      block(-22, -44, 44, 12, kit.hair);
      block(-24, -34, 7, 22, kit.hair); block(17, -34, 7, 22, kit.hair);
    } else if (kit.hairStyle === 'curly') {
      block(-22, -44, 44, 12, kit.hair);
      for (var cu = 0; cu < 5; cu++) block(-20 + cu * 9, -48, 7, 7, kit.hair);
    } else {
      block(-22, -44, 44, 11, kit.hair);
    }
    // beard for Messi (and a small goatee for Ronaldo)
    if (kit.hairStyle === 'beard') {
      block(-21, -12, 42, 16, '#3f2d20');
      block(-8, -14, 16, 6, kit.skin);
    } else if (kit.name === 'Ronaldo') {
      block(-7, -8, 14, 8, '#111827');
    }
    // blocky eyes + smile
    block(-14, -20, 7, 7, '#fff'); block(7, -20, 7, 7, '#fff');
    block(-12, -18, 4, 4, '#111827'); block(9, -18, 4, 4, '#111827');
    ctx.fillStyle = '#7c4a21'; ctx.fillRect(-5, -2, 10, 3);
    // portrait card above the head — mini blocky face in a coloured frame
    ctx.fillStyle = '#fff';
    ctx.fillRect(-19, -102, 38, 38);
    ctx.strokeStyle = kit.color; ctx.lineWidth = 3; ctx.strokeRect(-19, -102, 38, 38);
    ctx.fillStyle = kit.skin; ctx.fillRect(-14, -94, 28, 22);
    ctx.fillStyle = kit.hair; ctx.fillRect(-14, -94, 28, 8);
    if (kit.hairStyle === 'long') { ctx.fillRect(-14, -86, 4, 10); ctx.fillRect(10, -86, 4, 10); }
    ctx.fillStyle = '#111827'; ctx.fillRect(-7, -84, 4, 4); ctx.fillRect(4, -84, 4, 4);
    ctx.restore();
    // name pill under the feet
    if ($('nmOn').checked) {
      var label = $('nmMode').value === 'full' ? p.name + ' #' + (kit.num || (idx + 1)) : p.name;
      ctx.font = '800 13px Inter,system-ui,sans-serif';
      var tw = ctx.measureText(label).width + 18;
      ctx.fillStyle = p.color;
      rr(x - tw / 2, y + 100, tw, 22, 11); ctx.fill();
      ctx.fillStyle = '#fff'; ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
      ctx.fillText(label, x, y + 111);
    }
  }
  function drawTrophy() {
    var t = state.trophy, x = t.x, y = t.y;
    ctx.save(); ctx.translate(x, y);
    var glow = ctx.createRadialGradient(0, 0, 10, 0, 0, 110);
    glow.addColorStop(0, 'rgba(255,210,26,0.45)'); glow.addColorStop(1, 'rgba(255,210,26,0)');
    ctx.fillStyle = glow; ctx.beginPath(); ctx.arc(0, 0, 110, 0, Math.PI * 2); ctx.fill();
    // handles
    ctx.strokeStyle = '#d4a017'; ctx.lineWidth = 9;
    ctx.beginPath(); ctx.arc(-52, -8, 22, Math.PI * 0.4, Math.PI * 1.5); ctx.stroke();
    ctx.beginPath(); ctx.arc(52, -8, 22, Math.PI * 1.5, Math.PI * 0.6); ctx.stroke();
    // cup bowl
    var g = ctx.createLinearGradient(-45, -55, 45, 30);
    g.addColorStop(0, '#ffe27a'); g.addColorStop(0.5, '#f5b301'); g.addColorStop(1, '#b97e0a');
    ctx.fillStyle = g;
    ctx.beginPath();
    ctx.moveTo(-48, -52); ctx.quadraticCurveTo(-48, 8, 0, 14);
    ctx.quadraticCurveTo(48, 8, 48, -52); ctx.closePath(); ctx.fill();
    ctx.fillStyle = '#fff3b0';
    ctx.beginPath(); ctx.ellipse(0, -52, 48, 9, 0, 0, Math.PI * 2); ctx.fill();
    // star on the cup
    ctx.fillStyle = '#fff';
    ctx.beginPath();
    for (var i = 0; i < 10; i++) {
      var a = -Math.PI / 2 + i * Math.PI / 5, r = i % 2 === 0 ? 13 : 6;
      var px = Math.cos(a) * r, py = -24 + Math.sin(a) * r;
      if (i === 0) ctx.moveTo(px, py); else ctx.lineTo(px, py);
    }
    ctx.closePath(); ctx.fill();
    // stem + base
    ctx.fillStyle = '#d4a017'; ctx.fillRect(-7, 12, 14, 26);
    ctx.fillStyle = '#8a5f04'; rr(-30, 38, 60, 12, 5); ctx.fill();
    ctx.fillStyle = '#5c3f02'; rr(-24, 50, 48, 8, 4); ctx.fill();
    ctx.restore();
  }
  function drawBall(b) {
    ctx.save(); ctx.translate(b.x, b.y);
    ctx.fillStyle = 'rgba(0,0,0,0.25)';
    ctx.beginPath(); ctx.ellipse(0, b.r * 0.9, b.r * 0.9, b.r * 0.35, 0, 0, Math.PI * 2); ctx.fill();
    ctx.fillStyle = '#fff';
    ctx.beginPath(); ctx.arc(0, 0, b.r, 0, Math.PI * 2); ctx.fill();
    ctx.strokeStyle = '#cbd5e1'; ctx.lineWidth = 1; ctx.stroke();
    ctx.fillStyle = '#111827';
    ctx.beginPath(); ctx.arc(0, 0, b.r * 0.32, 0, Math.PI * 2); ctx.fill();
    for (var i = 0; i < 5; i++) {
      var a = (i / 5) * Math.PI * 2 + 0.5;
      ctx.beginPath(); ctx.arc(Math.cos(a) * b.r * 0.72, Math.sin(a) * b.r * 0.72, b.r * 0.2, 0, Math.PI * 2); ctx.fill();
    }
    ctx.restore();
  }
  function draw() {
    ctx.clearRect(0, 0, W, H);
    drawBackground();
    state.players.forEach(function (p, i) { drawCharacter(p, i); });
    drawTrophy();
    state.balls.forEach(function (b) { if (state.phase !== 'menu' || b.kicked) drawBall(b); });
    if (state.phase === 'menu') {
      state.balls.forEach(function (b) { drawBall(b); });
    }
    // confetti
    state.confetti.forEach(function (cf) {
      ctx.save(); ctx.translate(cf.x, cf.y); ctx.rotate(cf.r);
      ctx.fillStyle = cf.c; ctx.fillRect(-cf.s / 2, -cf.s / 4, cf.s, cf.s / 2);
      ctx.restore();
    });
    // winner banner
    if (state.phase === 'won') {
      ctx.fillStyle = 'rgba(0,0,0,0.55)'; ctx.fillRect(0, 0, W, H);
      var p = state.players[state.winner];
      ctx.fillStyle = p.color;
      rr(50, 330, W - 100, 190, 22); ctx.fill();
      ctx.fillStyle = '#fff'; ctx.textAlign = 'center';
      ctx.font = '900 44px Inter,system-ui,sans-serif';
      ctx.fillText('🏆 WINNER!', 270, 400);
      ctx.font = '900 40px Inter,system-ui,sans-serif';
      ctx.fillText(p.name.toUpperCase(), 270, 452);
      ctx.font = '700 22px Inter,system-ui,sans-serif';
      ctx.fillText($('t3').value || 'Comment below 👇', 270, 492);
    }
  }

  /* ---------- main loop ---------- */
  var last = 0;
  function frame(ts) {
    var dt = Math.min(0.05, (ts - last) / 1000 || 0.016);
    last = ts;
    if (state.phase !== 'menu') step(dt);
    draw();
    requestAnimationFrame(frame);
  }

  /* ---------- wire up the menu ---------- */
  function bind(id, ev, fn) { var el = $(id); if (el) el.addEventListener(ev, fn); }
  bind('np', 'change', buildTeams);
  bind('win', 'change', function () { state.winner = parseInt($('win').value, 10) || 0; });
  bind('go', 'click', startGame);
  bind('shuffle', 'click', function () {
    var names = EXTRA_NAMES.slice().sort(function () { return Math.random() - 0.5; });
    state.players.forEach(function (p, i) { p.name = names[i % names.length]; });
    buildTeams();
  });
  bind('speed', 'input', function () { $('speedV').textContent = 'Normal (' + $('speed').value + '×)'; });
  bind('within', 'input', function () { $('withinV').textContent = $('within').value + ' seconds'; });
  bind('kvol', 'input', function () { $('kvolV').textContent = Math.round(parseFloat($('kvol').value) * 100) + '%'; });
  bind('t1', 'input', function () { $('w1').textContent = $('t1').value; });
  bind('t2', 'input', function () { $('w2').textContent = $('t2').value; });
  bind('tstyle', 'change', function () { $('words').className = 'words st-' + ($('tstyle').value || 'classic'); });
  bind('chan', 'input', function () { $('wm').textContent = $('chan').value; });
  if ($('blockField')) {
    var bf = $('blockField');
    if (window.FFT_BLOCK) bf.innerHTML = '<option value="">Off — the normal field</option>' + window.FFT_BLOCK.list.map(function (k) { return '<option value="' + k + '">' + window.FFT_BLOCK.info[k].name + '</option>'; }).join('');
    bf.value = BLOCK;
    if (window.FFT_BLOCK && window.FFT_BLOCK.picker) window.FFT_BLOCK.picker(bf);   // 🟩 the field as pictures
    bind('blockField', 'change', function () { BLOCK = bf.value; try { localStorage.setItem('fft_starcup_block', BLOCK || '0'); } catch (e) { /* ignore */ } });
  }
  bind('quality', 'change', function () {
    if ($('quality').value === 'sharp') { canvas.width = 1080; canvas.height = 1920; ctx.setTransform(2, 0, 0, 2, 0, 0); }
    else { canvas.width = W; canvas.height = H; ctx.setTransform(1, 0, 0, 1, 0, 0); }
  });
  canvas.addEventListener('click', function () {
    if (state.phase === 'menu') return;
    if ($('menu').hidden) { $('menu').hidden = false; $('tap').hidden = true; }
  });
  $('menu').addEventListener('click', function (e) {
    if (e.target === $('menu') && state.phase !== 'menu') { $('menu').hidden = true; $('tap').hidden = false; }
  });
  // PWA install prompt + service worker (same as the other kick games)
  var deferredPrompt = null;
  window.addEventListener('beforeinstallprompt', function (e) {
    e.preventDefault(); deferredPrompt = e;
    $('install').hidden = false;
    $('apphelp').textContent = 'Add Star Cup to your home screen to play it like an app.';
  });
  bind('install', 'click', function () {
    if (deferredPrompt) deferredPrompt.prompt();
  });
  if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register('/starcup/sw.js').catch(function () {});
  }

  buildTeams();
  // idle balls on the menu screen so the stage is not empty
  state.balls = state.players.map(function (p) {
    return { x: p.x, y: p.y + 62 * p.scale, vx: 0, vy: 0, r: 13, player: 0, kicked: true, delay: 0, dead: false };
  });
  requestAnimationFrame(frame);

  // exposed for automated smoke tests
  window.StarCup = { state: state, startGame: startGame, step: step, buildTeams: buildTeams };
})();
