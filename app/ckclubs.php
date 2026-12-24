<?php
// 🛡️ Club Kick clubs + logos, kept on the website (one place → every phone and computer shows the same).
// roster: [{id,name,s,c1,c2,c3,st,on}] (s = short name, c1 shirt, c2 second colour, c3 shorts, st = striped shirt)
// logos: ffteditt_data/ck/logos/<id>.img — only pictures the owner uploads (nothing is built in)

const CK_DV = 2;   // the version of the start list (2 = 50 clubs)

function ck_dir(string $sub = ''): string
{
    $d = DATA_DIR . '/ck' . ($sub !== '' ? '/' . $sub : '');
    if (!is_dir($d)) @mkdir($d, 0755, true);
    return $d;
}

/** the clubs that are there from the start: names and their kit colours */
function ck_defaults(): array
{
    $D = [
        ['realmadrid', 'Real Madrid', 'RMA', '#ffffff', '#febe10', '#ffffff', false],
        ['barcelona', 'Barcelona', 'BAR', '#a50044', '#004d98', '#004d98', true],
        ['manutd', 'Man United', 'MUN', '#da291c', '#ffffff', '#ffffff', false],
        ['liverpool', 'Liverpool', 'LIV', '#c8102e', '#f6eb61', '#c8102e', false],
        ['mancity', 'Man City', 'MCI', '#6cabdd', '#1c2c5b', '#ffffff', false],
        ['bayern', 'Bayern', 'BAY', '#dc052d', '#ffffff', '#dc052d', false],
        ['psg', 'PSG', 'PSG', '#004170', '#da291c', '#004170', false],
        ['alnassr', 'Al Nassr', 'NAS', '#ffd700', '#1e3a8a', '#1e3a8a', false],
        ['intermiami', 'Inter Miami', 'MIA', '#f7b5cd', '#231f20', '#231f20', false],
        ['juventus', 'Juventus', 'JUV', '#ffffff', '#111111', '#111111', true],
        ['chelsea', 'Chelsea', 'CHE', '#034694', '#ffffff', '#034694', false],
        ['arsenal', 'Arsenal', 'ARS', '#ef0107', '#ffffff', '#ffffff', false],
        ['acmilan', 'AC Milan', 'MIL', '#fb090b', '#111111', '#ffffff', true],
        ['intermilan', 'Inter Milan', 'INT', '#0068a8', '#111111', '#111111', true],
        ['atletico', 'Atletico Madrid', 'ATM', '#cb3524', '#ffffff', '#1c2c5b', true],
        ['dortmund', 'Dortmund', 'BVB', '#fde100', '#111111', '#111111', false],
        ['tottenham', 'Tottenham', 'TOT', '#ffffff', '#132257', '#132257', false],
        ['alhilal', 'Al Hilal', 'HIL', '#005bac', '#ffffff', '#005bac', false],
        ['flamengo', 'Flamengo', 'FLA', '#c4122e', '#111111', '#ffffff', true],
        ['bocajuniors', 'Boca Juniors', 'BOC', '#103f79', '#f3b229', '#103f79', false],
        ['riverplate', 'River Plate', 'RIV', '#ffffff', '#e30613', '#111111', false],
        ['galatasaray', 'Galatasaray', 'GAL', '#a90432', '#fdb912', '#a90432', false],
        ['fenerbahce', 'Fenerbahce', 'FEN', '#ffed00', '#0a1f5c', '#ffffff', true],
        ['benfica', 'Benfica', 'BEN', '#e83030', '#ffffff', '#ffffff', false],
        ['porto', 'Porto', 'POR', '#00428c', '#ffffff', '#ffffff', true],
        ['sporting', 'Sporting CP', 'SCP', '#008057', '#ffffff', '#111111', true],
        ['ajax', 'Ajax', 'AJA', '#ffffff', '#d2122e', '#ffffff', false],
        ['napoli', 'Napoli', 'NAP', '#12a0d7', '#ffffff', '#ffffff', false],
        ['roma', 'Roma', 'ROM', '#8e1f2f', '#f0bc42', '#8e1f2f', false],
        ['newcastle', 'Newcastle', 'NEW', '#111111', '#ffffff', '#111111', true],
        ['marseille', 'Marseille', 'OM', '#ffffff', '#2faee0', '#ffffff', false],
        ['leverkusen', 'Leverkusen', 'B04', '#e32221', '#111111', '#111111', false],
        ['alittihad', 'Al Ittihad', 'ITT', '#fdd116', '#111111', '#111111', true],
        ['celtic', 'Celtic', 'CEL', '#018749', '#ffffff', '#ffffff', true],
        ['rangers', 'Rangers', 'RAN', '#1b458f', '#ffffff', '#ffffff', false],
        ['lazio', 'Lazio', 'LAZ', '#87d8f7', '#ffffff', '#ffffff', false],
        ['sevilla', 'Sevilla', 'SEV', '#ffffff', '#d71920', '#ffffff', false],
        ['valencia', 'Valencia', 'VAL', '#ffffff', '#111111', '#111111', false],
        ['astonvilla', 'Aston Villa', 'AVL', '#670e36', '#95bfe5', '#ffffff', false],
        ['westham', 'West Ham', 'WHU', '#7a263a', '#1bb1e7', '#ffffff', false],
        ['everton', 'Everton', 'EVE', '#003399', '#ffffff', '#ffffff', false],
        ['santos', 'Santos', 'SAN', '#ffffff', '#111111', '#ffffff', false],
        ['palmeiras', 'Palmeiras', 'PAL', '#006437', '#ffffff', '#ffffff', false],
        ['corinthians', 'Corinthians', 'COR', '#ffffff', '#111111', '#111111', false],
        ['lagalaxy', 'LA Galaxy', 'LAG', '#ffffff', '#00245d', '#ffffff', false],
        ['psv', 'PSV', 'PSV', '#ed1c24', '#ffffff', '#ffffff', true],
        ['besiktas', 'Besiktas', 'BJK', '#111111', '#ffffff', '#111111', true],
        ['alahly', 'Al Ahly', 'AHL', '#e21b22', '#ffffff', '#ffffff', false],
        ['leipzig', 'RB Leipzig', 'RBL', '#ffffff', '#dd0741', '#ffffff', false],
        ['monaco', 'Monaco', 'ASM', '#e51b22', '#ffffff', '#ffffff', false],
    ];
    return array_map(fn ($c) => ['id' => $c[0], 'name' => $c[1], 's' => $c[2], 'c1' => $c[3], 'c2' => $c[4], 'c3' => $c[5], 'st' => $c[6], 'on' => true], $D);
}

function ck_load(): array
{
    $d = json_decode((string) @file_get_contents(ck_dir() . '/clubs.json'), true);
    $r = is_array($d['roster'] ?? null) ? $d['roster'] : null;
    if ($r && (int) ($d['dv'] ?? 1) < CK_DV) {   // new clubs from the start were added since this list was saved: they come once (a club deleted later stays deleted)
        $have = array_flip(array_column($r, 'id'));
        foreach (ck_defaults() as $c) if (!isset($have[$c['id']])) $r[] = $c;
    }
    return ['roster' => $r ?: ck_defaults(), 'logos' => is_array($d['logos'] ?? null) ? $d['logos'] : []];
}

function ck_save(array $d): void
{
    $f = ck_dir() . '/clubs.json';
    file_put_contents($f . '.tmp', json_encode(['dv' => CK_DV, 'roster' => array_values($d['roster']), 'logos' => (object) $d['logos']], JSON_UNESCAPED_UNICODE), LOCK_EX);
    @rename($f . '.tmp', $f);
}

function ck_id_ok(string $id): bool { return (bool) preg_match('/^[a-z0-9_-]{1,40}$/', $id); }

/** a list sent by the admin page / the game → only clean entries */
function ck_clean_roster(array $in): array
{
    $out = []; $seen = [];
    $col = fn ($c, $d) => preg_match('/^#[0-9a-f]{6}$/i', (string) $c) ? strtolower((string) $c) : $d;
    foreach ($in as $c) {
        if (!is_array($c)) continue;
        $id = strtolower((string) ($c['id'] ?? ''));
        $name = trim(preg_replace('/\s+/', ' ', (string) ($c['name'] ?? '')));
        if (!ck_id_ok($id) || isset($seen[$id]) || $name === '') continue;
        $s = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($c['s'] ?? '')));
        if ($s === '') $s = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $name), 0, 3));
        $out[] = ['id' => $id, 'name' => mb_substr($name, 0, 22), 's' => substr($s, 0, 4), 'c1' => $col($c['c1'] ?? '', '#ffffff'), 'c2' => $col($c['c2'] ?? '', '#111111'),
                  'c3' => $col($c['c3'] ?? '', $col($c['c2'] ?? '', '#111111')), 'st' => !empty($c['st']), 'on' => !isset($c['on']) || !empty($c['on'])];
        $seen[$id] = 1;
        if (count($out) >= 200) break;
    }
    return $out;
}

/** a logo picture → <id>.img (only real images, max 2 MB) */
function ck_put_logo(string $id, string $bytes): ?string
{
    if (!ck_id_ok($id)) return 'Unknown club';
    if (strlen($bytes) < 100 || strlen($bytes) > 2 * 1048576) return 'ছবিটা খুব ছোট বা খুব বড় (২ MB পর্যন্ত)।';
    $info = @getimagesizefromstring($bytes);
    if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) return 'এটা ছবি না (JPG / PNG / WEBP দাও)।';
    file_put_contents(ck_dir('logos') . "/{$id}.img", $bytes, LOCK_EX);
    $d = ck_load(); $d['logos'][$id] = ['v' => time(), 'type' => $info['mime']]; ck_save($d);
    return null;
}

function ck_del_logo(string $id): void
{
    if (!ck_id_ok($id)) return;
    @unlink(ck_dir('logos') . "/{$id}.img");
    $d = ck_load(); unset($d['logos'][$id]); ck_save($d);
}
