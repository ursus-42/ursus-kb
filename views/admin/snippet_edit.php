<?php /** @var ?array $snippet @var list<array> $used */ $s = $snippet; ?>
<h1><?= $s ? e($s['title']) : 'Neuer Baustein' ?></h1>
<form class="card form" method="post" action="<?= url('/admin/bausteine') ?>">
  <?= csrf_field() ?>
  <input type="hidden" name="id" value="<?= (int)($s['id'] ?? 0) ?>">
  <div class="row2">
    <div><label for="s-title">Titel<span class="req">*</span></label><input id="s-title" name="title" required maxlength="200" value="<?= e($s['title'] ?? old('title')) ?>"></div>
    <div><label for="s-key">Schlüssel<span class="req">*</span></label><input id="s-key" name="skey" required maxlength="80" pattern="[a-z0-9][a-z0-9_\-]*" value="<?= e($s['skey'] ?? old('skey')) ?>" placeholder="z. B. kontakt-support"></div>
  </div>
  <div class="md-split">
    <div>
      <label for="s-body">Inhalt (Markdown)<span class="req">*</span></label>
      <textarea id="s-body" name="body" rows="16" class="mono" required data-preview="<?= e(url('/admin/vorschau')) ?>" data-preview-target="s-preview"><?= e($s['body'] ?? old('body')) ?></textarea>
    </div>
    <div><p class="label">Vorschau</p><div id="s-preview" class="content preview-box"></div></div>
  </div>
  <button class="btn btn-primary" type="submit">Speichern</button>
</form>
<?php if ($s): ?>
<section class="card">
  <h2>Verwendet in</h2>
  <?php if ($used === []): ?><p class="muted">Keinem Beitrag.</p>
    <form method="post" action="<?= url('/admin/bausteine/' . $s['id'] . '/loeschen') ?>" data-confirm="Baustein löschen?"><?= csrf_field() ?><button class="btn btn-danger" type="submit">Löschen</button></form>
  <?php else: ?>
    <ul class="plainlist"><?php foreach ($used as $a): ?><li><a href="<?= url('/admin/beitraege/' . $a['id']) ?>"><?= e($a['title']) ?></a></li><?php endforeach ?></ul>
  <?php endif ?>
</section>
<?php endif ?>
