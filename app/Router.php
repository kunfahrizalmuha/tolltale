<?php
// Routes for pages, the JSON API, Solana Actions and SEO files.

class Router
{
    public static function dispatch($path)
    {
        $method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper($_SERVER['REQUEST_METHOD']) : 'GET';

        // Solana Actions (Blinks) must answer CORS preflight on every action path.
        if ($path === '/actions.json') {
            if ($method === 'OPTIONS') {
                Actions::headers();
                exit;
            }
            Actions::rules();
        }
        if (preg_match('#^/api/actions/toll/([1-9A-HJ-NP-Za-km-z]{32,44})$#', $path, $m)) {
            if ($method === 'OPTIONS') {
                Actions::headers();
                exit;
            }
            if ($method === 'POST') {
                Actions::post($m[1]);
            }
            Actions::get($m[1]);
        }

        // Share card for a token: a PNG with its live round trip, for link previews.
        if (preg_match('#^/og/token/([1-9A-HJ-NP-Za-km-z]{32,44})\.png$#', $path, $m)) {
            $file = null;
            try {
                $file = OgCard::token($m[1]);
            } catch (Exception $e) {
                $file = null;
            }
            header('Content-Type: image/png');
            header('Cache-Control: public, max-age=600');
            header('Access-Control-Allow-Origin: *');
            readfile($file ? $file : __DIR__ . '/../assets/img/og.png');
            exit;
        }

        if ($path === '/mcp') {
            Mcp::handle();
        }
        if ($path === '/openapi.json') {
            header('Access-Control-Allow-Origin: *');
            tt_json(OpenApi::spec(), 200, 300);
        }
        if ($path === '/cli') {
            header('Content-Type: text/plain; charset=utf-8');
            header('Content-Disposition: attachment; filename="tolltale.php"');
            readfile(TT_ROOT . '/bin/tolltale.php');
            exit;
        }
        if ($path === '/llms.txt') {
            header('Content-Type: text/plain; charset=utf-8');
            echo self::llms();
            exit;
        }

        if (strpos($path, '/api/') === 0) {
            header('Access-Control-Allow-Origin: *');
            self::api($path, $method);
            return;
        }

        switch ($path) {
            case '/':
                View::page('home', array(), array(
                    'title' => 'Tolltale: what a Solana trade really costs',
                    'description' => 'Live round-trip costs for Solana tokens, exit sizes before you buy, and an audit of what your past fills, sandwich bots and fees cost you. Built on CoinGecko and Jupiter data.',
                    'page' => 'home',
                ));
                return;
            case '/funding':
                View::page('funding', array(), array(
                    'title' => 'Solana perp funding and carry desk | Tolltale',
                    'description' => 'Funding rates, open interest and basis for SOL, JUP, BONK, WIF and other Solana tokens across perpetual venues, with a carry calculator that counts the Solana spot toll.',
                    'page' => 'funding',
                ));
                return;
            case '/stocks':
                View::page('stocks', array(), array(
                    'title' => 'Tokenized stocks on Solana: premium, discount and trading cost | Tolltale',
                    'description' => 'xStocks, Backpack and other stock tokens on Solana against the listed share price, corrected for dividend multipliers, with the live round-trip cost and issuer controls.',
                    'page' => 'stocks',
                ));
                return;
            case '/wallet':
                View::page('wallet', array('address' => null), array(
                    'title' => 'Check a Solana wallet: holdings, trade costs, profit, pool deposits, daily risk | Tolltale',
                    'description' => 'Paste a Solana wallet or connect one to see what it holds and what selling everything returns right now, what 30 days of trades cost in pool fees, price moves, sandwich bots and network fees, and its profit if it sold now.',
                    'page' => 'wallet',
                ));
                return;
            case '/journal':
                View::page('journal', array(), array(
                    'title' => 'Your fill journal | Tolltale',
                    'description' => 'Swaps you made through Tolltale, with the quote, the fill and the toll you paid.',
                    'page' => 'journal',
                    'noindex' => true,
                ));
                return;
            case '/treasury':
                View::page('treasury', array(), array(
                    'title' => 'Treasury desk: stablecoin and staked SOL exit costs on Solana | Tolltale',
                    'description' => 'What selling $10,000 to $1,000,000 of each Solana stablecoin into USDC, and 100 to 10,000 of each liquid staking token into SOL, costs right now on Jupiter.',
                    'page' => 'treasury',
                ));
                return;
            case '/compare':
                View::page('compare', array(), array(
                    'title' => 'Compare Solana trading costs side by side | Tolltale',
                    'description' => 'Round-trip cost at seven sizes for up to four Solana tokens on one chart, with the largest sale under 3% loss.',
                    'page' => 'compare',
                ));
                return;
            case '/watchlist':
                View::page('watchlist', array(), array(
                    'title' => 'Watchlist: your positions at exit price | Tolltale',
                    'description' => 'Track Solana positions without a wallet: live value, what selling each position returns now, and alerts when the exit gets expensive.',
                    'page' => 'watchlist',
                ));
                return;
            case '/cohort':
                View::page('cohort', array(), array(
                    'title' => 'Launch cohort backtest without survivorship bias | Tolltale',
                    'description' => 'Backtest a rule on every Solana pool a launchpad created in a window, dead pools included, with fees and slippage shown next to every result.',
                    'page' => 'cohort',
                ));
                return;
            case '/lp':
                View::page('lp', array(), array(
                    'title' => 'LP pair planner: fee income against impermanent loss | Tolltale',
                    'description' => 'Compare every pool of a Solana pair on Raydium, Orca and Meteora: 30 days of fees at real volume against impermanent loss from the real price path.',
                    'page' => 'lp',
                ));
                return;
            case '/pulse':
                View::page('pulse', array(), array(
                    'title' => 'Pulse: Solana launches live, with the exit in view | Tolltale',
                    'description' => 'New Solana pairs, bonding curves in their final stretch and fresh migrations as they happen, with depth against market cap and a live round trip for any card. Plus fear and greed and Solana sectors.',
                    'page' => 'pulse',
                ));
                return;
            case '/radar':
                View::page('radar', array(), array(
                    'title' => 'Radar: Solana movers, new listings and attention against the exit | Tolltale',
                    'description' => 'The biggest Solana gainers and losers on CoinGecko with what a $1,000 round trip costs, fresh CoinGecko listings on Solana, trending searches and pools against their depth, and the sectors where money is moving.',
                    'page' => 'radar',
                ));
                return;
            case '/profile':
                View::page('profile', array(), array(
                    'title' => 'Your profile: wallet, demo account and saved data | Tolltale',
                    'description' => 'Your wallet and balances, a demo account with test SOL and USDC to practice trades on live quotes, your watchlist, alerts, recent fills and settings, all in one place.',
                    'page' => 'profile',
                    'noindex' => true,
                ));
                return;
            case '/learn':
                View::page('learn', array(), array(
                    'title' => 'Start here: what a Solana trade really costs, in plain words | Tolltale',
                    'description' => 'A two-minute guide to Tolltale and the words it uses: round trip, toll, slippage, exit depth, funding, VaR and more, explained for people new to trading.',
                    'page' => 'learn',
                ));
                return;
            case '/risk':
                View::page('risk', array(), array(
                    'title' => 'Portfolio risk with the exit counted: crypto, stock tokens and gold | Tolltale',
                    'description' => 'One-day value at risk for a Solana book of crypto, tokenized stocks and gold, from 90 days of pool prices, plus what exiting each position at its size costs on Jupiter.',
                    'page' => 'risk',
                ));
                return;
            case '/status':
                View::page('status', array(), array(
                    'title' => 'Data status: CoinGecko usage and freshness | Tolltale',
                    'description' => 'Every CoinGecko endpoint Tolltale reads, calls made today, the monthly allowance, and how fresh each desk is.',
                    'page' => 'status',
                ));
                return;
            case '/screener':
                View::page('screener', array(), array(
                    'title' => 'Toll-aware screener with a decision log | Tolltale',
                    'description' => 'Screen Solana majors and trending tokens by round-trip cost, liquidity and mint powers, with every decision and its reason logged.',
                    'page' => 'screener',
                ));
                return;
            case '/docs':
                View::page('docs', array(), array(
                    'title' => 'Tolltale docs: API, MCP server, CLI and Blinks',
                    'description' => 'Use Tolltale from code: a free JSON API with curl examples and an OpenAPI spec, an MCP server for Claude and other agents, a command-line tool, and Solana Actions.',
                    'page' => 'docs',
                ));
                return;
            case '/method':
                View::page('method', array(), array(
                    'title' => 'How Tolltale measures trading costs | Tolltale',
                    'description' => 'Every formula behind Tolltale: round trips from live Jupiter quotes, exit capacity, the fill benchmark, sandwich detection, funding APR and stock token fair value.',
                    'page' => 'method',
                ));
                return;
            case '/robots.txt':
                header('Content-Type: text/plain; charset=utf-8');
                echo "User-agent: *\nAllow: /\nDisallow: /api/\nDisallow: /wallet/\nSitemap: " . tt_abs_url('/sitemap.xml') . "\n";
                exit;
            case '/sitemap.xml':
                self::sitemap();
                return;
        }

        if (preg_match('#^/token/([1-9A-HJ-NP-Za-km-z]{32,44})$#', $path, $m)) {
            self::tokenPage($m[1]);
            return;
        }
        if (preg_match('#^/wallet/([1-9A-HJ-NP-Za-km-z]{32,44})$#', $path, $m)) {
            View::page('wallet', array('address' => $m[1]), array(
                'title' => 'Wallet ' . substr($m[1], 0, 4) . '...' . substr($m[1], -4) . ': holdings, trade costs and profit | Tolltale',
                'description' => 'What this Solana wallet holds and would get if it sold everything now, what its trades cost in pool fees, price moves, sandwich bots and network fees, and its profit if it sold now.',
                'page' => 'wallet',
                'noindex' => true,
            ));
            return;
        }
        if (preg_match('#^/blink/([1-9A-HJ-NP-Za-km-z]{32,44})$#', $path, $m)) {
            header('Location: ' . tt_url('/token/' . $m[1]), true, 301);
            exit;
        }

        http_response_code(404);
        View::page('error', array('message' => 'There is no page at this address.', 'code' => 404), array('title' => 'Not found | Tolltale', 'noindex' => true));
    }

    private static function tokenPage($mint)
    {
        $ov = null;
        try {
            $ov = Token::overview($mint);
        } catch (Exception $e) {
            $ov = null;
        }
        if ($ov !== null && empty($ov['found'])) {
            $type = 'unknown';
            try {
                $type = Rpc::addressType($mint);
            } catch (Exception $e) {
                $type = 'unknown';
            }
            if ($type === 'wallet') {
                header('Location: ' . tt_url('/wallet/' . $mint), true, 302);
                exit;
            }
            http_response_code(404);
            View::page('error', array('message' => 'GeckoTerminal does not track a Solana token at this address. Check the mint and try again.', 'code' => 404), array('title' => 'Token not found | Tolltale', 'noindex' => true));
            return;
        }
        $sym = $ov ? $ov['token']['symbol'] : 'Token';
        $name = $ov ? $ov['token']['name'] : 'Solana token';
        View::page('token', array('mint' => $mint, 'ov' => $ov), array(
            'title' => $sym . ' trade cost: round trip, exit size and risk | Tolltale',
            'description' => 'What it costs to buy and sell ' . $name . ' (' . $sym . ') on Solana right now: live round-trip quotes by size, the largest sale under 1%, 3% and 10% loss, risk flags, volatility and sandwich bots.',
            'page' => 'token',
            'image' => $ov && $ov['token']['image'] ? $ov['token']['image'] : null,
            // A new URL every 10 minutes, so link previews show a recent toll rather than a cached one.
            'ogImage' => '/og/token/' . $mint . '.png?t=' . (int) floor(time() / 600),
        ));
    }

    private static function api($path, $method)
    {
        if ($path === '/api/health') {
            tt_json(array('ok' => true, 'budgetUsed' => Budget::used(), 'budgetCap' => Budget::cap(), 'time' => time()));
        }
        if ($path === '/api/search') {
            tt_json(Search::query(isset($_GET['q']) ? $_GET['q'] : ''), 200, 60);
        }
        if ($path === '/api/board') {
            tt_json(Board::get(), 200, 30);
        }
        if ($path === '/api/treasury') {
            tt_json(Treasury::desk(), 200, 30);
        }
        if ($path === '/api/network/fees') {
            tt_json(Treasury::fees(), 200, 15);
        }
        if ($path === '/api/funding') {
            tt_json(Funding::desk(), 200, 30);
        }
        if ($path === '/api/stocks') {
            tt_json(Stocks::desk(), 200, 30);
        }
        if ($path === '/api/cohort') {
            @set_time_limit(120);
            $g = function ($k, $d) {
                return isset($_GET[$k]) ? $_GET[$k] : $d;
            };
            tt_json(Lab::cohort($g('dex', 'pumpswap'), $g('days', 7), $g('entry', 1), $g('hold', 24), $g('minVol', 0), $g('fee', 0.25), $g('slip', 1)));
        }
        if (preg_match('#^/api/pulse/(new|stretch|migrated)$#', $path, $m)) {
            tt_json(Pulse::feed($m[1]), 200, 20);
        }
        if ($path === '/api/pulse/market') {
            tt_json(Pulse::market(), 200, 120);
        }
        if (preg_match('#^/api/pulse/toll/([1-9A-HJ-NP-Za-km-z]{32,44})$#', $path, $m)) {
            tt_json(Pulse::toll($m[1]), 200, 20);
        }
        if ($path === '/api/radar/movers') {
            tt_json(Radar::movers(isset($_GET['d']) ? $_GET['d'] : '24h'), 200, 120);
        }
        if ($path === '/api/radar/listings') {
            tt_json(Radar::listings(), 200, 300);
        }
        if ($path === '/api/radar/attention') {
            tt_json(Radar::attention(), 200, 120);
        }
        if ($path === '/api/radar/sectors') {
            tt_json(Radar::sectors(), 200, 300);
        }
        if ($path === '/api/treasury/companies') {
            tt_json(Intel::companies(), 200, 600);
        }
        if (preg_match('#^/api/live-poll/([1-9A-HJ-NP-Za-km-z]{32,44})$#', $path, $m)) {
            Stream::poll($m[1], isset($_GET['since']) ? $_GET['since'] : 0, !empty($_GET['resume']));
        }
        if (preg_match('#^/api/live-ping/([a-f0-9]{12})$#', $path, $m)) {
            Stream::ping($m[1]);
        }
        if (preg_match('#^/api/live/([1-9A-HJ-NP-Za-km-z]{32,44})$#', $path, $m)) {
            Stream::pool($m[1], isset($_GET['mint']) ? $_GET['mint'] : '');
            exit;
        }
        if (preg_match('#^/api/token/([1-9A-HJ-NP-Za-km-z]{32,44})/recovery$#', $path, $m)) {
            tt_json(Edge::recovery($m[1]), 200, 300);
        }
        if ($path === '/api/stocks/gaps') {
            tt_json(Edge::weekendGaps(), 200, 600);
        }
        if ($path === '/api/stables/depeg') {
            tt_json(Edge::depeg(), 200, 600);
        }
        if ($path === '/api/risk' && $method === 'POST') {
            $b = json_decode((string) file_get_contents('php://input'), true);
            try {
                $pos = isset($b['positions']) && is_array($b['positions']) ? $b['positions'] : array();
                tt_json(!empty($b['fit']) ? Edge::riskFit($pos) : Edge::risk($pos));
            } catch (UpstreamError $e) {
                tt_json(array('error' => $e->getMessage()), 422);
            }
        }
        if (preg_match('#^/api/token/([1-9A-HJ-NP-Za-km-z]{32,44})/stop$#', $path, $m)) {
            try {
                tt_json(Stops::plan($m[1], isset($_GET['usd']) ? $_GET['usd'] : 0, isset($_GET['stop']) ? $_GET['stop'] : 0, isset($_GET['slip']) ? $_GET['slip'] : 0.03), 200, 15);
            } catch (UpstreamError $e) {
                tt_json(array('error' => $e->getMessage()), 422);
            }
        }
        if (preg_match('#^/api/trigger2/([a-z/-]+(?:/[A-Za-z0-9-]{8,64})?)$#', $path, $m)) {
            $b = $method === 'POST' ? json_decode((string) file_get_contents('php://input'), true) : null;
            $q = array_intersect_key($_GET, array('state' => 1, 'mint' => 1, 'limit' => 1, 'offset' => 1, 'sort' => 1, 'dir' => 1));
            list($code, $d) = Stops::proxy($method, $m[1], $b, isset($_SERVER['HTTP_X_TRIGGER_TOKEN']) ? (string) $_SERVER['HTTP_X_TRIGGER_TOKEN'] : '', $q);
            tt_json($d, $code);
        }
        if (preg_match('#^/api/wallet/([1-9A-HJ-NP-Za-km-z]{32,44})/lp$#', $path, $m)) {
            try {
                tt_json(LpPos::wallet($m[1]), 200, 60);
            } catch (UpstreamError $e) {
                tt_json(array('error' => $e->getMessage()), 422);
            }
        }
        if (preg_match('#^/api/wallet/([1-9A-HJ-NP-Za-km-z]{32,44})/exitpnl$#', $path, $m)) {
            tt_json(Edge::exitPnl($m[1]), 200, 120);
        }
        if (preg_match('#^/api/wallet/([1-9A-HJ-NP-Za-km-z]{32,44})/recent$#', $path, $m)) {
            // The wallet's latest signatures, so the page can tell whether a wallet that reported an error sent anyway.
            try {
                $r = Rpc::call('getSignaturesForAddress', array($m[1], array('limit' => 10, 'commitment' => 'confirmed')), 15);
            } catch (UpstreamError $e) {
                tt_json(array('error' => 'The Solana node did not answer. Check your wallet before you try again.'), 503);
            }
            $out = array();
            foreach (is_array($r) ? $r : array() as $x) {
                if (isset($x['signature'])) {
                    $out[] = array('signature' => (string) $x['signature'], 'slot' => isset($x['slot']) ? (int) $x['slot'] : null,
                        'failed' => !empty($x['err']), 'time' => isset($x['blockTime']) ? (int) $x['blockTime'] : null);
                }
            }
            tt_json(array('signatures' => $out));
        }
        if ($path === '/api/tx/send' && $method === 'POST') {
            Limit::take('send');
            $b = json_decode((string) file_get_contents('php://input'), true);
            try {
                tt_json(Swap::send(isset($b['transaction']) ? $b['transaction'] : '', !empty($b['protected'])));
            } catch (UpstreamError $e) {
                tt_json(array('error' => $e->getMessage()), 422);
            }
        }
        // Telegram webhook: answer at once so the button stops spinning, then build and edit the card.
        if ($path === '/api/tg/hook' && $method === 'POST') {
            $sent = isset($_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN']) ? (string) $_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] : '';
            if (!Tg::enabled() || !hash_equals(Tg::secret(), $sent)) {
                http_response_code(403);
                exit;
            }
            $u = json_decode((string) file_get_contents('php://input'), true);
            ignore_user_abort(true);
            @set_time_limit(120);
            // No compression on this answer, or Apache holds the bytes until the script ends and Telegram waits.
            if (function_exists('apache_setenv')) {
                @apache_setenv('no-gzip', '1');
            }
            @ini_set('zlib.output_compression', '0');
            header('Content-Encoding: none');
            $body = '{"ok":true}';
            header('Content-Type: application/json');
            header('Content-Length: ' . strlen($body));
            header('Connection: close');
            echo $body;
            while (ob_get_level() > 0) {
                ob_end_flush();
            }
            flush();
            if (is_array($u)) {
                try {
                    TgBot::handle($u);
                } catch (Exception $e) {
                    tt_log('telegram update failed: ' . $e->getMessage());
                }
            }
            exit;
        }
        if (preg_match('#^/api/tg/(status|link|sync|unlink|test)$#', $path, $m)) {
            if ($m[1] !== 'status') {
                Limit::take('tg');
            }
            $b = $method === 'POST' ? json_decode((string) file_get_contents('php://input'), true) : array();
            $code = isset($b['code']) ? (string) $b['code'] : (isset($_GET['code']) ? (string) $_GET['code'] : '');
            if ($m[1] === 'status') {
                $bot = null;
                if (Tg::enabled()) {
                    try {
                        $bot = Tg::bot();
                        Tg::ensureHook();
                    } catch (Exception $e) {
                        tt_log('telegram status: ' . $e->getMessage());
                    }
                }
                $l = Tg::enabled() ? Tg::status($code) : null;
                tt_json(array('enabled' => Tg::enabled() && $bot !== null, 'bot' => $bot, 'linked' => (bool) $l, 'name' => $l ? $l['name'] : null));
            }
            if (!Tg::enabled()) {
                tt_json(array('error' => 'Telegram alerts need TELEGRAM_BOT_TOKEN in .env (free from @BotFather).'), 503);
            }
            if ($method !== 'POST') {
                tt_json(array('error' => 'Use POST.'), 405);
            }
            try {
                if ($m[1] === 'link') {
                    tt_json(Tg::link($code));
                } elseif ($m[1] === 'sync') {
                    tt_json(Tg::sync($code, isset($b['alerts']) ? $b['alerts'] : array(), isset($b['watch']) ? $b['watch'] : array()));
                } elseif ($m[1] === 'unlink') {
                    tt_json(Tg::unlink($code));
                } else {
                    tt_json(Tg::test($code));
                }
            } catch (UpstreamError $e) {
                tt_json(array('error' => $e->getMessage()), 422);
            }
        }
        if ($path === '/api/answer') {
            try {
                $q = isset($_GET['q']) ? (string) $_GET['q'] : (isset($_GET['mint']) ? (string) $_GET['mint'] : '');
                tt_json(Answer::token(Mcp::resolve($q), isset($_GET['usd']) ? $_GET['usd'] : 1000), 200, 15);
            } catch (UpstreamError $e) {
                tt_json(array('error' => $e->getMessage()), 422);
            }
        }
        if ($path === '/api/jito/tip') {
            try {
                tt_json(Jito::tip(), 200, 30);
            } catch (UpstreamError $e) {
                tt_json(array('error' => $e->getMessage()), 502);
            }
        }
        if ($path === '/api/prices') {
            $ms = array_values(array_filter(array_slice(explode(',', isset($_GET['m']) ? (string) $_GET['m'] : ''), 0, 30), 'tt_is_address'));
            if (!$ms) {
                tt_json(array('prices' => new stdClass()));
            }
            $px = Swap::prices($ms);
            // USDC is the demo account's unit of account; every other stablecoin keeps its real price, depegs included.
            if (array_key_exists(MINT_USDC, $px)) {
                $px[MINT_USDC] = 1.0;
            }
            tt_json(array('prices' => $px, 'updated' => time()), 200, 30);
        }
        if ($path === '/api/swap/simulate' && $method === 'POST') {
            Limit::take('send');
            $b = json_decode((string) file_get_contents('php://input'), true);
            try {
                tt_json(Orders::simulate(isset($b['transaction']) ? $b['transaction'] : ''));
            } catch (UpstreamError $e) {
                tt_json(array('error' => $e->getMessage()), 422);
            }
        }
        if (preg_match('#^/api/token/([1-9A-HJ-NP-Za-km-z]{32,44})/ladder$#', $path, $m)) {
            try {
                tt_json(Orders::ladder($m[1], isset($_GET['tokens']) ? $_GET['tokens'] : 0, isset($_GET['n']) ? $_GET['n'] : 4, isset($_GET['from']) ? $_GET['from'] : 0.05, isset($_GET['to']) ? $_GET['to'] : 0.25));
            } catch (UpstreamError $e) {
                tt_json(array('error' => $e->getMessage()), 422);
            }
        }
        if ($path === '/api/orders/limit' && $method === 'POST') {
            $b = json_decode((string) file_get_contents('php://input'), true);
            try {
                tt_json(Orders::place(isset($b['mint']) ? $b['mint'] : '', isset($b['tokens']) ? $b['tokens'] : 0, isset($b['price']) ? $b['price'] : 0, isset($b['user']) ? $b['user'] : ''));
            } catch (UpstreamError $e) {
                tt_json(array('error' => $e->getMessage()), 422);
            }
        }
        if (preg_match('#^/api/orders/open/([1-9A-HJ-NP-Za-km-z]{32,44})$#', $path, $m)) {
            try {
                tt_json(Orders::open($m[1]), 200, 15);
            } catch (UpstreamError $e) {
                tt_json(array('error' => $e->getMessage()), 422);
            }
        }
        if ($path === '/api/orders/cancel' && $method === 'POST') {
            $b = json_decode((string) file_get_contents('php://input'), true);
            try {
                tt_json(Orders::cancel(isset($b['order']) ? $b['order'] : '', isset($b['user']) ? $b['user'] : ''));
            } catch (UpstreamError $e) {
                tt_json(array('error' => $e->getMessage()), 422);
            }
        }
        if ($path === '/api/status') {
            tt_json(Status::get(), 200, 30);
        }
        if ($path === '/api/screener') {
            tt_json(Lab::screener(), 200, 60);
        }
        if (preg_match('#^/api/lp/([1-9A-HJ-NP-Za-km-z]{32,44})$#', $path, $m)) {
            tt_json(Lab::lp($m[1], isset($_GET['quote']) ? $_GET['quote'] : '', isset($_GET['usd']) ? $_GET['usd'] : 10000));
        }
        if ($path === '/api/replay') {
            try {
                tt_json(Lab::replay(isset($_GET['pool']) ? $_GET['pool'] : '', isset($_GET['ts']) ? $_GET['ts'] : 0, isset($_GET['token']) ? $_GET['token'] : ''), 200, 3600);
            } catch (UpstreamError $e) {
                tt_json(array('error' => $e->getMessage()), 422);
            }
        }
        if ($path === '/api/logos') {
            $ms = isset($_GET['m']) ? explode(',', (string) $_GET['m'], 61) : array();
            tt_json(Insights::logos($ms), 200, 86400);
        }
        if ($path === '/api/plan/order' && $method === 'POST') {
            $b = json_decode((string) file_get_contents('php://input'), true);
            try {
                tt_json(Insights::recurring(isset($b['mint']) ? $b['mint'] : '', isset($b['side']) && $b['side'] === 'buy' ? 'buy' : 'sell', isset($b['usd']) ? $b['usd'] : 0, isset($b['orders']) ? $b['orders'] : 2, isset($b['intervalSec']) ? $b['intervalSec'] : 3600, isset($b['user']) ? $b['user'] : ''));
            } catch (UpstreamError $e) {
                tt_json(array('error' => $e->getMessage()), 422);
            }
        }
        if (preg_match('#^/api/token/([1-9A-HJ-NP-Za-km-z]{32,44})(?:/(tolls|chart|bots|unwind|holders|hedge|cex|slippage|holdertrend|flow|supply|news|scan))?$#', $path, $m)) {
            $mint = $m[1];
            $part = isset($m[2]) ? $m[2] : '';
            if ($part === 'scan') {
                @set_time_limit(60);
                $sc = Scan::token($mint);
                tt_json($sc, empty($sc['found']) ? 404 : 200, 60);
            }
            if ($part === 'cex') {
                tt_json(Lab::cex($mint), 200, 60);
            }
            if ($part === 'holdertrend') {
                tt_json(Intel::holders($mint), 200, 600);
            }
            if ($part === 'flow') {
                tt_json(Intel::flow($mint), 200, 60);
            }
            if ($part === 'supply') {
                tt_json(Intel::supply($mint), 200, 600);
            }
            if ($part === 'news') {
                tt_json(Intel::news($mint), 200, 600);
            }
            if ($part === 'slippage') {
                tt_json(Lab::slippage($mint), 200, 30);
            }
            if ($part === 'holders') {
                tt_json(Insights::holders($mint), 200, 60);
            }
            if ($part === 'hedge') {
                tt_json(Insights::hedge($mint), 200, 60);
            }
            if ($part === 'unwind') {
                tt_json(Token::unwind($mint, isset($_GET['usd']) ? $_GET['usd'] : 0, isset($_GET['maxLoss']) ? $_GET['maxLoss'] : 0.01, isset($_GET['participation']) ? $_GET['participation'] : 0.1, isset($_GET['side']) && $_GET['side'] === 'buy' ? 'buy' : 'sell'));
            } elseif ($part === 'tolls') {
                tt_json(Token::tolls($mint), 200, 15);
            } elseif ($part === 'chart') {
                tt_json(Token::chart($mint), 200, 60);
            } elseif ($part === 'bots') {
                tt_json(Token::bots($mint), 200, 30);
            }
            $ov = Token::overview($mint);
            tt_json($ov, empty($ov['found']) ? 404 : 200, 30);
        }
        if (preg_match('#^/api/wallet/([1-9A-HJ-NP-Za-km-z]{32,44})/(holdings|trades|audit|pnl)$#', $path, $m)) {
            $addr = $m[1];
            $days = isset($_GET['days']) ? (int) $_GET['days'] : 30;
            if ($m[2] === 'holdings') {
                tt_json(Wallet::holdings($addr));
            } elseif ($m[2] === 'trades') {
                tt_json(Wallet::tradesSummary($addr, $days));
            } elseif ($m[2] === 'audit') {
                @set_time_limit(90);
                try {
                    // wait: seconds the fee lookup may wait for the Solana node (0 to 14, default 14). The wallet page
                    // asks with a short wait for a quick first answer, then again for the fees still missing.
                    $wait = isset($_GET['wait']) && is_scalar($_GET['wait']) ? max(0, min(14, (int) $_GET['wait'])) : null;
                    tt_json(Wallet::audit($addr, $days, isset($_GET['page']) ? (int) $_GET['page'] : 1, $wait));
                } catch (UpstreamError $e) {
                    if ($e->status !== 422) {
                        throw $e;
                    }
                    tt_json(array('error' => $e->getMessage()), 422);
                }
            } else {
                $d = CG::get('/onchain/wallets/' . $addr . '/pnl', array('networks' => 'solana', 'per_page' => 10), 900);
                tt_json(array('pnl' => $d ? tt_get($d, 'data.attributes') : null));
            }
        }
        if ($path === '/api/swap/quote') {
            try {
                tt_json(Swap::quote(
                    isset($_GET['side']) && $_GET['side'] === 'sell' ? 'sell' : 'buy',
                    isset($_GET['mint']) ? $_GET['mint'] : '',
                    isset($_GET['pay']) ? $_GET['pay'] : MINT_SOL,
                    isset($_GET['amount']) ? $_GET['amount'] : 0,
                    isset($_GET['slippageBps']) ? $_GET['slippageBps'] : 100
                ));
            } catch (UpstreamError $e) {
                tt_json(array('error' => $e->getMessage()), 422);
            }
        }
        if ($path === '/api/swap/build' && $method === 'POST') {
            $b = json_decode((string) file_get_contents('php://input'), true);
            try {
                tt_json(Swap::build(isset($b['quote']) ? $b['quote'] : null, isset($b['user']) ? $b['user'] : '', !empty($b['protect'])));
            } catch (UpstreamError $e) {
                tt_json(array('error' => $e->getMessage()), 422);
            }
        }
        if (preg_match('#^/api/tx/([1-9A-HJ-NP-Za-km-z]{60,100})$#', $path, $m)) {
            try {
                tt_json(Swap::status($m[1], isset($_GET['wallet']) ? $_GET['wallet'] : ''));
            } catch (UpstreamError $e) {
                tt_json(array('error' => $e->getMessage()), 422);
            }
        }
        if ($path === '/api/ops/log') {
            // For the operator only: the end of the app log, to see what failed for real visitors without host access.
            // Every configured secret and anything shaped like a bot token is blanked out first.
            if (!Limit::trusted()) {
                tt_json(array('error' => 'Forbidden'), 403);
            }
            $n = max(10, min(500, isset($_GET['n']) ? (int) $_GET['n'] : 200));
            $lines = array();
            $fp = @fopen(TT_DATA . '/app.log', 'r');
            if ($fp) {
                fseek($fp, 0, SEEK_END);
                $size = ftell($fp);
                fseek($fp, max(0, $size - 262144));
                $lines = array_slice(explode("\n", trim((string) stream_get_contents($fp))), -$n);
                fclose($fp);
            }
            $hide = array();
            foreach (array('COINGECKO_API_KEY', 'JUPITER_API_KEY', 'TELEGRAM_BOT_TOKEN', 'CRON_SECRET', 'TELEGRAM_WEBHOOK_SECRET', 'SOLANA_RPC_URL') as $k) {
                $v = (string) tt_env($k);
                if (strlen($v) >= 12) {
                    $hide[] = $v;
                }
            }
            foreach ($lines as $i => $l) {
                $l = str_replace($hide, '[secret]', $l);
                $lines[$i] = preg_replace('/\b\d{6,12}:[A-Za-z0-9_-]{30,}\b/', '[secret]', $l);
            }
            tt_json(array('lines' => $lines));
        }
        if ($path === '/api/warm') {
            // The secret travels in a header (URLs end up in access logs), is 16 characters or more and not the example.
            $want = (string) tt_env('CRON_SECRET');
            $got = isset($_SERVER['HTTP_X_CRON_SECRET']) ? (string) $_SERVER['HTTP_X_CRON_SECRET'] : '';
            if (strlen($want) < 16 || $want === 'change-me-to-a-long-random-string' || !hash_equals($want, $got)) {
                tt_json(array('error' => 'Forbidden'), 403);
            }
            @set_time_limit(120);
            Board::get();
            Funding::desk();
            Stocks::desk();
            // For the operator only: how full the data volume is, so the cleanup can be checked on the host.
            $total = @disk_total_space(TT_DATA);
            $free = @disk_free_space(TT_DATA);
            tt_json(array('ok' => true, 'budgetUsed' => Budget::used(),
                'diskUsedMB' => $total && $free !== false ? round(($total - $free) / 1048576, 1) : null,
                'diskTotalMB' => $total ? round($total / 1048576, 1) : null));
        }
        tt_json(array('error' => 'Unknown endpoint.'), 404);
    }

    /** A short guide for AI agents and crawlers (llmstxt.org). */
    private static function llms()
    {
        $b = tt_abs_url('');
        $tg = Tg::deepLink();
        return "# Tolltale\n\n> What a Solana trade really costs: a straight answer in everyday words, a full token scan (safety, developer, holders, first 70 buyers), live round trips by size, exit capacity, fill audits, funding carry and tokenized stock premiums. Data from the CoinGecko API (on-chain data by GeckoTerminal), Jupiter quotes and Solana RPC.\n\n"
            . "## Use it\n\n"
            . "- [MCP server]($b/mcp): Streamable HTTP, " . count(Mcp::tools()) . " read-only tools (plain_answer, token_scan, toll_check, plan_unwind, stop_loss_check, wallet_audit, lp_positions, portfolio_risk, weekend_gaps, pulse_feed, market_radar, token_intel, cohort_backtest, lp_pair_planner, screen_tokens, funding_rates, stock_tokens and more). Claude Code: `claude mcp add --transport http tolltale $b/mcp`\n"
            . "- [OpenAPI spec]($b/openapi.json): the JSON API, free, no key\n"
            . "- [Docs]($b/docs): curl examples, MCP setup, CLI, Blinks\n"
            . "- [CLI]($b/cli): `php tolltale.php toll JUP`\n"
            . "- [Method]($b/method): every formula behind the numbers\n\n"
            . "## Pages\n\n"
            . "- [Toll board]($b/): round-trip cost at \$100, \$1k, \$10k\n"
            . "- [Token check]($b/token/So11111111111111111111111111111111111111112): /token/{mint}\n"
            . "- [Token scan API]($b/api/token/So11111111111111111111111111111111111111112/scan): /api/token/{mint}/scan\n"
            . "- [Wallet check]($b/wallet): /wallet/{address}, five tabs as in the Telegram bot: holdings, trade costs, profit, pool deposits, daily risk\n"
            . "- [Pulse]($b/pulse): new launches with exit depth\n"
            . "- [Radar]($b/radar): movers, new listings, attention, sectors\n"
            . "- [LP desk]($b/lp): pool fees against price risk, and a wallet's pool deposits (LP positions)\n"
            . "- [Funding desk]($b/funding)\n"
            . "- [Stock tokens]($b/stocks)\n"
            . ($tg ? "- [Telegram bot]($tg): every feature with buttons; paste a token for its scan, tap any holder or buyer to open that wallet\n" : '');
    }

    private static function sitemap()
    {
        header('Content-Type: application/xml; charset=utf-8');
        $urls = array('/', '/learn', '/pulse', '/radar', '/risk', '/funding', '/stocks', '/treasury', '/watchlist', '/compare', '/screener', '/cohort', '/lp', '/docs', '/method', '/status', '/wallet');
        foreach (array_keys(Board::$majors) as $m) {
            $urls[] = '/token/' . $m;
        }
        $board = Cache::read('board:v1');
        if ($board && isset($board['v']['rows'])) {
            foreach ($board['v']['rows'] as $r) {
                $urls[] = '/token/' . $r['mint'];
            }
        }
        $urls = array_values(array_unique($urls));
        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($urls as $u) {
            echo '  <url><loc>' . h(tt_abs_url($u)) . '</loc><changefreq>hourly</changefreq></url>' . "\n";
        }
        echo '</urlset>';
        exit;
    }
}
