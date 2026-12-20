<?php
declare(strict_types=1);

namespace App\Core;

final class Session
{
    public const COOKIE = 'kb_session';

    public static function start(bool $secure): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        session_name(self::COOKIE);
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => (Request::basePath() ?: '') . '/',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.gc_maxlifetime', '7200');
        $dir = storage_path('sessions');
        if (is_dir($dir) && is_writable($dir)) {
            session_save_path($dir);
        }
        session_start();
        if (empty($_SESSION['_csrf'])) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        }
    }

    public static function regenerate(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    public static function csrf(): string
    {
        return (string)($_SESSION['_csrf'] ?? '');
    }

    public static function checkCsrf(Request $r): void
    {
        $sent = $r->input('_csrf');
        if ($sent === '') {
            $sent = $r->header('X-CSRF-Token');
        }
        if ($sent === '' || !hash_equals(self::csrf(), $sent)) {
            throw new HttpException(419, 'Das Formular ist abgelaufen. Bitte lade die Seite neu und versuche es nochmals.');
        }
    }

    public static function flash(string $type, string $msg): void
    {
        $_SESSION['_flash'][] = [$type, $msg];
    }

    /** @return list<array{0:string,1:string}> */
    public static function takeFlash(): array
    {
        $f = $_SESSION['_flash'] ?? [];
        unset($_SESSION['_flash']);
        return $f;
    }

    /** Formularwerte nach einem Fehler wieder einsetzen. */
    public static function keepOld(array $data): void
    {
        unset($data['_csrf'], $data['password'], $data['password2'], $data['code']);
        $_SESSION['_old'] = $data;
    }

    public static function old(string $key, string $default = ''): string
    {
        $v = $_SESSION['_old_now'][$key] ?? $default;
        return is_string($v) ? $v : $default;
    }

    public static function rotateOld(): void
    {
        $_SESSION['_old_now'] = $_SESSION['_old'] ?? [];
        unset($_SESSION['_old']);
    }
}
