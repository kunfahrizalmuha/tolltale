<div class="wrap">
  <section class="intro">
    <h1>LP pair planner: which pool pays for the impermanent loss?</h1>
    <p class="lede">For one pair, every pool on Raydium, Orca and Meteora side by side: what a full-range position would have earned in fees over the last 30 days at real volume, against the impermanent loss from the pair's real price path. Already providing liquidity? <a href="#positions">Check your positions</a>.</p>
  </section>
  <section class="panel" aria-labelledby="lpf-h">
    <div class="panel-head"><?= View::h2('lpf-h', 'pool', 'Pair and position') ?></div>
    <form class="rule-form" data-lp novalidate>
      <label>Token<input type="search" data-in="q" placeholder="Ticker, name or mint" autocomplete="off" spellcheck="false" value="SOL"></label>
      <label>Paired with<select data-in="quote"><option value="">Most pools</option></select></label>
      <label>Position (USD)<input type="number" inputmode="decimal" min="100" step="any" value="10000" data-in="usd"></label>
      <button class="btn btn-toll" type="submit" data-lp-btn>Compare pools</button>
    </form>
  </section>
  <div class="sumcards" data-lp-cards hidden></div>
  <section class="panel" aria-labelledby="lpr-h">
    <div class="panel-head"><?= View::h2('lpr-h', 'board', 'Pools for this pair') ?><span class="muted small" data-lp-scope></span></div>
    <div data-lp-out><p class="muted">Pick a token to compare its pools.</p></div>
    <?= View::info('How the plan is computed', '<p>Fees: each day\'s volume in the pool times its fee tier times your share of the pool (your position over the pool\'s liquidity plus your position), summed over 30 days and reduced by the protocol\'s cut where the DEX publishes it (Orca). Fee tiers come from the Orca and Raydium APIs, the pool data or the pool name; a pool with no published tier gets no fee estimate.</p><p>Impermanent loss: a full-range position against simply holding, from the pair price at the start and end of the window (token against SOL for SOL pairs). Concentrated positions earn more and lose more than this. Your share uses today\'s liquidity, so a pool that grew over the month is credited with less than you would have earned.</p>', 'info') ?>
  </section>
  <section class="panel" id="positions" aria-labelledby="lpp-h">
    <div class="panel-head"><?= View::h2('lpp-h', 'wallet', 'Pool deposits (LP positions)') ?><span class="muted small" data-lpp-scope></span></div>
    <form class="rule-form" data-lpp novalidate>
      <label>Wallet<input type="text" data-in="w" placeholder="Paste a wallet address, or connect yours" autocomplete="off" spellcheck="false"></label>
      <button class="btn btn-toll" type="submit" data-lpp-btn>Check positions</button>
    </form>
    <div class="sumcards" data-lpp-cards hidden></div>
    <div data-lpp-out><p class="muted">Concentrated positions on Orca Whirlpools and Raydium CLMM, read straight from the chain. Connect a wallet or paste an address.</p></div>
    <?= View::info('How positions are read', '<p>Each position is an NFT in the wallet. Tolltale derives the position account from each NFT, reads its liquidity and price range, and the current price of the pool, then computes the tokens it holds now with the standard concentrated liquidity formulas. CoinGecko prices the tokens and gives the 24 hour volume of the pool.</p><p>Earning now: the last 24 hours of pool volume times its fee tier, minus the protocol cut, times the share of the liquidity active at the current price that this position holds. A position out of range earns nothing.</p><p>Against holding: the tokens sent into the pool in the opening transaction, valued at prices now, against the value of the position now (fees not included). Only for positions untouched since opening; later deposits, withdrawals or fee claims would make it wrong, so they show n/a. Meteora DLMM positions are not read yet.</p>', 'info') ?>
  </section>
</div>
