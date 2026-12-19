<?php
// 👥 Player Kick: save players and photos on the website (owner only — the game and the admin page call this)
require __DIR__ . '/../_boot.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if (!current_admin()) { echo json_encode(['error' => 'login']); exit; }
$host = preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? ''));
$from = (string) parse_url((string) ($_SERVER['HTTP_ORIGIN'] ?? $_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_HOST);
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || $from === '' || strcasecmp($from, $host) !== 0) { http_response_code(403); echo json_encode(['error' => 'Not allowed.']); exit; }
$in = json_decode((string) file_get_contents('php://input'), true) ?: [];
$do = (string) ($in['do'] ?? '');
$ok = function (array $x = []) { echo json_encode(['ok' => true] + $x, JSON_UNESCAPED_UNICODE); exit; };
if ($do === 'ping') $ok();
if ($do === 'roster') {
    $r = pk_clean_roster((array) ($in['roster'] ?? []));
    if (count($r) < 6) { echo json_encode(['error' => 'Keep at least 6 players.']); exit; }
    $d = pk_load(); $d['roster'] = $r;
    $ids = array_flip(array_column($r, 'id'));
    foreach (array_keys($d['photos']) as $id) if (!isset($ids[$id])) { @unlink(pk_dir('photos') . "/{$id}.jpg"); unset($d['photos'][$id]); }   // a deleted player takes his photo with him
    pk_save($d); $ok();
}
if ($do === 'photo') {
    $id = (string) ($in['id'] ?? ''); $data = (string) ($in['data'] ?? '');
    $bytes = base64_decode(preg_replace('#^data:image/[a-z]+;base64,#', '', $data), true);
    $e = $bytes === false ? 'This is not a picture.' : pk_put_photo($id, $bytes, !empty($in['ai']));
    if ($e) { echo json_encode(['error' => $e]); exit; }
    $ok(['v' => pk_load()['photos'][$id]['v'] ?? 0]);
}
if ($do === 'delphoto') { pk_del_photo((string) ($in['id'] ?? '')); $ok(); }
echo json_encode(['error' => 'Unknown action']);
