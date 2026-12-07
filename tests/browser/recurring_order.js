// Recurring order from the planner, with a new empty Tolltale wallet: the order must be simulated on Solana and
// stopped with a plain reason before any signing.
const puppeteer = require('puppeteer-core');
const CHROME = process.env.CHROME || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const BASE = (process.env.TT_BASE || 'http://127.0.0.1:8000').replace(/\/$/, '');
const OUT = process.env.OUT || require('os').tmpdir(); // screenshots never land in the repo
const JUP = 'JUPyiwrYJFskUPiHa7hkeR8VUtAeFoSYbKedZNsDvCN';
const wait = ms => new Promise(r => setTimeout(r, ms));
(async () => {
  const b = await puppeteer.launch({ executablePath: CHROME, headless: 'new', protocolTimeout: 300000 });
  const p = await b.newPage();
  const errs = [], calls = [], res = [];
  const ok = (pass, name, detail) => { res.push(pass); console.log((pass ? 'PASS ' : 'FAIL ') + name + ': ' + detail); };
  p.on('pageerror', e => errs.push(e.message));
  p.on('response', r => { const u = r.url(); if (/\/api\/(plan\/order|swap\/simulate|tx\/send)/.test(u)) calls.push(r.status() + ' ' + u.replace(BASE, '')); });
  await p.setViewport({ width: 1366, height: 900 });
  await p.goto(BASE + '/token/' + JUP, { waitUntil: 'domcontentloaded', timeout: 180000 });
  await p.waitForFunction(() => window.TT && TT.local, { timeout: 60000 });
  await p.evaluate(() => TT.local.create(''));
  await wait(800);
  await p.waitForSelector('[data-unwind] [data-in="usd"]', { timeout: 60000 });
  await p.$eval('[data-unwind] [data-in="usd"]', e => { e.value = '1000000'; });
  await p.$eval('[data-unwind] [data-in="maxLoss"]', e => { e.value = '0.5'; });
  await p.$eval('[data-unwind]', f => f.requestSubmit());
  await p.waitForSelector('[data-unwind-out] [data-plan-order]', { timeout: 150000 });
  const label = await p.$eval('[data-unwind-out] [data-plan-order]', e => e.textContent);
  ok(true, 'planner offers a recurring order', label);
  await wait(800);
  await p.click('[data-unwind-out] [data-plan-order]');
  await p.waitForFunction(() => document.querySelector('[data-unwind-out] [data-sim]') || [].some.call(document.querySelectorAll('.toast'), t => t.classList.contains('err')), { timeout: 120000 });
  const sim = await p.evaluate(() => { const s = document.querySelector('[data-unwind-out] [data-sim]'); return s ? { cls: s.className, text: s.innerText.replace(/\s+/g, ' ') } : null; });
  ok(!!sim && /fail/.test(sim.cls), 'recurring order simulated before signing, stopped with a reason', sim ? sim.text : 'no simulation box: ' + (await p.$$eval('.toast', t => t.map(x => x.textContent).join(' | '))));
  ok(!calls.some(c => c.includes('/api/tx/send')), 'nothing signed or sent', calls.join(' -> '));
  ok(errs.length === 0, 'page errors', errs.length ? errs.join(' | ') : 'none');
  console.log('\nPLAN UI TOTAL PASS ' + res.filter(Boolean).length + ', FAIL ' + res.filter(x => !x).length);
  await b.close();
})().catch(e => { console.log('CRASH', e.message); process.exit(1); });
