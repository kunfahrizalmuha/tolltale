<?php
// Reference stock prices (Nasdaq / NYSE last price, delayed) from Yahoo Finance's public chart endpoint.

class Yahoo
{
    /** symbol => array(price, prevClose, time, session, extPrice, extTime, exchange) */
    public static function quotes($symbols)
    {
        $out = array();
        $reqs = array();
        foreach ($symbols as $s) {
            $hit = Cache::get('yh:' . $s, 90);
            if ($hit !== null) {
                $out[$s] = $hit;
                continue;
            }
            $reqs[$s] = array(
                'url' => 'https://query1.finance.yahoo.com/v8/finance/chart/' . rawurlencode($s) . '?interval=5m&range=1d&includePrePost=true',
                'ua' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36',
                'timeout' => 10,
            );
        }
        if ($reqs) {
            $res = Http::multi($reqs, 6);
            foreach ($reqs as $s => $r) {
                $d = isset($res[$s]) && $res[$s][0] === 200 ? json_decode($res[$s][1], true) : null;
                $q = $d ? self::parse($d) : null;
                if ($q) {
                    Cache::put('yh:' . $s, $q);
                    $out[$s] = $q;
                } else {
                    $stale = Cache::read('yh:' . $s);
                    $out[$s] = $stale ? $stale['v'] : null;
                }
            }
        }
        return $out;
    }

    private static function parse($d)
    {
        $r = tt_get($d, 'chart.result.0');
        if (!$r) {
            return null;
        }
        $m = $r['meta'];
        $price = tt_num(isset($m['regularMarketPrice']) ? $m['regularMarketPrice'] : null);
        if ($price === null) {
            return null;
        }
        $now = time();
        $tp = isset($m['currentTradingPeriod']) ? $m['currentTradingPeriod'] : array();
        $session = 'closed';
        foreach (array('regular', 'pre', 'post') as $p) {
            $st = tt_get($tp, $p . '.start');
            $en = tt_get($tp, $p . '.end');
            if ($st && $en && $now >= $st && $now < $en) {
                $session = $p;
            }
        }
        // Last extended-hours print: the latest candle after the regular close.
        $extPrice = null;
        $extTime = null;
        $ts = isset($r['timestamp']) ? $r['timestamp'] : array();
        $closes = tt_get($r, 'indicators.quote.0.close', array());
        $regEnd = tt_get($tp, 'regular.end');
        $regStart = tt_get($tp, 'regular.start');
        for ($i = count($ts) - 1; $i >= 0; $i--) {
            if ($closes[$i] === null) {
                continue;
            }
            if (($regEnd && $ts[$i] >= $regEnd) || ($regStart && $ts[$i] < $regStart)) {
                $extPrice = (float) $closes[$i];
                $extTime = (int) $ts[$i];
            }
            break;
        }
        return array(
            'price' => $price,
            'prevClose' => tt_num(isset($m['chartPreviousClose']) ? $m['chartPreviousClose'] : null),
            'time' => isset($m['regularMarketTime']) ? (int) $m['regularMarketTime'] : null,
            'session' => $session,
            'extPrice' => $extPrice,
            'extTime' => $extTime,
            'exchange' => isset($m['fullExchangeName']) ? $m['fullExchangeName'] : null,
            'name' => isset($m['longName']) ? $m['longName'] : (isset($m['shortName']) ? $m['shortName'] : null),
        );
    }
}
