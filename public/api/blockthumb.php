<?php
// 🧱 a block character's small picture (made in Block Studio when it is saved)
require __DIR__ . '/../_boot.php';
$id = (string) ($_GET['id'] ?? '');
if (!preg_match('/^b[a-f0-9]{10}$/', $id) || !is_file($f = bl_dir('thumbs') . "/{$id}.png")) { http_response_code(404); exit; }
header('Content-Type: image/png'); header('Cache-Control: public, max-age=604800'); readfile($f);
