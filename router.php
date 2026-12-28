<?php

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/';
$path = preg_replace('#^/index\.php#', '', $path) ?: '/';
if ($path === '/mobile-demo' || $path === '/mobile-demo/') {
    $path = '/mobile-demo.html';
}
$file = __DIR__ . $path;

if ($path !== '/' && is_file($file)) {
    $types = ['css' => 'text/css', 'html' => 'text/html; charset=UTF-8', 'js' => 'application/javascript; charset=UTF-8',
        'woff2' => 'font/woff2', 'txt' => 'text/plain; charset=UTF-8', 'jpg' => 'image/jpeg'];
    $extension = pathinfo($file, PATHINFO_EXTENSION);
    header('Content-Type: ' . ($types[$extension] ?? 'application/octet-stream'));
    if (in_array($extension, ['woff2', 'jpg'], true)) header('Cache-Control: public, max-age=86400');
    readfile($file);
    exit;
}

require __DIR__ . '/index.php';

