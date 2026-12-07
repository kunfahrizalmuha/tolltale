// Every page in the sitemap, plus a token, a wallet, the LP desk and the risk desk opened for a wallet, loaded in Chrome
// at a desktop and a phone width and scrolled to the bottom so lazy panels load. A page passes with no JavaScript
// error, no failed request to the site, no NaN or "undefined" on screen and no sideways scrolling.
//   TT_BASE=https://tolltale-production.up.railway.app node tests/browser/pages.js [width ...]
const puppeteer = require('puppeteer-core');
const CHROME = process.env.CHROME || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const BASE = (process.env.TT_BASE || 'http://127.0.0.1:8000').replace(/\/$/, '');
const WIDTHS = process.argv.slice(2).map(Number).filter(Boolean);
const wait = ms => new Promise(r => setTimeout(r, ms));
const EXTRA = ['/profile', '/journal', '/token/JUPyiwrYJFskUPiHa7hkeR8VUtAeFoSYbKedZNsDvCN', '/token/DezXAZ8z7PnrnRJjz3wXBoRgixCa6xjnB7YaB1pPB263', '/wallet/5g1mPDQMYUc7ic4DwaSGHkvgdykbFZsjiswR8eKfdn8E',
  '/lp?w=Hmv2kTAbwV9gNafx2L1aDHmUmP339KjasaVrFNujEBkJ', '/risk?w=Am8MAEorCMAKxphqjAz3Ff59NEwPm4W2eS3DQLi2B4hg'];

(async () => {
  const sitemap = await (await fetch(BASE + '/sitemap.xml')).text();
  const pages = [...new Set([...sitemap.matchAll(/<loc>([^<]+)<\/loc>/g)].map(m => m[1].replace(/^https?:\/\/[^/]+/, '') || '/'))]
    .filter(p => !/^\/token\//.test(p)).concat(EXTRA);
  const b = await puppeteer.launch({ executablePath: CHROME, headless: 'new', protocolTimeout: 300000 });
  let pass = 0, fail = 0;
  for (const width of (WIDTHS.length ? WIDTHS : [1280, 390])) {
    for (const path of pages) {
      const p = await b.newPage();
      const errs = [], failed = [];
      p.on('pageerror', e => errs.push(e.message.slice(0, 120)));
      p.on('response', r => { const u = r.url(); if (u.startsWith(BASE) && r.status() >= 400) failed.push(r.status() + ' ' + u.replace(BASE, '')); });
      p.on('requestfailed', r => { const u = r.url(); if (u.startsWith(BASE) && !/\/api\/live\//.test(u)) failed.push('failed ' + u.replace(BASE, '')); });
      if (process.env.TT_CRON_SECRET) { // the operator's own run: no visitor limits; the header goes to the site only, never to another host
        await p.setRequestInterception(true);
        p.on('request', r => { const h = r.headers(); if (r.url().startsWith(BASE + '/')) h['x-cron-secret'] = process.env.TT_CRON_SECRET; r.continue({ headers: h }); });
      }
      await p.setViewport(width < 600 ? { width, height: 844, isMobile: true, hasTouch: true } : { width, height: 900 });
      let note = '';
      try {
        await p.goto(BASE + path, { waitUntil: 'domcontentloaded', timeout: 120000 });
        await wait(2500);
        for (let i = 0; i < 12; i++) {
          const done = await p.evaluate(() => { window.scrollBy(0, window.innerHeight); return window.scrollY + window.innerHeight >= document.body.scrollHeight - 4; });
          await wait(450);
          if (done) break;
        }
        await wait(3500);
        const r = await p.evaluate(() => {
          const text = document.body.innerText;
          return {
            bad: (text.match(/(^|[^A-Za-z])(NaN|undefined)([^A-Za-z]|$)/g) || []).map(s => s.trim()).slice(0, 3),
            over: document.documentElement.scrollWidth - window.innerWidth,
          };
        });
        const ok = !errs.length && !failed.length && !r.bad.length && r.over <= 0;
        note = ok ? 'clean' : [errs.length ? 'js: ' + errs.join(' | ') : '', failed.length ? 'requests: ' + failed.slice(0, 4).join(', ') : '',
          r.bad.length ? 'shows ' + r.bad.join(', ') : '', r.over > 0 ? 'scrolls sideways ' + r.over + 'px' : ''].filter(Boolean).join('; ');
        ok ? pass++ : fail++;
        console.log((ok ? 'PASS ' : 'FAIL ') + width + ' ' + path + ': ' + note);
      } catch (e) {
        fail++;
        console.log('FAIL ' + width + ' ' + path + ': ' + e.message.slice(0, 120));
      }
      await p.close();
    }
  }
  console.log('\nPAGES TOTAL PASS ' + pass + ', FAIL ' + fail);
  await b.close();
  process.exit(fail ? 1 : 0);
})().catch(e => { console.log('CRASH', e.message); process.exit(1); });
