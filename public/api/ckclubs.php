<?php
// 🛡️ Club Kick: the clubs and which of them have a logo (read by the game on every phone)
require __DIR__ . '/../_boot.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$d = ck_load();
echo json_encode(['clubs' => $d['roster'], 'logos' => (object) array_map(fn ($l) => ['v' => (int) $l['v']], $d['logos'])], JSON_UNESCAPED_UNICODE);
