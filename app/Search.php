<?php
// One input for everything: a token name, a ticker, a mint or a wallet address.

class Search
{
    public static function query($q)
    {
        // No ticker, name or address is longer than 100 characters; a longer query never reaches CoinGecko whole.
        $q = trim(mb_substr((string) $q, 0, 100));
        if ($q === '') {
            return array('results' => array());
        }
        if (tt_is_address($q)) {
            $type = 'wallet';
            try {
                $type = Rpc::addressType($q);
            } catch (Exception $e) {
                $type = 'unknown';
            }
            return array('address' => $q, 'type' => $type, 'results' => array());
        }
        $q = mb_substr($q, 0, 40);
        $key = 'search:' . strtolower($q);
        return Cache::remember($key, 600, function () use ($q) {
            $d = CG::get('/onchain/search/pools', array('query' => $q, 'network' => 'solana', 'include' => 'base_token,quote_token', 'page' => 1), 600);
            $inc = array();
            foreach (($d && isset($d['included']) ? $d['included'] : array()) as $i) {
                $inc[$i['id']] = $i['attributes'];
            }
            $tokens = array();
            $skip = tt_stable_mints();
            foreach (($d && isset($d['data']) ? $d['data'] : array()) as $p) {
                $pa = $p['attributes'];
                foreach (array('base_token', 'quote_token') as $side) {
                    $id = tt_get($p, 'relationships.' . $side . '.data.id');
                    if (!$id || !isset($inc[$id])) {
                        continue;
                    }
                    $ta = $inc[$id];
                    $sym = (string) $ta['symbol'];
                    $match = stripos($sym, $q) !== false || stripos((string) $ta['name'], $q) !== false;
                    if (!$match || (isset($skip[$ta['address']]) && stripos($sym, $q) === false)) {
                        continue;
                    }
                    $m = $ta['address'];
                    if (!isset($tokens[$m])) {
                        $tokens[$m] = array(
                            'mint' => $m, 'symbol' => $sym, 'name' => $ta['name'],
                            'image' => isset($ta['image_url']) && strpos((string) $ta['image_url'], 'missing') === false ? $ta['image_url'] : null,
                            'liquidityUsd' => 0.0, 'volume24h' => 0.0, 'pools' => 0,
                        );
                    }
                    $tokens[$m]['liquidityUsd'] += (float) $pa['reserve_in_usd'];
                    $tokens[$m]['volume24h'] += (float) tt_get($pa, 'volume_usd.h24', 0);
                    $tokens[$m]['pools']++;
                }
            }
            $list = array_values($tokens);
            // Exact ticker matches first ("$WIF" counts as "WIF"), and among them the busiest wins,
            // so a low-volume copycat with the same ticker never outranks the real token.
            $norm = function ($s) {
                return strtolower(ltrim((string) $s, '$'));
            };
            $qn = $norm($q);
            // An exact ticker only jumps the queue when it actually trades: typing "bo" should find BONK
            // before a dead token called BO.
            $top = 0.0;
            foreach ($list as $t) {
                $top = max($top, (float) $t['volume24h']);
            }
            $floor = max(10000.0, $top * 0.01);
            usort($list, function ($a, $b) use ($qn, $norm, $floor) {
                $ea = ($norm($a['symbol']) === $qn && $a['volume24h'] >= $floor) ? 1 : 0;
                $eb = ($norm($b['symbol']) === $qn && $b['volume24h'] >= $floor) ? 1 : 0;
                if ($ea !== $eb) {
                    return $eb - $ea;
                }
                return $b['volume24h'] < $a['volume24h'] ? -1 : 1;
            });
            // Pool search matches whole tickers, so "bo" finds tokens called BO, not BONK. CoinGecko's coin
            // search matches prefixes and ranks by popularity: its coins with a Solana mint go first.
            $listed = array();
            try {
                $cs = CG::get('/search', array('query' => $q), 600);
                $mints = Funding::mints();
                foreach (($cs && isset($cs['coins']) ? $cs['coins'] : array()) as $c) {
                    if (count($listed) >= 5 || !isset($mints[$c['id']])) {
                        continue;
                    }
                    $m = $mints[$c['id']];
                    $listed[$m] = array(
                        'mint' => $m, 'symbol' => strtoupper($c['symbol']), 'name' => $c['name'],
                        'image' => isset($c['large']) ? $c['large'] : (isset($c['thumb']) ? $c['thumb'] : null),
                        'rank' => isset($c['market_cap_rank']) ? $c['market_cap_rank'] : null,
                        'liquidityUsd' => isset($tokens[$m]) ? $tokens[$m]['liquidityUsd'] : null,
                        'volume24h' => isset($tokens[$m]) ? $tokens[$m]['volume24h'] : null,
                        'pools' => isset($tokens[$m]) ? $tokens[$m]['pools'] : 0,
                    );
                }
            } catch (Exception $e) {
                $listed = array();
            }
            // Tickers that start with what was typed come first, then CoinGecko's own order.
            $pos = 0;
            foreach ($listed as $m => $t) {
                $listed[$m]['_k'] = (stripos(ltrim($t['symbol'], '$'), $qn) === 0 ? 0 : 1000) + $pos++;
            }
            uasort($listed, function ($a, $b) {
                return $a['_k'] - $b['_k'];
            });
            foreach ($listed as $m => $t) {
                unset($listed[$m]['_k']);
            }
            $rest = array_values(array_filter($list, function ($t) use ($listed) {
                return !isset($listed[$t['mint']]);
            }));
            return array('query' => $q, 'results' => array_slice(array_merge(array_values($listed), $rest), 0, 8));
        });
    }
}
