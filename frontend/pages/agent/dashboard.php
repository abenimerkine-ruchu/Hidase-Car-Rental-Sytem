<?php
require_once __DIR__ . '/../../../backend/db.php';
require_once __DIR__ . '/../../../backend/auth.php';
require_once __DIR__ . '/../../../backend/helpers.php';
require_once __DIR__ . '/../../layout/layout.php';

require_role('agent', $pdo);
$settings = get_settings($pdo);
expire_holds($pdo);
$today = today_date($settings);

$s = $pdo->prepare("
    SELECT b.*, u.name AS customer_name, u.phone AS customer_phone,
           c.year, c.make, c.model, c.plate_number,
           (SELECT id FROM vehicle_inspections vi WHERE vi.booking_id = b.id AND vi.inspection_type = 'pickup') AS pickup_id,
           (SELECT customer_acknowledged FROM vehicle_inspections vi WHERE vi.booking_id = b.id AND vi.inspection_type = 'pickup') AS ack
    FROM booking_assignments ba
    JOIN bookings b ON b.id = ba.booking_id
    JOIN users u ON u.id = b.user_id
    JOIN cars c ON c.id = b.car_id
    WHERE ba.agent_id = ?
    ORDER BY FIELD(b.status, 'assigned', 'active', 'returned', 'completed', 'cancelled'), b.start_date ASC
");
$s->execute([user_id()]);
$rows = $s->fetchAll();

$assigned = 0;
$active = 0;
$done = 0;
foreach ($rows as $r) {
    if ($r['status'] === 'assigned') {
        $assigned++;
    } elseif ($r['status'] === 'active') {
        $active++;
    } elseif ($r['status'] === 'returned' || $r['status'] === 'completed') {
        $done++;
    }
}

page_start('Agent Dashboard');
?>
<div class="page-head">
    <div>
        <span class="eyebrow">Booking Agent</span>
        <h1>Assigned Bookings</h1>
    </div>
    <span class="muted">Today: <?php echo e($today); ?></span>
</div>

<div class="kpi-grid">
    <div class="kpi"><span class="muted small">Total Assigned</span><strong><?php echo count($rows); ?></strong></div>
    <div class="kpi"><span class="muted small">Pending Pickup</span><strong><?php echo $assigned; ?></strong></div>
    <div class="kpi"><span class="muted small">Active Trips</span><strong><?php echo $active; ?></strong></div>
    <div class="kpi"><span class="muted small">Returned / Done</span><strong><?php echo $done; ?></strong></div>
</div>

<?php if (empty($rows)): ?>
    <div class="card"><p class="muted">No bookings assigned to you yet.</p></div>
<?php else: ?>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Code</th><th>Customer</th><th>Vehicle</th><th>Dates</th><th>Status</th><th>Action</th></tr></thead>
            <tbody>
                <?php foreach ($rows as $r):
                    $overdue = ($r['status'] === 'active' && $today > $r['end_date']);
                ?>
                    <tr>
                        <td>
                            <strong><?php echo e($r['booking_code']); ?></strong>
                            <?php if ($overdue): ?><br><span class="badge badge-err">Overdue</span><?php endif; ?>
                        </td>
                        <td><?php echo e($r['customer_name']); ?><br><span class="muted small"><?php echo e($r['customer_phone']); ?></span></td>
                        <td><?php echo e($r['year'] . ' ' . $r['make'] . ' ' . $r['model']); ?><br><span class="muted small"><?php echo e($r['plate_number']); ?></span></td>
                        <td><?php echo e($r['start_date'] . ' to ' . $r['end_date']); ?></td>
                        <td><span class="badge <?php echo $r['status'] === 'active' ? 'badge-ok' : 'badge-warn'; ?>"><?php echo e(status_text($r['status'])); ?></span></td>
                        <td>
                            <a href="inspection.php?booking_id=<?php echo (int)$r['id']; ?>" class="btn btn-sm">
                                <?php
                                if ($r['status'] === 'assigned' && !$r['pickup_id']) echo 'Pickup Check';
                                elseif ($r['status'] === 'assigned') echo $r['ack'] ? 'Confirm Handover' : 'Waiting Sign';
                                elseif ($r['status'] === 'active') echo 'Return Check';
                                else echo 'View';
                                ?>
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
<?php page_end(); ?>
