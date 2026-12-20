<?php /** @var list<array<string,mixed>> $path */ ?>
<nav class="crumbs" aria-label="Navigationspfad">
  <a href="<?= url('/') ?>"><?= icon('home') ?><span class="sr-only">Start</span></a>
  <?php foreach ($path as $c): ?>
    <span aria-hidden="true">›</span>
    <a href="<?= url('/kategorie/' . $c['slug']) ?>"><?= e($c['name']) ?></a>
  <?php endforeach ?>
</nav>
