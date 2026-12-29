<?php
require_once __DIR__ . '/../../../backend/db.php';
require_once __DIR__ . '/../../../backend/auth.php';
require_once __DIR__ . '/../../../backend/helpers.php';
require_once __DIR__ . '/../../layout/layout.php';

if (is_logged_in()) redirect(home_for_role());

$error = '';
$name = $email = $phone = $address = $licNo = $licExp = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $name = isset($_POST['name']) ? trim($_POST['name']) : '';
    $email = isset($_POST['email']) ? strtolower(trim($_POST['email'])) : '';
    $phone = isset($_POST['phone']) ? trim($_POST['phone']) : '';
    $fin = isset($_POST['fin']) ? trim($_POST['fin']) : '';
    $address = isset($_POST['address']) ? trim($_POST['address']) : '';
    $licNo = isset($_POST['driver_license_no']) ? strtoupper(trim($_POST['driver_license_no'])) : '';
    $licExp = isset($_POST['driver_license_expiry']) ? trim($_POST['driver_license_expiry']) : '';
    $pw = isset($_POST['password']) ? $_POST['password'] : '';
    $pw2 = isset($_POST['confirm_password']) ? $_POST['confirm_password'] : '';

    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Enter your name and a valid email.';
    } elseif (!valid_fin($fin)) {
        $error = 'FIN must be exactly 14 digits.';
    } elseif ($licExp !== '' && !valid_date($licExp)) {
        $error = 'Enter a valid license expiry date.';
    } elseif (strlen($pw) < 8 || $pw !== $pw2) {
        $error = 'Password must be at least 8 characters and match.';
    } else {
        try {
            $s = $pdo->prepare("
                INSERT INTO users (name, email, phone, fin_hash, fin_masked, driver_license_no, driver_license_expiry, address, password_hash, role)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'customer')
            ");
            $s->execute([$name, $email, $phone, hash_fin($fin), mask_fin($fin), $licNo ?: null, $licExp ?: null, $address, password_hash($pw, PASSWORD_DEFAULT)]);
            notify($pdo, (int)$pdo->lastInsertId(), 'Welcome!', 'Your customer account is ready.');
            redirect('frontend/pages/auth/login.php?registered=1');
        } catch (PDOException $ex) {
            if ($ex->getCode() == 23000) {
                $error = 'That email or 14-digit FIN is already registered.';
            } else {
                $error = 'Could not register account.';
            }
        }
    }
}

page_start('Register');
?>
<div class="card auth-box wide">
    <div class="text-center mb-2">
        <img src="<?php echo e(url('frontend/images/hidase-logo.svg')); ?>" alt="Hidase" class="auth-logo">
        <h2>Create Customer Account</h2>
    </div>

    <?php if ($error): ?><div class="alert alert-err"><?php echo e($error); ?></div><?php endif; ?>

    <form method="POST">
        <?php echo csrf_field(); ?>
        <div class="form-grid">
            <div class="field"><label>Full Name</label><input type="text" name="name" value="<?php echo e($name); ?>" required></div>
            <div class="field"><label>Email</label><input type="email" name="email" value="<?php echo e($email); ?>" required></div>
            <div class="field"><label>Phone</label><input type="text" name="phone" value="<?php echo e($phone); ?>" placeholder="+2519..." required></div>
            <div class="field"><label>14-Digit FIN</label><input type="text" name="fin" pattern="\d{14}" maxlength="14" required></div>
            <div class="field"><label>Driver License No. (optional)</label><input type="text" name="driver_license_no" value="<?php echo e($licNo); ?>"></div>
            <div class="field"><label>License Expiry (optional)</label><input type="date" name="driver_license_expiry" value="<?php echo e($licExp); ?>"></div>
        </div>
        <div class="field"><label>Address</label><input type="text" name="address" value="<?php echo e($address); ?>" required></div>
        <div class="form-grid">
            <div class="field"><label>Password (min 8 chars)</label><input type="password" name="password" minlength="8" required></div>
            <div class="field"><label>Confirm Password</label><input type="password" name="confirm_password" minlength="8" required></div>
        </div>
        <button type="submit" class="btn btn-block">Create Account</button>
    </form>
    <p class="muted text-center mt-2">Already have an account? <a href="login.php">Login</a></p>
</div>
<?php page_end(); ?>
