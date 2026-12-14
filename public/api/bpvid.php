<?php
// 📤 Auto Upload: Buffer fetches a video from here (/api/bpvid.php/<id>-<sig>.mp4 — signed per video; resumable with Range).
require __DIR__ . '/../_boot.php';
$p = (string) ($_SERVER['PATH_INFO'] ?? ($_GET['v'] ?? ''));
if (!preg_match('#^/?(b[a-f0-9]{10})-([a-f0-9]{32})\.(mp4|mov|m4v|webm)$#', $p, $m) || !hash_equals(bp_sig($m[1]), $m[2])) { http_response_code(403); exit('not allowed'); }
$v = null; foreach (bp_list() as $x) if ($x['id'] === $m[1]) $v = $x;
if (!$v || !is_file($f = bp_file($v))) { http_response_code(404); exit('no video'); }
@set_time_limit(0);
while (ob_get_level()) ob_end_clean();
$size = filesize($f); $start = 0; $end = $size - 1;
header('Accept-Ranges: bytes');
header('Content-Type: ' . ['mp4' => 'video/mp4', 'm4v' => 'video/mp4', 'mov' => 'video/quicktime', 'webm' => 'video/webm'][$v['ext']]);
header('Content-Disposition: inline; filename="' . $v['id'] . '.' . $v['ext'] . '"');
header('Cache-Control: no-store');
if (preg_match('/^bytes=(\d*)-(\d*)$/', (string) ($_SERVER['HTTP_RANGE'] ?? ''), $r) && ($r[1] !== '' || $r[2] !== '')) {
    if ($r[1] === '') { $start = max(0, $size - (int) $r[2]); } else { $start = (int) $r[1]; if ($r[2] !== '') $end = min($end, (int) $r[2]); }
    if ($start > $end || $start >= $size) { http_response_code(416); header("Content-Range: bytes */{$size}"); exit; }
    http_response_code(206);
    header("Content-Range: bytes {$start}-{$end}/{$size}");
}
header('Content-Length: ' . ($end - $start + 1));
if ($_SERVER['REQUEST_METHOD'] === 'HEAD') exit;
$fh = fopen($f, 'rb'); fseek($fh, $start); $left = $end - $start + 1;
while ($left > 0 && !feof($fh) && !connection_aborted()) { $chunk = fread($fh, (int) min(1048576, $left)); echo $chunk; flush(); $left -= strlen($chunk); }
fclose($fh);
