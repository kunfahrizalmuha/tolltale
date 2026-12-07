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
    );

    public static function web()
    {
        return PHP_SAPI !== 'cli';
    }

    /** The operator's own checks: a request carrying the server's cron secret (16+ characters) in X-Cron-Secret. */
    public static function trusted()
    {
        $want = (string) tt_env('CRON_SECRET');
        $got = isset($_SERVER['HTTP_X_CRON_SECRET']) ? (string) $_SERVER['HTTP_X_CRON_SECRET'] : '';
        return strlen($want) >= 16 && $want !== 'change-me-to-a-long-random-string' && $got !== '' && hash_equals($want, $got);
    }

    /**
     * The visitor's address. Behind a proxy on a private or loopback address (Railway's edge, a Cloudflare tunnel),
     * it is the right-most public entry of X-Forwarded-For: the one that proxy added itself. Entries to its left are
     * whatever the client sent and are ignored, so a forged header cannot reset a limit.
     */
    public static function ip()
    {
        $remote = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '';
        if ($remote !== '' && !self::isPrivate($remote)) {
            return $remote;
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

    public static function isPrivate($ip)
    {
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            return true;
        }
        return !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
    }

    /** Takes $n units from the visitor's bucket for $name; throws RateLimited when the bucket is empty. */
    public static function take($name, $n = 1)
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
        $fp = @fopen($dir . '/' . $name . '-' . md5(self::ip()) . '.json', 'c+');
        if (!$fp) {
            return;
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
            throw new RateLimited('Too many ' . $what . ' from your address in the last few minutes. Pages already loaded stay correct; try again in about ' . $mins . ' minute' . ($mins > 1 ? 's' : '') . '.');
        }
        $d['n'] += $n;
        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, json_encode($d));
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
