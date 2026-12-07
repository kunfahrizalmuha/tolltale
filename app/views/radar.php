<?php
$tabs = array(
    array('movers', 'Movers', 'pulse'),
    array('listings', 'New listings', 'zap'),
    array('attention', 'Attention', 'search'),
    array('sectors', 'Sectors', 'board'),
);
?>
<div class="wrap">
  <section class="intro">
    <h1>Radar: what everyone is watching, and what it costs to trade it</h1>
    <p class="lede">The biggest movers, the newest CoinGecko listings and the most searched tokens on Solana, each set against the depth behind it and a live Jupiter round trip. A token up 200% that costs 15% to get in and out is a different trade from the chart.</p>
  </section>

  <div class="seg seg-wide radar-tabs" role="tablist" aria-label="Radar views" data-rtabs>
    <?php foreach ($tabs as $i => $t): ?><button type="button" role="tab" id="tab-<?= $t[0] ?>" aria-controls="rp-<?= $t[0] ?>" aria-selected="<?= $i === 0 ? 'true' : 'false' ?>" aria-checked="<?= $i === 0 ? 'true' : 'false' ?>" data-t="<?= $t[0] ?>"><?= h($t[1]) ?></button><?php endforeach; ?>
  </div>

  <section class="rpanel" id="rp-movers" role="tabpanel" aria-labelledby="tab-movers" data-p="movers">
    <div class="panel-head radar-head">
      <p class="muted small">Gainers and losers across every coin CoinGecko ranks, kept when they live on Solana.</p>
      <div class="seg" role="radiogroup" aria-label="Window" data-dur>
        <button type="button" role="radio" aria-checked="false" data-d="1h">1 hour</button>
        <button type="button" role="radio" aria-checked="true" data-d="24h">24 hours</button>
        <button type="button" role="radio" aria-checked="false" data-d="7d">7 days</button>
        <button type="button" role="radio" aria-checked="false" data-d="30d">30 days</button>
      </div>
    </div>
    <div class="sumcards" data-mv-cards hidden></div>
    <div class="tok-grid">
      <section class="panel" aria-labelledby="gain-h"><div class="panel-head"><?= View::h2('gain-h', 'pulse', 'Gainers on Solana') ?></div><div data-mv="gainers"><div class="skel-lines"><i></i><i></i><i></i><i></i></div></div></section>
      <section class="panel" aria-labelledby="lose-h"><div class="panel-head"><?= View::h2('lose-h', 'exit', 'Losers on Solana') ?></div><div data-mv="losers"><div class="skel-lines"><i></i><i></i><i></i><i></i></div></div></section>
    </div>
    <?= View::info('How to read movers', '<p>The move is CoinGecko\'s aggregated price change. The round trip is a live Jupiter buy of $1,000 sold straight back. Toll share is how much of the move the round trip would eat: at 50%, half of a perfect entry and exit goes to the pools. Fill gap is Jupiter\'s fill price against CoinGecko\'s price: a large gap means the listed price is not where you can actually buy.</p>', 'info') ?>
  </section>

  <section class="rpanel" id="rp-listings" role="tabpanel" aria-labelledby="tab-listings" data-p="listings" hidden>
    <section class="panel" aria-labelledby="lst-h">
      <div class="panel-head"><?= View::h2('lst-h', 'zap', 'Fresh on CoinGecko, living on Solana') ?><span class="muted small" data-lst-scope></span></div>
      <div data-lst><div class="skel-lines"><i></i><i></i><i></i><i></i><i></i></div></div>
      <?= View::info('About new listings', '<p>The 200 coins CoinGecko listed most recently, kept when they have a Solana mint. Market data from CoinGecko; liquidity and the launchpad record from GeckoTerminal on-chain data. A listing is not a recommendation: many fresh listings are tokens that just graduated from a bonding curve, with exits a fraction of their market cap.</p>', 'info') ?>
    </section>
  </section>

  <section class="rpanel" id="rp-attention" role="tabpanel" aria-labelledby="tab-attention" data-p="attention" hidden>
    <section class="panel" aria-labelledby="att-h">
      <div class="panel-head"><?= View::h2('att-h', 'search', 'Attention against depth') ?><span class="muted small" data-att-cats></span></div>
      <div data-att><div class="skel-lines"><i></i><i></i><i></i><i></i><i></i></div></div>
      <?= View::info('How attention is measured', '<p>Signals: CoinGecko\'s trending searches, GeckoTerminal\'s trending Solana pools over 5 minutes and 1 hour, and the pools searched most on GeckoTerminal. Turnover is a day\'s volume over the liquidity that must absorb it: above 20x, a pool is being churned far beyond its depth, which is where prices gap and sandwich bots feed.</p>', 'info') ?>
    </section>
  </section>

  <section class="rpanel" id="rp-sectors" role="tabpanel" aria-labelledby="tab-sectors" data-p="sectors" hidden>
    <section class="panel" aria-labelledby="sec-h">
      <div class="panel-head"><?= View::h2('sec-h', 'board', 'Solana sectors on CoinGecko') ?><span class="muted small">Market cap change, 24 hours</span></div>
      <div data-sec><div class="skel-lines"><i></i><i></i><i></i><i></i></div></div>
    </section>
    <section class="panel" aria-labelledby="nar-h">
      <div class="panel-head"><?= View::h2('nar-h', 'pulse', 'On-chain narratives where volume is accelerating') ?></div>
      <div data-nar class="card-grid"><div class="skel-lines"><i></i><i></i><i></i></div></div>
      <?= View::info('About sectors and narratives', '<p>Sectors are CoinGecko coin categories tied to Solana (the meme sector, launchpad ecosystems, Token-2022 and more). Narratives are GeckoTerminal on-chain categories ranked by how fast their volume grew over six hours, with their busiest Solana pools. A narrative heating up in thin pools is where tolls are highest.</p>', 'info') ?>
    </section>
  </section>
</div>
