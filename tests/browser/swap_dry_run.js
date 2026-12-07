// Web dry run with a brand new Tolltale wallet that holds no SOL: create it through the wallet sheet, quote a $1
// buy, press Sign and check the simulation stops it with a plain reason; then "Sign anyway" signs in the page and the
// relay must get Solana's refusal (no SOL), never a fake success. Then the ladder, and demo mode.
const puppeteer = require('puppeteer-core');
const CHROME = process.env.CHROME || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const BASE = (process.env.TT_BASE || 'http://127.0.0.1:8000').replace(/\/$/, '');
const OUT = process.env.OUT || require('os').tmpdir(); // screenshots never land in the repo
const JUP = 'JUPyiwrYJFskUPiHa7hkeR8VUtAeFoSYbKedZNsDvCN';
const wait = ms => new Promise(r => setTimeout(r, ms));
(async () => {
  const b = await puppeteer.launch({ executablePath: CHROME, headless: 'new', protocolTimeout: 300000 });
  const p = await b.newPage();
  const errs = [], sends = [], res = [];
  const ok = (pass, name, detail) => { res.push(pass); console.log((pass ? 'PASS ' : 'FAIL ') + name + ': ' + detail); };
  p.on('pageerror', e => errs.push(e.message));
  p.on('request', r => { if (r.url().includes('/api/tx/send')) sends.push(r.url()); });
  p.on('response', async r => { if (r.url().includes('/api/tx/send')) { try { sends.push('reply ' + r.status() + ' ' + (await r.text()).slice(0, 200)); } catch (e) {} } });
  await p.evaluateOnNewDocument(() => { try { localStorage.setItem('tt-theme', 'dark'); } catch (e) {} });
  await p.setViewport({ width: 1366, height: 900 });
  await p.goto(BASE + '/token/' + JUP, { waitUntil: 'domcontentloaded', timeout: 180000 });
  await p.waitForFunction(() => window.TT && TT.local && TT.openSheet, { timeout: 60000 });

  // 1. Create a Tolltale wallet through the sheet, as a person would.
  await p.evaluate(() => TT.openSheet());
  await p.waitForSelector('[data-local-create]', { timeout: 20000 });
  await p.click('[data-local-create]');
  await p.waitForSelector('[data-create] [data-ok]');
  await p.click('[data-create] [data-ok]');
  await p.click('[data-create] button[type=submit]');
  await p.waitForSelector('[data-done]', { timeout: 30000 });
  const addr = await p.$eval('.addr-box .mono', e => e.textContent.trim());
  await p.click('[data-done]');
  await wait(500);
  const connected = await p.evaluate(() => TT.wallet && TT.wallet.address);
  ok(connected === addr, 'create a Tolltale wallet in the page', addr.slice(0, 4) + '...' + addr.slice(-4) + (connected === addr ? ', connected' : ', not connected'));
  const bal = await p.evaluate(a => fetch('/api/wallet/' + a + '/holdings').then(r => r.status).catch(() => 0), addr);

  // 2. Quote $1 of JUP paid in SOL, then Sign: the simulation must stop it before the wallet signs.
  await p.waitForSelector('[data-trade] [data-in="amount"]', { timeout: 60000 });
  const solUsd = await p.evaluate(() => fetch('/api/prices?m=So11111111111111111111111111111111111111112').then(r => r.json()).then(d => d.prices['So11111111111111111111111111111111111111112']));
  await p.$eval('[data-trade] [data-in="amount"]', (e, v) => { e.value = v; }, (1 / solUsd).toFixed(6));
  await p.click('[data-quote-btn]');
  await p.waitForSelector('[data-trade-out] [data-sign]', { timeout: 90000 });
  const quote = await p.$eval('[data-trade-out]', e => e.innerText.replace(/\s+/g, ' ').slice(0, 220));
  ok(true, 'quote in the swap panel', quote);
  await wait(800);
  await p.click('[data-trade-out] [data-sign]');
  await p.waitForFunction(() => document.querySelector('[data-trade-out] [data-sim]') || [].some.call(document.querySelectorAll('.toast'), t => /Jupiter|busy|limit|Connect/i.test(t.textContent)), { timeout: 120000 }).catch(() => {});
  console.log('  after Sign: button=' + await p.$eval('[data-trade-out]', e => { const b = e.querySelector('[data-sign]'); return b ? b.textContent : 'gone'; }) + ' | toasts=' + JSON.stringify(await p.$$eval('.toast', t => t.map(x => x.textContent))));
  await p.waitForSelector('[data-trade-out] [data-sim]', { timeout: 5000 });
  const sim = await p.$eval('[data-trade-out] [data-sim]', e => ({ cls: e.className, text: e.innerText.replace(/\s+/g, ' ') }));
  ok(/fail/.test(sim.cls) && /no SOL/.test(sim.text) && sends.length === 0, 'Sign with an empty wallet is stopped by the simulation', sim.text + ' | sends so far: ' + sends.length);
  const box = await p.$('[data-trade-out]');
  await box.screenshot({ path: OUT + '/dry-empty-wallet.png' });

  // 3. "Sign anyway": the page signs with the new key; Solana must refuse it for lack of SOL, and the page must say so.
  const nToast = await p.$$eval('.toast', t => t.length);
  await wait(800);
  await p.click('[data-sim-anyway]');
  await p.waitForFunction(n => document.querySelectorAll('.toast').length > n, { timeout: 90000 }, nToast);
  const toast = await p.$$eval('.toast', t => t[t.length - 1].innerText.replace(/\s+/g, ' '));
  const reply = sends.filter(s => s.startsWith('reply'))[0] || 'no reply';
  ok(/no SOL/.test(toast) && reply.startsWith('reply 422'), 'Sign anyway: signed in the page, refused by Solana with the reason shown', 'toast: "' + toast + '" | relay ' + reply.slice(0, 160));
  const pending = await p.$('[data-confirm]');
  ok(!pending, 'no "Sent, waiting for Solana" for a refused send', pending ? 'page shows a pending send' : 'none shown');

  // 4. Ladder: plan 2 rungs, then Place on an empty wallet: the simulation stops it.
  await p.$eval('[data-ladder] [data-in="tokens"]', e => { e.value = '74'; });
  await p.select('[data-ladder] [data-in="n"]', '2');
  await p.$eval('[data-ladder] [data-in="from"]', e => { e.value = '10'; });
  await p.$eval('[data-ladder] [data-in="to"]', e => { e.value = '30'; });
  await p.$eval('[data-ladder]', f => f.requestSubmit());
  await p.waitForSelector('[data-ladder-out] [data-place]', { timeout: 90000 });
  const rungs = await p.$$eval('[data-ladder-out] tbody tr', trs => trs.map(t => t.innerText.replace(/\s+/g, ' ')));
  ok(rungs.length === 2, 'ladder plan in the page', rungs.join(' || '));
  await wait(800);
  await p.click('[data-ladder-out] [data-place]');
  await p.waitForSelector('[data-ladder-out] [data-sim]', { timeout: 90000 });
  const lsim = await p.$eval('[data-ladder-out] [data-sim]', e => ({ cls: e.className, text: e.innerText.replace(/\s+/g, ' ') }));
  ok(/fail/.test(lsim.cls) && /no SOL/.test(lsim.text), 'ladder Place with an empty wallet is stopped by the simulation', lsim.text);

  // 5. Demo mode: the same quote fills against test balances, nothing signed.
  const before = sends.length;
  await p.evaluate(() => TT.demo.setOn(true));
  await wait(400);
  await p.click('[data-quote-btn]');
  await p.waitForSelector('[data-trade-out] [data-demo-swap]', { timeout: 90000 });
  await wait(800);
  await p.click('[data-trade-out] [data-demo-swap]');
  await p.waitForSelector('[data-trade-out] .sim.ok', { timeout: 20000 });
  const demo = await p.$eval('[data-trade-out] .sim.ok', e => e.innerText.replace(/\s+/g, ' '));
  ok(sends.length === before, 'demo swap fills with test money, nothing sent', demo);

  ok(errs.length === 0, 'page errors', errs.length ? errs.join(' | ') : 'none');
  console.log('\nUI TOTAL PASS ' + res.filter(Boolean).length + ', FAIL ' + res.filter(x => !x).length);
  await b.close();
})().catch(e => { console.log('CRASH', e.message); process.exit(1); });
