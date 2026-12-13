<?php
// index.php - Home page
require_once __DIR__ . '/../app/config/session.php';
require_once __DIR__ . '/../app/config/database.php';
$conn = getConnection();

// Product filters and sorting.
$sort = $_GET['sort'] ?? 'newest';
$allowedSorts = ['newest' => 'created_at DESC', 'price_low' => 'price ASC', 'price_high' => 'price DESC', 'stock' => 'quantity DESC'];
$orderBy = $allowedSorts[$sort] ?? $allowedSorts['newest'];
$where = [];
$params = [];
if (isset($_GET['min_price']) && $_GET['min_price'] !== '') { $where[] = 'price >= ?'; $params[] = max(0, (float) $_GET['min_price']); }
if (isset($_GET['max_price']) && $_GET['max_price'] !== '') { $where[] = 'price <= ?'; $params[] = max(0, (float) $_GET['max_price']); }
if (isset($_GET['stock']) && $_GET['stock'] === 'available') { $where[] = 'quantity > 0'; }
$sql = 'SELECT * FROM products' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . " ORDER BY $orderBy LIMIT 40";
$stmt = $conn->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>متجر الذكاء الاصطناعي</title>
    <link href="assets/vendor/bootstrap.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
</head>
<body class="storefront-page">
    <!-- Top navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-dark">
        <div class="container">
            <a class="navbar-brand fw-bold" href="index.php">متجر AI</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <?php if (isset($_SESSION['user_id'])): ?><li class="nav-item">
                        <a href="orders.php" class="btn btn-outline-light me-2">طلباتي</a>
                    </li><?php endif; ?>
                    <li class="nav-item">
                        <a href="cart.php" class="btn btn-outline-light me-2">السلة</a>
                    </li>
                    <?php if (isset($_SESSION['user_id'])): ?>
                        <li class="nav-item">
                            <span class="navbar-text text-light me-2"><?= htmlspecialchars($_SESSION['user_name'] ?? 'مستخدم') ?></span>
                            <form method="POST" action="logout.php" class="d-inline"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') ?>"><button type="submit" class="btn btn-danger btn-sm">تسجيل خروج</button></form>
                        </li>
                    <?php else: ?>
                        <li class="nav-item">
                            <a href="login.php" class="btn btn-light">دخول</a>
                        </li>
                        <li class="nav-item">
                            <a href="register.php" class="btn btn-outline-light ms-2">حساب جديد</a>
                        </li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
    </nav>

    <!-- Main content -->
    <main class="container mt-4">
        <section class="store-hero mb-5">
            <div class="hero-copy">
                <span class="eyebrow">تجربة تسوق أذكى</span>
                <h1>كل ما تحتاجه،<br><span>في مكان واحد.</span></h1>
                <p>اكتشف منتجات مختارة، وابحث بسهولة بمساعدة الذكاء الاصطناعي.</p>
                <div class="hero-trust"><span>منتجات مختارة</span><span>دفع تجريبي آمن</span><span>تتبع مباشر</span></div>
            </div>
            <div class="hero-media">
                <img src="assets/uploads/hero-store.jpg" alt="منتجات تقنية في متجر إلكتروني">
            </div>
        </section>
        <!-- Search bar -->
        <div class="row mb-4">
            <div class="col-md-8 mx-auto">
                <form action="search.php" method="GET" class="search-form">
                    <div class="input-group">
                        <input type="text" name="q" class="form-control form-control-lg" placeholder="ابحث عن منتج... (مثال: هاتف، سماعة، لابتوب)" required>
                        <button class="btn btn-primary btn-lg" type="submit">بحث</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Section heading -->
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h2 class="fw-bold">أحدث المنتجات</h2>
        </div>

        <form method="GET" class="filter-bar mb-4">
            <select name="sort" class="form-select"><option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>الأحدث</option><option value="price_low" <?= $sort === 'price_low' ? 'selected' : '' ?>>السعر: الأقل أولًا</option><option value="price_high" <?= $sort === 'price_high' ? 'selected' : '' ?>>السعر: الأعلى أولًا</option><option value="stock" <?= $sort === 'stock' ? 'selected' : '' ?>>الأكثر توفرًا</option></select>
            <input type="number" min="0" step="0.01" name="min_price" class="form-control" placeholder="السعر من" value="<?= htmlspecialchars($_GET['min_price'] ?? '') ?>">
            <input type="number" min="0" step="0.01" name="max_price" class="form-control" placeholder="السعر إلى" value="<?= htmlspecialchars($_GET['max_price'] ?? '') ?>">
            <label class="stock-filter"><input type="checkbox" name="stock" value="available" <?= ($_GET['stock'] ?? '') === 'available' ? 'checked' : '' ?>> متوفر فقط</label>
            <button class="btn btn-primary" type="submit">تطبيق</button>
        </form>

        <!-- Product grid -->
        <div class="row product-grid">
            <?php if (count($products) > 0): ?>
                <?php foreach($products as $product): ?>
                    <div class="col-md-3 col-sm-6 mb-4">
                        <div class="card product-card h-100">
                            <div class="card-body">
                                <div class="product-image-placeholder mb-2">
                                    <?php if (!empty($product['image'])): ?>
                                        <img src="<?= htmlspecialchars(productImageUrl($product['image'], $product['product_id'])) ?>" onerror="this.onerror=null;this.src='<?= htmlspecialchars(productImageFallback($product['image'], $product['product_id'])) ?>';" class="product-image" alt="<?= htmlspecialchars($product['product_name']) ?>">
                                    <?php else: ?><span class="display-1">منتج</span><?php endif; ?>
                                </div>
                                <div class="d-flex justify-content-between align-items-start gap-2"><h5 class="card-title fw-bold"><?= htmlspecialchars($product['product_name']) ?></h5><span class="product-tag">AI pick</span></div>
                                <p class="card-text text-muted small"><?= htmlspecialchars(mb_substr((string) $product['description'], 0, 50), ENT_QUOTES, 'UTF-8') ?>...</p>
                                <p class="fw-bold text-primary fs-4">$<?= number_format($product['price'], 2) ?></p>
                                <div class="d-grid gap-2">
                                    <a href="product.php?id=<?= $product['product_id'] ?>" class="btn btn-outline-primary">عرض التفاصيل</a>
                                    <form method="POST" action="cart.php"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="add" value="<?= (int) $product['product_id'] ?>"><button type="submit" class="btn btn-success w-100">أضف للسلة</button></form>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="col-12">
                    <div class="alert alert-warning text-center">لا توجد منتجات حالياً</div>
                </div>
            <?php endif; ?>
        </div>

        <!-- AI feature section -->
        <div class="row mt-5">
            <div class="col-12">
                <div class="card bg-light">
                    <div class="card-body text-center">
                        <h3>هذا المتجر مدعوم بالذكاء الاصطناعي</h3>
                        <p class="lead">يستخدم Gemini AI لتحليل المشاعر في التقييمات وتحسين البحث</p>
                        <span class="badge bg-primary">Gemini AI</span>
                        <span class="badge bg-success">PHP 8</span>
                        <span class="badge bg-danger">MySQL</span>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <!-- Footer -->
    <footer class="bg-dark text-light text-center py-3 mt-5">
        <div class="container">
            <p class="mb-0">© <?= date('Y') ?> متجر الذكاء الاصطناعي - مشروع تخرج</p>
        </div>
    </footer>

    <script src="assets/vendor/bootstrap.bundle.min.js"></script>
</body>
</html>