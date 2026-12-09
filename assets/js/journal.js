/* Fill journal: swaps signed through Tolltale, kept in this browser. */
(function () {
  'use strict';
  var TT = window.TT, $ = TT.$;
  var SYM = {};
  SYM[TT.MINT_SOL] = 'SOL';
  SYM[TT.MINT_USDC] = 'USDC';

  function render() {
    var list = TT.journal.all();
    var body = $('[data-journal-body]');
    if (!list.length) {
      body.innerHTML = '<tr><td colspan="8" class="t-left"><div class="empty"><p class="muted">No fills yet. Open a token, get a live quote and sign it with your wallet; the fill lands here with what you were quoted and what arrived.</p>' +
        '<div class="empty-act"><a class="btn btn-toll" href="' + TT.url('/token/' + TT.MINT_SOL + '#trade') + '">Open SOL and get a quote</a>' +
        '<button class="btn btn-line" type="button" data-open-search>Find another token</button>' +
        '<a class="btn btn-line" href="' + TT.url('/') + '">Open the toll board</a></div></div></td></tr>';
      var fs = $('[data-open-search]', body);
      if (fs) fs.addEventListener('click', function () {
        var so = $('[data-search-open]');
        var q = $('#q-top');
        if (so && getComputedStyle(so).display !== 'none') so.click();
        if (q) { q.scrollIntoView({ block: 'center' }); q.focus(); }
      });
      return;
    }
    body.innerHTML = list.map(function (r) {
      var outSym = SYM[r.outMint] || r.symbol, inSym = SYM[r.inMint] || r.symbol;
      var state = r.state === 'confirmed' ? '' : '<br><span class="small ' + (r.state === 'failed' ? 'lv-fail' : 'muted') + '">' + r.state + '</span>';
      return '<tr><td class="t-left">' + TT.when(r.ts) + (r.demo ? '<br><span class="chip chip-demo">demo</span>' : '') + '</td><td class="t-left"><span class="pair">' + TT.logo(r.mint, r.symbol, null, 20) + '<b>' + (r.side === 'buy' ? 'Buy ' : 'Sell ') + TT.esc(r.symbol) + '</b></span><br><span class="small muted">' + TT.amount(r.inAmount) + ' ' + TT.esc(inSym) + '</span></td>' +
        '<td>' + TT.amount(r.outExpected) + ' ' + TT.esc(outSym) + '</td><td>' + (r.outReceived == null ? '<span class="muted">n/a</span>' : TT.amount(r.outReceived) + ' ' + TT.esc(outSym)) + state + '</td>' +
        '<td>' + TT.pct(r.vsQuote, 2, true) + '</td><td class="toll">' + TT.pct(r.toll, 2) + '</td>' +
        '<td class="t-left">' + (r.demo ? '<span class="muted small">test, not on chain</span>' : '<a class="mono small" href="https://solscan.io/tx/' + encodeURIComponent(r.sig) + '" target="_blank" rel="noopener">' + TT.esc(TT.short(r.sig)) + '</a>') + '</td>' +
        '<td><a class="btn btn-line btn-sm" href="' + TT.url('/token/' + r.mint) + '">Open</a></td></tr>';
    }).join('');
  }
  $('[data-export]').addEventListener('click', function () {
    var list = TT.journal.all();
    if (!list.length) { TT.toast('Nothing to export yet.'); return; }
    var head = ['time_utc', 'side', 'token', 'mint', 'paid_amount', 'paid_mint', 'quoted_out', 'received_out', 'vs_quote', 'toll_vs_market', 'signature'];
    var rows = list.map(function (r) {
      return [new Date(r.ts * 1000).toISOString(), r.side, r.symbol, r.mint, r.inAmount, r.inMint, r.outExpected, r.outReceived, r.vsQuote, r.toll, r.sig].map(function (v) {
        var s = v == null ? '' : String(v);
        if (/^[=+\-@\t\r]/.test(s) && !/^[+-]?\d+(\.\d+)?(e[+-]?\d+)?%?$/i.test(s)) s = "'" + s; // =HYPERLINK(...) or +1+cmd|... stays text
        return v == null ? '' : '"' + s.replace(/"/g, '""') + '"';
      }).join(',');
    });
    var blob = new Blob([head.join(',') + '\n' + rows.join('\n')], { type: 'text/csv' });
    var a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = 'tolltale-fills.csv';
    document.body.appendChild(a);
    a.click();
    setTimeout(function () { URL.revokeObjectURL(a.href); a.parentNode.removeChild(a); }, 500);
  });
  render();
})();
