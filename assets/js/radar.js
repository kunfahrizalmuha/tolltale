/* Radar: movers, new listings, attention and sectors, each against the exit. */
(function () {
  'use strict';
  var TT = window.TT, $ = TT.$, $$ = TT.$$;
  var S = { dur: '24h', loaded: {}, tolls: {} };

  function tok(mint, sym, name, img, sub, dup) {
    return '<a class="tokcell" href="' + TT.url('/token/' + mint) + '">' + TT.logo(mint, sym, img, 26) + '<span><b>' + TT.esc(sym) + '</b><small>' + TT.esc(sub || name || '') + '</small>' + (dup || '') + '</span></a>';
  }
  function depth(r) {
    if (r == null) return TT.why('no market value', 'Exit depth sets the money in its pools against the market value, and CoinGecko has no market value for this token');
    var cls = r < 0.03 ? 'chip-fail' : r < 0.1 ? 'chip-watch' : 'chip-ok';
    return '<span class="chip ' + cls + '">' + (r >= 1 ? '100%+' : (r * 100).toFixed(r < 0.1 ? 1 : 0) + '%') + '</span>';
  }
  function tollBtn(mint) {
    var t = S.tolls[mint];
    if (t) return tollCell(t);
    return '<button class="btn btn-line btn-sm" type="button" data-rt="' + mint + '">Check</button>';
  }
  function tollCell(t) {
    if (!t.found) return TT.why('not found', 'Solana does not know this token address');
    if (t.noSell) return '<b class="down">cannot sell</b>';
    if (t.rt100 == null) return '<span class="muted small">no Jupiter route</span>';
    return '<b class="toll">' + TT.tollPct(t.rt100) + '</b><br><span class="small muted">at $100; ' + TT.tollPct(t.rt500).replace(/<[^>]+>/g, '') + ' at $500</span>';
  }
  function bindToll(host) {
    $$('[data-rt]', host).forEach(function (b) {
      b.addEventListener('click', function () {
        var m = b.getAttribute('data-rt');
        b.setAttribute('aria-busy', 'true');
        b.disabled = true;
        TT.api('/api/pulse/toll/' + m, { timeout: 60000 }).then(function (t) { S.tolls[m] = t; b.parentNode.innerHTML = tollCell(t); })
          .catch(function (e) { b.removeAttribute('aria-busy'); b.disabled = false; TT.toast(e.message, true); });
      });
    });
  }
  function table(head, rows) {
    return '<div class="table-wrap"><table class="data"><thead><tr>' + head.map(function (h) { return '<th' + (h[1] ? ' class="' + h[1] + '"' : '') + '>' + h[0] + '</th>'; }).join('') + '</tr></thead><tbody>' + rows.join('') + '</tbody></table></div>';
  }

  /* ---------- Movers ---------- */
  function movers() {
    ['gainers', 'losers'].forEach(function (k) { $('[data-mv="' + k + '"]').innerHTML = '<p class="loading-note">Reading CoinGecko movers and quoting a $1,000 round trip for each Solana one on Jupiter.</p><div class="skel-lines"><i></i><i></i><i></i></div>'; });
    TT.api('/api/radar/movers?d=' + S.dur, { timeout: 120000 }).then(function (d) {
      var all = d.gainers.concat(d.losers), dear = all.filter(function (r) { return r.toll1k != null && r.toll1k > 0.05; }).length;
      var eaten = all.filter(function (r) { return r.tollShare != null && r.tollShare > 0.25; }).length, stuck = all.filter(function (r) { return r.noSell; }).length;
      var cards = $('[data-mv-cards]');
      cards.hidden = false;
      cards.innerHTML = '<div class="sumcard"><span class="lbl">Solana coins among the movers</span><b>' + all.length + '</b><small>of ' + d.scanned + ' top movers on CoinGecko</small></div>' +
        '<div class="sumcard"><span class="lbl">Round trip above 5%</span><b class="toll">' + dear + '</b><small>at $1,000 on Jupiter, right now</small></div>' +
        '<div class="sumcard"><span class="lbl">Toll eats a quarter of the move</span><b>' + eaten + '</b><small>the chart overstates what you keep</small></div>' +
        '<div class="sumcard"><span class="lbl">Cannot be sold back</span><b class="' + (stuck ? 'down' : '') + '">' + stuck + '</b><small>buy quote, no sell quote</small></div>';
      var noRoute = TT.why('no route', 'Jupiter returned no full $1,000 round trip for this token right now (no pool deep enough, or none it can reach)');
      ['gainers', 'losers'].forEach(function (k) {
        var list = d[k], host = $('[data-mv="' + k + '"]');
        if (!list.length) { host.innerHTML = '<p class="muted">No Solana coin is among the top ' + (k === 'gainers' ? 'gainers' : 'losers') + ' in this window.</p>'; return; }
        host.innerHTML = table([['Token', 't-left'], ['Move'], ['$1k round trip'], ['Toll share', 'hide-sm'], ['Fill gap', 'hide-md'], ['Volume', 'hide-sm']], list.map(function (r) {
          return '<tr><td class="t-left">' + tok(r.mint, r.symbol, r.name, r.image, r.rank ? 'rank #' + r.rank : r.name) + '</td>' +
            '<td class="' + TT.signCls(r.change) + '"><b>' + TT.pct(r.change, 1, true) + '</b></td>' +
            '<td>' + (r.noSell ? '<b class="down">cannot sell</b>' : d.tollsPending ? '<span class="muted small">Jupiter busy, refresh soon</span>' : r.toll1k == null ? noRoute : '<b class="toll">' + TT.tollPct(r.toll1k) + '</b>') + '</td>' +
            '<td class="hide-sm">' + (r.tollShare == null ? (r.toll1k == null ? noRoute : TT.why('no move')) : TT.pct(r.tollShare, 0)) + '</td>' +
            '<td class="hide-md">' + (r.fillGap == null ? (r.toll1k == null ? noRoute : TT.why('no price')) : TT.pct(r.fillGap, 2, true)) + '</td>' +
            '<td class="hide-sm">' + TT.usd(r.volume24h, { compact: true }) + '</td></tr>';
        }));
      });
    }).catch(function (e) { ['gainers', 'losers'].forEach(function (k) { $('[data-mv="' + k + '"]').innerHTML = TT.errorBox(e.message, movers); }); });
  }

  /* ---------- New listings ---------- */
  function listings() {
    var host = $('[data-lst]');
    host.innerHTML = '<p class="loading-note">Reading the newest CoinGecko listings and their Solana pools.</p><div class="skel-lines"><i></i><i></i><i></i><i></i></div>';
    TT.api('/api/radar/listings', { timeout: 90000 }).then(function (d) {
      $('[data-lst-scope]').textContent = d.rows.length + ' of the ' + d.scanned + ' newest listings live on Solana';
      if (!d.rows.length) { host.innerHTML = '<p class="muted">None of the newest listings is a Solana token right now.</p>'; return; }
      // The round trip and the exit depth, the answers, come right after the name: on a phone they are in view.
      var dup = TT.sameNames(d.rows);
      host.innerHTML = table([['Token', 't-left'], ['Round trip'], ['Exit depth'], ['Liquidity'], ['Listed'], ['Market cap', 'hide-sm'], ['24h', 'hide-sm'], ['Origin', 'hide-md t-left']], d.rows.map(function (r, i) {
        return '<tr><td class="t-left">' + tok(r.mint, r.symbol, r.name, r.image, null, dup[i]) + '</td><td>' + tollBtn(r.mint) + '</td><td>' + depth(r.depthRatio) + '</td>' +
          '<td>' + TT.usd(r.liquidityUsd, { compact: true }) + '</td><td>' + TT.ago(r.listedAt) + '</td><td class="hide-sm">' + TT.usd(r.mcapUsd, { compact: true }) + '</td>' +
          '<td class="hide-sm ' + TT.signCls(r.change24h) + '">' + TT.pct(r.change24h, 1, true) + '</td><td class="hide-md t-left small">' + TT.esc(r.launchpad || 'no launchpad record') + '</td></tr>';
      }));
      bindToll(host);
    }).catch(function (e) { host.innerHTML = TT.errorBox(e.message, listings); });
  }

  /* ---------- Attention ---------- */
  function attention() {
    var host = $('[data-att]');
    host.innerHTML = '<p class="loading-note">Reading trending searches and trending pools.</p><div class="skel-lines"><i></i><i></i><i></i><i></i></div>';
    TT.api('/api/radar/attention', { timeout: 90000 }).then(function (d) {
      $('[data-att-cats]').textContent = d.categories.length ? 'Trending categories: ' + d.categories.map(function (c) { return c.name; }).slice(0, 4).join(', ') : '';
      if (!d.rows.length) { host.innerHTML = '<p class="muted">No Solana token is trending right now.</p>'; return; }
      // Two different tokens with the same name can both trend: each shows its address, the smaller as a look-alike.
      var dup = TT.sameNames(d.rows);
      host.innerHTML = table([['Token', 't-left'], ['Round trip'], ['Liquidity'], ['Turnover'], ['Why it is watched', 't-left'], ['Exit depth', 'hide-sm'], ['24h volume', 'hide-md']], d.rows.map(function (r, i) {
        var hot = r.turnover != null && r.turnover > 20;
        return '<tr><td class="t-left">' + tok(r.mint, r.symbol, r.name, r.image, null, dup[i]) + '</td><td>' + tollBtn(r.mint) + '</td>' +
          '<td>' + TT.usd(r.liquidityUsd, { compact: true }) + '</td><td>' + (r.turnover == null ? TT.why('no volume', 'No trading volume reported for the last 24 hours') : '<b class="' + (hot ? 'toll' : '') + '" data-tip="A day of trading is ' + r.turnover.toFixed(1) + ' times the money in its pools">' + r.turnover.toFixed(r.turnover < 10 ? 1 : 0) + 'x</b>') + '</td>' +
          '<td class="t-left small">' + r.signals.map(function (s) { return '<span class="chip chip-dex">' + TT.esc(s) + '</span>'; }).join(' ') + '</td>' +
          '<td class="hide-sm">' + depth(r.depthRatio) + '</td><td class="hide-md">' + TT.usd(r.volume24h, { compact: true }) + '</td></tr>';
      }));
      bindToll(host);
    }).catch(function (e) { host.innerHTML = TT.errorBox(e.message, attention); });
  }

  /* ---------- Sectors ---------- */
  function sectors() {
    TT.api('/api/radar/sectors', { timeout: 90000 }).then(function (d) {
      $('[data-sec]').innerHTML = d.solana.length ? table([['Sector', 't-left'], ['24h'], ['Market cap'], ['Volume', 'hide-sm'], ['Turnover', 'hide-sm'], ['Largest coins', 'hide-md t-left']], d.solana.map(function (s) {
        return '<tr><td class="t-left"><b>' + TT.esc(s.name) + '</b></td><td class="' + TT.signCls(s.change24h) + '"><b>' + TT.pct(s.change24h, 1, true) + '</b></td><td>' + TT.usd(s.mcapUsd, { compact: true }) + '</td>' +
          '<td class="hide-sm">' + TT.usd(s.volume24h, { compact: true }) + '</td><td class="hide-sm">' + (s.turnover == null ? TT.why('no volume') : TT.pct(s.turnover, 1)) + '</td>' +
          '<td class="hide-md t-left"><span class="logos">' + (s.top || []).map(function (u) { return '<img src="' + TT.esc(u) + '" alt="" width="20" height="20" loading="lazy">'; }).join('') + '</span></td></tr>';
      })) : '<p class="muted">No Solana sector data right now.</p>';
      $('[data-nar]').innerHTML = d.narratives.length ? d.narratives.map(function (n) {
        return '<article class="card nar"><h3>' + TT.esc(n.name) + '</h3><p class="nar-num"><b>' + TT.usd(n.volume24h, { compact: true }) + '</b> traded in 24h, liquidity ' + TT.usd(n.liquidityUsd, { compact: true }) + '</p>' +
          '<p class="small">Volume change: 1h <b class="' + TT.signCls(n.volChange1h) + '">' + TT.pct(n.volChange1h, 0, true) + '</b>, 6h <b class="' + TT.signCls(n.volChange6h) + '">' + TT.pct(n.volChange6h, 0, true) + '</b>, 24h <b class="' + TT.signCls(n.volChange24h) + '">' + TT.pct(n.volChange24h, 0, true) + '</b></p>' +
          (n.pools.length ? '<ul class="nar-pools">' + n.pools.map(function (p) {
            return '<li>' + tok(p.mint, p.symbol, '', p.image, TT.usd(p.liquidityUsd, { compact: true }).replace(/<[^>]+>/g, '') + ' liquidity') + '<span class="' + TT.signCls(p.change24h) + '">' + TT.pct(p.change24h, 0, true) + '</span></li>';
          }).join('') + '</ul>' : '<p class="small muted">Busiest pools are on other chains.</p>') + '</article>';
      }).join('') : '<p class="muted">No narrative data right now.</p>';
    }).catch(function (e) { $('[data-sec]').innerHTML = TT.errorBox(e.message, sectors); });
  }

  var LOAD = { movers: movers, listings: listings, attention: attention, sectors: sectors };
  function show(t, push) {
    $$('[data-rtabs] [data-t]').forEach(function (b) { var on = b.getAttribute('data-t') === t; b.setAttribute('aria-selected', on ? 'true' : 'false'); b.setAttribute('aria-checked', on ? 'true' : 'false'); });
    $$('[data-p]').forEach(function (p) { p.hidden = p.getAttribute('data-p') !== t; });
    if (!S.loaded[t]) { S.loaded[t] = 1; LOAD[t](); }
    if (push) history.replaceState(null, '', '#' + t);
  }
  $$('[data-rtabs] [data-t]').forEach(function (b) { b.addEventListener('click', function () { show(b.getAttribute('data-t'), true); }); });
  $$('[data-dur] [data-d]').forEach(function (b) {
    b.addEventListener('click', function () {
      S.dur = b.getAttribute('data-d');
      $$('[data-dur] [data-d]').forEach(function (x) { x.setAttribute('aria-checked', x === b ? 'true' : 'false'); });
      movers();
    });
  });
  var h = location.hash.replace('#', '');
  show(LOAD[h] ? h : 'movers', false);
})();
