<?php
function nav_active($word) {
    $uri = '';
    if (isset($_SERVER['SCRIPT_NAME'])) {
        $uri = str_replace('\\', '/', $_SERVER['SCRIPT_NAME']);
    }
    if (strpos($uri, $word) !== false) {
        return 'active';
    }
    return '';
}

function page_start($title = 'Hidase Car Rental') {
    global $pdo;
    $unread = 0;

    if (isset($pdo) && is_logged_in()) {
        sync_user_session($pdo);
        if (is_logged_in()) {
            $st = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
            $st->execute([user_id()]);
            $unread = (int)$st->fetchColumn();
        }
    }

    $firstName = 'User';
    if (is_logged_in() && !empty($_SESSION['user_name'])) {
        $parts = explode(' ', trim($_SESSION['user_name']));
        if (!empty($parts[0])) {
            $firstName = $parts[0];
        }
    }

    $portalLabel = 'My Bookings';
    $portalActive = nav_active('/pages/customer/my_bookings.php');
    if (is_admin()) {
        $portalLabel = 'Admin Panel';
        $portalActive = nav_active('/pages/admin/');
    } elseif (is_agent()) {
        $portalLabel = 'Agent Portal';
        $portalActive = nav_active('/pages/agent/');
    }

    $carsActive = nav_active('/public/cars.php');
    if ($carsActive === '') {
        $carsActive = nav_active('/public/car_details.php');
    }
    ?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo e($title); ?> | Hidase Car Rental</title>
    <script>
        if (localStorage.getItem('hidase_theme') === 'light') {
            document.documentElement.removeAttribute('data-theme');
        }
    </script>
    <link rel="stylesheet" href="<?php echo e(url('frontend/css/style.css?v=2')); ?>">
</head>
<body>
<header class="navbar">
    <div class="container nav-row">
        <a href="<?php echo e(url('frontend/pages/public/home.php')); ?>" class="brand">
            <img src="<?php echo e(url('frontend/images/hidase-logo.svg')); ?>" alt="Hidase">
            <span>HIDASE <span class="accent">RENTAL</span></span>
        </a>

        <button type="button" class="nav-toggle" id="navToggle" aria-label="Toggle Menu">&#9776;</button>

        <div class="nav-collapse" id="navLinks">
            <nav class="nav-center" aria-label="Primary">
                <a href="<?php echo e(url('frontend/pages/public/home.php')); ?>" class="<?php echo nav_active('/public/home.php'); ?>">Home</a>
                <a href="<?php echo e(url('frontend/pages/public/cars.php')); ?>" class="<?php echo $carsActive; ?>">Cars</a>
                <a href="<?php echo e(url('frontend/pages/public/about.php')); ?>" class="<?php echo nav_active('/public/about.php'); ?>">About</a>
                <a href="<?php echo e(url('frontend/pages/public/contact.php')); ?>" class="<?php echo nav_active('/public/contact.php'); ?>">Contact</a>
            </nav>

            <div class="nav-actions">
                <button type="button" id="themeToggle" class="icon-btn" aria-label="Toggle theme" title="Switch to light mode">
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

                <?php if (is_logged_in()): ?>
                    <a href="<?php echo e(url('frontend/pages/customer/notifications.php')); ?>"
                       class="icon-btn <?php echo nav_active('/customer/notifications.php'); ?>"
                       aria-label="Notifications" title="Notifications">
                        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/>
                            <path d="M13.73 21a2 2 0 0 1-3.46 0"/>
                        </svg>
                        <?php if ($unread > 0): ?>
                            <span class="icon-dot"><?php echo $unread > 9 ? '9+' : $unread; ?></span>
                        <?php endif; ?>
                    </a>

                    <span class="nav-divider" aria-hidden="true"></span>

                    <a href="<?php echo e(url(home_for_role())); ?>" class="nav-portal <?php echo $portalActive; ?>">
                        <?php echo e($portalLabel); ?>
                    </a>

                    <a href="<?php echo e(url('frontend/pages/auth/profile.php')); ?>" class="nav-user <?php echo nav_active('/auth/profile.php'); ?>" title="My Profile">
                        <span class="avatar-dot"><?php echo e(strtoupper(substr($firstName, 0, 1))); ?></span>
                        <span><?php echo e($firstName); ?></span>
                    </a>

                    <form method="POST" action="<?php echo e(url('frontend/pages/auth/logout.php')); ?>" class="inline-form">
                        <?php echo csrf_field(); ?>
                        <button type="submit" class="btn btn-sm btn-light">Logout</button>
                    </form>
                <?php else: ?>
                    <span class="nav-divider" aria-hidden="true"></span>
                    <a href="<?php echo e(url('frontend/pages/auth/login.php')); ?>" class="nav-login <?php echo nav_active('/auth/login.php'); ?>">Login</a>
                    <a href="<?php echo e(url('frontend/pages/auth/register.php')); ?>" class="btn btn-sm">Sign Up</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</header>
<main class="container page-body">
<?php
}

function page_end() {
    ?>
</main>
<footer class="footer">
    <div class="container footer-row">
        <div>
            <strong>HIDASE <span class="accent">CAR RENTAL</span></strong>
            <p class="muted">Reliable vehicles with verified pickup and return inspections.</p>
        </div>
        <div>
            <strong>Pages</strong>
            <p class="muted">
                <a href="<?php echo e(url('frontend/pages/public/home.php')); ?>">Home</a> &middot;
                <a href="<?php echo e(url('frontend/pages/public/cars.php')); ?>">Cars</a> &middot;
                <a href="<?php echo e(url('frontend/pages/public/about.php')); ?>">About</a> &middot;
                <a href="<?php echo e(url('frontend/pages/public/contact.php')); ?>">Contact</a>
            </p>
        </div>
        <div>
            <strong>Contact</strong>
            <p class="muted">
                Bole Road, Addis Ababa &middot; +251 911 000 001
                <?php if (!is_logged_in()): ?>
                    <br><a href="<?php echo e(url('frontend/pages/admin/login.php')); ?>" class="small muted">Admin Login</a>
                <?php endif; ?>
            </p>
        </div>
    </div>
    <p class="container muted footer-copy">&copy; <?php echo date('Y'); ?> Hidase Car Rental</p>
</footer>
<script src="<?php echo e(url('frontend/js/main.js?v=2')); ?>"></script>
</body>
</html>
<?php
}

function admin_sidebar($active) {
    $items = [
        'dashboard' => ['Dashboard', 'frontend/pages/admin/dashboard.php'],
        'bookings' => ['Bookings & Payments', 'frontend/pages/admin/bookings.php'],
        'cars' => ['Vehicles', 'frontend/pages/admin/cars.php'],
        'maintenance' => ['Damage & Maintenance', 'frontend/pages/admin/maintenance.php'],
        'users' => ['Users', 'frontend/pages/admin/users.php'],
        'payments' => ['Payment Accounts', 'frontend/pages/admin/payments.php'],
        'messages' => ['Messages', 'frontend/pages/admin/messages.php'],
        'settings' => ['Settings', 'frontend/pages/admin/settings.php'],
    ];
    ?>
    <aside class="sidebar">
        <div class="sidebar-title">Admin Menu</div>
        <nav class="sidebar-nav">
            <?php foreach ($items as $key => $meta): ?>
                <a class="<?php echo ($active === $key) ? 'active' : ''; ?>" href="<?php echo e(url($meta[1])); ?>">
                    <?php echo e($meta[0]); ?>
                </a>
            <?php endforeach; ?>
        </nav>
    </aside>
    <?php
}
