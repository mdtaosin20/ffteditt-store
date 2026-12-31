<?php
// 📤 Auto Upload (Buffer): your edited videos → a new hook title + description + hashtags → scheduled on YouTube, Facebook and Instagram through Buffer.
// Videos arrive in DATA_DIR/bpost/inbox (FTP from the phone, e.g. FolderSync) or are uploaded in the panel.
// Buffer takes no file uploads through its API: it fetches each video from a signed link on this website (/api/bpvid.php/…),
// so a video stays here until every platform has posted it, then it is deleted.

function bp_dir(string $sub = ''): string
{
    $d = DATA_DIR . '/bpost' . ($sub !== '' ? '/' . $sub : '');
    if (!is_dir($d)) @mkdir($d, 0755, true);   // (0755: the FTP account of the phone writes into inbox/)
    return $d;
}

const BP_EXT = ['mp4', 'mov', 'm4v', 'webm'];
const BP_WRITE_BEFORE = 5 * 3600;   // the title is written this long before the video's time (5 h: the newest numbers and trends)

// ---------- settings ----------
function bp_cfg(): array
{
    $c = json_decode((string) (setting_get('bp_cfg') ?? ''), true);
    return array_merge(['on' => false, 'channels' => [], 'per_day' => 2, 'times' => ['10:00', '16:00', '21:00'], 'frames' => true, 'yt_type' => 'short', 'kids' => false, 'tz' => 'Asia/Dhaka', 'zyt' => '', 'yt_zernio' => true, 'pin' => true], is_array($c) ? $c : []);
}
function bp_cfg_save(array $c): void
{
    $times = bp_times((array) ($c['times'] ?? []));
    setting_set('bp_cfg', json_encode([
        'on' => !empty($c['on']), 'channels' => array_values(array_filter(array_map('strval', (array) ($c['channels'] ?? [])), fn ($x) => preg_match('/^[A-Za-z0-9_-]{4,64}$/', $x))),
        'times' => $times ?: ['10:00', '16:00', '21:00'], 'frames' => !empty($c['frames']), 'yt_type' => ($c['yt_type'] ?? '') === 'regularVideo' ? 'regularVideo' : 'short',
        'kids' => !empty($c['kids']), 'tz' => 'Asia/Dhaka', 'per_day' => max(1, min(50, (int) ($c['per_day'] ?? 2))),
        'zyt' => preg_match('/^[A-Za-z0-9_-]{4,64}$/', (string) ($c['zyt'] ?? '')) ? (string) $c['zyt'] : '',
        'yt_zernio' => !array_key_exists('yt_zernio', $c) || !empty($c['yt_zernio']),
        'pin' => !array_key_exists('pin', $c) || !empty($c['pin']),   // 📌 a pinned comment on each YouTube video   // ▶️ YouTube only through Zernio (no Buffer daily limit)
    ]));
}

// ---------- 🏷 which video goes where (a @tag in the file name) ----------
/** "17:00" → "5:00 PM" (how the owner reads times) */
function bp_12(string $t): string { return date('g:i A', strtotime('2000-01-01 ' . $t)); }

/** the extra channels: [[tag, name, zyt (Zernio YouTube channel), buffer (Buffer channel ids, e.g. Facebook + Instagram), times, per_day], …] */
function bp_routes(): array
{
    $r = json_decode((string) (setting_get('bp_routes') ?? '[]'), true);
    return is_array($r) ? array_values(array_filter($r, 'is_array')) : [];
}
function bp_times(array $in): array
{
    $times = [];
    foreach ($in as $t) {   // "17:00", "5:00 PM", "5 pm", "5.30pm" → "17:00"
        if (!preg_match('/^(\d{1,2})(?:[:.](\d{2}))?\s*([ap]\.?m\.?)?$/i', trim((string) $t), $m)) continue;
        $h = (int) $m[1]; $mi = (int) ($m[2] ?? 0); $ap = strtolower(str_replace('.', '', $m[3] ?? ''));
        if ($ap !== '') { if ($h < 1 || $h > 12) continue; $h = $h % 12 + ($ap === 'pm' ? 12 : 0); }
        if ($h > 23 || $mi > 59) continue;
        $times[] = sprintf('%02d:%02d', $h, $mi);
    }
    $times = array_values(array_unique($times)); sort($times);
    return $times;
}
/** times empty = 🤖 free: that channel follows the main times 45 min later (or your agent sets them) */
function bp_routes_save(array $in): void
{
    $out = []; $seen = [];
    foreach ($in as $r) {
        $tag = strtolower(preg_replace('/[^a-z0-9]/i', '', (string) ($r['tag'] ?? '')));
        if (strlen($tag) < 2 || isset($seen[$tag])) continue;
        $seen[$tag] = 1;
        $out[] = ['tag' => mb_substr($tag, 0, 15), 'name' => mb_substr(trim((string) ($r['name'] ?? '')) ?: ucfirst($tag), 0, 40),
                  'zyt' => preg_match('/^[A-Za-z0-9_-]{4,64}$/', (string) ($r['zyt'] ?? '')) ? (string) $r['zyt'] : '',
                  'buffer' => array_values(array_filter(array_map('strval', (array) ($r['buffer'] ?? [])), fn ($x) => preg_match('/^[A-Za-z0-9_-]{4,64}$/', $x))),
                  'times' => bp_times((array) ($r['times'] ?? [])), 'per_day' => max(1, min(50, (int) ($r['per_day'] ?? 2)))];
    }
    setting_set('bp_routes', json_encode($out, JSON_UNESCAPED_UNICODE));
}
/** "penalty battle @nova.mp4" → "nova" (a known tag), else "" = the main channel */
function bp_route_tag(string $name): string
{
    if (!preg_match_all('/@([a-z0-9]{2,15})/i', $name, $m)) return '';
    $known = array_column(bp_routes(), 'tag');
    foreach ($m[1] as $t) if (in_array(strtolower($t), $known, true)) return strtolower($t);
    return '';
}
/** one route with everything Auto Upload needs (the main one comes from the settings above) */
function bp_route(string $tag): array
{
    if ($tag !== '') foreach (bp_routes() as $r) if ($r['tag'] === $tag) {
        $r['auto_times'] = !$r['times'];
        if (!$r['times']) $r['times'] = array_map(fn ($t) => date('H:i', strtotime("2000-01-01 {$t}") + 45 * 60), bp_cfg()['times']);   // never at the same time as the main channel
        return $r + ['fallback' => false];
    }
    $c = bp_cfg();
    $nm = $c['zyt'] !== '' && function_exists('zn_chan_name') ? zn_chan_name($c['zyt']) : 'Main channel';
    foreach (json_decode((string) (setting_get('bp_chans') ?? '[]'), true) ?: [] as $ch) if ($ch['service'] === 'youtube' && in_array($ch['id'], $c['channels'], true)) { $nm = $ch['name']; break; }
    return ['tag' => '', 'name' => $nm, 'zyt' => $c['zyt'], 'buffer' => $c['channels'], 'times' => $c['times'], 'per_day' => $c['per_day'], 'fallback' => true];
}
function bp_key(): string { return (string) (setting_get('buffer_key') ?? ''); }
function bp_token(): string
{
    $t = (string) (setting_get('bp_tick_token') ?? '');
    if ($t === '') { $t = bin2hex(random_bytes(12)); setting_set('bp_tick_token', $t); }
    return $t;
}
function bp_host(): string
{
    $h = preg_replace('/[^a-z0-9.\-:]/i', '', (string) ($_SERVER['HTTP_HOST'] ?? ''));
    if ($h !== '' && $h !== (string) setting_get('bp_host')) setting_set('bp_host', $h);
    return $h !== '' ? $h : ((string) (setting_get('bp_host') ?? '') ?: 'ffteditt.store');
}

// ---------- the list of videos ----------
function bp_list(): array { $j = json_decode((string) @file_get_contents(bp_dir() . '/list.json'), true); return is_array($j) ? $j : []; }
function bp_save(array $l): void { file_put_contents(bp_dir() . '/list.json', json_encode(array_values($l), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX); }
/** 🔒 every read-change-save of the list goes through one lock, always on the newest list (never an old copy) */
function bp_mutate(callable $fn): void
{
    $h = fopen(bp_dir() . '/.save.lock', 'c'); if ($h) flock($h, LOCK_EX);
    try { $l = bp_list(); $r = $fn($l); bp_save(is_array($r) ? $r : $l); } finally { if ($h) { flock($h, LOCK_UN); fclose($h); } }
}
/** puts ONE changed video into the newest list (after a long AI call): other videos stay exactly as they are now */
function bp_put(array $v): void
{
    bp_mutate(function (array $l) use ($v) { foreach ($l as $i => $x) if ($x['id'] === $v['id']) { $l[$i] = $v; return $l; } return $l; });
}

/** 📒 the "already sent" ledger — its own file, written the moment a post is made. Before any post: is this video
 *  (same id, or the same bytes under another name) already on this channel? Then it is NEVER sent again. */
function bp_ledger_file(): string { return bp_dir() . '/sent_ledger.json'; }
function bp_ledger(): array { $j = json_decode((string) @file_get_contents(bp_ledger_file()), true); return is_array($j) ? $j : []; }
function bp_ledger_edit(callable $fn): void
{
    $h = fopen(bp_dir() . '/.ledger.lock', 'c'); if ($h) flock($h, LOCK_EX);
    $L = $fn(bp_ledger()); foreach ($L as $k => $e) if ((int) ($e['t'] ?? 0) < time() - 45 * 86400) unset($L[$k]);
    file_put_contents(bp_ledger_file(), json_encode($L, JSON_UNESCAPED_UNICODE), LOCK_EX);
    if ($h) { flock($h, LOCK_UN); fclose($h); }
}
function bp_ledger_keys(array $v, string $ch): array { return array_values(array_filter([$ch . '|id:' . $v['id'], ($v['fp'] ?? '') !== '' ? $ch . '|fp:' . $v['fp'] : ''])); }
function bp_ledger_hit(array $v, string $ch): ?array { $L = bp_ledger(); foreach (bp_ledger_keys($v, $ch) as $k) if (isset($L[$k])) return $L[$k] + ['key' => $k]; return null; }
function bp_ledger_add(array $v, string $ch, string $pid): void { bp_ledger_edit(function (array $L) use ($v, $ch, $pid) { foreach (bp_ledger_keys($v, $ch) as $k) $L[$k] = ['pid' => $pid, 'vid' => $v['id'], 't' => time(), 'title' => mb_substr((string) $v['title'], 0, 80)]; return $L; }); }
function bp_ledger_del(array $v, string $ch): void { bp_ledger_edit(function (array $L) use ($v, $ch) { foreach (bp_ledger_keys($v, $ch) as $k) unset($L[$k]); return $L; }); }

/** 🗑 the video is gone for good: the file, a half-arrived copy and the AI's frames — then it checks the file is really not there */
function bp_wipe(array &$v): bool
{
    $f = bp_file($v);
    foreach ([$f, $f . '.part', bp_dir('frames') . '/' . $v['id'] . '.json'] as $x) if (is_file($x)) @unlink($x);
    clearstatcache(true, $f);
    if (is_file($f)) { $v['wipe_err'] = 'could not delete the file — tries again at the next check'; return false; }
    unset($v['wipe_err']); $v['gone'] = true; $v['gone_at'] = time(); return true;
}

function bp_file(array $v): string { return bp_dir('videos') . '/' . $v['id'] . '.' . $v['ext']; }
function bp_sig(string $id): string { return substr(hash_hmac('sha256', 'bpost:' . $id, app_secret()), 0, 32); }
function bp_url(array $v): string { return 'https://' . bp_host() . '/api/bpvid.php/' . $v['id'] . '-' . bp_sig($v['id']) . '.' . $v['ext']; }

/** "messi_vs_ronaldo-cup kick (2)" → "messi vs ronaldo cup kick" (what the video is about, from the name you gave it) */
/** 🟥 a video made in ROBLOX STUDIO (not on the website): the owner puts the word "roblox" in the file name when he exports it
 *  ("cup kick roblox.mp4", "obby race roblox @nova.mp4"). The website's own game "Roblox Kick" is not that. */
function bp_is_roblox(string $name): bool { return (bool) preg_match('/roblox(?!\s*[-_ ]?\s*kick)/i', $name); }
function bp_roblox(array $v): bool { return !empty($v['roblox']) || bp_is_roblox((string) ($v['name'] ?? '')); }
/** a title for a Roblox video: the word Roblox in it, and #roblox at the end (YouTube shows it above the title) — at most 100 characters */
function bp_roblox_title(string $t): string
{
    $t = trim(preg_replace('/\s*#roblox\b/i', '', $t));
    if (!preg_match('/\broblox\b/i', $t)) $t = 'Roblox: ' . $t;
    if (mb_strlen($t) > 92) $t = preg_replace('/\s+\S*$/u', '', mb_substr($t, 0, 92));   // (cut at a word)
    return rtrim($t, " \t—-:,") . ' #roblox';
}
function bp_clean_name(string $n): string
{
    $n = preg_replace('/\.[a-z0-9]{2,4}$/i', '', $n);
    $n = preg_replace('/(?<![a-z])roblox(?!\s*[-_ ]?\s*kick)(?![a-z])/i', ' ', $n);   // (🟥 "roblox" says where it was made, not what happens)
    $n = preg_replace('/@[a-z0-9]{2,15}\b/i', ' ', $n);   // the channel tag is not part of what the video is about
    $n = preg_replace('/\[[^\]]*\]|\bNew[ _]?Project\b|\bUntitled\b|\b(VID|IMG|AM|Alight[ _]?Motion|export|final|copy)\b|\(\d+\)|\d{6,}/i', ' ', $n);
    $n = preg_replace('/\s+[-–—]\s+|\s*\|\s*/u', ' — ', $n);          // "flag race - brazil vs argentina" keeps its " — " (game — what happens)
    $n = preg_replace('/(?<! )[-–](?! )|_|\./u', ' ', $n);
    $n = trim(preg_replace('/\s{2,}/', ' ', $n), " —");
    return preg_match('/\p{L}{3,}/u', $n) ? $n : '';   // only numbers ("30978") tells nothing about the video
}

/** a new video into the list (file is already at bp_file) */
/** a fingerprint of the video's bytes (size + start + end) — the same video gets the same print, whatever its name */
function bp_fp(string $path): string
{
    $sz = (int) @filesize($path); $fh = @fopen($path, 'rb'); if (!$fh) return '';
    $a = (string) fread($fh, 262144); if ($sz > 524288) { fseek($fh, -262144, SEEK_END); $a .= (string) fread($fh, 262144); } fclose($fh);
    return substr(md5($sz . ':' . $a), 0, 20);
}

/** the earlier video this one is a copy of (same bytes, or same name + size), in the last 60 days */
function bp_dup_of(array $l, string $fp, string $name, int $size, string $except = ''): ?array
{
    foreach ($l as $v) {
        if ($v['id'] === $except || ($v['added'] ?? 0) < time() - 60 * 86400) continue;
        if (($fp !== '' && ($v['fp'] ?? '') === $fp) || ($v['name'] === mb_substr($name, 0, 120) && (int) $v['size'] === $size)) return $v;
    }
    return null;
}

/** a failed video that is really a copy of a good one (same bytes, or the same file name — a half-sent copy has a smaller size) */
function bp_twin(array $l, array $v): ?array
{
    foreach ($l as $o) {
        if ($o['id'] === $v['id'] || in_array($o['status'], ['error', 'dup'], true)) continue;
        if ((($v['fp'] ?? '') !== '' && ($o['fp'] ?? '') === $v['fp']) || $o['name'] === $v['name']) return $o;
    }
    return null;
}

function bp_add(string $id, string $ext, string $name, int $size, int $phoneTime = 0): void
{
    if ((int) (setting_get('bp_started') ?? 0) === 0) setting_set('bp_started', (string) time());   // the day Auto Upload began (Growth Brain learns from here)
    bp_mutate(function (array $l) use ($id, $ext, $name, $size, $phoneTime) {
    $l[] = ['id' => $id, 'ext' => $ext, 'name' => mb_substr($name, 0, 120), 'about' => bp_clean_name($name), 'size' => $size, 'added' => time(), 'route' => bp_route_tag($name), 'roblox' => bp_is_roblox($name),
            'fp' => bp_fp(bp_dir('videos') . "/{$id}.{$ext}"), 'phone_time' => $phoneTime,
            'status' => 'new', 'title' => '', 'desc' => '', 'src' => '', 'at' => 0, 'posts' => [], 'err' => '', 'tries' => 0, 'frames' => []];
    return $l;
    });
}

/** 📥 files the phone put into inbox/ (only when they stopped growing: still uploading otherwise) */
function bp_scan_inbox(): int
{
    $n = 0;
    $known = json_decode((string) @file_get_contents(bp_dir() . '/inbox_known.json'), true) ?: [];   // placeholders we left behind: name => size
    $seen = json_decode((string) @file_get_contents(bp_dir() . '/inbox_seen.json'), true) ?: [];     // size at the last check (still uploading?)
    $nextSeen = [];
    foreach (glob(bp_dir('inbox') . '/*') ?: [] as $f) {
        if (!is_file($f)) continue;
        $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
        if (!in_array($ext, BP_EXT, true)) continue;
        clearstatcache(true, $f);
        $nm = basename($f); $sz = (int) filesize($f);
        if (isset($known[$nm]) && (int) $known[$nm] === $sz) {   // our placeholder of a video already taken
            if (time() - filectime($f) > 2 * 86400) { @unlink($f); unset($known[$nm]); }   // 🧹 after 2 days it goes (FolderSync moves files now; a resend is still caught as a copy)
            continue;
        }
        // still arriving? — wait until it is 5 minutes old AND has the same size as at the last check
        $nextSeen[$nm] = $sz;
        if (time() - filemtime($f) < 300 || $sz < 50000 || ($seen[$nm] ?? -1) !== $sz) continue;
        // the phone sends the same file again: same name + size in the last 60 days → ignore it
        $mt = filemtime($f);
        $dup = bp_dup_of(bp_list(), bp_fp($f), $nm, $sz);
        if (!$dup) {
            $id = 'b' . bin2hex(random_bytes(5));
            if (!@rename($f, bp_dir('videos') . "/{$id}.{$ext}")) continue;
            bp_add($id, $ext, $nm, $sz, $mt); $n++;
        } else { @unlink($f); bp_log_dup($nm, $dup); }
        // leave an empty "sparse" file with the same name, size and time — it takes no disk space, and FolderSync sees the file
        // as already there, so it does not send the same 30–40 MB video again every 15 minutes
        if ($fh = @fopen($f, 'w')) { ftruncate($fh, $sz); fclose($fh); @touch($f, $mt); $known[$nm] = $sz; }
        unset($nextSeen[$nm]);
    }
    if (count($known) > 2000) $known = array_slice($known, -2000, null, true);
    file_put_contents(bp_dir() . '/inbox_known.json', json_encode($known, JSON_UNESCAPED_UNICODE), LOCK_EX);
    file_put_contents(bp_dir() . '/inbox_seen.json', json_encode($nextSeen, JSON_UNESCAPED_UNICODE), LOCK_EX);
    return $n;
}

/** 📋 the copies that were stopped (shown on the page and to the agent) */
function bp_log_dup(string $name, array $of): void
{
    $l = json_decode((string) @file_get_contents(bp_dir() . '/dups.json'), true) ?: [];
    array_unshift($l, ['ts' => time(), 'name' => $name, 'of' => $of['id'], 'of_title' => $of['title'], 'of_status' => $of['status']]);
    file_put_contents(bp_dir() . '/dups.json', json_encode(array_slice($l, 0, 50), JSON_UNESCAPED_UNICODE), LOCK_EX);
}

// ---------- 🧠 title + description ----------
/** can PHP run programs here? (shared hosting sometimes switches it off) */
function bp_can_shell(): bool
{
    if (!function_exists('shell_exec')) return false;
    return !in_array('shell_exec', array_map('trim', explode(',', (string) ini_get('disable_functions'))), true);
}
/** 🎞 ffmpeg / ffprobe: the one installed by the panel (📥 button) or one of the server */
function bp_bin(string $name): string
{
    if (!bp_can_shell()) return '';
    $own = dirname(bp_dir()) . '/bin/' . $name;
    if (is_file($own) && is_executable($own)) return $own;
    return trim((string) @shell_exec('command -v ' . escapeshellarg($name) . ' 2>/dev/null'));
}
function bp_server_frames_ok(): bool { return bp_bin('ffmpeg') !== ''; }

/** downloads one URL into a file (follows GitHub's redirect) */
function bp_dl(string $url, string $to): string
{
    $fh = @fopen($to, 'w'); if (!$fh) return 'could not write ' . basename($to);
    $ch = curl_init($url); curl_setopt_array($ch, [CURLOPT_FILE => $fh, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 240, CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_FAILONERROR => true]);
    $ok = curl_exec($ch); $err = curl_error($ch); curl_close($ch); fclose($fh);
    if (!$ok || filesize($to) < 1000) { @unlink($to); return $err ?: 'empty file'; }
    return '';
}

/** unpacks a .gz with PHP itself (no tar / xz needed on the hosting) */
function bp_gunzip(string $gz, string $to): bool
{
    $in = @gzopen($gz, 'rb'); if (!$in) return false;
    $out = @fopen($to . '.part', 'wb'); if (!$out) { gzclose($in); return false; }
    while (!gzeof($in)) { $b = gzread($in, 1048576); if ($b === false) break; fwrite($out, $b); }
    gzclose($in); fclose($out);
    if (filesize($to . '.part') < 100000) { @unlink($to . '.part'); return false; }
    @rename($to . '.part', $to); @chmod($to, 0755);
    return true;
}

function bp_ff_runs(string $bin): string
{
    $ver = trim((string) @shell_exec(escapeshellarg($bin . '/ffmpeg') . ' -version 2>&1 | head -1'));
    return stripos($ver, 'ffmpeg version') !== false ? $ver : '';
}

/** 📥 puts a free static ffmpeg into ffteditt_data/bin → frames without opening the page.
 *  1st: the .gz build from GitHub (eugeneware/ffmpeg-static) — PHP unpacks it itself.
 *  2nd: the .tar.xz build (needs tar + xz on the hosting). */
function bp_ffmpeg_install(): array
{
    if (!bp_can_shell()) return ['error' => 'This hosting does not let the website run programs (shell_exec is off) — frames keep coming from your phone when the Auto Upload page is open.'];
    $arch = trim((string) @shell_exec('uname -m 2>/dev/null'));
    $gzArch = ['x86_64' => 'x64', 'aarch64' => 'arm64', 'arm64' => 'arm64'][$arch] ?? '';
    $pkg = ['x86_64' => 'amd64', 'aarch64' => 'arm64', 'arm64' => 'arm64'][$arch] ?? '';
    if ($pkg === '') return ['error' => 'Unknown server type (' . ($arch ?: '?') . ') — no ready ffmpeg for it.'];
    $bin = dirname(bp_dir()) . '/bin'; if (!is_dir($bin)) @mkdir($bin, 0755, true);
    $free = @disk_free_space($bin); if ($free !== false && $free < 300 * 1048576) return ['error' => 'Not enough free space on the hosting (needs about 300 MB while installing).'];
    $why = [];

    // 1) GitHub .gz (no tar / xz needed)
    if (function_exists('gzopen')) {
        $base = getenv('FF_TEST_GZ') ?: 'https://github.com/eugeneware/ffmpeg-static/releases/download/b6.0';
        $okAll = true;
        foreach (['ffmpeg', 'ffprobe'] as $n) {
            $gz = "{$bin}/{$n}.gz";
            $e = bp_dl("{$base}/{$n}-linux-{$gzArch}.gz", $gz);
            if ($e !== '') { $why[] = "GitHub {$n}: download failed ({$e})"; $okAll = false; break; }
            $u = bp_gunzip($gz, "{$bin}/{$n}"); @unlink($gz);
            if (!$u) { $why[] = "GitHub {$n}: could not unpack"; $okAll = false; break; }
        }
        if ($okAll) {
            if (($ver = bp_ff_runs($bin)) !== '') return ['ok' => true, 'version' => $ver];
            $why[] = 'GitHub ffmpeg was put in place but does not run here';
        }
        @unlink("{$bin}/ffmpeg"); @unlink("{$bin}/ffprobe");
    } else $why[] = 'PHP zlib is off';

    // 2) .tar.xz (only if the hosting has tar + xz)
    $url = getenv('FF_TEST_URL') ?: "https://johnvansickle.com/ffmpeg/releases/ffmpeg-release-{$pkg}-static.tar.xz";
    $tar = $bin . '/ffmpeg.tar.xz';
    $e = bp_dl($url, $tar);
    if ($e !== '') return ['error' => implode(' · ', array_merge($why, ["tar.xz: download failed ({$e})"]))];
    $tmp = $bin . '/x'; @shell_exec('rm -rf ' . escapeshellarg($tmp)); @mkdir($tmp, 0755, true);
    @shell_exec('tar -xJf ' . escapeshellarg($tar) . ' -C ' . escapeshellarg($tmp) . ' 2>&1');
    $found = trim((string) @shell_exec('find ' . escapeshellarg($tmp) . ' -type f \( -name ffmpeg -o -name ffprobe \) 2>/dev/null'));
    foreach (array_filter(explode("\n", $found)) as $f) { @rename($f, $bin . '/' . basename($f)); @chmod($bin . '/' . basename($f), 0755); }
    @shell_exec('rm -rf ' . escapeshellarg($tmp)); @unlink($tar);
    if (!is_file($bin . '/ffmpeg')) return ['error' => implode(' · ', array_merge($why, ['tar.xz: could not unpack (tar / xz missing)']))];
    if (($ver = bp_ff_runs($bin)) === '') { @unlink($bin . '/ffmpeg'); @unlink($bin . '/ffprobe'); return ['error' => implode(' · ', array_merge($why, ['ffmpeg was put in place but this hosting does not let it run']))]; }
    return ['ok' => true, 'version' => $ver];
}

/** frames from the video with ffmpeg on this server (when there is one); else the panel page sends them from the browser */
function bp_server_frames(array $v): array
{
    $ff = bp_bin('ffmpeg'); if ($ff === '') return [];
    $fp = bp_bin('ffprobe'); $out = [];
    $dur = $fp !== '' ? (float) trim((string) @shell_exec(escapeshellarg($fp) . ' -v error -show_entries format=duration -of csv=p=0 ' . escapeshellarg(bp_file($v)) . ' 2>/dev/null')) : 0.0;
    if ($dur <= 0) $dur = 10.0;
    foreach ([0.15, 0.5, 0.85, 0.97] as $i => $p) {   // the last one = 1 second before the end (the final beat: the owner's END text, like "UNSOLVABLE")
        $jpg = bp_dir('frames') . "/{$v['id']}_{$i}.jpg";
        @shell_exec(escapeshellarg($ff) . ' -y -ss ' . number_format($p > 0.9 ? max(0.5, $dur - 1.0) : max(0.5, $dur * $p), 2, '.', '') . ' -i ' . escapeshellarg(bp_file($v)) . ' -frames:v 1 -vf scale=512:-2 -q:v 5 ' . escapeshellarg($jpg) . ' 2>/dev/null');
        if (is_file($jpg) && filesize($jpg) > 1000) { $out[] = base64_encode((string) file_get_contents($jpg)); @unlink($jpg); }
    }
    return $out;
}

/** 🧠 an AI is there for titles: the AI Replies key, or else your 🤖 agent's key */
function bp_ai_ok(): bool { return ai_ready() || (function_exists('ag_key') && ag_key(ag_cfg()['provider']) !== ''); }
function bp_text(string $system, string $user, int $max = 600, int $timeout = 30, bool $smart = false): ?string
{
    if (ai_ready()) { $t = ai_call($system, $user, $max, $timeout); if (!$t) $GLOBALS['bp_ai_err'] = 'AI Replies key: no answer'; return $t; }
    if (!function_exists('ag_text')) return null;
    $r = ag_text($system, $user, $max, $smart);
    if (empty($r['text'])) $GLOBALS['bp_ai_err'] = (string) ($r['error'] ?? 'empty answer');
    return $r['text'] ?? null;
}

/** the AI with pictures (OpenAI or Claude, whichever key is saved — or your agent's) */
function bp_ai_vision(string $system, string $text, array $jpgs, int $maxTokens = 700, bool $smart = false): ?string
{
    if (!bp_ai_ok() || !$jpgs) return null;
    if (ai_ready()) { $c = ai_cfg(); $model = ai_model($c); $key = ai_key(); $url = ai_url($c); }
    else {   // 🤖 the agent's AI — light jobs: the cheap Haiku · $smart (titles): the agent's own model
        $a = ag_cfg(); $c = ['provider' => $a['provider']]; $key = ag_key($a['provider']);
        $model = $a['provider'] === 'anthropic' && !$smart ? 'claude-haiku-5-5' : ag_model($a);
        $url = $a['provider'] === 'custom' ? (str_ends_with($a['custom_url'], '/chat/completions') ? $a['custom_url'] : $a['custom_url'] . '/chat/completions') : AG_PROVIDERS[$a['provider']]['url'];
        if (ag_use()['usd'] >= $a['daily']) { $GLOBALS['bp_ai_err'] = 'the agent\'s daily cost limit ($' . $a['daily'] . ') is reached'; return null; }
    }
    if ($c['provider'] === 'anthropic') {
        $content = array_map(fn ($b) => ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => 'image/jpeg', 'data' => $b]], $jpgs);
        $content[] = ['type' => 'text', 'text' => $text];
        [$code, $j, $raw] = yt_http('POST', 'https://api.anthropic.com/v1/messages', ['x-api-key: ' . $key, 'anthropic-version: 2023-06-01', 'content-type: application/json'],
            json_encode(['model' => $model, 'max_tokens' => $maxTokens, 'system' => $system, 'messages' => [['role' => 'user', 'content' => $content]]]), 60);
        $txt = bp_ai_answer($j);
        if ($code === 200 && $txt === '' && ($j['stop_reason'] ?? '') === 'max_tokens') {   // 🧠 the model thought first and used up all the room: once more with much more room
            [$code, $j, $raw] = yt_http('POST', 'https://api.anthropic.com/v1/messages', ['x-api-key: ' . $key, 'anthropic-version: 2023-06-01', 'content-type: application/json'],
                json_encode(['model' => $model, 'max_tokens' => max(4000, $maxTokens * 6), 'system' => $system, 'messages' => [['role' => 'user', 'content' => $content]]]), 90);
            $txt = bp_ai_answer($j);
        }
        $ok = $code === 200 && $txt !== '';
        if (ai_ready()) ai_add_usage((int) ($j['usage']['input_tokens'] ?? 0), (int) ($j['usage']['output_tokens'] ?? 0), $ok, $ok ? '' : 'vision ' . $code);
        elseif ($ok) ag_cost(['provider' => 'anthropic', 'model' => $model, 'custom_model' => ''], (int) ($j['usage']['input_tokens'] ?? 0), (int) ($j['usage']['output_tokens'] ?? 0));
        if (!$ok) $GLOBALS['bp_ai_err'] = 'picture AI: ' . bp_ai_errtxt($code, $j, (string) $raw);
        return $ok ? $txt : null;
    }
    $content = [['type' => 'text', 'text' => $text]];
    foreach ($jpgs as $b) $content[] = ['type' => 'image_url', 'image_url' => ['url' => 'data:image/jpeg;base64,' . $b, 'detail' => 'low']];
    [$code, $j, $raw] = yt_http('POST', $url, ['Authorization: Bearer ' . $key, 'Content-Type: application/json'],
        json_encode(['model' => $model, ($c['provider'] === 'openai' ? 'max_completion_tokens' : 'max_tokens') => $maxTokens, 'messages' => [['role' => 'system', 'content' => $system], ['role' => 'user', 'content' => $content]]]), 60);
    $txt = bp_ai_answer($j);
    if ($code === 200 && $txt === '' && ($j['choices'][0]['finish_reason'] ?? '') === 'length') {   // 🧠 a thinking model used up the room: once more with much more
        [$code, $j, $raw] = yt_http('POST', $url, ['Authorization: Bearer ' . $key, 'Content-Type: application/json'],
            json_encode(['model' => $model, ($c['provider'] === 'openai' ? 'max_completion_tokens' : 'max_tokens') => max(4000, $maxTokens * 6), 'messages' => [['role' => 'system', 'content' => $system], ['role' => 'user', 'content' => $content]]]), 90);
        $txt = bp_ai_answer($j);
    }
    $ok = $code === 200 && $txt !== '';
    if (ai_ready()) ai_add_usage((int) ($j['usage']['prompt_tokens'] ?? 0), (int) ($j['usage']['completion_tokens'] ?? 0), $ok, $ok ? '' : 'vision ' . $code);
    elseif ($ok) ag_cost(ag_cfg(), (int) ($j['usage']['prompt_tokens'] ?? 0), (int) ($j['usage']['completion_tokens'] ?? 0));
    if (!$ok) $GLOBALS['bp_ai_err'] = 'picture AI: ' . bp_ai_errtxt($code, $j, (string) $raw);
    return $ok ? $txt : null;
}
/** the text of an AI answer, whatever shape it has (Claude blocks · OpenAI string · a list of parts) */
function bp_ai_answer($j): string
{
    if (!is_array($j)) return '';
    $t = '';
    if (isset($j['content']) && is_array($j['content'])) foreach ($j['content'] as $b) if (is_array($b) && ($b['type'] ?? '') === 'text') $t .= (string) $b['text'];
    $m = $j['choices'][0]['message']['content'] ?? null;
    if (is_string($m)) $t .= $m;
    elseif (is_array($m)) foreach ($m as $b) $t .= is_array($b) ? (string) ($b['text'] ?? '') : (string) $b;
    return trim($t);
}
function bp_ai_errtxt(int $code, $j, string $raw = ''): string
{
    $m = is_array($j) ? ($j['error']['message'] ?? $j['error'] ?? $j['message'] ?? '') : '';
    if ($code === 200) {   // it answered, but with no text: say what came back
        $why = (string) ($j['choices'][0]['finish_reason'] ?? $j['stop_reason'] ?? '');
        return 'HTTP 200 but no text in the answer' . ($why !== '' ? " ({$why})" : '') . ' — ' . mb_substr(preg_replace('/"data":"[^"]{40,}"/', '"data":"…"', $raw), 0, 160);
    }
    return ($code ? "HTTP {$code}" : 'no connection') . ($m && is_string($m) ? ' — ' . mb_substr($m, 0, 140) : '');
}

/** 👀 what is really in the video: the AI looks at its frames once, soon after it arrives → $v['seen'] (titles + your agent use it) */
function bp_describe(array &$v, array $jpgs): bool
{
    if (function_exists('ag_tag')) ag_tag('frames');
    if (!$jpgs || !empty($v['seen'])) return false;
    if (count($jpgs) < 4 && function_exists('vi_fdir') && is_file($ef = vi_fdir($v['id']) . '/7.jpg') && filesize($ef) > 1000) $jpgs[] = base64_encode((string) file_get_contents($ef));   // the final beat (97%)
    $clubs = function_exists('ck_load') ? implode(', ', array_map(fn ($c) => $c['s'] . ' = ' . $c['name'], array_filter(ck_load()['roster'], fn ($c) => !empty($c['on'])))) : '';
    $gl = implode('; ', array_map(fn ($g) => $g[0] . ' = ' . $g[1], tg_games()));
    $t = bp_ai_vision('You look at frames from a short gaming / football animation video. Describe ONLY what you really see, in plain English, max 70 words: '
        . 'the game type, which countries / flags / clubs / teams / numbers / heroes / signs / players are there (names written on screen count), the prize or goal, what happens, the setting and colors, any text on screen. '
        . ($clubs !== '' ? 'Club Kick (one of our games) shows FOOTBALL CLUBS, not countries: each player wears his club\'s kit and has a board with the club\'s emblem (our own design) and its name or short name under it. The short names: ' . $clubs . '. When you see these, the video is Club Kick and they are clubs (write the full club name), not countries. ' : '')
        . 'Do not guess anything you cannot see. Reply ONLY with JSON {"what":"…","countries":["every country whose flag or name you can clearly see, in English — not clubs"],"clubs":["every football club whose name or short name you can clearly see, full club name — empty if none"],'
        . '"names":["player / team / hero names written clearly on screen — empty if none"],"winner":"the country / name that wins, only if you can clearly see it, else empty",'
        . '"top":"the big hook text banner at the TOP of the video during the game (exact words as written, e.g. MOMENT BEFORE SHOCK) — empty if none","end":"the big text shown at the very END of the video (the LAST image; exact words, e.g. UNSOLVABLE) — empty if none",'
        . '"game":"which of OUR games this is, judged ONLY from the pictures — one of these names exactly, or empty if you cannot tell: ' . $gl . '","game_sure":true or false (true only when the pictures clearly show it)}. '
        . 'The FILE NAME CAN BE WRONG (the owner sometimes exports with the name of another game): never take the game from the name, only from what the pictures show. The images are in time order; the last one is from 1 second before the end.'
        . (bp_roblox($v) ? ' THIS VIDEO WAS MADE IN ROBLOX (Roblox Studio) with the owner\'s own Roblox avatar characters: in "what", say it is a Roblox video and describe what happens in it. "game" may still be one of our games when the pictures clearly show that idea.' : ''),
        'What is in this video? The file name says (may be wrong): ' . ($v['about'] ?: 'nothing'), $jpgs, 900);
    if (!$t) { $v['seen_err'] = (string) ($GLOBALS['bp_ai_err'] ?? 'no answer'); return false; }
    $v['seen'] = $t; bp_seen_fix($v);
    unset($v['seen_err']);
    if (($v['seen_game'] ?? '') !== '' && !empty($v['seen_game_sure'])) bp_set_game($v, $v['seen_game'], 'ছবিতে দেখা গেছে');
    return true;
}

/** an AI answer → JSON, forgiving the usual slips: ```json fences, text around it, real line breaks inside the texts, a comma before } */
function bp_json(string $t): ?array
{
    $a = strpos($t, '{'); $b = strrpos($t, '}'); if ($a === false || $b === false || $b < $a) return null;
    $j = substr($t, $a, $b - $a + 1);
    $r = json_decode($j, true); if (is_array($r)) return $r;
    $o = ''; $in = false; $esc = false;   // line breaks / tabs inside "…" → \n / \t
    for ($i = 0, $n = strlen($j); $i < $n; $i++) {
        $c = $j[$i];
        if ($in) {
            if ($esc) { $esc = false; $o .= $c; continue; }
            if ($c === '\\') { $esc = true; $o .= $c; continue; }
            if ($c === '"') { $in = false; $o .= $c; continue; }
            if ($c === "\n") { $o .= '\\n'; continue; } if ($c === "\r") continue; if ($c === "\t") { $o .= '\\t'; continue; }
            $o .= $c;
        } else { if ($c === '"') $in = true; $o .= $c; }
    }
    $o = preg_replace('/,\s*([}\]])/', '$1', $o);
    $r = json_decode($o, true);
    return is_array($r) ? $r : null;
}

/** the frames answer → what / countries / names / winner (also mends an answer with ```json fences or one that was cut off) */
function bp_seen_fix(array &$v): void
{
    $t = trim((string) ($v['seen'] ?? ''));
    if ($t === '' || !str_contains($t, '"what"')) return;
    $t = trim(preg_replace('/^```(?:json)?|```$/m', '', $t));
    $r = preg_match('/\{.*\}/s', $t, $m) ? json_decode($m[0], true) : null;
    if (!is_array($r)) {   // cut off / broken: take the parts one by one
        $r = [];
        if (preg_match('/"what"\s*:\s*"((?:[^"\\\\]|\\\\.)*)"?/s', $t, $m)) $r['what'] = stripcslashes($m[1]);
        foreach (['countries', 'clubs', 'names'] as $k) if (preg_match('/"' . $k . '"\s*:\s*\[([^\]]*)\]?/s', $t, $m) && preg_match_all('/"((?:[^"\\\\]|\\\\.)*)"?/', $m[1], $mm)) $r[$k] = $mm[1];
        if (preg_match('/"winner"\s*:\s*"([^"]*)"/', $t, $m)) $r['winner'] = $m[1];
    }
    $clean = fn ($a) => array_values(array_unique(array_filter(array_map(fn ($x) => mb_substr(trim((string) $x), 0, 40), (array) $a), fn ($x) => $x !== '' && mb_strlen($x) > 1)));
    $v['seen'] = mb_substr(trim((string) ($r['what'] ?? '')), 0, 700) ?: mb_substr($t, 0, 700);
    $v['seen_countries'] = array_slice($clean($r['countries'] ?? []), 0, 12);
    $v['seen_names'] = array_slice($clean($r['names'] ?? []), 0, 6);
    $v['seen_clubs'] = array_slice($clean($r['clubs'] ?? []), 0, 12);
    $v['seen_winner'] = mb_substr(trim((string) ($r['winner'] ?? '')), 0, 40);
    if (!isset($r['top']) && preg_match('/"top"\s*:\s*"([^"]*)"/', $t, $m)) $r['top'] = $m[1];
    if (!isset($r['end']) && preg_match('/"end"\s*:\s*"([^"]*)"/', $t, $m)) $r['end'] = $m[1];
    $v['seen_top'] = mb_substr(trim((string) ($r['top'] ?? '')), 0, 60);   // 🎬 the owner's hook banner (for the hook list and the next video plan)
    $v['seen_end'] = mb_substr(trim((string) ($r['end'] ?? '')), 0, 60);
    if (!isset($r['game']) && preg_match('/"game"\s*:\s*"([^"]*)"/', $t, $m)) $r['game'] = $m[1];
    if (!isset($r['game_sure']) && preg_match('/"game_sure"\s*:\s*(true|false)/', $t, $m)) $r['game_sure'] = $m[1] === 'true';
    $v['seen_game'] = bp_game((string) ($r['game'] ?? ''));                 // 🎮 the game the pictures show (the file name can be wrong)
    $v['seen_game_sure'] = !empty($r['game_sure']) && $r['game_sure'] !== 'false';
}

/** 🎮 the video is really this game (the name was wrong): "about" gets the right game, so the numbers, hashtags and the next video plan count it there */
function bp_set_game(array &$v, string $gid, string $why): bool
{
    $G = tg_games(); if (!isset($G[$gid])) return false;
    $old = (string) ($v['about'] ?? '');
    if (bp_game($old) === $gid) return false;
    $rest = $old;
    foreach ($G as $g) $rest = preg_replace('/\b' . preg_quote(mb_strtolower($g[0]), '/') . '\b|\b' . preg_quote(str_replace(' ', '', mb_strtolower($g[0])), '/') . '\b/iu', ' ', $rest);
    $rest = trim(preg_replace('/\s{2,}/', ' ', $rest), " —-");
    $v['about'] = mb_strtolower($G[$gid][0]) . ($rest !== '' ? ' — ' . $rest : '');
    $v['name_fix'] = ['from' => $old, 'to' => $v['about'], 'why' => $why, 'at' => time()];
    $msg = '🔎 নাম ভুল ছিল: “' . ($v['name'] ?? '') . '” আসলে ' . $G[$gid][0] . ' (' . $why . ') — ঠিক করে নিলাম';
    if (function_exists('ag_log')) ag_log('did', $msg, []);
    $GLOBALS['bp_fix_log'][] = $msg;
    return true;
}

/** #️⃣ keep only the first $max hashtags in a text (Instagram: 5 · YouTube: 15 — above that YouTube ignores them all) */
function bp_cap_tags(string $text, int $max): string
{
    $n = 0;
    $out = preg_replace_callback('/(?<![\p{L}\p{N}_&])#[\p{L}\p{N}_]+/u', function ($m) use (&$n, $max) { return ++$n <= $max ? $m[0] : ''; }, $text);
    return trim(preg_replace(['/[ \t]{2,}/', '/[ \t]+$/m', '/\n{3,}/'], [' ', '', "\n\n"], $out));
}

/** 📸 Instagram's 5: the game, the 2 main countries / names, #football #soccer */
function bp_ig_tags(array $v, string $game): array
{
    $h = fn ($t) => '#' . mb_strtolower(preg_replace('/[^\p{L}\p{N}_]/u', '', (string) $t));
    $who = array_slice(array_merge((array) ($v['seen_clubs'] ?? []), (array) ($v['seen_countries'] ?? []), (array) ($v['seen_names'] ?? [])), 0, 2);
    $all = bp_roblox($v) ? array_merge(['#roblox'], $game !== '' ? ['#' . $game] : [], array_map($h, array_slice($who, 0, 1)), ['#robloxgames', '#robloxshorts', '#football'])
        : array_merge($game !== '' ? ['#' . $game] : [], array_map($h, $who), ['#football', '#soccer', '#reels', '#gaming']);
    return array_slice(array_values(array_unique($all)), 0, 5);
}

/** the titles already used (never the same title twice) */
function bp_used(): array
{
    $u = [];
    foreach (bp_list() as $v) if ($v['title'] !== '') $u[tg_key($v['title'])] = 1;
    foreach ((array) json_decode((string) (setting_get('bp_used') ?? '[]'), true) as $k) $u[$k] = 1;
    return $u;
}

/** writes the title + description (+ hashtags) of a video: AI with frames → AI with the name → the built-in hook mix */
function bp_write(array &$v, array $jpgs = []): bool
{
    if (function_exists('ag_tag')) ag_tag('titles');
    $GLOBALS['bp_ai_err'] = '';
    $tg = tg_cfg(); $short = $tg['len'] === 'short'; $used = array_diff_key(bp_used(), vt_winner_keys());   // 🔁 viral winners may come again (a series)
    $about = $v['about'] !== '' ? $v['about'] : 'a short gaming / football video';
    bp_seen_fix($v);
    $game = bp_game_v($v); $rbx = bp_roblox($v);   // 🟥 made in Roblox Studio
    $explore = false; $P = function_exists('gb_hint') ? gb_hint($explore) : [];   // 🧠 what works on this channel
    $tags = bp_hashtags($v, $game, $tg, [], $P);
    $cs = (array) ($v['seen_countries'] ?? []); $ns = (array) ($v['seen_names'] ?? []); $cl = (array) ($v['seen_clubs'] ?? []);
    if (bp_ai_ok()) {
        $aud = function_exists('ag_cfg') ? (AG_AUDIENCE[ag_cfg()['audience']]['say'] ?? 'a worldwide English-speaking audience') : 'a worldwide English-speaking audience';
        $sys = 'You write YouTube Shorts / Instagram Reels / Facebook Reels titles and descriptions for ' . $aud . ' (English). '
            . 'Title: a 100% curiosity hook that makes people stop scrolling — follow the TITLE RULES below. Description: 2-3 short lines about what happens in the video with natural search keywords, '
            . 'then a line asking viewers to comment. SEO: the FIRST line of the description must hold the main search words (the game name, football / soccer, and the countries, clubs or names in the video), '
            . 'and every country or club seen in the video must be named once in the description, naturally. '
            . 'Hashtags: one hashtag for EACH country or club seen (e.g. #brazil, #realmadrid), one for each name clearly written on screen, plus 2-3 football / soccer keyword hashtags (lowercase, no spaces). '
            . 'ALSO write one caption for each other platform, in the style that works THERE: '
            . 'Facebook Reels = the FIRST LINE is a scroll-stopping hook (the same challenge-question idea as the title, may be a little longer, ending with the channel emoji), then ONE friendly line that asks people to comment their pick, then 2-3 hashtags; '
            . 'Instagram Reels = a strong first-line hook, short lines with a few emojis, a "save / share with a friend" nudge — NO hashtags (5 are added for you; Instagram allows only 5). '
            . 'Never use real people\'s names (players, celebrities) in titles or hashtags unless they are really in the video. '
            . 'Pinned comment (YouTube, posted by the creator and pinned on top): ONE short, friendly line (max 150 characters, 1-2 emojis) that asks viewers an easy question about THIS video they can answer in one word or emoji — e.g. their pick of country / player / number, or "did you see it coming?" — so they reply under it. Never reveal the ending, no links, no "subscribe" begging. '
            . 'Reply ONLY with JSON {"title":"…","description":"…","hashtags":["#…"],"facebook":"…","instagram":"…","pinned":"…"}.';
        $sys .= "\n" . vt_rules($short);   // 🔥 what viral Shorts channels do + this channel's winning formats
        if ($rbx) $sys .= "\nTHIS IS A ROBLOX VIDEO (made in Roblox Studio with the owner's own Roblox avatars). It MUST say so everywhere: the TITLE contains the word \"Roblox\" naturally (e.g. \"Roblox Cup Kick: …\" or \"… in Roblox\") — #roblox is added at its end for you, do not add hashtags to the title; "
            . "the FIRST line of the description says it is a Roblox video (Roblox + the game / what happens); the hashtags start with #roblox and add 2-3 Roblox ones (e.g. #robloxgames, #robloxshorts, #robloxedit) before the others; "
            . "the Facebook caption and the Instagram caption also say Roblox in their first line. Use Roblox trends and words Roblox players search for, but stay true to the video.";
        if ($P) $sys .= gb_hint_text($P);
        if (function_exists('tr_brief') && ($tw = tr_brief()) !== '') $sys .= "\n" . $tw;   // 📈 what goes viral right now (Trend Watch app)
        $TS = function_exists('tr_style') ? tr_style() : []; if ($TS) $sys .= tr_style_text($TS);   // 🎯 …and the owner's rule: follow that style
        if ($explore) $sys .= "\nThis time try a NEW, different title style than usual (an experiment).";
        $user = "What the video is about (from its file name): {$about}\n" . (!empty($v['seen']) ? "What is really in the video (seen in its frames): {$v['seen']}\n" : '')
            . ($cl ? 'Football clubs seen in the video (Club Kick — clubs, not countries): ' . implode(', ', $cl) . "\n" : '') . ($cs ? 'Countries seen in the video: ' . implode(', ', $cs) . "\n" : '') . ($ns ? 'Names clearly written on screen: ' . implode(', ', $ns) . "\n" : '')
            . (!empty($v['seen_winner']) ? "Who wins (do NOT reveal it in the title): {$v['seen_winner']}\n" : '') . vt_winners_text()
            . (($les = (string) (setting_get('vi_lessons') ?? '')) !== '' ? "Lessons from this channel's own videos (retention + views) — follow them:\n{$les}\n" : '') . ($game !== '' ? 'The game: ' . tg_games()[$game][0] . "\n" : '') . "Do not reuse these titles: " . implode(' | ', array_slice(array_keys($used), -40));
        $txt = $jpgs ? bp_ai_vision($sys, $user . "\nThe pictures are frames from the video — describe what really happens.", $jpgs, 1400, true) : null;
        if ($txt && !preg_match('/\{.*"title".*\}/s', $txt)) $txt = null;   // the picture-AI did not answer in the right shape
        $jpgsFailed = !$txt;
        if (!$txt) $txt = bp_text($sys, $user, 1400, 45, true);   // no pictures, or the model cannot see pictures → from the name
        $r = $txt ? bp_json($txt) : null;
        if (is_array($r) && trim((string) ($r['title'] ?? '')) !== '' && isset($used[tg_key((string) $r['title'])])) {   // a title used before → ask once more for a new one
            $t2 = bp_text($sys, $user . "\nDo NOT use this title (already used): " . $r['title'] . " — write a different one.", 1400, 45, true);
            $r2 = $t2 ? bp_json($t2) : null;
            $r = is_array($r2) && trim((string) ($r2['title'] ?? '')) !== '' && !isset($used[tg_key((string) $r2['title'])]) ? $r2 : ['used' => (string) $r['title']];
        }
        if (is_array($r) && trim((string) ($r['title'] ?? '')) !== '') {
            $all = bp_hashtags($v, $game, $tg, (array) ($r['hashtags'] ?? []), $P);
            if (!empty($TS['desc_known'])) $all = array_slice($all, 0, max(3, $TS['desc_tags']));   // 🎯 as many hashtags as the viral ones use
            $v['title'] = bp_title_tags(vt_brand((string) $r['title']), !empty($TS) && $TS['title_share'] >= 0.5 ? $TS['title_tags'] : 0, $all);   // (the AI forgot them → the first of ours)
            $dt = trim((string) ($r['description'] ?? ''));
            if (!empty($TS['desc_known'])) $dt = bp_cap_tags($dt, 0);   // (its hashtags are the list below — not twice)
            $v['desc'] = mb_substr($dt, 0, 1500) . "\n\n" . implode(' ', $all);
            $v['fb'] = mb_substr(trim((string) ($r['facebook'] ?? '')), 0, 2000);
            $v['pin'] = mb_substr(trim(bp_cap_tags((string) ($r['pinned'] ?? ''), 0)), 0, 300) ?: bp_pin_default($v, $game);
            $ig = trim(bp_cap_tags(mb_substr(trim((string) ($r['instagram'] ?? '')), 0, 2000), 0));
            $v['ig'] = $ig !== '' ? $ig . "\n\n" . implode(' ', bp_ig_tags($v, $game)) : '';
            $v['src'] = ($jpgs && !$jpgsFailed || !empty($v['seen']) ? 'ai-frames' : 'ai-name') . ($P ? '+brain' : ($explore ? '+new' : ''));
            unset($v['ai_err']);
            if ($rbx) bp_roblox_fix($v);
            return true;
        }
    }
    if (bp_ai_ok()) $v['ai_err'] = ($GLOBALS['bp_ai_err'] ?? '') !== '' ? $GLOBALS['bp_ai_err']
        : (isset($r['used']) ? 'the AI twice gave a title used before (' . mb_substr($r['used'], 0, 60) . ')'
        : ($txt ? 'the AI answer could not be read: ' . mb_substr(preg_replace('/\s+/', ' ', $txt), 0, 120) : 'no answer'));
    // no AI: a hook from the built-in mix + a description built from the name
    $skip = $used;
    $cands = tg_short('video', $P ? 6 : 1, $skip);
    $t = $P ? gb_pick_title($cands, $P) : ($cands[0] ?? 'Watch Till The End 👀');
    if ($t === '') $t = 'Watch Till The End 👀';
    $words = $v['about'] !== '' ? ucwords($v['about']) : '';
    if ($words !== '' && !$short) $t = mb_substr($words, 0, 50) . ' — ' . $t;
    $v['title'] = mb_substr($t, 0, 95);
    $kw = ($cs ? implode(' vs ', array_slice($cs, 0, 8)) . " ⚽\n" : '') . ($words !== '' ? "{$words} 🎬" . ($game !== '' ? ' — ' . tg_games()[$game][1] . ' race to the prize. ' . tg_games()[$game][3] . ' wins?' : '') . "\n" : '');
    $v['desc'] = trim($kw . "Watch till the end — the last second is the best part! 👀\nWhat would you do? Tell us in the comments 👇\n\n🎮 gaming · ⚽ football · 😂 fun shorts · 🔥 viral challenge" . ($tags ? "\n\n" . implode(' ', $tags) : ''));
    $v['fb'] = $t . "\n" . ($words !== '' ? $words . ' — ' : '') . "who do you think wins? 👇\n" . implode(' ', array_slice($tags, 0, 3));
    $v['pin'] = bp_pin_default($v, $game);
    $v['ig'] = $t . "\n\n" . ($words !== '' ? $words . " 🎮\n" : '') . "Watch till the end 👀\nSave this & send it to a friend who would lose 😂\n\n" . implode(' ', bp_ig_tags($v, $game));
    $v['src'] = 'built-in' . ($P ? '+brain' : ($explore ? '+new' : ''));
    if ($rbx) bp_roblox_fix($v);
    return false;
}

/** a title with $n hashtags at its end (the viral style; 0 = none) — its own first, then from $fill — never longer than 95 characters (cut at a word) */
function bp_title_tags(string $t, int $n, array $fill = []): string
{
    preg_match_all('/(?<![\p{L}\p{N}_&])#[\p{L}\p{N}_]+/u', $t, $m); $tags = array_slice(array_values(array_unique($m[0])), 0, $n);
    foreach ($fill as $f) { if (count($tags) >= $n) break; if (!in_array(mb_strtolower($f), array_map('mb_strtolower', $tags), true)) $tags[] = $f; }
    $head = trim(preg_replace(['/(?<![\p{L}\p{N}_&])#[\p{L}\p{N}_]+/u', '/\s{2,}/'], ['', ' '], $t));
    $tail = $tags ? ' ' . implode(' ', $tags) : '';
    if (mb_strlen($head . $tail) > 95) { $head = preg_replace('/\s+\S*$/u', '', mb_substr($head, 0, max(20, 95 - mb_strlen($tail)))); }
    return mb_substr($head . $tail, 0, 95);
}

/** 🟥 a Roblox video, whoever wrote its texts: Roblox in the title (+ #roblox), the description, Facebook and Instagram */
function bp_roblox_fix(array &$v): void
{
    if (trim((string) $v['title']) !== '') $v['title'] = bp_roblox_title((string) $v['title']);
    $d = (string) ($v['desc'] ?? ''); $text = preg_replace('/(?<![\p{L}\p{N}_&])#[\p{L}\p{N}_]+/u', '', $d);
    if ($d !== '' && !preg_match('/\broblox\b/i', $text)) $d = "🎮 Roblox video\n" . $d;
    if ($d !== '' && !preg_match('/#roblox\b/i', $d)) $d = rtrim($d) . ' #roblox';
    $v['desc'] = $d;
    foreach (['fb', 'ig'] as $k) { $c = (string) ($v[$k] ?? ''); if ($c !== '' && !preg_match('/\broblox\b/i', preg_replace('/(?<![\p{L}\p{N}_&])#[\p{L}\p{N}_]+/u', '', $c))) $v[$k] = 'Roblox 🎮 ' . $c; }
}

/** #️⃣ hashtags for SEO, most important first (YouTube ignores ALL hashtags when there are more than 15):
 *  #shorts · the game · every country seen · names clearly on screen · football keywords · the AI's own · my own (Title Generator) */
function bp_hashtags(array $v, string $game, array $tg, array $ai = [], array $P = []): array
{
    $h = fn ($t) => '#' . mb_strtolower(preg_replace('/[^\p{L}\p{N}_]/u', '', (string) $t));
    $own = tg_tags($game, ['autotag' => false] + $tg);                       // my own hashtags
    $auto = $tg['autotag'] ? tg_tags($game, ['tags' => ''] + $tg) : [];      // #shorts #football … + the game's set
    $first = $auto ? ['#shorts'] : [];
    if (bp_roblox($v)) array_push($first, '#roblox', '#robloxgames', '#robloxshorts');   // 🟥 made in Roblox Studio
    if ($game !== '') $first[] = '#' . $game;
    foreach ((array) ($v['seen_clubs'] ?? []) as $c) $first[] = $h($c);
    foreach ((array) ($v['seen_countries'] ?? []) as $c) $first[] = $h($c);
    foreach ((array) ($v['seen_names'] ?? []) as $n) $first[] = $h($n);
    $kw = $auto ? ['#football', '#soccer'] : [];
    $all = array_merge($first, $kw, array_map($h, $ai), array_slice($auto, 0, 6), $P['add_tags'] ?? [], $own);
    $drop = array_flip(array_map('mb_strtolower', $P['drop_tags'] ?? []));
    $out = [];
    foreach ($all as $t) { $k = mb_strtolower($t); if (mb_strlen($t) < 3 || isset($out[$k]) || isset($drop[$k])) continue; $out[$k] = $t; }
    return array_slice(array_values($out), 0, 15);
}

/** 📌 the pinned comment when the AI did not write one: a question people answer in one word */
function bp_pin_default(array $v, string $game): string
{
    $who = array_slice(array_merge((array) ($v['seen_clubs'] ?? []), (array) ($v['seen_countries'] ?? []), (array) ($v['seen_names'] ?? [])), 0, 3);
    $q = [
        $who ? 'Who are you cheering for — ' . implode(', ', $who) . '? 👇' : 'Who are you cheering for? Drop your pick below 👇',
        'Did you guess the winner before the end? 👀 Tell me below!',
        'Pause it now — who do you think gets it first? 👇',
    ];
    return $q[abs(crc32((string) $v['id'])) % count($q)];
}

/** the game of a video: from its file name, else from what its frames show (clubs → Club Kick) */
function bp_game_v(array $v): string
{
    $g = bp_game((string) ($v['about'] ?? ''));
    if (!empty($v['seen_clubs']) && ($g === '' || $g === 'cupkick')) return 'clubkick';
    return $g;
}

/** which game a file name is about ('player kick' → 'playerkick'), '' when none */
function bp_game(string $about): string
{
    $k = preg_replace('/[^a-z]/', '', strtolower($about));
    foreach (tg_games() as $id => $g) if ($k !== '' && (str_starts_with($k, $id) || str_contains($k, $id))) return $id;
    return '';
}

// ---------- 📅 times ----------
/** the next free time slot (your times of the day, Bangladesh time), one video per slot */
function bp_next_slot(array $taken, string $route = ''): int
{
    $R = bp_route($route); $tz = new DateTimeZone('Asia/Dhaka');
    $now = time() + 15 * 60;   // at least 15 minutes from now
    $perDay = bp_day_counts(array_keys(array_filter($taken, fn ($r) => (string) $r === $route)));   // 📅 each channel has its own videos-per-day
    for ($d = 0; $d < 400; $d++) {
        $day = (new DateTime('@' . ($now + $d * 86400)))->setTimezone($tz)->format('Y-m-d');
        if (($perDay[$day] ?? 0) >= $R['per_day']) continue;   // this day already has its videos
        foreach ($R['times'] as $t) {
            $ts = (new DateTime("{$day} {$t}", $tz))->getTimestamp();
            if ($ts < $now) continue;
            $near = false; foreach (array_keys($taken) as $o) if (abs($o - $ts) < 30 * 60) { $near = true; break; }   // Facebook / Instagram: never two videos within 30 min
            if (!$near) return $ts;
        }
    }
    return $now + 3600;
}

/** how many videos each day (Bangladesh date) already has: ['2026-12-18' => 2, …] */
function bp_day_counts(array $stamps): array
{
    $out = [];
    foreach ($stamps as $ts) if ($ts > 0) { $d = date('Y-m-d', (int) $ts); $out[$d] = ($out[$d] ?? 0) + 1; }
    return $out;
}

/** the video times of the list (for the per-day limit): [timestamp => route tag] */
function bp_taken(array $l, string $except = ''): array
{
    $t = [];
    foreach ($l as $v) if ($v['at'] && $v['id'] !== $except && !in_array($v['status'], ['error', 'dup'], true)) $t[(int) $v['at']] = (string) ($v['route'] ?? '');
    return $t;
}

// ---------- 🔌 Buffer ----------
// 🚦 Buffer counts every request (free plan: 150 in 15 min, 600 a day, and about 100 a day over 30 days). Every answer says how many are left.
// After "too many requests" (429) nothing goes to Buffer until its wait is over, and things that can wait (numbers, status checks) skip
// while only a few are left — so posting the videos always has requests to spare.
function bp_rl(): array { $j = json_decode((string) (setting_get('bp_rl') ?? ''), true); return is_array($j) ? $j : []; }
function bp_blocked(): int { $u = (int) (bp_rl()['until'] ?? 0); return $u > time() ? $u : 0; }
function bp_spare(int $keep = 40): bool
{
    if (bp_blocked()) return false;
    foreach ((array) (bp_rl()['left'] ?? []) as $x) if ((int) ($x['r'] ?? 99) < $keep && time() < (int) ($x['at'] ?? 0) + (int) ($x['t'] ?? 0)) return false;
    return true;
}
function bp_wait_text(int $until): string
{
    return 'Buffer API limit reached (the free plan allows only a few requests a day). Waiting until ' . date('j M, g:i A', $until) . ' (BD), then it tries again by itself.';
}
function bp_gql(string $query, array $vars = [], ?string $key = null): array
{
    $key = $key ?? bp_key();
    if ($key === '') return ['error' => 'No Buffer API key saved.'];
    if ($u = bp_blocked()) return ['error' => bp_wait_text($u), 'rl' => 1];   // 🚦 still waiting: don't even ask
    $url = 'https://api.buffer.com/graphql'; if ($tb = getenv('YT_TEST_BASE')) $url = preg_replace('#^https://[^/]+#', $tb, $url);   // (local tests: a fake server)
    $hd = []; $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 40, CURLOPT_CONNECTTIMEOUT => 6,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $key, 'Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode(['query' => $query, 'variables' => (object) $vars]),
        CURLOPT_HEADERFUNCTION => function ($c, $line) use (&$hd) { $p = strpos($line, ':'); if ($p) $hd[] = [strtolower(trim(substr($line, 0, $p))), trim(substr($line, $p + 1))]; return strlen($line); }]);
    $raw = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
    $j = $raw === false ? null : json_decode((string) $raw, true);
    // 🚦 what Buffer says is left (one "RateLimit" line per window: "15m"; r=98; t=897), and the wait after a 429
    $rl = bp_rl(); $left = []; $retry = 0;
    foreach ($hd as [$hn, $hv]) {
        if ($hn === 'ratelimit') foreach (explode(',', $hv) as $part) if (preg_match('/"([^"]+)"\s*;\s*r=(\d+)(?:\s*;\s*t=(\d+))?/', $part, $m)) $left[$m[1]] = ['r' => (int) $m[2], 't' => (int) ($m[3] ?? 0), 'at' => time()];
        if ($hn === 'retry-after') $retry = (int) $hv;
    }
    if ($left) $rl['left'] = $left;
    if (($rl['day'] ?? '') !== date('Y-m-d')) { $rl['day'] = date('Y-m-d'); $rl['calls'] = 0; }
    $rl['calls'] = (int) ($rl['calls'] ?? 0) + 1;   // requests sent today (for the agent / a look later)
    $isRl = $code === 429 || (is_array($j) && (string) ($j['errors'][0]['extensions']['code'] ?? '') === 'RATE_LIMIT_EXCEEDED');
    if ($isRl) { $rl['until'] = time() + max(300, $retry ?: 900); $rl['window'] = (string) ($j['errors'][0]['extensions']['window'] ?? ''); }
    setting_set('bp_rl', json_encode($rl));
    if ($isRl) return ['error' => bp_wait_text((int) $rl['until']), 'rl' => 1];
    if ($code === 401 || $code === 403) return ['error' => 'Buffer said the API key is not valid (' . $code . ').'];
    if (!is_array($j)) return ['error' => 'Buffer did not answer (' . ($code ?: 'no connection') . ').'];
    if (!empty($j['errors'])) return ['error' => 'Buffer: ' . mb_substr((string) ($j['errors'][0]['message'] ?? 'error'), 0, 200)];
    return ['data' => $j['data'] ?? []];
}

/** your Buffer channels: [[id, name, service, avatar], …] */
function bp_channels(?string $key = null): array
{
    $o = bp_gql('query { account { organizations { id name } } }', [], $key);
    if (isset($o['error'])) return $o;
    $out = [];
    foreach ((array) ($o['data']['account']['organizations'] ?? []) as $org) {
        $c = bp_gql('query Channels($input: ChannelsInput!) { channels(input: $input) { id name displayName service avatar isQueuePaused } }', ['input' => ['organizationId' => $org['id']]], $key);
        if (isset($c['error'])) return $c;
        foreach ((array) ($c['data']['channels'] ?? []) as $ch) $out[] = ['id' => $ch['id'], 'name' => $ch['displayName'] ?: $ch['name'], 'service' => strtolower((string) $ch['service']), 'avatar' => $ch['avatar'] ?? '', 'paused' => !empty($ch['isQueuePaused'])];
    }
    return ['channels' => $out];
}

/** Buffer's posting limit per channel for one day: [channelId => [limit, used, full]] (null when Buffer does not answer) */
function bp_limits(array $chanIds, int $at = 0): ?array
{
    if (!$chanIds) return [];
    $ck = md5(implode(',', $chanIds) . '|' . date('Y-m-d', $at ?: time())); $cache = json_decode((string) (setting_get('bp_limc') ?? ''), true) ?: [];
    if (isset($cache[$ck]) && time() - (int) $cache[$ck]['t'] < 1200) return $cache[$ck]['v'];   // 🚦 asked in the last 20 min: the same answer
    $r = bp_gql('query L($input: DailyPostingLimitsInput!) { dailyPostingLimits(input: $input) { channelId isAtLimit limit scheduled sent } }',
        ['input' => ['channelIds' => array_values($chanIds), 'date' => gmdate('Y-m-d\TH:i:s\Z', $at ?: time())]]);
    if (isset($r['error'])) return null;
    $out = [];
    foreach ((array) ($r['data']['dailyPostingLimits'] ?? []) as $x) $out[(string) $x['channelId']] = ['limit' => $x['limit'], 'used' => (int) $x['scheduled'] + (int) $x['sent'], 'full' => !empty($x['isAtLimit'])];
    $cache = array_filter($cache, fn ($x) => time() - (int) ($x['t'] ?? 0) < 1200); $cache[$ck] = ['t' => time(), 'v' => $out]; setting_set('bp_limc', json_encode($cache));
    return $out;
}

/** schedules one video on one channel; returns [postId, error] */
function bp_create(array $v, array $ch): array
{
    $c = bp_cfg();
    $meta = [];
    $svc = $ch['service'];
    if ($svc === 'youtube') $meta['youtube'] = ['title' => mb_substr($v['title'], 0, 100), 'type' => $c['yt_type'], 'categoryId' => '20', 'madeForKids' => (bool) $c['kids'], 'privacy' => 'public', 'notifySubscribers' => true];
    if ($svc === 'instagram') $meta['instagram'] = ['type' => 'reel', 'shouldShareToFeed' => true];
    if ($svc === 'facebook') $meta['facebook'] = ['type' => 'reel'];
    // each platform its own words: YouTube title + description; Facebook / Instagram their own caption when written
    $text = $svc === 'youtube' ? $v['desc'] : (trim((string) ($v[$svc === 'facebook' ? 'fb' : 'ig'] ?? '')) ?: $v['title'] . "\n\n" . $v['desc']);
    $text = bp_cap_tags($text, $svc === 'instagram' ? 5 : 15);   // Instagram allows only 5 hashtags · YouTube ignores all of them above 15
    $input = ['channelId' => $ch['id'], 'text' => mb_substr($text, 0, $svc === 'instagram' ? 2200 : 4900), 'schedulingType' => 'automatic', 'mode' => 'customScheduled',
              'dueAt' => gmdate('Y-m-d\TH:i:s\Z', (int) $v['at']), 'assets' => [['video' => ['url' => bp_url($v), 'metadata' => ['title' => mb_substr($v['title'], 0, 100)]]]]];
    if ($meta) $input['metadata'] = $meta;
    $r = bp_gql('mutation CreatePost($input: CreatePostInput!) { createPost(input: $input) { __typename ... on PostActionSuccess { post { id status } } ... on MutationError { message } } }', ['input' => $input]);
    if (isset($r['error'])) return [null, $r['error']];
    $p = $r['data']['createPost'] ?? [];
    if (!empty($p['post']['id'])) return [(string) $p['post']['id'], null];
    return [null, 'Buffer: ' . (string) ($p['message'] ?? ($p['__typename'] ?? 'not created'))];
}

function bp_post_status(string $id): ?string
{
    $r = bp_gql('query Post($input: PostInput!) { post(input: $input) { id status } }', ['input' => ['id' => $id]]);
    return isset($r['error']) ? null : (string) ($r['data']['post']['status'] ?? '');
}

// ---------- ⏱ the tick (cPanel cron every 10 minutes + whenever the page is open) ----------
function bp_tick(int $budget = 40): array
{
    $t0 = time(); $log = [];
    $lock = fopen(bp_dir() . '/.lock', 'c'); if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) return ['busy'];
    $got = bp_scan_inbox(); if ($got) $log[] = "📥 {$got} new video(s)";
    $c = bp_cfg(); $l = bp_list(); $orig = []; foreach ($l as $x) $orig[$x['id']] = json_encode($x);
    if (!is_file(bp_ledger_file())) bp_ledger_edit(function (array $L) use ($l) {   // 📒 first run: everything already sent goes into the ledger
        foreach ($l as $x) foreach ((array) ($x['posts'] ?? []) as $ck => $p) if (!empty($p['id'])) foreach (bp_ledger_keys($x, (string) $ck) as $k) $L[$k] = ['pid' => (string) $p['id'], 'vid' => $x['id'], 't' => time(), 'title' => mb_substr((string) $x['title'], 0, 80)];
        return $L;
    });
    if ($m = rz_leave_buffer()) $log[] = $m;
    $chans = array_merge(bp_key() !== '' ? (json_decode((string) (setting_get('bp_chans') ?? '[]'), true) ?: []) : [], rz_chans());   // 📘📸 Rizamo accounts are channels too
    $taken = bp_taken($l);
    $zOk = function_exists('zn_key') && zn_key() !== '';
    foreach ($l as &$v) {
        $rt = (string) ($v['route'] ?? ''); $R = bp_route($rt);
        if (time() - $t0 > $budget) break;
        if ($v['status'] === 'error' && (!bp_blocked() || rz_ready()) && empty($v['gone']) && preg_match('/Too many requests|API limit reached/i', (string) ($v['err'] ?? '')) && is_file(bp_file($v))) {
            $v['status'] = 'ready'; $v['tries'] = 0; $log[] = "🔁 {$v['title']}: trying again" . (bp_blocked() ? ' (Facebook / Instagram through Rizamo)' : " (Buffer's wait is over)");   // it failed only because of Buffer's limit
        }
        // 🛑 never the same video twice: an older copy (same bytes / same name + size) that is not a failed one wins
        if (in_array($v['status'], ['new', 'ready'], true)) {
            $older = array_values(array_filter($l, fn ($o) => $o['id'] !== $v['id'] && $o['added'] <= $v['added'] && !in_array($o['status'], ['error', 'dup'], true)));
            if ($d = bp_dup_of($older, (string) ($v['fp'] ?? ''), $v['name'], (int) $v['size'], $v['id'])) {
                $v['status'] = 'dup'; $v['err'] = 'Same video as “' . ($d['title'] ?: $d['name']) . '” (' . $d['id'] . ') — not posted again.'; $v['at'] = 0;
                @unlink(bp_file($v)); $v['gone'] = true; bp_log_dup($v['name'], $d); $log[] = "🛑 copy stopped: {$v['name']}"; continue;
            }
        }
        // 🛑 a failed copy of a video that is already going out: stop it for good (never retried, never re-sent)
        if ($v['status'] === 'error' && ($d = bp_twin($l, $v))) {
            $v['status'] = 'dup'; $v['err'] = 'Same video as “' . ($d['title'] ?: $d['name']) . '” (' . $d['id'] . ') — not posted again.'; $v['at'] = 0;
            @unlink(bp_file($v)); $v['gone'] = true; bp_log_dup($v['name'], $d); $log[] = "🛑 failed copy stopped: {$v['name']}"; continue;
        }
        // 1) a time slot (videos wait in the line — the per-day limit decides the day)
        if (in_array($v['status'], ['new', 'ready'], true) && !$v['at']) { $v['at'] = bp_next_slot($taken, $rt); $taken[$v['at']] = $rt; }
        // 👀 look at the video right away (frames from the browser or the server) — so your agent knows what is in it long before the title is written
        if ($v['status'] === 'new' && empty($v['seen']) && empty($v['seen_try']) && bp_ai_ok() && time() - $t0 < $budget - 15) {
            $ff = bp_dir('frames') . '/' . $v['id'] . '.json';
            $jp = is_file($ff) ? (array) json_decode((string) file_get_contents($ff), true) : ($c['frames'] && !(function_exists('ph_wait_frames') && ph_wait_frames($v)) ? bp_server_frames($v) : []);   // 🖥️ the VPS cuts them (the hosting waits up to 30 min)
            if ($jp) { if (!is_file($ff)) file_put_contents($ff, json_encode($jp)); $v['seen_try'] = time(); if (bp_describe($v, $jp)) $log[] = "👀 {$v['name']}: " . mb_substr($v['seen'], 0, 60); foreach ((array) ($GLOBALS['bp_fix_log'] ?? []) as $fx) $log[] = $fx; $GLOBALS['bp_fix_log'] = []; }
        }
        if (!empty($v['seen']) && !array_key_exists('seen_game', $v) && (int) ($v['added'] ?? 0) > time() - 3 * 86400) {           // 🎮 looked at before the game question existed: clubs in the pictures = Club Kick, countries (no clubs) under a Cup Kick name = Cup Kick
            $gg = !empty($v['seen_clubs']) || preg_match('/\bclub kick\b/i', (string) $v['seen']) ? 'clubkick' : (!empty($v['seen_countries']) && bp_game((string) $v['about']) === 'cupkick' ? 'cupkick' : '');
            $v['seen_game'] = $gg; $v['seen_game_sure'] = $gg !== '';
            if ($gg !== '' && bp_set_game($v, $gg, 'ছবিতে ক্লাবের জার্সি দেখা গেছে')) { foreach ((array) ($GLOBALS['bp_fix_log'] ?? []) as $fx) $log[] = $fx; $GLOBALS['bp_fix_log'] = []; }
        }
        // 2) title + description — written only 5 hours before its time, so it uses the newest learning (what is going viral now)
        //    ✍️ when the agent writes the titles: it is asked 6 h before the time; if it has not written one 5 h before, Auto Upload writes it
        $byAgent = function_exists('ag_writes_titles') && ag_writes_titles();
        if ($byAgent && $v['status'] === 'new' && $v['at'] && $v['at'] - time() < BP_WRITE_BEFORE + 3600 && empty($v['ask_agent'])) { $v['ask_agent'] = time(); $log[] = "✍️ waiting for the agent's title: {$v['about']}"; }
        if ($v['status'] === 'new' && $v['at'] && $v['at'] - time() < BP_WRITE_BEFORE) {
            $ff = bp_dir('frames') . '/' . $v['id'] . '.json';
            $jpgs = $v['frames'] ?: (is_file($ff) ? (array) json_decode((string) file_get_contents($ff), true) : ($c['frames'] && bp_ai_ok() ? bp_server_frames($v) : []));
            if (function_exists('gb_pull') && time() - (int) (setting_get('gb_pulled') ?? 0) > 3 * 3600) { gb_pull(); gb_learn(); }   // fresh numbers first
            $byAi = bp_write($v, $jpgs);
            // 🔁 the AI did not answer: while there is time, try again at the next check (every 10 min, up to 8 times) instead of the built-in mix
            if (!$byAi && bp_ai_ok() && (int) ($v['ai_tries'] ?? 0) < 8 && $v['at'] - time() > 2 * 3600) {
                $v['ai_tries'] = (int) ($v['ai_tries'] ?? 0) + 1; $v['title'] = ''; $v['desc'] = ''; $v['fb'] = ''; $v['ig'] = ''; $v['src'] = '';
                if ($jpgs && !is_file($ff)) file_put_contents($ff, json_encode($jpgs));
                $log[] = "🔁 AI did not write {$v['about']} ({$v['ai_err']}) — trying again at the next check";
            } else {
                @unlink($ff); $v['frames'] = []; $v['status'] = 'ready'; $log[] = "🏷 {$v['title']}" . ($byAi ? '' : ' (built-in: ' . ($v['ai_err'] ?? 'no AI') . ')');
            }
        }
        // 3) to Buffer, when it is within the next 24 h (keeps the Buffer queue short) and the switch is on
        $vCh = array_values(array_filter($chans, fn ($ch) => in_array($ch['id'], $R['buffer'], true)));   // this video's Buffer channels
        $zyt = $zOk ? (string) $R['zyt'] : '';
        if ($v['status'] === 'ready' && $c['on'] && ($vCh || ($zyt !== '' && !$R['fallback'])) && $v['at'] - time() < 86400) {
            if ($v['at'] < time() + 5 * 60) { unset($taken[(int) $v['at']]); $v['at'] = bp_next_slot($taken, $rt); $taken[$v['at']] = $rt; continue; }   // missed its time → the next free slot
            $errs = []; $toZ = $zyt !== '' && (!$R['fallback'] || !empty($c['yt_zernio']));   // a Zernio-only channel, or "YouTube only through Zernio" — also when YouTube is not in Buffer any more
            $bufCh = array_values(array_filter($vCh, fn ($ch) => !str_starts_with($ch['id'], 'rz-') && !rz_for($ch['service'])));   // 📘📸 Facebook / Instagram through Rizamo don't ask Buffer
            $lim = $bufCh ? (bp_limits(array_column($bufCh, 'id'), (int) $v['at']) ?? []) : [];
            foreach ($vCh as $ch) {
                if (!empty($v['posts'][$ch['id']]['id']) || in_array($v['posts'][$ch['id']]['st'] ?? '', ['limit', 'zernio'], true)) continue;
                if ($ch['service'] === 'youtube' && $R['fallback'] && $zyt !== '' && $c['yt_zernio']) {   // ▶️ YouTube only through Zernio
                    $v['posts'][$ch['id']] = ['id' => '', 'svc' => 'youtube', 'name' => $ch['name'], 'st' => 'zernio'];
                    $toZ = true; continue;
                }
                if ($ra = (str_starts_with($ch['id'], 'rz-') ? rz_acc(substr($ch['id'], 3)) : rz_for($ch['service']))) {   // 📘📸 Facebook / Instagram through Rizamo (no Buffer)
                    if ($hit = bp_ledger_hit($v, $ch['id'])) {   // 📒 already on this channel → never twice
                        $v['posts'][$ch['id']] = ['id' => (string) $hit['pid'], 'svc' => $ch['service'], 'name' => $ch['name'], 'st' => 'scheduled'];
                        $log[] = "🛑 {$ch['name']}: “{$v['title']}” was already sent there — not sent again";
                        continue;
                    }
                    [$pid, $err] = rz_create($v, $ch, $ra);
                    if ($pid) { $v['posts'][$ch['id']] = ['id' => $pid, 'svc' => $ch['service'], 'name' => $ch['name'], 'st' => 'scheduled', 'via' => 'rizamo']; bp_ledger_add($v, $ch['id'], $pid); }
                    else $errs[] = "{$ch['name']} (Rizamo): {$err}";
                    continue;
                }
                if (!empty($lim[$ch['id']]['full'])) {   // Buffer's daily limit for this channel is reached that day
                    if ($ch['service'] === 'youtube' && $R['fallback'] && $zyt !== '') {   // ↪ the main YouTube goes through Zernio instead
                        $v['posts'][$ch['id']] = ['id' => '', 'svc' => 'youtube', 'name' => $ch['name'], 'st' => 'zernio'];
                        $toZ = true; $log[] = "↪ {$ch['name']}: Buffer limit full — through Zernio";
                        continue;
                    }
                    $v['posts'][$ch['id']] = ['id' => '', 'svc' => $ch['service'], 'name' => $ch['name'], 'st' => 'limit'];
                    $log[] = "⛔ {$ch['name']}: daily limit ({$lim[$ch['id']]['limit']}) reached — skipped";
                    continue;
                }
                if ($hit = bp_ledger_hit($v, $ch['id'])) {   // 📒 already on this channel → never twice
                    $v['posts'][$ch['id']] = ['id' => (string) $hit['pid'], 'svc' => $ch['service'], 'name' => $ch['name'], 'st' => 'scheduled'];
                    $log[] = "🛑 {$ch['name']}: “{$v['title']}” was already sent there" . ($hit['vid'] !== $v['id'] ? ' (as “' . $hit['title'] . '”)' : '') . ' — not sent again';
                    continue;
                }
                [$pid, $err] = bp_create($v, $ch);
                if ($pid) { $v['posts'][$ch['id']] = ['id' => $pid, 'svc' => $ch['service'], 'name' => $ch['name'], 'st' => 'scheduled']; bp_ledger_add($v, $ch['id'], $pid); }
                else $errs[] = "{$ch['name']}: {$err}";
            }
            if ($toZ && empty($v['posts']['zn:' . $zyt]['id'])) {   // ▶️ YouTube through Zernio (once per video and channel)
                if ($hit = bp_ledger_hit($v, 'zn:' . $zyt)) {
                    $v['posts']['zn:' . $zyt] = ['id' => (string) $hit['pid'], 'svc' => 'youtube', 'name' => zn_chan_name($zyt), 'st' => 'scheduled', 'via' => 'zernio'];
                    $log[] = '🛑 ' . zn_chan_name($zyt) . ": “{$v['title']}” was already sent there — not sent again";
                } else {
                    [$pid, $err] = zn_create($v, $zyt);
                    if ($pid) { $v['posts']['zn:' . $zyt] = ['id' => $pid, 'svc' => 'youtube', 'name' => zn_chan_name($zyt), 'st' => 'scheduled', 'via' => 'zernio']; bp_ledger_add($v, 'zn:' . $zyt, $pid); }
                    else $errs[] = zn_chan_name($zyt) . ": {$err}";
                }
            }
            $waitOnly = $errs && !array_filter($errs, fn ($e) => stripos($e, 'API limit reached') === false);
            if ($errs) { $v['err'] = implode(' · ', $errs); if (!$waitOnly && ++$v['tries'] >= 3) $v['status'] = 'error'; }   // 🚦 Buffer's wait is not a failed try: it goes on after the wait
            else { $v['err'] = ''; $v['status'] = 'sent'; $log[] = "📅 scheduled: {$v['title']}" . ($rt !== '' ? " ({$R['name']})" : ''); }
        }
        if ($v['status'] === 'error' && empty($v['gone']) && time() > $v['at'] + 3 * 86400) bp_wipe($v);
        if ($v['status'] === 'posted' && empty($v['gone'])) bp_wipe($v);   // posted everywhere but the file is still here → delete it now   // a failed one: file kept 3 days, then gone
        // 3b) ▶️ "only Zernio": a YouTube post still waiting in Buffer — or failed there (daily limit) — moves to Zernio, once
        if ($c['yt_zernio'] && $R['fallback'] && $zyt !== '' && in_array($v['status'], ['sent', 'error'], true) && empty($v['gone']) && is_file(bp_file($v)) && empty($v['posts']['zn:' . $zyt]['id']) && time() - $t0 < $budget - 10) {
            foreach ($v['posts'] as $cid => $p) {
                if (($p['svc'] ?? '') !== 'youtube' || ($p['via'] ?? '') === 'zernio' || empty($p['id']) || in_array($p['st'], ['sent', 'zernio'], true)) continue;
                $st = bp_post_status($p['id']);
                if ($st === null || in_array($st, ['sent', 'sending'], true)) { if ($st === 'sent') $v['posts'][$cid]['st'] = 'sent'; continue; }   // posted (or posting) on Buffer → leave it
                $del = bp_gql('mutation DeletePost($input: DeletePostInput!) { deletePost(input: $input) { __typename } }', ['input' => ['id' => $p['id']]]);
                if (isset($del['error'])) { $log[] = "⚠️ {$v['title']}: could not take the YouTube post back from Buffer — left there"; continue; }
                $w = $v; $w['at'] = max((int) $v['at'], time() + 3 * 60);   // its time has passed → in 3 minutes
                $hit = bp_ledger_hit($v, 'zn:' . $zyt);
                [$pid, $err] = $hit ? [(string) $hit['pid'], null] : zn_create($w, $zyt);
                if ($pid && !$hit) bp_ledger_add($v, 'zn:' . $zyt, $pid);
                $v['posts'][$cid] = ['id' => '', 'svc' => 'youtube', 'name' => $p['name'], 'st' => 'zernio'];
                if ($pid) {
                    $v['posts']['zn:' . $zyt] = ['id' => $pid, 'svc' => 'youtube', 'name' => zn_chan_name($zyt), 'st' => 'scheduled', 'via' => 'zernio'];
                    if ($v['status'] === 'error') { $v['status'] = 'sent'; $v['err'] = ''; }
                    $log[] = "↪ {$v['title']}: YouTube moved from Buffer to Zernio" . ($w['at'] > $v['at'] ? ' (now)' : '');
                } else { $v['err'] = zn_chan_name($zyt) . ": {$err}"; $log[] = "⚠️ {$v['title']}: Zernio — {$err}"; }
                break;
            }
        }
        // 3c) ▶️ sent, but YouTube never went to Zernio (YouTube was taken out of Buffer) → it goes now; the file stays until it is done
        if ($v['status'] === 'sent' && $zyt !== '' && $R['fallback'] && !empty($c['yt_zernio']) && empty($v['posts']['zn:' . $zyt]['id'])
            && empty($v['gone']) && is_file(bp_file($v)) && (int) ($v['zn_late_try'] ?? 0) < 4 && time() < $v['at'] + 2 * 86400) {
            $w = $v; $w['at'] = max((int) $v['at'], time() + 3 * 60);
            $hit = bp_ledger_hit($v, 'zn:' . $zyt);
            [$pid, $err] = $hit ? [(string) $hit['pid'], null] : zn_create($w, $zyt);
            $v['zn_late_try'] = (int) ($v['zn_late_try'] ?? 0) + 1;
            if ($pid) { if (!$hit) bp_ledger_add($v, 'zn:' . $zyt, $pid); $v['posts']['zn:' . $zyt] = ['id' => $pid, 'svc' => 'youtube', 'name' => zn_chan_name($zyt), 'st' => 'scheduled', 'via' => 'zernio']; $log[] = "▶️ {$v['title']}: YouTube added through Zernio"; }
            else $log[] = "⚠️ {$v['title']}: YouTube through Zernio failed — {$err}";
        }
        // 4) after its time: did every platform post it? then delete the file
        if ($v['status'] === 'sent' && time() > $v['at'] + 60) {   // from 1 minute after its time, every check (so the file goes within ~10 minutes of posting)
            $all = true;
            foreach ($v['posts'] as $cid => &$p) {
                if (in_array($p['st'], ['sent', 'error', 'limit', 'zernio'], true)) continue;
                if (($p['via'] ?? '') === 'rizamo') { $z = rz_status($p['id']); if ($z) { $p['st'] = $z['st']; if ($z['url'] !== '') $p['url'] = $z['url']; if ($z['st'] === 'error' && $z['err'] !== '') $p['err'] = $z['err']; } }
                elseif (($p['via'] ?? '') === 'zernio') { $z = zn_status($p['id']); if ($z) { $p['st'] = $z['st']; if ($z['url'] !== '') $p['url'] = $z['url']; if ($z['st'] === 'error' && $z['err'] !== '') $p['err'] = $z['err']; } }
                elseif (bp_key() === '' && !empty($p['id'])) { $p['st'] = 'error'; $p['err'] = 'Buffer is disconnected — this post cannot be checked any more'; }
                elseif (time() >= (int) ($p['chk'] ?? 0) && bp_spare(15)) {   // 🚦 Buffer: right after its time, then less and less often (10, 20, 40, 60 min …)
                    $s = bp_post_status($p['id']); if ($s) $p['st'] = $s;
                    $nn = (int) ($p['chkn'] ?? 0); $p['chkn'] = $nn + 1; $p['chk'] = time() + min(3600, 600 * (2 ** $nn));
                }
                if (!in_array($p['st'], ['sent', 'error', 'limit'], true)) $all = false;
            }
            unset($p);
            if ($all || time() > $v['at'] + 3 * 86400) {
                $bad = array_filter($v['posts'], fn ($p) => !in_array($p['st'], ['sent', 'limit', 'zernio'], true));
                $v['status'] = $bad ? 'error' : 'posted';
                if ($bad) $v['err'] = 'Not posted on: ' . implode(', ', array_map(fn ($p) => $p['name'], $bad)) . ' (see Buffer / Zernio)';
                if (!$bad || time() > $v['at'] + 3 * 86400) { if (function_exists('vi_keep_frames')) vi_keep_frames($v); bp_wipe($v); }   // a failed one keeps its file 3 days — it can still be sent again · 🖼 8 small frames stay for the insights
                $log[] = ($bad ? '⚠️ ' : '✅ posted: ') . $v['title'];
            }
        }
    }
    unset($v);
    foreach ($l as &$v) if (($v['title'] ?? '') !== '' && trim((string) ($v['pin'] ?? '')) === '' && !in_array($v['status'], ['posted', 'dup'], true) && (int) $v['at'] > time()) $v['pin'] = bp_pin_default($v, bp_game_v($v));
    unset($v);
    // 5) 📌 the channel's own comment, once the video is live on YouTube (also for videos of the last 3 days that never got one)
    if (!empty(bp_cfg()['pin'])) foreach ($l as &$v) {
        if ((int) $v['at'] > time() - 60 || (int) $v['at'] < time() - 3 * 86400 || ($v['title'] ?? '') === '') continue;
        if (trim((string) ($v['pin'] ?? '')) === '') $v['pin'] = bp_pin_default($v, bp_game_v($v));   // the agent wrote the title but no comment → the default question
        foreach ($v['posts'] as $cid => &$p) {
            if (($p['via'] ?? '') !== 'zernio' || !empty($p['pin_done']) || (int) ($p['pin_try'] ?? 0) >= 4) continue;
            if (($p['st'] ?? '') !== 'sent') { $z = zn_status($p['id']); if ($z) { $p['st'] = $z['st']; if ($z['url'] !== '') $p['url'] = $z['url']; } }
            if (($p['st'] ?? '') !== 'sent') continue;
            $yt = function_exists('vi_ytid') ? vi_ytid((string) ($p['url'] ?? '')) : '';
            $e = zn_first_comment(substr((string) $cid, 3), $yt, (string) $p['id'], (string) $v['pin']);
            $p['pin_try'] = (int) ($p['pin_try'] ?? 0) + 1;
            if ($e === null) { $p['pin_done'] = time(); unset($p['pin_err']); $log[] = '📌 comment posted: ' . $v['title']; }
            else { $p['pin_err'] = $e; $log[] = '⚠️ comment not posted: ' . $e; }
        }
        unset($p);
    }
    unset($v);
    // the list keeps the last 200 finished videos
    $done = array_filter($l, fn ($v) => in_array($v['status'], ['posted'], true));
    $pruned = [];
    if (count($done) > 200) { $drop = array_slice(array_keys($done), 0, count($done) - 200); foreach ($drop as $k) { $pruned[$l[$k]['id']] = 1; unset($l[$k]); } }
    // 🔒 save on the NEWEST list: only the videos this check really changed are written; a video added, edited or removed
    //    meanwhile (phone upload, agent, admin page) stays as it is now, and a post id is never lost
    $mine = []; foreach ($l as $x) if (($orig[$x['id']] ?? '') !== json_encode($x)) $mine[$x['id']] = $x;
    bp_mutate(function (array $fresh) use ($mine, $pruned, $orig) {
        $out = [];
        foreach ($fresh as $f) {
            if (isset($pruned[$f['id']])) continue;
            if (!isset($mine[$f['id']])) { $out[] = $f; continue; }
            $t = $mine[$f['id']]; $o = (array) (json_decode($orig[$f['id']] ?? '[]', true)['posts'] ?? []);
            foreach ((array) ($f['posts'] ?? []) as $ck => $p)   // a post someone else made meanwhile is kept (one this check took back is not)
                if (!empty($p['id']) && empty($t['posts'][$ck]['id']) && ($o[$ck]['id'] ?? '') !== $p['id']) $t['posts'][$ck] = $p;
            $out[] = $t;
        }
        return $out;
    });
    setting_set('bp_last_tick', (string) time());
    flock($lock, LOCK_UN);
    return $log;
}
