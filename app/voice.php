<?php
/**
 * Commentator voice lines.
 * Text can use {P1} {P2} (player names), {L1} {L2} (first letters) and {Q} (flag battle final spots).
 * Ids starting with "flag_" belong to the Country Flag Battle game, the rest to Ball Drop.
 * Each line gets an "auto" voice made on the VPS; an uploaded recording replaces it.
 */
declare(strict_types=1);

const VOICE_MAX_BYTES = 3 * 1024 * 1024;

function voice_default_lines(): array
{
    return [
        'intro_1'    => ['Welcome', "Welcome to the ultimate showdown! {P1} versus {P2}! Who is the real GOAT? Tell us in the comments!"],
        'intro_2'    => ['Welcome', "Welcome back, football fans! It's {P1} against {P2}, live, all day long! Pick your side now!"],
        'call_1'     => ['Ask for comments', "Who wins this round? Comment now! {P1} fans, type {L1}! {P2} fans, type {L2}!"],
        'call_2'     => ['Ask for comments', "Drop your country in the comments! Let's see where the {P1} fans and the {P2} fans are watching from!"],
        'call_3'     => ['Ask for comments', "{P1} fans, make some noise in the chat!"],
        'call_4'     => ['Ask for comments', "{P2} fans, where are you? Let me see you in the comments!"],
        'call_5'     => ['Ask for comments', "Who is the greatest of all time? Type your answer in the chat right now!"],
        'call_6'     => ['Ask for comments', "Hit like if you think {P1} takes this one! Comment {P2} if you disagree!"],
        'sub_1'      => ['Subscribe', "Don't forget to like and subscribe for more {P1} versus {P2}, live every day!"],
        'sub_2'      => ['Subscribe', "New here? Subscribe and turn on notifications so you never miss a match!"],
        'drop_1'     => ['New round', "Here we go! The balls are dropping!"],
        'drop_2'     => ['New round', "Next round! Who gets there first?"],
        'drop_3'     => ['New round', "Balls are in! Place your bets in the chat!"],
        'goal_p1_1'  => ['Goal player 1', "Goal for {P1}! What a finish!"],
        'goal_p1_2'  => ['Goal player 1', "{P1} scores! The magic continues!"],
        'goal_p1_3'  => ['Goal player 1', "In it goes! Point to {P1}!"],
        'goal_p2_1'  => ['Goal player 2', "Goal for {P2}! Siuuu!"],
        'goal_p2_2'  => ['Goal player 2', "{P2} scores! What a strike!"],
        'goal_p2_3'  => ['Goal player 2', "And it's in! Point to {P2}!"],
        'lead_p1_1'  => ['Player 1 leads', "{P1} takes the lead! {P2} fans, you need to cheer louder!"],
        'lead_p2_1'  => ['Player 2 leads', "{P2} takes the lead! {P1} fans, are you still with us?"],
        'tie_1'      => ['Scores level', "It's all square! This is anyone's game!"],
        'tie_2'      => ['Scores level', "Level again! Who breaks the tie? Comment now!"],
        'close_1'    => ['Last 10 seconds', "Ten seconds left in this round! Who scores the last goal?"],
        'close_2'    => ['Last 10 seconds', "Final seconds! Comment who wins this round!"],
        'golden_1'   => ['Draw: golden goal', "It's a draw! Golden goal! The next goal wins the round!"],
        'round_p1_1' => ['Player 1 wins a round', "{P1} wins the round! {P1} fans, make some noise!"],
        'round_p2_1' => ['Player 2 wins a round', "{P2} wins the round! {P2} fans, let's hear you!"],
        'next_round_1' => ['Next round', "Next round! The clock is running. Pick your side!"],
        'win_p1_1'   => ['Player 1 wins the match', "It's over! {P1} wins the match! {P1} fans, celebrate in the chat!"],
        'win_p2_1'   => ['Player 2 wins the match', "It's over! {P2} wins the match! {P2} fans, let's hear you!"],
        'new_game_1' => ['New match', "Brand new match starting now! Pick your side in the comments!"],

        'flag_intro_1'  => ['Welcome', "Welcome to the Country Flag Battle! One hundred and ninety five countries, only one champion! Comment your country now!"],
        'flag_intro_2'  => ['Welcome', "Welcome back to the Country Flag Battle! Which country becomes the champion today? Tell us in the comments!"],
        'flag_call_1'   => ['Ask for comments', "Which flag wins this round? Comment your country!"],
        'flag_call_2'   => ['Ask for comments', "Where are you watching from? Drop your country in the chat!"],
        'flag_call_3'   => ['Ask for comments', "Is your country still in the battle? Tell us in the comments!"],
        'flag_call_4'   => ['Ask for comments', "Type your country in the chat and cheer for your flag!"],
        'flag_sub_1'    => ['Subscribe', "Like and subscribe to see if your country becomes the champion!"],
        'flag_sub_2'    => ['Subscribe', "New here? Subscribe and turn on notifications. The flag battle never stops!"],
        'flag_start_1'  => ['New round', "New round! All flags are in. The last flag standing goes to the final!"],
        'flag_start_2'  => ['New round', "Here we go, next round! Only one flag can survive!"],
        'flag_out_1'    => ['Flag knocked out', "And another one is out!"],
        'flag_out_2'    => ['Flag knocked out', "Gone! Straight through the gap!"],
        'flag_out_3'    => ['Flag knocked out', "Eliminated! Bye bye!"],
        'flag_five_1'   => ['Five flags left', "Only five flags left! This is getting tense!"],
        'flag_two_1'    => ['Last two flags', "Final two! Who survives? Comment now!"],
        'flag_win_1'    => ['Round winner', "We have a round winner! Straight into the final!"],
        'flag_win_2'    => ['Round winner', "What a survivor! That flag qualifies for the final!"],
        'flag_final_1'  => ['Grand final', "It's the grand final! {Q} flags, only one champion! Comment your favourite now!"],
        'flag_champ_1'  => ['Champion', "We have a champion! Congratulations! Comment if that is your country!"],
        'flag_newcup_1' => ['New tournament', "A brand new tournament starts now! Every country is back in the battle!"],
    ];
}

/** Stored state: enabled, volume, edited texts, auto/uploaded audio per line. */
function voice_state(): array
{
    $s = json_decode(setting_get('voice') ?? '', true);
    $s = is_array($s) ? $s : [];
    return [
        'enabled' => (bool) ($s['enabled'] ?? true),
        'volume'  => (int) ($s['volume'] ?? 95),
        'texts'   => (array) ($s['texts'] ?? []),
        'auto'    => (array) ($s['auto'] ?? []),    // id => ['file' => ..., 'hash' => ...]
        'upload'  => (array) ($s['upload'] ?? []),  // id => file
        'error'   => (string) ($s['error'] ?? ''),
    ];
}

function voice_save(array $s): void
{
    setting_set('voice', json_encode($s));
}

function voice_name(string $n): string
{
    return ucwords(strtolower($n));
}

/** Final text of every line with the current player names filled in. */
function voice_texts(array $state, array $game): array
{
    $p1 = voice_name($game['players'][0]['name']);
    $p2 = voice_name($game['players'][1]['name']);
    $rep = ['{P1}' => $p1, '{P2}' => $p2, '{L1}' => substr($p1, 0, 1), '{L2}' => substr($p2, 0, 1),
            '{Q}' => (string) (flags_config()['target'] ?? '')];
    $out = [];
    foreach (voice_default_lines() as $id => [$label, $text]) {
        $raw = trim((string) ($state['texts'][$id] ?? '')) ?: $text;
        $out[$id] = ['label' => $label, 'raw' => $raw, 'text' => strtr($raw, $rep)];
    }
    return $out;
}

function voice_hash(string $text): string
{
    return substr(sha1('v1|' . $text), 0, 12);
}

/** Lines that still need an automatic voice (no upload, or the text changed). */
function voice_missing(array $state, array $game): array
{
    $todo = [];
    if (!$state['enabled']) {
        return $todo;
    }
    foreach (voice_texts($state, $game) as $id => $l) {
        if (!empty($state['upload'][$id])) {
            continue;
        }
        $a = $state['auto'][$id] ?? null;
        if (!$a || ($a['hash'] ?? '') !== voice_hash($l['text'])) {
            $todo[] = ['id' => $id, 'text' => $l['text'], 'hash' => voice_hash($l['text'])];
        }
    }
    return $todo;
}

function voice_is_flag(string $id): bool
{
    return strncmp($id, 'flag_', 5) === 0;
}

/** Public data for one game ('ball' or 'flags'): text + audio link of each line. */
function voice_public(array $game, string $which = 'ball'): array
{
    $s = voice_state();
    $lines = [];
    foreach (voice_texts($s, $game) as $id => $l) {
        if (voice_is_flag($id) !== ($which === 'flags')) {
            continue;
        }
        $file = (string) ($s['upload'][$id] ?? '');
        if ($file === '') {
            $a = $s['auto'][$id] ?? null;
            if ($a && ($a['hash'] ?? '') === voice_hash($l['text'])) {
                $file = (string) $a['file'];
            }
        }
        $lines[$id] = ['text' => $l['text'], 'url' => upload_url($file)];
    }
    return ['enabled' => $s['enabled'], 'volume' => max(0, min(100, $s['volume'])) / 100, 'lines' => $lines];
}

/** Save an uploaded recording (mp3, wav, ogg, m4a). */
function save_audio_upload(array $f): string
{
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Upload failed. Try a smaller file (max 3 MB).');
    }
    if ($f['size'] > VOICE_MAX_BYTES) {
        throw new RuntimeException('File is too big (max 3 MB).');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']) ?: '';
    $types = [
        'audio/mpeg' => 'mp3', 'audio/mp3' => 'mp3', 'audio/x-wav' => 'wav', 'audio/wav' => 'wav', 'audio/vnd.wave' => 'wav',
        'audio/ogg' => 'ogg', 'application/ogg' => 'ogg', 'audio/mp4' => 'm4a', 'audio/x-m4a' => 'm4a', 'video/mp4' => 'm4a',
    ];
    if (!isset($types[$mime])) {
        throw new RuntimeException('Please upload an MP3, WAV, OGG or M4A file.');
    }
    $name = bin2hex(random_bytes(12)) . '.' . $types[$mime];
    if (!move_uploaded_file($f['tmp_name'], upload_dir() . '/' . $name)) {
        throw new RuntimeException('Could not save the file on the server.');
    }
    return $name;
}

/** Save an automatic voice sent by the VPS (mp3 bytes). */
function save_auto_voice(string $id, string $hash, string $mp3): bool
{
    if (!isset(voice_default_lines()[$id]) || !preg_match('/^[a-f0-9]{12}$/', $hash)) {
        return false;
    }
    if (strlen($mp3) < 200 || strlen($mp3) > VOICE_MAX_BYTES) {
        return false;
    }
    $isMp3 = substr($mp3, 0, 3) === 'ID3' || (ord($mp3[0]) === 0xFF && (ord($mp3[1]) & 0xE0) === 0xE0);
    if (!$isMp3) {
        return false;
    }
    $s = voice_state();
    $want = voice_missing($s, game_config());
    $ok = false;
    foreach ($want as $w) {
        if ($w['id'] === $id && $w['hash'] === $hash) {
            $ok = true;
        }
    }
    if (!$ok) {
        return false; // text changed meanwhile, or an upload exists
    }
    $name = bin2hex(random_bytes(12)) . '.mp3';
    file_put_contents(upload_dir() . '/' . $name, $mp3);
    if (!empty($s['auto'][$id]['file'])) {
        delete_upload($s['auto'][$id]['file']);
    }
    $s['auto'][$id] = ['file' => $name, 'hash' => $hash];
    $s['error'] = '';
    voice_save($s);
    return true;
}
