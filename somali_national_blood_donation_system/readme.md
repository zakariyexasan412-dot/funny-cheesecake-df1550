# Somali National Blood Donation System (SNBDS)

A bilingual (English & Somali) full-stack web application built with PHP, MySQL (InnoDB), HTML, CSS, and JavaScript, designed to run on **XAMPP (Windows 11)** or any standard Apache/PHP/MySQL stack.

## User Roles & Dashboards
1. **Owner / CEO (`owner`)**: Complete system overview, cross-hospital stock monitor, donation statistics, pending Q&A, hospital account management with secure hashed password reset (`password_hash`), Owner sign-in credentials & homepage hero photo management, and system activity logs (`activity_logs`).
2. **Administrator (`admin`)**: User/donor/patient directory management (`admin_users.php` & dashboard), hospital management, blood request search/filtering/pagination/status updates, and Q&A replies. Strictly separated from Owner-only settings, activity logs, and hospital password resets.
3. **Blood Coordination Staff (`staff`)**: Publish public emergency alerts (`staff_broadcasts`), inspect hospital blood shortages and available stock, and manage public blood request visibility.
4. **Hospital Blood Bank (`hospital`)**: Atomic blood stock management (`+` add / set exact total with `FOR UPDATE` locking and non-negative enforcement), urgent/emergency/routine blood needs, incoming donor deposit confirmation with duplicate-credit lock (`stock_credited` + `UNIQUE(donation_credit_id)`), patient order approval & partial/full blood issuance with automatic incremental stock deduction (`blood_stock_transactions`), and hospital profile/hours management.
5. **Donor (`donor`)**: Profile & instant availability toggle, public blood offers, direct hospital donation appointments, matching blood requests (Accept/Decline with row locking), response history, and Q&A.
6. **Patient (`patient`)**: Create public (hospital photo + location) or private (hospital-only) blood requests, track hospital orders & partial/full units supplied, cancel eligible requests, inspect accepted donor contacts, and ask questions.

## Install & Run on XAMPP (Windows 11)
1. Start **Apache** and **MySQL** in the XAMPP Control Panel.
2. Copy the `Somali_National_Blood_Donation_System` folder into `C:\xampp\htdocs\`.
3. Open `http://localhost/phpmyadmin` and import `database.sql` (or let `config.php` run its non-destructive schema migration if updating an existing database).
4. Optional environment variables (for non-XAMPP or production environments):
   - `SNBDS_DB_HOST` (default: `localhost`)
   - `SNBDS_DB_NAME` (default: `somali_blood_db`)
   - `SNBDS_DB_USER` (default: `root`)
   - `SNBDS_DB_PASS` (default: `""`)
5. Create your first **Owner / CEO** account via phpMyAdmin SQL (replace `'YOUR_STRONG_PASSWORD'` with a bcrypt hash from PHP `password_hash()`):
   ```sql
   -- Generate hash in PHP: php -r "echo password_hash('YourStrongPass!', PASSWORD_DEFAULT);"
   INSERT INTO users(full_name, username, email, phone, password_hash, role, city)
   VALUES('System Owner', 'owner', 'owner@yourdomain.so', '+252610000000', '<PASTE_BCRYPT_HASH>', 'owner', 'Mogadishu');
   ```
6. Open `http://localhost/Somali_National_Blood_Donation_System/` in your browser.

## Clinical Safety Notice
This platform is an informational and coordination tool. It does **not** perform clinical blood crossmatching, infectious disease screening, or donor medical eligibility determination. Qualified medical professionals and accredited hospital laboratories must perform all clinical compatibility and safety testing prior to transfusion.
