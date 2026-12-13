<?php // 🏷 Title Generator card (shown on the Title Generator page and in Auto Shorts) ?>
<section class="card" id="tg">
  <h2>🏷 Title Generator <span class="muted" style="font-size:13px;font-weight:600">— hook titles for a worldwide audience, as many as you want</span></h2>
  <div class="row2">
    <label class="field"><span>🎮 Game</span><select id="tgGame"><?php foreach (tg_games() as $k => $g): ?><option value="<?= $k ?>"><?= e($g[0]) ?></option><?php endforeach; ?></select></label>
    <label class="field"><span>🔢 How many at once</span><select id="tgN"><option>10</option><option selected>20</option><option>30</option><option>50</option></select></label>
  </div>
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
</style>
<script>
(() => {
  const csrf = <?= json_encode(csrf_token()) ?>, $ = (id) => document.getElementById(id);
  const esc = (s) => String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  let got = [];
  const post = async (d) => { const fd = new FormData(); fd.append('csrf', csrf); for (const [k, v] of Object.entries(d)) fd.append(k, v); const r = await fetch('titles.php', { method: 'POST', body: fd, credentials: 'same-origin' }); return r.json(); };
  const copy = async (t) => { try { await navigator.clipboard.writeText(t); } catch (e) { const a = document.createElement('textarea'); a.value = t; document.body.appendChild(a); a.select(); document.execCommand('copy'); a.remove(); } $('tgMsg').textContent = '📋 Copied'; };
  const showMine = (mine) => { $('tgMineN').textContent = mine.length;
    $('tgMine').innerHTML = mine.length ? mine.map((m) => `<li class="${m.used ? 'used' : ''}"><div class="t">${esc(m.t)}</div><div class="m"><small>${m.used ? '✓ used in a video' : 'waiting for a video'}</small><button type="button" data-cp="${esc(m.t)}">📋</button><button type="button" data-del="${esc(m.t)}">🗑</button></div></li>`).join('') : '<li class="used">None yet — ⭐ save titles above.</li>'; };
  const loadMine = async () => { const j = await post({ do: 'tgsave', game: $('tgGame').value, titles: '[]' }); showMine(j.mine || []); };
  const render = () => {
    $('tgList').innerHTML = got.map((t, i) => `<li><div class="t">${esc(t)}</div><div class="m"><small>${[...t].length} chars</small><button type="button" data-cp="${esc(t)}">📋 Copy</button><button type="button" data-sv="${i}">⭐ Save</button></div></li>`).join('');
    ['tgMore', 'tgCopyAll', 'tgSaveAll'].forEach((id) => { $(id).hidden = !got.length; });
  };
  const gen = async (more) => {
    if (!more) got = [];
    const styles = [...document.querySelectorAll('.tgSt:checked')].map((c) => c.value);
    $('tgMsg').textContent = '✨ Writing titles…'; $('tgGo').disabled = $('tgMore').disabled = true;
    try {
      const j = await post({ do: 'tg', game: $('tgGame').value, n: $('tgN').value, styles: JSON.stringify(styles), have: JSON.stringify(got), ai: $('tgAi').checked ? 1 : '' });
      if (j.error) { $('tgMsg').textContent = j.error; return; }
      got = got.concat(j.titles || []); render();
      $('tgMsg').textContent = `✓ ${(j.titles || []).length} new titles (${j.src === 'ai' ? '✨ AI' : j.src === 'built-in' ? 'built-in hook mix' : '✨ AI + built-in'}) — ${got.length} in the list. Press ➕ More for new ones.`;
    } catch (e) { $('tgMsg').textContent = 'Something went wrong — try again.'; }
    finally { $('tgGo').disabled = $('tgMore').disabled = false; }
  };
  $('tgGo').addEventListener('click', () => gen(false));
  $('tgMore').addEventListener('click', () => gen(true));
  $('tgCopyAll').addEventListener('click', () => copy(got.join('\n')));
  $('tgSaveAll').addEventListener('click', async () => { const j = await post({ do: 'tgsave', game: $('tgGame').value, titles: JSON.stringify(got) }); showMine(j.mine || []); $('tgMsg').textContent = `⭐ Saved — Auto Shorts uses them for ${$('tgGame').selectedOptions[0].text}.`; });
  $('tgGame').addEventListener('change', () => { got = []; render(); $('tgMsg').textContent = ''; loadMine(); });
  document.getElementById('tg').addEventListener('click', async (e) => {
    const b = e.target.closest('button'); if (!b) return;
    if (b.dataset.cp !== undefined) copy(b.dataset.cp);
    if (b.dataset.sv !== undefined) { const j = await post({ do: 'tgsave', game: $('tgGame').value, titles: JSON.stringify([got[+b.dataset.sv]]) }); showMine(j.mine || []); b.textContent = '✓ Saved'; b.disabled = true; }
    if (b.dataset.del !== undefined) { const j = await post({ do: 'tgdel', game: $('tgGame').value, title: b.dataset.del }); showMine(j.mine || []); }
  });
  loadMine();
})();
</script>

