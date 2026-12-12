// What a trader sees when a wallet or a key goes wrong, in a real browser, with nothing sent to mainnet:
//  - wallet errors in plain words (a decline, Phantom's bare "Unexpected error", an expired blockhash);
//  - a wallet that fails to send: Tolltale checks that nothing from the wallet landed, asks before it sends through
//    its own relay, and the relay's answer is shown (a fake wallet stands in; its transaction is not a real one);
//  - restoring a Tolltale wallet: an address, a recovery phrase, a broken file and a key whose halves differ are each
//    refused with what they are, and a real key restores.
//   TT_BASE=http://127.0.0.1:8117 node tests/browser/wallet_errors.js
const puppeteer = require('puppeteer-core');
const crypto = require('crypto');
const CHROME = process.env.CHROME || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const BASE = (process.env.TT_BASE || 'http://127.0.0.1:8000').replace(/\/$/, '');
const res = [];
const ok = (pass, name, detail) => { res.push(pass); console.log((pass ? 'PASS ' : 'FAIL ') + name + ': ' + detail); };

const AL = '123456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';
function b58(buf) {
  let n = BigInt('0x' + (Buffer.from(buf).toString('hex') || '0')), s = '';
  while (n > 0n) { s = AL[Number(n % 58n)] + s; n /= 58n; }
  for (const x of buf) { if (x === 0) s = '1' + s; else break; }
  return s;
}

(async () => {
  const b = await puppeteer.launch({ executablePath: CHROME, headless: 'new', protocolTimeout: 120000 });
  const p = await b.newPage();
  const dialogs = [];
  p.on('dialog', d => { dialogs.push(d.message()); d.accept(); });
  const errors = [];
  p.on('pageerror', e => errors.push(e.message));
  await p.goto(BASE + '/profile', { waitUntil: 'domcontentloaded', timeout: 120000 });
  await p.waitForFunction(() => window.TT && TT.walletError && TT.local, { timeout: 60000 });

  // 1. Wallet errors in plain words.
  const words = await p.evaluate(() => [
    TT.walletError({ code: 4001, message: 'User rejected the request.' }),
    TT.walletError({ code: -32603, message: 'Unexpected error' }),
    TT.walletError(new Error('Blockhash not found')),
  ]);
  ok(/declined/.test(words[0]) && /Nothing was sent/.test(words[0]), 'a decline in the wallet is said as one', words[0]);
  ok(/error of its own/.test(words[1]) && /Unexpected error/.test(words[1]), 'Phantom\'s bare "Unexpected error" is named as the wallet\'s', words[1]);
  ok(/expired/.test(words[2]) && /fresh quote/.test(words[2]), 'an expired transaction says to get a fresh quote', words[2]);

  // 2. A wallet that fails to send: check, ask, then send through the relay.
  const empty = b58(crypto.randomBytes(32)); // an address with no history, so nothing "landed" in the meantime
  const flow = await p.evaluate(addr => {
    const calls = [];
    const fake = {
      name: 'Fake wallet',
      features: {
        'solana:signAndSendTransaction': { signAndSendTransaction: () => Promise.reject(Object.assign(new Error('Unexpected error'), { code: -32603 })) },
        'solana:signTransaction': { signTransaction: (x) => { calls.push('signTransaction'); return Promise.resolve([{ signedTransaction: x.transaction }]); } },
      },
    };
    TT.wallet = { address: addr, account: { address: addr }, w: fake };
    const tx = btoa(String.fromCharCode.apply(null, new Uint8Array(200)));
    return TT.signAndSend(tx).then(sig => ({ sig, calls }), e => ({ err: e.message, calls }));
  }, empty);
  ok(dialogs.length === 1 && /Send it through Tolltale/.test(dialogs[0]) && /Nothing from this wallet has landed/.test(dialogs[0]),
    'after a wallet fails to send, Tolltale checks the wallet and asks before it sends', (dialogs[0] || 'no question asked').slice(0, 110));
  ok(flow.calls.join() === 'signTransaction' && !!flow.err && /not readable|not signed|Solana refused/.test(flow.err),
    'then the wallet signs once more and the relay\'s own answer is shown', (flow.err || flow.sig || '').slice(0, 110));

  // 3. Restoring a Tolltale wallet.
  const kp = crypto.generateKeyPairSync('ed25519');
  const seed = kp.privateKey.export({ format: 'der', type: 'pkcs8' }).slice(-32);
  const pub = kp.publicKey.export({ format: 'der', type: 'spki' }).slice(-32);
  const good = b58(Buffer.concat([seed, pub]));
  const wrongHalves = JSON.stringify(Array.from(Buffer.concat([seed, crypto.randomBytes(32)])));
  const tries = await p.evaluate((addr, wrong, key) => {
    const t = s => TT.local.restore(s, '').then(r => 'restored ' + r.address, e => e.message);
    return Promise.all([
      t(addr),
      t('abandon ability able about above absent absorb abstract absurd abuse access accident'),
      t('[1, 2, 3'),
      t(wrong),
      t(key),
    ]);
  }, empty, wrongHalves, good);
  ok(/wallet address, not a secret key/.test(tries[0]), 'a wallet address pasted as a key is refused (it would make a wallet anyone can sign for)', tries[0]);
  ok(/recovery phrase/.test(tries[1]), 'a recovery phrase is refused with where to find the private key', tries[1].slice(0, 90));
  ok(/not a Solana key backup/.test(tries[2]) && !/Unexpected/.test(tries[2]), 'a broken backup file says so, not "Unexpected token"', tries[2]);
  ok(/damaged/.test(tries[3]), 'a key whose two halves do not belong together is refused', tries[3].slice(0, 90));
  ok(tries[4] === 'restored ' + b58(pub), 'a real key restores to its own address', tries[4]);

  // 4. Importing a file that is not a Tolltale export says which file to pick, not "Unexpected token".
  const os = require('os'), fs = require('fs'), path = require('path');
  const junk = path.join(process.env.OUT || os.tmpdir(), 'not-a-profile.json');
  fs.writeFileSync(junk, 'hello, this is not JSON');
  await p.goto(BASE + '/profile', { waitUntil: 'domcontentloaded', timeout: 120000 });
  await p.waitForSelector('[data-pimport]', { timeout: 60000 });
  await (await p.$('[data-pimport]')).uploadFile(junk);
  await p.waitForFunction(() => /Tolltale export/.test(document.querySelector('.toasts') ? document.querySelector('.toasts').innerText : ''), { timeout: 10000 }).catch(() => {});
  const toast = await p.evaluate(() => (document.querySelector('.toasts') || {}).innerText || '');
  fs.unlinkSync(junk);
  ok(/not a Tolltale export file/.test(toast) && !/Unexpected/.test(toast), 'importing a file that is not an export says so', toast.trim().slice(0, 100));

  ok(errors.length === 0, 'page errors', errors.length ? errors.join(' | ').slice(0, 200) : 'none');
  console.log('\nWALLET ERRORS TOTAL PASS ' + res.filter(Boolean).length + ', FAIL ' + res.filter(x => !x).length);
  await b.close();
  process.exit(res.every(Boolean) ? 0 : 1);
})().catch(e => { console.log('CRASH', e.message); process.exit(1); });
