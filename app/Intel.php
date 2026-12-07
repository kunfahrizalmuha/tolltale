<?php
// Token intelligence from CoinGecko, each piece set against what it means for an exit:
// holder trend, the 24 hour trade tape, the supply that is not circulating yet, news with the price reaction,
// the CoinGecko profile, and the public companies that hold SOL.

class Intel
{
    /** Holder count over 30 days, against the price over the same days. */
    public static function holders($mint)
    {
        return Cache::remember('intel:holders:' . $mint, 3600, function () use ($mint) {
            $d = CG::get('/onchain/networks/solana/tokens/' . $mint . '/holders_chart', array('days' => 30), 3600);
            $pts = array();
            foreach (($d ? tt_get($d, 'data.attributes.token_holders_list', array()) : array()) as $x) {
                $pts[] = array(strtotime($x[0]), (int) $x[1]);
            }
            if (count($pts) < 2) {
                return array('found' => false);
            }
            $first = $pts[0][1];
            $last = $pts[count($pts) - 1][1];
            $c = Token::chart($mint);
            $px = !empty($c['found']) ? $c['change30d'] : null;
            $chg = $first > 0 ? $last / $first - 1 : null;
            $read = null;
            if ($chg !== null && $px !== null) {
                if ($px > 0.05 && $chg < -0.005) {
                    $read = 'Price up while holders fall: fewer wallets are holding the rally, which usually means distribution.';
                } elseif ($px < -0.05 && $chg > 0.005) {
                    $read = 'Price down while holders grow: new wallets are buying the drop.';
                } elseif ($chg > 0.02) {
                    $read = 'Holders are growing.';
                } elseif ($chg < -0.02) {
                    $read = 'Holders are leaving.';
                } else {
                    $read = 'The holder base is steady.';
                }
            }
            return array('found' => true, 'points' => $pts, 'first' => $first, 'last' => $last, 'change' => $chg, 'priceChange' => $px, 'read' => $read, 'updated' => time());
        });
    }

    /**
     * The trade tape in three cuts, because 300 small trades can cover minutes while large ones span the day:
     * every trade, trades above $1,000 and trades above $10,000, each over the last 24 hours (newest 300 per cut).
     */
    public static function flow($mint)
    {
        return Cache::remember('intel:flow3:' . $mint, 120, function () use ($mint) {
            $path = '/onchain/networks/solana/tokens/' . $mint . '/trades';
            $r = CG::many(array(
                'all' => array($path, array('trading_period' => '1d'), 120),
                'mid' => array($path, array('trading_period' => '1d', 'trade_volume_in_usd_greater_than' => 1000), 180),
                'whale' => array($path, array('trading_period' => '1d', 'trade_volume_in_usd_greater_than' => 10000), 300),
            ), 3);
            $tape = function ($d) {
                $rows = array();
                foreach (($d && isset($d['data']) ? $d['data'] : array()) as $t) {
                    $a = $t['attributes'];
                    if (!empty($a['is_anomalous'])) {
                        continue;
                    }
                    $rows[] = array('ts' => strtotime($a['block_timestamp']), 'kind' => $a['kind'], 'usd' => (float) $a['volume_in_usd'], 'wallet' => $a['tx_from_address'],
                        'dex' => $a['pool_dex'], 'pool' => $a['pool_address'], 'tx' => $a['tx_hash']);
                }
                return $rows;
            };
            $cuts = array('all' => $tape($r['all']), 'mid' => $tape($r['mid']), 'whale' => $tape($r['whale']));
            if (!$cuts['all'] && !$cuts['whale']) {
                return array('found' => false);
            }
            $bucket = function ($label, $rows, $lo, $hi) {
                $x = array('label' => $label, 'buyUsd' => 0.0, 'sellUsd' => 0.0, 'buys' => 0, 'sells' => 0, 'from' => null, 'to' => null, 'full' => count($rows) >= 300);
                $buyers = array();
                $sellers = array();
                foreach ($rows as $t) {
                    if ($t['usd'] < $lo || $t['usd'] >= $hi) {
                        continue;
                    }
                    $b = $t['kind'] === 'buy';
                    $x[$b ? 'buyUsd' : 'sellUsd'] += $t['usd'];
                    $x[$b ? 'buys' : 'sells']++;
                    if ($b) {
                        $buyers[$t['wallet']] = 1;
                    } else {
                        $sellers[$t['wallet']] = 1;
                    }
                }
                if ($rows) {
                    $ts = array_column($rows, 'ts');
                    $x['from'] = min($ts);
                    $x['to'] = max($ts);
                }
                $x['netUsd'] = $x['buyUsd'] - $x['sellUsd'];
                $x['buyers'] = count($buyers);
                $x['sellers'] = count($sellers);
                return $x;
            };
            $buckets = array(
                $bucket('Under $1k', $cuts['all'], 0, 1000),
                $bucket('$1k to $10k', $cuts['mid'], 1000, 10000),
                $bucket('$10k and up', $cuts['whale'], 10000, INF),
            );
            // A $20k trade sits in all three cuts; each trade counts once.
            $dex = array();
            $seen = array();
            foreach (array_merge($cuts['all'], $cuts['mid'], $cuts['whale']) as $t) {
                $id = $t['tx'] . ':' . $t['usd'] . ':' . $t['kind'];
                if (isset($seen[$id])) {
                    continue;
                }
                $seen[$id] = 1;
                $dex[$t['dex']] = (isset($dex[$t['dex']]) ? $dex[$t['dex']] : 0) + $t['usd'];
            }
            arsort($dex);
            $tot = array_sum($dex);
            $dexOut = array();
            foreach (array_slice($dex, 0, 5, true) as $k => $v) {
                $dexOut[] = array('dex' => $k, 'share' => $tot > 0 ? $v / $tot : null);
            }
            $whales = $cuts['whale'];
            usort($whales, function ($a, $b) {
                return $b['usd'] < $a['usd'] ? -1 : 1;
            });
            return array('found' => true, 'buckets' => $buckets, 'dexes' => $dexOut, 'top' => array_slice($whales, 0, 6), 'updated' => time());
        });
    }

    /** Supply that is not circulating yet, valued now and set against the exit the pools can carry. */
    public static function supply($mint)
    {
        $ov = Token::overview($mint);
        if (empty($ov['found']) || empty($ov['token']['coingeckoId'])) {
            return array('found' => false, 'why' => 'CoinGecko does not list this token, so it has no supply breakdown.');
        }
        $id = $ov['token']['coingeckoId'];
        return Cache::remember('intel:supply:' . $mint, 3600, function () use ($mint, $id, $ov) {
            $d = CG::get('/coins/' . $id . '/supply_breakdown', array(), 3600);
            if (!$d || empty($d['supply_data'])) {
                return array('found' => false, 'why' => 'CoinGecko has no supply breakdown for this coin.');
            }
            $s = $d['supply_data'];
            $px = (float) $ov['token']['priceUsd'];
            $total = tt_num($s['total_supply']);
            $circ = tt_num($s['circulating_supply']);
            $outst = tt_num($s['outstanding_supply']);
            $issuedNotCirc = $outst !== null && $circ !== null ? max(0, $outst - $circ) : null;
            $notIssued = $total !== null && $outst !== null ? max(0, $total - $outst) : null;
            $t = Token::tolls($mint);
            $p10 = isset($t['exit']['p10']) ? $t['exit']['p10'] : null;
            $vol = (float) $ov['token']['volume24h'];
            $overUsd = $issuedNotCirc !== null ? $issuedNotCirc * $px : null;
            $wallets = array();
            foreach ((isset($d['non_circulating_wallets']) ? $d['non_circulating_wallets'] : array()) as $w) {
                $wallets[] = $w;
            }
            return array('found' => true, 'coinId' => $id, 'total' => $total, 'circulating' => $circ, 'outstanding' => $outst,
                'issuedNotCirculating' => $issuedNotCirc, 'notIssued' => $notIssued, 'overhangUsd' => $overUsd, 'notIssuedUsd' => $notIssued !== null ? $notIssued * $px : null,
                'circulatingShare' => $total > 0 && $circ !== null ? $circ / $total : null,
                'exit10' => $p10, 'overhangVsExit' => $overUsd !== null && $p10 && $p10['usd'] > 0 ? $overUsd / $p10['usd'] : null,
                'daysAt10pct' => $overUsd !== null && $vol > 0 ? $overUsd / (0.1 * $vol) : null,
                'wallets' => array_slice($wallets, 0, 8), 'lastUpdated' => isset($s['last_updated']) ? strtotime($s['last_updated']) : null, 'updated' => time());
        });
    }

    /** News and insights on CoinGecko for this coin, each with what the price did after it was posted. */
    public static function news($mint)
    {
        $ov = Token::overview($mint);
        if (empty($ov['found']) || empty($ov['token']['coingeckoId'])) {
            return array('found' => false, 'why' => 'CoinGecko does not list this token, so it has no news feed.');
        }
        $id = $ov['token']['coingeckoId'];
        return Cache::remember('intel:news2:' . $mint, 1800, function () use ($mint, $id) {
            $r = CG::many(array(
                'news' => array('/news', array('coin_id' => $id, 'per_page' => 10), 1800),
                'ins' => array('/insights', array('coin_id' => $id, 'per_page' => 10), 1800),
                'coin' => array('/coins/' . $id, array('localization' => 'false', 'tickers' => 'false', 'community_data' => 'false', 'developer_data' => 'false', 'sparkline' => 'false'), 3600),
            ), 3);
            $c = Token::chart($mint);
            $series = !empty($c['found']) && !empty($c['series']) ? $c['series'] : array();
            $last = $series ? $series[count($series) - 1][4] : null;
            // Price reaction from 4 hour pool candles: the open of the candle the item landed in, 24 hours later, and now.
            $react = function ($ts) use ($series, $last) {
                // Outside the candles there is no price to compare: an item older than the series gets no reaction.
                if (!$series || $ts < $series[0][0] || $ts > $series[count($series) - 1][0] + 4 * 3600) {
                    return array('after24h' => null, 'sinceThen' => null);
                }
                $at = null;
                $after = null;
                foreach ($series as $k) {
                    if ($at === null && $k[0] + 4 * 3600 > $ts) {
                        $at = $k[1];
                    }
                    if ($after === null && $k[0] >= $ts + 24 * 3600) {
                        $after = $k[1];
                    }
                }
                return array('after24h' => $at && $after ? $after / $at - 1 : null, 'sinceThen' => $at && $last ? $last / $at - 1 : null);
            };
            $items = array();
            foreach (($r['news'] ? $r['news'] : array()) as $n) {
                $ts = strtotime($n['posted_at']);
                $items[] = array('kind' => $n['type'] === 'guide' ? 'Guide' : 'News', 'title' => $n['title'], 'url' => $n['url'], 'source' => $n['source_name'], 'ts' => $ts) + $react($ts);
            }
            foreach (($r['ins'] ? $r['ins'] : array()) as $n) {
                $ts = strtotime($n['posted_at']);
                $items[] = array('kind' => 'Insight', 'title' => $n['title'], 'text' => $n['description'], 'url' => null, 'source' => 'CoinGecko', 'ts' => $ts) + $react($ts);
            }
            usort($items, function ($a, $b) {
                return $b['ts'] < $a['ts'] ? -1 : 1;
            });
            $k = $r['coin'];
            $md = $k && isset($k['market_data']) ? $k['market_data'] : array();
            $profile = $k ? array(
                'id' => $id, 'rank' => isset($k['market_cap_rank']) ? $k['market_cap_rank'] : null, 'categories' => array_slice(isset($k['categories']) ? $k['categories'] : array(), 0, 6),
                'sentimentUp' => tt_frac(isset($k['sentiment_votes_up_percentage']) ? $k['sentiment_votes_up_percentage'] : null),
                'watchlists' => isset($k['watchlist_portfolio_users']) ? (int) $k['watchlist_portfolio_users'] : null,
                'ath' => tt_num(tt_get($md, 'ath.usd')), 'athChange' => tt_frac(tt_get($md, 'ath_change_percentage.usd')), 'athDate' => tt_get($md, 'ath_date.usd') ? strtotime(tt_get($md, 'ath_date.usd')) : null,
                'chg7d' => tt_frac(tt_get($md, 'price_change_percentage_7d')), 'chg30d' => tt_frac(tt_get($md, 'price_change_percentage_30d')), 'chg1y' => tt_frac(tt_get($md, 'price_change_percentage_1y')),
                'mcapFdv' => tt_num(tt_get($md, 'market_cap_fdv_ratio')), 'genesis' => isset($k['genesis_date']) ? $k['genesis_date'] : null,
                'homepage' => tt_get($k, 'links.homepage.0'), 'twitter' => tt_get($k, 'links.twitter_screen_name'),
            ) : null;
            return array('found' => true, 'coinId' => $id, 'items' => array_slice($items, 0, 12), 'profile' => $profile, 'updated' => time());
        });
    }

    /** Public companies holding SOL, and what unwinding their stacks would take on Solana's own pools. */
    public static function companies()
    {
        return Cache::remember('intel:companies', 1800, function () {
            $d = CG::get('/companies/public_treasury/solana', array(), 3600);
            if (!$d || empty($d['companies'])) {
                return array('found' => false);
            }
            $t = Token::tolls(MINT_SOL);
            $ov = Token::overview(MINT_SOL);
            $px = (float) $ov['token']['priceUsd'];
            $vol = (float) $ov['token']['volume24h'];
            $exit = isset($t['exit']) ? $t['exit'] : array();
            $rows = array();
            foreach ($d['companies'] as $c) {
                $usd = (float) $c['total_holdings'] * $px;
                $rows[] = array('name' => $c['name'], 'symbol' => $c['symbol'], 'country' => $c['country'], 'sol' => (float) $c['total_holdings'], 'usd' => $usd,
                    'shareOfSupply' => tt_frac($c['percentage_of_total_supply']),
                    // Days of the whole Solana DEX volume at a 10% share it would take to sell the stack on chain.
                    'daysAt10pct' => $vol > 0 ? $usd / (0.1 * $vol) : null,
                    // Sales that each stay under 1% loss. When even the largest size quoted stays under 1% (bound "above"), this is an upper bound.
                    'tranches1pct' => isset($exit['p1']['usd']) && $exit['p1']['usd'] > 0 ? (int) ceil($usd / $exit['p1']['usd']) : null,
                    'tranchesAtMost' => isset($exit['p1']['bound']) && $exit['p1']['bound'] === 'above');
            }
            return array('found' => true, 'totalSol' => (float) $d['total_holdings'], 'totalUsd' => (float) $d['total_holdings'] * $px, 'dominance' => tt_frac($d['market_cap_dominance']),
                'solPrice' => $px, 'dexVolume24h' => $vol, 'exit' => $exit, 'companies' => $rows, 'updated' => time());
        });
    }
}
