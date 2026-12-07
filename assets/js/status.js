/* Data status: CoinGecko usage, endpoints and desk freshness. */
(function () {
  'use strict';
  var TT = window.TT, $ = TT.$;
  function load() {
    TT.api('/api/status').then(function (d) {
      var c = d.coingecko, used = c.monthlyUsed, cap = c.monthlyCredit;
      $('[data-st-cards]').innerHTML =
        '<div class="sumcard"><span class="lbl">CoinGecko endpoints in use</span><b>' + c.endpointsUsed + '</b><small>on-chain, market, derivatives, RWA, news and treasury</small></div>' +
        '<div class="sumcard"><span class="lbl">Calls today</span><b>' + TT.num(c.todayUsed) + '</b><small>of a ' + TT.num(c.todayCap) + ' daily cap Tolltale sets itself</small></div>' +
        '<div class="sumcard"><span class="lbl">Monthly allowance left</span><b>' + (c.monthlyRemaining == null ? 'n/a' : TT.num(c.monthlyRemaining)) + '</b><small>' + (cap ? TT.num(used) + ' of ' + TT.num(cap) + ' used, ' + c.rateLimitPerMinute + ' calls a minute' : 'from CoinGecko /key') + '</small></div>' +
        '<div class="sumcard"><span class="lbl">Jupiter calls this minute</span><b>' + d.jupiter.usedThisMinute + '</b><small>of ' + d.jupiter.perMinute + ' shared by every visitor</small></div>';
      var by = c.byEndpoint || {};
      $('[data-st-endpoints]').innerHTML = '<div class="table-wrap"><table class="data"><thead><tr><th class="t-left">Endpoint</th><th class="t-left hide-sm">Used for</th><th>Today</th></tr></thead><tbody>' +
        c.catalog.map(function (e) { return '<tr><td class="t-left mono small">' + TT.esc(e[0]) + '</td><td class="t-left hide-sm small">' + TT.esc(e[1]) + '</td><td>' + (by[e[0]] || 0) + '</td></tr>'; }).join('') + '</tbody></table></div>' +
        '<p class="slip-note">Counts start at 00:00 UTC and include only calls that reached CoinGecko; cache hits are free.</p>';
      $('[data-st-desks]').innerHTML = '<div class="table-wrap"><table class="data"><thead><tr><th class="t-left">Desk</th><th>Last refreshed</th></tr></thead><tbody>' +
        d.desks.map(function (x) { return '<tr><td class="t-left">' + TT.esc(x.name) + '</td><td>' + (x.ageSec == null ? '<span class="muted">not built yet</span>' : TT.ago(d.updated - x.ageSec)) + '</td></tr>'; }).join('') + '</tbody></table></div>';
      TT.status($('[data-st-status]'), 'live', 'Read ' + TT.ago(d.updated));
    }).catch(function (e) { TT.status($('[data-st-status]'), 'error', e.message); });
  }
  load();
  setInterval(function () { if (!document.hidden) load(); }, 60000);
})();
