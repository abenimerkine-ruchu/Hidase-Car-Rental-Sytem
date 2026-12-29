<?php
require_once __DIR__ . '/../../../backend/db.php';
require_once __DIR__ . '/../../../backend/auth.php';
require_once __DIR__ . '/../../../backend/helpers.php';
require_once __DIR__ . '/../../layout/layout.php';

require_role('customer', $pdo);
$bkId = 0;
if (isset($_GET['booking_id'])) {
    $bkId = (int)$_GET['booking_id'];
} elseif (isset($_POST['booking_id'])) {
    $bkId = (int)$_POST['booking_id'];
}

$s = $pdo->prepare("
    SELECT b.booking_code, b.status, c.year, c.make, c.model, c.plate_number,
           vi.id AS insp_id, vi.agent_id, vi.mileage, vi.fuel_level, vi.exterior_condition, vi.interior_condition,
           vi.notes, vi.photo_path, vi.customer_acknowledged, vi.customer_signature, vi.handover_confirmed,
           u.name AS agent_name
    FROM bookings b
    JOIN cars c ON c.id = b.car_id
    JOIN vehicle_inspections vi ON vi.booking_id = b.id AND vi.inspection_type = 'pickup'
    JOIN users u ON u.id = vi.agent_id
    WHERE b.id = ? AND b.user_id = ?
");
$s->execute([$bkId, user_id()]);
$row = $s->fetch();

if (!$row) {
    page_start('Handover');
    echo '<div class="alert alert-err">Pickup inspection not ready yet.</div>';
    page_end();
    exit;
}

$msg = $err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $sig = isset($_POST['signature']) ? trim($_POST['signature']) : '';
    if ($row['status'] !== 'assigned' || (int)$row['customer_acknowledged'] === 1) {
        $err = 'Already acknowledged or booking changed.';
    } elseif (!isset($_POST['agree']) || $sig === '') {
        $err = 'Check the box and enter your full name.';
    } else {
        $pdo->prepare("UPDATE vehicle_inspections SET customer_acknowledged = 1, customer_signature = ?, acknowledged_at = NOW() WHERE id = ?")
            ->execute([$sig, $row['insp_id']]);
        notify($pdo, $row['agent_id'], 'Handover Signed: ' . $row['booking_code'], "Customer signed pickup inspection.");
        $row['customer_acknowledged'] = 1;
        $row['customer_signature'] = $sig;
        $msg = 'Thank you! Your agent can now hand over the keys.';
    }
}

page_start('Handover');
?>
<div class="card card-narrow">
    <span class="eyebrow">Pickup Inspection</span>
    <h1>Handover: <?php echo e($row['booking_code']); ?></h1>
    <p class="muted mb-2"><?php echo e($row['year'] . ' ' . $row['make'] . ' ' . $row['model'] . ' (' . $row['plate_number'] . ')'); ?> &middot; Agent: <?php echo e($row['agent_name']); ?></p>

    <?php if ($msg): ?><div class="alert alert-ok"><?php echo e($msg); ?></div><?php endif; ?>
    <?php if ($err): ?><div class="alert alert-err"><?php echo e($err); ?></div><?php endif; ?>

    <div class="kpi-grid">
        <div class="kpi"><span class="muted small">Mileage</span><strong><?php echo number_format((int)$row['mileage']); ?> km</strong></div>
        <div class="kpi"><span class="muted small">Fuel</span><strong><?php echo e(status_text($row['fuel_level'])); ?></strong></div>
        <div class="kpi"><span class="muted small">Exterior</span><strong><?php echo e($row['exterior_condition']); ?></strong></div>
        <div class="kpi"><span class="muted small">Interior</span><strong><?php echo e($row['interior_condition']); ?></strong></div>
    </div>

    <?php if ($row['notes']): ?><p class="mb-2"><strong>Notes:</strong> <?php echo e($row['notes']); ?></p><?php endif; ?>
    <?php if ($row['photo_path']): ?><img src="<?php echo e(img_url($row['photo_path'])); ?>" class="car-banner" alt="Pickup photo"><?php endif; ?>

    <?php if ((int)$row['customer_acknowledged'] === 0 && $row['status'] === 'assigned'): ?>
        <form method="POST">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="booking_id" value="<?php echo (int)$bkId; ?>">
            <div class="field">
                <label><input type="checkbox" name="agree" required> I agree with the car condition above.</label>
            </div>
            <div class="field">
                <label>Full Name (signature)</label>
                <input type="text" name="signature" value="<?php echo e($_SESSION['user_name']); ?>" required>
            </div>
            <button type="submit" class="btn">Sign &amp; Acknowledge</button>
        </form>
    <?php else: ?>
        <div class="alert alert-ok">Signed by <strong><?php echo e($row['customer_signature']); ?></strong>.</div>
    <?php endif; ?>
    <div class="mt-2"><a href="my_bookings.php" class="btn btn-light btn-sm">Back to My Bookings</a></div>
</div>
<?php page_end(); ?>
