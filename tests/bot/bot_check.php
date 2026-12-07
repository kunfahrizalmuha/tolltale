<?php
// Drives every bot route against the stand-in Telegram server and checks each card Telegram would receive.
require __DIR__ . '/../../app/bootstrap.php';
$log = __DIR__ . '/calls.log';
@unlink($log);
$chat = 4242;
$JUP = 'JUPyiwrYJFskUPiHa7hkeR8VUtAeFoSYbKedZNsDvCN';
$BONK = 'DezXAZ8z7PnrnRJjz3wXBoRgixCa6xjnB7YaB1pPB263';
$RICH = 'EXJHiMkj6NRFDfhWBMKccHNwdSpCT7tdvQeRf87yHm6T';
$WAL = '32FExDTGSrfQ7t2mNofMBnutVizX92uMLe1fkTfqEpqk';
$LPW = 'BShghjGLnsCARQpTgGajVriBsaWKjMAoUFeiFaa8acpG';
$n = 0;
$steps = array();
function cb($data) { global $chat, $n, $steps; $n++; $steps[] = 'cb ' . $data; $t = microtime(true); TgBot::handle(array('update_id' => $n, 'callback_query' => array('id' => 'cq' . $n, 'data' => $data, 'from' => array('username' => 'tester'), 'message' => array('message_id' => 900, 'chat' => array('id' => $chat), 'text' => 'old card')))); mark($t); }
function msg($text) { global $chat, $n, $steps; $n++; $steps[] = 'msg ' . $text; $t = microtime(true); TgBot::handle(array('update_id' => $n, 'message' => array('message_id' => $n, 'chat' => array('id' => $chat), 'from' => array('username' => 'tester'), 'text' => $text))); mark($t); }
function mark($t) { global $log; file_put_contents($log, json_encode(array('m' => '__step', 'b' => array('secs' => round(microtime(true) - $t, 1)))) . "\n", FILE_APPEND); }

foreach (array('home', 'help', 'find', 'board', 'pulse:new', 'pulse:stretch', 'pulse:migrated', 'radar:movers', 'radar:listings', 'radar:attention', 'radar:sectors',
    'scr:1', 'scr:0.5', 'cmp', 'cmpx:JUP,BONK,WIF', 'fund', 'fd:solana', 'fa:solana', 'stk:prem', 'stk:wknd', 'tre:stab', 'tre:lst', 'tre:depeg', 'tre:corp',
    'coh:pumpswap', 'fees', 'status', 'learn:0', 'learn:7', 'wallet', 'risk', 'demo') as $d) {
    cb($d);
}
cb('t:' . $JUP);
cb('tp:' . $JUP);
cb('x:legend:-:' . $JUP);
foreach (array('stop:10_1', 'stop:20_10', 'exit:100', 'exit:1000', 'ladr:10', 'bt:sma', 'bt:brk', 'bt:rsi', 'bt:hold', 'vol:-', 'bots:-', 'hold:-', 'hedg:-', 'cex:-',
    'intl:sup', 'intl:flow', 'intl:hold', 'intl:news', 'rec:-', 'lp:-', 'swap:b100', 'swap:s1000', 'demo:menu', 'demo:b100', 'demo:sall', 'alrt:menu', 'alrt:s10', 'alrt:t20', 'alrt:x3') as $s) {
    list($sub, $arg) = explode(':', $s, 2);
    cb('x:' . $sub . ':' . $arg . ':' . $JUP);
}
foreach (array('hold:' . $RICH, 'aud:' . $WAL, 'pnl:' . $RICH, 'lp:' . $LPW, 'risk:' . $RICH) as $w) {
    cb('w:' . $w);
}
msg('/buy BONK 50');
cb('demo');
cb('dm:sell:' . $BONK);
cb('dm:reset');
cb('dm:reset!');
$al = Tg::chatAlerts($chat);
cb('alerts');
if ($al) {
    cb('ad:' . $al[0]['id']);
}
cb('pause');
cb('resume');
foreach (array('/start t_' . $JUP, '/start w_' . $LPW, '/quote JUP 1000', '/compare JUP BONK', '/funding SOL', '/risk JUP 5000 SOL 3000', '/pools SOL',
    '/positions ' . $LPW, $WAL, $BONK, 'wif', '/cohort meteora-dbc', '/screener 2', '/stocks weekend', '/scan JUP', '/check BONK', '/start w_' . $WAL, '/foo', '/menu') as $t) {
    msg($t);
}
echo "RUN: ", json_encode(Tg::run()), "\n";
msg('/stop');
cb('unlink!');

// Check every card the bot sent or edited.
$problems = array();
$i = -1;
$out = array();
foreach (file($log) as $line) {
    $c = json_decode($line, true);
    if ($c['m'] === '__step') {
        $i++;
        $out[] = sprintf('%5.1fs  %s', $c['b']['secs'], $steps[$i]);
        continue;
    }
    if (!in_array($c['m'], array('sendMessage', 'editMessageText', 'sendPhoto'), true)) {
        continue;
    }
    $b = $c['b'];
    $text = isset($b['text']) ? $b['text'] : (isset($b['caption']) ? $b['caption'] : '');
    $where = isset($steps[$i + 1]) ? $steps[$i + 1] : 'end';
    if (strpos($text, 'Working on it') !== false || strpos($text, 'Loading live data') !== false) {
        continue;
    }
    $ents = preg_match_all('#<(b|i|a|code|u|s|pre)[\s>]#', $text);
    if ($ents > 100) {
        $problems[] = $where . ': ' . $ents . ' formatted pieces (Telegram applies 100)';
    }
    if (mb_strlen(html_entity_decode(strip_tags($text), ENT_QUOTES, 'UTF-8')) > 4096) {
        $problems[] = $where . ': text too long ' . mb_strlen($text);
    }
    if (preg_match('/not available right now|Something went wrong|I do not know/', $text) && strpos($where, '/foo') === false) {
        $problems[] = $where . ': ' . mb_substr(strip_tags($text), 0, 160);
    }
    // Telegram HTML: only these tags, balanced, and no stray < or &.
    $stack = array();
    preg_match_all('#<(/?)([a-z]+)[^>]*>#', $text, $mm, PREG_SET_ORDER);
    foreach ($mm as $t) {
        if (!in_array($t[2], array('b', 'i', 'code', 'pre', 'a', 'u', 's'), true)) {
            $problems[] = $where . ': tag <' . $t[2] . '>';
        }
        if ($t[1] === '') {
            $stack[] = $t[2];
        } elseif (array_pop($stack) !== $t[2]) {
            $problems[] = $where . ': unbalanced </' . $t[2] . '>';
        }
    }
    if ($stack) {
        $problems[] = $where . ': unclosed ' . implode(',', $stack);
    }
    $bare = preg_replace('#</?(b|i|code|pre|a|u|s)[^>]*>#', '', $text);
    if (preg_match('/<|&(?!amp;|lt;|gt;|quot;|#039;)/', $bare)) {
        $problems[] = $where . ': unescaped < or & in ' . mb_substr($bare, 0, 80);
    }
    foreach (isset($b['reply_markup']['inline_keyboard']) ? $b['reply_markup']['inline_keyboard'] : array() as $row) {
        if (!$row) {
            $problems[] = $where . ': empty button row';
        }
        foreach ($row as $btn) {
            if (isset($btn['callback_data']) && strlen($btn['callback_data']) > 64) {
                $problems[] = $where . ': callback too long ' . $btn['callback_data'];
            }
        }
    }
}
echo implode("\n", $out), "\n\nPROBLEMS (", count($problems), "):\n", implode("\n", array_unique($problems)), "\n";
