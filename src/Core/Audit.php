<?php
declare(strict_types=1);

namespace App\Core;

final class Audit
{
    /** Wer handelt, wenn kein Benutzer angemeldet ist (z. B. 'api:Claude'). */
    public static ?string $actor = null;

    public static function log(string $action, string $target = '', string $detail = ''): void
    {
        $u = Auth::user();
        Db::insert('audit_log', [
            'user_id' => $u['id'] ?? null,
            'actor' => self::$actor ?? ($u['name'] ?? 'System'),
            'action' => $action,
            'target' => mb_substr($target, 0, 120),
            'detail' => mb_substr($detail, 0, 1000),
            'created_at' => Db::now(),
        ]);
    }
}
