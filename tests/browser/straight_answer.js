// The straight answer on the home page: a typed custom amount, the quick amount buttons, the out-of-range message; and the
// token page's answer follows the size picked there.
const puppeteer = require('puppeteer-core');
const CHROME = process.env.CHROME || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const BASE = (process.env.TT_BASE || 'http://127.0.0.1:8000').replace(/\/$/, '');
const OUT = process.env.OUT || require('os').tmpdir(); // screenshots never land in the repo
const wait = ms => new Promise(r => setTimeout(r, ms));
const res = [];
const ok = (pass, name, detail) => { res.push(pass); console.log((pass ? 'PASS ' : 'FAIL ') + name + ': ' + detail); };
(async () => {
  const b = await puppeteer.launch({ executablePath: CHROME, headless: 'new' });
  const p = await b.newPage();
  const errs = [];
  p.on('pageerror', e => errs.push(e.message));
  await p.setViewport({ width: 1280, height: 900 });
  await p.goto(BASE + '/', { waitUntil: 'domcontentloaded', timeout: 120000 });
  const card = () => p.waitForFunction(() => { const o = document.querySelector('[data-ask-out]'); return o && o.querySelector('.answer-card'); }, { timeout: 90000 }).then(() => p.$eval('[data-ask-out]', e => e.innerText.replace(/\s+/g, ' ')));
  await card();
  await p.$eval('[data-ask] [data-in="q"]', e => { e.value = 'JUP'; delete e.dataset.mint; });
  await p.$eval('[data-ask] [data-in="usd"]', e => { e.value = ''; });
  await p.type('[data-ask] [data-in="usd"]', '2500');
  await p.click('[data-ask-btn]');
  await wait(400);
  let t = await card();
  ok(/\$2,500/.test(t), 'typed amount $2,500 is answered', t.slice(0, 140));
  await p.evaluate(() => window.scrollTo(0, document.querySelector('[data-ask]').getBoundingClientRect().top + window.scrollY - 120));
  await p.screenshot({ path: OUT + '/ask-2500.png' });
  await p.click('[data-usd="10000"]');
  await wait(400);
  t = await card();
  ok(/\$10,000/.test(t) && (await p.$eval('[data-ask] [data-in="usd"]', e => e.value)) === '10000', 'quick button $10,000 fills the field and answers', t.slice(0, 120));
  await p.$eval('[data-ask] [data-in="usd"]', e => { e.value = '0'; });
  await p.click('[data-ask-btn]');
  await wait(300);
  t = await p.$eval('[data-ask-out]', e => e.innerText);
  ok(/from \$1 to \$1,000,000/.test(t), 'an amount of 0 is refused with a message', t.trim());
  // Token page: the answer follows the size chips, now exactly.
  await p.goto(BASE + '/token/JUPyiwrYJFskUPiHa7hkeR8VUtAeFoSYbKedZNsDvCN', { waitUntil: 'domcontentloaded', timeout: 120000 });
  await p.waitForSelector('[data-verdict-body] .answer-card', { timeout: 90000 });
  const chip = await p.$$eval('button', bs => { const x = bs.find(b => b.textContent.trim() === '$25k'); if (x) { x.click(); return true; } return false; });
  await wait(600);
  await p.waitForFunction(() => /25,000/.test(document.querySelector('[data-verdict-size]').textContent), { timeout: 10000 }).catch(() => {});
  await p.waitForFunction(() => /\$25,000/.test(document.querySelector('[data-verdict-body]').innerText), { timeout: 90000 }).catch(() => {});
  const lab = await p.$eval('[data-verdict-size]', e => e.textContent);
  const body = await p.$eval('[data-verdict-body]', e => e.innerText.replace(/\s+/g, ' ').slice(0, 160));
  ok(chip && /25,000/.test(lab) && /\$25,000/.test(body), 'token page answer follows the $25k size', lab + ' | ' + body);
  ok(errs.length === 0, 'page errors', errs.length ? errs.join(' | ') : 'none');
  console.log('\nASK TOTAL PASS ' + res.filter(Boolean).length + ', FAIL ' + res.filter(x => !x).length);
  await b.close();
})().catch(e => { console.log('CRASH', e.message); process.exit(1); });
