# Tolltale architecture

How Tolltale is built, in six diagrams. GitHub draws each one: drag to move around a diagram, and use the zoom
buttons in its corner to look closer. Every box names the real file or service, so each part can be found in the code.

1. [The whole system](#1-the-whole-system)
2. [Inside the container](#2-inside-the-container)
3. [A swap, from quote to confirmation](#3-a-swap-from-quote-to-confirmation)
4. [How every number is protected](#4-how-every-number-is-protected)
5. [The Telegram bot and the alerts](#5-the-telegram-bot-and-the-alerts)
6. [What lives on the data volume](#6-what-lives-on-the-data-volume)

## 1. The whole system

One Docker container on Railway serves every page, the API, the MCP server, the Blinks and the Telegram bot. It
holds no Solana key: wallets sign in the visitor's browser or wallet app.

```mermaid
flowchart TB
  subgraph People["Who uses it"]
    direction LR
    Web["Browser<br/>pages and the swap panel"]
    TG["Telegram<br/>@tolltalebot"]
    Agent["AI agents<br/>MCP clients"]
    Dev["Developers<br/>JSON API and CLI"]
    Blink["Blink clients<br/>wallets, dial.to, X"]
  end

  Wallet["Wallet<br/>Phantom, Solflare, Backpack<br/>or the Tolltale wallet in the page"]

  subgraph Railway["Railway: one Docker container"]
    direction LR
    App["Apache + PHP 7.4<br/>index.php, app/Router.php"]
    Jobs["Background jobs<br/>docker/start.sh"]
    Vol[("Volume<br/>/var/www/html/data")]
  end

  subgraph Sources["Data and execution"]
    direction LR
    CG["CoinGecko Pro API<br/>44 endpoints + WebSocket"]
    JUP["Jupiter<br/>quotes, swaps, orders"]
    RPC["Solana RPC<br/>accounts, simulate, send"]
    JITO["Jito block engine<br/>private sends"]
    YH["Yahoo Finance, gold-api<br/>share and gold prices"]
    TGAPI["Telegram Bot API"]
  end

  Web -->|"pages, /api/*"| App
  TG -->|"webhook /api/tg/hook"| App
  Agent -->|"POST /mcp"| App
  Dev -->|"/api/*, /openapi.json"| App
  Blink -->|"/api/actions/toll/{mint}"| App
  Web <-->|"the wallet signs, the key stays there"| Wallet
  App <--> Vol
  Jobs <--> Vol
  App -->|"every outside call is counted and cached"| Sources
  Jobs -->|"warm every 10 min, alerts every 2 min"| Sources
```

## 2. Inside the container

Every request goes through one front controller. The modules in `app/` never call an outside service directly
from a page: they go through the clients that count, cache and limit each call.

```mermaid
flowchart TB
  Req["Request"] --> Index["index.php<br/>methods, body size, error handling"]
  Index --> Router["app/Router.php"]

  Router --> Pages["Pages<br/>app/views/*.php"]
  Router --> API["JSON API<br/>/api/*"]
  Router --> MCP["MCP server<br/>app/Mcp.php"]
  Router --> Actions["Blinks<br/>app/Actions.php"]
  Router --> Hook["Telegram webhook<br/>app/TgBot.php"]

  subgraph Desks["What the pages and tools compute"]
    Token["Token: round trips, exits, scan<br/>Token.php, Scan.php, Answer.php"]
    Wallet["Wallet: holdings, fill audit, profit<br/>Wallet.php, LpPos.php, Edge.php"]
    Markets["Markets: funding, stocks, treasury,<br/>Pulse, Radar, cohort"]
    Trade["Trading: quote, build, relay, orders<br/>Swap.php, Orders.php, Stops.php"]
  end

  API --> Desks
  MCP --> Desks
  Actions --> Trade
  Pages --> Desks
  Hook --> Desks

  subgraph Clients["Outside calls, each counted and cached"]
    CGc["CG.php<br/>CoinGecko"]
    Jupc["Jup.php<br/>Jupiter"]
    Rpcc["Rpc.php<br/>Solana RPC"]
    Httpc["Http.php<br/>Yahoo, Jito, Telegram"]
  end

  Desks --> Clients

  subgraph Guards["Guards"]
    Limit["Limit.php<br/>per visitor shares"]
    Budget["Budget.php<br/>daily CoinGecko budget"]
    Cache["Cache.php<br/>fresh, stale fallback, expiry"]
  end

  Clients --> Guards

  subgraph Jobs["docker/start.sh"]
    Warm["bin/warm.php<br/>every 10 minutes"]
    Alerts["bin/alerts.php<br/>every 2 minutes"]
  end

  Warm --> Desks
  Alerts --> Hook
```

## 3. A swap, from quote to confirmation

Nothing is signed that would fail: the transaction is simulated on mainnet before the wallet sees it, and the
server only relays what a wallet already signed.

```mermaid
sequenceDiagram
  autonumber
  actor U as Trader
  participant B as Browser (token page)
  participant T as Tolltale (Railway)
  participant J as Jupiter
  participant S as Solana RPC
  participant W as Wallet

  U->>B: Pick an amount, tap Get a live quote
  B->>T: GET /api/swap/quote
  T->>J: Quote, and the quote to sell straight back
  J-->>T: Routes and amounts
  T-->>B: You pay, you receive, the toll, the worst case
  U->>B: Tap Sign
  B->>T: POST /api/swap/build
  T->>J: Build the swap for this wallet
  J-->>T: Unsigned transaction
  B->>T: POST /api/swap/simulate
  T->>S: simulateTransaction on mainnet
  S-->>T: It lands, or the reason it would fail
  T-->>B: Shown in plain words before signing
  B->>W: Approve this transaction
  W-->>B: Signed (the key never leaves the wallet)
  alt The wallet sends it
    W->>S: sendTransaction
  else The wallet fails to send, or the Tolltale wallet
    B->>T: POST /api/tx/send
    T->>T: Check every signature
    T->>S: sendTransaction (or Jito for a private send)
  end
  loop Every 2 seconds, up to 2 minutes
    B->>T: GET /api/tx/{signature}
    T->>S: Status and balance changes
  end
  T-->>B: Filled: what arrived, the toll paid, saved to the journal
```

## 4. How every number is protected

A number on the site comes from a live source, a fresh copy in the cache, or a clearly dated older copy; never a
guess. Shared allowances are split so one visitor, the alerts or the live tapes cannot use up what everyone needs.

```mermaid
flowchart TB
  Ask["A page, the API or the bot needs a number"] --> Fresh{"A fresh copy<br/>in the cache?"}
  Fresh -->|yes| Answer["Answer"]
  Fresh -->|no| Share{"This visitor still has<br/>a share left?<br/>Limit.php"}
  Share -->|no| Busy["429 with how long to wait<br/>(cached pages still load)"]
  Share -->|yes| Allow{"Room in the shared allowance?<br/>CoinGecko daily budget<br/>Jupiter calls this minute"}
  Allow -->|no| Stale{"An older copy<br/>still of use?"}
  Allow -->|yes| Call["Call CoinGecko, Jupiter or Solana"]
  Call -->|answer| Save["Save with an expiry<br/>Cache.php"] --> Answer
  Call -->|failure| Stale
  Stale -->|yes| Dated["Answer with the older copy<br/>and its age"]
  Stale -->|no| Plain["Say which source failed<br/>and what to do next"]

  subgraph Shares["How the allowances are split"]
    Visitors["Each visitor: 300 CoinGecko lookups and<br/>300 Jupiter quotes per 10 minutes,<br/>600 Solana reads, 40 sends"]
    Trades["Trades keep the last 15% of<br/>every Jupiter minute"]
    Background["Warm job and alerts: at most 70%<br/>of a Jupiter minute; alerts and live tapes<br/>have their own daily CoinGecko share"]
  end
```

## 5. The Telegram bot and the alerts

The bot answers through a webhook on the same container; the alerts run every 2 minutes even with every browser
tab closed.

```mermaid
sequenceDiagram
  autonumber
  actor P as Person in Telegram
  participant TG as Telegram
  participant H as /api/tg/hook (TgBot.php)
  participant A as bin/alerts.php (Tg::run)
  participant D as Data volume
  participant X as CoinGecko and Jupiter

  P->>TG: /scan JUP, or tap a button
  TG->>H: Update, with the secret token header
  H->>H: Check the secret
  H->>X: Scan, round trip, exits (cached when fresh)
  H->>TG: One card, edited in place on every tap
  TG-->>P: The card
  Note over P,D: Linking a browser stores its alert rules on the volume
  loop Every 2 minutes
    A->>D: Read every linked browser's alerts (under a lock)
    A->>X: Price up to 90 tokens in batches of 30
    A->>A: Which alerts just triggered?
    A->>TG: One message per triggered alert, with a Mute button
    A->>D: Write back only the hit flags
  end
```

## 6. What lives on the data volume

No database: every file on the volume can be rebuilt from the sources, except the alert rules people saved and
their Telegram links. The warm job cleans up expired files every 10 minutes.

```mermaid
flowchart LR
  Vol[("data/")] --> Cache["cache/<br/>answers from CoinGecko, Jupiter<br/>and Solana; file time = expiry"]
  Vol --> Usage["usage-YYYY-MM-DD.json<br/>CoinGecko calls today,<br/>by endpoint and by share"]
  Vol --> Limits["limits/<br/>one counter per visitor<br/>and allowance"]
  Vol --> Window["jupiter-window.json<br/>Jupiter calls this minute"]
  Vol --> Tg["tg/<br/>Telegram links, alert rules,<br/>demo accounts"]
  Vol --> Live["live/<br/>live trade tapes, one<br/>collector per pool"]
  Vol --> Og["og/<br/>share card images"]
  Vol --> Log["app.log<br/>errors, job runs, kept under 5 MB"]

  Clean["bin/warm.php cleanup<br/>every 10 minutes"] -.->|"deletes expired entries,<br/>old cards, spent counters"| Cache & Og & Limits & Live
```

See also: [README.md](README.md) for what Tolltale does and how to run it, [AUDIT.md](AUDIT.md) for every claim
with its evidence, and [docs](https://tolltale-production.up.railway.app/docs) for the API and the MCP server.
