<div class="wrap">
  <section class="intro">
    <h1>Tokenized stocks, ETFs and gold on Solana, against the real price</h1>
    <p class="lede">Shares of real companies, funds and gold also trade on Solana as tokens, around the clock, while the stock market is shut most of the week. Each token here is priced at what Jupiter would actually pay out for $1,000, against the real share price (counting the extra shares an issuer adds for dividends).</p>
    <p class="status" data-stock-status><span class="dot"></span><span data-status-text>Loading stock tokens, share prices and live quotes</span></p>
  </section>

  <div class="insights" data-stock-insights aria-live="polite"></div>

  <section class="panel" aria-labelledby="stk-h">
    <div class="panel-head">
      <?= View::h2('stk-h', 'stocks', 'Premium or discount by token') ?>
      <div class="filters">
        <div class="seg" role="radiogroup" aria-label="Asset type" data-type>
          <button type="button" role="radio" aria-checked="true" data-t="all">All</button>
          <button type="button" role="radio" aria-checked="false" data-t="stock">Stocks</button>
          <button type="button" role="radio" aria-checked="false" data-t="etf">ETFs</button>
          <button type="button" role="radio" aria-checked="false" data-t="commodity">Gold</button>
        </div>
        <label class="check"><input type="checkbox" data-liquid checked> Liquid only</label>
      </div>
    </div>
    <div class="table-wrap">
      <table class="data stocks">
        <thead><tr>
          <th class="t-left" scope="col">Token</th>
          <th scope="col">Fill price</th>
          <th scope="col">Fair value</th>
          <th scope="col">Premium</th>
          <th scope="col" class="hide-sm">vs after hours</th>
          <th scope="col">Round trip $1k</th>
          <th scope="col" class="hide-md">Liquidity</th>
          <th class="t-left hide-md" scope="col">Issuer controls</th>
        </tr></thead>
        <tbody data-stock-body>
          <?php for ($i = 0; $i < 10; $i++): ?><tr class="skel-row"><td class="t-left"><i class="sk"></i></td><td><i class="sk"></i></td><td><i class="sk"></i></td><td><i class="sk"></i></td><td class="hide-sm"><i class="sk"></i></td><td><i class="sk"></i></td><td class="hide-md"><i class="sk"></i></td><td class="t-left hide-md"><i class="sk"></i></td></tr><?php endfor; ?>
        </tbody>
      </table>
    </div>
    <?= View::info('How fair value is computed', '<p>Stock, ETF and gold tokens, their issuers and Solana mints come from <a href="https://www.coingecko.com/en/api" target="_blank" rel="noopener">CoinGecko</a> RWA data; last on-chain prices and liquidity from GeckoTerminal.</p><p>Fill price is the midpoint of what $1,000 buys and what selling it back returns on Jupiter. Fair value is the listed price (Yahoo Finance, delayed) or the gold spot price (gold-api.com, per troy ounce) times the multiplier the issuer sets on the Solana mint for dividends and splits. Gold tokens stand for an ounce or a gram depending on the issuer; the unit is detected from the price and shown.</p><p>A token with under $50,000 of liquidity or a $1,000 round trip above 3% is marked thin: there the fill price measures price impact, not value.</p>', 'info') ?>
  </section>

  <div class="stack">
    <section class="panel" aria-labelledby="xiss-h">
      <div class="panel-head"><?= View::h2('xiss-h', 'swap', 'Same asset, different issuer') ?><span class="muted small">Gap after both tolls</span></div>
      <div data-xiss><div class="skel-lines"><i></i><i></i><i></i><i></i></div></div>
      <?= View::info('How the spread is read', '<p>For every asset with two or more liquid tokens, each token\'s fill price is set against the same fair value (the listed price times its own multiplier), so a token that holds 1.0072 shares is compared fairly with one that holds 1.0000.</p><p>The switch gain is the gap between the richest and the cheapest token, minus half of each token\'s $1,000 round trip: what a holder of the rich token keeps by selling it and buying the cheap one. A gap smaller than the tolls is noise you cannot trade.</p>', 'info') ?>
    </section>
    <section class="panel" aria-labelledby="sperp-h">
      <div class="panel-head"><?= View::h2('sperp-h', 'pulse', 'Perps on the same asset') ?><span class="muted small">CoinGecko derivatives</span></div>
      <div data-sperp><div class="skel-lines"><i></i><i></i><i></i><i></i></div></div>
      <?= View::info('What this compares', '<p>Perpetual futures on the same stock or gold, open interest weighted across venues, from CoinGecko derivatives data (RWA perps). The basis is the Solana token\'s fill price per share against the perp price: when the token trades below the perp, a holder could sell the perp and hold the token to lock the gap, paying funding while it lasts. Funding is the open interest weighted rate a year; positive means longs pay shorts.</p>', 'info') ?>
    </section>
  </div>

  <section class="panel" id="gaps" aria-labelledby="gap-h">
    <div class="panel-head"><?= View::h2('gap-h', 'pulse', 'Weekend gaps: what Solana said before Monday') ?><span class="muted small" data-gap-scope></span></div>
    <div data-gaps><p class="loading-note">Reading 90 days of hourly tokenized prices from CoinGecko and six months of listed opens and closes.</p><div class="skel-lines"><i></i><i></i><i></i><i></i></div></div>
    <?= View::info('How the gap is read', '<p>Stock tokens on Solana trade all weekend while the exchange is shut. For each of the last weekends: the token move from the Friday close to 30 minutes before the Monday open (CoinGecko hourly price of the tokenized stock), against the listed stock actual gap (Monday open over Friday close, Yahoo Finance). Hit rate counts weekends where the listed gap was at least 0.25% and the token pointed the same way. While the market is shut, the live row is what the tokens imply Monday opens at.</p><p>A token price is a price you can trade on Solana right now, after its round trip; the listed open is not yours until Monday.</p>', 'info') ?>
  </section>

  <section class="panel" id="carry" aria-labelledby="scarry-h">
    <div class="panel-head"><?= View::h2('scarry-h', 'funding', 'Stock token carry: long the token, short the perp') ?></div>
    <form class="rule-form" data-scarry novalidate>
      <label>Asset<select data-in="asset"></select></label>
      <label>Notional (USD)<input type="number" inputmode="decimal" min="100" step="100" value="10000" data-in="usd"></label>
      <label>Days held<input type="number" inputmode="decimal" min="1" max="365" step="1" value="30" data-in="days"></label>
      <label>Perp fee per side (%)<input type="number" inputmode="decimal" min="0" step="0.01" value="0.05" data-in="fee"></label>
    </form>
    <div data-scarry-out><p class="muted">Pick an asset with a liquid Solana token and a perpetual.</p></div>
    <?= View::info('How the carry is priced', '<p>Hold the Solana stock token and short the same stock on a perpetual venue. Price moves cancel; you keep the funding when it is positive (longs pay shorts) and you pay it when negative. Costs: the token round trip at your size measured on Jupiter, and the perp fee on entry and exit. The token premium or discount to the perp is shown separately: it can close in your favour or against you before you unwind. Funding is the open interest weighted rate across venues with a known funding interval, from CoinGecko derivatives data.</p>', 'info') ?>
  </section>

  <section class="panel" aria-labelledby="salert-h">
    <div class="panel-head"><?= View::h2('salert-h', 'bell', 'Premium alerts') ?></div>
    <form class="alert-form" data-salert-form novalidate>
      <label>Token<select data-in="token"></select></label>
      <label>When the gap to fair value is wider than (%)<input type="number" inputmode="decimal" min="0.1" step="0.1" value="2" data-in="level"></label>
      <button class="btn btn-line" type="submit"><?= View::icon('bell') ?>Add alert</button>
    </form>
    <ul class="alert-list" data-salert-list></ul>
    <?= View::info('How alerts work', '<p>Alerts live in this browser and are checked every two minutes while a Tolltale tab is open.</p>', 'bell') ?>
  </section>
</div>
