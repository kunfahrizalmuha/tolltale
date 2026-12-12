<?php
// Solana Actions (Blinks): a toll check for any token, with a guarded buy button anyone can sign.

class Actions
{
    const CHAIN = 'solana:5eykt4UsFv8P8NJdTREpY1vzqKqZKvdp';

    public static function headers()
    {
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: GET,POST,PUT,OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, Authorization, Content-Encoding, Accept-Encoding, X-Action-Version, X-Blockchain-Ids');
        header('Access-Control-Expose-Headers: X-Action-Version, X-Blockchain-Ids');
        header('X-Action-Version: 2.4');
        header('X-Blockchain-Ids: ' . self::CHAIN);
    }

    public static function rules()
    {
        self::headers();
        tt_json(array('rules' => array(
            array('pathPattern' => '/token/*', 'apiPath' => '/api/actions/toll/*'),
            array('pathPattern' => '/api/actions/**', 'apiPath' => '/api/actions/**'),
        )));
    }

    private static function pct($v)
    {
        // A round trip that returned slightly more than it cost (routing in that second) reads as 0%, as on the site.
        return $v === null ? 'n/a' : rtrim(rtrim(number_format(max(0, $v) * 100, 2), '0'), '.') . '%';
    }

    public static function get($mint)
    {
        self::headers();
        $ov = Token::overview($mint);
        if (empty($ov['found'])) {
            tt_json(array('message' => 'GeckoTerminal does not track this token on Solana.'), 404);
        }
        $t = $ov['token'];
        $tolls = Token::tolls($mint);
        $by = array();
        foreach (isset($tolls['rows']) ? $tolls['rows'] : array() as $r) {
            $by[$r['usd']] = $r;
        }
        $parts = array();
        foreach (array(100, 1000, 10000) as $usd) {
            if (isset($by[$usd]) && $by[$usd]['ok']) {
                $parts[] = '$' . number_format($usd) . ' costs ' . self::pct($by[$usd]['roundTrip']);
            }
        }
        $desc = 'Round trip on Solana right now: ' . ($parts ? implode(', ', $parts) : 'no full route') . '.';
        if (!empty($tolls['exit']['p3'])) {
            $e = $tolls['exit']['p3'];
            $desc .= ' Largest sell under 3% loss: ' . ($e['bound'] === 'above' ? 'more than ' : ($e['bound'] === 'below' ? 'under ' : '')) . '$' . number_format($e['usd']) . '.';
        }
        $fails = array();
        foreach ($ov['flags'] as $f) {
            if ($f['level'] === 'fail') {
                $fails[] = $f['title'];
            }
        }
        if ($fails) {
            $desc .= ' Red flags: ' . implode('; ', array_slice($fails, 0, 3)) . '.';
        }
        $desc .= ' Data: CoinGecko, GeckoTerminal and Jupiter.';
        $base = '/api/actions/toll/' . $mint;
        $resp = array(
            'type' => 'action',
            'icon' => tt_abs_url('/assets/brand/tolltale-icon-512.png'),
            'title' => $t['symbol'] . ' toll check by Tolltale',
            'description' => $desc,
            'label' => 'Buy',
            'links' => array('actions' => array(
                array('type' => 'transaction', 'label' => 'Buy $10', 'href' => $base . '?usd=10'),
                array('type' => 'transaction', 'label' => 'Buy $50', 'href' => $base . '?usd=50'),
                array('type' => 'transaction', 'label' => 'Buy', 'href' => $base . '?usd={amount}', 'parameters' => array(
                    array('name' => 'amount', 'label' => 'Amount in USD (paid in SOL)', 'type' => 'number', 'required' => true, 'min' => 1, 'max' => 5000),
                )),
            )),
        );
        if (!empty($tolls['cannotSell'])) {
            $resp['disabled'] = true;
            $resp['error'] = array('message' => 'Jupiter found no way to sell this token. Tolltale will not build a buy for it.');
        }
        tt_json($resp);
    }

    public static function post($mint)
    {
        self::headers();
        Jup::$trade = true;
        $body = json_decode((string) file_get_contents('php://input'), true);
        $account = is_array($body) && isset($body['account']) ? $body['account'] : '';
        if (!tt_is_address($account)) {
            tt_json(array('message' => 'Missing or invalid account.'), 400);
        }
        $usd = isset($_GET['usd']) ? (float) $_GET['usd'] : 0;
        if ($usd < 1 || $usd > 5000) {
            tt_json(array('message' => 'Pick an amount between $1 and $5,000.'), 400);
        }
        $tolls = Token::tolls($mint);
        if (empty($tolls['found'])) {
            tt_json(array('message' => 'GeckoTerminal does not track this token on Solana.'), 404);
        }
        if (!empty($tolls['cannotSell'])) {
            tt_json(array('message' => 'Jupiter found no way to sell this token, so this buy is blocked.'), 422);
        }
        $px = Swap::prices(array(MINT_SOL));
        if (!$px[MINT_SOL]) {
            tt_json(array('message' => 'SOL price is unavailable right now. Try again in a minute.'), 503);
        }
        $lamports = Jup::intString($usd / $px[MINT_SOL] * 1e9);
        // Slippage limit from the measured round trip at the nearest size, between 0.5% and 3%.
        $rt = null;
        foreach (isset($tolls['rows']) ? $tolls['rows'] : array() as $r) {
            if ($r['ok'] && $r['usd'] >= $usd) {
                $rt = $r['roundTrip'];
                break;
            }
        }
        $slip = (int) max(50, min(300, ceil(($rt !== null ? $rt / 2 : 0.01) * 10000) + 50));
        $q = Jup::quote(MINT_SOL, $mint, $lamports, $slip, 5);
        if (!$q['ok']) {
            tt_json(array('message' => $q['error']), 422);
        }
        $impact = (float) tt_num($q['q']['priceImpactPct']);
        if ($impact > 0.05) {
            tt_json(array('message' => 'This size moves the price ' . self::pct($impact) . '. Tolltale blocks buys above 5% impact. Try a smaller amount.'), 422);
        }
        try {
            $tx = Jup::swap($q['q'], $account);
        } catch (Exception $e) {
            tt_json(array('message' => 'Jupiter could not build the swap: ' . $e->getMessage()), 502);
        }
        tt_json(array(
            'type' => 'transaction',
            'transaction' => $tx['swapTransaction'],
            'message' => 'Price impact ' . self::pct($impact) . ', slippage limit ' . self::pct($slip / 10000) . ($rt !== null ? ', round trip at this size ' . self::pct($rt) : '') . '.',
        ));
    }
}
