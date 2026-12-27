<?php
// 😀 one face picture (public: the games need it)
require __DIR__ . '/../_boot.php';
$id = (string) ($_GET['id'] ?? '');
if (!preg_match('/^f[a-f0-9]{10}$/', $id) || !is_file($f = fc_file($id))) { http_response_code(404); exit('no face'); }
header('Content-Type: image/png');
header('Content-Length: ' . filesize($f));
header('Cache-Control: public, max-age=604800, immutable');
readfile($f);
