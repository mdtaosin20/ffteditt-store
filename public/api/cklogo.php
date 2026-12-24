<?php
// 🛡️ Club Kick: one club's logo (uploaded by the owner)
require __DIR__ . '/../_boot.php';
$id = (string) ($_GET['id'] ?? '');
$d = ck_load();
if (!ck_id_ok($id) || !isset($d['logos'][$id]) || !is_file($f = ck_dir('logos') . "/{$id}.img")) { http_response_code(404); exit; }
header('Content-Type: ' . ($d['logos'][$id]['type'] ?? 'image/png'));
header('Content-Length: ' . filesize($f));
header('Cache-Control: public, max-age=31536000, immutable');   // the URL carries the version (?v=)
readfile($f);
