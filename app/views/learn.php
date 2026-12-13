<?php
$sol = MINT_SOL;
$steps = array(
    array('1', 'Find', 'Look before you buy.', array(
        array('/', 'Toll board', 'what a trade costs on the main tokens right now'),
        array('/pulse', 'Pulse', 'brand-new tokens, with how much money really backs them'),
        array('/radar', 'Radar', 'what is moving and trending, next to what it costs to trade'),
        array('/screener', 'Screener', 'your own rules, applied to every token'),
    )),
    array('2', 'Size', 'Decide how much, so you can get out again.', array(
        array('/token/' . $sol . '#exit-h', 'How much can you sell?', 'the largest sale that loses at most 1%, 3% or 10%'),
        array('/token/' . $sol . '#vol-h', 'Position sizer', 'a size that fits the risk you accept'),
        array('/risk', 'Portfolio risk', 'how much your whole book could lose on a bad day'),
    )),
    array('3', 'Execute', 'Trade with every cost on screen first.', array(
        array('/token/' . $sol . '#trade', 'Guarded swap', 'a live quote, the worst case, then a simulation before you sign'),
        array('/token/' . $sol . '#live', 'Live tape', 'every trade as it happens'),
        array('/token/' . $sol . '#ladder', 'Limit order ladder', 'sell in steps as the price rises'),
    )),
    array('4', 'Manage', 'Know what you would really get back.', array(
        array('/wallet', 'Wallet check', 'what it holds, what its trades cost, profit, pool deposits and daily risk'),
        array('/watchlist', 'Watchlist', 'your positions at the price you could sell them, with alerts'),
        array('/journal', 'Fill journal', 'every swap you made here: the quote against what arrived'),
    )),
);
$words = Glossary::words();
?>
<div class="wrap">
  <section class="intro">
    <h1>Start here: Tolltale in two minutes</h1>
    <p class="lede">The price on a chart is not the price you get. Every buy and every sell on Solana loses a little to pools, price impact, bots and fees. Tolltale measures that loss with real quotes, before you trade and after, so you can decide with the real numbers.</p>
  </section>

  <section class="panel learn-idea" aria-labelledby="idea-h">
    <h2 id="idea-h">The one idea</h2>
    <div class="idea-grid">
      <div class="idea-step"><span>You put in</span><b>$1,000</b><small>buy a token</small></div>
      <div class="idea-arrow" aria-hidden="true"><?= View::icon('next') ?></div>
      <div class="idea-step"><span>You sell it straight back</span><b>$990</b><small>same second, price unchanged</small></div>
      <div class="idea-arrow" aria-hidden="true"><?= View::icon('next') ?></div>
      <div class="idea-step toll"><span>The toll</span><b>$10 (1%)</b><small>lost to fees and price impact</small></div>
    </div>
    <p class="muted">That $10 is the round trip. The price has to rise 1% before you make anything. On some tokens it is 0.01%; on thin ones it can be 20%. Tolltale shows it for any token and any size.</p>
  </section>

  <section class="panel" aria-labelledby="how-h">
    <h2 id="how-h">How Tolltale works, in four steps</h2>
    <ol class="how-steps">
      <li><b>1. You ask.</b> Pick a token you have heard of and an amount, say $1,000 of SOL.</li>
      <li><b>2. Tolltale asks the market.</b> It asks Jupiter, the service that finds the best price across every exchange on Solana: what would $1,000 buy, and what would selling exactly that back return? Both answers come back in about a second.</li>
      <li><b>3. You see the real cost.</b> The difference is what trading costs you, in dollars. Next to it: how much you could sell at once, how much the price usually swings, and any red flags about the token itself.</li>
      <li><b>4. You decide.</b> If you trade, your own wallet asks you to approve it. Tolltale never holds or touches your money. You can also practise first with test money.</li>
    </ol>
    <p class="muted">That is all a "round trip" or a "toll" means on this site: buy, sell straight back, and count what is missing.</p>
  </section>

  <section class="learn-steps" aria-labelledby="steps-h">
    <h2 id="steps-h" class="learn-h">Four steps, and where to do each one</h2>
    <div class="card-grid card-grid-2">
      <?php foreach ($steps as $s): ?>
        <article class="card learn-step">
          <h3><span class="step-no"><?= h($s[0]) ?></span><?= h($s[1]) ?></h3>
          <p><?= h($s[2]) ?></p>
          <ul>
            <?php foreach ($s[3] as $l): ?><li><a href="<?= h(tt_url($l[0])) ?>"><b><?= h($l[1]) ?></b></a><span>: <?= h($l[2]) ?></span></li><?php endforeach; ?>
          </ul>
        </article>
      <?php endforeach; ?>
    </div>
  </section>

  <section class="panel" aria-labelledby="safe-h">
    <h2 id="safe-h">Is it safe?</h2>
    <ul class="safe-list">
      <li><b>Tolltale never holds your money.</b> Swaps and orders are Jupiter transactions your own wallet signs and sends.</li>
      <li><b>Every swap is simulated first.</b> If it would fail (not enough SOL, price moved too far), you see why before signing anything.</li>
      <li><b>You do not need to connect a wallet</b> to look at anything. Only to trade.</li>
      <li><b>Your watchlist, alerts and journal stay in your browser.</b> Nothing is stored on a server.</li>
      <li><b>Every number is a measurement, not advice.</b> Each page says where its numbers come from and how old they are.</li>
    </ul>
    <p class="muted small">Look for the <span class="guide-btn static"><?= View::icon('info') ?><span>Guide</span></span> button next to every panel title: it explains that panel in plain words, with an example.</p>
  </section>

  <section class="panel" id="tech" aria-labelledby="tech-h">
    <h2 id="tech-h">The tech, in plain words</h2>
    <div class="tech-grid">
      <div><h3>Solana</h3><p>A blockchain: a shared public record of who owns which token, kept by thousands of computers. Trades on it cost fractions of a cent and settle in about a second.</p></div>
      <div><h3>Tokens and pools</h3><p>A token is a digital asset, like SOL or JUP. Most trades happen in pools: pots of two tokens that anyone can swap between. A small pot moves a lot when you trade, which is why size matters.</p></div>
      <div><h3>Jupiter</h3><p>A free service that searches every Solana pool for the best price, like a flight search for swaps. Tolltale asks it for real prices, and builds swaps through it.</p></div>
      <div><h3>CoinGecko</h3><p>A market data company. Tolltale reads its prices, pools, trades, holders, futures and stock token data, and says so on every page.</p></div>
      <div><h3>Your wallet</h3><p>An app such as Phantom that keeps your tokens and asks you to approve every trade. Tolltale can also make a simple wallet in your browser, or let you practise with test money.</p></div>
      <div><h3>Signing</h3><p>Approving a transaction in your wallet. Nothing moves without it, and Tolltale never sees your keys or holds your money.</p></div>
      <div><h3>Telegram bot</h3><p>Everything on this site, inside Telegram, with buttons: type a token name and get the straight answer. Alerts reach you there even with every tab closed.</p></div>
      <div><h3>API, MCP and CLI</h3><p>Ways for other programs and AI assistants to read the same numbers. Only for developers: you can ignore them.</p></div>
    </div>
  </section>

  <section class="panel" id="glossary" aria-labelledby="gl-h">
    <h2 id="gl-h">Words explained</h2>
    <dl class="glossary">
      <?php foreach ($words as $w): ?>
        <div id="<?= h($w[0]) ?>"><dt><?= h($w[1]) ?></dt><dd><?= h($w[2]) ?></dd></div>
      <?php endforeach; ?>
    </dl>
  </section>

  <section class="cta block" aria-labelledby="go-h">
    <h2 id="go-h">Try it on a token you know</h2>
    <p class="muted">Search for it at the top, or start with SOL.</p>
    <p><a class="btn btn-toll" href="<?= h(tt_url('/token/' . $sol)) ?>">Open SOL</a> <a class="btn btn-line" href="<?= h(tt_url('/')) ?>">See the toll board</a></p>
  </section>
</div>
