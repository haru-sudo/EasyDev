<?php

declare(strict_types=1);

use EasyDev\App;
use EasyDev\Auth\Session;
use EasyDev\Http\Request;
use EasyDev\Kernel;
use EasyDev\Support\Config;

$autoload = dirname(__DIR__, 2) . '/vendor/autoload.php';
if (!is_file($autoload)) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo "vendor/ is missing. Run `composer install --no-dev` in the EasyDev folder.\n";
    echo "vendor/ が見つかりません。EasyDev のフォルダーで `composer install --no-dev` を実行してください。\n";
    exit;
}
require $autoload;

Kernel::securityHeaders();
Session::start();
$app = new App(Config::load());
$kernel = new Kernel($app, __DIR__ . '/app/index.html');
$kernel->handle(Request::fromGlobals())->send();
