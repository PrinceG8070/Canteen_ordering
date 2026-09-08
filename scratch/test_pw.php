<?php
require_once __DIR__ . '/../includes/db_connect.php';
$stmt = $pdo->prepare("SELECT u.user_id AS id, u.name AS full_name, s.college_id, u.email, u.password_hash, s.department, u.phone, u.status, s.wallet_balance, 'student' AS role FROM users u JOIN students s ON u.user_id = s.user_id WHERE (s.college_id = ? OR u.email = ?) AND u.role = 'STUDENT'");
$stmt->execute(['student123@college.edu', 'student123@college.edu']);
$user = $stmt->fetch();
print_r($user);
if ($user) {
    echo "password_verify with password123: " . (password_verify('password123', $user['password_hash']) ? 'TRUE' : 'FALSE') . "\n";
}
