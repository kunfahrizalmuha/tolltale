/* Token check: toll slip, round trips, exit capacity, flags, volatility, sizer, bots, pools, guarded swap. */
(function () {
  'use strict';
  var TT = window.TT, $ = TT.$, $$ = TT.$$;
  var root = $('[data-mint]');
  if (!root) return;
  var MINT = root.getAttribute('data-mint');
  var S = { ov: null, tolls: null, chart: null, size: 1000, side: 'buy', quote: null };

  /* ---------- Overview ---------- */
  function renderOverview(ov) {
    var t = ov.token;
    var f = function (k) { return $('[data-f="' + k + '"]'); };
    f('symbol').textContent = t.symbol;
    f('name').textContent = t.name;
    f('price').innerHTML = TT.price(t.priceUsd);
    f('liq').innerHTML = TT.usd(ov.credibleLiquidityUsd, { compact: true });
    f('vol').innerHTML = TT.usd(t.volume24h, { compact: true });
    f('fdv').innerHTML = TT.usd(t.fdvUsd, { compact: true });
    var top = ov.pools && ov.pools[0];
    if (!S.chart) f('change').innerHTML = top ? TT.chg(top.change24h == null ? null : top.change24h / 100) : 'n/a';
    // Flags
    var icon = { pass: 'pass', watch: 'watch', fail: 'fail', info: 'info' };
    var word = { pass: 'Pass', watch: 'Watch', fail: 'Fail', info: 'Note' };
    $('[data-flags]').innerHTML = ov.flags.map(function (x) {
      return '<li><span class="lv-' + x.level + '">' + svg(icon[x.level]) + '</span><div><span class="lv lv-' + x.level + '">' + word[x.level] + '</span><b>' + TT.esc(x.title) + '</b></div><p>' + TT.esc(x.detail) + '</p></li>';
    }).join('');
    // Pools
    $('[data-pools-body]').innerHTML = (ov.pools || []).slice(0, 12).map(function (p) {
      var age = p.createdAt ? Math.max(0, (Date.now() / 1000 - p.createdAt) / 86400) : null;
      return '<tr><td class="t-left"><a href="https://www.geckoterminal.com/solana/pools/' + encodeURIComponent(p.address) + '\" target="_blank" rel="noopener">' + TT.esc(p.name) + '</a>' +
        (p.warn ? '<br><span class="small lv-watch" title="' + TT.esc(p.warn) + '">Doubtful numbers</span>' : '') + '</td>' +
        '<td class="t-left">' + TT.esc(TT.dexName(p.dex)) + '</td><td>' + TT.usd(p.reserveUsd, { compact: true }) + '</td><td>' + TT.usd(p.volume24h, { compact: true }) + '</td>' +
        '<td class="hide-sm">' + (p.lp && p.lp.feePct != null ? '<b class="up">' + TT.pct(p.lp.feeApr, 1) + '</b><br><span class="small muted">' + p.lp.feePct + '% fee</span>' : '<span class="muted small">fee tier not published</span>') + '</td>' +
        '<td class="hide-md">' + (p.lp && p.lp.coverUp != null ? '+' + TT.pct(p.lp.coverUp, 0) + ' / ' + TT.pct(-p.lp.coverDown, 0) : TT.why('no fee tier')) + '</td>' +
        '<td class="hide-sm">' + (age == null ? TT.why('unknown') : age < 1 ? Math.round(age * 24) + 'h' : Math.round(age) + 'd') + '</td></tr>';
    }).join('') || '<tr><td colspan="7" class="t-left muted">No pools found.</td></tr>';
    applySide();
    renderVerdict();
  }
  var ICONS = {
    pass: '<path d="m5 12.5 4.5 4.5L19 7.5"/>',
    watch: '<path d="M12 4 2.5 20h19z"/><path d="M12 10v4.5M12 17.5v.01"/>',
    fail: '<circle cx="12" cy="12" r="9"/><path d="m9 9 6 6M15 9l-6 6"/>',
    info: '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8v.01"/>'
  };
  function svg(n) { return '<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + ICONS[n] + '</svg>'; }

  /* ---------- Tolls ---------- */
  function row(usd) { return (S.tolls && S.tolls.rows || []).filter(function (r) { return r.usd === usd; })[0]; }
  function renderSlip(quiet) {
    var host = $('[data-slip]');
    var r = row(S.size), sym = S.ov ? TT.esc(S.ov.token.symbol) : 'the token';
    if (!r) return;
    if (!r.ok) {
      host.innerHTML = '<p class="slip-title">Round trip of ' + TT.sizeLabel(S.size) + '</p><p class="err">' + TT.esc(r.error || 'No quote.') + '</p>' +
        (r.noSell ? '<p class="slip-note">A buy is possible but Jupiter found no way to sell it back. Treat that as a trap until proven otherwise.</p>' : '');
      TT.print(host);
      return;
    }
    host.innerHTML =
      '<p class="slip-title">Buy ' + TT.usd(r.usd, { cents: false }) + ' of ' + sym + ', sell it straight back</p>' +
      '<dl class="slip-lines">' +
      '<div><dt>You pay</dt><dd>' + TT.usd(r.usd) + ' USDC</dd></div>' +
      '<div><dt>You receive</dt><dd>' + TT.amount(r.tokens) + ' ' + sym + '</dd></div>' +
      '<div><dt>Selling those back returns</dt><dd>' + TT.usd(r.backUsd) + '</dd></div>' +
      '<div><dt>Your price vs the market price</dt><dd>' + TT.pct(r.buyPremium, 2, true) + '</dd></div>' +
      '<div><dt>Price must rise to break even</dt><dd>+' + TT.pct(r.breakeven, 2) + '</dd></div>' +
      '</dl>' +
      '<div class="slip-total"><span>Toll</span><b>' + TT.usd(r.tollUsd) + '<small>' + TT.pct(r.roundTrip, 2) + '</small></b></div>' +
      '<p class="slip-note">Route: ' + TT.esc(r.buyRoute) + ', then ' + TT.esc(r.sellRoute) + '. Quoted by Jupiter ' + TT.ago(S.tolls.quotedAt) + '.</p>';
    if (!quiet) TT.print(host);
  }
  function renderTolls(d) {
    S.tolls = d;
    if (d.na) { $('[data-slip]').innerHTML = '<p class="muted">' + TT.esc(d.na) + '</p>'; return; }
    renderSlip();
    renderDepth(d);
    renderVerdict();
    $('[data-quoted]').textContent = 'Live Jupiter quotes, ' + TT.ago(d.quotedAt);
    var lagNote = $('[data-cg-lag]');
    if (lagNote) lagNote.textContent = d.cgLag != null && Math.abs(d.cgLag) > 0.005
      ? 'CoinGecko\'s last price sits ' + (Math.abs(d.cgLag) * 100).toFixed(2) + '% ' + (d.cgLag > 0 ? 'above' : 'below') + ' the live quotes, so "buy vs CoinGecko" is offset by about that much at every size. Exit sizes use the live quote midpoint instead.'
      : '';
    $('[data-rt-body]').innerHTML = d.rows.map(function (r) {
      if (!r.ok) return '<tr><td class="t-left">' + TT.sizeLabel(r.usd) + '</td><td colspan="5" class="t-left err">' + TT.esc(r.error) + '</td></tr>';
      return '<tr><td class="t-left"><b>' + TT.usd(r.usd, { cents: false }) + '</b></td><td>' + TT.usd(r.backUsd) + '</td>' +
        '<td class="toll"><b>' + TT.tollPct(r.roundTrip) + '</b></td><td>+' + TT.pct(r.breakeven, 2) + '</td>' +
        '<td class="hide-sm">' + TT.pct(r.buyPremium, 2, true) + '</td><td class="t-left hide-md small muted">' + TT.esc(r.buyRoute) + ' / ' + TT.esc(r.sellRoute) + '</td></tr>';
    }).join('');
    // Exit capacity
    var e = d.exit, cells = $$('[data-exit] b');
    if (d.cannotSell) {
      $('[data-exit]').innerHTML = '<p class="err">Jupiter found no way to sell this token at any size. Do not buy what you cannot sell.</p>';
    } else if (e) {
      ['p1', 'p3', 'p10'].forEach(function (k, i) {
        var x = e[k];
        cells[i].innerHTML = !x ? 'n/a' : (x.bound === 'above' ? '<small>more than</small>' : x.bound === 'below' ? '<small>under</small>' : '') + TT.usd(x.usd, { compact: x.usd >= 10000, cents: false });
      });
      TT.curveChart($('[data-exit-chart]'), d.exitPoints, [0.01, 0.03, 0.1], { label: 'Sell loss by size' });
    }
    updateSlipHint();
    sizer();
  }

  /* ---------- Volatility ---------- */
  function renderChart(c) {
    S.chart = c;
    var el = $('[data-price-chart]');
    if (!c.found || !c.enough) {
      el.innerHTML = '<p class="muted small">Not enough trading history in the main pool to measure volatility yet.</p>';
      sizer();
      return;
    }
    $('[data-vol-pool]').textContent = 'Main pool: ' + c.pool + ', 30 days of hourly candles';
    var pts = c.series.map(function (k) { return [k[0], k[4]]; });
    TT.lineChart(el, pts, { label: '30 day price', fmtY: function (v) { return TT.pricePlain(v); } });
    $('[data-f="change"]').innerHTML = TT.chg(c.change24h);
    var st = [
      ['7 day change', TT.chg(c.change7d)], ['30 day change', TT.chg(c.change30d)],
      ['Daily volatility', TT.pct(c.dailyVol7d, 1)], ['ATR 1h / 4h / 1d', TT.pct(c.atr['1h'], 1) + ' / ' + TT.pct(c.atr['4h'], 1) + ' / ' + TT.pct(c.atr['1d'], 1)],
      ['Max drawdown, 30d', TT.pct(-c.maxDrawdown30d, 1)], ['Worst hour', TT.pct(c.worst1h, 1)], ['Worst 24 hours', TT.pct(c.worst24h, 1)],
      ['7 day range', TT.price(c.low7d) + ' to ' + TT.price(c.high7d)]
    ];
    $('[data-vol-stats]').innerHTML = st.map(function (x) { return '<div><dt>' + x[0] + '</dt><dd>' + x[1] + '</dd></div>'; }).join('');
    renderHours(c);
    renderVerdict();
    sizer();
  }

  /* ---------- Position sizer ---------- */
  function tollAt(usd) { return TT.rtAt(S.tolls, usd); }
  function inVal(k) { var i = $('[data-sizer] [data-in="' + k + '"]'); return i ? parseFloat(i.value) : NaN; }
  function sizer() {
    var out = $('[data-sizer-out]');
    var basis = $('[data-sizer] [data-in="basis"]').value;
    $('[data-mult-row]').hidden = basis === 'manual';
    $('[data-manual-row]').hidden = basis !== 'manual';
    if (!S.tolls || !S.tolls.rows) return;
    var acct = inVal('account'), risk = inVal('risk') / 100;
    var stop = basis === 'manual' ? inVal('manual') / 100 : (S.chart && S.chart.atr ? S.chart.atr[basis] * inVal('mult') : null);
    if (!(acct > 0) || !(risk > 0)) { out.innerHTML = '<p class="err small">Enter an account size and a risk above zero.</p>'; return; }
    if (stop == null || !isFinite(stop)) { out.innerHTML = '<p class="muted small">No ATR for this token yet. Choose "My own stop %".</p>'; return; }
    if (stop >= 0.95) { out.innerHTML = '<p class="err small">A stop that far away is not a stop. Lower the multiple.</p>'; return; }
    var budget = acct * risk;
    var lo = 1, hi = 1e8;
    for (var i = 0; i < 60; i++) {
      var mid = Math.sqrt(lo * hi);
      var t = tollAt(mid);
      // Beyond any quote the exit is unknown, so the sizer never goes there.
      if (t == null || mid * (stop + t) > budget) hi = mid; else lo = mid;
    }
    var size = lo, bind = 'risk';
    var cap = S.tolls.exit && S.tolls.exit.p3;
    if (cap && cap.bound !== 'above' && size > cap.usd) { size = cap.usd; bind = 'exit'; }
    if (size > acct) { size = acct; bind = 'account'; }
    var toll = tollAt(size);
    if (toll == null) { out.innerHTML = '<p class="muted small">Jupiter has no quote for this token at any size yet.</p>'; return; }
    var why = {
      risk: 'Your risk budget sets the size.',
      exit: 'Capped at the 3% exit size: past it, selling in a hurry costs more than 3%.',
      account: 'Capped at your account size.'
    }[bind];
    out.innerHTML = '<dl class="slip-lines">' +
      '<div><dt>Risk budget</dt><dd>' + TT.usd(budget) + '</dd></div>' +
      '<div><dt>Stop distance</dt><dd>' + TT.pct(stop, 1) + '</dd></div>' +
      '<div><dt>Round-trip toll at this size</dt><dd class="toll">' + TT.pctSmart(toll) + '</dd></div>' +
      '<div><dt>Loss if stopped, toll included</dt><dd>' + TT.usd(size * (stop + toll)) + '</dd></div>' +
      '</dl><div class="slip-total plain"><span>Position size</span><b>' + TT.usd(size, { cents: false }) + '</b></div><p class="slip-note">' + why + '</p>';
  }

  /* ---------- Bots ---------- */
  function renderBots(b) {
    var host = $('[data-bots]');
    if (!b.found || !b.trades) { host.innerHTML = '<p class="muted">No recent trades in the main pool.</p>'; return; }
    var html = '<dl class="stats">' +
      '<div><dt>Trades read</dt><dd>' + b.trades + ' in ' + b.minutes + ' min</dd></div>' +
      '<div><dt>Likely sandwiches</dt><dd' + (b.sandwiches ? ' class="toll"' : '') + '>' + b.sandwiches + '</dd></div>' +
      '<div><dt>Taken by bots</dt><dd' + (b.extractedUsd > 0 ? ' class="toll"' : '') + '>' + TT.usd(b.extractedUsd) + '</dd></div>' +
      '<div><dt>Busy wallets (10+ trades)</dt><dd>' + b.busyWallets + ', ' + TT.pct(b.busyShare, 0) + ' of trades</dd></div>' +
      '<div><dt>Median trade</dt><dd>' + TT.usd(b.medianTradeUsd) + '</dd></div>' +
      '<div><dt>Distinct wallets</dt><dd>' + b.wallets + '</dd></div></dl>';
    if (b.list && b.list.length) {
      html += '<div class="table-wrap" style="margin-top:14px"><table class="data"><thead><tr><th class="t-left">Victim trade</th><th>Size</th><th>Bot took</th><th class="t-left hide-sm">Bot</th></tr></thead><tbody>' +
        b.list.map(function (s) {
          return '<tr><td class="t-left"><a href="https://solscan.io/tx/' + encodeURIComponent(s.victimTx) + '\" target="_blank" rel="noopener">' + TT.when(s.time) + '</a></td><td>' + TT.usd(s.victimUsd) + '</td><td class="toll">' + TT.usd(s.profitUsd, { fine: true }) + '</td><td class="t-left hide-sm mono small">' + TT.short(s.attacker) + '</td></tr>';
        }).join('') + '</tbody></table></div>';
    } else {
      html += '<p class="slip-note">No sandwich in this window. Busy wallets are usually arbitrage and market-making bots, not attackers.</p>';
    }
    html += '<p class="src">Pool: ' + TT.esc(b.pool) + '. Trades from GeckoTerminal via the CoinGecko API.</p>';
    host.innerHTML = html;
  }

  /* ---------- Trade ---------- */
  function updateSlipHint() {
    var h = $('[data-slip-hint]');
    if (!h || !S.tolls || !S.tolls.rows) return;
    var amt = parseFloat($('[data-trade] [data-in="amount"]').value);
    var usd = amt > 0 && S.quote ? S.quote.in.usd : 1000;
    var t = tollAt(usd || 1000);
    if (t == null) return;
    var a = S.slipAdv, sug, why;
    if (a && a.found && a.move30s != null) {
      // The live advisor: a 99% move over the 30 seconds a swap can wait, plus half the round trip at this size.
      sug = Math.max(0.1, Math.min(5, (a.move30s + t / 2) * 100));
      why = 'in the last 3 hours the price moved about ' + (a.sigma1m * 100).toFixed(2) + '% a minute, so 30 seconds can move ' + (a.move30s * 100).toFixed(2) + '%, plus half the toll ' + (t * 50).toFixed(2) + '%';
    } else {
      sug = Math.max(0.3, Math.min(5, t * 100 / 2 + 0.3));
      why = 'from the measured round trip';
    }
    sug = Math.ceil(sug * 10) / 10;
    h.className = 'slip-advice';
    h.innerHTML = '<span>Suggested ' + sug.toFixed(1) + '%: ' + TT.esc(why) + '.</span><button type="button" data-use-slip>Use ' + sug.toFixed(1) + '%</button><span>Bots can take up to this limit from you, so keep it small.</span>';
    h.querySelector('[data-use-slip]').addEventListener('click', function () {
      var inp = $('[data-trade] [data-in="slip"]');
      inp.value = sug.toFixed(1);
      inp.dispatchEvent(new Event('input', { bubbles: true }));
      TT.toast('Slippage limit set to ' + sug.toFixed(1) + '%');
    });
  }

  /* ---------- DEX against CEX depth ---------- */
  function renderCex(d) {
    var host = $('[data-cex]');
    if (!d || !d.found) { host.innerHTML = '<p class="muted">No depth data for this token.</p>'; return; }
    var j = d.jupiter, rows = [];
    if (j) rows.push({ name: 'Solana via Jupiter', pair: 'all pools', up: j.buy2 && j.buy2.usd, upMore: j.buy2 && j.buy2.bound === 'above', down: j.sell2 && j.sell2.usd, downMore: j.sell2 && j.sell2.bound === 'above', dex: true });
    (d.venues || []).forEach(function (v) { rows.push({ name: v.market, pair: v.pair, up: v.up2, down: v.down2, spread: v.spread }); });
    if (!d.listed || !d.venues || !d.venues.length) {
      host.innerHTML = (j ? depthRows(rows) : '') + '<p class="slip-note">' + (d.listed ? 'No centralized venue with a trusted, fresh order book lists this token.' : 'CoinGecko does not track this token on centralized exchanges. Solana pools are the only market.') + '</p>';
      return;
    }
    var cexDown = d.venues.reduce(function (s, v) { return s + v.down2; }, 0);
    var dexDown = j && j.sell2 ? j.sell2.usd : null;
    var verdict = dexDown == null ? '' : dexDown >= d.venues[0].down2
      ? 'Solana sells more within 2% than the deepest exchange (' + TT.esc(d.venues[0].market) + '). On chain is the better exit at size.'
      : 'The deepest exchange (' + TT.esc(d.venues[0].market) + ') absorbs ' + (d.venues[0].down2 / dexDown).toFixed(1) + 'x more selling within 2% than Solana. Large exits are cheaper off chain; the top ' + d.venues.length + ' venues together hold ' + TT.usd(cexDown, { compact: true }) + '.';
    var gap = d.priceGap != null ? '<p class="slip-note">Price: Solana midpoint ' + TT.price(d.dexMid) + ' against ' + TT.price(d.cexPrice) + ' on these exchanges, a gap of <b>' + TT.pct(d.priceGap, 2, true) + '</b>' + (Math.abs(d.priceGap) > 0.005 ? ': wider than a typical arbitrage band, so one side is lagging.' : '.') + '</p>' : '';
    var disp = d.pools ? '<p class="slip-note">Across ' + d.pools.count + ' Solana pools with $10,000 or more, the last prices differ by ' + TT.pct(d.pools.spread, 2) + ': cheapest in ' + TT.esc(d.pools.cheapest.name) + ', dearest in ' + TT.esc(d.pools.dearest.name) + '. Jupiter routes through the cheaper ones.</p>' : '';
    host.innerHTML = depthRows(rows) + gap + disp + (verdict ? '<p class="slip-note">' + verdict + '</p>' : '') + '<p class="src">Exchange depth: CoinGecko tickers (' + TT.esc(d.coinId) + ')' + (d.asOf ? ', order books read ' + TT.ago(d.asOf) : '') + '. Solana depth: Jupiter quotes' + (d.jupiterAt ? ' ' + TT.ago(d.jupiterAt) : '') + '. Order books move by the minute.</p>';
  }
  function depthRows(rows) {
    var max = rows.reduce(function (m, r) { return Math.max(m, r.up || 0, r.down || 0); }, 1);
    function line(r, k, more) {
      var v = r[k];
      return '<div class="depthx-row' + (r.dex ? ' dex' : '') + '"><b title="' + TT.esc(r.pair) + '">' + TT.esc(r.name) + '</b><div class="bar"><i style="width:' + (v ? Math.max(1, v / max * 100).toFixed(1) : 0) + '%"></i></div><span>' + (v ? (r[more] ? 'over ' : '') + TT.usd(v, { compact: true }) : 'n/a') + '</span></div>';
    }
    return '<div class="tok-grid"><div><h3 class="h3-ic">Sell within 2%</h3><div class="depthx">' + rows.map(function (r) { return line(r, 'down', 'downMore'); }).join('') + '</div></div>' +
      '<div><h3 class="h3-ic">Buy within 2%</h3><div class="depthx">' + rows.map(function (r) { return line(r, 'up', 'upMore'); }).join('') + '</div></div></div>';
  }
  function tradeForm() {
    var form = $('[data-trade]');
    $$('[data-side]', form).forEach(function (b) {
      b.addEventListener('click', function () {
        S.side = b.getAttribute('data-side');
        $$('[data-side]', form).forEach(function (x) { x.setAttribute('aria-checked', x === b ? 'true' : 'false'); });
        applySide();
        // A quote for the other side would be misleading now.
        S.quote = null;
        $('[data-trade-out]').innerHTML = '<p class="muted">' + (S.side === 'buy'
          ? 'Enter what you pay to see what you receive, the minimum after slippage and the toll before anything is signed.'
          : 'Enter how much you sell to see what you receive, the minimum after slippage and the toll before anything is signed.') + '</p>';
      });
    });
    form.addEventListener('submit', function (e) { e.preventDefault(); getQuote(); });
  }
  /*
   * Buy: the amount is in the token you pay with, so the picker sits next to it ("Pay with 1 [SOL]").
   * Sell: the amount is in this token, shown as a fixed unit, and the picker moves to its own
   * "You receive" row, so "1 [USDC]" can never be read as selling USDC.
   */
  function applySide() {
    var form = $('[data-trade]'), sel = $('[data-in="pay"]', form), unit = $('[data-unit]', form);
    var row = $('.amount-row', form), recvRow = $('[data-receive-row]', form), slot = $('[data-receive-slot]', form);
    var sym = S.ov ? S.ov.token.symbol : 'tokens', sell = S.side === 'sell';
    $('[data-amount-label]').textContent = sell ? 'Amount of ' + sym + ' to sell' : 'Pay with';
    $('[data-in="amount"]', form).placeholder = sell ? '0.00 ' + sym : '0.00';
    unit.textContent = sym;
    unit.hidden = !sell;
    if (sell) { slot.appendChild(sel); sel.setAttribute('aria-label', 'Token you receive'); }
    else { row.appendChild(sel); sel.setAttribute('aria-label', 'Token you pay with'); }
    recvRow.hidden = !sell;
  }
  function getQuote() {
    var form = $('[data-trade]'), out = $('[data-trade-out]'), btn = $('[data-quote-btn]');
    var amount = parseFloat($('[data-in="amount"]', form).value);
    var slip = parseFloat($('[data-in="slip"]', form).value);
    if (!(amount > 0)) { out.innerHTML = '<p class="err">Enter an amount above zero.</p>'; $('[data-in="amount"]', form).focus(); return; }
    if (!(slip >= 0.1 && slip <= 10)) { out.innerHTML = '<p class="err">Set a slippage limit between 0.1% and 10%.</p>'; return; }
    btn.setAttribute('aria-busy', 'true');
    btn.textContent = 'Getting a live quote...';
    out.innerHTML = '<p class="loading-note">Asking Jupiter for a route and a quote to sell it straight back.</p><div class="skel-lines"><i></i><i></i><i></i><i></i></div>';
    var q = '/api/swap/quote?side=' + S.side + '&mint=' + MINT + '&pay=' + $('[data-in="pay"]', form).value + '&amount=' + amount + '&slippageBps=' + Math.round(slip * 100);
    TT.api(q).then(function (d) {
      S.quote = d;
      renderQuote(d);
    }).catch(function (e) {
      out.innerHTML = '<p class="err">' + TT.esc(e.message) + '</p>';
    }).finally(function () {
      btn.removeAttribute('aria-busy');
      btn.textContent = 'Get a live quote';
    });
  }
  function symOf(m) { return m === TT.MINT_SOL ? 'SOL' : m === TT.MINT_USDC ? 'USDC' : (S.ov ? S.ov.token.symbol : 'token'); }
  function renderQuote(d) {
    var out = $('[data-trade-out]');
    var inS = TT.esc(symOf(d.in.mint)), outS = TT.esc(symOf(d.out.mint));
    var warn = '';
    // How far CoinGecko's cached price sits from the live quotes, beyond this swap's own toll.
    var lag = d.vsCoinGecko != null && d.tollPct != null ? d.vsCoinGecko - d.tollPct : null;
    var lagNote = lag != null && Math.abs(lag) > 0.003
      ? '<p class="slip-note">Against CoinGecko\'s last prices this trade looks ' + TT.pct(Math.abs(d.vsCoinGecko), 2) + (d.vsCoinGecko > 0 ? ' worse' : ' better') +
        '. Almost all of that is the cached price lagging a moving market, not a cost: the toll above is measured against the live midpoint of two quotes taken in the same second.</p>'
      : '';
    if (d.cannotSellBack) warn = '<p class="err">Jupiter cannot quote selling this back right now. Do not buy what you cannot sell.</p>';
    else if (d.impact > 0.05) warn = '<p class="err">This size moves the price ' + TT.pct(d.impact, 2) + '. Consider a smaller order.</p>';
    out.innerHTML = '<p class="slip-title">' + (d.side === 'buy' ? 'Buy ' + outS : 'Sell ' + inS) + ': review before you sign</p>' +
      '<dl class="slip-lines">' +
      '<div><dt>' + (d.side === 'sell' ? 'You sell' : 'You pay') + '</dt><dd>' + TT.amount(d.in.amount) + ' ' + inS + ' <span class="muted">' + TT.usd(d.in.usd) + '</span></dd></div>' +
      '<div><dt>You receive, expected</dt><dd>' + TT.amount(d.out.amount) + ' ' + outS + ' <span class="muted">' + TT.usd(d.out.usd) + '</span></dd></div>' +
      '<div><dt>Minimum after ' + (d.slippageBps / 100) + '% slippage</dt><dd>' + TT.amount(d.out.min) + ' ' + outS + '</dd></div>' +
      '<div><dt>Price impact</dt><dd>' + TT.pct(d.impact, 3) + '</dd></div>' +
      '<div><dt>Selling straight back would cost</dt><dd class="toll">' + (d.roundTrip == null ? TT.why('no quote back', 'Jupiter gave no quote for selling it straight back') : d.roundTrip < 0 ? 'nothing (a ' + TT.pctSmart(-d.roundTrip) + ' gain)' : TT.pctSmart(d.roundTrip)) + '</dd></div>' +
      '<div><dt>Worst case, if the price runs to your limit</dt><dd>' + TT.usd(d.worstCaseUsd) + '</dd></div>' +
      '<div><dt>Route</dt><dd class="small">' + TT.esc(d.route) + '</dd></div>' +
      '<div data-prio><dt>Priority fee right now</dt><dd class="muted small">checking</dd></div>' +
      '</dl>' +
      '<div class="slip-total"><span>Toll on this swap</span><b>' + (d.tollUsd == null ? TT.why('not measured') : TT.usd(d.tollUsd, { fine: Math.abs(d.tollUsd) < 1 })) + '<small>' + (d.tollPct == null ? '' : TT.pctSmart(d.tollPct)) + '</small></b></div>' +
      lagNote + warn +
      '<p style="margin-top:14px">' + (TT.demo && TT.demo.isOn()
        ? '<button class="btn btn-toll btn-block" type="button" data-demo-swap>Swap in demo mode</button><span class="demo-note">Test balances: ' + TT.amount(TT.demo.balance(d.in.mint)) + ' ' + TT.esc(inS) + ' available. Nothing is sent to Solana. <a href="' + TT.url('/profile#demo') + '">Demo account</a></span>'
        : TT.wallet.address
        ? '<button class="btn btn-toll btn-block" type="button" data-sign>Sign with ' + TT.esc(TT.wallet.w.name) + '</button>'
        : '<button class="btn btn-toll btn-block" type="button" data-connect>Connect or create a wallet to trade</button><span class="demo-note">No wallet yet? <a href="' + TT.url('/profile#demo') + '">Practice in demo mode</a> with test SOL and USDC.</span>') + '</p>' +
      '<div class="qage-row" data-qage><p class="slip-note" data-qage-t></p><button class="btn btn-line btn-sm" type="button" data-requote hidden>Refresh quote</button></div>';
    TT.print(out);
    quoteAge();
    clearInterval(S.ageTimer);
    S.ageTimer = setInterval(quoteAge, 1000);
    $('[data-requote]', out).addEventListener('click', getQuote);
    TT.api('/api/network/fees').then(function (f) {
      var el = $('[data-prio] dd', out);
      if (el) el.innerHTML = '<span title="Median and 90th percentile over the last ' + f.slots + ' slots for the busiest swap accounts">' + TT.usd(f.swapUsd.median, { fine: true }) + ' typical, ' + TT.usd(f.swapUsd.p90, { fine: true }) + ' busy</span>';
    }).catch(function () { var el = $('[data-prio] dd', out); if (el) el.textContent = 'not available right now'; });
    var s = $('[data-sign]', out), c = $('[data-connect]', out), ds = $('[data-demo-swap]', out);
    if (ds) ds.addEventListener('click', demoSwap);
    if (s) s.addEventListener('click', sign);
    if (c) c.addEventListener('click', function () { TT.openSheet(); });
    updateSlipHint();
    protectNote();
  }
  /* How old the quote is, counted every second. Past 30 seconds prices may have moved: say so and offer a fresh one. */
  function quoteAge() {
    var row = $('[data-qage]'), d = S.quote;
    if (!row || !d) { clearInterval(S.ageTimer); return; }
    var s = Math.max(0, Math.round(Date.now() / 1000 - d.quotedAt)), stale = s > 30;
    var age = s < 60 ? TT.count(s, 'second') : TT.count(Math.floor(s / 60), 'minute');
    row.classList.toggle('stale', stale);
    $('[data-qage-t]', row).innerHTML = (stale ? '<b>Quote from ' + age + ' ago.</b> Prices may have moved: refresh it before you trade.' : 'Quote from ' + age + ' ago. Prices move, so it is good for about 30 seconds.') +
      ' Network and priority fees are paid in SOL on top.';
    $('[data-requote]', row).hidden = !stale;
  }
  /* The Jito tip in dollars, next to the private sending switch. */
  function protectNote() {
    var box = $('[data-trade] [data-in="protect"]'), note = $('[data-protect-note]');
    if (!box || !note) return;
    if (!box.checked) { note.textContent = 'keeps the swap away from the public route bots watch; it goes through whole or not at all'; return; }
    TT.api('/api/jito/tip', { quiet: true }).then(function (t) {
      var solUsd = S.solUsd || null;
      note.textContent = 'tip ' + (t.lamports / 1e9).toFixed(6) + ' SOL' + (solUsd ? ' (' + TT.usd(t.lamports / 1e9 * solUsd, { fine: true }).replace(/<[^>]+>/g, '') + ')' : '') + ' to Jito instead of a priority fee; a swap that would fail does not land and costs nothing';
    }).catch(function () { note.textContent = 'Jito tip unavailable right now'; });
  }
  function sign() {
    var d = S.quote, out = $('[data-trade-out]'), b = $('[data-sign]', out);
    if (!d || !TT.wallet.address) return;
    if (Date.now() / 1000 - d.quotedAt > 45) { TT.toast('That quote is stale. Getting a new one.'); getQuote(); return; }
    var protect = !!($('[data-trade] [data-in="protect"]') || {}).checked, tip = null;
    b.setAttribute('aria-busy', 'true');
    b.textContent = 'Building the transaction...';
    TT.api('/api/swap/build', { body: { quote: d.quote, user: TT.wallet.address, protect: protect } }).then(function (r) {
      tip = r.jitoTipLamports;
      b.textContent = 'Simulating on Solana...';
      var skip = S.skipSim;
      S.skipSim = false;
      return (skip ? Promise.resolve() : simulateFirst(r.transaction, out, sign)).then(function () {
        b.textContent = 'Approve it in your wallet...';
        return protect ? TT.signAndSendPrivately(r.transaction) : TT.signAndSend(r.transaction);
      });
    }).then(function (sig) {
      var entry = {
        sig: sig, ts: Math.floor(Date.now() / 1000), side: d.side, mint: MINT, symbol: S.ov ? S.ov.token.symbol : '',
        inMint: d.in.mint, inAmount: d.in.amount, inUsd: d.in.usd, outMint: d.out.mint, outExpected: d.out.amount,
        outPriceUsd: d.out.priceUsd, outFair: d.out.fair, wallet: TT.wallet.address, state: 'pending', protected: protect, jitoTip: tip
      };
      TT.journal.add(entry);
      out.insertAdjacentHTML('beforeend', '<p class="loading-note" data-confirm>Sent' + (protect ? ' privately through Jito' : '') + '. Waiting for Solana to confirm <a href="https://solscan.io/tx/' + encodeURIComponent(sig) + '\" target="_blank" rel="noopener">' + TT.esc(TT.short(sig)) + '</a>.</p>');
      b.remove();
      poll(sig, entry, 0);
    }).catch(function (e) {
      b.removeAttribute('aria-busy');
      b.textContent = 'Sign with ' + TT.wallet.w.name;
      if (e && e.sim) return; // the simulation box already explains why
      var msg = e && e.message ? e.message : 'The wallet did not sign.', old = $('[data-sign-err]', out);
      if (old) old.remove();
      b.insertAdjacentHTML('afterend', '<p class="err small" data-sign-err>' + TT.esc(msg) + '</p>');
      TT.toast(msg, true);
    });
  }
  /* Demo mode: the live quote fills against test balances; nothing is signed or sent. */
  function demoSwap() {
    var d = S.quote, out = $('[data-trade-out]');
    if (!d) return;
    if (Date.now() / 1000 - d.quotedAt > 45) { TT.toast('That quote is stale. Getting a new one.'); getQuote(); return; }
    var sym = S.ov ? S.ov.token.symbol : '';
    try {
      TT.demo.swap({ side: d.side, inMint: d.in.mint, inAmount: d.in.amount, outMint: d.out.mint, outAmount: d.out.amount, tollPct: d.tollPct, tollUsd: d.tollUsd },
        { mint: MINT, symbol: sym, image: S.ov ? S.ov.token.image : null });
    } catch (e) {
      TT.toast(e.message, true);
      return;
    }
    TT.journal.add({ sig: 'demo-' + Date.now(), demo: true, ts: Math.floor(Date.now() / 1000), side: d.side, mint: MINT, symbol: sym,
      inMint: d.in.mint, inAmount: d.in.amount, inUsd: d.in.usd, outMint: d.out.mint, outExpected: d.out.amount, outReceived: d.out.amount,
      outPriceUsd: d.out.priceUsd, outFair: d.out.fair, vsQuote: 0, toll: d.out.fair ? 1 - d.out.amount / d.out.fair : null, state: 'confirmed' });
    var b = $('[data-demo-swap]', out);
    if (b) b.remove();
    out.insertAdjacentHTML('beforeend', '<div class="slip slip-sm sim ok" style="margin-top:14px"><p class="slip-title">Filled in demo mode</p><dl class="slip-lines">' +
      '<div><dt>You paid</dt><dd>' + TT.amount(d.in.amount) + ' ' + TT.esc(symOf(d.in.mint)) + '</dd></div>' +
      '<div><dt>You received</dt><dd>' + TT.amount(d.out.amount) + ' ' + TT.esc(symOf(d.out.mint)) + '</dd></div>' +
      '<div><dt>Toll on this swap</dt><dd class="toll">' + (d.tollPct == null ? 'n/a' : TT.pctSmart(d.tollPct)) + '</dd></div></dl>' +
      '<p class="slip-note">Test money at the live Jupiter price; nothing was sent to Solana. <a href="' + TT.url('/profile#demo') + '">See your demo balances</a>.</p></div>');
  }
  document.addEventListener('tt:demo', function () { if (S.quote) renderQuote(S.quote); });

  /**
   * Runs the unsigned transaction on current mainnet state before the wallet sees it. A failure stops the flow
   * with the reason in plain words; "Sign anyway" is offered because a simulation can be wrong at the margin.
   */
  function simulateFirst(tx, out, retry) {
    var old = $('[data-sim]', out);
    if (old) old.remove();
    return TT.api('/api/swap/simulate', { body: { transaction: tx }, timeout: 30000 }).then(function (s) {
      if (s.ok) {
        out.insertAdjacentHTML('beforeend', '<p class="sim ok" data-sim>' + 'Simulated on Solana mainnet just now: it lands' + (s.jupiter ? ', Jupiter fills it' : '') + (s.units ? ', ' + TT.num(s.units) + ' compute units' : '') + '.</p>');
        return;
      }
      out.insertAdjacentHTML('beforeend', '<div class="sim fail" data-sim><p><b>This would fail on chain:</b> ' + TT.esc(s.explain || s.error) + '</p><p class="small muted">Nothing was signed or sent.</p><button class="btn btn-line btn-sm" type="button" data-sim-anyway>Sign anyway</button></div>');
      $('[data-sim-anyway]', out).addEventListener('click', function () { $('[data-sim]', out).remove(); S.skipSim = true; if (retry) retry(); });
      var err = new Error('The simulation failed.');
      err.sim = true;
      throw err;
    }, function () {
      // The simulation itself could not run (node busy): say so and let the wallet show its own preview.
      out.insertAdjacentHTML('beforeend', '<p class="sim" data-sim>Could not simulate right now; your wallet will show its own preview.</p>');
    });
  }

  /* ---------- Take-profit ladder (Jupiter limit orders) ---------- */
  var LD = null;
  function ladder(e) {
    if (e) e.preventDefault();
    var f = $('[data-ladder]'), out = $('[data-ladder-out]');
    var g = function (k) { return parseFloat($('[data-in="' + k + '"]', f).value); };
    var tokens = g('tokens'), n = g('n'), from = g('from') / 100, to = g('to') / 100;
    if (!(tokens > 0)) { out.innerHTML = '<p class="err small">Enter how many tokens to sell.</p>'; return; }
    if (!(to >= from)) { out.innerHTML = '<p class="err small">The last rung must be at or above the first.</p>'; return; }
    out.innerHTML = '<p class="loading-note">Pricing the rungs against the live midpoint and the exit curve.</p>';
    TT.api('/api/token/' + MINT + '/ladder?tokens=' + tokens + '&n=' + n + '&from=' + from + '&to=' + to).then(function (d) {
      LD = d;
      var sym = S.ov ? S.ov.token.symbol : '';
      var total = d.rungs.reduce(function (s, r) { return s + r.usd; }, 0);
      out.innerHTML = '<div class="table-wrap"><table class="data"><thead><tr><th class="t-left">Rung</th><th>Sell when price reaches</th><th>Tokens</th><th>Receives</th><th class="hide-sm">Fits the exit</th><th></th></tr></thead><tbody>' +
        d.rungs.map(function (r, i) {
          var fit = r.tooSmall ? '<span class="chip chip-fail">under $5</span>' : r.fitsExit === false ? '<span class="chip chip-watch">too large to fill near the price</span>' : '<span class="chip chip-ok">yes, ' + TT.pct(r.sellLossNow || 0, 2) + ' loss now</span>';
          return '<tr><td class="t-left">' + r.rung + ' <span class="muted small">+' + TT.pct(r.above, 0).replace(/<[^>]+>/g, '') + '</span></td><td>' + TT.price(r.price) + '</td><td>' + TT.amount(r.tokens) + '</td><td><b>' + TT.usd(r.usd) + '</b></td><td class="hide-sm">' + fit + '</td>' +
            '<td>' + (r.tooSmall ? '' : '<button class="btn btn-line btn-sm" type="button" data-place="' + i + '">Place</button>') + '</td></tr>';
        }).join('') + '</tbody></table></div>' +
        '<p class="slip-note">All rungs together: ' + TT.amount(tokens) + ' ' + TT.esc(sym) + ' for ' + TT.usd(total) + ' in USDC if every one fills. Mid now ' + TT.price(d.mid) + (d.exit1 ? '; the largest sale under 1% loss is ' + (d.exit1.bound === 'above' ? 'more than ' : '') + TT.usd(d.exit1.usd, { compact: true }) : '') + '.</p>';
      $$('[data-place]', out).forEach(function (b) { b.addEventListener('click', function () { placeRung(b, d.rungs[+b.getAttribute('data-place')]); }); });
    }).catch(function (err) { out.innerHTML = '<p class="err small">' + TT.esc(err.message) + '</p>'; });
  }
  function placeRung(b, r) {
    if (!TT.wallet.address) { TT.openSheet(); return; }
    var out = $('[data-ladder-out]');
    b.setAttribute('aria-busy', 'true');
    b.disabled = true;
    TT.api('/api/orders/limit', { body: { mint: MINT, tokens: r.tokens, price: r.price, user: TT.wallet.address } }).then(function (o) {
      var skip = S.skipSim;
      S.skipSim = false;
      return (skip ? Promise.resolve() : simulateFirst(o.transaction, out, function () { placeRung(b, r); })).then(function () { return TT.signAndSend(o.transaction); });
    }).then(function (sig) {
      b.outerHTML = '<a class="small" href="https://solscan.io/tx/' + encodeURIComponent(sig) + '\" target="_blank" rel="noopener">placed</a>';
      TT.toast('Limit order sent. It fills when the price reaches ' + TT.pricePlain(r.price) + '.');
      setTimeout(openOrders, 4000);
    }).catch(function (err) {
      b.removeAttribute('aria-busy');
      b.disabled = false;
      if (err && err.sim) return;
      TT.toast(err && err.message ? err.message : 'Not placed.', true);
    });
  }
  function openOrders() {
    var host = $('[data-orders]');
    if (!host || !TT.wallet.address) return;
    TT.api('/api/orders/open/' + TT.wallet.address).then(function (d) {
      var mine = d.orders.filter(function (o) { return o.inputMint === MINT || o.outputMint === MINT; });
      host.innerHTML = mine.length ? '<h3 class="h3-ic">Your open limit orders for this token</h3><div class="table-wrap"><table class="data"><tbody>' + mine.map(function (o) {
        return '<tr><td class="t-left mono small">' + TT.short(o.order || '') + '</td><td>' + (o.making != null ? TT.amount(o.making) : 'n/a') + ' for ' + (o.taking != null ? TT.amount(o.taking) : 'n/a') + '</td><td class="hide-sm small muted">' + (o.created ? TT.ago(o.created) : '') + '</td>' +
          '<td><button class="btn btn-line btn-sm" type="button" data-cancel="' + TT.esc(o.order || '') + '">Cancel</button></td></tr>';
      }).join('') + '</tbody></table></div>' : '';
      $$('[data-cancel]', host).forEach(function (b) {
        b.addEventListener('click', function () {
          b.setAttribute('aria-busy', 'true');
          TT.api('/api/orders/cancel', { body: { order: b.getAttribute('data-cancel'), user: TT.wallet.address } }).then(function (c) { return TT.signAndSend(c.transaction); })
            .then(function () { TT.toast('Cancel sent. The tokens return to your wallet.'); setTimeout(openOrders, 4000); })
            .catch(function (err) { b.removeAttribute('aria-busy'); TT.toast(err.message || 'Not cancelled.', true); });
        });
      });
    }).catch(function () { /* the list is optional */ });
  }

  /* ---------- Impact recovery ---------- */
  function renderRecovery(d) {
    var host = $('[data-rec]');
    if (!d.found) { host.innerHTML = '<p class="muted">' + TT.esc(d.why || 'No large trades to measure.') + '</p>'; return; }
    host.innerHTML = (d.medianHalfMinutes != null ? '<div class="intel-top"><div><b class="big">' + (d.medianHalfMinutes < 1 ? 'under 1' : Math.round(d.medianHalfMinutes)) + ' min</b><span class="muted small"> median to recover half</span></div>' +
      '<div class="intel-kv"><span>Space tranches at least</span><b>' + d.spacingMinutes + ' min</b></div><div class="intel-kv"><span>Trades measured</span><b>' + d.measured + '</b></div></div>' : '<p class="muted small">The largest trades moved the price less than 0.1%: the pool absorbs them without a visible dent.</p>') +
      '<div class="table-wrap"><table class="data"><thead><tr><th class="t-left">Trade</th><th>Size</th><th>Price move</th><th>Back halfway</th></tr></thead><tbody>' + d.trades.map(function (t) {
        return '<tr><td class="t-left"><span class="chip ' + (t.kind === 'buy' ? 'chip-ok' : 'chip-fail') + '">' + TT.esc(t.kind) + '</span> <span class="small muted">' + TT.ago(t.ts) + ' on ' + TT.esc(TT.dexName(t.dex)) + '</span></td><td>' + TT.usd(t.usd, { cents: false }) + '</td>' +
          '<td class="' + TT.signCls(t.move) + '">' + (t.move == null ? 'n/a' : TT.pct(t.move, 2, true)) + '</td><td>' + (t.move != null && Math.abs(t.move) < 0.001 ? '<span class="muted small">no dent</span>' : t.halfMinutes != null ? t.halfMinutes + ' min' : '<span class="muted small">not within ' + t.watched + ' min</span>') + '</td></tr>';
      }).join('') + '</tbody></table></div><p class="src">1 minute pool candles and token trades from the CoinGecko API.</p>';
  }

  function poll(sig, entry, n) {
    var note = $('[data-confirm]');
    var link = '<a href="https://solscan.io/tx/' + encodeURIComponent(sig) + '" target="_blank" rel="noopener">Solscan</a>';
    if (n > 60) {
      if (note) note.innerHTML = 'Tolltale could not read this transaction\'s status for two minutes. Check it on ' + link + '; the journal keeps it as pending.';
      return;
    }
    TT.api('/api/tx/' + sig + '?wallet=' + TT.wallet.address, { quiet: true }).then(function (r) {
      if (r.state === 'pending') {
        if (n > 40) {
          if (note) note.innerHTML = entry.protected
            ? 'Jito did not land it within 80 seconds: the tip lost the auction or the quote expired. A bundle that does not land costs nothing. Get a fresh quote and try again, or switch off private sending.'
            : 'Still not confirmed after 80 seconds. Check <a href="https://solscan.io/tx/' + encodeURIComponent(sig) + '\" target="_blank" rel="noopener">Solscan</a>; the journal will show it once it lands.';
          if (entry.protected) TT.journal.update(sig, { state: 'dropped' });
          return;
        }
        setTimeout(function () { poll(sig, entry, n + 1); }, 2000);
        return;
      }
      if (r.state === 'failed') {
        TT.journal.update(sig, { state: 'failed' });
        if (note) note.outerHTML = '<p class="err">The transaction failed on chain: ' + TT.esc(r.explain || r.error) + ' Nothing was swapped; only the network fee was spent. See ' + link + '.</p>';
        return;
      }
      // Confirmed but not yet readable on the node: ask again rather than record a fill of zero.
      if (!r.changes) {
        if (n < 40) { setTimeout(function () { poll(sig, entry, n + 1); }, 2000); return; }
        TT.journal.update(sig, { state: 'confirmed' });
        if (note) note.innerHTML = 'Confirmed on Solana. The node has not shown the amounts yet; see them on ' + link + '.';
        return;
      }
      var ch = r.changes;
      var got = entry.outMint === TT.MINT_SOL ? (ch.SOL || 0) + (r.feeSol || 0) : (ch[entry.outMint] || 0);
      var vsQuote = entry.outExpected ? got / entry.outExpected - 1 : null;
      // Toll paid: what arrived against the fair amount at the live midpoint when you quoted.
      var toll = entry.outFair ? 1 - got / entry.outFair : null;
      TT.journal.update(sig, { state: 'confirmed', outReceived: got, vsQuote: vsQuote, toll: toll });
      if (note) note.outerHTML = '<div class="slip slip-sm" style="margin-top:14px"><p class="slip-title">Filled</p><dl class="slip-lines">' +
        '<div><dt>Received</dt><dd>' + TT.amount(got) + ' ' + TT.esc(symOf(entry.outMint)) + '</dd></div>' +
        '<div><dt>Against the quote</dt><dd>' + TT.pct(vsQuote, 2, true) + '</dd></div>' +
        '<div><dt>Network fee</dt><dd>' + (r.feeSol != null ? r.feeSol.toFixed(6) + ' SOL' : 'n/a') + '</dd></div></dl>' +
        '<div class="slip-total"><span>Toll you paid</span><b>' + TT.pct(toll, 2) + '</b></div>' +
        '<p class="slip-note">Saved to your <a href="' + TT.url('/journal') + '">fill journal</a>.</p></div>';
    }).catch(function () { setTimeout(function () { poll(sig, entry, n + 1); }, 3000); });
  }

  /* ---------- Unwind planner ---------- */
  S.planSide = 'sell';
  function unwind(e) {
    if (e) e.preventDefault();
    var buy = S.planSide === 'buy';
    var f = $('[data-unwind]'), out = $('[data-unwind-out]'), btn = $('[data-unwind-btn]');
    var usd = parseFloat($('[data-in="usd"]', f).value), ml = parseFloat($('[data-in="maxLoss"]', f).value), part = parseFloat($('[data-in="participation"]', f).value);
    if (!(usd >= 100)) { out.innerHTML = '<p class="err">Enter a position of at least $100.</p>'; return; }
    btn.setAttribute('aria-busy', 'true');
    out.innerHTML = '<p class="loading-note">Reading the exit curve and quoting the full size on Jupiter.</p><div class="skel-lines"><i></i><i></i><i></i><i></i></div>';
    TT.api('/api/token/' + MINT + '/unwind?side=' + S.planSide + '&usd=' + usd + '&maxLoss=' + (ml / 100) + '&participation=' + (part / 100)).then(function (r) {
      if (r.error && !r.split) {
        out.innerHTML = (r.allAtOnce ? '<dl class="slip-lines"><div><dt>Sell it all now</dt><dd class="toll">' + TT.usd(r.allAtOnce.lossUsd) + ' (' + TT.pct(r.allAtOnce.lossPct, 2) + ')</dd></div></dl>' : '') + '<p class="err">' + TT.esc(r.error) + '</p>';
        return;
      }
      var p = r.pace;
      var word = buy ? 'over the market' : 'lost';
      out.innerHTML = '<p class="slip-title">' + (buy ? 'Buying ' : 'Selling ') + TT.usd(r.usd, { cents: false }) + ' of ' + (S.ov ? TT.esc(S.ov.token.symbol) : 'this token') + '</p>' +
        '<dl class="slip-lines">' +
        '<div><dt>' + (buy ? 'Buy' : 'Sell') + ' it all now</dt><dd class="toll">' + TT.usd(r.allAtOnce.lossUsd, { cents: false }) + ' ' + word + ' (' + TT.pct(r.allAtOnce.lossPct, 2) + ')</dd></div>' +
        '<div><dt>' + r.split.tranches + ' tranche' + (r.split.tranches > 1 ? 's' : '') + ' of ' + TT.usd(r.split.trancheUsd, { cents: false }) + '</dt><dd>' + TT.usd(r.split.lossUsd, { cents: false }) + ' ' + word + ' (' + TT.pct(r.split.lossPct, 2) + ')</dd></div>' +
        '<div><dt>Daily volume, ' + TT.pct(r.participation, 0) + ' of the ' + (buy ? 'buy' : 'sell') + ' side</dt><dd>' + TT.usd(p.dailySellUsd, { compact: true }) + ' a day</dd></div>' +
        (p.days != null ? '<div><dt>' + (buy ? 'Time to build the position' : 'Time to exit at that pace') + '</dt><dd>' + (p.days < 1 ? TT.count(Math.max(1, Math.round(p.days * 24)), 'hour') : p.days.toFixed(1) + ' days') + ', one tranche every ' + p.hoursBetween.toFixed(1) + 'h</dd></div>' : '') +
        '</dl><div class="slip-total plain"><span>' + (buy ? 'Split instead of one big buy' : 'Split instead of dumping') + '</span><b class="up">' + TT.usd(r.split.savedUsd, { cents: false }) + '<small>' + (buy ? 'less paid' : 'less lost') + ', if the pool refills</small></b></div>' +
        '<p class="slip-note">"All at once" ' + (r.allAtOnce.source === 'quote' ? 'is a live Jupiter quote for the full size.' : 'comes from the exit curve above.') + '</p>';
      out.insertAdjacentHTML('beforeend', planOrderButton(r));
      var pb = $('[data-plan-order]', out);
      if (pb) pb.addEventListener('click', function () { placePlanOrder(pb, out); });
      TT.print(out);
    }).catch(function (err) {
      out.innerHTML = '<p class="err">' + TT.esc(err.message) + '</p>';
    }).finally(function () { btn.removeAttribute('aria-busy'); });
  }

  /* ---------- Backtest with the real toll ---------- */
  // The strategy signals live in bots.js (TT.strategy), shared with the paper bots.
  function backtest(e) {
    if (e) e.preventDefault();
    var out = $('[data-bt-out]');
    if (!S.chart || !S.chart.series || S.chart.series.length < 40) { out.innerHTML = '<p class="muted">Not enough candle history for this token yet.</p>'; return; }
    if (!S.tolls || !S.tolls.rows) { out.innerHTML = '<p class="muted">Waiting for live round-trip quotes.</p>'; return; }
    var strat = $('[data-bt] [data-in="strategy"]').value, size = parseFloat($('[data-bt] [data-in="size"]').value) || 1000;
    var toll = tollAt(size);
    if (toll == null) { out.innerHTML = '<p class="err">' + TT.usd(size, { cents: false }) + ' is beyond the largest size Jupiter quotes for this token. Pick a smaller size.</p>'; return; }
    var bars = S.chart.series, o = bars.map(function (b) { return b[1]; }), h = bars.map(function (b) { return b[2]; }), l = bars.map(function (b) { return b[3]; }), c = bars.map(function (b) { return b[4]; });
    var n = bars.length, pos = false, entry = 0, trades = [], eq = 1, gross = 1, peak = 1, dd = 0, curve = [];
    var A = { o: o, h: h, l: l, c: c };
    function signal(j) { return TT.strategy.signal(strat, A, j, pos); }
    function close(px) {
      var r = px / entry - 1;
      trades.push(r);
      gross *= 1 + r;
      eq *= (1 + r) * (1 - toll);
      pos = false;
    }
    for (var i = 1; i < n; i++) {
      // Decide on the previous candle's close, fill at this candle's open: no peeking ahead.
      var want = signal(i - 1);
      if (want && !pos) { pos = true; entry = o[i]; }
      else if (!want && pos) { close(o[i]); }
      var mark = pos ? eq * (c[i] / entry) : eq;
      curve.push([bars[i][0], mark]);
      peak = Math.max(peak, mark);
      dd = Math.max(dd, 1 - mark / peak);
    }
    if (pos) { close(c[n - 1]); curve[curve.length - 1][1] = eq; }
    var wins = trades.filter(function (x) { return x > toll; }).length;
    var hold = (c[n - 1] / o[1] - 1);
    var paid = trades.length * toll;
    out.innerHTML = '<dl class="slip-lines">' +
      '<div><dt>Trades</dt><dd>' + trades.length + (trades.length ? ', ' + Math.round(wins / trades.length * 100) + '% beat the toll' : '') + '</dd></div>' +
      '<div><dt>Return before tolls</dt><dd class="' + TT.signCls(gross - 1) + '">' + TT.pct(gross - 1, 2, true) + '</dd></div>' +
      '<div><dt>Toll per round trip at ' + TT.usd(size, { cents: false }) + '</dt><dd class="toll">' + TT.pctSmart(toll) + ', ' + TT.pct(paid, 2) + ' in total</dd></div>' +
      '<div><dt>Max drawdown</dt><dd>' + TT.pct(-dd, 1) + '</dd></div>' +
      '<div><dt>Buy and hold, after one toll</dt><dd class="' + TT.signCls(hold - toll) + '">' + TT.pct((1 + hold) * (1 - toll) - 1, 2, true) + '</dd></div>' +
      '</dl><div class="slip-total plain"><span>Return after tolls</span><b class="' + TT.signCls(eq - 1) + '">' + TT.pct(eq - 1, 2, true) + '</b></div>' +
      '<p class="slip-note">' + (trades.length > 1 ? 'Each trade has to gain ' + TT.pctSmart(toll) + ' just to break even at this size.' : 'One position, one toll.') + '</p>' +
      botBox(strat, size);
    TT.print(out);
    var bs = $('[data-bot-start]', out);
    if (bs) bs.addEventListener('click', function () {
      TT.bots.start({ mint: MINT, symbol: S.ov ? S.ov.token.symbol : TT.short(MINT), image: S.ov ? S.ov.token.image : null, strat: strat, usd: size });
      TT.toast('Paper bot started on your demo account. Follow it in your profile.');
      backtest();
    });
    TT.lineChart($('[data-bt-chart]'), curve, { height: 160, label: 'Equity after tolls', fmtY: function (v) { return ((v - 1) * 100).toFixed(1) + '%'; } });
  }

  /* The forward test: the same strategy run live on the demo account. */
  function botBox(strat, size) {
    var b = TT.bots && TT.bots.forMint(MINT);
    if (b) {
      return '<div class="bot-box"><p><b>Paper bot running:</b> ' + TT.esc(TT.strategy.short[b.strat]) + ', ' + TT.usd(b.usd, { cents: false }) + ' a trade, ' + TT.esc(b.status) + '. ' +
        b.trades.length + ' trade' + (b.trades.length === 1 ? '' : 's') + ' so far. <a href="' + TT.url('/profile#demo') + '">See it in your profile</a></p></div>';
    }
    return '<div class="bot-box"><p class="muted small">A backtest describes the past. Run the same strategy forward on your demo account: on each new 4 hour candle it trades at a live Jupiter quote with the real toll, using test money.</p>' +
      '<button class="btn btn-line" type="button" data-bot-start>Run this live on the demo account</button></div>';
  }

  /* ---------- Watchlist and liquidity alerts ---------- */
  function watchAdd() {
    var sym = S.ov ? S.ov.token.symbol : 'this token', px = S.tolls && S.tolls.refPrice;
    var html = '<form class="sizer" data-watch-form novalidate><label>Tokens you hold<input type="number" inputmode="decimal" min="0" step="any" data-in="amount" placeholder="e.g. 25000" required></label>' +
      '<label>Your entry price in USD (optional)<input type="number" inputmode="decimal" min="0" step="any" data-in="entry" placeholder="' + (px ? TT.pricePlain(px) : '') + '"></label>' +
      '<label>Alert when exiting costs more than (%)<input type="number" inputmode="decimal" min="0.1" step="0.1" value="3" data-in="alert"></label>' +
      '<button class="btn btn-toll btn-block" type="submit">Add ' + TT.esc(sym) + ' to my watchlist</button><p class="muted small">Stored in this browser only.</p></form>';
    TT.openSheet('Watch ' + sym, html);
    var f = $('[data-watch-form]');
    f.addEventListener('submit', function (ev) {
      ev.preventDefault();
      var amt = parseFloat($('[data-in="amount"]', f).value);
      if (!(amt > 0)) { TT.toast('Enter how many tokens you hold.', true); return; }
      TT.watch.add({ mint: MINT, symbol: sym, amount: amt, entry: parseFloat($('[data-in="entry"]', f).value) || null, alert: parseFloat($('[data-in="alert"]', f).value) || null });
      TT.closeSheet();
      TT.toast(sym + ' added to your watchlist.');
    });
  }
  function tollAlert(e) {
    e.preventDefault();
    var f = e.target, usd = parseFloat($('[data-in="usd"]', f).value), lvl = parseFloat($('[data-in="level"]', f).value);
    if (!(usd >= 100) || !(lvl > 0)) { TT.toast('Enter a size of at least $100 and a loss above zero.', true); return; }
    TT.alerts.add({ kind: 'toll', mint: MINT, symbol: S.ov ? S.ov.token.symbol : '', usd: usd, level: lvl });
    TT.toast('Alert saved: you will hear when selling ' + TT.usd(usd, { cents: false }).replace(/<[^>]+>/g, '') + ' costs more than ' + lvl + '%.');
  }

  /* ---------- The straight answer at the chosen size (app/Answer.php), in everyday words ---------- */
  var ansAt = null, ansTimer = null;
  function renderVerdict() {
    var host = $('[data-verdict-body]');
    if (!host || !S.ov) return;
    var usd = S.size;
    $('[data-verdict-size]').textContent = 'For ' + TT.usd(usd, { cents: false }).replace(/<[^>]+>/g, '') + ', the amount picked above';
    if (ansAt === usd && host.querySelector('.answer-card')) return;
    clearTimeout(ansTimer);
    ansTimer = setTimeout(function () {
      ansAt = usd;
      TT.api('/api/answer?q=' + MINT + '&usd=' + usd, { quiet: true, timeout: 60000 }).then(function (d) {
        var tg = document.querySelector('a[href*="t.me/"][href*="start=t_"]');
        host.innerHTML = TT.answerHtml(d, { telegram: tg ? tg.href : null });
        TT.print(host);
      }).catch(function () { ansAt = null; host.innerHTML = '<p class="muted small">The straight answer is not available right now; every detail is below.</p>'; });
    }, 250);
  }

  /* ---------- Depth from live quotes ---------- */
  function renderDepth(t) {
    var el = $('[data-depth]');
    if (!el || !t.rows || !t.refPrice) return;
    var ref = t.refPrice, asks = [], bids = [];
    t.rows.forEach(function (r) {
      if (!r.ok || !r.tokens) return;
      asks.push([r.usd, Math.max(0, (r.usd / r.tokens) / ref - 1)]);
      bids.push([r.tokens * ref, Math.max(0, 1 - (r.backUsd / r.tokens) / ref)]);
    });
    if (asks.length < 2) { el.innerHTML = ''; return; }
    var W = el.clientWidth || 600, H = 190, pad = 30, mid = W / 2;
    var xmax = Math.max.apply(null, asks.concat(bids).map(function (p) { return p[1]; })) * 1.15 || 0.01;
    var smin = Math.log10(100), smax = Math.log10(Math.max.apply(null, asks.concat(bids).map(function (p) { return p[0]; })));
    var X = function (dev, side) { return mid + side * dev / xmax * (mid - 10); };
    var Y = function (s) { return H - pad - (Math.log10(s) - smin) / (smax - smin || 1) * (H - pad - 12); };
    var path = function (pts, side) {
      var d = 'M' + mid + ' ' + (H - pad);
      pts.forEach(function (p) { d += 'L' + X(p[1], side).toFixed(1) + ' ' + Y(p[0]).toFixed(1); });
      return d;
    };
    var g = '<line class="grid" x1="' + mid + '" x2="' + mid + '" y1="8" y2="' + (H - pad) + '"/>';
    [100, 1000, 10000, 50000].forEach(function (s) { if (Math.log10(s) <= smax) g += '<text class="axis" x="' + (mid + 4) + '" y="' + (Y(s) - 3).toFixed(1) + '">' + TT.sizeLabel(s) + '</text>'; });
    g += '<text class="axis" x="6" y="' + (H - 8) + '">sell -' + (xmax * 100).toFixed(xmax < 0.01 ? 2 : 1) + '%</text><text class="axis" text-anchor="end" x="' + (W - 6) + '" y="' + (H - 8) + '">buy +' + (xmax * 100).toFixed(xmax < 0.01 ? 2 : 1) + '%</text>';
    el.innerHTML = '<svg viewBox="0 0 ' + W + ' ' + H + '" role="img" aria-label="Depth from live quotes">' + g +
      '<path class="depth-bid" pathLength="1" d="' + path(bids, -1) + '"/><path class="depth-ask" pathLength="1" d="' + path(asks, 1) + '"/></svg>';
    var lbl = function (s) { return TT.usd(s, { compact: true }).replace(/<[^>]+>/g, ''); };
    TT.hoverChart(el, W, H, asks.map(function (p) { return { x: X(p[1], 1), y: Y(p[0]), text: '<b>Buy ' + lbl(p[0]) + '</b><span>pays ' + (p[1] * 100).toFixed(p[1] < 0.01 ? 2 : 1) + '% over the midpoint</span>' }; })
      .concat(bids.map(function (p) { return { x: X(p[1], -1), y: Y(p[0]), text: '<b>Sell ' + lbl(p[0]) + '</b><span>gets ' + (p[1] * 100).toFixed(p[1] < 0.01 ? 2 : 1) + '% under the midpoint</span>' }; })));
  }

  /* ---------- Busiest hours ---------- */
  function renderHours(c) {
    var el = $('[data-hours]');
    if (!el || !c.hourProfile) return;
    var hp = c.hourProfile, max = Math.max.apply(null, hp) || 1;
    var order = hp.map(function (v, i) { return [v, i]; }).sort(function (a, b) { return b[0] - a[0]; });
    var top = order.slice(0, 3).map(function (x) { return x[1]; });
    el.innerHTML = hp.map(function (v, i) {
      var loc = new Date(); loc.setUTCHours(i, 0, 0, 0);
      return '<span class="hbar' + (top.indexOf(i) >= 0 ? ' hot' : '') + '" style="--v:' + (v / max).toFixed(3) + ';--i:' + i + '" data-tip="' + String(i).padStart(2, '0') + ':00 UTC (' + loc.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) + ' your time): ' + TT.usd(v, { compact: true }).replace(/<[^>]+>/g, '') + ' traded an hour on average"></span>';
    }).join('') + '<span class="hlabels"><i>00</i><i>06</i><i>12</i><i>18</i><i>23</i></span>';
    var quiet = order[order.length - 1][1];
    var loc = function (h) { var d = new Date(); d.setUTCHours(h, 0, 0, 0); return d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }); };
    $('[data-hours-note]').textContent = 'Busiest at ' + String(top[0]).padStart(2, '0') + ':00 UTC (' + loc(top[0]) + ' your time), quietest at ' + String(quiet).padStart(2, '0') + ':00 UTC. More volume refills the pools faster, so large trades usually cost less in busy hours.';
  }

  /* ---------- Whale exit drill and smart money ---------- */
  function renderHolders(d) {
    var w = $('[data-whales]'), tr = $('[data-traders]');
    if (!d.found) { w.innerHTML = '<p class="muted">No holder data for this token.</p>'; tr.innerHTML = ''; return; }
    var sym = S.ov ? TT.esc(S.ov.token.symbol) : '';
    var dr = d.drill || {};
    var drillLine = function (x, label) {
      if (!x) return '';
      return '<div><dt>' + label + '</dt><dd>' + (x.noRoute ? '<span class="lv-fail">no route at all</span>' : TT.usd(x.receivedUsd, { compact: true }) + ' for ' + TT.usd(x.valueUsd, { compact: true }) + ' <span class="toll">(' + TT.pct(-x.loss, 1, true) + ')</span>') + '</dd></div>';
    };
    w.innerHTML = '<div class="slip slip-sm"><dl class="slip-lines">' + drillLine(dr.one, 'If the largest non-pool holder sold now') + drillLine(dr.five, 'If the top five sold together') + '</dl></div>' +
      '<div class="table-wrap" style="margin-top:12px"><table class="data"><thead><tr><th class="t-left">Holder</th><th>Share</th><th>Value</th></tr></thead><tbody>' +
      d.holders.map(function (h) {
        return '<tr><td class="t-left"><a class="mono small" href="https://solscan.io/account/' + encodeURIComponent(h.address) + '\" target="_blank" rel="noopener">#' + h.rank + ' ' + TT.short(h.address) + '</a>' + (h.label ? ' <span class="tag">' + TT.esc(h.label) + '</span>' : '') + (h.isPool ? ' <span class="tag">pool, left out of the drill</span>' : '') + '</td><td>' + TT.pct(h.share, 2) + '</td><td>' + TT.usd(h.valueUsd, { compact: true }) + '</td></tr>';
      }).join('') + '</tbody></table></div>';
    if (!d.traders || !d.traders.length) { tr.innerHTML = '<p class="muted">CoinGecko has no top trader data for this token.</p>'; return; }
    var px = d.priceUsd;
    tr.innerHTML = '<div class="table-wrap"><table class="data"><thead><tr><th class="t-left">Trader</th><th>Realized profit</th><th>Avg buy</th><th>Avg sell</th><th class="hide-sm">Now vs their sells</th><th class="hide-sm">Still holds</th></tr></thead><tbody>' +
      d.traders.map(function (t) {
        var vs = px && t.avgSell ? px / t.avgSell - 1 : null;
        return '<tr><td class="t-left"><a class="mono small" href="https://solscan.io/account/' + encodeURIComponent(t.address) + '\" target="_blank" rel="noopener">' + TT.short(t.address) + '</a>' + (t.label ? ' <span class="tag">' + TT.esc(t.label) + '</span>' : '') + '</td>' +
          '<td class="' + TT.signCls(t.realizedUsd) + '">' + TT.usd(t.realizedUsd, { compact: true, signed: true }) + '</td><td>' + TT.price(t.avgBuy) + '</td><td>' + TT.price(t.avgSell) + '</td>' +
          '<td class="hide-sm ' + TT.signCls(vs) + '">' + TT.pct(vs, 1, true) + '</td><td class="hide-sm">' + (t.balance == null ? '<span class="muted">n/a</span>' : TT.amount(t.balance) + ' ' + sym) + '</td></tr>';
      }).join('') + '</tbody></table></div><p class="slip-note">If the most profitable wallets sold well above today\'s price and hold little now, the people who made money here have already left.</p>';
  }

  /* ---------- Hedge finder and routing ---------- */
  function renderHedge(d) {
    var el = $('[data-hedge]');
    var sym = S.ov ? TT.esc(S.ov.token.symbol) : 'this token';
    var html = '';
    if (MINT === TT.MINT_SOL) html += '<p>SOL hedges with itself: short the same dollar amount of a SOL perpetual. See the <a href="' + TT.url('/funding') + '">funding desk</a> for what that costs or earns.</p>';
    else if (!d.hedge) html += '<p class="muted">Not enough shared hourly history with SOL to size a hedge.</p>';
    else {
      var h = d.hedge, f = h.solFundingApr;
      html += '<dl class="slip-lines">' +
        '<div><dt>For every $1,000 of ' + sym + '</dt><dd>short <b>' + TT.usd(Math.max(0, h.beta) * 1000, { cents: false }) + '</b> of SOL perp</dd></div>' +
        '<div><dt>Beta to SOL, correlation</dt><dd>' + h.beta.toFixed(2) + ', ' + h.correlation.toFixed(2) + '</dd></div>' +
        '<div><dt>Share of daily moves removed</dt><dd>' + TT.pct(h.explained, 0) + '</dd></div>' +
        '<div><dt>Daily volatility, before and after</dt><dd>' + TT.pct(h.dailyVol, 1) + ' to ' + TT.pct(h.residualDailyVol, 1) + '</dd></div>' +
        (f != null ? '<div><dt>SOL funding on the short</dt><dd class="' + (f > 0 ? 'up' : 'down') + '">' + (f > 0 ? 'earns ' : 'pays ') + TT.pct(Math.abs(f), 1) + ' a year' + (h.solBestShort ? ', best at ' + TT.esc(h.solBestShort.market) : '') + '</dd></div>' : '') +
        '</dl>';
      if (h.correlation < 0.5) html += '<p class="slip-note">Correlation is low: a SOL short leaves most of this token\'s risk in place.</p>';
    }
    if (d.routing) html += '<p class="slip-note">Routing: on a $10,000 buy, Jupiter\'s route (' + TT.esc(d.routing.route) + ') ' + (d.routing.savedPct > 0 ? 'returns ' + TT.pct(d.routing.savedPct, 2) + ' more' : 'matches') + ' than the best single pool (' + TT.esc(d.routing.direct) + ').</p>';
    el.innerHTML = html;
  }

  /* ---------- Run a plan as a Jupiter recurring order ---------- */
  function planOrderButton(r) {
    if (!r.split || r.split.tranches < 2 || r.split.trancheUsd < 50) return '<p class="slip-note">Jupiter recurring orders need at least 2 orders of $50 or more; this plan fits in one trade.</p>';
    var hours = r.pace && r.pace.hoursBetween ? r.pace.hoursBetween : 24;
    return '<p style="margin-top:12px"><button class="btn btn-toll btn-block" type="button" data-plan-order data-orders="' + Math.min(30, r.split.tranches) + '" data-interval="' + Math.round(hours * 3600) + '" data-usd="' + r.usd + '">Run as a Jupiter recurring order: ' + Math.min(30, r.split.tranches) + ' orders, one every ' + hours.toFixed(1) + 'h</button></p>' +
      '<p class="slip-note">Jupiter executes each order on schedule from your wallet; you can cancel any time on jup.ag. Nothing is sent until you sign.</p>';
  }
  function placePlanOrder(b, out) {
    if (!TT.wallet.address) { TT.openSheet(); return; }
    b.setAttribute('aria-busy', 'true');
    TT.api('/api/plan/order', { body: { mint: MINT, side: S.planSide, usd: +b.getAttribute('data-usd'), orders: +b.getAttribute('data-orders'), intervalSec: +b.getAttribute('data-interval'), user: TT.wallet.address } }).then(function (o) {
      // Run on Solana first, like a swap: a failure stops here with the reason, nothing signed.
      var skip = S.skipSim;
      S.skipSim = false;
      return (skip ? Promise.resolve() : simulateFirst(o.transaction, out, function () { placePlanOrder(b, out); })).then(function () {
        b.textContent = 'Approve it in your wallet...';
        return TT.signAndSend(o.transaction);
      });
    }).then(function (sig) {
      b.outerHTML = '<p class="slip-note">Recurring order sent: <a href="https://solscan.io/tx/' + encodeURIComponent(sig) + '\" target="_blank" rel="noopener">' + TT.esc(TT.short(sig)) + '</a>. Manage or cancel it on <a href="https://jup.ag/recurring" target="_blank" rel="noopener">jup.ag</a>.</p>';
    }).catch(function (e) {
      b.removeAttribute('aria-busy');
      if (e && e.sim) return; // the simulation box already says why
      TT.toast(e && e.message ? e.message : 'The order was not placed.', true);
    });
  }

  /* ---------- Share ---------- */
  function share() {
    var sym = S.ov ? S.ov.token.symbol : 'this token';
    var r = row(1000), e = S.tolls && S.tolls.exit && S.tolls.exit.p3;
    var text = 'Round-tripping $1,000 of ' + sym + ' on Solana costs ' + (r && r.ok ? (r.roundTrip * 100).toFixed(2) + '%' : 'more than it should') +
      ' right now' + (e ? '. Largest sell under 3% loss: ' + (e.bound === 'above' ? 'more than ' : '') + '$' + Math.round(e.usd).toLocaleString('en-US') : '') + '. Checked on Tolltale';
    var blink = 'https://dial.to/?action=' + encodeURIComponent('solana-action:' + location.origin + TT.url('/api/actions/toll/' + MINT));
    TT.share(text, location.href, blink, TT.url('/og/token/' + MINT + '.png?t=' + Math.floor(Date.now() / 600000)));
  }

  /* ---------- Stop-loss: plan, alert, and on-chain orders through Jupiter Trigger V2 ---------- */
  var ST = { plan: null, tok: null };
  function stopCheck(e) {
    if (e) e.preventDefault();
    var f = $('[data-stop]'), out = $('[data-stop-out]');
    var usd = parseFloat($('[data-in="usd"]', f).value), stop = parseFloat($('[data-in="stop"]', f).value) / 100, slip = parseFloat($('[data-in="slip"]', f).value) / 100;
    if (!(usd > 0) || !(stop > 0)) { out.innerHTML = '<p class="err small">Enter a position size and a stop distance.</p>'; return; }
    out.innerHTML = '<p class="loading-note">Reading the live exit curve and 30 days of candles.</p><div class="skel-lines"><i></i><i></i><i></i></div>';
    TT.api('/api/token/' + MINT + '/stop?usd=' + usd + '&stop=' + stop + '&slip=' + (slip || 0.03)).then(function (d) {
      ST.plan = d;
      var sym = S.ov ? S.ov.token.symbol : 'the token';
      var tp = parseFloat($('[data-in="tp"]', f).value), trail = $('[data-in="trail"]', f).checked;
      out.innerHTML = '<dl class="slip-lines">' +
        '<div><dt>Stop price</dt><dd>' + TT.price(d.stopPrice) + ' <span class="muted small">' + TT.pct(-d.stop, 1, true) + ' from ' + TT.pricePlain(d.priceUsd) + (trail ? ', then following the price up' : '') + '</span></dd></div>' +
        '<div><dt>Sells for once triggered</dt><dd>' + (d.proceeds == null ? '<span class="err">more than the largest quote can fill</span>' : TT.usd(d.proceeds) + ' <span class="muted small">exit toll ' + TT.pctSmart(d.exitLoss) + ' at ' + TT.usd(d.valueAtStop, { cents: false }).replace(/<[^>]+>/g, '') + '</span>') + '</dd></div>' +
        '<div><dt>Worst fill your limit allows</dt><dd>' + TT.usd(d.worstFill) + ' <span class="muted small">below that the stop does not fill</span></dd></div>' +
        '<div><dt>Last 30 days</dt><dd>' + (d.days ? 'fell ' + TT.pct(d.stop, 1) + ' within a day on <b>' + d.daysHit + ' of ' + d.days + '</b> days' : 'n/a') + '</dd></div>' +
        (tp > 0 ? '<div><dt>Take profit</dt><dd>' + TT.price(d.priceUsd * (1 + tp / 100)) + ' <span class="muted small">+' + tp + '%, one order with the stop: when one fills, the other cancels</span></dd></div>' : '') +
        '</dl>' +
        '<div class="slip-total"><span>Loss if the stop fills</span><b class="down">' + (d.totalLoss == null ? 'n/a' : TT.usd(-d.totalLoss)) + '<small>' + (d.totalLossPct == null ? '' : TT.pct(d.totalLossPct, 1)) + '</small></b></div>' +
        (d.insideNoise ? '<p class="err small">This stop sits inside the normal daily move: ' + TT.esc(sym) + ' moves about ' + TT.pct(d.atr1d, 1) + ' in a typical day, and the stop would have been hit on ' + d.daysHit + ' of the last ' + d.days + ' days. A wider stop with a smaller position risks the same dollars with fewer false exits.</p>' : '') +
        '<div class="acts"><button class="btn btn-line" type="button" data-stop-alert>Alert me at ' + TT.pricePlain(d.stopPrice) + '</button>' +
        (d.onchain ? '<button class="btn btn-toll" type="button" data-stop-place>Place on Jupiter</button>' : '') + '</div>' +
        (d.onchain ? '<p class="muted small">Your wallet signs a deposit of ' + TT.amount(d.tokens) + ' ' + TT.esc(sym) + ' into a Jupiter vault for your wallet; it sells when the trigger hits, or comes back when you cancel. Orders run for 30 days.</p>'
          : '<p class="muted small">On-chain stop orders need a Jupiter API key on this server. The alert works now: in this tab, and on Telegram with the tab closed once you link it in your profile.</p>');
      TT.print(out);
      $('[data-stop-alert]', out).addEventListener('click', function (ev) {
        TT.alerts.add({ kind: 'price', mint: MINT, symbol: sym, dir: 'below', level: d.stopPrice, usd: d.usd });
        if (tp > 0) TT.alerts.add({ kind: 'price', mint: MINT, symbol: sym, dir: 'above', level: d.priceUsd * (1 + tp / 100), usd: d.usd });
        ev.target.disabled = true;
        TT.toast('Stop alert set at ' + TT.pricePlain(d.stopPrice) + '.');
      });
      var pl = $('[data-stop-place]', out);
      if (pl) pl.addEventListener('click', function () { placeStop(d, tp > 0 ? tp / 100 : null, trail, pl, out); });
    }).catch(function (err) { out.innerHTML = TT.errorBox(err.message, stopCheck); });
  }
  function trig(path, body, method) {
    return TT.api('/api/trigger2/' + path, { body: body || (method === 'POST' ? {} : undefined), headers: ST.tok ? { 'X-Trigger-Token': ST.tok } : {}, timeout: 60000 });
  }
  /* Jupiter Trigger V2 login: the wallet signs Jupiter's challenge; the access token is kept for this tab only. */
  function trigAuth() {
    var key = 'tt-trig-' + TT.wallet.address;
    try {
      var s = JSON.parse(sessionStorage.getItem(key) || 'null');
      if (s && Date.parse(s.expiresAt) > Date.now() + 60000) { ST.tok = s.accessToken; return Promise.resolve(); }
    } catch (e) { /* none saved */ }
    ST.tok = null;
    return trig('auth/challenge', { walletPubkey: TT.wallet.address, type: 'message' }).then(function (c) {
      return TT.signMessage(new TextEncoder().encode(c.challenge));
    }).then(function (sig) {
      return trig('auth/verify', { type: 'message', walletPubkey: TT.wallet.address, signature: sig, authMode: 'access_refresh' });
    }).then(function (v) {
      ST.tok = v.accessToken;
      try { sessionStorage.setItem(key, JSON.stringify({ accessToken: v.accessToken, expiresAt: v.expiresAt })); } catch (e) { /* private mode */ }
    });
  }
  function placeStop(d, tp, trail, btn, out) {
    if (!TT.wallet.address) { TT.openSheet(); return; }
    var dec = S.ov && S.ov.token.decimals != null ? S.ov.token.decimals : null;
    if (dec == null) { TT.toast('Token decimals unknown; reload the page.', true); return; }
    var amount = Math.floor(d.tokens * Math.pow(10, dec)).toLocaleString('en-US', { useGrouping: false });
    var type = tp ? 'oco' : 'single';
    btn.setAttribute('aria-busy', 'true');
    btn.textContent = 'Sign in to Jupiter in your wallet...';
    trigAuth().then(function () {
      return trig('vault').catch(function () { return trig('vault/register'); });
    }).then(function () {
      btn.textContent = 'Building the deposit...';
      return trig('deposit/craft', { inputMint: MINT, outputMint: TT.MINT_USDC, userAddress: TT.wallet.address, amount: amount, orderType: 'price', orderSubType: type });
    }).then(function (c) {
      // Like a swap or a ladder rung, the deposit is run on Solana first; a failure stops here, nothing signed.
      btn.textContent = 'Simulating the deposit on Solana...';
      var skip = S.skipSim;
      S.skipSim = false;
      return (skip ? Promise.resolve() : simulateFirst(c.transaction, out, function () { placeStop(d, tp, trail, btn, out); })).then(function () {
        btn.textContent = 'Approve the deposit in your wallet...';
        return TT.signOnly(c.transaction);
      }).then(function (signed) {
        var o = { orderType: type, depositRequestId: c.requestId, depositSignedTx: signed, userPubkey: TT.wallet.address, inputMint: MINT, inputAmount: amount,
          outputMint: TT.MINT_USDC, triggerMint: MINT, expiresAt: Date.now() + 30 * 86400000 };
        if (type === 'oco') { o.tpPriceUsd = d.priceUsd * (1 + tp); o.slPriceUsd = d.stopPrice; o.slSlippageBps = Math.round(d.slippage * 10000); }
        else {
          o.triggerCondition = 'below';
          o.slippageBps = Math.round(d.slippage * 10000);
          if (trail) o.trailingBps = Math.max(50, Math.min(9000, Math.round(d.stop * 10000)));
          else o.triggerPriceUsd = d.stopPrice;
        }
        btn.textContent = 'Placing the order...';
        return trig('orders/price', o);
      });
    }).then(function (r) {
      btn.remove();
      TT.toast('Stop placed on Jupiter' + (r.txSignature ? ': deposit ' + TT.short(r.txSignature) : '') + '.');
      openStops();
    }).catch(function (e) {
      btn.removeAttribute('aria-busy');
      btn.textContent = 'Place on Jupiter';
      if (e && e.sim) return; // the simulation box already says why
      TT.toast(e && e.message ? e.message : 'The order was not placed.', true);
    });
  }
  /* Open stop orders of the connected wallet for this token, each with a cancel button. */
  function openStops() {
    var host = $('[data-stop-orders]');
    if (!host || !TT.wallet.address || !ST.tok) return;
    trig('orders/history?state=active&mint=' + MINT).then(function (r) {
      var list = r.orders || [];
      if (!list.length) { host.innerHTML = ''; return; }
      host.innerHTML = '<h3 class="h3-ic">Your open orders on Jupiter</h3><ul class="dtrades">' + list.map(function (o) {
        var what = o.orderType === 'oco' ? 'Take profit ' + TT.pricePlain(o.tpPriceUsd) + ' or stop ' + TT.pricePlain(o.slPriceUsd)
          : o.trailingBps ? 'Trailing stop ' + (o.trailingBps / 100) + '%' : 'Stop at ' + TT.pricePlain(o.triggerPriceUsd);
        return '<li><span>' + TT.esc(what) + '</span><span class="muted small">' + TT.esc(o.orderState || '') + '</span><button class="link-btn inline small" type="button" data-stop-cancel="' + TT.esc(o.id) + '">Cancel</button></li>';
      }).join('') + '</ul>';
      TT.$$('[data-stop-cancel]', host).forEach(function (b) {
        b.addEventListener('click', function () {
          var id = b.getAttribute('data-stop-cancel');
          b.textContent = 'Cancelling...';
          trig('orders/price/cancel/' + id, {}, 'POST').then(function (c) {
            return TT.signOnly(c.transaction).then(function (signed) { return trig('orders/price/confirm-cancel/' + id, { signedTransaction: signed, cancelRequestId: c.requestId }); });
          }).then(function () { TT.toast('Cancelled; the tokens are back in your wallet.'); openStops(); })
            .catch(function (e) { b.textContent = 'Cancel'; TT.toast(e.message, true); });
        });
      });
    }).catch(function () { host.innerHTML = ''; });
  }
  var stopForm = $('[data-stop]');
  if (stopForm) stopForm.addEventListener('submit', stopCheck);

  /* ---------- Live tape (CoinGecko WebSocket, relayed as server-sent events) ---------- */
  var L = { es: null, ping: null, poll: null, seq: 0, trades: [], t0: 0, first: null, mode: null };
  function liveStop(msg) {
    if (L.es) { L.es.close(); L.es = null; }
    clearInterval(L.ping);
    L.ping = null;
    clearTimeout(L.poll);
    L.poll = null;
    L.mode = null;
    var b = $('[data-live-btn]');
    b.setAttribute('aria-pressed', 'false');
    b.classList.remove('on');
    $('[data-live-label]').textContent = L.trades.length ? 'Resume live' : 'Watch live';
    if (msg) liveNote(msg);
  }
  function liveNote(msg) {
    var n = $('[data-live-note]');
    if (n) n.textContent = msg; else $('[data-live-out]').insertAdjacentHTML('afterbegin', '<p class="muted small" data-live-note>' + TT.esc(msg) + '</p>');
  }
  function liveRender() {
    var tr = L.trades, buys = 0, sells = 0, nb = 0, ns = 0;
    tr.forEach(function (t) { if (t.side === 'buy') { buys += t.usd || 0; nb++; } else { sells += t.usd || 0; ns++; } });
    // A rate over less than a minute is noise: count at least one minute.
    var mins = Math.max(1, (Date.now() / 1000 - L.t0) / 60), last = tr.length ? tr[tr.length - 1].price : null;
    var move = L.first && last ? last / L.first - 1 : null;
    var st = $('[data-live-stats]');
    st.hidden = false;
    st.innerHTML = '<div><span>Trades</span><b>' + tr.length + '</b><small>' + (tr.length / mins).toFixed(1) + ' a minute</small></div>' +
      '<div><span>Bought</span><b class="up">' + TT.usd(buys, { compact: true }) + '</b><small>' + nb + ' trades</small></div>' +
      '<div><span>Sold</span><b class="down">' + TT.usd(sells, { compact: true }) + '</b><small>' + ns + ' trades</small></div>' +
      '<div><span>Price since you started</span><b class="' + TT.signCls(move) + '">' + (move == null ? 'n/a' : TT.pct(move, 2, true)) + '</b><small>' + (last ? TT.price(last) : '') + '</small></div>';
    var pts = tr.filter(function (t) { return t.price; }).map(function (t, i) { return [t.ts + i / 1000, t.price]; });
    if (pts.length >= 2) TT.lineChart($('[data-live-chart]'), pts, { height: 120, label: 'Live price', fmtY: function (v) { return TT.pricePlain ? TT.pricePlain(v) : v.toPrecision(4); }, fmtX: function (s) { return new Date(s * 1000).toLocaleTimeString('en-US', { hour12: false }); } });
    var rows = tr.slice(-40).reverse();
    $('[data-live-out]').innerHTML = '<p class="muted small" data-live-note>' + ($('[data-live-btn]').classList.contains('on') ? 'Live' : 'Paused') + ', newest first.</p><div class="table-wrap live-table"><table class="data"><tbody>' + rows.map(function (t, i) {
      return '<tr class="' + (i === 0 ? 'fresh-row' : '') + '"><td class="t-left small">' + new Date(t.ts * 1000).toLocaleTimeString('en-US', { hour12: false }) + '</td><td><span class="chip ' + (t.side === 'buy' ? 'chip-ok' : 'chip-fail') + '">' + t.side + '</span></td>' +
        '<td><b>' + TT.usd(t.usd) + '</b></td><td class="hide-sm">' + TT.price(t.price) + '</td><td class="t-left hide-md"><a class="mono small" href="' + TT.url('/wallet/' + encodeURIComponent(t.wallet)) + '">' + TT.short(t.wallet) + '</a></td></tr>';
    }).join('') + '</tbody></table></div>';
  }
  function liveStart() {
    var pool = S.ov && S.ov.topPool;
    if (!pool) { TT.toast('No main pool to watch for this token.', true); return; }
    if (!window.EventSource) { TT.toast('This browser cannot open a live stream.', true); return; }
    var b = $('[data-live-btn]');
    b.setAttribute('aria-pressed', 'true');
    b.classList.add('on');
    $('[data-live-label]').textContent = 'Connecting';
    if (!L.trades.length) { L.t0 = Date.now() / 1000; L.first = null; }
    L.mode = 'stream';
    var heard = false;
    L.es = new EventSource(TT.url('/api/live/' + pool + '?mint=' + MINT));
    L.es.addEventListener('status', function (e) {
      heard = true;
      var d = JSON.parse(e.data);
      if (d.session && !L.ping) L.ping = setInterval(function () { fetch(TT.url('/api/live-ping/' + d.session), { method: 'POST' }).catch(function () {}); }, 10000);
      if (d.state === 'live') { $('[data-live-label]').textContent = 'Pause'; liveNote('Live: waiting for the next trade in ' + (S.ov.topPoolName || 'the main pool') + '.'); }
    });
    L.es.addEventListener('trade', function (e) { heard = true; liveAdd(JSON.parse(e.data)); });
    L.es.addEventListener('end', function (e) { liveStop(JSON.parse(e.data).message); });
    // The stream ends itself; a dropped connection is not retried automatically, so credits are only spent on request.
    L.es.onerror = function () { if (L.mode === 'stream' && L.es && L.es.readyState !== 1 && heard) liveStop('The live tape stopped. Press Resume live to reconnect.'); };
    // Some hosts (a Cloudflare quick tunnel) hold a stream back. Silence for six seconds: switch to polling.
    setTimeout(function () {
      if (L.mode === 'stream' && !heard) {
        if (L.es) { L.es.close(); L.es = null; }
        L.mode = 'poll';
        livePoll(pool, true);
      }
    }, 6000);
  }
  function liveAdd(t) {
    if (L.first == null && t.price) L.first = t.price;
    L.trades.push(t);
    if (L.trades.length > 600) L.trades.shift();
    liveRender();
  }
  function livePoll(pool, resume) {
    if (L.mode !== 'poll') return;
    TT.api('/api/live-poll/' + pool + '?since=' + L.seq + (resume ? '&resume=1' : ''), { quiet: true, timeout: 15000 }).then(function (d) {
      if (L.mode !== 'poll') return;
      if (d.state === 'live' && $('[data-live-label]').textContent !== 'Pause') { $('[data-live-label]').textContent = 'Pause'; liveNote('Live: waiting for the next trade in ' + (S.ov.topPoolName || 'the main pool') + '.'); }
      (d.trades || []).forEach(function (t) { if (t.seq > L.seq) { L.seq = t.seq; liveAdd(t); } });
      if (d.state === 'ended') { liveStop(d.message || 'The live tape stopped.'); return; }
      L.poll = setTimeout(function () { livePoll(pool, false); }, 2000);
    }).catch(function () { if (L.mode === 'poll') L.poll = setTimeout(function () { livePoll(pool, false); }, 4000); });
  }
  var lb = $('[data-live-btn]');
  if (lb) lb.addEventListener('click', function () { if (L.es) liveStop('Paused.'); else liveStart(); });
  window.addEventListener('pagehide', function () { if (L.es) L.es.close(); });

  /* ---------- CoinGecko intel (loaded when scrolled into view) ---------- */
  function span(sec) {
    if (sec < 3600) return Math.max(1, Math.round(sec / 60)) + ' minutes';
    return (sec / 3600).toFixed(sec < 36000 ? 1 : 0) + ' hours';
  }
  function renderHolderTrend(d) {
    var host = $('[data-htrend]');
    if (!d.found) { host.innerHTML = '<p class="muted">CoinGecko has no holder history for this token yet.</p>'; return; }
    host.innerHTML = '<div class="intel-top"><div><b class="big">' + TT.num(d.last) + '</b><span class="muted small"> holders now</span></div>' +
      '<div class="intel-kv"><span>30 days</span><b class="' + TT.signCls(d.change) + '">' + TT.pct(d.change, 2, true) + '</b></div>' +
      '<div class="intel-kv"><span>Price, same days</span><b class="' + TT.signCls(d.priceChange) + '">' + TT.pct(d.priceChange, 1, true) + '</b></div></div>' +
      '<div class="chart chart-sm" data-htrend-chart></div>' + (d.read ? '<p class="slip-note">' + TT.esc(d.read) + '</p>' : '');
    TT.lineChart($('[data-htrend-chart]'), d.points, { height: 220, label: 'Holders over 30 days', fmtY: function (v) { return TT.amount(v); } });
  }
  function renderFlow(d) {
    var host = $('[data-flow]');
    if (!d.found) { host.innerHTML = '<p class="muted">No trades in the last 24 hours.</p>'; return; }
    var max = d.buckets.reduce(function (m, b) { return Math.max(m, b.buyUsd, b.sellUsd); }, 1);
    host.innerHTML = '<div class="flow-rows">' + d.buckets.map(function (b) {
      var win = !b.from ? 'no trades' : b.full ? 'last ' + span(b.to - b.from) : 'all of the last 24 hours';
      return '<div class="flow-row"><div class="flow-lbl"><b>' + TT.esc(b.label) + '</b><small>' + win + ', ' + b.buyers + ' buyers, ' + b.sellers + ' sellers</small></div>' +
        '<div class="flow-bars"><span class="fb buy"><i style="width:' + (b.buyUsd / max * 100).toFixed(1) + '%"></i><em>' + TT.usd(b.buyUsd, { compact: true }) + ' bought</em></span>' +
        '<span class="fb sell"><i style="width:' + (b.sellUsd / max * 100).toFixed(1) + '%"></i><em>' + TT.usd(b.sellUsd, { compact: true }) + ' sold</em></span></div>' +
        '<b class="flow-net ' + TT.signCls(b.netUsd) + '">' + TT.usd(b.netUsd, { compact: true, signed: true }) + '</b></div>';
    }).join('') + '</div>' +
      (d.top.length ? '<h3 class="h3-ic">Largest trades today</h3><div class="table-wrap"><table class="data"><tbody>' + d.top.map(function (t) {
        return '<tr><td class="t-left"><span class="chip ' + (t.kind === 'buy' ? 'chip-ok' : 'chip-fail') + '">' + TT.esc(t.kind) + '</span></td><td><b>' + TT.usd(t.usd, { cents: false }) + '</b></td>' +
          '<td class="t-left hide-sm"><a class="mono small" href="' + TT.url('/wallet/' + encodeURIComponent(t.wallet)) + '">' + TT.short(t.wallet) + '</a></td><td class="hide-md small muted">' + TT.esc(TT.dexName(t.dex)) + '</td>' +
          '<td class="t-left small"><a href="https://solscan.io/tx/' + encodeURIComponent(t.tx) + '\" target="_blank" rel="noopener">' + TT.ago(t.ts) + '</a></td></tr>';
      }).join('') + '</tbody></table></div>' : '') +
      (d.dexes.length ? '<p class="src">Where it trades: ' + d.dexes.map(function (x) { return TT.esc(TT.dexName(x.dex)) + ' ' + TT.pct(x.share, 0); }).join(', ') + '. Trades from CoinGecko on-chain data.</p>' : '');
  }
  function renderSupply(d) {
    var host = $('[data-supply]');
    if (!d.found) { host.innerHTML = '<p class="muted">' + TT.esc(d.why || 'No supply data.') + '</p>'; return; }
    var tot = d.total || 1, c = (d.circulating || 0) / tot, o = (d.issuedNotCirculating || 0) / tot, n = (d.notIssued || 0) / tot;
    var vsExit = d.overhangVsExit != null ? (d.exit10 && d.exit10.bound === 'above' ? 'up to ' : '') + (d.overhangVsExit < 10 ? d.overhangVsExit.toFixed(1) : Math.round(d.overhangVsExit)) + 'x' : null;
    // Coins with no split in CoinGecko's breakdown (SOL, BONK) have no number here: say so instead of "n/a n/a tokens".
    var part = function (usd, amount, toll) {
      if (usd == null && amount == null) return '<span class="muted">not reported by CoinGecko</span>';
      var v = TT.usd(usd, { compact: true });
      return (toll ? '<b class="toll">' + v + '</b>' : v) + ' <span class="muted small">' + TT.amount(amount) + ' tokens</span>';
    };
    host.innerHTML = '<div class="supbar" role="img" aria-label="Supply split"><i class="c" style="width:' + (c * 100).toFixed(1) + '%"></i><i class="o" style="width:' + (o * 100).toFixed(1) + '%"></i><i class="n" style="width:' + (n * 100).toFixed(1) + '%"></i></div>' +
      '<dl class="slip-lines sup-lines"><div><dt><i class="key c"></i>Circulating</dt><dd>' + TT.pct(d.circulatingShare, 0) + ' of total</dd></div>' +
      '<div><dt><i class="key o"></i>Issued, not circulating</dt><dd>' + part(d.overhangUsd, d.issuedNotCirculating, true) + '</dd></div>' +
      '<div><dt><i class="key n"></i>Not issued yet</dt><dd>' + part(d.notIssuedUsd, d.notIssued, false) + '</dd></div></dl>' +
      (vsExit ? '<p class="slip-note">The issued but idle supply is <b>' + vsExit + '</b> the largest sale the pools take under 10% loss' + (d.daysAt10pct != null ? ', and ' + (d.daysAt10pct < 1 ? 'under a day' : Math.round(d.daysAt10pct) + ' days') + ' of trading at a 10% share of volume' : '') + '. If it unlocks, the exit you see today is not the exit you will get.</p>' : '') +
      '<p class="src">CoinGecko supply breakdown (' + TT.esc(d.coinId) + ')' + (d.lastUpdated ? ', updated ' + TT.ago(d.lastUpdated) : '') + '.</p>';
  }
  function renderNews(d) {
    var host = $('[data-cgv]');
    if (!d.found) { host.innerHTML = '<p class="muted">' + TT.esc(d.why || 'No news.') + '</p>'; return; }
    var p = d.profile, chips = [];
    if (p) {
      if (p.rank) chips.push('rank #' + p.rank);
      if (p.watchlists) chips.push(TT.amount(p.watchlists) + ' watchlists');
      if (p.sentimentUp != null) chips.push(Math.round(p.sentimentUp * 100) + '% of votes bullish');
      if (p.athChange != null) chips.push(TT.pct(p.athChange, 0, true).replace(/<[^>]+>/g, '') + ' from the high');
      if (p.chg30d != null) chips.push('30d ' + TT.pct(p.chg30d, 1, true).replace(/<[^>]+>/g, ''));
    }
    host.innerHTML = (chips.length ? '<div class="pc-foot cg-chips">' + chips.map(function (c) { return '<span class="chip chip-dex">' + TT.esc(c) + '</span>'; }).join('') + '</div>' : '') +
      (p && p.categories.length ? '<p class="small muted">' + p.categories.map(TT.esc).join(', ') + '</p>' : '') +
      (d.items.length ? '<ul class="news">' + d.items.map(function (n) {
        var t = TT.httpUrl(n.url) ? '<a href="' + TT.esc(n.url) + '" target="_blank" rel="noopener">' + TT.esc(n.title) + '</a>' : TT.esc(n.title);
        return '<li><div class="news-h"><span class="chip chip-dex">' + TT.esc(n.kind) + '</span><span class="muted small">' + TT.esc(n.source) + ', ' + TT.ago(n.ts) + '</span></div><p class="news-t">' + t + '</p>' +
          '<p class="small">Price 24h later: ' + (n.after24h == null ? '<span class="muted">not yet</span>' : '<b class="' + TT.signCls(n.after24h) + '">' + TT.pct(n.after24h, 1, true) + '</b>') +
          ', since then: ' + (n.sinceThen == null ? '<span class="muted">n/a</span>' : '<b class="' + TT.signCls(n.sinceThen) + '">' + TT.pct(n.sinceThen, 1, true) + '</b>') + '</p></li>';
      }).join('') + '</ul>' : '<p class="muted">No news or insights on CoinGecko for this coin.</p>');
  }
  /* ---------- Token scan (app/Scan.php) ---------- */
  function renderScan(s) {
    var host = $('[data-scan]');
    if (!s || !s.found) { host.innerHTML = '<p class="muted">No scan for this token.</p>'; return; }
    $('[data-scan-when]').textContent = 'Scanned ' + TT.ago(s.updated);
    var esc = TT.esc, yes = function (v, good, bad) { return v == null ? '<span class="muted">unknown</span>' : (v ? '<b class="up">' + good + '</b>' : '<b class="down">' + bad + '</b>'); };
    var row = function (k, v) { return '<div><dt>' + k + '</dt><dd>' + v + '</dd></div>'; };
    var pc = function (v) { return v == null ? '<span class="muted">n/a</span>' : (v >= 10 ? v.toFixed(1) : String(Math.round(v * 100) / 100)) + '%'; };
    var cards = [];
    var age = function (ts) {
      var h = (Date.now() / 1000 - ts) / 3600;
      return h < 1 ? Math.max(1, Math.round(h * 60)) + ' min' : h < 48 ? Math.round(h) + ' hours' : h < 24 * 365 ? Math.round(h / 24) + ' days' : (h / 24 / 365).toFixed(1) + ' years';
    };

    var ln = s.launch, mv = [];
    [['m5', '5m'], ['h1', '1h'], ['h24', '24h']].forEach(function (k) {
      var v = s.change[k[0]];
      if (v != null) mv.push('<span class="nowrap">' + k[1] + ' <b class="' + TT.signCls(v) + '">' + TT.pct(v, Math.abs(v) < 0.1 ? 1 : 0, true) + '</b></span>');
    });
    var ath = s.ath, athTxt = '<span class="muted">n/a</span>';
    if (ath) athTxt = (ath.source === 'CoinGecko' ? TT.price(ath.priceUsd) : TT.usd(ath.mcapUsd, { compact: true })) + ' <span class="muted small">' + (ath.fromAth > -0.005 ? 'now' : TT.pct(ath.fromAth, 1) + ', ' + TT.ago(ath.at)) + '</span>';
    cards.push('<div class="scan-card"><h3>Launch and market</h3><dl class="scan-dl">' +
      (ln.pad ? row('Launchpad', esc(ln.pad) + (ln.graduated ? ' to ' + esc(ln.migratedTo || 'a DEX') : (ln.progress != null ? ', ' + Math.round(ln.progress) + '% to graduation' : ''))) : '') +
      (ln.createdAt ? row('Age', age(ln.createdAt)) : '') +
      (s.trendingRank ? row('Trending', '#' + s.trendingRank + ' on GeckoTerminal, 1h') : '') +
      row('Price', TT.price(s.priceUsd)) +
      (mv.length ? row('Moves', '<span class="scan-moves small">' + mv.join('') + '</span>') : '') +
      row(s.isFdv ? 'FDV' : 'Market cap', TT.usd(s.mcapUsd, { compact: true })) +
      row(ath && ath.source === 'CoinGecko' ? 'All-time high price' : 'All-time high', athTxt) +
      row('Buys and sells, 1h', '<span class="up">' + TT.num(s.trades.h1.buys) + '</span> / <span class="down">' + TT.num(s.trades.h1.sells) + '</span>, ' + TT.usd(s.trades.h1.volumeUsd, { compact: true })) +
      '</dl></div>');

    var sec = s.security, b = s.buyers, safe = [];
    safe.push(row('Can more tokens be made?', yes(sec.mintOff, 'No, good', 'Yes, your share can shrink')));
    safe.push(row('Can your tokens be frozen?', yes(sec.freezeOff, 'No, good', 'Yes, by the creator')));
    safe.push(row('Can you sell it? (trap check)', sec.honeypot === 'unknown' ? '<span class="muted">not checked for this token</span>' : yes(sec.honeypot === 'no', 'Yes, selling works', 'Looks like a trap')));
    if (sec.lpLockedPct != null) safe.push(row('Pool money locked', pc(sec.lpLockedPct)));
    if (sec.gtScore != null) safe.push(row('Trust score (GeckoTerminal)', '<b class="' + (sec.gtScore >= 70 ? 'up' : sec.gtScore >= 40 ? '' : 'down') + '">' + sec.gtScore + '</b>/100' + (sec.gtVerified ? ', verified' : '')));
    sec.extensions.forEach(function (x) { safe.push(row('Token-2022', '<b class="down">' + esc(x) + '</b>')); });
    if (b && b.bundled.wallets) safe.push(row('Bundled at launch', b.bundled.wallets + ' wallet' + (b.bundled.wallets === 1 ? '' : 's') + ', <b class="' + (b.bundled.pct >= 10 ? 'down' : '') + '">' + pc(b.bundled.pct) + '</b> of supply'));
    cards.push('<div class="scan-card"><h3>Safety checks</h3><dl class="scan-dl">' + safe.join('') + '</dl></div>');

    var d = s.dev;
    if (d) {
      var what = { out: 'sold it all', part: 'sold part', hold: 'still holds', add: 'bought more' };
      cards.push('<div class="scan-card"><h3>Developer</h3><dl class="scan-dl">' +
        row('Wallet', '<a href="' + TT.url('/wallet/' + encodeURIComponent(d.address)) + '" class="mono" title="Open this wallet">' + esc(TT.short(d.address)) + '</a>') +
        row('Holds now', pc(d.holdingPct)) +
        (d.sol != null ? row('SOL in wallet', d.sol >= 1 ? d.sol.toFixed(2) : String(Math.round(d.sol * 10000) / 10000)) : '') +
        (d.boughtPct != null ? row('At launch', 'bought ' + pc(d.boughtPct) + ', ' + what[d.status]) : '') +
        '</dl></div>');
    }

    var h = s.holders;
    if (h.top.length) {
      var max = Math.max.apply(null, h.top.map(function (x) { return x.pct; }));
      cards.push('<div class="scan-card"><h3>Top 10 holders <span class="muted small">' + (h.count ? TT.num(h.count) + ' holders' : '') + '</span></h3>' +
        '<p class="scan-big"><b class="' + (h.top10PeoplePct > 30 ? 'down' : '') + '">' + pc(h.top10PeoplePct) + '</b> <span class="muted small">of supply, pools and exchanges left out</span></p>' +
        '<ol class="scan-bars">' + h.top.map(function (x) {
          return '<li><a href="' + TT.url('/wallet/' + encodeURIComponent(x.address)) + '" class="mono small" title="Open this wallet">' + esc(TT.short(x.address)) + '</a><span class="rbar"><i style="width:' + Math.max(2, x.pct / max * 100).toFixed(1) + '%"></i></span><b class="small">' + pc(x.pct) + '</b></li>';
        }).join('') + '</ol>' +
        (h.labelledPct > 0 ? '<p class="small muted">Pools and exchanges hold ' + pc(h.labelledPct) + ' more.</p>' : '') +
        (h.source === 'traders' ? '<p class="small muted">Too new for CoinGecko\'s holder list: these are the wallets that traded it, ranked by what they hold now. A holder that never traded is not counted.</p>' : '') +
        (h.fresh ? '<p class="small">Fresh wallets in the top 10: <b>' + h.fresh.day + '</b> under 1 day, <b>' + h.fresh.week + '</b> under 7 days.</p>' : '') +
        '</div>');
    }

    if (b) {
      var lab = { hold: 'still holds', add: 'bought more', part: 'sold part', out: 'sold all' };
      cards.push('<div class="scan-card scan-wide"><h3>First ' + b.n + ' buyers <span class="muted small">first ' + b.minutes + ' minute' + (b.minutes === 1 ? '' : 's') + ' of trading</span></h3>' +
        '<p class="scan-big">Bought <b>' + pc(b.boughtPct) + '</b> of supply, hold <b class="' + (b.nowPct > 20 ? 'down' : '') + '">' + pc(b.nowPct) + '</b> now</p>' +
        '<div class="dotgrid">' +
        b.dots.map(function (x, i) {
          var t = 'Buyer ' + (i + 1) + ': ' + lab[x.s] + (x.sniper ? ', sniper' : '') + '. Wallet ' + TT.short(x.w) + ', open its audit';
          return '<a class="bdot bdot-' + x.s + (x.sniper ? ' bdot-sniper' : '') + '" href="' + TT.url('/wallet/' + x.w) + '" title="' + esc(t) + '" aria-label="' + esc(t) + '"></a>';
        }).join('') + '</div>' +
        '<p class="bdot-key small"><span><i class="bdot bdot-hold"></i>still hold ' + b.hold + '</span><span><i class="bdot bdot-add"></i>bought more ' + b.added + '</span><span><i class="bdot bdot-part"></i>sold part ' + b.soldPart + '</span><span><i class="bdot bdot-out"></i>sold all ' + b.soldAll + '</span><span><i class="bdot bdot-out bdot-sniper"></i>outlined: sniper (' + b.snipers + ')</span><span>Tap a square to open that wallet.</span></p>' +
        '</div>');
    }

    var tr = s.traders, so = s.socials, socials = [];
    [['x', 'X'], ['telegram', 'Telegram'], ['website', 'Website'], ['discord', 'Discord']].forEach(function (k) {
      var u = TT.httpUrl(so[k[0]]);
      socials.push(u ? '<a href="' + esc(u) + '" target="_blank" rel="noopener nofollow">' + k[1] + '</a>' : '<span class="muted">no ' + k[1] + '</span>');
    });
    var links = [];
    if (s.mainPool) links.push('<a href="https://www.geckoterminal.com/solana/pools/' + esc(s.mainPool) + '" target="_blank" rel="noopener">GeckoTerminal chart</a>');
    if (s.coingeckoId) links.push('<a href="https://www.coingecko.com/en/coins/' + esc(s.coingeckoId) + '" target="_blank" rel="noopener">CoinGecko</a>');
    links.push('<a href="https://x.com/search?q=' + esc(s.mint) + '&amp;f=live" target="_blank" rel="noopener">Search the address on X</a>');
    links.push('<a href="https://app.bubblemaps.io/sol/token/' + esc(s.mint) + '" target="_blank" rel="noopener">Bubblemaps</a>');
    links.push('<a href="https://rugcheck.xyz/tokens/' + esc(s.mint) + '" target="_blank" rel="noopener">RugCheck</a>');
    cards.push('<div class="scan-card scan-wide"><h3>Traders, socials, links</h3>' +
      (tr ? '<p class="small">Top ' + tr.n + ' traders by profit: best <b class="up">' + TT.usd(tr.bestUsd, { signed: true, compact: true }) + '</b>, took out ' + TT.usd(tr.realizedUsd, { compact: true }) + ', ' + tr.holding + ' still holding.</p>' : '') +
      '<p class="scan-links small">' + socials.join('') + '</p><p class="scan-links small">' + links.join('') + '</p></div>');

    host.innerHTML = '<div class="scan-grid">' + cards.join('') + '</div>' +
      (s.notes.length ? '<p class="small muted">Not available right now: ' + esc(s.notes.join('; ')) + '</p>' : '') +
      '<p class="small muted">Holder and buyer balances read on Solana now. Measurements, not advice.</p>';
  }

  function lazyIntel() {
    var R = { holdertrend: renderHolderTrend, flow: renderFlow, supply: renderSupply, news: renderNews, recovery: renderRecovery, scan: renderScan };
    var HOST = { holdertrend: '[data-htrend]', flow: '[data-flow]', supply: '[data-supply]', news: '[data-cgv]', recovery: '[data-rec]', scan: '[data-scan]' };
    function go(k) {
      TT.api('/api/token/' + MINT + '/' + k, { timeout: 90000 }).then(R[k]).catch(function (e) { $(HOST[k]).innerHTML = '<p class="err small">' + TT.esc(e.message) + '</p>'; });
    }
    var els = $$('[data-lazy]');
    if (!('IntersectionObserver' in window)) { els.forEach(function (el) { go(el.getAttribute('data-lazy')); }); return; }
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (en) { if (en.isIntersecting) { io.unobserve(en.target); go(en.target.getAttribute('data-lazy')); } });
    }, { rootMargin: '400px 0px' });
    els.forEach(function (el) { io.observe(el); });
  }

  /* ---------- Load ---------- */
  function load() {
    TT.api('/api/token/' + MINT).then(function (ov) {
      S.ov = ov;
      renderOverview(ov);
      // The quotes can arrive before the token's name: the receipt then said "the token", so it is written again.
      if (S.tolls && !S.tolls.na) renderSlip(true);
    }).catch(function (e) {
      $('[data-flags]').innerHTML = '<li>' + TT.errorBox(e.message, load) + '</li>';
    });
    TT.api('/api/token/' + MINT + '/tolls').then(renderTolls).catch(function (e) {
      $('[data-slip]').innerHTML = TT.errorBox(e.message, function () { location.reload(); });
      $('[data-rt-body]').innerHTML = '<tr><td colspan="6" class="t-left err">' + TT.esc(e.message) + '</td></tr>';
    });
    TT.api('/api/token/' + MINT + '/chart').then(renderChart).catch(function (e) {
      $('[data-price-chart]').innerHTML = '<p class="err small">' + TT.esc(e.message) + '</p>';
    });
    TT.api('/api/token/' + MINT + '/holders').then(renderHolders).catch(function (e) {
      $('[data-whales]').innerHTML = '<p class="err small">' + TT.esc(e.message) + '</p>';
      $('[data-traders]').innerHTML = '';
    });
    TT.api('/api/token/' + MINT + '/hedge').then(renderHedge).catch(function (e) {
      $('[data-hedge]').innerHTML = '<p class="err small">' + TT.esc(e.message) + '</p>';
    });
    TT.api('/api/token/' + MINT + '/bots').then(renderBots).catch(function (e) {
      $('[data-bots]').innerHTML = TT.errorBox(e.message);
    });
    TT.api('/api/token/' + MINT + '/cex', { timeout: 90000 }).then(renderCex).catch(function (e) {
      $('[data-cex]').innerHTML = '<p class="err small">' + TT.esc(e.message) + '</p>';
    });
    TT.api('/api/token/' + MINT + '/slippage').then(function (a) { S.slipAdv = a; updateSlipHint(); }).catch(function () { /* the toll-based hint stays */ });
  }

  $$('[data-sizes] [data-size]').forEach(function (b) {
    b.addEventListener('click', function () {
      S.size = +b.getAttribute('data-size');
      $$('[data-sizes] [data-size]').forEach(function (x) { x.setAttribute('aria-checked', x === b ? 'true' : 'false'); });
      renderSlip();
      renderVerdict();
    });
  });
  $$('[data-sizer] input, [data-sizer] select').forEach(function (i) { i.addEventListener('input', sizer); i.addEventListener('change', sizer); });
  var sh = $('[data-share]');
  if (sh) sh.addEventListener('click', share);
  document.addEventListener('tt:wallet', function () { if (S.quote) renderQuote(S.quote); });
  document.addEventListener('tt:theme', function () { if (S.chart) renderChart(S.chart); if (S.tolls && S.tolls.exitPoints) TT.curveChart($('[data-exit-chart]'), S.tolls.exitPoints, [0.01, 0.03, 0.1]); });
  var resizeT;
  window.addEventListener('resize', function () {
    clearTimeout(resizeT);
    resizeT = setTimeout(function () { if (S.chart) renderChart(S.chart); if (S.tolls && S.tolls.exitPoints) TT.curveChart($('[data-exit-chart]'), S.tolls.exitPoints, [0.01, 0.03, 0.1]); }, 200);
  });
  tradeForm();
  try {
    var prefs = JSON.parse(localStorage.getItem('tt-prefs') || '{}');
    if (prefs.slip > 0) $('[data-trade] [data-in="slip"]').value = prefs.slip;
    if (prefs.protect) $('[data-trade] [data-in="protect"]').checked = true;
  } catch (e) { /* no saved settings */ }
  var pBox = $('[data-trade] [data-in="protect"]');
  if (pBox) {
    pBox.addEventListener('change', function () {
      try { var pr = JSON.parse(localStorage.getItem('tt-prefs') || '{}'); pr.protect = pBox.checked; localStorage.setItem('tt-prefs', JSON.stringify(pr)); } catch (e) { /* storage full */ }
      protectNote();
    });
    TT.api('/api/prices?m=' + TT.MINT_SOL, { quiet: true }).then(function (d) { S.solUsd = d.prices[TT.MINT_SOL]; protectNote(); }).catch(function () {});
  }
  lazyIntel();
  var ldf = $('[data-ladder]');
  if (ldf) ldf.addEventListener('submit', ladder);
  document.addEventListener('tt:wallet', openOrders);
  openOrders();
  var uf = $('[data-unwind]');
  if (uf) uf.addEventListener('submit', unwind);
  $$('[data-plan-side] [data-ps]').forEach(function (b) {
    b.addEventListener('click', function () {
      S.planSide = b.getAttribute('data-ps');
      $$('[data-plan-side] [data-ps]').forEach(function (x) { x.setAttribute('aria-checked', x === b ? 'true' : 'false'); });
      var buy = S.planSide === 'buy';
      $('[data-plan-label]').textContent = buy ? 'Position to buy (USD)' : 'Position to sell (USD)';
      $('[data-plan-loss]').textContent = buy ? 'Largest cost over market per tranche (%)' : 'Largest loss per tranche (%)';
      $('[data-unwind-btn]').textContent = buy ? 'Plan the entry' : 'Plan the exit';
      $('[data-unwind-out]').innerHTML = '<p class="muted">' + (buy ? 'Enter a size to compare buying it all now with buying in tranches that each stay under your cost limit.' : 'Enter a position size to compare selling it all now with selling it in tranches that each stay under your loss limit.') + '</p>';
    });
  });
  var bt = $('[data-bt]');
  if (bt) bt.addEventListener('submit', backtest);
  var wa = $('[data-watch-add]');
  if (wa) wa.addEventListener('click', watchAdd);
  var ta = $('[data-toll-alert]');
  if (ta) ta.addEventListener('submit', tollAlert);
  load();

  /* On a phone the advanced tools fold to their headings, so the answer, the scan, the cost and the trade come first;
     Show opens one in place, and a link or a chip that points into a folded tool opens it. */
  $$('section.fold').forEach(function (sec) {
    var head = $('.panel-head', sec);
    if (!head) return;
    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'btn btn-line btn-sm fold-btn';
    btn.textContent = 'Show';
    btn.setAttribute('aria-expanded', 'false');
    head.appendChild(btn);
    btn.addEventListener('click', function () {
      var open = sec.classList.toggle('open');
      btn.textContent = open ? 'Hide' : 'Show';
      btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
  });
  function openFold(id) {
    var s = id && document.getElementById(id);
    if (s && s.classList.contains('fold') && !s.classList.contains('open')) { var fb = $('.fold-btn', s); if (fb) fb.click(); }
  }
  document.addEventListener('click', function (e) {
    var a = e.target.closest('a[href^="#"]');
    if (a) openFold(a.getAttribute('href').slice(1));
  });
  if (location.hash) openFold(location.hash.slice(1));

  /* The "On this page" row: the chip of the section on screen is marked and kept in view, so a long page has a place. */
  (function () {
    var nav = $('.toc.jump');
    if (!nav || !window.IntersectionObserver) return;
    var links = $$('a', nav), map = {};
    links.forEach(function (a) { var s = document.getElementById(a.getAttribute('href').slice(1)); if (s) map[s.id] = a; });
    var calm = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
    var obs = new IntersectionObserver(function (es) {
      es.forEach(function (e) {
        var a = e.isIntersecting && map[e.target.id];
        if (!a || a.getAttribute('aria-current')) return;
        links.forEach(function (x) { x.removeAttribute('aria-current'); });
        a.setAttribute('aria-current', 'true');
        nav.scrollTo({ left: Math.max(0, a.offsetLeft - 16), behavior: calm ? 'auto' : 'smooth' });
      });
    }, { rootMargin: '-130px 0px -60% 0px' });
    Object.keys(map).forEach(function (id) { obs.observe(document.getElementById(id)); });
  })();
})();
