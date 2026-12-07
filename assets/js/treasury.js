/* Treasury desk: stablecoins into USDC and liquid staking tokens into SOL, at size. */
(function () {
  'use strict';
  var TT = window.TT, $ = TT.$;
  function cell(v) {
    if (v == null) return '<td><span class="lv-fail small">no route</span></td>';
    return '<td class="' + (v >= 0.01 ? 'toll' : '') + '"><b>' + TT.tollPct(v) + '</b></td>';
  }
  function controls(c) {
    if (!c) return '<span class="muted small">n/a</span>';
    var x = [];
    if (c.permanentDelegate) x.push('can move tokens');
    if (c.pausable) x.push('can pause');
    if (c.freeze) x.push('can freeze');
    if (c.mint) x.push('can mint');
    return x.length ? '<span class="lv-watch small">' + x.join(', ') + '</span>' : '<span class="muted small">none</span>';
  }
  function sc(key, html, note) {
    var b = $('[data-sc="' + key + '"]'), n = $('[data-scn="' + key + '"]');
    if (b) b.innerHTML = html;
    if (n) n.innerHTML = note || '';
  }
  function tok(x) { return '<span class="tokcell">' + TT.logo(x.mint, x.symbol, null, 22) + TT.esc(x.symbol) + '</span>'; }
  function summary(d) {
    var st = d.stables.filter(function (x) { return x.exits['1000000'] != null; });
    st.sort(function (a, b) { return b.exits['1000000'] - a.exits['1000000']; });
    if (st.length) {
      sc('worst', TT.pct(st[0].exits['1000000'], 1), tok(st[0]) + ' loses ' + TT.usd(st[0].exits['1000000'] * 1e6, { compact: true }));
      var best = st[st.length - 1];
      sc('best', TT.tollPct(best.exits['1000000']), tok(best));
    }
    var ls = d.lsts.filter(function (x) { return x.exits['10000'] != null; });
    ls.sort(function (a, b) { return a.exits['10000'] - b.exits['10000']; });
    if (ls.length) {
      sc('deep', TT.tollPct(ls[0].exits['10000']), tok(ls[0]));
      sc('thin', TT.pct(ls[ls.length - 1].exits['10000'], 2), tok(ls[ls.length - 1]));
    }
  }
  function load() {
    var st = $('[data-tr-status]');
    TT.status(st, 'loading', 'Asking Jupiter for live quotes on 14 tokens');
    TT.api('/api/treasury', { timeout: 120000 }).then(function (d) {
      $('[data-st-body]').innerHTML = d.stables.map(function (s) {
        var dep = s.priceUsd != null ? s.priceUsd - 1 : null;
        return '<tr><td class="t-left"><a class="tokcell" href="' + TT.url('/token/' + s.mint) + '">' + TT.logo(s.mint, s.symbol, null, 26) + '<b>' + TT.esc(s.symbol) + '</b></a></td>' +
          '<td>' + (s.priceUsd == null ? 'n/a' : '$' + s.priceUsd.toFixed(4)) + (dep != null && Math.abs(dep) >= 0.005 ? '<br><span class="small lv-fail">off peg ' + TT.pct(dep, 2, true) + '</span>' : '') + '</td>' +
          cell(s.exits['10000']) + cell(s.exits['100000']) + cell(s.exits['1000000']) +
          '<td class="hide-sm">' + TT.usd(s.reserveUsd, { compact: true }) + '</td><td class="t-left hide-md">' + controls(s.controls) + '</td></tr>';
      }).join('') || '<tr><td colspan="7" class="t-left muted">No stablecoins found.</td></tr>';
      $('[data-lst-body]').innerHTML = d.lsts.map(function (s) {
        return '<tr><td class="t-left"><a class="tokcell" href="' + TT.url('/token/' + s.mint) + '">' + TT.logo(s.mint, s.symbol, null, 26) + '<b>' + TT.esc(s.symbol) + '</b></a></td>' +
          '<td>' + (s.solPerToken == null ? 'n/a' : s.solPerToken.toFixed(4) + ' SOL') + '</td>' +
          cell(s.exits['100']) + cell(s.exits['1000']) + cell(s.exits['10000']) +
          '<td class="hide-sm">' + TT.usd(s.reserveUsd, { compact: true }) + '</td></tr>';
      }).join('') || '<tr><td colspan="6" class="t-left muted">No liquid staking tokens found.</td></tr>';
      summary(d);
      TT.status(st, 'live', 'Quoted by Jupiter ' + TT.ago(d.updated) + '. SOL at ' + TT.usd(d.solUsd).replace(/<[^>]+>/g, ''));
    }).catch(function (e) {
      TT.status(st, 'error', 'Could not load the treasury desk');
      $('[data-st-body]').innerHTML = '<tr><td colspan="7" class="t-left">' + TT.errorBox(e.message, load) + '</td></tr>';
    });
  }
  function companies() {
    var host = $('[data-co]');
    TT.api('/api/treasury/companies', { timeout: 90000 }).then(function (d) {
      if (!d.found) { host.innerHTML = '<p class="muted">CoinGecko has no treasury data for SOL right now.</p>'; return; }
      var p1 = d.exit && d.exit.p1;
      $('[data-co-scope]').textContent = d.companies.length + ' companies, ' + TT.amount(d.totalSol) + ' SOL, ' + TT.pct(d.dominance, 2).replace(/<[^>]+>/g, '') + ' of supply';
      host.innerHTML = '<div class="table-wrap"><table class="data"><thead><tr><th class="t-left">Company</th><th>SOL held</th><th>Worth now</th><th class="hide-sm">Share of supply</th><th>Days at 10% of DEX volume</th><th class="hide-md">Sales under 1% loss</th></tr></thead><tbody>' +
        d.companies.map(function (c) {
          return '<tr><td class="t-left"><b>' + TT.esc(c.name) + '</b><br><span class="small muted">' + TT.esc(c.symbol || '') + (c.country ? ', ' + TT.esc(c.country) : '') + '</span></td>' +
            '<td>' + TT.amount(c.sol) + '</td><td>' + TT.usd(c.usd, { compact: true }) + '</td><td class="hide-sm">' + TT.pct(c.shareOfSupply, 2) + '</td>' +
            '<td><b>' + (c.daysAt10pct == null ? 'n/a' : c.daysAt10pct < 1 ? 'under 1' : c.daysAt10pct.toFixed(1)) + '</b></td>' +
            '<td class="hide-md">' + (c.tranches1pct == null ? 'n/a' : (c.tranchesAtMost ? 'at most ' : '') + TT.num(c.tranches1pct)) + '</td></tr>';
        }).join('') + '</tbody></table></div>' +
        '<p class="slip-note">All ' + d.companies.length + ' together hold ' + TT.usd(d.totalUsd, { compact: true }) + ' of SOL against ' + TT.usd(d.dexVolume24h, { compact: true }) + ' of SOL traded on Solana DEXs in a day. ' +
        (p1 ? 'The largest single sale under 1% loss is ' + (p1.bound === 'above' ? 'more than ' : '') + TT.usd(p1.usd, { compact: true }) + ', so the counts of sales are upper bounds when it is "more than".' : '') + '</p>';
    }).catch(function (e) { host.innerHTML = TT.errorBox(e.message, companies); });
  }
  function depeg() {
    var host = $('[data-depeg]');
    TT.api('/api/stables/depeg', { timeout: 90000 }).then(function (d) {
      host.innerHTML = '<div class="table-wrap"><table class="data"><thead><tr><th class="t-left">Stablecoin</th><th>Now</th><th>Lowest in 90 days</th><th>Hours under $0.995</th><th class="hide-sm">Hours under $0.99</th><th>Exit $1M on Solana</th></tr></thead><tbody>' +
        d.rows.map(function (r) {
          var dev = 1 - r.min, cls = dev >= 0.01 ? 'down' : dev >= 0.005 ? 'toll' : '';
          return '<tr><td class="t-left"><b>' + TT.esc(r.symbol) + '</b></td><td>$' + r.price.toFixed(4) + '</td><td class="' + cls + '"><b>$' + r.min.toFixed(4) + '</b><br><span class="small muted">' + (r.minAt ? TT.when(r.minAt) : '') + '</span></td>' +
            '<td>' + r.hoursBelow995 + '</td><td class="hide-sm">' + r.hoursBelow99 + '</td><td class="toll">' + (r.symbol === 'USDC' ? '<span class="muted small">the reference</span>' : r.exit1m == null ? '<span class="muted small">not quoted</span>' : TT.tollPct(r.exit1m)) + '</td></tr>';
        }).join('') + '</tbody></table></div><p class="src">Hourly prices: CoinGecko API. Exit cost: Jupiter quotes from the desk above.</p>';
    }).catch(function (e) { host.innerHTML = TT.errorBox(e.message, depeg); });
  }
  load();
  companies();
  depeg();
})();
