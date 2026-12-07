<?php
// Trade parsing and same-slot sandwich detection on GeckoTerminal trade records.
//
// A likely sandwich: inside one Solana slot, wallet W trades Y for X and X for Y at a profit while another wallet
// trades Y for X at a price at least as bad as W's front. The order inside a slot is not in the records, so the
// prices, not the trade ids, show who went first.

class Sandwich
{
    public static function parse($rec)
    {
        $a = $rec['attributes'];
        $parts = explode('_', $rec['id']);
        $n = count($parts);
        return array(
            'id' => $rec['id'],
            'slot' => (int) $a['block_number'],
            'ix' => $n >= 3 ? (int) $parts[$n - 2] : 0,
            'ts' => strtotime($a['block_timestamp']),
            'sig' => $a['tx_hash'],
            'wallet' => $a['tx_from_address'],
            'from' => $a['from_token_address'],
            'to' => $a['to_token_address'],
            'fromAmt' => (float) $a['from_token_amount'],
            'toAmt' => (float) $a['to_token_amount'],
            'fromUsd' => (float) $a['price_from_in_usd'],
            'toUsd' => (float) $a['price_to_in_usd'],
            'vol' => (float) $a['volume_in_usd'],
            'kind' => isset($a['kind']) ? $a['kind'] : null,
            'anomalous' => !empty($a['is_anomalous']),
        );
    }

    public static function cmp($a, $b)
    {
        if ($a['slot'] !== $b['slot']) {
            return $a['slot'] < $b['slot'] ? -1 : 1;
        }
        if ($a['ix'] !== $b['ix']) {
            return $a['ix'] < $b['ix'] ? -1 : 1;
        }
        return strcmp($a['sig'], $b['sig']);
    }

    /** Attacker profit in USD for a front (a) and back (c) pair. */
    public static function profit($a, $c)
    {
        $xa = $a['toAmt'];      // X bought in front
        $xc = $c['fromAmt'];    // X sold in back
        if ($xa <= 0 || $xc <= 0) {
            return 0.0;
        }
        $q = min($xa, $xc);
        $costY = $q * ($a['fromAmt'] / $xa);
        $gotY = $q * ($c['toAmt'] / $xc);
        return ($gotY - $costY) * $a['fromUsd'];
    }

    /**
     * Finds sandwiches in a list of parsed trades from one pool.
     *
     * The order of transactions inside a slot is not in the trade records (the id carries the instruction index
     * inside each transaction, not the position in the block), so detection does not depend on order. Inside one
     * slot, a wallet that trades X for Y and Y for X at a profit is a candidate attacker; another wallet's trade in
     * the attacker's front direction at a price at least as bad as the attacker's front price is its victim. On an
     * AMM, price only moves that way if the front came first, so the prices carry the order the records lack.
     * Each attacker's profit is counted once per slot and split across its victims by volume.
     * Returns list of array(front, victim, back, attacker, profitUsd (victim's share), pairProfitUsd, victims).
     */
    public static function find($trades)
    {
        $bySlot = array();
        foreach ($trades as $t) {
            $bySlot[$t['slot']][] = $t;
        }
        $found = array();
        foreach ($bySlot as $slot => $list) {
            if (count($list) < 3) {
                continue;
            }
            $byWallet = array();
            foreach ($list as $t) {
                $byWallet[$t['wallet']][] = $t;
            }
            foreach ($byWallet as $w => $own) {
                if (count($own) < 2) {
                    continue;
                }
                // Try each direction as the front: all of the wallet's trades one way against all of them the other way.
                $dirs = array();
                foreach ($own as $t) {
                    $dirs[$t['from'] . '>' . $t['to']][] = $t;
                }
                foreach ($dirs as $key => $fronts) {
                    list($Y, $X) = explode('>', $key);
                    $backKey = $X . '>' . $Y;
                    if (!isset($dirs[$backKey])) {
                        continue;
                    }
                    $a = self::merge($fronts);
                    $c = self::merge($dirs[$backKey]);
                    $p = self::profit($a, $c);
                    if ($p <= 0) {
                        continue; // trading both ways at a loss is market making, not a sandwich
                    }
                    $frontPx = $a['toAmt'] > 0 ? $a['fromAmt'] / $a['toAmt'] : 0;
                    $victims = array();
                    foreach ($list as $b) {
                        if ($b['wallet'] === $w || $b['from'] !== $Y || $b['to'] !== $X || $b['toAmt'] <= 0) {
                            continue;
                        }
                        if ($b['fromAmt'] / $b['toAmt'] >= $frontPx * 0.9999) {
                            $victims[] = $b;
                        }
                    }
                    if (!$victims) {
                        continue;
                    }
                    $vv = 0.0;
                    foreach ($victims as $b) {
                        $vv += $b['vol'];
                    }
                    foreach ($victims as $b) {
                        $share = $vv > 0 ? $p * $b['vol'] / $vv : $p / count($victims);
                        if (!isset($found[$b['id']]) || $found[$b['id']]['profitUsd'] < $share) {
                            $found[$b['id']] = array('front' => $a, 'victim' => $b, 'back' => $c, 'attacker' => $w, 'profitUsd' => $share, 'pairProfitUsd' => $p, 'victims' => count($victims));
                        }
                    }
                }
            }
        }
        return array_values($found);
    }

    /** Several trades by one wallet in one direction, as a single trade (amounts summed). */
    private static function merge($ts)
    {
        $m = $ts[0];
        if (count($ts) === 1) {
            return $m;
        }
        $m['fromAmt'] = 0.0;
        $m['toAmt'] = 0.0;
        $m['vol'] = 0.0;
        foreach ($ts as $t) {
            $m['fromAmt'] += $t['fromAmt'];
            $m['toAmt'] += $t['toAmt'];
            $m['vol'] += $t['vol'];
        }
        return $m;
    }

    /** Summary of the latest trades in a pool: who trades, and what bots took. */
    public static function scanPool($records, $poolName)
    {
        $trades = array();
        foreach ($records as $r) {
            $trades[] = self::parse($r);
        }
        if (!$trades) {
            return array('trades' => 0);
        }
        $first = PHP_INT_MAX;
        $last = 0;
        $wallets = array();
        $vol = 0.0;
        $sizes = array();
        foreach ($trades as $t) {
            $first = min($first, $t['ts']);
            $last = max($last, $t['ts']);
            $wallets[$t['wallet']] = (isset($wallets[$t['wallet']]) ? $wallets[$t['wallet']] : 0) + 1;
            $vol += $t['vol'];
            $sizes[] = $t['vol'];
        }
        $sand = self::find($trades);
        $extracted = 0.0;
        $victimVol = 0.0;
        $list = array();
        foreach ($sand as $s) {
            $extracted += max(0, $s['profitUsd']);
            $victimVol += $s['victim']['vol'];
            $list[] = array(
                'time' => $s['victim']['ts'],
                'slot' => $s['victim']['slot'],
                'victim' => $s['victim']['wallet'],
                'victimUsd' => round($s['victim']['vol'], 2),
                'victimTx' => $s['victim']['sig'],
                'attacker' => $s['attacker'],
                'profitUsd' => round($s['profitUsd'], 4),
            );
        }
        usort($list, function ($a, $b) {
            return $b['time'] - $a['time'];
        });
        arsort($wallets);
        $busy = 0;
        $busyTrades = 0;
        foreach ($wallets as $w => $c) {
            if ($c >= 10) {
                $busy++;
                $busyTrades += $c;
            }
        }
        return array(
            'pool' => $poolName,
            'trades' => count($trades),
            'from' => $first,
            'to' => $last,
            'minutes' => max(1, round(($last - $first) / 60, 1)),
            'wallets' => count($wallets),
            'volumeUsd' => round($vol, 2),
            'medianTradeUsd' => round(tt_median($sizes), 2),
            'busyWallets' => $busy,
            'busyShare' => count($trades) ? round($busyTrades / count($trades), 4) : 0,
            'sandwiches' => count($sand),
            'extractedUsd' => round($extracted, 2),
            'victimVolumeUsd' => round($victimVol, 2),
            'list' => array_slice($list, 0, 12),
        );
    }
}
