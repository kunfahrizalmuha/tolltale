<?php
/**
 * A demo account per Telegram chat, kept on the server: 10 SOL and 1,000 USDC of test money, traded at live
 * Jupiter quotes with the real toll. Nothing is signed or sent. Same rules as the web demo account.
 */
class TgDemo
{
    const SOL = 10;
    const USDC = 1000;

    private static function file($chat)
    {
        $d = TT_DATA . '/tg/demo';
        if (!is_dir($d)) {
            @mkdir($d, 0775, true);
        }
        return $d . '/' . preg_replace('/[^0-9-]/', '', (string) $chat) . '.json';
    }

    public static function state($chat)
    {
        $f = self::file($chat);
        $s = is_file($f) ? json_decode((string) file_get_contents($f), true) : null;
        if (!is_array($s)) {
            $s = self::fresh();
            self::save($chat, $s);
        }
        return $s;
    }

    private static function fresh()
    {
        return array('created' => time(), 'start' => array('sol' => self::SOL, 'usdc' => self::USDC, 'solPrice' => Swap::solUsd()),
            'bal' => array(MINT_SOL => self::SOL, MINT_USDC => self::USDC), 'meta' => array(MINT_SOL => 'SOL', MINT_USDC => 'USDC'), 'trades' => array());
    }

    private static function save($chat, $s)
    {
        $f = self::file($chat);
        file_put_contents($f . '.tmp', json_encode($s), LOCK_EX);
        @rename($f . '.tmp', $f);
    }

    public static function reset($chat)
    {
        self::save($chat, self::fresh());
    }

    private static function symbol($mint)
    {
        if ($mint === MINT_SOL) {
            return 'SOL';
        }
        try {
            $ov = Token::overview($mint);
            return !empty($ov['found']) ? $ov['token']['symbol'] : substr($mint, 0, 4);
        } catch (Exception $e) {
            return substr($mint, 0, 4);
        }
    }

    /** Buys $usd of a token with test USDC at a live quote. */
    public static function buy($chat, $mint, $usd)
    {
        if ($mint === MINT_USDC) {
            throw new UpstreamError('Pick a token other than USDC.');
        }
        $s = self::state($chat);
        $have = isset($s['bal'][MINT_USDC]) ? $s['bal'][MINT_USDC] : 0;
        if ($have + 1e-9 < $usd) {
            throw new UpstreamError('Not enough test USDC: you have ' . number_format($have, 2) . '. Sell something or reset the demo account.');
        }
        $q = Swap::quote('buy', $mint, MINT_USDC, $usd, 100);
        $s['bal'][MINT_USDC] = $have - $usd;
        $s['bal'][$mint] = (isset($s['bal'][$mint]) ? $s['bal'][$mint] : 0) + $q['out']['amount'];
        $s['meta'][$mint] = self::symbol($mint);
        array_unshift($s['trades'], array('ts' => time(), 'side' => 'buy', 'mint' => $mint, 'symbol' => $s['meta'][$mint], 'usd' => $usd, 'amount' => $q['out']['amount'], 'tollUsd' => $q['tollUsd'], 'tollPct' => $q['tollPct']));
        $s['trades'] = array_slice($s['trades'], 0, 100);
        self::save($chat, $s);
        return array('amount' => $q['out']['amount'], 'tollUsd' => $q['tollUsd'], 'tollPct' => $q['tollPct']);
    }

    /** Sells everything held of a token into test USDC at a live quote. */
    public static function sell($chat, $mint)
    {
        $s = self::state($chat);
        $amt = isset($s['bal'][$mint]) ? $s['bal'][$mint] : 0;
        if ($mint === MINT_USDC || $amt <= 0) {
            throw new UpstreamError('Nothing of that token to sell in the demo account.');
        }
        $q = Swap::quote('sell', $mint, MINT_USDC, $amt, 100);
        unset($s['bal'][$mint]);
        $s['bal'][MINT_USDC] = (isset($s['bal'][MINT_USDC]) ? $s['bal'][MINT_USDC] : 0) + $q['out']['amount'];
        array_unshift($s['trades'], array('ts' => time(), 'side' => 'sell', 'mint' => $mint, 'symbol' => isset($s['meta'][$mint]) ? $s['meta'][$mint] : self::symbol($mint), 'usd' => $q['out']['amount'], 'amount' => $amt, 'tollUsd' => $q['tollUsd'], 'tollPct' => $q['tollPct']));
        $s['trades'] = array_slice($s['trades'], 0, 100);
        self::save($chat, $s);
        return array('usd' => $q['out']['amount'], 'tollUsd' => $q['tollUsd']);
    }

    /* ---------- paper bots: a backtest strategy run forward on this chat's demo account ---------- */

    public static function botStart($chat, $mint, $strat, $usd)
    {
        $s = self::state($chat);
        $bots = isset($s['bots']) ? $s['bots'] : array();
        $bots = array_values(array_filter($bots, function ($b) use ($mint) { return !($b['mint'] === $mint && $b['active']); }));
        array_unshift($bots, array('id' => base_convert((string) time(), 10, 36), 'mint' => $mint, 'symbol' => self::symbol($mint), 'strat' => $strat, 'usd' => $usd,
            'created' => time(), 'active' => true, 'pos' => false, 'tokens' => 0, 'cost' => 0, 'realized' => 0, 'tolls' => 0, 'lastBar' => 0, 'trades' => 0, 'status' => 'Waiting for the first check'));
        $s['bots'] = array_slice($bots, 0, 10);
        self::save($chat, $s);
    }

    public static function botStop($chat, $id)
    {
        $s = self::state($chat);
        foreach ($s['bots'] as &$b) {
            if ($b['id'] === $id && $b['active']) {
                if ($b['pos'] && $b['tokens'] > 0) {
                    try {
                        $amt = min($b['tokens'], isset($s['bal'][$b['mint']]) ? $s['bal'][$b['mint']] : 0);
                        $q = Swap::quote('sell', $b['mint'], MINT_USDC, $amt, 100);
                        $s['bal'][$b['mint']] = max(0, (isset($s['bal'][$b['mint']]) ? $s['bal'][$b['mint']] : 0) - $amt);
                        if ($s['bal'][$b['mint']] <= 0) {
                            unset($s['bal'][$b['mint']]);
                        }
                        $s['bal'][MINT_USDC] += $q['out']['amount'];
                        $b['realized'] += $q['out']['amount'] - $b['cost'];
                        $b['tolls'] += max(0, $q['tollUsd']);
                        $b['trades']++;
                        array_unshift($s['trades'], array('ts' => time(), 'side' => 'sell', 'mint' => $b['mint'], 'symbol' => $b['symbol'], 'usd' => $q['out']['amount'],
                            'amount' => $amt, 'tollUsd' => $q['tollUsd'], 'tollPct' => $q['tollPct'], 'bot' => $b['id']));
                    } catch (Exception $e) {
                        // the tokens stay in the demo account
                    }
                }
                $b['active'] = false;
                $b['pos'] = false;
                $b['tokens'] = 0;
                $b['status'] = 'Stopped';
            }
        }
        unset($b);
        self::save($chat, $s);
    }

    /** Checks every active paper bot of every chat on its 4 hour candles; returns messages to send per chat. */
    public static function tickBots()
    {
        $out = array();
        foreach (glob(TT_DATA . '/tg/demo/*.json') ?: array() as $f) {
            $chat = basename($f, '.json');
            $s = json_decode((string) file_get_contents($f), true);
            if (empty($s['bots'])) {
                continue;
            }
            $changed = false;
            foreach ($s['bots'] as &$b) {
                if (empty($b['active'])) {
                    continue;
                }
                try {
                    $c = Token::chart($b['mint']);
                } catch (Exception $e) {
                    continue;
                }
                $bars = isset($c['series']) ? $c['series'] : array();
                $j = count($bars) - 1;
                while ($j >= 0 && $bars[$j][0] + 14400 > time()) {
                    $j--;
                }
                if ($j < 1 || $bars[$j][0] <= $b['lastBar']) {
                    continue;
                }
                $first = !$b['lastBar'];
                $b['lastBar'] = $bars[$j][0];
                $changed = true;
                $want = TgToken::signal($b['strat'], array_column($bars, 2), array_column($bars, 3), array_column($bars, 4), $j, $b['pos']);
                if ($want === $b['pos']) {
                    $b['status'] = $b['pos'] ? 'Holding' : 'Waiting for a signal';
                    continue;
                }
                try {
                    if ($want) {
                        $have = isset($s['bal'][MINT_USDC]) ? $s['bal'][MINT_USDC] : 0;
                        if ($have < $b['usd']) {
                            $b['status'] = 'Paused: not enough test USDC';
                            $b['lastBar'] = 0;
                            continue;
                        }
                        $q = Swap::quote('buy', $b['mint'], MINT_USDC, $b['usd'], 100);
                        $s['bal'][MINT_USDC] = $have - $b['usd'];
                        $s['bal'][$b['mint']] = (isset($s['bal'][$b['mint']]) ? $s['bal'][$b['mint']] : 0) + $q['out']['amount'];
                        $s['meta'][$b['mint']] = $b['symbol'];
                        $b['pos'] = true;
                        $b['tokens'] = $q['out']['amount'];
                        $b['cost'] = $b['usd'];
                        $b['status'] = 'Holding';
                        $msg = '🤖 <b>Paper bot bought ' . TgFmt::e($b['symbol']) . '</b> for $' . number_format($b['usd']) . ' test USDC (' . TgFmt::amount($q['out']['amount']) . ' tokens), toll ' . TgFmt::usd($q['tollUsd']);
                    } else {
                        $amt = min($b['tokens'], isset($s['bal'][$b['mint']]) ? $s['bal'][$b['mint']] : 0);
                        $q = Swap::quote('sell', $b['mint'], MINT_USDC, $amt, 100);
                        $s['bal'][$b['mint']] = max(0, $s['bal'][$b['mint']] - $amt);
                        $s['bal'][MINT_USDC] = (isset($s['bal'][MINT_USDC]) ? $s['bal'][MINT_USDC] : 0) + $q['out']['amount'];
                        $res = $q['out']['amount'] - $b['cost'];
                        $b['realized'] += $res;
                        $b['pos'] = false;
                        $b['tokens'] = 0;
                        $b['cost'] = 0;
                        $b['status'] = 'Waiting for a signal';
                        $msg = '🤖 <b>Paper bot sold ' . TgFmt::e($b['symbol']) . '</b> for ' . TgFmt::usd($q['out']['amount']) . ' test USDC, result ' . TgFmt::signedUsd($res) . ', toll ' . TgFmt::usd($q['tollUsd']);
                    }
                    $b['tolls'] += max(0, $q['tollUsd']);
                    $b['trades']++;
                    array_unshift($s['trades'], array('ts' => time(), 'side' => $want ? 'buy' : 'sell', 'mint' => $b['mint'], 'symbol' => $b['symbol'], 'usd' => $want ? $b['usd'] : $q['out']['amount'],
                        'amount' => $want ? $q['out']['amount'] : $amt, 'tollUsd' => $q['tollUsd'], 'tollPct' => $q['tollPct'], 'bot' => $b['id']));
                    $out[$chat][] = $msg . "\n<i>" . ($first ? 'Joined the strategy where it stands.' : 'Signal on the ' . gmdate('H:i', $bars[$j][0] + 14400) . ' UTC close.') . '</i>';
                } catch (Exception $e) {
                    $b['status'] = 'Quote failed, retrying: ' . $e->getMessage();
                    $b['lastBar'] = 0;
                }
            }
            unset($b);
            if ($changed) {
                $s['trades'] = array_slice($s['trades'], 0, 100);
                self::save($chat, $s);
            }
        }
        return $out;
    }

    /** Positions (mint, usd) for the risk screen, stablecoins left out. */
    public static function positions($chat)
    {
        $s = self::state($chat);
        $px = Swap::prices(array_keys($s['bal']));
        $out = array();
        foreach ($s['bal'] as $m => $a) {
            if ($m !== MINT_USDC && isset($px[$m]) && $px[$m] && $a * $px[$m] > 1) {
                $out[] = array('mint' => $m, 'usd' => $a * $px[$m]);
            }
        }
        return $out;
    }

    public static function screen($chat, $note = '')
    {
        $s = self::state($chat);
        $px = Swap::prices(array_keys($s['bal']));
        $px[MINT_USDC] = 1.0;
        $total = 0;
        $lines = array();
        $btns = array();
        $rows = array();
        foreach ($s['bal'] as $m => $a) {
            $v = isset($px[$m]) && $px[$m] !== null ? $a * $px[$m] : null;
            $total += $v ?: 0;
            $rows[] = array($m, $a, $v);
        }
        usort($rows, function ($x, $y) { return ($y[2] ?: 0) <=> ($x[2] ?: 0); });
        foreach ($rows as $r) {
            $sym = isset($s['meta'][$r[0]]) ? $s['meta'][$r[0]] : substr($r[0], 0, 4);
            $lines[] = '   🪙 <b>' . TgFmt::e($sym) . '</b> ' . TgFmt::amount($r[1]) . '  ' . TgFmt::usd($r[2]);
            if ($r[0] !== MINT_USDC) {
                $btns[] = TgFmt::btn('🔴 Sell ' . $sym, 'dm:sell:' . $r[0]);
            }
        }
        $solNow = isset($px[MINT_SOL]) ? $px[MINT_SOL] : null;
        $hold = $solNow ? $s['start']['sol'] * $solNow + $s['start']['usdc'] : null;
        $tolls = 0;
        foreach ($s['trades'] as $t) {
            $tolls += max(0, (float) $t['tollUsd']);
        }
        $recent = array();
        foreach (array_slice($s['trades'], 0, 4) as $t) {
            $recent[] = '   ' . ($t['side'] === 'buy' ? '🟢 Bought ' : '🔴 Sold ') . TgFmt::e($t['symbol']) . ' ' . TgFmt::usd($t['usd']) . ', toll ' . TgFmt::usd($t['tollUsd']) . ', ' . TgFmt::ago($t['ts']);
        }
        $text = $note . "🎮 <b>Demo account</b>\nTest money, live Jupiter quotes, real tolls. Nothing is signed or sent.\n\n" .
            '💰 Balance now: <b>' . TgFmt::usd($total) . "</b>\n" .
            '🏁 Started with ' . self::SOL . ' SOL + ' . number_format(self::USDC) . " USDC\n" .
            ($hold ? '⚖️ Against just holding them: <b>' . TgFmt::signedUsd($total - $hold) . "</b>\n" : '') .
            '🧾 Tolls paid: ' . TgFmt::usd($tolls) . ' on ' . TgFmt::plural(count($s['trades']), 'trade') . "\n\n" . implode("\n", $lines) .
            ($recent ? "\n\n🕘 <b>Recent</b>\n" . implode("\n", $recent) : "\n\n👉 Open a token card and press 🎮 Demo buy.") .
            "\n\n<i>Valued at CoinGecko prices; right after a trade the result moves with the market as well as the toll.</i>";
        $bl = array();
        $bb = array();
        foreach (isset($s['bots']) ? $s['bots'] : array() as $b) {
            $names = array('sma' => 'MA cross', 'brk' => 'Breakout', 'rsi' => 'RSI', 'hold' => 'Hold');
            $open = $b['pos'] && isset($px[$b['mint']]) && $px[$b['mint']] ? $b['tokens'] * $px[$b['mint']] - $b['cost'] : 0;
            $bl[] = '   ' . ($b['active'] ? '🤖' : '⏹️') . ' <b>' . TgFmt::e($b['symbol']) . '</b> ' . $names[$b['strat']] . ', $' . number_format($b['usd']) . ' a trade: ' . TgFmt::signedUsd($b['realized'] + $open) .
                ', ' . TgFmt::plural($b['trades'], 'trade') . ', ' . TgFmt::e($b['status']);
            if ($b['active']) {
                $bb[] = TgFmt::btn('⏹️ Stop ' . $b['symbol'] . ' bot', 'dm:bstop:' . $b['id']);
            }
        }
        if ($bl) {
            $text .= "

🤖 <b>Paper bots</b>
" . implode("
", $bl);
        }
        $kb = TgFmt::grid(array_slice($btns, 0, 6), 3);
        foreach (TgFmt::grid($bb, 2) as $r) {
            $kb[] = $r;
        }
        $kb[] = TgFmt::row(TgFmt::btn('🔎 Pick a token', 'find'), TgFmt::btn('📐 Risk of these', 'risk'), TgFmt::btn('🔄 Refresh', 'demo'));
        $kb[] = TgFmt::row(TgFmt::btn('♻️ Reset to 10 SOL + 1,000 USDC', 'dm:reset'), TgFmt::btn('⬅️ Menu', 'home'));
        return array($text, $kb);
    }
}
