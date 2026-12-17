<?php
// 🏷 Title Generator: hook titles for YouTube Shorts (any game, worldwide audience, as many as you want).
require __DIR__ . '/../_boot.php';
$admin = require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $do = (string) ($_POST['do'] ?? '');
    if ($do === 'tgcfg') { header('Content-Type: application/json; charset=utf-8'); tg_cfg_save($_POST); echo json_encode(['ok' => true, 'cfg' => tg_cfg()]); exit; }
    if (in_array($do, ['tg', 'tgsave', 'tgdel'], true)) {   // 🏷 Title Generator (answers in JSON)
        header('Content-Type: application/json; charset=utf-8');
        $g = (string) ($_POST['game'] ?? ''); if (!isset(tg_games()[$g])) { echo json_encode(['error' => 'Choose a game.']); exit; }
        if ($do === 'tg') {
            @set_time_limit(90);
            $r = tg_generate($g, (int) ($_POST['n'] ?? 10), (array) json_decode((string) ($_POST['have'] ?? '[]'), true), (array) json_decode((string) ($_POST['styles'] ?? '[]'), true), !empty($_POST['ai']));
            echo json_encode($r + ['ai_key' => tg_ai_ready()], JSON_UNESCAPED_UNICODE); exit;
        }
        $m = tg_mine(); $list = (array) ($m[$g] ?? []);
        if ($do === 'tgsave') foreach ((array) json_decode((string) ($_POST['titles'] ?? '[]'), true) as $t) { $t = mb_substr(trim((string) $t), 0, 100); if ($t !== '' && !in_array($t, $list, true)) $list[] = $t; }
        if ($do === 'tgdel') $list = array_values(array_filter($list, fn ($t) => $t !== (string) ($_POST['title'] ?? '')));
        $m[$g] = array_slice($list, -500); tg_mine_save($m);
        $usedF = array_flip(aus_used());
        $views = [];   // 👁 how a saved title did once it was posted (Buffer + Zernio numbers)
        foreach (gb_load('posts') as $p) { $k = tg_key((string) $p['title']); $views[$k] = ($views[$k] ?? 0) + (int) ($p['m']['views'] ?? 0); }
        foreach (zs_load('posts') as $p) { $k = tg_key((string) $p['title']); $views[$k] = max($views[$k] ?? 0, (int) $p['views']); }
        echo json_encode(['mine' => array_map(fn ($t) => ['t' => $t, 'used' => isset($usedF[aus_norm($t)]) || isset($views[tg_key($t)]), 'v' => $views[tg_key($t)] ?? 0], $m[$g])], JSON_UNESCAPED_UNICODE); exit;
    }
    http_response_code(400); exit;
}

page_start('Title Generator', 'titles', $admin);
?>
<div class="page-head"><div>
  <h1>🏷 টাইটেল জেনারেটর</h1>
  <p class="muted">গেম বাছো → ✨ বানাও → কপি করো বা ⭐ রেখে দাও। রেখে দেওয়া টাইটেল ভিডিওতে আগে ব্যবহার হয় — প্রতিটা একবার।</p>
</div></div>
<?php require APP_DIR . '/titlegen_ui.php'; ?>
<?php page_end();
