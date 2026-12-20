<?php /** @var ?array $info @var list<string> $pending @var bool $git @var list<array> $backups @var array $last @var array $lastCheck @var bool $signed */ ?>
<h1>Aktualisierung</h1>
<section class="card">
  <p>Installiert: <strong>Version <?= e(\App\Version::VERSION) ?></strong>
    <?php if ($last !== []): ?><span class="muted"> – zuletzt aktualisiert am <?= fmt_date($last['at'] ?? null, true) ?></span><?php endif ?></p>
  <p class="small muted">Quelle: öffentliches Repository <code><?= e(\App\Domain\Updater::REPO) ?></code>, Release-Paket mit Prüfsumme<?= $signed ? ' und Signatur' : ' (noch ohne Signatur – siehe README)' ?>.
    Vor jedem Update werden Datenbank und Programm gesichert; bei einem Fehler wird der alte Stand wiederhergestellt.</p>
  <?php if (is_array($info)): ?>
    <?php if ($info['available']): ?>
      <div class="alert alert-warn"><?= icon('info') ?><span>Neue Version <strong><?= e($info['latest']) ?></strong> verfügbar<?= $info['published'] ? ' (' . fmt_date($info['published']) . ')' : '' ?>.</span></div>
      <?php if ($info['notes'] !== ''): ?><details open><summary>Änderungen</summary><div class="content small"><?= \App\Domain\Markdown::toHtml($info['notes']) ?></div></details><?php endif ?>
      <form method="post" action="<?= url('/admin/aktualisierung') ?>" data-confirm="Version <?= e($info['latest']) ?> jetzt installieren?"><?= csrf_field() ?><button class="btn btn-primary" name="do" value="install">Jetzt installieren</button></form>
    <?php else: ?>
      <div class="alert alert-ok"><?= icon('check') ?><span>Die App ist aktuell (neueste Version <?= e($info['latest']) ?>).</span></div>
    <?php endif ?>
  <?php endif ?>
  <div class="actions">
    <form method="post" action="<?= url('/admin/aktualisierung') ?>"><?= csrf_field() ?><button class="btn" name="do" value="check"><?= icon('refresh') ?> Nach Updates suchen</button></form>
    <?php if ($git): ?><form method="post" action="<?= url('/admin/aktualisierung') ?>" data-confirm="git pull ausführen?"><?= csrf_field() ?><button class="btn" name="do" value="git">Mit git aktualisieren</button></form><?php endif ?>
    <form method="post" action="<?= url('/admin/aktualisierung') ?>"><?= csrf_field() ?><button class="btn" name="do" value="backup">Sicherung erstellen</button></form>
  </div>
  <?php if ($lastCheck !== []): ?><p class="small muted">Zuletzt gesucht: <?= fmt_date($lastCheck['at'] ?? null, true) ?></p><?php endif ?>
</section>
<?php if ($pending !== []): ?>
<section class="card">
  <h2>Offene Datenbank-Änderungen</h2>
  <p><?= e(implode(', ', $pending)) ?></p>
  <form method="post" action="<?= url('/admin/aktualisierung') ?>"><?= csrf_field() ?><button class="btn btn-primary" name="do" value="migrate">Jetzt einspielen</button></form>
</section>
<?php endif ?>
<section class="card">
  <h2>Sicherungen</h2>
  <p class="small muted">Unter <code>storage/backups</code> (von aussen nicht erreichbar). Es bleiben die neusten fünf bzw. zehn.</p>
  <?php if ($backups === []): ?><p class="muted">Noch keine.</p><?php else: ?>
  <ul class="plainlist small"><?php foreach ($backups as $b): ?><li><code><?= e($b['name']) ?></code> – <?= round($b['size'] / 1024) ?> KB</li><?php endforeach ?></ul>
  <?php endif ?>
</section>
