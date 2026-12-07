<?php
/**
 * Share cards: a 1200x630 PNG per token with its live round trip by size and the largest sale under 3% loss,
 * so a link to a token page unfurls on X, Telegram or Discord with the cost in plain sight. Drawn with GD in the
 * site's own font, cached on disk for 10 minutes.
 */
class OgCard
{
    const W = 1200;
    const H = 630;
    const TTL = 600;

    public static function token($mint)
    {
        $file = TT_DATA . '/og/' . $mint . '.png';
        if (is_file($file) && time() - filemtime($file) < self::TTL) {
            return $file;
        }
        if (!function_exists('imagecreatetruecolor') || !function_exists('imagettftext')) {
            return null;  // no GD with FreeType here: the route serves the site card instead
        }
        $ov = Token::overview($mint);
        if (empty($ov['found'])) {
            return null;
        }
        $t = null;
        try {
            $t = Token::tolls($mint);
        } catch (Exception $e) {
            $t = null;
        }
        $png = self::draw($ov, $t);
        if (!is_dir(dirname($file))) {
            @mkdir(dirname($file), 0775, true);
        }
        $tmp = $file . '.' . getmypid() . '.tmp';
        file_put_contents($tmp, $png);
        @rename($tmp, $file);
        return $file;
    }

    private static function font($w)
    {
        return __DIR__ . '/fonts/' . ($w === 'mono' ? 'overpass-mono-600.ttf' : ($w === 'bold' ? 'overpass-800.ttf' : 'overpass-400.ttf'));
    }

    private static function text($im, $size, $x, $y, $color, $str, $w = 'regular', $align = 'left')
    {
        if ($align !== 'left') {
            $b = imagettfbbox($size, 0, self::font($w), $str);
            $width = $b[2] - $b[0];
            $x = $align === 'right' ? $x - $width : $x - $width / 2;
        }
        imagettftext($im, $size, 0, (int) round($x), (int) round($y), $color, self::font($w), $str);
    }

    private static function width($size, $str, $w = 'regular')
    {
        $b = imagettfbbox($size, 0, self::font($w), $str);
        return $b[2] - $b[0];
    }

    private static function rrect($im, $x1, $y1, $x2, $y2, $r, $color)
    {
        imagefilledrectangle($im, $x1 + $r, $y1, $x2 - $r, $y2, $color);
        imagefilledrectangle($im, $x1, $y1 + $r, $x2, $y2 - $r, $color);
        foreach (array(array($x1 + $r, $y1 + $r), array($x2 - $r, $y1 + $r), array($x1 + $r, $y2 - $r), array($x2 - $r, $y2 - $r)) as $c) {
            imagefilledellipse($im, $c[0], $c[1], $r * 2, $r * 2, $color);
        }
    }

    private static function pct($v)
    {
        if ($v === null) {
            return 'n/a';
        }
        $p = $v * 100;
        return number_format($p, abs($p) < 0.1 ? 3 : 2) . '%';
    }

    private static function usd($v)
    {
        if ($v === null) {
            return 'n/a';
        }
        if ($v >= 1e6) {
            return '$' . number_format($v / 1e6, $v >= 1e7 ? 0 : 1) . 'M';
        }
        if ($v >= 1e4) {
            return '$' . number_format($v / 1e3, 0) . 'k';
        }
        return '$' . number_format($v, $v >= 100 ? 0 : 2);
    }

    private static function price($v)
    {
        if (!$v) {
            return 'n/a';
        }
        if ($v >= 1) {
            return '$' . number_format($v, $v >= 1000 ? 0 : 2);
        }
        $d = max(2, (int) ceil(-log10($v)) + 3);
        return '$' . rtrim(rtrim(number_format($v, min(12, $d), '.', ''), '0'), '.');
    }

    private static function draw($ov, $t)
    {
        $im = imagecreatetruecolor(self::W, self::H);
        imagealphablending($im, true);
        $bg = imagecolorallocate($im, 0x15, 0x12, 0x0f);
        $ink = imagecolorallocate($im, 0xf2, 0xef, 0xe9);
        $muted = imagecolorallocate($im, 0xa8, 0xa2, 0x98);
        $amber = imagecolorallocate($im, 0xf6, 0xc3, 0x30);
        $card = imagecolorallocate($im, 0x1f, 0x1b, 0x17);
        $line = imagecolorallocate($im, 0x34, 0x2e, 0x27);
        $red = imagecolorallocate($im, 0xfa, 0x68, 0x63);
        imagefilledrectangle($im, 0, 0, self::W, self::H, $bg);

        // Brand mark: a post and a striped barrier, then the name.
        imagefilledrectangle($im, 76, 74, 82, 108, $ink);
        for ($i = 0; $i < 4; $i++) {
            imagefilledpolygon($im, array(86 + $i * 9, 84, 92 + $i * 9, 76, 96 + $i * 9, 76, 90 + $i * 9, 84), 4, $amber);
        }
        self::text($im, 26, 134, 104, $ink, 'Tolltale', 'bold');

        $tok = $ov['token'];
        $sym = strtoupper(substr((string) $tok['symbol'], 0, 12));
        $name = substr((string) $tok['name'], 0, 40);
        $x = 76;
        $logo = self::logo(isset($tok['image']) ? $tok['image'] : null, 76, $bg);
        if ($logo) {
            imagecopy($im, $logo, 76, 160, 0, 0, 76, 76);
            imagedestroy($logo);
            $x = 172;
        }
        self::text($im, 52, $x, 222, $ink, $sym, 'bold');
        self::text($im, 20, $x + self::width(52, $sym, 'bold') + 18, 222, $muted, $name);

        $rows = array();
        foreach ($t && !empty($t['rows']) ? $t['rows'] : array() as $r) {
            if (!empty($r['ok'])) {
                $rows[(string) $r['usd']] = $r;
            }
        }
        $k = isset($rows['1000']) ? $rows['1000'] : null;
        self::text($im, 22, 76, 300, $muted, 'Buy $1,000 and sell it straight back:');
        if ($t && !empty($t['cannotSell'])) {
            self::text($im, 64, 76, 392, $red, 'Cannot sell back', 'bold');
            self::text($im, 22, 76, 438, $muted, 'Jupiter has no route to sell this token right now.');
        } elseif ($k) {
            $big = self::pct($k['roundTrip']);
            self::text($im, 96, 72, 404, $amber, $big, 'bold');
            self::text($im, 24, 76, 452, $ink, self::usd($k['tollUsd']) . ' lost to pool fees and price impact');
        } else {
            self::text($im, 64, 76, 392, $muted, 'No quote', 'bold');
        }
        self::text($im, 20, 76, 520, $muted, 'Price ' . self::price($tok['priceUsd']) . '   Liquidity ' . self::usd($tok['reserveUsd']));

        // Right card: round trip by size and the exit at 3% loss.
        $cx1 = 760;
        $cx2 = 1124;
        self::rrect($im, $cx1, 150, $cx2, 470, 14, $line);
        self::rrect($im, $cx1 + 1, 151, $cx2 - 1, 469, 13, $card);
        self::text($im, 16, $cx1 + 26, 192, $muted, 'Round trip by size, live', 'bold');
        $y = 238;
        foreach (array('100' => '$100', '10000' => '$10,000', '50000' => '$50,000') as $usd => $label) {
            self::text($im, 21, $cx1 + 26, $y, $ink, $label);
            self::text($im, 21, $cx2 - 26, $y, $ink, isset($rows[$usd]) ? self::pct($rows[$usd]['roundTrip']) : 'n/a', 'bold', 'right');
            imageline($im, $cx1 + 26, $y + 18, $cx2 - 26, $y + 18, $line);
            $y += 52;
        }
        $p3 = $t && isset($t['exit']['p3']['usd']) ? $t['exit']['p3']['usd'] : null;
        self::text($im, 16, $cx1 + 26, 402, $muted, 'Largest sale under 3% loss', 'bold');
        self::text($im, 36, $cx1 + 24, 448, $amber, $p3 !== null ? self::usd($p3) : 'n/a', 'bold');

        self::text($im, 15, 76, 584, $muted, 'Live Jupiter quotes and CoinGecko data, ' . gmdate('j M Y, H:i') . ' UTC. Not financial advice.');
        for ($i = 0; $i * 130 < self::W; $i++) {
            imagefilledrectangle($im, $i * 130, 616, $i * 130 + 80, 630, $amber);
        }
        ob_start();
        imagepng($im, null, 6);
        imagedestroy($im);
        return ob_get_clean();
    }

    /** The token logo as a circle on the card background, or null when it cannot be fetched or read. */
    private static function logo($url, $size, $bg)
    {
        // Only CoinGecko's own image hosts, over https, with no redirects: an image URL from upstream data can never
        // make the server fetch an internal address. Images over 4096 px a side are not decoded.
        if (!$url || !preg_match('#^https://(coin-images\.coingecko\.com|assets\.coingecko\.com|assets\.geckoterminal\.com)/#', $url)) {
            return null;
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 6, CURLOPT_FOLLOWLOCATION => false, CURLOPT_MAXFILESIZE => 2000000,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_USERAGENT => 'Mozilla/5.0 (Tolltale card)'));
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $dim = $raw && $code === 200 ? @getimagesizefromstring($raw) : false;
        if (!$dim || $dim[0] < 1 || $dim[1] < 1 || $dim[0] > 4096 || $dim[1] > 4096) {
            return null;
        }
        $src = @imagecreatefromstring($raw);
        if (!$src) {
            return null;
        }
        $sq = imagecreatetruecolor($size, $size);
        $bgc = imagecolorallocate($sq, 0x15, 0x12, 0x0f);
        imagefilledrectangle($sq, 0, 0, $size, $size, $bgc);
        imagealphablending($sq, true);
        imagecopyresampled($sq, $src, 0, 0, 0, 0, $size, $size, imagesx($src), imagesy($src));
        imagedestroy($src);
        // Mask the corners to a circle, blending the edge pixel by its coverage.
        $r = $size / 2;
        for ($py = 0; $py < $size; $py++) {
            for ($px = 0; $px < $size; $px++) {
                $d = sqrt(pow($px + 0.5 - $r, 2) + pow($py + 0.5 - $r, 2)) - ($r - 0.5);
                if ($d <= 0) {
                    continue;
                }
                $a = min(1, $d);
                $c = imagecolorat($sq, $px, $py);
                $rr = (int) ((($c >> 16) & 255) * (1 - $a) + 0x15 * $a);
                $gg = (int) ((($c >> 8) & 255) * (1 - $a) + 0x12 * $a);
                $bb = (int) (($c & 255) * (1 - $a) + 0x0f * $a);
                imagesetpixel($sq, $px, $py, ($rr << 16) | ($gg << 8) | $bb);
            }
        }
        return $sq;
    }
}
