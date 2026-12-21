<?php
declare(strict_types=1);

namespace App\Domain;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Db;
use App\Core\ValidationError;

final class Users
{
    public static function find(int $id): ?array
    {
        return Db::one('SELECT * FROM users WHERE id = :id', ['id' => $id]);
    }

    public static function byEmail(string $email): ?array
    {
        return Db::one('SELECT * FROM users WHERE email = :e', ['e' => mb_strtolower(trim($email))]);
    }

    /** Redaktionskonto anlegen (Admin oder Redaktion). */
    public static function createStaff(string $name, string $email, string $role, string $password, string $password2): int
    {
        $name = trim($name);
        $email = mb_strtolower(trim($email));
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new ValidationError('Bitte Name und gültige Mailadresse angeben.');
        }
        if (!in_array($role, ['admin', 'editor'], true)) {
            throw new ValidationError('Ungültige Rolle.');
        }
        Auth::validatePassword($password, $password2);
        $existing = self::byEmail($email);
        if ($existing !== null) {
            throw new ValidationError('Diese Mailadresse wird schon verwendet.');
        }
        $id = Db::insert('users', [
            'role' => $role, 'name' => $name, 'email' => $email, 'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'created_at' => Db::now(),
        ]);
        Audit::log('user_create', 'user:' . $id, $email . ' (' . $role . ')');
        return $id;
    }

    /** Kundenkonto nach bestätigtem Code anlegen bzw. liefern. */
    public static function customer(string $name, string $email): array
    {
        $email = mb_strtolower(trim($email));
        $u = self::byEmail($email);
        if ($u !== null) {
            if (!(int)$u['active']) {
                throw new ValidationError('Dieses Konto ist gesperrt.');
            }
            return $u;
        }
        $id = Db::insert('users', ['role' => 'customer', 'name' => trim($name) ?: $email, 'email' => $email, 'created_at' => Db::now()]);
        return (array)self::find($id);
    }

    public static function setRole(int $id, string $role, int $actingId): void
    {
        if (!in_array($role, ['admin', 'editor'], true)) {
            throw new ValidationError('Ungültige Rolle.');
        }
        if ($id === $actingId && $role !== 'admin') {
            throw new ValidationError('Du kannst dir die Admin-Rolle nicht selbst entziehen.');
        }
        Db::run("UPDATE users SET role = :r WHERE id = :id AND role IN ('admin','editor')", ['r' => $role, 'id' => $id]);
        Audit::log('user_role', 'user:' . $id, $role);
    }

    public static function setActive(int $id, bool $active, int $actingId): void
    {
        if ($id === $actingId) {
            throw new ValidationError('Du kannst dein eigenes Konto nicht sperren.');
        }
        Db::run('UPDATE users SET active = :a WHERE id = :id', ['a' => $active ? 1 : 0, 'id' => $id]);
        if (!$active) {
            Auth::revokeRemembered($id, null, 'Konto gesperrt');
        }
        if (!$active) {
            Db::run('DELETE FROM remember_tokens WHERE user_id = :id', ['id' => $id]);
        }
        Audit::log($active ? 'user_unlock' : 'user_lock', 'user:' . $id);
    }

    /** Zweiten Faktor zurücksetzen (Gerät verloren): Passkeys, TOTP und Wiederherstellungscodes weg. */
    public static function resetFactors(int $id): void
    {
        Db::run('DELETE FROM passkeys WHERE user_id = :id', ['id' => $id]);
        Db::run('DELETE FROM recovery_codes WHERE user_id = :id', ['id' => $id]);
        Db::run('UPDATE users SET totp_secret = NULL, totp_last_step = NULL WHERE id = :id', ['id' => $id]);
        Audit::log('user_reset_factors', 'user:' . $id);
    }

    public static function setPassword(int $id, string $pw, string $pw2): void
    {
        Auth::validatePassword($pw, $pw2);
        Db::run('UPDATE users SET password_hash = :h WHERE id = :id', ['h' => password_hash($pw, PASSWORD_DEFAULT), 'id' => $id]);
        Audit::log('user_password', 'user:' . $id);
        Auth::revokeRemembered($id, null, 'Passwort geändert');
    }

    /** @return list<array<string,mixed>> */
    public static function staff(): array
    {
        return Db::all("SELECT u.*, (SELECT COUNT(*) FROM passkeys p WHERE p.user_id = u.id) AS passkeys FROM users u WHERE role IN ('admin','editor') ORDER BY name");
    }

    /** @return list<array<string,mixed>> */
    public static function customers(): array
    {
        return Db::all("SELECT u.*, (SELECT COUNT(*) FROM comments c WHERE c.user_id = u.id) AS comments FROM users u WHERE role = 'customer' ORDER BY created_at DESC LIMIT 500");
    }
}
