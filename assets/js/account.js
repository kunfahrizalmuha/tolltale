/* Account: the Tolltale wallet (a Solana keypair made and kept in this browser) and the demo account (test SOL
   and USDC for practice trades on live quotes). Everything here lives in this browser's storage only. */
(function () {
  'use strict';
  var TT = window.TT, $ = TT.$, $$ = TT.$$;
  var KEY = 'tt-local-wallet', DEMO = 'tt-demo';
  var USDC = 'EPjFWdd5AufqSSqeM2qN1xzybapC8G4wEGGkZwyTDt1v';
  var DEMO_SOL = 10, DEMO_USDC = 1000;

  function read(k) { try { return JSON.parse(localStorage.getItem(k) || 'null'); } catch (e) { return null; } }
  function write(k, v) { try { localStorage.setItem(k, JSON.stringify(v)); return true; } catch (e) { return false; } }
  // Ask the browser to keep this site's storage through clean-ups (granted silently on most browsers).
  function persist() { try { if (navigator.storage && navigator.storage.persist) navigator.storage.persist(); } catch (e) { /* not supported */ } }

  /* ---------- Small byte helpers ---------- */
  var B58 = '123456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';
  TT.b58decode = function (s) {
    var bytes = [0];
    for (var i = 0; i < s.length; i++) {
      var v = B58.indexOf(s[i]);
      if (v < 0) throw new Error('That is not a valid key: it has characters a Solana key never uses.');
      var carry = v;
      for (var j = 0; j < bytes.length; j++) { carry += bytes[j] * 58; bytes[j] = carry & 0xff; carry >>= 8; }
      while (carry > 0) { bytes.push(carry & 0xff); carry >>= 8; }
    }
    for (var k = 0; k < s.length && s[k] === '1'; k++) bytes.push(0);
    return new Uint8Array(bytes.reverse());
  };
  function b64(bytes) { var s = ''; for (var i = 0; i < bytes.length; i++) s += String.fromCharCode(bytes[i]); return btoa(s); }
  function unb64(s) { return TT.b64bytes(s); }
  function eq(a, b) { if (a.length !== b.length) return false; for (var i = 0; i < a.length; i++) if (a[i] !== b[i]) return false; return true; }
  function readLen(b, o) { var len = 0, shift = 0, x; do { x = b[o++]; len |= (x & 0x7f) << shift; shift += 7; } while (x & 0x80); return [len, o]; }

  var naclP = null;
  /*
   * A 64 byte secret key from a backup file (a JSON list of 64 numbers) or a pasted base58 key. Everything else is
   * refused with what it looks like instead; a 32 byte value is a wallet address, never a key.
   */
  function readSecret(t) {
    if (!t) throw new Error('Paste your secret key or choose your backup file.');
    if (/^[a-z]+(\s+[a-z]+){11,23}$/i.test(t)) {
      throw new Error('That looks like a recovery phrase. Tolltale takes a private key instead: in Phantom, open Settings, Manage Accounts, pick the account, then Show Private Key.');
    }
    var sk;
    if (t[0] === '[' || t[0] === '{') {
      var v = null;
      try { v = JSON.parse(t); } catch (e) { v = null; }
      if (v && v.app === 'tolltale') throw new Error('That is a Tolltale profile export. Import it on the Profile page: Your data, Import a copy.');
      var bytes = Array.isArray(v) && v.length === 64 && v.every(function (x) { return x === Math.floor(x) && x >= 0 && x <= 255; });
      if (!bytes) throw new Error('That file is not a Solana key backup: a backup holds a list of 64 numbers from 0 to 255.');
      sk = new Uint8Array(v);
    } else {
      sk = TT.b58decode(t.replace(/\s+/g, ''));
    }
    if (sk.length === 32) throw new Error('That is a wallet address, not a secret key. The secret key is about twice as long.');
    if (sk.length !== 64) throw new Error('A Solana secret key is 64 bytes; this one is ' + sk.length + '. Check that you copied all of it.');
    return sk;
  }
  function nacl() {
    if (window.nacl && window.nacl.sign) return Promise.resolve(window.nacl);
    if (!naclP) naclP = new Promise(function (res, rej) {
      var s = document.createElement('script');
      s.src = TT.url('/assets/js/vendor/nacl.min.js');
      s.onload = function () { res(window.nacl); };
      s.onerror = function () { naclP = null; rej(new Error('Could not load the signing code. Check your connection.')); };
      document.head.appendChild(s);
    });
    return naclP;
  }

  /* ---------- Password protection (PBKDF2 + AES-GCM, in the browser) ---------- */
  var ITER = 210000;
  function aesKey(password, salt) {
    var enc = new TextEncoder().encode(password);
    return crypto.subtle.importKey('raw', enc, 'PBKDF2', false, ['deriveKey']).then(function (k) {
      return crypto.subtle.deriveKey({ name: 'PBKDF2', salt: salt, iterations: ITER, hash: 'SHA-256' }, k, { name: 'AES-GCM', length: 256 }, false, ['encrypt', 'decrypt']);
    });
  }
  function seal(sk, password) {
    var salt = crypto.getRandomValues(new Uint8Array(16)), iv = crypto.getRandomValues(new Uint8Array(12));
    return aesKey(password, salt).then(function (k) { return crypto.subtle.encrypt({ name: 'AES-GCM', iv: iv }, k, sk); })
      .then(function (ct) { return { s: b64(salt), iv: b64(iv), ct: b64(new Uint8Array(ct)), it: ITER }; });
  }
  function open(enc, password) {
    return aesKey(password, unb64(enc.s)).then(function (k) { return crypto.subtle.decrypt({ name: 'AES-GCM', iv: unb64(enc.iv) }, k, unb64(enc.ct)); })
      .then(function (pt) { return new Uint8Array(pt); }, function () { throw new Error('Wrong password.'); });
  }
  var canEncrypt = !!(window.crypto && crypto.subtle && window.isSecureContext !== false);

  /* ---------- The Tolltale wallet ---------- */
  var unlocked = null; // the secret key, in memory for this tab only
  var LOCAL = { name: 'Tolltale wallet', local: true, icon: null, features: {} };
  function store(address, sk, password) {
    var rec = { v: 1, address: address, created: Math.floor(Date.now() / 1000), backedUp: false };
    var p = password ? seal(sk, password).then(function (enc) { rec.enc = enc; return rec; }) : Promise.resolve((rec.sk = TT.b58encode(sk), rec));
    return p.then(function (r) {
      if (!write(KEY, r)) throw new Error('This browser would not save the wallet (private window or storage full).');
      unlocked = sk;
      persist();
      return r;
    });
  }
  function connectLocal(rec) {
    TT.setWallet(LOCAL, { address: rec.address });
  }
  TT.local = {
    get: function () { return read(KEY); },
    create: function (password) {
      return nacl().then(function (n) {
        var kp = n.sign.keyPair();
        return store(TT.b58encode(kp.publicKey), kp.secretKey, password);
      }).then(function (rec) { connectLocal(rec); return rec; });
    },
    restore: function (text, password) {
      return nacl().then(function (n) {
        var sk = readSecret(String(text || '').trim());
        // The second half of a secret key is the public key of the first half; a key whose halves differ would sign
        // for an address it does not own, and every transaction would be refused.
        if (!eq(n.sign.keyPair.fromSeed(sk.slice(0, 32)).publicKey, sk.slice(32))) {
          throw new Error('This key is damaged: its two halves do not belong together. Use the original backup file, or export the key from your wallet again.');
        }
        var kp = n.sign.keyPair.fromSecretKey(sk);
        return store(TT.b58encode(kp.publicKey), kp.secretKey, password);
      }).then(function (rec) { rec.backedUp = true; write(KEY, rec); connectLocal(rec); return rec; });
    },
    unlock: function () {
      var rec = read(KEY);
      if (!rec) return Promise.reject(new Error('No Tolltale wallet in this browser.'));
      if (unlocked) return Promise.resolve(unlocked);
      if (rec.sk) { unlocked = TT.b58decode(rec.sk); return Promise.resolve(unlocked); }
      return askPassword(rec);
    },
    lock: function () { unlocked = null; },
    isLocked: function () { var r = read(KEY); return !!(r && r.enc && !unlocked); },
    secret: function () { return TT.local.unlock().then(function (sk) { return TT.b58encode(sk); }); },
    backupFile: function () {
      return TT.local.unlock().then(function (sk) {
        var rec = read(KEY), arr = Array.prototype.slice.call(sk);
        var blob = new Blob([JSON.stringify(arr)], { type: 'application/json' });
        var a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = 'tolltale-wallet-' + rec.address.slice(0, 6) + '.json';
        document.body.appendChild(a);
        a.click();
        setTimeout(function () { URL.revokeObjectURL(a.href); a.parentNode.removeChild(a); }, 500);
        TT.local.markBackedUp();
      });
    },
    markBackedUp: function () { var r = read(KEY); if (r && !r.backedUp) { r.backedUp = true; write(KEY, r); document.dispatchEvent(new CustomEvent('tt:local')); } },
    setPassword: function (password) {
      return TT.local.unlock().then(function (sk) {
        var rec = read(KEY);
        if (!password) { delete rec.enc; rec.sk = TT.b58encode(sk); write(KEY, rec); return rec; }
        return seal(sk, password).then(function (enc) { rec.enc = enc; delete rec.sk; write(KEY, rec); return rec; });
      });
    },
    remove: function () {
      var rec = read(KEY);
      try { localStorage.removeItem(KEY); } catch (e) { /* ignore */ }
      unlocked = null;
      if (rec && TT.wallet.address === rec.address) TT.disconnect();
    },
    /* Signs the transaction's message for this wallet's signature slot, then sends it through Tolltale's relay. */
    signAndSend: function (txB64, opt) {
      return TT.local.sign(txB64).then(function (signed) {
        return TT.api('/api/tx/send', { body: { transaction: signed, protected: !!(opt && opt.protected) }, timeout: 40000 });
      }).then(function (r) { return r.signature; });
    },
    /* Signs a message with the wallet key; the signature in base58. */
    signMessage: function (bytes) {
      return Promise.all([nacl(), TT.local.unlock()]).then(function (r) { return TT.b58encode(r[0].sign.detached(bytes, r[1])); });
    },
    /* Signs without sending: the signed transaction in base64. */
    sign: function (txB64) {
      var rec = read(KEY);
      return Promise.all([nacl(), TT.local.unlock()]).then(function (r) {
        var n = r[0], sk = r[1];
        var tx = TT.b64bytes(txB64), x = readLen(tx, 0), nsig = x[0], sigAt = x[1], msgAt = sigAt + 64 * nsig;
        var msg = tx.slice(msgAt), p = (msg[0] & 0x80) ? 1 : 0;
        var required = msg[p], y = readLen(msg, p + 3), nkeys = y[0], keysAt = y[1];
        var me = TT.b58decode(rec.address), slot = -1;
        for (var i = 0; i < Math.min(required, nkeys); i++) {
          if (eq(msg.slice(keysAt + 32 * i, keysAt + 32 * i + 32), me)) { slot = i; break; }
        }
        if (slot < 0) throw new Error('This transaction is not for this wallet.');
        tx.set(n.sign.detached(msg, sk), sigAt + 64 * slot);
        return b64(tx);
      });
    }
  };

  function askPassword(rec) {
    return new Promise(function (resolve, reject) {
      TT.openSheet('Unlock your Tolltale wallet', '<form class="acct-form" data-unlock><p class="muted small">Enter the password you chose for ' + TT.esc(TT.short(rec.address)) + '. It stays unlocked until you close this tab.</p>' +
        '<label>Password<input type="password" autocomplete="current-password" data-pw required></label><p class="err small" data-pw-err hidden></p>' +
        '<button class="btn btn-toll btn-block" type="submit">Unlock</button></form>');
      var f = $('[data-unlock]');
      $('[data-pw]', f).focus();
      var done = false;
      f.addEventListener('submit', function (e) {
        e.preventDefault();
        var btn = $('button', f);
        btn.setAttribute('aria-busy', 'true');
        open(rec.enc, $('[data-pw]', f).value).then(function (sk) {
          unlocked = sk;
          done = true;
          TT.closeSheet();
          resolve(sk);
        }).catch(function (err) {
          btn.removeAttribute('aria-busy');
          var m = $('[data-pw-err]', f);
          m.hidden = false;
          m.textContent = err.message;
        });
      });
      var watch = setInterval(function () {
        if (done) { clearInterval(watch); return; }
        if (TT.$('#wallet-sheet').hidden) { clearInterval(watch); reject(new Error('The wallet stayed locked.')); }
      }, 400);
    });
  }

  /* ---------- Wallet sheet screens ---------- */
  TT.local.sheetHtml = function () {
    var rec = read(KEY);
    return '<p class="sheet-sec">A wallet made here</p>' +
      (rec ? '<button class="wallet-opt" type="button" data-local-use><span class="lw-dot" aria-hidden="true"></span>Use my Tolltale wallet<span class="meta mono">' + TT.esc(TT.short(rec.address)) + '</span></button>' : '') +
      (rec ? '' : '<button class="wallet-opt wallet-new" type="button" data-local-create><span class="lw-plus" aria-hidden="true">+</span>Create a new wallet<span class="meta">one click, free</span></button>') +
      '<button class="wallet-opt" type="button" data-local-restore>Restore a wallet from its backup</button>';
  };
  TT.local.bindSheet = function (list) {
    var u = $('[data-local-use]', list), c = $('[data-local-create]', list), r = $('[data-local-restore]', list);
    if (u) u.addEventListener('click', function () {
      var rec = read(KEY);
      connectLocal(rec);
      TT.closeSheet();
      TT.toast('Connected your Tolltale wallet: ' + TT.short(rec.address));
    });
    if (c) c.addEventListener('click', createScreen);
    if (r) r.addEventListener('click', restoreScreen);
  };
  function createScreen() {
    TT.openSheet('Create a Tolltale wallet', '<form class="acct-form" data-create>' +
      '<p>A new Solana wallet, made in this browser in one click. It stays saved here when you close the tab or restart the computer, and works on every Tolltale page.</p>' +
      '<ul class="acct-notes"><li>The secret key never leaves this browser. Tolltale cannot see it or recover it.</li><li>Anyone using this browser profile could use it. Keep small amounts here; use Phantom or a hardware wallet for savings.</li><li>If this browser\'s data is cleared, the backup file is the only way back in.</li></ul>' +
      (canEncrypt ? '<label>Password (recommended)<input type="password" autocomplete="new-password" data-pw1 placeholder="At least 8 characters"></label><label>Repeat the password<input type="password" autocomplete="new-password" data-pw2></label>' : '<p class="muted small">Password protection needs a secure (https) page.</p>') +
      '<label class="check"><input type="checkbox" data-ok> I will save the backup file on the next screen</label>' +
      '<p class="err small" data-c-err hidden></p><button class="btn btn-toll btn-block" type="submit">Create and connect</button></form>', { wide: true });
    var f = $('[data-create]');
    f.addEventListener('submit', function (e) {
      e.preventDefault();
      var p1 = $('[data-pw1]', f) ? $('[data-pw1]', f).value : '', p2 = $('[data-pw2]', f) ? $('[data-pw2]', f).value : '', err = $('[data-c-err]', f);
      var fail = function (m) { err.hidden = false; err.textContent = m; };
      if (!$('[data-ok]', f).checked) return fail('Tick the box: the backup is your only way back in.');
      if (p1 && p1.length < 8) return fail('Use at least 8 characters, or leave the password empty.');
      if (p1 !== p2) return fail('The two passwords do not match.');
      var btn = $('button[type=submit]', f);
      btn.setAttribute('aria-busy', 'true');
      TT.local.create(p1).then(function (rec) { backupScreen(rec, true); }).catch(function (x) { btn.removeAttribute('aria-busy'); fail(x.message); });
    });
  }
  function backupScreen(rec, fresh) {
    TT.openSheet(fresh ? 'Your wallet is ready: save the backup' : 'Back up your Tolltale wallet', '<div class="acct-form">' +
      '<p class="muted small">Address (share this to receive SOL or tokens)</p><p class="addr-box"><span class="mono">' + TT.esc(rec.address) + '</span><button class="btn btn-line btn-sm" type="button" data-copy-addr>Copy</button></p>' +
      '<p><b>Save the backup now.</b> It is a small file with your secret key. Keep it somewhere safe, offline if you can. Anyone with it controls the wallet.</p>' +
      '<div class="empty-act"><button class="btn btn-toll" type="button" data-dl>Download backup file</button><button class="btn btn-line" type="button" data-show>Show secret key</button></div>' +
      '<div data-secret hidden></div>' +
      '<p class="muted small">The secret key also imports into Phantom or Solflare (Import private key). The file works with the Solana command line.</p>' +
      '<button class="btn btn-line btn-block" type="button" data-done>' + (fresh ? 'I saved it, take me back' : 'Close') + '</button></div>', { wide: true });
    var box = TT.$('#wallet-sheet');
    $('[data-copy-addr]', box).addEventListener('click', function () { TT.copy(rec.address); });
    $('[data-dl]', box).addEventListener('click', function () { TT.local.backupFile().then(function () { TT.toast('Backup file saved. Keep it safe.'); }).catch(function (e) { TT.toast(e.message, true); }); });
    $('[data-show]', box).addEventListener('click', function () {
      TT.local.secret().then(function (s) {
        var el = $('[data-secret]', box);
        el.hidden = false;
        el.innerHTML = '<p class="secret mono">' + TT.esc(s) + '</p><button class="btn btn-line btn-sm" type="button" data-copy-sk>Copy secret key</button>';
        $('[data-copy-sk]', el).addEventListener('click', function () { TT.copy(s); TT.local.markBackedUp(); });
      }).catch(function (e) { TT.toast(e.message, true); });
    });
    $('[data-done]', box).addEventListener('click', function () { TT.closeSheet(); if (fresh) TT.toast('Tolltale wallet connected: ' + TT.short(rec.address)); });
  }
  TT.local.backupScreen = function () { var r = read(KEY); if (r) backupScreen(r, false); };
  function restoreScreen() {
    TT.openSheet('Restore a Tolltale wallet', '<form class="acct-form" data-restore>' +
      '<p>Choose the backup file, or paste the secret key (the long code from Show secret key).</p>' +
      '<label>Backup file<input type="file" accept=".json,application/json" data-file></label>' +
      '<label>Or paste the secret key<textarea rows="3" spellcheck="false" autocomplete="off" data-sk></textarea></label>' +
      (canEncrypt ? '<label>New password (recommended)<input type="password" autocomplete="new-password" data-pw1></label>' : '') +
      '<p class="err small" data-r-err hidden></p><button class="btn btn-toll btn-block" type="submit">Restore and connect</button></form>', { wide: true });
    var f = $('[data-restore]'), fromFile = '', reading = Promise.resolve();
    $('[data-file]', f).addEventListener('change', function (e) {
      var file = e.target.files && e.target.files[0];
      fromFile = '';
      if (!file) return;
      // Restore waits for the file, so a quick tap on the button never restores from an empty field instead.
      reading = new Promise(function (done) {
        var rd = new FileReader();
        rd.onload = function () { fromFile = String(rd.result || ''); done(); };
        rd.onerror = function () { done(); };
        rd.readAsText(file);
      });
    });
    f.addEventListener('submit', function (e) {
      e.preventDefault();
      var err = $('[data-r-err]', f), btn = $('button[type=submit]', f), pw = $('[data-pw1]', f) ? $('[data-pw1]', f).value : '';
      if (pw && pw.length < 8) { err.hidden = false; err.textContent = 'Use at least 8 characters, or leave the password empty.'; return; }
      if (read(KEY) && !confirm('This replaces the Tolltale wallet already in this browser. Make sure that one is backed up. Continue?')) return;
      btn.setAttribute('aria-busy', 'true');
      reading.then(function () { return TT.local.restore(fromFile || $('[data-sk]', f).value, pw); }).then(function (rec) {
        TT.closeSheet();
        TT.toast('Wallet restored and connected: ' + TT.short(rec.address));
      }).catch(function (x) { btn.removeAttribute('aria-busy'); err.hidden = false; err.textContent = x.message; });
    });
  }
  TT.local.createScreen = createScreen;
  TT.local.restoreScreen = restoreScreen;

  // Reconnect the Tolltale wallet used last time (no prompt: the key is here already).
  (function () {
    var saved = read('tt-wallet'), rec = read(KEY);
    if (saved && rec && saved.name === LOCAL.name && saved.address === rec.address) {
      var go = function () { if (!TT.wallet.address) TT.setWallet(LOCAL, { address: rec.address }, true); };
      if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { setTimeout(go, 0); }); else setTimeout(go, 0);
    }
  })();

  /* ---------- Demo account ---------- */
  function fresh() {
    var b = {};
    b[TT.MINT_SOL] = DEMO_SOL;
    b[USDC] = DEMO_USDC;
    var meta = {};
    meta[TT.MINT_SOL] = { symbol: 'SOL' };
    meta[USDC] = { symbol: 'USDC' };
    return { v: 1, on: true, created: Math.floor(Date.now() / 1000), start: { sol: DEMO_SOL, usdc: DEMO_USDC, solPrice: null }, bal: b, meta: meta, trades: [] };
  }
  function pill() {
    var on = TT.demo.isOn();
    document.body.classList.toggle('demo-on', on);
    TT.$$('[data-demo-pill]').forEach(function (p) { p.hidden = !on; });
  }
  TT.demo = {
    DEFAULT_SOL: DEMO_SOL, DEFAULT_USDC: DEMO_USDC,
    state: function () { return read(DEMO); },
    isOn: function () { var s = read(DEMO); return !!(s && s.on); },
    setOn: function (on) {
      var s = read(DEMO) || fresh();
      s.on = !!on;
      write(DEMO, s);
      persist();
      if (on && !s.start.solPrice) {
        TT.api('/api/prices?m=' + TT.MINT_SOL, { quiet: true }).then(function (d) { var x = read(DEMO); if (x && !x.start.solPrice) { x.start.solPrice = d.prices[TT.MINT_SOL]; write(DEMO, x); } }).catch(function () {});
      }
      pill();
      document.dispatchEvent(new CustomEvent('tt:demo', { detail: s }));
      return s;
    },
    reset: function () { var s = fresh(); s.on = TT.demo.isOn(); write(DEMO, s); try { localStorage.removeItem('tt-bots'); } catch (e) { /* ignore */ } TT.demo.setOn(s.on); return s; },
    balance: function (mint) { var s = read(DEMO); return s && s.bal[mint] ? s.bal[mint] : 0; },
    /* Applies a filled quote to the test balances. */
    swap: function (q, info) {
      var s = read(DEMO);
      if (!s || !s.on) throw new Error('Demo mode is off.');
      var have = s.bal[q.inMint] || 0;
      if (have + 1e-12 < q.inAmount) throw new Error('Not enough ' + (s.meta[q.inMint] ? s.meta[q.inMint].symbol : 'tokens') + ' in your demo account: you have ' + TT.amount(have) + '.');
      s.bal[q.inMint] = have - q.inAmount;
      if (s.bal[q.inMint] < 1e-12) delete s.bal[q.inMint];
      s.bal[q.outMint] = (s.bal[q.outMint] || 0) + q.outAmount;
      if (info && info.mint) s.meta[info.mint] = { symbol: info.symbol, image: info.image || null };
      s.trades.unshift({ ts: Math.floor(Date.now() / 1000), side: q.side, mint: info && info.mint, symbol: info && info.symbol, inMint: q.inMint, inAmount: q.inAmount, outMint: q.outMint, outAmount: q.outAmount, tollPct: q.tollPct, tollUsd: q.tollUsd == null ? null : q.tollUsd });
      s.trades = s.trades.slice(0, 100);
      write(DEMO, s);
      document.dispatchEvent(new CustomEvent('tt:demo', { detail: s }));
      return s;
    }
  };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', pill); else pill();
})();
