<?php
declare(strict_types=1);

namespace App\Domain;

use App\Core\Audit;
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
            $row = Db::one('SELECT id, name FROM tags WHERE slug = :s', ['s' => $slug]);
            if ($row === null) {
                $id = Db::insert('tags', ['name' => $name, 'slug' => $slug]);
            } else {
                $id = (int)$row['id'];
                if ($row['name'] !== $name) { // neue Schreibweise übernehmen (Fehler B2)
                    Db::run('UPDATE tags SET name = :n WHERE id = :id', ['n' => $name, 'id' => $id]);
                }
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

    /** Alle Schlagworte mit Anzahl veröffentlichter Beiträge (Backend). @return list<array> */
    public static function all(): array
    {
        return Db::all('SELECT t.id, t.name, t.slug, COUNT(x.article_id) AS n FROM tags t LEFT JOIN article_tags x ON x.tag_id = t.id
            GROUP BY t.id, t.name, t.slug ORDER BY t.name');
    }

    /**
     * Umbenennen; gibt es den neuen Namen schon, werden die beiden zusammengeführt. Entwürfe werden nachgeführt,
     * die alte Schlagwort-Adresse leitet weiter.
     */
    public static function rename(int $id, string $name): string
    {
        $name = self::normalize([$name])[0] ?? '';
        if ($name === '') {
            throw new \App\Core\ValidationError('Bitte einen Namen (höchstens 80 Zeichen) angeben.');
        }
        $t = Db::one('SELECT * FROM tags WHERE id = :id', ['id' => $id]) ?? throw new \App\Core\ValidationError('Das Schlagwort gibt es nicht.');
        $slug = slugify($name, 90);
        $merged = false;
        Db::tx(static function () use ($t, $id, $name, $slug, &$merged): void {
            $other = Db::one('SELECT id FROM tags WHERE slug = :s AND id <> :id', ['s' => $slug, 'id' => $id]);
            if ($other !== null) {
                Db::run('INSERT IGNORE INTO article_tags (article_id, tag_id) SELECT article_id, :o FROM article_tags WHERE tag_id = :id', ['o' => $other['id'], 'id' => $id]);
                Db::run('DELETE FROM article_tags WHERE tag_id = :id', ['id' => $id]);
                Db::run('DELETE FROM tags WHERE id = :id', ['id' => $id]);
                Db::run('UPDATE tags SET name = :n WHERE id = :o', ['n' => $name, 'o' => $other['id']]);
                $merged = true;
            } else {
                Db::run('UPDATE tags SET name = :n, slug = :s WHERE id = :id', ['n' => $name, 's' => $slug, 'id' => $id]);
            }
            self::renameInDrafts((string)$t['slug'], $name);
            if ($t['slug'] !== $slug) {
                Redirects::add('/schlagwort/' . $t['slug'], '/schlagwort/' . $slug);
            }
            Audit::log($merged ? 'tag_merge' : 'tag_rename', 'tag:' . $id, $t['name'] . ' → ' . $name);
        });
        return $merged ? 'merged' : 'renamed';
    }

    /** Schlagwort aus allen Beiträgen (auch Entwürfen) entfernen. */
    public static function delete(int $id): void
    {
        $t = Db::one('SELECT * FROM tags WHERE id = :id', ['id' => $id]) ?? throw new \App\Core\ValidationError('Das Schlagwort gibt es nicht.');
        Db::tx(static function () use ($t, $id): void {
            Db::run('DELETE FROM article_tags WHERE tag_id = :id', ['id' => $id]);
            Db::run('DELETE FROM tags WHERE id = :id', ['id' => $id]);
            self::renameInDrafts((string)$t['slug'], null);
            Audit::log('tag_delete', 'tag:' . $id, (string)$t['name']);
        });
    }

    /** Schlagwort in den Entwürfen (articles.draft_json) ersetzen bzw. entfernen. */
    private static function renameInDrafts(string $oldSlug, ?string $new): void
    {
        foreach (Db::all('SELECT id, draft_json FROM articles WHERE draft_json IS NOT NULL') as $a) {
            $d = json_decode((string)$a['draft_json'], true);
            if (!is_array($d) || !is_array($d['tags'] ?? null)) {
                continue;
            }
            $changed = false;
            $tags = [];
            foreach ($d['tags'] as $tag) {
                if (slugify((string)$tag, 90) === $oldSlug) {
                    $changed = true;
                    if ($new !== null) { $tags[] = $new; }
                } else {
                    $tags[] = $tag;
                }
            }
            if ($changed) {
                $d['tags'] = self::normalize($tags);
                Db::run('UPDATE articles SET draft_json = :j WHERE id = :id', ['j' => json_encode($d, JSON_UNESCAPED_UNICODE), 'id' => $a['id']]);
            }
        }
    }
}
