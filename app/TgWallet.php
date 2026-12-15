<?php
/**
 * The bot's wallet screens, the same five tabs as the web wallet page: Holdings (what it holds and returns if sold
 * now), Trade costs (the fill audit), Profit (exit PnL), Pool deposits (LP positions) and Daily risk (portfolio risk).
 * Callback data: "w:<tab>:<address>".
 */
class TgWallet
{
    private static function tabs($addr, $tab)
    {
        $t = array('hold' => 'Holdings', 'aud' => 'Trade costs', 'pnl' => 'Profit', 'lp' => 'Pool deposits', 'risk' => 'Daily risk');
        $b = array();
        foreach ($t as $k => $label) {
            $b[] = TgFmt::btn(TgFmt::sel($k === $tab, $label), 'w:' . $k . ':' . $addr);
        }
        $kb = TgFmt::grid($b, 3);
        $kb[] = TgFmt::row(TgFmt::btn('Refresh', 'w:' . $tab . ':' . $addr), TgFmt::url('Solscan', 'https://solscan.io/account/' . $addr), TgFmt::link('Web', '/wallet/' . $addr), TgFmt::btn('Menu', 'home'));
        return $kb;
    }

    public static function screen($tab, $addr)
    {
        if (!tt_is_address($addr)) {
            return array('That is not a Solana address.', array(TgFmt::back()));
        }
        $tab = in_array($tab, array('hold', 'aud', 'pnl', 'lp', 'risk'), true) ? $tab : 'hold';
        $head = '<b>Wallet ' . TgFmt::e(TgFmt::short($addr)) . "</b>\n<code>" . TgFmt::e($addr) . "</code>\n\n";
        $tok = function ($mint, $sym) { return TgFmt::tokenLink($mint, $sym !== null && $sym !== '' ? $sym : TgFmt::short($mint)); };
        if ($tab === 'hold') {
            $d = Wallet::holdings($addr);
            $lines = array();
            foreach (array_slice($d['holdings'], 0, 10) as $h) {
                $name = $tok($h['mint'], $h['symbol']);
                $st = isset($h['status']) ? $h['status'] : 'skipped';
                if ($st === 'cash') {
                    $lines[] = $name . ' ' . TgFmt::usd($h['valueUsd']) . ', already cash';
                } elseif ($st === 'quoted') {
                    $lines[] = TgFmt::light($h['toll']) . ' ' . $name . ' ' . TgFmt::usd($h['valueUsd']) . ', sells for ' . TgFmt::usd($h['exitUsd']) .
                        ($h['toll'] !== null && $h['toll'] >= 0.0005 ? ', loses ' . TgFmt::pct($h['toll']) : ', almost nothing lost');
                } elseif ($st === 'noroute') {
                    $lines[] = '[cannot sell] ' . $name . ' ' . TgFmt::usd($h['valueUsd']) . ', no buyer found right now';
                } else {
                    $lines[] = '[not checked] ' . $name . ' ' . TgFmt::usd($h['valueUsd']) . ', sale price not checked this time';
                }
            }
            $gap = (float) $d['paperGapUsd'];
            $text = $head . "<b>What this wallet holds</b>, and the cash it would get by selling each one right now.\n\n" .
                'Worth on paper: <b>' . TgFmt::usd($d['totalUsd']) . "</b>\n" .
                'Cash if it sold now: <b>' . TgFmt::usd($d['exitUsd']) . "</b>\n" .
                ($gap > max(1.0, 0.01 * (float) $d['quotedUsd']) ? TgFmt::usd($gap) . " of its value could not become cash right now: the pools do not have enough buyers.\n" : '') .
                (!empty($d['unquoted']) ? TgFmt::plural($d['unquoted'], 'token') . " could not be priced for selling this time.\n" : '') . "\n" .
                ($lines ? "Tap a token to scan it. Cost to sell: [low] under 0.5%, [mid] under 2%, [high] 2% or more.\n" . implode("\n", $lines) : 'This wallet holds nothing worth more than $1.');
        } elseif ($tab === 'aud') {
            // The bot may answer updates one by one (polling), so fees get a short wait; the card says how many are in.
            $d = Wallet::audit($addr, 30, 1, 8);
            $s = $d['summary'];
            if ((int) $s['allTx'] === 0) {
                $text = $head . "<b>What its trades really cost</b> (last 30 days)\n\nNo swaps in the last 30 days.";
            } else {
                $pc = function ($bps) { return number_format(abs((float) $bps) / 100, 2) . '%'; };
                $dex = array();
                foreach (array_slice($d['dexes'], 0, 4) as $x) {
                    $dex[] = '   ' . TgFmt::e(Wallet::dexLabel($x['dex'])) . ': ' . TgFmt::plural($x['n'], 'swap') . ', ' . ($x['bps'] < 0 ? 'got ' . $pc($x['bps']) . ' better than the pool price' : 'lost ' . $pc($x['bps']) . ' each');
                }
                $text = $head . "<b>What its trades really cost</b> (last 30 days)\nIts biggest swaps, each compared with the pool's own trades just before it.\n\n" .
                    'Swaps checked: ' . (int) $s['analyzedTx'] . ' of ' . (int) $s['allTx'] . ', ' . TgFmt::usd($s['volumeUsd']) . " traded\n" .
                    'Hidden cost: <b>' . TgFmt::usd($s['totalUsd']) . '</b>' . ((float) $s['volumeUsd'] > 0 ? ', about ' . TgFmt::pct($s['totalUsd'] / $s['volumeUsd']) . ' of the money traded' : '') . "\n" .
                    '   pool fees and price moves: ' . TgFmt::usd($s['poolUsd']) . "\n" .
                    '   taken by sandwich bots: ' . TgFmt::usd($s['sandwichUsd']) . ' on ' . TgFmt::plural($s['sandwichedTx'], 'swap') . "\n" .
                    '   network fees ' . TgFmt::usd($s['feesUsd']) . ', Jito tips ' . TgFmt::usd($s['tipsUsd']) . "\n" .
                    (!empty($s['feesMissingTx']) ? '   (fees found for ' . ((int) $s['analyzedTx'] - (int) $s['feesMissingTx']) . ' of ' . (int) $s['analyzedTx'] . " swaps so far; open this tab again in a minute for the rest)\n" : '') . "\n" .
                    ($dex ? "<b>By exchange</b>\n" . implode("\n", $dex) . "\n\n" : '') .
                    '<i>A sandwich bot buys just before you and sells just after, so you pay a worse price.</i>';
            }
        } elseif ($tab === 'pnl') {
            $d = Edge::exitPnl($addr);
            $lines = array();
            foreach (array_slice(isset($d['rows']) ? $d['rows'] : array(), 0, 8) as $r) {
                $lines[] = $tok($r['mint'], $r['symbol']) . ': on paper ' . TgFmt::signedUsd($r['unrealized']) .
                    ', selling costs ' . TgFmt::usd($r['exitToll']) . ', takes home <b>' . TgFmt::signedUsd($r['afterExit']) . '</b>';
            }
            $text = $head . "<b>Profit if it sold now</b>\nProfit on paper for what it still holds, minus what selling would really cost today.\n\n" .
                (empty($d['rows']) ? 'No token here with a known buy price, so there is no profit to show.' :
                    'Profit or loss on paper: ' . TgFmt::signedUsd($d['heldUnrealized']) . "\nCost of selling now: " . TgFmt::usd($d['exitToll']) . "\nWhat it could take home: <b>" . TgFmt::signedUsd($d['heldAfterExit']) .
                    "</b>\nProfit already taken, all time: " . TgFmt::signedUsd($d['realized']) . "\n\nTap a token to scan it.\n" . implode("\n", $lines));
        } elseif ($tab === 'lp') {
            $d = LpPos::wallet($addr);
            $open = array_values(array_filter($d['positions'], function ($p) { return $p['liquidity'] > 0; }));
            $lines = array();
            foreach (array_slice($open, 0, 8) as $p) {
                $lines[] = '<b>' . TgFmt::e($p['pair']) . '</b> on ' . TgFmt::e($p['dex']) . ' ' . TgFmt::usd($p['valueUsd']) .
                    ($p['inRange'] ? ', earning ' . TgFmt::usd($p['perDayUsd']) . ' a day' : ', not earning: the price is ' . ($p['price'] < $p['low'] ? 'below' : 'above') . ' its range') .
                    "\n     range " . (!empty($p['fullRange']) ? 'full, every price' : TgFmt::price($p['low']) . ' to ' . TgFmt::price($p['high'])) . ', price now ' . TgFmt::price($p['price']);
            }
            $t = $d['totals'];
            $text = $head . "<b>Pool deposits</b> (Orca, Raydium and Meteora)\nMoney this wallet put into trading pools to earn fees. A deposit earns only while the price stays inside its range.\n\n" .
                ($open ? 'Worth <b>' . TgFmt::usd($t['valueUsd']) . '</b>, earning about ' . TgFmt::usd($t['perDayUsd']) . ' a day' . ((int) $t['outOfRange'] ? ', ' . TgFmt::plural($t['outOfRange'], 'deposit') . ' not earning now' : '') . "\n\n" . implode("\n", $lines) .
                    (count($open) > 8 ? "\n...and " . (count($open) - 8) . ' more' : '') : 'No open deposit in Orca, Raydium or Meteora pools (' . (int) $d['nftsScanned'] . ' NFTs and ' . (int) (isset($d['dlmmScanned']) ? $d['dlmmScanned'] : 0) . ' Meteora positions checked).');
        } else {
            $h = Wallet::holdings($addr);
            $ps = array();
            foreach ($h['holdings'] as $x) {
                if (empty($x['stable']) && $x['valueUsd'] > 1) {
                    $ps[] = array('mint' => $x['mint'], 'usd' => $x['valueUsd']);
                }
            }
            $ps = array_slice($ps, 0, 8);
            $text = $head . self::riskText($ps);
        }
        return array($text, self::tabs($addr, $tab));
    }

    /** Portfolio risk for positions array(mint, usd): VaR, worst day, exit cost, each position's share. */
    public static function riskText($ps)
    {
        if (!$ps) {
            return "<b>Daily risk</b>\n\nNothing to measure here (stablecoins are left out).";
        }
        // New tokens may share too few days of prices with the rest: the smallest are left out until the others can be measured.
        try {
            $r = Edge::riskFit($ps);
            $left = (int) $r['leftOut'];
        } catch (UpstreamError $e) {
            $r = null;
            $left = 0;
        }
        if (!$r || empty($r['found'])) {
            return "<b>Daily risk</b>\n\nThese tokens are too new: they need 15 days of prices in common.";
        }
        $lines = array();
        foreach ($r['positions'] as $p) {
            $lines[] = '   ' . TgFmt::e($p['symbol']) . ' ' . TgFmt::usd($p['usd']) . ': ' . TgFmt::pct($p['weight']) . ' of the money, <b>' . TgFmt::pct($p['riskShare']) . '</b> of the risk, selling costs ' . TgFmt::pct($p['exitCost']);
        }
        return "<b>How much it could lose in a day</b>\nFor " . TgFmt::usd($r['valueUsd']) . ' of tokens, from ' . (int) $r['days'] . " days of prices.\n\n" .
            'On a bad day (1 in 20): could lose <b>' . TgFmt::usd($r['var95']) . "</b>\n" .
            'On a very bad day (1 in 100): could lose <b>' . TgFmt::usd($r['var99']) . "</b>\n" .
            'Worst day in these ' . (int) $r['days'] . ' days: ' . TgFmt::usd($r['worstDay']) . "\n" .
            'Selling everything now costs ' . TgFmt::usd($r['exitCostUsd']) . ', so a very bad day plus selling: <b>' . TgFmt::usd($r['lvar99']) . "</b>\n\n" .
            "Where the risk sits:\n" . implode("\n", $lines) . (!empty($r['skipped']) || $left ? "\n\n<i>Left out for too little shared price history: " . (count($r['skipped']) + $left) . ' smaller ' . ((count($r['skipped']) + $left) === 1 ? 'position' : 'positions') . '.</i>' : '');
    }
}
