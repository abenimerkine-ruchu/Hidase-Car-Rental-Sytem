<?php
require_once __DIR__ . '/../../../backend/db.php';
require_once __DIR__ . '/../../../backend/auth.php';
require_once __DIR__ . '/../../../backend/helpers.php';
require_once __DIR__ . '/../../layout/layout.php';

require_login($pdo);
$msg = $err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = isset($_POST['action']) ? $_POST['action'] : '';

    if ($action === 'profile') {
        $name = isset($_POST['name']) ? trim($_POST['name']) : '';
        $phone = isset($_POST['phone']) ? trim($_POST['phone']) : '';
        $address = isset($_POST['address']) ? trim($_POST['address']) : '';
        $licNo = isset($_POST['driver_license_no']) ? strtoupper(trim($_POST['driver_license_no'])) : '';
        $licExp = isset($_POST['driver_license_expiry']) ? trim($_POST['driver_license_expiry']) : '';

        if ($name === '') {
            $err = 'Name is required.';
        } elseif ($licExp !== '' && !valid_date($licExp)) {
            $err = 'Invalid license expiry date.';
        } else {
            $pdo->prepare("UPDATE users SET name = ?, phone = ?, address = ?, driver_license_no = ?, driver_license_expiry = ? WHERE id = ?")
                ->execute([$name, $phone, $address, $licNo ?: null, $licExp ?: null, user_id()]);
            $_SESSION['user_name'] = $name;
            $msg = 'Profile saved.';
        }
    }

    if ($action === 'password') {
        $old = isset($_POST['current_password']) ? $_POST['current_password'] : '';
        $new = isset($_POST['new_password']) ? $_POST['new_password'] : '';
        $new2 = isset($_POST['confirm_password']) ? $_POST['confirm_password'] : '';
        $s = $pdo->prepare("SELECT password_hash FROM users WHERE id = ?");
        $s->execute([user_id()]);
        if (!password_verify($old, $s->fetchColumn())) {
            $err = 'Current password is incorrect.';
        } elseif (strlen($new) < 8 || $new !== $new2) {
            $err = 'New password must be at least 8 characters and match.';
        } else {
            $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?")->execute([password_hash($new, PASSWORD_DEFAULT), user_id()]);
            $msg = 'Password updated.';
        }
    }
}

$s = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$s->execute([user_id()]);
$u = $s->fetch();

page_start('Profile');
?>
<div class="page-head">
    <div>
        <span class="eyebrow">Account</span>
        <h1>My Profile</h1>
    </div>
    <span class="badge badge-ok"><?php echo e(ucfirst($u['role'])); ?></span>
</div>

<?php if ($msg): ?><div class="alert alert-ok"><?php echo e($msg); ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-err"><?php echo e($err); ?></div><?php endif; ?>

<div class="grid-2">
    <div class="card">
        <h3 class="mb-2">Details</h3>
        <form method="POST">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="profile">
            <div class="field"><label>Name</label><input type="text" name="name" value="<?php echo e($u['name']); ?>" required></div>
            <div class="field"><label>Email (read only)</label><input type="email" value="<?php echo e($u['email']); ?>" disabled></div>
            <div class="field"><label>Phone</label><input type="text" name="phone" value="<?php echo e($u['phone']); ?>"></div>
            <div class="field"><label>Address</label><input type="text" name="address" value="<?php echo e($u['address']); ?>"></div>
            <div class="form-grid">
                <div class="field"><label>Driver License No.</label><input type="text" name="driver_license_no" value="<?php echo e($u['driver_license_no']); ?>"></div>
                <div class="field"><label>License Expiry</label><input type="date" name="driver_license_expiry" value="<?php echo e($u['driver_license_expiry']); ?>"></div>
            </div>
            <p class="muted small mb-2">FIN: <?php echo e($u['fin_masked'] ?: 'N/A'); ?></p>
            <button type="submit" class="btn">Save Changes</button>
        </form>
    </div>

    <div class="card">
        <h3 class="mb-2">Change Password</h3>
        <form method="POST">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="password">
            <div class="field"><label>Current Password</label><input type="password" name="current_password" required></div>
            <div class="field"><label>New Password (min 8 chars)</label><input type="password" name="new_password" minlength="8" required></div>
            <div class="field"><label>Confirm Password</label><input type="password" name="confirm_password" minlength="8" required></div>
            <button type="submit" class="btn btn-light">Update Password</button>
        </form>
    </div>
</div>
<?php page_end(); ?>
