<?php
// Serve private receipts and damage evidence only to authorized users
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_login($pdo);

$type = '';
if (isset($_GET['type'])) {
    $type = $_GET['type'];
}
$id = 0;
if (isset($_GET['id'])) {
    $id = (int)$_GET['id'];
}
$path = null;

if ($type === 'receipt') {
    $s = $pdo->prepare("SELECT receipt_path, user_id FROM payments WHERE id = ?");
    $s->execute([$id]);
    $row = $s->fetch();
    if (!$row || (!is_admin() && (int)$row['user_id'] !== user_id())) {
        http_response_code(403);
        exit('Access denied.');
    }
    $path = $row['receipt_path'];
} elseif ($type === 'damage') {
    $s = $pdo->prepare("
        SELECT d.evidence_path, b.user_id, a.agent_id
        FROM damage_reports d
        JOIN bookings b ON d.booking_id = b.id
        LEFT JOIN booking_assignments a ON a.booking_id = b.id
        WHERE d.id = ?
    ");
    $s->execute([$id]);
    $row = $s->fetch();
    $allowed = false;
    if ($row) {
        if (is_admin() || (int)$row['user_id'] === user_id()) {
            $allowed = true;
        }
        if (is_agent() && (int)$row['agent_id'] === user_id()) {
            $allowed = true;
        }
    }
    if (!$allowed) {
        http_response_code(403);
        exit('Access denied.');
    }
    $path = $row['evidence_path'];
}

if (!$path || strpos($path, '..') !== false || strpos($path, 'uploads/private/') !== 0) {
    http_response_code(404);
    exit('File not found.');
}

$full = __DIR__ . '/../' . $path;
if (!file_exists($full)) {
    http_response_code(404);
    exit('File missing.');
}

$mime = mime_content_type($full);
if (!$mime) {
    $mime = 'application/octet-stream';
}
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($full));
header('Content-Disposition: inline; filename="' . basename($full) . '"');
readfile($full);
