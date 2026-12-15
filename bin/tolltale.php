<?php
// Tolltale CLI: what a Solana trade really costs, from your terminal.
// Standalone: needs only PHP 7.2+ (curl or allow_url_fopen). Talks to any Tolltale server over its JSON API.
//
//   php tolltale.php toll JUP
//   php tolltale.php unwind BONK 250000 --max-loss=1
//   TOLLTALE_URL=https://your-tolltale-host php tolltale.php board
//
// Run without arguments for help.

if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}

$argvList = array_slice($argv, 1);
$opts = array();
$args = array();
foreach ($argvList as $a) {
    if (preg_match('/^--([a-z-]+)(?:=(.*))?$/', $a, $m)) {
        $opts[$m[1]] = isset($m[2]) ? $m[2] : true;
    } else {
        $args[] = $a;
    }
}
$BASE = rtrim(isset($opts['url']) ? $opts['url'] : (getenv('TOLLTALE_URL') ?: 'http://127.0.0.1:8117'), '/');
$JSON = isset($opts['json']);
$COLOR = !isset($opts['no-color']) && function_exists('stream_isatty') && @stream_isatty(STDOUT);
$cmd = array_shift($args);

function c($s, $code)
{
    global $COLOR;
    return $COLOR ? "\033[" . $code . 'm' . $s . "\033[0m" : $s;
}
function amber($s) { return c($s, '33;1'); }
function dim($s) { return c($s, '2'); }
function bold($s) { return c($s, '1'); }
function fail($msg)
{
    fwrite(STDERR, c('error: ', '31;1') . $msg . "\n");
    exit(1);
}

function api($path, $query = array())
{
    global $BASE;
    $url = $BASE . $path . ($query ? '?' . http_build_query($query) : '');
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 120, CURLOPT_FOLLOWLOCATION => true, CURLOPT_HTTPHEADER => array('Accept: application/json'), CURLOPT_USERAGENT => 'tolltale-cli/1.0'));
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
    } else {
        $ctx = stream_context_create(array('http' => array('timeout' => 120, 'ignore_errors' => true, 'header' => "Accept: application/json\r\nUser-Agent: tolltale-cli/1.0\r\n")));
        $body = @file_get_contents($url, false, $ctx);
        $status = 0;
        if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
            $status = (int) $m[1];
        }
        $err = $body === false ? 'request failed' : '';
    }
    if ($body === false || $body === '' || $body === null) {
        fail('Could not reach ' . $BASE . ($err ? ' (' . $err . ')' : '') . '. Set --url or TOLLTALE_URL.');
    }
    $d = json_decode($body, true);
    if ($status >= 400 || !is_array($d)) {
        fail(is_array($d) && isset($d['error']) ? $d['error'] : 'HTTP ' . $status . ' from ' . $url);
    }
    return $d;
}

function pct($v, $d = 2) { return $v === null ? 'n/a' : (($v < 0 ? '-' : '') . number_format(abs($v) * 100, $d) . '%'); }
function usd($v, $d = 2) { return $v === null ? 'n/a' : (($v < 0 ? '-' : '') . '$' . number_format(abs($v), $d)); }
function compact_usd($v)
{
    if ($v === null) {
        return 'n/a';
    }
    $a = abs($v);
    if ($a >= 1e9) return '$' . number_format($v / 1e9, 2) . 'B';
    if ($a >= 1e6) return '$' . number_format($v / 1e6, 2) . 'M';
    if ($a >= 1e4) return '$' . number_format($v / 1e3, 1) . 'k';
    return usd($v);
}

/** Prints rows as aligned columns. The first column aligns left, the rest right. */
function table($head, $rows)
{
    $w = array();
    foreach (array_merge(array($head), $rows) as $r) {
        foreach (array_values($r) as $i => $cell) {
            $len = mb_strlen(preg_replace('/\033\[[0-9;]*m/', '', (string) $cell));
            $w[$i] = max(isset($w[$i]) ? $w[$i] : 0, $len);
        }
    }
    $line = function ($r, $style = null) use ($w) {
        $out = array();
        foreach (array_values($r) as $i => $cell) {
            $plain = mb_strlen(preg_replace('/\033\[[0-9;]*m/', '', (string) $cell));
            $pad = str_repeat(' ', $w[$i] - $plain);
            $out[] = $i === 0 ? $cell . $pad : $pad . $cell;
        }
        $s = '  ' . implode('   ', $out);
        return $style ? $style($s) : $s;
    };
    echo $line($head, 'dim'), "\n";
    foreach ($rows as $r) {
        echo $line($r), "\n";
    }
}

function resolve($q)
{
    if ($q === null || $q === '') {
        fail('Give a token: a mint, a ticker or a name.');
    }
    if (strtoupper($q) === 'SOL') {
        return 'So11111111111111111111111111111111111111112';
    }
    if (preg_match('/^[1-9A-HJ-NP-Za-km-z]{32,44}$/', $q)) {
        return $q;
    }
    $r = api('/api/search', array('q' => $q));
    if (empty($r['results'])) {
        fail('No Solana token matches "' . $q . '".');
    }
    return $r['results'][0]['mint'];
}

function out($data)
{
    global $JSON;
    if ($JSON) {
        echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
        exit(0);
    }
}

$help = <<<TXT
Tolltale CLI: what a Solana trade really costs.

Usage: php tolltale.php <command> [arguments] [--url=URL] [--json] [--no-color]

  board                              Round-trip cost at \$100, \$1k, \$10k for majors and trending tokens
  toll <token>                       Round trip at seven sizes, break-even move, exit capacity
  risk <token>                       Risk flags, volatility, bots in the main pool
  unwind <token> <usd>               Plan a large exit  [--max-loss=1] [--participation=10] [--side=buy for an entry]
  treasury                           Exit cost of Solana stablecoins and liquid staking tokens at size
  fees                               Priority fees a swap pays right now
  quote <token> buy|sell <amount>    Guarded swap quote [--pay=SOL|USDC] [--slippage=1]
  wallet <address>                   What a wallet returns if every holding were sold now
  audit <address>                    Fill audit of the largest swaps [--days=30] [--page=1]
  funding [SYMBOL]                   Perp funding APR by token, or by venue for one token
  stocks [TICKER]                    Tokenized stocks, ETFs and gold on Solana vs fair value
  search <query>                     Find a token mint by ticker or name
  mcp                                Print MCP setup for Claude Code, Claude Desktop and Cursor

<token> is a mint, a ticker (JUP) or a name (bonk). Server: \$TOLLTALE_URL or --url (default http://127.0.0.1:8117).
Data: CoinGecko API (on-chain data by GeckoTerminal), Jupiter quotes, Solana RPC. Not financial advice.

TXT;

switch ($cmd) {
    case null:
    case 'help':
    case '--help':
        echo $help;
        exit(0);

    case 'search':
        $r = api('/api/search', array('q' => implode(' ', $args)));
        out($r);
        table(array('Symbol', 'Name', 'Liquidity', '24h volume', 'Mint'), array_map(function ($t) {
            return array(bold($t['symbol']), mb_substr($t['name'], 0, 24), compact_usd($t['liquidityUsd']), compact_usd($t['volume24h']), $t['mint']);
        }, $r['results']));
        exit(0);

    case 'board':
        $r = api('/api/board');
        out($r);
        echo bold('Toll board'), dim('  buy with USDC, sell straight back; quoted ' . date('H:i', $r['updated']) . ' UTC'), "\n\n";
        table(array('Token', '$100', '$1,000', '$10,000', 'Kind'), array_map(function ($t) {
            return array(bold($t['symbol']), pct($t['tolls']['100'], 3), amber(pct($t['tolls']['1000'], 3)), pct($t['tolls']['10000'], 2), $t['kind']);
        }, $r['rows']));
        exit(0);

    case 'toll':
        $mint = resolve(isset($args[0]) ? $args[0] : null);
        $ov = api('/api/token/' . $mint);
        $t = api('/api/token/' . $mint . '/tolls');
        out(array('overview' => $ov, 'tolls' => $t));
        $tk = $ov['token'];
        echo bold($tk['symbol']), ' ', dim($tk['name'] . '  ' . $mint), "\n";
        echo 'Price ', usd($tk['priceUsd'], $tk['priceUsd'] < 1 ? 8 : 4), '   Verified liquidity ', compact_usd($ov['credibleLiquidityUsd']), "\n\n";
        table(array('Size', 'Back', 'Toll', 'Break-even', 'Route'), array_map(function ($r) {
            if (!$r['ok']) {
                return array(usd($r['usd'], 0), 'n/a', 'n/a', 'n/a', isset($r['error']) ? $r['error'] : '');
            }
            return array(usd($r['usd'], 0), usd($r['backUsd']), amber(pct($r['roundTrip'], 3)), '+' . pct($r['breakeven'], 2), mb_substr($r['buyRoute'], 0, 40));
        }, $t['rows']));
        if (!empty($t['exit'])) {
            echo "\n", bold('Largest sale before the loss passes'), "\n";
            foreach (array('p1' => '1%', 'p3' => '3%', 'p10' => '10%') as $k => $l) {
                $e = $t['exit'][$k];
                echo '  ', str_pad($l, 4), ' ', $e ? (($e['bound'] === 'above' ? 'more than ' : ($e['bound'] === 'below' ? 'under ' : '')) . compact_usd($e['usd'])) : 'n/a', "\n";
            }
        }
        if (!empty($t['cannotSell'])) {
            echo c('Jupiter found no way to sell this token.', '31;1'), "\n";
        }
        echo "\n", bold('Flags'), "\n";
        foreach ($ov['flags'] as $f) {
            $lv = array('pass' => c('PASS ', '32'), 'watch' => c('WATCH', '33'), 'fail' => c('FAIL ', '31;1'), 'info' => 'NOTE ');
            echo '  ', $lv[$f['level']], ' ', $f['title'], "\n";
        }
        echo "\n", dim('Quotes: Jupiter. Data: CoinGecko API, on-chain data by GeckoTerminal. ' . $GLOBALS['BASE'] . '/token/' . $mint), "\n";
        exit(0);

    case 'risk':
        $mint = resolve(isset($args[0]) ? $args[0] : null);
        $ov = api('/api/token/' . $mint);
        $ch = api('/api/token/' . $mint . '/chart');
        $b = api('/api/token/' . $mint . '/bots');
        unset($ch['series']);
        out(array('flags' => $ov['flags'], 'volatility' => $ch, 'bots' => $b));
        echo bold($ov['token']['symbol']), ' ', dim($mint), "\n\n";
        foreach ($ov['flags'] as $f) {
            echo '  ', strtoupper(str_pad($f['level'], 5)), ' ', $f['title'], dim('  ' . $f['detail']), "\n";
        }
        if (!empty($ch['enough'])) {
            echo "\n", bold('Volatility, 30 days hourly'), "\n";
            echo '  Daily volatility ', pct($ch['dailyVol7d'], 1), '   ATR 1h/4h/1d ', pct($ch['atr']['1h'], 1), ' / ', pct($ch['atr']['4h'], 1), ' / ', pct($ch['atr']['1d'], 1), "\n";
            echo '  Max drawdown ', pct(-$ch['maxDrawdown30d'], 1), '   Worst hour ', pct($ch['worst1h'], 1), '   Worst day ', pct($ch['worst24h'], 1), "\n";
        }
        if (!empty($b['trades'])) {
            echo "\n", bold('Main pool, last ' . $b['trades'] . ' trades'), ' ', dim($b['pool']), "\n";
            echo '  Likely sandwiches ', $b['sandwiches'], '   Taken by bots ', usd($b['extractedUsd']), '   Busy wallets ', $b['busyWallets'], "\n";
        }
        exit(0);

    case 'unwind':
        $mint = resolve(isset($args[0]) ? $args[0] : null);
        $amount = isset($args[1]) ? (float) str_replace(array(',', '$'), '', $args[1]) : 0;
        if ($amount <= 0) {
            fail('Give the position size in USD, for example: unwind JUP 250000');
        }
        $r = api('/api/token/' . $mint . '/unwind', array('side' => isset($opts['side']) && $opts['side'] === 'buy' ? 'buy' : 'sell', 'usd' => $amount, 'maxLoss' => (isset($opts['max-loss']) ? (float) $opts['max-loss'] : 1) / 100, 'participation' => (isset($opts['participation']) ? (float) $opts['participation'] : 10) / 100));
        out($r);
        if (!empty($r['error'])) {
            fail($r['error']);
        }
        echo bold('Unwind ' . usd($r['usd'], 0)), "\n\n";
        echo '  ', ($r['side'] ?? 'sell') === 'buy' ? 'Buy it all now     ' : 'Sell it all now    ', '    costs ', amber(usd($r['allAtOnce']['lossUsd'], 0)), ' (', pct($r['allAtOnce']['lossPct']), ')', "\n";
        echo '  ', $r['split']['tranches'], ' tranches of ', usd($r['split']['trancheUsd'], 0), '  cost ', amber(usd($r['split']['lossUsd'], 0)), ' (', pct($r['split']['lossPct']), ')', "\n";
        if ($r['pace']['days'] !== null) {
            echo '  At ', pct($r['participation'], 0), ' of daily volume: about ', number_format($r['pace']['days'], 1), ' days, one tranche every ', number_format($r['pace']['hoursBetween'], 1), ' hours', "\n";
        }
        echo "\n", dim('Splitting saves money only if other traders refill the pool between tranches.'), "\n";
        exit(0);

    case 'quote':
        $mint = resolve(isset($args[0]) ? $args[0] : null);
        $side = isset($args[1]) && $args[1] === 'sell' ? 'sell' : 'buy';
        $amount = isset($args[2]) ? (float) $args[2] : 0;
        $pay = isset($opts['pay']) && strtoupper($opts['pay']) === 'USDC' ? 'EPjFWdd5AufqSSqeM2qN1xzybapC8G4wEGGkZwyTDt1v' : 'So11111111111111111111111111111111111111112';
        $r = api('/api/swap/quote', array('side' => $side, 'mint' => $mint, 'pay' => $pay, 'amount' => $amount, 'slippageBps' => (int) round((isset($opts['slippage']) ? (float) $opts['slippage'] : 1) * 100)));
        unset($r['quote']);
        out($r);
        echo bold(ucfirst($side)), ' quote ', dim('(not signed or sent)'), "\n";
        echo '  Pay        ', $r['in']['amount'], '  ', usd($r['in']['usd']), "\n";
        echo '  Receive    ', round($r['out']['amount'], 6), '  ', usd($r['out']['usd']), '   minimum ', round($r['out']['min'], 6), "\n";
        echo '  Impact     ', pct($r['impact'], 3), '   Route ', $r['route'], "\n";
        echo '  Round trip ', amber(pct($r['roundTrip'], 3)), '   Toll vs CoinGecko ', pct($r['vsMarket'], 2), "\n";
        exit(0);

    case 'wallet':
        $a = isset($args[0]) ? $args[0] : '';
        $r = api('/api/wallet/' . $a . '/holdings');
        out($r);
        echo bold('Wallet ' . $a), "\n";
        echo '  Value ', usd($r['totalUsd']), '   Sells for ', usd($r['exitUsd']), '   Exit toll ', amber(usd($r['paperGapUsd'])), "\n\n";
        table(array('Token', 'Value', 'If sold now', 'Toll'), array_map(function ($h) {
            return array(bold($h['symbol']), usd($h['valueUsd']), isset($h['exitUsd']) ? usd($h['exitUsd']) : 'n/a', isset($h['toll']) ? amber(pct($h['toll'])) : 'n/a');
        }, array_slice($r['holdings'], 0, 20)));
        exit(0);

    case 'audit':
        $a = isset($args[0]) ? $args[0] : '';
        $days = isset($opts['days']) ? (int) $opts['days'] : 30;
        fwrite(STDERR, dim("Auditing fills, this takes 5 to 20 seconds...\n"));
        api('/api/wallet/' . $a . '/trades', array('days' => $days));
        $r = api('/api/wallet/' . $a . '/audit', array('days' => $days, 'page' => isset($opts['page']) ? (int) $opts['page'] : 1));
        out($r);
        $s = $r['summary'];
        echo bold('Fill audit, ' . $s['analyzedTx'] . ' largest of ' . $s['allTx'] . ' swaps, ' . $r['days'] . ' days'), "\n";
        echo '  Volume audited        ', usd($s['volumeUsd']), "\n";
        echo '  Pool fees and impact  ', usd($s['poolUsd']), "\n";
        echo '  Sandwich bots         ', usd($s['sandwichUsd']), ' (', $s['sandwichedTx'], ' trades)', "\n";
        echo '  Network fees, tips    ', usd($s['feesUsd'] + $s['tipsUsd'], 4), (!empty($s['feesMissingTx']) ? dim(' (found for ' . ($s['analyzedTx'] - $s['feesMissingTx']) . ' of ' . $s['analyzedTx'] . ' swaps; run again in 10 seconds for the rest)') : ''), "\n";
        echo '  ', bold('Toll paid'), '             ', amber(usd($s['totalUsd'])), '  ', $s['poolBps'] === null ? '' : $s['poolBps'] . ' bps', "\n\n";
        foreach ($r['advice'] as $line) {
            echo '  - ', $line, "\n";
        }
        exit(0);

    case 'funding':
        $r = api('/api/funding');
        $sym = isset($args[0]) ? strtoupper($args[0]) : '';
        if ($sym !== '') {
            foreach ($r['coins'] as $coin) {
                if ($coin['symbol'] === $sym) {
                    out($coin);
                    echo bold($sym . ' funding'), '  OI weighted ', amber(pct($coin['aprWeighted'], 1)), ' APR', "\n\n";
                    table(array('Venue', 'Rate', 'Every', 'APR', 'Basis', 'Open interest'), array_map(function ($v) {
                        return array($v['market'], number_format($v['ratePct'], 4) . '%', $v['hours'] . 'h' . ($v['confidence'] === 'assumed' ? '?' : ''), pct($v['apr'], 1), pct($v['basis'], 3), compact_usd($v['oi']));
                    }, $coin['venues']));
                    exit(0);
                }
            }
            fail('No perpetuals tracked for ' . $sym . '.');
        }
        out($r);
        table(array('Token', 'Open interest', 'APR (OI weighted)', 'Highest', 'Lowest'), array_map(function ($coin) {
            return array(bold($coin['symbol']), compact_usd($coin['oi']), amber(pct($coin['aprWeighted'], 1)), $coin['bestShort']['market'] . ' ' . pct($coin['bestShort']['apr'], 1), $coin['bestLong']['market'] . ' ' . pct($coin['bestLong']['apr'], 1));
        }, $r['coins']));
        exit(0);

    case 'stocks':
        $r = api('/api/stocks');
        $tk = isset($args[0]) ? strtoupper($args[0]) : '';
        $rows = array();
        foreach ($r['assets'] as $as) {
            if ($tk !== '' && $as['ticker'] !== $tk) {
                continue;
            }
            foreach ($as['tokens'] as $t) {
                if ($tk === '' && (!empty($t['unreliable']) || $t['premium'] === null)) {
                    continue;
                }
                $rows[] = array(bold($t['symbol']), $t['issuer'], usd(isset($t['execUsd']) ? $t['execUsd'] : $t['priceUsd']), usd($t['fairUsd']), amber(pct($t['premium'])), pct($t['roundTrip1k'], 3), $t['unit'] ? $t['unit'] : '');
            }
        }
        out($r);
        table(array('Token', 'Issuer', 'Fill price', 'Fair value', 'Premium', 'Round trip $1k', 'Unit'), $rows);
        exit(0);

    case 'treasury':
        $r = api('/api/treasury');
        out($r);
        echo bold('Stablecoins into USDC'), "\n";
        table(array('Coin', 'Price', 'Sell $10k', 'Sell $100k', 'Sell $1M'), array_map(function ($x) {
            return array(bold($x['symbol']), $x['priceUsd'] === null ? 'n/a' : '$' . number_format($x['priceUsd'], 4), pct($x['exits']['10000'], 3), pct($x['exits']['100000'], 3), amber(pct($x['exits']['1000000'], 2)));
        }, $r['stables']));
        echo "\n", bold('Liquid staking tokens into SOL'), "\n";
        table(array('Token', 'SOL each', 'Sell 100', 'Sell 1,000', 'Sell 10,000'), array_map(function ($x) {
            return array(bold($x['symbol']), $x['solPerToken'] === null ? 'n/a' : number_format($x['solPerToken'], 4), pct($x['exits']['100'], 3), pct($x['exits']['1000'], 3), amber(pct($x['exits']['10000'], 2)));
        }, $r['lsts']));
        exit(0);

    case 'fees':
        $r = api('/api/network/fees');
        out($r);
        echo bold('Priority fees, last ' . $r['slots'] . ' slots'), "\n";
        echo '  Typical swap ', usd($r['swapUsd']['median'], 5), '   busy ', usd($r['swapUsd']['p90'], 5), '   (', $r['median'], ' and ', $r['p90'], ' micro-lamports per compute unit)', "\n";
        exit(0);

    case 'mcp':
        $url = $BASE . '/mcp';
        echo bold('Claude Code'), "\n  claude mcp add --transport http tolltale ", $url, "\n\n";
        echo bold('Claude Desktop, Cursor and other clients'), " (mcp.json)\n";
        echo json_encode(array('mcpServers' => array('tolltale' => array('type' => 'http', 'url' => $url))), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), "\n";
        exit(0);

    default:
        fail('Unknown command "' . $cmd . '". Run without arguments for help.');
}
