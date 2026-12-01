<?php

/**
 * Front controller for end-to-end tests (php -S ... tests/e2e/router.php).
 * Same as public/index.php, but GitHub and Claude are replaced with local fakes.
 */

declare(strict_types=1);

use EasyDev\App;
use EasyDev\Auth\Session;
use EasyDev\Http\Request;
use EasyDev\Kernel;
use EasyDev\Support\Config;
use EasyDev\Tests\Support\FakeAppClient;
use EasyDev\Tests\Support\FakePullRequests;
use EasyDev\Tests\Support\FakeRepoService;
use EasyDev\Tests\Support\ScriptedGateway;

$root = dirname(__DIR__, 2);
require dirname($root) . '/vendor/autoload.php';
require_once $root . '/tests/Support/FakeGitHub.php';

$public = $root . '/public';
$file = $public . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($_SERVER['REQUEST_URI'] !== '/' && is_file($file)) {
    Kernel::securityHeaders();
    return false;
}

final class E2eApp extends App
{
    public function github(): \EasyDev\GitHub\AppClient
    {
        return new FakeAppClient();
    }

    public function repos(): \EasyDev\GitHub\RepoService
    {
        return new FakeRepoService((string) (getenv('E2E_REPO_DIR') ?: dirname(__DIR__, 3) . '/examples/web-app'));
    }

    public function pullRequests(): \EasyDev\GitHub\PullRequests
    {
        return new FakePullRequests();
    }

    public function gateway(): \EasyDev\Claude\ModelGateway
    {
        return new ScriptedGateway();
    }
}

Kernel::securityHeaders();
Session::start();
$app = new E2eApp(Config::load());
(new Kernel($app, $public . '/app/index.html'))->handle(Request::fromGlobals())->send();
