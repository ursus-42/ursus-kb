<?php /** @var list<array> $rows */ ?>
<h1>Bilder</h1>
<form class="card form inline" method="post" action="<?= url('/admin/bilder') ?>" enctype="multipart/form-data">
  <?= csrf_field() ?>
  <label for="m-file">Bild hochladen (PNG, JPG, GIF, WebP, höchstens 8 MB)</label>
  <input id="m-file" type="file" name="file" accept="image/png,image/jpeg,image/gif,image/webp" required>
  <button class="btn btn-primary" type="submit">Hochladen</button>
</form>
<div class="media-grid">
  <?php foreach ($rows as $m): $u = \App\Domain\Media::url($m); ?>
  <figure class="card media-item">
    <img src="<?= e($u) ?>" alt="" loading="lazy">
    <figcaption class="small">
      <span><?= e($m['original_name']) ?></span>
      <span class="muted"><?= (int)$m['width'] ?>×<?= (int)$m['height'] ?>, <?= round($m['size'] / 1024) ?> KB</span>
      <button type="button" class="btn btn-sm" data-copy="<?= e('![' . pathinfo((string)$m['original_name'], PATHINFO_FILENAME) . '](' . $u . ')') ?>">Markdown kopieren</button>
    </figcaption>
  </figure>
  <?php endforeach ?>
</div>
