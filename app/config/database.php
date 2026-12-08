<?php
// config/database.php
ini_set('display_errors', '0');
ini_set('log_errors', '1');
set_exception_handler(static function (Throwable $error): void {
    error_log('Unhandled application exception: ' . $error);
    if (headers_sent()) {
        return;
    }

    http_response_code(500);
    $requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    if (str_starts_with($requestPath, '/api/')) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(
            ['error' => 'An unexpected error occurred. Please try again later.'],
            JSON_UNESCAPED_UNICODE
        );
        return;
    }

    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="en"><meta charset="utf-8">'
        . '<title>Request failed</title><main><h1>Unable to complete the request</h1>'
        . '<p>An unexpected error occurred. Please try again later.</p></main></html>';
});

$envFile = dirname(__DIR__, 2) . '/.env';
if (is_file($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') {
            continue;
        }
        if (!str_contains($line, '=')) {
            throw new RuntimeException('Invalid line in .env configuration.');
        }

        [$name, $value] = explode('=', $line, 2);
        $name = trim($name);
        $value = trim($value);
        if (!preg_match('/\A[A-Z][A-Z0-9_]*\z/', $name)) {
            throw new RuntimeException('Invalid variable name in .env configuration.');
        }
        if (strlen($value) >= 2 && (($value[0] === '"' && substr($value, -1) === '"') || ($value[0] === "'" && substr($value, -1) === "'"))) {
            $value = substr($value, 1, -1);
        }

        if (getenv($name) === false) {
            putenv("$name=$value");
            $_ENV[$name] = $value;
            $_SERVER[$name] = $value;
        }
    }
}

define('DB_HOST', getenv('DB_HOST') !== false ? getenv('DB_HOST') : 'localhost');
define('DB_USER', getenv('DB_USER') !== false ? getenv('DB_USER') : 'root');
define('DB_PASS', getenv('DB_PASS') !== false ? getenv('DB_PASS') : '');
define('DB_NAME', getenv('DB_NAME') !== false ? getenv('DB_NAME') : 'ecommerce_ai');
define('GEMINI_API_KEY', getenv('GEMINI_API_KEY') !== false ? getenv('GEMINI_API_KEY') : '');
define('STRIPE_SECRET_KEY', getenv('STRIPE_SECRET_KEY') !== false ? getenv('STRIPE_SECRET_KEY') : '');
define('APP_BASE_URL', rtrim(getenv('APP_BASE_URL') !== false ? getenv('APP_BASE_URL') : '', '/'));
define('APP_ENV', getenv('APP_ENV') !== false ? getenv('APP_ENV') : 'production');

function userFacingError(Throwable $error, string $context, array $expectedMessages, string $fallback): string {
    if (!($error instanceof PDOException) && in_array($error->getMessage(), $expectedMessages, true)) {
        return $error->getMessage();
    }

    error_log($context . ': ' . $error);
    return $fallback;
}

function csrfToken() {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrf() {
    $sessionToken = $_SESSION['csrf_token'] ?? '';
    $requestToken = $_POST['csrf_token'] ?? '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && (empty($sessionToken) || empty($requestToken) || !hash_equals($sessionToken, $requestToken))) {
        http_response_code(403);
        exit('Your session expired or this request could not be verified. Reload the page and try again.');
    }
}

function productImageUrl($image, $productId = 0) {
    $external = [
        1 => 'https://images.unsplash.com/photo-1511707171634-5f897ff02aa9?w=900&q=85',
        2 => 'https://images.unsplash.com/photo-1592750475338-74b7b21085ab?w=900&q=85',
        3 => 'https://images.unsplash.com/photo-1544117519-31a4b719223d?w=900&q=85',
        4 => 'https://images.unsplash.com/photo-1505740420928-5e560c06d30e?w=900&q=85',
        5 => 'https://images.unsplash.com/photo-1496181133206-80ce9b88a853?w=900&q=85',
        6 => 'https://images.unsplash.com/photo-1544244015-0df4b3ffc6b0?w=900&q=85',
        7 => 'https://images.unsplash.com/photo-1516035069371-29a1b244cc32?w=900&q=85',
        8 => 'https://images.unsplash.com/photo-1606220945770-b5b6c2c55bf1?w=900&q=85'
    ];
    return $external[$productId] ?? $image ?? 'https://images.unsplash.com/photo-1523275335684-37898b6baf30?w=900&q=85';
}

function productImageFallback($image, $productId = 0) {
    $documentRoot = $_SERVER['DOCUMENT_ROOT'] ?? dirname(__DIR__, 2) . '/public';
    $uploadPath = rtrim($documentRoot, DIRECTORY_SEPARATOR)
        . DIRECTORY_SEPARATOR . 'assets'
        . DIRECTORY_SEPARATOR . 'uploads'
        . DIRECTORY_SEPARATOR;
    if ($image && is_file($uploadPath . basename($image))) {
        return 'assets/uploads/' . rawurlencode(basename($image));
    }
    $fallbacks = [1 => 'galaxy.jpg', 2 => 'iphone.jpg', 3 => 'watch.jpg', 4 => 'headphone.jpg', 5 => 'laptop.jpg', 6 => 'tablet.jpg', 7 => 'camera.jpg', 8 => 'airpods.jpg'];
    return 'assets/uploads/' . ($fallbacks[$productId] ?? 'galaxy.jpg');
}

function getConnection() {
    try {
        $pdo = new PDO(
            "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
            DB_USER,
            DB_PASS,
            [PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4"]
        );
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        return $pdo;
    } catch (PDOException $e) {
        error_log('Database connection failed: ' . $e->getMessage());
        http_response_code(500);
        exit('Unable to connect to the database. Please try again later.');
    }
}