<?php
// 🤖 My AI Agent page: settings (provider, key, when it runs, what it may do), cards waiting for Yes, what it did, chat.
require __DIR__ . '/../_boot.php';
$admin = require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    header('Content-Type: application/json; charset=utf-8');
    $do = (string) ($_POST['do'] ?? '');
    @set_time_limit(240);
    $out = ['ok' => true];
    if ($do === 'cfg') {
        $prov = (string) ($_POST['provider'] ?? '');
        $key = trim((string) ($_POST['key'] ?? ''));
        if ($key !== '' && isset(AG_PROVIDERS[$prov])) {
            if (strlen($key) < 20 || preg_match('/\s/', $key)) { echo json_encode(['error' => 'That API key looks wrong — copy it again.']); exit; }
            setting_set('ag_key_' . $prov, $key);
        }
        if (!empty($_POST['forget']) && isset(AG_PROVIDERS[$prov])) setting_set('ag_key_' . $prov, '');
        ag_save($_POST);
        $c = ag_cfg();
        if (!empty($_POST['test'])) {   // a tiny call to check the key
            $r = ag_call($c, 'Reply with the single word OK.', [['role' => 'user', 'content' => 'Test']]);
            $out = isset($r['error']) ? ['error' => $r['error']] : ['ok' => true, 'msg' => '✓ ' . AG_PROVIDERS[$c['provider']]['label'] . ' answered — the key works.'];
        }
    } elseif ($do === 'run') { $r = ag_watch(true); $out['msg'] = implode(' ', $r) ?: 'done'; }
    elseif ($do === 'chat') {
        // answer at once, then think in the background (free models can be slow; the browser would give up)
        $text = trim((string) ($_POST['text'] ?? ''));
        if ($text === '') { echo json_encode(['error' => 'Write something first.']); exit; }
        if ((int) (setting_get('ag_busy') ?? 0) > time() - 300) { echo json_encode(['error' => 'The agent is still answering the last message — wait a moment.']); exit; }
        setting_set('ag_busy', (string) time()); setting_set('ag_chat_err', '');
        $msgs = ag_load('chat'); $msgs[] = ['role' => 'user', 'content' => mb_substr($text, 0, 2000)]; ag_store('chat', $msgs);   // shows at once
        ignore_user_abort(true);
        $body = json_encode(['ok' => true, 'busy' => true]);
        header('Content-Length: ' . strlen($body)); header('Connection: close');
        echo $body;
        while (ob_get_level()) ob_end_flush();
        flush();
        if (function_exists('litespeed_finish_request')) litespeed_finish_request(); elseif (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
        try { $err = ag_chat_continue(); } catch (Throwable $e) { $err = 'Error: ' . $e->getMessage(); }
        setting_set('ag_chat_err', (string) $err); setting_set('ag_busy', '0');
        exit;
    }
    elseif ($do === 'chatpoll') {
        $out = ['busy' => (int) (setting_get('ag_busy') ?? 0) > time() - 300, 'error' => (string) (setting_get('ag_chat_err') ?? '') ?: null]; if (!$out['error']) unset($out['error']);
        if (!$out['busy']) { $m = ag_load('chat'); $last = end($m); $t = ''; if ($last && $last['role'] === 'assistant') foreach ((array) $last['content'] as $b) if (($b['type'] ?? '') === 'text') $t .= $b['text']; $out['last'] = ag_12h(trim($t)); }
    }
    elseif ($do === 'newchat') ag_store('chat', []);
    elseif ($do === 'card') { [$ok, $w] = ag_answer_card((string) ($_POST['id'] ?? ''), ($_POST['yes'] ?? '') === '1'); $out = $ok ? ['ok' => true, 'msg' => $w] : ['error' => $w]; }
    elseif ($do === 'forgetnotes') ag_store('notes', []);
    else $out = ['error' => 'unknown'];
    echo json_encode($out, JSON_UNESCAPED_UNICODE); exit;
}

$c = ag_cfg(); $u = ag_use(); $cards = ag_load('cards'); $log = ag_load('log'); $chat = ag_load('chat'); $notes = ag_load('notes');
$active = ag_active($c); $last = (int) (setting_get('ag_last_run') ?? 0);
$gap = $c['mode'] === 'always' ? 1800 : (int) $c['every'] * 3600;
$next = $active ? max(time(), $last + $gap) : 0;
$tools = ['uploads_overview' => 'Auto Upload', 'growth_report' => 'Growth Brain', 'post_numbers' => 'post numbers', 'youtube_comments' => 'YouTube comments', 'trend_report' => '📈 Trend Watch', 'remember' => 'its notes'];
page_start('My AI Agent', 'agent', $admin);
?>
<link rel="stylesheet" href="/assets/digital.css?v=1">
<div class="page-head"><div>
  <h1>🤖 আমার AI এজেন্ট</h1>
  <p class="muted">অটো আপলোড, হিসাব আর কমেন্ট দেখে — নিজে কাজ করে, দরকার হলে তোমাকে জিজ্ঞেস করে। কোনো key বা পাসওয়ার্ড দেখতে পারে না, কোডও বদলাতে পারে না।</p>
</div></div>
<?php $pause = (int) (setting_get('ag_pause_until') ?? 0); $resting = $active && $pause > time();
$doneToday = array_filter($log, fn ($x) => $x['k'] === 'did' && date('Y-m-d', $x['ts']) === date('Y-m-d'));
$costPct = $c['daily'] > 0 ? min(100, round($u['usd'] / $c['daily'] * 100)) : 0;
$modeTxt = ['off' => 'বন্ধ — শুধু চ্যাটে উত্তর দেয়', 'always' => '২৪ ঘণ্টা — প্রতি ৩০ মিনিটে', 'every' => 'প্রতি ' . (int) $c['every'] . ' ঘণ্টায়', 'until' => ($c['until'] ? date('d M g:i A', $c['until']) . ' পর্যন্ত' : 'নির্দিষ্ট সময় পর্যন্ত')][$c['mode']] ?? ''; ?>
<section class="card dg-strip">
  <div class="dg-st"><span class="dg-dot <?= $resting ? 'warn' : ($active ? '' : 'off') ?>"></span>
    <div><b><?= $resting ? '😴 বিশ্রামে — ' . date('g:i A', $pause) . ' পর্যন্ত (ফ্রি সীমা শেষ)' : ($active ? 'নজর রাখছে' : ($c['mode'] === 'off' ? 'বন্ধ' : (ag_key($c['provider']) === '' ? '⚠️ AI key নেই' : '⏹ সময় শেষ — থেমে আছে'))) ?></b>
    <div class="dg-muted"><?= e(AG_PROVIDERS[$c['provider']]['label']) ?> · <?= e($modeTxt) ?><?= $active ? ' · পরের চেক ' . date('g:i A', $next) : '' ?> · শেষ চেক <?= $last ? date('g:i A', $last) : 'কখনো না' ?></div></div></div>
  <button class="btn btn-blue btn-sm" id="agRun" type="button">▶ এখন চেক</button>
</section>
<div class="dg-kpis">
  <div class="dg-kpi"><small>💵 আজকের খরচ</small><b>$<?= number_format((float) $u['usd'], 3) ?></b><div class="dg-bar"><i class="<?= $costPct >= 100 ? 'full' : ($costPct >= 80 ? 'warn' : 'blue') ?>" style="width:<?= max(2, $costPct) ?>%"></i></div><span class="dg-muted">সীমা $<?= number_format((float) $c['daily'], 2) ?></span></div>
  <div class="dg-kpi"><small>✅ আজ যা করেছে</small><b><?= count($doneToday) ?>টা কাজ</b><span class="dg-muted"><?= (int) $u['runs'] ?> বার চেক করেছে<?= !empty($u['skipped']) ? ' · ' . (int) $u['skipped'] . ' বার নতুন কিছু না থাকায় AI ডাকেনি (খরচ $0)' : '' ?></span></div>
  <div class="dg-kpi"><small>✋ তোমার উত্তরের অপেক্ষায়</small><b><?= count($cards) ?>টা</b><span class="dg-muted"><?= $cards ? 'নিচে হলুদ বাক্সে' : 'কিছু বাকি নেই' ?></span></div>
  <div class="dg-kpi"><small>🧠 মনে রাখা কথা</small><b><?= count($notes) ?>টা</b><span class="dg-muted"><?= $c['full'] ? '🔓 পুরো স্বাধীনতা চালু' : 'কিছু কাজে অনুমতি লাগে' ?></span></div>
</div>

<?php
  // 💵 where the money goes — today per job, and the last 7 days
  $JOB = ['agent_check' => ['🔁', 'এজেন্টের পুরো চেক (Sonnet — নতুন / ব্যর্থ ভিডিও, দিনে একবার)'], 'agent_check_light' => ['⚡', 'এজেন্টের ছোট চেক (Haiku)'], 'agent_chat' => ['💬', 'তোমার সাথে চ্যাট'], 'titles' => ['✍️', 'টাইটেল · ডিসক্রিপশন · ক্যাপশন · পিন কমেন্ট'],
          'frames' => ['👀', 'ভিডিওর ফ্রেম দেখা'], 'comments' => ['💭', 'কমেন্টের রিপ্লাই'], 'video_notes' => ['🎬', 'প্রতিটা ভিডিওর ব্যাখ্যা'], 'lessons' => ['🧠', 'প্রতিদিনের শিক্ষা'],
          'title_generator' => ['🏷', 'টাইটেল জেনারেটর পেজ'], 'other' => ['•', 'অন্যান্য (আগের হিসাব)']];
  $by = (array) ($u['by'] ?? []); uasort($by, fn ($a, $b) => $b['usd'] <=> $a['usd']); $mx = max(0.000001, ...array_values(array_map(fn ($x) => $x["usd"], $by ?: [["usd" => 0]])));
  $hist = ag_load('costs'); $week = []; foreach (array_slice($hist, -7, null, true) as $dd) foreach ($dd as $t => $v2) $week[$t] = ($week[$t] ?? 0) + $v2; arsort($week);
?>
<details class="card ag-cost"<?= $by ? '' : '' ?>><summary>💵 কোন কাজে কত খরচ হচ্ছে <span class="dg-muted">(আজ $<?= number_format((float) $u['usd'], 3) ?>)</span></summary>
  <?php if (!$by): ?><p class="dg-muted small">আজ থেকে হিসাব রাখা শুরু হলো — কিছুক্ষণ পর এখানে কাজ অনুযায়ী খরচ দেখাবে।</p><?php endif; ?>
  <?php foreach ($by as $t => $x): $j = $JOB[$t] ?? ['•', $t]; ?>
  <div class="ag-cr"><div class="ag-ct"><span><?= $j[0] ?> <?= e($j[1]) ?></span><b>$<?= number_format($x['usd'], 3) ?></b></div>
    <div class="dg-bar"><i style="width:<?= round($x['usd'] / $mx * 100) ?>%"></i></div>
    <div class="dg-muted small"><?= (int) $x['calls'] ?> বার · <?= number_format((int) $x['in']) ?> টোকেন পড়েছে · <?= number_format((int) $x['out']) ?> টোকেন লিখেছে · <?= e(str_replace('claude-', '', (string) $x['model'])) ?></div></div>
  <?php endforeach; ?>
  <?php if ($week): ?><div class="dg-muted small" style="margin-top:10px">📅 শেষ ৭ দিন: <?= implode(' · ', array_map(fn ($t, $v2) => ($JOB[$t][0] ?? '•') . ' $' . number_format($v2, 2), array_keys($week), $week)) ?> · মোট $<?= number_format(array_sum($week), 2) ?></div><?php endif; ?>
  <?php if (($img = (float) (setting_get('img_spend') ?? 0)) > 0): ?><div class="dg-muted small">🎨 আলাদা: Player Kick-এর ✨ AI ছবি (OpenAI) এ পর্যন্ত $<?= number_format($img, 2) ?></div><?php endif; ?>
</details>
<style>.ag-cost summary{cursor:pointer;font-weight:700}.ag-cr{margin-top:10px}.ag-ct{display:flex;justify-content:space-between;gap:8px;font-size:14px}.ag-cr .dg-bar{margin:4px 0}</style>

<?php if ($cards): ?>
<section class="card ag-cards"><h2>✋ তোমার “হ্যাঁ” লাগবে</h2>
  <?php foreach ($cards as $id => $k): ?><div class="ag-card"><div><b><?= e($k['t']) ?></b><?= $k['why'] ? '<div class="muted small">' . e($k['why']) . '</div>' : '' ?></div>
    <span><button class="btn btn-green btn-sm" data-card="<?= e($id) ?>" data-yes="1" type="button">✓ হ্যাঁ</button> <button class="btn btn-ghost btn-sm" data-card="<?= e($id) ?>" data-yes="0" type="button">✗ না</button></span></div><?php endforeach; ?>
</section>
<?php endif; ?>

<div class="ag-grid">
<section class="card">
  <h2 class="ag-h">💬 এজেন্টের সাথে কথা <button class="btn btn-ghost btn-sm" id="agCopyAll" type="button">📋 পুরো চ্যাট কপি</button> <label class="ag-read"><input type="checkbox" id="agRead"> 🔊 উত্তর পড়ে শোনাও</label></h2>
  <p class="muted small" id="agVoiceNote" hidden></p>
  <div class="ag-chat" id="agChat">
    <?php if (!$chat): ?><p class="muted small">যা খুশি জিজ্ঞেস করো, যেমন: “আজ কোন ভিডিও ভালো চলছে?”, “পরের ভিডিওর টাইটেল ঠিক করো”, “কাল কখন পোস্ট করা ভালো?”</p><?php endif;
    foreach ($chat as $m) {
        if ($m['role'] === 'user') { if (is_string($m['content'])) echo '<div class="me">' . nl2br(e($m['content'])) . '</div>'; continue; }
        foreach ($m['content'] as $b) {
            if ($b['type'] === 'text' && trim($b['text']) !== '') echo '<div class="ai">' . nl2br(e(ag_12h($b['text']))) . '</div>';
            if ($b['type'] === 'tool_use') echo isset(AG_ACTIONS[$b['name']]) ? '<div class="act">⚙️ ' . e(ag_action_text($b['name'], (array) ($b['input'] ?? []))) . '</div>' : '<div class="look">🔎 looked at ' . e($tools[$b['name']] ?? $b['name']) . '</div>';
        }
    } ?>
  </div>
  <div class="ag-in"><button class="ag-mic" id="agMic" type="button" title="Speak in Bangla" aria-label="Speak your question">🎤</button><textarea id="agText" rows="2" placeholder="🎤 চেপে বলো, বা লেখো…"></textarea><button class="btn btn-blue" id="agSend" type="button">পাঠাও</button></div>
  <button class="btn btn-ghost btn-sm" id="agNew" type="button">＋ নতুন চ্যাট</button>
</section>

<section class="card">
  <h2>📜 এজেন্ট যা করেছে</h2>
  <div class="ag-log dg-tl">
    <?php $ic = ['check' => '🔎', 'did' => '✅', 'fail' => '⚠️', 'ask' => '✋', 'no' => '✗', 'error' => '❌'];
    foreach (array_slice($log, 0, 60) as $x): ?><div class="ag-l <?= e($x['k']) ?>"><div class="ag-lh"><span class="ag-ic"><?= $ic[$x['k']] ?? '•' ?></span><span class="ag-tm"><?= date('d M · g:i A', $x['ts']) ?></span></div><div class="ag-lt"><?= nl2br(e(ag_12h($x['t']))) ?></div><?= !empty($x['why']) ? '<div class="ag-why">' . e(ag_12h($x['why'])) . '</div>' : '' ?></div><?php endforeach;
    if (!$log): ?><p class="muted small">এখনো কিছু না।</p><?php endif; ?>
  </div>
  <?php if ($notes): ?><details><summary class="muted small">🧠 Agent's notes (<?= count($notes) ?>)</summary><ul class="small"><?php foreach (array_reverse($notes) as $n) echo '<li>' . e($n) . '</li>'; ?></ul><button class="btn btn-ghost btn-sm" id="agForget" type="button">Forget notes</button></details><?php endif; ?>
</section>
</div>

<details class="dg-fold"><summary>⚙️ সেটিং — AI, কখন চলবে, দর্শক, অনুমতি</summary><div class="dg-in">
<section class="card">
  <h2>⚙️ Settings</h2>
  <div class="ag-set">
    <label class="field"><span>AI company</span><select id="sProv"><?php foreach (AG_PROVIDERS as $k => $p): ?><option value="<?= $k ?>" <?= $c['provider'] === $k ? 'selected' : '' ?>><?= e($p['label']) ?><?= ag_key($k) !== '' ? ' — key ✓' : '' ?></option><?php endforeach; ?></select></label>
    <label class="field"><span>Model</span><select id="sModel"></select></label>
    <p class="small muted" style="margin:4px 0 10px">🧠 <b>ভারী কাজে এই মডেল:</b> টাইটেল, ডিসক্রিপশন, ক্যাপশন, পিন কমেন্ট, পোস্টের সময়, প্রতিদিনের শিক্ষা — এখানে <b>claude-sonnet-5-5</b> রাখো।<br>⚡ <b>হালকা কাজ সবসময় সস্তা Haiku-তে:</b> কমেন্টের রিপ্লাই, ভিডিওর ফ্রেম দেখা, প্রতিটা ভিডিওর ছোট ব্যাখ্যা।</p>
    <label class="field"><span>Other model name (optional; needed for “Other LLM API”)</span><input id="sCustom" value="<?= e($c['custom_model']) ?>" placeholder="leave empty"></label>
    <label class="field" id="sUrlBox"><span>API address (URL) — from your LLM API service, e.g. https://api.example.com/v1</span><input id="sUrl" value="<?= e($c['custom_url']) ?>" placeholder="https://…/v1"></label>
    <label class="field"><span>API key for this company (paste here only — never in a chat)</span><input id="sKey" type="password" autocomplete="off" placeholder=""></label>
  </div>
  <h3>When it works</h3>
  <div class="ag-modes">
    <label><input type="radio" name="sMode" value="off" <?= $c['mode'] === 'off' ? 'checked' : '' ?>> ⚪ Off <small class="muted">(only answers in the chat)</small></label>
    <label><input type="radio" name="sMode" value="always" <?= $c['mode'] === 'always' ? 'checked' : '' ?>> 🟢 24 hours on <small class="muted">(checks every 30 minutes)</small></label>
    <label><input type="radio" name="sMode" value="every" <?= $c['mode'] === 'every' ? 'checked' : '' ?>> ⏱ Every <select id="sEvery"><?php foreach ([1, 2, 3, 4, 6, 8, 12, 24] as $h): ?><option value="<?= $h ?>" <?= (int) $c['every'] === $h ? 'selected' : '' ?>><?= $h ?></option><?php endforeach; ?></select> hours</label>
    <label><input type="radio" name="sMode" value="until" <?= $c['mode'] === 'until' ? 'checked' : '' ?>> ⏳ On until <input type="datetime-local" id="sUntil" value="<?= $c['until'] ? date('Y-m-d\TH:i', $c['until']) : '' ?>"> <small class="muted">(checks every chosen hours, then stops)</small></label>
  </div>
  <h3>Who watches your videos</h3>
  <label class="field" style="max-width:320px"><span>Main audience (the agent plans times and titles for them)</span><select id="sAud"><?php foreach (AG_AUDIENCE as $k => $a): ?><option value="<?= $k ?>" <?= $c['audience'] === $k ? 'selected' : '' ?>><?= e($a['label']) ?></option><?php endforeach; ?></select></label>
  <p class="muted small">Their clock now: <?= e(ag_clock($c['audience'])) ?></p>
  <h3>What it may do by itself <small class="muted">(the rest waits for your Yes)</small></h3>
  <label class="check ag-full" style="border-color:#22c55e"><input type="checkbox" id="sWriter" <?= $c['writer'] ? 'checked' : '' ?>> <span><b>✍️ The agent writes every title itself</b> — word by word, after studying which of your titles went viral. No generator. About 6 hours before a video's time it writes its title, description and hashtags after looking at the numbers (if it has not done it 5 hours before, Auto Upload writes one so nothing is late).</span></label>
  <label class="check ag-full"><input type="checkbox" id="sFull" <?= $c['full'] ? 'checked' : '' ?>> <span><b>🔓 Full freedom</b> — the agent decides everything by itself: posting times, how many a day, each video's time, titles, descriptions, skipping bad videos. You only watch “What the agent did”.</span></label>
  <div class="ag-perm">
    <?php foreach (['p_edit' => 'Fix titles, descriptions and times of waiting videos', 'p_times' => 'Change the posting times', 'p_retry' => 'Try failed videos again', 'p_skip' => 'Skip / delete videos', 'p_brain' => 'Change Growth Brain mode', 'p_reply' => 'Change comment reply settings'] as $k => $lab): ?>
      <label class="check"><input type="checkbox" data-p="<?= $k ?>" <?= $c[$k] ? 'checked' : '' ?>> <span><?= e($lab) ?></span></label>
    <?php endforeach; ?>
  </div>
  <label class="field" style="max-width:260px"><span>Max cost per day (US$)</span><input id="sDaily" type="number" step="0.05" min="0.05" max="20" value="<?= e((string) $c['daily']) ?>"></label>
  <button class="btn btn-green" id="sSave" type="button">💾 Save</button> <button class="btn btn-ghost btn-sm" id="sTest" type="button">🔌 Save &amp; test the key</button>
  <p class="muted small">Rough cost: Claude Sonnet ≈ $0.02–0.05 per check, Haiku / GPT-4.1 mini / Gemini Flash / DeepSeek ≈ $0.002–0.01. 24 hours on = 48 checks a day — the daily limit stops it when reached. Needs the cPanel Cron Job (Auto Upload page) to run by itself.</p>
</section>
</div></details>

<style>
.ag-top{display:flex;gap:10px;align-items:center;flex-wrap:wrap;justify-content:space-between}
.ag-cards{border:2px solid #f59e0b}.ag-card{display:flex;justify-content:space-between;gap:10px;align-items:center;padding:8px 0;border-bottom:1px solid rgba(255,255,255,.08);flex-wrap:wrap}
.ag-grid{display:grid;grid-template-columns:1fr 1fr;gap:14px}@media(max-width:860px){.ag-grid{grid-template-columns:1fr}}
.ag-chat{max-height:460px;overflow:auto;display:flex;flex-direction:column;gap:8px;padding:4px 0}
.ag-chat .me{align-self:flex-end;background:#2563eb;padding:8px 12px;border-radius:12px 12px 2px 12px;max-width:85%}
.ag-chat .ai{background:rgba(255,255,255,.06);padding:8px 12px;border-radius:12px 12px 12px 2px;max-width:92%;line-height:1.6}
.ag-chat .look,.ag-chat .act{font-size:12px;opacity:.7}.ag-chat .act{color:#fbbf24;opacity:1}
.ag-in{display:flex;gap:8px;margin:8px 0;align-items:stretch}
.ag-mic{width:48px;border-radius:12px;border:1px solid #33406a;background:#0f1530;font-size:22px;cursor:pointer}.ag-mic.rec{background:#dc2626;border-color:#dc2626;animation:agp 1s infinite}
@keyframes agp{50%{opacity:.6}}
.ag-h{display:flex;align-items:center;gap:10px;flex-wrap:wrap}.ag-read{margin-left:auto;font-size:13px;font-weight:600;display:flex;gap:6px;align-items:center;cursor:pointer}
.ag-say{margin-top:6px;display:flex;gap:6px}.ag-say button{font-size:12px;padding:3px 9px;border-radius:8px;border:1px solid rgba(255,255,255,.18);background:rgba(255,255,255,.06);color:inherit;cursor:pointer}.ag-in textarea{flex:1;background:#0f1530;color:#fff;border:1px solid #33406a;border-radius:10px;padding:8px;font:inherit}
.ag-log{max-height:560px;overflow:auto;margin-left:6px;padding-right:6px}
.ag-log>div{flex-shrink:0}
.ag-l{padding:8px 10px;font-size:13px;line-height:1.55;background:#0d1530;border:1px solid #1e2a4f;border-radius:10px;word-break:break-word}
.ag-l.did{border-color:#1f5a3a}.ag-l.fail,.ag-l.error{border-color:#6b2a2a}.ag-l.ask{border-color:#6b5a1a}
.ag-l.check{display:block;min-height:0}.ag-lh{display:flex;align-items:center;gap:6px;margin-bottom:3px}.ag-ic{font-size:14px}.ag-tm{white-space:nowrap;font-size:11px;color:#7c8db5;background:#16203f;border-radius:6px;padding:1px 7px}
.ag-why{font-size:12px;color:#8b9bc0;margin-top:4px;border-top:1px dashed #22305a;padding-top:4px}
.dg-tl>div.ag-l:before{top:14px}
.ag-set{display:grid;grid-template-columns:1fr 1fr;gap:10px}@media(max-width:700px){.ag-set{grid-template-columns:1fr}}
.ag-full{padding:10px;border:2px solid #f59e0b;border-radius:10px;margin-bottom:8px}
.ag-modes,.ag-perm{display:flex;flex-direction:column;gap:8px;margin:6px 0 12px}
.ag-modes select,.ag-modes input{background:#0f1530;color:#fff;border:1px solid #33406a;border-radius:8px;padding:4px}
</style>
<script>
(() => {
  const csrf = <?= json_encode(csrf_token()) ?>, $ = (id) => document.getElementById(id);
  const PROV = <?= json_encode(array_map(fn ($p) => ['models' => array_keys($p['models']), 'hint' => $p['key_hint'], 'saved' => false], AG_PROVIDERS)) ?>;
  const SAVED = <?= json_encode(array_map(fn ($k) => ag_key($k) !== '', array_combine(array_keys(AG_PROVIDERS), array_keys(AG_PROVIDERS)))) ?>;
  let MODEL = <?= json_encode($c['model']) ?>;
  const post = async (d) => { const f = new FormData(); f.append('csrf', csrf); Object.entries(d).forEach(([k, v]) => f.append(k, v));
    const r = await fetch('agent.php', { method: 'POST', body: f, credentials: 'same-origin' }); return r.json().catch(() => ({ error: 'The website did not answer (' + r.status + ')' })); };
  const fillModels = () => { const p = $('sProv').value; $('sModel').innerHTML = PROV[p].models.map((m) => `<option ${m === MODEL ? 'selected' : ''}>${m}</option>`).join('');
    $('sKey').placeholder = SAVED[p] ? '•••••••• saved — paste a new one to change' : PROV[p].hint; $('sUrlBox').hidden = p !== 'custom'; };
  fillModels(); $('sProv').addEventListener('change', () => { MODEL = ''; fillModels(); });
  const cfg = () => { const d = { do: 'cfg', provider: $('sProv').value, model: $('sModel').value, custom_model: $('sCustom').value, custom_url: $('sUrl').value, key: $('sKey').value,
    mode: document.querySelector('input[name=sMode]:checked').value, audience: $('sAud').value, full: $('sFull').checked ? 1 : '', writer: $('sWriter').checked ? 1 : '', every: $('sEvery').value, until: $('sUntil').value.replace('T', ' '), daily: $('sDaily').value };
    document.querySelectorAll('[data-p]').forEach((b) => { d[b.dataset.p] = b.checked ? 1 : ''; }); return d; };
  const save = async (test) => { const d = cfg(); if (test) d.test = 1;
    if (d.mode === 'until' && !d.until) return alert('Choose until when.');
    const b = test ? $('sTest') : $('sSave'), o = b.textContent; b.disabled = true; b.textContent = '⏳';
    const j = await post(d); b.disabled = false; b.textContent = o;
    if (j.error) return alert(j.error); if (j.msg) alert(j.msg); location.reload(); };
  const syncFull = () => { document.querySelectorAll('[data-p]').forEach((b) => { if ($('sFull').checked) b.checked = true; b.disabled = $('sFull').checked; }); };
  $('sFull').addEventListener('change', syncFull); syncFull();
  $('sSave').addEventListener('click', () => save(false)); $('sTest').addEventListener('click', () => save(true));
  $('agRun').addEventListener('click', async () => { const b = $('agRun'); b.disabled = true; b.textContent = '⏳ checking… (up to 1 min)'; const j = await post({ do: 'run' }); if (j.error) alert(j.error); location.reload(); });
  // 🔊 reading replies aloud (the phone's / browser's own voice — free)
  const TTS = window.speechSynthesis; let bnVoice = null;
  const pickVoice = () => { if (!TTS) return; const vs = TTS.getVoices(); bnVoice = vs.find((v) => /^bn(-|_|$)/i.test(v.lang)) || null;
    const note = $('agVoiceNote'); if (vs.length && !bnVoice) { note.hidden = false; note.textContent = 'ℹ️ This device has no Bangla voice, so replies are read with another voice. On Android: Settings → Text-to-speech → Google → install Bengali.'; } };
  if (TTS) { pickVoice(); TTS.onvoiceschanged = pickVoice; } else { $('agRead').closest('label').hidden = true; }
  const clean = (t) => t.replace(/[*_`#>|]/g, ' ').replace(/\[(.*?)\]\(.*?\)/g, '$1').replace(/https?:\S+/g, '').replace(/-{3,}/g, ' ').replace(/[ \t]+/g, ' ').trim();
  const speak = (text) => { if (!TTS) return; TTS.cancel();
    const parts = clean(text).split(/(?<=[।.!?\n])\s+/).map((x) => x.trim()).filter(Boolean);
    parts.forEach((p) => { const u = new SpeechSynthesisUtterance(p); u.lang = bnVoice ? bnVoice.lang : 'bn-BD'; if (bnVoice) u.voice = bnVoice; u.rate = 1; TTS.speak(u); }); };
  try { $('agRead').checked = localStorage.getItem('ag_read') === '1'; } catch (e) {}
  $('agRead').addEventListener('change', () => { try { localStorage.setItem('ag_read', $('agRead').checked ? '1' : '0'); } catch (e) {} if (!$('agRead').checked && TTS) TTS.cancel(); });
  const copyText = async (t, btn) => { try { await navigator.clipboard.writeText(t); } catch (e) { const a = document.createElement('textarea'); a.value = t; a.style.position = 'fixed'; a.style.opacity = '0'; document.body.appendChild(a); a.select(); document.execCommand('copy'); a.remove(); }
    if (btn) { const o = btn.textContent; btn.textContent = '✓ Copied'; setTimeout(() => { btn.textContent = o; }, 1500); } };
  const addSay = (bubble) => { if (bubble.querySelector('.ag-say')) return; const d = document.createElement('div'); d.className = 'ag-say';
    const cp = document.createElement('button'); cp.type = 'button'; cp.textContent = '📋 Copy'; cp.addEventListener('click', () => copyText(bubble.dataset.t || bubble.innerText, cp)); d.append(cp);
    if (TTS) { const pl = document.createElement('button'); pl.type = 'button'; pl.textContent = '▶ Listen'; pl.addEventListener('click', () => speak(bubble.dataset.t || bubble.innerText));
      const st = document.createElement('button'); st.type = 'button'; st.textContent = '⏹ Stop'; st.addEventListener('click', () => TTS.cancel()); d.append(pl, st); }
    bubble.appendChild(d); };
  $('agCopyAll').addEventListener('click', (e) => {   // the whole chat as plain text (to paste somewhere else)
    const lines = [...$('agChat').children].map((el) => {
      if (el.classList.contains('me')) return '🧑 আমি: ' + el.innerText.trim();
      if (el.classList.contains('ai')) return '🤖 এজেন্ট: ' + (el.dataset.t || el.innerText).trim();
      if (el.classList.contains('act')) return '   ' + el.innerText.trim();
      if (el.classList.contains('look')) return '   ' + el.innerText.trim();
      return '';
    }).filter(Boolean);
    copyText(lines.join('\n\n'), e.target);
  });
  document.querySelectorAll('#agChat .ai').forEach((b) => { b.dataset.t = b.innerText; addSay(b); });
  // 🎤 speaking the question (Bangla)
  const SR = window.SpeechRecognition || window.webkitSpeechRecognition; let rec = null;
  if (!SR) { $('agMic').title = 'Your browser cannot listen — use Chrome'; $('agMic').addEventListener('click', () => alert('This browser cannot turn speech into text. Use Google Chrome (phone or computer).')); }
  else $('agMic').addEventListener('click', () => {
    if (rec) { rec.stop(); return; }
    if (TTS) TTS.cancel();
    rec = new SR(); rec.lang = 'bn-BD'; rec.interimResults = true; rec.continuous = false;
    const before = $('agText').value.trim(); let said = '';
    rec.onresult = (e) => { said = [...e.results].map((r) => r[0].transcript).join(' '); $('agText').value = (before ? before + ' ' : '') + said; };
    rec.onerror = (e) => { if (e.error === 'not-allowed') alert('Allow the microphone for this site (the 🔒 next to the address → Microphone → Allow).'); };
    rec.onend = () => { $('agMic').classList.remove('rec'); rec = null; if (said.trim()) send(); };
    $('agMic').classList.add('rec'); rec.start();
  });
  const wait = async () => {   // the agent thinks in the background — ask every 3 s if it is done
    for (let i = 0; i < 100; i++) {
      await new Promise((z) => setTimeout(z, 3000)); const j = await post({ do: 'chatpoll' });
      if (!j.busy) {
        if (j.error) alert(j.error);
        const ch = $('agChat'); ch.querySelectorAll('.look').forEach((x) => { if (x.textContent.startsWith('⏳')) x.remove(); });
        if (j.last) { const b = document.createElement('div'); b.className = 'ai'; b.textContent = j.last; b.dataset.t = j.last; ch.appendChild(b); addSay(b); ch.scrollTop = ch.scrollHeight; if ($('agRead').checked) speak(j.last); }
        $('agSend').disabled = false; $('agSend').textContent = 'Send'; return;
      }
    }
    location.reload(); };
  const send = async () => { const t = $('agText').value.trim(); if (!t) return; $('agSend').disabled = true; $('agSend').textContent = '⏳';
    const ch = $('agChat'), me = document.createElement('div'); me.className = 'me'; me.textContent = t; ch.appendChild(me);
    const th = document.createElement('div'); th.className = 'look'; th.textContent = '⏳ thinking… (free models can take up to a minute)'; ch.appendChild(th); ch.scrollTop = ch.scrollHeight;
    $('agText').value = '';
    const j = await post({ do: 'chat', text: t }); if (j.error) { alert(j.error); location.reload(); return; } wait(); };
  if (<?= json_encode((int) (setting_get('ag_busy') ?? 0) > time() - 300) ?>) { const ch = $('agChat'), th = document.createElement('div'); th.className = 'look'; th.textContent = '⏳ thinking…'; ch.appendChild(th); $('agSend').disabled = true; wait(); }
  $('agSend').addEventListener('click', send); $('agText').addEventListener('keydown', (e) => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); send(); } });
  $('agNew').addEventListener('click', async () => { await post({ do: 'newchat' }); location.reload(); });
  document.querySelectorAll('[data-card]').forEach((b) => b.addEventListener('click', async () => { b.disabled = true; const j = await post({ do: 'card', id: b.dataset.card, yes: b.dataset.yes }); if (j.error) alert(j.error); location.reload(); }));
  const f = $('agForget'); if (f) f.addEventListener('click', async () => { await post({ do: 'forgetnotes' }); location.reload(); });
  const ch = $('agChat'); ch.scrollTop = ch.scrollHeight;
})();
</script>
<?php page_end();
