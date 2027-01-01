-- Academic & CRM module update
-- Apply once to an existing School CRM database. Safe for fresh installs too.
-- Adds missing school-management tables, OAuth user columns and ticket read tracking.

SET NAMES utf8mb4;
SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0;


-- --------------------------------------------------------
-- Academic & CRM extension tables
-- --------------------------------------------------------

CREATE TABLE IF NOT EXISTS `academic_years` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(50) NOT NULL,
  `start_date` date DEFAULT NULL,
  `end_date` date DEFAULT NULL,
  `is_current` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `academic_year_name_unique` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `curriculums` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `curriculum_name_unique` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `class_levels` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `curriculum_id` int(11) DEFAULT NULL,
  `level_name` varchar(100) NOT NULL,
  `level_order` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `class_level_unique` (`curriculum_id`,`level_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `classes` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `class_name` varchar(100) NOT NULL,
  `curriculum_id` int(11) DEFAULT NULL,
  `class_level_id` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `class_name_unique` (`class_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `sections` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `class_id` int(11) NOT NULL,
  `section_name` varchar(50) NOT NULL,
  `capacity` int(11) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `class_section_unique` (`class_id`,`section_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `programs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `program_name_unique` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `batches` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `program_id` int(11) DEFAULT NULL,
  `class_id` int(11) DEFAULT NULL,
  `section_id` int(11) DEFAULT NULL,
  `name` varchar(150) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `batch_class_section_unique` (`class_id`,`section_id`,`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `enrollments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `student_id` int(11) NOT NULL,
  `batch_id` int(11) DEFAULT NULL,
  `class_id` int(11) DEFAULT NULL,
  `section_id` int(11) DEFAULT NULL,
  `academic_year_id` int(11) DEFAULT NULL,
  `enrollment_date` date DEFAULT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `student_batch_unique` (`student_id`,`batch_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `subjects` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `subject_name` varchar(100) NOT NULL,
  `subject_code` varchar(30) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `subject_code_unique` (`subject_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `class_subjects` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `class_id` int(11) NOT NULL,
  `subject_id` int(11) NOT NULL,
  `teacher_id` int(11) DEFAULT NULL,
  `academic_year` varchar(20) NOT NULL DEFAULT '',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `class_subject_year_unique` (`class_id`,`subject_id`,`academic_year`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `attendance` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `student_id` int(11) NOT NULL,
  `class_id` int(11) DEFAULT NULL,
  `section_id` int(11) DEFAULT NULL,
  `attendance_date` date NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'present',
  `remarks` varchar(255) DEFAULT NULL,
  `marked_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `attendance_student_date_unique` (`student_id`,`attendance_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `exams` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `exam_name` varchar(150) NOT NULL,
  `exam_type` varchar(50) NOT NULL DEFAULT 'Midterm',
  `class_id` int(11) DEFAULT NULL,
  `section_id` int(11) DEFAULT NULL,
  `subject_id` int(11) DEFAULT NULL,
  `academic_year` varchar(20) NOT NULL DEFAULT '',
  `term` varchar(50) NOT NULL DEFAULT '',
  `exam_date` date DEFAULT NULL,
  `max_marks` decimal(8,2) NOT NULL DEFAULT 100.00,
  `weight` decimal(5,2) DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `exam_results` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `exam_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `marks_obtained` decimal(8,2) DEFAULT NULL,
  `grade` varchar(5) DEFAULT NULL,
  `remarks` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `exam_result_unique` (`exam_id`,`student_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `fee_structures` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `class_id` int(11) NOT NULL,
  `fee_name` varchar(100) NOT NULL,
  `amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `academic_year` varchar(20) NOT NULL DEFAULT '',
  `term` varchar(50) NOT NULL DEFAULT '',
  `due_date` date DEFAULT NULL,
  `description` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `fee_structure_unique` (`class_id`,`fee_name`,`academic_year`,`term`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `fee_payments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `student_id` int(11) NOT NULL,
  `fee_structure_id` int(11) DEFAULT NULL,
  `amount_paid` decimal(12,2) NOT NULL DEFAULT 0.00,
  `payment_date` date NOT NULL,
  `academic_year` varchar(20) NOT NULL DEFAULT '',
  `method` varchar(50) NOT NULL DEFAULT 'cash',
  `reference` varchar(100) DEFAULT NULL,
  `receipt_no` varchar(50) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `recorded_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `receipt_no_unique` (`receipt_no`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `notifications` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `title` varchar(200) DEFAULT NULL,
  `message` text NOT NULL,
  `type` varchar(50) NOT NULL DEFAULT 'info',
  `link` varchar(255) DEFAULT NULL,
  `read_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `notifications_user_idx` (`user_id`),
  KEY `notifications_read_idx` (`read_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `templates` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `subject` varchar(255) DEFAULT NULL,
  `placeholders` varchar(255) DEFAULT NULL,
  `content` text NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `template_name_unique` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `system_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT NULL,
  `action` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `system_logs_user_idx` (`user_id`),
  KEY `system_logs_created_idx` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `oauth_settings` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `key` varchar(64) NOT NULL,
  `value` text NOT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `oauth_settings_key_unique` (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;


-- Conditional columns (idempotent on MySQL 8 and MariaDB)
SET @sql = (SELECT IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users' AND COLUMN_NAME='google_id')=0,
  'ALTER TABLE `users` ADD COLUMN `google_id` varchar(255) DEFAULT NULL','SELECT 1'));
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
SET @sql = (SELECT IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users' AND COLUMN_NAME='telegram_id')=0,
  'ALTER TABLE `users` ADD COLUMN `telegram_id` varchar(255) DEFAULT NULL','SELECT 1'));
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
SET @sql = (SELECT IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users' AND COLUMN_NAME='token_expiry')=0,
  'ALTER TABLE `users` ADD COLUMN `token_expiry` datetime DEFAULT NULL','SELECT 1'));
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
SET @sql = (SELECT IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ticket_replies' AND COLUMN_NAME='is_read_by_user')=0,
  'ALTER TABLE `ticket_replies` ADD COLUMN `is_read_by_user` tinyint(1) NOT NULL DEFAULT 0','SELECT 1'));
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
-- Feedback rows could not be created because `feedback.id` had no key or
-- AUTO_INCREMENT in the baseline schema. Add them when the table is safe to alter
-- (fresh installs and clean existing data); skip if legacy duplicate ids exist.
SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='feedback' AND INDEX_NAME='PRIMARY')=0
  AND (SELECT COUNT(*) FROM `feedback` WHERE `id` IS NULL OR `id`=0)=0
  AND (SELECT COUNT(*) FROM (SELECT `id` FROM `feedback` GROUP BY `id` HAVING COUNT(*)>1) dup)=0,
  'ALTER TABLE `feedback` MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, ADD PRIMARY KEY (`id`)',
  'SELECT 1'));
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- Default academic structure (safe to re-run)
INSERT IGNORE INTO `curriculums` (`name`, `description`) VALUES
('National Curriculum','Ethiopian national school curriculum'),
('STEM Track','Science, Technology, Engineering and Mathematics track'),
('Social Science','Social science track');
INSERT IGNORE INTO `class_levels` (`curriculum_id`,`level_name`,`level_order`) SELECT id,'Kindergarten',1 FROM `curriculums` WHERE name='National Curriculum';
INSERT IGNORE INTO `class_levels` (`curriculum_id`,`level_name`,`level_order`) SELECT id,'Primary',2 FROM `curriculums` WHERE name='National Curriculum';
INSERT IGNORE INTO `class_levels` (`curriculum_id`,`level_name`,`level_order`) SELECT id,'Secondary',3 FROM `curriculums` WHERE name='National Curriculum';
INSERT IGNORE INTO `class_levels` (`curriculum_id`,`level_name`,`level_order`) SELECT id,'High School',4 FROM `curriculums` WHERE name='National Curriculum';
INSERT IGNORE INTO `classes` (`class_name`,`curriculum_id`,`class_level_id`) SELECT 'Grade 1', cu.id, lv.id FROM `curriculums` cu JOIN `class_levels` lv ON lv.curriculum_id=cu.id AND lv.level_name='Primary' WHERE cu.name='National Curriculum';
INSERT IGNORE INTO `classes` (`class_name`,`curriculum_id`,`class_level_id`) SELECT 'Grade 2', cu.id, lv.id FROM `curriculums` cu JOIN `class_levels` lv ON lv.curriculum_id=cu.id AND lv.level_name='Primary' WHERE cu.name='National Curriculum';
INSERT IGNORE INTO `classes` (`class_name`,`curriculum_id`,`class_level_id`) SELECT 'Grade 3', cu.id, lv.id FROM `curriculums` cu JOIN `class_levels` lv ON lv.curriculum_id=cu.id AND lv.level_name='Primary' WHERE cu.name='National Curriculum';
INSERT IGNORE INTO `classes` (`class_name`,`curriculum_id`,`class_level_id`) SELECT 'Grade 4', cu.id, lv.id FROM `curriculums` cu JOIN `class_levels` lv ON lv.curriculum_id=cu.id AND lv.level_name='Primary' WHERE cu.name='National Curriculum';
INSERT IGNORE INTO `classes` (`class_name`,`curriculum_id`,`class_level_id`) SELECT 'Grade 5', cu.id, lv.id FROM `curriculums` cu JOIN `class_levels` lv ON lv.curriculum_id=cu.id AND lv.level_name='Primary' WHERE cu.name='National Curriculum';
INSERT IGNORE INTO `classes` (`class_name`,`curriculum_id`,`class_level_id`) SELECT 'Grade 6', cu.id, lv.id FROM `curriculums` cu JOIN `class_levels` lv ON lv.curriculum_id=cu.id AND lv.level_name='Primary' WHERE cu.name='National Curriculum';
INSERT IGNORE INTO `classes` (`class_name`,`curriculum_id`,`class_level_id`) SELECT 'Grade 7', cu.id, lv.id FROM `curriculums` cu JOIN `class_levels` lv ON lv.curriculum_id=cu.id AND lv.level_name='Secondary' WHERE cu.name='National Curriculum';
INSERT IGNORE INTO `classes` (`class_name`,`curriculum_id`,`class_level_id`) SELECT 'Grade 8', cu.id, lv.id FROM `curriculums` cu JOIN `class_levels` lv ON lv.curriculum_id=cu.id AND lv.level_name='Secondary' WHERE cu.name='National Curriculum';
INSERT IGNORE INTO `classes` (`class_name`,`curriculum_id`,`class_level_id`) SELECT 'Grade 9', cu.id, lv.id FROM `curriculums` cu JOIN `class_levels` lv ON lv.curriculum_id=cu.id AND lv.level_name='High School' WHERE cu.name='National Curriculum';
INSERT IGNORE INTO `classes` (`class_name`,`curriculum_id`,`class_level_id`) SELECT 'Grade 10', cu.id, lv.id FROM `curriculums` cu JOIN `class_levels` lv ON lv.curriculum_id=cu.id AND lv.level_name='High School' WHERE cu.name='National Curriculum';
INSERT IGNORE INTO `classes` (`class_name`,`curriculum_id`,`class_level_id`) SELECT 'Grade 11', cu.id, lv.id FROM `curriculums` cu JOIN `class_levels` lv ON lv.curriculum_id=cu.id AND lv.level_name='High School' WHERE cu.name='National Curriculum';
INSERT IGNORE INTO `classes` (`class_name`,`curriculum_id`,`class_level_id`) SELECT 'Grade 12', cu.id, lv.id FROM `curriculums` cu JOIN `class_levels` lv ON lv.curriculum_id=cu.id AND lv.level_name='High School' WHERE cu.name='National Curriculum';
INSERT IGNORE INTO `sections` (`class_id`,`section_name`) SELECT id,'A' FROM `classes` WHERE class_name='Grade 1';
INSERT IGNORE INTO `sections` (`class_id`,`section_name`) SELECT id,'B' FROM `classes` WHERE class_name='Grade 1';
INSERT IGNORE INTO `sections` (`class_id`,`section_name`) SELECT id,'A' FROM `classes` WHERE class_name='Grade 2';
INSERT IGNORE INTO `sections` (`class_id`,`section_name`) SELECT id,'B' FROM `classes` WHERE class_name='Grade 2';
INSERT IGNORE INTO `sections` (`class_id`,`section_name`) SELECT id,'A' FROM `classes` WHERE class_name='Grade 3';
INSERT IGNORE INTO `sections` (`class_id`,`section_name`) SELECT id,'B' FROM `classes` WHERE class_name='Grade 3';
INSERT IGNORE INTO `sections` (`class_id`,`section_name`) SELECT id,'A' FROM `classes` WHERE class_name='Grade 4';
INSERT IGNORE INTO `sections` (`class_id`,`section_name`) SELECT id,'B' FROM `classes` WHERE class_name='Grade 4';
INSERT IGNORE INTO `sections` (`class_id`,`section_name`) SELECT id,'A' FROM `classes` WHERE class_name='Grade 5';
INSERT IGNORE INTO `sections` (`class_id`,`section_name`) SELECT id,'B' FROM `classes` WHERE class_name='Grade 5';
INSERT IGNORE INTO `sections` (`class_id`,`section_name`) SELECT id,'A' FROM `classes` WHERE class_name='Grade 6';
INSERT IGNORE INTO `sections` (`class_id`,`section_name`) SELECT id,'B' FROM `classes` WHERE class_name='Grade 6';
INSERT IGNORE INTO `sections` (`class_id`,`section_name`) SELECT id,'A' FROM `classes` WHERE class_name='Grade 7';
INSERT IGNORE INTO `sections` (`class_id`,`section_name`) SELECT id,'B' FROM `classes` WHERE class_name='Grade 7';
INSERT IGNORE INTO `sections` (`class_id`,`section_name`) SELECT id,'A' FROM `classes` WHERE class_name='Grade 8';
INSERT IGNORE INTO `sections` (`class_id`,`section_name`) SELECT id,'B' FROM `classes` WHERE class_name='Grade 8';
INSERT IGNORE INTO `sections` (`class_id`,`section_name`) SELECT id,'A' FROM `classes` WHERE class_name='Grade 9';
INSERT IGNORE INTO `sections` (`class_id`,`section_name`) SELECT id,'B' FROM `classes` WHERE class_name='Grade 9';
INSERT IGNORE INTO `sections` (`class_id`,`section_name`) SELECT id,'C' FROM `classes` WHERE class_name='Grade 9';
INSERT IGNORE INTO `sections` (`class_id`,`section_name`) SELECT id,'A' FROM `classes` WHERE class_name='Grade 10';
INSERT IGNORE INTO `sections` (`class_id`,`section_name`) SELECT id,'B' FROM `classes` WHERE class_name='Grade 10';
INSERT IGNORE INTO `sections` (`class_id`,`section_name`) SELECT id,'C' FROM `classes` WHERE class_name='Grade 10';
INSERT IGNORE INTO `sections` (`class_id`,`section_name`) SELECT id,'A' FROM `classes` WHERE class_name='Grade 11';
INSERT IGNORE INTO `sections` (`class_id`,`section_name`) SELECT id,'B' FROM `classes` WHERE class_name='Grade 11';
INSERT IGNORE INTO `sections` (`class_id`,`section_name`) SELECT id,'C' FROM `classes` WHERE class_name='Grade 11';
INSERT IGNORE INTO `sections` (`class_id`,`section_name`) SELECT id,'A' FROM `classes` WHERE class_name='Grade 12';
INSERT IGNORE INTO `sections` (`class_id`,`section_name`) SELECT id,'B' FROM `classes` WHERE class_name='Grade 12';
INSERT IGNORE INTO `sections` (`class_id`,`section_name`) SELECT id,'C' FROM `classes` WHERE class_name='Grade 12';
INSERT IGNORE INTO `subjects` (`subject_name`,`subject_code`,`description`) VALUES
('English','ENG','English language and literature'),
('Mathematics','MATH','Mathematics'),
('Physics','PHY','Physics'),
('Chemistry','CHEM','Chemistry'),
('Biology','BIO','Biology'),
('Information Technology','IT','Computer and IT skills'),
('Civic Education','CIV','Civics and ethical education'),
('Geography','GEO','Geography'),
('History','HIS','History'),
('Amharic','AMH','Amharic language'),
('Physical Education','PE','Physical education and sport'),
('Business','BUS','Business and entrepreneurship');
INSERT IGNORE INTO `programs` (`name`,`description`) VALUES ('General Education','Default academic program');
INSERT IGNORE INTO `academic_years` (`name`,`start_date`,`end_date`,`is_current`) VALUES (CONCAT(YEAR(CURDATE()),'/',YEAR(CURDATE())+1), CONCAT(YEAR(CURDATE()),'-09-01'), CONCAT(YEAR(CURDATE())+1,'-06-30'), 1);
INSERT IGNORE INTO `class_subjects` (`class_id`,`subject_id`,`academic_year`) SELECT c.id, s.id, (SELECT name FROM `academic_years` WHERE is_current=1 LIMIT 1) FROM `classes` c JOIN `subjects` s ON s.subject_code IN ('ENG','MATH','PHY','CHEM','BIO','IT','CIV') WHERE c.class_name IN ('Grade 9','Grade 11');

SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS;
