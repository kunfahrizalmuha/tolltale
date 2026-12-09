<?php
// Live tape: CoinGecko's WebSocket (OnchainTrade, channel G2) relayed to the browser as server-sent events.
// The API key stays on the server. Each WebSocket message costs 0.1 CoinGecko credit, so a session is capped in
// time and messages, counted against the daily budget, and only a few run at once.

class Stream
{
    const HOST = 'stream.coingecko.com';
    const MAX_SECONDS = 180;
    const MAX_MESSAGES = 900;
    const MAX_SESSIONS = 6;

    public static $fp = null;

    /** Relays live trades of one pool until the browser leaves, the time or message cap is hit, or the budget runs out. */
    public static function pool($pool, $mint)
    {
        if (!tt_is_address($pool)) {
            tt_json(array('error' => 'Bad pool address.'), 422);
        }
        Limit::take('live');
        Budget::$scope = 'live';
        @set_time_limit(self::MAX_SECONDS + 30);
        // The loop checks connection_aborted() itself, so the socket and the session slot are always released.
        ignore_user_abort(true);
        if (function_exists('apache_setenv')) {
            @apache_setenv('no-gzip', '1');
        }
        @ini_set('zlib.output_compression', '0');
        while (ob_get_level() > 0) {
            ob_end_flush();
        }
        header('Content-Type: text/event-stream; charset=utf-8');
        header('Cache-Control: no-cache, no-transform');
        header('X-Accel-Buffering: no');
        header('Connection: keep-alive');
        echo ":" . str_repeat(' ', 2048) . "\n\n"; // pushes past proxy buffers so the stream starts at once
        flush();

        $slot = self::claim();
        if ($slot === null) {
            self::event('end', array('reason' => 'busy', 'message' => 'Six live tapes are already open on this server. Try again in a minute.'));
            return;
        }
        try {
            if (Budget::used() >= Budget::cap()) {
                self::event('end', array('reason' => 'budget', 'message' => 'Today\'s CoinGecko budget is used up. The tape resumes at 00:00 UTC.'));
                return;
            }
            if (!self::connect()) {
                self::event('end', array('reason' => 'error', 'message' => 'Could not reach the CoinGecko stream. Try again shortly.'));
                return;
            }
            $id = json_encode(array('channel' => 'OnchainTrade'));
            $t0 = time();
            $msgs = 0;
            $credits = 0;
            $subscribed = false;
            $lastBeat = time();
            $lastSeenCheck = time();
            self::event('status', array('state' => 'connecting', 'pool' => $pool, 'session' => $slot));
            while (true) {
                if (connection_aborted()) {
                    break;
                }
                // The page pings every 10 seconds while it is open; a closed tab goes quiet and the stream stops.
                if (time() - $lastSeenCheck >= 5) {
                    $lastSeenCheck = time();
                    if (time() - self::seen($slot) > 30) {
                        break;
                    }
                }
                if (time() - $t0 >= self::MAX_SECONDS || $msgs >= self::MAX_MESSAGES) {
                    self::event('end', array('reason' => 'cap', 'message' => 'Paused after ' . (time() - $t0) . ' seconds and ' . $msgs . ' trades to save data credits.', 'trades' => $msgs));
                    break;
                }
                $f = self::frame();
                if ($f === null) {
                    // A quiet pool: keep the browser connection alive.
                    if (time() - $lastBeat >= 10) {
                        echo ": beat\n\n";
                        flush();
                        $lastBeat = time();
                    }
                    if (feof(self::$fp)) {
                        self::event('end', array('reason' => 'error', 'message' => 'The CoinGecko stream closed. Resume to reconnect.'));
                        break;
                    }
                    continue;
                }
                list($op, $payload) = $f;
                if ($op === 9) {
                    self::send($payload, 0xA); // pong
                    continue;
                }
                if ($op === 8) {
                    self::event('end', array('reason' => 'error', 'message' => 'The CoinGecko stream closed. Resume to reconnect.'));
                    break;
                }
                if ($op !== 1) {
                    continue;
                }
                $d = json_decode($payload, true);
                if (!is_array($d)) {
                    continue;
                }
                if (isset($d['type']) && $d['type'] === 'welcome') {
                    self::send(json_encode(array('command' => 'subscribe', 'identifier' => $id)));
                } elseif (isset($d['type']) && $d['type'] === 'confirm_subscription' && !$subscribed) {
                    self::send(json_encode(array('command' => 'message', 'identifier' => $id, 'data' => json_encode(array('network_id:pool_addresses' => array('solana:' . $pool), 'action' => 'set_pools')))));
                    $subscribed = true;
                } elseif (isset($d['code']) && (int) $d['code'] === 2000) {
                    self::event('status', array('state' => 'live', 'pool' => $pool, 'max' => self::MAX_SECONDS));
                } elseif (isset($d['c']) && $d['c'] === 'G2') {
                    $msgs++;
                    // 0.1 credit per message: one budget unit for every ten.
                    if ($msgs % 10 === 1) {
                        try {
                            Budget::take(1, 'websocket OnchainTrade');
                            $credits++;
                        } catch (BudgetError $e) {
                            self::event('end', array('reason' => 'budget', 'message' => $e->getMessage()));
                            break;
                        }
                    }
                    self::event('trade', array(
                        'ts' => isset($d['t']) ? (int) floor($d['t'] / 1000) : time(),
                        'side' => isset($d['ty']) ? ($d['ty'] === 'b' ? 'buy' : 'sell') : null,
                        'usd' => isset($d['vo']) ? (float) $d['vo'] : null,
                        'price' => isset($d['pu']) ? (float) $d['pu'] : null,
                        'tokens' => isset($d['to']) ? (float) $d['to'] : null,
                        'wallet' => isset($d['txf']) ? $d['txf'] : null,
                        'tx' => isset($d['tx']) ? $d['tx'] : null,
                    ));
                }
                if (time() - $lastBeat >= 10) {
                    echo ": beat\n\n";
                    flush();
                    $lastBeat = time();
                }
            }
        } finally {
            if (self::$fp) {
                @fclose(self::$fp);
            }
            self::release($slot);
        }
    }

    public static function event($name, $data)
    {
        echo 'event: ' . $name . "\n" . 'data: ' . json_encode($data) . "\n\n";
        flush();
    }

    public static function connect()
    {
        $ctx = stream_context_create(array('ssl' => array('verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true, 'peer_name' => self::HOST)));
        $fp = @stream_socket_client('ssl://' . self::HOST . ':443', $errno, $err, 10, STREAM_CLIENT_CONNECT, $ctx);
        if (!$fp) {
            return false;
        }
        $key = base64_encode(random_bytes(16));
        fwrite($fp, "GET /v1 HTTP/1.1\r\nHost: " . self::HOST . "\r\nUpgrade: websocket\r\nConnection: Upgrade\r\nSec-WebSocket-Key: " . $key .
            "\r\nSec-WebSocket-Version: 13\r\nx-cg-pro-api-key: " . tt_env('COINGECKO_API_KEY') . "\r\n\r\n");
        stream_set_timeout($fp, 10);
        $status = fgets($fp);
        if ($status === false || strpos($status, ' 101 ') === false) {
            fclose($fp);
            return false;
        }
        while (($line = fgets($fp)) !== false) {
            if ($line === "\r\n") {
                break;
            }
        }
        // Short reads so the loop can notice a closed browser tab and send heartbeats.
        stream_set_timeout($fp, 2);
        self::$fp = $fp;
        return true;
    }

    /** One client frame (always masked, as the protocol requires). */
    public static function send($text, $opcode = 0x1)
    {
        $len = strlen($text);
        $mask = random_bytes(4);
        $h = chr(0x80 | $opcode);
        if ($len < 126) {
            $h .= chr(0x80 | $len);
        } elseif ($len < 65536) {
            $h .= chr(0x80 | 126) . pack('n', $len);
        } else {
            $h .= chr(0x80 | 127) . pack('J', $len);
        }
        $m = '';
        for ($i = 0; $i < $len; $i++) {
            $m .= $text[$i] ^ $mask[$i % 4];
        }
        fwrite(self::$fp, $h . $mask . $m);
    }

    private static function read($n)
    {
        $b = '';
        $tries = 0;
        while (strlen($b) < $n) {
            $c = fread(self::$fp, $n - strlen($b));
            if ($c === '' || $c === false) {
                $meta = stream_get_meta_data(self::$fp);
                if (feof(self::$fp) || ($meta['timed_out'] && ($b === '' || ++$tries > 5))) {
                    return $b === '' ? null : $b;
                }
                continue;
            }
            $b .= $c;
        }
        return $b;
    }

    /** Next server frame as array(opcode, payload), or null when nothing arrived in time. */
    public static function frame()
    {
        $h = self::read(2);
        if ($h === null || strlen($h) < 2) {
            return null;
        }
        $op = ord($h[0]) & 0x0f;
        $len = ord($h[1]) & 0x7f;
        if ($len === 126) {
            $x = unpack('n', self::read(2));
            $len = $x[1];
        } elseif ($len === 127) {
            $x = unpack('J', self::read(8));
            $len = $x[1];
        }
        $p = $len ? (string) self::read($len) : '';
        return array($op, $p);
    }

    /** A session slot (file lock), so at most MAX_SESSIONS of the plan's 10 sockets are used at once. */
    private static function claim()
    {
        $file = TT_DATA . '/ws-sessions.json';
        $fp = @fopen($file, 'c+');
        if (!$fp) {
            return 'x';
        }
        flock($fp, LOCK_EX);
        $d = json_decode((string) stream_get_contents($fp), true);
        $d = is_array($d) ? $d : array();
        $now = time();
        foreach ($d as $k => $t) {
            if ($now - $t > 45) {
                unset($d[$k]); // not pinged lately: that page is gone
            }
        }
        $slot = null;
        if (count($d) < self::MAX_SESSIONS) {
            $slot = bin2hex(random_bytes(6));
            $d[$slot] = $now;
        }
        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, json_encode($d));
        flock($fp, LOCK_UN);
        fclose($fp);
        return $slot;
    }

    /**
     * Polling fallback for hosts that cannot stream (a Cloudflare quick tunnel holds server-sent events back): one
     * collector process per pool keeps the WebSocket and writes trades to a file; each poll returns the trades after
     * $since and marks the pool as watched. Several viewers of one pool share one socket.
     */
    public static function poll($pool, $since, $resume)
    {
        if (!tt_is_address($pool)) {
            tt_json(array('error' => 'Bad pool address.'), 422);
        }
        $dir = TT_DATA . '/live';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $file = $dir . '/' . $pool . '.json';
        $s = json_decode((string) @file_get_contents($file), true);
        $alive = is_array($s) && $s['state'] !== 'ended' && time() - (int) $s['beat'] <= 15;
        if (!$alive && (!is_array($s) || $s['state'] !== 'ended' || $resume || time() - (int) $s['beat'] > 600)) {
            $lock = $file . '.lock';
            if (time() - (int) @file_get_contents($lock) > 20) {
                // A new collector process: it counts against the visitor, and the count of running collectors and the
                // claim of a new one happen under one lock, so parallel requests cannot start more than MAX_SESSIONS.
                Limit::take('live');
                $gl = @fopen($dir . '/spawn.lock', 'c');
                if ($gl) {
                    flock($gl, LOCK_EX);
                }
                // Another request may have started this pool's collector while this one waited for the lock.
                if (time() - (int) @file_get_contents($lock) <= 20) {
                    if ($gl) {
                        flock($gl, LOCK_UN);
                        fclose($gl);
                    }
                    tt_json(array('state' => 'connecting', 'trades' => array(), 'seq' => is_array($s) ? (int) $s['seq'] : 0));
                }
                $running = 0;
                foreach ((array) glob($dir . '/*.json') as $f) {
                    $x = json_decode((string) @file_get_contents($f), true);
                    if (is_array($x) && $x['state'] !== 'ended' && time() - (int) $x['beat'] <= 15) {
                        $running++;
                    }
                }
                if ($running >= self::MAX_SESSIONS) {
                    if ($gl) {
                        flock($gl, LOCK_UN);
                        fclose($gl);
                    }
                    tt_json(array('state' => 'ended', 'reason' => 'busy', 'message' => 'Six live tapes are already open on this server. Try again in a minute.', 'trades' => array(), 'seq' => 0));
                }
                @file_put_contents($lock, (string) time());
                @file_put_contents($file . '.seen', (string) time());
                @file_put_contents($file, json_encode(array('pool' => $pool, 'state' => 'connecting', 'started' => time(), 'beat' => time(), 'seq' => is_array($s) ? (int) $s['seq'] : 0, 'trades' => array())));
                if ($gl) {
                    flock($gl, LOCK_UN);
                    fclose($gl);
                }
                self::spawn($pool);
            }
            tt_json(array('state' => 'connecting', 'trades' => array(), 'seq' => is_array($s) ? (int) $s['seq'] : 0));
        }
        @file_put_contents($file . '.seen', (string) time());
        $since = (int) $since;
        $trades = array_values(array_filter(isset($s['trades']) ? $s['trades'] : array(), function ($t) use ($since) {
            return $t['seq'] > $since;
        }));
        tt_json(array('state' => $s['state'], 'reason' => isset($s['reason']) ? $s['reason'] : null, 'message' => isset($s['message']) ? $s['message'] : null,
            'trades' => $trades, 'seq' => (int) $s['seq'], 'started' => (int) $s['started']));
    }

    /** Starts bin/live-collector.php in the background, on Windows (XAMPP) or Unix. */
    private static function spawn($pool)
    {
        $win = strtoupper(substr(PHP_OS, 0, 3)) === 'WIN';
        $php = tt_env('PHP_CLI');
        if (!$php) {
            $ini = php_ini_loaded_file();
            $php = $ini ? dirname($ini) . DIRECTORY_SEPARATOR . ($win ? 'php.exe' : 'php') : PHP_BINDIR . DIRECTORY_SEPARATOR . 'php';
            if (!is_file($php)) {
                $php = PHP_BINDIR . DIRECTORY_SEPARATOR . ($win ? 'php.exe' : 'php');
            }
        }
        $script = TT_ROOT . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . 'live-collector.php';
        if ($win) {
            pclose(popen('start "" /B "' . $php . '" "' . $script . '" ' . $pool . ' > NUL 2>&1', 'r'));
        } else {
            exec(escapeshellarg($php) . ' ' . escapeshellarg($script) . ' ' . escapeshellarg($pool) . ' > /dev/null 2>&1 &');
        }
    }

    /** The page says it is still watching. */
    public static function ping($slot)
    {
        self::touch($slot, false);
        tt_json(array('ok' => true));
    }

    private static function seen($slot)
    {
        $d = json_decode((string) @file_get_contents(TT_DATA . '/ws-sessions.json'), true);
        return is_array($d) && isset($d[$slot]) ? (int) $d[$slot] : 0;
    }

    private static function touch($slot, $remove)
    {
        if (!preg_match('/^[a-f0-9]{12}$/', (string) $slot)) {
            return;
        }
        $fp = @fopen(TT_DATA . '/ws-sessions.json', 'c+');
        if (!$fp) {
            return;
        }
        flock($fp, LOCK_EX);
        $d = json_decode((string) stream_get_contents($fp), true);
        $d = is_array($d) ? $d : array();
        if ($remove) {
            unset($d[$slot]);
        } elseif (isset($d[$slot])) {
            $d[$slot] = time();
        }
        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, json_encode($d));
        flock($fp, LOCK_UN);
        fclose($fp);
    }

    private static function release($slot)
    {
        $file = TT_DATA . '/ws-sessions.json';
        $fp = @fopen($file, 'c+');
        if (!$fp) {
            return;
        }
        flock($fp, LOCK_EX);
        $d = json_decode((string) stream_get_contents($fp), true);
        $d = is_array($d) ? $d : array();
        unset($d[$slot]);
        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, json_encode($d));
        flock($fp, LOCK_UN);
        fclose($fp);
    }
}
