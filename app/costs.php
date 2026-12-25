<?php
// 💵 AI costs in one place: the agent (per job), the AI of Settings (AI Replies, reports), Ask Claude, picture making, comment AIs.
// The agent's jobs already keep a day-by-day list (ag_costs.json); the others are written here (cost_x.json), 60 days.

function cost_note(string $src, float $usd, string $model = ''): void
{
    if ($usd <= 0 || !function_exists('gb_dir')) return;
    $f = gb_dir() . '/cost_x.json'; $h = json_decode((string) @file_get_contents($f), true); $h = is_array($h) ? $h : [];
    $d = date('Y-m-d'); $x = $h[$d][$src] ?? ['usd' => 0.0, 'calls' => 0, 'model' => ''];
    $x['usd'] = round($x['usd'] + $usd, 5); $x['calls']++; if ($model !== '') $x['model'] = $model; $h[$d][$src] = $x;
    ksort($h); file_put_contents($f, json_encode(array_slice($h, -60, null, true)), LOCK_EX);
}
function cost_x(): array { $h = json_decode((string) @file_get_contents(gb_dir() . '/cost_x.json'), true); return is_array($h) ? $h : []; }

/** what each job is called on the page */
const COST_LABEL = [
    'agent_check'       => ['এজেন্ট — বড় চেক', 'নতুন ভিডিও, ভুল ঠিক করা, দিনে একবার পুরো হিসাব'],
    'agent_check_light' => ['এজেন্ট — ছোট চেক', 'শুধু দেখা আর ছোট রিপোর্ট'],
    'agent_chat'        => ['এজেন্টের সাথে চ্যাট', 'তুমি যখন এজেন্টকে কিছু জিজ্ঞেস করো'],
    'titles'            => ['টাইটেল লেখা (এজেন্ট)', 'Auto Upload-এর ভিডিওর টাইটেল, হ্যাশট্যাগ'],
    'title_generator'   => ['Title Generator', 'Title Generator পেজ'],
    'video_notes'       => ['ভিডিও নোট', 'ভিডিওতে কী আছে তা লেখা'],
    'frames'            => ['ভিডিওর ছবি দেখা', 'ভিডিওর ফ্রেম দেখে বোঝা'],
    'lessons'           => ['শিক্ষা', 'কোন ভিডিও কেন ভালো/খারাপ চলল'],
    'comments'          => ['কমেন্ট রিপ্লাই (টাকার AI)', 'ফ্রিগুলো শেষ হলে ChatGPT / Claude'],
    'ai'                => ['Settings-এর AI', 'AI Replies, Growth Brain রিপোর্ট, Audience Insights'],
    'assistant'         => ['Ask Claude', 'Ask Claude পেজ'],
    'images'            => ['ছবি বানানো', 'Players & Photos-এর AI ছবি'],
    'next_video'        => ['পরের ভিডিওর পরামর্শ', 'অ্যাপে পাঠানো লেখা আর টিপস'],
    'other'             => ['অন্যান্য', 'অন্য ছোট কাজ'],
];

/** [day => [job => usd]] for the last $n days (oldest first) */
function cost_days(int $n = 14): array
{
    $ag = function_exists('ag_load') ? ag_load('costs') : []; $x = cost_x(); $out = [];
    for ($i = $n - 1; $i >= 0; $i--) {
        $d = date('Y-m-d', strtotime("-{$i} days")); $row = [];
        foreach ((array) ($ag[$d] ?? []) as $t => $v) $row[$t] = ($row[$t] ?? 0) + (float) $v;
        if (function_exists('ai_usage')) { $a = (float) ai_usage($d)['usd']; if ($a > 0) $row['ai'] = $a; }
        foreach ($x[$d] ?? [] as $t => $v) $row[$t] = ($row[$t] ?? 0) + (float) $v['usd'];
        $out[$d] = $row;
    }
    return $out;
}

/** today, per job: usd, calls, model */
function cost_today(): array
{
    $r = [];
    if (function_exists('ag_use')) foreach ((array) (ag_use()['by'] ?? []) as $t => $b) $r[$t] = ['usd' => (float) $b['usd'], 'calls' => (int) $b['calls'], 'model' => (string) ($b['model'] ?? '')];
    if (function_exists('ai_usage')) { $u = ai_usage(); if ($u['calls'] || $u['usd'] > 0) { $c = ai_cfg(); $r['ai'] = ['usd' => (float) $u['usd'], 'calls' => (int) $u['calls'], 'model' => (string) ($c['model'] ?? '')]; } }
    foreach (cost_x()[date('Y-m-d')] ?? [] as $t => $v) if (!isset($r[$t])) $r[$t] = ['usd' => (float) $v['usd'], 'calls' => (int) $v['calls'], 'model' => (string) $v['model']];
    if (function_exists('as_use') && !isset($r['assistant'])) { $u = as_use(); if ($u['usd'] > 0) $r['assistant'] = ['usd' => (float) $u['usd'], 'calls' => (int) $u['calls'], 'model' => '']; }
    uasort($r, fn ($a, $b) => $b['usd'] <=> $a['usd']);
    return $r;
}
