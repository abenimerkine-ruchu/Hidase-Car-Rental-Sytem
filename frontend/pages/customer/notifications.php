<?php
require_once __DIR__ . '/../../../backend/db.php';
require_once __DIR__ . '/../../../backend/auth.php';
require_once __DIR__ . '/../../layout/layout.php';

require_login($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    if (isset($_POST['read_all'])) {
        $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ?")->execute([user_id()]);
    } elseif (isset($_POST['read_id'])) {
        $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?")->execute([(int)$_POST['read_id'], user_id()]);
    }
    redirect('frontend/pages/customer/notifications.php');
}

$s = $pdo->prepare("SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 50");
$s->execute([user_id()]);
$items = $s->fetchAll();

page_start('Alerts');
?>
<div class="page-head">
    <div>
        <span class="eyebrow">Inbox</span>
        <h1>Notifications</h1>
    </div>
    <?php if ($items): ?>
        <form method="POST">
            <?php echo csrf_field(); ?>
            <button type="submit" name="read_all" value="1" class="btn btn-sm btn-light">Mark All Read</button>
        </form>
    <?php endif; ?>
</div>

<?php if (empty($items)): ?>
    <div class="card"><p class="muted">No notifications yet.</p></div>
<?php else: ?>
    <?php foreach ($items as $n): ?>
        <div class="card mb-2">
            <div class="flex-row space-between">
                <div>
                    <span class="badge <?php echo $n['is_read'] ? 'badge-ok' : 'badge-warn'; ?>"><?php echo $n['is_read'] ? 'Read' : 'New'; ?></span>
                    <strong><?php echo e($n['title']); ?></strong>
                    <p class="muted mt-1"><?php echo e($n['message']); ?></p>
                    <span class="muted small"><?php echo e($n['created_at']); ?></span>
                </div>
                <?php if (!$n['is_read']): ?>
                    <form method="POST">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="read_id" value="<?php echo (int)$n['id']; ?>">
                        <button type="submit" class="btn btn-sm btn-light">Mark Read</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
<?php endif; ?>
<?php page_end(); ?>
