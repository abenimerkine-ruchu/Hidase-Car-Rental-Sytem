# Hidase Car Rental

Clean PHP + MySQL car rental system organized for team work.

## Folder Layout
```text
hidase-car-rental/
├── index.php                    # Redirects to Home page
├── database/
│   ├── schema.sql               # Database tables (15 InnoDB tables)
│   └── seed.sql                 # Sample cars, accounts, payment methods & settings
├── backend/
│   ├── db.php                   # PDO connection + url() helper
│   ├── auth.php                 # Session, login/role checks, CSRF, escape e()
│   ├── helpers.php              # Availability, holds, fees, uploads, notify
│   ├── file.php                 # Auth-checked viewer for receipts & damage photos
│   └── local.php.example        # Copy to local.php for your MySQL password
├── frontend/
│   ├── css/style.css            # ONE CSS file for all pages (light & dark mode)
│   ├── js/main.js               # ONE JS file (menu, theme, price preview, confirm)
│   ├── images/                  # Starter car photos & logo
│   ├── layout/layout.php        # ONE shared HTML layout (header, nav, footer)
│   └── pages/
│       ├── public/              # home, cars, car_details, about, contact
│       ├── auth/                # login, register, logout, profile
│       ├── customer/            # my_bookings, payment, handover, notifications
│       ├── agent/               # dashboard, inspection
│       └── admin/               # dashboard, bookings, cars, maintenance, users, payments, messages, settings
└── uploads/                     # Car photos, inspections & protected private receipts
```

## Team Page Assignment
| Member | Folder | Files |
|---|---|---|
| Leaders | `database/`, `backend/`, `frontend/layout/`, `frontend/css/`, `frontend/js/` | Shared schema, helpers, layout & styling |
| Public Pages | `frontend/pages/public/` | `home.php`, `cars.php`, `car_details.php`, `about.php`, `contact.php` |
| Auth & Profile | `frontend/pages/auth/` | `login.php`, `register.php`, `logout.php`, `profile.php` |
| Customer Portal | `frontend/pages/customer/` | `my_bookings.php`, `payment.php`, `handover.php`, `notifications.php` |
| Agent Portal | `frontend/pages/agent/` | `dashboard.php`, `inspection.php` |
| Admin Portal | `frontend/pages/admin/` | `index.php`, `login.php`, `dashboard.php`, `bookings.php`, `cars.php`, `car_edit.php`, `maintenance.php`, `users.php`, `payments.php`, `messages.php`, `settings.php` |

## Setup (XAMPP)
1. Copy the `hidase-car-rental` folder into your XAMPP `htdocs/` folder as `hidase-car-rental` (if you use a different folder name, update `$BASE_URL` in `backend/db.php`).
2. Copy `backend/local.php.example` to `backend/local.php` and update `DB_PORT` (`3306` or `3307`) or `DB_PASS` if your MySQL is different from default XAMPP.
3. In phpMyAdmin, import `database/schema.sql`, then import `database/seed.sql` (if you already have an older `car_rental` database, drop or rename it first).
4. Start Apache & MySQL and open `http://localhost/hidase-car-rental/` (Admin Portal: `http://localhost/hidase-car-rental/frontend/pages/admin/`).

## Common Database Errors
- **Unknown database 'car_rental'**: Open phpMyAdmin and import `database/schema.sql`, then `database/seed.sql`.
- **Access denied for user 'root'**: Set the right `DB_USER` / `DB_PASS` in `backend/local.php`.
- **Connection refused / 2002**: Start MySQL in XAMPP Control Panel, and if your XAMPP shows port `3307`, set `define('DB_PORT', '3307');` in `backend/local.php`.

## Demo Accounts
| Role | Email | Password |
|---|---|---|
| Admin | `admin@hidase.com` | `Admin@123` |
| Agent | `agent@hidase.com` | `Agent@123` |
| Customer | `customer@hidase.com` | `Customer@123` |
