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
    elseif ($do === 'chatpoll') { $out = ['busy' => (int) (setting_get('ag_busy') ?? 0) > time() - 300, 'error' => (string) (setting_get('ag_chat_err') ?? '') ?: null]; if (!$out['error']) unset($out['error']); }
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
$tools = ['uploads_overview' => 'Auto Upload', 'growth_report' => 'Growth Brain', 'post_numbers' => 'post numbers', 'youtube_comments' => 'YouTube comments', 'remember' => 'its notes'];
page_start('My AI Agent', 'agent', $admin);
?>
<div class="page-head"><div>
  <h1>🤖 My AI Agent</h1>
  <p class="muted">Your own AI that watches Auto Upload, Buffer, Growth Brain and comments — and acts. It can never see keys or passwords and cannot change code.</p>
</div></div>

<section class="card ag-top">
  <?php $pause = (int) (setting_get('ag_pause_until') ?? 0); ?>
  <b><?= $active && $pause > time() ? '😴 Resting until ' . date('H:i', $pause) . ' (free daily limit used up)' : '' ?><?= $active && $pause <= time() ? '🟢 Watching' : '' ?><?= !$active ? '' : '' ?><?= $active ? '' : ($c['mode'] === 'off' ? '⚪ Off' : (ag_key($c['provider']) === '' ? '⚠️ No API key' : '⏹ Stopped (time is over)')) ?></b>
  <span class="muted small"><?= $active ? 'next check ≈ ' . date('d M H:i', $next) . ' · ' : '' ?>last: <?= $last ? date('d M H:i', $last) : 'never' ?> · today $<?= number_format((float) $u['usd'], 3) ?> of $<?= number_format((float) $c['daily'], 2) ?> · <?= (int) $u['runs'] ?> checks</span>
  <button class="btn btn-blue btn-sm" id="agRun" type="button">▶ Check now</button>
</section>

<?php if ($cards): ?>
<section class="card ag-cards"><h2>✋ Waiting for your “Yes”</h2>
  <?php foreach ($cards as $id => $k): ?><div class="ag-card"><div><b><?= e($k['t']) ?></b><?= $k['why'] ? '<div class="muted small">' . e($k['why']) . '</div>' : '' ?></div>
    <span><button class="btn btn-green btn-sm" data-card="<?= e($id) ?>" data-yes="1" type="button">✓ Yes</button> <button class="btn btn-ghost btn-sm" data-card="<?= e($id) ?>" data-yes="0" type="button">✗ No</button></span></div><?php endforeach; ?>
</section>
<?php endif; ?>

<div class="ag-grid">
<section class="card">
  <h2>💬 Talk to your agent</h2>
  <div class="ag-chat" id="agChat">
    <?php if (!$chat): ?><p class="muted small">Ask anything, for example: “আজ কোন ভিডিও ভালো চলছে?”, “পরের ভিডিওর টাইটেল ঠিক করো”, “কাল কখন পোস্ট করা ভালো?”</p><?php endif;
    foreach ($chat as $m) {
        if ($m['role'] === 'user') { if (is_string($m['content'])) echo '<div class="me">' . nl2br(e($m['content'])) . '</div>'; continue; }
        foreach ($m['content'] as $b) {
            if ($b['type'] === 'text' && trim($b['text']) !== '') echo '<div class="ai">' . nl2br(e($b['text'])) . '</div>';
            if ($b['type'] === 'tool_use') echo isset(AG_ACTIONS[$b['name']]) ? '<div class="act">⚙️ ' . e(ag_action_text($b['name'], (array) ($b['input'] ?? []))) . '</div>' : '<div class="look">🔎 looked at ' . e($tools[$b['name']] ?? $b['name']) . '</div>';
        }
    } ?>
  </div>
  <div class="ag-in"><textarea id="agText" rows="2" placeholder="এজেন্টকে লেখো…"></textarea><button class="btn btn-blue" id="agSend" type="button">Send</button></div>
  <button class="btn btn-ghost btn-sm" id="agNew" type="button">＋ New chat</button>
</section>

<section class="card">
  <h2>📜 What the agent did</h2>
  <div class="ag-log">
    <?php $ic = ['check' => '🔎', 'did' => '✅', 'fail' => '⚠️', 'ask' => '✋', 'no' => '✗', 'error' => '❌'];
    foreach (array_slice($log, 0, 60) as $x): ?><div class="ag-l <?= e($x['k']) ?>"><span class="muted small"><?= date('d M H:i', $x['ts']) ?></span> <?= $ic[$x['k']] ?? '•' ?> <?= nl2br(e($x['t'])) ?><?= !empty($x['why']) ? '<div class="muted small">' . e($x['why']) . '</div>' : '' ?></div><?php endforeach;
    if (!$log): ?><p class="muted small">Nothing yet.</p><?php endif; ?>
  </div>
  <?php if ($notes): ?><details><summary class="muted small">🧠 Agent's notes (<?= count($notes) ?>)</summary><ul class="small"><?php foreach (array_reverse($notes) as $n) echo '<li>' . e($n) . '</li>'; ?></ul><button class="btn btn-ghost btn-sm" id="agForget" type="button">Forget notes</button></details><?php endif; ?>
</section>
</div>

<section class="card">
  <h2>⚙️ Settings</h2>
  <div class="ag-set">
    <label class="field"><span>AI company</span><select id="sProv"><?php foreach (AG_PROVIDERS as $k => $p): ?><option value="<?= $k ?>" <?= $c['provider'] === $k ? 'selected' : '' ?>><?= e($p['label']) ?><?= ag_key($k) !== '' ? ' — key ✓' : '' ?></option><?php endforeach; ?></select></label>
    <label class="field"><span>Model</span><select id="sModel"></select></label>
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
  <label class="check ag-full" style="border-color:#22c55e"><input type="checkbox" id="sWriter" <?= $c['writer'] ? 'checked' : '' ?>> <span><b>✍️ The agent writes every title itself</b> — word by word, after studying which of your titles went viral. No generator. About 2 days before a video's time it writes its title, description and hashtags (if it has not done it 25 hours before, Auto Upload writes one so nothing is late).</span></label>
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

<style>
.ag-top{display:flex;gap:10px;align-items:center;flex-wrap:wrap;justify-content:space-between}
.ag-cards{border:2px solid #f59e0b}.ag-card{display:flex;justify-content:space-between;gap:10px;align-items:center;padding:8px 0;border-bottom:1px solid rgba(255,255,255,.08);flex-wrap:wrap}
.ag-grid{display:grid;grid-template-columns:1fr 1fr;gap:14px}@media(max-width:860px){.ag-grid{grid-template-columns:1fr}}
.ag-chat{max-height:460px;overflow:auto;display:flex;flex-direction:column;gap:8px;padding:4px 0}
.ag-chat .me{align-self:flex-end;background:#2563eb;padding:8px 12px;border-radius:12px 12px 2px 12px;max-width:85%}
.ag-chat .ai{background:rgba(255,255,255,.06);padding:8px 12px;border-radius:12px 12px 12px 2px;max-width:92%;line-height:1.6}
.ag-chat .look,.ag-chat .act{font-size:12px;opacity:.7}.ag-chat .act{color:#fbbf24;opacity:1}
.ag-in{display:flex;gap:8px;margin:8px 0}.ag-in textarea{flex:1;background:#0f1530;color:#fff;border:1px solid #33406a;border-radius:10px;padding:8px;font:inherit}
.ag-log{max-height:460px;overflow:auto}.ag-l{padding:7px 0;border-bottom:1px solid rgba(255,255,255,.06);font-size:13px;line-height:1.55}.ag-l.check{background:rgba(37,99,235,.06)}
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
  const wait = async () => {   // the agent thinks in the background — ask every 3 s if it is done
    for (let i = 0; i < 100; i++) { await new Promise((z) => setTimeout(z, 3000)); const j = await post({ do: 'chatpoll' }); if (!j.busy) { if (j.error) alert(j.error); location.reload(); return; } }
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
