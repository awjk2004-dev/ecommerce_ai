<?php
// admin/products.php - Product management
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
$uploadDir = __DIR__ . '/../assets/uploads/';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

function saveProductImage(array $file, string $uploadDir): ?string {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 5 * 1024 * 1024 || !is_uploaded_file($file['tmp_name'])) {
        throw new RuntimeException('The image is invalid or larger than 5 MB.');
    }
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!isset($allowed[$mime])) {
        throw new RuntimeException('Allowed image formats are JPG, PNG, and WEBP.');
    }
    $dimensions = @getimagesize($file['tmp_name']);
    if ($dimensions === false || $dimensions[0] < 1 || $dimensions[1] < 1
        || $dimensions[0] > 8000 || $dimensions[1] > 8000
        || $dimensions[0] * $dimensions[1] > 50_000_000) {
        throw new RuntimeException('The image dimensions are invalid.');
    }
    $filename = bin2hex(random_bytes(12)) . '.' . $allowed[$mime];
    $targetPath = $uploadDir . $filename;

    // Re-encode when GD is available: strips EXIF/metadata and any appended payloads.
    if (function_exists('imagecreatefromstring')) {
        $image = @imagecreatefromstring((string) file_get_contents($file['tmp_name']));
        if ($image === false) {
            throw new RuntimeException('The image could not be validated.');
        }
        imagealphablending($image, false);
        imagesavealpha($image, true);
        $saved = match ($mime) {
            'image/png' => imagepng($image, $targetPath),
            'image/webp' => function_exists('imagewebp') && imagewebp($image, $targetPath, 85),
            default => imagejpeg($image, $targetPath, 85),
        };
        imagedestroy($image);
        if (!$saved) {
            @unlink($targetPath);
            throw new RuntimeException('Unable to save the image.');
        }
        return $filename;
    }

    if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
        throw new RuntimeException('Unable to save the image.');
    }
    return $filename;
}

$uploadedImage = null;
$oldImageToDelete = null;

function parseProductSpecifications(string $input): array {
    $specifications = [];
    $seenNames = [];
    $lines = preg_split('/\R/u', $input);
    if ($lines === false) {
        throw new RuntimeException('Invalid specification data.');
    }

    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '') {
            continue;
        }

        $parts = preg_split('/[:：]/u', $line, 2);
        if (!is_array($parts) || count($parts) !== 2) {
            throw new RuntimeException('Enter each specification as "Name: value".');
        }

        $name = trim($parts[0]);
        $value = trim($parts[1]);
        if ($name === '' || $value === '') {
            throw new RuntimeException('Each specification needs both a name and a value.');
        }
        $nameKey = mb_strtolower($name, 'UTF-8');
        if (isset($seenNames[$nameKey])) {
            throw new RuntimeException('Specification names must be unique.');
        }
        if (mb_strlen($name, 'UTF-8') > 100) {
            throw new RuntimeException('Specification names cannot exceed 100 characters.');
        }
        if (count($specifications) >= 30) {
            throw new RuntimeException('A product can have up to 30 specifications.');
        }

        $specifications[] = ['name' => $name, 'value' => $value];
        $seenNames[$nameKey] = true;
    }

    return $specifications;
}

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = $_POST['action'] ?? '';
        if ($action === 'save') {
            $id = intval($_POST['product_id'] ?? 0);
            $name = trim(is_string($_POST['product_name'] ?? null) ? $_POST['product_name'] : '');
            $description = trim(is_string($_POST['description'] ?? null) ? $_POST['description'] : '');
            $rawSpecifications = $_POST['specifications'] ?? '';
            if (!is_string($rawSpecifications)) {
                throw new RuntimeException('Invalid specification data.');
            }
            $specifications = parseProductSpecifications($rawSpecifications);
            $price = (float) ($_POST['price'] ?? 0);
            $quantity = max(0, intval($_POST['quantity'] ?? 0));
            if ($name === '' || $price < 0) {
                throw new RuntimeException('A product name and valid price are required.');
            }
            $uploadedImage = saveProductImage($_FILES['image'] ?? [], $uploadDir);
            $conn->beginTransaction();
            if ($id > 0) {
                $stmt = $conn->prepare('SELECT image FROM products WHERE product_id = ?');
                $stmt->execute([$id]);
                $oldImageToDelete = $stmt->fetchColumn();
                if ($uploadedImage) {
                    $stmt = $conn->prepare('UPDATE products SET product_name = ?, description = ?, price = ?, quantity = ?, image = ? WHERE product_id = ?');
                    $stmt->execute([$name, $description, $price, $quantity, $uploadedImage, $id]);
                } else {
                    $stmt = $conn->prepare('UPDATE products SET product_name = ?, description = ?, price = ?, quantity = ? WHERE product_id = ?');
                    $stmt->execute([$name, $description, $price, $quantity, $id]);
                }
                $productId = $id;
                $message = 'تم تعديل المنتج بنجاح.';
            } else {
                $stmt = $conn->prepare('INSERT INTO products (product_name, description, price, quantity, image) VALUES (?, ?, ?, ?, ?)');
                $stmt->execute([$name, $description, $price, $quantity, $uploadedImage]);
                $productId = (int) $conn->lastInsertId();
                $message = 'تمت إضافة المنتج بنجاح.';
            }
            $stmt = $conn->prepare('DELETE FROM product_specifications WHERE product_id = ?');
            $stmt->execute([$productId]);
            $stmt = $conn->prepare(
                'INSERT INTO product_specifications (product_id, specification_name, specification_value, sort_order)
                 VALUES (?, ?, ?, ?)'
            );
            foreach ($specifications as $index => $specification) {
                $stmt->execute([$productId, $specification['name'], $specification['value'], $index]);
            }
            $conn->commit();
            if ($uploadedImage !== null && $oldImageToDelete) {
                @unlink($uploadDir . basename($oldImageToDelete));
            }
            $uploadedImage = null;
            $oldImageToDelete = null;
        } elseif ($action === 'delete') {
            $id = intval($_POST['product_id'] ?? 0);
            $stmt = $conn->prepare('SELECT image FROM products WHERE product_id = ?');
            $stmt->execute([$id]);
            $image = $stmt->fetchColumn();
            $stmt = $conn->prepare('DELETE FROM products WHERE product_id = ?');
            $stmt->execute([$id]);
            if ($image) @unlink($uploadDir . basename($image));
            $message = 'تم حذف المنتج.';
        }
    }
} catch (Throwable $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    if ($uploadedImage !== null) {
        @unlink($uploadDir . basename($uploadedImage));
    }
    $error = userFacingError(
        $e,
        'Admin product operation failed',
        [
            'The image is invalid or larger than 5 MB.',
            'Allowed image formats are JPG, PNG, and WEBP.',
            'The image dimensions are invalid.',
            'The image could not be validated.',
            'Unable to save the image.',
            'A product name and valid price are required.',
            'Invalid specification data.',
            'Enter each specification as "Name: value".',
            'Each specification needs both a name and a value.',
            'Specification names must be unique.',
            'Specification names cannot exceed 100 characters.',
            'A product can have up to 30 specifications.',
        ],
        'Unable to save the changes. Check the form and try again.'
    );
}

$editProduct = null;
$editSpecifications = [];
if (isset($_GET['edit'])) {
    $stmt = $conn->prepare('SELECT * FROM products WHERE product_id = ?');
    $stmt->execute([intval($_GET['edit'])]);
    $editProduct = $stmt->fetch();
    if ($editProduct) {
        $stmt = $conn->prepare(
            'SELECT specification_name, specification_value
             FROM product_specifications
             WHERE product_id = ?
             ORDER BY sort_order, specification_id'
        );
        $stmt->execute([$editProduct['product_id']]);
        $editSpecifications = $stmt->fetchAll();
    }
}
$specificationText = implode("\n", array_map(
    static fn(array $specification): string => $specification['specification_name'] . ': ' . $specification['specification_value'],
    $editSpecifications
));
$products = $conn->query('SELECT * FROM products ORDER BY created_at DESC LIMIT 500')->fetchAll();
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إدارة المنتجات - متجر AI</title>
    <link href="../assets/vendor/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
</head>
<body>
<nav class="navbar navbar-dark"><div class="container"><a class="navbar-brand fw-bold" href="index.php">لوحة التحكم</a><div><a href="../index.php" class="btn btn-outline-light me-2">المتجر</a><form method="POST" action="../logout.php" class="d-inline"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') ?>"><button type="submit" class="btn btn-danger">خروج</button></form></div></div></nav>
<main class="container mt-4 mb-5">
    <div class="d-flex justify-content-between align-items-center mb-4"><div><span class="eyebrow text-muted">Admin workspace</span><h1>إدارة المنتجات</h1></div><a href="index.php" class="btn btn-outline-primary">العودة للوحة</a></div>
    <?php if ($message): ?><div class="alert alert-success"><?= htmlspecialchars($message) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>
    <div class="card mb-4"><div class="card-body">
        <h3><?= $editProduct ? 'تعديل المنتج' : 'إضافة منتج جديد' ?></h3>
        <form method="POST" enctype="multipart/form-data" class="row g-3">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()) ?>">
            <input type="hidden" name="action" value="save"><input type="hidden" name="product_id" value="<?= $editProduct['product_id'] ?? 0 ?>">
            <div class="col-md-6"><label class="form-label">اسم المنتج</label><input class="form-control" name="product_name" required value="<?= htmlspecialchars($editProduct['product_name'] ?? '') ?>"></div>
            <div class="col-md-3"><label class="form-label">السعر</label><input class="form-control" type="number" step="0.01" min="0" name="price" required value="<?= htmlspecialchars($editProduct['price'] ?? '') ?>"></div>
            <div class="col-md-3"><label class="form-label">المخزون</label><input class="form-control" type="number" min="0" name="quantity" required value="<?= htmlspecialchars($editProduct['quantity'] ?? 0) ?>"></div>
            <div class="col-12"><label class="form-label">الوصف</label><textarea class="form-control" name="description" rows="3"><?= htmlspecialchars($editProduct['description'] ?? '') ?></textarea></div>
            <div class="col-12"><label class="form-label">مواصفات المنتج</label><textarea class="form-control" name="specifications" rows="5" placeholder="الشاشة: 6.8 بوصة&#10;الكاميرا: 200 ميجابكسل"><?= htmlspecialchars($specificationText, ENT_QUOTES, 'UTF-8') ?></textarea><div class="form-text">أدخل مواصفة واحدة في كل سطر بصيغة: الاسم: القيمة. هذا الحقل اختياري.</div></div>
            <div class="col-md-8"><label class="form-label">صورة المنتج (JPG, PNG, WEBP - حتى 5MB)</label><input class="form-control" type="file" name="image" accept="image/jpeg,image/png,image/webp"></div>
            <div class="col-12"><button class="btn btn-primary" type="submit">حفظ المنتج</button><?php if ($editProduct): ?><a href="products.php" class="btn btn-outline-secondary ms-2">إلغاء التعديل</a><?php endif; ?></div>
        </form>
    </div></div>
    <div class="card"><div class="card-body"><h3>المنتجات الحالية</h3><div class="table-responsive"><table class="table align-middle"><thead><tr><th>الصورة</th><th>المنتج</th><th>السعر</th><th>المخزون</th><th>الإجراءات</th></tr></thead><tbody>
    <?php foreach ($products as $product): ?><tr><td><?php if ($product['image']): ?><img class="admin-product-image" src="../assets/uploads/<?= htmlspecialchars($product['image']) ?>" alt=""><?php else: ?>لا توجد صورة<?php endif; ?></td><td><?= htmlspecialchars($product['product_name']) ?></td><td>$<?= number_format($product['price'], 2) ?></td><td><?= $product['quantity'] ?></td><td><a class="btn btn-sm btn-outline-primary" href="products.php?edit=<?= $product['product_id'] ?>">تعديل</a><form method="POST" class="d-inline" onsubmit="return confirm('حذف هذا المنتج؟');"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()) ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="product_id" value="<?= $product['product_id'] ?>"><button class="btn btn-sm btn-outline-danger">حذف</button></form></td></tr><?php endforeach; ?>
    </tbody></table></div></div></div>
</main>
</body>
</html>
