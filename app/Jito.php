<?php
/**
 * Private sending through Jito's block engine. A swap built with a Jito tip and sent with bundleOnly=true goes to
 * the block engine instead of the public path to the validator, lands whole or not at all (a failed swap costs
 * nothing), and Jito applies its MEV protection to it. A tight slippage limit is still the main defence.
 */
class Jito
{
    const ENGINE = 'https://mainnet.block-engine.jito.wtf';
    const MIN_TIP = 1000;      // lamports; Jito's minimum for bundles
    const MAX_TIP = 200000;    // lamports (0.0002 SOL): above this the tip costs more than most sandwiches would

    /** The tip to pay: the larger of the 75th percentile of landed tips and the 50th percentile average, in lamports. */
    public static function tip()
    {
        return Cache::remember('jito:tip', 20, function () {
            $d = Http::getJson('https://bundles.jito.wtf/api/v1/bundles/tip_floor', array(), 10);
            $row = is_array($d) && isset($d[0]) ? $d[0] : null;
            $p75 = $row ? tt_num(tt_get($row, 'landed_tips_75th_percentile')) : null;
            $ema = $row ? tt_num(tt_get($row, 'ema_landed_tips_50th_percentile')) : null;
            $sol = max($p75 ?: 0, $ema ?: 0);
            $lamports = (int) round(min(self::MAX_TIP, max(self::MIN_TIP, $sol * 1e9)));
            return array('lamports' => $lamports, 'p75Sol' => $p75, 'ema50Sol' => $ema, 'capped' => $sol * 1e9 > self::MAX_TIP, 'measuredAt' => $row ? $row['time'] : null, 'updated' => time());
        }, 900);
    }

    /** Sends a signed transaction as a single-transaction bundle and returns its signature. */
    public static function send($tx)
    {
        try {
            $d = Http::postJson(self::ENGINE . '/api/v1/transactions?bundleOnly=true', array('jsonrpc' => '2.0', 'id' => 1, 'method' => 'sendTransaction',
                'params' => array($tx, array('encoding' => 'base64'))), array(), 20);
        } catch (UpstreamError $e) {
            $m = $e->getMessage();
            $j = json_decode($m, true);
            throw new UpstreamError('Jito refused the transaction: ' . (is_array($j) && isset($j['message']) ? $j['message'] : $m) . ($e->getCode() == 429 ? ' Jito allows one send a second; try again.' : ''));
        }
        if (isset($d['error'])) {
            throw new UpstreamError('Jito refused the transaction: ' . tt_get($d, 'error.message', 'unknown error'));
        }
        $sig = isset($d['result']) ? $d['result'] : null;
        if (!is_string($sig) || strlen($sig) < 60) {
            throw new UpstreamError('Jito did not return a signature.');
        }
        return $sig;
    }
}
