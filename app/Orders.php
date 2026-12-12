<?php
// Execution tools: simulate a transaction before the wallet signs it, and take-profit ladders placed as
// Jupiter limit (trigger) orders, each rung sized so the pools can fill it near its price.

class Orders
{
    const JUP_PROGRAM = 'JUP6LkbZbjS1jKKwapdHNy74zcZ3tLUZoi5QNyVTaV4';
    /** Jupiter's Trigger API (limit orders), on the same base and key as quotes and swaps. */
    private static function trigger()
    {
        return Jup::base() . '/trigger/v1';
    }

    /**
     * Runs the unsigned transaction against current mainnet state (no signature, fresh blockhash) and says, in
     * plain words, whether it would land and why not.
     */
    public static function simulate($tx)
    {
        if (!is_string($tx) || strlen($tx) < 100 || !preg_match('#^[A-Za-z0-9+/=]+$#', $tx)) {
            throw new UpstreamError('No transaction to simulate.');
        }
        $r = Rpc::call('simulateTransaction', array($tx, array('encoding' => 'base64', 'sigVerify' => false, 'replaceRecentBlockhash' => true, 'commitment' => 'processed')), 20);
        $v = isset($r['value']) ? $r['value'] : null;
        if (!$v) {
            throw new UpstreamError('The Solana node did not simulate the transaction. Try again.');
        }
        $logs = isset($v['logs']) && is_array($v['logs']) ? $v['logs'] : array();
        $ok = empty($v['err']);
        return array(
            'ok' => $ok,
            'units' => isset($v['unitsConsumed']) ? (int) $v['unitsConsumed'] : null,
            'jupiter' => self::invoked($logs, self::JUP_PROGRAM),
            'error' => $ok ? null : (is_string($v['err']) ? $v['err'] : json_encode($v['err'])),
            'explain' => $ok ? null : self::explain($v['err'], $logs),
            'logTail' => array_slice($logs, -3),
            'simulatedAt' => time(),
        );
    }

    private static function invoked($logs, $program)
    {
        foreach ($logs as $l) {
            if (strpos($l, $program . ' success') !== false) {
                return true;
            }
        }
        return false;
    }

    /** Plain words for the failures a swap meets most. */
    public static function explain($err, $logs)
    {
        // The first failure in the logs is the cause; the programs that called it fail after it with their own codes.
        $failed = '';
        foreach ($logs as $l) {
            if (strpos($l, ' failed: ') !== false) {
                $failed = $l;
                break;
            }
        }
        $code = null;
        if (preg_match('/custom program error: 0x([0-9a-f]+)/i', $failed, $m)) {
            $code = (int) hexdec($m[1]);
        } elseif (is_array($err) && isset($err['InstructionError'][1]['Custom'])) {
            $code = (int) $err['InstructionError'][1]['Custom'];
        }
        if (strpos($failed, '11111111111111111111111111111111 ') === 0 || strpos($failed, 'Program 11111111111111111111111111111111 ') === 0) {
            return 'Not enough SOL in the wallet for this amount plus network fees and new account rent.';
        }
        if (strpos($failed, 'Tokenkeg') !== false || strpos($failed, 'TokenzQd') !== false) {
            return $code === 1 ? 'The wallet does not hold enough of the token it pays with (in its main account for that token).' : 'The token program refused the transfer (code ' . $code . '). The token may be frozen or paused by its issuer.';
        }
        if (strpos($failed, self::JUP_PROGRAM) !== false) {
            if ($code === 6001) {
                return 'The price has moved past your slippage limit since the quote. Get a fresh quote or raise the limit.';
            }
            if ($code === 6024) {
                return 'Not enough of the input token in the wallet.';
            }
            if ($code === 6025) {
                return 'The wallet has no account for the token being sold, so it holds none of it.';
            }
            return 'Jupiter would reject this swap (code ' . $code . '). Get a fresh quote.';
        }
        if ($err === 'InsufficientFundsForRent' || (is_array($err) && isset($err['InsufficientFundsForRent']))) {
            return 'The wallet would drop below the SOL it must keep for rent.';
        }
        if (in_array($err, array('AccountNotFound', 'InvalidAccountForFee', 'InsufficientFundsForFee'), true)) {
            return 'This wallet has no SOL for the network fee yet. Send it the amount you want to trade plus about 0.01 SOL, then try again.';
        }
        if ($err === 'BlockhashNotFound') {
            return 'The transaction expired. Get a fresh quote.';
        }
        return 'The transaction would fail on chain' . ($failed ? ': ' . preg_replace('/^Program \S+ /', '', $failed) : '.');
    }

    /**
     * A take-profit ladder for selling $tokens of $mint: $n rungs from +$from to +$to above the live mid, each rung
     * capped at the largest sale that loses at most 1% (so it can fill close to its price).
     */
    public static function ladder($mint, $tokens, $n, $from, $to)
    {
        $t = Token::tolls($mint);
        if (empty($t['refPrice'])) {
            throw new UpstreamError('No live price for this token yet.');
        }
        $px = (float) $t['refPrice'];
        $tokens = (float) $tokens;
        $n = max(1, min(8, (int) $n));
        $from = max(0.0, min(5.0, (float) $from));
        $to = max($from, min(10.0, (float) $to));
        if ($tokens <= 0) {
            throw new UpstreamError('Enter how many tokens to sell.');
        }
        $p1 = isset($t['exit']['p1']['usd']) ? (float) $t['exit']['p1']['usd'] : null;
        $rungs = array();
        $per = $tokens / $n;
        for ($i = 0; $i < $n; $i++) {
            $up = $n === 1 ? $from : $from + ($to - $from) * $i / ($n - 1);
            $price = $px * (1 + $up);
            $usd = $per * $price;
            $loss = Token::lossAt(isset($t['exitPoints']) ? $t['exitPoints'] : array(), $per * $px);
            $rungs[] = array('rung' => $i + 1, 'above' => $up, 'price' => $price, 'tokens' => $per, 'usd' => $usd,
                'sellLossNow' => $loss, 'fitsExit' => $p1 === null ? null : $per * $px <= $p1, 'tooSmall' => $usd < 5);
        }
        return array('found' => true, 'mint' => $mint, 'mid' => $px, 'exit1' => isset($t['exit']['p1']) ? $t['exit']['p1'] : null, 'rungs' => $rungs, 'quotedAt' => $t['quotedAt']);
    }

    /** One rung as a Jupiter trigger (limit) order: sell $tokens of $mint for at least tokens x price in USDC. */
    public static function place($mint, $tokens, $price, $user)
    {
        if (!tt_is_address($mint) || !tt_is_address($user)) {
            throw new UpstreamError('Connect a wallet first.');
        }
        $info = Rpc::mintInfo($mint);
        if (empty($info['isMint'])) {
            throw new UpstreamError('That address is not a token mint.');
        }
        $mul = Rpc::multiplier($info);
        $making = Jup::intString((float) $tokens / $mul * pow(10, (int) $info['decimals']));
        $taking = Jup::intString((float) $tokens * (float) $price * 1e6);
        if ((float) $tokens * (float) $price < 5) {
            throw new UpstreamError('Jupiter limit orders start at $5. Make the rung larger.');
        }
        $r = self::jup(function () use ($mint, $user, $making, $taking) {
            return Http::postJson(Orders::trigger() . '/createOrder', array(
                'inputMint' => $mint, 'outputMint' => MINT_USDC, 'maker' => $user, 'payer' => $user,
                'params' => array('makingAmount' => $making, 'takingAmount' => $taking), 'computeUnitPrice' => 'auto',
            ), Jup::headers(), 20);
        });
        if (empty($r['transaction'])) {
            throw new UpstreamError('Jupiter did not create the order' . (isset($r['error']) ? ': ' . $r['error'] : '.'));
        }
        return array('transaction' => $r['transaction'], 'order' => isset($r['order']) ? $r['order'] : null, 'requestId' => isset($r['requestId']) ? $r['requestId'] : null);
    }

    /** A call to Jupiter's trigger API, inside the shared Jupiter allowance. */
    private static function jup($call)
    {
        Jup::$trade = true;
        try {
            return Jup::call($call);
        } catch (UpstreamError $e) {
            throw Jup::said($e, 'handle this limit order', 'Check the amount and price, then try again in a moment.');
        }
    }

    /** The wallet's open Jupiter limit orders. */
    public static function open($user)
    {
        if (!tt_is_address($user)) {
            throw new UpstreamError('Bad wallet address.');
        }
        $r = self::jup(function () use ($user) { return Http::getJson(Orders::trigger() . '/getTriggerOrders?user=' . $user . '&orderStatus=active', Jup::headers(), 15); });
        $out = array();
        $pick = function ($o, $keys) {
            foreach ($keys as $k) {
                if (isset($o[$k]) && $o[$k] !== '') {
                    return $o[$k];
                }
            }
            return null;
        };
        foreach ((isset($r['orders']) ? $r['orders'] : array()) as $o) {
            $c = $pick($o, array('createdAt', 'created_at'));
            $out[] = array(
                'order' => $pick($o, array('orderKey', 'order', 'id')),
                'inputMint' => $pick($o, array('inputMint')), 'outputMint' => $pick($o, array('outputMint')),
                // Amounts in token units as Jupiter reports them for display.
                'making' => tt_num($pick($o, array('remainingMakingAmount', 'makingAmount'))), 'taking' => tt_num($pick($o, array('remainingTakingAmount', 'takingAmount'))),
                'created' => is_numeric($c) ? (int) ($c > 1e12 ? $c / 1000 : $c) : ($c ? strtotime($c) : null),
            );
        }
        return array('orders' => $out);
    }

    /** A transaction that cancels one open order. */
    public static function cancel($order, $user)
    {
        if (!tt_is_address($order) || !tt_is_address($user)) {
            throw new UpstreamError('Bad order or wallet.');
        }
        $r = self::jup(function () use ($user, $order) { return Http::postJson(Orders::trigger() . '/cancelOrder', array('maker' => $user, 'order' => $order, 'computeUnitPrice' => 'auto'), Jup::headers(), 20); });
        if (empty($r['transaction'])) {
            throw new UpstreamError('Jupiter did not return a cancel transaction.');
        }
        return array('transaction' => $r['transaction']);
    }
}
