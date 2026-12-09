<?php
// Solana JSON-RPC: mint inspection, address type, transaction fees and status.

class Rpc
{
    const TOKEN = 'TokenkegQfeZyiNwAJbNbGKPFXCWuBvf9Ss623VQ5DA';
    const TOKEN22 = 'TokenzQdBNbLqP5VEhdkAS6EPFLC1PHnBqCXEpPxuEb';

    public static function url()
    {
        return tt_env('SOLANA_RPC_URL', 'https://api.mainnet-beta.solana.com');
    }

    /** The full error object of the last failed call (message, code and data such as err and logs). */
    public static $lastError = null;

    public static function call($method, $params, $timeout = 12)
    {
        // The node is shared by the whole site (and its free plans are small): each web read counts for the visitor.
        Limit::take('rpc');
        self::$lastError = null;
        for ($try = 0; ; $try++) {
            try {
                $d = Http::postJson(self::url(), array('jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params), array(), $timeout);
                break;
            } catch (UpstreamError $e) {
                if ($e->status !== 429) {
                    throw $e;
                }
                if ($try >= 2) {
                    throw new UpstreamError('The Solana node is busy right now. Try again in a few seconds.', 429);
                }
                usleep(1000000 * ($try + 1));
            }
        }
        if (isset($d['error'])) {
            self::$lastError = $d['error'];
            throw new UpstreamError('Solana RPC: ' . tt_get($d, 'error.message', 'error'));
        }
        return isset($d['result']) ? $d['result'] : null;
    }

    /** Parallel single calls. $calls: key => array(method, params). Returns key => result or null. */
    public static function many($calls, $concurrency = 4)
    {
        Limit::take('rpc', count($calls));
        $reqs = array();
        foreach ($calls as $k => $c) {
            $reqs[$k] = array(
                'url' => self::url(),
                'headers' => array('Content-Type: application/json'),
                'body' => json_encode(array('jsonrpc' => '2.0', 'id' => 1, 'method' => $c[0], 'params' => $c[1])),
                'timeout' => 15,
            );
        }
        $res = Http::multi($reqs, $concurrency);
        $out = array();
        foreach ($calls as $k => $c) {
            $d = isset($res[$k]) ? json_decode($res[$k][1], true) : null;
            $out[$k] = is_array($d) && isset($d['result']) ? $d['result'] : null;
        }
        return $out;
    }

    /** Mint facts read straight from the chain. Cached 10 minutes. */
    public static function mintInfo($mint)
    {
        return self::current(Cache::remember('rpc:mint:' . $mint, 600, function () use ($mint) {
            $r = Rpc::call('getAccountInfo', array($mint, array('encoding' => 'jsonParsed')));
            return Rpc::parseMint(isset($r['value']) ? $r['value'] : null);
        }));
    }

    /**
     * The multiplier in force now. The cached mint keeps both multipliers and the switch time, so a split or a
     * dividend that takes effect while the mint sits in the cache is picked up on the next read.
     */
    public static function current($info)
    {
        if (is_array($info) && isset($info['ext']['scaledUiAmount']['next'])) {
            $s = $info['ext']['scaledUiAmount'];
            $info['ext']['scaledUiAmount']['multiplier'] = $s['at'] && time() >= $s['at'] ? $s['next'] : $s['base'];
        }
        return $info;
    }

    /** Wallet units per raw token unit (1 for every mint without the scaled UI amount extension). */
    public static function multiplier($info)
    {
        $m = is_array($info) ? tt_get($info, 'ext.scaledUiAmount.multiplier') : null;
        return $m && $m > 0 ? (float) $m : 1.0;
    }

    /** Many mints in one getMultipleAccounts call (up to 100). mint => info. */
    public static function mintsInfo($mints)
    {
        $out = array();
        $need = array();
        foreach ($mints as $m) {
            $hit = Cache::get('rpc:mint:' . $m, 600);
            if ($hit !== null) {
                $out[$m] = self::current($hit);
            } else {
                $need[] = $m;
            }
        }
        foreach (array_chunk($need, 100) as $chunk) {
            try {
                $r = Rpc::call('getMultipleAccounts', array($chunk, array('encoding' => 'jsonParsed')), 15);
            } catch (Exception $e) {
                continue;
            }
            foreach ($chunk as $i => $m) {
                $v = isset($r['value'][$i]) ? $r['value'][$i] : null;
                $info = Rpc::parseMint($v);
                Cache::put('rpc:mint:' . $m, $info);
                $out[$m] = $info;
            }
        }
        return $out;
    }

    /** Mint account (jsonParsed) to the facts Tolltale uses: authorities, decimals, Token-2022 extensions. */
    public static function parseMint($v)
    {
        if (!$v || tt_get($v, 'data.parsed.type') !== 'mint') {
            return array('isMint' => false, 'owner' => $v ? $v['owner'] : null);
        }
        $info = tt_get($v, 'data.parsed.info', array());
        $ext = array();
        $now = time();
        foreach ((isset($info['extensions']) ? $info['extensions'] : array()) as $e) {
            $name = $e['extension'];
            $st = isset($e['state']) ? $e['state'] : array();
            if ($name === 'scaledUiAmountConfig') {
                $base = (float) $st['multiplier'];
                $next = isset($st['newMultiplier']) ? (float) $st['newMultiplier'] : $base;
                $at = !empty($st['newMultiplierEffectiveTimestamp']) ? (int) $st['newMultiplierEffectiveTimestamp'] : 0;
                $ext['scaledUiAmount'] = array('multiplier' => $at && $now >= $at ? $next : $base, 'base' => $base, 'next' => $next, 'at' => $at);
            } elseif ($name === 'transferFeeConfig') {
                $fee = isset($st['newerTransferFee']) ? $st['newerTransferFee'] : (isset($st['olderTransferFee']) ? $st['olderTransferFee'] : array());
                $ext['transferFee'] = array('bps' => (int) tt_get($fee, 'transferFeeBasisPoints', 0));
            } elseif ($name === 'permanentDelegate') {
                $ext['permanentDelegate'] = array('delegate' => isset($st['delegate']) ? $st['delegate'] : null);
            } elseif ($name === 'transferHook') {
                $ext['transferHook'] = array('programId' => isset($st['programId']) ? $st['programId'] : null);
            } elseif ($name === 'pausableConfig') {
                $ext['pausable'] = array('paused' => !empty($st['paused']));
            } elseif ($name === 'defaultAccountState') {
                $ext['defaultAccountState'] = array('state' => isset($st['accountState']) ? $st['accountState'] : null);
            } elseif ($name === 'nonTransferable') {
                $ext['nonTransferable'] = true;
            } elseif ($name === 'tokenMetadata') {
                $ext['metadata'] = array('name' => isset($st['name']) ? $st['name'] : null, 'symbol' => isset($st['symbol']) ? $st['symbol'] : null);
            }
        }
        return array(
            'isMint' => true,
            'program' => $v['owner'] === Rpc::TOKEN22 ? 'token-2022' : 'token',
            'decimals' => (int) $info['decimals'],
            'supply' => $info['supply'],
            'mintAuthority' => isset($info['mintAuthority']) ? $info['mintAuthority'] : null,
            'freezeAuthority' => isset($info['freezeAuthority']) ? $info['freezeAuthority'] : null,
            'ext' => $ext,
        );
    }

    /** 'token' for a mint, 'wallet' for a system account or unknown address, 'program' for executables. */
    public static function addressType($addr)
    {
        return Cache::remember('rpc:type:' . $addr, 3600, function () use ($addr) {
            $r = Rpc::call('getAccountInfo', array($addr, array('encoding' => 'jsonParsed')));
            $v = isset($r['value']) ? $r['value'] : null;
            if (!$v) {
                return 'wallet';
            }
            if (!empty($v['executable'])) {
                return 'program';
            }
            if (($v['owner'] === Rpc::TOKEN || $v['owner'] === Rpc::TOKEN22) && tt_get($v, 'data.parsed.type') === 'mint') {
                return 'token';
            }
            return 'wallet';
        });
    }
}
