<?php
declare(strict_types=1);

namespace App\Controller;

use App\Core\Config;
use App\Core\Db;
use App\Core\HttpException;
use App\Core\Migrator;
use App\Core\Redirect;
use App\Core\Request;
use App\Core\Router;
use App\Core\Session;
use App\Core\Settings;
use App\Core\ValidationError;
use App\Core\View;
use App\Domain\Users;

/** Installation im Browser: Voraussetzungen prüfen, Datenbank verbinden, config.php schreiben, Tabellen anlegen, Admin anlegen. */
final class InstallController
{
    public static function routes(Router $r): void
    {
        $r->get('/install', [self::class, 'form']);
        $r->post('/install', [self::class, 'install']);
    }

    /** @return list<array{0:string,1:bool,2:string}> */
    public static function checks(): array
    {
        $cfgDir = dirname(kb_config_path());
        $storage = storage_path();
        $ext = static fn(string $e) => extension_loaded($e);
        return [
            ['PHP 8.1 oder neuer', PHP_VERSION_ID >= 80100, PHP_VERSION],
            ['PDO MySQL', $ext('pdo_mysql'), ''],
            ['OpenSSL', $ext('openssl'), ''],
            ['mbstring', $ext('mbstring'), ''],
            ['fileinfo', $ext('fileinfo'), ''],
            ['zip (für Updates)', $ext('zip'), ''],
            ['zlib (für Sicherungen)', $ext('zlib'), ''],
            ['Ordner für config.php beschreibbar', is_writable($cfgDir), $cfgDir],
            ['Ordner storage beschreibbar', is_dir($storage) ? is_writable($storage) : is_writable(dirname($storage)), $storage],
        ];
    }

    public static function form(Request $r): void
    {
        if (Config::installed()) {
            throw new HttpException(404, 'Die App ist bereits installiert.');
        }
        View::show('install', ['title' => 'Installation', 'checks' => self::checks(), 'robots' => 'noindex'], 'admin/layout_plain');
    }

    public static function install(Request $r): void
    {
        if (Config::installed()) {
            throw new HttpException(404, 'Die App ist bereits installiert.');
        }
        Session::checkCsrf($r);
        foreach (self::checks() as [$label, $ok]) {
            if (!$ok && !str_starts_with($label, 'zip')) {
                throw new ValidationError('Voraussetzung fehlt: ' . $label);
            }
        }
        $db = [
            'host' => $r->input('db_host', 'localhost'), 'port' => (int)$r->input('db_port', '3306'),
            'name' => $r->input('db_name'), 'user' => $r->input('db_user'), 'pass' => (string)($_POST['db_pass'] ?? ''),
        ];
        if ($db['name'] === '' || $db['user'] === '') {
            throw new ValidationError('Bitte Datenbankname und Benutzer angeben.');
        }
        try {
            $pdo = Db::connect($db);
        } catch (\PDOException $e) {
            throw new ValidationError('Keine Verbindung zur Datenbank: ' . $e->getMessage());
        }
        $name = $r->input('admin_name');
        $email = $r->input('admin_email');
        $pw = (string)($_POST['password'] ?? '');
        \App\Core\Auth::validatePassword($pw, (string)($_POST['password2'] ?? ''));
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new ValidationError('Bitte Name und Mailadresse für den Admin angeben.');
        }
        $base = rtrim($r->input('base_url', $r->origin() . Request::basePath()), '/');
        if (!preg_match('#^https?://#', $base)) {
            throw new ValidationError('Die Adresse der Seite muss mit https:// beginnen.');
        }

        Db::use($pdo);
        $cfg = [
            'db' => $db,
            'app_key' => bin2hex(random_bytes(32)),
            'base_url' => $base,
            'debug' => false,
        ];
        Config::set($cfg);
        Migrator::ensureTable();
        if ((int)Db::value('SELECT COUNT(*) FROM schema_migrations') > 0) {
            throw new ValidationError('In dieser Datenbank ist schon eine Wissensdatenbank installiert. Bitte eine leere Datenbank verwenden.');
        }
        Migrator::run();
        foreach (['storage', 'storage/media', 'storage/backups', 'storage/tmp', 'storage/sessions'] as $d) {
            $p = $d === 'storage' ? storage_path() : storage_path(substr($d, 8));
            if (!is_dir($p)) {
                @mkdir($p, 0770, true);
            }
        }
        $site = $r->input('site_name', 'Hilfe-Center');
        Settings::set('site_name', $site !== '' ? $site : 'Hilfe-Center');
        Settings::set('mail_from', filter_var($r->input('mail_from'), FILTER_VALIDATE_EMAIL) ? $r->input('mail_from') : '');
        Settings::set('notify_email', $email);
        Users::createStaff($name, $email, 'admin', $pw, $pw);
        Config::write(kb_config_path(), $cfg);
        Session::flash('ok', 'Installation abgeschlossen. Melde dich jetzt an und richte Passkey oder Authenticator-App ein.');
        throw new Redirect('/admin/login');
    }
}
