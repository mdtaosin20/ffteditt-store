<?php
// 🧍 Characters: your own 3D characters (Blender / Blockbench → .glb / .gltf) for the games.
// Files live in DATA_DIR/chars; the games read them through /api/charfile.php and /api/chars.php.

const CH_GAMES = ['cupkick' => 'Cup Kick', 'herokick' => 'Hero Kick', 'numkick' => 'Number Kick', 'clubkick' => 'Club Kick', 'playerkick' => 'Player Kick', 'actionkick' => 'Action Kick'];

function ch_dir(string $sub = ''): string
{
    $d = DATA_DIR . '/chars' . ($sub !== '' ? '/' . $sub : '');
    if (!is_dir($d)) @mkdir($d, 0755, true);
    return $d;
}
function ch_list(): array { $j = json_decode((string) @file_get_contents(ch_dir() . '/list.json'), true); return is_array($j) ? $j : []; }
function ch_save(array $l): void { file_put_contents(ch_dir() . '/list.json', json_encode(array_values($l), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX); }
function ch_file(array $c): string { return ch_dir('files') . '/' . $c['id'] . '.' . $c['ext']; }
function ch_find(string $id): ?array { foreach (ch_list() as $c) if ($c['id'] === $id) return $c; return null; }

function ch_add(string $id, string $ext, string $name, int $size): array
{
    $c = ['id' => $id, 'ext' => $ext, 'name' => mb_substr(trim(preg_replace('/\.(glb|gltf)$/i', '', $name)) ?: 'Character', 0, 40), 'size' => $size, 'added' => time(),
          'on' => true, 'scale' => 1.0, 'rot' => 0, 'lift' => 0.0, 'anims' => [], 'idle' => '', 'run' => '', 'kick' => '', 'games' => array_keys(CH_GAMES), 'thumb' => false, 'h' => 0.0];
    $l = ch_list(); $l[] = $c; ch_save($l);
    return $c;
}

/** a quick check that the file really is a glTF model (not something renamed) */
function ch_valid(string $path, string $ext): ?string
{
    $fh = fopen($path, 'rb'); $head = (string) fread($fh, 20); fclose($fh);
    if ($ext === 'glb') return substr($head, 0, 4) === 'glTF' ? null : 'This is not a .glb file — in Blender use File → Export → glTF 2.0 → Format: glTF Binary (.glb).';
    $j = json_decode((string) file_get_contents($path), true);
    if (!is_array($j) || !isset($j['asset'])) return 'This is not a .gltf file.';
    foreach (array_merge((array) ($j['buffers'] ?? []), (array) ($j['images'] ?? [])) as $b) {
        $u = (string) ($b['uri'] ?? '');
        if ($u !== '' && !str_starts_with($u, 'data:')) return 'This .gltf needs extra files (' . basename($u) . '). Export as .glb instead (one file with everything inside).';
    }
    return null;
}

/** what the games read: the switched-on characters for one game */
function ch_for_game(string $game): array
{
    $out = [];
    foreach (ch_list() as $c) if ($c['on'] && in_array($game, $c['games'], true)) $out[] = [
        'id' => $c['id'], 'name' => $c['name'], 'url' => '/api/charfile.php?id=' . $c['id'] . '&v=' . (int) ($c['ver'] ?? $c['added']),
        'scale' => (float) $c['scale'], 'rot' => (int) $c['rot'], 'lift' => (float) $c['lift'], 'h' => (float) $c['h'], 'idle' => $c['idle'], 'run' => $c['run'], 'kick' => $c['kick'],
        'rig' => (object) ($c['rig'] ?? []), 'eyes' => $c['eyes'] ?? [], 'eye_size' => (float) ($c['eye_size'] ?? 0.03), 'lid' => (string) ($c['lid'] ?? ''), 'thumb' => !empty($c['thumb']), 'v' => (int) ($c['ver'] ?? 0), 'face' => ch_face($c)];   // 🦴 auto-rig fixes + 👀 eyes
    return $out;
}

/** 😀 where the expression faces sit on this character's head (Admin → Characters): on, up/down, size, sideways, skin colour ('' = taken from the head) */
function ch_face(array $c): array
{
    $f = (array) ($c['face'] ?? []);
    return ['on' => !isset($f['on']) || !empty($f['on']), 'y' => (float) ($f['y'] ?? 0), 'x' => (float) ($f['x'] ?? 0), 's' => (float) ($f['s'] ?? 1), 'skin' => (string) ($f['skin'] ?? ''), 'cover' => !isset($f['cover']) || !empty($f['cover'])];
}
