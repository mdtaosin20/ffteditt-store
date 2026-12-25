<?php
// ▶️ Zernio: a second road to YouTube (no Buffer daily limit). Auto Upload uses it for
//   • a channel that is only on Zernio (e.g. Nova Reel — videos with its @tag in the file name)
//   • the main YouTube channel when Buffer's daily YouTube limit is full (fallback)
// Zernio fetches each video from the same signed link on this website as Buffer does.

function zn_key(): string { return (string) (setting_get('zernio_key') ?? ''); }

/** one call to the Zernio API → [httpCode, json] */
function zn_api(string $method, string $path, ?array $body = null, ?string $key = null): array
{
    $key = $key ?? zn_key();
    if ($key === '') return [0, ['error' => 'No Zernio API key saved.']];
    $base = in_array(PHP_SAPI, ['cli', 'cli-server'], true) && getenv('ZN_TEST_URL') ? getenv('ZN_TEST_URL') : 'https://zernio.com/api/v1';   // local tests only
    [$code, $j] = yt_http($method, $base . $path, ['Authorization: Bearer ' . $key, 'Content-Type: application/json'],
        $body === null ? null : json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 40);
    return [$code, is_array($j) ? $j : []];
}

function zn_err(int $code, array $j): string
{
    if ($code === 0) return 'Zernio did not answer.';
    if ($code === 401) return 'Zernio said the API key is not valid.';
    $m = (string) ($j['error'] ?? $j['message'] ?? '');
    if (is_array($j['error'] ?? null)) $m = (string) ($j['error']['message'] ?? 'error');
    return 'Zernio (' . $code . '): ' . mb_substr($m !== '' ? $m : 'error', 0, 200);
}

/** your YouTube channels connected in Zernio: ['channels' => [[id, name, username, avatar], …]] or ['error' => …] */
function zn_accounts(?string $key = null): array
{
    [$code, $j] = zn_api('GET', '/accounts?platform=youtube', null, $key);
    if ($code !== 200) return ['error' => zn_err($code, $j)];
    $out = [];
    foreach ((array) ($j['accounts'] ?? $j['data'] ?? []) as $a) {
        if (strtolower((string) ($a['platform'] ?? 'youtube')) !== 'youtube') continue;
        $id = (string) ($a['_id'] ?? $a['id'] ?? '');
        if ($id === '') continue;
        $out[] = ['id' => $id, 'name' => (string) ($a['displayName'] ?? $a['display_name'] ?? $a['username'] ?? 'YouTube'), 'username' => (string) ($a['username'] ?? ''), 'avatar' => (string) ($a['profilePicture'] ?? $a['avatar'] ?? '')];
    }
    return ['channels' => $out];
}
function zn_chans(): array { return json_decode((string) (setting_get('zn_chans') ?? '[]'), true) ?: []; }
function zn_chan_name(string $id): string { foreach (zn_chans() as $c) if ($c['id'] === $id) return $c['name']; return 'YouTube (Zernio)'; }

/** schedules a video on one YouTube channel through Zernio → [postId, error] */
function zn_create(array $v, string $acct): array
{
    $c = bp_cfg();
    $body = [
        'content' => mb_substr(bp_cap_tags((string) $v['desc'], 15), 0, 4900),
        'mediaItems' => [['type' => 'video', 'url' => bp_url($v)]],
        'platforms' => [['platform' => 'youtube', 'accountId' => $acct, 'platformSpecificData' => [
            'title' => mb_substr((string) $v['title'], 0, 100), 'visibility' => 'public', 'categoryId' => '20', 'madeForKids' => (bool) $c['kids']]]],
        'scheduledFor' => gmdate('Y-m-d\TH:i:s\Z', (int) $v['at']),
        'externalId' => 'ffteditt-' . $v['id'] . '-' . substr($acct, -6),   // the same video never twice on one channel
    ];
    // 📌 the channel's own comment is NOT sent here (Zernio ignored it) — zn_first_comment() posts it once the video is live
    [$code, $j] = zn_api('POST', '/posts', $body);
    $id = (string) ($j['post']['_id'] ?? $j['post']['id'] ?? '');
    if (in_array($code, [200, 201], true) && $id !== '') return [$id, null];
    if ($code === 409 && !empty($j['details']['existingPostId'])) return [(string) $j['details']['existingPostId'], null];   // already there → the same post, not a new one
    return [null, zn_err($code, $j)];
}

/** sent | error | scheduled (+ the link when it is up), or null when Zernio does not answer */
function zn_status(string $id): ?array
{
    [$code, $j] = zn_api('GET', '/posts/' . rawurlencode($id));
    if ($code !== 200) return $code === 404 ? ['st' => 'error', 'err' => 'Post not found in Zernio'] : null;
    $p = $j['post'] ?? $j;
    $pl = (array) (($p['platforms'] ?? [])[0] ?? []);
    $s = strtolower((string) ($pl['status'] ?? $p['status'] ?? ''));
    $st = in_array($s, ['published', 'sent', 'posted', 'completed'], true) ? 'sent' : (in_array($s, ['failed', 'error', 'cancelled'], true) ? 'error' : 'scheduled');
    return ['st' => $st, 'url' => (string) ($pl['platformPostUrl'] ?? ''), 'err' => (string) ($pl['errorMessage'] ?? '')];
}

/** 📌 posts the channel's own comment on a live YouTube video (Zernio: a reply without commentId = a new comment on the post).
 *  YouTube's video id is tried first, then Zernio's post id. Pinning has no API on YouTube — the card shows a link to pin it by hand. */
function zn_first_comment(string $acct, string $ytid, string $zid, string $text): ?string
{
    $key = zn_key(); if ($key === '') return 'No Zernio key saved.';
    $err = 'no video id';
    foreach (array_unique(array_filter([$ytid, $zid])) as $pid) {
        [$code, $j] = yt_http('POST', 'https://zernio.com/api/v1/inbox/comments/' . rawurlencode($pid), ['Authorization: Bearer ' . $key, 'Content-Type: application/json', 'Idempotency-Key: fc-' . md5($acct . '|' . $zid)],
            json_encode(['accountId' => $acct, 'message' => mb_substr($text, 0, 500)], JSON_UNESCAPED_UNICODE), 30);
        if (in_array($code, [200, 201], true) && (!is_array($j) || !isset($j['success']) || $j['success'])) return null;
        $err = zn_err($code, is_array($j) ? $j : []);
    }
    return $err;
}

function zn_delete(string $id): bool { [$code] = zn_api('DELETE', '/posts/' . rawurlencode($id)); return ($code >= 200 && $code < 300) || $code === 404; }
