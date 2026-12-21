<?php
/** Alte Version ansehen / vergleichen (Änderungswunsch 19).
 * @var array $article @var array $rev @var array $w @var bool $compare @var string $html @var list<array{0:string,1:string}> $diff @var ?array $latest */
$a = $article;
$base = '/admin/beitraege/' . $a['id'] . '/versionen/' . $rev['id'];
$isLatest = $latest !== null && (int)$latest['n'] === (int)$rev['n'];
?>
<div class="page-head">
  <h1>Version <?= e($rev['label']) ?><?= $isLatest ? ' <span class="muted">(aktuell veröffentlicht)</span>' : '' ?></h1>
  <div class="head-actions">
    <a class="btn" href="<?= url('/admin/beitraege/' . $a['id']) ?>">← Zurück zum Beitrag</a>
    <form method="post" action="<?= url($base . '/wiederherstellen') ?>" data-confirm="Diese Version als Entwurf übernehmen? Der aktuelle Entwurf wird ersetzt, veröffentlicht wird erst mit «Veröffentlichen».">
      <?= csrf_field() ?>
      <button class="btn btn-primary"><?= icon('undo') ?> Wiederherstellen</button>
    </form>
  </div>
</div>

<p class="muted">Veröffentlicht am <?= fmt_date($rev['created_at'], true) ?> von <?= e($rev['name'] ?? '–') ?> (<?= $rev['source'] === 'api' ? 'API (KI)' : 'Backend' ?>).
  Wiederherstellen legt diese Fassung als <strong>Entwurf</strong> an; Kategorien, Schlagworte und Adresse bleiben, die heutige Fassung bleibt als Version erhalten.</p>

<nav class="tabs rev-tabs" aria-label="Ansicht">
  <a href="<?= url($base) ?>"<?= $compare ? '' : ' aria-current="page"' ?>>Ansehen</a>
  <a href="<?= url($base . '?vergleich=1') ?>"<?= $compare ? ' aria-current="page"' : '' ?>>Mit aktueller Fassung vergleichen</a>
</nav>

<?php if (!$compare): ?>
<section class="card rev-view">
  <h2 class="rev-title"><?= e($rev['title']) ?></h2>
  <?php if ($rev['summary'] !== ''): ?><p class="muted"><strong>Kurzbeschreibung:</strong> <?= e($rev['summary']) ?></p><?php endif ?>
  <div class="content"><?= $html ?></div>
</section>
<?php else: ?>
<section class="card">
  <p class="small muted">Verglichen mit der <?= \App\Domain\Articles::hasDraft($a) ? 'aktuellen Bearbeitung (Entwurf)' : 'veröffentlichten Fassung' ?>:
    <span class="diff-key diff-del">entfernt</span> <span class="diff-key diff-add">hinzugefügt</span></p>
  <?php
  $meta = [['Titel', $rev['title'], $w['title']], ['Kurzbeschreibung', $rev['summary'], $w['summary']]];
  foreach ($meta as [$label, $old, $new]): if ($old !== $new): ?>
    <p class="rev-meta"><strong><?= e($label) ?>:</strong> <del class="diff-del"><?= e($old) ?: '–' ?></del> → <ins class="diff-add"><?= e($new) ?: '–' ?></ins></p>
  <?php endif; endforeach ?>
  <?php if (\App\Domain\Diff::changes($diff) === 0): ?>
    <p><?= icon('check') ?> Der Inhalt ist gleich wie die aktuelle Fassung.</p>
  <?php else: ?>
  <div class="diff" role="table" aria-label="Unterschiede im Inhalt">
    <?php foreach ($diff as [$op, $line]): ?><div class="diff-line<?= $op === '+' ? ' diff-add' : ($op === '-' ? ' diff-del' : '') ?>" role="row"><span class="diff-op" aria-hidden="true"><?= $op === '=' ? ' ' : e($op) ?></span><span class="diff-text"><?= e($line) ?></span></div><?php endforeach ?>
  </div>
  <?php endif ?>
</section>
<?php endif ?>
