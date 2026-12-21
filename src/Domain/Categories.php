<?php
declare(strict_types=1);

namespace App\Domain;

use App\Core\Audit;
use App\Core\Db;
use App\Core\ValidationError;

final class Categories
{
    /** @var list<array<string,mixed>>|null */
    private static ?array $all = null;

    /** @return list<array<string,mixed>> alle Kategorien, sortiert */
    public static function all(): array
    {
        if (self::$all === null) {
            self::$all = Db::all('SELECT c.*, m.sha256 AS image_sha, m.ext AS image_ext FROM categories c LEFT JOIN media m ON m.id = c.image_id ORDER BY c.position, c.name');
        }
        return self::$all;
    }

    public static function flush(): void
    {
        self::$all = null;
    }

    public static function find(int $id): ?array
    {
        foreach (self::all() as $c) {
            if ((int)$c['id'] === $id) {
                return $c;
            }
        }
        return null;
    }

    public static function bySlug(string $slug): ?array
    {
        foreach (self::all() as $c) {
            if ($c['slug'] === $slug) {
                return $c;
            }
        }
        return null;
    }

    /** @return list<array<string,mixed>> */
    public static function children(?int $parentId): array
    {
        return array_values(array_filter(self::all(), static fn($c) => ($c['parent_id'] === null ? null : (int)$c['parent_id']) === $parentId));
    }

    /** Weg von der obersten Kategorie bis hierher. @return list<array<string,mixed>> */
    public static function path(int $id): array
    {
        $out = [];
        $seen = [];
        $c = self::find($id);
        while ($c !== null && !isset($seen[$c['id']])) {
            $seen[$c['id']] = true;
            array_unshift($out, $c);
            $c = $c['parent_id'] !== null ? self::find((int)$c['parent_id']) : null;
        }
        return $out;
    }

    /** @return list<int> Kategorie und alle Unterkategorien */
    public static function descendants(int $id): array
    {
        $ids = [$id];
        foreach (self::children($id) as $ch) {
            $ids = [...$ids, ...self::descendants((int)$ch['id'])];
        }
        return $ids;
    }

    /** Baum als flache Liste mit Tiefe (für Auswahllisten). @return list<array<string,mixed>> */
    public static function flat(?int $parent = null, int $depth = 0): array
    {
        $out = [];
        foreach (self::children($parent) as $c) {
            $c['depth'] = $depth;
            $out[] = $c;
            $out = [...$out, ...self::flat((int)$c['id'], $depth + 1)];
        }
        return $out;
    }

    /** Anzahl veröffentlichter Beiträge je Kategorie inkl. Unterkategorien. @return array<int,int> */
    public static function publishedCounts(): array
    {
        $direct = [];
        foreach (Db::all("SELECT ac.category_id, ac.article_id FROM article_categories ac JOIN articles a ON a.id = ac.article_id WHERE a.status = 'published'") as $r) {
            $direct[(int)$r['category_id']][(int)$r['article_id']] = true;
        }
        $out = [];
        foreach (self::all() as $c) {
            $set = [];
            foreach (self::descendants((int)$c['id']) as $d) {
                $set += $direct[$d] ?? [];
            }
            $out[(int)$c['id']] = count($set);
        }
        return $out;
    }

    public static function save(?int $id, array $d): int
    {
        $name = trim((string)($d['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 120) {
            throw new ValidationError('Bitte einen Namen (höchstens 120 Zeichen) angeben.');
        }
        $parent = (int)($d['parent_id'] ?? 0) ?: null;
        if ($parent !== null) {
            if (self::find($parent) === null) {
                throw new ValidationError('Die übergeordnete Kategorie gibt es nicht.');
            }
            if ($id !== null && in_array($parent, self::descendants($id), true)) {
                throw new ValidationError('Eine Kategorie kann nicht in sich selbst oder einer ihrer Unterkategorien liegen.');
            }
        }
        $slug = slugify(trim((string)($d['slug'] ?? '')) ?: $name, 120);
        $other = self::bySlug($slug);
        if ($other !== null && (int)$other['id'] !== $id) {
            if (trim((string)($d['slug'] ?? '')) !== '') {
                throw new ValidationError('Die Kurzform «' . $slug . '» ist schon vergeben.');
            }
            $i = 2;
            while (self::bySlug($slug . '-' . $i) !== null) {
                $i++;
            }
            $slug .= '-' . $i;
        }
        $row = [
            'parent_id' => $parent,
            'name' => $name,
            'slug' => $slug,
            'description' => mb_substr(trim((string)($d['description'] ?? '')), 0, 500),
            'icon' => mb_substr(trim((string)($d['icon'] ?? '')), 0, 8),
            'image_id' => isset($d['image_id']) && (int)$d['image_id'] > 0 ? (int)$d['image_id'] : null,
            'position' => (int)($d['position'] ?? 0),
        ];
        // Darstellung: entweder Symbol oder Bild (Änderungswunsch 14)
        $look = (string)($d['look'] ?? '');
        if ($look === 'none') {
            $row['icon'] = '';
            $row['image_id'] = null;
        } elseif ($look === 'icon') {
            $row['image_id'] = null;
            if ($row['icon'] === '') {
                throw new ValidationError('Bitte ein Symbol (Emoji) eingeben oder eine andere Darstellung wählen.');
            }
        } elseif ($look === 'image') {
            $row['icon'] = '';
            if ($row['image_id'] === null) {
                throw new ValidationError('Bitte ein Bild hochladen oder eine andere Darstellung wählen.');
            }
        } elseif ($row['image_id'] !== null) {
            $row['icon'] = '';
        }
        if ($row['image_id'] !== null && Db::value('SELECT id FROM media WHERE id = :m', ['m' => $row['image_id']]) === null) {
            throw new ValidationError('Das Bild gibt es nicht.');
        }
        if ($id === null) {
            $row['created_at'] = Db::now();
            $id = Db::insert('categories', $row);
            Audit::log('category_create', 'category:' . $id, $name);
        } else {
            $row['id'] = $id;
            Db::run('UPDATE categories SET parent_id = :parent_id, name = :name, slug = :slug, description = :description, icon = :icon, image_id = :image_id, position = :position WHERE id = :id', $row);
            Audit::log('category_update', 'category:' . $id, $name);
        }
        self::flush();
        return $id;
    }

    /** Adresse des Kategorienbilds oder '' */
    public static function imageUrl(array $c): string
    {
        return !empty($c['image_sha']) ? url('/media/' . $c['image_sha'] . '.' . $c['image_ext']) : '';
    }

    public static function delete(int $id): void
    {
        if (self::children($id) !== []) {
            throw new ValidationError('Die Kategorie hat noch Unterkategorien.');
        }
        $n = (int)Db::value('SELECT COUNT(*) FROM article_categories WHERE category_id = :c', ['c' => $id]);
        if ($n > 0) {
            throw new ValidationError('Die Kategorie enthält noch ' . $n . ' Beitrag/Beiträge. Zuerst verschieben oder aus der Kategorie entfernen.');
        }
        $c = self::find($id);
        Db::run('DELETE FROM categories WHERE id = :id', ['id' => $id]);
        Audit::log('category_delete', 'category:' . $id, (string)($c['name'] ?? ''));
        self::flush();
    }
}
