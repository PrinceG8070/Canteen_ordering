-- Phase 6: Migrate Existing Users into Consolidated Structure
-- College Canteen Ordering & Management System

-- 1. Migrate Admins
INSERT INTO `admins` (`user_id`, `department`)
SELECT `user_id`, `department`
FROM `users`
WHERE `role` = 'ADMIN'
ON DUPLICATE KEY UPDATE 
  `department` = VALUES(`department`);

-- 2. Migrate Teachers
INSERT INTO `teachers` (`user_id`, `college_id`, `department`, `wallet_balance`)
SELECT `user_id`, `college_id`, `department`, `wallet_balance`
FROM `users_old`
WHERE `role` = 'teacher'
ON DUPLICATE KEY UPDATE 
  `college_id` = VALUES(`college_id`), 
  `department` = VALUES(`department`), 
  `wallet_balance` = VALUES(`wallet_balance`);

-- 3. Migrate Students
INSERT INTO `students` (`user_id`, `college_id`, `department`, `wallet_balance`)
SELECT `user_id`, `college_id`, `department`, `wallet_balance`
FROM `users_old`
WHERE `role` = 'student'
ON DUPLICATE KEY UPDATE 
  `college_id` = VALUES(`college_id`), 
  `department` = VALUES(`department`), 
  `wallet_balance` = VALUES(`wallet_balance`);
