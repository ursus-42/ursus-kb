<?php /** @var list<array{0:string,1:bool,2:string}> $checks */ $ok = !in_array(false, array_map(static fn($c) => $c[1] || str_starts_with($c[0], 'zip'), $checks), true); ?>
<div class="card form auth-card wide">
  <h1>Installation</h1>
  <h2>Voraussetzungen</h2>
  <ul class="checklist">
    <?php foreach ($checks as [$label, $pass, $detail]): ?>
      <li class="<?= $pass ? 'ok' : 'bad' ?>"><?= icon($pass ? 'check' : 'x') ?> <?= e($label) ?><?= $detail !== '' ? ' <span class="muted small">' . e($detail) . '</span>' : '' ?></li>
    <?php endforeach ?>
  </ul>
  <?php if (!$ok): ?><div class="alert alert-error"><?= icon('warn') ?><span>Bitte zuerst die fehlenden Voraussetzungen beheben und die Seite neu laden.</span></div><?php endif ?>
  <form method="post" action="<?= url('/install') ?>">
    <?= csrf_field() ?>
    <h2>Datenbank (MySQL/MariaDB, leer)</h2>
    <div class="row2">
      <div><label for="i1">Server</label><input id="i1" name="db_host" value="<?= e(old('db_host', 'localhost')) ?>" required></div>
      <div><label for="i2">Port</label><input id="i2" name="db_port" value="<?= e(old('db_port', '3306')) ?>" required></div>
      <div><label for="i3">Datenbank<span class="req">*</span></label><input id="i3" name="db_name" value="<?= e(old('db_name')) ?>" required></div>
      <div><label for="i4">Benutzer<span class="req">*</span></label><input id="i4" name="db_user" value="<?= e(old('db_user')) ?>" required autocomplete="off"></div>
      <div><label for="i5">Passwort</label><input id="i5" type="password" name="db_pass" autocomplete="new-password"></div>
    </div>
    <h2>Seite</h2>
    <div class="row2">
      <div><label for="i6">Name der Seite</label><input id="i6" name="site_name" value="<?= e(old('site_name', 'Hilfe-Center')) ?>"></div>
      <div><label for="i7">Adresse der Seite</label><input id="i7" name="base_url" value="<?= e(old('base_url', (new \App\Core\Request())->origin() . \App\Core\Request::basePath())) ?>"></div>
      <div><label for="i8">Absender für Mails</label><input id="i8" type="email" name="mail_from" value="<?= e(old('mail_from')) ?>" placeholder="noreply@…"></div>
    </div>
    <h2>Erstes Admin-Konto</h2>
    <div class="row2">
      <div><label for="i9">Name<span class="req">*</span></label><input id="i9" name="admin_name" value="<?= e(old('admin_name')) ?>" required></div>
      <div><label for="i10">Mailadresse<span class="req">*</span></label><input id="i10" type="email" name="admin_email" value="<?= e(old('admin_email')) ?>" required autocomplete="username"></div>
      <div><label for="i11">Passwort (mind. 12 Zeichen)<span class="req">*</span></label><input id="i11" type="password" name="password" minlength="12" required autocomplete="new-password"></div>
      <div><label for="i12">Wiederholen<span class="req">*</span></label><input id="i12" type="password" name="password2" minlength="12" required autocomplete="new-password"></div>
    </div>
    <button class="btn btn-primary btn-block" type="submit"<?= $ok ? '' : ' disabled' ?>>Installieren</button>
  </form>
</div>
