<?php
/**
 * Stop-loss planning and on-chain stop orders.
 *
 * plan(): for a position and a stop distance, what the stop sells for once it triggers (the exit toll at that
 * size from today's live exit curve), the worst fill the slippage limit allows, and how often the last 30 days
 * fell that far within a day, so a stop set inside normal noise is visible before it is placed.
 *
 * proxy(): Jupiter Trigger V2, which keeps real stop-loss, trailing stop and OCO orders. It needs a Jupiter API
 * key (JUPITER_API_KEY); the key stays on the server and the browser signs with the user's wallet. Only the
 * order endpoints are passed through.
 */
class Stops
{
    const TRIGGER = 'https://api.jup.ag/trigger/v2';

    public static function onchain()
    {
        return tt_env('JUPITER_API_KEY') !== '';
    }

    public static function plan($mint, $usd, $stop, $slip)
    {
        $usd = (float) $usd;
        $stop = (float) $stop;
        $slip = (float) $slip;
        if ($usd <= 0) {
            throw new UpstreamError('Enter the position size in dollars.');
        }
        if ($stop <= 0 || $stop >= 0.95) {
            throw new UpstreamError('Set the stop between 0.5% and 95% below the price now.');
        }
        $slip = max(0.001, min(0.3, $slip ?: 0.03));
        $t = Token::tolls($mint);
        if (empty($t['found'])) {
            throw new UpstreamError('No live quotes for this token.');
        }
        if (!empty($t['na'])) {
            throw new UpstreamError($t['na'] . ' A stop on it has nothing to measure.');
        }
        $px = $t['refPrice'] ?: $t['priceUsd'];
        if (!is_numeric($px) || $px <= 0 || !is_finite((float) $usd) || $usd <= 0 || $usd > 1e9) {
            throw new UpstreamError(!is_numeric($px) || $px <= 0 ? 'No live price for this token right now, so no stop can be set.' : 'Enter a position from $1 to $1,000,000,000.');
        }
        $stopPrice = $px * (1 - $stop);
        $tokens = $usd / $px;
        $atStop = $tokens * $stopPrice;
        $loss = Token::lossAt(isset($t['exitPoints']) ? $t['exitPoints'] : array(), $atStop);
        $proceeds = $loss === null ? null : $atStop * (1 - $loss);

        // Days in the last 30 whose low fell at least the stop distance below the previous day's close.
        $hit = 0;
        $days = 0;
        $deepest = 0;
        $c = null;
        try {
            $c = Token::chart($mint);
        } catch (Exception $e) {
            $c = null;
        }
        if ($c && !empty($c['series'])) {
            $byDay = array();
            foreach ($c['series'] as $k) {
                $d = (int) floor($k[0] / 86400);
                if (!isset($byDay[$d])) {
                    $byDay[$d] = array('low' => $k[3], 'close' => $k[4]);
                }
                $byDay[$d]['low'] = min($byDay[$d]['low'], $k[3]);
                $byDay[$d]['close'] = $k[4];
            }
            ksort($byDay);
            $prev = null;
            foreach ($byDay as $d => $x) {
                if ($prev !== null && $prev > 0) {
                    $fall = 1 - $x['low'] / $prev;
                    $deepest = max($deepest, $fall);
                    $days++;
                    if ($fall >= $stop) {
                        $hit++;
                    }
                }
                $prev = $x['close'];
            }
        }
        $atr = $c && isset($c['atr']['1d']) ? $c['atr']['1d'] : null;
        return array(
            'found' => true, 'mint' => $mint, 'priceUsd' => $px, 'usd' => $usd, 'tokens' => $tokens,
            'stop' => $stop, 'stopPrice' => $stopPrice, 'valueAtStop' => $atStop,
            'exitLoss' => $loss, 'proceeds' => $proceeds, 'slippage' => $slip, 'worstFill' => $atStop * (1 - $slip),
            'totalLoss' => $proceeds === null ? null : $usd - $proceeds, 'totalLossPct' => $proceeds === null ? null : 1 - $proceeds / $usd,
            'beyondCurve' => $loss === null,
            'daysHit' => $hit, 'days' => $days, 'deepestDayFall' => $days ? $deepest : null, 'atr1d' => $atr,
            'insideNoise' => $atr !== null && $stop < $atr,
            'onchain' => self::onchain(), 'quotedAt' => $t['quotedAt'],
        );
    }

    /** Passes one allowed Trigger V2 call through with the server's API key and the user's token. */
    public static function proxy($method, $sub, $body, $jwt, $query)
    {
        Jup::$trade = true;
        if (!self::onchain()) {
            return array(503, array('error' => 'On-chain stop orders need a Jupiter API key: set JUPITER_API_KEY in .env (from developers.jup.ag/portal). Stop alerts work without it.'));
        }
        $allowed = array('POST auth/challenge', 'POST auth/verify', 'POST auth/refresh', 'GET vault', 'GET vault/register', 'POST deposit/craft',
            'POST orders/price', 'GET orders/history');
        $ok = in_array($method . ' ' . $sub, $allowed, true) || ($method === 'POST' && preg_match('#^orders/price/(cancel|confirm-cancel)/[A-Za-z0-9-]{8,64}$#', $sub));
        if (!$ok) {
            return array(404, array('error' => 'Not a Trigger call Tolltale passes on.'));
        }
        // Only the sign-in calls go through without Jupiter's access token; everything after needs the wallet's login.
        if ($jwt === '' && strpos($sub, 'auth/') !== 0) {
            return array(401, array('error' => 'Sign in with your wallet first: the X-Trigger-Token header is missing.'));
        }
        // The server key shares the same per-minute allowance as every other Jupiter call (and each visitor's share).
        if (!Jup::acquire(1, time() + 20)) {
            return array(429, array('error' => 'Jupiter is rate limiting right now. Try again in a minute.'));
        }
        $h = array('x-api-key: ' . tt_env('JUPITER_API_KEY'), 'Accept: application/json');
        if ($jwt !== '' && strpos($sub, 'auth/') !== 0) {
            $h[] = 'Authorization: Bearer ' . $jwt;
        }
        $url = self::TRIGGER . '/' . $sub . ($method === 'GET' && $query ? '?' . http_build_query($query) : '');
        $ch = curl_init($url);
        $opt = array(CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_HTTPHEADER => $h);
        if ($method === 'POST') {
            $h[] = 'Content-Type: application/json';
            $opt[CURLOPT_HTTPHEADER] = $h;
            $opt[CURLOPT_POST] = true;
            $opt[CURLOPT_POSTFIELDS] = json_encode($body ? $body : new stdClass(), JSON_UNESCAPED_SLASHES);
        }
        curl_setopt_array($ch, $opt);
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $d = json_decode((string) $raw, true);
        if ($raw === false || !is_array($d)) {
            return array(502, array('error' => 'Jupiter Trigger did not answer. Try again in a minute.'));
        }
        if ($code >= 400 && !isset($d['error'])) {
            $d['error'] = isset($d['message']) ? $d['message'] : 'Jupiter Trigger refused the request (HTTP ' . $code . ').';
        }
        return array($code ?: 502, $d);
    }
}
