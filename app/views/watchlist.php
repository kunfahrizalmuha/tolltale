<div class="wrap">
  <section class="intro">
    <h1>Your positions at the price you could actually get</h1>
    <p class="lede">Track what you hold without connecting a wallet: live value at the market midpoint, what selling the whole position returns right now, and an alert when that exit gets too expensive.</p>
  </section>
  <div class="tok-grid">
    <section class="panel slip-panel" aria-labelledby="wl-total-h">
      <div class="panel-head"><?= View::h2('wl-total-h', 'toll', 'All positions') ?></div>
      <div class="slip" data-wl-total><p class="muted">Add a position to see its exit value.</p></div>
    </section>
    <section class="panel" aria-labelledby="wl-add-h">
      <div class="panel-head"><?= View::h2('wl-add-h', 'bell', 'Add a position') ?></div>
      <form class="sizer" data-wl-form novalidate>
        <label>Token<input type="search" data-in="q" placeholder="Ticker, name or mint" autocomplete="off" spellcheck="false" required></label>
        <label>Tokens you hold<input type="number" inputmode="decimal" min="0" step="any" data-in="amount" required></label>
        <label>Entry price in USD (optional)<input type="number" inputmode="decimal" min="0" step="any" data-in="entry"></label>
        <label>Alert when exiting costs more than (%)<input type="number" inputmode="decimal" min="0.1" step="0.1" value="3" data-in="alert"></label>
        <button class="btn btn-toll btn-block" type="submit">Add position</button>
        <p class="err small" data-wl-err role="alert"></p>
      </form>
    </section>
  </div>
  <section class="panel" aria-labelledby="wl-h">
    <div class="panel-head"><?= View::h2('wl-h', 'wallet', 'Positions') ?></div>
    <div class="table-wrap">
      <table class="data">
        <thead><tr><th class="t-left" scope="col">Token</th><th scope="col">Value</th><th scope="col">If sold now</th><th scope="col">Exit toll</th><th scope="col" class="hide-sm">P/L after exit</th><th scope="col" class="hide-md">Alert</th><th scope="col"><span class="sr">Remove</span></th></tr></thead>
        <tbody data-wl-body></tbody>
      </table>
    </div>
    <div class="stress" data-stress>
      <div class="panel-head"><h3 class="h3-ic"><?= View::icon('pulse', 'h-ic') ?>Stress test: if SOL falls</h3>
        <div class="seg" role="radiogroup" aria-label="SOL move" data-shock>
          <button type="button" role="radio" aria-checked="false" data-m="-0.1">SOL -10%</button>
          <button type="button" role="radio" aria-checked="true" data-m="-0.2">SOL -20%</button>
          <button type="button" role="radio" aria-checked="false" data-m="-0.3">SOL -30%</button>
        </div>
      </div>
      <div data-stress-out><p class="muted small">Add a position to stress it.</p></div>
    </div>
    <?= View::info('How the stress test works', '<p>Each position moves by its beta to SOL times the SOL move, from 30 days of hourly returns against the SOL/USDC pool. Then the exit toll is applied at the new, smaller size. Betas describe the recent past; in a crash correlations usually rise, so treat the result as a floor on the damage, not a ceiling.</p>', 'pulse') ?>
    <?= View::info('How values are measured', '<p>Value uses the midpoint of a $100 Jupiter round trip quoted with the token\'s live tolls. "If sold now" applies the exit curve at your position\'s size; past the largest quoted size it says so instead of guessing. Positions and alerts live in this browser only; alerts are checked every two minutes while a Tolltale tab is open.</p>', 'info') ?>
  </section>
</div>
