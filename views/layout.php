<?php
/** @var string $content */
use App\Core\Auth;
use App\Core\Session;

$site = setting('site_name');
$logo = setting('logo_media');
$user = Auth::user();
$flash = Session::takeFlash();
$pageTitle = isset($title) && $title !== $site ? $title . ' – ' . $site : $site;
?><!DOCTYPE html>
<html lang="de-CH">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle) ?></title>
<?php if (!empty($description)): ?><meta name="description" content="<?= e(mb_substr((string)$description, 0, 300)) ?>"><?php endif ?>
<?php if (!empty($robots)): ?><meta name="robots" content="<?= e($robots) ?>"><?php endif ?>
<meta name="color-scheme" content="light">
<script src="<?= asset('theme.js') ?>"></script>
<link rel="stylesheet" href="<?= asset('app.css') ?>">
<link rel="icon" href="<?= asset('favicon.svg') ?>" type="image/svg+xml">
<script src="<?= asset('app.js') ?>" defer></script>
</head>
<body class="front">
<a class="skip" href="#inhalt">Zum Inhalt</a>
<header class="topbar">
  <div class="wrap topbar-inner">
    <a class="brand<?= $logo !== '' ? ' has-logo' : '' ?>" href="<?= url('/') ?>"<?= $logo !== '' && setting('brand_hide_name') === '1' ? ' aria-label="' . e($site) . ' – Startseite"' : '' ?>>
      <?php if ($logo !== ''): ?><img src="<?= e(url('/media/' . $logo)) ?>" alt="" class="brand-logo"><?php else: ?><span class="brand-mark" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($site, 0, 1))) ?></span><?php endif ?>
      <?php if ($logo === '' || setting('brand_hide_name') !== '1'): ?><span class="brand-name"><?= e($site) ?></span><?php endif ?>
    </a>
    <?php if (empty($hero)): ?>
    <form class="topsearch" action="<?= url('/suche') ?>" method="get" role="search">
      <label class="sr-only" for="topq">Suche</label>
      <input id="topq" type="search" name="q" placeholder="Suchen …" value="<?= e($q ?? '') ?>" autocomplete="off" data-suggest>
    </form>
    <?php endif ?>
    <nav class="topnav" aria-label="Konto">
      <?= theme_toggle() ?>
      <?php if ($user !== null && $user['role'] !== 'customer'): ?>
        <a href="<?= url('/admin') ?>"><?= icon('gear') ?> Verwaltung</a>
      <?php elseif ($user !== null): ?>
        <a href="<?= url('/konto') ?>"><?= icon('user') ?> <?= e($user['name']) ?></a>
      <?php else: ?>
        <a href="<?= url('/konto') ?>"><?= icon('user') ?> Anmelden</a>
      <?php endif ?>
    </nav>
  </div>
</header>
<main id="inhalt">
<?php if ($flash !== []): ?><div class="wrap"><?= \App\Core\View::partial('partials/flash', ['flash' => $flash]) ?></div><?php endif ?>
<?= $content ?>
</main>
<footer class="footer">
  <div class="wrap footer-inner">
    <span>© <?= date('Y') ?> <?= e(setting('company') ?: $site) ?></span>
    <?php if (setting('footer_text') !== ''): ?><span><?= e(setting('footer_text')) ?></span><?php endif ?>
    <span class="footer-links">
      <?php if (setting('contact_url') !== ''): ?><a href="<?= e(setting('contact_url')) ?>"><?= e(setting('contact_label') ?: 'Kontakt') ?></a><?php endif ?>
      <?php if (setting('privacy_url') !== ''): ?><a href="<?= e(setting('privacy_url')) ?>">Datenschutz</a><?php endif ?>
      <?php if (setting('imprint_url') !== ''): ?><a href="<?= e(setting('imprint_url')) ?>">Impressum</a><?php endif ?>
    </span>
  </div>
</footer>
</body>
</html>
