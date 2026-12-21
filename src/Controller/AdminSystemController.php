<?php
declare(strict_types=1);

namespace App\Controller;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Crypto;
use App\Core\Db;
use App\Core\Mailer;
use App\Core\Migrator;
use App\Core\Redirect;
use App\Core\Request;
use App\Core\Router;
use App\Core\Session;
use App\Core\Settings;
use App\Core\Totp;
use App\Core\ValidationError;
use App\Core\View;
use App\Domain\ApiTokens;
use App\Domain\Backup;
use App\Domain\Media;
use App\Domain\Redirects;
use App\Domain\Updater;
use App\Domain\Users;

/** Backend: Konten, Einstellungen, API-Schlüssel, Aktualisierung. */
final class AdminSystemController
{
    public static function routes(Router $r): void
    {
        $r->get('/admin/profil', [self::class, 'profile']);
        $r->post('/admin/profil/passwort', [self::class, 'profilePassword']);
        $r->post('/admin/profil/totp', [self::class, 'profileTotp']);
        $r->post('/admin/profil/totp/entfernen', [self::class, 'profileTotpRemove']);
        $r->post('/admin/profil/passkey/{id}/loeschen', [self::class, 'profilePasskeyDelete']);
        $r->post('/admin/profil/codes', [self::class, 'profileCodes']);
        $r->post('/admin/profil/geraete', [self::class, 'profileDevices']);
        $r->get('/admin/benutzer', [self::class, 'users']);
        $r->post('/admin/benutzer', [self::class, 'createUser']);
        $r->post('/admin/benutzer/{id}', [self::class, 'userAction']);
        $r->get('/admin/einstellungen', [self::class, 'settings']);
        $r->post('/admin/einstellungen', [self::class, 'saveSettings']);
        $r->post('/admin/einstellungen/testmail', [self::class, 'testMail']);
        $r->get('/admin/api', [self::class, 'api']);
        $r->post('/admin/api', [self::class, 'createToken']);
        $r->post('/admin/api/{id}', [self::class, 'tokenAction']);
        $r->get('/admin/weiterleitungen', [self::class, 'redirects']);
        $r->post('/admin/weiterleitungen', [self::class, 'redirectAction']);
        $r->get('/admin/aktualisierung', [self::class, 'update']);
        $r->post('/admin/aktualisierung', [self::class, 'updateAction']);
        $r->get('/admin/protokoll', [self::class, 'audit']);
    }

    // ---- Profil ----

    public static function profile(Request $r): void
    {
        $u = Auth::requireStaff();
        if (empty($_SESSION['profile_totp'])) {
            $_SESSION['profile_totp'] = Totp::newSecret();
        }
        $secret = (string)$_SESSION['profile_totp'];
        $codes = $_SESSION['new_codes'] ?? null;
        unset($_SESSION['new_codes']);
        View::show('admin/profile', [
            'title' => 'Profil und Anmeldung', 'u' => $u,
            'passkeys' => Db::all('SELECT * FROM passkeys WHERE user_id = :u ORDER BY created_at', ['u' => $u['id']]),
            'codesLeft' => (int)Db::value('SELECT COUNT(*) FROM recovery_codes WHERE user_id = :u AND used_at IS NULL', ['u' => $u['id']]),
            'secret' => $secret, 'uri' => Totp::uri($secret, (string)$u['email'], Settings::get('site_name')),
            'newCodes' => is_array($codes) ? $codes : null,
            'devices' => Auth::staffDevices((int)$u['id']),
        ], 'admin/layout');
    }

    /** Gemerkte Anmeldungen abmelden (einzeln oder alle) – Änderungswunsch 24. */
    public static function profileDevices(Request $r): void
    {
        $u = Auth::requireStaff();
        $id = $r->input('id');
        Auth::revokeRemembered((int)$u['id'], $id === 'all' ? null : (int)$id);
        Session::flash('ok', $id === 'all' ? 'Alle gemerkten Anmeldungen beendet.' : 'Gerät abgemeldet.');
        throw new Redirect('/admin/profil');
    }

    public static function profilePassword(Request $r): void
    {
        $u = Auth::requireStaff();
        if (!password_verify((string)($_POST['current'] ?? ''), (string)$u['password_hash'])) {
            throw new ValidationError('Das aktuelle Passwort ist falsch.');
        }
        Users::setPassword((int)$u['id'], (string)($_POST['password'] ?? ''), (string)($_POST['password2'] ?? ''));
        Session::flash('ok', 'Passwort geändert.');
        throw new Redirect('/admin/profil');
    }

    public static function profileTotp(Request $r): void
    {
        $u = Auth::requireStaff();
        $secret = (string)($_SESSION['profile_totp'] ?? '');
        $step = $secret !== '' ? Totp::verify($secret, $r->input('code')) : null;
        if ($step === null) {
            throw new ValidationError('Der Code stimmt nicht.');
        }
        Db::run('UPDATE users SET totp_secret = :s, totp_last_step = :t WHERE id = :id', ['s' => Crypto::encrypt($secret), 't' => $step, 'id' => $u['id']]);
        unset($_SESSION['profile_totp']);
        Audit::log('totp_setup', 'user:' . $u['id']);
        if ((int)Db::value('SELECT COUNT(*) FROM recovery_codes WHERE user_id = :u AND used_at IS NULL', ['u' => $u['id']]) === 0) {
            $_SESSION['new_codes'] = Auth::newRecoveryCodes((int)$u['id']);
        }
        Session::flash('ok', 'Authenticator-App eingerichtet.');
        throw new Redirect('/admin/profil');
    }

    private static function factorCount(int $uid): int
    {
        return (int)Db::value('SELECT (SELECT COUNT(*) FROM passkeys WHERE user_id = :a) + (SELECT COUNT(*) FROM users WHERE id = :b AND totp_secret IS NOT NULL)', ['a' => $uid, 'b' => $uid]);
    }

    public static function profileTotpRemove(Request $r): void
    {
        $u = Auth::requireStaff();
        if (self::factorCount((int)$u['id']) < 2) {
            throw new ValidationError('Richte zuerst einen Passkey ein – ohne zweiten Faktor ist keine Anmeldung möglich.');
        }
        Db::run('UPDATE users SET totp_secret = NULL, totp_last_step = NULL WHERE id = :id', ['id' => $u['id']]);
        Audit::log('totp_remove', 'user:' . $u['id']);
        Session::flash('ok', 'Authenticator-App entfernt.');
        throw new Redirect('/admin/profil');
    }

    public static function profilePasskeyDelete(Request $r): void
    {
        $u = Auth::requireStaff();
        if (self::factorCount((int)$u['id']) < 2) {
            throw new ValidationError('Das ist dein letzter Faktor. Richte zuerst einen anderen ein.');
        }
        Db::run('DELETE FROM passkeys WHERE id = :id AND user_id = :u', ['id' => (int)$r->params['id'], 'u' => $u['id']]);
        Audit::log('passkey_remove', 'user:' . $u['id']);
        Session::flash('ok', 'Passkey entfernt.');
        throw new Redirect('/admin/profil');
    }

    public static function profileCodes(Request $r): void
    {
        $u = Auth::requireStaff();
        $_SESSION['new_codes'] = Auth::newRecoveryCodes((int)$u['id']);
        Audit::log('recovery_codes_new', 'user:' . $u['id']);
        throw new Redirect('/admin/profil');
    }

    // ---- Benutzer ----

    public static function users(Request $r): void
    {
        Auth::requireAdmin();
        View::show('admin/users', ['title' => 'Benutzer', 'staff' => Users::staff(), 'customers' => Users::customers()], 'admin/layout');
    }

    public static function createUser(Request $r): void
    {
        Auth::requireAdmin();
        Users::createStaff($r->input('name'), $r->input('email'), $r->input('role'), (string)($_POST['password'] ?? ''), (string)($_POST['password2'] ?? ''));
        Session::flash('ok', 'Konto angelegt. Beim ersten Anmelden richtet die Person Passkey oder Authenticator-App ein.');
        throw new Redirect('/admin/benutzer');
    }

    public static function userAction(Request $r): void
    {
        $me = Auth::requireAdmin();
        $id = (int)$r->params['id'];
        match ($r->input('do')) {
            'role' => Users::setRole($id, $r->input('role'), (int)$me['id']),
            'lock' => Users::setActive($id, false, (int)$me['id']),
            'unlock' => Users::setActive($id, true, (int)$me['id']),
            'factors' => $id === (int)$me['id'] ? throw new ValidationError('Eigene Faktoren im Profil verwalten.') : Users::resetFactors($id),
            'password' => Users::setPassword($id, (string)($_POST['password'] ?? ''), (string)($_POST['password2'] ?? '')),
            default => throw new ValidationError('Unbekannte Aktion.'),
        };
        Session::flash('ok', 'Gespeichert.');
        throw new Redirect('/admin/benutzer');
    }

    // ---- Einstellungen ----

    private const SETTING_FIELDS = [
        'site_name', 'site_tagline', 'company', 'footer_text', 'contact_url', 'contact_label', 'privacy_url', 'imprint_url', 'article_disclaimer', 'comment_rules',
        'mail_from', 'mail_from_name', 'mail_transport', 'smtp_host', 'smtp_port', 'smtp_secure', 'smtp_user',
        'notify_email', 'review_months', 'ai_note',
    ];

    public static function settings(Request $r): void
    {
        Auth::requireAdmin();
        View::show('admin/settings', ['title' => 'Einstellungen'], 'admin/layout');
    }

    public static function saveSettings(Request $r): void
    {
        Auth::requireAdmin();
        foreach (self::SETTING_FIELDS as $f) {
            $v = $r->input($f);
            if ($f === 'site_name' && $v === '') {
                throw new ValidationError('Bitte einen Namen für die Seite angeben.');
            }
            if (in_array($f, ['contact_url', 'privacy_url', 'imprint_url'], true) && $v !== '' && !preg_match('#^(https?://|/)#', $v)) {
                throw new ValidationError('Adressen müssen mit https:// oder / beginnen.');
            }
            if (in_array($f, ['mail_from', 'notify_email'], true) && $v !== '' && !filter_var($v, FILTER_VALIDATE_EMAIL)) {
                throw new ValidationError('Ungültige Mailadresse: ' . $v);
            }
            Settings::set($f, $v);
        }
        if (($_POST['smtp_pass'] ?? '') !== '') {
            Settings::set('smtp_pass', (string)$_POST['smtp_pass']);
        }
        Settings::set('brand_hide_name', $r->input('brand_show_name') === '1' ? '0' : '1');
        Settings::set('comments_enabled', $r->input('comments_enabled') === '1' ? '1' : '0');
        Settings::set('comments_moderated', $r->input('comments_moderated') === '1' ? '1' : '0');
        Settings::set('update_auto', $r->input('update_auto') === '1' ? '1' : '0');
        if (!empty($_FILES['logo']['name'])) {
            $m = Media::storeUpload($_FILES['logo']);
            Settings::set('logo_media', $m['sha256'] . '.' . $m['ext']);
        }
        if ($r->input('logo_remove') === '1') {
            Settings::set('logo_media', '');
        }
        Audit::log('settings_save');
        Session::flash('ok', 'Einstellungen gespeichert.');
        throw new Redirect('/admin/einstellungen');
    }

    public static function testMail(Request $r): void
    {
        $u = Auth::requireAdmin();
        try {
            Mailer::send((string)$u['email'], 'Testmail – ' . Settings::get('site_name'), "Der Mailversand funktioniert.\n");
        } catch (\Throwable $e) {
            throw new ValidationError('Testmail fehlgeschlagen: ' . $e->getMessage());
        }
        Session::flash('ok', 'Testmail an ' . $u['email'] . ' gesendet.');
        throw new Redirect('/admin/einstellungen');
    }

    // ---- API ----

    public static function api(Request $r): void
    {
        Auth::requireAdmin();
        $new = $_SESSION['new_token'] ?? null;
        unset($_SESSION['new_token']);
        View::show('admin/api', ['title' => 'API-Schlüssel', 'rows' => ApiTokens::all(), 'newToken' => $new], 'admin/layout');
    }

    public static function createToken(Request $r): void
    {
        $u = Auth::requireAdmin();
        $t = ApiTokens::create($r->input('name'), (int)$u['id']);
        $_SESSION['new_token'] = $t['token'];
        throw new Redirect('/admin/api');
    }

    public static function tokenAction(Request $r): void
    {
        Auth::requireAdmin();
        $id = (int)$r->params['id'];
        $r->input('do') === 'delete' ? ApiTokens::delete($id) : ApiTokens::revoke($id);
        Session::flash('ok', 'Erledigt.');
        throw new Redirect('/admin/api');
    }

    // ---- Weiterleitungen ----

    public static function redirects(Request $r): void
    {
        Auth::requireAdmin();
        View::show('admin/redirects', ['title' => 'Weiterleitungen', 'rows' => Db::all('SELECT * FROM redirects ORDER BY source_path')], 'admin/layout');
    }

    public static function redirectAction(Request $r): void
    {
        Auth::requireAdmin();
        if ($r->input('do') === 'delete') {
            Db::run('DELETE FROM redirects WHERE id = :id', ['id' => (int)$r->input('id')]);
        } elseif ($r->input('do') === 'bulk') {
            $n = 0;
            Db::tx(static function () use ($r, &$n): void {
                foreach (preg_split('/\R/', $r->input('lines')) ?: [] as $i => $line) {
                    $line = trim($line);
                    if ($line === '' || str_starts_with($line, '#')) {
                        continue;
                    }
                    $parts = preg_split('/\s*[;\t]\s*|\s+/', $line, 2) ?: [];
                    if (count($parts) !== 2) {
                        throw new ValidationError('Zeile ' . ($i + 1) . ': bitte «alte Adresse ; neue Adresse».');
                    }
                    try {
                        Redirects::addManual($parts[0], $parts[1]);
                    } catch (ValidationError $e) {
                        throw new ValidationError('Zeile ' . ($i + 1) . ': ' . $e->getMessage());
                    }
                    $n++;
                }
            });
            Audit::log('redirect_bulk', '', $n . ' Weiterleitung(en)');
            Session::flash('ok', $n . ' Weiterleitung(en) gespeichert.');
            throw new Redirect('/admin/weiterleitungen');
        } else {
            Redirects::addManual($r->input('source'), $r->input('target'));
        }
        Audit::log('redirect_' . ($r->input('do') ?: 'add'), '', $r->input('source'));
        Session::flash('ok', 'Gespeichert.');
        throw new Redirect('/admin/weiterleitungen');
    }

    // ---- Aktualisierung ----

    public static function update(Request $r): void
    {
        Auth::requireAdmin();
        $info = $_SESSION['update_info'] ?? null;
        unset($_SESSION['update_info']);
        View::show('admin/update', [
            'title' => 'Aktualisierung', 'info' => $info, 'pending' => Migrator::pending(), 'git' => Updater::isGitCheckout(),
            'backups' => Backup::list(), 'last' => json_decode(Settings::get('update_last', '{}'), true) ?: [],
            'lastCheck' => json_decode(Settings::get('update_last_check', '{}'), true) ?: [],
            'signed' => \App\UpdateKey::PUBLIC_KEY !== '',
        ], 'admin/layout');
    }

    public static function updateAction(Request $r): void
    {
        Auth::requireAdmin();
        @set_time_limit(600);
        try {
            switch ($r->input('do')) {
                case 'check':
                    $_SESSION['update_info'] = Updater::check();
                    break;
                case 'install':
                    Session::flash('ok', Updater::run('release'));
                    break;
                case 'git':
                    Session::flash('ok', Updater::run('git'));
                    break;
                case 'migrate':
                    $done = Migrator::run();
                    Session::flash('ok', $done === [] ? 'Keine offenen Migrationen.' : 'Eingespielt: ' . implode(', ', $done));
                    break;
                case 'backup':
                    Backup::create('von-hand');
                    Backup::prune(10);
                    Session::flash('ok', 'Sicherung erstellt.');
                    break;
                default:
                    throw new ValidationError('Unbekannte Aktion.');
            }
        } catch (\RuntimeException $e) {
            if ($e instanceof ValidationError) {
                throw $e;
            }
            throw new ValidationError($e->getMessage());
        }
        throw new Redirect('/admin/aktualisierung');
    }

    public static function audit(Request $r): void
    {
        Auth::requireAdmin();
        View::show('admin/audit', ['title' => 'Protokoll', 'rows' => Db::all('SELECT * FROM audit_log ORDER BY id DESC LIMIT 300')], 'admin/layout');
    }
}
