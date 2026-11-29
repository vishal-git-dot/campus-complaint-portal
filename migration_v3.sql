USE campus_complaint_portal;

-- 1. Campus Facilities table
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

-- 2. Link complaints to an optional facility
ALTER TABLE complaints
  ADD COLUMN facility_id INT UNSIGNED NULL AFTER asset_id,
  ADD INDEX idx_facility (facility_id),
  ADD CONSTRAINT fk_complaint_facility FOREIGN KEY (facility_id) REFERENCES facilities(id) ON DELETE SET NULL;

-- 3. Seed demo campus facilities (only if empty)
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
