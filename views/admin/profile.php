<?php /** @var list<array> $devices @var array $u @var list<array> $passkeys @var int $codesLeft @var string $secret @var string $uri @var ?array $newCodes */ ?>
<h1>Profil und Anmeldung</h1>
<?php if ($newCodes !== null): ?>
<section class="card alert-box">
  <h2>Neue Wiederherstellungscodes</h2>
  <p>Jeder Code gilt einmal. <strong>Jetzt sicher ablegen</strong> – sie werden nur einmal angezeigt; ältere Codes gelten nicht mehr.</p>
  <ul class="codes"><?php foreach ($newCodes as $c): ?><li><code><?= e($c) ?></code></li><?php endforeach ?></ul>
</section>
<?php endif ?>
<div class="grid2">
  <section class="card form">
    <h2><?= icon('key') ?> Passkeys</h2>
    <?php if ($passkeys === []): ?><p class="muted">Noch keine.</p><?php else: ?>
    <table class="table">
      <tbody><?php foreach ($passkeys as $p): ?>
        <tr><td><?= e($p['label']) ?><br><span class="muted small">seit <?= fmt_date($p['created_at']) ?>, zuletzt <?= fmt_date($p['last_used_at']) ?></span></td>
          <td class="row-actions"><form method="post" action="<?= url('/admin/profil/passkey/' . $p['id'] . '/loeschen') ?>" data-confirm="Passkey entfernen?"><?= csrf_field() ?><button class="btn btn-sm btn-danger">Entfernen</button></form></td></tr>
      <?php endforeach ?></tbody>
    </table>
    <?php endif ?>
    <label for="pk-label">Bezeichnung</label>
    <input id="pk-label" value="<?= e('Passkey ' . date('d.m.Y')) ?>" maxlength="120">
    <button type="button" class="btn btn-primary" data-passkey-register="<?= e(url('/admin/passkey/registrieren-optionen')) ?>" data-passkey-save="<?= e(url('/admin/passkey/registrieren')) ?>" data-label-input="pk-label">Passkey hinzufügen</button>
    <p class="passkey-msg small" role="status" aria-live="polite"></p>
  </section>

  <section class="card form">
    <h2><?= icon('shield') ?> Authenticator-App</h2>
    <?php if ($u['totp_secret'] !== null): ?>
      <p><span class="badge badge-ok"><?= icon('check') ?> eingerichtet</span></p>
      <form method="post" action="<?= url('/admin/profil/totp/entfernen') ?>" data-confirm="Authenticator-App entfernen?"><?= csrf_field() ?><button class="btn btn-danger btn-sm">Entfernen</button></form>
      <details><summary>Neu einrichten (anderes Handy)</summary>
    <?php endif ?>
      <div class="qr" data-qr="<?= e($uri) ?>" aria-label="QR-Code"></div>
      <p class="small">Manuell: <code class="secret"><?= e(trim(chunk_split($secret, 4, ' '))) ?></code></p>
      <form method="post" action="<?= url('/admin/profil/totp') ?>">
        <?= csrf_field() ?>
        <label for="t-code">Code aus der App</label>
        <input id="t-code" name="code" inputmode="numeric" maxlength="7" required autocomplete="one-time-code">
        <button class="btn" type="submit">Bestätigen</button>
      </form>
    <?php if ($u['totp_secret'] !== null): ?></details><?php endif ?>
    <h3>Wiederherstellungscodes</h3>
    <p class="small"><?= $codesLeft ?> unbenutzte Codes.</p>
    <form method="post" action="<?= url('/admin/profil/codes') ?>" data-confirm="Neue Codes erzeugen? Die bisherigen gelten dann nicht mehr."><?= csrf_field() ?><button class="btn btn-sm">Neue Codes erzeugen</button></form>
  </section>
</div>
<section class="card">
  <h2><?= icon('user') ?> Angemeldete Geräte</h2>
  <p class="small muted">Geräte, auf denen «90 Tage angemeldet bleiben» gewählt wurde. Abmelden, Passwort ändern oder Sperren des Kontos beendet sie.</p>
  <?php if ($devices === []): ?><p class="muted">Keine gemerkten Anmeldungen.</p><?php else: ?>
  <table class="table">
    <thead><tr><th>Gerät</th><th>Angemeldet seit</th><th>Zuletzt genutzt</th><th>Gültig bis</th><th></th></tr></thead>
    <tbody><?php foreach ($devices as $d): ?>
      <tr><td><?= e(device_label((string)$d['user_agent'])) ?><?= $d['current'] ? ' <span class="badge badge-ok">dieses Gerät</span>' : '' ?></td>
        <td><?= fmt_date($d['created_at'], true) ?></td><td><?= fmt_date($d['last_used_at'], true) ?></td><td><?= fmt_date($d['expires_at']) ?></td>
        <td class="row-actions"><form method="post" action="<?= url('/admin/profil/geraete') ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$d['id'] ?>"><button class="btn btn-sm">Abmelden</button></form></td></tr>
    <?php endforeach ?></tbody>
  </table>
  <form method="post" action="<?= url('/admin/profil/geraete') ?>" data-confirm="Alle gemerkten Anmeldungen beenden?"><?= csrf_field() ?><input type="hidden" name="id" value="all"><button class="btn btn-sm btn-danger">Alle abmelden</button></form>
  <?php endif ?>
</section>
<section class="card form">
  <h2>Passwort ändern</h2>
  <form method="post" action="<?= url('/admin/profil/passwort') ?>" class="row3">
    <?= csrf_field() ?>
    <input type="text" name="username" value="<?= e($u['email']) ?>" autocomplete="username" hidden>
    <div><label for="p-cur">Aktuelles Passwort</label><input id="p-cur" type="password" name="current" required autocomplete="current-password"></div>
    <div><label for="p-new">Neues Passwort (mind. 12 Zeichen)</label><input id="p-new" type="password" name="password" required minlength="12" autocomplete="new-password"></div>
    <div><label for="p-new2">Wiederholen</label><input id="p-new2" type="password" name="password2" required minlength="12" autocomplete="new-password"></div>
    <div><button class="btn" type="submit">Ändern</button></div>
  </form>
</section>
<input type="hidden" id="csrf" value="<?= e(\App\Core\Session::csrf()) ?>">
