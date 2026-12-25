<?php // 🏷 Title Generator card (shown on the Title Generator page and in Auto Shorts) ?>
<link rel="stylesheet" href="/assets/digital.css?v=1">
<?php $tgc = tg_cfg(); $tgAi = tg_ai_ready(); $GL = function_exists('gb_load') ? gb_load('learn') : [];
$best = null; foreach ((array) ($GL['style'] ?? []) as $k => $r) if ($r !== null && $r > 1.1 && (!$best || $r > $best[1])) $best = [$k, $r];
$bestTxt = ['question' => 'প্রশ্ন দিয়ে (?)', 'short' => 'ছোট (১–৩ শব্দ)', 'emoji' => 'ইমোজি সহ'];
$mineAll = tg_mine(); $mineN = array_sum(array_map('count', $mineAll)); $usedF = array_flip(aus_used());
$unused = 0; foreach ($mineAll as $l) foreach ($l as $t) if (!isset($usedF[aus_norm($t)])) $unused++;
$GE = ['cupkick' => '🏆', 'herokick' => '🦸', 'numkick' => '🔢', 'clubkick' => '🛡️', 'actionkick' => '📣', 'playerkick' => '⚽']; ?>
<div id="tg">
<div class="dg-kpis tg-k">
  <div class="dg-kpi"><small>⭐ জমা আছে (সব গেম)</small><b><?= $mineN ?>টা</b><span class="dg-muted"><?= $unused ?>টা এখনো ভিডিওতে যায়নি</span></div>
  <div class="dg-kpi"><small>🏆 সেরা টাইটেলের ধরন</small><b style="font-size:18px"><?= $best ? e($bestTxt[$best[0]]) : 'এখনো জানা নেই' ?></b><span class="<?= $best ? 'gb-up dg-up' : 'dg-muted' ?>"><?= $best ? '↑ গড়ে ' . $best[1] . ' গুণ বেশি ভিউ' : 'আরও ভিডিওর হিসাব লাগবে' ?></span></div>
</div>

<section class="card">
  <div class="dg-h">🎮 কোন গেম</div>
  <select id="tgGame" hidden><?php foreach (tg_games() as $k => $g): ?><option value="<?= $k ?>"><?= e($g[0]) ?></option><?php endforeach; ?></select>
  <div class="tg-games"><?php $f = true; foreach (tg_games() as $k => $g): ?><button type="button" data-g="<?= $k ?>" class="<?= $f ? 'on' : '' ?>"><span><?= $GE[$k] ?? '🎮' ?></span><?= e($g[0]) ?></button><?php $f = false; endforeach; ?></div>
</section>

<section class="card">
  <div class="dg-h">✏️ কেমন টাইটেল</div>
  <div class="dg-muted">দৈর্ঘ্য</div>
  <select id="tgLen" hidden><option value="short" <?= $tgc['len'] === 'short' ? 'selected' : '' ?>>short</option><option value="normal" <?= $tgc['len'] === 'normal' ? 'selected' : '' ?>>normal</option></select>
  <div class="tg-seg" data-for="tgLen"><button type="button" data-v="short">ছোট (২–৬ শব্দ)</button><button type="button" data-v="normal">স্বাভাবিক বাক্য</button></div>
  <div class="dg-muted" style="margin-top:10px">চ্যানেলের ইমোজি <small>(সব টাইটেলের শেষে একই ইমোজি — চ্যানেলের পরিচয়। খালি রাখলে নেই)</small></div>
  <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center"><input id="tgEmoji" value="<?= e($tgc['emoji']) ?>" maxlength="4" style="width:70px;font-size:22px;text-align:center">
    <?php foreach (['😳', '😱', '👀', '🤯', '🔥'] as $em): ?><button type="button" class="btn tgEm" data-e="<?= $em ?>" style="font-size:20px;padding:4px 10px"><?= $em ?></button><?php endforeach; ?></div>
  <div class="dg-muted" style="margin-top:10px">ধরন <small>(কিছু না বাছলে সব মিশিয়ে)</small></div>
  <div class="tg-chips"><?php foreach (['challenge' => '❓ প্রশ্ন / বাছাই', 'shock' => '😱 চমক', 'impossible' => '🤯 অসম্ভব / ৯৯% পারে না', 'iq' => '🧠 বুদ্ধির পরীক্ষা', 'watch' => '👀 ভালো করে দেখো'] as $k => $n): ?>
    <label><input type="checkbox" class="tgSt" value="<?= $k ?>"><span><?= $n ?></span></label><?php endforeach; ?></div>
  <div class="dg-muted" style="margin-top:10px">একবারে কয়টা</div>
  <select id="tgN" hidden><option>10</option><option selected>20</option><option>30</option><option>50</option></select>
  <div class="tg-seg" data-for="tgN"><button type="button" data-v="10">১০</button><button type="button" data-v="20">২০</button><button type="button" data-v="30">৩০</button><button type="button" data-v="50">৫০</button></div>
  <div class="tg-sw">
    <label><span>✨ AI দিয়ে বানাও <small class="dg-muted"><?= $tgAi ? '(সবচেয়ে ভালো)' : '(AI key নেই — নিজস্ব হুক মিক্স চলবে)' ?></small></span><input type="checkbox" id="tgAi" <?= $tgAi ? 'checked' : 'disabled' ?>><i></i></label>
    <label><span>#️⃣ নিজে থেকে হ্যাশট্যাগ <small class="dg-muted">(#shorts #football …)</small></span><input type="checkbox" id="tgAuto" <?= $tgc['autotag'] ? 'checked' : '' ?>><i></i></label>
    <label><span>🔁 ভাইরাল টাইটেল আবার ব্যবহার করো <small class="dg-muted">(বেশি ভিউ পাওয়া টাইটেল সিরিজের মতো আবার আসবে)</small></span><input type="checkbox" id="tgReuse" <?= $tgc['reuse'] ? 'checked' : '' ?>><i></i></label>
    <label><span>📝 ডেসক্রিপশনও লেখো</span><input type="checkbox" id="tgDesc" <?= $tgc['desc'] ? 'checked' : '' ?>><i></i></label>
  </div>
  <button class="btn btn-blue tg-big" id="tgGo" type="button">✨ টাইটেল বানাও</button>
  <div id="tgMsg" style="margin-top:8px;font-weight:700;color:#ffd43b;min-height:1.2em"></div>
</section>

<section class="card" id="tgNewBox" hidden>
  <div class="dg-h">✨ নতুন টাইটেল <span><button class="btn btn-ghost btn-sm" id="tgCopyAll" type="button" hidden>📋 সব কপি</button> <button class="btn btn-green btn-sm" id="tgSaveAll" type="button" hidden>⭐ সব রাখো</button></span></div>
  <ol id="tgList" class="tg-list"></ol>
  <div style="text-align:center;margin-top:10px"><button class="btn btn-ghost" id="tgMore" type="button" hidden>➕ আরও বানাও (কখনো একই না)</button></div>
</section>

<section class="card">
  <div class="dg-h">⭐ রেখে দেওয়া — <span id="tgMineGame"></span> <span class="dg-muted" id="tgMineSum"></span></div>
  <p class="dg-muted" style="margin:-4px 0 6px">অটো আপলোড / অটো শর্টস এগুলো আগে ব্যবহার করে — প্রতিটা একবার। মোট <span id="tgMineN">0</span>টা।</p>
  <ol id="tgMine" class="tg-list"></ol>
</section>

<details class="dg-fold"><summary>⚙️ সেটিং — নিজের হ্যাশট্যাগ</summary><div class="dg-in">
  <label class="field"><span>✍️ নিজের হ্যাশট্যাগ (সবার আগে বসবে)</span><input id="tgTags" value="<?= e($tgc['tags']) ?>" placeholder="#ffteditt #tasinpromax"></label>
  <p class="dg-muted">এই সেটিং অটো আপলোড আর অটো শর্টসও ব্যবহার করে।</p>
</div></details>
</div>
<style>
.tg-k{grid-template-columns:repeat(2,minmax(0,1fr))}.dg-up{color:#22c55e;font-weight:800;font-size:12.5px}
.tg-games{display:grid;grid-template-columns:repeat(auto-fill,minmax(110px,1fr));gap:8px}
.tg-games button{border:1px solid #23305a;border-radius:12px;padding:10px 6px;background:transparent;color:inherit;font-weight:800;cursor:pointer;font-size:13px}
.tg-games button span{display:block;font-size:24px;margin-bottom:2px}.tg-games button.on{border-color:#3b82f6;background:rgba(59,130,246,.16)}
.tg-seg{display:flex;background:#0f1530;border:1px solid #23305a;border-radius:11px;padding:3px;margin-top:4px}
.tg-seg button{flex:1;padding:8px 4px;border:0;border-radius:8px;background:transparent;color:inherit;font-weight:800;cursor:pointer}.tg-seg button.on{background:#2563eb;color:#fff}
.tg-chips{display:flex;flex-wrap:wrap;gap:6px;margin-top:4px}.tg-chips input{display:none}
.tg-chips span{display:inline-block;padding:6px 11px;border-radius:9px;border:1px solid #23305a;font-weight:700;font-size:13px;cursor:pointer}
.tg-chips input:checked+span{background:rgba(59,130,246,.2);border-color:#3b82f6;color:#93c5fd}
.tg-sw{display:flex;flex-direction:column;gap:4px;margin-top:10px}.tg-sw label{display:flex;justify-content:space-between;align-items:center;gap:10px;padding:6px 0;cursor:pointer}
.tg-sw input{display:none}.tg-sw i{width:42px;height:24px;border-radius:14px;background:#334155;position:relative;flex:none;transition:.2s}
.tg-sw i:after{content:'';position:absolute;left:3px;top:3px;width:18px;height:18px;border-radius:50%;background:#fff;transition:.2s}
.tg-sw input:checked+i{background:#22c55e}.tg-sw input:checked+i:after{left:21px}.tg-sw input:disabled+i{opacity:.4}
.tg-big{width:100%;margin-top:10px;min-height:48px;font-size:16px}
.tg-badge{font-size:11.5px;font-weight:800;padding:2px 7px;border-radius:7px}.tg-b1{background:rgba(34,197,94,.16);color:#86efac}.tg-b2{background:rgba(234,179,8,.16);color:#fde047}.tg-b3{background:#1e293b;color:#cbd5e1}
.tg-list{margin:8px 0 0;padding-left:0;list-style:none;display:flex;flex-direction:column;gap:6px}
.tg-list li{padding:7px 8px;border-radius:10px;background:rgba(255,255,255,.04);border:1px solid rgba(255,255,255,.08)}
.tg-list li .t{font-weight:700}
.tg-list li .m{display:flex;gap:6px;align-items:center;margin-top:4px;flex-wrap:wrap}
.tg-list li .m small{opacity:.6}
.tg-list li button{padding:3px 9px;border-radius:8px;border:1px solid rgba(255,255,255,.15);background:rgba(255,255,255,.06);color:inherit;font-weight:700;cursor:pointer;font-size:12px}
.tg-list li.used{opacity:.55}
.tg-list li button.cp{background:#ffd43b;color:#111;border:0}
.tg-list li button.done,.tg-list .t.done{background:#22c55e!important;color:#08210f!important}
.tg-list .t{cursor:pointer;user-select:text;-webkit-user-select:text;border-radius:6px}
.tg-d pre{user-select:text;-webkit-user-select:text}
.tg-tags{color:#60a5fa;font-size:12px;font-weight:700;margin-top:3px;word-break:break-word}
.tg-d summary{cursor:pointer;font-size:12px;font-weight:800;margin-top:6px}
.tg-d pre{white-space:pre-wrap;font:13px/1.45 system-ui,sans-serif;background:rgba(0,0,0,.25);padding:8px;border-radius:8px;margin:6px 0 0}
</style>
<script>
(() => {
  const csrf = <?= json_encode(csrf_token()) ?>, $ = (id) => document.getElementById(id);
  const esc = (s) => String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  let got = [], tags = [], descs = [];
  const BEST = <?= json_encode($best[0] ?? '') ?>;
  // 🏷 how a title fits what works on your channel (Growth Brain)
  const badge = (t) => { const words = t.replace(/[^\p{L}\p{N}\s]/gu, ' ').trim().split(/\s+/).length, emo = /\p{Extended_Pictographic}/u.test(t);
    const fit = BEST === 'question' ? t.includes('?') : BEST === 'short' ? words <= 3 : BEST === 'emoji' ? emo : null;
    if (fit === true) return '<span class="tg-badge tg-b1">🧠 ভালো চলবে</span>';
    if (fit === false && t.length % 2 === 0) return '<span class="tg-badge tg-b2">🧪 নতুন ধরন</span>';
    return '<span class="tg-badge tg-b3">সাধারণ</span>'; };
  const bn = (n) => String(n).replace(/\d/g, (d) => '০১২৩৪৫৬৭৮৯'[d]);
  // segmented buttons ⇄ the hidden selects
  document.querySelectorAll('.tg-seg').forEach((sg) => { const sel = $(sg.dataset.for);
    const mark = () => sg.querySelectorAll('button').forEach((b) => b.classList.toggle('on', b.dataset.v === sel.value)); mark();
    sg.addEventListener('click', (e) => { const b = e.target.closest('button'); if (!b) return; sel.value = b.dataset.v; mark(); sel.dispatchEvent(new Event('change')); }); });
  const gameName = () => $('tgGame').selectedOptions[0].text;
  document.querySelector('.tg-games').addEventListener('click', (e) => { const b = e.target.closest('button'); if (!b) return;
    document.querySelectorAll('.tg-games button').forEach((x) => x.classList.toggle('on', x === b)); $('tgGame').value = b.dataset.g; $('tgGame').dispatchEvent(new Event('change')); });
  const post = async (d) => { const fd = new FormData(); fd.append('csrf', csrf); for (const [k, v] of Object.entries(d)) fd.append(k, v); const r = await fetch('titles.php', { method: 'POST', body: fd, credentials: 'same-origin' }); return r.json(); };
  const copy = async (t, el) => {
    let ok = false;
    try { await navigator.clipboard.writeText(t); ok = true; } catch (e) { /* older phones: the old way */ }
    if (!ok) { const a = document.createElement('textarea'); a.value = t; a.setAttribute('readonly', ''); a.style.cssText = 'position:fixed;top:0;left:0;opacity:0'; document.body.appendChild(a); a.focus(); a.select(); a.setSelectionRange(0, t.length); try { ok = document.execCommand('copy'); } catch (e) { ok = false; } a.remove(); }
    if (el) { const o = el.dataset.lbl || el.textContent; el.dataset.lbl = o; el.textContent = ok ? '✓ কপি হয়েছে' : '❌ কপি হয়নি — লেখাটা চেপে ধরো'; el.classList.add('done'); setTimeout(() => { el.textContent = o; el.classList.remove('done'); }, 1500); }
    $('tgMsg').textContent = ok ? '📋 কপি হয়েছে' : 'কপি হয়নি — লেখাটা চেপে ধরে কপি করো।';
  };
  const showMine = (mine) => { $('tgMineN').textContent = mine.length; $('tgMineGame').textContent = gameName();
    const used = mine.filter((m) => m.used).length; $('tgMineSum').textContent = `${mine.length - used} বাকি · ${used} ব্যবহার হয়েছে`;
    mine = mine.slice().sort((a, b) => (a.used - b.used) || ((b.v || 0) - (a.v || 0)));
    $('tgMine').innerHTML = mine.length ? mine.map((m) => `<li><div class="t" data-cp="${esc(m.t)}">${esc(m.t)}</div><div class="m">${m.used ? `<span class="tg-badge tg-b1">✓ ভিডিওতে গেছে${m.v ? ' · ' + (m.v >= 1000 ? (m.v / 1000).toFixed(1) + 'K' : m.v) + ' ভিউ' : ''}</span>` : '<span class="tg-badge tg-b3">⏳ ভিডিওর অপেক্ষায়</span>'}${m.used ? '' : `<button type="button" data-cp="${esc(m.t)}">📋</button>`}<button type="button" data-del="${esc(m.t)}">🗑</button></div></li>`).join('') : '<li class="used">এখনো কিছু নেই — উপরে টাইটেল বানিয়ে ⭐ চাপো।</li>'; };
  const loadMine = async () => { const j = await post({ do: 'tgsave', game: $('tgGame').value, titles: '[]' }); showMine(j.mine || []); };
  const render = () => {
    const tg = tags.length ? tags.join(' ') : '';
    $('tgList').innerHTML = got.map((t, i) => `<li><div class="t" data-cp="${esc(t)}" title="চাপলে কপি">${esc(t)}</div>${tg ? `<div class="tg-tags">${esc(tg)}</div>` : ''}
      <div class="m">${badge(t)}<small>${bn([...t].length)} অক্ষর</small><button type="button" class="cp" data-cp="${esc(t)}">📋 কপি</button>${tg ? `<button type="button" class="cp" data-cp="${esc(t + ' ' + tags.slice(0, 3).join(' '))}">📋 টাইটেল + #</button>` : ''}${descs[i] ? `<button type="button" class="cp" data-cp="${esc(descs[i])}">📋 ডেসক্রিপশন</button>` : ''}<button type="button" data-sv="${i}">⭐ রাখো</button></div>
      ${descs[i] ? `<details class="tg-d"><summary>📝 ডেসক্রিপশন</summary><pre>${esc(descs[i])}</pre></details>` : ''}</li>`).join('');
    ['tgMore', 'tgCopyAll', 'tgSaveAll'].forEach((id) => { $(id).hidden = !got.length; }); $('tgNewBox').hidden = !got.length;
  };
  const gen = async (more) => {
    if (!more) { got = []; descs = []; }
    const styles = [...document.querySelectorAll('.tgSt:checked')].map((c) => c.value);
    $('tgMsg').textContent = '✨ টাইটেল লেখা হচ্ছে…'; $('tgGo').disabled = $('tgMore').disabled = true;
    try {
      const j = await post({ do: 'tg', game: $('tgGame').value, n: $('tgN').value, styles: JSON.stringify(styles), have: JSON.stringify(got), ai: $('tgAi').checked ? 1 : '' });
      if (j.error) { $('tgMsg').textContent = j.error; return; }
      got = got.concat(j.titles || []); descs = descs.concat(j.descs || []); tags = j.tags || []; render();
      $('tgMsg').textContent = `✓ ${bn((j.titles || []).length)}টা নতুন টাইটেল (${j.src === 'ai' ? '✨ AI' : j.src === 'built-in' ? 'নিজস্ব হুক মিক্স' : '✨ AI + হুক মিক্স'}) — তালিকায় মোট ${bn(got.length)}টা।`;
    } catch (e) { $('tgMsg').textContent = 'কিছু একটা ভুল হয়েছে — আবার চেষ্টা করো।'; }
    finally { $('tgGo').disabled = $('tgMore').disabled = false; }
  };
  const saveCfg = async () => { await post({ do: 'tgcfg', len: $('tgLen').value, tags: $('tgTags').value, autotag: $('tgAuto').checked ? 1 : '', desc: $('tgDesc').checked ? 1 : '', emoji: $('tgEmoji').value, reuse: $('tgReuse').checked ? 1 : '' }); };
  document.querySelectorAll('.tgEm').forEach((b) => b.addEventListener('click', async () => { $('tgEmoji').value = b.dataset.e; await saveCfg(); $('tgMsg').textContent = '✓ চ্যানেলের ইমোজি: ' + b.dataset.e; }));
  $('tgEmoji').addEventListener('change', async () => { await saveCfg(); $('tgMsg').textContent = '✓ সেভ হয়েছে'; });
  ['tgLen', 'tgAuto', 'tgDesc', 'tgReuse'].forEach((id) => $(id).addEventListener('change', async () => { await saveCfg(); $('tgMsg').textContent = '✓ সেভ হয়েছে — ✨ বানাও চাপো।'; }));
  let tt = 0; $('tgTags').addEventListener('input', () => { clearTimeout(tt); tt = setTimeout(saveCfg, 600); });
  $('tgGo').addEventListener('click', async () => { await saveCfg(); gen(false); });
  const goTxt = () => { $('tgGo').textContent = `✨ ${bn($('tgN').value)}টা টাইটেল বানাও`; }; $('tgN').addEventListener('change', goTxt); goTxt();
  $('tgMore').addEventListener('click', () => gen(true));
  $('tgCopyAll').addEventListener('click', (e) => copy(got.join('\n'), e.currentTarget));
  $('tgSaveAll').addEventListener('click', async () => { const j = await post({ do: 'tgsave', game: $('tgGame').value, titles: JSON.stringify(got) }); showMine(j.mine || []); $('tgMsg').textContent = `⭐ রাখা হয়েছে — ${gameName()}-এর ভিডিওতে এগুলো আগে ব্যবহার হবে।`; });
  $('tgGame').addEventListener('change', () => { got = []; render(); $('tgMsg').textContent = ''; loadMine(); });
  document.getElementById('tg').addEventListener('click', async (e) => {
    const tt = e.target.closest('.t[data-cp]'); if (tt) { copy(tt.dataset.cp, tt); return; }
    const b = e.target.closest('button'); if (!b) return;
    if (b.dataset.cp !== undefined) copy(b.dataset.cp, b);
    if (b.dataset.sv !== undefined) { const j = await post({ do: 'tgsave', game: $('tgGame').value, titles: JSON.stringify([got[+b.dataset.sv]]) }); showMine(j.mine || []); b.textContent = '✓ রাখা হয়েছে'; b.disabled = true; }
    if (b.dataset.del !== undefined) { const j = await post({ do: 'tgdel', game: $('tgGame').value, title: b.dataset.del }); showMine(j.mine || []); }
  });
  loadMine();
})();
</script>

