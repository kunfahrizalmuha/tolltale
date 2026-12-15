/* Stock tokens desk: fill price against listed price x multiplier, round trip, issuer controls, alerts. */
(function () {
  'use strict';
  var TT = window.TT, $ = TT.$, $$ = TT.$$;
  var S = { d: null, type: 'all', liquid: true };

  function flat() {
    var out = [];
    (S.d.assets || []).forEach(function (a) {
      a.tokens.forEach(function (t) { out.push({ a: a, t: t }); });
    });
    return out;
  }
  function liquid(t) { return !t.thin && !t.unreliable && t.execUsd != null; }
  function controls(c) {
    var x = [];
    if (c.paused) x.push('<span class="chip chip-fail">Paused</span>');
    if (c.permanentDelegate) x.push('<span class="lv-watch small">can move tokens</span>');
    if (c.pausable && !c.paused) x.push('<span class="lv-watch small">can pause</span>');
    if (c.freeze) x.push('<span class="lv-watch small">can freeze</span>');
    return x.length ? x.join(', ') : '<span class="muted small">none found</span>';
  }
  /* Why a token has no fair value: a private company has no share price; otherwise the listing did not answer. */
  function noFair(a) {
    if (a.private) return TT.why('private, no listing', 'A private company: no share price to compare against');
    if (a.type === 'commodity') return TT.why('no gold price', 'The spot gold price did not answer just now. It comes back on the next refresh');
    return TT.why('no share price', 'Yahoo Finance did not give the listed price of ' + a.ticker + ' just now. It comes back on the next refresh');
  }
  function premCell(p, t, a) {
    if (p == null) {
      if (t.fairUsd == null) return a.private ? TT.why('no listing') : TT.why('no share price', 'Needs the listed share price, which did not answer just now');
      return TT.why('no trades', 'No live quote and no recent trade on Solana to price it');
    }
    var cls = Math.abs(p) >= 0.01 ? 'toll' : '';
    if (t && t.thin) return '<span class="muted">' + TT.pct(p, 2, true) + '</span><br><span class="small lv-watch">thin pool</span>';
    return '<b class="' + cls + '">' + TT.pct(p, 2, true) + '</b>' + (t && !t.execUsd ? '<br><span class="small muted">last trade</span>' : '');
  }
  function sessionText(ref) {
    if (!ref) return 'no listing';
    return { regular: 'market open', pre: 'pre-market', post: 'after hours', closed: 'market closed' }[ref.session] || ref.session;
  }

  function render() {
    var rows = flat().filter(function (x) {
      if (S.type !== 'all' && x.a.type !== S.type) return false;
      if (S.liquid && !liquid(x.t)) return false;
      return true;
    });
    // Tokens with no premium to show (a private company, a listing that did not answer) go after the rest, so the
    // table opens on answers; otherwise the busiest stay first.
    rows.sort(function (x, y) { return (x.t.premium == null ? 1 : 0) - (y.t.premium == null ? 1 : 0); });
    $('[data-stock-body]').innerHTML = rows.map(function (x) {
      var a = x.a, t = x.t, ref = a.ref;
      var fair = t.fairUsd == null ? noFair(a) :
        TT.usd(t.fairUsd) + '<br><span class="small muted">' + (t.unit ? '1 token = ' + TT.esc(t.unit) + ' of gold, spot ' + sessionText(ref).replace('market ', '') : TT.esc(a.ticker) + ' ' + sessionText(ref) + (Math.abs(t.multiplier - 1) > 0.00001 ? ', x' + t.multiplier.toFixed(4) : '')) + '</span>';
      return '<tr><td class="t-left"><a class="tokcell" href="' + TT.url('/token/' + t.mint) + '">' + (a.image ? '<img src="' + TT.esc(a.image) + '" alt="" width="26" height="26" loading="lazy">' : '<span class="ph"></span>') +
        '<span><b>' + TT.esc(t.symbol) + '</b><small>' + TT.esc(t.issuer) + '</small></span></a></td>' +
        // The premium, the answer, comes right after the name: on a phone it is the column in view.
        '<td>' + premCell(t.premium, t, a) + '</td>' +
        '<td>' + (t.execUsd != null || t.priceUsd != null ? TT.usd(t.execUsd != null ? t.execUsd : t.priceUsd) : TT.why('no trades')) + (t.staleLast ? '<br><span class="small lv-watch">last trade was stale</span>' : '') + '</td>' +
        '<td>' + fair + '</td>' +
        '<td class="toll">' + (t.roundTrip1k == null ? TT.why(t.thin ? 'too thin' : 'no route', t.thin ? 'Under $50,000 in its pools: a $1,000 round trip is not measured' : 'Jupiter found no full $1,000 round trip') : TT.pctSmart(t.roundTrip1k)) + '</td>' +
        '<td class="hide-sm">' + (t.premiumVsExt == null ? TT.why('none', 'No after-hours price for this share right now') : TT.pct(t.premiumVsExt, 2, true)) + '</td>' +
        '<td class="hide-md">' + TT.usd(t.reserveUsd, { compact: true }) + '</td><td class="t-left hide-md">' + controls(t.controls) + '</td></tr>';
    }).join('') || '<tr><td colspan="8" class="t-left muted">No token matches these filters.</td></tr>';
  }

  function insights() {
    var liq = flat().filter(function (x) { return liquid(x.t) && x.t.premium != null; });
    var host = $('[data-stock-insights]');
    if (!liq.length) { host.innerHTML = ''; return; }
    var disc = liq.slice().sort(function (a, b) { return a.t.premium - b.t.premium; })[0];
    var cheap = liq.filter(function (x) { return x.t.roundTrip1k != null; }).sort(function (a, b) { return a.t.roundTrip1k - b.t.roundTrip1k; })[0];
    var edge = liq.filter(function (x) { return x.t.edge != null; }).sort(function (a, b) { return b.t.edge - a.t.edge; })[0];
    var closed = disc.a.ref && disc.a.ref.session !== 'regular';
    var cards = [];
    cards.push('<div class="insight"><b>' + TT.esc(disc.t.symbol) + ' ' + TT.pct(disc.t.premium, 1, true) + '</b><p>Widest discount to fair value among liquid tokens' +
      (closed ? '. ' + TT.esc(disc.a.ticker) + ' is not trading now, so this is the 24/7 token market pricing the next open' + (disc.t.premiumVsExt != null ? ' (' + TT.pct(disc.t.premiumVsExt, 1, true) + ' against the last after-hours print)' : '') : '') + '.</p></div>');
    if (cheap) cards.push('<div class="insight"><b>' + TT.esc(cheap.t.symbol) + ' ' + TT.pctSmart(cheap.t.roundTrip1k) + '</b><p>Cheapest $1,000 round trip of any stock token on Solana right now, issued by ' + TT.esc(cheap.t.issuer) + '.</p></div>');
    if (edge) cards.push('<div class="insight"><b>' + (edge.t.edge > 0 ? TT.pct(edge.t.edge, 2) + ' after tolls' : 'No gap beats its toll') + '</b><p>' +
      (edge.t.edge > 0 ? TT.esc(edge.t.symbol) + ': the gap to fair value is wider than a $1,000 round trip costs.' +
        (edge.a.ref && edge.a.ref.session !== 'regular' ? ' With the exchange shut, fair value is the last close, so the gap may be the market pricing the next open rather than a mispricing.' : ' That is before the risk of holding it until the gap closes.') :
        'Every gap is smaller than the cost of trading it at $1,000. The prices are as tight as the pools allow.') + '</p></div>');
    host.innerHTML = cards.join('');
  }

  /* ---------- Same asset, different issuer ---------- */
  function crossIssuer() {
    var rows = [];
    (S.d.assets || []).forEach(function (a) {
      var t = a.tokens.filter(function (x) { return liquid(x) && x.premium != null && x.roundTrip1k != null; });
      if (t.length < 2) return;
      t.sort(function (x, y) { return x.premium - y.premium; });
      var lo = t[0], hi = t[t.length - 1], gap = (1 + hi.premium) / (1 + lo.premium) - 1;
      rows.push({ a: a, lo: lo, hi: hi, gap: gap, net: gap - hi.roundTrip1k / 2 - lo.roundTrip1k / 2, n: t.length });
    });
    rows.sort(function (x, y) { return y.net - x.net; });
    var host = $('[data-xiss]');
    if (!rows.length) { host.innerHTML = '<p class="muted">No asset has two liquid tokens right now.</p>'; return; }
    var best = rows[0];
    host.innerHTML = '<div class="table-wrap"><table class="data"><thead><tr><th class="t-left">Asset</th><th>Cheapest</th><th>Richest</th><th>Gap</th><th>Switch gain</th></tr></thead><tbody>' +
      rows.map(function (r) {
        return '<tr><td class="t-left"><span class="tokcell">' + TT.logo(r.a.id, r.a.ticker, r.a.image, 22) + '<span><b>' + TT.esc(r.a.ticker) + '</b><small>' + r.n + ' issuers</small></span></span></td>' +
          '<td><a href="' + TT.url('/token/' + r.lo.mint) + '">' + TT.esc(r.lo.issuer) + '</a><br><span class="small muted">' + TT.pct(r.lo.premium, 2, true) + '</span></td>' +
          '<td><a href="' + TT.url('/token/' + r.hi.mint) + '">' + TT.esc(r.hi.issuer) + '</a><br><span class="small muted">' + TT.pct(r.hi.premium, 2, true) + '</span></td>' +
          '<td>' + TT.pct(r.gap, 2) + '</td><td><b class="' + (r.net > 0 ? 'up' : 'muted') + '">' + (r.net > 0 ? TT.pct(r.net, 2, true) : 'below tolls') + '</b></td></tr>';
      }).join('') + '</tbody></table></div>' +
      '<p class="slip-note">' + (best.net > 0 ? 'Widest after tolls: ' + TT.esc(best.a.ticker) + '. Holding ' + TT.esc(best.hi.issuer) + ' and switching to ' + TT.esc(best.lo.issuer) + ' keeps ' + TT.pct(best.net, 2) + ' of the position.' : 'Every gap is smaller than the tolls to switch: the issuers are priced in line.') + '</p>';
  }

  /* ---------- Perps on the same asset ---------- */
  function perps() {
    var rows = [];
    (S.d.assets || []).forEach(function (a) {
      var p = a.perps;
      if (!p || !p.price) return;
      var t = a.tokens.filter(function (x) { return liquid(x) && (!x.unit || /ounce/i.test(x.unit)); }).sort(function (x, y) { return (y.reserveUsd || 0) - (x.reserveUsd || 0); })[0];
      var basis = t ? (t.execUsd / (t.multiplier || 1)) / p.price - 1 : null;
      rows.push({ a: a, p: p, t: t, basis: basis });
    });
    rows.sort(function (x, y) { return (y.p.oi || 0) - (x.p.oi || 0); });
    var host = $('[data-sperp]');
    if (!rows.length) { host.innerHTML = '<p class="muted">No perpetual market lists these assets right now.</p>'; return; }
    host.innerHTML = '<div class="table-wrap"><table class="data"><thead><tr><th class="t-left">Asset</th><th>Token vs perp</th><th>Perp price</th><th class="hide-sm">Funding a year</th><th class="hide-sm">Open interest</th></tr></thead><tbody>' +
      rows.slice(0, 14).map(function (r) {
        var venues = r.p.venues.map(function (v) { return v.market; }).filter(function (m, i, all) { return all.indexOf(m) === i; }).slice(0, 4).join(', ');
        return '<tr><td class="t-left"><span class="tokcell">' + TT.logo(r.a.id, r.a.ticker, r.a.image, 22) + '<span><b>' + TT.esc(r.a.ticker) + '</b><small title="' + TT.esc(venues) + '">' + TT.esc(venues) + '</small></span></span></td>' +
          '<td>' + (r.basis == null ? '<span class="muted small">no liquid token</span>' : '<b class="' + TT.signCls(r.basis) + '">' + TT.pct(r.basis, 2, true) + '</b><br><span class="small muted">' + TT.esc(r.t.issuer) + '</span>') + '</td>' +
          '<td>' + TT.usd(r.p.price) + (r.p.vsListed != null ? '<br><span class="small muted">' + TT.pct(r.p.vsListed, 2, true) + ' vs listed</span>' : '') + '</td>' +
          '<td class="hide-sm">' + TT.pct(r.p.aprWeighted, 1, true) + '</td><td class="hide-sm">' + TT.usd(r.p.oi, { compact: true }) + '</td></tr>';
      }).join('') + '</tbody></table></div>';
  }

  /* ---------- Weekend gaps ---------- */
  function gaps() {
    var host = $('[data-gaps]');
    TT.api('/api/stocks/gaps', { timeout: 120000 }).then(function (d) {
      if (!d.rows.length) { host.innerHTML = '<p class="muted">Not enough history to measure weekends yet.</p>'; return; }
      var live = d.rows.filter(function (r) { return r.live; });
      var tot = 0, hit = 0;
      d.rows.forEach(function (r) { if (r.hitRate != null) { tot += r.counted; hit += r.hitRate * r.counted; } });
      $('[data-gap-scope]').textContent = tot ? 'Called the direction ' + Math.round(hit) + ' of ' + tot + ' times' : '';
      host.innerHTML = (live.length ? '<h3 class="h3-ic">Market shut now: what the tokens imply for the next open</h3><div class="table-wrap"><table class="data"><thead><tr><th class="t-left">Asset</th><th>Last close</th><th>Tokens since then</th><th>Implied open</th></tr></thead><tbody>' +
        live.map(function (r) {
          return '<tr><td class="t-left"><span class="tokcell">' + TT.logo(r.id, r.ticker, r.image, 22) + '<span><b>' + TT.esc(r.ticker) + '</b><small>' + TT.esc(r.name) + '</small></span></span></td><td>' + TT.usd(r.live.lastClose) + '</td>' +
            '<td class="' + TT.signCls(r.live.tokenMove) + '"><b>' + TT.pct(r.live.tokenMove, 2, true) + '</b></td><td>' + TT.usd(r.live.impliedOpen) + '</td></tr>';
        }).join('') + '</tbody></table></div>' : '') +
        '<h3 class="h3-ic">Track record, last ' + (d.rows[0] ? d.rows[0].weekends : 0) + ' weekends</h3><div class="table-wrap"><table class="data"><thead><tr><th class="t-left">Asset</th><th>Direction right</th><th>Average miss</th><th class="hide-sm">Average listed gap</th><th class="hide-md t-left">Last weekends (token / listed)</th></tr></thead><tbody>' +
        d.rows.map(function (r) {
          return '<tr><td class="t-left"><b>' + TT.esc(r.ticker) + '</b></td><td>' + (r.hitRate == null ? TT.why('too few weekends', 'No weekend with a listed gap of 0.25% or more to score') : TT.pct(r.hitRate, 0) + ' <span class="small muted">of ' + r.counted + '</span>') + '</td>' +
            '<td>' + TT.pct(r.meanError, 2) + '</td><td class="hide-sm">' + TT.pct(r.meanAbsGap, 2) + '</td><td class="t-left hide-md small">' + r.history.map(function (w) { return '<span class="' + (((w.implied > 0) === (w.actual > 0)) ? 'up' : 'down') + '">' + TT.pct(w.implied, 1, true).replace(/<[^>]+>/g, '') + '/' + TT.pct(w.actual, 1, true).replace(/<[^>]+>/g, '') + '</span>'; }).join(' ') + '</td></tr>';
        }).join('') + '</tbody></table></div><p class="src">Tokenized prices: CoinGecko RWA hourly chart. Listed opens and closes: Yahoo Finance daily bars.</p>';
    }).catch(function (e) { host.innerHTML = TT.errorBox(e.message, gaps); });
  }

  /* ---------- Stock token carry ---------- */
  function carryAssets() {
    var sel = $('[data-scarry] [data-in="asset"]');
    var list = (S.d.assets || []).filter(function (a) { return a.perps && a.perps.aprWeighted != null && a.tokens.some(function (t) { return liquid(t) && t.roundTrip1k != null; }); });
    sel.innerHTML = list.map(function (a) { return '<option value="' + a.id + '">' + TT.esc(a.ticker) + ' (' + TT.pct(a.perps.aprWeighted, 1, true).replace(/<[^>]+>/g, '') + ' funding)</option>'; }).join('');
    carry();
  }
  function carry() {
    var f = $('[data-scarry]'), out = $('[data-scarry-out]');
    var id = $('[data-in="asset"]', f).value, a = (S.d.assets || []).filter(function (x) { return x.id === id; })[0];
    if (!a) { out.innerHTML = '<p class="muted">No asset has both a liquid token and a perpetual right now.</p>'; return; }
    var usd = parseFloat($('[data-in="usd"]', f).value) || 0, days = parseFloat($('[data-in="days"]', f).value) || 0, fee = (parseFloat($('[data-in="fee"]', f).value) || 0) / 100;
    var t = a.tokens.filter(function (x) { return liquid(x) && x.roundTrip1k != null; }).sort(function (x, y) { return x.roundTrip1k - y.roundTrip1k; })[0];
    var funding = usd * a.perps.aprWeighted * days / 365, rt = usd * Math.max(0, t.roundTrip1k), fees = usd * fee * 2;
    var net = funding - rt - fees, perShare = t.execUsd / (t.multiplier || 1), vsPerp = a.perps.price ? perShare / a.perps.price - 1 : null;
    var daily = usd * a.perps.aprWeighted / 365;
    out.innerHTML = '<dl class="slip-lines"><div><dt>Token leg (' + TT.esc(t.issuer) + ') round trip</dt><dd class="toll">' + TT.usd(rt) + ' <span class="muted small">' + TT.pct(t.roundTrip1k, 2) + ' at $1,000; larger sizes cost more</span></dd></div>' +
      '<div><dt>Perp fees, open and close</dt><dd class="toll">' + TT.usd(fees) + '</dd></div>' +
      '<div><dt>Funding over ' + days + ' days at ' + TT.pct(a.perps.aprWeighted, 1, true) + ' a year</dt><dd class="' + TT.signCls(funding) + '">' + TT.usd(funding, { signed: true }) + '</dd></div>' +
      '<div><dt>Token against the perp now</dt><dd>' + (vsPerp == null ? TT.why('no perp price') : TT.pct(vsPerp, 2, true)) + '</dd></div></dl>' +
      '<div class="slip-total plain"><span>Net carry before the premium moves</span><b class="' + TT.signCls(net) + '">' + TT.usd(net, { signed: true }) + '</b></div>' +
      '<p class="slip-note">' + (daily <= 0 ? 'Funding is negative: shorts pay longs here, so this carry loses money unless it flips. ' : 'Funding covers the costs after ' + Math.ceil((rt + fees) / daily) + ' days at the current rate. ') +
      (vsPerp == null ? '' : 'The token trades ' + (vsPerp < 0 ? 'below' : 'above') + ' the perp by ' + TT.pct(Math.abs(vsPerp), 2) + '; if that closes you ' + (vsPerp < 0 ? 'gain' : 'lose') + ' about ' + TT.usd(Math.abs(vsPerp * usd)) + ' on top. ') + 'Funding changes every interval.</p>';
  }

  function renderAlerts() {
    var all = S.d ? flat() : [];
    var byMint = {};
    all.forEach(function (x) { byMint[x.t.mint] = x.t; });
    var list = TT.alerts.all().filter(function (a) { return a.kind === 'stock'; });
    $('[data-salert-list]').innerHTML = list.map(function (a) {
      var t = byMint[a.mint];
      return '<li' + (a.hit ? ' class="hit"' : '') + '><span>' + TT.esc(t ? t.symbol + ' (' + t.issuer + ')' : TT.short(a.mint)) + ' gap wider than ' + a.level + '%' + (a.hit ? ' <b class="toll">triggered</b>' : '') + '</span>' +
        '<button class="btn btn-line" type="button" data-rm="' + a.id + '">Remove</button></li>';
    }).join('') || '<li class="muted">No premium alerts yet.</li>';
    $$('[data-rm]').forEach(function (b) { b.addEventListener('click', function () { TT.alerts.remove(b.getAttribute('data-rm')); renderAlerts(); }); });
  }

  function load() {
    var st = $('[data-stock-status]');
    TT.status(st, 'loading', 'Loading stock tokens, share prices and live Jupiter quotes');
    TT.api('/api/stocks', { timeout: 90000 }).then(function (d) {
      S.d = d;
      render();
      insights();
      crossIssuer();
      perps();
      carryAssets();
      var toks = flat().filter(function (x) { return liquid(x.t); });
      $('[data-salert-form] [data-in="token"]').innerHTML = toks.map(function (x) { return '<option value="' + x.t.mint + '">' + TT.esc(x.t.symbol + ' (' + x.t.issuer + ')') + '</option>'; }).join('');
      renderAlerts();
      var ref = (d.assets || []).filter(function (a) { return a.ref; })[0];
      TT.status(st, 'live', flat().length + ' tokens on ' + d.assets.length + ' stocks, ETFs and gold. US market: ' + (ref ? sessionText(ref.ref).replace('market ', '') : 'status unknown') + '. Updated ' + TT.ago(d.updated));
    }).catch(function (e) {
      TT.status(st, 'error', 'Could not load stock tokens');
      $('[data-stock-body]').innerHTML = '<tr><td colspan="8" class="t-left">' + TT.errorBox(e.message, load) + '</td></tr>';
    });
  }

  $$('[data-type] [data-t]').forEach(function (b) {
    b.addEventListener('click', function () {
      S.type = b.getAttribute('data-t');
      $$('[data-type] [data-t]').forEach(function (x) { x.setAttribute('aria-checked', x === b ? 'true' : 'false'); });
      if (S.d) render();
    });
  });
  $('[data-liquid]').addEventListener('change', function (e) { S.liquid = e.target.checked; if (S.d) render(); });
  $('[data-salert-form]').addEventListener('submit', function (e) {
    e.preventDefault();
    var f = e.target, lvl = parseFloat($('[data-in="level"]', f).value), mint = $('[data-in="token"]', f).value;
    if (!mint || !(lvl > 0)) { TT.toast('Pick a token and a gap above zero.', true); return; }
    TT.alerts.add({ kind: 'stock', mint: mint, level: lvl });
    renderAlerts();
    TT.toast('Alert saved in this browser.');
  });
  document.addEventListener('tt:alerts', renderAlerts);
  $$('[data-scarry] input, [data-scarry] select').forEach(function (i) { i.addEventListener('input', function () { if (S.d) carry(); }); i.addEventListener('change', function () { if (S.d) carry(); }); });
  gaps();
  load();
  setInterval(function () { if (!document.hidden) load(); }, 300000);
})();
