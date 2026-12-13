<?php
// search.php - Product search
require_once __DIR__ . '/../app/config/session.php';
require_once __DIR__ . '/../app/config/database.php';
require_once __DIR__ . '/../app/services/gemini.php';

$conn = getConnection();
$rawQuery = $_GET['q'] ?? '';
$query = mb_substr(trim(is_string($rawQuery) ? $rawQuery : ''), 0, 100, 'UTF-8');

$products = [];
$suggestions = '';
$geminiUsed = false;
$searchNotice = '';

if (!empty($query)) {
    $stmt = $conn->prepare("SELECT * FROM products WHERE product_name LIKE ? OR description LIKE ? LIMIT 40");
    $searchTerm = '%' . addcslashes($query, '\\%_') . '%';
    $stmt->execute([$searchTerm, $searchTerm]);
    $products = $stmt->fetchAll();

    if (count($products) < 3 && isset($_SESSION['user_id'])
        && !rateLimitIsExceeded('ai_search:' . $_SESSION['user_id'], 20, 3600)) {
        rateLimitRecord('ai_search:' . $_SESSION['user_id'], 3600);
        $suggestions = suggestSearchKeywords($query);
        if (isGeminiError($suggestions)) {
            $suggestions = '';
            $searchNotice = 'AI-assisted search is unavailable. Showing exact search matches instead.';
        } else {
            $geminiUsed = $suggestions !== '';
            $newProducts = [];
            foreach (explode(',', $suggestions) as $keyword) {
                $keyword = mb_substr(trim($keyword), 0, 100, 'UTF-8');
                if ($keyword === '') {
                    continue;
                }

                $stmt = $conn->prepare("SELECT * FROM products WHERE product_name LIKE ? OR description LIKE ? LIMIT 40");
                $term = '%' . addcslashes($keyword, '\\%_') . '%';
                $stmt->execute([$term, $term]);
                foreach ($stmt->fetchAll() as $result) {
                    $newProducts[$result['product_id']] = $result;
                }
            }

            foreach ($newProducts as $result) {
                $exists = false;
                foreach ($products as $product) {
                    if ($product['product_id'] == $result['product_id']) {
                        $exists = true;
                        break;
                    }
                }
                if (!$exists) {
                    $products[] = $result;
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>نتائج البحث - متجر AI</title>
    <link href="assets/vendor/bootstrap.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark bg-dark">
        <div class="container">
            <a class="navbar-brand fw-bold" href="index.php">متجر AI</a>
            <a href="index.php" class="btn btn-light">الرئيسية</a>
        </div>
    </nav>

    <div class="container mt-4">
        <h2>نتائج البحث عن: "<?= htmlspecialchars($query) ?>"</h2>
        
        <?php if ($geminiUsed && !empty($suggestions)): ?>
            <div class="alert alert-info">
                <strong>اقتراحات البحث:</strong> <?= htmlspecialchars($suggestions) ?>
            </div>
        <?php endif; ?>
        <?php if ($searchNotice): ?>
            <div class="alert alert-warning"><?= htmlspecialchars($searchNotice, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <div class="row mt-4">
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
                                <h5 class="card-title fw-bold"><?= htmlspecialchars($product['product_name']) ?></h5>
                                <p class="text-muted small"><?= htmlspecialchars(mb_substr((string) $product['description'], 0, 50), ENT_QUOTES, 'UTF-8') ?>...</p>
                                <p class="fw-bold text-primary fs-4">$<?= number_format($product['price'], 2) ?></p>
                                <a href="product.php?id=<?= $product['product_id'] ?>" class="btn btn-primary w-100">عرض التفاصيل</a>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="col-12">
                    <div class="alert alert-warning text-center">
                        <h4>لا توجد نتائج مطابقة لبحثك</h4>
                        <p>جرب البحث بكلمات أخرى أو تصفح المنتجات من الصفحة الرئيسية</p>
                        <a href="index.php" class="btn btn-primary">العودة للرئيسية</a>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <footer class="bg-dark text-light text-center py-3 mt-5">
        <div class="container">
            <p class="mb-0">© <?= date('Y') ?> متجر الذكاء الاصطناعي - مشروع تخرج</p>
        </div>
    </footer>
    <script src="assets/vendor/bootstrap.bundle.min.js"></script>
</body>
</html>