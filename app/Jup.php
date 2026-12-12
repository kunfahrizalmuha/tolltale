<?php
// Jupiter swap API: live quotes and swap transactions. Free lite endpoint, no key needed.

class Jup
{
    public static function base()
    {
        return rtrim(tt_env('JUPITER_BASE', 'https://lite-api.jup.ag'), '/');
    }

    /** The API key header when one is set (api.jup.ag); none for the keyless lite-api. */
    public static function headers()
    {
        $k = tt_env('JUPITER_API_KEY');
        return $k !== '' ? array('x-api-key: ' . $k) : array();
    }

    public static function quoteUrl($in, $out, $amount, $slippageBps = 50, $extra = array())
    {
        return self::base() . '/swap/v1/quote?' . http_build_query(array(
            'inputMint' => $in,
            'outputMint' => $out,
            'amount' => (string) $amount,
            'slippageBps' => (int) $slippageBps,
            'swapMode' => 'ExactIn',
            'restrictIntermediateTokens' => 'true',
        ) + $extra);
    }

    /**
     * Parallel quotes. $specs: key => array(inputMint, outputMint, amountRaw[, slippageBps]).
     * Returns key => array('ok' => bool, 'q' => quote, 'error' => string).
     */
    public static function quotes($specs, $ttl = 40)
    {
        $out = array();
        $reqs = array();
        foreach ($specs as $k => $s) {
            $amount = self::intString($s[2]);
            if ($amount === '0') {
                $out[$k] = array('ok' => false, 'error' => 'Amount too small to quote.');
                continue;
            }
            $url = self::quoteUrl($s[0], $s[1], $amount, isset($s[3]) ? $s[3] : 50, isset($s[4]) ? $s[4] : array());
            $hit = Cache::get('jq:' . $url, $ttl);
            if ($hit !== null) {
                $out[$k] = $hit;
            } else {
                $reqs[$k] = array('url' => $url, 'headers' => self::headers(), 'timeout' => 12);
            }
        }
        // Web requests wait at most 45 seconds for quota; the background warm job may wait out whole minutes.
        $deadline = time() + (PHP_SAPI === 'cli' ? 180 : 45);
        while ($reqs) {
            // Share Jupiter's per-minute allowance across every PHP worker.
            $granted = self::acquire(count($reqs), $deadline);
            if ($granted === 0) {
                foreach ($reqs as $k => $r) {
                    $out[$k] = array('ok' => false, 'error' => 'Jupiter is rate limiting right now. Try again in a minute.', 'rate' => true);
                }
                break;
            }
            $batch = array_slice($reqs, 0, $granted, true);
            $reqs = array_slice($reqs, $granted, null, true);
            $res = Http::multi($batch, 6);
            $retry = array();
            foreach ($batch as $k => $r) {
                list($status, $body) = isset($res[$k]) ? $res[$k] : array(0, '');
                if ($status === 429 || $status === 0) {
                    $retry[$k] = $r;
                    continue;
                }
                $out[$k] = self::settle($r['url'], $status, $body);
            }
            // One slower retry for rate limits and dropped connections.
            if ($retry) {
                usleep(1200000);
                $g2 = self::acquire(count($retry), $deadline);
                $res2 = $g2 ? Http::multi(array_slice($retry, 0, $g2, true), 3) : array();
                foreach ($retry as $k => $r) {
                    list($status, $body) = isset($res2[$k]) ? $res2[$k] : array(429, '');
                    $out[$k] = self::settle($r['url'], $status, $body);
                }
            }
        }
        return $out;
    }

    /**
     * Takes up to $need request slots in the current one-minute window (file lock, shared by all workers).
     * Waits for the next window when the current one is used up, until $deadline. Returns slots granted.
     */
    /**
     * Set while a request serves a trade (a swap quote, a swap build, an order, a Blink buy). Analytics stop at 85% of
     * each minute; a trade may use the rest, so a visitor can still quote and sign a swap while busy token pages have
     * filled the minute with round trips and exit sizes.
     */
    public static $trade = false;

    public static function acquire($need, $deadline)
    {
        // The visitor needs room for the whole request, but only the slots granted below are counted against them,
        // so a request split over two minutes is not charged twice.
        Limit::room('jup', $need);
        $cap = max(10, (int) tt_env('JUPITER_RPM', '60'));
        if (PHP_SAPI === 'cli') {
            // Background jobs (warm, alerts) use at most 70% of each minute, so visitors always have the rest.
            $cap = max(5, (int) floor($cap * 0.7));
        } elseif (!self::$trade) {
            $cap = max(8, (int) floor($cap * 0.85));
        }
        $file = TT_DATA . '/jupiter-window.json';
        $parked = null;
        try {
            return self::grant($file, $need, $cap, $deadline, $parked);
        } finally {
            if ($parked) {
                flock($parked, LOCK_UN);
                fclose($parked);
            }
        }
    }

    /**
     * A web request that waits for the next minute holds one of the server's 32 workers. At most 16 wait at once (one
     * token page alone asks for several panels in parallel); the rest hear at once that Jupiter is busy, so a burst of
     * requests can never tie up every worker.
     */
    private static function park()
    {
        for ($i = 0; $i < 16; $i++) {
            $fp = @fopen(TT_DATA . '/jupiter-wait-' . $i . '.lock', 'c');
            if ($fp && flock($fp, LOCK_EX | LOCK_NB)) {
                return $fp;
            }
            if ($fp) {
                fclose($fp);
            }
        }
        return false;
    }

    private static function grant($file, $need, $cap, $deadline, &$parked)
    {
        while (true) {
            $fp = @fopen($file, 'c+');
            if (!$fp) {
                Limit::take('jup', $need);
                return $need;
            }
            flock($fp, LOCK_EX);
            $d = json_decode((string) stream_get_contents($fp), true);
            $win = (int) floor(time() / 60);
            if (!is_array($d) || !isset($d['w']) || $d['w'] !== $win) {
                $d = array('w' => $win, 'n' => 0);
            }
            $take = min($need, $cap - $d['n']);
            if ($take > 0) {
                $d['n'] += $take;
                ftruncate($fp, 0);
                rewind($fp);
                fwrite($fp, json_encode($d));
            }
            flock($fp, LOCK_UN);
            fclose($fp);
            if ($take > 0) {
                Limit::take('jup', $take);
                return $take;
            }
            $wait = ($win + 1) * 60 - time() + 1;
            if (time() + $wait > $deadline) {
                return 0;
            }
            if (PHP_SAPI !== 'cli' && $parked === null) {
                $parked = self::park();
                if ($parked === false) {
                    return 0;
                }
            }
            sleep($wait);
        }
    }

    /**
     * A quote that failed because Jupiter has no way to route the trade, as opposed to a rate limit, a timeout or a
     * server error. Only this answer may be shown as "cannot sell": a busy minute is not a trap.
     */
    public static function noRoute($r)
    {
        return is_array($r) && empty($r['ok']) && isset($r['code']) && in_array($r['code'], array('COULD_NOT_FIND_ANY_ROUTE', 'NO_ROUTES_FOUND', 'TOKEN_NOT_TRADABLE'), true);
    }

    /** When the oldest of these quotes was taken (cached quotes keep their own time), or now. */
    public static function oldest($results)
    {
        $t = time();
        foreach ($results as $r) {
            if (is_array($r) && !empty($r['ok']) && !empty($r['at'])) {
                $t = min($t, (int) $r['at']);
            }
        }
        return $t;
    }

    /** Share of results that failed only because of the rate limit. */
    public static function rateLimitedShare($results)
    {
        if (!$results) {
            return 0.0;
        }
        $n = 0;
        foreach ($results as $r) {
            if (!$r['ok'] && (!empty($r['rate']) || (isset($r['status']) && ($r['status'] === 429 || $r['status'] === 0)))) {
                $n++;
            }
        }
        return $n / count($results);
    }

    private static function settle($url, $status, $body)
    {
        $d = json_decode($body, true);
        if ($status >= 200 && $status < 300 && is_array($d) && isset($d['outAmount'])) {
            $r = array('ok' => true, 'q' => $d, 'at' => time());
            Cache::put('jq:' . $url, $r, 600);
            return $r;
        }
        $msg = 'Jupiter could not quote this trade.';
        if (is_array($d) && isset($d['errorCode'])) {
            if ($d['errorCode'] === 'COULD_NOT_FIND_ANY_ROUTE' || $d['errorCode'] === 'NO_ROUTES_FOUND') {
                $msg = 'No route: Jupiter found no pool path for this size.';
            } elseif ($d['errorCode'] === 'TOKEN_NOT_TRADABLE') {
                $msg = 'Jupiter lists this token as not tradable.';
            } else {
                $msg = 'Jupiter: ' . (isset($d['error']) ? $d['error'] : $d['errorCode']);
            }
            $r = array('ok' => false, 'error' => $msg, 'code' => $d['errorCode']);
            Cache::put('jq:' . $url, $r, 600);
            return $r;
        }
        if ($status === 429 || $status === 0) {
            $msg = 'Jupiter is rate limiting right now. Try again in a minute.';
            return array('ok' => false, 'error' => $msg, 'status' => $status, 'rate' => true);
        }
        return array('ok' => false, 'error' => $msg, 'status' => $status);
    }

    public static function quote($in, $out, $amount, $slippageBps = 50, $ttl = 20)
    {
        $r = self::quotes(array('q' => array($in, $out, $amount, $slippageBps)), $ttl);
        return $r['q'];
    }

    /**
     * One Jupiter call outside the quote batches: a swap build, a limit or recurring order. Jupiter counts every
     * endpoint against one limit, so it takes a slot from the same per-minute window as the quotes, then backs off
     * twice through a rate limited moment before saying so in plain words.
     */
    public static function call($fn)
    {
        if (self::acquire(1, time() + (PHP_SAPI === 'cli' ? 120 : 25)) === 0) {
            throw new UpstreamError('Jupiter is rate limiting right now. Try again in a minute.', 429);
        }
        for ($try = 0; ; $try++) {
            try {
                return $fn();
            } catch (UpstreamError $e) {
                if ($e->status !== 429) {
                    throw $e;
                }
                if ($try >= 2) {
                    throw new UpstreamError('Jupiter is rate limiting right now. Try again in a minute.', 429);
                }
                sleep(2 * ($try + 1));
            }
        }
    }

    /**
     * A Jupiter refusal in plain words: what it was asked to do, what it said, and what to do next. Its own text can be
     * as bare as "Unexpected error" or "Invalid route plan with metadata", which tells a trader nothing.
     */
    public static function said(UpstreamError $e, $what, $next = 'Get a fresh quote and try again in a moment.')
    {
        if ($e->status === 429) {
            return $e;
        }
        $m = rtrim(trim($e->getMessage()), '.');
        if ($m === '' || preg_match('/^HTTP \d+$/', $m) || preg_match('/unexpected|internal/i', $m)) {
            $m = 'it had an error on its side' . ($m !== '' ? ' (' . $m . ')' : '');
        }
        return new UpstreamError('Jupiter could not ' . $what . ': ' . $m . '. ' . $next, $e->status);
    }

    /** A swap transaction (base64, unsigned) for the user to sign. With a Jito tip, Jupiter adds the tip transfer instead of a priority fee (it takes one or the other). */
    public static function swap($quote, $userPublicKey, $jitoTipLamports = null)
    {
        $url = self::base() . '/swap/v1/swap';
        $body = array(
            'quoteResponse' => $quote,
            'userPublicKey' => $userPublicKey,
            'wrapAndUnwrapSol' => true,
            'dynamicComputeUnitLimit' => true,
            'prioritizationFeeLamports' => $jitoTipLamports
                ? array('jitoTipLamports' => (int) $jitoTipLamports)
                : array('priorityLevelWithMaxLamports' => array('maxLamports' => 1000000, 'priorityLevel' => 'high')),
        );
        $h = self::headers();
        return self::call(function () use ($url, $body, $h) { return Http::postJson($url, $body, $h, 20); });
    }

    /** Route labels, e.g. "Raydium CLMM > Orca". */
    public static function routeLabel($q)
    {
        $labels = array();
        if (isset($q['routePlan']) && is_array($q['routePlan'])) {
            foreach ($q['routePlan'] as $leg) {
                $l = tt_get($leg, 'swapInfo.label', '?');
                if (!in_array($l, $labels, true)) {
                    $labels[] = $l;
                }
            }
        }
        return implode(' > ', $labels);
    }

    /** Integer string from a float or numeric string, no exponent. */
    public static function intString($v)
    {
        if (is_string($v) && ctype_digit($v)) {
            return ltrim($v, '0') === '' ? '0' : ltrim($v, '0');
        }
        $f = floor((float) $v);
        if ($f < 1) {
            return '0';
        }
        return number_format($f, 0, '.', '');
    }
}
