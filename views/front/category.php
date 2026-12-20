<?php
/** @var array $category @var list<array> $path @var list<array> $subs @var array<int,int> $counts @var list<array> $articles */
use App\Core\View;
?>
<?= View::partial('partials/breadcrumbs', ['path' => array_slice($path, 0, -1), 'current' => $category['name']]) ?>
<section class="wrap page">
  <h1><?= $category['icon'] !== '' ? '<span class="h-icon" aria-hidden="true">' . e($category['icon']) . '</span> ' : '' ?><?= e($category['name']) ?></h1>
  <?php if ($category['description'] !== ''): ?><p class="lead"><?= e($category['description']) ?></p><?php endif ?>

  <?php if ($subs !== []): ?>
  <h2 class="section-title">Unterthemen</h2>
  <div class="cards cards-sm">
    <?php foreach ($subs as $c): ?>
    <a class="card cat-card" href="<?= url('/kategorie/' . $c['slug']) ?>">
      <span class="cat-icon" aria-hidden="true"><?= $c['icon'] !== '' ? e($c['icon']) : icon('folder') ?></span>
      <span class="cat-body"><span class="cat-name"><?= e($c['name']) ?></span><span class="cat-meta"><?= plural((int)($counts[(int)$c['id']] ?? 0), 'Beitrag', 'Beiträge') ?></span></span>
    </a>
    <?php endforeach ?>
  </div>
  <?php endif ?>

  <?php if ($articles !== []): ?>
    <h2 class="section-title">Beiträge</h2>
    <?= View::partial('partials/article_list', ['articles' => $articles]) ?>
  <?php elseif ($subs === []): ?>
    <p class="muted">In diesem Thema gibt es noch keine Beiträge.</p>
  <?php endif ?>
</section>
