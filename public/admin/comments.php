<?php
// 💬 Comments (YouTube through Zernio, Facebook + Instagram through Rizamo): the agent's AI writes a reply for each new comment — you send it (or it sends by itself in auto mode).
require __DIR__ . '/../_boot.php';
$admin = require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    header('Content-Type: application/json; charset=utf-8');
    $json = function (array $a) { echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; };
    $do = (string) ($_POST['do'] ?? '');
    if ($do === 'cfg') { zc_cfg_save(['on' => !empty($_POST['on']), 'mode' => (string) ($_POST['mode'] ?? 'review'), 'per_day' => (int) ($_POST['per_day'] ?? 50), 'skip' => (array) json_decode((string) ($_POST['skip'] ?? '[]'), true)]); $json(['ok' => true, 'cfg' => zc_cfg()]); }
    if ($do === 'ai') { zc_ai_save($_POST); $json(['ok' => true]); }
    if ($do === 'ai_test') {   // 🧪 one AI only, a tiny question
        $p = (string) ($_POST['p'] ?? ''); if (!isset(ZC_AI[$p])) $json(['error' => 'unknown']);
        $r = zc_ai_call($p, 'Reply with one short friendly sentence.', 'Say hello to a football fan in 6 words.', 200);
        if (isset($r['text'])) { zc_ai_rest($p, 0, ''); $json(['ok' => true, 'msg' => '✅ কাজ করছে: ' . mb_substr(trim($r['text']), 0, 80)]); }
        $json(['error' => $r['error']]);
    }
    if ($do === 'check') { @set_time_limit(120); $log = zc_tick(true); $json(['ok' => true, 'log' => $log]); }
    if (in_array($do, ['send', 'skip', 'redo'], true)) {
        $l = zc_items(); $id = (string) ($_POST['id'] ?? ''); $k = null;
        foreach ($l as $i => $x) if ($x['id'] === $id) $k = $i;
        if ($k === null) $json(['error' => 'Unknown comment']);
        if ($do === 'skip') $l[$k]['st'] = 'skip';
        if ($do === 'redo') { $l[$k]['st'] = 'new'; $l[$k]['reply'] = ''; }
        if ($do === 'send') {
            $r = mb_substr(trim((string) ($_POST['reply'] ?? '')), 0, 500);
            if ($r === '') $json(['error' => 'Write the reply first.']);
            if ($l[$k]['st'] === 'sent') $json(['error' => 'Already answered.']);
            $c = zc_cfg(); if (zc_sent_today($l) >= $c['per_day']) $json(['error' => 'Today\'s limit (' . $c['per_day'] . ' replies) is reached — raise it above or send tomorrow.']);
            $l[$k]['reply'] = $r; $e = zc_send($l[$k]);
            zc_save($l);
            if ($e !== null) $json(['error' => $e]);
            $json(['ok' => true]);
        }
        zc_save($l);
        if ($do === 'redo') { @set_time_limit(90); zc_write(); }
        $json(['ok' => true]);
    }
    $json(['error' => 'unknown']);
}

$c = zc_cfg(); $l = array_reverse(zc_items()); $chans = zc_chans(); $chIdx = array_flip(array_column($chans, 'name')); $chIcon = array_column($chans, 'icon', 'name'); $ready = (bool) $chans;
$err = (string) (setting_get('zc_err') ?? ''); $last = (int) (setting_get('zc_last') ?? 0);
$tabs = ['wait' => ['✍️ দেখার বাকি', ['draft', 'new']], 'ask' => ['✋ তোমার জন্য', ['ask']], 'sent' => ['✅ রিপ্লাই গেছে', ['sent']], 'skip' => ['🚫 বাদ', ['skip', 'done']]];
$cnt = []; foreach ($tabs as $t => $d) $cnt[$t] = count(array_filter($l, fn ($x) => in_array($x['st'], $d[1], true)));
page_start('Comments', 'comments', $admin);
?>
<link rel="stylesheet" href="/assets/digital.css?v=1">
<div class="page-head"><div>
  <h1>💬 কমেন্ট</h1>
  <p class="muted">প্রতি ৩০ মিনিটে তোমার চ্যানেলগুলোর নতুন কমেন্ট আসে, আর এজেন্ট প্রতিটার রিপ্লাই লিখে রাখে। স্প্যাম বা গালিতে কখনো রিপ্লাই হয় না; ব্যবসা বা ব্যক্তিগত প্রশ্ন তোমার জন্য রাখা থাকে।</p>
</div></div>

<?php if (!$ready): ?><section class="card"><p>⚠️ আগে <a href="bpost.php">📤 অটো আপলোড → সেটিং</a>-এ Zernio (YouTube) বা Rizamo (Facebook + Instagram) key দাও।</p></section><?php endif; ?>
<?php $all = zc_items(); $today = date('Y-m-d'); $newToday = count(array_filter($all, fn ($x) => date('Y-m-d', $x['at']) === $today)); $sentT = zc_sent_today($all); $pctS = min(100, round($sentT / max(1, $c['per_day']) * 100)); ?>
<section class="card dg-strip">
  <div class="dg-st"><label class="bp-switch"><input type="checkbox" id="zcOn" <?= $c['on'] ? 'checked' : '' ?>> <span></span></label>
    <div><b id="zcOnTxt"><?= $c['on'] ? 'চালু' : 'বন্ধ' ?></b> · <b><?= $c['mode'] === 'auto' ? '🤖 নিজে পাঠায়' : '👀 তুমি দেখে পাঠাবে' ?></b><div class="dg-muted">শেষ চেক: <?= $last ? date('g:i A', $last) : 'কখনো না' ?> · রিপ্লাই লেখে <a href="agent.php">🤖 এজেন্টের</a> AI (খরচ এজেন্টের দৈনিক সীমার ভেতরে)</div></div></div>
  <button class="btn btn-ghost btn-sm" id="zcCheck" type="button">🔄 এখন চেক</button>
</section>
<?php if ($err): ?><div class="card" style="border-color:#f87171"><span class="zc-err">⚠️ <?= e($err) ?></span></div><?php endif; ?>
<div class="dg-kpis">
  <div class="dg-kpi"><small>🆕 আজ নতুন কমেন্ট</small><b><?= $newToday ?></b><span class="dg-muted">সব চ্যানেল মিলিয়ে</span></div>
  <div class="dg-kpi"><small>↩️ আজ রিপ্লাই গেছে</small><b><?= $sentT ?> / <span id="zcPdTop"><?= (int) $c['per_day'] ?></span></b><div class="dg-bar"><i class="<?= $pctS >= 100 ? 'warn' : '' ?>" style="width:<?= max(2, $pctS) ?>%"></i></div></div>
  <div class="dg-kpi"><small>✍️ দেখার বাকি</small><b><?= $cnt['wait'] ?></b><span class="dg-muted">রিপ্লাই তৈরি, তোমার ✅ লাগবে</span></div>
  <div class="dg-kpi"><small>✋ তোমার জন্য</small><b><?= $cnt['ask'] ?></b><span class="dg-muted">এগুলো তুমি নিজে উত্তর দিও</span></div>
</div>

<section class="card">
  <?php if (count($chans) > 1): ?><div class="dg-pills" id="zcChF" style="margin-bottom:8px"><button type="button" class="on" data-ch="">সব চ্যানেল</button><?php foreach ($chans as $i => $ch): ?><button type="button" data-ch="<?= e($ch['name']) ?>">▶️ <?= e($ch['name']) ?></button><?php endforeach; ?></div><?php endif; ?>
  <div class="zc-tabs"><?php foreach ($tabs as $t => $d): ?><button type="button" data-tab="<?= $t ?>" class="<?= $t === 'wait' ? 'on' : '' ?>"><?= $d[0] ?> <b><?= $cnt[$t] ?></b></button><?php endforeach; ?></div>
  <?php foreach ($tabs as $t => $d): ?><div class="zc-list" data-list="<?= $t ?>" <?= $t === 'wait' ? '' : 'hidden' ?>>
    <?php $rows = array_filter($l, fn ($x) => in_array($x['st'], $d[1], true)); if (!$rows): ?><p class="muted small">এখানে কিছু নেই।</p><?php endif;
    foreach (array_slice($rows, 0, 80) as $x): ?>
    <div class="zc-it" data-id="<?= e($x['id']) ?>" data-chan="<?= e($x['chan']) ?>">
      <div class="muted small"><span class="dg-chip <?= ($chIdx[$x['chan']] ?? 0) % 2 ? 'dg-c2' : 'dg-c1' ?>"><?= $chIcon[$x['chan']] ?? '▶️' ?> <?= e($x['chan']) ?></span> <?= e(mb_substr(zc_plain($x['video']), 0, 70)) ?> · <?= date('d M g:i A', $x['at']) ?><?= $x['url'] ? ' · <a href="' . e($x['url']) . '" target="_blank" rel="noopener">open ↗</a>' : '' ?></div>
      <div class="dg-bub"><b><?= e($x['who']) ?>:</b> <?= nl2br(e(zc_plain($x['text']))) ?></div>
      <?php if ($x['st'] === 'new'): ?><div class="muted small">✍️ রিপ্লাই লেখা হচ্ছে…</div>
      <?php elseif ($x['st'] === 'sent'): ?><div class="dg-bub rep">↩️ <?= e($x['reply']) ?> <span class="muted small">· <?= date('d M g:i A', (int) ($x['sent_at'] ?? 0)) ?></span></div>
      <?php elseif (in_array($x['st'], ['draft', 'ask'], true)): ?>
        <?php if ($x['st'] === 'ask'): ?><div class="muted small">✋ <?= e($x['why'] ?: 'better you answer this one') ?></div><?php endif; ?>
        <?php if ($x['st'] === 'draft' && !empty($x['auto']) && empty($x['err'])): ?><div class="muted small">⏳ একটু পরে নিজে যাবে (একটা একটা করে, ১ মিনিটের মতো ফাঁকে)</div><?php endif; ?>
        <textarea class="zc-tx dg-bub rep" rows="2" placeholder="রিপ্লাই লেখো…"><?= e($x['reply']) ?></textarea>
        <div class="zc-acts"><button class="btn btn-green btn-sm" data-a="send" type="button">✅ পাঠাও</button><button class="btn btn-ghost btn-sm" data-a="redo" type="button">✨ নতুন রিপ্লাই</button><button class="btn btn-ghost btn-sm" data-a="skip" type="button">❌ বাদ</button></div>
      <?php else: ?><div class="muted small">🚫 <?= e($x['why'] ?: 'skipped') ?></div><?php endif; ?>
      <?php if (!empty($x['err'])): ?><div class="zc-err">⚠️ <?= e($x['err']) ?></div><?php endif; ?>
    </div>
    <?php endforeach; ?>
  </div><?php endforeach; ?>
</section>


<?php $AIC = zc_ai_cfg(); $AIS = zc_ai_state(); ?>
<details class="dg-fold" open><summary>🤖 কমেন্টের AI — আগে ফ্রি, তারপর টাকার</summary><div class="dg-in"><section class="card zc-top" id="zcAi">
  <div class="dg-muted">উপর থেকে নিচে চেষ্টা করে: <b>Gemini → Groq → OpenRouter → NVIDIA (সব ফ্রি) → ChatGPT nano (টাকা) → Claude</b>। ফ্রিটার আজকের সীমা শেষ হলে সেটা পরের দিন পর্যন্ত বিশ্রাম নেয়, পরেরটা লেখে। key এখানেই রাখো — চ্যাটে কখনো দিও না।</div>
  <?php foreach (ZC_AI as $p => $P): $st = $AIS[$p] ?? []; $hasKey = zc_ai_key($p) !== ''; $rest = (int) ($st['rest'] ?? 0); $okT = ($st['day'] ?? '') === date('Y-m-d') ? (int) ($st['ok'] ?? 0) : 0; ?>
  <div class="zc-ai" data-p="<?= e($p) ?>">
    <div class="zc-ai-h"><label><input type="checkbox" class="aiOn" <?= !empty($AIC['on'][$p]) ? 'checked' : '' ?>> <b><?= e($P['label']) ?></b></label>
      <span class="dg-muted"><?= $hasKey ? '🔑 key আছে' : '⚪ key নেই' ?> · আজ ~<?= $okT * 10 ?>টা রিপ্লাই লিখেছে<?= !$P['free'] && $okT ? ' · $' . number_format((float) ($st['usd'] ?? 0), 4) : '' ?></span></div>
    <?php if ($rest > time()): ?><div class="zc-ai-w">⏸ বিশ্রামে — <?= e(date('d M g:i A', $rest)) ?> পর্যন্ত<?= ($st['err'] ?? '') !== '' ? ' · ' . e(mb_substr($st['err'], 0, 120)) : '' ?></div><?php elseif (($st['err'] ?? '') !== ''): ?><div class="zc-ai-w">⚠️ শেষবার: <?= e(mb_substr($st['err'], 0, 140)) ?></div><?php endif; ?>
    <div class="zc-ai-r"><?php if (!empty($P['keyof'])): ?><span class="dg-muted" style="flex:1">🔑 OpenRouter-এর key-ই কাজ করবে — শুধু OpenRouter-এ কিছু ক্রেডিট থাকতে হবে</span><?php else: ?><input type="password" class="aiKey" placeholder="<?= $hasKey ? 'নতুন key দিলে বদলাবে' : 'API key এখানে পেস্ট করো' ?>" autocomplete="off"><?php endif; ?>
      <input type="text" class="aiModel" value="<?= e($AIC['models'][$p]) ?>" title="মডেলের নাম" style="max-width:190px"></div>
    <div class="zc-ai-r"><a href="<?= e($P['get']) ?>" target="_blank" rel="noopener" class="dg-muted">🔗 key কোথায় পাবে ↗</a><?= in_array($p, ['openai', 'openrouter'], true) ? '<span class="dg-muted">(খালি রাখলে My AI Agent-এর key)</span>' : '' ?>
      <button type="button" class="btn aiTest">🧪 পরীক্ষা</button><?php if ((string) (setting_get('zc_key_' . $p) ?? '') !== ''): ?><button type="button" class="btn aiDel" style="color:#f87171">key মুছো</button><?php endif; ?><span class="aiMsg dg-muted"></span></div>
  </div>
  <?php endforeach; ?>
  <label><input type="checkbox" id="aiClaude" <?= $AIC['claude_last'] ? 'checked' : '' ?>> সবগুলো না পারলে শেষে <b>Claude</b> (এজেন্টের AI) লিখবে</label>
  <div><button type="button" class="btn btn-green" id="aiSave">💾 সেভ</button> <span id="aiSaved" class="dg-muted"></span></div>
</section></div></details>
<style>.zc-ai{border:1px solid #2a3a6a;border-radius:12px;padding:10px;display:flex;flex-direction:column;gap:6px}.zc-ai-h{display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap;align-items:center}
.zc-ai-r{display:flex;gap:8px;flex-wrap:wrap;align-items:center}.zc-ai-r input{flex:1;min-width:150px}.zc-ai-w{font-size:13px;color:#fbbf24}</style>
<details class="dg-fold"><summary>⚙️ সেটিং — মোড, দিনে কয়টা, চ্যানেল</summary><div class="dg-in"><section class="card zc-top">
  <div class="zc-modes">
    <label><input type="radio" name="zcMode" value="review" <?= $c['mode'] === 'review' ? 'checked' : '' ?>> 👀 আমি দেখে পাঠাব</label>
    <label><input type="radio" name="zcMode" value="auto" <?= $c['mode'] === 'auto' ? 'checked' : '' ?>> 🤖 নিজে পাঠাবে</label>
  </div>
  <label class="zc-pd">দিনে সর্বোচ্চ রিপ্লাই (২০০০ = সব) <input type="number" id="zcPd" min="1" max="2000" inputmode="numeric" value="<?= (int) $c['per_day'] ?>"> <button class="btn btn-green btn-sm" id="zcPdSave" type="button">💾 সেভ</button> <span id="zcPdOk" class="muted small"></span></label>
  <?php if ($chans): $CS = zc_chan_st(); $today = date('Y-m-d'); ?><div class="zc-chans"><?php foreach ($chans as $ch): $id = $ch['id']; $st = $CS[$id] ?? null; $off = in_array($id, $c['skip'], true);
      $nSent = count(array_filter($l, fn ($x) => ($x['acct'] ?? '') === $id && $x['st'] === 'sent' && date('Y-m-d', (int) ($x['sent_at'] ?? 0)) === $today));
      $nWait = count(array_filter($l, fn ($x) => ($x['acct'] ?? '') === $id && in_array($x['st'], ['new', 'draft'], true))); ?>
    <label style="display:flex;flex-direction:column;align-items:flex-start;gap:2px"><span><input type="checkbox" class="zcCh" value="<?= e($id) ?>" <?= $off ? '' : 'checked' ?>> <?= $ch['icon'] ?> <b><?= e($ch['name']) ?></b></span>
      <small class="dg-muted"><?= $off ? '⛔ বন্ধ — টিক দিলে এই চ্যানেলেও রিপ্লাই যাবে' : 'আজ রিপ্লাই ' . $nSent . 'টা · অপেক্ষায় ' . $nWait . 'টা' . ($st ? ' · শেষ চেক ' . e(date('g:i A', (int) $st['at'])) . ' (' . (int) ($st['videos'] ?? 0) . 'টা ভিডিও, নতুন কমেন্ট ' . (int) $st['found'] . 'টা)' : ' · এখনো চেক হয়নি') ?></small>
      <?php if ($st && ($st['err'] ?? '') !== ''): ?><small style="color:#f87171">⚠️ <?= e($st['err']) ?></small><?php endif; ?></label><?php endforeach; ?></div><?php endif; ?>
  <div class="dg-muted">শুধু গত ৩ দিনের কমেন্টে রিপ্লাই হয়। একই কমেন্টে কখনো দুইবার না।</div>
</section></div></details>

<style>
.zc-top{display:flex;flex-direction:column;gap:10px}
.bp-switch{display:flex;align-items:center;gap:10px;cursor:pointer;font-size:17px}
.bp-switch input{display:none}.bp-switch span{width:52px;height:28px;border-radius:20px;background:#33406a;position:relative;transition:.2s}
.bp-switch span:after{content:'';position:absolute;left:3px;top:3px;width:22px;height:22px;border-radius:50%;background:#fff;transition:.2s}
.bp-switch input:checked+span{background:#22c55e}.bp-switch input:checked+span:after{left:27px}
.zc-modes,.zc-chans{display:flex;gap:14px;flex-wrap:wrap}.zc-pd input{width:90px;margin-left:6px}
.zc-tabs{display:flex;gap:6px;flex-wrap:wrap;margin-bottom:10px}.zc-tabs button{padding:7px 12px;border-radius:10px;border:1px solid #2a3a6a;background:transparent;color:inherit;font-weight:700;cursor:pointer}
.zc-tabs button.on{background:#1d4ed8;border-color:#1d4ed8}
.zc-list{display:flex;flex-direction:column;gap:10px}
.zc-it{padding:10px;border:1px solid #2a3a6a;border-radius:12px;display:flex;flex-direction:column;gap:6px}
.zc-c{font-size:15px}.zc-r{color:#86efac}
.zc-tx{width:100%;max-width:100%;color:#fff;font:inherit;resize:vertical}
.zc-acts{display:flex;gap:6px;flex-wrap:wrap}.zc-err{color:#f87171;font-weight:700;font-size:13px}
</style>
<script>
(() => {
  const csrf = <?= json_encode(csrf_token()) ?>, $ = (id) => document.getElementById(id);
  const post = async (d) => { const f = new FormData(); f.append('csrf', csrf); Object.entries(d).forEach(([k, v]) => f.append(k, v));

    const r = await fetch('comments.php', { method: 'POST', body: f, credentials: 'same-origin' }); return r.json().catch(() => ({ error: 'The website did not answer (' + r.status + ')' })); };
  // 🤖 the comment AIs: save keys / order, test one
  const aiRow = (el) => el.closest('.zc-ai');
  document.getElementById('aiSave')?.addEventListener('click', async () => {
    const d = { do: 'ai', claude_last: document.getElementById('aiClaude').checked ? 1 : 0 };
    document.querySelectorAll('.zc-ai').forEach((r) => { const p = r.dataset.p; d['on_' + p] = r.querySelector('.aiOn').checked ? 1 : 0; d['model_' + p] = r.querySelector('.aiModel').value; const k = (r.querySelector('.aiKey')?.value || '').trim(); if (k) d['key_' + p] = k; });
    const j = await post(d); document.getElementById('aiSaved').textContent = j.ok ? '✅ সেভ হয়েছে' : '⚠️ ' + (j.error || 'সমস্যা'); if (j.ok) setTimeout(() => location.reload(), 700);
  });
  document.querySelectorAll('.aiTest').forEach((b) => b.addEventListener('click', async () => {
    const r = aiRow(b), m = r.querySelector('.aiMsg'), k = (r.querySelector('.aiKey')?.value || '').trim();
    m.textContent = '⏳ …';
    if (k) await post({ do: 'ai', ['key_' + r.dataset.p]: k, ['model_' + r.dataset.p]: r.querySelector('.aiModel').value });   // a new key is saved first
    const j = await post({ do: 'ai_test', p: r.dataset.p }); m.textContent = j.ok ? j.msg : '⚠️ ' + (j.error || '?');
  }));
  document.querySelectorAll('.aiDel').forEach((b) => b.addEventListener('click', async () => { if (!confirm('এই key মুছে দেব?')) return; await post({ do: 'ai', ['del_' + aiRow(b).dataset.p]: 1 }); location.reload(); }));
  const save = async () => {
    const j = await post({ do: 'cfg', on: $('zcOn').checked ? 1 : '', mode: document.querySelector('[name=zcMode]:checked').value, per_day: $('zcPd').value,
      skip: JSON.stringify([...document.querySelectorAll('.zcCh')].filter((c) => !c.checked).map((c) => c.value)) });
    if (j.error) return alert(j.error); $('zcOnTxt').textContent = $('zcOn').checked ? 'চালু' : 'বন্ধ';
    const n = Math.max(1, Math.min(300, parseInt($('zcPd').value, 10) || 50)); $('zcPd').value = n; $('zcPdTop').textContent = n;
    $('zcPdOk').textContent = '✓ সেভ হয়েছে — দিনে ' + n + 'টা'; setTimeout(() => { $('zcPdOk').textContent = ''; }, 4000);
  };
  $('zcPdSave').addEventListener('click', save);
  $('zcPd').addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); save(); } });
  document.querySelectorAll('#zcOn,[name=zcMode],#zcPd,.zcCh').forEach((el) => el.addEventListener('change', () => {
    if (el.value === 'auto' && el.checked && !confirm('The replies will go to YouTube / Facebook / Instagram without you checking them. OK?')) { document.querySelector('[name=zcMode][value=review]').checked = true; return; }
    save();
  }));
  if ($('zcChF')) $('zcChF').addEventListener('click', (e) => { const b = e.target.closest('button'); if (!b) return;
    $('zcChF').querySelectorAll('button').forEach((x) => x.classList.toggle('on', x === b));
    document.querySelectorAll('.zc-it').forEach((it) => { it.hidden = !!b.dataset.ch && it.dataset.chan !== b.dataset.ch; }); });
  $('zcCheck').addEventListener('click', async () => { $('zcCheck').disabled = true; $('zcCheck').textContent = '⏳ চেক হচ্ছে…'; const j = await post({ do: 'check' }); if (j.error) alert(j.error); location.reload(); });
  document.querySelectorAll('.zc-tabs button').forEach((b) => b.addEventListener('click', () => {
    document.querySelectorAll('.zc-tabs button').forEach((x) => x.classList.toggle('on', x === b));
    document.querySelectorAll('.zc-list').forEach((x) => { x.hidden = x.dataset.list !== b.dataset.tab; });
  }));
  document.addEventListener('click', async (e) => {
    const b = e.target.closest('.zc-acts button'); if (!b) return; const it = b.closest('.zc-it');
    b.disabled = true; const o = b.textContent; if (b.dataset.a === 'redo') b.textContent = '⏳…';
    const j = await post({ do: b.dataset.a, id: it.dataset.id, reply: it.querySelector('.zc-tx') ? it.querySelector('.zc-tx').value : '' });
    if (j.error) { alert(j.error); b.disabled = false; b.textContent = o; return; }
    if (b.dataset.a === 'redo') return location.reload();
    it.style.opacity = '.45'; it.querySelector('.zc-acts').innerHTML = b.dataset.a === 'send' ? '<b style="color:#86efac">✅ Sent</b>' : '<span class="muted small">❌ Skipped</span>';
  });
})();
</script>
<?php page_end();
