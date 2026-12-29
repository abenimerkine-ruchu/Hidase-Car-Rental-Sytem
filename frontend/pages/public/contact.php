<?php
require_once __DIR__ . '/../../../backend/db.php';
require_once __DIR__ . '/../../../backend/auth.php';
require_once __DIR__ . '/../../layout/layout.php';

$sent = false;
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $name = isset($_POST['name']) ? trim($_POST['name']) : '';
    $email = isset($_POST['email']) ? trim($_POST['email']) : '';
    $phone = isset($_POST['phone']) ? trim($_POST['phone']) : '';
    $msg = isset($_POST['message']) ? trim($_POST['message']) : '';

    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $msg === '') {
        $error = 'Please fill in your name, a valid email, and your message.';
    } else {
        $s = $pdo->prepare("INSERT INTO contact_messages (full_name, email, phone, message) VALUES (?, ?, ?, ?)");
        $s->execute([$name, $email, $phone ?: null, $msg]);
        $sent = true;
    }
}

page_start('Contact');
?>
<div class="card card-narrow">
    <span class="eyebrow">Contact</span>
    <h1 class="mb-1">Get in Touch</h1>
    <p class="muted mb-2">Bole Road, Addis Ababa &middot; +251 911 000 001 &middot; info@hidasecarrental.com</p>
    <hr class="divider">

    <?php if ($sent): ?><div class="alert alert-ok">Thanks! Your message was sent. Our team will reply soon.</div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-err"><?php echo e($error); ?></div><?php endif; ?>

    <form method="POST">
        <?php echo csrf_field(); ?>
        <div class="form-grid">
            <div class="field">
                <label>Name</label>
                <input type="text" name="name" required>
            </div>
            <div class="field">
                <label>Email</label>
                <input type="email" name="email" required>
            </div>
        </div>
        <div class="field">
            <label>Phone (optional)</label>
            <input type="text" name="phone" placeholder="+2519...">
        </div>
        <div class="field">
            <label>Message</label>
            <textarea name="message" rows="4" required></textarea>
        </div>
        <button type="submit" class="btn">Send Message</button>
    </form>
</div>
<?php page_end(); ?>
