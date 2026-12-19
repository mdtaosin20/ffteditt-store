<?php
// ✨ Player Kick → realistic photo of an invented player (owner only; the OpenAI key never leaves the server)
require __DIR__ . '/../_boot.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if (!current_admin()) { http_response_code(403); echo json_encode(['error' => 'Log in to the admin panel first.']); exit; }
$host = (string) ($_SERVER['HTTP_HOST'] ?? '');
$from = (string) parse_url((string) ($_SERVER['HTTP_ORIGIN'] ?? $_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_HOST);
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || $from === '' || strcasecmp($from, preg_replace('/:\d+$/', '', $host)) !== 0) { http_response_code(403); echo json_encode(['error' => 'Not allowed.']); exit; }
$in = json_decode((string) file_get_contents('php://input'), true) ?: [];
$do = (string) ($in['do'] ?? '');
if ($do === 'status') { echo json_encode(['key' => ig_key() !== '', 'spent' => (float) (setting_get('img_spend') ?? 0)]); exit; }
if ($do === 'key') {
    $k = trim((string) ($in['key'] ?? ''));
    if (strlen($k) < 20 || preg_match('/\s/', $k)) { echo json_encode(['error' => 'That key looks wrong — copy it again from platform.openai.com.']); exit; }
    setting_set('img_key_openai', $k); echo json_encode(['ok' => true]); exit;
}
if ($do === 'gen') {
    @set_time_limit(200);
    echo json_encode(ig_generate((string) ($in['desc'] ?? ''), (int) ($in['n'] ?? 3))); exit;
}
echo json_encode(['error' => 'Unknown action']);
