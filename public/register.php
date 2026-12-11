<?php
// register.php - Create a new account
require_once __DIR__ . '/../app/config/session.php';
require_once __DIR__ . '/../app/config/database.php';
verifyCsrf();

if (isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $name = trim(is_string($_POST['name'] ?? null) ? $_POST['name'] : '');
    $email = mb_strtolower(trim(is_string($_POST['email'] ?? null) ? $_POST['email'] : ''), 'UTF-8');
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $confirm_password = is_string($_POST['confirm_password'] ?? null) ? $_POST['confirm_password'] : '';
    $registerRateKey = 'register:' . clientIpAddress();

    if (empty($name) || empty($email) || empty($password)) {
        $error = 'Please complete all required fields.';
    } elseif (mb_strlen($name, 'UTF-8') < 2 || mb_strlen($name, 'UTF-8') > 100
        || filter_var($email, FILTER_VALIDATE_EMAIL) === false || mb_strlen($email, 'UTF-8') > 100) {
        $error = 'Please provide a valid name and email address.';
    } elseif ($password !== $confirm_password) {
        $error = 'The passwords do not match.';
    } elseif (strlen($password) < 10) {
        $error = 'The password must be at least 10 characters long.';
    } elseif (rateLimitIsExceeded($registerRateKey, 5, 3600)) {
        http_response_code(429);
        $error = 'Too many registration attempts. Please try again later.';
    } else {
        $conn = getConnection();

        // Check whether the email address is already registered (generic message, no enumeration).
        $stmt = $conn->prepare("SELECT * FROM users WHERE email = ?");
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            $error = 'Unable to complete registration. Please check your details and try again.';
        } else {
            // Hash the password and create the user.
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("INSERT INTO users (name, email, password, user_type) VALUES (?, ?, ?, 'customer')");
            if ($stmt->execute([$name, $email, $hashed_password])) {
                rateLimitRecord($registerRateKey, 3600);
                $success = '✅ تم إنشاء الحساب بنجاح! يمكنك تسجيل الدخول الآن';
            } else {
                $error = 'Unable to create your account. Please try again later.';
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
    <title>إنشاء حساب - متجر AI</title>
    <link href="assets/vendor/bootstrap.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
</head>
<body>
    <div class="container mt-5">
        <div class="row justify-content-center">
            <div class="col-md-5">
                <div class="card shadow">
                    <div class="card-header bg-success text-white text-center">
                        <h3>إنشاء حساب جديد</h3>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($error)): ?>
                            <div class="alert alert-danger"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
                        <?php endif; ?>
                        <?php if (!empty($success)): ?>
                            <div class="alert alert-success"><?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?></div>
                        <?php endif; ?>
                        
                        <form method="POST">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()) ?>">
                            <div class="mb-3">
                                <label class="form-label">الاسم الكامل</label>
                                <input type="text" name="name" class="form-control" placeholder="أحمد محمد" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">البريد الإلكتروني</label>
                                <input type="email" name="email" class="form-control" placeholder="ahmed@email.com" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">كلمة المرور</label>
                                <input type="password" name="password" class="form-control" placeholder="********" required minlength="10">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">تأكيد كلمة المرور</label>
                                <input type="password" name="confirm_password" class="form-control" placeholder="********" required>
                            </div>
                            <button type="submit" class="btn btn-success w-100">إنشاء الحساب</button>
                        </form>
                        
                        <div class="text-center mt-3">
                            <p>لديك حساب بالفعل؟ <a href="login.php">تسجيل الدخول</a></p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <script src="assets/vendor/bootstrap.bundle.min.js"></script>
</body>
</html>