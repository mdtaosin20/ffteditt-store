/* Roblox Kick — 2D canvas game.
   Same pattern as Cup Kick / Player Kick: pick players, pick the winner in
   advance, press START, all kick at once, balls roll and crash into each
   other, the first ball to touch the cup wins. Self-contained, no libraries.
   The Roblox character is drawn with canvas shapes (orange messy hair,
   bored face, black open jacket, blue motorbike T-shirt, black jeans,
   white sneakers) — no image files needed. */
(function () {
  'use strict';

  var W = 540, H = 960;
  var canvas = document.getElementById('c');
  var ctx = canvas.getContext('2d');

  var $ = function (id) { return document.getElementById(id); };

  /* ---------- players ---------- */
  var DEFAULTS = [
    { name: 'Rohan', color: '#ef4444' },
    { name: 'Arif',  color: '#3b82f6' },
    { name: 'Zayan', color: '#a855f7' },
    { name: 'Kai',   color: '#22c55e' },
    { name: 'Nil',   color: '#f97316' },
    { name: 'Dev',   color: '#14b8a6' },
    { name: 'Alex',  color: '#eab308' },
    { name: 'Sam',   color: '#ec4899' },
    { name: 'Leo',   color: '#06b6d4' },
    { name: 'Max',   color: '#84cc16' }
  ];
  var EXTRA_NAMES = ['Jay', 'Ben', 'Tom', 'Eli', 'Ray', 'Ian', 'Noor', 'Rafi', 'Omar', 'Zara'];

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
      state.players.push({ name: d.name, color: d.color });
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
  var BLOCK = ''; try { var bv = localStorage.getItem('fft_robloxkick_block') || ''; BLOCK = bv === '1' ? 'green' : bv === '0' ? '' : bv; } catch (e) { /* ignore */ }
  if (BLOCK && !(window.FFT_BLOCK && window.FFT_BLOCK.info[BLOCK])) BLOCK = '';
  var blockPics = {};
  // the floor in perspective: each row of squares is one row of the flat tile (/game/blockfield.js), rows get bigger toward the camera
  function blockGround() {
    if (blockPics[BLOCK]) return blockPics[BLOCK];
    var c = document.createElement('canvas'), gh = H - 228, S = 2; c.width = W * S; c.height = gh * S;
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
    g.addColorStop(0, pl.sky[0]); g.addColorStop(0.45, pl.sky[1]); g.addColorStop(0.45, pl.ground[0]); g.addColorStop(1, pl.ground[1]);
    ctx.fillStyle = g; ctx.fillRect(0, 0, W, H);
    // stands / crowd strip
    ctx.fillStyle = 'rgba(0,0,0,0.35)'; ctx.fillRect(0, 150, W, 78);
    var k;
    for (k = 0; k < 260; k++) {
      ctx.fillStyle = ['#ffd21a', '#fff', '#f87171', '#60a5fa', '#4ade80'][k % 5];
      ctx.globalAlpha = 0.5 + (k % 3) * 0.2;
      ctx.fillRect((k * 37) % W, 158 + ((k * 53) % 62), 4, 4);
    }
    ctx.globalAlpha = 1;
    // floodlights at night / street
    if (pl.glow) {
      [[36, 60], [504, 60]].forEach(function (p) {
        ctx.strokeStyle = '#94a3b8'; ctx.lineWidth = 5;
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
      ctx.fillStyle = '#fff7ae'; ctx.beginPath(); ctx.arc(452, 74, 30, 0, Math.PI * 2); ctx.fill();
    }
    // 🟩 block field (menu switch): bright green with little raised squares, getting bigger toward the camera (no field lines)
    if (BLOCK) { ctx.drawImage(blockGround(), 0, 228); }
    else {
      // pitch stripes + lines
      ctx.fillStyle = 'rgba(255,255,255,0.06)';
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
    ctx.save(); ctx.translate(x, y); ctx.scale(s, s);
    // shadow
    ctx.fillStyle = 'rgba(0,0,0,0.3)';
    ctx.beginPath(); ctx.ellipse(0, 96, 30, 7, 0, 0, Math.PI * 2); ctx.fill();
    var kick = p.kickT; // 1 just after kicking
    // legs (black jeans) — front leg swings when kicking
    ctx.fillStyle = '#15181d';
    rr(-16, 52, 13, 36, 5); ctx.fill();
    if (kick > 0) {
      ctx.save(); ctx.translate(10, 54); ctx.rotate(-0.9 * kick);
      rr(-6, 0, 13, 36, 5); ctx.fill();
      ctx.fillStyle = '#fff'; ctx.beginPath(); ctx.ellipse(0, 40, 11, 7, 0, 0, Math.PI * 2); ctx.fill();
      ctx.restore();
    } else {
      rr(3, 52, 13, 36, 5); ctx.fill();
      ctx.fillStyle = '#fff';
      ctx.beginPath(); ctx.ellipse(-9, 90, 11, 7, 0, 0, Math.PI * 2); ctx.fill();
      ctx.beginPath(); ctx.ellipse(10, 90, 11, 7, 0, 0, Math.PI * 2); ctx.fill();
    }
    // arms (skin)
    ctx.fillStyle = '#f2c79b';
    rr(-32, 8, 11, 34, 5); ctx.fill();
    rr(21, 8, 11, 34, 5); ctx.fill();
    ctx.beginPath(); ctx.arc(-26, 44, 7, 0, Math.PI * 2); ctx.fill();
    ctx.beginPath(); ctx.arc(27, 44, 7, 0, Math.PI * 2); ctx.fill();
    // torso: black open jacket + blue T-shirt
    ctx.fillStyle = '#0c0d10';
    rr(-27, 4, 54, 52, 9); ctx.fill();
    ctx.fillStyle = '#2563eb';
    rr(-11, 6, 22, 50, 5); ctx.fill();
    // little motorbike print on the shirt
    ctx.strokeStyle = '#0b1220'; ctx.lineWidth = 2.4;
    ctx.beginPath(); ctx.arc(-4, 44, 4, 0, Math.PI * 2); ctx.stroke();
    ctx.beginPath(); ctx.arc(6, 44, 4, 0, Math.PI * 2); ctx.stroke();
    ctx.beginPath(); ctx.moveTo(-4, 44); ctx.lineTo(1, 36); ctx.lineTo(6, 44); ctx.stroke();
    // head
    ctx.fillStyle = '#f6cfa4';
    rr(-20, -32, 40, 38, 11); ctx.fill();
    // messy orange-brown hair: mass + strands falling on the forehead
    ctx.fillStyle = '#c96a1e';
    ctx.beginPath();
    ctx.moveTo(-22, -18); ctx.quadraticCurveTo(-26, -46, 0, -46);
    ctx.quadraticCurveTo(26, -46, 22, -18); ctx.lineTo(16, -26);
    ctx.lineTo(10, -14); ctx.lineTo(4, -27); ctx.lineTo(-2, -13);
    ctx.lineTo(-9, -27); ctx.lineTo(-15, -14); ctx.closePath(); ctx.fill();
    ctx.fillStyle = '#b85c14';
    rr(-24, -30, 9, 16, 4); ctx.fill();
    rr(15, -30, 9, 16, 4); ctx.fill();
    // bored eyes + flat mouth
    ctx.strokeStyle = '#1f2937'; ctx.lineWidth = 2.4;
    ctx.beginPath(); ctx.moveTo(-15, -16); ctx.lineTo(-4, -16); ctx.stroke();
    ctx.beginPath(); ctx.moveTo(4, -16); ctx.lineTo(15, -16); ctx.stroke();
    ctx.fillStyle = '#fff';
    ctx.beginPath(); ctx.ellipse(-9, -9, 6, 4, 0, 0, Math.PI * 2); ctx.fill();
    ctx.beginPath(); ctx.ellipse(9, -9, 6, 4, 0, 0, Math.PI * 2); ctx.fill();
    ctx.fillStyle = '#111827';
    ctx.beginPath(); ctx.arc(-8, -9, 3, 0, Math.PI * 2); ctx.fill();
    ctx.beginPath(); ctx.arc(10, -9, 3, 0, Math.PI * 2); ctx.fill();
    ctx.strokeStyle = '#7c4a21'; ctx.lineWidth = 2;
    ctx.beginPath(); ctx.moveTo(-4, 0); ctx.lineTo(4, 0); ctx.stroke();
    // number badge above the head
    ctx.fillStyle = p.color;
    ctx.beginPath(); ctx.arc(0, -56, 13, 0, Math.PI * 2); ctx.fill();
    ctx.strokeStyle = 'rgba(255,255,255,0.85)'; ctx.lineWidth = 2; ctx.stroke();
    ctx.fillStyle = '#fff'; ctx.font = '900 15px Inter,system-ui,sans-serif';
    ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
    ctx.fillText(String(idx + 1), 0, -55);
    ctx.restore();
    // name pill under the feet
    if ($('nmOn').checked) {
      var label = $('nmMode').value === 'full' ? p.name + ' #' + (idx + 1) : p.name;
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
    bind('blockField', 'change', function () { BLOCK = bf.value; try { localStorage.setItem('fft_robloxkick_block', BLOCK || '0'); } catch (e) { /* ignore */ } });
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
    $('apphelp').textContent = 'Add Roblox Kick to your home screen to play it like an app.';
  });
  bind('install', 'click', function () {
    if (deferredPrompt) deferredPrompt.prompt();
  });
  if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register('/robloxkick/sw.js').catch(function () {});
  }

  buildTeams();
  // idle balls on the menu screen so the stage is not empty
  state.balls = state.players.map(function (p) {
    return { x: p.x, y: p.y + 62 * p.scale, vx: 0, vy: 0, r: 13, player: 0, kicked: true, delay: 0, dead: false };
  });
  requestAnimationFrame(frame);

  // exposed for automated smoke tests
  window.RobloxKick = { state: state, startGame: startGame, step: step, buildTeams: buildTeams };
})();
