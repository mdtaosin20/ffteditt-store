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
            echo json_encode($r + ['ai_key' => ai_key() !== ''], JSON_UNESCAPED_UNICODE); exit;
        }
        $m = tg_mine(); $list = (array) ($m[$g] ?? []);
        if ($do === 'tgsave') foreach ((array) json_decode((string) ($_POST['titles'] ?? '[]'), true) as $t) { $t = mb_substr(trim((string) $t), 0, 100); if ($t !== '' && !in_array($t, $list, true)) $list[] = $t; }
        if ($do === 'tgdel') $list = array_values(array_filter($list, fn ($t) => $t !== (string) ($_POST['title'] ?? '')));
        $m[$g] = array_slice($list, -500); tg_mine_save($m);
        $usedF = array_flip(aus_used());
        echo json_encode(['mine' => array_map(fn ($t) => ['t' => $t, 'used' => isset($usedF[aus_norm($t)])], $m[$g])], JSON_UNESCAPED_UNICODE); exit;
    }
    http_response_code(400); exit;
}

page_start('Title Generator', 'titles', $admin);
?>
<div class="page-head"><div>
  <h1>🏷 Title Generator</h1>
  <p class="muted">Pick a game → ✨ Generate → copy the titles, or ⭐ save them: Auto Shorts then uses your saved titles first (each one once).</p>
</div></div>
<?php require APP_DIR . '/titlegen_ui.php'; ?>
<?php page_end();
