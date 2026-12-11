<?php
require_once __DIR__ . '/../../app/config/session.php';
require_once __DIR__ . '/../../app/config/database.php';
verifyCsrf();

if (!isset($_SESSION['user_id']) || ($_SESSION['user_type'] ?? '') !== 'admin') {
    header('Location: ../login.php');
    exit;
}

$conn = getConnection();
$message = '';
$error = '';
$allowedStatuses = ['pending', 'processing', 'shipped', 'delivered'];
$labels = [
    'pending' => 'تم الاستلام',
    'processing' => 'قيد التجهيز',
    'shipped' => 'خرج للتوصيل',
    'delivered' => 'تم التسليم'
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $orderId = filter_var($_POST['order_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $status = $_POST['status'] ?? '';
    if (!$orderId || !in_array($status, $allowedStatuses, true)) {
        http_response_code(400);
        $error = 'Invalid order update. Check the order ID and status.';
    } else {
        $stmt = $conn->prepare('UPDATE orders SET status = ? WHERE order_id = ?');
        $stmt->execute([$status, $orderId]);
        $message = 'تم تحديث حالة الطلب.';
    }
}

$orders = $conn->query('SELECT o.*, u.name, u.email FROM orders o JOIN users u ON u.user_id = o.user_id ORDER BY o.order_date DESC LIMIT 500')->fetchAll();
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>إدارة الطلبات</title>
    <link href="../assets/vendor/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
</head>
<body>
<nav class="navbar navbar-dark">
    <div class="container">
        <a class="navbar-brand fw-bold" href="index.php">لوحة التحكم</a>
        <div><a href="../index.php" class="btn btn-outline-light me-2">المتجر</a><form method="POST" action="../logout.php" class="d-inline"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') ?>"><button type="submit" class="btn btn-danger">خروج</button></form></div>
    </div>
</nav>
<main class="container mt-4 mb-5">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div><span class="eyebrow text-muted">إدارة العمليات</span><h1>تتبع الطلبات</h1></div>
        <a href="index.php" class="btn btn-outline-primary">العودة للوحة</a>
    </div>
    <?php if ($message): ?><div class="alert alert-success"><?= htmlspecialchars($message) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-danger"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
    <div class="card">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead><tr><th>الطلب</th><th>العميل</th><th>التاريخ</th><th>المجموع</th><th>الحالة</th><th>تحديث</th></tr></thead>
                <tbody>
                <?php foreach ($orders as $order): ?>
                    <tr>
                        <td>#<?= $order['order_id'] ?></td>
                        <td><?= htmlspecialchars($order['name']) ?><br><small><?= htmlspecialchars($order['email']) ?></small></td>
                        <td><?= htmlspecialchars($order['order_date']) ?></td>
                        <td>$<?= number_format($order['total_price'], 2) ?></td>
                        <td><span class="status-pill status-<?= htmlspecialchars($order['status']) ?>"><?= htmlspecialchars($labels[$order['status']] ?? $order['status']) ?></span></td>
                        <td>
                            <form method="POST" class="d-flex gap-2">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()) ?>">
                                <input type="hidden" name="order_id" value="<?= $order['order_id'] ?>">
                                <select name="status" class="form-select form-select-sm">
                                    <?php foreach ($labels as $value => $label): ?><option value="<?= $value ?>" <?= $order['status'] === $value ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?>
                                </select>
                                <button class="btn btn-sm btn-primary">حفظ</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</main>
</body>
</html>
