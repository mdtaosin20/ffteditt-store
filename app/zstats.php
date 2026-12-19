<?php
// 📈 One picture of everything: YouTube numbers of the Zernio channels (FF T EDITT, Nova Reel …, straight from YouTube Analytics)
// + Facebook / Instagram numbers from Buffer → daily lines, totals, up / down, best videos, best hours (Growth Brain → 📈 Overview).
// YouTube is counted only from Zernio when Zernio has it (so the same video is never counted twice).

function zs_load(string $f): array { $j = json_decode((string) @file_get_contents(gb_dir() . "/zs_{$f}.json"), true); return is_array($j) ? $j : []; }
function zs_store(string $f, array $v): void { file_put_contents(gb_dir() . "/zs_{$f}.json", json_encode($v, JSON_UNESCAPED_UNICODE), LOCK_EX); }

/** 🔄 every 3 hours with the Growth Brain numbers */
function zs_pull(): array
{
    if (zn_key() === '' || !zn_chans()) return [];
    $from = date('Y-m-d', time() - 88 * 86400); $to = date('Y-m-d');   // Zernio: at most 89 days in one call
    $daily = zs_load('daily'); $posts = []; $log = [];
    foreach (zn_chans() as $ch) {
        $q = '/analytics/youtube/channel-insights?accountId=' . rawurlencode($ch['id']) . '&metricType=time_series&fromDate=' . $from . '&toDate=' . $to
           . '&metrics=views,estimatedMinutesWatched,subscribersGained,subscribersLost,likes,comments';
        [$code, $j] = zn_api('GET', $q);
        $d = ['name' => $ch['name'], 'days' => $daily[$ch['id']]['days'] ?? [], 'err' => '', 'reauth' => '', 'at' => time()];
        if ($code === 200) {
            foreach ((array) ($j['metrics'] ?? []) as $m => $x) foreach ((array) ($x['values'] ?? []) as $p) {
                $day = substr((string) ($p['date'] ?? ''), 0, 10); if ($day === '') continue;
                $k = ['views' => 'views', 'estimatedMinutesWatched' => 'min', 'subscribersGained' => 'sub_in', 'subscribersLost' => 'sub_out', 'likes' => 'likes', 'comments' => 'comments'][$m] ?? null;
                if ($k) $d['days'][$day][$k] = (float) ($p['value'] ?? 0);
            }
        } else {
            $d['err'] = zn_err($code, $j);
            if ($code === 412) { $d['err'] = 'YouTube numbers need one more permission'; $d['reauth'] = (string) ($j['scopeStatus']['reauthorizeUrl'] ?? $j['details']['scopeStatus']['reauthorizeUrl'] ?? ''); }
            $log[] = '📈 ' . $ch['name'] . ': ' . $d['err'];
        }
        $raw = []; $wk = date('Y-m-d', time() - 7 * 86400);
        foreach ($d['days'] as $day => $x) if ($day >= $wk) foreach ($x as $k => $n) { $raw[$k]['sum'] = ($raw[$k]['sum'] ?? 0) + $n; $raw[$k]['min'] = min($raw[$k]['min'] ?? $n, $n); $raw[$k]['days'] = ($raw[$k]['days'] ?? 0) + 1; }
        $d['raw'] = $raw;
        $daily[$ch['id']] = $d;
        // every video of the channel (also the ones not posted through Zernio)
        $got = []; $seenIds = [];
        for ($pg = 1; $pg <= 5; $pg++) {
            [$c2, $j2] = zn_api('GET', '/analytics?platform=youtube&accountId=' . rawurlencode($ch['id']) . '&fromDate=' . $from . '&limit=100&page=' . $pg);
            if ($c2 !== 200) break;
            $new = 0; foreach ((array) ($j2['posts'] ?? []) as $p) { $pid = (string) ($p['_id'] ?? $p['id'] ?? md5(json_encode($p))); if (isset($seenIds[$pid])) continue; $seenIds[$pid] = 1; $got[] = $p; $new++; }
            if ($new < 100) break;
        }
        foreach ($got as $p) {
            $pa = null; foreach ((array) ($p['platformAnalytics'] ?? []) as $x) if (($x['platform'] ?? '') === 'youtube') $pa = $x;
            $a = (array) ($pa['analytics'] ?? $p['analytics'] ?? []);
            $title = trim(strtok(zc_plain((string) ($p['content'] ?? '')), "\n") ?: '');
            $at = strtotime((string) ($p['publishedAt'] ?? '')) ?: 0; if (!$at) continue;
            $posts[] = ['chan' => $ch['name'], 'acct' => $ch['id'], 'svc' => 'youtube', 'title' => mb_substr($title ?: 'YouTube video', 0, 90), 'at' => $at,
                        'views' => (int) ($a['views'] ?? 0), 'likes' => (int) ($a['likes'] ?? 0), 'comments' => (int) ($a['comments'] ?? 0), 'url' => (string) ($pa['platformPostUrl'] ?? ''),
                        'shares' => (int) ($a['shares'] ?? 0), 'vid' => vi_ytid((string) ($pa['platformPostUrl'] ?? ''), (string) ($pa['platformPostId'] ?? '')), 'desc' => mb_substr(zc_plain((string) ($p['content'] ?? '')), 0, 1500)];
        }
    }
    foreach ($daily as $id => $d) foreach (array_keys($d['days']) as $day) if ($day < date('Y-m-d', time() - 120 * 86400)) unset($daily[$id]['days'][$day]);
    zs_store('daily', $daily);
    if ($posts) zs_store('posts', $posts);
    setting_set('zs_pulled', (string) time());
    return $log ?: ['📈 YouTube numbers updated'];
}

// ---------- ⚡ live: every pull saves each video's view count; two snapshots apart = the views gained in between ----------
// (YouTube's own daily numbers come 2-3 days late; the view count of each video is fresh)
function zs_snap(): void
{
    $S = zs_load('snaps'); $meta = (array) ($S['meta'] ?? []); $snaps = (array) ($S['snaps'] ?? []);
    $ytZ = (bool) zs_load('posts'); $cur = [];
    foreach (zs_load('posts') as $p) { $k = 'z' . substr(md5(($p['url'] ?: $p['acct'] . $p['at'] . $p['title'])), 0, 12); $cur[$k] = (int) $p['views']; $meta[$k] = [$p['acct'], (int) $p['at']]; }
    foreach (gb_load('posts') as $p) {
        if ($ytZ && $p['svc'] === 'youtube') continue;   // YouTube is counted from Zernio
        $k = 'b' . substr(md5((string) $p['id']), 0, 12); $cur[$k] = (int) ($p['m']['views'] ?? 0); $meta[$k] = [$p['svc'], (int) $p['sent']];
    }
    if (!$cur) return;
    $snaps[] = [time(), $cur];
    $keep = []; $blocks = [];   // the last 48 h: every snapshot · older: one per 6 hours · nothing older than 10 days
    foreach ($snaps as $x) {
        if ($x[0] < time() - 10 * 86400) continue;
        if ($x[0] < time() - 48 * 3600) { $b = intdiv($x[0], 21600); if (isset($blocks[$b])) continue; $blocks[$b] = 1; }
        $keep[] = $x;
    }
    $alive = []; foreach ($keep as $x) foreach ($x[1] as $k => $_) $alive[$k] = 1;
    zs_store('snaps', ['meta' => array_intersect_key($meta, $alive), 'snaps' => $keep]);
}

/** views gained between two moments, per channel key → [gain[], from-ts, to-ts] (null when there is not enough history yet) */
function zs_gain(int $from, int $to, ?array $S = null): ?array
{
    $S = $S ?? zs_load('snaps'); $sn = (array) ($S['snaps'] ?? []); $meta = (array) ($S['meta'] ?? []);
    if (count($sn) < 2) return null;
    $A = null; $B = null;
    foreach ($sn as $x) { if ($x[0] <= $from + 1800) $A = $x; if ($x[0] <= $to) $B = $x; }   // half an hour of slack: pulls are hourly
    if (!$A || !$B || $B[0] - $A[0] < 3600) return null;
    $g = [];
    foreach ($B[1] as $k => $v) {
        $c = $meta[$k][0] ?? '?';
        if (isset($A[1][$k])) $g[$c] = ($g[$c] ?? 0) + max(0, $v - $A[1][$k]);
        elseif (($meta[$k][1] ?? 0) >= $A[0] - 3600) $g[$c] = ($g[$c] ?? 0) + $v;   // a video that came out after the first snapshot: all its views are new
    }
    return [$g, $A[0], $B[0]];
}

/** everything the 📈 Overview needs for the last $days days (and the $days before, to compare) */
function zs_view(int $days = 7, string $only = 'all'): array
{
    $days = in_array($days, [7, 30, 90], true) ? $days : 7;
    $daily = zs_load('daily'); $zposts = zs_load('posts'); $bposts = gb_load('posts');
    $ytZernio = (bool) array_filter($daily, fn ($d) => !empty($d['days'])) || (bool) $zposts;
    $ytDaily = (bool) array_filter($daily, fn ($d) => !empty($d['days']));
    $labels = []; for ($i = $days - 1; $i >= 0; $i--) $labels[] = date('Y-m-d', time() - $i * 86400);
    $prev = []; for ($i = 2 * $days - 1; $i >= $days; $i--) $prev[] = date('Y-m-d', time() - $i * 86400);
    $series = []; $tot = ['views' => 0, 'views_prev' => 0, 'sub' => 0, 'sub_prev' => 0, 'min' => 0, 'min_prev' => 0, 'eng' => 0, 'eng_prev' => 0];
    // ▶️ YouTube per Zernio channel
    foreach ($daily as $id => $d) {
        if ($only !== 'all' && $only !== $id) continue;
        $v = []; foreach ($labels as $day) $v[] = isset($d['days'][$day]['views']) ? (int) $d['days'][$day]['views'] : null;   // null = YouTube has not sent that day yet (1-2 days late)
        while ($v && end($v) === 0 && count($v) > 1 && $labels[count($v) - 1] >= date('Y-m-d', time() - 2 * 86400)) { array_pop($v); }   // the newest days come in late as 0 → not real
        $v = array_pad($v, count($labels), null);
        $pick = function (callable $f) use ($d, $labels, $v) { $o = []; foreach ($labels as $i => $day) $o[] = $v[$i] === null ? null : round($f($d['days'][$day] ?? []), 1); return $o; };
        $v = array_map(fn ($x) => $x === null ? null : max(0, $x), $v);
        $series[] = ['name' => $d['name'] . ' (YouTube)', 'key' => $id, 'values' => $v, 'err' => $d['err'], 'reauth' => $d['reauth'],
                     'm' => ['views' => $v, 'min' => $pick(fn ($x) => ($x['min'] ?? 0) / 60), 'sub' => $pick(fn ($x) => ($x['sub_in'] ?? 0) - ($x['sub_out'] ?? 0)), 'eng' => $pick(fn ($x) => max(0, $x['likes'] ?? 0) + max(0, $x['comments'] ?? 0))], 'raw' => $d['raw'] ?? []];
        // fair ↑↓: the same number of finished days on both sides (YouTube sends the newest 1-2 days late)
        $have = count(array_filter($v, fn ($x) => $x !== null)); $cur = array_slice($labels, 0, max(1, $have));
        $pre = []; for ($i = 0; $i < count($cur); $i++) $pre[] = date('Y-m-d', strtotime($cur[$i]) - count($labels) * 86400);
        foreach ([[$cur, ''], [$pre, '_prev']] as [$set, $sfx]) foreach ($set as $day) {
            $x = $d['days'][$day] ?? [];
            $tot['views' . $sfx] += max(0, (int) ($x['views'] ?? 0)); $tot['min' . $sfx] += max(0, (int) ($x['min'] ?? 0));
            $tot['sub' . $sfx] += (int) ($x['sub_in'] ?? 0) - (int) ($x['sub_out'] ?? 0); $tot['eng' . $sfx] += max(0, (int) ($x['likes'] ?? 0)) + max(0, (int) ($x['comments'] ?? 0));
        }
    }
    // 📘📸 Buffer (by posting day) — YouTube from Buffer only when Zernio has no YouTube numbers
    if ($only === 'all' || $only === 'social') {
        $svcs = $ytZernio ? ['facebook', 'instagram'] : ['youtube', 'facebook', 'instagram'];
        $name = ['youtube' => 'YouTube (Buffer)', 'facebook' => 'Facebook', 'instagram' => 'Instagram'];
        foreach ($svcs as $sv) {
            $by = []; $byE = [];
            foreach ($bposts as $p) if ($p['svc'] === $sv) {
                $day = date('Y-m-d', (int) $p['sent']); $vw = (int) ($p['m']['views'] ?? 0); $en = (int) ($p['m']['likes'] ?? 0) + (int) ($p['m']['comments'] ?? 0);
                $cmp = !$ytDaily;   // with real daily YouTube numbers, the ↑↓ comes from those only
                if (in_array($day, $labels, true)) { $by[$day] = ($by[$day] ?? 0) + $vw; $byE[$day] = ($byE[$day] ?? 0) + $en; if ($cmp) { $tot['views'] += $vw; $tot['eng'] += $en; } }
                if ($cmp && in_array($day, $prev, true)) { $tot['views_prev'] += $vw; $tot['eng_prev'] += $en; }
            }
            $vv = array_map(fn ($d) => (int) ($by[$d] ?? 0), $labels);
            if ($by || $only === 'social') $series[] = ['name' => $name[$sv], 'key' => $sv, 'values' => $vv, 'err' => '', 'reauth' => '',
                'm' => ['views' => $vv, 'min' => null, 'sub' => null, 'eng' => array_map(fn ($d) => (int) ($byE[$d] ?? 0), $labels)]];
        }
    }
    // ⚡ fill the days YouTube has not sent yet (and Facebook / Instagram every day) from the snapshots — drawn dashed, "about"
    $S = zs_load('snaps');
    foreach ($series as &$se) {
        $est = []; $any = false; $soc = in_array($se['key'], ['facebook', 'instagram', 'youtube'], true);
        foreach ($labels as $i => $day) {
            $e = null;
            if ($se['values'][$i] === null || $soc) {
                $st = strtotime($day . ' 00:00:00'); $r = zs_gain($st, min(time(), $st + 86400), $S);
                if ($r && ($r[2] - $r[1] >= 6 * 3600 || $day === date('Y-m-d'))) { $e = (int) ($r[0][$se['key']] ?? 0); $any = true; }
            }
            $est[] = $e;
        }
        if ($any) { $se['est'] = $est; if ($soc) foreach ($est as $i => $e) if ($e !== null) $se['values'][$i] = null; }
    }
    unset($se);
    $live = null; $r = zs_gain(time() - 86400, time(), $S);
    if ($r) {
        $nm = []; foreach ($daily as $id => $d) $nm[$id] = $d['name'] . ' (YouTube)'; $nm += ['facebook' => 'Facebook', 'instagram' => 'Instagram', 'youtube' => 'YouTube (Buffer)'];
        $by = []; foreach ($r[0] as $c => $g) if ($only === 'all' || $only === $c || ($only === 'social' && in_array($c, ['facebook', 'instagram'], true))) $by[$nm[$c] ?? $c] = $g;
        arsort($by);
        $live = ['total' => array_sum($by), 'by' => $by, 'from' => $r[1], 'to' => $r[2], 'hours' => round(($r[2] - $r[1]) / 3600)];
    }
    // 🏆 best videos of the period + 🕒 best hours (90 days)
    $all = $zposts;
    foreach ($bposts as $p) if (!$ytZernio || $p['svc'] !== 'youtube') $all[] = ['chan' => ucfirst($p['svc']), 'acct' => $p['svc'], 'svc' => $p['svc'], 'title' => $p['title'], 'at' => (int) $p['sent'],
        'views' => (int) ($p['m']['views'] ?? 0), 'likes' => (int) ($p['m']['likes'] ?? 0), 'comments' => (int) ($p['m']['comments'] ?? 0), 'url' => (string) ($p['link'] ?? '')];
    if ($only !== 'all') $all = array_values(array_filter($all, fn ($p) => $p['acct'] === $only || ($only === 'social' && in_array($p['svc'], ['facebook', 'instagram'], true))));
    $since = time() - $days * 86400;
    $best = array_values(array_filter($all, fn ($p) => $p['at'] >= $since)); usort($best, fn ($a, $b) => $b['views'] <=> $a['views']);
    $hours = [];
    foreach ($all as $p) if ($p['at'] >= time() - 90 * 86400) { $h = (int) date('G', $p['at']); $hours[$h][] = $p['views']; }
    $hourAvg = []; foreach ($hours as $h => $vs) if (count($vs) >= 2) $hourAvg[$h] = array_sum($vs) / count($vs);
    arsort($hourAvg);
    $chg = fn ($a, $b) => $b > 0 ? round(($a - $b) / $b * 100) : null;
    return ['yt_daily' => $ytDaily, 'days' => $days, 'labels' => $labels, 'series' => $series, 'tot' => $tot,
            'chg' => ['views' => $chg($tot['views'], $tot['views_prev']), 'sub' => $chg($tot['sub'], $tot['sub_prev']), 'min' => $chg($tot['min'], $tot['min_prev']), 'eng' => $chg($tot['eng'], $tot['eng_prev'])],
            'live' => $live, 'snaps' => count((array) ($S['snaps'] ?? [])),
            'best' => array_slice($best, 0, 5), 'hours' => array_slice($hourAvg, 0, 3, true), 'yt_zernio' => $ytZernio,
            'channels' => array_map(fn ($id, $d) => ['id' => $id, 'name' => $d['name']], array_keys($daily), $daily)];
}

/** 📊 like the Zernio dashboard and Buffer's Performance table: each video's numbers NOW, added up for the videos posted in the period
 *  (fresh — not the late daily YouTube numbers) · per channel, against the period before */
function zs_posts_view(int $days, string $only = 'all'): array
{
    $zp = zs_load('posts'); $bp = gb_load('posts'); $daily = zs_load('daily');
    $rows = [];
    $add = function (string $key, string $name, string $icon, array $p) use (&$rows, $days) {
        $age = time() - $p['at']; $side = $age < $days * 86400 ? 'now' : ($age < 2 * $days * 86400 ? 'prev' : null); if (!$side) return;
        $r = &$rows[$key]; $r['name'] = $name; $r['icon'] = $icon;
        foreach (['posts' => 1, 'views' => $p['views'], 'likes' => $p['likes'], 'comments' => $p['comments']] as $k => $n) $r[$side][$k] = ($r[$side][$k] ?? 0) + max(0, (int) $n);
    };
    foreach ($zp as $p) $add($p['acct'], $p['chan'] . ' · YouTube', '▶️', $p);
    foreach ($bp as $p) {
        if ($zp && $p['svc'] === 'youtube') continue;   // YouTube comes from Zernio (every video of the channel)
        $add($p['svc'], ['youtube' => 'FF T EDITT · YouTube', 'facebook' => 'FF T EDITT · Facebook', 'instagram' => 'ff_t_editt · Instagram'][$p['svc']] ?? $p['svc'], ['youtube' => '▶️', 'facebook' => '📘', 'instagram' => '📸'][$p['svc']] ?? '•',
             ['at' => (int) $p['sent'], 'views' => (int) ($p['m']['views'] ?? 0), 'likes' => (int) ($p['m']['likes'] ?? 0), 'comments' => (int) ($p['m']['comments'] ?? 0)]);
    }
    if ($only !== 'all') $rows = array_filter($rows, fn ($k) => $k === $only || ($only === 'social' && in_array($k, ['facebook', 'instagram'], true)), ARRAY_FILTER_USE_KEY);
    $chg = fn ($a, $b) => $b > 0 ? round(($a - $b) / $b * 100, 1) : null;
    $tot = ['now' => [], 'prev' => []];
    foreach ($rows as $k => &$r) {
        foreach (['now', 'prev'] as $sd) { $r[$sd] = ($r[$sd] ?? []) + ['posts' => 0, 'views' => 0, 'likes' => 0, 'comments' => 0]; foreach ($r[$sd] as $m => $n) $tot[$sd][$m] = ($tot[$sd][$m] ?? 0) + $n; }
        $r['eng'] = $r['now']['views'] > 0 ? round(($r['now']['likes'] + $r['now']['comments']) / $r['now']['views'] * 100, 2) : null;
        $engP = $r['prev']['views'] > 0 ? ($r['prev']['likes'] + $r['prev']['comments']) / $r['prev']['views'] * 100 : 0;
        $r['chg'] = ['posts' => $chg($r['now']['posts'], $r['prev']['posts']), 'views' => $chg($r['now']['views'], $r['prev']['views']), 'likes' => $chg($r['now']['likes'], $r['prev']['likes']),
                     'comments' => $chg($r['now']['comments'], $r['prev']['comments']), 'eng' => $r['eng'] !== null && $engP > 0 ? $chg($r['eng'], $engP) : null];
    }
    unset($r);
    uasort($rows, fn ($a, $b) => $b['now']['views'] <=> $a['now']['views']);
    foreach (['now', 'prev'] as $sd) $tot[$sd] += ['posts' => 0, 'views' => 0, 'likes' => 0, 'comments' => 0];
    $eng = $tot['now']['views'] > 0 ? round(($tot['now']['likes'] + $tot['now']['comments']) / $tot['now']['views'] * 100, 2) : null;
    return ['rows' => $rows, 'tot' => $tot, 'eng' => $eng, 'chg' => ['views' => $chg($tot['now']['views'], $tot['prev']['views']), 'likes' => $chg($tot['now']['likes'], $tot['prev']['likes']), 'comments' => $chg($tot['now']['comments'], $tot['prev']['comments']), 'posts' => $chg($tot['now']['posts'], $tot['prev']['posts'])],
            'zernio_at' => (int) max(array_column($daily, 'at') ?: [0]), 'buffer_at' => (int) (setting_get('gb_pulled') ?? 0)];
}

/** "↑ উপরে যাচ্ছে" for one line: last third of the period against the first third */
function zs_trend(array $v): int
{
    $v = array_values(array_filter($v, fn ($x) => $x !== null)); array_pop($v);   // only full days (today is never finished)
    $n = count($v); if ($n < 3) return 0;
    $k = max(1, intdiv($n, 3)); $a = array_sum(array_slice($v, 0, $k)) / $k; $b = array_sum(array_slice($v, -$k)) / $k;
    if ($a == 0 && $b == 0) return 0;
    if ($a == 0) return 1;
    $c = ($b - $a) / $a; return $c > 0.1 ? 1 : ($c < -0.1 ? -1 : 0);
}
