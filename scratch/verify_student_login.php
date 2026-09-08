<?php
require_once __DIR__ . '/../includes/db_connect.php';

$identity = 'student123@college.edu';
$password = 'student123';

$stmt = $pdo->prepare("
    SELECT u.user_id, u.name, u.email, u.password_hash, u.role, u.status, s.college_id, s.wallet_balance 
    FROM users u 
    JOIN students s ON u.user_id = s.user_id 
    WHERE (u.email = ? OR s.college_id = ?) AND u.role = 'STUDENT'
");
$stmt->execute([$identity, $identity]);
$user = $stmt->fetch();

if ($user && password_verify($password, $user['password_hash'])) {
    echo "SUCCESS: User authentication verified for {$user['email']} (College ID: {$user['college_id']}, Role: {$user['role']})\n";
} else {
    echo "FAILED: Authentication failed.\n";
}
