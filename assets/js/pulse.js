/* Pulse: live launch feed (new pairs, final stretch, migrated) and the market strip. */
(function () {
  'use strict';
  var TT = window.TT, $ = TT.$, $$ = TT.$$;
  var COLS = { new: 30000, stretch: 45000, migrated: 60000 };
  var S = { data: {}, seen: {}, live: true, lastTap: Date.now(), timers: {}, col: 'new', tolls: {} };
  var IDLE_MS = 10 * 60 * 1000;

  function age(ts) {
    var s = Math.max(0, Math.round(Date.now() / 1000 - ts));
    if (s < 60) return s + 's';
    if (s < 3600) return Math.floor(s / 60) + 'm';
    if (s < 86400) return Math.floor(s / 3600) + 'h ' + Math.floor((s % 3600) / 60) + 'm';
    return Math.floor(s / 86400) + 'd';
  }
  function n(v, one, many) { return v + ' ' + (v === 1 ? one : many); }
  function depthChip(r) {
    if (r == null) return '<span class="chip" data-tip="Exit depth needs a market value, and this token has none yet">depth unknown</span>';
    var cls = r < 0.03 ? 'chip-fail' : r < 0.1 ? 'chip-watch' : 'chip-ok';
    return '<span class="chip ' + cls + '" title="The SOL or USDC side of the pool as a share of market cap">exit depth ' + (r >= 1 ? '100%+' : (r * 100).toFixed(r < 0.1 ? 1 : 0) + '%') + '</span>';
  }
  function filters() {
    return { pad: $('[data-f="pad"]').value, liq: +$('[data-f="liq"]').value, thin: $('[data-f="thin"]').checked };
  }
  function pass(c, f, col) {
    // Migrated cards carry the DEX they landed on, not the launchpad they came from, so that filter skips them.
    if (f.pad && col !== 'migrated' && c.dex !== f.pad) return false;
    if ((c.liquidityUsd || 0) < f.liq) return false;
    if (f.thin && (c.depthRatio == null || c.depthRatio < 0.1)) return false;
    return true;
  }
  function card(c, col) {
    var tot = c.buys1h + c.sells1h, bp = tot ? c.buys1h / tot * 100 : 50;
    var grad = c.graduation != null && col !== 'migrated'
      ? '<div class="grad" title="Bonding curve progress"><div class="grad-bar"><i style="width:' + Math.min(100, c.graduation).toFixed(1) + '%"></i></div><span>' + c.graduation.toFixed(c.graduation < 10 ? 1 : 0) + '% to graduation</span></div>'
      : col === 'migrated' && c.completedAt ? '<div class="grad done"><span>Graduated ' + age(c.completedAt) + ' ago to ' + TT.esc(c.dexName) + '</span></div>' : '';
    var t = S.tolls[c.mint];
    return '<article class="pcard' + (S.seen[col + c.mint] ? '' : ' fresh') + '" data-m="' + c.mint + '">' +
      '<div class="pc-top"><a class="tokcell" href="' + TT.url('/token/' + c.mint) + '">' + TT.logo(c.mint, c.symbol, c.image, 34) +
      '<span><b>' + TT.esc(c.symbol) + '</b><small>' + TT.esc(c.name) + '</small></span></a>' +
      '<span class="pc-age" title="Pool opened ' + TT.esc(TT.when(c.created)) + '">' + age(c.created) + '</span></div>' +
      // Plain labels, each with its meaning on hover or tap (no MC, Liq or Vol shorthand).
      '<dl class="pc-stats"><div><dt data-tip="Market value: the price times all the tokens on the market">Value</dt><dd>' + TT.usd(c.mcapUsd, { compact: true }) + '</dd></div>' +
      '<div><dt data-tip="Liquidity: the money in its pools that buyers and sellers trade against">In pools</dt><dd>' + TT.usd(c.liquidityUsd, { compact: true }) + '</dd></div>' +
      '<div><dt data-tip="Money traded in the last hour">Traded 1h</dt><dd>' + TT.usd(c.vol1h, { compact: true }) + '</dd></div>' +
      '<div><dt data-tip="Price change in the last 5 minutes">5 min</dt><dd class="' + TT.signCls(c.chg5m) + '">' + (c.chg5m == null ? TT.why('no trades') : TT.pct(c.chg5m, 0, true)) + '</dd></div></dl>' +
      '<div class="flowbar" title="Buys and sells in the last hour"><i style="width:' + bp.toFixed(0) + '%"></i></div>' +
      '<p class="pc-flow"><span class="up">' + n(c.buys1h, 'buy', 'buys') + '</span> <span class="muted">' + n(c.buyers1h, 'buyer', 'buyers') + '</span><span class="down">' + n(c.sells1h, 'sell', 'sells') + '</span></p>' +
      grad +
      '<div class="pc-foot">' + depthChip(c.depthRatio) + '<span class="chip chip-dex">' + TT.esc(c.curve || c.dexName) + '</span>' +
      (c.onCoinGecko ? '<span class="chip chip-ok" title="Listed on CoinGecko">CoinGecko</span>' : '') + '</div>' +
      '<div class="pc-act" data-act>' + (t ? tollHtml(t) : '<button class="btn btn-line btn-sm" type="button" data-toll>Check toll</button>') +
      '<a class="btn btn-line btn-sm" href="' + TT.url('/token/' + c.mint) + '">Full check</a></div></article>';
  }
  function tollHtml(t) {
    if (!t.found) return '<p class="small err">Not a token Solana knows.</p>';
    if (t.noSell) return '<p class="small"><b class="down">Cannot be sold back on Jupiter.</b> Do not buy.</p>';
    if (t.rt100 == null) return '<p class="small muted">Jupiter has no route for this token yet. Curves that Jupiter does not index can only be traded on the launchpad itself.</p>';
    var flags = (t.mintAuthority ? ' Mint authority on.' : '') + (t.freezeAuthority ? ' Freeze authority on.' : '');
    return '<p class="small pc-toll">Round trip <b class="toll">' + TT.tollPct(t.rt100) + '</b> at $100, <b class="toll">' + TT.tollPct(t.rt500) + '</b> at $500.' + (flags ? ' <span class="down">' + flags + '</span>' : '') + '</p>';
  }
  function render(col) {
    var d = S.data[col], host = $('[data-cards="' + col + '"]');
    if (!d) return;
    var f = filters(), list = d.cards.filter(function (c) { return pass(c, f, col); });
    $('[data-cnt="' + col + '"]').textContent = list.length;
    host.innerHTML = list.length ? list.map(function (c) { return card(c, col); }).join('') :
      '<p class="muted small pc-empty">Nothing matches the filters right now. ' + (f.liq ? 'Try a lower minimum liquidity.' : '') + '</p>';
    d.cards.forEach(function (c) { S.seen[col + c.mint] = 1; });
    $$('[data-toll]', host).forEach(function (b) { b.addEventListener('click', function () { checkToll(b); }); });
  }
  function checkToll(b) {
    var art = b.closest('[data-m]'), mint = art.getAttribute('data-m'), act = $('[data-act]', art);
    b.setAttribute('aria-busy', 'true');
    b.disabled = true;
    TT.api('/api/pulse/toll/' + mint, { timeout: 60000 }).then(function (t) {
      S.tolls[mint] = t;
      act.innerHTML = tollHtml(t) + '<a class="btn btn-line btn-sm" href="' + TT.url('/token/' + mint) + '">Full check</a>';
    }).catch(function (e) {
      b.removeAttribute('aria-busy');
      b.disabled = false;
      TT.toast(e.message, true);
    });
  }
  function load(col) {
    clearTimeout(S.timers[col]);
    return TT.api('/api/pulse/' + col, { quiet: true, timeout: 90000 }).then(function (d) {
      S.data[col] = d;
      render(col);
      $('[data-age="' + col + '"]').textContent = 'updated ' + TT.ago(d.updated);
      status();
    }).catch(function (e) {
      if (!S.data[col]) $('[data-cards="' + col + '"]').innerHTML = TT.errorBox(e.message, function () { load(col); });
    }).then(function () { schedule(col); });
  }
  function schedule(col) {
    clearTimeout(S.timers[col]);
    if (!S.live) return;
    S.timers[col] = setTimeout(function () {
      if (document.hidden) { schedule(col); return; }
      if (Date.now() - S.lastTap > IDLE_MS) { setLive(false, 'Paused after 10 minutes without a tap. Resume to keep the feed live.'); return; }
      load(col);
    }, COLS[col]);
  }
  function status(msg) {
    var st = $('[data-pulse-status]');
    if (msg) { TT.status(st, 'stale', msg); return; }
    var n = Object.keys(S.data).reduce(function (s, k) { return s + S.data[k].cards.length; }, 0);
    TT.status(st, S.live ? 'live' : 'stale', S.live ? 'Live: ' + n + ' launches tracked, refreshing every 30 to 60 seconds' : 'Paused');
  }
  function setLive(on, msg) {
    S.live = on;
    var b = $('[data-pulse-toggle]');
    b.setAttribute('aria-pressed', on ? 'false' : 'true');
    $('span', b).textContent = on ? 'Pause' : 'Resume live';
    document.body.classList.toggle('pulse-paused', !on);
    if (on) { S.lastTap = Date.now(); Object.keys(COLS).forEach(load); status(); } else { Object.keys(COLS).forEach(function (c) { clearTimeout(S.timers[c]); }); status(msg || 'Paused'); }
  }

  /* ---------- Market strip ---------- */
  function fngColor(v) { return v <= 30 ? 'var(--down)' : v <= 45 ? 'var(--watch)' : v <= 55 ? 'var(--muted)' : 'var(--up)'; }
  function market() {
    TT.api('/api/pulse/market', { quiet: true }).then(function (m) {
      var fg = m.fearGreed, hist = (m.fearGreedHistory || []).map(function (h) { return h[1]; });
      var sol = m.sol;
      $('[data-mkt] .mkt-cards').innerHTML =
        '<div class="sumcard"><span class="lbl">Fear and greed</span><b style="color:' + (fg ? fngColor(fg.value) : 'inherit') + '">' + (fg ? fg.value : 'n/a') + '</b><small>' + (fg ? TT.esc(fg.sentiment.replace('_', ' ')) : '') + (hist.length ? ' ' + TT.spark(hist) : '') + '</small></div>' +
        '<div class="sumcard"><span class="lbl">Crypto market cap</span><b>' + TT.usd(m.totalMcapUsd, { compact: true }) + '</b><small class="' + TT.signCls(m.mcapChange24h) + '">' + TT.pct(m.mcapChange24h, 1, true) + ' in 24h, BTC ' + TT.pct(m.btcDominance, 0) + ' of it</small></div>' +
        (sol ? '<div class="sumcard"><span class="lbl">' + TT.logo(TT.MINT_SOL, 'SOL', sol.image, 18) + 'SOL</span><b>' + TT.usd(sol.price) + '</b><small>1h <span class="' + TT.signCls(sol.chg1h) + '">' + TT.pct(sol.chg1h, 1, true) + '</span>, 24h <span class="' + TT.signCls(sol.chg24h) + '">' + TT.pct(sol.chg24h, 1, true) + '</span>, 7d <span class="' + TT.signCls(sol.chg7d) + '">' + TT.pct(sol.chg7d, 1, true) + '</span></small></div>' : '') +
        '<div class="sumcard"><span class="lbl">24h volume, all crypto</span><b>' + TT.usd(m.volume24h, { compact: true }) + '</b><small>CoinGecko global data</small></div>';
      $('[data-sectors]').innerHTML = (m.sectors || []).map(function (s) {
        return '<a class="sector" href="' + TT.url('/radar#sectors') + '"><span>' + TT.esc(s.name) + '</span><b class="' + TT.signCls(s.change24h) + '">' + TT.pct(s.change24h, 1, true) + '</b></a>';
      }).join('');
    }).catch(function () { $('[data-mkt] .mkt-cards').innerHTML = '<p class="muted small">Market data is not available right now.</p>'; });
  }

  /* ---------- Controls ---------- */
  $$('[data-pcol] [data-c]').forEach(function (b) {
    b.addEventListener('click', function () {
      S.col = b.getAttribute('data-c');
      $$('[data-pcol] [data-c]').forEach(function (x) { x.setAttribute('aria-checked', x === b ? 'true' : 'false'); });
      $$('[data-col]').forEach(function (c) { c.classList.toggle('on', c.getAttribute('data-col') === S.col); });
    });
  });
  $$('[data-f]').forEach(function (i) { i.addEventListener('change', function () { Object.keys(S.data).forEach(render); }); });
  $('[data-pulse-toggle]').addEventListener('click', function () { setLive(!S.live); });
  ['pointerdown', 'keydown', 'scroll'].forEach(function (ev) { document.addEventListener(ev, function () { S.lastTap = Date.now(); }, { passive: true }); });
  document.addEventListener('visibilitychange', function () { if (!document.hidden && S.live) status(); });

  market();
  Object.keys(COLS).forEach(load);
  setInterval(function () { if (!document.hidden && S.live) market(); }, 120000);
  // Ages tick between refreshes.
  setInterval(function () {
    $$('.pc-age').forEach(function (el) {
      var art = el.closest('[data-m]'), col = el.closest('[data-col]').getAttribute('data-col'), d = S.data[col];
      if (!d) return;
      var c = d.cards.filter(function (x) { return x.mint === art.getAttribute('data-m'); })[0];
      if (c) el.textContent = age(c.created);
    });
    Object.keys(S.data).forEach(function (col) { $('[data-age="' + col + '"]').textContent = 'updated ' + TT.ago(S.data[col].updated); });
  }, 5000);
})();
