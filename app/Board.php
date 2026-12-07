<?php
// The toll board on the home page: what a round trip costs right now on trending and major Solana tokens.

class Board
{
    public static $majors = array(
        MINT_SOL => 'SOL',
        'JUPyiwrYJFskUPiHa7hkeR8VUtAeFoSYbKedZNsDvCN' => 'JUP',
        'DezXAZ8z7PnrnRJjz3wXBoRgixCa6xjnB7YaB1pPB263' => 'BONK',
        'EKpQGSJtjMFqKZ9KQanSqYXRcF8fBopzLHYxdM65zcjm' => 'WIF',
        'pumpCmXqMfrsAkQ5r49WcJnRayYRqmXz6ae8H7H9Dfn' => 'PUMP',
        'jtojtomepa8beP8AuQc6eXt5FriJwfFMwQx2v2f9mCL' => 'JTO',
    );

    public static $sizes = array(100, 1000, 10000);

    public static function get()
    {
        return Cache::remember('board:v1', 600, function () {
            return Board::build();
        }, 86400);
    }

    public static function build()
    {
        $r = CG::many(array(
            'trend' => array('/onchain/networks/solana/trending_pools', array('include' => 'base_token,dex', 'page' => 1), 300),
            'majors' => array('/onchain/networks/solana/tokens/multi/' . implode(',', array_keys(self::$majors)), array(), 300),
        ));
        $skip = tt_stable_mints() + array(MINT_SOL => 'SOL');
        $tokens = array();
        // Majors first.
        foreach ((isset($r['majors']['data']) ? $r['majors']['data'] : array()) as $t) {
            $a = $t['attributes'];
            $tokens[$a['address']] = array(
                'mint' => $a['address'], 'symbol' => $a['symbol'], 'name' => $a['name'], 'decimals' => (int) $a['decimals'],
                'priceUsd' => tt_num($a['price_usd']), 'volume24h' => tt_num(tt_get($a, 'volume_usd.h24')),
                'liquidityUsd' => tt_num($a['total_reserve_in_usd']), 'change24h' => null, 'kind' => 'major',
                'image' => isset($a['image_url']) && strpos((string) $a['image_url'], 'missing') === false ? $a['image_url'] : null,
            );
        }
        // Trending pools: the base token of each, skipping SOL, stables and duplicates.
        $inc = array();
        foreach ((isset($r['trend']['included']) ? $r['trend']['included'] : array()) as $i) {
            $inc[$i['id']] = $i;
        }
        $n = 0;
        foreach ((isset($r['trend']['data']) ? $r['trend']['data'] : array()) as $p) {
            if ($n >= 7) {
                break;
            }
            $bid = tt_get($p, 'relationships.base_token.data.id');
            $mint = substr((string) $bid, strlen('solana_'));
            if (!$mint || isset($skip[$mint]) || isset($tokens[$mint]) || !isset($inc[$bid])) {
                continue;
            }
            $ta = $inc[$bid]['attributes'];
            $pa = $p['attributes'];
            $tokens[$mint] = array(
                'mint' => $mint, 'symbol' => $ta['symbol'], 'name' => $ta['name'], 'decimals' => (int) $ta['decimals'],
                'priceUsd' => tt_num($pa['base_token_price_usd']), 'volume24h' => tt_num(tt_get($pa, 'volume_usd.h24')),
                'liquidityUsd' => tt_num($pa['reserve_in_usd']), 'change24h' => tt_num(tt_get($pa, 'price_change_percentage.h24')),
                'kind' => 'trending', 'pool' => $pa['name'], 'dex' => tt_get($p, 'relationships.dex.data.id'),
                'image' => isset($ta['image_url']) && strpos((string) $ta['image_url'], 'missing') === false ? $ta['image_url'] : null,
            );
            $n++;
        }
        $items = array();
        foreach ($tokens as $m => $t) {
            $items[$m] = array($m, $t['decimals']);
        }
        $rt = Token::batchRoundTrip($items, self::$sizes, 120);
        $quotedAt = Token::$lastBatchAt ? Token::$lastBatchAt : time();
        $rows = array();
        foreach ($tokens as $m => $t) {
            $t['tolls'] = array();
            foreach (self::$sizes as $usd) {
                $x = isset($rt[$m][$usd]) ? $rt[$m][$usd] : null;
                $t['tolls'][(string) $usd] = $x ? $x['rt'] : null;
            }
            $t['noSell'] = isset($rt[$m][100]) && !empty($rt[$m][100]['noRoute']);
            $rows[] = $t;
        }
        // Headline: cheapest and dearest $1,000 round trip.
        $cheap = null;
        $dear = null;
        foreach ($rows as $row) {
            $v = $row['tolls']['1000'];
            if ($v === null) {
                continue;
            }
            if ($cheap === null || $v < $cheap['v']) {
                $cheap = array('symbol' => $row['symbol'], 'v' => $v);
            }
            if ($dear === null || $v > $dear['v']) {
                $dear = array('symbol' => $row['symbol'], 'v' => $v);
            }
        }
        return array('rows' => $rows, 'sizes' => self::$sizes, 'cheapest' => $cheap, 'dearest' => $dear, 'updated' => $quotedAt);
    }
}
