<?php
// Checks the alerts of every browser linked to Telegram and sends the ones that just triggered.
// Run every 2 minutes (Windows: bin/alerts-hidden.vbs from a scheduled task; Linux: cron).
//   php bin/alerts.php
if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}
require __DIR__ . '/../app/bootstrap.php';
@set_time_limit(300);
if (!Tg::enabled()) {
    exit("Set TELEGRAM_BOT_TOKEN in .env first (free from @BotFather).\n");
}
if (in_array('--setup', $argv, true)) {
    // Points the webhook at the public address now and sets the bot's command menu and description.
    echo 'bot: @', Tg::bot(), "\n";
    echo json_encode(Tg::ensureHook(true)), "\n";
    exit;
}
$lock = fopen(TT_DATA . '/alerts.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
    exit("Another alert run is still going.\n");
}
$t = microtime(true);
$r = Tg::run();
$msg = sprintf('telegram alerts: %d browsers, %d checked, %d sent, %d errors in %.1fs', $r['browsers'], $r['checked'], $r['sent'], $r['errors'], microtime(true) - $t);
tt_log($msg);
echo $msg, "\n";
flock($lock, LOCK_UN);
