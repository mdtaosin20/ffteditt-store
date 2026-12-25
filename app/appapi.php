<?php
// 📱 FFT Pahara v3 app — the data for its 5 tabs (home, idea, growth, videos, agent). Read with the phone's app key
// (api/pahara.php). Shapes = the SAMPLE object in pahara-app-v3.html. Nothing here shows a key or a password.

function app_iso(int $t): string { return date('c', $t ?: time()); }

function app_home(): array
{
    $s = ph_run(); $st = $s['stats'] ?? [];
    $open = (array) ($s['open'] ?? []); $ok = !$open;
    $note = $ok ? 'ওয়েবসাইট · VPS · অটো চেক · ব্যাকআপ — সব সবুজ'
        : implode(' · ', array_slice(array_map(fn ($p) => (string) ($p['title'] ?? $p['short'] ?? ''), array_values($open)), 0, 3));
    $T = gb_today(); $vn = (int) $T['now']['views']; $vb = (int) $T['before']['views'];
    $free = 0; $zs = function_exists('zc_ai_state') ? zc_ai_state() : [];
    foreach ($zs as $p => $x) if (($x['day'] ?? '') === date('Y-m-d') && !empty(ZC_AI[$p]['free'])) $free += (int) ($x['ok'] ?? 0) * 10;
    $cd = function_exists('cost_days') ? cost_days(1) : []; $cost = $cd ? (float) array_sum((array) end($cd)) : (float) ($st['ai'] ?? 0);
    $saved = function_exists('ag_load') ? (float) (ag_load('saved')[date('Y-m-d')] ?? 0) : 0.0;
    $replies = (int) ($st['replies'] ?? 0);
    // ⏰ the next video that goes out
    $nx = null; foreach (bp_list() as $v) if (!empty($v['at']) && (int) $v['at'] > time() && in_array($v['status'], ['new', 'ready', 'sent'], true) && ($nx === null || $v['at'] < $nx['at'])) $nx = $v;
    $svcs = $nx ? array_values(array_unique(array_map(fn ($p) => ['youtube' => 'YouTube', 'facebook' => 'FB', 'instagram' => 'IG'][$p['svc'] ?? ''] ?? ucfirst((string) ($p['svc'] ?? '')), (array) ($nx['posts'] ?? [])))) : [];
    return ['ok' => $ok, 'problems' => count($open), 'note' => $note,
        'today' => ['posts' => (int) ($st['videos'] ?? 0), 'posts_note' => $ok ? 'কোনো ভুল নেই' : 'সমস্যা দেখো', 'views' => $vn, 'views_change' => $vb > 0 ? (int) round(($vn - $vb) / $vb * 100) : 0,
            'replies' => $replies, 'replies_free' => min($replies, $free), 'ai_usd' => round($cost, 2), 'cache_saved' => round($saved, 2)],
        'next_post' => $nx ? ['at' => app_iso((int) $nx['at']), 'title' => (string) ($nx['title'] ?: $nx['name']), 'where' => $svcs ? implode(' · ', $svcs) : (($nx['route'] ?? '') !== '' ? '@' . $nx['route'] : 'YouTube · FB · IG'),
            'state' => $nx['status'] === 'sent' ? 'নির্ধারিত' : ($nx['title'] ? 'অপেক্ষায়' : 'টাইটেল লিখবে')] : ['at' => app_iso(time()), 'title' => 'এখন কোনো ভিডিও অপেক্ষায় নেই', 'where' => '—', 'state' => 'খালি'],
        'alerts_new' => count($open)];
}

/** the latest plan in the app's shape (makes one quietly if there is none yet) */
function app_idea(): array
{
    $h = gb_load('nv_hist', []);
    if (!$h || empty(end($h)['alt'])) { nv_send('app', '', false); $h = gb_load('nv_hist', []); }
    $x = end($h); $alt = (array) ($x['alt'] ?? []);
    $L = gb_load('learn'); $T = (array) ($L['topics'] ?? []); $HK = (array) ($L['hooks'] ?? []); $EN = (array) ($L['ends'] ?? []);
    $sc = fn ($S, $t) => isset($S[$t]) && ($S[$t]['n'] ?? 0) >= 2 ? (float) $S[$t]['score'] : null;
    $hist = [];
    foreach (array_slice(array_reverse(array_slice($h, 0, -1)), 0, 6) as $p) $hist[] = ['game' => ucwords((string) $p['game']), 'top' => (string) $p['top'], 'made' => !empty($p['made']), 'views' => isset($HK[$p['top']]) ? (int) $HK[$p['top']]['views'] : null];
    $gs = $T[$x['game']] ?? null;
    return ['id' => 'nv' . (int) $x['at'], 'at' => app_iso((int) $x['at']),
        'game' => ['text' => ucwords((string) $x['game']), 'why' => (string) ($x['why_game'] ?? ($gs ? $gs['n'] . 'টা ভিডিওর হিসাবে' : 'পরীক্ষা')), 'score' => $gs ? (float) $gs['avg'] : 0, 'test' => !$gs || ($gs['n'] ?? 0) < 3],
        'top' => ['text' => (string) $x['top'], 'score' => (float) ($sc($HK, $x['top']) ?? 0), 'test' => $sc($HK, $x['top']) === null, 'more' => array_values((array) ($alt['top'] ?? []))],
        'end' => ['text' => (string) $x['end'], 'score' => (float) ($sc($EN, $x['end']) ?? 0), 'test' => $sc($EN, $x['end']) === null, 'more' => array_values((array) ($alt['end'] ?? []))],
        'tips' => array_values((array) ($alt['tips'] ?? [])), 'history' => $hist];
}

function app_idea_done(string $id): array
{
    $h = gb_load('nv_hist', []); $at = (int) substr($id, 2);
    foreach ($h as &$x) if ((int) $x['at'] === $at) $x['made'] = time();
    unset($x); gb_store('nv_hist', $h);
    return ['ok' => true];
}

function app_growth(string $range): array
{
    $L = gb_load('learn'); $posts = gb_load('posts');
    $from = ['today' => strtotime('today'), '7d' => time() - 7 * 86400, '30d' => time() - 30 * 86400][$range] ?? strtotime('today');
    if ($range === 'today') { $T = gb_today(); $sv = (array) $T['now']['svc']; }
    else { $sv = []; foreach ($posts as $p) if ($p['sent'] >= $from) $sv[$p['svc']] = ($sv[$p['svc']] ?? 0) + (int) ($p['m']['views'] ?? 0); }
    $P = []; foreach ([['youtube', 'YouTube', '▶️', '#ef4444'], ['facebook', 'Facebook', '📘', '#3b82f6'], ['instagram', 'Instagram', '📸', '#ec4899']] as [$k, $n, $i, $c]) $P[] = ['name' => $n, 'icon' => $i, 'views' => (int) ($sv[$k] ?? 0), 'color' => $c];
    $G = []; foreach ((array) ($L['topics'] ?? []) as $g => $x) $G[] = ['name' => ucwords($g), 'score' => (float) $x['avg'], 'n' => (int) $x['n']];
    $rows = fn ($S) => array_slice(array_map(fn ($t, $x) => ['text' => $t, 'score' => (float) $x['score'], 'n' => (int) $x['n']], array_keys((array) $S), array_values((array) $S)), 0, 8);
    $BT = [];
    if (function_exists('st_table')) { $R = array_filter(st_table()['hours'] ?? [], fn ($r) => $r['score'] !== null && $r['videos'] >= 2); usort($R, fn ($a, $b) => $b['score'] <=> $a['score']); foreach (array_slice($R, 0, 3) as $i => $r) $BT[] = ['t' => $r['hour_bd'], 'star' => $i === 0]; }
    return ['range' => $range, 'platforms' => $P, 'games' => array_slice($G, 0, 8), 'tops' => $rows($L['hooks'] ?? []), 'ends' => $rows($L['ends'] ?? []), 'best_times' => $BT];
}

function app_videos(): array
{
    $W = []; $Po = []; $F = [];
    $ic = fn ($v) => implode(' ', array_unique(array_map(fn ($p) => ['youtube' => '▶️', 'facebook' => '📘', 'instagram' => '📸'][$p['svc'] ?? ''] ?? '•', (array) ($v['posts'] ?? [])))) ?: ((($v['route'] ?? '') !== '') ? '@' . $v['route'] : '▶️ 📘 📸');
    foreach (bp_list() as $v) {
        if (!empty($v['gone'])) continue;
        $game = ucwords(trim(explode(' — ', (string) ($v['about'] ?? ''))[0])) ?: '—';
        $row = ['title' => (string) ($v['title'] ?: $v['name']), 'game' => $game, 'where' => $ic($v), 'at' => app_iso((int) ($v['at'] ?: ($v['added'] ?? time())))];
        if ($v['status'] === 'error') $F[] = $row + ['state' => 'ব্যর্থ', 'kind' => 'err'];
        elseif (in_array($v['status'], ['new', 'ready'], true) || ($v['status'] === 'sent' && (int) $v['at'] > time())) $W[] = $row + ['state' => $v['status'] === 'sent' ? 'নির্ধারিত' : ($v['title'] ? 'অপেক্ষায়' : 'টাইটেল লিখবে'), 'kind' => $v['status'] === 'sent' ? 'ok' : 'test', '_t' => (int) $v['at']];
        elseif (in_array($v['status'], ['sent', 'posted'], true) && (int) $v['at'] > time() - 3 * 86400) $Po[] = $row + ['state' => 'পোস্ট হয়েছে', 'kind' => 'ok', '_t' => (int) $v['at']];
    }
    usort($W, fn ($a, $b) => $a['_t'] <=> $b['_t']); usort($Po, fn ($a, $b) => $b['_t'] <=> $a['_t']);
    $strip = fn ($l) => array_map(function ($r) { unset($r['_t']); return $r; }, array_slice($l, 0, 15));
    $items = function_exists('zc_items') ? zc_items() : []; $d = date('Y-m-d'); $rep = []; $wait = 0;
    $names = []; foreach (function_exists('zn_chans') ? zn_chans() : [] as $ch) $names[$ch['id']] = $ch['name'];
    foreach ($items as $x) { if ($x['st'] === 'sent' && date('Y-m-d', (int) ($x['sent_at'] ?? 0)) === $d) $rep[$x['acct'] ?? ''] = ($rep[$x['acct'] ?? ''] ?? 0) + 1; if (in_array($x['st'], ['new', 'draft'], true)) $wait++; }
    $R = []; foreach ($names as $id => $n) $R[] = ['channel' => $n, 'today' => (int) ($rep[$id] ?? 0)];
    $AI = [];
    if (defined('ZC_AI')) { $S = zc_ai_state(); $C = zc_ai_cfg(); foreach (ZC_AI as $p => $P) { if (zc_ai_key($p) === '' || empty($C['on'][$p])) continue; $rest = (int) ($S[$p]['rest'] ?? 0) > time();
        $AI[] = ['name' => ($P['free'] ? '🆓 ' : '💲 ') . preg_replace('/^\S+\s|\s*\(.*$/u', '', $P['label']), 'state' => $rest ? 'বিশ্রামে' : ($P['free'] ? 'চালু' : 'ব্যাকআপ'), 'kind' => $rest ? 'test' : ($P['free'] ? 'ok' : 'mutd')]; } }
    return ['waiting' => $strip($W), 'posted' => $strip($Po), 'failed' => $strip($F), 'replies' => $R, 'replies_waiting' => $wait, 'comment_ai' => $AI];
}

/** the chat with the agent (the same chat as on the panel's My AI Agent page), text only */
function app_agent(): array
{
    $c = ag_cfg(); $log = ag_load('log'); $d = date('Y-m-d');
    $did = count(array_filter($log, fn ($x) => ($x['k'] ?? '') === 'did' && date('Y-m-d', (int) $x['ts']) === $d));
    $chat = [];
    foreach (ag_load('chat') as $m) {
        if ($m['role'] === 'user' && is_string($m['content'])) $chat[] = ['me' => mb_substr($m['content'], 0, 1500)];
        elseif ($m['role'] === 'assistant') { $t = trim(implode("\n", array_map(fn ($b) => ($b['type'] ?? '') === 'text' ? (string) $b['text'] : '', (array) $m['content']))); if ($t !== '' && $t !== '…') $chat[] = ['ai' => mb_substr(function_exists('ag_12h') ? ag_12h($t) : $t, 0, 3000)]; }
    }
    return ['watching' => ag_active($c), 'last_check' => app_iso((int) (setting_get('ag_last_run') ?? 0)), 'did_today' => $did, 'chat' => array_slice($chat, -12)];
}

function app_agent_ask(string $text): array
{
    $text = trim($text); if ($text === '') return ['error' => 'empty'];
    $err = ag_chat($text);
    if ($err) return ['answer' => '⚠️ ' . $err];
    $a = app_agent()['chat']; $last = end($a);
    return ['answer' => $last['ai'] ?? '✓'];
}
