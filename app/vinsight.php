<?php
// 🎬 Video insights: for every YouTube video — how much of it people watch, where they leave (retention), day by day views —
// plus small frames kept from our own videos, an AI note on each video and the lessons from the last 20. The agent reads all of it.

function vi_ytid(string $url, string $pid = ''): string
{
    if (preg_match('~(?:shorts/|youtu\.be/|[?&]v=|/embed/)([A-Za-z0-9_-]{11})~', $url, $m)) return $m[1];
    return preg_match('/^[A-Za-z0-9_-]{11}$/', $pid) ? $pid : '';
}

function vi_load(): array { return gb_load('vinsight'); }
function vi_save(array $d): void { gb_store('vinsight', $d); }
function vi_fdir(string $id = ''): string { $d = gb_dir() . '/vframes' . ($id !== '' ? '/' . $id : ''); if (!is_dir($d)) @mkdir($d, 0755, true); return $d; }

/** 🖼 before a posted video file is deleted: keep 8 small frames (for the AI to see where people leave) */
function vi_keep_frames(array &$v): void
{
    if (!empty($v['kept']) || !is_file(bp_file($v)) || !preg_match('/^b[a-f0-9]{10}$/', (string) $v['id'])) return;
    $ff = bp_bin('ffmpeg'); if ($ff === '') return;
    $fp = bp_bin('ffprobe');
    $dur = $fp !== '' ? (float) trim((string) @shell_exec(escapeshellarg($fp) . ' -v error -show_entries format=duration -of csv=p=0 ' . escapeshellarg(bp_file($v)) . ' 2>/dev/null')) : 0.0;
    if ($dur <= 0) return;
    $dir = vi_fdir($v['id']); $n = 0;
    foreach ([0.02, 0.12, 0.25, 0.4, 0.55, 0.7, 0.85, 0.97] as $i => $r) {
        $jpg = "{$dir}/{$i}.jpg";
        @shell_exec(escapeshellarg($ff) . ' -y -ss ' . number_format($dur * $r, 2, '.', '') . ' -i ' . escapeshellarg(bp_file($v)) . ' -frames:v 1 -vf scale=240:-2 -q:v 6 ' . escapeshellarg($jpg) . ' 2>/dev/null');
        if (is_file($jpg) && filesize($jpg) > 500) $n++;
    }
    $v['kept'] = $n; $v['dur'] = round($dur, 1);
}

/** our own Auto Upload video for a YouTube id (title, description, pinned comment, kept frames) */
function vi_ours(): array
{
    $o = [];
    foreach (bp_list() as $v) foreach ((array) ($v['posts'] ?? []) as $p) {
        if (($p['svc'] ?? '') === 'youtube' && ($id = vi_ytid((string) ($p['url'] ?? ''))) !== '') $o['yt:' . $id] = $v;
        if (in_array($p['svc'] ?? '', ['facebook', 'instagram'], true) && !empty($p['id'])) $o['b:' . $p['id']] = $v;
    }
    return $o;
}

/** the biggest drop of the retention curve (first 90 %): where most people leave */
function vi_drop(array $ret, float $dur): ?array
{
    $n = count($ret); if ($n < 3) return null;
    $w = max(1, (int) round($n / 20));   // look at a short stretch (5 % of the video), not a single point
    $best = null;
    for ($i = $w; $i < $n; $i++) {
        if ($ret[$i]['x'] > 0.9) break;
        $d = $ret[$i - $w]['y'] - $ret[$i]['y'];
        if (!$best || $d > $best['d']) $best = ['d' => $d, 'x' => $ret[$i - (int) floor($w / 2)]['x'], 'y' => $ret[$i]['y'], 'from' => $ret[$i - $w]['y']];
    }
    if (!$best || $best['d'] <= 0.03) return null;
    return ['x' => $best['x'], 'sec' => round($best['x'] * $dur, 1), 'lost' => (int) round($best['d'] / max(0.01, $best['from']) * 100), 'left' => (int) round($best['y'] * 100)];
}

/** ⏱ a few videos per hour: retention + day-by-day numbers (YouTube sends them 2-3 days late) */
function vi_tick(int $budget = 25): array
{
    if (zn_key() === '' || (int) (setting_get('vi_pause') ?? 0) > time()) return [];
    $t0 = time(); $log = []; $d = vi_load(); $done = 0;
    $posts = zs_load('posts'); usort($posts, fn ($a, $b) => $b['at'] <=> $a['at']);
    foreach ($posts as $p) {
        if ($done >= 6 || time() - $t0 > $budget) break;
        $vid = (string) ($p['vid'] ?? ''); if ($vid === '') continue;
        $age = time() - (int) $p['at']; if ($age < 2 * 86400 || $age > 60 * 86400) continue;
        $k = 'yt:' . $vid; $x = $d[$k] ?? [];
        $every = $age < 14 * 86400 ? 86400 : 7 * 86400;
        if (!empty($x['pulled']) && time() - $x['pulled'] < $every) continue;
        $done++;
        $q = 'videoId=' . rawurlencode($vid) . '&accountId=' . rawurlencode($p['acct']);
        [$c1, $j1] = zn_api('GET', '/analytics/youtube/daily-views?' . $q . '&fromDate=' . date('Y-m-d', (int) $p['at']) . '&toDate=' . date('Y-m-d'));
        if (in_array($c1, [402, 412], true)) { setting_set('vi_err', $c1 === 412 ? 'YouTube Analytics permission missing in Zernio' . (!empty($j1['scopeStatus']['reauthorizeUrl']) ? ' — ' . $j1['scopeStatus']['reauthorizeUrl'] : '') : 'Zernio says analytics needs its add-on (402)'); setting_set('vi_pause', (string) (time() + 6 * 3600)); break; }
        if (in_array($c1, [429, 503], true)) { setting_set('vi_pause', (string) (time() + 3600)); break; }
        [$c2, $j2] = zn_api('GET', '/analytics/youtube/video-retention?' . $q);
        $x += ['acct' => $p['acct'], 'vid' => $vid, 'at' => (int) $p['at']];
        if ($c1 === 200) {
            $rows = []; $v = 0; $pw = 0.0; $dw = 0.0;
            foreach ((array) ($j1['dailyViews'] ?? []) as $r) {
                $n = (int) ($r['views'] ?? 0); $v += $n; $pw += $n * (float) ($r['averageViewPercentage'] ?? 0); $dw += $n * (float) ($r['averageViewDuration'] ?? 0);
                $rows[] = ['d' => (string) ($r['date'] ?? ''), 'v' => $n, 'l' => (int) ($r['likes'] ?? 0), 'c' => (int) ($r['comments'] ?? 0), 's' => (int) ($r['shares'] ?? 0), 'sub' => (int) ($r['subscribersGained'] ?? 0) - (int) ($r['subscribersLost'] ?? 0)];
            }
            $x['daily'] = array_slice($rows, 0, 90);
            if ($v > 0) { $x['avgPct'] = round($pw / $v, 1); $x['avgDur'] = round($dw / $v, 1); }
            if (!empty($j1['durationSeconds'])) $x['dur'] = (int) $j1['durationSeconds'];
        }
        if ($c2 === 200) {
            $x['ret'] = array_map(fn ($r) => ['x' => round((float) $r['elapsedVideoTimeRatio'], 3), 'y' => round((float) $r['audienceWatchRatio'], 3), 'p' => round((float) ($r['relativeRetentionPerformance'] ?? 0.5), 2)], array_slice((array) ($j2['retentionCurve'] ?? []), 0, 100));
            if (!empty($j2['durationSeconds'])) $x['dur'] = (int) $j2['durationSeconds'];
            $x['drop'] = $x['ret'] ? vi_drop($x['ret'], (float) ($x['dur'] ?? 0)) : null;
            if ($x['ret']) $x['perf'] = round(array_sum(array_column($x['ret'], 'p')) / count($x['ret']), 2);
        }
        $x['pulled'] = time(); $x['err'] = $c1 === 200 || $c2 === 200 ? '' : "daily {$c1} · retention {$c2}";
        unset($x['ai']);   // new numbers → a new note
        $d[$k] = $x;
        if ($c1 === 200 || $c2 === 200) { setting_set('vi_err', ''); $log[] = '🎬 ' . mb_substr($p['title'], 0, 40) . (isset($x['avgPct']) ? " · {$x['avgPct']}% watched" : ''); }
    }
    vi_save($d);
    if (time() - $t0 < $budget) $log = array_merge($log, vi_notes(3));
    if (time() - (int) (setting_get('vi_lessons_at') ?? 0) > 20 * 3600 && time() - $t0 < $budget) $log = array_merge($log, vi_lessons());
    return $log;
}

/** 🧠 a short note per video: why people leave where they leave, how it compares, is the title fine (Bangla) */
function vi_notes(int $max = 3): array
{
    ag_tag('video_notes');
    if (!function_exists('ag_text') || !bp_ai_ok()) return [];
    $d = vi_load(); $ours = vi_ours(); $posts = []; foreach (zs_load('posts') as $p) if (!empty($p['vid'])) $posts['yt:' . $p['vid']] = $p;
    $avg = array_filter(array_column($d, 'avgPct')); $chAvg = $avg ? round(array_sum($avg) / count($avg), 1) : null;
    $n = 0; $log = [];
    foreach ($d as $k => $x) {
        if ($n >= $max) break;
        if (!empty($x['ai']) || (empty($x['ret']) && !isset($x['avgPct'])) || !isset($posts[$k])) continue;
        $n++; $p = $posts[$k]; $o = $ours[$k] ?? null;
        $curve = []; foreach ($x['ret'] ?? [] as $r) if (abs(fmod($r['x'] * 10, 1)) < 0.06) $curve[] = round($r['x'] * 100) . '%→' . round($r['y'] * 100);
        $facts = "Title: {$p['title']}\nViews: {$p['views']} · likes {$p['likes']} · comments {$p['comments']}\n"
            . (isset($x['avgPct']) ? "Average % watched: {$x['avgPct']}% (channel average " . ($chAvg ?? '?') . "%) · average seconds watched: " . ($x['avgDur'] ?? '?') . " of " . ($x['dur'] ?? '?') . " s\n" : '')
            . ($curve ? 'Retention (time % → % still watching): ' . implode(', ', $curve) . "\n" : '')
            . (!empty($x['drop']) ? "Biggest drop: at {$x['drop']['sec']} s ({$x['drop']['lost']}% of the viewers left there)\n" : '')
            . (isset($x['perf']) ? 'Compared with similar Shorts on YouTube: ' . round($x['perf'] * 100) . "/100\n" : '')
            . ($o && !empty($o['seen']) ? "What is in the video: {$o['seen']}\n" : '');
        $sys = 'You coach the owner of a YouTube Shorts channel (football / gaming challenge animations). In Bangla, in 2-3 short sentences, simple words: say where and why viewers leave (or why they stay), '
            . 'compare with the channel average, and say if the title looks right — end with ONE concrete tip for the next video. Use only the facts given; never invent numbers.';
        $jp = [];
        if ($o && !empty($o['kept']) && !empty($x['drop'])) {   // the frames around the drop, so the AI SEES what happened there
            $R = [0.02, 0.12, 0.25, 0.4, 0.55, 0.7, 0.85, 0.97]; $i = 0; foreach ($R as $j => $r) if (abs($r - $x['drop']['x']) < abs($R[$i] - $x['drop']['x'])) $i = $j;
            foreach (array_unique([0, max(0, $i - 1), $i]) as $f) if (is_file($jf = vi_fdir($o['id']) . "/{$f}.jpg")) $jp[] = base64_encode((string) file_get_contents($jf));
        }
        $t = $jp ? bp_ai_vision($sys, $facts . "\nThe pictures: the first frame and the frames around the biggest drop.", $jp, 400) : null;
        if (!$t) { $r = ag_text($sys, $facts, 400); $t = $r['text'] ?? null; }
        if ($t) { $d[$k]['ai'] = mb_substr(trim($t), 0, 700); $d[$k]['ai_at'] = time(); $log[] = '🧠 note: ' . mb_substr($p['title'], 0, 30); }
    }
    vi_save($d);
    return $log;
}

/** 🧠 what the last 20 videos teach (Bangla bullets) — on the Videos tab and for the agent */
function vi_lessons(): array
{
    ag_tag('lessons');
    if (!function_exists('ag_text') || !bp_ai_ok()) return [];
    $d = vi_load(); $posts = []; foreach (zs_load('posts') as $p) if (!empty($p['vid'])) $posts['yt:' . $p['vid']] = $p;
    $rows = [];
    foreach ($d as $k => $x) if (isset($posts[$k], $x['avgPct'])) $rows[] = ['t' => $posts[$k]['title'], 'chan' => $posts[$k]['chan'], 'when' => date('D H:i', $posts[$k]['at']), 'views' => $posts[$k]['views'], 'pct' => $x['avgPct'], 'drop' => $x['drop']['sec'] ?? null, 'at' => $posts[$k]['at']];
    if (count($rows) < 4) return [];
    usort($rows, fn ($a, $b) => $b['at'] <=> $a['at']); $rows = array_slice($rows, 0, 20);
    $txt = implode("\n", array_map(fn ($r) => "- {$r['t']} | {$r['chan']} | posted {$r['when']} (Bangladesh) | {$r['views']} views | {$r['pct']}% watched" . ($r['drop'] !== null ? " | most leave at {$r['drop']} s" : ''), $rows));
    $hist = gb_load('lessons_hist');   // 📜 long-term memory: every day's lessons are kept, and the AI builds on them
    $prev = array_slice($hist, -3);
    $r = ag_text('You coach a YouTube Shorts creator (football / gaming challenge animations). From the table of his last videos, write 3-5 short Bangla bullet lines (start each with an emoji: ✅ works, ⚠️ problem, 🏆 best title style, 👉 advice). Use only what the numbers show; name titles or times when useful; no invented numbers. '
        . 'You also get your lessons from earlier days: keep what the new numbers still show, change what they no longer show, and say when something changed (e.g. "আগে ছিল…, এখন…").',
        $txt . ($prev ? "\n\nYOUR EARLIER LESSONS:\n" . implode("\n---\n", array_map(fn ($h) => date('j M', $h['at']) . ":\n" . $h['text'], $prev)) : ''), 600, true);
    if (empty($r['text'])) return [];
    $t = mb_substr(trim($r['text']), 0, 1200);
    setting_set('vi_lessons', $t); setting_set('vi_lessons_at', (string) time());
    $hist[] = ['at' => time(), 'text' => $t, 'videos' => count($rows)]; gb_store('lessons_hist', array_slice($hist, -120));
    return ['🧠 lessons updated'];
}

/** for the agent: the last videos with their deep numbers */
function vi_for_agent(int $n = 12): array
{
    $d = vi_load(); $out = [];
    $posts = zs_load('posts'); usort($posts, fn ($a, $b) => $b['at'] <=> $a['at']);
    foreach ($posts as $p) {
        $x = $d['yt:' . ($p['vid'] ?? '')] ?? null; if (!$x || count($out) >= $n) continue;
        $out[] = ['title' => $p['title'], 'channel' => $p['chan'], 'posted' => date('j M g:i A', $p['at']), 'views' => $p['views'], 'avg_percent_watched' => $x['avgPct'] ?? null,
                  'avg_seconds_watched' => $x['avgDur'] ?? null, 'length_seconds' => $x['dur'] ?? null, 'biggest_drop' => $x['drop'] ?? null, 'vs_similar_shorts_0_100' => isset($x['perf']) ? round($x['perf'] * 100) : null, 'note' => $x['ai'] ?? null];
    }
    return ['videos' => $out, 'lessons' => (string) (setting_get('vi_lessons') ?? ''), 'problem' => (string) (setting_get('vi_err') ?? '')];
}
