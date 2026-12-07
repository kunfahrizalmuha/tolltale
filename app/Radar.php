<?php
// Radar: what the market is looking at, measured against what it would cost to trade it.
// Top movers, fresh CoinGecko listings, attention (search and trending) and sectors, each with the exit in view.

class Radar
{
    /** Coin id => Solana mint, refreshed hourly so fresh listings are found. */
    public static function mints()
    {
        return Cache::remember('cg:solmints:1h', 3600, function () {
            $d = CG::get('/coins/list', array('include_platform' => 'true'), 3600);
            $out = array();
            foreach (($d ? $d : array()) as $c) {
                if (!empty($c['platforms']['solana'])) {
                    $out[$c['id']] = $c['platforms']['solana'];
                }
            }
            $out['solana'] = MINT_SOL;
            return $out;
        }, 86400 * 3);
    }

    /** Round trips at $1,000 for a list of mints, in one Jupiter batch. Cached five minutes. */
    public static function tolls($mints, $usd = 1000)
    {
        $mints = array_values(array_unique($mints));
        if (!$mints) {
            return array();
        }
        $key = 'radar:tolls:' . $usd . ':' . md5(implode(',', $mints));
        return Cache::remember($key, 300, function () use ($mints, $usd) {
            $info = Rpc::mintsInfo($mints);
            $items = array();
            foreach ($mints as $m) {
                if (isset($info[$m]['decimals'])) {
                    $items[$m] = array($m, $info[$m]['decimals']);
                }
            }
            $rt = Token::batchRoundTrip($items, array($usd), 60);
            $out = array();
            foreach ($rt as $m => $r) {
                $out[$m] = array('rt' => $r[$usd]['rt'], 'buyPx' => $r[$usd]['buyPx'], 'noSell' => !empty($r[$usd]['noRoute']),
                    'mintAuthority' => !empty($info[$m]['mintAuthority']), 'freezeAuthority' => !empty($info[$m]['freezeAuthority']));
            }
            return $out;
        }, 1800);
    }

    /** The largest gainers and losers on CoinGecko that live on Solana, with what a $1,000 round trip costs now. */
    public static $retry = false;

    public static function movers($duration)
    {
        $duration = in_array($duration, array('1h', '24h', '7d', '30d'), true) ? $duration : '24h';
        $res = self::moversBuild($duration);
        // An answer without round trips is shown once and not kept, so the next visit quotes again.
        if (self::$retry) {
            Cache::forget('radar:movers:' . $duration);
        }
        return $res;
    }

    private static function moversBuild($duration)
    {
        return Cache::remember('radar:movers:' . $duration, 300, function () use ($duration) {
            $d = CG::get('/coins/top_gainers_losers', array('vs_currency' => 'usd', 'duration' => $duration, 'top_coins' => 'all'), 300);
            $map = Radar::mints();
            $field = 'usd_' . $duration . '_change';
            $pick = function ($list) use ($map, $field) {
                $out = array();
                foreach (($list ? $list : array()) as $c) {
                    if (isset($map[$c['id']])) {
                        $out[] = array('id' => $c['id'], 'mint' => $map[$c['id']], 'symbol' => strtoupper($c['symbol']), 'name' => $c['name'], 'image' => tt_small_img($c['image']),
                            'rank' => $c['market_cap_rank'], 'priceUsd' => tt_num($c['usd']), 'volume24h' => tt_num($c['usd_24h_vol']),
                            'change' => isset($c[$field]) ? tt_frac($c[$field]) : null);
                    }
                }
                return $out;
            };
            $gain = array_slice($pick($d ? $d['top_gainers'] : array()), 0, 10);
            $lose = array_slice($pick($d ? $d['top_losers'] : array()), 0, 10);
            // Movers still show when Jupiter is busy; the round trips then read "not quoted" instead of failing the page.
            $pending = false;
            try {
                $tolls = Radar::tolls(array_map(function ($r) {
                    return $r['mint'];
                }, array_merge($gain, $lose)));
            } catch (UpstreamError $e) {
                $tolls = array();
                $pending = true;
            }
            foreach (array(&$gain, &$lose) as &$list) {
                foreach ($list as &$r) {
                    $t = isset($tolls[$r['mint']]) ? $tolls[$r['mint']] : null;
                    $r['toll1k'] = $t ? $t['rt'] : null;
                    $r['noSell'] = $t ? $t['noSell'] : null;
                    // CoinGecko's price against what Jupiter fills for $1,000: a gap means the listed move is not tradeable at that price.
                    $r['fillGap'] = $t && $t['buyPx'] && $r['priceUsd'] ? $t['buyPx'] / $r['priceUsd'] - 1 : null;
                    // How much of the move the round trip eats.
                    $r['tollShare'] = $t && $t['rt'] !== null && $r['change'] ? max(0, $t['rt']) / abs($r['change']) : null;
                }
                unset($r);
            }
            unset($list);
            $res = array('duration' => $duration, 'gainers' => $gain, 'losers' => $lose, 'tollsPending' => $pending, 'scanned' => $d ? count($d['top_gainers']) + count($d['top_losers']) : 0, 'updated' => time());
            if ($pending) {
                Radar::$retry = true;
            }
            return $res;
        }, 3600);
    }

    /** Coins CoinGecko listed most recently that live on Solana, with on-chain depth and the launchpad record. */
    public static function listings()
    {
        return Cache::remember('radar:listings', 600, function () {
            $d = CG::get('/coins/list/new', array(), 600);
            $map = Radar::mints();
            $sol = array();
            foreach (($d ? $d : array()) as $c) {
                if (isset($map[$c['id']])) {
                    $sol[$c['id']] = array('id' => $c['id'], 'symbol' => strtoupper($c['symbol']), 'name' => $c['name'], 'mint' => $map[$c['id']], 'listedAt' => (int) $c['activated_at']);
                }
            }
            $sol = array_slice($sol, 0, 30, true);
            if (!$sol) {
                return array('rows' => array(), 'scanned' => $d ? count($d) : 0, 'updated' => time());
            }
            $mk = CG::get('/coins/markets', array('vs_currency' => 'usd', 'ids' => implode(',', array_keys($sol)), 'per_page' => 100, 'price_change_percentage' => '24h'), 600);
            foreach (($mk ? $mk : array()) as $m) {
                if (isset($sol[$m['id']])) {
                    $sol[$m['id']] += array('image' => tt_small_img($m['image']), 'priceUsd' => tt_num($m['current_price']), 'mcapUsd' => tt_num($m['market_cap']),
                        'fdvUsd' => tt_num($m['fully_diluted_valuation']), 'volume24h' => tt_num($m['total_volume']), 'change24h' => tt_frac($m['price_change_percentage_24h']));
                }
            }
            $mints = array_values(array_map(function ($r) {
                return $r['mint'];
            }, $sol));
            $specs = array();
            foreach (array_chunk($mints, 30) as $i => $chunk) {
                sort($chunk);
                $specs[$i] = array('/onchain/networks/solana/tokens/multi/' . implode(',', $chunk), array(), 600);
            }
            $oc = array();
            foreach (CG::many($specs, 2) as $r) {
                foreach (($r && isset($r['data']) ? $r['data'] : array()) as $t) {
                    $oc[$t['attributes']['address']] = $t['attributes'];
                }
            }
            $rows = array();
            foreach ($sol as $r) {
                $a = isset($oc[$r['mint']]) ? $oc[$r['mint']] : array();
                $r['liquidityUsd'] = tt_num(isset($a['total_reserve_in_usd']) ? $a['total_reserve_in_usd'] : null);
                $r['launchpad'] = isset($a['launchpad_details']) && $a['launchpad_details']['graduation_percentage'] !== null
                    ? ($a['launchpad_details']['completed'] ? 'graduated' : 'on curve ' . round($a['launchpad_details']['graduation_percentage']) . '%') : null;
                // The quote side of the pools (half the liquidity) against the market cap: the most a seller can be paid.
                $r['depthRatio'] = !empty($r['mcapUsd']) && $r['liquidityUsd'] !== null ? min(1.0, $r['liquidityUsd'] / 2 / $r['mcapUsd']) : null;
                $rows[] = $r;
            }
            return array('rows' => $rows, 'scanned' => $d ? count($d) : 0, 'updated' => time());
        }, 7200);
    }

    /** Attention: CoinGecko's trending searches and GeckoTerminal's trending Solana pools, against depth. */
    public static function attention()
    {
        return Cache::remember('radar:attention', 300, function () {
            $r = CG::many(array(
                'search' => array('/search/trending', array(), 600),
                'tp5' => array('/onchain/networks/solana/trending_pools', array('duration' => '5m', 'include' => 'base_token', 'page' => 1), 180),
                'tp1' => array('/onchain/networks/solana/trending_pools', array('duration' => '1h', 'include' => 'base_token', 'page' => 1), 300),
                'gts' => array('/onchain/pools/trending_search', array('include' => 'base_token', 'pools' => 20), 600),
            ), 4);
            $map = Radar::mints();
            $rows = array();
            $add = function ($mint, $sym, $name, $img, $signal) use (&$rows) {
                if (in_array($mint, array(MINT_SOL, MINT_USDC, MINT_USDT), true)) {
                    return;
                }
                if (!isset($rows[$mint])) {
                    $rows[$mint] = array('mint' => $mint, 'symbol' => $sym, 'name' => $name, 'image' => $img, 'signals' => array());
                }
                // One signal per source: a token with several trending pools keeps its best rank.
                $src = preg_replace('/ #\d+$/', '', $signal);
                foreach ($rows[$mint]['signals'] as $have) {
                    if (preg_replace('/ #\d+$/', '', $have) === $src) {
                        return;
                    }
                }
                $rows[$mint]['signals'][] = $signal;
                if (!$rows[$mint]['image'] && $img) {
                    $rows[$mint]['image'] = $img;
                }
            };
            foreach (($r['search'] && isset($r['search']['coins']) ? $r['search']['coins'] : array()) as $i => $c) {
                $it = $c['item'];
                if (isset($map[$it['id']])) {
                    $add($map[$it['id']], strtoupper($it['symbol']), $it['name'], $it['small'], 'CoinGecko search #' . ($i + 1));
                }
            }
            foreach (array('tp5' => '5 minutes', 'tp1' => '1 hour', 'gts' => 'search') as $k => $label) {
                $d = $r[$k];
                $inc = array();
                foreach (($d && isset($d['included']) ? $d['included'] : array()) as $x) {
                    $inc[$x['id']] = $x['attributes'];
                }
                $rank = 0;
                foreach (($d && isset($d['data']) ? $d['data'] : array()) as $p) {
                    if (strpos($p['id'], 'solana_') !== 0) {
                        continue;
                    }
                    $rank++;
                    $bid = tt_get($p, 'relationships.base_token.data.id');
                    $b = isset($inc[$bid]) ? $inc[$bid] : null;
                    if ($b && $rank <= 12) {
                        $img = isset($b['image_url']) && strpos((string) $b['image_url'], 'missing') === false ? $b['image_url'] : null;
                        $add($b['address'], $b['symbol'], $b['name'], $img, $k === 'gts' ? 'GeckoTerminal search #' . $rank : 'Trending ' . $label . ' #' . $rank);
                    }
                }
            }
            $rows = array_slice($rows, 0, 24, true);
            $mints = array_keys($rows);
            $specs = array();
            foreach (array_chunk($mints, 30) as $i => $chunk) {
                sort($chunk);
                $specs[$i] = array('/onchain/networks/solana/tokens/multi/' . implode(',', $chunk), array(), 300);
            }
            foreach (CG::many($specs, 2) as $res) {
                foreach (($res && isset($res['data']) ? $res['data'] : array()) as $t) {
                    $a = $t['attributes'];
                    if (isset($rows[$a['address']])) {
                        $liq = tt_num($a['total_reserve_in_usd']);
                        $vol = tt_num(tt_get($a, 'volume_usd.h24'));
                        $mc = tt_num($a['market_cap_usd']) !== null ? tt_num($a['market_cap_usd']) : tt_num($a['fdv_usd']);
                        $rows[$a['address']] += array('priceUsd' => tt_num($a['price_usd']), 'liquidityUsd' => $liq, 'volume24h' => $vol, 'mcapUsd' => $mc,
                            // Turnover: a day's volume over the liquidity that has to absorb it.
                            'turnover' => $liq > 0 && $vol !== null ? $vol / $liq : null, 'depthRatio' => $mc > 0 && $liq !== null ? min(1.0, $liq / 2 / $mc) : null);
                    }
                }
            }
            $rows = array_values($rows);
            usort($rows, function ($a, $b) {
                return count($b['signals']) - count($a['signals']) ?: ((isset($b['volume24h']) ? $b['volume24h'] : 0) < (isset($a['volume24h']) ? $a['volume24h'] : 0) ? -1 : 1);
            });
            $cats = array();
            foreach (($r['search'] && isset($r['search']['categories']) ? $r['search']['categories'] : array()) as $c) {
                $cats[] = array('name' => $c['name'], 'change24h' => tt_frac(tt_get($c, 'data.market_cap_change_percentage_24h.usd')));
            }
            return array('rows' => $rows, 'categories' => array_slice($cats, 0, 6), 'updated' => time());
        }, 3600);
    }

    /** Sectors: Solana categories on CoinGecko, and the on-chain narratives where volume is moving fastest. */
    public static function sectors()
    {
        return Cache::remember('radar:sectors', 600, function () {
            $r = CG::many(array(
                'cats' => array('/coins/categories', array('order' => 'market_cap_desc'), 900),
                'oc' => array('/onchain/categories', array('sort' => 'h6_volume_percentage_desc', 'page' => 1), 900),
            ), 2);
            $sol = array();
            foreach (($r['cats'] ? $r['cats'] : array()) as $c) {
                $isSol = stripos($c['name'], 'solana') !== false || in_array($c['id'], array('pump-fun', 'letsbonk-fun-ecosystem', 'jupiter-dtf', 'pump-fund-portfolio', 'bags-ecosystem', 'believe-app-ecosystem', 'meteora-ecosystem', 'raydium-ecosystem', 'time-fun-ecosystem'), true);
                if ($isSol && $c['market_cap'] > 500000 && $c['market_cap_change_24h'] !== null) {
                    $sol[] = array('id' => $c['id'], 'name' => $c['name'], 'mcapUsd' => $c['market_cap'], 'change24h' => $c['market_cap_change_24h'] / 100,
                        'volume24h' => $c['volume_24h'], 'turnover' => $c['market_cap'] > 0 ? $c['volume_24h'] / $c['market_cap'] : null,
                        'top' => array_slice(isset($c['top_3_coins']) ? $c['top_3_coins'] : array(), 0, 3));
                }
            }
            usort($sol, function ($a, $b) {
                return $b['change24h'] < $a['change24h'] ? -1 : 1;
            });
            // On-chain narratives (GeckoTerminal categories) with volume accelerating, and their busiest Solana pools.
            $narr = array();
            foreach (($r['oc'] && isset($r['oc']['data']) ? $r['oc']['data'] : array()) as $c) {
                $a = $c['attributes'];
                if (tt_num($a['h24_volume_usd']) < 50000) {
                    continue;
                }
                $narr[$c['id']] = array('id' => $c['id'], 'name' => $a['name'], 'volume24h' => tt_num($a['h24_volume_usd']), 'liquidityUsd' => tt_num($a['reserve_in_usd']),
                    'tx24h' => (int) $a['h24_tx_count'], 'volChange1h' => tt_frac(tt_get($a, 'volume_change_percentage.h1')),
                    'volChange6h' => tt_frac(tt_get($a, 'volume_change_percentage.h6')), 'volChange24h' => tt_frac(tt_get($a, 'volume_change_percentage.h24')), 'pools' => array());
            }
            $narr = array_slice($narr, 0, 8, true);
            $specs = array();
            foreach (array_slice(array_keys($narr), 0, 6) as $id) {
                $specs[$id] = array('/onchain/categories/' . $id . '/pools', array('include' => 'base_token', 'sort' => 'h6_trending', 'page' => 1), 900);
            }
            foreach (CG::many($specs, 3) as $id => $d) {
                $inc = array();
                foreach (($d && isset($d['included']) ? $d['included'] : array()) as $x) {
                    $inc[$x['id']] = $x['attributes'];
                }
                foreach (($d && isset($d['data']) ? $d['data'] : array()) as $p) {
                    if (strpos($p['id'], 'solana_') !== 0 || count($narr[$id]['pools']) >= 4) {
                        continue;
                    }
                    $b = isset($inc[tt_get($p, 'relationships.base_token.data.id')]) ? $inc[tt_get($p, 'relationships.base_token.data.id')] : null;
                    // One row per token: a token with several pools shows its busiest one.
                    if ($b && !in_array($b['address'], array_column($narr[$id]['pools'], 'mint'), true)) {
                        $narr[$id]['pools'][] = array('mint' => $b['address'], 'symbol' => $b['symbol'], 'image' => isset($b['image_url']) && strpos((string) $b['image_url'], 'missing') === false ? $b['image_url'] : null,
                            'liquidityUsd' => tt_num($p['attributes']['reserve_in_usd']), 'volume24h' => tt_num(tt_get($p, 'attributes.volume_usd.h24')),
                            'change24h' => tt_frac(tt_get($p, 'attributes.price_change_percentage.h24')));
                    }
                }
            }
            return array('solana' => $sol, 'narratives' => array_values($narr), 'updated' => time());
        }, 3600);
    }
}
