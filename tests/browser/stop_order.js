// Web dry run of the on-chain stop order with a new, empty Tolltale wallet: plan, Place on Jupiter, sign in to
// Jupiter with a signed message, vault, deposit, and the deposit's simulation must stop it before any signing.
const puppeteer = require('puppeteer-core');
const CHROME = process.env.CHROME || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const BASE = (process.env.TT_BASE || 'http://127.0.0.1:8000').replace(/\/$/, '');
const OUT = process.env.OUT || require('os').tmpdir(); // screenshots never land in the repo
const JUP = 'JUPyiwrYJFskUPiHa7hkeR8VUtAeFoSYbKedZNsDvCN';
const wait = ms => new Promise(r => setTimeout(r, ms));
(async () => {
  const b = await puppeteer.launch({ executablePath: CHROME, headless: 'new', protocolTimeout: 300000 });
  const p = await b.newPage();
  const errs = [], calls = [];
  const res = [];
  const ok = (pass, name, detail) => { res.push(pass); console.log((pass ? 'PASS ' : 'FAIL ') + name + ': ' + detail); };
  p.on('pageerror', e => errs.push(e.message));
  p.on('response', r => { const u = r.url(); if (u.includes('/api/trigger2/') || u.includes('/api/swap/simulate') || u.includes('/api/tx/send')) calls.push(r.status() + ' ' + u.replace(BASE, '').split('?')[0]); });
  await p.setViewport({ width: 1366, height: 900 });
  await p.goto(BASE + '/token/' + JUP, { waitUntil: 'domcontentloaded', timeout: 180000 });
  await p.waitForFunction(() => window.TT && TT.local, { timeout: 60000 });
  const addr = await p.evaluate(() => TT.local.create('').then(r => r.address));
  await wait(800);
  ok(await p.evaluate(() => !!TT.wallet.address), 'empty Tolltale wallet connected', addr.slice(0, 4) + '...' + addr.slice(-4));

  await p.waitForSelector('[data-stop] [data-in="usd"]', { timeout: 60000 });
  await p.$eval('[data-stop] [data-in="usd"]', e => { e.value = '100'; });
  await p.$eval('[data-stop]', f => f.requestSubmit());
  await p.waitForSelector('[data-stop-out] [data-stop-place]', { timeout: 120000 });
  const plan = await p.$eval('[data-stop-out] .slip-lines', e => e.innerText.replace(/\s+/g, ' ').slice(0, 200));
  ok(true, 'stop plan with a Place on Jupiter button', plan);
  await wait(800);
  await p.click('[data-stop-out] [data-stop-place]');
  await p.waitForFunction(() => document.querySelector('[data-stop-out] [data-sim]') || [].some.call(document.querySelectorAll('.toast'), t => t.classList.contains('err')), { timeout: 120000 });
  const sim = await p.evaluate(() => { const s = document.querySelector('[data-stop-out] [data-sim]'); return s ? { cls: s.className, text: s.innerText.replace(/\s+/g, ' ') } : null; });
  const toast = await p.$$eval('.toast.err', t => t.map(x => x.textContent));
  ok(!!sim && /fail/.test(sim.cls) && /no SOL/.test(sim.text), 'deposit simulated before signing, stopped with a plain reason', sim ? sim.text : 'no simulation box; error toast: ' + toast.join(' | '));
  ok(!calls.some(c => c.includes('/orders/price') || c.includes('/api/tx/send')), 'nothing signed or sent', calls.join(' -> '));
  await p.$eval('[data-stop-out]', e => e.scrollIntoView());
  await (await p.$('[data-stop-out]')).screenshot({ path: OUT + '/dry-stop.png' });
  ok(errs.length === 0, 'page errors', errs.length ? errs.join(' | ') : 'none');
  console.log('\nSTOP UI TOTAL PASS ' + res.filter(Boolean).length + ', FAIL ' + res.filter(x => !x).length);
  await b.close();
})().catch(e => { console.log('CRASH', e.message); process.exit(1); });
