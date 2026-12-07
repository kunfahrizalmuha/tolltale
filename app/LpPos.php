<?php
/**
 * A wallet's concentrated liquidity positions on Orca Whirlpools and Raydium CLMM, read from the chain.
 *
 * Each position is an NFT; the position account sits at the program address ["position", nft mint]. Its
 * liquidity and tick range, with the pool's current price, give the tokens it holds now (standard concentrated
 * liquidity math). CoinGecko prices them and gives the pool's 24 hour volume, so the fees a position earns per day
 * at today's volume can be estimated from its share of the active liquidity. The opening transaction gives what
 * was put in, so value now can be compared with simply holding those tokens.
 */
class LpPos
{
    const ORCA = 'whirLbMiicVdio4qvUfM5KAg6Ct8VwpYzGff3uctyCc';
    const RAY = 'CAMMCzo5YL8w4VFF8KVHrK22GGUsp5VTaW7grrKgrWqK';
    const MAX_NFTS = 300;
    const MAX_HISTORY = 12;

    public static function wallet($owner)
    {
        if (!tt_is_address($owner)) {
            throw new UpstreamError('That is not a Solana address.');
        }
        if (!extension_loaded('gmp')) {
            throw new UpstreamError('Reading LP positions needs the PHP gmp extension on this server (php-gmp).');
        }
        return Cache::remember('lppos:v1:' . $owner, 120, function () use ($owner) {
            return LpPos::build($owner);
        }, 1800);
    }

    public static function build($owner)
    {
        // 1. Every NFT the wallet holds, in both token programs.
        $nfts = array();
        foreach (array(Rpc::TOKEN, Rpc::TOKEN22) as $prog) {
            $r = Rpc::call('getTokenAccountsByOwner', array($owner, array('programId' => $prog), array('encoding' => 'jsonParsed')), 30);
            foreach (isset($r['value']) ? $r['value'] : array() as $x) {
                $i = tt_get($x, 'account.data.parsed.info');
                if ($i && tt_get($i, 'tokenAmount.amount') === '1' && (int) tt_get($i, 'tokenAmount.decimals') === 0) {
                    $nfts[$i['mint']] = 1;
                }
            }
        }
        $nfts = array_slice(array_keys($nfts), 0, self::MAX_NFTS);

        // 2. The position address each NFT would have on each program; only real positions exist on chain.
        $cands = array();
        foreach ($nfts as $m) {
            $mb = Sol::b58decode($m);
            $cands[] = array(self::ORCA, $m, Sol::pda(array('position', $mb), self::ORCA));
            $cands[] = array(self::RAY, $m, Sol::pda(array('position', $mb), self::RAY));
        }
        $accs = self::accounts(array_map(function ($c) { return $c[2]; }, $cands));
        $pos = array();
        foreach ($cands as $c) {
            $a = isset($accs[$c[2]]) ? $accs[$c[2]] : null;
            if (!$a || $a['owner'] !== $c[0]) {
                continue;
            }
            $d = $a['data'];
            if ($c[0] === self::ORCA && strlen($d) >= 216) {
                $pos[] = array('dex' => 'Orca', 'program' => $c[0], 'address' => $c[2], 'nft' => $c[1], 'pool' => Sol::pk($d, 8), 'liquidity' => Sol::u128($d, 72),
                    'lo' => Sol::i32($d, 88), 'hi' => Sol::i32($d, 92), 'feeA' => Sol::u64($d, 112), 'feeB' => Sol::u64($d, 136));
            } elseif ($c[0] === self::RAY && strlen($d) >= 281) {
                $pos[] = array('dex' => 'Raydium', 'program' => $c[0], 'address' => $c[2], 'nft' => $c[1], 'pool' => Sol::pk($d, 41), 'liquidity' => Sol::u128($d, 81),
                    'lo' => Sol::i32($d, 73), 'hi' => Sol::i32($d, 77), 'feeA' => Sol::u64($d, 129), 'feeB' => Sol::u64($d, 137));
            }
        }
        $out = array('owner' => $owner, 'nftsScanned' => count($nfts), 'positions' => array(), 'updated' => time(),
            'totals' => array('valueUsd' => 0, 'feesUsd' => 0, 'perDayUsd' => 0, 'outOfRange' => 0));
        if (!$pos) {
            return $out;
        }

        // 3. The pools: price, active liquidity, mints, vaults and fee rate.
        $pools = self::pools(array_values(array_unique(array_map(function ($p) { return $p['pool']; }, $pos))));
        $mints = array();
        foreach ($pools as $pl) {
            $mints[$pl['mintA']] = 1;
            $mints[$pl['mintB']] = 1;
        }
        $px = Swap::prices(array_keys($mints));
        $meta = self::poolMeta(array_keys($pools));

        foreach ($pos as $p) {
            if (!isset($pools[$p['pool']])) {
                continue;
            }
            $pl = $pools[$p['pool']];
            $row = self::value($p, $pl, $px, $meta);
            $out['positions'][] = $row;
        }

        // 4. What was put in, from each position's opening transaction (largest positions first).
        usort($out['positions'], function ($a, $b) { return ($b['valueUsd'] ?: 0) <=> ($a['valueUsd'] ?: 0); });
        $hist = self::history(array_slice($out['positions'], 0, self::MAX_HISTORY), $pools);
        foreach ($out['positions'] as &$r) {
            $h = isset($hist[$r['address']]) ? $hist[$r['address']] : null;
            $r['opened'] = $h ? $h['opened'] : null;
            $r['txCount'] = $h ? $h['count'] : null;
            $r['deposited'] = null;
            $r['vsHoldUsd'] = null;
            $r['vsHoldPct'] = null;
            $r['vsHoldWhy'] = $h ? $h['why'] : 'Not checked: only the ' . self::MAX_HISTORY . ' largest positions are traced to their opening.';
            if ($h && $h['inA'] !== null) {
                $pa = $px[$r['mintA']];
                $pb = $px[$r['mintB']];
                $holdUsd = $pa !== null && $pb !== null ? $h['inA'] * $pa + $h['inB'] * $pb : null;
                $r['deposited'] = array('a' => $h['inA'], 'b' => $h['inB'], 'usdNow' => $holdUsd);
                if ($holdUsd && $r['valueUsd'] !== null) {
                    $r['vsHoldUsd'] = $r['valueUsd'] - $holdUsd;
                    $r['vsHoldPct'] = $r['valueUsd'] / $holdUsd - 1;
                }
            }
            if ($r['valueUsd'] !== null) {
                $out['totals']['valueUsd'] += $r['valueUsd'];
            }
            $out['totals']['feesUsd'] += $r['feesUsd'] ?: 0;
            $out['totals']['perDayUsd'] += $r['perDayUsd'] ?: 0;
            $out['totals']['outOfRange'] += $r['liquidity'] > 0 && !$r['inRange'] ? 1 : 0;
        }
        unset($r);
        return $out;
    }

    /** Tokens held now, range, fees and the estimated daily fee income of one position. */
    private static function value($p, $pl, $px, $meta)
    {
        $L = $p['liquidity'];
        $sp = $pl['sqrtP'];
        $sa = pow(1.0001, $p['lo'] / 2);
        $sb = pow(1.0001, $p['hi'] / 2);
        if ($sp <= $sa) {
            $a = $L * ($sb - $sa) / ($sa * $sb);
            $b = 0;
        } elseif ($sp >= $sb) {
            $a = 0;
            $b = $L * ($sb - $sa);
        } else {
            $a = $L * ($sb - $sp) / ($sp * $sb);
            $b = $L * ($sp - $sa);
        }
        $fa = pow(10, $pl['decA']);
        $fb = pow(10, $pl['decB']);
        $a /= $fa;
        $b /= $fb;
        $scale = pow(10, $pl['decA'] - $pl['decB']);
        $price = $sp * $sp * $scale;
        $low = pow(1.0001, $p['lo']) * $scale;
        $high = pow(1.0001, $p['hi']) * $scale;
        $inRange = $pl['tick'] >= $p['lo'] && $pl['tick'] < $p['hi'];
        $pa = isset($px[$pl['mintA']]) ? $px[$pl['mintA']] : null;
        $pb = isset($px[$pl['mintB']]) ? $px[$pl['mintB']] : null;
        $value = $pa !== null && $pb !== null ? $a * $pa + $b * $pb : null;
        $feeA = $p['feeA'] / $fa;
        $feeB = $p['feeB'] / $fb;
        $fees = $pa !== null && $pb !== null ? $feeA * $pa + $feeB * $pb : null;
        $m = isset($meta[$p['pool']]) ? $meta[$p['pool']] : array();
        $vol = isset($m['vol24h']) ? $m['vol24h'] : null;
        // Share of the liquidity that is earning right now: only in-range positions earn, pro rata to liquidity.
        $share = $inRange && $pl['liquidity'] > 0 ? min(1, $L / $pl['liquidity']) : 0;
        $perDay = $vol !== null ? $vol * $pl['feeRate'] * $pl['lpShare'] * $share : null;
        $symA = isset($m['symbols'][$pl['mintA']]) ? $m['symbols'][$pl['mintA']] : self::sym($pl['mintA']);
        $symB = isset($m['symbols'][$pl['mintB']]) ? $m['symbols'][$pl['mintB']] : self::sym($pl['mintB']);
        return array(
            'dex' => $p['dex'], 'address' => $p['address'], 'nft' => $p['nft'], 'pool' => $p['pool'], 'pair' => $symA . '/' . $symB,
            'mintA' => $pl['mintA'], 'mintB' => $pl['mintB'], 'symA' => $symA, 'symB' => $symB,
            'liquidity' => $L, 'amountA' => $a, 'amountB' => $b, 'valueUsd' => $value,
            'price' => $price, 'low' => $low, 'high' => $high, 'inRange' => $L > 0 && $inRange,
            'toLow' => $price > 0 ? $low / $price - 1 : null, 'toHigh' => $price > 0 ? $high / $price - 1 : null,
            'feeRate' => $pl['feeRate'], 'lpShare' => $pl['lpShare'], 'feesA' => $feeA, 'feesB' => $feeB, 'feesUsd' => $fees,
            'poolShare' => $share, 'vol24h' => $vol, 'perDayUsd' => $perDay, 'aprNow' => $perDay !== null && $value ? $perDay * 365 / $value : null,
        );
    }

    /** getMultipleAccounts in batches of 100: address => {owner, data (raw bytes)}. */
    private static function accounts($addrs)
    {
        $out = array();
        foreach (array_chunk($addrs, 100) as $chunk) {
            $r = Rpc::call('getMultipleAccounts', array($chunk, array('encoding' => 'base64')), 30);
            foreach (isset($r['value']) ? $r['value'] : array() as $i => $a) {
                if ($a) {
                    $out[$chunk[$i]] = array('owner' => $a['owner'], 'data' => base64_decode($a['data'][0]));
                }
            }
        }
        return $out;
    }

    private static function pools($addrs)
    {
        $accs = self::accounts($addrs);
        $out = array();
        $cfgs = array();
        foreach ($accs as $addr => $a) {
            $d = $a['data'];
            if ($a['owner'] === self::ORCA && strlen($d) >= 261) {
                $out[$addr] = array('dex' => 'Orca', 'liquidity' => Sol::u128($d, 49), 'sqrtP' => Sol::u128($d, 65) / pow(2, 64), 'tick' => Sol::i32($d, 81),
                    'mintA' => Sol::pk($d, 101), 'vaultA' => Sol::pk($d, 133), 'mintB' => Sol::pk($d, 181), 'vaultB' => Sol::pk($d, 213),
                    // fee_rate is in millionths; protocol_fee_rate in basis points of the fee.
                    'feeRate' => Sol::u16($d, 45) / 1e6, 'lpShare' => 1 - Sol::u16($d, 47) / 1e4);
            } elseif ($a['owner'] === self::RAY && strlen($d) >= 273) {
                $out[$addr] = array('dex' => 'Raydium', 'liquidity' => Sol::u128($d, 237), 'sqrtP' => Sol::u128($d, 253) / pow(2, 64), 'tick' => Sol::i32($d, 269),
                    'mintA' => Sol::pk($d, 73), 'vaultA' => Sol::pk($d, 137), 'mintB' => Sol::pk($d, 105), 'vaultB' => Sol::pk($d, 169),
                    'decA' => Sol::u8($d, 233), 'decB' => Sol::u8($d, 234), 'config' => Sol::pk($d, 9));
                $cfgs[Sol::pk($d, 9)] = 1;
            }
        }
        // Raydium keeps the fee in the pool's config: trade fee in millionths, protocol and fund cuts in millionths of it.
        $cfg = $cfgs ? self::accounts(array_keys($cfgs)) : array();
        foreach ($out as &$p) {
            if ($p['dex'] === 'Raydium') {
                $c = isset($cfg[$p['config']]) ? $cfg[$p['config']]['data'] : '';
                $p['feeRate'] = strlen($c) >= 57 ? Sol::u32($c, 47) / 1e6 : 0;
                $p['lpShare'] = strlen($c) >= 57 ? max(0, 1 - (Sol::u32($c, 43) + Sol::u32($c, 53)) / 1e6) : 0;
            } else {
                $p['decA'] = Swap::decimals($p['mintA']);
                $p['decB'] = Swap::decimals($p['mintB']);
            }
        }
        unset($p);
        return $out;
    }

    /** CoinGecko pool data: 24 hour volume and the token symbols. */
    private static function poolMeta($addrs)
    {
        $out = array();
        foreach (array_chunk($addrs, 30) as $chunk) {
            $d = CG::get('/onchain/networks/solana/pools/multi/' . implode(',', $chunk), array('include' => 'base_token,quote_token'), 120);
            $syms = array();
            foreach (tt_get($d ? $d : array(), 'included', array()) as $t) {
                if (isset($t['attributes']['address'])) {
                    $syms[$t['attributes']['address']] = $t['attributes']['symbol'];
                }
            }
            foreach (tt_get($d ? $d : array(), 'data', array()) as $p) {
                $at = $p['attributes'];
                $out[$at['address']] = array('vol24h' => tt_num(tt_get($at, 'volume_usd.h24')), 'reserveUsd' => tt_num(tt_get($at, 'reserve_in_usd')), 'symbols' => $syms);
            }
        }
        return $out;
    }

    /** Parallel RPC calls, then one slow retry of the ones the public RPC refused (it rate limits bursts). */
    private static function many($calls)
    {
        $out = Rpc::many($calls, 3);
        foreach ($calls as $k => $c) {
            if ($out[$k] !== null) {
                continue;
            }
            usleep(400000);
            try {
                $out[$k] = Rpc::call($c[0], $c[1], 20);
            } catch (Exception $e) {
                $out[$k] = null;
            }
        }
        return $out;
    }

    private static function sym($mint)
    {
        if ($mint === MINT_SOL) {
            return 'SOL';
        }
        if ($mint === MINT_USDC) {
            return 'USDC';
        }
        return substr($mint, 0, 4);
    }

    /**
     * The opening transaction of each position: when it was opened and the tokens sent into the pool's vaults.
     * The comparison with holding is only made for positions untouched since opening; later deposits,
     * withdrawals or fee claims would make "what was put in" wrong.
     */
    private static function history($rows, $pools)
    {
        if (!$rows) {
            return array();
        }
        $calls = array();
        foreach ($rows as $r) {
            $calls[$r['address']] = array('getSignaturesForAddress', array($r['address'], array('limit' => 50)));
        }
        $sigs = self::many($calls);
        $txCalls = array();
        $out = array();
        foreach ($rows as $r) {
            $s = isset($sigs[$r['address']]) ? $sigs[$r['address']] : null;
            if (!is_array($s) || !$s) {
                $out[$r['address']] = array('opened' => null, 'count' => null, 'inA' => null, 'inB' => null, 'why' => 'Solana did not return the history of this position.');
                continue;
            }
            $s = array_values(array_filter($s, function ($x) { return $x['err'] === null; }));
            $first = end($s);
            $out[$r['address']] = array('opened' => isset($first['blockTime']) ? $first['blockTime'] : null, 'count' => count($s), 'inA' => null, 'inB' => null, 'why' => null);
            if (count($s) >= 50) {
                $out[$r['address']]['why'] = 'Changed more than 50 times since opening.';
            } elseif (count($s) > 1) {
                $out[$r['address']]['why'] = 'Changed ' . (count($s) - 1) . ' time' . (count($s) > 2 ? 's' : '') . ' since opening (added to, withdrawn from or fees claimed), so what was put in is no longer known.';
            } else {
                $txCalls[$r['address']] = array('getTransaction', array($first['signature'], array('encoding' => 'jsonParsed', 'maxSupportedTransactionVersion' => 1)));
            }
        }
        $txs = $txCalls ? self::many($txCalls) : array();
        foreach ($rows as $r) {
            if (!isset($txCalls[$r['address']])) {
                continue;
            }
            $tx = isset($txs[$r['address']]) ? $txs[$r['address']] : null;
            $pl = $pools[$r['pool']];
            if (!$tx) {
                $out[$r['address']]['why'] = 'Solana did not return the opening transaction.';
                continue;
            }
            $in = array($pl['vaultA'] => 0.0, $pl['vaultB'] => 0.0);
            $ixs = tt_get($tx, 'transaction.message.instructions', array());
            foreach (tt_get($tx, 'meta.innerInstructions', array()) as $g) {
                $ixs = array_merge($ixs, $g['instructions']);
            }
            foreach ($ixs as $ix) {
                $t = tt_get($ix, 'parsed.type');
                $info = tt_get($ix, 'parsed.info', array());
                if (($t === 'transfer' || $t === 'transferChecked') && isset($info['destination']) && isset($in[$info['destination']])) {
                    $amt = $t === 'transfer' ? $info['amount'] : tt_get($info, 'tokenAmount.amount');
                    $in[$info['destination']] += (float) $amt;
                }
            }
            $out[$r['address']]['inA'] = $in[$pl['vaultA']] / pow(10, $pl['decA']);
            $out[$r['address']]['inB'] = $in[$pl['vaultB']] / pow(10, $pl['decB']);
            if (!$out[$r['address']]['inA'] && !$out[$r['address']]['inB']) {
                $out[$r['address']]['inA'] = null;
                $out[$r['address']]['why'] = 'The opening transaction sent no tokens into the pool.';
            }
        }
        return $out;
    }
}
