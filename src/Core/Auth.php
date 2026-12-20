<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Anmeldung. Redaktion (admin/editor): Passwort + zweiter Faktor (TOTP oder Passkey) oder direkt Passkey.
 * Kunden (customer): Code per Mail, optional «angemeldet bleiben» (Cookie).
 */
final class Auth
{
    public const REMEMBER_COOKIE = 'kb_remember';
    public const STAFF_IDLE = 7200;
    private const MAX_FAILS = 5;
    private const LOCK_MIN = 15;

    private static ?array $user = null;
    private static bool $loaded = false;

    public static function user(): ?array
    {
        if (!self::$loaded) {
            self::$loaded = true;
            self::$user = self::load();
        }
        return self::$user;
    }

    public static function reset(): void
    {
        self::$loaded = false;
        self::$user = null;
    }

    private static function load(): ?array
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return null;
        }
        $id = (int)($_SESSION['uid'] ?? 0);
        if ($id > 0) {
            $u = Db::one('SELECT * FROM users WHERE id = :id AND active = 1', ['id' => $id]);
            if ($u === null) {
                unset($_SESSION['uid']);
                return null;
            }
            if ($u['role'] !== 'customer') {
                if (time() - (int)($_SESSION['seen'] ?? 0) > self::STAFF_IDLE) {
                    unset($_SESSION['uid']);
                    return null;
                }
                $_SESSION['seen'] = time();
            }
            return $u;
        }
        $cookie = (string)($_COOKIE[self::REMEMBER_COOKIE] ?? '');
        if ($cookie !== '') {
            $row = Db::one(
                'SELECT u.* FROM remember_tokens t JOIN users u ON u.id = t.user_id
                 WHERE t.token_hash = :h AND t.expires_at > NOW() AND u.active = 1 AND u.role = \'customer\'',
                ['h' => hash('sha256', $cookie)]
            );
            if ($row !== null) {
                $_SESSION['uid'] = (int)$row['id'];
                return $row;
            }
        }
        return null;
    }

    public static function isStaff(): bool
    {
        $u = self::user();
        return $u !== null && in_array($u['role'], ['admin', 'editor'], true);
    }

    public static function isAdmin(): bool
    {
        $u = self::user();
        return $u !== null && $u['role'] === 'admin';
    }

    public static function requireStaff(): array
    {
        if (!self::isStaff()) {
            $_SESSION['after_login'] = (new Request())->path;
            throw new Redirect('/admin/login');
        }
        return (array)self::user();
    }

    public static function requireAdmin(): array
    {
        $u = self::requireStaff();
        if ($u['role'] !== 'admin') {
            throw new HttpException(403, 'Nur für Administratoren.');
        }
        return $u;
    }

    public static function loginAs(array $u, bool $remember = false): void
    {
        Session::regenerate();
        unset($_SESSION['pending_uid'], $_SESSION['pending_at'], $_SESSION['setup_uid']);
        $_SESSION['uid'] = (int)$u['id'];
        $_SESSION['seen'] = time();
        Db::run('UPDATE users SET last_login_at = NOW(), failed_logins = 0, locked_until = NULL WHERE id = :id', ['id' => $u['id']]);
        if ($remember && $u['role'] === 'customer') {
            $tok = Crypto::token();
            Db::insert('remember_tokens', ['user_id' => $u['id'], 'token_hash' => hash('sha256', $tok), 'expires_at' => date('Y-m-d H:i:s', time() + 90 * 86400)]);
            setcookie(self::REMEMBER_COOKIE, $tok, [
                'expires' => time() + 90 * 86400, 'path' => (Request::basePath() ?: '') . '/',
                'secure' => (new Request())->isSecure(), 'httponly' => true, 'samesite' => 'Lax',
            ]);
        }
        self::reset();
    }

    public static function logout(): void
    {
        $cookie = (string)($_COOKIE[self::REMEMBER_COOKIE] ?? '');
        if ($cookie !== '') {
            Db::run('DELETE FROM remember_tokens WHERE token_hash = :h', ['h' => hash('sha256', $cookie)]);
            setcookie(self::REMEMBER_COOKIE, '', ['expires' => time() - 3600, 'path' => (Request::basePath() ?: '') . '/']);
        }
        $_SESSION = ['_csrf' => bin2hex(random_bytes(32))];
        Session::regenerate();
        self::reset();
    }

    /** Schritt 1 der Redaktion: Passwort. Liefert den Benutzer (noch nicht angemeldet). */
    public static function checkPassword(string $email, string $password): array
    {
        $u = Db::one("SELECT * FROM users WHERE email = :e AND role IN ('admin','editor')", ['e' => mb_strtolower(trim($email))]);
        $fail = new ValidationError('Mailadresse oder Passwort ist falsch.');
        if ($u === null) {
            password_verify($password, '$2y$10$26ywbY3f0RT0lVFqpfdQ7O5u37FtDK69J031MwtvYmNvdTo6uU6na');
            throw $fail;
        }
        if ($u['locked_until'] !== null && strtotime((string)$u['locked_until']) > time()) {
            throw new ValidationError('Zu viele Fehlversuche. Das Konto ist bis ' . fmt_date((string)$u['locked_until'], true) . ' gesperrt.');
        }
        if (!(int)$u['active'] || $u['password_hash'] === null || !password_verify($password, (string)$u['password_hash'])) {
            self::failed((int)$u['id']);
            throw $fail;
        }
        if (password_needs_rehash((string)$u['password_hash'], PASSWORD_DEFAULT)) {
            Db::run('UPDATE users SET password_hash = :h WHERE id = :id', ['h' => password_hash($password, PASSWORD_DEFAULT), 'id' => $u['id']]);
        }
        return $u;
    }

    public static function failed(int $userId): void
    {
        Db::run(
            'UPDATE users SET failed_logins = failed_logins + 1,
             locked_until = IF(failed_logins + 1 >= :m, DATE_ADD(NOW(), INTERVAL :l MINUTE), locked_until) WHERE id = :id',
            ['m' => self::MAX_FAILS, 'l' => self::LOCK_MIN, 'id' => $userId]
        );
    }

    public static function hasSecondFactor(int $userId): bool
    {
        return (bool)Db::value(
            'SELECT (SELECT COUNT(*) FROM passkeys WHERE user_id = :a) + (SELECT COUNT(*) FROM users WHERE id = :b AND totp_secret IS NOT NULL)',
            ['a' => $userId, 'b' => $userId]
        );
    }

    /** Prüft TOTP oder einen Wiederherstellungscode. */
    public static function checkSecondFactor(array $u, string $code): void
    {
        $code = trim($code);
        if ($u['totp_secret'] !== null && preg_match('/^\d{3}\s?\d{3}$/', $code)) {
            $step = Totp::verify(Crypto::decrypt((string)$u['totp_secret']), $code, $u['totp_last_step'] !== null ? (int)$u['totp_last_step'] : null);
            if ($step !== null) {
                Db::run('UPDATE users SET totp_last_step = :s WHERE id = :id', ['s' => $step, 'id' => $u['id']]);
                return;
            }
        }
        $norm = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code) ?? '');
        if (strlen($norm) === 10) {
            $row = Db::one('SELECT id FROM recovery_codes WHERE user_id = :u AND code_hash = :h AND used_at IS NULL', ['u' => $u['id'], 'h' => hash('sha256', $norm)]);
            if ($row !== null) {
                Db::run('UPDATE recovery_codes SET used_at = NOW() WHERE id = :id', ['id' => $row['id']]);
                Audit::$actor = $u['name'];
                Audit::log('recovery_code_used', 'user:' . $u['id']);
                Audit::$actor = null;
                return;
            }
        }
        self::failed((int)$u['id']);
        throw new ValidationError('Der Code ist ungültig.');
    }

    /** @return list<string> neue Wiederherstellungscodes (im Klartext nur jetzt sichtbar) */
    public static function newRecoveryCodes(int $userId): array
    {
        Db::run('DELETE FROM recovery_codes WHERE user_id = :u', ['u' => $userId]);
        $codes = [];
        for ($i = 0; $i < 10; $i++) {
            $c = strtoupper(substr(Totp::base32(random_bytes(7)), 0, 10));
            Db::insert('recovery_codes', ['user_id' => $userId, 'code_hash' => hash('sha256', $c)]);
            $codes[] = substr($c, 0, 5) . '-' . substr($c, 5);
        }
        return $codes;
    }

    public static function validatePassword(string $pw, string $pw2): void
    {
        if (mb_strlen($pw) < 12) {
            throw new ValidationError('Das Passwort muss mindestens 12 Zeichen haben.');
        }
        if ($pw !== $pw2) {
            throw new ValidationError('Die Passwörter stimmen nicht überein.');
        }
    }
}
