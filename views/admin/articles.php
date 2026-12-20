<?php /** @var list<array> $rows @var string $status @var string $q @var int $cat @var list<array> $cats */
$tabs = ['' => 'Aktiv', 'entwurf' => 'Zur Freigabe', 'published' => 'Veröffentlicht', 'pruefen' => 'Prüfung fällig', 'archived' => 'Archiv']; ?>
<div class="page-head">
  <h1>Beiträge</h1>
  <a class="btn btn-primary" href="<?= url('/admin/beitraege/neu') ?>"><?= icon('plus') ?> Neuer Beitrag</a>
</div>
<nav class="tabs" aria-label="Filter">
  <?php foreach ($tabs as $k => $l): ?><a href="<?= url('/admin/beitraege', array_filter(['status' => $k, 'q' => $q, 'kategorie' => $cat ?: ''])) ?>"<?= $status === $k ? ' aria-current="page"' : '' ?>><?= e($l) ?></a><?php endforeach ?>
</nav>
<form class="filters" method="get" action="<?= url('/admin/beitraege') ?>">
  <input type="hidden" name="status" value="<?= e($status) ?>">
  <label class="sr-only" for="f-q">Suche</label>
  <input id="f-q" type="search" name="q" value="<?= e($q) ?>" placeholder="Titel oder Inhalt …">
  <label class="sr-only" for="f-cat">Kategorie</label>
  <select id="f-cat" name="kategorie"><option value="">Alle Kategorien</option>
    <?php foreach ($cats as $c): ?><option value="<?= (int)$c['id'] ?>"<?= $cat === (int)$c['id'] ? ' selected' : '' ?>><?= str_repeat('  ', (int)$c['depth']) . e($c['name']) ?></option><?php endforeach ?>
  </select>
  <button class="btn" type="submit">Filtern</button>
</form>
<div class="card">
<?php if ($rows === []): ?><p class="muted">Keine Beiträge.</p><?php else: ?>
<form method="post" action="<?= url('/admin/beitraege/sammelaktion') ?>" id="bulk" data-confirm="Ausgewählte Beiträge veröffentlichen?">
  <?= csrf_field() ?>
  <input type="hidden" name="back" value="<?= e('?' . http_build_query(array_filter(['status' => $status, 'q' => $q, 'kategorie' => $cat ?: '']))) ?>">
  <div class="bulkbar">
    <label class="check"><input type="checkbox" data-check-all="ids[]"> Alle auswählen</label>
    <button class="btn btn-sm btn-primary" name="do" value="publish"><?= icon('check') ?> Ausgewählte veröffentlichen</button>
    <span class="small muted">Ohne Kategorie wird ein Beitrag nicht veröffentlicht.</span>
  </div>
<table class="table">
  <thead><tr><th class="sel"><span class="sr-only">Auswahl</span></th><th>Titel</th><th>Status</th><th class="num">Aufrufe</th><th>Geändert</th><th>Geprüft</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $a): ?>
    <tr>
      <td class="sel"><input type="checkbox" name="ids[]" value="<?= (int)$a['id'] ?>" aria-label="<?= e($a['title']) ?> auswählen"></td>
      <td><a href="<?= url('/admin/beitraege/' . $a['id']) ?>"><?= e($a['title']) ?></a><?= (int)$a['ai_revised'] ? ' <span class="badge badge-ai" title="Mit KI überarbeitet">KI</span>' : '' ?></td>
      <td><?= \App\Core\View::partial('admin/_status', ['a' => $a]) ?></td>
      <td class="num"><?= fmt_number((int)$a['views']) ?></td>
      <td><?= fmt_date($a['updated_at']) ?></td>
      <td><?= fmt_date($a['reviewed_at']) ?></td>
    </tr>
  <?php endforeach ?>
  </tbody>
</table>
</form>
<?php endif ?>
</div>
