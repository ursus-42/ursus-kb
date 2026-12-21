<?php
declare(strict_types=1);

namespace App\Controller;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Db;
use App\Core\Redirect;
use App\Core\Request;
use App\Core\Router;
use App\Core\Session;
use App\Core\ValidationError;
use App\Core\View;
use App\Domain\EmailCodes;
use App\Domain\Users;

/** Kundenkonten: Registrierung und Anmeldung mit Code per Mail (ohne Passwort). */
final class AccountController
{
    public static function routes(Router $r): void
    {
        $r->get('/konto', [self::class, 'show']);
        $r->post('/konto/code', [self::class, 'sendCode']);
        $r->post('/konto/bestaetigen', [self::class, 'confirm']);
        $r->post('/konto/abmelden', [self::class, 'logout']);
        $r->post('/konto/name', [self::class, 'rename']);
        $r->post('/konto/loeschen', [self::class, 'delete']);
    }

    public static function show(Request $r): void
    {
        $u = Auth::user();
        if ($u !== null && $u['role'] !== 'customer') {
            throw new Redirect('/admin');
        }
        View::show('front/account', [
            'title' => $u ? 'Mein Konto' : 'Anmelden oder registrieren',
            'user' => $u,
            'pending' => $_SESSION['account_code'] ?? null,
            'robots' => 'noindex',
            'comments' => $u ? Db::all('SELECT c.*, a.title, a.slug FROM comments c JOIN articles a ON a.id = c.article_id WHERE c.user_id = :u ORDER BY c.created_at DESC', ['u' => $u['id']]) : [],
        ]);
    }

    public static function sendCode(Request $r): void
    {
        $email = mb_strtolower($r->input('email'));
        $name = $r->input('name');
        $existing = Users::byEmail($email);
        if ($existing !== null && $existing['role'] !== 'customer') {
            throw new ValidationError('Für Konten der Redaktion bitte die Anmeldung unter /admin verwenden.');
        }
        if ($existing === null && $name === '') {
            throw new ValidationError('Für ein neues Konto bitte auch Ihren Namen angeben.');
        }
        $id = EmailCodes::issue($email, $existing ? 'login' : 'register');
        $_SESSION['account_code'] = ['id' => $id, 'email' => $email, 'name' => $name, 'purpose' => $existing ? 'login' : 'register',
            'remember' => $r->input('remember') === '1'];
        Session::flash('ok', 'Wir haben Ihnen einen Code an ' . $email . ' geschickt.');
        throw new Redirect('/konto');
    }

    public static function confirm(Request $r): void
    {
        $st = $_SESSION['account_code'] ?? null;
        if (!is_array($st)) {
            throw new ValidationError('Bitte fordern Sie zuerst einen Code an.');
        }
        EmailCodes::verify((int)$st['id'], (string)$st['purpose'], $r->input('code'));
        unset($_SESSION['account_code']);
        $u = Users::customer((string)$st['name'], (string)$st['email']);
        Auth::loginAs($u, (bool)$st['remember']);
        Session::flash('ok', $st['purpose'] === 'register' ? 'Willkommen! Ihr Konto ist angelegt.' : 'Sie sind angemeldet.');
        throw new Redirect('/konto');
    }

    public static function rename(Request $r): void
    {
        $u = Auth::user();
        if ($u === null || $u['role'] !== 'customer') {
            throw new Redirect('/konto');
        }
        $name = $r->input('name');
        if ($name === '' || mb_strlen($name) > 120) {
            throw new ValidationError('Bitte einen Namen angeben.');
        }
        Db::run('UPDATE users SET name = :n WHERE id = :id', ['n' => $name, 'id' => $u['id']]);
        Session::flash('ok', 'Gespeichert.');
        throw new Redirect('/konto');
    }

    /** Konto samt eigenen Kommentaren löschen (Änderungswunsch 22). */
    public static function delete(Request $r): void
    {
        $u = Auth::user();
        if ($u === null || $u['role'] !== 'customer') {
            throw new Redirect('/konto');
        }
        if ($r->input('confirm') !== '1') {
            throw new ValidationError('Bitte bestätigen Sie, dass Konto und Kommentare gelöscht werden sollen.');
        }
        Db::tx(static function () use ($u): void {
            Db::run('DELETE FROM comments WHERE user_id = :u OR email = :e', ['u' => $u['id'], 'e' => $u['email']]);
            Db::run('DELETE FROM email_codes WHERE email = :e', ['e' => $u['email']]);
            Db::run('DELETE FROM users WHERE id = :u AND role = \'customer\'', ['u' => $u['id']]);
            Audit::log('account_delete', 'user:' . $u['id'], 'Konto selbst gelöscht');
        });
        Auth::logout();
        Session::flash('ok', 'Ihr Konto und Ihre Kommentare wurden gelöscht.');
        throw new Redirect('/');
    }

    public static function logout(Request $r): void
    {
        Auth::logout();
        Session::flash('ok', 'Sie sind abgemeldet.');
        throw new Redirect('/');
    }
}
