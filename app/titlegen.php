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
        'clubkick'   => ['Club Kick',   'football club players in their club colours', ['club', 'team', 'football'], 'Which club'],
        'actionkick' => ['Action Kick', 'players holding SUBSCRIBE / LIKE / COMMENT / SHARE / SAVE / BELL signs', ['sign', 'player', 'ball'], 'Which sign'],
        'playerkick' => ['Player Kick', 'famous football players',                ['player', 'legend', 'star'],  'Which player'],
    ];
}

/** settings: len short|normal, autotag (#️⃣ auto hashtags), desc (📝 description), tags (my own hashtags) */
function tg_cfg(): array { $c = json_decode((string) (setting_get('tg_cfg') ?? ''), true); return array_merge(['len' => 'short', 'autotag' => true, 'desc' => true, 'tags' => '', 'emoji' => '😳', 'reuse' => true], is_array($c) ? $c : []); }
function tg_cfg_save(array $c): void { $d = tg_cfg(); setting_set('tg_cfg', json_encode(['len' => ($c['len'] ?? $d['len']) === 'normal' ? 'normal' : 'short', 'autotag' => !empty($c['autotag']), 'desc' => !empty($c['desc']), 'tags' => mb_substr(trim((string) ($c['tags'] ?? '')), 0, 500),
        'emoji' => array_key_exists('emoji', $c) ? mb_substr(trim(preg_replace('/[\p{L}\p{N}<>"\']/u', '', (string) $c['emoji'])), 0, 4) : $d['emoji'], 'reuse' => array_key_exists('reuse', $c) ? !empty($c['reuse']) : $d['reuse']])); }

/** #️⃣ the hashtags of a game: my own first, then the game's own set (when auto is on) — at most 8, all about the video */
function tg_tags(string $game, ?array $c = null): array
{
    $c = $c ?? tg_cfg();
    $own = [];
    foreach (preg_split('/[\s,]+/u', (string) $c['tags']) as $t) { $t = preg_replace('/[^\p{L}\p{N}_]/u', '', $t); if ($t !== '') $own[] = '#' . $t; }
    $auto = [];
    if ($c['autotag']) {
        $per = ['cupkick' => ['#flags', '#countries', '#worldcup'], 'herokick' => ['#flags', '#countries', '#gaming'], 'numkick' => ['#numbers', '#luckynumber', '#gaming'], 'clubkick' => ['#footballclub', '#clubs', '#soccer'],
                'actionkick' => ['#subscribe', '#gaming', '#fun'], 'playerkick' => ['#footballplayers', '#soccerplayer', '#legends']][$game] ?? ['#gaming'];
        $auto = array_merge(['#shorts', '#football', '#challenge'], $per, ['#puzzle', '#guess', '#soccer', '#viral']);
    }
    $out = [];
    foreach (array_merge($own, $auto) as $t) { $k = mb_strtolower($t); if (!isset($out[$k])) $out[$k] = $t; }
    return array_slice(array_values($out), 0, 8);
}

/** 📝 a short description with keywords about the video (+ the hashtags) */
function tg_desc(string $game, string $title, ?array $c = null): string
{
    $c = $c ?? tg_cfg();
    $g = tg_games()[$game] ?? tg_games()['cupkick'];
    $q = ['cupkick' => 'Which country', 'herokick' => 'Which country', 'numkick' => 'Which number', 'clubkick' => 'Which club', 'actionkick' => 'Which sign', 'playerkick' => 'Which player'][$game] ?? 'Which one';
    $A = ["{$g[1]} kick their balls at the golden trophy — only ONE ball touches it! {$q} will it be?",
          "One golden cup, many balls, only ONE hits it. {$q} wins this football puzzle?",
          "Watch closely: {$g[1]} race their balls to the golden cup. Only one makes it — " . lcfirst($q) . "?"];
    $B = ['Pause the video, pick your answer and write it in the comments 👇', 'Guess before the end and comment your pick 👇', 'Comment your guess — then watch till the end to see if you were right 👇'];
    $K = "⚽ Football guessing game · 🧠 brain & eye test · 🏆 golden cup challenge · 🎮 {$g[0]} — a new round every day.";
    $tags = tg_tags($game, $c);
    return trim($title . "\n\n" . ucfirst($A[array_rand($A)]) . "\n" . $B[array_rand($B)] . "\n\n" . $K . ($tags ? "\n\n" . implode(' ', $tags) : ''));
}

/** short titles (1–3 words): word mixes, so there are hundreds per game (the AI makes them endless) */
function tg_short(string $game, int $n, array $skip): array
{
    $W = ['cupkick' => ['Country', 'Flag'], 'herokick' => ['Hero', 'Flag'], 'numkick' => ['Number', 'Lucky Number'], 'clubkick' => ['Club', 'Team'], 'actionkick' => ['Sign', 'Button'], 'playerkick' => ['Player', 'Legend']][$game] ?? ['Shot', 'Move'];
    $fixed = ['99% Guess Wrong', 'Impossible To Guess', 'Don\'t Blink', 'Watch Closely', 'Nobody Saw This', 'Genius Test', 'Pick One Fast', 'Wait For It', 'Only 1% Know',
              'Eyes On Cup', 'Guess The Winner', 'No Way!', 'Trust Me', 'Last Second Twist', 'Can You Guess?', 'Choose Wisely', 'Too Close!', 'Lucky Or Smart?', 'You Lose',
              'Prove Me Wrong', 'Blink And Miss', 'Comment Your Pick', 'One Will Win', 'Who Wins?', 'Hardest Level', 'Brain Test', 'Final Kick'];
    $known = isset(tg_games()[$game]);
    if (!$known) $fixed = array_values(array_filter($fixed, fn ($f) => stripos($f, 'cup') === false)) + [];
    if (!$known) array_push($fixed, 'Watch Till The End', 'Did You See That?', 'Wait For The End', 'Unbelievable Ending', 'Rate This 1-10', 'Pure Skill', 'Too Satisfying', 'Insane Moment');
    if ($known) foreach ($W as $w) foreach (['Which %s Wins?', 'Pick Your %s', 'Your %s Wins?', '%s Vs Cup', 'Lucky %s?', 'Guess The %s'] as $f) $fixed[] = sprintf($f, $w);
    $adj = ['Impossible', 'Crazy', 'Insane', 'Hardest', 'Secret', 'Lucky', 'Final', 'Golden', 'Epic', 'Tricky', 'Sneaky', 'Wild', 'Perfect', 'Unreal'];
    $noun = ['Guess', 'Test', 'Kick', 'Shot', 'Challenge', 'Pick', 'Finish', 'Ending', 'Puzzle', 'Cup', 'Trick', 'Race'];
    if (!$known) $noun = ['Moment', 'Move', 'Shot', 'Challenge', 'Finish', 'Ending', 'Trick', 'Play', 'Skill', 'Save'];
    $E = ['🤯', '👀', '😱', '🏆', '🔥', '🧠', '🎯', '😳', '⚽', '👀🏆', '⏱️', '💯'];
    $out = [];
    for ($tries = 0; count($out) < $n && $tries < $n * 80; $tries++) {
        $t = random_int(0, 2) ? $fixed[array_rand($fixed)] : $adj[array_rand($adj)] . ' ' . $noun[array_rand($noun)] . (random_int(0, 3) ? '' : ' Challenge');
        $k = tg_key($t);
        if (isset($skip[$k]) || count(preg_split('/\s+/', $t)) > 3) continue;
        $skip[$k] = 1; $out[] = $t . ' ' . $E[array_rand($E)];
    }
    return $out;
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

/** the AI for titles: the AI Replies key, or else your 🤖 agent's AI */
function tg_ai_ready(): bool { return ai_key() !== '' || (function_exists('ag_key') && ag_key(ag_cfg()['provider']) !== ''); }
function tg_ai(string $system, string $user, int $max, int $timeout): ?string
{
    if (function_exists('ag_tag')) ag_tag('title_generator');
    if (ai_key() !== '') return ai_call($system, $user, $max, $timeout);
    $r = ag_text($system, $user, $max); return $r['text'] ?? null;
}

/** n titles for a game: ✨ AI first (when there is a key), filled up by the built-in mix */
function tg_generate(string $game, int $n, array $already, array $styles, bool $useAi, ?array $cfg = null): array
{
    $cfg = $cfg ?? tg_cfg(); $short = $cfg['len'] === 'short';
    $n = max(1, min(50, $n));
    $skip = array_flip(aus_used());
    foreach ($already as $t) $skip[tg_key((string) $t)] = 1;
    foreach ((array) (tg_mine()[$game] ?? []) as $t) $skip[tg_key($t)] = 1;
    $g = tg_games()[$game] ?? tg_games()['cupkick'];
    $out = []; $src = 'built-in';
    if ($useAi && tg_ai_ready()) {
        $styleTxt = $styles ? implode(', ', $styles) : 'a mix of all hook styles';
        $txt = tg_ai(
            'You write viral YouTube Shorts titles for a WORLDWIDE English-speaking audience (USA, UK, India, Europe, Africa, Asia). The video: ' . $g[1]
            . ' kick balls at a golden trophy and only ONE touches it — viewers guess which before the end. Every title must be a 100% curiosity hook that makes people stop scrolling and comment: '
            . 'simple English anyone understands, ' . ($short ? '2 TO 6 WORDS — short, punchy, a question about the challenge like "Which Number Wins?" or "Can You Guess The Winner?",' : 'max 70 characters, 1-2 emojis,') . ' family-friendly, no clickbait lies, NEVER reveal the answer, every title different in words and structure. '
            . "Hook styles to use: {$styleTxt}. Reply ONLY with JSON {\"titles\":[\"…\"]} with exactly {$n} titles.",
            'Game: ' . $g[0] . "\nDo not repeat or closely copy these: " . implode(' | ', array_slice(array_merge($already, array_slice(array_keys($skip), -40)), -60)),
            min(2000, 60 + $n * 40), 40);
        if ($txt && preg_match('/\{.*\}/s', $txt, $m) && is_array($r = json_decode($m[0], true))) {
            foreach ((array) ($r['titles'] ?? []) as $t) {
                $t = mb_substr(trim((string) $t), 0, 100); $k = tg_key($t);
                if ($t === '' || isset($skip[$k]) || ($short && count(preg_split('/\s+/u', trim(preg_replace('/[^\p{L}\p{N}\s\'?!%]/u', '', $t)))) > 3)) continue;
                $skip[$k] = 1; $out[] = $t;
            }
            if ($out) $src = 'ai';
        }
    }
    if (count($out) < $n) {
        $more = $short ? tg_short($game, $n - count($out), $skip) : tg_offline($game, $n - count($out), $skip, $styles);
        if ($more && $src === 'ai') $src = 'ai+built-in';
        $out = array_merge($out, $more);
    }
    $out = array_slice($out, 0, $n);
    return ['titles' => $out, 'src' => $src, 'tags' => tg_tags($game, $cfg), 'descs' => $cfg['desc'] ? array_map(fn ($t) => tg_desc($game, $t, $cfg), $out) : []];
}
