<?php
require_once __DIR__ . '/../../../backend/db.php';
require_once __DIR__ . '/../../../backend/auth.php';
require_once __DIR__ . '/../../../backend/helpers.php';
require_once __DIR__ . '/../../layout/layout.php';

if (is_logged_in()) {
    redirect(home_for_role());
}

$next = '';
if (isset($_GET['next'])) {
    $next = safe_next_url($_GET['next']);
} elseif (isset($_POST['next'])) {
    $next = safe_next_url($_POST['next']);
}

$error = '';
$email = '';
$lockSeconds = login_lock_seconds();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $email = isset($_POST['email']) ? strtolower(trim($_POST['email'])) : '';
    $password = isset($_POST['password']) ? $_POST['password'] : '';

    if ($lockSeconds > 0) {
        $mins = ceil($lockSeconds / 60);
        $error = 'Too many failed attempts. Please wait ' . $mins . ' minute(s) and try again.';
    } else {
        $s = $pdo->prepare("SELECT * FROM users WHERE LOWER(email) = ?");
        $s->execute([$email]);
        $u = $s->fetch();

        if ($u && password_verify($password, $u['password_hash'])) {
            if ((int)$u['is_active'] !== 1) {
                $error = 'Your account is deactivated. Contact the administrator.';
            } else {
                clear_failed_logins();
                session_regenerate_id(true);
                $_SESSION['user_id'] = (int)$u['id'];
                $_SESSION['user_name'] = $u['name'];
                $_SESSION['role'] = $u['role'];
                $_SESSION['is_super_admin'] = (int)$u['is_super_admin'];
                log_action($pdo, $u['id'], 'login', $u['role']);

                if ($next !== '') {
                    $isAdminNext = strpos($next, 'frontend/pages/admin/') === 0;
                    $isAgentNext = strpos($next, 'frontend/pages/agent/') === 0;
                    $isCustomerNext = strpos($next, 'frontend/pages/customer/') === 0;
                    if (
                        ($isAdminNext && $u['role'] === 'admin') ||
                        ($isAgentNext && $u['role'] === 'agent') ||
                        ($isCustomerNext && $u['role'] === 'customer') ||
                        (!$isAdminNext && !$isAgentNext && !$isCustomerNext)
                    ) {
                        redirect($next);
                    }
                }
                redirect(home_for_role());
            }
        } else {
            record_failed_login();
            $error = 'Invalid email or password.';
        }
    }
}

page_start('Login');
?>
<div class="card auth-box">
    <div class="text-center mb-2">
        <img src="<?php echo e(url('frontend/images/hidase-logo.svg')); ?>" alt="Hidase" class="auth-logo">
        <h2>Login</h2>
        <p class="muted">Sign in to your account</p>
    </div>

    <?php if (isset($_GET['registered'])): ?>
        <div class="alert alert-ok">Account created! Please login.</div>
    <?php endif; ?>
    <?php if (isset($_GET['logout'])): ?>
        <div class="alert alert-ok">You have logged out safely.</div>
    <?php endif; ?>
    <?php if (isset($_GET['required']) && $error === ''): ?>
        <div class="alert alert-info">Please sign in to continue.</div>
    <?php endif; ?>
    <?php if ($error !== ''): ?>
        <div class="alert alert-err"><?php echo e($error); ?></div>
    <?php endif; ?>

    <form method="POST">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="next" value="<?php echo e($next); ?>">
        <div class="field">
            <label for="email">Email</label>
            <input type="email" id="email" name="email" value="<?php echo e($email); ?>" autocomplete="email" autofocus required>
        </div>
        <div class="field">
            <label for="password">Password</label>
            <input type="password" id="password" name="password" autocomplete="current-password" required>
        </div>
        <div class="field">
            <label class="small muted" style="font-weight:500;">
                <input type="checkbox" id="show_password"> Show password
            </label>
        </div>
        <button type="submit" class="btn btn-block">Login</button>
    </form>
    <p class="muted text-center mt-2">
        No account? <a href="register.php">Sign up</a><br>
        <span class="small">Admin? <a href="<?php echo e(url('frontend/pages/admin/login.php')); ?>">Go to Admin Login</a></span>
    </p>
</div>
<?php page_end(); ?>
