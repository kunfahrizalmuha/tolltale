<?php
// Per-visitor limits. Every web request that would spend something the whole site shares (CoinGecko calls,
// Jupiter calls, Solana sends, MCP messages, live tapes, Telegram link calls) first takes from its visitor's own
// bucket, so one visitor, or one page that makes its visitors call Tolltale, cannot use up what everyone shares.
// Background jobs (warm, alerts, the CLI) are not web requests and are not limited here.

class Limit
{
    /** name => array(units allowed per window, window in seconds, what the visitor is told) */
    private static $rules = array(
        'cg' => array(300, 600, 'new CoinGecko lookups'),
        'cgday' => array(1500, 86400, 'new CoinGecko lookups today'),
        'jup' => array(300, 600, 'new Jupiter quotes'),
        'send' => array(40, 600, 'transactions simulated or sent'),
        'mcp' => array(120, 600, 'MCP calls'),
        'live' => array(10, 600, 'new live tapes'),
        'tg' => array(30, 600, 'Telegram link calls'),
        'rpc' => array(600, 600, 'Solana node reads'),
    );

    public static function web()
    {
        return PHP_SAPI !== 'cli';
    }

    /**
     * The operator's own requests: one carrying the server's cron secret (16+ characters) in X-Cron-Secret, or one made
     * on the machine itself (loopback, with no proxy header at all), which is the person running this copy. A tunnel or
     * a proxy always adds a forwarding header, so visitors that come through one never count as the operator.
     */
    public static function trusted()
    {
        $want = (string) tt_env('CRON_SECRET');
        $got = isset($_SERVER['HTTP_X_CRON_SECRET']) ? (string) $_SERVER['HTTP_X_CRON_SECRET'] : '';
        if (strlen($want) >= 16 && $want !== 'change-me-to-a-long-random-string' && $got !== '' && hash_equals($want, $got)) {
            return true;
        }
        $remote = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '';
        if ($remote !== '127.0.0.1' && $remote !== '::1') {
            return false;
        }
        foreach (array('HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'HTTP_CF_CONNECTING_IP', 'HTTP_FORWARDED', 'HTTP_X_FORWARDED_HOST', 'HTTP_CF_RAY') as $h) {
            if (!empty($_SERVER[$h])) {
                return false;
            }
        }
        return true;
    }

    /**
     * The visitor's address. A request from the internet straight to the server is its own REMOTE_ADDR. Behind the
     * host's proxy (REMOTE_ADDR internal: private, loopback or 100.64.0.0/10), the address comes from the one header
     * that proxy sets itself, named in TT_CLIENT_IP_HEADER: X-Real-IP on Railway, whose edge drops any X-Real-IP or
     * X-Forwarded-For a client sends (checked on the live site), CF-Connecting-IP behind Cloudflare. Without that
     * setting it falls back to the right-most public entry of X-Forwarded-For. A client can never pick its own bucket.
     */
    public static function ip()
    {
        $remote = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '';
        if ($remote !== '' && !self::isPrivate($remote)) {
            return $remote;
        }
        $hdr = trim((string) tt_env('TT_CLIENT_IP_HEADER'));
        // X-Forwarded-For is refused here: its first entry is whatever the client wrote on most proxies.
        if ($hdr !== '' && preg_match('/^[A-Za-z0-9-]{1,40}$/', $hdr) && strcasecmp($hdr, 'X-Forwarded-For') !== 0) {
            $key = 'HTTP_' . strtoupper(str_replace('-', '_', $hdr));
            $v = isset($_SERVER[$key]) ? trim(explode(',', (string) $_SERVER[$key])[0]) : '';
            if (filter_var($v, FILTER_VALIDATE_IP)) {
                return $v;
            }
        }
        $xff = isset($_SERVER['HTTP_X_FORWARDED_FOR']) ? (string) $_SERVER['HTTP_X_FORWARDED_FOR'] : '';
        $hops = array_reverse(array_filter(array_map('trim', explode(',', $xff))));
        foreach ($hops as $h) {
            if (filter_var($h, FILTER_VALIDATE_IP) && !self::isPrivate($h)) {
                return $h;
            }
        }
        return $remote !== '' ? $remote : 'unknown';
    }

    /**
     * The bucket a visitor counts against: the address, with an IPv4 address written as IPv6 (::ffff:1.2.3.4) folded
     * back to IPv4, and an IPv6 address cut to its /64 network, because one home or one server holds a whole /64 and
     * could otherwise take a new bucket for every request.
     */
    public static function bucket()
    {
        $ip = self::ip();
        if (stripos($ip, '::ffff:') === 0 && filter_var(substr($ip, 7), FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return substr($ip, 7);
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $bin = @inet_pton($ip);
            if ($bin !== false && strlen($bin) === 16) {
                return bin2hex(substr($bin, 0, 8)) . '::/64';
            }
        }
        return $ip;
    }

    public static function isPrivate($ip)
    {
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            return true;
        }
        if (stripos($ip, '::ffff:') === 0 && filter_var(substr($ip, 7), FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $ip = substr($ip, 7);
        }
        // 100.64.0.0/10 (shared address space, RFC 6598) is where Railway's proxy reaches the container from; PHP's
        // filters do not count it as private.
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && (ip2long($ip) & 0xFFC00000) === (ip2long('100.64.0.0') & 0xFFC00000)) {
            return true;
        }
        return !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
    }

    /** Throws RateLimited when the visitor's bucket for $name has no room for $n more units; takes nothing. */
    public static function room($name, $n = 1)
    {
        self::take($name, $n, false);
    }

    /** Takes $n units from the visitor's bucket for $name; throws RateLimited when the bucket is empty. */
    public static function take($name, $n = 1, $charge = true)
    {
        if (!self::web() || $n <= 0 || !isset(self::$rules[$name]) || self::trusted()) {
            return;
        }
        list($max, $win, $what) = self::$rules[$name];
        $dir = TT_DATA . '/limits';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $slot = (int) floor(time() / $win);
        $fp = @fopen($dir . '/' . $name . '-' . md5(self::bucket()) . '.json', 'c+');
        if (!$fp) {
            throw new RateLimited('Tolltale cannot check its limits right now. Try again in a few minutes.');
        }
        flock($fp, LOCK_EX);
        $d = json_decode((string) stream_get_contents($fp), true);
        if (!is_array($d) || !isset($d['s']) || $d['s'] !== $slot) {
            $d = array('s' => $slot, 'n' => 0);
        }
        if ($d['n'] + $n > $max) {
            flock($fp, LOCK_UN);
            fclose($fp);
            $mins = max(1, (int) ceil((($slot + 1) * $win - time()) / 60));
            if ($win > 3600) {
                // A daily share: the wait is hours, so say so in hours.
                $hours = max(1, (int) round($mins / 60));
                throw new RateLimited('Your address has used its share of ' . $what . '. Pages already loaded stay correct; try again in about ' . $hours . ' hour' . ($hours > 1 ? 's' : '') . '.');
            }
            throw new RateLimited('Too many ' . $what . ' from your address in the last few minutes. Pages already loaded stay correct; try again in about ' . $mins . ' minute' . ($mins > 1 ? 's' : '') . '.');
        }
        if (!$charge) {
            flock($fp, LOCK_UN);
            fclose($fp);
            return;
        }
        $d['n'] += $n;
        ftruncate($fp, 0);
        rewind($fp);
        if (fwrite($fp, json_encode($d)) === false) {
            flock($fp, LOCK_UN);
            fclose($fp);
            throw new RateLimited('Tolltale cannot check its limits right now. Try again in a few minutes.');
        }
        flock($fp, LOCK_UN);
        fclose($fp);
    }

    /** Deletes buckets from earlier windows (run by the warm job). */
    public static function prune()
    {
        $n = 0;
        foreach ((array) glob(TT_DATA . '/limits/*.json') as $f) {
            if (is_file($f) && time() - (int) @filemtime($f) > 90000) {
                $n += @unlink($f) ? 1 : 0;
            }
        }
        return $n;
    }
}
