<?php
require_once __DIR__ . '/../../../backend/db.php';
require_once __DIR__ . '/../../../backend/auth.php';
require_once __DIR__ . '/../../layout/layout.php';

page_start('About');
?>
<div class="card card-narrow">
    <span class="eyebrow">About Us</span>
    <h1 class="mb-2">Hidase <span class="accent">Car Rental</span></h1>
    <p class="mb-2">We provide well-maintained vehicles in Addis Ababa with simple online booking, fair cancellation rules, and documented pickup and return inspections.</p>
    <h3 class="mb-1">Why Rent With Us</h3>
    <ul class="list-clean muted">
        <li>Clear daily rates with no hidden charges.</li>
        <li>Date-based availability so cars are never falsely locked.</li>
        <li>Verified inspections with mileage and condition records.</li>
        <li>Simple payments via CBE, Telebirr, and Awash Bank.</li>
    </ul>
    <a href="cars.php" class="btn">Browse Cars</a>
</div>
<?php page_end(); ?>
