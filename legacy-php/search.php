<?php
// search.php - البحث عن المنتجات
session_start();
require_once 'config/database.php';
require_once 'api/gemini.php';

$conn = getConnection();
$query = isset($_GET['q']) ? trim($_GET['q']) : '';

$products = [];
$suggestions = '';
$geminiUsed = false;

if (!empty($query)) {
    // البحث باستخدام FULLTEXT (البحث الذكي)
    try {
        // أولاً نحاول البحث باستخدام LIKE العادي
        $stmt = $conn->prepare("SELECT * FROM products WHERE product_name LIKE ? OR description LIKE ?");
        $searchTerm = "%$query%";
        $stmt->execute([$searchTerm, $searchTerm]);
        $products = $stmt->fetchAll();
        
        // إذا كانت النتائج قليلة، نستخدم Gemini لتحسين البحث
        if (count($products) < 3) {
            $suggestions = suggestSearchKeywords($query);
            $geminiUsed = true;
            
            // البحث باستخدام الكلمات المقترحة من Gemini
            $keywords = explode(',', $suggestions);
            $newProducts = [];
            foreach ($keywords as $keyword) {
                $keyword = trim($keyword);
                if (!empty($keyword)) {
                    $stmt = $conn->prepare("SELECT * FROM products WHERE product_name LIKE ? OR description LIKE ?");
                    $term = "%$keyword%";
                    $stmt->execute([$term, $term]);
                    $results = $stmt->fetchAll();
                    foreach ($results as $result) {
                        // تجنب التكرار
                        $exists = false;
                        foreach ($newProducts as $np) {
                            if ($np['product_id'] == $result['product_id']) {
                                $exists = true;
                                break;
                            }
                        }
                        if (!$exists) {
                            $newProducts[] = $result;
                        }
                    }
                }
            }
            
            // دمج النتائج مع إزالة التكرار
            foreach ($newProducts as $np) {
                $exists = false;
                foreach ($products as $p) {
                    if ($p['product_id'] == $np['product_id']) {
                        $exists = true;
                        break;
                    }
                }
                if (!$exists) {
                    $products[] = $np;
                }
            }
        }
    } catch (Exception $e) {
        // إذا فشل البحث، نستخدم الطريقة العادية
        $stmt = $conn->prepare("SELECT * FROM products WHERE product_name LIKE ?");
        $searchTerm = "%$query%";
        $stmt->execute([$searchTerm]);
        $products = $stmt->fetchAll();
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
                                <p class="text-muted small"><?= mb_substr($product['description'], 0, 50) ?>...</p>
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
            <p class="mb-0">© 2024 متجر الذكاء الاصطناعي - مشروع تخرج</p>
        </div>
    </footer>
    <script src="assets/vendor/bootstrap.bundle.min.js"></script>
</body>
</html>