<?php
require_once __DIR__ . '/../../../backend/db.php';
require_once __DIR__ . '/../../../backend/auth.php';
require_once __DIR__ . '/../../layout/layout.php';

require_role('admin', $pdo);
$msgs = $pdo->query("SELECT * FROM contact_messages ORDER BY created_at DESC LIMIT 100")->fetchAll();

page_start('Messages');
?>
<div class="layout-sidebar">
    <?php admin_sidebar('messages'); ?>
    <div>
        <div class="page-head"><div><span class="eyebrow">Admin</span><h1>Contact Messages</h1></div></div>
        <?php if (empty($msgs)): ?>
            <div class="card"><p class="muted">No messages yet.</p></div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Date</th><th>From</th><th>Message</th></tr></thead>
                    <tbody>
                        <?php foreach ($msgs as $m): ?>
                            <tr>
                                <td><?php echo e($m['created_at']); ?></td>
                                <td><strong><?php echo e($m['full_name']); ?></strong><br><span class="muted small"><?php echo e($m['email']); ?><?php if ($m['phone']) echo ' &middot; ' . e($m['phone']); ?></span></td>
                                <td><?php echo e($m['message']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php page_end(); ?>
