<?php
require_once __DIR__ . '/../../../backend/db.php';
require_once __DIR__ . '/../../../backend/auth.php';
require_once __DIR__ . '/../../../backend/helpers.php';
require_once __DIR__ . '/../../layout/layout.php';

require_role('admin', $pdo);
$msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = isset($_POST['action']) ? $_POST['action'] : '';
    if ($action === 'add') {
        $type = 'bank_transfer';
        if (isset($_POST['method_type']) && ($_POST['method_type'] === 'telebirr' || $_POST['method_type'] === 'bank_deposit')) {
            $type = $_POST['method_type'];
        }
        $instructions = isset($_POST['instructions']) ? trim($_POST['instructions']) : '';
        $pdo->prepare("INSERT INTO payment_methods (method_type, account_name, account_number, bank_or_provider, instructions) VALUES (?, ?, ?, ?, ?)")
            ->execute([$type, trim($_POST['account_name']), trim($_POST['account_number']), trim($_POST['bank_or_provider']), $instructions]);
        $msg = 'Payment account added.';
    }
    if ($action === 'toggle') {
        $pdo->prepare("UPDATE payment_methods SET is_active = 1 - is_active WHERE id = ?")->execute([(int)$_POST['id']]);
        $msg = 'Status updated.';
    }
}

$methods = $pdo->query("SELECT * FROM payment_methods ORDER BY id")->fetchAll();
page_start('Payment Accounts');
?>
<div class="layout-sidebar">
    <?php admin_sidebar('payments'); ?>
    <div>
        <div class="page-head"><div><span class="eyebrow">Admin</span><h1>Payment Accounts</h1></div></div>
        <?php if ($msg): ?><div class="alert alert-ok"><?php echo e($msg); ?></div><?php endif; ?>

        <div class="card mb-3">
            <h3 class="mb-2">Add Account</h3>
            <form method="POST">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="add">
                <div class="form-grid">
                    <div class="field"><label>Type</label>
                        <select name="method_type"><option value="bank_transfer">Bank Transfer</option><option value="telebirr">Telebirr</option><option value="bank_deposit">Bank Deposit</option></select>
                    </div>
                    <div class="field"><label>Bank / Provider</label><input type="text" name="bank_or_provider" required></div>
                    <div class="field"><label>Account Name</label><input type="text" name="account_name" required></div>
                    <div class="field"><label>Account / Phone</label><input type="text" name="account_number" required></div>
                </div>
                <div class="field"><label>Instructions</label><textarea name="instructions" rows="2"></textarea></div>
                <button type="submit" class="btn">Add</button>
            </form>
        </div>

        <div class="table-wrap">
            <table>
                <thead><tr><th>Type</th><th>Provider</th><th>Name</th><th>Number</th><th>Status</th><th>Action</th></tr></thead>
                <tbody>
                    <?php foreach ($methods as $m): ?>
                        <tr>
                            <td><?php echo e(status_text($m['method_type'])); ?></td>
                            <td><?php echo e($m['bank_or_provider']); ?></td>
                            <td><?php echo e($m['account_name']); ?></td>
                            <td><code><?php echo e($m['account_number']); ?></code></td>
                            <td><span class="badge <?php echo $m['is_active'] ? 'badge-ok' : 'badge-err'; ?>"><?php echo $m['is_active'] ? 'Active' : 'Off'; ?></span></td>
                            <td>
                                <form method="POST">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="action" value="toggle">
                                    <input type="hidden" name="id" value="<?php echo (int)$m['id']; ?>">
                                    <button type="submit" class="btn btn-sm btn-light">Toggle</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php page_end(); ?>
