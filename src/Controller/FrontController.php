<?php
declare(strict_types=1);

namespace App\Controller;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Redirect;
use App\Core\Request;
use App\Core\Router;
use App\Core\Session;
use App\Core\Settings;
use App\Core\ValidationError;
use App\Core\View;
use App\Domain\Articles;
use App\Domain\Categories;
use App\Domain\Comments;
use App\Domain\Markdown;
use App\Domain\Media;
use App\Domain\Search;
use App\Domain\Tags;
use App\Domain\Views;

final class FrontController
{
    public static function routes(Router $r): void
    {
        $r->get('/', [self::class, 'home']);
        $r->get('/suche', [self::class, 'search']);
        $r->get('/suche/vorschlaege', [self::class, 'suggest']);
        $r->get('/kategorie/{slug}', [self::class, 'category']);
        $r->get('/schlagwort/{slug}', [self::class, 'tag']);
        $r->get('/beitrag/{slug}', [self::class, 'article']);
        $r->post('/beitrag/{slug}/kommentar', [self::class, 'comment']);
        $r->post('/beitrag/{slug}/kommentar/bestaetigen', [self::class, 'confirmComment']);
        $r->get('/media/{file}', [self::class, 'media']);
        $r->get('/sitemap.xml', [self::class, 'sitemap']);
        $r->get('/robots.txt', [self::class, 'robots']);
    }

    public static function home(Request $r): void
    {
        $counts = Categories::publishedCounts();
        $top = array_values(array_filter(Categories::children(null), static fn($c) => ($counts[(int)$c['id']] ?? 0) > 0 || Auth::isStaff()));
        View::show('front/home', [
            'title' => Settings::get('site_name'),
            'categories' => $top,
            'counts' => $counts,
            'tags' => Tags::cloud(40),
            'popular' => Articles::popular(6),
            'latest' => Articles::latest(5),
            'hero' => true,
        ]);
    }

    public static function search(Request $r): void
    {
        $q = $r->query('q');
        $results = $q !== '' ? Search::run($q, 50) : [];
        View::show('front/search', ['title' => $q !== '' ? 'Suche: ' . $q : 'Suche', 'q' => $q, 'results' => $results, 'robots' => 'noindex']);
    }

    public static function suggest(Request $r): void
    {
        $q = $r->query('q');
        View::json(mb_strlen($q) >= 2 ? Search::suggest($q) : []);
    }

    public static function category(Request $r): void
    {
        $c = Categories::bySlug($r->params['slug']) ?? throw new HttpException(404, 'Diese Kategorie gibt es nicht.');
        $counts = Categories::publishedCounts();
        $subs = array_values(array_filter(Categories::children((int)$c['id']), static fn($s) => ($counts[(int)$s['id']] ?? 0) > 0 || Auth::isStaff()));
        View::show('front/category', [
            'title' => $c['name'],
            'category' => $c,
            'path' => Categories::path((int)$c['id']),
            'subs' => $subs,
            'counts' => $counts,
            'articles' => Articles::inCategory((int)$c['id']),
            'description' => $c['description'],
        ]);
    }

    public static function tag(Request $r): void
    {
        $t = Tags::bySlug($r->params['slug']) ?? throw new HttpException(404, 'Dieses Schlagwort gibt es nicht.');
        View::show('front/tag', ['title' => 'Schlagwort: ' . $t['name'], 'tag' => $t, 'articles' => Articles::withTag((int)$t['id'])]);
    }

    public static function article(Request $r): void
    {
        $a = Articles::bySlug($r->params['slug']);
        if ($a === null || ($a['status'] !== 'published' && !Auth::isStaff())) {
            throw new HttpException(404, 'Diesen Beitrag gibt es nicht (mehr).');
        }
        if ($a['status'] === 'published') {
            Views::count($a);
        }
        $html = Articles::html((string)$a['body'], Auth::isStaff());
        $cats = array_map(static fn($id) => Categories::find($id), Articles::categoryIds((int)$a['id']));
        $cats = array_values(array_filter($cats));
        $first = $cats[0] ?? null;
        $code = $_SESSION['comment_code'] ?? null;
        View::show('front/article', [
            'title' => $a['title'],
            'description' => $a['summary'],
            'article' => $a,
            'html' => $html,
            'toc' => Markdown::toc($html),
            'version' => Articles::version((int)$a['id']),
            'categories' => $cats,
            'path' => $first ? Categories::path((int)$first['id']) : [],
            'tags' => Tags::ofArticle((int)$a['id']),
            'comments' => Comments::visible((int)$a['id']),
            'commentCode' => is_array($code) && (int)$code['article'] === (int)$a['id'] ? $code : null,
            'user' => Auth::user(),
        ]);
    }

    public static function comment(Request $r): void
    {
        $a = Articles::bySlug($r->params['slug']) ?? throw new HttpException(404, 'Diesen Beitrag gibt es nicht.');
        $back = '/beitrag/' . $a['slug'] . '#kommentare';
        if ($r->input('website') !== '') {
            throw new Redirect($back);
        }
        $user = Auth::user();
        [$id, $codeId] = Comments::submit($a, $r->input('name'), $r->input('email'), $r->input('body'), $user);
        if ($codeId === null) {
            Session::flash('ok', Settings::get('comments_moderated') === '1'
                ? 'Danke! Ihr Kommentar erscheint, sobald wir ihn freigeschaltet haben.' : 'Danke für Ihren Kommentar!');
        } else {
            $_SESSION['comment_code'] = ['article' => (int)$a['id'], 'code' => $codeId, 'email' => mb_strtolower($r->input('email')),
                'name' => $r->input('name'), 'register' => $r->input('register') === '1'];
            Session::flash('ok', 'Wir haben Ihnen einen Code per Mail geschickt. Bitte geben Sie ihn unten ein.');
        }
        throw new Redirect($back);
    }

    public static function confirmComment(Request $r): void
    {
        $a = Articles::bySlug($r->params['slug']) ?? throw new HttpException(404, 'Diesen Beitrag gibt es nicht.');
        $st = $_SESSION['comment_code'] ?? null;
        if (!is_array($st) || (int)$st['article'] !== (int)$a['id']) {
            throw new ValidationError('Die Bestätigung ist abgelaufen. Bitte schreiben Sie den Kommentar nochmals.');
        }
        Comments::confirm((int)$st['code'], $r->input('code'));
        unset($_SESSION['comment_code']);
        if (!empty($st['register'])) {
            $u = \App\Domain\Users::customer((string)$st['name'], (string)$st['email']);
            Auth::loginAs($u, true);
            Session::flash('ok', 'Ihr Konto ist angelegt. Beim nächsten Kommentar brauchen Sie keinen Code mehr.');
        }
        Session::flash('ok', Settings::get('comments_moderated') === '1'
            ? 'Danke! Ihre Mailadresse ist bestätigt. Der Kommentar erscheint nach der Freischaltung.' : 'Danke! Ihr Kommentar ist veröffentlicht.');
        throw new Redirect('/beitrag/' . $a['slug'] . '#kommentare');
    }

    public static function media(Request $r): void
    {
        Media::serve($r->params['file']);
    }

    public static function sitemap(Request $r): void
    {
        header('Content-Type: application/xml; charset=utf-8');
        $out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        $out .= '<url><loc>' . e(absolute_url('/')) . "</loc></url>\n";
        foreach (Categories::all() as $c) {
            $out .= '<url><loc>' . e(absolute_url('/kategorie/' . $c['slug'])) . "</loc></url>\n";
        }
        foreach (\App\Core\Db::all("SELECT slug, updated_at FROM articles WHERE status = 'published'") as $a) {
            $out .= '<url><loc>' . e(absolute_url('/beitrag/' . $a['slug'])) . '</loc><lastmod>' . e(date('Y-m-d', (int)strtotime((string)$a['updated_at']))) . "</lastmod></url>\n";
        }
        echo $out . '</urlset>';
    }

    public static function robots(Request $r): void
    {
        header('Content-Type: text/plain; charset=utf-8');
        echo "User-agent: *\nDisallow: " . url('/admin') . "\nDisallow: " . url('/konto') . "\nDisallow: " . url('/suche') . "\nSitemap: " . absolute_url('/sitemap.xml') . "\n";
    }
}
