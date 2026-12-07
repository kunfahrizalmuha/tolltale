<div class="wrap">
  <section class="intro">
    <h1>Data status: how Tolltale uses CoinGecko</h1>
    <p class="lede">Every number on Tolltale comes from a named source at a known time. This page shows the CoinGecko endpoints behind each desk, how many calls were made today, the monthly allowance, and how fresh each desk is right now.</p>
    <p class="status" data-st-status><span class="dot"></span><span data-status-text>Reading usage</span></p>
  </section>
  <div class="sumcards" data-st-cards><?php for ($i = 0; $i < 4; $i++): ?><div class="sumcard"><span class="lbl"><i class="sk w60"></i></span><b><i class="sk"></i></b><small><i class="sk w80"></i></small></div><?php endfor; ?></div>
  <div class="stack">
    <section class="panel" aria-labelledby="ste-h">
      <div class="panel-head"><?= View::h2('ste-h', 'api', 'CoinGecko endpoints in use') ?><span class="muted small">Calls today</span></div>
      <div data-st-endpoints><div class="skel-lines"><i></i><i></i><i></i><i></i><i></i></div></div>
    </section>
    <section class="panel" aria-labelledby="std-h">
      <div class="panel-head"><?= View::h2('std-h', 'pulse', 'Freshness by desk') ?></div>
      <div data-st-desks><div class="skel-lines"><i></i><i></i><i></i><i></i></div></div>
      <?= View::info('How caching works', '<p>Every CoinGecko answer is cached for as long as the data can be trusted: seconds for new pools and trade tapes, minutes for prices and boards, an hour for holder charts and supply. A cache hit costs no call. When CoinGecko or Jupiter fails, the last good answer is served with its age, never a made up number.</p><p>Tolltale caps itself at a daily number of CoinGecko calls; Pulse stretches its refresh as the day\'s allowance runs low, so a tab left open cannot use it up.</p>', 'info') ?>
    </section>
  </div>
</div>
