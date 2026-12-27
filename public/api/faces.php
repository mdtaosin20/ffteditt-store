<?php
// 😀 the expression faces for the games (Admin → Faces): {"faces":{"normal":[url…],"kick":[…],…}}
require __DIR__ . '/../_boot.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
echo json_encode(['faces' => fc_for_game()], JSON_UNESCAPED_SLASHES);
