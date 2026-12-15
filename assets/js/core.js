/* Tolltale core: formatting, fetch, search, theme, wallet (Wallet Standard), charts, alerts, journal. */
(function () {
  'use strict';
  var TT = window.TT || (window.TT = {});
  var MINUS = '-';
  TT.MINT_SOL = 'So11111111111111111111111111111111111111112';
  TT.MINT_USDC = 'EPjFWdd5AufqSSqeM2qN1xzybapC8G4wEGGkZwyTDt1v';

  /* ---------- DOM ---------- */
  TT.$ = function (s, r) { return (r || document).querySelector(s); };
  TT.$$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  TT.esc = function (s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  };
  TT.url = function (p) { return (TT.base || '') + p; };
  /* The drawn cross of a Remove or Close button (an icon, never a letter or a sign). */
  TT.X = '<svg class="ic" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M6 6l12 12M18 6 6 18"/></svg>';

  /* ---------- Numbers ---------- */
  function fix(v, d) {
    return Number(v).toLocaleString('en-US', { minimumFractionDigits: d, maximumFractionDigits: d });
  }
  TT.usd = function (v, opt) {
    opt = opt || {};
    if (v == null || !isFinite(v)) return '<span class="muted">n/a</span>';
    var neg = v < 0, a = Math.abs(v), s;
    if (opt.compact && a >= 1e9) s = '$' + fix(a / 1e9, 2) + 'B';
    else if (opt.compact && a >= 1e6) s = '$' + fix(a / 1e6, 2) + 'M';
    else if (opt.compact && a >= 1e4) s = '$' + fix(a / 1e3, 1) + 'k';
    else if (a >= 1000) s = '$' + fix(a, opt.cents === false ? 0 : (a >= 100000 ? 0 : 2));
    else if (a >= 1) s = '$' + fix(a, 2);
    else if (a === 0) s = '$0.00';
    else if (a >= 0.01) s = '$' + fix(a, opt.fine ? 4 : 2);
    else s = '$' + fix(a, 4);
    return (neg ? MINUS : (opt.signed && v > 0 ? '+' : '')) + s;
  };
  /* Token prices from $60,000 down to $0.0000001 with 4 significant digits. */
  TT.price = function (v) {
    if (v == null || !isFinite(v) || v <= 0) return '<span class="muted">n/a</span>';
    if (v >= 1000) return '$' + fix(v, 2);
    if (v >= 1) return '$' + fix(v, 4);
    var mag = Math.floor(Math.log10(v));
    var d = Math.min(12, -mag + 3);
    if (v < 0.0001) {
      var zeros = -mag - 1;
      var sig = Math.round(v * Math.pow(10, zeros + 4));
      return '$0.0<sub>' + zeros + '</sub>' + String(sig).replace(/0+$/, '');
    }
    return '$' + fix(v, d);
  };
  /* The same price as plain text (chart axes, placeholders, attributes): no subscript, all the zeros. */
  TT.pricePlain = function (v) {
    if (v == null || !isFinite(v) || v <= 0) return 'n/a';
    if (v >= 1000) return '$' + fix(v, 2);
    if (v >= 1) return '$' + fix(v, 4);
    var d = Math.min(14, -Math.floor(Math.log10(v)) + 3);
    return '$' + v.toFixed(d);
  };
  TT.pct = function (v, d, signed) {
    if (v == null || !isFinite(v)) return '<span class="muted">n/a</span>';
    d = d == null ? 2 : d;
    var x = v * 100;
    var s = fix(Math.abs(x), d) + '%';
    if (Number(fix(Math.abs(x), d)) === 0) return s;
    if (x < 0) return MINUS + s;
    return (signed ? '+' : '') + s;
  };
  TT.pctSmart = function (v) {
    if (v == null || !isFinite(v)) return '<span class="muted">n/a</span>';
    var a = Math.abs(v);
    return TT.pct(v, a < 0.001 ? 3 : a < 0.1 ? 2 : 1);
  };
  /* A toll below zero means the quotes returned a hair more than was paid: show it as no toll. */
  TT.tollPct = function (v) {
    if (v != null && v < 0) return '<span title="The quotes returned slightly more than was paid">0.00%</span>';
    return TT.pctSmart(v);
  };
  TT.signCls = function (v) { return v == null || v === 0 ? '' : (v > 0 ? 'up' : 'down'); };
  TT.chg = function (v) {
    if (v == null || !isFinite(v)) return '<span class="muted">n/a</span>';
    var dir = v > 0 ? '<path d="M12 19V5M6 11l6-6 6 6"/>' : v < 0 ? '<path d="M12 5v14M6 13l6 6 6-6"/>' : '';
    var arrow = dir ? '<svg class="ic chg-ic" viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' + dir + '</svg> ' : '';
    return '<span class="' + TT.signCls(v) + '">' + arrow + TT.pct(v, 2, true) + '</span>';
  };
  TT.num = function (v, d) { return v == null ? 'n/a' : fix(v, d == null ? 0 : d); };
  TT.amount = function (v) {
    if (v == null || !isFinite(v)) return 'n/a';
    var a = Math.abs(v);
    if (a >= 1e9) return fix(v / 1e9, 2) + 'B';
    if (a >= 1e6) return fix(v / 1e6, 2) + 'M';
    if (a >= 1000) return fix(v, 0);
    if (a >= 1) return fix(v, 2);
    return fix(v, 6);
  };
  TT.short = function (a) { return a ? a.slice(0, 4) + '...' + a.slice(-4) : ''; };
  TT.ago = function (ts) {
    if (!ts) return '';
    var s = Math.max(0, Math.round(Date.now() / 1000 - ts));
    if (s < 60) return s + 's ago';
    if (s < 3600) return Math.round(s / 60) + ' min ago';
    if (s < 86400) return Math.round(s / 3600) + 'h ago';
    return Math.round(s / 86400) + 'd ago';
  };
  TT.when = function (ts) {
    var d = new Date(ts * 1000);
    return d.toLocaleString('en-US', { month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' });
  };
  TT.sizeLabel = function (usd) { return usd >= 1000 ? '$' + (usd / 1000) + 'k' : '$' + usd; };

  /* ---------- Fetch with a visible loading line ---------- */
  var busy = 0;
  function setBusy(d) {
    busy = Math.max(0, busy + d);
    document.body.classList.toggle('busy', busy > 0);
  }
  TT.api = function (path, opt) {
    opt = opt || {};
    var ctrl = window.AbortController ? new AbortController() : null;
    var timer = ctrl ? setTimeout(function () { ctrl.abort(); }, opt.timeout || 60000) : null;
    // Background refreshes (opt.quiet) do not light the loading line; the page shows its own live state.
    if (!opt.quiet) setBusy(1);
    var init = { headers: { Accept: 'application/json' }, signal: ctrl ? ctrl.signal : undefined };
    if (opt.headers) for (var hk in opt.headers) init.headers[hk] = opt.headers[hk];
    if (opt.body) {
      init.method = 'POST';
      init.headers['Content-Type'] = 'application/json';
      init.body = JSON.stringify(opt.body);
    }
    return fetch(TT.url(path), init).then(function (r) {
      return r.text().then(function (t) {
        var d = null;
        try { d = JSON.parse(t); } catch (e) { d = null; }
        if (!r.ok) {
          var err = new Error((d && (d.error || d.message)) || ('The server answered ' + r.status + '. Try again in a minute.'));
          err.status = r.status;
          err.data = d;
          throw err;
        }
        if (d === null) throw new Error('The server sent something unreadable. Try again.');
        return d;
      });
    }, function (e) {
      if (e && e.name === 'AbortError') throw new Error('This took too long. Check your connection and try again.');
      throw new Error('Network error. Check your connection and try again.');
    }).finally(function () {
      if (timer) clearTimeout(timer);
      if (!opt.quiet) setBusy(-1);
    });
  };

  TT.status = function (el, state, text) {
    if (!el) return;
    el.classList.remove('live', 'stale', 'error', 'loading');
    if (state) el.classList.add(state);
    var t = el.querySelector('[data-status-text]');
    if (t) t.textContent = text; else el.textContent = text;
  };
  TT.errorBox = function (msg, retry) {
    var id = 'r' + Math.random().toString(36).slice(2, 8);
    setTimeout(function () {
      var b = document.getElementById(id);
      if (b && retry) {
        b.addEventListener('click', retry);
        // A per-visitor limit says how long to wait: the button waits that long too instead of failing again.
        TT.cooldown(b, TT.retryIn(msg), 'Try again');
      }
    }, 0);
    return '<div class="errbox"><p class="err">' + TT.esc(msg) + '</p>' + (retry ? '<p><button class="btn btn-line" type="button" id="' + id + '">Try again</button></p>' : '') + '</div>';
  };
  /* Seconds to wait, read from a limit message such as "try again in about 5 minutes" (0 when it names no wait). */
  TT.retryIn = function (msg) {
    var s = String(msg || ''), m = /try again in about (\d+) hours?/i.exec(s);
    if (m) return +m[1] * 3600;
    m = /try again in about (\d+) minutes?/i.exec(s);
    if (m) return +m[1] * 60;
    m = /try again in (\d+) seconds?/i.exec(s);
    return m ? +m[1] : 0;
  };
  /* A Try again button that waits out a limit: switched off and counting down, then ready with its own words. */
  TT.cooldown = function (btn, secs, text) {
    if (!btn || !(secs > 0)) return;
    var end = Date.now() + secs * 1000;
    text = text || btn.textContent;
    btn.disabled = true;
    (function tick() {
      if (!btn.isConnected) return;
      var left = Math.ceil((end - Date.now()) / 1000);
      if (left <= 0) { btn.disabled = false; btn.textContent = text; return; }
      // Hours read as "7 h 16 min"; a shorter wait counts down as minutes and seconds.
      btn.textContent = text + ' in ' + (left >= 3600 ? Math.floor(left / 3600) + ' h ' + Math.floor(left % 3600 / 60) + ' min'
        : left >= 60 ? Math.floor(left / 60) + ':' + ('0' + left % 60).slice(-2) : left + 's');
      setTimeout(tick, 1000);
    })();
  };
  /* A cell with no number says why, in a word or two, with the full reason on hover or tap. */
  TT.why = function (word, tip) {
    return '<span class="muted small"' + (tip ? ' data-tip="' + TT.esc(tip) + '"' : '') + '>' + TT.esc(word) + '</span>';
  };
  /* "1 hour", "5 hours": a whole number with its noun, singular when it is one. */
  TT.count = function (n, one, many) { return n + ' ' + (n === 1 ? one : (many || one + 's')); };
  /* Exchange names as people know them: GeckoTerminal's "pancakeswap-v3-solana" reads "PancakeSwap V3". */
  var DEXES = { 'raydium': 'Raydium', 'raydium-clmm': 'Raydium CLMM', 'raydium-cpmm': 'Raydium CPMM', 'raydium-launchlab': 'Raydium LaunchLab', 'orca': 'Orca', 'meteora': 'Meteora', 'meteora-dlmm': 'Meteora DLMM', 'meteora-damm-v2': 'Meteora DAMM V2', 'meteora-dbc': 'Meteora DBC', 'pump-fun': 'Pump.fun', 'pumpswap': 'PumpSwap', 'pancakeswap-v3-solana': 'PancakeSwap V3', 'lifinity': 'Lifinity', 'lifinity-v2': 'Lifinity V2', 'phoenix': 'Phoenix', 'openbook': 'OpenBook', 'fluxbeam': 'FluxBeam', 'saros-amm': 'Saros', 'stabble': 'Stabble', 'solfi': 'SolFi', 'obric-v2': 'Obric V2', 'goosefx': 'GooseFX', 'byreal': 'Byreal', 'heaven': 'Heaven', 'boop-fun': 'Boop', 'moonit': 'Moonit' };
  TT.dexName = function (id) {
    var s = String(id || '');
    if (!s || /[A-Z ]/.test(s)) return s;
    if (DEXES[s]) return DEXES[s];
    return s.replace(/-solana$/, '').split(/[-_]/).map(function (w) {
      return /^(v\d+|clmm|cpmm|dlmm|damm|amm|clob|dbc)$/i.test(w) ? w.toUpperCase() : w.charAt(0).toUpperCase() + w.slice(1);
    }).join(' ');
  };
  TT.print = function (el) {
    el.classList.remove('printed');
    void el.offsetWidth;
    el.classList.add('printed');
  };

  /* ---------- Toasts ---------- */
  TT.toast = function (msg, isErr) {
    var box = TT.$('.toasts');
    if (!box) return;
    var t = document.createElement('div');
    t.className = 'toast' + (isErr ? ' err' : '');
    t.textContent = msg;
    box.appendChild(t);
    setTimeout(function () { t.remove(); }, isErr ? 7000 : 3800);
  };

  /* ---------- Copy and share ---------- */
  TT.copy = function (text) {
    var done = function () { TT.toast('Copied to clipboard.'); };
    if (navigator.clipboard && window.isSecureContext) return navigator.clipboard.writeText(text).then(done, function () { fallbackCopy(text); done(); });
    fallbackCopy(text);
    done();
  };
  function fallbackCopy(text) {
    var ta = document.createElement('textarea');
    ta.value = text;
    ta.setAttribute('readonly', '');
    ta.style.position = 'fixed';
    ta.style.opacity = '0';
    document.body.appendChild(ta);
    ta.select();
    try { document.execCommand('copy'); } catch (e) { /* nothing */ }
    ta.remove();
  }
  /* Share sheet: post on X, native share, copy link, and copy a Blink when there is one. */
  TT.share = function (text, url, blink, img) {
    var x = 'https://x.com/intent/post?text=' + encodeURIComponent(text) + '&url=' + encodeURIComponent(url);
    var html = (img ? '<img class="share-card" src="' + TT.esc(img) + '" width="1200" height="630" alt="Share card with the live round trip">' +
      '<p class="muted small">The link unfurls with this card on X, Telegram and Discord. It refreshes every 10 minutes.</p>' : '') +
      '<p class="muted small" style="margin-bottom:4px">' + TT.esc(text) + '</p>' +
      '<a class="wallet-opt" href="' + x + '" target="_blank" rel="noopener">Post on X</a>' +
      (navigator.share ? '<button class="wallet-opt" type="button" data-sh="native">Share with an app</button>' : '') +
      '<button class="wallet-opt" type="button" data-sh="link">Copy page link</button>' +
      (blink ? '<button class="wallet-opt" type="button" data-sh="blink">Copy Blink link<span class="meta">Buy button for X</span></button>' : '') +
      (img ? '<a class="wallet-opt" href="' + TT.esc(img) + '" download="tolltale-card.png">Download the card image</a>' : '');
    TT.openSheet('Share this check', html, img ? { wide: true } : undefined);
    var list = TT.$('[data-wallet-list]');
    TT.$$('[data-sh]', list).forEach(function (b) {
      b.addEventListener('click', function () {
        var k = b.getAttribute('data-sh');
        if (k === 'native') navigator.share({ text: text, url: url }).catch(function () {});
        if (k === 'link') TT.copy(url);
        if (k === 'blink') TT.copy(blink);
        closeSheet();
      });
    });
  };

  /* ---------- Theme ---------- */
  function initTheme() {
    var b = TT.$('[data-theme-toggle]');
    if (!b) return;
    b.addEventListener('click', function () {
      var cur = document.documentElement.getAttribute('data-theme') === 'light' ? 'dark' : 'light';
      document.documentElement.setAttribute('data-theme', cur);
      try { localStorage.setItem('tt-theme', cur); } catch (e) { /* private mode */ }
      document.dispatchEvent(new CustomEvent('tt:theme'));
    });
  }

  /* ---------- Search ---------- */
  var ADDR = /^[1-9A-HJ-NP-Za-km-z]{32,44}$/;
  /* Results that share a ticker and a name (TWO "TwoStrangers" three times) look like one token listed twice. Each
     gets its address, and the less traded ones are called look-alikes, so the reader can tell them apart. */
  function sameNames(list) {
    var groups = {};
    list.forEach(function (t, i) { var k = (t.symbol + '|' + t.name).toLowerCase(); (groups[k] = groups[k] || []).push(i); });
    var out = list.map(function () { return ''; });
    Object.keys(groups).forEach(function (k) {
      var g = groups[k];
      if (g.length < 2) return;
      var top = g.slice().sort(function (a, b) { return (list[b].volume24h || 0) - (list[a].volume24h || 0); })[0];
      g.forEach(function (i) { out[i] = '<small class="dup">' + (i === top ? 'most traded, ' : 'look-alike, ') + 'address ' + TT.esc(TT.short(list[i].mint)) + '</small>'; });
    });
    return out;
  }
  TT.sameNames = sameNames;
  function initSearch() {
    TT.$$('[data-search]').forEach(function (form) {
      var input = form.querySelector('input');
      var box = form.querySelector('.suggest');
      var timer = null, last = '', items = [], sel = -1;
      function close() { if (box) { box.hidden = true; } sel = -1; }
      function render(list, q) {
        items = list;
        if (!box) return;
        if (!list.length) {
          box.innerHTML = '<p class="muted">No Solana token matches "' + TT.esc(q) + '". Check the spelling, or paste the token or wallet address.</p>';
        } else {
          var dup = sameNames(list);
          box.innerHTML = list.map(function (t, i) {
            return '<a role="option" href="' + TT.url('/token/' + t.mint) + '" data-i="' + i + '">' +
              TT.logo(t.mint, t.symbol, t.image, 24) +
              '<span><b>' + TT.esc(t.symbol) + '</b> <span class="muted">' + TT.esc(t.name) + '</span>' + dup[i] + '</span>' +
              '<span class="meta">' + (t.volume24h != null ? TT.usd(t.volume24h, { compact: true }) + ' vol' : t.rank ? 'rank #' + t.rank : '') + '</span></a>';
          }).join('');
        }
        box.hidden = false;
      }
      input.addEventListener('input', function () {
        var q = input.value.trim();
        clearTimeout(timer);
        if (q.length < 2 || ADDR.test(q)) { close(); return; }
        timer = setTimeout(function () {
          last = q;
          if (box) { box.innerHTML = '<p class="muted">Searching Solana pools...</p>'; box.hidden = false; }
          TT.api('/api/search?q=' + encodeURIComponent(q)).then(function (d) {
            if (input.value.trim() === last) render(d.results || [], q);
          }).catch(function (e) {
            if (box) { box.innerHTML = '<p class="err">' + TT.esc(e.message) + '</p>'; box.hidden = false; }
          });
        }, 250);
      });
      input.addEventListener('keydown', function (e) {
        if (!box || box.hidden || !items.length) return;
        var links = TT.$$('a', box);
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
          e.preventDefault();
          sel = (sel + (e.key === 'ArrowDown' ? 1 : -1) + links.length) % links.length;
          links.forEach(function (a, i) { a.setAttribute('aria-selected', i === sel ? 'true' : 'false'); });
        } else if (e.key === 'Escape') {
          close();
        }
      });
      document.addEventListener('click', function (e) { if (!form.contains(e.target)) close(); });
      form.addEventListener('submit', function (e) {
        e.preventDefault();
        var q = input.value.trim();
        if (!q) { input.focus(); return; }
        if (sel >= 0 && items[sel]) { location.href = TT.url('/token/' + items[sel].mint); return; }
        if (ADDR.test(q)) {
          TT.api('/api/search?q=' + encodeURIComponent(q)).then(function (d) {
            location.href = TT.url((d.type === 'token' ? '/token/' : '/wallet/') + q);
          }).catch(function () { location.href = TT.url('/token/' + q); });
          return;
        }
        if (items.length) { location.href = TT.url('/token/' + items[0].mint); return; }
        TT.api('/api/search?q=' + encodeURIComponent(q)).then(function (d) {
          if (d.results && d.results.length) location.href = TT.url('/token/' + d.results[0].mint);
          else render([], q);
        }).catch(function (err) { TT.toast(err.message, true); });
      });
    });
    var openBtn = TT.$('[data-search-open]');
    if (openBtn) openBtn.addEventListener('click', function () {
      document.body.classList.toggle('search-on');
      if (document.body.classList.contains('search-on')) { var i = TT.$('#q-top'); if (i) i.focus(); }
    });
    // The search row on a phone closes with its own Close button, or a tap anywhere else on the page.
    function closeSearch() {
      document.body.classList.remove('search-on');
      TT.$$('.top .suggest').forEach(function (s) { s.hidden = true; });
    }
    var closeBtn = TT.$('[data-search-close]');
    if (closeBtn) closeBtn.addEventListener('click', function () { closeSearch(); if (openBtn) openBtn.focus(); });
    document.addEventListener('click', function (e) {
      if (!document.body.classList.contains('search-on') || !e.target.closest) return;
      if (e.target.closest('.top .search, [data-search-open]')) return;
      closeSearch();
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === '/' && !/input|textarea|select/i.test(document.activeElement.tagName)) {
        var i = TT.$('#q-hero') || TT.$('#q-top');
        if (i) { e.preventDefault(); if (!i.offsetParent) document.body.classList.add('search-on'); i.focus(); }
      }
      if (e.key === 'Escape') document.body.classList.remove('search-on');
    });
  }

  /* ---------- Base58 ---------- */
  var B58 = '123456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';
  TT.b58encode = function (bytes) {
    var digits = [0];
    for (var i = 0; i < bytes.length; i++) {
      var carry = bytes[i];
      for (var j = 0; j < digits.length; j++) {
        carry += digits[j] << 8;
        digits[j] = carry % 58;
        carry = (carry / 58) | 0;
      }
      while (carry > 0) { digits.push(carry % 58); carry = (carry / 58) | 0; }
    }
    var out = '';
    for (var k = 0; k < bytes.length && bytes[k] === 0; k++) out += '1';
    for (var q = digits.length - 1; q >= 0; q--) out += B58[digits[q]];
    return out;
  };
  TT.b64bytes = function (b64) {
    var bin = atob(b64), out = new Uint8Array(bin.length);
    for (var i = 0; i < bin.length; i++) out[i] = bin.charCodeAt(i);
    return out;
  };

  /* ---------- Wallet (Wallet Standard, no SDK) ---------- */
  var wallets = [];
  var registerApi = Object.freeze({
    register: function () {
      for (var i = 0; i < arguments.length; i++) {
        var w = arguments[i];
        var solana = (w.chains || []).some(function (c) { return String(c).indexOf('solana:') === 0; });
        if (solana && w.features && w.features['standard:connect'] && wallets.indexOf(w) < 0) wallets.push(w);
      }
      renderWalletList();
      return function () {};
    }
  });
  window.addEventListener('wallet-standard:register-wallet', function (e) {
    try { e.detail(registerApi); } catch (err) { /* a broken wallet */ }
  });
  try { window.dispatchEvent(new CustomEvent('wallet-standard:app-ready', { detail: registerApi })); } catch (e) { /* old browser */ }

  TT.wallet = { address: null, account: null, w: null };
  function saveWallet() {
    try {
      if (TT.wallet.address) localStorage.setItem('tt-wallet', JSON.stringify({ name: TT.wallet.w.name, address: TT.wallet.address }));
      else localStorage.removeItem('tt-wallet');
    } catch (e) { /* private mode */ }
  }
  function label() {
    var l = TT.$('[data-wallet-label]');
    // On a narrow phone the button says "Connect"; the word "wallet" shows where there is room. With the Demo pill
    // beside it the button shows its icon only, so it keeps a name for screen readers.
    if (l) l.innerHTML = TT.wallet.address ? TT.esc(TT.short(TT.wallet.address)) : 'Connect<span class="wb-long"> wallet</span>';
    TT.$$('[data-wallet-btn].wallet-btn').forEach(function (b) {
      b.setAttribute('aria-label', TT.wallet.address ? 'Wallet ' + TT.short(TT.wallet.address) + ', open the wallet menu' : 'Connect a wallet');
    });
  }
  /* Sets the connected wallet (an extension, or the Tolltale wallet made in this browser). */
  TT.setWallet = function (w, acc) {
    TT.wallet = { address: acc.address, account: acc, w: w };
    saveWallet();
    label();
    document.dispatchEvent(new CustomEvent('tt:wallet', { detail: TT.wallet }));
  };
  TT.connect = function (w) {
    return w.features['standard:connect'].connect().then(function (res) {
      var acc = (res && res.accounts && res.accounts[0]) || (w.accounts && w.accounts[0]);
      if (!acc) throw new Error('The wallet did not share an account.');
      TT.wallet.w = w;
      TT.wallet.account = acc;
      TT.wallet.address = acc.address;
      saveWallet();
      label();
      closeSheet();
      document.dispatchEvent(new CustomEvent('tt:wallet', { detail: TT.wallet }));
      TT.toast('Connected ' + w.name + ': ' + TT.short(acc.address));
      return TT.wallet;
    });
  };
  TT.disconnect = function () {
    var w = TT.wallet.w;
    if (w && w.features['standard:disconnect']) { try { w.features['standard:disconnect'].disconnect(); } catch (e) { /* ignore */ } }
    TT.wallet = { address: null, account: null, w: null };
    saveWallet();
    label();
    closeSheet();
    document.dispatchEvent(new CustomEvent('tt:wallet', { detail: TT.wallet }));
  };
  /* True when the person said no in the wallet (wallets word it differently; 4001 is the standard code). */
  TT.walletDeclined = function (e) {
    var m = String((e && e.message) || e || '');
    return !!e && (e.code === 4001 || /reject|declin|denied|cancel|closed|dismiss/i.test(m));
  };
  /* A wallet's error in plain words. Phantom, among others, reports most failures only as "Unexpected error". */
  TT.walletError = function (e) {
    var m = String((e && e.message) || e || '').trim();
    if (TT.walletDeclined(e)) return 'You declined it in your wallet. Nothing was sent.';
    if (/blockhash|expired/i.test(m)) return 'The transaction expired while it waited in your wallet. Get a fresh quote and approve it within a minute.';
    if (/insufficient|not enough/i.test(m)) return 'Your wallet says there is not enough SOL or tokens for this and its network fee.';
    if (/locked/i.test(m)) return 'Your wallet is locked. Unlock it and try again.';
    if (/unexpected|internal|went wrong/i.test(m) || (e && e.code === -32603)) return 'Your wallet stopped with an error of its own ("' + m.slice(0, 60) + '").';
    return m || 'The wallet did not sign.';
  };
  function walletFail(e) { throw new Error(TT.walletError(e)); }
  function recentSigs(addr) {
    return TT.api('/api/wallet/' + addr + '/recent', { quiet: true, timeout: 20000 }).then(function (r) {
      return r.signatures.map(function (x) { return x.signature; });
    });
  }
  /* Signs in the wallet, then Tolltale's relay sends it: Solana's preflight answer comes back in plain words. */
  function relaySend(txBase64) {
    return TT.signOnly(txBase64).then(function (signed) {
      return TT.api('/api/tx/send', { body: { transaction: signed }, timeout: 40000 });
    }).then(function (r) { return r.signature; });
  }
  TT.signAndSend = function (txBase64) {
    var w = TT.wallet.w;
    if (!w) return Promise.reject(new Error('Connect a wallet first.'));
    if (w.local && TT.local) return TT.local.signAndSend(txBase64);
    var f = w.features['solana:signAndSendTransaction'], canSign = !!w.features['solana:signTransaction'], addr = TT.wallet.address;
    if (!f) return canSign ? relaySend(txBase64) : Promise.reject(new Error(w.name + ' cannot sign and send from this page. Try Phantom, Solflare or Backpack.'));
    // The wallet's latest signatures, read while the wallet asks: if it fails, they tell whether it sent anyway.
    var before = canSign ? recentSigs(addr).catch(function () { return null; }) : Promise.resolve(null);
    return f.signAndSendTransaction({ account: TT.wallet.account, chain: 'solana:mainnet', transaction: TT.b64bytes(txBase64) }).then(function (out) {
      var o = Array.isArray(out) ? out[0] : out;
      return typeof o.signature === 'string' ? o.signature : TT.b58encode(o.signature);
    }, function (e) {
      if (TT.walletDeclined(e) || !canSign) walletFail(e);
      return offerRelay(e, txBase64, addr, before);
    });
  };
  /*
   * Some wallets fail to send a transaction that is fine and say only "Unexpected error". After a few seconds, check
   * that nothing new from this wallet has landed (the wallet may have sent it after all), then offer to send it
   * through Tolltale's relay: the wallet asks once more and Solana's answer is shown in plain words. If the wallet
   * did send the very same transaction, the relay finds it on chain and follows it, so a trade never lands twice.
   */
  function offerRelay(e, txBase64, addr, before) {
    var why = TT.walletError(e);
    return Promise.all([before, new Promise(function (r) { setTimeout(r, 4000); })]).then(function (x) {
      var old = x[0];
      if (!old) throw new Error(why + ' Tolltale could not check whether anything was sent, so look at your wallet\'s activity before you try again.');
      return recentSigs(addr).then(function (now) {
        var fresh = now.filter(function (s) { return old.indexOf(s) < 0; });
        if (fresh.length) throw new Error(why + ' A transaction from this wallet landed just now (' + TT.short(fresh[0]) + '). Check it in your wallet before you try again.');
        if (!confirm(why + '\n\nNothing from this wallet has landed since. Tolltale can send it instead: your wallet asks you to approve it once more, and if Solana refuses it you see the reason. Send it through Tolltale?')) {
          throw new Error(why + ' Nothing was sent.');
        }
        return relaySend(txBase64);
      }, function () {
        throw new Error(why + ' Tolltale could not check whether anything was sent, so look at your wallet\'s activity before you try again.');
      });
    });
  }
  TT.bytesB64 = function (bytes) { var s = ''; for (var i = 0; i < bytes.length; i++) s += String.fromCharCode(bytes[i]); return btoa(s); };
  /* Signs without sending (for private sending through Jito): the wallet returns the signed transaction. */
  TT.signOnly = function (txBase64) {
    var w = TT.wallet.w;
    if (!w) return Promise.reject(new Error('Connect a wallet first.'));
    if (w.local && TT.local) return TT.local.sign(txBase64);
    var f = w.features['solana:signTransaction'];
    if (!f) return Promise.reject(new Error(w.name + ' cannot sign without sending. Switch off private sending, or use Phantom, Solflare or Backpack.'));
    return f.signTransaction({ account: TT.wallet.account, chain: 'solana:mainnet', transaction: TT.b64bytes(txBase64) }).then(function (out) {
      var o = Array.isArray(out) ? out[0] : out;
      return TT.bytesB64(o.signedTransaction);
    }, walletFail);
  };
  /* Signs a message (bytes) with the connected wallet; returns the signature in base58. */
  TT.signMessage = function (bytes) {
    var w = TT.wallet.w;
    if (!w) return Promise.reject(new Error('Connect a wallet first.'));
    if (w.local && TT.local) return TT.local.signMessage(bytes);
    var f = w.features['solana:signMessage'];
    if (!f) return Promise.reject(new Error(w.name + ' cannot sign a message. Use Phantom, Solflare or Backpack.'));
    return f.signMessage({ account: TT.wallet.account, message: bytes }).then(function (out) {
      var o = Array.isArray(out) ? out[0] : out;
      return TT.b58encode(o.signature);
    }, walletFail);
  };
  /* Sign in the wallet, then send through Jito's block engine (bundle only): it lands whole or not at all. */
  TT.signAndSendPrivately = function (txBase64) {
    return TT.signOnly(txBase64).then(function (signed) {
      return TT.api('/api/tx/send', { body: { transaction: signed, protected: true }, timeout: 40000 });
    }).then(function (r) { return r.signature; });
  };
  function isMobile() { return /iPhone|iPad|iPod|Android/i.test(navigator.userAgent); }
  function renderWalletList() {
    var list = TT.$('[data-wallet-list]');
    if (!list) return;
    var html = '';
    if (TT.wallet.address) {
      html += '<p class="muted small">Connected with ' + TT.esc(TT.wallet.w.name) + '</p>' +
        '<a class="wallet-opt" href="' + TT.url('/profile') + '">Open my profile<span class="meta mono">' + TT.short(TT.wallet.address) + '</span></a>' +
        (TT.wallet.w.local ? '<button class="wallet-opt" type="button" data-local-backup>Back up this wallet</button>' : '') +
        '<a class="wallet-opt" href="' + TT.url('/wallet/' + TT.wallet.address) + '">Audit this wallet</a>' +
        '<a class="wallet-opt" href="' + TT.url('/journal') + '">Open my fill journal</a>' +
        '<button class="wallet-opt" type="button" data-disconnect>Disconnect</button>';
    } else if (wallets.length) {
      html += '<p class="sheet-sec">Wallets in this browser</p>' + wallets.map(function (w, i) {
        return '<button class="wallet-opt" type="button" data-w="' + i + '">' + (w.icon ? '<img src="' + TT.esc(w.icon) + '" alt="">' : '') + TT.esc(w.name) + '<span class="meta">Detected</span></button>';
      }).join('');
      html += '<p class="muted small">Connecting shares your public address only. Tolltale asks your wallet to sign nothing until you place a trade.</p>';
      if (TT.local) html += TT.local.sheetHtml();
    } else {
      if (TT.local) html += TT.local.sheetHtml() + '<p class="sheet-sec">Or use a wallet app</p>';
      var here = encodeURIComponent(location.href), ref = encodeURIComponent(location.origin);
      if (isMobile()) {
        html += '<p class="muted small">No wallet in this browser. Open this page inside your wallet app:</p>' +
          '<a class="wallet-opt" href="https://phantom.app/ul/browse/' + here + '?ref=' + ref + '">Open in Phantom</a>' +
          '<a class="wallet-opt" href="https://solflare.com/ul/v1/browse/' + here + '?ref=' + ref + '">Open in Solflare</a>' +
          '<a class="wallet-opt" href="https://backpack.app/ul/v1/browse/' + here + '?ref=' + ref + '">Open in Backpack</a>';
      } else {
        html += '<p class="muted small">No Solana wallet found in this browser. Install one, then reload this page:</p>' +
          '<a class="wallet-opt" href="https://phantom.com/download" target="_blank" rel="noopener">Phantom</a>' +
          '<a class="wallet-opt" href="https://solflare.com/download" target="_blank" rel="noopener">Solflare</a>' +
          '<a class="wallet-opt" href="https://backpack.app/download" target="_blank" rel="noopener">Backpack</a>';
      }
      html += '<p class="muted small">You can still audit any wallet without connecting: paste its address on the wallet desk.</p>';
    }
    list.innerHTML = html;
    TT.$$('[data-w]', list).forEach(function (b) {
      b.addEventListener('click', function () {
        b.setAttribute('aria-busy', 'true');
        TT.connect(wallets[+b.getAttribute('data-w')]).catch(function (e) {
          b.removeAttribute('aria-busy');
          TT.toast(e && e.message ? e.message : 'The wallet refused the connection.', true);
        });
      });
    });
    var dc = TT.$('[data-disconnect]', list);
    if (dc) dc.addEventListener('click', TT.disconnect);
    var bk = TT.$('[data-local-backup]', list);
    if (bk) bk.addEventListener('click', function () { TT.local.backupScreen(); });
    if (TT.local && !TT.wallet.address) TT.local.bindSheet(list);
  }
  /*
   * The sheet (wallet, guides, the More menu) holds the page still while it is open, and the phone's Back gesture
   * closes it instead of leaving the page: opening it adds one history step, closing it by any means takes that
   * step away again, so Back is never needed twice.
   */
  var lastFocus = null, sheetStep = false, popping = false, afterPop = null;
  TT.openSheet = function (title, html, opt) {
    var s = TT.$('#wallet-sheet'), t = TT.$('#ws-title'), wasOpen = !s.hidden;
    s.classList.toggle('sheet-guide', !!(opt && opt.wide));
    if (typeof title === 'string') {
      t.textContent = title;
      TT.$('[data-wallet-list]').innerHTML = html;
    } else {
      t.textContent = 'Connect a Solana wallet';
      renderWalletList();
    }
    if (!wasOpen) {
      lastFocus = document.activeElement;
      var root = document.documentElement;
      root.style.setProperty('--sbw', Math.max(0, window.innerWidth - root.clientWidth) + 'px');
      root.classList.add('sheet-open');
      if (window.history && history.pushState && !popping) {
        try { history.pushState({ ttSheet: 1 }, ''); sheetStep = true; } catch (e) { sheetStep = false; }
      }
    }
    s.hidden = false;
    s.scrollTop = 0;
    TT.$('[data-sheet-back]').hidden = false;
    var f = TT.$('#wallet-sheet button, #wallet-sheet a');
    if (f) { try { f.focus({ preventScroll: true }); } catch (e) { f.focus(); } }
  };
  function hideSheet() {
    var s = TT.$('#wallet-sheet');
    if (!s || s.hidden) return false;
    s.hidden = true;
    TT.$('[data-sheet-back]').hidden = true;
    document.documentElement.classList.remove('sheet-open');
    if (lastFocus && lastFocus.focus) { try { lastFocus.focus({ preventScroll: true }); } catch (e) { lastFocus.focus(); } }
    return true;
  }
  function closeSheet() {
    if (!hideSheet()) return;
    if (sheetStep) {
      sheetStep = false;
      if (history.state && history.state.ttSheet) {
        popping = true;
        history.back();
        // If the browser never reports the step back, carry on after a moment anyway.
        setTimeout(function () { if (popping) { popping = false; runAfterPop(); } }, 600);
      }
    }
  }
  function runAfterPop() { var g = afterPop; afterPop = null; if (g) g(); }
  window.addEventListener('popstate', function () {
    if (popping) {
      popping = false;
      runAfterPop();
      // Closed and opened again in one go (one sheet leading to the next): the open sheet gets its own step back.
      var s = TT.$('#wallet-sheet');
      if (s && !s.hidden && !sheetStep) { try { history.pushState({ ttSheet: 1 }, ''); sheetStep = true; } catch (e) { /* old browser */ } }
      return;
    }
    if (sheetStep) { sheetStep = false; hideSheet(); }
  });
  /* Go to another page, after the sheet has given back its history step (so that step never lingers). */
  TT.go = function (href) {
    if (popping) afterPop = function () { location.href = href; };
    else location.href = href;
  };
  TT.closeSheet = closeSheet;
  function initWallet() {
    TT.$$('[data-wallet-btn]').forEach(function (b) { b.addEventListener('click', function () { TT.openSheet(); }); });
    TT.$$('[data-sheet-close], [data-sheet-back]').forEach(function (b) { b.addEventListener('click', closeSheet); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeSheet(); });
    // A drag on the dimmed page behind the sheet never scrolls that page (older iPhones ignore overflow: hidden).
    var back = TT.$('[data-sheet-back]');
    if (back) back.addEventListener('touchmove', function (e) { e.preventDefault(); }, { passive: false });
    // A page link inside the sheet takes the place of the sheet's history step, so Back from that page lands here.
    document.addEventListener('click', function (e) {
      var a = e.target.closest ? e.target.closest('#wallet-sheet a[href]') : null;
      if (!a || !sheetStep || e.defaultPrevented || e.button || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
      if (a.target === '_blank' || a.hasAttribute('download')) return;
      var u;
      try { u = new URL(a.getAttribute('href'), location.href); } catch (x) { return; }
      if (u.origin !== location.origin || (u.pathname === location.pathname && u.search === location.search && u.hash)) return;
      e.preventDefault();
      location.replace(u.href);
    });
    // Silent reconnect to the wallet used last time, if it is still authorized.
    var saved = null;
    try { saved = JSON.parse(localStorage.getItem('tt-wallet') || 'null'); } catch (e) { saved = null; }
    if (saved) {
      setTimeout(function () {
        var w = wallets.filter(function (x) { return x.name === saved.name; })[0];
        if (!w) return;
        var acc = (w.accounts || []).filter(function (a) { return a.address === saved.address; })[0];
        if (acc) {
          TT.wallet = { address: acc.address, account: acc, w: w };
          label();
          document.dispatchEvent(new CustomEvent('tt:wallet', { detail: TT.wallet }));
        } else {
          w.features['standard:connect'].connect({ silent: true }).then(function (res) {
            var a = res && res.accounts && res.accounts[0];
            if (a) {
              TT.wallet = { address: a.address, account: a, w: w };
              label();
              document.dispatchEvent(new CustomEvent('tt:wallet', { detail: TT.wallet }));
            }
          }).catch(function () {});
        }
      }, 400);
    }
  }

  /* ---------- Charts (SVG, no library) ---------- */
  function scale(d0, d1, r0, r1) { return function (v) { return d1 === d0 ? (r0 + r1) / 2 : r0 + (v - d0) / (d1 - d0) * (r1 - r0); }; }
  TT.lineChart = function (el, pts, opt) {
    opt = opt || {};
    if (!pts || pts.length < 2) { el.innerHTML = '<p class="muted small">Not enough history to draw.</p>'; return; }
    var W = el.clientWidth || 600, H = opt.height || 220, pl = 8, pr = 64, pt = 10, pb = 24;
    var xs = pts.map(function (p) { return p[0]; }), ys = pts.map(function (p) { return p[1]; });
    var y0 = Math.min.apply(null, ys), y1 = Math.max.apply(null, ys);
    var pad = (y1 - y0) * 0.08 || y1 * 0.05;
    y0 -= pad; y1 += pad;
    var X = scale(xs[0], xs[xs.length - 1], pl, W - pr), Y = scale(y0, y1, H - pb, pt);
    var d = pts.map(function (p, i) { return (i ? 'L' : 'M') + X(p[0]).toFixed(1) + ' ' + Y(p[1]).toFixed(1); }).join('');
    var area = d + 'L' + X(xs[xs.length - 1]).toFixed(1) + ' ' + (H - pb) + 'L' + X(xs[0]).toFixed(1) + ' ' + (H - pb) + 'Z';
    var g = '';
    for (var i = 0; i <= 3; i++) {
      var v = y0 + (y1 - y0) * i / 3, yy = Y(v).toFixed(1);
      g += '<line class="grid" x1="' + pl + '" x2="' + (W - pr) + '" y1="' + yy + '" y2="' + yy + '"/>' +
        '<text class="axis" x="' + (W - pr + 6) + '" y="' + (+yy + 4) + '">' + (opt.fmtY ? opt.fmtY(v) : v.toFixed(2)) + '</text>';
    }
    var t0 = new Date(xs[0] * 1000), t1 = new Date(xs[xs.length - 1] * 1000);
    var fd = function (t) { return t.toLocaleDateString('en-US', { month: 'short', day: 'numeric' }); };
    g += '<text class="axis" x="' + pl + '" y="' + (H - 6) + '">' + fd(t0) + '</text><text class="axis" x="' + (W - pr) + '" y="' + (H - 6) + '" text-anchor="end">' + fd(t1) + '</text>';
    el.innerHTML = '<svg viewBox="0 0 ' + W + ' ' + H + '" role="img" aria-label="' + TT.esc(opt.label || 'Chart') + '">' + g +
      '<path class="area" d="' + area + '"/><path class="line" pathLength="1" d="' + d + '"/></svg>';
    var span = xs[xs.length - 1] - xs[0];
    var fx = opt.fmtX || function (s) {
      var t = new Date(s * 1000);
      if (span < 3 * 3600) return t.toLocaleTimeString('en-US', { hour12: false });
      if (span < 4 * 86400) return t.toLocaleString('en-US', { month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' });
      return t.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: span > 300 * 86400 ? 'numeric' : undefined });
    };
    var fy = opt.fmtTip || opt.fmtY || function (v) { return v.toFixed(2); };
    TT.hoverChart(el, W, H, pts.map(function (p) { return { x: X(p[0]), y: Y(p[1]), text: '<b>' + TT.esc(String(fy(p[1]))) + '</b><span>' + TT.esc(fx(p[0])) + '</span>' }; }), 'x');
  };
  /* Loss curve against size on a log x axis, with horizontal limit lines. */
  TT.curveChart = function (el, pts, limits, opt) {
    opt = opt || {};
    if (!pts || pts.length < 2) { el.innerHTML = ''; return; }
    var W = el.clientWidth || 520, H = opt.height || 170, pl = 40, pr = 12, pt = 10, pb = 26;
    var lx = pts.map(function (p) { return Math.log10(p[0]); });
    var ys = pts.map(function (p) { return Math.max(0, p[1]); });
    // Scale to the data, at least past the 1% line and at most 15% so the limit lines stay readable.
    var ymax = Math.min(0.15, Math.max(0.012, Math.max.apply(null, ys) * 1.15));
    var X = scale(lx[0], lx[lx.length - 1], pl, W - pr), Y = scale(0, ymax, H - pb, pt);
    var d = pts.map(function (p, i) { return (i ? 'L' : 'M') + X(lx[i]).toFixed(1) + ' ' + Y(Math.min(ys[i], ymax)).toFixed(1); }).join('');
    var g = '';
    (limits || []).forEach(function (l) {
      if (l > ymax) return;
      var yy = Y(l).toFixed(1);
      g += '<line class="limit" x1="' + pl + '" x2="' + (W - pr) + '" y1="' + yy + '" y2="' + yy + '"/><text class="limit-t" x="4" y="' + (+yy + 4) + '">' + (l * 100) + '%</text>';
    });
    pts.forEach(function (p, i) {
      g += '<circle class="pt" r="3" cx="' + X(lx[i]).toFixed(1) + '" cy="' + Y(Math.min(ys[i], ymax)).toFixed(1) + '"/>';
    });
    var ticks = [100, 1000, 10000, 100000, 1000000].filter(function (v) { return Math.log10(v) >= lx[0] - 0.01 && Math.log10(v) <= lx[lx.length - 1] + 0.01; });
    ticks.forEach(function (v) {
      g += '<text class="axis" text-anchor="middle" x="' + X(Math.log10(v)).toFixed(1) + '" y="' + (H - 6) + '">' + (v >= 1e6 ? '$1M' : TT.sizeLabel(v)) + '</text>';
    });
    el.innerHTML = '<svg viewBox="0 0 ' + W + ' ' + H + '" role="img" aria-label="' + TT.esc(opt.label || 'Loss by sale size') + '">' + g + '<path class="curve" pathLength="1" d="' + d + '"/></svg>';
    TT.hoverChart(el, W, H, pts.map(function (p, i) {
      return { x: X(lx[i]), y: Y(Math.min(ys[i], ymax)), text: '<b>Selling ' + TT.esc(TT.usd(p[0], { compact: true }).replace(/<[^>]+>/g, '')) + '</b><span>loses ' + (ys[i] * 100).toFixed(ys[i] < 0.01 ? 2 : 1) + '%</span>' };
    }), 'x');
  };
  TT.spark = function (vals) {
    if (!vals || vals.length < 2) return '<span class="muted small">building</span>';
    var W = 96, H = 26, y0 = Math.min.apply(null, vals.concat([0])), y1 = Math.max.apply(null, vals.concat([0]));
    var X = scale(0, vals.length - 1, 1, W - 1), Y = scale(y0, y1, H - 2, 2);
    var d = vals.map(function (v, i) { return (i ? 'L' : 'M') + X(i).toFixed(1) + ' ' + Y(v).toFixed(1); }).join('');
    return '<svg class="spark" viewBox="0 0 ' + W + ' ' + H + '" aria-hidden="true"><line class="zero" x1="0" x2="' + W + '" y1="' + Y(0).toFixed(1) + '" y2="' + Y(0).toFixed(1) + '"/><path pathLength="1" d="' + d + '"/></svg>';
  };

  /* ---------- Instant tooltips ---------- */
  // Native title tooltips wait about a second. Any element with a title (or data-tip) shows its text at once on
  // hover, on keyboard focus, and on tap on touch screens.
  var tipEl = null, tipFor = null, tipTimer = null;
  function tipNode() {
    if (!tipEl) {
      tipEl = document.createElement('div');
      tipEl.className = 'tt-tip';
      tipEl.setAttribute('role', 'tooltip');
      tipEl.hidden = true;
      document.body.appendChild(tipEl);
    }
    return tipEl;
  }
  TT.tipShow = function (html, x, y) {
    var t = tipNode();
    t.innerHTML = html;
    t.hidden = false;
    var r = t.getBoundingClientRect(), vw = window.innerWidth;
    var left = Math.min(vw - r.width - 8, Math.max(8, x - r.width / 2)), top = y - r.height - 12;
    if (top < 8) top = y + 18;
    t.style.transform = 'translate(' + Math.round(left) + 'px,' + Math.round(top) + 'px)';
    t.classList.add('on');
  };
  TT.tipHide = function () {
    if (tipEl) { tipEl.classList.remove('on'); tipEl.hidden = true; }
    tipFor = null;
  };
  function tipTarget(el) {
    var n = el && el.closest ? el.closest('[data-tip],[title]') : null;
    if (!n || n === document.documentElement || n.tagName === 'HTML' || n.tagName === 'IFRAME') return null;
    if (n.hasAttribute('title')) {
      var t = n.getAttribute('title');
      if (!t) return null;
      n.setAttribute('data-tip', t);
      if (!n.getAttribute('aria-label') && !n.textContent.trim()) n.setAttribute('aria-label', t);
      n.removeAttribute('title');
    }
    return n.getAttribute('data-tip') ? n : null;
  }
  function tipHtml(n) { return TT.esc(n.getAttribute('data-tip')); }
  document.addEventListener('pointerover', function (e) {
    if (e.pointerType === 'touch') return;
    var n = tipTarget(e.target);
    if (!n) return;
    tipFor = n;
    TT.tipShow(tipHtml(n), e.clientX, e.clientY);
  });
  document.addEventListener('pointermove', function (e) {
    if (!tipFor || e.pointerType === 'touch') return;
    if (!tipFor.contains(e.target)) { TT.tipHide(); return; }
    TT.tipShow(tipHtml(tipFor), e.clientX, e.clientY);
  });
  document.addEventListener('pointerout', function (e) { if (tipFor && !tipFor.contains(e.relatedTarget)) TT.tipHide(); });
  document.addEventListener('pointerdown', function (e) {
    if (e.pointerType !== 'touch') return;
    var n = tipTarget(e.target);
    if (!n) return;
    var r = n.getBoundingClientRect();
    TT.tipShow(tipHtml(n), r.left + r.width / 2, r.top);
    clearTimeout(tipTimer);
    tipTimer = setTimeout(TT.tipHide, Math.max(2500, n.getAttribute("data-tip").length * 45));
  });
  document.addEventListener('focusin', function (e) {
    var n = tipTarget(e.target);
    if (!n || n !== e.target) return;
    var r = n.getBoundingClientRect();
    tipFor = n;
    TT.tipShow(tipHtml(n), r.left + r.width / 2, r.top);
  });
  document.addEventListener('focusout', function () { TT.tipHide(); });
  window.addEventListener('scroll', function () { if (tipFor || (tipEl && !tipEl.hidden)) TT.tipHide(); }, { passive: true });

  /**
   * Crosshair for SVG charts: on hover (or touch) the nearest point gets a guide line, a dot and its value at once.
   * items: list of { x, y, text } in the SVG's own coordinates. mode 'x' picks by x only (time series).
   */
  TT.hoverChart = function (el, W, H, items, mode) {
    var svg = el.querySelector('svg');
    // A chart drawn again (resize, refresh) drops the handlers of the old drawing first.
    if (el._cross) { el.removeEventListener('pointermove', el._cross.at); el.removeEventListener('pointerdown', el._cross.at); el.removeEventListener('pointerleave', el._cross.off); el._cross = null; }
    if (!svg || !items.length) return;
    var g = document.createElementNS('http://www.w3.org/2000/svg', 'g');
    g.setAttribute('class', 'cross');
    g.style.display = 'none';
    g.innerHTML = '<line class="cross-l" y1="0" y2="' + H + '"/><circle class="cross-d" r="4.5"/>';
    svg.appendChild(g);
    var line = g.firstChild, dot = g.lastChild;
    function at(e) {
      var r = svg.getBoundingClientRect();
      var sx = (e.clientX - r.left) * (W / r.width), sy = (e.clientY - r.top) * (H / r.height);
      var best = null, bd = Infinity;
      items.forEach(function (it) {
        var d = mode === 'x' ? Math.abs(it.x - sx) : Math.pow(it.x - sx, 2) + Math.pow(it.y - sy, 2);
        if (d < bd) { bd = d; best = it; }
      });
      if (!best) return;
      g.style.display = '';
      line.setAttribute('x1', best.x); line.setAttribute('x2', best.x);
      dot.setAttribute('cx', best.x); dot.setAttribute('cy', best.y);
      TT.tipShow(best.text, r.left + best.x * (r.width / W), r.top + best.y * (r.height / H));
    }
    function off() { g.style.display = 'none'; TT.tipHide(); }
    el._cross = { at: at, off: off };
    el.addEventListener('pointermove', at);
    el.addEventListener('pointerdown', at);
    el.addEventListener('pointerleave', off);
    el.classList.add('has-cross');
  };

  /* ---------- Motion ---------- */
  var REDUCED = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  // Numbers count up the first time a card set appears (not on every refresh, and never with reduced motion).
  TT.countUp = function (el) {
    if (REDUCED || el.dataset.counted) return;
    el.dataset.counted = '1';
    var walker = document.createTreeWalker(el, NodeFilter.SHOW_TEXT, null), nodes = [], n;
    while ((n = walker.nextNode())) if (/\d/.test(n.nodeValue)) nodes.push(n);
    nodes.forEach(function (node) {
      var orig = node.nodeValue, parts = [];
      var re = /(\d{1,3}(?:,\d{3})+|\d+)(\.\d+)?/g, m;
      while ((m = re.exec(orig))) parts.push({ i: m.index, s: m[0], v: parseFloat(m[0].replace(/,/g, '')), dec: m[2] ? m[2].length - 1 : 0, comma: m[1].indexOf(',') >= 0 });
      if (!parts.length) return;
      var t0 = performance.now(), dur = 700;
      function frame(now) {
        var k = Math.min(1, (now - t0) / dur), e = 1 - Math.pow(1 - k, 3), out = '', last = 0;
        parts.forEach(function (p) {
          var v = p.v * e, s = v.toFixed(p.dec);
          if (p.comma) s = Number(s).toLocaleString('en-US', { minimumFractionDigits: p.dec, maximumFractionDigits: p.dec });
          out += orig.slice(last, p.i) + s;
          last = p.i + p.s.length;
        });
        node.nodeValue = k < 1 ? out + orig.slice(last) : orig;
        if (k < 1) requestAnimationFrame(frame);
      }
      requestAnimationFrame(frame);
    });
  };
  function initMotion() {
    if (REDUCED || !('MutationObserver' in window)) return;
    var SEL = '.sumcard b, .big, .idea-step b';
    var groups = new WeakSet();
    var mo = new MutationObserver(function (list) {
      list.forEach(function (m) {
        m.addedNodes.forEach(function (node) {
          if (node.nodeType !== 1) return;
          var els = node.matches && node.matches(SEL) ? [node] : (node.querySelectorAll ? Array.prototype.slice.call(node.querySelectorAll(SEL)) : []);
          els.forEach(function (b) {
            // One count-up per card group: a group that refreshes keeps its numbers steady.
            var grp = b.closest('.sumcards, .intel-top, .idea-grid') || b;
            if (groups.has(grp)) return;
            TT.countUp(b);
            setTimeout(function () { groups.add(grp); }, 50);
          });
        });
      });
    });
    mo.observe(document.body, { childList: true, subtree: true });
    // Panels rise into view as you scroll to them (the page stays readable if this script never runs).
    if ('IntersectionObserver' in window) {
      document.documentElement.classList.add('js-reveal');
      var io = new IntersectionObserver(function (entries) {
        entries.forEach(function (en) { if (en.isIntersecting) { en.target.classList.add('in'); io.unobserve(en.target); } });
      }, { rootMargin: '0px 0px -30px 0px', threshold: 0 });
      // Only what is on the page now: cards drawn later by scripts are never held back.
      TT.$$('.panel, .card, .gate').forEach(function (el) {
        var r = el.getBoundingClientRect();
        if (r.top < window.innerHeight) return;
        el.classList.add('rv');
        io.observe(el);
      });
    }
  }

  /* ---------- Alerts (stored in this browser) ---------- */
  TT.alerts = {
    all: function () { try { return JSON.parse(localStorage.getItem('tt-alerts') || '[]'); } catch (e) { return []; } },
    save: function (list) { try { localStorage.setItem('tt-alerts', JSON.stringify(list)); } catch (e) { /* full */ } TT.tg.sync(); },
    add: function (a) {
      var list = TT.alerts.all();
      a.id = Date.now().toString(36);
      list.push(a);
      TT.alerts.save(list);
      if (window.Notification && Notification.permission === 'default') Notification.requestPermission();
      TT.alerts.start();
      return a;
    },
    remove: function (id) { TT.alerts.save(TT.alerts.all().filter(function (a) { return a.id !== id; })); },
    notify: function (title, body) {
      TT.toast(title + ': ' + body);
      if (window.Notification && Notification.permission === 'granted' && document.hidden) {
        try { new Notification(title, { body: body, icon: TT.url('/assets/img/favicon.svg') }); } catch (e) { /* iOS */ }
      }
    },
    check: function () {
      TT.checkLiquidity();
      var list = TT.alerts.all();
      if (!list.length) return;
      var needF = list.some(function (a) { return a.kind === 'funding'; });
      var needS = list.some(function (a) { return a.kind === 'stock'; });
      var changed = false;
      var done = function () { if (changed) { TT.alerts.save(list); document.dispatchEvent(new CustomEvent('tt:alerts')); } };
      var jobs = [];
      if (needF) jobs.push(TT.api('/api/funding').then(function (d) {
        list.forEach(function (a) {
          if (a.kind !== 'funding') return;
          var c = (d.coins || []).filter(function (x) { return x.id === a.coin; })[0];
          if (!c) return;
          var hit, msg;
          if (a.dir === 'diverge' || a.dir === 'basis') {
            // Divergence: the venue (with real open interest) furthest from the median rate, or from its own index.
            // Only venues with real open interest and a known funding interval: an assumed interval can be off by 8x.
            var big = (c.venues || []).filter(function (v) { return v.oi >= 1e6 && v.confidence !== 'assumed'; }), far = null, gap = 0;
            big.forEach(function (v) {
              var g = a.dir === 'diverge' ? (v.apr != null && c.aprMedian != null ? Math.abs(v.apr - c.aprMedian) * 100 : 0) : (v.basis != null ? Math.abs(v.basis) * 100 : 0);
              if (g > gap) { gap = g; far = v; }
            });
            hit = !!far && gap > a.level;
            msg = far ? (a.dir === 'diverge' ? far.market + ' pays ' + (far.apr * 100).toFixed(1) + '% a year against a median of ' + (c.aprMedian * 100).toFixed(1) + '%' : far.market + ' trades ' + (far.basis * 100).toFixed(2) + '% from its index') : '';
          } else {
            if (c.aprWeighted == null) return;
            hit = a.dir === 'above' ? c.aprWeighted * 100 > a.level : c.aprWeighted * 100 < a.level;
            msg = 'OI weighted APR is ' + (c.aprWeighted * 100).toFixed(1) + '%, ' + a.dir + ' your ' + a.level + '% line.';
          }
          if (hit && !a.hit) TT.alerts.notify(c.symbol + ' funding', msg);
          var note = a.dir === 'diverge' || a.dir === 'basis' ? msg.split(' against')[0] : null;
          if (hit && note && a.note !== note) { a.note = note; changed = true; }
          if (hit !== !!a.hit) { a.hit = hit; changed = true; }
        });
      }).catch(function () {}));
      var pm = list.filter(function (a) { return a.kind === 'price'; }).map(function (a) { return a.mint; });
      if (pm.length) jobs.push(TT.api('/api/prices?m=' + pm.filter(function (m, i) { return pm.indexOf(m) === i; }).slice(0, 30).join(','), { quiet: true }).then(function (d) {
        list.forEach(function (a) {
          if (a.kind !== 'price') return;
          var p = d.prices[a.mint];
          if (p == null) return;
          var hit = a.dir === 'below' ? p <= a.level : p >= a.level;
          if (hit && !a.hit) TT.alerts.notify((a.symbol || 'Token') + (a.dir === 'below' ? ' hit your stop' : ' hit your target'), 'Price ' + TT.pricePlain(p) + (a.dir === 'below' ? ', at or below ' : ', at or above ') + TT.pricePlain(a.level) + '. Open the token to sell.');
          if (hit !== !!a.hit) { a.hit = hit; changed = true; }
        });
      }).catch(function () {}));
      list.forEach(function (a) {
        if (a.kind !== 'lp') return;
        jobs.push(TT.api('/api/wallet/' + a.wallet + '/lp', { quiet: true, timeout: 90000 }).then(function (d) {
          var off = d.positions.filter(function (p) { return p.liquidity > 0 && !p.inRange; });
          var hit = off.length > (a.out || 0);
          if (hit && !a.hit) TT.alerts.notify('LP range', off.length + ' position' + (off.length > 1 ? 's' : '') + ' out of range, ' + off[0].pair + ' on ' + off[0].dex + (off.length > 1 ? ' and others' : '') + ': earning nothing until the price returns.');
          if (hit !== !!a.hit) { a.hit = hit; changed = true; }
        }).catch(function () {}));
      });
      if (needS) jobs.push(TT.api('/api/stocks').then(function (d) {
        var byMint = {};
        (d.assets || []).forEach(function (as) { as.tokens.forEach(function (t) { byMint[t.mint] = t; }); });
        list.forEach(function (a) {
          if (a.kind !== 'stock') return;
          var t = byMint[a.mint];
          if (!t || t.premium == null) return;
          var hit = Math.abs(t.premium) * 100 > a.level;
          if (hit && !a.hit) TT.alerts.notify(t.symbol + ' gap', 'Trades ' + (t.premium * 100).toFixed(2) + '% from fair value, past your ' + a.level + '% line.');
          if (hit !== !!a.hit) { a.hit = hit; changed = true; }
        });
      }).catch(function () {}));
      Promise.all(jobs).then(done);
    },
    timer: null,
    start: function () {
      if (TT.alerts.timer || (!TT.alerts.all().length && !TT.watch.all().some(function (w) { return w.alert; }))) return;
      TT.alerts.timer = setInterval(TT.alerts.check, 120000);
      setTimeout(TT.alerts.check, 4000);
    }
  };

  /* ---------- Telegram link: the server keeps a copy of the alert rules and sends them with the tab closed ---------- */
  TT.tg = {
    get: function () { try { return JSON.parse(localStorage.getItem('tt-tg') || 'null'); } catch (e) { return null; } },
    set: function (v) { try { if (v) localStorage.setItem('tt-tg', JSON.stringify(v)); else localStorage.removeItem('tt-tg'); } catch (e) { /* full */ } },
    timer: null,
    sync: function (now) {
      var t = TT.tg.get();
      if (!t || !t.linked) return Promise.resolve(null);
      clearTimeout(TT.tg.timer);
      return new Promise(function (resolve) {
        TT.tg.timer = setTimeout(function () {
          TT.api('/api/tg/sync', { body: { code: t.code, alerts: TT.alerts.all(), watch: TT.watch.all() }, quiet: true }).then(function (r) {
            if (r && r.linked === false) { t.linked = false; TT.tg.set(t); }
            resolve(r);
          }).catch(function () { resolve(null); });
        }, now ? 0 : 800);
      });
    }
  };

  /* ---------- Jargon explained in place ----------
   * The first time a trading word appears in a panel it gets a dotted underline; hovering or tapping it shows what
   * it means in everyday words. Buttons, links, inputs, code and live tickers are left alone. */
  var JARGON = [
    ['round[- ]trips?', 'Buying and then selling straight back. The money that does not come back is the cost of trading.'],
    ['tolls?', 'Tolltale\'s word for what a trade costs you: fees plus the price moving against you while you trade.'],
    ['slippage', 'How far the price may move between your quote and your trade. Past that limit the trade cancels itself.'],
    ['price impact', 'How much your own trade pushes the price against you. Bigger trades in smaller pools push it more.'],
    ['liquidity', 'The money waiting in pools for people to trade against. More liquidity means cheaper, smoother trades.'],
    ['market caps?', 'The price times all the tokens on the market: what the whole token is worth today.'],
    ['FDV', 'Fully diluted value: the price times every token that will ever exist, including ones not released yet.'],
    ['exit capacity', 'The biggest amount you could sell at once while losing no more than a set share, like 3%.'],
    ['break[- ]even', 'How much the price must rise before you have made back what the trade cost you.'],
    ['ATR', 'Average true range: how much the price usually moves in that time, up or down.'],
    ['volatility', 'How much the price usually swings. High volatility means big moves both ways.'],
    ['drawdowns?', 'The biggest fall from a high point, before the price recovered.'],
    ['LVaR', 'Value at risk plus what selling everything would cost: a bad day with the exit counted.'],
    ['VaR', 'Value at risk: a loss you should not beat on most days. VaR 99% is a bad day you would see about once in 100 days.'],
    ['funding(?: rates?)?', 'A fee futures traders pay each other every few hours so the futures price stays close to the real price.'],
    ['APR', 'A yearly rate. 10% APR on $1,000 is about $100 over a year.'],
    ['open interest', 'The money in futures bets that are still open.'],
    ['OI', 'Open interest: the money in futures bets that are still open.'],
    ['perps?', 'Perpetual futures: bets on a price going up or down, with no end date.'],
    ['perpetuals?', 'Futures with no end date: bets on a price going up or down.'],
    ['basis', 'The gap between a futures price and the real price of the token.'],
    ['carry(?: trade)?', 'Owning a token and betting against it at the same time so price moves cancel out, and earning the funding fee.'],
    ['premium', 'How far a token trades above the real price of what it tracks, such as a share.'],
    ['impermanent loss', 'What you lose by putting two tokens in a pool instead of just holding them, when their prices move apart.'],
    ['LPs?', 'Liquidity providers: people who put their tokens in a pool for others to trade against, and earn fees for it.'],
    ['LSTs?', 'Liquid staking tokens: staked SOL that earns rewards and can still be traded.'],
    ['depegs?', 'When a coin meant to stay at $1 slips below $1.'],
    ['stablecoins?', 'A token built to stay at $1, like USDC. A digital dollar.'],
    ['sandwich(?:es|ed)?', 'A bot that trades just before and just after you, so you pay a worse price and it keeps the difference.'],
    ['MEV', 'Profit bots take by placing their trades around yours.'],
    ['Jito', 'A service most Solana validators run. Sending a swap through it keeps the swap private until it lands.'],
    ['priority fees?', 'An extra tip to the network so your transaction goes through faster when it is busy. Usually a fraction of a cent.'],
    ['Blinks?', 'A link that shows buy buttons wherever you share it, for example on X. Your wallet still signs.'],
    ['mint authority', 'The power to create more of a token. If someone still has it, they can make yours worth less.'],
    ['freeze authority', 'The power to freeze a token in your wallet so you cannot sell it.'],
    ['Token-2022', 'A newer kind of Solana token that can give its makers extra powers, like taking or freezing tokens.'],
    ['bonding curves?', 'How many new tokens launch: the price rises as people buy, until the token moves to a normal pool.'],
    ['graduat(?:ion|ed|es|e)', 'When a new token finishes its launch curve and moves to a normal trading pool.'],
    ['beta', 'How much a token tends to move when SOL moves 1%. A beta of 2 means about 2%.'],
    ['correlation', 'Whether two prices move together: 1 means always together, 0 means no link.'],
    ['tranches?', 'One piece of a big order split into smaller ones, so each piece moves the price less.'],
    ['bps', 'Basis points: hundredths of a percent. 100 bps is 1%.'],
    ['exit PnL', 'The profit you could actually take home today: profit on paper, minus what selling would cost right now.'],
    ['PnL', 'Profit and loss: what a trade or a wallet has made or lost.'],
    ['notional', 'The full size of a position in dollars, before any leverage.'],
    ['market value', 'The price times all the tokens on the market: what the whole token is worth today.'],
    ['CEX(?:es)?', 'A centralized exchange such as Binance or Coinbase, run by a company.'],
    ['DEX(?:es)?', 'A decentralized exchange: trading straight on the blockchain, through pools.'],
    ['RWAs?', 'Real-world assets, like shares or gold, turned into tokens.'],
    ['midpoint', 'The price halfway between what buyers pay and what sellers get: the fair price right now.'],
    ['Jupiter', 'The service that finds the cheapest way to trade any token on Solana. Tolltale gets its prices from it.'],
    ['CoinGecko', 'A crypto market data company. Tolltale reads its prices, pools, trades and wallet data.'],
    ['GeckoTerminal', 'CoinGecko\'s site for blockchain markets: every pool and trade.'],
    ['whales?', 'Someone who holds a very large amount of a token.'],
    ['snipers?', 'Wallets that bought in the first seconds after launch, almost always bots.'],
    ['bundled', 'Bought in the very same block as the launch, often by the creator\'s own wallets.'],
    ['fresh wallets?', 'A wallet whose first ever transaction was only days ago. Many of them at the top can mean one person spread out their tokens.'],
    ['GT Score', 'GeckoTerminal\'s 0 to 100 trust score for a token, from its pools, trading, holders and info.'],
    ['honeypot', 'A token you can buy but not sell.'],
    ['launchpad', 'Where a token was created, such as Pump.fun. Tokens trade on a price curve there before moving to a normal pool.'],
    ['all-time high', 'The highest price or value the token has ever had.'],
    ['OCO', 'One cancels the other: a take-profit and a stop-loss together. When one fills, the other is cancelled.'],
    ['trailing stops?', 'A stop-loss that moves up as the price rises, and stays put when it falls.'],
    ['stop[- ]loss(?:es)?', 'An order that sells automatically if the price falls to a level you pick.'],
    ['limit orders?', 'An order to sell (or buy) only at a set price or better. It waits until the market gets there.'],
    ['backtest(?:s|ing|er)?', 'Testing a trading rule on past prices to see how it would have done.'],
    ['concentrated liquidity', 'A pool position that only earns fees while the price stays inside a range you choose.'],
    ['out of range', 'The price has left a pool position\'s range, so it earns no fees until the price comes back.'],
    ['in range', 'The price is inside a pool position\'s range, so it earns fees.'],
    ['hedge', 'A second position that gains when your first one loses, to soften the blow.'],
    ['pools?', 'A pot of two tokens that people trade against. Most trades on Solana go through one.'],
    ['on-chain', 'Recorded on the blockchain itself, so anyone can check it.'],
    ['memecoins?', 'Tokens made for fun or hype, usually with no business behind them. Prices swing wildly.'],
    ['MCP', 'A standard way for AI assistants like Claude to use Tolltale\'s tools.'],
    ['API', 'A way for other programs to read Tolltale\'s numbers. Only for developers.'],
    ['CLI', 'A command-line tool for developers.'],
    ['Solana', 'A fast, cheap blockchain where these tokens live and trade.'],
    ['wallets?', 'An app such as Phantom that holds your tokens and approves your trades. Tolltale never holds your money.']
  ];
  var JRE = new RegExp('\\b(' + JARGON.map(function (j) { return j[0]; }).join('|') + ')\\b', 'i');
  var JPARTS = JARGON.map(function (j) { return new RegExp('^(?:' + j[0] + ')$', 'i'); });
  var JSKIP = 'a,button,input,textarea,select,option,label,code,pre,abbr,script,style,svg,h1,nav,.top,.sheet,.chip,.btn,.answer-card,[data-live-stats],[data-live-chart],.live-tape,[data-no-jargon],.tech-grid h3,#glossary,.tip-pop';
  function explain(root) {
    if (!root || !root.querySelectorAll) return;
    var walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT, null), nodes = [], n;
    while ((n = walker.nextNode())) {
      if (n.nodeValue.length > 2 && JRE.test(n.nodeValue) && n.parentNode && !n.parentNode.closest(JSKIP)) nodes.push(n);
    }
    nodes.forEach(function (node) {
      var box = node.parentNode.closest('section, .panel, .card, li, tr, .m-card') || root;
      var done = (box.getAttribute('data-jt') || '').split('|');
      var text = node.nodeValue, out = document.createDocumentFragment(), last = 0, re = new RegExp(JRE.source, 'gi'), m, changed = false;
      while ((m = re.exec(text))) {
        var k = -1;
        for (var i = 0; i < JPARTS.length; i++) { if (JPARTS[i].test(m[1])) { k = i; break; } }
        if (k < 0 || done.indexOf(String(k)) >= 0) continue;
        done.push(String(k));
        out.appendChild(document.createTextNode(text.slice(last, m.index)));
        var ab = document.createElement('abbr');
        ab.className = 'jt';
        ab.setAttribute('data-tip', JARGON[k][1]);
        ab.setAttribute('tabindex', '0');
        ab.textContent = m[1];
        out.appendChild(ab);
        last = m.index + m[1].length;
        changed = true;
      }
      if (!changed) return;
      out.appendChild(document.createTextNode(text.slice(last)));
      box.setAttribute('data-jt', done.join('|'));
      // Inside a flex or grid parent (a summary with an icon, a heading with an icon) every text piece would become its
      // own item and the sentence would break into columns: keep the sentence in one span.
      var disp = getComputedStyle(node.parentNode).display;
      if (/flex|grid/.test(disp)) {
        var keep = document.createElement('span');
        keep.appendChild(out);
        out = keep;
      }
      node.parentNode.replaceChild(out, node);
    });
  }
  function initJargon() {
    var main = document.querySelector('main') || document.body;
    explain(main);
    if (!window.MutationObserver) return;
    var pending = null;
    new MutationObserver(function (list) {
      if (list.every(function (r) { return r.target.closest && r.target.closest('abbr.jt'); })) return;
      clearTimeout(pending);
      pending = setTimeout(function () { explain(main); }, 500);
    }).observe(main, { childList: true, subtree: true });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initJargon); else initJargon();

  /* ---------- The straight answer (app/Answer.php) as a card ---------- */
  TT.answerHtml = function (d, opt) {
    opt = opt || {};
    var cls = { good: 'ans-good', careful: 'ans-careful', avoid: 'ans-avoid' }[d.verdict] || 'ans-careful';
    var word = { good: 'Good to go', careful: 'Be careful', avoid: 'Avoid' }[d.verdict] || '';
    var tg = opt.telegram ? '<a class="btn btn-line" href="' + TT.esc(opt.telegram) + '" target="_blank" rel="noopener">Open in Telegram</a>' : '';
    var icon = { good: '<path d="m5 12.5 4.5 4.5L19 7.5"/>', careful: '<path d="M12 4 2.5 20h19z"/><path d="M12 10v4.5M12 17.5v.01"/>', avoid: '<circle cx="12" cy="12" r="9"/><path d="M8.5 8.5l7 7M15.5 8.5l-7 7"/>' }[d.verdict] || '';
    var svg = '<svg class="ic ans-ic" viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' + icon + '</svg>';
    return '<div class="answer-card ' + cls + '"><p class="ans-kicker">' + svg + '<span class="ans-word">' + word + '</span>' +
      '<span class="muted small"> ' + TT.esc(d.symbol) + ', ' + TT.usd(d.usd, { cents: false }).replace(/<[^>]+>/g, '') + '</span></p>' +
      '<p class="ans-head">' + TT.esc(d.headline) + '</p><ul class="ans-lines">' + d.lines.map(function (l) {
        var warn = /^Watch out: /.test(l);
        return '<li class="' + (warn ? 'ans-warn' : '') + '">' + TT.esc(warn ? l.replace(/^Watch out: /, '') : l) + '</li>';
      }).join('') + '</ul><p class="ans-next">' + TT.esc(d.next) + '</p>' +
      (opt.actions === false ? '' : '<div class="acts">' + (opt.detail ? '<a class="btn btn-toll" href="' + TT.url('/token/' + d.mint) + '">See every detail</a>' : '') +
        '<a class="btn btn-line" href="' + TT.url('/profile#demo') + '">Practice with test money</a>' + tg + '</div>') + '</div>';
  };

  /* ---------- Watchlist (positions kept in this browser) ---------- */
  TT.watch = {
    all: function () { try { return JSON.parse(localStorage.getItem('tt-watch') || '[]'); } catch (e) { return []; } },
    save: function (list) { try { localStorage.setItem('tt-watch', JSON.stringify(list)); } catch (e) { /* full */ } TT.tg.sync(); },
    add: function (row) {
      var list = TT.watch.all().filter(function (r) { return r.mint !== row.mint; });
      row.added = Math.floor(Date.now() / 1000);
      list.unshift(row);
      TT.watch.save(list.slice(0, 50));
      if (row.alert && window.Notification && Notification.permission === 'default') Notification.requestPermission();
      TT.alerts.start();
    },
    remove: function (mint) { TT.watch.save(TT.watch.all().filter(function (r) { return r.mint !== mint; })); }
  };
  /* Loss for a sale of $usd on an exit curve [[usd, loss], ...], log-linear between points. */
  /**
   * Round trip at any size from a /tolls answer. Within the quoted sizes it interpolates the measured round trips;
   * past the largest one ($50,000) it uses the sell side, which is measured further (to $1M), and assumes the buy
   * side is as deep: 1 - (1 - sell loss)^2. Past the sell curve too, it returns null: the size is beyond any quote.
   */
  TT.rtAt = function (t, usd) {
    var rows = (t && t.rows || []).filter(function (r) { return r.ok; });
    if (!rows.length) return null;
    if (usd <= rows[0].usd) return rows[0].roundTrip;
    for (var i = 1; i < rows.length; i++) {
      if (usd <= rows[i].usd) {
        var a = rows[i - 1], b = rows[i], f = (Math.log(usd) - Math.log(a.usd)) / (Math.log(b.usd) - Math.log(a.usd));
        return a.roundTrip + f * (b.roundTrip - a.roundTrip);
      }
    }
    var L = TT.lossAt(t.exitPoints, usd);
    if (L == null) return null;
    return Math.max(rows[rows.length - 1].roundTrip, 1 - Math.pow(1 - Math.max(0, L), 2));
  };
  TT.lossAt = function (pts, usd) {
    if (!pts || !pts.length) return null;
    if (usd <= pts[0][0]) return pts[0][1];
    for (var i = 1; i < pts.length; i++) {
      if (usd <= pts[i][0]) {
        var a = pts[i - 1], b = pts[i], f = (Math.log(usd) - Math.log(a[0])) / (Math.log(b[0]) - Math.log(a[0]));
        return a[1] + f * (b[1] - a[1]);
      }
    }
    return null; // beyond the largest quoted size
  };
  /* Liquidity alerts: exit toll at a size, for explicit alerts and for watched positions. */
  TT.checkLiquidity = function () {
    var alerts = TT.alerts.all().filter(function (a) { return a.kind === 'toll'; });
    var watch = TT.watch.all().filter(function (w) { return w.alert; });
    var mints = {};
    alerts.forEach(function (a) { mints[a.mint] = 1; });
    watch.forEach(function (w) { mints[w.mint] = 1; });
    Object.keys(mints).slice(0, 8).forEach(function (m) {
      TT.api('/api/token/' + m + '/tolls').then(function (t) {
        var changed = false, list = TT.alerts.all();
        list.forEach(function (a) {
          if (a.kind !== 'toll' || a.mint !== m) return;
          var loss = TT.lossAt(t.exitPoints, a.usd);
          var hit = loss == null || loss * 100 > a.level;
          if (hit && !a.hit) TT.alerts.notify((a.symbol || 'Token') + ' liquidity', 'Selling $' + Math.round(a.usd).toLocaleString('en-US') + ' now costs ' + (loss == null ? 'more than the largest quote' : (loss * 100).toFixed(2) + '%') + ', past your ' + a.level + '% line.');
          if (hit !== !!a.hit) { a.hit = hit; changed = true; }
        });
        if (changed) { TT.alerts.save(list); document.dispatchEvent(new CustomEvent('tt:alerts')); }
        var wl = TT.watch.all(), wChanged = false;
        wl.forEach(function (w) {
          if (w.mint !== m || !w.alert || !t.refPrice) return;
          var loss = TT.lossAt(t.exitPoints, w.amount * t.refPrice);
          var hit = loss == null || loss * 100 > w.alert;
          if (hit && !w.hit) TT.alerts.notify(w.symbol + ' exit', 'Selling your ' + w.symbol + ' now costs ' + (loss == null ? 'more than the largest quote' : (loss * 100).toFixed(2) + '%') + '.');
          if (hit !== !!w.hit) { w.hit = hit; wChanged = true; }
        });
        if (wChanged) TT.watch.save(wl);
      }).catch(function () {});
    });
  };

  /* ---------- Journal ---------- */
  TT.journal = {
    all: function () { try { return JSON.parse(localStorage.getItem('tt-journal') || '[]'); } catch (e) { return []; } },
    add: function (row) {
      var list = TT.journal.all();
      list.unshift(row);
      try { localStorage.setItem('tt-journal', JSON.stringify(list.slice(0, 300))); } catch (e) { /* full */ }
    },
    update: function (sig, patch) {
      var list = TT.journal.all();
      list.forEach(function (r) { if (r.sig === sig) { for (var k in patch) r[k] = patch[k]; } });
      try { localStorage.setItem('tt-journal', JSON.stringify(list)); } catch (e) { /* full */ }
    }
  };

  /* ---------- Token logos ---------- */
  // A logo is an <img> when the URL is known, otherwise a monogram with a colour from the mint,
  // which the loader below swaps for the real image in one batched request.
  var logoCache = {};
  try { logoCache = JSON.parse(sessionStorage.getItem('tt-logos') || '{}'); } catch (e) { logoCache = {}; }
  TT.logo = function (mint, symbol, url, size) {
    size = size || 26;
    var u = url || (mint && logoCache[mint]) || '';
    var sym = String(symbol || '?').replace(/^\$/, '');
    // The handler is fixed text; the symbol and mint travel as escaped attributes, so a token name cannot become code.
    if (u) return '<img class="logo" src="' + TT.esc(u) + '" alt="" width="' + size + '" height="' + size + '" loading="lazy" decoding="async" data-sym="' + TT.esc(sym) + '" data-mint="' + TT.esc(mint || '') + '" onerror="TT.logoFailed(this)">';
    return TT.monogram(sym, mint, size, mint && logoCache[mint] !== null);
  };
  /** A link from upstream data, kept only when it is a plain http(s) address (never javascript: or data:). */
  TT.httpUrl = function (u) { return typeof u === 'string' && /^https?:\/\/[^\s"'<>`]{1,500}$/i.test(u.trim()) ? u.trim() : null; };
  TT.logoFailed = function (img) {
    img.replaceWith(TT.monogramEl(img.getAttribute('data-sym') || '?', img.getAttribute('data-mint') || '', +img.getAttribute('width') || 26));
  };
  function hue(s) { var h = 0; for (var i = 0; i < (s || '').length; i++) h = (h * 31 + s.charCodeAt(i)) % 360; return h; }
  TT.monogram = function (sym, mint, size, pending) {
    var t = String(sym || '?').replace(/[^A-Za-z0-9]/g, '').slice(0, 2).toUpperCase() || '?';
    return '<span class="logo mono" style="--h:' + hue(mint || sym) + ';width:' + size + 'px;height:' + size + 'px;font-size:' + Math.round(size * 0.38) + 'px"' + (pending && mint ? ' data-logo=\"' + TT.esc(mint) + '\"' : '') + ' aria-hidden="true">' + TT.esc(t) + '</span>';
  };
  TT.monogramEl = function (sym, mint, size) {
    var d = document.createElement('span');
    d.innerHTML = TT.monogram(sym, mint, size, false);
    return d.firstChild;
  };
  var logoQueue = {}, logoTimer = null;
  function queueLogos(root) {
    var els = (root.querySelectorAll ? root.querySelectorAll('[data-logo]') : []);
    for (var i = 0; i < els.length; i++) logoQueue[els[i].getAttribute('data-logo')] = 1;
    if (root.getAttribute && root.getAttribute('data-logo')) logoQueue[root.getAttribute('data-logo')] = 1;
    clearTimeout(logoTimer);
    logoTimer = setTimeout(flushLogos, 120);
  }
  function flushLogos() {
    var mints = Object.keys(logoQueue).filter(function (m) { return !(m in logoCache); }).slice(0, 60);
    logoQueue = {};
    if (!mints.length) { applyLogos(); return; }
    fetch(TT.url('/api/logos?m=' + mints.join(','))).then(function (r) { return r.json(); }).then(function (d) {
      mints.forEach(function (m) { logoCache[m] = d[m] || null; });
      try { sessionStorage.setItem('tt-logos', JSON.stringify(logoCache)); } catch (e) { /* full */ }
      applyLogos();
    }).catch(function () {});
  }
  function applyLogos() {
    TT.$$('[data-logo]').forEach(function (el) {
      var m = el.getAttribute('data-logo'), u = logoCache[m];
      if (u) {
        var img = new Image();
        img.className = 'logo';
        img.alt = '';
        img.width = img.height = el.offsetWidth || 26;
        img.onload = function () { if (el.parentNode) el.parentNode.replaceChild(img, el); };
        img.src = u;
      } else if (u === null) {
        el.removeAttribute('data-logo');
      }
    });
  }

  /* ---------- Token picker: suggestions with logos as you type ---------- */
  // Wraps an input: typing a ticker, a name or a mint shows matching Solana tokens; picking one stores
  // its mint on the input (dataset.mint) and calls onPick({mint, symbol, name, image}).
  TT.tokenPicker = function (input, onPick) {
    var wrap = document.createElement('div');
    wrap.className = 'picker';
    input.parentNode.insertBefore(wrap, input);
    wrap.appendChild(input);
    var box = document.createElement('div');
    box.className = 'suggest';
    box.setAttribute('role', 'listbox');
    box.hidden = true;
    wrap.appendChild(box);
    input.setAttribute('autocomplete', 'off');
    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-expanded', 'false');
    var items = [], sel = -1, timer = null, seq = 0;
    function close() { box.hidden = true; sel = -1; input.setAttribute('aria-expanded', 'false'); }
    function pick(t) {
      input.value = t.symbol + '  ' + t.name;
      input.dataset.mint = t.mint;
      input.dataset.symbol = t.symbol;
      close();
      if (onPick) onPick(t);
    }
    function render() {
      // Results that come back after the field was left (the form was sent, or the reader moved on) stay closed.
      if (document.activeElement !== input) { close(); return; }
      var dup = sameNames(items);
      box.innerHTML = items.length ? items.map(function (t, i) {
        return '<button type="button" role="option" data-i="' + i + '"' + (i === sel ? ' aria-selected="true"' : '') + '>' + TT.logo(t.mint, t.symbol, t.image, 24) +
          '<span><b>' + TT.esc(t.symbol) + '</b> <span class="muted">' + TT.esc(t.name) + '</span>' + dup[i] + '</span><span class="meta">' + (t.volume24h != null ? TT.usd(t.volume24h, { compact: true }) + ' vol' : t.rank ? 'rank #' + t.rank : '') + '</span></button>';
      }).join('') : '<p class="muted">No Solana token matches. Check the spelling, or paste the token address.</p>';
      box.hidden = false;
      input.setAttribute('aria-expanded', 'true');
      TT.$$('[data-i]', box).forEach(function (b) { b.addEventListener('mousedown', function (e) { e.preventDefault(); pick(items[+b.getAttribute('data-i')]); }); });
    }
    input.addEventListener('input', function () {
      delete input.dataset.mint;
      var q = input.value.trim(), my = ++seq;
      clearTimeout(timer);
      if (q.length < 1) { close(); return; }
      timer = setTimeout(function () {
        if (document.activeElement !== input) return;
        box.innerHTML = '<p class="loading-note" style="margin:8px">Searching Solana tokens</p>';
        box.hidden = false;
        TT.api('/api/search?q=' + encodeURIComponent(q)).then(function (d) {
          if (my !== seq) return;
          if (d.type === 'token') {
            return TT.api('/api/token/' + d.address).then(function (ov) {
              items = [{ mint: d.address, symbol: ov.token.symbol, name: ov.token.name, image: ov.token.image, volume24h: ov.token.volume24h }];
              sel = 0;
              render();
            });
          }
          items = (d.results || []).slice(0, 8);
          sel = items.length ? 0 : -1;
          render();
        }).catch(function () { box.innerHTML = '<p class="err" style="margin:8px">Search failed. Try again.</p>'; });
      }, q.length < 2 ? 350 : 220);
    });
    input.addEventListener('keydown', function (e) {
      if (box.hidden || !items.length) return;
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault();
        sel = (sel + (e.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length;
        render();
      } else if (e.key === 'Enter' && sel >= 0) {
        e.preventDefault();
        pick(items[sel]);
      } else if (e.key === 'Escape') {
        close();
      }
    });
    input.addEventListener('blur', function () { setTimeout(close, 150); });
    return { pick: pick, close: function () { seq++; clearTimeout(timer); close(); } };
  };

  /* ---------- Wide tables ----------
   * On a phone a table can be wider than the screen. Every .table-wrap gets an outer box (.tw) that knows whether its
   * table scrolls sideways: a fade on the side with more to see, and the first column (the token, the trade, the
   * venue) held in place while the rest slides under it, when it is narrow enough to leave room. A table that fits is
   * left to the page, so a long table's header row can stay in view (table.sticky-head). */
  function bgOf(el) {
    for (var n = el; n && n.nodeType === 1; n = n.parentElement) {
      var c = getComputedStyle(n).backgroundColor;
      if (c && c !== 'transparent' && !/^rgba\([^)]*,\s*0\)$/.test(c)) return c;
    }
    return '';
  }
  function twEdges(tw) {
    var w = tw._w, x = w.scrollLeft, max = w.scrollWidth - w.clientWidth;
    tw.classList.toggle('more-l', x > 2);
    tw.classList.toggle('more-r', x < max - 2);
  }
  function twUpdate(tw) {
    var w = tw._w;
    if (!w || !w.isConnected || !w.offsetParent) return;
    var wide = w.scrollWidth > w.clientWidth + 2;
    var first = w.querySelector('thead th:first-child') || w.querySelector('tr > :first-child');
    tw.classList.toggle('can-scroll', wide);
    tw.classList.toggle('fits', !wide);
    tw.classList.toggle('sticky1', !!(wide && first && first.offsetWidth <= w.clientWidth * 0.46));
    tw.classList.toggle('has-sticky-head', !!w.querySelector('table.sticky-head'));
    twEdges(tw);
  }
  TT.tables = function (root) {
    TT.$$('.table-wrap', root || document).forEach(function (w) {
      var tw = w.parentElement;
      if (!tw || !tw.classList.contains('tw')) {
        tw = document.createElement('div');
        tw.className = 'tw';
        w.parentNode.insertBefore(tw, w);
        tw.appendChild(w);
      }
      if (tw._w !== w) {
        tw._w = w;
        var ticking = false;
        w.addEventListener('scroll', function () {
          if (ticking) return;
          ticking = true;
          requestAnimationFrame(function () { ticking = false; twEdges(tw); });
        }, { passive: true });
      }
      var bg = bgOf(tw.parentElement);
      if (bg) tw.style.setProperty('--tw-bg', bg);
      twUpdate(tw);
    });
  };
  var tablesTimer = null;
  function tablesSoon() { clearTimeout(tablesTimer); tablesTimer = setTimeout(function () { TT.tables(); }, 80); }

  /* ---------- Row entrance: any table row a script adds fades in after the one before ---------- */
  function initRowMotion() {
    if (!window.MutationObserver) return;
    new MutationObserver(function (muts) {
      var tables = false;
      muts.forEach(function (m) {
        for (var a = 0; a < m.addedNodes.length; a++) {
          var n = m.addedNodes[a];
          if (n.nodeType !== 1) continue;
          queueLogos(n);
          if (!tables && (n.tagName === 'TR' || n.tagName === 'TABLE' || (n.querySelector && n.querySelector('table')))) tables = true;
        }
        if (m.target.tagName !== 'TBODY') return;
        var rows = Array.prototype.filter.call(m.addedNodes, function (n) { return n.tagName === 'TR' && !n.classList.contains('skel-row'); });
        rows.slice(0, 40).forEach(function (tr, i) { tr.style.setProperty('--i', i); tr.classList.add('in'); });
      });
      if (tables) tablesSoon();
    }).observe(document.body, { childList: true, subtree: true });
  }

  /* ---------- Boot ---------- */
  function boot() {
    initRowMotion();
    initMotion();
    initTheme();
    initSearch();
    initWallet();
    label();
    TT.tables();
    // Tables measure again when the screen turns, the theme changes, or a tab or folded panel opens.
    window.addEventListener('resize', tablesSoon);
    document.addEventListener('tt:theme', tablesSoon);
    document.addEventListener('click', tablesSoon);
    TT.$$('[data-copy]').forEach(function (b) { b.addEventListener('click', function () { TT.copy(b.getAttribute('data-copy')); }); });
    // Guides: any [data-guide] button opens its text in the sheet. The page guide sits under the intro.
    document.addEventListener('click', function (e) {
      var b = e.target.closest ? e.target.closest('[data-guide]') : null;
      if (!b) return;
      var tp = document.getElementById(b.getAttribute('data-guide'));
      if (!tp) return;
      e.preventDefault();
      TT.openSheet(tp.getAttribute('data-title') || 'Guide', tp.innerHTML, { wide: true });
    });
    var pg = TT.$('[data-page-guide]'), acts = TT.$('.tok-actions'), intro = TT.$('.intro') || TT.$('.hero-copy') || TT.$('.prose');
    if (pg && TT.$('.hero-new')) {
      pg = null;
    }
    if (pg && acts) {
      // Token pages: next to Buy, Watch, Compare and Share.
      acts.insertAdjacentHTML('beforeend', pg.innerHTML);
      acts.lastElementChild.classList.add('guide-btn-lg');
    } else if (pg && intro) {
      var wrap = document.createElement('p');
      wrap.className = 'page-guide';
      wrap.innerHTML = pg.innerHTML;
      var lede = TT.$('.lede', intro);
      if (lede) lede.insertAdjacentElement('afterend', wrap); else intro.appendChild(wrap);
    }
    var tpl = TT.$('#desks-tpl');
    if (tpl) TT.$$('[data-desks]').forEach(function (d) { d.addEventListener('click', function () { TT.openSheet('More pages and settings', tpl.innerHTML); }); });
    document.addEventListener('click', function (e) {
      if (e.target.closest('[data-theme-flip]')) {
        var t = TT.$('[data-theme-toggle]');
        if (t) t.click();
        return;
      }
      var x = e.target.closest('[data-expand]');
      if (!x) return;
      var box = x.closest('[data-expandable]');
      if (!box) return;
      var open = box.classList.toggle('expanded');
      x.setAttribute('aria-expanded', open ? 'true' : 'false');
      x.textContent = open ? x.getAttribute('data-less') : x.getAttribute('data-more');
    });
    TT.alerts.start();
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
})();
