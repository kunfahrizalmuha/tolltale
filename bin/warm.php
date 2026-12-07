<?php
// Warms the shared caches so visitors never wait for the toll board, funding desk or stock desk.
// Run every 10 minutes (Windows: bin/warm-hidden.vbs from a scheduled task; Linux: cron).
//   php bin/warm.php
if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}
require __DIR__ . '/../app/bootstrap.php';
@set_time_limit(600);

$lock = fopen(TT_DATA . '/warm.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
    exit("Another warm run is still going.\n");
}

// Build first and store only on success, so a failed run leaves the last good copy in place.
$steps = array(
    'board' => function () {
        Cache::put('board:v1', Board::build());
    },
    'funding' => function () {
        Cache::put('funding:desk', Funding::build());
    },
    'stocks' => function () {
        Cache::put('stocks:desk', Stocks::build());
    },
    'treasury' => function () {
        Cache::put('treasury:desk', Treasury::build());
    },
);
if (Tg::enabled()) {
    // Telegram alerts also run every 2 minutes from bin/alerts.php; this is the fallback when only warm is scheduled.
    $steps = array('telegram' => function () {
        $r = Tg::run();
        echo 'telegram: ', json_encode($r), "\n";
    }) + $steps;
}
$first = true;
foreach ($steps as $name => $fn) {
    if (!$first && $name !== 'funding' && $name !== 'telegram') {
        // Board, stocks and treasury all use Jupiter quotes; give the per-minute allowance time to refill.
        sleep(62);
    }
    $first = false;
    $t = microtime(true);
    try {
        $fn();
        $msg = sprintf('%s ok in %.1fs', $name, microtime(true) - $t);
    } catch (Exception $e) {
        $msg = $name . ' failed: ' . $e->getMessage();
    }
    tt_log('warm ' . $msg . ', CoinGecko calls today ' . Budget::used());
    echo $msg, "\n";
}
// Old lock files, cache entries past every TTL, finished live tapes and spent rate limit buckets.
tt_log('warm cleanup removed ' . Cache::prune() . ' old files');
flock($lock, LOCK_UN);
