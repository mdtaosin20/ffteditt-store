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
    elseif ($do === 'pull') { $z = zs_pull(); $r = bp_key() !== '' ? gb_pull(true) : ['n' => 0]; if (isset($r['error']) && !$z) $out = ['error' => $r['error']]; else { gb_learn(); zs_snap(); $out['msg'] = '✓ ' . ($r['n'] ?? 0) . ' Buffer posts' . ($z ? ' · ' . implode(' · ', $z) : ''); } }
    elseif ($do === 'report') { if (time() - (int) (setting_get('gb_pulled') ?? 0) > 600) gb_pull(); gb_report(); }
    elseif ($do === 'times') { $m = gb_apply_times(gb_load('learn')); $out['msg'] = $m ?: 'No better time yet (needs more videos at different times).'; }
    elseif ($do === 'st_cfg') { st_cfg_save($_POST); }
    elseif ($do === 'st_now') { $d = st_run(true); $L0 = st_state()['log']; $out['msg'] = $d ? '⏰ ' . (end($L0)['msg'] ?? 'changed') : '⏰ এখন বদলানোর মতো কিছু নেই (পরীক্ষা চলছে বা আরও ভিডিও দরকার)।'; }
    elseif ($do === 'nv_cfg') { setting_set('nv_cfg', json_encode(['on' => !empty($_POST['on']) && $_POST['on'] !== '0'])); }
    elseif ($do === 'nv_now') { $M = nv_send('owner'); $out['msg'] = '📲 পাঠানো হয়েছে: ' . $M['title']; }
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
.gb-filter{display:flex;gap:6px;flex-wrap:wrap;align-items:center;margin-bottom:10px}.gb-filter a{padding:6px 12px;border-radius:10px;border:1px solid #2a3a6a;color:inherit;text-decoration:none;font-weight:700;font-size:13px}
.gb-filter a.on{background:#2563eb;border-color:#2563eb}.gb-filter select{background:#0f1530;color:#fff;border:1px solid #33406a;border-radius:10px;padding:6px 8px}
.gb-kpi{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px;margin-bottom:14px}@media(max-width:700px){.gb-kpi{grid-template-columns:repeat(2,minmax(0,1fr))}}
.gb-kpi button{background:rgba(255,255,255,.04);border:1px solid #2a3a6a;border-top:3px solid transparent;border-radius:12px;padding:12px;display:flex;flex-direction:column;gap:2px;text-align:left;color:inherit;font:inherit;cursor:pointer}
.gb-kpi button.on{background:rgba(59,130,246,.14);border-top-color:#3b82f6}.gb-kpi small{opacity:.75}.gb-kpi b{font-size:22px}
.gb-perf-k{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px;margin:6px 0 12px}@media(max-width:700px){.gb-perf-k{grid-template-columns:repeat(2,minmax(0,1fr))}}
.gb-perf-k>div{background:rgba(255,255,255,.04);border:1px solid #2a3a6a;border-radius:12px;padding:10px 12px;display:flex;flex-direction:column;gap:2px}.gb-perf-k small{opacity:.75}.gb-perf-k b{font-size:22px}
.gb-tbl{overflow-x:auto}.gb-tbl table{width:100%;border-collapse:collapse;font-size:13px}.gb-tbl th{text-align:left;font-weight:600;opacity:.7;padding:6px;border-bottom:1px solid #2a3a6a}.gb-tbl td{padding:8px 5px;border-bottom:1px solid #1e2a4f;vertical-align:top}.gb-tbl td:not(:first-child){white-space:nowrap}.gb-tbl small{display:block;font-size:11px}
.gb-fold>summary{cursor:pointer;font-weight:600;list-style:none;display:flex;align-items:center;gap:6px}.gb-fold>summary::-webkit-details-marker{display:none}
.gb-fold>summary:after{content:'▾';margin-left:auto;opacity:.6;transition:transform .2s}.gb-fold[open]>summary:after{transform:rotate(180deg)}
details.card.gb-fold{padding:14px 16px}details.card.gb-fold[open]>summary{margin-bottom:10px}.gb-perf .gb-fold,.gb-note{margin-top:8px;font-size:14px}.gb-note>summary{font-weight:500;opacity:.8;font-size:13px}
.gb-fold .gb-two{display:grid;grid-template-columns:1fr 1fr;gap:16px}@media(max-width:700px){.gb-fold .gb-two{grid-template-columns:1fr}}
.gb-les{border-left:3px solid #7c3aed}.gb-les-t{font-size:14px;line-height:1.7}
.gb-vl{display:flex;flex-direction:column;gap:8px}.gb-vi{display:flex;gap:10px;align-items:center;text-align:left;background:#0d1530;border:1px solid #1e2a4f;border-radius:12px;padding:8px;color:inherit;cursor:pointer;width:100%;font:inherit}.gb-vi:hover{border-color:#7c3aed}
.gb-vt{width:44px;height:64px;border-radius:7px;object-fit:cover;flex:none;background:#1e293b}.gb-noimg{display:flex;align-items:center;justify-content:center;font-size:20px}
.gb-vn{flex:1;min-width:0}.gb-vn b{display:block;font-size:14px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.gb-vn small{opacity:.7;font-size:12px}.gb-vv{text-align:right;flex:none}.gb-vv b{display:block;font-size:15px}.gb-vv small{font-size:12px}
.gb-mid{color:#fbbf24}
.gb-vd{position:fixed;inset:0;background:#000b;z-index:1000;display:flex;justify-content:center;align-items:flex-start;overflow:auto;padding:14px}.gb-vd[hidden]{display:none}
.gb-vd-in{background:#111a3a;border:1px solid #2a3a6a;border-radius:16px;padding:14px;max-width:560px;width:100%;position:relative;margin:auto 0}
.gb-vx{position:absolute;top:8px;right:8px;background:#16203f;border:1px solid #2a3a6a;color:#fff;border-radius:8px;width:34px;height:34px;cursor:pointer}
.gb-vh{display:flex;gap:12px;align-items:center;padding-right:30px}.gb-vh h3{margin:4px 0 2px;font-size:17px}.gb-vbig{width:78px;height:118px;border-radius:10px;object-fit:cover;flex:none;background:#1e293b}
.gb-pl{font-size:11px;border-radius:6px;padding:2px 7px;color:#fff;background:#334155}.gb-pl-youtube{background:#ef4444}.gb-pl-facebook{background:#2563eb}.gb-pl-instagram{background:#c026d3}
.gb-desc{font-size:13px;line-height:1.55;background:#0d1530;border-radius:10px;padding:9px;margin-top:10px;word-break:break-word}
.gb-g6{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:7px;margin-top:10px}.gb-g6>div{background:#0d1530;border:1px solid #1e2a4f;border-radius:10px;padding:8px}.gb-g6 small{display:block;font-size:11px;opacity:.75}.gb-g6 b{font-size:19px}
.gb-st{font-weight:700;font-size:14px;margin:14px 0 4px}.gb-svg{width:100%;height:auto;display:block;background:#0d1530;border-radius:10px}
.gb-fr{display:grid;grid-template-columns:repeat(8,1fr);gap:4px;margin-top:8px}.gb-fr div{position:relative}.gb-fr img{width:100%;aspect-ratio:9/16;object-fit:cover;border-radius:5px;display:block}.gb-fr .bad img{outline:2px solid #f87171}.gb-fr span{position:absolute;bottom:2px;left:3px;font-size:9px;text-shadow:0 0 3px #000}
.gb-ai{margin-top:12px;background:#1a1440;border:1px solid #7c3aed;border-radius:10px;padding:10px;font-size:13px;line-height:1.6}
.gb-live{border-left:3px solid #f59e0b}.gb-live-h{display:flex;justify-content:space-between;align-items:flex-end;gap:10px;flex-wrap:wrap}.gb-live-h small{display:block;opacity:.8}.gb-live-h b{font-size:28px;color:#fbbf24}
.gb-live-by{display:flex;flex-wrap:wrap;gap:8px;margin-top:8px}.gb-live-by span{background:rgba(255,255,255,.05);border:1px solid #2a3a6a;border-radius:8px;padding:4px 9px;font-size:13px}.gb-live-by b{color:#4ade80}
.gb-raw summary{cursor:pointer}.gb-raw table{width:100%;border-collapse:collapse;margin-top:8px}.gb-raw td,.gb-raw th{padding:5px 6px;border-bottom:1px solid #22305a;text-align:left}
.gb-studio .gb-kpi{margin-bottom:12px}.gb-tot{font-size:13px;opacity:.8;margin-bottom:4px}
.gb-up{color:#22c55e;font-weight:800;font-size:13px}.gb-dn{color:#f87171;font-weight:800;font-size:13px}.gb-ch0{opacity:.7;font-size:13px}
.gb-news p{font-size:15px;line-height:1.8;margin:4px 0 8px}.gb-verdict{padding:9px 12px;border-radius:10px;font-weight:700}.gb-verdict.up{background:rgba(34,197,94,.14);color:#86efac}.gb-verdict.dn{background:rgba(248,113,113,.14);color:#fca5a5}.gb-verdict.flat{background:rgba(148,163,184,.12)}
.gb-legend{display:flex;flex-wrap:wrap;gap:12px;font-size:13px;margin-bottom:6px}.gb-legend span{display:flex;align-items:center;gap:6px}.gb-legend i{width:18px;display:inline-block}
.gb-chart{position:relative;height:260px}.gb-chart.sm{height:200px}
.gb-two{display:grid;grid-template-columns:1fr 1fr;gap:12px}@media(max-width:700px){.gb-two{grid-template-columns:1fr}}
.gb-best{padding-left:20px;margin:0;display:flex;flex-direction:column;gap:6px}.gb-best li span{display:inline}.gb-best li{font-size:14px}.gb-best li b{float:right}
.gb-warn{border-color:#f59e0b}
#t-over{--c0:#3b82f6;--c1:#f97316;--c2:#10b981;--c3:#eab308;--c4:#ec4899;--c5:#8b5cf6}
.gb-c{padding:8px 0;border-bottom:1px solid rgba(255,255,255,.06);font-size:13px}.gb-r{padding-left:14px;margin-top:3px}.gb-r.done{color:#60a5fa}.gb-r.fail{color:#f87171}.gb-r.skip,.gb-r.wait{opacity:.7}
</style>
<?php register_shutdown_function(function () { $x = error_get_last(); if ($x && in_array($x['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) echo '<div class="card gb-warn" style="border:2px solid #f87171">⚠️ পেজের এই অংশে সমস্যা হয়েছে (স্ক্রিনশট দাও): ' . htmlspecialchars($x['message'] . ' · line ' . $x['line']) . '</div>'; }); ?>
<div class="page-head"><div>
  <h1>🧠 Growth Brain</h1>
  <p class="muted">তোমার সব চ্যানেলের হিসাব এক জায়গায় — YouTube (Zernio থেকে আসল হিসাব) + Facebook ও Instagram (Buffer থেকে)। প্রতি ঘণ্টায় নতুন সংখ্যা আসে, প্রতি রাতে রিপোর্ট আর কালকের প্ল্যান — যা <a href="bpost.php">📤 Auto Upload</a> মেনে চলে।</p>
</div></div>

<?php if (bp_key() === '' && zn_key() === ''): ?><div class="card" style="border-color:#f59e0b">⚠️ First save your Buffer key in <a href="bpost.php">📤 Auto Upload</a>.</div><?php endif; ?>

<section class="card gb-bar">
  <span class="muted small">Numbers updated: <b><?= $pulled ? date('d M g:i A', $pulled) : 'never' ?></b> · <?= count($posts) ?> posts</span>
  <span><button class="btn btn-ghost btn-sm" data-do="pull" type="button">🔄 Update numbers</button> <button class="btn btn-blue btn-sm" data-do="report" type="button">📝 Make today's report</button></span>
</section>

<div class="gb-tabs"><button class="on" data-t="over" type="button">📈 সব হিসাব</button><button data-t="today" type="button">📝 রিপোর্ট ও প্ল্যান</button><button data-t="videos" type="button">🎬 ভিডিও</button><button data-t="learned" type="button">🧠 যা শিখেছে</button><button data-t="comments" type="button">💬 কমেন্ট</button></div>

<?php
$pd = (int) ($_GET['p'] ?? 7); $only = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($_GET['ch'] ?? 'all')) ?: 'all';
$V = zs_view($pd, $only); $pd = $V['days']; $PV = zs_posts_view($pd, $only);
$bn = fn ($s) => strtr((string) $s, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']);
$chip = function ($c) { if ($c === null) return '<span class="gb-ch0">— আগের হিসাব নেই</span>'; return $c > 0 ? '<span class="gb-up">↑ ' . $c . '%</span>' : ($c < 0 ? '<span class="gb-dn">↓ ' . abs($c) . '%</span>' : '<span class="gb-ch0">→ একই</span>'); };
$hr = fn ($h) => date('g:i A', mktime((int) $h, 0, 0));
$verdict = $V['chg']['views'];
$fastest = null; $fv = -1; foreach ($V['series'] as $s) { $t = zs_trend($s['values']); $sum = array_sum(array_filter($s['values'])); if ($t > 0 && $sum > $fv) { $fv = $sum; $fastest = $s['name']; } }
?>
<?php try { ?>
<div class="gb-pane" id="t-over">
  <div class="gb-filter">
    <?php foreach ([7 => '৭ দিন', 30 => '৩০ দিন', 90 => '৯০ দিন'] as $d => $t): ?><a class="<?= $pd === $d ? 'on' : '' ?>" href="?p=<?= $d ?>&ch=<?= e($only) ?>"><?= $t ?></a><?php endforeach; ?>
    <select onchange="location.href='?p=<?= $pd ?>&ch='+this.value"><option value="all">সব চ্যানেল</option><?php foreach ($V['channels'] as $ch): ?><option value="<?= e($ch['id']) ?>" <?= $only === $ch['id'] ? 'selected' : '' ?>>▶️ <?= e($ch['name']) ?></option><?php endforeach; ?><option value="social" <?= $only === 'social' ? 'selected' : '' ?>>📘📸 Facebook + Instagram</option></select>
  </div>
  <?php foreach ($V['series'] as $s) if ($s['err'] !== ''): ?><div class="card gb-warn">⚠️ <b><?= e($s['name']) ?>:</b> <?= e($s['err']) ?><?= $s['reauth'] ? ' — <a href="' . e($s['reauth']) . '" target="_blank" rel="noopener">এখানে চেপে Allow দাও ↗</a>' : '' ?></div><?php endif; ?>
  <?php if (!$V['channels'] && !gb_load('posts')): ?><div class="card">📭 এখনো কোনো হিসাব নেই — উপরে <b>🔄 Update numbers</b> চাপো।</div><?php endif; ?>

  <section class="card gb-perf">
    <h2>📊 এখনকার হিসাব <span class="muted small">(শেষ <?= $bn($pd) ?> দিনে পোস্ট হওয়া ভিডিও · Zernio আর Buffer-এর মতো)</span></h2>
    <div class="gb-perf-k">
      <div><small>👁 ভিউ</small><b><?= number_format($PV['tot']['now']['views']) ?></b><?= $chip($PV['chg']['views'] === null ? null : (int) round($PV['chg']['views'])) ?></div>
      <div><small>❤️ লাইক</small><b><?= number_format($PV['tot']['now']['likes']) ?></b><?= $chip($PV['chg']['likes'] === null ? null : (int) round($PV['chg']['likes'])) ?></div>
      <div><small>💬 কমেন্ট</small><b><?= number_format($PV['tot']['now']['comments']) ?></b><?= $chip($PV['chg']['comments'] === null ? null : (int) round($PV['chg']['comments'])) ?></div>
      <div><small>📈 এনগেজমেন্ট রেট</small><b><?= $PV['eng'] === null ? '—' : $PV['eng'] . '%' ?></b><span class="gb-ch0"><?= $bn($PV['tot']['now']['posts']) ?>টা পোস্ট</span></div>
    </div>
    <details class="gb-fold"><summary>📋 চ্যানেল অনুযায়ী দেখো</summary><div class="gb-tbl"><table>
      <tr><th>চ্যানেল</th><th>পোস্ট</th><th>ভিউ</th><th>লাইক</th><th>কমেন্ট</th><th>এনগেজ.</th></tr>
      <?php $pc = function ($c) { if ($c === null) return ''; return '<small class="' . ($c > 0 ? 'gb-up' : ($c < 0 ? 'gb-dn' : 'gb-ch0')) . '">' . ($c > 0 ? '↗ +' : ($c < 0 ? '↘ ' : '→ ')) . $c . '%</small>'; };
      foreach ($PV['rows'] as $r): ?>
      <tr><td><?= $r['icon'] ?> <?= e($r['name']) ?></td><td><?= number_format($r['now']['posts']) ?> <?= $pc($r['chg']['posts']) ?></td><td><b><?= number_format($r['now']['views']) ?></b> <?= $pc($r['chg']['views']) ?></td>
        <td><?= number_format($r['now']['likes']) ?> <?= $pc($r['chg']['likes']) ?></td><td><?= number_format($r['now']['comments']) ?> <?= $pc($r['chg']['comments']) ?></td><td><?= $r['eng'] === null ? '—' : $r['eng'] . '%' ?> <?= $pc($r['chg']['eng']) ?></td></tr>
      <?php endforeach; if (!$PV['rows']): ?><tr><td colspan="6" class="muted small">এই সময়ে কোনো পোস্টের হিসাব নেই।</td></tr><?php endif; ?>
    </table></div></details>
    <p class="muted small" id="gbFresh">🕐 সংখ্যা আনা হয়েছে: YouTube (Zernio) <?= $PV['zernio_at'] ? date('j M g:i A', $PV['zernio_at']) : '—' ?> · Facebook / Instagram (Buffer) <?= $PV['buffer_at'] ? date('j M g:i A', $PV['buffer_at']) : '—' ?> — পেজ খুললে ২০ মিনিটের পুরনো হলে নিজেই নতুন সংখ্যা আনে।</p>
  </section>

  <section class="card gb-live">
    <?php $LV = $V['live']; if ($LV): ?>
    <div class="gb-live-h"><div><small>⚡ শেষ <?= $bn($LV['hours']) ?> ঘণ্টায় নতুন ভিউ</small><b>+<?= number_format($LV['total']) ?></b></div>
      <span class="muted small"><?= date('j M g:i A', $LV['from']) ?> → <?= date('j M g:i A', $LV['to']) ?> · প্রতি ঘণ্টায় আপডেট হয়</span></div>
    <div class="gb-live-by"><?php foreach ($LV['by'] as $n => $g): ?><span><?= e($n) ?> <b>+<?= number_format($g) ?></b></span><?php endforeach; ?></div>
    <?php else: ?>
    <div class="gb-live-h"><div><small>⚡ শেষ ২৪ ঘণ্টা</small><b>⏳</b></div><span class="muted small">হিসাব জমা হচ্ছে (<?= $bn($V['snaps']) ?> বার টুকে রেখেছে) — ২ ঘণ্টা পর থেকে দেখাবে</span></div>
    <?php endif; ?>
  </section>


  <section class="card gb-studio">
  <h2 style="margin-top:0">📈 দিনে দিনে <span class="muted small">(YouTube Studio-র হিসাব · দাগ কাটা অংশ আনুমানিক)</span></h2>
  <div class="gb-kpi" role="tablist">
    <button type="button" class="on" data-m="views" role="tab"><small>👁 ভিউ</small><b><?= number_format($V['tot']['views']) ?></b><?= $chip($V['chg']['views']) ?></button>
    <button type="button" data-m="sub" role="tab"><small>👥 সাবস্ক্রাইবার</small><b><?= ($V['tot']['sub'] >= 0 ? '+' : '') . number_format($V['tot']['sub']) ?></b><?= $V['yt_zernio'] ? $chip($V['chg']['sub']) : '<span class="gb-ch0">Zernio লাগবে</span>' ?></button>
    <button type="button" data-m="min" role="tab"><small>⏱ ওয়াচ টাইম (ঘণ্টা)</small><b><?= number_format($V['tot']['min'] / 60, 1) ?></b><?= $V['yt_zernio'] ? $chip($V['chg']['min']) : '<span class="gb-ch0">Zernio লাগবে</span>' ?></button>
    <button type="button" data-m="eng" role="tab"><small>❤️ লাইক + কমেন্ট</small><b><?= number_format($V['tot']['eng']) ?></b><?= $chip($V['chg']['eng']) ?></button>
  </div>
    <h2 id="gbChartTitle">📈 প্রতিদিনের ভিউ — কোন দিকে যাচ্ছে</h2>
    <div class="gb-legend"><span><i style="border-top:3px solid #e5e7eb"></i><b>সব মিলিয়ে</b></span><?php foreach ($V['series'] as $i => $s): $t = zs_trend($s['values']); ?><span><i style="border-top:3px <?= ['solid', 'dotted', 'dashed', 'solid'][$i % 4] ?> var(--c<?= $i % 6 ?>)"></i><?= e($s['name']) ?> <?= $t > 0 ? '<b class="gb-up">↗ উপরে</b>' : ($t < 0 ? '<b class="gb-dn">↘ নিচে</b>' : '<b class="gb-ch0">→ একই</b>') ?></span><?php endforeach; ?></div>
    <div class="gb-chart"><canvas id="gbLine" role="img" aria-label="Daily views of each channel">Daily views.</canvas></div>
    <details class="gb-fold gb-note"><summary>ℹ️ এই গ্রাফ কীভাবে হিসাব করে</summary><p class="muted small">↑↓ তুলনা: <?= $V['yt_daily'] ? 'YouTube-এর আসল দিনের হিসাব দিয়ে, দুই পাশে সমান সংখ্যক পুরো দিন।' : 'Buffer-এর পোস্টের হিসাব দিয়ে — নতুন পোস্টের ভিউ এখনো জমছে, তাই একটু কম দেখাতে পারে।' ?><br>YouTube: আসল দিনের ভিউ (Zernio) — YouTube শেষ ২–৩ দিনের হিসাব দেরিতে দেয় — সেই দিনগুলো (আর Facebook / Instagram) <b>দাগ কাটা লাইনে</b> দেখায়: প্রতি ঘণ্টায় প্রতিটা ভিডিওর ভিউ টুকে রেখে হিসাব করা, তাই আনুমানিক। Facebook / Instagram: সেদিন পোস্ট হওয়া ভিডিওগুলোর মোট ভিউ (Buffer)।</p></details>
  </section>

  <details class="card gb-fold gb-news"><summary>📰 সারকথা <span class="muted small">(<?= $bn($pd) ?> দিন, আগের <?= $bn($pd) ?> দিনের সাথে তুলনা)</span></summary>
    <p>মোট <b><?= number_format($V['tot']['views']) ?> ভিউ</b> <?= $chip($verdict) ?>। <?= $V['best'] ? 'সবচেয়ে ভালো চলেছে “' . e($V['best'][0]['title']) . '” (' . number_format($V['best'][0]['views']) . ' ভিউ)।' : '' ?><?= $fastest ? ' সবচেয়ে দ্রুত বাড়ছে <b>' . e($fastest) . '</b>।' : '' ?></p>
    <div class="gb-verdict <?= $verdict === null ? 'flat' : ($verdict > 5 ? 'up' : ($verdict < -5 ? 'dn' : 'flat')) ?>"><?= $verdict === null ? '⏳ তুলনা করার মতো আগের হিসাব এখনো নেই — কয়েক দিন পর দিক বোঝা যাবে।' : ($verdict > 5 ? '📈 বাজার উপরের দিকে যাচ্ছে।' : ($verdict < -5 ? '📉 বাজার একটু নিচের দিকে — টাইটেল, সময় বা বিষয় বদলে দেখো।' : '➡️ বাজার একই জায়গায় আছে।')) ?></div>
  </details>
  <details class="card gb-fold"><summary>📊 কোথা থেকে কত ভিউ</summary>
    <div class="gb-chart sm"><canvas id="gbBar" role="img" aria-label="Views by channel and platform">Views by channel.</canvas></div>
  </details>
  <?php $STT = st_table(); $SC = st_cfg(); ?>
  <section class="card" id="smartTimes">
    <h2 style="margin-top:0">⏰ স্মার্ট পোস্টিং টাইম <span class="muted small">— সময় নিজে শেখে আর বদলায়</span></h2>
    <form method="post" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin:6px 0 10px">
      <?= csrf_field() ?><input type="hidden" name="do" value="st_cfg">
      <label style="display:flex;gap:6px;align-items:center"><input type="hidden" name="on" value="0"><input type="checkbox" name="on" value="1" <?= $SC['on'] ? 'checked' : '' ?> onchange="stPost(this.form)"> নিজে নিজে সময় বদলাবে</label>
      <label>নতুন সময় পরীক্ষা: প্রতি <select name="every" onchange="stPost(this.form)"><?php foreach ([2, 3, 4, 5, 7] as $dv): ?><option value="<?= $dv ?>" <?= $SC['every'] === $dv ? 'selected' : '' ?>><?= $bn($dv) ?> দিনে</option><?php endforeach; ?></select></label>
    </form>
    <form method="post" style="margin:0 0 10px;display:flex;gap:10px;align-items:center;flex-wrap:wrap" onsubmit="event.preventDefault();stPost(this)"><?= csrf_field() ?><input type="hidden" name="do" value="st_now"><button class="btn" style="background:#2563eb;color:#fff;border:0;border-radius:10px;padding:8px 14px;font-weight:700">⏰ এখনই দেখো</button><span id="stMsg" class="small" style="font-weight:700;color:#fbbf24"></span></form>
    <script>
      function stPost(f) {   // the page answers in JSON: show the answer, then reload to see the new table
        const m = document.getElementById('stMsg'); if (m) m.textContent = '⏳ …';
        fetch(location.href, { method: 'POST', body: new FormData(f), credentials: 'same-origin' }).then((r) => r.json()).then((j) => {
          if (m) m.textContent = j.error ? '⚠️ ' + j.error : (j.msg || '✅ সেভ হয়েছে'); setTimeout(() => location.reload(), j.msg ? 2500 : 600);
        }).catch(() => { if (m) m.textContent = '⚠️ ইন্টারনেট দেখো'; });
      }
    </script>
    <p class="muted small" style="margin:0 0 8px">প্রতিটা ভিডিওর <b>পোস্ট হওয়ার ২৪ ঘণ্টা পরের ভিউ</b> দিয়ে মাপে (আরও পুরনো ভিডিও শুধু পুরনোদের সাথে তুলনা)। <b>১০০ = তোমার চ্যানেলের সাধারণ</b> — ১৫০ মানে দেড়গুণ ভিউ। নতুন সময়ে ৩টা ভিডিও যাওয়ার পর ২০% বেশি ভালো হলে রাখে, না হলে আগের সময়ে ফিরে যায়।</p>
    <?php if (!$STT['hours']): ?><p class="muted small">এখনো হিসাব নেই — ভিডিও যাওয়ার ২৪ ঘণ্টা পর থেকে আসবে।</p><?php else: ?>
    <div style="overflow-x:auto"><table class="small" style="width:100%;border-collapse:collapse">
      <tr style="text-align:left"><th>সময় (বাংলাদেশ)</th><th>কারা জেগে</th><th>New York · London</th><th>ভিডিও</th><th>স্কোর</th><th>অবস্থা</th></tr>
      <?php foreach ($STT['hours'] as $r): $scv = $r['score'] === null ? null : (int) round($r['score'] * 100); ?>
      <tr style="border-top:1px solid #24305e">
        <td><b><?= e(date('g:i A', strtotime('2000-01-01 ' . $r['hour_bd']))) ?></b></td><td><?= e($r['who']) ?></td>
        <td class="muted"><?= e($r['clocks']['New York'] . ' · ' . $r['clocks']['London']) ?></td><td><?= $bn($r['videos']) ?></td>
        <td><?= $scv === null ? '—' : '<b style="color:' . ($scv >= 120 ? '#4ade80' : ($scv < 85 ? '#f87171' : '#e5e7eb')) . '">' . $bn($scv) . '</b>' ?></td>
        <td><?= $r['testing'] ? '🧪 পরীক্ষা চলছে' : ($r['now'] ? '⭐ এখনকার সময়' : ($r['tried_bad'] ? '❌ ভালো হয়নি' : ($scv !== null && $scv >= 120 ? '✅ ভালো' : ''))) ?></td>
      </tr>
      <?php endforeach; ?>
    </table></div><?php endif; ?>
    <?php if ($STT['changes']): ?><p class="muted small" style="margin:10px 0 0"><b>শেষ বদলগুলো:</b><br><?= implode('<br>', array_map(fn ($x) => e(date('d M g:i A', $x['at']) . ' — ' . $x['msg']), $STT['changes'])) ?></p><?php endif; ?>
  </section>
  <?php $NVC = nv_cfg(); $NVH = array_reverse(gb_load('nv_hist', [])); $HK = (array) ($L['hooks'] ?? []); $EN = (array) ($L['ends'] ?? []); ?>
  <section class="card" id="nvCard">
    <h2 style="margin-top:0">🎬 পরের ভিডিওর পরামর্শ <span class="muted small">— প্রতিটা গেমের জন্য আলাদা, অ্যাপে যায়</span></h2>
    <form method="post" style="margin:0 0 10px;display:flex;gap:10px;align-items:center;flex-wrap:wrap" onsubmit="event.preventDefault();stPost(this)"><?= csrf_field() ?><input type="hidden" name="do" value="nv_cfg">
      <label style="display:flex;gap:6px;align-items:center"><input type="hidden" name="on" value="0"><input type="checkbox" name="on" value="1" <?= $NVC['on'] ? 'checked' : '' ?> onchange="stPost(this.form)"> 📲 FFT Pahara অ্যাপে পাঠাও</label></form>
    <form method="post" style="margin:0 0 10px" onsubmit="event.preventDefault();stPost(this)"><?= csrf_field() ?><input type="hidden" name="do" value="nv_now"><button class="btn" style="background:#db2777;color:#fff;border:0;border-radius:10px;padding:8px 14px">🎬 এখনই সব গেমের পরামর্শ পাঠাও</button></form>
    <?php $NVCARDS = nv_cards(); if ($NVCARDS): ?><div style="overflow-x:auto"><table class="small" style="width:100%;border-collapse:collapse"><tr style="text-align:left"><th>গেম</th><th>উপরের লেখা</th><th>শেষের লেখা</th><th>কবে</th><th></th></tr>
      <?php foreach ($NVCARDS as $g => $c): $gi = nv_game_info($g); ?><tr style="border-top:1px solid #24305e"><td><b><?= e(ucwords($g)) ?></b><br><span class="muted"><?= e($gi['why']) ?></span></td>
        <?php if (!empty($c['think'])): ?><td colspan="2">🤔 এজেন্ট ভাবছে… <span class="muted">(১–২ মিনিট)</span></td><?php else: ?><td><b><?= e($c['top']) ?></b><?= $c['top_test'] ? ' 🧪' : '' ?></td><td><b><?= e($c['end']) ?></b><?= $c['end_test'] ? ' 🧪' : '' ?><?php if (!empty($c['why_ai'])): ?><br><span class="muted">🤖 <?= e($c['why_ai']) ?></span><?php endif; ?></td><?php endif; ?><td><?= e(date('d M g:i A', $c['at'])) ?></td><td><?= !empty($c['made']) ? '✅ বানাচ্ছে' : '' ?></td></tr><?php endforeach; ?>
    </table></div><p class="muted small" style="margin:6px 0 0">প্রতিটা গেমের আলাদা পরামর্শ। নতুন ভিডিও এলে শুধু ওই গেমেরটা বদলায়। 🧪 = পরীক্ষা।</p>
    <?php else: ?><p class="muted small">এখনো কোনো পরামর্শ যায়নি — পরের নতুন ভিডিও এলে যাবে, বা উপরের বোতাম চাপো।</p><?php endif; ?>
    <?php foreach ([['⬆️ উপরের লেখা (হুক) — কোনটা কেমন চলছে', $HK], ['🎵 শেষের লেখা — কোনটা কেমন চলছে', $EN]] as [$ttl, $rows]): ?>
    <h3 style="margin:14px 0 6px;font-size:15px"><?= $ttl ?></h3>
    <?php if (!$rows): ?><p class="muted small">এখনো হিসাব নেই — Auto Upload নতুন ভিডিওর ছবি থেকে লেখাগুলো পড়বে, ভিউ এলে এখানে আসবে।</p><?php else: ?>
    <div style="overflow-x:auto"><table class="small" style="width:100%;border-collapse:collapse"><tr style="text-align:left"><th>লেখা</th><th>ভিডিও</th><th>সাধারণত</th><th>সেরা</th><th>সাধারণ ভিউ</th></tr>
      <?php foreach ($rows as $tx => $x): ?><tr style="border-top:1px solid #24305e"><td><b><?= e($tx) ?></b></td><td><?= $bn($x['n']) ?></td>
        <td><?= $x['n'] < 2 ? '<span class="muted">🧪 নতুন</span>' : '<b style="color:' . ($x['score'] >= 1.2 ? '#4ade80' : ($x['score'] < 0.8 ? '#f87171' : '#e5e7eb')) . '">' . $x['score'] . '×</b>' ?></td>
        <td><?= $x['best'] ?>×</td><td><?= number_format($x['views']) ?></td></tr><?php endforeach; ?>
    </table></div><?php endif; endforeach; ?>
    <p class="muted small" style="margin:10px 0 0">১.০× = তোমার চ্যানেলের একটা সাধারণ ভিডিও। "সাধারণত" = ওই লেখা দেওয়া ভিডিওগুলো সাধারণত কেমন চলে (একটা ভাইরাল ভিডিও পুরোটা টেনে তোলে না)। পরামর্শে বেশিরভাগ সময় প্রমাণিত লেখা আসে, মাঝে মাঝে নতুন লেখা পরীক্ষার জন্য।</p>
  </section>
  <details class="card gb-fold"><summary>🏆 সেরা ভিডিও আর সেরা সময়</summary>
  <div class="gb-two">
    <section><h2>🏆 সেরা ভিডিও</h2>
      <?php if (!$V['best']): ?><p class="muted small">এই সময়ে এখনো ভিডিওর হিসাব নেই।</p><?php endif; ?>
      <ol class="gb-best"><?php foreach ($V['best'] as $p): ?><li><span><?= $p['url'] ? '<a href="' . e($p['url']) . '" target="_blank" rel="noopener">' . e($p['title']) . '</a>' : e($p['title']) ?> <small class="muted"><?= e($p['chan']) ?></small></span><b><?= number_format($p['views']) ?></b></li><?php endforeach; ?></ol>
    </section>
    <section><h2>🕒 সেরা সময় (বাংলাদেশ)</h2>
      <?php if (!$V['hours']): ?><p class="muted small">আরও কয়েকটা ভিডিও আলাদা আলাদা সময়ে গেলে এখানে দেখাবে।</p><?php endif; ?>
      <ol class="gb-best"><?php foreach ($V['hours'] as $h => $avg): ?><li><span><?= $hr($h) ?></span><b>গড় <?= number_format($avg) ?> ভিউ</b></li><?php endforeach; ?></ol>
    </section>
  </div>
  </details>
  <?php $raws = array_filter($V['series'], fn ($x) => !empty($x['raw'])); if ($raws): ?>
  <details class="card gb-fold gb-raw"><summary>🔍 YouTube নিজে যে সংখ্যা পাঠিয়েছে (শেষ ৭ দিন, যাচাইয়ের জন্য)</summary>
    <table class="small"><tr><th>চ্যানেল</th><th>ভিউ</th><th>নতুন সাব</th><th>সাব চলে গেছে</th><th>লাইক</th><th>কমেন্ট</th><th>দিন</th></tr>
    <?php foreach ($raws as $x): $rw = $x['raw']; $rc = fn ($k) => isset($rw[$k]) ? number_format($rw[$k]['sum']) . ($rw[$k]['min'] < 0 ? ' <span class="gb-dn">(সবচেয়ে কম ' . number_format($rw[$k]['min']) . ')</span>' : '') : '—'; ?>
    <tr><td><?= e($x['name']) ?></td><td><?= $rc('views') ?></td><td><?= $rc('sub_in') ?></td><td><?= $rc('sub_out') ?></td><td><?= $rc('likes') ?></td><td><?= $rc('comments') ?></td><td><?= $bn(max(array_column($rw, 'days') ?: [0])) ?></td></tr>
    <?php endforeach; ?></table>
    <p class="muted small">লাইক, ভিউ বা কমেন্ট কখনো মাইনাস হয় না — মাইনাস এলে এই পেজ সেটা ০ ধরে। সাবস্ক্রাইবার = নতুন − চলে যাওয়া, তাই সেটা মাইনাস হতে পারে।</p>
  </details>
  <?php endif; ?>


</div>

<?php } catch (\Throwable $ex) { echo '<div class="card gb-warn" style="border:2px solid #f87171">⚠️ সমস্যা (স্ক্রিনশট দাও): ' . e($ex->getMessage() . ' · line ' . $ex->getLine()) . '</div></div>'; } ?>
<?php try { ?>
<div class="gb-pane" id="t-today" hidden>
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
        <li>🕒 <?= $P['hours'] ? 'ভালো সময়: ' . e(implode(', ', array_map(fn ($h) => date('g:i A', mktime((int) $h, 0, 0)), $P['hours']))) : 'সময়: এখনো যথেষ্ট তথ্য নেই' ?> <span class="muted small">(now: <?= e(implode(', ', array_map('bp_12', bp_cfg()['times']))) ?>)</span></li>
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
<?php
  // 🎬 every video: YouTube (Zernio, with retention) + Facebook / Instagram (Buffer) — tap one for the full story
  $VD = vi_load(); $OURS = vi_ours(); $VL = [];
  $zp = zs_load('posts');
  foreach ($zp as $p) {
      $k = 'yt:' . ($p['vid'] ?? ''); $o = $OURS[$k] ?? null; $x = $VD[$k] ?? [];
      $VL[] = ['k' => $k, 'svc' => 'youtube', 'chan' => $p['chan'], 'title' => $p['title'], 'at' => (int) $p['at'], 'views' => (int) $p['views'], 'likes' => (int) $p['likes'], 'comments' => (int) $p['comments'], 'shares' => (int) ($p['shares'] ?? 0),
               'url' => $p['url'], 'thumb' => !empty($p['vid']) ? 'https://i.ytimg.com/vi/' . $p['vid'] . '/hqdefault.jpg' : '', 'desc' => $o['desc'] ?? ($p['desc'] ?? ''), 'pin' => $o['pin'] ?? '',
               'frames' => $o && !empty($o['kept']) ? $o['id'] : '', 'x' => array_intersect_key($x, array_flip(['avgPct', 'avgDur', 'dur', 'daily', 'ret', 'drop', 'perf', 'ai', 'pulled']))];
  }
  foreach (gb_load('posts') as $p) {
      if ($zp && $p['svc'] === 'youtube') continue;
      $o = $OURS['b:' . $p['id']] ?? null;
      $VL[] = ['k' => 'b:' . $p['id'], 'svc' => $p['svc'], 'chan' => ['facebook' => 'Facebook', 'instagram' => 'Instagram', 'youtube' => 'YouTube'][$p['svc']] ?? $p['svc'], 'title' => $p['title'] ?: ($o['title'] ?? '(no title)'), 'at' => (int) $p['sent'], 'views' => (int) ($p['m']['views'] ?? 0), 'likes' => (int) ($p['m']['likes'] ?? 0),
               'comments' => (int) ($p['m']['comments'] ?? 0), 'shares' => (int) ($p['m']['shares'] ?? 0), 'url' => $p['link'], 'thumb' => '', 'desc' => $o ? (string) ($p['svc'] === 'facebook' ? ($o['fb'] ?? '') : ($o['ig'] ?? '')) : '', 'pin' => '',
               'frames' => $o && !empty($o['kept']) ? $o['id'] : '', 'x' => []];
  }
  usort($VL, fn ($a, $b) => $b['at'] <=> $a['at']); $VL = array_slice($VL, 0, 80);
  $les = (string) (setting_get('vi_lessons') ?? ''); $verr = (string) (setting_get('vi_err') ?? '');
?>
  <section class="card gb-les"><h2 style="margin-top:0">🧠 এজেন্ট যা শিখেছে <span class="muted small">(শেষ ২০টা YouTube ভিডিও থেকে · দিনে একবার)</span></h2>
    <?php if ($les !== ''): ?><div class="gb-les-t"><?= nl2br(e($les)) ?></div>
    <?php else: ?><p class="muted small" style="margin:0">⏳ এখনো জমা হচ্ছে — YouTube প্রতিটা ভিডিওর গভীর হিসাব ২–৩ দিন পরে দেয়। কয়েকটা ভিডিওর হিসাব এলে এখানে শিক্ষা দেখাবে।</p><?php endif; ?>
    <?php if ($verr !== ''): ?><p class="gb-dn small" style="margin:6px 0 0">⚠️ <?= e($verr) ?></p><?php endif; ?>
    <?php $LH = array_reverse(array_slice(gb_load('lessons_hist'), 0, -1)); if ($LH): ?>
    <details class="gb-fold gb-note"><summary>📜 আগের দিনের শিক্ষা (<?= count($LH) ?>) — এজেন্ট এগুলো মনে রেখে নতুনটা লেখে</summary>
      <?php foreach (array_slice($LH, 0, 30) as $h): ?><div class="small" style="border-top:1px dashed #22305a;padding:6px 0"><b><?= date('j M', $h['at']) ?></b><br><?= nl2br(e($h['text'])) ?></div><?php endforeach; ?>
    </details>
    <?php endif; ?>
  </section>
  <section class="card">
    <h2 style="margin-top:0">🎬 ভিডিওগুলো <span class="muted small">(চাপলে পুরো হিসাব খোলে)</span></h2>
    <div class="gb-vl" id="gbVl"></div>
    <?php if (!$VL): ?><p class="muted">এখনো কোনো ভিডিও নেই — “🔄 Update numbers” চাপো।</p><?php endif; ?>
    <p class="muted small" style="margin-top:10px">Buffer-এর সংখ্যা: <?= e((string) (setting_get('gb_metric_names') ?? '—')) ?> · শেষ চেক: <?= e((string) (setting_get('gb_debug') ?? '—')) ?></p>
  </section>
  <div class="gb-vd" id="gbVd" hidden><div class="gb-vd-in" id="gbVdIn"></div></div>
  <script>window.GB_VIDEOS = <?= json_encode($VL, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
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
  <section class="card"><h2>🕒 Posting time (Bangladesh)</h2><?php $bar($L['hours'] ?? [], fn ($h) => date('g:i A', mktime((int) $h, 0, 0))); ?>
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
          : ($q['st'] === 'wait' ? '⏳ replies at ' . date('g:i A', $q['due']) : ($q['st'] === 'skip' ? '⏭ skipped (' . e($q['why'] ?? '') . ')' : '⚠️ ' . e($q['why'] ?? 'failed'))) ?></div></div>
    <?php endforeach; if (!$Q): ?><p class="muted">No replies yet.</p><?php endif; ?>
  </section>
</div>

<?php } catch (\Throwable $ex) { echo '<div class="card gb-warn" style="border:2px solid #f87171">⚠️ সমস্যা (স্ক্রিনশট দাও): ' . e($ex->getMessage() . ' · line ' . $ex->getLine()) . '</div></div>'; } ?>
<script src="/game/vendor/chart.umd.js"></script>
<script>
(() => {   // 📈 the charts of the overview
  if (!window.Chart || !document.getElementById('gbLine')) return;
  const V = <?= json_encode(['labels' => $V['labels'], 'series' => array_map(fn ($x) => ['name' => $x['name'], 'values' => $x['values'], 'est' => $x['est'] ?? null, 'm' => $x['m'] ?? []], $V['series'])], JSON_UNESCAPED_UNICODE) ?>;
  const TITLE = { views: '📈 প্রতিদিনের ভিউ — কোন দিকে যাচ্ছে', sub: '👥 প্রতিদিন নতুন সাবস্ক্রাইবার (YouTube)', min: '⏱ প্রতিদিনের ওয়াচ টাইম, ঘণ্টায় (YouTube)', eng: '❤️ প্রতিদিনের লাইক + কমেন্ট' };
  const col = ['#3b82f6', '#f97316', '#10b981', '#eab308', '#ec4899', '#8b5cf6'], dash = [[], [2, 4], [10, 4], []];
  const ink = '#94a3b8', grid = 'rgba(148,163,184,.15)';
  const day = (d) => new Date(d + 'T00:00:00').toLocaleDateString('en-GB', { day: 'numeric', month: 'short' });
  const k = (v) => v >= 1e6 ? (v / 1e6).toFixed(1) + 'M' : v >= 1000 ? (v / 1000).toFixed(v >= 1e4 ? 0 : 1) + 'K' : Math.round(v);
  // 📺 like YouTube Studio: the 4 boxes above are buttons — the graph shows the one you press (all channels together + each channel)
  // ⚡ views: the days YouTube has not sent yet come from the hourly snapshots — drawn dashed ("about")
  const sets = (m) => { const ss = V.series.map((s, i) => { let d = (s.m && s.m[m]) || null, e = null;
        if (m === 'views' && s.est) { d = (s.values || []).map((x, j) => x !== null && x !== undefined ? x : s.est[j]); e = (s.values || []).map((x, j) => (x === null || x === undefined) && s.est[j] !== null); }
        return { s, i, d, e }; }).filter((x) => x.d);
    const est = V.labels.map((_, j) => ss.some((x) => x.e && x.e[j]));
    const total = V.labels.map((_, j) => { let t = 0; for (const x of ss) { if (x.d[j] === null || x.d[j] === undefined) return null; t += x.d[j]; } return t; });   // a day nobody has numbers for stays empty
    const seg = (flags) => ({ borderDash: (c) => flags && flags[c.p1DataIndex] ? [5, 5] : undefined });
    return [{ label: 'সব মিলিয়ে', data: total, borderColor: '#e5e7eb', backgroundColor: 'rgba(59,130,246,.18)', fill: true, borderWidth: 2.5, pointRadius: (c) => est[c.dataIndex] ? 3 : 0, tension: .3, order: 9, segment: seg(est), _est: est }]
      .concat(ss.length > 1 ? ss.map((x) => ({ label: x.s.name, data: x.d, borderColor: col[x.i % 6], backgroundColor: col[x.i % 6], borderWidth: 1.5, borderDash: dash[x.i % 4], pointRadius: 0, tension: .3, fill: false, segment: x.e ? seg(x.e) : undefined, _est: x.e })) : []); };
  const line = new Chart(document.getElementById('gbLine'), { type: 'line', data: { labels: V.labels.map(day), datasets: sets('views') },
    options: { responsive: true, maintainAspectRatio: false, interaction: { mode: 'index', intersect: false }, plugins: { legend: { display: false }, tooltip: { callbacks: { label: (c) => c.dataset.label + ': ' + Math.round(c.parsed.y).toLocaleString() + (c.dataset._est && c.dataset._est[c.dataIndex] ? ' (আনুমানিক)' : '') } } },
      scales: { x: { grid: { display: false }, ticks: { color: ink, maxRotation: 0, autoSkip: true, maxTicksLimit: 7 } }, y: { beginAtZero: true, grid: { color: grid }, ticks: { color: ink, callback: k } } } } });
  document.querySelectorAll('.gb-kpi button').forEach((b) => b.addEventListener('click', () => {
    document.querySelectorAll('.gb-kpi button').forEach((x) => x.classList.toggle('on', x === b));
    line.data.datasets = sets(b.dataset.m); line.update(); document.getElementById('gbChartTitle').textContent = TITLE[b.dataset.m];
  }));
  const tot = V.series.map((s) => s.values.reduce((a, b) => a + (b || 0), 0));
  new Chart(document.getElementById('gbBar'), { type: 'bar', data: { labels: V.series.map((s) => s.name), datasets: [{ data: tot, backgroundColor: V.series.map((s, i) => col[i % 6]), borderRadius: 4, maxBarThickness: 24 }] },
    options: { indexAxis: 'y', responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false }, tooltip: { callbacks: { label: (c) => Math.round(c.parsed.x).toLocaleString() + ' views' } } },
      scales: { x: { beginAtZero: true, grid: { color: grid }, ticks: { color: ink, callback: k } }, y: { grid: { display: false }, ticks: { color: ink } } } } });
})();
</script>
<script>
(() => {
  const csrf = <?= json_encode(csrf_token()) ?>, $ = (id) => document.getElementById(id);
  const post = async (d) => { const f = new FormData(); f.append('csrf', csrf); Object.entries(d).forEach(([k, v]) => f.append(k, v));
    const r = await fetch('gbrain.php', { method: 'POST', body: f, credentials: 'same-origin' }); return r.json().catch(() => ({ error: 'The website did not answer (' + r.status + ')' })); };
  const tab = (t) => { document.querySelectorAll('.gb-tabs button').forEach((b) => b.classList.toggle('on', b.dataset.t === t)); document.querySelectorAll('.gb-pane').forEach((p) => { p.hidden = p.id !== 't-' + t; }); try { localStorage.setItem('gb_tab', t); } catch (e) {} };
  document.querySelectorAll('.gb-tabs button').forEach((b) => b.addEventListener('click', () => tab(b.dataset.t)));
  try { const t = /[?&](p|ch)=/.test(location.search) ? 'over' : localStorage.getItem('gb_tab'); if (t && $('t-' + t)) tab(t); } catch (e) {}
  document.querySelectorAll('[data-do]').forEach((b) => b.addEventListener('click', async () => {
    const o = b.textContent; b.disabled = true; b.textContent = '⏳ …';
    const j = await post({ do: b.dataset.do }); b.disabled = false; b.textContent = o;
    if (j.error) return alert(j.error); if (j.msg) alert(j.msg); location.reload();
  }));
  const saveMode = async () => { const j = await post({ do: 'cfg', mode: document.querySelector('input[name=mode]:checked').value, times: $('gbTimes').checked ? 1 : '', explore: $('gbExplore').value }); if (j.error) alert(j.error); };
  document.querySelectorAll('input[name=mode]').forEach((r) => r.addEventListener('change', saveMode)); $('gbTimes').addEventListener('change', saveMode); $('gbExplore').addEventListener('change', saveMode);
  // 🎬 Videos tab: the list + the full story of one video (like Zernio's Post details) — charts drawn as small SVGs
  (() => {
    const L = window.GB_VIDEOS || [], box = document.getElementById('gbVl'); if (!box) return;
    const E = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const K = (n) => n >= 1e6 ? (n / 1e6).toFixed(1) + 'M' : n >= 1e3 ? (n / 1e3).toFixed(1) + 'K' : String(n || 0);
    const IC = { youtube: '▶️', facebook: '📘', instagram: '📸' };
    const pc = (p) => p == null ? '' : `<small class="${p >= 70 ? 'gb-up' : p >= 50 ? 'gb-mid' : 'gb-dn'}">👀 ${Math.round(p)}%</small>`;
    const day = (t) => new Date(t * 1000).toLocaleDateString('en-GB', { day: 'numeric', month: 'short' });
    const when = (t) => new Date(t * 1000).toLocaleString('en-US', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' });
    const fb = (v) => v.frames ? `this.onerror=null;this.src='/admin/gb_frame.php?id=${E(v.frames)}&i=1'` : `this.outerHTML='<div class=&quot;'+this.className+' gb-noimg&quot;>${IC[v.svc] || '🎬'}</div>'`;
    const th = (v, cls) => v.thumb ? `<img class="${cls}" src="${E(v.thumb)}" alt="" loading="lazy" onerror="${fb(v)}">` : v.frames ? `<img class="${cls}" src="/admin/gb_frame.php?id=${E(v.frames)}&i=1" alt="" loading="lazy">` : `<div class="${cls} gb-noimg">${IC[v.svc] || '🎬'}</div>`;
    box.innerHTML = L.map((v, i) => `<button type="button" class="gb-vi" data-i="${i}">${th(v, 'gb-vt')}<span class="gb-vn"><b>${E(v.title)}</b><small>${IC[v.svc] || ''} ${E(v.chan)} · ${day(v.at)}</small></span><span class="gb-vv"><b>${K(v.views)}</b>${pc(v.x && v.x.avgPct)}</span></button>`).join('');
    const bars = (rows) => { if (!rows || !rows.length) return ''; const r = rows.slice(0, 14), mx = Math.max(1, ...r.map((x) => x.v)), w = 380 / r.length;
      return `<svg viewBox="0 0 400 110" class="gb-svg">${r.map((x, i) => { const h = Math.round(x.v / mx * 80); return `<rect x="${10 + i * w + 2}" y="${88 - h}" width="${Math.max(4, w - 6)}" height="${h}" rx="3" fill="#c8b08a"><title>${E(x.d)}: ${x.v}</title></rect>${r.length <= 8 || i % 2 === 0 ? `<text x="${10 + i * w + 2}" y="102" font-size="9" fill="#94a3b8">দিন ${i + 1}</text>` : ''}`; }).join('')}</svg>`; };
    const curve = (x) => { const r = x.ret; if (!r || r.length < 3) return ''; const mx = Math.max(1, ...r.map((p) => p.y)), X = (p) => 10 + p.x * 380, Y = (p) => 10 + (1 - p.y / mx) * 75;
      const d = x.drop, dp = d ? r.reduce((b, p) => Math.abs(p.x - d.x) < Math.abs(b.x - d.x) ? p : b, r[0]) : null;
      return `<svg viewBox="0 0 400 110" class="gb-svg"><line x1="10" y1="85" x2="390" y2="85" stroke="#2a3a6a"/><polyline fill="none" stroke="#60a5fa" stroke-width="2.5" points="${r.map((p) => X(p).toFixed(1) + ',' + Y(p).toFixed(1)).join(' ')}"/>`
        + (dp ? `<circle cx="${X(dp)}" cy="${Y(dp)}" r="5" fill="#f87171"/><text x="${Math.min(X(dp) + 8, 250)}" y="${Math.max(Y(dp) - 6, 18)}" fill="#f87171" font-size="11">${d.sec} সে: ${d.lost}% চলে গেছে</text>` : '')
        + `<text x="10" y="100" font-size="9" fill="#94a3b8">০ সে</text><text x="350" y="100" font-size="9" fill="#94a3b8">${x.dur ? Math.round(x.dur) + ' সে' : 'শেষ'}</text></svg>`; };
    const frames = (v) => { if (!v.frames) return ''; const dur = (v.x && v.x.dur) || 0, R = [0.02, 0.12, 0.25, 0.4, 0.55, 0.7, 0.85, 0.97], bad = v.x && v.x.drop ? R.reduce((b, r, i) => Math.abs(r - v.x.drop.x) < Math.abs(R[b] - v.x.drop.x) ? i : b, 0) : -1;
      return `<div class="gb-fr">${R.map((r, i) => `<div class="${i === bad ? 'bad' : ''}"><img src="/admin/gb_frame.php?id=${E(v.frames)}&i=${i}" alt="" loading="lazy"><span>${dur ? Math.round(r * dur) + 'সে' : ''}</span></div>`).join('')}</div>`; };
    const vd = document.getElementById('gbVd'), vin = document.getElementById('gbVdIn');
    const open = (v) => {
      const x = v.x || {}, eng = v.views ? ((v.likes + v.comments + (v.shares || 0)) / v.views * 100).toFixed(2) + '%' : '—';
      const desc = String(v.desc || ''), short = desc.length > 220 ? desc.slice(0, 220) + '…' : desc;
      vin.innerHTML = `<button type="button" class="gb-vx" data-close>✕</button>
        <div class="gb-vh">${th(v, 'gb-vbig')}<div><span class="gb-pl gb-pl-${v.svc}">${IC[v.svc] || ''} ${E(v.svc)}</span><h3>${E(v.title)}</h3><div class="muted small">${E(v.chan)} · ${when(v.at)}${x.dur ? ' · ' + Math.round(x.dur) + ' সেকেন্ড' : ''}</div>${v.url ? `<a class="small" href="${E(v.url)}" target="_blank" rel="noopener">ভিডিও খোলো ↗</a>` : ''}</div></div>
        ${desc || v.pin ? `<div class="gb-desc">${E(short).replace(/\n/g, '<br>')}${desc.length > 220 ? ` <a href="#" data-more>আরও ▾</a>` : ''}${v.pin ? `<div style="margin-top:6px">📌 ${E(v.pin)}</div>` : ''}</div>` : ''}
        <div class="gb-g6"><div><small>👁 ভিউ</small><b>${K(v.views)}</b></div><div><small>❤️ লাইক</small><b>${K(v.likes)}</b></div><div><small>💬 কমেন্ট</small><b>${K(v.comments)}</b></div>
          <div><small>👀 গড়ে দেখে</small><b class="${x.avgPct >= 70 ? 'gb-up' : x.avgPct >= 50 ? 'gb-mid' : x.avgPct ? 'gb-dn' : ''}">${x.avgPct != null ? Math.round(x.avgPct) + '%' : '—'}</b></div>
          <div><small>⏱ গড় সময়</small><b>${x.avgDur != null ? x.avgDur + 's' : '—'}</b></div><div><small>📈 এনগেজমেন্ট</small><b>${eng}</b></div></div>
        ${x.daily && x.daily.length ? `<div class="gb-st">📊 দিনে দিনে</div>${bars(x.daily)}` : ''}
        ${x.ret && x.ret.length ? `<div class="gb-st">📉 কোথায় মানুষ চলে যাচ্ছে${x.perf != null ? ` <span class="muted small">· একই রকম Shorts-এর তুলনায় ${Math.round(x.perf * 100)}/100</span>` : ''}</div>${curve(x)}` : ''}
        ${frames(v)}
        ${x.ai ? `<div class="gb-ai">🧠 <b>এজেন্ট বলছে:</b> ${E(x.ai).replace(/\n/g, '<br>')}</div>` : v.svc === 'youtube' ? `<p class="muted small">⏳ ${x.pulled ? 'এজেন্টের ব্যাখ্যা আসছে…' : 'YouTube-এর গভীর হিসাব (কতটা দেখে, কোথায় চলে যায়) পোস্টের ২–৩ দিন পরে আসবে।'}</p>` : `<p class="muted small">Facebook / Instagram-এ "কোথায় চলে যায়" হিসাব পাওয়া যায় না — শুধু ভিউ, লাইক, কমেন্ট।</p>`}`;
      vin.querySelector('[data-more]') && vin.querySelector('[data-more]').addEventListener('click', (e) => { e.preventDefault(); e.target.closest('.gb-desc').firstChild.textContent = ''; e.target.closest('.gb-desc').innerHTML = E(desc).replace(/\n/g, '<br>') + (v.pin ? `<div style="margin-top:6px">📌 ${E(v.pin)}</div>` : ''); });
      vd.hidden = false; document.body.style.overflow = 'hidden';
    };
    const close = () => { vd.hidden = true; document.body.style.overflow = ''; };
    box.addEventListener('click', (e) => { const b = e.target.closest('.gb-vi'); if (b) open(L[+b.dataset.i]); });
    vd.addEventListener('click', (e) => { if (e.target === vd || e.target.closest('[data-close]')) close(); });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !vd.hidden) close(); });
  })();
  document.querySelectorAll('details.gb-fold').forEach((d) => d.addEventListener('toggle', () => { if (d.open && window.Chart) Object.values(Chart.instances).forEach((c) => c.resize()); }));
  // 🔄 numbers older than 20 minutes → fetch fresh ones by itself when the page opens (once per visit, never in a loop)
  (async () => { const at = Math.min(<?= (int) $PV['zernio_at'] ?: 0 ?> || 1e12, <?= (int) $PV['buffer_at'] ?: 0 ?> || 1e12), el = document.getElementById('gbFresh');
    if (!el || Date.now() / 1000 - at < 1200) return;
    let last = 0; try { last = +sessionStorage.getItem('gb_auto') || 0; } catch (e) {} if (Date.now() - last < 600000) return;
    try { sessionStorage.setItem('gb_auto', String(Date.now())); } catch (e) {}
    el.textContent = '🔄 Zernio আর Buffer থেকে নতুন সংখ্যা আনছি… (৩০–৬০ সেকেন্ড)';
    const j = await post({ do: 'pull' }); if (j && !j.error) location.reload(); else el.textContent = '⚠️ নতুন সংখ্যা আনা গেল না: ' + ((j && j.error) || '?'); })();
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
