<?php
// 😀 Faces: upload face pictures (PNG / ZIP), sort them into expressions, the games put them on the 3D characters' heads.
require __DIR__ . '/../_boot.php';
$admin = require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    header('Content-Type: application/json; charset=utf-8');
    $json = function (array $a, int $code = 200) { http_response_code($code); echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; };
    $do = (string) ($_POST['do'] ?? ''); $id = (string) ($_POST['id'] ?? '');
    if ($do === 'up_begin') {
        $name = mb_substr(trim((string) ($_POST['name'] ?? 'face.png')), 0, 120); $size = (int) ($_POST['size'] ?? 0);
        if (!preg_match('/\.(png|webp|jpe?g|zip)$/i', $name)) $json(['error' => $name . ': use PNG pictures (see-through background) or a ZIP of them.'], 400);
        if ($size <= 0 || $size > 200 * 1048576) $json(['error' => $name . ': too big (200 MB at most).'], 400);
        $up = 'u' . bin2hex(random_bytes(5));
        file_put_contents(fc_dir('parts') . "/{$up}.json", json_encode(['name' => $name, 'size' => $size]));
        $json(['id' => $up]);
    }
    if ($do === 'up_part') {
        if (!preg_match('/^u[a-f0-9]{10}$/', $id) || !is_file($meta = fc_dir('parts') . "/{$id}.json")) $json(['error' => 'Unknown upload'], 400);
        $m = json_decode((string) file_get_contents($meta), true); $part = fc_dir('parts') . "/{$id}.part";
        $off = (int) ($_POST['off'] ?? -1); clearstatcache(); $have = is_file($part) ? filesize($part) : 0;
        if ($off !== $have) $json(['error' => 'wrong piece', 'have' => $have], 409);
        $f = $_FILES['blob'] ?? null;
        if (!$f || $f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name']) || $f['size'] > 8 * 1048576) $json(['error' => 'The piece did not arrive'], 400);
        file_put_contents($part, file_get_contents($f['tmp_name']), FILE_APPEND | LOCK_EX);
        clearstatcache(); $have = filesize($part);
        if ($have < (int) $m['size']) $json(['have' => $have]);
        @unlink($meta);
        [$added, $skipped, $err] = fc_import($part, (string) $m['name']);
        @unlink($part);
        if ($err !== '') $json(['error' => $m['name'] . ': ' . $err, 'fatal' => true], 400);
        $json(['have' => $have, 'done' => true, 'added' => $added, 'skipped' => $skipped]);
    }
    if ($do === 'sort') { @set_time_limit(240); $r = fc_ai_sort(20); $json($r, isset($r['error']) ? 400 : 200); }
    $ids = array_flip(array_filter((array) json_decode((string) ($_POST['ids'] ?? '[]'), true), 'is_string'));
    $l = fc_list();
    if ($do === 'move') {
        $to = (string) ($_POST['to'] ?? '');
        if (!isset(FC_EXPR[$to]) && !in_array($to, ['off', 'none'], true)) $json(['error' => 'unknown group'], 400);
        foreach ($l as &$f) if (isset($ids[$f['id']])) {
            if ($to === 'off') $f['on'] = false;
            else { $f['on'] = true; $f['expr'] = $to === 'none' ? '' : $to; $f['by'] = 'hand'; }
        }
        unset($f); fc_save($l); $json(['ok' => true]);
    }
    if ($do === 'del') {
        $l = array_values(array_filter($l, function ($f) use ($ids) { if (!isset($ids[$f['id']])) return true; @unlink(fc_file($f['id'])); return false; }));
        fc_save($l); $json(['ok' => true]);
    }
    $json(['error' => 'unknown'], 400);
}

$list = fc_list();
$groups = ['' => []] + array_fill_keys(array_keys(FC_EXPR), []) + ['off' => []];
foreach ($list as $f) $groups[empty($f['on']) ? 'off' : (isset(FC_EXPR[$f['expr'] ?? '']) ? $f['expr'] : '')][] = $f;
$unsortedAi = count(array_filter($groups[''], fn ($f) => empty($f['ai'])));
page_start('Faces', 'faces', $admin);
?>
<div class="page-head"><div>
  <h1>😀 Faces (expressions)</h1>
  <p class="muted">Face pictures that sit on your 3D characters' heads in the games and change with the moment: waiting 😐 · kicking 😤 · ball near the cup 😮 · won 😄 · missed 😱 · lost 😢.
    Every player gets one face from each group (a new mix every video).</p>
</div></div>

<div class="card fc-top">
  <label class="fc-drop" id="fcDrop"><input type="file" id="fcFile" accept=".png,.webp,.jpg,.jpeg,.zip" multiple hidden>
    <b>⬆ Upload faces</b><small class="muted">PNG pictures with a see-through background (many at once) or one ZIP full of them · tap or drop here</small></label>
  <div class="fc-side">
    <div class="vl-bar" id="fcBar" hidden><i></i><span></span></div>
    <button class="btn btn-blue" id="fcSort" type="button" <?= $unsortedAi ? '' : 'disabled' ?>>🤖 Sort the ❓ faces with AI <?= $unsortedAi ? "($unsortedAi)" : '' ?></button>
    <p class="muted small" id="fcSortMsg">The file name sorts a face first (happy_1.png → 😄). The AI looks at the rest (20 at a time). Wrong group? Tap the faces, then the right group.</p>
    <p class="muted small">💡 Use your own faces or faces you are allowed to use in videos.</p>
  </div>
</div>

<?php
$titles = ['' => ['❓', 'Not sorted', 'the games do not use these yet'], 'off' => ['🚫', 'Not used', 'switched off (the AI puts faces with a logo or text here too)']] + FC_EXPR;
foreach ($groups as $g => $fs):
    if (($g === '' || $g === 'off') && !$fs) continue;
    [$em, $tt, $hint] = $titles[$g]; ?>
  <section class="card fc-grp" data-g="<?= e($g) ?>">
    <div class="fc-h"><b><?= $em ?> <?= e($tt) ?> <span class="muted">(<?= count($fs) ?>)</span></b><small class="muted"><?= e($hint) ?></small>
      <?php if ($fs): ?><button type="button" class="btn btn-ghost btn-sm" data-all>Select all</button><?php endif; ?></div>
    <div class="fc-tiles">
      <?php foreach ($fs as $f): ?><button type="button" class="fc-t" data-id="<?= e($f['id']) ?>" title="<?= e($f['name']) ?>"><img loading="lazy" src="/api/facefile.php?id=<?= e($f['id']) ?>" alt=""><?= ($f['by'] ?? '') === 'ai' ? '<i>🤖</i>' : '' ?></button><?php endforeach; ?>
      <?php if (!$fs): ?><p class="muted small">No faces here yet<?= $list ? ' — tap faces in another group, then ' . $em : '' ?>.</p><?php endif; ?>
    </div>
  </section>
<?php endforeach; ?>
<?php if (!$list): ?><div class="card"><p class="muted">No faces yet. Upload PNGs or a ZIP above.</p></div><?php endif; ?>

<div class="fc-bar" id="fcSel" hidden>
  <b id="fcN"></b>
  <span class="fc-to"><?php foreach (FC_EXPR as $k => [$em, $tt]): ?><button type="button" data-to="<?= $k ?>" title="<?= e($tt) ?>"><?= $em ?><small><?= e($tt) ?></small></button><?php endforeach; ?>
    <button type="button" data-to="off" title="Do not use"><span>🚫</span><small>Off</small></button><button type="button" data-del title="Delete"><span>🗑</span><small>Delete</small></button></span>
  <button type="button" class="fc-x" id="fcClr">✖</button>
</div>

<style>
.fc-top{display:grid;grid-template-columns:1fr 1fr;gap:14px;align-items:start}@media(max-width:760px){.fc-top{grid-template-columns:1fr}}
.fc-drop{display:flex;flex-direction:column;align-items:center;gap:4px;padding:22px;border:2px dashed #3b4f86;border-radius:12px;cursor:pointer;text-align:center}.fc-drop.over{border-color:#22c55e;background:rgba(34,197,94,.08)}
.fc-side{display:flex;flex-direction:column;gap:8px;align-items:flex-start}
.fc-grp{margin-top:12px}.fc-h{display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:8px}.fc-h small{flex:1}
.fc-tiles{display:grid;grid-template-columns:repeat(auto-fill,minmax(64px,1fr));gap:6px}
.fc-t{position:relative;aspect-ratio:1;border-radius:10px;border:2px solid transparent;background:#e9c27b;padding:2px;cursor:pointer}.fc-t img{width:100%;height:100%;object-fit:contain;display:block}
.fc-t.on{border-color:#2563eb;box-shadow:0 0 0 3px rgba(37,99,235,.45)}.fc-t.on::after{content:'✓';position:absolute;top:-6px;right:-6px;background:#2563eb;color:#fff;border-radius:50%;width:20px;height:20px;font:800 12px/20px system-ui;text-align:center}
.fc-t i{position:absolute;left:2px;bottom:0;font-size:11px;font-style:normal;opacity:.8}
.fc-bar{position:fixed;left:50%;bottom:14px;transform:translateX(-50%);z-index:50;display:flex;align-items:center;gap:10px;background:#0e1530;border:1px solid #2f4290;border-radius:14px;padding:8px 10px;box-shadow:0 10px 30px rgba(0,0,0,.5);max-width:calc(100vw - 20px);flex-wrap:wrap;justify-content:center}
.fc-to{display:flex;gap:4px;flex-wrap:wrap;justify-content:center}.fc-to button{display:flex;flex-direction:column;align-items:center;min-width:52px;border:1px solid #2f4290;border-radius:10px;background:#16204a;color:#fff;font-size:20px;padding:4px 6px;cursor:pointer}.fc-to button small{font-size:10px;color:#9fb0d6}
.fc-x{border:0;background:transparent;color:#fff;font-size:18px;cursor:pointer}
</style>
<script>
(() => {
  const csrf = <?= json_encode(csrf_token()) ?>, $ = (id) => document.getElementById(id), PART = 1.5 * 1048576;   // small pieces: hostings often take only 2 MB per upload
  const post = async (d, file) => { const f = new FormData(); f.append('csrf', csrf); Object.entries(d).forEach(([k, v]) => f.append(k, v)); if (file) f.append('blob', file, 'part');
    const r = await fetch('faces.php', { method: 'POST', body: f, credentials: 'same-origin' }); return r.json().catch(() => ({ error: 'The website did not answer (' + r.status + ')' })); };
  const bar = $('fcBar'), show = (p, t) => { bar.hidden = false; bar.querySelector('i').style.width = p + '%'; bar.querySelector('span').textContent = t; };
  const up = async (files) => {
    let added = 0, skipped = 0, n = 0, errs = [];
    const total = files.reduce((s, f) => s + f.size, 0) || 1; let doneBytes = 0;
    for (const file of files) {
      n++;
      try {
        const b = await post({ do: 'up_begin', name: file.name, size: String(file.size) }); if (b.error) throw new Error(b.error);
        let off = 0, tries = 0;
        while (off < file.size) {
          const r = await post({ do: 'up_part', id: b.id, off: String(off) }, file.slice(off, off + PART));
          if (r.error) { if (r.have !== undefined) { off = r.have; continue; } if (r.fatal || ++tries > 4) throw new Error(r.error); await new Promise((z) => setTimeout(z, 2500)); continue; }
          tries = 0; off = r.have;
          if (r.done) { added += r.added; skipped += r.skipped; }
          const p = Math.round((doneBytes + off) / total * 100);
          show(p, /\.zip$/i.test(file.name) && off >= file.size ? '📦 opening the ZIP…' : `⬆ ${n}/${files.length} · ${p}%`);
        }
      } catch (e) { errs.push(e.message); }
      doneBytes += file.size;
    }
    show(100, `✅ ${added} new face(s)` + (skipped ? ` · ${skipped} skipped (same face again / not a picture)` : '') + (errs.length ? ' · ⚠️ ' + errs.join(' · ') : ''));
    if (added) setTimeout(() => location.reload(), 1200);
  };
  const inp = $('fcFile'), drop = $('fcDrop');
  inp.addEventListener('change', () => inp.files.length && up([...inp.files]));
  ['dragover', 'dragenter'].forEach((ev) => drop.addEventListener(ev, (e) => { e.preventDefault(); drop.classList.add('over'); }));
  ['dragleave', 'drop'].forEach((ev) => drop.addEventListener(ev, () => drop.classList.remove('over')));
  drop.addEventListener('drop', (e) => { e.preventDefault(); if (e.dataTransfer.files.length) up([...e.dataTransfer.files]); });

  // 🤖 AI sorting, 20 faces per round, until none is left
  $('fcSort').addEventListener('click', async () => {
    const b = $('fcSort'), msg = $('fcSortMsg'); b.disabled = true; let sorted = 0;
    for (;;) {
      msg.textContent = `🤖 the AI is looking at the faces… ${sorted} sorted so far`;
      const r = await post({ do: 'sort' });
      if (r.error) { msg.textContent = '⚠️ ' + r.error; b.disabled = false; return; }
      sorted += r.done;
      if (!r.left) break;
    }
    msg.textContent = `✅ ${sorted} face(s) sorted. Check the groups — wrong ones: tap them, then the right group.`;
    setTimeout(() => location.reload(), 1200);
  });

  // tap faces → move them / switch off / delete
  const sel = new Set(), barS = $('fcSel');
  const upd = () => { barS.hidden = !sel.size; $('fcN').textContent = sel.size + ' selected →'; };
  document.querySelectorAll('.fc-t').forEach((t) => t.addEventListener('click', () => { const id = t.dataset.id; if (sel.has(id)) sel.delete(id); else sel.add(id); t.classList.toggle('on', sel.has(id)); upd(); }));
  document.querySelectorAll('[data-all]').forEach((b) => b.addEventListener('click', () => {
    const ts = [...b.closest('.fc-grp').querySelectorAll('.fc-t')], all = ts.every((t) => sel.has(t.dataset.id));
    ts.forEach((t) => { if (all) sel.delete(t.dataset.id); else sel.add(t.dataset.id); t.classList.toggle('on', !all); }); upd();
  }));
  $('fcClr').addEventListener('click', () => { sel.clear(); document.querySelectorAll('.fc-t.on').forEach((t) => t.classList.remove('on')); upd(); });
  barS.querySelectorAll('[data-to]').forEach((b) => b.addEventListener('click', async () => { const r = await post({ do: 'move', to: b.dataset.to, ids: JSON.stringify([...sel]) }); if (r.error) return alert(r.error); location.reload(); }));
  barS.querySelector('[data-del]').addEventListener('click', async () => { if (!confirm(`Delete ${sel.size} face(s)?`)) return; const r = await post({ do: 'del', ids: JSON.stringify([...sel]) }); if (r.error) return alert(r.error); location.reload(); });
})();
</script>
<?php page_end();
