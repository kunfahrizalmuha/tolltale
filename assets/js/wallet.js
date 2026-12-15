/* Wallet desk: exit value of the bag, and an audit of past fills, 30 trades at a time. */
(function () {
  'use strict';
  var TT = window.TT, $ = TT.$, $$ = TT.$$;
  var ADDR = /^[1-9A-HJ-NP-Za-km-z]{32,44}$/;

  /* No address yet: paste or connect. */
  var form = $('[data-wallet-form]');
  if (form) {
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var v = $('#w-in').value.trim(), err = $('[data-wallet-err]');
      if (!ADDR.test(v)) { err.textContent = 'That is not a Solana address. It should be 32 to 44 letters and digits.'; return; }
      location.href = TT.url('/wallet/' + v);
    });
    document.addEventListener('tt:wallet', function (e) {
      if (e.detail && e.detail.address) TT.go(TT.url('/wallet/' + e.detail.address));
    });
    return;
  }

  var root = $('[data-address]');
  if (!root) return;
  var ADDRESS = root.getAttribute('data-address');
  var S = { days: 30, pages: [], summary: null, holdings: null, gen: 0, feeTries: {}, feeStop: {} };

  /* ---------- Exit value ---------- */
  function loadHoldings() {
    TT.api('/api/wallet/' + ADDRESS + '/holdings').then(function (d) {
      S.holdings = d;
      var host = $('[data-exit-value]');
      if (!d.holdings.length) {
        host.innerHTML = '<p class="muted">No Solana holdings above $1 in this wallet.</p>';
        $('[data-hold-body]').innerHTML = '<tr><td colspan="5" class="t-left muted">Nothing to price.</td></tr>';
        unwindPlan(d);
        return;
      }
      var gap = d.paperGapUsd, share = d.quotedUsd > 0 ? gap / d.quotedUsd : null;
      var priced = d.holdings.filter(function (h) { return h.status === 'quoted' || h.status === 'noroute' || h.status === 'cash'; }).length;
      var left = d.holdings.filter(function (h) { return h.status === 'skipped' || h.status === 'unquoted'; }).length;
      host.innerHTML = '<div class="slip slip-sm"><dl class="slip-lines">' +
        '<div><dt>Worth on paper, at market prices</dt><dd>' + TT.usd(d.totalUsd) + '</dd></div>' +
        '<div><dt>Priced with a live sell quote</dt><dd>' + TT.usd(d.quotedUsd) + '</dd></div>' +
        '<div><dt>Cash if it sold now</dt><dd>' + TT.usd(d.exitUsd) + '</dd></div>' +
        '</dl><div class="slip-total"><span>Lost by selling it all</span><b>' + TT.usd(gap) + '<small>' + TT.pct(share, 2) + '</small></b></div>' +
        '<p class="slip-note">Fees and price impact if every holding were sold into USDC at once, from Jupiter quotes ' + TT.ago(d.updated) + '. ' +
        'Covers the ' + TT.count(priced, 'holding') + ' priced with a quote (the 15 largest, plus dollar coins at face value)' + (left ? '; ' + TT.count(left, 'smaller holding is', 'smaller holdings are') + ' left out' : '') + '.</p></div>';
      TT.print(host.firstChild);
      var xn = $('[data-xtoll-note]');
      if (xn) xn.textContent = xTollNote();
      $('[data-hold-body]').innerHTML = d.holdings.slice(0, 40).map(function (h) {
        var st = h.status === 'noroute' ? '<span class="lv-fail">Cannot be sold right now: ' + TT.esc(h.error || '') + '</span>' :
          h.status === 'unquoted' ? '<span class="muted">Not measured: Jupiter did not answer in time. Refresh in a minute.</span>' :
          h.status === 'cash' ? '<span class="muted">Already cash (stablecoin)</span>' : h.status === 'skipped' ? '<span class="muted">Not quoted (outside the top 15)</span>' :
          (h.lag ? '<span class="lv-watch">Listed price lags: listed at ' + TT.usd(h.listedUsd) + ', sells for more.</span> ' : '') + TT.esc(h.route || '');
        return '<tr><td class="t-left"><a class="tokcell" href="' + TT.url('/token/' + h.mint) + '">' + TT.logo(h.mint, h.symbol, null, 26) + '<span><b>' + TT.esc(h.symbol) + '</b><small>' + TT.amount(h.balance) + (h.wrapped ? ' wrapped SOL' : '') + '</small></span></a></td>' +
          // The reason column is hidden on phones, so a cell with no number says why in a few words.
          '<td>' + (h.exitUsd != null ? TT.usd(h.exitUsd) : h.status === 'unquoted' ? TT.why('no answer yet') + '<span class="cell-sub cell-why">refresh in a minute</span>' : TT.why('not quoted') + '<span class="cell-sub cell-why">only the 15 largest are</span>') + '</td>' +
          '<td class="toll">' + (h.toll == null ? TT.why('not measured', 'No sell quote, so the loss is not known') : TT.pctSmart(h.toll)) + '</td>' +
          '<td>' + TT.usd(h.valueUsd) + '</td><td class="t-left hide-md small muted">' + st + '</td></tr>';
      }).join('');
      unwindPlan(d);
    }).catch(function (e) {
      $('[data-exit-value]').innerHTML = TT.errorBox(e.message, loadHoldings);
      $('[data-hold-body]').innerHTML = '<tr><td colspan="5" class="t-left err">' + TT.esc(e.message) + '</td></tr>';
      var uw = $('[data-uw]');
      if (uw) uw.innerHTML = '<p class="err small">' + TT.esc(e.message) + '</p>';
    });
  }

  /* ---------- PnL ---------- */
  function loadPnl() {
    TT.api('/api/wallet/' + ADDRESS + '/pnl').then(function (d) {
      var p = d.pnl, host = $('[data-pnl]');
      if (!p) { host.innerHTML = '<p class="muted">CoinGecko has no PnL for this wallet on Solana.</p>'; return; }
      var r = parseFloat(p.total_realized_pnl_usd), u = parseFloat(p.total_unrealized_pnl_usd);
      host.innerHTML = '<dl class="stats"><div><dt>Profit already taken (realized)</dt><dd class="' + TT.signCls(r) + '">' + TT.usd(r, { signed: true }) + '</dd></div>' +
        '<div><dt>On paper now (unrealized)</dt><dd class="' + TT.signCls(u) + '">' + TT.usd(u, { signed: true }) + '</dd></div>' +
        '<div><dt>Tokens traded</dt><dd>' + TT.num(p.total_tokens) + '</dd></div></dl>';
    }).catch(function (e) { $('[data-pnl]').innerHTML = '<p class="err small">' + TT.esc(e.message) + '</p>'; });
  }

  /* ---------- Audit ---------- */
  function setNote(t) { var n = $('[data-audit-note]'); if (n) n.textContent = t; }
  function loadTrades() {
    S.pages = [];
    S.gen++;
    S.feeTries = {};
    S.feeStop = {};
    $('[data-audit-slip]').innerHTML = '<p class="loading-note" data-audit-note>Pulling ' + S.days + ' days of trades from CoinGecko.</p><div class="skel-lines"><i></i><i></i><i></i><i></i><i></i><i></i></div>';
    $('[data-more]').hidden = true;
    TT.api('/api/wallet/' + ADDRESS + '/trades?days=' + S.days).then(function (t) {
      S.summary = t;
      if (!t.txCount) {
        $('[data-audit-slip]').innerHTML = '<p class="muted">No swaps by this wallet in the last ' + S.days + ' days. Try the other period, or a wallet that trades.</p>';
        ['[data-buckets]', '[data-dexes]'].forEach(function (s) { $(s).innerHTML = '<p class="muted small">Nothing to show.</p>'; });
        $('[data-advice]').innerHTML = '<li class="muted">No trades to learn from in this period.</li>';
        $('[data-fills-body]').innerHTML = '<tr><td colspan="7" class="t-left muted">No trades in this period.</td></tr>';
        return;
      }
      $('[data-audit-scope]').textContent = TT.num(t.txCount) + (t.txCount === 1 ? ' swap, ' : ' swaps, ') + TT.usd(t.volumeUsd, { compact: true }).replace(/<[^>]+>/g, '') + ' traded' + (t.truncated ? ' (newest 1,200 legs)' : '');
      setNote(t.txCount === 1 ? 'Found 1 swap. Checking it against the pool\'s own trades in the minute before it. This takes a few seconds.' : 'Found ' + TT.num(t.txCount) + ' swaps. Checking the ' + Math.min(30, t.txCount) + ' largest against each pool\'s own trades in the minute before them. This takes 5 to 15 seconds.');
      loadAudit(1);
    }).catch(function (e) {
      $('[data-audit-slip]').innerHTML = TT.errorBox(e.message, loadTrades);
    });
  }
  function loadAudit(page) {
    var btn = $('[data-next]');
    if (page > 1) { btn.setAttribute('aria-busy', 'true'); btn.textContent = 'Auditing trades ' + ((page - 1) * 30 + 1) + ' to ' + page * 30 + '...'; }
    var gen = S.gen;
    TT.api('/api/wallet/' + ADDRESS + '/audit?days=' + S.days + '&page=' + page + '&wait=3', { timeout: 120000 }).then(function (a) {
      if (page > 1) { btn.removeAttribute('aria-busy'); }
      if (gen !== S.gen) return; // the period was switched while this page was asked for
      S.pages[page - 1] = a;
      render();
      fillFees(page, gen);
    }).catch(function (e) {
      if (gen !== S.gen) { btn.removeAttribute('aria-busy'); return; }
      if (page === 1) $('[data-audit-slip]').innerHTML = TT.errorBox(e.message, function () { loadAudit(1); });
      else { btn.removeAttribute('aria-busy'); btn.textContent = 'Audit the next 30 trades'; TT.toast(e.message, true); }
    });
  }
  /* Network fees the Solana node had no turn for yet. The server keeps no audit with fees missing and takes its turns
     with the node itself (up to 14 seconds a request), so asking again a few times fills them in. */
  function fillFees(page, gen) {
    var a = S.pages[page - 1];
    if (!a || !a.summary.feesMissingTx) return;
    var tries = S.feeTries[page] = (S.feeTries[page] || 0) + 1;
    if (tries > 6) { S.feeStop[page] = true; render(true); return; }
    setTimeout(function () {
      if (gen !== S.gen) return;
      TT.api('/api/wallet/' + ADDRESS + '/audit?days=' + S.days + '&page=' + page, { timeout: 120000 }).then(function (b) {
        if (gen !== S.gen) return;
        S.pages[page - 1] = b;
        render(true);
        fillFees(page, gen);
      }).catch(function () {
        if (gen === S.gen) fillFees(page, gen);
      });
    }, 1000);
  }
  function feesAsking() {
    return S.pages.some(function (p, i) { return p && p.summary.feesMissingTx && !S.feeStop[i + 1]; });
  }
  function merge() {
    var keys = ['analyzedTx', 'measuredTx', 'unmeasuredTx', 'extremeTx', 'feesMissingTx', 'volumeUsd', 'measuredVolumeUsd', 'poolUsd', 'sandwichUsd', 'sandwichedTx', 'betterThanMidTx', 'feesUsd', 'tipsUsd', 'totalUsd'];
    var s = {}, buckets = {}, dexes = {}, txs = [], advice = [];
    keys.forEach(function (k) { s[k] = 0; });
    S.pages.forEach(function (p) {
      if (!p) return;
      keys.forEach(function (k) { s[k] += p.summary[k] || 0; });
      p.buckets.forEach(function (b) { var x = buckets[b.label] || (buckets[b.label] = { label: b.label, n: 0, volumeUsd: 0, costUsd: 0 }); x.n += b.n; x.volumeUsd += b.volumeUsd; x.costUsd += b.costUsd; });
      p.dexes.forEach(function (b) { var x = dexes[b.dex] || (dexes[b.dex] = { dex: b.dex, n: 0, volumeUsd: 0, costUsd: 0 }); x.n += b.n; x.volumeUsd += b.volumeUsd; x.costUsd += b.costUsd; });
      txs = txs.concat(p.txs);
      advice = p.advice;
    });
    s.poolBps = s.measuredVolumeUsd > 0 ? (s.poolUsd + s.sandwichUsd) / s.measuredVolumeUsd * 10000 : null;
    var order = ['Under $100', '$100 to $1k', '$1k to $10k', '$10k and up'];
    return {
      s: s,
      buckets: order.filter(function (l) { return buckets[l]; }).map(function (l) { return buckets[l]; }),
      dexes: Object.keys(dexes).map(function (k) { return dexes[k]; }).sort(function (a, b) { return b.volumeUsd - a.volumeUsd; }),
      txs: txs, advice: advice
    };
  }
  /* Cost as a share of the money traded, in percent (the plain form of basis points). */
  function bps(cost, vol) {
    if (!(vol > 0)) return 'none';
    var p = cost / vol * 100;
    return '<span data-tip="' + (p * 100).toFixed(1) + ' basis points">' + (Math.abs(p) < 0.1 ? p.toFixed(3) : p.toFixed(2)) + '%</span>';
  }
  /* The fee line and what it covers. While fees are still coming in, say so; when the page stops asking, say what is left out. */
  function feeNote(s, asking) {
    var have = s.analyzedTx - s.feesMissingTx, left = s.feesMissingTx;
    if (!left) return '';
    var swaps = function (n) { return n + (n === 1 ? ' swap' : ' swaps'); };
    return '<p class="slip-note" data-fee-note>Network fees are in for ' + have + ' of ' + swaps(s.analyzedTx) + '. ' + (asking ?
      'Solana lets this site read only a few transactions every 10 seconds, so the fees of the other ' + swaps(left) + ' are still on their way. They are added here by themselves.' :
      'The fees of the other ' + swaps(left) + ' could not be read from Solana right now, so the fee line and the hidden cost leave them out. Open this page again in a minute to add them.') + '</p>';
  }
  function feeCell(tx, asking) {
    if (tx.feeUsd == null) return '<span class="muted">' + (asking ? 'loading' : 'not loaded') + '</span>';
    return TT.usd((tx.feeUsd || 0) + (tx.tipUsd || 0), { fine: true });
  }
  /* keep: only the totals and the fee cells change (a fee refresh), so rows the reader opened stay open. */
  function render(keep) {
    var m = merge(), s = m.s, t = S.summary, last = S.pages[S.pages.length - 1];
    var allVol = t.volumeUsd, asking = feesAsking();
    var rate = s.measuredVolumeUsd > 0 ? (s.poolUsd + s.sandwichUsd) / s.measuredVolumeUsd : null;
    // Fees and tips per swap, from the swaps whose fees are in.
    var feeKnown = s.analyzedTx - s.feesMissingTx;
    var feeRate = feeKnown > 0 ? (s.feesUsd + s.tipsUsd) / feeKnown : 0;
    var projected = rate != null ? rate * allVol + feeRate * t.txCount : null;
    var slip = $('[data-audit-slip]');
    slip.innerHTML =
      '<p class="slip-title">' + (s.analyzedTx >= t.txCount ? (t.txCount === 1 ? '1 swap' : 'All ' + TT.num(t.txCount) + ' swaps') : s.analyzedTx + ' largest of ' + TT.num(t.txCount) + ' swaps') + ', ' + S.days + ' days</p>' +
      '<dl class="slip-lines">' +
      '<div><dt>Money traded, checked</dt><dd>' + TT.usd(s.volumeUsd) + ' <span class="muted">' + TT.pct(allVol > 0 ? s.volumeUsd / allVol : null, 0) + ' of all</span></dd></div>' +
      '<div><dt>Pool fees and price moves</dt><dd>' + TT.usd(s.poolUsd) + '</dd></div>' +
      '<div><dt>Taken by sandwich bots, ' + s.sandwichedTx + ' trade' + (s.sandwichedTx === 1 ? '' : 's') + '</dt><dd>' + TT.usd(s.sandwichUsd) + '</dd></div>' +
      '<div><dt>Network and priority fees' + (s.feesMissingTx ? ', ' + feeKnown + ' of ' + s.analyzedTx + ' swaps' + (asking ? ' so far' : '') : '') + '</dt><dd>' + TT.usd(s.feesUsd, { fine: true }) + '</dd></div>' +
      '<div><dt>Jito tips</dt><dd>' + TT.usd(s.tipsUsd, { fine: true }) + '</dd></div>' +
      '</dl>' +
      '<div class="slip-total"><span>Hidden cost</span><b>' + TT.usd(s.totalUsd) + '<small>' + bps(s.poolUsd + s.sandwichUsd, s.measuredVolumeUsd) + ' of the money</small></b></div>' +
      feeNote(s, asking) +
      (projected != null && t.txCount > s.analyzedTx ? '<p class="slip-note">If the other ' + (t.txCount - s.analyzedTx === 1 ? 'swap costs' : TT.num(t.txCount - s.analyzedTx) + ' swaps cost') + ' the same rate, the ' + S.days + ' day toll is about ' + TT.usd(projected) + '.</p>' : '') +
      (s.unmeasuredTx || s.extremeTx ? '<p class="slip-note">' + (s.unmeasuredTx ? s.unmeasuredTx + ' trade' + (s.unmeasuredTx > 1 ? 's' : '') + ' had no other trade in the pool in the minute before, so no benchmark. ' : '') + (s.extremeTx ? s.extremeTx + ' moved more than 50% against the benchmark and are left out of the total.' : '') + '</p>' : '') +
      '<p class="slip-note">Measured against each pool\'s own trades from CoinGecko. ' + s.betterThanMidTx + ' fill' + (s.betterThanMidTx === 1 ? '' : 's') + ' beat the benchmark. <a href="' + TT.url('/method#audit') + '">How this works</a></p>';
    if (!keep) TT.print(slip);
    $('[data-advice]').innerHTML = (m.advice || []).map(function (a) { return '<li>' + TT.esc(a) + '</li>'; }).join('') || '<li class="muted">Nothing stands out.</li>';
    // The share lost comes right after the name: on a phone it is the column in view.
    $('[data-buckets]').innerHTML = table(['Size', 'Share lost', 'Cost', 'Trades', 'Money traded'], m.buckets.map(function (b) {
      return ['<b>' + TT.esc(b.label) + '</b>', '<span class="toll">' + bps(b.costUsd, b.volumeUsd) + '</span>', TT.usd(b.costUsd), b.n, TT.usd(b.volumeUsd, { compact: true })];
    }));
    $('[data-dexes]').innerHTML = table(['Exchange', 'Share lost', 'Cost', 'Trades', 'Money traded'], m.dexes.slice(0, 8).map(function (b) {
      return ['<b>' + TT.esc(TT.dexName(b.dex)) + '</b>', '<span class="toll">' + bps(b.costUsd, b.volumeUsd) + '</span>', TT.usd(b.costUsd), b.n, TT.usd(b.volumeUsd, { compact: true })];
    }));
    var bySig = {}, cells = $$('[data-fills-body] [data-fee-sig]');
    m.txs.forEach(function (tx) { bySig[tx.sig] = tx; });
    if (keep && cells.length === m.txs.length && cells.every(function (el) { return bySig[el.getAttribute('data-fee-sig')]; })) {
      cells.forEach(function (el) { el.innerHTML = feeCell(bySig[el.getAttribute('data-fee-sig')], asking); });
      $$('[data-fills-body] [data-toll-sig]').forEach(function (el) { var tx = bySig[el.getAttribute('data-toll-sig')]; if (tx) el.innerHTML = tollCell(tx); });
    } else {
      renderFills(m.txs, asking);
    }
    var more = $('[data-more]');
    more.hidden = !(last && last.page < last.pages);
    $('[data-next]').textContent = 'Audit the next 30 trades (' + Math.min(t.txCount, S.pages.length * 30) + ' of ' + TT.num(t.txCount) + ' done)';
  }
  function table(head, rows) {
    if (!rows.length) return '<p class="muted small">No measured trades.</p>';
    return '<div class="table-wrap"><table class="data"><thead><tr>' + head.map(function (h, i) { return '<th' + (i ? '' : ' class="t-left"') + '>' + h + '</th>'; }).join('') + '</tr></thead><tbody>' +
      rows.map(function (r) { return '<tr>' + r.map(function (c, i) { return '<td' + (i ? '' : ' class="t-left"') + '>' + c + '</td>'; }).join('') + '</tr>'; }).join('') + '</tbody></table></div>';
  }
  function pair(tx) {
    var a = tx.inSymbol || TT.short(tx.in), b = tx.outSymbol || TT.short(tx.out);
    if (tx.in === tx.out) return '<span class="pair"><span>' + TT.logo(tx.in, a, null, 20) + TT.esc(a) + ' loop</span></span>';
    return '<span class="pair"><span>' + TT.logo(tx.in, a, null, 20) + TT.esc(a) + '</span> <span><span class="muted">to</span> ' + TT.logo(tx.out, b, null, 20) + TT.esc(b) + '</span></span>';
  }
  function tollCell(tx) {
    var better = tx.measured && tx.tollUsd < 0;
    return tx.extreme ? TT.why('left out', 'Moved more than 50% against the benchmark, so it is left out of the total') : !tx.measured ? TT.why('no benchmark', 'No other trade in this pool in the minute before, so there is nothing to measure it against') :
      '<b class="' + (better ? 'up' : 'toll') + '">' + TT.usd(tx.tollUsd, { fine: Math.abs(tx.tollUsd) < 1 }) + '</b> <span class="cell-sub">' + (better ? 'beat the mid by ' + TT.pct(-tx.tollPct, 2) : TT.pct(tx.tollPct, 2)) + '</span>';
  }
  function renderFills(txs, asking) {
    var body = $('[data-fills-body]');
    body.innerHTML = txs.map(function (tx, i) {
      var bots = tx.sandwichUsd > 0 ? '<span class="chip chip-fail">sandwiched ' + TT.usd(tx.sandwichUsd) + '</span>' : '<span class="muted">none</span>';
      var legs = tx.legs.map(function (l) {
        var c = l.ok ? (TT.pct(l.costPct, 3, true) + ' vs ' + (l.method === 'mid' ? 'mid of ' : 'last of ') + l.peers + ' prior trades' + (l.sandwich ? ', bot ' + TT.short(l.sandwich.attacker) : '')) : TT.esc(l.why);
        var rp = l.pool && l.token && l.fillUsd > 0 && l.ts ? ' <button class="link-btn inline small" type="button" data-replay="' + TT.esc(l.pool) + '|' + l.ts + '|' + TT.esc(l.token) + '|' + l.fillUsd + '">Replay 4 minutes</button><div data-replay-out hidden></div>' : '';
        return '<tr class="leg" data-leg="' + i + '" hidden><td class="t-left" colspan="2">' + TT.esc(TT.dexName(l.dex)) + ' leg, ' + TT.usd(l.usd) + '</td><td class="t-left" colspan="5">' + c + rp + '</td></tr>';
      }).join('');
      return '<tr><td class="t-left"><button class="exp" type="button" aria-expanded="false" data-exp="' + i + '">' + pair(tx) + '</button></td>' +
        '<td>' + TT.usd(tx.volumeUsd, { cents: false }) + '</td><td data-toll-sig="' + TT.esc(tx.sig) + '">' + tollCell(tx) + '</td><td class="hide-sm">' + (tx.measured ? TT.usd(tx.poolUsd, { fine: Math.abs(tx.poolUsd) < 1 }) : TT.why('no benchmark')) + '</td>' +
        '<td class="hide-sm">' + bots + '</td><td class="hide-md" data-fee-sig="' + TT.esc(tx.sig) + '">' + feeCell(tx, asking) + '</td>' +
        '<td class="t-left hide-md"><a href="https://solscan.io/tx/' + encodeURIComponent(tx.sig) + '\" target="_blank" rel="noopener">' + TT.when(tx.ts) + '</a></td></tr>' + legs;
    }).join('');
    $$('[data-exp]', body).forEach(function (b) {
      b.addEventListener('click', function () {
        var open = b.getAttribute('aria-expanded') !== 'true';
        b.setAttribute('aria-expanded', open ? 'true' : 'false');
        $$('[data-leg="' + b.getAttribute('data-exp') + '"]', body).forEach(function (r) { r.hidden = !open; });
      });
    });
    $$('[data-replay]', body).forEach(function (b) { b.addEventListener('click', function () { replay(b); }); });
  }

  /* ---------- Second-by-second replay of one fill ---------- */
  function replay(btn) {
    var p = btn.getAttribute('data-replay').split('|'), out = btn.nextElementSibling;
    var pool = p[0], ts = +p[1], token = p[2], fill = +p[3];
    if (!out.hidden && out.innerHTML) { out.hidden = true; btn.textContent = 'Replay 4 minutes'; return; }
    out.hidden = false;
    btn.textContent = 'Hide replay';
    out.innerHTML = '<div class="replay"><p class="loading-note">Loading 15 second candles around the fill.</p></div>';
    TT.api('/api/replay?pool=' + pool + '&ts=' + ts + '&token=' + token).then(function (d) {
      var c = (d.candles || []).filter(function (k) { return k[4] > 0; });
      if (c.length < 2) { out.innerHTML = '<div class="replay"><p class="muted small">CoinGecko has no second-level candles for this pool at that time.</p></div>'; return; }
      var W = 600, H = 140, pl = 6, pr = 6, pt = 10, pb = 18;
      var lo = Math.min.apply(null, c.map(function (k) { return k[3]; }).concat([fill])), hi = Math.max.apply(null, c.map(function (k) { return k[2]; }).concat([fill]));
      if (hi === lo) { hi *= 1.001; lo *= 0.999; }
      var t0 = c[0][0], t1 = c[c.length - 1][0] + 15;
      var X = function (t) { return pl + (t - t0) / (t1 - t0) * (W - pl - pr); }, Y = function (v) { return pt + (hi - v) / (hi - lo) * (H - pt - pb); };
      var bw = Math.max(2, (W - pl - pr) / c.length * 0.6);
      var bars = c.map(function (k) {
        var x = X(k[0] + 7.5), up = k[4] >= k[1];
        var tip = new Date(k[0] * 1000).toLocaleTimeString('en-US', { hour12: false }) + ': open ' + TT.pricePlain(k[1]) + ', high ' + TT.pricePlain(k[2]) + ', low ' + TT.pricePlain(k[3]) + ', close ' + TT.pricePlain(k[4]);
        return '<g class="candle" data-tip="' + TT.esc(tip) + '"><rect class="hit" x="' + (x - bw).toFixed(1) + '" y="0" width="' + (bw * 2).toFixed(1) + '" height="' + H + '" fill="transparent"/><line x1="' + x.toFixed(1) + '" x2="' + x.toFixed(1) + '" y1="' + Y(k[2]).toFixed(1) + '" y2="' + Y(k[3]).toFixed(1) + '" stroke="var(--faint)" stroke-width="1"/>' +
          '<rect x="' + (x - bw / 2).toFixed(1) + '" y="' + Y(Math.max(k[1], k[4])).toFixed(1) + '" width="' + bw.toFixed(1) + '" height="' + Math.max(1, Math.abs(Y(k[1]) - Y(k[4]))).toFixed(1) + '" fill="' + (up ? 'var(--up)' : 'var(--down)') + '"/></g>';
      }).join('');
      var fx = X(Math.min(Math.max(ts, t0), t1)), fy = Y(fill);
      var near = c.reduce(function (b, k) { return Math.abs(k[0] + 7.5 - ts) < Math.abs(b[0] + 7.5 - ts) ? k : b; }, c[0]);
      var vs = near[4] > 0 ? fill / near[4] - 1 : null;
      out.innerHTML = '<div class="replay"><svg viewBox="0 0 ' + W + ' ' + H + '" preserveAspectRatio="none" role="img" aria-label="15 second candles around the fill">' + bars +
        '<line x1="' + fx.toFixed(1) + '" x2="' + fx.toFixed(1) + '" y1="' + pt + '" y2="' + (H - pb) + '" stroke="var(--toll)" stroke-dasharray="3 3"/>' +
        '<circle cx="' + fx.toFixed(1) + '" cy="' + fy.toFixed(1) + '" r="5" fill="var(--toll)" stroke="var(--bg)" stroke-width="2"/></svg>' +
        '<div class="legend"><span><i style="background:var(--toll)"></i>Your fill ' + TT.price(fill) + '</span><span>Candle close at that moment ' + TT.price(near[4]) + (vs == null ? '' : ' (' + TT.pct(vs, 2, true) + ')') + '</span><span>' + TT.when(t0) + ' to ' + TT.when(t1) + '</span></div>' +
        '<p class="src">15 second candles: CoinGecko pool OHLCV by the second.</p></div>';
    }).catch(function (e) { out.innerHTML = '<div class="replay"><p class="err small">' + TT.esc(e.message) + '</p></div>'; });
  }

  /* ---------- Unwind plan for the whole wallet ---------- */
  function unwindPlan(d) {
    var host = $('[data-uw]');
    if (!host) return;
    var list = d.holdings.filter(function (h) { return h.status !== 'cash' && h.toll != null && h.valueUsd >= 50; })
      .sort(function (a, b) { return (b.valueUsd - (b.exitUsd || 0)) - (a.valueUsd - (a.exitUsd || 0)); }).slice(0, 5);
    if (!list.length) { host.innerHTML = '<p class="muted">Nothing here needs a plan: every quoted holding sells in one go for a small toll, or the wallet holds only stablecoins.</p>'; return; }
    host.innerHTML = '<p class="loading-note">Planning a sale in steps for the ' + TT.count(list.length, 'holding') + ' that lose the most when sold at once.</p><div class="uw-list">' + list.map(function (h) {
      return '<div class="uw-item" data-uw-m="' + h.mint + '"><a class="tokcell" href="' + TT.url('/token/' + h.mint) + '">' + TT.logo(h.mint, h.symbol, null, 26) + '<span><b>' + TT.esc(h.symbol) + '</b><small>' + TT.usd(h.valueUsd) + ' held</small></span></a>' +
        '<div class="uw-num"><b class="toll">' + TT.usd(h.valueUsd - (h.exitUsd || 0)) + '</b><small>toll if sold at once</small></div><p><i class="sk w80"></i></p></div>';
    }).join('') + '</div>';
    var i = 0;
    // One holding at a time: each plan quotes several sizes on Jupiter, and the shared limit is per IP.
    function plan(h, el, tries) {
      return TT.api('/api/token/' + h.mint + '/unwind?usd=' + Math.round(h.valueUsd) + '&maxLoss=0.01', { timeout: 90000 }).catch(function (e) {
        // A full Jupiter minute clears within a minute: wait and ask once more before giving up on this holding.
        if (tries < 1 && /rate limit|busy/i.test(e.message)) {
          el.textContent = 'Jupiter is busy; trying again in 20 seconds.';
          return new Promise(function (r) { setTimeout(r, 20000); }).then(function () { return plan(h, el, tries + 1); });
        }
        throw e;
      });
    }
    (function next() {
      if (i >= list.length) { var n = $('.loading-note', host); if (n) n.remove(); return; }
      var h = list[i++], el = $('[data-uw-m="' + h.mint + '"] p', host);
      plan(h, el, 0).then(function (u) {
        var s = u && u.split, link = ' <a href="' + TT.url('/token/' + h.mint + '#unwind') + '">Open the planner</a>';
        if (!u || !u.found || !s) { el.innerHTML = 'No plan: Jupiter could not quote this size.' + link; return; }
        var pace = u.pace && u.pace.days != null ? ', paced over ' + (u.pace.days < 1 ? TT.count(Math.max(1, Math.round(u.pace.days * 24)), 'hour') : u.pace.days.toFixed(1) + ' days') + ' at 10% of daily volume' : '';
        el.innerHTML = s.tranches <= 1 ? 'One sale is fine: it stays under 1% loss.' + link :
          'Sell in ' + s.tranches + ' parts (tranches) of about ' + TT.usd(s.trancheUsd, { cents: false }) + ', each under 1% loss' + pace + '. Keeps <b class="up">' + TT.usd(s.savedUsd) + '</b> that one sale would give away.' + link;
      }).catch(function (e) {
        el.innerHTML = TT.esc(e.message) + ' <button class="btn btn-line btn-sm" type="button">Try again</button>';
        var again = $('button', el);
        TT.cooldown(again, TT.retryIn(e.message), 'Try again');
        again.addEventListener('click', function () {
          el.innerHTML = '<i class="sk w80"></i>';
          plan(h, el, 1).then(function () { unwindPlan(d); }, function (x) { el.textContent = x.message; });
        });
      }).then(next);
    })();
  }

  /* ---------- Controls ---------- */
  $$('[data-days] [data-d]').forEach(function (b) {
    b.addEventListener('click', function () {
      var d = +b.getAttribute('data-d');
      if (d === S.days) return;
      S.days = d;
      $$('[data-days] [data-d]').forEach(function (x) { x.setAttribute('aria-checked', x === b ? 'true' : 'false'); });
      loadTrades();
    });
  });
  $('[data-next]').addEventListener('click', function () { loadAudit(S.pages.length + 1); });
  $('[data-share]').addEventListener('click', function () {
    var m = S.pages.length ? merge() : null;
    var text = m ? 'My Solana fills paid a toll of $' + m.s.totalUsd.toFixed(2) + ' on the ' + m.s.analyzedTx + ' largest swaps of the last ' + S.days + ' days' +
      (m.s.sandwichedTx ? ', ' + m.s.sandwichedTx + ' of them sandwiched by bots' : '') + '. Audit yours on Tolltale' : 'Audit what your Solana trades really cost on Tolltale';
    TT.share(text, location.href);
  });

  /* The profit tab's cost of selling covers only holdings with both a buy price and a sell quote, so it can be smaller
     than the loss on the Holdings tab, which covers every quoted holding. The card says which is which. */
  function xTollNote() {
    var d = S.xpnl, all = S.holdings ? S.holdings.paperGapUsd : null;
    if (!d) return '';
    return 'selling the ' + TT.count(d.measured, 'holding') + ' with a known buy price today' +
      (all != null && Math.abs(all - d.exitToll) >= 1 ? '. Selling everything quoted loses ' + TT.usd(all).replace(/<[^>]+>/g, '') + ' (see Holdings)' : '');
  }
  function loadExitPnl() {
    var host = $('[data-xpnl]');
    if (!host) return;
    TT.api('/api/wallet/' + ADDRESS + '/exitpnl', { timeout: 90000 }).then(function (d) {
      if (!d.found) { host.innerHTML = '<p class="muted">CoinGecko has no PnL for this wallet.</p>'; return; }
      if (!d.rows.length) { host.innerHTML = '<p class="muted">Nothing held above $1 with a known buy price. Profit already taken, all time: ' + TT.usd(d.realized, { signed: true }) + '.</p>'; return; }
      S.xpnl = d;
      // Why a cell has no number, in a few words: no buy price, or no sell quote.
      var noQuote = function (r) {
        return r.status === 'skipped' ? TT.why('not quoted') + '<span class="cell-sub cell-why">only the 15 largest are</span>' :
          r.status === 'unquoted' ? TT.why('no answer yet') + '<span class="cell-sub cell-why">refresh in a minute</span>' : TT.why('no quote');
      };
      var noBuy = TT.why('no buy price', 'CoinGecko has no average buy price for this token in this wallet');
      host.innerHTML = '<div class="sumcards xpnl-cards"><div class="sumcard"><span class="lbl">Profit or loss on paper</span><b class="' + TT.signCls(d.heldUnrealized) + '">' + TT.usd(d.heldUnrealized, { signed: true }) + '</b><small>' + TT.count(d.measured, 'holding') + ' with a buy price and a sell quote</small></div>' +
        '<div class="sumcard"><span class="lbl">Cost of selling now</span><b class="toll">' + TT.usd(-d.exitToll) + '</b><small data-xtoll-note>' + xTollNote() + '</small></div>' +
        '<div class="sumcard"><span class="lbl">What it could take home</span><b class="' + TT.signCls(d.heldAfterExit) + '">' + TT.usd(d.heldAfterExit, { signed: true }) + '</b><small>exit PnL: the profit it could bank today</small></div></div>' +
        '<div class="table-wrap"><table class="data"><thead><tr><th class="t-left">Token</th><th>Takes home</th><th>On paper</th><th>Cost of selling</th><th>Value</th><th class="hide-sm">Average buy</th></tr></thead><tbody>' +
        d.rows.map(function (r) {
          return '<tr><td class="t-left"><a class="tokcell" href="' + TT.url('/token/' + r.mint) + '">' + TT.logo(r.mint, r.symbol, null, 22) + '<span><b>' + TT.esc(r.symbol) + '</b>' + (r.parts > 1 ? '<small>native and wrapped</small>' : '') + '</span></a></td>' +
            '<td><b class="' + TT.signCls(r.afterExit) + '">' + (r.afterExit != null ? TT.usd(r.afterExit, { signed: true }) : r.unrealized == null ? noBuy : noQuote(r)) + '</b></td>' +
            '<td class="' + TT.signCls(r.unrealized) + '">' + (r.unrealized == null ? noBuy : TT.usd(r.unrealized, { signed: true })) + '</td>' +
            '<td class="toll">' + (r.exitToll == null ? noQuote(r) : TT.usd(-r.exitToll)) + '</td><td>' + TT.usd(r.valueUsd) + '</td>' +
            '<td class="hide-sm">' + (r.avgBuy ? TT.price(r.avgBuy) : noBuy) + '</td></tr>';
        }).join('') + '</tbody></table></div><p class="src">PnL by wallet: CoinGecko API. Exit quotes: Jupiter.</p>';
    }).catch(function (e) { host.innerHTML = '<p class="err small">' + TT.esc(e.message) + '</p>'; });
  }

  loadHoldings();
  loadExitPnl();
  loadPnl();
  loadTrades();
})();
