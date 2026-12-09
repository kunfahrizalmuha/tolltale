// Finding 5 and 12 in a real browser: a hostile token symbol in the logo fallback runs no script, and a token name
// that starts like a spreadsheet formula is exported from the journal as text.
//   TT_BASE=http://127.0.0.1:8117 node tests/browser/xss_and_csv.js
const puppeteer = require('puppeteer-core');
const CHROME = process.env.CHROME || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const BASE = (process.env.TT_BASE || 'http://127.0.0.1:8000').replace(/\/$/, '');
const wait = ms => new Promise(r => setTimeout(r, ms));
const res = [];
const ok = (pass, name, detail) => { res.push(pass); console.log((pass ? 'PASS ' : 'FAIL ') + name + ': ' + detail); };

(async () => {
  const b = await puppeteer.launch({ executablePath: CHROME, headless: 'new', protocolTimeout: 120000 });
  const p = await b.newPage();
  const dialogs = [];
  p.on('dialog', d => { dialogs.push(d.message()); d.dismiss(); });
  await p.goto(BASE + '/journal', { waitUntil: 'domcontentloaded', timeout: 120000 });
  await p.waitForFunction(() => window.TT && TT.logo, { timeout: 60000 });

  const hostile = ["x'),alert(document.domain),('", 'a"><img src=x onerror=alert(2)>', "');alert(3);//"];
  const shown = await p.evaluate(list => {
    const box = document.createElement('div');
    box.id = 'xss-box';
    box.innerHTML = list.map((s, i) => TT.logo('JUPyiwrYJFskUPiHa7hkeR8VUtAeFoSYbKedZNsDvC' + i, s, 'https://invalid.invalid/broken-' + i + '.png', 34)).join('');
    document.body.appendChild(box);
    return box.children.length;
  }, hostile);
  await wait(3000);
  const after = await p.evaluate(() => ({ imgs: document.querySelectorAll('#xss-box img').length, text: document.getElementById('xss-box').innerText.replace(/\s+/g, ' ') }));
  ok(dialogs.length === 0, 'hostile symbols in the logo fallback run no script', dialogs.length ? 'dialogs: ' + dialogs.join(' | ') : shown + ' logos failed to load, no dialog');
  ok(after.imgs === 0, 'each broken logo became a monogram', after.imgs + ' images left, text "' + after.text.slice(0, 40) + '"');

  // The journal export, captured before it becomes a download.
  await p.evaluate(() => {
    localStorage.setItem('tt-journal', JSON.stringify([{ ts: 1765000000, side: 'buy', symbol: '=HYPERLINK("https://evil.example","claim")', mint: 'JUPyiwrYJFskUPiHa7hkeR8VUtAeFoSYbKedZNsDvCN',
      inAmount: 1, inMint: 'So11111111111111111111111111111111111111112', outExpected: 10, outReceived: 9.9, vsQuote: -0.01, toll: 0.002, sig: "+1+cmd|' /C calc'!A0" }]));
  });
  await p.reload({ waitUntil: 'domcontentloaded' });
  await p.waitForSelector('[data-export]', { timeout: 60000 });
  await p.evaluate(() => {
    window.__csv = null;
    URL.createObjectURL = blob => { blob.text().then(t => { window.__csv = t; }); return 'blob:captured'; };
  });
  await p.click('[data-export]');
  await p.waitForFunction(() => window.__csv !== null, { timeout: 10000 });
  const csv = await p.evaluate(() => window.__csv);
  const row = csv.split('\n')[1] || '';
  ok(row.includes('"\'=HYPERLINK') && row.includes('"\'+1+cmd'), 'formula-like cells export as text, even one that starts with a digit', row.slice(0, 110));
  ok(row.includes('"-0.01"'), 'negative numbers are left as numbers', 'vs_quote cell kept');

  // Links from upstream data (token websites, news) become links only when they are plain http(s).
  const urls = await p.evaluate(() => [TT.httpUrl('javascript:alert(1)'), TT.httpUrl('data:text/html,x'), TT.httpUrl(' https://ok.example/a '), TT.httpUrl('https://x.example/"onmouseover=1')]);
  ok(urls[0] === null && urls[1] === null && urls[2] === 'https://ok.example/a' && urls[3] === null, 'only plain http(s) links from upstream data become links', JSON.stringify(urls));

  console.log('\nXSS AND CSV TOTAL PASS ' + res.filter(Boolean).length + ', FAIL ' + res.filter(x => !x).length);
  await b.close();
  process.exit(res.every(Boolean) ? 0 : 1);
})().catch(e => { console.log('CRASH', e.message); process.exit(1); });
