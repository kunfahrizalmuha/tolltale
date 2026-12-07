/* Screener with a decision log: rules over live tolls, liquidity and mint powers. */
(function () {
  'use strict';
  var TT = window.TT, $ = TT.$, $$ = TT.$$;
  var S = { d: null };
  var LOG = 'tt-screener-log';
  function log() { try { return JSON.parse(localStorage.getItem(LOG) || '[]'); } catch (e) { return []; } }
  function rules() {
    var g = function (k) { return $('[data-rules] [data-r="' + k + '"]'); };
    return { toll: parseFloat(g('toll').value) / 100, toll10: parseFloat(g('toll10').value) / 100, liq: parseFloat(g('liq').value) || 0, noMint: g('noMint').checked, noFreeze: g('noFreeze').checked, noDelegate: g('noDelegate').checked };
  }
  function decide(r, R) {
    var why = [], level = 'Pass';
    if (r.noSell) return { level: 'Avoid', why: ['Jupiter cannot sell it back'] };
    if (R.noMint && r.mintAuthority) { level = 'Avoid'; why.push('mint authority is on'); }
    if (R.noFreeze && r.freezeAuthority) { level = 'Avoid'; why.push('freeze authority is on'); }
    if (R.noDelegate && r.permanentDelegate) { level = 'Avoid'; why.push('issuer can move tokens'); }
    var t1 = r.tolls['1000'], t10 = r.tolls['10000'];
    if (t1 == null || t1 > R.toll) { if (level === 'Pass') level = 'Watch'; why.push('$1k round trip ' + (t1 == null ? 'not quotable' : (t1 * 100).toFixed(2) + '%')); }
    if (t10 == null || t10 > R.toll10) { if (level === 'Pass') level = 'Watch'; why.push('$10k round trip ' + (t10 == null ? 'not quotable' : (t10 * 100).toFixed(2) + '%')); }
    if (r.liquidityUsd == null || r.liquidityUsd < R.liq) { if (level === 'Pass') level = 'Watch'; why.push('liquidity ' + (r.liquidityUsd == null ? 'unknown' : '$' + Math.round(r.liquidityUsd).toLocaleString('en-US'))); }
    if (r.transferFeeBps) why.push('transfer tax ' + (r.transferFeeBps / 100) + '%');
    if (!why.length) why.push('clears every rule');
    return { level: level, why: why };
  }
  function screen(e) {
    if (e) e.preventDefault();
    if (!S.d) return;
    var R = rules(), prev = log()[0], prevMap = {};
    if (prev) prev.rows.forEach(function (x) { prevMap[x.mint] = x.level; });
    var rows = S.d.rows.map(function (r) { var d = decide(r, R); return { r: r, level: d.level, why: d.why }; });
    var order = { Pass: 0, Watch: 1, Avoid: 2 };
    rows.sort(function (a, b) { return order[a.level] - order[b.level]; });
    var cls = { Pass: 'chip-ok', Watch: 'chip-watch', Avoid: 'chip-fail' };
    $('[data-sc-body]').innerHTML = rows.map(function (x) {
      var was = prevMap[x.r.mint], change = !prev ? '<span class="muted">first run</span>' : !was ? '<span class="muted">new on the board</span>' : was === x.level ? '<span class="muted">same</span>' : '<b class="toll">' + was + ' to ' + x.level + '</b>';
      return '<tr><td class="t-left"><a class="tokcell" href="' + TT.url('/token/' + x.r.mint) + '">' + TT.logo(x.r.mint, x.r.symbol, x.r.image, 24) + '<span><b>' + TT.esc(x.r.symbol) + '</b><small>' + TT.esc(x.r.kind) + '</small></span></a></td>' +
        '<td><span class="chip ' + cls[x.level] + '">' + x.level + '</span></td><td class="toll">' + TT.tollPct(x.r.tolls['1000']) + '</td><td class="hide-sm">' + TT.tollPct(x.r.tolls['10000']) + '</td>' +
        '<td class="hide-sm">' + TT.usd(x.r.liquidityUsd, { compact: true }) + '</td><td class="t-left small">' + TT.esc(x.why.join('; ')) + '</td><td class="t-left hide-md small">' + change + '</td></tr>';
    }).join('');
    var count = { Pass: 0, Watch: 0, Avoid: 0 };
    rows.forEach(function (x) { count[x.level]++; });
    var cards = $('[data-sc-cards]');
    cards.hidden = false;
    cards.innerHTML = ['Pass', 'Watch', 'Avoid'].map(function (k) { return '<div class="sumcard"><span class="lbl">' + k + '</span><b>' + count[k] + '</b><small>' + (k === 'Pass' ? 'clear every rule' : k === 'Watch' ? 'fail a cost or depth rule' : 'cannot sell, or an issuer power') + '</small></div>'; }).join('') +
      '<div class="sumcard"><span class="lbl">Runs in the log</span><b>' + (log().length + 1) + '</b><small>kept in this browser</small></div>';
    var entry = { ts: Math.floor(Date.now() / 1000), rules: R, rows: rows.map(function (x) { return { mint: x.r.mint, symbol: x.r.symbol, level: x.level, why: x.why.join('; '), toll1k: x.r.tolls['1000'] }; }) };
    try { localStorage.setItem(LOG, JSON.stringify([entry].concat(log()).slice(0, 50))); } catch (err) { /* full */ }
  }
  function load() {
    var st = $('[data-sc-status]');
    TT.status(st, 'loading', 'Loading tolls, token data and mint powers');
    TT.api('/api/screener').then(function (d) {
      S.d = d;
      TT.status(st, 'live', d.rows.length + ' tokens, tolls quoted ' + TT.ago(d.updated));
      screen();
    }).catch(function (e) {
      TT.status(st, 'error', 'Could not load the screener');
      $('[data-sc-body]').innerHTML = '<tr><td colspan="7" class="t-left">' + TT.errorBox(e.message, load) + '</td></tr>';
    });
  }
  $('[data-rules]').addEventListener('submit', screen);
  $('[data-sc-export]').addEventListener('click', function () {
    var rows = [['time_utc', 'symbol', 'mint', 'decision', 'toll_1k', 'why']];
    log().forEach(function (run) { run.rows.forEach(function (x) { rows.push([new Date(run.ts * 1000).toISOString(), x.symbol, x.mint, x.level, x.toll1k, x.why]); }); });
    var csv = rows.map(function (r) { return r.map(function (v) { return '"' + String(v == null ? '' : v).replace(/"/g, '""') + '"'; }).join(','); }).join('\n');
    var a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv' }));
    a.download = 'tolltale-decisions.csv';
    document.body.appendChild(a);
    a.click();
    setTimeout(function () { URL.revokeObjectURL(a.href); a.parentNode.removeChild(a); }, 500);
  });
  load();
})();
