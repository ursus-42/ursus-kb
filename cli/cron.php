<?php
/*
 * Täglicher Cronjob (empfohlen), z. B.:  17 3 * * *  php /pfad/zu/ursus-kb/cli/cron.php
 * - räumt abgelaufene Codes und unbestätigte Kommentare auf
 * - installiert neue Versionen, wenn «automatisch aktualisieren» eingeschaltet ist (oder mit --update)
 * Optionen: --check (nur nachsehen), --update (sofort aktualisieren)
 */
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use App\Core\Audit;
use App\Core\Config;
use App\Core\Db;
use App\Core\Settings;
use App\Domain\Comments;
use App\Domain\EmailCodes;
use App\Domain\Updater;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
if (!Config::installed()) {
    fwrite(STDERR, "Nicht installiert.\n");
    exit(2);
}
$args = array_slice($argv, 1);
Audit::$actor = 'cron';

EmailCodes::purge();
Comments::purge();
Db::run('DELETE FROM remember_tokens WHERE expires_at < NOW()');
Db::run('DELETE FROM audit_log WHERE created_at < DATE_SUB(NOW(), INTERVAL 2 YEAR)');
foreach (glob(storage_path('sessions') . '/sess_*') ?: [] as $f) {
    if (filemtime($f) < time() - 86400) {
        @unlink($f);
    }
}

try {
    if (in_array('--check', $args, true)) {
        $i = Updater::check();
        echo 'Installiert ' . $i['current'] . ', neueste ' . $i['latest'] . ($i['available'] ? " – Update verfügbar\n" : " – aktuell\n");
    } elseif (in_array('--update', $args, true) || Settings::get('update_auto') === '1') {
        echo Updater::run(Updater::isGitCheckout() && in_array('--git', $args, true) ? 'git' : 'release') . "\n";
    }
} catch (\Throwable $e) {
    fwrite(STDERR, 'Update: ' . $e->getMessage() . "\n");
    exit(3);
}
