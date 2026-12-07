<?php
/**
 * Market-wide bot screens: the same data as the web desks (toll board, Pulse, Radar, screener, funding, stock
 * tokens, treasury, cohort backtest, fees, status, glossary, compare). Each returns array(html, keyboard).
 */
class TgMarket
{
    public static function board()
    {
        $d = Board::get();
        $rows = array_values(array_filter($d['rows'], function ($r) { return isset($r['tolls']['1000']) && $r['tolls']['1000'] !== null; }));
        usort($rows, function ($a, $b) { return $a['tolls']['1000'] <=> $b['tolls']['1000']; });
        $rows = array_slice($rows, 0, 14);
        $lines = array();
        foreach ($rows as $r) {
            $lines[] = TgFmt::light($r['tolls']['1000']) . ' <b>' . TgFmt::e($r['symbol']) . '</b>  ' . TgFmt::pct($r['tolls']['1000']) .
                '  <i>$10k: ' . (isset($r['tolls']['10000']) ? TgFmt::pct($r['tolls']['10000']) : 'n/a') . '</i>';
        }
        $dear = isset($d['dearest']['symbol']) ? "\n\n🧾 Dearest now: <b>" . TgFmt::e($d['dearest']['symbol']) . '</b> keeps ' . TgFmt::usd($d['dearest']['v'] * 1000) . ' of every $1,000' : '';
        $text = "🚦 <b>Toll board</b>\nBuy \$1,000 and sell it straight back: what you lose.\n🟢 under 0.5%  🟡 under 2%  🔴 2% or more\n\n" .
            implode("\n", $lines) . $dear . "\n\n<i>Live Jupiter quotes, " . TgFmt::ago($d['updated']) . '.</i>';
        $btns = array();
        foreach (array_slice($rows, 0, 9) as $r) {
            $btns[] = TgFmt::btn('🪙 ' . $r['symbol'], 't:' . $r['mint']);
        }
        $kb = TgFmt::grid($btns, 3);
        $kb[] = TgFmt::row(TgFmt::btn('🔄 Refresh', 'board'), TgFmt::link('🌐 Board', '/'), TgFmt::btn('⬅️ Menu', 'home'));
        return array($text, $kb);
    }

    public static function pulse($col)
    {
        $col = in_array($col, array('new', 'stretch', 'migrated'), true) ? $col : 'stretch';
        $m = null;
        try {
            $m = Pulse::market();
        } catch (Exception $e) {
            $m = null;
        }
        $d = Pulse::feed($col);
        $names = array('new' => '🆕 New pairs', 'stretch' => '🔥 Final stretch', 'migrated' => '🎓 Just migrated');
        $head = '';
        if ($m) {
            $fg = isset($m['fearGreed']['value']) ? $m['fearGreed']['value'] : null;
            $face = $fg === null ? '😐' : ($fg < 25 ? '😱' : ($fg < 45 ? '😟' : ($fg < 55 ? '😐' : ($fg < 75 ? '🙂' : '🤑'))));
            $head = $face . ' Fear and greed <b>' . TgFmt::e($fg) . '</b>   🌍 crypto ' . TgFmt::pct($m['mcapChange24h'], true) . ' 24h' .
                (isset($m['sol']['price']) ? '   ◎ SOL ' . TgFmt::price($m['sol']['price']) . ' (' . TgFmt::pct($m['sol']['chg24h'], true) . ')' : '') . "\n\n";
        }
        $lines = array();
        $btns = array();
        foreach (array_slice($d['cards'], 0, 8) as $c) {
            $dr = isset($c['depthRatio']) ? $c['depthRatio'] : null;
            $dot = $dr === null ? '⚪' : ($dr >= 0.2 ? '🟢' : ($dr >= 0.08 ? '🟡' : '🔴'));
            $lines[] = $dot . ' <b>' . TgFmt::e($c['symbol']) . '</b> ' . TgFmt::e($c['dexName']) .
                ($col === 'stretch' && isset($c['graduation']) ? '  🎓 ' . number_format($c['graduation'], 0) . '%' : '') .
                "\n     mcap " . TgFmt::usd($c['mcapUsd']) . ', liquidity ' . TgFmt::usd($c['liquidityUsd']) . ', exit depth ' . TgFmt::pct($dr) .
                ', 1h ' . (int) $c['buys1h'] . ' buys / ' . (int) $c['sells1h'] . ' sells, ' . TgFmt::ago($c['created']);
            $btns[] = TgFmt::btn('🪙 ' . $c['symbol'], 't:' . $c['mint']);
        }
        $text = '⚡ <b>Pulse: ' . $names[$col] . "</b>\n" . $head . ($lines ? implode("\n", $lines) : 'Nothing here right now.') .
            "\n\n🟢 exit depth 20% or more  🟡 8% or more  🔴 thinner\n<i>Exit depth: the SOL or USDC side of the pool against the market cap, the most sellers can be paid. " . TgFmt::ago($d['updated']) . '.</i>';
        $kb = array(TgFmt::row(TgFmt::btn(($col === 'new' ? '• ' : '') . '🆕 New', 'pulse:new'), TgFmt::btn(($col === 'stretch' ? '• ' : '') . '🔥 Stretch', 'pulse:stretch'), TgFmt::btn(($col === 'migrated' ? '• ' : '') . '🎓 Migrated', 'pulse:migrated')));
        foreach (TgFmt::grid(array_slice($btns, 0, 6), 3) as $r) {
            $kb[] = $r;
        }
        $kb[] = TgFmt::row(TgFmt::btn('🔄 Refresh', 'pulse:' . $col), TgFmt::link('🌐 Pulse', '/pulse'), TgFmt::btn('⬅️ Menu', 'home'));
        return array($text, $kb);
    }

    public static function radar($tab)
    {
        $tab = in_array($tab, array('movers', 'listings', 'attention', 'sectors'), true) ? $tab : 'movers';
        $lines = array();
        $btns = array();
        if ($tab === 'movers') {
            $d = Radar::movers('24h');
            foreach (array('gainers' => '🚀', 'losers' => '🩸') as $k => $em) {
                foreach (array_slice($d[$k], 0, $k === 'gainers' ? 6 : 4) as $r) {
                    $lines[] = $em . ' <b>' . TgFmt::e($r['symbol']) . '</b> ' . TgFmt::pct($r['change'], true) . '  🔁 $1k ' . ($r['noSell'] ? '⛔ cannot sell' : TgFmt::pct($r['toll1k'])) .
                        (isset($r['tollShare']) && $r['tollShare'] !== null ? '  <i>(eats ' . TgFmt::pct($r['tollShare']) . ' of the move)</i>' : '');
                    $btns[] = TgFmt::btn('🪙 ' . $r['symbol'], 't:' . $r['mint']);
                }
            }
            $title = "📡 <b>Radar: movers you can exit</b>\nCoinGecko's top 24h movers on Solana with a live \$1,000 round trip.";
        } elseif ($tab === 'listings') {
            $d = Radar::listings();
            foreach (array_slice($d['rows'], 0, 9) as $r) {
                $lines[] = '🆕 <b>' . TgFmt::e($r['symbol']) . '</b> listed ' . TgFmt::ago($r['listedAt']) . ', mcap ' . TgFmt::usd($r['mcapUsd']) . ', liquidity ' . TgFmt::usd($r['liquidityUsd']);
                $btns[] = TgFmt::btn('🪙 ' . $r['symbol'], 't:' . $r['mint']);
            }
            $title = "📡 <b>Radar: new CoinGecko listings on Solana</b>";
        } elseif ($tab === 'attention') {
            $d = Radar::attention();
            foreach (array_slice($d['rows'], 0, 9) as $r) {
                $lines[] = '👀 <b>' . TgFmt::e($r['symbol']) . '</b> ' . TgFmt::e(implode(', ', array_slice($r['signals'], 0, 2))) .
                    "\n     turnover " . number_format((float) $r['turnover'], 1) . 'x, exit depth ' . TgFmt::pct($r['depthRatio']) . ', liquidity ' . TgFmt::usd($r['liquidityUsd']);
                $btns[] = TgFmt::btn('🪙 ' . $r['symbol'], 't:' . $r['mint']);
            }
            $title = "📡 <b>Radar: what people are watching</b>\nTurnover is a day's volume over the pool's liquidity.";
        } else {
            $d = Radar::sectors();
            foreach (array_slice($d['solana'], 0, 6) as $r) {
                $lines[] = TgFmt::arrow($r['change24h']) . ' <b>' . TgFmt::e($r['name']) . '</b> ' . TgFmt::pct($r['change24h'], true) . ', mcap ' . TgFmt::usd($r['mcapUsd']);
            }
            $lines[] = '';
            $lines[] = '🧭 <b>On-chain narratives</b>, volume change in 6h';
            foreach (array_slice($d['narratives'], 0, 6) as $r) {
                $lines[] = '   ' . TgFmt::e($r['name']) . ' ' . TgFmt::pct($r['volChange6h'], true) . ', volume ' . TgFmt::usd($r['volume24h']);
            }
            $title = "📡 <b>Radar: Solana sectors</b>";
        }
        $tabs = array('movers' => '🚀 Movers', 'listings' => '🆕 Listings', 'attention' => '👀 Attention', 'sectors' => '🧭 Sectors');
        $kb = array();
        $t = array();
        foreach ($tabs as $k => $label) {
            $t[] = TgFmt::btn(($k === $tab ? '• ' : '') . $label, 'radar:' . $k);
        }
        $kb = array_merge($kb, TgFmt::grid($t, 2));
        foreach (TgFmt::grid(array_slice($btns, 0, 6), 3) as $r) {
            $kb[] = $r;
        }
        $kb[] = TgFmt::row(TgFmt::btn('🔄 Refresh', 'radar:' . $tab), TgFmt::link('🌐 Radar', '/radar'), TgFmt::btn('⬅️ Menu', 'home'));
        return array($title . "\n\n" . implode("\n", $lines) . "\n\n<i>" . TgFmt::ago($d['updated']) . '.</i>', $kb);
    }

    public static function screener($maxPct)
    {
        $max = in_array($maxPct, array('0.5', '1', '2', '5'), true) ? (float) $maxPct : 1.0;
        $d = Lab::screener();
        $pass = $watch = $avoid = array();
        foreach ($d['rows'] as $r) {
            $t = isset($r['tolls']['1000']) ? $r['tolls']['1000'] : null;
            $powers = array();
            if (!empty($r['mintAuthority'])) {
                $powers[] = 'can mint';
            }
            if (!empty($r['freezeAuthority'])) {
                $powers[] = 'can freeze';
            }
            if (!empty($r['permanentDelegate'])) {
                $powers[] = 'can move tokens';
            }
            $line = '<b>' . TgFmt::e($r['symbol']) . '</b> ' . TgFmt::pct($t);
            if (!empty($r['noSell']) || $powers) {
                $avoid[] = '🔴 ' . $line . ' <i>' . (!empty($r['noSell']) ? 'cannot sell back' : implode(', ', $powers)) . '</i>';
            } elseif ($t === null || $t * 100 > $max) {
                $watch[] = '🟡 ' . $line . ' <i>above ' . $max . '%</i>';
            } else {
                $pass[] = '🟢 ' . $line;
            }
        }
        $text = "🧪 <b>Screener</b>\nRules: \$1,000 round trip at most <b>" . $max . "%</b>, no mint, freeze or move powers, Jupiter can sell it back.\n\n" .
            '✅ <b>Pass ' . count($pass) . "</b>\n" . implode("\n", $pass) . "\n\n👀 <b>Watch " . count($watch) . "</b>\n" . implode("\n", $watch) .
            "\n\n⛔ <b>Avoid " . count($avoid) . "</b>\n" . implode("\n", $avoid) . "\n\n<i>" . TgFmt::ago($d['updated']) . '.</i>';
        $b = array();
        foreach (array('0.5', '1', '2', '5') as $x) {
            $b[] = TgFmt::btn(($x === (string) $maxPct || ($maxPct === '' && $x === '1') ? '• ' : '') . 'max ' . $x . '%', 'scr:' . $x);
        }
        return array($text, array($b, TgFmt::row(TgFmt::link('🌐 Screener', '/screener'), TgFmt::btn('⬅️ Menu', 'home'))));
    }

    public static function funding()
    {
        $d = Funding::desk();
        $coins = $d['coins'];
        usort($coins, function ($a, $b) { return ($b['oi'] ?: 0) <=> ($a['oi'] ?: 0); });
        $lines = array();
        $btns = array();
        foreach (array_slice($coins, 0, 10) as $c) {
            if ($c['aprWeighted'] === null) {
                continue;
            }
            $lines[] = TgFmt::arrow($c['aprWeighted']) . ' <b>' . TgFmt::e($c['symbol']) . '</b>  ' . TgFmt::pct($c['aprWeighted'], true) . ' a year  <i>OI ' . TgFmt::usd($c['oi']) . '</i>';
            $btns[] = TgFmt::btn('💸 ' . $c['symbol'], 'fd:' . $c['id']);
        }
        $text = "💸 <b>Futures fees on Solana tokens</b>\nFutures traders pay each other a small fee every few hours. Shown as a yearly rate.\n📈 people betting on a rise pay those betting on a fall\n📉 the other way round\n\n" .
            implode("\n", $lines) . "\n\nTap a coin for every venue, the best place to short or long, and the carry trade.\n<i>CoinGecko derivatives data, " . TgFmt::ago($d['updated']) . '.</i>';
        $kb = TgFmt::grid(array_slice($btns, 0, 9), 3);
        $kb[] = TgFmt::row(TgFmt::btn('🔄 Refresh', 'fund'), TgFmt::link('🌐 Funding desk', '/funding'), TgFmt::btn('⬅️ Menu', 'home'));
        return array($text, $kb);
    }

    public static function fundingCoin($id)
    {
        $d = Funding::desk();
        $c = null;
        foreach ($d['coins'] as $x) {
            if ($x['id'] === $id) {
                $c = $x;
            }
        }
        if (!$c) {
            return array('🤔 No funding data for that coin.', array(TgFmt::row(TgFmt::btn('💸 Funding', 'fund'), TgFmt::btn('⬅️ Menu', 'home'))));
        }
        $v = $c['venues'];
        usort($v, function ($a, $b) { return ($b['oi'] ?: 0) <=> ($a['oi'] ?: 0); });
        $lines = array();
        foreach (array_slice($v, 0, 8) as $x) {
            $lines[] = TgFmt::arrow($x['apr']) . ' ' . TgFmt::e($x['market']) . '  <b>' . TgFmt::pct($x['apr'], true) . '</b>' . ($x['basis'] !== null ? '  basis ' . TgFmt::pct($x['basis'], true) : '') .
                '  <i>OI ' . TgFmt::usd($x['oi']) . ($x['confidence'] === 'assumed' ? ', interval assumed' : '') . '</i>';
        }
        $carry = '';
        if (!empty($c['bestShort']) && !empty($c['mint'])) {
            $rt = null;
            try {
                $t = Token::tolls($c['mint']);
                foreach ($t['rows'] as $r) {
                    if ((int) $r['usd'] === 10000 && !empty($r['ok'])) {
                        $rt = $r['roundTrip'];
                    }
                }
            } catch (Exception $e) {
                $rt = null;
            }
            $apr = $c['bestShort']['apr'];
            $carry = "\n\n🧮 <b>Carry trade</b>: buy " . TgFmt::e($c['symbol']) . ' on Solana and short the perp on <b>' . TgFmt::e($c['bestShort']['market']) . '</b> to earn ' . TgFmt::pct($apr, true) . ' a year.' .
                ($rt !== null && $apr > 0 ? ' The $10,000 Solana round trip costs ' . TgFmt::pct($rt) . ', paid back by funding in about <b>' . TgFmt::plural(max(1, (int) ceil($rt / ($apr / 365))), 'day') . '</b> (perp fees extra).' : '');
        }
        $text = '💸 <b>' . TgFmt::e($c['symbol']) . " funding by venue</b>\nOI weighted " . TgFmt::pct($c['aprWeighted'], true) . ' a year, median ' . TgFmt::pct($c['aprMedian'], true) .
            ', spread between venues ' . TgFmt::pct($c['spreadApr']) . "\n\n" . implode("\n", $lines) .
            (!empty($c['bestLong']) ? "\n\n🟢 Cheapest to be long: <b>" . TgFmt::e($c['bestLong']['market']) . '</b> ' . TgFmt::pct($c['bestLong']['apr'], true) : '') .
            (!empty($c['bestShort']) ? "\n🔵 Best paid to be short: <b>" . TgFmt::e($c['bestShort']['market']) . '</b> ' . TgFmt::pct($c['bestShort']['apr'], true) : '') . $carry .
            "\n\n<i>" . TgFmt::ago($d['updated']) . '.</i>';
        return array($text, array(
            TgFmt::row(TgFmt::btn('🔔 Alert at +20% a year', 'fa:' . $c['id']), !empty($c['mint']) ? TgFmt::btn('🪙 Token card', 't:' . $c['mint']) : null),
            TgFmt::row(TgFmt::btn('🔄 Refresh', 'fd:' . $c['id']), TgFmt::btn('💸 All coins', 'fund'), TgFmt::btn('⬅️ Menu', 'home')),
        ));
    }

    public static function stocks($tab)
    {
        $tab = $tab === 'wknd' ? 'wknd' : 'prem';
        $lines = array();
        $btns = array();
        if ($tab === 'prem') {
            $d = Stocks::desk();
            $rows = array();
            foreach ($d['assets'] as $a) {
                foreach ($a['tokens'] as $t) {
                    if ($t['premium'] !== null && empty($t['thin']) && empty($t['unreliable'])) {
                        $rows[] = array($a, $t);
                    }
                }
            }
            usort($rows, function ($x, $y) { return abs($y[1]['premium']) <=> abs($x[1]['premium']); });
            foreach (array_slice($rows, 0, 10) as $p) {
                list($a, $t) = $p;
                $lines[] = ($t['premium'] >= 0 ? '🔺' : '🔻') . ' <b>' . TgFmt::e($t['symbol']) . '</b> ' . TgFmt::e($t['issuer']) . '  ' . TgFmt::pct($t['premium'], true) .
                    ' vs ' . TgFmt::e($a['ticker']) . ' ' . TgFmt::price($a['ref']['price']) . '  <i>toll $1k ' . TgFmt::pct($t['roundTrip1k']) . '</i>';
                $btns[] = TgFmt::btn('📊 ' . $t['symbol'], 't:' . $t['mint']);
            }
            $text = "📊 <b>Stock tokens: premium to the listed share</b>\nWhat \$1,000 fills at on Jupiter, against the share price times the issuer's dividend multiplier. 🔺 premium  🔻 discount\n\n" .
                implode("\n", $lines) . "\n\n<i>Share prices from Yahoo Finance, delayed; " . TgFmt::ago($d['updated']) . '.</i>';
        } else {
            $d = Edge::weekendGaps();
            foreach (array_slice($d['rows'], 0, 10) as $r) {
                $live = !empty($r['live']) ? '  ➡️ next open ' . TgFmt::price($r['live']['impliedOpen']) . ' (' . TgFmt::pct($r['live']['tokenMove'], true) . ')' : '';
                $lines[] = '📅 <b>' . TgFmt::e($r['ticker']) . '</b> called ' . (int) round($r['hitRate'] * $r['counted']) . ' of ' . (int) $r['counted'] . ' Monday opens, miss ' . TgFmt::pct($r['meanError']) . $live;
            }
            $text = "📅 <b>Weekend gaps</b>\nStock tokens trade all weekend. How often their weekend move called the direction of Monday's open, and what they imply now.\n\n" .
                implode("\n", $lines) . "\n\n<i>CoinGecko RWA hourly prices against Yahoo daily bars; " . TgFmt::ago($d['updated']) . '.</i>';
        }
        $kb = array(TgFmt::row(TgFmt::btn(($tab === 'prem' ? '• ' : '') . '🔺 Premiums', 'stk:prem'), TgFmt::btn(($tab === 'wknd' ? '• ' : '') . '📅 Weekend gaps', 'stk:wknd')));
        foreach (TgFmt::grid(array_slice($btns, 0, 6), 3) as $r) {
            $kb[] = $r;
        }
        $kb[] = TgFmt::row(TgFmt::link('🌐 Stock desk', '/stocks'), TgFmt::btn('⬅️ Menu', 'home'));
        return array($text, $kb);
    }

    public static function treasury($tab)
    {
        $tab = in_array($tab, array('stab', 'lst', 'depeg', 'corp'), true) ? $tab : 'stab';
        $lines = array();
        if ($tab === 'stab' || $tab === 'lst') {
            $d = Treasury::desk();
            if ($tab === 'stab') {
                foreach ($d['stables'] as $s) {
                    $x = isset($s['exits']['1000000']) ? $s['exits']['1000000'] : null;
                    $lines[] = TgFmt::light($x === null ? null : $x / 5) . ' <b>' . TgFmt::e($s['symbol']) . '</b>  $1M exit costs <b>' . TgFmt::pct($x) . '</b>  <i>$100k ' . TgFmt::pct(isset($s['exits']['100000']) ? $s['exits']['100000'] : null) . '</i>' .
                        (!empty($s['controls']['freeze']) ? ' ❄️' : '');
                }
                $title = "🏦 <b>Treasury: selling stablecoins into USDC</b>\nWhat \$1,000,000 costs to exit on Solana right now. ❄️ issuer can freeze.";
            } else {
                foreach ($d['lsts'] as $s) {
                    $lines[] = '💧 <b>' . TgFmt::e($s['symbol']) . '</b>  ' . number_format($s['solPerToken'], 4) . ' SOL each, 10,000 into SOL costs <b>' . TgFmt::pct(isset($s['exits']['10000']) ? $s['exits']['10000'] : null) . '</b>';
                }
                $title = "🏦 <b>Treasury: liquid staking tokens into SOL</b>";
            }
        } elseif ($tab === 'depeg') {
            $d = Edge::depeg();
            foreach ($d['rows'] as $r) {
                $lines[] = ($r['min'] < 0.99 ? '⚠️' : '✅') . ' <b>' . TgFmt::e($r['symbol']) . '</b> now ' . TgFmt::price($r['price']) . ', low ' . TgFmt::price($r['min']) . ' ' . TgFmt::ago($r['minAt']) .
                    ', ' . (int) $r['hoursBelow995'] . ' h under $0.995';
            }
            $title = "🏦 <b>Stablecoin depegs, last 90 days</b>";
        } else {
            $d = Intel::companies();
            foreach (array_slice($d['companies'], 0, 8) as $c) {
                $lines[] = '🏢 <b>' . TgFmt::e($c['name']) . '</b> ' . TgFmt::amount($c['sol']) . ' SOL (' . TgFmt::usd($c['usd']) . '), ' . number_format($c['daysAt10pct'], 1) . ' days to sell';
            }
            $title = "🏦 <b>Companies holding SOL</b>\n" . TgFmt::amount($d['totalSol']) . ' SOL in total. Days to sell at 10% of Solana DEX volume.';
        }
        $tabs = array('stab' => '💵 Stables', 'lst' => '💧 LSTs', 'depeg' => '⚠️ Depegs', 'corp' => '🏢 Companies');
        $t = array();
        foreach ($tabs as $k => $label) {
            $t[] = TgFmt::btn(($k === $tab ? '• ' : '') . $label, 'tre:' . $k);
        }
        $kb = TgFmt::grid($t, 2);
        $kb[] = TgFmt::row(TgFmt::link('🌐 Treasury desk', '/treasury'), TgFmt::btn('⬅️ Menu', 'home'));
        return array($title . "\n\n" . implode("\n", $lines) . "\n\n<i>" . TgFmt::ago($d['updated']) . '.</i>', $kb);
    }

    public static function cohort($dex)
    {
        $d = Lab::cohort($dex, 7, 1, 24, 10000, 0.25, 1);
        $p = $d['params'];
        $s24 = isset($d['survival']['24']) ? $d['survival']['24'] : null;
        $text = '🧬 <b>Cohort backtest: ' . TgFmt::e($p['dexName']) . "</b>\nEvery pool launched in a 12 hour window 7 days ago, dead ones included. Rule: buy 1 hour after launch if it traded \$10k, sell 24 hours later, paying 0.25% fee and 1% slippage each way.\n\n" .
            '🚀 Launched: <b>' . (int) $d['launched'] . "</b>\n" .
            '✅ Met the rule: <b>' . (int) $d['traded'] . "</b>\n" .
            '💀 Dead by the exit: <b>' . (int) $d['dead'] . "</b>\n" .
            '🏆 Win rate after costs: <b>' . TgFmt::pct($d['winRate']) . "</b>\n" .
            '📊 Median result: <b>' . TgFmt::pct($d['median'], true) . '</b>, best ' . TgFmt::pct($d['best'], true) . ', worst ' . TgFmt::pct($d['worst'], true) . "\n" .
            '⏳ Still trading after a day: <b>' . TgFmt::pct($s24) . "</b> of all launches\n\n<i>No survivorship bias: CoinGecko keeps pools that have died. " . TgFmt::ago($d['updated']) . '.</i>';
        $b = array();
        foreach (Lab::$cohortDexes as $k => $v) {
            $b[] = TgFmt::btn(($k === $p['dex'] ? '• ' : '') . $v, 'coh:' . $k);
        }
        $kb = TgFmt::grid($b, 2);
        $kb[] = TgFmt::row(TgFmt::link('🌐 Change the rule', '/cohort'), TgFmt::btn('⬅️ Menu', 'home'));
        return array($text, $kb);
    }

    public static function fees()
    {
        $f = Treasury::fees();
        $tip = null;
        try {
            $tip = Jito::tip();
        } catch (Exception $e) {
            $tip = null;
        }
        $sol = Swap::solUsd();
        $text = "⛽ <b>Network fees right now</b>\nPriority fees paid to write the busiest swap accounts, last " . (int) $f['slots'] . " slots.\n\n" .
            '🟢 Typical swap: <b>' . TgFmt::usd($f['swapUsd']['median']) . '</b> (' . number_format($f['swapLamports']['median']) . " lamports)\n" .
            '🟠 Busy (90th percentile): <b>' . TgFmt::usd($f['swapUsd']['p90']) . "</b>\n" .
            ($tip ? '🛡️ Jito tip for private sending: <b>' . number_format($tip['lamports']) . ' lamports</b>' . ($sol ? ' (' . TgFmt::usd($tip['lamports'] / 1e9 * $sol) . ')' : '') . "\n" : '') .
            "\nPrivate sending through Jito keeps a swap off the public path to the validator, and a swap that would fail does not land and costs nothing.\n" . TgFmt::stamp();
        return array($text, array(TgFmt::row(TgFmt::btn('🔄 Refresh', 'fees'), TgFmt::btn('⬅️ Menu', 'home'))));
    }

    public static function status()
    {
        $s = Status::get();
        $cg = $s['coingecko'];
        $desks = array();
        foreach ($s['desks'] as $d) {
            $desks[] = ($d['ageSec'] !== null && $d['ageSec'] < 1800 ? '🟢' : '🟡') . ' ' . TgFmt::e($d['name']) . ' ' . ($d['ageSec'] === null ? 'not built yet' : TgFmt::ago(time() - $d['ageSec']));
        }
        $text = "📶 <b>Data status</b>\n\n🦎 CoinGecko: <b>" . (int) $cg['endpointsUsed'] . '</b> endpoints, ' . number_format($cg['todayUsed']) . ' calls today of ' . number_format($cg['todayCap']) .
            ', ' . number_format($cg['monthlyRemaining']) . " left this month\n🪐 Jupiter: " . (int) $s['jupiter']['usedThisMinute'] . ' of ' . (int) $s['jupiter']['perMinute'] . " quotes this minute\n\n" .
            implode("\n", $desks) . "\n\n" . TgFmt::stamp();
        return array($text, array(TgFmt::row(TgFmt::btn('🔄 Refresh', 'status'), TgFmt::link('🌐 Status page', '/status'), TgFmt::btn('⬅️ Menu', 'home'))));
    }

    public static function learn($page)
    {
        $words = Glossary::words();
        $per = 5;
        $pages = (int) ceil(count($words) / $per);
        $page = max(0, min($pages - 1, (int) $page));
        $lines = array();
        foreach (array_slice($words, $page * $per, $per) as $w) {
            $lines[] = '📘 <b>' . TgFmt::e($w[1]) . "</b>\n" . TgFmt::e($w[2]);
        }
        $text = '📚 <b>Words explained</b>  ' . ($page + 1) . ' of ' . $pages . "\n\n" . implode("\n\n", $lines);
        return array($text, array(
            TgFmt::row($page > 0 ? TgFmt::btn('◀️ Back', 'learn:' . ($page - 1)) : null, $page < $pages - 1 ? TgFmt::btn('Next ▶️', 'learn:' . ($page + 1)) : null),
            TgFmt::row(TgFmt::link('🌐 Start here', '/learn'), TgFmt::btn('⬅️ Menu', 'home')),
        ));
    }

    /** Round trips by size for up to four tokens side by side. */
    public static function compare($queries)
    {
        $lines = array();
        $btns = array();
        foreach (array_slice($queries, 0, 4) as $q) {
            try {
                $mint = Mcp::resolve($q);
                $ov = Token::overview($mint);
                $t = Token::tolls($mint);
            } catch (Exception $e) {
                $lines[] = '🤔 ' . TgFmt::e($q) . ': ' . TgFmt::e($e->getMessage());
                continue;
            }
            $by = array();
            foreach ($t['rows'] as $r) {
                if (!empty($r['ok'])) {
                    $by[(string) $r['usd']] = $r['roundTrip'];
                }
            }
            $g = function ($k) use ($by) { return isset($by[$k]) ? $by[$k] : null; };
            $lines[] = TgFmt::light($g('1000')) . ' <b>' . TgFmt::e($ov['token']['symbol']) . "</b>\n     $100 " . TgFmt::pct($g('100')) . ',  $1k ' . TgFmt::pct($g('1000')) . ',  $10k ' . TgFmt::pct($g('10000')) .
                ',  $50k ' . TgFmt::pct($g('50000')) . "\n     🚪 under 3% loss: " . (isset($t['exit']['p3']['usd']) ? TgFmt::usd($t['exit']['p3']['usd']) : 'n/a');
            $btns[] = TgFmt::btn('🪙 ' . $ov['token']['symbol'], 't:' . $mint);
        }
        $text = "⚖️ <b>Compare round trips</b>\n\n" . implode("\n\n", $lines) . "\n\n<i>Live Jupiter quotes.</i>";
        $kb = TgFmt::grid($btns, 4);
        $kb[] = TgFmt::back();
        return array($text, $kb);
    }
}
