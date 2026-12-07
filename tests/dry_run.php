<?php
// Dry run of every path that touches a transaction. Each transaction is built by Tolltale's own API and then run
// through Solana mainnet's simulateTransaction: nothing is signed with a funded key and nothing lands on chain.
// Funded paths are simulated as public wallets that hold SOL, JUP and USDC (simulation only reads their state);
// the "no SOL" path uses a brand new keypair, like a wallet nobody has funded yet.
require __DIR__ . '/../app/bootstrap.php';
error_reporting(E_ALL & ~E_WARNING & ~E_NOTICE);

define('BASE', rtrim(getenv('TT_BASE') ?: 'http://127.0.0.1:8000', '/'));
const JUPM = 'JUPyiwrYJFskUPiHa7hkeR8VUtAeFoSYbKedZNsDvCN';
const SYS = '11111111111111111111111111111111';
const LO2 = 'j1o2qRpjcyUwEvwtcfhEQefh773ZgjxcVRry7LDqg5X';

$R = array();
function rep($ok, $name, $detail)
{
    global $R;
    $tag = $ok === true ? 'PASS' : ($ok === null ? 'INFO' : 'FAIL');
    $R[] = array($tag, $name, $detail);
    echo str_pad($tag, 5), ' ', $name, ': ', $detail, "\n";
}
function api($path, $body = null, $method = null, $headers = array())
{
    $c = curl_init(BASE . $path);
    $h = array('Accept: application/json');
    curl_setopt($c, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($c, CURLOPT_TIMEOUT, 120);
    if ($body !== null) {
        curl_setopt($c, CURLOPT_POST, true);
        curl_setopt($c, CURLOPT_POSTFIELDS, json_encode($body));
        $h[] = 'Content-Type: application/json';
    }
    if ($method) {
        curl_setopt($c, CURLOPT_CUSTOMREQUEST, $method);
    }
    curl_setopt($c, CURLOPT_HTTPHEADER, array_merge($h, $headers));
    curl_setopt($c, CURLOPT_HEADER, true);
    $raw = curl_exec($c);
    $code = curl_getinfo($c, CURLINFO_HTTP_CODE);
    $hs = curl_getinfo($c, CURLINFO_HEADER_SIZE);
    curl_close($c);
    return array($code, json_decode(substr($raw, $hs), true), substr($raw, 0, $hs));
}
function sim($tx)
{
    list($c, $s) = api('/api/swap/simulate', array('transaction' => $tx));
    return $c === 200 ? $s : array('ok' => false, 'error' => 'HTTP ' . $c, 'explain' => isset($s['error']) ? $s['error'] : '');
}
function simTxt($s)
{
    return $s['ok'] ? 'lands' . (!empty($s['jupiter']) ? ', Jupiter fills it' : '') . ($s['units'] ? ', ' . number_format($s['units']) . ' CU' : '')
        : 'fails: ' . ($s['explain'] ?: $s['error']);
}
function short($a) { return substr($a, 0, 4) . '...' . substr($a, -4); }

// ---------- Test wallets (public, funded) ----------
function systemWallets($mint, $minSol)
{
    $h = CG::get('/onchain/networks/solana/tokens/' . $mint . '/top_holders', array('holders' => 40), 600);
    $rows = tt_get($h, 'data.attributes.holders', array());
    $addrs = array_values(array_filter(array_map(function ($r) { return $r['address']; }, $rows), 'tt_is_address'));
    $acc = Rpc::call('getMultipleAccounts', array($addrs, array('encoding' => 'base64')), 20);
    $cand = array();
    foreach ($addrs as $i => $a) {
        $v = $acc['value'][$i];
        if ($v && $v['owner'] === SYS && $v['lamports'] >= $minSol * 1e9) {
            $cand[] = array('address' => $a, 'sol' => $v['lamports'] / 1e9, 'ata' => Sol::ata($a, $mint));
        }
    }
    $atas = $cand ? Rpc::call('getMultipleAccounts', array(array_map(function ($x) { return $x['ata']; }, $cand), array('encoding' => 'jsonParsed')), 20) : array('value' => array());
    $out = array();
    foreach ($cand as $i => $x) {
        $amt = (float) tt_get($atas, 'value.' . $i . '.data.parsed.info.tokenAmount.uiAmountString', 0);
        if ($amt > 0) {
            $out[] = array('address' => $x['address'], 'sol' => $x['sol'], 'amount' => $amt);
        }
    }
    usort($out, function ($x, $y) { return $y['amount'] < $x['amount'] ? -1 : 1; });
    return $out;
}
$jw = systemWallets(JUPM, 0.3);
$W = $jw ? $jw[0] : null;
$uw = systemWallets(MINT_USDC, 0.05);
$U = $uw ? $uw[0] : null;
rep($W ? null : false, 'test wallet with SOL and JUP', $W ? short($W['address']) . ' holds ' . round($W['sol'], 2) . ' SOL and ' . number_format($W['amount']) . ' JUP (public address, simulation only)' : 'none found');
rep($U ? null : false, 'test wallet with USDC', $U ? short($U['address']) . ' holds ' . round($U['sol'], 2) . ' SOL and ' . number_format($U['amount']) . ' USDC' : 'none found');
$kp = sodium_crypto_sign_keypair();
$EMPTY = Sol::b58encode(sodium_crypto_sign_publickey($kp));
rep(null, 'empty wallet (new keypair, 0 SOL)', short($EMPTY));
$solUsd = Swap::prices(array(MINT_SOL));
$solUsd = $solUsd[MINT_SOL];
$oneUsdSol = round(1 / $solUsd, 6);

// ---------- 1. Swap: buy JUP with SOL ----------
list($c, $q) = api('/api/swap/quote?side=buy&mint=' . JUPM . '&pay=' . MINT_SOL . '&amount=' . $oneUsdSol . '&slippageBps=100');
$okQ = $c === 200 && $q['out']['amount'] > 0 && $q['out']['min'] <= $q['out']['amount'] && $q['roundTrip'] !== null;
rep($okQ, 'swap quote: buy $1 of JUP with SOL', $okQ ? sprintf('%s SOL in, %.4f JUP out, min %.4f, toll %.3f%%, round trip %.3f%%, route %s', $oneUsdSol, $q['out']['amount'], $q['out']['min'], $q['tollPct'] * 100, $q['roundTrip'] * 100, $q['route']) : json_encode($q));
if ($okQ && $W) {
    list($c, $b) = api('/api/swap/build', array('quote' => $q['quote'], 'user' => $W['address']));
    rep($c === 200 && !empty($b['transaction']), 'swap build: unsigned transaction', $c === 200 ? strlen($b['transaction']) . ' bytes base64, priority fee ' . ($b['priorityLamports'] / 1e9) . ' SOL' : json_encode($b));
    if ($c === 200) {
        $s = sim($b['transaction']);
        rep($s['ok'] && $s['jupiter'], 'swap simulate: funded wallet buys', simTxt($s));
        $UNSIGNED = $b['transaction'];
    }
    // Jito protected build: tip instead of priority fee.
    list($c, $b) = api('/api/swap/build', array('quote' => $q['quote'], 'user' => $W['address'], 'protect' => true));
    $tipOk = $c === 200 && $b['protected'] && $b['jitoTipLamports'] >= 1000 && $b['jitoTipLamports'] <= 200000;
    rep($tipOk, 'swap build with Jito protection', $c === 200 ? 'tip ' . ($b['jitoTipLamports'] / 1e9) . ' SOL (cap 0.0002)' : json_encode($b));
    if ($c === 200) {
        $s = sim($b['transaction']);
        rep($s['ok'], 'swap simulate: Jito protected buy', simTxt($s));
    }
}
// The same buy from a wallet with no SOL: must fail in simulation with a plain reason, before any signing.
if ($okQ) {
    list($c, $b) = api('/api/swap/build', array('quote' => $q['quote'], 'user' => $EMPTY));
    if ($c === 200) {
        $s = sim($b['transaction']);
        $plain = !$s['ok'] && stripos($s['explain'], 'SOL') !== false;
        rep($plain, 'swap simulate: empty wallet is stopped before signing', simTxt($s));
        $EMPTY_TX = $b['transaction'];
    } else {
        rep(false, 'swap build for empty wallet', json_encode($b));
    }
}

// ---------- 2. Swap: sell JUP for SOL, and too much JUP ----------
if ($W) {
    list($c, $q2) = api('/api/swap/quote?side=sell&mint=' . JUPM . '&pay=' . MINT_SOL . '&amount=5&slippageBps=100');
    rep($c === 200, 'swap quote: sell 5 JUP for SOL', $c === 200 ? sprintf('%.6f SOL out, toll %.3f%%', $q2['out']['amount'], $q2['tollPct'] * 100) : json_encode($q2));
    if ($c === 200) {
        list($c, $b) = api('/api/swap/build', array('quote' => $q2['quote'], 'user' => $W['address']));
        $s = $c === 200 ? sim($b['transaction']) : array('ok' => false, 'error' => json_encode($b), 'explain' => '');
        rep($s['ok'], 'swap simulate: funded wallet sells', simTxt($s));
    }
    $too = ceil($W['amount'] * 3 + 1000);
    list($c, $q3) = api('/api/swap/quote?side=sell&mint=' . JUPM . '&pay=' . MINT_SOL . '&amount=' . $too . '&slippageBps=300');
    if ($c === 200) {
        list($c, $b) = api('/api/swap/build', array('quote' => $q3['quote'], 'user' => $W['address']));
        $s = $c === 200 ? sim($b['transaction']) : array('ok' => false, 'error' => json_encode($b), 'explain' => '');
        rep(!$s['ok'] && $s['explain'] !== '', 'swap simulate: selling more than the wallet holds is stopped', simTxt($s));
    } else {
        rep(null, 'swap quote: oversized sell', 'Jupiter would not quote ' . number_format($too) . ' JUP: ' . $q3['error']);
    }
}

sleep(4);
// ---------- 3. Swap: pay with USDC ----------
if ($U) {
    list($c, $q4) = api('/api/swap/quote?side=buy&mint=' . JUPM . '&pay=' . MINT_USDC . '&amount=2&slippageBps=100');
    if ($c === 200) {
        list($c, $b) = api('/api/swap/build', array('quote' => $q4['quote'], 'user' => $U['address']));
        $s = $c === 200 ? sim($b['transaction']) : array('ok' => false, 'error' => json_encode($b), 'explain' => '');
        rep($s['ok'], 'swap simulate: buy JUP paying 2 USDC', simTxt($s));
    } else {
        rep(false, 'swap quote: pay USDC', json_encode($q4));
    }
}

// ---------- 4. A fresh launch (pump.fun graduate, often Token-2022) ----------
list($c, $mig) = api('/api/pulse/migrated');
$rows = isset($mig['cards']) ? $mig['cards'] : (isset($mig['rows']) ? $mig['rows'] : array());
$PUMP = null;
foreach ($rows as $r) {
    if (!empty($r['mint'])) {
        $PUMP = $r;
        break;
    }
}
if ($PUMP && $W) {
    list($c, $q5) = api('/api/swap/quote?side=buy&mint=' . $PUMP['mint'] . '&pay=' . MINT_SOL . '&amount=' . $oneUsdSol . '&slippageBps=300');
    if ($c === 200) {
        list($c, $b) = api('/api/swap/build', array('quote' => $q5['quote'], 'user' => $W['address']));
        $s = $c === 200 ? sim($b['transaction']) : array('ok' => false, 'error' => json_encode($b), 'explain' => '');
        $prog = Rpc::call('getAccountInfo', array($PUMP['mint'], array('encoding' => 'base64')));
        $t22 = isset($prog['value']['owner']) && strpos($prog['value']['owner'], 'TokenzQd') === 0;
        rep($s['ok'], 'swap simulate: buy $1 of a fresh launch (' . (isset($PUMP['symbol']) ? $PUMP['symbol'] : short($PUMP['mint'])) . ($t22 ? ', Token-2022' : ', SPL token') . ')', simTxt($s));
    } else {
        rep(null, 'swap quote: fresh launch', (isset($PUMP['symbol']) ? $PUMP['symbol'] : '') . ': ' . json_encode($q5));
    }
}

sleep(4);
// ---------- 5. Blink (Solana Action) used by the bot's "Buy in your wallet" ----------
list($c, $rules) = api('/actions.json');
rep($c === 200 && !empty($rules['rules']), 'Blink: actions.json rules', $c === 200 ? json_encode($rules['rules']) : 'HTTP ' . $c);
list($c, $ag, $hdr) = api('/api/actions/toll/' . JUPM);
$acts = isset($ag['links']['actions']) ? $ag['links']['actions'] : array();
rep($c === 200 && count($acts) === 3 && stripos($hdr, 'Access-Control-Allow-Origin') !== false, 'Blink: GET card', $c === 200 ? $ag['title'] . ' | buttons: ' . implode(', ', array_map(function ($a) { return $a['label']; }, $acts)) . ' | CORS ' . (stripos($hdr, 'Access-Control-Allow-Origin') !== false ? 'yes' : 'no') : 'HTTP ' . $c);
if ($W) {
    list($c, $ap) = api('/api/actions/toll/' . JUPM . '?usd=1', array('account' => $W['address']));
    if ($c === 200 && !empty($ap['transaction'])) {
        $s = sim($ap['transaction']);
        rep($s['ok'], 'Blink: POST buy $1, simulated', simTxt($s) . ' | ' . $ap['message']);
    } else {
        rep(false, 'Blink: POST buy $1', 'HTTP ' . $c . ' ' . json_encode($ap));
    }
}
list($c, $ap) = api('/api/actions/toll/' . JUPM . '?usd=0.5', array('account' => $EMPTY));
rep($c === 400, 'Blink: $0.50 is refused', 'HTTP ' . $c . ': ' . (isset($ap['message']) ? $ap['message'] : ''));
list($c, $ap) = api('/api/actions/toll/' . JUPM . '?usd=1', array('account' => 'not-a-wallet'));
rep($c === 400, 'Blink: bad wallet is refused', 'HTTP ' . $c . ': ' . (isset($ap['message']) ? $ap['message'] : ''));
list($c, $ap) = api('/api/actions/toll/' . JUPM . '?usd=1', array('account' => $EMPTY));
if ($c === 200) {
    $s = sim($ap['transaction']);
    rep(!$s['ok'], 'Blink: empty wallet, simulated', simTxt($s));
}

sleep(4);
// ---------- 6. Take-profit ladder (Jupiter limit orders) ----------
$jpx = Swap::prices(array(JUPM));
$jpx = $jpx[JUPM];
$tok = ceil(16 / $jpx);
list($c, $ld) = api('/api/token/' . JUPM . '/ladder?tokens=' . $tok . '&n=2&from=0.1&to=0.3');
$okL = $c === 200 && count($ld['rungs']) === 2;
rep($okL, 'ladder plan: ' . $tok . ' JUP in 2 rungs', $okL ? implode(' | ', array_map(function ($r) { return sprintf('+%d%%: %.0f JUP at $%.4f = $%.2f%s', $r['above'] * 100, $r['tokens'], $r['price'], $r['usd'], $r['tooSmall'] ? ' (under $5)' : ''); }, $ld['rungs'])) : json_encode($ld));
if ($okL && $W) {
    $r = $ld['rungs'][0];
    list($c, $o) = api('/api/orders/limit', array('mint' => JUPM, 'tokens' => $r['tokens'], 'price' => $r['price'], 'user' => $W['address']));
    if ($c === 200) {
        $s = sim($o['transaction']);
        rep($s['ok'], 'ladder: place rung 1 as a Jupiter limit order, simulated', simTxt($s) . ' | order ' . short((string) $o['order']));
    } else {
        rep(false, 'ladder: place rung 1', 'HTTP ' . $c . ' ' . json_encode($o));
    }
    list($c, $o) = api('/api/orders/limit', array('mint' => JUPM, 'tokens' => 1, 'price' => $r['price'], 'user' => $W['address']));
    rep($c === 422, 'ladder: a rung under $5 is refused', 'HTTP ' . $c . ': ' . (isset($o['error']) ? $o['error'] : ''));
    list($c, $o) = api('/api/orders/limit', array('mint' => JUPM, 'tokens' => $r['tokens'], 'price' => $r['price'], 'user' => $EMPTY));
    if ($c === 200) {
        $s = sim($o['transaction']);
        rep(!$s['ok'], 'ladder: empty wallet, simulated', simTxt($s));
    } else {
        rep($c === 422, 'ladder: empty wallet refused by Jupiter', 'HTTP ' . $c . ': ' . (isset($o['error']) ? $o['error'] : ''));
    }
}
// Open orders and cancel: find a wallet that really has an open order, through the limit order program's history.
$sigs = Rpc::call('getSignaturesForAddress', array(LO2, array('limit' => 60)), 20);
$seen = array();
$found = null;
foreach (array_slice($sigs ?: array(), 0, 60) as $x) {
    if (count($seen) >= 8 || $found) {
        break;
    }
    if (!empty($x['err'])) {
        continue;
    }
    $tx = Rpc::call('getTransaction', array($x['signature'], array('encoding' => 'json', 'maxSupportedTransactionVersion' => 0)), 15);
    $payer = tt_get($tx, 'transaction.message.accountKeys.0');
    if (!$payer || isset($seen[$payer])) {
        continue;
    }
    $seen[$payer] = 1;
    list($c, $op) = api('/api/orders/open/' . $payer);
    if ($c === 200 && !empty($op['orders'])) {
        $found = array($payer, $op['orders'][0]);
    }
}
rep($found ? true : null, 'open orders: read a wallet\'s live Jupiter limit orders', $found ? short($found[0]) . ' has ' . count($op['orders']) . ' open; first ' . short((string) $found[1]['order']) . ' sells ' . $found[1]['making'] . ' for ' . $found[1]['taking'] : 'no open order among the last ' . count($seen) . ' order wallets');
if ($found) {
    list($c, $cx) = api('/api/orders/cancel', array('order' => $found[1]['order'], 'user' => $found[0]));
    if ($c === 200) {
        $s = sim($cx['transaction']);
        rep($s['ok'], 'cancel order: transaction built and simulated as its owner', simTxt($s));
    } else {
        rep(false, 'cancel order', 'HTTP ' . $c . ' ' . json_encode($cx));
    }
}
list($c, $op) = api('/api/orders/open/' . $EMPTY);
rep($c === 200 && $op['orders'] === array(), 'open orders: empty wallet has none', 'HTTP ' . $c);

// ---------- 7. Stops ----------
list($c, $st) = api('/api/token/' . JUPM . '/stop?usd=100&stop=0.1&slip=0.03');
$okS = $c === 200 && !empty($st['found']) && abs($st['stopPrice'] / $st['priceUsd'] - 0.9) < 1e-6 && $st['valueAtStop'] > 89 && $st['valueAtStop'] < 91;
rep($okS, 'stop plan: $100 of JUP, stop 10% below', $c === 200 ? sprintf('price $%.4f, stop at $%.4f, worth $%.2f at the stop, worst fill $%.2f, after the exit toll $%s; a 10%% daily fall on %d of %d days', $st['priceUsd'], $st['stopPrice'], $st['valueAtStop'], $st['worstFill'], $st['proceeds'] === null ? 'n/a' : round($st['proceeds'], 2), $st['daysHit'], $st['days']) : json_encode($st));
list($c, $t2) = api('/api/trigger2/vault');
rep(tt_env('JUPITER_API_KEY') === '' ? $c === 503 : $c !== 503, 'stop order on-chain (Trigger V2 proxy)', 'HTTP ' . $c . ': ' . (isset($t2['error']) ? $t2['error'] : json_encode($t2)));
list($c, $t2) = api('/api/trigger2/not/allowed/x', array());
rep($c === 404 || $c === 503, 'Trigger V2 proxy refuses calls outside its list', 'HTTP ' . $c);

// ---------- 7b. Recurring orders from the entry and exit planner ----------
if ($U) {
    list($c, $ro) = api('/api/plan/order', array('mint' => JUPM, 'side' => 'buy', 'usd' => 100, 'orders' => 2, 'intervalSec' => 3600, 'user' => $U['address']));
    if ($c === 200) {
        $s = sim($ro['transaction']);
        rep($s['ok'], 'recurring order: buy $100 of JUP in 2 orders with USDC, simulated', simTxt($s));
    } else {
        rep(false, 'recurring order: buy', 'HTTP ' . $c . ' ' . json_encode($ro));
    }
}
if ($W) {
    list($c, $ro) = api('/api/plan/order', array('mint' => JUPM, 'side' => 'sell', 'usd' => 100, 'orders' => 2, 'intervalSec' => 3600, 'user' => $W['address']));
    if ($c === 200) {
        $s = sim($ro['transaction']);
        rep($s['ok'], 'recurring order: sell $100 of JUP in 2 orders, simulated', simTxt($s));
    } else {
        rep(false, 'recurring order: sell', 'HTTP ' . $c . ' ' . json_encode($ro));
    }
}
list($c, $ro) = api('/api/plan/order', array('mint' => JUPM, 'side' => 'buy', 'usd' => 100, 'orders' => 2, 'intervalSec' => 3600, 'user' => '7VHUFJHWu2CuExkJcJrzhQPJ2oygupTWkL2A2For4BmE'));
if ($c === 200) {
    $s = sim($ro['transaction']);
    rep(!$s['ok'] && stripos($s['explain'], 'does not hold enough') !== false, 'recurring order: wallet with 34.73 USDC in its main account cannot fund $100', simTxt($s));
}
list($c, $ro) = api('/api/plan/order', array('mint' => JUPM, 'side' => 'buy', 'usd' => 60, 'orders' => 2, 'intervalSec' => 3600, 'user' => $EMPTY));
rep($c === 422, 'recurring order: $60 is refused', 'HTTP ' . $c . ': ' . (isset($ro['error']) ? $ro['error'] : ''));

sleep(4);
// ---------- 8. Jito tip, send refusals, status ----------
list($c, $tp) = api('/api/jito/tip');
rep($c === 200 && $tp['lamports'] >= 1000 && $tp['lamports'] <= 200000, 'Jito tip', $c === 200 ? ($tp['lamports'] / 1e9) . ' SOL' . ($tp['capped'] ? ' (capped)' : '') : json_encode($tp));
if (isset($UNSIGNED)) {
    // An unsigned transaction cannot land; the relay must refuse it with a reason, plain and protected.
    list($c, $sd) = api('/api/tx/send', array('transaction' => $UNSIGNED));
    rep($c === 422, 'send: unsigned transaction is refused (normal)', 'HTTP ' . $c . ': ' . (isset($sd['error']) ? $sd['error'] : json_encode($sd)));
    list($c, $sd) = api('/api/tx/send', array('transaction' => $UNSIGNED, 'protected' => true));
    rep($c === 422, 'send: unsigned transaction is refused (Jito)', 'HTTP ' . $c . ': ' . (isset($sd['error']) ? $sd['error'] : json_encode($sd)));
}
list($c, $sd) = api('/api/tx/send', array('transaction' => 'abc'));
rep($c === 422, 'send: garbage is refused', 'HTTP ' . $c . ': ' . (isset($sd['error']) ? $sd['error'] : ''));
if ($W) {
    $ss = Rpc::call('getSignaturesForAddress', array($W['address'], array('limit' => 5)), 15);
    $sig = null;
    foreach ($ss as $x) {
        if (empty($x['err'])) {
            $sig = $x['signature'];
            break;
        }
    }
    if ($sig) {
        list($c, $tx) = api('/api/tx/' . $sig . '?wallet=' . $W['address']);
        rep($c === 200 && in_array($tx['state'], array('confirmed', 'finalized'), true), 'tx status: a real recent transaction', $c === 200 ? $tx['state'] . ', fee ' . $tx['feeSol'] . ' SOL, ' . count($tx['changes']) . ' balance changes' : json_encode($tx));
    }
}

sleep(4);
// ---------- 9. Signing: a Tolltale-style signature on the empty wallet's transaction ----------
// Signs the message bytes with the new key (as assets/js/account.js does) and simulates with signature checks on:
// a valid signature gets past verification and stops only at "no SOL".
list($c, $qf) = api('/api/swap/quote?side=buy&mint=' . JUPM . '&pay=' . MINT_SOL . '&amount=' . $oneUsdSol . '&slippageBps=100');
list($c, $bf) = api('/api/swap/build', array('quote' => $qf['quote'], 'user' => $EMPTY));
if ($c === 200) {
    $raw = base64_decode($bf['transaction']);
    $n = ord($raw[0]);
    $msg = substr($raw, 1 + 64 * $n);
    $sig = sodium_crypto_sign_detached($msg, sodium_crypto_sign_secretkey($kp));
    $signed = base64_encode(chr($n) . $sig . substr($raw, 1 + 64, 64 * ($n - 1)) . $msg);
    $v = Rpc::call('simulateTransaction', array($signed, array('encoding' => 'base64', 'sigVerify' => true, 'commitment' => 'processed')), 20);
    $err = json_encode(tt_get($v, 'value.err'));
    rep(stripos($err, 'Signature') === false, 'signing: signature passes Solana\'s check', 'simulation error after the signature check: ' . $err . ' (the wallet has no SOL)');
    // The relay with a correct signature: Solana must refuse it only because the wallet has no SOL. Nothing can land.
    list($c, $sd) = api('/api/tx/send', array('transaction' => $signed));
    rep($c === 422 && stripos($sd['error'], 'no SOL') !== false, 'send: correctly signed, empty wallet', 'HTTP ' . $c . ': ' . (isset($sd['error']) ? $sd['error'] : json_encode($sd)));
    list($c, $sd) = api('/api/tx/send', array('transaction' => $signed, 'protected' => true));
    rep($c === 422 && stripos($sd['error'], 'no SOL') !== false, 'send: correctly signed, empty wallet, Jito', 'HTTP ' . $c . ': ' . (isset($sd['error']) ? $sd['error'] : json_encode($sd)));
    // Signed with another key: refused before any node sees it.
    $other = sodium_crypto_sign_keypair();
    $bad = base64_encode(chr($n) . sodium_crypto_sign_detached($msg, sodium_crypto_sign_secretkey($other)) . substr($raw, 1 + 64, 64 * ($n - 1)) . $msg);
    list($c, $sd) = api('/api/tx/send', array('transaction' => $bad));
    rep($c === 422 && stripos($sd['error'], 'does not match') !== false, 'send: signed by the wrong key is refused', 'HTTP ' . $c . ': ' . (isset($sd['error']) ? $sd['error'] : json_encode($sd)));
}

$f = count(array_filter($R, function ($r) { return $r[0] === 'FAIL'; }));
$p = count(array_filter($R, function ($r) { return $r[0] === 'PASS'; }));
echo "\nTOTAL PASS $p, FAIL $f\n";
