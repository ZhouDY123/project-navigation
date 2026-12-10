<?php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$decodedPath = rawurldecode($path);
if (preg_match('~(?:^|/)(?:\.data|data|\.git)(?:/|$)|\.(?:sqlite(?:-wal|-shm|-journal)?|ini|log)$~i', $decodedPath)
    || in_array(strtolower($decodedPath), ['/config.php', '/db.php', '/auth.php'], true)) {
    http_response_code(404);
    return true;
}
$file = __DIR__ . $path;
if ($path !== '/' && is_file($file)) return false;
require __DIR__ . '/index.php';

