<?php /** @var list<array> $rows */ ?>
<h1>Weiterleitungen</h1>
<p class="muted">Alte Adressen (z. B. aus phpMyFAQ) leiten auf neue Seiten weiter. Umbenannte Beiträge erhalten automatisch eine Weiterleitung.</p>
<section class="card">
  <form class="form row3" method="post" action="<?= url('/admin/weiterleitungen') ?>">
    <?= csrf_field() ?>
    <div><label for="r-src">Alte Adresse</label><input id="r-src" name="source" required placeholder="/content/4/89/de/…html"></div>
    <div><label for="r-dst">Ziel</label><input id="r-dst" name="target" required placeholder="/beitrag/…"></div>
    <div><button class="btn btn-primary" type="submit">Hinzufügen</button></div>
  </form>
  <details class="bulk"<?= old('lines') !== '' ? ' open' : '' ?>>
    <summary>Mehrere auf einmal …</summary>
    <form class="form" method="post" action="<?= url('/admin/weiterleitungen') ?>">
      <?= csrf_field() ?>
      <label for="r-lines">Pro Zeile: alte Adresse <code>;</code> neue Adresse (auch aus Excel kopiert, Tabulator geht ebenso)</label>
      <textarea id="r-lines" name="lines" rows="8" class="mono" placeholder="https://kb.example.ch/content/4/89/de/alt.html ; /beitrag/neu"><?= e(old('lines')) ?></textarea>
      <button class="btn btn-primary" name="do" value="bulk">Alle speichern</button>
    </form>
  </details>
  <?php if ($rows !== []): ?>
  <table class="table">
    <thead><tr><th>Alte Adresse</th><th>Ziel</th><th class="num">Aufrufe</th><th></th></tr></thead>
    <tbody><?php foreach ($rows as $x): ?>
      <tr><td><code><?= e($x['source_path']) ?></code></td><td><a href="<?= url($x['target_path']) ?>"><?= e($x['target_path']) ?></a></td><td class="num"><?= (int)$x['hits'] ?></td>
        <td><form method="post" action="<?= url('/admin/weiterleitungen') ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$x['id'] ?>"><button class="btn btn-sm btn-danger" name="do" value="delete">Löschen</button></form></td></tr>
    <?php endforeach ?></tbody>
  </table>
  <?php endif ?>
</section>
