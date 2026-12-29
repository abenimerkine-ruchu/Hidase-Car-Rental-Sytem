<?php
require_once __DIR__ . '/../../../backend/db.php';
require_once __DIR__ . '/../../../backend/auth.php';
require_once __DIR__ . '/../../../backend/helpers.php';
require_once __DIR__ . '/../../layout/layout.php';

$settings = get_settings($pdo);
expire_holds($pdo);

$cars = $pdo->query("
    SELECT c.*, cat.name AS category_name
    FROM cars c
    JOIN categories cat ON cat.id = c.category_id
    WHERE c.status != 'inactive'
    ORDER BY (c.status = 'available') DESC, c.daily_rate ASC
    LIMIT 4
")->fetchAll();

$categories = $pdo->query("SELECT * FROM categories ORDER BY name ASC")->fetchAll();
$heroImg = '';
if (!empty($cars[0]['image_url'])) {
    $heroImg = $cars[0]['image_url'];
}

page_start('Home');
?>
<section class="hero">
    <div>
        <span class="eyebrow">Hidase Car Rental</span>
        <h1>Reliable Cars for Every <span class="accent">Journey</span></h1>
        <p class="muted">
            Reserve online in minutes with a <?php echo (int)$settings['pending_hold_minutes']; ?>-minute hold,
            free cancellation <?php echo (int)$settings['free_cancel_hours']; ?>+ hours before pickup,
            and verified pickup/return inspections.
        </p>
        <form action="cars.php" method="GET" class="search-row">
            <input type="text" name="q" placeholder="Search by make, model, or plate...">
            <button type="submit" class="btn">Find a Car</button>
        </form>
    </div>
    <div>
        <img src="<?php echo e(img_url($heroImg)); ?>" alt="Featured car" class="hero-img">
    </div>
</section>

<div class="page-head">
    <div>
        <span class="eyebrow">Fleet</span>
        <h2>Popular Vehicles</h2>
    </div>
    <a href="cars.php" class="btn btn-sm btn-light">View All Cars</a>
</div>

<div class="grid-4">
    <?php foreach ($cars as $car):
        $st = car_display_status($pdo, $car, $settings);
        $badge = badge_class($st);
    ?>
        <div class="card car-card">
            <img src="<?php echo e(img_url($car['image_url'])); ?>" alt="<?php echo e($car['make'] . ' ' . $car['model']); ?>" class="car-img">
            <h3><?php echo e($car['year'] . ' ' . $car['make'] . ' ' . $car['model']); ?></h3>
            <p class="muted small"><?php echo e($car['category_name']); ?> &middot; <?php echo (int)$car['seats']; ?> seats &middot; <?php echo e($car['transmission']); ?></p>
            <div><span class="badge <?php echo $badge; ?>"><?php echo e(status_text($st)); ?></span></div>
            <p class="price">ETB <?php echo number_format((float)$car['daily_rate'], 2); ?> <span class="muted small">/ day</span></p>
            <div class="card-actions">
                <a href="car_details.php?id=<?php echo (int)$car['id']; ?>" class="btn btn-sm btn-block">Check Dates</a>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<div class="page-head">
    <div>
        <span class="eyebrow">Categories</span>
        <h2>Browse by Class</h2>
    </div>
</div>
<div class="grid-4">
    <?php foreach ($categories as $cat): ?>
        <div class="card">
            <h3 class="mb-1"><?php echo e($cat['name']); ?></h3>
            <p class="muted mb-2"><?php echo e($cat['description']); ?></p>
            <a href="cars.php?category_id=<?php echo (int)$cat['id']; ?>" class="btn btn-sm btn-light">Browse</a>
        </div>
    <?php endforeach; ?>
</div>

<div class="page-head">
    <div>
        <span class="eyebrow">Process</span>
        <h2>How It Works</h2>
    </div>
</div>
<div class="grid-4">
    <div class="card"><h3 class="mb-1">1. Reserve</h3><p class="muted">Pick your open dates and hold the car for <?php echo (int)$settings['pending_hold_minutes']; ?> minutes.</p></div>
    <div class="card"><h3 class="mb-1">2. Pay &amp; Upload</h3><p class="muted">Pay via CBE, Telebirr, or Awash Bank and upload your receipt.</p></div>
    <div class="card"><h3 class="mb-1">3. Pickup Check</h3><p class="muted">Show your valid driver's license and sign the pickup inspection.</p></div>
    <div class="card"><h3 class="mb-1">4. Return</h3><p class="muted">Bring the car back on time to avoid the daily late-return fee.</p></div>
</div>

<div class="page-head">
    <div>
        <span class="eyebrow">FAQ</span>
        <h2>Common Questions</h2>
    </div>
</div>
<div class="mb-2">
    <details class="faq-item">
        <summary>What do I need to rent a car?</summary>
        <p>A customer account with your 14-digit FIN and a valid, non-expired driver's license at pickup.</p>
    </details>
    <details class="faq-item">
        <summary>What is the cancellation policy?</summary>
        <p>Free for unpaid bookings or paid bookings cancelled <?php echo (int)$settings['free_cancel_hours']; ?>+ hours before pickup. Late paid cancellations carry a <?php echo e($settings['cancel_fee_percent']); ?>% fee.</p>
    </details>
    <details class="faq-item">
        <summary>How do I pay?</summary>
        <p>We accept CBE Bank Transfer, Telebirr, and Awash Bank Deposit. Upload your FT/reference and receipt screenshot.</p>
    </details>
</div>
<?php page_end(); ?>
