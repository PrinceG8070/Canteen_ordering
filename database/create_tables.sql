-- Create Separate Tables (Consolidated Sub-tables)
-- College Canteen Ordering & Management System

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
