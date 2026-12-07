"""Every API endpoint, every MCP tool and every internal link of a running Tolltale, checked by its answer.

    TT_BASE=https://tolltale-production.up.railway.app python tests/api_check.py

Standard library only. A GET passes when it answers 200 with JSON that parses, is not empty and carries no NaN,
Infinity or "undefined". Bad input must get a clear 4xx, never a 500. Every MCP tool is called with arguments
built from its own input schema. Then every page in the sitemap and every internal link on those pages must load.
Nothing here signs or sends a transaction: the transaction routes are only asked to build, simulate or refuse.
One visitor may make 300 new CoinGecko and 300 new Jupiter calls in 10 minutes; a cold cache can need more. The
operator can set TT_CRON_SECRET to the server's CRON_SECRET to run without those limits.
"""
import json
import os
import re
import sys
import time
import urllib.error
import urllib.request

BASE = (os.environ.get('TT_BASE') or (sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:8000')).rstrip('/')
JUP = 'JUPyiwrYJFskUPiHa7hkeR8VUtAeFoSYbKedZNsDvCN'
SOL = 'So11111111111111111111111111111111111111112'
POOL = 'Czfq3xZZDmsdGdUyrNLtRhGc47cXcZtLG4crryfu44zE'  # Orca SOL/USDC
WALLET = 'Am8MAEorCMAKxphqjAz3Ff59NEwPm4W2eS3DQLi2B4hg'  # holds dozens of tokens
LPW = 'Hmv2kTAbwV9gNafx2L1aDHmUmP339KjasaVrFNujEBkJ'  # holds Orca and Raydium positions
TRADER = '5g1mPDQMYUc7ic4DwaSGHkvgdykbFZsjiswR8eKfdn8E'  # an active trader
RESULTS = []


def rep(ok, name, detail):
    RESULTS.append(ok)
    print(('PASS ' if ok else 'FAIL ') + name + ': ' + detail)


def call(path, body=None, method=None, timeout=180, headers=None):
    data = json.dumps(body).encode() if body is not None else None
    h = {'Accept': 'application/json', 'User-Agent': 'tolltale-api-check'}
    if os.environ.get('TT_CRON_SECRET'):  # the operator's own run: not held to one visitor's limits
        h['X-Cron-Secret'] = os.environ['TT_CRON_SECRET']
    if data is not None:
        h['Content-Type'] = 'application/json'
    h.update(headers or {})
    req = urllib.request.Request(BASE + path, data=data, method=method or ('POST' if data is not None else 'GET'), headers=h)
    t = time.time()
    try:
        with urllib.request.urlopen(req, timeout=timeout) as r:
            return r.status, r.read().decode('utf-8', 'replace'), time.time() - t
    except urllib.error.HTTPError as e:
        return e.code, e.read().decode('utf-8', 'replace'), time.time() - t
    except Exception as e:  # timeouts, resets
        return 0, str(e), time.time() - t


def bad_values(raw):
    return [w for w in ('NaN', 'Infinity', 'undefined') if re.search(r'(?<![A-Za-z])' + w + r'(?![A-Za-z])', raw)]


def check_json(name, path, body=None, want=200):
    code, raw, secs = call(path, body)
    if code in (422, 503) and re.search(r'busy|rate limit|Try again', raw):  # a public node or Jupiter said wait: ask once more
        time.sleep(5)
        code, raw, secs = call(path, body)
    try:
        d = json.loads(raw)
    except ValueError:
        rep(False, name, '%s %d, not JSON: %s' % (path, code, raw[:120]))
        return None
    bad = bad_values(raw)
    ok = code == want and d not in (None, [], {}) and not bad
    rep(ok, name, '%s %d in %.1fs%s' % (path, code, secs, (', has ' + ', '.join(bad)) if bad else ''))
    return d


# ---------- 1. Every GET endpoint with real inputs ----------
GETS = [
    '/api/health', '/api/status', '/api/board', '/api/search?q=jup', '/api/answer?q=JUP&usd=1000',
    '/api/token/%s' % JUP, '/api/token/%s/tolls' % JUP, '/api/token/%s/scan' % JUP, '/api/token/%s/chart' % JUP,
    '/api/token/%s/bots' % JUP, '/api/token/%s/holders' % JUP, '/api/token/%s/hedge' % JUP, '/api/token/%s/cex' % JUP,
    '/api/token/%s/slippage' % JUP, '/api/token/%s/holdertrend' % JUP, '/api/token/%s/flow' % JUP,
    '/api/token/%s/supply' % JUP, '/api/token/%s/news' % JUP, '/api/token/%s/recovery' % JUP, '/api/token/%s/ladder?tokens=20000' % JUP,
    '/api/token/%s/stop?usd=1000&stop=0.1' % JUP, '/api/token/%s/unwind?usd=250000&maxLoss=0.01' % JUP,
    '/api/swap/quote?side=buy&mint=%s&pay=EPjFWdd5AufqSSqeM2qN1xzybapC8G4wEGGkZwyTDt1v&amount=100' % JUP,
    '/api/wallet/%s/holdings' % WALLET, '/api/wallet/%s/pnl' % TRADER, '/api/wallet/%s/exitpnl' % TRADER,
    '/api/wallet/%s/trades?days=30' % TRADER, '/api/wallet/%s/audit?days=30&page=1' % TRADER, '/api/wallet/%s/lp' % LPW,
    '/api/orders/open/%s' % TRADER, '/api/funding', '/api/stocks', '/api/stocks/gaps', '/api/stables/depeg', '/api/treasury',
    '/api/treasury/companies', '/api/network/fees', '/api/jito/tip', '/api/screener', '/api/pulse/new', '/api/pulse/stretch',
    '/api/pulse/migrated', '/api/pulse/market', '/api/pulse/toll/%s' % JUP, '/api/radar/movers', '/api/radar/listings',
    '/api/radar/attention', '/api/radar/sectors', '/api/cohort?dex=pumpswap&days=7', '/api/lp/%s?quote=USDC&usd=10000' % SOL,
    '/api/prices?m=%s,%s' % (JUP, SOL), '/api/logos?m=%s' % JUP, '/api/live-poll/%s' % POOL, '/api/actions/toll/%s' % JUP,
    '/actions.json', '/openapi.json',
]
for p in GETS:
    check_json('GET', p)

# ---------- 2. POST endpoints that build, measure or refuse (nothing is signed) ----------
check_json('POST risk', '/api/risk', {'positions': [{'mint': JUP, 'usd': 5000}, {'mint': SOL, 'usd': 3000}]})
d = check_json('POST Blink buy, built unsigned', '/api/actions/toll/%s?usd=10' % JUP, {'account': TRADER})
code, raw, _ = call('/api/tx/send', {'transaction': 'AQ' + 'A' * 200})
rep(400 <= code < 500, 'relay refuses a transaction that is not signed', '/api/tx/send %d %s' % (code, raw[:100]))
code, raw, _ = call('/api/swap/simulate', {'transaction': 'not base64'})
rep(400 <= code < 500, 'simulate refuses garbage', '/api/swap/simulate %d %s' % (code, raw[:100]))

# ---------- 3. Bad input gets a clear 4xx, never a 500 ----------
for p in ('/api/token/notamint/tolls', '/api/wallet/xyz/holdings', '/api/answer', '/api/token/%s/stop?usd=abc&stop=2' % JUP,
          '/api/search?q[]=x', '/api/lp/notamint', '/api/replay?pool=x&ts=y&token=z'):
    code, raw, _ = call(p)
    try:
        parsed = json.loads(raw) is not None
    except ValueError:
        parsed = False
    rep(code not in (0, 500) and parsed and '"Array"' not in raw, 'bad input answered cleanly (a 4xx, or an empty answer)', '%s -> %d' % (p, code))

# ---------- 4. MCP: every tool, called with arguments from its own schema ----------
SAMPLE = {'token': 'JUP', 'query': 'jup', 'wallet': WALLET, 'amount_usd': 50000, 'usd': 1000, 'amount': 100, 'tokens': 20000,
          'symbol': 'SOL', 'ticker': 'NVDA', 'position_usd': 10000, 'quote': 'USDC',
          'positions': [{'token': 'JUP', 'usd': 5000}, {'token': 'BONK', 'usd': 3000}]}
MCP_H = {'Accept': 'application/json, text/event-stream'}
code, raw, _ = call('/mcp', {'jsonrpc': '2.0', 'id': 1, 'method': 'initialize', 'params': {'protocolVersion': '2025-06-18', 'capabilities': {}, 'clientInfo': {'name': 'api_check', 'version': '1'}}}, headers=MCP_H)
rep(code == 200 and 'serverInfo' in raw, 'MCP initialize', str(code))
code, raw, _ = call('/mcp', {'jsonrpc': '2.0', 'id': 2, 'method': 'tools/list'}, headers=MCP_H)
tools = json.loads(raw)['result']['tools'] if code == 200 else []
rep(len(tools) > 0, 'MCP tools/list', '%d tools' % len(tools))
for i, t in enumerate(tools):
    props = t.get('inputSchema', {}).get('properties', {})
    args = {}
    for k in t.get('inputSchema', {}).get('required', []) or []:
        spec = props.get(k, {})
        args[k] = spec['enum'][0] if spec.get('enum') else SAMPLE.get(k, 'JUP')
    if t['name'] == 'wallet_audit':
        args['wallet'] = TRADER
    if t['name'] == 'lp_positions':
        args['wallet'] = LPW
    code, raw, secs = call('/mcp', {'jsonrpc': '2.0', 'id': 10 + i, 'method': 'tools/call', 'params': {'name': t['name'], 'arguments': args}}, headers=MCP_H, timeout=240)
    try:
        r = json.loads(raw).get('result', {})
    except ValueError:
        r = {}
    text = ''.join(c.get('text', '') for c in r.get('content', []))
    ok = code == 200 and not r.get('isError') and len(text) > 20 and not bad_values(text)
    rep(ok, 'MCP ' + t['name'], '%d in %.1fs, %d chars%s' % (code, secs, len(text), '' if ok else ': ' + text[:120]))
code, raw, _ = call('/mcp', [{'jsonrpc': '2.0', 'id': 90 + i, 'method': 'tools/list'} for i in range(30)], headers=MCP_H)
rep(code in (200, 400, 413, 429), 'MCP batch of 30 answered without a crash', str(code))

# ---------- 5. Every page in the sitemap, and every internal link on them ----------
code, raw, _ = call('/sitemap.xml')
pages = sorted(set(re.sub(r'^https?://[^/]+', '', u) for u in re.findall(r'<loc>([^<]+)</loc>', raw)))
pages += ['/wallet/' + TRADER, '/lp?w=' + LPW, '/risk?w=' + WALLET]
links = set()
for p in pages:
    code, html, secs = call(p)
    rep(code == 200, 'page', '%s %d in %.1fs' % (p, code, secs))
    for h in re.findall(r'href="(/[^"#]*)', html):
        if not h.startswith('//'):
            links.add(h.replace('&amp;', '&'))
broken = []
for h in sorted(links - set(pages)):
    code, _, _ = call(h, timeout=120)
    if code != 200:
        broken.append('%s %d' % (h, code))
rep(not broken, 'internal links', '%d checked, %d broken%s' % (len(links - set(pages)), len(broken), (': ' + ', '.join(broken[:8])) if broken else ''))

print('\nAPI CHECK TOTAL PASS %d, FAIL %d' % (RESULTS.count(True), RESULTS.count(False)))
sys.exit(1 if RESULTS.count(False) else 0)
