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
// Railway, as seen on the live site: the container is reached from 100.64.0.0/10, the edge sets X-Real-IP to the
// visitor and appends its own public address to X-Forwarded-For, and drops whatever the client sent in either.
check(Limit::isPrivate('100.64.3.7') && Limit::isPrivate('100.127.255.1') && !Limit::isPrivate('100.128.0.1'), 'the 100.64.0.0/10 proxy range counts as internal');
putenv('TT_CLIENT_IP_HEADER=X-Real-IP');
$_SERVER['REMOTE_ADDR'] = '100.64.12.9';
$_SERVER['HTTP_X_REAL_IP'] = '203.0.113.77';
$_SERVER['HTTP_X_FORWARDED_FOR'] = '203.0.113.77, 152.233.10.20';
check(Limit::ip() === '203.0.113.77', 'behind Railway the visitor is the X-Real-IP its edge set, not the edge or the proxy', Limit::ip());
$_SERVER['REMOTE_ADDR'] = '198.51.100.4';
$_SERVER['HTTP_X_REAL_IP'] = '6.6.6.6';
check(Limit::ip() === '198.51.100.4', 'a client reaching the server directly cannot name itself with X-Real-IP', Limit::ip());
putenv('TT_CLIENT_IP_HEADER=X-Evil: 1');
$_SERVER['REMOTE_ADDR'] = '100.64.12.9';
check(Limit::ip() !== '6.6.6.6', 'a malformed header setting is ignored', Limit::ip());
putenv('TT_CLIENT_IP_HEADER');
unset($_SERVER['HTTP_X_FORWARDED_FOR'], $_SERVER['HTTP_X_REAL_IP'], $_SERVER['REMOTE_ADDR']);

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
$expired = $dir . '/' . md5('unit-expired') . '.json';
file_put_contents($oldLock, '');
touch($oldLock, time() - 25000);
file_put_contents($fresh, '{"t":1,"v":1}');
touch($fresh, time() + 600);
file_put_contents($expired, '{"t":1,"v":1}');
touch($expired, time() - 5);
Cache::prune();
check(!is_file($oldLock), 'an empty lock file older than six hours is removed');
check(is_file($fresh), 'an entry that is still of use is kept');
check(!is_file($expired), 'an entry past its expiry is removed');
@unlink($fresh);
@rmdir($dir);

// ---------- Finding 19: every cache entry carries its expiry, so the disk no longer fills ----------
$cf = priv('Cache', 'file')->invoke(null, 'unit:expiry');
Cache::put('unit:expiry', 1, 120);
clearstatcache();
check(is_file($cf) && filemtime($cf) > time() + 60 && filemtime($cf) <= time() + 121, 'a stored entry\'s file time is its expiry', (string) (filemtime($cf) - time()) . 's ahead');
check(Cache::get('unit:expiry', 60) === 1, 'freshness still comes from the stored time, not the file time');
touch($cf, time() - 1);
Cache::prune();
check(!is_file($cf), 'the cleanup deletes it once that time has passed');

// ---------- Finding 1: limits apply to web requests only, and the background jobs keep a reserve ----------
check(Limit::web() === false, 'the CLI (warm job, alerts, this test) is never rate limited');
check(Budget::reserve() > 0 && Budget::reserve() < Budget::cap(), 'web traffic leaves a reserve of the daily CoinGecko cap', Budget::reserve() . ' of ' . Budget::cap());

// ---------- Finding 18: one bucket per visitor network, and X-Forwarded-For is never trusted by name ----------
putenv('TT_CLIENT_IP_HEADER=X-Real-IP');
$_SERVER['REMOTE_ADDR'] = '100.64.12.9';
$_SERVER['HTTP_X_REAL_IP'] = '2001:db8:abcd:12:1::5';
$b1 = Limit::bucket();
$_SERVER['HTTP_X_REAL_IP'] = '2001:db8:abcd:12:ffff:1:2:9';
check($b1 === Limit::bucket(), 'two addresses in one IPv6 /64 share one bucket', $b1);
$_SERVER['HTTP_X_REAL_IP'] = '2001:db8:abcd:13::5';
check($b1 !== Limit::bucket(), 'the next /64 is another bucket', Limit::bucket());
$_SERVER['HTTP_X_REAL_IP'] = '::ffff:203.0.113.5';
check(Limit::bucket() === '203.0.113.5', 'an IPv4 address written as IPv6 is the same visitor', Limit::bucket());
check(Limit::isPrivate('::ffff:10.1.2.3') && Limit::isPrivate('::ffff:100.64.0.1'), 'a private IPv4 address written as IPv6 stays internal');
unset($_SERVER['HTTP_X_REAL_IP']);
putenv('TT_CLIENT_IP_HEADER=X-Forwarded-For');
$_SERVER['HTTP_X_FORWARDED_FOR'] = '6.6.6.6, 203.0.113.9';
check(Limit::ip() === '203.0.113.9', 'X-Forwarded-For cannot be named as the trusted header: its first entry is the client\'s', Limit::ip());
putenv('TT_CLIENT_IP_HEADER');
unset($_SERVER['HTTP_X_FORWARDED_FOR'], $_SERVER['REMOTE_ADDR']);

// ---------- Finding 21: an alert round prices only what it fetched, and a live tape or alert round has a share ----------
$ctx = array('prices' => array());
check(Alerts::check(array('kind' => 'price', 'mint' => 'JUPyiwrYJFskUPiHa7hkeR8VUtAeFoSYbKedZNsDvCN', 'dir' => 'above', 'level' => 1), $ctx) === null,
    'a price alert whose mint was left out of the round makes no call of its own');
putenv('TT_LIVE_CALLS=10');
Budget::$scope = 'live';
$refused = false;
try {
    Budget::take(11, 'unit scope probe');
} catch (BudgetError $e) {
    $refused = strpos($e->getMessage(), 'Live tapes') === 0;
}
Budget::$scope = null;
putenv('TT_LIVE_CALLS');
check($refused, 'live tapes stop at their own daily share of the CoinGecko budget');
$va = priv('Tg', 'validAlert');
check($va->invoke(null, array('id' => 'x1', 'kind' => true, 'mint' => 'JUPyiwrYJFskUPiHa7hkeR8VUtAeFoSYbKedZNsDvCN', 'dir' => 'above', 'level' => 1)) === false
    && $va->invoke(null, array('id' => 'x1', 'kind' => 'price', 'mint' => 'JUPyiwrYJFskUPiHa7hkeR8VUtAeFoSYbKedZNsDvCN', 'dir' => 'above', 'level' => 1)) === true,
    'an alert kind must be a word: JSON true no longer passes as a price alert');

// ---------- Finding 26: links from upstream data are plain http(s) or nothing ----------
check(tt_http_url('javascript:alert(1)') === null && tt_http_url('data:text/html,x') === null && tt_http_url('JaVaScRiPt:alert(1)') === null
    && tt_http_url('https://x.example/"onmouseover=1') === null && tt_http_url(' https://ok.example/a?b=1 ') === 'https://ok.example/a?b=1',
    'a website or Discord link is kept only when it is a plain http(s) address');

// ---------- Finding 34 onward (December 13): errors on mainnet in plain words ----------
// A transaction's id is its first signature: the relay answers with it when the same transaction is already on chain.
$sig = str_repeat("\x07", 64);
$tx = base64_encode(chr(1) . $sig . str_repeat("\x00", 120));
check(Swap::firstSignature($tx) === Sol::b58encode($sig), 'the relay reads a transaction\'s id from its first signature');
$said = Jup::said(new UpstreamError('Unexpected error', 500), 'build this swap')->getMessage();
check(strpos($said, 'Jupiter could not build this swap') === 0 && strpos($said, 'error on its side') !== false && strpos($said, 'fresh quote') !== false,
    'Jupiter\'s bare "Unexpected error" reaches the trader with what failed and what to do', $said);
$said = Jup::said(new UpstreamError('Invalid route plan with metadata', 400), 'build this swap')->getMessage();
check(strpos($said, 'Invalid route plan with metadata') !== false && strpos($said, 'fresh quote') !== false, 'a specific Jupiter refusal keeps its words and adds the next step', $said);
check(Jup::said(new UpstreamError('x', 429), 'build this swap')->getMessage() === 'x', 'a rate limit keeps its own message');
check(Orders::explain(array('InstructionError' => array(5, array('Custom' => 6001))), array('Program JUP6LkbZbjS1jKKwapdHNy74zcZ3tLUZoi5QNyVTaV4 failed: custom program error: 0x1771')) === 'The price has moved past your slippage limit since the quote. Get a fresh quote or raise the limit.',
    'a swap that failed on chain on slippage is explained in words (as on mainnet, December 13)');

echo "\nSECURITY UNIT TOTAL PASS $pass, FAIL $fail\n";
exit($fail ? 1 : 0);
