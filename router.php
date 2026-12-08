<?php
$requestPath = rawurldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
$resolvedPath = realpath(__DIR__ . $requestPath);
$configPath = realpath(__DIR__ . '/config');
$databaseFile = realpath(__DIR__ . '/database.sql');

if (
    $resolvedPath === __FILE__
    || $resolvedPath === $databaseFile
    || ($configPath !== false && $resolvedPath !== false && str_starts_with($resolvedPath, $configPath . DIRECTORY_SEPARATOR))
) {
    http_response_code(404);
    exit;
}

return false;
