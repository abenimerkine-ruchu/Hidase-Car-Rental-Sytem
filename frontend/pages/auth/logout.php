<?php
require_once __DIR__ . '/../../../backend/db.php';
require_once __DIR__ . '/../../../backend/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(home_for_role());
}

check_csrf();
$wasAdmin = is_admin();
logout_user();

if ($wasAdmin) {
    redirect('frontend/pages/admin/login.php?logout=1');
} else {
    redirect('frontend/pages/auth/login.php?logout=1');
}
