<?php
// 🔥 Viral titles: what big Shorts channels do (learned from the owner's screenshots, Dec 2026) + this channel's own winners.
//  - the video's challenge as a question the viewer answers by watching: "Who Scores? 😳", "Can You See Who Scored? 😳", "Only 1% Can Guess This Player 😳"
//  - 2-6 words, Title Case, one signature emoji at the end (the same every time = the channel's brand)
//  - formats that keep working: Who / Which …?, Can You …?, Only 1% Can …, X vs Y / 1 vs 1000, Every … / Lowest To Highest …, When I'm …
//  - a title that went viral is used AGAIN (a series) — the owner wants that
//  - holidays (Christmas, New Year …) give an extra hook

/** which format a title uses */
function vt_fmt(string $t): string
{
    $s = mb_strtolower(trim(preg_replace('/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}\x{FE0F}\x{200D}]/u', '', $t)));
    if (preg_match('/\b(only|just)\s*\d+\s*%|\b\d+\s*%\s*(of people|can|will|fail)/u', $s)) return 'percent';
    if (preg_match('/^(who|which|whose|what country|what team)\b/u', $s)) return 'who';
    if (preg_match('/^(can|could|will|would|do|did) (you|u)\b/u', $s)) return 'can_you';
    if (preg_match('/\bvs\.?\b|\bversus\b/u', $s)) return 'vs';
    if (preg_match('/^(every|each|lowest|highest|ranking|from worst|worst to|low iq|high iq)\b/u', $s)) return 'every';
    if (preg_match("/^(when|me when|pov)\b/u", $s)) return 'when';
    if (str_contains($s, '?')) return 'question';
    $w = count(preg_split('/\s+/u', trim(preg_replace('/[^\p{L}\p{N}\s\']/u', ' ', $s))) ?: []);
    if ($w <= 5 && preg_match('/(…|\.\.\.|!)\s*$/u', $s)) return 'suspense';   // "Last Second…", "So Close…", "Almost There…"
    return 'statement';
}
const VT_FMT_NAME = ['who' => 'Who / Which …?', 'can_you' => 'Can You …?', 'percent' => 'Only 1% Can …', 'vs' => 'X vs Y', 'every' => 'Every … / Lowest To Highest', 'when' => "When I'm … / POV", 'suspense' => 'short suspense line (Last Second…)', 'question' => 'other question', 'statement' => 'statement'];

/** the channel's signature emoji ('' = none) */
function vt_emoji(): string { return function_exists('tg_cfg') ? (string) (tg_cfg()['emoji'] ?? '😳') : '😳'; }
function vt_reuse(): bool { return !function_exists('tg_cfg') || !empty(tg_cfg()['reuse']); }

/** a holiday close to today (Bangladesh date) → a hint for the title, else '' */
function vt_season(?int $ts = null): string
{
    $ts ??= time(); $md = (int) date('md', $ts); $y = (int) date('Y', $ts);
    if ($md >= 1215 && $md <= 1226) return 'Christmas is near: a Christmas / holiday touch is welcome when it fits (e.g. "Who Gets The Christmas Gift?", "Santa vs …"), but keep the challenge clear.';
    if ($md >= 1227 || $md <= 102) return 'New Year: a New Year touch is welcome when it fits (e.g. "First Winner Of ' . ($md >= 1227 ? $y + 1 : $y) . '?"), but keep the challenge clear.';
    if ($md >= 1025 && $md <= 1031) return 'Halloween week: a spooky / Halloween touch is welcome when it fits, family friendly.';
    $tg = strtotime("fourth thursday of november {$y}");
    if ($tg && abs($ts - $tg) < 3 * 86400) return 'Thanksgiving (USA) is near: a small Thanksgiving touch is welcome when it fits.';
    return '';
}

/** this channel's proven winners (from Growth Brain), best first: [['t','v','s','svc']] */
function vt_winners(int $n = 10): array { $L = function_exists('gb_load') ? gb_load('learn') : []; return array_slice((array) ($L['winners'] ?? []), 0, $n); }

/** the title rules every writer uses (Auto Upload, the agent, Title Generator) */
function vt_rules(bool $short): string
{
    $e = vt_emoji(); $sea = vt_season();
    $L = function_exists('gb_load') ? gb_load('learn') : []; $F = (array) ($L['formats'] ?? []);
    $good = []; foreach ($F as $k => $x) if (($x['n'] ?? 0) >= 3 && ($x['score'] ?? 0) >= 1.15) $good[] = (VT_FMT_NAME[$k] ?? $k) . ' (' . $x['score'] . '×)';
    $bad = []; foreach ($F as $k => $x) if (($x['n'] ?? 0) >= 3 && ($x['score'] ?? 9) <= 0.8) $bad[] = (VT_FMT_NAME[$k] ?? $k);
    // 📱 each platform has its own taste (score 1.0 = a normal video ON THAT platform — compare formats inside one platform only)
    $plat = [];
    foreach ((array) ($L['formats_by_platform'] ?? []) as $sv => $G) {
        $best = array_slice(array_filter($G, fn ($x) => ($x['n'] ?? 0) >= 2), 0, 2, true);
        if ($best) $plat[] = $sv . ': ' . implode(', ', array_map(fn ($k, $x) => (VT_FMT_NAME[$k] ?? $k) . ' ' . $x['score'] . '×', array_keys($best), $best));
    }
    $ytTop = array_slice(array_column((array) ($L['by_platform']['youtube']['best_titles'] ?? []), 't'), 0, 3);
    return "TITLE RULES (learned from viral Shorts channels):\n"
        . '- ' . ($short ? '2 TO 6 WORDS' : 'max 60 characters') . ", Title Case, one clear idea, simple English.\n"
        . "- Turn the video's CHALLENGE into a question the viewer answers by watching to the end, e.g. \"Which Country Survives?\", \"Who Wins The Cup?\", \"Who Scores First?\", \"Can You Guess The Winner?\", \"Can You See Who Scored?\", \"Only 1% Can Guess This\", \"Brazil vs The World\", \"1 vs 100\", \"Every Country Tries This\".\n"
        . "- Formats to rotate: Who / Which …? · Can You …? · Only 1% Can … · X vs Y · Every … / Lowest To Highest … · a SHORT SUSPENSE LINE of 2-4 words that ends with \"…\" and points at the tense moment (\"Last Second…\", \"So Close…\", \"Almost There…\", \"One Kick Left…\") — on THIS channel these did very well on YouTube.\n"
        . "- Never a bare reaction word that says nothing about the moment (\"No Way\", \"Insane\", \"Crazy\", \"Watch Till The End\").\n"
        . ($plat ? '- Best formats per platform (use the YouTube line for the title, the Facebook / Instagram lines for their captions): ' . implode(' · ', $plat) . "\n" : '')
        . ($ytTop ? '- This channel\'s best YouTube titles so far: "' . implode('", "', $ytTop) . "\" — follow their style.\n" : '')
        . "- Country / club / player names are optional in the title (they are visible in the video and go in the description); use one only when it makes the hook stronger.\n"
        . ($e !== '' ? "- END the title with the channel's signature emoji {$e} and use NO other emoji in the title (the same emoji every time = the channel's brand).\n" : "- At most one emoji.\n")
        . ($good ? '- Formats that win on THIS channel: ' . implode(', ', $good) . " — use them more.\n" : '')
        . ($bad ? '- Formats that do badly here: ' . implode(', ', $bad) . " — use them less.\n" : '')
        . ($sea !== '' ? "- {$sea}\n" : '')
        . "- Family friendly, true to the video, never reveal the ending.\n";
}

/** the winners as a prompt block (they MAY be reused — a series) */
function vt_winners_text(): string
{
    $w = vt_winners(10); if (!$w || !vt_reuse()) return '';
    return "PROVEN WINNERS on this channel (most views; score 1.0 = a normal video). The owner WANTS winning titles used again as a series: "
        . "about 1 in 3 videos, if one fits THIS video, reuse it exactly (or with one word changed); otherwise write a new title in the same format:\n"
        . implode("\n", array_map(fn ($x) => '- "' . $x['t'] . '" — ' . number_format((int) $x['v']) . ' views, ' . $x['s'] . '× on ' . $x['svc'], $w)) . "\n";
}

/** keys of winner titles (they are allowed again) */
function vt_winner_keys(): array { $k = []; if (vt_reuse()) foreach (vt_winners(20) as $x) $k[tg_key($x['t'])] = 1; return $k; }

/** puts the signature emoji at the end (a reused winner stays exactly as it won) */
function vt_brand(string $t): string
{
    $e = vt_emoji(); $t = trim($t);
    if ($t !== '' && vt_reuse()) foreach (vt_winners(20) as $x) if (tg_key($x['t']) === tg_key($t)) return $x['t'];   // a reused winner: exactly as it won
    if ($e === '' || $t === '' || str_contains($t, $e)) return $t;
    $tail = preg_match('/(\s+#[\p{L}\p{N}_]+)+\s*$/u', $t, $m) ? $m[0] : '';   // (hashtags at the end stay at the end)
    if ($tail !== '') $t = mb_substr($t, 0, mb_strlen($t) - mb_strlen($m[0]));
    $t = rtrim(preg_replace('/[\s\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}\x{FE0F}\x{200D}]+$/u', '', $t));
    return $t . ' ' . $e . ($tail !== '' ? ' ' . trim($tail) : '');
}
