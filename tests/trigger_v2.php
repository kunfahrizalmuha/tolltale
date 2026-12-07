<?php
// Dry run of the on-chain stop order (Jupiter Trigger V2) through Tolltale's proxy, with a brand new keypair that
// holds nothing: sign in with a signed message, get or register the vault, craft the deposit, simulate it (it must
// stop for lack of SOL and tokens), list orders, and check the proxy refuses calls outside its list.
require __DIR__ . '/../app/bootstrap.php';
error_reporting(E_ALL & ~E_WARNING & ~E_NOTICE);
define('BASE', rtrim(getenv('TT_BASE') ?: 'http://127.0.0.1:8000', '/'));
const JUPM = 'JUPyiwrYJFskUPiHa7hkeR8VUtAeFoSYbKedZNsDvCN';
$res = array();
function rep($ok, $name, $detail) { global $res; $res[] = $ok; echo ($ok ? 'PASS ' : 'FAIL '), $name, ': ', $detail, "\n"; }
function api($path, $body = null, $tok = '', $method = null)
{
    $c = curl_init(BASE . $path);
    $h = array('Accept: application/json');
    if ($tok !== '') {
        $h[] = 'X-Trigger-Token: ' . $tok;
    }
    if ($body !== null) {
        curl_setopt($c, CURLOPT_POST, true);
        curl_setopt($c, CURLOPT_POSTFIELDS, json_encode($body));
        $h[] = 'Content-Type: application/json';
    }
    if ($method) {
        curl_setopt($c, CURLOPT_CUSTOMREQUEST, $method);
    }
    curl_setopt_array($c, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 90, CURLOPT_HTTPHEADER => $h));
    $raw = curl_exec($c);
    return array(curl_getinfo($c, CURLINFO_HTTP_CODE), json_decode($raw, true), $raw);
}
function brief($d) { return substr(is_array($d) ? json_encode(isset($d['error']) ? array('error' => $d['error']) : array_keys($d)) : (string) $d, 0, 200); }

$kp = sodium_crypto_sign_keypair();
$addr = Sol::b58encode(sodium_crypto_sign_publickey($kp));
echo "INFO throwaway wallet ", substr($addr, 0, 4), '...', substr($addr, -4), " (0 SOL, 0 tokens)\n";

// 1. Sign in: Jupiter's challenge, signed by the wallet.
list($c, $ch) = api('/api/trigger2/auth/challenge', array('walletPubkey' => $addr, 'type' => 'message'));
rep($c === 200 && !empty($ch['challenge']), 'sign-in challenge from Jupiter', 'HTTP ' . $c . ' ' . ($c === 200 ? strlen($ch['challenge']) . ' chars to sign' : brief($ch)));
if ($c !== 200) {
    exit;
}
$sig = Sol::b58encode(sodium_crypto_sign_detached($ch['challenge'], sodium_crypto_sign_secretkey($kp)));
list($c, $v) = api('/api/trigger2/auth/verify', array('type' => 'message', 'walletPubkey' => $addr, 'signature' => $sig, 'authMode' => 'access_refresh'));
$tok = isset($v['accessToken']) ? $v['accessToken'] : '';
rep($c === 200 && $tok !== '', 'signed challenge accepted, access token issued', 'HTTP ' . $c . ($tok ? ', expires ' . (isset($v['expiresAt']) ? $v['expiresAt'] : '?') : ' ' . brief($v)));
// A fresh challenge signed by another key: must be refused for the signature, not for a used challenge.
list($c2, $ch2) = api('/api/trigger2/auth/challenge', array('walletPubkey' => $addr, 'type' => 'message'));
$other = sodium_crypto_sign_keypair();
$bad = Sol::b58encode(sodium_crypto_sign_detached($ch2['challenge'], sodium_crypto_sign_secretkey($other)));
list($c2, $v2) = api('/api/trigger2/auth/verify', array('type' => 'message', 'walletPubkey' => $addr, 'signature' => $bad, 'authMode' => 'access_refresh'));
rep($c2 >= 400 && empty($v2['accessToken']), 'a challenge signed by another key is refused', 'HTTP ' . $c2 . ' ' . brief($v2));
if ($tok === '') {
    exit;
}

// 2. Vault: Jupiter keeps the deposit in a vault for this wallet.
list($c, $vault) = api('/api/trigger2/vault', null, $tok);
if ($c !== 200) {
    list($c, $vault) = api('/api/trigger2/vault/register', null, $tok);
}
rep($c === 200, 'vault found or registered', 'HTTP ' . $c . ' ' . brief($vault));

// 3. Deposit: 50 JUP into the vault for a stop below the price. The wallet holds none, so it must not land.
$px = Swap::prices(array(JUPM));
list($c, $dep) = api('/api/trigger2/deposit/craft', array('inputMint' => JUPM, 'outputMint' => MINT_USDC, 'userAddress' => $addr, 'amount' => '50000000', 'orderType' => 'price', 'orderSubType' => 'single'), $tok);
if ($c === 200 && !empty($dep['transaction'])) {
    list($cs, $s) = api('/api/swap/simulate', array('transaction' => $dep['transaction']));
    rep($cs === 200 && !$s['ok'], 'deposit transaction crafted, and its simulation stops it', 'simulation: ' . ($s['ok'] ? 'lands' : $s['explain']));
} else {
    rep($c >= 400 && !empty($dep['error']), 'deposit refused by Jupiter for an empty wallet, with a reason', 'HTTP ' . $c . ': ' . (isset($dep['error']) ? (is_string($dep['error']) ? $dep['error'] : json_encode($dep['error'])) : brief($dep)));
}

// 3b. The same deposit crafted for a public wallet that holds JUP, to see it would land (simulation only).
$rich = 'EXJHiMkj6NRFDfhWBMKccHNwdSpCT7tdvQeRf87yHm6T';
list($c, $dep2) = api('/api/trigger2/deposit/craft', array('inputMint' => JUPM, 'outputMint' => MINT_USDC, 'userAddress' => $rich, 'amount' => '50000000', 'orderType' => 'price', 'orderSubType' => 'single'), $tok);
if ($c === 200 && !empty($dep2['transaction'])) {
    list($cs, $s) = api('/api/swap/simulate', array('transaction' => $dep2['transaction']));
    echo 'INFO deposit crafted for a wallet holding JUP: ', $s['ok'] ? 'simulation lands, ' . number_format($s['units']) . ' CU' : 'simulation fails: ' . $s['explain'], "\n";
} else {
    echo 'INFO Jupiter crafts deposits only for the signed-in wallet: HTTP ', $c, ' ', brief($dep2), "\n";
}

// 4. Order list for this wallet.
list($c, $hist) = api('/api/trigger2/orders/history?state=active', null, $tok);
rep($c === 200, 'open orders list', 'HTTP ' . $c . ' ' . ($c === 200 ? count(isset($hist['orders']) ? $hist['orders'] : array()) . ' orders' : brief($hist)));

// 5. The proxy passes only its own list of calls, and never without the server's key.
list($c, $x) = api('/api/trigger2/orders/everything', array(), $tok);
rep($c === 404, 'proxy refuses a call outside its list', 'HTTP ' . $c . ' ' . brief($x));
list($c, $x) = api('/api/trigger2/vault');
rep($c === 401 || $c === 403, 'vault without a sign-in is refused by Jupiter', 'HTTP ' . $c . ' ' . brief($x));

// 6. The stop plan the page shows before any of this.
list($c, $st) = api('/api/token/' . JUPM . '/stop?usd=100&stop=0.1&slip=0.03');
rep($c === 200 && !empty($st['onchain']), 'stop plan says on-chain orders are on', 'onchain=' . json_encode($st['onchain']) . ', stop at $' . round($st['stopPrice'], 4));

echo "\nTRIGGER V2 TOTAL PASS ", count(array_filter($res)), ', FAIL ', count($res) - count(array_filter($res)), "\n";
