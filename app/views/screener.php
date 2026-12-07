<div class="wrap">
  <section class="intro">
    <h1>Screener with a decision log, tolls first</h1>
    <p class="lede">Solana majors and trending tokens, screened by what it costs to get in and out, how deep the pools are and what powers the issuer kept. Every run records each decision with the rule that made it, so you can see what changed since last time.</p>
    <p class="status" data-sc-status><span class="dot"></span><span data-status-text>Loading tolls, token data and mint powers</span></p>
  </section>
  <section class="panel" aria-labelledby="scr-h">
    <div class="panel-head"><?= View::h2('scr-h', 'sizer', 'Rules') ?></div>
    <form class="rule-form" data-rules novalidate>
      <label>Max $1,000 round trip (%)<input type="number" inputmode="decimal" min="0" step="0.1" value="1" data-r="toll"></label>
      <label>Min liquidity (USD)<input type="number" inputmode="decimal" min="0" step="10000" value="250000" data-r="liq"></label>
      <label>Max $10,000 round trip (%)<input type="number" inputmode="decimal" min="0" step="0.5" value="5" data-r="toll10"></label>
      <label class="check"><input type="checkbox" checked data-r="noMint"> No mint authority</label>
      <label class="check"><input type="checkbox" checked data-r="noFreeze"> No freeze authority</label>
      <label class="check"><input type="checkbox" checked data-r="noDelegate"> No permanent delegate</label>
      <button class="btn btn-toll" type="submit">Screen and log</button>
    </form>
  </section>
  <div class="sumcards" data-sc-cards hidden></div>
  <section class="panel" aria-labelledby="scd-h">
    <div class="panel-head"><?= View::h2('scd-h', 'shield', 'Decisions') ?><button class="btn btn-line" type="button" data-sc-export><?= View::icon('download') ?>Export log</button></div>
    <div class="table-wrap">
      <table class="data">
        <thead><tr><th class="t-left" scope="col">Token</th><th scope="col">Decision</th><th scope="col">$1k toll</th><th scope="col" class="hide-sm">$10k toll</th><th scope="col" class="hide-sm">Liquidity</th><th class="t-left" scope="col">Why</th><th class="t-left hide-md" scope="col">Since last run</th></tr></thead>
        <tbody data-sc-body><?php for ($i = 0; $i < 8; $i++): ?><tr class="skel-row"><td class="t-left"><i class="sk"></i></td><td><i class="sk"></i></td><td><i class="sk"></i></td><td class="hide-sm"><i class="sk"></i></td><td class="hide-sm"><i class="sk"></i></td><td class="t-left"><i class="sk w80"></i></td><td class="t-left hide-md"><i class="sk"></i></td></tr><?php endfor; ?></tbody>
      </table>
    </div>
    <?= View::info('How decisions are made', '<p>Avoid: Jupiter cannot sell it back, or a mint power you ruled out is present. Watch: it fails a cost or liquidity rule. Pass: it clears every rule. Tolls are live Jupiter round trips from the toll board; liquidity and prices from the CoinGecko API; mint, freeze and delegate powers read from the Solana mint.</p><p>The decision log lives in this browser (the last 50 runs) and can be exported as CSV.</p>', 'info') ?>
  </section>
</div>
