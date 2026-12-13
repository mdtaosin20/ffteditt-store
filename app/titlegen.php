<?php
// 🏷 Title Generator: hook titles for YouTube Shorts for a world-wide (English) audience — any game, as many as you like.
// ✨ With the AI key (YouTube Manager → AI Replies) the AI writes them; without it a big built-in mix of hooks is used.
// ⭐ Saved titles go first into the Auto Shorts videos of that game (each used once).

function tg_games(): array
{
    return [
        'cupkick'    => ['Cup Kick',    'country flag balls',                     ['flag', 'country', 'ball'],   'Which country'],
        'herokick'   => ['Hero Kick',   'cartoon heroes holding country flags',   ['hero', 'flag', 'country'],   'Which country'],
        'numkick'    => ['Number Kick', 'players with a big number on the shirt', ['number', 'player', 'shirt'], 'Which number'],
        'actionkick' => ['Action Kick', 'players holding SUBSCRIBE / LIKE / COMMENT / SHARE / SAVE / BELL signs', ['sign', 'player', 'ball'], 'Which sign'],
        'playerkick' => ['Player Kick', 'famous football players',                ['player', 'legend', 'star'],  'Which player'],
    ];
}

/** ⭐ my saved titles: [game => [title, …]] */
function tg_mine(): array { return json_decode((string) (setting_get('tg_mine') ?? ''), true) ?: []; }
function tg_mine_save(array $m): void { setting_set('tg_mine', json_encode($m, JSON_UNESCAPED_UNICODE)); }

/** the next saved title of this game that was never used (Auto Shorts) */
function tg_take(string $game, array $usedFlip): ?string
{
    foreach ((array) (tg_mine()[$game] ?? []) as $t) if (!isset($usedFlip[aus_norm($t)])) return $t;
    return null;
}

/** a key for "the same title" (emojis, #shorts and punctuation do not count) */
function tg_key(string $t): string { return aus_norm(preg_replace('/#shorts/i', '', $t)); }

/** the built-in hook mix (no AI needed): opener × hook × ending × words — thousands of different titles per game */
function tg_offline(string $game, int $n, array $skip, array $styles): array
{
    [, , $nouns, $which] = tg_games()[$game] ?? tg_games()['cupkick'];
    $H = [
        'impossible' => ['99% of people get this wrong', 'only 1% can guess this', 'this looks impossible to guess', 'nobody guessed this one right', '{which} touches the cup? impossible level',
                         'I bet you can\'t guess this', 'even pros fail this one', 'you will NOT see this coming', 'the hardest guess on YouTube', 'nobody gets this on the first try'],
        'iq'         => ['only geniuses get this right', 'IQ test: {which} hits the cup?', 'your brain vs this video', 'smart people see it in 3 seconds', 'prove you are a genius',
                         'test your eyes: {which} wins?', 'can your brain predict this?', 'are you smarter than 99%?', 'a puzzle for sharp eyes only', 'this is a real eye test'],
        'watch'      => ['watch closely… {which} touches the cup?', 'keep your eyes on the {noun}s', 'don\'t blink! {which} reaches the cup?', 'look closely at the last second',
                         'only ONE {noun} makes it', 'watch till the very end', 'the ending surprised everyone', 'wait for the last {noun}', 'follow the {noun}s… if you can', 'eyes on the golden cup'],
        'challenge'  => ['{which} hits the golden cup?', 'pick ONE {noun} before it ends', 'choose your {noun} now', 'comment your guess before the end', '3 seconds to choose your {noun}',
                         'only ONE {noun} touches the trophy', 'guess the winner in the comments', 'which one would you pick?', 'your {noun} vs the golden cup', 'lock in your answer now'],
        'shock'      => ['I did NOT expect that ending', 'this ending broke the internet', 'the last {noun} changed everything', 'everyone picked wrong', 'no way that just happened',
                         'the most unexpected finish ever', 'this one fooled millions', 'plot twist at the end', 'the underdog {noun} did WHAT?', 'nobody saw that {noun} coming'],
    ];
    $O = ['', '', 'Wait… ', 'Bro… ', 'OMG, ', 'No way! ', 'Be honest: ', 'Quick! ', 'Real talk: ', 'Hold on… ', 'Last chance: ', 'Challenge: ', 'Okay… '];
    $C = ['', '', ' 🤯', ' 👀🏆', ' 😱', ' 🏆', ' 🔥', ' 🧠', ' 🎯', ' (99% fail) 😳', ' (only 1% know) 👀', ' — comment now! 💬', ' in 3 seconds ⏱️', ' before it ends 👀',
          ' 🔥 hardest level', ' — try it! 🎯', ' 😳 be honest', ' ⚽🏆'];
    $styles = array_values(array_intersect($styles, array_keys($H))) ?: array_keys($H);
    $out = [];
    for ($tries = 0; count($out) < $n && $tries < $n * 60; $tries++) {
        $h = $H[$styles[array_rand($styles)]]; $h = $h[array_rand($h)];
        $op = $O[array_rand($O)];
        if ($op !== '' && stripos($h, rtrim(strtok($op, ' .…!,:'))) === 0) continue;   // not "Wait… wait for …"
        $no = $nouns[array_rand($nouns)];
        $hk = strtr($h, ['{which}' => $which, '{noun}s' => $no === 'hero' ? 'heroes' : $no . 's', '{noun}' => $no]);
        if ($op !== '' && str_starts_with($hk, $which) && !preg_match('/[!:] $/u', $op)) $hk = lcfirst($hk);
        if (preg_match('/[!:] $/u', $op)) $hk = mb_strtoupper(mb_substr($hk, 0, 1)) . mb_substr($hk, 1);
        $cl = $C[array_rand($C)];
        if ((str_ends_with($hk, '?') || stripos($hk, 'end') !== false || stripos($hk, 'second') !== false) && preg_match('/[a-z]/i', $cl)) $cl = [' 🤯', ' 👀🏆', ' 😱', ' 🔥', ' 🎯', ' 🧠'][array_rand([0, 1, 2, 3, 4, 5])];
        if ($op !== '' && stripos($cl, rtrim($op, ' .…!,:')) !== false) continue;   // not "Be honest: … be honest"
        $t = $op . $hk . $cl;
        $t = preg_replace('/\s+/', ' ', trim($t));
        $t = mb_strtoupper(mb_substr($t, 0, 1)) . mb_substr($t, 1);
        if (mb_strlen($t) > 70 || !preg_match('/\p{So}/u', $t) && mb_strlen($t) < 64) $t .= mb_strlen($t) < 68 ? ' 👀' : '';
        $k = tg_key($t);
        if ($t === '' || isset($skip[$k])) continue;
        $skip[$k] = 1; $out[] = $t;
    }
    return $out;
}

/** n titles for a game: ✨ AI first (when there is a key), filled up by the built-in mix */
function tg_generate(string $game, int $n, array $already, array $styles, bool $useAi): array
{
    $n = max(1, min(50, $n));
    $skip = array_flip(aus_used());
    foreach ($already as $t) $skip[tg_key((string) $t)] = 1;
    foreach ((array) (tg_mine()[$game] ?? []) as $t) $skip[tg_key($t)] = 1;
    $g = tg_games()[$game] ?? tg_games()['cupkick'];
    $out = []; $src = 'built-in';
    if ($useAi && ai_key() !== '') {
        $styleTxt = $styles ? implode(', ', $styles) : 'a mix of all hook styles';
        $txt = ai_call(
            'You write viral YouTube Shorts titles for a WORLDWIDE English-speaking audience (USA, UK, India, Europe, Africa, Asia). The video: ' . $g[1]
            . ' kick balls at a golden trophy and only ONE touches it — viewers guess which before the end. Every title must be a 100% curiosity hook that makes people stop scrolling and comment: '
            . 'simple English anyone understands, max 70 characters, 1-2 emojis, family-friendly, no clickbait lies, NEVER reveal the answer, every title different in words and structure. '
            . "Hook styles to use: {$styleTxt}. Reply ONLY with JSON {\"titles\":[\"…\"]} with exactly {$n} titles.",
            'Game: ' . $g[0] . "\nDo not repeat or closely copy these: " . implode(' | ', array_slice(array_merge($already, array_slice(array_keys($skip), -40)), -60)),
            min(2000, 60 + $n * 40), 40);
        if ($txt && preg_match('/\{.*\}/s', $txt, $m) && is_array($r = json_decode($m[0], true))) {
            foreach ((array) ($r['titles'] ?? []) as $t) {
                $t = mb_substr(trim((string) $t), 0, 100); $k = tg_key($t);
                if ($t === '' || isset($skip[$k])) continue;
                $skip[$k] = 1; $out[] = $t;
            }
            if ($out) $src = 'ai';
        }
    }
    if (count($out) < $n) {
        $more = tg_offline($game, $n - count($out), $skip, $styles);
        if ($more && $src === 'ai') $src = 'ai+built-in';
        $out = array_merge($out, $more);
    }
    return ['titles' => array_slice($out, 0, $n), 'src' => $src];
}
