<?php
// Swap with the toll shown first: Jupiter quote, checked against CoinGecko's onchain price,
// with the round trip and the minimum received, then an unsigned transaction for the user's wallet.

class Swap
{
    public static $pay = array(MINT_SOL => array('SOL', 9), MINT_USDC => array('USDC', 6));

    /** Wallet units per raw unit: 1, or the Token-2022 scaled UI amount multiplier (stock tokens after dividends or splits). */
    public static function mul($mint)
    {
        return isset(self::$pay[$mint]) ? 1.0 : Rpc::multiplier(Rpc::mintInfo($mint));
    }

    public static function decimals($mint)
    {
        if (isset(self::$pay[$mint])) {
            return self::$pay[$mint][1];
        }
        $i = Rpc::mintInfo($mint);
        if (empty($i['isMint'])) {
            throw new UpstreamError('That address is not a token mint.');
        }
        return (int) $i['decimals'];
    }

    public static function prices($mints, $ttl = 30)
    {
        $mints = array_values(array_unique($mints));
        sort($mints);
        $d = CG::get('/onchain/simple/networks/solana/token_price/' . implode(',', $mints), array(), $ttl);
        $out = array();
        foreach ($mints as $m) {
            $out[$m] = tt_num(tt_get($d ? $d : array(), 'data.attributes.token_prices.' . $m));
        }
        if (array_key_exists(MINT_SOL, $out)) {
            $agg = self::solUsd();
            if ($agg) {
                $out[MINT_SOL] = $agg;
            }
        }
        return $out;
    }

    /**
     * SOL in dollars from CoinGecko's aggregated price. The on-chain price of wrapped SOL follows the pools
     * CoinGecko ranks first for it, and on 6 December 2026 those were thin MONERO/SOL pools with made-up reserves:
     * the on-chain price sat at $57.47 for over half an hour while SOL traded at $59.
     */
    public static function solUsd()
    {
        try {
            $d = CG::get('/simple/price', array('ids' => 'solana', 'vs_currencies' => 'usd'), 30);
            return tt_num(tt_get($d ? $d : array(), 'solana.usd'));
        } catch (Exception $e) {
            return null;
        }
    }

    public static function quote($side, $mint, $payMint, $amount, $slippageBps)
    {
        Jup::$trade = true;
        if (!tt_is_address($mint) || !isset(self::$pay[$payMint])) {
            throw new UpstreamError('Pick a token and pay with SOL or USDC.');
        }
        $amount = (float) $amount;
        if ($amount <= 0) {
            throw new UpstreamError('Enter an amount above zero.');
        }
        if ($mint === $payMint) {
            $sym = self::$pay[$payMint][0];
            throw new UpstreamError('You picked ' . $sym . ' on both sides. Pay with ' . ($payMint === MINT_SOL ? 'USDC' : 'SOL') . ' instead.');
        }
        $slippageBps = max(10, min(1000, (int) $slippageBps));
        $in = $side === 'sell' ? $mint : $payMint;
        $out = $side === 'sell' ? $payMint : $mint;
        $decIn = self::decimals($in);
        $decOut = self::decimals($out);
        // Amounts are in the units a wallet shows. For a scaled token that is the raw amount times its multiplier.
        $mulIn = self::mul($in);
        $mulOut = self::mul($out);
        $raw = Jup::intString($amount / $mulIn * pow(10, $decIn));
        $q = Jup::quote($in, $out, $raw, $slippageBps, 8);
        if (!$q['ok']) {
            throw new UpstreamError($q['error']);
        }
        $quote = $q['q'];
        $px = self::prices(array($in, $out));
        // A dollar stablecoin is worth a dollar here; its on-chain pool price wobbles by tenths of a percent.
        $stables = tt_stable_mints();
        foreach (array($in, $out) as $m) {
            if (isset($stables[$m])) {
                $px[$m] = 1.0;
            }
        }
        $outUi = (float) $quote['outAmount'] / pow(10, $decOut) * $mulOut;
        $minUi = (float) $quote['otherAmountThreshold'] / pow(10, $decOut) * $mulOut;
        // Sell straight back: what this round trip would cost right now.
        $back = Jup::quote($out, $in, $quote['outAmount'], $slippageBps, 8);
        $backUi = $back['ok'] ? (float) $back['q']['outAmount'] / pow(10, $decIn) * $mulIn : null;
        $roundTrip = $backUi !== null ? 1 - $backUi / $amount : null;
        // Toll of this one swap, against the live midpoint of the two quotes taken in the same second:
        // if each leg costs c, the round trip returns (1 - c)^2, so c = 1 - sqrt(return).
        // A cached price can lag a moving market by a percent; the midpoint cannot.
        $leg = $roundTrip !== null ? max(0.0, 1 - sqrt(max(0.0, 1 - $roundTrip))) : null;
        $fairOut = $leg !== null ? $outUi / (1 - $leg) : null;
        // CoinGecko prices a scaled token per raw unit for some issuers and per wallet unit for others, so for those
        // tokens the dollar side comes from SOL or USDC and the token's unit price from the live midpoint instead.
        $scaled = abs($mulIn - 1) > 1e-9 || abs($mulOut - 1) > 1e-9;
        if ($scaled && $leg !== null) {
            if ($side === 'buy' && $px[$in]) {
                $px[$out] = $amount * $px[$in] / $fairOut;
            } elseif ($side === 'sell' && $px[$out]) {
                $px[$in] = $outUi * $px[$out] / ($amount * (1 - $leg));
            }
        }
        $inUsd = $px[$in] ? $amount * $px[$in] : null;
        $outUsd = $px[$out] ? $outUi * $px[$out] : null;
        $outPx = $px[$out];
        return array(
            'quote' => $quote,
            'side' => $side,
            'in' => array('mint' => $in, 'amount' => $amount, 'usd' => $inUsd, 'priceUsd' => $px[$in]),
            'out' => array('mint' => $out, 'amount' => $outUi, 'min' => $minUi, 'usd' => $outUsd, 'priceUsd' => $outPx, 'fair' => $fairOut),
            'tollPct' => $leg,
            'tollUsd' => ($leg !== null && $fairOut !== null && $outPx) ? ($fairOut - $outUi) * $outPx : null,
            'vsCoinGecko' => ($inUsd && $outUsd && !$scaled) ? 1 - $outUsd / $inUsd : null,
            'multiplier' => $side === 'buy' ? $mulOut : $mulIn,
            'vsMarket' => ($inUsd && $outUsd) ? 1 - $outUsd / $inUsd : null,
            'impact' => tt_num($quote['priceImpactPct']),
            'route' => Jup::routeLabel($quote),
            'slippageBps' => $slippageBps,
            // Worst case: the gap between the fair amount at the live midpoint and the minimum you accept.
            'worstCaseUsd' => ($fairOut !== null && $outPx) ? ($fairOut - $minUi) * $outPx : null,
            'roundTrip' => $roundTrip,
            'cannotSellBack' => !$back['ok'],
            'quotedAt' => Jup::oldest(array($q, $back)),
        );
    }

    public static function build($quote, $user, $protect = false)
    {
        Jup::$trade = true;
        if (!tt_is_address($user)) {
            throw new UpstreamError('Connect a wallet first.');
        }
        if (!is_array($quote) || empty($quote['inputMint']) || empty($quote['outAmount'])) {
            throw new UpstreamError('Get a fresh quote first.');
        }
        $tip = $protect ? Jito::tip() : null;
        try {
            $r = Jup::swap($quote, $user, $tip ? $tip['lamports'] : null);
        } catch (UpstreamError $e) {
            throw Jup::said($e, 'build this swap');
        }
        if (empty($r['swapTransaction'])) {
            throw new UpstreamError('Jupiter did not return a transaction. Get a fresh quote and try again.');
        }
        return array(
            'transaction' => $r['swapTransaction'],
            'lastValidBlockHeight' => isset($r['lastValidBlockHeight']) ? $r['lastValidBlockHeight'] : null,
            'priorityLamports' => isset($r['prioritizationFeeLamports']) ? $r['prioritizationFeeLamports'] : null,
            'protected' => (bool) $tip,
            'jitoTipLamports' => $tip ? $tip['lamports'] : null,
        );
    }

    /**
     * Sends a transaction the browser already signed (the Tolltale wallet signs in the page; the key never comes
     * here). Preflight runs first, so a transaction that would fail is refused with the node's reason.
     */
    public static function send($tx, $protected = false)
    {
        if (!is_string($tx) || strlen($tx) < 100 || !preg_match('#^[A-Za-z0-9+/=]+$#', $tx)) {
            throw new UpstreamError('No signed transaction to send.');
        }
        $why = self::unsigned($tx);
        if ($why !== null) {
            throw new UpstreamError($why);
        }
        if ($protected) {
            // Jito skips preflight, so check here first: a refusal then comes with the reason in plain words.
            try {
                $sim = Rpc::call('simulateTransaction', array($tx, array('encoding' => 'base64', 'sigVerify' => true, 'commitment' => 'processed')), 25);
            } catch (Exception $e) {
                throw new UpstreamError('Solana refused the transaction: ' . self::sendReason($e->getMessage(), Rpc::$lastError));
            }
            $err = tt_get($sim, 'value.err');
            if ($err !== null) {
                throw new UpstreamError('Solana refused the transaction: ' . self::sendReason('simulation failed', array('data' => array('err' => $err, 'logs' => tt_get($sim, 'value.logs', array())))));
            }
            return array('signature' => Jito::send($tx), 'via' => 'jito');
        }
        try {
            $sig = Rpc::call('sendTransaction', array($tx, array('encoding' => 'base64', 'preflightCommitment' => 'processed', 'maxRetries' => 3)), 25);
        } catch (Exception $e) {
            // Sent before (a wallet that reported an error after sending, or a second tap): it is already on chain, so
            // answer with its signature and let the page follow it, instead of an error over a trade that went through.
            if (self::alreadySent($e->getMessage(), Rpc::$lastError)) {
                return array('signature' => self::firstSignature($tx), 'already' => true);
            }
            throw new UpstreamError('Solana refused the transaction: ' . self::sendReason($e->getMessage(), Rpc::$lastError));
        }
        if (!is_string($sig) || strlen($sig) < 60) {
            throw new UpstreamError('Solana did not return a signature.');
        }
        return array('signature' => $sig);
    }

    /**
     * Checks every required signature against its signer's key. An unsigned transaction is refused here: some
     * nodes accept one and answer with a signature of zeros that never lands, which would leave the page waiting.
     * Returns the reason in plain words, or null when every signature is in place.
     */
    public static function unsigned($b64)
    {
        $tx = base64_decode($b64, true);
        if ($tx === false || strlen($tx) < 70) {
            return 'The transaction is not readable.';
        }
        list($nsig, $at) = self::shortvec($tx, 0);
        $msgAt = $at + 64 * $nsig;
        if ($nsig < 1 || strlen($tx) <= $msgAt + 4) {
            return 'The transaction is not readable.';
        }
        $msg = substr($tx, $msgAt);
        $p = (ord($msg[0]) & 0x80) ? 1 : 0;
        $required = ord($msg[$p]);
        list($nkeys, $keysAt) = self::shortvec($msg, $p + 3);
        if ($required < 1 || $required > $nsig || $required > $nkeys || strlen($msg) < $keysAt + 32 * $required) {
            return 'The transaction is not readable.';
        }
        for ($i = 0; $i < $required; $i++) {
            $sig = substr($tx, $at + 64 * $i, 64);
            if ($sig === str_repeat("\0", 64)) {
                return 'The transaction is not signed yet. Approve it in your wallet, then send it.';
            }
            if (function_exists('sodium_crypto_sign_verify_detached') && !sodium_crypto_sign_verify_detached($sig, $msg, substr($msg, $keysAt + 32 * $i, 32))) {
                return 'The signature does not match the wallet in this transaction. Sign it again in your wallet.';
            }
        }
        return null;
    }

    /** Whether a refused send means the same transaction is already on chain. */
    private static function alreadySent($msg, $err)
    {
        $all = $msg . ' ' . json_encode(is_array($err) ? $err : array());
        return stripos($all, 'AlreadyProcessed') !== false || stripos($all, 'already been processed') !== false;
    }

    /** The transaction's first signature in base58: its id on Solana. */
    public static function firstSignature($b64)
    {
        $tx = base64_decode($b64, true);
        list(, $at) = self::shortvec((string) $tx, 0);
        return Sol::b58encode(substr((string) $tx, $at, 64));
    }

    /** Solana's compact length prefix: the value and the offset after it. */
    private static function shortvec($s, $o)
    {
        $v = 0;
        for ($i = 0; $i < 3 && $o + $i < strlen($s); $i++) {
            $b = ord($s[$o + $i]);
            $v |= ($b & 0x7f) << (7 * $i);
            if (!($b & 0x80)) {
                return array($v, $o + $i + 1);
            }
        }
        return array($v, $o + 3);
    }

    /** Turns a refused sendTransaction into one plain sentence, using the preflight error and logs when Solana gives them. */
    private static function sendReason($msg, $err)
    {
        $data = is_array($err) && isset($err['data']) && is_array($err['data']) ? $err['data'] : array();
        $code = isset($data['err']) ? json_encode($data['err']) : '';
        $logs = isset($data['logs']) && is_array($data['logs']) ? implode(' ', $data['logs']) : '';
        $all = $msg . ' ' . $code . ' ' . $logs;
        if (stripos($all, 'AccountNotFound') !== false || stripos($all, 'no record of a prior credit') !== false || stripos($all, 'InvalidAccountForFee') !== false) {
            return 'this wallet has no SOL yet. Send it a little SOL (for the trade and about 0.01 SOL for fees), then try again.';
        }
        if (stripos($all, 'InsufficientFunds') !== false || stripos($all, 'insufficient lamports') !== false || stripos($all, 'insufficient funds') !== false) {
            return 'not enough SOL or tokens in the wallet for this trade and its fees.';
        }
        if (stripos($all, 'AlreadyProcessed') !== false || stripos($all, 'already been processed') !== false) {
            return 'this exact transaction was already sent and went through. Check your wallet before sending again.';
        }
        if (stripos($all, 'BlockhashNotFound') !== false || stripos($all, 'blockhash') !== false) {
            return 'the transaction expired before it was sent. Get a fresh quote.';
        }
        if (stripos($all, 'SlippageToleranceExceeded') !== false || stripos($all, '"Custom":6001') !== false) {
            return 'the price moved past your slippage limit. Get a fresh quote, or raise the limit a little.';
        }
        if (stripos($all, 'signature verification') !== false) {
            return 'the signature did not match this wallet.';
        }
        return trim(preg_replace('/^Solana RPC:\s*/', '', $msg) . ($code !== '' ? ' (' . substr($code, 0, 160) . ')' : ''));
    }

    /** Confirmation status, and once confirmed, what actually moved in the wallet. */
    public static function status($sig, $wallet)
    {
        if (!preg_match('/^[1-9A-HJ-NP-Za-km-z]{60,100}$/', $sig) || !tt_is_address($wallet)) {
            throw new UpstreamError('Bad signature or wallet.');
        }
        $st = Rpc::call('getSignatureStatuses', array(array($sig), array('searchTransactionHistory' => true)));
        $s = isset($st['value'][0]) ? $st['value'][0] : null;
        if (!$s) {
            return array('state' => 'pending');
        }
        if (!empty($s['err'])) {
            $logs = array();
            try {
                $ft = Rpc::call('getTransaction', array($sig, array('encoding' => 'json', 'maxSupportedTransactionVersion' => 1, 'commitment' => 'confirmed')));
                $logs = (array) tt_get($ft ? $ft : array(), 'meta.logMessages', array());
            } catch (Exception $e) {
                $logs = array();
            }
            return array('state' => 'failed', 'error' => is_string($s['err']) ? $s['err'] : json_encode($s['err']),
                'explain' => Orders::explain($s['err'], $logs));
        }
        $level = isset($s['confirmationStatus']) ? $s['confirmationStatus'] : 'processed';
        if ($level === 'processed') {
            return array('state' => 'pending');
        }
        $tx = Rpc::call('getTransaction', array($sig, array('encoding' => 'jsonParsed', 'maxSupportedTransactionVersion' => 1, 'commitment' => 'confirmed')));
        if (!$tx) {
            return array('state' => 'confirmed', 'changes' => null);
        }
        $changes = array();
        foreach (array('preTokenBalances' => -1, 'postTokenBalances' => 1) as $k => $sign) {
            foreach (tt_get($tx, 'meta.' . $k, array()) as $b) {
                if (!isset($b['owner']) || $b['owner'] !== $wallet) {
                    continue;
                }
                $m = $b['mint'];
                // From the raw amount and decimals, times the multiplier: the same wallet units as the quote,
                // whichever way the RPC node renders scaled amounts.
                $ui = (float) tt_get($b, 'uiTokenAmount.amount', 0) / pow(10, (int) tt_get($b, 'uiTokenAmount.decimals', 0)) * self::mul($m);
                $changes[$m] = (isset($changes[$m]) ? $changes[$m] : 0) + $sign * $ui;
            }
        }
        $keys = tt_get($tx, 'transaction.message.accountKeys', array());
        $sol = 0.0;
        foreach ($keys as $i => $k) {
            $pk = is_array($k) ? $k['pubkey'] : $k;
            if ($pk === $wallet) {
                $sol = ($tx['meta']['postBalances'][$i] - $tx['meta']['preBalances'][$i]) / 1e9;
            }
        }
        $fee = (int) tt_get($tx, 'meta.fee', 0);
        $changes['SOL'] = $sol;
        return array('state' => $level, 'changes' => $changes, 'feeSol' => $fee / 1e9, 'slot' => isset($tx['slot']) ? $tx['slot'] : null);
    }
}
