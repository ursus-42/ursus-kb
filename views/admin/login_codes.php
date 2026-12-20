<?php /** @var list<string> $codes */ ?>
<div class="card form auth-card">
  <h1>Wiederherstellungscodes</h1>
  <p>Falls du dein Gerät verlierst, meldest du dich mit einem dieser Codes an. Jeder Code gilt einmal. <strong>Bewahre sie sicher auf</strong> (z. B. in KeePass) – sie werden nur jetzt angezeigt.</p>
  <ul class="codes"><?php foreach ($codes as $c): ?><li><code><?= e($c) ?></code></li><?php endforeach ?></ul>
  <form method="post" action="<?= url('/admin/login/fertig') ?>">
    <?= csrf_field() ?>
    <label class="check"><input type="checkbox" required> Ich habe die Codes gesichert.</label>
    <button class="btn btn-primary btn-block" type="submit">Weiter zur Verwaltung</button>
  </form>
</div>
