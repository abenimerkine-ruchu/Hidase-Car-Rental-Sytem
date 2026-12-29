<?php
require_once __DIR__ . '/../../../backend/db.php';
require_once __DIR__ . '/../../../backend/auth.php';
require_once __DIR__ . '/../../../backend/helpers.php';
require_once __DIR__ . '/../../layout/layout.php';

require_role('admin', $pdo);
$settings = get_settings($pdo);
$today = today_date($settings);
$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = isset($_POST['action']) ? $_POST['action'] : '';

    if ($action === 'review_damage') {
        $id = (int)$_POST['damage_id'];
        $st = isset($_POST['status']) ? $_POST['status'] : 'reviewed';
        $notes = isset($_POST['notes']) ? trim($_POST['notes']) : '';
        $s = $pdo->prepare("SELECT * FROM damage_reports WHERE id = ?");
        $s->execute([$id]);
        $d = $s->fetch();
        if (!$d || $d['status'] === 'resolved') {
            $err = 'Already resolved or missing.';
        } else {
            if ($st === 'maintenance_scheduled') {
                $pdo->prepare("INSERT INTO maintenance_records (car_id, damage_report_id, title, description, cost, status, start_date, created_by) VALUES (?, ?, ?, ?, ?, 'in_progress', ?, ?)")
                    ->execute([$d['car_id'], $id, 'Damage #' . $id, $d['description'], $d['estimated_cost'], $today, user_id()]);
                $pdo->prepare("UPDATE cars SET status = 'maintenance' WHERE id = ?")->execute([$d['car_id']]);
            }
            $pdo->prepare("UPDATE damage_reports SET status = ?, review_notes = ? WHERE id = ?")->execute([$st, $notes, $id]);
            $msg = 'Damage report updated.';
        }
    }

    if ($action === 'add_maint') {
        $cid = (int)$_POST['car_id'];
        $sDate = !empty($_POST['start_date']) ? trim($_POST['start_date']) : $today;
        $eDate = !empty($_POST['end_date']) ? trim($_POST['end_date']) : null;
        $desc = isset($_POST['description']) ? trim($_POST['description']) : '';
        $st = $sDate <= $today ? 'in_progress' : 'scheduled';
        $pdo->prepare("INSERT INTO maintenance_records (car_id, title, description, cost, status, start_date, end_date, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)")
            ->execute([$cid, trim($_POST['title']), $desc, max(0, (float)$_POST['cost']), $st, $sDate, $eDate, user_id()]);
        if ($st === 'in_progress' && !$eDate) {
            $pdo->prepare("UPDATE cars SET status = 'maintenance' WHERE id = ?")->execute([$cid]);
        }
        $msg = 'Maintenance saved.';
    }

    if ($action === 'complete_maint') {
        $mid = (int)$_POST['maint_id'];
        $s = $pdo->prepare("SELECT * FROM maintenance_records WHERE id = ?");
        $s->execute([$mid]);
        $m = $s->fetch();
        if ($m && $m['status'] !== 'completed' && $m['status'] !== 'cancelled') {
            $pdo->prepare("UPDATE maintenance_records SET status = 'completed', completed_at = ? WHERE id = ?")->execute([$today, $mid]);
            if ($m['damage_report_id']) {
                $pdo->prepare("UPDATE damage_reports SET status = 'resolved' WHERE id = ?")->execute([$m['damage_report_id']]);
            }
            $carId = (int)$m['car_id'];
            $openMaint = (int)$pdo->query("SELECT COUNT(*) FROM maintenance_records WHERE car_id = $carId AND id != $mid AND status = 'in_progress'")->fetchColumn();
            $openDmg = (int)$pdo->query("SELECT COUNT(*) FROM damage_reports WHERE car_id = $carId AND status IN ('open','maintenance_scheduled')")->fetchColumn();
            if ($openMaint + $openDmg === 0) {
                $pdo->prepare("UPDATE cars SET status = 'available' WHERE id = ? AND status = 'maintenance'")->execute([$carId]);
            }
            $msg = 'Maintenance completed.';
        }
    }
}

$damages = $pdo->query("SELECT d.*, b.booking_code, c.make, c.model, c.plate_number FROM damage_reports d JOIN bookings b ON b.id = d.booking_id JOIN cars c ON c.id = d.car_id ORDER BY d.created_at DESC")->fetchAll();
$maints = $pdo->query("SELECT m.*, c.make, c.model, c.plate_number FROM maintenance_records m JOIN cars c ON c.id = m.car_id ORDER BY m.created_at DESC")->fetchAll();
$cars = $pdo->query("SELECT id, make, model, plate_number FROM cars WHERE status != 'inactive' ORDER BY make")->fetchAll();

page_start('Maintenance');
?>
<div class="layout-sidebar">
    <?php admin_sidebar('maintenance'); ?>
    <div>
        <div class="page-head"><div><span class="eyebrow">Admin</span><h1>Damage &amp; Maintenance</h1></div></div>
        <?php if ($msg): ?><div class="alert alert-ok"><?php echo e($msg); ?></div><?php endif; ?>
        <?php if ($err): ?><div class="alert alert-err"><?php echo e($err); ?></div><?php endif; ?>

        <h2 class="mb-2">Damage Reports</h2>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Booking</th><th>Car</th><th>Severity</th><th>Description</th><th>Cost</th><th>Evidence</th><th>Status</th><th>Action</th></tr></thead>
                <tbody>
                    <?php foreach ($damages as $d): ?>
                        <tr>
                            <td><?php echo e($d['booking_code']); ?></td>
                            <td><?php echo e($d['make'] . ' ' . $d['model']); ?></td>
                            <td><?php echo e(ucfirst($d['severity'])); ?></td>
                            <td><?php echo e($d['description']); ?></td>
                            <td>ETB <?php echo number_format((float)$d['estimated_cost'], 2); ?></td>
                            <td><?php echo $d['evidence_path'] ? '<a href="' . e(url('backend/file.php?type=damage&id=' . (int)$d['id'])) . '" target="_blank" class="btn btn-sm btn-light">View</a>' : '-'; ?></td>
                            <td><span class="badge <?php echo $d['status'] === 'resolved' ? 'badge-ok' : 'badge-warn'; ?>"><?php echo e(status_text($d['status'])); ?></span></td>
                            <td>
                                <?php if ($d['status'] !== 'resolved'): ?>
                                    <form method="POST" class="inline-form">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="action" value="review_damage">
                                        <input type="hidden" name="damage_id" value="<?php echo (int)$d['id']; ?>">
                                        <select name="status">
                                            <option value="reviewed">Reviewed</option>
                                            <option value="maintenance_scheduled">Schedule Repair</option>
                                            <option value="resolved">Resolved</option>
                                        </select>
                                        <button type="submit" class="btn btn-sm">Update</button>
                                    </form>
                                <?php else: ?>
                                    <span class="muted small">Closed</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="card mb-3">
            <h3 class="mb-2">Add Maintenance</h3>
            <form method="POST">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="add_maint">
                <div class="form-grid">
                    <div class="field"><label>Car</label>
                        <select name="car_id"><?php foreach ($cars as $c): ?><option value="<?php echo (int)$c['id']; ?>"><?php echo e($c['make'] . ' ' . $c['model'] . ' (' . $c['plate_number'] . ')'); ?></option><?php endforeach; ?></select>
                    </div>
                    <div class="field"><label>Title</label><input type="text" name="title" required></div>
                    <div class="field"><label>Start Date</label><input type="date" name="start_date" value="<?php echo e($today); ?>"></div>
                    <div class="field"><label>End Date (optional)</label><input type="date" name="end_date"></div>
                    <div class="field"><label>Cost (ETB)</label><input type="number" name="cost" step="0.01" min="0" value="0"></div>
                </div>
                <div class="field"><label>Description</label><textarea name="description" rows="2"></textarea></div>
                <button type="submit" class="btn">Save</button>
            </form>
        </div>

        <div class="table-wrap">
            <table>
                <thead><tr><th>Car</th><th>Title</th><th>Dates</th><th>Cost</th><th>Status</th><th>Action</th></tr></thead>
                <tbody>
                    <?php foreach ($maints as $m): ?>
                        <tr>
                            <td><?php echo e($m['make'] . ' ' . $m['model'] . ' (' . $m['plate_number'] . ')'); ?></td>
                            <td><?php echo e($m['title']); ?></td>
                            <td><?php echo e($m['start_date'] . ' to ' . ($m['end_date'] ?: 'Open')); ?></td>
                            <td>ETB <?php echo number_format((float)$m['cost'], 2); ?></td>
                            <td><span class="badge <?php echo $m['status'] === 'completed' ? 'badge-ok' : 'badge-warn'; ?>"><?php echo e(status_text($m['status'])); ?></span></td>
                            <td>
                                <?php if (!in_array($m['status'], ['completed', 'cancelled'], true)): ?>
                                    <form method="POST">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="action" value="complete_maint">
                                        <input type="hidden" name="maint_id" value="<?php echo (int)$m['id']; ?>">
                                        <button type="submit" class="btn btn-sm">Complete</button>
                                    </form>
                                <?php else: ?>
                                    <span class="muted small">Closed</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php page_end(); ?>
