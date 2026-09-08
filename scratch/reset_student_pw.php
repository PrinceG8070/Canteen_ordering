<?php
require_once __DIR__ . '/../includes/db_connect.php';
$newHash = password_hash('password123', PASSWORD_BCRYPT);
$stmt = $pdo->prepare("UPDATE users SET password_hash = ? WHERE email = 'student123@college.edu'");
$stmt->execute([$newHash]);
echo "Updated password for student123@college.edu to password123\n";
