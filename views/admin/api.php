<?php /** @var list<array> $rows @var ?string $newToken */ ?>
<h1>API-Schlüssel</h1>
<p class="muted">Mit einem Schlüssel kann ein Programm (z. B. Claude) Beiträge als <strong>Entwurf</strong> anlegen und ändern, Bilder hochladen und Prüfungen festhalten. Veröffentlichen geht nur hier im Backend. Beschreibung der API: <code>docs/API.md</code>.</p>
<?php if ($newToken !== null): ?>
<section class="card alert-box">
  <h2>Neuer Schlüssel</h2>
  <p>Jetzt kopieren – er wird <strong>nur einmal</strong> angezeigt. Senden als <code>Authorization: Bearer …</code>.</p>
  <p><code class="token"><?= e($newToken) ?></code> <button type="button" class="btn btn-sm" data-copy="<?= e($newToken) ?>">Kopieren</button></p>
</section>
<?php endif ?>
<section class="card">
  <?php if ($rows === []): ?><p class="muted">Noch keine Schlüssel.</p><?php else: ?>
  <table class="table">
    <thead><tr><th>Name</th><th>Beginnt mit</th><th>Erstellt</th><th>Zuletzt verwendet</th><th></th></tr></thead>
    <tbody><?php foreach ($rows as $t): ?>
      <tr<?= $t['revoked_at'] ? ' class="muted"' : '' ?>><td><?= e($t['name']) ?><?= $t['revoked_at'] ? ' <span class="badge">widerrufen</span>' : '' ?></td><td><code><?= e($t['prefix']) ?>…</code></td><td><?= fmt_date($t['created_at']) ?></td><td><?= fmt_date($t['last_used_at'], true) ?></td>
        <td><form method="post" action="<?= url('/admin/api/' . $t['id']) ?>" data-confirm="<?= $t['revoked_at'] ? 'Schlüssel löschen?' : 'Schlüssel widerrufen? Er funktioniert danach nicht mehr.' ?>"><?= csrf_field() ?><button class="btn btn-sm btn-danger" name="do" value="<?= $t['revoked_at'] ? 'delete' : 'revoke' ?>"><?= $t['revoked_at'] ? 'Löschen' : 'Widerrufen' ?></button></form></td></tr>
    <?php endforeach ?></tbody>
  </table>
  <?php endif ?>
  <form class="form inline" method="post" action="<?= url('/admin/api') ?>">
    <?= csrf_field() ?>
    <label for="t-name">Name</label><input id="t-name" name="name" required placeholder="z. B. Claude" maxlength="120">
    <button class="btn btn-primary" type="submit">Schlüssel erzeugen</button>
  </form>
</section>
