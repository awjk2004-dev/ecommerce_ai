<?php
// product.php - Product details
require_once __DIR__ . '/../app/config/session.php';
require_once __DIR__ . '/../app/config/database.php';
require_once __DIR__ . '/../app/services/gemini.php';
verifyCsrf();

$product_id = filter_var(
    $_GET['id'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

if ($product_id === false) {
    header('Location: index.php');
    exit;
}

$conn = getConnection();
// Load the product.
$stmt = $conn->prepare("SELECT * FROM products WHERE product_id = ?");
$stmt->execute([$product_id]);
$product = $stmt->fetch();

if (!$product) {
    header('Location: index.php');
    exit;
}

$stmt = $conn->prepare(
    'SELECT specification_name, specification_value
     FROM product_specifications
     WHERE product_id = ?
     ORDER BY sort_order, specification_id'
);
$stmt->execute([$product_id]);
$specifications = $stmt->fetchAll();

// Handle a new review submission.
$review_error = '';
$review_success = ($_GET['reviewed'] ?? '') === '1';
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['submit_review'])) {
    if (!isset($_SESSION['user_id'])) {
        http_response_code(401);
        $review_error = 'Please sign in to leave a review.';
    } else {
        $rating = filter_var($_POST['rating'] ?? null, FILTER_VALIDATE_INT);
        $comment = trim(is_string($_POST['comment'] ?? null) ? $_POST['comment'] : '');
    }

    if ($review_error === '' && ($rating === false || $rating < 1 || $rating > 5 || $comment === '' || mb_strlen($comment, 'UTF-8') > 2000)) {
        http_response_code(422);
        $review_error = 'Enter a rating from 1 to 5 and a valid comment.';
    } elseif ($review_error === '') {
        $user_id = $_SESSION['user_id'];
        // Analyze sentiment using Gemini.
        $sentiment = analyzeSentiment($comment);
        
        $stmt = $conn->prepare("INSERT INTO reviews (user_id, product_id, rating, comment, sentiment) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE rating = VALUES(rating), comment = VALUES(comment), sentiment = VALUES(sentiment), created_at = NOW()");
        $stmt->execute([$user_id, $product_id, $rating, $comment, $sentiment]);
        
        header("Location: product.php?id=$product_id&reviewed=1");
        exit;
    }
}

// Load product reviews.
$stmt = $conn->prepare("SELECT r.*, u.name FROM reviews r JOIN users u ON r.user_id = u.user_id WHERE r.product_id = ? ORDER BY r.created_at DESC LIMIT 100");
$stmt->execute([$product_id]);
$reviews = $stmt->fetchAll();

// Calculate the average rating.
$avgRating = 0;
$reviewCount = count($reviews);
if ($reviewCount > 0) {
    $totalRating = array_sum(array_column($reviews, 'rating'));
    $avgRating = round($totalRating / $reviewCount, 1);
}

// Load related products. Products are selected randomly in this implementation.
$stmt = $conn->prepare("SELECT * FROM products WHERE product_id != ? ORDER BY RAND() LIMIT 4");
$stmt->execute([$product_id]);
$relatedProducts = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($product['product_name']) ?> - متجر AI</title>
    <link href="assets/vendor/bootstrap.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
</head>
<body>
    <!-- Top navigation, shared with index.php -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-dark">
        <div class="container">
            <a class="navbar-brand fw-bold" href="index.php">متجر AI</a>
            <div class="ms-auto">
                <a href="cart.php" class="btn btn-outline-light me-2">السلة</a>
                <a href="index.php" class="btn btn-light">الرئيسية</a>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <!-- Product details -->
        <div class="row">
            <div class="col-md-5">
                <div class="card">
                    <div class="card-body text-center p-5">
                        <?php if (!empty($product['image'])): ?>
                            <img src="<?= htmlspecialchars(productImageUrl($product['image'], $product['product_id'])) ?>" onerror="this.onerror=null;this.src='<?= htmlspecialchars(productImageFallback($product['image'], $product['product_id'])) ?>';" class="product-image" alt="<?= htmlspecialchars($product['product_name']) ?>">
                        <?php else: ?><span class="display-1">منتج</span><?php endif; ?>
                    </div>
                </div>
            </div>
            <div class="col-md-7">
                <h1><?= htmlspecialchars($product['product_name']) ?></h1>
                <div class="mb-2">
                    <?php for($i = 1; $i <= 5; $i++): ?>
                        <span class="fs-5 <?= $i <= floor($avgRating) ? 'text-warning' : 'text-secondary' ?>">⭐</span>
                    <?php endfor; ?>
                    <span class="text-muted">(<?= $reviewCount ?> تقييمات)</span>
                </div>
                <p class="lead"><?= htmlspecialchars($product['description']) ?></p>
                <p class="fw-bold fs-2 text-primary">$<?= number_format($product['price'], 2) ?></p>
                <p>المتبقي: <span class="fw-bold <?= $product['quantity'] > 0 ? 'text-success' : 'text-danger' ?>"><?= $product['quantity'] ?></span> وحدة</p>
                
                <?php if ($product['quantity'] > 0): ?>
                    <form method="POST" action="cart.php"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="add" value="<?= (int) $product['product_id'] ?>"><button type="submit" class="btn btn-success btn-lg w-100">أضف للسلة</button></form>
                <?php else: ?>
                    <button class="btn btn-secondary btn-lg w-100" disabled>نفذ من المخزون</button>
                <?php endif; ?>
                
                <!-- Gemini-powered description improvement -->
                <div class="mt-3">
                    <button class="btn btn-outline-primary" onclick="improveDescription(<?= $product['product_id'] ?>)">
                        حسّن الوصف بالذكاء الاصطناعي
                    </button>
                    <div id="improvedDescription" class="mt-2 alert alert-info d-none"></div>
                </div>
            </div>
        </div>

        <?php if ($specifications): ?>
            <section class="product-specifications card mt-4" aria-labelledby="product-specifications-heading">
                <div class="card-body">
                    <h2 class="h4 mb-3" id="product-specifications-heading">مواصفات المنتج</h2>
                    <div class="table-responsive">
                        <table class="table table-striped align-middle mb-0">
                            <tbody>
                                <?php foreach ($specifications as $specification): ?>
                                    <tr>
                                        <th scope="row"><?= htmlspecialchars($specification['specification_name'], ENT_QUOTES, 'UTF-8') ?></th>
                                        <td><?= nl2br(htmlspecialchars($specification['specification_value'], ENT_QUOTES, 'UTF-8')) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>
        <?php endif; ?>

        <hr>

        <!-- Reviews -->
        <div class="row mt-4">
            <div class="col-md-8">
                <h3>التقييمات <span class="badge bg-secondary"><?= $reviewCount ?></span></h3>
                
                <?php if ($review_success): ?>
                    <div class="alert alert-success">تمت إضافة تقييمك بنجاح.</div>
                <?php endif; ?>
                
                <?php if (count($reviews) > 0): ?>
                    <?php foreach($reviews as $review): ?>
                        <div class="card mb-2">
                            <div class="card-body">
                                <div class="d-flex justify-content-between">
                                    <div>
                                        <span class="fw-bold"><?= htmlspecialchars($review['name']) ?></span>
                                        <span class="ms-2">
                                            <?php for($i = 1; $i <= 5; $i++): ?>
                                                <span class="fs-6 <?= $i <= $review['rating'] ? 'text-warning' : 'text-secondary' ?>">⭐</span>
                                            <?php endfor; ?>
                                        </span>
                                    </div>
                                    <div>
                                        <?php if($review['sentiment'] == 'positive'): ?>
                                            <span class="badge bg-success">إيجابي</span>
                                        <?php elseif($review['sentiment'] == 'negative'): ?>
                                            <span class="badge bg-danger">سلبي</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary">محايد</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <p class="mt-2 mb-0"><?= htmlspecialchars($review['comment']) ?></p>
                                <small class="text-muted"><?= $review['created_at'] ?></small>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="alert alert-secondary">لا توجد تقييمات لهذا المنتج. كن أول من يقيم.</div>
                <?php endif; ?>

                <!-- New review form -->
                <div class="card mt-4">
                    <div class="card-body">
                        <h4>✍️ أضف تقييمك</h4>
                        <?php if ($review_error): ?>
                            <div class="alert alert-danger"><?= htmlspecialchars($review_error, ENT_QUOTES, 'UTF-8') ?></div>
                        <?php endif; ?>
                        <form method="POST">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()) ?>">
                            <div class="mb-3">
                                <label class="form-label">التقييم</label>
                                <select name="rating" id="rating" class="form-select" required>
                                    <option value="5">5 - ممتاز ⭐⭐⭐⭐⭐</option>
                                    <option value="4">4 - جيد جداً ⭐⭐⭐⭐</option>
                                    <option value="3">3 - جيد ⭐⭐⭐</option>
                                    <option value="2">2 - سيئ ⭐⭐</option>
                                    <option value="1">1 - سيئ جداً ⭐</option>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">تعليقك</label>
                                <textarea name="comment" class="form-control" rows="3" placeholder="اكتب رأيك في المنتج..." required></textarea>
                            </div>
                            <div class="rating-preview mb-3" aria-label="التقييم المختار">
                                <span data-rating="1">★</span><span data-rating="2">★</span><span data-rating="3">★</span><span data-rating="4">★</span><span data-rating="5">★</span>
                            </div>
                            <button type="submit" name="submit_review" class="btn btn-primary">إرسال التقييم</button>
                        </form>
                        <small class="text-muted">سيتم تحليل مشاعرك تلقائياً باستخدام الذكاء الاصطناعي Gemini</small>
                    </div>
                </div>
            </div>

            <!-- Related products -->
            <div class="col-md-4">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h4 class="mb-0">قد يعجبك أيضاً</h4>
                    <button type="button" class="btn btn-sm btn-outline-primary" onclick="refreshRelatedProducts()">تحديث</button>
                </div>
                <?php foreach($relatedProducts as $related): ?>
                    <div class="card mb-2">
                        <div class="card-body">
                            <?php if (!empty($related['image'])): ?>
                                <img src="<?= htmlspecialchars(productImageUrl($related['image'], $related['product_id'])) ?>" onerror="this.onerror=null;this.src='<?= htmlspecialchars(productImageFallback($related['image'], $related['product_id'])) ?>';" class="related-product-image" alt="<?= htmlspecialchars($related['product_name']) ?>">
                            <?php endif; ?>
                            <h6><?= htmlspecialchars($related['product_name']) ?></h6>
                            <p class="fw-bold text-primary">$<?= number_format($related['price'], 2) ?></p>
                            <a href="product.php?id=<?= $related['product_id'] ?>" class="btn btn-sm btn-outline-primary">عرض</a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <footer class="bg-dark text-light text-center py-3 mt-5">
        <div class="container">
            <p class="mb-0">© <?= date('Y') ?> متجر الذكاء الاصطناعي - مشروع تخرج</p>
        </div>
    </footer>

    <script>
        const csrfToken = <?= json_encode(csrfToken()) ?>;
        function improveDescription(productId) {
            const div = document.getElementById('improvedDescription');
            div.classList.remove('d-none');
            div.textContent = '⏳ جاري تحسين الوصف باستخدام الذكاء الاصطناعي...';
            
            fetch('api/improve_description.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: new URLSearchParams({product_id: productId, csrf_token: csrfToken})
            })
                .then(async response => {
                    const data = await response.json().catch(() => null);
                    if (!response.ok || !data || data.error) {
                        throw new Error(data?.error || 'Description improvement is currently unavailable. Please try again later.');
                    }
                    if (typeof data.description !== 'string' || !data.description.trim()) {
                        throw new Error('The service returned an invalid description. Please try again later.');
                    }
                    return data;
                })
                .then(data => {
                    div.textContent = data.description;
                    div.classList.remove('alert-info', 'alert-danger');
                    div.classList.add('alert-success');
                })
                .catch(error => {
                    div.textContent = error instanceof TypeError
                        ? 'Unable to connect to the service. Please try again later.'
                        : (error.message || 'Description improvement is currently unavailable. Please try again later.');
                    div.classList.remove('alert-info');
                    div.classList.add('alert-danger');
                });
        }

        function refreshRelatedProducts() {
            window.location.href = `product.php?id=<?= $product_id ?>&refresh=${Date.now()}`;
        }

        const ratingSelect = document.getElementById('rating');
        const ratingStars = document.querySelectorAll('.rating-preview span');
        function updateRatingPreview(value) {
            ratingStars.forEach(star => star.classList.toggle('active', Number(star.dataset.rating) <= Number(value)));
        }
        ratingSelect.addEventListener('change', () => updateRatingPreview(ratingSelect.value));
        updateRatingPreview(ratingSelect.value);
    </script>
    <script src="assets/vendor/bootstrap.bundle.min.js"></script>
</body>
</html>