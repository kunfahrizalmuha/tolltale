/*
 * Paper bots: a backtested strategy run forward on the demo account. The signal is the backtest's own (one shared
 * function), read on each closed 4 hour candle of the token's main pool; a change of signal fills at a live
 * Jupiter quote, toll included, against the test balances. Bots run while any Tolltale tab is open; a signal that
 * closed while every tab was shut fills at the next visit, at that moment's price, and the delay is recorded.
 */
(function () {
  'use strict';
  var TT = window.TT;
  var USDC = 'EPjFWdd5AufqSSqeM2qN1xzybapC8G4wEGGkZwyTDt1v';
  var BAR = 14400, KEY = 'tt-bots', LOCK = 'tt-bots-lock';

  function sma(a, n, i) { if (i + 1 < n) return null; var t = 0; for (var k = i - n + 1; k <= i; k++) t += a[k]; return t / n; }
  function rsi(c, n, i) {
    if (i < n) return null;
    var g = 0, l = 0;
    for (var k = i - n + 1; k <= i; k++) { var d = c[k] - c[k - 1]; if (d > 0) g += d; else l -= d; }
    return l === 0 ? 100 : 100 - 100 / (1 + g / l);
  }

  TT.strategy = {
    names: {
      sma: 'Trend: 6 and 30 bar moving average cross', breakout: 'Breakout: 20 bar high in, 10 bar low out',
      rsi: 'Mean reversion: RSI 14 under 30 in, over 55 out', hold: 'Buy and hold'
    },
    short: { sma: 'MA cross', breakout: 'Breakout', rsi: 'RSI reversion', hold: 'Buy and hold' },
    arrays: function (bars) {
      return { o: bars.map(function (b) { return b[1]; }), h: bars.map(function (b) { return b[2]; }), l: bars.map(function (b) { return b[3]; }), c: bars.map(function (b) { return b[4]; }) };
    },
    /* Whether to hold the token after candle j closes, given whether it is held now. The backtest and the bots both use this. */
    signal: function (strat, A, j, pos) {
      var c = A.c, h = A.h, l = A.l;
      if (strat === 'hold') return true;
      if (strat === 'sma') { var f = sma(c, 6, j), s = sma(c, 30, j); return f != null && s != null ? f > s : pos; }
      if (strat === 'breakout') {
        if (!pos && j >= 20) return c[j] > Math.max.apply(null, h.slice(j - 20, j));
        if (pos && j >= 10) return !(c[j] < Math.min.apply(null, l.slice(j - 10, j)));
        return pos;
      }
      var r = rsi(c, 14, j);
      if (r == null) return pos;
      return pos ? !(r > 55) : r < 30;
    }
  };

  function now() { return Math.floor(Date.now() / 1000); }

  TT.bots = {
    all: function () { try { return JSON.parse(localStorage.getItem(KEY) || '[]'); } catch (e) { return []; } },
    save: function (list) { try { localStorage.setItem(KEY, JSON.stringify(list.slice(0, 20))); } catch (e) { /* full */ } document.dispatchEvent(new CustomEvent('tt:bots')); },
    forMint: function (mint) { return TT.bots.all().filter(function (b) { return b.mint === mint && b.active; })[0] || null; },
    start: function (o) {
      if (!TT.demo.isOn()) TT.demo.setOn(true);
      var list = TT.bots.all().filter(function (b) { return !(b.mint === o.mint && b.active); });
      var b = { id: Date.now().toString(36), mint: o.mint, symbol: o.symbol, image: o.image || null, strat: o.strat, usd: o.usd, created: now(), active: true,
        pos: false, tokens: 0, cost: 0, realized: 0, tolls: 0, lastBar: 0, checked: 0, status: 'Waiting for the first check', trades: [] };
      list.unshift(b);
      TT.bots.save(list);
      setTimeout(TT.bots.tick, 300);
      return b;
    },
    /* Stops a bot; a held position is sold first at a live quote, so the result is final. */
    stop: function (id) {
      var list = TT.bots.all(), b = list.filter(function (x) { return x.id === id; })[0];
      if (!b) return Promise.resolve();
      var done = function () { b.active = false; b.status = 'Stopped'; b.stopped = now(); TT.bots.save(list); };
      if (!b.pos || !b.tokens) { done(); return Promise.resolve(); }
      return fill(b, 'sell', 'stopped by you', 0).then(done, function (e) { b.status = e.message; TT.bots.save(list); throw e; });
    },
    remove: function (id) { TT.bots.save(TT.bots.all().filter(function (x) { return x.id !== id; })); },
    /* Checks every active bot once. One tab at a time: a lock in storage keeps two open tabs from trading twice. */
    tick: function () {
      if (!TT.demo || !TT.demo.isOn()) return Promise.resolve();
      var list = TT.bots.all(), active = list.filter(function (b) { return b.active; });
      if (!active.length) return Promise.resolve();
      var lk = parseInt(localStorage.getItem(LOCK) || '0', 10);
      if (Date.now() - lk < 50000) return Promise.resolve();
      try { localStorage.setItem(LOCK, String(Date.now())); } catch (e) { return Promise.resolve(); }
      return active.reduce(function (p, b) { return p.then(function () { return step(b); }); }, Promise.resolve()).then(function () {
        TT.bots.save(list);
      }).finally(function () { try { localStorage.removeItem(LOCK); } catch (e) { /* ignore */ } });
    }
  };

  function step(b) {
    return TT.api('/api/token/' + b.mint + '/chart', { quiet: true, timeout: 40000 }).then(function (ch) {
      var bars = ch.series || [], t = now(), j = bars.length - 1;
      while (j >= 0 && bars[j][0] + BAR > t) j--;  // closed candles only
      b.checked = t;
      if (j < 1) { b.status = 'Not enough candles yet'; return; }
      var at = bars[j][0];
      if (at <= b.lastBar) { b.status = b.pos ? 'Holding' : 'Waiting for a signal'; return; }
      var want = TT.strategy.signal(b.strat, TT.strategy.arrays(bars), j, b.pos), first = !b.lastBar;
      b.lastBar = at;
      if (want === b.pos) { b.status = b.pos ? 'Holding' : 'Waiting for a signal'; return; }
      // On the first check the bot joins the strategy where it stands; after that each fill answers a new candle close.
      return fill(b, want ? 'buy' : 'sell', first ? 'joined: the strategy holds the token now' : 'signal on the ' + new Date((at + BAR) * 1000).toUTCString().slice(17, 22) + ' UTC close',
        first ? 0 : Math.max(0, t - (at + BAR)));
    }).catch(function (e) { b.status = 'Check failed: ' + e.message; });
  }

  /* One trade at a live Jupiter quote against the test balances, logged in the bot, the demo account and the journal. */
  function fill(b, side, reason, late) {
    var amount = side === 'buy' ? b.usd : b.tokens;
    return TT.api('/api/swap/quote?side=' + side + '&mint=' + b.mint + '&pay=' + USDC + '&amount=' + amount + '&slippageBps=100', { quiet: true, timeout: 40000 }).then(function (q) {
      try {
        TT.demo.swap({ side: side, inMint: q.in.mint, inAmount: q.in.amount, outMint: q.out.mint, outAmount: q.out.amount, tollPct: q.tollPct, tollUsd: q.tollUsd },
          { mint: b.mint, symbol: b.symbol, image: b.image });
      } catch (e) {
        b.status = 'Paused: ' + e.message;
        b.lastBar = 0;  // try again on the next check
        return;
      }
      var ts = now();
      TT.journal.add({ sig: 'bot-' + b.id + '-' + ts, demo: true, bot: b.id, ts: ts, side: side, mint: b.mint, symbol: b.symbol,
        inMint: q.in.mint, inAmount: q.in.amount, inUsd: q.in.usd, outMint: q.out.mint, outExpected: q.out.amount, outReceived: q.out.amount,
        outPriceUsd: q.out.priceUsd, outFair: q.out.fair, vsQuote: 0, toll: q.out.fair ? 1 - q.out.amount / q.out.fair : null, state: 'confirmed' });
      var px = side === 'buy' ? q.in.usd / q.out.amount : q.out.usd / q.in.amount;
      b.trades.unshift({ ts: ts, side: side, usd: side === 'buy' ? q.in.usd : q.out.usd, price: px, tollPct: q.tollPct, tollUsd: q.tollUsd, reason: reason, late: late });
      b.trades = b.trades.slice(0, 50);
      b.tolls += q.tollUsd > 0 ? q.tollUsd : 0;
      if (side === 'buy') { b.pos = true; b.tokens = q.out.amount; b.cost = q.in.usd; b.status = 'Holding'; }
      else { b.realized += q.out.usd - b.cost; b.pos = false; b.tokens = 0; b.cost = 0; b.status = 'Waiting for a signal'; }
    });
  }

  function boot() {
    if (!TT.bots.all().some(function (b) { return b.active; })) return;
    setTimeout(TT.bots.tick, 5000);
    setInterval(TT.bots.tick, 60000);
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
})();
