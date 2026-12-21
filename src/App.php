<?php
declare(strict_types=1);

namespace App;

use App\Controller\AccountController;
use App\Controller\AdminController;
use App\Controller\ApiController;
use App\Controller\AuthController;
use App\Controller\FrontController;
use App\Controller\InstallController;
use App\Core\Auth;
use App\Core\Config;
use App\Core\HttpException;
use App\Core\Redirect;
use App\Core\Request;
use App\Core\Router;
use App\Core\Session;
use App\Core\ValidationError;
use App\Core\View;
use App\Domain\Redirects;

final class App
{
    public static function handle(): void
    {
        $r = new Request();
        self::securityHeaders($r);
        $isApi = str_starts_with($r->path, '/api/');
        try {
            if (!Config::installed()) {
                Session::start($r->isSecure());
                Session::rotateOld();
                $router = new Router();
                InstallController::routes($router);
                if (!str_starts_with($r->path, '/install')) {
                    throw new Redirect('/install');
                }
                $router->dispatch($r);
                return;
            }
            if ($isApi) {
                $router = new Router();
                ApiController::routes($router);
                $router->dispatch($r);
                return;
            }
            Session::start($r->isSecure());
            Session::rotateOld();
            Auth::resumeStaff();
            if ($r->method === 'POST') {
                Session::checkCsrf($r);
            }
            $router = new Router();
            FrontController::routes($router);
            AccountController::routes($router);
            AuthController::routes($router);
            AdminController::routes($router);
            InstallController::routes($router);
            try {
                $router->dispatch($r);
            } catch (HttpException $e) {
                if ($e->status === 404 && $r->method === 'GET' && ($to = Redirects::lookup($r->path)) !== null) {
                    View::redirect($to, 301);
                    return;
                }
                throw $e;
            }
        } catch (Redirect $e) {
            View::redirect($e->to);
        } catch (ValidationError $e) {
            if ($isApi) {
                View::json(['error' => $e->getMessage()], 422);
                return;
            }
            Session::flash('error', $e->getMessage());
            Session::keepOld($_POST);
            View::redirect(self::back($r));
        } catch (HttpException $e) {
            if ($isApi) {
                View::json(['error' => $e->getMessage()], $e->status);
                return;
            }
            View::show('error', ['status' => $e->status, 'message' => $e->getMessage(), 'title' => 'Fehler ' . $e->status], 'layout', $e->status);
        } catch (\Throwable $e) {
            error_log('ursus-kb: ' . $e::class . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
            if ($isApi) {
                View::json(['error' => 'Interner Fehler'], 500);
                return;
            }
            $msg = Config::get('debug') ? $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')' : 'Es ist ein unerwarteter Fehler aufgetreten.';
            http_response_code(500);
            try {
                View::show('error', ['status' => 500, 'message' => $msg, 'title' => 'Fehler'], 'layout', 500);
            } catch (\Throwable) {
                echo e($msg);
            }
        }
    }

    /** Rücksprung nach einem Fehler: Feld «back» oder Referer derselben Seite, sonst Start. */
    private static function back(Request $r): string
    {
        $back = $r->input('back');
        if ($back !== '' && str_starts_with($back, '/') && !str_starts_with($back, '//')) {
            return $back;
        }
        $ref = (string)($_SERVER['HTTP_REFERER'] ?? '');
        if ($ref !== '' && parse_url($ref, PHP_URL_HOST) === parse_url($r->origin(), PHP_URL_HOST)) {
            return $ref;
        }
        return '/';
    }

    private static function securityHeaders(Request $r): void
    {
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('X-Frame-Options: DENY');
        // draw.io (Änderungswunsch 16) nur im Backend einbettbar
        $frame = str_starts_with($r->path, "/admin") ? 'https://embed.diagrams.net' : "'none'";
        header("Content-Security-Policy: default-src 'self'; img-src 'self' data: https:; style-src 'self'; script-src 'self'; "
            . "frame-src " . $frame . "; object-src 'none'; base-uri 'self'; frame-ancestors 'none'; form-action 'self'");
        header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
        if ($r->isSecure()) {
            header('Strict-Transport-Security: max-age=31536000');
        }
    }
}
