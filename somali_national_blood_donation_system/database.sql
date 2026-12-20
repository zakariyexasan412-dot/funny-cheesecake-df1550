CREATE DATABASE IF NOT EXISTS somali_blood_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE somali_blood_db;

CREATE TABLE IF NOT EXISTS hospitals(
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS users(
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS blood_requests(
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hospital_blood_stock(
 id INT AUTO_INCREMENT PRIMARY KEY,
 hospital_id INT NOT NULL,
 blood_group ENUM('A+','A-','B+','B-','AB+','AB-','O+','O-') NOT NULL,
 units INT NOT NULL DEFAULT 0,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY one_group_per_hospital(hospital_id,blood_group),
 FOREIGN KEY(hospital_id) REFERENCES hospitals(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hospital_blood_needs(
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hospital_donations(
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS donor_offers(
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hospital_patient_requests(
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS blood_stock_transactions(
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS activity_logs(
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS staff_broadcasts(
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO hospitals(name,city,district,address,phone,email,working_hours,yearly_served_stats,issuing_methods,issuing_notes) VALUES
('Digfeer Hospital','Mogadishu','Hodan','Hodan District, Mogadishu','+252 61 0000001','digfeer@hospital.so','Open 24/7 (Blood Bank Desk: 24 Hours)','2024: 412 | 2025: 538 | 2026: 620','Direct Blood Bank Pickup,24/7 Emergency Issuance,Hospital-to-Hospital Transfer','Open 24/7 with lab crossmatching required before issuance.'),
('Banadir Hospital','Mogadishu','Wadajir','Wadajir District, Mogadishu','+252 61 0000002','banadir@hospital.so','Daily 6:00 AM – 11:00 PM (Emergency 24/7)','2024: 380 | 2025: 465 | 2026: 510','Direct Blood Bank Pickup,Family Replacement Program,Doctor Prescription Required','Bring patient request slip from attending physician.'),
('Martiini Hospital','Mogadishu','Hamar Weyne','Hamar Weyne District, Mogadishu','+252 61 0000003','martiini@hospital.so','Sat–Thu 7:00 AM – 9:00 PM (Emergency On-Call)','2024: 295 | 2025: 340 | 2026: 405','Direct Blood Bank Pickup,Scheduled Ward Delivery','Daytime & emergency blood bank desk available.');

CREATE TABLE IF NOT EXISTS request_responses(
 id INT AUTO_INCREMENT PRIMARY KEY,
 request_id INT NOT NULL,
 donor_id INT NOT NULL,
 response ENUM('accepted','declined') NOT NULL,
 responded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY one_response(request_id,donor_id),
 FOREIGN KEY(request_id) REFERENCES blood_requests(id) ON DELETE CASCADE,
 FOREIGN KEY(donor_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_questions(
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS site_settings(
 setting_key VARCHAR(64) PRIMARY KEY,
 setting_value MEDIUMTEXT NULL,
 updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS password_resets(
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
