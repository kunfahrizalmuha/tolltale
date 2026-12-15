<?php
$sol = MINT_SOL;
$stops = array(
    array('Find', 'Know what you are buying before you buy it.', array(
        array('/', 'Toll board', 'What buying and selling straight back costs on popular tokens'),
        array('/token/' . $sol, 'Risk checks', 'Can the makers print more, freeze your coins or take them? Read from the blockchain'),
        array('/token/' . $sol . '#whale-h', 'Whale exit drill', 'What the biggest holders would get if they sold everything today'),
        array('/compare', 'Compare', 'Up to four tokens side by side: which is cheapest to trade'),
        array('/screener', 'Screener', 'Your own rules sort every token into pass, watch or avoid'),
        array('/pulse', 'Pulse', 'Brand-new tokens, with how much real money stands behind each'),
        array('/radar', 'Radar', 'What is going up or down today, and what it costs to get in and out'),
        array('/stocks#gaps', 'Weekend gaps', 'Stock tokens trade all weekend: how well they guessed Monday'),
    )),
    array('Size', 'Choose an amount you can get back out of.', array(
        array('/token/' . $sol . '#exit-h', 'How much can you sell?', 'The biggest sale that loses at most 1%, 3% or 10%'),
        array('/token/' . $sol . '#vol-h', 'Position sizer', 'How much to buy so one bad day costs only what you accept'),
        array('/token/' . $sol . '#backtest', 'Backtester', 'Would a simple trading rule have worked last month, after costs?'),
        array('/token/' . $sol . '#hedge-h', 'Hedge finder', 'How to protect a token against SOL falling, and what that costs'),
        array('/cohort', 'Launch backtest', 'Buying every new token at launch: what really happened, failures included'),
        array('/risk', 'Portfolio risk', 'How much your whole portfolio could lose on a bad day'),
    )),
    array('Execute', 'See every cost before you approve a trade.', array(
        array('/token/' . $sol . '#trade', 'Guarded swap', 'A live price, the least you will receive, and a test run before you sign'),
        array('/token/' . $sol . '#unwind', 'Entry and exit planner', 'Split a big buy or sale into smaller pieces that cost less'),
        array('/docs#blinks', 'Blinks', 'A link with buy buttons that works wherever you share it'),
        array('/funding', 'Futures fees', 'What futures traders pay each other, and when that pays you'),
        array('/token/' . $sol . '#cex-h', 'Solana against exchanges', 'Is a big order cheaper on Solana or on Binance and co.?'),
        array('/token/' . $sol . '#live', 'Live trades', 'Every trade as it happens'),
        array('/token/' . $sol . '#ladder', 'Sell in steps', 'Orders that sell a little more each time the price rises'),
        array('/token/' . $sol . '#stop', 'Stop-loss', 'Sell automatically if the price falls to a level you pick'),
    )),
    array('Manage', 'Know what you would really get back.', array(
        array('/wallet', 'Wallet check', 'What your past trades really cost, and what selling everything returns'),
        array('/watchlist', 'Watchlist', 'Your coins at the price you could really sell them, with alerts'),
        array('/profile', 'Profile and demo', 'Practice with test money, see your positions and get alerts on Telegram'),
        array('/treasury', 'Dollar coins and staked SOL', 'What selling a large amount of each one costs'),
        array('/stocks', 'Stock tokens and gold', 'Tokens of real shares and gold, against the real price'),
        array('/lp', 'Liquidity pools', 'Lending your tokens to a pool: fees earned against what you lose'),
        array('/treasury#depeg', 'Dollar coins off $1', 'How far each dollar coin slipped below $1 in 90 days'),
    )),
);
$faq = array(
    array('I am new to crypto. Where do I start?', 'Type a token you have heard of (SOL, JUP, BONK) in the box above and read the straight answer. Then open Start here for the ideas in two minutes, or practice with test money in your profile. You can also use everything from Telegram.'),
    array('Is Tolltale free, and do I need an account?', 'Every page, the API, the MCP server and the CLI are free, with no sign-up. You only connect a wallet to sign a swap or a recurring order.'),
    array('Does Tolltale ever hold my funds?', 'Never. Swaps and recurring orders are Jupiter transactions your own wallet signs and sends. Tolltale builds nothing it can spend.'),
    array('Where do the numbers come from?', 'Market and on-chain data from the CoinGecko API (on-chain data by GeckoTerminal), live quotes and swap transactions from Jupiter, and mint and transaction facts read straight from Solana. Every page says where each number comes from and when it was taken.'),
    array('Why is the toll different from the price impact my wallet shows?', 'Price impact covers one leg and only the move in the pool. The toll is what you actually lose: fees and impact on the way in and on the way out, measured with real quotes in the same second.'),
    array('Why not use CoinGecko\'s price as the fair price?', 'A cached price can lag a fast market by a percent, which would make a 0.01% swap look like a 1% toll. Tolltale measures tolls against the live midpoint of two quotes and shows the gap to CoinGecko separately.'),
    array('Can my AI agent use it?', 'Yes. Add the MCP server to Claude Code, Claude Desktop or Cursor and ask things like "what does a $5,000 round trip in WIF cost?" or "plan how to sell $500k of JUP under 1% per tranche".'),
);
?>
<section class="hero wrap">
  <div class="hero-copy">
    <h1>What a Solana trade really costs, before and after you click.</h1>
    <p class="hero-new"><a class="btn btn-line btn-sm" href="<?= h(tt_url('/learn')) ?>"><?= View::icon('info') ?>New here? The two-minute guide</a></p>
    <p class="lede">Every time you buy or sell a token, a little money is lost on the way: fees, and the price moving against you. Tolltale shows exactly how much, in dollars, before you trade, so there are no surprises. Prices come live from Jupiter and market data from CoinGecko.</p>
    <form class="big-search" role="search" action="<?= h(tt_url('/')) ?>" data-search>
      <label class="sr" for="q-hero">Token name, mint or wallet address</label>
      <?= View::icon('search', 'search-ic') ?>
      <input id="q-hero" name="q" type="search" placeholder="Search a token or wallet" autocomplete="off" spellcheck="false" enterkeyhint="search">
      <button class="btn btn-toll" type="submit">Check a token</button>
      <div class="suggest" role="listbox" hidden></div>
    </form>
    <p class="hint">Try <a href="<?= h(tt_url('/token/JUPyiwrYJFskUPiHa7hkeR8VUtAeFoSYbKedZNsDvCN')) ?>">JUP</a>, <a href="<?= h(tt_url('/token/DezXAZ8z7PnrnRJjz3wXBoRgixCa6xjnB7YaB1pPB263')) ?>">BONK</a> or <a href="<?= h(tt_url('/token/EKpQGSJtjMFqKZ9KQanSqYXRcF8fBopzLHYxdM65zcjm')) ?>">WIF</a>, or <a href="<?= h(tt_url('/wallet')) ?>">audit a wallet</a>.</p>
  </div>
  <aside class="hero-slip" aria-labelledby="slip-h" data-hero-slip>
    <div class="slip">
      <p class="slip-kicker" id="slip-h">Dearest round trip on the board right now</p>
      <div class="skel-lines" data-skel><i></i><i></i><i></i><i></i><i></i></div>
    </div>
  </aside>
</section>

<section class="wrap block ask" aria-labelledby="ask-h">
  <div class="ask-card">
    <div class="ask-head">
      <h2 id="ask-h">Should I trade it? Get a straight answer</h2>
      <p class="muted">Pick a token and an amount. One clear answer in everyday words: what it costs, how easy it is to sell, and the risk that matters.</p>
    </div>
    <form class="ask-form" data-ask novalidate>
      <label>Token<input type="search" data-in="q" value="SOL" placeholder="SOL, JUP, BONK or a token address" autocomplete="off" spellcheck="false"></label>
      <label>Amount (USD)<input type="number" data-in="usd" value="1000" min="1" max="1000000" step="any" inputmode="decimal" enterkeyhint="go"></label>
      <button class="btn btn-toll" type="submit" data-ask-btn>Get the answer</button>
    </form>
    <div class="amt-chips" role="group" aria-label="Pick an amount">
      <p class="hint">Any amount from $1 to $1,000,000, or one tap:</p>
      <button class="amt-chip" type="button" data-usd="100">$100</button>
      <button class="amt-chip" type="button" data-usd="1000">$1,000</button>
      <button class="amt-chip" type="button" data-usd="10000">$10,000</button>
    </div>
    <div data-ask-out aria-live="polite"><div class="skel-lines"><i></i><i></i><i></i></div></div>
  </div>
</section>

<section class="signband" aria-labelledby="now-h">
  <div class="wrap">
    <h2 id="now-h" class="signband-h"><?= View::mark() ?>Right now on Solana</h2>
    <dl class="signs">
      <div><dt>Most expensive token to trade now, $1,000 in and out</dt><dd data-stat="toll"><i class="sk"></i></dd></div>
      <div><dt>Costliest dollar coin to sell, $1 million</dt><dd data-stat="stable"><i class="sk"></i></dd></div>
      <div><dt>What SOL futures traders pay each other, a year</dt><dd data-stat="funding"><i class="sk"></i></dd></div>
      <div><dt>Biggest gap between a stock token and the real share</dt><dd data-stat="stocks"><i class="sk"></i></dd></div>
    </dl>
    <p class="signband-src">Live from Jupiter quotes and the CoinGecko API.</p>
  </div>
</section>

<section class="wrap block" aria-labelledby="board-h">
  <div class="sec-head">
    <div>
      <h2 id="board-h" class="h3-ic"><?= View::icon('board', 'h-ic') ?>Toll board</h2>
      <p class="muted">Buy with USDC, sell straight back. What you lose is the toll. Six majors plus the Solana pools trending on GeckoTerminal.</p>
    </div>
    <p class="status" data-board-status><span class="dot"></span><span data-status-text>Asking Jupiter for live quotes</span></p>
  </div>
  <div class="table-wrap">
    <table class="board-table sticky-head">
      <caption class="sr">Round-trip cost by trade size</caption>
      <thead>
        <tr>
          <th scope="col" class="t-left">Token</th>
          <th scope="col">$100</th>
          <th scope="col">$1,000</th>
          <th scope="col">$10,000</th>
          <th scope="col" class="hide-sm">Rise needed to break even ($1k)</th>
        </tr>
      </thead>
      <tbody data-board-body>
        <?php for ($i = 0; $i < 10; $i++): ?>
          <tr class="skel-row"><td class="t-left"><i class="sk w60"></i></td><td><i class="sk"></i></td><td><i class="sk"></i></td><td><i class="sk"></i></td><td class="hide-sm"><i class="sk"></i></td></tr>
        <?php endfor; ?>
      </tbody>
    </table>
  </div>
  <p class="board-legend muted small">Lower is cheaper. A figure in amber costs 3% or more: $30 or more lost on every $1,000 traded.</p>
  <?= View::info('How the toll board works', '<p>For each token Tolltale asks Jupiter what $100, $1,000 and $10,000 of USDC buys, then what selling exactly those tokens returns. The toll is the share you lose: pool fees and price impact on both legs, on the routes Jupiter would use right now.</p><p>Quotes from Jupiter, refreshed every 10 minutes. Trending pools and token data provided by <a href="https://www.geckoterminal.com" target="_blank" rel="noopener">GeckoTerminal</a> via the CoinGecko API. <a href="' . h(tt_url('/method#roundtrip')) . '">The full method</a>.</p>', 'info') ?>
</section>

<section class="wrap block" aria-labelledby="road-h">
  <h2 id="road-h">Four gates on the way through a trade</h2>
  <p class="muted road-lede">Every position passes the same gates. Each has a toll, and a tool that shows it.</p>
  <ol class="road">
    <?php foreach ($stops as $i => $s): ?>
      <li class="gate card" data-expandable>
        <div class="gate-head"><span class="gate-mark" aria-hidden="true"><?= View::mark() ?></span><span class="gate-no">Gate <?= $i + 1 ?></span><h3><?= h($s[0]) ?></h3></div>
        <p class="gate-why"><?= h($s[1]) ?></p>
        <ul class="gate-tools">
          <?php foreach ($s[2] as $j => $t): ?>
            <li<?= $j >= 3 ? ' class="gate-extra"' : '' ?>><a href="<?= h(tt_url($t[0])) ?>"><b><?= h($t[1]) ?></b><span><?= h($t[2]) ?></span></a></li>
          <?php endforeach; ?>
        </ul>
        <?php if (count($s[2]) > 3): ?>
          <button class="btn btn-line btn-sm gate-more" type="button" data-expand aria-expanded="false" data-more="All <?= count($s[2]) ?> tools for this step" data-less="Show fewer">All <?= count($s[2]) ?> tools for this step</button>
        <?php endif; ?>
      </li>
    <?php endforeach; ?>
  </ol>
</section>

<section class="wrap block" aria-labelledby="who-h">
  <h2 id="who-h">Who it is for</h2>
  <div class="card-grid card-grid-2 roles">
    <a class="card card-link" href="<?= h(tt_url('/token/' . $sol)) ?>">
      <h3><?= View::icon('swap') ?>Traders</h3>
      <p>Check the round trip and the exit before you buy, size from volatility with the toll counted, swap with the worst case on screen, and audit what last month's fills really cost.</p>
      <span class="card-go">Start with a token check <?= View::icon('chev', 'go-ic') ?></span>
    </a>
    <a class="card card-link" href="<?= h(tt_url('/lp')) ?>">
      <h3><?= View::icon('pool') ?>Liquidity providers</h3>
      <p>Every pool of a pair on Raydium, Orca and Meteora side by side: 30 days of fees at real volume against the impermanent loss from the real price path.</p>
      <span class="card-go">Open the LP planner <?= View::icon('chev', 'go-ic') ?></span>
    </a>
    <a class="card card-link" href="<?= h(tt_url('/treasury')) ?>">
      <h3><?= View::icon('exit') ?>Treasuries and large holders</h3>
      <p>What selling $10k to $1M of a stablecoin or an LST costs, an entry and exit planner that runs as a Jupiter recurring order, and a stress test of the whole book.</p>
      <span class="card-go">Open the treasury desk <?= View::icon('chev', 'go-ic') ?></span>
    </a>
    <a class="card card-link" href="<?= h(tt_url('/docs')) ?>">
      <h3><?= View::icon('api') ?>Builders and agents</h3>
      <p>The same numbers as a free JSON API with an OpenAPI spec, an MCP server with <?= count(Mcp::tools()) ?> tools, a one-file CLI and Blinks.</p>
      <span class="card-go">Read the docs <?= View::icon('chev', 'go-ic') ?></span>
    </a>
  </div>
</section>

<section class="wrap block" aria-labelledby="check-h">
  <h2 id="check-h">Numbers you can check</h2>
  <p class="muted road-lede">The bar for this kind of tool is that the numbers are right. Four places where the easy number was wrong, and what Tolltale shows instead:</p>
  <div class="card-grid card-grid-2 checks-grid">
    <article class="card">
      <h3><?= View::icon('toll') ?>A cached price is not a cost</h3>
      <p>Selling 122 SOL at 0.017% price impact, measured against CoinGecko's cached price, which lagged the market by 1%.</p>
      <div class="ba"><div class="was"><span>Looked like</span><b>$48.47 toll</b></div><div class="is"><span>Against the live midpoint</span><b>$0.60</b></div></div>
    </article>
    <article class="card">
      <h3><?= View::icon('bot') ?>Not every same-slot pair is a sandwich</h3>
      <p>19,296 recent trades across 80 pools. Every flag was a market maker trading both ways at a loss; a real sandwich needs a profit and a victim paying its price.</p>
      <div class="ba"><div class="was"><span>Naive scan</span><b>42 sandwiches</b></div><div class="is"><span>With both tests</span><b>0</b></div></div>
    </article>
    <article class="card">
      <h3><?= View::icon('shield') ?>A ticker is not a token</h3>
      <p>Searching "wif" first found a copycat. Token pages now flag a token when a busier one shares its ticker, and search ranks the real one first.</p>
      <div class="ba"><div class="was"><span>Copycat $100 round trip</span><b>12.7%</b></div><div class="is"><span>Real $WIF</span><b>0.32%</b></div></div>
    </article>
    <article class="card">
      <h3><?= View::icon('stocks') ?>A stock token is not always one share</h3>
      <p>Issuers fold dividends and splits into a multiplier on the Solana mint. Tolltale reads it from chain before comparing prices.</p>
      <div class="ba"><div class="was"><span>SanDisk token, no multiplier</span><b>about +700%</b></div><div class="is"><span>With the 8.0 multiplier</span><b>+1.2%</b></div></div>
    </article>
  </div>
  <p><a class="btn btn-line" href="<?= h(tt_url('/method')) ?>"><?= View::icon('method') ?>Every formula on the method page</a></p>
</section>

<section class="wrap block dev" aria-labelledby="dev-h">
  <div class="dev-copy">
    <h2 id="dev-h">Ask your agent what a trade costs</h2>
    <p class="muted"><?= count(Mcp::tools()) ?> read-only MCP tools, a JSON API with an OpenAPI spec and a one-file CLI. Free, no key.</p>
    <p class="dev-links"><a class="btn btn-toll" href="<?= h(tt_url('/docs')) ?>"><?= View::icon('api') ?>Read the docs</a> <a class="btn btn-line" href="<?= h(tt_url('/openapi.json')) ?>"><?= View::icon('download') ?>openapi.json</a></p>
  </div>
  <div class="code"><button class="btn btn-line code-copy" type="button" data-copy="claude mcp add --transport http tolltale <?= h(tt_abs_url('/mcp')) ?>"><?= View::icon('copy') ?>Copy</button><pre><code>claude mcp add --transport http tolltale <?= h(tt_abs_url('/mcp')) ?>

&gt; Plan how to sell $500k of JUP without
  losing more than 1% per tranche.</code></pre></div>
</section>

<section class="wrap block" aria-labelledby="faq-h">
  <h2 id="faq-h">Questions</h2>
  <div class="faq card">
    <?php foreach ($faq as $q): ?>
      <?= View::info($q[0], '<p>' . h($q[1]) . '</p>', 'info') ?>
    <?php endforeach; ?>
  </div>
</section>

<section class="wrap block cta" aria-labelledby="cta-h">
  <h2 id="cta-h">Check the toll before you pay it.</h2>
  <p class="cta-links"><a class="btn btn-toll" href="<?= h(tt_url('/token/' . $sol)) ?>"><?= View::icon('toll') ?>Check a token</a> <a class="btn btn-line" href="<?= h(tt_url('/wallet')) ?>"><?= View::icon('wallet') ?>Audit a wallet</a> <a class="btn btn-line" href="<?= h(tt_url('/watchlist')) ?>"><?= View::icon('bell') ?>Start a watchlist</a></p>
</section>
