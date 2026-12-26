<?php
// 🛡️ Pahara (watchman): what it sees right now, the VPS install command and the phone app link.
require __DIR__ . '/../_boot.php';
$admin = require_login();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $a = (string) ($_POST['a'] ?? '');
    if ($a === 'newvps') ph_new_token('vps');
    if ($a === 'newapp') { ph_new_token('app'); gb_store('ph_subs', []); }
    if ($a === 'recheck') ph_run(true);
    header('Location: pahara.php' . ($a === 'newvps' ? '#vps' : ($a === 'newapp' ? '#app' : ''))); exit;
}
$s = ph_run(); $cfg = ph_cfg();
$seen = (int) (setting_get('ph_vps_seen') ?? 0); $vAge = $seen ? time() - $seen : PHP_INT_MAX;
$cmd = 'curl -fsSL https://' . bp_host() . '/pahara/vps-install.sh | bash -s -- ' . ph_token('vps');
$appUrl = 'https://' . bp_host() . '/pahara/#t=' . ph_token('app');
$subs = count(ph_subs());
$st = ['ok' => ['ph-ok', 'ঠিক আছে'], 'warn' => ['ph-warn', ''], 'bad' => ['ph-bad', '']];
page_start('Pahara', 'pahara', $admin);
?>
<style>
.ph-h1{font-size:24px;margin:4px 0 2px}.ph-sub{color:#9fb0d6;margin:0 0 12px}
.ph-k{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px;margin:0 0 14px}.ph-k>div{background:#111a3a;border:1px solid #24305e;border-radius:12px;padding:10px 12px}
.ph-k small{display:block;color:#9fb0d6;font-size:12px}.ph-k b{font-size:19px}
.ph-c{background:#111a3a;border:1px solid #24305e;border-radius:14px;padding:14px 16px;margin-bottom:14px}
.ph-c h3{margin:0 0 8px;font-size:16px}
.ph-r{display:flex;justify-content:space-between;align-items:center;gap:10px;padding:8px 0;border-bottom:1px solid #1d2747;font-size:14px}.ph-r:last-child{border-bottom:0}
.ph-pill{font-size:12px;padding:3px 9px;border-radius:999px;font-weight:700;white-space:nowrap}
.ph-ok{background:#0f3d25;color:#4ade80}.ph-warn{background:#4a3410;color:#fbbf24}.ph-bad{background:#4a1418;color:#f87171}
.ph-cmd{display:flex;gap:8px;align-items:stretch;margin:8px 0}.ph-cmd code{flex:1;min-width:0;background:#0b1024;border:1px solid #2a3a6a;border-radius:10px;padding:10px;font-size:12.5px;overflow-x:auto;white-space:nowrap;color:#a5f3fc}
.ph-btn{background:#2563eb;color:#fff;border:0;border-radius:10px;padding:9px 14px;font-weight:700;font-size:14px;cursor:pointer;text-decoration:none;display:inline-block}
.ph-btn.g{background:#1e2a4a;border:1px solid #33406a}.ph-btn.big{padding:13px 18px;font-size:16px}
.ph-n{color:#9fb0d6;font-size:13px;line-height:1.6;margin:6px 0}.ph-n b{color:#e5e7eb}
.ph-al{background:#0d1530;border-radius:10px;padding:8px 11px;margin:6px 0;font-size:13px;border-left:4px solid #64748b;white-space:pre-line}
.ph-al.bad,.ph-al.down{border-color:#ef4444}.ph-al.warn{border-color:#f59e0b}.ph-al.ok{border-color:#22c55e}.ph-al.report{border-color:#3b82f6}.ph-al.test{border-color:#a855f7}
.ph-al .t{float:right;color:#7f8db0;font-size:11.5px}
@media(max-width:640px){.ph-k{grid-template-columns:1fr}}
</style>
<h1 class="ph-h1">🛡️ পাহারাদার</h1>
<p class="ph-sub">সব কিছু ঠিক চলছে কিনা প্রতি ৫ মিনিটে দেখে, আর কোথাও ভুল হলে <b>FFT Pahara</b> অ্যাপে নোটিফিকেশন পাঠায়। নিজে কিছু বদলায় না — শুধু দেখে আর জানায়।</p>

<div class="ph-k">
  <div><small>🖥️ VPS</small><b style="color:<?= $vAge < 300 ? '#4ade80' : '#f87171' ?>"><?= $vAge < 300 ? 'চালু' : ($seen ? 'সাড়া নেই' : 'যুক্ত হয়নি') ?></b><small><?= $seen ? 'শেষ খবর: ' . e(ph_clock($seen)) : 'নিচে ধাপ ১ করো' ?></small></div>
  <div><small>⏱ অটো চেক</small><b><?= !empty($s['stats']['last_tick']) ? e(ph_clock((int) $s['stats']['last_tick'])) : '—' ?></b><small>আজ চলেছে <?= e(ph_bn((int) ($s['stats']['ticks'] ?? 0))) ?> বার</small></div>
  <div><small>🚨 খোলা সতর্কতা</small><b style="color:<?= count($s['open']) ? '#fbbf24' : '#4ade80' ?>"><?= e(ph_bn(count($s['open']))) ?>টা</b><small>📱 যুক্ত ফোন: <?= e(ph_bn($subs)) ?>টা</small></div>
</div>

<div class="ph-c">
  <h3>✅ এখনকার যাচাই <span class="ph-n">(<?= e(ph_clock((int) $s['checked'])) ?>)</span></h3>
  <?php foreach ($s['checks'] as $c): ?>
    <div class="ph-r"><span><?= e($c['label']) ?></span><span class="ph-pill <?= $st[$c['state']][0] ?>"><?= e($c['note']) ?></span></div>
  <?php endforeach; ?>
  <form method="post" style="margin-top:10px"><?= csrf_field() ?><input type="hidden" name="a" value="recheck"><button class="ph-btn g">🔄 এখনই আবার যাচাই করো</button></form>
</div>

<div class="ph-c" id="vps">
  <h3>🖥️ ধাপ ১ — VPS-এ পাহারাদার বসাও (একবারই)</h3>
  <p class="ph-n">Termux খোলো → <b>ssh root@তোমার-VPS-IP</b> দিয়ে VPS-এ ঢোকো → নিচের পুরো লাইনটা কপি করে পেস্ট করো → Enter। ১–২ মিনিট লাগবে, শেষে <b>✅ FFT Pahara is running</b> দেখাবে।</p>
  <?php $vv = (int) (setting_get('ph_vps_ver') ?? 0); if ($seen && $vv < 3): ?><p class="ph-n" style="color:#fbbf24"><b>⬆️ VPS-এর প্রোগ্রাম পুরনো</b> — নিচের লাইনটা VPS-এ আরেকবার চালাও (key একই থাকবে)। নতুনটায়: কমেন্টের রিপ্লাই পাঠানো, আর শেষের ১ সেকেন্ড আগের ছবি।</p><?php elseif ($seen): ?><p class="ph-n">✅ VPS-এর প্রোগ্রাম নতুন (সংস্করণ <?= $vv ?>)</p><?php endif; ?>
  <div class="ph-cmd"><code id="phCmd"><?= e($cmd) ?></code><button class="ph-btn" type="button" onclick="phCopy('phCmd', this)">📋 কপি</button></div>
  <p class="ph-n">⚠️ এই লাইনে VPS-এর গোপন key আছে — কাউকে দিও না, চ্যাটেও না। ভুল করে কোথাও চলে গেলে নিচের বাটনে নতুন key বানাও, তারপর নতুন লাইনটা VPS-এ আবার চালাও (পুরনোটা কাজ করা বন্ধ করবে)।</p>
  <form method="post" onsubmit="return confirm('নতুন VPS key বানাব? পুরনো key আর কাজ করবে না — নতুন লাইনটা VPS-এ আবার চালাতে হবে।')"><?= csrf_field() ?><input type="hidden" name="a" value="newvps"><button class="ph-btn g">🔁 নতুন VPS key</button></form>
  <p class="ph-n">VPS চালু থাকলে যা করে: ⏱ অটো চেক <b>প্রতি মিনিটে</b> · 🎞️ নতুন ভিডিওর ছবি কাটা (হোস্টিংয়ে ffmpeg লাগে না) · 💬 কমেন্টের রিপ্লাই একটা একটা করে পাঠানো · 💾 প্রতি রাত ৩:৩০ AM-এ ব্যাকআপ (শেষ ৭টা থাকে) · 🔴 সাইট বন্ধ হলে জানানো। VPS বন্ধ থাকলে এগুলো আগের মতো হোস্টিং নিজেই করে। cPanel-এর ১০ মিনিটের cron-টা যেমন আছে থাকুক — ব্যাকআপ হিসেবে।</p>
  <p class="ph-n">⚠️ আগে একবার ইনস্টল করে থাকলে, নতুন কাজগুলোর জন্য উপরের লাইনটা VPS-এ <b>আরেকবার চালাও</b> (key বদলায় না, শুধু প্রোগ্রাম নতুন হয়)।</p>
</div>

<div class="ph-c" id="app">
  <h3>📱 ধাপ ২ — ফোনে FFT Pahara অ্যাপ</h3>
  <p class="ph-n">এই পেজটা <b>তোমার ফোনের Chrome-এ</b> খুলে নিচের বাটন চাপো → অ্যাপ খুলবে → Chrome-এর মেনু <b>⋮ → Install app</b> (বা “Add to Home screen”) → তারপর অ্যাপের <b>⚙️ সেটিং → 🔔 নোটিফিকেশন চালু করো</b>।</p>
  <a class="ph-btn big" href="<?= e($appUrl) ?>" target="_blank" rel="noopener">📱 এই ফোনে অ্যাপ খোলো</a>
  <p class="ph-n"><b>📲 APK অ্যাপ বসানো থাকলে:</b> এই পেজ ফোনে খুলে নিচের বাটন চাপো → অ্যাপ নিজেই কানেক্ট হয়ে যাবে। না হলে <b>📋 লিংক কপি</b> করে অ্যাপের কানেক্ট পেজে পেস্ট করো।</p>
  <a class="ph-btn big" href="<?= e('intent://connect?site=' . rawurlencode('https://' . bp_host()) . '&t=' . ph_token('app') . '#Intent;scheme=fftpahara;package=store.ffteditt.pahara;end') ?>">📲 APK অ্যাপে কানেক্ট করো</a>
  <button type="button" class="ph-btn g" onclick="navigator.clipboard.writeText(<?= e(json_encode($appUrl)) ?>).then(()=>{this.textContent='✅ কপি হয়েছে'})">📋 কানেক্ট লিংক কপি</button>
  <p class="ph-n">⚠️ এই বাটনের লিংকেও গোপন key আছে — লিংকটা কাউকে পাঠিও না। ফোন হারালে নিচের বাটনে নতুন key বানাও (পুরনো ফোন সাথে সাথে বাদ পড়বে)।</p>
  <form method="post" onsubmit="return confirm('নতুন অ্যাপ key বানাব? এখন যুক্ত থাকা সব ফোন বাদ পড়বে — আবার এই বাটন দিয়ে যুক্ত করতে হবে।')"><?= csrf_field() ?><input type="hidden" name="a" value="newapp"><button class="ph-btn g">🔁 নতুন অ্যাপ key</button></form>
</div>

<div class="ph-c">
  <h3>🔔 সাম্প্রতিক সতর্কতা</h3>
  <?php $ev = array_reverse(array_slice($s['events'], -15)); if (!$ev): ?><p class="ph-n">এখনো কোনো সতর্কতা নেই 🎉</p><?php endif; ?>
  <?php foreach ($ev as $e): ?>
    <div class="ph-al <?= e($e['lvl']) ?>"><span class="t"><?= e(date('j M, g:i A', (int) $e['at'])) ?></span><b><?= e($e['title']) ?></b>
<?= e($e['body']) ?></div>
  <?php endforeach; ?>
  <p class="ph-n">সকালের রিপোর্ট: <?= $cfg['report'] ? e(date('g:i A', strtotime('2000-01-01 ' . $cfg['report_at']))) : 'বন্ধ' ?> · কোন সতর্কতা আসবে, সেটা অ্যাপের ⚙️ সেটিং থেকে বদলাও।</p>
</div>
<script>
function phCopy(id, b) {
  const t = document.getElementById(id).textContent; const done = () => { const o = b.textContent; b.textContent = '✅ কপি হয়েছে'; setTimeout(() => { b.textContent = o; }, 1800); };
  if (navigator.clipboard) navigator.clipboard.writeText(t).then(done).catch(() => fb()); else fb();
  function fb() { const ta = document.createElement('textarea'); ta.value = t; ta.style.cssText = 'position:fixed;opacity:0'; document.body.appendChild(ta); ta.select(); try { document.execCommand('copy'); done(); } catch (_) {} ta.remove(); }
}
</script>
<?php page_end();
