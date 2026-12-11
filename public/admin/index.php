<?php
// admin/index.php - Admin dashboard
require_once __DIR__ . '/../../app/config/session.php';
require_once __DIR__ . '/../../app/config/database.php';

// Verify administrator access.
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] != 'admin') {
    header('Location: ../login.php');
    exit;
}

$conn = getConnection();

// Load dashboard statistics.
$productCount = $conn->query("SELECT COUNT(*) FROM products")->fetchColumn();
$userCount = $conn->query("SELECT COUNT(*) FROM users WHERE user_type = 'customer'")->fetchColumn();
$orderCount = $conn->query("SELECT COUNT(*) FROM orders")->fetchColumn();
$reviewCount = $conn->query("SELECT COUNT(*) FROM reviews")->fetchColumn();
$positiveReviews = $conn->query("SELECT COUNT(*) FROM reviews WHERE sentiment = 'positive'")->fetchColumn();
$negativeReviews = $conn->query("SELECT COUNT(*) FROM reviews WHERE sentiment = 'negative'")->fetchColumn();
$salesByStatus = $conn->query("SELECT status, COUNT(*) AS total FROM orders GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR);
$topProducts = $conn->query("SELECT p.product_name, SUM(od.quantity) AS sold FROM order_details od JOIN products p ON p.product_id = od.product_id GROUP BY p.product_id ORDER BY sold DESC LIMIT 5")->fetchAll();

// Load the latest orders.
$stmt = $conn->query("SELECT o.*, u.name FROM orders o JOIN users u ON o.user_id = u.user_id ORDER BY o.order_date DESC LIMIT 5");
$recentOrders = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>لوحة التحكم - متجر AI</title>
    <link href="../assets/vendor/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark bg-dark">
        <div class="container">
            <a class="navbar-brand fw-bold" href="index.php">لوحة التحكم</a>
            <div class="ms-auto">
                <a href="products.php" class="btn btn-outline-light me-2">إدارة المنتجات</a>
                <a href="orders.php" class="btn btn-outline-light me-2">تتبع الطلبات</a>
                <a href="../index.php" class="btn btn-outline-light me-2">المتجر</a>
                <form method="POST" action="../logout.php" class="d-inline"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') ?>"><button type="submit" class="btn btn-danger">خروج</button></form>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <h2>📊 لوحة تحكم المسؤول</h2>
        <p>مرحباً بك، <span class="fw-bold"><?= htmlspecialchars($_SESSION['user_name']) ?></span></p>

        <!-- Statistics cards -->
        <div class="row mb-4">
            <div class="col-md-3">
                <div class="card text-white bg-primary">
                    <div class="card-body">
                        <h5>المنتجات</h5>
                        <h3><?= $productCount ?></h3>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card text-white bg-success">
                    <div class="card-body">
                        <h5>👤 العملاء</h5>
                        <h3><?= $userCount ?></h3>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card text-white bg-info">
                    <div class="card-body">
                        <h5>الطلبات</h5>
                        <h3><?= $orderCount ?></h3>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card text-white bg-warning">
                    <div class="card-body">
                        <h5>التقييمات</h5>
                        <h3><?= $reviewCount ?></h3>
                    </div>
                </div>
            </div>
        </div>

        <!-- Sentiment analysis -->
        <div class="row mb-4">
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header bg-light">
                        <h5>تحليل المشاعر في التقييمات</h5>
                    </div>
                    <div class="card-body">
                        <div class="row text-center">
                            <div class="col-4">
                                <div class="border rounded p-2 bg-success text-white">
                                    <h4><?= $positiveReviews ?></h4>
                                    <small>إيجابي</small>
                                </div>
                            </div>
                            <div class="col-4">
                                <div class="border rounded p-2 bg-secondary text-white">
                                    <h4><?= $reviewCount - $positiveReviews - $negativeReviews ?></h4>
                                    <small>محايد</small>
                                </div>
                            </div>
                            <div class="col-4">
                                <div class="border rounded p-2 bg-danger text-white">
                                    <h4><?= $negativeReviews ?></h4>
                                    <small>سلبي</small>
                                </div>
                            </div>
                        </div>
                        <?php if ($reviewCount > 0): ?>
                            <div class="progress mt-3" style="height: 30px;">
                                <div class="progress-bar bg-success" style="width: <?= ($positiveReviews/$reviewCount)*100 ?>%">
                                    إيجابي <?= round(($positiveReviews/$reviewCount)*100) ?>%
                                </div>
                                <div class="progress-bar bg-secondary" style="width: <?= (($reviewCount - $positiveReviews - $negativeReviews)/$reviewCount)*100 ?>%">
                                    محايد
                                </div>
                                <div class="progress-bar bg-danger" style="width: <?= ($negativeReviews/$reviewCount)*100 ?>%">
                                    سلبي <?= round(($negativeReviews/$reviewCount)*100) ?>%
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header bg-light">
                        <h5>الذكاء الاصطناعي</h5>
                    </div>
                    <div class="card-body">
                        <p>المتجر يستخدم <strong>Gemini AI</strong> لـ:</p>
                        <ul>
                            <li>✅ تحليل مشاعر التقييمات</li>
                            <li>✅ تحسين وصف المنتجات</li>
                            <li>✅ اقتراح كلمات بحث بديلة</li>
                        </ul>
                        <span class="badge bg-primary">Gemini API</span>
                        <span class="badge bg-success">مفعل</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Latest orders -->
        <div class="row g-3 mb-4">
            <div class="col-md-6"><div class="card chart-card"><div class="card-body"><h5>حالة الطلبات</h5><canvas id="ordersChart"></canvas></div></div></div>
            <div class="col-md-6"><div class="card chart-card"><div class="card-body"><h5>المنتجات الأكثر مبيعًا</h5><canvas id="productsChart"></canvas></div></div></div>
        </div>

        <div class="card">
            <div class="card-header bg-light">
                <h5>آخر الطلبات</h5>
            </div>
            <div class="card-body">
                <?php if (count($recentOrders) > 0): ?>
                    <div class="table-responsive">
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th>رقم الطلب</th>
                                    <th>العميل</th>
                                    <th>التاريخ</th>
                                    <th>المجموع</th>
                                    <th>الحالة</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach($recentOrders as $order): ?>
                                    <tr>
                                        <td>#<?= $order['order_id'] ?></td>
                                        <td><?= htmlspecialchars($order['name']) ?></td>
                                        <td><?= $order['order_date'] ?></td>
                                        <td>$<?= number_format($order['total_price'], 2) ?></td>
                                        <td>
                                            <span class="badge <?= $order['status'] == 'delivered' ? 'bg-success' : ($order['status'] == 'pending' ? 'bg-warning' : 'bg-primary') ?>">
                                                <?= htmlspecialchars($order['status'], ENT_QUOTES, 'UTF-8') ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <p class="text-muted">لا توجد طلبات حالياً</p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <footer class="bg-dark text-light text-center py-3 mt-5">
        <div class="container">
            <p class="mb-0">© 2024 متجر الذكاء الاصطناعي - لوحة تحكم المسؤول</p>
        </div>
    </footer>
    <script src="../assets/vendor/bootstrap.bundle.min.js"></script>
    <script src="../assets/vendor/chart.umd.min.js"></script>
    <script>
        new Chart(document.getElementById('ordersChart'), { type: 'doughnut', data: { labels: <?= json_encode(array_keys($salesByStatus), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>, datasets: [{ data: <?= json_encode(array_values($salesByStatus)) ?>, backgroundColor: ['#147d78', '#e86a4a', '#f2b544', '#17212b'] }] }, options: { responsive: true, plugins: { legend: { position: 'bottom' } } } });
        new Chart(document.getElementById('productsChart'), { type: 'bar', data: { labels: <?= json_encode(array_column($topProducts, 'product_name'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>, datasets: [{ label: 'الوحدات المباعة', data: <?= json_encode(array_map('intval', array_column($topProducts, 'sold'))) ?>, backgroundColor: '#147d78', borderRadius: 6 }] }, options: { responsive: true, indexAxis: 'y', plugins: { legend: { display: false } } } });
    </script>
</body>
</html>