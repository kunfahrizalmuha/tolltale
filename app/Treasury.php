<?php
// Treasury desk: can you get out of your stablecoins and liquid staking tokens at size?
// Plus the network's live priority fees for the swap panel.

class Treasury
{
    /** CoinGecko coin ids; Solana mints come from the coin list with platforms. */
    public static $stables = array('tether' => 'USDT', 'paypal-usd' => 'PYUSD', 'usds' => 'USDS', 'usd1-wlfi' => 'USD1', 'global-dollar' => 'USDG', 'ethena-usde' => 'USDe', 'first-digital-usd' => 'FDUSD');
    public static $lsts = array('jito-staked-sol' => 'JitoSOL', 'msol' => 'mSOL', 'jupiter-staked-sol' => 'JupSOL', 'blazestake-staked-sol' => 'bSOL', 'sanctum-infinity' => 'INF', 'binance-staked-sol' => 'BNSOL', 'drift-staked-sol' => 'dSOL');

    public static function desk()
    {
        return Cache::remember('treasury:desk', 600, function () {
            return Treasury::build();
        }, 86400);
    }

    public static function build()
    {
        $mints = Funding::mints();
        $want = array();
        foreach (self::$stables + self::$lsts as $id => $sym) {
            if (isset($mints[$id])) {
                $want[$id] = $mints[$id];
            }
        }
        $info = Rpc::mintsInfo(array_values($want));
        $known = 0;
        foreach ($info as $i) {
            if (!empty($i['isMint'])) {
                $known++;
            }
        }
        if ($known < count($want) / 2) {
            // The RPC refused most lookups: keep the last good desk rather than caching an empty one.
            throw new UpstreamError('Solana RPC is busy. Try again in a minute.');
        }
        $px = CG::get('/onchain/simple/networks/solana/token_price/' . implode(',', array_values($want)), array('include_total_reserve_in_usd' => 'true', 'include_24hr_vol' => 'true'), 120);
        $attr = $px ? tt_get($px, 'data.attributes', array()) : array();
        $solPx = Swap::prices(array(MINT_SOL));
        $solUsd = $solPx[MINT_SOL];

        // Stablecoins: sell $10k, $100k and $1M into USDC. A dollar in, how many cents out.
        $specs = array();
        foreach (self::$stables as $id => $sym) {
            if (!isset($want[$id]) || empty($info[$want[$id]]['isMint'])) {
                continue;
            }
            $dec = $info[$want[$id]]['decimals'];
            foreach (array(10000, 100000, 1000000) as $usd) {
                $specs[$id . '|' . $usd] = array($want[$id], MINT_USDC, $usd * pow(10, $dec), 50);
            }
        }
        // LSTs: a 10 token reference sale, then 100, 1,000 and 10,000 tokens, all into SOL.
        foreach (self::$lsts as $id => $sym) {
            if (!isset($want[$id]) || empty($info[$want[$id]]['isMint'])) {
                continue;
            }
            $dec = $info[$want[$id]]['decimals'];
            foreach (array(10, 100, 1000, 10000) as $n) {
                // Amounts are in LST units; at a rate near 1.1 SOL per LST these are close to n SOL.
                $specs[$id . '|' . $n] = array($want[$id], MINT_SOL, $n * pow(10, $dec), 50);
            }
        }
        $q = Jup::quotes($specs, 300);
        if (Jup::rateLimitedShare($q) > 0.25) {
            throw new UpstreamError('Jupiter is rate limiting right now. Try again in a minute.');
        }
        $stOut = array();
        foreach (self::$stables as $id => $sym) {
            if (!isset($want[$id])) {
                continue;
            }
            $m = $want[$id];
            $row = array('id' => $id, 'symbol' => $sym, 'mint' => $m, 'priceUsd' => tt_num(tt_get($attr, 'token_prices.' . $m)), 'reserveUsd' => tt_num(tt_get($attr, 'total_reserve_in_usd.' . $m)), 'volume24h' => tt_num(tt_get($attr, 'h24_volume_usd.' . $m)), 'exits' => array());
            foreach (array(10000, 100000, 1000000) as $usd) {
                $r = isset($q[$id . '|' . $usd]) ? $q[$id . '|' . $usd] : null;
                $row['exits'][(string) $usd] = ($r && $r['ok']) ? 1 - ((float) $r['q']['outAmount'] / 1e6) / $usd : null;
            }
            $row['controls'] = self::controls(isset($info[$m]) ? $info[$m] : null);
            $stOut[] = $row;
        }
        $lsOut = array();
        foreach (self::$lsts as $id => $sym) {
            if (!isset($want[$id])) {
                continue;
            }
            $m = $want[$id];
            $ref = isset($q[$id . '|10']) && $q[$id . '|10']['ok'] ? (float) $q[$id . '|10']['q']['outAmount'] / 1e9 / 10 : null;
            $row = array('id' => $id, 'symbol' => $sym, 'mint' => $m, 'solPerToken' => $ref, 'reserveUsd' => tt_num(tt_get($attr, 'total_reserve_in_usd.' . $m)), 'volume24h' => tt_num(tt_get($attr, 'h24_volume_usd.' . $m)), 'exits' => array());
            foreach (array(100, 1000, 10000) as $n) {
                $r = isset($q[$id . '|' . $n]) ? $q[$id . '|' . $n] : null;
                $row['exits'][(string) $n] = ($r && $r['ok'] && $ref) ? max(0.0, 1 - ((float) $r['q']['outAmount'] / 1e9) / ($n * $ref)) : null;
            }
            $row['controls'] = self::controls(isset($info[$m]) ? $info[$m] : null);
            $lsOut[] = $row;
        }
        return array('stables' => $stOut, 'lsts' => $lsOut, 'solUsd' => $solUsd, 'updated' => time());
    }

    private static function controls($i)
    {
        if (!$i || empty($i['isMint'])) {
            return null;
        }
        return array('freeze' => !empty($i['freezeAuthority']), 'mint' => !empty($i['mintAuthority']), 'permanentDelegate' => isset($i['ext']['permanentDelegate']), 'pausable' => isset($i['ext']['pausable']));
    }

    /** Live priority fees (micro-lamports per compute unit) over the last 150 slots, and what a swap pays. */
    public static function fees()
    {
        return Cache::remember('net:fees', 30, function () {
            // Fees paid to write the busiest swap accounts (SOL/USDC on Orca and Raydium, Jupiter's program).
            // Without accounts the RPC returns each block's minimum, which is nearly always zero.
            $r = Rpc::call('getRecentPrioritizationFees', array(array(
                'Czfq3xZZDmsdGdUyrNLtRhGc47cXcZtLG4crryfu44zE', '58oQChx4yWmvKdwLLZzBi4ChoCc2fqCUWBkwMihLYQo2', 'JUP6LkbZbjS1jKKwapdHNy74zcZ3tLUZoi5QNyVTaV4',
            )));
            $vals = array();
            foreach ((array) $r as $x) {
                if (isset($x['prioritizationFee'])) {
                    $vals[] = (int) $x['prioritizationFee'];
                }
            }
            sort($vals);
            $n = count($vals);
            $pick = function ($p) use ($vals, $n) {
                return $n ? $vals[(int) min($n - 1, floor($p * $n))] : 0;
            };
            $cu = 300000; // a typical Jupiter swap
            $px = Swap::prices(array(MINT_SOL));
            $sol = $px[MINT_SOL];
            $lam = function ($micro) use ($cu) {
                return $micro * $cu / 1e6 + 5000; // priority plus the 5,000 lamport base fee
            };
            return array(
                'slots' => $n,
                'median' => $pick(0.5),
                'p75' => $pick(0.75),
                'p90' => $pick(0.9),
                'swapCu' => $cu,
                'swapLamports' => array('median' => $lam($pick(0.5)), 'p75' => $lam($pick(0.75)), 'p90' => $lam($pick(0.9))),
                'swapUsd' => array('median' => $lam($pick(0.5)) / 1e9 * $sol, 'p75' => $lam($pick(0.75)) / 1e9 * $sol, 'p90' => $lam($pick(0.9)) / 1e9 * $sol),
                'capLamports' => 1000000,
                'capUsd' => 1000000 / 1e9 * $sol,
                'updated' => time(),
            );
        });
    }
}
