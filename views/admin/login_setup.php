<?php /** @var string $secret @var string $uri */ ?>
<div class="card form auth-card wide">
  <h1>Anmeldung absichern</h1>
  <p>Für die Verwaltung braucht es neben dem Passwort einen zweiten Faktor. Wähle eine Variante – weitere kannst du später im Profil ergänzen.</p>

  <h2><?= icon('key') ?> Passkey (empfohlen)</h2>
  <p class="small muted">Mit Fingerabdruck, Gesichtserkennung oder PIN des Geräts bzw. Sicherheitsschlüssels. Danach genügt der Passkey allein zum Anmelden.</p>
  <label for="pk-label">Bezeichnung</label>
  <input id="pk-label" value="<?= e('Passkey ' . date('d.m.Y')) ?>" maxlength="120">
  <button type="button" class="btn btn-primary" data-passkey-register="<?= e(url('/admin/passkey/registrieren-optionen')) ?>" data-passkey-save="<?= e(url('/admin/passkey/registrieren')) ?>" data-label-input="pk-label">Passkey einrichten</button>
  <p class="passkey-msg small" role="status" aria-live="polite"></p>

  <div class="divider"><span>oder</span></div>

  <h2><?= icon('shield') ?> Authenticator-App</h2>
  <p class="small muted">z. B. Microsoft Authenticator, Google Authenticator, 1Password. QR-Code scannen und den angezeigten Code eingeben.</p>
  <div class="qr" data-qr="<?= e($uri) ?>" aria-label="QR-Code für die Authenticator-App"></div>
  <p class="small">Manuell: <code class="secret"><?= e(trim(chunk_split($secret, 4, ' '))) ?></code></p>
  <form method="post" action="<?= url('/admin/login/einrichten/totp') ?>">
    <?= csrf_field() ?>
    <label for="s-code">Code aus der App<span class="req">*</span></label>
    <input id="s-code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required>
    <button class="btn" type="submit">Bestätigen</button>
  </form>
</div>
<input type="hidden" id="csrf" value="<?= e(\App\Core\Session::csrf()) ?>">
