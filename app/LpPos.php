<?php
/**
 * A wallet's concentrated liquidity positions on Orca Whirlpools, Raydium CLMM and Meteora DLMM, read from the chain.
 *
 * Orca and Raydium: each position is an NFT; the position account sits at the program address ["position", nft
 * mint]. Its liquidity and tick range, with the pool's current price, give the tokens it holds now (standard
 * concentrated liquidity math). Meteora DLMM: positions are PositionV2 accounts that name their owner, holding a
 * liquidity share in each bin of their range; the tokens are each share of its bin's amounts, read from the pool's
 * bin arrays. CoinGecko prices them and gives the pool's 24 hour volume, so the fees a position earns per day
 * at today's volume can be estimated from its share of the active liquidity. The opening transaction gives what
 * was put in, so value now can be compared with simply holding those tokens.
 */
class LpPos
{
    const ORCA = 'whirLbMiicVdio4qvUfM5KAg6Ct8VwpYzGff3uctyCc';
    const RAY = 'CAMMCzo5YL8w4VFF8KVHrK22GGUsp5VTaW7grrKgrWqK';
    const DLMM = 'LBUZKhRxPF3XUpBCjp4YzTKgLccjZhTSDM9YuVaPwxo';
    /** Anchor discriminator of a DLMM PositionV2 account (sha256("account:PositionV2"), first 8 bytes). */
    const DLMM_POSITION = '75b0d4c7f5b485b6';
    const MAX_DLMM = 50;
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
        return Cache::remember('lppos:v2:' . $owner, 120, function () use ($owner) {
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
        // Meteora DLMM positions are not NFTs: they are PositionV2 accounts with the owner's address at offset 40.
        $dlmm = self::dlmmPositions($owner);
        $pos = array_merge($pos, $dlmm);
        $out = array('owner' => $owner, 'nftsScanned' => count($nfts), 'dlmmScanned' => count($dlmm), 'positions' => array(), 'updated' => time(),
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
        $bins = self::dlmmBins($pos, $pools);

        foreach ($pos as $p) {
            if (!isset($pools[$p['pool']])) {
                continue;
            }
            $pl = $pools[$p['pool']];
            $row = $p['dex'] === 'Meteora' ? self::dlmmValue($p, $pl, $px, $meta, $bins) : self::value($p, $pl, $px, $meta);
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
            // Ticks at the protocol limits (+-443636): the position covers every price and never leaves its range.
            'fullRange' => $p['lo'] <= -443000 && $p['hi'] >= 443000,
            'toLow' => $price > 0 ? $low / $price - 1 : null, 'toHigh' => $price > 0 ? $high / $price - 1 : null,
            'feeRate' => $pl['feeRate'], 'lpShare' => $pl['lpShare'], 'feesA' => $feeA, 'feesB' => $feeB, 'feesUsd' => $fees,
            'poolShare' => $share, 'vol24h' => $vol, 'perDayUsd' => $perDay, 'aprNow' => $perDay !== null && $value ? $perDay * 365 / $value : null,
        );
    }

    /**
     * The wallet's Meteora DLMM positions: PositionV2 accounts of the DLMM program whose owner field (offset 40) is the
     * wallet. Layout: pool at 8, owner at 40, a u128 liquidity share for each of the first 70 bins from 72, the lowest
     * and highest bin id at 7912 and 7916; a position wider than 70 bins carries 112 more bytes per extra bin after
     * byte 8120, each starting with that bin's share.
     */
    private static function dlmmPositions($owner)
    {
        $r = Rpc::call('getProgramAccounts', array(self::DLMM, array('encoding' => 'base64', 'filters' => array(
            array('memcmp' => array('offset' => 0, 'bytes' => Sol::b58encode(hex2bin(self::DLMM_POSITION)))),
            array('memcmp' => array('offset' => 40, 'bytes' => $owner)),
        ))), 30);
        $out = array();
        foreach (array_slice(is_array($r) ? $r : array(), 0, self::MAX_DLMM) as $a) {
            $d = base64_decode($a['account']['data'][0]);
            if (strlen($d) < 8120 || Sol::pk($d, 40) !== $owner) {
                continue;
            }
            $lo = Sol::i32($d, 7912);
            $hi = Sol::i32($d, 7916);
            $width = $hi - $lo + 1;
            if ($width < 1 || $width > 1400 || strlen($d) < 8120 + max(0, $width - 70) * 112) {
                continue;
            }
            $shares = array();
            $total = 0.0;
            for ($i = 0; $i < $width; $i++) {
                $s = Sol::u128($d, $i < 70 ? 72 + $i * 16 : 8120 + ($i - 70) * 112);
                if ($s > 0) {
                    $shares[$lo + $i] = $s;
                    $total += $s;
                }
            }
            $out[] = array('dex' => 'Meteora', 'program' => self::DLMM, 'address' => $a['pubkey'], 'nft' => null, 'pool' => Sol::pk($d, 8),
                'liquidity' => $total, 'lo' => $lo, 'hi' => $hi, 'shares' => $shares);
        }
        return $out;
    }

    /**
     * Bins of the DLMM pools that the positions and each pool's active bin touch: pool => bin id => amounts and
     * liquidity supply. A bin array holds 70 bins at the program address ["bin_array", pool, index as i64 LE];
     * each bin is 144 bytes from byte 56: amount x (u64), amount y (u64), price (u128), liquidity supply (u128), ...
     */
    private static function dlmmBins($pos, $pools)
    {
        $want = array();
        foreach ($pos as $p) {
            if ($p['dex'] !== 'Meteora' || !isset($pools[$p['pool']])) {
                continue;
            }
            $ids = array_keys($p['shares']);
            $ids[] = $pools[$p['pool']]['active'];
            foreach ($ids as $b) {
                $k = (int) floor($b / 70);
                $want[$p['pool'] . ':' . $k] = array($p['pool'], $k);
            }
        }
        $addr = array();
        foreach ($want as $key => $w) {
            $addr[$key] = Sol::pda(array('bin_array', Sol::b58decode($w[0]), pack('P', $w[1])), self::DLMM);
        }
        $accs = $addr ? self::accounts(array_values($addr)) : array();
        $out = array();
        foreach ($want as $key => $w) {
            $a = isset($accs[$addr[$key]]) ? $accs[$addr[$key]] : null;
            if (!$a || $a['owner'] !== self::DLMM || strlen($a['data']) < 56 + 70 * 144 || Sol::pk($a['data'], 24) !== $w[0]) {
                continue;
            }
            $d = $a['data'];
            for ($j = 0; $j < 70; $j++) {
                $o = 56 + $j * 144;
                $out[$w[0]][$w[1] * 70 + $j] = array('x' => Sol::u64($d, $o), 'y' => Sol::u64($d, $o + 8), 'supply' => Sol::u128($d, $o + 32));
            }
        }
        return $out;
    }

    /**
     * A DLMM position's tokens (its share of each bin's amounts), range and estimated daily fees. Prices: a bin's
     * price is (1 + bin step / 10,000) ^ bin id, in token units. Earning now uses the position's share of the active
     * bin, at the pool's base fee (the variable fee that volatility adds is not counted, so this is a floor).
     */
    private static function dlmmValue($p, $pl, $px, $meta, $bins)
    {
        $pb = isset($bins[$p['pool']]) ? $bins[$p['pool']] : array();
        $a = 0.0;
        $b = 0.0;
        $missing = 0;
        foreach ($p['shares'] as $id => $s) {
            if (empty($pb[$id]) || $pb[$id]['supply'] <= 0) {
                $missing++;
                continue;
            }
            $a += $pb[$id]['x'] * $s / $pb[$id]['supply'];
            $b += $pb[$id]['y'] * $s / $pb[$id]['supply'];
        }
        $a /= pow(10, $pl['decA']);
        $b /= pow(10, $pl['decB']);
        $base = 1 + $pl['binStep'] / 10000;
        $scale = pow(10, $pl['decA'] - $pl['decB']);
        $price = pow($base, $pl['active']) * $scale;
        $low = pow($base, $p['lo']) * $scale;
        $high = pow($base, $p['hi']) * $scale;
        $inRange = $p['liquidity'] > 0 && $pl['active'] >= $p['lo'] && $pl['active'] <= $p['hi'];
        $act = isset($pb[$pl['active']]) ? $pb[$pl['active']] : null;
        $share = $inRange && $act && $act['supply'] > 0 && isset($p['shares'][$pl['active']]) ? min(1, $p['shares'][$pl['active']] / $act['supply']) : 0;
        $pa = isset($px[$pl['mintA']]) ? $px[$pl['mintA']] : null;
        $pbx = isset($px[$pl['mintB']]) ? $px[$pl['mintB']] : null;
        $value = $pa !== null && $pbx !== null && !$missing ? $a * $pa + $b * $pbx : null;
        $m = isset($meta[$p['pool']]) ? $meta[$p['pool']] : array();
        $vol = isset($m['vol24h']) ? $m['vol24h'] : null;
        $perDay = $vol !== null ? $vol * $pl['feeRate'] * $pl['lpShare'] * $share : null;
        $symA = isset($m['symbols'][$pl['mintA']]) ? $m['symbols'][$pl['mintA']] : self::sym($pl['mintA']);
        $symB = isset($m['symbols'][$pl['mintB']]) ? $m['symbols'][$pl['mintB']] : self::sym($pl['mintB']);
        return array(
            'dex' => 'Meteora', 'address' => $p['address'], 'nft' => null, 'pool' => $p['pool'], 'pair' => $symA . '/' . $symB,
            'mintA' => $pl['mintA'], 'mintB' => $pl['mintB'], 'symA' => $symA, 'symB' => $symB,
            'liquidity' => $p['liquidity'], 'amountA' => $a, 'amountB' => $b, 'valueUsd' => $value,
            'price' => $price, 'low' => $low, 'high' => $high, 'inRange' => $inRange, 'fullRange' => false,
            'toLow' => $price > 0 ? $low / $price - 1 : null, 'toHigh' => $price > 0 ? $high / $price - 1 : null,
            'feeRate' => $pl['feeRate'], 'lpShare' => $pl['lpShare'], 'feesA' => null, 'feesB' => null, 'feesUsd' => null,
            'poolShare' => $share, 'vol24h' => $vol, 'perDayUsd' => $perDay, 'aprNow' => $perDay !== null && $value ? $perDay * 365 / $value : null,
            'binStep' => $pl['binStep'], 'activeBin' => $pl['active'], 'lowBin' => $p['lo'], 'highBin' => $p['hi'], 'bins' => count($p['shares']), 'binsMissing' => $missing,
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
            } elseif ($a['owner'] === self::DLMM && strlen($d) >= 216) {
                // Meteora DLMM pool (LbPair): active bin at 76, bin step at 80, mints at 88 and 120, reserves at 152 and
                // 184. Base fee = base factor (8) x bin step x 10 x 10^power factor (34) / 1e9; the protocol takes
                // protocol share (32) basis points of it.
                $out[$addr] = array('dex' => 'Meteora', 'active' => Sol::i32($d, 76), 'binStep' => Sol::u16($d, 80),
                    'mintA' => Sol::pk($d, 88), 'mintB' => Sol::pk($d, 120), 'vaultA' => Sol::pk($d, 152), 'vaultB' => Sol::pk($d, 184),
                    'feeRate' => Sol::u16($d, 8) * Sol::u16($d, 80) * 10 * pow(10, Sol::u8($d, 34)) / 1e9, 'lpShare' => max(0, 1 - Sol::u16($d, 32) / 1e4));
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
