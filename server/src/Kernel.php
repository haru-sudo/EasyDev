<?php

declare(strict_types=1);

namespace EasyDev;

use EasyDev\Auth\Session;
use EasyDev\Controllers\AdminController;
use EasyDev\Controllers\AppRequestController;
use EasyDev\Controllers\AuthController;
use EasyDev\Controllers\MeController;
use EasyDev\Controllers\SystemController;
use EasyDev\Controllers\TaskController;
use EasyDev\Controllers\WebhookController;
use EasyDev\Http\HttpException;
use EasyDev\Http\Request;
use EasyDev\Http\Response;
use EasyDev\Http\Router;

final class Kernel
{
    private Router $router;

    public function __construct(private App $app, private string $spaIndex)
    {
        $this->router = new Router();
        $this->routes();
    }

    private function routes(): void
    {
        $r = $this->router;
        $c = fn (string $cls, string $m) => fn (Request $req): Response => (new $cls($this->app))->$m($req);
        $noCsrf = ['csrf' => false];
        $noInstall = ['install' => false];

        $r->add('GET', '/api/bootstrap', $c(SystemController::class, 'bootstrap'), $noInstall);
        $r->add('POST', '/api/install', $c(SystemController::class, 'install'), $noInstall);

        $r->add('POST', '/api/auth/password', $c(AuthController::class, 'passwordLogin'));
        $r->add('POST', '/api/auth/logout', $c(AuthController::class, 'logout'));
        $r->add('GET', '/auth/{id}/start', $c(AuthController::class, 'start'));
        $r->add('GET', '/auth/{id}/callback', $c(AuthController::class, 'callback'));

        $r->add('PATCH', '/api/me', $c(MeController::class, 'update'));
        $r->add('POST', '/api/me/slack-link', $c(MeController::class, 'linkSlack'));
        $r->add('POST', '/api/me/test-notification', $c(MeController::class, 'testNotification'));

        $r->add('GET', '/api/repositories', $c(TaskController::class, 'repositories'));
        $r->add('GET', '/api/tasks', $c(TaskController::class, 'list'));
        $r->add('POST', '/api/tasks', $c(TaskController::class, 'create'));
        $r->add('GET', '/api/tasks/{id}', $c(TaskController::class, 'show'));
        $r->add('GET', '/api/tasks/{id}/archive', $c(TaskController::class, 'archive'));
        $r->add('PUT', '/api/tasks/{id}/files', $c(TaskController::class, 'saveFiles'));
        $r->add('POST', '/api/tasks/{id}/turn', $c(TaskController::class, 'turn'));
        $r->add('POST', '/api/tasks/{id}/media', $c(TaskController::class, 'uploadMedia'));
        $r->add('POST', '/api/tasks/{id}/submit', $c(TaskController::class, 'submit'));
        $r->add('POST', '/api/tasks/{id}/sync', $c(TaskController::class, 'sync'));
        $r->add('POST', '/api/tasks/{id}/close', $c(TaskController::class, 'close'));
        $r->add('POST', '/api/tasks/{id}/advance', $c(TaskController::class, 'advance'));
        $r->add('POST', '/api/tasks/{id}/auto-retry', $c(TaskController::class, 'retryAuto'));
        $r->add('GET', '/api/app-requests', $c(AppRequestController::class, 'list'));
        $r->add('POST', '/api/app-requests', $c(AppRequestController::class, 'create'));
        $r->add('GET', '/api/app-requests/{id}', $c(AppRequestController::class, 'show'));
        $r->add('GET', '/api/admin/app-requests', $c(AppRequestController::class, 'adminList'));
        $r->add('POST', '/api/admin/app-requests/{id}/reject', $c(AppRequestController::class, 'reject'));
        $r->add('POST', '/api/admin/app-requests/{id}/start', $c(AppRequestController::class, 'start'));
        $r->add('GET', '/media/{token}', $c(TaskController::class, 'media'));

        $r->add('GET', '/api/admin/settings', $c(AdminController::class, 'settings'));
        $r->add('PUT', '/api/admin/settings', $c(AdminController::class, 'updateSettings'));
        $r->add('POST', '/api/admin/claude/test', $c(AdminController::class, 'testClaude'));
        $r->add('GET', '/api/admin/providers', $c(AdminController::class, 'providers'));
        $r->add('POST', '/api/admin/providers', $c(AdminController::class, 'createProvider'));
        $r->add('PUT', '/api/admin/providers/{id}', $c(AdminController::class, 'updateProvider'));
        $r->add('DELETE', '/api/admin/providers/{id}', $c(AdminController::class, 'deleteProvider'));
        $r->add('GET', '/api/admin/users', $c(AdminController::class, 'users'));
        $r->add('PATCH', '/api/admin/users/{id}', $c(AdminController::class, 'updateUser'));
        $r->add('POST', '/api/admin/users/limit', $c(AdminController::class, 'bulkLimit'));
        $r->add('GET', '/api/admin/usage', $c(AdminController::class, 'usage'));
        $r->add('GET', '/api/admin/tasks', $c(AdminController::class, 'tasks'));
        $r->add('POST', '/api/admin/github/manifest', $c(AdminController::class, 'githubManifest'));
        $r->add('GET', '/github/manifest/callback', $c(AdminController::class, 'githubManifestCallback'));
        $r->add('GET', '/api/admin/github/installations', $c(AdminController::class, 'githubInstallations'));
        $r->add('GET', '/api/admin/repositories', $c(AdminController::class, 'repositories'));
        $r->add('POST', '/api/admin/repositories', $c(AdminController::class, 'addRepository'));
        $r->add('PATCH', '/api/admin/repositories/{id}', $c(AdminController::class, 'updateRepository'));
        $r->add('DELETE', '/api/admin/repositories/{id}', $c(AdminController::class, 'deleteRepository'));
        $r->add('POST', '/api/admin/repositories/{id}/sync-description', $c(AdminController::class, 'syncRepositoryDescription'));
        $r->add('GET', '/api/admin/slack/manifest', $c(AdminController::class, 'slackManifest'));
        $r->add('POST', '/api/admin/slack/test', $c(AdminController::class, 'slackTest'));

        $r->add('POST', '/api/github/webhook', $c(WebhookController::class, 'github'), $noCsrf);
    }

    public function handle(Request $req): Response
    {
        try {
            $match = $this->router->match($req);
            if ($match === null) {
                if (str_starts_with($req->path, '/api/')) {
                    throw HttpException::notFound('Unknown API endpoint');
                }
                return $this->spa();
            }
            [$handler, $opts] = $match;
            if (($opts['install'] ?? true) && !$this->app->installed()) {
                throw new HttpException(503, 'not_installed', 'EasyDev is not installed yet.');
            }
            if (!in_array($req->method, ['GET', 'HEAD'], true) && ($opts['csrf'] ?? true)) {
                $token = (string) $req->header('x-csrf-token');
                if ($token === '' || !hash_equals(Session::csrfToken(), $token)) {
                    throw new HttpException(419, 'csrf', 'Your session expired. Please reload the page.');
                }
            }
            return $handler($req);
        } catch (HttpException $e) {
            if (!str_starts_with($req->path, '/api/') && $e->status === 401) {
                return Response::redirect($this->app->baseUrl() . '/login');
            }
            return Response::error($e->errorCode, $e->getMessage(), $e->status);
        } catch (\Throwable $e) {
            error_log('[easydev] ' . $e::class . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
            $msg = getenv('EASYDEV_DEBUG') ? $e->getMessage() : 'Something went wrong on the server.';
            return Response::error('server_error', $msg, 500);
        }
    }

    private function spa(): Response
    {
        if (!is_file($this->spaIndex)) {
            return new Response(500, 'The web interface has not been built. Run "npm run build" in web/ (release zips include it).', ['Content-Type' => 'text/plain; charset=utf-8']);
        }
        $html = (string) file_get_contents($this->spaIndex);
        // Vite builds with base "./"; assets live in public/app/ and resolve against <base>.
        $html = str_replace(['"./assets/', "'./assets/"], ['"app/assets/', "'app/assets/"], $html);
        $base = Request::basePath();
        $html = str_replace('<head>', '<head><base href="' . htmlspecialchars($base . '/', ENT_QUOTES) . '"><script>window.__EASYDEV_BASE__=' . json_encode($base) . '</script>', $html);
        return new Response(200, $html, [
            'Content-Type' => 'text/html; charset=utf-8',
            'Cache-Control' => 'no-cache',
        ]);
    }

    public static function securityHeaders(): void
    {
        header('X-Content-Type-Options: nosniff');
        // Cross-origin requests must carry our origin: StackBlitz answers 404 to the
        // WebContainer start-up frame when it cannot see which site is asking.
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('X-Frame-Options: SAMEORIGIN');
        // Required by WebContainers (SharedArrayBuffer).
        header('Cross-Origin-Opener-Policy: same-origin');
        header('Cross-Origin-Embedder-Policy: credentialless');
    }
}
