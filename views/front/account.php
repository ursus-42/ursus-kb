<?php /** @var ?array $user @var ?array $pending @var list<array> $comments */ ?>
<section class="wrap narrow page">
<?php if ($user === null): ?>
  <h1>Anmelden oder registrieren</h1>
  <p class="lead">Mit einem Konto kommentieren Sie ohne jedes Mal einen Code. Ein Passwort brauchen Sie nicht – wir schicken Ihnen zum Anmelden einen Code per Mail.</p>
  <?php if (is_array($pending)): ?>
    <form class="card form" method="post" action="<?= url('/konto/bestaetigen') ?>">
      <?= csrf_field() ?>
      <p>Code an <strong><?= e($pending['email']) ?></strong> gesendet.</p>
      <label for="a-code">Code<span class="req">*</span></label>
      <input id="a-code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required autofocus>
      <button class="btn btn-primary" type="submit"><?= $pending['purpose'] === 'register' ? 'Konto bestätigen' : 'Anmelden' ?></button>
    </form>
    <p class="small"><a href="<?= url('/konto') ?>">Andere Mailadresse</a></p>
  <?php else: ?>
    <form class="card form" method="post" action="<?= url('/konto/code') ?>">
      <?= csrf_field() ?>
      <label for="a-email">Mailadresse<span class="req">*</span></label>
      <input id="a-email" type="email" name="email" required autocomplete="email" value="<?= e(old('email')) ?>">
      <label for="a-name">Name <span class="muted small">(nur für ein neues Konto)</span></label>
      <input id="a-name" name="name" maxlength="120" autocomplete="name" value="<?= e(old('name')) ?>">
      <label class="check"><input type="checkbox" name="remember" value="1" checked> Auf diesem Gerät angemeldet bleiben (90 Tage)</label>
      <button class="btn btn-primary" type="submit">Code anfordern</button>
    </form>
  <?php endif ?>
<?php else: ?>
  <h1>Mein Konto</h1>
  <div class="card">
    <p><strong><?= e($user['name']) ?></strong><br><span class="muted"><?= e($user['email']) ?></span></p>
    <form class="form inline" method="post" action="<?= url('/konto/name') ?>">
      <?= csrf_field() ?>
      <label for="n-name">Angezeigter Name</label>
      <input id="n-name" name="name" value="<?= e($user['name']) ?>" maxlength="120" required>
      <button class="btn" type="submit">Speichern</button>
    </form>
  </div>
  <h2 class="section-title">Meine Kommentare</h2>
  <?php if ($comments === []): ?><p class="muted">Noch keine.</p><?php endif ?>
  <?php foreach ($comments as $c): ?>
    <div class="comment">
      <p class="comment-head"><a href="<?= url('/beitrag/' . $c['slug']) ?>"><?= e($c['title']) ?></a> <span class="muted"><?= fmt_date($c['created_at'], true) ?></span>
        <span class="badge"><?= ['approved' => 'veröffentlicht', 'pending' => 'wartet auf Freischaltung', 'rejected' => 'abgelehnt', 'unverified' => 'nicht bestätigt'][$c['status']] ?></span></p>
      <div class="comment-body"><?= nl2br(e($c['body'])) ?></div>
    </div>
  <?php endforeach ?>
  <form method="post" action="<?= url('/konto/abmelden') ?>"><?= csrf_field() ?><button class="btn" type="submit"><?= icon('logout') ?> Abmelden</button></form>
  <details class="card danger-zone">
    <summary>Konto löschen</summary>
    <form class="form" method="post" action="<?= url('/konto/loeschen') ?>" data-confirm="Konto und alle Ihre Kommentare endgültig löschen?">
      <?= csrf_field() ?>
      <p>Ihr Konto und alle Ihre Kommentare werden endgültig gelöscht. Das lässt sich nicht rückgängig machen.</p>
      <label class="check"><input type="checkbox" name="confirm" value="1" required> Ja, Konto und Kommentare löschen</label>
      <button class="btn btn-danger" type="submit">Konto endgültig löschen</button>
    </form>
  </details>
<?php endif ?>
</section>
