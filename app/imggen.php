<?php
// ✨ Player Kick: a realistic photo of an INVENTED footballer, made with the owner's OpenAI (ChatGPT) key.
// The key stays on the server (never sent to the browser). Real people's faces are not made: every picture is a fictional person.

const IG_MODELS = ['gpt-image-2.5-flare', 'gpt-image-2', 'gpt-image-1.5'];   // tried in this order (the first one OpenAI still serves)
const IG_PRICE = ['gpt-image-2.5-flare' => [5, 30], 'gpt-image-2' => [8, 30], 'gpt-image-1.5' => [5, 10]];   // $ per 1M tokens: text in · image out (for the cost shown)

function ig_key(): string
{
    $k = (string) (setting_get('img_key_openai') ?? '');
    return $k !== '' ? $k : ag_key('openai');
}

/** n pictures → ['images' => [data-url…], 'usd' => …] or ['error' => …] */
function ig_generate(string $desc, int $n = 3): array
{
    $key = ig_key(); if ($key === '') return ['error' => 'nokey'];
    $desc = trim(preg_replace('/\s+/', ' ', mb_substr($desc, 0, 300)));
    $pick = fn (array $a) => $a[random_int(0, count($a) - 1)];   // 🎲 every photo a different person, look and light
    $look = implode(', ', [
        $pick(['short curly hair', 'buzz cut', 'slicked-back hair', 'messy wavy hair', 'braids tied back', 'a fade with a sharp line', 'shoulder-length hair in a bun', 'short bleached hair', 'long hair with a headband', 'a shaved head']),
        $pick(['clean-shaven', 'light stubble', 'a short full beard', 'a thin moustache', 'a goatee', 'a well-trimmed beard']),
        $pick(['a big smile', 'a calm confident look', 'a determined serious face', 'a playful grin', 'a focused stare']),
        $pick(['looking straight at the camera', 'turned slightly to the left', 'turned slightly to the right', 'chin slightly raised', 'arms crossed']),
        $pick(['warm golden-hour stadium light', 'bright floodlights at night', 'soft overcast daylight', 'dramatic side light', 'clean studio light with a coloured rim light']),
    ]);
    $prompt = 'Photorealistic head-and-shoulders portrait photo of a FICTIONAL professional football (soccer) player — an invented person who must not resemble any real athlete, celebrity or public figure. '
        . ($desc !== '' ? 'Details (these come first): ' . $desc . '. ' : '')
        . 'Anything not given above: ' . $look . '. '
        . 'Wearing a plain football shirt in the given colours, blurred stadium background, sharp focus, true-to-life skin and hair. '
        . 'No text, no letters, no logos, no club or federation crests, no watermark.';
    $models = array_values(array_unique(array_filter(array_merge([(string) (setting_get('img_model') ?? '')], IG_MODELS))));
    $last = '';
    foreach ($models as $m) {
        [$code, $j] = yt_http('POST', 'https://api.openai.com/v1/images/generations', ['Authorization: Bearer ' . $key, 'Content-Type: application/json'],
            json_encode(['model' => $m, 'prompt' => $prompt, 'n' => max(1, min(4, $n)), 'size' => '1024x1536', 'quality' => 'medium']), 150);
        $msg = is_array($j) ? (string) ($j['error']['message'] ?? '') : '';
        if ($code === 200 && !empty($j['data'])) {
            setting_set('img_model', $m);
            $imgs = [];
            foreach ($j['data'] as $d) if (!empty($d['b64_json'])) $imgs[] = 'data:image/png;base64,' . $d['b64_json'];
            $u = $j['usage'] ?? []; [$pin, $pout] = IG_PRICE[$m] ?? [5, 30];
            $usd = round(((int) ($u['input_tokens'] ?? 0) * $pin + (int) ($u['output_tokens'] ?? 0) * $pout) / 1e6, 3);
            setting_set('img_spend', (string) round((float) (setting_get('img_spend') ?? 0) + $usd, 3));
            if (function_exists('cost_note')) cost_note('images', $usd, $m);   // 💵 the AI costs page
            return ['images' => $imgs, 'usd' => $usd, 'model' => $m];
        }
        $last = $code ? "HTTP {$code}" . ($msg !== '' ? ' — ' . mb_substr($msg, 0, 200) : '') : 'no connection to OpenAI';
        if ($code === 401) { if ((string) (setting_get('img_key_openai') ?? '') !== '') setting_set('img_key_openai', ''); return ['error' => 'The OpenAI key does not work (401) — paste it again.', 'badkey' => true]; }
        if (!in_array($code, [400, 404], true) || !preg_match('/model|not found|does not exist|access/i', $msg)) return ['error' => $last];   // only a missing model tries the next one
    }
    return ['error' => $last];
}
