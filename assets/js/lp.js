/* LP pair planner: every pool of a pair, 30 days of fees against impermanent loss. */
(function () {
  'use strict';
  var TT = window.TT, $ = TT.$;
  var S = { mint: TT.MINT_SOL };
  var input = $('[data-lp] [data-in="q"]');
  TT.tokenPicker(input, function (t) { S.mint = t.mint; $('[data-lp] [data-in="quote"]').innerHTML = '<option value="">Most pools</option>'; run(); });
  function card(label, html, note) { return '<div class="sumcard"><span class="lbl">' + label + '</span><b>' + html + '</b><small>' + (note || '') + '</small></div>'; }
  function run(e) {
    if (e) e.preventDefault();
    if (input.dataset.mint) S.mint = input.dataset.mint;
    var out = $('[data-lp-out]'), btn = $('[data-lp-btn]');
    var quote = $('[data-lp] [data-in="quote"]').value, usd = parseFloat($('[data-lp] [data-in="usd"]').value) || 10000;
    btn.setAttribute('aria-busy', 'true');
    out.innerHTML = '<p class="loading-note">Reading 30 days of daily candles for every pool of the pair and each DEX\'s fee tier.</p><div class="skel-lines"><i></i><i></i><i></i><i></i></div>';
    TT.api('/api/lp/' + S.mint + '?quote=' + encodeURIComponent(quote) + '&usd=' + usd, { timeout: 90000 }).then(function (d) {
      if (!d.found || !d.pools) { out.innerHTML = '<p class="muted">No pools found for this token.</p>'; return; }
      var sel = $('[data-lp] [data-in="quote"]');
      sel.innerHTML = d.pairs.slice(0, 8).map(function (q) { return '<option value="' + TT.esc(q) + '"' + (q === d.quote ? ' selected' : '') + '>' + TT.esc(q) + '</option>'; }).join('');
      $('[data-lp-scope]').textContent = d.token + ' / ' + d.quote + ', a ' + TT.usd(d.positionUsd, { cents: false }).replace(/<[^>]+>/g, '') + ' full-range position';
      var withFee = d.pools.filter(function (p) { return p.netUsd != null; });
      var best = withFee[0], first = d.pools.filter(function (p) { return p.ilUsd != null; })[0], il = first ? first.ilUsd : null;
      var cards = $('[data-lp-cards]');
      cards.hidden = false;
      cards.innerHTML = card('Best pool over 30 days', best ? TT.esc(best.dex) + ' ' + TT.pct(best.feeTier, 2) : 'None', best ? 'net ' + TT.usd(best.netUsd, { signed: true }) + ' on your position' : 'no pool publishes a fee tier') +
        card('Impermanent loss', il == null ? 'Not measured' : '<span class="down">' + TT.usd(-il) + '</span>', first ? 'pair moved ' + TT.pct(first.pairMove, 1, true) + ' in the window, ' + TT.esc(d.token) + ' priced in ' + TT.esc(d.quote) : 'not enough price history for the pair') +
        card('Best fee yield', best ? TT.pct(best.feeApr, 1) : 'None', best ? 'a year, at the last 30 days of volume' : 'no pool publishes a fee tier') +
        card('Pools compared', d.pools.length, withFee.length + ' with a published fee tier');
      var noTier = TT.why('no fee tier', 'This pool publishes no fee tier, so its fees are not estimated');
      out.innerHTML = '<div class="table-wrap"><table class="data"><thead><tr><th class="t-left">Pool</th><th class="hide-sm">Fee tier</th><th class="hide-sm">Liquidity</th><th class="hide-sm">30 day volume</th><th>Your fees</th><th>Impermanent loss</th><th>Net</th><th class="hide-md">Fee yield</th></tr></thead><tbody>' +
        d.pools.map(function (p) {
          return '<tr><td class="t-left"><a href="https://www.geckoterminal.com/solana/pools/' + encodeURIComponent(p.address) + '\" target="_blank" rel="noopener"><b>' + TT.esc(p.dex) + '</b></a><br><span class="small muted">' + TT.esc(p.name) + (p.feeTier != null ? ', ' + TT.pct(p.feeTier, 2) : '') + (p.concentrated ? ', concentrated: average LP yield' : '') + '</span></td>' +
            '<td class="hide-sm">' + (p.feeTier == null ? '<span class="muted small">not published</span>' : TT.pct(p.feeTier, 2) + '<br><span class="small muted">' + TT.esc(p.feeSource) + (p.protocolCut ? ', ' + TT.pct(p.protocolCut, 0) + ' protocol cut' : '') + '</span>') + '</td>' +
            '<td class="hide-sm">' + TT.usd(p.reserveUsd, { compact: true }) + '</td><td class="hide-sm">' + TT.usd(p.volumeUsd, { compact: true }) + '</td>' +
            '<td class="up">' + (p.feesUsd == null ? noTier : TT.usd(p.feesUsd)) + '</td><td class="down">' + (p.ilUsd == null ? TT.why('no price path', 'Not enough daily prices for this pool to measure it') : TT.usd(-p.ilUsd)) + '</td>' +
            '<td><b class="' + TT.signCls(p.netUsd) + '">' + (p.netUsd == null ? noTier : TT.usd(p.netUsd, { signed: true })) + '</b></td><td class="hide-md">' + (p.feeApr == null ? noTier : TT.pct(p.feeApr, 1)) + '</td></tr>';
        }).join('') + '</tbody></table></div>';
      TT.print(out);
    }).catch(function (err) { out.innerHTML = TT.errorBox(err.message, run); }).finally(function () { btn.removeAttribute('aria-busy'); });
  }
  /* ---------- Your positions: Orca, Raydium and Meteora DLMM concentrated liquidity, read from the chain ---------- */
  var wIn = $('[data-lpp] [data-in="w"]');
  function fmt(x) {
    if (x == null || !isFinite(x)) return 'n/a';
    var a = Math.abs(x);
    return a >= 1000 ? x.toLocaleString('en-US', { maximumFractionDigits: 0 }) : a >= 1 ? x.toLocaleString('en-US', { maximumFractionDigits: a >= 100 ? 2 : 4 }) : x.toPrecision(4);
  }
  /* The range on a log scale with the current price marked: inside the band earns fees, outside earns nothing. */
  function rangeBar(p) {
    var lo = Math.log(Math.min(p.low, p.price)), hi = Math.log(Math.max(p.high, p.price));
    var m = Math.max((hi - lo) * 0.2, 0.001), a = lo - m, span = hi + m - a;
    var at = function (x) { return (Math.log(x) - a) / span * 100; };
    return '<span class="rbar" aria-hidden="true"><i style="left:' + at(p.low).toFixed(1) + '%;width:' + Math.max(1, at(p.high) - at(p.low)).toFixed(1) + '%"></i><b class="' + (p.inRange ? 'in' : 'out') + '" style="left:' + at(p.price).toFixed(1) + '%"></b></span>';
  }
  function amt(v) { return v ? TT.amount(v) : '0'; }
  var shown = 15;
  function loadPositions(e) {
    if (e) e.preventDefault();
    var w = (wIn.value || '').trim() || TT.wallet.address || '';
    var out = $('[data-lpp-out]'), cards = $('[data-lpp-cards]'), btn = $('[data-lpp-btn]');
    if (!w) { out.innerHTML = '<p class="muted">Connect a wallet or paste an address first.</p>'; return; }
    if (!/^[1-9A-HJ-NP-Za-km-z]{32,44}$/.test(w)) { out.innerHTML = '<p class="err small">That is not a Solana address.</p>'; return; }
    wIn.value = w;
    btn.setAttribute('aria-busy', 'true');
    cards.hidden = true;
    out.innerHTML = '<p class="loading-note">Reading the NFTs in the wallet, each position and its pool from Solana.</p><div class="skel-lines"><i></i><i></i><i></i></div>';
    TT.api('/api/wallet/' + w + '/lp', { timeout: 90000 }).then(function (d) {
      var ps = d.positions.filter(function (p) { return p.liquidity > 0; });
      var closed = d.positions.length - ps.length;
      $('[data-lpp-scope]').textContent = TT.short(w) + ', ' + d.nftsScanned + ' NFTs and ' + (d.dlmmScanned || 0) + ' Meteora positions checked';
      if (!ps.length) {
        out.innerHTML = '<p class="muted">No open Orca, Raydium or Meteora concentrated position in this wallet' + (closed ? ' (' + closed + ' closed position' + (closed > 1 ? 's' : '') + ' with no liquidity left)' : '') + '.</p>';
        return;
      }
      var hold = ps.filter(function (p) { return p.vsHoldUsd != null; });
      var holdSum = hold.reduce(function (s, p) { return s + p.vsHoldUsd; }, 0);
      var t = d.totals;
      cards.hidden = false;
      cards.innerHTML = card('Value now', TT.usd(t.valueUsd), ps.length + ' open position' + (ps.length > 1 ? 's' : '') + ', fees not included') +
        card('Earning now', TT.usd(t.perDayUsd, { fine: t.perDayUsd < 10 }), 'a day, at the last 24 hours of volume') +
        card('Out of range', '<span class="' + (t.outOfRange ? 'down' : 'up') + '">' + t.outOfRange + '</span>', t.outOfRange ? 'earning nothing until the price returns' : 'every position is earning') +
        card('Against holding', hold.length ? '<span class="' + TT.signCls(holdSum) + '">' + TT.usd(holdSum, { signed: true }) + '</span>' : 'Not measured', hold.length ? hold.length + ' untouched since opening' : 'only for positions untouched since opening, and none is');
      out.innerHTML = '<div class="table-wrap"><table class="data lpp"><thead><tr><th class="t-left">Position</th><th>Value now</th><th class="t-left">Range</th><th>To the edges</th><th>Earning now</th><th class="hide-sm">Against holding</th></tr></thead><tbody>' +
        ps.map(function (p, i) {
          var below = p.price < p.low;
          var status = p.inRange ? '<span class="chip chip-ok">In range, earning</span>' : '<span class="chip chip-fail">Out of range, ' + (below ? 'below' : 'above') + '</span>';
          return '<tr' + (i >= shown ? ' hidden data-more-row' : '') + '><td class="t-left"><a href="https://www.geckoterminal.com/solana/pools/' + encodeURIComponent(p.pool) + '\" target="_blank" rel="noopener"><b>' + TT.esc(p.pair) + '</b></a><br>' + status + '<br><span class="small muted">' + TT.esc(p.dex) + (p.dex === 'Meteora' ? ', base fee ' : ', fee ') + TT.pct(p.feeRate, 2) + (p.opened ? ', opened ' + TT.when(p.opened) : '') + '</span></td>' +
            '<td><b>' + TT.usd(p.valueUsd) + '</b><br><span class="small muted">' + amt(p.amountA) + ' ' + TT.esc(p.symA) + ' + ' + amt(p.amountB) + ' ' + TT.esc(p.symB) + '</span></td>' +
            '<td class="t-left">' + (p.fullRange ? ' <span class="small muted">Full range, every price; now ' + fmt(p.price) + ' ' + TT.esc(p.symB) + ' per ' + TT.esc(p.symA) + '</span>' : rangeBar(p) + '<span class="small muted">' + fmt(p.low) + ' to ' + fmt(p.high) + ' ' + TT.esc(p.symB) + ' per ' + TT.esc(p.symA) + ', now ' + fmt(p.price) + '</span>') + '</td>' +
            '<td>' + (p.fullRange ? '<span class="small muted">never leaves its range</span>' : p.inRange ? '<span class="down">' + TT.pct(p.toLow, 1, true) + '</span><br><span class="up">' + TT.pct(p.toHigh, 1, true) + '</span>' : '<span class="small">' + TT.pct(below ? p.toLow : p.toHigh, 1, true) + ' to re-enter</span>') + '</td>' +
            '<td>' + (p.perDayUsd == null ? TT.why('no volume', 'No 24 hour volume for this pool, so its fees cannot be estimated') : TT.usd(p.perDayUsd, { fine: p.perDayUsd < 1 }) + '<br><span class="small muted">' + (p.aprNow ? TT.pct(p.aprNow, 0) + ' a year' : 'nothing while out of range') + '</span>') + '</td>' +
            '<td class="hide-sm">' + (p.vsHoldUsd == null ? TT.why('not measured', p.vsHoldWhy || 'Only for positions untouched since opening') : '<b class="' + TT.signCls(p.vsHoldUsd) + '">' + TT.usd(p.vsHoldUsd, { signed: true }) + '</b><br><span class="small muted">' + TT.pct(p.vsHoldPct, 1, true) + '</span>') + '</td></tr>';
        }).join('') + '</tbody></table></div>' +
        '<div class="acts">' + (ps.length > shown ? '<button class="btn btn-line" type="button" data-lpp-more>Show all ' + ps.length + ' positions</button>' : '') +
        '<button class="btn btn-line" type="button" data-lpp-alert>Alert me when a position leaves its range</button></div>';
      TT.print(out);
      var more = $('[data-lpp-more]', out);
      if (more) more.addEventListener('click', function () { TT.$$('[data-more-row]', out).forEach(function (r) { r.hidden = false; }); more.remove(); });
      var ab = $('[data-lpp-alert]', out);
      ab.addEventListener('click', function () {
        TT.alerts.add({ kind: 'lp', wallet: w, out: t.outOfRange, symbol: 'LP ' + TT.short(w) });
        TT.toast('Alert set. With Telegram linked in your profile, it reaches you with the tab closed too.');
        ab.disabled = true;
      });
    }).catch(function (err) { out.innerHTML = TT.errorBox(err.message, loadPositions); }).finally(function () { btn.removeAttribute('aria-busy'); });
  }
  $('[data-lpp]').addEventListener('submit', loadPositions);
  var qw = new URL(location.href).searchParams.get('w');
  if (qw) { wIn.value = qw; loadPositions(); }
  else if (TT.wallet.address) loadPositions();
  document.addEventListener('tt:wallet', function () { if (TT.wallet.address && !wIn.value) loadPositions(); });

  $('[data-lp]').addEventListener('submit', run);
  var m = new URL(location.href).searchParams.get('m');
  if (m && /^[1-9A-HJ-NP-Za-km-z]{32,44}$/.test(m)) { S.mint = m; input.value = ''; input.placeholder = TT.short(m); }
  run();
})();
