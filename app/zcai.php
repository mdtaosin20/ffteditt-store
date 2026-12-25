<?php
// 💬 Comment replies: free AIs first, then the cheap paid one, then the agent's own AI (Claude).
// Gemini (free) → Groq (free) → OpenRouter free models → NVIDIA (free) → ChatGPT nano on OpenRouter credit → ChatGPT nano (OpenAI) → Claude. When a free one says "today's limit is used",
// it rests until its day starts again (Gemini: midnight in California, Groq / OpenAI: midnight UTC) and the next one writes.
// Keys are kept on the website (Comments page) — never in the chat.

const ZC_AI = [
    'gemini' => ['label' => '🆓 Gemini (Google, ফ্রি)', 'url' => 'https://generativelanguage.googleapis.com/v1beta/openai/chat/completions', 'model' => 'gemini-flash-latest', 'alts' => ['gemini-flash-lite-latest', 'gemini-2.5-flash'], 'free' => true, 'tz' => 'America/Los_Angeles', 'get' => 'https://aistudio.google.com/apikey'],
    'groq'   => ['label' => '🆓 Groq (ফ্রি)',           'url' => 'https://api.groq.com/openai/v1/chat/completions',                        'model' => 'openai/gpt-oss-120b', 'alts' => ['qwen/qwen3.6-27b', 'openai/gpt-oss-20b'], 'free' => true, 'tz' => 'UTC', 'get' => 'https://console.groq.com/keys'],
    'openrouter' => ['label' => '🆓 OpenRouter (ফ্রি মডেল)', 'url' => 'https://openrouter.ai/api/v1/chat/completions', 'model' => 'openrouter/free', 'free' => true, 'tz' => 'UTC', 'get' => 'https://openrouter.ai/keys'],
    'nvidia' => ['label' => '🆓 NVIDIA (ফ্রি)',          'url' => 'https://integrate.api.nvidia.com/v1/chat/completions',                   'model' => 'openai/gpt-oss-120b', 'alts' => ['meta/llama-3.3-70b-instruct', 'qwen/qwen3-next-80b-a3b-instruct'], 'free' => true, 'tz' => 'UTC', 'get' => 'https://build.nvidia.com/settings/api-keys'],
    'orpaid' => ['label' => '💲 ChatGPT nano — OpenRouter-এর ক্রেডিট থেকে', 'url' => 'https://openrouter.ai/api/v1/chat/completions', 'model' => 'openai/gpt-5.4-nano', 'free' => false, 'tz' => 'UTC', 'in' => 0.20, 'out' => 1.25, 'keyof' => 'openrouter', 'get' => 'https://openrouter.ai/settings/credits'],
    'openai' => ['label' => '💲 ChatGPT nano (টাকা)',    'url' => 'https://api.openai.com/v1/chat/completions',                             'model' => 'gpt-5.4-nano', 'free' => false, 'tz' => 'UTC', 'in' => 0.20, 'out' => 1.25, 'get' => 'https://platform.openai.com/api-keys'],
];

const ZC_AI_GONE = ['llama-3.3-70b-versatile', 'llama-3.1-8b-instant', 'qwen/qwen3-32b', 'meta-llama/llama-4-scout-17b-16e-instruct'];   // retired by Groq (Aug 2026) — a saved one is replaced by the new default

function zc_ai_cfg(): array
{
    $c = json_decode((string) (setting_get('zc_ai') ?? ''), true); $c = is_array($c) ? $c : [];
    $m = (array) ($c['models'] ?? []);
    foreach (ZC_AI as $p => $P) $m[$p] = preg_match('/^[\w.:\/-]{2,80}$/', (string) ($m[$p] ?? '')) && !in_array($m[$p], ZC_AI_GONE, true) ? (string) $m[$p] : $P['model'];
    return ['on' => (array) ($c['on'] ?? []) + array_fill_keys(array_keys(ZC_AI), true), 'models' => $m, 'claude_last' => !isset($c['claude_last']) || !empty($c['claude_last'])];
}

function zc_ai_save(array $in): void
{
    $c = zc_ai_cfg();
    foreach (ZC_AI as $p => $P) {
        if (isset($in['on_' . $p])) $c['on'][$p] = !empty($in['on_' . $p]) && $in['on_' . $p] !== '0';
        if (isset($in['model_' . $p]) && preg_match('/^[\w.:\/-]{2,80}$/', trim((string) $in['model_' . $p]))) $c['models'][$p] = trim((string) $in['model_' . $p]);
        if (!empty(ZC_AI[$p]['keyof'])) continue;   // uses another one's key
        $k = trim((string) ($in['key_' . $p] ?? ''));
        if ($k !== '' && preg_match('/^[\x21-\x7e]{10,300}$/', $k)) { setting_set('zc_key_' . $p, $k); zc_ai_rest($p, 0, ''); foreach (ZC_AI as $q => $Q) if (($Q['keyof'] ?? '') === $p) zc_ai_rest($q, 0, ''); }   // a new key: try it again at once
        if (!empty($in['del_' . $p])) setting_set('zc_key_' . $p, '');
    }
    if (isset($in['claude_last'])) $c['claude_last'] = !empty($in['claude_last']) && $in['claude_last'] !== '0';
    setting_set('zc_ai', json_encode($c));
}

/** the key of one AI (ChatGPT: the comments key, else the one saved on My AI Agent) */
function zc_ai_key(string $p): string
{
    $p = ZC_AI[$p]['keyof'] ?? $p;
    $k = (string) (setting_get('zc_key_' . $p) ?? '');
    if ($k === '' && in_array($p, ['openai', 'openrouter'], true) && function_exists('ag_key')) $k = (string) ag_key($p);   // the key saved on My AI Agent
    return $k;
}

function zc_ai_state(): array { $s = json_decode((string) (setting_get('zc_ai_state') ?? ''), true); return is_array($s) ? $s : []; }
function zc_ai_rest(string $p, int $until, string $err): void
{
    $s = zc_ai_state(); $s[$p]['rest'] = $until; if ($err !== '' || $until === 0) $s[$p]['err'] = $err; setting_set('zc_ai_state', json_encode($s, JSON_UNESCAPED_UNICODE));
}
function zc_ai_count(string $p, bool $ok, float $usd = 0): void
{
    $s = zc_ai_state(); $d = date('Y-m-d');
    if (($s[$p]['day'] ?? '') !== $d) { $s[$p]['day'] = $d; $s[$p]['ok'] = 0; $s[$p]['usd'] = 0; }
    if ($ok) { $s[$p]['ok']++; $s[$p]['usd'] = round(($s[$p]['usd'] ?? 0) + $usd, 5); $s[$p]['err'] = ''; $s[$p]['last'] = time(); }
    setting_set('zc_ai_state', json_encode($s, JSON_UNESCAPED_UNICODE));
}

/** midnight of the AI's own day (when its daily limit starts again) */
function zc_ai_reset(string $tz): int { $d = new DateTime('tomorrow', new DateTimeZone($tz)); return $d->getTimestamp() + 120; }

/** one AI → ['text'] or ['error', 'rest' => seconds or 'day'] */
function zc_ai_call(string $p, string $sys, string $user, int $max): array
{
    $model = zc_ai_cfg()['models'][$p];
    $r = zc_ai_req($p, $model, $sys, $user, $max);
    // 🔁 the model is gone / renamed → try the others that work there, and keep the one that answers
    if (!empty($r['model_gone'])) foreach ((array) (ZC_AI[$p]['alts'] ?? []) as $alt) {
        if ($alt === $model) continue;
        $r2 = zc_ai_req($p, $alt, $sys, $user, $max);
        if (isset($r2['text'])) { $c = json_decode((string) (setting_get('zc_ai') ?? ''), true) ?: []; $c['models'][$p] = $alt; setting_set('zc_ai', json_encode($c)); return $r2; }
        if (empty($r2['model_gone'])) return $r2;
    }
    return $r;
}

function zc_ai_req(string $p, string $model, string $sys, string $user, int $max): array
{
    $P = ZC_AI[$p]; $key = zc_ai_key($p);
    if ($key === '') return ['error' => 'no key'];
    $url = $P['url'];
    if (in_array(PHP_SAPI, ['cli', 'cli-server'], true) && getenv('ZC_AI_TEST_URL')) $url = getenv('ZC_AI_TEST_URL') . '?p=' . $p;   // local tests only
    $body = ['model' => $model, 'messages' => [['role' => 'system', 'content' => $sys], ['role' => 'user', 'content' => $user]]];
    $body[$p === 'openai' ? 'max_completion_tokens' : 'max_tokens'] = max($max, 4000);   // room for the "thinking" of newer models
    $hd = ['Authorization: Bearer ' . $key, 'Content-Type: application/json'];
    if (str_contains($P['url'], 'openrouter.ai')) { $hd[] = 'HTTP-Referer: https://ffteditt.store'; $hd[] = 'X-Title: FFTEdit comments'; }
    [$code, $j, $raw] = yt_http('POST', $url, $hd, json_encode($body, JSON_UNESCAPED_UNICODE), 55);
    $txt = (string) ($j['choices'][0]['message']['content'] ?? '');
    if ($code === 200 && trim($txt) !== '') {
        $usd = $P['free'] ? 0.0 : (isset($j['usage']['cost']) ? (float) $j['usage']['cost'] : null) ?? ((int) ($j['usage']['prompt_tokens'] ?? 0) * $P['in'] + (int) ($j['usage']['completion_tokens'] ?? 0) * $P['out']) / 1e6;
        if ($usd > 0 && function_exists('ag_use')) {   // 💵 counted with the agent's costs (and its daily limit)
            $u = ag_use(); $u['usd'] += $usd; $u['calls']++; $b = $u['by']['comments'] ?? ['usd' => 0.0, 'calls' => 0, 'in' => 0, 'out' => 0, 'model' => ''];
            $b['usd'] += $usd; $b['calls']++; $b['model'] = $model; $u['by']['comments'] = $b; setting_set('ag_use', json_encode($u));
            $h = ag_load('costs'); $d = date('Y-m-d'); $h[$d]['comments'] = round(($h[$d]['comments'] ?? 0) + $usd, 5); ksort($h); ag_store('costs', array_slice($h, -60, null, true));
        }
        return ['text' => $txt, 'usd' => $usd];
    }
    $msg = mb_substr(is_array($j) ? (string) ($j['error']['message'] ?? $j[0]['error']['message'] ?? json_encode($j['error'] ?? $j)) : (string) $raw, 0, 220);
    $daily = (bool) preg_match('/per.?day|daily|RPD|quota|exhaust|free-models-per-day|limit.*reached|insufficient_quota|billing/i', $msg);
    if ($code === 429) return ['error' => 'limit: ' . $msg, 'rest' => $daily ? 'day' : 120];
    if ($code === 402 || ($p === 'openai' && preg_match('/insufficient_quota|billing/i', $msg))) return ['error' => 'no money / credit: ' . $msg, 'rest' => 6 * 3600];
    if ($code === 401 || $code === 403) return ['error' => 'the key is wrong: ' . $msg, 'rest' => 6 * 3600];
    if ($code === 400 || $code === 404) return ['error' => "HTTP {$code}: " . $msg, 'rest' => 3600, 'model_gone' => (bool) preg_match('/model|does not exist|not found|decommission|deprecat|no endpoints/i', $msg)];   // usually a model name that does not exist (any more)
    if ($code === 200) return ['error' => 'empty answer', 'rest' => 0];
    if (!$code) return ['error' => 'no answer in time (' . ($msg !== '' ? $msg : 'no connection') . ') — resting 30 minutes', 'rest' => 1800];   // a hang costs every batch a minute — rest, the next one writes
    return ['error' => "HTTP {$code}" . ($msg !== '' ? ': ' . $msg : ''), 'rest' => 0];   // busy / down: try the next one, this one again next time
}

/** 💬 the reply writer: every AI in order until one answers; ['text', 'by'] or ['error'] */
function zc_ai_text(string $sys, string $user, int $max = 3000): array
{
    $c = zc_ai_cfg(); $s = zc_ai_state(); $errs = [];
    foreach (ZC_AI as $p => $P) {
        if (empty($c['on'][$p]) || zc_ai_key($p) === '') continue;
        if ((int) ($s[$p]['rest'] ?? 0) > time()) continue;   // resting (limit / wrong key) — the next one writes
        $r = zc_ai_call($p, $sys, $user, $max);
        if (isset($r['text'])) { zc_ai_count($p, true, (float) $r['usd']); return ['text' => $r['text'], 'by' => $p]; }
        $rest = $r['rest'] ?? 0; $until = $rest === 'day' ? zc_ai_reset($P['tz']) : ($rest ? time() + (int) $rest : 0);
        zc_ai_rest($p, $until, $r['error']); $errs[] = $p . ': ' . $r['error'];
    }
    if ($c['claude_last'] && function_exists('ag_text')) {
        $r = ag_text($sys, $user, $max);
        if (isset($r['text'])) { zc_ai_count('claude', true); return ['text' => $r['text'], 'by' => 'claude']; }
        $errs[] = 'claude: ' . ($r['error'] ?? '?');
    }
    return ['error' => $errs ? implode(' · ', $errs) : 'No AI for comments: save a key on the Comments page (Gemini / Groq / ChatGPT) or turn on Claude at the end.'];
}
