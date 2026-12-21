<?php
/** @var ?array $article @var array $w @var list<array> $cats @var list<array> $snippets */
$a = $article;
$isNew = $a === null;
$published = !$isNew && $a['status'] === 'published';
?>
<div class="page-head">
  <h1><?= $isNew ? 'Neuer Beitrag' : e($w['title']) ?></h1>
  <?php if (!$isNew): ?>
    <div class="head-actions">
      <?= \App\Core\View::partial('admin/_status', ['a' => $a]) ?>
      <a class="btn" href="<?= url('/beitrag/' . $a['slug']) ?>" target="_blank" rel="noopener"><?= icon('eye') ?> <?= $published ? 'Öffentlich ansehen' : 'Vorschau' ?></a>
    </div>
  <?php endif ?>
</div>

<?php if (!$isNew && \App\Domain\Articles::hasDraft($a) && $a['draft_source'] === 'api'): ?>
  <div class="alert alert-ai" role="note"><?= icon('key') ?><span><?= $published ? 'Änderung' : 'Entwurf' ?> über die API (KI) vom <?= fmt_date($a['draft_at'], true) ?> – bitte prüfen und dann veröffentlichen.</span></div>
<?php elseif ($published && $a['draft_json'] !== null): ?>
  <div class="alert alert-warn" role="note"><?= icon('warn') ?><span>Unveröffentlichte Änderung von <?= e($draftBy ?: 'unbekannt') ?> (<?= fmt_date($a['draft_at'], true) ?>). Öffentlich ist noch der alte Stand.</span></div>
<?php endif ?>
<?php if (!empty($warnings)): ?>
  <div class="alert alert-error" role="alert"><?= icon('warn') ?><span><?= e(implode(' ', $warnings)) ?></span></div>
<?php endif ?>

<form class="editor-form" method="post" action="<?= url($isNew ? '/admin/beitraege' : '/admin/beitraege/' . $a['id']) ?>">
  <?= csrf_field() ?>
  <div class="editor-grid">
    <div class="editor-main card form">
      <label for="e-title">Titel<span class="req">*</span></label>
      <input id="e-title" name="title" required maxlength="200" value="<?= e($w['title']) ?>">
      <label for="e-summary">Kurzbeschreibung <span class="muted small">(erscheint in Listen und Suchmaschinen)</span></label>
      <input id="e-summary" name="summary" maxlength="500" value="<?= e($w['summary']) ?>">

      <?= \App\Core\View::partial('admin/_md_editor', ['id' => 'e-body', 'name' => 'body', 'value' => $w['body'], 'label' => 'Inhalt', 'rows' => 28, 'snippets' => $snippets]) ?>
    </div>

    <aside class="editor-side">
      <div class="card form">
        <h2>Veröffentlichen</h2>
        <?php if ($published): ?><p class="small muted">Änderungen werden zuerst als Entwurf gespeichert. Öffentlich wird erst «Veröffentlichen».</p><?php endif ?>
        <button class="btn btn-block" type="submit" name="action" value="save">Entwurf speichern</button>
        <button class="btn btn-primary btn-block" type="submit" name="action" value="publish"><?= icon('check') ?> Veröffentlichen</button>
      </div>
      <div class="card form">
        <h2>Kategorien<span class="req">*</span></h2>
        <p class="small muted">Ein Beitrag kann in mehreren Kategorien stehen.</p>
        <?php if (count($cats) > 8): ?>
        <div class="catpick-chips" data-catchips aria-live="polite"></div>
        <input type="search" class="catpick-filter" data-catfilter placeholder="Kategorie filtern …" aria-label="Kategorien filtern" autocomplete="off">
        <?php endif ?>
        <div class="catpick" data-catpick>
          <?php foreach ($cats as $c): ?>
            <label class="check d<?= min(5, (int)$c['depth']) ?>" data-depth="<?= (int)$c['depth'] ?>"><input type="checkbox" name="categories[]" value="<?= (int)$c['id'] ?>"<?= in_array((int)$c['id'], $w['categories'], true) ? ' checked' : '' ?>> <span class="catpick-name"><?= e($c['name']) ?></span></label>
          <?php endforeach ?>
          <p class="small muted catpick-none" hidden>Keine Kategorie gefunden.</p>
          <?php if ($cats === []): ?><p class="small">Noch keine Kategorien – <a href="<?= url('/admin/kategorien') ?>">anlegen</a>.</p><?php endif ?>
        </div>
      </div>
      <div class="card form">
        <h2>Details</h2>
        <label for="e-tags">Schlagworte <span class="muted small">(mit Komma getrennt)</span></label>
        <input id="e-tags" name="tags" value="<?= e(implode(', ', $w['tags'])) ?>">
        <label for="e-slug">Adresse</label>
        <div class="input-prefix"><span>/beitrag/</span><input id="e-slug" name="slug" value="<?= e($w['slug']) ?>" placeholder="aus dem Titel"></div>
        <label class="check"><input type="checkbox" name="ai_revised" value="1"<?= $w['ai_revised'] ? ' checked' : '' ?>> Vermerk «<?= e(setting('ai_note')) ?>» anzeigen</label>
      </div>
    </aside>
  </div>
</form>

<?php if (!$isNew): ?>
<div class="grid2">
  <section class="card">
    <h2>Aktionen</h2>
    <div class="actions">
      <?php if ($published && $a['draft_json'] !== null): ?>
        <form method="post" action="<?= url('/admin/beitraege/' . $a['id'] . '/aktion') ?>" data-confirm="Entwurf verwerfen? Der öffentliche Stand bleibt."><?= csrf_field() ?><button class="btn" name="do" value="discard">Entwurf verwerfen</button></form>
      <?php endif ?>
      <?php if ($published): ?>
        <form method="post" action="<?= url('/admin/beitraege/' . $a['id'] . '/aktion') ?>" data-confirm="Beitrag archivieren? Er ist danach nicht mehr öffentlich."><?= csrf_field() ?><button class="btn" name="do" value="archive">Archivieren</button></form>
      <?php elseif ($a['status'] === 'archived'): ?>
        <form method="post" action="<?= url('/admin/beitraege/' . $a['id'] . '/aktion') ?>"><?= csrf_field() ?><button class="btn" name="do" value="restore">Wieder veröffentlichen</button></form>
      <?php endif ?>
      <?php if (!$published && \App\Core\Auth::isAdmin()): ?>
        <form method="post" action="<?= url('/admin/beitraege/' . $a['id'] . '/aktion') ?>" data-confirm="Beitrag endgültig löschen?"><?= csrf_field() ?><button class="btn btn-danger" name="do" value="delete">Löschen</button></form>
      <?php endif ?>
    </div>
    <?php if ($published): ?>
    <h3>Prüfung</h3>
    <p class="small">Zuletzt geprüft: <?= fmt_date($a['reviewed_at']) ?><?= $a['review_note'] !== '' ? ' – ' . e($a['review_note']) : '' ?>. Nächste Prüfung: <?= fmt_date($nextReview) ?>.</p>
    <form class="form inline" method="post" action="<?= url('/admin/beitraege/' . $a['id'] . '/aktion') ?>">
      <?= csrf_field() ?>
      <label class="sr-only" for="r-note">Notiz</label>
      <input id="r-note" name="note" placeholder="Notiz, z. B. «Links geprüft»" maxlength="500">
      <button class="btn" name="do" value="reviewed"><?= icon('check') ?> Inhalt geprüft</button>
    </form>
    <?php endif ?>
  </section>
  <section class="card">
    <h2>Statistik und Versionen</h2>
    <p><?= icon('eye') ?> <?= fmt_number((int)$a['views']) ?> Aufrufe gesamt, <?= fmt_number(array_sum($views)) ?> in den letzten 30 Tagen.</p>
    <?php if ($revisions !== []): ?>
    <table class="table small">
      <thead><tr><th>Version</th><th>Veröffentlicht</th><th>Von</th><th>Quelle</th><th></th></tr></thead>
      <tbody><?php foreach ($revisions as $i => $rv): ?><tr><td class="mono"><?= e($rv['label']) ?><?= $i === 0 ? ' <span class="muted">(aktuell)</span>' : '' ?></td><td><?= fmt_date($rv['created_at'], true) ?></td><td><?= e($rv['name'] ?? '–') ?></td><td><?= $rv['source'] === 'api' ? 'API (KI)' : 'Backend' ?></td>
        <td class="nowrap"><a href="<?= url('/admin/beitraege/' . $a['id'] . '/versionen/' . $rv['id']) ?>">Ansehen</a> · <a href="<?= url('/admin/beitraege/' . $a['id'] . '/versionen/' . $rv['id'] . '?vergleich=1') ?>">Vergleichen</a></td></tr><?php endforeach ?></tbody>
    </table>
    <?php endif ?>
  </section>
</div>
<?php endif ?>
