<?php
// 📤 Auto Upload: cPanel → Cron Jobs calls this every 10 minutes (the key is shown on the Auto Upload page).
require __DIR__ . '/../_boot.php';
header('Content-Type: text/plain; charset=utf-8');
if (!hash_equals(bp_token(), (string) ($_GET['k'] ?? ($argv[1] ?? '')))) { http_response_code(403); exit('no'); }
@set_time_limit(240);
$log = bp_tick(60);
$log = array_merge($log, gb_tick(50));
$log = array_merge($log, ag_watch());
$log = array_merge($log, zc_tick());
if (function_exists('ph_tick_count')) ph_tick_count();   // 🛡️ the watchman counts the auto checks
echo implode("\n", $log) ?: 'ok';
// 💧 then the comment replies, one by one a minute or so apart (the cron already has its answer)
ignore_user_abort(true); @set_time_limit(420);
if (function_exists('litespeed_finish_request')) litespeed_finish_request(); elseif (function_exists('fastcgi_finish_request')) fastcgi_finish_request(); else flush();
// with the VPS sending them one by one, nothing waits here — but only if it really does (an old VPS program never sends replies: then the hosting sends them)
if (!(function_exists('ph_vps_active') && ph_vps_active() && time() - (int) (setting_get('ph_vps_drip') ?? 0) < 900)) zc_drip(150);
