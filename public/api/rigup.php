<?php
// 🦴 The Rig Studio app sends finished characters here (Admin → Characters shows the key the app needs).
// POST key + do=ping | begin(name,size[,cid]) | part(id,off,blob). Small pieces, so any hosting upload limit is fine.
require __DIR__ . '/../_boot.php';
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') exit;
$json = function (array $a, int $code = 200) { http_response_code($code); echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; };
if ($_SERVER['REQUEST_METHOD'] !== 'POST') $json(['error' => 'POST only'], 405);
$key = (string) ($_POST['key'] ?? '');
$real = (string) setting_get('rig_key');
if (strlen($real) < 20 || !hash_equals($real, $key)) { usleep(400000); $json(['error' => 'Wrong key — copy it again from Admin → Characters → 🦴 Rig Studio key'], 403); }
$do = (string) ($_POST['do'] ?? ''); $id = (string) ($_POST['id'] ?? '');
if ($do === 'ping') $json(['ok' => true, 'chars' => count(ch_list())]);
if ($do === 'begin') {
    $name = mb_substr(trim((string) ($_POST['name'] ?? 'character.glb')), 0, 80); $size = (int) ($_POST['size'] ?? 0);
    if (!preg_match('/\.glb$/i', $name)) $name .= '.glb';
    if ($size <= 0 || $size > 30 * 1048576) $json(['error' => 'The character must be smaller than 30 MB.'], 400);
    $cid = (string) ($_POST['cid'] ?? ''); if (!preg_match('/^c[a-z0-9]{6,20}$/', $cid) || !ch_find($cid)) $cid = '';
    $up = 'u' . bin2hex(random_bytes(5));
    file_put_contents(ch_dir('parts') . "/{$up}.json", json_encode(['name' => $name, 'size' => $size, 'ext' => 'glb', 'cid' => $cid]));
    $json(['id' => $up]);
}
if ($do === 'part') {
    if (!preg_match('/^u[a-f0-9]{10}$/', $id) || !is_file($meta = ch_dir('parts') . "/{$id}.json")) $json(['error' => 'Unknown upload'], 400);
    $m = json_decode((string) file_get_contents($meta), true); $part = ch_dir('parts') . "/{$id}.part";
    $off = (int) ($_POST['off'] ?? -1); clearstatcache(); $have = is_file($part) ? filesize($part) : 0;
    if ($off !== $have) $json(['error' => 'wrong piece', 'have' => $have], 409);
    $f = $_FILES['blob'] ?? null;
    if (!$f || $f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name']) || $f['size'] > 8 * 1048576) $json(['error' => 'The piece did not arrive (the hosting may allow smaller pieces)'], 400);
    file_put_contents($part, file_get_contents($f['tmp_name']), FILE_APPEND | LOCK_EX);
    clearstatcache(); $have = filesize($part);
    if ($have < (int) $m['size']) $json(['have' => $have]);
    @unlink($meta);
    if ($err = ch_valid($part, 'glb')) { @unlink($part); $json(['error' => $err], 400); }
    $studio = ch_studio_meta($part);
    $l = ch_list(); $k = null;
    if ($m['cid'] !== '') foreach ($l as $i => $c) if ($c['id'] === $m['cid']) $k = $i;
    if ($k !== null) {   // the same character again: new file, the panel settings stay
        $c = &$l[$k]; @unlink(ch_file($c)); $c['ext'] = 'glb'; rename($part, ch_file($c)); $c['size'] = $have; $c['ver'] = time();
        if ($studio) ch_apply_studio($c, $studio);
        $name = $c['name']; $cid = $c['id']; unset($c); ch_save($l);
    } else {
        $cid = 'c' . bin2hex(random_bytes(5));
        rename($part, ch_dir('files') . "/{$cid}.glb");
        $c = ch_add($cid, 'glb', $m['name'], $have);
        if ($studio) { $l = ch_list(); foreach ($l as &$x) if ($x['id'] === $cid) ch_apply_studio($x, $studio); unset($x); ch_save($l); }
        $name = $c['name'];
    }
    $json(['have' => $have, 'done' => true, 'cid' => $cid, 'name' => $name]);
}
$json(['error' => 'unknown'], 400);
