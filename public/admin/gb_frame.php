<?php
// 🖼 a small frame kept from a posted video (Growth Brain → Videos)
require __DIR__ . '/../_boot.php';
require_login();
$id = (string) ($_GET['id'] ?? ''); $i = (int) ($_GET['i'] ?? 0);
if (!preg_match('/^b[a-f0-9]{10}$/', $id) || $i < 0 || $i > 7 || !is_file($f = vi_fdir($id) . "/{$i}.jpg")) { http_response_code(404); exit; }
header('Content-Type: image/jpeg'); header('Cache-Control: private, max-age=604800'); readfile($f);
