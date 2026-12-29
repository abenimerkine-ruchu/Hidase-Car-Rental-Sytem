<?php
require_once __DIR__ . '/../../../backend/db.php';
require_once __DIR__ . '/../../../backend/auth.php';
require_once __DIR__ . '/../../../backend/helpers.php';
require_once __DIR__ . '/../../layout/layout.php';

require_role('admin', $pdo);
$settings = get_settings($pdo);
expire_holds($pdo);

$revenue = (float)$pdo->query("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status = 'verified'")->fetchColumn();
$pendingPay = (int)$pdo->query("SELECT COUNT(*) FROM payments WHERE status = 'pending'")->fetchColumn();
$activeTrips = (int)$pdo->query("SELECT COUNT(*) FROM bookings WHERE status = 'active'")->fetchColumn();
$openDmg = (int)$pdo->query("SELECT COUNT(*) FROM damage_reports WHERE status IN ('open','maintenance_scheduled')")->fetchColumn();
$refunds = (int)$pdo->query("SELECT COUNT(*) FROM payments WHERE status = 'refund_review'")->fetchColumn();
$customers = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'customer'")->fetchColumn();
$msgs = (int)$pdo->query("SELECT COUNT(*) FROM contact_messages")->fetchColumn();

$cars = $pdo->query("SELECT * FROM cars WHERE status != 'inactive'")->fetchAll();
$avail = 0;
foreach ($cars as $c) {
    if (car_display_status($pdo, $c, $settings) === 'available') $avail++;
}

$logs = $pdo->query("
    SELECT a.action, a.details, a.ip_address, a.created_at, u.name AS user_name
    FROM audit_logs a
    LEFT JOIN users u ON u.id = a.user_id
    ORDER BY a.id DESC
    LIMIT 10
")->fetchAll();

page_start('Admin Dashboard');
?>
<div class="layout-sidebar">
    <?php admin_sidebar('dashboard'); ?>
    <div>
        <div class="page-head">
            <div>
                <span class="eyebrow">Admin</span>
                <h1>Dashboard</h1>
            </div>
            <span class="muted">Today: <?php echo e(today_date($settings)); ?></span>
        </div>

        <div class="kpi-grid">
            <div class="kpi"><span class="muted small">Verified Revenue</span><strong class="accent">ETB <?php echo number_format($revenue, 2); ?></strong></div>
            <div class="kpi"><span class="muted small">Pending Payments</span><strong><?php echo $pendingPay; ?></strong></div>
            <div class="kpi"><span class="muted small">Active Rentals</span><strong><?php echo $activeTrips; ?></strong></div>
            <div class="kpi"><span class="muted small">Available Today</span><strong><?php echo $avail; ?></strong></div>
            <div class="kpi"><span class="muted small">Open Damage</span><strong><?php echo $openDmg; ?></strong></div>
            <div class="kpi"><span class="muted small">Refund Reviews</span><strong><?php echo $refunds; ?></strong></div>
            <div class="kpi"><span class="muted small">Customers</span><strong><?php echo $customers; ?></strong></div>
            <div class="kpi"><span class="muted small">Messages</span><strong><?php echo $msgs; ?></strong></div>
        </div>

        <div class="card mb-3">
            <h3 class="mb-2">Quick Links</h3>
            <div class="flex-row">
                <a href="bookings.php" class="btn btn-sm">Review Bookings &amp; Payments</a>
                <a href="cars.php" class="btn btn-sm btn-light">Manage Vehicles</a>
                <a href="maintenance.php" class="btn btn-sm btn-light">Damage &amp; Maintenance</a>
                <a href="settings.php" class="btn btn-sm btn-light">Policy Settings</a>
            </div>
        </div>

        <h2 class="mb-2">Recent Activity</h2>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Time</th><th>User</th><th>Action</th><th>Details</th><th>IP</th></tr></thead>
                <tbody>
                    <?php if (empty($logs)): ?>
                        <tr><td colspan="5" class="muted">No activity logged yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($logs as $log): ?>
                            <tr>
                                <td><?php echo e($log['created_at']); ?></td>
                                <td><?php echo $log['user_name'] ? e($log['user_name']) : '<span class="muted">System</span>'; ?></td>
                                <td><span class="badge badge-warn"><?php echo e(status_text($log['action'])); ?></span></td>
                                <td><?php echo e($log['details']); ?></td>
                                <td class="muted small"><?php echo e($log['ip_address']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php page_end(); ?>
