<?php
$base = tt_abs_url('');
$sol = MINT_SOL;
$jup = 'JUPyiwrYJFskUPiHa7hkeR8VUtAeFoSYbKedZNsDvCN';
$wallet = '32FExDTGSrfQ7t2mNofMBnutVizX92uMLe1fkTfqEpqk';
/** A code block with a copy button. */
$code = function ($text, $label = 'Copy') {
    return '<div class="code"><button class="btn btn-line code-copy" type="button" data-copy="' . h($text) . '">' . View::icon('copy') . h($label) . '</button><pre><code>' . h($text) . '</code></pre></div>';
};
$endpoints = array(
    array('GET', '/api/board', 'Toll board: round trip at $100, $1k, $10k for majors and trending tokens.', "curl -s $base/api/board"),
    array('GET', '/api/search?q=jup', 'Tokens matching a ticker or name, or the type of an address (token or wallet).', "curl -s \"$base/api/search?q=jup\""),
    array('GET', '/api/token/{mint}', 'Overview: price, verified liquidity, pools, holders, risk flags.', "curl -s $base/api/token/$jup"),
    array('GET', '/api/token/{mint}/tolls', 'Round trips at seven sizes from live Jupiter quotes, exit capacity at 1%, 3%, 10% loss.', "curl -s $base/api/token/$jup/tolls"),
    array('GET', '/api/token/{mint}/chart', '30 days of 4 hour candles, daily volatility, ATR 1h/4h/1d, drawdown.', "curl -s $base/api/token/$jup/chart"),
    array('GET', '/api/token/{mint}/bots', 'Likely sandwiches and busy wallets in the main pool\'s last 300 trades.', "curl -s $base/api/token/$jup/bots"),
    array('GET', '/api/token/{mint}/unwind', 'Unwind planner: usd, maxLoss (0.01 = 1%), participation (0.1 = 10% of daily volume).', "curl -s \"$base/api/token/$jup/unwind?usd=250000&maxLoss=0.01&participation=0.1\""),
    array('GET', '/api/wallet/{address}/trades', 'Swap count, volume and top tokens, days=7 or 30.', "curl -s \"$base/api/wallet/$wallet/trades?days=30\""),
    array('GET', '/api/wallet/{address}/audit', 'Fill audit of the largest swaps, 30 per page, against each pool\'s own trades.', "curl -s \"$base/api/wallet/$wallet/audit?days=30&page=1\""),
    array('GET', '/api/wallet/{address}/holdings', 'Every holding priced with a live sell quote: the exit value.', "curl -s $base/api/wallet/$wallet/holdings"),
    array('GET', '/api/wallet/{address}/pnl', 'All-time realized and unrealized PnL on Solana (CoinGecko).', "curl -s $base/api/wallet/$wallet/pnl"),
    array('GET', '/api/token/{mint}/unwind?side=buy', 'Entry planner: the same plan for buying a large position in tranches.', "curl -s \"$base/api/token/$jup/unwind?side=buy&usd=250000&maxLoss=0.01\""),
    array('GET', '/api/token/{mint}/holders', 'Whale exit drill: top holders and what the largest would get selling now; smart money prices.', "curl -s $base/api/token/$jup/holders"),
    array('POST', '/api/risk', 'Portfolio risk: VaR, correlations and the exit cost at size for up to 12 positions.', "curl -s -X POST $base/api/risk -H 'content-type: application/json' -d '{\"positions\":[{\"mint\":\"$jup\",\"usd\":5000},{\"mint\":\"$sol\",\"usd\":10000}]}'"),
    array('GET', '/api/stocks/gaps', 'Weekend gaps: stock tokens against the listed Monday open, and the implied next open.', "curl -s $base/api/stocks/gaps"),
    array('GET', '/api/token/{mint}/recovery', 'How fast the pool recovers after the largest trades of the day.', "curl -s $base/api/token/$jup/recovery"),
    array('GET', '/api/stables/depeg', 'Stablecoin depegs over 90 days with the $1M exit cost.', "curl -s $base/api/stables/depeg"),
    array('GET', '/api/live/{pool}', 'Live tape as server-sent events from the CoinGecko WebSocket.', "curl -sN $base/api/live/Czfq3xZZDmsdGdUyrNLtRhGc47cXcZtLG4crryfu44zE"),
    array('GET', '/api/pulse/stretch', 'Pulse: bonding curves closest to graduating (also new and migrated), with exit depth and last hour flow.', "curl -s $base/api/pulse/stretch"),
    array('GET', '/api/pulse/market', 'Market pulse: global cap, fear and greed with 30 days, SOL and Solana sectors.', "curl -s $base/api/pulse/market"),
    array('GET', '/api/radar/movers?d=24h', 'CoinGecko movers that live on Solana, with a live $1,000 round trip.', "curl -s '$base/api/radar/movers?d=24h'"),
    array('GET', '/api/radar/attention', 'Trending searches and pools against turnover and exit depth. Also /listings and /sectors.', "curl -s $base/api/radar/attention"),
    array('GET', '/api/token/{mint}/flow', 'Trade tape in three size cuts. Also /holdertrend, /supply and /news.', "curl -s $base/api/token/$jup/flow"),
    array('GET', '/api/treasury/companies', 'Public companies holding SOL against the Solana exit.', "curl -s $base/api/treasury/companies"),
    array('GET', '/api/token/{mint}/cex', 'Solana pools against exchanges: depth within 2% on trusted venues next to Jupiter.', "curl -s $base/api/token/$jup/cex"),
    array('GET', '/api/token/{mint}/slippage', 'Slippage advisor: a 99% 30 second move from minute candles plus half the toll.', "curl -s $base/api/token/$jup/slippage"),
    array('GET', '/api/cohort', 'Launch cohort backtest, dead pools included: dex, days, entry, hold, minVol, fee, slip.', "curl -s '$base/api/cohort?dex=pumpswap&days=7&entry=1&hold=24&minVol=10000'"),
    array('GET', '/api/lp/{mint}', 'LP pair planner: 30 days of fees against impermanent loss per pool. quote, usd.', "curl -s '$base/api/lp/" . MINT_SOL . "?quote=USDC&usd=10000'"),
    array('GET', '/api/screener', 'Screener facts: tolls, liquidity and mint powers for every board token.', "curl -s $base/api/screener"),
    array('GET', '/api/token/{mint}/hedge', 'Hedge finder: beta and correlation to SOL, residual risk, SOL funding; routing savings at $10k.', "curl -s $base/api/token/$jup/hedge"),
    array('POST', '/api/plan/order', 'Run an entry or exit plan as a Jupiter recurring order (unsigned transaction).', "curl -s -X POST $base/api/plan/order -H \"Content-Type: application/json\" -d '{\"mint\":\"$jup\",\"side\":\"buy\",\"usd\":250,\"orders\":5,\"intervalSec\":14400,\"user\":\"<your wallet>\"}'"),
    array('GET', '/api/treasury', 'Exit cost of every Solana stablecoin into USDC and every liquid staking token into SOL, at size.', "curl -s $base/api/treasury"),
    array('GET', '/api/network/fees', 'Priority fees on the busiest swap accounts and what a typical swap pays now.', "curl -s $base/api/network/fees"),
    array('GET', '/api/funding', 'Perp funding APR, open interest and basis by venue for Solana tokens.', "curl -s $base/api/funding"),
    array('GET', '/api/stocks', 'Stock, ETF and gold tokens on Solana against fair value, with round trips and issuer controls.', "curl -s $base/api/stocks"),
    array('GET', '/api/swap/quote', 'Guarded quote: side, mint, pay (SOL or USDC mint), amount, slippageBps.', "curl -s \"$base/api/swap/quote?side=buy&mint=$jup&pay=$sol&amount=0.1&slippageBps=100\""),
    array('POST', '/api/swap/build', 'Unsigned swap transaction (base64) for {"quote": ..., "user": "<wallet>"}.', "curl -s -X POST $base/api/swap/build -H \"Content-Type: application/json\" -d '{\"quote\": <quote from /api/swap/quote>, \"user\": \"<your wallet>\"}'"),
    array('GET', '/api/tx/{signature}?wallet=', 'Confirmation state and what moved in the wallet.', "curl -s \"$base/api/tx/<signature>?wallet=<your wallet>\""),
);
$tools = Mcp::tools();
?>
<div class="wrap docs">
  <section class="intro">
    <h1>Tolltale from code: API, MCP, CLI and Blinks</h1>
    <p class="lede">Every number on Tolltale is one request away. The JSON API is free and needs no key, the MCP server gives Claude and other agents <?= count($tools) ?> read-only tools, the CLI prints tolls in your terminal, and every token is a Blink.</p>
  </section>

  <nav class="toc" aria-label="On this page">
    <a href="#quick"><?= View::icon('zap') ?>Quick start</a>
    <a href="#api"><?= View::icon('api') ?>JSON API</a>
    <a href="#mcp"><?= View::icon('plug') ?>MCP server</a>
    <a href="#cli"><?= View::icon('terminal') ?>CLI</a>
    <a href="#blinks"><?= View::icon('share') ?>Blinks</a>
    <a href="#limits"><?= View::icon('info') ?>Limits</a>
    <a href="#brand"><?= View::icon('palette') ?>Brand kit</a>
  </nav>

  <aside class="notdev" aria-label="Not a developer?">
    <p><b>Not a developer? You do not need this page.</b> To check a token, type its name in the search box or use the straight answer on the home page. New to all this? <a href="<?= h(tt_url('/learn')) ?>">Start here</a>.</p>
  </aside>

  <section class="panel" id="quick" aria-labelledby="quick-h">
    <div class="panel-head"><?= View::h2('quick-h', 'zap', 'Quick start') ?></div>
    <p class="muted">What does a $1,000 round trip in JUP cost right now?</p>
    <?= $code("curl -s $base/api/token/$jup/tolls | jq '.rows[] | {usd, roundTrip, breakeven}'") ?>
    <p class="muted">Ask an agent instead:</p>
    <?= $code("claude mcp add --transport http tolltale $base/mcp") ?>
    <p class="muted">Or from a terminal, with only PHP installed:</p>
    <?= $code("curl -o tolltale.php $base/cli\nTOLLTALE_URL=$base php tolltale.php toll JUP") ?>
  </section>

  <section class="panel" id="api" aria-labelledby="api-h">
    <div class="panel-head"><?= View::h2('api-h', 'api', 'JSON API') ?><a class="btn btn-line" href="<?= h(tt_url('/openapi.json')) ?>"><?= View::icon('download') ?>openapi.json</a></div>
    <p class="muted">Base URL <code><?= h($base) ?></code>. JSON over HTTP, CORS open, no key. Open an endpoint for a ready-to-run curl command.</p>
    <div class="endpoints">
      <?php foreach ($endpoints as $e): ?>
        <details class="info endpoint">
          <summary><span class="verb verb-<?= strtolower($e[0]) ?>"><?= $e[0] ?></span><code><?= h($e[1]) ?></code><span class="ep-what"><?= h($e[2]) ?></span><?= View::icon('chev', 'chev') ?></summary>
          <div class="info-body"><?= $code($e[3]) ?></div>
        </details>
      <?php endforeach; ?>
    </div>
    <?= View::info('Errors and caching', '<p>Errors return a JSON body <code>{"error": "what failed and what to do"}</code> with status 4xx or 5xx. Responses are cached on the server between 15 seconds (quotes) and 30 minutes (audits); when a data source is busy, the last good answer is served.</p>', 'info') ?>
  </section>

  <section class="panel" id="mcp" aria-labelledby="mcp-h">
    <div class="panel-head"><?= View::h2('mcp-h', 'plug', 'MCP server') ?></div>
    <p class="muted">Model Context Protocol over Streamable HTTP at <code><?= h($base) ?>/mcp</code>. Every tool is read-only: it measures, it never signs or sends a transaction.</p>
    <div class="tok-grid">
      <div>
        <h3 class="h3-ic"><?= View::icon('terminal', 'h-ic') ?>Claude Code</h3>
        <?= $code("claude mcp add --transport http tolltale $base/mcp") ?>
      </div>
      <div>
        <h3 class="h3-ic"><?= View::icon('plug', 'h-ic') ?>Claude Desktop, Cursor, other clients</h3>
        <?= $code(json_encode(array('mcpServers' => array('tolltale' => array('type' => 'http', 'url' => $base . '/mcp'))), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) ?>
      </div>
    </div>
    <div class="card-grid tool-grid">
      <?php foreach ($tools as $t): ?>
        <article class="card tool-card"><code><?= h($t['name']) ?></code><h3><?= h($t['title']) ?></h3><p><?= h($t['description']) ?></p></article>
      <?php endforeach; ?>
    </div>
    <?= View::info('Try it with curl', $code("curl -s -X POST $base/mcp -H \"Content-Type: application/json\" -d '{\"jsonrpc\":\"2.0\",\"id\":1,\"method\":\"tools/call\",\"params\":{\"name\":\"toll_check\",\"arguments\":{\"token\":\"JUP\"}}}'") . '<p>Prompts that work well: "What does a $5,000 round trip in WIF cost, and how much could I sell under 3% loss?", "Plan how to sell $500k of JUP without losing more than 1% per tranche", "Audit the fills of wallet ' . h(View::short($wallet)) . '".</p>', 'zap') ?>
  </section>

  <section class="panel" id="cli" aria-labelledby="cli-h">
    <div class="panel-head"><?= View::h2('cli-h', 'terminal', 'CLI') ?><a class="btn btn-line" href="<?= h(tt_url('/cli')) ?>"><?= View::icon('download') ?>tolltale.php</a></div>
    <p class="muted">One file, PHP 7.2 or newer, no dependencies. Point it at any Tolltale server with <code>TOLLTALE_URL</code> or <code>--url</code>. Add <code>--json</code> to any command for raw output.</p>
    <?= $code("curl -o tolltale.php $base/cli\nexport TOLLTALE_URL=$base\n\nphp tolltale.php board\nphp tolltale.php toll JUP\nphp tolltale.php risk bonk\nphp tolltale.php unwind JUP 500000 --max-loss=1 --participation=10\nphp tolltale.php quote WIF buy 0.5 --pay=SOL --slippage=1\nphp tolltale.php wallet $wallet\nphp tolltale.php audit $wallet --days=30\nphp tolltale.php funding SOL\nphp tolltale.php stocks NVDA\nphp tolltale.php mcp") ?>
    <?= View::info('Sample output: php tolltale.php unwind JUP 500000', '<pre class="sample">Unwind $500,000

  Sell it all now        loses $254,137 (50.83%)
  7 tranches of $71,429  lose $4,917 (0.98%)
  At 10% of daily volume: about 0.9 days, one tranche every 3.4 hours

Splitting saves money only if other traders refill the pool between tranches.</pre>', 'terminal') ?>
  </section>

  <section class="panel" id="blinks" aria-labelledby="blinks-h">
    <div class="panel-head"><?= View::h2('blinks-h', 'share', 'Blinks (Solana Actions)') ?></div>
    <p class="muted">Every token is a Solana Action: the card shows the live toll, and the buttons buy $10, $50 or any amount paid in SOL. Tolltale refuses to build a buy for a token Jupiter cannot sell and blocks buys above 5% price impact.</p>
    <?= $code("solana-action:$base/api/actions/toll/$jup") ?>
    <p class="muted">Open it in a Blink client: <a href="https://dial.to/?action=<?= h(rawurlencode('solana-action:' . $base . '/api/actions/toll/' . $jup)) ?>" target="_blank" rel="noopener">dial.to</a>. Rules: <a href="<?= h(tt_url('/actions.json')) ?>">actions.json</a>.</p>
  </section>

  <?php $tgLink = Tg::deepLink(); if ($tgLink): ?>
  <section class="panel" id="telegram" aria-labelledby="tgbot-h">
    <div class="panel-head"><?= View::h2('tgbot-h', 'send', 'Telegram bot') ?><a class="btn btn-toll" href="<?= h($tgLink) ?>" target="_blank" rel="noopener"><?= View::icon('send') ?>Open the bot</a></div>
    <p class="muted">Every feature of the site in Telegram, with buttons that change one card in place: toll board, token cards with stop-loss, exit plan, ladder, backtest and more, Pulse, Radar, funding, stock tokens, treasury, wallet cards in everyday words (what it holds, what its trades cost, profit, pool deposits, daily risk), a demo account and alerts that arrive with every tab closed. Type a ticker or paste an address; in a token scan, every top holder share, the creator and every first buyer opens that wallet's card.</p>
    <div class="table-wrap"><table class="data"><thead><tr><th class="t-left">Command</th><th class="t-left">What it does</th></tr></thead><tbody>
      <?php foreach (Tg::commands() as $c => $d): ?><tr><td class="t-left"><code>/<?= h($c) ?></code></td><td class="t-left"><?= h($d) ?></td></tr><?php endforeach; ?>
    </tbody></table></div>
    <p class="muted small">Token and wallet pages have a Telegram button that opens the same card in the bot. Link it from your profile to also receive the alerts you set on this website.</p>
  </section>
  <?php endif; ?>

  <section class="panel" id="limits" aria-labelledby="limits-h">
    <div class="panel-head"><?= View::h2('limits-h', 'info', 'Limits and attribution') ?></div>
    <ul class="advice">
      <li>Jupiter allows about 100 quotes a minute per server; Tolltale shares them across all users, keeps 30% of every minute for visitors while the background jobs run, and serves the last good answer when they run out.</li>
      <li>CoinGecko calls are capped per day on the server; cached answers keep working past the cap.</li>
      <li>Each visitor has its own share, so no one can use up what everyone shares: 300 new CoinGecko lookups and 300 Jupiter quotes per 10 minutes, 1,500 new CoinGecko lookups a day, 40 transactions simulated or sent and 120 MCP calls per 10 minutes, at most 10 MCP messages per request. Past a share the answer is HTTP 429 with how long to wait; cached answers do not count.</li>
      <li>Data: price and market data provided by <a href="https://www.coingecko.com/en/api" target="_blank" rel="noopener">CoinGecko</a>, on-chain data provided by <a href="https://www.geckoterminal.com" target="_blank" rel="noopener">GeckoTerminal</a>. Show that attribution wherever you display these numbers.</li>
      <li>Every formula: <a href="<?= h(tt_url('/method')) ?>">the method page</a>. Machine-readable overview: <a href="<?= h(tt_url('/llms.txt')) ?>">llms.txt</a>.</li>
    </ul>
  </section>

  <section class="panel" id="brand" aria-labelledby="brand-h">
    <div class="panel-head"><?= View::h2('brand-h', 'palette', 'Brand kit') ?></div>
    <div class="brand-grid">
      <a class="brand-tile dark" href="<?= h(tt_url('/assets/brand/tolltale-logo-on-dark.svg')) ?>" download><img src="<?= h(tt_url('/assets/brand/tolltale-logo-on-dark.svg')) ?>" alt="Tolltale logo for dark backgrounds" height="40" loading="lazy"><span><?= View::icon('download') ?>Logo, dark backgrounds (SVG)</span></a>
      <a class="brand-tile light" href="<?= h(tt_url('/assets/brand/tolltale-logo-on-light.svg')) ?>" download><img src="<?= h(tt_url('/assets/brand/tolltale-logo-on-light.svg')) ?>" alt="Tolltale logo for light backgrounds" height="40" loading="lazy"><span><?= View::icon('download') ?>Logo, light backgrounds (SVG)</span></a>
      <a class="brand-tile dark" href="<?= h(tt_url('/assets/brand/tolltale-icon-512.png')) ?>" download><img src="<?= h(tt_url('/assets/brand/tolltale-icon.svg')) ?>" alt="Tolltale app icon" width="72" height="72" loading="lazy"><span><?= View::icon('download') ?>App icon (SVG, 512 and 192 PNG)</span></a>
      <a class="brand-tile dark wide" href="<?= h(tt_url('/assets/brand/tolltale-banner-1500x500.png')) ?>" download><img src="<?= h(tt_url('/assets/brand/tolltale-banner-1500x500.png')) ?>" alt="Tolltale banner" loading="lazy"><span><?= View::icon('download') ?>Banner 1500 x 500 (PNG)</span></a>
      <a class="brand-tile dark wide" href="<?= h(tt_url('/assets/brand/tolltale-brand-sheet.png')) ?>" download><img src="<?= h(tt_url('/assets/brand/tolltale-brand-sheet.png')) ?>" alt="Tolltale brand sheet: logo, icon, palette and type" loading="lazy"><span><?= View::icon('download') ?>Brand sheet (PNG)</span></a>
    </div>
    <?= View::info('The idea behind the mark', '<p>A toll gate: a post and a barrier arm striped like the real thing, in road-paint amber. On the site amber means one thing only, what you pay. The type is Overpass, an open descendant of Highway Gothic, the face on American road signs. While data loads, the arm in the logo lifts.</p>', 'palette') ?>
  </section>
</div>
