<?php

// ══════════════════════════════════════════════════════════════════════════════
// dev/router.php — router for PHP's built-in server, for local development.
//   Applies the same rules as .htaccess (Apache). Not used in production.
//
//   php -S localhost:8000 dev/router.php
//   → open http://localhost:8000/
// ══════════════════════════════════════════════════════════════════════════════

declare(strict_types=1);

$root = dirname(__DIR__);
$path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

// Never serve internal folders or secret files (same as .htaccess)
if (preg_match('#^/(vendor|web|demo|examples|docs|dev|node_modules|_site|\.git)(/|$)#', $path)
    || preg_match('#^/server/(src|storage|tests)(/|$)#', $path)) {
    http_response_code(403);
    echo 'Forbidden';
    return true;
}

$public = $root . '/server/public';
$file = $public . $path;
if ($path !== '/' && is_file($file)) {
    // UI files (JS, CSS), with the headers WebContainers need
    header('Cross-Origin-Opener-Policy: same-origin');
    header('Cross-Origin-Embedder-Policy: credentialless');
    $types = ['js' => 'text/javascript', 'css' => 'text/css', 'svg' => 'image/svg+xml', 'png' => 'image/png', 'ico' => 'image/x-icon', 'woff2' => 'font/woff2'];
    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    header('Content-Type: ' . ($types[$ext] ?? (mime_content_type($file) ?: 'application/octet-stream')));
    readfile($file);
    return true;
}

$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = $public . '/index.php';
require $public . '/index.php';
return true;
