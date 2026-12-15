<p align="center">
  <img src="assets/brand/tolltale-banner.gif" alt="Tolltale: what a Solana trade really costs. A toll slip prints three real round trips from the live toll board on 9 December 2026: $1,000 of SOL costs $0.13 (0.013%) to buy and sell straight back, JUP $2.00 (0.20%), and the dearest token on the board $215.28 (21.5%)." width="100%">
</p>

<h1 align="center">Tolltale</h1>

<p align="center">
  <b>What a Solana trade really costs, before and after you click.</b><br>
  Live round trips from Jupiter quotes, how much you can sell, token scans and wallet checks in everyday words, and the risk desks a trader needs, built on CoinGecko data.
</p>

<p align="center">
  <a href="https://tolltale-production.up.railway.app"><img src="https://img.shields.io/badge/Live_site-Open_Tolltale-E8B30E?style=for-the-badge" alt="Live site"></a>
  <a href="https://t.me/tolltalebot"><img src="https://img.shields.io/badge/Telegram-%40tolltalebot-229ED9?style=for-the-badge&logo=telegram&logoColor=white" alt="Telegram bot @tolltalebot"></a>
  <a href="https://tolltale-production.up.railway.app/docs#blinks"><img src="https://img.shields.io/badge/Solana-Toll_Blinks-9945FF?style=for-the-badge&logo=solana&logoColor=white" alt="Solana Blinks"></a>
  <a href="https://tolltale-production.up.railway.app/docs"><img src="https://img.shields.io/badge/API_%2B_MCP-free%2C_no_key-16191D?style=for-the-badge" alt="Free API and MCP server"></a>
</p>

<p align="center">
  <img src="https://img.shields.io/badge/Data-CoinGecko_Pro_API-8DC63F?style=flat-square" alt="Data: CoinGecko Pro API">
  <img src="https://img.shields.io/badge/Track-Trading_%26_Financial_Markets-2F6FDE?style=flat-square" alt="Track: Trading and Financial Markets">
  <img src="https://img.shields.io/badge/Superteam_Earn-Long_Tail_hackathon-D9622B?style=flat-square" alt="Superteam Earn Long Tail hackathon">
  <img src="https://img.shields.io/badge/version-1.3.8-535861?style=flat-square" alt="Version 1.3.8">
  <a href="AUDIT.md"><img src="https://img.shields.io/badge/Audit-every_claim_tested-0a924b?style=flat-square" alt="Audit: every claim tested"></a>
  <a href="AUDIT.md#security-review"><img src="https://img.shields.io/badge/Security_review-45_findings_fixed-0a924b?style=flat-square" alt="Security review: 45 findings fixed"></a>
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-MIT-535861?style=flat-square" alt="License: MIT"></a>
</p>

## At a glance

| | |
| --- | --- |
| **Try it** | [Live site](https://tolltale-production.up.railway.app); [Start here, in plain words](https://tolltale-production.up.railway.app/learn); [Check a token](https://tolltale-production.up.railway.app/token/JUPyiwrYJFskUPiHa7hkeR8VUtAeFoSYbKedZNsDvCN); [Check a wallet](https://tolltale-production.up.railway.app/wallet/5g1mPDQMYUc7ic4DwaSGHkvgdykbFZsjiswR8eKfdn8E); [Telegram bot](https://t.me/tolltalebot) |
| **The toll** | Every Solana trade pays pool fees, price impact, sandwich bots, priority fees, Jito tips and a haircut on the way out. Tolltale buys and sells straight back at your size from live Jupiter quotes and prints what is lost: on 6 December 2026, $1,000 of the dearest trending token returned $899.89, the same trip in SOL cost 0.013%. |
| **Before, during, after** | Before: the round trip at seven sizes, the largest sale under 1%, 3% and 10% loss, a token scan with safety, developer, holders and the first 70 buyers. During: a guarded swap checked against CoinGecko, simulated on Solana before the wallet signs, with a slippage limit from the token's own volatility. After: every fill of a wallet audited against the pool's own trades, profit after the cost of selling, pool deposits and daily risk. |
| **Markets** | Funding on about 30 Solana tokens across about 560 perp markets with a carry calculator, 160+ tokenized stocks and gold priced against the listed share, weekend gaps that called the direction of Monday's open 103 times out of 107 (on 13 December 2026), stablecoin exits and depegs, launches (Pulse), movers you can actually exit (Radar), a launch cohort backtest without survivorship bias. |
| **Data** | 44 CoinGecko endpoints plus the CoinGecko WebSocket, Jupiter quotes and orders, Solana RPC. A free JSON API (64 paths in the OpenAPI spec), an MCP server with 28 tools, a one-file CLI, Solana Actions and Blinks. |
| **Telegram** | [@tolltalebot](https://t.me/tolltalebot): the whole site with buttons that edit one card in place. Paste a token for its scan, tap any holder or first buyer to open that wallet's card, set alerts that arrive with every tab closed. |
| **Built with** | PHP and plain JavaScript, no database, no framework, no build step. One Docker container on Railway runs the site, the Telegram alerts every 2 minutes and the cache warm every 10 minutes. |
| **Proof** | [AUDIT.md](AUDIT.md): every claim with its evidence and the command to check it again. On December 13, 2026, against the live site: `bin/verify.php` passed 110 of 113 checks (2 warnings for data that moved after it was cached; the 1 failure was a sample wallet that had been funded, fixed in the test), 132 of 132 API, MCP and page checks passed, 48 of 48 page loads at desktop and phone width were clean, 40 of 40 transaction paths were simulated on mainnet with nothing signed, and transfers signed in the page landed on Solana devnet through the relay. Two security rounds (code reviews, then a penetration test of the live site and its logs) found 33 issues, all fixed and live, each proved by a test or named as checked by review. A third round on December 13 fixed 10 more about the errors a trader meets on mainnet (wallets that fail to send, Blink errors, Jupiter under load, wallet restores), live since version 1.3.1, and 2 more found by running a fresh clone as a judge would, live since 1.3.3. The test scripts are in [tests/](tests/), and `bin/verify.php` recomputes the numbers from the raw sources. |
| **Architecture** | [ARCHITECTURE.md](ARCHITECTURE.md): six diagrams GitHub draws and lets you drag and zoom: the whole system, inside the container, a swap from quote to confirmation, how every number is protected, the Telegram bot and the alerts, and the data volume. |
| **Code** | https://github.com/kunfahrizalmuha/tolltale |

## For judges: try it in 3 minutes

Nothing to install, and no wallet, money or key needed for any of these:

1. **A straight answer.** On [the live site](https://tolltale-production.up.railway.app), the box "Should I trade it? Get a straight answer" takes a ticker (`JUP`, `BONK`) or any Solana mint and an amount: a verdict in everyday words, what buying and selling straight back costs at that size from live Jupiter quotes, how easy it is to sell, and the one risk that matters.
2. **A token.** [JUP](https://tolltale-production.up.railway.app/token/JUPyiwrYJFskUPiHa7hkeR8VUtAeFoSYbKedZNsDvCN): the round trip at seven sizes, the largest sale under 1%, 3% and 10% loss, and the token scan (safety, developer, holders, the first 70 buyers).
3. **A wallet.** [This public wallet](https://tolltale-production.up.railway.app/wallet/5g1mPDQMYUc7ic4DwaSGHkvgdykbFZsjiswR8eKfdn8E), or paste any address: what each holding really sells for, every fill audited against the pool's own trades, profit after the cost of selling, pool deposits and daily risk.
4. **A trade without money.** Switch on the demo account on [Profile](https://tolltale-production.up.railway.app/profile#demo) and swap test SOL and USDC at live Jupiter prices. Or create a Tolltale wallet in the page: every swap is simulated on mainnet first and stopped with the reason in plain words before anything is signed.
5. **Telegram.** Open [@tolltalebot](https://t.me/tolltalebot) and send `/scan JUP`, or just a ticker like `BONK`.
6. **API and MCP.** `curl "https://tolltale-production.up.railway.app/api/answer?q=JUP&usd=1000"` answers in JSON. In Claude Code: `claude mcp add --transport http tolltale https://tolltale-production.up.railway.app/mcp` adds 28 read-only tools.
7. **Check the numbers.** [AUDIT.md](AUDIT.md) lists every claim with its evidence and the command to check it again. With a CoinGecko key in `.env`, `php bin/verify.php --base=https://tolltale-production.up.railway.app` recomputes the site's numbers from CoinGecko, Jupiter, Solana RPC and Yahoo Finance without loading any Tolltale code.

To run your own copy, see [Run it in 10 minutes](#run-it-in-10-minutes): PHP and a CoinGecko key (a free Demo key works for most pages).

## Contents

1. [What it is](#what-it-is)
2. [In plain words](#in-plain-words)
3. [Screenshots](#screenshots)
4. [Who it is for](#who-it-is-for)
5. [How it fits the track: Trading & Financial Markets](#how-it-fits-the-track-trading--financial-markets)
   - [The track's five suggested ideas, all built](#the-tracks-five-suggested-ideas-all-built)
6. [Features](#features)
   - [Before you trade: what it costs and how much you can sell](#before-you-trade-what-it-costs-and-how-much-you-can-sell)
   - [Token scan and token intel](#token-scan-and-token-intel)
   - [Execution: swaps, orders and signing](#execution-swaps-orders-and-signing)
   - [After you trade: wallets, fills and profit](#after-you-trade-wallets-fills-and-profit)
   - [Risk, positions and backtests](#risk-positions-and-backtests)
   - [Markets: funding, stock tokens, stablecoins, launches and movers](#markets-funding-stock-tokens-stablecoins-launches-and-movers)
   - [Telegram, plain-language guides and data](#telegram-plain-language-guides-and-data)
7. [How the CoinGecko API is used](#how-the-coingecko-api-is-used)
8. [How Solana is used](#how-solana-is-used)
9. [API and MCP server](#api-and-mcp-server)
10. [Method in short](#method-in-short)
11. [Run it in 10 minutes](#run-it-in-10-minutes)
12. [Verify it yourself](#verify-it-yourself)
13. [Setup](#setup)
    - [Host it on Railway](#host-it-on-railway)
14. [Brand](#brand)
15. [Project layout](#project-layout)
16. [Versions](#versions)
17. [License](#license)
18. [Notes](#notes)

## What it is

Tolltale is a trading cost and exit-risk desk for Solana. A trader sees a price, a "price impact" line and a slippage setting; Tolltale shows what the trade costs end to end. It buys and sells straight back at your size from live Jupiter quotes and prints the toll as a receipt, finds the largest sale that stays under a loss you choose, and scans the token: safety switches read from the mint, the developer wallet, the top holders with balances read on Solana now, and the first 70 buyers. When you trade, the swap is checked against CoinGecko's price, simulated on Solana before your wallet signs, and logged against what actually arrived. Afterwards, any wallet's trades are audited against each pool's own trades from CoinGecko: pool fees, price moves, sandwich bots, network fees and Jito tips. Around that sit the desks a trader uses every week: stop-loss checks and on-chain stop orders, a take-profit ladder as limit orders, recurring orders, a position sizer that counts the exit, portfolio risk with the cost of selling included, pool deposits (LP positions) read from the chain, a funding desk with a carry calculator, tokenized stocks against their listed shares, stablecoin exits, launches and movers with their exit depth, and a demo account with test money at live quotes. Everything is also in a Telegram bot, a free JSON API, an MCP server for AI agents and Solana Blinks.

Built for the Superteam Earn Long Tail hackathon, track "Trading & Financial Markets with CoinGecko Data". Version 1.3.8, December 15, 2026 (see [Versions](#versions)).

## In plain words

- **The problem:** on Solana, the price on the screen is not what you get. Each trade pays fees and moves the price, bots can jump in front of you, and selling a coin later can cost far more than buying it did. Most apps never show the total.
- **What Tolltale does:** it asks the real market, right now, what buying and selling straight back would cost at your size, and says it in one line: "Buy $1,000 and sell right back: you lose 0.4%". It also says how much you could sell before losing more than 3%, and the risks that matter (can the creator make more tokens, do ten wallets own most of it).
- **How you use it:** type a coin's name on the home page, paste its address, or paste it into the Telegram bot ([@tolltalebot](https://t.me/tolltalebot)). Paste a wallet to see what it holds, what its trades really cost and its profit if it sold now.
- **Where the numbers come from:** CoinGecko's market and on-chain data, Jupiter's live quotes and Solana itself, read when you ask. Every sentence is filled with a measured number; nothing is written by an AI.
- **Start here:** `/learn` explains the one idea (the round trip), the four steps (find, size, execute, manage) and 32 trading words, with no crypto knowledge needed. Every panel has a Guide button, and every trading word explains itself on hover or tap.

> On 6 December 2026, buying $1,000 of the dearest trending Solana token on the board and selling it straight back returned $899.89: a $100.11 toll. The same round trip in SOL cost 0.013%.
> The same day, NVIDIA traded on Solana as four different tokens. xStocks and Backpack both sat 4.4% under Friday's Nasdaq close, but within 0.7% of the after-hours print: the 24/7 token market was pricing Monday's open, not mispricing.

## Screenshots

Taken from the live site on December 15, 2026.

<p align="center"><b>Type a token, see what buying and selling it really costs</b><br><img src="notes/screenshots/straight-answer.gif" alt="The straight answer box on the home page: JUP is typed in and picked from the suggestions, Tolltale asks the market, and the answer appears in everyday words. Be careful: buying $1,000 of JUP and selling it straight back loses about $1.58 (0.2%), and more than $250,000 can be sold for under 3% loss. Tapping $10,000 shows the cost at that size: about $40.31 (0.4%)."></p>

<table>
<tr><td width="50%" valign="top"><b>Home: the toll board</b><br><img src="notes/screenshots/home.png" alt="Home page: what a Solana trade really costs, before and after you click. The dearest round trip on the toll board is printed as a receipt: buy $1,000 of HAMX, sell it straight back, get $838.84, a toll of $161.16 (16.12%). The search box and the straight answer box sit below."></td><td width="50%" valign="top"><b>Token check</b><br><img src="notes/screenshots/token.png" alt="Token check for JUP: price, 24 hour change, liquidity and volume at the top, a row of links to each part of the page, and the straight answer in everyday words. Be careful: a $1,000 round trip loses about $1.24 (0.1%) and more than $250,000 can be sold under 3% loss, but 52% of all JUP is not on the market yet and ten wallets own 65%. The token scan starts below."></td></tr>
<tr><td width="50%" valign="top"><b>Wallet check</b><br><img src="notes/screenshots/wallet.png" alt="Wallet check for a public wallet, with the same five tabs as the Telegram bot: selling everything now would bring about $3.92 million in cash, with $35,518 lost to fees and price impact, and its 30 largest swaps of the last 30 days lost $100.97 in hidden costs (pool fees, price moves and tips)."></td><td width="50%" valign="top"><b>Pool deposits on Meteora, Orca and Raydium, read from Solana</b><br><img src="notes/screenshots/lp.png" alt="Pool deposits of one public wallet, read from Solana: 14 open positions worth $57.88, 11 of them out of range and earning nothing, and each Meteora DLMM and Orca position with its value, fee, a range bar, how far the price can move before it leaves the range, and what it earns now."></td></tr>
<tr><td width="50%" valign="top"><b>Stock tokens</b><br><img src="notes/screenshots/stocks.png" alt="Stock tokens on Solana against the real share price: 163 tokens on 63 stocks, ETFs and gold, the widest discount (COINX, 5.1% under fair value), the cheapest $1,000 round trip (TSLAX, 0.016%), and for each token its premium right after its name, fill price, fair value, round trip cost, liquidity and what the issuer can do (move, pause or freeze tokens)."></td><td width="50%" valign="top"><b>Funding desk</b><br><img src="notes/screenshots/funding.png" alt="Funding desk: what futures traders pay each other, as a yearly rate, for 30 Solana tokens across 566 perpetual markets. SOL is at -1.5% a year across 24 exchanges, W pays the most (+11.1%) and PNUT the least (-23.7%), and each token shows its open bets, its highest and lowest exchange and a 7 day trend."></td></tr>
</table>

<p align="center"><b>Token scan, on a phone</b><br><img src="notes/screenshots/scan-mobile.png" alt="Token scan for JUP on a phone: the launch and market numbers (age, price, moves, market cap, all-time high, buys and sells in the last hour), then the safety checks asked as plain questions (Can more tokens be made? No, good. Can your tokens be frozen? No, good), above the phone tab bar with Board, Pulse, Wallet, Profile and More." width="320"></p>

## Who it is for

- **Traders** sizing a position: the round trip at their size, the largest sale under a loss they choose, the stop that sits outside the daily noise, and a swap that is simulated before they sign.
- **People new to trading**: one straight answer in everyday words, a guide on every panel, a demo account with test money at live quotes, and a wallet made in one click.
- **Anyone who wants to know what their trades really cost**: paste a wallet and get the hidden cost of its last 30 days of swaps, what it holds and returns if sold now, and its profit after the cost of selling.
- **Large holders and treasuries**: entry and exit plans in tranches, the whale exit drill, stablecoin and liquid staking exits at $10k to $1M, companies holding SOL and the days it would take to sell.
- **Carry and stock traders**: funding on every venue with the Solana spot round trip counted, tokenized stocks against the listed share, and weekend gaps.
- **Builders and AI agents**: the same numbers through a free JSON API, an MCP server, a CLI and Blinks.

## How it fits the track: Trading & Financial Markets

The track asks two things: are the numbers right, and is the risk handled. Tolltale is built around a trade's life, and every number is a live measurement with its source and time on the page.

| A trader's question | What Tolltale ships |
| --- | --- |
| **Before**: if I buy this now and need out, what do I lose, and how big can I go? | The round trip at seven sizes from live Jupiter quotes, break-even move, the largest sale under 1%, 3% and 10% loss, a position sizer that counts the toll and caps the size at the 3% exit, a token scan (mint and freeze authority, Token-2022 powers, honeypot flag, LP lock, developer wallet, top holders read on Solana now, first 70 buyers) and one verdict at your size. |
| **During**: is this quote fair, and what slippage limit is safe? | A guarded swap checked against CoinGecko's price, a slippage limit from the token's own minute volatility, priority fees from the busiest swap accounts, private sending through Jito, and every transaction simulated on Solana before the wallet signs, with the reason in plain words when it would fail. |
| **After**: what did my trades really cost, where did it go, what would have saved it? | The fill audit: each of a wallet's 30 largest swaps against the same pool's trades just before it (pool fees, price moves, sandwich bots, network fees, Jito tips), by size and by exchange, with advice that follows from the numbers, a fill replay, profit after the cost of selling, and a journal of quote against fill. |
| **Risk**: what can go wrong, and how do I limit it? | Stop-loss checks against the daily range and on-chain stop, trailing stop and OCO orders (Jupiter Trigger V2), a take-profit ladder as limit orders, portfolio VaR with the exit cost added, stress tests through each token's beta, pool deposits on Orca, Raydium and Meteora with their range, a backtester that pays the real toll, and a launch cohort backtest that keeps the dead pools. |
| **Markets**: where is the carry, and is a stock token mispriced? | Funding across 500+ perp markets with a carry calculator, 160+ stock and gold tokens against the listed price with the issuer's multiplier, weekend gaps, the same asset from different issuers, stablecoin exits and depegs. |

### The track's five suggested ideas, all built

The track names five example projects. Tolltale builds each of them on live data, and each has its own page.

| Suggested idea | Where it lives in Tolltale |
| --- | --- |
| **DEX strategy backtester without survivorship bias** | `/cohort`, the launch cohort backtest: every pool a launchpad or DEX created in a 12 hour window N days ago, from the CoinGecko megafilter, which keeps the pools that have since died. One entry and exit rule on hourly candles, fees and slippage on both sides, and a pool with no trades left at the exit counts as a total loss. Every token page also has a backtester (moving average cross, breakout, RSI, buy and hold) that pays the round trip Jupiter quotes at your size right now. |
| **LP position planner** | `/lp`: for one pair, every pool on Raydium, Orca and Meteora, with 30 days of fees at real volume against the impermanent loss of a full-range position. On the same page (the wallet check's Pool deposits tab opens it), pool deposits: every Orca, Raydium and Meteora DLMM position of a wallet read from the chain, in range or not, what it earns a day, and an alert when one leaves its range. |
| **Funding and basis monitor** | `/funding`: funding on about 30 Solana tokens across about 560 perpetual markets as a yearly rate, open interest weighted, each venue's basis against its own index, a 7 day trend, a carry calculator that counts the Solana spot round trip, and alerts on a level and on one venue drifting from the rest (its rate from the median, or its price from its index), in the browser and on Telegram. |
| **Execution-quality report** | The wallet check (`/wallet/{address}`), Trade costs tab: each of the 30 largest swaps measured against the same pool's trades in the minute before it (pool fees and price moves, sandwich bots, network fees, Jito tips), by size and by exchange, with advice that follows from the numbers; a fill replay of 15 second candles around any fill; and `/journal`, quote against fill for every trade made on Tolltale. |
| **Tokenized-asset premium tracker** | `/stocks`: 160+ tokenized stocks, ETFs and gold tokens priced at what Jupiter fills for $1,000, against the listed share (or spot gold) times the issuer's multiplier read from the mint. Whether the gap beats the round trip, weekend gaps against Monday's open, the same asset from different issuers, perps on the same asset, and premium alerts. |

## Features

Every feature, grouped by what it does, with the page where you find it.

### Before you trade: what it costs and how much you can sell

| Feature | Where it is |
| --- | --- |
| Straight answer | Home page, every token page and the Telegram bot. Pick a token and any amount from $1 to $1,000,000 (or one tap on $100, $1,000 or $10,000): one verdict (good to go, be careful, avoid), one headline and a few lines in everyday words: what buying and selling straight back would lose, the largest sale under 3% loss, how much the price usually moves in a day, and up to two risks that matter (supply not released yet, a few wallets owning most of it, a token its maker can freeze or take). Built from the same live quotes and data as the detailed panels below it (`app/Answer.php`). |
| Toll board | `/`: the live round trip at $100, $1,000 and $10,000 for six majors and the Solana pools trending on GeckoTerminal. The dearest round trip is printed as a receipt. |
| Token check | `/token/{mint}`: the round trip at seven sizes from live Jupiter quotes, break-even move, the largest sale under 1%, 3% and 10% loss, risk flags read from the Solana mint (mint and freeze authority, Token-2022 permanent delegate, transfer fee, transfer hook, pausable) plus holder concentration and honeypot status, 30 days of hourly volatility (ATR on 1h, 4h, 1d, drawdown, worst hour and day), likely sandwiches and bot activity in the main pool, and every pool with doubtful ones marked. |
| Trade readiness | Top of every token page: one verdict at your size, Clear to size, Size down or Avoid, with the reasons: the round trip, the exit against your size, red flags and the stop distance. |
| Position sizer | Every token page: a size that counts the toll as part of the loss and caps the position at the 3% exit. |
| Compare | `/compare`: the round trip by size for up to four tokens on one chart. |
| Copycat ticker guard | Every token page: flags a token as "maybe not the real one" when another token with the same ticker trades far more, and shows its mint. Search never picks a copycat. |
| Token picker and logos | Everywhere: type a few letters of a ticker or a name and pick from live suggestions with logos; a token without a logo gets a colored monogram. |

### Token scan and token intel

| Feature | Where it is |
| --- | --- |
| Token scan | Every token page, and the default card in the Telegram bot. The dense check traders expect from a Telegram bot, written for people new to trading ("market value", "money in its pools", "can the creator make more tokens", "trap check"), every line sourced: launchpad and graduation, age, price moves (5m, 1h, 24h), market cap and all-time high, liquidity and this hour's buys and sells, mint and freeze authority, honeypot flag, LP lock, GT Score and Token-2022 powers, the developer wallet (holding now, SOL left, bought and sold at launch), the top 10 holders with balances read on Solana now and how many are fresh wallets, the first 70 buyers (snipers, wallets bundled into the launch block, how many still hold, added, sold part or sold all, as a grid of dots), CoinGecko's top traders by profit, socials, trending rank and links. Every holder share, the creator and every buyer opens that wallet (`app/Scan.php`). |
| Whale exit drill and smart money | Every token page: what the largest holder, and the top five together, would get selling into today's pools (BONK's largest holder: $84.9k for a $16M bag on 6 December 2026), and the average buy and sell prices of the most profitable traders against today's price. |
| Holder trend, trade tape, supply overhang, news | Every token page, loaded when scrolled into view: holders over 30 days against price with a read when they diverge; the 24 hour trade tape in three size cuts (every trade, above $1,000, above $10,000); supply issued but not circulating, valued now and set against the largest sale under 10% loss (JUP: $97M idle, 234 times that sale); CoinGecko news and insights with the price 24 hours after each item. |
| Live tape | Every token page: every trade in the main pool as it happens, from the CoinGecko WebSocket (OnchainTrade channel) relayed by the server as server-sent events, so the key never reaches the browser. Running totals of buys and sells and a live chart. A session pauses after 3 minutes or 900 trades and stops when the tab closes; hosts that hold streams back fall back to a shared background collector read by a 2 second poll. |
| Depth chart and busiest hours | Every token page: a virtual order book drawn from the live quotes, and average volume by UTC hour so large trades can go when pools refill fastest. |
| Solana pools against exchanges | Every token page: order book depth within 2% on trusted centralized venues, from CoinGecko tickers with depth, next to the largest Jupiter buy and sell within 2% of the live midpoint; plus Solana's midpoint against the exchanges' last prices, and the spread across the token's own pools. |
| How fast the pool recovers | Every token page: for the largest trades of the last 24 hours, the move in the trade's minute and the minutes until half of it reverted, from 1 minute pool candles. JUP on 6 December 2026: about 30 minutes to recover half after a $20k trade. |
| Hedge finder | Every token page: beta and correlation to SOL from 30 days of hourly returns, the SOL perp short that cancels it, the risk left over and the funding the short earns or pays; plus routing savings, Jupiter's route against the best single pool at $10,000. |
| LP check | Every token page: for each pool with a published fee tier, the fee yield at today's volume and the price move that 30 days of fees cover for a full-range position. |
| Share cards | `/og/token/{mint}.png`: every token page unfurls on X, Telegram and Discord with a card of its live round trip by size and the largest sale under 3% loss, drawn on the server. |

### Execution: swaps, orders and signing

| Feature | Where it is |
| --- | --- |
| Guarded swap | Every token page: connect Phantom, Solflare or Backpack, get a Jupiter quote checked against CoinGecko's price, see the minimum received, the worst case, the round trip at that size and a suggested slippage limit, then sign. Tolltale waits for confirmation, reads what actually arrived from the transaction and logs quote against fill in the journal (`/journal`, CSV export). |
| Simulate before you sign | Every swap, limit order, take-profit rung, recurring order and stop order deposit: the unsigned transaction runs against mainnet state (`simulateTransaction`) before the wallet sees it. A failure stops the flow with the reason in plain words: no SOL for the network fee, not enough for the amount plus fees and rent, not enough of the token, the price moved past the slippage limit. |
| Tolltale wallet | Connect wallet, then Create a new wallet: a Solana wallet made in the browser in one click, for people without Phantom. The ed25519 key (tweetnacl) stays in this browser's storage, encrypted with a password if one is set (PBKDF2-SHA256, 210,000 rounds, then AES-GCM). It signs for its own signer slot and sends through `POST /api/tx/send`, where the server checks every signature against its signer before anything reaches Solana. Backup as a Solana CLI file or as a secret key that imports into Phantom. |
| Private sending through Jito | Swap panel: a switch that builds the swap with a Jito tip instead of a priority fee (75th percentile of landed tips), has the wallet sign only, simulates it with signature checks, then sends it to Jito's block engine as a bundle, so a swap that would fail does not land and costs nothing. |
| Slippage and priority fee advisors | Swap panel: a slippage limit from the token's own minute volatility (a 99% move over the 30 seconds a swap can wait) plus half the round trip; what a swap pays in priority fees right now, from the busiest swap accounts over the last 150 slots. |
| Stop-loss check and on-chain stop orders | Every token page: for a position and a stop distance, the stop price, what it sells for once triggered after the exit toll at that size, the worst fill the slippage limit allows, and on how many of the last 30 days the price fell that far within a day, with a warning when the stop sits inside the daily ATR. Then a stop alert (browser and Telegram), or a real order on Jupiter Trigger V2: a stop, a trailing stop or take profit and stop as one OCO order, signed by the wallet. |
| Take-profit ladder as limit orders | Every token page: sell a position in rungs from a first to a last percentage above the live midpoint; each rung is checked against the exit curve and placed as a Jupiter limit order the wallet signs; open orders are listed with a cancel button. |
| Entry and exit planner, recurring orders | Every token page: the cost of buying or selling a position at once against tranches that each stay under a limit, paced to a share of daily volume. Any plan can be signed as a Jupiter recurring order: N orders, one every few hours, cancellable on jup.ag. |
| Blinks | `/api/actions/toll/{mint}`: a Solana Action for any token, with the live toll in the card and Buy $10, Buy $50 or any amount. Tolltale refuses to build a buy for a token Jupiter cannot sell, and blocks buys above 5% price impact. |

### After you trade: wallets, fills and profit

| Feature | Where it is |
| --- | --- |
| Wallet check | `/wallet/{address}`: paste or connect a wallet. Five tabs, the same names and numbers as the Telegram bot: Holdings, Trade costs, Profit, Pool deposits and Daily risk. The 30 largest swaps of the last 7 or 30 days are each checked against the same pool's trades in the minute before them: pool fees and price moves, sandwich losses, network and priority fees and Jito tips, by size and by exchange, with advice that follows from the numbers. Every holding is priced with a live sell quote: what the bag returns if sold now. |
| Profit after the cost of selling (exit PnL) | The Profit tab: for each holding, value now, cost (balance held times CoinGecko's average buy price), profit on paper, the cost of selling from a live quote, and what it could take home. CoinGecko's own unrealized figure assumes the wallet still holds everything it bought minus what it sold, which is wrong for wallets that move tokens out, so it is not used. |
| Fill replay | Wallet check: open a fill and replay four minutes of 15 second candles from CoinGecko around it, with the fill price marked against the candle at that moment. |
| Selling plan for the hardest holdings | Wallet check: the five holdings that lose the most when sold at once each get a tranche plan under 1% loss per sale, paced at 10% of daily volume. |
| Pool deposits (LP positions) | `/lp#positions`, and the Pool deposits tab: every Orca Whirlpool, Raydium CLMM and Meteora DLMM position of a wallet, read from the chain: tokens held now and their value, in range or not with a range bar, how far the price can move before it stops earning, fees per day at the last 24 hours of volume, and value against simply holding (for positions untouched since opening). An alert fires when a position leaves its range. |
| Journal and positions from your fills | `/journal` and `/profile`: quote against fill for every trade made here, real and demo separately: average cost, realized result, and what the rest returns if sold now from a live quote. |
| Demo account and paper bots | `/profile#demo`: practice with test money (10 SOL and 1,000 USDC). Swaps fill at the live Jupiter quote with its real toll but nothing is signed or sent. Any backtested strategy can run forward on the demo account, trading on each new 4 hour candle at a live quote; the bot and the backtest call the same signal function. |
| Profile | `/profile`: the wallet (create, back up, set a password, lock, remove), what it holds, the demo account, watchlist and alerts, recent fills, a default slippage limit, and export, import or clearing of everything Tolltale keeps in the browser. |

### Risk, positions and backtests

| Feature | Where it is |
| --- | --- |
| Portfolio risk with the exit counted | `/risk`: positions from the watchlist, a wallet or typed in. One-day VaR at 95% and 99% from 90 days of pool prices (the same method for crypto, stock tokens and gold), the worst day, correlations, each position's share of the risk against its weight, and the cost of exiting each position at its size. Liquidity-adjusted VaR adds that exit cost. A wallet gives its 8 largest tokens above $1, stablecoins left out: the same rule as the bot's Daily risk, so both show the same numbers. |
| Watchlist and stress test | `/watchlist`: positions without a wallet, valued at the market midpoint, what selling each one returns now, profit after the exit toll, an alert when the exit at your size gets too expensive, and what the positions return if SOL falls 10%, 20% or 30%, through each token's beta and the exit toll at the new size. |
| Backtester with the real toll | Every token page: moving average cross, breakout, RSI mean reversion or buy and hold on 30 days of 4 hour candles, where every trade pays the round trip Jupiter quotes at your size right now. Fills at the next candle's open, so nothing peeks ahead. |
| Launch cohort backtest | `/cohort`: a backtest without survivorship bias. Every pool a launchpad or DEX created in a 12 hour window N days ago, from the CoinGecko megafilter, which keeps pools that have since died. One rule (buy H hours after launch if it traded V dollars, sell D hours later) on hourly candles, with fees and slippage on both sides. A pool with no trades before the exit counts as minus 100%. |
| LP pair planner | `/lp`: for one pair, every pool on Raydium, Orca and Meteora side by side: 30 days of daily volume times the fee tier times your share of the pool, against the impermanent loss of a full-range position from the pair's real price path. |
| Screener with a decision log | `/screener`: rules on the live $1k and $10k round trips, liquidity and mint powers sort every board token into Pass, Watch or Avoid with the reason. Each run is logged with its rules and what changed since the last run, and exports to CSV. |

### Markets: funding, stock tokens, stablecoins, launches and movers

| Feature | Where it is |
| --- | --- |
| Funding desk | `/funding`: perpetual funding on about 30 Solana tokens across about 560 markets as APR, OI weighted, with basis against each venue's own index, a 7 day trend, a carry calculator that includes the Solana spot round trip and the perp fees, liquidation distance, and alerts on levels and on one venue drifting from the rest. |
| Stock tokens | `/stocks`: 160+ tokenized stocks, ETFs and gold tokens on Solana (xStocks, Backpack, Ondo, Securitize, Tether Gold, Paxos Gold and more), each priced at what Jupiter fills for $1,000 against the listed share price times the issuer's dividend multiplier read from the mint. Gold is priced against spot per troy ounce, with the token unit detected. Round-trip cost, whether the gap beats the toll, issuer controls (can move tokens, can pause, can freeze), and premium alerts. |
| Weekend gaps, carry and issuers | `/stocks`: for each of the last 12 weekends, the token's move from Friday's close to 30 minutes before Monday's open against the listed stock's real Monday gap (on 13 December 2026: the right direction 103 times out of 107 across ten stocks and ETFs, missing the size by 0.3 to 1.4 points on average; on 6 December, 95 out of 99); long the token and short the same stock's perpetual; the gap between issuers of the same stock after both tolls. |
| Treasury desk, stablecoin depegs, companies holding SOL | `/treasury`: what selling $10k, $100k and $1M of each Solana stablecoin into USDC costs (on 6 December 2026, $1M of USDe cost 44.7%), and liquid staking tokens into SOL; 90 days of hourly prices per stablecoin with the lowest print and hours below $0.995 and $0.99; every listed company holding SOL and the days it would take to sell at a 10% share of SOL DEX volume. |
| Pulse | `/pulse`: Solana launches live in three columns (new pairs, bonding curves in their final stretch, curves that just migrated), each card with market cap, liquidity, last hour buys and sells, and exit depth: the most sellers can be paid. One tap quotes a live $100 and $500 round trip. A market strip with fear and greed, global market cap, SOL and Solana sectors. |
| Radar | `/radar`: movers you can exit (CoinGecko's top gainers and losers on Solana with a live $1,000 round trip and the share of the move the toll eats; on 6 December 2026, 11 of 15 Solana movers cost more than 5% to round trip), new listings with their exit depth, trending searches and pools with turnover, and sectors with accelerating volume. |

### Telegram, plain-language guides and data

| Feature | Where it is |
| --- | --- |
| Telegram bot | [@tolltalebot](https://t.me/tolltalebot), `/docs#telegram`: the whole site with buttons that edit one card in place: the toll board, token cards with 17 screens (stop-loss check, exit plan, take-profit ladder, backtest, volatility and sizing, bot scan, holders and whale drill, hedge, exchange depth, supply, trade tape, holder trend, news, impact recovery, LP pools, a swap quote with a Blink to sign in your own wallet, share card), Pulse, Radar, screener, compare, funding, stock tokens, treasury, cohort backtest, fees, status and the glossary. Wallet cards in everyday words with the same five tabs as the web. A demo account per chat, alerts checked every 2 minutes with Mute, Pause and Delete buttons. 26 commands; a pasted address opens the token scan or the wallet card. The bot computes with the same code as the site: its PHP backtest matches the web's JavaScript backtest to nine decimals. |
| Plain-language guides | Every page and panel, `/learn`: every panel title has a Guide button (what it is, how to use it, how to read the numbers, a worked example), every page has a How to use this page button, and `/learn` walks through the round trip, the four steps, the safety rules and 32 words. |
| Data status | `/status`: the CoinGecko endpoints Tolltale reads and what for, calls made today per endpoint, the monthly allowance from `/key`, Jupiter calls this minute and how fresh each desk is. |
| Method | `/method`: every formula and assumption, so the numbers can be checked. |
| Docs | `/docs`: the JSON API with curl examples, MCP setup for Claude Code, Claude Desktop and Cursor, the CLI, Blinks, the Telegram bot and the brand kit. |
| Check the numbers yourself | `bin/verify.php`: re-fetches CoinGecko, Jupiter, Solana RPC and Yahoo Finance and recomputes Tolltale's numbers independently. See [Verify it yourself](#verify-it-yourself). |

## How the CoinGecko API is used

Tolltale runs on the CoinGecko Pro API: every request goes to `https://pro-api.coingecko.com/api/v3` with the key in the `x-cg-pro-api-key` header, from the server only. Responses are cached on disk (30 seconds to 30 days by how fast the data changes), requests run in parallel with `curl_multi`, and a daily call cap protects the key; `/status` shows the calls made today per endpoint.

| Endpoint | Used for |
| --- | --- |
| `/onchain/networks/solana/tokens/{address}` with `include=top_pools` | Token price, FDV, volume, reserves, launchpad status |
| `/onchain/networks/solana/tokens/{address}/info` | GT Score, holder distribution, honeypot flag, creator holdings |
| `/onchain/networks/solana/tokens/{address}/pools` | Every pool for the token, liquidity, volume, trades, age, locked liquidity |
| `/onchain/networks/solana/tokens/multi/{addresses}` | Majors on the toll board, symbols in the wallet check |
| `/onchain/networks/solana/tokens/{address}/top_holders`, `/top_traders` | Token scan: who to read on Solana, the most profitable traders |
| `/onchain/networks/solana/pools/{pool}/ohlcv/hour` | 720 hourly candles for volatility, ATR, drawdown and the price chart |
| `/onchain/networks/solana/pools/{pool}/trades` | Bot and sandwich scan on the main pool |
| `/onchain/networks/solana/pools/{pool}/trades/range` (Analyst) | The benchmark for every audited fill, and the first 70 buyers read back to the launch pool's first second |
| `/onchain/networks/solana/wallets/{address}/trades` (Analyst) | Every swap leg of the audited wallet |
| `/onchain/wallets/{address}/balances` (Analyst) | Holdings for the exit value |
| `/onchain/wallets/{address}/pnl` (Analyst) | Average buy price for exit PnL, all-time realized and unrealized PnL |
| `/onchain/networks/solana/trending_pools`, `/onchain/search/pools` | Trending tokens for the board, search |
| `/onchain/simple/networks/solana/token_price/{addresses}` | Reference prices for swaps, stock tokens and the demo account |
| `/derivatives` | Perpetual tickers: funding, open interest, index, spread, and perps on tokenized stocks and gold |
| `/onchain/pools/megafilter` (Analyst) | Every pool a DEX created in a past window, dead ones included, for the cohort backtest; bonding curves and landings for Pulse |
| `/onchain/networks/solana/new_pools` | Pulse: new pairs |
| `/onchain/networks/solana/tokens/{address}/holders_chart` (Analyst) | Holder trend |
| `/onchain/networks/solana/tokens/{address}/trades` (Analyst) | Trade tape, whale tape, and the holders of a token too new for CoinGecko's holder list |
| `/onchain/pools/trending_search`, `/search/trending` | Attention radar |
| `/onchain/categories`, `/onchain/categories/{id}/pools` | On-chain narratives |
| `/global`, `/global/fear_and_greed_chart` (Analyst) | Market pulse, fear and greed |
| `/coins/categories` | Solana sectors |
| `/coins/top_gainers_losers` (Analyst) | Movers you can exit |
| `/coins/list/new` (Analyst) | Fresh listings on Solana |
| `/coins/{id}`, `/coins/{id}/supply_breakdown` (Analyst) | CoinGecko profile, supply overhang |
| `/news`, `/insights` (Analyst) | News and insights with the price reaction |
| `/companies/public_treasury/solana` | Companies holding SOL |
| `/key` | Data status: plan and monthly allowance |
| WebSocket `OnchainTrade` (Analyst) | Live tape on the token page |
| `/rwas/markets`, `/rwas/{id}?tokens=true`, `/rwas/{id}/market_chart` | Tokenized stocks and ETFs, their Solana mints, and hourly prices for weekend gaps |
| `/coins/{id}/market_chart` | Stablecoin depegs: 90 days of hourly prices |
| `/onchain/networks/solana/pools/{pool}/ohlcv/day` | 30 days of daily volume and price per pool for the LP planner |
| `/onchain/networks/solana/pools/{pool}/ohlcv/minute` | Minute volatility for the slippage advisor and impact recovery |
| `/onchain/networks/solana/pools/{pool}/ohlcv/second` (Analyst) | 15 second candles around a fill for the replay |
| `/coins/{id}/tickers?depth=true` | Order book depth within 2% on centralized venues |
| `/coins/markets`, `/coins/list?include_platform=true`, `/simple/price`, `/search` | Spot prices and Solana mints for the funding desk, search by name |
| `/onchain/networks/solana/pools/multi/{addresses}` | 24 hour volume and token symbols for LP positions |

Attribution follows the CoinGecko attribution guide: "Price and market data provided by CoinGecko" and "On-chain data provided by GeckoTerminal" with links, on every page and under each table.

## How Solana is used

- **Wallets**: connects Phantom, Solflare, Backpack and any Wallet Standard wallet without an SDK; on phones without an extension it opens the page inside the wallet app.
- **Transactions**: builds Jupiter swaps for the connected wallet, simulates them on mainnet (`simulateTransaction`) before the wallet sees them, sends them with `solana:signAndSendTransaction`, then reads the confirmed transaction to log what actually arrived.
- **Tolltale wallet**: an ed25519 keypair made in the browser. It parses the versioned (or legacy) message, finds its own slot among the required signers, signs, and relays the signed transaction with `sendTransaction` (preflight on). The relay checks every required signature with libsodium first, maps Solana's preflight error and logs to a plain reason, and refuses the same transaction twice. Proved on Solana devnet: two transfers signed in the page and relayed through `/api/tx/send` landed and were read back (links in [AUDIT.md](AUDIT.md#solana-devnet-transactions)).
- **Private sending**: swaps can carry a Jito tip and go to Jito's block engine (`sendTransaction` with `bundleOnly=true`) after the wallet signs with `solana:signTransaction` and the server simulates them with signature checks.
- **Orders**: Jupiter limit orders (Trigger API) for the take-profit ladder, recurring orders for entry and exit plans, and Jupiter Trigger V2 for stop, trailing stop and OCO orders: login with `solana:signMessage`, a deposit signed by the wallet, open orders listed and cancelled with a signed withdrawal.
- **LP positions**: every NFT in the wallet (Token and Token-2022), the position account derived from it as a program address (`["position", nft mint]`, computed in PHP with an ed25519 curve check), Orca Whirlpool and Raydium CLMM position and pool accounts decoded with `getMultipleAccounts`, and the opening transaction read for what was put in. Meteora DLMM positions are found with `getProgramAccounts` (the PositionV2 discriminator and the wallet as owner), extended positions wider than 70 bins included; each position's liquidity share per bin is set against the bins of the pool's bin arrays (`["bin_array", pool, index]`), and the pool account gives the active bin, bin step and fees.
- **Solana Actions and Blinks**: `actions.json` plus a toll-check action with guarded buy buttons, valid CORS and action headers.
- **On-chain reads**: mint accounts for mint and freeze authority and Token-2022 extensions, including the scaled UI amount multiplier that stock tokens use for dividends and splits; token accounts for holder and buyer balances; `getTransaction` for network fees and Jito tips; `getSignatureStatuses` for confirmations.

## API and MCP server

No key, CORS open. Nothing moves on Solana unless a wallet signs: the routes that build transactions (swaps, limit, recurring and stop orders, the Blink buy) return them unsigned, and the relay sends only what a wallet signed, after checking every signature. Each visitor has its own share of what the site shares: 300 new CoinGecko lookups and 300 Jupiter quotes per 10 minutes (1,500 CoinGecko lookups a day), 40 transactions simulated or sent, 600 Solana node reads and 120 MCP calls per 10 minutes, at most 10 MCP messages per request; past it the answer is HTTP 429 with how long to wait, and cached answers do not count. Full reference with examples at `/docs`, OpenAPI at `/openapi.json`.

```bash
curl -s https://<host>/api/answer?q=JUP&usd=1000                                  # the straight answer, in everyday words
curl -s https://<host>/api/token/JUPyiwrYJFskUPiHa7hkeR8VUtAeFoSYbKedZNsDvCN/tolls  # round trips by size, exit capacity
curl -s https://<host>/api/token/JUPyiwrYJFskUPiHa7hkeR8VUtAeFoSYbKedZNsDvCN/scan   # token scan
curl -s "https://<host>/api/token/JUPyiwrYJFskUPiHa7hkeR8VUtAeFoSYbKedZNsDvCN/unwind?usd=250000&maxLoss=0.01&participation=0.1"
```

| Path | Returns |
| --- | --- |
| `GET /api/answer?q=&usd=` | The straight answer for a ticker or mint, in everyday words |
| `GET /api/token/{mint}/scan` | Token scan: launch, safety, developer, top holders, first 70 buyers, top traders, socials |
| `GET /api/board` | The toll board |
| `GET /api/token/{mint}`, `/tolls`, `/chart`, `/bots` | Overview, pools and flags; round trips and exit capacity; hourly candles and volatility; sandwich and bot scan |
| `GET /api/token/{mint}/{holdertrend,flow,supply,news,holders,hedge,cex,slippage,recovery,ladder}` | Token intel, whale exit drill, hedge, exchange depth, slippage advisor, impact recovery, take-profit ladder |
| `GET /api/token/{mint}/stop?usd=&stop=&slip=`, `/unwind?usd=&maxLoss=&participation=&side=` | Stop-loss check; entry and exit planner |
| `GET /api/wallet/{address}/{holdings,trades,audit,pnl,exitpnl,lp}` | Wallet check: exit value, swap summary, fill audit, PnL, exit PnL, LP positions |
| `GET /api/swap/quote`, `POST /api/swap/build`, `POST /api/swap/simulate`, `POST /api/tx/send`, `GET /api/tx/{signature}` | Guarded swap flow: quote, unsigned build, simulation, signature-checked relay, confirmation |
| `POST /api/orders/limit`, `GET /api/orders/open/{wallet}`, `POST /api/orders/cancel`, `POST /api/plan/order`, `POST /api/trigger2/...` | Limit orders, recurring orders, Jupiter Trigger V2 stop orders |
| `GET /api/funding`, `/api/stocks`, `/api/stocks/gaps`, `/api/treasury`, `/api/treasury/companies`, `/api/stables/depeg` | Funding, stock tokens, weekend gaps, treasury desk, companies holding SOL, depegs |
| `GET /api/pulse/{new,stretch,migrated,market}`, `/api/radar/{movers,listings,attention,sectors}` | Pulse and Radar |
| `POST /api/risk`, `GET /api/cohort`, `GET /api/lp/{mint}`, `GET /api/screener` | Portfolio risk, cohort backtest, LP pair planner, screener |
| `GET /api/live/{pool}` (server-sent events), `GET /api/live-poll/{pool}` | Live tape |
| `GET`, `POST /api/actions/toll/{mint}`, `GET /actions.json` | Solana Action (Blink): the toll card, and a guarded buy for the wallet to sign |
| `GET /api/search?q=`, `/api/status`, `/api/health`, `/api/network/fees`, `/api/jito/tip`, `/api/prices?m=` | Search, data status, health, priority fees, Jito tip, on-chain prices |
| `POST /api/tg/hook` | Telegram webhook (checks the secret token header) |
| `POST /mcp`, `GET /openapi.json`, `GET /llms.txt`, `GET /cli`, `GET /og/token/{mint}.png` | MCP server, spec, agent guide, CLI download, share card |

The MCP server (Streamable HTTP at `/mcp`) exposes 28 read-only tools: `search_tokens`, `plain_answer`, `token_scan`, `toll_check`, `token_risk`, `plan_unwind`, `quote_swap`, `toll_board`, `wallet_exit_value`, `wallet_audit`, `lp_positions`, `funding_rates`, `stock_tokens`, `treasury_exits`, `network_fees`, `cohort_backtest`, `lp_pair_planner`, `screen_tokens`, `pulse_feed`, `market_radar`, `token_intel`, `sol_treasuries`, `portfolio_risk`, `weekend_gaps`, `impact_recovery`, `stablecoin_depeg`, `exit_ladder`, `stop_loss_check`.

```bash
claude mcp add --transport http tolltale https://<host>/mcp
```

The CLI is one PHP file with no dependencies (`bin/tolltale.php`, also served at `/cli`):

```bash
curl -o tolltale.php https://<host>/cli && export TOLLTALE_URL=https://<host>
php tolltale.php toll JUP
php tolltale.php unwind JUP 500000 --max-loss=1
php tolltale.php audit <wallet> --days=30
```

## Method in short

- **Round trips are quotes, not models.** The toll is what Jupiter would pay back for exactly the tokens it just sold you, at your size, now.
- **A swap's toll is measured against the live midpoint, not a cached price.** Selling 122 SOL quoted at 0.017% price impact first showed a $48 "toll" because CoinGecko's cached SOL price sat 1% above the market. The toll of one swap is 1 - sqrt(round-trip return), from two quotes in the same second ($0.60 on that trade), and the cached-price gap is shown separately.
- **Exit sizes use a live reference.** Exit losses are measured against the midpoint of the smallest round trip quoted in the same second, and the page says when the CoinGecko price lags.
- **Fills are benchmarked in token units against the pool itself**: the midpoint of the last buy and last sell by other wallets in the minute before, so no USD conversion and no cross-pool noise enters.
- **Sandwich detection rejects market makers.** Same-slot buy, victim, sell is not enough: the bot must profit and the victim must pay at least the front-run price. A naive scan of 19,296 recent trades flagged 42 sandwiches; all 42 were two-sided market making at a loss. Tolltale reports 0.
- **The token scan reads balances on Solana, not from a snapshot.** CoinGecko's top holder list says which wallets to look at; each balance is read from the chain now. A token minutes old is ranked by the wallets that traded it. The first 70 buyers are read back to the launch pool's first second.
- **Stock tokens include the mint's multiplier.** SPYx carries 1.0075 and MCDx 1.026 from reinvested dividends, and one SanDisk token 8.0; without it those would read as fake premiums of about 0.7%, 2.6% and 700%. Gold tokens are priced per unit (ounce or gram).
- **Thin pools never feed a headline.** If a $1,000 round trip costs more than 3%, the row says "thin pool".
- **LP positions are recomputed from raw accounts**: liquidity, tick range and the pool's square-root price for Orca and Raydium, each bin's share for Meteora DLMM, with fees shown at today's volume rather than stale on-chain fee fields (for Meteora at the base fee, a floor).
- **A stop inside the noise is flagged**: the stop check counts the days in the last 30 that fell as far as the stop and warns when the stop is closer than the daily ATR.
- **Funding intervals are labeled**: hourly venues and 8 hour venues are compared on the same APR; an unknown interval is marked "assumed" and never picked as best.
- **Demo results are not flattered**: balances are valued at CoinGecko's on-chain prices and the tolls paid are shown next to the result; only USDC is pinned to $1.

Every formula and assumption is on `/method`.

## Run it in 10 minutes

```bash
cp .env.example .env               # put your CoinGecko key in COINGECKO_API_KEY
php bin/warm.php                   # first run only: fills the shared caches, about 6 minutes
php -d opcache.enable=0 -S 127.0.0.1:8000 index.php    # then open http://127.0.0.1:8000
                                                       # (opcache off: with it on, some PHP builds serve 404 for /assets)
```

Without a key, or with one CoinGecko refuses, every page says which setting to fix. A free Demo key works with `COINGECKO_PLAN=demo` (the wallet audit needs Analyst or above). PHP's built-in server answers one request at a time, and the home page asks for five desks at once; after `php bin/warm.php` it is ready in seconds. On macOS or Linux with PHP 7.4 or newer, `PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8000 index.php` answers several requests at once. Apache has neither limit.

## Verify it yourself

Every claim in this README, its evidence and the command to check it again are in **[AUDIT.md](AUDIT.md)**, together with the security review. The test scripts are in [tests/](tests/):

```bash
TT_BASE=https://tolltale-production.up.railway.app python tests/api_check.py   # every endpoint, MCP tool and internal link
TT_BASE=https://tolltale-production.up.railway.app node tests/browser/pages.js # every page at 1280 and 390 px
php tests/security_unit.php                                                     # the security rules on the app code
```

The app also checks its own numbers against the raw sources:

```bash
php bin/verify.php --base=https://tolltale-production.up.railway.app
```

`bin/verify.php` loads no Tolltale code: every check fetches the raw source itself (CoinGecko, Jupiter, Solana RPC, Yahoo Finance) and recomputes the number. PASS means it matches, WARN that it moved by more than the tolerance since Tolltale cached it (the line says how old), FAIL that the number or its arithmetic is wrong. It checks, among about 110 others:

- prices and round trips against fresh Jupiter quotes, exit sizes, the toll arithmetic;
- mint and freeze authority and Token-2022 powers read from the mint account;
- stock token fair values with the mint's multiplier, funding APRs, VaR from raw candles;
- every open LP position of two sample wallets recomputed from raw Orca, Raydium and Meteora accounts: amounts, ownership (the NFT in the wallet, or the Meteora position's owner field), the in-range flag against the pool, and for Meteora the bin layout itself (each stored bin price equals the one from its bin id);
- the token scan's top holder summed from every token account, the buyer tallies and the developer wallet;
- the stop-loss arithmetic against a fresh sell quote, and that on-chain stop orders sign in through the proxy.

Small differences come from refresh intervals: Tolltale caches each source for 30 seconds to a day, and a quote that moved since is reported as a warning with its age, never as a pass.

## Setup

Requirements: PHP 7.2 or newer with `curl`, `json` and `mbstring` (no database, no Composer, no build step). Two more extensions switch on two features: `gmp` for LP positions and `gd` with FreeType for the per-token share cards (without them those two say so). XAMPP has all of them. Apache with `mod_rewrite`, or PHP's built-in server.

1. Point a virtual host's DocumentRoot at this folder (it also runs in a subfolder). `.htaccess` routes everything through `index.php` and refuses `app/`, `bin/`, `data/`, `docker/`, `notes/`, `tests/`, dotfiles and the Markdown files.
2. Create the environment file and add your key: `cp .env.example .env`. Only `COINGECKO_API_KEY` is required. Everything else is free and keyless by default: the public Solana RPC, Jupiter's free quote API, Jito's block engine, Yahoo Finance's delayed share prices and gold-api.com's spot gold. Optional: `TELEGRAM_BOT_TOKEN` (the bot and alerts with every tab closed) and `JUPITER_API_KEY` (free from Jupiter's developer portal; with `JUPITER_BASE=https://api.jup.ag` every Jupiter call goes through the keyed API, and on-chain stop, trailing stop and OCO orders switch on). `JUPITER_RPM` sets the calls a minute the whole site shares. `APP_URL` is the public https address: links, the sitemap and the Telegram webhook use it. Behind a proxy, `TT_CLIENT_IP_HEADER` names the header that proxy sets with the visitor's address (`X-Real-IP` on Railway, `CF-Connecting-IP` behind Cloudflare), so the per-visitor limits count visitors and not the proxy. `TT_LIVE_CALLS` and `TT_ALERT_CALLS` cap what live tapes and Telegram alert rounds may spend of the daily CoinGecko budget.
3. Make sure the web server can write to `data/` (caches, alerts, the log).
4. Keep the shared pages warm every 10 minutes: `php bin/warm.php` (cron, or `bin/warm-hidden.vbs` from a Windows scheduled task).
5. Telegram (optional): create a bot with @BotFather, put its token in `TELEGRAM_BOT_TOKEN`, then `php bin/alerts.php --setup` points the webhook at `/api/tg/hook` and sets the command menu; `php bin/alerts.php` every 2 minutes sends the alerts. The webhook checks Telegram's secret token header on every call. Without a public https address the bot falls back to polling.

### Host it on Railway

The `Dockerfile` builds Apache with PHP 7.4, `mod_rewrite`, `gmp` and `gd` with FreeType. `docker/start.sh` listens on `$PORT` and runs the Telegram alerts every 2 minutes and the cache warm every 10 minutes inside the same container, so no cron is needed. Put the keys in the service variables (the same names as `.env.example`; `.env` is never uploaded, and `.railwayignore` keeps `data/` out), set `APP_URL` to the public address so the Telegram webhook points there, and mount a volume at `/var/www/html/data` so caches, alerts and Telegram links survive a redeploy. The live site runs exactly this way:

```bash
railway init --name tolltale
railway add --service tolltale
railway volume add --mount-path /var/www/html/data
railway domain                                   # gives https://<name>.up.railway.app
railway variables --set COINGECKO_API_KEY=... --set APP_URL=https://<name>.up.railway.app
railway up
```

## Brand

A toll rate sign for Solana trades. The look comes from the road, not from a trading terminal: rows of trade sizes with a price per size like a toll plaza sign, Overpass (an open descendant of the Highway Gothic road sign face) as the one type family, and the amber of road paint, which is reserved for the toll itself: amber means "what you pay" and nothing decorative is amber. The signature element is the toll slip, an itemized receipt with a dashed tear line and one total. Dark by default (asphalt at night) with a light theme like the white panel of a road sign. The full design contract is in `notes/DESIGN.md`; the brand kit is in `assets/brand/` and on `/docs#brand`: logos for dark and light backgrounds, the app icon, the 1500 x 500 banner and its animated version (`tolltale-banner.gif`, a toll slip printing three real round trips from the live toll board of 9 December 2026, drawn frame by frame so it loops without a seam), a brand sheet, and the Telegram bot's avatar, menu banner and description picture.

## Project layout

```
index.php            front controller (also the router for PHP's built-in server)
app/                 PHP classes and views: Token, Wallet, Scan, Answer, Swap, Orders, Stops, LpPos, Funding, Stocks,
                     Treasury, Pulse, Radar, Edge (risk, exit PnL, cohort), Tg* (the Telegram bot), Mcp, Actions,
                     OpenApi, CG (CoinGecko client), Jup, Rpc, Cache, Budget, Router
assets/              CSS, plain JavaScript (hand-built SVG charts), self-hosted fonts, brand kit
bin/warm.php         fills the shared caches; run every 10 minutes
bin/alerts.php       Telegram alerts every 2 minutes; --setup points the webhook and sets the bot's menu
bin/verify.php       recomputes Tolltale's numbers from the raw sources, loading no Tolltale code
bin/tolltale.php     the CLI, also served at /cli
bin/live-collector.php  one CoinGecko WebSocket per pool for hosts that hold streams back
Dockerfile, docker/  the one-container deploy (Apache, PHP, alerts and warm loops)
tests/               the audit scripts: API, pages, flows, bot, dry run, security
data/                caches, alerts and the log (not committed)
ARCHITECTURE.md      the system in six diagrams (Mermaid, drawn by GitHub)
notes/               design contract and screenshots
LICENSE              MIT; the fonts (SIL OFL 1.1) and tweetnacl (public domain) keep their own licenses
```

No framework, no build step, no client-side dependencies (tweetnacl is vendored for the browser wallet).

## Versions

- **1.3.8** (December 15, 2026): a three-phone review (iPhone 13, iPhone SE, Pixel 7). Wide tables keep their first column in view, fade at the edge while there is more to swipe, and put the answer right after the name (stock premium, what a holding sells for, profit to take home, a venue's yearly funding, radar round trips); the toll board's sizes stay on top while it scrolls. Every trade checked no longer runs a trade into its size. Sheets hold the page still and the phone's Back gesture closes them. Inputs are 16px, so phones do not zoom; buttons, amount chips and links are 44px to a finger. A quote's age counts up and offers a fresh quote after 30 seconds, one tap on Get the answer asks once, and the receipt names the token even when the quotes arrive first. Blank cells say why (not quoted, no share price, no route), and a Try again after a limit counts down. Wrapped SOL is labeled wSOL, and the profit tab counts native and wrapped SOL as one holding. Plain words for bps, MC and Liq, exit PnL and exchange ids; look-alike tokens in search show their address. Landscape phones keep more of the screen. The track's five suggested ideas, mapped in this README.
- **1.3.7** (December 15, 2026): keyboard characters only in figures. Negative numbers use a plain minus sign (-), on the funding desk and everywhere else.
- **1.3.6** (December 15, 2026): two fixes found on the live site. The wallet check's network fees: Solana's public node answers only 10 fee lookups every 10 seconds, so Tolltale now paces them, rests when the node says so, and never keeps a result with fees missing. While some are missing the page says how many swaps the fee line covers and adds the rest by itself. On the home page the "Get the answer" button keeps its width while it asks, so the fields beside it no longer move. Cells with no number say why in words ("not quoted", "not reported by CoinGecko") instead of n/a, and the audit API takes `wait` and returns `feesNote`.
- **1.3.5** (December 14, 2026): the architecture in six diagrams ([ARCHITECTURE.md](ARCHITECTURE.md)), and a shorter path for newcomers. On a phone the token page opens with the answer, the safety scan, the cost, how much can be sold, the trade panel and the stop-loss; the eighteen advanced tools fold to their headings and open in place (the page is 55% shorter). The profile page suggests practicing with test money before creating a real wallet, and the receipt says "Your price vs the market price".
- **1.3.4** (December 13, 2026): phones and newcomers. Every control is 44px on a touch screen and no text is under 12px; nothing pushes a page sideways at 320px (the docs code blocks did). The phone tab bar is Board, Pulse, Wallet, Profile and More, with the theme switch and the docs in More, and the wallet button says Connect. Headings with explained words no longer break into columns. The token page gets an "On this page" row that follows the reader, three actions on a phone instead of six, and safety checks asked as questions ("Can your tokens be frozen? No, good"). Funding, stock token and Pulse pages open in plain words; the home page shows three tools per step on a phone. Arrows, dots and emoji in the web pages are drawn as SVG or written as words.
- **1.3.3** (December 13, 2026): a fresh clone is easy to try. A copy without a working CoinGecko key says which setting to fix instead of showing an empty board, and the person running a copy on their own machine is not held to the per-visitor shares. A 3 minute tour for judges at the top of this README. AUDIT.md findings 44 and 45.
- **1.3.2** (December 13, 2026): the Telegram bot speaks in plain text, with no emoji, arrows or bullets. A status is a word in brackets (`[low]`, `[mid]`, `[high]` for the cost to sell, `[watching]` or `[triggered]` for an alert), a safety check starts with OK, Watch or Risk, the first buyers are tappable letters (H still holds, B bought more, S sold some, X sold all), and the choice a card shows has its button in brackets.
- **1.3.1** (December 13, 2026): errors on mainnet in plain words. A wallet that fails to send (Phantom's "Unexpected error") is checked and the trade can go through Tolltale's relay after one more approval, never twice; every error answer carries a `message` for Blink clients; PHP errors and fatal errors answer JSON; trades keep the last 15% of each Jupiter minute; the bot's swap card opens the trade in Phantom or Solflare where dial.to is blocked; wallet restores refuse addresses, recovery phrases and damaged keys. AUDIT.md findings 34 to 43.
- **1.3.0** (December 10, 2026): the second security round. Per-visitor limits behind Railway's proxy, cache entries that expire, alert and live tape shares of the daily budget, Solana node read limits, 405 and 413 answers. AUDIT.md findings 18 to 33.
- **1.2.0** (December 7, 2026): Meteora DLMM pool deposits. A wallet's DLMM positions are found on Solana (extended positions wider than 70 bins included) and valued from each bin's share, next to its Orca and Raydium positions, on the web, in the bot's Pool deposits tab, in the MCP tool and in out-of-range alerts. `bin/verify.php` recomputes them from raw accounts. Full-range Orca and Raydium positions read as "full range".
- **1.1.0** (December 7, 2026): live on Railway in one Docker container, with the Telegram alerts and the cache warm running inside it. The wallet check gets the bot's five tabs (Holdings, Trade costs, Profit, Pool deposits, Daily risk) with the same numbers as the bot; the risk desk reads a wallet exactly as the bot does. Every transaction path is simulated before the wallet signs, the relay checks every signature, and a wallet with no SOL is told so. Holders of brand new tokens are read from the wallets that traded them. The bot's scan and wallet cards are rewritten in everyday words, and every holder, creator and buyer in a scan opens that wallet. Audit and security review ([AUDIT.md](AUDIT.md)): each visitor gets its own share of CoinGecko, Jupiter, MCP, the transaction relay and live tapes, which a forged header cannot reset; the background jobs keep a reserve of the daily CoinGecko budget and of every Jupiter minute; Telegram alerts are validated and capped; the stop order proxy needs the wallet login; links and the webhook never come from X-Forwarded-Host; a token name cannot run script through a broken logo; frame protection and HSTS; private files refused in any letter case; share cards fetch only from CoinGecko's image hosts; a CSV formula guard; old files are cleaned up.
- **1.0.0** (December 6, 2026): the toll board, token check, token scan, wallet audit, guarded swap, Tolltale wallet, demo account, stop-loss and Trigger V2 orders, take-profit ladder, LP positions, funding, stock tokens, treasury desk, Pulse, Radar, cohort backtest, portfolio risk, the Telegram bot, the API, the MCP server, the CLI and Blinks.

## License

Tolltale is released under the [MIT License](LICENSE). Two parts of it come from others, under their own licenses:

- **Overpass and Overpass Mono** (`assets/fonts/`, and the instanced TrueType files in `app/fonts/` for the share cards), by Delve Withrington and Red Hat: SIL Open Font License 1.1, in `assets/fonts/OFL.txt`.
- **tweetnacl** (`assets/js/vendor/`), used by the browser wallet to sign: public domain, in `assets/js/vendor/LICENSE-tweetnacl.txt`.

## Notes

- Not financial advice. Every number is a measurement with its source and time on the page; none of it is a recommendation to trade.
- Tolltale is a new project, started on 6 December 2026 for this hackathon. Nothing in it predates the hackathon.
- Token names and symbols are written by their creators and shown as text.
- Price and market data provided by CoinGecko. On-chain data provided by GeckoTerminal.
