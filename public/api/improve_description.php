<?php
// api/improve_description.php - Product description improvement API
require_once __DIR__ . '/../../app/config/database.php';
require_once __DIR__ . '/../../app/services/gemini.php';

header('Content-Type: application/json; charset=utf-8');

$product_id = filter_var(
    $_GET['product_id'] ?? null,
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

$improvedDescription = improveProductDescription($product['description']);

if (isGeminiError($improvedDescription)) {
    http_response_code(503);
    echo json_encode(
        ['error' => 'Description improvement is currently unavailable. Please try again later.'],
        JSON_UNESCAPED_UNICODE
    );
    exit;
}

echo json_encode(['description' => $improvedDescription], JSON_UNESCAPED_UNICODE);
?>