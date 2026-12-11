<?php
// checkout.php - Stripe Checkout
require_once __DIR__ . '/../app/config/session.php';
require_once __DIR__ . '/../app/config/database.php';
require_once __DIR__ . '/../app/services/stripe.php';
verifyCsrf();
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { header('Location: cart.php'); exit; }
if (!isset($_SESSION['user_id'])) { header('Location: login.php'); exit; }
if (empty($_SESSION['cart'])) { header('Location: cart.php'); exit; }
if (empty(STRIPE_SECRET_KEY)) {
    http_response_code(503);
    exit('Online payments are currently unavailable. Please try again later.');
}
if (APP_BASE_URL === '') {
    error_log('Stripe checkout unavailable: APP_BASE_URL is not configured.');
    http_response_code(503);
    exit('Online payments are not configured. Please try again later.');
}
if (!function_exists('curl_init')) {
    error_log('Stripe checkout unavailable: PHP cURL extension is missing.');
    http_response_code(503);
    exit('Online payments are currently unavailable. Please try again later.');
}
$conn = getConnection();
$ids = array_keys($_SESSION['cart']);
$placeholders = implode(',', array_fill(0, count($ids), '?'));
$stmt = $conn->prepare("SELECT * FROM products WHERE product_id IN ($placeholders)");
$stmt->execute($ids);
$products = $stmt->fetchAll();
$byId = [];
foreach ($products as $product) { $byId[$product['product_id']] = $product; }
try {
    $cartFingerprint = stripeCartFingerprint($_SESSION['cart']);
} catch (InvalidArgumentException) {
    http_response_code(409);
    exit('Your cart contains invalid items. Return to your cart and update it before checkout.');
}
$fields = [
    'mode' => 'payment',
    'success_url' => APP_BASE_URL . '/payment_success.php?session_id={CHECKOUT_SESSION_ID}',
    'cancel_url' => APP_BASE_URL . '/cart.php',
    'customer_email' => $_SESSION['user_email'] ?? '',
    'client_reference_id' => (string) $_SESSION['user_id'],
    'metadata[cart_fingerprint]' => $cartFingerprint
];
$index = 0;
foreach ($_SESSION['cart'] as $productId => $quantity) {
    if (!isset($byId[$productId]) || $quantity > $byId[$productId]['quantity']) {
        http_response_code(409);
        exit('The requested quantity is no longer available. Return to your cart and update it before checkout.');
    }
    $prefix = "line_items[$index]";
    $fields[$prefix . '[quantity]'] = $quantity;
    $fields[$prefix . '[price_data][currency]'] = 'usd';
    $fields[$prefix . '[price_data][unit_amount]'] = (int) round($byId[$productId]['price'] * 100);
    $fields[$prefix . '[price_data][product_data][name]'] = $byId[$productId]['product_name'];
    $index++;
}
$ch = curl_init('https://api.stripe.com/v1/checkout/sessions');
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_USERPWD => STRIPE_SECRET_KEY . ':', CURLOPT_POSTFIELDS => http_build_query($fields), CURLOPT_TIMEOUT => 30, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2, CURLOPT_CONNECTTIMEOUT => 10]);
$response = curl_exec($ch);
$error = curl_error($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);
$result = is_string($response) ? json_decode($response, true) : null;
if ($error || !is_array($result) || empty($result['url'])) {
    error_log('Stripe checkout session creation failed (HTTP ' . $httpCode . ').');
    http_response_code(502);
    exit('Unable to start checkout. No payment was confirmed. Please try again later.');
}
header('Location: ' . $result['url']);
exit;
