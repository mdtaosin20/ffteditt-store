<?php
// 🛡️ Pahara (the watchman): checks the whole system, keeps a list of alerts and a morning report.
// The VPS asks /api/pahara.php every minute and sends new alerts as notifications to the FFT Pahara app (public/pahara/).
// It only WATCHES — it never posts, deletes or changes anything.

function ph_token(string $who): string   // who: 'vps' (the VPS program) or 'app' (the phone app)
{
    $k = 'ph_tok_' . $who; $t = (string) (setting_get($k) ?? '');
    if (strlen($t) < 32) { $t = bin2hex(random_bytes(20)); setting_set($k, $t); }
    return $t;
}
function ph_new_token(string $who): string { setting_set('ph_tok_' . $who, ''); return ph_token($who); }

function ph_cfg(): array
{
    $c = json_decode((string) (setting_get('ph_cfg') ?? ''), true);
    $c = array_merge(['urgent' => true, 'minor' => true, 'report' => true, 'report_at' => '09:00', 'idea' => true, 'quiet' => false], is_array($c) ? $c : []);
    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) $c['report_at'])) $c['report_at'] = '09:00';
    return $c;
}
function ph_cfg_save(array $in): array
{
    $c = ph_cfg();
    foreach (['urgent', 'minor', 'report', 'idea', 'quiet'] as $k) if (array_key_exists($k, $in)) $c[$k] = !empty($in[$k]);
    // the v3 app's switches
    if (array_key_exists('n_idea', $in)) $c['idea'] = !empty($in['n_idea']);
    if (array_key_exists('n_problem', $in)) $c['urgent'] = $c['minor'] = !empty($in['n_problem']);
    if (array_key_exists('n_report', $in)) $c['report'] = !empty($in['n_report']);
    if (isset($in['report_at']) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) $in['report_at'])) $c['report_at'] = (string) $in['report_at'];
    setting_set('ph_cfg', json_encode($c));
    return $c;
}

function ph_state(): array
{
    return array_merge(['open' => [], 'events' => [], 'next' => 1, 'report_day' => '', 'checked' => 0, 'checks' => [], 'stats' => [], 'ticks' => []], gb_load('ph_state', []));
}
function ph_save(array $s): void { gb_store('ph_state', $s); }

/** Bengali digits and a 12-hour clock (the owner reads times only as AM / PM) */
function ph_bn($s): string { return strtr((string) $s, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']); }
function ph_clock(int $t): string { return date('g:i A', $t); }
function ph_hours(float $h): string { return $h < 1 ? ph_bn(max(1, (int) round($h * 60))) . ' মিনিট' : ($h < 10 ? ph_bn(round($h, 1)) : ph_bn((int) round($h))) . ' ঘণ্টা'; }

/** every auto check (bptick) counts itself — the morning report says how often it ran */
function ph_tick_count(): void
{
    $f = gb_dir() . '/ph_ticks.json'; $j = json_decode((string) @file_get_contents($f), true); $j = is_array($j) ? $j : [];
    $d = date('Y-m-d'); $j[$d] = (int) ($j[$d] ?? 0) + 1; ksort($j);
    file_put_contents($f, json_encode(array_slice($j, -10, null, true)), LOCK_EX);
}
function ph_ticks(string $day): int { $j = json_decode((string) @file_get_contents(gb_dir() . '/ph_ticks.json'), true); return (int) ($j[$day] ?? 0); }

/** the 7 checks → ['checks' => [...], 'problems' => [key => [lvl, title, body]], 'stats' => [...]] */
function ph_checks(): array
{
    $now = time(); $P = []; $C = [];
    $add = function (string $id, string $label, array $probs) use (&$C, &$P) {
        $st = 'ok'; foreach ($probs as $k => $p) { $P[$k] = $p; if ($p['lvl'] === 'bad') $st = 'bad'; elseif ($st === 'ok') $st = 'warn'; }
        $note = $probs ? (count($probs) > 1 ? ph_bn(count($probs)) . 'টা সমস্যা' : array_values($probs)[0]['short']) : 'ঠিক আছে';
        $C[] = ['id' => $id, 'label' => $label, 'state' => $st, 'note' => $note];
    };

    // 1) the website answers (if this runs, it does)
    $add('site', '🌐 ওয়েবসাইট চালু আছে', []);

    // 2) the auto check runs
    $last = (int) (setting_get('bp_last_tick') ?? 0); $p = [];
    if ($last && $now - $last > 20 * 60) $p['cron'] = ['lvl' => 'bad', 'short' => 'থেমে আছে', 'title' => '🚨 অটো চেক থেমে আছে', 'body' => 'শেষবার চলেছে ' . ph_hours(($now - $last) / 3600) . ' আগে (' . ph_clock($last) . ')। ভিডিও, টাইটেল, কমেন্ট — কিছুই এগোচ্ছে না।'];
    $add('cron', '⏱ অটো চেক নিয়মিত চলছে', $p);

    // 3) every video went once to every platform
    $l = function_exists('bp_list') ? bp_list() : []; $c = function_exists('bp_cfg') ? bp_cfg() : [];
    $zOk = function_exists('zn_key') && zn_key() !== ''; $p = []; $seen = [];
    foreach ($l as $v) {
        $at = (int) ($v['at'] ?? 0); if (!$at || $at < $now - 3 * 86400) continue;
        $t = '“' . mb_substr((string) $v['title'], 0, 60) . '”';
        foreach ((array) ($v['posts'] ?? []) as $ck => $po) {   // the same video (same bytes) posted twice on one channel
            if (empty($po['id']) || ($v['fp'] ?? '') === '') continue;
            $sk = $ck . '|' . $v['fp'];
            if (isset($seen[$sk]) && $seen[$sk] !== $v['id']) $p['dup:' . $v['fp'] . ':' . $ck] = ['lvl' => 'bad', 'short' => 'দুইবার গেছে', 'title' => '🚨 একই ভিডিও দুইবার!', 'body' => $t . ' — ' . ($po['name'] ?? $ck) . '-এ ২টা পোস্ট। একটা মুছে দাও।'];
            $seen[$sk] = $v['id'];
        }
        if ($v['status'] === 'error') { $p['err:' . $v['id']] = ['lvl' => 'bad', 'short' => 'ব্যর্থ', 'title' => '🚨 ভিডিও পোস্ট হয়নি', 'body' => $t . ' — ' . mb_substr((string) ($v['err'] ?? ''), 0, 160)]; continue; }
        if (!in_array($v['status'], ['sent', 'posted'], true) || $at > $now - 30 * 60) continue;
        $miss = [];
        foreach ((array) ($v['posts'] ?? []) as $po) { $s = (string) ($po['st'] ?? ''); if (!in_array($s, ['sent', 'zernio', 'limit'], true)) $miss[] = ($po['svc'] ?? '') === 'youtube' ? 'YouTube' : ucfirst((string) ($po['svc'] ?? '?')); }
        $R = function_exists('bp_route') ? bp_route((string) ($v['route'] ?? '')) : [];
        if ($zOk && !empty($R['zyt']) && (empty($R['fallback']) || !empty($c['yt_zernio'])) && empty($v['posts']['zn:' . $R['zyt']]['id'])) $miss[] = 'YouTube';
        if ($miss) $p['miss:' . $v['id']] = ['lvl' => 'bad', 'short' => 'কোথাও যায়নি', 'title' => '🚨 ' . implode(', ', array_unique($miss)) . '-এ যায়নি', 'body' => $t . ' — সময় পার হয়েছে ' . ph_hours(($now - $at) / 3600) . '।'];
    }
    $add('posts', '📤 প্রতিটা ভিডিও সব প্ল্যাটফর্মে একবার করে', $p);

    // 4) titles in time (written 5 h before)
    $p = [];
    $wb = defined('BP_WRITE_BEFORE') ? BP_WRITE_BEFORE : 5 * 3600;
    foreach ($l as $v) {
        if (($v['status'] ?? '') !== 'new' || empty($v['at'])) continue;
        $left = ((int) $v['at'] - $now) / 3600;
        if ($left < ($wb / 3600) - 1) $p['title:' . $v['id']] = ['lvl' => $left < 1 ? 'bad' : 'warn', 'short' => 'দেরি', 'title' => $left < 1 ? '🚨 টাইটেল ছাড়াই সময় হয়ে যাচ্ছে' : '⚠️ টাইটেল দেরি',
            'body' => ph_clock((int) $v['at']) . '-এর ভিডিওর টাইটেল এখনো লেখা হয়নি (' . ($left > 0 ? ph_hours($left) . ' বাকি' : 'সময় পার') . ')।' . (!empty($v['ai_err']) ? ' কারণ: ' . mb_substr((string) $v['ai_err'], 0, 100) : '')];
    }
    $add('titles', '✍️ টাইটেল ঠিক সময়ে (৫ ঘণ্টা আগে)', $p);

    // 5) comment replies are not stuck
    $p = [];
    if (function_exists('zc_cfg') && zc_cfg()['on']) {
        $err = trim((string) (setting_get('zc_err') ?? ''));
        $old = array_filter(zc_items(), fn ($x) => ($x['st'] ?? '') === 'new' && (int) ($x['at'] ?? 0) < $now - 2 * 3600 && (int) ($x['at'] ?? 0) > $now - 3 * 86400);
        if ($err !== '' || count($old) >= 5) $p['cmt'] = ['lvl' => 'warn', 'short' => 'আটকে আছে', 'title' => '⚠️ কমেন্টের রিপ্লাই আটকে আছে', 'body' => ph_bn(count($old)) . 'টা কমেন্ট ২ ঘণ্টার বেশি অপেক্ষায়।' . ($err !== '' ? ' এরর: ' . mb_substr($err, 0, 120) : '')];
    }
    $add('comments', '💬 কমেন্টের রিপ্লাই আটকে নেই', $p);

    // 6) the file was deleted after posting
    $p = []; $n = 0;
    foreach ($l as $v) if (($v['status'] ?? '') === 'posted' && empty($v['gone']) && (int) ($v['at'] ?? 0) < $now - 40 * 60 && function_exists('bp_file') && is_file(bp_file($v))) $n++;
    if ($n) $p['files'] = ['lvl' => 'warn', 'short' => ph_bn($n) . 'টা থেকে গেছে', 'title' => '⚠️ পোস্টের পর ফাইল মোছেনি', 'body' => ph_bn($n) . 'টা পোস্ট হওয়া ভিডিওর ফাইল এখনো সার্ভারে আছে।'];
    $add('files', '🗑 পোস্টের পর ফাইল মুছেছে', $p);

    // 8) the nightly backup on the VPS
    $p = []; $b = json_decode((string) (setting_get('ph_backup') ?? ''), true);
    if (is_array($b) && $now - (int) $b['at'] > 30 * 3600) $p['backup'] = ['lvl' => 'warn', 'short' => 'হয়নি', 'title' => '⚠️ রাতের ব্যাকআপ হয়নি', 'body' => 'শেষ ব্যাকআপ ' . ph_hours(($now - (int) $b['at']) / 3600) . ' আগে। VPS চালু আছে কিনা দেখো।'];
    $add('backup', '💾 রাতের ব্যাকআপ (VPS-এ)' . (is_array($b) ? ' — শেষ: ' . date('j M, g:i A', (int) $b['at']) : ' — প্রথমটা আজ রাতে'), $p);

    // 7) AI spending is normal
    $p = []; $today = function_exists('ag_use') ? (float) ag_use()['usd'] : 0.0;
    $h = function_exists('ag_load') ? ag_load('costs') : []; $past = [];
    foreach ($h as $d => $jobs) if ($d !== date('Y-m-d')) $past[] = array_sum((array) $jobs);
    $avg = $past ? array_sum($past) / count($past) : 0;
    if ($today > max(1.5, 3 * $avg)) $p['cost'] = ['lvl' => 'warn', 'short' => 'বেশি', 'title' => '⚠️ AI খরচ হঠাৎ বেশি', 'body' => 'আজ $' . number_format($today, 2) . ' — সাধারণত দিনে প্রায় $' . number_format($avg, 2) . '।'];
    $add('cost', '💵 AI খরচ স্বাভাবিক (আজ $' . number_format($today, 2) . ')', $p);

    // numbers for the app
    $d = date('Y-m-d'); $next = 0;
    foreach ($l as $v) if (in_array($v['status'] ?? '', ['new', 'ready', 'sent'], true) && (int) ($v['at'] ?? 0) > $now && (!$next || $v['at'] < $next)) $next = (int) $v['at'];
    $stats = [
        'videos' => count(array_filter($l, fn ($v) => in_array($v['status'] ?? '', ['sent', 'posted'], true) && date('Y-m-d', (int) ($v['at'] ?? 0)) === $d && (int) $v['at'] <= $now)),
        'replies' => function_exists('zc_sent_today') ? zc_sent_today(zc_items()) : 0,
        'ai' => round($today, 2), 'next' => $next, 'ticks' => ph_ticks($d), 'last_tick' => $last,
    ];
    return ['checks' => $C, 'problems' => $P, 'stats' => $stats];
}

/** the morning report about yesterday */
function ph_report(): array
{
    $y = date('Y-m-d', strtotime('-1 day')); $l = function_exists('bp_list') ? bp_list() : [];
    $vid = count(array_filter($l, fn ($v) => in_array($v['status'] ?? '', ['sent', 'posted'], true) && date('Y-m-d', (int) ($v['at'] ?? 0)) === $y));
    $rep = function_exists('zc_items') ? count(array_filter(zc_items(), fn ($x) => ($x['st'] ?? '') === 'sent' && date('Y-m-d', (int) ($x['sent_at'] ?? 0)) === $y)) : 0;
    $h = function_exists('ag_load') ? ag_load('costs') : []; $ai = array_sum((array) ($h[$y] ?? []));
    $open = count(ph_state()['open']);
    $body = "✅ গতকাল " . ph_bn($vid) . "টা ভিডিও গেছে\n💬 " . ph_bn($rep) . "টা কমেন্টের রিপ্লাই গেছে\n🤖 AI খরচ: $" . number_format($ai, 2)
        . "\n⏱ অটো চেক " . ph_bn(ph_ticks($y)) . " বার চলেছে\n" . ($open ? '⚠️ এখন ' . ph_bn($open) . 'টা সমস্যা খোলা আছে — অ্যাপে দেখো' : '🟢 এখন সব ঠিক আছে');
    return ['lvl' => 'report', 'title' => '☀️ সকালের রিপোর্ট — ' . ph_bn(date('j', strtotime($y))) . ' ' . ['', 'জানুয়ারি', 'ফেব্রুয়ারি', 'মার্চ', 'এপ্রিল', 'মে', 'জুন', 'জুলাই', 'আগস্ট', 'সেপ্টেম্বর', 'অক্টোবর', 'নভেম্বর', 'ডিসেম্বর'][(int) date('n', strtotime($y))], 'body' => $body];
}

/** adds an alert to the list (push = the VPS sends it to the phone) */
function ph_event(array &$s, array $e, bool $push): void
{
    $s['events'][] = ['id' => $s['next']++, 'lvl' => $e['lvl'], 'title' => $e['title'], 'body' => $e['body'], 'at' => time(), 'push' => $push, 'key' => $e['key'] ?? ''];
    $s['events'] = array_slice($s['events'], -300);
}

/** runs the checks (at most every 4 minutes unless forced), opens / closes alerts, makes the morning report */
function ph_run(bool $force = false): array
{
    $s = ph_state(); $cfg = ph_cfg();
    if (!$force && time() - (int) $s['checked'] < 240) return $s;
    $r = ph_checks(); $s['checked'] = time(); $s['checks'] = $r['checks']; $s['stats'] = $r['stats'];
    foreach ($r['problems'] as $k => $p) if (!isset($s['open'][$k])) {   // a new problem
        $s['open'][$k] = ['lvl' => $p['lvl'], 'title' => $p['title'], 'since' => time()];
        ph_event($s, $p + ['key' => $k], $p['lvl'] === 'bad' ? $cfg['urgent'] : $cfg['minor']);
    }
    foreach ($s['open'] as $k => $o) if (!isset($r['problems'][$k])) {   // solved
        unset($s['open'][$k]);
        ph_event($s, ['lvl' => 'ok', 'title' => '🟢 ঠিক হয়েছে', 'body' => preg_replace('/^\S+\s/u', '', $o['title']) . ' — এখন ঠিক আছে।', 'key' => $k], $o['lvl'] === 'bad' ? $cfg['urgent'] : false);
    }
    $d = date('Y-m-d');
    if ($cfg['report'] && $s['report_day'] !== $d && date('H:i') >= $cfg['report_at']) { $s['report_day'] = $d; ph_save($s); ph_event($s, ph_report(), true); }
    ph_save($s);
    return $s;
}

/** phones that want notifications (the app sends its push subscription; the VPS reads them) */
function ph_subs(): array { return gb_load('ph_subs', []); }
function ph_sub_add(array $sub): bool
{
    $ep = (string) ($sub['endpoint'] ?? ''); if (!preg_match('#^https://#', $ep) || empty($sub['keys']['p256dh']) || empty($sub['keys']['auth'])) return false;
    $l = ph_subs(); $l[md5($ep)] = ['endpoint' => $ep, 'keys' => ['p256dh' => (string) $sub['keys']['p256dh'], 'auth' => (string) $sub['keys']['auth']], 'at' => time()];
    uasort($l, fn ($a, $b) => $b['at'] <=> $a['at']); gb_store('ph_subs', array_slice($l, 0, 10, true));
    return true;
}
function ph_sub_del(string $ep): void { $l = ph_subs(); unset($l[md5($ep)]); gb_store('ph_subs', $l); }

// ─────────────────────────────────────────────────────────────────────────────
// 🖥️ jobs the VPS does so the hosting does not have to (only while the VPS answers; otherwise the hosting does them as before)

/** the VPS asked within the last 5 minutes */
function ph_vps_active(): bool { return time() - (int) (setting_get('ph_vps_seen') ?? 0) < 300; }

/** 🎞️ 1) the next video whose frames the VPS should cut (3 for the AI's title + 8 small ones for Video Insights) */
function ph_frame_job(): ?array
{
    if (!function_exists('bp_list')) return null;
    $c = bp_cfg(); $claim = gb_load('ph_claims', []); $now = time();
    foreach ($claim as $id => $t) if ($t < $now - 86400) unset($claim[$id]);
    foreach (bp_list() as $v) {
        if (!preg_match('/^b[a-f0-9]{10}$/', (string) $v['id']) || !empty($v['gone']) || !in_array($v['status'], ['new', 'ready', 'sent'], true) || !is_file(bp_file($v))) continue;
        $ai = $v['status'] === 'new' && !empty($c['frames']) && empty($v['frames']) && !is_file(bp_dir('frames') . '/' . $v['id'] . '.json');
        $keep = empty($v['kept']);
        if (!$ai && !$keep) continue;
        if (($claim[$v['id']] ?? 0) > $now - 600) continue;   // handed out less than 10 minutes ago
        $claim[$v['id']] = $now; gb_store('ph_claims', $claim);
        return ['id' => $v['id'], 'url' => bp_url($v), 'ai' => $ai, 'keep' => $keep, 'size' => (int) ($v['size'] ?? 0)];
    }
    gb_store('ph_claims', $claim);
    return null;
}

/** has the VPS still not cut this video's frames? (the hosting waits up to 30 minutes for it, then cuts them itself) */
function ph_wait_frames(array $v): bool
{
    return ph_vps_active() && (int) ($v['added'] ?? 0) > time() - 1800;
}

/** the frames the VPS sends back: saved exactly where the hosting's own ffmpeg would put them */
function ph_frames_in(array $in): array
{
    $id = (string) ($in['id'] ?? ''); if (!preg_match('/^b[a-f0-9]{10}$/', $id)) return ['error' => 'bad id'];
    $jpg = function ($b) { $d = base64_decode((string) $b, true); return $d !== false && strlen($d) > 500 && strlen($d) < 800000 && substr($d, 0, 3) === "\xFF\xD8\xFF" ? $d : null; };
    $ai = []; foreach (array_slice((array) ($in['ai'] ?? []), 0, 4) as $b) if ($jpg($b) !== null) $ai[] = (string) $b;
    $keep = []; foreach (array_slice((array) ($in['keep'] ?? []), 0, 8) as $i => $b) if (($d = $jpg($b)) !== null) $keep[$i] = $d;
    $dur = round(max(0, min(3600, (float) ($in['dur'] ?? 0))), 1);
    $done = ['ai' => 0, 'keep' => 0];
    bp_mutate(function (array $l) use ($id, $ai, $keep, $dur, &$done) {
        foreach ($l as &$v) if ($v['id'] === $id) {
            if ($ai && $v['status'] === 'new' && !is_file(bp_dir('frames') . "/{$id}.json")) { file_put_contents(bp_dir('frames') . "/{$id}.json", json_encode($ai), LOCK_EX); $done['ai'] = count($ai); }
            if ($keep && empty($v['kept']) && function_exists('vi_fdir')) { $dir = vi_fdir($id); foreach ($keep as $i => $d) file_put_contents("{$dir}/{$i}.jpg", $d); $v['kept'] = count($keep); if ($dur > 0) $v['dur'] = $dur; $done['keep'] = count($keep); }
        }
        unset($v);
        return $l;
    });
    $claim = gb_load('ph_claims', []); unset($claim[$id]); gb_store('ph_claims', $claim);
    return ['ok' => true] + $done;
}

/** 💾 3) the nightly backup for the VPS: the database (a clean copy) + settings, players, agent memory — not the big video files */
function ph_backup_zip(): ?string
{
    if (!class_exists('ZipArchive')) return null;
    $tmp = sys_get_temp_dir() . '/ph_backup_' . bin2hex(random_bytes(6));
    $zip = new ZipArchive(); if ($zip->open($tmp . '.zip', ZipArchive::CREATE) !== true) return null;
    $db = DATA_DIR . '/ffteditt.sqlite';
    if (is_file($db)) {   // a consistent copy of the database even while it is in use
        try { $p = new PDO('sqlite:' . $db); $p->exec('VACUUM INTO ' . $p->quote($tmp . '.sqlite')); } catch (Throwable $e) { @copy($db, $tmp . '.sqlite'); }
        if (is_file($tmp . '.sqlite')) $zip->addFile($tmp . '.sqlite', 'ffteditt.sqlite');
    }
    $skipDir = '#/(bpost/(videos|inbox|parts|frames)|bin|tmp|cache|vframes)(/|$)#';
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DATA_DIR, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        $rel = substr($f->getPathname(), strlen(DATA_DIR) + 1);
        if (!$f->isFile() || preg_match('/\.sqlite(-\w+)?$/', $rel) || preg_match($skipDir, '/' . $rel) || $f->getSize() > 25 * 1048576) continue;
        $zip->addFile($f->getPathname(), 'data/' . $rel);
    }
    $zip->setArchiveComment('FFTEdit Store backup ' . date('Y-m-d g:i A'));
    $zip->close(); @unlink($tmp . '.sqlite');
    return is_file($tmp . '.zip') ? $tmp . '.zip' : null;
}
