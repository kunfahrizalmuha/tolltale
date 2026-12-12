<?php
// Formatting and button helpers shared by the Telegram bot screens.

class TgFmt
{
    public static function e($s)
    {
        return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    }

    public static function pct($v, $signed = false)
    {
        if ($v === null || !is_numeric($v) || !is_finite($v)) {
            return 'n/a';
        }
        $p = $v * 100;
        $a = abs($p);
        if ($a < 0.0005) {
            return '0%';
        }
        $s = number_format($p, $a < 0.1 ? 3 : ($a < 10 ? 2 : ($a < 1000 ? 1 : 0))) . '%';
        return $signed && $p > 0 ? '+' . $s : $s;
    }

    public static function usd($v)
    {
        if ($v === null || !is_numeric($v) || !is_finite($v)) {
            return 'n/a';
        }
        $a = abs($v);
        $sign = $v < 0 ? '-' : '';
        if ($a >= 1e9) {
            return $sign . '$' . number_format($a / 1e9, 2) . 'B';
        }
        if ($a >= 1e6) {
            return $sign . '$' . number_format($a / 1e6, $a >= 1e8 ? 0 : 1) . 'M';
        }
        if ($a >= 1e4) {
            return $sign . '$' . number_format($a / 1e3, $a >= 1e5 ? 0 : 1) . 'k';
        }
        if ($a > 0 && $a < 0.01) {
            // Network fees and tips are fractions of a cent: show them, not $0.00.
            return $sign . '$' . rtrim(rtrim(number_format($a, max(4, (int) ceil(-log10($a)) + 1), '.', ''), '0'), '.');
        }
        return $sign . '$' . number_format($a, $a >= 100 ? 0 : 2);
    }

    public static function plural($n, $word)
    {
        return number_format($n) . ' ' . $word . ((int) $n === 1 ? '' : 's');
    }

    public static function signedUsd($v)
    {
        return $v !== null && $v > 0 ? '+' . self::usd($v) : self::usd($v);
    }

    public static function price($v)
    {
        if (!$v || !is_numeric($v)) {
            return 'n/a';
        }
        if ($v >= 1) {
            return '$' . number_format($v, $v >= 1000 ? 0 : ($v >= 10 ? 2 : 3));
        }
        return '$' . rtrim(rtrim(number_format($v, min(12, max(2, (int) ceil(-log10($v)) + 3)), '.', ''), '0'), '.');
    }

    public static function amount($v)
    {
        if ($v === null) {
            return 'n/a';
        }
        $a = abs($v);
        if ($a >= 1e9) {
            return number_format($v / 1e9, 2) . 'B';
        }
        if ($a >= 1e6) {
            return number_format($v / 1e6, 2) . 'M';
        }
        return number_format($v, $a >= 1000 ? 0 : ($a >= 1 ? 2 : 6));
    }

    public static function ago($ts)
    {
        $s = max(0, time() - (int) $ts);
        if ($s < 60) {
            return $s . 's ago';
        }
        if ($s < 3600) {
            return floor($s / 60) . ' min ago';
        }
        if ($s < 172800) {
            return floor($s / 3600) . ' h ago';
        }
        return floor($s / 86400) . ' days ago';
    }

    /** Traffic light for a round trip: under 0.5% green, under 2% yellow, above red. */
    /** A choice button that the card is showing now: its label in brackets (plain text, no symbols). */
    public static function sel($on, $label)
    {
        return $on ? '[' . $label . ']' : $label;
    }

    public static function light($rt)
    {
        return $rt === null ? '[not checked]' : ($rt < 0.005 ? '[low]' : ($rt < 0.02 ? '[mid]' : '[high]'));
    }

    public static function btn($text, $data)
    {
        return array('text' => $text, 'callback_data' => substr($data, 0, 64));
    }

    /** A link button to the site, only when it has a public https address (Telegram refuses local ones). */
    public static function link($text, $path)
    {
        $b = tt_public_base();
        return strpos($b, 'https://') === 0 ? array('text' => $text, 'url' => $b . $path) : null;
    }

    public static function url($text, $url)
    {
        return array('text' => $text, 'url' => $url);
    }

    public static function row()
    {
        return array_values(array_filter(func_get_args()));
    }

    public static function stamp()
    {
        return '<i>' . gmdate('H:i:s') . ' UTC</i>';
    }

    public static function short($addr)
    {
        return substr($addr, 0, 4) . '...' . substr($addr, -4);
    }

    /** The bot's start link without its payload ("https://t.me/<bot>?start="), or null when the bot has no username yet. */
    private static function startBase()
    {
        static $base = false;
        if ($base === false) {
            $l = Tg::deepLink('x');
            $base = $l ? substr($l, 0, -1) : null;
        }
        return $base;
    }

    /** A wallet as a link that opens its wallet card in this bot (Solscan when the bot has no username yet). */
    public static function walletLink($addr, $label = null)
    {
        $b = self::startBase();
        return '<a href="' . self::e($b ? $b . 'w_' . $addr : 'https://solscan.io/account/' . $addr) . '">' . self::e($label !== null ? $label : self::short($addr)) . '</a>';
    }

    /** A token as a link that opens its scan in this bot (Solscan when the bot has no username yet). */
    public static function tokenLink($mint, $label)
    {
        $b = self::startBase();
        return '<a href="' . self::e($b ? $b . 't_' . $mint : 'https://solscan.io/token/' . $mint) . '">' . self::e($label) . '</a>';
    }

    /** Buttons in rows of $n. */
    public static function grid($btns, $n = 3)
    {
        return array_chunk(array_values(array_filter($btns)), $n);
    }

    public static function back()
    {
        return self::row(self::btn('Menu', 'home'));
    }
}
