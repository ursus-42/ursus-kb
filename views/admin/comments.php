<?php /** @var string $status @var list<array> $rows @var array $counts */
$tabs = ['pending' => 'Zur Freischaltung', 'approved' => 'Veröffentlicht', 'rejected' => 'Abgelehnt', 'unverified' => 'Unbestätigt']; ?>
<h1>Kommentare</h1>
<nav class="tabs" aria-label="Filter">
  <?php foreach ($tabs as $k => $l): ?><a href="<?= url('/admin/kommentare', ['status' => $k]) ?>"<?= $status === $k ? ' aria-current="page"' : '' ?>><?= e($l) ?> (<?= (int)($counts[$k] ?? 0) ?>)</a><?php endforeach ?>
</nav>
<?php if ($rows === []): ?><p class="muted">Keine Kommentare.</p><?php endif ?>
<?php foreach ($rows as $c): ?>
<div class="card comment-admin">
  <p class="comment-head"><strong><?= e($c['name']) ?></strong> <span class="muted">&lt;<?= e($c['email']) ?>&gt; · <?= fmt_date($c['created_at'], true) ?> · zu <a href="<?= url('/beitrag/' . $c['slug']) ?>#kommentare" target="_blank" rel="noopener"><?= e($c['title']) ?></a></span>
    <?= $c['user_id'] ? '<span class="badge">Konto</span>' : '' ?></p>
  <div class="comment-body"><?= nl2br(e($c['body'])) ?></div>
  <div class="actions">
    <?php foreach (['approved' => 'Freischalten', 'rejected' => 'Ablehnen', 'delete' => 'Löschen'] as $do => $l): if ($do === $status) { continue; } ?>
      <form method="post" action="<?= url('/admin/kommentare/' . $c['id']) ?>"<?= $do === 'delete' ? ' data-confirm="Kommentar löschen?"' : '' ?>><?= csrf_field() ?><input type="hidden" name="from" value="<?= e($status) ?>"><button class="btn btn-sm<?= $do === 'approved' ? ' btn-primary' : ($do === 'delete' ? ' btn-danger' : '') ?>" name="do" value="<?= $do ?>"><?= $l ?></button></form>
    <?php endforeach ?>
  </div>
</div>
<?php endforeach ?>
