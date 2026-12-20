<?php /** @var int $status @var string $message */ ?>
<section class="wrap narrow page">
  <h1><?= $status === 404 ? 'Nicht gefunden' : 'Das hat nicht geklappt' ?></h1>
  <p class="lead"><?= e($message) ?></p>
  <?= \App\Core\View::partial('partials/search_form', ['q' => '']) ?>
  <p><a href="<?= url('/') ?>">Zur Startseite</a></p>
</section>
