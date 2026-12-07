<?php
// Pulse: Solana launches as they happen (new pairs, the final stretch of a bonding curve, fresh migrations)
// and the market's own pulse (global cap, fear and greed, Solana sectors), all from the CoinGecko API.

class Pulse
{
    /** Bonding-curve launchpads on Solana, by GeckoTerminal DEX id. */
    public static $curves = array('pump-fun' => 'Pump.fun', 'meteora-dbc' => 'Meteora DBC', 'raydium-launchlab' => 'LaunchLab', 'letsbonk-fun' => 'LetsBonk', 'boop-fun' => 'Boop', 'moonit' => 'Moonit', 'heaven' => 'Heaven');
    /** Where graduated tokens land (Raydium CPMM is listed as raydium). */
    public static $landings = array('pumpswap' => 'PumpSwap', 'meteora-damm-v2' => 'Meteora DAMM v2', 'raydium' => 'Raydium', 'meteora' => 'Meteora');

    /** Cache life that stretches when the day's CoinGecko budget runs low, so a tab left open cannot drain it. */
    public static function ttl($base)
    {
        $used = Budget::used() / Budget::cap();
        return $used > 0.85 ? $base * 10 : ($used > 0.6 ? $base * 3 : $base);
    }

    public static function feed($col)
    {
        if ($col === 'new') {
            return Cache::remember('pulse:new', self::ttl(45), function () {
                $d = CG::get('/onchain/networks/solana/new_pools', array('include' => 'base_token,quote_token,dex', 'page' => 1), Pulse::ttl(45));
                return Pulse::cards($d, 'new');
            }, 3600);
        }
        if ($col === 'stretch') {
            return Cache::remember('pulse:stretch', self::ttl(90), function () {
                $all = array('data' => array(), 'included' => array());
                // The busiest curves of the last three days, still holding reserves (a finished curve is emptied).
                foreach (array(1, 2) as $page) {
                    $d = CG::get('/onchain/pools/megafilter', array('networks' => 'solana', 'dexes' => implode(',', array_keys(Pulse::$curves)), 'sort' => 'fdv_usd_desc',
                        'pool_created_hour_max' => 72, 'reserve_in_usd_min' => 500, 'tx_count_min' => 20, 'tx_count_duration' => '1h', 'include' => 'base_token,quote_token,dex', 'page' => $page), Pulse::ttl(90));
                    Pulse::merge($all, $d);
                }
                return Pulse::cards($all, 'stretch');
            }, 3600);
        }
        return Cache::remember('pulse:migrated', self::ttl(120), function () {
            $all = array('data' => array(), 'included' => array());
            foreach (array(1, 2) as $page) {
                $d = CG::get('/onchain/pools/megafilter', array('networks' => 'solana', 'dexes' => implode(',', array_keys(Pulse::$landings)), 'sort' => 'pool_created_at_desc',
                    'pool_created_hour_max' => 12, 'reserve_in_usd_min' => 2000, 'include' => 'base_token,quote_token,dex', 'page' => $page), Pulse::ttl(120));
                Pulse::merge($all, $d);
            }
            return Pulse::cards($all, 'migrated');
        }, 3600);
    }

    public static function merge(&$all, $d)
    {
        if ($d && isset($d['data'])) {
            $all['data'] = array_merge($all['data'], $d['data']);
            $all['included'] = array_merge($all['included'], isset($d['included']) ? $d['included'] : array());
        }
    }

    /** Pools with their base token joined to its launchpad record (graduation, migration) from tokens/multi. */
    public static function cards($d, $col)
    {
        $inc = array();
        foreach (($d && isset($d['included']) ? $d['included'] : array()) as $i) {
            $inc[$i['type'] . ':' . $i['id']] = $i['attributes'];
        }
        $pools = array();
        $mints = array();
        foreach (($d && isset($d['data']) ? $d['data'] : array()) as $p) {
            $a = $p['attributes'];
            $bid = tt_get($p, 'relationships.base_token.data.id');
            $qid = tt_get($p, 'relationships.quote_token.data.id');
            $dex = tt_get($p, 'relationships.dex.data.id');
            $base = isset($inc['token:' . $bid]) ? $inc['token:' . $bid] : null;
            $quote = isset($inc['token:' . $qid]) ? $inc['token:' . $qid] : null;
            if (!$base || in_array($base['address'], array(MINT_SOL, MINT_USDC, MINT_USDT), true)) {
                continue;
            }
            $pools[$base['address']] = array($a, $base, $quote, $dex, isset($inc['dex:' . $dex]) ? $inc['dex:' . $dex]['name'] : $dex);
            $mints[] = $base['address'];
        }
        $lp = self::launchpad(array_values(array_unique($mints)));
        $out = array();
        foreach ($pools as $mint => $x) {
            list($a, $base, $quote, $dex, $dexName) = $x;
            $l = isset($lp[$mint]) ? $lp[$mint] : null;
            $tx = isset($a['transactions']) ? $a['transactions'] : array();
            $card = array(
                'mint' => $mint, 'symbol' => $base['symbol'], 'name' => $base['name'], 'image' => self::img($base['image_url']),
                'pool' => $a['address'], 'pair' => $a['name'], 'quote' => $quote ? $quote['symbol'] : null, 'dex' => $dex, 'dexName' => $dexName,
                'created' => strtotime($a['pool_created_at']), 'priceUsd' => tt_num($a['base_token_price_usd']),
                'mcapUsd' => tt_num($a['market_cap_usd']) !== null ? tt_num($a['market_cap_usd']) : tt_num($a['fdv_usd']),
                'liquidityUsd' => tt_num($a['reserve_in_usd']),
                'vol5m' => tt_num(tt_get($a, 'volume_usd.m5')), 'vol1h' => tt_num(tt_get($a, 'volume_usd.h1')), 'vol24h' => tt_num(tt_get($a, 'volume_usd.h24')),
                'chg5m' => tt_frac(tt_get($a, 'price_change_percentage.m5')), 'chg1h' => tt_frac(tt_get($a, 'price_change_percentage.h1')),
                'buys1h' => (int) tt_get($tx, 'h1.buys', 0), 'sells1h' => (int) tt_get($tx, 'h1.sells', 0),
                'buyers1h' => (int) tt_get($tx, 'h1.buyers', 0), 'sellers1h' => (int) tt_get($tx, 'h1.sellers', 0),
                'graduation' => $l ? $l['graduation'] : null, 'completed' => $l ? $l['completed'] : null, 'completedAt' => $l ? $l['completedAt'] : null,
                'curve' => isset(self::$curves[$dex]) ? self::$curves[$dex] : null,
                'onCoinGecko' => $l ? $l['cgId'] : null,
            );
            // Exit depth: the quote side of the pool (half its liquidity) against the market cap. A seller can drain
            // at most that side, so a pool cannot pay out more of the cap than this.
            $card['depthRatio'] = $card['mcapUsd'] > 0 && $card['liquidityUsd'] !== null ? min(1.0, $card['liquidityUsd'] / 2 / $card['mcapUsd']) : null;
            $out[] = $card;
        }
        if ($col === 'stretch') {
            $out = array_values(array_filter($out, function ($c) {
                return $c['curve'] && !$c['completed'] && $c['graduation'] !== null;
            }));
            usort($out, function ($x, $y) {
                return $y['graduation'] < $x['graduation'] ? -1 : 1;
            });
        } elseif ($col === 'migrated') {
            // Only tokens whose launchpad record says the curve finished: a plain new PumpSwap pool is not a migration.
            $out = array_values(array_filter($out, function ($c) {
                return $c['completed'];
            }));
            usort($out, function ($x, $y) {
                return (int) $y['completedAt'] < (int) $x['completedAt'] ? -1 : 1;
            });
        } else {
            usort($out, function ($x, $y) {
                return $y['created'] < $x['created'] ? -1 : 1;
            });
        }
        return array('column' => $col, 'cards' => array_slice($out, 0, 24), 'updated' => time());
    }

    private static function img($u)
    {
        return $u && strpos($u, 'missing') === false ? $u : null;
    }

    /** Launchpad record per mint from tokens/multi (30 addresses a call). */
    public static function launchpad($mints)
    {
        $specs = array();
        foreach (array_chunk($mints, 30) as $i => $chunk) {
            sort($chunk);
            $specs[$i] = array('/onchain/networks/solana/tokens/multi/' . implode(',', $chunk), array(), self::ttl(60));
        }
        $res = $specs ? CG::many($specs, 3) : array();
        $out = array();
        foreach ($res as $d) {
            foreach (($d && isset($d['data']) ? $d['data'] : array()) as $t) {
                $a = $t['attributes'];
                $l = isset($a['launchpad_details']) ? $a['launchpad_details'] : null;
                $out[$a['address']] = array(
                    'graduation' => $l && $l['graduation_percentage'] !== null ? (float) $l['graduation_percentage'] : null,
                    'completed' => $l ? !empty($l['completed']) : null,
                    'completedAt' => $l && $l['completed_at'] ? strtotime($l['completed_at']) : null,
                    'cgId' => isset($a['coingecko_coin_id']) ? $a['coingecko_coin_id'] : null,
                );
            }
        }
        return $out;
    }

    /** A quick, live round trip for one card: $100 and $500, buy then sell back on Jupiter. */
    public static function toll($mint)
    {
        $info = Rpc::mintInfo($mint);
        if (!$info) {
            return array('found' => false);
        }
        $rt = Token::batchRoundTrip(array('t' => array($mint, $info['decimals'])), array(100, 500), 30);
        $r = $rt['t'];
        return array('found' => true, 'mint' => $mint,
            'rt100' => $r[100]['rt'], 'rt500' => $r[500]['rt'],
            'noSell' => !empty($r[100]['noRoute']),
            'error' => $r[100]['rt'] === null ? ($r[100]['error'] ?: 'No route.') : null,
            'mintAuthority' => !empty($info['mintAuthority']), 'freezeAuthority' => !empty($info['freezeAuthority']),
            'quotedAt' => time());
    }

    /** The market's pulse: global cap and volume, fear and greed with 30 days of history, SOL, and Solana sectors. */
    public static function market()
    {
        return Cache::remember('pulse:market', 300, function () {
            $r = CG::many(array(
                'global' => array('/global', array(), 300),
                'fng' => array('/global/fear_and_greed_chart', array('days' => 30), 3600),
                'sol' => array('/coins/markets', array('vs_currency' => 'usd', 'ids' => 'solana', 'price_change_percentage' => '1h,24h,7d'), 120),
                'cats' => array('/coins/categories', array('order' => 'market_cap_desc'), 900),
            ), 4);
            $g = $r['global'] ? $r['global']['data'] : null;
            $sol = $r['sol'] && isset($r['sol'][0]) ? $r['sol'][0] : null;
            $hist = array();
            foreach (($r['fng'] && isset($r['fng']['fear_and_greed']) ? $r['fng']['fear_and_greed'] : array()) as $x) {
                $hist[] = array((int) ($x[0] / 1000), (int) $x[1], $x[2]);
            }
            $sectors = array();
            // Solana sectors on CoinGecko: the ecosystem, its memes and its launchpads.
            $want = array('solana-ecosystem', 'solana-meme-coins', 'pump-fun', 'letsbonk-fun-ecosystem', 'solana-launchpad', 'jupiter-dtf', 'meteora-ecosystem', 'raydium-ecosystem', 'solana-defi', 'solana-ai-agents');
            foreach (($r['cats'] ? $r['cats'] : array()) as $c) {
                if ((in_array($c['id'], $want, true) || stripos($c['name'], 'solana') !== false) && $c['market_cap'] > 1000000 && $c['market_cap_change_24h'] !== null) {
                    $sectors[] = array('id' => $c['id'], 'name' => $c['name'], 'mcapUsd' => $c['market_cap'], 'change24h' => $c['market_cap_change_24h'] / 100,
                        'volume24h' => $c['volume_24h'], 'top' => array_slice(isset($c['top_3_coins']) ? $c['top_3_coins'] : array(), 0, 3));
                }
            }
            usort($sectors, function ($a, $b) {
                return $b['mcapUsd'] < $a['mcapUsd'] ? -1 : 1;
            });
            return array(
                'totalMcapUsd' => $g ? $g['total_market_cap']['usd'] : null, 'mcapChange24h' => $g ? $g['market_cap_change_percentage_24h_usd'] / 100 : null,
                'volume24h' => $g ? $g['total_volume']['usd'] : null, 'btcDominance' => $g ? $g['market_cap_percentage']['btc'] / 100 : null,
                'fearGreed' => $g && isset($g['fear_and_greed_index']) ? $g['fear_and_greed_index'] : null, 'fearGreedHistory' => $hist,
                'sol' => $sol ? array('price' => $sol['current_price'], 'chg1h' => tt_frac(isset($sol['price_change_percentage_1h_in_currency']) ? $sol['price_change_percentage_1h_in_currency'] : null),
                    'chg24h' => tt_frac($sol['price_change_percentage_24h']), 'chg7d' => tt_frac(isset($sol['price_change_percentage_7d_in_currency']) ? $sol['price_change_percentage_7d_in_currency'] : null),
                    'volume24h' => $sol['total_volume'], 'image' => $sol['image']) : null,
                'sectors' => array_slice($sectors, 0, 8), 'updated' => time(),
            );
        });
    }
}
