-- Database Consolidation & Restructuring Script
USE `canteen_db`;

-- 1. Drop old foreign key constraints
ALTER TABLE `admins` DROP FOREIGN KEY `admins_ibfk_1`;
ALTER TABLE `faculty` DROP FOREIGN KEY `faculty_ibfk_1`;
ALTER TABLE `students` DROP FOREIGN KEY `students_ibfk_1`;
ALTER TABLE `orders` DROP FOREIGN KEY `orders_ibfk_1`;
ALTER TABLE `coupon_usage` DROP FOREIGN KEY `coupon_usage_ibfk_1`;
ALTER TABLE `ratings_reviews` DROP FOREIGN KEY `ratings_reviews_ibfk_1`;
ALTER TABLE `problems_reported` DROP FOREIGN KEY `problems_reported_ibfk_1`;
ALTER TABLE `audit_logs` DROP FOREIGN KEY `audit_logs_ibfk_1`;
ALTER TABLE `favorites` DROP FOREIGN KEY `favorites_ibfk_1`;

-- 2. Create temporary backup tables for safety
CREATE TABLE IF NOT EXISTS `users_old` AS SELECT * FROM `users`;
CREATE TABLE IF NOT EXISTS `students_old` AS SELECT * FROM `students`;
CREATE TABLE IF NOT EXISTS `faculty_old` AS SELECT * FROM `faculty`;
CREATE TABLE IF NOT EXISTS `admins_old` AS SELECT * FROM `admins`;

-- 3. Drop old sub-tables
DROP TABLE IF EXISTS `admins`;
DROP TABLE IF EXISTS `faculty`;
DROP TABLE IF EXISTS `students`;

-- 4. Drop old indexes on users table
ALTER TABLE `users` DROP INDEX `college_id`;
ALTER TABLE `users` DROP INDEX `college_id_2`;

-- 5. Modify users table columns and types
-- Update role enum values to uppercase
UPDATE `users` SET `role` = 'ADMIN' WHERE `role` = 'admin';
UPDATE `users` SET `role` = 'TEACHER' WHERE `role` = 'teacher';
UPDATE `users` SET `role` = 'STUDENT' WHERE `role` = 'student';

-- Rename and change column types
ALTER TABLE `users` CHANGE COLUMN `id` `user_id` INT AUTO_INCREMENT;
ALTER TABLE `users` CHANGE COLUMN `full_name` `name` VARCHAR(100) NOT NULL;
ALTER TABLE `users` MODIFY COLUMN `role` ENUM('STUDENT','TEACHER','ADMIN') NOT NULL;

-- 6. Create new sub-tables
CREATE TABLE IF NOT EXISTS `students` (
  `student_id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT UNIQUE NOT NULL,
  `college_id` VARCHAR(50) UNIQUE NOT NULL,
  `department` VARCHAR(100) DEFAULT NULL,
  `wallet_balance` DECIMAL(10, 2) DEFAULT 0.00,
  FOREIGN KEY (`user_id`) REFERENCES `users`(`user_id`) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;

CREATE TABLE IF NOT EXISTS `teachers` (
  `teacher_id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT UNIQUE NOT NULL,
  `college_id` VARCHAR(50) UNIQUE NOT NULL,
  `department` VARCHAR(100) DEFAULT NULL,
  `wallet_balance` DECIMAL(10, 2) DEFAULT 0.00,
  FOREIGN KEY (`user_id`) REFERENCES `users`(`user_id`) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;

CREATE TABLE IF NOT EXISTS `admins` (
  `admin_id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT UNIQUE NOT NULL,
  `department` VARCHAR(100) DEFAULT NULL,
  FOREIGN KEY (`user_id`) REFERENCES `users`(`user_id`) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;

-- 7. Migrate data into the new tables
-- Migrate admins
INSERT INTO `admins` (`user_id`, `department`)
SELECT `user_id`, `department` FROM `users` WHERE `role` = 'ADMIN';

-- Migrate teachers (from old faculty table)
INSERT INTO `teachers` (`user_id`, `college_id`, `department`, `wallet_balance`)
SELECT `id` AS `user_id`, `college_id`, `department`, `wallet_balance` FROM `faculty_old`;

-- Migrate students
INSERT INTO `students` (`user_id`, `college_id`, `department`, `wallet_balance`)
SELECT `id` AS `user_id`, `college_id`, `department`, `wallet_balance` FROM `students_old`;

-- 8. Drop redundant columns in users
ALTER TABLE `users` DROP COLUMN `college_id`;
ALTER TABLE `users` DROP COLUMN `department`;
ALTER TABLE `users` DROP COLUMN `wallet_balance`;

-- 9. Recreate the foreign keys in other tables pointing to users(user_id)
ALTER TABLE `orders` ADD CONSTRAINT `orders_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users`(`user_id`);
ALTER TABLE `coupon_usage` ADD CONSTRAINT `coupon_usage_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users`(`user_id`) ON DELETE CASCADE;
ALTER TABLE `ratings_reviews` ADD CONSTRAINT `ratings_reviews_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users`(`user_id`) ON DELETE CASCADE;
ALTER TABLE `problems_reported` ADD CONSTRAINT `problems_reported_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users`(`user_id`) ON DELETE CASCADE;
ALTER TABLE `audit_logs` ADD CONSTRAINT `audit_logs_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users`(`user_id`) ON DELETE SET NULL;
ALTER TABLE `favorites` ADD CONSTRAINT `favorites_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users`(`user_id`) ON DELETE CASCADE;
