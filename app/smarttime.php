<?php
// ⏰ Smart posting time: learns which hours of the day bring the most views and moves the posting times there by itself.
// · fair numbers: each video's views 24 hours after it went out (from the hourly view snapshots, so the last ~10 days
//   of videos count at once); older videos without that are compared only with other settled videos (3+ days old)
// · every N days it tries ONE new hour where many viewers are awake (USA / Europe / Middle East / South Asia evening),
//   keeps it when it does at least 20% better than the time it replaced, otherwise goes back
// · one change a day at most, never two times within 2 hours, never within 30 minutes of another channel, the number
//   of videos a day stays the same; every change → the Pahara app + the Growth Brain page

function st_cfg(): array
{
    $c = json_decode((string) (setting_get('st_cfg') ?? ''), true);
    $c = is_array($c) ? $c : [];
    return ['on' => !isset($c['on']) || !empty($c['on']), 'every' => max(1, min(14, (int) ($c['every'] ?? 3)))];
}

function st_cfg_save(array $in): void
{
    $c = st_cfg();
    if (isset($in['on'])) $c['on'] = !empty($in['on']) && $in['on'] !== '0';
    if (isset($in['every'])) $c['every'] = max(1, min(14, (int) $in['every']));
    setting_set('st_cfg', json_encode($c));
}

function st_state(): array
{
    $s = gb_load('st_state');
    return ['routes' => (array) ($s['routes'] ?? []), 'log' => (array) ($s['log'] ?? []), 'ran' => (int) ($s['ran'] ?? 0)];
}
function st_save(array $s): void { $s['log'] = array_slice($s['log'], -60); gb_store('st_state', $s); }

/** Bengali digits for the messages */
function st_bn($n): string { return strtr((string) $n, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']); }

/** 🕐 "16:00" → "4:00 PM" (the owner reads 12-hour times) */
function st_12(string $t): string { return date('g:i A', strtotime("2000-01-01 {$t}")); }

/** who is awake at this Bangladesh hour (for the labels and for the order of the tries) */
function st_who(int $h): string
{
    if ($h >= 5 && $h <= 9) return '🇺🇸 আমেরিকার সন্ধ্যা';
    if ($h === 10 || $h === 11) return '🇧🇩 সকাল';
    if ($h >= 23 || $h <= 1) return '🇬🇧 ইউরোপের সন্ধ্যা';
    if ($h === 22) return '🇸🇦 মধ্যপ্রাচ্যের সন্ধ্যা';
    if ($h >= 18 && $h <= 21) return '🇧🇩🇮🇳 বাংলাদেশ-ভারতের সন্ধ্যা';
    if ($h >= 12 && $h <= 15) return '🇧🇩 দুপুর';
    if ($h >= 2 && $h <= 4) return '🇺🇸 আমেরিকার দুপুর';
    return '🇧🇩 বিকেল';
}

/** the same hour on other clocks: ['New York' => '5:00 AM', 'London' => '10:00 AM'] */
function st_clocks(int $h): array
{
    $out = [];
    foreach (['New York' => 'America/New_York', 'London' => 'Europe/London'] as $n => $z) {
        $d = new DateTime('today ' . sprintf('%02d:00', $h), new DateTimeZone('Asia/Dhaka'));
        $d->setTimezone(new DateTimeZone($z)); $out[$n] = $d->format('g:i A');
    }
    return $out;
}

/** every sent video on every platform: when it went out, its views, its views at 24 hours (when known) */
function st_samples(): array
{
    $S = zs_load('snaps'); $snaps = (array) ($S['snaps'] ?? []);
    $v24 = gb_load('st_v24');
    $list = [];
    $zp = zs_load('posts');
    foreach ($zp as $p) $list[] = ['k' => 'z' . substr(md5(($p['url'] ?: $p['acct'] . $p['at'] . $p['title'])), 0, 12), 'svc' => 'youtube', 'at' => (int) $p['at'], 'views' => (int) $p['views']];
    foreach (gb_load('posts') as $p) {
        if ($zp && $p['svc'] === 'youtube') continue;   // YouTube is counted from Zernio (as on the Overview)
        $list[] = ['k' => 'b' . substr(md5((string) $p['id']), 0, 12), 'svc' => (string) $p['svc'], 'at' => (int) $p['sent'], 'views' => (int) ($p['m']['views'] ?? 0)];
    }
    $changed = false;
    foreach ($list as &$x) {
        if (!isset($v24[$x['k']]) && time() - $x['at'] >= 18 * 3600) {   // the snapshot closest to 24 hours after it went out
            $best = null;
            foreach ($snaps as $sn) {
                $age = $sn[0] - $x['at']; if ($age < 18 * 3600 || $age > 32 * 3600 || !isset($sn[1][$x['k']])) continue;
                if ($best === null || abs($age - 86400) < abs($best[0] - 86400)) $best = [$age, (int) $sn[1][$x['k']]];
            }
            if ($best) { $v24[$x['k']] = (int) round($best[1] * pow(86400 / $best[0], 0.6)); $changed = true; }
        }
        $x['v24'] = $v24[$x['k']] ?? null;
    }
    unset($x);
    if ($changed) { $keep = array_flip(array_column($list, 'k')); gb_store('st_v24', array_intersect_key($v24, $keep)); }
    return $list;
}

/** per Bangladesh hour: how many videos and how good (1.0 = this channel's usual) — the last 45 days */
function st_stats(): array
{
    $xs = array_values(array_filter(st_samples(), fn ($x) => $x['at'] >= time() - 45 * 86400));
    $med = function (array $v) { sort($v); return $v ? max(1.0, (float) $v[intdiv(count($v), 2)]) : 1.0; };
    $groups = [];
    foreach ($xs as &$x) {
        if ($x['v24'] !== null) { $x['m'] = 'v24'; $x['val'] = (float) $x['v24']; }
        elseif (time() - $x['at'] >= 72 * 3600) { $x['m'] = 'old'; $x['val'] = (float) $x['views']; }
        else { $x['m'] = null; continue; }
        $groups[$x['svc'] . '|' . $x['m']][] = $x['val'];
    }
    unset($x);
    $M = array_map($med, $groups);
    $vids = [];   // one video goes to every platform at the same minute → one score per video
    foreach ($xs as $x) {
        if (empty($x['m'])) continue;
        $vids[intdiv($x['at'], 600)][] = $x['val'] / $M[$x['svc'] . '|' . $x['m']];
        $vids[intdiv($x['at'], 600) . 't'] = $x['at'];
    }
    $H = [];
    foreach ($vids as $k => $v) {
        if (is_string($k) && str_ends_with($k, 't')) continue;
        $at = $vids[$k . 't']; $h = (int) date('G', $at);
        $H[$h]['s'][] = array_sum($v) / count($v); $H[$h]['at'][] = $at;
    }
    $out = [];
    foreach ($H as $h => $d) $out[$h] = ['n' => count($d['s']), 'score' => round(array_sum($d['s']) / count($d['s']), 2), 'list' => array_map(null, $d['at'], $d['s'])];
    ksort($out);
    return $out;
}

/** the hours to try, the best-watched first (the owner's audience choice decides the order) */
function st_candidates(): array
{
    $aud = function_exists('ag_cfg') ? (string) (ag_cfg()['audience'] ?? 'world') : 'world';
    $us = [7, 8, 6, 9, 5, 10, 4];
    $world = [7, 0, 20, 8, 23, 21, 6, 13, 9, 1, 22, 19, 14, 10, 18, 17, 16, 11, 12, 15, 2, 3];
    return $aud === 'us' ? array_values(array_unique(array_merge($us, $world))) : $world;
}

/** the channels whose times can move: the main one + every channel with its own times */
function st_routes(): array
{
    $out = [''];
    foreach (bp_routes() as $r) if (!empty($r['times'])) $out[] = $r['tag'];
    return $out;
}

function st_set_times(string $tag, array $times): void
{
    $times = bp_times($times);
    if ($tag === '') { $c = bp_cfg(); $c['times'] = $times; bp_cfg_save($c); return; }
    $rs = bp_routes(); foreach ($rs as &$r) if ($r['tag'] === $tag) $r['times'] = $times; unset($r); bp_routes_save($rs);
}

/** may $new go into $times instead of $old? (2 h from its own other times, 30 min from every other channel) */
function st_fits(string $tag, array $times, string $old, string $new): bool
{
    $gap = function ($a, $b) { $d = abs(strtotime("2000-01-01 $a") - strtotime("2000-01-01 $b")); return min($d, 86400 - $d); };
    if (in_array($new, $times, true)) return false;
    foreach ($times as $t) if ($t !== $old && $gap($t, $new) < 2 * 3600) return false;
    foreach (st_routes() as $o) if ($o !== $tag) foreach (bp_route($o)['times'] as $u) if ($gap($u, $new) < 30 * 60) return false;
    if ($tag === '') foreach (bp_routes() as $r) if (empty($r['times'])) { /* that channel follows the main times 45 min later — fine */ }
    return true;
}

function st_note(array &$s, string $tag, string $msg): void
{
    $name = $tag === '' ? '' : bp_route($tag)['name'] . ': ';
    $s['log'][] = ['at' => time(), 'tag' => $tag, 'msg' => $name . $msg];
    $log = gb_load('changes'); $log[] = ['at' => time(), 'msg' => '⏰ ' . $name . $msg]; gb_store('changes', array_slice($log, -50));
    if (function_exists('ph_state') && function_exists('ph_save')) { $p = ph_state(); ph_event($p, ['lvl' => 'ok', 'title' => '⏰ পোস্টের সময় বদলালো', 'body' => $name . $msg], true); ph_save($p); }
}

/** once a day (or now, when $force): at most ONE change per channel */
function st_run(bool $force = false): array
{
    $cfg = st_cfg(); $s = st_state(); $did = [];
    if (!$cfg['on'] && !$force) return $did;
    if (!$force && time() - $s['ran'] < 20 * 3600) return $did;
    $s['ran'] = time();
    $st = st_stats();
    $sc = fn (int $h) => isset($st[$h]) && $st[$h]['n'] >= 2 ? $st[$h]['score'] : null;
    foreach (st_routes() as $tag) {
        $R = $s['routes'][$tag] ?? ['test' => null, 'last' => 0, 'tried' => []];
        $times = bp_route($tag)['times']; if (count($times) < 1) continue;
        $H = fn ($t) => (int) substr($t, 0, 2);
        // 🧪 a try is running: decide when 3 videos went out at the new hour (or after 8 days)
        if (!empty($R['test'])) {
            $T = $R['test'];
            if (!in_array($T['to'], $times, true)) { $R['test'] = null; $s['routes'][$tag] = $R; continue; }   // someone changed the times by hand
            $new = array_values(array_filter($st[$H($T['to'])]['list'] ?? [], fn ($p) => $p[0] >= $T['since']));
            if (count($new) >= 3 || time() - $T['since'] > 8 * 86400) {
                $avg = $new ? array_sum(array_column($new, 1)) / count($new) : null; $old = $sc($H($T['from']));
                $keep = $avg !== null && count($new) >= 2 && ($old === null ? $avg >= 1.0 : $avg >= 1.2 * $old);
                if ($keep) st_note($s, $tag, '✅ ' . st_12($T['to']) . ' রাখা হলো — ' . st_bn(count($new)) . 'টা ভিডিওতে ' . ($old ? st_bn(round(($avg / $old - 1) * 100)) . '% বেশি ভিউ' : 'গড়ের চেয়ে ভালো') . ' (' . st_who($H($T['to'])) . ')');
                else {
                    $R['tried'][$H($T['to'])] = time();
                    if (st_fits($tag, $times, $T['to'], $T['from'])) { st_set_times($tag, array_map(fn ($t) => $t === $T['to'] ? $T['from'] : $t, $times)); }
                    st_note($s, $tag, '↩️ ' . st_12($T['to']) . ' ভালো হয়নি' . ($avg !== null ? ' (' . st_bn(count($new)) . 'টা ভিডিও)' : ' (ভিডিও যায়নি)') . ' — আবার ' . st_12($T['from']));
                }
                $R['test'] = null; $R['last'] = time(); $did[] = $tag;
            }
            $s['routes'][$tag] = $R; continue;
        }
        if (!$force && time() - (int) $R['last'] < $cfg['every'] * 86400) { $s['routes'][$tag] = $R; continue; }
        // the weakest of today's times (no numbers yet = counted as usual)
        $weak = null; foreach ($times as $t) { $v = $sc($H($t)) ?? 1.0; if ($weak === null || $v < ($sc($H($weak)) ?? 1.0)) $weak = $t; }
        $wv = $sc($H($weak)) ?? 1.0;
        // ⬆️ the numbers already show a clearly better hour → move there now
        $best = null;
        foreach ($st as $h => $x) {
            $t = sprintf('%02d:00', $h);
            if ($x['n'] >= 3 && $x['score'] >= 1.2 * $wv && !in_array($h, array_map($H, $times), true) && st_fits($tag, $times, $weak, $t) && ($best === null || $x['score'] > $st[$best]['score'])) $best = $h;
        }
        if ($best !== null) {
            $to = sprintf('%02d:00', $best);
            st_set_times($tag, array_map(fn ($t) => $t === $weak ? $to : $t, $times));
            st_note($s, $tag, '⬆️ ' . st_12($weak) . ' → ' . st_12($to) . ' — আগের ' . st_bn($st[$best]['n']) . 'টা ভিডিওতে এই সময়ে ' . st_bn(round(($st[$best]['score'] / $wv - 1) * 100)) . '% বেশি ভিউ (' . st_who($best) . ')');
            $R['last'] = time(); $did[] = $tag; $s['routes'][$tag] = $R; continue;
        }
        // 🧪 try a new hour where many viewers are awake (not one tried in the last 30 days, not one already known)
        foreach (st_candidates() as $h) {
            $to = sprintf('%02d:00', $h);
            if (($st[$h]['n'] ?? 0) >= 3 || (time() - (int) ($R['tried'][$h] ?? 0)) < 30 * 86400 || !st_fits($tag, $times, $weak, $to)) continue;
            st_set_times($tag, array_map(fn ($t) => $t === $weak ? $to : $t, $times));
            $R['test'] = ['from' => $weak, 'to' => $to, 'since' => time()];
            st_note($s, $tag, '🧪 ' . st_12($weak) . ' → ' . st_12($to) . ' পরীক্ষা (' . st_who($h) . ') — ৩টা ভিডিও যাওয়ার পর রাখবে বা ফিরে যাবে');
            $R['last'] = time(); $did[] = $tag; break;
        }
        $s['routes'][$tag] = $R;
    }
    st_save($s);
    return $did;
}

/** for the Growth Brain page and the agent: every hour with numbers, today's times and the running tries */
function st_table(): array
{
    $st = st_stats(); $s = st_state(); $rows = [];
    $now = []; foreach (st_routes() as $tag) foreach (bp_route($tag)['times'] as $t) $now[(int) substr($t, 0, 2)][] = ($tag === '' ? '' : '@' . $tag . ' ') . $t;
    $test = []; foreach ($s['routes'] as $tag => $R) if (!empty($R['test'])) $test[(int) substr($R['test']['to'], 0, 2)] = $R['test'];
    $tried = []; foreach ($s['routes'] as $R) foreach ((array) ($R['tried'] ?? []) as $h => $ts) if (time() - $ts < 30 * 86400) $tried[(int) $h] = 1;
    foreach (array_unique(array_merge(array_keys($st), array_keys($now))) as $h) {
        $rows[] = ['hour_bd' => sprintf('%02d:00', $h), 'clocks' => st_clocks($h), 'who' => st_who($h), 'videos' => $st[$h]['n'] ?? 0, 'score' => $st[$h]['score'] ?? null,
                   'now' => $now[$h] ?? [], 'testing' => isset($test[$h]), 'tried_bad' => isset($tried[$h]) && !isset($now[$h])];
    }
    usort($rows, fn ($a, $b) => ($b['score'] ?? -1) <=> ($a['score'] ?? -1));
    return ['on' => st_cfg()['on'], 'every_days' => st_cfg()['every'], 'hours' => $rows, 'changes' => array_slice(array_reverse($s['log']), 0, 8), 'score_note' => '1.0 = this channel\'s usual views at 24 hours'];
}
