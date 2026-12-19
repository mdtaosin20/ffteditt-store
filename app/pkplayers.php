<?php
// 👥 Player Kick players + photos, kept on the website (one place → every phone and computer shows the same).
// roster: [{id,name,c,n,mine}] · photos: ffteditt_data/pk/photos/<id>.jpg with a version (and whether the AI made it)

function pk_dir(string $sub = ''): string
{
    $d = DATA_DIR . '/pk' . ($sub !== '' ? '/' . $sub : '');
    if (!is_dir($d)) @mkdir($d, 0755, true);
    return $d;
}

function pk_load(): array
{
    $d = json_decode((string) @file_get_contents(pk_dir() . '/players.json'), true);
    return ['roster' => is_array($d['roster'] ?? null) ? $d['roster'] : null, 'photos' => is_array($d['photos'] ?? null) ? $d['photos'] : []];
}

function pk_save(array $d): void
{
    $f = pk_dir() . '/players.json';
    file_put_contents($f . '.tmp', json_encode(['roster' => $d['roster'], 'photos' => (object) $d['photos']], JSON_UNESCAPED_UNICODE), LOCK_EX);
    @rename($f . '.tmp', $f);
}

function pk_id_ok(string $id): bool { return (bool) preg_match('/^[A-Za-z0-9_-]{1,40}$/', $id); }

/** a roster sent by the game / the admin page → only clean entries */
function pk_clean_roster(array $in): array
{
    $out = []; $seen = [];
    foreach ($in as $p) {
        if (!is_array($p)) continue;
        $id = (string) ($p['id'] ?? ''); $c = strtolower((string) ($p['c'] ?? ''));
        $name = mb_strtoupper(trim(preg_replace('/\s+/', ' ', (string) ($p['name'] ?? ''))));
        if (!pk_id_ok($id) || isset($seen[$id]) || $name === '' || !preg_match('/^[a-z]{2}(-[a-z]{2,4})?$/', $c)) continue;
        $n = (int) ($p['n'] ?? 10); if ($n < 1 || $n > 99) $n = 10;
        $out[] = ['id' => $id, 'name' => mb_substr($name, 0, 20), 'c' => $c, 'n' => $n] + (!empty($p['mine']) ? ['mine' => true] : []);
        $seen[$id] = 1;
        if (count($out) >= 400) break;
    }
    return $out;
}

/** a picture → <id>.jpg (only real images, max 2 MB) */
function pk_put_photo(string $id, string $bytes, bool $ai): ?string
{
    if (!pk_id_ok($id)) return 'Unknown player';
    if (strlen($bytes) < 200 || strlen($bytes) > 2 * 1048576) return 'The picture is too small or too big.';
    $info = @getimagesizefromstring($bytes);
    if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) return 'This is not a picture.';
    file_put_contents(pk_dir('photos') . "/{$id}.jpg", $bytes, LOCK_EX);
    $d = pk_load(); $d['photos'][$id] = ['v' => time(), 'ai' => $ai, 'type' => $info['mime']]; pk_save($d);
    return null;
}

function pk_del_photo(string $id): void
{
    if (!pk_id_ok($id)) return;
    @unlink(pk_dir('photos') . "/{$id}.jpg");
    $d = pk_load(); unset($d['photos'][$id]); pk_save($d);
}
