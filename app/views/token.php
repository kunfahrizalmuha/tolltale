<?php
/** @var string $mint @var array|null $ov */
$t = $ov && !empty($ov['found']) ? $ov['token'] : null;
?>
<div class="wrap" data-mint="<?= h($mint) ?>">
  <header class="tok-head tok-head-token">
    <div class="tok-id">
      <?php if ($t && $t['image']): ?><img class="tok-img" src="<?= h($t['image']) ?>" alt="" width="48" height="48" decoding="async"><?php else: ?><span class="tok-img tok-img-empty" aria-hidden="true"></span><?php endif; ?>
      <div>
        <h1><span data-f="symbol"><?= $t ? h($t['symbol']) : '<i class="sk w40"></i>' ?></span> <span class="tok-name" data-f="name"><?= $t ? h($t['name']) : '' ?></span></h1>
        <p class="addr"><span class="mono"><?= h(View::short($mint)) ?></span>
          <button class="link-btn" type="button" data-copy="<?= h($mint) ?>" aria-label="Copy mint address"><?= View::icon('copy') ?></button>
          <a class="link-btn" href="https://solscan.io/token/<?= h($mint) ?>" target="_blank" rel="noopener" aria-label="Open on Solscan"><?= View::icon('external') ?></a>
        </p>
      </div>
    </div>
    <dl class="facts" data-facts>
      <div><dt>Price</dt><dd data-f="price"><i class="sk"></i></dd></div>
      <div><dt>24h</dt><dd data-f="change"><i class="sk"></i></dd></div>
      <div><dt>Verified liquidity</dt><dd data-f="liq"><i class="sk"></i></dd></div>
      <div><dt>24h volume</dt><dd data-f="vol"><i class="sk"></i></dd></div>
      <div><dt>FDV</dt><dd data-f="fdv"><i class="sk"></i></dd></div>
    </dl>
    <div class="tok-actions" data-expandable>
      <a class="btn btn-toll" href="#trade">Buy or sell</a>
      <button class="btn btn-line" type="button" data-watch-add><?= View::icon('bell') ?>Watch</button>
      <button class="btn btn-line" type="button" data-share><?= View::icon('share') ?>Share</button>
      <a class="btn btn-line act-extra" href="<?= h(tt_url('/compare?m=' . $mint)) ?>"><?= View::icon('board') ?>Compare</a>
      <?php $tgLink = Tg::deepLink('t_' . $mint); if ($tgLink): ?><a class="btn btn-line act-extra" href="<?= h($tgLink) ?>" target="_blank" rel="noopener" data-tip="Open this token card in the Tolltale Telegram bot"><?= View::icon('send') ?>Telegram</a><?php endif; ?>
      <button class="btn btn-line act-more" type="button" data-expand aria-expanded="false" data-more="More" data-less="Less">More</button>
    </div>
  </header>

  <nav class="toc jump" aria-label="On this page">
    <a href="#verdict">Straight answer</a>
    <a href="#scan">Safety and holders</a>
    <a href="#cost">Cost at your size</a>
    <a href="#exit">How much you can sell</a>
    <a href="#trade">Buy or sell</a>
    <a href="#stop">Stop-loss</a>
    <a href="#unwind">Sell in steps</a>
    <a href="#backtest">Backtest</a>
    <a href="#live">Live trades</a>
    <a href="#pools">Where it trades</a>
  </nav>

  <section class="panel verdict" id="verdict" aria-labelledby="verdict-h" data-verdict>
    <div class="panel-head"><?= View::h2('verdict-h', 'shield', 'Should I trade it? The straight answer') ?><span class="muted small" data-verdict-size></span></div>
    <div data-verdict-body><p class="loading-note">Working out what it costs, how easy it is to sell and the main risk, in plain words.</p></div>
  </section>

  <section class="panel" id="scan" aria-labelledby="scan-h" data-lazy="scan">
    <div class="panel-head"><?= View::h2('scan-h', 'search', 'Token scan: who launched it, who holds it, who bought first') ?><span class="muted small" data-scan-when></span></div>
    <div data-scan>
      <p class="loading-note">Reading the launch, the developer wallet, the top holders and the first 70 buyers from CoinGecko, then their balances on Solana right now. About ten seconds the first time.</p>
      <div class="skel-lines"><i></i><i></i><i></i></div>
    </div>
    <?= View::info('Where the scan comes from', '<p>Launchpad, graduation, developer wallet, GT Score, socials, holder count and the top 20 holders come from GeckoTerminal token info and top holders via the CoinGecko API; price moves, buys and sells per hour from its pool data; the all-time high from CoinGecko for listed coins, otherwise from the launch and main pool candles since launch.</p><p>The first 70 buyers are read from CoinGecko pool trades by time range, starting at the launch pool\'s first second. Their balances, and the top holders\' balances, are read from each wallet\'s token account on Solana now. Snipers bought in the first three blocks; bundled wallets in the launch block itself. A fresh wallet made its first transaction less than 1 or 7 days ago (wallets with 100 or more transactions count as established).</p>', 'info') ?>
  </section>

  <div class="tok-grid">
    <section class="panel slip-panel" id="cost" aria-labelledby="toll-h">
      <div class="panel-head">
        <?= View::h2('toll-h', 'toll', 'The toll at your size') ?>
        <div class="seg" role="radiogroup" aria-label="Trade size" data-sizes>
          <?php foreach (array(100, 500, 1000, 5000, 10000, 25000, 50000) as $i => $s): ?>
            <button type="button" role="radio" aria-checked="<?= $s === 1000 ? 'true' : 'false' ?>" data-size="<?= $s ?>">$<?= $s >= 1000 ? ($s / 1000) . 'k' : $s ?></button>
          <?php endforeach; ?>
        </div>
      </div>
      <div class="slip" data-slip>
        <p class="loading-note" data-tolls-note>Asking Jupiter for 14 live quotes: a buy and a sell back at seven sizes.</p>
        <div class="skel-lines"><i></i><i></i><i></i><i></i><i></i><i></i></div>
      </div>
    </section>

    <section class="panel" id="exit" aria-labelledby="exit-h">
      <div class="panel-head"><?= View::h2('exit-h', 'exit', 'How much can you sell?') ?></div>
      <div class="exit-grid" data-exit>
        <div><span class="lbl">1% loss</span><b><i class="sk"></i></b></div>
        <div><span class="lbl">3% loss</span><b><i class="sk"></i></b></div>
        <div><span class="lbl">10% loss</span><b><i class="sk"></i></b></div>
      </div>
      <div class="chart" data-exit-chart aria-hidden="true"></div>
      <form class="inline-alert" data-toll-alert novalidate>
        <span><?= View::icon('bell') ?>Alert me when selling</span>
        <input type="number" inputmode="decimal" min="100" step="any" value="10000" aria-label="Sale size in USD" data-in="usd">
        <span>costs more than</span>
        <input type="number" inputmode="decimal" min="0.1" step="0.1" value="3" aria-label="Loss limit in percent" data-in="level"><span>%</span>
        <button class="btn btn-line" type="submit">Set alert</button>
      </form>
      <?= View::info('What these numbers mean', '<p>The largest sale before the loss passes 1%, 3% and 10%, fees and price impact included. Loss is measured against the midpoint of a $100 round trip quoted in the same second, so a lagging cached price cannot distort it.</p><p>Each dot on the curve is a live Jupiter sell quote. For deep tokens Tolltale adds quotes worth $100,000, $250,000 and $1,000,000.</p><p><a href="' . h(tt_url('/method#exit')) . '">The full method</a></p>', 'info') ?>
    </section>
  </div>

  <section class="panel fold" id="unwind" aria-labelledby="unwind-h">
    <div class="panel-head"><?= View::h2('unwind-h', 'unwind', 'Entry and exit planner') ?>
      <div class="seg" role="radiogroup" aria-label="Plan a buy or a sale" data-plan-side>
        <button type="button" role="radio" aria-checked="true" data-ps="sell">Exit</button>
        <button type="button" role="radio" aria-checked="false" data-ps="buy">Entry</button>
      </div>
    </div>
    <div class="trade-grid">
      <form class="sizer" data-unwind novalidate>
        <label><span data-plan-label>Position to sell (USD)</span><input type="number" inputmode="decimal" min="100" step="any" value="250000" data-in="usd"></label>
        <label><span data-plan-loss>Largest loss per tranche (%)</span><input type="number" inputmode="decimal" min="0.1" max="20" step="0.1" value="1" data-in="maxLoss"></label>
        <label>Share of daily volume to use (%)<input type="number" inputmode="decimal" min="1" max="50" step="1" value="10" data-in="participation"></label>
        <button class="btn btn-toll btn-block" type="submit" data-unwind-btn>Plan the exit</button>
      </form>
      <div>
        <div class="slip" data-unwind-out aria-live="polite"><p class="muted">Enter a position size to compare selling it all now with selling it in tranches that each stay under your loss limit.</p></div>
        <?= View::info('When splitting helps, and when it does not', '<p>On a single pool, selling in pieces back to back moves the price exactly as far as one big sale. Splitting saves money only when other traders buy between your tranches and refill the pool, which is why the plan paces sales to a share of the daily volume.</p><p>Volume figures can include wash trading; a lower share is safer. The "all at once" loss comes from the same live quote curve as the exit sizes above, or from one extra quote for sizes past it.</p>', 'info') ?>
      </div>
    </div>
  </section>

  <div class="tok-grid">
    <section class="panel fold" id="ladder" aria-labelledby="ladder-h">
      <div class="panel-head"><?= View::h2('ladder-h', 'exit', 'Take-profit ladder as limit orders') ?></div>
      <form class="rule-form ladder-form" data-ladder novalidate>
        <label>Tokens to sell<input type="number" inputmode="decimal" min="0" step="any" data-in="tokens" placeholder="e.g. 50000"></label>
        <label>Rungs<select data-in="n"><option>2</option><option>3</option><option selected>4</option><option>6</option><option>8</option></select></label>
        <label>First rung above now (%)<input type="number" inputmode="decimal" min="0" max="500" step="1" value="5" data-in="from"></label>
        <label>Last rung above now (%)<input type="number" inputmode="decimal" min="0" max="1000" step="1" value="25" data-in="to"></label>
        <button class="btn btn-toll" type="submit">Plan the ladder</button>
      </form>
      <div data-ladder-out><p class="muted">Sell in steps as the price rises. Each rung becomes a Jupiter limit order your wallet signs; Jupiter fills it when the market reaches the price, and you can cancel any time.</p></div>
      <div data-orders></div>
      <?= View::info('How the rungs are checked', '<p>Rung prices are set from the live midpoint of the round-trip quotes. Each rung is checked against the exit curve: a rung larger than the biggest sale under 1% loss cannot fill close to its price, so it is flagged. Jupiter limit orders start at $5 and are placed through the Jupiter Trigger API; the order and its funds stay in your wallet until it fills or you cancel.</p>', 'info') ?>
    </section>
    <section class="panel" id="stop" aria-labelledby="stop-h">
      <div class="panel-head"><?= View::h2('stop-h', 'shield', 'Stop-loss') ?></div>
      <form class="rule-form ladder-form" data-stop novalidate>
        <label>Position (USD)<input type="number" inputmode="decimal" min="1" step="any" value="1000" data-in="usd"></label>
        <label>Stop below now (%)<input type="number" inputmode="decimal" min="0.5" max="90" step="0.5" value="10" data-in="stop"></label>
        <label>Slippage limit for the stop (%)<input type="number" inputmode="decimal" min="0.1" max="30" step="0.1" value="3" data-in="slip"></label>
        <label>Take profit above now (%), optional<input type="number" inputmode="decimal" min="1" max="1000" step="1" placeholder="none" data-in="tp"></label>
        <label class="check"><input type="checkbox" data-in="trail"> Trailing: the stop follows the price up</label>
        <button class="btn btn-toll" type="submit">Check the stop</button>
      </form>
      <div data-stop-out><p class="muted">Where to put a stop, what it sells for once it triggers after the exit toll at your size, and how often the last 30 days would have hit it.</p></div>
      <div data-stop-orders></div>
      <?= View::info('How the stop is checked', '<p>The stop price is the live midpoint less your distance. Once triggered, the position is sold at that price: the exit toll at that dollar size comes from the live Jupiter exit curve. The slippage limit sets the worst fill; below it the stop does not fill, which can happen when the price gaps through it.</p><p>Last 30 days: the days whose lowest price fell at least your distance below the previous day close, from 4 hour pool candles. A stop closer than the typical daily move (daily ATR) is often hit by noise.</p><p>On-chain orders use Jupiter Trigger V2 (stop, trailing stop, or take profit and stop together as one order). Your wallet signs a deposit into a Jupiter vault for your wallet; the tokens stay there until the order fills or you cancel. The server needs a Jupiter API key for this; stop alerts work without it.</p>', 'info') ?>
    </section>
    <section class="panel fold" id="recovery" aria-labelledby="rec-h" data-lazy="recovery">
      <div class="panel-head"><?= View::h2('rec-h', 'pulse', 'How fast the pool recovers') ?></div>
      <div data-rec><div class="skel-lines"><i></i><i></i><i></i></div></div>
      <?= View::info('How recovery is measured', '<p>For the largest trades of the last 24 hours (CoinGecko token trades above $10,000), the price move in the minute of the trade and the minutes until half of it reverted, from 1 minute pool candles. Arbitrage and new liquidity pull the price back; the faster that happens, the closer together tranches of a large order can go. A trade not back halfway within the window counts at the window length.</p>', 'info') ?>
    </section>
  </div>

  <section class="panel fold" aria-labelledby="rt-h">
    <div class="panel-head"><?= View::h2('rt-h', 'board', 'Round trip by size') ?><span class="muted small" data-quoted></span></div>
    <div class="table-wrap">
      <table class="data">
        <thead><tr><th class="t-left" scope="col">Size</th><th scope="col">You get back</th><th scope="col">Toll</th><th scope="col">Break-even move</th><th scope="col" class="hide-sm">Buy vs CoinGecko</th><th scope="col" class="t-left hide-md">Route (buy, then sell)</th></tr></thead>
        <tbody data-rt-body>
          <?php for ($i = 0; $i < 7; $i++): ?><tr class="skel-row"><td class="t-left"><i class="sk"></i></td><td><i class="sk"></i></td><td><i class="sk"></i></td><td><i class="sk"></i></td><td class="hide-sm"><i class="sk"></i></td><td class="t-left hide-md"><i class="sk w80"></i></td></tr><?php endfor; ?>
        </tbody>
      </table>
    </div>
    <p class="src" data-cg-lag></p>
    <h3 class="h3-ic depth-h"><?= View::icon('board', 'h-ic') ?>Depth from live quotes</h3>
    <div class="chart chart-depth" data-depth aria-hidden="true"></div>
    <?= View::info('How to read the depth chart', '<p>A virtual order book built from the same Jupiter quotes. The right side is what buying costs above the live midpoint, the left side what selling gives up below it, at each size. A steep wall close to the middle means deep liquidity; a fast climb means the price runs away from your size.</p>', 'info') ?>
  </section>

  <section class="panel fold" aria-labelledby="cex-h">
    <div class="panel-head"><?= View::h2('cex-h', 'swap', 'Solana pools against exchanges') ?><span class="muted small">Dollars it takes to move the price 2%</span></div>
    <div data-cex><p class="loading-note">Reading exchange order book depth from CoinGecko and lining it up with Jupiter.</p><div class="skel-lines"><i></i><i></i><i></i></div></div>
    <?= View::info('How the two sides are compared', '<p>Exchange depth is the order book volume within 2% of the price on each venue, from CoinGecko tickers with depth. Venues whose ticker CoinGecko flags as stale or anomalous are left out, and so is any venue with a published trust score below green.</p><p>Solana depth is the largest buy and sell on Jupiter that stays within 2% of the live midpoint, read from the same quotes as the round trip table. When Solana sells less than an exchange at 2%, a large exit is cheaper off chain, and the gap between them is what arbitrage bots will close after you trade.</p>', 'info') ?>
  </section>

  <div class="tok-grid">
    <section class="panel fold" aria-labelledby="flags-h">
      <div class="panel-head"><?= View::h2('flags-h', 'shield', 'Risk flags') ?></div>
      <ul class="flags" data-flags>
        <?php for ($i = 0; $i < 5; $i++): ?><li class="skel-flag"><i class="sk w60"></i><i class="sk w90"></i></li><?php endfor; ?>
      </ul>
      <?= View::info('Where these flags come from', '<p>Mint authority, freeze authority and Token-2022 extensions (permanent delegate, transfer fee, transfer hook, pausable) are read straight from the mint account on Solana.</p><p>Holder concentration, creator holdings, honeypot status and GT Score come from GeckoTerminal token info via the CoinGecko API. Pools are marked doubtful when their reported liquidity does not match their trading.</p>', 'info') ?>
    </section>

    <section class="panel fold" aria-labelledby="bots-h">
      <div class="panel-head"><?= View::h2('bots-h', 'bot', 'Bots in the main pool') ?></div>
      <div data-bots>
        <p class="loading-note">Reading the last 300 trades in the main pool and checking every slot for a sandwich.</p>
        <div class="skel-lines"><i></i><i></i><i></i></div>
      </div>
    </section>
  </div>

  <div class="tok-grid">
    <section class="panel fold" aria-labelledby="whale-h">
      <div class="panel-head"><?= View::h2('whale-h', 'exit', 'Whale exit drill') ?></div>
      <div data-whales><p class="loading-note">Reading the largest holders and quoting what dumping their bags would return.</p><div class="skel-lines"><i></i><i></i><i></i></div></div>
      <?= View::info('Read this with care', '<p>Top holders include exchanges, bridges, vesting contracts and burn addresses that may never sell on chain. The drill answers one question: if that wallet sold into today\'s pools, what would it get? A huge loss means the price you see cannot absorb the supply that exists.</p><p>Holders from the CoinGecko API (on-chain data by GeckoTerminal); sale values from live Jupiter quotes.</p>', 'info') ?>
    </section>
    <section class="panel fold" aria-labelledby="hedge-h">
      <div class="panel-head"><?= View::h2('hedge-h', 'shield', 'Hedge finder') ?></div>
      <div data-hedge><p class="loading-note">Measuring 30 days of hourly moves against SOL.</p><div class="skel-lines"><i></i><i></i><i></i></div></div>
      <?= View::info('How the hedge is sized', '<p>Beta and correlation come from 30 days of hourly returns of the main pool against the SOL/USDC pool. Shorting beta times your position in a SOL perpetual cancels the part of the moves SOL explains (correlation squared); what is left is the token\'s own risk. Funding is the OI weighted SOL rate from the funding desk: positive means the short collects it.</p><p>Routing savings compare a $10,000 Jupiter route with the best single pool (direct routes only).</p>', 'info') ?>
    </section>
  </div>

  <section class="panel fold" aria-labelledby="traders-h">
    <div class="panel-head"><?= View::h2('traders-h', 'wallet', 'Smart money check') ?><span class="muted small">Top traders by realized profit</span></div>
    <div data-traders><div class="skel-lines"><i></i><i></i><i></i></div></div>
  </section>

  <div class="tok-grid">
    <section class="panel fold" aria-labelledby="htrend-h" data-lazy="holdertrend">
      <div class="panel-head"><?= View::h2('htrend-h', 'wallet', 'Holder trend') ?><span class="muted small">30 days</span></div>
      <div data-htrend><div class="skel-lines"><i></i><i></i><i></i></div></div>
      <?= View::info('Why holders matter for an exit', '<p>The number of wallets holding the token each day, from the CoinGecko holder chart, next to the price over the same 30 days. A price that rises while holders leave is being carried by fewer wallets, and the exit gets crowded when they sell.</p>', 'info') ?>
    </section>
    <section class="panel fold" aria-labelledby="flow-h" data-lazy="flow">
      <div class="panel-head"><?= View::h2('flow-h', 'swap', 'Trade tape: who is buying') ?></div>
      <div data-flow><div class="skel-lines"><i></i><i></i><i></i></div></div>
      <?= View::info('How the tape is cut', '<p>Trades across every pool of the token in the last 24 hours, from CoinGecko token trades, in three cuts: every trade, trades above $1,000 and trades above $10,000. Each cut is the newest 300 trades, so small trades may cover minutes while whale trades cover the day; each row says the window it covers. Trades CoinGecko flags as anomalous are left out.</p>', 'info') ?>
    </section>
  </div>

  <div class="tok-grid">
    <section class="panel fold" aria-labelledby="supply-h" data-lazy="supply">
      <div class="panel-head"><?= View::h2('supply-h', 'exit', 'Supply not circulating yet') ?></div>
      <div data-supply><div class="skel-lines"><i></i><i></i><i></i></div></div>
      <?= View::info('How the overhang is read', '<p>From the CoinGecko supply breakdown: circulating supply, outstanding supply (issued) and total supply. Issued but not circulating is held by teams, treasuries or vesting contracts and can reach the market. It is valued at the current price and set against the largest sale the pools absorb under 10% loss, and against days of the token volume at a 10% share.</p>', 'info') ?>
    </section>
    <section class="panel fold" aria-labelledby="cgv-h" data-lazy="news">
      <div class="panel-head"><?= View::h2('cgv-h', 'journal', 'News and what the price did') ?></div>
      <div data-cgv><div class="skel-lines"><i></i><i></i><i></i></div></div>
      <?= View::info('About the price reaction', '<p>News, guides and insights from CoinGecko for this coin. The reaction is the price in the main pool 24 hours after the item was posted, and since then, from 4 hour candles. A headline that moved nothing is worth less than it sounds. Profile figures (rank, watchlists, sentiment, distance from the all-time high) come from the CoinGecko page data for the coin.</p>', 'info') ?>
    </section>
  </div>

  <section class="panel fold" aria-labelledby="vol-h">
    <div class="panel-head"><?= View::h2('vol-h', 'pulse', 'Volatility and position size') ?><span class="muted small" data-vol-pool></span></div>
    <div class="vol-grid">
      <div>
        <div class="chart chart-price" data-price-chart aria-hidden="true"><div class="skel-block"></div></div>
        <dl class="stats" data-vol-stats></dl>
        <h3 class="h3-ic hours-h"><?= View::icon('pulse', 'h-ic') ?>Busiest hours, UTC</h3>
        <div class="hours" data-hours aria-label="Average volume by hour of day, UTC"></div>
        <p class="muted small" data-hours-note></p>
      </div>
      <form class="sizer" data-sizer novalidate>
        <h3 class="h3-ic"><?= View::icon('sizer', 'h-ic') ?>Position sizer</h3>
        <?= View::info('How the sizer works', '<p>It solves for the size where hitting your stop costs exactly your risk budget, counting the round-trip toll as part of that loss, because you pay it for certain when you exit. Then it caps the size at the 3% exit size and the account size, and says which limit binds.</p><p>ATR is Wilder\'s 14 period average true range on the main pool\'s 1 hour, 4 hour or 1 day candles.</p>', 'info') ?>
        <label>Account size (USD)<input type="number" inputmode="decimal" min="1" step="any" value="10000" data-in="account"></label>
        <label>Risk per trade (%)<input type="number" inputmode="decimal" min="0.1" max="100" step="0.1" value="1" data-in="risk"></label>
        <label>Stop based on
          <select data-in="basis">
            <option value="1h">1 hour ATR (scalp)</option>
            <option value="4h" selected>4 hour ATR (swing)</option>
            <option value="1d">1 day ATR (position)</option>
            <option value="manual">My own stop %</option>
          </select>
        </label>
        <label data-mult-row>ATR multiple<input type="number" inputmode="decimal" min="0.5" max="10" step="0.5" value="2" data-in="mult"></label>
        <label data-manual-row hidden>Stop distance (%)<input type="number" inputmode="decimal" min="0.1" max="95" step="0.1" value="10" data-in="manual"></label>
        <div class="slip slip-sm" data-sizer-out aria-live="polite"><p class="muted small">Waiting for volatility and toll data.</p></div>
      </form>
    </div>
  </section>

  <section class="panel fold" id="backtest" aria-labelledby="bt-h">
    <div class="panel-head"><?= View::h2('bt-h', 'pulse', 'Backtest with the real toll') ?><span class="muted small">30 days of 4 hour candles from the main pool</span></div>
    <div class="trade-grid">
      <form class="sizer" data-bt novalidate>
        <label>Strategy
          <select data-in="strategy">
            <option value="sma">Trend: 6 and 30 bar moving average cross</option>
            <option value="breakout">Breakout: 20 bar high in, 10 bar low out</option>
            <option value="rsi">Mean reversion: RSI 14 under 30 in, over 55 out</option>
            <option value="hold">Buy and hold</option>
          </select>
        </label>
        <label>Size per trade (USD)<input type="number" inputmode="decimal" min="100" step="any" value="1000" data-in="size"></label>
        <button class="btn btn-toll btn-block" type="submit">Run the backtest</button>
      </form>
      <div>
        <div class="slip" data-bt-out aria-live="polite"><p class="muted">Pick a strategy. Every trade pays the round trip Jupiter quotes at your size right now, so you can see how much of the edge the toll eats.</p></div>
        <div class="chart" data-bt-chart aria-hidden="true"></div>
        <?= View::info('What this backtest does and does not tell you', '<p>Signals are read at a candle\'s close and filled at the next candle\'s open, so nothing peeks ahead. Each completed trade pays the live round trip at your size; an open trade is closed at the last price and pays it too.</p><p>Thirty days is a small sample and this token is one that still trades today, so the result is a description of the recent past, not a forecast. Use it to see how often a strategy can afford to trade at this toll.</p>', 'info') ?>
      </div>
    </div>
  </section>

  <section class="panel fold" id="live" aria-labelledby="live-h">
    <div class="panel-head"><?= View::h2('live-h', 'pulse', 'Live tape') ?><button class="btn btn-line btn-sm" type="button" data-live-btn aria-pressed="false"><span class="live-dot" aria-hidden="true"></span><span data-live-label>Watch live</span></button></div>
    <div class="live-stats" data-live-stats hidden></div>
    <div class="live-chart" data-live-chart aria-hidden="true"></div>
    <div data-live-out><p class="muted">Every trade in the main pool the moment it happens, streamed from CoinGecko. Watch it while you size an order: a burst of sells right before your buy is a price you should not chase.</p></div>
    <?= View::info('How the live tape works', '<p>Trades stream from the CoinGecko WebSocket (OnchainTrade channel) through the Tolltale server, which keeps the API key private, to this page. Each trade costs CoinGecko data credits, so a session pauses after three minutes or 900 trades and stops when this tab closes; press Watch live again to resume.</p>', 'info') ?>
  </section>

  <section class="panel" id="trade" aria-labelledby="trade-h">
    <div class="panel-head"><?= View::h2('trade-h', 'swap', 'Trade with the toll in view') ?></div>
    <div class="trade-grid">
      <form class="trade-form" data-trade novalidate>
        <div class="seg seg-wide" role="radiogroup" aria-label="Side">
          <button type="button" role="radio" aria-checked="true" data-side="buy">Buy</button>
          <button type="button" role="radio" aria-checked="false" data-side="sell">Sell</button>
        </div>
        <label><span data-amount-label>Pay with</span>
          <div class="amount-row">
            <input type="number" inputmode="decimal" min="0" step="any" placeholder="0.00" data-in="amount" aria-label="Amount">
            <span class="unit-chip" data-unit hidden><?= $t ? h($t['symbol']) : '' ?></span>
            <select data-in="pay" aria-label="Token you pay with">
              <?php // The other side of the trade can never be the token itself (SOL for SOL is not a trade). ?>
              <?php if ($mint !== MINT_SOL): ?><option value="<?= MINT_SOL ?>">SOL</option><?php endif; ?>
              <?php if ($mint !== MINT_USDC): ?><option value="<?= MINT_USDC ?>">USDC</option><?php endif; ?>
            </select>
          </div>
        </label>
        <label data-receive-row hidden>You receive<div data-receive-slot></div></label>
        <label>Slippage limit (%)
          <span class="muted small">The most the price may move against you before the swap cancels itself.</span>
          <input type="number" inputmode="decimal" min="0.1" max="10" step="0.1" value="1" data-in="slip">
          <span class="muted small" data-slip-hint></span>
        </label>
        <label class="check protect-row"><input type="checkbox" data-in="protect"> <span>Send privately (through Jito) <span class="muted small" data-protect-note>keeps the swap away from the public route bots watch; it goes through whole or not at all</span></span></label>
        <button class="btn btn-toll btn-block" type="submit" data-quote-btn>Get a live quote</button>
        <p class="muted small">Tolltale never holds your funds. Your wallet signs a Jupiter swap; nothing is sent until you approve it there.</p>
      </form>
      <div class="slip" data-trade-out aria-live="polite">
        <p class="muted">Enter an amount to see what you pay, the minimum you receive and the round trip at that size before anything is signed.</p>
      </div>
    </div>
  </section>

  <section class="panel fold" id="pools" aria-labelledby="pools-h">
    <div class="panel-head"><?= View::h2('pools-h', 'pool', 'Where it trades') ?></div>
    <div class="table-wrap">
      <table class="data">
        <thead><tr><th class="t-left" scope="col">Pool</th><th class="t-left" scope="col">DEX</th><th scope="col">Liquidity</th><th scope="col">24h volume</th><th scope="col" class="hide-sm">LP fee yield</th><th scope="col" class="hide-md">30 days of fees cover</th><th scope="col" class="hide-sm">Age</th></tr></thead>
        <tbody data-pools-body>
          <?php for ($i = 0; $i < 4; $i++): ?><tr class="skel-row"><td class="t-left"><i class="sk"></i></td><td class="t-left"><i class="sk"></i></td><td><i class="sk"></i></td><td><i class="sk"></i></td><td class="hide-sm"><i class="sk"></i></td><td class="hide-md"><i class="sk"></i></td><td class="hide-sm"><i class="sk"></i></td></tr><?php endfor; ?>
        </tbody>
      </table>
    </div>
    <p class="src">On-chain data provided by <a href="https://www.geckoterminal.com/solana/tokens/<?= h($mint) ?>" target="_blank" rel="noopener">GeckoTerminal</a>.</p>
    <?= View::info('How the LP check works', '<p>Fee yield is the pool\'s 24 hour volume times its fee tier, over its liquidity, a year out: what the average liquidity provider earns before the protocol\'s cut. The fee tier comes from the pool data or its name; where neither publishes it, the cell says so.</p><p>"30 days of fees cover" is the price move, up or down, at which a full-range position\'s impermanent loss equals 30 days of fees at today\'s volume. Concentrated positions earn more and lose more than this full-range figure. Compare it with the token\'s 30 day move in the volatility panel.</p>', 'info') ?>
    <?= View::info('Why some pools are marked', '<p>A pool is marked doubtful when it reports over $1M of liquidity but trades less than 1/500 of it a day, or when it prices the token more than 20% away from the market with under $50,000 of liquidity. Marked pools are left out of the verified liquidity total.</p>', 'info') ?>
  </section>
</div>
