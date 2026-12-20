<?php
declare(strict_types=1);

namespace App\Core;

/** Spielt migrations/NNN_*.sql der Reihe nach ein und merkt sie sich in schema_migrations. */
final class Migrator
{
    public static function ensureTable(): void
    {
        Db::run('CREATE TABLE IF NOT EXISTS schema_migrations (
            version VARCHAR(100) NOT NULL PRIMARY KEY,
            applied_at DATETIME NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    }

    /** @return list<string> */
    public static function files(): array
    {
        $f = glob(KB_ROOT . '/migrations/[0-9][0-9][0-9]_*.sql') ?: [];
        sort($f);
        return array_map('basename', $f);
    }

    /** @return list<string> */
    public static function pending(): array
    {
        self::ensureTable();
        $done = array_column(Db::all('SELECT version FROM schema_migrations'), 'version');
        return array_values(array_diff(self::files(), $done));
    }

    /** @return list<string> eingespielte Dateien */
    public static function run(): array
    {
        $applied = [];
        foreach (self::pending() as $file) {
            $sql = (string)file_get_contents(KB_ROOT . '/migrations/' . $file);
            foreach (self::split($sql) as $stmt) {
                Db::pdo()->exec($stmt);
            }
            Db::run('INSERT INTO schema_migrations (version, applied_at) VALUES (:v, :t)', ['v' => $file, 't' => Db::now()]);
            $applied[] = $file;
        }
        return $applied;
    }

    /** @return list<string> */
    public static function split(string $sql): array
    {
        $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? '';
        $out = [];
        foreach (explode(';', $sql) as $s) {
            $s = trim($s);
            if ($s !== '') {
                $out[] = $s;
            }
        }
        return $out;
    }
}
