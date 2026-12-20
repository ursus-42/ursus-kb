<?php
/**
 * Brotkrümel als eigene Leiste unter der Kopfzeile (Änderungswunsch 13).
 * @var list<array<string,mixed>> $path   Kategorien als Links
 * @var string|null $current              aktuelle Seite (hervorgehoben, ohne Link); fehlt sie, gilt der letzte Link als aktuell
 */
$current = $current ?? null;
$last = count($path) - 1;
?>
<div class="crumbbar">
  <nav class="wrap crumbs" aria-label="Navigationspfad">
    <a href="<?= url('/') ?>" class="crumb-home"><?= icon('home') ?><span>Start</span></a>
    <?php foreach ($path as $i => $c): ?>
      <span class="crumb-sep" aria-hidden="true">›</span>
      <a href="<?= url('/kategorie/' . $c['slug']) ?>"<?= $current === null && $i === $last ? ' class="is-current"' : '' ?>><?= e($c['name']) ?></a>
    <?php endforeach ?>
    <?php if ($current !== null): ?>
      <span class="crumb-sep" aria-hidden="true">›</span>
      <span class="is-current" aria-current="page"><?= e($current) ?></span>
    <?php endif ?>
  </nav>
</div>
