<?php
declare(strict_types=1);

$envHost = getenv('SNBDS_DB_HOST');
$envDb   = getenv('SNBDS_DB_NAME');
$envUser = getenv('SNBDS_DB_USER');
$envPass = getenv('SNBDS_DB_PASS');

$host = ($envHost !== false && $envHost !== '') ? $envHost : 'localhost';
$db   = ($envDb !== false && $envDb !== '') ? $envDb : 'somali_blood_db';
$user = ($envUser !== false && $envUser !== '') ? $envUser : 'root';
$pass = ($envPass !== false) ? $envPass : '';
if (!preg_match('/^[a-zA-Z0-9_]+$/', $db)) {
    $db = 'somali_blood_db';
}
$SNBDS_DB_HOST = $host;
$SNBDS_DB_NAME = $db;

try {
    $pdo = new PDO(
        "mysql:host=$host;charset=utf8mb4",
        $user,
        $pass,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `$db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE `$db`");
} catch (PDOException $e) {
    error_log('SNBDS DB connection error: ' . $e->getMessage());
    http_response_code(500);
    exit('Service temporarily unavailable. Please ensure MySQL is running in XAMPP.');
}

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    $isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => $isHttps,
    ]);
    session_start();
}

/**
 * Ensures incremental schema additions exist without dropping or overwriting existing user data.
 */
function ensure_schema(PDO $pdo): void
{
    if (!empty($_SESSION['schema_checked_v12'])) {
        return;
    }
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS hospitals(
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(160) NOT NULL UNIQUE,
            city VARCHAR(100) NOT NULL DEFAULT 'Mogadishu',
            district VARCHAR(100) NULL,
            address VARCHAR(255) NULL,
            phone VARCHAR(35) NULL,
            email VARCHAR(160) NULL,
            working_hours VARCHAR(160) NULL,
            yearly_served_stats VARCHAR(255) NULL,
            image_url TEXT NULL,
            issuing_methods TEXT NULL,
            issuing_notes TEXT NULL,
            owner_user_id INT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_hosp_city(city)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS users(
            id INT AUTO_INCREMENT PRIMARY KEY,
            full_name VARCHAR(120) NOT NULL,
            username VARCHAR(160) NULL UNIQUE,
            email VARCHAR(160) NOT NULL UNIQUE,
            phone VARCHAR(35) NOT NULL,
            password_hash VARCHAR(255) NOT NULL,
            role ENUM('donor','patient','hospital','staff','admin','owner') NOT NULL DEFAULT 'patient',
            city VARCHAR(100) NOT NULL,
            blood_group ENUM('A+','A-','B+','B-','AB+','AB-','O+','O-') NULL,
            available TINYINT(1) NOT NULL DEFAULT 1,
            gender ENUM('Male','Female','Other') NULL,
            age INT NULL,
            address VARCHAR(255) NULL,
            notes TEXT NULL,
            hospital_id INT NULL,
            registered_by INT NULL,
            last_login_at TIMESTAMP NULL DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX donor_search(role,blood_group,city,available),
            INDEX idx_users_role_city(role,city),
            INDEX idx_users_hospital(hospital_id),
            FOREIGN KEY(hospital_id) REFERENCES hospitals(id) ON DELETE SET NULL,
            FOREIGN KEY(registered_by) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS blood_requests(
            id INT AUTO_INCREMENT PRIMARY KEY,
            patient_id INT NOT NULL,
            target_hospital_id INT NULL,
            blood_group ENUM('A+','A-','B+','B-','AB+','AB-','O+','O-') NOT NULL,
            units INT NOT NULL DEFAULT 1,
            hospital VARCHAR(160) NOT NULL,
            hospital_image TEXT NULL,
            city VARCHAR(100) NOT NULL,
            location VARCHAR(180) NULL,
            reason VARCHAR(255) NULL,
            needed_date DATE NOT NULL,
            urgency ENUM('routine','urgent','emergency') NOT NULL DEFAULT 'urgent',
            notes TEXT NULL,
            is_private TINYINT(1) NOT NULL DEFAULT 0,
            published_by_staff TINYINT(1) NOT NULL DEFAULT 1,
            status ENUM('pending','accepted','declined','completed','cancelled') NOT NULL DEFAULT 'pending',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_br_search(status,is_private,blood_group,city),
            INDEX idx_br_patient(patient_id,created_at),
            FOREIGN KEY(patient_id) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY(target_hospital_id) REFERENCES hospitals(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS hospital_blood_stock(
            id INT AUTO_INCREMENT PRIMARY KEY,
            hospital_id INT NOT NULL,
            blood_group ENUM('A+','A-','B+','B-','AB+','AB-','O+','O-') NOT NULL,
            units INT NOT NULL DEFAULT 0,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY one_group_per_hospital(hospital_id,blood_group),
            FOREIGN KEY(hospital_id) REFERENCES hospitals(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS request_responses(
            id INT AUTO_INCREMENT PRIMARY KEY,
            request_id INT NOT NULL,
            donor_id INT NOT NULL,
            response ENUM('accepted','declined') NOT NULL,
            responded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY one_response(request_id,donor_id),
            FOREIGN KEY(request_id) REFERENCES blood_requests(id) ON DELETE CASCADE,
            FOREIGN KEY(donor_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS user_questions(
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NULL,
            sender_name VARCHAR(120) NOT NULL,
            sender_email VARCHAR(160) NULL,
            sender_phone VARCHAR(35) NULL,
            category VARCHAR(60) NOT NULL DEFAULT 'general',
            subject VARCHAR(180) NOT NULL,
            question TEXT NOT NULL,
            admin_reply TEXT NULL,
            replied_by INT NULL,
            replied_at TIMESTAMP NULL DEFAULT NULL,
            status ENUM('pending','answered') NOT NULL DEFAULT 'pending',
            is_public TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_q_status(status, created_at),
            INDEX idx_q_user(user_id),
            FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE SET NULL,
            FOREIGN KEY(replied_by) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS hospital_blood_needs(
            id INT AUTO_INCREMENT PRIMARY KEY,
            hospital_id INT NOT NULL,
            blood_group ENUM('A+','A-','B+','B-','AB+','AB-','O+','O-') NOT NULL,
            units_needed INT NOT NULL DEFAULT 0,
            urgency ENUM('routine','urgent','emergency') NOT NULL DEFAULT 'urgent',
            notes VARCHAR(255) NULL,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY one_need_per_hospital(hospital_id,blood_group),
            INDEX idx_hbn_urgency(hospital_id,urgency),
            FOREIGN KEY(hospital_id) REFERENCES hospitals(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS hospital_donations(
            id INT AUTO_INCREMENT PRIMARY KEY,
            hospital_id INT NOT NULL,
            donor_user_id INT NULL,
            donor_name VARCHAR(120) NOT NULL,
            donor_phone VARCHAR(35) NOT NULL,
            donor_email VARCHAR(160) NULL,
            donor_city VARCHAR(100) NULL,
            donor_age INT NULL,
            donor_gender VARCHAR(20) NULL,
            donor_address VARCHAR(255) NULL,
            blood_group ENUM('A+','A-','B+','B-','AB+','AB-','O+','O-') NOT NULL,
            units INT NOT NULL DEFAULT 1,
            preferred_date DATE NOT NULL,
            notes TEXT NULL,
            status ENUM('pending','confirmed','completed','cancelled') NOT NULL DEFAULT 'pending',
            stock_credited TINYINT(1) NOT NULL DEFAULT 0,
            completed_at TIMESTAMP NULL DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_hd_hosp_status(hospital_id,status),
            FOREIGN KEY(hospital_id) REFERENCES hospitals(id) ON DELETE CASCADE,
            FOREIGN KEY(donor_user_id) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS hospital_patient_requests(
            id INT AUTO_INCREMENT PRIMARY KEY,
            hospital_id INT NOT NULL,
            patient_user_id INT NULL,
            patient_name VARCHAR(120) NOT NULL,
            patient_phone VARCHAR(35) NOT NULL,
            patient_email VARCHAR(160) NULL,
            patient_city VARCHAR(100) NULL,
            patient_address VARCHAR(255) NULL,
            reason VARCHAR(255) NULL,
            blood_group ENUM('A+','A-','B+','B-','AB+','AB-','O+','O-') NOT NULL,
            units INT NOT NULL DEFAULT 1,
            units_given INT NOT NULL DEFAULT 0,
            issuing_method VARCHAR(120) NULL,
            urgency ENUM('routine','urgent','emergency') NOT NULL DEFAULT 'urgent',
            needed_date DATE NOT NULL,
            notes TEXT NULL,
            is_private TINYINT(1) NOT NULL DEFAULT 0,
            status ENUM('pending','approved','partial','fulfilled','declined','cancelled') NOT NULL DEFAULT 'pending',
            confirmed_at TIMESTAMP NULL DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_hpr_hosp_status(hospital_id,status),
            INDEX idx_hpr_patient(patient_user_id),
            FOREIGN KEY(hospital_id) REFERENCES hospitals(id) ON DELETE CASCADE,
            FOREIGN KEY(patient_user_id) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS staff_broadcasts(
            id INT AUTO_INCREMENT PRIMARY KEY,
            hospital_id INT NULL,
            broadcast_type ENUM('hospital_need','hospital_stock','patient_request','general') NOT NULL DEFAULT 'hospital_need',
            blood_group ENUM('A+','A-','B+','B-','AB+','AB-','O+','O-') NULL,
            title VARCHAR(180) NOT NULL,
            message TEXT NOT NULL,
            location VARCHAR(180) NULL,
            reason VARCHAR(255) NULL,
            created_by INT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_sb_active(is_active,broadcast_type,created_at),
            FOREIGN KEY(hospital_id) REFERENCES hospitals(id) ON DELETE SET NULL,
            FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS donor_offers(
            id INT AUTO_INCREMENT PRIMARY KEY,
            donor_user_id INT NULL,
            donor_name VARCHAR(120) NOT NULL,
            donor_phone VARCHAR(35) NOT NULL,
            donor_email VARCHAR(160) NULL,
            blood_group ENUM('A+','A-','B+','B-','AB+','AB-','O+','O-') NOT NULL,
            city VARCHAR(100) NOT NULL,
            district VARCHAR(100) NULL,
            age INT NULL,
            gender VARCHAR(20) NULL,
            address VARCHAR(255) NULL,
            notes TEXT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_do_search(is_active,blood_group,city),
            FOREIGN KEY(donor_user_id) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS blood_stock_transactions(
            id INT AUTO_INCREMENT PRIMARY KEY,
            hospital_id INT NOT NULL,
            blood_group ENUM('A+','A-','B+','B-','AB+','AB-','O+','O-') NOT NULL,
            change_units INT NOT NULL,
            balance_after INT NOT NULL,
            tx_type ENUM('add_stock','set_stock','donation_completed','order_issued','order_adjustment') NOT NULL,
            donation_credit_id INT NULL UNIQUE,
            reference_type VARCHAR(40) NULL,
            reference_id INT NULL,
            performed_by INT NULL,
            notes VARCHAR(255) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_bst_hosp_date(hospital_id,created_at),
            INDEX idx_bst_ref(reference_type,reference_id),
            FOREIGN KEY(hospital_id) REFERENCES hospitals(id) ON DELETE CASCADE,
            FOREIGN KEY(performed_by) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS activity_logs(
            id INT AUTO_INCREMENT PRIMARY KEY,
            actor_user_id INT NULL,
            actor_role VARCHAR(30) NULL,
            action_type VARCHAR(60) NOT NULL,
            target_type VARCHAR(50) NULL,
            target_id INT NULL,
            details VARCHAR(255) NOT NULL,
            ip_address VARCHAR(45) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_al_created(created_at),
            INDEX idx_al_action(action_type),
            FOREIGN KEY(actor_user_id) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS site_settings(
            setting_key VARCHAR(64) PRIMARY KEY,
            setting_value MEDIUMTEXT NULL,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $userCols = $pdo->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN);
        $missingUserCols = [
            'username' => "ALTER TABLE users ADD COLUMN username VARCHAR(80) NULL UNIQUE AFTER full_name",
            'gender' => "ALTER TABLE users ADD COLUMN gender ENUM('Male','Female','Other') NULL AFTER available",
            'age' => "ALTER TABLE users ADD COLUMN age INT NULL AFTER gender",
            'address' => "ALTER TABLE users ADD COLUMN address VARCHAR(255) NULL AFTER age",
            'notes' => "ALTER TABLE users ADD COLUMN notes TEXT NULL AFTER address",
            'hospital_id' => "ALTER TABLE users ADD COLUMN hospital_id INT NULL AFTER notes",
            'registered_by' => "ALTER TABLE users ADD COLUMN registered_by INT NULL AFTER hospital_id",
            'last_login_at' => "ALTER TABLE users ADD COLUMN last_login_at TIMESTAMP NULL DEFAULT NULL AFTER registered_by",
        ];
        foreach ($missingUserCols as $col => $ddl) {
            if (!in_array($col, $userCols, true)) {
                $pdo->exec($ddl);
            }
        }
        $pdo->exec("ALTER TABLE users MODIFY COLUMN username VARCHAR(160) NULL UNIQUE");
        $pdo->exec("ALTER TABLE users MODIFY COLUMN role ENUM('donor','patient','hospital','staff','admin','owner') NOT NULL DEFAULT 'patient'");
        if (in_array('recovery_secret', $userCols, true)) {
            $pdo->exec("UPDATE users SET recovery_secret = NULL WHERE recovery_secret IS NOT NULL");
        }

        $pdo->exec("CREATE TABLE IF NOT EXISTS password_resets(
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            email VARCHAR(160) NOT NULL,
            token_hash CHAR(64) NOT NULL,
            code_hash CHAR(64) NULL,
            expires_at DATETIME NOT NULL,
            used_at DATETIME NULL DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_pr_token(token_hash),
            INDEX idx_pr_user(user_id),
            FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $reqCols = $pdo->query("SHOW COLUMNS FROM blood_requests")->fetchAll(PDO::FETCH_COLUMN);
        $missingReqCols = [
            'target_hospital_id' => "ALTER TABLE blood_requests ADD COLUMN target_hospital_id INT NULL AFTER patient_id",
            'hospital_image' => "ALTER TABLE blood_requests ADD COLUMN hospital_image TEXT NULL AFTER hospital",
            'location' => "ALTER TABLE blood_requests ADD COLUMN location VARCHAR(180) NULL AFTER city",
            'reason' => "ALTER TABLE blood_requests ADD COLUMN reason VARCHAR(255) NULL AFTER location",
            'is_private' => "ALTER TABLE blood_requests ADD COLUMN is_private TINYINT(1) NOT NULL DEFAULT 0 AFTER notes",
            'published_by_staff' => "ALTER TABLE blood_requests ADD COLUMN published_by_staff TINYINT(1) NOT NULL DEFAULT 1 AFTER is_private",
        ];
        foreach ($missingReqCols as $col => $ddl) {
            if (!in_array($col, $reqCols, true)) {
                $pdo->exec($ddl);
            }
        }

        $hospCols = $pdo->query("SHOW COLUMNS FROM hospitals")->fetchAll(PDO::FETCH_COLUMN);
        $missingHospCols = [
            'district' => "ALTER TABLE hospitals ADD COLUMN district VARCHAR(100) NULL AFTER city",
            'phone' => "ALTER TABLE hospitals ADD COLUMN phone VARCHAR(35) NULL AFTER address",
            'email' => "ALTER TABLE hospitals ADD COLUMN email VARCHAR(160) NULL AFTER phone",
            'working_hours' => "ALTER TABLE hospitals ADD COLUMN working_hours VARCHAR(160) NULL AFTER email",
            'yearly_served_stats' => "ALTER TABLE hospitals ADD COLUMN yearly_served_stats VARCHAR(255) NULL AFTER working_hours",
            'image_url' => "ALTER TABLE hospitals ADD COLUMN image_url TEXT NULL AFTER yearly_served_stats",
            'issuing_methods' => "ALTER TABLE hospitals ADD COLUMN issuing_methods TEXT NULL AFTER image_url",
            'issuing_notes' => "ALTER TABLE hospitals ADD COLUMN issuing_notes TEXT NULL AFTER issuing_methods",
            'owner_user_id' => "ALTER TABLE hospitals ADD COLUMN owner_user_id INT NULL AFTER issuing_notes",
        ];
        foreach ($missingHospCols as $col => $ddl) {
            if (!in_array($col, $hospCols, true)) {
                $pdo->exec($ddl);
            }
        }

        $hdCols = $pdo->query("SHOW COLUMNS FROM hospital_donations")->fetchAll(PDO::FETCH_COLUMN);
        $missingHdCols = [
            'donor_email' => "ALTER TABLE hospital_donations ADD COLUMN donor_email VARCHAR(160) NULL AFTER donor_phone",
            'donor_city' => "ALTER TABLE hospital_donations ADD COLUMN donor_city VARCHAR(100) NULL AFTER donor_email",
            'donor_age' => "ALTER TABLE hospital_donations ADD COLUMN donor_age INT NULL AFTER donor_city",
            'donor_gender' => "ALTER TABLE hospital_donations ADD COLUMN donor_gender VARCHAR(20) NULL AFTER donor_age",
            'donor_address' => "ALTER TABLE hospital_donations ADD COLUMN donor_address VARCHAR(255) NULL AFTER donor_gender",
            'stock_credited' => "ALTER TABLE hospital_donations ADD COLUMN stock_credited TINYINT(1) NOT NULL DEFAULT 0 AFTER status",
            'completed_at' => "ALTER TABLE hospital_donations ADD COLUMN completed_at TIMESTAMP NULL DEFAULT NULL AFTER stock_credited",
        ];
        foreach ($missingHdCols as $col => $ddl) {
            if (!in_array($col, $hdCols, true)) {
                $pdo->exec($ddl);
            }
        }
        $pdo->exec("UPDATE hospital_donations SET stock_credited=1, completed_at=COALESCE(completed_at, created_at) WHERE status='completed' AND stock_credited=0");

        $hprCols = $pdo->query("SHOW COLUMNS FROM hospital_patient_requests")->fetchAll(PDO::FETCH_COLUMN);
        $missingHprCols = [
            'patient_email' => "ALTER TABLE hospital_patient_requests ADD COLUMN patient_email VARCHAR(160) NULL AFTER patient_phone",
            'patient_city' => "ALTER TABLE hospital_patient_requests ADD COLUMN patient_city VARCHAR(100) NULL AFTER patient_email",
            'patient_address' => "ALTER TABLE hospital_patient_requests ADD COLUMN patient_address VARCHAR(255) NULL AFTER patient_city",
            'reason' => "ALTER TABLE hospital_patient_requests ADD COLUMN reason VARCHAR(255) NULL AFTER patient_address",
            'units_given' => "ALTER TABLE hospital_patient_requests ADD COLUMN units_given INT NOT NULL DEFAULT 0 AFTER units",
            'is_private' => "ALTER TABLE hospital_patient_requests ADD COLUMN is_private TINYINT(1) NOT NULL DEFAULT 0 AFTER notes",
            'confirmed_at' => "ALTER TABLE hospital_patient_requests ADD COLUMN confirmed_at TIMESTAMP NULL DEFAULT NULL AFTER status",
        ];
        foreach ($missingHprCols as $col => $ddl) {
            if (!in_array($col, $hprCols, true)) {
                $pdo->exec($ddl);
            }
        }
        $pdo->exec("ALTER TABLE hospital_patient_requests MODIFY COLUMN status ENUM('pending','approved','partial','fulfilled','declined','cancelled') NOT NULL DEFAULT 'pending'");

        $pdo->exec("UPDATE hospitals SET district='Hodan', working_hours='Open 24/7 (Blood Bank Desk: 24 Hours)', yearly_served_stats='2024: 412 | 2025: 538 | 2026: 620' WHERE name='Digfeer Hospital' AND (working_hours IS NULL OR working_hours='')");
        $pdo->exec("UPDATE hospitals SET district='Wadajir', working_hours='Daily 6:00 AM – 11:00 PM (Emergency 24/7)', yearly_served_stats='2024: 380 | 2025: 465 | 2026: 510' WHERE name='Banadir Hospital' AND (working_hours IS NULL OR working_hours='')");
        $pdo->exec("UPDATE hospitals SET district='Hamar Weyne', working_hours='Sat–Thu 7:00 AM – 9:00 PM (Emergency On-Call)', yearly_served_stats='2024: 295 | 2025: 340 | 2026: 405' WHERE name='Martiini Hospital' AND (working_hours IS NULL OR working_hours='')");

        // Auto-seed initial hospitals & accounts ONLY on a completely empty database (never overwrites existing data)
        if ((int)$pdo->query("SELECT COUNT(*) FROM hospitals")->fetchColumn() === 0) {
            $pdo->exec("INSERT IGNORE INTO hospitals(name,city,district,address,phone,email,working_hours,yearly_served_stats,issuing_methods,issuing_notes) VALUES
                ('Digfeer Hospital','Mogadishu','Hodan','Hodan District, Mogadishu','+252 61 0000001','digfeer@hospital.so','Open 24/7 (Blood Bank Desk: 24 Hours)','2024: 1,840 patients | 2025: 2,190 patients | 2026: 740+ patients','Direct Blood Bank Pickup,24/7 Emergency Issuance,Hospital-to-Hospital Transfer','Open 24/7. Laboratory crossmatching required before blood issuance.'),
                ('Banadir Hospital','Mogadishu','Wadajir','Wadajir District, Mogadishu','+252 61 0000002','banadir@hospital.so','Daily 6:00 AM – 11:00 PM (Emergency 24/7)','2024: 1,520 patients | 2025: 1,780 patients | 2026: 610+ patients','Direct Blood Bank Pickup,Family Replacement Program,Doctor Prescription Required','Bring patient request slip from attending physician.'),
                ('Martiini Hospital','Mogadishu','Hamar Weyne','Hamar Weyne District, Mogadishu','+252 61 0000003','martiini@hospital.so','Sat–Thu 7:00 AM – 9:00 PM (Emergency On-Call)','2024: 980 patients | 2025: 1,210 patients | 2026: 480+ patients','Direct Blood Bank Pickup,Scheduled Ward Delivery','Daytime & emergency blood bank desk available.')");

            $hIds = $pdo->query("SELECT id, name FROM hospitals")->fetchAll(PDO::FETCH_KEY_PAIR);
            $byName = array_flip($hIds);
            $seedStock = [
                'Digfeer Hospital' => ['O+' => 14, 'A+' => 9, 'B+' => 6, 'AB+' => 3],
                'Banadir Hospital' => ['O+' => 11, 'B+' => 7, 'A-' => 4, 'O-' => 2],
                'Martiini Hospital' => ['A+' => 8, 'O+' => 6, 'B-' => 3],
            ];
            $stIns = $pdo->prepare("INSERT IGNORE INTO hospital_blood_stock(hospital_id,blood_group,units) VALUES(?,?,?)");
            foreach ($seedStock as $hn => $groups) {
                if (!empty($byName[$hn])) {
                    foreach ($groups as $bg => $un) {
                        $stIns->execute([(int)$byName[$hn], $bg, $un]);
                    }
                }
            }
            $seedNeeds = [
                ['Digfeer Hospital', 'O-', 8, 'emergency', 'Maternity & Trauma Ward'],
                ['Digfeer Hospital', 'A-', 5, 'urgent', 'Surgical unit'],
                ['Banadir Hospital', 'AB-', 4, 'urgent', 'NICU emergency'],
                ['Banadir Hospital', 'O-', 6, 'emergency', 'Urgent reserve'],
                ['Martiini Hospital', 'B+', 5, 'routine', 'Weekly stock'],
            ];
            $needIns = $pdo->prepare("INSERT IGNORE INTO hospital_blood_needs(hospital_id,blood_group,units_needed,urgency,notes) VALUES(?,?,?,?,?)");
            foreach ($seedNeeds as $sn) {
                if (!empty($byName[$sn[0]])) {
                    $needIns->execute([(int)$byName[$sn[0]], $sn[1], $sn[2], $sn[3], $sn[4]]);
                }
            }
        }

        if ((int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn() === 0) {
            $hIds = $pdo->query("SELECT id, name FROM hospitals")->fetchAll(PDO::FETCH_KEY_PAIR);
            $byName = array_flip($hIds);
            $uIns = $pdo->prepare(
                "INSERT IGNORE INTO users(full_name,username,email,phone,password_hash,role,city,blood_group,available,gender,age,address,hospital_id)
                 VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)"
            );
            $seedUsers = [
                ['System Owner & CEO', 'owner', 'owner@hemocare.local', '+252 61 0000000', password_hash('owner1234', PASSWORD_DEFAULT), 'owner', 'Mogadishu', null, 1, null, null, 'Executive Office', null],
                ['Sacdiya Maxamed (Blood Staff)', 'staff', 'staff@hemocare.local', '+252 61 0000099', password_hash('12345678', PASSWORD_DEFAULT), 'staff', 'Mogadishu', null, 1, 'Female', null, 'Coordination Desk', null],
                ['SOMALI NATIONAL BLOOD Admin', 'admin', 'admin@hemocare.local', '+252 61 0000000', password_hash('password', PASSWORD_DEFAULT), 'admin', 'Mogadishu', null, 1, null, null, 'Head Office', null],
                ['Axmed Maxamed Cabdi', 'axmed', 'axmed@example.so', '+252 61 5551101', password_hash('12345678', PASSWORD_DEFAULT), 'donor', 'Mogadishu', 'O+', 1, 'Male', 27, 'Hodan District', null],
                ['Fartuun Xasan Cali', 'fartuun', 'fartuun@example.so', '+252 61 5552202', password_hash('12345678', PASSWORD_DEFAULT), 'donor', 'Mogadishu', 'A+', 1, 'Female', 24, 'Wadajir District', null],
                ['Cabdiraxmaan Nuur', 'cabdirahman', 'abdirahman@example.so', '+252 61 5553303', password_hash('12345678', PASSWORD_DEFAULT), 'patient', 'Mogadishu', 'O+', 0, 'Male', 35, 'Yaqshid District', null],
                ['Digfeer Hospital', 'digfeer', 'digfeer@hospital.so', '+252 61 0000001', password_hash('12345678', PASSWORD_DEFAULT), 'hospital', 'Mogadishu', null, 1, null, null, 'Hodan District, Mogadishu', $byName['Digfeer Hospital'] ?? null],
                ['Banadir Hospital', 'banadir', 'banadir@hospital.so', '+252 61 0000002', password_hash('12345678', PASSWORD_DEFAULT), 'hospital', 'Mogadishu', null, 1, null, null, 'Wadajir, Mogadishu', $byName['Banadir Hospital'] ?? null],
                ['Martiini Hospital', 'martiini', 'martiini@hospital.so', '+252 61 0000003', password_hash('12345678', PASSWORD_DEFAULT), 'hospital', 'Mogadishu', null, 1, null, null, 'Hamar Weyne, Mogadishu', $byName['Martiini Hospital'] ?? null],
            ];
            foreach ($seedUsers as $su) {
                $uIns->execute($su);
            }
            $pdo->exec("UPDATE hospitals h JOIN users u ON u.hospital_id = h.id AND u.role='hospital' SET h.owner_user_id = u.id WHERE h.owner_user_id IS NULL");

            if ((int)$pdo->query("SELECT COUNT(*) FROM user_questions")->fetchColumn() === 0) {
                $pdo->exec("INSERT INTO user_questions(sender_name,sender_email,sender_phone,category,subject,question,admin_reply,status,is_public) VALUES
                    ('Fartuun Xasan Cali','fartuun@example.so','+252 61 5552202','donation','How often can I donate blood?','I donated blood two months ago. When can I donate again?','Healthy donors typically wait 8 to 12 weeks (56–90 days) between whole blood donations, confirmed by hospital medical staff.','answered',1),
                    ('Cabdiraxmaan Nuur','abdirahman@example.so','+252 61 5553303','request','O+ blood availability','How quickly will I see a donor contact after submitting a request?',NULL,'pending',1)");
            }
            if ((int)$pdo->query("SELECT COUNT(*) FROM staff_broadcasts")->fetchColumn() === 0 && !empty($byName['Digfeer Hospital'])) {
                $digId = (int)$byName['Digfeer Hospital'];
                $pdo->prepare("INSERT INTO staff_broadcasts(hospital_id,broadcast_type,blood_group,title,message,location,reason,is_active) VALUES
                    (?, 'hospital_need', 'O-', 'Digfeer Hospital Urgently Needs O- Blood', '8 units of O- blood are needed immediately for the Maternity & Trauma Ward.', 'Hodan, Mogadishu · Digfeer Hospital', 'Maternity & Trauma Ward emergency', 1),
                    (?, 'hospital_stock', 'O+', 'Digfeer Hospital Has O+ & A+ Blood Available', '14 units of O+ and 9 units of A+ are ready for patients upon doctor prescription.', 'Hodan, Mogadishu · Digfeer Blood Bank', 'Available for patient issuance', 1)")
                    ->execute([$digId, $digId]);
            }
            if ((int)$pdo->query("SELECT COUNT(*) FROM donor_offers")->fetchColumn() === 0) {
                $pdo->exec("INSERT INTO donor_offers(donor_name,donor_phone,donor_email,blood_group,city,district,age,gender,address,notes,is_active) VALUES
                    ('Axmed Maxamed Cabdi','+252 61 5551101','axmed@example.so','O+','Mogadishu','Hodan District',27,'Male','Hodan District','Available anytime for O+ emergency blood donation.',1)");
            }
        }

        $_SESSION['schema_checked_v12'] = true;
    } catch (PDOException $e) {
        error_log('SNBDS auto-migration warning: ' . $e->getMessage());
    }
}
ensure_schema($pdo);

function is_safe_image_url(string $url): bool
{
    $url = trim($url);
    if ($url === '') {
        return false;
    }
    if (preg_match('#^assets/[a-zA-Z0-9_./-]+$#', $url)) {
        return !str_contains($url, '..');
    }
    if (preg_match('#^https?://#i', $url)) {
        return filter_var($url, FILTER_VALIDATE_URL) !== false;
    }
    return false;
}

function hospital_photo_src(?string $customUrl, string $hospitalName = 'Hospital', string $district = ''): string
{
    $url = trim((string)$customUrl);
    if (is_safe_image_url($url)) {
        return $url;
    }
    $label = substr($hospitalName, 0, 26);
    $sub = substr($district !== '' ? $district : 'Blood Bank Center', 0, 28);
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 420 210">'
        . '<defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="#10233f"/><stop offset="100%" stop-color="#1b416b"/></linearGradient></defs>'
        . '<rect width="420" height="210" rx="14" fill="url(#g)"/>'
        . '<rect x="145" y="42" width="130" height="106" rx="10" fill="#ffffff" opacity="0.96"/>'
        . '<rect x="198" y="56" width="24" height="58" rx="4" fill="#d72f49"/>'
        . '<rect x="181" y="73" width="58" height="24" rx="4" fill="#d72f49"/>'
        . '<rect x="165" y="122" width="20" height="14" rx="2" fill="#dce8f7"/>'
        . '<rect x="198" y="122" width="24" height="26" rx="2" fill="#10233f"/>'
        . '<rect x="235" y="122" width="20" height="14" rx="2" fill="#dce8f7"/>'
        . '<text x="210" y="176" text-anchor="middle" fill="#ffffff" font-family="Arial,sans-serif" font-size="16" font-weight="bold">' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</text>'
        . '<text x="210" y="196" text-anchor="middle" fill="#dce8f7" font-family="Arial,sans-serif" font-size="11">' . htmlspecialchars($sub, ENT_QUOTES, 'UTF-8') . '</text>'
        . '</svg>';
    return 'data:image/svg+xml;utf8,' . rawurlencode($svg);
}

function h($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function lang(): string
{
    return ($_SESSION['lang'] ?? 'en') === 'so' ? 'so' : 'en';
}

function t(string $en, string $so): string
{
    return lang() === 'so' ? $so : $en;
}

function blood_groups(): array
{
    return ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];
}

function hospital_issuing_options(): array
{
    return [
        'Direct Blood Bank Pickup' => t('Direct Blood Bank Pickup', 'Qaadasho Toos ah Bangiga Dhiigga'),
        '24/7 Emergency Issuance' => t('24/7 Emergency Issuance', 'Bixinta Degdegga ah 24/7'),
        'Doctor Prescription Required' => t('Doctor Prescription Required', 'Warqad Dhakhtar oo Loo Baahan Yahay'),
        'Family Replacement Program' => t('Family Replacement Program', 'Beddelaad Qoys / Deeq-celin'),
        'Hospital-to-Hospital Transfer' => t('Hospital-to-Hospital Transfer', 'U Gudbin Isbitaal ilaa Isbitaal'),
        'Scheduled Ward Delivery' => t('Scheduled Ward Delivery', 'Gaarsiin Qolalka Bukaanka'),
    ];
}

function question_categories(): array
{
    return [
        'general' => t('General Question', 'Su\'aal Guud'),
        'donation' => t('Blood Donation & Eligibility', 'Dhiig-bixinta & Shuruudaha'),
        'request' => t('Blood Request Support', 'Taageerada Codsiga Dhiigga'),
        'hospital' => t('Hospital Blood Banks', 'Bangiyada Dhiigga Isbitaalada'),
        'account' => t('Account & Registration', 'Akoonka & Diiwaangelinta'),
    ];
}

function category_label(string $cat): string
{
    $cats = question_categories();
    return $cats[$cat] ?? $cat;
}

function logged_in(): bool
{
    return !empty($_SESSION['user_id']);
}

function is_owner(): bool
{
    return ($_SESSION['role'] ?? '') === 'owner';
}

function is_admin_or_owner(): bool
{
    return in_array($_SESSION['role'] ?? '', ['admin', 'owner'], true);
}

function is_staff_or_above(): bool
{
    return in_array($_SESSION['role'] ?? '', ['staff', 'admin', 'owner'], true);
}

function require_login(): void
{
    if (!logged_in()) {
        header('Location: login.php');
        exit;
    }
}

function require_role($r): void
{
    require_login();
    $allowed = is_array($r) ? $r : [$r];
    if (in_array('admin', $allowed, true) && !in_array('owner', $allowed, true)) {
        $allowed[] = 'owner';
    }
    if (!in_array($_SESSION['role'] ?? '', $allowed, true)) {
        http_response_code(403);
        exit('Access denied');
    }
}

function csrf(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function check_csrf(): void
{
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(400);
        exit('Invalid form token');
    }
}

function form_nonce(): string
{
    $token = bin2hex(random_bytes(16));
    $_SESSION['form_nonces'] = $_SESSION['form_nonces'] ?? [];
    if (count($_SESSION['form_nonces']) > 40) {
        $_SESSION['form_nonces'] = array_slice($_SESSION['form_nonces'], -20, null, true);
    }
    $_SESSION['form_nonces'][$token] = time();
    return $token;
}

function consume_form_nonce(?string $token): bool
{
    $token = (string)$token;
    if ($token === '' || empty($_SESSION['form_nonces'][$token])) {
        return false;
    }
    unset($_SESSION['form_nonces'][$token]);
    return true;
}

function flash($k, $v = null)
{
    if ($v !== null) {
        $_SESSION['flash'][$k] = $v;
        return null;
    }
    $x = $_SESSION['flash'][$k] ?? null;
    unset($_SESSION['flash'][$k]);
    return $x;
}

function go(string $url): void
{
    header("Location: $url");
    exit;
}

function me(PDO $pdo): ?array
{
    if (!logged_in()) {
        return null;
    }
    $s = $pdo->prepare('SELECT * FROM users WHERE id=?');
    $s->execute([$_SESSION['user_id']]);
    $row = $s->fetch() ?: null;
    if ($row) {
        $_SESSION['role'] = $row['role'];
    }
    return $row;
}

function status_text(string $s): string
{
    $m = [
        'pending' => t('Pending', 'Sugaya'),
        'accepted' => t('Accepted', 'La aqbalay'),
        'approved' => t('Approved', 'La oggolaaday'),
        'partial' => t('Partially Issued', 'Qayb La Siiyey'),
        'confirmed' => t('Confirmed', 'La xaqiijiyey'),
        'fulfilled' => t('Fulfilled', 'La bixiyey'),
        'declined' => t('Declined', 'La diiday'),
        'completed' => t('Completed', 'Dhammaystiran'),
        'cancelled' => t('Cancelled', 'La joojiyey'),
        'answered' => t('Answered', 'La jawaabay'),
    ];
    return $m[$s] ?? $s;
}

function urgency_text(string $u): string
{
    $m = [
        'routine' => t('Routine', 'Caadi'),
        'urgent' => t('Urgent', 'Degdeg ah'),
        'emergency' => t('Emergency', 'Xaalad Degdeg ah'),
    ];
    return $m[$u] ?? $u;
}

function get_site_setting(PDO $pdo, string $key, string $default = ''): string
{
    try {
        $stmt = $pdo->prepare('SELECT setting_value FROM site_settings WHERE setting_key=?');
        $stmt->execute([$key]);
        $val = $stmt->fetchColumn();
        return $val !== false && $val !== null ? (string)$val : $default;
    } catch (PDOException $e) {
        return $default;
    }
}

function set_site_setting(PDO $pdo, string $key, ?string $val): void
{
    if ($val === null || trim($val) === '') {
        $pdo->prepare('DELETE FROM site_settings WHERE setting_key=?')->execute([$key]);
        return;
    }
    $pdo->prepare(
        'INSERT INTO site_settings(setting_key, setting_value) VALUES(?,?)
         ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)'
    )->execute([$key, trim($val)]);
}

function log_activity(PDO $pdo, ?int $actorId, string $actorRole, string $actionType, ?string $targetType, ?int $targetId, string $details): void
{
    try {
        $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
        $pdo->prepare(
            'INSERT INTO activity_logs(actor_user_id, actor_role, action_type, target_type, target_id, details, ip_address) VALUES(?,?,?,?,?,?,?)'
        )->execute([$actorId, $actorRole, $actionType, $targetType, $targetId, substr($details, 0, 250), $ip !== '' ? $ip : null]);
    } catch (PDOException $e) {
        error_log('SNBDS activity_log error: ' . $e->getMessage());
    }
}

/**
 * Atomically add units to hospital blood stock using row-level locking and ledger history.
 */
function tx_hospital_add_stock(PDO $pdo, int $hid, string $bg, int $addUnits, int $actorId, string $actorRole, string $notes = ''): array
{
    if (!in_array($bg, blood_groups(), true) || $addUnits < 1 || $addUnits > 100000) {
        return ['ok' => false, 'msg' => t('Please enter a valid blood group and positive unit count.', 'Fadlan geli nooca dhiigga iyo tiro sax ah oo lagu darayo.')];
    }
    try {
        $pdo->beginTransaction();
        $pdo->prepare('INSERT IGNORE INTO hospital_blood_stock(hospital_id,blood_group,units,updated_at) VALUES(?,?,0,NOW())')->execute([$hid, $bg]);
        $lock = $pdo->prepare('SELECT units FROM hospital_blood_stock WHERE hospital_id=? AND blood_group=? FOR UPDATE');
        $lock->execute([$hid, $bg]);
        $cur = (int)$lock->fetchColumn();
        $newBal = $cur + $addUnits;
        $pdo->prepare('UPDATE hospital_blood_stock SET units=?, updated_at=NOW() WHERE hospital_id=? AND blood_group=?')->execute([$newBal, $hid, $bg]);
        $pdo->prepare(
            "INSERT INTO blood_stock_transactions(hospital_id,blood_group,change_units,balance_after,tx_type,performed_by,notes) VALUES(?,?,?,?,'add_stock',?,?)"
        )->execute([$hid, $bg, $addUnits, $newBal, $actorId ?: null, $notes !== '' ? $notes : t('Added received units to stock', 'Cutubyo cusub oo lagu daray keydka')]);
        $pdo->commit();
        log_activity($pdo, $actorId ?: null, $actorRole, 'stock_add', 'hospital', $hid, "+$addUnits $bg units added (balance: $newBal)");
        return ['ok' => true, 'msg' => t("Added +$addUnits unit(s) of $bg to existing stock (Total: $newBal).", "Waxaa lagu daray +$addUnits cutub ($bg) keydkii hore (Wadarta: $newBal).")];
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('tx_hospital_add_stock error: ' . $e->getMessage());
        return ['ok' => false, 'msg' => t('Database error while updating blood stock.', 'Khalad database ayaa ka dhacay cusbooneysiinta keydka.')];
    }
}

/**
 * Atomically set exact total stock units (>= 0) with row-level locking and ledger audit.
 */
function tx_hospital_set_stock(PDO $pdo, int $hid, string $bg, int $exactUnits, int $actorId, string $actorRole, string $notes = ''): array
{
    if (!in_array($bg, blood_groups(), true) || $exactUnits < 0 || $exactUnits > 100000) {
        return ['ok' => false, 'msg' => t('Stock units must be zero or positive.', 'Tirada keydku ma noqon karto wax ka yar eber.')];
    }
    try {
        $pdo->beginTransaction();
        $pdo->prepare('INSERT IGNORE INTO hospital_blood_stock(hospital_id,blood_group,units,updated_at) VALUES(?,?,0,NOW())')->execute([$hid, $bg]);
        $lock = $pdo->prepare('SELECT units FROM hospital_blood_stock WHERE hospital_id=? AND blood_group=? FOR UPDATE');
        $lock->execute([$hid, $bg]);
        $cur = (int)$lock->fetchColumn();
        $delta = $exactUnits - $cur;
        if ($delta === 0) {
            $pdo->rollBack();
            return ['ok' => true, 'msg' => t("Stock for $bg is already $exactUnits unit(s).", "Keydka $bg horay ayuu u ahaa $exactUnits cutub.")];
        }
        $pdo->prepare('UPDATE hospital_blood_stock SET units=?, updated_at=NOW() WHERE hospital_id=? AND blood_group=?')->execute([$exactUnits, $hid, $bg]);
        $pdo->prepare(
            "INSERT INTO blood_stock_transactions(hospital_id,blood_group,change_units,balance_after,tx_type,performed_by,notes) VALUES(?,?,?,?,'set_stock',?,?)"
        )->execute([$hid, $bg, $delta, $exactUnits, $actorId ?: null, $notes !== '' ? $notes : t('Manual stock count adjustment', 'Saxidda tirada guud ee keydka')]);
        $pdo->commit();
        log_activity($pdo, $actorId ?: null, $actorRole, 'stock_set', 'hospital', $hid, "Set $bg stock from $cur to $exactUnits");
        return ['ok' => true, 'msg' => t("Updated $bg blood stock total to $exactUnits unit(s).", "Tirada keydka $bg waxaa laga dhigay $exactUnits cutub.")];
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('tx_hospital_set_stock error: ' . $e->getMessage());
        return ['ok' => false, 'msg' => t('Database error while setting stock total.', 'Khalad database ayaa ka dhacay dejinta keydka.')];
    }
}

/**
 * Atomically updates a hospital donation status; prevents crediting the same donation to stock more than once.
 */
function tx_hospital_update_donation(PDO $pdo, int $hid, int $donationId, string $newStatus, int $actorId, string $actorRole): array
{
    if (!in_array($newStatus, ['pending', 'confirmed', 'completed', 'cancelled'], true)) {
        return ['ok' => false, 'msg' => t('Invalid donation status.', 'Xaaladda la doortay sax ma aha.')];
    }
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('SELECT * FROM hospital_donations WHERE id=? AND hospital_id=? FOR UPDATE');
        $stmt->execute([$donationId, $hid]);
        $don = $stmt->fetch();
        if (!$don) {
            $pdo->rollBack();
            return ['ok' => false, 'msg' => t('Donation record not found.', 'Ballanta dhiig-dhigista lama helin.')];
        }
        $curStatus = $don['status'];
        if ($curStatus === 'completed' && $newStatus !== 'completed') {
            $pdo->rollBack();
            return ['ok' => false, 'msg' => t('Completed donations already added to stock cannot be reverted.', 'Dhiig-dhigis hore loo dhammaystiray laguna daray keydka dib looma celin karo.')];
        }
        if ($curStatus === 'cancelled' && $newStatus !== 'cancelled') {
            $pdo->rollBack();
            return ['ok' => false, 'msg' => t('Cancelled donations cannot be reopened.', 'Ballan la joojiyey dib looma furi karo.')];
        }
        if ($curStatus === $newStatus) {
            $pdo->rollBack();
            return ['ok' => true, 'msg' => t('Donation status unchanged.', 'Xaaladdu isma beddelin.')];
        }

        if ($newStatus === 'completed') {
            if ((int)$don['stock_credited'] === 1) {
                $pdo->prepare("UPDATE hospital_donations SET status='completed' WHERE id=?")->execute([$donationId]);
                $pdo->commit();
                return ['ok' => true, 'msg' => t('Donation already credited to stock earlier (duplicate credit blocked).', 'Dhiig-dhigistan horay ayaa loogu daray keydka (ku-celcelin waa la diiday).')];
            }
            $bg = $don['blood_group'];
            $units = max(1, (int)$don['units']);
            $pdo->prepare('INSERT IGNORE INTO hospital_blood_stock(hospital_id,blood_group,units,updated_at) VALUES(?,?,0,NOW())')->execute([$hid, $bg]);
            $sLock = $pdo->prepare('SELECT units FROM hospital_blood_stock WHERE hospital_id=? AND blood_group=? FOR UPDATE');
            $sLock->execute([$hid, $bg]);
            $curStock = (int)$sLock->fetchColumn();
            $newStock = $curStock + $units;

            $pdo->prepare('UPDATE hospital_blood_stock SET units=?, updated_at=NOW() WHERE hospital_id=? AND blood_group=?')->execute([$newStock, $hid, $bg]);
            $pdo->prepare("UPDATE hospital_donations SET status='completed', stock_credited=1, completed_at=NOW() WHERE id=? AND stock_credited=0")->execute([$donationId]);
            $pdo->prepare(
                "INSERT INTO blood_stock_transactions(hospital_id,blood_group,change_units,balance_after,tx_type,donation_credit_id,reference_type,reference_id,performed_by,notes)
                 VALUES(?,?,?,?,'donation_completed',?,'donation',?,?,?)"
            )->execute([$hid, $bg, $units, $newStock, $donationId, $donationId, $actorId ?: null, 'Donor: ' . $don['donor_name']]);
            $pdo->commit();
            log_activity($pdo, $actorId ?: null, $actorRole, 'donation_completed', 'hospital_donation', $donationId, "Completed deposit #$donationId (+$units $bg) for hospital #$hid");
            return ['ok' => true, 'msg' => t("Donation completed and +$units unit(s) ($bg) added to your blood stock!", "Dhiig-dhigista waa la dhammaystiray, +$units cutub ($bg) ayaana lagu daray keydkaaga!")];
        }

        $pdo->prepare('UPDATE hospital_donations SET status=? WHERE id=?')->execute([$newStatus, $donationId]);
        $pdo->commit();
        log_activity($pdo, $actorId ?: null, $actorRole, 'donation_status', 'hospital_donation', $donationId, "Donation #$donationId marked $newStatus");
        return ['ok' => true, 'msg' => t('Donation status updated.', 'Xaaladda dhiig-dhigista waa la cusbooneysiiyey.')];
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('tx_hospital_update_donation error: ' . $e->getMessage());
        return ['ok' => false, 'msg' => t('Database error updating donation status.', 'Khalad database ayaa dhacay.')];
    }
}

/**
 * Atomically issues requested blood units (supports partial and full issuance),
 * automatically deducts stock with row-level lock, and blocks repeated/excess deductions.
 */
function tx_hospital_issue_order(PDO $pdo, int $hid, int $orderId, int $newUnitsGiven, int $actorId, string $actorRole): array
{
    if ($newUnitsGiven < 1) {
        return ['ok' => false, 'msg' => t('Please enter at least 1 unit to issue.', 'Fadlan geli ugu yaraan 1 cutub oo la bixinayo.')];
    }
    try {
        $pdo->beginTransaction();
        $oStmt = $pdo->prepare('SELECT * FROM hospital_patient_requests WHERE id=? AND hospital_id=? FOR UPDATE');
        $oStmt->execute([$orderId, $hid]);
        $order = $oStmt->fetch();
        if (!$order) {
            $pdo->rollBack();
            return ['ok' => false, 'msg' => t('Patient blood order not found.', 'Dalabka bukaanka lama helin.')];
        }
        if (in_array($order['status'], ['declined', 'cancelled'], true)) {
            $pdo->rollBack();
            return ['ok' => false, 'msg' => t('Cannot issue blood on a declined or cancelled order.', 'Dalab la diiday ama la joojiyey dhiig laguma bixin karo.')];
        }
        $requested = (int)$order['units'];
        if ($newUnitsGiven > $requested) {
            $pdo->rollBack();
            return ['ok' => false, 'msg' => t(
                "Cannot supply more than requested! Only $requested unit(s) were requested.",
                "Inta la codsaday ($requested cutub) in ka badan lama bixin karo!"
            )];
        }

        $prevGiven = (int)$order['units_given'];
        $delta = $newUnitsGiven - $prevGiven;
        if ($delta === 0) {
            $pdo->rollBack();
            return ['ok' => true, 'msg' => t('Issued unit count is unchanged (duplicate deduction prevented).', 'Tirada dhiigga la siiyey isma beddelin (jarid labaad waa laga hortagay).')];
        }

        $bg = $order['blood_group'];
        $pdo->prepare('INSERT IGNORE INTO hospital_blood_stock(hospital_id,blood_group,units,updated_at) VALUES(?,?,0,NOW())')->execute([$hid, $bg]);
        $sLock = $pdo->prepare('SELECT units FROM hospital_blood_stock WHERE hospital_id=? AND blood_group=? FOR UPDATE');
        $sLock->execute([$hid, $bg]);
        $availStock = (int)$sLock->fetchColumn();

        if ($delta > 0 && $availStock < $delta) {
            $pdo->rollBack();
            return ['ok' => false, 'msg' => t(
                "Insufficient stock of $bg! Need $delta more unit(s), only $availStock available.",
                "Keydka dhiigga ($bg) kuma filna! Waxaad u baahan tahay $delta cutub oo dheeraad ah, waxaana yaalla $availStock oo keliya."
            )];
        }

        $newStock = $availStock - $delta;
        if ($newStock < 0) {
            $pdo->rollBack();
            return ['ok' => false, 'msg' => t('Operation blocked: stock cannot become negative.', 'Keydku eber kama yaraan karo.')];
        }

        $nextStatus = ($newUnitsGiven >= $requested) ? 'fulfilled' : 'partial';
        $txType = ($prevGiven === 0) ? 'order_issued' : 'order_adjustment';

        $pdo->prepare('UPDATE hospital_blood_stock SET units=?, updated_at=NOW() WHERE hospital_id=? AND blood_group=?')->execute([$newStock, $hid, $bg]);
        $pdo->prepare('UPDATE hospital_patient_requests SET status=?, units_given=?, confirmed_at=COALESCE(confirmed_at, NOW()) WHERE id=?')->execute([$nextStatus, $newUnitsGiven, $orderId]);
        $pdo->prepare(
            'INSERT INTO blood_stock_transactions(hospital_id,blood_group,change_units,balance_after,tx_type,reference_type,reference_id,performed_by,notes) VALUES(?,?,?,?,?,?,?,?,?)'
        )->execute([
            $hid,
            $bg,
            -$delta,
            $newStock,
            $txType,
            'patient_order',
            $orderId,
            $actorId ?: null,
            'Issued to ' . $order['patient_name'] . " ($newUnitsGiven/$requested units)"
        ]);
        $pdo->commit();
        log_activity($pdo, $actorId ?: null, $actorRole, 'order_issued', 'hospital_patient_request', $orderId, "Order #$orderId: $newUnitsGiven/$requested $bg ($nextStatus), stock $newStock");
        return ['ok' => true, 'msg' => t(
            "Confirmed ($nextStatus): $newUnitsGiven / $requested unit(s) of $bg supplied. Remaining stock: $newStock.",
            "La xaqiijiyey: $newUnitsGiven / $requested cutub ($bg) ayaa la siiyey bukaanka. Keydka hadhay: $newStock."
        )];
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('tx_hospital_issue_order error: ' . $e->getMessage());
        return ['ok' => false, 'msg' => t('Database error while confirming blood issuance.', 'Khalad database ayaa ka dhacay xaqiijinta bixinta.')];
    }
}

function render_pagination(int $page, int $totalPages, string $baseUrl, array $queryParams = []): string
{
    if ($totalPages <= 1) {
        return '';
    }
    $html = '<div class="pagination">';
    $prev = max(1, $page - 1);
    $next = min($totalPages, $page + 1);
    if ($page > 1) {
        $html .= '<a class="btn sm light" href="' . h($baseUrl . '?' . http_build_query(array_merge($queryParams, ['page' => $prev]))) . '">← ' . h(t('Prev', 'Hore')) . '</a>';
    }
    $html .= '<span class="note">' . h(t("Page $page of $totalPages", "Bogga $page / $totalPages")) . '</span>';
    if ($page < $totalPages) {
        $html .= '<a class="btn sm light" href="' . h($baseUrl . '?' . http_build_query(array_merge($queryParams, ['page' => $next]))) . '">' . h(t('Next', 'Xiga')) . ' →</a>';
    }
    $html .= '</div>';
    return $html;
}

function app_base_url(): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ((int)($_SERVER['SERVER_PORT'] ?? 80) === 443);
    $scheme = $https ? 'https' : 'http';
    $rawHost = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
    $host = preg_match('/^[a-zA-Z0-9.-]+(:\d{1,5})?$/', $rawHost) ? $rawHost : 'localhost';
    $dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
    $dir = rtrim($dir, '/');
    return $scheme . '://' . $host . ($dir !== '' ? $dir : '');
}

function gmail_smtp_is_configured(PDO $pdo): bool
{
    $user = trim((string)(getenv('SNBDS_GMAIL_USER') ?: get_site_setting($pdo, 'smtp_gmail_user')));
    $pass = preg_replace('/\s+/', '', (string)(getenv('SNBDS_GMAIL_APP_PASS') ?: get_site_setting($pdo, 'smtp_gmail_app_pass')));
    return filter_var($user, FILTER_VALIDATE_EMAIL) !== false && $pass !== '';
}

function smtp_read_line($fp): string
{
    $resp = '';
    while (($line = fgets($fp, 512)) !== false) {
        $resp .= $line;
        if (strlen($line) < 4 || substr($line, 3, 1) === ' ') {
            break;
        }
    }
    return $resp;
}

function smtp_expect($fp, array $codes): array
{
    $resp = smtp_read_line($fp);
    $code = (int)substr($resp, 0, 3);
    return ['ok' => in_array($code, $codes, true), 'code' => $code, 'resp' => trim($resp)];
}

/**
 * Send UTF-8 HTML+Text email through Gmail SMTP (TLS 587 with SSL 465 fallback) using pure PHP sockets.
 */
function send_gmail_smtp(PDO $pdo, string $toEmail, string $subject, string $bodyHtml, string $bodyText = ''): array
{
    $gmailUser = strtolower(trim((string)(getenv('SNBDS_GMAIL_USER') ?: get_site_setting($pdo, 'smtp_gmail_user'))));
    $appPass = preg_replace('/\s+/', '', (string)(getenv('SNBDS_GMAIL_APP_PASS') ?: get_site_setting($pdo, 'smtp_gmail_app_pass')));
    $toEmail = trim(preg_replace('/[\r\n]+/', '', $toEmail));
    $subjectClean = trim(preg_replace('/[\r\n]+/', ' ', $subject));

    if (!filter_var($gmailUser, FILTER_VALIDATE_EMAIL) || $appPass === '') {
        return [
            'ok' => false,
            'reason' => 'not_configured',
            'msg' => t(
                'Gmail SMTP is not configured yet. Owner must set Gmail + 16-character Google App Password in Owner Settings.',
                'Gmail SMTP weli lama habeynin. Owner-ku waa inuu Gmail-ka iyo Google App Password (16 xaraf) ku keydiyaa Settings-ka Owner-ka.'
            )
        ];
    }
    if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'reason' => 'invalid_recipient', 'msg' => t('Invalid recipient email address.', 'Email-ka la dirayo sax ma aha.')];
    }

    $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'allow_self_signed' => false]]);
    $errno = 0;
    $errstr = '';
    $fp = @stream_socket_client('tcp://smtp.gmail.com:587', $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
    $usedStartTls = true;
    if (!$fp) {
        $fp = @stream_socket_client('ssl://smtp.gmail.com:465', $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
        $usedStartTls = false;
    }
    if (!$fp) {
        error_log("SNBDS Gmail SMTP connect failed ($errno): $errstr");
        return ['ok' => false, 'reason' => 'connect_failed', 'msg' => t('Could not connect to smtp.gmail.com. Check internet or firewall.', 'Laguma xirmi karin smtp.gmail.com. Hubi internet-ka ama firewall-ka.')];
    }
    stream_set_timeout($fp, 15);

    $fail = static function ($sock, string $errMsg): array {
        if (is_resource($sock)) {
            @fwrite($sock, "QUIT\r\n");
            @fclose($sock);
        }
        error_log('SNBDS Gmail SMTP error: ' . $errMsg);
        return ['ok' => false, 'reason' => 'smtp_error', 'msg' => $errMsg];
    };

    $r = smtp_expect($fp, [220]);
    if (!$r['ok']) {
        return $fail($fp, 'SMTP greeting failed: ' . $r['resp']);
    }

    $ehloHost = 'localhost';
    fwrite($fp, "EHLO $ehloHost\r\n");
    $r = smtp_expect($fp, [250]);
    if (!$r['ok']) {
        return $fail($fp, 'EHLO failed: ' . $r['resp']);
    }

    if ($usedStartTls) {
        fwrite($fp, "STARTTLS\r\n");
        $r = smtp_expect($fp, [220]);
        if (!$r['ok']) {
            return $fail($fp, 'STARTTLS failed: ' . $r['resp']);
        }
        $cryptoMethod = STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT;
        if (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT')) {
            $cryptoMethod |= STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT;
        }
        if (!@stream_socket_enable_crypto($fp, true, $cryptoMethod)) {
            return $fail($fp, 'TLS encryption handshake failed with smtp.gmail.com.');
        }
        fwrite($fp, "EHLO $ehloHost\r\n");
        $r = smtp_expect($fp, [250]);
        if (!$r['ok']) {
            return $fail($fp, 'EHLO after TLS failed: ' . $r['resp']);
        }
    }

    fwrite($fp, "AUTH LOGIN\r\n");
    if (!smtp_expect($fp, [334])['ok']) {
        return $fail($fp, 'SMTP AUTH LOGIN rejected.');
    }
    fwrite($fp, base64_encode($gmailUser) . "\r\n");
    if (!smtp_expect($fp, [334])['ok']) {
        return $fail($fp, 'SMTP username rejected.');
    }
    fwrite($fp, base64_encode($appPass) . "\r\n");
    $authResp = smtp_expect($fp, [235]);
    if (!$authResp['ok']) {
        return $fail($fp, t('Gmail rejected the username or App Password. Verify 2-Step Verification App Password in Owner Settings.', 'Gmail-ka wuu diiday username-ka ama App Password-ka. Hubi 16-xaraf Google App Password-ka.'));
    }

    fwrite($fp, "MAIL FROM:<$gmailUser>\r\n");
    $r = smtp_expect($fp, [250]);
    if (!$r['ok']) {
        return $fail($fp, 'MAIL FROM failed: ' . $r['resp']);
    }

    fwrite($fp, "RCPT TO:<$toEmail>\r\n");
    $r = smtp_expect($fp, [250, 251]);
    if (!$r['ok']) {
        return $fail($fp, 'RCPT TO failed: ' . $r['resp']);
    }

    fwrite($fp, "DATA\r\n");
    $r = smtp_expect($fp, [354]);
    if (!$r['ok']) {
        return $fail($fp, 'DATA command failed: ' . $r['resp']);
    }

    if ($bodyText === '') {
        $bodyText = trim(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>', '</div>'], "\n", $bodyHtml)));
    }
    $boundary = 'b_' . bin2hex(random_bytes(12));
    $msgId = '<' . bin2hex(random_bytes(12)) . '@snbds.local>';
    $headers = [
        'Date: ' . date('r'),
        'Message-ID: ' . $msgId,
        'From: Somali National Blood System <' . $gmailUser . '>',
        'To: <' . $toEmail . '>',
        'Subject: =?UTF-8?B?' . base64_encode($subjectClean) . '?=',
        'MIME-Version: 1.0',
        'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
    ];
    $mimeBody = "--$boundary\r\n"
        . "Content-Type: text/plain; charset=UTF-8\r\n"
        . "Content-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($bodyText)) . "\r\n"
        . "--$boundary\r\n"
        . "Content-Type: text/html; charset=UTF-8\r\n"
        . "Content-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($bodyHtml)) . "\r\n"
        . "--$boundary--\r\n";

    $rawMsg = implode("\r\n", $headers) . "\r\n\r\n" . $mimeBody;
    // Dot-stuffing per RFC 5321
    $rawMsg = preg_replace('/^\./m', '..', str_replace(["\r\n", "\r"], "\n", $rawMsg));
    $rawMsg = str_replace("\n", "\r\n", $rawMsg);

    fwrite($fp, $rawMsg . "\r\n.\r\n");
    $r = smtp_expect($fp, [250]);
    if (!$r['ok']) {
        return $fail($fp, 'Message rejected: ' . $r['resp']);
    }

    fwrite($fp, "QUIT\r\n");
    @fclose($fp);
    return ['ok' => true, 'reason' => 'sent', 'msg' => t('Email sent to Gmail successfully.', 'Email-ka waxaa si guul ah loogu diray Gmail-ka.')];
}

/**
 * Create a single-use 20-minute password reset token + 6-digit code and deliver ONLY to the account's registered Gmail/email.
 */
function request_gmail_password_reset(PDO $pdo, string $identifier): array
{
    $identifier = strtolower(trim($identifier));
    if ($identifier === '') {
        return ['ok' => false, 'reason' => 'empty', 'msg' => t('Please enter your Gmail, email, or username.', 'Fadlan geli Gmail-kaaga, email-kaaga, ama username-kaaga.')];
    }
    if (!gmail_smtp_is_configured($pdo)) {
        return [
            'ok' => false,
            'reason' => 'not_configured',
            'msg' => t(
                'Gmail SMTP delivery is not configured yet. Please sign in as Owner to configure Gmail + 16-character Google App Password under Owner Settings (or reset via phpMyAdmin if locked out).',
                'Adeegga dirista Gmail SMTP weli lama habeynin. Fadlan Owner-ku ha ku daro Gmail iyo 16-xaraf Google App Password gudaha Owner Settings (ama phpMyAdmin isticmaal haddii aad xirmantahay).'
            )
        ];
    }

    $st = $pdo->prepare('SELECT id, full_name, username, email, role FROM users WHERE LOWER(username)=? OR LOWER(email)=? LIMIT 1');
    $st->execute([$identifier, $identifier]);
    $target = $st->fetch();

    if (!$target || !filter_var($target['email'], FILTER_VALIDATE_EMAIL)) {
        return ['ok' => true, 'sent' => true];
    }

    $uid = (int)$target['id'];
    $targetEmail = strtolower(trim((string)$target['email']));
    $rawToken = bin2hex(random_bytes(32));
    $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $tokenHash = hash('sha256', $rawToken);
    $codeHash = hash('sha256', $code);

    $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL')->execute([$uid]);
    $pdo->prepare(
        'INSERT INTO password_resets(user_id, email, token_hash, code_hash, expires_at) VALUES(?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL 20 MINUTE))'
    )->execute([$uid, $targetEmail, $tokenHash, $codeHash]);

    $resetUrl = app_base_url() . '/reset_password.php?token=' . urlencode($rawToken);
    $roleLabel = ucfirst((string)$target['role']);
    $subject = '[Somali National Blood System] Password Reset Code & Link';
    $html = '<div style="font-family:Arial,sans-serif;max-width:560px;margin:0 auto;padding:22px;border:1px solid #e2e8f0;border-radius:12px;background:#ffffff;color:#0f172a">'
        . '<div style="font-size:12px;font-weight:bold;letter-spacing:.08em;color:#d72f49;text-transform:uppercase">Somali National Blood Donation System</div>'
        . '<h2 style="margin:8px 0 12px;color:#10233f">Password Reset Verification</h2>'
        . '<p>Hello <strong>' . h($target['full_name']) . '</strong> (' . h($roleLabel) . '),</p>'
        . '<p>We received a request to reset your account password. Only the holder of this Gmail inbox can complete the reset.</p>'
        . '<div style="margin:18px 0;padding:14px;border-radius:10px;background:#f8fafc;border:1px solid #cbd5e1;text-align:center">'
        . '<div style="font-size:12px;color:#64748b;margin-bottom:4px">6-DIGIT VERIFICATION CODE (VALID 20 MINUTES)</div>'
        . '<div style="font-size:28px;font-weight:800;letter-spacing:6px;color:#10233f">' . h($code) . '</div>'
        . '</div>'
        . '<p style="margin:18px 0"><a href="' . h($resetUrl) . '" style="display:inline-block;padding:12px 20px;background:#d72f49;color:#ffffff;text-decoration:none;border-radius:8px;font-weight:bold">Reset Password Now</a></p>'
        . '<p style="font-size:13px;color:#475569">Or copy this link into your browser:<br><span style="word-break:break-all;color:#1d4ed8">' . h($resetUrl) . '</span></p>'
        . '<p style="font-size:12px;color:#64748b;margin-top:18px">If you did not request this password reset, you can safely ignore this email. Your password will remain unchanged.</p>'
        . '</div>';

    $sendRes = send_gmail_smtp($pdo, $targetEmail, $subject, $html);
    if ($sendRes['ok']) {
        log_activity($pdo, $uid, (string)$target['role'], 'password_reset_requested', 'user', $uid, 'Password reset email sent to registered email');
        return ['ok' => true, 'sent' => true];
    }

    $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE token_hash = ?')->execute([$tokenHash]);
    log_activity($pdo, $uid, (string)$target['role'], 'password_reset_smtp_failed', 'user', $uid, substr($sendRes['msg'], 0, 200));
    return ['ok' => false, 'reason' => $sendRes['reason'] ?? 'smtp_error', 'msg' => $sendRes['msg']];
}

/**
 * Verify a single-use token or (email + 6-digit code) and atomically update the user's password_hash.
 */
function complete_gmail_password_reset(PDO $pdo, string $token, string $email, string $code, string $newPw): array
{
    $token = trim($token);
    $email = strtolower(trim($email));
    $code = preg_replace('/\D+/', '', $code);
    if (strlen($newPw) < 8) {
        return ['ok' => false, 'msg' => t('New password must be at least 8 characters.', 'Password-ka cusub waa inuu ahaadaa ugu yaraan 8 xaraf.')];
    }
    try {
        $pdo->beginTransaction();
        $resetRow = null;
        if ($token !== '') {
            $tHash = hash('sha256', $token);
            $lk = $pdo->prepare('SELECT id, user_id, email, expires_at, used_at FROM password_resets WHERE token_hash=? LIMIT 1 FOR UPDATE');
            $lk->execute([$tHash]);
            $resetRow = $lk->fetch();
        } elseif (filter_var($email, FILTER_VALIDATE_EMAIL) && strlen($code) === 6) {
            $cHash = hash('sha256', $code);
            $lk = $pdo->prepare('SELECT id, user_id, email, expires_at, used_at FROM password_resets WHERE LOWER(email)=? AND code_hash=? AND used_at IS NULL ORDER BY id DESC LIMIT 1 FOR UPDATE');
            $lk->execute([$email, $cHash]);
            $resetRow = $lk->fetch();
        }

        if (!$resetRow || $resetRow['used_at'] !== null || strtotime((string)$resetRow['expires_at']) <= time()) {
            $pdo->rollBack();
            return ['ok' => false, 'msg' => t(
                'Invalid or expired reset link / 6-digit code. Please request a new reset email.',
                'Link-ga ama koodhka 6-da lambar waa khalad ama waqtigiisii wuu dhacay. Fadlan mid cusub dalbo.'
            )];
        }

        $uid = (int)$resetRow['user_id'];
        $pdo->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([password_hash($newPw, PASSWORD_DEFAULT), $uid]);
        $pdo->prepare('UPDATE password_resets SET used_at=NOW() WHERE user_id=? AND used_at IS NULL')->execute([$uid]);
        $pdo->commit();
        log_activity($pdo, $uid, 'user', 'password_reset_completed', 'user', $uid, 'Password updated via Gmail verification reset');
        return ['ok' => true, 'email' => (string)$resetRow['email'], 'msg' => t('Your password has been updated! Sign in with your new password.', 'Password-kaaga si guul ah ayaa loo beddelay! Hadda ku soo gal password-kaaga cusub.')];
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('complete_gmail_password_reset error: ' . $e->getMessage());
        return ['ok' => false, 'msg' => t('Database error while updating password.', 'Khalad database ayaa ka dhacay beddelidda password-ka.')];
    }
}
