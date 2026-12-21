<?php
declare(strict_types=1);

namespace App\Controller;

use App\Core\Auth;
use App\Core\Db;
use App\Core\HttpException;
use App\Core\Redirect;
use App\Core\Request;
use App\Core\Router;
use App\Core\Session;
use App\Core\ValidationError;
use App\Core\View;
use App\Domain\Articles;
use App\Domain\Diff;
use App\Domain\Categories;
use App\Domain\Comments;
use App\Domain\Markdown;
use App\Domain\Media;
use App\Domain\Snippets;
use App\Domain\Tags;
use App\Domain\Views;

/** Backend: Inhalte (Redaktion und Admin). */
final class AdminController
{
    public static function routes(Router $r): void
    {
        $r->get('/admin', [self::class, 'dashboard']);
        $r->get('/admin/beitraege', [self::class, 'articles']);
        $r->get('/admin/beitraege/neu', [self::class, 'newArticle']);
        $r->post('/admin/beitraege', [self::class, 'createArticle']);
        $r->post('/admin/beitraege/sammelaktion', [self::class, 'bulkAction']);
        $r->get('/admin/beitraege/{id}', [self::class, 'editArticle']);
        $r->post('/admin/beitraege/{id}', [self::class, 'saveArticle']);
        $r->post('/admin/beitraege/{id}/aktion', [self::class, 'articleAction']);
        $r->get('/admin/beitraege/{id}/versionen/{rev}', [self::class, 'showRevision']);
        $r->post('/admin/beitraege/{id}/versionen/{rev}/wiederherstellen', [self::class, 'restoreRevision']);
        $r->post('/admin/vorschau', [self::class, 'preview']);
        $r->get('/admin/kategorien', [self::class, 'categories']);
        $r->post('/admin/kategorien', [self::class, 'saveCategory']);
        $r->post('/admin/kategorien/{id}/loeschen', [self::class, 'deleteCategory']);
        $r->get('/admin/schlagworte', [self::class, 'tags']);
        $r->post('/admin/schlagworte/{id}', [self::class, 'renameTag']);
        $r->post('/admin/schlagworte/{id}/loeschen', [self::class, 'deleteTag']);
        $r->get('/admin/bausteine', [self::class, 'snippets']);
        $r->get('/admin/bausteine/{id}', [self::class, 'editSnippet']);
        $r->post('/admin/bausteine', [self::class, 'saveSnippet']);
        $r->post('/admin/bausteine/{id}/loeschen', [self::class, 'deleteSnippet']);
        $r->get('/admin/bilder', [self::class, 'media']);
        $r->post('/admin/bilder', [self::class, 'uploadMedia']);
        $r->get('/admin/kommentare', [self::class, 'comments']);
        $r->post('/admin/kommentare/{id}', [self::class, 'commentAction']);
        AdminSystemController::routes($r);
    }

    public static function dashboard(Request $r): void
    {
        Auth::requireStaff();
        View::show('admin/dashboard', [
            'title' => 'Übersicht',
            'drafts' => Db::all("SELECT * FROM articles WHERE status = 'draft' OR draft_json IS NOT NULL ORDER BY COALESCE(draft_at, updated_at) DESC LIMIT 20"),
            'due' => array_slice(Articles::reviewDue(), 0, 20),
            'pendingComments' => (int)Db::value("SELECT COUNT(*) FROM comments WHERE status = 'pending'"),
            'stats' => [
                'published' => (int)Db::value("SELECT COUNT(*) FROM articles WHERE status = 'published'"),
                'views' => (int)Db::value("SELECT COALESCE(SUM(views),0) FROM articles"),
                'views30' => (int)Db::value('SELECT COALESCE(SUM(views),0) FROM article_views_daily WHERE day > DATE_SUB(CURDATE(), INTERVAL 30 DAY)'),
                'categories' => count(Categories::all()),
            ],
            'top' => Db::all("SELECT a.id, a.title, a.slug, SUM(v.views) AS n FROM article_views_daily v JOIN articles a ON a.id = v.article_id
                              WHERE v.day > DATE_SUB(CURDATE(), INTERVAL 30 DAY) GROUP BY a.id, a.title, a.slug ORDER BY n DESC LIMIT 10"),
        ], 'admin/layout');
    }

    public static function articles(Request $r): void
    {
        Auth::requireStaff();
        $status = $r->query('status');
        $q = $r->query('q');
        $cat = (int)$r->query('kategorie');
        $where = ['1 = 1'];
        $p = [];
        if ($status === 'entwurf') {
            $where[] = "(a.status = 'draft' OR a.draft_json IS NOT NULL)";
        } elseif (in_array($status, ['published', 'archived'], true)) {
            $where[] = 'a.status = :s';
            $p['s'] = $status;
        } elseif ($status === 'pruefen') {
            $ids = array_column(Articles::reviewDue(), 'id');
            $where[] = $ids === [] ? '0 = 1' : 'a.id IN (' . implode(',', array_map('intval', $ids)) . ')';
        } else {
            $where[] = "a.status <> 'archived'";
        }
        if ($q !== '') {
            $where[] = '(a.title LIKE :q OR a.body LIKE :q2)';
            $p['q'] = '%' . $q . '%';
            $p['q2'] = '%' . $q . '%';
        }
        if ($cat > 0) {
            $where[] = 'a.id IN (SELECT article_id FROM article_categories WHERE category_id = :c)';
            $p['c'] = $cat;
        }
        $rows = Db::all('SELECT a.* FROM articles a WHERE ' . implode(' AND ', $where) . ' ORDER BY a.updated_at DESC LIMIT 500', $p);
        View::show('admin/articles', ['title' => 'Beiträge', 'rows' => $rows, 'status' => $status, 'q' => $q, 'cat' => $cat, 'cats' => Categories::flat()], 'admin/layout');
    }

    public static function newArticle(Request $r): void
    {
        Auth::requireStaff();
        $cat = (int)$r->query('kategorie');
        View::show('admin/article_edit', [
            'title' => 'Neuer Beitrag', 'article' => null,
            'w' => ['title' => old('title'), 'slug' => '', 'summary' => old('summary'), 'body' => old('body'), 'tags' => Tags::normalize(old('tags')),
                    'categories' => $cat > 0 ? [$cat] : [], 'ai_revised' => false],
            'cats' => Categories::flat(), 'snippets' => Snippets::all(),
        ], 'admin/layout');
    }

    private static function formData(Request $r): array
    {
        return [
            'title' => $r->input('title'),
            'slug' => $r->input('slug'),
            'summary' => $r->input('summary'),
            'body' => (string)($_POST['body'] ?? ''),
            'tags' => $r->input('tags'),
            'categories' => $r->inputList('categories'),
            'ai_revised' => $r->input('ai_revised') === '1',
        ];
    }

    public static function createArticle(Request $r): void
    {
        $u = Auth::requireStaff();
        $id = Articles::create(self::formData($r), 'ui', (int)$u['id']);
        if ($r->input('action') === 'publish') {
            Articles::publish($id, (int)$u['id']);
            Session::flash('ok', 'Beitrag veröffentlicht.');
        } else {
            Session::flash('ok', 'Entwurf gespeichert.');
        }
        throw new Redirect('/admin/beitraege/' . $id);
    }

    public static function editArticle(Request $r): void
    {
        Auth::requireStaff();
        $a = Articles::find((int)$r->params['id']) ?? throw new HttpException(404, 'Den Beitrag gibt es nicht.');
        $w = Articles::working($a);
        $html = Markdown::toHtml((string)$w['body'], true);
        View::show('admin/article_edit', [
            'title' => 'Beitrag bearbeiten', 'article' => $a, 'w' => $w, 'warnings' => Markdown::$warnings,
            'cats' => Categories::flat(), 'snippets' => Snippets::all(), 'previewHtml' => $html,
            'revisions' => Articles::revisions((int)$a['id']),
            'views' => Views::lastDays((int)$a['id']),
            'nextReview' => Articles::nextReview($a),
            'draftBy' => $a['draft_by'] ? (string)Db::value('SELECT name FROM users WHERE id = :u', ['u' => $a['draft_by']]) : '',
        ], 'admin/layout');
    }

    public static function saveArticle(Request $r): void
    {
        $u = Auth::requireStaff();
        $id = (int)$r->params['id'];
        Articles::saveDraft($id, self::formData($r), 'ui', (int)$u['id']);
        if ($r->input('action') === 'publish') {
            Articles::publish($id, (int)$u['id']);
            Session::flash('ok', 'Beitrag veröffentlicht.');
        } else {
            $a = Articles::find($id);
            Session::flash('ok', $a && $a['status'] === 'published' ? 'Änderungen als Entwurf gespeichert – noch nicht veröffentlicht.' : 'Entwurf gespeichert.');
        }
        throw new Redirect('/admin/beitraege/' . $id);
    }

    /** Mehrere Beiträge auf einmal veröffentlichen (Auswahl in der Liste). Fehler einzelner Beiträge brechen nicht ab. */
    public static function bulkAction(Request $r): void
    {
        $u = Auth::requireStaff();
        $ids = array_values(array_unique(array_filter(array_map('intval', $r->inputList('ids')))));
        $back = '/admin/beitraege' . ($r->input('back') !== '' && str_starts_with($r->input('back'), '?') ? $r->input('back') : '');
        if ($ids === [] || $r->input('do') !== 'publish') {
            Session::flash('error', 'Bitte mindestens einen Beitrag auswählen.');
            throw new Redirect($back);
        }
        $ok = 0;
        $fail = [];
        foreach ($ids as $id) {
            $a = Articles::find($id);
            if ($a === null) {
                continue;
            }
            if ($a['status'] === 'published' && $a['draft_json'] === null) {
                continue;
            }
            try {
                Articles::publish($id, (int)$u['id']);
                $ok++;
            } catch (\App\Core\ValidationError $e) {
                $fail[] = '«' . $a['title'] . '»: ' . $e->getMessage();
            }
        }
        if ($ok > 0) {
            Session::flash('ok', $ok . ' Beitrag/Beiträge veröffentlicht.');
        }
        if ($fail !== []) {
            Session::flash('error', count($fail) . ' nicht veröffentlicht – ' . implode(' ', array_slice($fail, 0, 5)) . (count($fail) > 5 ? ' …' : ''));
        }
        if ($ok === 0 && $fail === []) {
            Session::flash('ok', 'Nichts zu veröffentlichen.');
        }
        throw new Redirect($back);
    }

    /** Alte Version ansehen bzw. mit der aktuellen Fassung vergleichen (Änderungswunsch 19). */
    public static function showRevision(Request $r): void
    {
        Auth::requireStaff();
        $a = Articles::find((int)$r->params['id']) ?? throw new HttpException(404, 'Den Beitrag gibt es nicht.');
        $rev = Articles::revision((int)$a['id'], (int)$r->params['rev']) ?? throw new HttpException(404, 'Diese Version gibt es nicht.');
        $w = Articles::working($a);
        $compare = $r->query('vergleich') === '1';
        View::show('admin/article_revision', [
            'title' => 'Version ' . $rev['label'], 'article' => $a, 'rev' => $rev, 'w' => $w, 'compare' => $compare,
            'html' => $compare ? '' : Markdown::toHtml((string)$rev['body'], true),
            'diff' => $compare ? Diff::lines((string)$rev['body'], (string)$w['body']) : [],
            'latest' => Articles::version((int)$a['id']),
        ], 'admin/layout');
    }

    public static function restoreRevision(Request $r): void
    {
        $u = Auth::requireStaff();
        $id = (int)$r->params['id'];
        Articles::restoreRevision($id, (int)$r->params['rev'], (int)$u['id']);
        Session::flash('ok', 'Alte Version als Entwurf übernommen – prüfen und veröffentlichen.');
        throw new Redirect('/admin/beitraege/' . $id);
    }

    public static function articleAction(Request $r): void
    {
        $u = Auth::requireStaff();
        $id = (int)$r->params['id'];
        switch ($r->input('do')) {
            case 'publish':
                Articles::publish($id, (int)$u['id']);
                Session::flash('ok', 'Beitrag veröffentlicht.');
                break;
            case 'discard':
                Articles::discardDraft($id);
                Session::flash('ok', 'Entwurf verworfen.');
                break;
            case 'archive':
                Articles::setStatus($id, 'archived');
                Session::flash('ok', 'Beitrag archiviert (nicht mehr öffentlich).');
                break;
            case 'restore':
                Articles::setStatus($id, 'published');
                Session::flash('ok', 'Beitrag wieder veröffentlicht.');
                break;
            case 'reviewed':
                Articles::markReviewed($id, $r->input('note'));
                Session::flash('ok', 'Prüfung festgehalten.');
                break;
            case 'delete':
                Auth::requireAdmin();
                Articles::delete($id);
                Session::flash('ok', 'Beitrag gelöscht.');
                throw new Redirect('/admin/beitraege');
            default:
                throw new ValidationError('Unbekannte Aktion.');
        }
        throw new Redirect('/admin/beitraege/' . $id);
    }

    public static function preview(Request $r): void
    {
        Auth::requireStaff();
        $html = Markdown::toHtml((string)($_POST['body'] ?? ''), true);
        View::json(['html' => $html, 'warnings' => Markdown::$warnings]);
    }

    public static function categories(Request $r): void
    {
        Auth::requireStaff();
        $edit = (int)$r->query('bearbeiten');
        View::show('admin/categories', [
            'title' => 'Kategorien', 'flat' => Categories::flat(), 'edit' => $edit > 0 ? Categories::find($edit) : null,
            'direct' => array_column(Db::all('SELECT category_id, COUNT(*) AS n FROM article_categories GROUP BY category_id'), 'n', 'category_id'),
        ], 'admin/layout');
    }

    public static function saveCategory(Request $r): void
    {
        Auth::requireStaff();
        $id = (int)$r->input('id') ?: null;
        $d = $_POST;
        $old = $id !== null ? Categories::find($id) : null;
        $d['image_id'] = $old['image_id'] ?? null;
        if (!empty($_FILES['image']['name'])) {
            $d['image_id'] = (int)Media::storeUpload($_FILES['image'])['id'];
            $d['look'] = 'image';
        }
        Categories::save($id, $d);
        Session::flash('ok', $id ? 'Kategorie gespeichert.' : 'Kategorie angelegt.');
        throw new Redirect('/admin/kategorien');
    }

    public static function deleteCategory(Request $r): void
    {
        Auth::requireStaff();
        Categories::delete((int)$r->params['id']);
        Session::flash('ok', 'Kategorie gelöscht.');
        throw new Redirect('/admin/kategorien');
    }

    public static function snippets(Request $r): void
    {
        Auth::requireStaff();
        $rows = Snippets::all();
        foreach ($rows as &$s) {
            $s['used'] = count(Snippets::usedBy((string)$s['skey']));
        }
        View::show('admin/snippets', ['title' => 'Bausteine', 'rows' => $rows], 'admin/layout');
    }

    public static function editSnippet(Request $r): void
    {
        Auth::requireStaff();
        $id = $r->params['id'];
        $s = $id === 'neu' ? null : (Snippets::find((int)$id) ?? throw new HttpException(404, 'Den Baustein gibt es nicht.'));
        View::show('admin/snippet_edit', [
            'title' => $s ? 'Baustein bearbeiten' : 'Neuer Baustein', 'snippet' => $s,
            'used' => $s ? Snippets::usedBy((string)$s['skey']) : [],
        ], 'admin/layout');
    }

    public static function saveSnippet(Request $r): void
    {
        Auth::requireStaff();
        $id = (int)$r->input('id') ?: null;
        $id = Snippets::save($id, ['skey' => $r->input('skey'), 'title' => $r->input('title'), 'body' => (string)($_POST['body'] ?? '')]);
        Session::flash('ok', 'Baustein gespeichert. Änderungen erscheinen sofort in allen Beiträgen, die ihn einbinden.');
        throw new Redirect('/admin/bausteine/' . $id);
    }

    public static function tags(Request $r): void
    {
        Auth::requireStaff();
        View::show('admin/tags', ['title' => 'Schlagworte', 'tags' => Tags::all()], 'admin/layout');
    }

    public static function renameTag(Request $r): void
    {
        Auth::requireStaff();
        $res = Tags::rename((int)$r->params['id'], $r->input('name'));
        Session::flash('ok', $res === 'merged' ? 'Schlagworte zusammengeführt.' : 'Schlagwort umbenannt.');
        throw new Redirect('/admin/schlagworte');
    }

    public static function deleteTag(Request $r): void
    {
        Auth::requireStaff();
        Tags::delete((int)$r->params['id']);
        Session::flash('ok', 'Schlagwort aus allen Beiträgen entfernt.');
        throw new Redirect('/admin/schlagworte');
    }

    public static function deleteSnippet(Request $r): void
    {
        Auth::requireStaff();
        Snippets::delete((int)$r->params['id']);
        Session::flash('ok', 'Baustein gelöscht.');
        throw new Redirect('/admin/bausteine');
    }

    public static function media(Request $r): void
    {
        Auth::requireStaff();
        View::show('admin/media', ['title' => 'Bilder', 'rows' => Media::recent(120)], 'admin/layout');
    }

    public static function uploadMedia(Request $r): void
    {
        Auth::requireStaff();
        $ajax = $r->header('X-Requested-With') === 'fetch';
        try {
            $m = Media::storeUpload($_FILES['file'] ?? []);
        } catch (ValidationError $e) {
            if ($ajax) {
                View::json(['error' => $e->getMessage()], 422);
                return;
            }
            throw $e;
        }
        if ($ajax) {
            View::json(['url' => $m['url'], 'markdown' => '![' . pathinfo((string)$m['original_name'], PATHINFO_FILENAME) . '](' . $m['url'] . ')']);
            return;
        }
        Session::flash('ok', 'Bild hochgeladen.');
        throw new Redirect('/admin/bilder');
    }

    public static function comments(Request $r): void
    {
        Auth::requireStaff();
        $status = $r->query('status', 'pending');
        if (!in_array($status, ['pending', 'approved', 'rejected', 'unverified'], true)) {
            $status = 'pending';
        }
        View::show('admin/comments', [
            'title' => 'Kommentare', 'status' => $status,
            'rows' => Db::all('SELECT c.*, a.title, a.slug FROM comments c JOIN articles a ON a.id = c.article_id WHERE c.status = :s ORDER BY c.created_at DESC LIMIT 300', ['s' => $status]),
            'counts' => array_column(Db::all('SELECT status, COUNT(*) AS n FROM comments GROUP BY status'), 'n', 'status'),
        ], 'admin/layout');
    }

    public static function commentAction(Request $r): void
    {
        Auth::requireStaff();
        $id = (int)$r->params['id'];
        $do = $r->input('do');
        if ($do === 'delete') {
            Comments::delete($id);
        } else {
            Comments::setStatus($id, $do);
        }
        Session::flash('ok', 'Erledigt.');
        throw new Redirect('/admin/kommentare?status=' . rawurlencode($r->input('from', 'pending')));
    }
}
