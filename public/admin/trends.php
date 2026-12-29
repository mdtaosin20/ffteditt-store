<?php
// 📈 Trend Watch: what your app found going viral on YouTube (titles, hashtags, patterns per country) + the key the app needs.
require __DIR__ . '/../_boot.php';
$admin = require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    header('Content-Type: application/json; charset=utf-8');
    $do = (string) ($_POST['do'] ?? '');
    if ($do === 'key') { echo json_encode(['key' => tr_key(!empty($_POST['new']))]); exit; }
    http_response_code(400); echo json_encode(['error' => 'unknown']); exit;
}

$L = tr_load(); $C = tr_fresh(30); $runs = $L['runs'];
$cc = strtoupper((string) ($_GET['c'] ?? '')); if (!isset($C[$cc])) $cc = (string) (array_key_first($C) ?? '');
$flag = fn (string $c) => mb_chr(0x1F1E6 + ord($c[0]) - 65) . mb_chr(0x1F1E6 + ord($c[1]) - 65);
$ago = function (int $ts): string { $m = (int) round((time() - $ts) / 60); return $m < 1 ? 'এইমাত্র' : ($m < 60 ? $m . ' মিনিট আগে' : ($m < 2880 ? round($m / 60) . ' ঘণ্টা আগে' : round($m / 1440) . ' দিন আগে')); };
$api = 'https://' . ($_SERVER['HTTP_HOST'] ?? 'ffteditt.store') . '/api/trends.php';
page_start('Trend Watch', 'trends', $admin);
?>
<style>
.tw-grid{display:grid;gap:14px}
.tw-row{display:flex;gap:8px;align-items:center;flex-wrap:wrap}
.tw-row .input{flex:1;min-width:0}
.tw-tabs{display:flex;gap:6px;flex-wrap:wrap;margin:2px 0 10px}
.tw-tabs a{display:inline-flex;gap:6px;align-items:center;padding:7px 11px;border-radius:10px;background:#111a2e;border:1px solid #1f2a44;color:#cbd5e1;text-decoration:none;font-weight:700;font-size:13px}
.tw-tabs a.on{background:#1d4ed8;border-color:#3b82f6;color:#fff}
.tw-tabs small{font-weight:500;opacity:.75}
.tw-tags{display:flex;flex-wrap:wrap;gap:6px}
.tw-tag{background:#0f2a1d;color:#86efac;border:1px solid #14532d;border-radius:999px;padding:3px 10px;font-size:13px;font-weight:700}
.tw-tag i{font-style:normal;opacity:.7;font-weight:500;margin-left:4px}
.tw-pat{padding:8px 0;border-bottom:1px solid #1f2a44}.tw-pat:last-child{border:0}
.tw-pat b{color:#fde68a}.tw-pat small{display:block;color:#94a3b8;margin-top:2px}
.tw-vid{display:grid;grid-template-columns:1fr auto;gap:4px 10px;padding:10px 0;border-bottom:1px solid #1f2a44}.tw-vid:last-child{border:0}
.tw-vid a{color:#e2e8f0;font-weight:700;text-decoration:none}.tw-vid a:hover{text-decoration:underline}
.tw-vid .m{grid-column:1/-1;font-size:12.5px;color:#94a3b8;display:flex;gap:10px;flex-wrap:wrap}
.tw-x{align-self:start;background:rgba(234,179,8,.16);color:#fde047;border-radius:8px;padding:2px 8px;font-weight:800;font-size:12.5px;white-space:nowrap}
.tw-stats{display:flex;gap:10px;flex-wrap:wrap}
.tw-stat{background:#0b1324;border:1px solid #1f2a44;border-radius:12px;padding:8px 12px;min-width:110px}
.tw-stat b{display:block;font-size:18px}.tw-stat small{color:#94a3b8}
.tw-two{display:grid;gap:14px;grid-template-columns:1fr 1fr}@media (max-width:900px){.tw-two{grid-template-columns:1fr}}
</style>

<div class="page-head"><div>
  <h1>📈 Trend Watch</h1>
  <p class="muted">আপনার অ্যাপ দিনে ২ বার YouTube থেকে দেখে আনে কোন Shorts ভাইরাল হচ্ছে: টাইটেল, হ্যাশট্যাগ, টাইটেলের ধরন, দেশ ধরে। আপনার <b>এজেন্ট</b> আর <b>টাইটেল লেখার AI</b> এটা পড়ে — ধরন শেখে, কারো টাইটেল নকল করে না। আপনার চ্যানেলের নিজের সংখ্যার সাথে না মিললে নিজের সংখ্যাই জেতে।</p>
</div></div>

<div class="tw-grid">
<section class="card">
  <h3>🔌 অ্যাপের সংযোগ</h3>
  <p class="muted small">অ্যাপের সেটিংসে এই ঠিকানা আর কী বসান। কী কখনো চ্যাটে বা স্ক্রিনশটে দেবেন না।</p>
  <label class="small muted">ঠিকানা</label>
  <div class="tw-row"><input class="input" id="twUrl" readonly value="<?= e($api) ?>"><button class="btn btn-ghost btn-sm" type="button" data-copy="twUrl">📋 Copy</button></div>
  <label class="small muted" style="margin-top:8px;display:block">কী (X-Trend-Key)</label>
  <div class="tw-row"><input class="input" id="twKey" type="password" readonly value=""><button class="btn btn-ghost btn-sm" type="button" id="twShow">👁 Show</button><button class="btn btn-blue btn-sm" type="button" id="twCopy">📋 Copy</button></div>
  <p class="small"><button class="btn btn-ghost btn-sm" type="button" id="twNew">↻ New key</button> <small class="muted">(পুরনো কী আর কাজ করবে না)</small></p>
  <?php $ping = (int) (setting_get('trend_ping') ?? 0); if ($ping): ?><p class="small" style="color:#86efac">🔌 অ্যাপ যুক্ত আছে — শেষ Test connection: <b><?= e(date('g:i A', $ping)) ?></b> (<?= e($ago($ping)) ?>)</p><?php endif; ?>
  <p class="small"><?php if ($runs): $r = $runs[0]; ?>✅ শেষ রিপোর্ট: <b><?= e(date('g:i A', $r['at'])) ?></b> (<?= e($ago($r['at'])) ?>) · <?= e(implode(', ', $r['countries'])) ?> · <?= (int) $r['videos'] ?>টা ভিডিও
    <?php else: ?>⏳ এখনো কোনো রিপোর্ট আসেনি। অ্যাপ থেকে প্রথম রিপোর্ট পাঠালে এখানে দেখাবে।<?php endif; ?></p>
</section>

<?php if ($C): $c = $C[$cc]; ?>
<section class="card">
  <div class="tw-tabs"><?php foreach ($C as $k => $x): ?><a href="?c=<?= e($k) ?>" class="<?= $k === $cc ? 'on' : '' ?>"><?= $flag($k) ?> <?= e($k) ?> <small><?= e($ago($x['at'])) ?></small></a><?php endforeach; ?></div>
  <div class="tw-stats">
    <div class="tw-stat"><b><?= count($c['videos']) ?></b><small>ভিডিও</small></div>
    <div class="tw-stat"><b><?= e((string) $c['avg_title_len']) ?></b><small>গড় টাইটেল (অক্ষর)</small></div>
    <div class="tw-stat"><b><?= round($c['emoji_share'] * 100) ?>%</b><small>টাইটেলে ইমোজি</small></div>
    <div class="tw-stat"><b><?= count(array_filter($c['videos'], fn ($v) => $v['outlier'] >= 5)) ?></b><small>ছোট চ্যানেলের হিট</small></div>
  </div>
</section>

<div class="tw-two">
<section class="card">
  <h3>#️⃣ সবচেয়ে বেশি হ্যাশট্যাগ</h3>
  <div class="tw-tags"><?php foreach (array_slice($c['top_hashtags'], 0, 20) as [$t, $n]): ?><span class="tw-tag"><?= e($t) ?><i><?= (int) $n ?></i></span><?php endforeach; ?></div>
</section>
<section class="card">
  <h3>🧩 টাইটেলের ধরন</h3>
  <?php foreach ($c['title_patterns'] as $p): ?><div class="tw-pat"><b><?= e($p['pattern']) ?></b> <span class="muted">×<?= (int) $p['count'] ?></span><?php if ($p['example'] !== ''): ?><small>যেমন: <?= e($p['example']) ?></small><?php endif; ?></div><?php endforeach; ?>
  <?php if (!$c['title_patterns']): ?><p class="muted small">এই দেশের রিপোর্টে ধরন নেই।</p><?php endif; ?>
</section>
</div>

<?php $d = $c['desc'] ?? tr_desc_stats($c, []); $pc = fn ($x) => round($x * 100) . '%'; ?>
<section class="card">
  <h3>📝 টাইটেলের হ্যাশট্যাগ আর ডেসক্রিপশন</h3>
  <div class="tw-stats">
    <div class="tw-stat"><b><?= $pc($d['title_tag_share']) ?></b><small>টাইটেলে হ্যাশট্যাগ আছে</small></div>
    <div class="tw-stat"><b><?= e((string) $d['avg_title_tags']) ?></b><small>টাইটেলে গড় হ্যাশট্যাগ</small></div>
    <?php if ($d['known']): ?>
    <div class="tw-stat"><b><?= e((string) $d['avg_desc_tags']) ?></b><small>ডেসক্রিপশনে গড় হ্যাশট্যাগ</small></div>
    <div class="tw-stat"><b><?= (int) $d['avg_len'] ?></b><small>গড় ডেসক্রিপশন (অক্ষর)</small></div>
    <div class="tw-stat"><b><?= $pc($d['empty_share']) ?></b><small>খালি ডেসক্রিপশন</small></div>
    <div class="tw-stat"><b><?= $pc($d['cta_share']) ?></b><small>like / comment / subscribe বলে</small></div>
    <?php endif; ?>
  </div>
  <?php if (!$d['known']): ?><p class="muted small" style="margin-top:10px">📭 অ্যাপ এখনো ডেসক্রিপশন পাঠাচ্ছে না — অ্যাপ আপডেট হলে এখানে ডেসক্রিপশনের হিসাবও আসবে।</p>
  <?php else: ?>
    <?php if ($d['top_tags']): ?><p class="small muted" style="margin:12px 0 6px">ডেসক্রিপশনে সবচেয়ে বেশি হ্যাশট্যাগ</p><div class="tw-tags"><?php foreach ($d['top_tags'] as [$t, $n]): ?><span class="tw-tag"><?= e($t) ?><i><?= (int) $n ?></i></span><?php endforeach; ?></div><?php endif; ?>
    <?php if ($d['first_lines']): ?><p class="small muted" style="margin:12px 0 4px">ডেসক্রিপশনের প্রথম লাইন যেমন হয়</p><?php foreach ($d['first_lines'] as $fl): ?><div class="tw-pat"><small style="color:#cbd5e1;margin:0">“<?= e($fl) ?>”</small></div><?php endforeach; ?><?php endif; ?>
  <?php endif; ?>
</section>

<section class="card">
  <h3>🔥 সবচেয়ে দ্রুত বাড়ছে <small class="muted">(ঘণ্টায় ভিউ ধরে · হলুদ = চ্যানেলের সাবস্ক্রাইবারের তুলনায় কতগুণ ভিউ)</small></h3>
  <?php foreach (array_slice($c['videos'], 0, 25) as $v): ?>
  <div class="tw-vid">
    <?php if ($v['id'] !== ''): ?><a href="https://www.youtube.com/shorts/<?= e($v['id']) ?>" target="_blank" rel="noopener noreferrer"><?= e($v['title']) ?></a><?php else: ?><b><?= e($v['title']) ?></b><?php endif; ?>
    <?= $v['outlier'] >= 2 ? '<span class="tw-x">×' . e((string) ($v['outlier'] >= 10 ? round($v['outlier']) : $v['outlier'])) . '</span>' : '<span></span>' ?>
    <div class="m"><span>👁 <?= e(tr_k($v['views'])) ?></span><span>⚡ <?= e(tr_k($v['views_per_hour'])) ?>/ঘণ্টা</span><span>🕒 <?= (int) $v['hours_old'] ?> ঘণ্টা</span><span>📺 <?= e($v['channel']) ?> (<?= e(tr_k($v['channel_subs'])) ?>)</span><?php if ($v['hashtags']): ?><span><?= e(implode(' ', array_slice($v['hashtags'], 0, 4))) ?></span><?php endif; ?></div>
    <?php if ($v['desc_start'] !== ''): ?><div class="m" style="color:#7c8aa5">📝 <?= e(mb_substr($v['desc_start'], 0, 140)) . (mb_strlen($v['desc_start']) > 140 ? '…' : '') ?></div><?php endif; ?>
  </div>
  <?php endforeach; ?>
</section>
<?php else: ?>
<section class="card"><p class="muted">এখনো কোনো দেশের রিপোর্ট নেই। অ্যাপ রিপোর্ট পাঠালে এখানে দেশ ধরে দেখাবে।</p></section>
<?php endif; ?>
</div>

<script>
(() => {
  const csrf = <?= json_encode(csrf_token()) ?>, $ = (id) => document.getElementById(id), k = $('twKey');
  const post = async (d) => { const f = new FormData(); f.append('csrf', csrf); Object.entries(d).forEach(([a, b]) => f.append(a, b)); const r = await fetch('trends.php', { method: 'POST', body: f, credentials: 'same-origin' }); return r.json().catch(() => ({})); };
  const getKey = async (fresh) => { const r = await post({ do: 'key', new: fresh ? '1' : '' }); if (r.key) k.value = r.key; return r.key; };
  $('twShow').addEventListener('click', async () => { if (!k.value) await getKey(false); k.type = k.type === 'password' ? 'text' : 'password'; });
  $('twCopy').addEventListener('click', async () => { const v = k.value || await getKey(false); try { await navigator.clipboard.writeText(v); $('twCopy').textContent = '✅ Copied'; } catch (e) { k.type = 'text'; k.select(); } });
  $('twNew').addEventListener('click', async () => { if (!confirm('নতুন কী বানাবেন? অ্যাপে তখন নতুনটা বসাতে হবে।')) return; await getKey(true); k.type = 'text'; });
  document.querySelectorAll('[data-copy]').forEach((b) => b.addEventListener('click', async () => { const i = $(b.dataset.copy); try { await navigator.clipboard.writeText(i.value); b.textContent = '✅'; } catch (e) { i.select(); } }));
})();
</script>
<?php page_end();
