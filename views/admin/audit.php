<?php /** @var list<array> $rows */ ?>
<h1>Protokoll</h1>
<section class="card">
<table class="table small">
  <thead><tr><th>Zeit</th><th>Wer</th><th>Aktion</th><th>Ziel</th><th>Details</th></tr></thead>
  <tbody><?php foreach ($rows as $r): ?>
    <tr><td><?= fmt_date($r['created_at'], true) ?></td><td><?= e($r['actor']) ?></td><td><?= e($r['action']) ?></td><td><?= e($r['target']) ?></td><td><?= e($r['detail']) ?></td></tr>
  <?php endforeach ?></tbody>
</table>
</section>
