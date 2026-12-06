<?php
declare(strict_types=1);

$relPath = (string)($_GET['f'] ?? '');
if (
    $relPath === ''
    || str_contains($relPath, "\0")
    || str_contains($relPath, '..')
    || preg_match('#^modules/([A-Za-z0-9._-]+)/web/assets/(css|js|img|fonts)/([A-Za-z0-9._/-]+\.(css|js|svg|png|jpe?g|webp|gif|woff2?|ttf))$#D', $relPath, $matches) !== 1
) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Invalid asset path';
    exit;
}

$modulesRoot = realpath(dirname(__DIR__) . '/modules');
if ($modulesRoot === false) {
    http_response_code(404);
    exit;
}

$fullPath = realpath(dirname(__DIR__) . '/' . $relPath);
if ($fullPath === false || !is_file($fullPath) || !str_starts_with($fullPath, $modulesRoot . DIRECTORY_SEPARATOR)) {
    http_response_code(404);
    exit;
}

$ext = strtolower($matches[4]);
$mimeMap = [
    'css' => 'text/css; charset=utf-8',
    'js' => 'application/javascript; charset=utf-8',
    'svg' => 'image/svg+xml',
    'png' => 'image/png',
    'jpg' => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'webp' => 'image/webp',
    'gif' => 'image/gif',
    'woff' => 'font/woff',
    'woff2' => 'font/woff2',
    'ttf' => 'font/ttf',
];

header('Content-Type: ' . ($mimeMap[$ext] ?? 'application/octet-stream'));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: public, max-age=86400');
header('Content-Length: ' . (string)filesize($fullPath));
readfile($fullPath);
