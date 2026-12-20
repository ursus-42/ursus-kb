<?php /** @var list<array> $drafts @var list<array> $due @var int $pendingComments @var array $stats @var list<array> $top */ ?>
<h1>Übersicht</h1>
<div class="tiles">
  <div class="tile"><span class="tile-n"><?= fmt_number($stats['published']) ?></span><span class="tile-l">veröffentlichte Beiträge</span></div>
  <div class="tile"><span class="tile-n"><?= fmt_number($stats['views30']) ?></span><span class="tile-l">Aufrufe (30 Tage)</span></div>
  <div class="tile"><span class="tile-n"><?= fmt_number($stats['views']) ?></span><span class="tile-l">Aufrufe gesamt</span></div>
  <a class="tile<?= $pendingComments ? ' tile-warn' : '' ?>" href="<?= url('/admin/kommentare') ?>"><span class="tile-n"><?= $pendingComments ?></span><span class="tile-l">Kommentare zur Freischaltung</span></a>
</div>

<div class="grid2">
  <section class="card">
    <h2><?= icon('doc') ?> Zur Freigabe</h2>
    <?php if ($drafts === []): ?><p class="muted">Keine offenen Entwürfe.</p><?php else: ?>
    <table class="table">
      <thead><tr><th>Beitrag</th><th>Art</th><th>Von</th><th>Stand</th></tr></thead>
      <tbody>
      <?php foreach ($drafts as $a): ?>
        <tr>
          <td><a href="<?= url('/admin/beitraege/' . $a['id']) ?>"><?= e($a['title']) ?></a></td>
          <td><?= $a['status'] === 'draft' ? '<span class="badge badge-info">neu</span>' : '<span class="badge badge-warn">Änderung</span>' ?></td>
          <td><?= $a['draft_source'] === 'api' ? '<span class="badge badge-ai">' . icon('key') . ' API</span>' : 'Backend' ?></td>
          <td><?= fmt_date($a['draft_at'] ?? $a['updated_at'], true) ?></td>
        </tr>
      <?php endforeach ?>
      </tbody>
    </table>
    <?php endif ?>
  </section>

  <section class="card">
    <h2><?= icon('clock') ?> Prüfung fällig</h2>
    <p class="small muted">Prüfabstand: <?= (int)setting('review_months') ?> Monate (Einstellungen)</p>
    <?php if ($due === []): ?><p class="muted">Alles geprüft.</p><?php else: ?>
    <ul class="plainlist">
      <?php foreach ($due as $a): ?><li><a href="<?= url('/admin/beitraege/' . $a['id']) ?>"><?= e($a['title']) ?></a> <span class="muted small">zuletzt <?= fmt_date($a['reviewed_at'] ?? $a['published_at']) ?></span></li><?php endforeach ?>
    </ul>
    <?php endif ?>
  </section>
</div>

<section class="card">
  <h2><?= icon('eye') ?> Meistgelesen (30 Tage)</h2>
  <?php if ($top === []): ?><p class="muted">Noch keine Aufrufe.</p><?php else: ?>
  <?php $max = max(array_map('intval', array_column($top, 'n'))) ?: 1; ?>
  <table class="table">
    <tbody>
    <?php foreach ($top as $t): ?>
      <tr><td><a href="<?= url('/admin/beitraege/' . $t['id']) ?>"><?= e($t['title']) ?></a></td>
        <td class="bar-cell"><span class="bar" data-w="<?= round(100 * (int)$t['n'] / $max) ?>"></span></td>
        <td class="num"><?= fmt_number((int)$t['n']) ?></td></tr>
    <?php endforeach ?>
    </tbody>
  </table>
  <?php endif ?>
</section>
