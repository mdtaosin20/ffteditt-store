<?php
// 🧠 Growth Brain: learns from how your videos do (Buffer: YouTube, Facebook, Instagram) and uses it for the next videos.
// Every hour: pulls the numbers of your sent posts from Buffer. Every night: a report + a plan for tomorrow.
// The plan goes into Auto Upload (titles, descriptions, hashtags, posting times) — by itself, or only as a suggestion.
// YouTube comments: replies after a short wait (AI, or your own lines), with a daily limit.

function gb_dir(): string { $d = DATA_DIR . '/gbrain'; if (!is_dir($d)) @mkdir($d, 0755, true); return $d; }
function gb_load(string $f, $def = []) { $j = json_decode((string) @file_get_contents(gb_dir() . "/{$f}.json"), true); return is_array($j) ? $j : $def; }
function gb_store(string $f, $v): void { file_put_contents(gb_dir() . "/{$f}.json", json_encode($v, JSON_UNESCAPED_UNICODE), LOCK_EX); }

function gb_cfg(): array
{
    $c = json_decode((string) (setting_get('gb_cfg') ?? ''), true);
    return array_merge(['mode' => 'auto', 'times' => true, 'explore' => 15, 'rep_on' => false, 'rep_stream' => 0, 'rep_min' => 30, 'rep_max' => 90,
                        'rep_day' => 50, 'rep_ai' => true, 'rep_lines' => "Thanks for watching! 🔥\nWhat do you think happens next? 👀\nGood guess! Watch till the end 😄\nWhich one should we do next? Tell us 👇\nThanks for the support! ❤️"], is_array($c) ? $c : []);
}
function gb_cfg_save(array $in): void
{
    $c = gb_cfg();
    foreach (['mode', 'rep_lines'] as $k) if (isset($in[$k])) $c[$k] = mb_substr((string) $in[$k], 0, 3000);
    $c['mode'] = $c['mode'] === 'suggest' ? 'suggest' : 'auto';
    foreach (['times', 'rep_on', 'rep_ai'] as $k) if (array_key_exists($k, $in)) $c[$k] = !empty($in[$k]);
    if (isset($in['since'])) $c['since'] = ($in['since'] === 'all') ? -1 : (int) (strtotime((string) $in['since']) ?: 0);
    foreach (['explore' => [0, 50], 'rep_stream' => [0, 1000000], 'rep_min' => [5, 1440], 'rep_max' => [5, 2880], 'rep_day' => [1, 150]] as $k => [$lo, $hi]) if (isset($in[$k])) $c[$k] = max($lo, min($hi, (int) $in[$k]));
    if ($c['rep_max'] < $c['rep_min']) $c['rep_max'] = $c['rep_min'];
    setting_set('gb_cfg', json_encode($c, JSON_UNESCAPED_UNICODE));
}

// ---------- 📥 numbers from Buffer ----------
function gb_org(): ?string
{
    $o = (string) (setting_get('bp_org') ?? '');
    if ($o !== '') return $o;
    $r = bp_gql('query { account { organizations { id } } }');
    $o = (string) ($r['data']['account']['organizations'][0]['id'] ?? '');
    if ($o !== '') setting_set('bp_org', $o);
    return $o !== '' ? $o : null;
}

/** what a metric means, whatever Buffer calls it on each platform */
function gb_metric_kind(string $name): ?string
{
    $n = strtolower(preg_replace('/[^a-z]/i', '', $name));
    foreach (['views' => ['views', 'videoviews', 'plays', 'videoplays', 'impressions', 'reach'], 'likes' => ['likes', 'reactions', 'favorites'], 'comments' => ['comments', 'replies'],
              'shares' => ['shares', 'reposts', 'retweets'], 'saves' => ['saves', 'saved'], 'watch' => ['watchtime', 'averageviewduration', 'avgwatchtime']] as $k => $names) if (in_array($n, $names, true)) return $k;
    return null;
}

/** pulls your sent posts of the last 30 days with their numbers (about every hour) */
function gb_pull(bool $now = false): array
{
    if (bp_key() === '') return ['error' => 'Save your Buffer key in Auto Upload first.'];
    // 🚦 Buffer's numbers: every 6 hours (not every hour), and only while enough requests are left for posting the videos
    if (!$now && (time() - (int) (setting_get('gb_bpulled') ?? 0) < 6 * 3600 || !bp_spare(60))) { setting_set('gb_pulled', (string) time()); return ['n' => 0, 'skip' => 1]; }
    if ($u = bp_blocked()) return ['error' => bp_wait_text($u)];
    setting_set('gb_bpulled', (string) time());
    $o = bp_gql('query { account { organizations { id name } } }');
    if (isset($o['error'])) return ['error' => $o['error']];
    $orgs = array_column((array) ($o['data']['account']['organizations'] ?? []), 'id');
    if (!$orgs) return ['error' => 'Buffer shows no organization for this key.'];
    setting_set('bp_org', (string) $orgs[0]);
    $ours = [];   // Buffer post id → our video (title, topic)
    foreach (bp_list() as $v) foreach ((array) $v['posts'] as $p) $ours[$p['id']] = ['title' => $v['title'], 'about' => $v['about'], 'vid' => $v['id']];
    $posts = gb_load('posts'); $names = []; $dbg = []; $err = null;
    $since = gmdate('Y-m-d\TH:i:s\Z', time() - 60 * 86400);
    // Buffer's filters are tried from narrow to wide until posts come back
    $filters = [['status' => ['sent'], 'startDate' => $since], ['status' => ['sent']], null];
    foreach ($orgs as $org) foreach ($filters as $fi => $filter) {
        $got = 0; $after = null;
        for ($page = 0; $page < 8; $page++) {
            $meta = setting_get('gb_nometa') ? '' : 'metadata { __typename ... on YoutubePostMetadata { title } }';
            $input = ['organizationId' => $org]; if ($filter) $input['filter'] = $filter;
            $vars = ['first' => 50, 'after' => $after, 'input' => $input];
            $q = fn ($m) => 'query Posts($after: String, $first: Int, $input: PostsInput!) { posts(after: $after, first: $first, input: $input) { edges { node {
              id text status channelId channelService sentAt dueAt externalLink metricsUpdatedAt metrics { name value unit } ' . $m . ' } } pageInfo { hasNextPage endCursor } } }';
            $r = bp_gql($q($meta), $vars);
            if (isset($r['error']) && $meta !== '' && stripos($r['error'], 'metadata') !== false) { setting_set('gb_nometa', '1'); $r = bp_gql($q(''), $vars); }
            if (isset($r['error'])) { $err = $r['error']; $dbg[] = "filter{$fi}: " . $r['error']; break; }
            $con = $r['data']['posts'] ?? [];
            $edges = (array) ($con['edges'] ?? []);
            foreach ($edges as $e) {
                $n = $e['node'] ?? null; if (!$n || empty($n['id'])) continue;
                if (strtolower((string) ($n['status'] ?? 'sent')) !== 'sent') continue;
                $got++;
                $m = []; $raw = [];
                foreach ((array) ($n['metrics'] ?? []) as $x) {
                    $names[(string) $x['name']] = 1; $raw[(string) $x['name']] = (float) $x['value'];
                    $k = gb_metric_kind((string) $x['name']); if ($k && !isset($m[$k])) $m[$k] = (float) $x['value'];
                }
                $text = (string) ($n['text'] ?? '');
                $title = $ours[$n['id']]['title'] ?? (string) ($n['metadata']['title'] ?? '');
                if ($title === '') $title = mb_substr(trim(strtok($text, "\n") ?: ''), 0, 95);
                preg_match_all('/#[\p{L}\p{N}_]+/u', $text, $hm);
                $sent = strtotime((string) (($n['sentAt'] ?? '') ?: ($n['dueAt'] ?? ''))) ?: time();
                $posts[$n['id']] = ['id' => $n['id'], 'svc' => strtolower((string) $n['channelService']), 'chan' => (string) $n['channelId'], 'title' => $title,
                    'about' => $ours[$n['id']]['about'] ?? '', 'tags' => array_values(array_unique(array_map('mb_strtolower', $hm[0]))), 'sent' => $sent,
                    'link' => (string) ($n['externalLink'] ?? ''), 'm' => $m, 'raw' => $raw, 'upd' => time()];
            }
            $dbg[] = "filter{$fi} page{$page}: " . count($edges) . ' posts';
            if (empty($con['pageInfo']['hasNextPage'])) break;
            $after = $con['pageInfo']['endCursor'] ?? null; if (!$after) break;
        }
        if ($got > 0) break;   // this filter worked for this organization
    }
    foreach ($posts as $k => $p) if ($p['sent'] < time() - 365 * 86400) unset($posts[$k]);   // keep one year
    gb_store('posts', $posts);
    setting_set('gb_debug', mb_substr(implode(' · ', $dbg), 0, 600));
    if ($names) setting_set('gb_metric_names', implode(', ', array_keys($names)));
    setting_set('gb_pulled', (string) time());
    if (!$posts && $err) return ['error' => $err];
    return ['n' => count($posts)];
}

// ---------- 🧮 what works ----------
function gb_words(string $t): array
{
    $t = mb_strtolower(preg_replace('/[^\p{L}\p{N}\s\']/u', ' ', $t));
    $stop = array_flip(['the', 'a', 'an', 'to', 'of', 'and', 'or', 'is', 'in', 'on', 'for', 'this', 'that', 'it', 'you', 'your', 'vs', 'with', 'who', 'will', 'can', 'at', 'i', 'my', 'me', 'be', 'do']);
    return array_values(array_unique(array_filter(preg_split('/\s+/u', $t) ?: [], fn ($w) => mb_strlen($w) > 2 && !isset($stop[$w]))));
}

/** numbers per post, made fair between platforms (1.0 = a normal video on that platform) */
/** learn only from posts after this time (default: the day Auto Upload began — older posts were other kinds of videos) */
function gb_since(): int
{
    $c = gb_cfg(); $s = (int) ($c['since'] ?? 0);
    if ($s === -1) return 0;
    if ($s > 0) return $s;
    $b = (int) (setting_get('bp_started') ?? 0);
    if ($b === 0) foreach (bp_list() as $v) $b = $b ? min($b, (int) $v['added']) : (int) $v['added'];
    return $b ? strtotime(date('Y-m-d', $b)) : 0;
}

function gb_scored(): array
{
    $since = gb_since();
    $posts = array_values(array_filter(gb_load('posts'), fn ($p) => time() - $p['sent'] > 3 * 3600 && time() - $p['sent'] < 120 * 86400 && $p['sent'] >= $since));   // at least 3 hours old, from the chosen start
    // 0 views = the platform did not give its numbers (yet) — such posts would make the "normal video" 0 and every other score huge (17000×), so they are left out
    $posts = array_values(array_filter($posts, fn ($p) => (float) ($p['m']['views'] ?? 0) > 0));
    $by = [];
    foreach ($posts as $p) $by[$p['svc']][] = (float) ($p['m']['views'] ?? 0);
    $med = [];
    foreach ($by as $s => $vals) { sort($vals); $n = count($vals); $med[$s] = max(1.0, $n % 2 ? $vals[intdiv($n, 2)] : ($vals[$n / 2 - 1] + $vals[$n / 2]) / 2); }
    foreach ($posts as &$p) {
        $v = (float) ($p['m']['views'] ?? 0);
        $eng = (float) ($p['m']['likes'] ?? 0) + 3 * (float) ($p['m']['comments'] ?? 0) + 4 * (float) ($p['m']['shares'] ?? 0);
        $p['score'] = min(30.0, ($v / $med[$p['svc']]) * (1 + min(1.0, $v > 0 ? $eng / $v * 5 : 0)));   // one viral video counts as at most 30× (so it does not drown every average)
    }
    return $posts;
}

function gb_avg(array $xs): float { return $xs ? array_sum($xs) / count($xs) : 0.0; }
/** 📊 the TYPICAL value (median): one viral video does not pull a whole group up (5 videos: 1K 1K 1K 1K 200K → typical 1K, not 41K) */
function gb_med(array $xs): float { if (!$xs) return 0.0; $xs = array_values($xs); sort($xs); $n = count($xs); return $n % 2 ? (float) $xs[intdiv($n, 2)] : ($xs[$n / 2 - 1] + $xs[$n / 2]) / 2; }

/** groups → average score, only groups with enough videos */
function gb_rank(array $groups, int $min = 2): array
{
    $out = [];
    foreach ($groups as $k => $xs) if (count($xs) >= $min) $out[$k] = ['avg' => round(gb_med($xs), 2), 'n' => count($xs)];   // 'avg' = the typical video of the group (median)
    uasort($out, fn ($a, $b) => $b['avg'] <=> $a['avg']);
    return $out;
}

const GB_LEARN_V = 5;   // 🔢 the way of counting — when it changes, everything is learned again at once (no waiting for the next pull)
function gb_learn(): array
{
    $ps = gb_scored();
    $L = ['n' => count($ps), 'at' => time(), 'ver' => GB_LEARN_V];
    if (!$ps) return $L;
    $g = ['question' => [], 'short' => [], 'emoji' => [], 'hours' => [], 'tags' => [], 'words' => [], 'topics' => [], 'svc' => []];
    $q = $nq = $sh = $lg = $em = $ne = [];
    foreach ($ps as $p) {
        $t = $p['title'];
        if (str_contains($t, '?')) $q[] = $p['score']; else $nq[] = $p['score'];
        if (count(preg_split('/\s+/u', trim(preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $t))) ?: []) <= 3) $sh[] = $p['score']; else $lg[] = $p['score'];
        if (preg_match('/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}]/u', $t)) $em[] = $p['score']; else $ne[] = $p['score'];
        $g['hours'][(int) date('G', $p['sent'])][] = $p['score'];
        foreach ($p['tags'] as $h) $g['tags'][$h][] = $p['score'];
        foreach (gb_words($t) as $w) $g['words'][$w][] = $p['score'];
        if (trim($p['about']) !== '') $g['topics'][mb_strtolower(trim(explode(' — ', $p['about'])[0]))][] = $p['score'];   // the game part of "game — what happens"
        $g['svc'][$p['svc']][] = (float) ($p['m']['views'] ?? 0);
    }
    $ratio = fn ($a, $b) => (count($a) >= 2 && count($b) >= 2 && gb_med($b) > 0) ? round(gb_med($a) / gb_med($b), 2) : null;   // typical vs typical
    $L['style'] = ['question' => $ratio($q, $nq), 'short' => $ratio($sh, $lg), 'emoji' => $ratio($em, $ne)];
    $L['hours'] = gb_rank($g['hours']);
    $L['tags'] = gb_rank(array_filter($g['tags'], fn ($xs) => count($xs) < 0.8 * count($ps)));   // a tag on almost every video (#shorts) tells nothing
    $L['words'] = gb_rank($g['words']);
    $L['topics'] = gb_rank($g['topics']);
    $L['svc'] = array_map(fn ($xs) => ['views' => (int) array_sum($xs), 'n' => count($xs)], $g['svc']);
    usort($ps, fn ($a, $b) => $b['score'] <=> $a['score']);
    // 📱 each platform on its own: its best titles and hashtags
    $L['by_platform'] = [];
    foreach (array_unique(array_column($ps, 'svc')) as $sv) {
        $mine = array_values(array_filter($ps, fn ($p) => $p['svc'] === $sv)); $tg = [];
        foreach ($mine as $p) foreach ($p['tags'] as $h) $tg[$h][] = $p['score'];
        $L['by_platform'][$sv] = ['posts' => count($mine), 'best_titles' => array_map(fn ($p) => ['t' => $p['title'], 'v' => (int) ($p['m']['views'] ?? 0)], array_slice($mine, 0, 5)),
            'best_hashtags' => array_slice(gb_rank($tg), 0, 8, true)];
    }
    $L['top'] = array_map(fn ($p) => ['t' => $p['title'], 's' => round($p['score'], 2), 'v' => (int) ($p['m']['views'] ?? 0), 'svc' => $p['svc']], array_slice($ps, 0, 8));
    $L['low'] = array_map(fn ($p) => ['t' => $p['title'], 's' => round($p['score'], 2), 'v' => (int) ($p['m']['views'] ?? 0), 'svc' => $p['svc']], array_slice(array_reverse($ps), 0, 5));
    // 🔥 title formats (Who …?, Can You …?, Only 1% …, X vs Y …): how each does — all platforms and per platform (score 1.0 = a normal video)
    if (function_exists('vt_fmt')) {
        $fa = []; $fp = [];
        foreach ($ps as $p) { $f = vt_fmt($p['title']); $fa[$f][] = $p; $fp[$p['svc']][$f][] = $p; }
        $sum = fn ($xs) => ['n' => count($xs), 'score' => round(gb_med(array_column($xs, 'score')), 2), 'views' => (int) round(gb_med(array_map(fn ($p) => (float) ($p['m']['views'] ?? 0), $xs))), 'best' => round(max(array_column($xs, 'score')), 2)];   // score/views = the TYPICAL video of the format; best = its luckiest one
        $L['formats'] = array_map($sum, $fa); uasort($L['formats'], fn ($a, $b) => $b['score'] <=> $a['score']);
        $L['formats_by_platform'] = array_map(function ($g) use ($sum) { $o = array_map($sum, $g); uasort($o, fn ($a, $b) => $b['score'] <=> $a['score']); return $o; }, $fp);
        // 🏆 winners: the titles that did clearly better than usual (they may be used again as a series)
        $w = []; $seen = [];
        foreach ($ps as $p) {   // best first
            $k = function_exists('tg_key') ? tg_key($p['title']) : mb_strtolower($p['title']);
            if (isset($seen[$k]) || trim($p['title']) === '') continue; $seen[$k] = 1;
            if ($p['score'] < 1.4 || count($ps) < 8) break;
            $words = count(preg_split('/\s+/u', trim(preg_replace('/[^\p{L}\p{N}\s\']/u', ' ', $p['title']))) ?: []);
            if ($words > 8 || mb_strlen($p['title']) > 70 || (int) ($p['m']['views'] ?? 0) < 1000) continue;   // a title must be short to come back as a title (long Facebook captions do not), and really seen
            $w[] = ['t' => $p['title'], 'v' => (int) ($p['m']['views'] ?? 0), 's' => round($p['score'], 2), 'svc' => $p['svc'], 'fmt' => vt_fmt($p['title'])];
            if (count($w) >= 12) break;
        }
        $L['winners'] = $w;
    }
    // 🎬 the owner's on-video texts (read from the frames): the TOP hook banner and the END text — how the videos with each did
    if (function_exists('bp_list') && function_exists('nv_norm')) {
        $tx = []; foreach (bp_list() as $v) foreach ((array) ($v['posts'] ?? []) as $p) if (!empty($p['id'])) $tx[$p['id']] = [nv_norm((string) ($v['seen_top'] ?? '')), nv_norm((string) ($v['seen_end'] ?? ''))];
        $gt = []; $ge = [];
        foreach ($ps as $p) { [$tp, $en] = $tx[$p['id']] ?? ['', '']; if ($tp !== '') $gt[$tp][] = $p; if ($en !== '') $ge[$en][] = $p; }
        $agg = function ($G) { $o = []; foreach ($G as $k => $xs) $o[$k] = ['n' => count($xs), 'score' => round(gb_med(array_column($xs, 'score')), 2), 'best' => round(max(array_column($xs, 'score')), 2), 'views' => (int) round(gb_med(array_map(fn ($p) => (float) ($p['m']['views'] ?? 0), $xs)))]; uasort($o, fn ($a, $b) => [$b['n'] >= 2, $b['score']] <=> [$a['n'] >= 2, $a['score']]); return array_slice($o, 0, 30, true); };
        $L['hooks'] = $agg($gt); $L['ends'] = $agg($ge);
    }
    gb_store('learn', $L);
    return $L;
}

/** today vs yesterday (posts sent in the last 24 h vs the 24 h before) */
function gb_today(): array
{
    $posts = gb_load('posts'); $now = time();
    $sum = function ($from, $to) use ($posts) {
        $s = ['views' => 0, 'likes' => 0, 'comments' => 0, 'shares' => 0, 'n' => 0, 'svc' => []];
        foreach ($posts as $p) if ($p['sent'] >= $from && $p['sent'] < $to) {
            foreach (['views', 'likes', 'comments', 'shares'] as $k) $s[$k] += (int) ($p['m'][$k] ?? 0);
            $s['n']++; $s['svc'][$p['svc']] = ($s['svc'][$p['svc']] ?? 0) + (int) ($p['m']['views'] ?? 0);
        }
        return $s;
    };
    return ['now' => $sum($now - 86400, $now + 60), 'before' => $sum($now - 2 * 86400, $now - 86400)];
}

// ---------- 📝 report + 📋 plan ----------
/** what viewers ask for (from YouTube comments of the last days) */
function gb_comment_words(): array
{
    $cnt = [];
    foreach (gb_load('comments') as $c) if ($c['at'] > time() - 3 * 86400) foreach (gb_words($c['text']) as $w) $cnt[$w] = ($cnt[$w] ?? 0) + 1;
    arsort($cnt);
    return array_slice($cnt, 0, 12, true);
}

function gb_plan_from(array $L): array
{
    $P = ['style' => [], 'add_tags' => [], 'drop_tags' => [], 'hours' => [], 'make' => []];
    $s = $L['style'] ?? [];
    if (($s['question'] ?? 1) >= 1.2) $P['style'][] = 'question'; elseif (($s['question'] ?? 1) <= 0.8) $P['style'][] = 'statement';
    if (($s['short'] ?? 1) >= 1.2) $P['style'][] = 'short'; elseif (($s['short'] ?? 1) <= 0.8) $P['style'][] = 'longer';
    if (($s['emoji'] ?? 1) >= 1.2) $P['style'][] = 'emoji';
    $tags = $L['tags'] ?? [];
    foreach (array_slice($tags, 0, 4, true) as $h => $x) if ($x['avg'] >= 1.1) $P['add_tags'][] = $h;
    foreach (array_slice(array_reverse($tags, true), 0, 3, true) as $h => $x) if ($x['avg'] <= 0.8 && !in_array($h, $P['add_tags'], true)) $P['drop_tags'][] = $h;
    foreach (array_slice($L['hours'] ?? [], 0, 3, true) as $h => $x) $P['hours'][] = (int) $h;
    foreach (array_slice($L['topics'] ?? [], 0, 2, true) as $w => $x) if ($x['avg'] >= 1.2) $P['make'][] = $w;
    foreach (array_slice(gb_comment_words(), 0, 2, true) as $w => $n) if ($n >= 3) $P['make'][] = $w;
    $P['make'] = array_values(array_unique($P['make']));
    $P['top'] = array_slice(array_values(array_unique(array_column($L['top'] ?? [], 't'))), 0, 5);
    return $P;
}

/** the daily report (Bangla) + tomorrow's plan; AI writes it when there is a key */
function gb_report(): array
{
    $L = gb_learn(); $T = gb_today(); $P = gb_plan_from($L); $cw = gb_comment_words();
    $nb = fn ($n) => $n >= 1000 ? round($n / 1000, 1) . 'K' : (string) $n;
    $text = '';
    if (ai_ready() && ai_usage()['usd'] < (float) ai_cfg()['daily'] && ($L['n'] ?? 0) > 0) {
        $facts = json_encode(['today' => $T, 'learned' => array_diff_key($L, ['at' => 1]), 'viewer_words' => $cw, 'plan' => $P], JSON_UNESCAPED_UNICODE);
        $out = ai_call('You are a YouTube Shorts / Reels growth coach for a small gaming & football-game channel (FF T EDITT). Write a short daily report in simple Bangla (Bengali script) for a beginner: '
            . '1) what went well today and what did not (use the real titles and numbers), 2) what viewers want (from viewer_words), 3) tomorrow\'s plan in 3-5 bullet lines: title style, hashtags, posting times (Bangladesh time), which video to make next. '
            . 'Only use the given facts; if there is too little data, say so and say how many more videos are needed. No intro, no sign-off, max 170 words. "score" 1.0 means a normal video; 2.0 = twice as good.',
            mb_substr($facts, 0, 9000), 700, 40);
        if ($out) $text = trim($out);
    }
    if ($text === '') {
        $lines = [];
        $lines[] = "আজ {$T['now']['n']}টা পোস্ট: {$nb($T['now']['views'])} ভিউ, {$nb($T['now']['likes'])} লাইক, {$nb($T['now']['comments'])} কমেন্ট" . ($T['before']['views'] > 0 ? ' (গতকাল ' . $nb($T['before']['views']) . ')' : '') . '।';
        if (!empty($L['top'][0])) $lines[] = "সবচেয়ে ভালো: \"{$L['top'][0]['t']}\" — {$nb($L['top'][0]['v'])} ভিউ।";
        $s = $L['style'] ?? [];
        if (($s['question'] ?? null) !== null) $lines[] = 'প্রশ্নের মতো টাইটেল ' . ($s['question'] >= 1 ? $s['question'] . ' গুণ ভালো চলছে।' : 'কম চলছে (' . $s['question'] . ' গুণ)।');
        if (($s['short'] ?? null) !== null) $lines[] = 'ছোট (৩ শব্দের) টাইটেল ' . ($s['short'] >= 1 ? $s['short'] . ' গুণ ভালো।' : 'কম চলছে।');
        if ($P['hours']) $lines[] = 'ভালো সময়: ' . implode(', ', array_map(fn ($h) => date('g:i A', mktime((int) $h, 0, 0)), $P['hours'])) . '।';
        if ($P['add_tags']) $lines[] = 'ভালো হ্যাশট্যাগ: ' . implode(' ', $P['add_tags']) . ($P['drop_tags'] ? ' · কম চলছে: ' . implode(' ', $P['drop_tags']) : '') . '।';
        if ($cw) $lines[] = 'দর্শকরা কমেন্টে বেশি লিখছে: ' . implode(', ', array_slice(array_keys($cw), 0, 6)) . '।';
        if ($P['make']) $lines[] = 'পরের ভিডিও: ' . implode(', ', $P['make']) . ' নিয়ে বানাও।';
        if (($L['n'] ?? 0) < 15) $lines[] = 'এখনো ' . ($L['n'] ?? 0) . 'টা পোস্টের হিসাব আছে — ১৫টার বেশি হলে শেখা আরো ঠিক হবে।';
        $text = implode("\n", $lines);
    }
    $R = ['day' => date('Y-m-d'), 'at' => time(), 'text' => $text, 'plan' => $P, 'today' => $T, 'ai' => ai_ready()];
    $all = gb_load('reports'); $all[$R['day']] = $R; ksort($all); $all = array_slice($all, -30, null, true);
    gb_store('reports', $all);
    setting_set('gb_plan', json_encode($P, JSON_UNESCAPED_UNICODE));
    if (gb_cfg()['mode'] === 'auto') gb_apply_times($L);
    return $R;
}

/** moves ONE posting time a day toward a better hour (slowly, so it keeps learning) */
function gb_apply_times(array $L): ?string
{
    $c = gb_cfg(); if (!$c['times'] || ($L['n'] ?? 0) < 10) return null;
    if (function_exists('st_cfg') && st_cfg()['on']) return null;   // ⏰ the smart posting time does this now (fairer numbers, tries new hours)
    if (function_exists('ag_cfg') && ($a = ag_cfg())['full'] && ag_active($a)) return null;   // the agent has full freedom: it decides the times
    $hours = $L['hours'] ?? []; if (count($hours) < 2) return null;
    $bc = bp_cfg(); $times = $bc['times'];
    $score = fn ($t) => $hours[(int) substr($t, 0, 2)]['avg'] ?? null;
    $worst = null; foreach ($times as $t) { $s = $score($t); if ($s !== null && ($worst === null || $s < $score($worst))) $worst = $t; }
    if ($worst === null) return null;
    foreach ($hours as $h => $x) {
        $new = sprintf('%02d:00', $h);
        if (in_array($new, $times, true)) continue;
        $near = false; foreach ($times as $t) if ($t !== $worst && abs((int) substr($t, 0, 2) - $h) < 2) $near = true;
        if ($near || $x['avg'] < $score($worst) * 1.2) continue;
        $bc['times'] = array_values(array_map(fn ($t) => $t === $worst ? $new : $t, $times));
        bp_cfg_save($bc);
        $msg = "সময় বদলানো হলো: {$worst} → {$new}";
        $log = gb_load('changes'); $log[] = ['at' => time(), 'msg' => $msg]; gb_store('changes', array_slice($log, -50));
        return $msg;
    }
    return null;
}

/** used by Auto Upload when it writes a title: what works for this channel (empty when off / not enough data / exploring) */
function gb_hint(bool &$explore = false): array
{
    $c = gb_cfg(); $P = json_decode((string) (setting_get('gb_plan') ?? ''), true);
    if ($c['mode'] !== 'auto' || !is_array($P) || !$P['top']) return [];
    if (random_int(1, 100) <= $c['explore']) { $explore = true; return []; }
    return $P;
}

function gb_hint_text(array $P): string
{
    if (!$P) return '';
    $map = ['question' => 'titles written as a question work best', 'statement' => 'statement titles work better than questions', 'short' => 'very short titles (1-3 words) work best',
            'longer' => 'slightly longer titles work better', 'emoji' => 'an emoji in the title helps'];
    $s = array_map(fn ($k) => $map[$k] ?? $k, $P['style']);
    return "\nWHAT WORKS ON THIS CHANNEL (learned from its own numbers — follow it" . (function_exists('vt_reuse') && vt_reuse() ? '; proven winners may be reused' : ', but do not copy') . "):\n"
        . ($s ? '- ' . implode('; ', $s) . "\n" : '')
        . ($P['top'] ? '- best titles so far: ' . implode(' | ', array_slice($P['top'], 0, 5)) . "\n" : '')
        . ($P['add_tags'] ? '- hashtags that work: ' . implode(' ', $P['add_tags']) . "\n" : '')
        . ($P['drop_tags'] ? '- avoid these hashtags: ' . implode(' ', $P['drop_tags']) . "\n" : '')
        . implode('', array_map(fn ($sv, $x) => "- on {$sv}: best titles " . implode(' | ', array_slice(array_column($x['best_titles'], 't'), 0, 3)) . ($x['best_hashtags'] ? '; hashtags ' . implode(' ', array_keys($x['best_hashtags'])) : '') . "\n",
            array_keys(gb_load('learn')['by_platform'] ?? []), gb_load('learn')['by_platform'] ?? []));
}

/** without AI: picks the hook that best fits what works */
function gb_pick_title(array $cands, array $P): string
{
    if (!$P || count($cands) < 2) return $cands[0] ?? '';
    $L = gb_load('learn'); $best = $cands[0]; $bs = -1e9;
    foreach ($cands as $t) {
        $s = 0.0;
        if (in_array('question', $P['style'], true) && str_contains($t, '?')) $s += 2;
        if (in_array('statement', $P['style'], true) && !str_contains($t, '?')) $s += 1;
        foreach (gb_words($t) as $w) $s += (($L['words'][$w]['avg'] ?? 1) - 1);
        $s += random_int(0, 100) / 100;   // a little variety
        if ($s > $bs) { $bs = $s; $best = $t; }
    }
    return $best;
}

// ---------- 💬 YouTube comment replies ----------
function gb_yt_streams(): array
{
    $out = [];
    foreach (db()->query("SELECT id, name, yt_channel, yt_refresh FROM streams WHERE yt_refresh != '' ORDER BY id")->fetchAll() as $s) {
        $k = md5($s['yt_refresh']); if (isset($out[$k])) continue;
        $out[$k] = ['id' => (int) $s['id'], 'name' => $s['yt_channel'] !== '' ? $s['yt_channel'] : $s['name']];
    }
    return array_values($out);
}

function gb_comments_tick(int $budget = 25): array
{
    $c = gb_cfg(); if (!$c['rep_on'] || !$c['rep_stream']) return [];
    $t0 = time(); $log = [];
    $st = db()->prepare("SELECT * FROM streams WHERE id = ? AND yt_refresh != ''"); $st->execute([$c['rep_stream']]); $s = $st->fetch();
    if (!$s) return ['💬 the YouTube channel for replies is not connected'];
    if (yt_units_out()) return ['💬 YouTube daily limit used up — replies wait'];
    try { $tok = yt_token($s); } catch (Throwable $e) { return ['💬 ' . $e->getMessage()]; }
    $me = (string) (setting_get('gb_yt_me_' . $s['id']) ?? '');
    if ($me === '') {
        $r = yt_get($tok, 'channels', ['part' => 'id', 'mine' => 'true']);
        $me = (string) ($r[1]['items'][0]['id'] ?? ''); if ($me === '') return ['💬 ' . yt_err($r)];
        setting_set('gb_yt_me_' . $s['id'], $me);
    }
    $Q = gb_load('replyq');   // comment id → {at(due), text, author, video, st}
    $C = gb_load('comments');
    // 1) new comments (every 10 minutes is plenty)
    if (time() - (int) (setting_get('gb_c_seen') ?? 0) >= 540) {
        setting_set('gb_c_seen', (string) time());
        $first = !$C;
        $r = yt_get($tok, 'commentThreads', ['part' => 'snippet', 'allThreadsRelatedToChannelId' => $me, 'order' => 'time', 'maxResults' => 50, 'textFormat' => 'plainText']);
        if ($r[0] !== 200) return ['💬 ' . yt_err($r)];
        foreach ((array) ($r[1]['items'] ?? []) as $it) {
            $id = (string) $it['id']; $sn = $it['snippet']['topLevelComment']['snippet'] ?? [];
            if (isset($C[$id])) continue;
            $C[$id] = ['at' => strtotime((string) ($sn['publishedAt'] ?? 'now')) ?: time(), 'text' => mb_substr((string) ($sn['textOriginal'] ?? $sn['textDisplay'] ?? ''), 0, 400),
                       'author' => mb_substr((string) ($sn['authorDisplayName'] ?? ''), 0, 60), 'video' => (string) ($it['snippet']['videoId'] ?? ''), 'likes' => (int) ($sn['likeCount'] ?? 0)];
            $mine = ($sn['authorChannelId']['value'] ?? '') === $me;
            $old = $C[$id]['at'] < time() - 2 * 86400;
            if ($first || $mine || $old || (int) ($it['snippet']['totalReplyCount'] ?? 0) > 0) continue;   // never flood old comments on the first run
            $Q[$id] = ['due' => time() + random_int($c['rep_min'], $c['rep_max']) * 60, 'st' => 'wait', 'text' => $C[$id]['text'], 'author' => $C[$id]['author'], 'video' => $C[$id]['video']];
        }
        uasort($C, fn ($a, $b) => $b['at'] <=> $a['at']); $C = array_slice($C, 0, 600, true);
        gb_store('comments', $C);
    }
    // 2) reply to the ones whose time has come (daily limit)
    $day = date('Y-m-d'); $done = (int) (setting_get('gb_rep_' . $day) ?? 0);
    $lines = array_values(array_filter(array_map('trim', explode("\n", $c['rep_lines']))));
    foreach ($Q as $id => &$q) {
        if (time() - $t0 > $budget) break;
        if ($q['st'] !== 'wait' || $q['due'] > time()) continue;
        if ($done >= $c['rep_day']) { $q['due'] = strtotime('tomorrow 09:00') + random_int(0, 3600 * 10); continue; }
        $txt = trim($q['text']);
        if ($txt === '' || preg_match('/https?:|www\.|t\.me|wa\.me|\b\d{9,}\b/i', $txt) || ai_bad($txt)) { $q['st'] = 'skip'; $q['why'] = 'spam/rude/link'; continue; }
        $reply = null;
        if ($c['rep_ai'] && ai_ready() && ai_usage()['usd'] < (float) ai_cfg()['daily']) {
            $reply = ai_call('You reply to YouTube Shorts comments for the gaming channel FF T EDITT (short game videos: flag races, cup kick, football-style games). '
                . 'Write ONE short, warm, natural reply (max 18 words) in the SAME language as the comment. Sound like a friendly human creator, not a bot. '
                . 'At most one emoji. No links, no hashtags, no promises of prizes, no asking for subscribe every time. Never argue; if the comment is negative, thank them kindly. '
                . 'Never talk about politics or religion. Reply with the text only.', 'Comment by "' . $q['author'] . '": ' . mb_substr($txt, 0, 300), 80, 15);
            if ($reply !== null) { $reply = trim(preg_replace('/\s+/', ' ', strip_tags($reply)), " \"'"); if ($reply === '' || ai_bad($reply) || mb_strlen($reply) > 200) $reply = null; }
        }
        if ($reply === null) { if (!$lines) { $q['st'] = 'skip'; $q['why'] = 'no reply lines'; continue; } $reply = $lines[random_int(0, count($lines) - 1)]; }
        $r = yt_http('POST', YT_API . 'comments?part=snippet', ['Authorization: Bearer ' . $tok, 'Content-Type: application/json'], json_encode(['snippet' => ['parentId' => $id, 'textOriginal' => $reply]]));
        if ($r[0] === 200) { $q['st'] = 'done'; $q['reply'] = $reply; $q['done'] = time(); $done++; $log[] = '💬 replied'; }
        else { $q['tries'] = ($q['tries'] ?? 0) + 1; $q['why'] = yt_err($r); if ($q['tries'] >= 3 || $r[0] === 403) $q['st'] = 'fail'; else $q['due'] = time() + 1800; }
        usleep(random_int(800000, 2500000));
    }
    unset($q);
    setting_set('gb_rep_' . $day, (string) $done);
    uasort($Q, fn ($a, $b) => ($b['due'] ?? 0) <=> ($a['due'] ?? 0)); $Q = array_slice($Q, 0, 300, true);
    gb_store('replyq', $Q);
    return $log;
}

// ---------- ⏱ the tick (with the Auto Upload cron) ----------
function gb_tick(int $budget = 40): array
{   // (no Buffer key any more: the Zernio numbers, reports and posting times go on without it)
    $log = []; $t0 = time();
    if (time() - (int) (setting_get('gb_pulled') ?? 0) >= 3300) { $r = bp_key() !== '' ? gb_pull() : ['n' => 0]; setting_set('gb_pulled', (string) time()); $log[] = isset($r['error']) ? '🧠 ' . $r['error'] : '🧠 numbers updated'; gb_learn(); $log = array_merge($log, zs_pull()); zs_snap(); if (function_exists('vi_tick')) $log = array_merge($log, vi_tick()); }   // ⚡ every hour · 🎬 video insights
    elseif ((int) (gb_load('learn')['ver'] ?? 0) !== GB_LEARN_V) { gb_learn(); $log[] = '🧠 learned again (new way of counting)'; }
    if (function_exists('nv_tick')) $log = array_merge($log, nv_tick());   // 🎬 a new video came in → the plan for the next one to the app
    if (function_exists('st_run')) foreach (st_run() as $tg) $log[] = '⏰ posting time' . ($tg !== '' ? ' @' . $tg : '');   // ⏰ smart posting time (once a day)
    // the daily report at about 23:00 Bangladesh time (once a day)
    if ((int) date('G') >= 23 && (string) (setting_get('gb_report_day') ?? '') !== date('Y-m-d')) { setting_set('gb_report_day', date('Y-m-d')); gb_report(); $log[] = '📝 daily report'; }
    if (time() - $t0 < $budget) $log = array_merge($log, gb_comments_tick(max(5, $budget - (time() - $t0))));
    return $log;
}
