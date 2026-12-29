<?php
// 📈 The owner's Trend Watch app sends its YouTube trend report here (Admin → 📈 Trend Watch shows the key).
// Header "X-Trend-Key: <key>".  GET ?do=ping → {"ok":true}.  POST the JSON report (under 3 MB) → {"ok":true,"countries":[…]}.
require __DIR__ . '/../_boot.php';
// (the app may be a web app / WebView: the browser first asks here whether it may send the key header — say yes, the key still decides)
// (whatever page or app asks: its own origin back, any headers it wants to send — a fetch "with credentials" works too)
$origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
if ($origin !== '' && preg_match('#^[a-z][a-z0-9+.-]*://[^\s/]*$|^null$#i', $origin)) { header('Access-Control-Allow-Origin: ' . $origin); header('Access-Control-Allow-Credentials: true'); header('Vary: Origin'); }
else header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
$ask = preg_replace('/[^A-Za-z0-9_, -]/', '', (string) ($_SERVER['HTTP_ACCESS_CONTROL_REQUEST_HEADERS'] ?? ''));
header('Access-Control-Allow-Headers: ' . ($ask !== '' ? $ask : 'X-Trend-Key, Content-Type'));
header('Access-Control-Max-Age: 86400');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }
$json = function (array $a, int $code = 200) { http_response_code($code); echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; };
$key = (string) ($_SERVER['HTTP_X_TREND_KEY'] ?? '');
$real = (string) setting_get('trend_key');
if (strlen($real) < 20 || !hash_equals($real, $key)) { usleep(400000); $json(['error' => 'Wrong key — copy it again from Admin → 📈 Trend Watch'], 403); }
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    // 🔌 the panel shows "connected" from now on
    if (($_GET['do'] ?? '') === 'ping') { setting_set('trend_ping', (string) time()); $L = tr_load(); $json(['ok' => true, 'last_report' => $L['runs'] ? date('c', $L['runs'][0]['at']) : null]); }
    $json(['error' => 'Use ?do=ping, or POST the report'], 400);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') $json(['error' => 'POST only'], 405);
$raw = (string) file_get_contents('php://input', false, null, 0, 3 * 1048576 + 1);
if (strlen($raw) > 3 * 1048576) $json(['error' => 'The report is too big (3 MB at most)'], 413);
$r = json_decode($raw, true);
if (!is_array($r)) $json(['error' => 'The report is not JSON'], 400);
[$countries, $err] = tr_clean($r);
if ($err !== '') $json(['error' => $err], 400);
tr_save($countries, (string) ($r['made_at'] ?? ''), strlen($raw));
if (function_exists('ag_log')) ag_log('did', '📈 Trend Watch থেকে নতুন রিপোর্ট এলো: ' . implode(', ', array_keys($countries)), []);
$json(['ok' => true, 'countries' => array_keys($countries), 'videos' => array_sum(array_map(fn ($c) => count($c['videos']), $countries))]);
