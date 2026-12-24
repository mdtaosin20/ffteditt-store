<?php
// 🖼 Screenshots: pictures kept in folders (one per game by default) — the background remover works in the browser.

function shots_dir(): string { $d = DATA_DIR . '/shots'; if (!is_dir($d)) @mkdir($d, 0700, true); return $d; }

function shots_slug(string $name): string
{
    $s = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '-', $name), '-'));
    return substr($s, 0, 40);
}

// the folders, made the first time (one per game + thumbnails)
function shots_folders(): array
{
    $base = shots_dir();
    if (!is_file($base . '/.made')) {
        foreach (['Club Kick', 'Number Kick', 'Hero Kick', 'Action Kick', 'Cup Kick', 'Player Kick', 'Thumbnails'] as $n) shots_folder_make($n);
        @file_put_contents($base . '/.made', '1');
    }
    $out = [];
    foreach (glob($base . '/*', GLOB_ONLYDIR) ?: [] as $d) {
        $slug = basename($d);
        $name = is_file($d . '/.name') ? trim((string) file_get_contents($d . '/.name')) : $slug;
        $out[] = ['slug' => $slug, 'name' => $name !== '' ? $name : $slug, 'count' => count(shots_files($slug)), 't' => (int) @filemtime($d . '/.name')];
    }
    usort($out, fn($a, $b) => $a['t'] <=> $b['t'] ?: strcmp($a['name'], $b['name']));
    return $out;
}

function shots_folder_path(string $slug): ?string
{
    if (!preg_match('/^[a-z0-9][a-z0-9-]{0,39}$/', $slug)) return null;
    $d = shots_dir() . '/' . $slug;
    return is_dir($d) ? $d : null;
}

function shots_folder_make(string $name): ?string
{
    $name = trim(mb_substr($name, 0, 40));
    $slug = shots_slug($name);
    if ($slug === '') return null;
    $d = shots_dir() . '/' . $slug;
    if (!is_dir($d)) { @mkdir($d, 0700, true); @file_put_contents($d . '/.name', $name); }
    return $slug;
}

function shots_files(string $slug): array
{
    $d = shots_folder_path($slug);
    if ($d === null) return [];
    $out = [];
    foreach (glob($d . '/*.{png,jpg,jpeg,webp}', GLOB_BRACE) ?: [] as $f) {
        $out[] = ['name' => basename($f), 'size' => filesize($f), 't' => filemtime($f)];
    }
    usort($out, fn($a, $b) => $b['t'] <=> $a['t']);
    return $out;
}

function shots_file_path(string $slug, string $file): ?string
{
    $d = shots_folder_path($slug);
    if ($d === null || !preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,90}\.(png|jpe?g|webp)$/', $file)) return null;
    $p = $d . '/' . $file;
    return is_file($p) ? $p : null;
}

// a new picture: checked to really be a picture, a clean unique file name
function shots_save(string $slug, string $tmp, string $origName): array
{
    $d = shots_folder_path($slug);
    if ($d === null) return ['error' => 'No such folder.'];
    $info = @getimagesize($tmp);
    $ext = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'][$info['mime'] ?? ''] ?? null;
    if ($ext === null) return ['error' => 'Only PNG, JPG or WEBP pictures.'];
    $base = preg_replace('/\.[A-Za-z0-9]+$/', '', $origName);
    $base = trim(preg_replace('/[^A-Za-z0-9_-]+/', '_', $base), '_-') ?: 'picture';
    $base = substr($base, 0, 60);
    $name = $base . '.' . $ext;
    for ($i = 2; is_file($d . '/' . $name); $i++) $name = $base . '_' . $i . '.' . $ext;
    if (!@move_uploaded_file($tmp, $d . '/' . $name) && !@rename($tmp, $d . '/' . $name)) return ['error' => 'Could not save the picture.'];
    @chmod($d . '/' . $name, 0600);
    return ['ok' => true, 'name' => $name];
}

function shots_folder_delete(string $slug): bool
{
    $d = shots_folder_path($slug);
    if ($d === null) return false;
    foreach (glob($d . '/{,.}*', GLOB_BRACE) ?: [] as $f) if (is_file($f)) @unlink($f);
    return @rmdir($d);
}
