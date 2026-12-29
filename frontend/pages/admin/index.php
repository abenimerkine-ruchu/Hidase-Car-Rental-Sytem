<?php
// Clean entry point for /frontend/pages/admin/
require_once __DIR__ . '/../../../backend/db.php';
require_once __DIR__ . '/../../../backend/auth.php';

if (is_admin()) {
    redirect('frontend/pages/admin/dashboard.php');
} else {
    redirect('frontend/pages/admin/login.php');
}
