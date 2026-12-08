<?php
// payment_success.php - تأكيد الدفع وإنشاء الطلب
session_start();
require_once __DIR__ . '/../app/config/database.php';
if (!isset($_SESSION['user_id']) || empty($_GET['session_id']) || empty(STRIPE_SECRET_KEY)) { header('Location: index.php'); exit; }
if (!function_exists('curl_init')) {
    error_log('Stripe payment verification unavailable: PHP cURL extension is missing.');
    http_response_code(503);
    exit('Unable to verify the payment status. Contact support before trying again.');
}
$sessionId = preg_replace('/[^a-zA-Z0-9_\-]/', '', $_GET['session_id']);
$ch = curl_init('https://api.stripe.com/v1/checkout/sessions/' . rawurlencode($sessionId));
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . STRIPE_SECRET_KEY], CURLOPT_TIMEOUT => 30]);
$response = curl_exec($ch);
$error = curl_error($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);
$session = is_string($response) ? json_decode($response, true) : null;
if ($error || !is_array($session)) {
    error_log('Stripe payment verification failed (HTTP ' . $httpCode . ').');
    http_response_code(502);
    exit('Unable to verify the payment status. Contact support before trying again.');
}
if (($session['payment_status'] ?? '') !== 'paid') {
    http_response_code(402);
    exit('Payment was not confirmed. No order was created.');
}
$conn = getConnection();
if (!isset($_SESSION['paid_orders'][$sessionId])) {
    $conn->beginTransaction();
    try {
        $ids = array_keys($_SESSION['cart'] ?? []);
        if (!$ids) { throw new RuntimeException('The cart is empty.'); }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $conn->prepare("SELECT * FROM products WHERE product_id IN ($placeholders) FOR UPDATE");
        $stmt->execute($ids);
        $products = [];
        foreach ($stmt->fetchAll() as $product) { $products[$product['product_id']] = $product; }
        $total = 0;
        foreach ($_SESSION['cart'] as $id => $quantity) { if (!isset($products[$id]) || $quantity > $products[$id]['quantity']) { throw new RuntimeException('Inventory changed during checkout.'); } $total += $products[$id]['price'] * $quantity; }
        $stmt = $conn->prepare('INSERT INTO orders (user_id, total_price, status) VALUES (?, ?, ?)');
        $stmt->execute([$_SESSION['user_id'], $total, 'processing']);
        $orderId = $conn->lastInsertId();
        $detail = $conn->prepare('INSERT INTO order_details (order_id, product_id, quantity, price) VALUES (?, ?, ?, ?)');
        $stock = $conn->prepare('UPDATE products SET quantity = quantity - ? WHERE product_id = ?');
        foreach ($_SESSION['cart'] as $id => $quantity) { $detail->execute([$orderId, $id, $quantity, $products[$id]['price']]); $stock->execute([$quantity, $id]); }
        $conn->commit();
        $_SESSION['paid_orders'][$sessionId] = $orderId;
        $_SESSION['cart'] = [];
    } catch (Throwable $e) {
        if ($conn->inTransaction()) $conn->rollBack();
        $message = userFacingError(
            $e,
            'Paid order creation failed',
            [],
            'Payment was confirmed, but the order could not be created. Do not retry the payment; contact support.'
        );
        http_response_code(500);
        exit(htmlspecialchars($message, ENT_QUOTES, 'UTF-8'));
    }
} else { $orderId = $_SESSION['paid_orders'][$sessionId]; }
?>
<!DOCTYPE html><html dir="rtl" lang="ar"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>تم الدفع</title><link href="assets/vendor/bootstrap.min.css" rel="stylesheet"><link href="assets/css/style.css" rel="stylesheet"></head><body><main class="container mt-5"><div class="success-panel text-center"><div class="success-icon">✓</div><h1>تم الدفع بنجاح</h1><p>تم إنشاء طلبك رقم #<?= htmlspecialchars($orderId) ?>.</p><a href="orders.php" class="btn btn-primary">عرض طلباتي</a><a href="index.php" class="btn btn-outline-secondary ms-2">متابعة التسوق</a></div></main></body></html>
