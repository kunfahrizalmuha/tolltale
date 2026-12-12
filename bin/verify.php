<?php
// Checks Tolltale's numbers against the raw sources: CoinGecko, Jupiter, Solana RPC and Yahoo Finance.
// Every check fetches its source itself and recomputes the number. No Tolltale code is loaded, so a bug in the
// app cannot hide inside the check. The app must be running.
//
//   php bin/verify.php                                   every check, against APP_URL or http://127.0.0.1:8000
//   php bin/verify.php --base=http://127.0.0.1:8117      another host
//   php bin/verify.php prices roundtrips risk            only some checks (names are listed at the bottom)
//
// PASS: the number matches the source. WARN: it differs by more than the tolerance, usually because the source
// moved since Tolltale cached it (the line says how old the cached number is). FAIL: the number or arithmetic is wrong.
if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}
@set_time_limit(0);
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING);

$ENV = array();
foreach (@file(__DIR__ . '/../.env', FILE_IGNORE_NEW_LINES) ?: array() as $line) {
    if (preg_match('/^\s*([A-Z0-9_]+)\s*=\s*(.*)$/', $line, $m)) {
        $ENV[$m[1]] = trim($m[2], " \t\"'");
    }
}
$args = array_slice($argv, 1);
$BASE = '';
foreach ($args as $i => $a) {
    if (strpos($a, '--base=') === 0) {
        $BASE = substr($a, 7);
        unset($args[$i]);
    }
}
$BASE = rtrim($BASE ?: (!empty($ENV['APP_URL']) ? $ENV['APP_URL'] : 'http://127.0.0.1:8000'), '/');
$KEY = isset($ENV['COINGECKO_API_KEY']) ? $ENV['COINGECKO_API_KEY'] : '';
$PRO = !isset($ENV['COINGECKO_PLAN']) || strtolower($ENV['COINGECKO_PLAN']) !== 'demo';
$RPC = !empty($ENV['SOLANA_RPC_URL']) ? $ENV['SOLANA_RPC_URL'] : 'https://api.mainnet-beta.solana.com';
if ($KEY === '') {
    exit("Set COINGECKO_API_KEY in .env first.\n");
}

const SOL = 'So11111111111111111111111111111111111111112';
const USDC = 'EPjFWdd5AufqSSqeM2qN1xzybapC8G4wEGGkZwyTDt1v';
const JUP = 'JUPyiwrYJFskUPiHa7hkeR8VUtAeFoSYbKedZNsDvCN';
const BONK = 'DezXAZ8z7PnrnRJjz3wXBoRgixCa6xjnB7YaB1pPB263';
const WAL = '32FExDTGSrfQ7t2mNofMBnutVizX92uMLe1fkTfqEpqk';   // a small wallet with recent swaps
const RICH = 'EXJHiMkj6NRFDfhWBMKccHNwdSpCT7tdvQeRf87yHm6T';  // holds SOL and JUP, for simulations
/**
 * A wallet made for this run, so it has never held SOL and a swap from it must fail in simulation. (A public
 * "nearly empty" wallet used here before was funded on December 12, 2026, and its simulation then passed.)
 */
function fresh_wallet()
{
    $bin = random_bytes(32);
    $alpha = '123456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';
    $digits = array(0);
    for ($i = 0; $i < strlen($bin); $i++) {
        $carry = ord($bin[$i]);
        for ($j = 0; $j < count($digits); $j++) {
            $carry += $digits[$j] << 8;
            $digits[$j] = $carry % 58;
            $carry = intdiv($carry, 58);
        }
        while ($carry > 0) {
            $digits[] = $carry % 58;
            $carry = intdiv($carry, 58);
        }
    }
    $out = '';
    for ($i = 0; $i < strlen($bin) && $bin[$i] === "\0"; $i++) {
        $out .= '1';
    }
    for ($j = count($digits) - 1; $j >= 0; $j--) {
        $out .= $alpha[$digits[$j]];
    }
    return $out;
}
const LPW = 'Hmv2kTAbwV9gNafx2L1aDHmUmP339KjasaVrFNujEBkJ';   // holds Orca Whirlpool and Raydium CLMM positions, in and out of range
const LPW2 = '5EW5MA1X3dsUTAtBRUPFXKqt9t7TVjLTd8jznVvkr1er';  // holds Meteora DLMM and Orca positions

$R = array('PASS' => 0, 'WARN' => 0, 'FAIL' => 0);
function rep($level, $name, $msg)
{
    global $R;
    $R[$level]++;
    printf("%-4s | %-44s | %s\n", $level, $name, $msg);
}

function http($url, $headers = array(), $body = null, $timeout = 180)
{
    $h = array('User-Agent: Mozilla/5.0 (tolltale-verify)');
    foreach ($headers as $k => $v) {
        $h[] = $k . ': ' . $v;
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $h, CURLOPT_TIMEOUT => $timeout,
        CURLOPT_FOLLOWLOCATION => true, CURLOPT_ENCODING => ''));
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    }
    $raw = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($raw === false) {
        throw new Exception('network error on ' . $url . ': ' . $err);
    }
    return array($code, $raw);
}
function getj($url, $headers = array())
{
    list($c, $raw) = http($url, $headers);
    $d = json_decode($raw, true);
    if ($c !== 200 || $d === null) {
        throw new Exception('HTTP ' . $c . ' from ' . preg_replace('/\?.*/', '', $url) . ': ' . substr($raw, 0, 120));
    }
    return $d;
}
/** A Tolltale API call: returns array(status, decoded body). */
function tt($path, $body = null)
{
    global $BASE;
    list($c, $raw) = http($BASE . $path, $body === null ? array('Accept' => 'application/json') : array('Content-Type' => 'application/json'),
        $body === null ? null : json_encode($body));
    return array($c, json_decode($raw, true));
}
function ttd($path, $body = null)
{
    list($c, $d) = tt($path, $body);
    return $d;
}
function cg($path, $params = array())
{
    global $KEY, $PRO;
    $url = ($PRO ? 'https://pro-api.coingecko.com/api/v3' : 'https://api.coingecko.com/api/v3') . $path . ($params ? '?' . http_build_query($params) : '');
    return getj($url, array($PRO ? 'x-cg-pro-api-key' : 'x-cg-demo-api-key' => $KEY, 'Accept' => 'application/json'));
}
function jup($in, $out, $amount, $slip = 100)
{
    return getj('https://lite-api.jup.ag/swap/v1/quote?' . http_build_query(array('inputMint' => $in, 'outputMint' => $out,
        'amount' => sprintf('%.0f', $amount), 'slippageBps' => $slip)));
}
function rpc($method, $params)
{
    global $RPC;
    list($c, $raw) = http($RPC, array('Content-Type' => 'application/json'), json_encode(array('jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params)), 60);
    $d = json_decode($raw, true);
    if (!isset($d['result'])) {
        throw new Exception('RPC ' . $method . ': ' . substr($raw, 0, 160));
    }
    return $d['result'];
}
function close($a, $b, $rel = null, $abs = null)
{
    if ($a === null || $b === null) {
        return false;
    }
    if ($abs !== null && abs($a - $b) <= $abs) {
        return true;
    }
    return $rel !== null && $b != 0 && abs($a / $b - 1) <= $rel;
}
function first($list, $fn)
{
    foreach ((array) $list as $x) {
        if ($fn($x)) {
            return $x;
        }
    }
    return null;
}
function pct($x, $d = 2)
{
    return $x === null ? 'n/a' : number_format($x * 100, $d) . '%';
}
function median($xs)
{
    sort($xs);
    $n = count($xs);
    return $n ? ($n % 2 ? $xs[($n - 1) / 2] : ($xs[$n / 2 - 1] + $xs[$n / 2]) / 2) : null;
}

/* ---------- 1. every endpoint and page answers ---------- */
function c_endpoints()
{
    global $BASE;
    $paths = array('/api/health', '/api/search?q=jup', '/api/board', '/api/token/' . JUP, '/api/token/' . JUP . '/tolls', '/api/token/' . JUP . '/chart',
        '/api/token/' . JUP . '/bots', '/api/token/' . JUP . '/unwind?usd=50000&maxLoss=0.01', '/api/token/' . JUP . '/holders', '/api/token/' . JUP . '/hedge',
        '/api/token/' . JUP . '/cex', '/api/token/' . JUP . '/slippage', '/api/token/' . JUP . '/holdertrend', '/api/token/' . JUP . '/flow',
        '/api/token/' . JUP . '/supply', '/api/token/' . JUP . '/news', '/api/token/' . JUP . '/stop?usd=1000&stop=0.1', '/api/wallet/' . LPW . '/lp', '/api/jito/tip', '/api/tg/status', '/api/wallet/' . WAL . '/holdings', '/api/wallet/' . WAL . '/trades?days=30',
        '/api/wallet/' . WAL . '/audit?days=30&page=1', '/api/wallet/' . WAL . '/pnl', '/api/funding', '/api/stocks', '/api/treasury',
        '/api/treasury/companies', '/api/network/fees', '/api/logos?m=' . JUP . ',' . BONK, '/api/cohort?dex=pumpswap&days=7&entry=1&hold=24&minVol=10000',
        '/api/screener', '/api/lp/' . SOL . '?quote=USDC&usd=10000', '/api/pulse/new', '/api/pulse/stretch', '/api/pulse/migrated', '/api/pulse/market',
        '/api/radar/movers?d=24h', '/api/radar/listings', '/api/radar/attention', '/api/radar/sectors', '/api/status', '/api/prices?m=' . SOL . ',' . JUP,
        '/api/swap/quote?side=buy&mint=' . JUP . '&pay=' . SOL . '&amount=0.5&slippageBps=100', '/api/actions/toll/' . JUP, '/actions.json', '/openapi.json');
    $pages = array('/llms.txt', '/robots.txt', '/sitemap.xml', '/cli', '/', '/pulse', '/radar', '/status', '/token/' . JUP, '/wallet/' . WAL, '/funding',
        '/stocks', '/treasury', '/compare', '/watchlist', '/journal', '/docs', '/method', '/cohort', '/lp', '/screener', '/risk', '/learn', '/profile');
    $bad = array();
    foreach ($paths as $p) {
        try {
            list($st, $d) = tt($p);
            if ($st !== 200 || $d === null || (is_array($d) && !empty($d['error']))) {
                $bad[] = $p . ' -> ' . $st;
            }
        } catch (Exception $e) {
            $bad[] = $p . ' -> ' . $e->getMessage();
        }
    }
    foreach ($pages as $p) {
        try {
            list($st) = http($BASE . $p, array(), null, 90);
            if ($st !== 200) {
                $bad[] = $p . ' -> ' . $st;
            }
        } catch (Exception $e) {
            $bad[] = $p . ' -> ' . $e->getMessage();
        }
    }
    rep($bad ? 'FAIL' : 'PASS', 'all endpoints and pages answer 200', (count($paths) + count($pages)) . ' checked' . ($bad ? '; ' . implode(' | ', $bad) : ''));
}

/* ---------- 2. prices against CoinGecko ---------- */
function c_prices()
{
    $raw = cg('/onchain/simple/networks/solana/token_price/' . SOL . ',' . JUP . ',' . BONK);
    $raw = $raw['data']['attributes']['token_prices'];
    $agg = cg('/simple/price', array('ids' => 'solana', 'vs_currencies' => 'usd'));
    $raw[SOL] = $agg['solana']['usd'];  // Tolltale prices SOL from CoinGecko's aggregated price (see Swap::solUsd)
    foreach (array(SOL => array('SOL', 9), JUP => array('JUP', 6), BONK => array('BONK', 5)) as $m => $x) {
        $ov = ttd('/api/token/' . $m);
        $a = $ov['token']['priceUsd'];
        $b = (float) $raw[$m];
        rep(close($a, $b, 0.02) ? 'PASS' : 'FAIL', 'price ' . $x[0] . ' vs CoinGecko', sprintf('Tolltale %.8g, CoinGecko %.8g, diff %+.2f%%', $a, $b, ($a / $b - 1) * 100));
        // And against the market itself: the price a $100 sale on Jupiter gets now.
        $q = jup($m, USDC, 100 / $a * pow(10, $x[1]));
        $live = $q['outAmount'] / 1e6 / ($q['inAmount'] / pow(10, $x[1]));
        rep(close($a, $live, 0.02) ? 'PASS' : 'WARN', 'price ' . $x[0] . ' vs Jupiter now', sprintf('Tolltale %.8g, a $100 sale fills at %.8g, diff %+.2f%%', $a, $live, ($a / $live - 1) * 100));
    }
}

/* ---------- 3. round trips against fresh Jupiter quotes ---------- */
function c_roundtrips()
{
    $t = ttd('/api/token/' . JUP . '/tolls');
    $row = first($t['rows'], function ($r) { return $r['usd'] == 1000; });
    $buy = jup(USDC, JUP, 1000 * 1e6);
    $sell = jup(JUP, USDC, $buy['outAmount']);
    $mine = 1 - $sell['outAmount'] / 1e6 / 1000;
    rep(close($row['roundTrip'], $mine, null, 0.003) ? 'PASS' : 'WARN', 'JUP $1k round trip vs Jupiter now',
        sprintf('Tolltale %s (quoted %ds ago), fresh %s', pct($row['roundTrip'], 3), time() - $t['quotedAt'], pct($mine, 3)));
    $bd = ttd('/api/board');
    $sol = first($bd['rows'], function ($r) { return $r['mint'] === SOL; });
    $b2 = jup(USDC, SOL, 1000 * 1e6);
    $s2 = jup(SOL, USDC, $b2['outAmount']);
    $m2 = 1 - $s2['outAmount'] / 1e6 / 1000;
    rep(close($sol['tolls']['1000'], $m2, null, 0.003) ? 'PASS' : 'WARN', 'board SOL $1k vs Jupiter now',
        sprintf('board %s, fresh %s (board age %ds)', pct($sol['tolls']['1000'], 3), pct($m2, 3), time() - $bd['updated']));
    $e = $t['exit'];
    $ok = $e['p1']['usd'] <= $e['p3']['usd'] && $e['p3']['usd'] <= $e['p10']['usd'];
    rep($ok ? 'PASS' : 'FAIL', 'exit capacity ordered 1% <= 3% <= 10%', sprintf('%.0f / %.0f / %.0f', $e['p1']['usd'], $e['p3']['usd'], $e['p10']['usd']));
    $q = jup(JUP, USDC, $e['p3']['usd'] / $t['refPrice'] * 1e6);
    $loss = 1 - $q['outAmount'] / 1e6 / $e['p3']['usd'];
    rep(abs($loss - 0.03) < 0.012 ? 'PASS' : 'WARN', 'sale at the 3% exit size loses ~3%', sprintf('selling $%.0f of JUP now loses %s', $e['p3']['usd'], pct($loss)));
}

/* ---------- 4. mint powers against Solana RPC ---------- */
function c_mints()
{
    $st = ttd('/api/stocks');
    $tok = null;
    foreach ($st['assets'] as $a) {
        if ($a['ticker'] === 'NVDA') {
            $tok = first($a['tokens'], function ($t) { return $t['issuer'] === 'xStocks'; });
        }
    }
    foreach (array(JUP => 'JUP', BONK => 'BONK', $tok['mint'] => 'NVDAx') as $m => $n) {
        $acc = rpc('getAccountInfo', array($m, array('encoding' => 'jsonParsed')));
        $acc = $acc['value']['data']['parsed']['info'];
        $ov = ttd('/api/token/' . $m);
        $txt = json_encode(isset($ov['flags']) ? $ov['flags'] : null);
        $mintOn = isset($acc['mintAuthority']);
        $frzOn = isset($acc['freezeAuthority']);
        $ext = array();
        foreach (isset($acc['extensions']) ? $acc['extensions'] : array() as $x) {
            $ext[] = $x['extension'];
        }
        $saysFixed = strpos($txt, 'Supply is fixed') !== false;
        $saysNoFreeze = strpos($txt, 'No freeze') !== false || stripos($txt, 'cannot freeze') !== false;
        rep($saysFixed !== $mintOn && $saysNoFreeze !== $frzOn ? 'PASS' : 'FAIL', 'mint powers ' . $n . ' vs RPC',
            sprintf('chain: mint auth %s, freeze %s, ext [%s]; Tolltale says fixed=%s, no-freeze=%s', json_encode($mintOn), json_encode($frzOn), implode(',', $ext), json_encode($saysFixed), json_encode($saysNoFreeze)));
        if ($n === 'NVDAx') {
            foreach (isset($acc['extensions']) ? $acc['extensions'] : array() as $x) {
                if ($x['extension'] === 'scaledUiAmountConfig') {
                    $s = $x['state'];
                    $mult = time() >= (int) $s['newMultiplierEffectiveTimestamp'] ? (float) $s['newMultiplier'] : (float) $s['multiplier'];
                    rep(close($tok['multiplier'], $mult, 1e-6) ? 'PASS' : 'FAIL', 'NVDAx multiplier vs mint', 'Tolltale ' . $tok['multiplier'] . ', mint ' . $mult);
                }
            }
        }
    }
}

/* ---------- 5. stock tokens: fair value and premium ---------- */
function c_stocks()
{
    $st = ttd('/api/stocks');
    $a = first($st['assets'], function ($x) { return $x['ticker'] === 'NVDA'; });
    $t = first($a['tokens'], function ($x) { return $x['issuer'] === 'xStocks'; });
    $y = getj('https://query1.finance.yahoo.com/v8/finance/chart/NVDA?interval=1d&range=5d');
    $listed = $y['chart']['result'][0]['meta']['regularMarketPrice'];
    $fair = $listed * $t['multiplier'];
    rep(close($t['fairUsd'], $fair, 0.01) ? 'PASS' : 'FAIL', 'NVDAx fair value = listed x multiplier', sprintf('Tolltale %.2f, Yahoo %s x %.6f = %.2f', $t['fairUsd'], $listed, $t['multiplier'], $fair));
    $prem = $t['execUsd'] / $t['fairUsd'] - 1;
    rep(close($t['premium'], $prem, null, 1e-6) ? 'PASS' : 'FAIL', 'NVDAx premium = exec / fair - 1', pct($t['premium'], 3) . ' vs recomputed ' . pct($prem, 3));
    $q = jup(USDC, $t['mint'], 1000 * 1e6);
    $info = rpc('getAccountInfo', array($t['mint'], array('encoding' => 'jsonParsed')));
    $ui = $q['outAmount'] / pow(10, $info['value']['data']['parsed']['info']['decimals']);
    rep(close($t['execUsd'], 1000 / $ui, 0.01) ? 'PASS' : 'WARN', 'NVDAx fill price vs Jupiter now', sprintf('Tolltale %.2f, fresh $1k buy fills at %.2f per token', $t['execUsd'], 1000 / $ui));
    $p = $a['perps'];
    rep($p['price'] && $p['oi'] ? 'PASS' : 'FAIL', 'NVDA perps present', sprintf('OI %.0f, price %.2f, %d venues', $p['oi'], $p['price'], count($p['venues'])));
}

/* ---------- 6. funding against raw derivatives ---------- */
function c_funding()
{
    $f = ttd('/api/funding');
    $sol = first($f['coins'], function ($c) { return $c['id'] === 'solana'; });
    $v = null;
    foreach ($sol['venues'] as $x) {
        if ($v === null || $x['oi'] > $v['oi']) {
            $v = $x;
        }
    }
    $apr = $v['ratePct'] / 100 * (24 / $v['hours']) * 365;
    rep(close($v['apr'], $apr, 1e-6, 1e-9) ? 'PASS' : 'FAIL', 'funding APR math (' . $v['market'] . ')', sprintf('rate %s%% per %sh -> %.2f%%/yr; Tolltale %.2f%%', $v['ratePct'], $v['hours'], $apr * 100, $v['apr'] * 100));
    $all = cg('/derivatives', array('include_tickers' => 'unexpired'));
    $word = strtolower(explode(' ', $v['market'])[0]);
    $mine = first($all, function ($d) use ($word, $v) { return strpos(strtolower(isset($d['market']) ? $d['market'] : ''), $word) !== false && $d['symbol'] === $v['symbol']; });
    if ($mine) {
        rep(close((float) $mine['funding_rate'], $v['ratePct'], null, 0.0005) ? 'PASS' : 'WARN', 'funding rate vs raw CoinGecko', 'raw ' . $mine['funding_rate'] . ', Tolltale ' . $v['ratePct']);
    } else {
        rep('WARN', 'funding rate vs raw CoinGecko', 'venue ' . $v['market'] . ' ' . $v['symbol'] . ' not found in the raw list');
    }
    $w = 0;
    $s = 0;
    foreach ($sol['venues'] as $x) {
        if ($x['oi'] && $x['apr'] !== null && $x['confidence'] !== 'assumed') {
            $w += $x['oi'];
            $s += $x['apr'] * $x['oi'];
        }
    }
    $bad = 0;
    foreach ($sol['venues'] as $x) {
        if (isset($x['price']) && $x['price'] !== null && $x['price'] < 10) {
            $bad++;
        }
    }
    rep(!$bad ? 'PASS' : 'FAIL', 'no basis from rounded prices', $bad ? $bad . ' venues with a sub-$10 price used' : 'all basis values come from prices >= $10');
    $leak = array();
    foreach ($f['coins'] as $c) {
        if (in_array($c['symbol'], array('MOODENG', 'ME', 'GOAT', 'JUP'), true)) {
            foreach ($c['venues'] as $x) {
                if ($x['basis'] !== null) {
                    $leak[] = $c['symbol'] . ' ' . $x['market'];
                }
            }
        }
    }
    rep(!$leak ? 'PASS' : 'FAIL', 'sub-$10 perps show no basis', !$leak ? 'MOODENG, ME, GOAT, JUP: basis n/a' : implode(', ', array_slice($leak, 0, 3)));
    rep(close($sol['aprWeighted'], $s / $w, null, 1e-6) ? 'PASS' : 'FAIL', 'SOL OI weighted APR', sprintf('Tolltale %.3f%%, recomputed %.3f%%', $sol['aprWeighted'] * 100, $s / $w * 100));
}

/* ---------- 7. pulse cards against raw launchpad records ---------- */
function c_pulse()
{
    $d = ttd('/api/pulse/stretch');
    $cards = array_slice($d['cards'], 0, 8);
    $raw = cg('/onchain/networks/solana/tokens/multi/' . implode(',', array_map(function ($c) { return $c['mint']; }, $cards)));
    $by = array();
    foreach ($raw['data'] as $t) {
        $by[$t['attributes']['address']] = $t['attributes'];
    }
    // Curves move by the second and the feed is cached for up to a minute, so a gap in graduation is reported
    // with the feed's age as a WARN; the depth arithmetic must match exactly.
    $age = time() - $d['updated'];
    $drift = array();
    $bad = array();
    foreach ($cards as $c) {
        $r = isset($by[$c['mint']]) ? $by[$c['mint']] : null;
        $g = $r && !empty($r['launchpad_details']) ? $r['launchpad_details']['graduation_percentage'] : null;
        if ($g === null || abs((float) $g - $c['graduation']) > 3) {
            $drift[] = $c['symbol'] . ' ' . $c['graduation'] . ' vs ' . json_encode($g);
        }
        if ($r && !empty($r['launchpad_details']['completed'])) {
            $drift[] = $c['symbol'] . ' has completed since';
        }
        $dr = $c['mcapUsd'] ? min(1, $c['liquidityUsd'] / 2 / $c['mcapUsd']) : null;
        if ($dr !== null && abs($dr - $c['depthRatio']) > 1e-9) {
            $bad[] = $c['symbol'] . ' depth ' . $c['depthRatio'] . ' vs ' . $dr;
        }
    }
    rep(!$bad ? 'PASS' : 'FAIL', 'pulse exit depth = liquidity / 2 / mcap', count($cards) . ' cards checked' . ($bad ? ': ' . implode('; ', $bad) : ''));
    rep(!$drift ? 'PASS' : 'WARN', 'pulse graduation vs CoinGecko now', count($cards) . ' cards, feed ' . $age . 's old' . ($drift ? ': ' . implode('; ', $drift) : ''));
    $m = ttd('/api/pulse/migrated');
    $raw = cg('/onchain/networks/solana/tokens/multi/' . implode(',', array_map(function ($c) { return $c['mint']; }, array_slice($m['cards'], 0, 8))));
    $not = array();
    foreach ($raw['data'] as $t) {
        if (empty($t['attributes']['launchpad_details']['completed'])) {
            $not[] = $t['attributes']['symbol'];
        }
    }
    rep(!$not ? 'PASS' : 'FAIL', 'pulse migrated are really completed', count($raw['data']) . ' checked' . ($not ? '; not completed: ' . implode(', ', $not) : ''));
    $n = ttd('/api/pulse/new');
    $ages = array_map(function ($c) { return time() - $c['created']; }, $n['cards']);
    rep($ages && max($ages) < 6 * 3600 ? 'PASS' : 'WARN', 'pulse new pairs are new', $ages ? sprintf('oldest %d min, newest %ds', max($ages) / 60, min($ages)) : 'no cards');
    $mk = ttd('/api/pulse/market');
    $g = cg('/global');
    $g = $g['data'];
    rep($mk['fearGreed']['value'] == $g['fear_and_greed_index']['value'] ? 'PASS' : 'WARN', 'fear and greed vs CoinGecko', json_encode($mk['fearGreed']['value']) . ' vs ' . json_encode($g['fear_and_greed_index']['value']));
    rep(close($mk['mcapChange24h'] * 100, $g['market_cap_change_percentage_24h_usd'], null, 0.5) ? 'PASS' : 'WARN', 'market cap change vs CoinGecko',
        sprintf('%.2f%% vs %.2f%%', $mk['mcapChange24h'] * 100, $g['market_cap_change_percentage_24h_usd']));
}

/* ---------- 8. radar against raw movers and platform mapping ---------- */
function c_radar()
{
    $d = ttd('/api/radar/movers?d=24h');
    $raw = cg('/coins/top_gainers_losers', array('vs_currency' => 'usd', 'duration' => '24h', 'top_coins' => 'all'));
    $map = array();
    foreach (array_merge($raw['top_gainers'], $raw['top_losers']) as $c) {
        $map[$c['id']] = $c;
    }
    $rows = array_merge($d['gainers'], $d['losers']);
    $bad = array();
    foreach (array_slice($rows, 0, 10) as $r) {
        if (isset($map[$r['id']]) && abs($map[$r['id']]['usd_24h_change'] / 100 - $r['change']) > 0.05) {
            $bad[] = $r['symbol'];
        }
    }
    rep(!$bad ? 'PASS' : 'WARN', 'movers change vs CoinGecko', '10 checked' . ($bad ? ': ' . implode(', ', $bad) : ''));
    $bad = array();
    foreach (array_slice($rows, 0, 4) as $r) {
        $coin = cg('/coins/' . $r['id'], array('localization' => 'false', 'tickers' => 'false', 'market_data' => 'false', 'community_data' => 'false', 'developer_data' => 'false'));
        $sm = isset($coin['platforms']['solana']) ? $coin['platforms']['solana'] : null;
        if ($sm !== $r['mint']) {
            $bad[] = $r['symbol'];
        }
    }
    rep(!$bad ? 'PASS' : 'FAIL', 'movers mint = CoinGecko Solana platform', '4 checked' . ($bad ? ': ' . implode(', ', $bad) : ''));
    $n = 0;
    $bad = array();
    foreach ($rows as $r) {
        if ($r['toll1k'] !== null && $r['change']) {
            $n++;
            if (abs(max(0, $r['toll1k']) / abs($r['change']) - $r['tollShare']) > 1e-9) {
                $bad[] = $r['symbol'];
            }
        }
    }
    rep(!$bad ? 'PASS' : 'FAIL', 'toll share = toll / |move|', $n . ' checked' . ($bad ? '; bad ' . implode(', ', $bad) : ''));
}

/* ---------- 9. token intel against raw CoinGecko ---------- */
function c_intel()
{
    $h = ttd('/api/token/' . JUP . '/holdertrend');
    $raw = cg('/onchain/networks/solana/tokens/' . JUP . '/holders_chart', array('days' => 30));
    $l = $raw['data']['attributes']['token_holders_list'];
    rep($h['last'] == $l[count($l) - 1][1] && $h['first'] == $l[0][1] ? 'PASS' : 'WARN', 'holder trend vs CoinGecko', 'Tolltale ' . $h['first'] . ' -> ' . $h['last'] . ', raw ' . $l[0][1] . ' -> ' . $l[count($l) - 1][1]);
    $s = ttd('/api/token/' . JUP . '/supply');
    $raw = cg('/coins/jupiter-exchange-solana/supply_breakdown');
    $raw = $raw['supply_data'];
    $over = $raw['outstanding_supply'] - $raw['circulating_supply'];
    $ok = close($s['circulating'], $raw['circulating_supply'], 1e-6) && close($s['outstanding'], $raw['outstanding_supply'], 1e-6) && close($s['issuedNotCirculating'], $over, 1e-6);
    rep($ok ? 'PASS' : 'FAIL', 'supply breakdown vs CoinGecko', sprintf('idle %.0f vs raw %.0f', $s['issuedNotCirculating'], $over));
    $f = ttd('/api/token/' . JUP . '/flow');
    $ok = true;
    $txt = array();
    foreach ($f['buckets'] as $b) {
        $ok = $ok && $b['buyUsd'] >= 0 && $b['sellUsd'] >= 0 && abs($b['netUsd'] - ($b['buyUsd'] - $b['sellUsd'])) < 1e-6;
        $txt[] = sprintf('%s: %db/%ds net %.0f', $b['label'], $b['buys'], $b['sells'], $b['netUsd']);
    }
    rep($ok ? 'PASS' : 'FAIL', 'trade tape arithmetic', implode(', ', $txt));
    $raw = cg('/onchain/networks/solana/tokens/' . JUP . '/trades', array('trading_period' => '1d', 'trade_volume_in_usd_greater_than' => 10000));
    $rb = 0;
    foreach ($raw['data'] as $t) {
        if ($t['attributes']['kind'] === 'buy' && empty($t['attributes']['is_anomalous'])) {
            $rb += (float) $t['attributes']['volume_in_usd'];
        }
    }
    $w = $f['buckets'][2];
    rep(close($w['buyUsd'], $rb, 0.15) ? 'PASS' : 'WARN', 'whale buys vs raw trades (2 min cache)', sprintf('Tolltale $%.0f, raw now $%.0f', $w['buyUsd'], $rb));
    $c = ttd('/api/treasury/companies');
    $raw = cg('/companies/public_treasury/solana');
    rep(close($c['totalSol'], $raw['total_holdings'], 1e-6) && count($c['companies']) == count($raw['companies']) ? 'PASS' : 'FAIL', 'SOL treasuries vs CoinGecko',
        sprintf('%.0f SOL, %d companies vs raw %.0f, %d', $c['totalSol'], count($c['companies']), $raw['total_holdings'], count($raw['companies'])));
    $n = ttd('/api/token/' . JUP . '/news');
    $raw = cg('/news', array('coin_id' => 'jupiter-exchange-solana', 'per_page' => 10));
    $titles = array();
    foreach ($raw as $x) {
        $titles[$x['title']] = 1;
    }
    $mine = array_values(array_filter($n['items'], function ($i) { return $i['kind'] !== 'Insight'; }));
    $ok = true;
    foreach (array_slice($mine, 0, 5) as $i) {
        $ok = $ok && isset($titles[$i['title']]);
    }
    rep($ok ? 'PASS' : 'WARN', 'news titles are real CoinGecko news', count($mine) . ' news items' . ($mine ? ', first: ' . substr($mine[0]['title'], 0, 60) : ''));
}

/* ---------- 10. lab tools recomputed from raw candles ---------- */
function c_lab()
{
    $co = ttd('/api/cohort?dex=pumpswap&days=7&entry=1&hold=24&minVol=10000&fee=0.25&slip=1');
    $p = $co['params'];
    $t = first($co['trades'], function ($x) { return !$x['dead']; });
    if ($t) {
        $net = (1 + $t['gross']) * pow(1 - $p['fee'] - $p['slip'], 2) - 1;
        rep(close($t['net'], $net, null, 1e-9) ? 'PASS' : 'FAIL', 'cohort net = (1+gross)(1-fee-slip)^2-1', sprintf('%s: gross %s, net %s vs %s', $t['name'], pct($t['gross']), pct($t['net']), pct($net)));
        $raw = cg('/onchain/networks/solana/pools/' . $t['pool'] . '/ohlcv/hour', array('aggregate' => 1, 'limit' => 200, 'before_timestamp' => $t['created'] + 200 * 3600, 'currency' => 'usd'));
        $cs = $raw['data']['attributes']['ohlcv_list'];
        $n = 0;
        foreach ($cs as $k) {
            if ($k[0] >= $t['created'] + $p['entryH'] * 3600 - 3600 && $k[5] > 0) {
                $n++;
            }
        }
        rep($n ? 'PASS' : 'WARN', 'cohort pool has real candles', count($cs) . ' hourly candles for ' . $t['name'] . ', ' . $n . ' with trades after entry');
    } else {
        rep('WARN', 'cohort trades', 'no live trade in this cohort');
    }
    $nets = array_map(function ($x) { return $x['net']; }, $co['trades']);
    rep(close($co['median'], median($nets), null, 1e-9) ? 'PASS' : 'FAIL', 'cohort median', pct($co['median']) . ' vs ' . pct(median($nets)));
    $lp = ttd('/api/lp/' . SOL . '?quote=USDC&usd=10000');
    $o = first($lp['pools'], function ($x) { return $x['feeSource'] === 'Orca API'; });
    $pool = getj('https://api.orca.so/v2/solana/pools/' . $o['address']);
    $pd = isset($pool['data']) ? $pool['data'] : $pool;
    $fr = isset($pd['feeRate']) ? $pd['feeRate'] / 1e6 : null;
    rep($fr !== null && close($o['feeTier'], $o['feeTier'] > 0.01 ? $fr * 100 : $fr, 1e-6) ? 'PASS' : 'WARN', 'LP Orca fee tier vs Orca API', 'Tolltale ' . $o['feeTier'] . ', Orca feeRate ' . json_encode(isset($pd['feeRate']) ? $pd['feeRate'] : null));
    $il = 1 - 2 * sqrt(1 + $o['pairMove']) / (2 + $o['pairMove']);
    rep(close($o['ilPct'], $il, null, 1e-9) ? 'PASS' : 'FAIL', 'LP impermanent loss formula', sprintf('%s vs %s (pair moved %s)', pct($o['ilPct'], 3), pct($il, 3), pct($o['pairMove'], 1)));
    $fees = $o['volumeUsd'] * ($o['feeTier'] < 0.01 ? $o['feeTier'] : $o['feeTier'] / 100) * (1 - $o['protocolCut']) * $o['share'];
    rep(close($o['feesUsd'], $fees, 1e-6) ? 'PASS' : 'FAIL', 'LP fees = vol x fee x (1-cut) x share', sprintf('%.2f vs %.2f', $o['feesUsd'], $fees));
    $cx = ttd('/api/token/' . JUP . '/cex');
    $raw = cg('/coins/jupiter-exchange-solana/tickers', array('depth' => 'true', 'order' => 'volume_desc', 'page' => 1));
    $v = $cx['venues'][0];
    $r = first($raw['tickers'], function ($x) use ($v) { return $x['market']['name'] === $v['market'] && $x['base'] . '/' . $x['target'] === $v['pair']; });
    rep($r && close($v['down2'], $r['cost_to_move_down_usd'], 0.05) ? 'PASS' : 'WARN', 'CEX depth vs CoinGecko tickers', sprintf('%s -2%%: %.0f vs raw %s', $v['market'], $v['down2'], $r ? round($r['cost_to_move_down_usd']) : 'n/a'));
    $sl = ttd('/api/token/' . JUP . '/slippage');
    rep(close($sl['move30s'], 2.58 * $sl['sigma1m'] * sqrt(0.5), 1e-9) ? 'PASS' : 'FAIL', 'slippage advisor formula', sprintf('sigma %s/min, move30s %s', pct($sl['sigma1m'], 3), pct($sl['move30s'], 3)));
}

/* ---------- 11. wallet against the chain ---------- */
function c_wallet()
{
    $h = ttd('/api/wallet/' . WAL . '/holdings');
    $tot = 0;
    foreach ($h['holdings'] as $x) {
        $tot += $x['valueUsd'] ?: 0;
    }
    rep(close($tot, $h['totalUsd'], 0.001, 0.01) ? 'PASS' : 'FAIL', 'wallet total = sum of holdings', sprintf('%.2f vs %.2f', $h['totalUsd'], $tot));
    $sol = first($h['holdings'], function ($x) { return $x['mint'] === SOL; });
    if ($sol) {
        $bal = rpc('getBalance', array(WAL));
        $bal = $bal['value'] / 1e9;
        rep(close($sol['balance'], $bal, 0.02, 0.01) ? 'PASS' : 'WARN', 'wallet SOL balance vs chain', sprintf('Tolltale %.4f, chain %.4f (cache may lag)', $sol['balance'], $bal));
    }
    $a = ttd('/api/wallet/' . WAL . '/audit?days=30&page=1');
    $tx = first($a['txs'], function ($x) { return !empty($x['measured']); });
    if (!$tx) {
        rep('WARN', 'audited fill is a real transaction', 'no measured swap in the last 30 days');
        return;
    }
    $st = rpc('getSignatureStatuses', array(array($tx['sig']), array('searchTransactionHistory' => true)));
    $st = $st['value'][0];
    rep($st && $st['err'] === null ? 'PASS' : 'FAIL', 'audited fill is a real transaction', substr($tx['sig'], 0, 16) . '... slot ' . ($st ? $st['slot'] : 'n/a') . ' status ' . ($st ? $st['confirmationStatus'] : 'n/a'));
}

/* ---------- 12. swap quote, build, Blinks, recurring orders ---------- */
function c_swap()
{
    global $BASE;
    $q = ttd('/api/swap/quote?side=buy&mint=' . JUP . '&pay=' . SOL . '&amount=0.5&slippageBps=100');
    $raw = jup(SOL, JUP, 0.5 * 1e9);
    $a = (float) $q['quote']['outAmount'];
    $b = (float) $raw['outAmount'];
    rep(close($a, $b, 0.01) ? 'PASS' : 'WARN', 'swap quote out vs Jupiter now', sprintf('Tolltale %.2f JUP, fresh %.2f JUP', $a / 1e6, $b / 1e6));
    $mn = (float) $q['quote']['otherAmountThreshold'];
    rep(close($mn, $a * 0.99, 0.002) ? 'PASS' : 'FAIL', 'minimum received = out x (1 - 1%)', sprintf('%.2f vs %.2f', $mn / 1e6, $a * 0.99 / 1e6));
    list($st, $bld) = tt('/api/swap/build', array('quote' => $q['quote'], 'user' => RICH));
    $tx = isset($bld['transaction']) ? $bld['transaction'] : null;
    if ($st === 200 && $tx) {
        $sim = rpc('simulateTransaction', array($tx, array('encoding' => 'base64', 'sigVerify' => false, 'replaceRecentBlockhash' => true)));
        $logs = isset($sim['value']['logs']) ? $sim['value']['logs'] : array();
        $jl = false;
        foreach ($logs as $l) {
            $jl = $jl || strpos($l, 'JUP6LkbZbjS1jKKwapdHNy74zcZ3tLUZoi5QNyVTaV4') !== false;
        }
        rep($jl ? 'PASS' : 'FAIL', 'swap build returns a real transaction', strlen(base64_decode($tx)) . ' byte transaction; simulated on mainnet: err=' . json_encode($sim['value']['err']) . ', Jupiter program invoked=' . json_encode($jl));
    } else {
        rep('FAIL', 'swap build returns a real transaction', 'status ' . $st . ' ' . substr(json_encode($bld), 0, 160));
    }
    $ag = ttd('/api/actions/toll/' . JUP);
    $acts = isset($ag['links']['actions']) ? $ag['links']['actions'] : array();
    rep(isset($ag['type']) && $ag['type'] === 'action' && $acts ? 'PASS' : 'FAIL', 'Blink GET is a valid action', substr(isset($ag['title']) ? $ag['title'] : '', 0, 60) . ', ' . count($acts) . ' buttons');
    if ($acts) {
        $u = parse_url($acts[0]['href']);
        list($st, $ap) = tt($u['path'] . (isset($u['query']) ? '?' . $u['query'] : ''), array('account' => WAL));
        rep($st === 200 && !empty($ap['transaction']) ? 'PASS' : 'FAIL', 'Blink POST returns a transaction', 'status ' . $st . ', message: ' . substr(isset($ap['message']) ? $ap['message'] : json_encode($ap), 0, 100));
    }
    list($st, $po) = tt('/api/plan/order', array('mint' => JUP, 'side' => 'sell', 'usd' => 200, 'orders' => 2, 'intervalSec' => 3600, 'user' => WAL));
    rep($st === 200 && (!empty($po['transaction']) || !empty($po['tx'])) ? 'PASS' : 'WARN', 'recurring order build (Jupiter)', 'status ' . $st);
}

/* ---------- 13. MCP: every tool answers ---------- */
function c_mcp()
{
    $lst = ttd('/mcp', array('jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'));
    $args = array('search_tokens' => array('query' => 'bonk'), 'toll_check' => array('token' => 'JUP'), 'token_risk' => array('token' => 'BONK'),
        'plan_unwind' => array('token' => 'JUP', 'usd' => 50000), 'quote_swap' => array('token' => 'JUP', 'side' => 'buy', 'amount' => 0.2),
        'wallet_exit_value' => array('wallet' => WAL, 'address' => WAL), 'wallet_audit' => array('wallet' => WAL, 'address' => WAL),
        'funding_rates' => array('symbol' => 'SOL'), 'stock_tokens' => array('ticker' => 'NVDA'), 'lp_pair_planner' => array('token' => 'SOL', 'quote' => 'USDC'),
        'screen_tokens' => array('max_toll_pct' => 1), 'pulse_feed' => array('column' => 'new'), 'market_radar' => array('view' => 'sectors'),
        'token_intel' => array('token' => 'JUP', 'part' => 'holders'), 'portfolio_risk' => array('positions' => array(array('token' => 'JUP', 'usd' => 5000), array('token' => 'BONK', 'usd' => 3000))),
        'impact_recovery' => array('token' => 'JUP'), 'exit_ladder' => array('token' => 'JUP', 'tokens' => 20000), 'lp_positions' => array('wallet' => RICH),
        'stop_loss_check' => array('token' => 'JUP', 'stop_pct' => 10, 'usd' => 2000), 'plain_answer' => array('token' => 'SOL', 'usd' => 1000),
        'token_scan' => array('token' => 'BONK'));
    $bad = array();
    $names = array();
    foreach ($lst['result']['tools'] as $i => $t) {
        $names[] = $t['name'];
        $r = ttd('/mcp', array('jsonrpc' => '2.0', 'id' => $i + 2, 'method' => 'tools/call', 'params' => array('name' => $t['name'], 'arguments' => isset($args[$t['name']]) ? $args[$t['name']] : new stdClass())));
        if (empty($r['result']) || !empty($r['result']['isError'])) {
            $bad[] = $t['name'] . ': ' . substr(json_encode($r), 0, 100);
        }
    }
    rep(!$bad ? 'PASS' : 'FAIL', 'MCP: every tool answers', count($names) . ' tools' . ($bad ? '; ' . implode(' | ', $bad) : ''));
}

/* ---------- 14. search ranks the real token first ---------- */
function c_search()
{
    foreach (array('jup' => JUP, 'bonk' => BONK, 'sol' => SOL) as $q => $want) {
        $d = ttd('/api/search?q=' . $q);
        $f = isset($d['results'][0]['mint']) ? $d['results'][0]['mint'] : null;
        rep($f === $want ? 'PASS' : 'WARN', 'search "' . $q . '" ranks the real token first', 'first ' . $f);
    }
}

/* ---------- 15. weekend gaps recomputed from Yahoo and CoinGecko RWA charts ---------- */
function c_weekend()
{
    $d = ttd('/api/stocks/gaps');
    $row = first($d['rows'], function ($r) { return $r['ticker'] === 'NVDA'; });
    $y = getj('https://query1.finance.yahoo.com/v8/finance/chart/NVDA?interval=1d&range=6mo');
    $y = $y['chart']['result'][0];
    $q = $y['indicators']['quote'][0];
    $bars = array();
    foreach ($y['timestamp'] as $i => $t) {
        if ($q['open'][$i] && $q['close'][$i]) {
            $bars[] = array($t, $q['open'][$i], $q['close'][$i]);
        }
    }
    $ch = cg('/rwas/nvidia/market_chart', array('vs_currency' => 'usd', 'days' => 90));
    $hp = array();
    foreach ($ch['tokenized_prices'] as $p) {
        if ($p[1] > 0) {
            $hp[] = array((int) ($p[0] / 1000), $p[1]);
        }
    }
    usort($hp, function ($a, $b) { return $a[0] - $b[0]; });
    $at = function ($t) use ($hp) {
        $best = null;
        foreach ($hp as $x) {
            if ($x[0] > $t) {
                break;
            }
            $best = $x;
        }
        return $best && $t - $best[0] <= 3 * 3600 ? $best[1] : null;
    };
    $mine = array();
    for ($i = 0; $i < count($bars) - 1; $i++) {
        if ($bars[$i + 1][0] - $bars[$i][0] < 2.5 * 86400) {
            continue;
        }
        $a0 = $at($bars[$i][0] + 6.5 * 3600);
        $a1 = $at($bars[$i + 1][0] - 1800);
        if ($a0 && $a1) {
            $mine[] = array($a1 / $a0 - 1, $bars[$i + 1][1] / $bars[$i][2] - 1);
        }
    }
    $last = end($mine);
    $tl = end($row['history']);
    $ok = $last && abs($last[0] - $tl['implied']) < 1e-6 && abs($last[1] - $tl['actual']) < 1e-6 && count($mine) == $row['weekends'];
    rep($ok ? 'PASS' : 'FAIL', 'weekend gap NVDA recomputed', sprintf('%d weekends (Tolltale %d); last: token %+.2f%% vs listed %+.2f%% (Tolltale %+.2f%% / %+.2f%%)',
        count($mine), $row['weekends'], $last[0] * 100, $last[1] * 100, $tl['implied'] * 100, $tl['actual'] * 100));
}

/* ---------- 16. portfolio risk recomputed from raw daily candles ---------- */
function c_risk()
{
    $pos = array(array('mint' => SOL, 'usd' => 20000), array('mint' => JUP, 'usd' => 15000), array('mint' => BONK, 'usd' => 8000));
    list($st, $d) = tt('/api/risk', array('positions' => $pos));
    if ($st !== 200 || empty($d['found'])) {
        rep('FAIL', 'portfolio risk answers', 'status ' . $st);
        return;
    }
    rep(!$d['skipped'] ? 'PASS' : 'FAIL', 'portfolio risk covers every position', count($d['positions']) . ' positions, ' . $d['days'] . ' shared days');
    $ser = array();
    foreach ($pos as $p) {
        $ov = ttd('/api/token/' . $p['mint']);
        $c = cg('/onchain/networks/solana/pools/' . $ov['topPool'] . '/ohlcv/day', array('aggregate' => 1, 'limit' => 91, 'currency' => 'usd', 'token' => $p['mint']));
        foreach ($c['data']['attributes']['ohlcv_list'] as $k) {
            if ($k[4] > 0) {
                $ser[$p['mint']][(int) $k[0]] = $k[4];
            }
        }
    }
    $days = null;
    foreach ($ser as $s) {
        $days = $days === null ? array_keys($s) : array_values(array_intersect($days, array_keys($s)));
    }
    sort($days);
    $ms = array_map(function ($p) { return $p['mint']; }, $pos);
    $ret = array();
    foreach ($ms as $m) {
        for ($i = 1; $i < count($days); $i++) {
            $ret[$m][] = log($ser[$m][$days[$i]] / $ser[$m][$days[$i - 1]]);
        }
    }
    $T = count($days) - 1;
    $mean = array();
    foreach ($ms as $m) {
        $mean[$m] = array_sum($ret[$m]) / $T;
    }
    $V = 0;
    foreach ($pos as $p) {
        $V += $p['usd'];
    }
    $var = 0;
    foreach ($pos as $a) {
        foreach ($pos as $b) {
            $cov = 0;
            for ($t = 0; $t < $T; $t++) {
                $cov += ($ret[$a['mint']][$t] - $mean[$a['mint']]) * ($ret[$b['mint']][$t] - $mean[$b['mint']]);
            }
            $var += $a['usd'] / $V * $b['usd'] / $V * $cov / ($T - 1);
        }
    }
    $v99 = 2.326 * sqrt($var) * $V;
    rep(abs($v99 / $d['var99'] - 1) < 0.02 ? 'PASS' : 'WARN', 'VaR 99% recomputed from raw candles', sprintf('Tolltale $%.0f, recomputed $%.0f over %d returns', $d['var99'], $v99, $T));
    $worst = INF;
    for ($t = 0; $t < $T; $t++) {
        $pl = 0;
        foreach ($pos as $p) {
            $pl += $p['usd'] * (exp($ret[$p['mint']][$t]) - 1);
        }
        $worst = min($worst, $pl);
    }
    rep(abs(-$worst - $d['worstDay']) / max(1, $d['worstDay']) < 0.02 ? 'PASS' : 'WARN', 'worst day recomputed', sprintf('Tolltale $%.0f, recomputed $%.0f', $d['worstDay'], -$worst));
    $j = first($d['positions'], function ($x) { return $x['mint'] === JUP; });
    $ov = ttd('/api/token/' . JUP);
    $px = $ov['token']['priceUsd'];
    $q1 = jup(JUP, USDC, 100 / $px * 1e6);
    $q2 = jup(JUP, USDC, 15000 / $px * 1e6);
    $cost = 1 - ($q2['outAmount'] / $q2['inAmount']) / ($q1['outAmount'] / $q1['inAmount']);
    rep(abs($cost - $j['exitCost']) < 0.003 ? 'PASS' : 'WARN', 'JUP $15k exit cost vs Jupiter now', 'Tolltale ' . pct($j['exitCost'], 3) . ', fresh ' . pct($cost, 3));
    rep(abs($d['lvar99'] - ($d['var99'] + $d['exitCostUsd'])) < 0.01 ? 'PASS' : 'FAIL', 'LVaR = VaR99 + exit cost', sprintf('%.2f = %.2f + %.2f', $d['lvar99'], $d['var99'], $d['exitCostUsd']));
}

/* ---------- 17. impact recovery from raw minute candles ---------- */
function c_recovery()
{
    $d = ttd('/api/token/' . JUP . '/recovery');
    if (empty($d['found'])) {
        rep('WARN', 'impact recovery', isset($d['why']) ? $d['why'] : 'not found');
        return;
    }
    $t = first($d['trades'], function ($x) { return $x['move'] !== null; });
    $flow = ttd('/api/token/' . JUP . '/flow');
    $src = first($flow['top'], function ($x) use ($t) { return $x['ts'] == $t['ts']; });
    if (!$src) {
        rep('WARN', 'recovery: trade-minute move recomputed', 'the trade has left the 24h tape');
        return;
    }
    $c = cg('/onchain/networks/solana/pools/' . $src['pool'] . '/ohlcv/minute', array('aggregate' => 1, 'limit' => 60, 'before_timestamp' => min(time(), $t['ts'] + 46 * 60),
        'currency' => 'usd', 'token' => JUP, 'include_empty_intervals' => 'true'));
    $px = array();
    foreach ($c['data']['attributes']['ohlcv_list'] as $k) {
        if ($k[4] > 0) {
            $px[(int) $k[0]] = $k[4];
        }
    }
    ksort($px);
    $tm = intdiv($t['ts'], 60) * 60;
    $p0 = null;
    foreach ($px as $k => $v) {
        if ($k < $tm) {
            $p0 = $v;
        }
    }
    $move = isset($px[$tm]) && $p0 ? $px[$tm] / $p0 - 1 : null;
    rep($move !== null && abs($move - $t['move']) < 1e-9 ? 'PASS' : 'FAIL', 'recovery: trade-minute move recomputed', sprintf('%s $%.0f: %s vs Tolltale %s', $t['kind'], $t['usd'], pct($move, 3), pct($t['move'], 3)));
}

/* ---------- 18. stablecoin depeg from the raw price chart ---------- */
function c_depeg()
{
    $d = ttd('/api/stables/depeg');
    $r = first($d['rows'], function ($x) { return $x['symbol'] === 'FDUSD'; });
    $p = cg('/coins/first-digital-usd/market_chart', array('vs_currency' => 'usd', 'days' => 90));
    $mn = INF;
    $b = 0;
    foreach ($p['prices'] as $x) {
        $mn = min($mn, $x[1]);
        $b += $x[1] < 0.995 ? 1 : 0;
    }
    rep(abs($mn - $r['min']) < 1e-9 && abs($b - $r['hoursBelow995']) <= 2 ? 'PASS' : 'WARN', 'FDUSD depeg vs CoinGecko chart', sprintf('low %.4f vs %.4f; hours < $0.995: %d vs %d', $r['min'], $mn, $r['hoursBelow995'], $b));
}

/* ---------- 19. DEX against exchange prices ---------- */
function c_pricegap()
{
    $d = ttd('/api/token/' . JUP . '/cex');
    $w = 0;
    $s = 0;
    foreach ($d['venues'] as $x) {
        if ($x['priceUsd']) {
            $w += min($x['up2'], $x['down2']);
            $s += $x['priceUsd'] * min($x['up2'], $x['down2']);
        }
    }
    $ok = abs($s / $w - $d['cexPrice']) < 1e-9 && abs($d['dexMid'] / $d['cexPrice'] - 1 - $d['priceGap']) < 1e-9;
    rep($ok ? 'PASS' : 'FAIL', 'DEX vs CEX price gap arithmetic', sprintf('Solana %.5f vs exchanges %.5f: %+.2f%%', $d['dexMid'], $d['cexPrice'], $d['priceGap'] * 100));
    $p = $d['pools'];
    rep($p && abs($p['dearest']['priceUsd'] / $p['cheapest']['priceUsd'] - 1 - $p['spread']) < 1e-9 ? 'PASS' : 'FAIL', 'pool dispersion arithmetic', $p ? $p['count'] . ' pools, spread ' . pct($p['spread']) : 'none');
}

/* ---------- 20. limit ladder, simulation and limit orders ---------- */
function c_orders()
{
    $d = ttd('/api/token/' . JUP . '/ladder?tokens=40000&n=4&from=0.05&to=0.2');
    $ok = true;
    $sum = 0;
    foreach ($d['rungs'] as $r) {
        $ok = $ok && abs($r['price'] - $d['mid'] * (1 + $r['above'])) < 1e-12;
        $sum += $r['tokens'];
    }
    rep($ok && abs($sum - 40000) < 1e-6 ? 'PASS' : 'FAIL', 'ladder rung prices and sizes', count($d['rungs']) . ' rungs, ' . $sum . ' tokens');
    foreach (array(array(RICH, 0.02, true), array(fresh_wallet(), 0.5, false)) as $c) {
        $q = ttd('/api/swap/quote?side=buy&mint=' . JUP . '&pay=' . SOL . '&amount=' . $c[1] . '&slippageBps=100');
        $b = ttd('/api/swap/build', array('quote' => $q['quote'], 'user' => $c[0]));
        $s = ttd('/api/swap/simulate', array('transaction' => $b['transaction']));
        rep(!empty($s['ok']) === $c[2] ? 'PASS' : 'FAIL', 'simulate: ' . ($c[2] ? 'funded' : 'empty') . ' wallet', 'ok=' . json_encode(!empty($s['ok'])) . (empty($s['ok']) ? ', reason: ' . (isset($s['explain']) ? $s['explain'] : '') : ''));
    }
    $o = ttd('/api/orders/limit', array('mint' => JUP, 'tokens' => 30, 'price' => 0.3, 'user' => RICH));
    if (empty($o['transaction'])) {
        // A rate limit says nothing about the numbers: run the check again a minute later.
        $limited = stripos(json_encode($o), '429') !== false || stripos(json_encode($o), 'rate') !== false;
        rep($limited ? 'WARN' : 'FAIL', 'limit order build (Jupiter Trigger)', ($limited ? 'Jupiter rate limited this run; run "php bin/verify.php orders" again: ' : '') . substr(json_encode($o), 0, 140));
    } else {
        $s = ttd('/api/swap/simulate', array('transaction' => $o['transaction']));
        rep(!empty($s['ok']) ? 'PASS' : 'WARN', 'limit order tx simulates on mainnet', 'ok=' . json_encode(!empty($s['ok'])));
    }
    list($st) = tt('/api/orders/limit', array('mint' => JUP, 'tokens' => 1, 'price' => 0.2, 'user' => RICH));
    rep($st === 422 ? 'PASS' : 'FAIL', 'limit order under $5 refused', 'status ' . $st);
}

/* ---------- 21. exit PnL against raw CoinGecko wallet PnL ---------- */
function c_exitpnl()
{
    $d = ttd('/api/wallet/' . RICH . '/exitpnl');
    if (empty($d['found']) || !$d['rows']) {
        rep('WARN', 'exit PnL rows', 'no held tokens with PnL');
        return;
    }
    $ok = true;
    foreach ($d['rows'] as $r) {
        $ok = $ok && ($r['afterExit'] === null || abs($r['afterExit'] - ($r['unrealized'] - $r['exitToll'])) < 1e-6);
    }
    $raw = cg('/onchain/wallets/' . RICH . '/pnl', array('networks' => 'solana', 'per_page' => 100));
    $real = (float) $raw['data']['attributes']['total_realized_pnl_usd'];
    rep($ok && abs($real - $d['realized']) < 1 ? 'PASS' : 'FAIL', 'exit PnL = paper PnL - exit toll', sprintf('%d held tokens; paper %.2f, toll %.2f, after exit %.2f', count($d['rows']), $d['heldUnrealized'], $d['exitToll'], $d['heldAfterExit']));
}

/* ---------- 22. live tape streams real trades ---------- */
function c_live()
{
    global $BASE;
    $out = '';
    $ch = curl_init($BASE . '/api/live/Czfq3xZZDmsdGdUyrNLtRhGc47cXcZtLG4crryfu44zE');
    curl_setopt_array($ch, array(CURLOPT_TIMEOUT => 20, CURLOPT_WRITEFUNCTION => function ($c, $chunk) use (&$out) { $out .= $chunk; return strlen($chunk); }));
    curl_exec($ch);
    curl_close($ch);
    $trades = array();
    foreach (explode("\n", $out) as $l) {
        if (strpos($l, 'data: ') === 0 && strpos($l, '"side"') !== false) {
            $trades[] = json_decode(substr($l, 6), true);
        }
    }
    $live = strpos($out, '"state":"live"') !== false;
    if (!$trades) {
        rep($live ? 'WARN' : 'FAIL', 'live tape streams real SOL/USDC trades', $live ? 'connected, no trade in 20s' : 'no live state (a proxy may hold streams back; the page falls back to polling)');
        return;
    }
    $q = jup(SOL, USDC, 1e9);
    $live = $q['outAmount'] / 1e6;
    $med = median(array_map(function ($t) { return $t['price']; }, $trades));
    $gap = abs($med / $live - 1);
    rep($gap < 0.01 ? 'PASS' : 'WARN', 'live tape streams real SOL/USDC trades', sprintf('%d trades in 20s, median price %.3f against a 1 SOL Jupiter quote of %.3f', count($trades), $med, $live));
}

/* ---------- 23. LP positions recomputed from the raw accounts ---------- */
function u128($d, $o)
{
    $v = 0.0;
    for ($i = 15; $i >= 0; $i--) {
        $v = $v * 256 + ord($d[$o + $i]);
    }
    return $v;
}
function i32($d, $o)
{
    $v = unpack('V', substr($d, $o, 4));
    $v = $v[1];
    return $v >= 0x80000000 ? $v - 0x100000000 : $v;
}
function c_lp()
{
    // Every open position (up to five per wallet) of two sample wallets, so all three readers are recomputed:
    // Orca and Raydium in the first, Meteora DLMM (and Orca) in the second.
    foreach (array(LPW, LPW2) as $w) {
        $d = ttd('/api/wallet/' . $w . '/lp');
        $open = array_values(array_filter(isset($d['positions']) ? $d['positions'] : array(), function ($x) { return $x['liquidity'] > 0; }));
        if (!$open) {
            rep('WARN', 'LP positions', 'no open position in sample wallet ' . substr($w, 0, 8) . '... any more');
            continue;
        }
        $dlmm = array_values(array_filter($open, function ($x) { return $x['dex'] === 'Meteora'; }));
        $other = array_values(array_filter($open, function ($x) { return $x['dex'] !== 'Meteora'; }));
        foreach (array_merge(array_slice($dlmm, 0, 3), array_slice($other, 0, 5 - min(3, count($dlmm)))) as $p) {
            $p['dex'] === 'Meteora' ? dlmm_check($w, $p, isset($d['updated']) ? $d['updated'] : time()) : lp_check($w, $p);
        }
    }
}

/**
 * A Meteora DLMM position recomputed from raw accounts, with no Tolltale code: the position account (owner, range,
 * a liquidity share per bin), the pool (active bin, bin step, mints) and the bin arrays, found by asking the DLMM
 * program for the arrays of this pool with each needed index (no address derivation). Two checks that only pass when
 * every field is read at the right place: the price stored in each bin equals (1 + bin step / 10,000) ^ bin id in
 * Q64.64, and each bin holds at least what its liquidity supply says (price x X + Y); swaps that crossed a bin can
 * leave more in it, which belongs to its depositors pro rata, so more is allowed and reported.
 */
function dlmm_check($w, $p, $updated)
{
    $prog = 'LBUZKhRxPF3XUpBCjp4YzTKgLccjZhTSDM9YuVaPwxo';
    $u64 = function ($d, $o) { $v = 0.0; for ($i = 7; $i >= 0; $i--) { $v = $v * 256 + ord($d[$o + $i]); } return $v; };
    $acc = rpc('getMultipleAccounts', array(array($p['address'], $p['pool']), array('encoding' => 'base64')));
    $pd = base64_decode($acc['value'][0]['data'][0]);
    $ld = base64_decode($acc['value'][1]['data'][0]);
    $b58 = function ($bin) {
        $al = '123456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';
        $n = gmp_init(bin2hex($bin), 16);
        $s = '';
        while (gmp_cmp($n, 0) > 0) {
            list($n, $r) = gmp_div_qr($n, 58);
            $s = $al[gmp_intval($r)] . $s;
        }
        for ($i = 0; $i < strlen($bin) && $bin[$i] === "\0"; $i++) {
            $s = '1' . $s;
        }
        return $s;
    };
    $owner = $b58(substr($pd, 40, 32));
    rep($owner === $w ? 'PASS' : 'FAIL', 'Meteora position belongs to the wallet', 'owner field ' . substr($owner, 0, 8) . '... of ' . substr($p['address'], 0, 8) . '...');
    $lo = i32($pd, 7912);
    $hi = i32($pd, 7916);
    $active = i32($ld, 76);
    $step = unpack('v', substr($ld, 80, 2))[1];
    $dec = array();
    foreach (array(substr($ld, 88, 32), substr($ld, 120, 32)) as $m) {
        $i = rpc('getAccountInfo', array($b58($m), array('encoding' => 'jsonParsed')));
        $dec[] = $i['value']['data']['parsed']['info']['decimals'];
    }
    $bins = array();
    $idx = array();
    for ($b = $lo; $b <= $hi; $b++) {
        $idx[(int) floor($b / 70)] = true;
    }
    foreach (array_keys($idx) as $k) {
        $r = rpc('getProgramAccounts', array($prog, array('encoding' => 'base64', 'filters' => array(array('dataSize' => 10136),
            array('memcmp' => array('offset' => 24, 'bytes' => $p['pool'])), array('memcmp' => array('offset' => 8, 'bytes' => $b58(pack('P', $k))))))));
        foreach ((array) $r as $a) {
            $bd = base64_decode($a['account']['data'][0]);
            for ($j = 0; $j < 70; $j++) {
                $o = 56 + $j * 144;
                $bins[$k * 70 + $j] = array('x' => $u64($bd, $o), 'y' => $u64($bd, $o + 8), 'price' => u128($bd, $o + 16), 'supply' => u128($bd, $o + 32));
            }
        }
    }
    $x = 0.0;
    $y = 0.0;
    $held = 0;
    $broken = 0;
    $rmin = INF;
    $rmax = 0.0;
    for ($b = $lo; $b <= $hi; $b++) {
        $i = $b - $lo;
        $share = u128($pd, $i < 70 ? 72 + $i * 16 : 8120 + ($i - 70) * 112);
        if ($share <= 0 || empty($bins[$b]) || $bins[$b]['supply'] <= 0) {
            continue;
        }
        $bin = $bins[$b];
        $held++;
        $ratio = ($bin['price'] * $bin['x'] + $bin['y'] * pow(2, 64)) / $bin['supply'];
        $rmin = min($rmin, $ratio);
        $rmax = max($rmax, $ratio);
        $want = pow(1 + $step / 10000, $b) * pow(2, 64);
        if ($ratio < 0.999 || abs($bin['price'] - $want) > 1e-9 * $want) {
            $broken++;
        }
        $x += $bin['x'] * $share / $bin['supply'];
        $y += $bin['y'] * $share / $bin['supply'];
    }
    $x /= pow(10, $dec[0]);
    $y /= pow(10, $dec[1]);
    rep($held > 0 && $broken === 0 ? 'PASS' : 'FAIL', 'Meteora bins read at the right place', sprintf('%d bins of the position: each stored price equals the one from its bin id, each holds %.4f to %.4f times its liquidity supply (price x X + Y); %d bins fail', $held, $rmin, $rmax, $broken));
    $price = pow(1 + $step / 10000, $active) * pow(10, $dec[0] - $dec[1]);
    $mine = $x * $price + $y;
    $theirs = $p['amountA'] * $price + $p['amountB'];
    $dev = $mine > 0 ? abs($mine - $theirs) / $mine : ($theirs > 0 ? 1 : 0);
    $age = time() - (int) $updated;
    $level = $dev <= 0.005 ? 'PASS' : ($dev <= 0.15 ? 'WARN' : 'FAIL');
    rep($level, 'Meteora position amounts from raw accounts', sprintf('%s: %.6g %s + %.6g %s vs recomputed %.6g + %.6g (%.2f%% apart in value; Tolltale read it %ds ago; bins %d..%d, active %d)',
        $p['pair'], $p['amountA'], $p['symA'], $p['amountB'], $p['symB'], $x, $y, $dev * 100, $age, $lo, $hi, $active));
    $in = $active >= $lo && $active <= $hi;
    rep($in === $p['inRange'] ? 'PASS' : 'WARN', 'Meteora in-range flag vs the pool\'s active bin', 'active bin ' . $active . ', range ' . $lo . '..' . $hi . ', Tolltale in range=' . json_encode($p['inRange']));
}
function lp_check($w, $p)
{
    $acc = rpc('getMultipleAccounts', array(array($p['address'], $p['pool']), array('encoding' => 'base64')));
    $pos = $acc['value'][0];
    $pool = $acc['value'][1];
    $pd = base64_decode($pos['data'][0]);
    $ld = base64_decode($pool['data'][0]);
    $orca = $pos['owner'] === 'whirLbMiicVdio4qvUfM5KAg6Ct8VwpYzGff3uctyCc';
    $L = $orca ? u128($pd, 72) : u128($pd, 81);
    $lo = $orca ? i32($pd, 88) : i32($pd, 73);
    $hi = $orca ? i32($pd, 92) : i32($pd, 77);
    $spNow = ($orca ? u128($ld, 65) : u128($ld, 253)) / pow(2, 64);
    $sa = pow(1.0001, $lo / 2);
    $sb = pow(1.0001, $hi / 2);
    $dec = array();
    foreach (array($p['mintA'], $p['mintB']) as $m) {
        $i = rpc('getAccountInfo', array($m, array('encoding' => 'jsonParsed')));
        $dec[] = $i['value']['data']['parsed']['info']['decimals'];
    }
    // Tolltale caches positions for two minutes, so recompute at the price it used (it returns it), and report the
    // pool's price now beside it: the liquidity, range and math are checked exactly, the drift is shown, not failed.
    $sp = !empty($p['price']) ? sqrt($p['price'] * pow(10, $dec[1] - $dec[0])) : $spNow;
    if ($sp <= $sa) {
        $a = $L * ($sb - $sa) / ($sa * $sb);
        $b = 0;
    } elseif ($sp >= $sb) {
        $a = 0;
        $b = $L * ($sb - $sa);
    } else {
        $a = $L * ($sb - $sp) / ($sp * $sb);
        $b = $L * ($sp - $sa);
    }
    $a /= pow(10, $dec[0]);
    $b /= pow(10, $dec[1]);
    $priceNow = $spNow * $spNow * pow(10, $dec[0] - $dec[1]);
    $ok = close($p['amountA'], $a, 0.002, 1e-6) && close($p['amountB'], $b, 0.002, 1e-6);
    rep($ok ? 'PASS' : 'FAIL', 'LP position amounts from raw accounts', sprintf('%s %s: %.6g %s + %.6g %s vs recomputed %.6g + %.6g at its price %.6g (pool now %.6g; ticks %d..%d)', $p['dex'], $p['pair'], $p['amountA'], $p['symA'], $p['amountB'], $p['symB'], $a, $b, $p['price'], $priceNow, $lo, $hi));
    $held = rpc('getTokenAccountsByOwner', array($w, array('mint' => $p['nft']), array('encoding' => 'jsonParsed')));
    $one = false;
    foreach ($held['value'] as $x) {
        $one = $one || $x['account']['data']['parsed']['info']['tokenAmount']['amount'] === '1';
    }
    rep($one ? 'PASS' : 'FAIL', 'LP position NFT is held by the wallet', 'NFT ' . substr($p['nft'], 0, 8) . '... in ' . substr($w, 0, 8) . '...');
    $tick = $orca ? i32($ld, 81) : i32($ld, 269);
    $in = $tick >= $lo && $tick < $hi;
    rep($in === $p['inRange'] ? 'PASS' : 'WARN', 'LP in-range flag vs pool tick', 'pool tick ' . $tick . ', range ' . $lo . '..' . $hi . ', Tolltale in range=' . json_encode($p['inRange']));
}

/* ---------- 24. stop-loss check against a fresh sell quote ---------- */
function c_stop()
{
    $d = ttd('/api/token/' . JUP . '/stop?usd=5000&stop=0.1&slip=0.03');
    $ok = abs($d['stopPrice'] - $d['priceUsd'] * 0.9) < 1e-12 && abs($d['proceeds'] - $d['valueAtStop'] * (1 - $d['exitLoss'])) < 1e-6
        && abs($d['worstFill'] - $d['valueAtStop'] * 0.97) < 1e-6 && abs($d['totalLoss'] - (5000 - $d['proceeds'])) < 1e-6;
    rep($ok ? 'PASS' : 'FAIL', 'stop-loss arithmetic', sprintf('stop %.6f, sells for %.2f, worst %.2f, loss %.2f', $d['stopPrice'], $d['proceeds'], $d['worstFill'], $d['totalLoss']));
    $q1 = jup(JUP, USDC, 100 / $d['priceUsd'] * 1e6);
    $q2 = jup(JUP, USDC, $d['valueAtStop'] / $d['priceUsd'] * 1e6);
    $loss = 1 - ($q2['outAmount'] / $q2['inAmount']) / ($q1['outAmount'] / $q1['inAmount']);
    rep(abs($loss - $d['exitLoss']) < 0.003 ? 'PASS' : 'WARN', 'stop exit toll vs Jupiter now', 'Tolltale ' . pct($d['exitLoss'], 3) . ' at $' . round($d['valueAtStop']) . ', fresh ' . pct($loss, 3));
    rep($d['days'] >= 25 && $d['daysHit'] <= $d['days'] ? 'PASS' : 'WARN', 'stop history window', $d['daysHit'] . ' of ' . $d['days'] . ' days fell 10% within the day; daily ATR ' . pct($d['atr1d'], 1));
    // On-chain stop orders: with a key, Jupiter's sign-in challenge must come back through Tolltale's proxy.
    list($c, $ch) = tt('/api/trigger2/auth/challenge', array('walletPubkey' => 'JUPyiwrYJFskUPiHa7hkeR8VUtAeFoSYbKedZNsDvCN', 'type' => 'message'));
    if (empty($d['onchain'])) {
        rep($c === 503 ? 'PASS' : 'FAIL', 'on-chain stop orders off without a Jupiter key', 'proxy answers ' . $c);
    } else {
        rep($c === 200 && !empty($ch['challenge']) ? 'PASS' : 'FAIL', 'on-chain stop orders: Jupiter sign-in through the proxy', 'status ' . $c . (!empty($ch['challenge']) ? ', a ' . strlen($ch['challenge']) . ' character message to sign' : ''));
    }
}

/* ---------- 25. Jito tip, share card, Telegram status ---------- */
function c_extras()
{
    $t = ttd('/api/jito/tip');
    $raw = getj('https://bundles.jito.wtf/api/v1/bundles/tip_floor');
    $want = (int) round(min(200000, max(1000, max($raw[0]['landed_tips_75th_percentile'], $raw[0]['ema_landed_tips_50th_percentile']) * 1e9)));
    rep(close($t['lamports'], $want, 0.5) ? 'PASS' : 'WARN', 'Jito tip vs tip floor (20s cache)', 'Tolltale ' . $t['lamports'] . ' lamports, floor now ' . $want);
    global $BASE;
    list($c, $png) = http($BASE . '/og/token/' . JUP . '.png', array(), null, 60);
    $sz = @getimagesizefromstring($png);
    rep($c === 200 && $sz && $sz[0] == 1200 && $sz[1] == 630 ? 'PASS' : 'FAIL', 'share card is a 1200x630 PNG', 'status ' . $c . ', ' . ($sz ? $sz[0] . 'x' . $sz[1] . ' ' . $sz['mime'] : 'not an image'));
    $s = ttd('/api/tg/status');
    rep(isset($s['enabled']) ? 'PASS' : 'FAIL', 'Telegram status answers', $s['enabled'] ? 'bot @' . $s['bot'] : 'no bot token on this server (alerts work in the browser)');
}

/** Token scan: a holder's share against all of its token accounts, the developer against CoinGecko, the buyer tallies. */
function c_scan()
{
    $s = ttd('/api/token/' . JUP . '/scan');
    $h = isset($s['holders']['top'][0]) ? $s['holders']['top'][0] : null;
    if (!$h) {
        rep('FAIL', 'scan: top holders', 'no holders in the scan');
    } else {
        // Tolltale reads the wallet's associated token account; this sums every token account the wallet owns.
        $mi = rpc('getAccountInfo', array(JUP, array('encoding' => 'jsonParsed')));
        $inf = $mi['value']['data']['parsed']['info'];
        $sup = $inf['supply'] / pow(10, $inf['decimals']);
        $acc = rpc('getTokenAccountsByOwner', array($h['address'], array('mint' => JUP), array('encoding' => 'jsonParsed')));
        $bal = 0.0;
        foreach ($acc['value'] as $x) {
            $bal += (float) $x['account']['data']['parsed']['info']['tokenAmount']['uiAmountString'];
        }
        $pct = $bal / $sup * 100;
        rep(close($h['pct'], $pct, 0.02, 0.01) ? 'PASS' : 'FAIL', 'scan: top holder share vs all its token accounts', sprintf('%s...: Tolltale %.2f%%, on-chain %.2f%% of supply', substr($h['address'], 0, 6), $h['pct'], $pct));
    }
    // A launch from the last day: buyer tallies add up, and the developer is CoinGecko's.
    $mig = ttd('/api/pulse/migrated');
    $row = first(isset($mig['cards']) ? $mig['cards'] : array(), function ($x) { return !empty($x['mint']); });
    if (!$row) {
        rep('WARN', 'scan: first buyers', 'no recent migration in Pulse to scan');
        return;
    }
    $m = $row['mint'];
    $sc = ttd('/api/token/' . $m . '/scan');
    $b = isset($sc['buyers']) ? $sc['buyers'] : null;
    if (!$b) {
        rep('WARN', 'scan: first buyers', $m . ': ' . (isset($sc['notes']) ? implode('; ', $sc['notes']) : 'no buyers'));
    } else {
        $sum = $b['hold'] + $b['added'] + $b['soldPart'] + $b['soldAll'];
        $ok = $sum === $b['n'] && count($b['dots']) === $b['n'] && $b['n'] <= 70 && $b['bundled']['wallets'] <= $b['snipers'] && $b['snipers'] <= $b['n'];
        rep($ok ? 'PASS' : 'FAIL', 'scan: first buyer tallies', sprintf('%s: %d buyers = %d hold + %d added + %d sold part + %d sold all; %d snipers, %d bundled', $sc['symbol'], $b['n'], $b['hold'], $b['added'], $b['soldPart'], $b['soldAll'], $b['snipers'], $b['bundled']['wallets']));
    }
    $info = cg('/onchain/networks/solana/tokens/' . $m . '/info');
    $dev = isset($info['data']['attributes']['developer_address']) ? $info['data']['attributes']['developer_address'] : null;
    $mine = isset($sc['dev']['address']) ? $sc['dev']['address'] : null;
    rep($dev === $mine ? 'PASS' : 'FAIL', 'scan: developer wallet vs CoinGecko', $sc['symbol'] . ': ' . ($mine ? substr($mine, 0, 6) . '...' : 'none') . ' vs ' . ($dev ? substr($dev, 0, 6) . '...' : 'none'));
}

$CHECKS = array('endpoints', 'prices', 'roundtrips', 'mints', 'stocks', 'funding', 'pulse', 'radar', 'intel', 'lab', 'wallet', 'swap', 'mcp', 'search',
    'weekend', 'risk', 'recovery', 'depeg', 'pricegap', 'orders', 'exitpnl', 'live', 'lp', 'stop', 'scan', 'extras');
$only = array_values($args) ?: $CHECKS;
echo "Checking " . $BASE . " against CoinGecko " . ($PRO ? 'Pro' : 'Demo') . ", Jupiter, Solana RPC and Yahoo Finance\n\n";
foreach ($CHECKS as $n) {
    if (!in_array($n, $only, true)) {
        continue;
    }
    try {
        call_user_func('c_' . $n);
    } catch (Exception $e) {
        // A source that could not be reached says nothing about the numbers: report it and move on.
        $net = strpos($e->getMessage(), 'network error') === 0;
        rep($net ? 'WARN' : 'FAIL', $n, ($net ? 'could not reach the source, run "php bin/verify.php ' . $n . '" again: ' : 'crashed: ') . substr($e->getMessage(), 0, 200));
    } catch (Error $e) {
        rep('FAIL', $n, 'crashed: ' . substr($e->getMessage(), 0, 220));
    }
}
printf("\nTOTAL  PASS %d  WARN %d  FAIL %d\n", $R['PASS'], $R['WARN'], $R['FAIL']);
exit($R['FAIL'] ? 1 : 0);
