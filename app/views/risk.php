<div class="wrap">
  <section class="intro">
    <?php $fromW = isset($_GET['w']) && tt_is_address((string) $_GET['w']) ? (string) $_GET['w'] : ''; if ($fromW): ?><a class="back-link" href="<?= h(tt_url('/wallet/' . $fromW)) ?>"><?= View::icon('next') ?>Back to the wallet check of <?= h(View::short($fromW)) ?></a><?php endif; ?>
    <h1>Portfolio risk with the exit counted</h1>
    <p class="lede">One-day value at risk for a Solana book of crypto, tokenized stocks and gold, measured the same way for all of them: 90 days of prices from each token's main pool. Then the part most risk tools leave out, what selling each position at its size costs on Jupiter right now.</p>
  </section>

  <section class="panel" aria-labelledby="rsrc-h">
    <div class="panel-head"><?= View::h2('rsrc-h', 'wallet', 'Positions') ?>
      <div class="seg" role="radiogroup" aria-label="Source" data-rsrc>
        <button type="button" role="radio" aria-checked="true" data-s="watch">From my watchlist</button>
        <button type="button" role="radio" aria-checked="false" data-s="wallet">From a wallet</button>
        <button type="button" role="radio" aria-checked="false" data-s="manual">Type them in</button>
      </div>
    </div>
    <div data-rsrc-body></div>
    <div class="risk-list" data-rlist></div>
    <button class="btn btn-toll" type="button" data-rrun>Measure the risk</button>
  </section>

  <div class="sumcards" data-rcards hidden></div>

  <div class="tok-grid">
    <section class="panel" aria-labelledby="rpos-h">
      <div class="panel-head"><?= View::h2('rpos-h', 'sizer', 'Where the risk sits') ?></div>
      <div data-rpos><p class="muted">Positions, their share of the risk and what exiting each one costs appear here.</p></div>
    </section>
    <section class="panel" aria-labelledby="rcorr-h">
      <div class="panel-head"><?= View::h2('rcorr-h', 'board', 'How they move together') ?></div>
      <div data-rcorr><p class="muted">Daily return correlations appear here.</p></div>
    </section>
  </div>
  <section class="panel">
    <?= View::info('How the numbers are computed', '<p>Prices: daily closes of each token main pool from the CoinGecko API, over the days every position shares (up to 90). Returns are daily log returns. Value at risk is the one-day loss the portfolio should not exceed on 95% or 99% of days: from the covariance of the returns (normal model) and from the portfolio own daily results over the same days (historical). With 90 days, the historical 99% figure is close to the single worst day, so both are shown.</p><p>Exit cost: a Jupiter quote selling the whole position into USDC against a $100 sale of the same token, so the cost is measured against the live price, not a cached one. Liquidity-adjusted VaR adds that exit cost to the 99% VaR: the loss on a bad day if you also had to get out. Risk share is each position contribution to the portfolio variance; equal-risk weight is what each would weigh if every position carried the same volatility budget.</p>', 'info') ?>
  </section>
</div>
