<?php
require_once __DIR__ . '/../../../backend/db.php';
require_once __DIR__ . '/../../../backend/auth.php';
require_once __DIR__ . '/../../../backend/helpers.php';
require_once __DIR__ . '/../../layout/layout.php';

require_role('agent', $pdo);
$settings = get_settings($pdo);
$today = today_date($settings);
$bkId = 0;
if (isset($_GET['booking_id'])) {
    $bkId = (int)$_GET['booking_id'];
} elseif (isset($_POST['booking_id'])) {
    $bkId = (int)$_POST['booking_id'];
}

$s = $pdo->prepare("
    SELECT b.*, u.name AS customer_name, u.phone AS customer_phone,
           u.driver_license_no AS user_lic, u.driver_license_expiry AS user_exp,
           c.id AS car_id, c.year, c.make, c.model, c.plate_number, c.mileage AS car_mileage,
           (SELECT COUNT(*) FROM payments p WHERE p.booking_id = b.id AND p.status = 'verified') AS paid_count
    FROM booking_assignments ba
    JOIN bookings b ON b.id = ba.booking_id
    JOIN users u ON u.id = b.user_id
    JOIN cars c ON c.id = b.car_id
    WHERE b.id = ? AND ba.agent_id = ?
");
$s->execute([$bkId, user_id()]);
$bk = $s->fetch();

if (!$bk) {
    page_start('Inspection');
    echo '<div class="alert alert-err">Assigned booking not found.</div>';
    page_end();
    exit;
}

$msg = $err = '';
$licNo = $bk['driver_license_no'] ? $bk['driver_license_no'] : ($bk['user_lic'] ? $bk['user_lic'] : '');
$licExp = $bk['driver_license_expiry'] ? $bk['driver_license_expiry'] : ($bk['user_exp'] ? $bk['user_exp'] : '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = isset($_POST['action']) ? $_POST['action'] : '';

    if ($action === 'pickup' && $bk['status'] === 'assigned') {
        $mileage = isset($_POST['mileage']) ? (int)$_POST['mileage'] : 0;
        $fuel = isset($_POST['fuel_level']) ? $_POST['fuel_level'] : 'full';
        $ext = isset($_POST['exterior_condition']) ? trim($_POST['exterior_condition']) : '';
        $int = isset($_POST['interior_condition']) ? trim($_POST['interior_condition']) : '';
        $notes = isset($_POST['notes']) ? trim($_POST['notes']) : '';

        if ($mileage < (int)$bk['car_mileage'] || $ext === '' || $int === '') {
            $err = 'Mileage must be at least ' . (int)$bk['car_mileage'] . ' km and conditions are required.';
        } else {
            $photoPath = null;
            if (!empty($_FILES['photo']['name'])) {
                $up = upload_file($_FILES['photo'], 'inspections', ['jpg', 'jpeg', 'png', 'webp']);
                if (!$up['ok']) $err = $up['error'];
                else $photoPath = $up['path'];
            }
            if ($err === '') {
                $pdo->prepare("
                    INSERT INTO vehicle_inspections (booking_id, car_id, agent_id, inspection_type, mileage, fuel_level, exterior_condition, interior_condition, notes, photo_path)
                    VALUES (?, ?, ?, 'pickup', ?, ?, ?, ?, ?, ?)
                ")->execute([$bkId, $bk['car_id'], user_id(), $mileage, $fuel, $ext, $int, $notes, $photoPath]);
                notify($pdo, $bk['user_id'], 'Pickup Ready: ' . $bk['booking_code'], 'Please sign the pickup inspection to receive the keys.');
                $msg = 'Pickup inspection saved.';
            }
        }
    }

    if ($action === 'handover' && $bk['status'] === 'assigned') {
        if (isset($_POST['driver_license_no'])) {
            $licNo = strtoupper(trim($_POST['driver_license_no']));
        }
        if (isset($_POST['driver_license_expiry'])) {
            $licExp = trim($_POST['driver_license_expiry']);
        }

        if ((int)$bk['paid_count'] <= 0) {
            $err = 'Payment is not verified yet.';
        } elseif ($today < $bk['start_date'] || $today > $bk['end_date']) {
            $err = "Pickup is only allowed between {$bk['start_date']} and {$bk['end_date']}.";
        } elseif ($licNo === '' || !valid_date($licExp) || $licExp < $today) {
            $err = 'A valid, non-expired driver license is required.';
        } else {
            $p = $pdo->prepare("SELECT * FROM vehicle_inspections WHERE booking_id = ? AND inspection_type = 'pickup'");
            $p->execute([$bkId]);
            $pi = $p->fetch();
            if (!$pi || (int)$pi['customer_acknowledged'] !== 1) {
                $err = 'Customer must sign the pickup inspection first.';
            } else {
                $pdo->beginTransaction();
                $pdo->prepare("UPDATE vehicle_inspections SET handover_confirmed = 1, confirmed_at = NOW() WHERE id = ?")->execute([$pi['id']]);
                $pdo->prepare("UPDATE bookings SET status = 'active', driver_license_no = ?, driver_license_expiry = ? WHERE id = ?")->execute([$licNo, $licExp, $bkId]);
                $pdo->prepare("UPDATE users SET driver_license_no = ?, driver_license_expiry = ? WHERE id = ?")->execute([$licNo, $licExp, $bk['user_id']]);
                $pdo->prepare("UPDATE cars SET mileage = GREATEST(mileage, ?) WHERE id = ?")->execute([$pi['mileage'], $bk['car_id']]);
                log_booking_status($pdo, $bkId, 'assigned', 'active', user_id(), "Handover confirmed (DL: $licNo)");
                notify($pdo, $bk['user_id'], 'Rental Started: ' . $bk['booking_code'], 'Drive safely!');
                $pdo->commit();
                $bk['status'] = 'active';
                $msg = 'Handover confirmed! Rental is now active.';
            }
        }
    }

    if ($action === 'return' && $bk['status'] === 'active') {
        $mileage = isset($_POST['mileage']) ? (int)$_POST['mileage'] : 0;
        $fuel = isset($_POST['fuel_level']) ? $_POST['fuel_level'] : 'full';
        $ext = isset($_POST['exterior_condition']) ? trim($_POST['exterior_condition']) : '';
        $int = isset($_POST['interior_condition']) ? trim($_POST['interior_condition']) : '';
        $notes = isset($_POST['notes']) ? trim($_POST['notes']) : '';
        $hasDamage = isset($_POST['has_damage']);

        if ($mileage < (int)$bk['car_mileage'] || $ext === '' || $int === '') {
            $err = 'Return mileage must be at least ' . (int)$bk['car_mileage'] . ' km.';
        } else {
            $evPath = null;
            if ($hasDamage && !empty($_FILES['evidence']['name'])) {
                $up = upload_file($_FILES['evidence'], 'damage', ['jpg', 'jpeg', 'png', 'webp', 'pdf'], true);
                if (!$up['ok']) $err = $up['error'];
                else $evPath = $up['path'];
            }
            if ($err === '') {
                $late = calc_late_fee($bk, $today, $settings);
                $newTotal = round((float)$bk['total_price'] + $late['fee'], 2);

                $pdo->beginTransaction();
                $pdo->prepare("
                    INSERT INTO vehicle_inspections (booking_id, car_id, agent_id, inspection_type, mileage, fuel_level, exterior_condition, interior_condition, notes)
                    VALUES (?, ?, ?, 'return', ?, ?, ?, ?, ?)
                ")->execute([$bkId, $bk['car_id'], user_id(), $mileage, $fuel, $ext, $int, $notes]);

                if ($hasDamage) {
                    $severity = isset($_POST['severity']) ? $_POST['severity'] : 'minor';
                    $dmgDesc = isset($_POST['damage_desc']) ? trim($_POST['damage_desc']) : 'Damage reported';
                    $estCost = isset($_POST['est_cost']) ? max(0, (float)$_POST['est_cost']) : 0;
                    $pdo->prepare("
                        INSERT INTO damage_reports (booking_id, car_id, reported_by, severity, description, estimated_cost, evidence_path)
                        VALUES (?, ?, ?, ?, ?, ?, ?)
                    ")->execute([$bkId, $bk['car_id'], user_id(), $severity, $dmgDesc, $estCost, $evPath]);
                    $pdo->prepare("UPDATE cars SET status = 'maintenance', mileage = GREATEST(mileage, ?) WHERE id = ?")->execute([$mileage, $bk['car_id']]);
                } else {
                    $pdo->prepare("UPDATE cars SET mileage = GREATEST(mileage, ?) WHERE id = ?")->execute([$mileage, $bk['car_id']]);
                }

                $pdo->prepare("UPDATE bookings SET status = 'returned', late_days = ?, late_fee_amount = ?, total_price = ? WHERE id = ?")
                    ->execute([$late['days'], $late['fee'], $newTotal, $bkId]);
                log_booking_status($pdo, $bkId, 'active', 'returned', user_id(), $late['days'] > 0 ? "Returned {$late['days']}d late" : 'Returned');
                if ($late['days'] > 0) {
                    notify($pdo, $bk['user_id'], 'Late Fee: ' . $bk['booking_code'], "Returned {$late['days']} day(s) late. Fee: ETB " . number_format($late['fee'], 2));
                }
                notify_role($pdo, 'admin', 'Vehicle Returned: ' . $bk['booking_code'], $hasDamage ? 'Damage reported — review required.' : 'Ready to finalize.');
                $pdo->commit();
                $bk['status'] = 'returned';
                $msg = 'Return inspection saved.' . ($late['days'] > 0 ? " Late fee: ETB " . number_format($late['fee'], 2) : '');
            }
        }
    }
}

$pStmt = $pdo->prepare("SELECT * FROM vehicle_inspections WHERE booking_id = ? AND inspection_type = 'pickup'");
$pStmt->execute([$bkId]);
$pickup = $pStmt->fetch();

$lateNow = ($bk['status'] === 'active') ? calc_late_fee($bk, $today, $settings) : ['days' => 0, 'fee' => 0.0];

page_start('Inspection');
?>
<div class="card card-narrow">
    <span class="eyebrow">Inspection</span>
    <h1><?php echo e($bk['booking_code']); ?></h1>
    <p class="muted mb-2">
        <?php echo e($bk['year'] . ' ' . $bk['make'] . ' ' . $bk['model'] . ' (' . $bk['plate_number'] . ')'); ?> &middot;
        <?php echo e($bk['customer_name']); ?> &middot; <?php echo e($bk['start_date'] . ' to ' . $bk['end_date']); ?>
    </p>

    <?php if ($msg): ?><div class="alert alert-ok"><?php echo e($msg); ?></div><?php endif; ?>
    <?php if ($err): ?><div class="alert alert-err"><?php echo e($err); ?></div><?php endif; ?>

    <?php if ($bk['status'] === 'assigned' && !$pickup): ?>
        <h3 class="mb-2">Step 1: Pickup Inspection</h3>
        <form method="POST" enctype="multipart/form-data">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="booking_id" value="<?php echo (int)$bkId; ?>">
            <input type="hidden" name="action" value="pickup">
            <div class="form-grid">
                <div class="field"><label>Mileage (km)</label><input type="number" name="mileage" min="<?php echo (int)$bk['car_mileage']; ?>" value="<?php echo (int)$bk['car_mileage']; ?>" required></div>
                <div class="field"><label>Fuel Level</label>
                    <select name="fuel_level"><option value="full">Full</option><option value="three_quarters">3/4</option><option value="half">Half</option><option value="quarter">1/4</option><option value="empty">Empty</option></select>
                </div>
                <div class="field"><label>Exterior Condition</label><input type="text" name="exterior_condition" value="Good" required></div>
                <div class="field"><label>Interior Condition</label><input type="text" name="interior_condition" value="Clean" required></div>
            </div>
            <div class="field"><label>Notes</label><textarea name="notes" rows="2"></textarea></div>
            <div class="field"><label>Photo (optional)</label><input type="file" name="photo" accept=".jpg,.jpeg,.png,.webp"></div>
            <button type="submit" class="btn">Save Pickup Inspection</button>
        </form>

    <?php elseif ($bk['status'] === 'assigned' && $pickup): ?>
        <h3 class="mb-2">Step 2: Confirm Handover</h3>
        <?php if ((int)$pickup['customer_acknowledged'] === 1): ?>
            <div class="alert alert-ok">Customer signed as <strong><?php echo e($pickup['customer_signature']); ?></strong>.</div>
            <form method="POST">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="booking_id" value="<?php echo (int)$bkId; ?>">
                <input type="hidden" name="action" value="handover">
                <div class="form-grid">
                    <div class="field"><label>Driver License No.</label><input type="text" name="driver_license_no" value="<?php echo e($licNo); ?>" required></div>
                    <div class="field"><label>License Expiry</label><input type="date" name="driver_license_expiry" value="<?php echo e($licExp); ?>" min="<?php echo e($today); ?>" required></div>
                </div>
                <button type="submit" class="btn">Confirm Handover &amp; Start Trip</button>
            </form>
        <?php else: ?>
            <div class="alert alert-info">Waiting for the customer to sign the pickup inspection first.</div>
        <?php endif; ?>

    <?php elseif ($bk['status'] === 'active'): ?>
        <?php if ($lateNow['days'] > 0): ?>
            <div class="alert alert-err">Overdue by <?php echo $lateNow['days']; ?> day(s). Late fee: ETB <?php echo number_format($lateNow['fee'], 2); ?>.</div>
        <?php endif; ?>
        <h3 class="mb-2">Return Inspection</h3>
        <form method="POST" enctype="multipart/form-data">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="booking_id" value="<?php echo (int)$bkId; ?>">
            <input type="hidden" name="action" value="return">
            <div class="form-grid">
                <div class="field"><label>Return Mileage (km)</label><input type="number" name="mileage" min="<?php echo (int)$bk['car_mileage']; ?>" value="<?php echo (int)$bk['car_mileage']; ?>" required></div>
                <div class="field"><label>Fuel Level</label>
                    <select name="fuel_level"><option value="full">Full</option><option value="three_quarters">3/4</option><option value="half">Half</option><option value="quarter">1/4</option><option value="empty">Empty</option></select>
                </div>
                <div class="field"><label>Exterior</label><input type="text" name="exterior_condition" value="Good" required></div>
                <div class="field"><label>Interior</label><input type="text" name="interior_condition" value="Clean" required></div>
            </div>
            <div class="field"><label>Notes</label><textarea name="notes" rows="2"></textarea></div>
            <div class="card mb-2">
                <label><input type="checkbox" name="has_damage" id="has_damage" value="1"> Report new damage</label>
                <div id="damage_fields" style="display:none; margin-top:12px;">
                    <div class="form-grid">
                        <div class="field"><label>Severity</label><select name="severity"><option value="minor">Minor</option><option value="moderate">Moderate</option><option value="major">Major</option></select></div>
                        <div class="field"><label>Est. Cost (ETB)</label><input type="number" name="est_cost" step="0.01" min="0" value="0"></div>
                    </div>
                    <div class="field"><label>Description</label><textarea name="damage_desc" rows="2"></textarea></div>
                    <div class="field"><label>Evidence Photo/PDF</label><input type="file" name="evidence" accept=".jpg,.jpeg,.png,.webp,.pdf"></div>
                </div>
            </div>
            <button type="submit" class="btn">Complete Return Inspection</button>
        </form>
    <?php else: ?>
        <div class="alert alert-info">Booking status: <strong><?php echo e(status_text($bk['status'])); ?></strong>.</div>
    <?php endif; ?>

    <div class="mt-2"><a href="dashboard.php" class="btn btn-light btn-sm">Back to Dashboard</a></div>
</div>
<?php page_end(); ?>
