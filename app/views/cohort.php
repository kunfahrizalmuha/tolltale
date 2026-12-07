<div class="wrap">
  <section class="intro">
    <h1>Backtest a launch rule on every pool, dead ones included</h1>
    <p class="lede">Most backtests only see tokens that survived. This one takes every pool a launchpad created in a 12 hour window, including the ones that died, buys by your rule and sells on schedule. A pool with no trades left at your exit counts as a total loss, because nobody could have sold it.</p>
  </section>
  <section class="panel" aria-labelledby="co-h">
    <div class="panel-head"><?= View::h2('co-h', 'pulse', 'Rule') ?></div>
    <form class="rule-form" data-cohort novalidate>
      <label>Launchpad or DEX<select data-in="dex"><?php foreach (Lab::$cohortDexes as $k => $v): ?><option value="<?= h($k) ?>"><?= h($v) ?></option><?php endforeach; ?></select></label>
      <label>Launched<select data-in="days"><option value="3">3 days ago</option><option value="7" selected>7 days ago</option><option value="14">14 days ago</option><option value="30">30 days ago</option></select></label>
      <label>Buy after<select data-in="entry"><option value="1" selected>1 hour</option><option value="6">6 hours</option><option value="24">24 hours</option></select></label>
      <label>Only if it traded by then at least ($)<input type="number" inputmode="decimal" min="0" step="1000" value="10000" data-in="minVol"></label>
      <label>Sell after<select data-in="hold"><option value="6">6 hours</option><option value="24" selected>24 hours</option><option value="72">72 hours</option></select></label>
      <label>Fee per side (%)<input type="number" inputmode="decimal" min="0" max="5" step="0.05" value="0.25" data-in="fee"></label>
      <label>Slippage per side (%)<input type="number" inputmode="decimal" min="0" max="20" step="0.5" value="1" data-in="slip"></label>
      <button class="btn btn-toll" type="submit" data-co-btn>Run the cohort</button>
    </form>
  </section>
  <div class="sumcards" data-co-cards hidden></div>
  <section class="panel" aria-labelledby="cor-h">
    <div class="panel-head"><?= View::h2('cor-h', 'journal', 'Every pool in the cohort') ?><span class="muted small" data-co-scope></span></div>
    <div data-co-out><p class="muted">Pick a rule and run it. The first run of a new rule reads up to 40 pools and takes 10 to 30 seconds; repeats are instant.</p></div>
    <?= View::info('How the cohort is built', '<p>Pools come from CoinGecko\'s megafilter, sorted by creation time, for the chosen DEX and a 12 hour window N days ago; the megafilter keeps pools that have since died. For each pool Tolltale reads its hourly candles from creation. Entry is the open of the first hour with trades after your delay, exit the open of the hour your holding period ends. A pool with no trades in the six hours before the exit is dead: that trade counts as minus 100%.</p><p>Fees and slippage are assumptions you set, applied on both sides, and shown next to every result. Survival counts every launched pool, not only the ones your rule bought.</p>', 'info') ?>
  </section>
</div>
