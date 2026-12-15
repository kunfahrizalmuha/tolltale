/* Portfolio risk: VaR from pool prices, plus the cost of exiting each position at its size. */
(function () {
  'use strict';
  var TT = window.TT, $ = TT.$, $$ = TT.$$;
  var S = { src: 'watch', list: [], fit: false, auto: false };

  function renderList() {
    var host = $('[data-rlist]');
    host.innerHTML = S.list.length ? '<div class="table-wrap"><table class="data"><tbody>' + S.list.map(function (p, i) {
      return '<tr><td class="t-left"><span class="tokcell">' + TT.logo(p.mint, p.symbol, p.image, 22) + '<span><b>' + TT.esc(p.symbol || TT.short(p.mint)) + '</b><small>' + (p.usd ? TT.usd(p.usd).replace(/<[^>]+>/g, '') : TT.amount(p.amount) + ' tokens') + '</small></span></span></td>' +
        '<td><button class="link-btn" type="button" data-rdel="' + i + '" aria-label="Remove">' + TT.X + '</button></td></tr>';
    }).join('') + '</tbody></table></div>' : '<p class="muted small">No positions yet.</p>';
    $$('[data-rdel]', host).forEach(function (b) { b.addEventListener('click', function () { S.list.splice(+b.getAttribute('data-rdel'), 1); renderList(); }); });
  }
  function source(s) {
    S.src = s;
    $$('[data-rsrc] [data-s]').forEach(function (b) { b.setAttribute('aria-checked', b.getAttribute('data-s') === s ? 'true' : 'false'); });
    var body = $('[data-rsrc-body]');
    if (s === 'watch') {
      S.list = TT.watch.all().filter(function (w) { return w.amount > 0; }).map(function (w) { return { mint: w.mint, symbol: w.symbol, image: w.image, amount: w.amount }; });
      body.innerHTML = '<p class="muted small">' + (S.list.length ? S.list.length + ' positions from your <a href="' + TT.url('/watchlist') + '">watchlist</a>.' : 'Your <a href="' + TT.url('/watchlist') + '">watchlist</a> is empty. Add positions there, read a wallet, or type them in.') + '</p>';
      renderList();
    } else if (s === 'wallet') {
      body.innerHTML = '<form class="rule-form" data-rwal novalidate><label>Solana wallet<input type="text" data-in="addr" placeholder="Wallet address" spellcheck="false" autocomplete="off" value="' + TT.esc(TT.wallet.address || '') + '"></label><button class="btn btn-line" type="submit">Read holdings</button></form>';
      $('[data-rwal]').addEventListener('submit', function (e) {
        e.preventDefault();
        readWallet($('[data-rwal] [data-in="addr"]').value.trim());
      });
      S.list = [];
      renderList();
    } else {
      body.innerHTML = '<form class="rule-form" data-radd novalidate><label>Token<input type="search" data-in="q" placeholder="Ticker, name or mint" autocomplete="off" spellcheck="false"></label><label>Value (USD)<input type="number" inputmode="decimal" min="1" step="any" data-in="usd" placeholder="e.g. 5000"></label><button class="btn btn-line" type="submit">Add</button></form>';
      var input = $('[data-radd] [data-in="q"]'), picked = null;
      TT.tokenPicker(input, function (t) { picked = t; });
      $('[data-radd]').addEventListener('submit', function (e) {
        e.preventDefault();
        var usd = parseFloat($('[data-radd] [data-in="usd"]').value);
        if (!picked || !(usd > 0)) { TT.toast('Pick a token from the list and enter a dollar value.', true); return; }
        S.list = S.list.filter(function (p) { return p.mint !== picked.mint; }).concat([{ mint: picked.mint, symbol: picked.symbol, image: picked.image, usd: usd }]);
        renderList();
      });
      renderList();
    }
  }
  // A wallet is read the way the Telegram bot's Daily risk tab reads it: its 8 largest tokens above $1, stablecoins left out.
  function readWallet(a) {
    if (!/^[1-9A-HJ-NP-Za-km-z]{32,44}$/.test(a)) { TT.toast('That is not a Solana address.', true); return; }
    $('[data-rlist]').innerHTML = '<p class="loading-note">Reading the wallet from CoinGecko and pricing each holding.</p>';
    TT.api('/api/wallet/' + a + '/holdings').then(function (d) {
      S.list = d.holdings.filter(function (h) { return !h.stable && h.valueUsd > 1; }).slice(0, 8).map(function (h) { return { mint: h.mint, symbol: h.symbol, usd: h.valueUsd }; });
      S.fit = true;
      renderList();
      if (S.list.length) $('[data-rlist]').insertAdjacentHTML('beforeend', '<p class="muted small">The 8 largest tokens above $1. Stablecoins are left out: they do not move.</p>');
      else $('[data-rlist]').innerHTML = '<p class="muted small">Nothing to measure here: no token above $1 apart from stablecoins.</p>';
      if (S.auto && S.list.length) run();
      S.auto = false;
    }).catch(function (err) { $('[data-rlist]').innerHTML = '<p class="err small">' + TT.esc(err.message) + '</p>'; });
  }
  function card(label, html, note) { return '<div class="sumcard"><span class="lbl">' + label + '</span><b>' + html + '</b><small>' + (note || '') + '</small></div>'; }
  function run() {
    if (!S.list.length) { TT.toast('Add at least one position first.', true); return; }
    var btn = $('[data-rrun]');
    btn.setAttribute('aria-busy', 'true');
    $('[data-rpos]').innerHTML = '<p class="loading-note">Reading 90 days of pool prices and quoting each exit at its size on Jupiter.</p><div class="skel-lines"><i></i><i></i><i></i></div>';
    TT.api('/api/risk', { body: { positions: S.list.map(function (p) { return { mint: p.mint, usd: p.usd || 0, amount: p.amount || 0 }; }), fit: S.src === 'wallet' && S.fit }, timeout: 120000 }).then(function (d) {
      var c = $('[data-rcards]');
      c.hidden = false;
      c.innerHTML = card('Portfolio value', TT.usd(d.valueUsd, { cents: false }), d.positions.length + ' positions, ' + d.days + ' shared days') +
        card('One-day VaR, 99%', '<span class="down">' + TT.usd(d.var99, { cents: false }) + '</span>', '95%: ' + TT.usd(d.var95, { cents: false }).replace(/<[^>]+>/g, '') + '; daily volatility ' + TT.pct(d.dailyVol, 2).replace(/<[^>]+>/g, '')) +
        card('Worst day in the window', '<span class="down">' + TT.usd(d.worstDay, { cents: false }) + '</span>', 'historical 95%: ' + TT.usd(d.histVar95, { cents: false }).replace(/<[^>]+>/g, '')) +
        card('Exit cost at size', '<span class="toll">' + TT.usd(d.exitCostUsd) + '</span>', d.exitKnown ? 'selling every position now, live quotes' : 'some positions could not be quoted') +
        card('Liquidity-adjusted VaR', '<span class="down">' + TT.usd(d.lvar99, { cents: false }) + '</span>', '99% VaR plus the exit cost');
      $('[data-rpos]').innerHTML = '<div class="table-wrap"><table class="data"><thead><tr><th class="t-left">Position</th><th>Weight</th><th>Risk share</th><th class="hide-sm">Daily vol</th><th>Exit cost</th><th class="hide-md">Equal-risk weight</th><th class="hide-md">Days to exit</th></tr></thead><tbody>' +
        d.positions.map(function (p) {
          var heavy = p.riskShare != null && p.riskShare > p.weight * 1.3;
          return '<tr><td class="t-left"><a class="tokcell" href="' + TT.url('/token/' + p.mint) + '">' + TT.logo(p.mint, p.symbol, p.image, 22) + '<span><b>' + TT.esc(p.symbol) + '</b><small>' + TT.usd(p.usd, { cents: false }).replace(/<[^>]+>/g, '') + '</small></span></a></td>' +
            '<td>' + TT.pct(p.weight, 0) + '</td><td><b class="' + (heavy ? 'toll' : '') + '">' + TT.pct(p.riskShare, 0) + '</b></td><td class="hide-sm">' + TT.pct(p.dailyVol, 2) + '</td>' +
            '<td>' + (p.exitCost == null ? '<span class="muted small">' + TT.esc(p.exitNote || 'n/a') + '</span>' : TT.usd(p.exitCostUsd) + ' <span class="small muted">' + TT.pct(p.exitCost, 2) + '</span>') + '</td>' +
            '<td class="hide-md">' + TT.pct(p.equalRiskWeight, 0) + '</td><td class="hide-md">' + (p.daysAt10pct == null ? 'n/a' : p.daysAt10pct < 1 ? 'under 1' : p.daysAt10pct.toFixed(1)) + '</td></tr>';
        }).join('') + '</tbody></table></div>' +
        (d.skipped.length ? '<p class="slip-note">Left out (no pool history on CoinGecko): ' + d.skipped.map(TT.short).join(', ') + '.</p>' : '') +
        (d.leftOut ? '<p class="slip-note">Left out for too little shared price history: the ' + (d.leftOut === 1 ? 'smallest position' : d.leftOut + ' smallest positions') + '.</p>' : '') +
        '<p class="src">Daily pool prices: CoinGecko API. Exit quotes: Jupiter, ' + TT.ago(d.updated) + '.</p>';
      var ms = d.positions.map(function (p) { return p.mint; }), sym = {};
      d.positions.forEach(function (p) { sym[p.mint] = p.symbol; });
      $('[data-rcorr]').innerHTML = ms.length < 2 ? '<p class="muted">Add two or more positions to see how they move together.</p>' : '<div class="table-wrap"><table class="data corr"><thead><tr><th></th>' + ms.map(function (m) { return '<th>' + TT.esc(sym[m]) + '</th>'; }).join('') + '</tr></thead><tbody>' +
        ms.map(function (a) {
          return '<tr><th class="t-left">' + TT.esc(sym[a]) + '</th>' + ms.map(function (b) {
            var v = d.corr[a][b];
            var alpha = v == null ? 0 : Math.min(1, Math.abs(v));
            return '<td style="background:' + (v == null ? 'transparent' : (v >= 0 ? 'rgba(250,104,99,' : 'rgba(82,205,134,') + (alpha * 0.35).toFixed(2) + ')') + '">' + (v == null ? 'n/a' : v.toFixed(2)) + '</td>';
          }).join('') + '</tr>';
        }).join('') + '</tbody></table></div><p class="slip-note">Red: they fall together, which is what makes a portfolio risky. Green: one tends to rise when the other falls.</p>';
    }).catch(function (e) { $('[data-rpos]').innerHTML = TT.errorBox(e.message, run); }).finally(function () { btn.removeAttribute('aria-busy'); });
  }
  $$('[data-rsrc] [data-s]').forEach(function (b) { b.addEventListener('click', function () { source(b.getAttribute('data-s')); }); });
  $('[data-rrun]').addEventListener('click', run);
  // /risk?w=ADDRESS (the wallet page's Daily risk tab): read that wallet and measure it straight away.
  var qw = new URL(location.href).searchParams.get('w');
  if (qw && /^[1-9A-HJ-NP-Za-km-z]{32,44}$/.test(qw)) {
    source('wallet');
    $('[data-rwal] [data-in="addr"]').value = qw;
    S.auto = true;
    readWallet(qw);
  } else source('watch');
})();
