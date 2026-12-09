<?php
// Token scan: the dense check traders expect from a Telegram bot, with every number sourced.
// Who launched it and what they still hold, what the first 70 buyers did since, who holds the most and how new those
// wallets are, how it trades this hour, its all-time high, and the safety switches on the mint.
// CoinGecko: token, token info (developer, GT Score, socials, holder spread), pools, top holders, top traders,
// pool trades by time range, OHLCV, trending pools and the coin profile. Solana RPC: the mint, token accounts,
// SOL balances and wallet age.

class Scan
{
    const FIRST = 70;

    public static function token($mint)
    {
        return Cache::remember('scan:v3:' . $mint, 120, function () use ($mint) {
            return Scan::build($mint);
        });
    }

    public static function build($mint)
    {
        $ov = Token::overview($mint);
        if (empty($ov['found'])) {
            return array('found' => false);
        }
        $tk = $ov['token'];
        $r = CG::many(array(
            'tok' => array('/onchain/networks/solana/tokens/' . $mint, array('include' => 'top_pools'), 120),
            'info' => array('/onchain/networks/solana/tokens/' . $mint . '/info', array(), 1800),
            'pools' => array('/onchain/networks/solana/tokens/' . $mint . '/pools', array('include' => 'base_token,quote_token,dex', 'page' => 1), 180),
            'holders' => array('/onchain/networks/solana/tokens/' . $mint . '/top_holders', array('holders' => 20), 300),
            'traders' => array('/onchain/networks/solana/tokens/' . $mint . '/top_traders', array('traders' => 50), 300),
            'trend' => array('/onchain/networks/solana/trending_pools', array('duration' => '1h', 'include' => 'base_token', 'page' => 1), 300),
        ), 6);
        $ta = tt_get($r, 'tok.data.attributes', array());
        $ia = tt_get($r, 'info.data.attributes', array());
        $mi = $ov['mint'];
        $notes = array();

        // Pools with their DEX names and full attributes (5 minute to 24 hour windows).
        $dexName = array();
        foreach (tt_get($r, 'pools.included', array()) as $inc) {
            if ($inc['type'] === 'dex') {
                $dexName[$inc['id']] = $inc['attributes']['name'];
            }
        }
        $pools = array();
        foreach (tt_get($r, 'pools.data', array()) as $p) {
            $pa = $p['attributes'];
            $dexId = tt_get($p, 'relationships.dex.data.id', '');
            $pools[$pa['address']] = array(
                'address' => $pa['address'],
                'dexId' => $dexId,
                'dex' => isset($dexName[$dexId]) ? $dexName[$dexId] : $dexId,
                'created' => !empty($pa['pool_created_at']) ? strtotime($pa['pool_created_at']) : null,
                'a' => $pa,
            );
        }
        $launch = null;
        foreach ($pools as $p) {
            if ($p['created'] && ($launch === null || $p['created'] < $launch['created'])) {
                $launch = $p;
            }
        }
        $main = $ov['topPool'] && isset($pools[$ov['topPool']]) ? $pools[$ov['topPool']] : $launch;
        $ma = $main ? $main['a'] : array();

        // Launch: the launchpad, its graduation and where it moved.
        $lp = !empty($tk['launchpad']) ? $tk['launchpad'] : (isset($ia['launchpad_details']) ? $ia['launchpad_details'] : null);
        $migratedTo = null;
        if ($lp && !empty($lp['migrated_destination_pool_address']) && isset($pools[$lp['migrated_destination_pool_address']])) {
            $migratedTo = $pools[$lp['migrated_destination_pool_address']]['dex'];
        }
        $launchOut = array(
            'createdAt' => $launch ? $launch['created'] : $ov['firstPoolAt'],
            'pad' => $lp && $launch ? self::padName($launch['dexId'], $launch['dex']) : null,
            'graduated' => $lp ? !empty($lp['completed']) : null,
            'progress' => $lp && isset($lp['graduation_percentage']) ? (float) $lp['graduation_percentage'] : null,
            'graduatedAt' => $lp && !empty($lp['completed_at']) ? strtotime($lp['completed_at']) : null,
            'migratedTo' => $migratedTo,
            'launchPool' => $launch ? $launch['address'] : null,
            'launchDex' => $launch ? $launch['dex'] : null,
        );

        // Market now: price moves from the main pool, trades and volume summed over the token's pools.
        $chg = array();
        foreach (array('m5', 'h1', 'h6', 'h24') as $w) {
            $v = tt_num(tt_get($ma, 'price_change_percentage.' . $w));
            $chg[$w] = $v === null ? null : $v / 100;
        }
        $tx = array();
        foreach (array('m5', 'h1', 'h24') as $w) {
            $b = 0;
            $s = 0;
            $vol = 0.0;
            foreach ($pools as $p) {
                $b += (int) tt_get($p['a'], 'transactions.' . $w . '.buys', 0);
                $s += (int) tt_get($p['a'], 'transactions.' . $w . '.sells', 0);
                $vol += (float) tt_num(tt_get($p['a'], 'volume_usd.' . $w));
            }
            $tx[$w] = array('buys' => $b, 'sells' => $s, 'volumeUsd' => round($vol, 2));
        }
        $supply = tt_num(isset($ta['normalized_total_supply']) ? $ta['normalized_total_supply'] : null);
        if (!$supply && $mi && !empty($mi['isMint'])) {
            $supply = (float) $mi['supply'] / pow(10, $mi['decimals']);
        }
        $mc = $tk['mcapUsd'] ? $tk['mcapUsd'] : $tk['fdvUsd'];

        $ath = null;
        try {
            $ath = self::ath($mint, $tk, $launch, $main, $supply, $mc);
        } catch (Exception $e) {
            $notes[] = 'All-time high: ' . $e->getMessage();
        }

        // Safety switches.
        $ext = array();
        if ($mi && !empty($mi['ext'])) {
            $x = $mi['ext'];
            if (isset($x['permanentDelegate'])) {
                $ext[] = 'Issuer can move your tokens';
            }
            if (isset($x['transferFee']) && $x['transferFee']['bps'] > 0) {
                $ext[] = 'Transfer tax ' . rtrim(rtrim(number_format($x['transferFee']['bps'] / 100, 2), '0'), '.') . '%';
            }
            if (isset($x['transferHook']) && $x['transferHook']['programId']) {
                $ext[] = 'Transfer hook can block sells';
            }
            if (isset($x['pausable'])) {
                $ext[] = $x['pausable']['paused'] ? 'Transfers are paused' : 'Issuer can pause transfers';
            }
            if (isset($x['defaultAccountState']) && $x['defaultAccountState']['state'] === 'frozen') {
                $ext[] = 'New wallets start frozen';
            }
        }
        $hp = isset($ia['is_honeypot']) ? $ia['is_honeypot'] : null;
        $security = array(
            'mintOff' => $mi && !empty($mi['isMint']) ? $mi['mintAuthority'] === null : (isset($ia['mint_authority']) ? $ia['mint_authority'] === 'no' : null),
            'freezeOff' => $mi && !empty($mi['isMint']) ? $mi['freezeAuthority'] === null : (isset($ia['freeze_authority']) ? $ia['freeze_authority'] === 'no' : null),
            'honeypot' => $hp === true || $hp === 'yes' ? 'yes' : ($hp === false || $hp === 'no' ? 'no' : 'unknown'),
            'lpLockedPct' => tt_num(tt_get($ma, 'locked_liquidity_percentage')),
            'gtScore' => isset($ia['gt_score']) ? (int) round((float) $ia['gt_score']) : null,
            'gtDetails' => isset($ia['gt_score_details']) ? $ia['gt_score_details'] : null,
            'gtVerified' => !empty($ia['gt_verified']),
            'token2022' => $mi && !empty($mi['isMint']) ? $mi['program'] === 'token-2022' : null,
            'extensions' => $ext,
        );

        // Holders: CoinGecko's top 20 with labels. Labelled accounts are pools and exchanges, not people. CoinGecko's
        // snapshot can be hours old on a new token, so each wallet's balance is read on-chain now and the list re-sorted.
        $top = array();
        $labelled = array();
        $people = array();
        foreach (tt_get($r, 'holders.data.attributes.holders', array()) as $h) {
            $row = array('address' => $h['address'], 'pct' => round((float) $h['percentage'], 2), 'label' => !empty($h['label']) ? $h['label'] : null);
            if ($row['label'] !== null || isset($pools[$h['address']])) {
                $labelled[] = $row;
            } else {
                $people[] = $row;
            }
        }
        $source = 'coingecko';
        if (!$people && !$labelled && $supply && $mi && !empty($mi['isMint']) && strpos(Rpc::url(), 'api.mainnet-beta.solana.com') === false) {
            // CoinGecko lists holders some minutes after a launch: until then, read the largest accounts from Solana.
            // (The public node refuses this call, so it is only made through a private RPC URL.)
            try {
                list($people, $labelled) = self::chainHolders($mint, $supply, $pools);
                $source = 'solana';
            } catch (Exception $e) {
                $notes[] = 'Holders: ' . $e->getMessage();
            }
        }
        $live = $source === 'solana';
        if ($people && $source === 'coingecko' && $supply && $mi && !empty($mi['isMint'])) {
            try {
                $people = self::liveShares($people, $mint, $mi, $supply);
                $live = true;
            } catch (Exception $e) {
                $notes[] = 'Holder balances: ' . $e->getMessage();
            }
        }
        $top = array_slice($people, 0, 10);
        $fresh = null;
        if ($top) {
            try {
                $fresh = self::fresh(array_column($top, 'address'));
            } catch (Exception $e) {
                $notes[] = 'Wallet age: ' . $e->getMessage();
            }
        }
        $dist = isset($ia['holders']) ? $ia['holders'] : array();
        $holders = array(
            'count' => isset($dist['count']) ? (int) $dist['count'] : null,
            'top10Pct' => tt_num(tt_get($dist, 'distribution_percentage.top_10')),
            'top10PeoplePct' => $top ? round(array_sum(array_column($top, 'pct')), 2) : null,
            'top' => $top,
            'labelled' => $labelled,
            'labelledPct' => round(array_sum(array_column($labelled, 'pct')), 2),
            'fresh' => $fresh,
            'live' => $live,
            'source' => $source,
            'updatedAt' => ($u = tt_get($r, 'holders.data.attributes.last_updated_at')) ? strtotime($u) : null,
        );

        // The developer and the first 70 buyers.
        $devAddr = !empty($ia['developer_address']) ? $ia['developer_address'] : null;
        $dev = $devAddr ? array(
            'address' => $devAddr,
            'holdingPct' => tt_num(isset($ia['developer_holding_percentage']) ? $ia['developer_holding_percentage'] : null),
            'sol' => null, 'boughtPct' => null, 'status' => null,
        ) : null;
        $buyers = null;
        if ($launch && $launch['created'] && time() - $launch['created'] <= 30 * 86400 && $supply) {
            try {
                $buyers = self::firstBuyers($mint, $launch, $devAddr, $supply, $mi);
            } catch (Exception $e) {
                $notes[] = 'First buyers: ' . $e->getMessage();
            }
        }
        if ($dev) {
            if ($buyers && isset($buyers['dev'])) {
                $dev['boughtPct'] = $buyers['dev']['boughtPct'];
                $dev['status'] = $buyers['dev']['status'];
                if ($dev['holdingPct'] === null) {
                    $dev['holdingPct'] = $buyers['dev']['nowPct'];
                }
                unset($buyers['dev']);
            }
            try {
                $bal = Rpc::call('getBalance', array($devAddr), 8);
                $dev['sol'] = isset($bal['value']) ? $bal['value'] / 1e9 : null;
            } catch (Exception $e) {
                $dev['sol'] = null;
            }
        }

        // Still no holder list (a token minutes old, on the public node): rank the wallets that traded it by what
        // each holds now on Solana.
        if (!$holders['top'] && $supply && $mi && !empty($mi['isMint'])) {
            try {
                $tw = self::traderHolders($mint, $mi, $supply, $buyers, $devAddr, $pools);
                if ($tw) {
                    $holders['top'] = $tw;
                    $holders['top10PeoplePct'] = round(array_sum(array_column($tw, 'pct')), 2);
                    $holders['source'] = 'traders';
                    $holders['live'] = true;
                    try {
                        $holders['fresh'] = self::fresh(array_column($tw, 'address'));
                    } catch (Exception $e) {
                        $notes[] = 'Wallet age: ' . $e->getMessage();
                    }
                }
            } catch (Exception $e) {
                $notes[] = 'Holders: ' . $e->getMessage();
            }
        }

        // Top traders by profit, from CoinGecko.
        $traders = null;
        $trs = tt_get($r, 'traders.data.attributes.traders', array());
        if ($trs) {
            // The list is sorted by profit, so it describes the winners: how much they took out and how many still hold.
            $pnl = array();
            $realized = 0.0;
            $holding = 0;
            foreach ($trs as $t) {
                $pnl[] = (float) $t['realized_pnl_usd'] + (float) $t['unrealized_pnl_usd'];
                $realized += (float) $t['realized_pnl_usd'];
                if ((float) $t['token_balance'] > 0) {
                    $holding++;
                }
            }
            $traders = array(
                'n' => count($trs),
                'bestUsd' => round(max($pnl), 2),
                'realizedUsd' => round($realized, 2),
                'holding' => $holding,
            );
        }

        $rank = null;
        $i = 0;
        foreach (tt_get($r, 'trend.data', array()) as $p) {
            $i++;
            if (tt_get($p, 'relationships.base_token.data.id') === 'solana_' . $mint) {
                $rank = $i;
                break;
            }
        }

        return array(
            'found' => true,
            'mint' => $mint,
            'symbol' => $tk['symbol'],
            'name' => $mint === MINT_SOL ? 'Solana' : $tk['name'],
            'image' => $tk['image'],
            'priceUsd' => $tk['priceUsd'],
            'change' => $chg,
            'mcapUsd' => $mc,
            'isFdv' => !$tk['mcapUsd'],
            'fdvUsd' => $tk['fdvUsd'],
            'liquidityUsd' => $ov['credibleLiquidityUsd'],
            'volume24h' => $tk['volume24h'],
            'trades' => $tx,
            'supply' => $supply,
            'mainPool' => $main ? $main['address'] : null,
            'mainPoolName' => $ov['topPoolName'],
            'launch' => $launchOut,
            'ath' => $ath,
            'security' => $security,
            'dev' => $dev,
            'holders' => $holders,
            'buyers' => $buyers,
            'traders' => $traders,
            'trendingRank' => $rank,
            'coingeckoId' => $tk['coingeckoId'],
            'categories' => isset($ia['categories']) ? array_slice($ia['categories'], 0, 3) : array(),
            'socials' => array(
                'x' => !empty($ia['twitter_handle']) && preg_match('/^@?[A-Za-z0-9_]{1,30}$/', $ia['twitter_handle']) ? 'https://x.com/' . ltrim($ia['twitter_handle'], '@') : null,
                'telegram' => !empty($ia['telegram_handle']) ? 'https://t.me/' . ltrim($ia['telegram_handle'], '@') : null,
                'website' => !empty($ia['websites'][0]) ? tt_http_url($ia['websites'][0]) : null,
                'discord' => !empty($ia['discord_url']) ? tt_http_url($ia['discord_url']) : null,
            ),
            'notes' => $notes,
            'updated' => time(),
        );
    }

    private static function padName($dexId, $dex)
    {
        $map = array('pump-fun' => 'Pump.fun', 'raydium-launchlab' => 'LaunchLab', 'meteora-dbc' => 'Meteora DBC', 'moonshot' => 'Moonshot', 'boop-fun' => 'Boop');
        return isset($map[$dexId]) ? $map[$dexId] : $dex;
    }

    /**
     * The all-time high. A coin listed on CoinGecko uses its aggregated ATH; anything else uses the launch pool and the
     * main pool's candles since launch (minutes for the first 16 hours, then hours, then days). A candle's wick counts
     * up to twice its body, so one stray print cannot set the record.
     */
    public static function ath($mint, $tk, $launch, $main, $supply, $mc)
    {
        $price = $tk['priceUsd'];
        if (!empty($tk['coingeckoId'])) {
            $c = CG::get('/coins/' . $tk['coingeckoId'], array('localization' => 'false', 'tickers' => 'false', 'community_data' => 'false', 'developer_data' => 'false', 'sparkline' => 'false'), 3600);
            $p = $c ? tt_num(tt_get($c, 'market_data.ath.usd')) : null;
            if ($p) {
                $at = strtotime((string) tt_get($c, 'market_data.ath_date.usd'));
                return array('priceUsd' => $p, 'mcapUsd' => $price > 0 && $mc ? $mc * $p / $price : null, 'at' => $at ? $at : null,
                    'fromAth' => $price ? $price / $p - 1 : null, 'source' => 'CoinGecko');
            }
        }
        if (!$launch || !$launch['created']) {
            return null;
        }
        $age = time() - $launch['created'];
        $tf = $age <= 16 * 3600 ? 'minute' : ($age <= 41 * 86400 ? 'hour' : 'day');
        $specs = array();
        foreach (array($launch, $main) as $p) {
            if ($p && !isset($specs[$p['address']])) {
                $specs[$p['address']] = array('/onchain/networks/solana/pools/' . $p['address'] . '/ohlcv/' . $tf,
                    array('aggregate' => 1, 'limit' => 1000, 'currency' => 'usd', 'token' => $mint), $tf === 'minute' ? 120 : 900);
            }
        }
        $best = null;
        foreach (CG::many($specs, 2) as $d) {
            foreach (($d ? tt_get($d, 'data.attributes.ohlcv_list', array()) : array()) as $k) {
                $body = max((float) $k[1], (float) $k[4]);
                $h = min((float) $k[2], 2 * $body);
                if ($h > 0 && ($best === null || $h > $best[1])) {
                    $best = array((int) $k[0], $h);
                }
            }
        }
        if (!$best) {
            return null;
        }
        $p = max($best[1], (float) $price);
        return array('priceUsd' => $p, 'mcapUsd' => $supply ? $p * $supply : null, 'at' => $best[1] >= (float) $price ? $best[0] : time(),
            'fromAth' => $price ? $price / $p - 1 : null, 'source' => 'pool candles');
    }

    /**
     * Wallet age for the top holders: a wallet whose whole history fits in 100 signatures started on its oldest one.
     * A wallet with 100 or more is treated as established. Cached an hour per wallet.
     */
    public static function fresh($wallets)
    {
        $age = array();
        $todo = array();
        foreach ($wallets as $w) {
            $hit = Cache::get('scan:age:' . $w, 3600);
            if ($hit !== null) {
                $age[$w] = $hit['first'];
            } else {
                $todo[$w] = array('getSignaturesForAddress', array($w, array('limit' => 100)));
            }
        }
        if ($todo) {
            foreach (Rpc::many($todo, 4) as $w => $sigs) {
                if (!is_array($sigs)) {
                    continue;
                }
                $first = count($sigs) < 100 && $sigs ? (int) $sigs[count($sigs) - 1]['blockTime'] : null;
                Cache::put('scan:age:' . $w, array('first' => $first));
                $age[$w] = $first;
            }
        }
        $d1 = 0;
        $d7 = 0;
        foreach ($age as $first) {
            if ($first && time() - $first < 86400) {
                $d1++;
            }
            if ($first && time() - $first < 7 * 86400) {
                $d7++;
            }
        }
        return array('checked' => count($age), 'day' => $d1, 'week' => $d7);
    }

    /**
     * The first 70 buyers of the launch pool, read from CoinGecko's pool trades by time range in widening windows
     * from the pool's first minute (each window read to its start, newest page first), then their token accounts read
     * on-chain now. Hold, added, sold part or sold all compares today's balance with what they bought in that span.
     */
    public static function firstBuyers($mint, $launch, $dev, $supply, $mi)
    {
        $c = $launch['created'];
        $windows = array(array($c - 10, $c + 15), array($c + 15, $c + 60), array($c + 60, $c + 300), array($c + 300, $c + 1800), array($c + 1800, $c + 7200), array($c + 7200, $c + 86400));
        $trades = array();
        $seen = array();
        $pages = 0;
        $covered = $c;
        $cut = false;
        foreach ($windows as $w) {
            if ($w[0] > time()) {
                break;
            }
            $to = min($w[1], time());
            $got = array();
            $cursor = null;
            $done = false;
            for ($i = 0; $i < 4 && $pages < 12; $i++) {
                $params = array('from' => $w[0], 'to' => $to, 'per_page' => 300, 'include_anomalous' => 'true');
                if ($cursor) {
                    $params['cursor'] = $cursor;
                }
                $d = CG::get('/onchain/networks/solana/pools/' . $launch['address'] . '/trades/range', $params, $to < time() - 300 ? 30 * 86400 : 60);
                $pages++;
                foreach (($d && isset($d['data']) ? $d['data'] : array()) as $t) {
                    $x = self::trade($t, $mint);
                    if ($x && !isset($seen[$x['id']])) {
                        $seen[$x['id']] = 1;
                        $got[] = $x;
                    }
                }
                $cursor = $d ? tt_get($d, 'meta.next_cursor') : null;
                if (!$cursor) {
                    $done = true;
                    break;
                }
            }
            if (!$done) {
                // This window could not be read back to its start, so its earliest trades are unknown: stop before it.
                $cut = true;
                break;
            }
            $trades = array_merge($trades, $got);
            $covered = $to;
            if (count(self::buyerOrder($trades, $dev)) >= self::FIRST) {
                break;
            }
        }
        if (!$trades) {
            throw new UpstreamError($cut ? 'the launch was too busy to read back to its first trade' : 'no trades found in the launch pool');
        }
        usort($trades, function ($a, $b) {
            return $a['block'] === $b['block'] ? $a['ts'] - $b['ts'] : $a['block'] - $b['block'];
        });
        $info = array();
        foreach ($trades as $t) {
            if (!isset($info[$t['w']])) {
                $info[$t['w']] = array('bought' => 0.0, 'sold' => 0.0, 'block' => null);
            }
            if ($t['buy']) {
                $info[$t['w']]['bought'] += $t['amt'];
                if ($info[$t['w']]['block'] === null) {
                    $info[$t['w']]['block'] = $t['block'];
                }
            } else {
                $info[$t['w']]['sold'] += $t['amt'];
            }
        }
        $order = array_slice(self::buyerOrder($trades, $dev), 0, self::FIRST);
        $firstBlock = $trades[0]['block'];

        // Balances now: each wallet's associated token account, 100 per call.
        $prog = $mi && isset($mi['program']) && $mi['program'] === 'token-2022' ? Rpc::TOKEN22 : Rpc::TOKEN;
        $who = $order;
        if ($dev && isset($info[$dev]) && $info[$dev]['bought'] > 0) {
            $who[] = $dev;
        }
        $ata = array();
        foreach ($who as $w) {
            $ata[$w] = Sol::ata($w, $mint, $prog);
        }
        $bal = array();
        foreach (array_chunk($who, 100) as $chunk) {
            $res = Rpc::call('getMultipleAccounts', array(array_map(function ($w) use ($ata) { return $ata[$w]; }, $chunk), array('encoding' => 'jsonParsed')), 15);
            foreach ($chunk as $k => $w) {
                $acc = isset($res['value'][$k]) ? $res['value'][$k] : null;
                $bal[$w] = $acc ? (float) tt_get($acc, 'data.parsed.info.tokenAmount.uiAmountString', 0) : 0.0;
            }
        }
        $status = function ($bought, $now) {
            if ($now <= $bought * 0.01) {
                return 'out';
            }
            if ($now < $bought * 0.95) {
                return 'part';
            }
            return $now <= $bought * 1.05 ? 'hold' : 'add';
        };
        $count = array('hold' => 0, 'add' => 0, 'part' => 0, 'out' => 0);
        $dots = array();
        $boughtSum = 0.0;
        $nowSum = 0.0;
        $snipers = 0;
        $bundleW = 0;
        $bundleAmt = 0.0;
        foreach ($order as $w) {
            $b = $info[$w]['bought'];
            $st = $status($b, $bal[$w]);
            $count[$st]++;
            $boughtSum += $b;
            $nowSum += $bal[$w];
            $sniper = $info[$w]['block'] <= $firstBlock + 2;
            if ($sniper) {
                $snipers++;
            }
            if ($info[$w]['block'] === $firstBlock) {
                $bundleW++;
                $bundleAmt += $b;
            }
            $dots[] = array('s' => $st, 'sniper' => $sniper, 'w' => $w);
        }
        $out = array(
            'n' => count($order),
            'minutes' => max(1, (int) round(($covered - $c) / 60)),
            'cut' => $cut,
            'boughtPct' => round($boughtSum / $supply * 100, 2),
            'nowPct' => round($nowSum / $supply * 100, 2),
            'hold' => $count['hold'],
            'added' => $count['add'],
            'soldPart' => $count['part'],
            'soldAll' => $count['out'],
            'snipers' => $snipers,
            'bundled' => array('wallets' => $bundleW, 'pct' => round($bundleAmt / $supply * 100, 2)),
            'dots' => $dots,
            'launchPool' => $launch['address'],
        );
        if ($dev && isset($info[$dev]) && $info[$dev]['bought'] > 0) {
            $out['dev'] = array(
                'boughtPct' => round($info[$dev]['bought'] / $supply * 100, 2),
                'nowPct' => round($bal[$dev] / $supply * 100, 2),
                'status' => $status($info[$dev]['bought'], $bal[$dev]),
            );
        }
        return $out;
    }

    /**
     * Today's share of supply for each holder, from the wallet's associated token account. A wallet with no such account
     * keeps CoinGecko's figure (its tokens may sit in another account); one with an empty account has sold.
     */
    /**
     * The largest holders read from Solana, for a token too new for CoinGecko's holder list: the 20 largest token
     * accounts, grouped by owner. An owner off the ed25519 curve is a program account (a pool, a bonding curve, a
     * locker), so it is counted with the pools, not as a person.
     */
    private static function chainHolders($mint, $supply, $pools)
    {
        $big = Rpc::call('getTokenLargestAccounts', array($mint, array('commitment' => 'confirmed')), 15);
        $accts = array();
        foreach (isset($big['value']) ? $big['value'] : array() as $a) {
            if ((float) $a['uiAmountString'] > 0) {
                $accts[] = $a['address'];
            }
        }
        if (!$accts) {
            return array(array(), array());
        }
        $res = Rpc::call('getMultipleAccounts', array($accts, array('encoding' => 'jsonParsed')), 15);
        $by = array();
        foreach ($accts as $k => $addr) {
            $info = tt_get($res, 'value.' . $k . '.data.parsed.info');
            if (!$info || empty($info['owner'])) {
                continue;
            }
            $o = $info['owner'];
            $by[$o] = (isset($by[$o]) ? $by[$o] : 0.0) + (float) tt_get($info, 'tokenAmount.uiAmountString', 0);
        }
        $people = array();
        $labelled = array();
        foreach ($by as $o => $amt) {
            $row = array('address' => $o, 'pct' => round($amt / $supply * 100, 2), 'label' => null);
            if (isset($pools[$o]) || !Sol::onCurve(Sol::b58decode($o))) {
                $row['label'] = 'program account';
                $labelled[] = $row;
            } elseif ($row['pct'] > 0) {
                $people[] = $row;
            }
        }
        usort($people, function ($a, $b) {
            return $b['pct'] < $a['pct'] ? -1 : ($b['pct'] > $a['pct'] ? 1 : 0);
        });
        return array($people, $labelled);
    }

    /**
     * For a token too new for CoinGecko's holder list: the wallets that traded it (the first buyers, the last 300
     * trades across its pools, the developer), ranked by what each holds now on Solana. A wallet that got tokens
     * without trading is not seen; the scan says so next to the list.
     */
    private static function traderHolders($mint, $mi, $supply, $buyers, $dev, $pools)
    {
        $who = array();
        foreach ($buyers ? $buyers['dots'] : array() as $x) {
            $who[$x['w']] = 1;
        }
        $d = CG::get('/onchain/networks/solana/tokens/' . $mint . '/trades', array(), 60);
        foreach (($d && isset($d['data']) ? $d['data'] : array()) as $t) {
            $x = self::trade($t, $mint);
            if ($x && !empty($x['w'])) {
                $who[$x['w']] = 1;
            }
        }
        if ($dev) {
            $who[$dev] = 1;
        }
        foreach ($pools as $a => $p) {
            unset($who[$a]);
        }
        $who = array_keys($who);
        if (!$who) {
            return array();
        }
        $prog = $mi['program'] === 'token-2022' ? Rpc::TOKEN22 : Rpc::TOKEN;
        $rows = array();
        foreach (array_chunk($who, 100) as $chunk) {
            $atas = array();
            foreach ($chunk as $w) {
                $atas[] = Sol::ata($w, $mint, $prog);
            }
            $res = Rpc::call('getMultipleAccounts', array($atas, array('encoding' => 'jsonParsed')), 15);
            foreach ($chunk as $k => $w) {
                $amt = (float) tt_get($res, 'value.' . $k . '.data.parsed.info.tokenAmount.uiAmountString', 0);
                if ($amt > 0) {
                    $rows[] = array('address' => $w, 'pct' => round($amt / $supply * 100, 4), 'label' => null);
                }
            }
        }
        usort($rows, function ($a, $b) {
            return $b['pct'] < $a['pct'] ? -1 : ($b['pct'] > $a['pct'] ? 1 : 0);
        });
        return array_slice($rows, 0, 10);
    }

    private static function liveShares($rows, $mint, $mi, $supply)
    {
        $prog = $mi['program'] === 'token-2022' ? Rpc::TOKEN22 : Rpc::TOKEN;
        $atas = array();
        foreach ($rows as $row) {
            $atas[] = Sol::ata($row['address'], $mint, $prog);
        }
        $res = Rpc::call('getMultipleAccounts', array($atas, array('encoding' => 'jsonParsed')), 12);
        $out = array();
        foreach ($rows as $k => $row) {
            $acc = isset($res['value'][$k]) ? $res['value'][$k] : null;
            if ($acc) {
                $row['pct'] = round((float) tt_get($acc, 'data.parsed.info.tokenAmount.uiAmountString', 0) / $supply * 100, 2);
            }
            if ($row['pct'] > 0) {
                $out[] = $row;
            }
        }
        usort($out, function ($a, $b) {
            return $b['pct'] < $a['pct'] ? -1 : ($b['pct'] > $a['pct'] ? 1 : 0);
        });
        return $out;
    }

    /** Wallets in the order of their first buy, the developer left out. */
    private static function buyerOrder($trades, $dev)
    {
        usort($trades, function ($a, $b) {
            return $a['block'] === $b['block'] ? $a['ts'] - $b['ts'] : $a['block'] - $b['block'];
        });
        $order = array();
        foreach ($trades as $t) {
            if ($t['buy'] && $t['w'] !== $dev && !isset($order[$t['w']])) {
                $order[$t['w']] = 1;
            }
        }
        return array_keys($order);
    }

    /** One pool trade as a buy or sell of this token (the side is read from the token addresses, not the pool's base). */
    private static function trade($t, $mint)
    {
        $a = $t['attributes'];
        if ($a['to_token_address'] === $mint) {
            $buy = true;
            $amt = (float) $a['to_token_amount'];
        } elseif ($a['from_token_address'] === $mint) {
            $buy = false;
            $amt = (float) $a['from_token_amount'];
        } else {
            return null;
        }
        return array('id' => $a['tx_hash'] . ':' . $a['tx_from_address'] . ':' . $amt . ':' . ($buy ? 'b' : 's'), 'w' => $a['tx_from_address'], 'buy' => $buy, 'amt' => $amt,
            'block' => (int) $a['block_number'], 'ts' => strtotime($a['block_timestamp']));
    }
}
