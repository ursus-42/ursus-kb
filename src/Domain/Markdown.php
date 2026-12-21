<?php
declare(strict_types=1);

namespace App\Domain;

use App\Core\Db;

/**
 * Inhalte werden als Markdown gespeichert und nur hier in HTML umgewandelt (Parsedown im sicheren Modus: eigenes HTML
 * wird escapt, gefährliche Links entschärft). Ergänzungen:
 *  - Bausteine: {{include:schluessel}} (max. 3 Ebenen, keine Zirkel)
 *  - Hinweiskästen: > [!HINWEIS] / [!TIPP] / [!WICHTIG] / [!WARNUNG] / [!ACHTUNG] (auch englisch NOTE/TIP/IMPORTANT/WARNING/CAUTION)
 *  - Bilder: ![Text](/media/…){.rahmen .mitte width=480} – Rahmen, Ausrichtung (links/mitte/rechts), Breite in Pixeln
 *  - Schriftfarbe: [Text]{.rot} – nur Farben aus FARBEN (Ausgabe als Klasse, CSP erlaubt keine style-Attribute)
 *  - Überschriften bekommen Anker, externe Links öffnen in neuem Tab, Bilder laden verzögert, Tabellen scrollen.
 */
final class Markdown
{
    public const MAX_DEPTH = 3;
    public const INCLUDE_RE = '/\{\{\s*include\s*:\s*([a-z0-9][a-z0-9_-]{0,79})\s*\}\}/i';

    private const CALLOUTS = [
        'HINWEIS' => ['info', 'Hinweis'], 'NOTE' => ['info', 'Hinweis'],
        'TIPP' => ['tip', 'Tipp'], 'TIP' => ['tip', 'Tipp'],
        'WICHTIG' => ['important', 'Wichtig'], 'IMPORTANT' => ['important', 'Wichtig'],
        'WARNUNG' => ['warning', 'Warnung'], 'WARNING' => ['warning', 'Warnung'],
        'ACHTUNG' => ['danger', 'Achtung'], 'CAUTION' => ['danger', 'Achtung'],
    ];

    public const FARBEN = ['blau', 'rot', 'orange', 'gruen', 'grau'];

    /** Codeblock-Sprachen (Änderungswunsch 15) – gleich wie tools/editor/languages.js */
    public const CODE_LANGS = [
        'powershell' => 'PowerShell', 'cmd' => 'Eingabeaufforderung', 'bash' => 'Bash', 'sql' => 'SQL', 'json' => 'JSON',
        'xml' => 'HTML/XML', 'php' => 'PHP', 'javascript' => 'JavaScript', 'python' => 'Python', 'ini' => 'INI', 'yaml' => 'YAML',
        'plaintext' => 'Text',
    ];
    private const CODE_ALIASES = [
        'ps' => 'powershell', 'ps1' => 'powershell', 'pwsh' => 'powershell', 'bat' => 'cmd', 'batch' => 'cmd', 'dos' => 'cmd',
        'sh' => 'bash', 'shell' => 'bash', 'zsh' => 'bash', 'console' => 'bash', 'html' => 'xml', 'js' => 'javascript', 'yml' => 'yaml',
        'text' => 'plaintext', 'txt' => 'plaintext',
    ];

    /** @var list<string> Meldungen der letzten Umwandlung (fehlende Bausteine, Zirkel) */
    public static array $warnings = [];

    /** @var array<string,?string> */
    private static array $snippetCache = [];

    public static function flushCache(): void
    {
        self::$snippetCache = [];
    }

    public static function toHtml(string $markdown, bool $showWarnings = false): string
    {
        self::$warnings = [];
        $md = self::expand($markdown, [], 0);
        $p = new \Parsedown();
        $p->setSafeMode(true);
        $p->setBreaksEnabled(true);
        $html = $p->text($md);
        $html = self::outsideCode($html, static fn(string $h): string => self::colors(self::images($h)));
        $html = self::callouts($html);
        $html = self::headings($html);
        $html = self::links($html);
        $html = str_replace('<img ', '<img loading="lazy" ', $html);
        $html = str_replace(['<table>', '</table>'], ['<div class="table-wrap"><table>', '</table></div>'], $html);
        $html = self::warningMarkers($html, $showWarnings);
        $html = self::terminals($html);
        return $html;
    }

    /** Codeblock als Kommandozeile: Kopfzeile mit Sprache, Zeilennummern (nur Darstellung, nicht im Text) – Wunsch 15 */
    private static function terminals(string $html): string
    {
        return preg_replace_callback('#<pre><code(?: class="language-([\w+-]{1,30})")?>(.*?)</code></pre>#s', static function (array $m): string {
            $raw = strtolower($m[1] ?? '');
            $lang = isset(self::CODE_LANGS[$raw]) ? $raw : (self::CODE_ALIASES[$raw] ?? null);
            $label = $lang !== null ? self::CODE_LANGS[$lang] : ($raw !== '' ? $raw : 'Code');
            $code = rtrim($m[2], "\n");
            $lines = substr_count($code, "\n") + 1;
            $nums = implode('&#10;', range(1, $lines));
            $cls = $lang !== null ? ' class="language-' . $lang . '"' : '';
            return '<div class="term"><div class="term-head" data-label="' . e($label) . '"><span class="term-dots" aria-hidden="true"><i></i><i></i><i></i></span></div>'
                . '<pre><span class="term-ln" aria-hidden="true" data-n="' . $nums . '"></span><code' . $cls . '>' . $code . '</code></pre></div>';
        }, $html) ?? $html;
    }

    /** Reiner Text für die Suche (inkl. Bausteine). */
    public static function toText(string $markdown): string
    {
        $html = self::toHtml($markdown);
        $text = html_entity_decode(strip_tags(str_replace(['</p>', '</li>', '</h2>', '</h3>', '<br />', '</td>'], ["\n", "\n", "\n", "\n", "\n", ' '], $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim(preg_replace('/[ \t]+/', ' ', preg_replace('/\n{2,}/', "\n", $text) ?? '') ?? '');
    }

    /** @param list<string> $stack */
    private static function expand(string $md, array $stack, int $depth): string
    {
        return preg_replace_callback(self::INCLUDE_RE, static function (array $m) use ($stack, $depth): string {
            $key = strtolower($m[1]);
            if (in_array($key, $stack, true)) {
                self::$warnings[] = 'Baustein «' . $key . '» bindet sich selbst ein (Zirkel).';
                return "\n\n%%KBWARN:" . count(self::$warnings) . "%%\n\n";
            }
            if ($depth >= self::MAX_DEPTH) {
                self::$warnings[] = 'Baustein «' . $key . '» liegt tiefer als ' . self::MAX_DEPTH . ' Ebenen.';
                return "\n\n%%KBWARN:" . count(self::$warnings) . "%%\n\n";
            }
            $body = self::snippet($key);
            if ($body === null) {
                self::$warnings[] = 'Baustein «' . $key . '» gibt es nicht.';
                return "\n\n%%KBWARN:" . count(self::$warnings) . "%%\n\n";
            }
            return "\n\n" . self::expand($body, [...$stack, $key], $depth + 1) . "\n\n";
        }, $md) ?? $md;
    }

    private static function snippet(string $key): ?string
    {
        if (!array_key_exists($key, self::$snippetCache)) {
            $v = Db::value('SELECT body FROM snippets WHERE skey = :k', ['k' => $key]);
            self::$snippetCache[$key] = $v === null ? null : (string)$v;
        }
        return self::$snippetCache[$key];
    }

    private static function warningMarkers(string $html, bool $show): string
    {
        return preg_replace_callback('#<p>%%KBWARN:(\d+)%%</p>|%%KBWARN:(\d+)%%#', static function (array $m) use ($show): string {
            if (!$show) {
                return '';
            }
            $i = (int)($m[1] !== '' ? $m[1] : $m[2]) - 1;
            return '<div class="callout callout-danger" role="alert"><p class="callout-title">Baustein</p><p>' . e(self::$warnings[$i] ?? '') . '</p></div>';
        }, $html) ?? $html;
    }

    /** Wendet $fn nur auf Teile ausserhalb von <pre>/<code> an (dort bleibt die Schreibweise als Text stehen). */
    private static function outsideCode(string $html, callable $fn): string
    {
        $parts = preg_split('#(<pre>.*?</pre>|<code>.*?</code>)#s', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$html];
        foreach ($parts as $i => $part) {
            if ($i % 2 === 0) {
                $parts[$i] = $fn($part);
            }
        }
        return implode('', $parts);
    }

    /** {.rahmen .mitte width=480} direkt nach einem Bild → Klassen und width-Attribut */
    private static function images(string $html): string
    {
        return preg_replace_callback('#<img\b([^>]*?)\s*/?>\{([^{}<>\n]{1,80})\}#', static function (array $m): string {
            $cls = [];
            $width = null;
            foreach (preg_split('/\s+/', trim($m[2])) ?: [] as $t) {
                if ($t === '.rahmen') {
                    $cls[] = 'img-rahmen';
                } elseif ($t === '.drawio') {
                    $cls[] = 'img-drawio';
                } elseif (in_array($t, ['.links', '.mitte', '.rechts'], true)) {
                    $cls[] = 'img-' . substr($t, 1);
                } elseif (preg_match('/^width=(\d{1,4})$/', $t, $w) && (int)$w[1] >= 16) {
                    $width = min(2000, (int)$w[1]);
                } else {
                    return $m[0]; // unbekannt → unverändert lassen
                }
            }
            return '<img' . $m[1] . ($cls !== [] ? ' class="' . implode(' ', array_unique($cls)) . '"' : '') . ($width !== null ? ' width="' . $width . '"' : '') . ' />';
        }, $html) ?? $html;
    }

    /** [Text]{.rot} → <span class="farbe-rot">Text</span> (nur bekannte Farben) */
    private static function colors(string $html): string
    {
        $re = '#\[([^\[\]]*?)\]\{\.(' . implode('|', self::FARBEN) . ')\}#';
        for ($i = 0; $i < 3 && preg_match($re, $html); $i++) {
            $html = preg_replace($re, '<span class="farbe-$2">$1</span>', $html) ?? $html;
        }
        return $html;
    }

    private static function callouts(string $html): string
    {
        // Parsedown verbindet Zitate, die nur durch eine Leerzeile getrennt sind – jeden weiteren [!ART]-Absatz als eigenen Kasten abtrennen
        $html = preg_replace_callback('#<blockquote>(.*?)</blockquote>#s', static fn(array $m): string => '<blockquote>'
            . (preg_replace_callback('#</p>\s*<p>\[!([A-Za-z]+)\]#', static fn(array $x): string => isset(self::CALLOUTS[strtoupper($x[1])])
                ? '</p></blockquote><blockquote><p>[!' . $x[1] . ']' : $x[0], $m[1]) ?? $m[1]) . '</blockquote>', $html) ?? $html;
        return preg_replace_callback('#<blockquote>\s*<p>\[!([A-Za-z]+)\]\s*(?:<br\s*/?>)?\s*(.*?)</blockquote>#s', static function (array $m): string {
            $k = strtoupper($m[1]);
            if (!isset(self::CALLOUTS[$k])) {
                return $m[0];
            }
            [$cls, $label] = self::CALLOUTS[$k];
            $inner = trim($m[2]);
            if (str_starts_with($inner, '</p>')) {
                $inner = trim(substr($inner, 4));
            } else {
                $inner = '<p>' . $inner;
            }
            return '<div class="callout callout-' . $cls . '" role="note"><p class="callout-title">' . $label . '</p>' . $inner . '</div>';
        }, $html) ?? $html;
    }

    private static function headings(string $html): string
    {
        $used = [];
        return preg_replace_callback('#<h([2-4])>(.*?)</h\1>#s', static function (array $m) use (&$used): string {
            $id = slugify(html_entity_decode(strip_tags($m[2]), ENT_QUOTES, 'UTF-8'), 60);
            $base = $id;
            $n = 2;
            while (isset($used[$id])) {
                $id = $base . '-' . $n++;
            }
            $used[$id] = true;
            return '<h' . $m[1] . ' id="' . $id . '">' . $m[2] . '</h' . $m[1] . '>';
        }, $html) ?? $html;
    }

    private static function links(string $html): string
    {
        return preg_replace('#<a href="(https?://[^"]+)"#', '<a href="$1" target="_blank" rel="noopener noreferrer"', $html) ?? $html;
    }

    /** Inhaltsverzeichnis aus den H2-Überschriften (ab 3 Stück). @return list<array{id:string,text:string}> */
    public static function toc(string $html): array
    {
        preg_match_all('#<h2 id="([^"]+)">(.*?)</h2>#s', $html, $m, PREG_SET_ORDER);
        if (count($m) < 3) {
            return [];
        }
        return array_map(static fn($x) => ['id' => $x[1], 'text' => html_entity_decode(strip_tags($x[2]), ENT_QUOTES, 'UTF-8')], $m);
    }

    /** @return list<string> eingebundene Bausteine (direkt) */
    public static function includes(string $md): array
    {
        preg_match_all(self::INCLUDE_RE, $md, $m);
        return array_values(array_unique(array_map('strtolower', $m[1])));
    }
}
