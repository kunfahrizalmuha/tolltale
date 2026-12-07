// Usage: TT_BASE=<a Tolltale copy with SOLANA_RPC_URL=https://api.devnet.solana.com> DEVNET_KEY_FILE=<a devnet test key> node tests/browser/devnet_send.js
// The key file holds a devnet-only secret key (base58). Keep it out of the repo.
// A transaction that really lands, on Solana devnet: a Tolltale wallet made in the page gets free devnet SOL from the
// faucet, signs a SOL transfer with the page's own signer (assets/js/account.js), sends it through Tolltale's relay
// (POST /api/tx/send) and reads it back through Tolltale's status endpoint (GET /api/tx/{sig}).
// Run it against a Tolltale copy whose SOLANA_RPC_URL is set to devnet, with its own empty data folder.
const puppeteer = require('puppeteer-core');
const CHROME = process.env.CHROME || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const BASE = (process.env.TT_BASE || 'http://127.0.0.1:8000').replace(/\/$/, '');
const OUT = process.env.OUT || require('os').tmpdir(); // screenshots never land in the repo
const crypto = require('crypto');
const APP = BASE; // a Tolltale copy whose SOLANA_RPC_URL points at devnet
const DEV = 'https://api.devnet.solana.com';
const wait = ms => new Promise(r => setTimeout(r, ms));
const res = [];
const ok = (pass, name, detail) => { res.push(pass); console.log((pass ? 'PASS ' : 'FAIL ') + name + ': ' + detail); };

const AL = '123456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';
function b58enc(buf) {
  let n = BigInt('0x' + (Buffer.from(buf).toString('hex') || '0')), s = '';
  while (n > 0n) { s = AL[Number(n % 58n)] + s; n /= 58n; }
  for (const b of buf) { if (b === 0) s = '1' + s; else break; }
  return s;
}
function b58dec(str) {
  let n = 0n;
  for (const c of str) n = n * 58n + BigInt(AL.indexOf(c));
  let hex = n.toString(16); if (hex.length % 2) hex = '0' + hex;
  const body = n === 0n ? Buffer.alloc(0) : Buffer.from(hex, 'hex');
  let z = 0; for (const c of str) { if (c === '1') z++; else break; }
  const out = Buffer.concat([Buffer.alloc(z), body]);
  return out.length < 32 ? Buffer.concat([Buffer.alloc(32 - out.length), out]) : out;
}
async function rpc(method, params) {
  const r = await fetch(DEV, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ jsonrpc: '2.0', id: 1, method, params }) });
  return r.json();
}
function newAddress() {
  const { publicKey } = crypto.generateKeyPairSync('ed25519');
  return b58enc(publicKey.export({ format: 'der', type: 'spki' }).subarray(-32));
}
// A legacy transaction with one System Program transfer, its signature slot left empty for the wallet.
function transferTx(from, to, lamports, blockhash) {
  const data = Buffer.alloc(12); data.writeUInt32LE(2, 0); data.writeBigUInt64LE(BigInt(lamports), 4);
  const msg = Buffer.concat([
    Buffer.from([1, 0, 1]), Buffer.from([3]), b58dec(from), b58dec(to), Buffer.alloc(32),
    b58dec(blockhash), Buffer.from([1]), Buffer.from([2, 2, 0, 1, data.length]), data,
  ]);
  return Buffer.concat([Buffer.from([1]), Buffer.alloc(64), msg]).toString('base64');
}

(async () => {
  const b = await puppeteer.launch({ executablePath: CHROME, headless: 'new', protocolTimeout: 300000 });
  const p = await b.newPage();
  const errs = [];
  p.on('pageerror', e => errs.push(e.message));
  await p.goto(APP + '/profile', { waitUntil: 'domcontentloaded', timeout: 120000 });
  await p.waitForFunction(() => window.TT && TT.local, { timeout: 60000 });

  // 1. The devnet test wallet, restored into the page from its secret key (devnet only, worthless on mainnet).
  const sk = require('fs').readFileSync(process.env.DEVNET_KEY_FILE, 'utf8').trim();
  const addr = await p.evaluate(k => TT.local.restore(k, '').then(r => r.address), sk);
  ok(/^[1-9A-HJ-NP-Za-km-z]{32,44}$/.test(addr), 'Tolltale wallet restored in the page', addr);

  // 2. It needs devnet SOL first (faucet.solana.com or a devnet wallet); the RPC faucet is closed.
  const bal = (await rpc('getBalance', [addr, { commitment: 'confirmed' }])).result.value;
  ok(bal > 0, 'devnet balance', (bal / 1e9) + ' SOL (devnet, free test money)');
  if (!bal) { console.log('Send devnet SOL to ' + addr + ' and run again.'); await b.close(); return; }

  // 3. Sign a transfer with the page's signer and send it through Tolltale's relay.
  const to = newAddress();
  const lamports = 10000000; // 0.01 devnet SOL
  const bh = (await rpc('getLatestBlockhash', [{ commitment: 'confirmed' }])).result.value.blockhash;
  const tx = transferTx(addr, to, lamports, bh);
  const sent = await p.evaluate(t => TT.local.signAndSend(t).then(sig => ({ sig })).catch(e => ({ err: e.message })), tx);
  ok(!!sent.sig, 'signed in the page, sent through POST /api/tx/send', sent.sig || sent.err);
  if (!sent.sig) { await b.close(); return; }

  // 4. Read it back through Tolltale's status endpoint until it is confirmed.
  let st = null;
  for (let i = 0; i < 40; i++) {
    await wait(1500);
    st = await p.evaluate((s, w) => fetch('/api/tx/' + s + '?wallet=' + w).then(r => r.json()), sent.sig, addr);
    if (st.state === 'confirmed' || st.state === 'finalized' || st.state === 'failed') break;
  }
  const solMove = st.changes ? st.changes.SOL : null;
  const expect = -(lamports / 1e9) - (st.feeSol || 0);
  ok((st.state === 'confirmed' || st.state === 'finalized') && Math.abs(solMove - expect) < 1e-9, 'GET /api/tx/{sig} reads it back',
    st.state + ', wallet SOL change ' + solMove + ' (0.01 sent + fee ' + st.feeSol + '), slot ' + st.slot);
  const got = (await rpc('getBalance', [to, { commitment: 'confirmed' }])).result.value;
  ok(got === lamports, 'recipient received it (checked on devnet directly)', (got / 1e9) + ' SOL at ' + to.slice(0, 4) + '...' + to.slice(-4));
  const tr = await rpc('getTransaction', [sent.sig, { commitment: 'confirmed', maxSupportedTransactionVersion: 0 }]);
  ok(tr.result && tr.result.meta.err === null, 'on chain: transaction succeeded', 'https://explorer.solana.com/tx/' + sent.sig + '?cluster=devnet');

  // 5. Sending the same signed transaction again must not be reported as a new success.
  const again = await p.evaluate(t => TT.local.signAndSend(t).then(sig => ({ sig })).catch(e => ({ err: e.message })), tx);
  ok(!!again.err || again.sig === sent.sig, 'same transaction twice is not a second payment', again.err || ('same signature ' + again.sig.slice(0, 8) + '...'));

  // 6. More than the wallet holds: Solana refuses it, the relay says why.
  const bh2 = (await rpc('getLatestBlockhash', [{ commitment: 'confirmed' }])).result.value.blockhash;
  const big = transferTx(addr, to, bal * 5, bh2);
  const r6 = await p.evaluate(t => TT.local.signAndSend(t).then(sig => ({ sig })).catch(e => ({ err: e.message })), big);
  ok(!!r6.err, 'sending more SOL than the wallet holds is refused with a reason', r6.err || 'it was sent: ' + r6.sig);

  ok(errs.length === 0, 'page errors', errs.length ? errs.join(' | ') : 'none');
  console.log('\nDEVNET TOTAL PASS ' + res.filter(Boolean).length + ', FAIL ' + res.filter(x => !x).length);
  await b.close();
})().catch(e => { console.log('CRASH', e.message); process.exit(1); });
