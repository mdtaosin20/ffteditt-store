<?php
// 🧠 Growth Brain: daily report, what works, tomorrow's plan, YouTube comment replies.
require __DIR__ . '/../_boot.php';
$admin = require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    header('Content-Type: application/json; charset=utf-8');
    $do = (string) ($_POST['do'] ?? '');
    @set_time_limit(120);
    $out = ['ok' => true];
    if ($do === 'cfg') gb_cfg_save($_POST);
    elseif ($do === 'pull') { $r = gb_pull(); if (isset($r['error'])) $out = ['error' => $r['error']]; else { gb_learn(); $out['msg'] = '✓ ' . ($r['n'] ?? 0) . ' posts · ' . (string) (setting_get('gb_debug') ?? ''); } }
    elseif ($do === 'report') { if (time() - (int) (setting_get('gb_pulled') ?? 0) > 600) gb_pull(); gb_report(); }
    elseif ($do === 'times') { $m = gb_apply_times(gb_load('learn')); $out['msg'] = $m ?: 'No better time yet (needs more videos at different times).'; }
    elseif ($do === 'replies') { $out['msg'] = implode(' · ', gb_comments_tick(60)) ?: '✓ checked'; }
    else $out = ['error' => 'unknown'];
    echo json_encode($out, JSON_UNESCAPED_UNICODE); exit;
}

$c = gb_cfg(); $L = gb_load('learn'); $posts = gb_load('posts'); $reports = gb_load('reports'); $R = $reports ? end($reports) : null;
$T = gb_today(); $Q = gb_load('replyq'); $streams = gb_yt_streams(); $changes = array_reverse(gb_load('changes'));
$pulled = (int) (setting_get('gb_pulled') ?? 0);
$nb = fn ($n) => $n >= 1000000 ? round($n / 1000000, 1) . 'M' : ($n >= 1000 ? round($n / 1000, 1) . 'K' : (string) (int) $n);
$pct = fn ($a, $b) => $b > 0 ? (($a >= $b ? '+' : '') . round(($a - $b) / $b * 100) . '%') : '';
$SV = ['youtube' => '▶️ YouTube', 'facebook' => '📘 Facebook', 'instagram' => '📸 Instagram'];
$repToday = (int) (setting_get('gb_rep_' . date('Y-m-d')) ?? 0);
page_start('Growth Brain', 'gbrain', $admin);
?>
<div class="page-head"><div>
  <h1>🧠 Growth Brain</h1>
  <p class="muted">Learns from your own numbers (Buffer: YouTube, Facebook, Instagram) — new numbers every 3 hours, every night a report and a plan for tomorrow. The plan is used by <a href="bpost.php">📤 Auto Upload</a>.</p>
</div></div>

<?php if (bp_key() === ''): ?><div class="card" style="border-color:#f59e0b">⚠️ First save your Buffer key in <a href="bpost.php">📤 Auto Upload</a>.</div><?php endif; ?>

<section class="card gb-bar">
  <span class="muted small">Numbers updated: <b><?= $pulled ? date('d M g:i A', $pulled) : 'never' ?></b> · <?= count($posts) ?> posts</span>
  <span><button class="btn btn-ghost btn-sm" data-do="pull" type="button">🔄 Update numbers</button> <button class="btn btn-blue btn-sm" data-do="report" type="button">📝 Make today's report</button></span>
</section>

<div class="gb-tabs"><button class="on" data-t="today" type="button">Today</button><button data-t="videos" type="button">Videos</button><button data-t="learned" type="button">Learned</button><button data-t="comments" type="button">Comments</button></div>

<div class="gb-pane" id="t-today">
  <div class="gb-stats">
    <div><small>Views (last 24 h)</small><b><?= $nb($T['now']['views']) ?> <i class="<?= $T['now']['views'] >= $T['before']['views'] ? 'up' : 'dn' ?>"><?= ($T["now"]["n"] ? $pct($T["now"]["views"], $T["before"]["views"]) : "") ?></i></b></div>
    <div><small>Likes · comments</small><b><?= $nb($T['now']['likes']) ?> · <?= $nb($T['now']['comments']) ?></b></div>
    <?php foreach (['youtube', 'facebook', 'instagram'] as $sv): ?><div><small><?= $SV[$sv] ?></small><b><?= $nb($T['now']['svc'][$sv] ?? 0) ?></b></div><?php endforeach; ?>
    <div><small>Posts (last 24 h)</small><b><?= $T['now']['n'] ?></b></div>
  </div>
  <section class="card">
    <h2>📝 Report <?= $R ? '<span class="muted small">' . e(date('d M g:i A', $R['at'])) . ($R['ai'] ? ' · by AI' : '') . '</span>' : '' ?></h2>
    <?php if ($R): ?><div class="gb-report"><?= nl2br(e($R['text'])) ?></div>
    <?php else: ?><p class="muted">No report yet — it is made every night at 23:00 by itself, or press “📝 Make today's report”.</p><?php endif; ?>
  </section>
  <section class="card gb-plan">
    <h2>📋 Plan for tomorrow</h2>
    <?php $P = $R['plan'] ?? null; $st = ['question' => 'টাইটেল প্রশ্নের মতো (?)', 'statement' => 'টাইটেল প্রশ্ন ছাড়া', 'short' => 'ছোট টাইটেল (১–৩ শব্দ)', 'longer' => 'একটু লম্বা টাইটেল', 'emoji' => 'টাইটেলে ইমোজি'];
    if ($P): ?>
      <ul>
        <li>✏️ <?= $P['style'] ? e(implode(' · ', array_map(fn ($k) => $st[$k] ?? $k, $P['style']))) : 'টাইটেলের ধরন: এখনো পরিষ্কার না — মিশিয়ে দেবে' ?></li>
        <li>#️⃣ <?= $P['add_tags'] ? 'বেশি দাও: ' . e(implode(' ', $P['add_tags'])) : 'হ্যাশট্যাগ: এখনো যথেষ্ট তথ্য নেই' ?><?= $P['drop_tags'] ? ' · বাদ: ' . e(implode(' ', $P['drop_tags'])) : '' ?></li>
        <li>🕒 <?= $P['hours'] ? 'ভালো সময়: ' . e(implode(', ', array_map(fn ($h) => sprintf('%02d:00', $h), $P['hours']))) : 'সময়: এখনো যথেষ্ট তথ্য নেই' ?> <span class="muted small">(now: <?= e(implode(', ', array_map('bp_12', bp_cfg()['times']))) ?>)</span></li>
        <li>🎬 <?= $P['make'] ? 'পরের ভিডিও বানাও: ' . e(implode(', ', $P['make'])) : 'বিষয়: ভিডিওর নামে বিষয় লিখলে এখানে পরামর্শ আসবে' ?></li>
      </ul>
    <?php else: ?><p class="muted">The plan comes with the first report.</p><?php endif; ?>
    <div class="gb-mode">
      <label><input type="radio" name="mode" value="auto" <?= $c['mode'] === 'auto' ? 'checked' : '' ?>> <b>Apply automatically</b> <small class="muted">— new titles, descriptions and hashtags follow the plan</small></label>
      <label><input type="radio" name="mode" value="suggest" <?= $c['mode'] === 'suggest' ? 'checked' : '' ?>> <b>Only suggest</b> <small class="muted">— you decide</small></label>
      <label class="check"><input type="checkbox" id="gbTimes" <?= $c['times'] ? 'checked' : '' ?>> <span>Also move the posting times (one time a day, slowly)</span></label>
      <label class="small">🧪 Try something new on <input type="number" id="gbExplore" min="0" max="50" value="<?= (int) $c['explore'] ?>" style="width:64px">% of videos <span class="muted">(so it keeps learning)</span></label>
    </div>
    <?php if ($changes): ?><p class="muted small">Last changes: <?= e(implode(' · ', array_map(fn ($x) => date('d M', $x['at']) . ' ' . $x['msg'], array_slice($changes, 0, 3)))) ?></p><?php endif; ?>
  </section>
</div>

<div class="gb-pane" id="t-videos" hidden>
  <section class="card">
    <h2>🎬 Your posts</h2>
    <div class="gb-table"><table>
      <tr><th>Title</th><th>Where</th><th>Views</th><th>Likes</th><th>Comm.</th><th>Posted</th></tr>
      <?php $ps = array_values($posts); usort($ps, fn ($a, $b) => $b['sent'] <=> $a['sent']);
      foreach (array_slice($ps, 0, 150) as $p): ?>
      <tr><td><?= $p['link'] ? '<a href="' . e($p['link']) . '" target="_blank" rel="noopener">' . e($p['title'] ?: '(no title)') . '</a>' : e($p['title'] ?: '(no title)') ?></td>
        <td><?= $SV[$p['svc']] ?? e($p['svc']) ?></td><td><b><?= $nb($p['m']['views'] ?? 0) ?></b></td><td><?= $nb($p['m']['likes'] ?? 0) ?></td><td><?= $nb($p['m']['comments'] ?? 0) ?></td><td class="muted"><?= date('d M g:i A', $p['sent']) ?></td></tr>
      <?php endforeach; if (!$ps): ?><tr><td colspan="6" class="muted">No sent posts yet — press “🔄 Update numbers”.</td></tr><?php endif; ?>
    </table></div>
    <p class="muted small">Numbers Buffer gives: <?= e((string) (setting_get('gb_metric_names') ?? '—')) ?></p>
    <p class="muted small">Last check: <?= e((string) (setting_get('gb_debug') ?? '—')) ?></p>
  </section>
</div>

<div class="gb-pane" id="t-learned" hidden>
  <section class="card"><h2>📆 Learn from</h2>
    <p class="muted small">Older posts on these channels may be a different kind of video (their hashtags would teach the wrong things). Learning starts from: <b><?= gb_since() ? date('d M Y', gb_since()) : 'all posts' ?></b></p>
    <div class="bp-row" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center"><input type="date" id="gbSince" value="<?= gb_since() ? date('Y-m-d', gb_since()) : '' ?>"> <button class="btn btn-ghost btn-sm" id="gbSinceSave" type="button">💾 Save</button> <button class="btn btn-ghost btn-sm" id="gbSinceAll" type="button">Use all posts</button></div>
  </section>
  <?php $bar = function (array $rows, callable $label) { if (!$rows) { echo '<p class="muted small">Not enough videos yet (needs at least 2 for each).</p>'; return; }
    $max = max(array_column($rows, 'avg')) ?: 1; echo '<div class="gb-bars">';
    foreach (array_slice($rows, 0, 10, true) as $k => $x) echo '<div><span>' . e($label($k)) . ' <small class="muted">×' . $x['n'] . '</small></span><i style="width:' . round($x['avg'] / $max * 100) . '%" class="' . ($x['avg'] >= 1 ? 'g' : 'r') . '"></i><b>' . $x['avg'] . '</b></div>';
    echo '</div>'; }; ?>
  <section class="card"><h2>🏆 Best and weakest titles</h2>
    <?php foreach (['top' => '✅', 'low' => '⚠️'] as $k => $ic): foreach ($L[$k] ?? [] as $x): ?><div class="gb-row"><?= $ic ?> <?= e($x['t']) ?> <span class="muted small"><?= $SV[$x['svc']] ?? '' ?> · <?= $nb($x['v']) ?> views · score <?= $x['s'] ?></span></div><?php endforeach; endforeach; ?>
    <?php if (empty($L['top'])): ?><p class="muted">Nothing learned yet.</p><?php endif; ?>
    <p class="muted small">Score 1.0 = a normal video on that platform; 2.0 = twice as good (views + likes, comments, shares).</p>
  </section>
  <section class="card"><h2>✏️ Title style</h2>
    <?php foreach (['question' => 'Question titles (?) vs not', 'short' => 'Short (1–3 words) vs longer', 'emoji' => 'With emoji vs without'] as $k => $lab): $v = $L['style'][$k] ?? null; ?>
      <div class="gb-row"><?= e($lab) ?>: <b><?= $v === null ? '<span class="muted">not enough data</span>' : ($v . '×' . ($v >= 1.2 ? ' ✅ better' : ($v <= 0.8 ? ' ⚠️ worse' : ' ≈ same'))) ?></b></div>
    <?php endforeach; ?>
  </section>
  <section class="card"><h2>🕒 Posting time (Bangladesh)</h2><?php $bar($L['hours'] ?? [], fn ($h) => sprintf('%02d:00', $h)); ?>
    <button class="btn btn-ghost btn-sm" data-do="times" type="button">Move one posting time now</button></section>
  <section class="card"><h2>#️⃣ Hashtags</h2><?php $bar($L['tags'] ?? [], fn ($k) => $k); ?></section>
  <section class="card"><h2>🔤 Title words</h2><?php $bar($L['words'] ?? [], fn ($k) => $k); ?></section>
  <section class="card"><h2>🎬 Topics (from your file names)</h2><?php $bar($L['topics'] ?? [], fn ($k) => $k); ?></section>
  <section class="card"><h2>🗣 What viewers write (YouTube comments, 3 days)</h2>
    <?php $cw = gb_comment_words(); echo $cw ? '<p>' . implode(' · ', array_map(fn ($w, $n) => e($w) . ' <small class="muted">' . $n . '</small>', array_keys($cw), $cw)) . '</p>' : '<p class="muted small">Turn on comment replies (Comments tab) — the brain reads the comments too.</p>'; ?>
  </section>
</div>

<div class="gb-pane" id="t-comments" hidden>
  <section class="card">
    <h2>💬 YouTube comment replies <span class="muted small">today: <?= $repToday ?> / <?= (int) $c['rep_day'] ?></span></h2>
    <p class="muted small">Buffer cannot answer comments, so this uses your YouTube connection (YouTube Manager). Facebook / Instagram comments: answer them in Buffer → Community.</p>
    <label class="check"><input type="checkbox" id="rOn" <?= $c['rep_on'] ? 'checked' : '' ?>> <span><b>Reply to new comments</b></span></label>
    <label class="field"><span>Channel</span><select id="rStream"><option value="0">— choose —</option>
      <?php foreach ($streams as $s): ?><option value="<?= $s['id'] ?>" <?= $c['rep_stream'] === $s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select>
      <?php if (!$streams): ?><small class="muted">No YouTube channel connected — YouTube Manager → Channels → Connect YouTube.</small><?php endif; ?></label>
    <div class="gb-row2">
      <label class="field"><span>Wait (minutes) from</span><input type="number" id="rMin" min="5" value="<?= (int) $c['rep_min'] ?>"></label>
      <label class="field"><span>to</span><input type="number" id="rMax" min="5" value="<?= (int) $c['rep_max'] ?>"></label>
      <label class="field"><span>Max per day</span><input type="number" id="rDay" min="1" max="150" value="<?= (int) $c['rep_day'] ?>"></label>
    </div>
    <label class="check"><input type="checkbox" id="rAi" <?= $c['rep_ai'] ? 'checked' : '' ?>> <span>🤖 The AI writes each reply in the viewer's language <small class="muted"><?= ai_ready() ? '✓ AI key saved' : '✗ no AI key — your lines below are used' ?></small></span></label>
    <label class="field"><span>My reply lines (one per line — used when there is no AI)</span><textarea id="rLines" rows="5"><?= e($c['rep_lines']) ?></textarea></label>
    <button class="btn btn-green" id="rSave" type="button">💾 Save</button> <button class="btn btn-ghost btn-sm" data-do="replies" type="button">🔄 Check comments now</button>
    <p class="muted small">Only new comments (not older than 2 days) get a reply, one reply per comment; links, spam and rude comments are skipped. Each reply uses 50 of YouTube's 10,000 daily units.</p>
  </section>
  <section class="card"><h2>📜 Replies</h2>
    <?php $n = 0; foreach ($Q as $q): if (++$n > 60) break; ?>
      <div class="gb-c"><div><b><?= e($q['author']) ?>:</b> <?= e(mb_substr($q['text'], 0, 160)) ?></div>
        <div class="gb-r <?= $q['st'] ?>"><?= $q['st'] === 'done' ? '↳ ' . e($q['reply']) . ' <small class="muted">' . date('d M g:i A', $q['done']) . '</small>'
          : ($q['st'] === 'wait' ? '⏳ replies at ' . date('H:i', $q['due']) : ($q['st'] === 'skip' ? '⏭ skipped (' . e($q['why'] ?? '') . ')' : '⚠️ ' . e($q['why'] ?? 'failed'))) ?></div></div>
    <?php endforeach; if (!$Q): ?><p class="muted">No replies yet.</p><?php endif; ?>
  </section>
</div>

<style>
.gb-bar{display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap}
.gb-tabs{display:flex;gap:6px;margin:10px 0;flex-wrap:wrap}.gb-tabs button{padding:8px 14px;border-radius:10px;border:1px solid #2a3a6a;background:transparent;color:inherit;font-weight:700;cursor:pointer}
.gb-tabs button.on{background:#2563eb;border-color:#2563eb}
.gb-stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px;margin-bottom:14px}
.gb-stats div{background:rgba(255,255,255,.05);border:1px solid #2a3a6a;border-radius:12px;padding:12px}.gb-stats small{display:block;opacity:.7}.gb-stats b{font-size:22px}
.gb-stats i{font-style:normal;font-size:13px}.gb-stats i.up{color:#22c55e}.gb-stats i.dn{color:#f87171}
.gb-report{line-height:1.8;font-size:15px;white-space:normal}
.gb-plan{border:2px solid #2563eb}.gb-plan ul{padding-left:4px;list-style:none;line-height:2}
.gb-mode{display:flex;flex-direction:column;gap:8px;margin-top:10px;border-top:1px solid #2a3a6a;padding-top:10px}
.gb-table{overflow-x:auto}.gb-table table{width:100%;border-collapse:collapse;font-size:13px}.gb-table td,.gb-table th{padding:6px;border-bottom:1px solid #2a3a6a;text-align:left}
.gb-bars{display:flex;flex-direction:column;gap:6px}.gb-bars div{display:grid;grid-template-columns:140px 1fr 44px;gap:8px;align-items:center;font-size:13px}
.gb-bars i{height:10px;border-radius:6px;display:block}.gb-bars i.g{background:#22c55e}.gb-bars i.r{background:#f87171}
.gb-row{padding:5px 0;border-bottom:1px solid rgba(255,255,255,.06)}
.gb-row2{display:grid;grid-template-columns:repeat(3,1fr);gap:8px}@media(max-width:600px){.gb-row2{grid-template-columns:1fr 1fr}}
.gb-c{padding:8px 0;border-bottom:1px solid rgba(255,255,255,.06);font-size:13px}.gb-r{padding-left:14px;margin-top:3px}.gb-r.done{color:#60a5fa}.gb-r.fail{color:#f87171}.gb-r.skip,.gb-r.wait{opacity:.7}
</style>
<script>
(() => {
  const csrf = <?= json_encode(csrf_token()) ?>, $ = (id) => document.getElementById(id);
  const post = async (d) => { const f = new FormData(); f.append('csrf', csrf); Object.entries(d).forEach(([k, v]) => f.append(k, v));
    const r = await fetch('gbrain.php', { method: 'POST', body: f, credentials: 'same-origin' }); return r.json().catch(() => ({ error: 'The website did not answer (' + r.status + ')' })); };
  const tab = (t) => { document.querySelectorAll('.gb-tabs button').forEach((b) => b.classList.toggle('on', b.dataset.t === t)); document.querySelectorAll('.gb-pane').forEach((p) => { p.hidden = p.id !== 't-' + t; }); try { localStorage.setItem('gb_tab', t); } catch (e) {} };
  document.querySelectorAll('.gb-tabs button').forEach((b) => b.addEventListener('click', () => tab(b.dataset.t)));
  try { const t = localStorage.getItem('gb_tab'); if (t && $('t-' + t)) tab(t); } catch (e) {}
  document.querySelectorAll('[data-do]').forEach((b) => b.addEventListener('click', async () => {
    const o = b.textContent; b.disabled = true; b.textContent = '⏳ …';
    const j = await post({ do: b.dataset.do }); b.disabled = false; b.textContent = o;
    if (j.error) return alert(j.error); if (j.msg) alert(j.msg); location.reload();
  }));
  const saveMode = async () => { const j = await post({ do: 'cfg', mode: document.querySelector('input[name=mode]:checked').value, times: $('gbTimes').checked ? 1 : '', explore: $('gbExplore').value }); if (j.error) alert(j.error); };
  document.querySelectorAll('input[name=mode]').forEach((r) => r.addEventListener('change', saveMode)); $('gbTimes').addEventListener('change', saveMode); $('gbExplore').addEventListener('change', saveMode);
  const since = async (v) => { const j = await post({ do: 'cfg', since: v }); if (j.error) return alert(j.error); await post({ do: 'pull' }); location.reload(); };
  $('gbSinceSave').addEventListener('click', () => { if (!$('gbSince').value) return alert('Choose a date.'); since($('gbSince').value); });
  $('gbSinceAll').addEventListener('click', () => since('all'));
  $('rSave').addEventListener('click', async () => {
    if ($('rOn').checked && $('rStream').value === '0') return alert('Choose the YouTube channel first.');
    const j = await post({ do: 'cfg', rep_on: $('rOn').checked ? 1 : '', rep_stream: $('rStream').value, rep_min: $('rMin').value, rep_max: $('rMax').value, rep_day: $('rDay').value, rep_ai: $('rAi').checked ? 1 : '', rep_lines: $('rLines').value });
    if (j.error) return alert(j.error); $('rSave').textContent = '✓ Saved'; setTimeout(() => { $('rSave').textContent = '💾 Save'; }, 1500);
  });
})();
</script>
<?php page_end();
