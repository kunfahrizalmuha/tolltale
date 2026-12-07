<?php
// File cache with freshness and stale fallback. Values are JSON encoded.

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

    public static function put($key, $value)
    {
        $f = self::file($key);
        $tmp = $f . '.' . getmypid() . '.tmp';
        $json = json_encode(array('t' => time(), 'v' => $value), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
        if (@file_put_contents($tmp, $json) !== false) {
            if (!@rename($tmp, $f)) {
                @copy($tmp, $f);
                @unlink($tmp);
            }
        }
    }

    /**
     * Deletes empty lock files older than an hour and cache entries untouched for 35 days (longer than any TTL), so random
     * lookups cannot fill the disk over time. Run by the warm job. Returns the number of files removed.
     */
    public static function prune()
    {
        $n = 0;
        $now = time();
        foreach ((array) glob(TT_DATA . '/cache/*', GLOB_ONLYDIR) as $dir) {
            foreach ((array) glob($dir . '/*') as $f) {
                $age = $now - (int) @filemtime($f);
                // Lock files are the empty ones (Cache::remember opens them only to hold a lock).
                if (($age > 3600 && (int) @filesize($f) === 0) || $age > 35 * 86400) {
                    $n += @unlink($f) ? 1 : 0;
                }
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
            // Wait up to ~25s for another worker that is computing the same key.
            $waited = 0;
            while (!flock($fp, LOCK_EX | LOCK_NB)) {
                usleep(200000);
                $waited += 200;
                if ($waited > 25000) {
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
            self::put($key, $v);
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
