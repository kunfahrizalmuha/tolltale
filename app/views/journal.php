<div class="wrap">
  <section class="intro">
    <h1>Your fill journal</h1>
    <p class="lede">Every swap you sign through Tolltale lands here: the quote you saw, what actually arrived in your wallet, and the toll you paid against CoinGecko's price. It lives in this browser only.</p>
  </section>
  <section class="panel" aria-labelledby="j-h">
    <div class="panel-head"><?= View::h2('j-h', 'journal', 'Fills') ?><button class="btn btn-line" type="button" data-export><?= View::icon('download') ?>Export CSV</button></div>
    <div class="table-wrap">
      <table class="data">
        <thead><tr><th class="t-left" scope="col">When</th><th class="t-left" scope="col">Trade</th><th scope="col">Quoted</th><th scope="col">Received</th><th scope="col">vs quote</th><th scope="col">Toll vs market</th><th class="t-left" scope="col">Tx</th><th scope="col"><span class="sr">Open</span></th></tr></thead>
        <tbody data-journal-body></tbody>
      </table>
    </div>
  </section>
</div>
