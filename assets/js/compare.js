/* Compare: round trip by size for up to four tokens on one log-scale chart. */
(function () {
  'use strict';
  var TT = window.TT, $ = TT.$, $$ = TT.$$;
  var COLORS = ['#f6c330', '#61c3f9', '#f58fb0', '#4fd1c5'];
  var SIZES = [100, 500, 1000, 5000, 10000, 25000, 50000];
  var items = [];

  function setUrl() {
    var u = new URL(location.href);
    u.searchParams.set('m', items.map(function (i) { return i.mint; }).join(','));
    history.replaceState(null, '', u.toString());
  }
  function add(mint) {
    if (items.length >= 4) { TT.toast('Compare up to four tokens at a time.', true); return; }
    if (items.some(function (i) { return i.mint === mint; })) return;
    var it = { mint: mint, symbol: TT.short(mint), image: null, loading: true, color: COLORS.filter(function (c) { return !items.some(function (i) { return i.color === c; }); })[0] };
    items.push(it);
    setUrl();
    render();
    Promise.all([TT.api('/api/token/' + mint), TT.api('/api/token/' + mint + '/tolls')]).then(function (r) {
      it.symbol = r[0].token.symbol;
      it.image = r[0].token.image;
      it.rows = r[1].rows || [];
      it.exit = r[1].exit;
      it.loading = false;
      render();
    }).catch(function (e) {
      it.loading = false;
      it.error = e.message;
      render();
    });
  }
  function remove(mint) {
    items = items.filter(function (i) { return i.mint !== mint; });
    setUrl();
    render();
  }
  function rt(it, usd) {
    var r = (it.rows || []).filter(function (x) { return x.usd === usd; })[0];
    return r && r.ok ? r.roundTrip : null;
  }
  function chart() {
    var el = $('[data-cmp-chart]');
    var W = el.clientWidth || 700, H = 240, pl = 44, pr = 14, pt = 12, pb = 26;
    var ymax = 0;
    items.forEach(function (it) { SIZES.forEach(function (s) { var v = rt(it, s); if (v != null) ymax = Math.max(ymax, v); }); });
    if (!ymax) { el.innerHTML = ''; return; }
    ymax *= 1.12;
    var lx0 = Math.log10(SIZES[0]), lx1 = Math.log10(SIZES[SIZES.length - 1]);
    var X = function (s) { return pl + (Math.log10(s) - lx0) / (lx1 - lx0) * (W - pl - pr); };
    var Y = function (v) { return H - pb - v / ymax * (H - pb - pt); };
    var g = '';
    for (var k = 0; k <= 3; k++) {
      var v = ymax * k / 3, y = Y(v).toFixed(1);
      g += '<line class="grid" x1="' + pl + '" x2="' + (W - pr) + '" y1="' + y + '" y2="' + y + '"/><text class="axis" x="4" y="' + (+y + 4) + '">' + (v * 100).toFixed(v * 100 < 1 ? 2 : 1) + '%</text>';
    }
    SIZES.forEach(function (s) { g += '<text class="axis" text-anchor="middle" x="' + X(s).toFixed(1) + '" y="' + (H - 6) + '">' + TT.sizeLabel(s) + '</text>'; });
    items.forEach(function (it) {
      var pts = SIZES.map(function (s) { var v = rt(it, s); return v == null ? null : [X(s), Y(Math.max(0, v))]; }).filter(Boolean);
      if (pts.length < 2) return;
      g += '<path fill="none" stroke="' + it.color + '" stroke-width="2.2" d="' + pts.map(function (p, i) { return (i ? 'L' : 'M') + p[0].toFixed(1) + ' ' + p[1].toFixed(1); }).join('') + '"/>';
      pts.forEach(function (p) { g += '<circle r="3" fill="' + it.color + '" cx="' + p[0].toFixed(1) + '" cy="' + p[1].toFixed(1) + '"/>'; });
    });
    el.innerHTML = '<svg viewBox="0 0 ' + W + ' ' + H + '" role="img" aria-label="Round trip by size">' + g + '</svg>';
  }
  function render() {
    $('[data-cmp-chips]').innerHTML = items.map(function (it) {
      return '<span class="chip-tok"><i style="background:' + it.color + '"></i>' + TT.logo(it.mint, it.symbol, it.image, 20) + '<a href="' + TT.url('/token/' + it.mint) + '">' + TT.esc(it.symbol) + '</a>' + (it.loading ? ' <span class="muted small">quoting</span>' : '') +
        '<button type="button" class="link-btn" aria-label="Remove ' + TT.esc(it.symbol) + '" data-rm="' + it.mint + '">' + TT.X + '</button></span>';
    }).join('') || '<p class="muted">Add two or more tokens, for example JUP and BONK.</p>';
    $$('[data-rm]').forEach(function (b) { b.addEventListener('click', function () { remove(b.getAttribute('data-rm')); }); });
    $('[data-cmp-head]').innerHTML = items.length ? '<tr><th class="t-left" scope="col">Size</th>' + items.map(function (it) { return '<th scope="col"><span class="pair"><span class="series-dot" style="background:' + it.color + '" aria-hidden="true"></span>' + TT.logo(it.mint, it.symbol, it.image, 18) + TT.esc(it.symbol) + '</span></th>'; }).join('') + '</tr>' : '';
    $('[data-cmp-body]').innerHTML = items.length ? SIZES.map(function (s) {
      return '<tr><td class="t-left"><b>' + TT.usd(s, { cents: false }) + '</b></td>' + items.map(function (it) {
        if (it.loading) return '<td><i class="sk"></i></td>';
        if (it.error) return '<td class="err small">error</td>';
        return '<td class="toll">' + TT.tollPct(rt(it, s)) + '</td>';
      }).join('') + '</tr>';
    }).join('') + '<tr><td class="t-left">Largest sale under 3% loss</td>' + items.map(function (it) {
      var e = it.exit && it.exit.p3;
      return '<td>' + (e ? (e.bound === 'above' ? 'over ' : e.bound === 'below' ? 'under ' : '') + TT.usd(e.usd, { compact: true }) : '<span class="muted">n/a</span>') + '</td>';
    }).join('') + '</tr>' : '';
    chart();
  }
  TT.tokenPicker($('#cmp-q'), function (t) { add(t.mint); $('#cmp-q').value = ''; });
  $('[data-cmp-form]').addEventListener('submit', function (e) {
    e.preventDefault();
    var q = $('#cmp-q').value.trim();
    if (!q) return;
    if ($('#cmp-q').dataset.mint) { add($('#cmp-q').dataset.mint); $('#cmp-q').value = ''; return; }
    TT.api('/api/search?q=' + encodeURIComponent(q)).then(function (d) {
      if (d.type === 'token') add(d.address);
      else if (d.results && d.results.length) add(d.results[0].mint);
      else TT.toast('No Solana token matches "' + q + '".', true);
      $('#cmp-q').value = '';
    }).catch(function (err) { TT.toast(err.message, true); });
  });
  window.addEventListener('resize', function () { clearTimeout(window.__cmpT); window.__cmpT = setTimeout(chart, 200); });
  var start = new URL(location.href).searchParams.get('m');
  (start ? start.split(',') : ['JUPyiwrYJFskUPiHa7hkeR8VUtAeFoSYbKedZNsDvCN', 'DezXAZ8z7PnrnRJjz3wXBoRgixCa6xjnB7YaB1pPB263']).filter(function (m) { return /^[1-9A-HJ-NP-Za-km-z]{32,44}$/.test(m); }).slice(0, 4).forEach(add);
  render();
})();
