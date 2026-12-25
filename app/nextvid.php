<?php
// 🎬 Next video plan: after each new video comes into Auto Upload, the owner's FFT Pahara app gets a message:
//    which game to make next, the TOP text (the hook banner over the whole video, like "MOMENT BEFORE SHOCK"),
//    the END text (on the final beat, like "UNSOLVABLE"), and a few tips — chosen from this channel's own numbers
//    (Growth Brain: games, top texts, end texts), with some new ideas tested now and then so nothing is judged on 1-2 videos.
//    The owner puts the texts on the video in his editing app; Auto Upload reads them back from the frames (seen_top / seen_end).

/** ideas to test (the owner's style: big words, few of them) */
const NV_TOPS = ['MOMENT BEFORE SHOCK', 'MOMENT BEFORE TWIST', 'MOMENT BEFORE WIN', 'LAST SECOND…', 'SO CLOSE…', 'WAIT FOR THE END…', 'ONLY 1% SEE IT', 'WHO HITS THE TROPHY?',
    'PICK A NUMBER', 'DON\'T BLINK', 'ONE BALL WINS', 'WATCH THE TROPHY', 'CAN YOU GUESS?', 'THE LUCKIEST KICK', 'NOBODY SAW THIS COMING'];
const NV_ENDS = ['UNSOLVABLE', 'DID YOU SEE IT?', 'WHO WAS IT? 👇', 'COMMENT THE NUMBER', 'NO ONE GUESSED', 'WATCH AGAIN 👀', 'IMPOSSIBLE', 'TOO FAST?', 'YOU MISSED IT', 'RIGHT OR WRONG?'];
const NV_GAMES = ['player kick', 'cup kick', 'club kick', 'action kick', 'hero kick', 'number kick'];

function nv_cfg(): array { $c = json_decode((string) (setting_get('nv_cfg') ?? ''), true); return array_merge(['on' => true], is_array($c) ? $c : []); }
function nv_norm(string $t): string { return mb_strtoupper(trim(preg_replace('/\s+/u', ' ', $t))); }

/** pick = mostly the best (proven), sometimes a test (so new things get a fair chance) */
function nv_choose(array $stats, array $bank, float $explore, array $recent): array
{
    $proven = array_filter($stats, fn ($x) => ($x['n'] ?? 0) >= 2 && ($x['score'] ?? 0) >= 1.1);
    uasort($proven, fn ($a, $b) => $b['score'] <=> $a['score']);
    if ($proven && mt_rand(1, 100) > $explore * 100) {
        $k = array_key_first($proven); $x = $proven[$k];
        return ['text' => $k, 'why' => 'প্রমাণিত: ' . $x['n'] . 'টা ভিডিওতে সাধারণত ' . $x['score'] . ' গুণ চলেছে', 'test' => false];
    }
    $fresh = array_values(array_filter($bank, fn ($t) => !isset($stats[nv_norm($t)]) || ($stats[nv_norm($t)]['n'] ?? 0) < 2));
    $fresh = array_values(array_filter($fresh, fn ($t) => !in_array(nv_norm($t), $recent, true))) ?: $fresh ?: $bank;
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

/** makes the plan and sends it to the app (and keeps it for the panel) */
function nv_send(string $because = '', string $game = '', bool $push = true): array
{
    $P = nv_plan();
    if ($game !== '') { $T = (array) (gb_load('learn')['topics'] ?? []); $P['game'] = ['text' => $game, 'why' => 'তুমি এটা চেয়েছ' . (isset($T[$game]) ? ' · সাধারণত ' . $T[$game]['avg'] . ' গুণ চলে (' . $T[$game]['n'] . 'টা ভিডিও)' : ''), 'test' => false]; }
    $M = nv_message($P);
    if ($push && function_exists('ph_state')) { $s = ph_state(); ph_event($s, ['lvl' => 'idea', 'title' => $M['title'], 'body' => $M['body'], 'key' => 'nv'], true); ph_save($s); }
    $h = gb_load('nv_hist', []); $h[] = ['at' => time(), 'game' => $P['game']['text'], 'top' => $P['top']['text'], 'end' => $P['end']['text'], 'because' => $because, 'title' => $M['title'], 'body' => $M['body'], 'alt' => $M['alt'], 'why_game' => $P['game']['why']];
    gb_store('nv_hist', array_slice($h, -60));
    return $M;
}

/** every tick: a new video came into Auto Upload (and was looked at) → the plan for the next one (at most every 15 minutes) */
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
    $M = nv_send((string) end($new)['id']);
    return ['🎬 next video plan sent: ' . $M['title']];
}
