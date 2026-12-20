<?php
declare(strict_types=1);

/*
 * ursus-kb – öffentliche Wissensdatenbank
 * Copyright (C) 2026 Ursus Informatik GmbH
 * Lizenz: GNU GPL v3 oder später (siehe LICENSE)
 */

const KB_ROOT = __DIR__ . '/..';

if (PHP_VERSION_ID < 80100) {
    http_response_code(500);
    exit('ursus-kb braucht PHP 8.1 oder neuer.');
}

spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, 4)) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

require __DIR__ . '/helpers.php';
require KB_ROOT . '/lib/parsedown/Parsedown.php';

mb_internal_encoding('UTF-8');
date_default_timezone_set('Europe/Zurich');

/** Pfad der Konfiguration: Umgebungsvariable KB_CONFIG (Tests) oder config.php im Hauptordner. */
function kb_config_path(): string
{
    $env = getenv('KB_CONFIG');
    return $env !== false && $env !== '' ? $env : KB_ROOT . '/config.php';
}

/** Ablage (Bilder, Sicherungen, Zwischendateien); in der Konfiguration änderbar. */
function storage_path(string $sub = ''): string
{
    $base = \App\Core\Config::get('storage', KB_ROOT . '/storage');
    return rtrim($base, '/') . ($sub !== '' ? '/' . ltrim($sub, '/') : '');
}
