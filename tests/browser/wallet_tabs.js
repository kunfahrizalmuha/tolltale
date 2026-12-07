// Wallet page tabs match the bot: five tabs in the bot's order, each one lands on its section or desk,
// and the Daily risk desk measures the wallet the way the bot does.
const puppeteer = require('puppeteer-core');
const CHROME = process.env.CHROME || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const BASE = (process.env.TT_BASE || 'http://127.0.0.1:8000').replace(/\/$/, '');
const OUT = process.env.OUT || require('os').tmpdir(); // screenshots never land in the repo
const fs = require('fs');
const W = process.argv[2] || 'Am8MAEorCMAKxphqjAz3Ff59NEwPm4W2eS3DQLi2B4hg'; // holds dozens of tokens
const wait = ms => new Promise(r => setTimeout(r, ms));
(async () => {
  const b = await puppeteer.launch({ executablePath: CHROME, headless: 'new', protocolTimeout: 300000 });
  const res = [];
  const ok = (pass, name, detail) => { res.push(pass); console.log((pass ? 'PASS ' : 'FAIL ') + name + ': ' + detail); };
  const p = await b.newPage();
  const errs = [];
  p.on('pageerror', e => errs.push(e.message));
  await p.setViewport({ width: 1440, height: 900 });
  await p.goto(BASE + '/wallet/' + W, { waitUntil: 'domcontentloaded', timeout: 180000 });
  const tabs = await p.$$eval('nav.w-tabs a', a => a.map(x => ({ t: x.textContent.trim(), h: x.getAttribute('href') })));
  const want = ['Holdings', 'Trade costs', 'Profit', 'Pool deposits', 'Daily risk'];
  ok(JSON.stringify(tabs.map(x => x.t)) === JSON.stringify(want), 'five tabs in the bot order', tabs.map(x => x.t).join(' | '));
  for (const t of tabs.filter(x => x.h.startsWith('#'))) {
    const exists = await p.$(t.h);
    ok(!!exists, 'tab ' + t.t + ' has its section', t.h);
  }
  // Wait for holdings, exit PnL and the cost slip to render.
  await p.waitForFunction(() => !document.querySelector('[data-hold-body] .skel-row') && document.querySelector('[data-exit-value] .slip, [data-exit-value] .err, [data-exit-value] p'), { timeout: 150000 });
  await p.waitForFunction(() => { const x = document.querySelector('[data-xpnl]'); return x && !x.querySelector('.skel-lines'); }, { timeout: 150000 });
  await p.waitForFunction(() => document.querySelector('[data-audit-slip] .slip-total, [data-audit-slip] .err, [data-audit-slip] .muted'), { timeout: 200000 }).catch(() => {});
  const words = await p.evaluate(() => document.querySelector('.wrap').innerText);
  const old = ['Exit PnL\n', 'Paper PnL', 'Toll paid', 'Holdings at exit price', 'Every audited fill', 'Wallet value at market prices'];
  const left = old.filter(w => words.includes(w));
  ok(left.length === 0, 'no old labels left on the page', left.length ? left.join(', ') : 'none');
  const fresh = ['Cash if it sold everything now', 'What its trades really cost', 'What this wallet holds', 'Profit if it sold now', 'Cash if it sold now'];
  const miss = fresh.filter(w => !words.includes(w));
  ok(miss.length === 0, 'bot words on the page', miss.length ? 'missing ' + miss.join(', ') : fresh.length + ' found');
  await p.click('nav.w-tabs a[href="#profit"]');
  await wait(700);
  const top = await p.$eval('#profit', e => Math.round(e.getBoundingClientRect().top));
  ok(top >= 0 && top < 160, 'Profit tab scrolls to its section', 'section top at ' + top + 'px');
  await p.evaluate(() => window.scrollTo(0, 0));
  await p.screenshot({ path: OUT + '/wtabs-1440.png' });
  await p.setViewport({ width: 375, height: 812, isMobile: true, hasTouch: true });
  await wait(600);
  const over = await p.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
  ok(over <= 0, 'no sideways scroll at 375px', 'overflow ' + over + 'px');
  await p.screenshot({ path: OUT + '/wtabs-375.png' });
  ok(errs.length === 0, 'wallet page errors', errs.length ? errs.join(' | ') : 'none');

  // Daily risk tab: the risk desk reads the wallet and measures it at once, as the bot does.
  const r = await b.newPage();
  const rerrs = [];
  r.on('pageerror', e => rerrs.push(e.message));
  let riskBody = null, riskReq = null;
  r.on('request', q => { if (q.url().endsWith('/api/risk')) riskReq = q.postData(); });
  r.on('response', async q => { if (q.url().endsWith('/api/risk')) { try { riskBody = await q.json(); } catch (e) {} } });
  await r.setViewport({ width: 1440, height: 900 });
  await r.goto(BASE + tabs[4].h, { waitUntil: 'domcontentloaded', timeout: 180000 });
  await r.waitForFunction(() => { const c = document.querySelector('[data-rcards]'); const e = document.querySelector('[data-rpos] .err, [data-rlist] .err'); return (c && !c.hidden) || e; }, { timeout: 240000 }).catch(() => {});
  const sel = await r.$eval('[data-rsrc] [aria-checked="true"]', e => e.textContent);
  ok(sel === 'From a wallet', 'risk desk opens on the wallet source', sel);
  ok(!!riskBody && riskBody.found, 'risk measured straight away', riskBody ? 'VaR95 ' + riskBody.var95 + ', VaR99 ' + riskBody.var99 + ', value ' + riskBody.valueUsd + ', leftOut ' + riskBody.leftOut : 'no answer');
  ok(!!riskReq && JSON.parse(riskReq).fit === true, 'sent with fit, like the bot', riskReq ? JSON.parse(riskReq).positions.length + ' positions' : 'no request');
  fs.writeFileSync(OUT + '/wtabs-risk.json', JSON.stringify({ req: riskReq ? JSON.parse(riskReq) : null, res: riskBody }));
  ok(rerrs.length === 0, 'risk page errors', rerrs.length ? rerrs.join(' | ') : 'none');

  // Pool deposits tab: the LP desk reads the wallet's positions.
  const l = await b.newPage();
  await l.setViewport({ width: 1440, height: 900 });
  let lpStatus = null;
  l.on('response', q => { if (/\/api\/wallet\/[^/]+\/lp$/.test(q.url())) lpStatus = q.status(); });
  await l.goto(BASE + tabs[3].h, { waitUntil: 'domcontentloaded', timeout: 180000 });
  await l.waitForFunction(() => { const o = document.querySelector('[data-lpp-out]'); return o && !o.querySelector('.loading-note'); }, { timeout: 150000 }).catch(() => {});
  const h = await l.$eval('#lpp-h', e => e.textContent.trim());
  const outTxt = await l.$eval('[data-lpp-out]', e => e.innerText.slice(0, 120).replace(/\s+/g, ' '));
  ok(h.startsWith('Pool deposits (LP positions)') && lpStatus === 200, 'Pool deposits tab opens the wallet on the LP desk', h + '; api ' + lpStatus + '; ' + outTxt);
  console.log('\nWALLET TABS TOTAL PASS ' + res.filter(Boolean).length + ', FAIL ' + res.filter(x => !x).length);
  await b.close();
})().catch(e => { console.log('CRASH', e.message); process.exit(1); });
