<?php
// Stock tokens desk: tokenized stocks and ETFs on Solana against the listed share price.

class Stocks
{
    /** RWAs with no public listing to compare against. */
    public static $private = array('spacex', 'anthropic', 'anthropic-pre-ipo', 'openai-pre-ipo', 'spacex-pre-ipo', 'securitize', 'sk-hynix');

    public static function desk()
    {
        return Cache::remember('stocks:desk', 900, function () {
            return Stocks::build();
        }, 86400);
    }

    public static function yahooSymbol($sym)
    {
        $s = strtoupper($sym);
        // London listings keep their suffix (IB01.L); share classes use a dash on Yahoo (BRK.B -> BRK-B).
        return substr($s, -2) === '.L' ? $s : str_replace('.', '-', $s);
    }

    /** OI-weighted funding and perp price for one asset, against the same fair value as its tokens. */
    public static function perpSummary($venues, $ref, $type)
    {
        if (!$venues) {
            return null;
        }
        usort($venues, function ($a, $b) {
            return $b['oi'] < $a['oi'] ? -1 : 1;
        });
        $oi = 0.0;
        $w = 0.0;
        $wOi = 0.0;
        $px = 0.0;
        $pxOi = 0.0;
        foreach ($venues as $v) {
            $oi += $v['oi'];
            // Funding from venues with a known interval only; an assumed 8 hours can be off by 8x.
            if (!isset($v['confidence']) || $v['confidence'] !== 'assumed') {
                $wOi += $v['oi'];
                $w += $v['apr'] * $v['oi'];
            }
            // CoinGecko rounds derivative prices to two decimals; only prices of $10 and up are precise enough.
            if ($v['price'] >= 10) {
                $pxOi += $v['oi'];
                $px += $v['price'] * $v['oi'];
            }
        }
        $perpPx = $pxOi > 0 ? $px / $pxOi : null;
        return array('oi' => $oi, 'aprWeighted' => $wOi > 0 ? $w / $wOi : null, 'price' => $perpPx,
            'vsListed' => ($ref && $perpPx && $type !== 'commodity') ? $perpPx / $ref['price'] - 1 : (($ref && $perpPx) ? $perpPx / $ref['price'] - 1 : null),
            'venues' => array_slice($venues, 0, 4));
    }

    public static function build()
    {
        $lists = CG::many(array(
            'stock' => array('/rwas/markets', array('asset_type' => 'stock', 'per_page' => 50, 'order' => 'market_cap_desc'), 3600),
            'etf' => array('/rwas/markets', array('asset_type' => 'etf', 'per_page' => 15, 'order' => 'market_cap_desc'), 3600),
            'commodity' => array('/rwas/markets', array('asset_type' => 'commodity', 'per_page' => 10, 'order' => 'market_cap_desc'), 3600),
        ));
        $assets = array();
        foreach (array('stock', 'etf', 'commodity') as $type) {
            foreach ((isset($lists[$type]) && is_array($lists[$type]) ? $lists[$type] : array()) as $a) {
                $assets[$a['id']] = array('id' => $a['id'], 'symbol' => strtoupper($a['symbol']), 'name' => $a['name'], 'type' => $type, 'image' => isset($a['image']) ? $a['image'] : null);
            }
        }
        // Token lists per asset (daily cache).
        $specs = array();
        foreach ($assets as $id => $a) {
            $specs[$id] = array('/rwas/' . $id, array('tokens' => 'true'), 86400);
        }
        $details = CG::many($specs, 8);
        $tokens = array();
        foreach ($assets as $id => $a) {
            $d = isset($details[$id]) ? $details[$id] : null;
            foreach (($d && isset($d['tokens']) ? $d['tokens'] : array()) as $t) {
                $mint = isset($t['platforms']['solana']) ? $t['platforms']['solana'] : null;
                if (!$mint || !tt_is_address($mint)) {
                    continue;
                }
                $tokens[$mint] = array(
                    'asset' => $id,
                    'mint' => $mint,
                    'symbol' => strtoupper($t['symbol']),
                    'issuer' => tt_get($t, 'issuer_details.name', ''),
                    'coinId' => $t['id'],
                );
            }
        }
        if (!$tokens) {
            return array('assets' => array(), 'updated' => time());
        }
        $mints = array_keys($tokens);

        // Onchain prices, liquidity and volume (up to 100 addresses per call).
        foreach (array_chunk($mints, 100) as $chunk) {
            $d = CG::get('/onchain/simple/networks/solana/token_price/' . implode(',', $chunk), array(
                'include_total_reserve_in_usd' => 'true', 'include_24hr_vol' => 'true',
            ), 60);
            $attr = $d ? tt_get($d, 'data.attributes', array()) : array();
            foreach ($chunk as $m) {
                $tokens[$m]['priceUsd'] = tt_num(tt_get($attr, 'token_prices.' . $m));
                $tokens[$m]['reserveUsd'] = tt_num(tt_get($attr, 'total_reserve_in_usd.' . $m));
                $tokens[$m]['volume24h'] = tt_num(tt_get($attr, 'h24_volume_usd.' . $m));
            }
        }

        // Mint facts: multiplier and issuer controls.
        $infos = Rpc::mintsInfo($mints);
        $known = 0;
        foreach ($infos as $i) {
            if (!empty($i['isMint'])) {
                $known++;
            }
        }
        if ($known < count($mints) / 2) {
            throw new UpstreamError('Solana RPC is busy. Try again in a minute.');
        }

        // Listed share prices.
        $syms = array();
        foreach ($assets as $id => $a) {
            if (!in_array($id, self::$private, true)) {
                $syms[$id] = self::yahooSymbol($a['symbol']);
            }
        }
        // Commodities price against spot metals (per troy ounce), everything else against the listing.
        $metalSyms = array();
        foreach ($syms as $id => $sym) {
            if ($assets[$id]['type'] === 'commodity') {
                $metalSyms[$id] = $sym;
                unset($syms[$id]);
            }
        }
        $refs = Yahoo::quotes(array_values(array_unique($syms)));
        foreach ($metalSyms as $id => $sym) {
            try {
                $refs['METAL:' . $sym] = Metals::spot($sym);
                $syms[$id] = 'METAL:' . $sym;
            } catch (Exception $e) {
                // No spot price: these tokens show without a fair value.
            }
        }

        // Round trip at $1,000 for tokens with enough liquidity.
        $items = array();
        foreach ($tokens as $m => $t) {
            $info = isset($infos[$m]) ? $infos[$m] : null;
            if ($t['reserveUsd'] !== null && $t['reserveUsd'] >= 50000 && $info && !empty($info['isMint'])) {
                $items[$m] = array($m, $info['decimals']);
            }
        }
        $rt = $items ? Token::batchRoundTrip($items, array(1000), 120) : array();

        $byAsset = array();
        foreach ($tokens as $m => $t) {
            $info = isset($infos[$m]) ? $infos[$m] : null;
            $ext = $info && isset($info['ext']) ? $info['ext'] : array();
            $mult = isset($ext['scaledUiAmount']) ? (float) $ext['scaledUiAmount']['multiplier'] : 1.0;
            $a = $assets[$t['asset']];
            $ref = isset($syms[$t['asset']]) && isset($refs[$syms[$t['asset']]]) ? $refs[$syms[$t['asset']]] : null;
            // Executable price: midpoint of what $1,000 buys and what selling it back returns (Jupiter).
            $q = isset($rt[$m]) ? $rt[$m][1000] : null;
            $exec = null;
            if ($q && $q['buyPx'] && $q['sellPx']) {
                $exec = ($q['buyPx'] + $q['sellPx']) / 2;
            } elseif ($q && $q['buyPx']) {
                $exec = $q['buyPx'];
            }
            // CoinGecko's last trade is per wallet unit for some scaled tokens and per raw unit for others, so for a
            // token with a multiplier it is only a fallback when it sits near one of the two fair values.
            $cgPx = $t['priceUsd'];
            $scaledTok = abs($mult - 1) > 0.01 && $a['type'] !== 'commodity';
            if ($scaledTok && $cgPx && $ref) {
                $perRaw = abs($cgPx / ($ref['price'] * $mult) - 1);
                $perUnit = abs($cgPx / $ref['price'] - 1);
                $cgPx = $perRaw <= $perUnit ? $cgPx : $cgPx * $mult;
            } elseif ($scaledTok) {
                $cgPx = null;
            }
            $px = $exec ? $exec : $cgPx;
            $unit = null;
            if ($a['type'] === 'commodity' && $ref) {
                // Metal tokens stand for an ounce, a gram or a kilogram depending on the issuer.
                $u = Metals::unit($px, $ref['price'] * $mult);
                if ($u) {
                    $unit = $u[0];
                    $mult = $mult * $u[1];
                } else {
                    $ref = null;
                }
            }
            $fair = $ref ? $ref['price'] * $mult : null;
            $premium = ($fair && $px) ? $px / $fair - 1 : null;
            $premExt = ($ref && $ref['extPrice'] && $px) ? $px / ($ref['extPrice'] * $mult) - 1 : null;
            $staleLast = $exec && $cgPx ? abs($cgPx / $exec - 1) > 0.02 : false;
            // Thin: under $50k of liquidity, or a $1,000 round trip above 3%. There the $1k fill price
            // measures price impact, not the token's value, so it never feeds a headline.
            $rt1k = $q ? $q['rt'] : null;
            $thin = $t['reserveUsd'] === null || $t['reserveUsd'] < 50000 || ($rt1k !== null && $rt1k > 0.03);
            $row = $t + array(
                'multiplier' => $a['type'] === 'commodity' ? 1.0 : $mult,
                'unit' => $unit,
                'execUsd' => $exec,
                'priceSource' => $exec ? 'jupiter' : 'last trade',
                'staleLast' => $staleLast,
                'fairUsd' => $fair,
                'premium' => $premium,
                'premiumVsExt' => $premExt,
                'thin' => $thin,
                'unreliable' => $thin || ($premium !== null && abs($premium) > 0.15 && (float) $t['volume24h'] < 1000),
                'roundTrip1k' => $rt1k,
                'controls' => array(
                    'permanentDelegate' => isset($ext['permanentDelegate']),
                    'pausable' => isset($ext['pausable']),
                    'paused' => isset($ext['pausable']) && $ext['pausable']['paused'],
                    'freeze' => $info && !empty($info['freezeAuthority']),
                    'mint' => $info && !empty($info['mintAuthority']),
                    'program' => $info && isset($info['program']) ? $info['program'] : null,
                ),
            );
            // Is the gap worth trading? Only if it beats the round trip.
            $row['edge'] = ($premium !== null && $row['roundTrip1k'] !== null) ? abs($premium) - $row['roundTrip1k'] : null;
            $byAsset[$t['asset']][] = $row;
        }
        // Perpetuals on the same assets, from CoinGecko derivatives (rwa_ids).
        $perps = array();
        $ids = array_slice(array_keys($byAsset), 0, 250);
        $pd = $ids ? CG::get('/derivatives', array('rwa_ids' => implode(',', $ids), 'contract_type' => 'perpetual', 'per_page' => 250), 300) : null;
        foreach ((is_array($pd) ? $pd : array()) as $t) {
            if (empty($t['rwa_id']) || $t['funding_rate'] === null || (float) $t['open_interest'] < 100000) {
                continue;
            }
            list($hours, $conf) = Funding::interval($t['exchange_id']);
            $perps[$t['rwa_id']][] = array('market' => preg_replace('/\s*\((Futures|Derivatives)\)$/', '', $t['market']), 'symbol' => $t['symbol'], 'price' => (float) $t['price'],
                'apr' => (float) $t['funding_rate'] / 100 * (24 / $hours) * 365, 'confidence' => $conf, 'oi' => (float) $t['open_interest']);
        }
        $out = array();
        foreach ($byAsset as $id => $rows) {
            usort($rows, function ($x, $y) {
                return (float) $y['reserveUsd'] < (float) $x['reserveUsd'] ? -1 : 1;
            });
            $a = $assets[$id];
            $ref = isset($syms[$id]) && isset($refs[$syms[$id]]) ? $refs[$syms[$id]] : null;
            $liq = 0.0;
            $vol = 0.0;
            foreach ($rows as $r) {
                $liq += (float) $r['reserveUsd'];
                $vol += (float) $r['volume24h'];
            }
            $out[] = array(
                'id' => $id,
                'ticker' => $a['symbol'],
                'name' => $a['name'],
                'type' => $a['type'],
                'image' => $a['image'],
                'private' => in_array($id, self::$private, true),
                'ref' => $ref,
                'liquidityUsd' => $liq,
                'perps' => self::perpSummary(isset($perps[$id]) ? $perps[$id] : array(), $ref, $a['type']),
                'volume24h' => $vol,
                'tokens' => $rows,
            );
        }
        usort($out, function ($x, $y) {
            return $y['volume24h'] < $x['volume24h'] ? -1 : 1;
        });
        return array('assets' => $out, 'updated' => time());
    }
}
