<?php /** @var list<array> $tags */ ?>
<h1>Schlagworte</h1>
<p class="muted">Umbenennen ändert die Schreibweise überall, auch in Entwürfen. Gibt es den neuen Namen schon, werden die beiden Schlagworte
  zusammengeführt. Die alte Adresse leitet weiter. «Anzahl» zählt veröffentlichte Beiträge.</p>
<section class="card">
  <?php if ($tags === []): ?><p class="muted">Noch keine Schlagworte.</p><?php else: ?>
  <table class="table">
    <thead><tr><th>Schlagwort</th><th class="num">Anzahl</th><th></th></tr></thead>
    <tbody><?php foreach ($tags as $t): ?>
      <tr>
        <td><form class="inline-form" method="post" action="<?= url('/admin/schlagworte/' . $t['id']) ?>"><?= csrf_field() ?>
          <input name="name" value="<?= e($t['name']) ?>" aria-label="Name von «<?= e($t['name']) ?>»" maxlength="80" required>
          <button class="btn btn-sm">Speichern</button></form></td>
        <td class="num"><a href="<?= url('/schlagwort/' . $t['slug']) ?>"><?= (int)$t['n'] ?></a></td>
        <td><form method="post" action="<?= url('/admin/schlagworte/' . $t['id'] . '/loeschen') ?>" data-confirm="Schlagwort «<?= e($t['name']) ?>» aus allen Beiträgen entfernen?"><?= csrf_field() ?><button class="btn btn-sm btn-danger">Löschen</button></form></td>
      </tr>
    <?php endforeach ?></tbody>
  </table>
  <?php endif ?>
</section>
