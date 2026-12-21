<div class="card form auth-card">
  <h1>Anmelden</h1>
  <button type="button" class="btn btn-primary btn-block" data-passkey-login="<?= e(url('/admin/passkey/login-optionen')) ?>" data-passkey-verify="<?= e(url('/admin/passkey/login')) ?>">
    <?= icon('key') ?> Mit Passkey anmelden
  </button>
  <p class="passkey-msg small" role="status" aria-live="polite"></p>
  <label class="check"><input type="checkbox" id="l-remember" name="remember" value="1" form="login-pw" data-remember> 90 Tage auf diesem Gerät angemeldet bleiben</label>
  <div class="divider"><span>oder mit Passwort</span></div>
  <form id="login-pw" method="post" action="<?= url('/admin/login') ?>">
    <?= csrf_field() ?>
    <label for="l-email">Mailadresse<span class="req">*</span></label>
    <input id="l-email" type="email" name="email" required autocomplete="username webauthn" value="<?= e(old('email')) ?>">
    <label for="l-pw">Passwort<span class="req">*</span></label>
    <input id="l-pw" type="password" name="password" required autocomplete="current-password">
    <button class="btn btn-block" type="submit">Weiter</button>
  </form>
  <p class="small muted">Nach dem Passwort folgt der zweite Faktor (Passkey oder Code aus der Authenticator-App).</p>
</div>
<input type="hidden" id="csrf" value="<?= e(\App\Core\Session::csrf()) ?>">
