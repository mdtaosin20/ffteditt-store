<?php
// 👥 Player Kick players + photos, kept on the website (one place → every phone and computer shows the same).
// roster: [{id,name,c,n,mine}] · photos: ffteditt_data/pk/photos/<id>.jpg with a version (and whether the AI made it)

function pk_dir(string $sub = ''): string
{
    $d = DATA_DIR . '/pk' . ($sub !== '' ? '/' . $sub : '');
    if (!is_dir($d)) @mkdir($d, 0755, true);
    return $d;
}

const PK_DV = 2;   // the version of the start list (2 = + 12 legends and stars); a saved list gets the new ones once

/** players added to the start list later: they go once into a list that was already saved (not again if deleted after) */
function pk_new_players(): array
{
    return [
        ['id' => 'beckham', 'name' => 'BECKHAM', 'c' => 'gb', 'n' => 7],
        ['id' => 'ronaldinho', 'name' => 'RONALDINHO', 'c' => 'br', 'n' => 10],
        ['id' => 'benzema', 'name' => 'BENZEMA', 'c' => 'fr', 'n' => 9],
        ['id' => 'ramos', 'name' => 'RAMOS', 'c' => 'es', 'n' => 4],
        ['id' => 'marcelo', 'name' => 'MARCELO', 'c' => 'br', 'n' => 12],
        ['id' => 'james', 'name' => 'JAMES', 'c' => 'co', 'n' => 10],
        ['id' => 'pogba', 'name' => 'POGBA', 'c' => 'fr', 'n' => 6],
        ['id' => 'dybala', 'name' => 'DYBALA', 'c' => 'ar', 'n' => 21],
        ['id' => 'suarez', 'name' => 'SUÁREZ', 'c' => 'uy', 'n' => 9],
        ['id' => 'ibrahimovic', 'name' => 'IBRAHIMOVIĆ', 'c' => 'se', 'n' => 10],
        ['id' => 'arda', 'name' => 'ARDA GÜLER', 'c' => 'tr', 'n' => 15],
        ['id' => 'doue', 'name' => 'DOUÉ', 'c' => 'fr', 'n' => 14],
    ];
}

function pk_load(): array
{
    $d = json_decode((string) @file_get_contents(pk_dir() . '/players.json'), true);
    $r = is_array($d['roster'] ?? null) ? $d['roster'] : null;
    if ($r && (int) ($d['dv'] ?? 1) < PK_DV) {
        $norm = fn ($t) => preg_replace('/[^a-z0-9]/', '', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', (string) $t) ?: (string) $t));
        $ids = array_flip(array_column($r, 'id')); $names = array_flip(array_map($norm, array_column($r, 'name')));
        foreach (pk_new_players() as $p) if (!isset($ids[$p['id']]) && !isset($names[$norm($p['name'])])) $r[] = $p;   // (not twice if the owner already added him by hand)
    }
    return ['roster' => $r, 'photos' => is_array($d['photos'] ?? null) ? $d['photos'] : []];
}

function pk_save(array $d): void
{
    $f = pk_dir() . '/players.json';
    file_put_contents($f . '.tmp', json_encode(['dv' => PK_DV, 'roster' => $d['roster'], 'photos' => (object) $d['photos']], JSON_UNESCAPED_UNICODE), LOCK_EX);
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
