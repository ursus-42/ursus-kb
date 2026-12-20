<?php
// Fallback, falls der Hauptordner Webroot ist und .htaccess nicht greift.
declare(strict_types=1);

require __DIR__ . '/src/bootstrap.php';

\App\App::handle();
