<?php
require_once __DIR__ . '/../../../backend/db.php';
require_once __DIR__ . '/../../../backend/auth.php';
require_once __DIR__ . '/../../../backend/helpers.php';

// If already signed in as admin, go straight to dashboard
if (is_admin()) {
    redirect('frontend/pages/admin/dashboard.php');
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
            if ($u['role'] !== 'admin') {
                $error = 'This login is for administrators only. Please use the main Login page.';
            } elseif ((int)$u['is_active'] !== 1) {
                $error = 'This admin account is deactivated.';
            } else {
                clear_failed_logins();
                session_regenerate_id(true);
                $_SESSION['user_id'] = (int)$u['id'];
                $_SESSION['user_name'] = $u['name'];
                $_SESSION['role'] = $u['role'];
                $_SESSION['is_super_admin'] = (int)$u['is_super_admin'];
                log_action($pdo, $u['id'], 'admin_login', $u['email']);

                if ($next !== '' && strpos($next, 'frontend/pages/admin/') === 0) {
                    redirect($next);
                }
                redirect('frontend/pages/admin/dashboard.php');
            }
        } else {
            record_failed_login();
            $error = 'Invalid admin email or password.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Login | Hidase Car Rental</title>
    <script>
        if (localStorage.getItem('hidase_theme') === 'light') {
            document.documentElement.removeAttribute('data-theme');
        }
    </script>
    <link rel="stylesheet" href="<?php echo e(url('frontend/css/style.css?v=2')); ?>">
</head>
<body>
<main class="container page-body" style="display:flex; align-items:center; justify-content:center;">
    <div class="card auth-box" style="width:100%; margin:0; position:relative;">
        <button type="button" id="themeToggle" class="icon-btn" aria-label="Toggle theme" title="Switch to light mode" style="position:absolute; top:18px; right:18px;">
            <span id="moonIcon" style="display:none;">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/>
                </svg>
            </span>
            <span id="sunIcon">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="12" cy="12" r="5"/>
                    <line x1="12" y1="1" x2="12" y2="3"/>
                    <line x1="12" y1="21" x2="12" y2="23"/>
                    <line x1="4.22" y1="4.22" x2="5.64" y2="5.64"/>
                    <line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/>
                    <line x1="1" y1="12" x2="3" y2="12"/>
                    <line x1="21" y1="12" x2="23" y2="12"/>
                    <line x1="4.22" y1="19.78" x2="5.64" y2="18.36"/>
                    <line x1="18.36" y1="5.64" x2="19.78" y2="4.22"/>
                </svg>
            </span>
        </button>
        <div class="text-center mb-2">
            <img src="<?php echo e(url('frontend/images/hidase-logo.svg')); ?>" alt="Hidase" class="auth-logo">
            <span class="eyebrow">Admin Portal</span>
            <h2>Admin Sign In</h2>
            <p class="muted">Authorized staff access only</p>
        </div>

        <?php if (isset($_GET['logout'])): ?>
            <div class="alert alert-ok">You have logged out safely.</div>
        <?php endif; ?>
        <?php if (isset($_GET['required']) && $error === ''): ?>
            <div class="alert alert-info">Please sign in as an administrator to continue.</div>
        <?php endif; ?>
        <?php if (is_logged_in() && !is_admin()): ?>
            <div class="alert alert-info">
                You are currently signed in as <strong><?php echo e(ucfirst(user_role())); ?></strong>.
                <a href="<?php echo e(url(home_for_role())); ?>">Go to your dashboard</a> or sign in with an admin account below.
            </div>
        <?php endif; ?>
        <?php if ($error !== ''): ?>
            <div class="alert alert-err"><?php echo e($error); ?></div>
        <?php endif; ?>

        <form method="POST">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="next" value="<?php echo e($next); ?>">
            <div class="field">
                <label for="email">Admin Email</label>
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
            <button type="submit" class="btn btn-block">Sign In to Admin Panel</button>
        </form>

        <p class="muted text-center mt-2">
            <a href="<?php echo e(url('frontend/pages/public/home.php')); ?>">&larr; Back to Website</a>
            &middot;
            <a href="<?php echo e(url('frontend/pages/auth/login.php')); ?>">Customer Login</a>
        </p>
    </div>
</main>
<script src="<?php echo e(url('frontend/js/main.js?v=2')); ?>"></script>
</body>
</html>
