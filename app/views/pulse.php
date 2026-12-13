<?php
$cols = array(
    array('new', 'New pairs', 'Pools opened on Solana in the last minutes, every DEX and launchpad.'),
    array('stretch', 'Final stretch', 'Bonding curves closest to graduating, by the launchpad\'s own progress.'),
    array('migrated', 'Migrated', 'Curves that finished and moved to a real pool in the last 12 hours.'),
);
?>
<div class="wrap">
  <section class="intro intro-row">
    <div>
      <h1>Pulse: Solana launches as they happen, with the exit in view</h1>
      <p class="lede">Brand-new Solana tokens as they launch: just listed, about to leave their launchpad, and just moved to a normal pool. Every card shows how much real money stands behind the token's value, and one tap shows what buying and selling it straight back would cost, from live Jupiter quotes. Live from CoinGecko on-chain data.</p>
    </div>
    <div class="live-ctl">
      <p class="status" data-pulse-status><span class="dot"></span><span data-status-text>Connecting to the feed</span></p>
      <button class="btn btn-line" type="button" data-pulse-toggle aria-pressed="false"><?= View::icon('pulse') ?><span>Pause</span></button>
    </div>
  </section>

  <section class="mkt" aria-label="Market pulse" data-mkt>
    <div class="sumcards mkt-cards">
      <?php for ($i = 0; $i < 4; $i++): ?><div class="sumcard"><span class="lbl"><i class="sk w60"></i></span><b><i class="sk"></i></b><small><i class="sk w80"></i></small></div><?php endfor; ?>
    </div>
    <div class="sector-strip" data-sectors aria-label="Solana sectors today"></div>
  </section>

  <div class="pulse-bar">
    <div class="seg pulse-tabs" role="radiogroup" aria-label="Column" data-pcol>
      <?php foreach ($cols as $i => $c): ?><button type="button" role="radio" aria-checked="<?= $i === 0 ? 'true' : 'false' ?>" data-c="<?= $c[0] ?>"><?= h($c[1]) ?> <span class="cnt" data-cnt="<?= $c[0] ?>"></span></button><?php endforeach; ?>
    </div>
    <div class="pulse-filters">
      <label>Launchpad<select data-f="pad"><option value="">All</option><?php foreach (Pulse::$curves as $k => $v): ?><option value="<?= h($k) ?>"><?= h($v) ?></option><?php endforeach; ?></select></label>
      <label>Min liquidity<select data-f="liq"><option value="0">Any</option><option value="1000" selected>$1k</option><option value="5000">$5k</option><option value="10000">$10k</option><option value="50000">$50k</option></select></label>
      <label class="check"><input type="checkbox" data-f="thin"> Hide thin exits</label>
    </div>
  </div>

  <div class="pulse-cols" data-pcols>
    <?php foreach ($cols as $i => $c): ?>
      <section class="pcol<?= $i === 0 ? ' on' : '' ?>" data-col="<?= $c[0] ?>" aria-labelledby="pc-<?= $c[0] ?>">
        <header class="pcol-head">
          <h2 id="pc-<?= $c[0] ?>"><span class="beat" aria-hidden="true"></span><?= h($c[1]) ?><?php $gk = Guides::find('pulse', 'pc-' . $c[0]); echo $gk ? Guides::button($gk) : ''; ?></h2>
          <span class="muted small" data-age="<?= $c[0] ?>"></span>
        </header>
        <p class="muted small pcol-why"><?= h($c[2]) ?></p>
        <div class="pcards" data-cards="<?= $c[0] ?>" aria-live="polite">
          <?php for ($k = 0; $k < 4; $k++): ?><div class="pcard skel-card"><i class="sk w60"></i><i class="sk w90"></i><i class="sk w80"></i></div><?php endfor; ?>
        </div>
      </section>
    <?php endforeach; ?>
  </div>

  <section class="panel" aria-labelledby="pread-h">
    <div class="panel-head"><?= View::h2('pread-h', 'info', 'How to read a card') ?></div>
    <div class="card-grid card-grid-3 read-grid">
      <div class="card"><h3>Exit depth</h3><p>The SOL or USDC side of the pool (half its liquidity) as a share of market cap: the most sellers can be paid. A token worth $100k with $10k in its pool has $5k to pay out (5%). Under 10% is marked thin, under 3% very thin.</p></div>
      <div class="card"><h3>Graduation</h3><p>How far the bonding curve has filled, as the launchpad reports it to CoinGecko. At 100% the curve closes and the token moves to a normal pool, which is when the price usually swings hardest.</p></div>
      <div class="card"><h3>Check toll</h3><p>Buys $100 and $500 of the token on Jupiter and sells it straight back, in the same second. The loss is what a round trip costs right now, and a token that cannot be sold back shows that before you own it.</p></div>
    </div>
    <?= View::info('Where Pulse data comes from', '<p>New pairs: CoinGecko new pools on Solana. Final stretch: the CoinGecko pools megafilter on bonding-curve launchpads (Pump.fun, Meteora DBC, LaunchLab, LetsBonk, Boop, Moonit, Heaven) from the last three days, ranked by the graduation percentage in each token\'s launchpad record. Migrated: new pools on PumpSwap, Meteora and Raydium from the last 12 hours whose token\'s launchpad record says the curve completed. Market cards: CoinGecko global data, the fear and greed index and coin categories.</p><p>Columns refresh every 30 to 60 seconds while this tab is visible, and pause after 10 minutes without a tap so an idle tab does not use the shared data allowance.</p>', 'info') ?>
  </section>
</div>
