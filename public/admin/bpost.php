<?php
// 📤 Auto Upload (Buffer): edited videos → new title + description + hashtags → scheduled on YouTube, Facebook and Instagram.
require __DIR__ . '/../_boot.php';
$admin = require_login();
bp_host();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    header('Content-Type: application/json; charset=utf-8');
    $json = function (array $a, int $code = 200) { http_response_code($code); echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; };
    $do = (string) ($_POST['do'] ?? '');
    $id = (string) ($_POST['id'] ?? '');
    $find = function (array &$l, string $id) { foreach ($l as $k => $v) if ($v['id'] === $id) return $k; return null; };

    if ($do === 'key') {   // 🔑 save the Buffer key (checked first) + load the channels
        $key = trim((string) ($_POST['key'] ?? ''));
        if ($key === '') { setting_set('buffer_key', ''); $json(['ok' => true]); }
        if (strlen($key) < 20 || preg_match('/\s/', $key)) $json(['error' => 'That does not look like a Buffer API key.']);
        $r = bp_channels($key);
        if (isset($r['error'])) $json(['error' => $r['error']]);
        setting_set('buffer_key', $key); setting_set('bp_chans', json_encode($r['channels']));
        $json(['ok' => true, 'channels' => $r['channels']]);
    }
    if ($do === 'limits') { $ids = array_column(json_decode((string) (setting_get('bp_chans') ?? '[]'), true) ?: [], 'id'); $l = bp_limits($ids); $json($l === null ? ['error' => 'Buffer did not answer'] : ['limits' => $l]); }
    if ($do === 'chans') { $r = bp_channels(); if (isset($r['error'])) $json(['error' => $r['error']]); setting_set('bp_chans', json_encode($r['channels'])); $json(['ok' => true, 'channels' => $r['channels']]); }
    if ($do === 'ffmpeg') { @set_time_limit(300); $json(bp_ffmpeg_install()); }
    if ($do === 'zkey') {   // ▶️ save the Zernio key (checked first) + load its YouTube channels
        $key = trim((string) ($_POST['key'] ?? ''));
        if ($key === '') { setting_set('zernio_key', ''); $json(['ok' => true, 'channels' => []]); }
        if (strlen($key) < 16 || preg_match('/\s/', $key)) $json(['error' => 'That does not look like a Zernio API key.']);
        $r = zn_accounts($key);
        if (isset($r['error'])) $json(['error' => $r['error']]);
        setting_set('zernio_key', $key); setting_set('zn_chans', json_encode($r['channels'], JSON_UNESCAPED_UNICODE));
        $json(['ok' => true, 'channels' => $r['channels']]);
    }
    if ($do === 'rzkey') {   // 📘📸 save the Rizamo key (checked first) + load its accounts
        $key = trim((string) ($_POST['key'] ?? ''));
        if ($key === '') { setting_set('rizamo_key', ''); setting_set('rz_accts', '[]'); $json(['ok' => true, 'accounts' => []]); }
        if (strlen($key) < 16 || preg_match('/\s/', $key)) $json(['error' => 'That does not look like a Rizamo API key.']);
        $r = rz_accounts($key);
        if (isset($r['error'])) $json(['error' => $r['error']]);
        setting_set('rizamo_key', $key); setting_set('rz_accts', json_encode($r['accounts'], JSON_UNESCAPED_UNICODE));
        $json(['ok' => true, 'accounts' => $r['accounts']]);
    }
    if ($do === 'rzaccts') { $r = rz_accounts(); if (isset($r['error'])) $json(['error' => $r['error']]); setting_set('rz_accts', json_encode($r['accounts'], JSON_UNESCAPED_UNICODE)); $json(['ok' => true, 'accounts' => $r['accounts']]); }
    if ($do === 'zchans') { $r = zn_accounts(); if (isset($r['error'])) $json(['error' => $r['error']]); setting_set('zn_chans', json_encode($r['channels'], JSON_UNESCAPED_UNICODE)); $json(['ok' => true, 'channels' => $r['channels']]); }
    if ($do === 'routes') {   // 🏷 which video goes where
        $in = (array) json_decode((string) ($_POST['routes'] ?? '[]'), true); $zm = (string) ($_POST['zyt'] ?? '');
        foreach ($in as $r) if ($zm !== '' && (string) ($r['zyt'] ?? '') === $zm) $json(['error' => 'The main channel (no tag) and @' . preg_replace('/[^a-z0-9]/i', '', (string) ($r['tag'] ?? '')) . ' cannot use the same YouTube channel — for “When Buffer\'s YouTube limit is full” choose your main channel (FF T EDITT).']);
        bp_routes_save($in);
        $c = bp_cfg(); $c['zyt'] = (string) ($_POST['zyt'] ?? ''); if (isset($_POST['ytz'])) $c['yt_zernio'] = !empty($_POST['ytz']); if (isset($_POST['pin'])) $c['pin'] = !empty($_POST['pin']); bp_cfg_save($c);
        $json(['ok' => true, 'routes' => bp_routes(), 'cfg' => bp_cfg()]);
    }
    if ($do === 'cfg') {
        bp_cfg_save(['zyt' => bp_cfg()['zyt'], 'yt_zernio' => bp_cfg()['yt_zernio'], 'pin' => bp_cfg()['pin'], 'on' => !empty($_POST['on']), 'channels' => (array) json_decode((string) ($_POST['channels'] ?? '[]'), true), 'times' => explode(',', (string) ($_POST['times'] ?? '')),
                     'frames' => !empty($_POST['frames']), 'yt_type' => (string) ($_POST['yt_type'] ?? 'short'), 'kids' => !empty($_POST['kids']), 'per_day' => (int) ($_POST['per_day'] ?? 2)]);
        $json(['ok' => true, 'cfg' => bp_cfg()]);
    }
    if ($do === 'up_begin') {   // ⬆ upload in pieces (big videos from a phone)
        $name = mb_substr(trim((string) ($_POST['name'] ?? 'video.mp4')), 0, 120); $size = (int) ($_POST['size'] ?? 0);
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!in_array($ext, BP_EXT, true)) $json(['error' => 'Use an mp4, mov, m4v or webm video.'], 400);
        if ($size <= 0 || $size > 1073741824) $json(['error' => 'The video must be smaller than 1 GB (Buffer\'s limit).'], 400);
        $free = @disk_free_space(bp_dir()); if ($free !== false && $free < $size + 256 * 1048576) $json(['error' => 'Not enough free space on the website.'], 400);
        $up = 'u' . bin2hex(random_bytes(5));
        file_put_contents(bp_dir('parts') . "/{$up}.json", json_encode(['name' => $name, 'size' => $size, 'ext' => $ext]));
        $json(['id' => $up]);
    }
    if ($do === 'up_part') {
        if (!preg_match('/^u[a-f0-9]{10}$/', $id) || !is_file($meta = bp_dir('parts') . "/{$id}.json")) $json(['error' => 'Unknown upload'], 400);
        $m = json_decode((string) file_get_contents($meta), true); $part = bp_dir('parts') . "/{$id}.part";
        $off = (int) ($_POST['off'] ?? -1); clearstatcache(); $have = is_file($part) ? filesize($part) : 0;
        if ($off !== $have) $json(['error' => 'wrong piece', 'have' => $have], 409);
        $f = $_FILES['blob'] ?? null;
        if (!$f || $f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name']) || $f['size'] > 8 * 1048576) $json(['error' => 'The piece did not arrive'], 400);
        file_put_contents($part, file_get_contents($f['tmp_name']), FILE_APPEND | LOCK_EX);
        clearstatcache(); $have = filesize($part);
        if ($have >= (int) $m['size']) {
            if ($d = bp_dup_of(bp_list(), bp_fp($part), $m['name'], $have)) { @unlink($part); @unlink($meta); $json(['error' => 'This video is already here: “' . ($d['title'] ?: $d['name']) . '” (' . $d['status'] . ') — not added again.', 'have' => $have, 'done' => true], 400); }
            $vid = 'b' . bin2hex(random_bytes(5));
            rename($part, bp_dir('videos') . "/{$vid}.{$m['ext']}"); @unlink($meta);
            bp_add($vid, $m['ext'], $m['name'], $have);
            $json(['have' => $have, 'done' => true]);
        }
        $json(['have' => $have]);
    }
    if ($do === 'frames') {   // 🖼 frames taken in the browser → kept with the video; the AI looks at them when it writes the title (5 hours before its time)
        $l = bp_list(); $k = $find($l, $id); if ($k === null) $json(['error' => 'Unknown video']);
        $jpgs = [];
        foreach ((array) json_decode((string) ($_POST['f'] ?? '[]'), true) as $d) if (is_string($d) && preg_match('#^data:image/jpeg;base64,([A-Za-z0-9+/=]+)$#', $d, $mm) && strlen($mm[1]) < 400000) $jpgs[] = $mm[1];
        if ($l[$k]['status'] === 'new' && $jpgs) file_put_contents(bp_dir('frames') . '/' . $l[$k]['id'] . '.json', json_encode(array_slice($jpgs, 0, 3)));
        $json(['ok' => true]);
    }
    if ($do === 'airewrite') {   // ✨ a scheduled video: the AI watches it and writes again → old posts are taken back and sent again with the new text
        @set_time_limit(150);
        $l = bp_list(); $k = $find($l, $id); if ($k === null) $json(['error' => 'Unknown video']);
        $v = $l[$k];
        if (!empty($v['gone']) || !is_file(bp_file($v))) $json(['error' => 'The video file is not here any more.']);
        if ($v['at'] < time() + 20 * 60) $json(['error' => 'Too close to its time — it is going out soon.']);
        foreach ($v['posts'] as $p) if (!in_array($p['st'] ?? '', ['scheduled', 'zernio', 'limit', 'error', ''], true)) $json(['error' => 'Already posted on ' . ($p['name'] ?? '?') . ' — it cannot be changed here.']);
        if (!bp_ai_ok()) $json(['error' => 'No AI key: save one on 🤖 My AI Agent.']);
        $ff = bp_dir('frames') . '/' . $v['id'] . '.json';
        $jp = is_file($ff) ? (array) json_decode((string) file_get_contents($ff), true) : bp_server_frames($v);
        $w = $v;
        if ($jp && empty($w['seen'])) bp_describe($w, $jp);
        if (!bp_write($w, $jp)) $json(['error' => 'The AI did not write it: ' . ($w['ai_err'] ?? 'no answer') . (!empty($w['seen_err']) ? ' · frames: ' . $w['seen_err'] : '')]);
        $keep = []; $notBack = [];   // take back the old posts (still waiting) — Auto Upload sends them again with the new text
        foreach ($v['posts'] as $pk => $p) {
            if (($p['st'] ?? '') !== 'scheduled' || empty($p['id'])) continue;
            $ok = ($p['via'] ?? '') === 'zernio' ? zn_delete($p['id']) : (($p['via'] ?? '') === 'rizamo' ? rz_delete($p['id']) : !isset(bp_gql('mutation DeletePost($input: DeletePostInput!) { deletePost(input: $input) { __typename } }', ['input' => ['id' => $p['id']]])['error']));
            if (!$ok) { $keep[$pk] = $p; $notBack[] = $p['name'] ?? $pk; }   // could not take it back → it stays (old text), never sent twice
            else bp_ledger_del($v, (string) $pk);   // really taken back → it may go once more, with the new text
        }
        $w['posts'] = $keep; $w['status'] = 'ready'; $w['err'] = ''; $w['tries'] = 0; $w['ai_tries'] = 0; @unlink($ff);
        bp_put($w);   // into the NEWEST list — the AI took a while, other videos may have changed meanwhile
        $json(['ok' => true, 'title' => $w['title'], 'note' => $notBack ? 'Could not take back the old post on: ' . implode(', ', $notBack) . ' — that one keeps the old text.' : '']);
    }
    // 🕒 a new time: posts still waiting on the old time are taken back, so every platform goes at the new time (posted ones stay)
    $retime = function (array &$v): void {
        foreach ($v['posts'] as $pk => $p) {
            if (($p['st'] ?? '') !== 'scheduled' || empty($p['id'])) { if (in_array($p['st'] ?? '', ['error', 'limit', 'zernio'], true)) unset($v['posts'][$pk]); continue; }
            $ok = ($p['via'] ?? '') === 'zernio' ? zn_delete($p['id']) : (($p['via'] ?? '') === 'rizamo' ? rz_delete($p['id']) : false);
            if ($ok) { unset($v['posts'][$pk]); bp_ledger_del($v, (string) $pk); }
        }
    };
    if (in_array($do, ['edit', 'regen', 'del', 'retry', 'now', 'retime'], true)) {
        $l = bp_list(); $k = $find($l, $id); if ($k === null) $json(['error' => 'Unknown video']);
        $v = &$l[$k];
        if (in_array($v['status'], ['sent', 'posted'], true) && !in_array($do, ['del', 'now', 'retime'], true)) $json(['error' => 'Already scheduled — take it back in Zernio / Rizamo to change it.']);
        if ($do === 'now' && ($v['status'] === 'posted' || !empty($v['gone']))) $json(['error' => 'Already posted everywhere.']);
        if (in_array($do, ['now', 'retime'], true) && $v['status'] === 'sent') $v['status'] = 'ready';   // scheduled → taken back below and sent again for the new time
        if ($do === 'retime') {   // 🕒 your own time for a video that is already scheduled
            $ts = strtotime((string) ($_POST['at'] ?? '') . ' Asia/Dhaka');
            if (!$ts || $ts <= time() + 600) $json(['error' => 'সময়টা এখন থেকে অন্তত ১০ মিনিট পরে দিন (তাড়াতাড়ি চাইলে 🚀 এখনই পোস্ট চাপুন)।']);
            $retime($v); $v['at'] = $ts; $v['tries'] = 0; $v['own_time'] = 1;
        }   // 🚀 scheduled for later → taken back below and sent again for now
        if ($do === 'edit') {
            $v['title'] = mb_substr(trim((string) ($_POST['title'] ?? $v['title'])), 0, 95);
            $v['desc'] = mb_substr(trim((string) ($_POST['desc'] ?? $v['desc'])), 0, 4500);
            if (isset($_POST['fb'])) $v['fb'] = mb_substr(trim((string) $_POST['fb']), 0, 2000);
            if (isset($_POST['ig'])) $v['ig'] = mb_substr(trim((string) $_POST['ig']), 0, 2100);
            if (!empty($_POST['at'])) {   // 🕒 your own time
                $ts = strtotime((string) $_POST['at'] . ' Asia/Dhaka');
                if (!$ts || $ts <= time() + 600) $json(['error' => 'সময়টা এখন থেকে অন্তত ১০ মিনিট পরে দিন (তাড়াতাড়ি চাইলে 🚀 এখনই পোস্ট চাপুন)।']);
                if ($ts !== (int) $v['at']) { $retime($v); $v['at'] = $ts; $v['tries'] = 0; $v['own_time'] = 1; }
            }
            if ($v['status'] === 'new' && $v['title'] !== '') $v['status'] = 'ready';
        }
        if ($do === 'regen') { @set_time_limit(90); $ff = bp_dir('frames') . '/' . $v['id'] . '.json'; bp_write($v, is_file($ff) ? (array) json_decode((string) file_get_contents($ff), true) : []); if ($v['status'] === 'new') $v['status'] = 'ready'; }
        if ($do === 'retry' && ($d = bp_twin($l, $v))) $json(['error' => 'This is a copy of “' . ($d['title'] ?: $d['name']) . '” — not sent again.']);
        if ($do === 'retry') { $v['status'] = $v['title'] !== '' ? 'ready' : 'new'; $v['tries'] = 0; $v['err'] = ''; if ($v['at'] < time() + 600) $v['at'] = 0; }
        if ($do === 'now') { $retime($v); $v['at'] = time() + 7 * 60; $v['tries'] = 0; $v['own_time'] = 1; if ($v['status'] === 'new') { @set_time_limit(150); bp_write($v, []); $v['status'] = 'ready'; } }   // 🚀 in about 7 minutes (Rizamo needs 5 ahead)
        if ($do === 'del') {
            foreach ($v['posts'] as $p) if (($p['st'] ?? '') === 'scheduled' && ($p['via'] ?? '') === 'zernio') zn_delete($p['id']);
            foreach ($v['posts'] as $p) if (($p['st'] ?? '') === 'scheduled' && ($p['via'] ?? '') === 'rizamo') rz_delete($p['id']);
            foreach ($v['posts'] as $p) if (($p['st'] ?? '') === 'scheduled' && !in_array($p['via'] ?? '', ['zernio', 'rizamo'], true)) bp_gql('mutation DeletePost($input: DeletePostInput!) { deletePost(input: $input) { __typename } }', ['input' => ['id' => $p['id']]]);
            @unlink(bp_file($v)); @unlink(bp_dir('frames') . '/' . $v['id'] . '.json'); unset($l[$k]);
        }
        unset($v);
        if ($do === 'del') bp_mutate(fn (array $L) => array_values(array_filter($L, fn ($x) => $x['id'] !== $id)));
        else bp_put($l[$k]);   // only this video, into the newest list
        if (in_array($do, ['now', 'retime'], true)) { @set_time_limit(240); bp_tick(200); }   // 🚀 send it to Zernio / Rizamo right away (not at the next 10-minute check)
        $json(['ok' => true]);
    }
    if ($do === 'tick') { @set_time_limit(90); $log = bp_tick(35); $json(['log' => $log, 'list' => array_map(fn ($v) => $v + ['url' => '/api/bpvid.php/' . $v['id'] . '-' . bp_sig($v['id']) . '.' . $v['ext']], array_map(fn ($v) => array_diff_key($v, ['frames' => 1]) + ['hf' => is_file(bp_dir('frames') . '/' . $v['id'] . '.json')], bp_list()))]); }
    $json(['error' => 'unknown'], 400);
}

rz_leave_buffer();
$cfg = bp_cfg(); $key = bp_key(); $chans = array_merge($key !== '' ? (json_decode((string) (setting_get('bp_chans') ?? '[]'), true) ?: []) : [], rz_chans());   // 📘📸 Rizamo accounts are channels too
$zkey = zn_key(); $zchans = zn_chans(); $rzkey = rz_key(); $rzaccts = rz_accts(); $routes = bp_routes(); $main = bp_route('');
$cron = 'curl -s "https://' . bp_host() . '/api/bptick.php?k=' . bp_token() . '" > /dev/null';
$inbox = bp_dir('inbox');
$last = (int) (setting_get('bp_last_tick') ?? 0);
page_start('Auto Upload', 'bpost', $admin);
?>
<link rel="stylesheet" href="/assets/digital.css?v=1">
<div class="page-head"><div>
  <h1>📤 অটো আপলোড</h1>
  <p class="muted">ভিডিও বানাও — বাকি সব নিজে থেকে: টাইটেল, সময়, আর YouTube · Facebook · Instagram-এ পোস্ট। পোস্ট হয়ে গেলে ফাইল নিজেই মুছে যায়।</p>
</div></div>

<section class="card dg-strip">
  <div class="dg-st"><label class="bp-switch"><input type="checkbox" id="bpOn" <?= $cfg['on'] ? 'checked' : '' ?>> <span></span></label>
    <div><b id="bpOnTxt"><?= $cfg['on'] ? 'চালু আছে' : 'বন্ধ আছে' ?></b><div class="dg-muted">শেষ চেক: <b id="bpLast"><?= $last ? date('g:i A', $last) : 'কখনো না' ?></b> · প্রতি ১০ মিনিটে নিজে চেক করে</div></div></div>
  <button class="btn btn-ghost btn-sm" id="bpTick" type="button">🔄 এখন চেক</button>
</section>

<div class="dg-kpis" id="bpKpis"></div>

<section class="card"><div class="dg-h">📊 আজকের লিমিট <span class="dg-muted">হলুদ = ভরে গেছে</span></div><div class="dg-lim" id="bpLims"><span class="dg-muted">লোড হচ্ছে…</span></div></section>

<section class="card">
  <div class="dg-h">🗓 ভিডিওর লাইন <span class="dg-muted" id="bpCount"></span></div>
  <div id="bpList" class="bp-list"></div>
</section>
<section class="card">
  <h2>⬆ এখান থেকে আপলোড</h2>
  <div class="bp-row"><input type="file" id="bpFile" accept="video/mp4,video/quicktime,video/webm,.m4v" multiple><button class="btn btn-blue" id="bpUp" type="button">⬆ Upload</button></div>
  <div class="vl-bar" id="bpBar" hidden><i></i><span></span></div>
</section>

<details class="dg-fold" id="bpDoneBox"><summary><span>📜 পোস্ট হয়ে গেছে (<span id="bpDoneN">0</span>)</span></summary><div class="dg-in"><div id="bpDone" class="bp-list"></div></div></details>
<?php $dups = json_decode((string) @file_get_contents(bp_dir() . '/dups.json'), true) ?: []; if ($dups): ?>
<details class="dg-fold"><summary>🛑 কপি আটকানো হয়েছে (<?= count($dups) ?>) — একই ভিডিও দুইবার যায়নি</summary><div class="dg-in">
  <?php foreach (array_slice($dups, 0, 10) as $d): ?><div class="muted small" style="padding:4px 0;border-bottom:1px solid rgba(255,255,255,.06)"><?= date('d M g:i A', $d['ts']) ?> · <b><?= e($d['name']) ?></b> = <?= e($d['of_title'] ?: $d['of']) ?> (<?= e($d['of_status']) ?>)</div><?php endforeach; ?>
</div></details>
<?php endif; ?>

<details class="dg-fold"><summary>⚙️ সেটিং — চ্যানেল, Zernio, Rizamo, সময়, ট্যাগ, ফোন</summary><div class="dg-in">
<div class="bp-grid">
<section class="card">
  <h2>🔑 1 · Channels to post on</h2>
  <p class="muted small">Tick the Facebook / Instagram to post on — your Rizamo accounts (1c) show here. Buffer is not used any more (leave its key empty; only if you ever go back: Buffer → Settings → API → key).</p>
  <div class="bp-row"><input type="password" id="bpKey" placeholder="<?= $key !== '' ? '•••••••• saved — paste a new one to change' : 'Paste your Buffer API key' ?>" autocomplete="off"><button class="btn btn-blue" id="bpKeySave" type="button">💾 Save &amp; connect</button></div>
  <div id="bpChans" class="bp-chans"></div>
  <p class="muted small">Tick the channels to post on. <button class="btn btn-ghost btn-sm" id="bpReload" type="button">↻ Load channels again</button></p>
</section>

<section class="card">
  <h2>📅 2 · When &amp; how</h2>
  <?php $wait = count(array_filter(bp_list(), fn ($v) => in_array($v['status'], ['new', 'ready'], true))); ?>
  <label class="field"><span>📅 Videos per day <small class="muted">(the rest wait in the line for the next days)</small></span><input id="bpPerDay" type="number" min="1" max="50" value="<?= (int) $cfg['per_day'] ?>" style="max-width:110px"></label>
  <p class="muted small" style="margin-top:-4px">Waiting now: <b><?= $wait ?></b> video(s) → enough for about <b><?= $cfg['per_day'] ? (int) ceil($wait / $cfg['per_day']) : 0 ?></b> day(s). These are for the main channel (<?= e($main['name']) ?>, no tag). Buffer Free: YouTube 1 a day — a 2nd video that day goes through Zernio when it is set below (else Facebook + Instagram only).</p>
  <label class="field"><span>Times of the day (Bangladesh time) — the videos of a day use the first free times</span><input id="bpTimes" value="<?= e(implode(', ', array_map('bp_12', $cfg['times']))) ?>" placeholder="1:00 AM, 6:30 AM, 8:30 AM"></label>
  <div id="bpWorld" class="muted small" style="margin:-4px 0 6px;line-height:1.6"></div>
  <p><button class="btn btn-ghost btn-sm" id="bpCpm" type="button">💰 Best times for high-CPM viewers (USA · UK)</button></p>
  <div class="bp-row">
    <label class="field" style="flex:1"><span>YouTube as</span><select id="bpYt"><option value="short" <?= $cfg['yt_type'] === 'short' ? 'selected' : '' ?>>Shorts</option><option value="regularVideo" <?= $cfg['yt_type'] === 'regularVideo' ? 'selected' : '' ?>>Normal video</option></select></label>
  </div>
  <label class="check"><input type="checkbox" id="bpFrames" <?= $cfg['frames'] ? 'checked' : '' ?>> <span>🧠 The AI looks at frames of the video for the title <small class="muted">(<?= bp_ai_ok() ? (ai_ready() ? 'AI Replies key ✓' : '🤖 your agent\'s AI key ✓') : '✗ no AI key — titles come from the file name + the hook mix' ?> · frames: <?= bp_server_frames_ok() ? 'the website takes them itself ✓' : 'taken when this page is open on your phone' ?>)</small></span></label>
  <?php if (!bp_server_frames_ok()): ?><div class="bp-ff"><button class="btn btn-ghost btn-sm" id="bpFf" type="button">📥 ffmpeg বসাও — ফোনে পেজ না খুলেও ফ্রেম</button> <span class="dg-muted" id="bpFfMsg">একবার চাপলেই হবে (GitHub থেকে, ১–২ মিনিট, ~১৫০ MB)</span></div><?php else: ?><div class="dg-muted" style="margin:-2px 0 6px">🎞 ffmpeg ✓ — ওয়েবসাইট নিজেই ফ্রেম কাটে</div><?php endif; ?>
  <label class="check"><input type="checkbox" id="bpKids" <?= $cfg['kids'] ? 'checked' : '' ?>> <span>👶 YouTube “made for kids” <small class="muted">(leave off for normal videos)</small></span></label>
  <p class="muted small">Title length, your own hashtags and auto hashtags come from <a href="titles.php">🏷 Title Generator</a>.</p>
  <button class="btn btn-green" id="bpCfgSave" type="button">💾 Save</button> <span id="bpCfgMsg" class="bp-ok"></span>
</section>
</div>

<div class="bp-grid">
<section class="card">
  <h2>▶️ 1b · Zernio <span class="muted small">(more YouTube — no Buffer limit)</span></h2>
  <p class="muted small">zernio.com → connect your YouTube channels → <b>Settings → API</b> → create a key, then paste it here (never in a chat). 2 channels are free — connect only YouTube there (Facebook + Instagram stay on Buffer).</p>
  <div class="bp-row"><input type="password" id="znKey" placeholder="<?= $zkey !== '' ? '•••••••• saved — paste a new one to change' : 'Paste your Zernio API key' ?>" autocomplete="off"><button class="btn btn-blue" id="znKeySave" type="button">💾 Save &amp; connect</button></div>
  <div id="znChans" class="bp-chans"></div>
  <p class="muted small"><button class="btn btn-ghost btn-sm" id="znReload" type="button">↻ Load channels again</button></p>
</section>

<section class="card">
  <h2>📘📸 1c · Rizamo <span class="muted small">(Facebook + Instagram — no Buffer limit)</span></h2>
  <p class="muted small">rizamo.com → connect your Facebook page + Instagram → <b>Developers</b> → create a key, then paste it here (never in a chat). With a key saved, the Facebook / Instagram you tick go through Rizamo instead of Buffer.</p>
  <div class="bp-row"><input type="password" id="rzKey" placeholder="<?= $rzkey !== '' ? '•••••••• saved — paste a new one to change' : 'Paste your Rizamo API key' ?>" autocomplete="off"><button class="btn btn-blue" id="rzKeySave" type="button">💾 Save &amp; connect</button></div>
  <div id="rzAccts" class="bp-chans"></div>
  <p class="muted small"><button class="btn btn-ghost btn-sm" id="rzReload" type="button">↻ Load accounts again</button></p>
</section>

<section class="card">
  <h2>🏷 Which video goes where</h2>
  <p class="muted small">Put the tag anywhere in the file name. No tag = the main channel. Each video goes to <b>one</b> YouTube channel — and to the Facebook / Instagram you tick.</p>
  <div class="bp-route">
    <div><b>(no tag)</b> → ▶️ <b><?= e($main['name']) ?></b> <span class="muted small">· Buffer channels + times from 1 and 2</span></div>
    <label class="field" style="margin-top:6px"><span>YouTube through Zernio on:</span><select id="znMain"></select></label>
    <label class="check" style="margin-top:6px"><input type="checkbox" id="znOnly" <?= $cfg['yt_zernio'] ? 'checked' : '' ?>> <span>▶️ YouTube <b>শুধু Zernio দিয়ে</b> <small class="muted">(Buffer-এ YouTube দিনে ১টা — তাই বন্ধ; Buffer শুধু Facebook + Instagram)</small></span></label>
    <label class="check" style="margin-top:6px"><input type="checkbox" id="znPin" <?= $cfg['pin'] ? 'checked' : '' ?>> <span>📌 প্রতিটা YouTube ভিডিওতে <b>পিন কমেন্ট</b> <small class="muted">(AI ভিডিও দেখে একটা প্রশ্ন লেখে — মানুষ তার নিচে উত্তর দেয়)</small></span></label>
  </div>
  <div id="bpRoutes"></div>
  <div class="bp-row"><button class="btn btn-ghost btn-sm" id="bpRouteAdd" type="button">➕ Add a channel tag</button><button class="btn btn-green" id="bpRoutesSave" type="button">💾 Save</button> <span id="bpRoutesMsg" class="bp-ok"></span></div>
</section>
</div>

<section class="card">
  <h2>📱 3 · From the phone folder, by itself (one-time setup)</h2>
  <ol class="bp-steps">
    <li><b>cPanel → FTP Accounts</b> → make a new account (for example <code>phone</code>, domain <b>ffteditt.store</b>). In <b>Directory</b> cPanel already shows <code>/home/creaexbh/</code> — after it type only the part after that:<div class="bp-copy"><code id="cInbox"><?= e(preg_replace('#^/home/[^/]+/#', '', $inbox)) ?></code><button type="button" data-cp="cInbox">📋</button></div></li>
    <li><b>cPanel → Cron Jobs</b> → Common Settings: <b>“Once Per Ten Minutes (*/10 * * * *)”</b> → in <b>Command</b> paste:<div class="bp-copy"><code id="cCron"><?= e($cron) ?></code><button type="button" data-cp="cCron">📋</button></div></li>
    <li>On the phone install <b>FolderSync</b> → add an <b>FTP</b> account (server <code>ftp.<?= e(preg_replace('/^www\./', '', bp_host())) ?></code>, the FTP user + password from step 1) → a <b>folderpair</b>: left = this FTP folder, right = your Alight Motion export folder, sync type <b>“To remote folder”</b>, ✅ “Delete source files after sync” (optional), schedule every 15 minutes.</li>
    <li>Name each video when you export it — for example <code>messi vs ronaldo cup kick.mp4</code>. The name tells the title what the video is about. For another YouTube channel add its tag: <code>penalty battle @nova.mp4</code> (see 🏷 below).</li>
    <li>🟥 Made in <b>Roblox Studio</b> (not on this website)? Put the word <code>roblox</code> at the end of the name: <code>cup kick roblox.mp4</code> · <code>obby race roblox @nova.mp4</code>. Then the title says <b>Roblox</b> + <code>#roblox</code>, and the description, hashtags and Facebook / Instagram captions say Roblox too.</li>
  </ol>
</section>

</div></details>

<style>
.bp-top{display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap}
.bp-switch{display:flex;align-items:center;gap:10px;cursor:pointer;font-size:17px}
.bp-switch input{display:none}.bp-switch span{width:52px;height:28px;border-radius:20px;background:#33406a;position:relative;transition:.2s}
.bp-switch span:after{content:'';position:absolute;left:3px;top:3px;width:22px;height:22px;border-radius:50%;background:#fff;transition:.2s}
.bp-switch input:checked+span{background:#22c55e}.bp-switch input:checked+span:after{left:27px}
.bp-grid{display:grid;grid-template-columns:1fr 1fr;gap:14px}@media(max-width:860px){.bp-grid{grid-template-columns:1fr}}
.bp-row{display:flex;gap:8px;flex-wrap:wrap;align-items:center}.bp-row input[type=password],.bp-row input[type=file]{flex:1 1 220px}
.bp-chans{display:flex;flex-direction:column;gap:6px;margin:10px 0}
.bp-ch{display:flex;gap:8px;align-items:center;padding:7px 9px;border:1px solid #2a3a6a;border-radius:10px;cursor:pointer}.bp-ch img{width:26px;height:26px;border-radius:50%}
.bp-ch.on{border-color:#22c55e;background:rgba(34,197,94,.08)}
.bp-ok{font-weight:800;color:#22c55e}
.bp-steps{padding-left:20px;display:flex;flex-direction:column;gap:10px;line-height:1.5}
.bp-copy{display:flex;gap:6px;align-items:center;margin-top:4px}.bp-copy code{flex:1;word-break:break-all;background:rgba(0,0,0,.3);padding:6px 8px;border-radius:8px;font-size:12px}
.bp-copy button,.bp-it button{padding:5px 10px;border-radius:8px;border:1px solid rgba(255,255,255,.15);background:rgba(255,255,255,.06);color:inherit;font-weight:700;cursor:pointer}
.bp-list{display:flex;flex-direction:column;gap:10px}
.bp-it{display:grid;grid-template-columns:92px 1fr;gap:10px;padding:10px;border:1px solid #2a3a6a;border-radius:12px}
.bp-it video{width:92px;height:150px;object-fit:cover;border-radius:8px;background:#000}
.bp-it input,.bp-it textarea{width:100%;background:#0f1530;color:#fff;border:1px solid #33406a;border-radius:8px;padding:7px;font:inherit}
.bp-it textarea{min-height:90px;font-size:13px}
.bp-st{display:inline-block;padding:2px 8px;border-radius:8px;font-size:12px;font-weight:800;margin-right:6px}
.st-new{background:#334155}.st-dup{background:#78350f}
.bp-caps{margin-top:6px;font-size:13px}.bp-caps label{display:block;margin-top:6px}.bp-caps textarea{min-height:70px}.st-ready{background:#1d4ed8}.st-sent{background:#7c3aed}.st-posted{background:#15803d}.st-error{background:#b91c1c}
.bp-it .acts{display:flex;gap:6px;flex-wrap:wrap;margin-top:6px}
.bp-it .err{color:#f87171;font-weight:700;font-size:13px;margin-top:4px}
.bp-plat{font-size:12px;opacity:.85;margin-top:4px}
.bp-route{padding:9px;border:1px solid #2a3a6a;border-radius:10px;margin:8px 0}
.bp-route .bp-row input{flex:1 1 90px;min-width:0}.bp-route .field input{height:auto;flex:none;width:100%}.bp-route .bp-row{align-items:flex-end}.bp-route .tags{display:flex;gap:10px;flex-wrap:wrap;font-size:13px;margin:6px 0}
.bp-ff{margin:2px 0 8px;display:flex;gap:8px;align-items:center;flex-wrap:wrap}
.bp-rt{display:inline-block;padding:2px 8px;border-radius:8px;font-size:12px;font-weight:800;background:#0e7490;margin-right:6px}
</style>
<script>
(() => {
  const csrf = <?= json_encode(csrf_token()) ?>, $ = (id) => document.getElementById(id), PART = 4 * 1048576;
  const AI = <?= json_encode(bp_ai_ok()) ?>; let CFG = <?= json_encode($cfg) ?>, CH = <?= json_encode($chans) ?>;
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const post = async (d, file) => { const f = new FormData(); f.append('csrf', csrf); Object.entries(d).forEach(([k, v]) => f.append(k, v)); if (file) f.append('blob', file, 'part');
    const r = await fetch('bpost.php', { method: 'POST', body: f, credentials: 'same-origin' }); return r.json().catch(() => ({ error: 'The website did not answer (' + r.status + ')' })); };
  // ⏰ 12-hour times: "17:00" ⇄ "5:00 PM"
  const to12 = (t) => { const [h, m] = t.split(':').map(Number); return `${h % 12 || 12}:${String(m).padStart(2, '0')} ${h < 12 ? 'AM' : 'PM'}`; };
  const to24 = (s) => { const m = String(s).trim().match(/^(\d{1,2})(?:[:.](\d{2}))?\s*([ap])\.?m?\.?$/i) || String(s).trim().match(/^(\d{1,2})[:.](\d{2})()$/); if (!m) return '';
    let h = +m[1]; const mi = +(m[2] || 0); if (m[3]) { if (h < 1 || h > 12) return ''; h = h % 12 + (m[3].toLowerCase() === 'p' ? 12 : 0); } return h > 23 || mi > 59 ? '' : `${String(h).padStart(2, '0')}:${String(mi).padStart(2, '0')}`; };
  const ICON = { youtube: '▶️ YouTube', facebook: '📘 Facebook', instagram: '📸 Instagram' };
  const copyTxt = async (t, b) => { try { await navigator.clipboard.writeText(t); } catch (e) { const a = document.createElement('textarea'); a.value = t; document.body.appendChild(a); a.select(); document.execCommand('copy'); a.remove(); } if (b) { const o = b.textContent; b.textContent = '✓'; setTimeout(() => { b.textContent = o; }, 1200); } };
  document.querySelectorAll('[data-cp]').forEach((b) => b.addEventListener('click', () => copyTxt($(b.dataset.cp).textContent, b)));

  // 🔑 channels
  const drawCh = () => {
    $('bpChans').innerHTML = CH.length ? CH.map((c) => `<label class="bp-ch ${CFG.channels.includes(c.id) ? 'on' : ''}"><input type="checkbox" value="${esc(c.id)}" ${CFG.channels.includes(c.id) ? 'checked' : ''}>${c.avatar ? `<img src="${esc(c.avatar)}" alt="">` : ''}<b>${esc(c.name)}</b><span class="muted small">${ICON[c.service] || esc(c.service)}${c.paused ? ' · ⏸ queue paused in Buffer' : ''}${LIM[c.id] ? ` · <b>today ${LIM[c.id].used}/${LIM[c.id].limit ?? '∞'}</b>${LIM[c.id].full ? ' ⛔' : ''}` : ''}</span></label>`).join('')
      : '<p class="muted small">No channels yet — save your key.</p>';
  };
  let LIM = {};
  drawCh();
  if (CH.some((c) => !String(c.id).startsWith('rz-'))) post({ do: 'limits' }).then((j) => { if (j.limits) { LIM = j.limits; drawCh(); dash(); } });
  $('bpChans').addEventListener('change', (e) => { e.target.closest('.bp-ch').classList.toggle('on', e.target.checked); saveCfg(); });
  $('bpKeySave').addEventListener('click', async () => { const k = $('bpKey').value.trim(); if (!k) return alert('Paste the key first.');
    $('bpKeySave').disabled = true; const j = await post({ do: 'key', key: k }); $('bpKeySave').disabled = false;
    if (j.error) return alert(j.error); $('bpKey').value = ''; $('bpKey').placeholder = '•••••••• saved'; CH = j.channels || []; if (!CFG.channels.length) CFG.channels = CH.filter((c) => ['youtube', 'facebook', 'instagram'].includes(c.service)).map((c) => c.id); drawCh(); saveCfg(); });
  $('bpReload').addEventListener('click', async () => { const j = await post({ do: 'chans' }); if (j.error) return alert(j.error); CH = j.channels || []; drawCh(); });

  // ▶️ Zernio channels + 🏷 routes
  let ZCH = <?= json_encode($zchans, JSON_UNESCAPED_UNICODE) ?>, ROUTES = <?= json_encode($routes, JSON_UNESCAPED_UNICODE) ?>;
  const drawZ = () => {
    $('znChans').innerHTML = ZCH.length ? ZCH.map((c) => `<div class="bp-ch on">${c.avatar ? `<img src="${esc(c.avatar)}" alt="">` : ''}<b>${esc(c.name)}</b><span class="muted small">▶️ YouTube${c.username ? ' · @' + esc(c.username) : ''}</span></div>`).join('')
      : '<p class="muted small">No Zernio channels yet — save your key.</p>';
    const opt = (sel) => '<option value="">— none —</option>' + ZCH.map((c) => `<option value="${esc(c.id)}" ${c.id === sel ? 'selected' : ''}>${esc(c.name)}</option>`).join('');
    $('znMain').innerHTML = opt(CFG.zyt || '');
    const side = CH.filter((c) => c.service !== 'youtube');
    $('bpRoutes').innerHTML = ROUTES.map((r, i) => `<div class="bp-route" data-i="${i}">
      <div class="bp-row"><input class="rtag" value="@${esc(r.tag)}" placeholder="@nova" style="max-width:100px"><input class="rname" value="${esc(r.name)}" placeholder="Channel name"><button type="button" class="btn btn-ghost btn-sm rdel">🗑</button></div>
      <label class="field"><span>▶️ YouTube through Zernio</span><select class="rz">${opt(r.zyt)}</select></label>
      <div class="tags">${side.map((c) => `<label><input type="checkbox" class="rb" value="${esc(c.id)}" ${r.buffer.includes(c.id) ? 'checked' : ''}> ${ICON[c.service] || esc(c.service)} ${esc(c.name)}</label>`).join('') || '<span class="muted">(no Facebook / Instagram in Buffer)</span>'}</div>
      <div class="bp-row"><label class="field" style="flex:2"><span>Times (BD) <small class="muted">empty = 🤖 free</small></span><input class="rt" value="${esc(r.times.map(to12).join(', '))}" placeholder="🤖 free — 45 min after the main times / your agent"></label><label class="field" style="flex:1"><span>Per day</span><input class="rp" type="number" min="1" max="50" value="${r.per_day}"></label></div></div>`).join('');
  };
  // the tag fills itself from the channel name ("Nova Reel" → nova) when it is left empty
  const autoTag = (name) => (String(name).toLowerCase().match(/[a-z0-9]{2,}/) || [''])[0].slice(0, 15);
  const readRoutes = () => [...document.querySelectorAll('#bpRoutes .bp-route')].map((el) => { let tag = el.querySelector('.rtag').value.toLowerCase().replace(/[^a-z0-9]/g, '');
    if (tag.length < 2) { const z = ZCH.find((c) => c.id === el.querySelector('.rz').value); tag = autoTag(el.querySelector('.rname').value || (z ? z.name : '')); el.querySelector('.rtag').value = tag ? '@' + tag : '@'; }
    return { tag, name: el.querySelector('.rname').value, zyt: el.querySelector('.rz').value,
    buffer: [...el.querySelectorAll('.rb:checked')].map((x) => x.value), times: el.querySelector('.rt').value.split(','), per_day: el.querySelector('.rp').value }; });
  $('bpRouteAdd').addEventListener('click', () => { ROUTES = readRoutes(); ROUTES.push({ tag: '', name: '', zyt: '', buffer: CH.filter((c) => c.service !== 'youtube').map((c) => c.id), times: [], per_day: 2 }); drawZ(); });
  $('bpRoutes').addEventListener('click', (e) => { if (!e.target.closest('.rdel')) return; ROUTES = readRoutes(); ROUTES.splice(+e.target.closest('.bp-route').dataset.i, 1); drawZ(); });
  $('bpRoutes').addEventListener('change', (e) => { if (!e.target.classList.contains('rz')) return; const n = e.target.closest('.bp-route').querySelector('.rname'); const z = ZCH.find((c) => c.id === e.target.value); if (z && !n.value) n.value = z.name;
    const t = e.target.closest('.bp-route').querySelector('.rtag'); if (z && t.value.replace(/[^a-z0-9]/gi, '').length < 2) t.value = '@' + autoTag(z.name); });
  $('bpRoutesSave').addEventListener('click', async () => {
    const rs = readRoutes(); if (rs.some((r) => r.tag.length < 2)) return alert('Write the tag in the first small box, for example nova — or choose the YouTube channel and it fills itself.');
    if (rs.some((r) => !r.zyt)) return alert('Choose the Zernio YouTube channel for each tag.');
    const j = await post({ do: 'routes', routes: JSON.stringify(rs), zyt: $('znMain').value, ytz: $('znOnly').checked ? 1 : 0, pin: $('znPin').checked ? 1 : 0 }); if (j.error) return alert(j.error);
    ROUTES = j.routes; CFG = j.cfg; drawZ(); $('bpRoutesMsg').textContent = '✓ Saved'; setTimeout(() => { $('bpRoutesMsg').textContent = ''; }, 1500);
  });
  $('znMain').addEventListener('change', () => { if (readRoutes().every((r) => r.tag.length >= 2 && r.zyt)) $('bpRoutesSave').click(); });   // a half-filled new tag waits for 💾 Save
  $('znOnly').addEventListener('change', () => $('bpRoutesSave').click());
  $('znPin').addEventListener('change', () => $('bpRoutesSave').click());
  // 📘📸 Rizamo accounts
  let RZA = <?= json_encode($rzaccts, JSON_UNESCAPED_UNICODE) ?>;
  const RZI = { facebook: '📘 Facebook', instagram: '📸 Instagram' };
  const drawRz = () => {
    $('rzAccts').innerHTML = RZA.length ? RZA.map((a) => `<div class="bp-ch ${a.status === 'disconnected' ? '' : 'on'}">${a.avatar ? `<img src="${esc(a.avatar)}" alt="">` : ''}<b>${esc(a.name)}</b><span class="muted small">${RZI[a.network] || esc(a.network)}${a.handle ? ' · @' + esc(a.handle) : ''}${a.status === 'disconnected' ? ' · ⚠️ disconnected' : ''}</span></div>`).join('')
      : '<p class="muted small">No Rizamo accounts yet — save your key.</p>';
  };
  drawRz();
  $('rzKeySave').addEventListener('click', async () => { const k = $('rzKey').value.trim(); if (!k) return alert('Paste the key first.');
    $('rzKeySave').disabled = true; const j = await post({ do: 'rzkey', key: k }); $('rzKeySave').disabled = false;
    if (j.error) return alert(j.error); $('rzKey').value = ''; $('rzKey').placeholder = '•••••••• saved'; RZA = j.accounts || []; drawRz(); });
  $('rzReload').addEventListener('click', async () => { const j = await post({ do: 'rzaccts' }); if (j.error) return alert(j.error); RZA = j.accounts || []; drawRz(); });
  $('znKeySave').addEventListener('click', async () => { const k = $('znKey').value.trim(); if (!k) return alert('Paste the key first.');
    $('znKeySave').disabled = true; const j = await post({ do: 'zkey', key: k }); $('znKeySave').disabled = false;
    if (j.error) return alert(j.error); $('znKey').value = ''; $('znKey').placeholder = '•••••••• saved'; ZCH = j.channels || []; drawZ(); });
  $('znReload').addEventListener('click', async () => { const j = await post({ do: 'zchans' }); if (j.error) return alert(j.error); ZCH = j.channels || []; drawZ(); });
  drawZ();

  // 📅 settings
  const saveCfg = async () => {
    const chosen = [...document.querySelectorAll('#bpChans input:checked')].map((c) => c.value);
    const j = await post({ do: 'cfg', on: $('bpOn').checked ? 1 : '', channels: JSON.stringify(chosen), times: $('bpTimes').value, per_day: $('bpPerDay').value, frames: $('bpFrames').checked ? 1 : '', yt_type: $('bpYt').value, kids: $('bpKids').checked ? 1 : '' });
    if (j.error) return alert(j.error); CFG = j.cfg; $('bpTimes').value = CFG.times.map(to12).join(', '); world(); $('bpCfgMsg').textContent = '✓ Saved'; setTimeout(() => { $('bpCfgMsg').textContent = ''; }, 1500);
  };
  $('bpCfgSave').addEventListener('click', saveCfg);
  if ($('bpFf')) $('bpFf').addEventListener('click', async () => {
    $('bpFf').disabled = true; $('bpFfMsg').textContent = '⏳ নামানো হচ্ছে… পেজ বন্ধ কোরো না (১–২ মিনিট)';
    const j = await post({ do: 'ffmpeg' }); $('bpFf').disabled = false;
    $('bpFfMsg').textContent = j.ok ? '✅ বসানো হয়েছে! এখন থেকে ওয়েবসাইট নিজেই ফ্রেম কাটবে।' : '⚠️ ' + (j.error || 'হয়নি');
    if (j.ok) $('bpFf').hidden = true;
  });
  // 🌍 each Bangladesh time = what time it is for the viewers (USA · UK)
  const world = () => {
    const zones = [['America/New_York', '🇺🇸 New York'], ['America/Los_Angeles', '🇺🇸 LA'], ['Europe/London', '🇬🇧 London']];
    const day = new Date(Date.now() + 86400000).toLocaleDateString('en-CA', { timeZone: 'Asia/Dhaka' });
    $('bpWorld').innerHTML = $('bpTimes').value.split(',').map(to24).filter(Boolean).map((t) => {
      const d = new Date(`${day}T${t}:00+06:00`);
      return `🇧🇩 <b>${to12(t)}</b> = ` + zones.map(([z, n]) => `${n} ${d.toLocaleTimeString('en-US', { timeZone: z, hour: 'numeric', minute: '2-digit' })}`).join(' · ');
    }).join('<br>');
  };
  $('bpTimes').addEventListener('input', world); world();
  $('bpCpm').addEventListener('click', () => { $('bpTimes').value = '1:00 AM, 6:30 AM, 8:30 AM'; world(); saveCfg(); });
  ['bpYt', 'bpFrames', 'bpKids', 'bpPerDay'].forEach((id) => $(id).addEventListener('change', saveCfg));
  $('bpOn').addEventListener('change', async () => {
    if ($('bpOn').checked && (!CH.length || !document.querySelector('#bpChans input:checked'))) { alert('First save your Buffer key and tick at least one channel.'); $('bpOn').checked = false; return; }
    await saveCfg(); $('bpOnTxt').textContent = $('bpOn').checked ? 'চালু আছে' : 'বন্ধ আছে'; dash();
  });

  // ⬆ upload
  $('bpUp').addEventListener('click', async () => {
    const files = [...$('bpFile').files]; if (!files.length) return alert('Choose a video first.');
    const bar = $('bpBar'), show = (p, t) => { bar.querySelector('i').style.width = p + '%'; bar.querySelector('span').textContent = t; };
    $('bpUp').disabled = true; bar.hidden = false;
    try {
      for (const [n, file] of files.entries()) {
        const b = await post({ do: 'up_begin', name: file.name, size: String(file.size) }); if (b.error) throw new Error(b.error);
        let off = 0, tries = 0;
        while (off < file.size) {
          const r = await post({ do: 'up_part', id: b.id, off: String(off) }, file.slice(off, off + PART));
          if (r.error) { if (r.have !== undefined) { off = r.have; continue; } if (++tries > 5) throw new Error(r.error); await new Promise((z) => setTimeout(z, 3000)); continue; }
          tries = 0; off = r.have; const p = Math.round(off / file.size * 100); show(p, `⬆ ${n + 1}/${files.length} · ${p}% — keep this page open`);
        }
      }
      show(100, '✅ Uploaded'); $('bpFile').value = ''; load();
    } catch (e) { show(0, '⚠️ ' + e.message); }
    $('bpUp').disabled = false;
  });

  // 🖼 frames from the browser (when the website cannot take them itself) → the AI writes the title
  const busy = new Set();
  const frames = async (v) => {
    if (busy.has(v.id)) return; busy.add(v.id);
    const vid = document.createElement('video'); vid.muted = true; vid.preload = 'auto'; vid.src = v.url; vid.crossOrigin = 'anonymous';
    try {
      await new Promise((ok, no) => { vid.onloadedmetadata = ok; vid.onerror = no; setTimeout(no, 30000); });
      const out = [], cv = document.createElement('canvas');
      for (const p of [0.15, 0.5, 0.85, -1]) {   // -1 = 1 second before the end (the END text)
        vid.currentTime = p < 0 ? Math.max(0.3, vid.duration - 1) : Math.max(0.3, vid.duration * p); await new Promise((ok) => { vid.onseeked = ok; setTimeout(ok, 8000); });
        const s = 512 / Math.max(vid.videoWidth, vid.videoHeight); cv.width = Math.round(vid.videoWidth * s); cv.height = Math.round(vid.videoHeight * s);
        cv.getContext('2d').drawImage(vid, 0, 0, cv.width, cv.height); out.push(cv.toDataURL('image/jpeg', 0.7));
      }
      const el = document.querySelector(`[data-id="${v.id}"] .stx`); if (el) el.textContent = '🖼 saving pictures of the video for the AI…';
      await post({ do: 'frames', id: v.id, f: JSON.stringify(out) });
    } catch (e) { /* the server falls back to the file name */ }
    load();
  };

  // 📋 the list
  const ST = { dup: '🛑 কপি — আবার যাবে না', new: '💤 রাখা আছে — টাইটেল লেখা হবে ৫ ঘণ্টা আগে', ask: '✍️ এজেন্ট টাইটেল লিখবে', ready: '✍️ টাইটেল তৈরি — সময়ের অপেক্ষা', sent: '📤 শিডিউল হয়ে গেছে', posted: '✅ পোস্ট হয়েছে', error: '⚠️ সমস্যা' };
  const STC = { dup: 'dg-c6', new: 'dg-c4', ready: 'dg-c3', sent: 'dg-c1', posted: 'dg-c3', error: 'dg-c6' };
  const ny = (ts) => ts ? new Date(ts * 1000).toLocaleString('en-US', { timeZone: 'America/New_York', weekday: 'short', hour: 'numeric', minute: '2-digit' }) : '';
  const bdDay = (ts) => new Date(ts * 1000).toLocaleDateString('en-CA', { timeZone: 'Asia/Dhaka' });
  const chanOf = (v) => v.route ? ((ROUTES.find((r) => r.tag === v.route) || { name: '@' + v.route }).name) : (CH.find((c) => c.service === 'youtube' && (CFG.channels || []).includes(c.id)) || { name: 'Main' }).name;
  // 📊 the numbers on top + the limits of today
  const dash = () => {
    const now = Date.now() / 1000, today = bdDay(now), act = LIST.filter((v) => v.status !== 'dup');
    const wait = act.filter((v) => ['new', 'ready'].includes(v.status)).length;
    const perDay = (CFG.per_day || 2) + ROUTES.reduce((a, r) => a + (+r.per_day || 0), 0);
    const tdy = act.filter((v) => v.at && bdDay(v.at) === today), gone = tdy.filter((v) => v.at <= now && ['sent', 'posted'].includes(v.status)).length;
    const next = act.filter((v) => v.at > now && v.status !== 'error').sort((a, b) => a.at - b.at)[0];
    const bad = act.filter((v) => v.status === 'error').length;
    $('bpKpis').innerHTML = `<div class="dg-kpi"><small>⏳ লাইনে অপেক্ষায়</small><b>${wait}টা</b><span class="dg-muted">প্রায় ${Math.max(0, Math.ceil(wait / perDay))} দিনের ভিডিও</span></div>
      <div class="dg-kpi"><small>✅ আজ গেছে</small><b>${gone} / ${tdy.length || perDay}</b><div class="dg-bar"><i style="width:${Math.min(100, Math.round(gone / Math.max(1, tdy.length || perDay) * 100))}%"></i></div></div>
      <div class="dg-kpi"><small>⏭ পরের পোস্ট</small><b>${next ? fmt(next.at).replace(' (BD)', '') : '—'}</b><span class="dg-muted">${next ? '🇺🇸 ' + ny(next.at) : 'লাইনে কিছু নেই'}</span></div>
      <div class="dg-kpi"><small>${bad ? '⚠️ সমস্যা' : '▶️ চ্যানেল'}</small><b>${bad ? bad + 'টা' : (CH.filter((c) => (CFG.channels || []).includes(c.id)).length + ZCH.length)}</b><span class="dg-muted">${bad ? 'নিচে লাল লেখা দেখো' : 'Buffer + Zernio'}</span></div>`;
    const rows = [];
    CH.filter((c) => (CFG.channels || []).includes(c.id)).forEach((c) => { const l = LIM[c.id]; if (!l) return; const lim = l.limit || 0, pct = lim ? Math.round(l.used / lim * 100) : 5;
      rows.push(`<div><div class="r"><span>${ICON[c.service] || ''} · ${esc(c.name)} <span class="dg-muted">Buffer</span></span><b>${l.used}/${lim || '∞'}</b></div><div class="dg-bar"><i class="${l.full ? 'warn' : ''}" style="width:${Math.max(3, Math.min(100, pct))}%"></i></div></div>`); });
    ZCH.forEach((z) => { const n = act.filter((v) => v.at && bdDay(v.at) === today && v.posts && v.posts['zn:' + z.id]).length;
      rows.push(`<div><div class="r"><span>▶️ YouTube · ${esc(z.name)} <span class="dg-muted">Zernio</span></span><b>${n} · সীমা নেই</b></div><div class="dg-bar"><i style="width:${Math.max(3, Math.min(100, n * 10))}%"></i></div></div>`); });
    $('bpLims').innerHTML = rows.join('') || '<span class="dg-muted">Buffer বা Zernio কানেক্ট করলে এখানে দেখাবে।</span>';
  };
  const fmt = (ts) => ts ? new Date(ts * 1000).toLocaleString('en-GB', { timeZone: 'Asia/Dhaka', day: '2-digit', month: 'short', hour: 'numeric', minute: '2-digit', hour12: true }).toUpperCase().replace(/(\d) ([A-Z]{3})/, (m, a, b) => a + ' ' + b[0] + b.slice(1).toLowerCase()) + ' (BD)' : '—';
  const local = (ts) => { if (!ts) return ''; const d = new Date((ts + 6 * 3600) * 1000); return d.toISOString().slice(0, 16); };
  const seenTxt = (t) => { const m = /"what"\s*:\s*"((?:[^"\\]|\\.)*)/.exec(t || ''); return m ? m[1].replace(/\\"/g, '"') : t; };
  const card = (v) => {
      const lock = ['sent', 'posted'].includes(v.status);
      return `<div class="bp-it" data-id="${v.id}">${v.gone ? '<div style="width:92px;height:150px;border-radius:8px;background:#0f1530;display:flex;align-items:center;justify-content:center;font-size:28px">✅</div>' : `<video src="${esc(v.url)}#t=1" preload="metadata" muted playsinline></video>`}
        <div><div><span class="dg-chip ${v.route ? 'dg-c2' : 'dg-c1'}">▶️ ${esc(chanOf(v))}</span>${v.roblox || /roblox(?!\s*[-_ ]?\s*kick)/i.test(v.name || '') ? '<span class="dg-chip dg-c5">🟥 Roblox</span>' : ''}<span class="dg-chip ${STC[v.status] || 'dg-c4'}">${v.status === 'new' && v.ask_agent ? ST.ask : (ST[v.status] || v.status)}</span><br><small class="muted">${esc(v.name)} · ${(v.size / 1048576).toFixed(1)} MB${v.src ? ' · title by ' + ((v.src === 'agent' ? '🤖 your agent (wrote it itself)' : ({ 'ai-frames': '🧠 AI (watched the video)', 'ai-name': '✨ AI (from the name)', 'built-in': 'hook mix' }[v.src.split('+')[0]] || v.src) + (v.src.includes('+agent') ? ' · edited by 🤖 agent' : ''))) : ''}</small></div>
        <div class="stx muted small" style="margin:4px 0">🕒 <b>${fmt(v.at)}</b>${v.at ? ' · 🇺🇸 ' + ny(v.at) : ''}<br>${v.phone_time ? `📱 ফোনে ${fmt(v.phone_time)} · ` : ''}📥 এসেছে ${fmt(v.added)}</div>
        ${v.status === 'new' ? '' : `<input class="ti" value="${esc(v.title)}" ${lock ? 'readonly' : ''} placeholder="Title">
        <textarea class="de" ${lock ? 'readonly' : ''}>${esc(v.desc)}</textarea>
        <details class="bp-caps"><summary>📘 Facebook / 📸 Instagram captions</summary>
          <label>📘 Facebook<textarea class="fbt" ${lock ? 'readonly' : ''} placeholder="empty = title + YouTube description">${esc(v.fb || '')}</textarea></label>
          <label>📸 Instagram<textarea class="igt" ${lock ? 'readonly' : ''} placeholder="empty = title + YouTube description">${esc(v.ig || '')}</textarea></label></details>`}
        ${Object.values(v.posts || {}).length ? `<div class="bp-plat">${Object.values(v.posts).map((p) => `${ICON[p.svc] || p.svc}${p.via === 'zernio' ? ' ' + esc(p.name) + ' (Zernio)' : p.via === 'rizamo' ? ' (Rizamo)' : ''}: <b>${p.st === 'limit' ? '⛔ daily limit — skipped' : p.st === 'zernio' ? '↪ through Zernio' : esc(p.st)}</b>${p.url ? ` <a href="${esc(p.url)}" target="_blank" rel="noopener">↗</a>` : ''}`).join(' · ')}</div>` : ''}
        ${v.pin ? `<div class="small" style="margin:4px 0">📌 পিন কমেন্ট: <b>${esc(v.pin)}</b>${Object.values(v.posts || {}).filter((p) => p.via === 'zernio').map((p) => p.pin_done
          ? ` <span style="color:#4ade80">· ✅ ${esc(p.name)}-এ কমেন্ট গেছে${p.url ? ` — <a href="${esc(p.url)}" target="_blank" rel="noopener">খুলে হাতে পিন করো ↗</a>` : ''}</span>`
          : (p.pin_err ? ` <span style="color:#f87171">· ⚠️ ${esc(p.name)}: ${esc(p.pin_err)}</span>` : ` <span class="muted">· ⏳ ${esc(p.name)}: ভিডিও লাইভ হলে কমেন্ট যাবে</span>`)).join('')}</div>` : ''}
        ${v.seen ? `<div class="muted small" style="margin:4px 0">👀 AI ভিডিওতে দেখেছে: ${esc(seenTxt(v.seen))}${(v.seen_countries || []).length ? `<br>🏳️ দেশ: <b>${esc(v.seen_countries.join(', '))}</b>` : ''}${(v.seen_names || []).length ? `<br>🔤 নাম: <b>${esc(v.seen_names.join(', '))}</b>` : ''}</div>` : ''}
        ${v.ai_err ? `<div class="err">🧠 AI লিখতে পারেনি${v.ai_tries && v.status === 'new' ? ` (আবার চেষ্টা করবে · ${v.ai_tries}/8)` : ''}: ${esc(v.ai_err)}</div>` : ''}
        ${!v.seen && v.seen_err ? `<div class="err">👀 ফ্রেম দেখতে পারেনি: ${esc(v.seen_err)}</div>` : ''}
        ${v.err ? `<div class="err">⚠️ ${esc(v.err)}</div>` : ''}
        <div class="acts">${lock ? '' : `<button data-a="save" type="button">💾 Save</button><input type="datetime-local" class="at" value="${local(v.at)}" style="width:auto"><button data-a="regen" type="button">✨ New title</button><button data-a="now" type="button">🚀 এখনই পোস্ট</button>`}
          ${lock && v.status === 'sent' && !v.gone && v.at > Date.now() / 1000 + 600 ? `<input type="datetime-local" class="at" value="${local(v.at)}" style="width:auto"><button data-a="retime" type="button">🕒 এই সময়ে পোস্ট</button><button data-a="now" type="button">🚀 এখনই পোস্ট</button>` : ''}${lock && !v.gone && v.at > Date.now() / 1000 + 1200 && !Object.values(v.posts || {}).some((p) => !['scheduled', 'zernio', 'limit', 'error', ''].includes(p.st || '')) ? '<button data-a="airewrite" type="button">✨ AI দিয়ে আবার লেখো</button>' : ''}<button data-a="cpt" type="button">📋 Title</button><button data-a="cpd" type="button">📋 Description</button>
          ${v.status === 'error' ? '<button data-a="retry" type="button">🔁 Try again</button>' : ''}<button data-a="del" type="button">🗑</button></div></div></div>`;
  };
  const render = (list) => {
    const up = list.filter((v) => !['posted', 'dup'].includes(v.status)).sort((a, b) => (a.status === 'error' ? -1 : 0) - (b.status === 'error' ? -1 : 0) || (a.at || 9e9) - (b.at || 9e9));
    const done = list.filter((v) => ['posted', 'dup'].includes(v.status)).sort((a, b) => (b.at || 0) - (a.at || 0));
    $('bpCount').textContent = `${up.length}টা ভিডিও`; $('bpDoneN').textContent = done.length;
    $('bpList').innerHTML = up.length ? up.map(card).join('') : '<p class="muted">লাইনে কোনো ভিডিও নেই — ফোন থেকে পাঠালে বা নিচে আপলোড করলে এখানে আসবে।</p>';
    $('bpDone').innerHTML = done.slice(0, 40).map(card).join('') || '<p class="muted small">এখনো কিছু না।</p>';
    dash();
    if (CFG.frames && AI) list.filter((v) => v.status === 'new' && !v.gone && !v.hf).forEach(frames);
  };
  let LIST = [];
  const load = async () => { const j = await post({ do: 'tick' }); if (j.error) return; LIST = (j.list || []).map((v) => ({ ...v, url: v.url || '' })); render(LIST);
    $('bpLast').textContent = new Date().toLocaleTimeString('en-US', { timeZone: 'Asia/Dhaka', hour: 'numeric', minute: '2-digit' }) ; };
  $('bpTick').addEventListener('click', load);
  document.addEventListener('click', async (e) => {
    const b = e.target.closest('.bp-it button[data-a]'); if (!b) return; const it = b.closest('.bp-it'), id = it.dataset.id, a = b.dataset.a, v = LIST.find((x) => x.id === id);
    if (a === 'cpt') return copyTxt(v.title, b); if (a === 'cpd') return copyTxt(v.desc, b);
    if (a === 'del' && !confirm('Delete this video' + (v.status === 'sent' ? ' (and its scheduled posts)' : '') + '?')) return;
    if (a === 'now' && !confirm('এখনই পোস্ট করবে? প্রায় ৭ মিনিট পরে সব প্ল্যাটফর্মে যাবে (যেগুলোতে আগেই গেছে সেগুলো বাদে)।')) return;
    if (a === 'airewrite' && !confirm('AI ভিডিওটা দেখে নতুন টাইটেল আর ডিসক্রিপশন লিখবে। পুরনো শিডিউল বাতিল হয়ে নতুন লেখা দিয়ে আবার শিডিউল হবে। চালাবো?')) return;
    b.disabled = true; if (a === 'now') b.textContent = '⏳ পাঠাচ্ছে… (১–২ মিনিট)'; if (a === 'airewrite') b.textContent = '⏳ AI দেখছে… (৩০–৬০ সেকেন্ড)';
    const d = { do: a === 'save' ? 'edit' : a, id };
    if (a === 'retime') { const at = it.querySelector('.at').value; if (!at) { b.disabled = false; return alert('আগে সময়টা বেছে নিন।'); } d.at = at.replace('T', ' '); b.textContent = '⏳ বদলাচ্ছে…'; }
    if (a === 'save') { d.title = it.querySelector('.ti').value; d.desc = it.querySelector('.de').value; d.fb = it.querySelector('.fbt').value; d.ig = it.querySelector('.igt').value; const at = it.querySelector('.at').value; if (at) d.at = at.replace('T', ' '); }
    const j = await post(d); if (j.error) alert(j.error); else if (j.note) alert(j.note); load();
  });
  load(); setInterval(load, 120000);
})();
</script>
<?php page_end();
