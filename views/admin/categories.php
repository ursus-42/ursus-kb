<?php /** @var list<array> $flat @var ?array $edit @var array $direct */ $e = $edit; ?>
<h1>Kategorien</h1>
<div class="grid2 grid-wide-left">
  <section class="card">
    <?php if ($flat === []): ?><p class="muted">Noch keine Kategorien.</p><?php else: ?>
    <table class="table">
      <thead><tr><th>Kategorie</th><th class="num">Beiträge</th><th>Reihenfolge</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($flat as $c): ?>
        <tr>
          <td class="tree d<?= min(5, (int)$c['depth']) ?>"><?= category_visual($c, 'tree-icon') ?><a href="<?= url('/kategorie/' . $c['slug']) ?>" target="_blank" rel="noopener"><?= e($c['name']) ?></a></td>
          <td class="num"><a href="<?= url('/admin/beitraege', ['kategorie' => $c['id']]) ?>"><?= (int)($direct[$c['id']] ?? 0) ?></a></td>
          <td><?= (int)$c['position'] ?></td>
          <td class="row-actions">
            <a class="btn btn-sm" href="<?= url('/admin/kategorien', ['bearbeiten' => $c['id']]) ?>">Bearbeiten</a>
            <a class="btn btn-sm" href="<?= url('/admin/beitraege/neu', ['kategorie' => $c['id']]) ?>">+ Beitrag</a>
            <form method="post" action="<?= url('/admin/kategorien/' . $c['id'] . '/loeschen') ?>" data-confirm="Kategorie «<?= e($c['name']) ?>» löschen?"><?= csrf_field() ?><button class="btn btn-sm btn-danger" type="submit">Löschen</button></form>
          </td>
        </tr>
      <?php endforeach ?>
      </tbody>
    </table>
    <?php endif ?>
  </section>
  <section class="card form" id="formular">
    <h2><?= $e ? 'Kategorie bearbeiten' : 'Neue Kategorie' ?></h2>
    <form method="post" action="<?= url('/admin/kategorien') ?>" enctype="multipart/form-data">
      <?= csrf_field() ?>
      <input type="hidden" name="id" value="<?= (int)($e['id'] ?? 0) ?>">
      <label for="c-name">Name<span class="req">*</span></label>
      <input id="c-name" name="name" required maxlength="120" value="<?= e($e['name'] ?? old('name')) ?>">
      <label for="c-parent">Liegt in</label>
      <select id="c-parent" name="parent_id">
        <option value="">– oberste Ebene (Themenbereich) –</option>
        <?php foreach ($flat as $c): if ($e && (int)$c['id'] === (int)$e['id']) { continue; } ?>
          <option value="<?= (int)$c['id'] ?>"<?= (int)($e['parent_id'] ?? old('parent_id')) === (int)$c['id'] ? ' selected' : '' ?>><?= str_repeat('— ', (int)$c['depth']) . e($c['name']) ?></option>
        <?php endforeach ?>
      </select>
      <label for="c-desc">Beschreibung</label>
      <textarea id="c-desc" name="description" rows="2" maxlength="500"><?= e($e['description'] ?? old('description')) ?></textarea>
      <?php
      $imgUrl = $e ? \App\Domain\Categories::imageUrl($e) : '';
      $look = $imgUrl !== '' ? 'image' : (($e['icon'] ?? '') !== '' ? 'icon' : 'none');
      ?>
      <fieldset class="look" data-look>
        <legend>Darstellung</legend>
        <label class="radio"><input type="radio" name="look" value="none"<?= $look === 'none' ? ' checked' : '' ?>> <?= icon('folder') ?> Ordnersymbol</label>
        <label class="radio"><input type="radio" name="look" value="icon"<?= $look === 'icon' ? ' checked' : '' ?>> Symbol (Emoji)</label>
        <label class="radio"><input type="radio" name="look" value="image"<?= $look === 'image' ? ' checked' : '' ?>> Eigenes Bild</label>
        <div class="look-icon" data-look-part="icon">
          <label for="c-icon">Symbol</label>
          <input id="c-icon" name="icon" maxlength="8" value="<?= e($e['icon'] ?? '') ?>" placeholder="z. B. 📧">
        </div>
        <div class="look-image" data-look-part="image">
          <?php if ($imgUrl !== ''): ?><img class="look-preview" src="<?= e($imgUrl) ?>" alt="Aktuelles Bild"><?php endif ?>
          <label for="c-image"><?= $imgUrl !== '' ? 'Anderes Bild hochladen' : 'Bild hochladen' ?> <span class="muted small">(PNG, JPG, GIF oder WebP, wird quadratisch angezeigt)</span></label>
          <input id="c-image" name="image" type="file" accept="image/png,image/jpeg,image/gif,image/webp">
        </div>
      </fieldset>
      <label for="c-pos">Reihenfolge</label>
      <input id="c-pos" name="position" type="number" value="<?= (int)($e['position'] ?? 0) ?>">
      <label for="c-slug">Adresse</label>
      <div class="input-prefix"><span>/kategorie/</span><input id="c-slug" name="slug" value="<?= e($e['slug'] ?? '') ?>" placeholder="aus dem Namen"></div>
      <button class="btn btn-primary" type="submit"><?= $e ? 'Speichern' : 'Anlegen' ?></button>
      <?php if ($e): ?><a class="btn" href="<?= url('/admin/kategorien') ?>">Abbrechen</a><?php endif ?>
    </form>
  </section>
</div>
