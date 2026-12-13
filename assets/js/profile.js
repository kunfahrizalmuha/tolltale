/* Profile: wallet, demo account, saved items, settings and data, all from this browser's storage. */
(function () {
  'use strict';
  var TT = window.TT, $ = TT.$, $$ = TT.$$;
  var USDC = 'EPjFWdd5AufqSSqeM2qN1xzybapC8G4wEGGkZwyTDt1v';

  function kv(rows) { return '<dl class="kv">' + rows.map(function (r) { return '<div><dt>' + r[0] + '</dt><dd>' + r[1] + '</dd></div>'; }).join('') + '</dl>'; }

  /* ---------- Wallet ---------- */
  function renderWallet() {
    var host = $('[data-pwallet]'), rec = TT.local.get(), w = TT.wallet;
    var html = '';
    if (w.address) {
      html += kv([
        ['Connected with', TT.esc(w.w.name)],
        ['Address', '<span class="mono small">' + TT.esc(TT.short(w.address)) + '</span> <button class="link-btn inline small" type="button" data-pcopy>Copy</button>'],
        ['Balance', '<span data-pbal><i class="sk"></i></span>']
      ]) + '<div class="acts"><a class="btn btn-line" href="' + TT.url('/wallet/' + encodeURIComponent(w.address)) + '">Audit my trades</a><a class="btn btn-line" href="https://solscan.io/account/' + encodeURIComponent(w.address) + '\" target="_blank" rel="noopener">Solscan</a><button class="btn btn-line" type="button" data-pdisc>Disconnect</button></div>';
    } else {
      // New here: practising with test money comes first, a real wallet second.
      html += (rec ? '<p class="muted">No wallet connected. Your Tolltale wallet is saved in this browser; use it, or connect Phantom, Solflare or Backpack.</p>'
        : '<p class="muted">No wallet connected. New to this? Practise first with test money at live prices: nothing real is spent. When you are ready, create a wallet here in one click or connect Phantom, Solflare or Backpack.</p>') +
        '<div class="acts">' + (rec ? '<button class="btn btn-toll" type="button" data-puse>Use my Tolltale wallet</button>'
          : '<button class="btn btn-toll" type="button" data-pdemo-on>Practise with test money</button><button class="btn btn-line" type="button" data-pcreate>Create a new wallet</button>') +
        '<button class="btn btn-line" type="button" data-pconnect>Connect a wallet app</button></div>';
    }
    if (rec) {
      var mine = w.address === rec.address;
      html += '<h3 class="h3-ic">Your Tolltale wallet</h3>' + kv([
        ['Address', '<span class="mono small">' + TT.esc(TT.short(rec.address)) + '</span>'],
        ['Made', TT.when(rec.created)],
        ['Backup', rec.backedUp ? '<span class="up">saved</span>' : '<span class="toll">not saved yet</span>'],
        ['Password', rec.enc ? (TT.local.isLocked() ? 'on, locked' : 'on, unlocked in this tab') : '<span class="toll">off</span>']
      ]) + (rec.backedUp ? '' : '<p class="err small">Save the backup now: if this browser\'s data is cleared, it is the only way back to this wallet and its funds.</p>') +
        '<div class="acts"><button class="btn btn-line" type="button" data-pbackup>Back up</button><button class="btn btn-line" type="button" data-ppass>' + (rec.enc ? 'Change password' : 'Set a password') + '</button>' +
        (rec.enc && !TT.local.isLocked() ? '<button class="btn btn-line" type="button" data-plock>Lock now</button>' : '') +
        '<button class="btn btn-line" type="button" data-premove>Remove from this browser</button></div>' +
        (mine ? '<p class="muted small">To trade for real, send SOL to this address from an exchange or another wallet. Swaps keep a little SOL for network fees.</p>' : '');
    }
    host.innerHTML = html;
    var on = function (sel, fn) { var el = $(sel, host); if (el) el.addEventListener('click', fn); };
    on('[data-pcopy]', function () { TT.copy(w.address); });
    on('[data-pdisc]', function () { TT.disconnect(); });
    on('[data-pcreate]', function () { TT.local.createScreen(); });
    on('[data-puse]', function () { TT.setWallet({ name: 'Tolltale wallet', local: true, icon: null, features: {} }, { address: rec.address }); TT.toast('Connected your Tolltale wallet.'); });
    on('[data-pconnect]', function () { TT.openSheet(); });
    on('[data-pdemo-on]', function () {
      var t = $('[data-demo-toggle]');
      if (t && !t.checked) { t.checked = true; t.dispatchEvent(new Event('change')); }
      var d = $('#demo');
      if (d) d.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
    on('[data-pbackup]', function () { TT.local.backupScreen(); });
    on('[data-plock]', function () { TT.local.lock(); renderWallet(); TT.toast('Locked. The password is needed for the next trade.'); });
    on('[data-ppass]', passwordScreen);
    on('[data-premove]', removeScreen);
    if (w.address) loadBalance(w.address);
  }
  function loadBalance(addr) {
    TT.api('/api/wallet/' + addr + '/holdings', { timeout: 90000 }).then(function (d) {
      var el = $('[data-pbal]');
      if (el) el.innerHTML = TT.usd(d.totalUsd) + (d.holdings.length ? ' <span class="muted small">' + d.holdings.length + ' tokens</span>' : ' <span class="muted small">empty</span>');
      renderHoldings(d);
    }).catch(function (e) { var el = $('[data-pbal]'); if (el) el.innerHTML = '<span class="muted small">' + TT.esc(e.message) + '</span>'; });
  }
  function renderHoldings(d) {
    var panel = $('[data-pholdings-panel]');
    panel.hidden = false;
    $('[data-ph-scope]').textContent = TT.usd(d.totalUsd).replace(/<[^>]+>/g, '') + ' at market, ' + TT.usd(d.exitUsd).replace(/<[^>]+>/g, '') + ' if sold now';
    $('[data-pholdings]').innerHTML = d.holdings.length ? '<div class="table-wrap"><table class="data"><thead><tr><th class="t-left">Token</th><th>Amount</th><th>Value</th><th>If sold now</th><th class="hide-sm">Toll</th></tr></thead><tbody>' +
      d.holdings.slice(0, 15).map(function (h) {
        return '<tr><td class="t-left"><a class="tokcell" href="' + TT.url('/token/' + h.mint) + '">' + TT.logo(h.mint, h.symbol, null, 22) + '<span><b>' + TT.esc(h.symbol) + '</b></span></a></td><td>' + TT.amount(h.balance) + '</td><td>' + TT.usd(h.valueUsd) + '</td>' +
          '<td>' + (h.exitUsd == null ? '<span class="muted">n/a</span>' : TT.usd(h.exitUsd)) + '</td><td class="hide-sm toll">' + (h.toll == null ? 'n/a' : TT.pctSmart(h.toll)) + '</td></tr>';
      }).join('') + '</tbody></table></div>' : '<p class="muted">This wallet holds nothing above $1 yet.</p>';
  }
  function passwordScreen() {
    TT.openSheet('Password for your Tolltale wallet', '<form class="acct-form" data-pwform><p class="muted small">With a password, the secret key is stored encrypted and each new tab asks for it before a trade. Leave both empty to remove the password.</p>' +
      '<label>New password<input type="password" autocomplete="new-password" data-n1></label><label>Repeat it<input type="password" autocomplete="new-password" data-n2></label><p class="err small" data-perr hidden></p>' +
      '<button class="btn btn-toll btn-block" type="submit">Save</button></form>');
    var f = $('[data-pwform]');
    f.addEventListener('submit', function (e) {
      e.preventDefault();
      var a = $('[data-n1]', f).value, b = $('[data-n2]', f).value, err = $('[data-perr]', f);
      if (a !== b) { err.hidden = false; err.textContent = 'The two passwords do not match.'; return; }
      if (a && a.length < 8) { err.hidden = false; err.textContent = 'Use at least 8 characters.'; return; }
      TT.local.setPassword(a).then(function () { TT.closeSheet(); TT.toast(a ? 'Password set.' : 'Password removed.'); renderWallet(); }).catch(function (x) { err.hidden = false; err.textContent = x.message; });
    });
  }
  function removeScreen() {
    var rec = TT.local.get();
    TT.openSheet('Remove the Tolltale wallet from this browser', '<form class="acct-form" data-rmform><p>This deletes the secret key from this browser. Any funds stay on Solana, but only your backup can reach them again.</p>' +
      (rec.backedUp ? '' : '<p class="err small">You have not saved a backup of this wallet.</p>') +
      '<label>Type REMOVE to confirm<input type="text" autocomplete="off" data-rmtxt></label><button class="btn btn-line btn-block" type="submit">Remove it</button></form>');
    var f = $('[data-rmform]');
    f.addEventListener('submit', function (e) {
      e.preventDefault();
      if ($('[data-rmtxt]', f).value.trim() !== 'REMOVE') { TT.toast('Type REMOVE to confirm.', true); return; }
      TT.local.remove();
      TT.closeSheet();
      TT.toast('Removed from this browser.');
      renderWallet();
    });
  }

  /* ---------- Demo account ---------- */
  function renderDemo() {
    var s = TT.demo.state(), on = TT.demo.isOn(), host = $('[data-pdemo]');
    $('[data-demo-toggle]').checked = on;
    $('[data-demo-state]').textContent = on ? 'On' : 'Off';
    if (!s) {
      host.innerHTML = '<p>Practise trades with test money at live prices: you start with <b>' + TT.demo.DEFAULT_SOL + ' SOL and ' + TT.num(TT.demo.DEFAULT_USDC) + ' USDC</b>. Swaps use real Jupiter quotes with every cost, but nothing is signed or sent to Solana.</p><div class="acts"><button class="btn btn-toll" type="button" data-dstart>Start the demo account</button></div>';
      $('[data-dstart]', host).addEventListener('click', function () { TT.demo.setOn(true); });
      return;
    }
    var mints = Object.keys(s.bal);
    host.innerHTML = '<p class="loading-note">Pricing your test balances.</p>';
    TT.api('/api/prices?m=' + mints.concat([TT.MINT_SOL]).join(','), { quiet: true }).then(function (d) {
      var px = d.prices, total = 0;
      var rows = mints.map(function (m) {
        var p = m === USDC ? 1 : px[m], v = p != null ? s.bal[m] * p : null;
        if (v != null) total += v;
        return { m: m, sym: (s.meta[m] && s.meta[m].symbol) || TT.short(m), img: s.meta[m] && s.meta[m].image, amt: s.bal[m], v: v };
      }).sort(function (a, b) { return (b.v || 0) - (a.v || 0); });
      var solNow = px[TT.MINT_SOL], start = s.start.solPrice ? s.start.sol * s.start.solPrice + s.start.usdc : null, hold = solNow ? s.start.sol * solNow + s.start.usdc : null;
      var tolls = s.trades.reduce(function (a, t) { return a + (t.tollUsd > 0 ? t.tollUsd : 0); }, 0);
      host.innerHTML = (on ? '' : '<p class="muted small">Demo mode is off: swaps go to your real wallet. Switch it on to trade with these test balances.</p>') +
        kv([
          ['Demo balance now', '<b>' + TT.usd(total) + '</b>'],
          ['You started with', TT.esc(s.start.sol + ' SOL + ' + TT.num(s.start.usdc) + ' USDC') + (start ? ' <span class="muted small">(' + TT.usd(start).replace(/<[^>]+>/g, '') + ')</span>' : '')],
          ['Trading result against just holding them', hold ? '<b class="' + TT.signCls(total - hold) + '">' + TT.usd(total - hold, { signed: true }) + '</b>' : 'n/a'],
          ['Tolls paid on demo trades', s.trades.length ? '<span class="toll">' + TT.usd(tolls, { fine: tolls < 1 }) + '</span>' : '$0.00'],
          ['Demo trades', String(s.trades.length)]
        ]) +
        (s.trades.length ? '<p class="muted small">Balances are valued at CoinGecko\'s live on-chain prices. Right after a trade the result can sit a little above or below the tolls paid: that is the market price moving, not a gain from trading.</p>' : '') +
        '<div class="table-wrap"><table class="data"><tbody>' + rows.map(function (r) {
          return '<tr><td class="t-left"><span class="tokcell">' + TT.logo(r.m, r.sym, r.img, 22) + '<span><b>' + TT.esc(r.sym) + '</b></span></span></td><td>' + TT.amount(r.amt) + '</td><td>' + (r.v == null ? '<span class="muted">n/a</span>' : TT.usd(r.v)) + '</td></tr>';
        }).join('') + '</tbody></table></div>' +
        '<div class="acts"><a class="btn btn-toll" href="' + TT.url('/token/' + TT.MINT_SOL + '#trade') + '">Make a demo trade</a><button class="btn btn-line" type="button" data-dreset>Reset to ' + TT.demo.DEFAULT_SOL + ' SOL and ' + TT.num(TT.demo.DEFAULT_USDC) + ' USDC</button></div>' +
        botsHtml(px) +
        (s.trades.length ? '<h3 class="h3-ic">Recent demo trades</h3><ul class="dtrades">' + s.trades.slice(0, 5).map(function (t) {
          return '<li><span>' + TT.ago(t.ts) + '</span><b>' + (t.side === 'buy' ? 'Bought ' : 'Sold ') + TT.esc(t.symbol || '') + '</b><span class="toll">toll ' + (t.tollPct == null ? 'n/a' : TT.pctSmart(t.tollPct)) + '</span></li>';
        }).join('') + '</ul>' : '');
      TT.$$('[data-bot-stop]', host).forEach(function (b) {
        b.addEventListener('click', function () {
          b.setAttribute('aria-busy', 'true');
          TT.bots.stop(b.getAttribute('data-bot-stop')).then(function () { TT.toast('Bot stopped; any position was sold at a live quote.'); }).catch(function (e) { TT.toast(e.message, true); b.removeAttribute('aria-busy'); });
        });
      });
      TT.$$('[data-bot-remove]', host).forEach(function (b) { b.addEventListener('click', function () { TT.bots.remove(b.getAttribute('data-bot-remove')); }); });
      var rs = $('[data-dreset]', host);
      if (rs) rs.addEventListener('click', function () { if (confirm('Reset the demo account to ' + TT.demo.DEFAULT_SOL + ' SOL and ' + TT.demo.DEFAULT_USDC + ' USDC? Demo trades are cleared.')) { TT.demo.reset(); TT.toast('Demo account reset.'); } });
    }).catch(function (e) { host.innerHTML = '<p class="err small">' + TT.esc(e.message) + '</p>'; });
  }

  /* ---------- Positions from the fill journal ---------- */
  /**
   * Average cost from the fills made here, oldest first. A sale books the gain against the average cost of what
   * was bought here; tokens sold beyond what was bought here (bought elsewhere) are left out of the result.
   */
  function fromFills(rows) {
    var by = {};
    rows.slice().reverse().forEach(function (r) {
      if (r.state !== 'confirmed' || !r.mint) return;
      var p = by[r.mint] || (by[r.mint] = { mint: r.mint, symbol: r.symbol || TT.short(r.mint), held: 0, cost: 0, realized: 0, tolls: 0, fills: 0, outside: false });
      var got = r.outReceived != null ? r.outReceived : r.outExpected;
      if (r.side === 'buy') {
        p.held += got || 0;
        p.cost += r.inUsd || 0;
      } else {
        var q = Math.min(r.inAmount || 0, p.held), avg = p.held > 0 ? p.cost / p.held : 0;
        var proceeds = (got || 0) * (r.outPriceUsd || 0) * (r.inAmount ? q / r.inAmount : 0);
        if (r.inAmount > p.held + 1e-9) p.outside = true;
        p.realized += proceeds - avg * q;
        p.cost -= avg * q;
        p.held -= q;
      }
      if (r.toll != null && r.inUsd) p.tolls += Math.max(0, r.toll) * r.inUsd;
      p.fills++;
    });
    return Object.keys(by).map(function (k) { return by[k]; });
  }
  function posTable(list, title) {
    if (!list.length) return '';
    var tot = { cost: 0, exit: 0, unreal: 0, real: 0, tolls: 0 };
    var rows = list.map(function (p) {
      var open = p.held > 1e-9;
      if (open) tot.cost += p.cost;
      tot.real += p.realized;
      tot.tolls += p.tolls;
      return '<tr data-pos-mint="' + p.mint + '" data-pos-held="' + (open ? p.held : 0) + '" data-pos-cost="' + p.cost + '"><td class="t-left"><a class="tokcell" href="' + TT.url('/token/' + p.mint) + '">' + TT.logo(p.mint, p.symbol, null, 22) + '<span><b>' + TT.esc(p.symbol) + '</b><br><span class="small muted">' + p.fills + ' fill' + (p.fills > 1 ? 's' : '') + '</span></span></a></td>' +
        '<td>' + (open ? TT.amount(p.held) : '<span class="muted">closed</span>') + '</td>' +
        '<td>' + (open ? TT.usd(p.cost) + '<br><span class="small muted">' + TT.usd(p.cost / p.held) + ' each</span>' : '<span class="muted">n/a</span>') + '</td>' +
        '<td data-pos-exit>' + (open ? '<i class="sk"></i>' : '<span class="muted">n/a</span>') + '</td>' +
        '<td data-pos-unreal>' + (open ? '<i class="sk"></i>' : '<span class="muted">n/a</span>') + '</td>' +
        '<td><span class="' + TT.signCls(p.realized) + '">' + TT.usd(p.realized, { signed: true }) + '</span>' + (p.outside ? '<br><span class="small muted" data-tip="Some of what was sold was bought elsewhere, so only the part bought here counts.">partly bought elsewhere</span>' : '') + '</td>' +
        '<td class="hide-sm toll">' + TT.usd(p.tolls, { fine: p.tolls < 1 }) + '</td></tr>';
    }).join('');
    return '<h3 class="h3-ic">' + title + '</h3><div class="table-wrap"><table class="data" data-pos-table><thead><tr><th class="t-left">Token</th><th>Held</th><th>Cost</th><th>If sold now</th><th>Unrealized, after the exit</th><th>Realized</th><th class="hide-sm">Tolls paid</th></tr></thead><tbody>' + rows +
      '</tbody><tfoot><tr><td class="t-left"><b>Total</b></td><td></td><td>' + TT.usd(tot.cost) + '</td><td data-pos-exit-tot><i class="sk"></i></td><td data-pos-unreal-tot><i class="sk"></i></td><td><b class="' + TT.signCls(tot.real) + '">' + TT.usd(tot.real, { signed: true }) + '</b></td><td class="hide-sm toll">' + TT.usd(tot.tolls, { fine: tot.tolls < 1 }) + '</td></tr></tfoot></table></div>';
  }
  /* What each open position returns if sold now: a live Jupiter sell quote for the whole amount, so the exit toll is in it. */
  function priceExits(host) {
    TT.$$('[data-pos-table]', host).forEach(function (tb) {
      var jobs = TT.$$('tr[data-pos-mint]', tb).map(function (tr) {
        var held = parseFloat(tr.getAttribute('data-pos-held')), mint = tr.getAttribute('data-pos-mint'), cost = parseFloat(tr.getAttribute('data-pos-cost'));
        if (!(held > 0)) return Promise.resolve({ exit: 0, unreal: 0 });
        var pay = mint === USDC ? TT.MINT_SOL : USDC;
        return TT.api('/api/swap/quote?side=sell&mint=' + mint + '&pay=' + pay + '&amount=' + held + '&slippageBps=100', { quiet: true, timeout: 40000 }).then(function (q) {
          var ex = q.out.usd, un = ex - cost;
          $('[data-pos-exit]', tr).innerHTML = TT.usd(ex) + '<br><span class="small muted">toll ' + TT.pctSmart(q.tollPct) + '</span>';
          $('[data-pos-unreal]', tr).innerHTML = '<b class="' + TT.signCls(un) + '">' + TT.usd(un, { signed: true }) + '</b><br><span class="small muted">' + TT.pct(cost ? un / cost : null, 1, true) + '</span>';
          return { exit: ex, unreal: un };
        }).catch(function (e) {
          $('[data-pos-exit]', tr).innerHTML = '<span class="muted small">' + TT.esc(e.message) + '</span>';
          $('[data-pos-unreal]', tr).innerHTML = '<span class="muted">n/a</span>';
          return { exit: null, unreal: null };
        });
      });
      Promise.all(jobs).then(function (r) {
        var ok = r.every(function (x) { return x.exit != null; });
        var ex = r.reduce(function (s, x) { return s + (x.exit || 0); }, 0), un = r.reduce(function (s, x) { return s + (x.unreal || 0); }, 0);
        $('[data-pos-exit-tot]', tb).innerHTML = ok ? '<b>' + TT.usd(ex) + '</b>' : 'n/a';
        $('[data-pos-unreal-tot]', tb).innerHTML = ok ? '<b class="' + TT.signCls(un) + '">' + TT.usd(un, { signed: true }) + '</b>' : 'n/a';
      });
    });
  }
  function renderPositions() {
    var host = $('[data-ppos]'), j = TT.journal.all();
    var real = fromFills(j.filter(function (r) { return !r.demo; })), demo = fromFills(j.filter(function (r) { return r.demo; }));
    $('[data-ppos-scope]').textContent = real.length || demo.length ? 'from the fills in your journal, priced with live sell quotes' : '';
    if (!real.length && !demo.length) {
      host.innerHTML = '<p class="muted">No positions yet. Each swap you make here, real or demo, builds a position with its average cost; this panel then shows what it returns if sold now, after the exit toll.</p><div class="acts"><a class="btn btn-line" href="' + TT.url('/token/' + TT.MINT_SOL + '#trade') + '">Open SOL and get a quote</a></div>';
      return;
    }
    host.innerHTML = posTable(real, 'Real fills') + posTable(demo, 'Demo fills') +
      '<p class="muted small">Cost is the dollars paid in each buy. Realized is what sales returned against the average cost of what was bought here. If sold now is a live Jupiter quote for the whole amount, so the unrealized result already pays the exit toll.</p>';
    TT.print(host);
    priceExits(host);
  }

  /* Paper bots on the demo account: result so far, held position marked at CoinGecko's price, tolls paid. */
  function botsHtml(px) {
    var list = TT.bots ? TT.bots.all() : [];
    if (!list.length) return '';
    return '<h3 class="h3-ic">Paper bots</h3><ul class="botlist">' +
      list.map(function (b) {
        var p = px[b.mint], open = b.pos && p != null ? b.tokens * p - b.cost : 0, res = b.realized + open;
        var late = b.trades.filter(function (t) { return t.late > 900; }).length;
        return '<li><div class="bl-top"><a class="tokcell" href="' + TT.url('/token/' + b.mint + '#backtest') + '">' + TT.logo(b.mint, b.symbol, b.image, 22) + '<span><b>' + TT.esc(b.symbol) + '</b> <span class="muted small">' + TT.esc(TT.strategy.short[b.strat] || b.strat) + ', ' + TT.usd(b.usd, { cents: false }) + ' a trade</span></span></a>' +
          '<span class="chip' + (b.active ? (b.pos ? ' chip-ok' : '') : '') + '">' + TT.esc(b.active ? (b.pos ? 'Holding' : 'Waiting') : 'Stopped') + '</span></div>' +
          '<dl class="bl-nums"><div><dt>Result</dt><dd class="' + TT.signCls(res) + '">' + TT.usd(res, { signed: true }) + '</dd></div><div><dt>Trades</dt><dd>' + b.trades.length + '</dd></div>' +
          '<div><dt>Tolls paid</dt><dd class="toll">' + TT.usd(b.tolls, { fine: b.tolls < 1 }) + '</dd></div></dl>' +
          '<p class="small muted">' + TT.esc(b.status) + (b.checked ? ', checked ' + TT.ago(b.checked) : '') + (b.pos ? '; the held tokens are marked at CoinGecko' : '') + (late ? '; ' + late + ' filled late' : '') + '</p>' +
          (b.active ? '<button class="btn btn-line btn-sm" type="button" data-bot-stop="' + b.id + '">Stop and sell</button>' : '<button class="link-btn inline small" type="button" data-bot-remove="' + b.id + '">Remove</button>') + '</li>';
      }).join('') + '</ul><p class="muted small">Bots check each new 4 hour candle while a Tolltale tab is open; a signal that closed with every tab shut fills at your next visit, at that price.</p>';
  }

  /* ---------- Saved items ---------- */
  function renderWatch() {
    var w = TT.watch.all(), a = TT.alerts.all();
    $('[data-pwatch]').innerHTML = kv([['Positions watched', String(w.length)], ['Alerts set', String(a.length)]]) +
      (w.length ? '<ul class="dtrades">' + w.slice(0, 6).map(function (x) { return '<li><a class="tokcell" href="' + TT.url('/token/' + x.mint) + '">' + TT.logo(x.mint, x.symbol, x.image, 20) + '<span><b>' + TT.esc(x.symbol) + '</b></span></a><span>' + TT.amount(x.amount) + '</span></li>'; }).join('') + '</ul>' : '') +
      (a.length ? '<ul class="dtrades">' + a.map(function (x) {
        var what = x.kind === 'funding' ? 'Funding ' + x.coin + ': ' + x.dir + ' ' + x.level + '%' : x.kind === 'stock' ? 'Stock gap past ' + x.level + '%' :
          x.kind === 'lp' ? 'LP position leaves its range, ' + TT.short(x.wallet) : x.kind === 'toll' ? (x.symbol || 'Token') + ' exit toll past ' + x.level + '%' :
          x.kind === 'price' ? (x.symbol || 'Token') + ' ' + (x.dir === 'below' ? 'falls to ' : 'rises to ') + TT.pricePlain(x.level) : 'Alert';
        return '<li><span>' + TT.esc(what) + (x.hit ? ' <b class="toll">triggered</b>' : '') + '</span><button class="link-btn inline small" type="button" data-arm="' + x.id + '">Remove</button></li>';
      }).join('') + '</ul>' : '') +
      '<div class="acts"><a class="btn btn-line" href="' + TT.url('/watchlist') + '">Open the watchlist</a><a class="btn btn-line" href="' + TT.url('/funding') + '">Funding alerts</a></div>';
    $$('[data-arm]').forEach(function (b) { b.addEventListener('click', function () { TT.alerts.remove(b.getAttribute('data-arm')); renderWatch(); }); });
  }
  function renderFills() {
    var j = TT.journal.all();
    $('[data-pfills]').innerHTML = j.length ? '<ul class="dtrades">' + j.slice(0, 6).map(function (r) {
      return '<li><span>' + TT.ago(r.ts) + '</span><b>' + (r.side === 'buy' ? 'Bought ' : 'Sold ') + TT.esc(r.symbol || '') + '</b>' + (r.demo ? '<span class="chip chip-demo">demo</span>' : '<span class="muted small">' + TT.esc(r.state || '') + '</span>') + '<span class="toll">' + (r.toll == null ? '' : TT.pctSmart(r.toll)) + '</span></li>';
    }).join('') + '</ul><div class="acts"><a class="btn btn-line" href="' + TT.url('/journal') + '">Open the fill journal</a></div>'
      : '<p class="muted">No fills yet. Every swap you make here, real or demo, lands in the journal.</p><div class="acts"><a class="btn btn-line" href="' + TT.url('/token/' + TT.MINT_SOL + '#trade') + '">Open SOL and get a quote</a></div>';
  }

  /* ---------- Telegram ---------- */
  function newCode() {
    var b = new Uint8Array(12);
    crypto.getRandomValues(b);
    return Array.prototype.map.call(b, function (x) { return ('0' + x.toString(16)).slice(-2); }).join('');
  }
  function renderTg() {
    var host = $('[data-ptg]'), t = TT.tg.get();
    TT.api('/api/tg/status' + (t ? '?code=' + t.code : ''), { quiet: true }).then(function (s) {
      var n = TT.alerts.all().length + TT.watch.all().filter(function (w) { return w.alert; }).length;
      if (!s.enabled) {
        host.innerHTML = '<p class="muted">Alerts here work while a Tolltale tab is open. To get them on Telegram with every tab closed, the server needs a Telegram bot: put TELEGRAM_BOT_TOKEN in .env (free from @BotFather) and run bin/alerts.php every 2 minutes.</p>';
        return;
      }
      if (t && t.linked !== s.linked) { t.linked = s.linked; t.name = s.name; TT.tg.set(t); }
      if (s.linked) {
        host.innerHTML = '<dl class="kv"><div><dt>Linked to</dt><dd>' + TT.esc(s.name || 'your Telegram') + '</dd></div><div><dt>Alerts sent there</dt><dd>' + n + '</dd></div></dl>' +
          '<p class="muted small">Every alert you set (stops, funding, stock gaps, exit tolls, LP ranges) is checked on the server every 2 minutes and sent to @' + TT.esc(s.bot) + ', also with the tab closed. Send /status to the bot to list them, /stop to unlink.</p>' +
          '<div class="acts"><button class="btn btn-line" type="button" data-tg-test>Send a test message</button><button class="btn btn-line" type="button" data-tg-unlink>Unlink</button></div>';
        $('[data-tg-test]', host).addEventListener('click', function (e) {
          e.target.disabled = true;
          TT.api('/api/tg/test', { body: { code: TT.tg.get().code } }).then(function () { TT.toast('Sent. Check Telegram.'); }).catch(function (x) { TT.toast(x.message, true); }).finally(function () { e.target.disabled = false; });
        });
        $('[data-tg-unlink]', host).addEventListener('click', function () {
          TT.api('/api/tg/unlink', { body: { code: TT.tg.get().code } }).then(function () { TT.tg.set(null); TT.toast('Unlinked from Telegram.'); renderTg(); }).catch(function (x) { TT.toast(x.message, true); });
        });
        TT.tg.sync(true);
        return;
      }
      host.innerHTML = '<p>Every Tolltale feature also works in Telegram, with buttons: <a href="https://t.me/' + encodeURIComponent(s.bot) + '" target="_blank" rel="noopener">@' + TT.esc(s.bot) + '</a>. Link it to also receive the alerts you set here, even with every tab closed: stops, funding lines, stock gaps, exit tolls and LP ranges.</p>' +
        '<ol class="acct-notes"><li>Press Link Telegram. Telegram opens the Tolltale bot.</li><li>Press Start there, then come back to this tab.</li></ol>' +
        '<div class="acts"><button class="btn btn-toll" type="button" data-tg-link>Link Telegram</button><a class="btn btn-line" href="https://t.me/' + encodeURIComponent(s.bot) + '" target="_blank" rel="noopener">Open the bot</a></div><p class="muted small" data-tg-wait></p>';
      $('[data-tg-link]', host).addEventListener('click', function (e) {
        var code = newCode(), tries = 0;
        TT.tg.set({ code: code, linked: false });
        window.open('https://t.me/' + encodeURIComponent(s.bot) + '?start=' + code, '_blank', 'noopener');
        e.target.setAttribute('aria-busy', 'true');
        var wait = $('[data-tg-wait]', host);
        wait.textContent = 'Waiting for you to press Start in Telegram...';
        (function check() {
          TT.api('/api/tg/link', { body: { code: code }, quiet: true }).then(function (r) {
            if (r.linked) {
              TT.tg.set({ code: code, linked: true, name: r.name });
              TT.tg.sync(true).then(function () { TT.toast('Telegram linked: alerts will arrive there.'); renderTg(); });
              return;
            }
            if (++tries < 60) setTimeout(check, 3000);
            else { e.target.removeAttribute('aria-busy'); wait.textContent = 'Not linked yet. Press Link Telegram again and then Start in the bot.'; }
          }).catch(function (x) { e.target.removeAttribute('aria-busy'); wait.textContent = x.message; });
        })();
      });
    }).catch(function () { host.innerHTML = '<p class="muted small">Telegram status unavailable.</p>'; });
  }

  /* ---------- Settings and data ---------- */
  function prefs() { try { return JSON.parse(localStorage.getItem('tt-prefs') || '{}'); } catch (e) { return {}; } }
  function initSettings() {
    var p = prefs();
    if (p.slip) $('[data-pslip]').value = p.slip;
    $('[data-psettings]').addEventListener('submit', function (e) {
      e.preventDefault();
      var v = parseFloat($('[data-pslip]').value), q = prefs();
      if (v > 0 && v <= 10) q.slip = v; else delete q.slip;
      localStorage.setItem('tt-prefs', JSON.stringify(q));
      TT.toast(q.slip ? 'Swaps will start at ' + q.slip + '% slippage.' : 'Default slippage cleared.');
    });
    $('[data-ptheme]').addEventListener('click', function () { var t = $('[data-theme-toggle]'); if (t) t.click(); });
  }
  function keys() { var out = []; for (var i = 0; i < localStorage.length; i++) { var k = localStorage.key(i); if (k && k.indexOf('tt-') === 0) out.push(k); } return out; }
  function initData() {
    var note = $('[data-pdata-note]');
    $('[data-pexport]').addEventListener('click', function () {
      var withKey = $('[data-pwith-key]').checked, data = { app: 'tolltale', exported: new Date().toISOString(), items: {} };
      keys().forEach(function (k) { if (k !== 'tt-local-wallet' || withKey) data.items[k] = localStorage.getItem(k); });
      var a = document.createElement('a');
      a.href = URL.createObjectURL(new Blob([JSON.stringify(data, null, 1)], { type: 'application/json' }));
      a.download = 'tolltale-profile-' + new Date().toISOString().slice(0, 10) + '.json';
      document.body.appendChild(a);
      a.click();
      setTimeout(function () { URL.revokeObjectURL(a.href); a.parentNode.removeChild(a); }, 500);
      if (withKey) TT.local.markBackedUp();
      note.textContent = 'Exported ' + Object.keys(data.items).length + ' items' + (withKey ? ', including your wallet key: keep the file private.' : '.');
    });
    $('[data-pimport]').addEventListener('change', function (e) {
      var f = e.target.files && e.target.files[0];
      if (!f) return;
      var rd = new FileReader();
      rd.onload = function () {
        try {
          var d = null;
          try { d = JSON.parse(String(rd.result)); } catch (x) { d = null; }
          if (Array.isArray(d)) throw new Error('That is a wallet backup file. Restore it from Connect wallet, then Restore a wallet from its backup.');
          if (!d || d.app !== 'tolltale' || !d.items) throw new Error('That is not a Tolltale export file. Choose the file named tolltale-profile with a date.');
          if (d.items['tt-local-wallet'] && TT.local.get() && !confirm('The file holds a Tolltale wallet and this browser has one already. Replace it? Back up the current one first.')) delete d.items['tt-local-wallet'];
          Object.keys(d.items).forEach(function (k) { if (k.indexOf('tt-') === 0) localStorage.setItem(k, d.items[k]); });
          TT.toast('Imported ' + Object.keys(d.items).length + ' items. Reloading.');
          setTimeout(function () { location.reload(); }, 900);
        } catch (err) { TT.toast(err.message, true); }
      };
      rd.readAsText(f);
    });
    $('[data-pclear]').addEventListener('click', function () {
      if (!confirm('Clear your watchlist, alerts, journal, screener log, demo account and settings from this browser? Your Tolltale wallet stays unless you remove it above.')) return;
      keys().forEach(function (k) { if (k !== 'tt-local-wallet' && k !== 'tt-wallet') localStorage.removeItem(k); });
      TT.toast('Cleared. Reloading.');
      setTimeout(function () { location.reload(); }, 700);
    });
  }

  $('[data-demo-toggle]').addEventListener('change', function (e) { TT.demo.setOn(e.target.checked); TT.toast(e.target.checked ? 'Demo mode on: swaps use test balances.' : 'Demo mode off: swaps use your real wallet.'); });
  document.addEventListener('tt:wallet', renderWallet);
  document.addEventListener('tt:local', renderWallet);
  document.addEventListener('tt:demo', renderDemo);
  document.addEventListener('tt:bots', renderDemo);
  renderWallet();
  renderDemo();
  renderWatch();
  renderFills();
  renderPositions();
  renderTg();
  initSettings();
  initData();
  if (location.hash === '#demo') setTimeout(function () { var d = $('#demo'); if (d) d.scrollIntoView({ block: 'start' }); }, 300);
})();
