"""Security checks over HTTP against a local copy served by Apache from this folder (so .htaccess applies):

    TT_BASE=http://127.0.0.1:8117 python tests/security_http.py

It pre-fills one made-up visitor's rate limit buckets in data/limits, which is why it runs against a local copy that
shares this data folder. The visitor is told apart by X-Forwarded-For, as behind Railway's proxy. Standard library only.
"""
import hashlib
import http.client
import json
import os
import random
import sys
import time
import urllib.error
import urllib.parse
import urllib.request

BASE = (os.environ.get('TT_BASE') or 'http://127.0.0.1:8117').rstrip('/')
DATA = os.environ.get('TT_DATA') or os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'data')
B58 = '123456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz'
RESULTS = []


def rep(ok, name, detail=''):
    RESULTS.append(ok)
    print(('PASS ' if ok else 'FAIL ') + name + (': ' + detail if detail else ''))


def call(path, body=None, headers=None, method=None, timeout=90):
    data = None if body is None else (body if isinstance(body, bytes) else json.dumps(body).encode())
    h = {'User-Agent': 'tolltale-security-http', 'Accept': 'application/json'}
    if body is not None:
        h['Content-Type'] = 'application/json'
    h.update(headers or {})
    req = urllib.request.Request(BASE + path, data=data, headers=h, method=method or ('POST' if data is not None else 'GET'))
    try:
        with urllib.request.urlopen(req, timeout=timeout) as r:
            return r.status, r.read().decode('utf-8', 'replace'), dict(r.headers)
    except urllib.error.HTTPError as e:
        return e.code, e.read().decode('utf-8', 'replace'), dict(e.headers)


def fill(bucket, ip, n):
    """Pre-fills a visitor's bucket for the current window, as if it had already used n units."""
    d = os.path.join(DATA, 'limits')
    os.makedirs(d, exist_ok=True)
    win = 600
    with open(os.path.join(d, '%s-%s.json' % (bucket, hashlib.md5(ip.encode()).hexdigest())), 'w') as f:
        json.dump({'s': int(time.time() // win), 'n': n}, f)


def used():
    return json.loads(call('/api/health')[1]).get('budgetUsed')


def addr():
    return ''.join(random.choice(B58) for _ in range(44))


LIVE = os.environ.get('TT_LIVE') == '1'  # against a deployed site: skip the checks that pre-fill data/limits
VISITOR = '203.0.113.%d' % random.randint(10, 250)
OTHER = '198.51.100.%d' % random.randint(10, 250)


def limits():
    # ---------- Finding 1: a visitor past its CoinGecko share makes no new call, and a forged header does not reset it ----------
    fill('cg', VISITOR, 300)
    before = used()
    codes = []
    for left in ('6.6.6.6', '7.7.7.7, 8.8.8.8', '9.9.9.9'):
        code, body, _ = call('/api/wallet/%s/pnl' % addr(), headers={'X-Forwarded-For': left + ', ' + VISITOR})
        codes.append(code)
    after = used()
    rep(codes == [429, 429, 429], 'a visitor past its share is refused with 429, whatever it puts on the left of X-Forwarded-For', str(codes))
    rep(before == after, 'and those refusals made no CoinGecko call', 'calls today %s -> %s' % (before, after))
    code, body, _ = call('/api/wallet/%s/pnl' % addr(), headers={'X-Forwarded-For': OTHER})
    rep(code != 429, 'another visitor is still answered', str(code))

    # ---------- Finding 3: the same for Jupiter quotes ----------
    fill('jup', VISITOR, 300)
    code, body, _ = call('/api/swap/quote?side=buy&mint=JUPyiwrYJFskUPiHa7hkeR8VUtAeFoSYbKedZNsDvCN&pay=EPjFWdd5AufqSSqeM2qN1xzybapC8G4wEGGkZwyTDt1v&amount=%d' % random.randint(1000, 9999),
                         headers={'X-Forwarded-For': VISITOR})
    rep(code == 429, 'a visitor past its Jupiter share is refused', '%d %s' % (code, body[:90]))

    # ---------- Finding 7: the transaction relay and simulator count against the visitor ----------
    fill('send', VISITOR, 40)
    code, _, _ = call('/api/tx/send', {'transaction': 'AQ' + 'A' * 200}, headers={'X-Forwarded-For': VISITOR})
    rep(code == 429, 'relay refused past the visitor share', str(code))
    code, _, _ = call('/api/swap/simulate', {'transaction': 'AQ' + 'A' * 200}, headers={'X-Forwarded-For': VISITOR})
    rep(code == 429, 'simulator refused past the visitor share', str(code))

    # ---------- Finding 6: a new live tape counts against the visitor and starts no process when refused ----------
    fill('live', VISITOR, 10)
    pool = addr()
    code, _, _ = call('/api/live-poll/%s' % pool, headers={'X-Forwarded-For': VISITOR})
    rep(code == 429 and not os.path.exists(os.path.join(DATA, 'live', pool + '.json')), 'live tape refused past the visitor share, no collector started', str(code))

    # ---------- Finding 23: Solana node reads count against the visitor ----------
    fill('rpc', VISITOR, 600)
    code, body, _ = call('/api/wallet/%s/lp' % addr(), headers={'X-Forwarded-For': VISITOR})
    rep(code == 429 and 'Solana node' in body, 'a visitor past its share of Solana node reads is refused', '%d %s' % (code, body[:80]))


if LIVE:
    print('live mode: the limit checks that pre-fill data/limits are skipped')
else:
    limits()

# ---------- Finding 1: MCP batches are capped ----------
msg = lambda i: {'jsonrpc': '2.0', 'id': i, 'method': 'tools/list'}
code, _, _ = call('/mcp', [msg(i) for i in range(11)], headers={'X-Forwarded-For': OTHER, 'Accept': 'application/json, text/event-stream'})
rep(code == 400, 'an MCP batch of 11 is refused', str(code))
code, body, _ = call('/mcp', [msg(i) for i in range(2)], headers={'X-Forwarded-For': OTHER, 'Accept': 'application/json, text/event-stream'})
rep(code == 200 and body.count('"tools"') == 2, 'an MCP batch of 2 works', str(code))

# ---------- Finding 3: the Trigger V2 proxy passes on signed-in calls only ----------
code, body, _ = call('/api/trigger2/vault', headers={'X-Forwarded-For': OTHER})
rep(code in (401, 503), 'Trigger proxy refuses a vault call without the wallet login', '%d %s' % (code, body[:80]))

# ---------- Finding 14: the warm route takes its secret in a header only ----------
code, _, _ = call('/api/warm?secret=change-me-to-a-long-random-string')
rep(code == 403, 'warm refuses a secret in the query string', str(code))
code, _, _ = call('/api/warm', headers={'X-Cron-Secret': 'wrong-secret-of-enough-length'})
rep(code == 403, 'warm refuses a wrong header secret', str(code))

# ---------- Webhook: Telegram's secret token header is required ----------
upd = {'update_id': 1, 'message': {'message_id': 1, 'chat': {'id': 1}, 'text': '/help'}}
code, _, _ = call('/api/tg/hook', upd)
rep(code == 403, 'webhook refused without the secret header', str(code))
code, _, _ = call('/api/tg/hook', upd, headers={'X-Telegram-Bot-Api-Secret-Token': 'not-the-secret'})
rep(code == 403, 'webhook refused with a wrong secret', str(code))

# ---------- Our finding B: array parameters become empty strings ----------
code, body, _ = call('/api/search?q[]=x')
rep(code != 500 and '"Array"' not in body, 'an array parameter is not searched as the word "Array"', '%d %s' % (code, body[:80]))

# ---------- Our finding A: an answer with a broken UTF-8 byte in its data is still JSON ----------
code, body, _ = call('/api/lp/So11111111111111111111111111111111111111112?quote=USDC&usd=10000', timeout=200)
try:
    ok = code == 200 and bool(json.loads(body))
except ValueError:
    ok = False
rep(ok, 'the LP pair planner answers JSON (it was empty when a symbol had a broken byte)', '%d, %d bytes' % (code, len(body)))

# ---------- Finding 4: a hostile X-Forwarded-Host changes no link ----------
code, body, _ = call('/learn', headers={'X-Forwarded-Host': 'evil.example', 'X-Forwarded-Proto': 'https', 'Accept': 'text/html'})
rep(code == 200 and 'evil.example' not in body, 'X-Forwarded-Host never reaches a link on the page', str(code))

# ---------- Finding 9 (project layout): private files in any letter case ----------
private = ['/.env', '/.ENV', '/.git/config', '/app/Tg.php', '/App/Tg.php', '/app/Tg.PHP', '/data/tg/links.json', '/DATA/tg/links.json',
           '/data/app.log', '/bin/verify.php', '/BIN/verify.php', '/tests/api_check.py', '/Tests/security_http.py', '/AUDIT.md', '/readme.MD',
           '/Dockerfile', '/dockerfile', '/docker/start.sh', '/notes/DESIGN.md', '/NOTES/DESIGN.md', '/.htaccess', '/railway.json']
served = []
for p in private:
    code, _, _ = call(p, headers={'Accept': 'text/html'})
    if code not in (403, 404):
        served.append('%s %d' % (p, code))
rep(not served, 'private paths refused in upper and lower case', '%d checked%s' % (len(private), (', served: ' + ', '.join(served)) if served else ''))

# ---------- Finding 8: security headers ----------
code, _, h = call('/learn', headers={'Accept': 'text/html'})
h = {k.lower(): v for k, v in h.items()}
rep(h.get('x-frame-options') == 'DENY' and "frame-ancestors 'none'" in h.get('content-security-policy', ''), 'no site may frame a page', '%s; %s' % (h.get('x-frame-options'), h.get('content-security-policy')))
rep('camera=()' in h.get('permissions-policy', '') and h.get('x-content-type-options') == 'nosniff', 'Permissions-Policy and nosniff sent')
if LIVE:  # a deployed site is reached over https
    rep('max-age' in h.get('strict-transport-security', ''), 'HSTS sent over https', h.get('strict-transport-security', 'missing'))
else:
    rep('strict-transport-security' not in h, 'no HSTS over plain http')
    code, _, h = call('/learn', headers={'Accept': 'text/html', 'X-Forwarded-Proto': 'https'})
    rep('max-age' in {k.lower(): v for k, v in h.items()}.get('strict-transport-security', ''), 'HSTS sent once the visitor came over https')

# ---------- Finding 25: methods and request sizes ----------
got = []
for m in ('PUT', 'DELETE', 'PATCH'):
    code, _, h = call('/api/health', method=m)
    got.append('%s %d' % (m, code))
rep(all(x.endswith('405') for x in got), 'PUT, DELETE and PATCH are refused, not answered as GET', ', '.join(got))
code, _, _ = call('/mcp', b'{"jsonrpc":"2.0","id":1,"method":"tools/list","pad":"' + b'x' * 300000 + b'"}', headers={'X-Forwarded-For': OTHER})
rep(code == 413, 'a 300 KB body is refused before it is read', str(code))
u = urllib.parse.urlsplit(BASE)
conn = (http.client.HTTPSConnection if u.scheme == 'https' else http.client.HTTPConnection)(u.hostname, u.port, timeout=60)
try:
    conn.putrequest('POST', (u.path or '') + '/mcp')
    conn.putheader('Content-Type', 'application/json')
    conn.putheader('Transfer-Encoding', 'chunked')
    conn.endheaders()
    chunk = b'x' * 65536
    for _ in range(6):
        conn.send(b'%x\r\n' % len(chunk) + chunk + b'\r\n')
    conn.send(b'0\r\n\r\n')
    code = conn.getresponse().status
except (OSError, http.client.HTTPException) as e:
    code = 'closed (%s)' % e.__class__.__name__
rep(code == 413 or str(code).startswith('closed'), 'a 384 KB chunked body is refused too', str(code))

# ---------- Findings 19 and 30: a request past the data is refused, not answered with a guess ----------
code, body, _ = call('/api/wallet/%s/audit?page=999' % addr(), headers={'X-Forwarded-For': OTHER}, timeout=120)
rep(code == 422, 'an audit page past the last one is refused (and not cached)', '%d %s' % (code, body[:90]))
code, body, _ = call('/api/answer?q=JUPyiwrYJFskUPiHa7hkeR8VUtAeFoSYbKedZNsDvCN&usd=0.5', headers={'X-Forwarded-For': OTHER})
rep(code == 422 and '$1' in body, 'an amount under $1 is refused with the range, not answered as $1,000', '%d %s' % (code, body[:90]))
code, body, _ = call('/api/token/EPjFWdd5AufqSSqeM2qN1xzybapC8G4wEGGkZwyTDt1v/stop?usd=1000&stop=0.1', headers={'X-Forwarded-For': OTHER}, timeout=120)
rep(code != 500, 'a stop check on USDC answers without a server error', '%d %s' % (code, body[:90]))

# ---------- Finding 18: behind the host's proxy, a new forged X-Forwarded-For on every request still hits the limit ----------
# Live only (it spends this machine's relay share for 10 minutes); a local copy without a proxy trusts that header by design.
if LIVE:
    codes = []
    for i in range(45):
        fake = '%d.%d.%d.%d' % (random.randint(11, 200), random.randint(1, 250), random.randint(1, 250), random.randint(1, 250))
        code, _, _ = call('/api/tx/send', {'transaction': 'AAAA'}, headers={'X-Forwarded-For': fake, 'X-Real-IP': fake})
        codes.append(code)
        if code == 429:
            break
    rep(codes[-1] == 429 and len(codes) <= 41, 'the relay share holds with a new forged X-Forwarded-For and X-Real-IP on every call',
        '429 after %d calls' % len(codes) if codes[-1] == 429 else 'never limited in %d calls' % len(codes))

# ---------- Finding 34: every error answer carries "message", which Solana Actions clients read ----------
code, body, _ = call('/api/answer?q=JUPyiwrYJFskUPiHa7hkeR8VUtAeFoSYbKedZNsDvCN&usd=0.5', headers={'X-Forwarded-For': OTHER})
try:
    d = json.loads(body)
except ValueError:
    d = {}
rep(code == 422 and d.get('message') == d.get('error') and bool(d.get('message')), 'an error answer carries its reason as "message" too', '%d %s' % (code, body[:90]))
code, body, _ = call('/api/actions/toll/JUPyiwrYJFskUPiHa7hkeR8VUtAeFoSYbKedZNsDvCN?usd=10', {'account': 'not-an-address'}, headers={'X-Forwarded-For': OTHER})
rep(code == 400 and '"message"' in body, 'a Blink refusal is a message a wallet can show', '%d %s' % (code, body[:90]))
code, _, _ = call('/api/ops/log', headers={'X-Forwarded-For': OTHER})
rep(code == 403, 'the operator log is refused to a visitor without the operator header', str(code))

# ---------- Finding 44: on a copy run locally, the person at the machine is the operator; a proxied visitor is not ----------
if not LIVE:
    fill('jup', '127.0.0.1', 300)
    code, body, _ = call('/api/swap/quote?side=buy&mint=JUPyiwrYJFskUPiHa7hkeR8VUtAeFoSYbKedZNsDvCN&pay=EPjFWdd5AufqSSqeM2qN1xzybapC8G4wEGGkZwyTDt1v&amount=%d' % random.randint(1000, 9999))
    rep(code != 429, 'a request made on the machine itself is not held to a visitor share', '%d %s' % (code, body[:80]))
    code, body, _ = call('/api/swap/quote?side=buy&mint=JUPyiwrYJFskUPiHa7hkeR8VUtAeFoSYbKedZNsDvCN&pay=EPjFWdd5AufqSSqeM2qN1xzybapC8G4wEGGkZwyTDt1v&amount=%d' % random.randint(1000, 9999), headers={'X-Forwarded-For': VISITOR})
    rep(code == 429, 'the same request through a proxy for a visitor past its share is refused', '%d %s' % (code, body[:80]))
    try:
        os.remove(os.path.join(DATA, 'limits', 'jup-%s.json' % hashlib.md5(b'127.0.0.1').hexdigest()))
    except OSError:
        pass

for b in ([] if LIVE else ['cg', 'jup', 'send', 'live', 'rpc']):
    try:
        os.remove(os.path.join(DATA, 'limits', '%s-%s.json' % (b, hashlib.md5(VISITOR.encode()).hexdigest())))
    except OSError:
        pass
print('\nSECURITY HTTP TOTAL PASS %d, FAIL %d' % (RESULTS.count(True), RESULTS.count(False)))
sys.exit(1 if RESULTS.count(False) else 0)
