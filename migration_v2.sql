USE campus_complaint_portal;

-- 1. Extend users table for staff role, department, and active status
ALTER TABLE users
  MODIFY COLUMN role ENUM('student','staff','admin') NOT NULL DEFAULT 'student',
  ADD COLUMN department VARCHAR(120) NULL AFTER role,
  ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER department;

-- 2. Create assets table before adding foreign key on complaints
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

-- 3. Extend complaints table for priority, staff assignment, linked asset, and verification
ALTER TABLE complaints
  ADD COLUMN priority ENUM('Low','Medium','High','Critical') NOT NULL DEFAULT 'Medium' AFTER status,
  ADD COLUMN assigned_staff_id INT UNSIGNED NULL AFTER assigned_to,
  ADD COLUMN asset_id INT UNSIGNED NULL AFTER assigned_staff_id,
  ADD COLUMN verified_at TIMESTAMP NULL DEFAULT NULL AFTER admin_note,
  ADD INDEX idx_priority (priority),
  ADD INDEX idx_assigned_staff (assigned_staff_id),
  ADD INDEX idx_asset (asset_id),
  ADD CONSTRAINT fk_complaint_staff FOREIGN KEY (assigned_staff_id) REFERENCES users(id) ON DELETE SET NULL,
  ADD CONSTRAINT fk_complaint_asset FOREIGN KEY (asset_id) REFERENCES assets(id) ON DELETE SET NULL;

-- 4. Progress tracking history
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

-- 5. Resolution feedback from students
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

-- 6. Notification centre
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

-- 7. Asset maintenance logs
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

-- 8. Demo staff account (password: staff123)
INSERT INTO users (name, email, password, role, department, is_active) VALUES
('Maintenance Staff', 'staff@campus.edu', '$2y$12$TUEcwI5z.0cR4AhfB/wyROl32TtnjZ0uNA3n.YILaQFNUmvHibBs6', 'staff', 'Facilities & Maintenance', 1)
ON DUPLICATE KEY UPDATE email = email;
