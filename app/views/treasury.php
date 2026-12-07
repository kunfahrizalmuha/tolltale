<div class="wrap">
  <section class="intro">
    <h1>Treasury desk: can you get out of your cash and staked SOL at size?</h1>
    <p class="lede">A treasury's dollars and staked SOL are only as liquid as the pools behind them. Here is what selling $10,000 to $1,000,000 of each Solana stablecoin into USDC, and 100 to 10,000 of each liquid staking token into SOL, costs right now on Jupiter.</p>
    <p class="status" data-tr-status><span class="dot"></span><span data-status-text>Asking Jupiter for 49 live quotes</span></p>
  </section>
  <div class="sumcards" data-tr-cards>
    <div class="sumcard"><span class="lbl"><?= View::icon('exit') ?>Worst stablecoin exit at $1M</span><b data-sc="worst"><i class="sk"></i></b><small data-scn="worst"></small></div>
    <div class="sumcard"><span class="lbl"><?= View::icon('wallet') ?>Cheapest stablecoin exit at $1M</span><b data-sc="best"><i class="sk"></i></b><small data-scn="best"></small></div>
    <div class="sumcard"><span class="lbl"><?= View::icon('pool') ?>Deepest LST at 10,000</span><b data-sc="deep"><i class="sk"></i></b><small data-scn="deep"></small></div>
    <div class="sumcard"><span class="lbl"><?= View::icon('exit') ?>Thinnest LST at 10,000</span><b data-sc="thin"><i class="sk"></i></b><small data-scn="thin"></small></div>
  </div>

  <section class="panel" aria-labelledby="st-h">
    <div class="panel-head"><?= View::h2('st-h', 'wallet', 'Stablecoins into USDC') ?></div>
    <div class="table-wrap">
      <table class="data">
        <thead><tr><th class="t-left" scope="col">Stablecoin</th><th scope="col">Price</th><th scope="col">Sell $10k</th><th scope="col">Sell $100k</th><th scope="col">Sell $1M</th><th scope="col" class="hide-sm">Liquidity</th><th class="t-left hide-md" scope="col">Issuer controls</th></tr></thead>
        <tbody data-st-body><?php for ($i = 0; $i < 6; $i++): ?><tr class="skel-row"><td class="t-left"><i class="sk"></i></td><td><i class="sk"></i></td><td><i class="sk"></i></td><td><i class="sk"></i></td><td><i class="sk"></i></td><td class="hide-sm"><i class="sk"></i></td><td class="t-left hide-md"><i class="sk"></i></td></tr><?php endfor; ?></tbody>
      </table>
    </div>
    <?= View::info('How to read this', '<p>Each cell is the share lost selling that many dollars of the stablecoin into USDC in one go, from a live Jupiter quote: 0.12% on $100,000 means $120 gone. A negative or zero toll means the coin trades a hair above a dollar. "No route" means no pool path can absorb that size at all.</p><p>Stablecoin prices are on-chain prices from GeckoTerminal via the CoinGecko API. Freeze and mint authority are normal for fiat-backed coins and are shown so you know who can act on your balance.</p>', 'info') ?>
  </section>

  <section class="panel" aria-labelledby="lst-h">
    <div class="panel-head"><?= View::h2('lst-h', 'pool', 'Liquid staking tokens into SOL') ?></div>
    <div class="table-wrap">
      <table class="data">
        <thead><tr><th class="t-left" scope="col">Token</th><th scope="col">SOL per token</th><th scope="col">Sell 100</th><th scope="col">Sell 1,000</th><th scope="col">Sell 10,000</th><th scope="col" class="hide-sm">Liquidity</th></tr></thead>
        <tbody data-lst-body><?php for ($i = 0; $i < 6; $i++): ?><tr class="skel-row"><td class="t-left"><i class="sk"></i></td><td><i class="sk"></i></td><td><i class="sk"></i></td><td><i class="sk"></i></td><td><i class="sk"></i></td><td class="hide-sm"><i class="sk"></i></td></tr><?php endfor; ?></tbody>
      </table>
    </div>
    <?= View::info('How to read this', '<p>"SOL per token" is what a 10 token sale returns per token on Jupiter, the reference. Each cell is the share lost against that reference when selling 100, 1,000 or 10,000 tokens into SOL at once, so it measures the pools, not the staking yield. Unstaking through the stake pool itself avoids this toll but takes an epoch or more.</p>', 'info') ?>
  </section>
  <section class="panel" id="depeg" aria-labelledby="dp-h">
    <div class="panel-head"><?= View::h2('dp-h', 'shield', 'Stablecoin depegs, 90 days') ?></div>
    <div data-depeg><p class="loading-note">Reading 90 days of hourly CoinGecko prices for each stablecoin.</p><div class="skel-lines"><i></i><i></i><i></i></div></div>
    <?= View::info('How a depeg is measured', '<p>Hourly prices from the CoinGecko coin chart over 90 days: the lowest print, when it happened, and how many hours each coin spent below $0.995 and $0.99. Next to it, what selling $1,000,000 into USDC on Solana costs right now, from the treasury desk quotes. A coin that holds its peg on CoinGecko but costs 10% to exit at size on Solana is only stable in small amounts there.</p>', 'info') ?>
  </section>

  <section class="panel" aria-labelledby="co-h">
    <div class="panel-head"><?= View::h2('co-h', 'exit', 'Public companies holding SOL: could they get out?') ?><span class="muted small" data-co-scope></span></div>
    <div data-co><div class="skel-lines"><i></i><i></i><i></i><i></i></div></div>
    <?= View::info('How the unwind is sized', '<p>Holdings come from the CoinGecko public treasury data for Solana. Each stack is valued at the live SOL price and set against two measures of the Solana exit: the largest single sale that stays under 1% loss on Jupiter, and the days it would take at a 10% share of all SOL volume on Solana DEXs. Companies can also sell on centralized exchanges or over the counter; this is the on-chain exit only.</p>', 'info') ?>
  </section>
</div>
