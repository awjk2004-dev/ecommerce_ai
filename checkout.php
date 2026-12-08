<?php
// checkout.php - Stripe Checkout
session_start();
require_once 'config/database.php';
if (!isset($_SESSION['user_id'])) { header('Location: login.php'); exit; }
if (empty($_SESSION['cart'])) { header('Location: cart.php'); exit; }
if (empty(STRIPE_SECRET_KEY)) {
    http_response_code(503);
    exit('بوابة الدفع غير مفعلة. أضف STRIPE_SECRET_KEY ثم أعد تشغيل Apache.');
}
$conn = getConnection();
$ids = array_keys($_SESSION['cart']);
$placeholders = implode(',', array_fill(0, count($ids), '?'));
$stmt = $conn->prepare("SELECT * FROM products WHERE product_id IN ($placeholders)");
$stmt->execute($ids);
$products = $stmt->fetchAll();
$byId = [];
foreach ($products as $product) { $byId[$product['product_id']] = $product; }
$fields = [
    'mode' => 'payment',
    'success_url' => 'http://localhost/ecommerce_ai/payment_success.php?session_id={CHECKOUT_SESSION_ID}',
    'cancel_url' => 'http://localhost/ecommerce_ai/cart.php',
    'customer_email' => $_SESSION['user_email'] ?? ''
];
$index = 0;
foreach ($_SESSION['cart'] as $productId => $quantity) {
    if (!isset($byId[$productId]) || $quantity > $byId[$productId]['quantity']) { exit('أحد المنتجات غير متوفر بالكمية المطلوبة.'); }
    $prefix = "line_items[$index]";
    $fields[$prefix . '[quantity]'] = $quantity;
    $fields[$prefix . '[price_data][currency]'] = 'usd';
    $fields[$prefix . '[price_data][unit_amount]'] = (int) round($byId[$productId]['price'] * 100);
    $fields[$prefix . '[price_data][product_data][name]'] = $byId[$productId]['product_name'];
    $index++;
}
$ch = curl_init('https://api.stripe.com/v1/checkout/sessions');
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_USERPWD => STRIPE_SECRET_KEY . ':', CURLOPT_POSTFIELDS => http_build_query($fields), CURLOPT_TIMEOUT => 30]);
$response = curl_exec($ch);
$error = curl_error($ch);
curl_close($ch);
$result = json_decode($response, true);
if ($error || empty($result['url'])) { http_response_code(502); exit('تعذر إنشاء جلسة الدفع: ' . htmlspecialchars($result['error']['message'] ?? $error)); }
header('Location: ' . $result['url']);
exit;
