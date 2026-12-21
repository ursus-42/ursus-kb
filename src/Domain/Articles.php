<?php
declare(strict_types=1);

namespace App\Domain;

use App\Core\Audit;
use App\Core\Db;
use App\Core\Settings;
use App\Core\ValidationError;

/**
 * Beiträge. Ein noch nie veröffentlichter Beitrag (status draft) wird direkt bearbeitet. Bei einem veröffentlichten
 * Beitrag landen Änderungen als Entwurf in draft_json und erscheinen erst nach «Veröffentlichen».
 * Änderungen über die API (Claude) sind immer Entwürfe und setzen den KI-Vermerk.
 */
final class Articles
{
    public const MAX_BODY = 200000;

    public static function find(int $id): ?array
    {
        return Db::one('SELECT * FROM articles WHERE id = :id', ['id' => $id]);
    }

    public static function bySlug(string $slug): ?array
    {
        return Db::one('SELECT * FROM articles WHERE slug = :s', ['s' => $slug]);
    }

    /** @return list<int> */
    public static function categoryIds(int $id): array
    {
        return array_map('intval', array_column(Db::all('SELECT category_id FROM article_categories WHERE article_id = :a', ['a' => $id]), 'category_id'));
    }

    /** Arbeitsfassung: Entwurf, falls vorhanden, sonst der veröffentlichte Stand. */
    public static function working(array $a): array
    {
        $base = [
            'title' => $a['title'],
            'slug' => $a['slug'],
            'summary' => $a['summary'],
            'body' => $a['body'],
            'tags' => Tags::ofArticle((int)$a['id']),
            'categories' => self::categoryIds((int)$a['id']),
            'ai_revised' => (bool)$a['ai_revised'],
        ];
        if ($a['draft_json'] !== null) {
            $d = json_decode((string)$a['draft_json'], true);
            if (is_array($d)) {
                return array_merge($base, $d);
            }
        }
        return $base;
    }

    /** @return array{title:string,slug:string,summary:string,body:string,tags:list<string>,categories:list<int>,ai_revised:bool} */
    private static function clean(array $d, ?array $current): array
    {
        $title = trim((string)($d['title'] ?? ($current['title'] ?? '')));
        if ($title === '' || mb_strlen($title) > 200) {
            throw new ValidationError('Bitte einen Titel (höchstens 200 Zeichen) angeben.');
        }
        $body = str_replace("\r\n", "\n", (string)($d['body'] ?? ($current['body'] ?? '')));
        if (trim($body) === '') {
            throw new ValidationError('Der Beitrag braucht einen Inhalt.');
        }
        if (strlen($body) > self::MAX_BODY) {
            throw new ValidationError('Der Inhalt ist zu lang (höchstens 200 KB).');
        }
        $cats = array_key_exists('categories', $d) ? $d['categories'] : ($current['categories'] ?? []);
        $cats = array_values(array_unique(array_map('intval', is_array($cats) ? $cats : [])));
        foreach ($cats as $c) {
            if (Categories::find($c) === null) {
                throw new ValidationError('Die Kategorie ' . $c . ' gibt es nicht.');
            }
        }
        $tags = array_key_exists('tags', $d) ? $d['tags'] : ($current['tags'] ?? []);
        return [
            'title' => $title,
            'slug' => trim((string)($d['slug'] ?? ($current['slug'] ?? ''))),
            'summary' => mb_substr(trim((string)($d['summary'] ?? ($current['summary'] ?? ''))), 0, 500),
            'body' => $body,
            'tags' => Tags::normalize(is_array($tags) || is_string($tags) ? $tags : []),
            'categories' => $cats,
            'ai_revised' => (bool)($d['ai_revised'] ?? ($current['ai_revised'] ?? false)),
        ];
    }

    private static function uniqueSlug(string $wanted, string $title, ?int $id): string
    {
        $slug = slugify($wanted !== '' ? $wanted : $title, 150);
        $base = $slug;
        $i = 2;
        while (($o = self::bySlug($slug)) !== null && (int)$o['id'] !== $id) {
            $slug = $base . '-' . $i++;
        }
        return $slug;
    }

    /** Neuer Beitrag (immer Entwurf). */
    public static function create(array $d, string $source, ?int $userId): int
    {
        if ($source === 'api') {
            $d['ai_revised'] = true;
        }
        $c = self::clean($d, null);
        return Db::tx(static function () use ($c, $source, $userId): int {
            $now = Db::now();
            $id = Db::insert('articles', [
                'slug' => self::uniqueSlug($c['slug'], $c['title'], null),
                'status' => 'draft',
                'title' => $c['title'],
                'summary' => $c['summary'],
                'body' => $c['body'],
                'search_text' => '',
                'ai_revised' => $c['ai_revised'] ? 1 : 0,
                'draft_source' => $source,
                'draft_by' => $userId,
                'draft_at' => $now,
                'created_by' => $userId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            self::setCategories($id, $c['categories']);
            Tags::sync($id, $c['tags']);
            self::reindex($id);
            Audit::log('article_create', 'article:' . $id, $c['title'] . ' (' . $source . ')');
            return $id;
        });
    }

    /** Änderungen speichern: bei Entwürfen direkt, bei veröffentlichten Beiträgen als Entwurf. */
    public static function saveDraft(int $id, array $d, string $source, ?int $userId): void
    {
        $a = self::find($id) ?? throw new ValidationError('Den Beitrag gibt es nicht.');
        if ($source === 'api') {
            $d['ai_revised'] = true;
        }
        $c = self::clean($d, self::working($a));
        Db::tx(static function () use ($a, $c, $id, $source, $userId): void {
            $now = Db::now();
            if ($a['status'] === 'published') {
                $c['slug'] = self::uniqueSlug($c['slug'], $c['title'], $id);
                Db::run('UPDATE articles SET draft_json = :j, draft_source = :s, draft_by = :u, draft_at = :t WHERE id = :id', [
                    'j' => json_encode($c, JSON_UNESCAPED_UNICODE), 's' => $source, 'u' => $userId, 't' => $now, 'id' => $id,
                ]);
            } else {
                Db::run(
                    'UPDATE articles SET title = :title, slug = :slug, summary = :summary, body = :body, ai_revised = :ai,
                     draft_source = :s, draft_by = :u, draft_at = :t, updated_at = :t2 WHERE id = :id',
                    ['title' => $c['title'], 'slug' => self::uniqueSlug($c['slug'], $c['title'], $id), 'summary' => $c['summary'], 'body' => $c['body'],
                     'ai' => $c['ai_revised'] ? 1 : 0, 's' => $source, 'u' => $userId, 't' => $now, 't2' => $now, 'id' => $id]
                );
                self::setCategories($id, $c['categories']);
                Tags::sync($id, $c['tags']);
                self::reindex($id);
            }
            Audit::log('article_draft', 'article:' . $id, $c['title'] . ' (' . $source . ')');
        });
    }

    public static function hasDraft(array $a): bool
    {
        return $a['status'] === 'draft' || $a['draft_json'] !== null;
    }

    /** Versionsnummer «JJMM-N»: Monat der letzten Veröffentlichung + Anzahl Veröffentlichungen (aus article_revisions). */
    public static function versionLabel(int $n, string $createdAt): string
    {
        return date('ym', strtotime($createdAt) ?: time()) . '-' . $n;
    }

    /** @return array{n:int,label:string,at:string}|null */
    public static function version(int $id): ?array
    {
        $r = Db::one('SELECT COUNT(*) AS n, MAX(created_at) AS at FROM article_revisions WHERE article_id = :a', ['a' => $id]);
        if ($r === null || (int)$r['n'] === 0) {
            return null;
        }
        return ['n' => (int)$r['n'], 'label' => self::versionLabel((int)$r['n'], (string)$r['at']), 'at' => (string)$r['at']];
    }

    /** Alle Versionen, neueste zuerst, mit laufender Nummer n und Label «JJMM-N». @return list<array> */
    public static function revisions(int $id): array
    {
        $rows = Db::all('SELECT r.id, r.title, r.created_at, r.source, u.name FROM article_revisions r LEFT JOIN users u ON u.id = r.published_by
            WHERE r.article_id = :a ORDER BY r.id', ['a' => $id]);
        foreach ($rows as $i => &$r) {
            $r['n'] = $i + 1;
            $r['label'] = self::versionLabel($i + 1, (string)$r['created_at']);
        }
        unset($r);
        return array_reverse($rows);
    }

    /** Eine Version mit Inhalt, Nummer und Label. */
    public static function revision(int $id, int $revId): ?array
    {
        $r = Db::one('SELECT r.*, u.name FROM article_revisions r LEFT JOIN users u ON u.id = r.published_by WHERE r.id = :r AND r.article_id = :a',
            ['r' => $revId, 'a' => $id]);
        if ($r === null) {
            return null;
        }
        $r['n'] = (int)Db::value('SELECT COUNT(*) FROM article_revisions WHERE article_id = :a AND id <= :r', ['a' => $id, 'r' => $revId]);
        $r['label'] = self::versionLabel($r['n'], (string)$r['created_at']);
        return $r;
    }

    /** Alte Version als Entwurf übernehmen (Änderungswunsch 19); Kategorien, Schlagworte und Adresse bleiben. */
    public static function restoreRevision(int $id, int $revId, ?int $userId): void
    {
        $r = self::revision($id, $revId) ?? throw new ValidationError('Diese Version gibt es nicht.');
        self::saveDraft($id, ['title' => $r['title'], 'summary' => $r['summary'], 'body' => $r['body'], 'ai_revised' => (bool)$r['ai_revised']], 'ui', $userId);
        Audit::log('article_revision_restore', 'article:' . $id, 'Version ' . $r['label'] . ' als Entwurf');
    }

    /** Entwurf veröffentlichen (Freigabe). */
    public static function publish(int $id, ?int $userId): void
    {
        $a = self::find($id) ?? throw new ValidationError('Den Beitrag gibt es nicht.');
        $w = self::working($a);
        if ($w['categories'] === []) {
            throw new ValidationError('Vor dem Veröffentlichen mindestens eine Kategorie wählen.');
        }
        Db::tx(static function () use ($a, $w, $id, $userId): void {
            $now = Db::now();
            Db::run(
                "UPDATE articles SET title = :title, slug = :slug, summary = :summary, body = :body, ai_revised = :ai, status = 'published',
                 draft_json = NULL, draft_source = NULL, draft_by = NULL, draft_at = NULL,
                 published_at = COALESCE(published_at, :p), reviewed_at = :r, updated_at = :t WHERE id = :id",
                ['title' => $w['title'], 'slug' => self::uniqueSlug((string)$w['slug'], $w['title'], $id), 'summary' => $w['summary'], 'body' => $w['body'],
                 'ai' => $w['ai_revised'] ? 1 : 0, 'p' => $now, 'r' => $now, 't' => $now, 'id' => $id]
            );
            self::setCategories($id, $w['categories']);
            Tags::sync($id, $w['tags']);
            self::reindex($id);
            Db::insert('article_revisions', [
                'article_id' => $id, 'title' => $w['title'], 'summary' => $w['summary'], 'body' => $w['body'],
                'ai_revised' => $w['ai_revised'] ? 1 : 0, 'source' => (string)($a['draft_source'] ?? 'ui'), 'published_by' => $userId, 'created_at' => $now,
            ]);
            if ($a['status'] === 'published' && $a['slug'] !== $w['slug']) {
                Redirects::add('/beitrag/' . $a['slug'], '/beitrag/' . $w['slug']);
            }
            Audit::log('article_publish', 'article:' . $id, $w['title']);
        });
    }

    public static function discardDraft(int $id): void
    {
        $a = self::find($id) ?? throw new ValidationError('Den Beitrag gibt es nicht.');
        if ($a['status'] !== 'published') {
            throw new ValidationError('Ein nie veröffentlichter Beitrag kann nur gelöscht werden.');
        }
        Db::run('UPDATE articles SET draft_json = NULL, draft_source = NULL, draft_by = NULL, draft_at = NULL WHERE id = :id', ['id' => $id]);
        Audit::log('article_discard', 'article:' . $id, (string)$a['title']);
    }

    public static function setStatus(int $id, string $status): void
    {
        $a = self::find($id) ?? throw new ValidationError('Den Beitrag gibt es nicht.');
        if ($status === 'archived' && $a['status'] !== 'published') {
            throw new ValidationError('Nur veröffentlichte Beiträge lassen sich archivieren.');
        }
        if ($status === 'published' && $a['status'] !== 'archived') {
            throw new ValidationError('Nur archivierte Beiträge lassen sich so wiederherstellen.');
        }
        Db::run('UPDATE articles SET status = :s, updated_at = NOW() WHERE id = :id', ['s' => $status, 'id' => $id]);
        Audit::log($status === 'archived' ? 'article_archive' : 'article_restore', 'article:' . $id, (string)$a['title']);
    }

    public static function delete(int $id): void
    {
        $a = self::find($id) ?? throw new ValidationError('Den Beitrag gibt es nicht.');
        if ($a['status'] === 'published') {
            throw new ValidationError('Veröffentlichte Beiträge zuerst archivieren.');
        }
        Db::run('DELETE FROM articles WHERE id = :id', ['id' => $id]);
        Db::run('DELETE t FROM tags t LEFT JOIN article_tags x ON x.tag_id = t.id WHERE x.tag_id IS NULL');
        Audit::log('article_delete', 'article:' . $id, (string)$a['title']);
    }

    /** Prüfung festhalten (Inhalt stimmt noch). */
    public static function markReviewed(int $id, string $note): void
    {
        $a = self::find($id) ?? throw new ValidationError('Den Beitrag gibt es nicht.');
        Db::run('UPDATE articles SET reviewed_at = NOW(), review_note = :n WHERE id = :id', ['n' => mb_substr($note, 0, 500), 'id' => $id]);
        Audit::log('article_review', 'article:' . $id, $note);
    }

    /** @param list<int> $cats */
    private static function setCategories(int $id, array $cats): void
    {
        Db::run('DELETE FROM article_categories WHERE article_id = :a', ['a' => $id]);
        foreach ($cats as $c) {
            Db::run('INSERT INTO article_categories (article_id, category_id) VALUES (:a, :c)', ['a' => $id, 'c' => $c]);
        }
    }

    public static function reindex(int $id): void
    {
        $a = self::find($id);
        if ($a === null) {
            return;
        }
        $text = Markdown::toText((string)$a['body']) . "\n" . implode(' ', Tags::ofArticle($id));
        Db::run('UPDATE articles SET search_text = :t WHERE id = :id', ['t' => $text, 'id' => $id]);
    }

    /** Nach Änderung eines Bausteins alle Beiträge neu indexieren, die ihn (direkt) einbinden. */
    public static function reindexUsing(string $key): void
    {
        foreach (Db::all('SELECT id FROM articles WHERE body LIKE :k', ['k' => '%include%' . $key . '%']) as $r) {
            self::reindex((int)$r['id']);
        }
    }

    /** @return list<array<string,mixed>> veröffentlichte Beiträge einer Kategorie */
    public static function inCategory(int $categoryId): array
    {
        return Db::all(
            "SELECT a.* FROM articles a JOIN article_categories ac ON ac.article_id = a.id
             WHERE ac.category_id = :c AND a.status = 'published' ORDER BY a.title",
            ['c' => $categoryId]
        );
    }

    /** @return list<array<string,mixed>> */
    public static function withTag(int $tagId): array
    {
        return Db::all(
            "SELECT a.* FROM articles a JOIN article_tags x ON x.article_id = a.id
             WHERE x.tag_id = :t AND a.status = 'published' ORDER BY a.title",
            ['t' => $tagId]
        );
    }

    /** @return list<array<string,mixed>> */
    public static function popular(int $n = 6): array
    {
        return Db::all("SELECT * FROM articles WHERE status = 'published' ORDER BY views DESC, title LIMIT " . max(1, $n));
    }

    /** @return list<array<string,mixed>> */
    public static function latest(int $n = 6): array
    {
        return Db::all("SELECT * FROM articles WHERE status = 'published' ORDER BY updated_at DESC LIMIT " . max(1, $n));
    }

    /** Fällige Prüfungen (Prüfabstand in Monaten aus den Einstellungen). @return list<array<string,mixed>> */
    public static function reviewDue(): array
    {
        $months = max(1, (int)Settings::get('review_months', '6'));
        return Db::all(
            "SELECT * FROM articles WHERE status = 'published'
             AND COALESCE(reviewed_at, published_at) < DATE_SUB(NOW(), INTERVAL $months MONTH) ORDER BY COALESCE(reviewed_at, published_at)"
        );
    }

    public static function nextReview(array $a): ?string
    {
        $base = $a['reviewed_at'] ?? $a['published_at'];
        if ($base === null) {
            return null;
        }
        $months = max(1, (int)Settings::get('review_months', '6'));
        return date('Y-m-d H:i:s', (int)strtotime($base . ' +' . $months . ' months'));
    }

    /** Darstellung (veröffentlicht oder Vorschau). */
    public static function html(string $body, bool $preview = false): string
    {
        return Markdown::toHtml($body, $preview);
    }
}
