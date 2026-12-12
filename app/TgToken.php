<?php
/**
 * The bot's token card and everything the token page does, one screen per button: stop-loss check, exit plan,
 * take-profit ladder, backtest, volatility and sizing, bot scan, holders, hedge, exchange depth, intel, impact
 * recovery, LP pools, swap quote (signed through a Blink), demo trades, alerts and the share card.
 * Callback data: "t:<mint>" for the card, "x:<sub>:<arg>:<mint>" for the rest (at most 64 bytes).
 */
class TgToken
{
    private static function nav($mint, $sub, $arg = '-')
    {
        return 'x:' . $sub . ':' . $arg . ':' . $mint;
    }

    private static function sym($mint)
    {
        try {
            $ov = Token::overview($mint);
            return !empty($ov['found']) ? $ov['token']['symbol'] : TgFmt::short($mint);
        } catch (Exception $e) {
            return TgFmt::short($mint);
        }
    }

    private static function foot($mint, $extra = array())
    {
        $kb = $extra;
        $kb[] = TgFmt::row(TgFmt::btn('🪙 Token card', 't:' . $mint), TgFmt::link('🌐 Web', '/token/' . $mint), TgFmt::btn('⬅️ Menu', 'home'));
        return $kb;
    }

    private static function tollRows($t)
    {
        $by = array();
        foreach (isset($t['rows']) ? $t['rows'] : array() as $r) {
            if (!empty($r['ok'])) {
                $by[(string) $r['usd']] = $r;
            }
        }
        return $by;
    }

    /** The token card: the straight answer in everyday words first, then the key numbers, then a button for every tool. */
    public static function card($mint, $usd = 1000)
    {
        $ov = Token::overview($mint);
        if (empty($ov['found'])) {
            return array('🤔 GeckoTerminal does not track a Solana token at that address.', array(TgFmt::row(TgFmt::btn('🔎 Popular tokens', 'find'), TgFmt::btn('⬅️ Menu', 'home'))));
        }
        $tk = $ov['token'];
        $usd = in_array((int) $usd, array(100, 1000, 10000), true) ? (int) $usd : 1000;
        $text = '🪙 <b>' . TgFmt::e($tk['symbol']) . '</b>  ' . TgFmt::e($mint === MINT_SOL ? 'Solana' : $tk['name']) . '   💵 ' . TgFmt::price($tk['priceUsd']) . "\n\n";
        try {
            $a = Answer::token($mint, $usd);
            $word = array('good' => 'Good to go', 'careful' => 'Be careful', 'avoid' => 'Avoid')[$a['verdict']];
            $text .= $a['emoji'] . ' <b>' . $word . "</b>\n<b>" . TgFmt::e($a['headline']) . "</b>\n";
            foreach ($a['lines'] as $l) {
                $text .= (strpos($l, 'Watch out: ') === 0 ? '⚠️ ' . TgFmt::e(substr($l, 11)) : '• ' . TgFmt::e($l)) . "\n";
            }
            $text .= '👉 ' . TgFmt::e($a['next']) . "\n\n";
        } catch (Exception $e) {
            $text .= '⏳ The straight answer is not available right now: ' . TgFmt::e($e->getMessage()) . "\n\n";
        }
        $t = null;
        try {
            $t = Token::tolls($mint);
        } catch (Exception $e) {
            $t = null;
        }
        if ($t && !empty($t['rows'])) {
            $by = self::tollRows($t);
            $g = function ($k) use ($by) { return isset($by[$k]) ? TgFmt::pct($by[$k]['roundTrip']) : 'n/a'; };
            $x = function ($k) use ($t) { return isset($t['exit'][$k]) ? ($t['exit'][$k]['bound'] === 'above' ? 'over ' : '') . TgFmt::usd($t['exit'][$k]['usd']) : 'n/a'; };
            $text .= "📊 <b>The numbers</b>\n" .
                '🔁 Buy and sell straight back: $100 ' . $g('100') . ', $1k ' . $g('1000') . ', $10k ' . $g('10000') . "\n" .
                '🚪 Most you can sell at once losing under 1%, 3%, 10%: ' . $x('p1') . ', ' . $x('p3') . ', ' . $x('p10') . "\n" .
                '💧 Money in its pools ' . TgFmt::usd($tk['reserveUsd']) . ', traded in 24h ' . TgFmt::usd($tk['volume24h']) . "\n" .
                '<i>Live Jupiter prices ' . (!empty($t['quotedAt']) ? TgFmt::ago($t['quotedAt']) : '') . '. Measurements, not advice.</i>';
        }
        $amt = array();
        foreach (array(100, 1000, 10000) as $v) {
            $amt[] = TgFmt::btn(($v === $usd ? '• ' : '') . 'For $' . ($v >= 1000 ? ($v / 1000) . 'k' : $v), 'ta:' . $v . ':' . $mint);
        }
        $n = function ($label, $sub, $arg = '-') use ($mint) { return TgFmt::btn($label, TgToken::navFor($mint, $sub, $arg)); };
        return array($text, array(
            $amt,
            TgFmt::row($n('💱 Swap', 'swap', 'b100'), $n('🎮 Demo buy', 'demo', 'menu'), $n('🔔 Alert', 'alrt', 'menu')),
            TgFmt::row($n('🛑 Stop-loss', 'stop', '10_1'), $n('🧩 Exit plan', 'exit', '100'), $n('🪜 Ladder', 'ladr', '10')),
            TgFmt::row($n('📈 Backtest', 'bt', 'sma'), $n('📉 Volatility', 'vol'), $n('🤖 Bots', 'bots')),
            TgFmt::row($n('🐳 Holders', 'hold'), $n('🛡️ Hedge', 'hedg'), $n('🏦 vs Exchanges', 'cex')),
            TgFmt::row($n('📰 Intel', 'intl', 'sup'), $n('⏱️ Recovery', 'rec'), $n('💧 LP pools', 'lp')),
            TgFmt::row(TgFmt::btn('🔬 Full scan', 't:' . $mint), TgFmt::btn('🔄 Refresh', 'tp:' . $mint), $n('🖼️ Share card', 'share')),
            TgFmt::row(TgFmt::link('🌐 Web', '/token/' . $mint)),
            TgFmt::row(TgFmt::btn('🚦 Board', 'board'), TgFmt::btn('⬅️ Menu', 'home')),
        ));
    }

    public static function navFor($mint, $sub, $arg = '-')
    {
        return self::nav($mint, $sub, $arg);
    }

    /** Dispatches "x:<sub>:<arg>:<mint>". Actions that change state (alerts, demo trades) run here too. */
    public static function sub($sub, $arg, $mint, $chat)
    {
        switch ($sub) {
            case 'stop':
                return self::stop($mint, $arg);
            case 'exit':
                return self::exitPlan($mint, $arg);
            case 'ladr':
                return self::ladder($mint, $arg);
            case 'bt':
                return self::backtest($mint, $arg, $chat);
            case 'vol':
                return self::vol($mint);
            case 'bots':
                return self::bots($mint);
            case 'hold':
                return self::holders($mint);
            case 'hedg':
                return self::hedge($mint);
            case 'cex':
                return self::cex($mint);
            case 'intl':
                return self::intel($mint, $arg);
            case 'rec':
                return self::recovery($mint);
            case 'lp':
                return self::lp($mint);
            case 'swap':
                return self::swap($mint, $arg);
            case 'demo':
                return self::demo($mint, $arg, $chat);
            case 'alrt':
                return self::alert($mint, $arg, $chat);
            case 'legend':
                return TgScan::legend($mint);
        }
        return self::card($mint);
    }

    private static function stop($mint, $arg)
    {
        list($p, $k) = array_pad(explode('_', $arg), 2, '1');
        $p = in_array($p, array('5', '10', '20', '30'), true) ? (int) $p : 10;
        $k = in_array($k, array('1', '10', '100'), true) ? (int) $k : 1;
        $d = Stops::plan($mint, $k * 1000, $p / 100, 0.03);
        $sym = self::sym($mint);
        $text = '🛑 <b>Stop-loss for $' . number_format($k * 1000) . ' of ' . TgFmt::e($sym) . ', ' . $p . "% below now</b>\n\n" .
            '🎯 Stop price: <b>' . TgFmt::price($d['stopPrice']) . '</b> (now ' . TgFmt::price($d['priceUsd']) . ")\n" .
            '💵 Sells for once triggered: <b>' . ($d['proceeds'] === null ? 'more than the largest quote can fill' : TgFmt::usd($d['proceeds'])) . '</b>' . ($d['exitLoss'] !== null ? ' <i>(exit toll ' . TgFmt::pct($d['exitLoss']) . ')</i>' : '') . "\n" .
            '🧱 Worst fill a 3% slippage limit allows: ' . TgFmt::usd($d['worstFill']) . "\n" .
            '💸 Loss if it fills: <b>' . TgFmt::usd($d['totalLoss']) . '</b> (' . TgFmt::pct($d['totalLossPct']) . ")\n" .
            '📅 Last 30 days: fell ' . $p . '% within a day on <b>' . (int) $d['daysHit'] . ' of ' . (int) $d['days'] . "</b> days\n" .
            ($d['insideNoise'] ? "\n⚠️ <b>Inside the noise.</b> " . TgFmt::e($sym) . ' moves about ' . TgFmt::pct($d['atr1d']) . ' on a typical day; this stop would mostly catch normal swings. A wider stop with a smaller position risks the same dollars with fewer false exits.' : "\n✅ Wider than the typical daily move (" . TgFmt::pct($d['atr1d']) . ').');
        $b1 = array();
        foreach (array(5, 10, 20, 30) as $x) {
            $b1[] = TgFmt::btn(($x === $p ? '• ' : '') . '-' . $x . '%', self::nav($mint, 'stop', $x . '_' . $k));
        }
        $b2 = array();
        foreach (array(1, 10, 100) as $x) {
            $b2[] = TgFmt::btn(($x === $k ? '• ' : '') . '$' . $x . 'k', self::nav($mint, 'stop', $p . '_' . $x));
        }
        return array($text, self::foot($mint, array($b1, $b2,
            TgFmt::row(TgFmt::btn('🔔 Alert me at ' . TgFmt::price($d['stopPrice']), self::nav($mint, 'alrt', 's' . $p)), TgFmt::link('⛓️ Place on Jupiter', '/token/' . $mint . '#stop')))));
    }

    private static function exitPlan($mint, $arg)
    {
        $k = in_array($arg, array('10', '100', '250', '1000'), true) ? (int) $arg : 100;
        $d = Token::unwind($mint, $k * 1000, 0.01, 0.1, 'sell');
        $sym = self::sym($mint);
        if (!empty($d['error']) && empty($d['split'])) {
            $text = '🧩 <b>Selling $' . number_format($k * 1000) . ' of ' . TgFmt::e($sym) . "</b>\n\n" . TgFmt::e($d['error']);
        } else {
            $p = $d['pace'];
            $text = '🧩 <b>Selling $' . number_format($k * 1000) . ' of ' . TgFmt::e($sym) . "</b>, at most 1% loss per piece\n\n" .
                '💥 All at once: <b>' . TgFmt::usd($d['allAtOnce']['lossUsd']) . '</b> lost (' . TgFmt::pct($d['allAtOnce']['lossPct']) . ")\n" .
                '🧩 In <b>' . (int) $d['split']['tranches'] . '</b> pieces of ' . TgFmt::usd($d['split']['trancheUsd']) . ': ' . TgFmt::usd($d['split']['lossUsd']) . ' lost (' . TgFmt::pct($d['split']['lossPct']) . ")\n" .
                '💰 Splitting saves <b>' . TgFmt::usd($d['split']['savedUsd']) . "</b>, if the pool refills between pieces\n" .
                ($p['days'] !== null ? '⏳ At 10% of daily volume: about ' . ($p['days'] < 1 ? max(1, (int) round($p['days'] * 24)) . ' hours' : number_format($p['days'], 1) . ' days') . ', one piece every ' . number_format($p['hoursBetween'], 1) . " h\n" : '');
        }
        $b = array();
        foreach (array(10, 100, 250, 1000) as $x) {
            $b[] = TgFmt::btn(($x === $k ? '• ' : '') . ($x >= 1000 ? '$1M' : '$' . $x . 'k'), self::nav($mint, 'exit', (string) $x));
        }
        return array($text, self::foot($mint, array($b, TgFmt::row(TgFmt::link('🔁 Sign as recurring order', '/token/' . $mint . '#unwind')))));
    }

    private static function ladder($mint, $arg)
    {
        $k = in_array($arg, array('1', '10', '100'), true) ? (int) $arg : 10;
        $t = Token::tolls($mint);
        $px = $t['refPrice'] ?: $t['priceUsd'];
        $d = Orders::ladder($mint, $k * 1000 / $px, 4, 0.05, 0.25);
        $sym = self::sym($mint);
        $lines = array();
        foreach ($d['rungs'] as $r) {
            $lines[] = '🪜 +' . number_format($r['above'] * 100, 0) . '% at <b>' . TgFmt::price($r['price']) . '</b>: ' . TgFmt::amount($r['tokens']) . ' ' . TgFmt::e($sym) . ' (' . TgFmt::usd($r['usd']) . ')' .
                ($r['tooSmall'] ? ' ⚠️ under $5' : ($r['fitsExit'] ? ' ✅' : ' ⚠️ too big to fill near its price'));
        }
        $text = '🪜 <b>Take-profit ladder for $' . number_format($k * 1000) . ' of ' . TgFmt::e($sym) . "</b>\nFour limit orders from 5% to 25% above now, each checked against the exit curve.\n\n" .
            implode("\n", $lines) . "\n\nPlace them as Jupiter limit orders from the web page: your wallet signs each one.";
        $b = array();
        foreach (array(1, 10, 100) as $x) {
            $b[] = TgFmt::btn(($x === $k ? '• ' : '') . '$' . $x . 'k', self::nav($mint, 'ladr', (string) $x));
        }
        return array($text, self::foot($mint, array($b, TgFmt::row(TgFmt::link('⛓️ Place on Jupiter', '/token/' . $mint . '#ladder')))));
    }

    /** Whether to hold the token after candle $j closes (the web's TT.strategy.signal, in PHP). */
    public static function signal($strat, $h, $l, $cl, $j, $pos)
    {
        if ($strat === 'hold') {
            return true;
        }
        if ($strat === 'sma') {
            if ($j + 1 < 30) {
                return $pos;
            }
            $f = array_sum(array_slice($cl, $j - 5, 6)) / 6;
            $s = array_sum(array_slice($cl, $j - 29, 30)) / 30;
            return $f > $s;
        }
        if ($strat === 'brk') {
            if (!$pos && $j >= 20) {
                return $cl[$j] > max(array_slice($h, $j - 20, 20));
            }
            if ($pos && $j >= 10) {
                return !($cl[$j] < min(array_slice($l, $j - 10, 10)));
            }
            return $pos;
        }
        if ($j < 14) {
            return $pos;
        }
        $g = 0;
        $ls = 0;
        for ($k = $j - 13; $k <= $j; $k++) {
            $d = $cl[$k] - $cl[$k - 1];
            if ($d > 0) {
                $g += $d;
            } else {
                $ls -= $d;
            }
        }
        $r = $ls == 0 ? 100 : 100 - 100 / (1 + $g / $ls);
        return $pos ? !($r > 55) : $r < 30;
    }

    /** The web backtest in PHP: decide at a 4 hour close, fill at the next open, pay the live $1,000 round trip per trade. */
    public static function backtestRun($mint, $strat)
    {
        $c = Token::chart($mint);
        $t = Token::tolls($mint);
        $by = self::tollRows($t);
        $toll = isset($by['1000']) ? $by['1000']['roundTrip'] : null;
        $bars = isset($c['series']) ? $c['series'] : array();
        if (count($bars) < 40 || $toll === null) {
            return null;
        }
        $o = array_column($bars, 1);
        $h = array_column($bars, 2);
        $l = array_column($bars, 3);
        $cl = array_column($bars, 4);
        $pos = false;
        $signal = function ($j) use ($strat, &$pos, $cl, $h, $l) {
            return TgToken::signal($strat, $h, $l, $cl, $j, $pos);
        };
        $entry = 0;
        $trades = array();
        $eq = 1.0;
        $gross = 1.0;
        $peak = 1.0;
        $dd = 0.0;
        $n = count($bars);
        $close = function ($px) use (&$trades, &$gross, &$eq, &$pos, &$entry, $toll) {
            $r = $px / $entry - 1;
            $trades[] = $r;
            $gross *= 1 + $r;
            $eq *= (1 + $r) * (1 - $toll);
            $pos = false;
        };
        for ($i = 1; $i < $n; $i++) {
            $want = $signal($i - 1);
            if ($want && !$pos) {
                $pos = true;
                $entry = $o[$i];
            } elseif (!$want && $pos) {
                $close($o[$i]);
            }
            $mark = $pos ? $eq * ($cl[$i] / $entry) : $eq;
            $peak = max($peak, $mark);
            $dd = max($dd, 1 - $mark / $peak);
        }
        if ($pos) {
            $close($cl[$n - 1]);
        }
        $wins = count(array_filter($trades, function ($x) use ($toll) { return $x > $toll; }));
        $hold = $cl[$n - 1] / $o[1] - 1;
        return array('trades' => count($trades), 'wins' => $wins, 'gross' => $gross - 1, 'net' => $eq - 1, 'dd' => $dd, 'toll' => $toll,
            'hold' => (1 + $hold) * (1 - $toll) - 1, 'bars' => $n);
    }

    private static function backtest($mint, $strat, $chat = 0)
    {
        $started = '';
        if (strpos($strat, 'run_') === 0) {
            $strat = substr($strat, 4);
            if (in_array($strat, array('sma', 'brk', 'rsi', 'hold'), true) && $chat) {
                TgDemo::botStart($chat, $mint, $strat, 200);
                $started = "▶️ <b>Paper bot started</b> on your demo account: \$200 a trade, checked on each new 4 hour candle. It messages you on every trade.

";
            }
        }
        $strat = in_array($strat, array('sma', 'brk', 'rsi', 'hold'), true) ? $strat : 'sma';
        $names = array('sma' => '📈 MA cross 6/30', 'brk' => '🚀 Breakout 20/10', 'rsi' => '🔄 RSI reversion', 'hold' => '💎 Buy and hold');
        $r = self::backtestRun($mint, $strat);
        $sym = self::sym($mint);
        if (!$r) {
            $text = '📈 <b>Backtest ' . TgFmt::e($sym) . "</b>\n\nNot enough candle history or no live round trip for this token yet.";
        } else {
            $text = '📈 <b>Backtest ' . TgFmt::e($sym) . ': ' . $names[$strat] . "</b>\n30 days of 4 hour candles; every trade pays the live \$1,000 round trip.\n\n" .
                '🔁 Trades: <b>' . $r['trades'] . '</b>' . ($r['trades'] ? ', ' . round($r['wins'] / $r['trades'] * 100) . '% beat the toll' : '') . "\n" .
                '📊 Before tolls: ' . TgFmt::pct($r['gross'], true) . "\n" .
                '🧾 Toll per round trip: ' . TgFmt::pct($r['toll']) . ', ' . TgFmt::pct($r['toll'] * $r['trades']) . " in total\n" .
                '📉 Max drawdown: ' . TgFmt::pct(-$r['dd']) . "\n" .
                '💎 Buy and hold after one toll: ' . TgFmt::pct($r['hold'], true) . "\n\n" .
                ($r['net'] >= 0 ? '🟢' : '🔴') . ' <b>After tolls: ' . TgFmt::pct($r['net'], true) . "</b>\n\n<i>Signals at a candle's close, fills at the next open: nothing peeks ahead. The past, not a forecast.</i>";
        }
        $text = $started . $text;
        $b = array();
        foreach ($names as $k => $label) {
            $b[] = TgFmt::btn(($k === $strat ? '• ' : '') . $label, self::nav($mint, 'bt', $k));
        }
        return array($text, self::foot($mint, array_merge(TgFmt::grid($b, 2), array(TgFmt::row(TgFmt::btn('▶️ Run it live on my demo account', self::nav($mint, 'bt', 'run_' . $strat)), TgFmt::btn('🎮 Demo', 'demo'))))));
    }

    private static function vol($mint)
    {
        $c = Token::chart($mint);
        $sym = self::sym($mint);
        $atr = isset($c['atr']['1d']) ? $c['atr']['1d'] : null;
        $stop = $atr !== null ? 2 * $atr : null;
        $text = '📉 <b>Volatility ' . TgFmt::e($sym) . "</b>\n30 days of hourly candles from " . TgFmt::e($c['pool']) . "\n\n" .
            TgFmt::arrow($c['change24h']) . ' 24h ' . TgFmt::pct($c['change24h'], true) . '   7d ' . TgFmt::pct($c['change7d'], true) . '   30d ' . TgFmt::pct($c['change30d'], true) . "\n" .
            '〰️ Typical move: 1h ' . TgFmt::pct($c['atr']['1h']) . ', 4h ' . TgFmt::pct($c['atr']['4h']) . ', 1 day <b>' . TgFmt::pct($atr) . "</b>\n" .
            '🕳️ Worst hour ' . TgFmt::pct($c['worst1h']) . ', worst day ' . TgFmt::pct($c['worst24h']) . ', max drawdown ' . TgFmt::pct(-$c['maxDrawdown30d']) . "\n" .
            '↕️ 7 day range ' . TgFmt::price($c['low7d']) . ' to ' . TgFmt::price($c['high7d']) . "\n\n" .
            ($stop ? '📐 <b>Sizing</b>: with a stop 2 daily moves away (' . TgFmt::pct($stop) . '), risking $100 lets you hold about <b>' . TgFmt::usd(100 / $stop) . '</b>, and risking $1,000 about ' . TgFmt::usd(1000 / $stop) . '.' : '');
        return array($text, self::foot($mint, array(TgFmt::row(TgFmt::btn('🛑 Stop-loss check', self::nav($mint, 'stop', '10_1')), TgFmt::link('📐 Position sizer', '/token/' . $mint . '#vol-h')))));
    }

    private static function bots($mint)
    {
        $d = Token::bots($mint);
        $sym = self::sym($mint);
        $text = '🤖 <b>Bots in the main ' . TgFmt::e($sym) . " pool</b>\n" . TgFmt::e(isset($d['pool']) ? $d['pool'] : '') . ', last ' . (int) $d['trades'] . ' trades over ' . number_format((float) $d['minutes'], 0) . " minutes\n\n" .
            '🥪 Sandwiches: <b>' . (int) $d['sandwiches'] . '</b>, taking ' . TgFmt::usd($d['extractedUsd']) . ' from ' . TgFmt::usd($d['victimVolumeUsd']) . " of trades\n" .
            '🔁 Busy wallets: ' . (int) $d['busyWallets'] . ' of ' . (int) $d['wallets'] . ', ' . TgFmt::pct($d['busyShare']) . " of the trades\n" .
            '🧮 Median trade: ' . TgFmt::usd($d['medianTradeUsd']) . ', volume ' . TgFmt::usd($d['volumeUsd']) . "\n\n" .
            ((int) $d['sandwiches'] > 0 ? '🛡️ Keep your slippage limit tight, or send privately through Jito from the swap panel.' : '✅ No sandwich found in this window. A tight slippage limit keeps it that way.') .
            "\n<i>A sandwich counts only when the bot profits and the victim pays at least the front-run price.</i>";
        return array($text, self::foot($mint, array(TgFmt::row(TgFmt::btn('🔄 Refresh', self::nav($mint, 'bots'))))));
    }

    private static function holders($mint)
    {
        $d = Insights::holders($mint);
        $sym = self::sym($mint);
        $lines = array();
        foreach (array_slice($d['holders'], 0, 5) as $h) {
            $lines[] = '   #' . (int) $h['rank'] . ' ' . TgFmt::walletLink($h['address']) . ($h['isPool'] ? ' 💧 pool' : '') . ($h['label'] ? ' ' . TgFmt::e($h['label']) : '') . '  ' . TgFmt::pct($h['share']) . ' (' . TgFmt::usd($h['valueUsd']) . ')';
        }
        $one = isset($d['drill']['one']) ? $d['drill']['one'] : null;
        $five = isset($d['drill']['five']) ? $d['drill']['five'] : null;
        $tr = array();
        foreach (array_slice($d['traders'], 0, 3) as $x) {
            $tr[] = '   🏆 ' . TgFmt::walletLink($x['address']) . ' made ' . TgFmt::signedUsd($x['realizedUsd']) . ', bought at ' . TgFmt::price($x['avgBuy']) . ', sold at ' . TgFmt::price($x['avgSell']);
        }
        $text = '🐳 <b>Biggest holders of ' . TgFmt::e($sym) . "</b>\nTap an address to open that wallet.\n\n" . implode("\n", $lines) . "\n\n" .
            ($one ? '🚨 <b>If the biggest holder sold everything</b> (' . TgFmt::usd($one['valueUsd']) . ') into today\'s pools, it would get only <b>' . TgFmt::usd($one['receivedUsd']) . '</b>' . ($five ? '; the top five together ' . TgFmt::usd($five['receivedUsd']) : '') . ".\n\n" : '') .
            ($tr ? "💼 <b>Most profitable traders</b> (price today " . TgFmt::price($d['priceUsd']) . ")\n" . implode("\n", $tr) : '');
        return array($text, self::foot($mint));
    }

    private static function hedge($mint)
    {
        $d = Insights::hedge($mint);
        $sym = self::sym($mint);
        $h = $d['hedge'];
        $text = '🛡️ <b>Hedge ' . TgFmt::e($sym) . " with SOL</b>\n30 days of hourly returns.\n\n" .
            '📐 Beta to SOL: <b>' . number_format($h['beta'], 2) . '</b>, correlation ' . number_format($h['correlation'], 2) . "\n" .
            '🧮 To hedge $1,000 of ' . TgFmt::e($sym) . ', short <b>' . TgFmt::usd(1000 * $h['beta']) . '</b> of SOL perp' . "\n" .
            '🎯 That removes ' . TgFmt::pct($h['explained']) . ' of the daily risk; ' . TgFmt::pct($h['residualDailyVol']) . " a day is left\n" .
            '💸 SOL funding ' . TgFmt::pct($h['solFundingApr'], true) . ' a year' . (!empty($h['solBestShort']) ? ', best paid on ' . TgFmt::e($h['solBestShort']['market']) . ' ' . TgFmt::pct($h['solBestShort']['apr'], true) : '') . "\n" .
            (!empty($d['routing']) ? "\n🧭 Routing: Jupiter's route saves " . TgFmt::pct($d['routing']['savedPct']) . ' against the best single pool on $10,000.' : '');
        return array($text, self::foot($mint, array(TgFmt::row(TgFmt::btn('💸 SOL funding', 'fd:solana')))));
    }

    private static function cex($mint)
    {
        $d = Lab::cex($mint);
        $sym = self::sym($mint);
        if (empty($d['listed'])) {
            return array('🏦 <b>' . TgFmt::e($sym) . "</b> is not listed on centralized exchanges that CoinGecko tracks with depth.", self::foot($mint));
        }
        $lines = array();
        foreach (array_slice($d['venues'], 0, 5) as $v) {
            $lines[] = '   🏦 ' . TgFmt::e($v['market']) . ' ' . TgFmt::e($v['pair']) . '  ±2%: ' . TgFmt::usd($v['down2']) . ' / ' . TgFmt::usd($v['up2']);
        }
        $text = '🏦 <b>' . TgFmt::e($sym) . " on Solana against exchanges</b>\n\n" .
            '⚖️ Solana ' . TgFmt::price($d['dexMid']) . ' vs exchanges ' . TgFmt::price($d['cexPrice']) . ': <b>' . TgFmt::pct($d['priceGap'], true) . "</b>\n" .
            '🪐 Jupiter within 2%: sell ' . TgFmt::usd($d['jupiter']['sell2']['usd']) . ', buy ' . TgFmt::usd($d['jupiter']['buy2']['usd']) . "\n\n" .
            "📚 Order books within 2% (sell side / buy side)\n" . implode("\n", $lines) .
            (!empty($d['pools']) ? "\n\n🧩 Spread across " . (int) $d['pools']['count'] . ' Solana pools: ' . TgFmt::pct($d['pools']['spread']) : '');
        return array($text, self::foot($mint));
    }

    private static function intel($mint, $tab)
    {
        $tab = in_array($tab, array('sup', 'flow', 'hold', 'news'), true) ? $tab : 'sup';
        $sym = self::sym($mint);
        if ($tab === 'sup') {
            $d = Intel::supply($mint);
            $text = empty($d['found']) ? 'No supply data for ' . TgFmt::e($sym) . '.' :
                '📦 <b>' . TgFmt::e($sym) . " supply</b>\n\n🔓 Circulating " . TgFmt::pct($d['circulatingShare']) . ' of the total' . "\n" .
                '⏳ Issued but not circulating: <b>' . TgFmt::usd($d['overhangUsd']) . "</b>\n" .
                (isset($d['overhangVsExit']) && $d['overhangVsExit'] ? '🚪 That is <b>' . number_format($d['overhangVsExit'], 0) . 'x</b> the largest sale under 10% loss today' . "\n" : '') .
                (isset($d['daysAt10pct']) && $d['daysAt10pct'] ? '📆 About ' . number_format($d['daysAt10pct'], 0) . " days to sell it at 10% of daily volume\n" : '');
        } elseif ($tab === 'flow') {
            $d = Intel::flow($mint);
            $lines = array();
            foreach ($d['buckets'] as $b) {
                $lines[] = ($b['netUsd'] >= 0 ? '🟢' : '🔴') . ' ' . TgFmt::e($b['label']) . ': ' . (int) $b['buys'] . ' buys, ' . (int) $b['sells'] . ' sells, net <b>' . TgFmt::signedUsd($b['netUsd']) . '</b>';
            }
            $text = '🐋 <b>' . TgFmt::e($sym) . " trade tape, last 24 hours</b>\nWho is buying, split by trade size.\n\n" . implode("\n", $lines);
        } elseif ($tab === 'hold') {
            $d = Intel::holders($mint);
            $text = empty($d['found']) ? 'No holder history for ' . TgFmt::e($sym) . '.' :
                '👥 <b>' . TgFmt::e($sym) . " holders, 30 days</b>\n\n" . number_format($d['first']) . ' to <b>' . number_format($d['last']) . '</b> (' . TgFmt::pct($d['change'], true) . ")\nPrice over the same days " . TgFmt::pct($d['priceChange'], true) . "\n\n💬 " . TgFmt::e($d['read']);
        } else {
            $d = Intel::news($mint);
            $lines = array();
            foreach (array_slice($d['items'], 0, 5) as $n) {
                $lines[] = '📰 <b>' . TgFmt::e($n['title']) . '</b>' . "\n     " . TgFmt::e($n['source']) . ', ' . TgFmt::ago($n['ts']) . ($n['sinceThen'] !== null ? ', price since then ' . TgFmt::pct($n['sinceThen'], true) : '');
            }
            $text = '📰 <b>' . TgFmt::e($sym) . " news and insights</b>\n\n" . ($lines ? implode("\n", $lines) : 'No recent news.');
        }
        $tabs = array('sup' => '📦 Supply', 'flow' => '🐋 Tape', 'hold' => '👥 Holders', 'news' => '📰 News');
        $b = array();
        foreach ($tabs as $k => $label) {
            $b[] = TgFmt::btn(($k === $tab ? '• ' : '') . $label, self::nav($mint, 'intl', $k));
        }
        return array($text, self::foot($mint, TgFmt::grid($b, 2)));
    }

    private static function recovery($mint)
    {
        $d = Edge::recovery($mint);
        $sym = self::sym($mint);
        if (empty($d['found'])) {
            return array('⏱️ ' . TgFmt::e(isset($d['why']) ? $d['why'] : 'No large trades to measure.'), self::foot($mint));
        }
        $lines = array();
        foreach (array_slice($d['trades'], 0, 5) as $t) {
            $lines[] = ($t['kind'] === 'buy' ? '🟢' : '🔴') . ' ' . TgFmt::usd($t['usd']) . ' ' . $t['kind'] . ' moved ' . TgFmt::pct($t['move'], true) . ', half back in ' . ($t['halfMinutes'] === null ? 'n/a' : (int) $t['halfMinutes'] . ' min');
        }
        $text = '⏱️ <b>How fast ' . TgFmt::e($sym) . " pools recover</b>\nThe largest trades of the last 24 hours.\n\n" . implode("\n", $lines) .
            "\n\n🧩 Median: half the move back in <b>" . number_format((float) $d['medianHalfMinutes'], 1) . ' minutes</b>. Space the pieces of a large order about <b>' . (int) $d['spacingMinutes'] . ' minutes</b> apart.';
        return array($text, self::foot($mint, array(TgFmt::row(TgFmt::btn('🧩 Exit plan', self::nav($mint, 'exit', '100'))))));
    }

    private static function lp($mint)
    {
        $d = Lab::lp($mint, '', 10000);
        $sym = self::sym($mint);
        if (empty($d['found'])) {
            return array('💧 No pools found for ' . TgFmt::e($sym) . '.', self::foot($mint));
        }
        $lines = array();
        foreach (array_slice($d['pools'], 0, 6) as $p) {
            $lines[] = ($p['netUsd'] === null ? '⚪' : ($p['netUsd'] >= 0 ? '🟢' : '🔴')) . ' <b>' . TgFmt::e($p['dex']) . '</b> ' . TgFmt::e($p['name']) . ($p['feeTier'] !== null ? ' ' . TgFmt::pct($p['feeTier']) : '') .
                "\n     fees " . TgFmt::usd($p['feesUsd']) . ', IL ' . TgFmt::usd($p['ilUsd'] === null ? null : -$p['ilUsd']) . ', net <b>' . TgFmt::signedUsd($p['netUsd']) . '</b>' . ($p['feeApr'] !== null ? ', ' . TgFmt::pct($p['feeApr']) . ' a year' : '');
        }
        $text = '💧 <b>LP pools for ' . TgFmt::e($sym) . ' / ' . TgFmt::e($d['quote']) . "</b>\nA \$10,000 full-range position over the last 30 days: fees at real volume against impermanent loss.\n\n" . implode("\n", $lines);
        return array($text, self::foot($mint, array(TgFmt::row(TgFmt::link('🌐 LP planner', '/lp?m=' . $mint)))));
    }

    private static function swap($mint, $arg)
    {
        $side = $arg !== '' && $arg[0] === 's' ? 'sell' : 'buy';
        $usd = (int) substr($arg, 1);
        $usd = in_array($usd, array(100, 1000, 10000), true) ? $usd : 100;
        $sym = self::sym($mint);
        if ($mint === MINT_USDC) {
            return array('💱 Pick a token other than USDC to quote against USDC.', self::foot($mint));
        }
        $amount = $usd;
        if ($side === 'sell') {
            $t = Token::tolls($mint);
            $px = $t['refPrice'] ?: $t['priceUsd'];
            $amount = $usd / $px;
        }
        $q = Swap::quote($side, $mint, MINT_USDC, $amount, 100);
        $text = '💱 <b>' . ($side === 'buy' ? 'Buy ' : 'Sell ') . TgFmt::e($sym) . ' for $' . number_format($usd) . "</b>, live Jupiter quote\n\n" .
            '📤 You ' . ($side === 'buy' ? 'pay' : 'sell') . ': ' . TgFmt::amount($q['in']['amount']) . ' ' . ($side === 'buy' ? 'USDC' : TgFmt::e($sym)) . "\n" .
            '📥 You receive: <b>' . TgFmt::amount($q['out']['amount']) . ' ' . ($side === 'buy' ? TgFmt::e($sym) : 'USDC') . '</b> (' . TgFmt::usd($q['out']['usd']) . ")\n" .
            '🧱 Minimum after 1% slippage: ' . TgFmt::amount($q['out']['min']) . "\n" .
            '📉 Price impact: ' . TgFmt::pct($q['impact']) . "\n" .
            '🧾 Toll on this swap: <b>' . TgFmt::usd($q['tollUsd']) . '</b> (' . TgFmt::pct($q['tollPct']) . ")\n" .
            '🔁 Selling straight back would cost ' . TgFmt::pct($q['roundTrip']) . "\n" .
            '🧭 Route: ' . TgFmt::e($q['route']) . "\n\n" .
            ($q['cannotSellBack'] ? "⛔ Jupiter cannot quote selling this back. Do not buy what you cannot sell.\n\n" : '') .
            "⚡ <b>Buy in your wallet</b> opens a Solana Blink: your wallet shows the transaction and signs it. Tolltale never holds funds.\n" .
            'Where the Blink page does not open (some networks block dial.to), Open in Phantom or Open in Solflare signs the same swap on Tolltale inside the wallet app.';
        $base = tt_public_base();
        $blink = strpos($base, 'https://') === 0 ? 'https://dial.to/?action=' . rawurlencode('solana-action:' . $base . '/api/actions/toll/' . $mint) : null;
        // The same trade page opened inside the wallet app's own browser: no Blink client in between.
        $page = strpos($base, 'https://') === 0 ? $base . '/token/' . $mint . '#trade' : null;
        $phantom = $page ? 'https://phantom.app/ul/browse/' . rawurlencode($page) . '?ref=' . rawurlencode($base) : null;
        $solflare = $page ? 'https://solflare.com/ul/v1/browse/' . rawurlencode($page) . '?ref=' . rawurlencode($base) : null;
        $b1 = array();
        foreach (array(100, 1000, 10000) as $x) {
            $b1[] = TgFmt::btn(($side === 'buy' && $x === $usd ? '• ' : '') . 'Buy $' . ($x >= 1000 ? ($x / 1000) . 'k' : $x), self::nav($mint, 'swap', 'b' . $x));
        }
        $b2 = array();
        foreach (array(100, 1000, 10000) as $x) {
            $b2[] = TgFmt::btn(($side === 'sell' && $x === $usd ? '• ' : '') . 'Sell $' . ($x >= 1000 ? ($x / 1000) . 'k' : $x), self::nav($mint, 'swap', 's' . $x));
        }
        return array($text, self::foot($mint, array($b1, $b2,
            TgFmt::row($blink ? TgFmt::url('⚡ Buy in your wallet', $blink) : null, TgFmt::link('🌐 Swap on Tolltale', '/token/' . $mint . '#trade')),
            TgFmt::row($phantom ? TgFmt::url('Open in Phantom', $phantom) : null, $solflare ? TgFmt::url('Open in Solflare', $solflare) : null),
            TgFmt::row(TgFmt::btn('🎮 Try it in demo', self::nav($mint, 'demo', 'menu'))))));
    }

    private static function demo($mint, $arg, $chat)
    {
        $sym = self::sym($mint);
        $note = '';
        if ($arg === 'b100' || $arg === 'b1000') {
            try {
                $r = TgDemo::buy($chat, $mint, (int) substr($arg, 1));
                $note = '✅ <b>Bought</b> ' . TgFmt::amount($r['amount']) . ' ' . TgFmt::e($sym) . ' for $' . number_format((int) substr($arg, 1)) . ' test USDC, toll ' . TgFmt::usd($r['tollUsd']) . ' (' . TgFmt::pct($r['tollPct']) . ")\n\n";
            } catch (Exception $e) {
                $note = '⚠️ ' . TgFmt::e($e->getMessage()) . "\n\n";
            }
        } elseif ($arg === 'sall') {
            try {
                $r = TgDemo::sell($chat, $mint);
                $note = '✅ <b>Sold</b> all ' . TgFmt::e($sym) . ' for ' . TgFmt::usd($r['usd']) . ' test USDC, toll ' . TgFmt::usd($r['tollUsd']) . "\n\n";
            } catch (Exception $e) {
                $note = '⚠️ ' . TgFmt::e($e->getMessage()) . "\n\n";
            }
        }
        $s = TgDemo::state($chat);
        $held = isset($s['bal'][$mint]) ? $s['bal'][$mint] : 0;
        $text = $note . '🎮 <b>Demo trade ' . TgFmt::e($sym) . "</b>\nTest money at live Jupiter quotes with the real toll. Nothing is signed or sent.\n\n" .
            '💵 Test USDC: <b>' . TgFmt::amount(isset($s['bal'][MINT_USDC]) ? $s['bal'][MINT_USDC] : 0) . "</b>\n" .
            '🪙 ' . TgFmt::e($sym) . ' held: <b>' . TgFmt::amount($held) . '</b>';
        return array($text, self::foot($mint, array(
            TgFmt::row(TgFmt::btn('🟢 Buy $100', self::nav($mint, 'demo', 'b100')), TgFmt::btn('🟢 Buy $1,000', self::nav($mint, 'demo', 'b1000')), $held > 0 ? TgFmt::btn('🔴 Sell all', self::nav($mint, 'demo', 'sall')) : null),
            TgFmt::row(TgFmt::btn('🎮 Demo account', 'demo')))));
    }

    private static function alert($mint, $arg, $chat)
    {
        $sym = self::sym($mint);
        $t = Token::tolls($mint);
        $px = $t['refPrice'] ?: $t['priceUsd'];
        $note = '';
        $presets = array(
            's5' => array('kind' => 'price', 'dir' => 'below', 'level' => $px * 0.95, 'label' => 'stop 5% below'),
            's10' => array('kind' => 'price', 'dir' => 'below', 'level' => $px * 0.90, 'label' => 'stop 10% below'),
            's20' => array('kind' => 'price', 'dir' => 'below', 'level' => $px * 0.80, 'label' => 'stop 20% below'),
            's30' => array('kind' => 'price', 'dir' => 'below', 'level' => $px * 0.70, 'label' => 'stop 30% below'),
            't20' => array('kind' => 'price', 'dir' => 'above', 'level' => $px * 1.20, 'label' => 'target 20% above'),
            't50' => array('kind' => 'price', 'dir' => 'above', 'level' => $px * 1.50, 'label' => 'target 50% above'),
            'x3' => array('kind' => 'toll', 'usd' => 10000, 'level' => 3, 'label' => 'selling $10k costs over 3%'),
        );
        if (isset($presets[$arg])) {
            $a = $presets[$arg];
            $label = $a['label'];
            unset($a['label']);
            $a['mint'] = $mint;
            $a['symbol'] = $sym;
            Tg::addChatAlert($chat, $a);
            $note = '✅ <b>Alert set</b>: ' . TgFmt::e($sym) . ' ' . $label . ($a['kind'] === 'price' ? ' (' . TgFmt::price($a['level']) . ')' : '') . ". I check it every 2 minutes.\n\n";
        }
        $mine = array();
        foreach (Tg::chatAlerts($chat) as $a) {
            if (isset($a['mint']) && $a['mint'] === $mint) {
                $mine[] = (!empty($a['srvHit']) ? '🔴 ' : '🟢 ') . TgFmt::e(TgBot::describe($a));
            }
        }
        $text = $note . '🔔 <b>Alerts for ' . TgFmt::e($sym) . '</b>, price now ' . TgFmt::price($px) . "\n\n" . ($mine ? implode("\n", $mine) : 'None yet. Pick one:');
        $n = function ($label, $k) use ($mint) { return TgFmt::btn($label, TgToken::navFor($mint, 'alrt', $k)); };
        return array($text, self::foot($mint, array(
            TgFmt::row($n('🛑 -5%', 's5'), $n('🛑 -10%', 's10'), $n('🛑 -20%', 's20'), $n('🛑 -30%', 's30')),
            TgFmt::row($n('🎯 +20%', 't20'), $n('🎯 +50%', 't50'), $n('🚪 Exit > 3%', 'x3')),
            TgFmt::row(TgFmt::btn('🔔 All my alerts', 'alerts')))));
    }
}
