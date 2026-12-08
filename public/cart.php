<?php
// cart.php - Shopping cart
session_start();
require_once __DIR__ . '/../app/config/database.php';
$conn = getConnection();
verifyCsrf();
$checkout_error = '';
$checkout_success = '';

// Initialize the cart.
if (!isset($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

// Add a product to the cart.
if (isset($_GET['add'])) {
    $product_id = intval($_GET['add']);
    if (isset($_SESSION['cart'][$product_id])) {
        $_SESSION['cart'][$product_id]++;
    } else {
        $_SESSION['cart'][$product_id] = 1;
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
    foreach ($quantities as $product_id => $quantity) {
        $quantity = intval($quantity);
        if ($quantity > 0) {
            $_SESSION['cart'][$product_id] = $quantity;
        } else {
            unset($_SESSION['cart'][$product_id]);
        }
    }
    header("Location: cart.php");
    exit;
}

// Remove a product from the cart.
if (isset($_GET['remove'])) {
    $product_id = intval($_GET['remove']);
    unset($_SESSION['cart'][$product_id]);
    header("Location: cart.php");
    exit;
}

// Complete checkout for signed-in users only.
if (isset($_POST['checkout'])) {
    if (empty(STRIPE_SECRET_KEY) && APP_ENV === 'production') {
        $checkout_error = 'Online payments are not configured.';
    } else {
        header('Location: ' . (empty(STRIPE_SECRET_KEY) ? 'demo_payment.php' : 'checkout.php'));
        exit;
    }
}

if (false) {
    if (!isset($_SESSION['user_id'])) {
        $checkout_error = 'Please sign in before placing an order.';
    } elseif (empty($_SESSION['cart'])) {
        $checkout_error = 'Your cart is empty.';
    } else {
        try {
            $conn->beginTransaction();
            $ids = array_keys($_SESSION['cart']);
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $stmt = $conn->prepare("SELECT * FROM products WHERE product_id IN ($placeholders) FOR UPDATE");
            $stmt->execute($ids);
            $products = $stmt->fetchAll();
            $productsById = [];
            foreach ($products as $product) {
                $productsById[$product['product_id']] = $product;
            }

            $total = 0;
            foreach ($_SESSION['cart'] as $product_id => $quantity) {
                if (!isset($productsById[$product_id]) || $quantity > $productsById[$product_id]['quantity']) {
                    throw new RuntimeException('The requested quantity is no longer available.');
                }
                $total += $productsById[$product_id]['price'] * $quantity;
            }

            $stmt = $conn->prepare('INSERT INTO orders (user_id, total_price) VALUES (?, ?)');
            $stmt->execute([$_SESSION['user_id'], $total]);
            $order_id = $conn->lastInsertId();
            $detailStmt = $conn->prepare('INSERT INTO order_details (order_id, product_id, quantity, price) VALUES (?, ?, ?, ?)');
            $stockStmt = $conn->prepare('UPDATE products SET quantity = quantity - ? WHERE product_id = ?');
            foreach ($_SESSION['cart'] as $product_id => $quantity) {
                $detailStmt->execute([$order_id, $product_id, $quantity, $productsById[$product_id]['price']]);
                $stockStmt->execute([$quantity, $product_id]);
            }

            $conn->commit();
            $_SESSION['cart'] = [];
            $checkout_success = 'تم إنشاء الطلب رقم #' . $order_id . ' بنجاح.';
        } catch (Throwable $e) {
            if ($conn->inTransaction()) {
                $conn->rollBack();
            }
            $checkout_error = userFacingError(
                $e,
                'Cart checkout failed',
                ['The requested quantity is no longer available.'],
                'Unable to create the order. Please try again later.'
            );
        }
    }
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
                                        <a href="cart.php?remove=<?= $item['product']['product_id'] ?>" class="btn btn-danger btn-sm">حذف</a>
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
                    <button type="submit" name="checkout" class="btn btn-success btn-lg">إتمام الطلب</button>
                </div>
            </form>
        <?php endif; ?>
    </div>

    <footer class="bg-dark text-light text-center py-3 mt-5">
        <div class="container">
            <p class="mb-0">© 2024 متجر الذكاء الاصطناعي - مشروع تخرج</p>
        </div>
    </footer>
    <script src="assets/vendor/bootstrap.bundle.min.js"></script>
</body>
</html>