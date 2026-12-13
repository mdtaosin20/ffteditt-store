<?php // 🏷 Title Generator card (shown on the Title Generator page and in Auto Shorts) ?>
<section class="card" id="tg">
  <h2>🏷 Title Generator <span class="muted" style="font-size:13px;font-weight:600">— hook titles for a worldwide audience, as many as you want</span></h2>
  <div class="row2">
    <label class="field"><span>🎮 Game</span><select id="tgGame"><?php foreach (tg_games() as $k => $g): ?><option value="<?= $k ?>"><?= e($g[0]) ?></option><?php endforeach; ?></select></label>
    <label class="field"><span>🔢 How many at once</span><select id="tgN"><option>10</option><option selected>20</option><option>30</option><option>50</option></select></label>
  </div>
  <?php $tgc = tg_cfg(); ?>
  <div class="row2" style="margin-top:6px">
    <label class="field"><span>📏 Title length</span><select id="tgLen"><option value="short" <?= $tgc['len'] === 'short' ? 'selected' : '' ?>>Short — 1 to 3 words (best for Shorts)</option><option value="normal" <?= $tgc['len'] === 'normal' ? 'selected' : '' ?>>Normal — a full sentence</option></select></label>
    <label class="field"><span>✍️ My own hashtags (optional — they come first)</span><input id="tgTags" value="<?= e($tgc['tags']) ?>" placeholder="#tasinpromax #ffteditt"></label>
  </div>
  <div style="display:flex;gap:18px;flex-wrap:wrap;margin-top:8px">
    <label class="check"><input type="checkbox" id="tgAuto" <?= $tgc['autotag'] ? 'checked' : '' ?>> <span>#️⃣ Auto hashtags <small class="muted">(about the game: #shorts #football #challenge …)</small></span></label>
    <label class="check"><input type="checkbox" id="tgDesc" <?= $tgc['desc'] ? 'checked' : '' ?>> <span>📝 Description <small class="muted">(short, with keywords + hashtags)</small></span></label>
  </div>
  <p class="muted" style="font-size:12px;margin:6px 0 0">These settings are also used by 🏭 Auto Shorts for every video it uploads.</p>
  <div class="l" style="margin-top:10px;font-weight:700">🎣 Hook style (tick one or more — none = all)</div>
  <div style="display:flex;gap:14px;flex-wrap:wrap;margin-top:6px">
    <?php foreach (['impossible' => '🤯 Impossible / 99% fail', 'iq' => '🧠 IQ / genius test', 'watch' => '👀 Watch closely', 'challenge' => '🎯 Guess / pick one', 'shock' => '😱 Shocking ending'] as $k => $n): ?>
      <label class="check"><input type="checkbox" class="tgSt" value="<?= $k ?>"> <?= $n ?></label><?php endforeach; ?>
  </div>
  <label class="check" style="margin-top:10px"><input type="checkbox" id="tgAi" <?= ai_key() !== '' ? 'checked' : 'disabled' ?>> <span>✨ Use the AI (best titles)<?= ai_key() !== '' ? '' : '<br><small class="muted">No AI key saved (YouTube Manager → AI Replies) — the built-in hook mix is used.</small>' ?></span></label>
  <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:12px">
    <button class="btn btn-blue" id="tgGo" type="button">✨ Generate titles</button>
    <button class="btn btn-ghost" id="tgMore" type="button" hidden>➕ More (never the same)</button>
    <button class="btn btn-ghost" id="tgCopyAll" type="button" hidden>📋 Copy all</button>
    <button class="btn btn-green" id="tgSaveAll" type="button" hidden>⭐ Save all for Auto Shorts</button>
  </div>
  <div id="tgMsg" style="margin-top:8px;font-weight:700;color:#ffd43b;min-height:1.2em"></div>
  <ol id="tgList" class="tg-list"></ol>
  <details id="tgMineBox" style="margin-top:10px"><summary style="cursor:pointer;font-weight:800">⭐ My saved titles for this game (<span id="tgMineN">0</span>) — Auto Shorts uses these first, each once</summary><ol id="tgMine" class="tg-list"></ol></details>
</section>
<style>
.tg-list{margin:8px 0 0;padding-left:26px;display:flex;flex-direction:column;gap:6px}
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
  const post = async (d) => { const fd = new FormData(); fd.append('csrf', csrf); for (const [k, v] of Object.entries(d)) fd.append(k, v); const r = await fetch('titles.php', { method: 'POST', body: fd, credentials: 'same-origin' }); return r.json(); };
  const copy = async (t, el) => {
    let ok = false;
    try { await navigator.clipboard.writeText(t); ok = true; } catch (e) { /* older phones: the old way */ }
    if (!ok) { const a = document.createElement('textarea'); a.value = t; a.setAttribute('readonly', ''); a.style.cssText = 'position:fixed;top:0;left:0;opacity:0'; document.body.appendChild(a); a.focus(); a.select(); a.setSelectionRange(0, t.length); try { ok = document.execCommand('copy'); } catch (e) { ok = false; } a.remove(); }
    if (el) { const o = el.dataset.lbl || el.textContent; el.dataset.lbl = o; el.textContent = ok ? '✓ Copied!' : '❌ Copy failed — long-press the text'; el.classList.add('done'); setTimeout(() => { el.textContent = o; el.classList.remove('done'); }, 1500); }
    $('tgMsg').textContent = ok ? '📋 Copied' : 'Could not copy — long-press the text to copy it.';
  };
  const showMine = (mine) => { $('tgMineN').textContent = mine.length;
    $('tgMine').innerHTML = mine.length ? mine.map((m) => `<li class="${m.used ? 'used' : ''}"><div class="t">${esc(m.t)}</div><div class="m"><small>${m.used ? '✓ used in a video' : 'waiting for a video'}</small><button type="button" data-cp="${esc(m.t)}">📋</button><button type="button" data-del="${esc(m.t)}">🗑</button></div></li>`).join('') : '<li class="used">None yet — ⭐ save titles above.</li>'; };
  const loadMine = async () => { const j = await post({ do: 'tgsave', game: $('tgGame').value, titles: '[]' }); showMine(j.mine || []); };
  const render = () => {
    const tg = tags.length ? tags.join(' ') : '';
    $('tgList').innerHTML = got.map((t, i) => `<li><div class="t" data-cp="${esc(t)}" title="Tap to copy">${esc(t)}</div>${tg ? `<div class="tg-tags">${esc(tg)}</div>` : ''}
      <div class="m"><small>${[...t].length} chars</small><button type="button" class="cp" data-cp="${esc(t)}">📋 Copy title</button>${tg ? `<button type="button" class="cp" data-cp="${esc(t + ' ' + tags.slice(0, 3).join(' '))}">📋 Copy title + #</button>` : ''}${descs[i] ? `<button type="button" class="cp" data-cp="${esc(descs[i])}">📋 Copy description</button>` : ''}<button type="button" data-sv="${i}">⭐ Save</button></div>
      ${descs[i] ? `<details class="tg-d"><summary>📝 Description</summary><pre>${esc(descs[i])}</pre></details>` : ''}</li>`).join('');
    ['tgMore', 'tgCopyAll', 'tgSaveAll'].forEach((id) => { $(id).hidden = !got.length; });
  };
  const gen = async (more) => {
    if (!more) { got = []; descs = []; }
    const styles = [...document.querySelectorAll('.tgSt:checked')].map((c) => c.value);
    $('tgMsg').textContent = '✨ Writing titles…'; $('tgGo').disabled = $('tgMore').disabled = true;
    try {
      const j = await post({ do: 'tg', game: $('tgGame').value, n: $('tgN').value, styles: JSON.stringify(styles), have: JSON.stringify(got), ai: $('tgAi').checked ? 1 : '' });
      if (j.error) { $('tgMsg').textContent = j.error; return; }
      got = got.concat(j.titles || []); descs = descs.concat(j.descs || []); tags = j.tags || []; render();
      $('tgMsg').textContent = `✓ ${(j.titles || []).length} new titles (${j.src === 'ai' ? '✨ AI' : j.src === 'built-in' ? 'built-in hook mix' : '✨ AI + built-in'}) — ${got.length} in the list. Press ➕ More for new ones.`;
    } catch (e) { $('tgMsg').textContent = 'Something went wrong — try again.'; }
    finally { $('tgGo').disabled = $('tgMore').disabled = false; }
  };
  const saveCfg = async () => { await post({ do: 'tgcfg', len: $('tgLen').value, tags: $('tgTags').value, autotag: $('tgAuto').checked ? 1 : '', desc: $('tgDesc').checked ? 1 : '' }); };
  ['tgLen', 'tgAuto', 'tgDesc'].forEach((id) => $(id).addEventListener('change', async () => { await saveCfg(); $('tgMsg').textContent = '✓ Saved — press ✨ Generate.'; }));
  let tt = 0; $('tgTags').addEventListener('input', () => { clearTimeout(tt); tt = setTimeout(saveCfg, 600); });
  $('tgGo').addEventListener('click', async () => { await saveCfg(); gen(false); });
  $('tgMore').addEventListener('click', () => gen(true));
  $('tgCopyAll').addEventListener('click', (e) => copy(got.join('\n'), e.currentTarget));
  $('tgSaveAll').addEventListener('click', async () => { const j = await post({ do: 'tgsave', game: $('tgGame').value, titles: JSON.stringify(got) }); showMine(j.mine || []); $('tgMsg').textContent = `⭐ Saved — Auto Shorts uses them for ${$('tgGame').selectedOptions[0].text}.`; });
  $('tgGame').addEventListener('change', () => { got = []; render(); $('tgMsg').textContent = ''; loadMine(); });
  document.getElementById('tg').addEventListener('click', async (e) => {
    const tt = e.target.closest('.t[data-cp]'); if (tt) { copy(tt.dataset.cp, tt); return; }
    const b = e.target.closest('button'); if (!b) return;
    if (b.dataset.cp !== undefined) copy(b.dataset.cp, b);
    if (b.dataset.sv !== undefined) { const j = await post({ do: 'tgsave', game: $('tgGame').value, titles: JSON.stringify([got[+b.dataset.sv]]) }); showMine(j.mine || []); b.textContent = '✓ Saved'; b.disabled = true; }
    if (b.dataset.del !== undefined) { const j = await post({ do: 'tgdel', game: $('tgGame').value, title: b.dataset.del }); showMine(j.mine || []); }
  });
  loadMine();
})();
</script>

