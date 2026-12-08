<?php
// payment_success.php - تأكيد الدفع وإنشاء الطلب
session_start();
require_once 'config/database.php';
if (!isset($_SESSION['user_id']) || empty($_GET['session_id']) || empty(STRIPE_SECRET_KEY)) { header('Location: index.php'); exit; }
$sessionId = preg_replace('/[^a-zA-Z0-9_\-]/', '', $_GET['session_id']);
$ch = curl_init('https://api.stripe.com/v1/checkout/sessions/' . rawurlencode($sessionId));
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . STRIPE_SECRET_KEY], CURLOPT_TIMEOUT => 30]);
$response = curl_exec($ch);
$error = curl_error($ch);
curl_close($ch);
$session = json_decode($response, true);
if ($error || ($session['payment_status'] ?? '') !== 'paid') { exit('لم يتم تأكيد الدفع.'); }
$conn = getConnection();
if (!isset($_SESSION['paid_orders'][$sessionId])) {
    $conn->beginTransaction();
    try {
        $ids = array_keys($_SESSION['cart'] ?? []);
        if (!$ids) { throw new RuntimeException('السلة فارغة.'); }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $conn->prepare("SELECT * FROM products WHERE product_id IN ($placeholders) FOR UPDATE");
        $stmt->execute($ids);
        $products = [];
        foreach ($stmt->fetchAll() as $product) { $products[$product['product_id']] = $product; }
        $total = 0;
        foreach ($_SESSION['cart'] as $id => $quantity) { if (!isset($products[$id]) || $quantity > $products[$id]['quantity']) { throw new RuntimeException('المخزون تغير أثناء الدفع.'); } $total += $products[$id]['price'] * $quantity; }
        $stmt = $conn->prepare('INSERT INTO orders (user_id, total_price, status) VALUES (?, ?, ?)');
        $stmt->execute([$_SESSION['user_id'], $total, 'processing']);
        $orderId = $conn->lastInsertId();
        $detail = $conn->prepare('INSERT INTO order_details (order_id, product_id, quantity, price) VALUES (?, ?, ?, ?)');
        $stock = $conn->prepare('UPDATE products SET quantity = quantity - ? WHERE product_id = ?');
        foreach ($_SESSION['cart'] as $id => $quantity) { $detail->execute([$orderId, $id, $quantity, $products[$id]['price']]); $stock->execute([$quantity, $id]); }
        $conn->commit();
        $_SESSION['paid_orders'][$sessionId] = $orderId;
        $_SESSION['cart'] = [];
    } catch (Throwable $e) { if ($conn->inTransaction()) $conn->rollBack(); exit('تعذر إنشاء الطلب بعد الدفع: ' . htmlspecialchars($e->getMessage())); }
} else { $orderId = $_SESSION['paid_orders'][$sessionId]; }
?>
<!DOCTYPE html><html dir="rtl" lang="ar"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>تم الدفع</title><link href="assets/vendor/bootstrap.min.css" rel="stylesheet"><link href="assets/css/style.css" rel="stylesheet"></head><body><main class="container mt-5"><div class="success-panel text-center"><div class="success-icon">✓</div><h1>تم الدفع بنجاح</h1><p>تم إنشاء طلبك رقم #<?= htmlspecialchars($orderId) ?>.</p><a href="orders.php" class="btn btn-primary">عرض طلباتي</a><a href="index.php" class="btn btn-outline-secondary ms-2">متابعة التسوق</a></div></main></body></html>
