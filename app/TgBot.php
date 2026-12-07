<?php
/**
 * The Telegram bot: routing and the core screens (menu, help, alerts). Every feature of the web app has a screen
 * (TgMarket, TgToken, TgWallet, TgDemo). A button edits the message it sits on, so one card changes in place; a
 * typed command posts one card, shows a short "working" line while it computes, and then fills in.
 */
class TgBot
{
    /* ---------- core screens ---------- */

    public static function home($chat, $banner = '')
    {
        $linked = Tg::profileCodes($chat);
        $own = count(Tg::chatAlerts($chat));
        $n = $own;
        foreach ($linked as $c) {
            $n += count(Tg::alertsOf($c));
        }
        $status = ($linked ? '🔗 Linked to your Tolltale profile. ' : '') . '🔔 <b>' . $n . '</b> alert' . ($n === 1 ? '' : 's') . ' watched' . (Tg::isPaused($chat) ? ' (⏸️ paused)' : '') . ', checked every 2 minutes.';
        $text = ($banner !== '' ? $banner . "\n\n" : '') .
            "🚦 <b>Tolltale</b>\nKnow what a Solana trade really costs, before you make it.\n\n" .
            "👉 <b>Type any token name</b>, like <code>JUP</code> or <code>bonk</code>, and get a straight answer: is it cheap to buy, can you sell it again, and what is the one risk to know.\n\n" .
            "🔎 Check a token before you buy\n🎮 Practise with test money, no wallet needed\n👛 See what a wallet would really get if it sold\n🔔 Get told when a price or risk changes\n\n" . $status;
        return array($text, array(
            TgFmt::row(TgFmt::btn('🚦 Toll board', 'board'), TgFmt::btn('🔎 Token', 'find'), TgFmt::btn('⚡ Pulse', 'pulse:stretch')),
            TgFmt::row(TgFmt::btn('📡 Radar', 'radar:movers'), TgFmt::btn('🧪 Screener', 'scr:1'), TgFmt::btn('⚖️ Compare', 'cmp')),
            TgFmt::row(TgFmt::btn('💸 Funding', 'fund'), TgFmt::btn('📊 Stocks', 'stk:prem'), TgFmt::btn('🏦 Treasury', 'tre:stab')),
            TgFmt::row(TgFmt::btn('👛 Wallet', 'wallet'), TgFmt::btn('📐 Risk', 'risk'), TgFmt::btn('🧬 Cohort', 'coh:pumpswap')),
            TgFmt::row(TgFmt::btn('🎮 Demo', 'demo'), TgFmt::btn('🔔 Alerts', 'alerts'), TgFmt::btn('⛽ Fees', 'fees')),
            TgFmt::row(TgFmt::btn('📚 Learn', 'learn:0'), TgFmt::btn('📶 Status', 'status'), TgFmt::btn('❓ Help', 'help')),
            TgFmt::row(TgFmt::link('🌐 Open Tolltale', '/')),
        ), Tg::banner());
    }

    public static function help()
    {
        $text = "❓ <b>How to use Tolltale bot</b>\n\n🆕 <b>New here?</b> Just type a token name, like <code>SOL</code>, and read the answer at the top. Buttons change this message in place, so the chat stays tidy.\n\nEverything else, by command:\n\n" .
            "🔎 <b>Find</b>\n/board toll board  /pulse launches  /radar movers\n/screener  /compare JUP BONK WIF\n\n" .
            "🪙 <b>Tokens</b>\n/scan JUP or just type a ticker or paste a contract address: the full scan (market, safety, dev, holders, first 70 buyers, top traders, socials). \"In plain words\" turns it into a short answer; the buttons open stop-loss, exit plan, ladder, backtest, volatility, bots, holders, hedge, exchanges, intel, recovery, LP pools, swap and alerts.\n\n" .
            "💱 <b>Trade</b>\n/quote JUP 1000 a live quote with a Blink to sign in your wallet\n/demo  /buy JUP 100  /sell JUP test money\n\n" .
            "👛 <b>Wallets</b>\n/wallet ADDRESS what it holds, what its trades cost, profit, pool deposits, daily risk\n/positions ADDRESS pool deposits (LP positions)\n/risk JUP 5000 SOL 3000 how much these could lose in a day\n\n" .
            "📊 <b>Markets</b>\n/funding  /funding SOL  /stocks  /treasury  /pools SOL  /cohort  /fees\n\n" .
            "🔔 <b>Alerts</b>\n/alerts list, pause, delete. Set them from a token card or the funding screen; alerts from your web profile arrive here too once linked.\n\n" .
            "📚 /learn words explained   📶 /status   🔌 /stop unlink\n\n<i>Every number is a live measurement from Jupiter quotes, CoinGecko data and Solana, not advice.</i>";
        return array($text, array(TgFmt::row(TgFmt::btn('🏠 Menu', 'home'), TgFmt::link('🌐 Docs', '/docs'))));
    }

    public static function find()
    {
        $text = "🔎 <b>Check a token</b>\n\nType a ticker or a name (<code>JUP</code>, <code>bonk</code>) or paste a mint address. Or pick one:";
        $btns = array();
        foreach (Board::$majors as $mint => $sym) {
            $btns[] = TgFmt::btn('🪙 ' . $sym, 't:' . $mint);
        }
        $kb = TgFmt::grid($btns, 3);
        $kb[] = TgFmt::row(TgFmt::btn('🚦 Toll board', 'board'), TgFmt::btn('⬅️ Menu', 'home'));
        return array($text, $kb);
    }

    public static function walletAsk($chat)
    {
        Tg::ask($chat, 'wallet');
        return array("👛 <b>Wallet check</b>\n\nPaste a Solana wallet address. You get five tabs: Holdings (what it holds and the cash if it sold now), Trade costs, Profit, Pool deposits and Daily risk. The web page has the same five.\n\n<i>Read only: nothing is connected or signed.</i>",
            array(TgFmt::back()));
    }

    public static function compareAsk($chat)
    {
        Tg::ask($chat, 'compare');
        return array("⚖️ <b>Compare round trips</b>\n\nSend up to four tickers, for example:\n<code>JUP BONK WIF</code>", array(
            TgFmt::row(TgFmt::btn('⚖️ JUP BONK WIF', 'cmpx:JUP,BONK,WIF')), TgFmt::back()));
    }

    public static function risk($chat)
    {
        $ps = TgDemo::positions($chat);
        $text = TgWallet::riskText($ps);
        $text = ($ps ? "🎮 Your demo positions.\n\n" : '') . $text . "\n\n💡 Any portfolio: <code>/risk JUP 5000 SOL 3000 BONK 2000</code>, or a wallet's 📐 Risk tab.";
        return array($text, array(TgFmt::row(TgFmt::btn('🎮 Demo', 'demo'), TgFmt::btn('👛 Wallet', 'wallet'), TgFmt::btn('⬅️ Menu', 'home'))));
    }

    public static function alerts($chat)
    {
        $paused = Tg::isPaused($chat);
        $lines = array();
        $del = array();
        foreach (Tg::chatAlerts($chat) as $a) {
            $lines[] = (!empty($a['muted']) ? '🔕' : (!empty($a['srvHit']) ? '🔴' : '🟢')) . ' ' . TgFmt::e(self::describe($a));
            if (count($del) < 8) {
                $del[] = TgFmt::btn('🗑️ ' . self::shortLabel($a), 'ad:' . $a['id']);
            }
        }
        $web = array();
        foreach (Tg::profileCodes($chat) as $c) {
            foreach (Tg::alertsOf($c) as $a) {
                $web[] = (!empty($a['muted']) ? '🔕' : (!empty($a['srvHit']) ? '🔴' : '🟢')) . ' ' . TgFmt::e(self::describe($a));
            }
        }
        $text = '🔔 <b>My alerts</b>' . ($paused ? '  ⏸️ <b>paused</b>' : '') . "\n🟢 watching  🔴 triggered  🔕 muted\n\n" .
            '<b>Set here</b>' . ($lines ? "\n" . implode("\n", array_slice($lines, 0, 25)) : "\nNone yet. Open a token card and press 🔔 Alert, or a coin on 💸 Funding.") .
            "\n\n<b>From your web profile</b>" . ($web ? "\n" . implode("\n", array_slice($web, 0, 25)) : (Tg::profileCodes($chat) ? "\nNone." : "\nNot linked. Profile, Alerts on Telegram, Link Telegram.")) .
            "\n\n" . ($paused ? '⏸️ Nothing is sent until you resume.' : '✅ Checked on the server every 2 minutes, also with every tab closed.') . "\n" . TgFmt::stamp();
        $kb = TgFmt::grid($del, 2);
        $kb[] = TgFmt::row($paused ? TgFmt::btn('▶️ Resume', 'resume') : TgFmt::btn('⏸️ Pause', 'pause'), TgFmt::btn('🔄 Refresh', 'alerts'), TgFmt::link('🌐 Profile', '/profile#telegram'));
        $kb[] = TgFmt::back();
        return array($text, $kb);
    }

    private static function shortLabel($a)
    {
        $s = isset($a['symbol']) ? $a['symbol'] : (isset($a['coin']) ? strtoupper($a['coin']) : 'alert');
        if ($a['kind'] === 'price') {
            return $s . ($a['dir'] === 'below' ? ' stop' : ' target');
        }
        return $s . ' ' . $a['kind'];
    }

    public static function describe($a)
    {
        $sym = isset($a['symbol']) && $a['symbol'] !== '' ? $a['symbol'] : 'Token';
        $k = isset($a['kind']) ? $a['kind'] : (isset($a['amount']) ? 'watch' : '');
        if ($k === 'price') {
            return ($a['dir'] === 'below' ? '🛑 ' . $sym . ' stop at ' : '🎯 ' . $sym . ' target at ') . TgFmt::price($a['level']);
        }
        if ($k === 'funding') {
            $c = strtoupper((string) $a['coin']);
            try {
                foreach (Funding::desk()['coins'] as $x) {
                    if ($x['id'] === $a['coin']) {
                        $c = $x['symbol'];
                    }
                }
            } catch (Exception $e) {
                // keep the id
            }
            return '💸 ' . $c . ' funding ' . ($a['dir'] === 'diverge' ? 'venue ' . $a['level'] . ' points off the median' : ($a['dir'] === 'basis' ? 'basis past ' . $a['level'] . '%' : $a['dir'] . ' ' . $a['level'] . '% a year'));
        }
        if ($k === 'stock') {
            return '📊 ' . $sym . ' gap past ' . $a['level'] . '%';
        }
        if ($k === 'toll') {
            return '🚪 ' . $sym . ' selling $' . number_format((float) $a['usd']) . ' costs over ' . $a['level'] . '%';
        }
        if ($k === 'lp') {
            return '💧 LP position of ' . TgFmt::short($a['wallet']) . ' leaves its range';
        }
        if ($k === 'watch') {
            return '👀 ' . $sym . ' exit costs over ' . $a['alert'] . '%';
        }
        return '🔔 Alert';
    }

    private static function unlinkAsk()
    {
        return array("🔌 <b>Unlink this chat?</b>\n\nAlerts stop coming here, including the ones set in the bot. You can link again any time.",
            array(TgFmt::row(TgFmt::btn('✅ Yes, unlink', 'unlink!'), TgFmt::btn('↩️ Cancel', 'home'))));
    }

    /* ---------- updates ---------- */

    public static function handle($u)
    {
        if (isset($u['callback_query'])) {
            self::callback($u['callback_query']);
        } elseif (isset($u['message']['text'], $u['message']['chat']['id'])) {
            self::message($u['message']);
        }
    }

    private static function name($from)
    {
        return isset($from['username']) ? '@' . $from['username'] : (isset($from['first_name']) ? $from['first_name'] : 'you');
    }

    /** CoinGecko attribution under every card that shows market data, as the attribution guide asks (Telegram's limit is 4,096 characters). */
    private static function credit($s)
    {
        $line = "

🦎 <i>Price and market data provided by <a href=\"https://www.coingecko.com/en/api\">CoinGecko</a>. On-chain data provided by <a href=\"https://www.geckoterminal.com\">GeckoTerminal</a>.</i>";
        $visible = function ($h) { return mb_strlen(html_entity_decode(strip_tags($h), ENT_QUOTES, 'UTF-8'), 'UTF-8'); };
        if (strpos($s[0], 'provided by <a') === false && $visible($s[0]) + $visible($line) < 4000) {
            $s[0] .= $line;
        }
        return $s;
    }

    private static function safe($fn)
    {
        try {
            return $fn();
        } catch (Exception $e) {
            return array('⏳ That data is not available right now (' . TgFmt::e($e->getMessage()) . "). Try again in a minute.", array(TgFmt::row(TgFmt::btn('⬅️ Menu', 'home'))));
        } catch (Error $e) {
            tt_log('telegram screen error: ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine());
            return array('⚠️ Something went wrong building that screen. Try another one.', array(TgFmt::row(TgFmt::btn('⬅️ Menu', 'home'))));
        }
    }

    /** Typed text: a command, a pasted address or a token name. Returns a function that builds the card. */
    private static function command($text, $chat, $from)
    {
        if (preg_match('#^/start(?:@\w+)?\s+([a-f0-9]{24})$#', $text, $x)) {
            Tg::linkChat($x[1], $chat, self::name($from));
            return function () use ($chat) { return TgBot::home($chat, "✅ <b>Linked!</b> Alerts from your Tolltale profile now reach you here, also with every tab closed."); };
        }
        if (preg_match('#^/start(?:@\w+)?\s+t_([1-9A-HJ-NP-Za-km-z]{32,44})$#', $text, $x)) {
            $m = $x[1];
            return function () use ($m) { return TgScan::card($m); };
        }
        if (preg_match('#^/start(?:@\w+)?\s+w_([1-9A-HJ-NP-Za-km-z]{32,44})$#', $text, $x)) {
            $w = $x[1];
            return function () use ($w) { return TgWallet::screen('hold', $w); };
        }
        if (preg_match('#^/start(?:@\w+)?\s+(board|pulse|radar|funding|stocks|treasury|demo|alerts|learn)$#', $text, $x)) {
            $text = '/' . $x[1];
        }
        if (!preg_match('#^/([a-z]+)(?:@\w+)?\s*(.*)$#is', $text, $m)) {
            // Not a command: a pasted address, an answer to a question, or a token name.
            $q = trim($text);
            $ask = Tg::ask($chat);
            if ($ask === 'compare') {
                Tg::ask($chat, '');
                $list = preg_split('/[\s,]+/', $q, -1, PREG_SPLIT_NO_EMPTY);
                return function () use ($list) { return TgMarket::compare($list); };
            }
            if (tt_is_address($q)) {
                Tg::ask($chat, '');
                $type = $ask === 'wallet' ? 'wallet' : Rpc::addressType($q);
                return $type === 'token'
                    ? function () use ($q) { return TgScan::card($q); }
                    : function () use ($q) { return TgWallet::screen('hold', $q); };
            }
            return function () use ($q) { return TgBot::lookup($q); };
        }
        $cmd = strtolower($m[1]);
        $arg = trim($m[2]);
        $words = preg_split('/\s+/', $arg, -1, PREG_SPLIT_NO_EMPTY);
        switch ($cmd) {
            case 'start':
            case 'menu':
                return function () use ($chat) { return TgBot::home($chat); };
            case 'help':
                return function () { return TgBot::help(); };
            case 'board':
                return function () { return TgMarket::board(); };
            case 'toll':
            case 'scan':
            case 'check':
            case 'price':
            case 'token':
                return $arg === '' ? function () { return TgBot::find(); } : function () use ($arg) { return TgBot::lookup($arg); };
            case 'quote':
            case 'swap':
                return function () use ($words) {
                    $mint = Mcp::resolve(isset($words[0]) ? $words[0] : 'SOL');
                    $usd = isset($words[1]) ? (int) $words[1] : 100;
                    $usd = $usd >= 5000 ? 10000 : ($usd >= 500 ? 1000 : 100);
                    return TgToken::sub('swap', 'b' . $usd, $mint, 0);
                };
            case 'pulse':
                return function () use ($arg) { return TgMarket::pulse($arg !== '' ? strtolower($arg) : 'stretch'); };
            case 'radar':
                return function () use ($arg) { return TgMarket::radar($arg !== '' ? strtolower($arg) : 'movers'); };
            case 'screener':
                return function () use ($arg) { return TgMarket::screener($arg !== '' ? $arg : '1'); };
            case 'compare':
                return $words ? function () use ($words) { return TgMarket::compare($words); } : function () use ($chat) { return TgBot::compareAsk($chat); };
            case 'funding':
                if ($arg !== '') {
                    $sym = strtoupper($arg);
                    return function () use ($sym) {
                        foreach (Funding::desk()['coins'] as $c) {
                            if (strtoupper($c['symbol']) === $sym) {
                                return TgMarket::fundingCoin($c['id']);
                            }
                        }
                        return TgMarket::funding();
                    };
                }
                return function () { return TgMarket::funding(); };
            case 'stocks':
                return function () use ($arg) { return TgMarket::stocks(stripos($arg, 'week') !== false ? 'wknd' : 'prem'); };
            case 'treasury':
                return function () { return TgMarket::treasury('stab'); };
            case 'cohort':
                return function () use ($arg) { return TgMarket::cohort($arg !== '' ? strtolower($arg) : 'pumpswap'); };
            case 'fees':
                return function () { return TgMarket::fees(); };
            case 'status':
                return function () { return TgMarket::status(); };
            case 'learn':
                return function () { return TgMarket::learn(0); };
            case 'wallet':
                return $arg !== '' ? function () use ($arg) { return TgWallet::screen('hold', $arg); } : function () use ($chat) { return TgBot::walletAsk($chat); };
            case 'positions':
                return $arg !== '' ? function () use ($arg) { return TgWallet::screen('lp', $arg); } : function () use ($chat) { return TgBot::walletAsk($chat); };
            case 'pools':
                return function () use ($arg) { return TgToken::sub('lp', '-', Mcp::resolve($arg !== '' ? $arg : 'SOL'), 0); };
            case 'risk':
                if (count($words) >= 2) {
                    return function () use ($words) {
                        $ps = array();
                        for ($i = 0; $i + 1 < count($words); $i += 2) {
                            $ps[] = array('mint' => Mcp::resolve($words[$i]), 'usd' => (float) str_replace(array('$', ','), '', $words[$i + 1]));
                        }
                        return array(TgWallet::riskText($ps), array(TgFmt::back()));
                    };
                }
                return function () use ($chat) { return TgBot::risk($chat); };
            case 'demo':
                return function () use ($chat) { return TgDemo::screen($chat); };
            case 'buy':
                return function () use ($words, $chat) {
                    $mint = Mcp::resolve(isset($words[0]) ? $words[0] : '');
                    $usd = isset($words[1]) ? (float) str_replace(array('$', ','), '', $words[1]) : 100;
                    $r = TgDemo::buy($chat, $mint, max(1, min(100000, $usd)));
                    return TgDemo::screen($chat, '✅ <b>Bought</b> ' . TgFmt::amount($r['amount']) . ' for $' . number_format($usd, 2) . ' test USDC, toll ' . TgFmt::usd($r['tollUsd']) . "\n\n");
                };
            case 'sell':
                return function () use ($words, $chat) {
                    $mint = Mcp::resolve(isset($words[0]) ? $words[0] : '');
                    $r = TgDemo::sell($chat, $mint);
                    return TgDemo::screen($chat, '✅ <b>Sold</b> for ' . TgFmt::usd($r['usd']) . ' test USDC, toll ' . TgFmt::usd($r['tollUsd']) . "\n\n");
                };
            case 'alerts':
            case 'status_alerts':
                return function () use ($chat) { return TgBot::alerts($chat); };
            case 'stop':
                return function () { return TgBot::unlinkAsk(); };
        }
        return function () use ($chat) { return array("🤔 I do not know that command.\n\n" . TgBot::help()[0], TgBot::home($chat)[1]); };
    }

    private static function message($m)
    {
        $chat = $m['chat']['id'];
        $text = trim($m['text']);
        $fn = self::command($text, $chat, isset($m['from']) ? $m['from'] : array());
        // Post a short "working" card first, then replace it with the result: the chat shows one card per request.
        $quick = preg_match('#^/(start|menu|help|stop|alerts)\b#', $text) && !preg_match('#^/start\s+(t_|w_)#', $text);
        if ($quick) {
            $s = self::safe($fn);
            Tg::sendCard($chat, $s[0], $s[1], isset($s[2]) ? $s[2] : null);
            return;
        }
        $mid = null;
        try {
            $r = Tg::sendCard($chat, '⏳ Working on it…', array());
            $mid = isset($r['message_id']) ? $r['message_id'] : null;
        } catch (Exception $e) {
            $mid = null;
        }
        $s = self::credit(self::safe($fn));
        $banner = isset($s[2]) ? $s[2] : null;
        if ($mid) {
            Tg::edit($chat, $mid, $s[0], $s[1], $banner);
        } else {
            Tg::sendCard($chat, $s[0], $s[1], $banner);
        }
    }

    /** A typed ticker, name or mint: the best match's token card. */
    public static function lookup($q)
    {
        $q = trim($q);
        if (tt_is_address($q)) {
            return TgScan::card($q);
        }
        $r = Search::query(substr($q, 0, 40));
        $first = isset($r['results'][0]) ? $r['results'][0] : null;
        if (!$first) {
            return array('🤔 No Solana token found for <b>' . TgFmt::e($q) . '</b>. Try a ticker like <code>JUP</code>, paste a mint, or tap a button.', array(TgFmt::row(TgFmt::btn('🔎 Popular tokens', 'find'), TgFmt::btn('⬅️ Menu', 'home'))));
        }
        return TgScan::card($first['mint']);
    }

    /** Routes that take a few seconds show a "working" line first. */
    private static function isSlow($data)
    {
        return (bool) preg_match('#^(w:|coh:|cmpx:|x:(hold|hedg|cex|lp|bt|intl|bots|exit|ladr|swap|demo|stop|rec|vol|alrt):|t:|ta:|tp:|pulse:|radar:|scr:|fd:|stk:|tre:|risk|demo)#', $data);
    }

    private static function route($data, $chat)
    {
        if ($data === 'home') {
            return self::home($chat);
        }
        if ($data === 'help') {
            return self::help();
        }
        if ($data === 'find') {
            return self::find();
        }
        if ($data === 'wallet') {
            return self::walletAsk($chat);
        }
        if ($data === 'cmp') {
            return self::compareAsk($chat);
        }
        if ($data === 'risk') {
            return self::risk($chat);
        }
        if ($data === 'alerts' || $data === 'pause' || $data === 'resume' || strpos($data, 'ad:') === 0) {
            return self::alerts($chat);
        }
        if ($data === 'board') {
            return TgMarket::board();
        }
        if ($data === 'fund') {
            return TgMarket::funding();
        }
        if ($data === 'fees') {
            return TgMarket::fees();
        }
        if ($data === 'status') {
            return TgMarket::status();
        }
        if ($data === 'demo') {
            return TgDemo::screen($chat);
        }
        if (preg_match('#^(pulse|radar|scr|stk|tre|coh|learn|fd|fa|cmpx):(.*)$#', $data, $x)) {
            switch ($x[1]) {
                case 'pulse':
                    return TgMarket::pulse($x[2]);
                case 'radar':
                    return TgMarket::radar($x[2]);
                case 'scr':
                    return TgMarket::screener($x[2]);
                case 'stk':
                    return TgMarket::stocks($x[2]);
                case 'tre':
                    return TgMarket::treasury($x[2]);
                case 'coh':
                    return TgMarket::cohort($x[2]);
                case 'learn':
                    return TgMarket::learn((int) $x[2]);
                case 'fd':
                    return TgMarket::fundingCoin($x[2]);
                case 'fa':
                    $sym = $x[2];
                    foreach (Funding::desk()['coins'] as $c) {
                        if ($c['id'] === $x[2]) {
                            $sym = $c['symbol'];
                        }
                    }
                    Tg::addChatAlert($chat, array('kind' => 'funding', 'coin' => $x[2], 'symbol' => $sym, 'dir' => 'above', 'level' => 20));
                    $s = TgMarket::fundingCoin($x[2]);
                    $s[0] = '✅ <b>Alert set</b>: ' . TgFmt::e($sym) . " funding above 20% a year.\n\n" . $s[0];
                    return $s;
                case 'cmpx':
                    return TgMarket::compare(explode(',', $x[2]));
            }
        }
        if (strpos($data, 'dm:') === 0) {
            if ($data === 'dm:reset') {
                return array("♻️ <b>Reset the demo account?</b>\n\nBalances go back to 10 SOL and 1,000 USDC and the trade history is cleared.", array(TgFmt::row(TgFmt::btn('✅ Yes, reset', 'dm:reset!'), TgFmt::btn('↩️ Cancel', 'demo'))));
            }
            if ($data === 'dm:reset!') {
                TgDemo::reset($chat);
                return TgDemo::screen($chat, "♻️ <b>Reset.</b> 10 SOL and 1,000 USDC of test money.\n\n");
            }
            if (preg_match('#^dm:bstop:([a-z0-9]+)$#', $data, $x)) {
                TgDemo::botStop($chat, $x[1]);
                return TgDemo::screen($chat, "⏹️ <b>Bot stopped.</b> Any position it held was sold at a live quote.\n\n");
            }
            if (preg_match('#^dm:sell:([1-9A-HJ-NP-Za-km-z]{32,44})$#', $data, $x)) {
                try {
                    $r = TgDemo::sell($chat, $x[1]);
                    return TgDemo::screen($chat, '✅ <b>Sold</b> for ' . TgFmt::usd($r['usd']) . ' test USDC, toll ' . TgFmt::usd($r['tollUsd']) . "\n\n");
                } catch (Exception $e) {
                    return TgDemo::screen($chat, '⚠️ ' . TgFmt::e($e->getMessage()) . "\n\n");
                }
            }
        }
        if (preg_match('#^t:([1-9A-HJ-NP-Za-km-z]{32,44})$#', $data, $x)) {
            return TgScan::card($x[1]);
        }
        if (preg_match('#^tp:([1-9A-HJ-NP-Za-km-z]{32,44})$#', $data, $x)) {
            return TgToken::card($x[1]);
        }
        if (preg_match('#^ta:(100|1000|10000):([1-9A-HJ-NP-Za-km-z]{32,44})$#', $data, $x)) {
            return TgToken::card($x[2], (int) $x[1]);
        }
        if (preg_match('#^x:([a-z]+):([A-Za-z0-9_]+|-):([1-9A-HJ-NP-Za-km-z]{32,44})$#', $data, $x)) {
            return TgToken::sub($x[1], $x[2], $x[3], $chat);
        }
        if (preg_match('#^w:([a-z]+):([1-9A-HJ-NP-Za-km-z]{32,44})$#', $data, $x)) {
            return TgWallet::screen($x[1], $x[2]);
        }
        return self::home($chat);
    }

    private static function callback($cq)
    {
        $data = isset($cq['data']) ? (string) $cq['data'] : '';
        $chat = isset($cq['message']['chat']['id']) ? $cq['message']['chat']['id'] : null;
        $mid = isset($cq['message']['message_id']) ? $cq['message']['message_id'] : null;
        $toast = null;
        if ($data === 'pause' || $data === 'resume') {
            Tg::setPaused($chat, $data === 'pause');
            $toast = $data === 'pause' ? '⏸️ Alerts paused' : '▶️ Alerts resumed';
        } elseif ($data === 'unlink!') {
            Tg::unlinkChat($chat);
            $toast = '🔌 Unlinked';
        } elseif (strpos($data, 'm:') === 0) {
            $toast = Tg::mute(substr($data, 2)) ? '🔕 Muted' : 'Already gone';
        } elseif (strpos($data, 'ad:') === 0) {
            Tg::delChatAlert($chat, substr($data, 3));
            $toast = '🗑️ Alert deleted';
        } elseif (preg_match('#^x:share:-:([1-9A-HJ-NP-Za-km-z]{32,44})$#', $data, $x)) {
            Tg::answer($cq['id'], self::shareCard($chat, $x[1]));
            return;
        }
        Tg::answer($cq['id'], $toast);
        if ($chat === null || $mid === null) {
            return;
        }
        if (strpos($data, 'm:') === 0) {
            $old = isset($cq['message']['text']) ? $cq['message']['text'] : '';
            Tg::edit($chat, $mid, TgFmt::e($old) . "\n\n🔕 <b>Muted.</b> This alert will not fire again.", array());
            return;
        }
        if ($data === 'unlink!') {
            Tg::edit($chat, $mid, "🔌 <b>Unlinked.</b> No more alerts here.\n\nLink again any time from your Tolltale profile, or set alerts from a token card.", array(TgFmt::row(TgFmt::btn('🏠 Menu', 'home'))));
            return;
        }
        if (self::isSlow($data)) {
            Tg::edit($chat, $mid, '⏳ Loading live data…', array());
        }
        $s = self::safe(function () use ($data, $chat) { return TgBot::route($data, $chat); });
        if (self::isSlow($data) || in_array($data, array('board', 'fund', 'fees', 'status', 'find'), true)) {
            $s = self::credit($s);
        }
        Tg::edit($chat, $mid, $s[0], $s[1], isset($s[2]) ? $s[2] : null);
    }

    /** Sends the token's share card as a photo (a new message: a picture cannot replace a text card). */
    private static function shareCard($chat, $mint)
    {
        $base = tt_public_base();
        if (strpos($base, 'https://') !== 0) {
            return 'The share card needs the site on a public https address.';
        }
        try {
            $ov = Token::overview($mint);
            $sym = !empty($ov['found']) ? $ov['token']['symbol'] : 'token';
            Tg::call('sendPhoto', array('chat_id' => $chat, 'photo' => $base . '/og/token/' . $mint . '.png?t=' . (int) floor(time() / 600),
                'caption' => '🖼️ ' . $sym . ': what a round trip costs right now. Forward it, or share the link: ' . $base . '/token/' . $mint,
                'reply_markup' => array('inline_keyboard' => array(array(array('text' => '🪙 ' . $sym . ' card', 'callback_data' => 't:' . $mint))))), 30);
            return '🖼️ Card sent';
        } catch (Exception $e) {
            tt_log('telegram share card failed: ' . $e->getMessage());
            return 'Could not send the card right now.';
        }
    }
}
