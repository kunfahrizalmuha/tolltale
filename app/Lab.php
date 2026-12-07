<?php
// Research tools: a survivorship-free cohort backtest, an LP pair planner, a toll-aware screener,
// DEX against CEX depth, a volatility-based slippage advisor and second-by-second fill replay.

class Lab
{
    public static $cohortDexes = array('pumpswap' => 'PumpSwap', 'raydium-launchlab' => 'Raydium LaunchLab', 'meteora-dbc' => 'Meteora DBC', 'letsbonk-fun' => 'LetsBonk', 'meteora-damm-v2' => 'Meteora DAMM v2', 'raydium' => 'Raydium AMM');

    /**
     * Cohort backtest without survivorship bias. Every pool a DEX created in a 12 hour window N days ago,
     * dead ones included (CoinGecko keeps them), traded by one rule: buy H hours after launch if it traded
     * at least $V by then, sell D hours later. A pool with no trades left at the exit counts as a total loss.
     */
    public static function cohort($dex, $days, $entryH, $holdH, $minVol, $feePct, $slipPct)
    {
        $dex = isset(self::$cohortDexes[$dex]) ? $dex : 'pumpswap';
        $days = in_array((int) $days, array(3, 7, 14, 30), true) ? (int) $days : 7;
        $entryH = in_array((int) $entryH, array(1, 6, 24), true) ? (int) $entryH : 1;
        $holdH = in_array((int) $holdH, array(6, 24, 72), true) ? (int) $holdH : 24;
        $minVol = max(0, min(1000000, (int) $minVol));
        $fee = max(0, min(0.05, (float) $feePct / 100));
        $slip = max(0, min(0.2, (float) $slipPct / 100));
        $key = 'cohort2:' . implode(':', array($dex, $days, $entryH, $holdH, $minVol, $fee, $slip));
        return Cache::remember($key, 6 * 3600, function () use ($dex, $days, $entryH, $holdH, $minVol, $fee, $slip) {
            $pools = array();
            for ($page = 1; $page <= 2; $page++) {
                $d = CG::get('/onchain/pools/megafilter', array(
                    'networks' => 'solana', 'dexes' => $dex, 'sort' => 'pool_created_at_desc', 'page' => $page,
                    'pool_created_hour_min' => $days * 24, 'pool_created_hour_max' => $days * 24 + 12,
                ), 6 * 3600);
                foreach (($d && isset($d['data']) ? $d['data'] : array()) as $p) {
                    $pools[] = array('address' => $p['attributes']['address'], 'name' => $p['attributes']['name'], 'created' => strtotime($p['attributes']['pool_created_at']), 'reserveNow' => (float) $p['attributes']['reserve_in_usd']);
                }
                if (!$d || count($d['data']) < 20) {
                    break;
                }
            }
            $span = max(170, $entryH + $holdH + 2);
            $specs = array();
            foreach ($pools as $i => $p) {
                $before = min(time() - 60, $p['created'] + $span * 3600);
                $specs[$i] = array('/onchain/networks/solana/pools/' . $p['address'] . '/ohlcv/hour', array(
                    'aggregate' => 1, 'limit' => $span, 'before_timestamp' => $before, 'currency' => 'usd', 'include_empty_intervals' => 'true',
                ), 7 * 86400);
            }
            $res = CG::many($specs, 8);
            $trades = array();
            $filtered = 0;
            $open = 0;
            $alive = array(24 => 0, 72 => 0, 168 => 0);
            $measured = array(24 => 0, 72 => 0, 168 => 0);
            foreach ($pools as $i => $p) {
                $list = isset($res[$i]) ? tt_get($res[$i], 'data.attributes.ohlcv_list', array()) : array();
                $c = array();
                foreach ($list as $k) {
                    $c[(int) $k[0]] = array((float) $k[1], (float) $k[4], (float) $k[5]);
                }
                ksort($c);
                // Survival: any volume in the 6 hours before each age mark.
                foreach (array(24, 72, 168) as $age) {
                    $mark = $p['created'] + $age * 3600;
                    if ($mark > time()) {
                        continue;
                    }
                    $measured[$age]++;
                    foreach ($c as $t => $k) {
                        if ($t >= $mark - 6 * 3600 && $t < $mark && $k[2] > 0) {
                            $alive[$age]++;
                            break;
                        }
                    }
                }
                $entryT = $p['created'] + $entryH * 3600;
                $exitT = $entryT + $holdH * 3600;
                $volBefore = 0.0;
                $entry = null;
                $exit = null;
                $lastTraded = null;
                $tradedNearExit = false;
                foreach ($c as $t => $k) {
                    if ($t < $entryT) {
                        $volBefore += $k[2];
                    } elseif ($entry === null && $k[2] > 0 && $t < $entryT + 3 * 3600) {
                        $entry = $k[0];
                    }
                    if ($t >= $entryT && $t < $exitT && $k[2] > 0) {
                        $lastTraded = $k[1];
                    }
                    if ($t >= $exitT - 6 * 3600 && $t <= $exitT && $k[2] > 0) {
                        $tradedNearExit = true;
                    }
                    if ($exit === null && $t >= $exitT) {
                        $exit = $k[0];
                    }
                }
                if ($volBefore < $minVol || $entry === null || $entry <= 0) {
                    $filtered++;
                    continue;
                }
                // A trade whose exit hour has not finished yet has no result: it is left out, never counted as a loss.
                if ($exitT + 3600 > time()) {
                    $open++;
                    continue;
                }
                $dead = !$tradedNearExit;
                $gross = $dead ? -1.0 : (($exit ? $exit : $lastTraded) / $entry - 1);
                $net = $dead ? -1.0 : (1 + $gross) * pow(1 - $fee - $slip, 2) - 1;
                $trades[] = array('pool' => $p['address'], 'name' => $p['name'], 'created' => $p['created'], 'volFirst' => round($volBefore, 2), 'gross' => $gross, 'net' => $net, 'dead' => $dead, 'reserveNow' => $p['reserveNow']);
            }
            $nets = array_map(function ($t) {
                return $t['net'];
            }, $trades);
            sort($nets);
            $n = count($nets);
            $wins = count(array_filter($nets, function ($x) {
                return $x > 0;
            }));
            $dead = count(array_filter($trades, function ($t) {
                return $t['dead'];
            }));
            usort($trades, function ($a, $b) {
                return $b['net'] < $a['net'] ? -1 : 1;
            });
            $surv = array();
            foreach (array(24, 72, 168) as $age) {
                $surv[(string) $age] = $measured[$age] ? $alive[$age] / $measured[$age] : null;
            }
            return array(
                'params' => array('dex' => $dex, 'dexName' => self::$cohortDexes[$dex], 'days' => $days, 'entryH' => $entryH, 'holdH' => $holdH, 'minVol' => $minVol, 'fee' => $fee, 'slip' => $slip),
                'launched' => count($pools), 'filtered' => $filtered, 'open' => $open, 'traded' => $n, 'dead' => $dead,
                'winRate' => $n ? $wins / $n : null, 'median' => $n ? tt_median($nets) : null, 'mean' => $n ? array_sum($nets) / $n : null,
                'best' => $n ? $nets[$n - 1] : null, 'worst' => $n ? $nets[0] : null, 'survival' => $surv,
                'trades' => $trades, 'windowStart' => time() - ($days * 24 + 12) * 3600, 'windowEnd' => time() - $days * 24 * 3600, 'updated' => time(),
            );
        });
    }

    /** Fee tier for a pool: pool data, the DEX's own API (Orca, Raydium), or the pool name. Fraction. */
    public static function feeTier($pool)
    {
        if (!empty($pool['feePct'])) {
            return array($pool['feePct'] / 100, 'pool data', 0.0);
        }
        return Cache::remember('fee2:' . $pool['address'], 86400, function () use ($pool) {
            if ($pool['dexId'] === 'orca') {
                try {
                    $d = Http::getJson('https://api.orca.so/v2/solana/pools/' . $pool['address'], array(), 8);
                    if (isset($d['data']['feeRate'])) {
                        return array($d['data']['feeRate'] / 1e6, 'Orca API', isset($d['data']['protocolFeeRate']) ? $d['data']['protocolFeeRate'] / 10000 : 0.0);
                    }
                } catch (Exception $e) {
                    // fall through to the name
                }
            }
            if (strpos($pool['dexId'], 'raydium') === 0) {
                try {
                    $d = Http::getJson('https://api-v3.raydium.io/pools/info/ids?ids=' . $pool['address'], array(), 8);
                    if (isset($d['data'][0]['feeRate'])) {
                        $x = $d['data'][0];
                        // The share of fees that never reaches LPs: protocol plus fund fees (1e6 units) where the pool
                        // config publishes them; AMM v4 sends 0.03 of its 0.25 points to buybacks (12%).
                        $cut = 0.0;
                        if (isset($x['config']['protocolFeeRate'])) {
                            $cut = ((float) $x['config']['protocolFeeRate'] + (float) (isset($x['config']['fundFeeRate']) ? $x['config']['fundFeeRate'] : 0)) / 1e6;
                        } elseif (isset($x['programId']) && $x['programId'] === '675kPX9MHTjS2zt1qfr1NYHuzeLXfQM9H24wFSUt1Mp8') {
                            $cut = 0.12;
                        }
                        return array((float) $x['feeRate'], 'Raydium API', $cut);
                    }
                } catch (Exception $e) {
                    // fall through to the name
                }
            }
            if (preg_match('/\s(\d+(?:\.\d+)?)%$/', (string) $pool['name'], $m)) {
                return array((float) $m[1] / 100, 'pool name', 0.0);
            }
            return array(null, null, 0.0);
        });
    }

    /**
     * LP pair planner: every pool of the token against one quote, a $P full-range position held for the last
     * 30 days. Fees = daily volume x fee tier x your share of the pool (after the protocol's cut where the DEX
     * publishes it); impermanent loss from the pair's own price path.
     */
    public static function lp($mint, $quote, $positionUsd)
    {
        $ov = Token::overview($mint);
        if (empty($ov['found'])) {
            return array('found' => false);
        }
        $P = max(100.0, min(10000000.0, (float) $positionUsd));
        $byQuote = array();
        foreach ($ov['pools'] as $p) {
            if ($p['warn'] || !$p['quote'] || !$p['base']) {
                continue;
            }
            $other = strtoupper($p['base']) === strtoupper($ov['token']['symbol']) ? $p['quote'] : $p['base'];
            $byQuote[strtoupper($other)][] = $p;
        }
        if (!$byQuote) {
            return array('found' => true, 'pairs' => array(), 'pools' => array());
        }
        uasort($byQuote, function ($a, $b) {
            return count($b) - count($a);
        });
        $quote = strtoupper((string) $quote);
        if (!isset($byQuote[$quote])) {
            $keys = array_keys($byQuote);
            $quote = $keys[0];
        }
        $pools = array_slice($byQuote[$quote], 0, 6);
        return Cache::remember('lp2:' . $mint . ':' . $quote . ':' . round($P), 1800, function () use ($ov, $mint, $pools, $quote, $P, $byQuote) {
            $specs = array();
            $quoteIsStable = in_array($quote, array('USDC', 'USDT', 'PYUSD', 'USDS', 'USD1', 'USDG'), true);
            foreach ($pools as $i => $p) {
                $specs[$i] = array('/onchain/networks/solana/pools/' . $p['address'] . '/ohlcv/day', array('aggregate' => 1, 'limit' => 31, 'currency' => 'usd', 'token' => $mint, 'include_empty_intervals' => 'true'), 3600);
                // For any quote that is not a dollar, the pair price itself: the token priced in the quote token.
                if (!$quoteIsStable) {
                    $specs['r' . $i] = array('/onchain/networks/solana/pools/' . $p['address'] . '/ohlcv/day', array('aggregate' => 1, 'limit' => 31, 'currency' => 'token', 'token' => $mint, 'include_empty_intervals' => 'true'), 3600);
                }
            }
            $res = CG::many($specs, 6);
            $out = array();
            foreach ($pools as $i => $p) {
                list($fee, $src, $protocol) = self::feeTier($p);
                $c = array();
                foreach ((isset($res[$i]) ? tt_get($res[$i], 'data.attributes.ohlcv_list', array()) : array()) as $k) {
                    $c[(int) $k[0]] = array((float) $k[4], (float) $k[5]);
                }
                ksort($c);
                if (count($c) < 7) {
                    continue;
                }
                $first = reset($c);
                $last = end($c);
                $t0 = key(array_slice($c, 0, 1, true));
                $t1 = key(array_slice($c, -1, 1, true));
                // Pair ratio: the token's price in the quote token. For a dollar quote the USD price is that ratio;
                // for anything else it comes from the same pool's candles priced in the quote token.
                $r0 = $first[0];
                $r1 = $last[0];
                if (!$quoteIsStable) {
                    $rc = array();
                    foreach ((isset($res['r' . $i]) ? tt_get($res['r' . $i], 'data.attributes.ohlcv_list', array()) : array()) as $k) {
                        if ((float) $k[4] > 0) {
                            $rc[(int) $k[0]] = (float) $k[4];
                        }
                    }
                    ksort($rc);
                    $r0 = $rc ? reset($rc) : null;
                    $r1 = $rc ? end($rc) : null;
                }
                $ratio = $r0 > 0 && $r1 > 0 ? $r1 / $r0 : null;
                $il = $ratio !== null ? 1 - 2 * sqrt($ratio) / (1 + $ratio) : null;
                $vol = 0.0;
                foreach ($c as $k) {
                    $vol += $k[1];
                }
                $days = count($c);
                $share = $p['reserveUsd'] > 0 ? min(1.0, $P / ($p['reserveUsd'] + $P)) : 0.0;
                $fees = $fee !== null ? $vol * $fee * (1 - $protocol) * $share : null;
                // In a concentrated pool (Orca Whirlpool, Raydium CLMM, Meteora DLMM) most liquidity sits near the price,
                // so this share is what the average LP earns; a full-range position there earns less.
                $concentrated = in_array($p['dexId'], array('orca', 'raydium-clmm', 'meteora', 'meteora-dlmm-pro'), true);
                $out[] = array(
                    'address' => $p['address'], 'name' => $p['name'], 'dex' => $p['dex'], 'reserveUsd' => $p['reserveUsd'],
                    'feeTier' => $fee, 'feeSource' => $src, 'protocolCut' => $protocol, 'days' => $days, 'volumeUsd' => $vol,
                    'share' => $share, 'feesUsd' => $fees, 'ilPct' => $il, 'ilUsd' => $il !== null ? $il * $P : null, 'pairMove' => $ratio !== null ? $ratio - 1 : null,
                    'concentrated' => $concentrated,
                    'netUsd' => $fees !== null && $il !== null ? $fees - $il * $P : null, 'feeApr' => $fees !== null ? $fees / $P * 365 / $days : null,
                );
            }
            usort($out, function ($a, $b) {
                return (float) $b['netUsd'] < (float) $a['netUsd'] ? -1 : 1;
            });
            return array('found' => true, 'token' => $ov['token']['symbol'], 'quote' => $quote, 'positionUsd' => $P, 'pairs' => array_keys($byQuote), 'pools' => $out, 'updated' => time());
        });
    }

    /** Facts the screener's rules run on: tolls from the board, token data in one call, mint powers from chain. */
    public static function screener()
    {
        return Cache::remember('screener:v1', 600, function () {
            $board = Board::get();
            $mints = array_map(function ($r) {
                return $r['mint'];
            }, $board['rows']);
            $sorted = $mints;
            sort($sorted);
            $d = CG::get('/onchain/networks/solana/tokens/multi/' . implode(',', $sorted), array(), 600);
            $tok = array();
            foreach (($d && isset($d['data']) ? $d['data'] : array()) as $t) {
                $tok[$t['attributes']['address']] = $t['attributes'];
            }
            $info = Rpc::mintsInfo($mints);
            $rows = array();
            foreach ($board['rows'] as $r) {
                $a = isset($tok[$r['mint']]) ? $tok[$r['mint']] : array();
                $i = isset($info[$r['mint']]) ? $info[$r['mint']] : null;
                $fdv = tt_num(isset($a['fdv_usd']) ? $a['fdv_usd'] : null);
                $mc = tt_num(isset($a['market_cap_usd']) ? $a['market_cap_usd'] : null);
                $rows[] = array(
                    'mint' => $r['mint'], 'symbol' => $r['symbol'], 'name' => $r['name'], 'image' => $r['image'], 'kind' => $r['kind'],
                    'tolls' => $r['tolls'], 'priceUsd' => tt_num(isset($a['price_usd']) ? $a['price_usd'] : $r['priceUsd']),
                    'volume24h' => tt_num(tt_get($a, 'volume_usd.h24')), 'liquidityUsd' => tt_num(isset($a['total_reserve_in_usd']) ? $a['total_reserve_in_usd'] : null),
                    'fdvUsd' => $fdv, 'mcapUsd' => $mc, 'change24h' => $r['change24h'] !== null ? $r['change24h'] / 100 : null,
                    'mintAuthority' => $i ? !empty($i['mintAuthority']) : null, 'freezeAuthority' => $i ? !empty($i['freezeAuthority']) : null,
                    'permanentDelegate' => $i ? isset($i['ext']['permanentDelegate']) : null, 'transferFeeBps' => $i && isset($i['ext']['transferFee']) ? $i['ext']['transferFee']['bps'] : 0,
                    'noSell' => !empty($r['noSell']),
                );
            }
            return array('rows' => $rows, 'updated' => $board['updated']);
        });
    }

    /** DEX against CEX: +/-2% depth on trusted centralized venues next to Jupiter's 2% sizes. */
    public static function cex($mint)
    {
        $ov = Token::overview($mint);
        if (empty($ov['found'])) {
            return array('found' => false);
        }
        $id = $ov['token']['coingeckoId'];
        $t = Token::tolls($mint);
        $jup = null;
        if (!empty($t['refPrice']) && !empty($t['rows'])) {
            $buy = array();
            foreach ($t['rows'] as $r) {
                if (!empty($r['tokens'])) {
                    $buy[] = array((float) $r['usd'], ($r['usd'] / $r['tokens']) / $t['refPrice'] - 1);
                }
            }
            $jup = array('buy2' => Token::capacity($buy, 0.02), 'sell2' => Token::capacity($t['exitPoints'], 0.02));
        }
        if (!$id) {
            return array('found' => true, 'listed' => false, 'jupiter' => $jup);
        }
        $d = CG::get('/coins/' . $id . '/tickers', array('depth' => 'true', 'order' => 'volume_desc', 'page' => 1), 180);
        $venues = array();
        $asOf = null;
        foreach (($d && isset($d['tickers']) ? $d['tickers'] : array()) as $x) {
            $up = (float) (isset($x['cost_to_move_up_usd']) ? $x['cost_to_move_up_usd'] : 0);
            $dn = (float) (isset($x['cost_to_move_down_usd']) ? $x['cost_to_move_down_usd'] : 0);
            // CoinGecko flags stale and anomalous tickers; a trust score, when it is published, must be green.
            if ($up <= 0 || $dn <= 0 || (!empty($x['trust_score']) && $x['trust_score'] !== 'green') || !empty($x['is_stale']) || !empty($x['is_anomaly'])) {
                continue;
            }
            $f = isset($x['last_fetch_at']) ? strtotime($x['last_fetch_at']) : null;
            if ($f && ($asOf === null || $f < $asOf)) {
                $asOf = $f;
            }
            $venues[] = array('market' => tt_get($x, 'market.name'), 'pair' => $x['base'] . '/' . $x['target'], 'up2' => $up, 'down2' => $dn,
                'priceUsd' => tt_num(tt_get($x, 'converted_last.usd')),
                'spread' => tt_num(isset($x['bid_ask_spread_percentage']) ? $x['bid_ask_spread_percentage'] : null), 'volumeUsd' => tt_num(tt_get($x, 'converted_volume.usd')));
        }
        usort($venues, function ($a, $b) {
            return min($b['up2'], $b['down2']) < min($a['up2'], $a['down2']) ? -1 : 1;
        });
        // Price gap: Solana's live midpoint against the exchanges' last prices, weighted by their 2% depth.
        $w = 0.0;
        $pw = 0.0;
        foreach (array_slice($venues, 0, 8) as $v) {
            if ($v['priceUsd'] > 0) {
                $d = min($v['up2'], $v['down2']);
                $w += $d;
                $pw += $v['priceUsd'] * $d;
            }
        }
        $cexPx = $w > 0 ? $pw / $w : null;
        $dexPx = !empty($t['refPrice']) ? (float) $t['refPrice'] : null;
        // asOf: when CoinGecko last read the oldest of these order books, so the page never calls old depth fresh.
        return array('found' => true, 'listed' => true, 'coinId' => $id, 'jupiter' => $jup, 'venues' => array_slice($venues, 0, 8),
            'cexPrice' => $cexPx, 'dexMid' => $dexPx, 'priceGap' => $cexPx && $dexPx ? $dexPx / $cexPx - 1 : null,
            'pools' => self::dispersion($ov), 'asOf' => $asOf, 'jupiterAt' => isset($t['quotedAt']) ? $t['quotedAt'] : null, 'updated' => time());
    }

    /**
     * Slippage advisor: the standard deviation of one-minute moves over the last three hours, scaled to the
     * ~30 seconds a swap can take to land, at 99% (2.58 sigma), plus half the measured round trip.
     */
    /**
     * Price dispersion across the token's own pools: the last price in each credible pool (at least $10,000 of
     * liquidity, not marked doubtful). A wide spread means one pool is stale or thin and Jupiter's route matters.
     */
    public static function dispersion($ov)
    {
        $ps = array();
        foreach ((isset($ov['pools']) ? $ov['pools'] : array()) as $p) {
            if (empty($p['warn']) && $p['reserveUsd'] >= 10000 && $p['priceUsd'] > 0) {
                $ps[] = array('name' => $p['name'] . ' on ' . $p['dex'], 'address' => $p['address'], 'priceUsd' => (float) $p['priceUsd'], 'reserveUsd' => $p['reserveUsd']);
            }
        }
        if (count($ps) < 2) {
            return null;
        }
        usort($ps, function ($a, $b) {
            return $a['priceUsd'] < $b['priceUsd'] ? -1 : 1;
        });
        $lo = $ps[0];
        $hi = $ps[count($ps) - 1];
        return array('count' => count($ps), 'cheapest' => $lo, 'dearest' => $hi, 'spread' => $hi['priceUsd'] / $lo['priceUsd'] - 1);
    }

    public static function slippage($mint)
    {
        $ov = Token::overview($mint);
        if (empty($ov['found']) || !$ov['topPool']) {
            return array('found' => false);
        }
        $pool = $ov['topPool'];
        return Cache::remember('slip:' . $mint, 120, function () use ($mint, $pool) {
            $d = CG::get('/onchain/networks/solana/pools/' . $pool . '/ohlcv/minute', array('aggregate' => 1, 'limit' => 180, 'currency' => 'usd', 'token' => $mint, 'include_empty_intervals' => 'true'), 120);
            $c = array();
            foreach (($d ? tt_get($d, 'data.attributes.ohlcv_list', array()) : array()) as $k) {
                $c[(int) $k[0]] = (float) $k[4];
            }
            ksort($c);
            $r = array();
            $prev = null;
            foreach ($c as $px) {
                if ($prev && $px > 0) {
                    $r[] = log($px / $prev);
                }
                $prev = $px;
            }
            $sigma = tt_stdev($r);
            $t = Token::tolls($mint);
            $rt = null;
            foreach ((isset($t['rows']) ? $t['rows'] : array()) as $row) {
                if ($row['ok'] && $row['usd'] === 1000) {
                    $rt = $row['roundTrip'];
                }
            }
            $move = $sigma !== null ? 2.58 * $sigma * sqrt(0.5) : null;
            $sug = max(0.001, min(0.05, (float) $move + ($rt !== null ? $rt / 2 : 0)));
            return array('found' => true, 'minutes' => count($r), 'sigma1m' => $sigma, 'move30s' => $move, 'halfToll' => $rt !== null ? $rt / 2 : null, 'suggested' => $sug, 'updated' => time());
        });
    }

    /** Second-by-second candles around a fill (15 second bars, two minutes either side). */
    public static function replay($pool, $ts, $token)
    {
        if (!tt_is_address($pool) || !tt_is_address($token)) {
            throw new UpstreamError('Bad pool or token.');
        }
        $ts = (int) $ts;
        $d = CG::get('/onchain/networks/solana/pools/' . $pool . '/ohlcv/second', array('aggregate' => 15, 'limit' => 16, 'before_timestamp' => $ts + 120, 'currency' => 'usd', 'token' => $token, 'include_empty_intervals' => 'true'), 30 * 86400);
        $c = array();
        foreach (($d ? tt_get($d, 'data.attributes.ohlcv_list', array()) : array()) as $k) {
            $c[] = array((int) $k[0], (float) $k[1], (float) $k[2], (float) $k[3], (float) $k[4], (float) $k[5]);
        }
        usort($c, function ($a, $b) {
            return $a[0] - $b[0];
        });
        return array('candles' => $c, 'ts' => $ts);
    }
}
