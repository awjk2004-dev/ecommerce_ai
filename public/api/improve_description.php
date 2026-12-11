<?php
// api/improve_description.php - Product description improvement API (signed-in users only)
require_once __DIR__ . '/../../app/config/session.php';
require_once __DIR__ . '/../../app/config/database.php';
require_once __DIR__ . '/../../app/services/gemini.php';

header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed.'], JSON_UNESCAPED_UNICODE);
    exit;
}
verifyCsrf();

if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Please sign in to use this feature.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$product_id = filter_var(
    $_POST['product_id'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

if ($product_id === false) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid product ID.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$conn = getConnection();
$stmt = $conn->prepare("SELECT description FROM products WHERE product_id = ?");
$stmt->execute([$product_id]);
$product = $stmt->fetch();

if (!$product) {
    http_response_code(404);
    echo json_encode(['error' => 'Product not found.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$cacheKey = $product_id . ':' . md5((string) $product['description']);
if (isset($_SESSION['ai_improved'][$cacheKey]) && is_string($_SESSION['ai_improved'][$cacheKey])) {
    echo json_encode(['description' => $_SESSION['ai_improved'][$cacheKey]], JSON_UNESCAPED_UNICODE);
    exit;
}

$rateKey = 'ai_improve:' . $_SESSION['user_id'];
if (rateLimitIsExceeded($rateKey, 20, 3600)) {
    http_response_code(429);
    echo json_encode(['error' => 'Description improvement is temporarily unavailable. Please try again later.'], JSON_UNESCAPED_UNICODE);
    exit;
}
rateLimitRecord($rateKey, 3600);

$improvedDescription = improveProductDescription((string) $product['description']);

if (isGeminiError($improvedDescription)) {
    http_response_code(503);
    echo json_encode(
        ['error' => 'Description improvement is currently unavailable. Please try again later.'],
        JSON_UNESCAPED_UNICODE
    );
    exit;
}

if (!isset($_SESSION['ai_improved']) || !is_array($_SESSION['ai_improved'])) {
    $_SESSION['ai_improved'] = [];
}
if (count($_SESSION['ai_improved']) > 50) {
    $_SESSION['ai_improved'] = [];
}
$_SESSION['ai_improved'][$cacheKey] = $improvedDescription;

echo json_encode(['description' => $improvedDescription], JSON_UNESCAPED_UNICODE);
