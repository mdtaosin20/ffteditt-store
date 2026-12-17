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
        $daily[$ch['id']] = $d;
        // every video of the channel (also the ones not posted through Zernio)
        [$c2, $j2] = zn_api('GET', '/analytics?platform=youtube&accountId=' . rawurlencode($ch['id']) . '&fromDate=' . $from . '&limit=100');
        if ($c2 === 200) foreach ((array) ($j2['posts'] ?? []) as $p) {
            $pa = null; foreach ((array) ($p['platformAnalytics'] ?? []) as $x) if (($x['platform'] ?? '') === 'youtube') $pa = $x;
            $a = (array) ($pa['analytics'] ?? $p['analytics'] ?? []);
            $title = trim(strtok(zc_plain((string) ($p['content'] ?? '')), "\n") ?: '');
            $at = strtotime((string) ($p['publishedAt'] ?? '')) ?: 0; if (!$at) continue;
            $posts[] = ['chan' => $ch['name'], 'acct' => $ch['id'], 'svc' => 'youtube', 'title' => mb_substr($title ?: 'YouTube video', 0, 90), 'at' => $at,
                        'views' => (int) ($a['views'] ?? 0), 'likes' => (int) ($a['likes'] ?? 0), 'comments' => (int) ($a['comments'] ?? 0), 'url' => (string) ($pa['platformPostUrl'] ?? '')];
        }
    }
    foreach ($daily as $id => $d) foreach (array_keys($d['days']) as $day) if ($day < date('Y-m-d', time() - 120 * 86400)) unset($daily[$id]['days'][$day]);
    zs_store('daily', $daily);
    if ($posts) zs_store('posts', $posts);
    setting_set('zs_pulled', (string) time());
    return $log ?: ['📈 YouTube numbers updated'];
}

/** everything the 📈 Overview needs for the last $days days (and the $days before, to compare) */
function zs_view(int $days = 7, string $only = 'all'): array
{
    $days = in_array($days, [7, 28, 90], true) ? $days : 7;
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
        $series[] = ['name' => $d['name'] . ' (YouTube)', 'key' => $id, 'values' => $v, 'err' => $d['err'], 'reauth' => $d['reauth'],
                     'm' => ['views' => $v, 'min' => $pick(fn ($x) => ($x['min'] ?? 0) / 60), 'sub' => $pick(fn ($x) => ($x['sub_in'] ?? 0) - ($x['sub_out'] ?? 0)), 'eng' => $pick(fn ($x) => ($x['likes'] ?? 0) + ($x['comments'] ?? 0))]];
        // fair ↑↓: the same number of finished days on both sides (YouTube sends the newest 1-2 days late)
        $have = count(array_filter($v, fn ($x) => $x !== null)); $cur = array_slice($labels, 0, max(1, $have));
        $pre = []; for ($i = 0; $i < count($cur); $i++) $pre[] = date('Y-m-d', strtotime($cur[$i]) - count($labels) * 86400);
        foreach ([[$cur, ''], [$pre, '_prev']] as [$set, $sfx]) foreach ($set as $day) {
            $x = $d['days'][$day] ?? [];
            $tot['views' . $sfx] += (int) ($x['views'] ?? 0); $tot['min' . $sfx] += (int) ($x['min'] ?? 0);
            $tot['sub' . $sfx] += (int) ($x['sub_in'] ?? 0) - (int) ($x['sub_out'] ?? 0); $tot['eng' . $sfx] += (int) ($x['likes'] ?? 0) + (int) ($x['comments'] ?? 0);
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
            'best' => array_slice($best, 0, 5), 'hours' => array_slice($hourAvg, 0, 3, true), 'yt_zernio' => $ytZernio,
            'channels' => array_map(fn ($id, $d) => ['id' => $id, 'name' => $d['name']], array_keys($daily), $daily)];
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
