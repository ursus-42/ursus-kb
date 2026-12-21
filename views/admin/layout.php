<?php
/** @var string $content */
use App\Core\Auth;
use App\Core\Db;
use App\Core\Request;
use App\Core\Session;

$u = Auth::user();
$flash = Session::takeFlash();
$path = (new Request())->path;
$pendingC = (int)Db::value("SELECT COUNT(*) FROM comments WHERE status = 'pending'");
$drafts = (int)Db::value("SELECT COUNT(*) FROM articles WHERE status = 'draft' OR draft_json IS NOT NULL");
$items = [
    ['/admin', 'Übersicht', 'home', true, 0],
    ['/admin/beitraege', 'Beiträge', 'doc', true, $drafts],
    ['/admin/kategorien', 'Kategorien', 'folder', true, 0],
    ['/admin/schlagworte', 'Schlagworte', 'tag', true, 0],
    ['/admin/bausteine', 'Bausteine', 'puzzle', true, 0],
    ['/admin/bilder', 'Bilder', 'image', true, 0],
    ['/admin/kommentare', 'Kommentare', 'chat', true, $pendingC],
    ['/admin/benutzer', 'Benutzer', 'user', Auth::isAdmin(), 0],
    ['/admin/einstellungen', 'Einstellungen', 'gear', Auth::isAdmin(), 0],
    ['/admin/api', 'API-Schlüssel', 'key', Auth::isAdmin(), 0],
    ['/admin/weiterleitungen', 'Weiterleitungen', 'refresh', Auth::isAdmin(), 0],
    ['/admin/aktualisierung', 'Aktualisierung', 'shield', Auth::isAdmin(), 0],
    ['/admin/protokoll', 'Protokoll', 'clock', Auth::isAdmin(), 0],
];
?><!DOCTYPE html>
<html lang="de-CH">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= e(($title ?? 'Verwaltung') . ' – ' . setting('site_name')) ?></title>
<meta name="color-scheme" content="light">
<script src="<?= asset('theme.js') ?>"></script>
<link rel="stylesheet" href="<?= asset('app.css') ?>">
<link rel="icon" href="<?= asset('favicon.svg') ?>" type="image/svg+xml">
<script src="<?= asset('app.js') ?>" defer></script>
<script src="<?= asset('vendor/qrcode.js') ?>" defer></script>
<?php if (str_contains($content, 'data-md-editor')): ?><script src="<?= asset('vendor/editor/editor.bundle.js') ?>" defer></script>
<?php endif ?><script src="<?= asset('admin.js') ?>" defer></script>
</head>
<body class="admin">
<a class="skip" href="#inhalt">Zum Inhalt</a>
<div class="shell">
  <nav class="side" aria-label="Verwaltung">
    <a class="side-brand" href="<?= url('/admin') ?>"><span class="brand-mark" aria-hidden="true"><?= e(mb_strtoupper(mb_substr(setting('site_name'), 0, 1))) ?></span><span><?= e(setting('site_name')) ?></span></a>
    <ul>
      <?php foreach ($items as [$href, $label, $ic, $show, $badge]): if (!$show) { continue; }
        $active = $href === '/admin' ? $path === '/admin' : str_starts_with($path, $href); ?>
      <li><a href="<?= url($href) ?>"<?= $active ? ' aria-current="page"' : '' ?>><?= icon($ic) ?><span><?= e($label) ?></span><?php if ($badge > 0): ?><span class="side-badge"><?= $badge ?></span><?php endif ?></a></li>
      <?php endforeach ?>
    </ul>
    <ul class="side-bottom">
      <li><a href="<?= url('/') ?>"><?= icon('eye') ?><span>Zur Seite</span></a></li>
      <li><?= theme_toggle() ?></li>
      <li><a href="<?= url('/admin/profil') ?>"<?= str_starts_with($path, '/admin/profil') ? ' aria-current="page"' : '' ?>><?= icon('user') ?><span><?= e($u['name'] ?? '') ?></span></a></li>
      <li><form method="post" action="<?= url('/admin/abmelden') ?>"><?= csrf_field() ?><button type="submit"><?= icon('logout') ?><span>Abmelden</span></button></form></li>
    </ul>
  </nav>
  <main id="inhalt" class="admin-main">
    <?= \App\Core\View::partial('partials/flash', ['flash' => $flash]) ?>
    <?= $content ?>
    <p class="version muted small">ursus-kb <?= e(\App\Version::VERSION) ?></p>
  </main>
</div>
</body>
</html>
