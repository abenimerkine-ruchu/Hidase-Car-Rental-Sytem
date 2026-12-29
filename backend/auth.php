<?php
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');
    session_start();
}

// Escape output so HTML/scripts cannot break the page (prevents XSS)
function e($value) {
    if ($value === null) {
        $value = '';
    }
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function is_logged_in() {
    return isset($_SESSION['user_id']) && isset($_SESSION['role']);
}

function user_id() {
    if (isset($_SESSION['user_id'])) {
        return (int)$_SESSION['user_id'];
    }
    return 0;
}

function user_role() {
    if (isset($_SESSION['role'])) {
        return $_SESSION['role'];
    }
    return 'guest';
}

function is_admin() {
    return user_role() === 'admin';
}

function is_super_admin() {
    return is_admin() && !empty($_SESSION['is_super_admin']);
}

function is_agent() {
    return user_role() === 'agent';
}

function is_customer() {
    return user_role() === 'customer';
}

function home_for_role() {
    if (is_admin()) {
        return 'frontend/pages/admin/dashboard.php';
    } elseif (is_agent()) {
        return 'frontend/pages/agent/dashboard.php';
    } elseif (is_customer()) {
        return 'frontend/pages/customer/my_bookings.php';
    } else {
        return 'frontend/pages/public/home.php';
    }
}

// Allow only safe internal paths for ?next= redirects after login
function safe_next_url($path) {
    if (!is_string($path) || $path === '') {
        return '';
    }
    $path = ltrim($path, '/');
    if (strpos($path, 'frontend/pages/') !== 0) {
        return '';
    }
    if (strpos($path, '..') !== false || strpos($path, '://') !== false) {
        return '';
    }
    return $path;
}

// Get current page path relative to the project folder (for ?next=)
function current_page_path() {
    global $BASE_URL;
    $uri = isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '';
    if ($BASE_URL !== '' && strpos($uri, $BASE_URL . '/') === 0) {
        $uri = substr($uri, strlen($BASE_URL) + 1);
    }
    return safe_next_url(ltrim($uri, '/'));
}

// Simple session-based lockout after 5 wrong passwords (5-minute wait)
function login_lock_seconds() {
    if (empty($_SESSION['login_lock_until'])) {
        return 0;
    }
    $left = (int)$_SESSION['login_lock_until'] - time();
    if ($left <= 0) {
        unset($_SESSION['login_lock_until']);
        $_SESSION['login_fails'] = 0;
        return 0;
    }
    return $left;
}

function record_failed_login() {
    if (!isset($_SESSION['login_fails'])) {
        $_SESSION['login_fails'] = 0;
    }
    $_SESSION['login_fails']++;
    if ($_SESSION['login_fails'] >= 5) {
        $_SESSION['login_lock_until'] = time() + 300; // 5 minutes
    }
}

function clear_failed_logins() {
    unset($_SESSION['login_fails']);
    unset($_SESSION['login_lock_until']);
}

// Refresh role and active status from the database
function sync_user_session($pdo) {
    if (!is_logged_in()) {
        return;
    }
    $stmt = $pdo->prepare("SELECT name, role, is_super_admin, is_active FROM users WHERE id = ?");
    $stmt->execute([user_id()]);
    $u = $stmt->fetch();

    if (!$u || (int)$u['is_active'] !== 1) {
        logout_user();
        return;
    }

    $_SESSION['user_name'] = $u['name'];
    $_SESSION['role'] = $u['role'];
    $_SESSION['is_super_admin'] = (int)$u['is_super_admin'];
}

function require_login($pdo = null, $loginPage = 'frontend/pages/auth/login.php') {
    if ($pdo) {
        sync_user_session($pdo);
    }
    if (!is_logged_in()) {
        $next = current_page_path();
        $target = $loginPage . '?required=1';
        if ($next !== '') {
            $target .= '&next=' . urlencode($next);
        }
        redirect($target);
    }
}

// Show a styled Access Denied page instead of a plain white die() message
function show_access_denied($requiredRole) {
    http_response_code(403);
    $layoutFile = __DIR__ . '/../frontend/layout/layout.php';
    if (file_exists($layoutFile)) {
        require_once $layoutFile;
        page_start('Access Denied');
        ?>
        <div class="card auth-box text-center">
            <span class="eyebrow">403 Forbidden</span>
            <h2 class="mb-1">Access Denied</h2>
            <p class="muted mb-2">
                This page is only for <strong><?php echo e(ucfirst($requiredRole)); ?></strong> accounts.
                You are currently signed in as <strong><?php echo e(ucfirst(user_role())); ?></strong>.
            </p>
            <div class="flex-row" style="justify-content:center;">
                <a href="<?php echo e(url(home_for_role())); ?>" class="btn btn-sm">Go to My Dashboard</a>
                <form method="POST" action="<?php echo e(url('frontend/pages/auth/logout.php')); ?>" class="inline-form">
                    <?php echo csrf_field(); ?>
                    <button type="submit" class="btn btn-sm btn-light">Switch Account</button>
                </form>
            </div>
        </div>
        <?php
        page_end();
        exit;
    }
    die('403 Forbidden - You do not have permission to view this page.');
}

function require_role($role, $pdo = null) {
    $loginPage = 'frontend/pages/auth/login.php';
    if ($role === 'admin') {
        $loginPage = 'frontend/pages/admin/login.php';
    }
    require_login($pdo, $loginPage);
    if (user_role() !== $role) {
        show_access_denied($role);
    }
}

function logout_user() {
    $_SESSION = [];
    if (session_id() !== '') {
        setcookie(session_name(), '', time() - 3600, '/');
        session_destroy();
    }
}

// Secret form token to prevent fake cross-site requests (CSRF)
function csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field() {
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function check_csrf() {
    $token = '';
    if (isset($_POST['csrf_token'])) {
        $token = $_POST['csrf_token'];
    }
    if ($token === '' || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
        http_response_code(403);
        die('Invalid form token. Please go back, refresh, and try again.');
    }
}
