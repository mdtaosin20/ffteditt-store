<?php
// 🎬 Next video plan: after each new video comes into Auto Upload, the owner's FFT Pahara app gets a message:
//    which game to make next, the TOP text (the hook banner over the whole video, like "MOMENT BEFORE SHOCK"),
//    the END text (on the final beat, like "UNSOLVABLE"), and a few tips — chosen from this channel's own numbers
//    (Growth Brain: games, top texts, end texts), with some new ideas tested now and then so nothing is judged on 1-2 videos.
//    The owner puts the texts on the video in his editing app; Auto Upload reads them back from the frames (seen_top / seen_end).

/** ideas to test (the owner's style: big words, few of them) */
const NV_TOPS = ['MOMENT BEFORE SHOCK', 'MOMENT BEFORE TWIST', 'MOMENT BEFORE WIN', 'LAST SECOND…', 'SO CLOSE…', 'WAIT FOR THE END…', 'ONLY 1% SEE IT', 'WHO HITS THE TROPHY?',
    'PICK A NUMBER', 'DON\'T BLINK', 'ONE BALL WINS', 'WATCH THE TROPHY', 'CAN YOU GUESS?', 'THE LUCKIEST KICK', 'NOBODY SAW THIS COMING'];
const NV_ENDS = ['UNSOLVABLE', 'DID YOU SEE IT?', 'WHO WAS IT? 👇', 'COMMENT THE NUMBER', 'NO ONE GUESSED', 'WATCH AGAIN 👀', 'IMPOSSIBLE', 'TOO FAST?', 'YOU MISSED IT', 'RIGHT OR WRONG?',
    'WHO WON? 👇', 'BLINK AND YOU MISS IT', 'REPLAY IT 🔁', 'NOBODY GOT IT', 'GUESS THE BALL 👇', 'ARE YOU SURE?'];
const NV_GAMES = ['player kick', 'cup kick', 'club kick', 'action kick', 'hero kick', 'number kick'];

function nv_cfg(): array { $c = json_decode((string) (setting_get('nv_cfg') ?? ''), true); return array_merge(['on' => true], is_array($c) ? $c : []); }
function nv_norm(string $t): string { return mb_strtoupper(trim(preg_replace('/\s+/u', ' ', $t))); }

/** pick = mostly the best (proven), sometimes a test (so new things get a fair chance) */
function nv_choose(array $stats, array $bank, float $explore, array $recent, array $avoid = []): array
{
    $proven = array_filter($stats, fn ($x, $k) => ($x['n'] ?? 0) >= 2 && ($x['score'] ?? 0) >= 1.1 && !in_array($k, $avoid, true), ARRAY_FILTER_USE_BOTH);
    uasort($proven, fn ($a, $b) => $b['score'] <=> $a['score']);
    if ($proven && mt_rand(1, 100) > $explore * 100) {
        $k = array_key_first($proven); $x = $proven[$k];
        return ['text' => $k, 'why' => 'প্রমাণিত: ' . $x['n'] . 'টা ভিডিওতে সাধারণত ' . $x['score'] . ' গুণ চলেছে', 'test' => false];
    }
    $fresh = array_values(array_filter($bank, fn ($t) => !isset($stats[nv_norm($t)]) || ($stats[nv_norm($t)]['n'] ?? 0) < 2));
    $fresh = array_values(array_filter($fresh, fn ($t) => !in_array(nv_norm($t), $avoid, true))) ?: array_values(array_filter($bank, fn ($t) => !in_array(nv_norm($t), $avoid, true))) ?: $bank;
    $fresh = array_values(array_filter($fresh, fn ($t) => !in_array(nv_norm($t), $recent, true))) ?: $fresh;
    $t = $fresh[mt_rand(0, count($fresh) - 1)];
    return ['text' => nv_norm($t), 'why' => 'পরীক্ষা: এটা এখনো যথেষ্ট ভিডিওতে যায়নি, দেখা যাক কেমন চলে', 'test' => true];
}

/** the plan (no AI): game + top text + end text, each with the reason */
function nv_plan(): array
{
    $L = function_exists('gb_load') ? gb_load('learn') : []; $hist = gb_load('nv_hist', []);
    $recentTop = array_slice(array_column($hist, 'top'), -4); $recentEnd = array_slice(array_column($hist, 'end'), -4);
    // 🎮 the game
    $T = (array) ($L['topics'] ?? []); $best = null;
    foreach ($T as $g => $x) if (in_array($g, NV_GAMES, true) && ($x['n'] ?? 0) >= 3 && ($best === null || $x['avg'] > $T[$best]['avg'])) $best = $g;
    $recentGames = array_slice(array_column($hist, 'game'), -6);
    if ($best !== null && mt_rand(1, 100) <= 70) $game = ['text' => $best, 'why' => 'সাধারণত ' . $T[$best]['avg'] . ' গুণ চলে (' . $T[$best]['n'] . 'টা ভিডিও) — এখন সবচেয়ে ভালো', 'test' => false];
    else {
        $made = []; foreach (bp_list() as $v) $made[mb_strtolower(trim(explode(' — ', (string) ($v['about'] ?? ''))[0]))] = 1;   // only games the owner really makes
        $few = array_values(array_filter(NV_GAMES, fn ($g) => $g !== $best && ($T[$g]['n'] ?? 0) < 8 && (isset($made[$g]) || isset($T[$g]))));
        usort($few, fn ($a, $b) => (count(array_keys($recentGames, $a)) <=> count(array_keys($recentGames, $b))) ?: (($T[$a]['n'] ?? 0) <=> ($T[$b]['n'] ?? 0)));
        $g = $few[0] ?? ($best ?? 'player kick');
        $game = ['text' => $g, 'why' => isset($T[$g]) ? 'পরীক্ষা: মাত্র ' . $T[$g]['n'] . 'টা ভিডিও হয়েছে, আরও কয়েকটা দেখে বোঝা যাবে' : 'পরীক্ষা: এখনো এই গেমের ভিডিওর হিসাব নেই', 'test' => true];
    }
    return ['game' => $game,
        'top' => nv_choose((array) ($L['hooks'] ?? []), NV_TOPS, 0.35, $recentTop),
        'end' => nv_choose((array) ($L['ends'] ?? []), NV_ENDS, 0.35, $recentEnd)];
}

/** the message for the app: the plan + 2 more options each + tips (AI writes the extras; without AI a plain message) */
function nv_message(array $P): array
{
    $g = ucwords($P['game']['text']);
    $L = gb_load('learn'); $topList = array_slice(array_keys((array) ($L['hooks'] ?? [])), 0, 5); $endList = array_slice(array_keys((array) ($L['ends'] ?? [])), 0, 5);
    $alt = ['top' => [], 'end' => [], 'tips' => []];
    if (function_exists('ag_text')) {
        if (function_exists('ag_tag')) ag_tag('next_video');
        $r = ag_text('You help a YouTube Shorts creator plan his next short football puzzle video (cartoon players kick balls at a golden trophy; only one ball knocks it over; the answer is not shown). '
            . 'He puts a big TOP text over the whole video (like "MOMENT BEFORE SHOCK") and a big END text on the final beat (like "UNSOLVABLE"). Texts: English, CAPITAL letters, 2-5 words, family friendly, never reveal the answer, make people comment. '
            . 'Reply ONLY with JSON {"top":["2 more top texts in the same spirit as the chosen one"],"end":["2 more end texts"],"tips":["3 short tips in simple Bengali (বাংলা) for this video: how to make the first second grab attention, where/how big to put the texts, how to get comments"]}',
            "Game: {$g}. Chosen top text: {$P['top']['text']}. Chosen end text: {$P['end']['text']}.\nTop texts that did well before: " . implode(' | ', $topList) . "\nEnd texts that did well before: " . implode(' | ', $endList), 600);
        $j = isset($r['text']) && function_exists('bp_json') ? bp_json($r['text']) : null;
        if (is_array($j)) foreach (['top', 'end', 'tips'] as $k) $alt[$k] = array_slice(array_values(array_filter(array_map(fn ($x) => mb_substr(trim((string) $x), 0, 120), (array) ($j[$k] ?? [])))), 0, 3);
    }
    if (!$alt['top']) $alt['top'] = array_slice(array_values(array_diff(array_map('nv_norm', NV_TOPS), [$P['top']['text']])), mt_rand(0, 8), 2);
    if (!$alt['end']) $alt['end'] = array_slice(array_values(array_diff(array_map('nv_norm', NV_ENDS), [$P['end']['text']])), mt_rand(0, 5), 2);
    if (!$alt['tips']) $alt['tips'] = ['উপরের লেখাটা প্রথম ফ্রেম থেকেই দেখাও — ঢোকার অ্যানিমেশন ছাড়া', 'ভিডিও ১০৮০×১৯২০ মাপে এক্সপোর্ট করো, পুরো স্ক্রিন ভরবে', 'শেষের লেখায় দর্শককে উত্তর কমেন্ট করতে বলো'];
    $body = "🎮 গেম: {$g}\n   ↳ {$P['game']['why']}\n\n"
        . "⬆️ উপরের লেখা (পুরো ভিডিও জুড়ে):\n   ⭐ {$P['top']['text']}\n   ↳ {$P['top']['why']}\n" . implode('', array_map(fn ($t) => "   • {$t}\n", $alt['top'])) . "\n"
        . "🎵 শেষের বিটের লেখা:\n   ⭐ {$P['end']['text']}\n   ↳ {$P['end']['why']}\n" . implode('', array_map(fn ($t) => "   • {$t}\n", $alt['end'])) . "\n"
        . "💡 টিপস:\n" . implode('', array_map(fn ($t) => "   • {$t}\n", $alt['tips']));
    return ['title' => "🎬 পরের ভিডিও: {$g} · {$P['top']['text']}", 'body' => trim($body), 'alt' => $alt];
}

// ───────────── 🎮 one card per game (the owner picks any card and makes that video) ─────────────
const NV_MY_GAMES = ['player kick', 'cup kick', 'club kick', 'action kick'];
function nv_games(): array
{
    $g = array_values(array_unique(array_filter(array_map(fn ($x) => mb_strtolower(trim((string) $x)), (array) (nv_cfg()['games'] ?? NV_MY_GAMES)))));
    return $g ?: NV_MY_GAMES;
}
/** which game a video is (Auto Upload's "about" starts with the game) */
function nv_game_of(array $v): string
{
    $id = function_exists('bp_game') ? bp_game((string) ($v['about'] ?? '')) : '';
    return $id !== '' && function_exists('tg_games') ? mb_strtolower(tg_games()[$id][0]) : mb_strtolower(trim(explode(' — ', (string) ($v['about'] ?? ''))[0]));
}
/** texts compared without dots / emojis / spaces ("LAST SECOND..." = "LAST SECOND…") */
function nv_key(string $t): string { return preg_replace('/[^A-Z0-9]/', '', mb_strtoupper($t)); }

/** 🔎 which idea a new video is: the TOP/END text read from its pictures (the texts he copied) decide — first among the ideas he marked
 *  "video ready" (they wait in the history), then the cards; without readable texts: his "ready" idea of the same game, else that game's card,
 *  else the one card marked. The game itself (for the numbers) comes from the pictures when they are sure, never from the texts.
 *  Returns ['hist' => at of a waiting idea] (nothing to renew) or ['game' => card to renew]. */
function nv_match(array $v, array $C, array $H): ?array
{
    $top = nv_key((string) ($v['seen_top'] ?? '')); $end = nv_key((string) ($v['seen_end'] ?? ''));
    $same = fn ($x) => ($top !== '' && nv_key((string) $x['top']) === $top) || ($end !== '' && nv_key((string) $x['end']) === $end);
    $wait = array_values(array_filter($H, fn ($x) => !empty($x['ready']) && empty($x['video']) && (int) $x['ready'] > time() - 3 * 86400));
    foreach ($wait as $x) if ($same($x)) return ['hist' => (int) $x['at'], 'how' => 'text'];
    foreach ($C as $g => $c) if ($same($c)) return ['game' => $g, 'how' => 'text'];
    $vg = nv_game_of($v);
    foreach (array_reverse($wait) as $x) if (($x['game'] ?? '') === $vg) return ['hist' => (int) $x['at'], 'how' => 'game'];
    if (isset($C[$vg])) return ['game' => $vg, 'how' => 'game'];
    $made = array_keys(array_filter($C, fn ($c) => !empty($c['made'])));
    return count($made) === 1 ? ['game' => $made[0], 'how' => 'made'] : null;
}

/** the game's own line: how it usually does */
function nv_game_info(string $game): array
{
    $T = (array) (gb_load('learn')['topics'] ?? []); $x = $T[$game] ?? null; $n = (int) ($x['n'] ?? 0);
    if (!$x) return ['text' => $game, 'why' => 'এখনো এই গেমের ভিডিওর হিসাব নেই — বানালে বোঝা যাবে', 'score' => 0.0, 'test' => true];
    if ($n < 3) return ['text' => $game, 'why' => 'মাত্র ' . $n . 'টা ভিডিও — আরও কয়েকটা দেখে বোঝা যাবে', 'score' => (float) $x['avg'], 'test' => true];
    return ['text' => $game, 'why' => 'সাধারণত ' . $x['avg'] . ' গুণ চলে (' . $n . 'টা ভিডিও)', 'score' => (float) $x['avg'], 'test' => false];
}

/** best game first; games without enough videos after */
function nv_cards(): array
{
    $C = gb_load('nv_cards', []);
    $I = []; foreach (array_keys($C) as $g) $I[$g] = nv_game_info($g); $O = array_flip(nv_games());
    uksort($C, fn ($a, $b) => ($I[$a]['test'] <=> $I[$b]['test']) ?: ($I[$b]['score'] <=> $I[$a]['score']) ?: (($O[$a] ?? 99) <=> ($O[$b] ?? 99)));
    return $C;
}

/** the untested texts in the order to try them: the AI ranks them once a day (with the strong model) from what worked on this channel; without AI the list order */
function nv_rank(string $kind): array
{
    $bank = array_map('nv_norm', $kind === 'top' ? NV_TOPS : NV_ENDS);
    $R = (array) (gb_load('nv_rank', [])[$kind] ?? []);
    return array_values(array_unique(array_merge(array_values(array_intersect($R, $bank)), $bank)));
}
function nv_rank_refresh(bool $force = false): bool
{
    $R = gb_load('nv_rank', []);
    if (!$force && (int) ($R['at'] ?? 0) > time() - 86400) return false;
    if (!function_exists('ag_text')) return false;
    $L = gb_load('learn'); $row = fn ($S) => implode(' | ', array_map(fn ($t, $x) => $t . ' (' . ($x['score'] ?? '?') . 'x, ' . ($x['n'] ?? 0) . ' videos)', array_keys(array_slice((array) $S, 0, 8, true)), array_values(array_slice((array) $S, 0, 8, true))));
    $yt = function_exists('vt_winners_text') ? vt_winners_text() : '';
    if (function_exists('ag_tag')) ag_tag('next_video');
    $r = ag_text('You rank hook texts for a YouTube Shorts / Facebook / Instagram creator. His videos: short football puzzles (cartoon players kick balls at a golden trophy; only one ball knocks it over; the answer is never shown). '
        . 'A TOP text sits over the whole video (it must stop the scroll in the first second and make people watch to the end); an END text sits on the final beat (it must make people comment or rewatch). '
        . 'Rank EVERY given text from most to least likely to get views on THIS channel, judging by what already worked for him. Use only the given texts, exactly as written. Reply ONLY with JSON {"top":[...all top texts in order...],"end":[...all end texts in order...]}',
        "TOP texts to rank: " . implode(' | ', array_map('nv_norm', NV_TOPS)) . "\nEND texts to rank: " . implode(' | ', array_map('nv_norm', NV_ENDS))
        . "\n\nWhat worked (TOP texts on his videos, x = how many times a normal video): " . ($row($L['hooks'] ?? []) ?: 'not enough data yet')
        . "\nWhat worked (END texts): " . ($row($L['ends'] ?? []) ?: 'not enough data yet') . ($yt !== '' ? "\nHis best titles: " . mb_substr($yt, 0, 1200) : ''), 900, true);
    $j = isset($r['text']) && function_exists('bp_json') ? bp_json($r['text']) : null;
    if (!is_array($j)) { gb_store('nv_rank', ['at' => time() - 86400 + 3 * 3600] + $R); return false; }   // try again in 3 hours
    $R = ['at' => time()];
    foreach (['top' => NV_TOPS, 'end' => NV_ENDS] as $k => $bank) $R[$k] = array_values(array_intersect(array_map('nv_norm', (array) ($j[$k] ?? [])), array_map('nv_norm', $bank)));
    gb_store('nv_rank', $R);
    return true;
}

/** the ONE text for a card: the best proven one not on another card; if none is left, the best-ranked untested one (failed ones are never tried again) */
function nv_pick(array $stats, string $kind, array $avoid, array $exclude = []): array
{
    $no = array_merge($avoid, $exclude);
    $proven = array_filter((array) $stats, fn ($x) => ($x['n'] ?? 0) >= 2 && ($x['score'] ?? 0) >= 1.2);
    uasort($proven, fn ($a, $b) => ($b['score'] <=> $a['score']) ?: ($b['n'] <=> $a['n']));
    foreach ($proven as $t => $x) if (!in_array($t, $no, true)) return ['text' => $t, 'why' => 'প্রমাণিত: ' . $x['n'] . 'টা ভিডিওতে সাধারণত ' . $x['score'] . ' গুণ চলেছে', 'test' => false];
    foreach (nv_rank($kind) as $t) if (!in_array($t, $no, true) && (($stats[$t]['n'] ?? 0) < 2)) return ['text' => $t, 'why' => 'পরীক্ষা: যাচাই করা তালিকার সবচেয়ে সম্ভাবনাময় নতুন লেখা', 'test' => true];
    foreach (nv_rank($kind) as $t) if (!in_array($t, $avoid, true)) return ['text' => $t, 'why' => 'পরীক্ষা', 'test' => ($stats[$t]['n'] ?? 0) < 2];
    return ['text' => nv_rank($kind)[0], 'why' => 'পরীক্ষা', 'test' => true];
}

/** new texts for these games' cards (other cards keep theirs; no text is on two cards) */
function nv_refresh(array $games, string $because): array
{
    $other = $because === 'app-new';                                                // the owner asked for different texts
    $C = gb_load('nv_cards', []); $L = gb_load('learn'); $hist = gb_load('nv_hist', []);
    $games = array_values(array_unique(array_filter(array_map('mb_strtolower', $games))));
    $avoidT = []; $avoidE = [];
    foreach ($C as $g => $c) if (!in_array($g, $games, true)) { $avoidT[] = $c['top']; $avoidE[] = $c['end']; }
    foreach (array_slice(array_values(array_filter($hist, fn ($x) => !empty($x['made']))), -6) as $x) { $avoidT[] = $x['top']; $avoidE[] = $x['end']; }   // just made: not again right away
    // best game first, so it gets the best proven text
    usort($games, fn ($a, $b) => (nv_game_info($b)['score']) <=> (nv_game_info($a)['score']));
    $plans = [];
    foreach ($games as $g) {
        $exT = $exE = [];                                                              // a renewed card never gets back the texts it had (just used, or not wanted)
        foreach ($other ? $games : [$g] as $g2) if (isset($C[$g2])) { $exT[] = $C[$g2]['top']; $exE[] = $C[$g2]['end']; }
        $P = ['game' => nv_game_info($g),
            'top' => nv_pick((array) ($L['hooks'] ?? []), 'top', $avoidT, $exT),
            'end' => nv_pick((array) ($L['ends'] ?? []), 'end', $avoidE, $exE)];
        $avoidT[] = $P['top']['text']; $avoidE[] = $P['end']['text']; $plans[$g] = $P;
    }
    $tips = gb_load('nv_tips', []) ?: ['উপরের লেখাটা প্রথম ফ্রেম থেকেই দেখাও — ঢোকার অ্যানিমেশন ছাড়া', 'ভিডিও ১০৮০×১৯২০ মাপে এক্সপোর্ট করো, পুরো স্ক্রিন ভরবে', 'শেষের লেখায় দর্শককে উত্তর কমেন্ট করতে বলো'];
    $now = max([time(), ...array_map(fn ($c) => (int) $c['at'] + 1, array_values($C)), ...array_map(fn ($x) => (int) $x['at'] + 1, $hist)]); $k = 0;   // ids never repeat
    foreach ($plans as $g => $P) {
        $alt = ['top' => [], 'end' => [], 'tips' => $tips];                          // only the 2 texts — no extra options
        $at = $now + $k++;                                                            // each card its own id
        $ex = ['t' => [], 'e' => []];
        foreach ($other ? $games : [$g] as $g2) if (isset($C[$g2])) { $ex['t'][] = $C[$g2]['top']; $ex['e'][] = $C[$g2]['end']; }
        $C[$g] = ['at' => $at, 'g' => $P['game'], 'top' => $P['top']['text'], 'top_test' => $P['top']['test'], 'top_why' => $P['top']['why'],
            'end' => $P['end']['text'], 'end_test' => $P['end']['test'], 'end_why' => $P['end']['why'], 'alt' => $alt, 'because' => $because,
            'think' => ['since' => time(), 'ex' => $ex]];                               // 🤔 the agent thinks first; the texts above are only the fallback
    }
    gb_store('nv_cards', $C);
    return array_keys($plans);
}

/** 🤔 what the agent looks at before it chooses: every game's numbers, how each top / end text did, this game's last videos, the best titles */
function nv_brief(array $games, array $C): string
{
    $L = gb_load('learn'); $out = [];
    $T = (array) ($L['topics'] ?? []);
    $out[] = 'GAMES (score 1.0 = a normal video of the channel, median): ' . implode(' | ', array_map(fn ($g, $x) => "{$g} {$x['avg']}x ({$x['n']} videos)", array_keys($T), array_values($T)));
    $row = function ($S) { $o = []; foreach ((array) $S as $t => $x) $o[] = "\"{$t}\" " . ($x['score'] ?? '?') . 'x in ' . ($x['n'] ?? 0) . ' videos (best ' . ($x['best'] ?? '?') . 'x, typical ' . ($x['views'] ?? 0) . ' views)'; return $o ? '- ' . implode("\n- ", $o) : '(none yet)'; };
    $out[] = "TOP texts already used on his videos and how they did:\n" . $row($L['hooks'] ?? []);
    $out[] = "END texts already used and how they did:\n" . $row($L['ends'] ?? []);
    if (function_exists('gb_scored') && function_exists('bp_list')) {
        $sc = []; foreach (gb_scored() as $p) $sc[$p['id']] = (float) $p['score'];
        foreach ($games as $g) {
            $rows = [];
            foreach (array_reverse(bp_list()) as $v) {
                if (nv_game_of($v) !== $g || (($v['seen_top'] ?? '') === '' && ($v['seen_end'] ?? '') === '')) continue;
                $xs = []; foreach ((array) ($v['posts'] ?? []) as $p) if (isset($sc[$p['id'] ?? ''])) $xs[] = $sc[$p['id']];
                $rows[] = '"' . ($v['seen_top'] ?: '-') . '" / "' . ($v['seen_end'] ?: '-') . '" → ' . ($xs ? round(gb_med($xs), 2) . 'x' : 'no numbers yet');
                if (count($rows) >= 8) break;
            }
            $out[] = "LAST VIDEOS OF " . strtoupper($g) . " (top / end → score):\n" . ($rows ? '- ' . implode("\n- ", $rows) : '(none with readable texts yet)');
        }
    }
    if (function_exists('vt_winners_text') && ($w = vt_winners_text()) !== '') $out[] = mb_substr($w, 0, 1500);
    $now = []; foreach ($C as $g => $c) if (!in_array($g, $games, true) && empty($c['think'])) $now[] = "{$g}: \"{$c['top']}\" / \"{$c['end']}\"";
    if ($now) $out[] = 'ON THE OTHER CARDS RIGHT NOW (never use these): ' . implode(' | ', $now);
    $made = array_slice(array_values(array_filter(gb_load('nv_hist', []), fn ($x) => !empty($x['made']))), -6);
    if ($made) $out[] = 'JUST MADE (do not give again right away): ' . implode(' | ', array_map(fn ($x) => "\"{$x['top']}\" / \"{$x['end']}\"", $made));
    return implode("\n\n", $out);
}

/** 🤔 the agent thinks about the waiting cards (one strong-model call for all of them) and, after at least 1 minute, shows them */
function nv_think(): array
{
    $C = gb_load('nv_cards', []); $wait = array_keys(array_filter($C, fn ($c) => !empty($c['think'])));
    if (!$wait) return [];
    if ((int) (setting_get('nv_think_until') ?? 0) > time()) return [];             // another tick is thinking
    $log = [];
    $todo = array_values(array_filter($wait, fn ($g) => !isset($C[$g]['think']['res']) && empty($C[$g]['think']['fail'])));
    if ($todo && function_exists('ag_text')) {
        setting_set('nv_think_until', (string) (time() + 240));
        if (function_exists('ag_tag')) ag_tag('next_video');
        $ex = []; foreach ($todo as $g) $ex[$g] = $C[$g]['think']['ex'] ?? ['t' => [], 'e' => []];
        $exLine = implode("\n", array_map(fn ($g) => "- {$g}: not \"" . implode('", "', array_merge($ex[$g]['t'], $ex[$g]['e'])) . '" (just used / not wanted)', array_keys(array_filter($ex, fn ($x) => array_filter(array_merge($x['t'], $x['e']))))));
        $r = ag_text('You are the growth agent of a YouTube Shorts / Facebook / Instagram creator. His videos are short football puzzles: cartoon players kick balls at a golden trophy, only one ball knocks it over, the answer is NEVER shown. '
            . 'He puts a big TOP text over the whole video (it must stop the scroll in the first second and make people watch to the end) and a big END text on the final beat (it must make people comment or watch again). '
            . 'For EACH game below choose the ONE best top text and the ONE best end text for his NEXT video of that game. Think it through like an expert before you choose: which texts really got views on his channel (and in which game), which failed, '
            . 'what fits this game, what the audience has not seen too often lately. Prefer proven winners; a new idea only when it is clearly strong (same style: English, CAPITAL letters, 1-5 words, may end with … ? or one emoji, family friendly, never reveals the answer). '
            . 'Never give the same text to two games, never a text listed as on another card or just made. '
            . 'Reply ONLY with JSON {"games":{"<game exactly as given>":{"top":"...","end":"...","why":"one short sentence in simple Bengali (বাংলা): why these two, based on his numbers"}}}',
            nv_brief($todo, $C) . "\n\nCHOOSE FOR: " . implode(', ', $todo) . ($exLine ? "\nAND NOT:\n{$exLine}" : ''), 1800, true);
        $j = isset($r['text']) && function_exists('bp_json') ? bp_json($r['text']) : null;
        $C = gb_load('nv_cards', []);                                                   // fresh (the call took a while)
        $taken = []; foreach ($C as $g => $c) if (!in_array($g, $todo, true)) { $taken[] = nv_key($c['top']); $taken[] = nv_key($c['end']); }
        foreach (array_slice(array_values(array_filter(gb_load('nv_hist', []), fn ($x) => !empty($x['made']))), -6) as $x) { $taken[] = nv_key($x['top']); $taken[] = nv_key($x['end']); }
        $ok = function ($t, $g, $w) use (&$taken, $ex) {
            $t = nv_norm(mb_substr((string) $t, 0, 60)); $k = nv_key($t); $words = count(preg_split('/\s+/u', trim($t)));
            if ($t === '' || $k === '' || $words > 6 || mb_strlen($t) > 40 || in_array($k, $taken, true) || in_array($k, array_map('nv_key', $ex[$g][$w] ?? []), true)) return null;
            $taken[] = $k; return $t;
        };
        foreach ($todo as $g) {
            if (!isset($C[$g]['think'])) continue;
            $x = null; foreach ((array) ($j['games'] ?? []) as $k => $v) if (mb_strtolower(trim((string) $k)) === $g) $x = $v;
            $top = is_array($x) ? $ok($x['top'] ?? '', $g, 't') : null; $end = is_array($x) ? $ok($x['end'] ?? '', $g, 'e') : null;
            if ($top === null && $end === null) { $C[$g]['think']['fail'] = isset($r['error']) ? (string) $r['error'] : 'no usable answer'; $log[] = "🤔 {$g}: the agent gave no usable texts — the numbers' choice is used"; continue; }
            $C[$g]['think']['res'] = ['top' => $top, 'end' => $end, 'why' => mb_substr(trim((string) ($x['why'] ?? '')), 0, 220)];
            $log[] = "🤔 {$g}: the agent chose " . ($top ?? '(numbers)') . ' / ' . ($end ?? '(numbers)');
        }
        gb_store('nv_cards', $C); setting_set('nv_think_until', '0');
    }
    // show the cards whose thinking is done (and at least 1 minute has passed); no AI at all → the numbers' choice after 1 minute
    $C = gb_load('nv_cards', []); $L = gb_load('learn'); $hist = gb_load('nv_hist', []); $done = [];
    $proven = fn ($S, $t) => isset($S[$t]) && ($S[$t]['n'] ?? 0) >= 2 && ($S[$t]['score'] ?? 0) >= 1.2;
    foreach ($C as $g => &$c) {
        if (empty($c['think']) || time() - (int) $c['think']['since'] < 60) continue;
        $res = $c['think']['res'] ?? null;
        if (!$res && empty($c['think']['fail']) && function_exists('ag_text') && time() - (int) $c['think']['since'] < 600) continue;   // still thinking (up to 10 minutes)
        if ($res) {
            if ($res['top'] !== null) { $c['top'] = $res['top']; $c['top_test'] = !$proven($L['hooks'] ?? [], $res['top']); $c['top_why'] = 'agent'; }
            if ($res['end'] !== null) { $c['end'] = $res['end']; $c['end_test'] = !$proven($L['ends'] ?? [], $res['end']); $c['end_why'] = 'agent'; }
            $c['why_ai'] = $res['why'];
        } else $c['why_ai'] = '';
        $c['thought'] = time() - (int) $c['think']['since'];
        unset($c['think']);
        $hist[] = ['at' => (int) $c['at'], 'game' => $g, 'top' => $c['top'], 'end' => $c['end'], 'because' => (string) ($c['because'] ?? ''), 'title' => '🎬 ' . ucwords($g) . ' · ' . $c['top'],
            'body' => '', 'alt' => $c['alt'] ?? [], 'why_game' => $c['g']['why'] ?? '', 'why_ai' => $c['why_ai'], 'by' => $res ? 'agent' : 'numbers'];
        $done[] = $g;
    }
    unset($c);
    if (!$done) return $log;
    // a text the numbers chose may now clash with one the agent chose for another card → that one is picked again
    foreach ($done as $g) foreach (['top' => 'hooks', 'end' => 'ends'] as $w => $st) {
        if (($C[$g][$w . '_why'] ?? '') === 'agent') continue;
        $others = []; foreach ($C as $g2 => $c2) if ($g2 !== $g) $others[] = $c2[$w];
        if (!in_array(nv_key($C[$g][$w]), array_map('nv_key', $others), true)) continue;
        $P = nv_pick((array) ($L[$st] ?? []), $w, $others);
        $C[$g][$w] = $P['text']; $C[$g][$w . '_test'] = $P['test'];
        foreach ($hist as &$h) if ((int) $h['at'] === (int) $C[$g]['at']) $h[$w] = $P['text'];
        unset($h);
    }
    gb_store('nv_cards', $C); gb_store('nv_hist', array_slice($hist, -80));
    $M = nv_note($done);
    if (nv_cfg()['on'] && function_exists('ph_state')) { $s = ph_state(); ph_event($s, ['lvl' => 'idea', 'title' => $M['title'], 'body' => $M['body'], 'key' => 'nv'], true); ph_save($s); }
    $log[] = '🎬 ideas ready after thinking: ' . implode(', ', $done);
    return $log;
}

/** the notification: every card in one message, new ones marked 🆕 */
function nv_note(array $fresh): array
{
    $C = nv_cards(); $lines = []; $i = 0;
    foreach ($C as $g => $c) $lines[] = (in_array($g, $fresh, true) && count($fresh) < count($C) ? '🆕 ' : ($i++ === 0 && !nv_game_info($g)['test'] ? '⭐ ' : '• ')) . ucwords($g) . ': ' . $c['top'] . ' → ' . $c['end'];
    $bn = fn ($n) => strtr((string) $n, ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯']);
    $title = count($fresh) === 1 && count($C) > 1 ? '🎬 নতুন আইডিয়া: ' . ucwords($fresh[0]) . ' · ' . $C[$fresh[0]]['top'] : '🎬 ' . $bn(count($C)) . 'টা গেমের আইডিয়া রেডি';
    return ['title' => $title, 'body' => implode("\n", $lines) . "\n\nযেটা ইচ্ছা তুলে বানাও — অ্যাপের 🎬 আইডিয়া ট্যাবে কপি করো"];
}

/** makes new ideas and sends them to the app: one game (if named) or all the games */
function nv_send(string $because = '', string $game = '', bool $push = true): array
{
    $games = $game !== '' ? [mb_strtolower($game)] : nv_games();
    $fresh = nv_refresh($games, $because);                                             // the agent thinks now; the notification comes when it is done (1-2 minutes)
    $C = gb_load('nv_cards', []);
    return ['title' => '🤔 the agent is thinking about new ideas for: ' . implode(', ', array_map('ucwords', $fresh)), 'body' => 'They arrive in the app (with a notification) in 1-2 minutes.', 'alt' => $C[$fresh[0]]['alt'] ?? []];
}

/** the cards exist for every game (made quietly when missing) */
function nv_ensure(): void
{
    if ((int) (setting_get('nv_ver') ?? 0) < 2) { setting_set('nv_ver', '3'); nv_refresh(nv_games(), 'v2'); return; }
    if ((int) (setting_get('nv_ver') ?? 0) < 3) {                                    // once: cards he marked "making" earlier = ready → new ideas now
        setting_set('nv_ver', '3');
        foreach (gb_load('nv_cards', []) as $c) if (!empty($c['made'])) nv_made('nv' . (int) $c['at']);
    }   // once: every card picked again the careful way (2 texts only)
    $C = gb_load('nv_cards', []);
    $miss = array_values(array_filter(nv_games(), fn ($g) => !isset($C[$g])));
    if ($miss) nv_refresh($miss, 'start');
}

/** the owner says he is making this card's video (or undoes it) */
function nv_made(string $id, bool $on = true): bool
{
    $at = (int) substr($id, 2); $C = gb_load('nv_cards', []); $hit = false;
    if ($on) foreach ($C as $g => $c) if ((int) $c['at'] === $at) {
        if (!empty($c['think'])) return false;                                          // not shown yet                 // ✅ the owner says the video is ready → this idea waits for its video in the history, a new idea comes now
        $h = gb_load('nv_hist', []);
        foreach ($h as &$x) if ((int) $x['at'] === $at) { $x['made'] = time(); $x['ready'] = time(); }
        unset($x); gb_store('nv_hist', $h);
        nv_refresh([$g], 'ready');
        return true;
    }
    foreach ($C as &$c) if ((int) $c['at'] === $at) { $c['made'] = $on ? time() : 0; $hit = true; }
    unset($c); gb_store('nv_cards', $C);
    $h = gb_load('nv_hist', []);
    foreach ($h as &$x) if ((int) $x['at'] === $at) { if ($on) $x['made'] = time(); else unset($x['made']); $hit = true; }
    unset($x); gb_store('nv_hist', $h);
    return $hit;
}

/** every tick: a new video came into Auto Upload → only that game's card gets new texts (at most every 15 minutes) */
function nv_tick(): array
{
    if (!function_exists('bp_list')) return [];
    $think = nv_think();                                                                // 🤔 waiting cards: think, then show
    if (!nv_cfg()['on']) return $think;
    return array_merge($think, nv_tick_new());
}
function nv_tick_new(): array
{
    $first = empty(gb_load('nv_rank', [])['top']); $log = [];
    if (nv_rank_refresh()) {
        $log[] = '🎬 next video: untested texts ranked again';
        if ($first) {   // the very first ranking: cards still holding an untested text (and not being made) get the best-ranked one now
            $re = array_keys(array_filter(gb_load('nv_cards', []), fn ($c) => empty($c['made']) && (!empty($c['top_test']) || !empty($c['end_test']))));
            if ($re) nv_refresh($re, 'ranked');
        }
    }
    $done = gb_load('nv_done', []); $new = [];
    foreach (bp_list() as $v) if (!isset($done[$v['id']]) && (int) ($v['added'] ?? 0) > time() - 86400 && (!empty($v['seen']) || (int) ($v['added'] ?? 0) < time() - 1800)) $new[] = $v;
    if (!$new) return $log;
    if (time() - (int) (setting_get('nv_last') ?? 0) < 900) return $log;
    foreach ($new as $v) $done[$v['id']] = time();
    foreach ($done as $id => $t) if ($t < time() - 7 * 86400) unset($done[$id]);
    gb_store('nv_done', $done); setting_set('nv_last', (string) time());
    $C = gb_load('nv_cards', []);
    if (!$C) { $M = nv_send((string) end($new)['id']); return ['🎬 ideas for every game sent: ' . $M['title']]; }
    $games = []; $H = gb_load('nv_hist', []);
    foreach ($new as $v) {
        $m = nv_match($v, $C, $H); if (!$m) continue;
        $at = $m['hist'] ?? (int) $C[$m['game']]['at'];
        foreach ($H as &$h) if ((int) $h['at'] === $at) { $h['made'] = $h['made'] ?? time(); $h['video'] = $v['id']; $h['matched'] = $m['how']; }
        unset($h);
        if (isset($m['game'])) $games[] = $m['game'];                                   // a waiting "ready" idea: its card was already renewed
        else $log[] = '🎬 video ' . $v['id'] . ' = the idea marked ready (' . $m['how'] . ')';
    }
    gb_store('nv_hist', $H);
    $games = array_values(array_unique($games));
    if (!$games) return $log;
    $fresh = nv_refresh($games, (string) end($new)['id']);
    return array_merge($log, ['🤔 new video → the agent thinks about: ' . implode(', ', $fresh)]);
}
