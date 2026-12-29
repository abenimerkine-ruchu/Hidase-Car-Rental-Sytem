<?php
require_once __DIR__ . '/../../../backend/db.php';
require_once __DIR__ . '/../../../backend/auth.php';
require_once __DIR__ . '/../../../backend/helpers.php';
require_once __DIR__ . '/../../layout/layout.php';

require_role('admin', $pdo);
$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = isset($_POST['action']) ? $_POST['action'] : '';

    if ($action === 'create') {
        $role = isset($_POST['role']) ? $_POST['role'] : 'customer';
        $email = isset($_POST['email']) ? strtolower(trim($_POST['email'])) : '';
        $pw = isset($_POST['password']) ? $_POST['password'] : '';
        $fin = isset($_POST['fin']) ? trim($_POST['fin']) : '';
        $phone = isset($_POST['phone']) ? trim($_POST['phone']) : '';
        $address = isset($_POST['address']) ? trim($_POST['address']) : '';

        if (($role !== 'customer' && $role !== 'agent' && $role !== 'admin') || strlen($pw) < 8) {
            $err = 'Choose a valid role and password (min 8 chars).';
        } elseif ($role === 'customer' && !valid_fin($fin)) {
            $err = 'Customers need a 14-digit FIN.';
        } else {
            try {
                $pdo->prepare("
                    INSERT INTO users (name, email, phone, fin_hash, fin_masked, address, password_hash, role)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ")->execute([
                    trim($_POST['name']), $email, $phone,
                    $fin !== '' ? hash_fin($fin) : null,
                    $fin !== '' ? mask_fin($fin) : null,
                    $address, password_hash($pw, PASSWORD_DEFAULT), $role
                ]);
                $msg = ucfirst($role) . ' created.';
            } catch (PDOException $ex) {
                if ($ex->getCode() == 23000) {
                    $err = 'Email or FIN already exists.';
                } else {
                    $err = 'Database error.';
                }
            }
        }
    }

    if ($action === 'toggle') {
        $uid = (int)$_POST['user_id'];
        if ($uid === user_id()) {
            $err = 'Cannot deactivate yourself.';
        } else {
            $s = $pdo->prepare("SELECT role, is_super_admin FROM users WHERE id = ?");
            $s->execute([$uid]);
            $t = $s->fetch();
            if (!$t || (int)$t['is_super_admin'] === 1) {
                $err = 'Cannot modify Super Admin.';
            } elseif ($t['role'] === 'admin' && !is_super_admin()) {
                $err = 'Only Super Admin can change other Admins.';
            } else {
                $pdo->prepare("UPDATE users SET is_active = 1 - is_active WHERE id = ?")->execute([$uid]);
                $msg = 'Account status updated.';
            }
        }
    }

    if ($action === 'reset_pw') {
        $uid = (int)$_POST['user_id'];
        $pw = isset($_POST['new_password']) ? $_POST['new_password'] : '';
        if (strlen($pw) < 8) {
            $err = 'New password must be at least 8 characters.';
        } else {
            $s = $pdo->prepare("SELECT role, is_super_admin FROM users WHERE id = ?");
            $s->execute([$uid]);
            $t = $s->fetch();
            if (!$t || ((int)$t['is_super_admin'] === 1 && !is_super_admin())) {
                $err = 'Not allowed.';
            } else {
                $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?")->execute([password_hash($pw, PASSWORD_DEFAULT), $uid]);
                $msg = 'Password reset.';
            }
        }
    }
}

$users = $pdo->query("SELECT id, name, email, phone, fin_masked, role, is_super_admin, is_active FROM users ORDER BY is_super_admin DESC, role, name")->fetchAll();

page_start('Users');
?>
<div class="layout-sidebar">
    <?php admin_sidebar('users'); ?>
    <div>
        <div class="page-head"><div><span class="eyebrow">Admin</span><h1>Users</h1></div></div>
        <?php if ($msg): ?><div class="alert alert-ok"><?php echo e($msg); ?></div><?php endif; ?>
        <?php if ($err): ?><div class="alert alert-err"><?php echo e($err); ?></div><?php endif; ?>

        <div class="card mb-3">
            <h3 class="mb-2">Create User</h3>
            <form method="POST">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="create">
                <div class="form-grid">
                    <div class="field"><label>Role</label><select name="role"><option value="customer">Customer</option><option value="agent">Booking Agent</option><option value="admin">Admin</option></select></div>
                    <div class="field"><label>Name</label><input type="text" name="name" required></div>
                    <div class="field"><label>Email</label><input type="email" name="email" required></div>
                    <div class="field"><label>Phone</label><input type="text" name="phone"></div>
                    <div class="field"><label>14-Digit FIN (customers)</label><input type="text" name="fin" maxlength="14"></div>
                    <div class="field"><label>Password (min 8 chars)</label><input type="password" name="password" minlength="8" required></div>
                </div>
                <button type="submit" class="btn">Create Account</button>
            </form>
        </div>

        <div class="table-wrap">
            <table>
                <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Status</th><th>Reset Password</th><th>Toggle</th></tr></thead>
                <tbody>
                    <?php foreach ($users as $u): ?>
                        <tr>
                            <td><?php echo e($u['name']); ?></td>
                            <td><?php echo e($u['email']); ?></td>
                            <td><span class="badge badge-warn"><?php echo e(ucfirst($u['role'])); ?></span></td>
                            <td><span class="badge <?php echo $u['is_active'] ? 'badge-ok' : 'badge-err'; ?>"><?php echo $u['is_active'] ? 'Active' : 'Off'; ?></span></td>
                            <td>
                                <form method="POST" class="inline-form">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="action" value="reset_pw">
                                    <input type="hidden" name="user_id" value="<?php echo (int)$u['id']; ?>">
                                    <input type="password" name="new_password" placeholder="New pw" minlength="8" required>
                                    <button type="submit" class="btn btn-sm btn-light">Set</button>
                                </form>
                            </td>
                            <td>
                                <?php if ((int)$u['is_super_admin'] !== 1 && (int)$u['id'] !== user_id()): ?>
                                    <form method="POST">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="action" value="toggle">
                                        <input type="hidden" name="user_id" value="<?php echo (int)$u['id']; ?>">
                                        <button type="submit" class="btn btn-sm btn-light"><?php echo $u['is_active'] ? 'Deactivate' : 'Activate'; ?></button>
                                    </form>
                                <?php else: ?>
                                    <span class="muted small">Protected</span>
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
