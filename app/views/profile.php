<div class="wrap">
  <section class="intro">
    <h1>Your profile</h1>
    <p class="lede">Your wallet, a demo account to practise with, and everything Tolltale keeps for you, in one place. It all lives in this browser, not on a server: export it below to keep a copy.</p>
  </section>

  <div class="prof-grid">
    <section class="panel" id="me-wallet" aria-labelledby="pw-h">
      <div class="panel-head"><?= View::h2('pw-h', 'wallet', 'Wallet') ?></div>
      <div data-pwallet><div class="skel-lines"><i></i><i></i><i></i></div></div>
    </section>
    <section class="panel" id="demo" aria-labelledby="pd-h">
      <div class="panel-head"><?= View::h2('pd-h', 'swap', 'Demo account') ?>
        <label class="switch"><input type="checkbox" data-demo-toggle><span class="track" aria-hidden="true"></span><span data-demo-state>Off</span></label>
      </div>
      <div data-pdemo><div class="skel-lines"><i></i><i></i><i></i></div></div>
    </section>
  </div>

  <section class="panel" aria-labelledby="ph-h" data-pholdings-panel hidden>
    <div class="panel-head"><?= View::h2('ph-h', 'exit', 'What your wallet holds') ?><span class="muted small" data-ph-scope></span></div>
    <div data-pholdings><div class="skel-lines"><i></i><i></i><i></i></div></div>
  </section>

  <section class="panel" id="positions" aria-labelledby="ppos-h">
    <div class="panel-head"><?= View::h2('ppos-h', 'exit', 'Positions from your fills') ?><span class="muted small" data-ppos-scope></span></div>
    <div data-ppos></div>
  </section>

  <div class="prof-grid">
    <section class="panel" aria-labelledby="pwatch-h">
      <div class="panel-head"><?= View::h2('pwatch-h', 'bell', 'Watchlist and alerts') ?></div>
      <div data-pwatch></div>
    </section>
    <section class="panel" aria-labelledby="pfill-h">
      <div class="panel-head"><?= View::h2('pfill-h', 'journal', 'Recent fills') ?></div>
      <div data-pfills></div>
    </section>
  </div>

  <section class="panel" id="telegram" aria-labelledby="ptg-h">
    <div class="panel-head"><?= View::h2('ptg-h', 'bell', 'Alerts on Telegram') ?></div>
    <div data-ptg><div class="skel-lines"><i></i><i></i></div></div>
  </section>

  <div class="prof-grid">
    <section class="panel" aria-labelledby="pset-h">
      <div class="panel-head"><?= View::h2('pset-h', 'sizer', 'Settings') ?></div>
      <form class="acct-form" data-psettings novalidate>
        <label>Default slippage limit for swaps (%)<input type="number" inputmode="decimal" min="0.1" max="10" step="0.1" data-pslip placeholder="1"></label>
        <div class="acts"><button class="btn btn-line" type="submit">Save</button><button class="btn btn-line" type="button" data-ptheme><?= View::icon('sun') ?>Switch light or dark</button></div>
      </form>
    </section>
    <section class="panel" aria-labelledby="pdata-h">
      <div class="panel-head"><?= View::h2('pdata-h', 'download', 'Your data') ?></div>
      <p class="muted small">Watchlist, alerts, fill journal, screener log, demo account and settings. Export a copy to move it to another browser or keep it safe.</p>
      <label class="check"><input type="checkbox" data-pwith-key> Include my Tolltale wallet (its secret key) in the export</label>
      <div class="acts">
        <button class="btn btn-line" type="button" data-pexport><?= View::icon('download') ?>Export everything</button>
        <label class="btn btn-line file-btn">Import a copy<input type="file" accept=".json,application/json" data-pimport hidden></label>
        <button class="btn btn-line" type="button" data-pclear>Clear this browser</button>
      </div>
      <p class="muted small" data-pdata-note></p>
    </section>
  </div>
</div>
