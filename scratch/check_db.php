<?php
require_once __DIR__ . '/../includes/auth_helper.php';
$stmt = $pdo->query('SELECT COUNT(*) as total_students, COALESCE(SUM(wallet_balance),0) as student_bal FROM students');
print_r($stmt->fetch(PDO::FETCH_ASSOC));

$stmt2 = $pdo->query('SELECT COUNT(*) as total_teachers, COALESCE(SUM(wallet_balance),0) as teacher_bal FROM teachers');
print_r($stmt2->fetch(PDO::FETCH_ASSOC));

$stmt3 = $pdo->query("SELECT id, user_id, action, ip_address, created_at FROM audit_logs ORDER BY id DESC LIMIT 15");
print_r($stmt3->fetchAll(PDO::FETCH_ASSOC));
