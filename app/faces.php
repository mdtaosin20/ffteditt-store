<?php
// 😀 Faces: 2D face pictures (PNG with a see-through background) that sit on the 3D characters' heads in the games.
// Upload many PNGs or a ZIP in Admin → Faces; each face goes into an expression group (sorted by its file name, then by the AI's eyes,
// and you can move any face by hand). In the games every player gets one face from each group and it changes with the moment:
// waiting 😐 · kicking 😤 · ball near the cup 😮 · won 😄 · missed 😱 · lost 😢.
// Files: DATA_DIR/faces/list.json + DATA_DIR/faces/files/<id>.png (256×256).

const FC_EXPR = [
    'normal'   => ['😐', 'Normal', 'waiting, standing'],
    'kick'     => ['😤', 'Kick', 'power, angry, determined'],
    'surprise' => ['😮', 'Surprised', 'the ball is near the cup'],
    'happy'    => ['😄', 'Happy', 'won, laughing'],
    'shock'    => ['😱', 'Shocked', 'missed, scared'],
    'sad'      => ['😢', 'Sad', 'lost, crying'],
];

function fc_dir(string $sub = ''): string
{
    $d = DATA_DIR . '/faces' . ($sub !== '' ? '/' . $sub : '');
    if (!is_dir($d)) @mkdir($d, 0755, true);
    return $d;
}
function fc_list(): array { $j = json_decode((string) @file_get_contents(fc_dir() . '/list.json'), true); return is_array($j) ? $j : []; }
function fc_save(array $l): void { file_put_contents(fc_dir() . '/list.json', json_encode(array_values($l), JSON_UNESCAPED_UNICODE), LOCK_EX); }
function fc_file(string $id): string { return fc_dir('files') . '/' . $id . '.png'; }

/** the expression from a file name ("happy_02.png", "angry face.png") — '' when the name says nothing */
function fc_guess(string $name): string
{
    $n = strtolower(preg_replace('/\.[a-z0-9]+$/i', '', basename($name)));
    $words = [
        'happy' => ['happy', 'smile', 'smiling', 'grin', 'laugh', 'joy', 'lol', 'win', 'yay', 'glad', 'cheer'],
        'sad' => ['sad', 'cry', 'crying', 'tear', 'upset', 'lose', 'lost', 'sorrow', 'unhappy', 'depress'],
        'shock' => ['shock', 'scare', 'scared', 'fear', 'horror', 'terrified', 'panic', 'scream', 'omg'],
        'surprise' => ['surprise', 'wow', 'amazed', 'astonish', 'whoa', 'gasp', 'oh'],
        'kick' => ['angry', 'mad', 'rage', 'furious', 'determined', 'serious', 'power', 'fight', 'grr', 'kick', 'effort', 'strain', 'focus'],
        'normal' => ['normal', 'neutral', 'calm', 'default', 'idle', 'plain', 'blank', 'chill'],
    ];
    foreach ($words as $e => $ws) foreach ($ws as $w) if (preg_match('/(^|[^a-z])' . $w . '/', $n)) return $e;
    return '';
}

/** one picture → a 256×256 PNG face (transparent background kept). Returns the face or an error text. */
function fc_add_image(string $bytes, string $name, array &$list, array &$seen)
{
    if (strlen($bytes) < 60 || strlen($bytes) > 8 * 1048576) return 'too big or empty';
    $im = @imagecreatefromstring($bytes);
    if (!$im) return 'not a picture';
    $w = imagesx($im); $h = imagesy($im);
    if ($w < 16 || $h < 16) { imagedestroy($im); return 'too small'; }
    // square canvas, the picture in the middle
    $S = 256; $out = imagecreatetruecolor($S, $S);
    imagealphablending($out, false); imagesavealpha($out, true);
    imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
    imagealphablending($out, true);
    $k = $S / max($w, $h); $nw = (int) round($w * $k); $nh = (int) round($h * $k);
    imagecopyresampled($out, $im, (int) (($S - $nw) / 2), (int) (($S - $nh) / 2), 0, 0, $nw, $nh, $w, $h);
    imagedestroy($im);
    imagealphablending($out, false); imagesavealpha($out, true);
    ob_start(); imagepng($out, null, 6); $png = (string) ob_get_clean(); imagedestroy($out);
    $hash = md5($png);
    if (isset($seen[$hash])) return 'same face again';
    $id = 'f' . bin2hex(random_bytes(5));
    file_put_contents(fc_file($id), $png);
    $guess = fc_guess($name);
    $f = ['id' => $id, 'name' => mb_substr(preg_replace('/\.[a-z0-9]+$/i', '', basename($name)), 0, 40), 'expr' => $guess, 'by' => $guess !== '' ? 'name' : '', 'on' => true, 'hash' => $hash, 'added' => time()];
    $list[] = $f; $seen[$hash] = true;
    return $f;
}

/** an uploaded file (PNG / WEBP / JPG, or a ZIP full of them) → faces. Returns [added, skipped] */
function fc_import(string $path, string $name): array
{
    $list = fc_list(); $seen = []; foreach ($list as $f) $seen[$f['hash'] ?? ''] = true;
    $added = 0; $skipped = 0;
    $fh = fopen($path, 'rb'); $head = (string) fread($fh, 4); fclose($fh);
    if ($head === "PK\x03\x04") {
        if (!class_exists('ZipArchive')) return [0, 0, 'This hosting cannot open ZIP files — upload the PNGs themselves.'];
        $z = new ZipArchive();
        if ($z->open($path) !== true) return [0, 0, 'The ZIP could not be opened.'];
        @set_time_limit(300);
        for ($i = 0; $i < min($z->numFiles, 3000); $i++) {
            $st = $z->statIndex($i); $n = (string) $st['name'];
            if (str_ends_with($n, '/') || str_contains($n, '__MACOSX') || str_starts_with(basename($n), '.')) continue;
            if (!preg_match('/\.(png|webp|jpe?g)$/i', $n)) continue;
            if ($st['size'] > 8 * 1048576) { $skipped++; continue; }
            $r = fc_add_image((string) $z->getFromIndex($i), $n, $list, $seen);
            if (is_array($r)) $added++; else $skipped++;
        }
        $z->close();
    } else {
        $r = fc_add_image((string) file_get_contents($path), $name, $list, $seen);
        if (is_array($r)) $added++; else { $skipped++; if ($r === 'not a picture') { fc_save($list); return [0, 1, 'This is not a picture or a ZIP.']; } }
    }
    fc_save($list);
    return [$added, $skipped, ''];
}

/** 🤖 the AI looks at up to 20 unsorted faces at once (one contact sheet, numbered) and names each one's expression */
function fc_ai_sort(int $max = 20, ?callable $ask = null): array
{
    $list = fc_list();
    $todo = [];
    foreach ($list as $i => $f) if (($f['expr'] ?? '') === '' && empty($f['ai']) && !empty($f['on'])) { $todo[] = $i; if (count($todo) >= $max) break; }
    $left = count(array_filter($list, fn ($f) => ($f['expr'] ?? '') === '' && empty($f['ai']) && !empty($f['on'])));
    if (!$todo) return ['done' => 0, 'left' => 0];
    if (!$ask && (!function_exists('bp_ai_ok') || !bp_ai_ok())) return ['error' => 'No AI key saved (AI Replies or My AI Agent) — sort the faces by hand: tap faces, then a group.'];
    // contact sheet: 5 across, 200px cells, skin-coloured like a character's head, a number in the corner
    $C = 200; $cols = 5; $rows = (int) ceil(count($todo) / $cols);
    $sheet = imagecreatetruecolor($C * $cols, $C * $rows);
    imagefill($sheet, 0, 0, imagecolorallocate($sheet, 250, 250, 250));
    $skin = imagecolorallocate($sheet, 236, 196, 120); $ink = imagecolorallocate($sheet, 200, 0, 0); $white = imagecolorallocate($sheet, 255, 255, 255);
    foreach ($todo as $k => $i) {
        $x = ($k % $cols) * $C; $y = intdiv($k, $cols) * $C;
        imagefilledrectangle($sheet, $x + 4, $y + 4, $x + $C - 5, $y + $C - 5, $skin);
        $im = @imagecreatefrompng(fc_file($list[$i]['id']));
        if ($im) { imagealphablending($sheet, true); imagecopyresampled($sheet, $im, $x + 10, $y + 10, 0, 0, $C - 20, $C - 20, imagesx($im), imagesy($im)); imagedestroy($im); }
        imagefilledrectangle($sheet, $x + 4, $y + 4, $x + 40, $y + 30, $white);
        imagestring($sheet, 5, $x + 10, $y + 8, (string) ($k + 1), $ink);
    }
    ob_start(); imagejpeg($sheet, null, 85); $jpg = base64_encode((string) ob_get_clean()); imagedestroy($sheet);
    $sys = 'You sort cartoon face pictures by their facial expression, for a kids football game where 3D characters show faces. Answer ONLY with JSON.';
    $txt = 'The picture shows ' . count($todo) . ' numbered cartoon faces (red number top-left of each cell). For each number pick ONE group:'
        . "\nnormal = calm, neutral, plain smile, bored, cool\nkick = angry, determined, serious, gritting teeth, fierce\nsurprise = surprised, amazed, mouth open \"oh\"\nhappy = very happy, laughing, big grin, excited\nshock = scared, shocked, horrified, screaming\nsad = sad, crying, tears, disappointed"
        . "\nskip = not a usable face (no eyes/mouth, has text, a logo or a brand, an object, offensive)"
        . "\nReply like {\"1\":\"happy\",\"2\":\"normal\"} with every number from 1 to " . count($todo) . '.';
    $ans = $ask ? $ask($sys, $txt, [$jpg]) : bp_ai_vision($sys, $txt, [$jpg], 2500);
    if ($ans === null) return ['error' => 'The AI did not answer: ' . ($GLOBALS['bp_ai_err'] ?? '?')];
    $j = null;
    if (preg_match('/\{.*\}/s', $ans, $m)) $j = json_decode($m[0], true);
    if (!is_array($j)) { preg_match_all('/"?(\d+)"?\s*:\s*"([a-z]+)"/i', $ans, $mm, PREG_SET_ORDER); $j = []; foreach ($mm as $x) $j[$x[1]] = $x[2]; }
    $done = 0;
    foreach ($todo as $k => $i) {
        $e = strtolower(trim((string) ($j[(string) ($k + 1)] ?? '')));
        $list[$i]['ai'] = 1;
        if (isset(FC_EXPR[$e])) { $list[$i]['expr'] = $e; $list[$i]['by'] = 'ai'; $done++; }
        elseif ($e === 'skip') { $list[$i]['on'] = false; $list[$i]['by'] = 'ai'; $done++; }
    }
    fc_save($list);
    return ['done' => $done, 'left' => max(0, $left - count($todo))];
}

/** what the games read: the switched-on faces, by expression */
function fc_for_game(): array
{
    $g = array_fill_keys(array_keys(FC_EXPR), []);
    foreach (fc_list() as $f) if (!empty($f['on']) && isset($g[$f['expr'] ?? ''])) $g[$f['expr']][] = '/api/facefile.php?id=' . $f['id'];
    return $g;
}
