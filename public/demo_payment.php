<?php
// demo_payment.php - Development-only demo checkout
require_once __DIR__ . '/../app/config/session.php';
require_once __DIR__ . '/../app/config/database.php';
if (!DEMO_PAYMENT_ENABLED || APP_ENV === 'production') {
    http_response_code(403);
    exit('Demo payments are available in development only.');
}
if (!isset($_SESSION['user_id'])) { header('Location: login.php'); exit; }
verifyCsrf();
if (empty($_SESSION['cart'])) { header('Location: cart.php'); exit; }
$conn = getConnection();
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['demo_pay'])) {
    try {
        $conn->beginTransaction();
        $ids = array_keys($_SESSION['cart']);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $conn->prepare("SELECT * FROM products WHERE product_id IN ($placeholders) FOR UPDATE");
        $stmt->execute($ids);
        $products = [];
        foreach ($stmt->fetchAll() as $product) { $products[$product['product_id']] = $product; }
        $total = 0;
        foreach ($_SESSION['cart'] as $id => $quantity) { if (!isset($products[$id]) || $quantity > $products[$id]['quantity']) throw new RuntimeException('The requested quantity is no longer available.'); $total += $products[$id]['price'] * $quantity; }
        $stmt = $conn->prepare("INSERT INTO orders (user_id, total_price, status) VALUES (?, ?, 'processing')");
        $stmt->execute([$_SESSION['user_id'], $total]);
        $orderId = $conn->lastInsertId();
        $detail = $conn->prepare('INSERT INTO order_details (order_id, product_id, quantity, price) VALUES (?, ?, ?, ?)');
        $stock = $conn->prepare('UPDATE products SET quantity = quantity - ? WHERE product_id = ? AND quantity >= ?');
        foreach ($_SESSION['cart'] as $id => $quantity) { $detail->execute([$orderId, $id, $quantity, $products[$id]['price']]); $stock->execute([$quantity, $id, $quantity]); }
        $conn->commit();
        $_SESSION['cart'] = [];
        header('Location: orders.php?paid=1&order=' . $orderId);
        exit;
    } catch (Throwable $e) {
        if ($conn->inTransaction()) $conn->rollBack();
        $isStockConflict = !($e instanceof PDOException) && $e->getMessage() === 'The requested quantity is no longer available.';
        http_response_code($isStockConflict ? 409 : 500);
        $error = userFacingError(
            $e,
            'Demo payment failed',
            ['The requested quantity is no longer available.'],
            'Unable to complete the demo checkout. Please try again later.'
        );
    }
}
$ids = array_keys($_SESSION['cart']);
$placeholders = implode(',', array_fill(0, count($ids), '?'));
$stmt = $conn->prepare("SELECT * FROM products WHERE product_id IN ($placeholders)");
$stmt->execute($ids);
$total = 0;
foreach ($stmt->fetchAll() as $product) { $total += $product['price'] * $_SESSION['cart'][$product['product_id']]; }
?>
<!DOCTYPE html><html dir="rtl" lang="ar"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>الدفع التجريبي</title><link href="assets/vendor/bootstrap.min.css" rel="stylesheet"><link href="assets/css/style.css" rel="stylesheet"></head><body><main class="container mt-5"><div class="payment-demo-card"><span class="eyebrow">Academic demo checkout</span><h1>بوابة الدفع التجريبية</h1><p class="text-muted">هذه محاكاة آمنة للدفع أمام اللجنة. لا يتم استخدام بطاقة حقيقية.</p><?php if ($error): ?><div class="alert alert-danger"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?><div class="demo-card-number">•••• &nbsp; •••• &nbsp; •••• &nbsp; 4242</div><div class="row g-3 mb-4"><div class="col-8"><input class="form-control" placeholder="اسم حامل البطاقة" value="<?= htmlspecialchars($_SESSION['user_name'], ENT_QUOTES, 'UTF-8') ?>" required></div><div class="col-4"><input class="form-control" placeholder="MM/YY" value="12/30" required></div></div><div class="d-flex justify-content-between align-items-center mb-4"><span>الإجمالي</span><strong class="fs-3 text-primary">$<?= number_format($total, 2) ?></strong></div><form method="POST"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') ?>"><button class="btn btn-primary btn-lg w-100" name="demo_pay">تأكيد الدفع التجريبي</button></form><a href="cart.php" class="btn btn-link w-100 mt-2">العودة للسلة</a></div></main></body></html>
