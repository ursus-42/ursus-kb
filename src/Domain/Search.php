<?php
declare(strict_types=1);

namespace App\Domain;

use App\Core\Db;

/** Volltextsuche über veröffentlichte Beiträge (Titel, Kurztext, Inhalt inkl. Bausteine, Schlagworte). */
final class Search
{
    /** @return list<array<string,mixed>> */
    public static function run(string $q, int $limit = 30, bool $published = true): array
    {
        $q = trim(mb_substr($q, 0, 200));
        if ($q === '') {
            return [];
        }
        $status = $published ? "a.status = 'published'" : '1 = 1';
        $words = array_values(array_filter(preg_split('/\s+/u', $q) ?: [], static fn($w) => $w !== ''));
        $bool = implode(' ', array_map(static function (string $w): string {
            $w = preg_replace('/[+\-><()~*"@]+/u', '', $w) ?? '';
            return $w === '' ? '' : '+' . $w . '*';
        }, $words));

        $rows = [];
        $longEnough = array_filter($words, static fn($w) => mb_strlen($w) >= 3) === $words;
        if (trim($bool) !== '' && $longEnough) {
            try {
                $rows = Db::all(
                    "SELECT a.*, MATCH(a.title, a.summary, a.search_text) AGAINST(:q1 IN BOOLEAN MODE)
                       + 3 * (a.title LIKE :like) AS score
                     FROM articles a WHERE $status AND MATCH(a.title, a.summary, a.search_text) AGAINST(:q2 IN BOOLEAN MODE)
                     ORDER BY score DESC, a.views DESC LIMIT " . max(1, $limit),
                    ['q1' => $bool, 'q2' => $bool, 'like' => '%' . $q . '%']
                );
            } catch (\PDOException) {
                $rows = [];
            }
        }
        if ($rows === []) {
            $where = [];
            $p = [];
            foreach (array_slice($words, 0, 6) as $i => $w) {
                $where[] = "(a.title LIKE :w{$i}a OR a.summary LIKE :w{$i}b OR a.search_text LIKE :w{$i}c)";
                $like = '%' . addcslashes($w, '%_\\') . '%';
                $p["w{$i}a"] = $like;
                $p["w{$i}b"] = $like;
                $p["w{$i}c"] = $like;
            }
            $rows = Db::all(
                "SELECT a.*, 0 AS score FROM articles a WHERE $status AND " . implode(' AND ', $where)
                . ' ORDER BY a.views DESC, a.title LIMIT ' . max(1, $limit),
                $p
            );
        }
        foreach ($rows as &$r) {
            $r['excerpt'] = self::excerpt((string)$r['search_text'], $words);
        }
        return $rows;
    }

    /** Ausschnitt um den ersten Treffer, Treffer hervorgehoben (bereits escapt). */
    public static function excerpt(string $text, array $words, int $len = 220): string
    {
        $text = preg_replace('/\s+/u', ' ', $text) ?? '';
        $pos = 0;
        foreach ($words as $w) {
            $p = mb_stripos($text, $w);
            if ($p !== false) {
                $pos = max(0, $p - 60);
                break;
            }
        }
        $cut = mb_substr($text, $pos, $len);
        $out = ($pos > 0 ? '… ' : '') . e($cut) . (mb_strlen($text) > $pos + $len ? ' …' : '');
        foreach ($words as $w) {
            if (mb_strlen($w) < 2) {
                continue;
            }
            $out = preg_replace('/(' . preg_quote(e($w), '/') . ')/iu', '<mark>$1</mark>', $out) ?? $out;
        }
        return $out;
    }

    /** Vorschläge während der Eingabe. @return list<array{title:string,url:string}> */
    public static function suggest(string $q): array
    {
        return array_map(
            static fn($r) => ['title' => (string)$r['title'], 'url' => url('/beitrag/' . $r['slug'])],
            self::run($q, 8)
        );
    }
}
