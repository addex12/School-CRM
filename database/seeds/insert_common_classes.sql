-- Default academic structure seed for School CRM
-- Usage: mysql -u USER -p DB_NAME < database/seeds/insert_common_classes.sql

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
