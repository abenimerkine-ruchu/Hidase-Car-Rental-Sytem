<?php
require_once __DIR__ . '/../../../backend/db.php';
require_once __DIR__ . '/../../../backend/auth.php';
require_once __DIR__ . '/../../../backend/helpers.php';
require_once __DIR__ . '/../../layout/layout.php';

require_role('admin', $pdo);
$settings = get_settings($pdo);

$carId = 0;
if (isset($_GET['id'])) {
    $carId = (int)$_GET['id'];
} elseif (isset($_POST['car_id'])) {
    $carId = (int)$_POST['car_id'];
}

$stmt = $pdo->prepare("SELECT * FROM cars WHERE id = ?");
$stmt->execute([$carId]);
$car = $stmt->fetch();

if (!$car) {
    page_start('Edit Vehicle');
    echo '<div class="alert alert-err">Vehicle not found. <a href="cars.php">Back to Vehicles</a></div>';
    page_end();
    exit;
}

$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    $catId = (int)$_POST['category_id'];
    $make = trim($_POST['make']);
    $model = trim($_POST['model']);
    $year = (int)$_POST['year'];
    $plate = strtoupper(trim($_POST['plate_number']));
    $color = trim($_POST['color']);
    $trans = $_POST['transmission'];
    $fuel = $_POST['fuel_type'];
    $seats = (int)$_POST['seats'];
    $rate = (float)$_POST['daily_rate'];
    $mileage = max(0, (int)$_POST['mileage']);
    $status = isset($_POST['status']) ? $_POST['status'] : 'available';
    $desc = isset($_POST['description']) ? trim($_POST['description']) : '';
    $resetImg = isset($_POST['reset_image']);

    if ($make === '' || $model === '' || $plate === '' || $rate <= 0) {
        $err = 'Make, model, plate number, and a positive daily rate are required.';
    } elseif ($year < 1980 || $year > (int)date('Y') + 1) {
        $err = 'Enter a valid year between 1980 and ' . ((int)date('Y') + 1) . '.';
    } elseif ($seats < 2 || $seats > 15) {
        $err = 'Seats must be between 2 and 15.';
    } elseif ($trans !== 'Automatic' && $trans !== 'Manual') {
        $err = 'Choose Automatic or Manual transmission.';
    } elseif ($fuel !== 'Petrol' && $fuel !== 'Diesel' && $fuel !== 'Hybrid' && $fuel !== 'Electric') {
        $err = 'Choose a valid fuel type.';
    } elseif ($status !== 'available' && $status !== 'maintenance' && $status !== 'inactive') {
        $err = 'Choose a valid fleet status.';
    } elseif ($status === 'inactive') {
        $cnt = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE car_id = ? AND status IN ('pending_payment','payment_submitted','approved','assigned','active','returned')");
        $cnt->execute([$carId]);
        if ((int)$cnt->fetchColumn() > 0) {
            $err = 'Cannot archive a car with open bookings.';
        }
    }

    $oldImg = $car['image_url'];
    $newImg = $oldImg;
    $uploadedNew = false;

    // Handle photo upload or reset to default placeholder
    if ($err === '') {
        if ($resetImg) {
            $newImg = 'frontend/images/placeholder.svg';
        } elseif (!empty($_FILES['image']['name'])) {
            $up = upload_file($_FILES['image'], 'cars', ['jpg', 'jpeg', 'png', 'webp']);
            if (!$up['ok']) {
                $err = $up['error'];
            } else {
                $newImg = $up['path'];
                $uploadedNew = true;
            }
        }
    }

    if ($err === '') {
        try {
            $pdo->prepare("
                UPDATE cars
                SET category_id = ?, make = ?, model = ?, year = ?, plate_number = ?,
                    color = ?, transmission = ?, fuel_type = ?, seats = ?, daily_rate = ?,
                    mileage = ?, status = ?, image_url = ?, description = ?
                WHERE id = ?
            ")->execute([
                $catId, $make, $model, $year, $plate,
                $color, $trans, $fuel, $seats, $rate,
                $mileage, $status, $newImg, $desc,
                $carId
            ]);

            // Remove old uploaded photo only (starter photos in frontend/images/ are protected)
            if ($newImg !== $oldImg) {
                delete_file($oldImg);
            }

            log_action($pdo, user_id(), 'car_updated', $plate . ' (id ' . $carId . ')');
            $msg = 'Vehicle and photo updated successfully.';

            // Reload fresh row for display
            $stmt->execute([$carId]);
            $car = $stmt->fetch();
        } catch (PDOException $ex) {
            if ($uploadedNew) {
                delete_file($newImg);
            }
            if ($ex->getCode() == 23000) {
                $err = 'That plate number already belongs to another vehicle.';
            } else {
                $err = 'Could not save vehicle changes.';
            }
        }
    }
}

$cats = $pdo->query("SELECT * FROM categories ORDER BY name")->fetchAll();
$live = car_display_status($pdo, $car, $settings);

page_start('Edit Vehicle');
?>
<div class="layout-sidebar">
    <?php admin_sidebar('cars'); ?>
    <div>
        <div class="page-head">
            <div>
                <span class="eyebrow">Edit Vehicle</span>
                <h1><?php echo e($car['year'] . ' ' . $car['make'] . ' ' . $car['model']); ?></h1>
            </div>
            <div class="flex-row">
                <a href="<?php echo e(url('frontend/pages/public/car_details.php?id=' . $carId)); ?>" target="_blank" class="btn btn-sm btn-light">View Public Page</a>
                <a href="cars.php" class="btn btn-sm btn-light">&larr; Back to Vehicles</a>
            </div>
        </div>

        <?php if ($msg !== ''): ?><div class="alert alert-ok"><?php echo e($msg); ?></div><?php endif; ?>
        <?php if ($err !== ''): ?><div class="alert alert-err"><?php echo e($err); ?></div><?php endif; ?>

        <form method="POST" enctype="multipart/form-data">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="car_id" value="<?php echo $carId; ?>">

            <div class="card mb-3">
                <h3 class="mb-2">Vehicle Photo</h3>
                <div class="grid-2" style="margin-bottom:0; align-items:center;">
                    <div>
                        <img id="image_preview"
                             src="<?php echo e(img_url($car['image_url'])); ?>"
                             data-original="<?php echo e(img_url($car['image_url'])); ?>"
                             data-placeholder="<?php echo e(url('frontend/images/placeholder.svg')); ?>"
                             alt="<?php echo e($car['make'] . ' ' . $car['model']); ?>"
                             class="car-banner"
                             style="margin-bottom:8px; height:240px;">
                        <p id="preview_note" class="muted small">Current photo</p>
                    </div>
                    <div>
                        <div class="field">
                            <label for="image_input">Upload New Photo</label>
                            <input type="file" id="image_input" name="image" accept=".jpg,.jpeg,.png,.webp">
                            <p class="muted small mt-1">Allowed: JPG, PNG, or WEBP (max 5 MB). Preview updates instantly before saving.</p>
                        </div>
                        <div class="field">
                            <label class="small muted" style="font-weight:500;">
                                <input type="checkbox" id="reset_image" name="reset_image" value="1"> Reset to default placeholder image
                            </label>
                        </div>
                        <button type="submit" class="btn">Save Changes</button>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="flex-row space-between mb-2">
                    <h3>Vehicle Details</h3>
                    <span class="badge <?php echo badge_class($live); ?>"><?php echo e(status_text($live)); ?></span>
                </div>
                <div class="form-grid">
                    <div class="field">
                        <label>Category</label>
                        <select name="category_id">
                            <?php foreach ($cats as $c): ?>
                                <option value="<?php echo (int)$c['id']; ?>" <?php if ((int)$car['category_id'] === (int)$c['id']) echo 'selected'; ?>>
                                    <?php echo e($c['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field"><label>Make</label><input type="text" name="make" value="<?php echo e($car['make']); ?>" required></div>
                    <div class="field"><label>Model</label><input type="text" name="model" value="<?php echo e($car['model']); ?>" required></div>
                    <div class="field"><label>Year</label><input type="number" name="year" value="<?php echo (int)$car['year']; ?>" required></div>
                    <div class="field"><label>Plate Number</label><input type="text" name="plate_number" value="<?php echo e($car['plate_number']); ?>" required></div>
                    <div class="field"><label>Color</label><input type="text" name="color" value="<?php echo e($car['color']); ?>"></div>
                    <div class="field">
                        <label>Transmission</label>
                        <select name="transmission">
                            <option <?php if ($car['transmission'] === 'Automatic') echo 'selected'; ?>>Automatic</option>
                            <option <?php if ($car['transmission'] === 'Manual') echo 'selected'; ?>>Manual</option>
                        </select>
                    </div>
                    <div class="field">
                        <label>Fuel Type</label>
                        <select name="fuel_type">
                            <option <?php if ($car['fuel_type'] === 'Petrol') echo 'selected'; ?>>Petrol</option>
                            <option <?php if ($car['fuel_type'] === 'Diesel') echo 'selected'; ?>>Diesel</option>
                            <option <?php if ($car['fuel_type'] === 'Hybrid') echo 'selected'; ?>>Hybrid</option>
                            <option <?php if ($car['fuel_type'] === 'Electric') echo 'selected'; ?>>Electric</option>
                        </select>
                    </div>
                    <div class="field"><label>Seats</label><input type="number" name="seats" value="<?php echo (int)$car['seats']; ?>" min="2" max="15"></div>
                    <div class="field"><label>Daily Rate (ETB)</label><input type="number" name="daily_rate" step="0.01" value="<?php echo e($car['daily_rate']); ?>" required></div>
                    <div class="field"><label>Mileage (km)</label><input type="number" name="mileage" value="<?php echo (int)$car['mileage']; ?>" min="0"></div>
                    <div class="field">
                        <label>Fleet Status</label>
                        <select name="status">
                            <option value="available" <?php if ($car['status'] === 'available') echo 'selected'; ?>>Available</option>
                            <option value="maintenance" <?php if ($car['status'] === 'maintenance') echo 'selected'; ?>>Maintenance</option>
                            <option value="inactive" <?php if ($car['status'] === 'inactive') echo 'selected'; ?>>Archived</option>
                        </select>
                    </div>
                </div>
                <div class="field">
                    <label>Description</label>
                    <textarea name="description" rows="3"><?php echo e($car['description']); ?></textarea>
                </div>
                <div class="flex-row">
                    <button type="submit" class="btn">Save All Changes</button>
                    <a href="cars.php" class="btn btn-light">Cancel</a>
                </div>
            </div>
        </form>
    </div>
</div>
<?php page_end(); ?>
