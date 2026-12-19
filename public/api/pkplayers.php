<?php
// 👥 Player Kick: the players and which of them have a photo (read by the game on every phone)
require __DIR__ . '/../_boot.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$d = pk_load();
echo json_encode(['roster' => $d['roster'], 'photos' => (object) array_map(fn ($p) => ['v' => (int) $p['v'], 'ai' => !empty($p['ai'])], $d['photos'])], JSON_UNESCAPED_UNICODE);
