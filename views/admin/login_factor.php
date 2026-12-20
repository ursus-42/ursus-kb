<?php /** @var bool $hasTotp @var bool $hasPasskey */ ?>
<div class="card form auth-card">
  <h1>Zweiter Faktor</h1>
  <?php if ($hasPasskey): ?>
  <button type="button" class="btn btn-primary btn-block" data-passkey-login="<?= e(url('/admin/passkey/login-optionen')) ?>" data-passkey-verify="<?= e(url('/admin/passkey/login')) ?>">
    <?= icon('key') ?> Mit Passkey bestätigen
  </button>
  <p class="passkey-msg small" role="status" aria-live="polite"></p>
  <div class="divider"><span>oder mit Code</span></div>
  <?php endif ?>
  <form method="post" action="<?= url('/admin/login/faktor') ?>">
    <?= csrf_field() ?>
    <label for="f-code"><?= $hasTotp ? 'Code aus der Authenticator-App' : 'Wiederherstellungscode' ?><span class="req">*</span></label>
    <input id="f-code" name="code" required autocomplete="one-time-code" inputmode="<?= $hasTotp ? 'numeric' : 'text' ?>" <?= $hasPasskey ? '' : 'autofocus' ?>>
    <button class="btn btn-block <?= $hasPasskey ? '' : 'btn-primary' ?>" type="submit">Anmelden</button>
  </form>
  <p class="small muted">Gerät verloren? Gib einen deiner Wiederherstellungscodes ein (Form XXXXX-XXXXX).</p>
</div>
<input type="hidden" id="csrf" value="<?= e(\App\Core\Session::csrf()) ?>">
