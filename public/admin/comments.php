<?php
// 💬 YouTube comments (through Zernio): the agent's AI writes a reply for each new comment — you send it (or it sends by itself in auto mode).
require __DIR__ . '/../_boot.php';
$admin = require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    header('Content-Type: application/json; charset=utf-8');
    $json = function (array $a) { echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; };
    $do = (string) ($_POST['do'] ?? '');
    if ($do === 'cfg') { zc_cfg_save(['on' => !empty($_POST['on']), 'mode' => (string) ($_POST['mode'] ?? 'review'), 'per_day' => (int) ($_POST['per_day'] ?? 50), 'skip' => (array) json_decode((string) ($_POST['skip'] ?? '[]'), true)]); $json(['ok' => true, 'cfg' => zc_cfg()]); }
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

$c = zc_cfg(); $l = array_reverse(zc_items()); $chans = zn_chans(); $ready = zn_key() !== '' && $chans;
$err = (string) (setting_get('zc_err') ?? ''); $last = (int) (setting_get('zc_last') ?? 0);
$tabs = ['wait' => ['✍️ To check', ['draft', 'new']], 'ask' => ['✋ For you', ['ask']], 'sent' => ['✅ Answered', ['sent']], 'skip' => ['🚫 Skipped', ['skip', 'done']]];
$cnt = []; foreach ($tabs as $t => $d) $cnt[$t] = count(array_filter($l, fn ($x) => in_array($x['st'], $d[1], true)));
page_start('Comments', 'comments', $admin);
?>
<div class="page-head"><div>
  <h1>💬 Comments <span class="muted" style="font-size:15px">→ YouTube (through Zernio)</span></h1>
  <p class="muted">Every 30 minutes the new comments of your channels come in, and your agent's AI writes a reply for each one. Spam and rude comments are never answered; personal or business questions are left for you.</p>
</div></div>

<?php if (!$ready): ?><section class="card"><p>⚠️ First connect Zernio on <a href="bpost.php">📤 Auto Upload → 1b · Zernio</a> (key + YouTube channels).</p></section><?php endif; ?>

<section class="card zc-top">
  <label class="bp-switch"><input type="checkbox" id="zcOn" <?= $c['on'] ? 'checked' : '' ?>> <span></span> <b id="zcOnTxt"><?= $c['on'] ? '🟢 Comments ON' : '⚪ Comments OFF' ?></b></label>
  <div class="zc-modes">
    <label><input type="radio" name="zcMode" value="review" <?= $c['mode'] === 'review' ? 'checked' : '' ?>> 👀 I check each reply first</label>
    <label><input type="radio" name="zcMode" value="auto" <?= $c['mode'] === 'auto' ? 'checked' : '' ?>> 🤖 Send by itself</label>
  </div>
  <label class="zc-pd">Max replies a day <input type="number" id="zcPd" min="1" max="300" value="<?= (int) $c['per_day'] ?>"></label>
  <div class="muted small">Today: <b><?= zc_sent_today(zc_items()) ?></b> sent · last check: <b><?= $last ? date('d M g:i A', $last) : 'never' ?></b> · <button class="btn btn-ghost btn-sm" id="zcCheck" type="button">🔄 Check now</button></div>
  <?php if ($chans): ?><div class="zc-chans"><?php foreach ($chans as $ch): ?><label><input type="checkbox" class="zcCh" value="<?= e($ch['id']) ?>" <?= in_array($ch['id'], $c['skip'], true) ? '' : 'checked' ?>> ▶️ <?= e($ch['name']) ?></label><?php endforeach; ?></div><?php endif; ?>
  <?php if ($err): ?><div class="zc-err">⚠️ <?= e($err) ?></div><?php endif; ?>
  <div class="muted small">The replies are written by the AI of <a href="agent.php">🤖 My AI Agent</a> (Claude → the cheap Haiku model) and count in its daily cost limit.</div>
</section>

<section class="card">
  <div class="zc-tabs"><?php foreach ($tabs as $t => $d): ?><button type="button" data-tab="<?= $t ?>" class="<?= $t === 'wait' ? 'on' : '' ?>"><?= $d[0] ?> <b><?= $cnt[$t] ?></b></button><?php endforeach; ?></div>
  <?php foreach ($tabs as $t => $d): ?><div class="zc-list" data-list="<?= $t ?>" <?= $t === 'wait' ? '' : 'hidden' ?>>
    <?php $rows = array_filter($l, fn ($x) => in_array($x['st'], $d[1], true)); if (!$rows): ?><p class="muted small">Nothing here.</p><?php endif;
    foreach (array_slice($rows, 0, 80) as $x): ?>
    <div class="zc-it" data-id="<?= e($x['id']) ?>">
      <div class="muted small">▶️ <b><?= e($x['chan']) ?></b> · <?= e(mb_substr(zc_plain($x['video']), 0, 70)) ?> · <?= date('d M g:i A', $x['at']) ?><?= $x['url'] ? ' · <a href="' . e($x['url']) . '" target="_blank" rel="noopener">open ↗</a>' : '' ?></div>
      <div class="zc-c"><b><?= e($x['who']) ?>:</b> <?= nl2br(e(zc_plain($x['text']))) ?></div>
      <?php if ($x['st'] === 'new'): ?><div class="muted small">✍️ the reply is being written…</div>
      <?php elseif ($x['st'] === 'sent'): ?><div class="zc-r">↩️ <?= e($x['reply']) ?> <span class="muted small">· <?= date('d M g:i A', (int) ($x['sent_at'] ?? 0)) ?></span></div>
      <?php elseif (in_array($x['st'], ['draft', 'ask'], true)): ?>
        <?php if ($x['st'] === 'ask'): ?><div class="muted small">✋ <?= e($x['why'] ?: 'better you answer this one') ?></div><?php endif; ?>
        <textarea class="zc-tx" rows="2" placeholder="Write your reply…"><?= e($x['reply']) ?></textarea>
        <div class="zc-acts"><button class="btn btn-green btn-sm" data-a="send" type="button">✅ Send</button><button class="btn btn-ghost btn-sm" data-a="redo" type="button">✨ New reply</button><button class="btn btn-ghost btn-sm" data-a="skip" type="button">❌ Skip</button></div>
      <?php else: ?><div class="muted small">🚫 <?= e($x['why'] ?: 'skipped') ?></div><?php endif; ?>
      <?php if (!empty($x['err'])): ?><div class="zc-err">⚠️ <?= e($x['err']) ?></div><?php endif; ?>
    </div>
    <?php endforeach; ?>
  </div><?php endforeach; ?>
</section>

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
.zc-tx{width:100%;background:#0f1530;color:#fff;border:1px solid #33406a;border-radius:8px;padding:7px;font:inherit}
.zc-acts{display:flex;gap:6px;flex-wrap:wrap}.zc-err{color:#f87171;font-weight:700;font-size:13px}
</style>
<script>
(() => {
  const csrf = <?= json_encode(csrf_token()) ?>, $ = (id) => document.getElementById(id);
  const post = async (d) => { const f = new FormData(); f.append('csrf', csrf); Object.entries(d).forEach(([k, v]) => f.append(k, v));
    const r = await fetch('comments.php', { method: 'POST', body: f, credentials: 'same-origin' }); return r.json().catch(() => ({ error: 'The website did not answer (' + r.status + ')' })); };
  const save = async () => {
    const j = await post({ do: 'cfg', on: $('zcOn').checked ? 1 : '', mode: document.querySelector('[name=zcMode]:checked').value, per_day: $('zcPd').value,
      skip: JSON.stringify([...document.querySelectorAll('.zcCh')].filter((c) => !c.checked).map((c) => c.value)) });
    if (j.error) return alert(j.error); $('zcOnTxt').textContent = $('zcOn').checked ? '🟢 Comments ON' : '⚪ Comments OFF';
  };
  document.querySelectorAll('#zcOn,[name=zcMode],#zcPd,.zcCh').forEach((el) => el.addEventListener('change', () => {
    if (el.value === 'auto' && el.checked && !confirm('The replies will go to YouTube without you checking them. OK?')) { document.querySelector('[name=zcMode][value=review]').checked = true; return; }
    save();
  }));
  $('zcCheck').addEventListener('click', async () => { $('zcCheck').disabled = true; $('zcCheck').textContent = '⏳ Checking…'; const j = await post({ do: 'check' }); if (j.error) alert(j.error); location.reload(); });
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
