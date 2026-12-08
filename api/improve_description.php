<?php
// api/improve_description.php - API لتحسين وصف المنتج
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/gemini.php';

header('Content-Type: application/json; charset=utf-8');

$product_id = isset($_GET['product_id']) ? intval($_GET['product_id']) : 0;

if ($product_id <= 0) {
    echo json_encode(['error' => 'معرف المنتج غير صحيح']);
    exit;
}

$conn = getConnection();
$stmt = $conn->prepare("SELECT description FROM products WHERE product_id = ?");
$stmt->execute([$product_id]);
$product = $stmt->fetch();

if (!$product) {
    echo json_encode(['error' => 'المنتج غير موجود']);
    exit;
}

$improvedDescription = improveProductDescription($product['description']);

if (str_starts_with($improvedDescription, '⚠️')) {
    http_response_code(503);
    echo json_encode(['error' => $improvedDescription], JSON_UNESCAPED_UNICODE);
    exit;
}

echo json_encode(['description' => $improvedDescription], JSON_UNESCAPED_UNICODE);
?>