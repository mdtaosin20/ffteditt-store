<?php
// 🧍 one character model for the games (public: the games need it)
require __DIR__ . '/../_boot.php';
$id = (string) ($_GET['id'] ?? '');
$c = preg_match('/^c[a-f0-9]{10}$/', $id) ? ch_find($id) : null;
if (!$c || !is_file($f = ch_file($c))) { http_response_code(404); exit('no character'); }
if (($_GET['thumb'] ?? '') === '1') {
    $t = ch_dir('thumbs') . "/{$id}.png";
    if (!is_file($t)) { http_response_code(404); exit; }
    header('Content-Type: image/png'); header('Cache-Control: public, max-age=86400'); readfile($t); exit;
}
header('Content-Type: ' . ($c['ext'] === 'glb' ? 'model/gltf-binary' : 'model/gltf+json'));
header('Content-Length: ' . filesize($f));
header('Cache-Control: public, max-age=86400');
header('Access-Control-Allow-Origin: *');
readfile($f);
