<?php
// 📤 Auto Upload: cPanel → Cron Jobs calls this every 10 minutes (the key is shown on the Auto Upload page).
require __DIR__ . '/../_boot.php';
header('Content-Type: text/plain; charset=utf-8');
if (!hash_equals(bp_token(), (string) ($_GET['k'] ?? ($argv[1] ?? '')))) { http_response_code(403); exit('no'); }
@set_time_limit(120);
echo implode("\n", bp_tick(90)) ?: 'ok';
