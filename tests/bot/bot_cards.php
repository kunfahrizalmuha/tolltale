<?php
// Plain-words scan and wallet screens: every top holder share and buyer letter is a link, the message stays under
// Telegram's 100 formatted pieces and 4096 characters, and following a holder link or a token link opens the right card.
require __DIR__ . '/../../app/bootstrap.php';
error_reporting(E_ALL & ~E_WARNING & ~E_NOTICE);
$log = __DIR__ . '/calls.log';
@unlink($log);
$chat = 7373;
$n = 0;
$steps = array();
function msg($t) { global $chat, $n, $steps; $n++; $steps[$n] = 'msg ' . $t; TgBot::handle(array('update_id' => $n, 'message' => array('message_id' => $n, 'chat' => array('id' => $chat), 'from' => array('username' => 't'), 'text' => $t))); mark(); }
function cb($d) { global $chat, $n, $steps; $n++; $steps[$n] = 'cb ' . $d; TgBot::handle(array('update_id' => $n, 'callback_query' => array('id' => 'q' . $n, 'data' => $d, 'from' => array('username' => 't'), 'message' => array('message_id' => 900, 'chat' => array('id' => $chat), 'text' => 'old')))); mark(); }
function mark() { global $log, $n; file_put_contents($log, json_encode(array('m' => '__step', 'b' => array('n' => $n))) . "\n", FILE_APPEND); }
function cards()
{
    global $log;
    $out = array();
    $step = 1;
    foreach (file($log) as $line) {
        $c = json_decode($line, true);
        if ($c['m'] === '__step') {
            $step = $c['b']['n'] + 1;
            continue;
        }
        if (!in_array($c['m'], array('sendMessage', 'editMessageText', 'sendPhoto'), true)) {
            continue;
        }
        $t = isset($c['b']['text']) ? $c['b']['text'] : (isset($c['b']['caption']) ? $c['b']['caption'] : '');
        if (strpos($t, 'Working on it') !== false || strpos($t, 'Loading live') !== false) {
            continue;
        }
        $out[$step] = array('text' => $t, 'kb' => isset($c['b']['reply_markup']['inline_keyboard']) ? $c['b']['reply_markup']['inline_keyboard'] : array());
    }
    return $out;
}
function check($label, $t)
{
    $ents = preg_match_all('#<(b|i|a|code|u|s|pre)[\s>]#', $t);
    $vis = html_entity_decode(strip_tags($t), ENT_QUOTES, 'UTF-8');
    $u16 = strlen(mb_convert_encoding($vis, 'UTF-16LE', 'UTF-8')) / 2;
    $stack = array();
    $bad = array();
    preg_match_all('#<(/?)([a-z]+)[^>]*>#', $t, $mm, PREG_SET_ORDER);
    foreach ($mm as $x) {
        if ($x[1] === '') {
            $stack[] = $x[2];
        } elseif (array_pop($stack) !== $x[2]) {
            $bad[] = '</' . $x[2] . '>';
        }
    }
    $bare = preg_replace('#</?(b|i|code|pre|a|u|s)[^>]*>#', '', $t);
    if (preg_match('/<|&(?!amp;|lt;|gt;|quot;|#039;)/', $bare)) {
        $bad[] = 'unescaped < or &';
    }
    $th = 0;
    if (preg_match('/Their shares, tap one[^\n]*\n((?:[├└] [^\n]*\n){1,2})/u', $t, $m)) {
        $th = preg_match_all('#<a href="[^"]*start=w_[^"]+">(&lt;)?[0-9.]+%</a>#', $m[1]);
    }
    $dots = preg_match_all('#<a href="[^"]*start=w_[^"]+">[HBSX]</a>#u', $t);
    // Only the buyer grid: lines made of nothing but buyer letters, linked or not.
    $plainDots = 0;
    foreach (explode("\n", $t) as $ln) {
        if (preg_match('#^((<a href="[^"]*">)?[HBSX](</a>)? ?)+$#u', $ln)) {
            $plainDots += preg_match_all('#(?<!">)\b[HBSX]\b(?!</a>)#u', $ln);
        }
    }
    echo str_pad($label, 34), ' entities ', $ents, '/100, length ', $u16, '/4096', $th ? ', TH links ' . $th : '', $dots ? ', buyer links ' . $dots : '', $plainDots ? ', UNLINKED BUYERS ' . $plainDots : '', $bad ? ', HTML ' . implode(' ', $bad) : '', "\n";
    return ($ents <= 100 && $u16 <= 4096 && !$bad && !$plainDots);
}

$JUP = 'JUPyiwrYJFskUPiHa7hkeR8VUtAeFoSYbKedZNsDvCN';
$BONK = 'DezXAZ8z7PnrnRJjz3wXBoRgixCa6xjnB7YaB1pPB263';
$RICH = 'EXJHiMkj6NRFDfhWBMKccHNwdSpCT7tdvQeRf87yHm6T';
$WAL = '32FExDTGSrfQ7t2mNofMBnutVizX92uMLe1fkTfqEpqk';
$LPW = 'BShghjGLnsCARQpTgGajVriBsaWKjMAoUFeiFaa8acpG';
$mig = json_decode(file_get_contents(rtrim(getenv('TT_BASE') ?: 'http://127.0.0.1:8000', '/') . '/api/pulse/migrated'), true);
$pumps = array();
foreach (isset($mig['cards']) ? $mig['cards'] : array() as $c) {
    if (!empty($c['mint']) && count($pumps) < 3) {
        $pumps[] = $c['mint'];
    }
}
msg('/scan JUP');
msg('/scan BONK');
foreach ($pumps as $p) {
    msg($p);
}
cb('x:legend:-:' . $JUP);
cb('x:hold:-:' . $JUP);
cb('w:hold:' . $RICH);
cb('w:aud:' . $WAL);
cb('w:pnl:' . $WAL);
cb('w:lp:' . $LPW);
cb('w:risk:' . $WAL);

$C = cards();
$allOk = true;
$firstTh = null;
foreach ($C as $k => $c) {
    $allOk = check($GLOBALS['steps'][$k], $c['text'] . "\n\nPrice and market data provided by <a href=\"x\">CoinGecko</a>. On-chain data provided by <a href=\"y\">GeckoTerminal</a>.") && $allOk;
    if (!$firstTh && preg_match('/Their shares, tap one[^\n]*\n[├└] <a href="[^"]*start=(w_[^"]+)">/u', $c['text'], $m) && strpos($GLOBALS['steps'][$k], 'msg ' . (isset($pumps[0]) ? $pumps[0] : 'x')) === 0) {
        $firstTh = $m[1];
    }
}
// Follow a holder share from a fresh launch's card, and a token from a wallet's holdings.
$tokenLink = null;
foreach ($C as $k => $c) {
    if (strpos($GLOBALS['steps'][$k], 'cb w:hold:') === 0 && preg_match('#start=(t_[^"]+)">#', $c['text'], $m)) {
        $tokenLink = $m[1];
    }
}
@unlink($log);
if ($firstTh) {
    msg('/start ' . $firstTh);
}
if ($tokenLink) {
    msg('/start ' . $tokenLink);
}
foreach (cards() as $k => $c) {
    echo "\nFollowed ", $GLOBALS['steps'][$k], " -> ", strtok(strip_tags($c['text']), "\n"), "\n";
}
echo "\nALL CARDS OK: ", $allOk ? 'yes' : 'NO', "\n";
file_put_contents(__DIR__ . '/flow8-cards.json', json_encode(array('steps' => $GLOBALS['steps'], 'cards' => $C), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
