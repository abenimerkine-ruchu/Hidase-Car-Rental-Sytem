CREATE DATABASE IF NOT EXISTS car_rental CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE car_rental;

CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    phone VARCHAR(30) DEFAULT NULL,
    fin_hash CHAR(64) DEFAULT NULL UNIQUE,
    fin_masked VARCHAR(20) DEFAULT NULL,
    driver_license_no VARCHAR(40) DEFAULT NULL,
    driver_license_expiry DATE DEFAULT NULL,
    address VARCHAR(255) DEFAULT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('customer', 'agent', 'admin') NOT NULL DEFAULT 'customer',
    is_super_admin TINYINT(1) NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_users_role (role)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS categories (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(60) NOT NULL UNIQUE,
    description VARCHAR(255) DEFAULT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS cars (
    id INT AUTO_INCREMENT PRIMARY KEY,
    category_id INT NOT NULL,
    make VARCHAR(80) NOT NULL,
    model VARCHAR(80) NOT NULL,
    year INT NOT NULL,
    plate_number VARCHAR(30) NOT NULL UNIQUE,
    color VARCHAR(40) DEFAULT 'Silver',
    transmission ENUM('Automatic', 'Manual') NOT NULL DEFAULT 'Automatic',
    fuel_type ENUM('Petrol', 'Diesel', 'Hybrid', 'Electric') NOT NULL DEFAULT 'Petrol',
    seats TINYINT NOT NULL DEFAULT 5,
    daily_rate DECIMAL(10,2) NOT NULL,
    mileage INT NOT NULL DEFAULT 0,
    status ENUM('available', 'maintenance', 'inactive') NOT NULL DEFAULT 'available',
    image_url VARCHAR(255) NOT NULL DEFAULT 'frontend/images/placeholder.svg',
    description TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE RESTRICT,
    INDEX idx_cars_status (status)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS payment_methods (
    id INT AUTO_INCREMENT PRIMARY KEY,
    method_type ENUM('bank_transfer', 'telebirr', 'bank_deposit') NOT NULL,
    account_name VARCHAR(120) NOT NULL,
    account_number VARCHAR(80) NOT NULL,
    bank_or_provider VARCHAR(100) NOT NULL,
    instructions TEXT,
    is_active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS bookings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    booking_code VARCHAR(30) NOT NULL UNIQUE,
    user_id INT NOT NULL,
    car_id INT NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    total_days INT NOT NULL,
    daily_rate DECIMAL(10,2) NOT NULL,
    total_price DECIMAL(10,2) NOT NULL,
    late_days INT NOT NULL DEFAULT 0,
    late_fee_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    cancellation_fee_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    driver_license_no VARCHAR(40) DEFAULT NULL,
    driver_license_expiry DATE DEFAULT NULL,
    pickup_location VARCHAR(150) NOT NULL DEFAULT 'Hidase Main Branch - Addis Ababa',
    notes TEXT,
    status ENUM(
        'pending_payment',
        'payment_submitted',
        'approved',
        'assigned',
        'active',
        'returned',
        'completed',
        'rejected',
        'expired',
        'cancelled'
    ) NOT NULL DEFAULT 'pending_payment',
    expires_at DATETIME DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT,
    FOREIGN KEY (car_id) REFERENCES cars(id) ON DELETE RESTRICT,
    INDEX idx_bookings_dates (car_id, start_date, end_date),
    INDEX idx_bookings_status (status, expires_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS payments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    booking_id INT NOT NULL,
    user_id INT NOT NULL,
    payment_method_id INT NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    reference_number VARCHAR(100) NOT NULL,
    ft_number VARCHAR(100) DEFAULT NULL,
    receipt_path VARCHAR(255) NOT NULL,
    status ENUM('pending', 'verified', 'rejected', 'refund_review', 'refunded') NOT NULL DEFAULT 'pending',
    ft_active_key VARCHAR(100) GENERATED ALWAYS AS (
        CASE
            WHEN ft_number IS NOT NULL AND ft_number != '' AND status IN ('pending', 'verified', 'refund_review')
            THEN UPPER(TRIM(ft_number))
            ELSE NULL
        END
    ) STORED,
    ref_active_key VARCHAR(100) GENERATED ALWAYS AS (
        CASE
            WHEN reference_number IS NOT NULL AND reference_number != '' AND status IN ('pending', 'verified', 'refund_review')
            THEN UPPER(TRIM(reference_number))
            ELSE NULL
        END
    ) STORED,
    submitted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    verified_by INT DEFAULT NULL,
    verified_at TIMESTAMP NULL DEFAULT NULL,
    remarks VARCHAR(255) DEFAULT NULL,
    FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE RESTRICT,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT,
    FOREIGN KEY (payment_method_id) REFERENCES payment_methods(id) ON DELETE RESTRICT,
    FOREIGN KEY (verified_by) REFERENCES users(id) ON DELETE SET NULL,
    UNIQUE KEY uq_ft_active (ft_active_key),
    UNIQUE KEY uq_ref_active (ref_active_key)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS booking_assignments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    booking_id INT NOT NULL UNIQUE,
    agent_id INT NOT NULL,
    assigned_by INT NOT NULL,
    assigned_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    notes VARCHAR(255) DEFAULT NULL,
    FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE RESTRICT,
    FOREIGN KEY (agent_id) REFERENCES users(id) ON DELETE RESTRICT,
    FOREIGN KEY (assigned_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS vehicle_inspections (
    id INT AUTO_INCREMENT PRIMARY KEY,
    booking_id INT NOT NULL,
    car_id INT NOT NULL,
    agent_id INT NOT NULL,
    inspection_type ENUM('pickup', 'return') NOT NULL,
    mileage INT NOT NULL,
    fuel_level ENUM('empty', 'quarter', 'half', 'three_quarters', 'full') NOT NULL,
    exterior_condition VARCHAR(120) NOT NULL,
    interior_condition VARCHAR(120) NOT NULL,
    notes TEXT,
    photo_path VARCHAR(255) DEFAULT NULL,
    customer_acknowledged TINYINT(1) NOT NULL DEFAULT 0,
    customer_signature VARCHAR(120) DEFAULT NULL,
    acknowledged_at TIMESTAMP NULL DEFAULT NULL,
    handover_confirmed TINYINT(1) NOT NULL DEFAULT 0,
    confirmed_at TIMESTAMP NULL DEFAULT NULL,
    inspected_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_booking_type (booking_id, inspection_type),
    FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE RESTRICT,
    FOREIGN KEY (car_id) REFERENCES cars(id) ON DELETE RESTRICT,
    FOREIGN KEY (agent_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS damage_reports (
    id INT AUTO_INCREMENT PRIMARY KEY,
    booking_id INT NOT NULL,
    car_id INT NOT NULL,
    reported_by INT NOT NULL,
    severity ENUM('minor', 'moderate', 'major') NOT NULL DEFAULT 'minor',
    description TEXT NOT NULL,
    estimated_cost DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    evidence_path VARCHAR(255) DEFAULT NULL,
    status ENUM('open', 'reviewed', 'maintenance_scheduled', 'resolved') NOT NULL DEFAULT 'open',
    review_notes VARCHAR(255) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE RESTRICT,
    FOREIGN KEY (car_id) REFERENCES cars(id) ON DELETE RESTRICT,
    FOREIGN KEY (reported_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS maintenance_records (
    id INT AUTO_INCREMENT PRIMARY KEY,
    car_id INT NOT NULL,
    damage_report_id INT DEFAULT NULL,
    title VARCHAR(120) NOT NULL,
    description TEXT,
    cost DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    status ENUM('scheduled', 'in_progress', 'completed', 'cancelled') NOT NULL DEFAULT 'scheduled',
    start_date DATE DEFAULT NULL,
    end_date DATE DEFAULT NULL,
    completed_at DATE DEFAULT NULL,
    created_by INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (car_id) REFERENCES cars(id) ON DELETE RESTRICT,
    FOREIGN KEY (damage_report_id) REFERENCES damage_reports(id) ON DELETE SET NULL,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS notifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    title VARCHAR(120) NOT NULL,
    message TEXT NOT NULL,
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_notif_user (user_id, is_read)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS booking_history (
    id INT AUTO_INCREMENT PRIMARY KEY,
    booking_id INT NOT NULL,
    old_status VARCHAR(40) DEFAULT NULL,
    new_status VARCHAR(40) NOT NULL,
    changed_by INT DEFAULT NULL,
    notes VARCHAR(255) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE RESTRICT,
    FOREIGN KEY (changed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS contact_messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(120) NOT NULL,
    email VARCHAR(150) NOT NULL,
    phone VARCHAR(30) DEFAULT NULL,
    message TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS audit_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT DEFAULT NULL,
    action VARCHAR(100) NOT NULL,
    details VARCHAR(255) DEFAULT NULL,
    ip_address VARCHAR(45) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS system_settings (
    setting_key VARCHAR(80) PRIMARY KEY,
    setting_value VARCHAR(255) NOT NULL
) ENGINE=InnoDB;
