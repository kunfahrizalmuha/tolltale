<?php
// Data status: how Tolltale uses CoinGecko today, how fresh each desk is, and the shared limits.

class Status
{
    /** Every CoinGecko endpoint Tolltale reads, and what for. */
    public static $catalog = array(
        array('/onchain/networks/solana/new_pools', 'Pulse: new pairs'),
        array('/onchain/pools/megafilter', 'Pulse final stretch and migrations, cohort backtest'),
        array('/onchain/networks/solana/tokens/multi/{address}', 'Launchpad graduation, board majors, screener, listings'),
        array('/onchain/networks/solana/tokens/{address}', 'Token check: price, FDV, reserves, launchpad'),
        array('/onchain/networks/solana/tokens/{address}/info', 'GT Score, holder distribution, honeypot flag, developer wallet, socials'),
        array('/onchain/networks/solana/tokens/{address}/pools', 'Every pool of a token'),
        array('/onchain/networks/solana/tokens/{address}/holders_chart', 'Holder trend'),
        array('/onchain/networks/solana/tokens/{address}/trades', 'Trade tape, whale tape, and the holders of a token too new for CoinGecko\'s holder list'),
        array('/onchain/networks/solana/tokens/{address}/top_holders', 'Whale exit drill, token scan top holders'),
        array('/onchain/networks/solana/tokens/{address}/top_traders', 'Smart money check, token scan top traders'),
        array('/onchain/networks/solana/pools/{address}/ohlcv/{timeframe}', 'Volatility, backtests, LP planner, slippage advisor, fill replay'),
        array('/onchain/networks/solana/pools/{address}/trades', 'Sandwich and bot scan'),
        array('/onchain/networks/solana/pools/{address}/trades/range', 'Fill audit benchmark, first 70 buyers of a launch'),
        array('/onchain/networks/solana/trending_pools', 'Toll board, attention radar, trending rank in the token scan'),
        array('/onchain/pools/trending_search', 'Attention radar'),
        array('/onchain/search/pools', 'Search'),
        array('/onchain/categories', 'On-chain narratives'),
        array('/onchain/categories/{id}/pools', 'Busiest pools per narrative'),
        array('/onchain/simple/networks/solana/token_price/{address}', 'Reference prices'),
        array('/onchain/wallets/{address}/balances', 'Wallet exit value'),
        array('/onchain/networks/solana/wallets/{address}/trades', 'Wallet fill audit'),
        array('/onchain/wallets/{address}/pnl', 'Wallet PnL'),
        array('/global', 'Market pulse, fear and greed now'),
        array('/global/fear_and_greed_chart', 'Fear and greed, 30 days'),
        array('/coins/markets', 'SOL, funding spot, listings'),
        array('/coins/categories', 'Solana sectors'),
        array('/coins/top_gainers_losers', 'Movers you can exit'),
        array('/coins/list/new', 'Fresh listings on Solana'),
        array('/coins/list', 'Coin id to Solana mint'),
        array('/coins/{id}', 'CoinGecko profile on the token page'),
        array('/coins/{id}/supply_breakdown', 'Supply overhang'),
        array('/coins/{id}/tickers', 'Exchange depth within 2%'),
        array('/search', 'Search'),
        array('/search/trending', 'Attention radar'),
        array('/news', 'News with the price reaction'),
        array('/insights', 'CoinGecko insights with the price reaction'),
        array('/derivatives', 'Funding desk, perps on stocks and gold'),
        array('/rwas/markets', 'Tokenized stocks and gold'),
        array('/rwas/{id}', 'Stock token mints'),
        array('/companies/public_treasury/{id}', 'Companies holding SOL'),
        array('/rwas/{id}/market_chart', 'Weekend gaps: hourly tokenized stock prices'),
        array('/coins/{id}/market_chart', 'Stablecoin depegs: 90 days of hourly prices'),
        array('websocket OnchainTrade', 'Live tape (WebSocket, 0.1 credit a trade)'),
        array('/key', 'This page: the plan and the monthly allowance'),
    );

    public static function get()
    {
        $key = null;
        try {
            $key = CG::get('/key', array(), 300);
        } catch (Exception $e) {
            $key = null;
        }
        $by = Budget::byEndpoint();
        arsort($by);
        $desks = array();
        foreach (array('board' => array('Toll board', 'board:v1'), 'funding' => array('Funding desk', 'funding:desk'), 'stocks' => array('Stock tokens', 'stocks:desk'),
            'treasury' => array('Treasury desk', 'treasury:desk'), 'screener' => array('Screener', 'screener:v1'), 'pulseNew' => array('Pulse: new pairs', 'pulse:new'),
            'pulseStretch' => array('Pulse: final stretch', 'pulse:stretch'), 'pulseMig' => array('Pulse: migrated', 'pulse:migrated'), 'market' => array('Market pulse', 'pulse:market'),
            'movers' => array('Movers (24h)', 'radar:movers:24h'), 'attention' => array('Attention radar', 'radar:attention'), 'sectors' => array('Sectors', 'radar:sectors')) as $k => $x) {
            $age = Cache::age($x[1]);
            $desks[] = array('id' => $k, 'name' => $x[0], 'ageSec' => $age);
        }
        $jw = json_decode((string) @file_get_contents(TT_DATA . '/jupiter-window.json'), true);
        $win = (int) floor(time() / 60);
        return array(
            'coingecko' => array(
                'plan' => $key ? $key['plan'] : null, 'rateLimitPerMinute' => $key ? $key['rate_limit_request_per_minute'] : null,
                'monthlyCredit' => $key ? $key['monthly_call_credit'] : null, 'monthlyUsed' => $key ? $key['current_total_monthly_calls'] : null,
                'monthlyRemaining' => $key ? $key['current_remaining_monthly_calls'] : null,
                'todayUsed' => Budget::used(), 'todayCap' => Budget::cap(), 'byEndpoint' => $by,
                'endpointsUsed' => count(self::$catalog), 'catalog' => self::$catalog,
            ),
            'jupiter' => array('perMinute' => max(10, (int) tt_env('JUPITER_RPM', '60')), 'usedThisMinute' => is_array($jw) && isset($jw['w']) && $jw['w'] === $win ? (int) $jw['n'] : 0),
            'desks' => $desks, 'updated' => time(),
        );
    }
}
