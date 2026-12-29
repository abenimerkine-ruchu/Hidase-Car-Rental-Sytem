<?php
require_once __DIR__ . '/../../../backend/db.php';
require_once __DIR__ . '/../../../backend/auth.php';
require_once __DIR__ . '/../../../backend/helpers.php';
require_once __DIR__ . '/../../layout/layout.php';

$settings = get_settings($pdo);
expire_holds($pdo);
$today = today_date($settings);

$carId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$stmt = $pdo->prepare("SELECT c.*, cat.name AS category_name FROM cars c JOIN categories cat ON cat.id = c.category_id WHERE c.id = ?");
$stmt->execute([$carId]);
$car = $stmt->fetch();

if (!$car || ($car['status'] === 'inactive' && !is_admin())) {
    page_start('Not Found');
    echo '<div class="alert alert-err">Vehicle not found.</div>';
    page_end();
    exit;
}

$error = '';
$start = (isset($_GET['start_date']) && valid_date($_GET['start_date'])) ? $_GET['start_date'] : '';
$end = (isset($_GET['end_date']) && valid_date($_GET['end_date'])) ? $_GET['end_date'] : '';
$licNo = '';
$licExp = '';

if (is_customer()) {
    $u = $pdo->prepare("SELECT driver_license_no, driver_license_expiry FROM users WHERE id = ?");
    $u->execute([user_id()]);
    $row = $u->fetch();
    if ($row) {
        if (!empty($row['driver_license_no'])) {
            $licNo = $row['driver_license_no'];
        }
        if (!empty($row['driver_license_expiry'])) {
            $licExp = $row['driver_license_expiry'];
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    require_role('customer', $pdo);

    $start = isset($_POST['start_date']) ? trim($_POST['start_date']) : '';
    $end = isset($_POST['end_date']) ? trim($_POST['end_date']) : '';
    $location = isset($_POST['pickup_location']) ? trim($_POST['pickup_location']) : 'Hidase Main Branch - Addis Ababa';
    $notes = isset($_POST['notes']) ? trim($_POST['notes']) : '';
    if (isset($_POST['driver_license_no'])) {
        $licNo = strtoupper(trim($_POST['driver_license_no']));
    }
    if (isset($_POST['driver_license_expiry'])) {
        $licExp = trim($_POST['driver_license_expiry']);
    }
    $maxDays = (int)$settings['max_rental_days'];

    if (!valid_date($start) || !valid_date($end) || $start < $today || $end <= $start) {
        $error = 'Choose a valid pickup date (today or later) and a return date after pickup.';
    } elseif ($location === '') {
        $error = 'Enter a pickup location.';
    } elseif ($licExp !== '' && (!valid_date($licExp) || $licExp < $today)) {
        $error = 'License expiry date must be a valid future date.';
    } else {
        $days = (int)round((strtotime($end) - strtotime($start)) / 86400);
        if ($days < 1 || $days > $maxDays) {
            $error = 'Rental must be between 1 and ' . $maxDays . ' days.';
        } else {
            $pdo->beginTransaction();
            $check = car_is_available($pdo, $carId, $start, $end, $settings, true);
            if (!$check['ok']) {
                $pdo->rollBack();
                $error = $check['msg'];
            } else {
                $rate = (float)$car['daily_rate'];
                $total = round($days * $rate, 2);
                $code = new_booking_code($pdo, $settings);
                $holdMin = max(5, (int)$settings['pending_hold_minutes']);
                $expires = date('Y-m-d H:i:s', time() + $holdMin * 60);

                $ins = $pdo->prepare("
                    INSERT INTO bookings (booking_code, user_id, car_id, start_date, end_date, total_days, daily_rate, total_price,
                        driver_license_no, driver_license_expiry, pickup_location, notes, status, expires_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending_payment', ?)
                ");
                $ins->execute([
                    $code, user_id(), $carId, $start, $end, $days, $rate, $total,
                    $licNo !== '' ? $licNo : null,
                    $licExp !== '' ? $licExp : null,
                    $location,
                    $notes !== '' ? $notes : null,
                    $expires
                ]);
                $bkId = (int)$pdo->lastInsertId();

                if ($licNo !== '') {
                    $pdo->prepare("UPDATE users SET driver_license_no = ? WHERE id = ?")->execute([$licNo, user_id()]);
                }
                if ($licExp !== '') {
                    $pdo->prepare("UPDATE users SET driver_license_expiry = ? WHERE id = ?")->execute([$licExp, user_id()]);
                }

                log_booking_status($pdo, $bkId, null, 'pending_payment', user_id(), 'Created (' . $holdMin . ' min hold)');
                notify($pdo, user_id(), 'Booking Created: ' . $code, 'Held for ' . $holdMin . ' minutes. Total: ETB ' . number_format($total, 2));
                log_action($pdo, user_id(), 'booking_created', $code . ' (' . $start . ' to ' . $end . ')');
                $pdo->commit();

                redirect('frontend/pages/customer/payment.php?booking_id=' . $bkId);
            }
        }
    }
}

$blocked = $pdo->prepare("
    SELECT start_date, end_date FROM bookings
    WHERE car_id = ? AND status IN ('pending_payment','payment_submitted','approved','assigned','active') AND end_date >= ?
    ORDER BY start_date ASC
");
$blocked->execute([$carId, $today]);
$blockedDates = $blocked->fetchAll();

$st = car_display_status($pdo, $car, $settings);
$badge = badge_class($st);
page_start($car['make'] . ' ' . $car['model']);
?>
<div class="card card-narrow">
    <img src="<?php echo e(img_url($car['image_url'])); ?>" alt="<?php echo e($car['make'] . ' ' . $car['model']); ?>" class="car-banner">
    <div class="flex-row space-between mb-2">
        <div>
            <span class="eyebrow"><?php echo e($car['category_name']); ?></span>
            <h1><?php echo e($car['year'] . ' ' . $car['make'] . ' ' . $car['model']); ?></h1>
        </div>
        <div class="text-center">
            <span class="badge <?php echo $badge; ?>"><?php echo e(status_text($st)); ?></span>
            <p class="price mt-1">ETB <?php echo number_format((float)$car['daily_rate'], 2); ?> / day</p>
        </div>
    </div>

    <div class="kpi-grid">
        <div class="kpi"><span class="muted small">Plate</span><strong><?php echo e($car['plate_number']); ?></strong></div>
        <div class="kpi"><span class="muted small">Transmission</span><strong><?php echo e($car['transmission']); ?></strong></div>
        <div class="kpi"><span class="muted small">Fuel</span><strong><?php echo e($car['fuel_type']); ?></strong></div>
        <div class="kpi"><span class="muted small">Mileage</span><strong><?php echo number_format((int)$car['mileage']); ?> km</strong></div>
    </div>

    <p class="muted mb-2"><?php echo e($car['description']); ?></p>

    <?php if (!empty($blockedDates)): ?>
        <div class="alert alert-info">
            <strong>Already reserved dates:</strong>
            <ul class="list-clean">
                <?php foreach ($blockedDates as $b): ?>
                    <li><?php echo e($b['start_date']); ?> to <?php echo e($b['end_date']); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <hr class="divider">

    <?php if ($error): ?><div class="alert alert-err"><?php echo e($error); ?></div><?php endif; ?>

    <?php if (!is_logged_in()): ?>
        <div class="alert alert-info">
            Please <a href="<?php echo e(url('frontend/pages/auth/login.php')); ?>">login</a> or
            <a href="<?php echo e(url('frontend/pages/auth/register.php')); ?>">register</a> as a customer to book this car.
        </div>
    <?php elseif (!is_customer()): ?>
        <div class="alert alert-info">Only customer accounts can make bookings.</div>
    <?php else: ?>
        <h3 class="mb-1">Reserve This Car</h3>
        <p class="muted small mb-2">
            Hold: <?php echo (int)$settings['pending_hold_minutes']; ?> min unpaid &middot;
            Free cancel <?php echo (int)$settings['free_cancel_hours']; ?>+ hrs before pickup &middot;
            Max <?php echo (int)$settings['max_rental_days']; ?> days.
        </p>
        <form method="POST">
            <?php echo csrf_field(); ?>
            <input type="hidden" id="daily_rate" value="<?php echo e($car['daily_rate']); ?>">
            <div class="form-grid">
                <div class="field">
                    <label>Pickup Date</label>
                    <input type="date" id="start_date" name="start_date" min="<?php echo e($today); ?>" value="<?php echo e($start); ?>" required>
                </div>
                <div class="field">
                    <label>Return Date</label>
                    <input type="date" id="end_date" name="end_date" min="<?php echo e($today); ?>" value="<?php echo e($end); ?>" required>
                </div>
                <div class="field">
                    <label>Driver License No. (needed at pickup)</label>
                    <input type="text" name="driver_license_no" value="<?php echo e($licNo); ?>" placeholder="DL-0012345">
                </div>
                <div class="field">
                    <label>License Expiry Date</label>
                    <input type="date" name="driver_license_expiry" value="<?php echo e($licExp); ?>" min="<?php echo e($today); ?>">
                </div>
            </div>
            <div class="field">
                <label>Pickup Location</label>
                <input type="text" name="pickup_location" value="Hidase Main Branch - Addis Ababa" required>
            </div>
            <div class="field">
                <label>Notes (optional)</label>
                <textarea name="notes" rows="2"></textarea>
            </div>
            <p class="mb-2"><strong>Estimated Total:</strong> <span id="estimated_total" class="price">ETB 0.00</span></p>
            <button type="submit" class="btn">Reserve &amp; Go to Payment</button>
        </form>
    <?php endif; ?>
</div>
<?php page_end(); ?>
