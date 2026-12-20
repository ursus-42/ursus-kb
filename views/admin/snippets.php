<?php /** @var list<array> $rows */ ?>
<div class="page-head">
  <h1>Bausteine</h1>
  <a class="btn btn-primary" href="<?= url('/admin/bausteine/neu') ?>"><?= icon('plus') ?> Neuer Baustein</a>
</div>
<p class="muted">Bausteine sind Textteile, die du in mehreren Beiträgen einbindest (<code>{{include:schluessel}}</code>). Eine Änderung wirkt sofort überall.</p>
<div class="card">
<?php if ($rows === []): ?><p class="muted">Noch keine Bausteine.</p><?php else: ?>
<table class="table">
  <thead><tr><th>Titel</th><th>Einbinden mit</th><th class="num">verwendet in</th><th>Geändert</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $s): ?>
    <tr><td><a href="<?= url('/admin/bausteine/' . $s['id']) ?>"><?= e($s['title']) ?></a></td><td><code>{{include:<?= e($s['skey']) ?>}}</code></td><td class="num"><?= (int)$s['used'] ?></td><td><?= fmt_date($s['updated_at']) ?></td></tr>
  <?php endforeach ?>
  </tbody>
</table>
<?php endif ?>
</div>
