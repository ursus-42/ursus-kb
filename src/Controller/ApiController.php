<?php
declare(strict_types=1);

namespace App\Controller;

use App\Core\Audit;
use App\Core\Db;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Router;
use App\Core\Settings;
use App\Core\ValidationError;
use App\Core\View;
use App\Domain\ApiTokens;
use App\Domain\Articles;
use App\Domain\Categories;
use App\Domain\Markdown;
use App\Domain\Media;
use App\Domain\Snippets;
use App\Domain\Tags;
use App\Version;

/**
 * Schreib-API (Bearer-Schlüssel aus «API-Schlüssel»). Sie kann Beiträge nur als Entwurf anlegen oder ändern –
 * veröffentlicht wird ausschliesslich im Backend. Jede Änderung über die API setzt den KI-Vermerk.
 */
final class ApiController
{
    private static ?array $token = null;

    public static function routes(Router $r): void
    {
        $r->get('/api/v1/status', self::guard([self::class, 'status']));
        $r->get('/api/v1/categories', self::guard([self::class, 'categories']));
        $r->get('/api/v1/articles', self::guard([self::class, 'articles']));
        $r->post('/api/v1/articles', self::guard([self::class, 'create']));
        $r->get('/api/v1/articles/{id}', self::guard([self::class, 'article']));
        $r->add('PUT', '/api/v1/articles/{id}', self::guard([self::class, 'update']));
        $r->post('/api/v1/articles/{id}/review', self::guard([self::class, 'review']));
        $r->get('/api/v1/reviews/due', self::guard([self::class, 'due']));
        $r->get('/api/v1/snippets', self::guard([self::class, 'snippets']));
        $r->get('/api/v1/snippets/{key}', self::guard([self::class, 'snippet']));
        $r->post('/api/v1/media', self::guard([self::class, 'media']));
        $r->post('/api/v1/preview', self::guard([self::class, 'preview']));
    }

    private static function guard(callable $h): callable
    {
        return static function (Request $r) use ($h): void {
            $auth = $r->header('Authorization');
            $tok = preg_match('/^Bearer\s+(\S+)$/i', $auth, $m) ? ApiTokens::verify($m[1]) : null;
            if ($tok === null) {
                header('WWW-Authenticate: Bearer');
                throw new HttpException(401, 'Ungültiger oder fehlender API-Schlüssel.');
            }
            self::$token = $tok;
            Audit::$actor = 'api:' . $tok['name'];
            $h($r);
        };
    }

    private static function id(Request $r): int
    {
        return (int)$r->params['id'];
    }

    public static function status(Request $r): void
    {
        View::json(['ok' => true, 'version' => Version::VERSION, 'site' => Settings::get('site_name'), 'token' => self::$token['name']]);
    }

    public static function categories(Request $r): void
    {
        $out = [];
        foreach (Categories::flat() as $c) {
            $out[] = [
                'id' => (int)$c['id'], 'parent_id' => $c['parent_id'] === null ? null : (int)$c['parent_id'], 'name' => $c['name'],
                'slug' => $c['slug'], 'description' => $c['description'], 'depth' => $c['depth'],
                'path' => implode(' › ', array_column(Categories::path((int)$c['id']), 'name')),
            ];
        }
        View::json($out);
    }

    private static function summary(array $a): array
    {
        return [
            'id' => (int)$a['id'], 'slug' => $a['slug'], 'title' => $a['title'], 'status' => $a['status'],
            'has_draft' => Articles::hasDraft($a),
            'ai_revised' => (bool)$a['ai_revised'], 'views' => (int)$a['views'],
            'updated_at' => $a['updated_at'], 'published_at' => $a['published_at'], 'reviewed_at' => $a['reviewed_at'],
            'next_review' => Articles::nextReview($a),
            'url' => $a['status'] === 'published' ? absolute_url('/beitrag/' . $a['slug']) : null,
            'admin_url' => absolute_url('/admin/beitraege/' . $a['id']),
        ];
    }

    public static function articles(Request $r): void
    {
        $where = ["status <> 'archived'"];
        $p = [];
        if (($q = $r->query('q')) !== '') {
            $where[] = '(title LIKE :q OR body LIKE :q2)';
            $p['q'] = '%' . $q . '%';
            $p['q2'] = '%' . $q . '%';
        }
        if (in_array($s = $r->query('status'), ['draft', 'published', 'archived'], true)) {
            $where[0] = 'status = :s';
            $p['s'] = $s;
        }
        View::json(array_map([self::class, 'summary'], Db::all('SELECT * FROM articles WHERE ' . implode(' AND ', $where) . ' ORDER BY title LIMIT 1000', $p)));
    }

    public static function article(Request $r): void
    {
        $a = Articles::find(self::id($r)) ?? throw new HttpException(404, 'Den Beitrag gibt es nicht.');
        $published = $a['status'] === 'draft' ? null : [
            'title' => $a['title'], 'summary' => $a['summary'], 'body' => $a['body'],
            'tags' => Tags::ofArticle((int)$a['id']), 'categories' => Articles::categoryIds((int)$a['id']),
        ];
        View::json(self::summary($a) + ['published' => $published, 'working' => Articles::working($a), 'review_note' => $a['review_note']]);
    }

    private static function payload(Request $r): array
    {
        $j = $r->json();
        $d = [];
        foreach (['title', 'slug', 'summary', 'body'] as $k) {
            if (array_key_exists($k, $j)) {
                $d[$k] = (string)$j[$k];
            }
        }
        if (array_key_exists('tags', $j)) {
            $d['tags'] = is_array($j['tags']) ? array_map('strval', $j['tags']) : (string)$j['tags'];
        }
        if (array_key_exists('categories', $j)) {
            $d['categories'] = array_map(static function ($c): int {
                if (is_int($c) || ctype_digit((string)$c)) {
                    return (int)$c;
                }
                $cat = Categories::bySlug((string)$c);
                return $cat !== null ? (int)$cat['id'] : throw new ValidationError('Kategorie «' . $c . '» gibt es nicht.');
            }, (array)$j['categories']);
        }
        return $d;
    }

    public static function create(Request $r): void
    {
        $id = Articles::create(self::payload($r), 'api', null);
        $a = (array)Articles::find($id);
        View::json(self::summary($a) + ['warnings' => self::warnings((string)$a['body'])], 201);
    }

    public static function update(Request $r): void
    {
        $id = self::id($r);
        Articles::saveDraft($id, self::payload($r), 'api', null);
        $a = (array)Articles::find($id);
        View::json(self::summary($a) + ['warnings' => self::warnings((string)Articles::working($a)['body'])]);
    }

    /** @return list<string> */
    private static function warnings(string $body): array
    {
        Markdown::toHtml($body, true);
        return Markdown::$warnings;
    }

    public static function review(Request $r): void
    {
        $id = self::id($r);
        Articles::find($id) ?? throw new HttpException(404, 'Den Beitrag gibt es nicht.');
        $note = trim((string)($r->json()['note'] ?? ''));
        if ($note === '') {
            throw new ValidationError('Bitte eine kurze Notiz zur Prüfung angeben.');
        }
        Articles::markReviewed($id, $note);
        View::json(self::summary((array)Articles::find($id)));
    }

    public static function due(Request $r): void
    {
        View::json(array_map([self::class, 'summary'], Articles::reviewDue()));
    }

    public static function snippets(Request $r): void
    {
        View::json(array_map(static fn($s) => ['key' => $s['skey'], 'title' => $s['title'], 'updated_at' => $s['updated_at'], 'include' => '{{include:' . $s['skey'] . '}}'], Snippets::all()));
    }

    public static function snippet(Request $r): void
    {
        $s = Snippets::byKey($r->params['key']) ?? throw new HttpException(404, 'Den Baustein gibt es nicht.');
        View::json(['key' => $s['skey'], 'title' => $s['title'], 'body' => $s['body'], 'updated_at' => $s['updated_at']]);
    }

    public static function media(Request $r): void
    {
        if (!empty($_FILES['file'])) {
            $m = Media::storeUpload($_FILES['file']);
        } else {
            $j = $r->json();
            $data = base64_decode((string)($j['data'] ?? ''), true);
            if ($data === false) {
                throw new ValidationError('Bitte das Bild als Datei (file) oder Base64 (data) senden.');
            }
            $m = Media::store($data, (string)($j['name'] ?? 'bild'));
        }
        View::json(['url' => $m['url'], 'absolute_url' => absolute_url(substr((string)$m['url'], strlen(\App\Core\Request::basePath()))), 'width' => (int)$m['width'], 'height' => (int)$m['height']], 201);
    }

    public static function preview(Request $r): void
    {
        $html = Markdown::toHtml((string)($r->json()['body'] ?? ''), true);
        View::json(['html' => $html, 'warnings' => Markdown::$warnings]);
    }
}
