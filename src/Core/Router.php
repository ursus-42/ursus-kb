<?php
declare(strict_types=1);

namespace App\Core;

final class Router
{
    /** @var list<array{0:string,1:string,2:callable}> */
    private array $routes = [];

    public function get(string $pattern, callable $h): void
    {
        $this->routes[] = ['GET', $pattern, $h];
    }

    public function post(string $pattern, callable $h): void
    {
        $this->routes[] = ['POST', $pattern, $h];
    }

    public function add(string $method, string $pattern, callable $h): void
    {
        $this->routes[] = [$method, $pattern, $h];
    }

    public function dispatch(Request $r): void
    {
        $allowed = [];
        foreach ($this->routes as [$method, $pattern, $handler]) {
            $re = '#^' . preg_replace('#\{(\w+)\}#', '(?P<$1>[^/]+)', $pattern) . '$#u';
            if (!preg_match($re, $r->path, $m)) {
                continue;
            }
            $method2 = $r->method === 'HEAD' ? 'GET' : $r->method;
            if ($method !== $method2) {
                $allowed[] = $method;
                continue;
            }
            $r->params = array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY);
            $handler($r);
            return;
        }
        if ($allowed !== []) {
            throw new HttpException(405, 'Methode nicht erlaubt');
        }
        throw new HttpException(404, 'Seite nicht gefunden');
    }
}
