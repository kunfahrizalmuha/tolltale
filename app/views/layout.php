<?php
/** @var string $title @var string $desc @var string $page @var string $content @var string $canonical */
$nav = array(
    array('/', 'board', 'Toll board', 'Board', 'What buying and selling popular tokens costs right now'),
    array('/pulse', 'pulse', 'Pulse', 'Pulse', 'Brand-new tokens, and how much real money stands behind each'),
    array('/radar', 'search', 'Radar', 'Radar', 'What is going up or down today, and what it costs to get in and out'),
    array('/wallet', 'wallet', 'Wallet check', 'Wallet', 'Paste a wallet: what it holds, what its trades cost, profit, pool deposits, daily risk'),
    array('/funding', 'funding', 'Funding', 'Funding', 'What futures traders pay each other, and when that pays you'),
    array('/stocks', 'stocks', 'Stocks', 'Stocks', 'Tokens of real shares and gold, against the real price'),
    array('/docs', 'api', 'Docs', 'Docs', 'For developers and AI assistants. Not needed to use Tolltale'),
);
// Phones get three desk tabs, the profile, and a More sheet with every other page, the docs and the theme switch.
$tabs = array($nav[0], $nav[1], $nav[3]);
// Pool deposits and daily risk opened from a wallet check (?w=) still belong to the Wallet tab.
$fromWallet = in_array($page, array('lp', 'risk'), true) && isset($_GET['w']) && tt_is_address((string) $_GET['w']);
$active = function ($href) use ($page, $fromWallet) {
    $map = array('/' => array('home', 'token', 'compare'), '/pulse' => array('pulse'), '/radar' => array('radar'), '/wallet' => array('wallet', 'journal'), '/funding' => array('funding'), '/stocks' => array('stocks'), '/treasury' => array('treasury'), '/docs' => array('docs', 'method', 'status'));
    return ($href === '/wallet' && $fromWallet) || (isset($map[$href]) && in_array($page, $map[$href], true));
};
$ld = array(
    '@context' => 'https://schema.org',
    '@type' => 'WebApplication',
    'name' => 'Tolltale',
    'url' => tt_abs_url('/'),
    'applicationCategory' => 'FinanceApplication',
    'operatingSystem' => 'Web',
    'description' => 'What a Solana trade really costs: live round trips, exit sizes, fill audits, funding carry and stock token premiums.',
    'offers' => array('@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'USD'),
);
?><!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= h($title) ?></title>
<meta name="description" content="<?= h($desc) ?>">
<?php if (!empty($noindex)): ?><meta name="robots" content="noindex, follow"><?php endif; ?>
<link rel="canonical" href="<?= h($canonical) ?>">
<meta property="og:type" content="website">
<meta property="og:site_name" content="Tolltale">
<meta property="og:title" content="<?= h($title) ?>">
<meta property="og:description" content="<?= h($desc) ?>">
<meta property="og:url" content="<?= h($canonical) ?>">
<meta property="og:image" content="<?= h($ogImage) ?>">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="<?= h($title) ?>">
<meta name="twitter:description" content="<?= h($desc) ?>">
<meta name="twitter:image" content="<?= h($ogImage) ?>">
<meta name="theme-color" content="#1b1916" media="(prefers-color-scheme: dark)">
<meta name="theme-color" content="#f7f6f4" media="(prefers-color-scheme: light)">
<meta name="color-scheme" content="dark light">
<meta name="format-detection" content="telephone=no">
<link rel="icon" href="<?= h(tt_url('/favicon.ico')) ?>" sizes="32x32">
<link rel="icon" href="<?= h(tt_url('/assets/img/favicon.svg')) ?>" type="image/svg+xml">
<link rel="apple-touch-icon" href="<?= h(tt_url('/assets/img/apple-touch-icon.png')) ?>">
<link rel="manifest" href="<?= h(tt_url('/assets/img/site.webmanifest')) ?>">
<link rel="preload" href="<?= h(tt_url('/assets/fonts/overpass-latin.woff2')) ?>" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?= h(tt_asset('css/app.css')) ?>">
<script>
(function(){try{var t=localStorage.getItem('tt-theme');if(!t){t=matchMedia('(prefers-color-scheme: light)').matches?'light':'dark'}document.documentElement.setAttribute('data-theme',t)}catch(e){}})();
window.TT={base:<?= json_encode(tt_base()) ?>,page:<?= json_encode($page) ?>};
</script>
<script type="application/ld+json"><?= json_encode($ld, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
</head>
<body data-page="<?= h($page) ?>">
<a class="skip" href="#main">Skip to content</a>
<header class="top">
  <div class="top-in">
    <a class="brand" href="<?= h(tt_url('/')) ?>" aria-label="Tolltale home"><?= View::mark() ?><span>Tolltale</span></a>
    <nav class="desks" aria-label="Desks">
      <?php foreach ($nav as $n): ?>
        <a href="<?= h(tt_url($n[0])) ?>" data-tip="<?= h($n[4]) ?>"<?= $active($n[0]) ? ' aria-current="page"' : '' ?>><?= h($n[2]) ?></a>
      <?php endforeach; ?>
      <button type="button" class="desks-more" data-desks aria-haspopup="dialog"<?= !$fromWallet && in_array($page, array('cohort', 'lp', 'screener', 'compare', 'watchlist', 'treasury', 'risk', 'learn'), true) ? ' aria-current="page"' : '' ?>>More<?= View::icon('chev') ?></button>
    </nav>
    <form class="search" role="search" action="<?= h(tt_url('/')) ?>" data-search>
      <label class="sr" for="q-top">Search a token or wallet</label>
      <?= View::icon('search', 'search-ic') ?>
      <input id="q-top" name="q" type="search" placeholder="Token, mint or wallet" autocomplete="off" spellcheck="false" enterkeyhint="search">
      <button class="icon-btn search-close" type="button" aria-label="Close search" data-search-close><?= View::icon('close') ?></button>
      <div class="suggest" role="listbox" hidden></div>
    </form>
    <div class="top-actions">
      <button class="icon-btn search-open" type="button" aria-label="Search" data-search-open><?= View::icon('search') ?></button>
      <button class="icon-btn tb-wide" type="button" aria-label="Switch color theme" title="Switch between light and dark" data-theme-toggle><?= View::icon('sun', 'when-dark') ?><?= View::icon('moon', 'when-light') ?></button>
      <a class="demo-pill" href="<?= h(tt_url('/profile#demo')) ?>" data-demo-pill hidden title="Demo mode is on: swaps use test balances">Demo</a>
      <a class="icon-btn tb-wide" href="<?= h(tt_url('/profile')) ?>" aria-label="Your profile" title="Your profile, demo account and saved data"<?= $page === 'profile' ? ' aria-current="page"' : '' ?>><?= View::icon('user') ?></a>
      <button class="btn btn-line wallet-btn" type="button" data-wallet-btn><?= View::icon('wallet') ?><span data-wallet-label>Connect<span class="wb-long"> wallet</span></span></button>
    </div>
  </div>
  <div class="progress" aria-hidden="true"><i></i></div>
</header>

<main id="main" tabindex="-1">
<?= $content ?>
</main>

<footer class="foot">
  <div class="wrap foot-in">
    <div>
      <p class="foot-brand"><?= View::mark() ?> Tolltale</p>
      <p class="muted">What a Solana trade really costs, before and after you click. Not financial advice: every number is a measurement, not a recommendation.</p>
    </div>
    <div class="attrib">
      <p>Price and market data provided by <a href="https://www.coingecko.com/en/api" rel="noopener" target="_blank">CoinGecko</a>. On-chain data provided by <a href="https://www.geckoterminal.com" rel="noopener" target="_blank">GeckoTerminal</a>.</p>
      <p>Live quotes and swaps by <a href="https://jup.ag" rel="noopener" target="_blank">Jupiter</a>. Mint and transaction facts read from Solana RPC. Listed share prices from Yahoo Finance, delayed.</p>
    </div>
    <nav class="foot-links" aria-label="More">
      <a href="<?= h(tt_url('/learn')) ?>">Start here</a>
      <a href="<?= h(tt_url('/profile')) ?>">My profile</a>
      <?php $tgFoot = Tg::deepLink(); if ($tgFoot): ?><a href="<?= h($tgFoot) ?>" target="_blank" rel="noopener">Telegram bot</a><?php endif; ?>
      <a href="<?= h(tt_url('/method')) ?>">Method</a>
      <a href="<?= h(tt_url('/pulse')) ?>">Pulse</a>
      <a href="<?= h(tt_url('/radar')) ?>">Radar</a>
      <a href="<?= h(tt_url('/treasury')) ?>">Treasury desk</a>
      <a href="<?= h(tt_url('/risk')) ?>">Portfolio risk</a>
      <a href="<?= h(tt_url('/screener')) ?>">Screener</a>
      <a href="<?= h(tt_url('/cohort')) ?>">Cohort backtest</a>
      <a href="<?= h(tt_url('/lp')) ?>">LP pair planner</a>
      <a href="<?= h(tt_url('/compare')) ?>">Compare tokens</a>
      <a href="<?= h(tt_url('/docs')) ?>">API, MCP and CLI</a>
      <a href="<?= h(tt_url('/openapi.json')) ?>">OpenAPI spec</a>
      <a href="<?= h(tt_url('/status')) ?>">Data status</a>
      <a href="<?= h(tt_url('/journal')) ?>">Fill journal</a>
      <a href="<?= h(tt_url('/docs#brand')) ?>">Brand kit</a>
    </nav>
  </div>
</footer>

<nav class="tabbar" aria-label="Main pages">
  <?php foreach ($tabs as $n): ?>
    <a href="<?= h(tt_url($n[0])) ?>"<?= $active($n[0]) ? ' aria-current="page"' : '' ?>><?= View::icon($n[1]) ?><span><?= h($n[3]) ?></span></a>
  <?php endforeach; ?>
  <a href="<?= h(tt_url('/profile')) ?>"<?= $page === 'profile' ? ' aria-current="page"' : '' ?>><?= View::icon('user') ?><span>Profile</span></a>
  <button type="button" data-desks<?= !$fromWallet && in_array($page, array('radar', 'funding', 'stocks', 'treasury', 'cohort', 'lp', 'screener', 'compare', 'journal', 'watchlist', 'risk', 'docs', 'method', 'status', 'learn'), true) ? ' aria-current="page"' : '' ?>><?= View::icon('menu') ?><span>More</span></button>
</nav>
<template id="desks-tpl">
  <button class="wallet-opt" type="button" data-theme-flip><?= View::icon('sun') ?>Switch light or dark<span class="meta">the page colors</span></button>
  <a class="wallet-opt" href="<?= h(tt_url('/profile')) ?>"><?= View::icon('user') ?>My profile, demo account and saved data</a>
  <a class="wallet-opt" href="<?= h(tt_url('/learn')) ?>"><?= View::icon('info') ?>Start here: Tolltale in plain words</a>
  <a class="wallet-opt" href="<?= h(tt_url('/radar')) ?>"><?= View::icon('search') ?>Radar<span class="meta">what is moving today</span></a>
  <a class="wallet-opt" href="<?= h(tt_url('/risk')) ?>"><?= View::icon('shield') ?>Portfolio risk<span class="meta">what a bad day could cost you</span></a>
  <a class="wallet-opt" href="<?= h(tt_url('/watchlist')) ?>"><?= View::icon('bell') ?>Watchlist and alerts<span class="meta">your coins at their real sale price</span></a>
  <a class="wallet-opt" href="<?= h(tt_url('/funding')) ?>"><?= View::icon('funding') ?>Funding<span class="meta">what futures traders pay each other</span></a>
  <a class="wallet-opt" href="<?= h(tt_url('/stocks')) ?>"><?= View::icon('stocks') ?>Stock tokens and gold<span class="meta">against the real price</span></a>
  <a class="wallet-opt" href="<?= h(tt_url('/treasury')) ?>"><?= View::icon('pool') ?>Treasury<span class="meta">selling dollar coins and staked SOL in size</span></a>
  <a class="wallet-opt" href="<?= h(tt_url('/screener')) ?>"><?= View::icon('shield') ?>Screener<span class="meta">pass, watch or avoid by your rules</span></a>
  <a class="wallet-opt" href="<?= h(tt_url('/cohort')) ?>"><?= View::icon('pulse') ?>Launch backtest<span class="meta">buying every new token: what happened</span></a>
  <a class="wallet-opt" href="<?= h(tt_url('/lp')) ?>"><?= View::icon('pool') ?>Liquidity pools<span class="meta">fees earned against what you lose</span></a>
  <a class="wallet-opt" href="<?= h(tt_url('/compare')) ?>"><?= View::icon('board') ?>Compare tokens<span class="meta">which is cheapest to trade</span></a>
  <a class="wallet-opt" href="<?= h(tt_url('/journal')) ?>"><?= View::icon('journal') ?>Fill journal<span class="meta">every trade you made here</span></a>
  <a class="wallet-opt" href="<?= h(tt_url('/method')) ?>"><?= View::icon('method') ?>Method<span class="meta">how every number is worked out</span></a>
  <a class="wallet-opt" href="<?= h(tt_url('/status')) ?>"><?= View::icon('api') ?>Data status<span class="meta">how fresh the numbers are</span></a>
  <a class="wallet-opt" href="<?= h(tt_url('/docs')) ?>"><?= View::icon('api') ?>Docs for developers<span class="meta">API, AI agents (MCP), command line. Not needed to use Tolltale</span></a>
</template>

<div class="sheet-back" data-sheet-back hidden></div>
<section class="sheet" id="wallet-sheet" role="dialog" aria-modal="true" aria-labelledby="ws-title" hidden>
  <div class="sheet-head">
    <h2 id="ws-title">Connect a Solana wallet</h2>
    <button class="icon-btn" type="button" aria-label="Close" data-sheet-close><?= View::icon('close') ?></button>
  </div>
  <div class="sheet-body" data-wallet-list></div>
</section>
<div class="toasts" aria-live="polite"></div>
<?php if (Guides::has('page:' . $page)): ?><div hidden data-page-guide><?= Guides::button('page:' . $page, 'How to use this page') ?></div><?php endif; ?>
<?= Guides::templates() ?>
<script src="<?= h(tt_asset('js/core.js')) ?>" defer></script>
<script src="<?= h(tt_asset('js/account.js')) ?>" defer></script>
<script src="<?= h(tt_asset('js/bots.js')) ?>" defer></script>
<?php if (is_file(TT_ROOT . '/assets/js/' . $page . '.js')): ?>
<script src="<?= h(tt_asset('js/' . $page . '.js')) ?>" defer></script>
<?php endif; ?>
</body>
</html>
