<?php
declare(strict_types=1);

namespace App\Core;

final class Request
{
    public string $method;
    public string $path;
    /** @var array<string,string> */
    public array $params = [];
    private static ?string $basePath = null;
    private ?array $json = null;

    public function __construct()
    {
        $this->method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $uri = (string)($_SERVER['REQUEST_URI'] ?? '/');
        $path = rawurldecode((string)parse_url($uri, PHP_URL_PATH));
        $base = self::basePath();
        if ($base !== '' && str_starts_with($path, $base)) {
            $path = substr($path, strlen($base));
        }
        $path = '/' . ltrim($path, '/');
        if ($path !== '/' && str_ends_with($path, '/')) {
            $path = rtrim($path, '/');
        }
        $this->path = $path;
    }

    /** Unterordner, in dem die App läuft ('' = Wurzel). Läuft sie über das Haupt-.htaccess aus public/, fällt /public weg. */
    public static function basePath(): string
    {
        if (self::$basePath !== null) {
            return self::$basePath;
        }
        $script = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
        $dir = rtrim(str_replace('\\', '/', dirname($script)), '/');
        $uri = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        if ($dir !== '' && !str_starts_with($uri, $dir) && str_ends_with($dir, '/public')) {
            $dir = substr($dir, 0, -7);
        }
        if (getenv('KB_BASE_PATH') !== false) {
            $dir = rtrim((string)getenv('KB_BASE_PATH'), '/');
        }
        return self::$basePath = $dir === '.' ? '' : $dir;
    }

    public function input(string $key, string $default = ''): string
    {
        $v = $_POST[$key] ?? $default;
        return is_string($v) ? trim($v) : $default;
    }

    /** @return list<string> */
    public function inputList(string $key): array
    {
        $v = $_POST[$key] ?? [];
        return is_array($v) ? array_values(array_filter(array_map('strval', $v), static fn($x) => $x !== '')) : [];
    }

    public function query(string $key, string $default = ''): string
    {
        $v = $_GET[$key] ?? $default;
        return is_string($v) ? trim($v) : $default;
    }

    /** @return array<string,mixed> */
    public function json(): array
    {
        if ($this->json === null) {
            $raw = (string)file_get_contents('php://input');
            $d = $raw === '' ? [] : json_decode($raw, true);
            $this->json = is_array($d) ? $d : [];
        }
        return $this->json;
    }

    public function header(string $name): string
    {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        if ($name === 'Authorization' && !isset($_SERVER[$key]) && isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
            return (string)$_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
        }
        if ($name === 'Content-Type') {
            return (string)($_SERVER['CONTENT_TYPE'] ?? '');
        }
        return (string)($_SERVER[$key] ?? '');
    }

    public function isSecure(): bool
    {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'
            || (int)($_SERVER['SERVER_PORT'] ?? 0) === 443;
    }

    public function host(): string
    {
        return (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
    }

    public function origin(): string
    {
        return ($this->isSecure() ? 'https' : 'http') . '://' . $this->host();
    }
}
