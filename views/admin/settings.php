<?php $s = static fn(string $k) => e(setting($k)); $chk = static fn(string $k) => setting($k) === '1' ? ' checked' : ''; ?>
<h1>Einstellungen</h1>
<form method="post" action="<?= url('/admin/einstellungen') ?>" enctype="multipart/form-data">
  <?= csrf_field() ?>
  <section class="card form">
    <h2>Seite</h2>
    <div class="row2">
      <div><label for="s1">Name der Seite<span class="req">*</span></label><input id="s1" name="site_name" required value="<?= $s('site_name') ?>"></div>
      <div><label for="s2">Frage über der Suche</label><input id="s2" name="site_tagline" value="<?= $s('site_tagline') ?>"></div>
      <div><label for="s3">Firma (Fusszeile)</label><input id="s3" name="company" value="<?= $s('company') ?>"></div>
      <div><label for="s4">Text in der Fusszeile</label><input id="s4" name="footer_text" value="<?= $s('footer_text') ?>"></div>
      <div><label for="s5">Kontakt-Link</label><input id="s5" name="contact_url" value="<?= $s('contact_url') ?>" placeholder="https://…"></div>
      <div><label for="s6">Beschriftung Kontakt</label><input id="s6" name="contact_label" value="<?= $s('contact_label') ?>"></div>
      <div><label for="s7">Datenschutz-Link</label><input id="s7" name="privacy_url" value="<?= $s('privacy_url') ?>" placeholder="https://…"></div>
      <div><label for="s7b">Impressum-Link</label><input id="s7b" name="imprint_url" value="<?= $s('imprint_url') ?>" placeholder="https://…"></div>
      <div><label for="s8">Logo (PNG/JPG/WebP)</label><input id="s8" type="file" name="logo" accept="image/png,image/jpeg,image/webp">
        <?php if (setting('logo_media') !== ''): ?><label class="check"><input type="checkbox" name="logo_remove" value="1"> Logo entfernen</label><?php endif ?>
        <label class="check"><input type="checkbox" name="brand_show_name" value="1"<?= setting('brand_hide_name') === '1' ? '' : ' checked' ?>> Titel neben dem Logo anzeigen</label></div>
    </div>
  </section>
  <section class="card form">
    <h2>Inhalte und Kommentare</h2>
    <div class="row2">
      <div><label for="s9">Prüfabstand in Monaten</label><input id="s9" type="number" min="1" max="60" name="review_months" value="<?= $s('review_months') ?>"></div>
      <div><label for="s10">Text des KI-Vermerks</label><input id="s10" name="ai_note" value="<?= $s('ai_note') ?>"></div>
    </div>
    <label class="check"><input type="checkbox" name="comments_enabled" value="1"<?= $chk('comments_enabled') ?>> Kommentare erlauben</label>
    <label class="check"><input type="checkbox" name="comments_moderated" value="1"<?= $chk('comments_moderated') ?>> Kommentare erst nach Freischaltung anzeigen</label>
    <label for="s12">Hinweis unter jedem Beitrag <span class="muted small">(leer = keiner)</span></label>
    <textarea id="s12" name="article_disclaimer" rows="3" maxlength="1000"><?= $s('article_disclaimer') ?></textarea>
    <label for="s13">Kommentarregeln beim Formular <span class="muted small">(leer = keine)</span></label>
    <textarea id="s13" name="comment_rules" rows="3" maxlength="1000"><?= $s('comment_rules') ?></textarea>
    <label for="s11">Benachrichtigung bei neuen Kommentaren an</label><input id="s11" type="email" name="notify_email" value="<?= $s('notify_email') ?>">
  </section>
  <section class="card form">
    <h2>Mailversand</h2>
    <div class="row2">
      <div><label for="m1">Absender-Adresse</label><input id="m1" type="email" name="mail_from" value="<?= $s('mail_from') ?>"></div>
      <div><label for="m2">Absender-Name</label><input id="m2" name="mail_from_name" value="<?= $s('mail_from_name') ?>"></div>
      <div><label for="m3">Versand</label><select id="m3" name="mail_transport"><option value="mail"<?= setting('mail_transport') === 'mail' ? ' selected' : '' ?>>PHP mail() des Hostings</option><option value="smtp"<?= setting('mail_transport') === 'smtp' ? ' selected' : '' ?>>SMTP-Server</option></select></div>
      <div><label for="m4">SMTP-Server</label><input id="m4" name="smtp_host" value="<?= $s('smtp_host') ?>"></div>
      <div><label for="m5">Port</label><input id="m5" name="smtp_port" value="<?= $s('smtp_port') ?>"></div>
      <div><label for="m6">Verschlüsselung</label><select id="m6" name="smtp_secure"><?php foreach (['tls' => 'STARTTLS (587)', 'ssl' => 'SSL/TLS (465)', 'none' => 'keine'] as $k => $l): ?><option value="<?= $k ?>"<?= setting('smtp_secure') === $k ? ' selected' : '' ?>><?= $l ?></option><?php endforeach ?></select></div>
      <div><label for="m7">Benutzer</label><input id="m7" name="smtp_user" value="<?= $s('smtp_user') ?>" autocomplete="off"></div>
      <div><label for="m8">Passwort <span class="muted small">(leer = unverändert)</span></label><input id="m8" type="password" name="smtp_pass" autocomplete="new-password" placeholder="<?= setting('smtp_pass') !== '' ? '••••••••' : '' ?>"></div>
    </div>
  </section>
  <section class="card form">
    <h2>Aktualisierung</h2>
    <label class="check"><input type="checkbox" name="update_auto" value="1"<?= $chk('update_auto') ?>> Neue Versionen automatisch installieren (braucht einen Cronjob, siehe README)</label>
  </section>
  <button class="btn btn-primary" type="submit">Speichern</button>
</form>
<form method="post" action="<?= url('/admin/einstellungen/testmail') ?>" class="mt"><?= csrf_field() ?><button class="btn" type="submit">Testmail an mich senden</button></form>
