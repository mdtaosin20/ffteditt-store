<?php
// 💬 YouTube comments of the channels connected in Zernio (FF T EDITT, Nova Reel …) and 📘📸 Facebook / Instagram comments through Rizamo's inbox:
// every 30 minutes the new comments come in → the agent's AI writes a reply for each one →
//   "review" mode: they wait on the 💬 Comments page for ✅ / ✏️ / ❌
//   "auto" mode:   they are sent at once (up to the daily limit)
// Spam / rude comments are never answered; hard or personal questions are left for the owner.

const ZC_FRESH = 3 * 86400;   // only comments of the last 3 days get a reply (an answer weeks later looks like a bot)

/** YouTube text from Zernio can hold HTML (<br>, &amp;) → plain text */
function zc_plain(string $t): string { return trim(html_entity_decode(strip_tags(preg_replace('#<br\s*/?>#i', "\n", $t)), ENT_QUOTES | ENT_HTML5, 'UTF-8')); }

function zc_cfg(): array
{
    $c = json_decode((string) (setting_get('zc_cfg') ?? ''), true);
    $c = array_merge(['on' => false, 'mode' => 'review', 'per_day' => 50, 'skip' => []], is_array($c) ? $c : []);
    $c['mode'] = $c['mode'] === 'auto' ? 'auto' : 'review';
    $c['per_day'] = max(1, min(2000, (int) $c['per_day']));   // 2000 = every comment of the day
    $c['skip'] = array_values(array_filter(array_map('strval', (array) $c['skip'])));   // Zernio channels to leave alone
    return $c;
}
function zc_cfg_save(array $in): void
{
    $c = zc_cfg();
    if (array_key_exists('on', $in)) $c['on'] = !empty($in['on']);
    if (isset($in['mode'])) $c['mode'] = $in['mode'] === 'auto' ? 'auto' : 'review';
    if (isset($in['per_day'])) $c['per_day'] = (int) $in['per_day'];
    if (isset($in['skip'])) $c['skip'] = (array) $in['skip'];
    setting_set('zc_cfg', json_encode($c));
}

/** every channel whose comments get replies: [id, name, icon] — Zernio YouTube + Rizamo Facebook / Instagram ("rz-<account>") */
function zc_chans(): array
{
    $out = [];
    if (zn_key() !== '') foreach (zn_chans() as $ch) $out[] = ['id' => $ch['id'], 'name' => $ch['name'], 'icon' => '▶️'];
    foreach (rz_chans() as $ch) $out[] = ['id' => $ch['id'], 'name' => $ch['name'] . ($ch['service'] === 'facebook' ? ' · Facebook' : ' · Instagram'), 'icon' => $ch['service'] === 'facebook' ? '📘' : '📸'];
    return $out;
}

/** 📥 📘📸 open comment threads from Rizamo's inbox (Facebook + Instagram) → items with st "new". A new comment in a thread we
 *  answered opens it again, so the item id carries the time of its newest message (each new comment gets its own reply). */
function zc_pull_rz(array &$l, array &$known, array $skip, int $budget = 30): array
{
    $log = []; if (rz_key() === '' || !rz_chans()) return $log;
    $t0 = time(); $CS = zc_chan_st(); $acc = []; foreach (rz_accts() as $a) $acc[$a['id']] = $a;
    [$code, $j] = rz_api('GET', '/inbox/threads?status=open&kind=comment&limit=50');
    if ($code !== 200) {
        $e = $code === 403 ? 'the Rizamo key needs inbox:read + inbox:write — make a new key with them (Rizamo → Developers) and save it in Auto Upload → 1c' : rz_err($code, $j);
        foreach (rz_chans() as $ch) $CS[$ch['id']] = ['at' => time(), 'err' => mb_substr($e, 0, 200), 'found' => 0, 'videos' => 0];
        setting_set('zc_chan_st', json_encode($CS, JSON_UNESCAPED_UNICODE)); return ['⚠️ Rizamo comments: ' . $e];
    }
    $titles = []; foreach (bp_list() as $v) foreach ((array) ($v['posts'] ?? []) as $p) if (($p['via'] ?? '') === 'rizamo' && !empty($p['id'])) $titles[(string) $p['id']] = (string) $v['title'];
    $found = []; $seen = [];
    foreach ((array) ($j['items'] ?? []) as $th) {
        if (time() - $t0 > $budget) break;
        $net = (string) ($th['network'] ?? ''); if (!in_array($net, ['facebook', 'instagram'], true)) continue;
        $cid = 'rz-' . (string) ($th['accountId'] ?? ''); if (in_array($cid, $skip, true)) continue;
        $seen[$cid] = ($seen[$cid] ?? 0) + 1;
        $last = strtotime((string) ($th['lastMessageAt'] ?? '')) ?: time(); if ($last < time() - ZC_FRESH) continue;
        $tid = (string) ($th['id'] ?? ''); $iid = 'rz:' . $tid . '@' . $last;
        if ($tid === '' || isset($known[$iid])) continue;
        [$c2, $j2] = rz_api('GET', '/inbox/threads/' . rawurlencode($tid) . '?limit=6');
        if ($c2 !== 200) continue;
        $msgs = (array) ($j2['messages'] ?? $j2['items'] ?? $j2['thread']['messages'] ?? []);
        $m = end($msgs); if (!is_array($m) || ($m['direction'] ?? 'in') !== 'in') { $known[$iid] = 1; continue; }   // the newest is ours: already answered
        $text = trim((string) ($m['text'] ?? '')); if ($text === '') $text = trim((string) ($th['preview'] ?? '')); if ($text === '') continue;
        $a = $acc[(string) ($th['accountId'] ?? '')] ?? ['name' => ucfirst($net)];
        $l[] = ['id' => $iid, 'src' => 'rz', 'thread' => $tid, 'post' => (string) ($th['postId'] ?? ''), 'acct' => $cid, 'svc' => $net, 'chan' => $a['name'] . ($net === 'facebook' ? ' · Facebook' : ' · Instagram'),
                'video' => mb_substr($titles[(string) ($th['postId'] ?? '')] ?? '', 0, 160), 'url' => '', 'who' => mb_substr((string) ($m['author']['name'] ?? $m['author']['handle'] ?? 'someone'), 0, 60),
                'text' => mb_substr($text, 0, 1500), 'at' => strtotime((string) ($m['at'] ?? '')) ?: $last, 'st' => 'new', 'reply' => '', 'why' => ''];
        $known[$iid] = 1; $found[$cid] = ($found[$cid] ?? 0) + 1;
        $log[] = '💬 ' . ($net === 'facebook' ? '📘' : '📸') . ' ' . mb_substr($text, 0, 60);
    }
    foreach (rz_chans() as $ch) if (!in_array($ch['id'], $skip, true)) $CS[$ch['id']] = ['at' => time(), 'err' => '', 'found' => $found[$ch['id']] ?? 0, 'videos' => $seen[$ch['id']] ?? 0];
    setting_set('zc_chan_st', json_encode($CS, JSON_UNESCAPED_UNICODE));
    return $log;
}

function zc_items(): array { $j = json_decode((string) @file_get_contents(gb_dir() . '/zc_items.json'), true); return is_array($j) ? $j : []; }
function zc_save(array $l): void
{
    $l = array_values($l);
    if (count($l) > 600) {   // keep every open one, and the newest finished ones
        $open = array_filter($l, fn ($x) => in_array($x['st'], ['new', 'draft', 'ask'], true));
        $done = array_slice(array_filter($l, fn ($x) => !in_array($x['st'], ['new', 'draft', 'ask'], true)), -400);
        $l = array_values(array_merge($done, $open)); usort($l, fn ($a, $b) => $a['at'] <=> $b['at']);
    }
    file_put_contents(gb_dir() . '/zc_items.json', json_encode($l, JSON_UNESCAPED_UNICODE), LOCK_EX);
}
function zc_sent_today(array $l): int { $d = date('Y-m-d'); return count(array_filter($l, fn ($x) => $x['st'] === 'sent' && date('Y-m-d', (int) ($x['sent_at'] ?? 0)) === $d)); }

/** 📥 new comments from Zernio → items with st "new" */
function zc_chan_st(): array { $s = json_decode((string) (setting_get('zc_chan_st') ?? ''), true); return is_array($s) ? $s : []; }
function zc_pull(int $budget = 50): array
{
    $t0 = time(); $log = []; $c = zc_cfg();
    $l = zc_items(); $known = array_flip(array_column($l, 'id'));
    $since = gmdate('Y-m-d\TH:i:s\Z', time() - ZC_FRESH);
    // ⚖️ every channel gets its own share of the time, and the one checked longest ago goes first (before: the first channel used all the time and the second was never reached)
    $chans = zn_key() !== '' ? array_values(array_filter(zn_chans(), fn ($ch) => !in_array($ch['id'], $c['skip'], true))) : [];
    $CS = zc_chan_st(); usort($chans, fn ($a, $b) => ((int) ($CS[$a['id']]['at'] ?? 0)) <=> ((int) ($CS[$b['id']]['at'] ?? 0)));
    foreach ($chans as $ci => $ch) {
        $left = $budget - (time() - $t0); if ($left < 4) break;
        $share = max(8, intdiv($left, count($chans) - $ci)); $tc = time(); $found = 0; $posts = 0;
        [$code, $j] = zn_api('GET', '/inbox/comments?platform=youtube&accountId=' . rawurlencode($ch['id']) . '&since=' . rawurlencode($since) . '&limit=25');
        if ($code !== 200) { $e = zn_err($code, $j); $log[] = '⚠️ ' . $ch['name'] . ': ' . $e; $CS[$ch['id']] = ['at' => time(), 'err' => mb_substr($e, 0, 200), 'found' => 0, 'posts' => 0]; continue; }
        foreach ((array) ($j['data'] ?? []) as $row) {
            if ((int) ($row['commentCount'] ?? 0) < 1) continue;
            if (time() - $tc > $share) break;
            $posts++;
            $pid = (string) ($row['id'] ?? ''); if ($pid === '') continue;
            [$c2, $j2] = zn_api('GET', '/inbox/comments/' . rawurlencode($pid) . '?accountId=' . rawurlencode($ch['id']) . '&limit=50');
            if ($c2 !== 200) continue;
            foreach ((array) ($j2['comments'] ?? []) as $cm) {
                $cid = (string) ($cm['id'] ?? '');
                if ($cid === '' || isset($known[$cid]) || !empty($cm['from']['isOwner']) || !empty($cm['parentId'])) continue;
                $answered = false; foreach ((array) ($cm['replies'] ?? []) as $r) if (!empty($r['from']['isOwner'])) $answered = true;   // you answered it yourself on YouTube
                $text = zc_plain((string) ($cm['message'] ?? '')); if ($text === '') continue;
                $l[] = ['id' => $cid, 'post' => $pid, 'acct' => $ch['id'], 'chan' => $ch['name'], 'video' => mb_substr(zc_plain((string) ($row['content'] ?? '')), 0, 160), 'url' => (string) ($cm['url'] ?? $row['permalink'] ?? ''),
                        'who' => mb_substr((string) ($cm['from']['name'] ?? $cm['from']['username'] ?? 'someone'), 0, 60), 'text' => mb_substr($text, 0, 1500),
                        'at' => ($ts = strtotime((string) ($cm['createdTime'] ?? ''))) ? $ts : time(), 'st' => $answered ? 'done' : 'new', 'reply' => '', 'why' => $answered ? 'you already answered on YouTube' : ''];
                $known[$cid] = 1;
                if (!$answered) { $log[] = "💬 {$ch['name']}: " . mb_substr($text, 0, 60); $found++; }
            }
        }
        $CS[$ch['id']] = ['at' => time(), 'err' => '', 'found' => $found, 'posts' => $posts, 'videos' => count((array) ($j['data'] ?? []))];
    }
    setting_set('zc_chan_st', json_encode($CS, JSON_UNESCAPED_UNICODE));
    $log = array_merge($log, zc_pull_rz($l, $known, $c['skip'], max(8, $budget - (time() - $t0))));   // 📘📸 Facebook + Instagram
    zc_save($l);
    return $log;
}

/** ✍️ the agent's AI writes the replies (15 at a time, one call) */
function zc_write(int $batches = 4): array
{
    $l = zc_items(); $old = 0;
    foreach ($l as $k => $x) if ($x['st'] === 'new' && $x['at'] < time() - ZC_FRESH) { $l[$k]['st'] = 'skip'; $l[$k]['why'] = 'old comment (more than 3 days)'; $old++; }
    if ($old) zc_save($l);
    $log = $old ? ["🕰 {$old} old comment(s) left without a reply"] : [];
    for ($b = 0; $b < $batches; $b++) { $r = zc_write_batch(); if ($r === null) break; $log = array_merge($log, $r); }
    return $log;
}

/** the AI's answer → list of {id, kind, reply, why}; every complete {…} is read on its own, so code fences, extra words
 *  or an answer that was cut off at the end still give all the finished replies */
function zc_parse(string $t): array
{
    $j = preg_match('/\[.*\]/s', $t, $m) ? json_decode($m[0], true) : null;
    if (is_array($j) && array_is_list($j)) return array_values(array_filter($j, 'is_array'));
    $out = [];
    if (preg_match_all('/\{(?:[^{}"]|"(?:[^"\\\\]|\\\\.)*")*\}/s', $t, $mm)) foreach ($mm[0] as $o) {
        $x = json_decode($o, true);
        if (!is_array($x)) $x = json_decode(preg_replace('/,\s*\}/', '}', str_replace(["\r", "\n", "\t"], ['', '\\n', ' '], $o)), true);
        if (is_array($x) && isset($x['id'])) $out[] = $x;
    }
    // last try: the AI broke the brackets (e.g. "…"]} instead of "…"}]) → read the fields of every {"id": … one by one
    $want = preg_match_all('/"id"\s*:/', $t);
    if (count($out) < $want && preg_match_all('/\{\s*"id"\s*:.*?(?=\{\s*"id"\s*:|$)/s', $t, $mm)) {
        $alt = [];
        foreach ($mm[0] as $chunk) {
            $x = [];
            if (preg_match_all('/"(id|kind|reply|why)"\s*:\s*"((?:[^"\\\\]|\\\\.)*)"/s', $chunk, $ff, PREG_SET_ORDER))
                foreach ($ff as $f) if (!isset($x[$f[1]])) { $v = json_decode('"' . str_replace(["\r", "\n", "\t"], ['', '\\n', ' '], $f[2]) . '"'); $x[$f[1]] = is_string($v) ? $v : stripslashes($f[2]); }
            if (isset($x['id'], $x['kind'])) $alt[] = $x;
        }
        if (count($alt) > count($out)) $out = $alt;
    }
    return $out;
}

/** one batch of up to 10 → null when nothing was left to write */
function zc_write_batch(): ?array
{
    if (function_exists('ag_tag')) ag_tag('comments');
    $l = zc_items(); $todo = [];
    $by = []; foreach ($l as $k => $x) if ($x['st'] === 'new') $by[(string) ($x['acct'] ?? '')][$k] = $x;   // ⚖️ the channels take turns
    while (count($todo) < 10 && $by) foreach ($by as $a => $xs) { if (count($todo) >= 10) break; if (!$xs) { unset($by[$a]); continue; } $k = array_key_first($xs); $todo[$k] = $xs[$k]; unset($by[$a][$k]); }
    if (!$todo) return null;
    $aud = AG_AUDIENCE[ag_cfg()['audience']]['say'] ?? 'a worldwide audience';
    $sys = "You answer comments on YouTube Shorts, Facebook Reels and Instagram Reels for the owner of gaming / football animation channels (fun challenge videos made by the owner; audience: {$aud}).\n"
        . "For EACH comment decide one kind:\n"
        . "- \"reply\": a short, warm, natural reply (max 140 characters, 0-2 emojis) in the SAME language as the comment; answer what they said, thank or ask a small question back to keep the talk going. Never reveal the ending of a video, never promise dates or prizes, no links, no selling, no asking for subscribes in every reply, never pretend to be a real footballer or celebrity.\n"
        . "- \"skip\": ONLY spam, scams, links, bots, hate, rude or adult comments. Every real viewer gets a reply — the owner wants EVERY comment answered.\n"
        . "- \"ask\": the owner should answer himself (personal questions, business offers, collaboration, complaints, copyright, anything you are not sure about).\n"
        . "Comments that are ONLY a number, a flag, a country name or emojis (answers to a question in the video): reply to EVERY one with a very short, different reaction (2-6 words, an emoji is fine, use their pick: \"Brazil all the way 🇧🇷\", \"7 is lucky! 🍀\") — never the same words twice.\n"
        . "THE GOAL: the viewer feels seen and happy — like the creator really read THEIR comment and is glad they watched.\n"
        . "- Pick up their exact words: their player, country, number or guess (\"Brazil! Bold pick 🇧🇷\"), agree or play along, praise a good guess, comfort a sad one, laugh with a funny one.\n"
        . "- Sound like one real, friendly person — casual, not salesy, not over the top; sometimes very short (\"Haha true 😂\").\n"
        . "- About half the replies end with an easy question that invites them to comment again (\"Who should be in the next one?\"); the rest just enjoy the moment.\n"
        . "- Never claim that a real player, club or celebrity saw, liked or said anything; never invent facts about real people.\n"
        . "- Make every reply different — never the same sentence twice, and never start like any of the recent replies listed (no repeated openings such as \"X fans always…\").\n"
        . 'Reply ONLY with JSON: [{"id":"…","kind":"reply|skip|ask","reply":"…","why":"(3-6 words)"}]';
    $in = array_map(fn ($x) => ['id' => $x['id'], 'platform' => $x['svc'] ?? 'youtube', 'channel' => $x['chan'], 'video' => $x['video'], 'from' => $x['who'], 'comment' => $x['text']], array_values($todo));
    $recent = [];   // 🔁 the AI does not remember earlier batches — show it the last replies so it never repeats them
    foreach (array_reverse($l) as $x) if (in_array($x['st'], ['sent', 'draft'], true) && ($x['reply'] ?? '') !== '' && count($recent) < 25) $recent[] = mb_substr($x['reply'], 0, 90);
    $r = zc_ai_text($sys, "Recent replies (do not repeat or start the same way):\n" . ($recent ? '- ' . implode("\n- ", $recent) : '(none)') . "\n\nComments to answer:\n" . json_encode($in, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), 3000);
    if (isset($r['error'])) { setting_set('zc_err', $r['error']); return null; }
    setting_set('zc_err', '');
    $out = zc_parse((string) $r['text']);
    if (!$out) { setting_set('zc_err', 'The AI answer could not be read — it tries again in 30 minutes. (It said: ' . mb_substr(trim((string) $r['text']), 0, 160) . ')'); return null; }
    $by = []; foreach ($out as $o) if (is_array($o) && isset($o['id'])) $by[(string) $o['id']] = $o;
    if (!array_intersect_key($by, array_flip(array_map(fn ($x) => (string) $x['id'], $todo)))) { setting_set('zc_err', 'The AI answered, but not for these comments — it tries again in 30 minutes.'); return null; }
    $c = zc_cfg(); $sent = zc_sent_today($l); $log = [];
    foreach ($todo as $k => $x) {
        $o = $by[$x['id']] ?? null; if (!$o) continue;
        $kind = in_array($o['kind'] ?? '', ['reply', 'skip', 'ask'], true) ? $o['kind'] : 'ask';
        $l[$k]['why'] = mb_substr((string) ($o['why'] ?? ''), 0, 80);
        if ($kind === 'skip') { $l[$k]['st'] = 'skip'; continue; }
        if ($kind === 'ask') { $l[$k]['st'] = 'ask'; continue; }
        $l[$k]['reply'] = mb_substr(trim((string) ($o['reply'] ?? '')), 0, 500);
        if ($l[$k]['reply'] === '') { $l[$k]['st'] = 'ask'; continue; }
        $l[$k]['st'] = 'draft';
        if ($c['mode'] === 'auto') $l[$k]['auto'] = 1;   // 🤖 auto: queued — zc_drip sends them one by one, a minute or so apart
    }
    zc_save($l);
    return $log;
}

/** 💧 auto mode: sends the queued replies ONE BY ONE with a random 45–100 s pause, so they never all arrive at the same moment
 *  (runs after every cron call, for at most $budget seconds; the next call goes on) */
/** ⚖️ the next reply to send: from the channel that got the fewest replies today (so one busy channel never uses up the day's limit alone) */
function zc_next_draft(array $l): ?int
{
    $d = date('Y-m-d'); $sent = []; foreach ($l as $x) if ($x['st'] === 'sent' && date('Y-m-d', (int) ($x['sent_at'] ?? 0)) === $d) $sent[$x['acct'] ?? ''] = ($sent[$x['acct'] ?? ''] ?? 0) + 1;
    $best = null; $bs = null;
    foreach ($l as $i => $x) {
        if ($x['st'] !== 'draft' || empty($x['auto']) || !empty($x['err']) || $x['at'] < time() - ZC_FRESH) continue;
        $s = [$sent[$x['acct'] ?? ''] ?? 0, (int) $x['at']];
        if ($bs === null || $s < $bs) { $bs = $s; $best = $i; }
    }
    return $best;
}
function zc_drip(int $budget = 150): array
{
    $c = zc_cfg(); if (!$c['on'] || $c['mode'] !== 'auto' || (zn_key() === '' && rz_key() === '')) return [];
    if ((int) (setting_get('zc_drip_until') ?? 0) > time()) return [];   // another call is already sending
    $end = time() + $budget; setting_set('zc_drip_until', (string) ($end + 30));
    $log = []; $first = true;
    while (time() < $end) {
        $l = zc_items(); if (zc_sent_today($l) >= $c['per_day']) break;
        $k = zc_next_draft($l);
        if ($k === null) break;
        if (!$first) { $w = random_int(45, 100); if (time() + $w > $end) break; sleep($w); $l = zc_items(); if (($l[$k]['st'] ?? '') !== 'draft') continue; }
        $first = false;
        $e = zc_send($l[$k]); if ($e === null) unset($l[$k]['auto']);
        zc_save($l);
        $log[] = $e === null ? '↩️ ' . $l[$k]['chan'] . ': ' . mb_substr($l[$k]['reply'], 0, 60) : '⚠️ reply not sent: ' . $e;
    }
    setting_set('zc_drip_until', '0');
    return $log;
}

/** 💧 ONE queued auto reply, right now (the VPS calls this 45-100 s apart, so no PHP process waits on the hosting) */
function zc_drip_one(): array
{
    $c = zc_cfg(); if (!$c['on'] || $c['mode'] !== 'auto' || (zn_key() === '' && rz_key() === '')) return ['sent' => false, 'left' => 0];
    if ((int) (setting_get('zc_drip_until') ?? 0) > time()) return ['sent' => false, 'left' => 1, 'busy' => true];   // the old way is still sending
    $l = zc_items(); if (zc_sent_today($l) >= $c['per_day']) return ['sent' => false, 'left' => 0, 'limit' => true];
    $q = []; foreach ($l as $i => $x) if ($x['st'] === 'draft' && !empty($x['auto']) && empty($x['err']) && $x['at'] >= time() - ZC_FRESH) $q[] = $i;
    if (!$q) return ['sent' => false, 'left' => 0];
    $k = zc_next_draft($l) ?? $q[0]; $e = zc_send($l[$k]); if ($e === null) unset($l[$k]['auto']);
    zc_save($l);
    return ['sent' => $e === null, 'left' => count($q) - 1, 'err' => $e];
}
function zc_drip_left(): int
{
    $c = zc_cfg(); if (!$c['on'] || $c['mode'] !== 'auto') return 0;
    $l = zc_items(); if (zc_sent_today($l) >= $c['per_day']) return 0;
    return count(array_filter($l, fn ($x) => $x['st'] === 'draft' && !empty($x['auto']) && empty($x['err']) && $x['at'] >= time() - ZC_FRESH));
}

/** ↩️ sends one reply through Zernio; null = sent, else the error (the item is updated) */
function zc_send(array &$x): ?string
{
    if ($x['st'] === 'sent') return null;
    if (($x['src'] ?? '') === 'rz') {   // 📘📸 Facebook / Instagram: a reply in the comment's thread (Rizamo puts it under the comment)
        [$code, $j] = rz_api('POST', '/inbox/threads/' . rawurlencode((string) $x['thread']) . '/messages', ['text' => mb_substr($x['reply'], 0, 2000)], null, ['Idempotency-Key: zc-' . md5($x['id'] . '|' . $x['reply'])], 30);
        if (in_array($code, [200, 201], true) && ($j['delivery'] ?? '') !== 'failed') { $x['st'] = 'sent'; $x['sent_at'] = time(); $x['err'] = ''; return null; }
        return $x['err'] = $code === 403 ? 'The Rizamo key needs inbox:write (make a new key with inbox:read + inbox:write).' : (($j['deliveryError'] ?? '') !== '' && $j['deliveryError'] !== null ? 'Rizamo: ' . mb_substr((string) $j['deliveryError'], 0, 200) : rz_err($code, $j));
    }
    $body = ['accountId' => $x['acct'], 'message' => $x['reply'], 'commentId' => $x['id']];
    $key = zn_key(); if ($key === '') return $x['err'] = 'No Zernio key saved.';
    $base = in_array(PHP_SAPI, ['cli', 'cli-server'], true) && getenv('ZN_TEST_URL') ? getenv('ZN_TEST_URL') : 'https://zernio.com/api/v1';   // local tests only
    [$code, $j] = yt_http('POST', $base . '/inbox/comments/' . rawurlencode($x['post']), ['Authorization: Bearer ' . $key, 'Content-Type: application/json', 'Idempotency-Key: zc-' . md5($x['id'] . '|' . $x['reply'])],
        json_encode($body, JSON_UNESCAPED_UNICODE), 30);
    if (in_array($code, [200, 201], true) && (!is_array($j) || !isset($j['success']) || $j['success'])) { $x['st'] = 'sent'; $x['sent_at'] = time(); $x['err'] = ''; return null; }
    return $x['err'] = zn_err($code, is_array($j) ? $j : []);
}

/** ⏱ from the cron (every 10 min): pulls every 30 min, writes replies when there are new ones */
function zc_tick(bool $force = false): array
{
    $c = zc_cfg();
    if (!$c['on'] || !zc_chans()) return [];
    if (!$force && time() - (int) (setting_get('zc_last') ?? 0) < 1800) return [];
    setting_set('zc_last', (string) time());
    $log = zc_pull();
    return array_merge($log, zc_write(6));   // up to 60 comments every 30 minutes
}
