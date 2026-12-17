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
echo implode("\n", $log) ?: 'ok';
