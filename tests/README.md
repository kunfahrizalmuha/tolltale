# Tests

The scripts behind [AUDIT.md](../AUDIT.md). Each one checks a running Tolltale by what it answers, not by reading its
code. Set `TT_BASE` to the site to test (the live site, or a local copy). None of them signs or sends a mainnet
transaction.

Setup: PHP 7.2+ (with `curl`), Python 3 (standard library only), Node 18+ with `npm install puppeteer-core` for the
browser scripts, and Chrome (set `CHROME` to its path if it is not in the Windows default location).

| Script | What it checks | Last result (December 13, 2026) |
| --- | --- | --- |
| `api_check.py` | Every GET endpoint with real inputs (JSON that parses, is not empty, has no NaN or "undefined"), the POST routes that build, measure or refuse, bad input answered with a 4xx and never a 500, every MCP tool called with arguments built from its own schema, every page in the sitemap and every internal link on those pages. | 132 of 132, live |
| `browser/pages.js` | Every page in the sitemap plus a token, a wallet, the LP desk and the risk desk opened for a wallet, in Chrome at 1280 px and 390 px, scrolled to the bottom: no JavaScript error, no failed request to the site, no NaN or "undefined" on screen, no sideways scrolling. | 48 of 48, live |
| `browser/wallet_tabs.js` | The wallet check has the bot's five tabs in its order, each lands on its section or desk, and the Daily risk desk measures the wallet the way the bot does. | 14 of 14, live |
| `browser/pool_deposits.js` | The Pool deposits tab opens the LP desk for a wallet, every open position is read from Solana and shown. Run with the default wallet (Orca and Raydium) and with `5EW5MA1X3dsUTAtBRUPFXKqt9t7TVjLTd8jznVvkr1er` (Meteora DLMM and Orca). | 7 of 7 for each wallet, live |
| `browser/swap_dry_run.js`, `browser/stop_order.js`, `browser/recurring_order.js` | With a new, empty Tolltale wallet: a swap, a stop order deposit and a recurring order are each simulated on Solana and stopped with a plain reason before anything is signed. | 9 of 9, 5 of 5, 4 of 4, live |
| `browser/straight_answer.js` | The straight answer on the home page: a typed custom amount ($2,500), the quick amount buttons, an out-of-range amount refused with a message; on a token page the answer follows the size picked there ($25,000). | 5 of 5, live |
| `browser/xss_and_csv.js` | Hostile token symbols in the logo fallback run no script; a token name, or a cell that starts like a formula after a digit (`+1+cmd\|...`), exports from the journal as text; `javascript:` and `data:` links from upstream data become no link. | 5 of 5, live and local |
| `browser/wallet_errors.js` | What a trader sees when a wallet or a key goes wrong: wallet errors in plain words; a stand-in wallet that fails like Phantom ("Unexpected error"), after which Tolltale checks that nothing landed, asks, and sends through its relay; a wallet address, a recovery phrase, a broken file and a damaged key refused on restore, a real key restored; a file that is not an export refused on import. | 12 of 12, live (December 13) |
| `browser/devnet_send.js` | On a Tolltale copy pointed at Solana devnet: a wallet restored in the page signs a transfer, the relay sends it, it lands, it is read back, a second send of the same transaction is refused and an overdraft is refused with a reason. Needs `DEVNET_KEY_FILE`, a devnet-only key that never goes in the repo. | 9 of 9 (December 13, on a copy with this round's relay changes) |
| `dry_run.php` | Every path that builds a transaction (swaps, limit orders, the ladder, recurring orders, the Blink buy, the relay), each run through mainnet `simulateTransaction` as public wallets that hold the tokens, plus a brand new wallet with no SOL. | 40 of 40, live, right after the browser tests |
| `trigger_v2.php` | Jupiter Trigger V2 through Tolltale's proxy: challenge, sign-in, vault and deposit for a fresh keypair, and the refusals (wrong signature, deposit for another wallet). | 9 of 9, live |
| `bot/bot_check.php` | Every bot route (99 steps: menus, token cards and their 17 screens, wallets, demo account, alerts, commands, deep links) against `bot/tg_mock.php`, a stand-in for Telegram, checking every card against Telegram's limits (HTML, 100 formatted pieces, 4096 characters, 64-byte buttons). Run the stand-in first: `php -S 127.0.0.1:8199 tests/bot/tg_mock.php`, then `TELEGRAM_API_BASE=http://127.0.0.1:8199 php tests/bot/bot_check.php`. | 99 steps, 0 problems |
| `bot/bot_cards.php` | The token scan and wallet cards: every holder share, the creator and every buyer dot opens a wallet, within Telegram's limits. | every card OK |
| `security_unit.php` | The security rules on the app code, no network: the visitor's address cannot be forged, X-Forwarded-Host never reaches a link, JSON-LD cannot close its tag, Telegram alerts are validated, share cards fetch only from CoinGecko's image hosts, UTF-8 survives, one log entry is one line, expired files are cleaned up, Railway's proxy and IPv6 visitors get their own buckets, alert rounds price only their batch, live tapes stop at their share, upstream links are http(s) only, the relay reads a transaction's id, Jupiter's refusals and failed swaps are put in words. | 53 of 53 (December 13) |
| `security_http.py` | Over HTTP against a local copy served by Apache from this folder (it pre-fills a made-up visitor's limits in `data/limits`): limits hold whatever a client puts in X-Forwarded-For and refusals make no upstream call, MCP batches are capped, the Trigger proxy needs a login, the warm route takes its secret in a header, the webhook needs its secret, array parameters, private paths in any letter case, security headers, Solana node reads per visitor, 405 for other methods, 413 for big bodies (chunked too), 422 for an audit page past the last, an amount out of range and a stop on USDC, and live only: a burst with a new forged `X-Forwarded-For` and `X-Real-IP` on every call still hits the limit. | 34 of 34 local, 24 of 24 live (December 13, with `message` on every error answer, the operator log refused to a visitor, and the machine's own user not held to a visitor share) |
| `../bin/verify.php` | Tolltale's numbers recomputed from the raw sources (CoinGecko, Jupiter, Solana RPC, Yahoo Finance), loading no Tolltale code. | 110 passed, 2 warnings, 1 failure that was the test's own (its sample "empty" wallet had been funded; it now makes a new one each run, and the rerun passes), live |

```bash
TT_BASE=https://tolltale-production.up.railway.app python tests/api_check.py
TT_BASE=https://tolltale-production.up.railway.app node tests/browser/pages.js
php tests/security_unit.php
TT_BASE=http://127.0.0.1:8117 python tests/security_http.py
php bin/verify.php --base=https://tolltale-production.up.railway.app
```

The live site gives each visitor 300 new CoinGecko lookups, 300 Jupiter quotes and 600 Solana node reads per 10 minutes. A full `api_check.py`
on a cold cache can need more; the operator can set `TT_CRON_SECRET` to the server's `CRON_SECRET` to run without
those limits (the header goes to the site only).
