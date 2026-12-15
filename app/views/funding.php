<div class="wrap">
  <section class="intro">
    <h1>Funding and carry desk for Solana tokens</h1>
    <p class="lede">On futures exchanges, traders betting on a rise (longs) and traders betting on a fall (shorts) pay each other a fee every few hours, called funding. Here it is as a yearly rate for each Solana token on every exchange CoinGecko tracks. When the rate is high, holding the token and betting against it on futures can earn that fee; the calculator counts what buying it on Solana costs first.</p>
    <p class="status" data-fund-status><span class="dot"></span><span data-status-text>Loading perpetual tickers from CoinGecko</span></p>
  </section>
  <div class="sumcards" data-fund-cards>
    <div class="sumcard"><span class="lbl"><?= View::icon('funding') ?>SOL funding, yearly, all exchanges</span><b data-sc="sol"><i class="sk"></i></b><small data-scn="sol"></small></div>
    <div class="sumcard"><span class="lbl"><?= View::icon('pulse') ?>Highest funding</span><b data-sc="hi"><i class="sk"></i></b><small data-scn="hi"></small></div>
    <div class="sumcard"><span class="lbl"><?= View::icon('pulse') ?>Lowest funding</span><b data-sc="lo"><i class="sk"></i></b><small data-scn="lo"></small></div>
    <div class="sumcard"><span class="lbl"><?= View::icon('pool') ?>Money in open bets</span><b data-sc="oi"><i class="sk"></i></b><small data-scn="oi"></small></div>
  </div>

  <section class="panel" aria-labelledby="fund-h">
    <div class="panel-head">
      <?= View::h2('fund-h', 'funding', 'Funding by token') ?>
      <label class="inline-field"><span class="sr">Filter tokens</span><input type="search" placeholder="Filter, e.g. JUP" data-fund-filter autocomplete="off"></label>
    </div>
    <div class="table-wrap">
      <table class="data">
        <thead><tr>
          <th class="t-left" scope="col">Token</th>
          <th scope="col">Money in open bets</th>
          <th scope="col">Yearly funding rate</th>
          <th scope="col" class="hide-sm">Highest venue</th>
          <th scope="col" class="hide-sm">Lowest venue</th>
          <th scope="col" class="hide-md">7 day trend</th>
        </tr></thead>
        <tbody data-fund-body>
          <?php for ($i = 0; $i < 10; $i++): ?><tr class="skel-row"><td class="t-left"><i class="sk"></i></td><td><i class="sk"></i></td><td><i class="sk"></i></td><td class="hide-sm"><i class="sk"></i></td><td class="hide-sm"><i class="sk"></i></td><td class="hide-md"><i class="sk"></i></td></tr><?php endfor; ?>
        </tbody>
      </table>
    </div>
    <p class="board-legend muted small">Plus: traders betting on a rise pay those betting on a fall. Minus: the other way round. The rate is the average across exchanges, weighted by the money in open bets on each.</p>
    <p class="src"><span class="toll">Amber</span>: longs pay shorts. <span class="up">Green</span>: shorts pay longs. Pick a token to see every venue and to price a carry trade.</p>
    <?= View::info('How funding APR is computed', '<p>Perpetual tickers, open interest and spot prices provided by <a href="https://www.coingecko.com/en/api" target="_blank" rel="noopener">CoinGecko</a>. APR = rate per funding interval x payments per day x 365.</p><p>Hyperliquid, dYdX and Drift settle hourly; centralized venues every 8 hours on their main contracts, though some small coins settle every 4 or 1 hours. Venues with an unknown interval are marked "assumed" and never picked as highest or lowest. Basis is the perp price against the same venue\'s index at the same moment, shown only for perps priced at $10 or more: CoinGecko rounds derivative prices to two decimals, which below $10 is larger than any real basis. Venues with an assumed interval are left out of the headline APR.</p>', 'info') ?>
  </section>

  <div class="tok-grid">
    <section class="panel" aria-labelledby="venue-h">
      <div class="panel-head"><h2 id="venue-h"><?= View::icon('pool') ?><span>Venues for <span data-coin-name>SOL</span></span><?= Guides::button('venue-h') ?></h2></div>
      <div class="table-wrap">
        <table class="data">
          <thead><tr><th class="t-left" scope="col">Venue</th><th scope="col">Yearly rate</th><th scope="col">Rate each payment</th><th scope="col">Open interest</th><th scope="col" class="hide-sm">Basis</th></tr></thead>
          <tbody data-venue-body><?php for ($i = 0; $i < 6; $i++): ?><tr class="skel-row"><td class="t-left"><i class="sk"></i></td><td><i class="sk"></i></td><td><i class="sk"></i></td><td><i class="sk"></i></td><td class="hide-sm"><i class="sk"></i></td></tr><?php endfor; ?></tbody>
        </table>
      </div>
    </section>

    <section class="panel" aria-labelledby="carry-h">
      <div class="panel-head"><?= View::h2('carry-h', 'sizer', 'Carry calculator') ?></div>
      <form class="sizer" data-carry novalidate>
        <?= View::info('What this trade is', '<p>Buy the token on Solana and short the same amount on a perp venue. The two legs cancel each other\'s price moves, and when funding is positive the short collects it. Costs: the Solana spot round trip at your size (live Jupiter quotes) and the perp taker fee on entry and exit.</p>', 'info') ?>
        <label>Token and venue<select data-in="venue"></select></label>
        <label>Size of each side (USD)<input type="number" inputmode="decimal" min="100" step="any" value="10000" data-in="notional"></label>
        <label>Days held<input type="number" inputmode="numeric" min="1" max="365" step="1" value="30" data-in="days"></label>
        <label>Futures fee per trade (%)<input type="number" inputmode="decimal" min="0" max="1" step="0.005" value="0.05" data-in="fee"></label>
        <label>Futures leverage (times)<input type="number" inputmode="decimal" min="1" max="20" step="0.5" value="2" data-in="lev"></label>
        <div class="slip slip-sm" data-carry-out aria-live="polite"><p class="muted small">Pick a token and venue.</p></div>
      </form>
    </section>
  </div>

  <section class="panel" aria-labelledby="alert-h">
    <div class="panel-head"><?= View::h2('alert-h', 'bell', 'Funding alerts') ?></div>
    <form class="alert-form" data-alert-form novalidate>
      <label>Token<select data-in="coin"></select></label>
      <label>Alert me when
        <select data-in="dir"><option value="above">OI weighted APR is above</option><option value="below">OI weighted APR is below</option><option value="diverge">a venue's APR is this far from the median</option><option value="basis">a venue's perp drifts this far from its index</option></select>
      </label>
      <label><span data-level-label>APR (%)</span><input type="number" inputmode="decimal" step="any" value="20" data-in="level"></label>
      <button class="btn btn-line" type="submit"><?= View::icon('bell') ?>Add alert</button>
    </form>
    <ul class="alert-list" data-alert-list></ul>
    <?= View::info('How alerts work', '<p>Alerts live in this browser and are checked every two minutes while a Tolltale tab is open. Allow notifications to get them when the tab is in the background.</p><p>Divergence alerts watch every venue with at least $1M open interest: one fires when the funding APR on one venue moves the chosen number of points away from the median of all venues (a carry trade between them opens), the other when the price of a perp drifts the chosen percent from its own index (basis).</p>', 'bell') ?>
  </section>
</div>
