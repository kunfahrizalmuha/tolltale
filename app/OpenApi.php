<?php
// OpenAPI 3.1 description of the public JSON API. Served at /openapi.json.

class OpenApi
{
    public static function spec()
    {
        $mint = array('name' => 'mint', 'in' => 'path', 'required' => true, 'description' => 'Solana token mint address', 'schema' => array('type' => 'string'));
        $addr = array('name' => 'address', 'in' => 'path', 'required' => true, 'description' => 'Solana wallet address', 'schema' => array('type' => 'string'));
        $days = array('name' => 'days', 'in' => 'query', 'description' => '7 or 30', 'schema' => array('type' => 'integer', 'enum' => array(7, 30), 'default' => 30));
        $ok = array('200' => array('description' => 'OK', 'content' => array('application/json' => array('schema' => array('type' => 'object')))));
        $get = function ($summary, $desc, $params = array()) use ($ok) {
            return array('get' => array('summary' => $summary, 'description' => $desc, 'parameters' => $params, 'responses' => $ok));
        };
        return array(
            'openapi' => '3.1.0',
            'info' => array(
                'title' => 'Tolltale API',
                'version' => TT_VERSION,
                'description' => 'What a Solana trade really costs: live round trips, exit capacity, fill audits, funding and stock token premiums. Data: CoinGecko API (on-chain data by GeckoTerminal), Jupiter quotes, Solana RPC. Free, no key. Nothing moves on Solana unless a wallet signs: transaction routes return unsigned transactions and the relay sends only what a wallet signed. Each visitor has its own share of the upstream allowances (300 new CoinGecko lookups and 300 Jupiter quotes per 10 minutes); past it the answer is HTTP 429 with how long to wait.',
            ),
            'servers' => array(array('url' => tt_abs_url(''))),
            'paths' => array(
                '/api/search' => $get('Search tokens', 'Solana tokens matching a ticker or name, or the type of an address (token or wallet).', array(array('name' => 'q', 'in' => 'query', 'required' => true, 'schema' => array('type' => 'string')))),
                '/api/board' => $get('Toll board', 'Round-trip cost at $100, $1,000 and $10,000 for majors and trending Solana tokens. Cached 10 minutes.'),
                '/api/token/{mint}' => $get('Token overview', 'Price, verified liquidity, pools with doubtful ones marked, holders and risk flags.', array($mint)),
                '/api/token/{mint}/tolls' => $get('Round trips and exit capacity', 'Live Jupiter round trips at seven sizes and the largest sale under 1%, 3% and 10% loss.', array($mint)),
                '/api/token/{mint}/chart' => $get('Volatility', '4 hour candles over 30 days, daily volatility, ATR on 1h, 4h and 1d, drawdown, worst hour and day.', array($mint)),
                '/api/token/{mint}/bots' => $get('Bots in the main pool', 'Likely sandwiches and busy wallets in the last 300 trades of the main pool.', array($mint)),
                '/api/token/{mint}/unwind' => $get('Unwind planner', 'How to sell a large position under a loss limit per tranche, at a share of daily volume.', array(
                    $mint,
                    array('name' => 'usd', 'in' => 'query', 'required' => true, 'schema' => array('type' => 'number')),
                    array('name' => 'maxLoss', 'in' => 'query', 'description' => 'Fraction, 0.01 = 1%', 'schema' => array('type' => 'number', 'default' => 0.01)),
                    array('name' => 'participation', 'in' => 'query', 'description' => 'Fraction of daily volume, 0.1 = 10%', 'schema' => array('type' => 'number', 'default' => 0.1)),
                    array('name' => 'side', 'in' => 'query', 'description' => 'sell (exit) or buy (entry)', 'schema' => array('type' => 'string', 'enum' => array('sell', 'buy'), 'default' => 'sell')),
                )),
                '/api/token/{mint}/holders' => $get('Whale exit drill and smart money', 'Top holders, what the largest one and the top five would get selling now, and top traders by realized profit with their average prices.', array($mint)),
                '/api/token/{mint}/hedge' => $get('Hedge finder and routing', 'Beta and correlation to SOL over 30 days of hourly returns, residual risk, SOL perp funding, and Jupiter routing savings at $10,000.', array($mint)),
                '/api/live/{pool}' => $get('Live tape', 'Server-sent events relaying the CoinGecko WebSocket OnchainTrade channel for one pool: trade events with side, USD size, price and wallet. Pauses after 180 seconds or 900 trades.', array(array('name' => 'pool', 'in' => 'path', 'required' => true, 'schema' => array('type' => 'string')))),
                '/api/live-poll/{pool}' => $get('Live tape, polled', 'The same trades as /api/live for hosts that cannot stream: trades after the since sequence number, from a shared collector that keeps one CoinGecko WebSocket per pool.', array(array('name' => 'pool', 'in' => 'path', 'required' => true, 'schema' => array('type' => 'string')), array('name' => 'since', 'in' => 'query', 'schema' => array('type' => 'integer')))),
                '/api/swap/simulate' => array('post' => array('summary' => 'Simulate before signing', 'description' => 'Body: {"transaction": base64}. Runs the unsigned transaction against mainnet state and explains a failure in plain words.', 'responses' => $ok)),
                '/api/token/{mint}/scan' => $get('Token scan', 'Launchpad and graduation, price moves, market cap and all-time high, liquidity and hourly buys and sells, mint, freeze, honeypot, LP lock, GT Score and Token-2022 powers, the developer wallet, the top 10 holders with on-chain balances and fresh wallets, the first 70 buyers (snipers, bundled, hold, added, sold part, sold all), top traders by profit, socials and trending rank.', array($mint)),
                '/api/token/{mint}/stop' => $get('Stop-loss check', 'For a position of usd dollars and a stop at stop (fraction below now): stop price, proceeds after the exit toll at that size, the worst fill under slip, and days in the last 30 that fell that far within the day.', array($mint, array('name' => 'usd', 'in' => 'query', 'required' => true, 'schema' => array('type' => 'number')), array('name' => 'stop', 'in' => 'query', 'required' => true, 'schema' => array('type' => 'number')), array('name' => 'slip', 'in' => 'query', 'schema' => array('type' => 'number')))),
                '/api/wallet/{address}/lp' => $get('LP positions', 'Orca Whirlpool, Raydium CLMM and Meteora DLMM positions of a wallet: tokens held now, range status and distance to the edges, estimated fees per day at the last 24 hours of volume, and value against holding what was put in.', array(array('name' => 'address', 'in' => 'path', 'required' => true, 'schema' => array('type' => 'string')))),
                '/api/tx/send' => array('post' => array('summary' => 'Send a signed transaction', 'description' => 'Body: {"transaction": base64}. Checks every required signature against its signer, then relays a transaction signed in the browser by the Tolltale wallet to Solana (sendTransaction with preflight) and returns the signature, or the reason it was refused in plain words.', 'responses' => $ok)),
                '/api/trigger2/{path}' => array('post' => array('summary' => 'Jupiter Trigger V2 (stop orders)', 'description' => 'Passes one allowed Jupiter Trigger V2 call on with the server key: auth/challenge, auth/verify, auth/refresh, deposit/craft, orders/price, orders/price/cancel/{id}, orders/price/confirm-cancel/{id}; GET vault, vault/register and orders/history. The access token from auth/verify goes in the X-Trigger-Token header. 503 when the server has no Jupiter key.', 'responses' => $ok)),
                '/api/health' => $get('Health', 'Liveness, and the CoinGecko calls used against today\'s cap.', array()),
                '/api/answer' => $get('Plain answer', 'A straight answer in everyday words: good to go, be careful or avoid, what a round trip of usd dollars loses, the largest sale under 3% loss, the daily swing and the main risks. q is a ticker, name or mint.', array(array('name' => 'q', 'in' => 'query', 'required' => true, 'schema' => array('type' => 'string')), array('name' => 'usd', 'in' => 'query', 'description' => 'Any dollar amount from 1 to 1000000 (default 1000).', 'schema' => array('type' => 'number')))),
                '/api/jito/tip' => $get('Jito tip', 'The tip a privately sent swap pays now: the larger of the 75th percentile of landed Jito tips and their 50th percentile average, in lamports, between 1,000 and 200,000.', array()),
                '/api/prices' => $get('Token prices', 'CoinGecko on-chain USD prices for Solana mints, comma separated in m. USDC is pinned to 1 as the unit of account; other stablecoins keep their market price.', array(array('name' => 'm', 'in' => 'query', 'required' => true, 'schema' => array('type' => 'string')))),
                '/api/token/{mint}/ladder' => $get('Take-profit ladder', 'Rungs from a first to a last percentage above the live midpoint, each checked against the exit curve. tokens, n, from, to (fractions).', array($mint)),
                '/api/orders/limit' => array('post' => array('summary' => 'Place a limit order rung', 'description' => 'Body: {"mint", "tokens", "price", "user"}. Returns an unsigned Jupiter trigger order transaction.', 'responses' => $ok)),
                '/api/orders/open/{wallet}' => $get('Open limit orders', 'The wallet open Jupiter trigger orders.', array(array('name' => 'wallet', 'in' => 'path', 'required' => true, 'schema' => array('type' => 'string')))),
                '/api/orders/cancel' => array('post' => array('summary' => 'Cancel a limit order', 'description' => 'Body: {"order", "user"}. Returns an unsigned cancel transaction.', 'responses' => $ok)),
                '/api/token/{mint}/recovery' => $get('Impact recovery', 'Price move and minutes to half recovery after the largest trades of the last 24 hours.', array($mint)),
                '/api/stocks/gaps' => $get('Weekend gaps', 'Stock tokens over recent weekends against the listed Monday gap, and the implied next open while the exchange is shut.', array()),
                '/api/risk' => array('post' => array('summary' => 'Portfolio risk', 'description' => 'Body: {"positions": [{"mint", "usd" or "amount"}], "fit": optional}. One-day VaR, correlations, exit cost at size, liquidity-adjusted VaR. With fit true (how a wallet is read), the largest positions come first and the smallest are left out while the set shares too little price history; leftOut says how many.', 'responses' => $ok)),
                '/api/wallet/{address}/exitpnl' => $get('Exit PnL', 'CoinGecko wallet PnL per held token, next to the exit toll and the PnL after it.', array(array('name' => 'address', 'in' => 'path', 'required' => true, 'schema' => array('type' => 'string')))),
                '/api/stables/depeg' => $get('Stablecoin depegs', '90 days of hourly lows and hours off the peg, with the $1M exit cost on Solana.', array()),
                '/api/pulse/{column}' => $get('Pulse feed', 'Live Solana launches: new pairs, bonding curves in the final stretch (with graduation percentage) or fresh migrations, with exit depth and last hour flow.', array(array('name' => 'column', 'in' => 'path', 'required' => true, 'schema' => array('type' => 'string', 'enum' => array('new', 'stretch', 'migrated'))))),
                '/api/pulse/market' => $get('Market pulse', 'Global market cap and volume, the fear and greed index with 30 days of history, SOL, and Solana sectors.', array()),
                '/api/pulse/toll/{mint}' => $get('Quick toll', 'A live Jupiter round trip at $100 and $500, with mint and freeze authority.', array($mint)),
                '/api/radar/movers' => $get('Movers you can exit', 'CoinGecko top gainers and losers that live on Solana, with a live $1,000 round trip, toll share of the move and fill gap.', array(array('name' => 'd', 'in' => 'query', 'schema' => array('type' => 'string', 'enum' => array('1h', '24h', '7d', '30d'))))),
                '/api/radar/listings' => $get('Fresh listings on Solana', 'The newest CoinGecko listings with a Solana mint, with liquidity, exit depth and the launchpad record.', array()),
                '/api/radar/attention' => $get('Attention against depth', 'CoinGecko trending searches and GeckoTerminal trending Solana pools, with turnover and exit depth.', array()),
                '/api/radar/sectors' => $get('Sectors and narratives', 'Solana coin categories on CoinGecko and on-chain narratives with accelerating volume.', array()),
                '/api/token/{mint}/holdertrend' => $get('Holder trend', 'Holders over 30 days against price.', array($mint)),
                '/api/token/{mint}/flow' => $get('Trade tape', '24 hour trades in three size cuts: buys, sells, wallets and the largest trades.', array($mint)),
                '/api/token/{mint}/supply' => $get('Supply overhang', 'Issued but not circulating supply valued now against the largest sale under 10% loss.', array($mint)),
                '/api/token/{mint}/news' => $get('News with the price reaction', 'CoinGecko news and insights for the coin, each with the price 24 hours later and since, plus the CoinGecko profile.', array($mint)),
                '/api/treasury/companies' => $get('Companies holding SOL', 'Public treasury holdings of SOL against the Solana exit.', array()),
                '/api/status' => $get('Data status', 'CoinGecko endpoints in use, calls today, the monthly allowance and desk freshness.', array()),
                '/api/token/{mint}/cex' => $get('Solana pools against exchanges', 'Order book depth within 2% on trusted centralized venues (CoinGecko tickers with depth) next to the largest Jupiter buy and sell within 2% of the live midpoint.', array($mint)),
                '/api/token/{mint}/slippage' => $get('Slippage advisor', 'Suggested slippage limit: a 99% move over 30 seconds from the last 3 hours of minute candles, plus half the $1,000 round trip.', array($mint)),
                '/api/cohort' => $get('Launch cohort backtest', 'Every pool a DEX created in a 12 hour window N days ago, dead ones included, traded by one rule. Dead pools count as a total loss.', array(
                    array('name' => 'dex', 'in' => 'query', 'schema' => array('type' => 'string', 'enum' => array_keys(Lab::$cohortDexes))),
                    array('name' => 'days', 'in' => 'query', 'schema' => array('type' => 'integer', 'enum' => array(3, 7, 14, 30))),
                    array('name' => 'entry', 'in' => 'query', 'description' => 'Hours after launch to buy.', 'schema' => array('type' => 'integer', 'enum' => array(1, 6, 24))),
                    array('name' => 'hold', 'in' => 'query', 'description' => 'Hours to hold.', 'schema' => array('type' => 'integer', 'enum' => array(6, 24, 72))),
                    array('name' => 'minVol', 'in' => 'query', 'description' => 'USD traded before entry.', 'schema' => array('type' => 'number')),
                    array('name' => 'fee', 'in' => 'query', 'description' => 'Percent per side.', 'schema' => array('type' => 'number')),
                    array('name' => 'slip', 'in' => 'query', 'description' => 'Percent per side.', 'schema' => array('type' => 'number')),
                )),
                '/api/lp/{mint}' => $get('LP pair planner', '30 days of fees against impermanent loss for every pool of a pair, full range.', array($mint,
                    array('name' => 'quote', 'in' => 'query', 'description' => 'Quote symbol, for example USDC.', 'schema' => array('type' => 'string')),
                    array('name' => 'usd', 'in' => 'query', 'description' => 'Position size, default 10000.', 'schema' => array('type' => 'number')),
                )),
                '/api/screener' => $get('Screener facts', 'Board tokens with $1k and $10k round trips, liquidity, FDV and mint powers, for rules applied client side.', array()),
                '/api/replay' => $get('Fill replay', '15 second candles from CoinGecko around a fill.', array(
                    array('name' => 'pool', 'in' => 'query', 'required' => true, 'schema' => array('type' => 'string')),
                    array('name' => 'ts', 'in' => 'query', 'required' => true, 'schema' => array('type' => 'integer')),
                    array('name' => 'token', 'in' => 'query', 'required' => true, 'schema' => array('type' => 'string')),
                )),
                '/api/logos' => $get('Token logos', 'Logo URLs for up to 60 mints, comma separated in m.', array(array('name' => 'm', 'in' => 'query', 'required' => true, 'schema' => array('type' => 'string')))),
                '/api/plan/order' => array('post' => array('summary' => 'Recurring order for a plan', 'description' => 'Body: {"mint", "side": "buy" or "sell", "usd", "orders", "intervalSec", "user"}. Returns an unsigned Jupiter recurring order transaction.', 'responses' => $ok)),
                '/api/wallet/{address}/trades' => $get('Wallet swaps', 'Swap count, volume and top tokens in the window.', array($addr, $days)),
                '/api/wallet/{address}/audit' => $get('Fill audit', 'The largest swaps, 30 per page, benchmarked against each pool\'s own trades: pool cost, sandwiches, fees, tips, by size and DEX. The Solana node answers about 10 fee lookups every 10 seconds: when summary.feesMissingTx is above 0, summary.feesNote says so and a second call fills in the rest (an audit with fees missing is never cached).', array($addr, $days, array('name' => 'page', 'in' => 'query', 'schema' => array('type' => 'integer', 'default' => 1)), array('name' => 'wait', 'in' => 'query', 'description' => 'Seconds the fee lookup may wait for the Solana node, 0 to 14.', 'schema' => array('type' => 'integer', 'default' => 14, 'minimum' => 0, 'maximum' => 14)))),
                '/api/wallet/{address}/holdings' => $get('Exit value', 'Every holding priced with a live Jupiter sell quote.', array($addr)),
                '/api/wallet/{address}/pnl' => $get('PnL', 'All-time realized and unrealized PnL on Solana from CoinGecko.', array($addr)),
                '/api/treasury' => $get('Treasury desk', 'Exit cost of each Solana stablecoin into USDC at $10k, $100k, $1M, and of each liquid staking token into SOL at 100, 1,000, 10,000.'),
                '/api/network/fees' => $get('Priority fees', 'Priority fees on the busiest swap accounts over the last 150 slots, and what a typical swap pays.'),
                '/api/funding' => $get('Funding desk', 'Perpetual funding APR, open interest and basis by venue for Solana tokens.'),
                '/api/stocks' => $get('Stock tokens', 'Tokenized stocks, ETFs and gold on Solana against the listed or spot price, with multipliers, round trips and issuer controls.'),
                '/api/swap/quote' => $get('Guarded swap quote', 'A live Jupiter quote checked against CoinGecko, with the round trip at that size. The raw quote is included for /api/swap/build.', array(
                    array('name' => 'side', 'in' => 'query', 'schema' => array('type' => 'string', 'enum' => array('buy', 'sell'))),
                    array('name' => 'mint', 'in' => 'query', 'required' => true, 'schema' => array('type' => 'string')),
                    array('name' => 'pay', 'in' => 'query', 'description' => 'SOL or USDC mint', 'schema' => array('type' => 'string')),
                    array('name' => 'amount', 'in' => 'query', 'required' => true, 'schema' => array('type' => 'number')),
                    array('name' => 'slippageBps', 'in' => 'query', 'schema' => array('type' => 'integer', 'default' => 100)),
                )),
                '/api/swap/build' => array('post' => array('summary' => 'Build a swap transaction', 'description' => 'Body: {"quote": <quote from /api/swap/quote>, "user": "<wallet>"}. Returns an unsigned base64 transaction for the wallet to sign.', 'responses' => $ok)),
                '/api/tx/{signature}' => $get('Swap status', 'Confirmation and what moved in the wallet.', array(array('name' => 'signature', 'in' => 'path', 'required' => true, 'schema' => array('type' => 'string')), array('name' => 'wallet', 'in' => 'query', 'required' => true, 'schema' => array('type' => 'string')))),
                '/api/actions/toll/{mint}' => array(
                    'get' => array('summary' => 'Solana Action (Blink) metadata', 'description' => 'Toll check card with guarded buy buttons.', 'parameters' => array($mint), 'responses' => $ok),
                    'post' => array('summary' => 'Solana Action transaction', 'description' => 'Body: {"account": "<wallet>"}. Query usd=10. Returns a swap transaction paid in SOL.', 'parameters' => array($mint), 'responses' => $ok),
                ),
                '/mcp' => array('post' => array('summary' => 'MCP server', 'description' => 'Model Context Protocol over Streamable HTTP (JSON-RPC 2.0). Twenty-four read-only tools.', 'responses' => $ok)),
            ),
        );
    }
}
