<?php
// Sizing and managing positions with the risk in view: how fast a pool recovers after a large trade, what
// tokenized stocks said over the weekend against Monday's open, liquidity-adjusted portfolio risk across crypto,
// stock tokens and gold, PnL after the exit toll, and stablecoin depegs. All from CoinGecko data.

class Edge
{
    /**
     * Impact recovery: for the largest trades of the last 24 hours, the price move in the trade's minute and the
     * minutes until half of it reverted (from 1 minute pool candles). It says how long to wait between tranches.
     */
    public static function recovery($mint)
    {
        return Cache::remember('edge:rec:' . $mint, 1800, function () use ($mint) {
            $f = Intel::flow($mint);
            if (empty($f['found']) || empty($f['top'])) {
                return array('found' => false, 'why' => 'No trade above $10,000 in the last 24 hours.');
            }
            $picked = array();
            foreach ($f['top'] as $t) {
                if (empty($t['pool'])) {
                    continue;
                }
                $near = false;
                foreach ($picked as $p) {
                    if (abs($p['ts'] - $t['ts']) < 600) {
                        $near = true; // a cluster of trades is one event
                    }
                }
                if (!$near) {
                    $picked[] = $t;
                }
                if (count($picked) >= 5) {
                    break;
                }
            }
            $specs = array();
            foreach ($picked as $i => $t) {
                $specs[$i] = array('/onchain/networks/solana/pools/' . $t['pool'] . '/ohlcv/minute', array('aggregate' => 1, 'limit' => 60,
                    'before_timestamp' => min(time(), $t['ts'] + 46 * 60), 'currency' => 'usd', 'token' => $mint, 'include_empty_intervals' => 'true'), 86400);
            }
            $res = CG::many($specs, 5);
            $rows = array();
            $halves = array();
            foreach ($picked as $i => $t) {
                $c = array();
                foreach ((isset($res[$i]) ? tt_get($res[$i], 'data.attributes.ohlcv_list', array()) : array()) as $k) {
                    if ((float) $k[4] > 0) {
                        $c[(int) $k[0]] = (float) $k[4];
                    }
                }
                ksort($c);
                $tm = (int) floor($t['ts'] / 60) * 60;
                $p0 = null;
                $p1 = isset($c[$tm]) ? $c[$tm] : null;
                foreach ($c as $ts => $px) {
                    if ($ts < $tm) {
                        $p0 = $px;
                    }
                }
                $row = array('ts' => $t['ts'], 'kind' => $t['kind'], 'usd' => $t['usd'], 'dex' => $t['dex'], 'move' => null, 'halfMinutes' => null, 'watched' => 0);
                if ($p0 && $p1) {
                    $move = $p1 / $p0 - 1;
                    $row['move'] = $move;
                    $after = array_filter($c, function ($ts) use ($tm) {
                        return $ts > $tm;
                    }, ARRAY_FILTER_USE_KEY);
                    $row['watched'] = count($after);
                    if (abs($move) >= 0.001) {
                        foreach ($after as $ts => $px) {
                            if (abs($px - $p0) <= 0.5 * abs($p1 - $p0)) {
                                $row['halfMinutes'] = ($ts - $tm) / 60;
                                break;
                            }
                        }
                        // Not back halfway within the window: count it at the window's length, as a floor.
                        $halves[] = $row['halfMinutes'] !== null ? $row['halfMinutes'] : max(45, $row['watched']);
                    }
                }
                $rows[] = $row;
            }
            sort($halves);
            $med = $halves ? tt_median($halves) : null;
            return array('found' => true, 'trades' => $rows, 'medianHalfMinutes' => $med, 'measured' => count($halves),
                'spacingMinutes' => $med !== null ? (int) max(1, ceil($med * 2)) : null, 'updated' => time());
        });
    }

    /** Daily bars from Yahoo: array of array(openTime, open, close). Cached 6 hours. */
    private static function yahooDaily($syms)
    {
        $out = array();
        $reqs = array();
        foreach ($syms as $s) {
            $hit = Cache::get('yhd:' . $s, 21600);
            if ($hit !== null) {
                $out[$s] = $hit;
            } else {
                $reqs[$s] = array('url' => 'https://query1.finance.yahoo.com/v8/finance/chart/' . rawurlencode($s) . '?interval=1d&range=6mo',
                    'ua' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36', 'timeout' => 12);
            }
        }
        if ($reqs) {
            $res = Http::multi($reqs, 6);
            foreach ($reqs as $s => $r) {
                $d = isset($res[$s]) && $res[$s][0] === 200 ? json_decode($res[$s][1], true) : null;
                $x = $d ? tt_get($d, 'chart.result.0') : null;
                $bars = array();
                if ($x && isset($x['timestamp'])) {
                    $q = tt_get($x, 'indicators.quote.0', array());
                    foreach ($x['timestamp'] as $i => $ts) {
                        $o = isset($q['open'][$i]) ? $q['open'][$i] : null;
                        $c = isset($q['close'][$i]) ? $q['close'][$i] : null;
                        if ($o && $c) {
                            $bars[] = array((int) $ts, (float) $o, (float) $c);
                        }
                    }
                    $bars = array('bars' => $bars, 'period' => tt_get($x, 'meta.currentTradingPeriod.regular'));
                    Cache::put('yhd:' . $s, $bars);
                    $out[$s] = $bars;
                }
            }
        }
        return $out;
    }

    /**
     * Weekend gaps for tokenized stocks. Solana stock tokens trade while the exchange is shut. For each recent
     * weekend: the token's move from Friday's close to 30 minutes before Monday's open (CoinGecko hourly tokenized
     * price), against the listed stock's actual gap (Monday open over Friday close). And, while the market is shut,
     * what the tokens say Monday will open at.
     */
    public static function weekendGaps()
    {
        return Cache::remember('edge:gaps', 1800, function () {
            $desk = Stocks::desk();
            $cands = array();
            foreach ($desk['assets'] as $a) {
                if (!in_array($a['type'], array('stock', 'etf'), true) || !$a['ref'] || !empty($a['private'])) {
                    continue;
                }
                $liquid = array_filter($a['tokens'], function ($t) {
                    return !$t['thin'] && !$t['unreliable'] && $t['execUsd'];
                });
                if ($liquid) {
                    $cands[$a['id']] = $a;
                }
            }
            uasort($cands, function ($x, $y) {
                return (float) $y['liquidityUsd'] < (float) $x['liquidityUsd'] ? -1 : 1;
            });
            $cands = array_slice($cands, 0, 10, true);
            $specs = array();
            foreach ($cands as $id => $a) {
                $specs[$id] = array('/rwas/' . $id . '/market_chart', array('vs_currency' => 'usd', 'days' => 90), 3600);
            }
            $charts = CG::many($specs, 5);
            $syms = array();
            foreach ($cands as $id => $a) {
                $syms[$id] = Stocks::yahooSymbol($a['ticker']);
            }
            $daily = self::yahooDaily(array_values($syms));
            $rows = array();
            $now = time();
            foreach ($cands as $id => $a) {
                $hp = array();
                foreach ((isset($charts[$id]['tokenized_prices']) ? $charts[$id]['tokenized_prices'] : array()) as $p) {
                    if ($p[1] > 0) {
                        $hp[(int) floor($p[0] / 1000)] = (float) $p[1];
                    }
                }
                ksort($hp);
                $yd = isset($daily[$syms[$id]]) ? $daily[$syms[$id]] : null;
                $bars = $yd ? $yd['bars'] : array();
                if (count($hp) < 48 || count($bars) < 10) {
                    continue;
                }
                $at = function ($t) use ($hp) {
                    // The last hourly token price at or before $t, if it is no more than 3 hours old.
                    $best = null;
                    foreach ($hp as $ts => $px) {
                        if ($ts > $t) {
                            break;
                        }
                        $best = array($ts, $px);
                    }
                    return $best && $t - $best[0] <= 3 * 3600 ? $best[1] : null;
                };
                $weekends = array();
                for ($i = 0; $i + 1 < count($bars); $i++) {
                    if ($bars[$i + 1][0] - $bars[$i][0] < 2.5 * 86400) {
                        continue; // only gaps over a weekend or a holiday
                    }
                    $friClose = $bars[$i][2];
                    $monOpen = $bars[$i + 1][1];
                    $tClose = $bars[$i][0] + 6.5 * 3600;
                    $tOpen = $bars[$i + 1][0];
                    $a0 = $at((int) $tClose);
                    $a1 = $at((int) $tOpen - 1800);
                    if (!$a0 || !$a1) {
                        continue;
                    }
                    $weekends[] = array('friday' => (int) $tClose, 'implied' => $a1 / $a0 - 1, 'actual' => $monOpen / $friClose - 1);
                }
                $n = count($weekends);
                $hits = 0;
                $counted = 0;
                $err = 0.0;
                $absAct = 0.0;
                foreach ($weekends as $w) {
                    $err += abs($w['implied'] - $w['actual']);
                    $absAct += abs($w['actual']);
                    if (abs($w['actual']) >= 0.0025) {
                        $counted++;
                        if (($w['implied'] > 0) === ($w['actual'] > 0)) {
                            $hits++;
                        }
                    }
                }
                // Live: while the exchange is shut, the token's move since the last close.
                $live = null;
                $period = $yd['period'];
                $lastBar = $bars[count($bars) - 1];
                $tLastClose = $lastBar[0] + 6.5 * 3600;
                $open = $period && isset($period['start'], $period['end']) && $now >= (int) $period['start'] && $now <= (int) $period['end'];
                if (!$open && $now > $tLastClose) {
                    $c0 = $at((int) $tLastClose);
                    end($hp);
                    $tNow = key($hp);
                    $pNow = current($hp);
                    if ($c0 && $now - $tNow <= 3 * 3600) {
                        $live = array('since' => (int) $tLastClose, 'lastClose' => $lastBar[2], 'tokenMove' => $pNow / $c0 - 1, 'impliedOpen' => $lastBar[2] * $pNow / $c0, 'tokenAt' => $tNow);
                    }
                }
                $rows[] = array('id' => $id, 'ticker' => $a['ticker'], 'name' => $a['name'], 'image' => $a['image'], 'yahoo' => $syms[$id],
                    'weekends' => $n, 'hitRate' => $counted ? $hits / $counted : null, 'counted' => $counted, 'meanError' => $n ? $err / $n : null,
                    'meanAbsGap' => $n ? $absAct / $n : null, 'history' => array_slice($weekends, -6), 'live' => $live);
            }
            return array('rows' => $rows, 'updated' => time());
        }, 86400);
    }

    /**
     * Liquidity-adjusted portfolio risk. Daily returns from each token's main pool (up to 90 days, so crypto,
     * stock tokens and gold are measured the same way), one-day VaR at 95% and 99% from the covariance and from the
     * portfolio's own history, plus the cost of exiting each position at its size on Jupiter (LVaR).
     * $positions: list of array(mint, usd).
     */
    /**
     * Risk of a wallet's tokens as the bot and the web both read it: the largest first, and while the set shares too
     * little price history (new tokens), the smallest are left out until it can be measured. leftOut says how many.
     */
    public static function riskFit($positions)
    {
        $u = function ($p) { return isset($p['usd']) ? (float) $p['usd'] : 0.0; };
        $positions = array_slice(array_values(array_filter((array) $positions, 'is_array')), 0, 50);
        usort($positions, function ($a, $b) use ($u) { return $u($b) <=> $u($a); });
        for ($k = count($positions); $k >= 1; $k--) {
            try {
                $r = self::risk(array_slice($positions, 0, $k));
            } catch (UpstreamError $e) {
                if ($k === 1) {
                    throw $e;
                }
                continue;
            }
            $r['leftOut'] = count($positions) - $k;
            return $r;
        }
        return self::risk($positions);
    }

    public static function risk($positions)
    {
        // Each position as dollars, or as a token amount valued at the live price.
        $raw = array();
        foreach (array_slice((array) $positions, 0, 50) as $p) {
            if (!is_array($p)) {
                continue;
            }
            $m = isset($p['mint']) ? (string) $p['mint'] : '';
            $usd = isset($p['usd']) ? (float) $p['usd'] : 0;
            $amt = isset($p['amount']) ? (float) $p['amount'] : 0;
            if (tt_is_address($m) && ($usd > 0 || $amt > 0)) {
                if (!isset($raw[$m])) {
                    $raw[$m] = array('usd' => 0.0, 'amount' => 0.0);
                }
                $raw[$m]['usd'] += $usd;
                $raw[$m]['amount'] += $amt;
            }
        }
        $raw = array_slice($raw, 0, 12, true);
        if (count($raw) < 1) {
            throw new UpstreamError('Add at least one position with an amount or a dollar value.');
        }
        ksort($raw);
        $key = 'edge:risk:' . md5(json_encode($raw));
        return Cache::remember($key, 600, function () use ($raw) {
            $ov = array();
            $specs = array();
            $pos = array();
            foreach ($raw as $m => $r) {
                $o = Token::overview($m);
                if (empty($o['found']) || empty($o['topPool'])) {
                    continue;
                }
                $usd = $r['usd'] > 0 ? $r['usd'] : $r['amount'] * (float) $o['token']['priceUsd'];
                if ($usd <= 0) {
                    continue;
                }
                $pos[$m] = $usd;
                $ov[$m] = $o;
                $specs[$m] = array('/onchain/networks/solana/pools/' . $o['topPool'] . '/ohlcv/day', array('aggregate' => 1, 'limit' => 91, 'currency' => 'usd', 'token' => $m), 21600);
            }
            $res = CG::many($specs, 6);
            $series = array();
            foreach ($specs as $m => $s) {
                $c = array();
                foreach ((isset($res[$m]) ? tt_get($res[$m], 'data.attributes.ohlcv_list', array()) : array()) as $k) {
                    if ((float) $k[4] > 0) {
                        $c[(int) $k[0]] = (float) $k[4];
                    }
                }
                ksort($c);
                if (count($c) >= 15) {
                    $series[$m] = $c;
                }
            }
            if (!$series) {
                throw new UpstreamError('Not enough price history for these tokens.');
            }
            // Days every series has, so the covariance compares like with like.
            $days = null;
            foreach ($series as $c) {
                $days = $days === null ? array_keys($c) : array_values(array_intersect($days, array_keys($c)));
            }
            sort($days);
            $mints = array_keys($series);
            $ret = array();
            foreach ($mints as $m) {
                $ret[$m] = array();
                for ($i = 1; $i < count($days); $i++) {
                    $ret[$m][] = log($series[$m][$days[$i]] / $series[$m][$days[$i - 1]]);
                }
            }
            $T = count($days) - 1;
            if ($T < 14) {
                throw new UpstreamError('These tokens share fewer than 15 days of price history.');
            }
            $mean = array();
            foreach ($mints as $m) {
                $mean[$m] = array_sum($ret[$m]) / $T;
            }
            $cov = array();
            foreach ($mints as $a) {
                foreach ($mints as $b) {
                    $s = 0.0;
                    for ($t = 0; $t < $T; $t++) {
                        $s += ($ret[$a][$t] - $mean[$a]) * ($ret[$b][$t] - $mean[$b]);
                    }
                    $cov[$a][$b] = $s / ($T - 1);
                }
            }
            $V = 0.0;
            foreach ($mints as $m) {
                $V += $pos[$m];
            }
            $w = array();
            foreach ($mints as $m) {
                $w[$m] = $pos[$m] / $V;
            }
            $varP = 0.0;
            $cw = array();
            foreach ($mints as $a) {
                $cw[$a] = 0.0;
                foreach ($mints as $b) {
                    $cw[$a] += $cov[$a][$b] * $w[$b];
                }
                $varP += $w[$a] * $cw[$a];
            }
            $sd = sqrt(max(0.0, $varP));
            // The portfolio's own daily dollar results over the shared history.
            $pl = array();
            for ($t = 0; $t < $T; $t++) {
                $x = 0.0;
                foreach ($mints as $m) {
                    $x += $pos[$m] * (exp($ret[$m][$t]) - 1);
                }
                $pl[] = $x;
            }
            sort($pl);
            $pct = function ($q) use ($pl) {
                $i = max(0, min(count($pl) - 1, (int) floor($q * (count($pl) - 1))));
                return -$pl[$i];
            };
            // Exit cost at each position's size: a full-size sale against a $100 sale of the same token.
            $info = Rpc::mintsInfo($mints);
            $qs = array();
            foreach ($mints as $m) {
                $px = (float) $ov[$m]['token']['priceUsd'];
                if ($px <= 0 || !isset($info[$m]['decimals'])) {
                    continue;
                }
                if (isset(tt_stable_mints()[$m]) || $m === MINT_USDC) {
                    continue;
                }
                $scale = pow(10, (int) $info[$m]['decimals']) / Rpc::multiplier($info[$m]);
                $qs[$m . '|s'] = array($m, MINT_USDC, (100 / $px) * $scale, 100);
                $qs[$m . '|f'] = array($m, MINT_USDC, ($pos[$m] / $px) * $scale, 100);
            }
            $q = $qs ? Jup::quotes($qs, 60) : array();
            $rows = array();
            $exitTotal = 0.0;
            $exitKnown = true;
            foreach ($mints as $m) {
                $px = (float) $ov[$m]['token']['priceUsd'];
                $cost = 0.0;
                $note = null;
                if (isset($qs[$m . '|s'])) {
                    $s = $q[$m . '|s'];
                    $f = $q[$m . '|f'];
                    if ($s['ok'] && $f['ok']) {
                        $small = (float) $s['q']['outAmount'] / ((float) $s['q']['inAmount']);
                        $full = (float) $f['q']['outAmount'] / ((float) $f['q']['inAmount']);
                        $cost = $small > 0 ? max(0.0, 1 - $full / $small) : 0.0;
                    } else {
                        $cost = null;
                        $exitKnown = false;
                        $note = Jup::noRoute($f) ? 'no route at this size' : 'not quoted right now';
                    }
                }
                if ($cost !== null) {
                    $exitTotal += $cost * $pos[$m];
                }
                $vol = sqrt(max(0.0, $cov[$m][$m]));
                $vol24 = (float) $ov[$m]['token']['volume24h'];
                $rows[] = array('mint' => $m, 'symbol' => $ov[$m]['token']['symbol'], 'image' => $ov[$m]['token']['image'], 'usd' => $pos[$m], 'weight' => $w[$m],
                    'dailyVol' => $vol, 'riskShare' => $varP > 0 ? $w[$m] * $cw[$m] / $varP : null, 'exitCost' => $cost, 'exitCostUsd' => $cost !== null ? $cost * $pos[$m] : null,
                    'exitNote' => $note, 'daysAt10pct' => $vol24 > 0 ? $pos[$m] / (0.1 * $vol24) : null);
            }
            // Equal-risk weights for comparison: inverse volatility.
            $inv = 0.0;
            foreach ($rows as $r) {
                $inv += $r['dailyVol'] > 0 ? 1 / $r['dailyVol'] : 0;
            }
            foreach ($rows as &$r) {
                $r['equalRiskWeight'] = $inv > 0 && $r['dailyVol'] > 0 ? (1 / $r['dailyVol']) / $inv : null;
            }
            unset($r);
            $corr = array();
            foreach ($mints as $a) {
                foreach ($mints as $b) {
                    $d = sqrt($cov[$a][$a] * $cov[$b][$b]);
                    $corr[$a][$b] = $d > 0 ? $cov[$a][$b] / $d : null;
                }
            }
            $var99 = 2.326 * $sd * $V;
            return array('found' => true, 'valueUsd' => $V, 'days' => $T, 'dailyVol' => $sd,
                'var95' => 1.645 * $sd * $V, 'var99' => $var99, 'histVar95' => $pct(0.05), 'histVar99' => $pct(0.01), 'worstDay' => -$pl[0],
                'exitCostUsd' => $exitTotal, 'exitKnown' => $exitKnown, 'lvar99' => $var99 + $exitTotal,
                'positions' => $rows, 'corr' => $corr, 'skipped' => array_values(array_diff(array_keys($raw), $mints)), 'updated' => time());
        });
    }

    /**
     * PnL on what the wallet holds now, before and after the exit toll. The cost basis is CoinGecko's average buy
     * price per token times the balance actually held. CoinGecko's own unrealized figure assumes the wallet still
     * holds everything it bought minus everything it sold, which is wrong for any wallet that moved tokens out (a bot
     * that bought 2.3M SOL and sent it on shows a $240M paper loss on a $1,900 balance), so it is not used.
     */
    public static function exitPnl($addr)
    {
        if (!tt_is_address($addr)) {
            throw new UpstreamError('Bad wallet address.');
        }
        return Cache::remember('edge:pnl4:' . $addr, 300, function () use ($addr) {
            $d = CG::get('/onchain/wallets/' . $addr . '/pnl', array('networks' => 'solana', 'per_page' => 100), 900);
            $a = $d ? tt_get($d, 'data.attributes') : null;
            if (!$a) {
                return array('found' => false);
            }
            $h = Wallet::holdings($addr);
            $byMint = array();
            foreach ($h['holdings'] as $x) {
                $m = $x['mint'];
                if (!isset($byMint[$m])) {
                    $x['parts'] = 1;
                    $byMint[$m] = $x;
                    continue;
                }
                // Native and wrapped SOL share one mint and one line in CoinGecko's PnL (one average buy price for
                // SOL), so they count as one SOL holding: both balances, both values, both sell quotes.
                $y = $byMint[$m];
                $quoted = $y['status'] === 'quoted' && $x['status'] === 'quoted';
                $byMint[$m] = array_merge($y, array(
                    'symbol' => 'SOL',
                    'balance' => (float) $y['balance'] + (float) $x['balance'],
                    'valueUsd' => (float) $y['valueUsd'] + (float) $x['valueUsd'],
                    'exitUsd' => $quoted ? (float) $y['exitUsd'] + (float) $x['exitUsd'] : null,
                    'status' => $quoted ? 'quoted' : ($y['status'] === 'quoted' ? $x['status'] : $y['status']),
                    'parts' => $y['parts'] + 1,
                ));
            }
            $rows = array();
            $seen = array();
            $tot = array('unrealized' => 0.0, 'toll' => 0.0, 'after' => 0.0, 'n' => 0);
            foreach ((isset($a['token_stats']) ? $a['token_stats'] : array()) as $t) {
                $m = $t['address'] === '11111111111111111111111111111111' ? MINT_SOL : $t['address'];
                if (!isset($byMint[$m]) || isset($seen[$m])) {
                    continue;
                }
                $seen[$m] = true;
                $x = $byMint[$m];
                $avg = tt_num($t['average_buy_price_usd']);
                $cost = ($avg !== null && $avg > 0 && !empty($x['balance'])) ? (float) $x['balance'] * $avg : null;
                $u = $cost !== null ? $x['valueUsd'] - $cost : null;
                $exit = isset($x['exitUsd']) ? $x['exitUsd'] : null;
                $quoted = $exit !== null && $x['status'] === 'quoted';
                $toll = $quoted ? max(0.0, $x['valueUsd'] - $exit) : ($x['status'] === 'cash' ? 0.0 : null);
                $after = ($u !== null && $toll !== null) ? $u - $toll : null;
                // Totals over the same holdings on every line, so paper minus toll equals exit PnL.
                if ($after !== null) {
                    $tot['unrealized'] += $u;
                    $tot['toll'] += $toll;
                    $tot['after'] += $after;
                    $tot['n']++;
                }
                $rows[] = array('mint' => $m, 'symbol' => $t['symbol'], 'valueUsd' => $x['valueUsd'], 'balance' => $x['balance'], 'avgBuy' => $avg, 'costUsd' => $cost,
                    'realized' => tt_num($t['realized_pnl_usd']), 'unrealized' => $u, 'exitToll' => $toll, 'afterExit' => $after, 'status' => $x['status'], 'parts' => $x['parts']);
            }
            usort($rows, function ($x, $y) {
                return (float) $y['valueUsd'] < (float) $x['valueUsd'] ? -1 : 1;
            });
            return array('found' => true, 'realized' => tt_num($a['total_realized_pnl_usd']), 'unrealized' => tt_num($a['total_unrealized_pnl_usd']),
                'heldUnrealized' => $tot['unrealized'], 'exitToll' => $tot['toll'], 'heldAfterExit' => $tot['after'], 'measured' => $tot['n'], 'rows' => $rows, 'updated' => time());
        });
    }

    /**
     * Stablecoin depegs: 90 days of hourly CoinGecko prices per stablecoin (worst print, hours below $0.995 and
     * $0.99), the price now, and what a $1M exit into USDC costs on Solana right now.
     */
    public static function depeg()
    {
        return Cache::remember('edge:depeg', 1800, function () {
            $ids = array('usd-coin' => 'USDC') + Treasury::$stables;
            $specs = array();
            foreach ($ids as $id => $sym) {
                $specs[$id] = array('/coins/' . $id . '/market_chart', array('vs_currency' => 'usd', 'days' => 90), 3600);
            }
            $res = CG::many($specs, 6);
            $desk = null;
            try {
                $desk = Treasury::desk();
            } catch (Exception $e) {
                $desk = null;
            }
            $exits = array();
            foreach (($desk && isset($desk['stables']) ? $desk['stables'] : array()) as $s) {
                $exits[$s['id']] = $s;
            }
            $rows = array();
            foreach ($ids as $id => $sym) {
                $p = isset($res[$id]['prices']) ? $res[$id]['prices'] : array();
                if (count($p) < 24) {
                    continue;
                }
                $min = null;
                $minT = null;
                $max = null;
                $b995 = 0;
                $b99 = 0;
                foreach ($p as $x) {
                    $v = (float) $x[1];
                    if ($min === null || $v < $min) {
                        $min = $v;
                        $minT = (int) ($x[0] / 1000);
                    }
                    $max = $max === null ? $v : max($max, $v);
                    if ($v < 0.995) {
                        $b995++;
                    }
                    if ($v < 0.99) {
                        $b99++;
                    }
                }
                $last = (float) $p[count($p) - 1][1];
                $e = isset($exits[$id]) ? $exits[$id] : null;
                $rows[] = array('id' => $id, 'symbol' => $sym, 'price' => $last, 'min' => $min, 'minAt' => $minT, 'max' => $max,
                    'hoursBelow995' => $b995, 'hoursBelow99' => $b99, 'points' => count($p),
                    'onchainPrice' => $e ? $e['priceUsd'] : null, 'exit1m' => $e && isset($e['exits']['1000000']) ? $e['exits']['1000000'] : null,
                    'liquidityUsd' => $e ? $e['reserveUsd'] : null);
            }
            usort($rows, function ($a, $b) {
                return $a['min'] < $b['min'] ? -1 : 1;
            });
            return array('rows' => $rows, 'updated' => time());
        });
    }
}
