<?php
declare(strict_types=1);

namespace App\Domain;

use App\Core\Db;

final class Tags
{
    /** @param list<string> $names */
    public static function sync(int $articleId, array $names): void
    {
        Db::run('DELETE FROM article_tags WHERE article_id = :a', ['a' => $articleId]);
        $seen = [];
        foreach (self::normalize($names) as $name) {
            $slug = slugify($name, 90);
            if (isset($seen[$slug])) {
                continue;
            }
            $seen[$slug] = true;
            $id = Db::value('SELECT id FROM tags WHERE slug = :s', ['s' => $slug]);
            if ($id === null) {
                $id = Db::insert('tags', ['name' => $name, 'slug' => $slug]);
            }
            Db::run('INSERT IGNORE INTO article_tags (article_id, tag_id) VALUES (:a, :t)', ['a' => $articleId, 't' => $id]);
        }
        Db::run('DELETE t FROM tags t LEFT JOIN article_tags x ON x.tag_id = t.id WHERE x.tag_id IS NULL');
    }

    /** @param list<string>|string $names @return list<string> */
    public static function normalize(array|string $names): array
    {
        if (is_string($names)) {
            $names = explode(',', $names);
        }
        $out = [];
        foreach ($names as $n) {
            $n = trim(preg_replace('/\s+/', ' ', (string)$n) ?? '');
            if ($n !== '' && mb_strlen($n) <= 80) {
                $out[] = $n;
            }
        }
        return array_slice(array_values(array_unique($out)), 0, 30);
    }

    /** @return list<string> */
    public static function ofArticle(int $articleId): array
    {
        return array_column(Db::all('SELECT t.name FROM tags t JOIN article_tags x ON x.tag_id = t.id WHERE x.article_id = :a ORDER BY t.name', ['a' => $articleId]), 'name');
    }

    /** Schlagworte veröffentlichter Beiträge mit Häufigkeit. @return list<array{name:string,slug:string,n:int}> */
    public static function cloud(int $limit = 40): array
    {
        $rows = Db::all(
            "SELECT t.name, t.slug, COUNT(*) AS n FROM tags t JOIN article_tags x ON x.tag_id = t.id
             JOIN articles a ON a.id = x.article_id AND a.status = 'published'
             GROUP BY t.id, t.name, t.slug ORDER BY n DESC, t.name LIMIT " . max(1, $limit)
        );
        usort($rows, static fn($a, $b) => strcasecmp($a['name'], $b['name']));
        return array_map(static fn($r) => ['name' => $r['name'], 'slug' => $r['slug'], 'n' => (int)$r['n']], $rows);
    }

    public static function bySlug(string $slug): ?array
    {
        return Db::one('SELECT * FROM tags WHERE slug = :s', ['s' => $slug]);
    }
}
