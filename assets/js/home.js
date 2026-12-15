/* Home: the live toll board, the dearest round trip as a slip, and one live number per desk. */
(function () {
  'use strict';
  var TT = window.TT, $ = TT.$;
  var prev = {};

  /* The straight answer: token and amount in, one card in everyday words out. */
  var askForm = $('[data-ask]'), askIn = askForm ? $('[data-in="q"]', askForm) : null, picker = null;
  // The question being asked right now. Editing the amount and tapping the button fires both "change" and "submit":
  // the same question twice is asked once, so it never spends two of the visitor's quotes.
  var asking = null;
  function ask(e) {
    if (e) e.preventDefault();
    if (picker) picker.close();
    var out = $('[data-ask-out]'), btn = $('[data-ask-btn]');
    var q = askIn.dataset.mint || askIn.value.trim(), usd = parseFloat($('[data-in="usd"]', askForm).value);
    if (!q) { out.innerHTML = '<p class="muted">Type a token first, for example SOL.</p>'; return; }
    if (!(usd >= 1) || usd > 1000000) { out.innerHTML = '<p class="muted">Enter an amount from $1 to $1,000,000.</p>'; return; }
    var key = q + '|' + usd;
    if (asking === key) return;
    asking = key;
    TT.$$('[data-usd]').forEach(function (b) { b.setAttribute('aria-pressed', +b.getAttribute('data-usd') === usd ? 'true' : 'false'); });
    btn.setAttribute('aria-busy', 'true');
    out.innerHTML = '<p class="loading-note" data-ask-note>Asking the market what it really costs.</p><div class="skel-lines"><i></i><i></i><i></i></div>';
    // A first look at a token asks Jupiter for about twenty live quotes; say so instead of spinning in silence.
    var note = function (t) { var n = $('[data-ask-note]', out); if (n) n.textContent = t; };
    var slow = [
      setTimeout(function () { note('Still asking: every number is a live Jupiter quote, about twenty of them the first time a token is checked.'); }, 5000),
      setTimeout(function () { note('Almost there. Jupiter gives this server a set number of quotes each minute, shared by everyone; when they run out, the answer waits for the next minute.'); }, 15000),
    ];
    TT.api('/api/answer?q=' + encodeURIComponent(q) + '&usd=' + usd, { timeout: 75000 }).then(function (d) {
      if (asking !== key) return; // a newer question took its place
      out.innerHTML = TT.answerHtml(d, { detail: true });
      TT.print(out);
    }).catch(function (err) {
      if (asking !== key) return;
      // A name that matches no token: asking again would only repeat it, so the field is opened for a fix instead.
      if (/no solana token matches/i.test(err.message)) {
        out.innerHTML = '<div class="errbox"><p class="err">' + TT.esc(err.message) + '</p><p class="muted">Check the spelling, or paste the token address.</p></div>';
        askIn.focus();
        askIn.select();
        return;
      }
      out.innerHTML = TT.errorBox(err.message, ask);
    }).finally(function () {
      slow.forEach(clearTimeout);
      if (asking !== key) return;
      asking = null;
      btn.removeAttribute('aria-busy');
    });
  }
  if (askForm) {
    picker = TT.tokenPicker(askIn, function (t) { askIn.dataset.mint = t.mint; ask(); });
    askIn.addEventListener('input', function () { delete askIn.dataset.mint; });
    askForm.addEventListener('submit', ask);
    $('[data-in="usd"]', askForm).addEventListener('change', ask);
    TT.$$('[data-usd]').forEach(function (b) {
      b.addEventListener('click', function () { $('[data-in="usd"]', askForm).value = b.getAttribute('data-usd'); ask(); });
    });
    ask();
  }

  function cell(v) {
    if (v == null) return '<td class="rate"><span class="muted" title="Jupiter found no full round trip at this size">no route</span></td>';
    var w = Math.min(1, v / 0.1);
    return '<td class="rate' + (v >= 0.03 ? ' r-hi' : '') + '"><span class="rate-cell">' + TT.tollPct(v) +
      '<span class="rate-bar" aria-hidden="true"><i style="transform:scaleX(' + w.toFixed(3) + ')"></i></span></span></td>';
  }

  function renderBoard(d) {
    var body = $('[data-board-body]');
    var rows = (d.rows || []).slice().sort(function (a, b) {
      if (a.kind !== b.kind) return a.kind === 'major' ? -1 : 1;
      return (a.tolls['1000'] == null ? 9 : a.tolls['1000']) - (b.tolls['1000'] == null ? 9 : b.tolls['1000']);
    });
    var dup = TT.sameNames(rows);
    body.innerHTML = rows.map(function (r, i) {
      var rt = r.tolls['1000'];
      var be = rt == null ? null : 1 / (1 - rt) - 1;
      var key = r.mint;
      var changed = prev[key] != null && rt != null && Math.abs(prev[key] - rt) > 0.0005;
      prev[key] = rt;
      return '<tr data-href="' + TT.url('/token/' + r.mint) + '"' + (changed ? ' class="flash"' : '') + '>' +
        '<td class="t-left"><a class="tokcell" href="' + TT.url('/token/' + r.mint) + '">' +
        TT.logo(r.mint, r.symbol, r.image, 26) +
        '<span><b>' + TT.esc(r.symbol) + '</b>' + (r.kind === 'trending' ? '<span class="tag">trending</span>' : '') +
        '<small>' + TT.esc(r.name) + '</small>' + dup[i] + '</span></a></td>' +
        cell(r.tolls['100']) + cell(r.tolls['1000']) + cell(r.tolls['10000']) +
        '<td class="hide-sm">' + (be == null ? TT.why('no route', 'Jupiter found no full $1,000 round trip, so there is no break-even to show') : '+' + TT.pct(be, 2)) + '</td></tr>';
    }).join('');
    TT.$$('tr[data-href]', body).forEach(function (tr) {
      tr.addEventListener('click', function (e) { if (!e.target.closest('a')) location.href = tr.getAttribute('data-href'); });
    });
    renderSlip(d);
  }

  function renderSlip(d) {
    var host = $('[data-hero-slip] .slip');
    var dear = null;
    (d.rows || []).forEach(function (r) {
      var v = r.tolls['1000'];
      if (v != null && (!dear || v > dear.tolls['1000'])) dear = r;
    });
    if (!dear) { host.innerHTML = '<p class="muted">No full round trip on the board right now.</p>'; return; }
    var v = dear.tolls['1000'], back = 1000 * (1 - v);
    var cheap = d.cheapest;
    host.innerHTML =
      '<p class="slip-kicker">Dearest round trip on the board right now</p>' +
      '<p class="slip-title">Buy $1,000 of ' + TT.esc(dear.symbol) + ', sell it straight back</p>' +
      '<dl class="slip-lines">' +
      '<div><dt>You pay</dt><dd>$1,000.00</dd></div>' +
      '<div><dt>You get back</dt><dd>' + TT.usd(back) + '</dd></div>' +
      '<div><dt>Price must rise to break even</dt><dd>+' + TT.pct(1 / (1 - v) - 1, 2) + '</dd></div>' +
      '</dl>' +
      '<div class="slip-total"><span>Toll</span><b>' + TT.usd(1000 - back) + '<small>' + TT.pct(v, 2) + '</small></b></div>' +
      (cheap ? '<p class="slip-note">The same trade in ' + TT.esc(cheap.symbol) + ' costs ' + TT.pctSmart(cheap.v) + '. Quoted by Jupiter ' + TT.ago(d.updated) + '.</p>' : '') +
      '<p class="slip-note"><a href="' + TT.url('/token/' + dear.mint) + '">See every size for ' + TT.esc(dear.symbol) + '</a></p>';
    TT.print(host);
  }

  function loadBoard() {
    var st = $('[data-board-status]');
    TT.status(st, 'loading', 'Asking Jupiter for live quotes on 16 tokens at 3 sizes');
    TT.api('/api/board').then(function (d) {
      renderBoard(d);
      signFromBoard(d);
      var age = Date.now() / 1000 - d.updated;
      TT.status(st, age > 600 ? 'stale' : 'live', 'Quoted ' + TT.ago(d.updated) + ' by Jupiter');
    }).catch(function (e) {
      TT.status(st, 'error', 'Could not load the board');
      $('[data-board-body]').innerHTML = '<tr><td colspan="5" class="t-left">' + TT.errorBox(e.message, loadBoard) + '</td></tr>';
    });
  }

  /* The sign band: one live figure per desk, each linking to it. */
  function sign(key, html) { var el = $('[data-stat="' + key + '"]'); if (el) el.innerHTML = html; }
  function signFromBoard(d) {
    var dear = null;
    (d.rows || []).forEach(function (r) { var v = r.tolls['1000']; if (v != null && (!dear || v > dear.v)) dear = { r: r, v: v }; });
    if (dear) sign('toll', '<a href="' + TT.url('/token/' + dear.r.mint) + '">' + TT.pct(dear.v, 1) + '<small>' + TT.esc(dear.r.symbol) + ', $' + (1000 * dear.v).toFixed(2) + ' lost on $1,000</small></a>');
  }
  function loadSigns() {
    TT.api('/api/treasury').then(function (d) {
      var worst = null;
      d.stables.forEach(function (x) { var v = x.exits['1000000']; if (v != null && (!worst || v > worst.v)) worst = { s: x.symbol, v: v }; });
      sign('stable', worst ? '<a href="' + TT.url('/treasury') + '">' + TT.pct(worst.v, 1) + '<small>selling $1M of ' + TT.esc(worst.s) + ' into USDC</small></a>' : '<a href="' + TT.url('/treasury') + '">Open the desk</a>');
    }).catch(function () { sign('stable', '<a href="' + TT.url('/treasury') + '">Open the desk</a>'); });
    TT.api('/api/funding').then(function (d) {
      var sol = (d.coins || []).filter(function (c) { return c.id === 'solana'; })[0];
      sign('funding', sol ? '<a href="' + TT.url('/funding') + '">' + TT.pct(sol.aprWeighted, 1, true) + '<small>a year, across ' + sol.venues.length + ' venues</small></a>' : '<a href="' + TT.url('/funding') + '">Open the desk</a>');
    }).catch(function () { sign('funding', '<a href="' + TT.url('/funding') + '">Open the desk</a>'); });
    TT.api('/api/stocks').then(function (d) {
      var best = null;
      (d.assets || []).forEach(function (a) {
        a.tokens.forEach(function (t) {
          if (t.premium == null || !t.execUsd || t.thin || t.unreliable) return;
          if (!best || Math.abs(t.premium) > Math.abs(best.premium)) best = t;
        });
      });
      sign('stocks', best ? '<a href="' + TT.url('/stocks') + '">' + TT.pct(best.premium, 1, true) + '<small>' + TT.esc(best.symbol) + ' against its fair value</small></a>' : '<a href="' + TT.url('/stocks') + '">Open the desk</a>');
    }).catch(function () { sign('stocks', '<a href="' + TT.url('/stocks') + '">Open the desk</a>'); });
  }

  loadBoard();
  loadSigns();
  setInterval(function () { if (!document.hidden) { loadBoard(); loadSigns(); } }, 300000);
})();
