<?php
/**
 * FFTEdit admin — shared bootstrap.
 * Lives OUTSIDE the public web folder on the server (/home/<user>/ffteditt_app).
 */

declare(strict_types=1);

if (!defined('APP_DIR')) {
    define('APP_DIR', __DIR__);
}
if (!defined('DATA_DIR')) {
    // Server: /home/<user>/ffteditt_data   Repo: <repo>/ffteditt_data (git-ignored)
    define('DATA_DIR', dirname(APP_DIR) . '/ffteditt_data');
}

date_default_timezone_set('Asia/Dhaka');

const SERVER_OFFLINE_AFTER = 45;   // seconds without a check-in = server offline
const LOGIN_MAX_TRIES      = 5;
const LOGIN_LOCK_SECONDS   = 900;  // 15 minutes

require APP_DIR . '/db.php';
require APP_DIR . '/auth.php';
require APP_DIR . '/helpers.php';
require APP_DIR . '/game.php';
require APP_DIR . '/flags.php';
require APP_DIR . '/war.php';
require APP_DIR . '/tug.php';
require APP_DIR . '/race.php';
require APP_DIR . '/lastflag.php';
require APP_DIR . '/snake.php';
require APP_DIR . '/autoshorts.php';
require APP_DIR . '/auslook.php';
require APP_DIR . '/vlive.php';
require APP_DIR . '/finder.php';
require APP_DIR . '/shots.php';
require APP_DIR . '/titlegen.php';
require APP_DIR . '/bpost.php';
require APP_DIR . '/zernio.php';
require APP_DIR . '/rizamo.php';
require APP_DIR . '/gbrain.php';
require APP_DIR . '/viraltitle.php';
require APP_DIR . '/nextvid.php';
require APP_DIR . '/appapi.php';
require APP_DIR . '/agent.php';
require APP_DIR . '/zcomments.php';
require APP_DIR . '/zcai.php';
require APP_DIR . '/costs.php';
require APP_DIR . '/zstats.php';
require APP_DIR . '/smarttime.php';
require APP_DIR . '/vinsight.php';
require APP_DIR . '/imggen.php';
require APP_DIR . '/pkplayers.php';
require APP_DIR . '/ckclubs.php';
require APP_DIR . '/pahara.php';
require APP_DIR . '/chars.php';
require APP_DIR . '/faces.php';
require APP_DIR . '/blocks.php';
require APP_DIR . '/trends.php';
require APP_DIR . '/keeper.php';
require APP_DIR . '/music.php';
require APP_DIR . '/voice.php';
require APP_DIR . '/panel.php';
require APP_DIR . '/site.php';
require APP_DIR . '/access.php';
require APP_DIR . '/passkey.php';
require APP_DIR . '/ui.php';
require APP_DIR . '/youtube.php';
require APP_DIR . '/ytinvite.php';
require APP_DIR . '/chat.php';
require APP_DIR . '/robot.php';
require APP_DIR . '/ai.php';
require APP_DIR . '/myvoice.php';
require APP_DIR . '/golive.php';
require APP_DIR . '/ytvary.php';
require APP_DIR . '/ytpoll.php';
require APP_DIR . '/ytextra.php';
require APP_DIR . '/promo.php';
require APP_DIR . '/insights.php';
require APP_DIR . '/clients.php';
require APP_DIR . '/camlive.php';
require APP_DIR . '/vpsmove.php';
