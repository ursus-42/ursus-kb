<?php /** @var list<array> $staff @var list<array> $customers */ ?>
<h1>Benutzer</h1>
<section class="card">
  <h2>Redaktion</h2>
  <table class="table">
    <thead><tr><th>Name</th><th>Rolle</th><th>Anmeldung</th><th>Zuletzt</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($staff as $s): ?>
      <tr<?= (int)$s['active'] ? '' : ' class="muted"' ?>>
        <td><?= e($s['name']) ?><br><span class="small muted"><?= e($s['email']) ?></span><?= (int)$s['active'] ? '' : ' <span class="badge badge-err">gesperrt</span>' ?></td>
        <td>
          <form method="post" action="<?= url('/admin/benutzer/' . $s['id']) ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="do" value="role">
            <label class="sr-only" for="role-<?= $s['id'] ?>">Rolle</label>
            <select id="role-<?= $s['id'] ?>" name="role" data-autosubmit><option value="editor"<?= $s['role'] === 'editor' ? ' selected' : '' ?>>Redaktion</option><option value="admin"<?= $s['role'] === 'admin' ? ' selected' : '' ?>>Admin</option></select>
          </form>
        </td>
        <td class="small"><?= (int)$s['passkeys'] ?> Passkey(s)<?= $s['totp_secret'] !== null ? ', App' : '' ?></td>
        <td class="small"><?= fmt_date($s['last_login_at'], true) ?></td>
        <td class="row-actions">
          <form method="post" action="<?= url('/admin/benutzer/' . $s['id']) ?>"><?= csrf_field() ?><button class="btn btn-sm" name="do" value="<?= (int)$s['active'] ? 'lock' : 'unlock' ?>"><?= (int)$s['active'] ? 'Sperren' : 'Entsperren' ?></button></form>
          <form method="post" action="<?= url('/admin/benutzer/' . $s['id']) ?>" data-confirm="Passkeys, App und Codes dieser Person zurücksetzen? Beim nächsten Anmelden richtet sie neu ein."><?= csrf_field() ?><button class="btn btn-sm" name="do" value="factors">Faktoren zurücksetzen</button></form>
        </td>
      </tr>
    <?php endforeach ?>
    </tbody>
  </table>
</section>
<section class="card form">
  <h2>Neues Redaktionskonto</h2>
  <form method="post" action="<?= url('/admin/benutzer') ?>" class="row3">
    <?= csrf_field() ?>
    <div><label for="u-name">Name<span class="req">*</span></label><input id="u-name" name="name" required value="<?= e(old('name')) ?>"></div>
    <div><label for="u-email">Mailadresse<span class="req">*</span></label><input id="u-email" type="email" name="email" required value="<?= e(old('email')) ?>"></div>
    <div><label for="u-role">Rolle</label><select id="u-role" name="role"><option value="editor">Redaktion</option><option value="admin">Admin</option></select></div>
    <div><label for="u-pw">Startpasswort (mind. 12 Zeichen)<span class="req">*</span></label><input id="u-pw" type="password" name="password" required minlength="12" autocomplete="new-password"></div>
    <div><label for="u-pw2">Wiederholen<span class="req">*</span></label><input id="u-pw2" type="password" name="password2" required minlength="12" autocomplete="new-password"></div>
    <div><button class="btn btn-primary" type="submit">Anlegen</button></div>
  </form>
</section>
<section class="card">
  <h2>Kundenkonten</h2>
  <?php if ($customers === []): ?><p class="muted">Noch keine.</p><?php else: ?>
  <table class="table">
    <thead><tr><th>Name</th><th>Mailadresse</th><th class="num">Kommentare</th><th>Seit</th><th></th></tr></thead>
    <tbody><?php foreach ($customers as $c): ?>
      <tr<?= (int)$c['active'] ? '' : ' class="muted"' ?>><td><?= e($c['name']) ?></td><td><?= e($c['email']) ?></td><td class="num"><?= (int)$c['comments'] ?></td><td><?= fmt_date($c['created_at']) ?></td>
        <td><form method="post" action="<?= url('/admin/benutzer/' . $c['id']) ?>"><?= csrf_field() ?><button class="btn btn-sm" name="do" value="<?= (int)$c['active'] ? 'lock' : 'unlock' ?>"><?= (int)$c['active'] ? 'Sperren' : 'Entsperren' ?></button></form></td></tr>
    <?php endforeach ?></tbody>
  </table>
  <?php endif ?>
</section>
