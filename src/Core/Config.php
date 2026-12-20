<?php
declare(strict_types=1);

namespace App\Core;

final class Config
{
    /** @var array<string,mixed>|null */
    private static ?array $data = null;

    public static function load(): bool
    {
        $path = kb_config_path();
        if (!is_file($path)) {
            self::$data = [];
            return false;
        }
        $cfg = require $path;
        self::$data = is_array($cfg) ? $cfg : [];
        return true;
    }

    public static function installed(): bool
    {
        if (self::$data === null) {
            self::load();
        }
        return isset(self::$data['db']['name']);
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        if (self::$data === null) {
            self::load();
        }
        $cur = self::$data;
        foreach (explode('.', $key) as $part) {
            if (!is_array($cur) || !array_key_exists($part, $cur)) {
                return $default;
            }
            $cur = $cur[$part];
        }
        return $cur;
    }

    /** @param array<string,mixed> $data */
    public static function set(array $data): void
    {
        self::$data = $data;
    }

    /** @param array<string,mixed> $data */
    public static function write(string $path, array $data): void
    {
        $php = "<?php\n// ursus-kb Konfiguration – nicht ins Repository, nicht öffentlich ablegen.\nreturn "
            . var_export($data, true) . ";\n";
        $tmp = $path . '.tmp';
        if (file_put_contents($tmp, $php, LOCK_EX) === false) {
            throw new \RuntimeException('Konfiguration kann nicht geschrieben werden: ' . $path);
        }
        @chmod($tmp, 0640);
        rename($tmp, $path);
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($path, true);
        }
    }
}
