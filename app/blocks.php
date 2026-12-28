<?php
// 🧱 Block Studio: block characters made in the panel (no file: just their rig type, the colour of each part and a face).
// DATA_DIR/blocks/list.json + DATA_DIR/blocks/thumbs/<id>.png. The games get them with the other characters (/api/chars.php).

const BL_PARTS = ['head', 'hair', 'body', 'armL', 'armLlow', 'armR', 'armRlow', 'legL', 'legLlow', 'legR', 'legRlow'];
const BL_HAIR = ['none', 'short', 'fringe', 'spiky', 'long', 'bun', 'cap'];

function bl_dir(string $sub = ''): string
{
    $d = DATA_DIR . '/blocks' . ($sub !== '' ? '/' . $sub : '');
    if (!is_dir($d)) @mkdir($d, 0755, true);
    return $d;
}
function bl_list(): array { $j = json_decode((string) @file_get_contents(bl_dir() . '/list.json'), true); return is_array($j) ? $j : []; }
function bl_save(array $l): void { file_put_contents(bl_dir() . '/list.json', json_encode(array_values($l), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX); }
function bl_find(string $id): ?array { foreach (bl_list() as $b) if ($b['id'] === $id) return $b; return null; }

/** a clean block character from what the page sent */
function bl_clean(array $in, ?array $old = null): array
{
    $c = [];
    foreach (BL_PARTS as $p) {   // (arms / legs saved before they had two halves: the lower half takes the same colour)
        $v = (string) ($in['colors'][$p] ?? ($old['colors'][$p] ?? ($old['colors'][preg_replace('/low$/', '', $p)] ?? '')));
        $c[$p] = preg_match('/^#[0-9a-f]{6}$/i', $v) ? strtolower($v) : ($p === 'hair' ? '#3b2a1e' : '#cccccc');
    }
    $face = (string) ($in['face'] ?? '');
    return [
        'id' => $old['id'] ?? ('b' . bin2hex(random_bytes(5))),
        'name' => mb_substr(trim((string) ($in['name'] ?? '')) ?: 'Block character', 0, 40),
        'rig' => ($in['rig'] ?? '') === 'r6' ? 'r6' : 'r15',
        'colors' => $c,
        'face' => preg_match('/^f[a-f0-9]{10}$/', $face) ? $face : '',
        'hair' => in_array($in['hair'] ?? '', BL_HAIR, true) ? $in['hair'] : 'none',
        'scale' => round(max(0.6, min(1.4, (float) ($in['scale'] ?? 1))), 2),
        'on' => !empty($in['on']),
        'games' => array_keys(CH_GAMES),
        'added' => $old['added'] ?? time(),
        'ver' => time(),
        'thumb' => !empty($old['thumb']),
    ];
}

/** for the games: the switched-on block characters, in the same list as the uploaded ones */
function bl_for_game(string $game): array
{
    $out = [];
    foreach (bl_list() as $b) if (!empty($b['on']) && in_array($game, $b['games'] ?? [], true)) $out[] = [
        'id' => $b['id'], 'name' => '🧱 ' . $b['name'], 'block' => ['rig' => $b['rig'], 'colors' => $b['colors'], 'hair' => $b['hair'] ?? 'none', 'face' => $b['face'] ? '/api/facefile.php?id=' . $b['face'] : ''],
        'thumbUrl' => !empty($b['thumb']) ? '/api/blockthumb.php?id=' . $b['id'] . '&v=' . (int) $b['ver'] : '', 'v' => (int) $b['ver'],
        'scale' => (float) ($b['scale'] ?? 1), 'rot' => 0, 'lift' => 0.0, 'face' => ['on' => true],
    ];
    return $out;
}
