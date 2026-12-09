<?php
// One CoinGecko WebSocket per pool, shared by every viewer: subscribes to OnchainTrade for the pool and writes the
// latest trades to data/live/{pool}.json, which /api/live-poll reads. Started on demand by the first viewer;
// exits when no page has asked for 30 seconds, after 180 seconds, after 900 trades, or when the budget runs out.
// Usage: php bin/live-collector.php <pool address>

require __DIR__ . '/../app/bootstrap.php';

$pool = isset($argv[1]) ? $argv[1] : '';
if (!tt_is_address($pool)) {
    fwrite(STDERR, "Usage: php bin/live-collector.php <pool>\n");
    exit(1);
}
@set_time_limit(Stream::MAX_SECONDS + 60);
$dir = TT_DATA . '/live';
if (!is_dir($dir)) {
    @mkdir($dir, 0775, true);
}
$file = $dir . '/' . $pool . '.json';
// One collector per pool: a second one started in a race exits at once instead of opening a second socket.
$run = @fopen($file . '.run', 'c');
if (!$run || !flock($run, LOCK_EX | LOCK_NB)) {
    exit(0);
}
@touch($file . '.run');
Budget::$scope = 'live';
$state = array('pool' => $pool, 'state' => 'connecting', 'started' => time(), 'beat' => time(), 'seq' => 0, 'trades' => array(), 'message' => null);
$save = function () use (&$state, $file) {
    $state['beat'] = time();
    $tmp = $file . '.' . getmypid() . '.tmp';
    file_put_contents($tmp, json_encode($state));
    @rename($tmp, $file);
};
$save();
$end = function ($reason, $msg) use (&$state, $save) {
    $state['state'] = 'ended';
    $state['reason'] = $reason;
    $state['message'] = $msg;
    $save();
    if (Stream::$fp) {
        @fclose(Stream::$fp);
    }
    exit(0);
};
if (Budget::used() >= Budget::cap()) {
    $end('budget', 'Today\'s CoinGecko budget is used up. The tape resumes at 00:00 UTC.');
}
if (!Stream::connect()) {
    $end('error', 'Could not reach the CoinGecko stream. Try again shortly.');
}
$id = json_encode(array('channel' => 'OnchainTrade'));
$t0 = time();
$msgs = 0;
$subscribed = false;
$lastSave = 0;
while (true) {
    if (time() - $t0 >= Stream::MAX_SECONDS || $msgs >= Stream::MAX_MESSAGES) {
        $end('cap', 'Paused after ' . (time() - $t0) . ' seconds and ' . $msgs . ' trades to save data credits.');
    }
    // Readers touch the seen file on every poll; nobody watching for 30 seconds ends the session.
    $seen = (int) @file_get_contents($file . '.seen');
    if ($seen && time() - $seen > 30) {
        $end('idle', 'Stopped: nobody was watching.');
    }
    $f = Stream::frame();
    if ($f === null) {
        if (feof(Stream::$fp)) {
            $end('error', 'The CoinGecko stream closed. Resume to reconnect.');
        }
        if (time() - $lastSave >= 5) {
            $save();
            $lastSave = time();
        }
        continue;
    }
    list($op, $payload) = $f;
    if ($op === 9) {
        Stream::send($payload, 0xA);
        continue;
    }
    if ($op === 8) {
        $end('error', 'The CoinGecko stream closed. Resume to reconnect.');
    }
    if ($op !== 1) {
        continue;
    }
    $d = json_decode($payload, true);
    if (!is_array($d)) {
        continue;
    }
    if (isset($d['type']) && $d['type'] === 'welcome') {
        Stream::send(json_encode(array('command' => 'subscribe', 'identifier' => $id)));
    } elseif (isset($d['type']) && $d['type'] === 'confirm_subscription' && !$subscribed) {
        Stream::send(json_encode(array('command' => 'message', 'identifier' => $id, 'data' => json_encode(array('network_id:pool_addresses' => array('solana:' . $pool), 'action' => 'set_pools')))));
        $subscribed = true;
    } elseif (isset($d['code']) && (int) $d['code'] === 2000) {
        $state['state'] = 'live';
        $save();
        $lastSave = time();
    } elseif (isset($d['c']) && $d['c'] === 'G2') {
        $msgs++;
        if ($msgs % 10 === 1) {
            try {
                Budget::take(1, 'websocket OnchainTrade');
            } catch (BudgetError $e) {
                $end('budget', $e->getMessage());
            }
        }
        $state['seq']++;
        $state['trades'][] = array(
            'seq' => $state['seq'],
            'ts' => isset($d['t']) ? (int) floor($d['t'] / 1000) : time(),
            'side' => isset($d['ty']) ? ($d['ty'] === 'b' ? 'buy' : 'sell') : null,
            'usd' => isset($d['vo']) ? (float) $d['vo'] : null,
            'price' => isset($d['pu']) ? (float) $d['pu'] : null,
            'tokens' => isset($d['to']) ? (float) $d['to'] : null,
            'wallet' => isset($d['txf']) ? $d['txf'] : null,
            'tx' => isset($d['tx']) ? $d['tx'] : null,
        );
        if (count($state['trades']) > 300) {
            $state['trades'] = array_slice($state['trades'], -300);
        }
        $save();
        $lastSave = time();
    }
}
