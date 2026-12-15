<?php
// Wallet desk: what the bag is worth if sold now, and what past trades really cost.

class Wallet
{
    const AUDIT_PAGE = 30;

    public static $jitoTipAccounts = array(
        '96gYZGLnJYVFmbjzopPSU6QiEV5fGqZNyN9nmNhvrZU5', 'HFqU5x63VTqvQss8hp11i4wVV8bD44PvwucfZ2bU7gRe',
        'Cw8CFyM9FkoMi7K7Crf6HNQqf4uEMzpKw6QNghXLvLkY', 'ADaUMid9yfUytqMBgopwjb2DTLSokTSzL1zt6iGPaS49',
        'DfXygSm4jCyNCybVYYK6DwvWqjKee8pbDmJGcLWNDXjh', 'ADuUkR4vqLUMWXxW9gh6D6L8pMSawimctcNZ5pGwDcEt',
        'DttWaMuVvTiduZRnguLF7jNxTgiMBZ1hyAumKUiL2KRL', '3AVi9Tg9Uo68tJfuvoKvqKNWKkC5wPdSSdeBnizKZ6jT',
    );

    /** Paper value against exit value: every holding priced by a live Jupiter sell quote. */
    public static function holdings($addr)
    {
        $res = Cache::remember('wal:hold:' . $addr, 120, function () use ($addr) {
            $d = CG::get('/onchain/wallets/' . $addr . '/balances', array('networks' => 'solana', 'value_usd_min' => 1), 90);
            $bal = $d ? tt_get($d, 'data.attributes.balances', array()) : array();
            $stables = tt_stable_mints();
            $rows = array();
            foreach ($bal as $b) {
                if (isset($b['network']) && $b['network'] !== 'solana') {
                    continue;
                }
                $native = isset($b['token_type']) && $b['token_type'] === 'native';
                $mint = $native ? MINT_SOL : $b['address'];
                // SOL can sit in a wallet twice: as native SOL and as wrapped SOL (an SPL token). Both are SOL, but two
                // rows named SOL read as a mistake, so the wrapped one says what it is.
                $wrapped = !$native && $mint === MINT_SOL;
                $rows[] = array(
                    'mint' => $mint,
                    'symbol' => $wrapped ? 'wSOL' : $b['symbol'],
                    'name' => $wrapped ? 'Wrapped SOL' : $b['name'],
                    'native' => $native,
                    'wrapped' => $wrapped,
                    'decimals' => (int) $b['decimals'],
                    'raw' => $b['balance_raw'],
                    'balance' => (float) $b['balance'],
                    'priceUsd' => tt_num($b['price_usd']),
                    'valueUsd' => (float) tt_num($b['value_usd']),
                    'change24h' => tt_num(isset($b['h24_price_change_percentage']) ? $b['h24_price_change_percentage'] : null),
                    'reserveUsd' => tt_num(isset($b['total_reserve_in_usd']) ? $b['total_reserve_in_usd'] : null),
                    'stable' => isset($stables[$mint]),
                );
            }
            usort($rows, function ($a, $b) {
                return $b['valueUsd'] < $a['valueUsd'] ? -1 : ($b['valueUsd'] > $a['valueUsd'] ? 1 : 0);
            });
            $specs = array();
            $quoted = 0;
            foreach ($rows as $i => $r) {
                if ($r['stable'] || $quoted >= 15) {
                    continue;
                }
                $specs[$i] = array($r['mint'], MINT_USDC, $r['raw'], 100);
                $quoted++;
            }
            $q = Jup::quotes($specs, 60);
            $unquoted = 0;
            $total = 0.0;
            $exitTotal = 0.0;
            $quotedValue = 0.0;
            foreach ($rows as $i => &$r) {
                $total += $r['valueUsd'];
                if ($r['stable']) {
                    $r['exitUsd'] = $r['valueUsd'];
                    $r['toll'] = 0.0;
                    $r['status'] = 'cash';
                    $exitTotal += $r['valueUsd'];
                    $quotedValue += $r['valueUsd'];
                } elseif (isset($q[$i])) {
                    $quotedValue += $r['valueUsd'];
                    if ($q[$i]['ok']) {
                        $exit = (float) $q[$i]['q']['outAmount'] / 1000000;
                        $r['exitUsd'] = $exit;
                        $r['route'] = Jup::routeLabel($q[$i]['q']);
                        $r['status'] = 'quoted';
                        if ($exit > $r['valueUsd'] * 1.005) {
                            // Selling returns more than the listed value: the listed price lags the pool.
                            // Value the holding at what it sells for, so the exit toll is never negative.
                            $quotedValue += $exit - $r['valueUsd'];
                            $total += $exit - $r['valueUsd'];
                            $r['listedUsd'] = $r['valueUsd'];
                            $r['valueUsd'] = $exit;
                            $r['lag'] = true;
                        }
                        $r['toll'] = $r['valueUsd'] > 0 ? max(0.0, 1 - $exit / $r['valueUsd']) : null;
                        $exitTotal += $exit;
                    } elseif (Jup::noRoute($q[$i])) {
                        $r['exitUsd'] = 0.0;
                        $r['toll'] = 1.0;
                        $r['status'] = 'noroute';
                        $r['error'] = $q[$i]['error'];
                    } else {
                        // Rate limit or timeout: not measured, and not counted as a loss.
                        $quotedValue -= $r['valueUsd'];
                        $r['exitUsd'] = null;
                        $r['toll'] = null;
                        $r['status'] = 'unquoted';
                        $r['error'] = $q[$i]['error'];
                        $unquoted++;
                    }
                } else {
                    $r['status'] = 'skipped';
                    $r['exitUsd'] = null;
                    $r['toll'] = null;
                }
                unset($r['raw']);
            }
            unset($r);
            return array(
                'address' => $addr,
                'holdings' => $rows,
                'totalUsd' => $total,
                'quotedUsd' => $quotedValue,
                'exitUsd' => $exitTotal,
                'paperGapUsd' => $quotedValue - $exitTotal,
                'unquoted' => $unquoted,
                'updated' => time(),
            );
        });
        // A result with quotes Jupiter did not answer is shown once and not kept, so the next visit asks again.
        if (!empty($res['unquoted'])) {
            Cache::forget('wal:hold:' . $addr);
        }
        return $res;
    }

    /** All trade legs in the window, grouped into transactions. Up to 1,200 legs. */
    public static function trades($addr, $days)
    {
        $days = in_array((int) $days, array(7, 30), true) ? (int) $days : 30;
        return Cache::remember('wal:trades:' . $addr . ':' . $days, 900, function () use ($addr, $days) {
            $to = time() - 120;
            $from = $to - $days * 86400 + 300;
            $legs = array();
            $cursor = null;
            $truncated = false;
            for ($page = 0; $page < 4; $page++) {
                $params = array('from' => $from, 'to' => $to, 'per_page' => 300);
                if ($cursor) {
                    $params['cursor'] = $cursor;
                }
                $d = CG::get('/onchain/networks/solana/wallets/' . $addr . '/trades', $params, 900);
                if (!$d) {
                    break;
                }
                foreach ((isset($d['data']) ? $d['data'] : array()) as $rec) {
                    $t = Sandwich::parse($rec);
                    $t['pool'] = $rec['attributes']['pool_address'];
                    $t['dex'] = $rec['attributes']['pool_dex'];
                    $legs[] = $t;
                }
                $cursor = tt_get($d, 'meta.next_cursor');
                if (!$cursor) {
                    break;
                }
                if ($page === 3) {
                    $truncated = true;
                }
            }
            // Group legs by transaction.
            $txs = array();
            foreach ($legs as $l) {
                if ($l['anomalous']) {
                    continue;
                }
                $s = $l['sig'];
                if (!isset($txs[$s])) {
                    $txs[$s] = array('sig' => $s, 'ts' => $l['ts'], 'slot' => $l['slot'], 'legs' => array(), 'volumeUsd' => 0.0);
                }
                $txs[$s]['legs'][] = $l;
                $txs[$s]['volumeUsd'] = max($txs[$s]['volumeUsd'], $l['vol']);
            }
            $volume = 0.0;
            $tokens = array();
            foreach ($txs as &$t) {
                usort($t['legs'], array('Sandwich', 'cmp'));
                $first = $t['legs'][0];
                $last = $t['legs'][count($t['legs']) - 1];
                $t['in'] = $first['from'];
                $t['out'] = $last['to'];
                $volume += $t['volumeUsd'];
                foreach (array($t['in'], $t['out']) as $m) {
                    if ($m !== MINT_SOL && $m !== MINT_USDC && $m !== MINT_USDT) {
                        $tokens[$m] = (isset($tokens[$m]) ? $tokens[$m] : 0) + $t['volumeUsd'];
                    }
                }
            }
            unset($t);
            arsort($tokens);
            return array(
                'address' => $addr,
                'days' => $days,
                'from' => $from,
                'to' => $to,
                'legCount' => count($legs),
                'txCount' => count($txs),
                'volumeUsd' => $volume,
                'truncated' => $truncated,
                'topTokens' => array_slice($tokens, 0, 8, true),
                'txs' => array_values($txs),
            );
        });
    }

    public static function tradesSummary($addr, $days)
    {
        $t = self::trades($addr, $days);
        $sym = Wallet::symbols(array_keys($t['topTokens']));
        $top = array();
        foreach ($t['topTokens'] as $m => $v) {
            $top[] = array('mint' => $m, 'symbol' => isset($sym[$m]) ? $sym[$m] : null, 'volumeUsd' => $v);
        }
        $daily = array();
        foreach ($t['txs'] as $tx) {
            $day = gmdate('Y-m-d', $tx['ts']);
            if (!isset($daily[$day])) {
                $daily[$day] = array('n' => 0, 'v' => 0.0);
            }
            $daily[$day]['n']++;
            $daily[$day]['v'] += $tx['volumeUsd'];
        }
        ksort($daily);
        return array(
            'address' => $addr,
            'days' => $t['days'],
            'txCount' => $t['txCount'],
            'legCount' => $t['legCount'],
            'volumeUsd' => $t['volumeUsd'],
            'truncated' => $t['truncated'],
            'topTokens' => $top,
            'daily' => $daily,
            'pages' => (int) ceil($t['txCount'] / self::AUDIT_PAGE),
            'pageSize' => self::AUDIT_PAGE,
        );
    }

    /** Symbols for mints, from cached token lookups (one multi-token call). */
    public static function symbols($mints)
    {
        $out = array(MINT_SOL => 'SOL', MINT_USDC => 'USDC', MINT_USDT => 'USDT');
        $need = array();
        foreach ($mints as $m) {
            if (!isset($out[$m])) {
                $need[] = $m;
            }
        }
        $need = array_slice(array_values(array_unique($need)), 0, 30);
        if ($need) {
            sort($need);
            $d = CG::get('/onchain/networks/solana/tokens/multi/' . implode(',', $need), array(), 86400);
            foreach (($d && isset($d['data']) ? $d['data'] : array()) as $t) {
                $out[$t['attributes']['address']] = $t['attributes']['symbol'];
            }
        }
        return $out;
    }

    /**
     * Fill audit for one page of the wallet's largest transactions.
     * Each leg is checked against the same pool's trades in the 45 seconds before it.
     * $wait: seconds the network fee lookup may wait for the Solana node (see fees()).
     */
    public static function audit($addr, $days, $page, $wait = null)
    {
        $page = max(1, (int) $page);
        $all = self::trades($addr, $days);
        $pages = max(1, (int) ceil($all['txCount'] / self::AUDIT_PAGE));
        if ($page > $pages) {
            throw new UpstreamError('This wallet has ' . $pages . ' page' . ($pages > 1 ? 's' : '') . ' of trades to audit.', 422);
        }
        $key = 'wal:audit3:' . $addr . ':' . $all['days'] . ':' . $page;
        // A complete audit is kept for 30 minutes. One with network fees still missing is never kept: the next request
        // runs it again, and only the missing fees cost a call (the pool trades, symbols and found fees are cached).
        $hit = Cache::read($key);
        if ($hit && time() - $hit['t'] < 1800 && empty($hit['v']['summary']['feesMissingTx'])) {
            return $hit['v'];
        }
        $v = Wallet::runAudit($addr, $all, $page, $wait);
        if (empty($v['summary']['feesMissingTx'])) {
            Cache::put($key, $v, 2400);
        } elseif ($hit) {
            Cache::forget($key);
        }
        return $v;
    }

    public static function runAudit($addr, $all, $page, $wait = null)
    {
        $txs = $all['txs'];
        usort($txs, function ($a, $b) {
            return $b['volumeUsd'] < $a['volumeUsd'] ? -1 : ($b['volumeUsd'] > $a['volumeUsd'] ? 1 : 0);
        });
        $sel = array_slice($txs, ($page - 1) * self::AUDIT_PAGE, self::AUDIT_PAGE);

        // Build trade windows per pool, merging legs that are close in time.
        $legsByPool = array();
        foreach ($sel as $ti => $tx) {
            foreach ($tx['legs'] as $li => $l) {
                $legsByPool[$l['pool']][] = array($ti, $li, $l['ts']);
            }
        }
        $windows = array();
        foreach ($legsByPool as $pool => $items) {
            usort($items, function ($a, $b) {
                return $a[2] - $b[2];
            });
            $cur = null;
            foreach ($items as $it) {
                $s = $it[2] - 45;
                $e = $it[2] + 3;
                if ($cur && $s <= $cur['to'] && ($e - $cur['from']) <= 120) {
                    $cur['to'] = max($cur['to'], $e);
                    $cur['legs'][] = $it;
                } else {
                    if ($cur) {
                        $windows[] = $cur;
                    }
                    $cur = array('pool' => $pool, 'from' => $s, 'to' => $e, 'legs' => array($it));
                }
            }
            if ($cur) {
                $windows[] = $cur;
            }
        }
        $specs = array();
        foreach ($windows as $wi => $w) {
            $specs[$wi] = array('/onchain/networks/solana/pools/' . $w['pool'] . '/trades/range', array(
                'from' => $w['from'], 'to' => $w['to'], 'per_page' => 300, 'include_anomalous' => 'true',
            ), 30 * 86400);
        }
        $res = CG::many($specs, 8);

        // Benchmark every leg.
        $legResults = array();
        foreach ($windows as $wi => $w) {
            $recs = isset($res[$wi]['data']) ? $res[$wi]['data'] : array();
            $trades = array();
            foreach ($recs as $r) {
                $trades[] = Sandwich::parse($r);
            }
            $sands = Sandwich::find($trades);
            foreach ($w['legs'] as $it) {
                list($ti, $li) = $it;
                $legResults[$ti][$li] = self::benchmarkLeg($sel[$ti]['legs'][$li], $trades, $sands, $addr, !isset($res[$wi]));
            }
        }

        // Network fees and Jito tips, read from each transaction.
        $fees = self::fees(array_map(function ($t) {
            return $t['sig'];
        }, $sel), $wait);
        $solUsd = self::solPrice($all['txs']);

        $mints = array();
        foreach ($sel as $tx) {
            $mints[] = $tx['in'];
            $mints[] = $tx['out'];
        }
        $sym = self::symbols($mints);

        $out = array();
        $tot = array('volume' => 0.0, 'pool' => 0.0, 'sandwich' => 0.0, 'fees' => 0.0, 'tips' => 0.0, 'measuredVolume' => 0.0, 'sandwiched' => 0, 'extreme' => 0, 'unmeasured' => 0, 'better' => 0, 'feesMissing' => 0);
        $buckets = array();
        $dexes = array();
        foreach ($sel as $ti => $tx) {
            $poolCost = 0.0;
            $sandCost = 0.0;
            $measured = true;
            $legsOut = array();
            $extreme = false;
            foreach ($tx['legs'] as $li => $l) {
                $r = isset($legResults[$ti][$li]) ? $legResults[$ti][$li] : array('ok' => false, 'why' => 'No pool data.');
                $r['dex'] = $l['dex'];
                $r['pool'] = $l['pool'];
                $r['usd'] = round($l['vol'], 2);
                // For the second-by-second replay: the non-quote token, its USD fill price and the time.
                $quoteSide = in_array($l['to'], array(MINT_SOL, MINT_USDC, MINT_USDT), true);
                $r['token'] = $quoteSide ? $l['from'] : $l['to'];
                $r['fillUsd'] = $quoteSide ? $l['fromUsd'] : $l['toUsd'];
                $r['ts'] = $l['ts'];
                $legsOut[] = $r;
                if (!$r['ok']) {
                    $measured = false;
                    continue;
                }
                if (!empty($r['extreme'])) {
                    $extreme = true;
                    continue;
                }
                $poolCost += $r['costUsd'] - $r['sandwichUsd'];
                $sandCost += $r['sandwichUsd'];
            }
            $f = isset($fees[$tx['sig']]) ? $fees[$tx['sig']] : null;
            $feeUsd = $f ? $f['feeLamports'] / 1e9 * $solUsd : null;
            $tipUsd = $f ? $f['tipLamports'] / 1e9 * $solUsd : null;
            $row = array(
                'sig' => $tx['sig'],
                'ts' => $tx['ts'],
                'in' => $tx['in'],
                'out' => $tx['out'],
                'inSymbol' => isset($sym[$tx['in']]) ? $sym[$tx['in']] : null,
                'outSymbol' => isset($sym[$tx['out']]) ? $sym[$tx['out']] : null,
                'volumeUsd' => round($tx['volumeUsd'], 2),
                'legs' => $legsOut,
                'measured' => $measured && !$extreme,
                'extreme' => $extreme,
                'poolUsd' => round($poolCost, 4),
                'sandwichUsd' => round($sandCost, 4),
                'feeUsd' => $feeUsd !== null ? round($feeUsd, 4) : null,
                'tipUsd' => $tipUsd !== null ? round($tipUsd, 4) : null,
            );
            $row['tollUsd'] = round($poolCost + $sandCost + (float) $feeUsd + (float) $tipUsd, 4);
            $row['tollPct'] = $tx['volumeUsd'] > 0 ? $row['tollUsd'] / $tx['volumeUsd'] : null;
            $out[] = $row;

            $tot['volume'] += $tx['volumeUsd'];
            if ($feeUsd === null) {
                $tot['feesMissing']++;
            }
            $tot['fees'] += (float) $feeUsd;
            $tot['tips'] += (float) $tipUsd;
            if ($extreme) {
                $tot['extreme']++;
                continue;
            }
            if (!$measured) {
                $tot['unmeasured']++;
                continue;
            }
            $tot['measuredVolume'] += $tx['volumeUsd'];
            $tot['pool'] += $poolCost;
            $tot['sandwich'] += $sandCost;
            if ($sandCost > 0) {
                $tot['sandwiched']++;
            }
            if ($poolCost < 0) {
                $tot['better']++;
            }
            $b = self::bucket($tx['volumeUsd']);
            if (!isset($buckets[$b])) {
                $buckets[$b] = array('n' => 0, 'volume' => 0.0, 'cost' => 0.0);
            }
            $buckets[$b]['n']++;
            $buckets[$b]['volume'] += $tx['volumeUsd'];
            $buckets[$b]['cost'] += $poolCost + $sandCost;
            $dex = $tx['legs'][0]['dex'];
            if (!isset($dexes[$dex])) {
                $dexes[$dex] = array('n' => 0, 'volume' => 0.0, 'cost' => 0.0);
            }
            $dexes[$dex]['n']++;
            $dexes[$dex]['volume'] += $tx['volumeUsd'];
            $dexes[$dex]['cost'] += $poolCost + $sandCost;
        }
        $order = array('Under $100', '$100 to $1k', '$1k to $10k', '$10k and up');
        $bucketsOut = array();
        foreach ($order as $b) {
            if (isset($buckets[$b])) {
                $x = $buckets[$b];
                $bucketsOut[] = array('label' => $b, 'n' => $x['n'], 'volumeUsd' => round($x['volume'], 2), 'costUsd' => round($x['cost'], 2), 'bps' => $x['volume'] > 0 ? round($x['cost'] / $x['volume'] * 10000, 1) : null);
            }
        }
        $dexOut = array();
        foreach ($dexes as $k => $x) {
            $dexOut[] = array('dex' => $k, 'n' => $x['n'], 'volumeUsd' => round($x['volume'], 2), 'costUsd' => round($x['cost'], 2), 'bps' => $x['volume'] > 0 ? round($x['cost'] / $x['volume'] * 10000, 1) : null);
        }
        usort($dexOut, function ($a, $b) {
            return $b['volumeUsd'] < $a['volumeUsd'] ? -1 : 1;
        });
        $worst = $out;
        usort($worst, function ($a, $b) {
            return $b['tollUsd'] < $a['tollUsd'] ? -1 : ($b['tollUsd'] > $a['tollUsd'] ? 1 : 0);
        });
        $poolBps = $tot['measuredVolume'] > 0 ? ($tot['pool'] + $tot['sandwich']) / $tot['measuredVolume'] * 10000 : null;
        $totalToll = $tot['pool'] + $tot['sandwich'] + $tot['fees'] + $tot['tips'];

        $summary = array(
            'analyzedTx' => count($sel),
            'measuredTx' => count($sel) - $tot['unmeasured'] - $tot['extreme'],
            'unmeasuredTx' => $tot['unmeasured'],
            'extremeTx' => $tot['extreme'],
            'volumeUsd' => round($tot['volume'], 2),
            'measuredVolumeUsd' => round($tot['measuredVolume'], 2),
            'poolUsd' => round($tot['pool'], 2),
            'sandwichUsd' => round($tot['sandwich'], 2),
            'sandwichedTx' => $tot['sandwiched'],
            'betterThanMidTx' => $tot['better'],
            'feesMissingTx' => $tot['feesMissing'],
            'feesNote' => $tot['feesMissing'] ? 'Network fees found for ' . (count($sel) - $tot['feesMissing']) . ' of ' . count($sel) . ' swaps so far: the Solana node lets this site read only a few transactions every 10 seconds. Ask again in about 10 seconds for the rest.' : null,
            'feesUsd' => round($tot['fees'], 4),
            'tipsUsd' => round($tot['tips'], 4),
            'totalUsd' => round($totalToll, 2),
            'poolBps' => $poolBps !== null ? round($poolBps, 1) : null,
            'allTx' => $all['txCount'],
            'allVolumeUsd' => round($all['volumeUsd'], 2),
            'solUsd' => $solUsd,
        );
        return array(
            'address' => $addr,
            'days' => $all['days'],
            'page' => $page,
            'pages' => (int) ceil($all['txCount'] / self::AUDIT_PAGE),
            'summary' => $summary,
            'buckets' => $bucketsOut,
            'dexes' => array_slice($dexOut, 0, 8),
            'txs' => $out,
            'worst' => array_slice(array_map(function ($t) {
                return $t['sig'];
            }, $worst), 0, 5),
            'advice' => self::advice($summary, $bucketsOut, $dexOut),
            'windows' => count($windows),
            'updated' => time(),
        );
    }

    private static function bucket($usd)
    {
        if ($usd < 100) {
            return 'Under $100';
        }
        if ($usd < 1000) {
            return '$100 to $1k';
        }
        if ($usd < 10000) {
            return '$1k to $10k';
        }
        return '$10k and up';
    }

    /**
     * One leg against the pool's own trades just before it.
     * Price is "units of the token paid per unit of the token received" (Y per X).
     * Benchmark = midpoint of the latest same-direction and opposite-direction fills before the leg,
     * skipping the leg's own wallet and any sandwich front-run.
     */
    public static function benchmarkLeg($leg, $trades, $sands, $addr, $failed)
    {
        if ($failed) {
            return array('ok' => false, 'why' => 'Pool trades could not be loaded.');
        }
        $own = null;
        foreach ($trades as $t) {
            if ($t['sig'] === $leg['sig'] && $t['from'] === $leg['from'] && $t['to'] === $leg['to']) {
                $own = $t;
                break;
            }
        }
        if (!$own) {
            $own = $leg;
        }
        $sand = null;
        foreach ($sands as $s) {
            if ($s['victim']['sig'] === $leg['sig']) {
                $sand = $s;
                break;
            }
        }
        $X = $leg['to'];
        $Y = $leg['from'];
        $before = array();
        foreach ($trades as $t) {
            if ($t['sig'] === $leg['sig'] || $t['wallet'] === $addr) {
                continue;
            }
            // Only trades from earlier slots: the order inside the fill's own slot is unknown, so its neighbours
            // there (often the attacker's own legs) could be before or after it.
            if ($t['slot'] >= $own['slot']) {
                continue;
            }
            if ($t['ts'] < $own['ts'] - 60) {
                continue;
            }
            $before[] = $t;
        }
        usort($before, function ($a, $b) {
            return -Sandwich::cmp($a, $b);
        });
        $same = null;
        $opp = null;
        foreach ($before as $t) {
            if ($same === null && $t['from'] === $Y && $t['to'] === $X && $t['toAmt'] > 0) {
                $same = $t['fromAmt'] / $t['toAmt'];
            } elseif ($opp === null && $t['from'] === $X && $t['to'] === $Y && $t['fromAmt'] > 0) {
                $opp = $t['toAmt'] / $t['fromAmt'];
            }
            if ($same !== null && $opp !== null) {
                break;
            }
        }
        if ($same === null && $opp === null) {
            return array('ok' => false, 'why' => 'No other trade in this pool in the minute before.');
        }
        $method = ($same !== null && $opp !== null) ? 'mid' : 'last';
        $mid = $method === 'mid' ? ($same + $opp) / 2 : ($same !== null ? $same : $opp);
        if ($leg['toAmt'] <= 0 || $mid <= 0) {
            return array('ok' => false, 'why' => 'Empty fill.');
        }
        $fill = $leg['fromAmt'] / $leg['toAmt'];
        $costPct = $fill / $mid - 1;
        $overpayY = $leg['fromAmt'] - $leg['toAmt'] * $mid;
        $costUsd = $overpayY * $leg['fromUsd'];
        $sandUsd = $sand ? max(0.0, min($sand['profitUsd'], max(0.0, $costUsd))) : 0.0;
        return array(
            'ok' => true,
            'method' => $method,
            'costPct' => $costPct,
            'costUsd' => $costUsd,
            'sandwichUsd' => $sandUsd,
            'sandwich' => $sand ? array('attacker' => $sand['attacker'], 'profitUsd' => round($sand['profitUsd'], 4)) : null,
            'extreme' => abs($costPct) > 0.5,
            'peers' => count($before),
        );
    }

    /**
     * Fee and Jito tip per signature, from getTransaction. Cached for 30 days. The public Solana node answers only about
     * 10 of these calls per 10 seconds, so they are paced (Rpc::paced) and wait at most $wait seconds for their turns
     * (14 on the web, 45 from the command line): a request returns what it has by then, and the next one asks only for
     * the rest.
     */
    public static function fees($sigs, $wait = null)
    {
        $out = array();
        $need = array();
        foreach ($sigs as $s) {
            $hit = Cache::get('rpc:fee:' . $s, 30 * 86400);
            if ($hit !== null) {
                $out[$s] = $hit;
            } else {
                $need[$s] = array('getTransaction', array($s, array('encoding' => 'json', 'maxSupportedTransactionVersion' => 1, 'commitment' => 'confirmed')));
            }
        }
        if (!$need) {
            return $out;
        }
        if ($wait === null) {
            $wait = PHP_SAPI === 'cli' ? 45 : 14;
        }
        $res = Rpc::paced($need, microtime(true) + $wait);
        $tips = array_flip(self::$jitoTipAccounts);
        foreach ($res as $s => $r) {
            if (!$r || !isset($r['meta'])) {
                continue;
            }
            $keys = tt_get($r, 'transaction.message.accountKeys', array());
            $keys = array_merge($keys, tt_get($r, 'meta.loadedAddresses.writable', array()), tt_get($r, 'meta.loadedAddresses.readonly', array()));
            $pre = $r['meta']['preBalances'];
            $post = $r['meta']['postBalances'];
            $tip = 0;
            foreach ($keys as $i => $k) {
                if (isset($tips[$k]) && isset($pre[$i]) && isset($post[$i]) && $post[$i] > $pre[$i]) {
                    $tip += $post[$i] - $pre[$i];
                }
            }
            $v = array('feeLamports' => (int) $r['meta']['fee'], 'tipLamports' => $tip);
            Cache::put('rpc:fee:' . $s, $v, 31 * 86400);
            $out[$s] = $v;
        }
        return $out;
    }

    /** SOL price in USD, from the wallet's own SOL legs when possible. */
    public static function solPrice($txs)
    {
        $p = array();
        foreach ($txs as $tx) {
            foreach ($tx['legs'] as $l) {
                if ($l['from'] === MINT_SOL && $l['fromUsd'] > 0) {
                    $p[] = $l['fromUsd'];
                } elseif ($l['to'] === MINT_SOL && $l['toUsd'] > 0) {
                    $p[] = $l['toUsd'];
                }
            }
        }
        if ($p) {
            return round(tt_median($p), 4);
        }
        $d = CG::get('/simple/price', array('ids' => 'solana', 'vs_currencies' => 'usd'), 300);
        return $d ? (float) tt_get($d, 'solana.usd', 0) : 0.0;
    }

    /** Basis points in plain words: 23.1 bps reads 0.23%. */
    private static function pct($bps)
    {
        return number_format((float) $bps / 100, abs((float) $bps) < 10 ? 3 : 2) . '%';
    }

    /** GeckoTerminal's exchange id as people know it: "pancakeswap-v3-solana" reads "PancakeSwap V3". */
    public static function dexLabel($id)
    {
        $id = (string) $id;
        $known = array('raydium' => 'Raydium', 'raydium-clmm' => 'Raydium CLMM', 'raydium-cpmm' => 'Raydium CPMM', 'orca' => 'Orca', 'meteora' => 'Meteora',
            'meteora-dlmm' => 'Meteora DLMM', 'meteora-damm-v2' => 'Meteora DAMM V2', 'pump-fun' => 'Pump.fun', 'pumpswap' => 'PumpSwap',
            'pancakeswap-v3-solana' => 'PancakeSwap V3', 'lifinity-v2' => 'Lifinity V2', 'phoenix' => 'Phoenix', 'openbook' => 'OpenBook', 'fluxbeam' => 'FluxBeam');
        if ($id === '' || preg_match('/[A-Z ]/', $id)) {
            return $id;
        }
        if (isset($known[$id])) {
            return $known[$id];
        }
        $words = array();
        foreach (preg_split('/[-_]/', preg_replace('/-solana$/', '', $id)) as $w) {
            $words[] = preg_match('/^(v\d+|clmm|cpmm|dlmm|damm|amm|clob|dbc)$/i', $w) ? strtoupper($w) : ucfirst($w);
        }
        return implode(' ', $words);
    }

    private static function advice($s, $buckets, $dexes)
    {
        $a = array();
        if ($s['sandwichedTx'] > 0) {
            $a[] = $s['sandwichedTx'] . ' of your trades were sandwiched, costing about $' . number_format($s['sandwichUsd'], 2) . '. Bots size the attack to your slippage limit, so set slippage close to the quoted price impact instead of a flat 5% or 10%.';
        }
        if (count($buckets) >= 2) {
            $lo = $buckets[0];
            $hi = $buckets[count($buckets) - 1];
            if ($hi['bps'] !== null && $lo['bps'] !== null && $hi['bps'] > $lo['bps'] * 1.5 && $hi['bps'] > 30) {
                $a[] = 'Your cost rises with size: ' . self::pct($hi['bps']) . ' on trades ' . strtolower($hi['label']) . ' against ' . self::pct($lo['bps']) . ' ' . strtolower($lo['label']) . '. Splitting large orders or checking the exit size first would have saved most of it.';
            }
        }
        if ($s['feesUsd'] + $s['tipsUsd'] > 0 && $s['poolUsd'] > 0 && ($s['feesUsd'] + $s['tipsUsd']) > $s['poolUsd']) {
            $a[] = 'Priority fees and tips ($' . number_format($s['feesUsd'] + $s['tipsUsd'], 2) . ') cost you more than the pools did ($' . number_format($s['poolUsd'], 2) . '). On small trades, a lower priority fee setting saves more than a better route.';
        }
        foreach ($dexes as $d) {
            if ($d['n'] >= 3 && $d['bps'] !== null && $s['poolBps'] !== null && $d['bps'] > max(50, $s['poolBps'] * 2)) {
                $a[] = 'Trades that went through ' . self::dexLabel($d['dex']) . ' cost ' . self::pct($d['bps']) . ' on average, about twice your overall rate.';
                break;
            }
        }
        if (!$a && $s['poolBps'] !== null) {
            if ($s['poolBps'] <= 30) {
                $a[] = 'Your fills look clean: pools cost ' . self::pct($s['poolBps']) . ' of the money we could measure, and no sandwich in this set.';
            } else {
                $top = $dexes ? $dexes[0] : null;
                $a[] = 'No sandwich in this set, but pool fees and price impact still cost ' . self::pct($s['poolBps']) . ' of the money, about $' . number_format($s['poolUsd'] / max(1, $s['measuredTx']), 2) . ' per trade.' .
                    ($top ? ' Most of your volume went through ' . self::dexLabel($top['dex']) . ' at ' . self::pct($top['bps']) . '; check the toll board before trading thin pools.' : '');
            }
        }
        return $a;
    }
}
