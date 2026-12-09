<?php
/**
 * A straight answer in everyday words to "should I trade $X of this token?": one verdict, what it costs in dollars
 * to get in and out, how much you could sell at once, how much it swings, and the one or two risks that matter,
 * each said without trading jargon. Used by the home page, the token page, the Telegram bot, the API and MCP.
 */
class Answer
{
    /** Red flags in plain words. Hard ones make the answer "avoid". */
    private static function plainFlag($f, $sym)
    {
        $t = $f['title'];
        $map = array(
            '/move your tokens/i' => array(true, 'The people behind ' . $sym . ' can take tokens out of your wallet.'),
            '/start frozen/i' => array(true, 'New holders of ' . $sym . ' start frozen until the people behind it unlock them.'),
            '/honeypot/i' => array(true, 'Checks say you can buy ' . $sym . ' but may not be able to sell it.'),
            '/Transfers are paused/i' => array(true, 'Nobody can move ' . $sym . ' right now: its makers paused all transfers.'),
            '/Maybe not the real/i' => array(true, 'Another token with the same name trades far more. This one may be a copy.'),
            '/can mint more/i' => array(false, 'The people behind ' . $sym . ' can still create more of it, which can make yours worth less.'),
            '/can freeze wallets/i' => array(false, 'The people behind ' . $sym . ' can freeze it in your wallet so you cannot sell.'),
            '/can pause transfers/i' => array(false, 'The people behind ' . $sym . ' can stop all transfers, sales included.'),
            '/Transfer tax ([\d.]+)%/i' => array(false, 'Every sale of ' . $sym . ' pays a %1$s%% fee to its makers.'),
            '/Transfer hook/i' => array(false, 'A program checks every transfer of ' . $sym . ' and could block a sale.'),
            '/Thin liquidity/i' => array(false, 'There is very little money to sell ' . $sym . ' into, so even small sales push the price down.'),
            '/Modest liquidity/i' => array(false, 'There is not much money to sell ' . $sym . ' into: larger sales will push the price down.'),
            '/Top 10 wallets hold (\d+)%/i' => array(false, 'Ten wallets own %1$s%% of all ' . $sym . ' (some may be exchanges or pools). If a few of them sell, the price can drop fast.'),
            '/(\d+)% of supply not circulating/i' => array(false, '%1$s%% of all ' . $sym . ' is not on the market yet. When it is released, more people may sell.'),
            '/Less than a day old/i' => array(false, $sym . ' started trading less than a day ago. Most brand-new tokens stop trading within days.'),
            '/No trade in over a day/i' => array(false, 'Nobody has traded ' . $sym . ' for more than a day.'),
            '/Low GT Score/i' => array(false, 'Market data sites rate the information about ' . $sym . ' as poor.'),
        );
        foreach ($map as $re => $x) {
            if (preg_match($re, $t, $m)) {
                return array($x[0], isset($m[1]) ? sprintf($x[1], $m[1]) : $x[1]);
            }
        }
        return null;
    }

    /** A round trip at one amount that is not one of the shared sizes: two quotes, cached like the others. */
    private static function roundTripAt($mint, $ov, $usd)
    {
        try {
            $t = Cache::remember('ans:rt:' . $mint . ':' . number_format($usd, 2, '.', ''), 45, function () use ($mint, $ov, $usd) {
                return Token::computeTolls($mint, $ov['token']['decimals'], $ov['token']['priceUsd'], array($usd), false);
            });
        } catch (Exception $e) {
            return null;
        }
        foreach (isset($t['rows']) ? $t['rows'] : array() as $r) {
            if (!empty($r['ok'])) {
                return $r;
            }
        }
        return null;
    }

    private static function money($v)
    {
        if ($v === null) {
            return 'an unknown amount';
        }
        if ($v >= 1e6) {
            return '$' . number_format($v / 1e6, 1) . ' million';
        }
        if ($v >= 10000) {
            return '$' . number_format(round($v, -3), 0);
        }
        if ($v >= 100) {
            return '$' . number_format($v, 0);
        }
        return '$' . number_format($v, $v < 1 ? 2 : 2);
    }

    private static function pct($v)
    {
        $p = $v * 100;
        return ($p < 0.1 ? number_format($p, 2) : ($p < 10 ? number_format($p, 1) : number_format($p, 0))) . '%';
    }

    /**
     * The answer for one token and any dollar amount from $1 to $1,000,000. The token page's seven sizes come from its
     * shared round trips; any other amount gets its own buy and sell quote at exactly that size.
     */
    public static function token($mint, $usd = 1000)
    {
        $usd = is_numeric($usd) ? (float) $usd : null;
        if ($usd === null || !is_finite($usd) || $usd < 1 || $usd > 1000000) {
            throw new UpstreamError('Enter an amount from $1 to $1,000,000.');
        }
        $usd = round($usd, 2);
        $ov = Token::overview($mint);
        if (empty($ov['found'])) {
            throw new UpstreamError('No Solana token found at that address.');
        }
        $sym = $ov['token']['symbol'];
        $stables = tt_stable_mints();
        if (isset($stables[$mint])) {
            // A dollar coin is the yardstick, not a bet: say what it is and where its real risk is shown.
            $px = $ov['token']['priceUsd'];
            $off = $px ? $px - 1 : null;
            return array('mint' => $mint, 'symbol' => $sym, 'name' => $ov['token']['name'], 'image' => $ov['token']['image'], 'usd' => $usd,
                'verdict' => $off !== null && abs($off) > 0.01 ? 'careful' : 'good', 'emoji' => $off !== null && abs($off) > 0.01 ? '⚠️' : '✅',
                'headline' => $sym . ' is a digital dollar: it is built to stay at $1, not to go up.',
                'lines' => array_values(array_filter(array(
                    $px ? 'Right now 1 ' . $sym . ' trades at $' . number_format($px, 4) . ($off !== null && abs($off) > 0.01 ? ', more than 1 cent away from $1. Be careful.' : ', right at its $1 target.') : null,
                    'People use it to park money between trades or to pay for other tokens.',
                    'Like most regulated dollar coins, its issuer can freeze it and create more. That is normal for this kind of coin.',
                    'The Treasury page shows what selling a large amount of each dollar coin costs, and how far each one has slipped below $1 in the last 90 days.',
                ))),
                'next' => 'Next: compare dollar coins on the Treasury page before you hold a large amount.', 'quotedAt' => null);
        }
        $t = Token::tolls($mint);
        $c = null;
        try {
            $c = Token::chart($mint);
        } catch (Exception $e) {
            $c = null;
        }
        $lines = array();
        $level = 'good';
        $avoidWhy = null;

        if (!empty($t['cannotSell'])) {
            $level = 'avoid';
            $avoidWhy = 'Nobody will buy it back right now';
            $lines[] = 'Right now nobody on Solana will buy ' . $sym . ' back from you, so you could not sell it after buying. Do not buy it.';
        }
        $row = null;
        foreach (isset($t['rows']) ? $t['rows'] : array() as $r) {
            if (!empty($r['ok']) && abs($r['usd'] - $usd) < 0.005) {
                $row = $r;
            }
        }
        if (!$row && empty($t['cannotSell']) && !in_array($usd, Token::$sizes)) {
            $row = self::roundTripAt($mint, $ov, $usd);
        }
        if ($row) {
            $rt = max(0, $row['roundTrip']);
            $lost = $usd * $rt;
            $word = $rt < 0.005 ? 'That is cheap.' : ($rt < 0.02 ? 'That is a fair price.' : ($rt < 0.1 ? 'That is expensive.' : 'That is very expensive.'));
            $lines[] = 'Buying ' . self::money($usd) . ' of ' . $sym . ' and selling it straight back would lose about ' . self::money($lost) . ' (' . self::pct($rt) . '). ' . $word;
            if ($rt >= 0.005) {
                $lines[] = 'So the price has to rise about ' . self::pct($row['breakeven']) . ' before you make any money.';
            }
            if ($rt >= 0.1) {
                $level = 'avoid';
                $avoidWhy = $avoidWhy ?: 'Getting in and out costs too much';
            } elseif ($rt >= 0.02) {
                $level = 'careful';
            }
        } elseif ($level !== 'avoid') {
            $level = 'careful';
            $lines[] = 'We could not get a full buy and sell price for ' . self::money($usd) . ' of ' . $sym . ' right now.';
        }
        $e = isset($t['exit']['p3']) ? $t['exit']['p3'] : null;
        if ($e && $level !== 'avoid') {
            if ($e['bound'] === 'above') {
                $lines[] = 'You could sell more than ' . self::money($e['usd']) . ' of ' . $sym . ' at once and still lose under 3%.';
            } elseif ($e['usd'] < $usd) {
                $lines[] = 'Careful: selling even ' . self::money($e['usd']) . ' at once would lose 3% or more. Sell in smaller pieces.';
                $level = $level === 'good' ? 'careful' : $level;
            } else {
                $lines[] = 'You could sell up to ' . self::money($e['usd']) . ' of ' . $sym . ' at once and lose under 3%.';
            }
        }
        $move = $c && isset($c['atr']['1d']) ? $c['atr']['1d'] : null;
        if ($move !== null && $level !== 'avoid') {
            $calm = $move < 0.03 ? 'a calm token' : ($move < 0.08 ? 'normal for crypto' : 'a wild ride');
            $lines[] = $sym . ' usually moves about ' . self::pct($move) . ' in a day: ' . $calm . '.';
        }
        $risks = array();
        // For SOL and dollar coins the biggest "holders" are pools and exchanges, so concentration says nothing.
        $broad = $mint === MINT_SOL || isset(tt_stable_mints()[$mint]);
        foreach (isset($ov['flags']) ? $ov['flags'] : array() as $f) {
            if ($f['level'] === 'pass' || ($broad && preg_match('/Top 10 wallets/i', $f['title']))) {
                continue;
            }
            $p = self::plainFlag($f, $sym);
            if (!$p) {
                continue;
            }
            if ($p[0]) {
                $level = 'avoid';
                $avoidWhy = $avoidWhy ?: 'A serious red flag';
                array_unshift($risks, $p[1]);
            } elseif ($f['level'] === 'fail') {
                $level = $level === 'good' ? 'careful' : $level;
                array_unshift($risks, $p[1]);
            } else {
                $risks[] = $p[1];
            }
        }
        $risks = array_slice(array_values(array_unique($risks)), 0, 2);
        foreach ($risks as $r) {
            $lines[] = 'Watch out: ' . $r;
        }
        // The headline says the cost and, if there is one, the catch.
        $costWord = $row === null ? null : ($row['roundTrip'] < 0.005 ? 'Cheap' : ($row['roundTrip'] < 0.02 ? 'Fairly priced' : ($row['roundTrip'] < 0.1 ? 'Expensive' : 'Very expensive')));
        $at = ' to trade at ' . self::money($usd);
        $sellHard = $e && $e['bound'] !== 'above' && $e['usd'] < $usd;
        if ($level === 'avoid') {
            $h = 'Avoid ' . $sym . ': ' . lcfirst($avoidWhy ?: 'too risky') . ($row && $row['roundTrip'] >= 0.1 ? ' (' . self::pct($row['roundTrip']) . ' at ' . self::money($usd) . ')' : '') . '.';
        } elseif ($level === 'good') {
            $h = ($costWord ?: 'Fine') . $at . ', and easy to sell.';
        } else {
            $h = ($costWord ?: 'Hard to price') . $at . ($sellHard ? ', but hard to sell in one go.' : ($risks ? ', but know the risks below.' : '.'));
        }
        $head = array($level => $h);
        $next = array(
            'good' => 'Next: set a stop-loss before you buy, or try it first with test money in the demo account.',
            'careful' => 'Next: start with a smaller amount, and check the stop-loss and exit plan before you buy.',
            'avoid' => 'Next: look at a token that is cheaper to trade, or just watch this one for now.',
        );
        return array('mint' => $mint, 'symbol' => $sym, 'name' => $ov['token']['name'], 'image' => $ov['token']['image'], 'usd' => $usd,
            'verdict' => $level, 'emoji' => array('good' => '✅', 'careful' => '⚠️', 'avoid' => '⛔')[$level],
            'headline' => $head[$level], 'lines' => $lines, 'next' => $next[$level],
            'quotedAt' => isset($t['quotedAt']) ? $t['quotedAt'] : null);
    }
}
