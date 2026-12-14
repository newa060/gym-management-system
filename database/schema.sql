-- Database Schema for Gym Membership & Class Management System
-- Database: gym_db
-- Storage Engine: InnoDB
-- Character Set: utf8mb4

CREATE DATABASE IF NOT EXISTS `gym_db` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `gym_db`;

-- 1. Member statuses lookup table
CREATE TABLE IF NOT EXISTS `member_statuses` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `status_name` VARCHAR(50) NOT NULL UNIQUE,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Instructors lookup table
CREATE TABLE IF NOT EXISTS `instructors` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `full_name` VARCHAR(100) NOT NULL,
    `email` VARCHAR(100) NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_instructors_name` (`full_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Membership plans lookup table
CREATE TABLE IF NOT EXISTS `membership_plans` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `plan_name` VARCHAR(100) NOT NULL,
    `duration_days` INT NOT NULL,
    `price` DECIMAL(10, 2) NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_plans_price` (`price`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Members table
CREATE TABLE IF NOT EXISTS `members` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `first_name` VARCHAR(50) NOT NULL,
    `last_name` VARCHAR(50) NOT NULL,
    `email` VARCHAR(100) NOT NULL UNIQUE,
    `phone` VARCHAR(20) NOT NULL,
    `date_of_birth` DATE NOT NULL,
    `status_id` INT NOT NULL,
    `joined_on` DATE NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_members_name` (`last_name`, `first_name`),
    INDEX `idx_members_joined_on` (`joined_on`),
    INDEX `idx_members_status_joined` (`status_id`, `joined_on`),
    CONSTRAINT `fk_members_status` FOREIGN KEY (`status_id`) REFERENCES `member_statuses` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Memberships table
CREATE TABLE IF NOT EXISTS `memberships` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `member_id` INT NOT NULL,
    `plan_id` INT NOT NULL,
    `start_date` DATE NOT NULL,
    `end_date` DATE NOT NULL,
    `status` VARCHAR(20) NOT NULL DEFAULT 'Active',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_memberships_status_end` (`status`, `end_date`),
    INDEX `idx_memberships_member_start` (`member_id`, `start_date`),
    CONSTRAINT `fk_memberships_member` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_memberships_plan` FOREIGN KEY (`plan_id`) REFERENCES `membership_plans` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Classes table
CREATE TABLE IF NOT EXISTS `classes` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `class_name` VARCHAR(100) NOT NULL,
    `instructor_id` INT NOT NULL,
    `class_date` DATE NOT NULL,
    `start_time` TIME NOT NULL,
    `capacity` INT NOT NULL,
    `room` VARCHAR(50) NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_classes_date_time` (`class_date`, `start_time`),
    INDEX `idx_classes_room` (`room`),
    CONSTRAINT `fk_classes_instructor` FOREIGN KEY (`instructor_id`) REFERENCES `instructors` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Class registrations table
CREATE TABLE IF NOT EXISTS `registrations` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `member_id` INT NOT NULL,
    `class_id` INT NOT NULL,
    `registered_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `attendance_status` VARCHAR(20) NOT NULL DEFAULT 'Registered',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_member_class` (`member_id`, `class_id`),
    INDEX `idx_registrations_class_status` (`class_id`, `attendance_status`),
    INDEX `idx_registrations_registered_at` (`registered_at`),
    CONSTRAINT `fk_registrations_member` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_registrations_class` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. System users / admin accounts table
CREATE TABLE IF NOT EXISTS `users` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `username` VARCHAR(50) NOT NULL UNIQUE,
    `email` VARCHAR(100) NOT NULL UNIQUE,
    `password_hash` VARCHAR(255) NOT NULL,
    `full_name` VARCHAR(100) NOT NULL,
    `role` VARCHAR(20) NOT NULL DEFAULT 'admin',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ========================================================
-- Seed Data
-- ========================================================

-- Seed data for member_statuses
INSERT INTO `member_statuses` (`id`, `status_name`) VALUES
(1, 'Active'),
(2, 'Expired'),
(3, 'Suspended')
ON DUPLICATE KEY UPDATE `status_name` = VALUES(`status_name`);

-- Seed data for instructors
INSERT INTO `instructors` (`id`, `full_name`, `email`) VALUES
(1, 'Marcus Vance', 'marcus.vance@apexfitness.local'),
(2, 'Elena Rostova', 'elena.rostova@apexfitness.local'),
(3, 'David Kim', 'david.kim@apexfitness.local'),
(4, 'Sophia Patel', 'sophia.patel@apexfitness.local'),
(5, 'Liam O''Connor', 'liam.oconnor@apexfitness.local')
ON DUPLICATE KEY UPDATE `full_name` = VALUES(`full_name`), `email` = VALUES(`email`);

-- Seed data for membership_plans
INSERT INTO `membership_plans` (`id`, `plan_name`, `duration_days`, `price`) VALUES
(1, 'Day Pass', 1, 15.00),
(2, 'Monthly Basic', 30, 45.00),
(3, 'Quarterly Standard', 90, 120.00),
(4, 'Semi-Annual Plus', 180, 225.00),
(5, 'Annual Premium', 365, 420.00)
ON DUPLICATE KEY UPDATE `plan_name` = VALUES(`plan_name`), `duration_days` = VALUES(`duration_days`), `price` = VALUES(`price`);

-- Seed sample members (15 members across Active, Expired, and Suspended statuses)
INSERT INTO `members` (`id`, `first_name`, `last_name`, `email`, `phone`, `date_of_birth`, `status_id`, `joined_on`) VALUES
(1, 'Alex', 'Turner', 'alex.turner@example.com', '555-0101', '1990-05-15', 1, CURDATE() - INTERVAL 120 DAY),
(2, 'Jessica', 'Alba', 'jessica.alba@example.com', '555-0102', '1988-08-22', 1, CURDATE() - INTERVAL 180 DAY),
(3, 'Maya', 'Lin', 'maya.lin@example.com', '555-0104', '1993-03-11', 1, CURDATE() - INTERVAL 90 DAY),
(4, 'Carlos', 'Mendez', 'carlos.mendez@example.com', '555-0105', '1986-07-04', 1, CURDATE() - INTERVAL 210 DAY),
(5, 'Priya', 'Sharma', 'priya.sharma@example.com', '555-0106', '1994-09-19', 1, CURDATE() - INTERVAL 45 DAY),
(6, 'Ethan', 'Brooks', 'ethan.brooks@example.com', '555-0107', '1991-12-08', 1, CURDATE() - INTERVAL 25 DAY),
(7, 'Chloe', 'Bennett', 'chloe.bennett@example.com', '555-0108', '1997-02-27', 1, CURDATE() - INTERVAL 85 DAY),
(8, 'Noah', 'Gallagher', 'noah.gallagher@example.com', '555-0109', '1985-04-14', 1, CURDATE() - INTERVAL 300 DAY),
(9, 'Hannah', 'Abbott', 'hannah.abbott@example.com', '555-0110', '1996-06-30', 1, CURDATE() - INTERVAL 27 DAY),
(10, 'Lucas', 'Wright', 'lucas.wright@example.com', '555-0111', '1992-10-03', 1, CURDATE() - INTERVAL 15 DAY),
(11, 'Robert', 'Chen', 'robert.chen@example.com', '555-0103', '1995-11-30', 2, CURDATE() - INTERVAL 150 DAY),
(12, 'Olivia', 'Reed', 'olivia.reed@example.com', '555-0112', '1989-01-18', 2, CURDATE() - INTERVAL 110 DAY),
(13, 'Daniel', 'Foster', 'daniel.foster@example.com', '555-0113', '1990-08-25', 2, CURDATE() - INTERVAL 75 DAY),
(14, 'Grace', 'Holloway', 'grace.holloway@example.com', '555-0114', '1993-05-09', 3, CURDATE() - INTERVAL 200 DAY),
(15, 'Samuel', 'Ortiz', 'samuel.ortiz@example.com', '555-0115', '1987-11-21', 3, CURDATE() - INTERVAL 130 DAY)
ON DUPLICATE KEY UPDATE `email` = VALUES(`email`), `status_id` = VALUES(`status_id`);

-- Seed sample memberships (20 records including past renewals, expiring soon, active, and expired)
INSERT INTO `memberships` (`id`, `member_id`, `plan_id`, `start_date`, `end_date`, `status`) VALUES
-- Past expired memberships (renewal history)
(1, 1, 2, CURDATE() - INTERVAL 120 DAY, CURDATE() - INTERVAL 90 DAY, 'Expired'),
(2, 2, 3, CURDATE() - INTERVAL 180 DAY, CURDATE() - INTERVAL 90 DAY, 'Expired'),
(3, 4, 3, CURDATE() - INTERVAL 210 DAY, CURDATE() - INTERVAL 120 DAY, 'Expired'),
(4, 8, 4, CURDATE() - INTERVAL 300 DAY, CURDATE() - INTERVAL 120 DAY, 'Expired'),
(5, 3, 2, CURDATE() - INTERVAL 90 DAY, CURDATE() - INTERVAL 60 DAY, 'Expired'),
-- Currently active memberships (plenty of time left)
(6, 1, 3, CURDATE() - INTERVAL 10 DAY, CURDATE() + INTERVAL 80 DAY, 'Active'),
(7, 3, 4, CURDATE() - INTERVAL 55 DAY, CURDATE() + INTERVAL 125 DAY, 'Active'),
(8, 4, 5, CURDATE() - INTERVAL 110 DAY, CURDATE() + INTERVAL 255 DAY, 'Active'),
(9, 5, 2, CURDATE() - INTERVAL 12 DAY, CURDATE() + INTERVAL 18 DAY, 'Active'),
(10, 8, 5, CURDATE() - INTERVAL 100 DAY, CURDATE() + INTERVAL 265 DAY, 'Active'),
(11, 10, 3, CURDATE() - INTERVAL 15 DAY, CURDATE() + INTERVAL 75 DAY, 'Active'),
-- Currently active memberships expiring within 7 days
(12, 2, 3, CURDATE() - INTERVAL 85 DAY, CURDATE() + INTERVAL 5 DAY, 'Active'),
(13, 6, 2, CURDATE() - INTERVAL 25 DAY, CURDATE() + INTERVAL 5 DAY, 'Active'),
(14, 7, 3, CURDATE() - INTERVAL 87 DAY, CURDATE() + INTERVAL 3 DAY, 'Active'),
(15, 9, 2, CURDATE() - INTERVAL 28 DAY, CURDATE() + INTERVAL 2 DAY, 'Active'),
-- Expired / Suspended members' past memberships
(16, 11, 2, CURDATE() - INTERVAL 60 DAY, CURDATE() - INTERVAL 30 DAY, 'Expired'),
(17, 12, 3, CURDATE() - INTERVAL 110 DAY, CURDATE() - INTERVAL 20 DAY, 'Expired'),
(18, 13, 2, CURDATE() - INTERVAL 45 DAY, CURDATE() - INTERVAL 15 DAY, 'Expired'),
(19, 14, 3, CURDATE() - INTERVAL 140 DAY, CURDATE() - INTERVAL 50 DAY, 'Expired'),
(20, 15, 2, CURDATE() - INTERVAL 95 DAY, CURDATE() - INTERVAL 65 DAY, 'Expired')
ON DUPLICATE KEY UPDATE `status` = VALUES(`status`), `start_date` = VALUES(`start_date`), `end_date` = VALUES(`end_date`);

-- Seed sample classes (12 classes across past, today, and upcoming week)
INSERT INTO `classes` (`id`, `class_name`, `instructor_id`, `class_date`, `start_time`, `capacity`, `room`) VALUES
-- Past classes (for attendance history)
(1, 'Kettlebell Power', 3, CURDATE() - INTERVAL 3 DAY, '18:00:00', 10, 'Weight Room'),
(2, 'Sunrise Mobility Flow', 2, CURDATE() - INTERVAL 2 DAY, '07:30:00', 14, 'Studio B'),
(3, 'Cardio Kickboxing', 5, CURDATE() - INTERVAL 1 DAY, '17:30:00', 12, 'Boxing Ring'),
-- Today's classes
(4, 'Morning HIIT Blast', 1, CURDATE(), '08:00:00', 4, 'Studio A'),
(5, 'Vinyasa Flow Yoga', 2, CURDATE(), '10:30:00', 15, 'Studio B'),
(6, 'Indoor Spin Endurance', 4, CURDATE(), '18:00:00', 16, 'Cycle Studio'),
-- Upcoming week classes
(7, 'Strength & Conditioning', 3, CURDATE() + INTERVAL 1 DAY, '17:00:00', 10, 'Weight Room'),
(8, 'Boxing Fundamentals', 5, CURDATE() + INTERVAL 2 DAY, '19:00:00', 12, 'Boxing Ring'),
(9, 'Core & Pilates', 2, CURDATE() + INTERVAL 3 DAY, '09:00:00', 14, 'Studio B'),
(10, 'Tabata Burn', 1, CURDATE() + INTERVAL 4 DAY, '12:15:00', 12, 'Studio A'),
(11, 'Rhythm Ride Cycling', 4, CURDATE() + INTERVAL 5 DAY, '17:30:00', 16, 'Cycle Studio'),
(12, 'Weekend Barbell Club', 3, CURDATE() + INTERVAL 6 DAY, '10:00:00', 8, 'Weight Room')
ON DUPLICATE KEY UPDATE `class_name` = VALUES(`class_name`), `class_date` = VALUES(`class_date`), `capacity` = VALUES(`capacity`);

-- Seed sample registrations (24 bookings with varied attendance statuses; Class 4 is FULL at 4/4)
INSERT INTO `registrations` (`id`, `member_id`, `class_id`, `attendance_status`) VALUES
-- Past Class 1
(1, 1, 1, 'Attended'),
(2, 4, 1, 'Attended'),
(3, 8, 1, 'Absent'),
-- Past Class 2
(4, 2, 2, 'Attended'),
(5, 3, 2, 'Attended'),
(6, 7, 2, 'Attended'),
-- Past Class 3
(7, 5, 3, 'Attended'),
(8, 6, 3, 'Absent'),
(9, 10, 3, 'Attended'),
-- Today Class 4 (Capacity 4 -> Full!)
(10, 1, 4, 'Registered'),
(11, 2, 4, 'Registered'),
(12, 4, 4, 'Registered'),
(13, 6, 4, 'Registered'),
-- Today Class 5
(14, 3, 5, 'Registered'),
(15, 5, 5, 'Registered'),
(16, 9, 5, 'Registered'),
-- Today Class 6
(17, 7, 6, 'Registered'),
(18, 8, 6, 'Registered'),
(19, 10, 6, 'Registered'),
-- Upcoming Classes
(20, 1, 7, 'Registered'),
(21, 4, 7, 'Registered'),
(22, 6, 8, 'Registered'),
(23, 2, 9, 'Registered'),
(24, 5, 11, 'Registered')
ON DUPLICATE KEY UPDATE `attendance_status` = VALUES(`attendance_status`);

-- Seed default admin user (credentials: admin / admin123)
INSERT INTO `users` (`id`, `username`, `email`, `password_hash`, `full_name`, `role`) VALUES
(1, 'admin', 'admin@apexfitness.local', '$2y$10$tX4QrijBGcgUzPxVtHEFfuTwawcjTwunDc3iFGcNoCwPmsg1bs9IO', 'System Administrator', 'admin')
ON DUPLICATE KEY UPDATE `username` = VALUES(`username`);

-- ========================================================
-- 9. Views
-- ========================================================

-- View: Class Schedule & Real-Time Seat Availability
CREATE OR REPLACE VIEW `v_class_availability` AS
SELECT 
    c.id,
    c.id AS class_id,
    c.class_name,
    c.instructor_id,
    i.full_name AS instructor_name,
    i.email AS instructor_email,
    c.class_date,
    c.start_time,
    c.capacity,
    c.room,
    c.created_at,
    COUNT(r.id) AS registered_count,
    (c.capacity - COUNT(r.id)) AS seats_remaining
FROM `classes` c
JOIN `instructors` i ON c.instructor_id = i.id
LEFT JOIN `registrations` r ON c.id = r.class_id
GROUP BY c.id, c.class_name, c.instructor_id, i.full_name, i.email, c.class_date, c.start_time, c.capacity, c.room, c.created_at;

-- View: Member Profile and Latest Membership Overview
CREATE OR REPLACE VIEW `v_member_overview` AS
SELECT 
    m.id,
    m.id AS member_id,
    m.first_name,
    m.last_name,
    CONCAT(m.first_name, ' ', m.last_name) AS member_name,
    m.email,
    m.phone,
    m.date_of_birth,
    m.status_id,
    m.joined_on,
    m.created_at,
    s.status_name,
    p.id AS plan_id,
    p.plan_name,
    p.price AS plan_price,
    ms.start_date AS membership_start,
    ms.end_date AS membership_end,
    ms.status AS membership_status,
    DATEDIFF(ms.end_date, CURDATE()) AS days_remaining
FROM `members` m
JOIN `member_statuses` s ON m.status_id = s.id
LEFT JOIN `memberships` ms ON ms.id = (
    SELECT MAX(ms2.id)
    FROM `memberships` ms2
    WHERE ms2.member_id = m.id
)
LEFT JOIN `membership_plans` p ON ms.plan_id = p.id;

-- View: Class Registrations with Member, Class & Instructor Details
CREATE OR REPLACE VIEW `v_registration_details` AS
SELECT 
    r.id,
    r.member_id,
    r.class_id,
    r.registered_at,
    r.attendance_status,
    r.created_at,
    m.first_name,
    m.last_name,
    CONCAT(m.first_name, ' ', m.last_name) AS member_name,
    m.email AS member_email,
    m.phone AS member_phone,
    c.class_name,
    c.class_date,
    c.start_time,
    c.room,
    c.capacity,
    c.instructor_id,
    i.full_name AS instructor_name
FROM `registrations` r
JOIN `members` m ON r.member_id = m.id
JOIN `classes` c ON r.class_id = c.id
JOIN `instructors` i ON c.instructor_id = i.id;

-- View: Membership Subscriptions & Revenue History
CREATE OR REPLACE VIEW `v_membership_history` AS
SELECT 
    ms.id,
    ms.member_id,
    ms.plan_id,
    ms.start_date,
    ms.end_date,
    ms.status,
    ms.created_at,
    m.first_name,
    m.last_name,
    CONCAT(m.first_name, ' ', m.last_name) AS member_name,
    m.email,
    m.phone,
    s.status_name AS member_status,
    p.plan_name,
    p.duration_days,
    p.price,
    DATEDIFF(ms.end_date, CURDATE()) AS days_remaining
FROM `memberships` ms
JOIN `members` m ON ms.member_id = m.id
JOIN `member_statuses` s ON m.status_id = s.id
JOIN `membership_plans` p ON ms.plan_id = p.id;

-- ========================================================
-- 10. Stored Procedures
-- ========================================================

DELIMITER $$
DROP PROCEDURE IF EXISTS `sp_register_member`$$
CREATE PROCEDURE `sp_register_member`(
    IN p_member_id INT,
    IN p_class_id INT
)
BEGIN
    DECLARE v_capacity INT;
    DECLARE v_taken INT;
    DECLARE v_already_registered INT;
    
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    START TRANSACTION;
    
    -- Check class exists and lock the row to prevent race conditions
    SELECT capacity INTO v_capacity 
    FROM classes 
    WHERE id = p_class_id 
    FOR UPDATE;

    IF v_capacity IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Error: The selected class does not exist.';
    END IF;

    -- Check duplicate registration
    SELECT COUNT(*) INTO v_already_registered 
    FROM registrations 
    WHERE member_id = p_member_id AND class_id = p_class_id;

    IF v_already_registered > 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Error: Member is already registered for this class.';
    END IF;

    -- Check capacity limit
    SELECT COUNT(*) INTO v_taken 
    FROM registrations 
    WHERE class_id = p_class_id;

    IF v_taken >= v_capacity THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Error: Class capacity has been reached. No seats available.';
    END IF;

    -- Insert confirmed registration
    INSERT INTO registrations (member_id, class_id, attendance_status) 
    VALUES (p_member_id, p_class_id, 'Registered');

    COMMIT;
END$$
DELIMITER ;

-- ========================================================
-- 11. Triggers
-- ========================================================

DELIMITER $$
DROP TRIGGER IF EXISTS `trg_memberships_after_insert`$$
CREATE TRIGGER `trg_memberships_after_insert`
AFTER INSERT ON `memberships`
FOR EACH ROW
BEGIN
    IF NEW.status = 'Active' THEN
        UPDATE `members`
        SET `status_id` = 1
        WHERE `id` = NEW.member_id;
    END IF;
END$$
DELIMITER ;
