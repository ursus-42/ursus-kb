<?php
/** @var list<array<string,mixed>> $categories @var array<int,int> $counts @var list<array> $tags @var list<array> $popular @var list<array> $latest */
use App\Core\View;
use App\Domain\Categories;
?>
<section class="hero">
  <div class="wrap narrow">
    <h1><?= e(setting('site_tagline') ?: 'Wie können wir helfen?') ?></h1>
    <?= View::partial('partials/search_form', ['q' => '', 'autofocus' => true]) ?>
    <?php if ($popular !== []): ?>
    <p class="hero-popular">Häufig gesucht:
      <?php foreach (array_slice($popular, 0, 4) as $i => $a): ?><?= $i ? ' · ' : ' ' ?><a href="<?= url('/beitrag/' . $a['slug']) ?>"><?= e($a['title']) ?></a><?php endforeach ?>
    </p>
    <?php endif ?>
  </div>
</section>

<section class="wrap section" aria-labelledby="h-themen">
  <h2 id="h-themen" class="section-title">Themenbereiche</h2>
  <?php if ($categories === []): ?>
    <p class="muted">Noch keine Themen veröffentlicht.</p>
  <?php else: ?>
  <div class="cards">
    <?php foreach ($categories as $c): $subs = Categories::children((int)$c['id']); ?>
    <a class="card cat-card" href="<?= url('/kategorie/' . $c['slug']) ?>">
      <span class="cat-icon" aria-hidden="true"><?= $c['icon'] !== '' ? e($c['icon']) : icon('folder') ?></span>
      <span class="cat-body">
        <span class="cat-name"><?= e($c['name']) ?></span>
        <?php if ($c['description'] !== ''): ?><span class="cat-desc"><?= e($c['description']) ?></span><?php endif ?>
        <span class="cat-meta"><?= plural((int)($counts[(int)$c['id']] ?? 0), 'Beitrag', 'Beiträge') ?><?= $subs !== [] ? ' · ' . plural(count($subs), 'Unterthema', 'Unterthemen') : '' ?></span>
      </span>
    </a>
    <?php endforeach ?>
  </div>
  <?php endif ?>
</section>

<?php if ($tags !== []): ?>
<section class="wrap section" aria-labelledby="h-tags">
  <h2 id="h-tags" class="section-title">Schlagworte</h2>
  <?php $max = max(array_column($tags, 'n')) ?: 1; ?>
  <ul class="tagcloud">
    <?php foreach ($tags as $t): $w = 1 + (int)round(3 * ($t['n'] - 1) / max(1, $max - 1)); ?>
    <li><a class="tag tag-w<?= $w ?>" href="<?= url('/schlagwort/' . $t['slug']) ?>"><?= icon('tag') ?><?= e($t['name']) ?> <span class="tag-n"><?= $t['n'] ?></span></a></li>
    <?php endforeach ?>
  </ul>
</section>
<?php endif ?>

<?php if ($latest !== []): ?>
<section class="wrap section two-col">
  <div>
    <h2 class="section-title">Neu und aktualisiert</h2>
    <?= View::partial('partials/article_list', ['articles' => $latest]) ?>
  </div>
  <div>
    <h2 class="section-title">Meistgelesen</h2>
    <?= View::partial('partials/article_list', ['articles' => $popular]) ?>
  </div>
</section>
<?php endif ?>
