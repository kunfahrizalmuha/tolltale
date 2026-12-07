<?php /** @var string $message */ ?>
<div class="wrap">
  <section class="intro">
    <h1><?= isset($code) && $code === 404 ? 'Nothing here' : 'Something went wrong' ?></h1>
    <p class="lede"><?= h($message) ?></p>
    <p><a class="btn btn-toll" href="<?= h(tt_url('/')) ?>">Back to the toll board</a></p>
  </section>
</div>
