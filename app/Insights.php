<?php
// Deeper token checks: whale exit drill, smart money, hedge finder, routing savings, logos,
// and running an entry or exit plan as a Jupiter recurring order.

class Insights
{
    const SOL_USDC_POOL = 'Czfq3xZZDmsdGdUyrNLtRhGc47cXcZtLG4crryfu44zE';

    /** Whale exit drill and smart money: who holds the supply, and what the best traders paid and sold at. */
    public static function holders($mint)
    {
        $ov = Token::overview($mint);
        if (empty($ov['found'])) {
            return array('found' => false);
        }
        return Cache::remember('ins:holders2:' . $mint, 600, function () use ($mint, $ov) {
            $r = CG::many(array(
                'h' => array('/onchain/networks/solana/tokens/' . $mint . '/top_holders', array(), 1800),
                't' => array('/onchain/networks/solana/tokens/' . $mint . '/top_traders', array('traders' => 10, 'sort' => 'realized_pnl_usd_desc', 'include_address_label' => 'true'), 1800),
            ));
            $dec = $ov['token']['decimals'];
            $px = $ov['token']['priceUsd'];
            $poolSet = array();
            foreach ($ov['pools'] as $p) {
                $poolSet[$p['address']] = true;
            }
            // Pools hold tokens too, but a pool cannot dump its reserve: AMM authorities, pool accounts and LP labels are
            // shown as pools and left out of the drill.
            $amm = array('5Q544fKrFoe6tsEbD7S8EmxGTJYAKtTVhAW5Q5pge4j1' => 1, 'GpMZbSM2GgvTKHJirzeGfMFoaZ8UR2X7F4v8vHTvxFbL' => 1, 'WLHv2UAZm6z4KyaaELi5pjdbJh6RESMva1Rnn8pJVVh' => 1);
            $holders = array();
            foreach (array_slice((array) tt_get($r['h'] ? $r['h'] : array(), 'data.attributes.holders', array()), 0, 10) as $h) {
                $label = isset($h['label']) ? $h['label'] : null;
                $holders[] = array(
                    'rank' => (int) $h['rank'],
                    'address' => $h['address'],
                    'label' => $label,
                    'isPool' => isset($poolSet[$h['address']]) || isset($amm[$h['address']]) || ($label && preg_match('/(LP|AMM|pool|liquidity)/i', $label)),
                    'amount' => (float) $h['amount'],
                    'share' => (float) $h['percentage'] / 100,
                    'valueUsd' => tt_num($h['value']),
                );
            }
            $sellers = array_values(array_filter($holders, function ($h) {
                return !$h['isPool'];
            }));
            // Drill: what selling the largest holder's bag, and the top five together, would return now.
            $drill = array();
            if ($sellers) {
                $top5 = 0.0;
                foreach (array_slice($sellers, 0, 5) as $h) {
                    $top5 += $h['amount'];
                }
                $specs = array(
                    'one' => array($mint, MINT_USDC, $sellers[0]['amount'] * pow(10, $dec), 100),
                    'five' => array($mint, MINT_USDC, $top5 * pow(10, $dec), 100),
                );
                $q = Jup::quotes($specs, 300);
                foreach (array('one' => $sellers[0]['amount'], 'five' => $top5) as $k => $amt) {
                    $value = $px ? $amt * $px : null;
                    $ok = $q[$k]['ok'];
                    $out = $ok ? (float) $q[$k]['q']['outAmount'] / 1e6 : 0.0;
                    $drill[$k] = array(
                        'tokens' => $amt,
                        'valueUsd' => $value,
                        'receivedUsd' => $ok ? $out : null,
                        'loss' => ($ok && $value) ? 1 - $out / $value : null,
                        'impact' => $ok ? tt_num($q[$k]['q']['priceImpactPct']) : null,
                        'noRoute' => !$ok,
                    );
                }
            }
            $traders = array();
            foreach ((array) tt_get($r['t'] ? $r['t'] : array(), 'data.attributes.traders', array()) as $t) {
                $traders[] = array(
                    'address' => $t['address'],
                    'label' => isset($t['address_label']) ? $t['address_label'] : (isset($t['label']) ? $t['label'] : null),
                    'realizedUsd' => tt_num($t['realized_pnl_usd']),
                    'unrealizedUsd' => tt_num($t['unrealized_pnl_usd']),
                    'avgBuy' => tt_num($t['average_buy_price_usd']),
                    'avgSell' => tt_num($t['average_sell_price_usd']),
                    'balance' => tt_num($t['token_balance']),
                    'boughtUsd' => tt_num($t['total_buy_usd']),
                    'soldUsd' => tt_num($t['total_sell_usd']),
                );
            }
            return array('found' => true, 'priceUsd' => $px, 'holders' => $holders, 'drill' => $drill, 'traders' => $traders, 'updated' => time());
        });
    }

    /** Hourly closes from a pool's OHLCV, oldest first (the same cached call the volatility panel uses). */
    private static function hourly($pool, $tokenParam)
    {
        $d = CG::get('/onchain/networks/solana/pools/' . $pool . '/ohlcv/hour', array(
            'aggregate' => 1, 'limit' => 720, 'currency' => 'usd', 'token' => $tokenParam, 'include_empty_intervals' => 'true',
        ), 600);
        $out = array();
        foreach (($d ? tt_get($d, 'data.attributes.ohlcv_list', array()) : array()) as $k) {
            $out[(int) $k[0]] = (float) $k[4];
        }
        ksort($out);
        return $out;
    }

    /**
     * Hedge finder: beta and correlation of hourly returns against SOL over 30 days, the SOL perp hedge
     * that cancels the beta, the risk left over, and what the hedge costs or earns in funding.
     * Routing savings: a $10,000 buy through Jupiter's router against the best single pool.
     */
    public static function hedge($mint)
    {
        $ov = Token::overview($mint);
        if (empty($ov['found']) || !$ov['topPool']) {
            return array('found' => false);
        }
        return Cache::remember('ins:hedge:' . $mint, 900, function () use ($mint, $ov) {
            $res = array('found' => true);
            if ($mint !== MINT_SOL) {
                $tok = self::hourly($ov['topPool'], $mint);
                $sol = self::hourly(self::SOL_USDC_POOL, MINT_SOL);
                $x = array();
                $y = array();
                $prevT = null;
                foreach ($tok as $t => $c) {
                    if ($prevT !== null && isset($sol[$t], $sol[$prevT]) && $tok[$prevT] > 0 && $sol[$prevT] > 0 && $c > 0) {
                        $y[] = log($c / $tok[$prevT]);
                        $x[] = log($sol[$t] / $sol[$prevT]);
                    }
                    $prevT = $t;
                }
                $n = count($x);
                if ($n >= 48) {
                    $mx = array_sum($x) / $n;
                    $my = array_sum($y) / $n;
                    $cov = 0.0;
                    $vx = 0.0;
                    $vy = 0.0;
                    for ($i = 0; $i < $n; $i++) {
                        $cov += ($x[$i] - $mx) * ($y[$i] - $my);
                        $vx += ($x[$i] - $mx) * ($x[$i] - $mx);
                        $vy += ($y[$i] - $my) * ($y[$i] - $my);
                    }
                    $beta = $vx > 0 ? $cov / $vx : null;
                    $corr = ($vx > 0 && $vy > 0) ? $cov / sqrt($vx * $vy) : null;
                    $volDay = sqrt($vy / ($n - 1)) * sqrt(24);
                    $sol = null;
                    try {
                        $fd = Funding::desk();
                        foreach ($fd['coins'] as $c) {
                            if ($c['id'] === 'solana') {
                                $sol = $c;
                            }
                        }
                    } catch (Exception $e) {
                        $sol = null;
                    }
                    $res['hedge'] = array(
                        'hours' => $n,
                        'beta' => $beta,
                        'correlation' => $corr,
                        'dailyVol' => $volDay,
                        // Share of the token's daily moves a beta-sized SOL short removes, and what is left.
                        'explained' => $corr !== null ? $corr * $corr : null,
                        'residualDailyVol' => $corr !== null ? $volDay * sqrt(max(0.0, 1 - $corr * $corr)) : null,
                        'solFundingApr' => $sol ? $sol['aprWeighted'] : null,
                        'solBestShort' => $sol ? $sol['bestShort'] : null,
                    );
                }
            }
            // Routing savings at $10,000.
            $specs = array(
                'route' => array(MINT_USDC, $mint, 10000 * 1000000, 100),
                'direct' => array(MINT_USDC, $mint, 10000 * 1000000, 100, array('onlyDirectRoutes' => 'true')),
            );
            if ($mint !== MINT_USDC) {
                $q = Jup::quotes($specs, 120);
                if ($q['route']['ok'] && $q['direct']['ok']) {
                    $a = (float) $q['route']['q']['outAmount'];
                    $b = (float) $q['direct']['q']['outAmount'];
                    $res['routing'] = array(
                        'usd' => 10000,
                        'savedPct' => $b > 0 ? $a / $b - 1 : null,
                        'route' => Jup::routeLabel($q['route']['q']),
                        'direct' => Jup::routeLabel($q['direct']['q']),
                    );
                }
            }
            $res['updated'] = time();
            return $res;
        });
    }

    /** Logos for mints (GeckoTerminal token images), cached a week. mint => url or null. */
    public static function logos($mints)
    {
        $out = array();
        $need = array();
        foreach (array_slice(array_unique($mints), 0, 60) as $m) {
            if (!tt_is_address($m)) {
                continue;
            }
            $hit = Cache::get('logo:' . $m, 7 * 86400);
            if ($hit !== null) {
                $out[$m] = $hit === '' ? null : $hit;
            } else {
                $need[] = $m;
            }
        }
        foreach (array_chunk($need, 30) as $chunk) {
            sort($chunk);
            $d = CG::get('/onchain/networks/solana/tokens/multi/' . implode(',', $chunk), array(), 86400);
            $found = array();
            foreach (($d && isset($d['data']) ? $d['data'] : array()) as $t) {
                $u = isset($t['attributes']['image_url']) ? (string) tt_http_url($t['attributes']['image_url']) : '';
                $found[$t['attributes']['address']] = ($u !== '' && strpos($u, 'missing') === false) ? $u : '';
            }
            foreach ($chunk as $m) {
                $v = isset($found[$m]) ? $found[$m] : '';
                Cache::put('logo:' . $m, $v, 8 * 86400);
                $out[$m] = $v === '' ? null : $v;
            }
        }
        return $out;
    }

    /**
     * Turns an entry or exit plan into a Jupiter recurring (time-based) order for the user to sign.
     * Jupiter needs at least 2 orders, $100 in total and $50 per order.
     */
    public static function recurring($mint, $side, $usd, $orders, $intervalSec, $user)
    {
        Jup::$trade = true;
        if (!tt_is_address($user)) {
            throw new UpstreamError('Connect a wallet first.');
        }
        $orders = max(2, min(30, (int) $orders));
        $intervalSec = max(60, min(30 * 86400, (int) $intervalSec));
        $usd = (float) $usd;
        if ($usd < 100 || $usd / $orders < 50) {
            throw new UpstreamError('Jupiter recurring orders need at least $100 in total and $50 per order. Use fewer tranches or a larger size.');
        }
        if ($side === 'buy') {
            $in = MINT_USDC;
            $out = $mint;
            $amount = Jup::intString($usd * 1e6);
        } else {
            $t = Token::tolls($mint);
            $info = Rpc::mintInfo($mint);
            if (empty($t['refPrice']) || empty($info['isMint'])) {
                throw new UpstreamError('No live price for this token yet.');
            }
            $in = $mint;
            $out = MINT_USDC;
            $amount = Jup::intString($usd / $t['refPrice'] * pow(10, $info['decimals']));
        }
        $body = array(
            'user' => $user,
            'inputMint' => $in,
            'outputMint' => $out,
            'params' => array('time' => array(
                'inAmount' => (int) $amount,
                'numberOfOrders' => $orders,
                'interval' => $intervalSec,
                'minPrice' => null,
                'maxPrice' => null,
                'startAt' => null,
            )),
        );
        try {
            $r = Jup::call(function () use ($body) {
                return Http::postJson(Jup::base() . '/recurring/v1/createOrder', $body, Jup::headers(), 20);
            });
        } catch (UpstreamError $e) {
            throw Jup::said($e, 'set up this recurring order', 'Check the amount and schedule, then try again in a moment.');
        }
        if (empty($r['transaction'])) {
            throw new UpstreamError('Jupiter did not return a recurring order transaction.');
        }
        return array('transaction' => $r['transaction'], 'requestId' => isset($r['requestId']) ? $r['requestId'] : null, 'orders' => $orders, 'intervalSec' => $intervalSec, 'inMint' => $in, 'outMint' => $out);
    }
}
