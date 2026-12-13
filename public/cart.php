<?php
// cart.php - Shopping cart
require_once __DIR__ . '/../app/config/session.php';
require_once __DIR__ . '/../app/config/database.php';
$conn = getConnection();
verifyCsrf();
$checkout_error = '';
$checkout_success = '';

// Initialize the cart.
if (!isset($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

$checkoutTarget = !empty(STRIPE_SECRET_KEY) ? 'checkout.php' : 'demo_payment.php';
$checkoutUnavailable = empty(STRIPE_SECRET_KEY)
    && (APP_ENV === 'production' || !DEMO_PAYMENT_ENABLED);

// Add a product to the cart (POST + CSRF, verified at the top of this page).
if (isset($_POST['add'])) {
    $product_id = filter_var($_POST['add'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($product_id !== false) {
        if (isset($_SESSION['cart'][$product_id])) {
            $_SESSION['cart'][$product_id]++;
        } else {
            $_SESSION['cart'][$product_id] = 1;
        }
    }
    header("Location: cart.php");
    exit;
}

// Update item quantities.
if (isset($_POST['update_cart'])) {
    $quantities = $_POST['quantities'] ?? [];
    if (!is_array($quantities)) {
        http_response_code(400);
        exit('Invalid cart update data.');
    }
    foreach ($quantities as $key => $quantity) {
        $product_id = filter_var($key, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($product_id === false) {
            continue;
        }
        $quantity = intval($quantity);
        if ($quantity > 999999) {
            $quantity = 999999;
        }
        if ($quantity > 0) {
            $_SESSION['cart'][$product_id] = $quantity;
        } else {
            unset($_SESSION['cart'][$product_id]);
        }
    }
    header("Location: cart.php");
    exit;
}

// Remove a product from the cart (POST + CSRF).
if (isset($_POST['remove'])) {
    $product_id = filter_var($_POST['remove'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($product_id !== false) {
        unset($_SESSION['cart'][$product_id]);
    }
    header("Location: cart.php");
    exit;
}

// Load cart product details.
$cart_items = [];
$total = 0;

if (!empty($_SESSION['cart'])) {
    $ids = array_keys($_SESSION['cart']);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $conn->prepare("SELECT * FROM products WHERE product_id IN ($placeholders)");
    $stmt->execute($ids);
    $products = $stmt->fetchAll();
    
    foreach ($products as $product) {
        $product_id = $product['product_id'];
        $quantity = $_SESSION['cart'][$product_id];
        $subtotal = $product['price'] * $quantity;
        $total += $subtotal;
        $cart_items[] = [
            'product' => $product,
            'quantity' => $quantity,
            'subtotal' => $subtotal
        ];
    }
}
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>سلة المشتريات - متجر AI</title>
    <link href="assets/vendor/bootstrap.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark bg-dark">
        <div class="container">
            <a class="navbar-brand fw-bold" href="index.php">متجر AI</a>
            <a href="index.php" class="btn btn-light">استمرار التسوق</a>
        </div>
    </nav>

    <div class="container mt-4">
        <h2>سلة المشتريات</h2>

        <?php if (!empty($checkout_error)): ?>
            <div class="alert alert-danger"><?= htmlspecialchars($checkout_error) ?></div>
        <?php endif; ?>
        <?php if (!empty($checkout_success)): ?>
            <div class="alert alert-success"><?= htmlspecialchars($checkout_success) ?></div>
        <?php endif; ?>
        
        <?php if (empty($cart_items)): ?>
            <div class="alert alert-info text-center">
                <h4>سلة المشتريات فارغة</h4>
                <p>تصفح المنتجات وأضف ما يعجبك</p>
                <a href="index.php" class="btn btn-primary">تسوق الآن</a>
            </div>
        <?php else: ?>
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()) ?>">
                <div class="table-responsive">
                    <table class="table table-bordered">
                        <thead class="table-dark">
                            <tr>
                                <th>المنتج</th>
                                <th>السعر</th>
                                <th>الكمية</th>
                                <th>الإجمالي</th>
                                <th>الإجراء</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach($cart_items as $item): ?>
                                <tr>
                                    <td><?= htmlspecialchars($item['product']['product_name']) ?></td>
                                    <td>$<?= number_format($item['product']['price'], 2) ?></td>
                                    <td>
                                        <input type="number" name="quantities[<?= $item['product']['product_id'] ?>]" 
                                               value="<?= $item['quantity'] ?>" min="0" class="form-control" style="width:80px">
                                    </td>
                                    <td>$<?= number_format($item['subtotal'], 2) ?></td>
                                    <td>
                                        <button type="submit" name="remove" value="<?= (int) $item['product']['product_id'] ?>" formaction="cart.php" class="btn btn-danger btn-sm">حذف</button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr class="table-primary fw-bold">
                                <td colspan="3" class="text-end">المجموع الكلي</td>
                                <td colspan="2">$<?= number_format($total, 2) ?></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                
                <div class="d-flex justify-content-between">
                    <button type="submit" name="update_cart" class="btn btn-warning">تحديث السلة</button>
                </div>
            </form>
            <?php if ($checkoutUnavailable): ?>
                <div class="alert alert-warning text-end">Online payments are not configured.</div>
            <?php else: ?>
                <form method="POST" action="<?= $checkoutTarget ?>" class="text-end">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                    <button type="submit" name="checkout" class="btn btn-success btn-lg">إتمام الطلب</button>
                </form>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <footer class="bg-dark text-light text-center py-3 mt-5">
        <div class="container">
            <p class="mb-0">© <?= date('Y') ?> متجر الذكاء الاصطناعي - مشروع تخرج</p>
        </div>
    </footer>
    <script src="assets/vendor/bootstrap.bundle.min.js"></script>
</body>
</html>