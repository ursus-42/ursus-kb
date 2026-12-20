<?php
declare(strict_types=1);

namespace App\Domain;

use App\Core\Audit;
use App\Core\Crypto;
use App\Core\Db;
use App\Core\ValidationError;

/** Schlüssel für die Schreib-API (z. B. für Claude). Gespeichert wird nur der SHA-256-Hash. */
final class ApiTokens
{
    /** @return array{id:int, token:string} */
    public static function create(string $name, ?int $userId): array
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 120) {
            throw new ValidationError('Bitte einen Namen für den Schlüssel angeben (z. B. «Claude»).');
        }
        $token = 'kb_' . Crypto::token(32);
        $id = Db::insert('api_tokens', [
            'name' => $name, 'token_hash' => hash('sha256', $token), 'prefix' => substr($token, 0, 10),
            'created_by' => $userId, 'created_at' => Db::now(),
        ]);
        Audit::log('api_token_create', 'api_token:' . $id, $name);
        return ['id' => $id, 'token' => $token];
    }

    public static function verify(string $token): ?array
    {
        if (!str_starts_with($token, 'kb_')) {
            return null;
        }
        $row = Db::one('SELECT * FROM api_tokens WHERE token_hash = :h AND revoked_at IS NULL', ['h' => hash('sha256', $token)]);
        if ($row !== null) {
            Db::run('UPDATE api_tokens SET last_used_at = NOW() WHERE id = :id', ['id' => $row['id']]);
        }
        return $row;
    }

    public static function revoke(int $id): void
    {
        Db::run('UPDATE api_tokens SET revoked_at = NOW() WHERE id = :id AND revoked_at IS NULL', ['id' => $id]);
        Audit::log('api_token_revoke', 'api_token:' . $id);
    }

    public static function delete(int $id): void
    {
        $n = Db::run('DELETE FROM api_tokens WHERE id = :id AND revoked_at IS NOT NULL', ['id' => $id])->rowCount();
        if ($n === 0) {
            throw new ValidationError('Nur widerrufene Schlüssel lassen sich löschen.');
        }
        Audit::log('api_token_delete', 'api_token:' . $id);
    }

    /** @return list<array<string,mixed>> */
    public static function all(): array
    {
        return Db::all('SELECT * FROM api_tokens ORDER BY revoked_at IS NOT NULL, created_at DESC');
    }
}
