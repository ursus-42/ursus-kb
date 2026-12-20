<?php /** @var string $content */ use App\Core\Session; $flash = Session::takeFlash(); ?><!DOCTYPE html>
<html lang="de-CH">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= e(($title ?? 'Anmelden') . ' – ' . (\App\Core\Config::installed() ? setting('site_name') : 'ursus-kb')) ?></title>
<meta name="color-scheme" content="light dark">
<script src="<?= asset('theme.js') ?>"></script>
<link rel="stylesheet" href="<?= asset('app.css') ?>">
<link rel="icon" href="<?= asset('favicon.svg') ?>" type="image/svg+xml">
<script src="<?= asset('app.js') ?>" defer></script>
<script src="<?= asset('vendor/qrcode.js') ?>" defer></script>
<script src="<?= asset('admin.js') ?>" defer></script>
</head>
<body class="plain">
<main id="inhalt" class="plain-main">
  <div class="plain-brand"><span class="brand-mark" aria-hidden="true">U</span><span><?= e(\App\Core\Config::installed() ? setting('site_name') : 'ursus-kb') ?></span></div>
  <?= \App\Core\View::partial('partials/flash', ['flash' => $flash]) ?>
  <?= $content ?>
</main>
</body>
</html>
