/* Cohort backtest: every pool in a launch window, dead ones included. */
(function () {
  'use strict';
  var TT = window.TT, $ = TT.$;
  function val(k) { return $('[data-cohort] [data-in="' + k + '"]').value; }
  function card(label, html, note) { return '<div class="sumcard"><span class="lbl">' + label + '</span><b>' + html + '</b><small>' + (note || '') + '</small></div>'; }
  function run(e) {
    if (e) e.preventDefault();
    var btn = $('[data-co-btn]'), out = $('[data-co-out]');
    // The exit must already have happened: pools launched N days ago can only be held for less than N days.
    var ageH = (+val('days')) * 24, need = (+val('entry')) + (+val('hold'));
    if (need >= ageH - 1) {
      out.innerHTML = '<p class="err">Buying after ' + val('entry') + 'h and selling ' + val('hold') + 'h later needs pools older than ' + need + ' hours. Pick launches from further back or a shorter hold.</p>';
      return;
    }
    btn.setAttribute('aria-busy', 'true');
    out.innerHTML = '<p class="loading-note">Reading every pool the launchpad created in that window, dead ones included, and replaying the rule hour by hour.</p><div class="skel-lines"><i></i><i></i><i></i><i></i><i></i></div>';
    var q = '/api/cohort?dex=' + val('dex') + '&days=' + val('days') + '&entry=' + val('entry') + '&hold=' + val('hold') + '&minVol=' + (parseFloat(val('minVol')) || 0) + '&fee=' + (parseFloat(val('fee')) || 0) + '&slip=' + (parseFloat(val('slip')) || 0);
    TT.api(q, { timeout: 180000 }).then(function (d) {
      var p = d.params, s = d.survival;
      var cards = $('[data-co-cards]');
      cards.hidden = false;
      cards.innerHTML = card('Pools launched in the window', TT.num(d.launched), p.dexName + ', ' + TT.when(d.windowStart) + ' to ' + TT.when(d.windowEnd)) +
        card('Bought by the rule', TT.num(d.traded), d.filtered + ' skipped: under $' + TT.num(p.minVol) + ' traded in ' + p.entryH + 'h' + (d.open ? '; ' + d.open + ' not at their exit yet' : '')) +
        card('Median result after costs', d.median == null ? 'n/a' : '<span class="' + TT.signCls(d.median) + '">' + TT.pct(d.median, 1, true) + '</span>', 'win rate ' + TT.pct(d.winRate, 0) + ', ' + d.dead + ' dead at exit') +
        card('Still trading after 1, 3, 7 days', [s['24'], s['72'], s['168']].map(function (x) { return x == null ? 'n/a' : TT.pct(x, 0); }).join(' / '), 'of every pool launched, not only the ones bought');
      $('[data-co-scope]').textContent = 'Fee ' + TT.pct(p.fee, 2).replace(/<[^>]+>/g, '') + ' and slippage ' + TT.pct(p.slip, 1).replace(/<[^>]+>/g, '') + ' per side, applied to every row';
      if (!d.trades.length) { out.innerHTML = '<p class="muted">No pool in this window met the rule. Lower the volume threshold or pick another window.</p>'; return; }
      out.innerHTML = '<div class="table-wrap"><table class="data"><thead><tr><th class="t-left">Pool</th><th>Traded in first ' + p.entryH + 'h</th><th class="hide-sm">Before costs</th><th>After costs</th><th class="hide-sm">Status at exit</th><th class="hide-md">Liquidity now</th></tr></thead><tbody>' +
        d.trades.map(function (t) {
          return '<tr><td class="t-left"><a href="https://www.geckoterminal.com/solana/pools/' + encodeURIComponent(t.pool) + '\" target="_blank" rel="noopener">' + TT.esc(t.name) + '</a><br><span class="small muted">' + TT.when(t.created) + '</span></td>' +
            '<td>' + TT.usd(t.volFirst, { compact: true }) + '</td><td class="hide-sm ' + TT.signCls(t.gross) + '">' + TT.pct(t.gross, 1, true) + '</td><td class="' + TT.signCls(t.net) + '"><b>' + TT.pct(t.net, 1, true) + '</b></td>' +
            '<td class="hide-sm">' + (t.dead ? '<span class="chip chip-fail">dead, no buyers</span>' : '<span class="chip chip-ok">still trading</span>') + '</td><td class="hide-md">' + TT.usd(t.reserveNow, { compact: true }) + '</td></tr>';
        }).join('') + '</tbody></table></div>' +
        '<p class="slip-note">Mean ' + TT.pct(d.mean, 1, true) + ', best ' + TT.pct(d.best, 1, true) + ', worst ' + TT.pct(d.worst, 1, true) + '. Pools and candles: CoinGecko API (on-chain data by GeckoTerminal).</p>';
      TT.print(out);
    }).catch(function (err) {
      out.innerHTML = TT.errorBox(err.message, run);
    }).finally(function () { btn.removeAttribute('aria-busy'); });
  }
  $('[data-cohort]').addEventListener('submit', run);
  run();
})();
