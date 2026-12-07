<?php
/**
 * The bot's token scan card (app/Scan.php): the straight answer on top, then market, safety, developer, holders,
 * the first 70 buyers, top traders, socials and links, laid out as short trees. The legend screen explains every term.
 */
class TgScan
{
    public static function card($mint)
    {
        $s = Scan::token($mint);
        if (empty($s['found'])) {
            return array('🤔 GeckoTerminal does not track a Solana token at that address.', array(TgFmt::row(TgFmt::btn('🔎 Popular tokens', 'find'), TgFmt::btn('⬅️ Menu', 'home'))));
        }
        $e = function ($v) { return TgFmt::e($v); };
        $L = array();

        // Head: name, where it started, age, the contract address to copy.
        $L[] = '🪙 <b>' . $e($s['name']) . '</b> ($' . $e($s['symbol']) . ')' . ($s['trendingRank'] ? '  🔥 <b>#' . $s['trendingRank'] . '</b> trending now' : '');
        $sub = array();
        $ln = $s['launch'];
        if ($ln['pad']) {
            $sub[] = '🚀 ' . ($ln['graduated'] ? 'Started on ' . $e($ln['pad']) . ', now trades on ' . $e($ln['migratedTo'] ? $ln['migratedTo'] : 'a normal pool')
                : 'On ' . $e($ln['pad']) . ($ln['progress'] !== null ? ', ' . round($ln['progress']) . '% of the way to a normal pool' : ''));
        }
        if ($ln['createdAt']) {
            $sub[] = '🌱 ' . self::age($ln['createdAt']) . ' old';
        }
        if ($s['coingeckoId']) {
            $sub[] = '🦎 listed on CoinGecko';
        }
        if ($sub) {
            $L[] = implode(' · ', $sub);
        }
        $L[] = '<code>' . $e($mint) . '</code> 👈 tap to copy';
        $L[] = '';

        // The straight answer, one line.
        try {
            $a = Answer::token($mint, 1000);
            $word = array('good' => 'Good to go', 'careful' => 'Be careful', 'avoid' => 'Avoid');
            // "Avoid FEPE: ..." already says the verdict; "Cheap to trade ..." needs it in front.
            $head = $e($a['headline']);
            $L[] = $a['emoji'] . ' ' . (stripos($a['headline'], $word[$a['verdict']]) === 0 ? '<b>' . $head . '</b>' : '<b>' . $word[$a['verdict']] . '.</b> ' . $head);
            $L[] = '';
        } catch (Exception $ex) {
            // The rest of the scan stands on its own.
        }

        // Price and trading.
        $c = $s['change'];
        $moves = array();
        foreach (array('m5' => '5 min', 'h1' => '1 hour', 'h24' => '24 hours') as $k => $lab) {
            if ($c[$k] !== null) {
                $moves[] = $lab . ' ' . TgFmt::pct($c[$k], true);
            }
        }
        $m = array('Price ' . self::px($s['priceUsd']) . ($moves ? ': ' . implode(', ', $moves) : ''));
        $m[] = ($s['isFdv'] ? 'Value of all its tokens: ' : 'Market value: ') . TgFmt::usd($s['mcapUsd']) . ($s['isFdv'] ? '' : ' (price × tokens out there)');
        $ath = $s['ath'];
        if ($ath) {
            $atTop = $ath['fromAth'] !== null && $ath['fromAth'] > -0.005;
            // A CoinGecko ATH is a price (the supply was different then); a pool-candle ATH times the fixed supply is a value.
            if ($ath['source'] === 'CoinGecko') {
                $m[] = $atTop ? '🏔️ At its highest price ever right now' : '🏔️ Highest price ever ' . self::px($ath['priceUsd']) . ', ' . TgFmt::ago($ath['at']) . ': now ' . TgFmt::pct(-$ath['fromAth']) . ' lower';
            } elseif ($ath['mcapUsd']) {
                $m[] = $atTop ? '🏔️ At its highest value right now' : '🏔️ Highest value ' . TgFmt::usd($ath['mcapUsd']) . ', ' . TgFmt::ago($ath['at']) . ': now ' . TgFmt::pct(-$ath['fromAth']) . ' lower';
            }
        }
        $m[] = '💧 Money in its pools ' . ($s['liquidityUsd'] > 0 ? TgFmt::usd($s['liquidityUsd']) : 'not reported yet') . ' · traded in 24 hours ' . TgFmt::usd($s['volume24h']);
        $h1 = $s['trades']['h1'];
        $m[] = 'Last hour: 🟢 ' . number_format($h1['buys']) . ' buys, 🔴 ' . number_format($h1['sells']) . ' sells (' . TgFmt::usd($h1['volumeUsd']) . ' traded)';
        try {
            $t = Token::tolls($mint);
            $rt = null;
            foreach (isset($t['rows']) ? $t['rows'] : array() as $row) {
                if ((int) $row['usd'] === 1000 && !empty($row['ok'])) {
                    $rt = $row['roundTrip'];
                }
            }
            $x3 = isset($t['exit']['p3']) ? $t['exit']['p3'] : null;
            if ($rt !== null) {
                $m[] = '🚦 Buy $1,000 and sell right back: you lose ' . TgFmt::pct(max(0, $rt)) . ($rt < 0.01 ? ' (cheap)' : ($rt < 0.03 ? '' : ' (expensive)'));
            }
            if ($x3) {
                $m[] = '🚪 Biggest sale that loses under 3%: ' . ($x3['bound'] === 'above' ? 'over ' : '') . TgFmt::usd($x3['usd']);
            }
        } catch (Exception $ex) {
            // Jupiter may not route this token yet.
        }
        $L[] = '📊 <b>Price and trading</b>';
        $L = array_merge($L, self::tree($m));
        $L[] = '';

        // Safety.
        $sec = $s['security'];
        $sf = array();
        $sf[] = $sec['mintOff'] === null ? '❔ Unknown whether more tokens can be made' : ($sec['mintOff'] ? '✅ No one can make more tokens' : '⛔ The creator can still make more tokens, so your share can shrink');
        $sf[] = $sec['freezeOff'] === null ? '❔ Unknown whether tokens can be frozen' : ($sec['freezeOff'] ? '✅ No one can freeze your tokens' : '⛔ The creator can freeze your tokens');
        $hp = array('no' => '✅ Selling works (passed the trap check)', 'yes' => '⛔ Looks like a trap: you may not be able to sell', 'unknown' => '❔ No trap check for this token');
        $sf[] = $hp[$sec['honeypot']];
        if ($sec['lpLockedPct'] !== null) {
            $lk = round($sec['lpLockedPct']);
            $sf[] = $lk >= 90 ? '🔒 ' . $lk . '% of the pool money is locked, so it cannot be pulled out' : '⚠️ Only ' . $lk . '% of the pool money is locked: the rest can be pulled out';
        }
        if ($sec['gtScore'] !== null) {
            $sf[] = ($sec['gtScore'] >= 70 ? '✅' : ($sec['gtScore'] >= 40 ? '🟡' : '⚠️')) . ' Trust score ' . $sec['gtScore'] . '/100 from GeckoTerminal' . ($sec['gtVerified'] ? ', verified' : '');
        }
        foreach ($sec['extensions'] as $x) {
            $sf[] = '⛔ ' . $e($x);
        }
        $b = $s['buyers'];
        if ($b && $b['bundled']['wallets'] > 0) {
            $sf[] = '📦 ' . TgFmt::plural($b['bundled']['wallets'], 'wallet') . ' bought ' . ($b['bundled']['pct'] < 0.01 ? 'a tiny share' : self::num($b['bundled']['pct']) . '%') . ' the second it launched, often the creator' . ($b['bundled']['pct'] >= 10 ? ' ⚠️' : '');
        }
        $L[] = '🔐 <b>Safety checks</b>';
        $L = array_merge($L, self::tree($sf));
        $L[] = '';

        // The creator's wallet: tap it to open the wallet card.
        $d = $s['dev'];
        if ($d) {
            $dl = array('Holds ' . ($d['holdingPct'] !== null ? self::num($d['holdingPct']) . '% of the tokens' : 'an unknown share') . ($d['sol'] !== null ? ' · ' . self::sol($d['sol']) . ' SOL in the wallet' : ''));
            if ($d['boughtPct'] !== null) {
                $what = array('out' => 'then sold it all 🚪', 'part' => 'then sold some 🌓', 'hold' => 'and still holds it 💎', 'add' => 'and bought more ➕');
                $dl[] = 'Bought ' . self::num($d['boughtPct']) . '% at launch, ' . $what[$d['status']];
            }
            $L[] = '😎 <b>Creator</b> ' . TgFmt::walletLink($d['address']) . ' 👈 tap to open';
            $L = array_merge($L, self::tree($dl));
            $L[] = '';
        }

        // Holders: each top 10 share opens that wallet.
        $h = $s['holders'];
        if ($h['top']) {
            $top10 = $h['top10PeoplePct'];
            $hl = array();
            if (isset($h['source']) && $h['source'] === 'traders') {
                $hl[] = 'ℹ️ Too new for CoinGecko\'s holder list, so these are the wallets that traded it, by what they hold now. A holder that never traded is not counted';
            }
            $hl[] = 'The 10 biggest wallets own ' . self::num($top10) . '%' . ($top10 > 30 ? ' ⚠️ over 30%: a few people can crash the price' : ' ✅ under 30%: well spread');
            $hl[] = 'Their shares, tap one to open that wallet:';
            $cells = array_map(function ($r) { return TgFmt::walletLink($r['address'], TgScan::num($r['pct']) . '%'); }, $h['top']);
            foreach (array_chunk($cells, 5) as $chunk) {
                $hl[] = implode(' · ', $chunk);
            }
            if ($h['labelledPct'] > 0) {
                $hl[] = '🏊 Pools, exchanges and programs hold ' . self::num($h['labelledPct']) . '% more (not counted above)';
            }
            if ($h['fresh']) {
                $hl[] = $h['fresh']['week'] > 0
                    ? '🆕 Brand-new wallets in the top 10: ' . $h['fresh']['day'] . ' made today, ' . $h['fresh']['week'] . ' this week. One person can hide behind new wallets'
                    : '✅ No brand-new wallets in the top 10';
            }
            $L[] = '👥 <b>Holders</b>' . ($h['count'] ? ': ' . number_format($h['count']) . ' wallets' : '');
            $L = array_merge($L, self::tree($hl));
            $L[] = '';
        } else {
            $L[] = '👥 <b>Holders</b>';
            $L = array_merge($L, self::tree(array('No holder list for this token yet. Try Refresh in a few minutes.')));
            $L[] = '';
        }

        // First buyers: each dot opens that buyer's wallet.
        if ($b) {
            $bl = array(
                'They bought ' . self::num($b['boughtPct']) . '% of the supply in total' . ($b['boughtPct'] > 100 ? ', counting repeat buys,' : '') . ' and hold ' . self::num($b['nowPct']) . '% now',
                '🤖 ' . TgFmt::plural($b['snipers'], 'bot') . ' bought in the first second',
                '💎 ' . $b['hold'] . ' still hold · ➕ ' . $b['added'] . ' bought more · 🌓 ' . $b['soldPart'] . ' sold some · 🚪 ' . $b['soldAll'] . ' sold everything',
            );
            $L[] = '🎯 <b>First ' . $b['n'] . ' buyers</b> (in the first ' . TgFmt::plural($b['minutes'], 'minute') . ')';
            $L = array_merge($L, self::tree($bl));
            $icon = array('hold' => '🟢', 'add' => '🔵', 'part' => '🟡', 'out' => '🔴');
            $dots = array_map(function ($x) use ($icon) { return TgFmt::walletLink($x['w'], $icon[$x['s']]); }, $b['dots']);
            foreach (array_chunk($dots, 10) as $chunk) {
                $L[] = implode('', $chunk);
            }
            $L[] = '<i>👆 Tap a dot to open that buyer\'s wallet. 🟢 holds · 🔵 bought more · 🟡 sold some · 🔴 sold all</i>';
            $L[] = '';
        }

        // The biggest winners on this token.
        $tr = $s['traders'];
        if ($tr) {
            $L[] = '🏆 <b>Biggest winners</b> (top ' . $tr['n'] . ' traders by profit)';
            $L = array_merge($L, self::tree(array('The best one is up ' . TgFmt::signedUsd($tr['bestUsd']) . ' · together they cashed out ' . TgFmt::usd($tr['realizedUsd']) . ' · ' . $tr['holding'] . ' still hold some')));
            $L[] = '';
        }

        // Socials (their links are buttons below).
        $so = $s['socials'];
        $soc = array();
        $socBtn = array();
        $names = array('x' => array('𝕏', '𝕏 X'), 'telegram' => array('Telegram', '💬 Telegram'), 'website' => array('Website', '🌐 Site'), 'discord' => array('Discord', '🎮 Discord'));
        foreach ($names as $k => $lab) {
            $soc[] = $lab[0] . ($so[$k] ? ' ✅' : ' ❌');
            if ($so[$k]) {
                $socBtn[] = TgFmt::url($lab[1], $so[$k]);
            }
        }
        $L[] = '🔗 ' . implode(' · ', $soc);
        if ($s['notes']) {
            $L[] = '<i>Not available right now: ' . $e(implode('; ', $s['notes'])) . '</i>';
        }
        $L[] = '<i>Scanned ' . TgFmt::ago($s['updated']) . '. Wallet balances read live on Solana. Not financial advice.</i>';

        $n = function ($label, $sub, $arg = '-') use ($mint) { return TgFmt::btn($label, TgToken::navFor($mint, $sub, $arg)); };
        $kb = array(
            TgFmt::row($n('💱 Swap', 'swap', 'b100'), $n('🎮 Demo buy', 'demo', 'menu'), $n('🔔 Alert', 'alrt', 'menu')),
            TgFmt::row(TgFmt::btn('📖 In plain words', 'tp:' . $mint), $n('❓ What these mean', 'legend'), TgFmt::btn('🔄 Refresh', 't:' . $mint)),
            TgFmt::row($s['mainPool'] ? TgFmt::url('📈 Chart', 'https://www.geckoterminal.com/solana/pools/' . $s['mainPool']) : null,
                $s['coingeckoId'] ? TgFmt::url('🦎 CoinGecko', 'https://www.coingecko.com/en/coins/' . $s['coingeckoId']) : null,
                TgFmt::url('🔍 Solscan', 'https://solscan.io/token/' . $mint)),
            TgFmt::row(TgFmt::url('🔎 Search CA', 'https://x.com/search?q=' . $mint . '&f=live'), TgFmt::url('🫧 Bubbles', 'https://app.bubblemaps.io/sol/token/' . $mint),
                TgFmt::url('🛡️ RugCheck', 'https://rugcheck.xyz/tokens/' . $mint)),
            $socBtn,
            TgFmt::row($n('🛑 Stop-loss', 'stop', '10_1'), $n('🧩 Exit plan', 'exit', '100'), $n('🪜 Ladder', 'ladr', '10')),
            TgFmt::row($n('📈 Backtest', 'bt', 'sma'), $n('📉 Volatility', 'vol'), $n('🤖 Bots', 'bots')),
            TgFmt::row($n('🐳 Holders', 'hold'), $n('🛡️ Hedge', 'hedg'), $n('🏦 vs Exchanges', 'cex')),
            TgFmt::row($n('📰 Intel', 'intl', 'sup'), $n('⏱️ Recovery', 'rec'), $n('💧 LP pools', 'lp')),
            TgFmt::row($n('🖼️ Share card', 'share'), TgFmt::link('🌐 Web', '/token/' . $mint), TgFmt::btn('⬅️ Menu', 'home')),
        );
        return array(self::fit($L), $kb, $s['image'] ? $s['image'] : null);
    }

    /**
     * Telegram applies at most 100 formatted pieces (bold, italics, links, code) per message. Leave room for the
     * CoinGecko credit (3), then shed styling before any link: bold inside the trees, italics, the titles' bold.
     * Only then unlink from the end, so every holder share and every buyer dot stays a link whenever it can.
     */
    private static function fit($L, $max = 96)
    {
        $count = function ($lines) { return preg_match_all('#<(b|i|a|code|u|s)[\s>]#', implode("\n", $lines)); };
        $shed = array(
            function ($k, $l) { return (strpos($l, '├ ') === 0 || strpos($l, '└ ') === 0) ? preg_replace('#</?b>#', '', $l) : $l; },
            function ($k, $l) { return preg_replace('#</?i>#', '', $l); },
            function ($k, $l) { return $k === 0 ? $l : preg_replace('#</?b>#', '', $l); },
        );
        foreach ($shed as $f) {
            foreach ($L as $k => $l) {
                if ($count($L) <= $max) {
                    break 2;
                }
                $L[$k] = $f($k, $l);
            }
        }
        for ($k = count($L) - 1; $k >= 0 && $count($L) > $max; $k--) {
            while ($count($L) > $max && preg_match('#<a href="[^"]*">([^<]+)</a>(?!.*<a href)#u', $L[$k])) {
                $L[$k] = preg_replace('#<a href="[^"]*">([^<]+)</a>(?!.*<a href)#u', '$1', $L[$k], 1);
            }
        }
        return implode("\n", $L);
    }

    /** Every term on the scan, in everyday words. */
    public static function legend($mint)
    {
        $text = "❓ <b>What the scan means</b>\n\n" .
            "🚀 <b>Where it started</b>: sites like Pump.fun sell a new token on a price curve. Once enough is bought, it moves to a normal trading pool.\n" .
            "📊 <b>Market value</b>: the price times the tokens out there. <b>Value of all its tokens</b> also counts tokens not released yet.\n" .
            "🏔️ <b>Highest</b>: its peak price or value, and how far below it the token is now.\n" .
            "💧 <b>Money in its pools</b>: what your buy or sell trades against. Less money means bigger price jumps when you trade.\n" .
            "🚦 <b>Buy \$1,000 and sell right back</b>: what you would lose doing that now, from live Jupiter prices. Under 1% is cheap.\n" .
            "🚪 <b>Biggest sale under 3%</b>: the most you can sell at once while losing less than 3% to the price drop your sale causes.\n\n" .
            "🔐 <b>Make more tokens</b>: if the creator still can, your share can shrink. <b>Freeze</b>: if the creator still can, your tokens can be locked.\n" .
            "🪤 <b>Trap check</b>: GeckoTerminal's test that people can actually sell. A trap (\"honeypot\") lets you buy but not sell.\n" .
            "🔒 <b>Pool money locked</b>: money that cannot be pulled out of the pool. When it is pulled out (a \"rug pull\"), the price collapses.\n" .
            "✅ <b>Trust score</b>: GeckoTerminal's 0 to 100 score from the pool, trading, holders and token info.\n" .
            "📦 <b>Bought the second it launched</b>: wallets that bought in the same instant the token was made. Often the creator's own wallets.\n\n" .
            "😎 <b>Creator</b>: the wallet that made the token, what it holds now and whether it sold. Tap it to open that wallet.\n" .
            "👥 <b>10 biggest wallets</b>: their share of all tokens, pools and exchanges left out. Above 30%, a few people can crash the price. Tap a share to open that wallet.\n" .
            "🆕 <b>Brand-new wallets</b>: made in the last day or week. Many at the top can mean one person spread their tokens out.\n\n" .
            "🎯 <b>First buyers</b>: the first 70 wallets to buy, and what they did since, read on Solana now: 🟢 still hold · 🔵 bought more · 🟡 sold some · 🔴 sold all. Tap any dot to open that wallet.\n" .
            "🤖 <b>Bots</b>: bought in the first second, faster than any person (\"snipers\").\n\n" .
            "🏆 <b>Biggest winners</b>: the 50 wallets with the most profit on this token, from CoinGecko. <b>Cashed out</b> is profit already sold.";
        return array($text, array(
            TgFmt::row(TgFmt::btn('🔬 Back to the scan', 't:' . $mint), TgFmt::btn('📖 In plain words', 'tp:' . $mint)),
            TgFmt::back(),
        ));
    }

    /** "├ a", "├ b", "└ c". */
    private static function tree($lines)
    {
        $lines = array_values(array_filter($lines));
        $out = array();
        foreach ($lines as $i => $l) {
            $out[] = ($i === count($lines) - 1 ? '└ ' : '├ ') . $l;
        }
        return $out;
    }

    /** Tiny prices with the zero count in subscript: 0.00001948 is $0.0₄1948. */
    public static function px($v)
    {
        if (!$v || !is_numeric($v)) {
            return 'n/a';
        }
        if ($v >= 0.0001) {
            return TgFmt::price($v);
        }
        // 1.9480e-05: the exponent gives the zeros after the point (4), the mantissa the digits (1948).
        list($mant, $exp) = explode('e', sprintf('%.3e', $v));
        $zeros = -(int) $exp - 1;
        $digits = str_replace('.', '', $mant);
        $sub = strtr((string) $zeros, array('0' => '₀', '1' => '₁', '2' => '₂', '3' => '₃', '4' => '₄', '5' => '₅', '6' => '₆', '7' => '₇', '8' => '₈', '9' => '₉'));
        return '$0.0' . $sub . $digits;
    }

    public static function num($v)
    {
        if ($v === null) {
            return 'n/a';
        }
        if ($v > 0 && $v < 0.01) {
            return '<0.01';
        }
        return $v >= 10 ? number_format($v, 1) : rtrim(rtrim(number_format($v, 2), '0'), '.');
    }

    private static function sol($v)
    {
        return $v >= 1 ? number_format($v, 2) : rtrim(rtrim(number_format($v, 4), '0'), '.');
    }

    private static function age($ts)
    {
        $s = max(0, time() - (int) $ts);
        if ($s < 3600) {
            return max(1, floor($s / 60)) . ' min';
        }
        if ($s < 172800) {
            return floor($s / 3600) . 'h';
        }
        if ($s < 86400 * 365) {
            return floor($s / 86400) . ' days';
        }
        return round($s / (86400 * 365), 1) . ' years';
    }
}
