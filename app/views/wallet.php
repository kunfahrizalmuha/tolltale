<?php /** @var string|null $address */ ?>
<div class="wrap" <?= $address ? 'data-address="' . h($address) . '"' : '' ?>>
<?php if (!$address): ?>
  <section class="intro">
    <h1>Audit a Solana wallet</h1>
    <p class="lede">What a wallet holds and the cash it would get by selling it now, what its trades really cost over the last 30 days (pool fees, price moves, sandwich bots, network fees and Jito tips), its profit if it sold now, its pool deposits and how much it could lose in a day. The same five tabs as the Telegram bot. Read-only: nothing to sign.</p>
    <form class="big-search" data-wallet-form>
      <label class="sr" for="w-in">Wallet address</label>
      <?= View::icon('wallet', 'search-ic') ?>
      <input id="w-in" type="text" placeholder="Paste a Solana wallet address" autocomplete="off" spellcheck="false" enterkeyhint="go" required>
      <button class="btn btn-toll" type="submit">Check wallet</button>
    </form>
    <p class="hint">Or <button class="link-btn inline" type="button" data-wallet-btn>connect your wallet</button> to check it. <span class="err" data-wallet-err role="alert"></span></p>
    <p class="hint">No wallet handy? <a href="<?= h(tt_url('/wallet/5g1mPDQMYUc7ic4DwaSGHkvgdykbFZsjiswR8eKfdn8E')) ?>">See a sample wallet</a> of an active trader.</p>
  </section>
<?php else: ?>
  <header class="tok-head">
    <div class="tok-id">
      <span class="tok-img tok-img-wallet" aria-hidden="true"><?= View::icon('wallet') ?></span>
      <div>
        <h1>Wallet <span class="mono"><?= h(View::short($address)) ?></span></h1>
        <p class="addr"><span class="mono addr-full"><?= h($address) ?></span>
          <button class="link-btn" type="button" data-copy="<?= h($address) ?>" aria-label="Copy wallet address"><?= View::icon('copy') ?></button>
          <a class="link-btn" href="https://solscan.io/account/<?= h($address) ?>" target="_blank" rel="noopener" aria-label="Open on Solscan"><?= View::icon('external') ?></a>
        </p>
      </div>
    </div>
    <div class="tok-actions">
      <div class="seg" role="radiogroup" aria-label="Audit period" data-days>
        <button type="button" role="radio" aria-checked="false" data-d="7">7 days</button>
        <button type="button" role="radio" aria-checked="true" data-d="30">30 days</button>
      </div>
      <button class="btn btn-line" type="button" data-share><?= View::icon('share') ?>Share</button>
      <?php $tgLink = Tg::deepLink('w_' . $address); if ($tgLink): ?><a class="btn btn-line" href="<?= h($tgLink) ?>" target="_blank" rel="noopener" data-tip="Open this wallet in the Tolltale Telegram bot"><?= View::icon('send') ?>Telegram</a><?php endif; ?>
    </div>
  </header>

  <nav class="toc w-tabs" aria-label="This wallet">
    <a href="#holdings"><?= View::icon('wallet') ?>Holdings</a>
    <a href="#costs"><?= View::icon('toll') ?>Trade costs</a>
    <a href="#profit"><?= View::icon('pulse') ?>Profit</a>
    <span class="w-sep">On their own pages:</span>
    <a class="w-out" href="<?= h(tt_url('/lp?w=' . $address)) ?>#positions" data-tip="Opens the pool deposits page with this wallet filled in"><?= View::icon('pool') ?>Pool deposits<?= View::icon('next', 'go') ?></a>
    <a class="w-out" href="<?= h(tt_url('/risk?w=' . $address)) ?>" data-tip="Opens the risk page with this wallet's tokens filled in"><?= View::icon('shield') ?>Daily risk<?= View::icon('next', 'go') ?></a>
  </nav>

  <div class="tok-grid">
    <section class="panel" id="holdings" aria-labelledby="exitv-h">
      <div class="panel-head"><?= View::h2('exitv-h', 'exit', 'Cash if it sold everything now') ?></div>
      <div data-exit-value>
        <p class="loading-note">Pricing every holding with a live Jupiter sell quote.</p>
        <div class="skel-lines"><i></i><i></i><i></i></div>
      </div>
    </section>
    <section class="panel slip-panel" id="costs" aria-labelledby="audit-h">
      <div class="panel-head"><?= View::h2('audit-h', 'toll', 'What its trades really cost') ?><span class="muted small" data-audit-scope></span></div>
      <div class="slip" data-audit-slip>
        <p class="loading-note" data-audit-note>Pulling the wallet's trades from CoinGecko.</p>
        <div class="skel-lines"><i></i><i></i><i></i><i></i><i></i><i></i></div>
      </div>
    </section>
  </div>

  <section class="panel" aria-labelledby="hold-h">
    <div class="panel-head"><?= View::h2('hold-h', 'wallet', 'What this wallet holds') ?><span class="muted small">The cash each one sells for now</span></div>
    <div class="table-wrap">
      <table class="data">
        <thead><tr><th class="t-left" scope="col">Token</th><th scope="col">Sells for now</th><th scope="col">Loses</th><th scope="col">Worth at market price</th><th class="t-left hide-md" scope="col">Route</th></tr></thead>
        <tbody data-hold-body><?php for ($i = 0; $i < 4; $i++): ?><tr class="skel-row"><td class="t-left"><i class="sk"></i></td><td><i class="sk"></i></td><td><i class="sk"></i></td><td><i class="sk"></i></td><td class="t-left hide-md"><i class="sk"></i></td></tr><?php endfor; ?></tbody>
      </table>
    </div>
    <?= View::info('Where these values come from', '<p>Balances and values: on-chain data provided by GeckoTerminal via the CoinGecko API. Exit values: a Jupiter quote that sells the full balance of each of the 15 largest holdings into USDC. When a quote returns more than the listed value, the listed price lags the pool and the holding is valued at what it sells for.</p>', 'info') ?>
  </section>

  <section class="panel" aria-labelledby="uw-h">
    <div class="panel-head"><?= View::h2('uw-h', 'unwind', 'How to sell the hardest ones') ?><span class="muted small">The holdings that lose the most when sold at once</span></div>
    <div data-uw><p class="loading-note">Waiting for the holdings to be priced.</p><div class="skel-lines"><i></i><i></i><i></i></div></div>
    <?= View::info('How the plan is made', '<p>The five holdings that would lose the most dollars if sold at once each get a tranche plan from the same planner as the token page: the largest sale that stays under 1% loss on Jupiter, repeated until the position is gone, paced at 10% of the token\'s daily volume so the pool can refill between sales.</p>', 'info') ?>
  </section>

  <section class="panel" aria-labelledby="advice-h">
    <div class="panel-head"><?= View::h2('advice-h', 'zap', 'What would have saved money') ?></div>
    <ul class="advice" data-advice><li><i class="sk w90"></i></li></ul>
  </section>

  <div class="tok-grid">
    <section class="panel" aria-labelledby="size-h">
      <div class="panel-head"><?= View::h2('size-h', 'sizer', 'Cost by trade size') ?></div>
      <div data-buckets><div class="skel-lines"><i></i><i></i><i></i></div></div>
    </section>
    <section class="panel" aria-labelledby="dex-h">
      <div class="panel-head"><?= View::h2('dex-h', 'pool', 'Cost by exchange') ?></div>
      <div data-dexes><div class="skel-lines"><i></i><i></i><i></i></div></div>
    </section>
  </div>

  <section class="panel" aria-labelledby="fills-h">
    <div class="panel-head"><?= View::h2('fills-h', 'journal', 'Every trade checked') ?><span class="muted small">Largest first. Open a row to see each pool it went through.</span></div>
    <div class="table-wrap">
      <table class="data fills">
        <thead><tr><th class="t-left" scope="col">Trade</th><th scope="col">Size</th><th scope="col">Cost</th><th scope="col" class="hide-sm">Pool</th><th scope="col" class="hide-sm">Bots</th><th scope="col" class="hide-md">Fees and tips</th><th class="t-left hide-md" scope="col">When</th></tr></thead>
        <tbody data-fills-body>
          <?php for ($i = 0; $i < 6; $i++): ?><tr class="skel-row"><td class="t-left"><i class="sk"></i></td><td><i class="sk"></i></td><td><i class="sk"></i></td><td class="hide-sm"><i class="sk"></i></td><td class="hide-sm"><i class="sk"></i></td><td class="hide-md"><i class="sk"></i></td><td class="t-left hide-md"><i class="sk"></i></td></tr><?php endfor; ?>
        </tbody>
      </table>
    </div>
    <div class="more-row" data-more hidden><button class="btn btn-line" type="button" data-next>Audit the next 30 trades</button></div>
    <?= View::info('How each fill is measured', '<p>For every leg of a swap, Tolltale loads the same pool\'s trades from 45 seconds before to 3 seconds after it (CoinGecko pool trades by time range). The benchmark is the midpoint of the last buy and the last sell by other wallets in earlier slots of the minute before, in token units, so no USD conversion enters.</p><p>A likely sandwich needs a wallet that trades your way and back in your slot, ends with a profit, and made you pay at least its own price. Its profit is split across everyone it caught in that slot. Network fees and Jito tips come from each transaction on Solana.</p><p><a href="' . h(tt_url('/method#audit')) . '">The full method</a></p>', 'info') ?>
  </section>

  <section class="panel" id="profit" aria-labelledby="xpnl-h">
    <div class="panel-head"><?= View::h2('xpnl-h', 'exit', 'Profit if it sold now') ?><span class="muted small">Profit on paper, minus what selling would really cost today</span></div>
    <div data-xpnl><p class="loading-note">Joining CoinGecko wallet PnL with live sell quotes for each holding.</p><div class="skel-lines"><i></i><i></i></div></div>
    <?= View::info('How the profit is worked out', '<p>Profit on paper is the value of each holding at the market price minus its cost: the balance held now times the average buy price from the CoinGecko wallet PnL endpoint. What it could take home (exit PnL) takes off what selling it now would really cost: the gap between that value and a live Jupiter quote for the whole balance. It is the profit you could bank today, not the one on the chart.</p>', 'info') ?>
  </section>

  <section class="panel" aria-labelledby="pnl-h">
    <div class="panel-head"><?= View::h2('pnl-h', 'pulse', 'Profit and loss on Solana, all time') ?></div>
    <div data-pnl><div class="skel-lines"><i></i><i></i></div></div>
    <?= View::info('About this PnL', '<p>PnL by wallet from the CoinGecko API: realized and unrealized, across every token this wallet traded on Solana, all time.</p>', 'info') ?>
  </section>
<?php endif; ?>
</div>
