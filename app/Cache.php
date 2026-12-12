<?php
// File cache with freshness and stale fallback. Values are JSON encoded. Each file's modification time is set to
// when the entry stops being useful (its TTL or its stale window), so prune() can delete every expired file without
// reading it: a quote kept for 40 seconds no longer sits on the disk for weeks.

class Cache
{
    private static function file($key)
    {
        $h = md5($key);
        $dir = TT_DATA . '/cache/' . substr($h, 0, 2);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        return $dir . '/' . $h . '.json';
    }

    /** Returns array('t' => savedAt, 'v' => value) or null. */
    public static function read($key)
    {
        $f = self::file($key);
        if (!is_file($f)) {
            return null;
        }
        $raw = @file_get_contents($f);
        if ($raw === false || $raw === '') {
            return null;
        }
        $d = json_decode($raw, true);
        return is_array($d) && array_key_exists('v', $d) ? $d : null;
    }

    public static function get($key, $ttl)
    {
        $d = self::read($key);
        if ($d !== null && (time() - $d['t']) < $ttl) {
            return $d['v'];
        }
        return null;
    }

    public static function age($key)
    {
        $d = self::read($key);
        return $d === null ? null : time() - $d['t'];
    }

    public static function forget($key)
    {
        $f = self::file($key);
        if (is_file($f)) {
            @unlink($f);
        }
    }

    /** True while the data folder has room; below 32 MB free, the cache stops writing so counters and state still fit. */
    public static function roomy()
    {
        $free = @disk_free_space(TT_DATA);
        return $free === false || $free > 32 * 1048576;
    }

    /** Stores a value; $keep is how many seconds it can still be of use (fresh or as a stale fallback). */
    public static function put($key, $value, $keep = 86400)
    {
        if (!self::roomy()) {
            return;
        }
        $f = self::file($key);
        $tmp = $f . '.' . getmypid() . '.tmp';
        $json = json_encode(array('t' => time(), 'v' => $value), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
        if (@file_put_contents($tmp, $json) !== false) {
            if (!@rename($tmp, $f)) {
                @copy($tmp, $f);
                @unlink($tmp);
            }
            @touch($f, time() + max(60, (int) $keep));
        }
    }

    /**
     * Deletes expired entries (modification time in the past), lock files left for six hours, stray temporary files,
     * share cards older than a day, finished live tapes and spent rate limit buckets, and keeps the app log under
     * 5 MB. Run by the warm job every 10 minutes. Returns the number of files removed.
     */
    public static function prune()
    {
        clearstatcache();
        $n = 0;
        $now = time();
        foreach ((array) glob(TT_DATA . '/cache/*', GLOB_ONLYDIR) as $dir) {
            foreach ((array) glob($dir . '/*') as $f) {
                $mt = (int) @filemtime($f);
                // Lock files are the empty ones (Cache::remember opens them only to hold a lock); an entry's mtime is
                // its expiry; a .tmp file is a write that never finished.
                $empty = (int) @filesize($f) === 0;
                $tmp = substr($f, -4) === '.tmp';
                if (($empty && $now - $mt > 21600) || ($tmp && $now - $mt > 3600) || (!$empty && !$tmp && $mt < $now)) {
                    $n += @unlink($f) ? 1 : 0;
                }
            }
        }
        foreach ((array) glob(TT_DATA . '/og/*.png') as $f) {
            if ($now - (int) @filemtime($f) > 86400) {
                $n += @unlink($f) ? 1 : 0;
            }
        }
        $log = TT_DATA . '/app.log';
        if (is_file($log) && @filesize($log) > 5 * 1048576) {
            $fp = @fopen($log, 'r');
            if ($fp) {
                fseek($fp, -1048576, SEEK_END);
                $tail = stream_get_contents($fp);
                fclose($fp);
                @file_put_contents($log, substr($tail, (int) strpos($tail, "\n") + 1), LOCK_EX);
            }
        }
        foreach ((array) glob(TT_DATA . '/live/*.json*') as $f) {
            if (is_file($f) && $now - (int) @filemtime($f) > 86400) {
                $n += @unlink($f) ? 1 : 0;
            }
        }
        return $n + Limit::prune();
    }

    /**
     * Fresh value, or compute it. On failure, falls back to a stale value when one exists.
     * A per-key lock stops many visitors from computing the same thing at once.
     */
    public static function remember($key, $ttl, $fn, $staleMax = 86400)
    {
        $d = self::read($key);
        if ($d !== null && (time() - $d['t']) < $ttl) {
            return $d['v'];
        }
        $lockFile = self::file('lock:' . $key);
        $fp = @fopen($lockFile, 'c');
        if ($fp) {
            // Wait up to ~50s for another worker that is computing the same key (as long as a web request waits for
            // Jupiter), so a second visitor of the same token gets the first one's answer instead of spending its own
            // Jupiter calls on the same quotes.
            $waited = 0;
            while (!flock($fp, LOCK_EX | LOCK_NB)) {
                usleep(200000);
                $waited += 200;
                if ($waited > 50000) {
                    break;
                }
            }
            $d2 = self::read($key);
            if ($d2 !== null && (time() - $d2['t']) < $ttl) {
                flock($fp, LOCK_UN);
                fclose($fp);
                return $d2['v'];
            }
        }
        try {
            $v = call_user_func($fn);
            self::put($key, $v, max($ttl, $staleMax) + 600);
            return $v;
        } catch (Exception $e) {
            if ($d !== null && (time() - $d['t']) < $staleMax) {
                return $d['v'];
            }
            throw $e;
        } finally {
            if ($fp) {
                flock($fp, LOCK_UN);
                fclose($fp);
            }
        }
    }
}
