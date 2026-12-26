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
function nv_game_of(array $v): string { return mb_strtolower(trim(explode(' — ', (string) ($v['about'] ?? ''))[0])); }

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

/** AI: 2 more top + 2 more end texts for each new card, and 3 tips (one call for all) */
function nv_alts(array $plans): array
{
    $out = ['games' => [], 'tips' => []];
    $L = gb_load('learn'); $topList = array_slice(array_keys((array) ($L['hooks'] ?? [])), 0, 5); $endList = array_slice(array_keys((array) ($L['ends'] ?? [])), 0, 5);
    if (function_exists('ag_text')) {
        if (function_exists('ag_tag')) ag_tag('next_video');
        $lines = implode("\n", array_map(fn ($g, $P) => "- {$g}: top \"{$P['top']['text']}\", end \"{$P['end']['text']}\"", array_keys($plans), array_values($plans)));
        $r = ag_text('You help a YouTube Shorts creator plan his next short football puzzle videos (cartoon players kick balls at a golden trophy; only one ball knocks it over; the answer is not shown). '
            . 'He puts a big TOP text over the whole video (like "MOMENT BEFORE SHOCK") and a big END text on the final beat (like "UNSOLVABLE"). Texts: English, CAPITAL letters, 2-5 words, family friendly, never reveal the answer, make people comment. Never repeat a text between games. '
            . 'Reply ONLY with JSON {"games":{"<game name exactly as given>":{"top":["2 more top texts in the same spirit as its chosen one"],"end":["2 more end texts"]}},"tips":["3 short tips in simple Bengali (বাংলা): how to make the first second grab attention, where/how big to put the texts, how to get comments"]}',
            "Games and their chosen texts:\n{$lines}\nTop texts that did well before: " . implode(' | ', $topList) . "\nEnd texts that did well before: " . implode(' | ', $endList), 900);
        $j = isset($r['text']) && function_exists('bp_json') ? bp_json($r['text']) : null;
        $clean = fn ($a) => array_slice(array_values(array_filter(array_map(fn ($x) => nv_norm(mb_substr((string) $x, 0, 120)), (array) $a))), 0, 2);
        if (is_array($j)) {
            foreach ((array) ($j['games'] ?? []) as $g => $x) $out['games'][mb_strtolower(trim((string) $g))] = ['top' => $clean($x['top'] ?? []), 'end' => $clean($x['end'] ?? [])];
            $out['tips'] = array_slice(array_values(array_filter(array_map(fn ($x) => mb_substr(trim((string) $x), 0, 160), (array) ($j['tips'] ?? [])))), 0, 3);
        }
    }
    return $out;
}

/** new texts for these games' cards (other cards keep theirs; no text is on two cards) */
function nv_refresh(array $games, string $because): array
{
    $C = gb_load('nv_cards', []); $L = gb_load('learn'); $hist = gb_load('nv_hist', []);
    $games = array_values(array_unique(array_filter(array_map('mb_strtolower', $games))));
    $avoidT = []; $avoidE = [];
    foreach ($C as $g => $c) if (!in_array($g, $games, true)) { $avoidT[] = $c['top']; $avoidE[] = $c['end']; }
    // best game first, so it gets the best proven text
    usort($games, fn ($a, $b) => (nv_game_info($b)['score']) <=> (nv_game_info($a)['score']));
    $plans = [];
    foreach ($games as $g) {
        $mine = array_values(array_filter($hist, fn ($x) => ($x['game'] ?? '') === $g));
        $P = ['game' => nv_game_info($g),
            'top' => nv_choose((array) ($L['hooks'] ?? []), NV_TOPS, 0.35, array_slice(array_column($mine, 'top'), -3), $avoidT),
            'end' => nv_choose((array) ($L['ends'] ?? []), NV_ENDS, 0.35, array_slice(array_column($mine, 'end'), -3), $avoidE)];
        $avoidT[] = $P['top']['text']; $avoidE[] = $P['end']['text']; $plans[$g] = $P;
    }
    $A = nv_alts($plans);
    $usedT = $avoidT; $usedE = $avoidE;
    if ($A['tips']) gb_store('nv_tips', $A['tips']);
    $tips = gb_load('nv_tips', []) ?: ['উপরের লেখাটা প্রথম ফ্রেম থেকেই দেখাও — ঢোকার অ্যানিমেশন ছাড়া', 'ভিডিও ১০৮০×১৯২০ মাপে এক্সপোর্ট করো, পুরো স্ক্রিন ভরবে', 'শেষের লেখায় দর্শককে উত্তর কমেন্ট করতে বলো'];
    $now = max([time(), ...array_map(fn ($c) => (int) $c['at'] + 1, array_values($C)), ...array_map(fn ($x) => (int) $x['at'] + 1, $hist)]); $k = 0;   // ids never repeat
    foreach ($plans as $g => $P) {
        $alt = ['top' => array_values(array_diff($A['games'][$g]['top'] ?? [], $usedT)), 'end' => array_values(array_diff($A['games'][$g]['end'] ?? [], $usedE))];
        foreach (['top' => NV_TOPS, 'end' => NV_ENDS] as $w => $bank) {          // no AI → 2 from the bank
            $pool = array_values(array_diff(array_map('nv_norm', $bank), $w === 'top' ? $usedT : $usedE, $alt[$w]));
            shuffle($pool); while (count($alt[$w]) < 2 && $pool) $alt[$w][] = array_shift($pool);
            if ($w === 'top') $usedT = array_merge($usedT, $alt[$w]); else $usedE = array_merge($usedE, $alt[$w]);
        }
        $alt['tips'] = $tips;
        $at = $now + $k++;                                                            // each card its own id
        $C[$g] = ['at' => $at, 'g' => $P['game'], 'top' => $P['top']['text'], 'top_test' => $P['top']['test'], 'top_why' => $P['top']['why'],
            'end' => $P['end']['text'], 'end_test' => $P['end']['test'], 'end_why' => $P['end']['why'], 'alt' => $alt, 'because' => $because];
        $hist[] = ['at' => $at, 'game' => $g, 'top' => $P['top']['text'], 'end' => $P['end']['text'], 'because' => $because, 'title' => '🎬 ' . ucwords($g) . ' · ' . $P['top']['text'],
            'body' => '', 'alt' => $alt, 'why_game' => $P['game']['why']];
    }
    gb_store('nv_cards', $C); gb_store('nv_hist', array_slice($hist, -80));
    return array_keys($plans);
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
    $fresh = nv_refresh($games, $because);
    $M = nv_note($fresh);
    if ($push && function_exists('ph_state')) { $s = ph_state(); ph_event($s, ['lvl' => 'idea', 'title' => $M['title'], 'body' => $M['body'], 'key' => 'nv'], true); ph_save($s); }
    $C = gb_load('nv_cards', []);
    return $M + ['alt' => $C[$fresh[0]]['alt'] ?? []];
}

/** the cards exist for every game (made quietly when missing) */
function nv_ensure(): void
{
    $C = gb_load('nv_cards', []);
    $miss = array_values(array_filter(nv_games(), fn ($g) => !isset($C[$g])));
    if ($miss) nv_refresh($miss, 'start');
}

/** the owner says he is making this card's video (or undoes it) */
function nv_made(string $id, bool $on = true): bool
{
    $at = (int) substr($id, 2); $C = gb_load('nv_cards', []); $hit = false;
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
    if (!nv_cfg()['on'] || !function_exists('bp_list')) return [];
    $done = gb_load('nv_done', []); $new = [];
    foreach (bp_list() as $v) if (!isset($done[$v['id']]) && (int) ($v['added'] ?? 0) > time() - 86400 && (!empty($v['seen']) || (int) ($v['added'] ?? 0) < time() - 1800)) $new[] = $v;
    if (!$new) return [];
    if (time() - (int) (setting_get('nv_last') ?? 0) < 900) return [];
    foreach ($new as $v) $done[$v['id']] = time();
    foreach ($done as $id => $t) if ($t < time() - 7 * 86400) unset($done[$id]);
    gb_store('nv_done', $done); setting_set('nv_last', (string) time());
    $C = gb_load('nv_cards', []);
    if (!$C) { $M = nv_send((string) end($new)['id']); return ['🎬 ideas for every game sent: ' . $M['title']]; }
    $games = array_values(array_unique(array_filter(array_map('nv_game_of', $new), fn ($g) => isset($C[$g]))));
    if (!$games) $games = array_keys(array_filter($C, fn ($c) => !empty($c['made'])));   // game not readable → the card he said he is making
    if (!$games) return [];
    $fresh = nv_refresh($games, (string) end($new)['id']);
    foreach ($fresh as $g) { $C2 = gb_load('nv_cards', []); $C2[$g]['made'] = 0; gb_store('nv_cards', $C2); }
    $M = nv_note($fresh);
    if (function_exists('ph_state')) { $s = ph_state(); ph_event($s, ['lvl' => 'idea', 'title' => $M['title'], 'body' => $M['body'], 'key' => 'nv'], true); ph_save($s); }
    return ['🎬 new idea sent: ' . $M['title']];
}
