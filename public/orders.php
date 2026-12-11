<?php
// orders.php - Customer orders
require_once __DIR__ . '/../app/config/session.php';
require_once __DIR__ . '/../app/config/database.php';
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}
$conn = getConnection();
$stmt = $conn->prepare('SELECT o.order_id, o.order_date, o.total_price, o.status, COUNT(od.order_detail_id) AS item_count FROM orders o LEFT JOIN order_details od ON od.order_id = o.order_id WHERE o.user_id = ? GROUP BY o.order_id ORDER BY o.order_date DESC');
$stmt->execute([$_SESSION['user_id']]);
$orders = $stmt->fetchAll();
$orderItems = [];
if ($orders) {
    $orderIds = array_column($orders, 'order_id');
    $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
    $stmt = $conn->prepare("SELECT od.order_id, p.product_name, od.quantity FROM order_details od JOIN products p ON p.product_id = od.product_id WHERE od.order_id IN ($placeholders)");
    $stmt->execute($orderIds);
    foreach ($stmt->fetchAll() as $item) { $orderItems[$item['order_id']][] = $item; }
}
$statuses = ['pending' => 'تم الاستلام', 'processing' => 'قيد التجهيز', 'shipped' => 'خرج للتوصيل', 'delivered' => 'تم التسليم'];
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>طلباتي - متجر AI</title>
    <link href="assets/vendor/bootstrap.min.css" rel="stylesheet"><link href="assets/css/style.css" rel="stylesheet">
</head>
<body>
<nav class="navbar navbar-dark"><div class="container"><a class="navbar-brand fw-bold" href="index.php">متجر AI</a><div><a href="cart.php" class="btn btn-outline-light me-2">السلة</a><form method="POST" action="logout.php" class="d-inline"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') ?>"><button type="submit" class="btn btn-danger">خروج</button></form></div></div></nav>
<main class="container mt-4 mb-5">
    <section class="page-heading"><span class="eyebrow text-muted">حسابي</span><h1>طلباتي</h1><p>تابع حالة مشترياتك وتفاصيلها.</p></section>
    <?php if (isset($_GET['paid'])): ?><div class="alert alert-success">تم الدفع التجريبي بنجاح وإنشاء الطلب #<?= htmlspecialchars($_GET['order'] ?? '') ?>.</div><?php endif; ?>
    <?php if (!$orders): ?><div class="empty-state"><h3>لا توجد طلبات بعد</h3><p>ابدأ التسوق وستظهر طلباتك هنا.</p><a href="index.php" class="btn btn-primary">تصفح المنتجات</a></div><?php endif; ?>
    <div class="row g-3">
        <?php foreach ($orders as $order): ?>
            <div class="col-12"><article class="order-card"><div class="d-flex justify-content-between align-items-start"><div><span class="eyebrow text-muted">طلب #<?= $order['order_id'] ?></span><h3>$<?= number_format($order['total_price'], 2) ?></h3></div><span class="status-pill status-<?= htmlspecialchars($order['status']) ?>"><?= htmlspecialchars($statuses[$order['status']] ?? $order['status']) ?></span></div><div class="order-tracking"><span class="<?= in_array($order['status'], ['pending', 'processing', 'shipped', 'delivered'], true) ? 'active' : '' ?>">تم الاستلام</span><span class="<?= in_array($order['status'], ['processing', 'shipped', 'delivered'], true) ? 'active' : '' ?>">قيد التجهيز</span><span class="<?= in_array($order['status'], ['shipped', 'delivered'], true) ? 'active' : '' ?>">التوصيل</span><span class="<?= $order['status'] === 'delivered' ? 'active' : '' ?>">تم التسليم</span></div><p class="text-muted mb-2"><?= htmlspecialchars($order['order_date']) ?> · <?= $order['item_count'] ?> منتجات</p><div class="small text-muted"><?php foreach ($orderItems[$order['order_id']] ?? [] as $item): ?><?= htmlspecialchars($item['product_name']) ?> × <?= $item['quantity'] ?><br><?php endforeach; ?></div></article></div>
        <?php endforeach; ?>
    </div>
</main>
</body>
</html>
