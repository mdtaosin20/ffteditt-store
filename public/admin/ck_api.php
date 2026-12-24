<?php
// 🛡️ Club Kick: save the clubs and their logos (owner only — the admin page calls this)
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
if ($do === 'roster') {
    $r = ck_clean_roster((array) ($in['clubs'] ?? []));
    if (count(array_filter($r, fn ($c) => $c['on'])) < 2) { echo json_encode(['error' => 'অন্তত ২টা ক্লাব চালু রাখো।']); exit; }
    $d = ck_load(); $d['roster'] = $r;
    $ids = array_flip(array_column($r, 'id'));
    foreach (array_keys($d['logos']) as $id) if (!isset($ids[$id])) { @unlink(ck_dir('logos') . "/{$id}.img"); unset($d['logos'][$id]); }   // a deleted club takes its logo with it
    ck_save($d); $ok();
}
if ($do === 'reset') {   // the 12 clubs from the start again (uploaded logos of those clubs stay)
    $d = ck_load(); $def = ck_defaults(); $keep = array_flip(array_column($def, 'id'));
    foreach (array_keys($d['logos']) as $id) if (!isset($keep[$id])) { @unlink(ck_dir('logos') . "/{$id}.img"); unset($d['logos'][$id]); }
    $d['roster'] = $def; ck_save($d); $ok();
}
if ($do === 'logo') {
    $id = (string) ($in['id'] ?? ''); $data = (string) ($in['data'] ?? '');
    $bytes = base64_decode(preg_replace('#^data:image/[a-z]+;base64,#', '', $data), true);
    $e = $bytes === false ? 'এটা ছবি না।' : ck_put_logo($id, $bytes);
    if ($e) { echo json_encode(['error' => $e]); exit; }
    $ok(['v' => ck_load()['logos'][$id]['v'] ?? 0]);
}
if ($do === 'dellogo') { ck_del_logo((string) ($in['id'] ?? '')); $ok(); }
echo json_encode(['error' => 'Unknown action']);
