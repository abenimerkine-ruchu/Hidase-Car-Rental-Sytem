<?php
require_once __DIR__ . '/../../../backend/db.php';
require_once __DIR__ . '/../../../backend/auth.php';
require_once __DIR__ . '/../../../backend/helpers.php';
require_once __DIR__ . '/../../layout/layout.php';

require_role('admin', $pdo);
$settings = get_settings($pdo);
$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = isset($_POST['action']) ? $_POST['action'] : '';

    if ($action === 'add') {
        $plate = isset($_POST['plate_number']) ? strtoupper(trim($_POST['plate_number'])) : '';
        $rate = isset($_POST['daily_rate']) ? (float)$_POST['daily_rate'] : 0;
        $year = isset($_POST['year']) ? (int)$_POST['year'] : 0;
        $seats = isset($_POST['seats']) ? (int)$_POST['seats'] : 5;
        $trans = isset($_POST['transmission']) ? $_POST['transmission'] : 'Automatic';
        $fuel = isset($_POST['fuel_type']) ? $_POST['fuel_type'] : 'Petrol';

        if ($plate === '' || $rate <= 0) {
            $err = 'Plate and positive rate required.';
        } elseif ($year < 1980 || $year > (int)date('Y') + 1) {
            $err = 'Enter a valid year between 1980 and ' . ((int)date('Y') + 1) . '.';
        } elseif ($seats < 2 || $seats > 15) {
            $err = 'Seats must be between 2 and 15.';
        } elseif ($trans !== 'Automatic' && $trans !== 'Manual') {
            $err = 'Choose Automatic or Manual transmission.';
        } elseif ($fuel !== 'Petrol' && $fuel !== 'Diesel' && $fuel !== 'Hybrid' && $fuel !== 'Electric') {
            $err = 'Choose a valid fuel type.';
        } else {
            $img = 'frontend/images/placeholder.svg';
            if (!empty($_FILES['image']['name'])) {
                $up = upload_file($_FILES['image'], 'cars', ['jpg', 'jpeg', 'png', 'webp']);
                if (!$up['ok']) {
                    $err = $up['error'];
                } else {
                    $img = $up['path'];
                }
            }
            if ($err === '') {
                try {
                    $desc = isset($_POST['description']) ? trim($_POST['description']) : '';
                    $pdo->prepare("
                        INSERT INTO cars (category_id, make, model, year, plate_number, color, transmission, fuel_type, seats, daily_rate, mileage, image_url, description)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ")->execute([
                        (int)$_POST['category_id'], trim($_POST['make']), trim($_POST['model']), (int)$_POST['year'],
                        $plate, trim($_POST['color']), $_POST['transmission'], $_POST['fuel_type'],
                        (int)$_POST['seats'], $rate, max(0, (int)$_POST['mileage']), $img, $desc
                    ]);
                    $msg = 'Car ' . $plate . ' added.';
                } catch (PDOException $ex) {
                    if ($ex->getCode() == 23000) {
                        $err = 'That plate number already exists.';
                    } else {
                        $err = 'Database error.';
                    }
                }
            }
        }
    }

    if ($action === 'update') {
        $cid = (int)$_POST['car_id'];
        $rate = (float)$_POST['daily_rate'];
        $st = isset($_POST['status']) ? $_POST['status'] : 'available';
        $blocked = false;
        if ($rate <= 0) {
            $err = 'Daily rate must be greater than 0.';
            $blocked = true;
        } elseif ($st !== 'available' && $st !== 'maintenance' && $st !== 'inactive') {
            $err = 'Choose a valid fleet status.';
            $blocked = true;
        } elseif ($st === 'inactive') {
            $cnt = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE car_id = ? AND status IN ('pending_payment','payment_submitted','approved','assigned','active','returned')");
            $cnt->execute([$cid]);
            if ((int)$cnt->fetchColumn() > 0) {
                $err = 'Cannot archive a car with open bookings.';
                $blocked = true;
            }
        }
        if (!$blocked) {
            $pdo->prepare("UPDATE cars SET daily_rate = ?, status = ? WHERE id = ?")->execute([$rate, $st, $cid]);
            $msg = 'Vehicle updated (existing bookings keep their old rate).';
        }
    }
}

$cats = $pdo->query("SELECT * FROM categories ORDER BY name")->fetchAll();
$cars = $pdo->query("SELECT c.*, cat.name AS category_name FROM cars c JOIN categories cat ON cat.id = c.category_id ORDER BY c.status = 'inactive', c.id DESC")->fetchAll();

page_start('Vehicles');
?>
<div class="layout-sidebar">
    <?php admin_sidebar('cars'); ?>
    <div>
        <div class="page-head">
            <div><span class="eyebrow">Admin</span><h1>Vehicles</h1></div>
            <span class="muted"><?php echo count($cars); ?> vehicle(s) &middot; Click any photo or <strong>Edit</strong> to replace its image</span>
        </div>
        <?php if ($msg): ?><div class="alert alert-ok"><?php echo e($msg); ?></div><?php endif; ?>
        <?php if ($err): ?><div class="alert alert-err"><?php echo e($err); ?></div><?php endif; ?>

        <details class="faq-item mb-3" <?php if ($err !== '') echo 'open'; ?>>
            <summary>+ Add New Vehicle</summary>
            <form method="POST" enctype="multipart/form-data" class="mt-2">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="add">
                <div class="form-grid">
                    <div class="field"><label>Category</label>
                        <select name="category_id"><?php foreach ($cats as $c): ?><option value="<?php echo (int)$c['id']; ?>"><?php echo e($c['name']); ?></option><?php endforeach; ?></select>
                    </div>
                    <div class="field"><label>Make</label><input type="text" name="make" required></div>
                    <div class="field"><label>Model</label><input type="text" name="model" required></div>
                    <div class="field"><label>Year</label><input type="number" name="year" value="<?php echo date('Y'); ?>" required></div>
                    <div class="field"><label>Plate Number</label><input type="text" name="plate_number" required></div>
                    <div class="field"><label>Color</label><input type="text" name="color" value="Silver"></div>
                    <div class="field"><label>Transmission</label><select name="transmission"><option>Automatic</option><option>Manual</option></select></div>
                    <div class="field"><label>Fuel</label><select name="fuel_type"><option>Petrol</option><option>Diesel</option><option>Hybrid</option><option>Electric</option></select></div>
                    <div class="field"><label>Seats</label><input type="number" name="seats" value="5" min="2" max="15"></div>
                    <div class="field"><label>Daily Rate (ETB)</label><input type="number" name="daily_rate" step="0.01" value="2500" required></div>
                    <div class="field"><label>Mileage (km)</label><input type="number" name="mileage" value="0" min="0"></div>
                    <div class="field">
                        <label for="image_input">Photo (JPG, PNG, WEBP)</label>
                        <input type="file" id="image_input" name="image" accept=".jpg,.jpeg,.png,.webp">
                        <img id="image_preview" src="<?php echo e(url('frontend/images/placeholder.svg')); ?>" alt="Preview" class="car-thumb mt-1" style="width:120px; height:76px;">
                        <p id="preview_note" class="muted small">Default placeholder</p>
                    </div>
                </div>
                <div class="field"><label>Description</label><textarea name="description" rows="2"></textarea></div>
                <button type="submit" class="btn">Add Vehicle</button>
            </form>
        </details>

        <div class="table-wrap">
            <table>
                <thead><tr><th>Photo</th><th>Car</th><th>Plate</th><th>Live Status</th><th>Quick Rate &amp; Status</th><th>Details / Photo</th></tr></thead>
                <tbody>
                    <?php foreach ($cars as $car):
                        $live = car_display_status($pdo, $car, $settings);
                        $cls = badge_class($live);
                    ?>
                        <tr>
                            <td>
                                <a href="car_edit.php?id=<?php echo (int)$car['id']; ?>" title="Click to change photo or edit car">
                                    <img src="<?php echo e(img_url($car['image_url'])); ?>" class="car-thumb" alt="<?php echo e($car['make'] . ' ' . $car['model']); ?>">
                                </a>
                            </td>
                            <td>
                                <strong><?php echo e($car['year'] . ' ' . $car['make'] . ' ' . $car['model']); ?></strong><br>
                                <span class="muted small"><?php echo e($car['category_name']); ?> &middot; <?php echo number_format((int)$car['mileage']); ?> km</span>
                            </td>
                            <td><?php echo e($car['plate_number']); ?></td>
                            <td><span class="badge <?php echo $cls; ?>"><?php echo e(status_text($live)); ?></span></td>
                            <td>
                                <form method="POST" class="inline-form">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="action" value="update">
                                    <input type="hidden" name="car_id" value="<?php echo (int)$car['id']; ?>">
                                    <input type="number" name="daily_rate" step="0.01" value="<?php echo e($car['daily_rate']); ?>">
                                    <select name="status">
                                        <option value="available" <?php if ($car['status'] === 'available') echo 'selected'; ?>>Available</option>
                                        <option value="maintenance" <?php if ($car['status'] === 'maintenance') echo 'selected'; ?>>Maintenance</option>
                                        <option value="inactive" <?php if ($car['status'] === 'inactive') echo 'selected'; ?>>Archived</option>
                                    </select>
                                    <button type="submit" class="btn btn-sm">Save</button>
                                </form>
                            </td>
                            <td>
                                <a href="car_edit.php?id=<?php echo (int)$car['id']; ?>" class="btn btn-sm btn-light">Edit / Photo</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php page_end(); ?>
