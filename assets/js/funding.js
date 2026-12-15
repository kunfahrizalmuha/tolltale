/* Funding desk: OI weighted funding per token, venues, carry calculator with the Solana spot toll, alerts. */
(function () {
  'use strict';
  var TT = window.TT, $ = TT.$, $$ = TT.$$;
  var S = { d: null, coin: 'solana', tollCache: {} };
  var CONF = { fixed: 'settles hourly', standard: '8h standard', assumed: '8h assumed' };

  function coinById(id) { return (S.d.coins || []).filter(function (c) { return c.id === id; })[0]; }
  function aprCell(v) { return '<span class="' + (v > 0 ? 'toll' : v < 0 ? 'up' : '') + '">' + TT.pct(v, 1, true) + '</span>'; }

  function renderTable() {
    var q = ($('[data-fund-filter]').value || '').trim().toLowerCase();
    var rows = S.d.coins.filter(function (c) { return !q || c.symbol.toLowerCase().indexOf(q) >= 0 || c.name.toLowerCase().indexOf(q) >= 0; });
    $('[data-fund-body]').innerHTML = rows.map(function (c) {
      var h = (S.d.history[c.id] || []).map(function (p) { return p[1]; });
      return '<tr data-coin="' + c.id + '"' + (c.id === S.coin ? ' aria-selected="true"' : '') + '>' +
        '<td class="t-left"><button class="pick" type="button" data-pick="' + c.id + '" aria-label="Show venues for ' + TT.esc(c.symbol) + '"><span class="tokcell">' + (c.image ? '<img src="' + TT.esc(c.image) + '" alt="" width="26" height="26" loading="lazy">' : '<span class="ph"></span>') +
        '<span><b>' + TT.esc(c.symbol) + '</b><small>' + c.venues.length + ' venues</small></span></span></button></td>' +
        '<td>' + TT.usd(c.oi, { compact: true }) + '</td><td><b>' + aprCell(c.aprWeighted) + '</b></td>' +
        '<td class="hide-sm">' + TT.esc(c.bestShort.market) + ' ' + aprCell(c.bestShort.apr) + '</td>' +
        '<td class="hide-sm">' + TT.esc(c.bestLong.market) + ' ' + aprCell(c.bestLong.apr) + '</td>' +
        '<td class="hide-md">' + TT.spark(h) + '</td></tr>';
    }).join('') || '<tr><td colspan="6" class="t-left muted">No token matches that filter.</td></tr>';
    $$('[data-pick]').forEach(function (b) { b.addEventListener('click', function () { pick(b.getAttribute('data-pick'), true); }); });
  }

  function pick(id, scroll) {
    S.coin = id;
    var c = coinById(id);
    if (!c) return;
    $('[data-coin-name]').textContent = c.symbol;
    $('[data-venue-body]').innerHTML = c.venues.map(function (v) {
      // The yearly rate, the answer, comes right after the venue: on a phone it is the column in view.
      return '<tr><td class="t-left"><b>' + TT.esc(v.market) + '</b><br><span class="small muted">' + TT.esc(v.symbol) + ', ' + CONF[v.confidence] + '</span></td>' +
        '<td><b>' + aprCell(v.apr) + '</b></td>' +
        '<td>' + (v.ratePct >= 0 ? '' : '-') + Math.abs(v.ratePct).toFixed(4) + '%<br><span class="small muted">every ' + TT.count(v.hours, 'hour') + '</span></td>' +
        '<td>' + TT.usd(v.oi, { compact: true }) + '</td><td class="hide-sm">' + (v.basis == null ? TT.why('not shown', 'Shown only for perps priced at $10 or more: below that, rounding is larger than any real basis') : TT.pct(v.basis, 3, true)) + '</td></tr>';
    }).join('');
    var sel = $('[data-carry] [data-in="venue"]');
    sel.innerHTML = c.venues.filter(function (v) { return v.confidence !== 'assumed'; }).map(function (v, i) {
      return '<option value="' + i + '"' + (v.exchange === c.bestShort.exchange ? ' selected' : '') + '>' + TT.esc(c.symbol + ' on ' + v.market) + ' (' + (v.apr * 100).toFixed(1) + '% APR)</option>';
    }).join('');
    $$('[data-fund-body] tr').forEach(function (tr) { tr.setAttribute('aria-selected', tr.getAttribute('data-coin') === id ? 'true' : 'false'); });
    carry();
    if (scroll) $('#venue-h').scrollIntoView({ behavior: 'smooth', block: 'start' });
  }

  function spotToll(c) {
    if (!c.mint) return Promise.resolve(null);
    if (S.tollCache[c.mint]) return Promise.resolve(S.tollCache[c.mint]);
    return TT.api('/api/token/' + c.mint + '/tolls').then(function (d) { S.tollCache[c.mint] = d; return d; }).catch(function () { return null; });
  }
  function val(k) { return parseFloat($('[data-carry] [data-in="' + k + '"]').value); }
  function carry() {
    var out = $('[data-carry-out]'), c = coinById(S.coin);
    if (!c) return;
    var list = c.venues.filter(function (v) { return v.confidence !== 'assumed'; });
    var v = list[+$('[data-carry] [data-in="venue"]').value || 0];
    if (!v) { out.innerHTML = '<p class="muted small">No venue with a known funding interval for this token.</p>'; return; }
    var n = val('notional'), days = val('days'), fee = val('fee') / 100, lev = val('lev');
    if (!(n > 0) || !(days > 0) || !(lev >= 1)) { out.innerHTML = '<p class="err small">Enter a notional, days and leverage above zero.</p>'; return; }
    out.innerHTML = '<p class="loading-note">Measuring the Solana spot round trip for ' + TT.esc(c.symbol) + ' at this size.</p>';
    spotToll(c).then(function (t) {
      var spot = t && t.rows ? TT.rtAt(t, n) : null;
      var daily = n * v.apr / 365;
      var income = daily * days;
      var costs = (spot != null ? n * spot : 0) + n * fee * 2;
      var net = income - costs;
      var capital = n + n / lev;
      var netApr = net / capital * 365 / days;
      var be = daily > 0 ? costs / daily : null;
      var liq = 1 / lev - 0.005;
      out.innerHTML = '<dl class="slip-lines">' +
        '<div><dt>Funding at ' + TT.esc(v.market) + '</dt><dd>' + TT.pct(v.apr, 1, true) + ' APR</dd></div>' +
        '<div><dt>Funding collected over ' + days + ' days</dt><dd class="' + TT.signCls(income) + '">' + TT.usd(income, { signed: true }) + '</dd></div>' +
        '<div><dt>Solana spot round trip</dt><dd class="toll">' + (spot == null ? 'not quotable' : TT.usd(n * spot) + ' (' + TT.pctSmart(spot) + ')') + '</dd></div>' +
        '<div><dt>Perp fees, open and close</dt><dd class="toll">' + TT.usd(n * fee * 2) + '</dd></div>' +
        '<div><dt>Capital tied up (spot + margin)</dt><dd>' + TT.usd(capital, { cents: false }) + '</dd></div>' +
        '</dl><div class="slip-total plain"><span>Net after tolls</span><b class="' + TT.signCls(net) + '">' + TT.usd(net, { signed: true }) + '<small>' + TT.pct(netApr, 1, true) + ' a year</small></b></div>' +
        '<p class="slip-note">' + (v.apr <= 0 ? 'Funding is negative here: shorts pay longs, so this carry loses money unless funding flips. ' : (be != null ? 'Funding covers the tolls after ' + be.toFixed(1) + ' days at today\'s rate. ' : '')) +
        'At ' + lev + 'x the short is liquidated after a rise of about ' + TT.pct(liq, 0) + ' unless you add margin; your spot leg gains the same amount, but it sits on Solana, not at the venue. Funding changes every interval.</p>';
    });
  }

  /* ---------- Summary cards ---------- */
  function sc(key, html, note) {
    var b = $('[data-sc="' + key + '"]'), n = $('[data-scn="' + key + '"]');
    if (b) b.innerHTML = html;
    if (n) n.innerHTML = note || '';
  }
  function summary(d) {
    var sol = coinById('solana');
    if (sol) sc('sol', aprCell(sol.aprWeighted), 'across ' + sol.venues.length + ' venues');
    var deep = d.coins.filter(function (c) { return c.oi >= 5e6 && c.aprWeighted != null; });
    var hi = deep.slice().sort(function (a, b) { return b.aprWeighted - a.aprWeighted; })[0];
    var lo = deep.slice().sort(function (a, b) { return a.aprWeighted - b.aprWeighted; })[0];
    if (hi) sc('hi', '<span class="tokcell">' + TT.logo(hi.mint, hi.symbol, hi.image, 22) + TT.esc(hi.symbol) + ' ' + aprCell(hi.aprWeighted) + '</span>', 'longs pay the most, OI over $5M');
    if (lo) sc('lo', '<span class="tokcell">' + TT.logo(lo.mint, lo.symbol, lo.image, 22) + TT.esc(lo.symbol) + ' ' + aprCell(lo.aprWeighted) + '</span>', 'shorts pay the most, OI over $5M');
    var oi = d.coins.reduce(function (n, c) { return n + c.oi; }, 0);
    sc('oi', TT.usd(oi, { compact: true }), d.coins.length + ' Solana tokens');
  }

  /* ---------- Alerts ---------- */
  function renderAlerts() {
    var list = TT.alerts.all().filter(function (a) { return a.kind === 'funding'; });
    $('[data-alert-list]').innerHTML = list.map(function (a) {
      var c = S.d && coinById(a.coin);
      var what = a.dir === 'diverge' ? 'a venue APR ' + a.level + ' points from the median' : a.dir === 'basis' ? 'a venue basis past ' + a.level + '%' : 'APR ' + a.dir + ' ' + a.level + '%';
      return '<li' + (a.hit ? ' class="hit"' : '') + '><span>' + TT.esc(c ? c.symbol : a.coin) + ': ' + what + (a.hit ? ' <b class="toll">triggered' + (a.note ? ', ' + TT.esc(a.note) : '') + '</b>' : '') + '</span>' +
        '<button class="btn btn-line" type="button" data-rm="' + a.id + '">Remove</button></li>';
    }).join('') || '<li class="muted">No funding alerts yet.</li>';
    $$('[data-rm]').forEach(function (b) { b.addEventListener('click', function () { TT.alerts.remove(b.getAttribute('data-rm')); renderAlerts(); }); });
  }

  function load() {
    var st = $('[data-fund-status]');
    TT.status(st, 'loading', 'Loading perpetual tickers from CoinGecko');
    TT.api('/api/funding').then(function (d) {
      S.d = d;
      renderTable();
      summary(d);
      pick(S.coin, false);
      var opts = d.coins.map(function (c) { return '<option value="' + c.id + '">' + TT.esc(c.symbol) + '</option>'; }).join('');
      $('[data-alert-form] [data-in="coin"]').innerHTML = opts;
      renderAlerts();
      var venues = d.coins.reduce(function (n, c) { return n + c.venues.length; }, 0);
      TT.status(st, 'live', d.coins.length + ' tokens, ' + venues + ' perpetual markets, updated ' + TT.ago(d.updated));
    }).catch(function (e) {
      TT.status(st, 'error', 'Could not load funding');
      $('[data-fund-body]').innerHTML = '<tr><td colspan="6" class="t-left">' + TT.errorBox(e.message, load) + '</td></tr>';
    });
  }

  $('[data-fund-filter]').addEventListener('input', function () { if (S.d) renderTable(); });
  $$('[data-carry] input, [data-carry] select').forEach(function (i) { i.addEventListener('change', carry); i.addEventListener('input', function () { clearTimeout(S.t); S.t = setTimeout(carry, 250); }); });
  $('[data-alert-form]').addEventListener('submit', function (e) {
    e.preventDefault();
    var f = e.target, lvl = parseFloat($('[data-in="level"]', f).value);
    var dir = $('[data-in="dir"]', f).value;
    if (!isFinite(lvl) || ((dir === 'diverge' || dir === 'basis') && lvl <= 0)) { TT.toast(dir === 'diverge' || dir === 'basis' ? 'Enter a level above zero.' : 'Enter an APR level.', true); return; }
    TT.alerts.add({ kind: 'funding', coin: $('[data-in="coin"]', f).value, dir: dir, level: lvl });
    renderAlerts();
    TT.toast('Alert saved in this browser.');
  });
  $('[data-alert-form] [data-in="dir"]').addEventListener('change', function (e) {
    var d = e.target.value, lvl = $('[data-alert-form] [data-in="level"]');
    $('[data-level-label]').textContent = d === 'diverge' ? 'Points of APR (%)' : d === 'basis' ? 'Basis (%)' : 'APR (%)';
    lvl.value = d === 'diverge' ? 15 : d === 'basis' ? 0.5 : 20;
  });
  document.addEventListener('tt:alerts', renderAlerts);
  load();
  setInterval(function () { if (!document.hidden) load(); }, 300000);
})();
