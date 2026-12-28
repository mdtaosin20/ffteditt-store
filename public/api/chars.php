<?php
// 🧍 the characters switched on for one game: /api/chars.php?game=cupkick
require __DIR__ . '/../_boot.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$g = (string) ($_GET['game'] ?? '');
echo json_encode(['chars' => isset(CH_GAMES[$g]) ? array_merge(bl_for_game($g), ch_for_game($g)) : []], JSON_UNESCAPED_UNICODE);   // 🧱 block characters first
