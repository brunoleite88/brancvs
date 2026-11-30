<?php

/**
 * Laravel - A PHP Framework For Web Artisans
 *
 * @package  Laravel
 * @author   Taylor Otwell <taylor@laravel.com>
 */

$uri = urldecode(
    parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH)
);

// This file allows us to emulate Apache's "mod_rewrite" functionality from the
// built-in PHP web server. This provides a convenient way to test a Laravel
// application without having installed a "real" web server software here.
if ($uri !== '/' && file_exists(__DIR__.'/public'.$uri)) {
    $filePath = __DIR__.'/public'.$uri;
    $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));

    if (in_array($ext, ['js', 'css', 'json', 'svg', 'html', 'ttf', 'woff', 'woff2']) &&
        isset($_SERVER['HTTP_ACCEPT_ENCODING']) && 
        strpos($_SERVER['HTTP_ACCEPT_ENCODING'], 'gzip') !== false &&
        is_file($filePath)) {

        $mimes = [
            'js' => 'application/javascript; charset=utf-8',
            'css' => 'text/css; charset=utf-8',
            'json' => 'application/json; charset=utf-8',
            'svg' => 'image/svg+xml',
            'html' => 'text/html; charset=utf-8',
            'woff' => 'font/woff',
            'woff2' => 'font/woff2',
            'ttf' => 'font/ttf'
        ];

        $content = file_get_contents($filePath);
        $compressed = gzencode($content, 5);
        header('Content-Type: ' . ($mimes[$ext] ?? 'application/octet-stream'));
        header('Content-Encoding: gzip');
        header('Content-Length: ' . strlen($compressed));
        header('Cache-Control: public, max-age=86400');
        header('Vary: Accept-Encoding');
        echo $compressed;
        return true;
    }

    return false;
}

require_once __DIR__.'/public/index.php';
