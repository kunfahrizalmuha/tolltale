<?php
// Daily cap on CoinGecko calls made by this app (cache hits are free).

class Budget
{
    private static function file()
    {
        return TT_DATA . '/usage-' . gmdate('Y-m-d') . '.json';
    }

    public static function cap()
    {
        return max(100, (int) tt_env('TT_DAILY_CALLS', '6000'));
    }

    public static function used()
    {
        $d = json_decode((string) @file_get_contents(self::file()), true);
        return is_array($d) && isset($d['calls']) ? (int) $d['calls'] : 0;
    }

    /** Calls made today, by endpoint (addresses and ids folded into placeholders). */
    public static function byEndpoint()
    {
        $d = json_decode((string) @file_get_contents(self::file()), true);
        return is_array($d) && isset($d['by']) && is_array($d['by']) ? $d['by'] : array();
    }

    /** '/onchain/networks/solana/tokens/JUP.../info' => '/onchain/networks/solana/tokens/{address}/info' */
    public static function label($path)
    {
        $path = preg_replace('#/[1-9A-HJ-NP-Za-km-z]{32,44}(?:,[1-9A-HJ-NP-Za-km-z]{32,44})*#', '/{address}', $path);
        $path = preg_replace('#^/(coins|rwas|exchanges|derivatives/exchanges|companies/public_treasury|nfts)/(?!markets$|list|categories|top_gainers_losers|megafilter|\{)[^/]+#', '/$1/{id}', $path);
        $path = preg_replace('#^/onchain/categories/[^/]+/pools#', '/onchain/categories/{id}/pools', $path);
        return $path;
    }

    /** Calls kept back from web traffic each day for the warm job and the Telegram alerts (10% of the cap by default). */
    public static function reserve()
    {
        return max(0, (int) tt_env('TT_RESERVE_CALLS', (string) (int) round(self::cap() * 0.1)));
    }

    public static function take($n = 1, $label = null)
    {
        // A visitor's own share first, so no one visitor can spend what the whole site shares.
        Limit::take('cg', $n);
        Limit::take('cgday', $n);
        $f = self::file();
        $fp = @fopen($f, 'c+');
        if (!$fp) {
            return;
        }
        flock($fp, LOCK_EX);
        $raw = stream_get_contents($fp);
        $d = json_decode($raw ? $raw : '{}', true);
        if (!is_array($d)) {
            $d = array();
        }
        $calls = isset($d['calls']) ? (int) $d['calls'] : 0;
        if ($calls + $n > self::cap() - (Limit::web() ? self::reserve() : 0)) {
            flock($fp, LOCK_UN);
            fclose($fp);
            throw new BudgetError('Tolltale has used today\'s CoinGecko data budget. Cached results still load; new lookups resume at 00:00 UTC.');
        }
        $d['calls'] = $calls + $n;
        if ($label !== null) {
            if (!isset($d['by']) || !is_array($d['by'])) {
                $d['by'] = array();
            }
            $d['by'][$label] = (isset($d['by'][$label]) ? $d['by'][$label] : 0) + $n;
        }
        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, json_encode($d));
        fflush($fp);
        flock($fp, LOCK_UN);
        fclose($fp);
    }
}
