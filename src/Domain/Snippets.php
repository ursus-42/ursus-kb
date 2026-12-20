<?php
declare(strict_types=1);

namespace App\Domain;

use App\Core\Audit;
use App\Core\Db;
use App\Core\ValidationError;

/** Bausteine (Includes): wiederverwendbare Teile, eingebunden mit {{include:schluessel}}. */
final class Snippets
{
    /** @return list<array<string,mixed>> */
    public static function all(): array
    {
        return Db::all('SELECT * FROM snippets ORDER BY skey');
    }

    public static function find(int $id): ?array
    {
        return Db::one('SELECT * FROM snippets WHERE id = :id', ['id' => $id]);
    }

    public static function byKey(string $key): ?array
    {
        return Db::one('SELECT * FROM snippets WHERE skey = :k', ['k' => strtolower($key)]);
    }

    /** @return list<array<string,mixed>> Beiträge, die den Baustein einbinden */
    public static function usedBy(string $key): array
    {
        $out = [];
        foreach (Db::all('SELECT id, title, status, body FROM articles WHERE body LIKE :k ORDER BY title', ['k' => '%' . $key . '%']) as $a) {
            if (in_array($key, Markdown::includes((string)$a['body']), true)) {
                unset($a['body']);
                $out[] = $a;
            }
        }
        return $out;
    }

    public static function save(?int $id, array $d): int
    {
        $key = strtolower(trim((string)($d['skey'] ?? '')));
        if (!preg_match('/^[a-z0-9][a-z0-9_-]{0,79}$/', $key)) {
            throw new ValidationError('Der Schlüssel darf nur Kleinbuchstaben, Ziffern, - und _ enthalten (z. B. «kontakt-support»).');
        }
        $title = trim((string)($d['title'] ?? ''));
        $body = str_replace("\r\n", "\n", (string)($d['body'] ?? ''));
        if ($title === '' || trim($body) === '') {
            throw new ValidationError('Bitte Titel und Inhalt angeben.');
        }
        if (in_array($key, Markdown::includes($body), true)) {
            throw new ValidationError('Ein Baustein kann sich nicht selbst einbinden.');
        }
        $other = self::byKey($key);
        if ($other !== null && (int)$other['id'] !== $id) {
            throw new ValidationError('Den Schlüssel «' . $key . '» gibt es schon.');
        }
        $old = $id !== null ? self::find($id) : null;
        if ($id === null) {
            $id = Db::insert('snippets', ['skey' => $key, 'title' => $title, 'body' => $body, 'updated_at' => Db::now()]);
            Audit::log('snippet_create', 'snippet:' . $id, $key);
        } else {
            Db::run('UPDATE snippets SET skey = :k, title = :t, body = :b, updated_at = NOW() WHERE id = :id', ['k' => $key, 't' => $title, 'b' => $body, 'id' => $id]);
            Audit::log('snippet_update', 'snippet:' . $id, $key);
        }
        Markdown::flushCache();
        Articles::reindexUsing($key);
        if ($old !== null && $old['skey'] !== $key) {
            Articles::reindexUsing((string)$old['skey']);
        }
        return $id;
    }

    public static function delete(int $id): void
    {
        $s = self::find($id) ?? throw new ValidationError('Den Baustein gibt es nicht.');
        $used = self::usedBy((string)$s['skey']);
        if ($used !== []) {
            throw new ValidationError('Der Baustein wird noch in ' . count($used) . ' Beitrag/Beiträgen verwendet.');
        }
        Db::run('DELETE FROM snippets WHERE id = :id', ['id' => $id]);
        Audit::log('snippet_delete', 'snippet:' . $id, (string)$s['skey']);
        Markdown::flushCache();
    }
}
