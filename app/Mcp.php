<?php
// MCP server (Model Context Protocol, Streamable HTTP, JSON responses). POST /mcp.
// Every tool is read-only: it measures, it never signs or sends anything.

class Mcp
{
    const PROTOCOL = '2025-06-18';

    public static function tools()
    {
        $token = array('type' => 'string', 'description' => 'Solana token mint address, or a ticker or name such as JUP or bonk.');
        $wallet = array('type' => 'string', 'description' => 'Solana wallet address.');
        return array(
            array('name' => 'search_tokens', 'title' => 'Search Solana tokens',
                'description' => 'Find Solana tokens by ticker or name. Returns mints with liquidity and 24h volume, busiest first.',
                'inputSchema' => array('type' => 'object', 'properties' => array('query' => array('type' => 'string', 'description' => 'Ticker or name, at least 2 characters.')), 'required' => array('query'))),
            array('name' => 'toll_check', 'title' => 'Round-trip cost and exit size',
                'description' => 'What it costs to buy a Solana token and sell it straight back at $100 to $50,000 (live Jupiter quotes), the break-even move, the largest sale under 1%, 3% and 10% loss, and the risk flags. Use before sizing any trade.',
                'inputSchema' => array('type' => 'object', 'properties' => array('token' => $token), 'required' => array('token'))),
            array('name' => 'token_risk', 'title' => 'Risk flags, volatility and bots',
                'description' => 'Mint and freeze authority, Token-2022 extensions, copycat tickers, holder concentration, a whale exit drill (what the largest holders would get if they sold now), smart money prices, beta to SOL with a perp hedge ratio, 30 day volatility and ATR, routing savings, and likely sandwiches in the main pool.',
                'inputSchema' => array('type' => 'object', 'properties' => array('token' => $token), 'required' => array('token'))),
            array('name' => 'plan_unwind', 'title' => 'Unwind planner for large positions',
                'description' => 'How to sell (or buy) a large position: the cost of doing it at once, the tranche size that keeps each trade under a limit, number of tranches and days at a share of daily volume.',
                'inputSchema' => array('type' => 'object', 'properties' => array(
                    'token' => $token,
                    'amount_usd' => array('type' => 'number', 'description' => 'Position to sell, in USD.'),
                    'max_loss_pct' => array('type' => 'number', 'description' => 'Largest loss per tranche, percent. Default 1.'),
                    'participation_pct' => array('type' => 'number', 'description' => 'Share of daily volume to use per day, percent. Default 10.'),
                    'side' => array('type' => 'string', 'enum' => array('sell', 'buy'), 'description' => 'sell plans an exit (default), buy plans an entry.'),
                ), 'required' => array('token', 'amount_usd'))),
            array('name' => 'treasury_exits', 'title' => 'Stablecoin and staked SOL exit costs',
                'description' => 'What selling $10k, $100k and $1M of each Solana stablecoin into USDC costs, and 100, 1,000 and 10,000 of each liquid staking token into SOL, from live Jupiter quotes.',
                'inputSchema' => array('type' => 'object', 'properties' => new stdClass())),
            array('name' => 'network_fees', 'title' => 'Solana priority fees now',
                'description' => 'Priority fees paid to write the busiest swap accounts over the last 150 slots, and what a typical swap pays in SOL and USD.',
                'inputSchema' => array('type' => 'object', 'properties' => new stdClass())),
            array('name' => 'quote_swap', 'title' => 'Guarded swap quote',
                'description' => 'A live Jupiter quote checked against CoinGecko: expected and minimum received, price impact, route, worst case and the round trip at that size. Does not build or send a transaction.',
                'inputSchema' => array('type' => 'object', 'properties' => array(
                    'token' => $token,
                    'side' => array('type' => 'string', 'enum' => array('buy', 'sell')),
                    'amount' => array('type' => 'number', 'description' => 'Buy: amount of the pay token. Sell: amount of the token.'),
                    'pay' => array('type' => 'string', 'enum' => array('SOL', 'USDC'), 'description' => 'The other side of the trade. Default SOL.'),
                    'slippage_bps' => array('type' => 'integer', 'description' => 'Slippage limit in basis points. Default 100.'),
                ), 'required' => array('token', 'side', 'amount'))),
            array('name' => 'toll_board', 'title' => 'Toll board',
                'description' => 'Round-trip cost at $100, $1,000 and $10,000 for Solana majors and the pools trending on GeckoTerminal.',
                'inputSchema' => array('type' => 'object', 'properties' => new stdClass())),
            array('name' => 'wallet_exit_value', 'title' => 'Wallet exit value',
                'description' => 'Every holding of a Solana wallet priced with a live sell quote: what the wallet returns if sold now, and the exit toll.',
                'inputSchema' => array('type' => 'object', 'properties' => array('wallet' => $wallet), 'required' => array('wallet'))),
            array('name' => 'plain_answer', 'title' => 'Plain answer: should I trade it?',
                'description' => 'A straight answer in everyday words for someone new to trading: good to go, be careful or avoid, what buying and selling straight back would lose in dollars, how much could be sold at once under 3% loss, how much the token swings in a day, and the one or two risks that matter. Use this first when the user is not a trader.',
                'inputSchema' => array('type' => 'object', 'properties' => array(
                    'token' => $token, 'usd' => array('type' => 'number', 'description' => 'Dollar amount, any value from 1 to 1000000. Default 1000.')), 'required' => array('token'))),
            array('name' => 'token_scan', 'title' => 'Token scan',
                'description' => 'The full scan of a Solana token, the way trading bots show it: launchpad and graduation, price moves (5m, 1h, 24h), market cap and all-time high, liquidity and this hour\'s buys and sells, mint and freeze authority, honeypot flag, LP lock, GT Score, Token-2022 powers, the developer wallet (holding, SOL left, whether it sold), the top 10 holders with balances read on-chain now and how many are fresh wallets (for a token too new for CoinGecko\'s holder list, the wallets that traded it, ranked by what they hold now), the first 70 buyers (snipers, bundled wallets, how many still hold, added, sold part or sold all), CoinGecko top traders by profit, socials and trending rank.',
                'inputSchema' => array('type' => 'object', 'properties' => array('token' => $token), 'required' => array('token'))),
            array('name' => 'stop_loss_check', 'title' => 'Stop-loss check',
                'description' => 'For a position in a Solana token and a stop distance: the stop price, what the stop sells for once triggered after the exit toll at that size (live Jupiter exit curve), the worst fill a slippage limit allows, and on how many of the last 30 days the price fell that far within the day (a stop inside normal daily noise gets hit often).',
                'inputSchema' => array('type' => 'object', 'properties' => array(
                    'token' => $token, 'usd' => array('type' => 'number', 'description' => 'Position size in USD.'),
                    'stop_pct' => array('type' => 'number', 'description' => 'Stop distance below the price now, in percent. Default 10.'),
                    'slippage_pct' => array('type' => 'number', 'description' => 'Slippage limit for the stop sale, in percent. Default 3.')), 'required' => array('token', 'usd'))),
            array('name' => 'lp_positions', 'title' => 'LP positions of a wallet',
                'description' => 'Every concentrated liquidity position of a Solana wallet on Orca Whirlpools, Raydium CLMM and Meteora DLMM, read from the chain: tokens held now and their value, in range or not, how far the price can move before it leaves the range, estimated fee income per day at the last 24 hours of volume, and value against simply holding what was put in (for positions untouched since opening).',
                'inputSchema' => array('type' => 'object', 'properties' => array('wallet' => $wallet), 'required' => array('wallet'))),
            array('name' => 'wallet_audit', 'title' => 'Fill audit',
                'description' => 'The 30 largest swaps of a wallet in the last 7 or 30 days, each checked against the pool\'s own trades just before it: pool fees and price impact, sandwich losses, network fees and Jito tips, by size and by DEX, with advice.',
                'inputSchema' => array('type' => 'object', 'properties' => array(
                    'wallet' => $wallet,
                    'days' => array('type' => 'integer', 'enum' => array(7, 30)),
                    'page' => array('type' => 'integer', 'description' => 'Next 30 swaps: 2, 3 and so on.'),
                ), 'required' => array('wallet'))),
            array('name' => 'funding_rates', 'title' => 'Perp funding on Solana tokens',
                'description' => 'Funding APR by venue, OI weighted, with basis against each venue index. Pass a symbol for one token, or none for the overview.',
                'inputSchema' => array('type' => 'object', 'properties' => array('symbol' => array('type' => 'string', 'description' => 'For example SOL, JUP, WIF.')))),
            array('name' => 'stock_tokens', 'title' => 'Tokenized stocks, ETFs and gold on Solana',
                'description' => 'Each stock, ETF or gold token on Solana priced at what Jupiter fills for $1,000, against the listed or spot price times the issuer multiplier, with round-trip cost and issuer controls.',
                'inputSchema' => array('type' => 'object', 'properties' => array('ticker' => array('type' => 'string', 'description' => 'For example NVDA, SPY or XAU. Omit for the widest gaps.')))),
            array('name' => 'cohort_backtest', 'title' => 'Launch cohort backtest without survivorship bias',
                'description' => 'Every pool a Solana launchpad or DEX created in a 12 hour window N days ago, dead pools included, traded by one rule: buy H hours after launch if it traded at least V dollars by then, sell D hours later. Dead pools count as a total loss. Returns win rate, median after fees and slippage, survival at 1, 3 and 7 days, and every trade.',
                'inputSchema' => array('type' => 'object', 'properties' => array(
                    'dex' => array('type' => 'string', 'enum' => array_keys(Lab::$cohortDexes), 'description' => 'Default pumpswap.'),
                    'days_ago' => array('type' => 'integer', 'enum' => array(3, 7, 14, 30), 'description' => 'Default 7.'),
                    'entry_hours' => array('type' => 'integer', 'enum' => array(1, 6, 24), 'description' => 'Buy this many hours after launch. Default 1.'),
                    'hold_hours' => array('type' => 'integer', 'enum' => array(6, 24, 72), 'description' => 'Default 24.'),
                    'min_volume_usd' => array('type' => 'number', 'description' => 'Only buy pools that traded at least this much before entry. Default 10000.'),
                    'fee_pct' => array('type' => 'number', 'description' => 'Fee per side in percent. Default 0.25.'),
                    'slippage_pct' => array('type' => 'number', 'description' => 'Slippage per side in percent. Default 1.'),
                ))),
            array('name' => 'lp_pair_planner', 'title' => 'LP pair planner',
                'description' => 'Every pool of one pair on Raydium, Orca and Meteora: what a full-range position would have earned in fees over 30 days at real volume and fee tier, against impermanent loss from the real price path, with the net result and fee yield.',
                'inputSchema' => array('type' => 'object', 'properties' => array(
                    'token' => $token,
                    'quote' => array('type' => 'string', 'description' => 'The other side, for example USDC or SOL. Default: the side with the most pools.'),
                    'position_usd' => array('type' => 'number', 'description' => 'Default 10000.'),
                ), 'required' => array('token'))),
            array('name' => 'pulse_feed', 'title' => 'Pulse: Solana launches live',
                'description' => 'New Solana pairs, bonding curves closest to graduating (with the launchpad graduation percentage) or curves that just migrated, each with market cap, liquidity, exit depth (quote side of the pool over market cap), last hour buys and sells, and price change.',
                'inputSchema' => array('type' => 'object', 'properties' => array(
                    'column' => array('type' => 'string', 'enum' => array('new', 'stretch', 'migrated'), 'description' => 'Default stretch.'),
                    'min_liquidity_usd' => array('type' => 'number', 'description' => 'Drop pools with less liquidity.'),
                ))),
            array('name' => 'market_radar', 'title' => 'Movers, new listings, attention and sectors',
                'description' => 'What the market is watching on Solana, against what it costs to trade: CoinGecko top gainers and losers that live on Solana with a live $1,000 round trip, fresh CoinGecko listings with exit depth, trending searches and pools with turnover, or Solana sectors and on-chain narratives.',
                'inputSchema' => array('type' => 'object', 'properties' => array(
                    'view' => array('type' => 'string', 'enum' => array('movers', 'listings', 'attention', 'sectors'), 'description' => 'Default movers.'),
                    'window' => array('type' => 'string', 'enum' => array('1h', '24h', '7d', '30d'), 'description' => 'For movers. Default 24h.'),
                ))),
            array('name' => 'token_intel', 'title' => 'Holders, trade tape, supply overhang and news',
                'description' => 'CoinGecko intelligence for one token, each piece set against the exit: holder count over 30 days against price, the 24 hour trade tape split by size (who is buying), supply issued but not circulating against the largest sale under 10% loss, and news with the price reaction.',
                'inputSchema' => array('type' => 'object', 'properties' => array(
                    'token' => $token,
                    'part' => array('type' => 'string', 'enum' => array('all', 'holders', 'flow', 'supply', 'news'), 'description' => 'Default all.'),
                ), 'required' => array('token'))),
            array('name' => 'sol_treasuries', 'title' => 'Public companies holding SOL',
                'description' => 'Public companies holding SOL (CoinGecko public treasury data), each stack valued now and set against the Solana exit: days at a 10% share of SOL DEX volume and sales under 1% loss.',
                'inputSchema' => array('type' => 'object', 'properties' => new stdClass())),
            array('name' => 'portfolio_risk', 'title' => 'Liquidity-adjusted portfolio risk',
                'description' => 'One-day value at risk at 95% and 99% for a book of Solana tokens (crypto, tokenized stocks, gold) from 90 days of pool prices, each position share of the risk, correlations, and what exiting every position at its size costs on Jupiter (liquidity-adjusted VaR).',
                'inputSchema' => array('type' => 'object', 'properties' => array(
                    'positions' => array('type' => 'array', 'description' => 'Up to 12 positions.', 'items' => array('type' => 'object', 'properties' => array(
                        'token' => array('type' => 'string', 'description' => 'Ticker, name or mint.'), 'usd' => array('type' => 'number'), 'amount' => array('type' => 'number', 'description' => 'Token amount, if no usd value.'))))),
                    'required' => array('positions'))),
            array('name' => 'weekend_gaps', 'title' => 'Tokenized stocks: weekend gaps',
                'description' => 'For the most liquid stock tokens on Solana: how the token moved between the Friday close and Monday pre-open against the listed stock actual Monday gap over recent weekends (hit rate, average miss), and, while the exchange is shut, what the tokens imply for the next open.',
                'inputSchema' => array('type' => 'object', 'properties' => new stdClass())),
            array('name' => 'impact_recovery', 'title' => 'How fast a pool recovers after a large trade',
                'description' => 'For the largest trades of the last 24 hours in a token: the price move in the trade minute and the minutes until half of it reverted. Use it to space the tranches of a large order.',
                'inputSchema' => array('type' => 'object', 'properties' => array('token' => $token), 'required' => array('token'))),
            array('name' => 'stablecoin_depeg', 'title' => 'Stablecoin depegs',
                'description' => '90 days of hourly prices per Solana stablecoin: the lowest print, hours under $0.995 and $0.99, and what selling $1M into USDC on Solana costs now.',
                'inputSchema' => array('type' => 'object', 'properties' => new stdClass())),
            array('name' => 'exit_ladder', 'title' => 'Take-profit ladder plan',
                'description' => 'Plans selling a token amount in rungs from a first to a last percentage above the live midpoint, and checks each rung against the exit curve (can it fill near its price). Planning only; placing the limit orders needs the user wallet on the site.',
                'inputSchema' => array('type' => 'object', 'properties' => array(
                    'token' => $token, 'tokens' => array('type' => 'number', 'description' => 'Tokens to sell.'),
                    'rungs' => array('type' => 'integer', 'description' => '1 to 8. Default 4.'), 'from_pct' => array('type' => 'number', 'description' => 'First rung, percent above now. Default 5.'),
                    'to_pct' => array('type' => 'number', 'description' => 'Last rung, percent above now. Default 25.')), 'required' => array('token', 'tokens'))),
            array('name' => 'screen_tokens', 'title' => 'Toll-aware screener',
                'description' => 'Solana majors and trending tokens with their live $1,000 and $10,000 round trips, liquidity and mint powers (mint, freeze, permanent delegate, transfer fee), sorted cheapest to trade first. Apply your own rules to the rows.',
                'inputSchema' => array('type' => 'object', 'properties' => array(
                    'max_toll_pct' => array('type' => 'number', 'description' => 'Only rows whose $1,000 round trip is under this percent.'),
                    'no_issuer_powers' => array('type' => 'boolean', 'description' => 'Drop tokens with a mint authority, freeze authority or permanent delegate.'),
                ))),
        );
    }

    public static function handle()
    {
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, Accept, Authorization, Mcp-Session-Id, MCP-Protocol-Version');
        $method = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : 'GET';
        if ($method === 'OPTIONS') {
            http_response_code(204);
            exit;
        }
        if ($method !== 'POST') {
            header('Allow: POST');
            tt_json(array('name' => 'Tolltale MCP server', 'transport' => 'Streamable HTTP, POST JSON-RPC 2.0 to this URL', 'docs' => tt_abs_url('/docs#mcp'), 'tools' => array_map(function ($t) {
                return $t['name'];
            }, self::tools())), 405);
        }
        $body = json_decode((string) file_get_contents('php://input'), true);
        if (!is_array($body)) {
            tt_json(array('jsonrpc' => '2.0', 'id' => null, 'error' => array('code' => -32700, 'message' => 'Parse error')), 400);
        }
        $batch = isset($body[0]);
        $msgs = $batch ? $body : array($body);
        if (count($msgs) > 10) {
            tt_json(array('jsonrpc' => '2.0', 'id' => null, 'error' => array('code' => -32600, 'message' => 'At most 10 messages per request.')), 400);
        }
        Limit::take('mcp', count($msgs));
        $out = array();
        foreach ($msgs as $m) {
            $r = self::one($m);
            if ($r !== null) {
                $out[] = $r;
            }
        }
        if (!$out) {
            http_response_code(202);
            exit;
        }
        tt_json($batch ? $out : $out[0]);
    }

    private static function one($m)
    {
        $id = array_key_exists('id', $m) ? $m['id'] : null;
        $method = isset($m['method']) ? $m['method'] : '';
        $params = isset($m['params']) && is_array($m['params']) ? $m['params'] : array();
        if ($id === null && strpos($method, 'notifications/') === 0) {
            return null;
        }
        $ok = function ($result) use ($id) {
            return array('jsonrpc' => '2.0', 'id' => $id, 'result' => $result);
        };
        switch ($method) {
            case 'initialize':
                $v = isset($params['protocolVersion']) ? $params['protocolVersion'] : self::PROTOCOL;
                $supported = array('2024-11-05', '2025-03-26', '2025-06-18');
                return $ok(array(
                    'protocolVersion' => in_array($v, $supported, true) ? $v : self::PROTOCOL,
                    'capabilities' => array('tools' => array('listChanged' => false)),
                    'serverInfo' => array('name' => 'tolltale', 'title' => 'Tolltale', 'version' => TT_VERSION),
                    'instructions' => 'Tolltale measures what a Solana trade costs. Use toll_check before sizing a position, plan_unwind for large exits, wallet_audit for past fills. Every number comes from live Jupiter quotes, the CoinGecko API (on-chain data by GeckoTerminal) and Solana RPC. Read-only: nothing is signed or sent.',
                ));
            case 'ping':
                return $ok(new stdClass());
            case 'tools/list':
                $tools = self::tools();
                foreach ($tools as &$t) {
                    $t['annotations'] = array('readOnlyHint' => true, 'openWorldHint' => true);
                }
                unset($t);
                return $ok(array('tools' => $tools));
            case 'tools/call':
                $name = isset($params['name']) ? $params['name'] : '';
                $args = isset($params['arguments']) && is_array($params['arguments']) ? $params['arguments'] : array();
                try {
                    $data = self::call($name, $args);
                    return $ok(array(
                        'content' => array(array('type' => 'text', 'text' => json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE))),
                        'structuredContent' => $data,
                        'isError' => false,
                    ));
                } catch (Exception $e) {
                    return $ok(array('content' => array(array('type' => 'text', 'text' => $e->getMessage())), 'isError' => true));
                }
            default:
                return array('jsonrpc' => '2.0', 'id' => $id, 'error' => array('code' => -32601, 'message' => 'Method not found: ' . $method));
        }
    }

    /** Ticker, name or mint to a mint. */
    public static function resolve($q)
    {
        $q = trim((string) $q);
        if ($q === '') {
            throw new UpstreamError('Give a token mint, ticker or name.');
        }
        if (strtoupper($q) === 'SOL') {
            return MINT_SOL;
        }
        if (tt_is_address($q)) {
            return $q;
        }
        $r = Search::query($q);
        if (empty($r['results'])) {
            throw new UpstreamError('No Solana token matches "' . $q . '".');
        }
        return $r['results'][0]['mint'];
    }

    public static function call($name, $a)
    {
        $g = function ($k, $d = null) use ($a) {
            return isset($a[$k]) && $a[$k] !== '' ? $a[$k] : $d;
        };
        switch ($name) {
            case 'search_tokens':
                return Search::query((string) $g('query', ''));
            case 'toll_check':
                $mint = self::resolve($g('token'));
                $ov = Token::overview($mint);
                if (empty($ov['found'])) {
                    throw new UpstreamError('GeckoTerminal does not track this token on Solana.');
                }
                $t = Token::tolls($mint);
                return array(
                    'token' => $ov['token'],
                    'verifiedLiquidityUsd' => $ov['credibleLiquidityUsd'],
                    'roundTrips' => isset($t['rows']) ? $t['rows'] : array(),
                    'exitCapacity' => isset($t['exit']) ? $t['exit'] : null,
                    'cannotSell' => !empty($t['cannotSell']),
                    'flags' => $ov['flags'],
                    'page' => tt_abs_url('/token/' . $mint),
                    'sources' => 'Quotes: Jupiter. Token data: CoinGecko API, on-chain data by GeckoTerminal. Mint facts: Solana RPC.',
                );
            case 'token_risk':
                $mint = self::resolve($g('token'));
                $ov = Token::overview($mint);
                if (empty($ov['found'])) {
                    throw new UpstreamError('GeckoTerminal does not track this token on Solana.');
                }
                $c = Token::chart($mint);
                unset($c['series']);
                $h = Insights::holders($mint);
                return array('token' => $ov['token']['symbol'], 'flags' => $ov['flags'], 'holders' => $ov['holders'], 'mint' => $ov['mint'], 'volatility' => $c, 'bots' => Token::bots($mint),
                    'whaleDrill' => isset($h['drill']) ? $h['drill'] : null, 'topTraders' => isset($h['traders']) ? array_slice($h['traders'], 0, 5) : array(),
                    'hedge' => Insights::hedge($mint), 'page' => tt_abs_url('/token/' . $mint));
            case 'plan_unwind':
                $mint = self::resolve($g('token'));
                return Token::unwind($mint, (float) $g('amount_usd', 0), (float) $g('max_loss_pct', 1) / 100, (float) $g('participation_pct', 10) / 100, $g('side') === 'buy' ? 'buy' : 'sell');
            case 'treasury_exits':
                return Treasury::desk();
            case 'network_fees':
                return Treasury::fees();
            case 'quote_swap':
                $mint = self::resolve($g('token'));
                $pay = strtoupper((string) $g('pay', 'SOL')) === 'USDC' ? MINT_USDC : MINT_SOL;
                if ($pay === $mint) {
                    $pay = $pay === MINT_SOL ? MINT_USDC : MINT_SOL;
                }
                $q = Swap::quote($g('side') === 'sell' ? 'sell' : 'buy', $mint, $pay, (float) $g('amount', 0), (int) $g('slippage_bps', 100));
                unset($q['quote']);
                return $q;
            case 'toll_board':
                return Board::get();
            case 'plain_answer':
                return Answer::token(self::resolve($g('token')), $g('usd', 1000));
            case 'token_scan':
                $sc = Scan::token(self::resolve($g('token')));
                foreach (isset($sc['buyers']['dots']) ? array_keys($sc['buyers']['dots']) : array() as $i) {
                    unset($sc['buyers']['dots'][$i]['sniper']);
                }
                return $sc;
            case 'stop_loss_check':
                return Stops::plan(self::resolve($g('token')), $g('usd', 0), (float) $g('stop_pct', 10) / 100, (float) $g('slippage_pct', 3) / 100);
            case 'lp_positions':
                $w = (string) $g('wallet', '');
                if (!tt_is_address($w)) {
                    throw new UpstreamError('Give a Solana wallet address.');
                }
                return LpPos::wallet($w);
            case 'wallet_exit_value':
                $w = (string) $g('wallet', '');
                if (!tt_is_address($w)) {
                    throw new UpstreamError('Give a Solana wallet address.');
                }
                return Wallet::holdings($w);
            case 'wallet_audit':
                $w = (string) $g('wallet', '');
                if (!tt_is_address($w)) {
                    throw new UpstreamError('Give a Solana wallet address.');
                }
                $a = Wallet::audit($w, (int) $g('days', 30), (int) $g('page', 1));
                $a['txs'] = array_slice($a['txs'], 0, 10);
                $a['page_url'] = tt_abs_url('/wallet/' . $w);
                return $a;
            case 'funding_rates':
                $d = Funding::desk();
                $sym = strtoupper((string) $g('symbol', ''));
                if ($sym !== '') {
                    foreach ($d['coins'] as $c) {
                        if ($c['symbol'] === $sym) {
                            return $c;
                        }
                    }
                    throw new UpstreamError('No perpetuals tracked for ' . $sym . '.');
                }
                return array('updated' => $d['updated'], 'coins' => array_map(function ($c) {
                    return array('symbol' => $c['symbol'], 'openInterest' => $c['oi'], 'aprWeighted' => $c['aprWeighted'], 'highest' => $c['bestShort'], 'lowest' => $c['bestLong'], 'venues' => count($c['venues']));
                }, $d['coins']));
            case 'stock_tokens':
                $d = Stocks::desk();
                $tk = strtoupper((string) $g('ticker', ''));
                $assets = array_values(array_filter($d['assets'], function ($a) use ($tk) {
                    return $tk === '' || $a['ticker'] === $tk;
                }));
                if ($tk === '') {
                    usort($assets, function ($x, $y) {
                        $gx = 0;
                        $gy = 0;
                        foreach ($x['tokens'] as $t) {
                            if (empty($t['unreliable']) && $t['premium'] !== null) {
                                $gx = max($gx, abs($t['premium']));
                            }
                        }
                        foreach ($y['tokens'] as $t) {
                            if (empty($t['unreliable']) && $t['premium'] !== null) {
                                $gy = max($gy, abs($t['premium']));
                            }
                        }
                        return $gy < $gx ? -1 : 1;
                    });
                    $assets = array_slice($assets, 0, 10);
                }
                if (!$assets) {
                    throw new UpstreamError('No Solana token tracks ' . $tk . '.');
                }
                return array('updated' => $d['updated'], 'assets' => $assets);
            case 'portfolio_risk':
                $ps = array();
                foreach ((array) $g('positions', array()) as $p) {
                    if (!empty($p['token'])) {
                        $ps[] = array('mint' => self::resolve($p['token']), 'usd' => isset($p['usd']) ? $p['usd'] : 0, 'amount' => isset($p['amount']) ? $p['amount'] : 0);
                    }
                }
                $r = Edge::risk($ps);
                foreach ($r['positions'] as &$x) {
                    unset($x['image']);
                }
                return $r;
            case 'weekend_gaps':
                return Edge::weekendGaps();
            case 'impact_recovery':
                return Edge::recovery(self::resolve($g('token')));
            case 'stablecoin_depeg':
                return Edge::depeg();
            case 'exit_ladder':
                return Orders::ladder(self::resolve($g('token')), $g('tokens', 0), $g('rungs', 4), (float) $g('from_pct', 5) / 100, (float) $g('to_pct', 25) / 100);
            case 'pulse_feed':
                $col = in_array($g('column'), array('new', 'stretch', 'migrated'), true) ? $g('column') : 'stretch';
                $d = Pulse::feed($col);
                $min = (float) $g('min_liquidity_usd', 0);
                $d['cards'] = array_values(array_filter($d['cards'], function ($c) use ($min) {
                    return (float) $c['liquidityUsd'] >= $min;
                }));
                foreach ($d['cards'] as &$c) {
                    unset($c['image']);
                }
                return $d;
            case 'market_radar':
                $v = $g('view', 'movers');
                if ($v === 'listings') {
                    return Radar::listings();
                }
                if ($v === 'attention') {
                    return Radar::attention();
                }
                if ($v === 'sectors') {
                    return Radar::sectors();
                }
                return Radar::movers($g('window', '24h'));
            case 'token_intel':
                $mint = self::resolve($g('token'));
                $part = $g('part', 'all');
                $out = array('mint' => $mint);
                if ($part === 'all' || $part === 'holders') {
                    $h = Intel::holders($mint);
                    unset($h['points']);
                    $out['holders'] = $h;
                }
                if ($part === 'all' || $part === 'flow') {
                    $out['flow'] = Intel::flow($mint);
                }
                if ($part === 'all' || $part === 'supply') {
                    $out['supply'] = Intel::supply($mint);
                }
                if ($part === 'all' || $part === 'news') {
                    $out['news'] = Intel::news($mint);
                }
                return $out;
            case 'sol_treasuries':
                return Intel::companies();
            case 'cohort_backtest':
                return Lab::cohort($g('dex', 'pumpswap'), $g('days_ago', 7), $g('entry_hours', 1), $g('hold_hours', 24), $g('min_volume_usd', 10000), $g('fee_pct', 0.25), $g('slippage_pct', 1));
            case 'lp_pair_planner':
                return Lab::lp(self::resolve($g('token')), (string) $g('quote', ''), (float) $g('position_usd', 10000));
            case 'screen_tokens':
                $d = Lab::screener();
                $max = $g('max_toll_pct');
                $clean = (bool) $g('no_issuer_powers', false);
                $rows = array_values(array_filter($d['rows'], function ($r) use ($max, $clean) {
                    if ($max !== null && ($r['tolls']['1000'] === null || $r['tolls']['1000'] * 100 > (float) $max)) {
                        return false;
                    }
                    return !$clean || (!$r['mintAuthority'] && !$r['freezeAuthority'] && !$r['permanentDelegate']);
                }));
                usort($rows, function ($x, $y) {
                    $a = $x['tolls']['1000'] === null ? 9 : $x['tolls']['1000'];
                    $b = $y['tolls']['1000'] === null ? 9 : $y['tolls']['1000'];
                    return $a < $b ? -1 : 1;
                });
                foreach ($rows as &$r) {
                    unset($r['image']);
                }
                return array('updated' => $d['updated'], 'note' => 'tolls are fractions of the amount (0.01 = 1%). A value slightly below zero means the buy and sell quotes returned a little more than was paid, from routing at that second: treat it as zero.', 'rows' => $rows);
        }
        throw new UpstreamError('Unknown tool: ' . $name);
    }
}
