USE car_rental;

INSERT INTO categories (id, name, description) VALUES
(1, 'Economy', 'Cheapest fuel-saving hatchbacks for daily city driving'),
(2, 'Compact', 'Affordable compact cars popular across Addis Ababa'),
(3, 'Sedan', 'Comfortable everyday sedans for work and family trips'),
(4, 'SUV', 'Practical crossovers and SUVs for rough roads and travel')
ON DUPLICATE KEY UPDATE name = VALUES(name), description = VALUES(description);

INSERT IGNORE INTO cars (category_id, make, model, year, plate_number, color, transmission, fuel_type, seats, daily_rate, mileage, status, image_url, description) VALUES
(1, 'Toyota', 'Vitz', 2015, 'AA-2-A1423', 'White', 'Automatic', 'Petrol', 5, 2000.00, 84500, 'available', 'frontend/images/vitz.jpg', 'Most popular budget city car in Addis Ababa with very low fuel usage.'),
(1, 'Hyundai', 'i10', 2017, 'AA-2-B2910', 'White', 'Automatic', 'Petrol', 5, 2200.00, 62300, 'available', 'frontend/images/i10.jpg', 'Compact, easy to park, and economical for everyday errands.'),
(2, 'Suzuki', 'Swift', 2020, 'AA-2-C3188', 'Red', 'Manual', 'Petrol', 5, 2600.00, 41200, 'available', 'frontend/images/swift.jpg', 'Light, nimble, and reliable hatchback widely rented for city trips.'),
(2, 'Suzuki', 'Dzire', 2022, 'AA-2-C4451', 'Silver', 'Automatic', 'Petrol', 5, 2800.00, 29800, 'available', 'frontend/images/dzire.jpg', 'Spacious boot and great mileage — a favorite for Addis Ababa commutes.'),
(3, 'Toyota', 'Yaris', 2011, 'AA-2-B5204', 'Silver', 'Automatic', 'Petrol', 5, 2900.00, 112000, 'available', 'frontend/images/yaris.jpg', 'Durable Toyota sedan with cheap maintenance and smooth city ride.'),
(3, 'Hyundai', 'Accent', 2019, 'AA-2-A6632', 'Grey', 'Automatic', 'Petrol', 5, 3200.00, 58400, 'available', 'frontend/images/accent.jpg', 'Comfortable everyday sedan with good trunk space and AC.'),
(3, 'Toyota', 'Corolla', 2020, 'AA-2-C7815', 'Blue', 'Automatic', 'Petrol', 5, 3500.00, 46700, 'available', 'frontend/images/corolla.jpg', 'Trusted mid-size sedan ideal for business and out-of-city trips.'),
(4, 'Toyota', 'RAV4', 2019, 'AA-2-B9041', 'Dark Red', 'Automatic', 'Hybrid', 5, 4500.00, 53100, 'available', 'frontend/images/rav4.jpg', 'Fuel-efficient SUV for family travel and trips outside Addis Ababa.');

-- Default demo accounts (change passwords after login)
-- Admin: admin@hidase.com / Admin@123
-- Agent: agent@hidase.com / Agent@123
-- Customer: customer@hidase.com / Customer@123
INSERT IGNORE INTO users (name, email, phone, fin_hash, fin_masked, address, password_hash, role, is_super_admin) VALUES
('System Administrator', 'admin@hidase.com', '+251911000001', SHA2('00000000000001', 256), '**********0001', 'Bole Road, Addis Ababa', '$2y$10$mUTT7kzXXVOlTo/BMOAmDuswLUkuzLOixhtXlpn18R3yDMX3a4Mca', 'admin', 1),
('Abebe Kebede', 'agent@hidase.com', '+251911000002', SHA2('00000000000002', 256), '**********0002', 'Kazanchis, Addis Ababa', '$2y$10$3IUL7IIgud8Z9Hr9JsymdudSCGMD8rfjrT3/n/XdF.6PeViDpKbvq', 'agent', 0),
('Sara Tesfaye', 'customer@hidase.com', '+251911000003', SHA2('12345678901234', 256), '**********1234', 'CMC, Addis Ababa', '$2y$10$jpBPdJNuVee4aCuE5s83i.y7ishBJMqT4hbFYIyVrYZmJw3hQAgmu', 'customer', 0);

INSERT IGNORE INTO payment_methods (id, method_type, account_name, account_number, bank_or_provider, instructions) VALUES
(1, 'bank_transfer', 'HIDASE CAR RENTAL PLC', '1000234567891', 'Commercial Bank of Ethiopia (CBE)', 'Transfer the exact amount and upload your FT number and screenshot.'),
(2, 'telebirr', 'HIDASE CAR RENTAL', '+251911223344', 'Telebirr', 'Send the exact amount and upload the transaction reference and screenshot.'),
(3, 'bank_deposit', 'HIDASE CAR RENTAL PLC', '2000987654321', 'Awash Bank', 'Deposit the exact amount at any branch and upload a clear photo of the slip.');

INSERT IGNORE INTO system_settings (setting_key, setting_value) VALUES
('business_timezone', 'Africa/Addis_Ababa'),
('booking_prefix', 'HD'),
('pending_hold_minutes', '30'),
('payment_review_hours', '24'),
('free_cancel_hours', '48'),
('cancel_fee_percent', '30'),
('late_fee_multiplier', '1'),
('buffer_days', '0'),
('max_rental_days', '60');
