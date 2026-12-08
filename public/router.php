<?php
$requestPath = rawurldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
$publicRoot = realpath(__DIR__);
$resolvedPath = realpath($publicRoot . $requestPath);
$projectRoot = dirname(__DIR__);
$protectedPaths = [
    realpath($projectRoot . '/.env'),
    realpath($projectRoot . '/database.sql'),
];

if (
    $resolvedPath === false
    || ($resolvedPath !== $publicRoot && !str_starts_with($resolvedPath, $publicRoot . DIRECTORY_SEPARATOR))
    || $resolvedPath === __FILE__
    || in_array($resolvedPath, $protectedPaths, true)
) {
    http_response_code(404);
    exit;
}

return false;
