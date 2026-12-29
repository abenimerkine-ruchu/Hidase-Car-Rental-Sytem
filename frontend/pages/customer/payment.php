<?php
require_once __DIR__ . '/../../../backend/db.php';
require_once __DIR__ . '/../../../backend/auth.php';
require_once __DIR__ . '/../../../backend/helpers.php';
require_once __DIR__ . '/../../layout/layout.php';

require_role('customer', $pdo);
$settings = get_settings($pdo);
expire_holds($pdo);

$bkId = 0;
if (isset($_GET['booking_id'])) {
    $bkId = (int)$_GET['booking_id'];
} elseif (isset($_POST['booking_id'])) {
    $bkId = (int)$_POST['booking_id'];
}

$s = $pdo->prepare("
    SELECT b.*, c.make, c.model, c.year, c.plate_number
    FROM bookings b
    JOIN cars c ON c.id = b.car_id
    WHERE b.id = ? AND b.user_id = ?
");
$s->execute([$bkId, user_id()]);
$bk = $s->fetch();

if (!$bk) {
    page_start('Payment');
    echo '<div class="alert alert-err">Booking not found.</div>';
    page_end();
    exit;
}

$methods = $pdo->query("SELECT * FROM payment_methods WHERE is_active = 1 ORDER BY id ASC")->fetchAll();
$ok = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $methodId = isset($_POST['payment_method_id']) ? (int)$_POST['payment_method_id'] : 0;
    $ref = isset($_POST['reference_number']) ? strtoupper(trim($_POST['reference_number'])) : '';
    $ft = isset($_POST['ft_number']) ? strtoupper(trim($_POST['ft_number'])) : '';
    $file = isset($_FILES['receipt']) ? $_FILES['receipt'] : [];

    if ($bk['status'] !== 'pending_payment') {
        $err = 'Payment cannot be submitted for this booking status.';
    } elseif ($methodId <= 0 || $ref === '') {
        $err = 'Select a payment method and enter your transaction reference.';
    } else {
        $up = upload_file($file, 'receipts', ['jpg', 'jpeg', 'png', 'webp', 'pdf'], true);
        if (!$up['ok']) {
            $err = $up['error'];
        } else {
            try {
                $pdo->beginTransaction();
                $chk = $pdo->prepare("SELECT status, total_price FROM bookings WHERE id = ? FOR UPDATE");
                $chk->execute([$bkId]);
                $fresh = $chk->fetch();

                if (!$fresh || $fresh['status'] !== 'pending_payment') {
                    $pdo->rollBack();
                    delete_file($up['path']);
                    $err = 'Booking is no longer awaiting payment.';
                } else {
                    $ftValue = $ft !== '' ? $ft : null;
                    $pdo->prepare("
                        INSERT INTO payments (booking_id, user_id, payment_method_id, amount, reference_number, ft_number, receipt_path, status)
                        VALUES (?, ?, ?, ?, ?, ?, ?, 'pending')
                    ")->execute([$bkId, user_id(), $methodId, $fresh['total_price'], $ref, $ftValue, $up['path']]);

                    $reviewHrs = max(1, (int)$settings['payment_review_hours']);
                    $newExp = date('Y-m-d H:i:s', time() + $reviewHrs * 3600);
                    $pdo->prepare("UPDATE bookings SET status = 'payment_submitted', expires_at = ? WHERE id = ?")->execute([$newExp, $bkId]);

                    log_booking_status($pdo, $bkId, 'pending_payment', 'payment_submitted', user_id(), 'Ref: ' . $ref);
                    notify_role($pdo, 'admin', 'Payment Submitted: ' . $bk['booking_code'], 'Ref ' . $ref . ' submitted for review.');
                    log_action($pdo, user_id(), 'payment_submitted', $bk['booking_code']);
                    $pdo->commit();

                    $ok = 'Payment proof uploaded! Hold extended by ' . $reviewHrs . ' hours while admin checks it.';
                    $bk['status'] = 'payment_submitted';
                }
            } catch (PDOException $ex) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                delete_file($up['path']);
                if ($ex->getCode() == 23000) {
                    $err = 'That reference or FT number is already used on another payment.';
                } else {
                    $err = 'Failed to save payment proof.';
                }
            }
        }
    }
}

page_start('Payment');
?>
<div class="card card-narrow">
    <span class="eyebrow">Payment</span>
    <h1>Pay for <?php echo e($bk['booking_code']); ?></h1>
    <p class="muted mb-2">
        <?php echo e($bk['year'] . ' ' . $bk['make'] . ' ' . $bk['model']); ?> (<?php echo e($bk['plate_number']); ?>) &middot;
        Amount Due: <strong class="price">ETB <?php echo number_format((float)$bk['total_price'], 2); ?></strong>
    </p>

    <?php if ($err): ?><div class="alert alert-err"><?php echo e($err); ?></div><?php endif; ?>
    <?php if ($ok): ?><div class="alert alert-ok"><?php echo e($ok); ?> <a href="my_bookings.php">View My Bookings</a></div><?php endif; ?>

    <div class="grid-3">
        <?php foreach ($methods as $m): ?>
            <div class="card">
                <h4 class="accent mb-1"><?php echo e(status_text($m['method_type'])); ?></h4>
                <p class="small"><strong><?php echo e($m['bank_or_provider']); ?></strong></p>
                <p class="small"><?php echo e($m['account_name']); ?></p>
                <p class="small"><code><?php echo e($m['account_number']); ?></code></p>
                <p class="muted small mt-1"><?php echo e($m['instructions']); ?></p>
            </div>
        <?php endforeach; ?>
    </div>

    <?php if ($bk['status'] === 'pending_payment'): ?>
        <form method="POST" enctype="multipart/form-data">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="booking_id" value="<?php echo (int)$bkId; ?>">
            <div class="form-grid">
                <div class="field">
                    <label>Payment Method</label>
                    <select name="payment_method_id" required>
                        <option value="">Select method...</option>
                        <?php foreach ($methods as $m): ?>
                            <option value="<?php echo (int)$m['id']; ?>"><?php echo e($m['bank_or_provider']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label>Amount Due (fixed)</label>
                    <input type="text" value="ETB <?php echo number_format((float)$bk['total_price'], 2); ?>" disabled>
                </div>
                <div class="field">
                    <label>Transaction Reference</label>
                    <input type="text" name="reference_number" required>
                </div>
                <div class="field">
                    <label>FT Number (optional for Telebirr)</label>
                    <input type="text" name="ft_number">
                </div>
            </div>
            <div class="field">
                <label>Receipt Screenshot / PDF (max 5 MB)</label>
                <input type="file" name="receipt" accept=".jpg,.jpeg,.png,.webp,.pdf" required>
            </div>
            <div class="flex-row">
                <button type="submit" class="btn">Submit Proof</button>
                <a href="my_bookings.php" class="btn btn-light">Back</a>
            </div>
        </form>
    <?php else: ?>
        <div class="alert alert-info">Status: <strong><?php echo e(status_text($bk['status'])); ?></strong>. <a href="my_bookings.php">Back to My Bookings</a></div>
    <?php endif; ?>
</div>
<?php page_end(); ?>
