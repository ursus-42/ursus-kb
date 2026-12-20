<?php
declare(strict_types=1);

namespace App\Domain;

use App\Core\Db;
use App\Core\ValidationError;

/** Weiterleitungen alter Adressen (umbenannte Beiträge, später Adressen aus phpMyFAQ). */
final class Redirects
{
    public static function add(string $source, string $target): void
    {
        $source = '/' . ltrim($source, '/');
        $target = '/' . ltrim($target, '/');
        if ($source === $target) {
            return;
        }
        Db::run('DELETE FROM redirects WHERE source_path = :t', ['t' => $target]);
        Db::run(
            'INSERT INTO redirects (source_path, target_path) VALUES (:s, :t) ON DUPLICATE KEY UPDATE target_path = VALUES(target_path)',
            ['s' => $source, 't' => $target]
        );
        Db::run('UPDATE redirects SET target_path = :t WHERE target_path = :s', ['t' => $target, 's' => $source]);
    }

    public static function lookup(string $path): ?string
    {
        $r = Db::one('SELECT id, target_path FROM redirects WHERE source_path = :p', ['p' => $path]);
        if ($r === null) {
            return null;
        }
        Db::run('UPDATE redirects SET hits = hits + 1 WHERE id = :id', ['id' => $r['id']]);
        return (string)$r['target_path'];
    }

    public static function addManual(string $source, string $target): void
    {
        $p = parse_url($source, PHP_URL_PATH);
        if (!is_string($p) || $p === '' || !str_starts_with($target, '/')) {
            throw new ValidationError('Bitte eine alte Adresse und ein Ziel, das mit / beginnt, angeben.');
        }
        self::add($p, $target);
    }
}
