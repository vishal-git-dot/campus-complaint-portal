CREATE DATABASE IF NOT EXISTS campus_complaint_portal CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE campus_complaint_portal;

CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  password VARCHAR(255) NOT NULL,
  role ENUM('student','staff','admin') NOT NULL DEFAULT 'student',
  department VARCHAR(120) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS assets (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  asset_tag VARCHAR(60) NOT NULL UNIQUE,
  name VARCHAR(150) NOT NULL,
  type ENUM('Projector','AC','Computer','Other') NOT NULL DEFAULT 'Other',
  location VARCHAR(190) NOT NULL,
  purchase_date DATE NULL,
  expected_life_years INT UNSIGNED NOT NULL DEFAULT 5,
  status ENUM('Active','Under Repair','Retired') NOT NULL DEFAULT 'Active',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_asset_type (type),
  INDEX idx_asset_status (status)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS facilities (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  type ENUM('Classroom','Laboratory','Library','Hostel','Canteen','Washroom','Sports','Auditorium','Parking','Other') NOT NULL DEFAULT 'Other',
  block VARCHAR(80) NOT NULL,
  location VARCHAR(190) NOT NULL,
  description TEXT NULL,
  status ENUM('Available','Under Maintenance','Closed') NOT NULL DEFAULT 'Available',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_facility_type (type),
  INDEX idx_facility_status (status)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS complaints (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  category VARCHAR(60) NOT NULL,
  location VARCHAR(190) NOT NULL,
  description TEXT NOT NULL,
  image VARCHAR(255) NULL,
  status ENUM('Pending','Assigned','In Progress','Resolved') NOT NULL DEFAULT 'Pending',
  priority ENUM('Low','Medium','High','Critical') NOT NULL DEFAULT 'Medium',
  assigned_to VARCHAR(120) NULL,
  assigned_staff_id INT UNSIGNED NULL,
  asset_id INT UNSIGNED NULL,
  facility_id INT UNSIGNED NULL,
  admin_note TEXT NULL,
  verified_at TIMESTAMP NULL DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_complaint_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_complaint_staff FOREIGN KEY (assigned_staff_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_complaint_asset FOREIGN KEY (asset_id) REFERENCES assets(id) ON DELETE SET NULL,
  CONSTRAINT fk_complaint_facility FOREIGN KEY (facility_id) REFERENCES facilities(id) ON DELETE SET NULL,
  INDEX idx_status (status),
  INDEX idx_priority (priority),
  INDEX idx_category (category),
  INDEX idx_created (created_at),
  INDEX idx_assigned_staff (assigned_staff_id),
  INDEX idx_asset (asset_id),
  INDEX idx_facility (facility_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS complaint_updates (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  complaint_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  old_status VARCHAR(40) NULL,
  new_status VARCHAR(40) NOT NULL,
  note TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_cu_complaint FOREIGN KEY (complaint_id) REFERENCES complaints(id) ON DELETE CASCADE,
  CONSTRAINT fk_cu_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  INDEX idx_cu_complaint (complaint_id, created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS complaint_feedback (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  complaint_id INT UNSIGNED NOT NULL UNIQUE,
  user_id INT UNSIGNED NOT NULL,
  rating TINYINT UNSIGNED NOT NULL,
  comment TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_cf_complaint FOREIGN KEY (complaint_id) REFERENCES complaints(id) ON DELETE CASCADE,
  CONSTRAINT fk_cf_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS notifications (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  complaint_id INT UNSIGNED NULL,
  type VARCHAR(50) NOT NULL DEFAULT 'info',
  message VARCHAR(500) NOT NULL,
  is_read TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_notif_complaint FOREIGN KEY (complaint_id) REFERENCES complaints(id) ON DELETE SET NULL,
  INDEX idx_notif_user_read (user_id, is_read, created_at),
  INDEX idx_notif_type_complaint (type, complaint_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS asset_maintenance (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  asset_id INT UNSIGNED NOT NULL,
  complaint_id INT UNSIGNED NULL,
  description TEXT NOT NULL,
  cost DECIMAL(10,2) NULL,
  performed_by VARCHAR(120) NOT NULL,
  performed_at DATE NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_am_asset FOREIGN KEY (asset_id) REFERENCES assets(id) ON DELETE CASCADE,
  CONSTRAINT fk_am_complaint FOREIGN KEY (complaint_id) REFERENCES complaints(id) ON DELETE SET NULL,
  INDEX idx_am_asset (asset_id, performed_at)
) ENGINE=InnoDB;

-- Demo accounts. Passwords: password123 / admin123 / staff123
INSERT INTO users (name, email, password, role, department, is_active) VALUES
('Demo Student', 'student@campus.local', '$2y$12$gz2SpnCw0jkQ3vA7TIhCBe3yBwYfpIP4pbIGMgBQdg6IU9dFB1DTa', 'student', NULL, 1),
('Maintenance Staff', 'staff@campus.edu', '$2y$12$TUEcwI5z.0cR4AhfB/wyROl32TtnjZ0uNA3n.YILaQFNUmvHibBs6', 'staff', 'Facilities & Maintenance', 1),
('Campus Administrator', 'admin@campus.local', '$2y$12$Z7AdW7XahmI2OYYXpogzNOp06dLV9pOyTiA72eCpHbbgJiHJiURca', 'admin', 'Administration', 1)
ON DUPLICATE KEY UPDATE email = email;

-- Demo campus facilities
INSERT INTO facilities (name, type, block, location, description, status)
SELECT * FROM (
  SELECT 'Main Lecture Hall 101' AS name, 'Classroom' AS type, 'Block A' AS block, 'Block A, 1st Floor, Room 101' AS location, 'Smart classroom with projector and 120-seat capacity.' AS description, 'Available' AS status
  UNION ALL SELECT 'Computer Systems Lab 2', 'Laboratory', 'Block B', 'Block B, 2nd Floor, Lab 204', '60-workstation Linux and Windows programming lab.', 'Available'
  UNION ALL SELECT 'Central Reference Library', 'Library', 'Central Wing', 'Central Wing, Ground & 1st Floor', 'Quiet study zones, group pods, and digital catalog kiosks.', 'Available'
  UNION ALL SELECT 'North Campus Hostel - Wing C', 'Hostel', 'Hostel North', 'North Campus, Wing C', 'Student residential block with common room and laundry.', 'Under Maintenance'
  UNION ALL SELECT 'Student Union Canteen', 'Canteen', 'Student Center', 'Student Center, Ground Floor', 'Main dining court and coffee counter.', 'Available'
  UNION ALL SELECT 'Indoor Badminton & Gym Court', 'Sports', 'Sports Complex', 'Sports Complex, East Hall', 'Indoor courts currently undergoing floor resurfacing.', 'Closed'
) AS seed
WHERE NOT EXISTS (SELECT 1 FROM facilities LIMIT 1);
