<?php
/**
 * Server-side check of one alert rule, the same rules the browser checks (assets/js/core.js), so an alert sent to
 * Telegram fires on exactly the condition the page shows. Returns null when the rule cannot be checked right now.
 */
class Alerts
{
    private static function link($path)
    {
        $app = tt_public_base();
        return $app !== '' ? $app . $path : null;
    }

    private static function price($v)
    {
        if ($v >= 1) {
            return '$' . number_format($v, $v >= 1000 ? 0 : 2);
        }
        return '$' . rtrim(rtrim(number_format($v, max(2, (int) ceil(-log10(max($v, 1e-12))) + 3), '.', ''), '0'), '.');
    }

    private static function tolls($mint, &$ctx)
    {
        if (!isset($ctx['tolls'][$mint]) && isset($ctx['tolls']) && count($ctx['tolls']) >= 20) {
            return null; // this run has measured enough tokens; the rest are checked on the next run
        }
        if (!isset($ctx['tolls'][$mint])) {
            $ctx['tolls'][$mint] = Token::tolls($mint);
        }
        return $ctx['tolls'][$mint];
    }

    public static function check($a, &$ctx)
    {
        $k = isset($a['kind']) ? $a['kind'] : '';
        $sym = isset($a['symbol']) && $a['symbol'] !== '' ? $a['symbol'] : 'Token';
        if ($k === 'funding') {
            if (!isset($ctx['funding'])) {
                $ctx['funding'] = Funding::desk();
            }
            $c = null;
            foreach ($ctx['funding']['coins'] as $x) {
                if ($x['id'] === $a['coin']) {
                    $c = $x;
                }
            }
            if (!$c) {
                return null;
            }
            if ($a['dir'] === 'diverge' || $a['dir'] === 'basis') {
                $far = null;
                $gap = 0;
                foreach ($c['venues'] as $v) {
                    if ($v['oi'] < 1e6 || $v['confidence'] === 'assumed') {
                        continue;
                    }
                    $g = $a['dir'] === 'diverge'
                        ? ($v['apr'] !== null && $c['aprMedian'] !== null ? abs($v['apr'] - $c['aprMedian']) * 100 : 0)
                        : ($v['basis'] !== null ? abs($v['basis']) * 100 : 0);
                    if ($g > $gap) {
                        $gap = $g;
                        $far = $v;
                    }
                }
                $hit = $far !== null && $gap > $a['level'];
                $body = !$far ? '' : ($a['dir'] === 'diverge'
                    ? $far['market'] . ' pays ' . number_format($far['apr'] * 100, 1) . '% a year against a median of ' . number_format($c['aprMedian'] * 100, 1) . '%.'
                    : $far['market'] . ' trades ' . number_format($far['basis'] * 100, 2) . '% from its index.');
            } else {
                if ($c['aprWeighted'] === null) {
                    return null;
                }
                $hit = $a['dir'] === 'above' ? $c['aprWeighted'] * 100 > $a['level'] : $c['aprWeighted'] * 100 < $a['level'];
                $body = 'OI weighted funding is ' . number_format($c['aprWeighted'] * 100, 1) . '% a year, ' . $a['dir'] . ' your ' . $a['level'] . '% line.';
            }
            return array('hit' => $hit, 'title' => $c['symbol'] . ' funding', 'body' => $body, 'link' => self::link('/funding'));
        }
        if ($k === 'stock') {
            if (!isset($ctx['stocks'])) {
                $ctx['stocks'] = Stocks::desk();
            }
            foreach ($ctx['stocks']['assets'] as $as) {
                foreach ($as['tokens'] as $t) {
                    if ($t['mint'] === $a['mint'] && $t['premium'] !== null) {
                        return array('hit' => abs($t['premium']) * 100 > $a['level'], 'title' => $t['symbol'] . ' gap',
                            'body' => 'Trades ' . number_format($t['premium'] * 100, 2) . '% from fair value, past your ' . $a['level'] . '% line.', 'link' => self::link('/stocks'));
                    }
                }
            }
            return null;
        }
        if ($k === 'toll') {
            $t = self::tolls($a['mint'], $ctx);
            if ($t === null) {
                return null;
            }
            $loss = Token::lossAt(isset($t['exitPoints']) ? $t['exitPoints'] : array(), (float) $a['usd']);
            return array('hit' => $loss === null || $loss * 100 > $a['level'], 'title' => $sym . ' liquidity',
                'body' => 'Selling $' . number_format($a['usd']) . ' now costs ' . ($loss === null ? 'more than the largest quote' : number_format($loss * 100, 2) . '%') . ', past your ' . $a['level'] . '% line.',
                'link' => self::link('/token/' . $a['mint']));
        }
        if ($k === 'price') {
            // Only the round's batch prices count: a mint left out of it (past the cap, or in a batch that failed)
            // waits for the next round instead of costing a call of its own.
            $px = isset($ctx['prices']) ? $ctx['prices'] : Swap::prices(array($a['mint']));
            $p = isset($px[$a['mint']]) ? $px[$a['mint']] : null;
            if ($p === null) {
                return null;
            }
            $below = $a['dir'] === 'below';
            return array('hit' => $below ? $p <= $a['level'] : $p >= $a['level'],
                'title' => $sym . ($below ? ' hit your stop' : ' hit your target'),
                'body' => 'Price ' . self::price($p) . ($below ? ', at or below ' : ', at or above ') . self::price($a['level']) . '. Open the token to sell.',
                'link' => self::link('/token/' . $a['mint'] . '#trade'));
        }
        if ($k === 'lp') {
            if (!isset($ctx['lp'][$a['wallet']]) && isset($ctx['lp']) && count($ctx['lp']) >= 10) {
                return null;
            }
            if (!isset($ctx['lp'][$a['wallet']])) {
                $ctx['lp'][$a['wallet']] = LpPos::wallet($a['wallet']);
            }
            $off = array();
            $n = 0;
            foreach ($ctx['lp'][$a['wallet']]['positions'] as $p) {
                if ($p['liquidity'] > 0 && !$p['inRange']) {
                    $k = $p['pair'] . ' on ' . $p['dex'];
                    $off[$k] = isset($off[$k]) ? $off[$k] + 1 : 1;
                    $n++;
                }
            }
            arsort($off);
            $parts = array();
            foreach (array_slice($off, 0, 3, true) as $k => $c) {
                $parts[] = ($c > 1 ? $c . ' ' : '') . $k;
            }
            return array('hit' => $n > (isset($a['out']) ? (int) $a['out'] : 0), 'title' => 'LP range',
                'body' => $n . ' position' . ($n > 1 ? 's' : '') . ' out of range (' . implode(', ', $parts) . (count($off) > 3 ? ', more' : '') . '): earning nothing until the price returns.',
                'link' => self::link('/lp?w=' . $a['wallet'] . '#positions'));
        }
        return null;
    }

    /** A watched position with an exit alert: selling all of it costs more than the set percent. */
    public static function watch($w, &$ctx)
    {
        $t = self::tolls($w['mint'], $ctx);
        if (empty($t['refPrice'])) {
            return null;
        }
        $loss = Token::lossAt(isset($t['exitPoints']) ? $t['exitPoints'] : array(), $w['amount'] * $t['refPrice']);
        $sym = isset($w['symbol']) ? $w['symbol'] : 'Token';
        return array('hit' => $loss === null || $loss * 100 > $w['alert'], 'title' => $sym . ' exit',
            'body' => 'Selling your ' . $sym . ' now costs ' . ($loss === null ? 'more than the largest quote' : number_format($loss * 100, 2) . '%') . '.',
            'link' => self::link('/token/' . $w['mint']));
    }
}
