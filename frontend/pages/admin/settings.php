<?php
require_once __DIR__ . '/../../../backend/db.php';
require_once __DIR__ . '/../../../backend/auth.php';
require_once __DIR__ . '/../../../backend/helpers.php';
require_once __DIR__ . '/../../layout/layout.php';

require_role('admin', $pdo);
$msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $allowed = ['booking_prefix', 'pending_hold_minutes', 'payment_review_hours', 'free_cancel_hours', 'cancel_fee_percent', 'late_fee_multiplier', 'buffer_days', 'max_rental_days'];
    $stmt = $pdo->prepare("INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
    foreach ($allowed as $key) {
        if (isset($_POST[$key])) {
            $stmt->execute([$key, trim($_POST[$key])]);
        }
    }
    $msg = 'Settings saved.';
}

$s = get_settings($pdo);
page_start('Settings');
?>
<div class="layout-sidebar">
    <?php admin_sidebar('settings'); ?>
    <div>
        <div class="page-head"><div><span class="eyebrow">Admin</span><h1>Rental Settings</h1></div></div>
        <?php if ($msg): ?><div class="alert alert-ok"><?php echo e($msg); ?></div><?php endif; ?>

        <div class="card">
            <form method="POST">
                <?php echo csrf_field(); ?>
                <div class="form-grid">
                    <div class="field"><label>Booking Prefix</label><input type="text" name="booking_prefix" value="<?php echo e($s['booking_prefix']); ?>" maxlength="6" required></div>
                    <div class="field"><label>Unpaid Hold (minutes)</label><input type="number" name="pending_hold_minutes" value="<?php echo e($s['pending_hold_minutes']); ?>" min="5" required></div>
                    <div class="field"><label>Payment Review Hold (hours)</label><input type="number" name="payment_review_hours" value="<?php echo e($s['payment_review_hours']); ?>" min="1" required></div>
                    <div class="field"><label>Free Cancel Window (hours)</label><input type="number" name="free_cancel_hours" value="<?php echo e($s['free_cancel_hours']); ?>" min="0" required></div>
                    <div class="field"><label>Late Cancel Fee (%)</label><input type="number" name="cancel_fee_percent" value="<?php echo e($s['cancel_fee_percent']); ?>" min="0" max="100" required></div>
                    <div class="field"><label>Late Return Multiplier (&times; daily rate)</label><input type="number" name="late_fee_multiplier" step="0.1" value="<?php echo e($s['late_fee_multiplier']); ?>" min="0" required></div>
                    <div class="field"><label>Turnaround Buffer Days</label><input type="number" name="buffer_days" value="<?php echo e($s['buffer_days']); ?>" min="0" max="7" required></div>
                    <div class="field"><label>Max Rental Days</label><input type="number" name="max_rental_days" value="<?php echo e($s['max_rental_days']); ?>" min="1" max="365" required></div>
                </div>
                <button type="submit" class="btn">Save Settings</button>
            </form>
        </div>
    </div>
</div>
<?php page_end(); ?>
