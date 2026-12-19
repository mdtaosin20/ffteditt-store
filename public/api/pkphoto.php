<?php
// 👥 Player Kick: one player's photo
require __DIR__ . '/../_boot.php';
$id = (string) ($_GET['id'] ?? '');
$d = pk_load();
if (!pk_id_ok($id) || !isset($d['photos'][$id]) || !is_file($f = pk_dir('photos') . "/{$id}.jpg")) { http_response_code(404); exit; }
header('Content-Type: ' . ($d['photos'][$id]['type'] ?? 'image/jpeg'));
header('Content-Length: ' . filesize($f));
header('Cache-Control: public, max-age=31536000, immutable');   // the URL carries the version (?v=)
readfile($f);
