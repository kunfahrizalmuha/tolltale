<?php
/**
 * Telegram transport and storage for the Tolltale bot (screens and replies live in TgBot).
 *
 * Updates arrive by webhook when the site has a public https address (each button press answers at once), and by
 * polling getUpdates otherwise (local runs). The webhook URL follows the site's public address, so a new tunnel
 * address is picked up on the next visit. Linking needs no account: the profile opens t.me/<bot>?start=<code> and
 * /start <code> pairs that browser's random 96-bit code with the chat. Only alert rules are stored (data/tg).
 */
class Tg
{
    const PROFILE_VERSION = 5;

    public static function enabled()
    {
        return tt_env('TELEGRAM_BOT_TOKEN') !== '';
    }

    private static function base()
    {
        return rtrim(tt_env('TELEGRAM_API_BASE', 'https://api.telegram.org'), '/') . '/bot' . tt_env('TELEGRAM_BOT_TOKEN');
    }

    public static function call($method, $params = array(), $timeout = 15)
    {
        // Plain curl rather than Http::postJson: Telegram explains a refusal in the body ("message is not modified",
        // "chat not found"), and that text is needed.
        $ch = curl_init(self::base() . '/' . $method);
        curl_setopt_array($ch, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_TIMEOUT => $timeout,
            CURLOPT_HTTPHEADER => array('Content-Type: application/json'), CURLOPT_POSTFIELDS => json_encode($params ? $params : new stdClass(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)));
        $raw = curl_exec($ch);
        $err = curl_error($ch);
        curl_close($ch);
        $d = json_decode((string) $raw, true);
        if (!is_array($d)) {
            throw new UpstreamError('Telegram ' . $method . ': no answer' . ($err ? ' (' . $err . ')' : ''));
        }
        if (empty($d['ok'])) {
            throw new UpstreamError('Telegram ' . $method . ': ' . tt_get($d, 'description', 'error'));
        }
        return $d['result'];
    }

    /** The secret Telegram sends with every webhook call, derived from the bot token so nothing else is stored. */
    /** The bot's commands, for its menu and the docs page. */
    public static function commands()
    {
        return array(
            'menu' => 'Main menu: every Tolltale feature', 'board' => 'Toll board: what a $1,000 round trip costs', 'scan' => 'Token scan: dev, holders, first buyers, safety: /scan JUP', 'toll' => 'Token card: /toll JUP',
            'quote' => 'Live swap quote and Blink: /quote JUP 1000', 'pulse' => 'New launches with exit depth', 'radar' => 'Movers, listings, attention, sectors',
            'screener' => 'Pass, watch or avoid by toll and mint powers', 'compare' => 'Round trips side by side: /compare JUP BONK',
            'funding' => 'Perp funding, venues and carry: /funding SOL', 'stocks' => 'Stock token premiums and weekend gaps', 'treasury' => 'Stablecoin and LST exits, depegs, SOL treasuries',
            'wallet' => 'A wallet: what it holds, trade costs, profit, pool deposits, daily risk', 'positions' => 'Pool deposits (LP positions) of a wallet', 'pools' => 'Pools of a token: fees earned against price risk',
            'risk' => 'Portfolio risk: /risk JUP 5000 SOL 3000', 'cohort' => 'Launch cohort backtest, dead pools included', 'demo' => 'Demo account with test money',
            'buy' => 'Demo buy: /buy JUP 100', 'sell' => 'Demo sell: /sell JUP', 'alerts' => 'Your alerts: list, pause, delete', 'fees' => 'Priority fees and the Jito tip',
            'status' => 'Data status', 'learn' => 'Words explained', 'help' => 'All commands', 'stop' => 'Unlink this chat');
    }

    /** A t.me link that opens the bot, optionally on a card (t_<mint>, w_<wallet>). Null without a bot. */
    public static function deepLink($payload = '')
    {
        if (!self::enabled()) {
            return null;
        }
        try {
            $bot = self::bot();
        } catch (Exception $e) {
            return null;
        }
        return $bot ? 'https://t.me/' . $bot . ($payload !== '' ? '?start=' . $payload : '') : null;
    }

    /** The webhook's secret token: TELEGRAM_WEBHOOK_SECRET when set (rotate it without a new bot token), else derived from the token. */
    public static function secret()
    {
        $own = preg_replace('/[^A-Za-z0-9_-]/', '', (string) tt_env('TELEGRAM_WEBHOOK_SECRET'));
        return strlen($own) >= 16 ? substr($own, 0, 256) : substr(hash('sha256', 'tolltale-telegram-hook:' . tt_env('TELEGRAM_BOT_TOKEN')), 0, 48);
    }

    public static function bot()
    {
        // Keyed by the token, so a new token never shows an old bot name.
        return Cache::remember('tg:bot:' . substr(md5(tt_env('TELEGRAM_BOT_TOKEN')), 0, 10), 86400, function () {
            $me = Tg::call('getMe');
            return isset($me['username']) ? $me['username'] : null;
        }, 86400 * 7);
    }

    /* ---------- storage ---------- */
    private static function dir()
    {
        $d = TT_DATA . '/tg';
        if (!is_dir($d . '/alerts')) {
            @mkdir($d . '/alerts', 0775, true);
        }
        return $d;
    }

    private static function load($name, $def)
    {
        $f = self::dir() . '/' . $name . '.json';
        $d = is_file($f) ? json_decode((string) file_get_contents($f), true) : null;
        return is_array($d) ? $d : $def;
    }

    private static function save($name, $data)
    {
        $f = self::dir() . '/' . $name . '.json';
        // A temporary name of its own per write, so two writers never rename each other's half written file.
        $tmp = $f . '.' . getmypid() . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($tmp, json_encode($data), LOCK_EX) === false || !@rename($tmp, $f)) {
            @unlink($tmp);
        }
    }

    /**
     * Reads, changes and saves one browser's alerts under a lock, so the alert round, the browser's sync and the bot's
     * buttons never overwrite each other's changes. $fn gets the stored file (or null) and returns what to save, or
     * null to leave it as it is.
     */
    private static function alter($code, $fn)
    {
        $lk = @fopen(self::dir() . '/alerts/' . $code . '.lock', 'c');
        if ($lk) {
            flock($lk, LOCK_EX);
        }
        try {
            $new = $fn(self::load('alerts/' . $code, null));
            if (is_array($new)) {
                self::save('alerts/' . $code, $new);
            }
            return $new;
        } finally {
            if ($lk) {
                flock($lk, LOCK_UN);
                fclose($lk);
            }
        }
    }

    public static function validCode($c)
    {
        return is_string($c) && preg_match('/^[a-f0-9]{24}$/', $c);
    }

    /* ---------- webhook ---------- */

    public static function webhookMode()
    {
        $w = self::load('webhook', array());
        return !empty($w['url']);
    }

    /** Points the bot's webhook at this site's public address when it has one, and sets the bot's menu and texts. */
    public static function ensureHook($force = false)
    {
        $base = tt_public_base();
        if (strpos($base, 'https://') !== 0) {
            return array('mode' => 'polling', 'why' => 'no public https address yet');
        }
        $want = $base . '/api/tg/hook';
        $w = self::load('webhook', array());
        if ($force || empty($w['url']) || $w['url'] !== $want || time() - (int) $w['set'] > 86400) {
            self::call('setWebhook', array('url' => $want, 'secret_token' => self::secret(), 'allowed_updates' => array('message', 'callback_query'), 'max_connections' => 10));
            self::save('webhook', array('url' => $want, 'set' => time()));
        }
        $p = self::load('profile', array());
        if ($force || empty($p['v']) || $p['v'] < self::PROFILE_VERSION) {
            $cmds = self::commands();
            $list = array();
            foreach ($cmds as $c => $d) {
                $list[] = array('command' => $c, 'description' => $d);
            }
            self::call('setMyCommands', array('commands' => $list));
            self::call('setMyDescription', array('description' => "Tolltale shows what a Solana trade really costs: a full token scan (dev, holders, first 70 buyers, snipers, safety), round trips by size, the largest sale under a set loss, stop-loss checks, launches, movers, funding, stock tokens, wallet checks (tap any holder or buyer to open it), pool deposits, a demo account and alerts. Every feature of the website, with buttons.\n\nLive from Jupiter quotes, CoinGecko data and Solana. Press Start."));
            self::call('setMyShortDescription', array('short_description' => 'What a Solana trade really costs, and alerts when your stops, funding or LP ranges hit.'));
            $p['v'] = self::PROFILE_VERSION;
            $p['set'] = time();
            self::save('profile', $p);
        }
        $avatar = TT_ROOT . '/assets/brand/tolltale-telegram-avatar.jpg';
        if (is_file($avatar) && ($force || empty($p['photo']) || $p['photo'] !== md5_file($avatar))) {
            self::setProfilePhoto($avatar);
            $p = self::load('profile', array());
            $p['photo'] = md5_file($avatar);
            self::save('profile', $p);
        }
        return array('mode' => 'webhook', 'url' => $want);
    }

    /** Sets the bot's profile photo (Bot API setMyProfilePhoto: a static JPG uploaded as multipart). */
    public static function setProfilePhoto($file)
    {
        $ch = curl_init(self::base() . '/setMyProfilePhoto');
        curl_setopt_array($ch, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_TIMEOUT => 60,
            CURLOPT_POSTFIELDS => array('photo' => json_encode(array('type' => 'static', 'photo' => 'attach://avatar')), 'avatar' => new CURLFile($file, 'image/jpeg', 'avatar.jpg'))));
        $d = json_decode((string) curl_exec($ch), true);
        curl_close($ch);
        if (empty($d['ok'])) {
            throw new UpstreamError('Telegram setMyProfilePhoto: ' . (isset($d['description']) ? $d['description'] : 'no answer'));
        }
        return true;
    }

    /* ---------- sending ---------- */

    /** Drops empty button rows (a link button is left out when the site has no public address). */
    private static function keys($kb)
    {
        return array('inline_keyboard' => array_values(array_filter($kb ? $kb : array(), function ($row) { return is_array($row) && count($row) > 0; })));
    }

    /** The banner shown above the menu card: a large link preview of an image on the site, so the card stays text and editable. */
    public static function banner()
    {
        $b = tt_public_base();
        return strpos($b, 'https://') === 0 ? $b . '/assets/brand/tolltale-telegram-banner.png?v=1' : null;
    }

    private static function preview($url)
    {
        return $url ? array('url' => $url, 'prefer_large_media' => true, 'show_above_text' => true) : array('is_disabled' => true);
    }

    public static function sendCard($chat, $html, $kb, $banner = null)
    {
        $p = array('chat_id' => $chat, 'text' => $html, 'parse_mode' => 'HTML', 'link_preview_options' => self::preview($banner), 'reply_markup' => self::keys($kb));
        try {
            return self::call('sendMessage', $p);
        } catch (UpstreamError $e) {
            if (!$banner) {
                throw $e;
            }
            $p['link_preview_options'] = self::preview(null);
            return self::call('sendMessage', $p);
        }
    }

    /** Replaces a message's text and buttons in place. An unchanged message is fine and returns false. */
    public static function edit($chat, $mid, $html, $kb, $banner = null)
    {
        $p = array('chat_id' => $chat, 'message_id' => $mid, 'text' => $html, 'parse_mode' => 'HTML', 'link_preview_options' => self::preview($banner), 'reply_markup' => self::keys($kb));
        try {
            self::call('editMessageText', $p);
            return true;
        } catch (UpstreamError $e) {
            if ($banner && stripos($e->getMessage(), 'not modified') === false) {
                try {
                    $p['link_preview_options'] = self::preview(null);
                    self::call('editMessageText', $p);
                    return true;
                } catch (UpstreamError $e2) {
                    $e = $e2;
                }
            }
            if (stripos($e->getMessage(), 'not modified') === false) {
                tt_log('telegram edit failed: ' . $e->getMessage());
            }
            return false;
        }
    }

    public static function answer($id, $text = null)
    {
        try {
            self::call('answerCallbackQuery', array_filter(array('callback_query_id' => $id, 'text' => $text)));
        } catch (UpstreamError $e) {
            tt_log('telegram answer failed: ' . $e->getMessage());
        }
    }

    public static function send($chat, $text)
    {
        return self::sendCard($chat, htmlspecialchars($text, ENT_QUOTES, 'UTF-8'), array());
    }

    /* ---------- links, chats, alerts ---------- */

    public static function linkChat($code, $chat, $name)
    {
        $links = self::load('links', array());
        $links[$code] = array('chat' => $chat, 'name' => $name, 'linked' => time());
        // At most 3 linked browsers per chat (the chat's own alerts are not counted): the oldest link goes first.
        $mine = array();
        foreach ($links as $c => $l) {
            if ($l['chat'] == $chat && $c !== self::chatCode($chat)) {
                $mine[$c] = (int) $l['linked'];
            }
        }
        asort($mine);
        foreach (array_slice(array_keys($mine), 0, max(0, count($mine) - 3)) as $old) {
            unset($links[$old]);
        }
        self::save('links', $links);
    }

    public static function codesFor($chat)
    {
        $out = array();
        foreach (self::load('links', array()) as $code => $l) {
            if ($l['chat'] == $chat) {
                $out[] = $code;
            }
        }
        return $out;
    }

    /**
     * Alerts set in the bot itself live under a code derived from the chat, stored like a linked browser's, so the
     * same checks, mute buttons and pause apply. Flagged "bot" so the menu can tell them from a linked profile.
     */
    public static function chatCode($chat)
    {
        return substr(sha1('tolltale-chat:' . $chat), 0, 24);
    }

    public static function addChatAlert($chat, $a)
    {
        $code = self::chatCode($chat);
        $links = self::load('links', array());
        if (!isset($links[$code])) {
            $links[$code] = array('chat' => $chat, 'name' => 'this chat', 'linked' => time(), 'bot' => true);
            self::save('links', $links);
        }
        $a['id'] = base_convert((string) time(), 10, 36) . substr(md5(json_encode($a) . mt_rand()), 0, 4);
        $a['srvHit'] = false;
        self::alter($code, function ($f) use ($a) {
            $f = $f ? $f : array('alerts' => array(), 'watch' => array());
            $f['alerts'][] = $a;
            $f['alerts'] = array_slice($f['alerts'], -50);
            return $f;
        });
        return $a;
    }

    public static function chatAlerts($chat)
    {
        return self::alertsOf(self::chatCode($chat));
    }

    public static function delChatAlert($chat, $id)
    {
        $code = self::chatCode($chat);
        self::alter($code, function ($f) use ($id) {
            if (!$f || !isset($f['alerts'])) {
                return null;
            }
            $f['alerts'] = array_values(array_filter($f['alerts'], function ($a) use ($id) { return $a['id'] !== $id; }));
            return $f;
        });
    }

    /** Codes of browsers linked to this chat (alerts set in the bot not included). */
    public static function profileCodes($chat)
    {
        $out = array();
        foreach (self::load('links', array()) as $code => $l) {
            if ($l['chat'] == $chat && empty($l['bot'])) {
                $out[] = $code;
            }
        }
        return $out;
    }

    /** Chat state for a question the bot asked ("send a wallet address"), cleared once answered. */
    public static function ask($chat, $what = null)
    {
        $c = self::load('chats', array());
        if ($what === null) {
            $v = isset($c[(string) $chat]['ask']) ? $c[(string) $chat]['ask'] : null;
            return $v && time() - $v['t'] < 600 ? $v['what'] : null;
        }
        $c[(string) $chat]['ask'] = $what === '' ? null : array('what' => $what, 't' => time());
        self::save('chats', $c);
        return $what;
    }

    public static function alertsOf($code)
    {
        $f = self::load('alerts/' . $code, array('alerts' => array(), 'watch' => array()));
        return array_merge($f['alerts'], $f['watch']);
    }

    public static function isPaused($chat)
    {
        $c = self::load('chats', array());
        return !empty($c[(string) $chat]['paused']);
    }

    public static function setPaused($chat, $on)
    {
        $c = self::load('chats', array());
        $c[(string) $chat]['paused'] = (bool) $on;
        self::save('chats', $c);
    }

    public static function unlinkChat($chat)
    {
        $links = self::load('links', array());
        foreach ($links as $code => $l) {
            if ($l['chat'] == $chat) {
                unset($links[$code]);
                @unlink(self::dir() . '/alerts/' . $code . '.json');
            }
        }
        self::save('links', $links);
    }

    /** Key for the Mute button: the start of the link code and a short hash of the alert. Fits in 64 bytes. */
    private static function muteKey($code, $a)
    {
        $id = isset($a['id']) ? 'a' . $a['id'] : 'w' . (isset($a['mint']) ? $a['mint'] : '');
        return substr($code, 0, 12) . ':' . substr(md5($id), 0, 10);
    }

    public static function mute($key)
    {
        list($pre, $h) = array_pad(explode(':', $key, 2), 2, '');
        foreach (self::load('links', array()) as $code => $l) {
            if (strpos($code, $pre) !== 0) {
                continue;
            }
            $done = self::alter($code, function ($f) use ($code, $pre, $h) {
                foreach (array('alerts', 'watch') as $g) {
                    foreach ($f && isset($f[$g]) ? $f[$g] : array() as $i => $a) {
                        if (self::muteKey($code, $a) === $pre . ':' . $h) {
                            $f[$g][$i]['muted'] = true;
                            return $f;
                        }
                    }
                }
                return null;
            });
            if ($done !== null) {
                return true;
            }
        }
        return false;
    }

    /** Reads new updates by polling, for sites without a public https address. Webhook mode skips this. */
    public static function poll()
    {
        if (self::webhookMode()) {
            return;
        }
        $lock = fopen(self::dir() . '/poll.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX)) {
            return;
        }
        $st = self::load('state', array('offset' => 0));
        try {
            $ups = self::call('getUpdates', array('offset' => (int) $st['offset'], 'timeout' => 0, 'allowed_updates' => array('message', 'callback_query')), 20);
        } catch (Exception $e) {
            flock($lock, LOCK_UN);
            throw $e;
        }
        foreach ($ups as $u) {
            $st['offset'] = $u['update_id'] + 1;
            self::save('state', $st);
            try {
                TgBot::handle($u);
            } catch (Exception $e) {
                tt_log('telegram update failed: ' . $e->getMessage());
            }
        }
        self::save('state', $st);
        flock($lock, LOCK_UN);
    }

    public static function status($code)
    {
        $links = self::load('links', array());
        return self::validCode($code) && isset($links[$code]) ? $links[$code] : null;
    }

    /** Called by the profile while it waits for the user to press Start. */
    public static function link($code)
    {
        if (!self::validCode($code)) {
            throw new UpstreamError('Bad link code.');
        }
        if (!self::status($code)) {
            self::poll();
        }
        $l = self::status($code);
        return array('linked' => (bool) $l, 'name' => $l ? $l['name'] : null);
    }

    /** An alert a browser may sync: a known kind with the fields that kind needs, addresses and numbers checked. */
    private static function validAlert($a)
    {
        if (!is_array($a) || !isset($a['id'], $a['kind']) || !is_scalar($a['id']) || strlen((string) $a['id']) > 40 || !is_string($a['kind'])) {
            return false;
        }
        $num = function ($k) use ($a) {
            return isset($a[$k]) && is_numeric($a[$k]) && is_finite((float) $a[$k]);
        };
        $addr = function ($k) use ($a) {
            return isset($a[$k]) && is_string($a[$k]) && tt_is_address($a[$k]);
        };
        $dir = isset($a['dir']) && in_array($a['dir'], array('above', 'below'), true);
        switch ($a['kind']) {
            case 'price':
                return $addr('mint') && $dir && $num('level') && $a['level'] > 0;
            case 'toll':
                return $addr('mint') && $num('usd') && $a['usd'] > 0 && $a['usd'] <= 1e8 && $num('level') && $a['level'] > 0;
            case 'stock':
                return $addr('mint') && $num('level');
            case 'funding':
                return isset($a['coin']) && is_string($a['coin']) && preg_match('/^[a-z0-9-]{1,60}$/', $a['coin']) && $dir && $num('level');
            case 'lp':
                return $addr('wallet');
        }
        return false;
    }

    /** Stores the alert rules of a linked browser; hit and mute states from the server are kept per alert. */
    public static function sync($code, $alerts, $watch)
    {
        if (!self::status($code)) {
            return array('linked' => false);
        }
        $n = 0;
        self::alter($code, function ($old) use ($alerts, $watch, &$n) {
            $old = $old ? $old : array('alerts' => array(), 'watch' => array());
            $was = array();
            foreach ($old['alerts'] as $a) {
                $was['a' . $a['id']] = $a;
            }
            foreach ($old['watch'] as $w) {
                $was['w' . $w['mint']] = $w;
            }
            $keep = array('id', 'kind', 'coin', 'dir', 'level', 'mint', 'symbol', 'usd', 'wallet', 'out', 'amount', 'alert');
            $clean = function ($x, $k) use ($keep, $was) {
                $o = array_intersect_key(is_array($x) ? $x : array(), array_flip($keep));
                foreach ($o as $f => $v) {
                    // Plain values only, and short: the symbol is shown in Telegram messages.
                    if (!is_scalar($v)) {
                        unset($o[$f]);
                    } elseif (is_string($v)) {
                        $o[$f] = mb_substr($v, 0, $f === 'symbol' ? 24 : 64);
                    }
                }
                $o['srvHit'] = isset($was[$k]) ? !empty($was[$k]['srvHit']) : !empty($x['hit']);
                if (!empty($was[$k]['muted'])) {
                    $o['muted'] = true;
                }
                return $o;
            };
            $a2 = array();
            foreach (is_array($alerts) ? $alerts : array() as $a) {
                if (count($a2) < 30 && self::validAlert($a)) {
                    $a2[] = $clean($a, 'a' . $a['id']);
                }
            }
            $w2 = array();
            foreach (is_array($watch) ? $watch : array() as $w) {
                if (count($w2) < 30 && is_array($w) && isset($w['mint'], $w['alert'], $w['amount']) && tt_is_address((string) $w['mint'])
                    && is_numeric($w['alert']) && $w['alert'] > 0 && is_numeric($w['amount']) && $w['amount'] > 0) {
                    $w2[] = $clean($w, 'w' . $w['mint']);
                }
            }
            $n = count($a2) + count($w2);
            return array('alerts' => $a2, 'watch' => $w2, 'updated' => time());
        });
        return array('linked' => true, 'alerts' => $n);
    }

    public static function unlink($code)
    {
        $links = self::load('links', array());
        if (self::validCode($code) && isset($links[$code])) {
            try {
                self::sendCard($links[$code]['chat'], "🔌 <b>Unlinked</b> from your Tolltale profile. No more alerts here.\n\nLink again any time from the profile page.", array());
            } catch (Exception $e) {
                tt_log('telegram unlink message failed: ' . $e->getMessage());
            }
            unset($links[$code]);
            self::save('links', $links);
            @unlink(self::dir() . '/alerts/' . $code . '.json');
        }
        return array('linked' => false);
    }

    public static function test($code)
    {
        $l = self::status($code);
        if (!$l) {
            throw new UpstreamError('This browser is not linked to Telegram.');
        }
        $s = TgBot::home($l['chat'], "🧪 <b>Test from Tolltale</b>: alerts from this browser arrive here.");
        self::sendCard($l['chat'], $s[0], $s[1], isset($s[2]) ? $s[2] : null);
        return array('sent' => true);
    }

    private static function emoji($a, $group)
    {
        if ($group === 'watch') {
            return '👀';
        }
        $k = isset($a['kind']) ? $a['kind'] : '';
        if ($k === 'price') {
            return $a['dir'] === 'below' ? '🛑' : '🎯';
        }
        $map = array('funding' => '💸', 'stock' => '📊', 'toll' => '🚪', 'lp' => '💧');
        return isset($map[$k]) ? $map[$k] : '🔔';
    }

    /** Checks every linked browser's alerts and sends one message per alert that has just triggered. */
    public static function run()
    {
        $out = array('browsers' => 0, 'checked' => 0, 'sent' => 0, 'errors' => 0);
        $scope = Budget::$scope;
        Budget::$scope = 'alerts';
        try {
            self::ensureHook();
        } catch (Exception $e) {
            tt_log('telegram webhook setup failed: ' . $e->getMessage());
        }
        try {
            self::poll();
        } catch (Exception $e) {
            tt_log('telegram poll failed: ' . $e->getMessage());
            $out['errors']++;
        }
        $ctx = array();
        $chats = self::load('chats', array());
        // Price alerts are priced in batches of 30 mints, one CoinGecko call per batch, at most 90 mints a round (the
        // ones the most alerts watch first, so made-up mints cannot crowd real ones out or run up the bill), and a
        // price is fetched again once it is four minutes old.
        $mints = array();
        foreach (self::load('links', array()) as $code => $l) {
            $f = self::load('alerts/' . $code, null);
            foreach ($f && isset($f['alerts']) ? $f['alerts'] : array() as $a) {
                if (isset($a['kind'], $a['mint']) && $a['kind'] === 'price' && empty($a['muted']) && tt_is_address((string) $a['mint'])) {
                    $mints[$a['mint']] = (isset($mints[$a['mint']]) ? $mints[$a['mint']] : 0) + 1;
                }
            }
        }
        uksort($mints, function ($x, $y) use ($mints) {
            return $mints[$y] - $mints[$x] ?: strcmp($x, $y);
        });
        $ctx['prices'] = array();
        foreach (array_chunk(array_slice(array_keys($mints), 0, 90), 30) as $chunk) {
            try {
                $ctx['prices'] += Swap::prices($chunk, 240);
            } catch (Exception $e) {
                $out['errors']++;
            }
        }
        foreach (self::load('links', array()) as $code => $l) {
            $f = self::load('alerts/' . $code, null);
            if (!$f) {
                continue;
            }
            $out['browsers']++;
            $paused = !empty($chats[(string) $l['chat']]['paused']);
            $changed = false;
            foreach (array('alerts', 'watch') as $group) {
                foreach ($f[$group] as &$a) {
                    if (!empty($a['muted'])) {
                        continue;
                    }
                    $out['checked']++;
                    try {
                        $r = $group === 'watch' ? Alerts::watch($a, $ctx) : Alerts::check($a, $ctx);
                    } catch (Exception $e) {
                        $out['errors']++;
                        continue;
                    }
                    if ($r === null) {
                        continue;
                    }
                    if ($r['hit'] && empty($a['srvHit']) && !$paused) {
                        $kb = array(array_values(array_filter(array(
                            $r['link'] && strpos($r['link'], 'https://') === 0 ? array('text' => '📊 Open on Tolltale', 'url' => $r['link']) : null,
                            array('text' => '🔕 Mute this alert', 'callback_data' => 'm:' . self::muteKey($code, $a)),
                        ))));
                        try {
                            self::sendCard($l['chat'], self::emoji($a, $group) . ' <b>' . htmlspecialchars($r['title'], ENT_QUOTES, 'UTF-8') . "</b>\n\n" . htmlspecialchars($r['body'], ENT_QUOTES, 'UTF-8') . "\n\n<i>🕒 " . gmdate('j M, H:i') . ' UTC</i>', $kb);
                            $out['sent']++;
                        } catch (Exception $e) {
                            $out['errors']++;
                            continue;
                        }
                    }
                    if ($r['hit'] !== !empty($a['srvHit'])) {
                        $a['srvHit'] = $r['hit'];
                        $changed = true;
                    }
                }
                unset($a);
            }
            if ($changed) {
                // The rules may have changed while the checks ran: write back only the hit flags, onto what is stored.
                $hits = array();
                foreach (array('alerts', 'watch') as $g) {
                    foreach ($f[$g] as $a) {
                        $hits[$g . ':' . ($g === 'watch' ? (isset($a['mint']) ? $a['mint'] : '') : (isset($a['id']) ? $a['id'] : ''))] = !empty($a['srvHit']);
                    }
                }
                self::alter($code, function ($cur) use ($hits) {
                    if (!$cur) {
                        return null;
                    }
                    foreach (array('alerts', 'watch') as $g) {
                        foreach (isset($cur[$g]) ? $cur[$g] : array() as $i => $a) {
                            $k = $g . ':' . ($g === 'watch' ? (isset($a['mint']) ? $a['mint'] : '') : (isset($a['id']) ? $a['id'] : ''));
                            if (isset($hits[$k])) {
                                $cur[$g][$i]['srvHit'] = $hits[$k];
                            }
                        }
                    }
                    $cur['checked'] = time();
                    return $cur;
                });
            }
        }
        // Paper bots on the bot's demo accounts trade on new 4 hour candles; each trade is reported in its chat.
        try {
            foreach (TgDemo::tickBots() as $chat => $msgs) {
                foreach ($msgs as $m) {
                    try {
                        self::sendCard($chat, $m, array(array(array('text' => '🎮 Demo account', 'callback_data' => 'demo'))));
                        $out['sent']++;
                    } catch (Exception $e) {
                        $out['errors']++;
                    }
                }
            }
        } catch (Exception $e) {
            tt_log('telegram paper bots failed: ' . $e->getMessage());
        }
        Budget::$scope = $scope;
        return $out;
    }
}
