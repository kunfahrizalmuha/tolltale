// Pool deposits tab with a wallet that has real positions: from the wallet page, the tab opens the LP desk,
// which reads every position and shows it. Screenshots at 1440 and 375.
const puppeteer = require('puppeteer-core');
const CHROME = process.env.CHROME || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const BASE = (process.env.TT_BASE || 'http://127.0.0.1:8000').replace(/\/$/, '');
const OUT = process.env.OUT || require('os').tmpdir(); // screenshots never land in the repo
const fs = require('fs');
const W = process.argv[2] || 'Hmv2kTAbwV9gNafx2L1aDHmUmP339KjasaVrFNujEBkJ'; // holds Orca and Raydium positions
const wait = ms => new Promise(r => setTimeout(r, ms));
(async () => {
  const b = await puppeteer.launch({ executablePath: CHROME, headless: 'new', protocolTimeout: 300000 });
  const res = [];
  const ok = (pass, name, detail) => { res.push(pass); console.log((pass ? 'PASS ' : 'FAIL ') + name + ': ' + detail); };
  const p = await b.newPage();
  const errs = [];
  p.on('pageerror', e => errs.push(e.message));
  let api = null;
  p.on('response', async q => { if (/\/api\/wallet\/[^/]+\/lp$/.test(q.url())) { try { api = { status: q.status(), body: await q.json() }; } catch (e) {} } });
  await p.setViewport({ width: 1440, height: 900 });
  await p.goto(BASE + '/wallet/' + W, { waitUntil: 'domcontentloaded', timeout: 180000 });
  await Promise.all([p.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 180000 }), p.click('nav.w-tabs a[href*="/lp?w="]')]);
  ok(/\/lp\?w=/.test(p.url()) && p.url().endsWith('#positions'), 'tab opens the LP desk at the positions', p.url().replace(BASE, ''));
  await p.waitForFunction(() => { const o = document.querySelector('[data-lpp-out]'); return o && !o.querySelector('.loading-note') && !o.querySelector('.skel-lines'); }, { timeout: 200000 });
  await wait(800);
  const input = await p.$eval('[data-lpp] [data-in="w"]', e => e.value);
  ok(input === W, 'wallet filled in', input);
  const n = api && api.body.positions ? api.body.positions.filter(x => x.liquidity > 0).length : -1;
  const rows = await p.$$eval('[data-lpp-out] tbody tr', r => r.length);
  ok(api && api.status === 200 && n > 0, 'positions read from Solana', n + ' positions, api ' + (api && api.status));
  ok(rows >= n, 'every open position shown', rows + ' rows for ' + n + ' open positions');
  const cards = await p.$eval('[data-lpp-cards]', e => (e.hidden ? 'hidden' : e.innerText.replace(/\s+/g, ' ')));
  ok(cards !== 'hidden', 'summary cards', cards);
  const table = await p.$eval('[data-lpp-out]', e => e.innerText.replace(/\s+/g, ' ').slice(0, 700));
  console.log('TABLE: ' + table);
  fs.writeFileSync(OUT + '/lp-api.json', JSON.stringify(api ? api.body : null));
  const el = await p.$('#positions');
  await el.screenshot({ path: OUT + '/lp-1440.png' });
  await p.setViewport({ width: 375, height: 812, isMobile: true, hasTouch: true });
  await wait(700);
  const over = await p.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
  ok(over <= 0, 'no sideways scroll at 375px', 'overflow ' + over + 'px');
  const el2 = await p.$('#positions');
  await el2.screenshot({ path: OUT + '/lp-375.png' });
  ok(errs.length === 0, 'page errors', errs.length ? errs.join(' | ') : 'none');
  console.log('\nLP TAB TOTAL PASS ' + res.filter(Boolean).length + ', FAIL ' + res.filter(x => !x).length);
  await b.close();
})().catch(e => { console.log('CRASH', e.message); process.exit(1); });
