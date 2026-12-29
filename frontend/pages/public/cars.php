<?php
require_once __DIR__ . '/../../../backend/db.php';
require_once __DIR__ . '/../../../backend/auth.php';
require_once __DIR__ . '/../../../backend/helpers.php';
require_once __DIR__ . '/../../layout/layout.php';

$settings = get_settings($pdo);
expire_holds($pdo);
$today = today_date($settings);

$q = isset($_GET['q']) ? trim($_GET['q']) : '';
$catId = isset($_GET['category_id']) ? (int)$_GET['category_id'] : 0;
$start = isset($_GET['start_date']) ? trim($_GET['start_date']) : '';
$end = isset($_GET['end_date']) ? trim($_GET['end_date']) : '';
$dateErr = '';
$useDates = false;

if ($start !== '' || $end !== '') {
    if (!valid_date($start) || !valid_date($end) || $start < $today || $end <= $start) {
        $dateErr = 'Choose a valid pickup date (today or later) and a return date after pickup.';
    } else {
        $useDates = true;
    }
}

$sql = "
    SELECT c.*, cat.name AS category_name
    FROM cars c
    JOIN categories cat ON cat.id = c.category_id
    WHERE c.status != 'inactive'
";
$params = [];
if ($catId > 0) {
    $sql .= " AND c.category_id = ?";
    $params[] = $catId;
}
if ($q !== '') {
    $sql .= " AND (c.make LIKE ? OR c.model LIKE ? OR c.plate_number LIKE ?)";
    $like = "%$q%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
$sql .= " ORDER BY (c.status = 'available') DESC, c.daily_rate ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$allCars = $stmt->fetchAll();

$cars = [];
foreach ($allCars as $car) {
    if ($useDates) {
        $check = car_is_available($pdo, $car['id'], $start, $end, $settings);
        if (!$check['ok']) continue;
    }
    $cars[] = $car;
}

$categories = $pdo->query("SELECT id, name FROM categories ORDER BY name ASC")->fetchAll();
page_start('Cars');
?>
<div class="page-head">
    <div>
        <span class="eyebrow">Fleet</span>
        <h1>Available Cars</h1>
    </div>
    <span class="muted"><?php echo count($cars); ?> vehicle(s)</span>
</div>

<?php if ($dateErr): ?>
    <div class="alert alert-err"><?php echo e($dateErr); ?></div>
<?php endif; ?>

<form method="GET" class="filter-bar">
    <input type="text" name="q" value="<?php echo e($q); ?>" placeholder="Search make, model, plate...">
    <select name="category_id">
        <option value="">All Categories</option>
        <?php foreach ($categories as $cat): ?>
            <option value="<?php echo (int)$cat['id']; ?>" <?php if ($catId === (int)$cat['id']) echo 'selected'; ?>>
                <?php echo e($cat['name']); ?>
            </option>
        <?php endforeach; ?>
    </select>
    <input type="date" name="start_date" min="<?php echo e($today); ?>" value="<?php echo e($start); ?>" title="Pickup Date">
    <input type="date" name="end_date" min="<?php echo e($today); ?>" value="<?php echo e($end); ?>" title="Return Date">
    <button type="submit" class="btn btn-sm">Filter</button>
    <?php if ($q !== '' || $catId > 0 || $start !== '' || $end !== ''): ?>
        <a href="cars.php" class="btn btn-sm btn-light">Reset</a>
    <?php endif; ?>
</form>

<?php if (empty($cars)): ?>
    <div class="card"><p class="muted">No cars match your filter. <a href="cars.php">Show all cars</a>.</p></div>
<?php else: ?>
    <div class="grid-4">
        <?php foreach ($cars as $car):
            $st = car_display_status($pdo, $car, $settings);
            $badge = badge_class($st);
            $link = 'car_details.php?id=' . (int)$car['id'];
            if ($useDates) {
                $link .= '&start_date=' . urlencode($start) . '&end_date=' . urlencode($end);
            }
        ?>
            <div class="card car-card">
                <img src="<?php echo e(img_url($car['image_url'])); ?>" alt="<?php echo e($car['make'] . ' ' . $car['model']); ?>" class="car-img">
                <h3><?php echo e($car['year'] . ' ' . $car['make'] . ' ' . $car['model']); ?></h3>
                <p class="muted small"><?php echo e($car['category_name']); ?> &middot; <?php echo e($car['transmission']); ?> &middot; <?php echo e($car['fuel_type']); ?></p>
                <p class="muted small">Plate: <?php echo e($car['plate_number']); ?> &middot; <?php echo number_format((int)$car['mileage']); ?> km</p>
                <div><span class="badge <?php echo $badge; ?>"><?php echo e(status_text($st)); ?></span></div>
                <p class="price">ETB <?php echo number_format((float)$car['daily_rate'], 2); ?> <span class="muted small">/ day</span></p>
                <div class="card-actions">
                    <a href="<?php echo e($link); ?>" class="btn btn-sm btn-block">View &amp; Reserve</a>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<?php page_end(); ?>
