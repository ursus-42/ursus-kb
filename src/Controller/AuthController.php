<?php
declare(strict_types=1);

namespace App\Controller;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Crypto;
use App\Core\Db;
use App\Core\HttpException;
use App\Core\Redirect;
use App\Core\Request;
use App\Core\Router;
use App\Core\Session;
use App\Core\Settings;
use App\Core\Totp;
use App\Core\ValidationError;
use App\Core\View;
use App\Core\WebAuthn;
use App\Domain\Users;

/**
 * Anmeldung der Redaktion. Passkey allein genügt (mit PIN/Biometrie bestätigt). Mit Passwort ist immer ein zweiter
 * Faktor nötig (TOTP oder Passkey, notfalls Wiederherstellungscode). Ohne zweiten Faktor wird er beim ersten Login eingerichtet.
 */
final class AuthController
{
    private const PENDING_TTL = 600;

    public static function routes(Router $r): void
    {
        $r->get('/admin/login', [self::class, 'form']);
        $r->post('/admin/login', [self::class, 'password']);
        $r->get('/admin/login/faktor', [self::class, 'factorForm']);
        $r->post('/admin/login/faktor', [self::class, 'factor']);
        $r->get('/admin/login/einrichten', [self::class, 'setupForm']);
        $r->post('/admin/login/einrichten/totp', [self::class, 'setupTotp']);
        $r->get('/admin/login/codes', [self::class, 'codes']);
        $r->post('/admin/login/fertig', [self::class, 'finish']);
        $r->post('/admin/passkey/login-optionen', [self::class, 'passkeyLoginOptions']);
        $r->post('/admin/passkey/login', [self::class, 'passkeyLogin']);
        $r->post('/admin/passkey/registrieren-optionen', [self::class, 'passkeyRegisterOptions']);
        $r->post('/admin/passkey/registrieren', [self::class, 'passkeyRegister']);
        $r->post('/admin/abmelden', [self::class, 'logout']);
    }

    public static function form(Request $r): void
    {
        if (Auth::isStaff()) {
            throw new Redirect('/admin');
        }
        View::show('admin/login', ['title' => 'Anmelden', 'robots' => 'noindex'], 'admin/layout_plain');
    }

    public static function password(Request $r): void
    {
        $u = Auth::checkPassword($r->input('email'), (string)($_POST['password'] ?? ''));
        Session::regenerate();
        $_SESSION['pending_remember'] = $r->input('remember') === '1';
        if (Auth::hasSecondFactor((int)$u['id'])) {
            $_SESSION['pending_uid'] = (int)$u['id'];
            $_SESSION['pending_at'] = time();
            throw new Redirect('/admin/login/faktor');
        }
        $_SESSION['setup_uid'] = (int)$u['id'];
        $_SESSION['pending_at'] = time();
        throw new Redirect('/admin/login/einrichten');
    }

    private static function pending(string $key): array
    {
        $id = (int)($_SESSION[$key] ?? 0);
        if ($id === 0 || time() - (int)($_SESSION['pending_at'] ?? 0) > self::PENDING_TTL) {
            unset($_SESSION['pending_uid'], $_SESSION['setup_uid']);
            Session::flash('error', 'Die Anmeldung ist abgelaufen. Bitte nochmals anmelden.');
            throw new Redirect('/admin/login');
        }
        $u = Users::find($id);
        if ($u === null || !(int)$u['active']) {
            throw new Redirect('/admin/login');
        }
        return $u;
    }

    public static function factorForm(Request $r): void
    {
        $u = self::pending('pending_uid');
        View::show('admin/login_factor', [
            'title' => 'Zweiter Faktor', 'robots' => 'noindex',
            'hasTotp' => $u['totp_secret'] !== null,
            'hasPasskey' => (int)Db::value('SELECT COUNT(*) FROM passkeys WHERE user_id = :u', ['u' => $u['id']]) > 0,
        ], 'admin/layout_plain');
    }

    public static function factor(Request $r): void
    {
        $u = self::pending('pending_uid');
        Auth::checkSecondFactor($u, $r->input('code'));
        self::complete($u, 'Passwort + Code');
    }

    private static function complete(array $u, string $how): never
    {
        $remember = !empty($_SESSION['pending_remember']);
        unset($_SESSION['pending_remember']);
        Auth::loginAs($u, $remember);
        Audit::log('login', 'user:' . $u['id'], $how);
        $to = (string)($_SESSION['after_login'] ?? '/admin');
        unset($_SESSION['after_login']);
        throw new Redirect(str_starts_with($to, '/admin') ? $to : '/admin');
    }

    public static function setupForm(Request $r): void
    {
        $u = self::pending('setup_uid');
        if (empty($_SESSION['setup_totp'])) {
            $_SESSION['setup_totp'] = Totp::newSecret();
        }
        $secret = (string)$_SESSION['setup_totp'];
        View::show('admin/login_setup', [
            'title' => 'Anmeldung absichern', 'robots' => 'noindex', 'secret' => $secret,
            'uri' => Totp::uri($secret, (string)$u['email'], Settings::get('site_name')),
        ], 'admin/layout_plain');
    }

    public static function setupTotp(Request $r): void
    {
        $u = self::pending('setup_uid');
        $secret = (string)($_SESSION['setup_totp'] ?? '');
        $step = $secret !== '' ? Totp::verify($secret, $r->input('code')) : null;
        if ($step === null) {
            throw new ValidationError('Der Code stimmt nicht. Bitte prüfe die Uhrzeit des Handys und versuche es nochmals.');
        }
        Db::run('UPDATE users SET totp_secret = :s, totp_last_step = :t WHERE id = :id', ['s' => Crypto::encrypt($secret), 't' => $step, 'id' => $u['id']]);
        unset($_SESSION['setup_totp']);
        Audit::$actor = $u['name'];
        Audit::log('totp_setup', 'user:' . $u['id']);
        Audit::$actor = null;
        $_SESSION['setup_codes'] = Auth::newRecoveryCodes((int)$u['id']);
        throw new Redirect('/admin/login/codes');
    }

    public static function codes(Request $r): void
    {
        self::pending('setup_uid');
        $codes = $_SESSION['setup_codes'] ?? null;
        if (!is_array($codes)) {
            throw new Redirect('/admin/login/einrichten');
        }
        View::show('admin/login_codes', ['title' => 'Wiederherstellungscodes', 'codes' => $codes, 'robots' => 'noindex'], 'admin/layout_plain');
    }

    public static function finish(Request $r): void
    {
        $u = self::pending('setup_uid');
        if (!Auth::hasSecondFactor((int)$u['id'])) {
            throw new Redirect('/admin/login/einrichten');
        }
        unset($_SESSION['setup_codes']);
        self::complete($u, 'Ersteinrichtung');
    }

    // ---- Passkeys (JSON) ----

    private static function jsonCsrf(Request $r): void
    {
        $t = $r->header('X-CSRF-Token');
        if ($t === '' || !hash_equals(Session::csrf(), $t)) {
            throw new HttpException(419, 'Sitzung abgelaufen – bitte Seite neu laden.');
        }
    }

    public static function passkeyLoginOptions(Request $r): void
    {
        View::json(WebAuthn::loginOptions($r));
    }

    public static function passkeyLogin(Request $r): void
    {
        try {
            $res = WebAuthn::verifyLogin($r, $r->json(), static fn(string $id) => Db::one('SELECT * FROM passkeys WHERE credential_id = :c', ['c' => $id]));
        } catch (ValidationError $e) {
            View::json(['error' => $e->getMessage()], 422);
            return;
        }
        $pk = $res['passkey'];
        $u = Users::find((int)$pk['user_id']);
        if ($u === null || !(int)$u['active'] || !in_array($u['role'], ['admin', 'editor'], true)) {
            View::json(['error' => 'Dieses Konto ist gesperrt.'], 403);
            return;
        }
        if (!empty($_SESSION['pending_uid']) && (int)$_SESSION['pending_uid'] !== (int)$u['id']) {
            View::json(['error' => 'Dieser Passkey gehört zu einem anderen Konto.'], 422);
            return;
        }
        Db::run('UPDATE passkeys SET sign_count = :s, last_used_at = NOW() WHERE id = :id', ['s' => $res['sign_count'], 'id' => $pk['id']]);
        $remember = !empty($r->json()['remember']) || !empty($_SESSION['pending_remember']);
        unset($_SESSION['pending_remember']);
        Auth::loginAs($u, $remember);
        Audit::log('login', 'user:' . $u['id'], 'Passkey ' . $pk['label']);
        $to = (string)($_SESSION['after_login'] ?? '/admin');
        unset($_SESSION['after_login']);
        View::json(['ok' => true, 'redirect' => url(str_starts_with($to, '/admin') ? $to : '/admin')]);
    }

    /** Passkey hinzufügen: während der Ersteinrichtung oder angemeldet im Profil. */
    private static function registeringUser(): array
    {
        if (Auth::isStaff()) {
            return (array)Auth::user();
        }
        $id = (int)($_SESSION['setup_uid'] ?? 0);
        if ($id === 0 || time() - (int)($_SESSION['pending_at'] ?? 0) > self::PENDING_TTL) {
            throw new HttpException(403, 'Bitte zuerst anmelden.');
        }
        return (array)Users::find($id);
    }

    public static function passkeyRegisterOptions(Request $r): void
    {
        self::jsonCsrf($r);
        $u = self::registeringUser();
        $ex = array_column(Db::all('SELECT credential_id FROM passkeys WHERE user_id = :u', ['u' => $u['id']]), 'credential_id');
        View::json(WebAuthn::registrationOptions($r, $u, $ex));
    }

    public static function passkeyRegister(Request $r): void
    {
        self::jsonCsrf($r);
        $u = self::registeringUser();
        try {
            $res = WebAuthn::verifyRegistration($r, $r->json());
        } catch (ValidationError $e) {
            View::json(['error' => $e->getMessage()], 422);
            return;
        }
        if (Db::value('SELECT id FROM passkeys WHERE credential_id = :c', ['c' => $res['credential_id']]) !== null) {
            View::json(['error' => 'Dieser Passkey ist schon registriert.'], 422);
            return;
        }
        $label = trim((string)($r->json()['label'] ?? '')) ?: 'Passkey ' . date('d.m.Y');
        Db::insert('passkeys', [
            'user_id' => $u['id'], 'credential_id' => $res['credential_id'], 'public_key' => $res['public_key'],
            'sign_count' => $res['sign_count'], 'label' => mb_substr($label, 0, 120), 'created_at' => Db::now(),
        ]);
        Audit::$actor = Auth::isStaff() ? null : (string)$u['name'];
        Audit::log('passkey_add', 'user:' . $u['id'], $label);
        Audit::$actor = null;
        if (!Auth::isStaff()) {
            $_SESSION['setup_codes'] = Auth::newRecoveryCodes((int)$u['id']);
            View::json(['ok' => true, 'redirect' => url('/admin/login/codes')]);
            return;
        }
        View::json(['ok' => true, 'redirect' => url('/admin/profil')]);
    }

    public static function logout(Request $r): void
    {
        Auth::logout();
        throw new Redirect('/admin/login');
    }
}
