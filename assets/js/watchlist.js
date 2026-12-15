/* Watchlist: positions kept in this browser, valued at the live midpoint and at their exit, stress tested. */
(function () {
  'use strict';
  var TT = window.TT, $ = TT.$, $$ = TT.$$;
  var data = {}, hedge = {}, shock = -0.2;

  function load() {
    var list = TT.watch.all();
    render();
    list.forEach(function (w) {
      TT.api('/api/token/' + w.mint + '/tolls').then(function (t) { data[w.mint] = t; render(); }).catch(function (e) { data[w.mint] = { error: e.message }; render(); });
      if (w.mint !== TT.MINT_SOL && w.mint !== TT.MINT_USDC) {
        TT.api('/api/token/' + w.mint + '/hedge').then(function (h) { hedge[w.mint] = h.hedge || null; stress(); }).catch(function () { hedge[w.mint] = null; stress(); });
      }
    });
  }
  function beta(mint) {
    if (mint === TT.MINT_SOL) return 1;
    if (mint === TT.MINT_USDC) return 0;
    var h = hedge[mint];
    return h && h.beta != null ? h.beta : undefined;
  }
  function render() {
    var list = TT.watch.all(), body = $('[data-wl-body]');
    var tv = 0, te = 0, pending = 0;
    body.innerHTML = list.map(function (w) {
      var t = data[w.mint];
      var name = '<span class="tokcell">' + TT.logo(w.mint, w.symbol, w.image, 26) + '<span><a href="' + TT.url('/token/' + w.mint) + '"><b>' + TT.esc(w.symbol) + '</b></a><small>' + TT.amount(w.amount) + (t && t.refPrice ? ' at ' + TT.pricePlain(t.refPrice) : '') + '</small></span></span>';
      if (!t) { pending++; return '<tr><td class="t-left">' + name + '</td><td colspan="5" class="t-left"><span class="loading-note" style="margin:0">Quoting the exit</span></td><td></td></tr>'; }
      if (t.error || !t.refPrice) return '<tr><td class="t-left">' + name + '</td><td colspan="5" class="t-left err small">' + TT.esc(t.error || 'No live quotes for this token.') + '</td><td><button class="link-btn" type="button" data-rm="' + w.mint + '" aria-label="Remove">' + TT.X + '</button></td></tr>';
      var value = w.amount * t.refPrice;
      var loss = TT.lossAt(t.exitPoints, value);
      var exit = loss == null ? null : value * (1 - loss);
      tv += value;
      if (exit != null) te += exit;
      var pl = w.entry && exit != null ? exit - w.amount * w.entry : null;
      return '<tr><td class="t-left">' + name + '</td>' +
        '<td>' + TT.usd(value) + '</td><td>' + (exit == null ? '<span class="small lv-fail">beyond the largest quote</span>' : TT.usd(exit)) + '</td>' +
        '<td class="toll">' + (loss == null ? 'n/a' : TT.tollPct(loss)) + '</td>' +
        '<td class="hide-sm ' + TT.signCls(pl) + '">' + (pl == null ? '<span class="muted">add an entry price</span>' : TT.usd(pl, { signed: true })) + '</td>' +
        '<td class="hide-md">' + (w.alert ? (w.hit ? '<b class="toll">over ' + w.alert + '%</b>' : 'above ' + w.alert + '%') : '<span class="muted">off</span>') + '</td>' +
        '<td><button class="link-btn" type="button" data-rm="' + w.mint + '" aria-label="Remove ' + TT.esc(w.symbol) + '">' + TT.X + '</button></td></tr>';
    }).join('') || '<tr><td colspan="7" class="t-left muted">No positions yet. Add one, or press Watch on any token page.</td></tr>';
    $$('[data-rm]', body).forEach(function (b) { b.addEventListener('click', function () { var m = b.getAttribute('data-rm'); TT.watch.remove(m); delete data[m]; render(); stress(); }); });
    var tot = $('[data-wl-total]');
    if (!list.length) { tot.innerHTML = '<p class="muted">Add a position to see its exit value.</p>'; return; }
    tot.innerHTML = '<dl class="slip-lines"><div><dt>Positions</dt><dd>' + list.length + (pending ? ', ' + pending + ' still quoting' : '') + '</dd></div>' +
      '<div><dt>Value at the market midpoint</dt><dd>' + TT.usd(tv) + '</dd></div>' +
      '<div><dt>What selling each position returns</dt><dd>' + TT.usd(te) + '</dd></div></dl>' +
      '<div class="slip-total"><span>Exit toll</span><b>' + TT.usd(tv - te) + '<small>' + TT.pct(tv > 0 ? (tv - te) / tv : null, 2) + '</small></b></div>';
    stress();
  }
  function stress() {
    var out = $('[data-stress-out]'), list = TT.watch.all();
    if (!list.length) { out.innerHTML = '<p class="muted small">Add a position to stress it.</p>'; return; }
    var now = 0, after = 0, waiting = 0;
    var rows = list.map(function (w) {
      var t = data[w.mint], b = beta(w.mint);
      if (!t || !t.refPrice || b === undefined) { waiting++; return null; }
      var v = w.amount * t.refPrice, v2 = Math.max(0, v * (1 + b * shock));
      var l2 = TT.lossAt(t.exitPoints, v2);
      var e2 = l2 == null ? 0 : v2 * (1 - l2);
      now += v;
      after += e2;
      return '<tr><td class="t-left"><span class="tokcell">' + TT.logo(w.mint, w.symbol, w.image, 22) + '<b>' + TT.esc(w.symbol) + '</b></span></td><td>' + b.toFixed(2) + '</td><td>' + TT.usd(v) + '</td><td class="down">' + TT.pct(b * shock, 1, true) + '</td><td>' + TT.usd(e2) + '</td></tr>';
    }).filter(Boolean);
    out.innerHTML = (rows.length ? '<div class="table-wrap"><table class="data"><thead><tr><th class="t-left">Token</th><th>Beta to SOL</th><th>Value now</th><th>Move</th><th>Exit value after</th></tr></thead><tbody>' + rows.join('') + '</tbody></table></div>' +
      '<p class="slip-note">If SOL falls ' + TT.pct(-shock, 0) + ', these positions would return about <b>' + TT.usd(after) + '</b> if sold, against ' + TT.usd(now) + ' at today\'s midpoint: <b class="down">' + TT.pct(now > 0 ? after / now - 1 : null, 1, true) + '</b>, exit toll included.</p>' : '') +
      (waiting ? '<p class="loading-note">Measuring beta to SOL for ' + waiting + ' position' + (waiting > 1 ? 's' : '') + '</p>' : '');
  }
  var picker = TT.tokenPicker($('[data-wl-form] [data-in="q"]'));
  void picker;
  $$('[data-shock] [data-m]').forEach(function (b) {
    b.addEventListener('click', function () {
      shock = parseFloat(b.getAttribute('data-m'));
      $$('[data-shock] [data-m]').forEach(function (x) { x.setAttribute('aria-checked', x === b ? 'true' : 'false'); });
      stress();
    });
  });
  $('[data-wl-form]').addEventListener('submit', function (e) {
    e.preventDefault();
    var f = e.target, err = $('[data-wl-err]'), input = $('[data-in="q"]', f);
    var q = input.value.trim(), amt = parseFloat($('[data-in="amount"]', f).value);
    err.textContent = '';
    if (!q) { err.textContent = 'Pick a token.'; return; }
    if (!(amt > 0)) { err.textContent = 'Enter how many tokens you hold.'; return; }
    var resolve = input.dataset.mint ? Promise.resolve(input.dataset.mint) : TT.api('/api/search?q=' + encodeURIComponent(q)).then(function (d) {
      return d.type === 'token' ? d.address : (d.results && d.results[0] ? d.results[0].mint : null);
    });
    resolve.then(function (mint) {
      if (!mint) { err.textContent = 'No Solana token matches "' + q + '".'; return; }
      return TT.api('/api/token/' + mint).then(function (ov) {
        TT.watch.add({ mint: mint, symbol: ov.token ? ov.token.symbol : TT.short(mint), image: ov.token ? ov.token.image : null, amount: amt, entry: parseFloat($('[data-in="entry"]', f).value) || null, alert: parseFloat($('[data-in="alert"]', f).value) || null });
        f.reset();
        delete input.dataset.mint;
        load();
        TT.toast('Position added.');
      });
    }).catch(function (e2) { err.textContent = e2.message; });
  });
  load();
})();
