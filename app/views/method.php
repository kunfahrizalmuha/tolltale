<div class="wrap prose-wrap">
  <article class="prose">
    <h1>How Tolltale measures what a trade costs</h1>
    <p class="lede">Every number on Tolltale is either a live quote you could trade on, or a measurement against the chain's own record. This page lists each formula and each assumption, so you can check us.</p>

    <nav class="toc" aria-label="On this page">
      <a href="#roundtrip">Round trip</a>
      <a href="#exit">Exit capacity</a>
      <a href="#flags">Risk flags</a>
      <a href="#scanm">Token scan</a>
      <a href="#sizer">Position sizer</a>
      <a href="#audit">Fill audit</a>
      <a href="#sandwich">Sandwich detection</a>
      <a href="#exitvalue">Exit value</a>
      <a href="#funding">Funding APR</a>
      <a href="#stocks">Stock tokens</a>
      <a href="#swap">Swap toll</a>
      <a href="#planner">Planner</a>
      <a href="#lp">LP check</a>
      <a href="#backtest">Backtest</a>
      <a href="#copycats">Copycats</a>
      <a href="#treasury">Treasury</a>
      <a href="#live">Live tape</a>
      <a href="#simulate">Simulation</a>
      <a href="#ladder">Limit ladder</a>
      <a href="#recovery">Recovery</a>
      <a href="#gaps">Weekend gaps</a>
      <a href="#riskm">Portfolio risk</a>
      <a href="#exitpnl">Exit PnL</a>
      <a href="#depeg">Depegs</a>
      <a href="#pulse">Pulse</a>
      <a href="#radar">Radar</a>
      <a href="#intel">Token intel</a>
      <a href="#companies">SOL treasuries</a>
      <a href="#cohort">Cohort backtest</a>
      <a href="#lpplan">LP planner</a>
      <a href="#screener">Screener</a>
      <a href="#cexdepth">Exchange depth</a>
      <a href="#slipadv">Slippage advisor</a>
      <a href="#replay">Fill replay</a>
      <a href="#issuers">Issuers and perps</a>
      <a href="#lppos">LP positions</a>
      <a href="#stopm">Stop-loss</a>
      <a href="#jitom">Private sending</a>
      <a href="#botsm">Paper bots</a>
      <a href="#fillpos">Positions from fills</a>
      <a href="#verify">Check it yourself</a>
      <a href="#limits">Limits</a>
      <a href="#sources">Sources</a>
    </nav>

    <section class="m-card" aria-labelledby="roundtrip">
      <h2 id="roundtrip"><?= View::icon('toll') ?>Round trip</h2>
    <p>For a size S, Tolltale asks Jupiter for a quote that buys the token with S USDC, then a second quote that sells exactly the tokens that first quote returns back into USDC.</p>
    <pre>toll = 1 - usdc_back / S
break-even move = S / usdc_back - 1</pre>
    <p>The toll includes every pool fee and the price impact on both legs, on the routes Jupiter would use right now. It does not include the Solana network fee (usually well under a cent) or a priority fee you choose. Quotes are cached for 45 seconds. The "buy vs CoinGecko" column is the price paid per token on the buy leg against the token's CoinGecko on-chain price.</p>
    </section>

    <section class="m-card" aria-labelledby="exit">
      <h2 id="exit"><?= View::icon('exit') ?>Exit capacity</h2>
    <p>The reference price is the midpoint of the smallest round trip, quoted in the same second: <code>(buy price + sell price) / 2</code> for $100. The buy and sell fees cancel in the midpoint, and unlike a cached price it cannot lag a fast market. For each sell quote, the loss is <code>1 - usdc_out / (tokens x reference)</code>. Tolltale finds the largest sale whose loss stays at or under 1%, 3% and 10% by interpolating between quoted sizes on a log scale. For deep tokens it adds sell quotes worth $100,000, $250,000 and $1,000,000. "More than" means even the largest quoted size stayed under the line; "under" means even $100 crossed it.</p>
    </section>

    <section class="m-card" aria-labelledby="flags">
      <h2 id="flags"><?= View::icon('shield') ?>Risk flags</h2>
    <p>Mint authority, freeze authority and Token-2022 extensions (permanent delegate, transfer fee, transfer hook, pausable, default frozen accounts) are read straight from the mint account on Solana. Holder concentration, creator holdings, honeypot status and GT Score come from GeckoTerminal token info. A pool is marked doubtful when it reports over $1M of liquidity but trades less than 1/500 of it per day, or when it prices the token more than 20% away from the market with under $50,000 of liquidity; marked pools are left out of the verified liquidity total.</p>
    </section>

    <section class="m-card" aria-labelledby="scanm">
      <h2 id="scanm"><?= View::icon('shield') ?>Token scan</h2>
    <pre>holder share   = what the wallet's token account holds on Solana now / total supply
top 10 share   = the 10 largest holder shares, pools and exchanges left out
fresh wallet   = first transaction under 1 day (or 7 days) ago, from its signatures
first buyers   = the first 70 wallets to buy in the launch pool, the developer left out
buyer status   = held now / bought: 1% or less sold all, under 95% sold some,
                 up to 105% still holds, above that bought more
bot (sniper)   = first buy in the first three blocks; bundled = first buy in the launch block
highest        = CoinGecko's all-time high for a listed coin; otherwise pool candles since
                 launch (each wick capped at twice the candle body) times the supply</pre>
    <p>CoinGecko's top holder list says which wallets to look at; each balance is then read from the chain, because the list can be a snapshot from hours before. A token minutes old has no holder list yet. The scan then ranks the wallets that traded it (the first buyers, the last 300 trades across its pools and the developer) by what each holds now, and says that a holder that never traded is not counted. With a private RPC URL it reads the 20 largest token accounts instead and counts owners that are program addresses (pools, bonding curves, lockers) with the pools. The first buyers come from CoinGecko's pool trades by time range, read back to the launch pool's first second in windows of 25 seconds, 45 seconds, 4 minutes, 25 minutes, 1.5 hours and 22 hours; a window too busy to read to its start ends the list there. Every holder share, the creator and every buyer opens that wallet. The safety lines come from CoinGecko's token info (mint and freeze authority, the honeypot check, the locked pool share, GT Score) and from the mint account (Token-2022 powers).</p>
    </section>

    <section class="m-card" aria-labelledby="sizer">
      <h2 id="sizer"><?= View::icon('sizer') ?>Position sizer</h2>
    <p>Volatility comes from 720 hourly candles of the token's main pool (CoinGecko on-chain OHLCV, empty hours filled). ATR is Wilder's 14-period average true range on 1 hour, 4 hour and 1 day candles, as a share of the last price. The sizer solves for the size where</p>
    <pre>size x (stop distance + round-trip toll at that size) = account x risk %</pre>
    <p>because the toll is a loss you take for certain when you exit at the stop. The toll at a size is interpolated from the round-trip table. The result is then capped at the 3% exit capacity, and the page says which limit binds.</p>
    </section>

    <section class="m-card" aria-labelledby="audit">
      <h2 id="audit"><?= View::icon('journal') ?>Fill audit</h2>
    <p>Tolltale loads the wallet's trades from CoinGecko's wallet trades endpoint (up to 1,200 legs in the window), groups legs by transaction, and audits the largest transactions 30 at a time. For each leg it loads that pool's trades from 45 seconds before to 3 seconds after the leg (pool trades by time range).</p>
    <p>Prices are expressed as units of the token paid per unit of the token received, so no USD conversion enters the comparison. The benchmark is the midpoint of the most recent same-direction fill and the most recent opposite-direction fill by other wallets in the 60 seconds before the leg, taken only from earlier slots: the trade records do not say where a transaction sits inside its own slot, so trades in the same slot could be before or after the leg and are not used. Buys print above the true mid and sells below it, so their midpoint cancels most of the fee and impact of those reference trades. When only one side exists, the last fill is used and the leg is marked as one-sided.</p>
    <pre>fill = paid / received
cost % = fill / benchmark - 1
cost USD = (paid - received x benchmark) x USD price of the paid token</pre>
    <p>A negative cost means the fill beat the benchmark, which happens with price moves inside the minute; those trades are counted as they are, not dropped. Legs with a cost beyond 50% either way are reported but left out of totals. Network fees and Jito tips come from each transaction on Solana (<code>getTransaction</code>), priced at the SOL price seen in the wallet's own trades.</p>
    </section>

    <section class="m-card" aria-labelledby="sandwich">
      <h2 id="sandwich"><?= View::icon('bot') ?>Sandwich detection</h2>
    <p>Inside one Solana slot, a wallet W trades one way and back the other way at a profit, and another wallet trades in W's first direction at a price at least as bad as W's. The trade records do not carry the order of transactions inside a slot (the number in a GeckoTerminal trade id is the instruction inside its own transaction), so the test does not rely on order: on an AMM the price only climbs past W's entry if W's trade went first, so the prices carry the order. A wallet that trades both ways at a loss is providing liquidity, not attacking. The bot's profit is the matched quantity times the difference between its sell and buy prices, counted once per slot and split across its victims by volume. In an audit the benchmark uses earlier slots only, so the leg's cost already includes any sandwich; the sandwich line shows the victim's share of what the bot took. Labels say "likely" because a profitable round trip and a worse fill in the same slot can occasionally be unrelated.</p>
    </section>

    <section class="m-card" aria-labelledby="exitvalue">
      <h2 id="exitvalue"><?= View::icon('wallet') ?>Exit value</h2>
    <p>Holdings come from CoinGecko's wallet balances endpoint (Solana, positions above $1). The 15 largest non-stablecoin holdings get a Jupiter quote that sells the full balance into USDC. Paper value minus exit value is what the wallet would lose to fees and price impact by selling everything at once. A holding with no route counts as zero exit value.</p>
    </section>

    <section class="m-card" aria-labelledby="funding">
      <h2 id="funding"><?= View::icon('funding') ?>Funding APR</h2>
    <p>CoinGecko reports each perpetual's funding rate as a percent per funding interval. Tolltale annualizes it:</p>
    <pre>APR = rate / 100 x (24 / interval hours) x 365</pre>
    <p>Hyperliquid, dYdX, Drift, Lighter, Paradex, Aevo, Bluefin and Extended settle every hour. Centralized venues settle every 8 hours on their main contracts, but some small coins settle every 4 or 1 hours, which would scale the APR up; those venues are labeled "8h standard". Venues with no known interval are labeled "8h assumed": they are never chosen as the best venue, and they are left out of the headline OI-weighted and median APR and out of divergence alerts, because a wrong interval scales their APR by up to 8x. Basis is the perp's price against the same venue's index at the same moment, computed only for perps priced at $10 or more: CoinGecko rounds derivative prices to two decimals, so a $0.0235 perp arrives as $0.02 and its basis would be a rounding error, not a market. The OI-weighted APR weights each venue with a known interval by its open interest. Contracts priced more than 20% from spot (usually 1000x contracts) are excluded.</p>
    <p>The carry calculator assumes the rate stays where it is, which it will not: funding changes every interval. Costs are the Solana spot round trip at that notional (live Jupiter quotes) plus the perp taker fee on entry and exit. The liquidation estimate for the short leg is <code>1 / leverage - 0.5%</code> maintenance margin.</p>
    </section>

    <section class="m-card" aria-labelledby="stocks">
      <h2 id="stocks"><?= View::icon('stocks') ?>Stock tokens</h2>
    <p>Stock and ETF tokens and their Solana mints come from CoinGecko's RWA endpoints. Many issuers use the Token-2022 scaled UI amount extension to pay dividends: the mint's multiplier grows, and each raw token then stands for <code>multiplier</code> shares. Tolltale reads the current multiplier from the mint, including scheduled changes that have taken effect.</p>
    <pre>fair value = listed share price x multiplier
fill price = (buy price + sell price) / 2 for a $1,000 Jupiter round trip
premium = fill price / fair value - 1</pre>
    <p>The fill price replaces the last trade price because the last trade can be hours old on a quiet pool. Where Jupiter cannot quote, the last GeckoTerminal price is shown and marked. Listed prices are delayed and come from Yahoo Finance; outside market hours the reference is the last regular close, and the "vs after hours" column compares with the last extended-hours print. Private companies have no listed price and show none.</p>
    </section>

    <section class="m-card" aria-labelledby="swap">
      <h2 id="swap"><?= View::icon('swap') ?>Swap toll</h2>
    <p>A swap quote is followed by a second quote that sells the output straight back. If each leg costs c, the round trip returns (1 - c) squared, so the toll of the one swap you are about to sign is</p>
    <pre>c = 1 - sqrt(back / paid)</pre>
    <p>measured against the live midpoint of two quotes taken in the same second. The gap to CoinGecko's cached price is shown separately: in a moving market it can reach a percent and is not a cost. Dollar stablecoins are valued at $1. The worst case is the gap between the fair amount at the midpoint and the minimum your slippage limit accepts.</p>
    </section>

    <section class="m-card" aria-labelledby="planner">
      <h2 id="planner"><?= View::icon('unwind') ?>Entry and exit planner</h2>
    <p>Tranche size is the largest trade whose cost stays under your limit on the live curve (sell curve for exits, buy curve for entries, both against the $100 midpoint). The cost of doing it all at once comes from the curve, or from one extra live quote for sizes past it. Pace: your share of half the 24 hour volume per day. Splitting saves money only if other traders refill the pool between tranches; the page says so next to every plan.</p>
    </section>

    <section class="m-card" aria-labelledby="lp">
      <h2 id="lp"><?= View::icon('pool') ?>LP check</h2>
    <pre>fee yield = 24h volume x fee tier x 365 / liquidity
fees covered move: 1 - sech(k / 2) = 30 days of fees, move = e^k - 1 up or 1 - e^-k down</pre>
    <p>The fee tier comes from the pool data or the pool name (Raydium AMM pools use the standard 0.25%); where neither publishes it, no yield is shown. The figure is what the average liquidity provider earns before the protocol's cut, for a full-range position.</p>
    </section>

    <section class="m-card" aria-labelledby="backtest">
      <h2 id="backtest"><?= View::icon('pulse') ?>Backtest</h2>
    <p>Four strategies on 30 days of 4 hour candles from the main pool: a 6 and 30 bar moving average cross, a 20 bar breakout with a 10 bar low exit, RSI 14 mean reversion and buy and hold. Signals use a candle's close and fill at the next candle's open. Every completed trade pays the live round trip at your size. Thirty days of a token that still trades is a description of the recent past, not a forecast.</p>
    </section>

    <section class="m-card" aria-labelledby="copycats">
      <h2 id="copycats"><?= View::icon('shield') ?>Copycat tickers</h2>
    <p>Every token check searches its own ticker ("$WIF" counts as "WIF"). If another token with the same ticker trades more than five times the volume (and over $10,000 a day), the page flags this one as maybe not the real token and shows the other mint.</p>
    </section>

    <section class="m-card" aria-labelledby="treasury">
      <h2 id="treasury"><?= View::icon('pool') ?>Treasury desk</h2>
    <p>Stablecoins: the share lost selling $10,000, $100,000 and $1,000,000 into USDC in one Jupiter quote. Liquid staking tokens: the reference is what a 10 token sale returns per token; each cell is the share lost selling 100, 1,000 or 10,000 tokens into SOL against it. Priority fees are the fees paid to write the busiest swap accounts over the last 150 slots, priced for a 300,000 compute unit swap.</p>
    </section>

    <section class="m-card" aria-labelledby="live">
      <h2 id="live"><?= View::icon('pulse') ?>Live tape</h2>
    <p>The server opens a WebSocket to CoinGecko (<code>wss://stream.coingecko.com/v1</code>), subscribes to the OnchainTrade channel for the token's main pool and relays each trade to the page as a server-sent event: time, side, USD size, price and wallet. The API key never leaves the server. Each message costs 0.1 CoinGecko credit and is counted against the daily budget; a session ends after 180 seconds or 900 trades, or 30 seconds after the page stops pinging, and at most six run at once (the plan allows ten sockets). Where a host holds a stream back (a Cloudflare quick tunnel does), the page switches after six seconds to polling: a background collector keeps one WebSocket per pool for everyone watching it and writes the trades to a file the page reads every two seconds; it stops 30 seconds after the last poll.</p>
    </section>

    <section class="m-card" aria-labelledby="simulate">
      <h2 id="simulate"><?= View::icon('shield') ?>Simulate before you sign</h2>
    <p><code>simulateTransaction</code> with <code>sigVerify: false</code> and <code>replaceRecentBlockhash: true</code> runs the exact unsigned transaction against the current state of mainnet. The result reports whether it lands, the compute units, and whether the Jupiter program completed. Failures are translated from the program logs: a System Program error is missing SOL, a Token Program error 1 is a missing token balance, Jupiter error 6001 is the slippage limit, 6024 and 6025 are missing funds or a missing token account. A simulation reflects state at that moment; the chain can still change before the signed transaction lands.</p>
        <p>The same check runs before the wallet signs a take-profit rung, a recurring order or the deposit of an on-chain stop order. A wallet with no SOL at all is told so in those words (Solana reports it as <code>InvalidAccountForFee</code>). When a signed transaction comes back to the relay, the server first checks every required signature against its signer's key: an unsigned or wrongly signed transaction is refused there, because some nodes accept one and answer with a signature that never lands. Sending the same signed transaction twice is refused as already processed, so it cannot pay twice.</p>
    </section>

    <section class="m-card" aria-labelledby="ladder">
      <h2 id="ladder"><?= View::icon('exit') ?>Take-profit ladder</h2>
    <pre>rung price  = live midpoint x (1 + first% + (last% - first%) x i / (n - 1))
rung size   = tokens / n
fits        = rung size x midpoint <= largest sale under 1% loss</pre>
    <p>Each rung is a Jupiter Trigger API limit order: sell the rung's tokens for at least size x price in USDC. Jupiter's keepers fill it when the market reaches the price; a rung larger than the 1% exit cannot fill close to its price in one go, so it is flagged. Orders under $5 are refused, as Jupiter requires.</p>
    </section>

    <section class="m-card" aria-labelledby="recovery">
      <h2 id="recovery"><?= View::icon('pulse') ?>Impact recovery</h2>
    <pre>move      = close of the trade's minute / close of the minute before - 1
recovered = first later minute whose close is within half the move of the starting price
spacing   = 2 x median minutes to recover half</pre>
    <p>Up to five of the largest trades above $10,000 in 24 hours, at least 10 minutes apart, each read from 1 minute candles of the pool it traded in. Moves under 0.1% count as no dent. A trade not back halfway inside the window counts at the window's length, so the median is a floor in slow pools. The minute's close includes other trades in that minute.</p>
    </section>

    <section class="m-card" aria-labelledby="gaps">
      <h2 id="gaps"><?= View::icon('stocks') ?>Weekend gaps</h2>
    <pre>token move  = tokenized price 30 min before Monday's open / tokenized price at Friday's close - 1
listed gap  = Monday open / Friday close - 1
hit rate    = weekends where both point the same way, counting listed gaps of 0.25% or more</pre>
    <p>The tokenized price is CoinGecko's hourly RWA chart for the stock (across its issuers), taken at the last hourly point before each time and no more than 3 hours old. Opens and closes are Yahoo Finance daily bars; a "weekend" is any gap of 2.5 days or more between sessions, so holidays count. The token's own Friday price is the baseline, so a token that always trades at a small discount does not look like a gap.</p>
    </section>

    <section class="m-card" aria-labelledby="riskm">
      <h2 id="riskm"><?= View::icon('sizer') ?>Portfolio risk</h2>
    <pre>returns   = daily log returns of each token's main pool, on the days all positions share (up to 90)
VaR       = z x sqrt(w' C w) x value, z = 1.645 (95%) or 2.326 (99%)
historical = the portfolio's own daily dollar results over the same days, 5th and 1st percentile
exit cost  = 1 - (full sale out per token) / ($100 sale out per token), Jupiter, into USDC
LVaR      = VaR 99% + sum of exit costs
risk share = w_i (C w)_i / (w' C w)</pre>
    <p>The main pool is the busiest credible pool at least 7 days old, so every asset, crypto, stock token or gold, is measured on its own Solana market. The normal model understates fat tails; the worst day in the window is shown next to it for that reason.</p>
    </section>

    <section class="m-card" aria-labelledby="exitpnl">
      <h2 id="exitpnl"><?= View::icon('wallet') ?>Exit PnL</h2>
    <pre>cost       = balance held now x CoinGecko average buy price
paper PnL  = value at market - cost
exit toll  = value at market - live Jupiter quote for the whole balance
exit PnL   = paper PnL - exit toll</pre>
    <p>CoinGecko's own unrealized PnL assumes the wallet still holds everything it bought minus what it sold, which breaks for wallets that move tokens out, so Tolltale applies the average buy price to the balance actually held. Totals cover the holdings that have both a cost and an exit quote, and say how many.</p>
    </section>

    <section class="m-card" aria-labelledby="depeg">
      <h2 id="depeg"><?= View::icon('shield') ?>Stablecoin depegs</h2>
    <p>Hourly prices over 90 days from the CoinGecko coin chart for USDC, USDT, PYUSD, USDS, USD1, USDG, USDe and FDUSD: the lowest print and its time, and the hours below $0.995 and $0.99. The exit cost is the treasury desk's live quote for selling $1,000,000 into USDC on Solana.</p>
    </section>

    <section class="m-card" aria-labelledby="pulse">
      <h2 id="pulse"><?= View::icon('pulse') ?>Pulse</h2>
    <pre>new pairs   = CoinGecko new pools on Solana, newest first
stretch     = megafilter: bonding-curve launchpads, created in the last 72h, liquidity >= $500, 20+ trades in 1h
              joined to tokens/multi launchpad_details, not completed, sorted by graduation_percentage
migrated    = megafilter: PumpSwap, Meteora, Raydium pools from the last 12h whose token launchpad record is completed
exit depth  = min(1, liquidity / 2 / market cap)</pre>
    <p>Liquidity counts both sides of a pool; a seller can only drain the SOL or USDC side, so half the liquidity is what the pool can pay out. Market cap falls back to FDV when CoinGecko has no verified market cap. The quick toll buys $100 and $500 on Jupiter and sells the tokens straight back; a curve Jupiter does not index shows no route rather than a guess.</p>
    </section>

    <section class="m-card" aria-labelledby="radar">
      <h2 id="radar"><?= View::icon('search') ?>Radar</h2>
    <pre>toll share = max(0, round trip at $1,000) / |price move|
fill gap   = Jupiter buy price for $1,000 / CoinGecko price - 1
turnover   = 24h volume / liquidity</pre>
    <p>Movers are the top 30 gainers and losers across every coin CoinGecko ranks, kept when the coin has a Solana mint (from the coin list with platforms, refreshed hourly). New listings are the 200 newest CoinGecko listings with a Solana mint. Attention joins CoinGecko trending searches, GeckoTerminal trending Solana pools over 5 minutes and 1 hour, and the most searched pools.</p>
    </section>

    <section class="m-card" aria-labelledby="intel">
      <h2 id="intel"><?= View::icon('wallet') ?>Holders, tape, supply and news</h2>
    <pre>holder change = holders today / holders 30 days ago - 1   (CoinGecko holders chart)
tape          = three cuts of the newest 300 trades in 24h: all, above $1,000, above $10,000
overhang      = (outstanding supply - circulating supply) x price
vs exit       = overhang / largest sale under 10% loss on Jupiter
reaction      = open of the 4h candle 24h after posting / open of the candle it was posted in - 1</pre>
    <p>Each tape cut reports the window it covers, because 300 small trades can span minutes while whale trades span the day. Anomalous trades are left out. Not issued supply (total minus outstanding) is shown separately: it cannot be sold until it is minted or unlocked.</p>
    </section>

    <section class="m-card" aria-labelledby="companies">
      <h2 id="companies"><?= View::icon('exit') ?>Companies holding SOL</h2>
    <pre>days at 10% = holdings x SOL price / (10% x 24h SOL volume on Solana DEXs)
sales       = holdings value / largest sale under 1% loss   (an upper bound when that sale is "more than")</pre>
    <p>Holdings from CoinGecko public treasury data. This measures the on-chain exit only; companies can also sell on exchanges or over the counter.</p>
    </section>

    <section class="m-card" aria-labelledby="cohort">
      <h2 id="cohort"><?= View::icon('pulse') ?>Cohort backtest</h2>
    <pre>cohort = every pool the DEX created between N days + 12 hours and N days ago (CoinGecko megafilter, dead pools kept)
entry  = open of the first hourly candle with trades at or after launch + H hours, if volume before entry >= V
exit   = open of the hourly candle at entry + D hours; no trades in the 6 hours before it = dead = -100%
net    = (1 + gross) x (1 - fee - slippage)^2 - 1</pre>
    <p>Survival at 1, 3 and 7 days counts every pool launched in the window, not only the ones the rule bought, and only pools old enough to be measured. Up to 40 pools are read per window. Fees and slippage are your assumptions, applied on both sides; real slippage on a fresh launch is often far larger.</p>
    </section>

    <section class="m-card" aria-labelledby="lpplan">
      <h2 id="lpplan"><?= View::icon('pool') ?>LP pair planner</h2>
    <pre>share   = position / (pool liquidity + position)
fees    = sum over 30 days of (daily volume x fee tier x (1 - protocol cut)) x share
IL      = 1 - 2 sqrt(r) / (1 + r), r = end price / start price of the pair
net     = fees - IL x position;  fee yield = fees / position x 365 / days</pre>
    <p>Fee tiers come from the Orca API (with its protocol fee), the Raydium API, the pool data or the pool name; a pool with none gets no estimate. For a SOL pair the price is the token's USD price divided by SOL's USD price from the SOL/USDC pool on the same day. Full range only: a concentrated position earns more and loses more. Your share uses today's liquidity.</p>
    </section>

    <section class="m-card" aria-labelledby="screener">
      <h2 id="screener"><?= View::icon('shield') ?>Screener</h2>
    <p>Avoid: Jupiter cannot sell the token back, or a mint power you ruled out (mint authority, freeze authority, Token-2022 permanent delegate) is on. Watch: the $1,000 or $10,000 round trip is above your limit, or liquidity is below it. Pass: every rule clears. The rules run in your browser on the facts from <code>/api/screener</code>; each run is stored with its rules and compared with the previous one.</p>
    </section>

    <section class="m-card" aria-labelledby="cexdepth">
      <h2 id="cexdepth"><?= View::icon('swap') ?>Solana pools against exchanges</h2>
    <p>Exchange side: <code>cost_to_move_up_usd</code> and <code>cost_to_move_down_usd</code> from CoinGecko tickers with depth, the order book volume within 2% of the price, leaving out tickers CoinGecko flags as stale or anomalous (and any venue with a published trust score below green), with the time CoinGecko last read the books shown on the page. Solana side: the largest buy and sell whose average price stays within 2% of the live midpoint, interpolated on the same Jupiter quotes as the round trip. The two are close cousins rather than twins: a book's 2% depth moves the last price 2%, a Jupiter quote within 2% is an average fill.</p>
    </section>

    <section class="m-card" aria-labelledby="slipadv">
      <h2 id="slipadv"><?= View::icon('zap') ?>Slippage advisor</h2>
    <pre>sigma    = standard deviation of 1 minute log returns, last 180 minutes of the main pool
move30s  = 2.58 x sigma x sqrt(0.5)          (a 99% move over 30 seconds)
suggest  = move30s + round trip at your size / 2, rounded up to 0.1%, between 0.1% and 5%</pre>
    <p>Thirty seconds is about how long a signed swap can wait before it lands or expires. A limit below this fails often; a limit far above it is room a sandwich bot can take.</p>
    </section>

    <section class="m-card" aria-labelledby="replay">
      <h2 id="replay"><?= View::icon('journal') ?>Fill replay and wallet unwind</h2>
    <p>The replay draws the pool's 15 second candles (CoinGecko OHLCV by the second) from about two minutes before to two minutes after a fill, priced in USD for the traded token, and marks your fill's USD price at its time. The wallet unwind plan runs the entry and exit planner at each holding's full value with a 1% loss limit per tranche.</p>
    </section>

    <section class="m-card" aria-labelledby="issuers">
      <h2 id="issuers"><?= View::icon('stocks') ?>Issuers and perps</h2>
    <pre>gap          = (1 + richest premium) / (1 + cheapest premium) - 1
switch gain  = gap - richest round trip / 2 - cheapest round trip / 2
token vs perp = (fill price / multiplier) / OI weighted perp price - 1</pre>
    <p>Premiums are each token's fill price against its own fair value (listed price times its multiplier), so issuers with different multipliers compare fairly. Perps on stocks and gold come from CoinGecko derivatives data; only tokens priced per share or per troy ounce are set against them.</p>
    </section>

    <section class="m-card" aria-labelledby="lppos">
      <h2 id="lppos"><?= View::icon('pool') ?>LP positions</h2>
    <pre>Orca Whirlpools and Raydium CLMM
position account = program address ["position", NFT mint]
sa = 1.0001^(lower tick / 2), sb = 1.0001^(upper tick / 2), sp = pool sqrt price / 2^64
below the range:  A = L (sb - sa) / (sa sb), B = 0
inside:           A = L (sb - sp) / (sp sb), B = L (sp - sa)
above:            A = 0, B = L (sb - sa)
fees per day      = 24h volume x fee tier x (1 - protocol and fund cut) x L / active pool liquidity (0 out of range)
against holding   = value now - (tokens sent into the vaults when opened, at prices now)

Meteora DLMM
position          = a PositionV2 account of the DLMM program whose owner field is the wallet
bin price         = (1 + bin step / 10,000) ^ bin id, in token units
tokens            = sum over the position's bins of (its liquidity share / the bin's liquidity supply) x the bin's X and Y
in range          = lowest bin id &lt;= active bin id &lt;= highest bin id
fees per day      = 24h volume x base fee x (1 - protocol share) x its share of the active bin's liquidity (0 out of range)
base fee          = base factor x bin step x 10 x 10 ^ power factor / 10^9</pre>
    <p>Amounts are divided by each mint's decimals and priced with CoinGecko on-chain prices; the 24 hour volume and symbols come from CoinGecko pool data. In range means the pool's current tick is at or above the lower tick and below the upper one. The comparison with holding is only made when the position has a single transaction (its opening): later deposits, withdrawals or fee claims would change what was put in. Fee amounts stored on the position only update when it is touched, so they are not shown as unclaimed fees. A Meteora bin array holds 70 bins at the program address ["bin_array", pool, index]; a position wider than 70 bins keeps its extra shares in an extension of its account. The Meteora fee estimate uses the base fee only: the variable fee that volatility adds is not counted, so it is a floor.</p>
    </section>

    <section class="m-card" aria-labelledby="stopm">
      <h2 id="stopm"><?= View::icon('shield') ?>Stop-loss check</h2>
    <pre>stop price     = live midpoint x (1 - stop)
sells for      = tokens x stop price x (1 - exit loss at that dollar size)
worst fill     = tokens x stop price x (1 - slippage limit)
days hit       = days in the last 30 whose low fell at least stop below the previous day close (4 hour pool candles)
inside noise   = stop below the daily ATR</pre>
    <p>The exit loss comes from today's live exit curve, so a stop on a thin token shows what selling there would really return. On-chain orders go through Jupiter Trigger V2: the wallet signs Jupiter's login message and a deposit into a vault for the wallet; the order sells when the trigger price is reached, or the tokens return on cancel. The deposit is simulated on Solana before the wallet is asked to sign it.</p>
    </section>

    <section class="m-card" aria-labelledby="jitom">
      <h2 id="jitom"><?= View::icon('zap') ?>Private sending through Jito</h2>
    <p>The tip is the larger of the 75th percentile of landed Jito tips and their 50th percentile average (Jito's tip floor), between 1,000 and 200,000 lamports, and Jupiter builds the swap with it instead of a priority fee. The wallet signs without sending; Tolltale simulates the signed transaction with signature checks, so a refusal comes back in plain words, then sends it to Jito's block engine with <code>bundleOnly=true</code>. A bundle lands whole or not at all, so a swap that would fail costs nothing. If the bundle does not land within 80 seconds, the journal marks it dropped.</p>
    </section>

    <section class="m-card" aria-labelledby="botsm">
      <h2 id="botsm"><?= View::icon('pulse') ?>Paper bots</h2>
    <p>A bot runs one backtest strategy forward on the demo account with the same signal function as the backtest. On each check it reads the token's 4 hour pool candles and uses only closed ones; when the last closed candle is new and the signal differs from the bot's position, it buys its trade size in USDC or sells everything it holds at a live Jupiter quote, toll included. On its first check it joins the strategy where it stands. Checks run every minute while a Tolltale tab is open, one tab at a time; a signal that closed with every tab shut fills at the next visit and is counted as late. The result marks a held position at CoinGecko's price.</p>
    </section>

    <section class="m-card" aria-labelledby="fillpos">
      <h2 id="fillpos"><?= View::icon('journal') ?>Positions from fills</h2>
    <pre>buy:   held += tokens received, cost += dollars paid
sell:  q = min(tokens sold, held); realized += proceeds x q / tokens sold - average cost x q; cost and held fall by q
open:  if sold now = live Jupiter quote for all held tokens; unrealized = that - cost</pre>
    <p>Only confirmed fills count; real and demo fills are kept apart. Tolls paid add each fill's toll times its dollar size.</p>
    </section>

    <section class="m-card" aria-labelledby="verify">
      <h2 id="verify"><?= View::icon('method') ?>Check it yourself</h2>
    <p><code>php bin/verify.php</code> loads no Tolltale code. It fetches CoinGecko, Jupiter, Solana RPC and Yahoo Finance itself and recomputes the numbers above: prices, round trips, exit sizes, mint powers, stock fair values and premiums, funding, Pulse depth, mover tolls, holder and supply data, cohort and LP formulas, VaR, weekend gaps, depegs, LP position amounts from raw accounts, the stop check, the Jito tip and more. Each line says PASS, WARN (moved past the tolerance since it was cached) or FAIL.</p>
    </section>

    <section class="m-card" aria-labelledby="limits">
      <h2 id="limits"><?= View::icon('info') ?>Limits</h2>
    <ul>
      <li>Quotes move. A round trip measured now can differ a minute later.</li>
      <li>Jupiter counts quotes, swap builds and orders against one allowance per server (60 calls a minute without a key, 100 with this server's free key). When it runs out, a page waits for the next minute or says Jupiter is busy; the public Solana node is retried the same way.</li>
      <li>A token minutes old is not in CoinGecko's holder list yet. Until it is, the scan's holders are the wallets that traded it, so a holder that never traded is not counted.</li>
      <li>On-chain stop orders need a Jupiter API key on the server, and Telegram alerts a Telegram bot token; without them the stop check and in-browser alerts still work.</li>
      <li>The fill benchmark needs other trades in the same pool in the minute before. Quiet pools can leave a leg unmeasured; the page shows how many.</li>
      <li>Wallets with more than 1,200 trade legs in the window are cut at the newest 1,200.</li>
      <li>CoinGecko data is cached between 30 seconds and 30 minutes depending on how fast it changes. Each page says when its data was taken.</li>
      <li>Tolltale has a daily CoinGecko call budget. Past it, cached pages still load and new lookups wait until 00:00 UTC.</li>
    </ul>
    </section>

    <section class="m-card" aria-labelledby="sources">
      <h2 id="sources"><?= View::icon('method') ?>Sources</h2>
    <ul>
      <li>Price and market data provided by <a href="https://www.coingecko.com/en/api" target="_blank" rel="noopener">CoinGecko</a>: on-chain tokens, pools, OHLCV, pool trades, wallet trades, balances and PnL, derivatives tickers, coin markets, RWA data.</li>
      <li>On-chain data provided by <a href="https://www.geckoterminal.com" target="_blank" rel="noopener">GeckoTerminal</a>.</li>
      <li>Quotes and swap transactions: <a href="https://dev.jup.ag" target="_blank" rel="noopener">Jupiter</a>.</li>
      <li>Mints, transactions and confirmations: Solana JSON-RPC.</li>
      <li>Listed share prices: Yahoo Finance, delayed.</li>
    </ul>
    </section>

  </article>
</div>
