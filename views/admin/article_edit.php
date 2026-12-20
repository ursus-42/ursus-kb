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

      <div class="md-toolbar" role="toolbar" aria-label="Formatierung" data-for="e-body">
        <button type="button" data-md="h2" title="Zwischentitel">H2</button>
        <button type="button" data-md="h3" title="Untertitel">H3</button>
        <button type="button" data-md="bold" title="Fett"><b>F</b></button>
        <button type="button" data-md="italic" title="Kursiv"><i>K</i></button>
        <button type="button" data-md="ul" title="Liste">• Liste</button>
        <button type="button" data-md="ol" title="Nummerierte Liste">1. Liste</button>
        <button type="button" data-md="link" title="Link">Link</button>
        <button type="button" data-md="code" title="Code">Code</button>
        <button type="button" data-md="table" title="Tabelle">Tabelle</button>
        <span class="md-sep"></span>
        <button type="button" data-md="callout" data-kind="HINWEIS">Hinweis</button>
        <button type="button" data-md="callout" data-kind="TIPP">Tipp</button>
        <button type="button" data-md="callout" data-kind="WARNUNG">Warnung</button>
        <button type="button" data-md="callout" data-kind="ACHTUNG">Achtung</button>
        <span class="md-sep"></span>
        <label class="md-upload">Bild …<input type="file" accept="image/png,image/jpeg,image/gif,image/webp" data-upload="<?= e(url('/admin/bilder')) ?>"></label>
        <?php if ($snippets !== []): ?>
        <select data-md-include aria-label="Baustein einfügen"><option value="">Baustein …</option>
          <?php foreach ($snippets as $s): ?><option value="<?= e($s['skey']) ?>"><?= e($s['title']) ?> (<?= e($s['skey']) ?>)</option><?php endforeach ?>
        </select>
        <?php endif ?>
      </div>
      <div class="md-split">
        <div>
          <label for="e-body">Inhalt (Markdown)<span class="req">*</span></label>
          <textarea id="e-body" name="body" rows="28" class="mono" required data-preview="<?= e(url('/admin/vorschau')) ?>" data-preview-target="e-preview"><?= e($w['body']) ?></textarea>
        </div>
        <div>
          <p class="label">Vorschau</p>
          <div id="e-preview" class="content preview-box" aria-live="polite"><?= $previewHtml ?? '' ?></div>
        </div>
      </div>
      <details class="help small">
        <summary>Markdown-Hilfe</summary>
        <p><code>## Zwischentitel</code>, <code>**fett**</code>, <code>*kursiv*</code>, <code>- Liste</code>, <code>1. Liste</code>, <code>[Text](https://…)</code>,
          <code>![Beschreibung](/media/…)</code>, Tabellen mit <code>| a | b |</code>, Code mit <code>```</code>.<br>
          Hinweiskasten: <code>&gt; [!HINWEIS]</code> bzw. TIPP, WICHTIG, WARNUNG, ACHTUNG – Folgezeilen mit <code>&gt;</code>.<br>
          Baustein einbinden: <code>{{include:schluessel}}</code> auf eigener Zeile.</p>
      </details>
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
        <div class="catpick">
          <?php foreach ($cats as $c): ?>
            <label class="check d<?= min(5, (int)$c['depth']) ?>"><input type="checkbox" name="categories[]" value="<?= (int)$c['id'] ?>"<?= in_array((int)$c['id'], $w['categories'], true) ? ' checked' : '' ?>> <?= e($c['name']) ?></label>
          <?php endforeach ?>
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
      <thead><tr><th>Veröffentlicht</th><th>Von</th><th>Quelle</th></tr></thead>
      <tbody><?php foreach ($revisions as $rv): ?><tr><td><?= fmt_date($rv['created_at'], true) ?></td><td><?= e($rv['name'] ?? '–') ?></td><td><?= $rv['source'] === 'api' ? 'API (KI)' : 'Backend' ?></td></tr><?php endforeach ?></tbody>
    </table>
    <?php endif ?>
  </section>
</div>
<?php endif ?>
