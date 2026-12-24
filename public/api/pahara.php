<?php
// 🛡️ Pahara API — the VPS program (k = VPS key) and the FFT Pahara phone app (k = app key). Read-only for the system:
// nothing here posts, deletes or changes a video; it only reads the checks and stores the watchman's own settings.
require __DIR__ . '/../_boot.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$k = (string) ($_GET['k'] ?? ($_SERVER['HTTP_X_PAHARA_KEY'] ?? ''));
$who = hash_equals(ph_token('vps'), $k) ? 'vps' : (hash_equals(ph_token('app'), $k) ? 'app' : '');
if ($who === '') { http_response_code(403); exit(json_encode(['error' => 'wrong key'])); }
$do = (string) ($_GET['do'] ?? 'status');
$in = json_decode((string) file_get_contents('php://input'), true); $in = is_array($in) ? $in : [];
$out = function (array $a) { echo json_encode($a, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); exit; };

if ($who === 'vps') {
    setting_set('ph_vps_seen', (string) time());
    if ($do === 'poll') {   // every minute: new alerts since the last one, the phones to send them to, and the auto-check address
        $pub = preg_replace('/[^A-Za-z0-9_\-]/', '', (string) ($_GET['vapid'] ?? ''));
        if ($pub !== '' && strlen($pub) > 60 && $pub !== (string) setting_get('ph_vapid')) setting_set('ph_vapid', $pub);
        if (isset($_GET['down'])) setting_set('ph_vps_down', (string) max(0, (int) $_GET['down']));   // minutes the site did not answer (last 24 h, from the VPS)
        $s = ph_run();
        $since = (int) ($_GET['since'] ?? 0);
        $ev = array_values(array_filter($s['events'], fn ($e) => $e['id'] > $since && $e['push']));
        $out(['ok' => true, 'last' => $s['next'] - 1, 'events' => $since ? $ev : [],   // the very first poll only learns where the list is (no flood of old alerts)
            'subs' => array_values(ph_subs()), 'cron' => 'https://' . bp_host() . '/api/bptick.php?k=' . bp_token(), 'app' => 'https://' . bp_host() . '/pahara/',
            'job' => ph_frame_job(), 'drip' => function_exists('zc_drip_left') ? zc_drip_left() : 0]);
    }
    if ($do === 'frames') $out(ph_frames_in($in));   // 🎞️ the frames the VPS cut
    if ($do === 'drip') $out(zc_drip_one());          // 💬 one queued reply, now
    if ($do === 'backup') {                            // 💾 the nightly backup (a zip, streamed)
        @set_time_limit(300); $f = ph_backup_zip();
        if (!$f) { http_response_code(500); $out(['error' => 'zip failed']); }
        header('Content-Type: application/zip'); header('Content-Length: ' . filesize($f)); header('Content-Disposition: attachment; filename="ffteditt-' . date('Y-m-d') . '.zip"');
        readfile($f); @unlink($f); exit;
    }
    if ($do === 'backup_done') { setting_set('ph_backup', json_encode(['at' => time(), 'size' => (int) ($in['size'] ?? 0), 'kept' => (int) ($in['kept'] ?? 0)])); $out(['ok' => true]); }
    if ($do === 'unsub') { ph_sub_del((string) ($in['endpoint'] ?? '')); $out(['ok' => true]); }
    $out(['error' => 'unknown']);
}

// 📱 the app
if ($do === 'ev') {   // the Android app, every minute: only the new alerts (a few bytes when nothing happened)
    $s = ph_run(); $since = max(0, (int) ($_GET['since'] ?? 0));
    $ev = array_values(array_filter($s['events'], fn ($e) => $e['id'] > $since && $e['push']));
    $out(['ok' => true, 'last' => $s['next'] - 1, 'events' => $since ? array_slice($ev, -10) : [], 'open' => count($s['open'])]);
}
if ($do === 'status') {
    $s = ph_run(!empty($_GET['fresh']));
    $out(['ok' => true, 'checks' => $s['checks'], 'stats' => $s['stats'], 'checked' => $s['checked'], 'open' => count($s['open']),
        'events' => array_reverse(array_slice($s['events'], -80)), 'cfg' => ph_cfg(), 'vapid' => (string) (setting_get('ph_vapid') ?? ''),
        'vps_seen' => (int) (setting_get('ph_vps_seen') ?? 0), 'subs' => count(ph_subs()), 'now' => time()]);
}
if ($do === 'sub') $out(['ok' => ph_sub_add((array) ($in['sub'] ?? $in))]);
if ($do === 'unsub') { ph_sub_del((string) ($in['endpoint'] ?? '')); $out(['ok' => true]); }
if ($do === 'cfg') $out(['ok' => true, 'cfg' => ph_cfg_save($in)]);
if ($do === 'test') {   // a test notification: the VPS picks it up within a minute
    $s = ph_state(); ph_event($s, ['lvl' => 'test', 'title' => '📨 টেস্ট বার্তা', 'body' => 'নোটিফিকেশন ঠিকমতো আসছে ✅ (' . ph_clock(time()) . ')'], true); ph_save($s);
    $out(['ok' => true]);
}
$out(['error' => 'unknown']);
