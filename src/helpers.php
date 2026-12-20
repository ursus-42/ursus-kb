<?php
declare(strict_types=1);

use App\Core\Request;
use App\Core\Session;
use App\Core\Settings;

function e(mixed $v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Adresse innerhalb der App (berücksichtigt einen Unterordner). */
function url(string $path = '/', array $query = []): string
{
    $u = Request::basePath() . '/' . ltrim($path, '/');
    if ($query !== []) {
        $u .= '?' . http_build_query($query);
    }
    return $u === '' ? '/' : $u;
}

/** Vollständige Adresse (für Mails): base_url aus der Konfiguration, sonst aus der Anfrage. */
function absolute_url(string $path = '/'): string
{
    $base = (string)\App\Core\Config::get('base_url', '');
    if ($base === '') {
        $r = new Request();
        $base = $r->origin() . Request::basePath();
    }
    return rtrim($base, '/') . '/' . ltrim($path, '/');
}

function asset(string $file): string
{
    $v = \App\Version::VERSION;
    return url('assets/' . $file) . '?v=' . rawurlencode($v);
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(Session::csrf()) . '">';
}

function old(string $key, string $default = ''): string
{
    return Session::old($key, $default);
}

function setting(string $name, string $default = ''): string
{
    return Settings::get($name, $default);
}

function fmt_date(?string $dt, bool $time = false): string
{
    if ($dt === null || $dt === '') {
        return '–';
    }
    $ts = strtotime($dt);
    return $ts === false ? '–' : date($time ? 'd.m.Y H:i' : 'd.m.Y', $ts);
}

function fmt_number(int $n): string
{
    return number_format($n, 0, '.', '\'');
}

/** URL-taugliche Kurzform. */
function slugify(string $s, int $max = 120): string
{
    $s = mb_strtolower(trim($s));
    $s = strtr($s, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'à' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ç' => 'c', 'ô' => 'o', 'î' => 'i', 'â' => 'a']);
    if (function_exists('iconv')) {
        $t = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
        if ($t !== false) {
            $s = $t;
        }
    }
    $s = preg_replace('/[^a-z0-9]+/', '-', $s) ?? '';
    $s = trim($s, '-');
    if (strlen($s) > $max) {
        $s = rtrim(substr($s, 0, $max), '-');
    }
    return $s === '' ? 'eintrag' : $s;
}

function icon(string $name): string
{
    static $paths = [
        'search' => '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
        'folder' => '<path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>',
        'doc' => '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h6"/>',
        'tag' => '<path d="M3 12V4a1 1 0 0 1 1-1h8l9 9-9 9z"/><circle cx="7.5" cy="7.5" r="1.5"/>',
        'sun' => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>',
        'moon' => '<path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/>',
        'contrast' => '<circle cx="12" cy="12" r="9"/><path d="M12 3v18a9 9 0 0 0 0-18z" fill="currentColor"/>',
        'eye' => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
        'chat' => '<path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'home' => '<path d="m3 11 9-8 9 8"/><path d="M5 10v10h14V10"/>',
        'key' => '<circle cx="8" cy="15" r="4"/><path d="m11 12 9-9M17 6l3 3"/>',
        'check' => '<path d="m5 12 5 5 9-10"/>',
        'x' => '<path d="M6 6l12 12M18 6 6 18"/>',
        'warn' => '<path d="M12 3 2 20h20z"/><path d="M12 10v4M12 17h.01"/>',
        'info' => '<circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7h.01"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
        'gear' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>',
        'puzzle' => '<path d="M10 3h4v3a2 2 0 1 0 4 0V3h3v7h-3a2 2 0 1 0 0 4h3v7h-7v-3a2 2 0 1 0-4 0v3H3v-7h3a2 2 0 1 0 0-4H3V3z"/>',
        'refresh' => '<path d="M20 11A8 8 0 0 0 6 6L4 8M4 4v4h4M4 13a8 8 0 0 0 14 5l2-2M20 20v-4h-4"/>',
        'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>',
        'image' => '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-5-5L5 21"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'shield' => '<path d="M12 3 4 6v6c0 5 3.5 8 8 9 4.5-1 8-4 8-9V6z"/>',
    ];
    $p = $paths[$name] ?? $paths['doc'];
    return '<svg class="ic" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' . $p . '</svg>';
}

/** «1 Beitrag» / «3 Beiträge» */
function plural(int $n, string $one, string $many): string
{
    return fmt_number($n) . ' ' . ($n === 1 ? $one : $many);
}

/** Umschalter Hell/Dunkel/Automatisch (Wirkung in theme.js/app.js, Wahl bleibt im Browser). */
function theme_toggle(): string
{
    return '<button type="button" class="theme-toggle" data-theme-toggle data-mode="auto" title="Design wechseln">'
        . '<span class="tm tm-auto">' . icon('contrast') . '</span><span class="tm tm-sun">' . icon('sun') . '</span><span class="tm tm-moon">' . icon('moon') . '</span>'
        . '<span class="theme-label">Automatisch</span></button>';
}
