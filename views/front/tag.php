<?php /** @var array $tag @var list<array> $articles */ use App\Core\View; ?>
<section class="wrap narrow page">
  <?= View::partial('partials/breadcrumbs', ['path' => []]) ?>
  <h1><?= icon('tag') ?> <?= e($tag['name']) ?></h1>
  <p class="muted"><?= plural(count($articles), 'Beitrag', 'Beiträge') ?> mit diesem Schlagwort</p>
  <?= View::partial('partials/article_list', ['articles' => $articles]) ?>
</section>
