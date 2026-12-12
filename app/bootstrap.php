<?php
// Shared setup: environment, autoloading, small helpers. PHP 7.2 compatible.

define('TT_ROOT', dirname(__DIR__));
define('TT_DATA', TT_ROOT . '/data');
define('TT_VERSION', '1.3.1');

date_default_timezone_set('UTC');
mb_internal_encoding('UTF-8');
// Case functions stay ASCII-only on every OS: a Windows locale made strtoupper() break UTF-8 token symbols.
setlocale(LC_CTYPE, 'C');
ini_set('display_errors', '0');
error_reporting(E_ALL);

if (!is_dir(TT_DATA . '/cache')) {
    @mkdir(TT_DATA . '/cache', 0775, true);
}

class BudgetError extends Exception {}
/** One visitor asked for too much in a short time (see Limit); answered with HTTP 429. */
class RateLimited extends BudgetError {}
class UpstreamError extends Exception {
    public $status;
    public function __construct($message, $status = 0)
    {
        parent::__construct($message);
        $this->status = $status;
    }
}

spl_autoload_register(function ($class) {
    $file = __DIR__ . '/' . str_replace('\\', '/', $class) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

function tt_env($key, $default = '')
{
    static $env = null;
    if ($env === null) {
        $env = array();
        $file = TT_ROOT . '/.env';
        if (is_file($file)) {
            foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
                $line = trim($line);
                if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) {
                    continue;
                }
                list($k, $v) = explode('=', $line, 2);
                $env[trim($k)] = trim(trim($v), "\"'");
            }
        }
    }
    $v = getenv($key);
    if ($v !== false && $v !== '') {
        return $v;
    }
    return isset($env[$key]) && $env[$key] !== '' ? $env[$key] : $default;
}

/**
 * The site's public https address: APP_URL when set, otherwise the last https host a request came in through
 * (for example a Cloudflare tunnel, whose address changes when it restarts). Used for Telegram links and its webhook.
 */
function tt_public_base()
{
    $app = rtrim(tt_env('APP_URL'), '/');
    if ($app !== '') {
        return $app;
    }
    $f = TT_DATA . '/public-base.txt';
    return is_file($f) ? trim((string) file_get_contents($f)) : '';
}

/**
 * The host this request was sent to, from the Host header only. X-Forwarded-Host is never used: a client can send
 * it, and it would decide links and the Telegram webhook. Anything that is not a plain host name is refused.
 */
function tt_request_host()
{
    $host = isset($_SERVER['HTTP_HOST']) ? strtolower((string) $_SERVER['HTTP_HOST']) : '';
    return preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)*(:\d{1,5})?$/', $host) ? $host : 'localhost';
}

/** Remembers the public https address of the current request, if it came from outside this machine. */
function tt_note_public_base()
{
    if (PHP_SAPI === 'cli' || PHP_SAPI === 'cli-server' || tt_env('APP_URL') !== '') {
        return;
    }
    // Only a request that came through the site's own proxy (a tunnel on this machine, or the host's edge on
    // 100.64.0.0/10) may name the public address: a client reaching the server directly can send any Host header, and
    // this address becomes the Telegram webhook.
    $remote = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '';
    $long = filter_var($remote, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ? ip2long($remote) : false;
    $viaProxy = $remote === '::1' || ($long !== false && ((($long >> 24) & 255) === 127 || ($long & 0xFFC00000) === (ip2long('100.64.0.0') & 0xFFC00000)));
    if (!$viaProxy) {
        return;
    }
    $host = tt_request_host();
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')
        || (isset($_SERVER['HTTP_CF_VISITOR']) && strpos($_SERVER['HTTP_CF_VISITOR'], 'https') !== false);
    if (!$https || !preg_match('/^[a-z0-9.-]+(:\d+)?$/i', $host) || preg_match('/^(localhost|127\.|0\.0\.0\.0)/i', $host)) {
        return;
    }
    $base = 'https://' . $host . tt_base();
    $f = TT_DATA . '/public-base.txt';
    if (!is_file($f) || trim((string) file_get_contents($f)) !== $base) {
        @file_put_contents($f, $base, LOCK_EX);
    }
}

/** A link from upstream data, kept only when it is a plain http(s) address (never javascript: or data:). */
function tt_http_url($u)
{
    $u = trim((string) $u);
    return preg_match('#^https?://[^\s"\'<>`]{1,500}$#i', $u) ? $u : null;
}

function tt_log($msg)
{
    // One line per entry: control characters (an encoded newline in a URL, say) cannot forge extra lines.
    $msg = preg_replace('/[\x00-\x1F\x7F]+/', ' ', (string) $msg);
    @file_put_contents(TT_DATA . '/app.log', gmdate('Y-m-d H:i:s') . ' ' . $msg . "\n", FILE_APPEND | LOCK_EX);
}

function h($s)
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Base path when the app lives in a subfolder (e.g. /tolltale under htdocs). */
function tt_base()
{
    static $base = null;
    if ($base === null) {
        $script = isset($_SERVER['SCRIPT_NAME']) ? str_replace('\\', '/', $_SERVER['SCRIPT_NAME']) : '';
        $base = rtrim(str_replace('/index.php', '', $script), '/');
        if (PHP_SAPI === 'cli-server' || PHP_SAPI === 'cli') {
            $base = '';
        }
    }
    return $base;
}

function tt_url($path = '/')
{
    return tt_base() . $path;
}

function tt_abs_url($path = '/')
{
    $app = rtrim(tt_env('APP_URL'), '/');
    if ($app !== '') {
        return $app . $path;
    }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')
        || (isset($_SERVER['HTTP_CF_VISITOR']) && strpos($_SERVER['HTTP_CF_VISITOR'], 'https') !== false);
    return ($https ? 'https' : 'http') . '://' . tt_request_host() . tt_base() . $path;
}

function tt_asset($path)
{
    $file = TT_ROOT . '/assets/' . $path;
    $v = is_file($file) ? substr(md5_file($file), 0, 8) : TT_VERSION;
    return tt_url('/assets/' . $path) . '?v=' . $v;
}

function tt_json($data, $status = 200, $cacheSeconds = 0)
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    if ($cacheSeconds > 0 && $status === 200) {
        header('Cache-Control: public, max-age=' . (int) $cacheSeconds);
    } else {
        header('Cache-Control: no-store');
    }
    // An error answer carries its reason as "message" too: Solana Actions clients (wallets, dial.to, X) read only that
    // field and show a bare "Unexpected error" without it.
    if ($status >= 400 && is_array($data) && isset($data['error']) && is_string($data['error']) && !isset($data['message'])) {
        $data['message'] = $data['error'];
    }
    // A byte of broken UTF-8 in upstream data becomes U+FFFD instead of emptying the whole answer.
    $out = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_INVALID_UTF8_SUBSTITUTE);
    if ($out === false) {
        tt_log('json encode failed: ' . json_last_error_msg());
        http_response_code(500);
        $out = '{"error":"Something failed on our side. Try again in a minute.","message":"Something failed on our side. Try again in a minute."}';
    }
    echo $out;
    exit;
}

function tt_is_address($s)
{
    return is_string($s) && preg_match('/^[1-9A-HJ-NP-Za-km-z]{32,44}$/', $s) === 1;
}

function tt_num($v)
{
    if ($v === null || $v === '') {
        return null;
    }
    return is_numeric($v) ? (float) $v : null;
}

/** CoinGecko coin images come in original, large, small and thumb; a 26px logo needs the small one (about 2 KB, not 20). */
function tt_small_img($u)
{
    return $u ? str_replace(array('/original/', '/large/'), '/small/', $u) : $u;
}

/** A percent (12.5) as a fraction (0.125), keeping null as null. */
function tt_frac($v)
{
    $n = tt_num($v);
    return $n === null ? null : $n / 100;
}

function tt_get($arr, $path, $default = null)
{
    $cur = $arr;
    foreach (explode('.', $path) as $k) {
        if (is_array($cur) && array_key_exists($k, $cur)) {
            $cur = $cur[$k];
        } else {
            return $default;
        }
    }
    return $cur;
}

function tt_median($vals)
{
    $vals = array_values(array_filter($vals, 'is_numeric'));
    $n = count($vals);
    if ($n === 0) {
        return null;
    }
    sort($vals);
    $m = intdiv($n, 2);
    return $n % 2 ? $vals[$m] : ($vals[$m - 1] + $vals[$m]) / 2;
}

function tt_stdev($vals)
{
    $n = count($vals);
    if ($n < 2) {
        return null;
    }
    $mean = array_sum($vals) / $n;
    $s = 0.0;
    foreach ($vals as $v) {
        $s += ($v - $mean) * ($v - $mean);
    }
    return sqrt($s / ($n - 1));
}

// Well known mints.
define('MINT_SOL', 'So11111111111111111111111111111111111111112');
define('MINT_USDC', 'EPjFWdd5AufqSSqeM2qN1xzybapC8G4wEGGkZwyTDt1v');
define('MINT_USDT', 'Es9vMFrzaCERmJfrF4H2FYD4KCoNkY11McCe8BenwNYB');

function tt_stable_mints()
{
    return array(
        MINT_USDC => 'USDC',
        MINT_USDT => 'USDT',
        '2b1kV6DkPAnxd5ixfnxCpjxmKwqjjaYmCZfHsFu24GXo' => 'PYUSD',
        'USDSwr9ApdHk5bvJKMjzff41FfuX8bSxdKcR81vTwcA' => 'USDS',
        'USD1ttGY1N17NEEHLmELoaybftRBUSErhqYiQzvEmuB' => 'USD1',
        '2u1tszSeqZ3qBWF3uNGPFc8TzMk2tdiwknnRMWGWjGWH' => 'USDG',
    );
}
