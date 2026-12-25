<?php
// 💵 AI খরচ: how much each AI job costs — today, the last 7 / 14 days, and the comment AIs (free first).
require __DIR__ . '/../_boot.php';
$admin = require_login();
$days = cost_days(14); $today = cost_today();
$tot = array_map(fn ($r) => array_sum($r), $days);
$todayUsd = end($tot) ?: 0.0;
$last7 = array_slice($days, -7, null, true);
$sum7 = array_sum(array_slice($tot, -7)); $sum14 = array_sum($tot);
$per7 = []; foreach ($last7 as $r) foreach ($r as $t => $v) $per7[$t] = ($per7[$t] ?? 0) + $v;
arsort($per7);
$jobs = array_unique(array_merge(array_keys($today), array_keys($per7)));
usort($jobs, fn ($a, $b) => (($today[$b]['usd'] ?? 0) <=> ($today[$a]['usd'] ?? 0)) ?: (($per7[$b] ?? 0) <=> ($per7[$a] ?? 0)));
$limit = function_exists('ag_cfg') ? (float) ag_cfg()['daily'] : 0;
$agToday = function_exists('ag_use') ? (float) ag_use()['usd'] : 0;
$daysWith = count(array_filter(array_slice($tot, -7), fn ($v) => $v > 0)) ?: 1;
$month = $sum7 / $daysWith * 30;
$sv = function_exists('ag_load') ? ag_load('saved') : []; $svToday = (float) ($sv[date('Y-m-d')] ?? 0);
$sv7 = 0.0; for ($i = 0; $i < 7; $i++) $sv7 += (float) ($sv[date('Y-m-d', strtotime("-{$i} days"))] ?? 0);
$money = fn ($v) => '$' . number_format((float) $v, $v > 0 && $v < 0.01 ? 4 : 2);
$lab = fn ($t) => COST_LABEL[$t] ?? [$t, ''];
$max = max(0.0001, max($tot));
$bnD = fn ($d) => date('j M', strtotime($d));
// 💡 the biggest spender (7 days)
$tip = ''; if ($sum7 > 0) { $k = array_key_first($per7); $sh = $per7[$k] / $sum7; if ($sh >= 0.3) $tip = 'গত ৭ দিনের খরচের ' . round($sh * 100) . '% গেছে "' . $lab($k)[0] . '"-এ। এখানে কমালে সবচেয়ে বেশি বাঁচবে।'; }
page_start('AI খরচ (Costs)', 'costs', $admin);
?>
<style>
.co{display:flex;flex-direction:column;gap:14px;max-width:820px}
.co-k{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:10px}
.co-k div{background:#111a3a;border:1px solid #24305e;border-radius:14px;padding:12px 14px}.co-k b{display:block;font-size:26px;margin:2px 0}
.co-m{font-size:13px;opacity:.75;line-height:1.5}
.co-c{background:#111a3a;border:1px solid #24305e;border-radius:14px;padding:12px 14px}.co-c h3{margin:0 0 10px;font-size:15px}
.co-ch{display:flex;align-items:flex-end;gap:5px;height:120px}.co-ch div{flex:1;display:flex;flex-direction:column;justify-content:flex-end;align-items:center;height:100%;font-size:10px;opacity:.9}
.co-ch i{display:block;width:100%;background:#7c74e0;border-radius:4px 4px 0 0;min-height:2px}.co-ch .t i{background:#a5b4fc}
.co-x{display:flex;justify-content:space-between;font-size:11px;opacity:.6;margin-top:4px}
.co-r{display:flex;gap:10px;align-items:center;padding:9px 0;border-bottom:1px solid #1e2a52}.co-r:last-child{border-bottom:0}
.co-r .n{flex:1;min-width:0}.co-r .bar{height:7px;border-radius:4px;background:#7c74e0;margin-top:5px}
.co-r .v{text-align:right;white-space:nowrap}.co-r .v b{font-size:16px}
.co-tip{background:#3a2f0b;border:1px solid #a16207;color:#fde68a;border-radius:12px;padding:10px 12px;font-size:14px}
.co-ai{display:flex;justify-content:space-between;gap:8px;padding:8px 0;border-bottom:1px solid #1e2a52;font-size:14px;flex-wrap:wrap}.co-ai:last-child{border-bottom:0}
</style>
<div class="co">
  <div class="co-k">
    <div><span class="co-m">আজ মোট</span><b><?= $money($todayUsd) ?></b><span class="co-m">এজেন্টের সীমা <?= $money($limit) ?>/দিন<?= $limit > 0 ? ' · ব্যবহার ' . min(999, round($agToday / $limit * 100)) . '%' : '' ?></span></div>
    <div><span class="co-m">গত ৭ দিন</span><b><?= $money($sum7) ?></b><span class="co-m">মাসে আনুমানিক <?= $money($month) ?></span></div>
    <div><span class="co-m">🧠 ক্যাশে বাঁচল আজ</span><b style="color:#4ade80"><?= $money($svToday) ?></b><span class="co-m">গত ৭ দিনে <?= $money($sv7) ?> · মান একই</span></div>
    <div><span class="co-m">গত ১৪ দিন</span><b><?= $money($sum14) ?></b><span class="co-m">দিনে গড়ে <?= $money($sum14 / max(1, count(array_filter($tot)))) ?></span></div>
  </div>

  <?php if ($tip): ?><div class="co-tip">💡 <?= e($tip) ?></div><?php endif; ?>

  <section class="co-c"><h3>📊 ১৪ দিন — প্রতিদিনের খরচ</h3>
    <div class="co-ch"><?php $i = 0; foreach ($tot as $d => $v): $i++; ?><div class="<?= $i === count($tot) ? 't' : '' ?>" title="<?= e($bnD($d) . ': ' . $money($v)) ?>"><?= $v > 0 ? e(number_format($v, $v < 1 ? 2 : 1)) : '' ?><i style="height:<?= round($v / $max * 100) ?>%"></i></div><?php endforeach; ?></div>
    <div class="co-x"><span><?= e($bnD(array_key_first($tot))) ?></span><span>আজ</span></div>
  </section>

  <section class="co-c"><h3>🧾 কোন কাজে কত খরচ</h3>
    <?php if (!$jobs): ?><div class="co-m">এখনো কোনো খরচ রেকর্ড হয়নি।</div><?php endif; ?>
    <?php $mx = max(0.0001, max(array_merge([0], array_map(fn ($t) => $today[$t]['usd'] ?? 0, $jobs), array_values($per7)))); foreach ($jobs as $t): [$name, $what] = $lab($t); $td = $today[$t] ?? null; ?>
    <div class="co-r">
      <div class="n"><div><b><?= e($name) ?></b></div>
        <div class="co-m"><?= e($what) ?><?= $td && $td['model'] !== '' ? ' · ' . e($td['model']) : '' ?><?= $td ? ' · আজ ' . (int) $td['calls'] . ' বার' : '' ?></div>
        <div class="bar" style="width:<?= max(1, round((($td['usd'] ?? 0) ?: ($per7[$t] ?? 0) / 7) / $mx * 100)) ?>%"></div></div>
      <div class="v"><b><?= $money($td['usd'] ?? 0) ?></b><div class="co-m">৭ দিনে <?= $money($per7[$t] ?? 0) ?></div></div>
    </div>
    <?php endforeach; ?>
  </section>

  <?php if (defined('ZC_AI')): $S = zc_ai_state(); ?>
  <section class="co-c"><h3>💬 কমেন্টের AI — আজ কে কত লিখল</h3>
    <?php foreach (ZC_AI + ['claude' => ['label' => '🤖 Claude (শেষ ভরসা)', 'free' => false]] as $p => $P): $s = $S[$p] ?? []; $n = ($s['day'] ?? '') === date('Y-m-d') ? (int) ($s['ok'] ?? 0) * 10 : 0; $rest = (int) ($s['rest'] ?? 0); $hasKey = $p === 'claude' || zc_ai_key($p) !== ''; ?>
    <div class="co-ai"><span><?= e($P['label']) ?></span><span class="co-m">
      <?= $hasKey ? '~' . $n . 'টা রিপ্লাই' : 'key নেই' ?><?= !$P['free'] && ($s['usd'] ?? 0) > 0 ? ' · ' . $money($s['usd']) : '' ?>
      <?= $hasKey && $rest > time() ? ' · ⏸ বিশ্রামে, ' . e(date('g:i A', $rest)) . ' পর্যন্ত' : ($hasKey && $p !== 'claude' ? ' · চলছে' : '') ?></span></div>
    <?php endforeach; ?>
    <div class="co-m" style="margin-top:6px">ফ্রিগুলোর কোনো খরচ নেই। <a href="comments.php">কমেন্ট পেজে</a> key আর ক্রম ঠিক করো।</div>
  </section>
  <?php endif; ?>

  <div class="co-m">খরচগুলো আনুমানিক — টোকেন গুনে প্যানেলে লেখা দাম দিয়ে হিসাব করা। আসল বিল দেখতে AI কোম্পানির নিজের পেজ দেখো। Ask Claude আর ছবি বানানোর দিন-অনুযায়ী হিসাব আজ থেকে জমা হচ্ছে।</div>
</div>
<?php page_end();
