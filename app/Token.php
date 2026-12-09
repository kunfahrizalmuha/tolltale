<?php
// Token trade check: market facts, pools, risk flags, live round-trip tolls, volatility and bot activity.

class Token
{
    public static $sizes = array(100, 500, 1000, 5000, 10000, 25000, 50000);

    public static function overview($mint)
    {
        return Cache::remember('tok:ov:' . $mint, 120, function () use ($mint) {
            $r = CG::many(array(
                'tok' => array('/onchain/networks/solana/tokens/' . $mint, array('include' => 'top_pools'), 120),
                'info' => array('/onchain/networks/solana/tokens/' . $mint . '/info', array(), 1800),
                'pools' => array('/onchain/networks/solana/tokens/' . $mint . '/pools', array('include' => 'base_token,quote_token,dex', 'page' => 1), 180),
            ));
            if (empty($r['tok']['data'])) {
                if (isset(CG::$errors['tok'])) {
                    // A failed call (not a 404) must not be cached as "this token does not exist".
                    throw new UpstreamError('CoinGecko did not answer for this token. Try again in a moment.');
                }
                return array('found' => false);
            }
            // Without the pools answer every token would look illiquid; fail loudly instead of caching that.
            if (!isset($r['pools']) || !is_array($r['pools']) || !isset($r['pools']['data'])) {
                throw new UpstreamError('CoinGecko did not return the pools for this token. Try again in a moment.');
            }
            $mintInfo = null;
            try {
                $mintInfo = Rpc::mintInfo($mint);
            } catch (Exception $e) {
                $mintInfo = null;
            }
            return Token::build($mint, $r['tok'], isset($r['info']) ? $r['info'] : null, isset($r['pools']) ? $r['pools'] : null, $mintInfo);
        });
    }

    public static function build($mint, $tok, $info, $poolsResp, $mintInfo)
    {
        $a = $tok['data']['attributes'];
        $ia = $info && isset($info['data']['attributes']) ? $info['data']['attributes'] : array();
        $price = tt_num($a['price_usd']);
        if ($mint === MINT_SOL) {
            // See Swap::solUsd: the on-chain SOL price can follow fake pools; the aggregated price cannot.
            $agg = Swap::solUsd();
            $price = $agg ? $agg : $price;
        }
        $token = array(
            'address' => $mint,
            'name' => $a['name'],
            'symbol' => $a['symbol'],
            'decimals' => (int) $a['decimals'],
            'image' => self::img(isset($ia['image']['small']) ? $ia['image']['small'] : (isset($a['image_url']) ? $a['image_url'] : null)),
            'priceUsd' => $price,
            'fdvUsd' => tt_num($a['fdv_usd']),
            'mcapUsd' => tt_num(isset($a['market_cap_usd']) ? $a['market_cap_usd'] : null),
            'volume24h' => tt_num(tt_get($a, 'volume_usd.h24')),
            'reserveUsd' => tt_num(isset($a['total_reserve_in_usd']) ? $a['total_reserve_in_usd'] : null),
            'coingeckoId' => isset($a['coingecko_coin_id']) ? $a['coingecko_coin_id'] : null,
            'lastTrade' => isset($a['last_trade_timestamp']) ? (int) $a['last_trade_timestamp'] : null,
            'launchpad' => isset($a['launchpad_details']) ? $a['launchpad_details'] : null,
            'gtScore' => isset($ia['gt_score']) ? round((float) $ia['gt_score'], 1) : null,
            'categories' => isset($ia['categories']) ? array_slice($ia['categories'], 0, 4) : array(),
            'twitter' => isset($ia['twitter_handle']) ? $ia['twitter_handle'] : null,
            'website' => !empty($ia['websites']) ? $ia['websites'][0] : null,
        );

        // Pools with names for base, quote and DEX.
        $names = array();
        $dexNames = array();
        if ($poolsResp && isset($poolsResp['included'])) {
            foreach ($poolsResp['included'] as $inc) {
                if ($inc['type'] === 'token') {
                    $names[$inc['id']] = $inc['attributes']['symbol'];
                } elseif ($inc['type'] === 'dex') {
                    $dexNames[$inc['id']] = $inc['attributes']['name'];
                }
            }
        }
        $pools = array();
        $credible = 0.0;
        $oldest = null;
        $list = $poolsResp && isset($poolsResp['data']) ? $poolsResp['data'] : array();
        foreach ($list as $p) {
            $pa = $p['attributes'];
            $baseId = tt_get($p, 'relationships.base_token.data.id', '');
            $quoteId = tt_get($p, 'relationships.quote_token.data.id', '');
            $dexId = tt_get($p, 'relationships.dex.data.id', '');
            $reserve = (float) tt_num($pa['reserve_in_usd']);
            $vol = (float) tt_num(tt_get($pa, 'volume_usd.h24'));
            $isBase = $baseId === 'solana_' . $mint;
            $poolPrice = tt_num($isBase ? $pa['base_token_price_usd'] : $pa['quote_token_price_usd']);
            $warn = null;
            if ($reserve > 1000000 && $vol < $reserve / 500) {
                $warn = 'Reported liquidity is far above its trading. Treat it as unverified.';
            } elseif ($price && $poolPrice && abs($poolPrice / $price - 1) > 0.2 && $reserve < 50000) {
                $warn = 'Prices this token far from the rest of the market.';
            }
            if (!$warn) {
                $credible += $reserve;
            }
            $created = !empty($pa['pool_created_at']) ? strtotime($pa['pool_created_at']) : null;
            if ($created && ($oldest === null || $created < $oldest)) {
                $oldest = $created;
            }
            $tx = tt_get($pa, 'transactions.h24', array());
            $pools[] = array(
                'address' => $pa['address'],
                'name' => $pa['name'],
                'dex' => isset($dexNames[$dexId]) ? $dexNames[$dexId] : $dexId,
                'dexId' => $dexId,
                'base' => isset($names[$baseId]) ? $names[$baseId] : null,
                'quote' => isset($names[$quoteId]) ? $names[$quoteId] : null,
                'reserveUsd' => $reserve,
                'volume24h' => $vol,
                'trades24h' => (int) tt_get($tx, 'buys', 0) + (int) tt_get($tx, 'sells', 0),
                'traders24h' => (int) tt_get($tx, 'buyers', 0) + (int) tt_get($tx, 'sellers', 0),
                'change24h' => tt_num(tt_get($pa, 'price_change_percentage.h24')),
                'createdAt' => $created,
                'lockedPct' => tt_num(isset($pa['locked_liquidity_percentage']) ? $pa['locked_liquidity_percentage'] : null),
                'feePct' => tt_num(isset($pa['pool_fee_percentage']) ? $pa['pool_fee_percentage'] : null),
                'priceUsd' => $poolPrice,
                'warn' => $warn,
                'lp' => $warn ? null : self::lpMetrics($pa, $dexId, $reserve, $vol),
            );
        }
        // The main pool carries the chart, volatility, backtests and the live tape, so it must have history: the
        // busiest credible pool at least 7 days old with $10k of liquidity. A pool launched yesterday can out-trade
        // SOL/USDC for a day and would leave SOL with one candle.
        $top = null;
        $weekAgo = time() - 7 * 86400;
        foreach ($pools as $p) {
            if (!$p['warn'] && $p['volume24h'] > 0 && $p['reserveUsd'] >= 10000 && $p['createdAt'] && $p['createdAt'] <= $weekAgo
                && ($top === null || $p['volume24h'] > $top['volume24h'])) {
                $top = $p;
            }
        }
        if (!$top) {
            foreach ($pools as $p) {
                if (!$p['warn'] && $p['volume24h'] > 0) {
                    $top = $p;
                    break;
                }
            }
        }
        if (!$top && $pools) {
            $top = $pools[0];
        }

        $holders = isset($ia['holders']) ? $ia['holders'] : null;
        $ov = array(
            'found' => true,
            'token' => $token,
            'pools' => $pools,
            'credibleLiquidityUsd' => round($credible, 2),
            'firstPoolAt' => $oldest,
            'topPool' => $top ? $top['address'] : null,
            'topPoolName' => $top ? $top['name'] . ' on ' . $top['dex'] : null,
            'holders' => $holders ? array(
                'count' => isset($holders['count']) ? (int) $holders['count'] : null,
                'top10' => tt_num(tt_get($holders, 'distribution_percentage.top_10')),
                'top11to20' => tt_num(tt_get($holders, 'distribution_percentage.11_20')),
                'top21to40' => tt_num(tt_get($holders, 'distribution_percentage.21_40')),
                'rest' => tt_num(tt_get($holders, 'distribution_percentage.rest')),
            ) : null,
            'mint' => $mintInfo,
            'updated' => time(),
        );
        $ov['flags'] = self::flags($ov, $ia, $mintInfo);
        $imp = self::impostors($mint, $token['symbol'], (float) $token['volume24h']);
        if ($imp) {
            $ov['impostors'] = $imp;
            array_unshift($ov['flags'], $imp['flag']);
            $rank = array('fail' => 0, 'watch' => 1, 'info' => 2, 'pass' => 3);
            usort($ov['flags'], function ($a, $b) use ($rank) {
                return $rank[$a['level']] - $rank[$b['level']];
            });
        }
        return $ov;
    }

    private static function img($u)
    {
        if (!$u || strpos($u, 'missing') !== false) {
            return null;
        }
        return $u;
    }

    /** Plain-language risk flags. Levels: pass, watch, fail, info. */
    public static function flags($ov, $ia, $mi)
    {
        $f = array();
        $t = $ov['token'];
        $listed = !empty($t['coingeckoId']);
        $stables = tt_stable_mints();
        $stable = isset($stables[$t['address']]);

        if ($mi && !empty($mi['isMint'])) {
            if ($mi['mintAuthority'] === null) {
                $f[] = array('pass', 'Supply is fixed', 'No one can mint more of this token.');
            } else {
                $f[] = array($stable || $listed ? 'watch' : 'fail', 'Issuer can mint more', 'A mint authority exists, so new tokens can be created and sold into the pool.');
            }
            if ($mi['freezeAuthority'] === null) {
                $f[] = array('pass', 'No freeze switch', 'No one can freeze the tokens in your wallet.');
            } else {
                $f[] = array($stable || $listed ? 'watch' : 'fail', 'Issuer can freeze wallets', 'A freeze authority exists. A frozen wallet cannot sell.');
            }
            $ext = $mi['ext'];
            if (isset($ext['permanentDelegate'])) {
                $f[] = array('fail', 'Issuer can move your tokens', 'This Token-2022 mint has a permanent delegate that can transfer or burn tokens from any wallet.');
            }
            if (isset($ext['transferFee']) && $ext['transferFee']['bps'] > 0) {
                $bps = $ext['transferFee']['bps'];
                $f[] = array($bps > 500 ? 'fail' : 'watch', 'Transfer tax ' . rtrim(rtrim(number_format($bps / 100, 2), '0'), '.') . '%', 'Every transfer, including your sell, pays this fee to the issuer. It is on top of the toll below.');
            }
            if (isset($ext['transferHook']) && $ext['transferHook']['programId']) {
                $f[] = array('watch', 'Transfer hook program', 'A program runs on every transfer and can block sells.');
            }
            if (isset($ext['pausable'])) {
                $f[] = array($ext['pausable']['paused'] ? 'fail' : 'watch', $ext['pausable']['paused'] ? 'Transfers are paused' : 'Issuer can pause transfers', 'The issuer can stop all transfers of this token, including sells.');
            }
            if (isset($ext['defaultAccountState']) && $ext['defaultAccountState']['state'] === 'frozen') {
                $f[] = array('fail', 'New wallets start frozen', 'Token accounts are frozen by default until the issuer thaws them.');
            }
        }

        $hon = isset($ia['is_honeypot']) ? $ia['is_honeypot'] : null;
        if ($hon === 'yes' || $hon === true) {
            $f[] = array('fail', 'Flagged as a honeypot', 'GeckoTerminal flags this token as one you can buy but not sell.');
        }

        $liq = $ov['credibleLiquidityUsd'];
        if ($liq < 10000) {
            $f[] = array('fail', 'Thin liquidity', 'Under $10,000 in verified pools. Even small sells move the price a lot.');
        } elseif ($liq < 100000) {
            $f[] = array('watch', 'Modest liquidity', 'Under $100,000 in verified pools. Check the exit sizes below before you size up.');
        } else {
            $f[] = array('pass', 'Liquidity is deep enough to measure', 'Verified pools hold more than $100,000.');
        }
        $suspect = 0;
        foreach ($ov['pools'] as $p) {
            if ($p['warn']) {
                $suspect++;
            }
        }
        if ($suspect) {
            $f[] = array('watch', $suspect . ' pool' . ($suspect > 1 ? 's' : '') . ' with doubtful numbers', 'Left out of the liquidity total. Reported liquidity there does not match its trading.');
        }

        $h = $ov['holders'];
        if ($h && $h['top10'] !== null) {
            $top10 = $h['top10'];
            if ($top10 > 50) {
                $f[] = array('fail', 'Top 10 wallets hold ' . round($top10) . '%', 'A few holders can crash the price by selling. Pools and exchanges may be among them.');
            } elseif ($top10 > 30) {
                $f[] = array('watch', 'Top 10 wallets hold ' . round($top10) . '%', 'Supply is concentrated. Pools and exchanges may be among them.');
            } else {
                $f[] = array('pass', 'Top 10 wallets hold ' . round($top10) . '%', 'Supply is spread across many holders.');
            }
        }
        $dev = tt_num(isset($ia['developer_holding_percentage']) ? $ia['developer_holding_percentage'] : null);
        if ($dev !== null && $dev > 10) {
            $f[] = array($dev > 25 ? 'fail' : 'watch', 'Creator wallet holds ' . round($dev, 1) . '%', 'The wallet that launched the token still holds a large share.');
        }
        // Supply overhang: value that exists on paper but is not circulating yet.
        if (!empty($t['fdvUsd']) && !empty($t['mcapUsd']) && $t['fdvUsd'] > $t['mcapUsd'] * 1.5) {
            $locked = 1 - $t['mcapUsd'] / $t['fdvUsd'];
            $f[] = array($locked > 0.5 ? 'fail' : 'watch', round($locked * 100) . '% of supply not circulating', 'Fully diluted value is ' . round($t['fdvUsd'] / $t['mcapUsd'], 1) . 'x the market cap. Unlocks and emissions can add sellers you cannot see in today\'s pools.');
        }
        if ($ov['firstPoolAt'] && time() - $ov['firstPoolAt'] < 86400) {
            $f[] = array('watch', 'Less than a day old', 'The first pool opened ' . round((time() - $ov['firstPoolAt']) / 3600, 1) . ' hours ago. Most new tokens stop trading within days.');
        }
        if ($t['gtScore'] !== null && $t['gtScore'] < 40) {
            $f[] = array('watch', 'Low GT Score (' . $t['gtScore'] . ')', 'GeckoTerminal scores this token low on pool, holder and info quality.');
        }
        if ($t['lastTrade'] && time() - $t['lastTrade'] > 86400) {
            $f[] = array('fail', 'No trade in over a day', 'The last trade was ' . round((time() - $t['lastTrade']) / 86400, 1) . ' days ago.');
        }

        $out = array();
        foreach ($f as $x) {
            $out[] = array('level' => $x[0], 'title' => $x[1], 'detail' => $x[2]);
        }
        $rank = array('fail' => 0, 'watch' => 1, 'info' => 2, 'pass' => 3);
        usort($out, function ($a, $b) use ($rank) {
            return $rank[$a['level']] - $rank[$b['level']];
        });
        return $out;
    }

    /** Live round-trip tolls from Jupiter at fixed sizes, plus exit capacity. */
    public static function tolls($mint)
    {
        $ov = self::overview($mint);
        if (empty($ov['found'])) {
            return array('found' => false);
        }
        if ($mint === MINT_USDC) {
            return array('found' => true, 'na' => 'USDC is the currency every toll is measured in.');
        }
        $dec = $ov['token']['decimals'];
        $px = $ov['token']['priceUsd'];
        return Cache::remember('tok:tolls:' . $mint, 45, function () use ($mint, $dec, $px) {
            return Token::computeTolls($mint, $dec, $px, Token::$sizes, true);
        });
    }

    public static function computeTolls($mint, $dec, $px, $sizes, $withExit)
    {
        $specs = array();
        foreach ($sizes as $usd) {
            $specs['b' . $usd] = array(MINT_USDC, $mint, $usd * 1000000);
        }
        $buys = Jup::quotes($specs);
        $sspecs = array();
        foreach ($sizes as $usd) {
            $b = $buys['b' . $usd];
            if ($b['ok']) {
                $sspecs['s' . $usd] = array($mint, MINT_USDC, $b['q']['outAmount']);
            }
        }
        $sells = $sspecs ? Jup::quotes($sspecs) : array();
        if (Jup::rateLimitedShare(array_merge(array_values($buys), array_values($sells))) > 0.25) {
            // Do not cache a half-empty answer; the cache layer falls back to the last good one.
            throw new UpstreamError('Jupiter is rate limiting right now. Try again in a minute.');
        }
        $rows = array();
        $points = array();
        $scale = pow(10, $dec);
        foreach ($sizes as $usd) {
            $b = $buys['b' . $usd];
            $row = array('usd' => $usd, 'ok' => false);
            if (!$b['ok']) {
                $row['error'] = $b['error'];
                $rows[] = $row;
                continue;
            }
            $tokens = (float) $b['q']['outAmount'] / $scale;
            $row['tokens'] = $tokens;
            $row['buyRoute'] = Jup::routeLabel($b['q']);
            $row['buyImpact'] = tt_num($b['q']['priceImpactPct']);
            $row['buyPremium'] = ($px && $tokens > 0) ? ($usd / $tokens) / $px - 1 : null;
            $s = isset($sells['s' . $usd]) ? $sells['s' . $usd] : null;
            if (!$s || !$s['ok']) {
                $row['error'] = $s ? $s['error'] : 'No sell quote.';
                // Only Jupiter's own "no route" answer means the token cannot be sold; anything else is unmeasured.
                $row['noSell'] = Jup::noRoute($s);
                $row['unquoted'] = !$row['noSell'];
                $rows[] = $row;
                continue;
            }
            $back = (float) $s['q']['outAmount'] / 1000000;
            $row['ok'] = true;
            $row['backUsd'] = $back;
            $row['tollUsd'] = $usd - $back;
            $row['roundTrip'] = 1 - $back / $usd;
            $row['breakeven'] = $back > 0 ? $usd / $back - 1 : null;
            $row['sellRoute'] = Jup::routeLabel($s['q']);
            $row['sellImpact'] = tt_num($s['q']['priceImpactPct']);
            $rows[] = $row;
        }

        // Reference price for exit losses: the midpoint of the smallest full round trip, quoted in the
        // same second. Buy and sell fees cancel in the midpoint, and it cannot lag the market the way a
        // cached price can. The CoinGecko price stays in the table as "buy vs CoinGecko".
        $ref = null;
        foreach ($rows as $r) {
            if ($r['ok'] && $r['tokens'] > 0) {
                $ref = (($r['usd'] / $r['tokens']) + ($r['backUsd'] / $r['tokens'])) / 2;
                break;
            }
        }
        if ($ref === null) {
            $ref = $px;
        }
        foreach ($rows as &$r) {
            if ($r['ok'] && $ref) {
                $value = $r['tokens'] * $ref;
                $r['sellLoss'] = 1 - $r['backUsd'] / $value;
                $points[] = array($value, $r['sellLoss']);
            }
        }
        unset($r);

        // The time of the oldest quote used, not of this answer: a quote can come from a 40 second cache.
        $res = array('found' => true, 'rows' => $rows, 'priceUsd' => $px, 'refPrice' => $ref, 'quotedAt' => Jup::oldest(array_merge(array_values($buys), array_values($sells))));
        // Decided before any early return, so a token with no CoinGecko price is still caught.
        $okBuys = 0;
        $noSell = 0;
        foreach ($rows as $r) {
            if (isset($r['tokens'])) {
                $okBuys++;
                if (!empty($r['noSell'])) {
                    $noSell++;
                }
            }
        }
        $res['cannotSell'] = $okBuys > 0 && $noSell === $okBuys;
        if ($px && $ref) {
            $res['cgLag'] = $px / $ref - 1;
        }
        if (!$withExit || !$ref) {
            return $res;
        }
        $px = $ref;
        // Extend the exit curve for deep tokens: sell amounts worth $100k, $250k, $1M at market price.
        $lastLoss = $points ? $points[count($points) - 1][1] : null;
        if ($lastLoss !== null && $lastLoss < 0.10) {
            $ex = array();
            $extra = $lastLoss < 0.03 ? array(100000, 250000, 1000000) : array(100000, 250000);
            foreach ($extra as $usd) {
                $ex['x' . $usd] = array($mint, MINT_USDC, ($usd / $px) * $scale);
            }
            $more = Jup::quotes($ex);
            foreach ($extra as $usd) {
                $q = $more['x' . $usd];
                if ($q['ok']) {
                    $back = (float) $q['q']['outAmount'] / 1000000;
                    $points[] = array((float) $usd, 1 - $back / $usd);
                }
            }
        }
        usort($points, function ($a, $b) {
            return $a[0] < $b[0] ? -1 : ($a[0] > $b[0] ? 1 : 0);
        });
        $res['exitPoints'] = $points;
        $res['exit'] = array(
            'p1' => self::capacity($points, 0.01),
            'p3' => self::capacity($points, 0.03),
            'p10' => self::capacity($points, 0.10),
        );
        return $res;
    }

    /**
     * Round trips for many tokens at once: all buys in one parallel batch, then all sells.
     * $items: key => array(mint, decimals). Returns key => array(usd => roundTrip fraction or null).
     */
    /** Time of the oldest quote in the last batchRoundTrip call. */
    public static $lastBatchAt = null;

    public static function batchRoundTrip($items, $sizes, $ttl = 40)
    {
        $buySpecs = array();
        foreach ($items as $k => $it) {
            foreach ($sizes as $usd) {
                $buySpecs[$k . '|' . $usd] = array(MINT_USDC, $it[0], $usd * 1000000, 100);
            }
        }
        $buys = Jup::quotes($buySpecs, $ttl);
        $sellSpecs = array();
        foreach ($buys as $bk => $b) {
            if ($b['ok']) {
                list($k) = explode('|', $bk);
                $sellSpecs[$bk] = array($items[$k][0], MINT_USDC, $b['q']['outAmount'], 100);
            }
        }
        $sells = $sellSpecs ? Jup::quotes($sellSpecs, $ttl) : array();
        if (Jup::rateLimitedShare(array_merge(array_values($buys), array_values($sells))) > 0.25) {
            throw new UpstreamError('Jupiter is rate limiting right now. Try again in a minute.');
        }
        $out = array();
        self::$lastBatchAt = Jup::oldest(array_merge(array_values($buys), array_values($sells)));
        foreach ($items as $k => $it) {
            $out[$k] = array();
            $scale = pow(10, (int) $it[1]);
            foreach ($sizes as $usd) {
                $bk = $k . '|' . $usd;
                $b = $buys[$bk];
                $s = isset($sells[$bk]) ? $sells[$bk] : null;
                $r = array('rt' => null, 'buyPx' => null, 'sellPx' => null, 'error' => null, 'noRoute' => false);
                if ($b['ok']) {
                    $tokens = (float) $b['q']['outAmount'] / $scale;
                    $r['buyPx'] = $tokens > 0 ? $usd / $tokens : null;
                    if ($s && $s['ok']) {
                        $back = (float) $s['q']['outAmount'] / 1000000;
                        $r['rt'] = 1 - $back / $usd;
                        $r['sellPx'] = $tokens > 0 ? $back / $tokens : null;
                    } else {
                        $r['error'] = $s ? $s['error'] : 'No sell quote.';
                        $r['noRoute'] = Jup::noRoute($s);
                    }
                } else {
                    $r['error'] = $b['error'];
                }
                $out[$k][$usd] = $r;
            }
        }
        return $out;
    }

    /**
     * LP check for one pool: fee yield at today's volume, and the price move that 30 days of fees cover
     * for a full-range position (impermanent loss = 1 - sech(k / 2) for a log move k).
     */
    public static function lpMetrics($pa, $dexId, $reserve, $vol)
    {
        $fee = tt_num(isset($pa['pool_fee_percentage']) ? $pa['pool_fee_percentage'] : null);
        $src = 'pool data';
        if ($fee === null && preg_match('/\s(\d+(?:\.\d+)?)%$/', (string) $pa['name'], $m)) {
            $fee = (float) $m[1];
            $src = 'pool name';
        }
        $cut = 0.0;
        // Same source as the LP planner: the Orca and Raydium APIs publish each pool's fee (and Orca its protocol cut).
        if ($fee === null && ($dexId === 'orca' || strpos($dexId, 'raydium') === 0) && $reserve > 10000) {
            list($f, $s, $c) = Lab::feeTier(array('address' => $pa['address'], 'dexId' => $dexId, 'name' => $pa['name'], 'feePct' => null));
            if ($f !== null) {
                $fee = $f * 100;
                $src = $s;
                $cut = (float) $c;
            }
        }
        if ($fee === null && $dexId === 'raydium') {
            $fee = 0.25;
            $src = 'Raydium AMM standard';
        }
        if ($fee === null || $reserve <= 0) {
            return array('feePct' => null);
        }
        // What liquidity providers keep: the protocol's cut is taken out first.
        $apr = $vol * ($fee / 100) * (1 - $cut) * 365 / $reserve;
        $f30 = $apr * 30 / 365;
        $up = null;
        $down = null;
        if ($f30 > 0 && $f30 < 0.99) {
            $k = 2 * acosh(1 / (1 - $f30));
            $up = exp($k) - 1;
            $down = 1 - exp(-$k);
        }
        return array('feePct' => $fee, 'feeSource' => $src, 'feeApr' => $apr, 'fees30d' => $f30, 'coverUp' => $up, 'coverDown' => $down);
    }

    /** Other tokens using the same ticker. A busier one means this may be a copycat. */
    public static function impostors($mint, $symbol, $myVol)
    {
        $norm = strtolower(ltrim((string) $symbol, '$'));
        if (strlen($norm) < 2) {
            return null;
        }
        try {
            $r = Search::query($norm);
        } catch (Exception $e) {
            return null;
        }
        $same = array();
        foreach ($r['results'] as $t) {
            if ($t['mint'] !== $mint && strtolower(ltrim($t['symbol'], '$')) === $norm) {
                $same[] = $t;
            }
        }
        if (!$same) {
            return null;
        }
        usort($same, function ($a, $b) {
            return $b['volume24h'] < $a['volume24h'] ? -1 : 1;
        });
        $top = $same[0];
        $sym = strtoupper($norm);
        if ($top['volume24h'] > max(5 * $myVol, 10000)) {
            $flag = array('level' => 'fail', 'title' => 'Maybe not the real ' . $sym,
                'detail' => 'Another token with the ticker ' . $sym . ' trades $' . number_format($top['volume24h']) . ' a day against $' . number_format($myVol) . ' for this one (mint ' . substr($top['mint'], 0, 4) . '...' . substr($top['mint'], -4) . '). Check the mint before you buy.');
        } else {
            $flag = array('level' => 'watch', 'title' => count($same) . ' other token' . (count($same) > 1 ? 's use' : ' uses') . ' the ticker ' . $sym,
                'detail' => 'This one is the busiest. Copycats reuse tickers to catch fast buyers; always check the mint.');
        }
        return array('count' => count($same), 'busiest' => $top, 'flag' => $flag);
    }

    /** Entry planner: the mirror of unwind for buying a large position in tranches. */
    public static function entry($mint, $usd, $maxCost, $participation)
    {
        $usd = max(100.0, min(50000000.0, (float) $usd));
        $maxCost = max(0.001, min(0.2, (float) $maxCost));
        $participation = max(0.01, min(0.5, (float) $participation));
        $ov = self::overview($mint);
        $t = self::tolls($mint);
        if (empty($ov['found']) || empty($t['refPrice'])) {
            return array('found' => !empty($ov['found']), 'side' => 'buy', 'error' => 'No live quotes for this token yet.');
        }
        $ref = $t['refPrice'];
        $points = array();
        foreach ($t['rows'] as $r) {
            if (!empty($r['tokens'])) {
                $points[] = array((float) $r['usd'], ($r['usd'] / $r['tokens']) / $ref - 1);
            }
        }
        $all = self::lossAt($points, $usd);
        $src = 'curve';
        if ($all === null) {
            $q = Jup::quote(MINT_USDC, $mint, $usd * 1000000, 100, 30);
            $all = $q['ok'] ? ($usd / ((float) $q['q']['outAmount'] / pow(10, $ov['token']['decimals']))) / $ref - 1 : 1.0;
            $src = $q['ok'] ? 'quote' : 'no route';
        }
        $cap = self::capacity($points, $maxCost);
        $base = array('found' => true, 'side' => 'buy', 'usd' => $usd, 'maxLoss' => $maxCost, 'participation' => $participation, 'refPrice' => $ref,
            'allAtOnce' => array('lossPct' => $all, 'lossUsd' => $all * $usd, 'source' => $src));
        if (!$cap || $cap['bound'] === 'below') {
            return $base + array('error' => 'Even a $100 buy costs more than ' . round($maxCost * 100, 2) . '% over the market. Raise the limit.');
        }
        $n = (int) ceil($usd / min($cap['usd'], $usd));
        $tranche = $usd / $n;
        $cost = self::lossAt($points, $tranche);
        if ($cost === null) {
            $cost = $all;
        }
        $vol = (float) $ov['token']['volume24h'];
        $daily = $vol > 0 ? $vol / 2 * $participation : 0.0;
        $perDay = ($daily > 0 && $tranche > 0) ? max(1, (int) floor($daily / $tranche)) : null;
        return $base + array(
            'split' => array('tranches' => $n, 'trancheUsd' => $tranche, 'lossPct' => $cost, 'lossUsd' => $cost * $usd, 'savedUsd' => ($all - $cost) * $usd),
            'pace' => array('volume24h' => $vol, 'dailySellUsd' => $daily, 'days' => $daily > 0 ? $usd / $daily : null, 'tranchesPerDay' => $perDay, 'hoursBetween' => $perDay ? 24 / $perDay : null),
            'quotedAt' => $t['quotedAt'],
        );
    }

    /** Loss at a sale size by log-linear interpolation on the exit curve; null beyond the curve. */
    public static function lossAt($points, $usd)
    {
        if (!$points || $usd > $points[count($points) - 1][0] * 1.0001) {
            return null;
        }
        if ($usd <= $points[0][0]) {
            return $points[0][1];
        }
        for ($i = 1; $i < count($points); $i++) {
            if ($usd <= $points[$i][0]) {
                list($v1, $l1) = $points[$i - 1];
                list($v2, $l2) = $points[$i];
                $f = (log($usd) - log($v1)) / (log($v2) - log($v1));
                return $l1 + $f * ($l2 - $l1);
            }
        }
        return $points[count($points) - 1][1];
    }

    /**
     * Unwind planner for treasuries and large holders: how to sell $usd without paying more than
     * $maxLoss per tranche, at a pace of $participation of the token's daily volume.
     */
    public static function unwind($mint, $usd, $maxLoss, $participation, $side = 'sell')
    {
        if ($side === 'buy') {
            return self::entry($mint, $usd, $maxLoss, $participation);
        }
        $usd = max(100.0, min(50000000.0, (float) $usd));
        $maxLoss = max(0.001, min(0.2, (float) $maxLoss));
        $participation = max(0.01, min(0.5, (float) $participation));
        $ov = self::overview($mint);
        if (empty($ov['found'])) {
            return array('found' => false);
        }
        $t = self::tolls($mint);
        if (empty($t['exitPoints']) || empty($t['refPrice'])) {
            return array('found' => true, 'error' => !empty($t['cannotSell']) ? 'Jupiter found no way to sell this token.' : 'No exit curve for this token yet.');
        }
        $points = $t['exitPoints'];
        $ref = $t['refPrice'];
        $dec = $ov['token']['decimals'];

        // Selling everything at once: from the curve, or one more live quote past its end.
        $allLoss = self::lossAt($points, $usd);
        $allSource = 'curve';
        if ($allLoss === null) {
            $q = Jup::quote($mint, MINT_USDC, ($usd / $ref) * pow(10, $dec), 100, 30);
            $allLoss = $q['ok'] ? 1 - ((float) $q['q']['outAmount'] / 1000000) / $usd : 1.0;
            $allSource = $q['ok'] ? 'quote' : 'no route';
        }

        // Tranche size: the largest sale that stays at or under the loss limit.
        $cap = self::capacity($points, $maxLoss);
        if (!$cap || $cap['bound'] === 'below') {
            return array(
                'found' => true, 'usd' => $usd, 'maxLoss' => $maxLoss, 'allAtOnce' => array('lossPct' => $allLoss, 'lossUsd' => $allLoss * $usd, 'source' => $allSource),
                'error' => 'Even a $100 sale loses more than ' . round($maxLoss * 100, 2) . '%. Raise the limit or expect to pay the toll.',
            );
        }
        $trancheMax = min($cap['usd'], $usd);
        $n = (int) ceil($usd / $trancheMax);
        $tranche = $usd / $n;
        $trancheLoss = self::lossAt($points, $tranche);
        if ($trancheLoss === null) {
            $trancheLoss = $allLoss;
        }
        // Pace: sell at most $participation of the day's volume, counting half the volume as buyers.
        $vol = (float) $ov['token']['volume24h'];
        $dailySell = $vol > 0 ? $vol / 2 * $participation : 0.0;
        $days = $dailySell > 0 ? $usd / $dailySell : null;
        $perDay = ($dailySell > 0 && $tranche > 0) ? max(1, (int) floor($dailySell / $tranche)) : null;
        $splitLossUsd = $trancheLoss * $usd;
        return array(
            'found' => true,
            'usd' => $usd,
            'maxLoss' => $maxLoss,
            'participation' => $participation,
            'refPrice' => $ref,
            'tokens' => $usd / $ref,
            'allAtOnce' => array('lossPct' => $allLoss, 'lossUsd' => $allLoss * $usd, 'source' => $allSource),
            'split' => array(
                'tranches' => $n,
                'trancheUsd' => $tranche,
                'lossPct' => $trancheLoss,
                'lossUsd' => $splitLossUsd,
                'savedUsd' => $allLoss * $usd - $splitLossUsd,
            ),
            'pace' => array(
                'volume24h' => $vol,
                'dailySellUsd' => $dailySell,
                'days' => $days,
                'tranchesPerDay' => $perDay,
                'hoursBetween' => $perDay ? 24 / $perDay : null,
            ),
            'quotedAt' => $t['quotedAt'],
        );
    }

    /** Largest sale (USD at market price) whose loss stays at or under $limit. Log-linear interpolation. */
    public static function capacity($points, $limit)
    {
        if (!$points) {
            return null;
        }
        if ($points[0][1] > $limit) {
            return array('usd' => $points[0][0], 'bound' => 'below');
        }
        for ($i = 1; $i < count($points); $i++) {
            list($v1, $l1) = $points[$i - 1];
            list($v2, $l2) = $points[$i];
            if ($l2 > $limit) {
                if ($l2 <= $l1) {
                    return array('usd' => $v1, 'bound' => 'within');
                }
                $f = ($limit - $l1) / ($l2 - $l1);
                $usd = exp(log($v1) + $f * (log($v2) - log($v1)));
                return array('usd' => round($usd, 2), 'bound' => 'within');
            }
        }
        return array('usd' => $points[count($points) - 1][0], 'bound' => 'above');
    }

    /** Hourly candles from the top pool, volatility and drawdown. */
    public static function chart($mint)
    {
        $ov = self::overview($mint);
        if (empty($ov['found']) || !$ov['topPool']) {
            return array('found' => false);
        }
        $pool = $ov['topPool'];
        return Cache::remember('tok:chart:' . $mint, 600, function () use ($mint, $pool, $ov) {
            $d = CG::get('/onchain/networks/solana/pools/' . $pool . '/ohlcv/hour', array(
                'aggregate' => 1, 'limit' => 720, 'currency' => 'usd', 'token' => $mint, 'include_empty_intervals' => 'true',
            ), 600);
            $list = $d ? tt_get($d, 'data.attributes.ohlcv_list', array()) : array();
            $c = array();
            foreach ($list as $k) {
                $c[] = array((int) $k[0], (float) $k[1], (float) $k[2], (float) $k[3], (float) $k[4], (float) $k[5]);
            }
            usort($c, function ($a, $b) {
                return $a[0] - $b[0];
            });
            return Token::volStats($c, $ov['topPoolName']);
        });
    }

    public static function aggregate($c, $hours)
    {
        $out = array();
        $cur = null;
        foreach ($c as $k) {
            $b = intdiv($k[0], $hours * 3600) * $hours * 3600;
            if ($cur === null || $cur[0] !== $b) {
                if ($cur !== null) {
                    $out[] = $cur;
                }
                $cur = array($b, $k[1], $k[2], $k[3], $k[4], $k[5]);
            } else {
                $cur[2] = max($cur[2], $k[2]);
                $cur[3] = min($cur[3], $k[3]);
                $cur[4] = $k[4];
                $cur[5] += $k[5];
            }
        }
        if ($cur !== null) {
            $out[] = $cur;
        }
        return $out;
    }

    /** Wilder ATR(14) as a share of the last close. */
    public static function atrPct($c, $n = 14)
    {
        if (count($c) < $n + 1) {
            return null;
        }
        $trs = array();
        for ($i = 1; $i < count($c); $i++) {
            $pc = $c[$i - 1][4];
            $trs[] = max($c[$i][2] - $c[$i][3], abs($c[$i][2] - $pc), abs($c[$i][3] - $pc));
        }
        $atr = array_sum(array_slice($trs, 0, $n)) / $n;
        for ($i = $n; $i < count($trs); $i++) {
            $atr = ($atr * ($n - 1) + $trs[$i]) / $n;
        }
        $last = $c[count($c) - 1][4];
        return $last > 0 ? $atr / $last : null;
    }

    public static function volStats($c, $poolName)
    {
        $n = count($c);
        if ($n < 30) {
            return array('found' => true, 'enough' => false, 'candles' => $n, 'pool' => $poolName);
        }
        $closes = array_map(function ($k) {
            return $k[4];
        }, $c);
        $rets = array();
        for ($i = 1; $i < $n; $i++) {
            if ($closes[$i - 1] > 0 && $closes[$i] > 0) {
                $rets[] = log($closes[$i] / $closes[$i - 1]);
            }
        }
        $r7 = array_slice($rets, -168);
        $vol1h7 = tt_stdev($r7);
        $vol1h30 = tt_stdev($rets);
        $peak = 0.0;
        $mdd = 0.0;
        foreach ($closes as $x) {
            $peak = max($peak, $x);
            if ($peak > 0) {
                $mdd = max($mdd, 1 - $x / $peak);
            }
        }
        $worst1h = 0.0;
        foreach ($rets as $r) {
            $worst1h = min($worst1h, exp($r) - 1);
        }
        $worst24 = 0.0;
        for ($i = 24; $i < $n; $i++) {
            if ($closes[$i - 24] > 0) {
                $worst24 = min($worst24, $closes[$i] / $closes[$i - 24] - 1);
            }
        }
        $last = $closes[$n - 1];
        $chg = function ($h) use ($closes, $n, $last) {
            return $n > $h && $closes[$n - 1 - $h] > 0 ? $last / $closes[$n - 1 - $h] - 1 : null;
        };
        // Average volume by UTC hour over the 30 days: when the pool is busiest, tolls are usually lowest.
        $hv = array_fill(0, 24, 0.0);
        $hn = array_fill(0, 24, 0);
        foreach ($c as $k) {
            $hr = (int) gmdate('G', $k[0]);
            $hv[$hr] += $k[5];
            $hn[$hr]++;
        }
        $hourProfile = array();
        for ($i = 0; $i < 24; $i++) {
            $hourProfile[] = $hn[$i] ? $hv[$i] / $hn[$i] : 0.0;
        }
        $c4 = self::aggregate($c, 4);
        $c24 = self::aggregate($c, 24);
        $hi7 = 0.0;
        $lo7 = INF;
        foreach (array_slice($c, -168) as $k) {
            $hi7 = max($hi7, $k[2]);
            $lo7 = min($lo7, $k[3]);
        }
        return array(
            'found' => true,
            'enough' => true,
            'pool' => $poolName,
            'candles' => $n,
            'last' => $last,
            'change24h' => $chg(24),
            'change7d' => $chg(168),
            'change30d' => $chg($n - 1),
            'dailyVol7d' => $vol1h7 !== null ? $vol1h7 * sqrt(24) : null,
            'dailyVol30d' => $vol1h30 !== null ? $vol1h30 * sqrt(24) : null,
            'atr' => array('1h' => self::atrPct($c), '4h' => self::atrPct($c4), '1d' => self::atrPct($c24)),
            'maxDrawdown30d' => $mdd,
            'worst1h' => $worst1h,
            'worst24h' => $worst24,
            'high7d' => $hi7,
            'low7d' => $lo7 === INF ? null : $lo7,
            'hourProfile' => $hourProfile,
            'series' => array_map(function ($k) {
                return array($k[0], $k[1], $k[2], $k[3], $k[4]);
            }, $c4),
        );
    }

    /** Sandwich bots and trader mix in the top pool, from its last 300 trades. */
    public static function bots($mint)
    {
        $ov = self::overview($mint);
        if (empty($ov['found']) || !$ov['topPool']) {
            return array('found' => false);
        }
        $pool = $ov['topPool'];
        $name = $ov['topPoolName'];
        return Cache::remember('tok:bots:' . $mint, 120, function () use ($pool, $name) {
            $d = CG::get('/onchain/networks/solana/pools/' . $pool . '/trades', array(), 120);
            $recs = $d && isset($d['data']) ? $d['data'] : array();
            $r = Sandwich::scanPool($recs, $name);
            $r['found'] = true;
            $r['poolAddress'] = $pool;
            return $r;
        });
    }
}
