<?php
// 📘📸 Rizamo: Facebook + Instagram without Buffer's small API limit (2 accounts free, unlimited posts).
// When a Rizamo key is saved, every Facebook / Instagram channel ticked in Auto Upload goes through the Rizamo
// account of the same network instead of Buffer. Rizamo copies each video from the same signed link on this website.

function rz_key(): string { return (string) (setting_get('rizamo_key') ?? ''); }

/** one call to the Rizamo API → [httpCode, json] */
function rz_api(string $method, string $path, ?array $body = null, ?string $key = null, array $extra = [], int $timeout = 40): array
{
    $key = $key ?? rz_key();
    if ($key === '') return [0, ['error' => ['message' => 'No Rizamo API key saved.']]];
    if (($u = (int) (setting_get('rz_until') ?? 0)) > time()) return [429, ['error' => ['message' => 'Rizamo asked to wait until ' . date('g:i A', $u) . ' (BD).']]];
    $base = in_array(PHP_SAPI, ['cli', 'cli-server'], true) && getenv('RZ_TEST_URL') ? getenv('RZ_TEST_URL') : 'https://api.rizamo.com/v1';   // local tests only
    [$code, $j] = yt_http($method, $base . $path, array_merge(['Authorization: Bearer ' . $key, 'Content-Type: application/json', 'Accept: application/json'], $extra),
        $body === null ? null : json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $timeout);
    if ($code === 429) setting_set('rz_until', (string) (time() + 120));   // too many at once: a short pause
    return [$code, is_array($j) ? $j : []];
}

function rz_err(int $code, array $j): string
{
    if ($code === 0) return 'Rizamo did not answer.';
    if ($code === 401) return 'Rizamo said the API key is not valid.';
    if ($code === 403) return 'Rizamo: the key is missing a permission (it needs accounts, posts and media).';
    $m = is_array($j['error'] ?? null) ? (string) ($j['error']['message'] ?? '') : (string) ($j['error'] ?? $j['message'] ?? '');
    return 'Rizamo (' . $code . '): ' . mb_substr($m !== '' ? $m : 'error', 0, 200);
}

/** the accounts connected in Rizamo: ['accounts' => [[id, profileId, network, name, handle, status, avatar], …]] or ['error' => …] */
function rz_accounts(?string $key = null): array
{
    [$code, $j] = rz_api('GET', '/accounts', null, $key);
    if ($code !== 200) return ['error' => rz_err($code, $j)];
    $out = [];
    foreach ((array) ($j['items'] ?? $j['accounts'] ?? $j['data'] ?? []) as $a) {
        $id = (string) ($a['id'] ?? ''); if ($id === '') continue;
        $out[] = ['id' => $id, 'profileId' => (string) ($a['profileId'] ?? ''), 'network' => strtolower((string) ($a['network'] ?? '')),
                  'name' => (string) ($a['name'] ?? $a['handle'] ?? $id), 'handle' => (string) ($a['handle'] ?? ''), 'status' => (string) ($a['status'] ?? 'connected'), 'avatar' => (string) ($a['avatarUrl'] ?? '')];
    }
    return ['accounts' => $out];
}
function rz_accts(): array { return json_decode((string) (setting_get('rz_accts') ?? '[]'), true) ?: []; }

/** the Rizamo account that posts for this network (facebook / instagram), or null → Buffer as before */
function rz_for(string $svc): ?array
{
    if (!in_array($svc, ['facebook', 'instagram'], true) || rz_key() === '') return null;
    foreach (rz_accts() as $a) if ($a['network'] === $svc && $a['status'] !== 'disconnected' && $a['profileId'] !== '') return $a;
    return null;
}
function rz_ready(): bool { return rz_for('facebook') !== null || rz_for('instagram') !== null; }

/** the video in Rizamo's library (copied once per video and profile) → [mediaId, error] */
function rz_media(array &$v, string $prof): array
{
    if (!empty($v['rz_med'][$prof])) return [(string) $v['rz_med'][$prof], null];
    @set_time_limit(300);
    [$code, $j] = rz_api('POST', '/media', ['url' => bp_url($v), 'profileId' => $prof, 'alt' => mb_substr((string) ($v['title'] ?? ''), 0, 900)], null,
        ['Idempotency-Key: fft-med-' . $v['id'] . '-' . substr(md5($prof), 0, 8)], 240);
    $m = $j['media'] ?? $j;
    $id = (string) ($m['id'] ?? '');
    if (in_array($code, [200, 201], true) && $id !== '' && ($m['status'] ?? 'ready') !== 'failed') { $v['rz_med'][$prof] = $id; return [$id, null]; }
    return [null, rz_err($code, $j)];
}

/** schedules a video on one Facebook / Instagram account through Rizamo → [postId, error] */
function rz_create(array &$v, array $ch, array $acc): array
{
    $svc = $acc['network'];
    [$med, $err] = rz_media($v, $acc['profileId']);
    if (!$med) return [null, $err];
    // the same words as through Buffer: Facebook / Instagram their own caption when written
    $text = trim((string) ($v[$svc === 'facebook' ? 'fb' : 'ig'] ?? '')) ?: $v['title'] . "\n\n" . $v['desc'];
    $text = mb_substr(bp_cap_tags($text, $svc === 'instagram' ? 5 : 15), 0, $svc === 'instagram' ? 2200 : 4900);
    $target = ['accountId' => $acc['id'], 'format' => 'reel'];
    if ($svc === 'instagram') $target['options'] = ['instagram' => ['shareToFeed' => true]];
    $body = ['profileId' => $acc['profileId'], 'text' => $text, 'mediaIds' => [$med], 'targets' => [$target],
             'scheduledAt' => gmdate('Y-m-d\TH:i:s\Z', max((int) $v['at'], time() + 6 * 60)), 'status' => 'scheduled'];
    $idem = 'fft-' . $v['id'] . '-' . substr(md5($acc['id']), 0, 8) . '-' . substr(md5(json_encode($body)), 0, 8);   // a retry of the same post is never a second post
    [$code, $j] = rz_api('POST', '/posts', $body, null, ['Idempotency-Key: ' . $idem], 60);
    $p = $j['post'] ?? $j;
    $id = (string) ($p['id'] ?? '');
    if (in_array($code, [200, 201], true) && $id !== '') return [$id, null];
    if ($code === 404 || stripos(rz_err($code, $j), 'media') !== false) unset($v['rz_med'][$acc['profileId']]);   // the copy is gone → copy again next time
    return [null, rz_err($code, $j)];
}

/** sent | error | scheduled (+ the link when it is up), or null when Rizamo does not answer */
function rz_status(string $id): ?array
{
    [$code, $j] = rz_api('GET', '/posts/' . rawurlencode($id));
    if ($code === 404) return ['st' => 'error', 'url' => '', 'err' => 'Post not found in Rizamo'];
    if ($code !== 200) return null;
    $p = $j['post'] ?? $j;
    $t = (array) (($p['targets'] ?? [])[0] ?? []);
    $s = strtolower((string) ($t['status'] ?? $p['status'] ?? ''));
    $err = (string) ($t['error'] ?? '');
    if (in_array($s, ['published', 'partially_published'], true)) return ['st' => 'sent', 'url' => (string) ($t['url'] ?? ''), 'err' => ''];
    if ($s === 'failed') return ['st' => 'error', 'url' => '', 'err' => $err !== '' ? $err : 'Rizamo could not post it'];
    if ($s === 'unknown') return ['st' => 'error', 'url' => (string) ($t['url'] ?? ''), 'err' => 'The network did not confirm the post — check the account before posting again'];
    return ['st' => 'scheduled', 'url' => '', 'err' => ''];
}

function rz_delete(string $id): bool { [$code] = rz_api('DELETE', '/posts/' . rawurlencode($id)); return ($code >= 200 && $code < 300) || $code === 404; }

/** 📘📸 the Rizamo Facebook / Instagram accounts as channels you can tick ("rz-<accountId>") */
function rz_chans(): array
{
    if (rz_key() === '') return [];
    $out = [];
    foreach (rz_accts() as $a) if (in_array($a['network'], ['facebook', 'instagram'], true)) $out[] = ['id' => 'rz-' . $a['id'], 'name' => $a['name'], 'service' => $a['network'], 'avatar' => $a['avatar'], 'via' => 'rizamo'];
    return $out;
}
function rz_acc(string $id): ?array { foreach (rz_accts() as $a) if ($a['id'] === $id && $a['status'] !== 'disconnected' && $a['profileId'] !== '') return $a; return null; }

/** 🔌 the owner left Buffer (Dec 2026): once Rizamo has accounts, forget the Buffer key and put the Rizamo account of the same network
 *  where a Buffer Facebook / Instagram channel was ticked (main channel + every @tag). YouTube was only through Zernio already. Runs once. */
function rz_leave_buffer(): ?string
{
    if (setting_get('bp_left') || !rz_chans()) return null;
    $bch = json_decode((string) (setting_get('bp_chans') ?? '[]'), true) ?: [];
    $svc = []; foreach ($bch as $ch) $svc[(string) $ch['id']] = (string) $ch['service'];
    $map = function (array $ids) use ($svc): array {
        $out = [];
        foreach ($ids as $id) {
            if (str_starts_with((string) $id, 'rz-')) { $out[] = $id; continue; }
            $s = $svc[$id] ?? ''; if (!in_array($s, ['facebook', 'instagram'], true)) continue;   // Buffer YouTube → gone (Zernio does YouTube)
            if ($a = rz_for($s)) $out[] = 'rz-' . $a['id'];
        }
        return array_values(array_unique($out));
    };
    $c = bp_cfg(); $c['channels'] = $map((array) $c['channels']); $c['yt_zernio'] = true; bp_cfg_save($c);
    $r = bp_routes(); foreach ($r as &$x) $x['buffer'] = $map((array) ($x['buffer'] ?? [])); unset($x); bp_routes_save($r);
    setting_set('buffer_key', ''); setting_set('bp_chans', '[]'); setting_set('bp_left', (string) time());
    return '🔌 Buffer disconnected — Facebook + Instagram now through Rizamo';
}
