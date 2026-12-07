<div class="wrap">
  <section class="intro">
    <h1>Compare what it costs to trade up to four tokens</h1>
    <p class="lede">The same round trip at seven sizes for each token, on one chart: pick where to put size, or which of two similar tokens your exit can afford.</p>
  </section>
  <section class="panel" aria-labelledby="cmp-h">
    <div class="panel-head"><?= View::h2('cmp-h', 'board', 'Round trip by size') ?></div>
    <form class="cmp-form" data-cmp-form>
      <label class="sr" for="cmp-q">Add a token</label>
      <input id="cmp-q" type="search" placeholder="Add a token: ticker, name or mint" autocomplete="off" spellcheck="false">
      <button class="btn btn-toll" type="submit">Add</button>
    </form>
    <div class="chips" data-cmp-chips></div>
    <div class="chart chart-cmp" data-cmp-chart aria-hidden="true"></div>
    <div class="table-wrap"><table class="data"><thead data-cmp-head></thead><tbody data-cmp-body></tbody></table></div>
    <?= View::info('How this compares', '<p>Each value is the share lost buying that size with USDC and selling it straight back, from live Jupiter quotes. The chart uses a log scale for size, so the same distance means ten times more money.</p>', 'info') ?>
  </section>
</div>
