<?php /** @var string $q @var list<array<string,mixed>> $results */ use App\Core\View; ?>
<?= View::partial('partials/breadcrumbs', ['path' => [], 'current' => 'Suche']) ?>
<section class="wrap narrow page">
  <h1>Suche</h1>
  <?= View::partial('partials/search_form', ['q' => $q]) ?>
  <?php if ($q !== ''): ?>
    <p class="muted" role="status"><?= count($results) === 0 ? 'Keine Treffer für «' . e($q) . '».' : count($results) . ' Treffer für «' . e($q) . '»' ?></p>
    <?php if ($results !== []): ?><?= View::partial('partials/article_list', ['articles' => $results]) ?><?php else: ?>
      <div class="empty">
        <p>Tipps: Prüfen Sie die Schreibweise, verwenden Sie weniger oder allgemeinere Begriffe, oder stöbern Sie in den <a href="<?= url('/') ?>">Themenbereichen</a>.</p>
        <?php if (setting('contact_url') !== ''): ?><p>Nichts gefunden? <a href="<?= e(setting('contact_url')) ?>"><?= e(setting('contact_label') ?: 'Kontakt') ?></a></p><?php endif ?>
      </div>
    <?php endif ?>
  <?php endif ?>
</section>
