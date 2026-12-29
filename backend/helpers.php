<?php

// Read settings from the system_settings table (with simple defaults)
function get_settings($pdo) {
    $defaults = [
        'business_timezone' => 'Africa/Addis_Ababa',
        'booking_prefix' => 'HD',
        'pending_hold_minutes' => '30',
        'payment_review_hours' => '24',
        'free_cancel_hours' => '48',
        'cancel_fee_percent' => '30',
        'late_fee_multiplier' => '1',
        'buffer_days' => '0',
        'max_rental_days' => '60',
    ];

    $rows = $pdo->query("SELECT setting_key, setting_value FROM system_settings")->fetchAll();
    foreach ($rows as $r) {
        $k = $r['setting_key'];
        if (isset($defaults[$k])) {
            $defaults[$k] = $r['setting_value'];
        }
    }
    return $defaults;
}

function today_date($settings = null) {
    if ($settings && isset($settings['business_timezone'])) {
        date_default_timezone_set($settings['business_timezone']);
    }
    return date('Y-m-d');
}

// Check if a date string is a real YYYY-MM-DD calendar date
function valid_date($str) {
    if (!is_string($str) || strlen($str) !== 10) {
        return false;
    }
    $parts = explode('-', $str);
    if (count($parts) !== 3) {
        return false;
    }
    if (!ctype_digit($parts[0]) || !ctype_digit($parts[1]) || !ctype_digit($parts[2])) {
        return false;
    }
    return checkdate((int)$parts[1], (int)$parts[2], (int)$parts[0]);
}

// Ethiopian Fayda FIN must be 14 digits
function valid_fin($fin) {
    $clean = str_replace(' ', '', (string)$fin);
    return strlen($clean) === 14 && ctype_digit($clean);
}

function hash_fin($fin) {
    $clean = str_replace(' ', '', (string)$fin);
    return hash('sha256', $clean);
}

function mask_fin($fin) {
    $clean = str_replace(' ', '', (string)$fin);
    if (strlen($clean) >= 4) {
        return str_repeat('*', strlen($clean) - 4) . substr($clean, -4);
    }
    return '**************';
}

// Turn status codes into friendly text
function status_text($status) {
    if ($status === 'pending_payment') return 'Awaiting Payment';
    if ($status === 'payment_submitted') return 'Under Review';
    if ($status === 'refund_review') return 'Refund Review';
    if ($status === 'refunded') return 'Refunded';
    if ($status === 'on_rent') return 'Rented Out';
    if ($status === 'booked_today') return 'Booked Today';
    return ucwords(str_replace('_', ' ', (string)$status));
}

// Choose CSS color class for a status badge
function badge_class($status) {
    if ($status === 'available' || $status === 'approved' || $status === 'active' || $status === 'completed' || $status === 'verified' || $status === 'resolved' || $status === 'refunded') {
        return 'badge-ok';
    }
    if ($status === 'maintenance' || $status === 'inactive' || $status === 'rejected' || $status === 'cancelled' || $status === 'expired') {
        return 'badge-err';
    }
    return 'badge-warn';
}

function notify($pdo, $uid, $title, $message) {
    if ((int)$uid <= 0) {
        return;
    }
    $stmt = $pdo->prepare("INSERT INTO notifications (user_id, title, message) VALUES (?, ?, ?)");
    $stmt->execute([(int)$uid, $title, $message]);
}

function notify_role($pdo, $role, $title, $message) {
    $stmt = $pdo->prepare("SELECT id FROM users WHERE role = ? AND is_active = 1");
    $stmt->execute([$role]);
    $users = $stmt->fetchAll();
    foreach ($users as $u) {
        notify($pdo, $u['id'], $title, $message);
    }
}

function log_action($pdo, $uid, $action, $details = '') {
    $ip = 'cli';
    if (isset($_SERVER['REMOTE_ADDR'])) {
        $ip = $_SERVER['REMOTE_ADDR'];
    }
    $stmt = $pdo->prepare("INSERT INTO audit_logs (user_id, action, details, ip_address) VALUES (?, ?, ?, ?)");
    $stmt->execute([$uid ? (int)$uid : null, $action, substr($details, 0, 255), $ip]);
}

function log_booking_status($pdo, $bookingId, $oldStatus, $newStatus, $uid, $notes = '') {
    $stmt = $pdo->prepare("INSERT INTO booking_history (booking_id, old_status, new_status, changed_by, notes) VALUES (?, ?, ?, ?, ?)");
    $stmt->execute([$bookingId, $oldStatus, $newStatus, $uid ? (int)$uid : null, substr($notes, 0, 255)]);
}

function new_booking_code($pdo, $settings) {
    $prefix = 'HD';
    if (!empty($settings['booking_prefix'])) {
        $prefix = strtoupper($settings['booking_prefix']);
    }
    return $prefix . '-' . date('Y') . '-' . rand(100000, 999999);
}

// Expire unpaid bookings whose hold time has ended
function expire_holds($pdo) {
    $rows = $pdo->query("
        SELECT id, booking_code, user_id
        FROM bookings
        WHERE status = 'pending_payment' AND expires_at IS NOT NULL AND expires_at < NOW()
        LIMIT 50
    ")->fetchAll();

    foreach ($rows as $row) {
        $pdo->beginTransaction();
        $chk = $pdo->prepare("SELECT status FROM bookings WHERE id = ? FOR UPDATE");
        $chk->execute([$row['id']]);
        $fresh = $chk->fetch();
        if (!$fresh || $fresh['status'] !== 'pending_payment') {
            $pdo->rollBack();
            continue;
        }
        $pdo->prepare("UPDATE bookings SET status = 'expired' WHERE id = ?")->execute([$row['id']]);
        $pdo->prepare("UPDATE payments SET status = 'rejected', remarks = 'Hold expired' WHERE booking_id = ? AND status = 'pending'")->execute([$row['id']]);
        log_booking_status($pdo, $row['id'], 'pending_payment', 'expired', null, 'Hold expired automatically');
        notify($pdo, $row['user_id'], 'Hold Expired: ' . $row['booking_code'], 'Your unpaid reservation expired. You can book again if the dates are open.');
        $pdo->commit();
    }
}

// Check if a car is free for the chosen dates
function car_is_available($pdo, $carId, $start, $end, $settings, $lock = false) {
    $forUpdate = '';
    if ($lock) {
        $forUpdate = ' FOR UPDATE';
    }

    $c = $pdo->prepare("SELECT status FROM cars WHERE id = ?" . $forUpdate);
    $c->execute([$carId]);
    $carRow = $c->fetch();
    if (!$carRow || $carRow['status'] === 'inactive') {
        return ['ok' => false, 'msg' => 'This vehicle is unavailable or archived.'];
    }
    $status = $carRow['status'];

    // Check maintenance schedules
    $m = $pdo->prepare("SELECT title, start_date, end_date FROM maintenance_records WHERE car_id = ? AND status IN ('scheduled','in_progress')" . $forUpdate);
    $m->execute([$carId]);
    $maints = $m->fetchAll();

    foreach ($maints as $row) {
        if (!$row['start_date'] && !$row['end_date']) {
            return ['ok' => false, 'msg' => 'This vehicle is currently under maintenance.'];
        }
        $ms = $row['start_date'] ? $row['start_date'] : '1970-01-01';
        $me = $row['end_date'] ? $row['end_date'] : '2099-12-31';
        if ($start < $me && $end > $ms) {
            return ['ok' => false, 'msg' => 'Scheduled maintenance (' . $row['title'] . ') overlaps your dates.'];
        }
    }
    if ($status === 'maintenance' && count($maints) === 0) {
        return ['ok' => false, 'msg' => 'This vehicle is currently under maintenance.'];
    }

    // Add buffer days in PHP so the SQL stays simple
    $buffer = 0;
    if (isset($settings['buffer_days'])) {
        $buffer = max(0, (int)$settings['buffer_days']);
    }
    $startWithBuffer = date('Y-m-d', strtotime($start . ' -' . $buffer . ' days'));
    $endWithBuffer = date('Y-m-d', strtotime($end . ' +' . $buffer . ' days'));

    $b = $pdo->prepare("
        SELECT COUNT(*) FROM bookings
        WHERE car_id = ?
          AND status IN ('pending_payment','payment_submitted','approved','assigned','active')
          AND start_date < ?
          AND end_date > ?
    " . $forUpdate);
    $b->execute([$carId, $endWithBuffer, $startWithBuffer]);
    if ((int)$b->fetchColumn() > 0) {
        return ['ok' => false, 'msg' => 'This vehicle is already booked for those dates.'];
    }

    return ['ok' => true, 'msg' => ''];
}

// Live status shown on car cards (Available / Booked Today / Rented Out / Maintenance)
function car_display_status($pdo, $car, $settings) {
    if ($car['status'] !== 'available') {
        return $car['status'];
    }
    $today = today_date($settings);
    $s = $pdo->prepare("
        SELECT status FROM bookings
        WHERE car_id = ? AND status IN ('active','approved','assigned')
          AND start_date <= ? AND end_date >= ?
    ");
    $s->execute([$car['id'], $today, $today]);
    $rows = $s->fetchAll();

    $hasBooked = false;
    foreach ($rows as $row) {
        if ($row['status'] === 'active') {
            return 'on_rent';
        }
        $hasBooked = true;
    }
    if ($hasBooked) {
        return 'booked_today';
    }
    return 'available';
}

function calc_late_fee($booking, $returnDate, $settings) {
    $due = strtotime($booking['end_date']);
    $actual = strtotime($returnDate);
    if (!$due || !$actual || $actual <= $due) {
        return ['days' => 0, 'fee' => 0];
    }
    $days = (int)round(($actual - $due) / 86400);
    $multiplier = 1;
    if (isset($settings['late_fee_multiplier'])) {
        $multiplier = (float)$settings['late_fee_multiplier'];
    }
    $fee = round($days * (float)$booking['daily_rate'] * $multiplier, 2);
    return ['days' => $days, 'fee' => $fee];
}

function calc_cancel_info($booking, $isPaid, $role, $settings) {
    $open = ['pending_payment', 'payment_submitted', 'approved', 'assigned'];
    if (!in_array($booking['status'], $open, true)) {
        return ['allowed' => false, 'fee' => 0, 'refund' => 0, 'msg' => 'Cannot cancel at this stage.'];
    }

    $pickupTime = strtotime($booking['start_date']);
    $hoursLeft = ($pickupTime - time()) / 3600;

    if ($role === 'customer' && ($booking['status'] === 'approved' || $booking['status'] === 'assigned') && $hoursLeft <= 0) {
        return ['allowed' => false, 'fee' => 0, 'refund' => 0, 'msg' => 'Cannot self-cancel on or after pickup day.'];
    }

    $freeHours = (int)$settings['free_cancel_hours'];
    $percent = (float)$settings['cancel_fee_percent'];

    if (!$isPaid || $role !== 'customer' || $hoursLeft >= $freeHours) {
        $refund = $isPaid ? (float)$booking['total_price'] : 0;
        return ['allowed' => true, 'fee' => 0, 'refund' => $refund, 'msg' => ''];
    }

    $fee = round((float)$booking['total_price'] * ($percent / 100), 2);
    $refund = (float)$booking['total_price'] - $fee;
    if ($refund < 0) {
        $refund = 0;
    }
    return ['allowed' => true, 'fee' => $fee, 'refund' => $refund, 'msg' => ''];
}

function cancel_booking($pdo, $bookingId, $actorId, $role, $settings) {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare("SELECT * FROM bookings WHERE id = ? FOR UPDATE");
    $stmt->execute([$bookingId]);
    $bk = $stmt->fetch();

    if (!$bk) {
        $pdo->rollBack();
        return ['ok' => false, 'msg' => 'Booking not found.'];
    }
    if ($role === 'customer' && (int)$bk['user_id'] !== (int)$actorId) {
        $pdo->rollBack();
        return ['ok' => false, 'msg' => 'You can only cancel your own bookings.'];
    }

    $vp = $pdo->prepare("SELECT id FROM payments WHERE booking_id = ? AND status = 'verified' LIMIT 1 FOR UPDATE");
    $vp->execute([$bookingId]);
    $verifiedRow = $vp->fetch();
    $isPaid = ($verifiedRow !== false);

    $info = calc_cancel_info($bk, $isPaid, $role, $settings);
    if (!$info['allowed']) {
        $pdo->rollBack();
        return ['ok' => false, 'msg' => $info['msg']];
    }

    $pdo->prepare("UPDATE bookings SET status = 'cancelled', cancellation_fee_amount = ?, expires_at = NULL WHERE id = ?")
        ->execute([$info['fee'], $bookingId]);
    $pdo->prepare("UPDATE payments SET status = 'rejected', remarks = 'Booking cancelled' WHERE booking_id = ? AND status = 'pending'")
        ->execute([$bookingId]);

    if ($isPaid) {
        $note = 'Cancelled - refund due ETB ' . number_format($info['refund'], 2);
        $pdo->prepare("UPDATE payments SET status = 'refund_review', remarks = ? WHERE id = ?")
            ->execute([$note, $verifiedRow['id']]);
        notify_role($pdo, 'admin', 'Refund Review: ' . $bk['booking_code'], $note);
    }

    log_booking_status($pdo, $bookingId, $bk['status'], 'cancelled', $actorId, 'Cancelled by ' . $role);
    notify($pdo, $bk['user_id'], 'Cancelled: ' . $bk['booking_code'], 'Booking ' . $bk['booking_code'] . ' cancelled. Fee: ETB ' . number_format($info['fee'], 2));
    log_action($pdo, $actorId, 'booking_cancelled', $bk['booking_code']);
    $pdo->commit();

    return ['ok' => true, 'fee' => $info['fee'], 'refund' => $info['refund'], 'msg' => ''];
}

// Safely upload an image or PDF
function upload_file($file, $folder, $exts = ['jpg', 'jpeg', 'png', 'webp', 'pdf'], $private = false) {
    if (empty($file['name']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'path' => null, 'error' => 'Please choose a file.'];
    }
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        return ['ok' => false, 'path' => null, 'error' => 'Upload failed.'];
    }
    if ($file['size'] <= 0 || $file['size'] > 5 * 1024 * 1024) {
        return ['ok' => false, 'path' => null, 'error' => 'File must be under 5 MB.'];
    }

    $mimes = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
        'pdf' => 'application/pdf',
    ];
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $exts, true) || !isset($mimes[$ext])) {
        return ['ok' => false, 'path' => null, 'error' => 'Allowed types: ' . implode(', ', $exts)];
    }

    $realMime = mime_content_type($file['tmp_name']);
    if ($realMime !== $mimes[$ext]) {
        return ['ok' => false, 'path' => null, 'error' => 'Invalid file format.'];
    }

    $sub = $private ? 'private/' . $folder : $folder;
    $dir = __DIR__ . '/../uploads/' . $sub . '/';
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }

    $name = time() . '_' . rand(1000, 9999) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $dir . $name)) {
        return ['ok' => false, 'path' => null, 'error' => 'Could not save file.'];
    }
    return ['ok' => true, 'path' => 'uploads/' . $sub . '/' . $name, 'error' => null];
}

function delete_file($path) {
    if (!$path || strpos($path, '..') !== false || strpos($path, 'uploads/') !== 0) {
        return;
    }
    $full = __DIR__ . '/../' . $path;
    if (file_exists($full)) {
        unlink($full);
    }
}

function img_url($path) {
    if (empty($path) || strpos($path, '..') !== false) {
        return url('frontend/images/placeholder.svg');
    }
    if (file_exists(__DIR__ . '/../' . ltrim($path, '/'))) {
        return url($path);
    }
    return url('frontend/images/placeholder.svg');
}
