<?php
// Funding and basis desk: perpetual funding on Solana tokens across venues, priced against CoinGecko spot.

class Funding
{
    /** Solana-native tokens that commonly have perpetuals. Unknown ids are ignored by CoinGecko. */
    public static $coins = array(
        'solana', 'jupiter-exchange-solana', 'jito-governance-token', 'pyth-network', 'raydium', 'bonk',
        'dogwifcoin', 'popcat', 'official-trump', 'pudgy-penguins', 'fartcoin', 'pump-fun', 'render-token',
        'grass', 'wormhole', 'kamino', 'drift-protocol', 'orca', 'tensor', 'cat-in-a-dogs-world', 'book-of-meme',
        'goatseus-maximus', 'peanut-the-squirrel', 'ai16z', 'helium', 'magic-eden', 'moo-deng', 'chill-guy',
        'melania-meme', 'io', 'zeus-network', 'nosana', 'jito-staked-sol', 'marinade', 'sonic-svm', 'layer3',
    );

    /**
     * Funding interval in hours by venue.
     * fixed: the protocol settles every contract on this interval.
     * standard: the venue's default for main contracts; a few small coins may settle every 4h or 1h.
     */
    public static $fixed = array('hyperliquid' => 1, 'dydx_perpetual' => 1, 'drift_protocol' => 1, 'lighter' => 1, 'paradex' => 1, 'aevo' => 1, 'bluefin' => 1, 'extended' => 1);
    public static $standard = array(
        'binance_futures' => 8, 'bybit' => 8, 'okex_swap' => 8, 'bitget_futures' => 8, 'gate_futures' => 8,
        'mxc_futures' => 8, 'kumex' => 8, 'huobi_dm' => 8, 'bingx_futures' => 8, 'deribit' => 8, 'bitmex' => 8,
        'phemex_futures' => 8, 'whitebit_futures' => 8, 'aster' => 8, 'bitfinex_futures' => 8,
    );

    /** @return array(hours, confidence) */
    public static function interval($exchangeId)
    {
        if (isset(self::$fixed[$exchangeId])) {
            return array(self::$fixed[$exchangeId], 'fixed');
        }
        if (isset(self::$standard[$exchangeId])) {
            return array(self::$standard[$exchangeId], 'standard');
        }
        return array(8, 'assumed');
    }

    /** CoinGecko coin id => Solana mint, from the coin list with platforms. Cached a day. */
    public static function mints()
    {
        return Cache::remember('cg:solmints', 86400, function () {
            $d = CG::get('/coins/list', array('include_platform' => 'true'), 86400);
            $out = array();
            foreach (($d ? $d : array()) as $c) {
                if (!empty($c['platforms']['solana'])) {
                    $out[$c['id']] = $c['platforms']['solana'];
                }
            }
            $out['solana'] = MINT_SOL;
            return $out;
        });
    }

    public static function desk()
    {
        return Cache::remember('funding:desk', 300, function () {
            return Funding::build();
        });
    }

    public static function build()
    {
        $ids = implode(',', self::$coins);
        $spot = CG::get('/coins/markets', array('vs_currency' => 'usd', 'ids' => $ids, 'per_page' => 100, 'price_change_percentage' => '24h'), 300);
        $tickers = array();
        for ($p = 1; $p <= 6; $p++) {
            $d = CG::get('/derivatives', array('coin_ids' => $ids, 'contract_type' => 'perpetual', 'per_page' => 250, 'page' => $p), 300);
            if (!$d || !is_array($d)) {
                break;
            }
            foreach ($d as $t) {
                $tickers[] = $t;
            }
            if (count($d) < 250) {
                break;
            }
        }
        $mints = array();
        try {
            $mints = self::mints();
        } catch (Exception $e) {
            $mints = array('solana' => MINT_SOL);
        }
        $coins = array();
        foreach (($spot ? $spot : array()) as $s) {
            $coins[$s['id']] = array(
                'id' => $s['id'],
                'symbol' => strtoupper($s['symbol']),
                'name' => $s['name'],
                'image' => isset($s['image']) ? $s['image'] : null,
                'spot' => (float) $s['current_price'],
                'change24h' => tt_frac(isset($s['price_change_percentage_24h']) ? $s['price_change_percentage_24h'] : null),
                'mcap' => tt_num($s['market_cap']),
                'mint' => isset($mints[$s['id']]) ? $mints[$s['id']] : null,
                'venues' => array(),
            );
        }
        foreach ($tickers as $t) {
            $cid = $t['coin_id'];
            if (!isset($coins[$cid]) || $t['funding_rate'] === null) {
                continue;
            }
            $oi = (float) $t['open_interest'];
            $vol = (float) $t['volume_24h'];
            if ($oi < 50000 && $vol < 250000) {
                continue; // too small to matter, and often stale
            }
            // Only USD and stablecoin margined contracts so prices compare with spot.
            $sym = strtoupper($t['symbol']);
            list($hours, $conf) = self::interval($t['exchange_id']);
            $rate = (float) $t['funding_rate']; // percent per funding interval
            $price = (float) $t['price'];
            $spotPx = $coins[$cid]['spot'];
            $index = tt_num($t['index']);
            // CoinGecko rounds the derivatives price to two decimals: 0.0235 arrives as 0.02. Below $10 that rounding
            // is larger than any real basis, so the basis is only computed from prices of $10 and up.
            $precise = $price >= 10;
            $check = $precise ? $price : $index;
            if ($spotPx > 0 && $check > 0 && abs($check / $spotPx - 1) > 0.2) {
                continue; // quoted in another unit (e.g. 1000x contracts) or broken
            }
            // Basis against the venue's own index at the same moment; spot is only a fallback.
            $basis = !$precise ? null : (($index && $index > 0) ? $price / $index - 1 : ($spotPx > 0 ? $price / $spotPx - 1 : null));
            $coins[$cid]['venues'][] = array(
                'exchange' => $t['exchange_id'],
                'market' => preg_replace('/\s*\((Futures|Derivatives)\)$/', '', $t['market']),
                'symbol' => $sym,
                'price' => $precise ? $price : null,
                'index' => tt_num($t['index']),
                'ratePct' => $rate,
                'hours' => $hours,
                'confidence' => $conf,
                'apr' => $rate / 100 * (24 / $hours) * 365,
                'oi' => $oi,
                'volume' => $vol,
                'spreadPct' => tt_num($t['spread']),
                'basis' => $basis,
                'lastTraded' => (int) $t['last_traded_at'],
            );
        }
        $out = array();
        foreach ($coins as $c) {
            if (!$c['venues']) {
                continue;
            }
            usort($c['venues'], function ($a, $b) {
                return $b['oi'] < $a['oi'] ? -1 : ($b['oi'] > $a['oi'] ? 1 : 0);
            });
            $c['venues'] = array_slice($c['venues'], 0, 24);
            $oiSum = 0.0;
            $w = 0.0;
            $wOi = 0.0;
            $aprs = array();
            // Headline rates use venues whose funding interval is known; an assumed 8 hours can be off by 8x.
            $known = array_filter($c['venues'], function ($v) {
                return $v['confidence'] !== 'assumed';
            });
            foreach ($c['venues'] as $v) {
                $oiSum += $v['oi'];
            }
            foreach (($known ? $known : $c['venues']) as $v) {
                $wOi += $v['oi'];
                $w += $v['apr'] * $v['oi'];
                $aprs[] = $v['apr'];
            }
            $c['oi'] = $oiSum;
            $c['aprWeighted'] = $wOi > 0 ? $w / $wOi : null;
            $c['aprMedian'] = tt_median($aprs);
            $deep = array_values(array_filter($c['venues'], function ($v) {
                return $v['oi'] >= 1000000 && $v['confidence'] !== 'assumed';
            }));
            if (!$deep) {
                $deep = array_values(array_filter($c['venues'], function ($v) {
                    return $v['confidence'] !== 'assumed';
                }));
            }
            if (!$deep) {
                $deep = $c['venues'];
            }
            $hi = $deep[0];
            $lo = $deep[0];
            foreach ($deep as $v) {
                if ($v['apr'] > $hi['apr']) {
                    $hi = $v;
                }
                if ($v['apr'] < $lo['apr']) {
                    $lo = $v;
                }
            }
            $c['bestShort'] = array('exchange' => $hi['exchange'], 'market' => $hi['market'], 'apr' => $hi['apr'], 'oi' => $hi['oi']);
            $c['bestLong'] = array('exchange' => $lo['exchange'], 'market' => $lo['market'], 'apr' => $lo['apr'], 'oi' => $lo['oi']);
            $c['spreadApr'] = $hi['apr'] - $lo['apr'];
            $out[] = $c;
        }
        usort($out, function ($a, $b) {
            return $b['oi'] < $a['oi'] ? -1 : ($b['oi'] > $a['oi'] ? 1 : 0);
        });
        self::record($out);
        return array('coins' => $out, 'history' => self::history(), 'updated' => time());
    }

    /** Keeps an OI-weighted APR snapshot per coin every 15 minutes, for the trend line. */
    private static function record($coins)
    {
        $f = TT_DATA . '/funding-history.json';
        $h = json_decode((string) @file_get_contents($f), true);
        if (!is_array($h)) {
            $h = array('t' => 0, 'coins' => array());
        }
        if (time() - $h['t'] < 900) {
            return;
        }
        $h['t'] = time();
        foreach ($coins as $c) {
            if ($c['aprWeighted'] === null) {
                continue;
            }
            $h['coins'][$c['id']][] = array(time(), round($c['aprWeighted'], 5));
            $h['coins'][$c['id']] = array_slice($h['coins'][$c['id']], -672);
        }
        @file_put_contents($f, json_encode($h), LOCK_EX);
    }

    private static function history()
    {
        $h = json_decode((string) @file_get_contents(TT_DATA . '/funding-history.json'), true);
        return is_array($h) && isset($h['coins']) ? $h['coins'] : array();
    }
}
