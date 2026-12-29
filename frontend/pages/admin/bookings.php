<?php
require_once __DIR__ . '/../../../backend/db.php';
require_once __DIR__ . '/../../../backend/auth.php';
require_once __DIR__ . '/../../../backend/helpers.php';
require_once __DIR__ . '/../../layout/layout.php';

require_role('admin', $pdo);
$settings = get_settings($pdo);
expire_holds($pdo);
$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = isset($_POST['action']) ? $_POST['action'] : '';

    if ($action === 'verify_payment') {
        $pid = isset($_POST['payment_id']) ? (int)$_POST['payment_id'] : 0;
        $decision = isset($_POST['decision']) ? $_POST['decision'] : '';
        $remarks = isset($_POST['remarks']) ? trim($_POST['remarks']) : '';

        $pdo->beginTransaction();
        $s = $pdo->prepare("SELECT p.*, b.booking_code, b.status AS b_status, b.total_price FROM payments p JOIN bookings b ON b.id = p.booking_id WHERE p.id = ? FOR UPDATE");
        $s->execute([$pid]);
        $p = $s->fetch();

        if (!$p || $p['status'] !== 'pending') {
            $pdo->rollBack();
            $err = 'Payment already processed or missing.';
        } elseif ($decision !== 'verified' && $decision !== 'rejected') {
            $pdo->rollBack();
            $err = 'Invalid decision.';
        } elseif ($decision === 'rejected' && $p['b_status'] !== 'pending_payment' && $p['b_status'] !== 'payment_submitted') {
            $pdo->rollBack();
            $err = 'Cannot reject payment on a confirmed booking. Cancel it instead.';
        } elseif ($decision === 'verified' && (float)$p['amount'] + 0.01 < (float)$p['total_price']) {
            $pdo->rollBack();
            $err = 'Payment amount is less than booking total.';
        } else {
            $pdo->prepare("UPDATE payments SET status = ?, verified_by = ?, verified_at = NOW(), remarks = ? WHERE id = ?")
                ->execute([$decision, user_id(), $remarks, $pid]);

            if ($decision === 'rejected') {
                $exp = date('Y-m-d H:i:s', time() + max(5, (int)$settings['pending_hold_minutes']) * 60);
                $pdo->prepare("UPDATE bookings SET status = 'pending_payment', expires_at = ? WHERE id = ?")->execute([$exp, $p['booking_id']]);
                notify($pdo, $p['user_id'], 'Payment Rejected: ' . $p['booking_code'], 'Please upload valid proof again.');
            } else {
                notify($pdo, $p['user_id'], 'Payment Verified: ' . $p['booking_code'], 'Your payment has been verified.');
            }
            $pdo->commit();
            $msg = 'Payment #' . $pid . ' marked ' . $decision . '.';
        }
    }

    if ($action === 'booking_decision') {
        $bid = isset($_POST['booking_id']) ? (int)$_POST['booking_id'] : 0;
        $decision = isset($_POST['decision']) ? $_POST['decision'] : '';

        $pdo->beginTransaction();
        $s = $pdo->prepare("SELECT * FROM bookings WHERE id = ? FOR UPDATE");
        $s->execute([$bid]);
        $bk = $s->fetch();

        if (!$bk || $bk['status'] !== 'payment_submitted') {
            $pdo->rollBack();
            $err = 'Booking is not under review.';
        } elseif ($decision === 'approved') {
            $v = $pdo->prepare("SELECT COUNT(*) FROM payments WHERE booking_id = ? AND status = 'verified'");
            $v->execute([$bid]);
            if ((int)$v->fetchColumn() === 0) {
                $pdo->rollBack();
                $err = 'Verify payment first.';
            } else {
                $pdo->prepare("UPDATE bookings SET status = 'approved', expires_at = NULL WHERE id = ?")->execute([$bid]);
                log_booking_status($pdo, $bid, $bk['status'], 'approved', user_id());
                notify($pdo, $bk['user_id'], 'Booking Approved: ' . $bk['booking_code'], 'Status updated to approved.');
                $pdo->commit();
                $msg = 'Booking ' . $bk['booking_code'] . ' approved.';
            }
        } elseif ($decision === 'rejected') {
            $pdo->prepare("UPDATE bookings SET status = 'rejected', expires_at = NULL WHERE id = ?")->execute([$bid]);
            $pdo->prepare("UPDATE payments SET status = 'rejected', remarks = 'Booking rejected' WHERE booking_id = ? AND status = 'pending'")->execute([$bid]);
            $pdo->prepare("UPDATE payments SET status = 'refund_review', remarks = 'Booking rejected - refund due' WHERE booking_id = ? AND status = 'verified'")->execute([$bid]);
            log_booking_status($pdo, $bid, $bk['status'], 'rejected', user_id());
            notify($pdo, $bk['user_id'], 'Booking Rejected: ' . $bk['booking_code'], 'Status updated to rejected.');
            $pdo->commit();
            $msg = 'Booking ' . $bk['booking_code'] . ' rejected.';
        } else {
            $pdo->rollBack();
            $err = 'Invalid decision.';
        }
    }

    if ($action === 'assign_agent') {
        $bid = isset($_POST['booking_id']) ? (int)$_POST['booking_id'] : 0;
        $aid = isset($_POST['agent_id']) ? (int)$_POST['agent_id'] : 0;
        $chk = $pdo->prepare("SELECT name FROM users WHERE id = ? AND role = 'agent' AND is_active = 1");
        $chk->execute([$aid]);
        $agentRow = $chk->fetch();

        if (!$agentRow) {
            $err = 'Select an active booking agent.';
        } else {
            $pdo->prepare("INSERT INTO booking_assignments (booking_id, agent_id, assigned_by) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE agent_id = VALUES(agent_id), assigned_at = NOW()")
                ->execute([$bid, $aid, user_id()]);
            $pdo->prepare("UPDATE bookings SET status = 'assigned' WHERE id = ? AND status IN ('approved','assigned')")->execute([$bid]);
            notify($pdo, $aid, 'New Assignment', 'Assigned to booking #' . $bid . '.');
            $msg = 'Assigned ' . $agentRow['name'] . '.';
        }
    }

    if ($action === 'complete') {
        $bid = isset($_POST['booking_id']) ? (int)$_POST['booking_id'] : 0;
        $s = $pdo->prepare("SELECT * FROM bookings WHERE id = ? AND status = 'returned'");
        $s->execute([$bid]);
        $bk = $s->fetch();

        if (!$bk) {
            $err = 'Only returned bookings can be completed.';
        } else {
            $pdo->prepare("UPDATE bookings SET status = 'completed' WHERE id = ?")->execute([$bid]);
            $carId = (int)$bk['car_id'];
            $openDmg = (int)$pdo->query("SELECT COUNT(*) FROM damage_reports WHERE car_id = $carId AND status IN ('open','maintenance_scheduled')")->fetchColumn();
            $openMaint = (int)$pdo->query("SELECT COUNT(*) FROM maintenance_records WHERE car_id = $carId AND status = 'in_progress'")->fetchColumn();
            if ($openDmg + $openMaint === 0) {
                $pdo->prepare("UPDATE cars SET status = 'available' WHERE id = ? AND status = 'maintenance'")->execute([$carId]);
            }
            notify($pdo, $bk['user_id'], 'Completed: ' . $bk['booking_code'], 'Thank you for renting with Hidase.');
            $msg = 'Booking ' . $bk['booking_code'] . ' completed.';
        }
    }

    if ($action === 'cancel') {
        $bid = isset($_POST['booking_id']) ? (int)$_POST['booking_id'] : 0;
        $res = cancel_booking($pdo, $bid, user_id(), 'admin', $settings);
        if (!$res['ok']) {
            $err = $res['msg'];
        } else {
            $msg = 'Booking cancelled (0% fee).';
        }
    }

    if ($action === 'mark_refunded') {
        $pid = isset($_POST['payment_id']) ? (int)$_POST['payment_id'] : 0;
        $note = isset($_POST['remarks']) ? trim($_POST['remarks']) : '';
        if ($note === '') {
            $note = 'Refund completed by admin';
        }
        $s = $pdo->prepare("SELECT p.id, p.user_id, b.booking_code FROM payments p JOIN bookings b ON b.id = p.booking_id WHERE p.id = ? AND p.status = 'refund_review'");
        $s->execute([$pid]);
        $pRow = $s->fetch();
        if (!$pRow) {
            $err = 'Payment is not waiting for refund review.';
        } else {
            $pdo->prepare("UPDATE payments SET status = 'refunded', verified_by = ?, verified_at = NOW(), remarks = ? WHERE id = ?")
                ->execute([user_id(), $note, $pid]);
            notify($pdo, $pRow['user_id'], 'Refund Sent: ' . $pRow['booking_code'], $note);
            log_action($pdo, user_id(), 'payment_refunded', $pRow['booking_code'] . ' (payment #' . $pid . ')');
            $msg = 'Payment #' . $pid . ' marked as refunded.';
        }
    }
}

$payments = $pdo->query("
    SELECT p.*, b.booking_code, u.name AS customer_name, pm.bank_or_provider
    FROM payments p
    JOIN bookings b ON b.id = p.booking_id
    JOIN users u ON u.id = p.user_id
    JOIN payment_methods pm ON pm.id = p.payment_method_id
    ORDER BY FIELD(p.status, 'pending', 'refund_review', 'verified', 'refunded', 'rejected'), p.submitted_at DESC
")->fetchAll();

$bookings = $pdo->query("
    SELECT b.*, u.name AS customer_name, c.make, c.model, c.plate_number, ba.agent_id, ag.name AS agent_name
    FROM bookings b
    JOIN users u ON u.id = b.user_id
    JOIN cars c ON c.id = b.car_id
    LEFT JOIN booking_assignments ba ON ba.booking_id = b.id
    LEFT JOIN users ag ON ag.id = ba.agent_id
    ORDER BY b.created_at DESC
")->fetchAll();

$agents = $pdo->query("SELECT id, name FROM users WHERE role = 'agent' AND is_active = 1 ORDER BY name")->fetchAll();

page_start('Bookings & Payments');
?>
<div class="layout-sidebar">
    <?php admin_sidebar('bookings'); ?>
    <div>
        <div class="page-head">
            <div><span class="eyebrow">Admin</span><h1>Bookings &amp; Payments</h1></div>
        </div>
        <?php if ($msg): ?><div class="alert alert-ok"><?php echo e($msg); ?></div><?php endif; ?>
        <?php if ($err): ?><div class="alert alert-err"><?php echo e($err); ?></div><?php endif; ?>

        <h2 class="mb-2">Payments</h2>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Booking</th><th>Customer</th><th>Method</th><th>Amount</th><th>Ref / FT</th><th>Receipt</th><th>Status</th><th>Action</th></tr></thead>
                <tbody>
                    <?php foreach ($payments as $p):
                        $bCls = badge_class($p['status']);
                    ?>
                        <tr>
                            <td><strong><?php echo e($p['booking_code']); ?></strong></td>
                            <td><?php echo e($p['customer_name']); ?></td>
                            <td><?php echo e($p['bank_or_provider']); ?></td>
                            <td>ETB <?php echo number_format((float)$p['amount'], 2); ?></td>
                            <td><?php echo e($p['reference_number']); ?><?php if ($p['ft_number']) echo '<br><span class="muted small">' . e($p['ft_number']) . '</span>'; ?></td>
                            <td><a href="<?php echo e(url('backend/file.php?type=receipt&id=' . (int)$p['id'])); ?>" target="_blank" class="btn btn-sm btn-light">View</a></td>
                            <td><span class="badge <?php echo $bCls; ?>"><?php echo e(status_text($p['status'])); ?></span></td>
                            <td>
                                <?php if ($p['status'] === 'pending'): ?>
                                    <form method="POST" class="inline-form">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="action" value="verify_payment">
                                        <input type="hidden" name="payment_id" value="<?php echo (int)$p['id']; ?>">
                                        <input type="text" name="remarks" placeholder="Note">
                                        <button type="submit" name="decision" value="verified" class="btn btn-sm">Approve</button>
                                        <button type="submit" name="decision" value="rejected" class="btn btn-sm btn-danger">Reject</button>
                                    </form>
                                <?php elseif ($p['status'] === 'refund_review'): ?>
                                    <form method="POST" class="inline-form">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="action" value="mark_refunded">
                                        <input type="hidden" name="payment_id" value="<?php echo (int)$p['id']; ?>">
                                        <input type="text" name="remarks" placeholder="Refund ref / note">
                                        <button type="submit" class="btn btn-sm" data-confirm="Mark this refund as completed?">Mark Refunded</button>
                                    </form>
                                <?php else: ?>
                                    <span class="muted small"><?php echo e($p['remarks'] ? $p['remarks'] : '-'); ?></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <h2 class="mb-2">Bookings</h2>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Code</th><th>Customer</th><th>Car</th><th>Dates</th><th>Total</th><th>Status</th><th>Agent</th><th>Action</th></tr></thead>
                <tbody>
                    <?php foreach ($bookings as $b):
                        $bCls = badge_class($b['status']);
                    ?>
                        <tr>
                            <td><strong><?php echo e($b['booking_code']); ?></strong></td>
                            <td><?php echo e($b['customer_name']); ?></td>
                            <td><?php echo e($b['make'] . ' ' . $b['model']); ?><br><span class="muted small"><?php echo e($b['plate_number']); ?></span></td>
                            <td><?php echo e($b['start_date'] . ' to ' . $b['end_date']); ?></td>
                            <td>ETB <?php echo number_format((float)$b['total_price'], 2); ?></td>
                            <td><span class="badge <?php echo $bCls; ?>"><?php echo e(status_text($b['status'])); ?></span></td>
                            <td><?php echo $b['agent_name'] ? e($b['agent_name']) : '<span class="muted">-</span>'; ?></td>
                            <td>
                                <div class="flex-row">
                                    <?php if ($b['status'] === 'payment_submitted'): ?>
                                        <form method="POST" class="inline-form">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="action" value="booking_decision">
                                            <input type="hidden" name="booking_id" value="<?php echo (int)$b['id']; ?>">
                                            <button type="submit" name="decision" value="approved" class="btn btn-sm">Approve</button>
                                            <button type="submit" name="decision" value="rejected" class="btn btn-sm btn-danger">Reject</button>
                                        </form>
                                    <?php elseif ($b['status'] === 'approved' || $b['status'] === 'assigned'): ?>
                                        <form method="POST" class="inline-form">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="action" value="assign_agent">
                                            <input type="hidden" name="booking_id" value="<?php echo (int)$b['id']; ?>">
                                            <select name="agent_id" required>
                                                <option value="">Agent...</option>
                                                <?php foreach ($agents as $ag): ?>
                                                    <option value="<?php echo (int)$ag['id']; ?>" <?php if ((int)$b['agent_id'] === (int)$ag['id']) echo 'selected'; ?>><?php echo e($ag['name']); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <button type="submit" class="btn btn-sm">Assign</button>
                                        </form>
                                    <?php elseif ($b['status'] === 'returned'): ?>
                                        <form method="POST" class="inline-form">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="action" value="complete">
                                            <input type="hidden" name="booking_id" value="<?php echo (int)$b['id']; ?>">
                                            <button type="submit" class="btn btn-sm">Complete</button>
                                        </form>
                                    <?php endif; ?>
                                    <?php if (in_array($b['status'], ['pending_payment','payment_submitted','approved','assigned'], true)): ?>
                                        <form method="POST" class="inline-form">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="action" value="cancel">
                                            <input type="hidden" name="booking_id" value="<?php echo (int)$b['id']; ?>">
                                            <button type="submit" class="btn btn-sm btn-light" data-confirm="Cancel booking?">Cancel</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php page_end(); ?>
