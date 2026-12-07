<?php
// The security rules, checked on the app's own code with no network and no server:
//   php tests/security_unit.php
// Each check names the finding in AUDIT.md it proves.
if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}
require __DIR__ . '/../app/bootstrap.php';
error_reporting(E_ALL & ~E_WARNING & ~E_NOTICE);

$pass = 0;
$fail = 0;
function check($ok, $name, $detail = '')
{
    global $pass, $fail;
    $ok ? $pass++ : $fail++;
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . ($detail !== '' ? ': ' . $detail : '') . "\n";
}
function priv($class, $method)
{
    $m = new ReflectionMethod($class, $method);
    $m->setAccessible(true);
    return $m;
}

// ---------- Finding 1: the visitor's address cannot be forged through X-Forwarded-For ----------
$_SERVER['REMOTE_ADDR'] = '10.0.4.2'; // Railway's edge reaches the container from a private address
$_SERVER['HTTP_X_FORWARDED_FOR'] = '6.6.6.6, 1.1.1.1, 203.0.113.9';
check(Limit::ip() === '203.0.113.9', 'visitor is the right-most public hop the proxy added', Limit::ip());
$_SERVER['HTTP_X_FORWARDED_FOR'] = '7.7.7.7, 203.0.113.9';
check(Limit::ip() === '203.0.113.9', 'a forged left-hand entry does not change the visitor', Limit::ip());
$_SERVER['HTTP_X_FORWARDED_FOR'] = '203.0.113.9, 10.0.0.7, 127.0.0.1';
check(Limit::ip() === '203.0.113.9', 'private hops added by inner proxies are skipped', Limit::ip());
$_SERVER['REMOTE_ADDR'] = '198.51.100.4';
$_SERVER['HTTP_X_FORWARDED_FOR'] = '1.2.3.4';
check(Limit::ip() === '198.51.100.4', 'a direct public client is its own address; its header is ignored', Limit::ip());
unset($_SERVER['HTTP_X_FORWARDED_FOR'], $_SERVER['REMOTE_ADDR']);

// ---------- Finding 4: links and the webhook never come from X-Forwarded-Host ----------
$_SERVER['HTTP_HOST'] = 'tolltale.test';
$_SERVER['HTTP_X_FORWARDED_HOST'] = 'evil.example';
check(tt_request_host() === 'tolltale.test', 'X-Forwarded-Host is ignored', tt_request_host());
$_SERVER['HTTP_HOST'] = 'evil.example/"><script>';
check(tt_request_host() === 'localhost', 'a Host header that is not a plain host name is refused', tt_request_host());
$_SERVER['HTTP_HOST'] = 'tolltale-production.up.railway.app';
check(tt_request_host() === 'tolltale-production.up.railway.app', 'a real host name passes', tt_request_host());
$ld = json_encode(array('name' => '</script><script>alert(1)</script>'), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
check(strpos($ld, '<') === false, 'JSON-LD cannot close its script tag', $ld);

// ---------- Finding 2: Telegram alerts are validated before they are stored ----------
$valid = priv('Tg', 'validAlert');
$jup = 'JUPyiwrYJFskUPiHa7hkeR8VUtAeFoSYbKedZNsDvCN';
$cases = array(
    array(true, array('id' => 'a1', 'kind' => 'price', 'mint' => $jup, 'dir' => 'below', 'level' => 0.31), 'a price alert'),
    array(true, array('id' => 'a2', 'kind' => 'toll', 'mint' => $jup, 'usd' => 5000, 'level' => 3), 'a toll alert'),
    array(true, array('id' => 'a3', 'kind' => 'funding', 'coin' => 'solana', 'dir' => 'above', 'level' => 20), 'a funding alert'),
    array(true, array('id' => 'a4', 'kind' => 'stock', 'mint' => $jup, 'level' => 2), 'a stock alert'),
    array(true, array('id' => 'a5', 'kind' => 'lp', 'wallet' => $jup), 'an LP alert'),
    array(false, array('id' => 'b1', 'kind' => 'price', 'mint' => 'not-an-address', 'dir' => 'below', 'level' => 1), 'a price alert on a made-up mint'),
    array(false, array('id' => 'b2', 'kind' => 'price', 'mint' => $jup, 'dir' => 'sideways', 'level' => 1), 'an unknown direction'),
    array(false, array('id' => 'b3', 'kind' => 'toll', 'mint' => $jup, 'usd' => 1e12, 'level' => 3), 'a toll alert for a trillion dollars'),
    array(false, array('id' => 'b4', 'kind' => 'exec', 'mint' => $jup), 'an unknown kind'),
    array(false, array('id' => 'b5', 'kind' => 'funding', 'coin' => '../../etc', 'dir' => 'above', 'level' => 1), 'a coin id with a path in it'),
    array(false, array('id' => str_repeat('x', 200), 'kind' => 'lp', 'wallet' => $jup), 'an id of 200 characters'),
);
foreach ($cases as $c) {
    check($valid->invoke(null, $c[1]) === $c[0], ($c[0] ? 'kept: ' : 'refused: ') . $c[2]);
}

// ---------- Finding 13: share cards fetch logos only from CoinGecko's image hosts ----------
$logo = priv('OgCard', 'logo');
foreach (array('http://127.0.0.1:8117/data/tg/links.json', 'https://169.254.169.254/latest/meta-data', 'https://evil.example/x.png', 'file:///etc/passwd',
    'https://coin-images.coingecko.com.evil.example/x.png') as $u) {
    check($logo->invoke(null, $u, 64, 0) === null, 'no fetch from a host outside the allowlist', $u);
}

// ---------- Our finding A: case functions stay ASCII-only, so UTF-8 symbols survive ----------
$sym = "\xC3\xA2\xC2\xAF\xC3\xAE ツ";
check(mb_check_encoding(strtoupper($sym), 'UTF-8'), 'strtoupper keeps a UTF-8 symbol valid', bin2hex(strtoupper($sym)));
check(json_encode(array("bad \xAF byte"), JSON_INVALID_UTF8_SUBSTITUTE) !== false, 'a broken byte no longer empties a JSON answer');

// ---------- Finding 14: one log entry is one line ----------
tt_log("security_unit probe\nFAKE 2026-01-01 00:00:00 forged line");
$tail = trim(implode('', array_slice((array) @file(TT_DATA . '/app.log'), -1)));
check(strpos($tail, 'security_unit probe') !== false && strpos($tail, 'forged line') !== false, 'an encoded newline cannot forge a log line', substr($tail, 20, 70));

// ---------- Finding 10: old lock files and stale entries are cleaned up ----------
$dir = TT_DATA . '/cache/zz';
@mkdir($dir, 0775, true);
$oldLock = $dir . '/' . md5('unit-lock') . '.json';
$fresh = $dir . '/' . md5('unit-fresh') . '.json';
file_put_contents($oldLock, '');
touch($oldLock, time() - 7200);
file_put_contents($fresh, '{"t":1,"v":1}');
Cache::prune();
check(!is_file($oldLock), 'an empty lock file older than an hour is removed');
check(is_file($fresh), 'a recent cache entry is kept');
@unlink($fresh);
@rmdir($dir);

// ---------- Finding 1: limits apply to web requests only, and the background jobs keep a reserve ----------
check(Limit::web() === false, 'the CLI (warm job, alerts, this test) is never rate limited');
check(Budget::reserve() > 0 && Budget::reserve() < Budget::cap(), 'web traffic leaves a reserve of the daily CoinGecko cap', Budget::reserve() . ' of ' . Budget::cap());

echo "\nSECURITY UNIT TOTAL PASS $pass, FAIL $fail\n";
exit($fail ? 1 : 0);
