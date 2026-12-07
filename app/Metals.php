<?php
// Spot metal prices (gold, silver) from gold-api.com, free and keyless. Cached two minutes.

class Metals
{
    const GRAMS_PER_OZ = 31.1034768;

    /** @return array like Yahoo::quotes rows: price, session, time, extPrice, name */
    public static function spot($symbol)
    {
        $symbol = strtoupper($symbol);
        return Cache::remember('metal:' . $symbol, 120, function () use ($symbol) {
            $d = Http::getJson('https://api.gold-api.com/price/' . rawurlencode($symbol), array(), 10);
            if (!isset($d['price'])) {
                throw new UpstreamError('No spot price for ' . $symbol);
            }
            $t = isset($d['updatedAt']) ? strtotime($d['updatedAt']) : time();
            return array(
                'price' => (float) $d['price'],
                'prevClose' => null,
                'time' => $t,
                // Spot metals trade around the clock on weekdays; an old print means the market is shut.
                'session' => (time() - $t) < 3600 ? 'regular' : 'closed',
                'extPrice' => null,
                'extTime' => null,
                'exchange' => 'Spot, per troy ounce',
                'name' => isset($d['name']) ? $d['name'] : $symbol,
            );
        }, 86400);
    }

    /**
     * Which unit one token stands for: troy ounce, gram or kilogram, picked by the price ratio.
     * Returns array(unitLabel, ouncesPerToken) or null when no unit is within 10%.
     */
    public static function unit($tokenPrice, $spotPerOz)
    {
        if (!$tokenPrice || !$spotPerOz) {
            return null;
        }
        $units = array(
            array('1 troy ounce', 1.0),
            array('1 gram', 1 / self::GRAMS_PER_OZ),
            array('1 kilogram', 1000 / self::GRAMS_PER_OZ),
        );
        $best = null;
        foreach ($units as $u) {
            $gap = abs(log($tokenPrice / ($spotPerOz * $u[1])));
            if ($gap < log(1.10) && ($best === null || $gap < $best[2])) {
                $best = array($u[0], $u[1], $gap);
            }
        }
        return $best ? array($best[0], $best[1]) : null;
    }
}
