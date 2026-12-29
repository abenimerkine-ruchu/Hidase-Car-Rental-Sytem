<?php
require_once __DIR__ . '/../../../backend/db.php';
require_once __DIR__ . '/../../../backend/auth.php';
require_once __DIR__ . '/../../../backend/helpers.php';
require_once __DIR__ . '/../../layout/layout.php';

require_role('customer', $pdo);
$settings = get_settings($pdo);
expire_holds($pdo);

$msg = $err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cancel_id'])) {
    check_csrf();
    $res = cancel_booking($pdo, (int)$_POST['cancel_id'], user_id(), 'customer', $settings);
    if (!$res['ok']) {
        $err = $res['msg'];
    } elseif ($res['fee'] > 0) {
        $msg = 'Booking cancelled. Late fee: ETB ' . number_format($res['fee'], 2) . ' (Refund due: ETB ' . number_format($res['refund'], 2) . ').';
    } else {
        $msg = 'Booking cancelled (0% fee).';
    }
}

$s = $pdo->prepare("
    SELECT b.*, c.make, c.model, c.year, c.plate_number, c.image_url,
           (SELECT p.status FROM payments p WHERE p.booking_id = b.id ORDER BY p.id DESC LIMIT 1) AS pay_status,
           (SELECT p.remarks FROM payments p WHERE p.booking_id = b.id ORDER BY p.id DESC LIMIT 1) AS pay_remarks,
           (SELECT COUNT(*) FROM payments p WHERE p.booking_id = b.id AND p.status = 'verified') AS paid_count,
           u.name AS agent_name,
           vi.id AS pickup_id, vi.customer_acknowledged
    FROM bookings b
    JOIN cars c ON c.id = b.car_id
    LEFT JOIN booking_assignments ba ON ba.booking_id = b.id
    LEFT JOIN users u ON u.id = ba.agent_id
    LEFT JOIN vehicle_inspections vi ON vi.booking_id = b.id AND vi.inspection_type = 'pickup'
    WHERE b.user_id = ?
    ORDER BY b.created_at DESC
");
$s->execute([user_id()]);
$bookings = $s->fetchAll();

page_start('My Bookings');
?>
<div class="page-head">
    <div>
        <span class="eyebrow">Customer</span>
        <h1>My Bookings</h1>
    </div>
    <a href="../public/cars.php" class="btn btn-sm">+ Book a Car</a>
</div>

<?php if ($msg): ?><div class="alert alert-ok"><?php echo e($msg); ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-err"><?php echo e($err); ?></div><?php endif; ?>

<?php if (empty($bookings)): ?>
    <div class="card"><p class="muted">No bookings yet. <a href="../public/cars.php">Browse cars</a> to make your first booking.</p></div>
<?php else: ?>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Car</th>
                    <th>Code &amp; Dates</th>
                    <th>Total</th>
                    <th>Status</th>
                    <th>Payment</th>
                    <th>Agent</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($bookings as $b):
                    $cInfo = calc_cancel_info($b, (int)$b['paid_count'] > 0, 'customer', $settings);
                    $bClass = badge_class($b['status']);
                ?>
                    <tr>
                        <td>
                            <div class="flex-row">
                                <img src="<?php echo e(img_url($b['image_url'])); ?>" class="car-thumb" alt="">
                                <div>
                                    <strong><?php echo e($b['year'] . ' ' . $b['make'] . ' ' . $b['model']); ?></strong><br>
                                    <span class="muted small"><?php echo e($b['plate_number']); ?></span>
                                </div>
                            </div>
                        </td>
                        <td>
                            <strong><?php echo e($b['booking_code']); ?></strong><br>
                            <span class="muted small"><?php echo e($b['start_date'] . ' to ' . $b['end_date']); ?></span>
                            <?php if ($b['status'] === 'pending_payment' && $b['expires_at']): ?>
                                <br><span class="accent small">Hold until: <?php echo e($b['expires_at']); ?></span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <strong class="accent">ETB <?php echo number_format((float)$b['total_price'], 2); ?></strong>
                            <?php if ((int)$b['late_days'] > 0): ?>
                                <br><span class="muted small">Late fee: ETB <?php echo number_format((float)$b['late_fee_amount'], 2); ?></span>
                            <?php endif; ?>
                        </td>
                        <td><span class="badge <?php echo $bClass; ?>"><?php echo e(status_text($b['status'])); ?></span></td>
                        <td>
                            <?php if ($b['pay_status']): ?>
                                <?php echo e(status_text($b['pay_status'])); ?>
                                <?php if (!empty($b['pay_remarks']) && ($b['pay_status'] === 'rejected' || $b['pay_status'] === 'refund_review' || $b['pay_status'] === 'refunded')): ?>
                                    <br><span class="muted small"><?php echo e($b['pay_remarks']); ?></span>
                                <?php endif; ?>
                            <?php else: ?>
                                <span class="muted">Not paid</span>
                            <?php endif; ?>
                        </td>
                        <td><?php echo $b['agent_name'] ? e($b['agent_name']) : '<span class="muted">-</span>'; ?></td>
                        <td>
                            <div class="flex-row">
                                <?php if ($b['status'] === 'pending_payment'): ?>
                                    <a href="payment.php?booking_id=<?php echo (int)$b['id']; ?>" class="btn btn-sm">Pay</a>
                                <?php endif; ?>
                                <?php if ($b['status'] === 'assigned' && $b['pickup_id']): ?>
                                    <a href="handover.php?booking_id=<?php echo (int)$b['id']; ?>" class="btn btn-sm btn-light">
                                        <?php echo (int)$b['customer_acknowledged'] ? 'Handover' : 'Sign Pickup'; ?>
                                    </a>
                                <?php endif; ?>
                                <?php if ($cInfo['allowed']):
                                    $note = $cInfo['fee'] > 0 ? "Cancel with {$settings['cancel_fee_percent']}% late fee?" : "Cancel {$b['booking_code']} (free)?";
                                ?>
                                    <form method="POST" class="inline-form">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="cancel_id" value="<?php echo (int)$b['id']; ?>">
                                        <button type="submit" class="btn btn-sm btn-danger" data-confirm="<?php echo e($note); ?>">Cancel</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
<?php page_end(); ?>
