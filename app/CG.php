<?php
// CoinGecko API client. Every response is cached; misses count against the daily budget.

class CG
{
    public static $errors = array();
    /** Per request key: how long its answer stays of use on disk (twice its TTL, at least a day, as a stale fallback). */
    private static $keep = array();

    public static function isPro()
    {
        return strtolower(tt_env('COINGECKO_PLAN', 'pro')) !== 'demo';
    }

    public static function url($path, $params = array())
    {
        $base = self::isPro() ? 'https://pro-api.coingecko.com/api/v3' : 'https://api.coingecko.com/api/v3';
        $q = $params ? ('?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986)) : '';
        return $base . $path . $q;
    }

    private static function headers()
    {
        $key = tt_env('COINGECKO_API_KEY');
        return array((self::isPro() ? 'x-cg-pro-api-key: ' : 'x-cg-demo-api-key: ') . $key);
    }

    /** One call. Returns decoded JSON, or null for a 404. Throws on other failures (after stale fallback). */
    public static function get($path, $params = array(), $ttl = 60)
    {
        $url = self::url($path, $params);
        $key = 'cg:' . $url;
        $label = Budget::label($path);
        $v = Cache::remember($key, $ttl, function () use ($url, $label) {
            Budget::take(1, $label);
            list($status, $body, $err) = Http::request(array('url' => $url, 'headers' => CG::headersPublic(), 'timeout' => 20));
            if ($status === 429) {
                usleep(1200000);
                Budget::take(1, $label);
                list($status, $body, $err) = Http::request(array('url' => $url, 'headers' => CG::headersPublic(), 'timeout' => 20));
            }
            if ($status === 404) {
                return array('__missing' => true);
            }
            if ($status < 200 || $status >= 300) {
                throw new UpstreamError('CoinGecko returned HTTP ' . $status . ($err ? ' (' . $err . ')' : ''), $status);
            }
            $d = json_decode($body, true);
            if (!is_array($d)) {
                throw new UpstreamError('CoinGecko returned an unreadable answer.');
            }
            return $d;
        });
        if (is_array($v) && isset($v['__missing'])) {
            return null;
        }
        return $v;
    }

    public static function headersPublic()
    {
        return self::headers();
    }

    /**
     * Many calls in parallel. $specs: key => array(path, params, ttl).
     * Returns key => decoded JSON or null (missing or failed; see CG::$errors[key]).
     */
    public static function many($specs, $concurrency = 8)
    {
        $out = array();
        $todo = array();
        $labels = array();
        foreach ($specs as $k => $s) {
            $labels[$k] = Budget::label($s[0]);
            $url = self::url($s[0], isset($s[1]) ? $s[1] : array());
            $ttl = isset($s[2]) ? $s[2] : 60;
            self::$keep[$k] = max(86400, 2 * (int) $ttl);
            unset(self::$errors[$k]);
            $hit = Cache::get('cg:' . $url, $ttl);
            if ($hit !== null) {
                $out[$k] = isset($hit['__missing']) ? null : $hit;
            } else {
                $todo[$k] = $url;
            }
        }
        if (!$todo) {
            return $out;
        }
        $byLabel = array();
        foreach ($todo as $k => $url) {
            $byLabel[$labels[$k]] = (isset($byLabel[$labels[$k]]) ? $byLabel[$labels[$k]] : 0) + 1;
        }
        foreach ($byLabel as $l => $n) {
            Budget::take($n, $l);
        }
        $reqs = array();
        foreach ($todo as $k => $url) {
            $reqs[$k] = array('url' => $url, 'headers' => self::headers(), 'timeout' => 25);
        }
        $res = Http::multi($reqs, $concurrency);
        $retry = array();
        foreach ($todo as $k => $url) {
            list($status, $body) = isset($res[$k]) ? $res[$k] : array(0, '');
            if ($status === 429) {
                $retry[$k] = $reqs[$k];
                continue;
            }
            $out[$k] = self::settle($k, $url, $status, $body);
        }
        if ($retry) {
            usleep(1500000);
            foreach ($retry as $k => $r) {
                Budget::take(1, $labels[$k]);
            }
            $res2 = Http::multi($retry, 4);
            foreach ($retry as $k => $r) {
                list($status, $body) = isset($res2[$k]) ? $res2[$k] : array(0, '');
                $out[$k] = self::settle($k, $todo[$k], $status, $body);
            }
        }
        return $out;
    }

    private static function settle($k, $url, $status, $body)
    {
        if ($status === 404) {
            Cache::put('cg:' . $url, array('__missing' => true), 86400);
            return null;
        }
        if ($status >= 200 && $status < 300) {
            $d = json_decode($body, true);
            if (is_array($d)) {
                Cache::put('cg:' . $url, $d, isset(self::$keep[$k]) ? self::$keep[$k] : 86400);
                return $d;
            }
        }
        // Fall back to a stale copy if there is one.
        $stale = Cache::read('cg:' . $url);
        if ($stale !== null && !isset($stale['v']['__missing'])) {
            return $stale['v'];
        }
        self::$errors[$k] = 'HTTP ' . $status;
        return null;
    }
}
