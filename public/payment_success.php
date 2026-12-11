<?php
// payment_success.php - Verify payment and create the order.
require_once __DIR__ . '/../app/config/session.php';
require_once __DIR__ . '/../app/config/database.php';
require_once __DIR__ . '/../app/services/stripe.php';
if (!isset($_SESSION['user_id']) || empty(STRIPE_SECRET_KEY)) { header('Location: index.php'); exit; }
if (!is_string($_GET['session_id'] ?? null) || !preg_match('/\Acs_[A-Za-z0-9_]+\z/', $_GET['session_id'])) {
    http_response_code(400);
    exit('Invalid payment session.');
}
if (!function_exists('curl_init')) {
    error_log('Stripe payment verification unavailable: PHP cURL extension is missing.');
    http_response_code(503);
    exit('Unable to verify the payment status. Contact support before trying again.');
}
$sessionId = $_GET['session_id'];
$ch = curl_init('https://api.stripe.com/v1/checkout/sessions/' . rawurlencode($sessionId));
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . STRIPE_SECRET_KEY], CURLOPT_TIMEOUT => 30, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2, CURLOPT_CONNECTTIMEOUT => 10]);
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
if (
    ($session['id'] ?? '') !== $sessionId
    || (string) ($session['client_reference_id'] ?? '') !== (string) $_SESSION['user_id']
    || strtolower((string) ($session['currency'] ?? '')) !== 'usd'
) {
    http_response_code(403);
    exit('This payment session does not belong to your account.');
}

$conn = getConnection();
$stmt = $conn->prepare(
    'SELECT s.order_id, s.user_id, o.user_id AS order_user_id
     FROM stripe_paid_sessions s
     LEFT JOIN orders o ON o.order_id = s.order_id
     WHERE s.stripe_session_id = ?'
);
$stmt->execute([$sessionId]);
$existingOrder = $stmt->fetch();
if ($existingOrder && (int) $existingOrder['user_id'] !== (int) $_SESSION['user_id']) {
    http_response_code(403);
    exit('This payment session does not belong to your account.');
}

if ($existingOrder) {
    if ($existingOrder['order_user_id'] === null) {
        http_response_code(409);
        exit('This payment was already processed, but its order is unavailable. Please contact support.');
    }
    $orderId = (int) $existingOrder['order_id'];
} else {
    $conn->beginTransaction();
    try {
        $ids = array_keys($_SESSION['cart'] ?? []);
        if (!$ids) { throw new RuntimeException('The cart is empty.'); }
        if (
            !isset($session['metadata']['cart_fingerprint'])
            || !hash_equals(
                (string) $session['metadata']['cart_fingerprint'],
                stripeCartFingerprint($_SESSION['cart'])
            )
        ) {
            throw new RuntimeException('The paid session does not match the current cart.');
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $conn->prepare("SELECT * FROM products WHERE product_id IN ($placeholders) FOR UPDATE");
        $stmt->execute($ids);
        $products = [];
        foreach ($stmt->fetchAll() as $product) { $products[$product['product_id']] = $product; }
        $totalCents = 0;
        foreach ($_SESSION['cart'] as $id => $quantity) {
            if (!isset($products[$id]) || $quantity > $products[$id]['quantity']) {
                throw new RuntimeException('Inventory changed during checkout.');
            }
            $totalCents += (int) round((float) $products[$id]['price'] * 100) * $quantity;
        }
        if (!is_int($session['amount_total'] ?? null) || $session['amount_total'] !== $totalCents) {
            throw new RuntimeException('The paid amount does not match the current cart.');
        }

        $stmt = $conn->prepare('INSERT INTO orders (user_id, total_price, status) VALUES (?, ?, ?)');
        $stmt->execute([$_SESSION['user_id'], $totalCents / 100, 'processing']);
        $orderId = $conn->lastInsertId();
        $detail = $conn->prepare('INSERT INTO order_details (order_id, product_id, quantity, price) VALUES (?, ?, ?, ?)');
        $stock = $conn->prepare('UPDATE products SET quantity = quantity - ? WHERE product_id = ? AND quantity >= ?');
        foreach ($_SESSION['cart'] as $id => $quantity) { $detail->execute([$orderId, $id, $quantity, $products[$id]['price']]); $stock->execute([$quantity, $id, $quantity]); }
        $stmt = $conn->prepare('INSERT INTO stripe_paid_sessions (stripe_session_id, order_id, user_id) VALUES (?, ?, ?)');
        $stmt->execute([$sessionId, $orderId, $_SESSION['user_id']]);
        $conn->commit();
        $_SESSION['cart'] = [];
    } catch (Throwable $e) {
        if ($conn->inTransaction()) $conn->rollBack();
        $stmt = $conn->prepare(
            'SELECT s.order_id, s.user_id, o.user_id AS order_user_id
             FROM stripe_paid_sessions s
             LEFT JOIN orders o ON o.order_id = s.order_id
             WHERE s.stripe_session_id = ?'
        );
        $stmt->execute([$sessionId]);
        $existingOrder = $stmt->fetch();
        if ($existingOrder && (int) $existingOrder['user_id'] === (int) $_SESSION['user_id']) {
            if ($existingOrder['order_user_id'] === null) {
                http_response_code(409);
                exit('This payment was already processed, but its order is unavailable. Please contact support.');
            }
            $orderId = (int) $existingOrder['order_id'];
        } else {
            $expectedErrors = [
                'The cart is empty.',
                'The paid session does not match the current cart.',
                'The paid amount does not match the current cart.',
                'Inventory changed during checkout.'
            ];
            if (in_array($e->getMessage(), $expectedErrors, true)) {
                http_response_code(409);
                exit(htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
            }
            $message = userFacingError(
                $e,
                'Paid order creation failed',
                [],
                'Payment was confirmed, but the order could not be created. Do not retry the payment; contact support.'
            );
            http_response_code(500);
            exit(htmlspecialchars($message, ENT_QUOTES, 'UTF-8'));
        }
    }
}
?>
<!DOCTYPE html><html dir="rtl" lang="ar"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>تم الدفع</title><link href="assets/vendor/bootstrap.min.css" rel="stylesheet"><link href="assets/css/style.css" rel="stylesheet"></head><body><main class="container mt-5"><div class="success-panel text-center"><div class="success-icon">✓</div><h1>تم الدفع بنجاح</h1><p>تم إنشاء طلبك رقم #<?= htmlspecialchars($orderId) ?>.</p><a href="orders.php" class="btn btn-primary">عرض طلباتي</a><a href="index.php" class="btn btn-outline-secondary ms-2">متابعة التسوق</a></div></main></body></html>
