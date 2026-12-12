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

    /**
     * What is wrong with the key setup, in words a person setting up a copy can act on, or null when a key is set.
     * Without this a fresh copy showed an empty toll board and "CoinGecko returned HTTP 401".
     */
    public static function setupProblem($status = null)
    {
        $key = trim((string) tt_env('COINGECKO_API_KEY'));
        if ($key === '' || $key === 'your-coingecko-key') {
            return 'No CoinGecko API key is set yet. Copy .env.example to .env and put your key in COINGECKO_API_KEY (a free Demo key works for most pages with COINGECKO_PLAN=demo; Analyst and above use pro). The live site needs nothing: https://tolltale-production.up.railway.app';
        }
        if ($status === 401 || $status === 403) {
            return 'CoinGecko refused the API key (HTTP ' . $status . '). Check COINGECKO_API_KEY in .env, and COINGECKO_PLAN: demo for a free Demo key, pro for Analyst and above.';
        }
        return null;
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
        if (($why = self::setupProblem()) !== null && Cache::get('cg:' . $url, $ttl) === null) {
            throw new UpstreamError($why, 401);
        }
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
                $why = CG::setupProblem($status);
                throw new UpstreamError($why !== null ? $why : 'CoinGecko returned HTTP ' . $status . ($err ? ' (' . $err . ')' : ''), $status);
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
        if (($why = self::setupProblem()) !== null) {
            throw new UpstreamError($why, 401);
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
        // Every call refused for the key: say so, instead of an empty page.
        $refused = array_filter($res, function ($r) { return isset($r[0]) && ($r[0] === 401 || $r[0] === 403); });
        if ($refused && count($refused) === count($todo) && !array_filter($out)) {
            $first = reset($refused);
            throw new UpstreamError(self::setupProblem($first[0]), $first[0]);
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
