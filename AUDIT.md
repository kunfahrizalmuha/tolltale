# Tolltale audit

**Version 1.2.0 · audited again on December 9, 2026 · live site https://tolltale-production.up.railway.app**

This page lists every claim that matters, the evidence for it, and the command that lets anyone check it again. The scripts are in [`tests/`](tests/) and in `bin/verify.php`, and run against the live site or a local copy. Nothing here asks you to take our word for it.

## Verdict

| Area | Result |
| --- | --- |
| It works as described | Every page, API endpoint, MCP tool, bot screen and transaction path was exercised on December 7, 2026, and the whole run was repeated on December 9, 2026. Results below are from December 9. |
| The numbers are right | `bin/verify.php` loads no Tolltale code: it fetches CoinGecko, Jupiter, Solana RPC and Yahoo Finance itself and recomputes the numbers the site shows. On December 9, 2026, against the live site: 113 checks, 112 passed, none failed. |
| Transactions are safe | The server holds no key and never signs. Every transaction path is simulated on Solana before the wallet sees it, the relay checks every signature before anything reaches Solana, and a refusal comes with the reason in plain words. Two transfers signed in the page landed on Solana devnet through the relay. |
| Secrets stay secret | No key or token is in the code or in any commit; the live server refuses every private file, in any letter case. |
| It is safe to use | Our own checks and an independent second review found 17 issues: 2 high, 4 medium, 8 low and 3 informational. All are fixed and live, each proved by a test anyone can run. What is still open is listed under [Known limits](#known-limits). Details in [Security review](#security-review). |

## Check it yourself

```bash
# 1. The numbers, recomputed from the raw sources (no Tolltale code loaded)
php bin/verify.php --base=https://tolltale-production.up.railway.app

# 2. Every API endpoint, every MCP tool, every page in the sitemap and every internal link (standard library Python)
TT_BASE=https://tolltale-production.up.railway.app python tests/api_check.py

# 3. Every page in a real browser at 1280 and 390 px, and the user flows (npm install puppeteer-core first)
TT_BASE=https://tolltale-production.up.railway.app node tests/browser/pages.js
TT_BASE=https://tolltale-production.up.railway.app node tests/browser/wallet_tabs.js

# 4. Every transaction path simulated on mainnet, nothing signed
TT_BASE=https://tolltale-production.up.railway.app php tests/dry_run.php

# 5. Security: the app code, and HTTP checks (against a local copy, or TT_LIVE=1 against the live site)
php tests/security_unit.php
TT_BASE=http://127.0.0.1:8117 python tests/security_http.py
```

What each script checks, and its last result, is in [tests/README.md](tests/README.md).

## Proof that it works

| Claim | Evidence (December 9, 2026) | Check it |
| --- | --- | --- |
| The numbers are right | 113 checks against the live site: 112 passed, 0 failed, 1 warning (a sample wallet with no PnL left). Among them: prices and round trips against fresh Jupiter quotes, exit sizes and the toll arithmetic, mint powers read from the mint account, stock fair values with the mint's multiplier, funding APRs, VaR from raw candles, the token scan's top holder summed from every token account, every open Orca, Raydium and Meteora LP position of two sample wallets recomputed from raw accounts, the stop-loss arithmetic, and on-chain stop orders signing in through the proxy. A first run the same morning failed 6 checks while the site's shared Jupiter minute was full (the test runs and the cache warm at once, after the security fixes had shortened how long a page waits); the fix that keeps 30% of every Jupiter minute for visitors went live, and the next run failed none. | `bin/verify.php` |
| The site works on desktop and phone | 24 pages (the 17 in the sitemap, plus the profile, the journal, two token pages, a wallet, and the LP and risk desks opened for a wallet) loaded in Chrome at 1280 px and at 390 px, each scrolled to the bottom: 48 of 48 with no JavaScript error, no failed request, no NaN or "undefined" on screen and no sideways scrolling. | `tests/browser/pages.js` |
| The API and the MCP server are real | 56 GET endpoints with real inputs answered with parsed, non-empty JSON and no broken values; the POST routes that build, measure or refuse answered as expected; 7 kinds of bad input got a clean answer, never a 500; the MCP server lists 28 tools and every one answered with arguments built from its own schema; 33 pages and every internal link on them loaded, 0 broken. 132 of 132. OpenAPI spec: 64 paths. | `tests/api_check.py` |
| The wallet check matches the bot | The wallet page has the bot's five tabs in its order (Holdings, Trade costs, Profit, Pool deposits, Daily risk); each lands on its section or opens its desk with the wallet filled in. For a wallet holding 44 tokens, the web's Daily risk and the bot's showed the same 8 tokens, $7.4M, a 95% one-day loss of $557k, 99% of $788k and a $3.8M cost of selling. On the live site: 14 of 14. | `tests/browser/wallet_tabs.js` |
| Pool deposits are read from Solana correctly | Two sample wallets. One holds two Raydium CLMM positions and one Orca Whirlpool position (one in range, two below it): every amount recomputed from the raw position and pool accounts is equal to the last digit, each position NFT is in the wallet, each in-range flag matches the pool's tick. The other holds Meteora DLMM and Orca positions: for three Meteora positions (one in range, one above its range, one 69 bins wide below it), the owner field is the wallet, every stored bin price equals the one computed from its bin id, each bin holds at least its liquidity supply's worth, the amounts recomputed from raw bins match in value (0.00% apart; the active bin's mix moves with every swap), and each in-range flag matches the pool's active bin. Across a whole pool (Meteora SOL/USDC, 212 bin arrays) the bins hold 98.3% and 96.5% of the two reserve accounts, the rest being fees not yet withdrawn. The web and the bot show the same value, ranges and prices. On the live site: 7 of 7 for each wallet. | `bin/verify.php lp`, `tests/browser/pool_deposits.js` |
| Nothing is signed that would fail | On December 9 the first run came right after the browser tests and met a full Jupiter minute: 2 quotes were refused as rate limited and the paths that needed them were not reached (29 passed). Run alone a minute later: 40 of 40 transaction paths, each built by Tolltale's own API on the live site and run through mainnet `simulateTransaction` as public wallets that hold the tokens: swaps both ways and with Jito protection, a fresh Token-2022 launch, the Blink buy, a take-profit rung as a limit order and its cancel, recurring orders both ways; and the refusals: an empty wallet told it has no SOL for the fee, selling more than held, rungs under $5 and recurring orders under $100, an unsigned transaction, and a transaction signed by the wrong key. With a new, empty Tolltale wallet in a real browser, a swap, a stop order deposit and a recurring order each stop at the simulation with the reason in plain words, and nothing is sent. Swap 9 of 9, stop order 5 of 5, recurring order 4 of 4, on the live site. | `tests/dry_run.php`, `tests/browser/swap_dry_run.js`, `stop_order.js`, `recurring_order.js` |
| The relay sends only what a wallet signed | An unsigned transaction and one with a wrong signature are refused by the server before Solana sees them (some nodes accept an unsigned one and answer with a signature that never lands). The same signed transaction sent twice is refused as already processed. | `tests/api_check.py`, `tests/browser/devnet_send.js` |
| A real transaction lands | On Solana devnet, a Tolltale wallet restored in the page signed two transfers of 0.01 SOL, the relay sent them, both landed (fee 5,000 lamports each) and Tolltale's status endpoint read them back; sending more SOL than the wallet holds was refused with a reason. Links below. | `tests/browser/devnet_send.js`, the explorer links |
| On-chain stop orders reach Jupiter | Through Tolltale's Trigger V2 proxy, a fresh keypair got Jupiter's challenge, signed in, registered a vault and had a deposit crafted; a wrong signature and a deposit for another wallet were refused by Jupiter. 9 of 9 on the live site. | `tests/trigger_v2.php` |
| The Telegram bot works | Every bot route, 99 steps (menus, token cards and their 17 screens, wallet cards, demo account, alerts, commands, deep links), against a stand-in for Telegram: 0 problems, every card within Telegram's limits. The scan and wallet cards: every holder share, the creator and every buyer opens a wallet. The live webhook answers Telegram's updates with the right secret header and refuses a wrong one. | `tests/bot/bot_check.php`, `tests/bot/bot_cards.php` |
| The live tape streams | Over the live site's server-sent events, 13 trades of the Orca SOL/USDC pool arrived within 20 seconds, relayed from the CoinGecko WebSocket so the key never reaches the browser. | `curl -N https://<host>/api/live/<pool>` |

### Solana devnet transactions

| Path | Transaction |
| --- | --- |
| Signed in the page by a Tolltale wallet, sent through `POST /api/tx/send` | [3jbwX1cU...](https://explorer.solana.com/tx/3jbwX1cUnvMXW2hZrLnMVE3kD75faDxTDmor6Rp5miRfDCkYiVJY9asNCMoHt5VfNphsEupjNyMBokCkiu76tK9n?cluster=devnet) |
| Signed in the page by a Tolltale wallet, sent through `POST /api/tx/send` | [3pVtymHz...](https://explorer.solana.com/tx/3pVtymHz8c7MaShFvLooYcwCmABB73qkjSeVMjFwytfUzKJkGFHanC4GHV64B9Mbusq2XNE9TquwnNVX17yTWxMT?cluster=devnet) |

## Security review

How it was done, on December 7, 2026:

1. **Our own checks**: every secret, every private path, the transaction relay, the webhook and the deploy were checked by hand and by script before the repo was published, and the test runs above plus a second read of the rules turned up three more issues (13, 14 and 17 below). The independent review found finding 4 as well.
2. **A second, independent review**: a separate AI code reviewer was given only the code and asked to find what an attacker could do. It was not told our own conclusions. Each of its findings was checked against the code before it was fixed.
3. **Every finding was fixed**, and every fix is proved by a test that anyone can run (right column). The fixes are live.

This is a code review plus tests, not a paid penetration test. What is still open is listed under [Known limits](#known-limits).

### Findings and fixes

| # | Severity | What could go wrong | Fix | Proof |
| --- | --- | --- | --- | --- |
| 1 | High | Anyone could use up the shared CoinGecko daily budget: every made-up address is a fresh lookup, an MCP request could carry any number of tool calls, and nothing limited one visitor. Past the cap, every uncached page says "busy" until 00:00 UTC. | Each visitor has its own share: 300 new CoinGecko lookups per 10 minutes and 1,500 a day. Web traffic stops 10% before the daily cap, which is kept for the warm job and the alerts. MCP takes at most 10 messages per request and 120 per 10 minutes per visitor. The visitor is the right-most public entry of `X-Forwarded-For` that Railway's proxy added, so a forged header cannot reset a limit. | `tests/security_http.py`: a visitor past its share gets 429 three times with three different forged headers, and those requests made 0 CoinGecko calls; another visitor is still answered; an MCP batch of 11 is refused, 2 work. `tests/security_unit.php`: 4 address checks. |
| 2 | High | Alerts linked to Telegram were checked every 2 minutes with no limit on how many or what they held: one linked browser could store 150 alerts on made-up tokens and burn CoinGecko and Jupiter calls forever, with no further traffic. | Alerts are validated when synced (a known kind, real addresses, sane numbers), at most 30 alerts and 30 watched positions per browser, at most 3 browsers per chat. Each run prices every price alert in batches of 30 tokens (one call per batch) and measures at most 20 tokens and 10 wallets. Link and sync calls count against the visitor. | `tests/security_unit.php`: 5 valid alerts kept, 6 hostile ones refused (made-up mint, unknown kind or direction, a trillion dollars, a path in a coin id, a 200-character id). `tests/bot/bot_check.php`: alerts still work. |
| 3 | Medium | One visitor could take the whole Jupiter allowance (100 calls a minute for the site), and the Trigger V2 proxy used the server's Jupiter key outside that allowance and without a wallet login. | Each visitor gets 300 Jupiter calls per 10 minutes. The proxy goes through the same shared allowance and passes on calls after sign-in only with the wallet's access token. Background jobs may use at most 70% of each minute of the allowance, so visitors always have the rest. | `tests/security_http.py`: a visitor past its share gets 429; the proxy refuses a vault call without a login (401). |
| 4 | Medium | Without `APP_URL`, a forged `X-Forwarded-Host` decided the address of links and of the Telegram webhook, which carries its secret. The page's JSON-LD did not escape `<`. | Links and the webhook use `APP_URL` (set on the live site); without it, only a validated `Host` header, never `X-Forwarded-Host`. JSON-LD escapes `<`, `>` and `&`. The webhook secret can be rotated with `TELEGRAM_WEBHOOK_SECRET`. | `tests/security_unit.php`: X-Forwarded-Host ignored, a hostile Host refused, JSON-LD cannot close its tag. `tests/security_http.py`: a hostile X-Forwarded-Host reaches no link on the page. |
| 5 | Medium | A token symbol with a quote in it could run script on the site when its logo failed to load: the symbol was escaped for HTML, then placed in a JavaScript string inside `onerror`, where the browser decodes it back. Proved: before the fix, the symbol `x'),alert(document.domain),('` ran `alert`. | The fallback handler is fixed text; the symbol and mint travel as escaped `data-` attributes. | `tests/browser/xss_and_csv.js`: three hostile symbols with broken logos run no script and become monograms. |
| 6 | Medium | Many parallel requests for new live tapes could each start a background process, because the running count was read without a lock. | The count of running collectors and the claim of a new one happen under one lock (at most 6), and each visitor may start 10 new tapes per 10 minutes. | `tests/security_http.py`: a visitor past its share gets 429 and no collector starts. |
| 7 | Low | The transaction relay and the simulator were open to any number of calls, which could use up the server's Solana RPC and Jito allowance. Users' funds were never at risk: the server holds no key and checks every signature. | 40 transactions simulated or sent per visitor per 10 minutes. | `tests/security_http.py`: relay and simulator refused past the share. |
| 8 | Low | No frame protection, no HSTS, no Permissions-Policy. A framed token page could be clicked through into a swap from an unlocked Tolltale wallet. | `X-Frame-Options: DENY` and `Content-Security-Policy: frame-ancestors 'none'; base-uri 'self'; object-src 'none'`, a Permissions-Policy, and HSTS once a visitor came over https. | `tests/security_http.py`: headers on the live site and a local copy. |
| 9 | Low | Files under `data/` only grew: a lock file per cache key and a marker per polled address were never removed. | The warm job removes empty lock files older than an hour, entries older than any cache lifetime (35 days), finished live tapes and spent rate limit buckets. A live tape marker is written only once the address passes the checks. | `tests/security_unit.php`: an old lock file is removed, a recent entry kept. |
| 10 | Low | The new `tests/` folder was served over HTTP and would have entered the Docker image. | `.htaccess` refuses `tests/`; `.dockerignore` and `.railwayignore` leave it out. | `tests/security_http.py`: private paths. |
| 11 | Low | The journal's CSV export kept a token name like `=HYPERLINK(...)` as a formula a spreadsheet runs. | A cell that starts with `=`, `+`, `-`, `@`, a tab or a return (and is not a number) gets a leading `'`. | `tests/browser/xss_and_csv.js`: formula-like cells export as text, negative numbers stay numbers. |
| 12 | Low | Share cards fetched a logo URL from upstream data and followed redirects anywhere, then decoded any image size. | Logos only from CoinGecko's image hosts, https only, no redirects, at most 4096 px a side. | `tests/security_unit.php`: 5 hostile URLs (loopback, cloud metadata, another host, `file://`, a lookalike domain) fetch nothing. |
| 13 | Low | The rules that hide private files were case-sensitive, and Windows file systems are not: `/DATA/...` or `/App/x.PHP` could have been served on a Windows host. | Every rule ignores case; Markdown, shell, Python and test files are refused too. | `tests/security_http.py`: 22 private paths in upper and lower case, none served. |
| 14 | Low | On a Windows host, one token symbol with a non-ASCII letter made the LP pair planner answer 200 with an empty body: the locale broke `strtoupper`, and the broken byte made `json_encode` fail silently. | Case functions run in the C locale on every system. A JSON answer replaces a broken byte instead of going empty, and an encoding failure answers 500 with a message. | `tests/security_http.py`: the planner answers JSON. `tests/security_unit.php`: 2 checks. |
| 15 | Info | The warm route took its secret in the URL, where access logs keep it. | The secret goes in an `X-Cron-Secret` header, must be 16 characters or more, and the example value is refused. | `tests/security_http.py`: query secret and wrong header refused. |
| 16 | Info | An encoded newline in a URL could forge a line in the app log. | Control characters are stripped from every log entry. | `tests/security_unit.php`. |
| 17 | Info | An array parameter (`?q[]=x`) reached the code as the word "Array" and was searched for. | Array parameters become empty strings before routing. | `tests/security_http.py`, `tests/api_check.py`. |

The review also checked these, and they were already fine:

- **Command injection**: the only shell call starts the live tape collector with `escapeshellarg` on a pool address already checked as base58.
- **Path traversal**: cache file names are md5 hashes; live tape and share card names come only from checked base58 addresses; Telegram codes are checked as 24 hex characters before any file is touched.
- **Server-rendered pages**: upstream text (token names, symbols, image URLs, error messages) is escaped with `htmlspecialchars` on output.
- **Browser code**: apart from finding 5, every value from the API is escaped before it is put into HTML.
- **Telegram**: messages are escaped for Telegram's HTML; the webhook compares its secret with `hash_equals` before reading the body.
- **Secrets over HTTP**: `.env`, `.git`, `data/`, `app/`, `bin/`, `notes/`, `docker/`, `tests/`, the Markdown files, the Dockerfile and dotfiles are all refused, including encoded variants.
- **Open redirects**: none; the only redirects go to fixed `/token/` and `/wallet/` paths.
- **CSRF**: there are no cookies or sessions, so there is nothing to ride.
- **Transactions**: the server holds no key; every required signature is verified before relaying; the Trigger proxy passes on an allowlist of calls only.
- **Wallet encryption with a password**: PBKDF2-SHA256 with 210,000 iterations and AES-GCM, with a random salt and IV.
- **MCP**: every tool is read-only.

### Security tests

```bash
php tests/security_unit.php                       # 31 checks on the app code, no network
TT_BASE=http://127.0.0.1:8117 python tests/security_http.py   # 22 checks over HTTP against a local copy under Apache
TT_LIVE=1 TT_BASE=https://tolltale-production.up.railway.app python tests/security_http.py   # the same, live, without the limit pre-fills
TT_BASE=http://127.0.0.1:8117 node tests/browser/xss_and_csv.js
```

Last results (December 9, 2026): 31 of 31 on the app code; 22 of 22 over HTTP against a local copy under Apache and 14 of 14 against the live site; 4 of 4 for the script and CSV checks in a real browser, on the live site. `tests/security_http.py` pre-fills a made-up visitor's rate limit buckets in `data/limits`, which is why its full run is against a local copy that shares this folder.

## Secrets

- `.env` is git-ignored and was never committed. Before the first push, every file in the commit was scanned for the real values of the CoinGecko key, the Telegram bot token, the Jupiter key, the cron secret and the devnet test key: none appears.
- On Railway the keys are service variables, sent to Railway through stdin when they were set; they never pass through a command line or a log. `.railwayignore` keeps `.env` and `data/` out of the upload, and `.dockerignore` out of the image.
- The live server answers 403 or 404 for every private path, in upper and lower case: `/.env`, `/.git/config`, `/app/...`, `/bin/...`, `/data/...`, `/docker/...`, `/tests/...`, `/notes/...`, `/Dockerfile`, `/README.md`, this file and `/.htaccess` (checked by `tests/security_http.py`).
- The server never holds a Solana key and never signs: it builds an unsigned transaction, the visitor's wallet shows it and signs it. The devnet test key is read from a file path the tester supplies and is not in the repo.

## Data integrity

- Every CoinGecko request goes to `https://pro-api.coingecko.com/api/v3` with the key in the `x-cg-pro-api-key` header, from the server only (`app/CG.php`). The live tape is relayed by the server, so the key never reaches a browser.
- Round trips are Jupiter quotes, not models; exit losses are measured against a live midpoint quoted in the same second, and the page says when CoinGecko's cached price lags.
- A source that cannot be reached is said to be unreachable, never filled in: a busy Jupiter minute is not shown as "cannot sell", and a quote that moved since Tolltale cached it is a warning with its age in `bin/verify.php`, never a pass.
- Thin pools never feed a headline: past a 3% round trip the row says "thin pool".

## Known limits

- **One visitor's limits are per address.** They stop one visitor, or one page that makes its visitors call Tolltale, from using up the shared allowances. They do not stop a large flood from many addresses; only Railway's edge sits in front of the site.
- **The public API sends `Access-Control-Allow-Origin: *` on purpose**: it is read-only, holds no user data, and Solana Actions require it. The per-visitor limits are what keep it from being used to spend the shared budget.
- **A Tolltale wallet made without a password is kept unencrypted** in that browser's storage, like any hot wallet extension's unlocked state. The page offers a password (then PBKDF2 and AES-GCM). Finding 5 and the frame protection in finding 8 close the ways a page could reach it.
- **No full Content Security Policy yet.** The pages use two inline scripts and inline styles, so the policy covers framing, `base-uri` and plugins only. Output is escaped (see above), which is what a fuller policy would back up.
- **`/api/health` and `/api/status` publish today's CoinGecko and Jupiter use.** That is transparency for users and judges; with the per-visitor limits it no longer helps an attacker much.
- **The Telegram link code travels as a query parameter** on `/api/tg/status`, so the server's access log can see it. The code only links a browser's alerts to a chat; it holds no funds and no key.
- **The container runs PHP 7.4**, which no longer gets security fixes from PHP itself, on Debian bullseye from Debian's archive. The code targets PHP 7.2 and newer.
- **The live site runs on Railway's Hobby trial**: $5 of usage, 30 days, a 0.5 GB volume. After the trial it needs the $5 Hobby plan.
- **Mainnet**: every transaction path is built and simulated on mainnet for real wallets, and real transactions landed on devnet; a real mainnet swap signed with real funds was not part of these tests.
- **The public Solana RPC** refuses `getTokenLargestAccounts` and limits bursts; the app waits and retries, and reads the holders of a brand new token from the wallets that traded it. A private RPC URL (a free Helius key) gives more headroom.
- The security review was done by us and by an AI reviewer. No outside firm has tested the site.
