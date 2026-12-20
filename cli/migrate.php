<?php
// Offene Datenbank-Änderungen einspielen: php cli/migrate.php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

if (PHP_SAPI !== 'cli') {
    exit(1);
}
if (!\App\Core\Config::installed()) {
    fwrite(STDERR, "Nicht installiert (config.php fehlt).\n");
    exit(2);
}
$done = \App\Core\Migrator::run();
echo $done === [] ? "Keine offenen Migrationen.\n" : 'Eingespielt: ' . implode(', ', $done) . "\n";
