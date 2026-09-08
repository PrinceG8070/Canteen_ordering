<?php
require_once __DIR__ . '/../includes/db_connect.php';

$email = 'student123@college.edu';
$password = 'student123';
$collegeId = 'AIML24015';
$name = 'Rahul Gupta';
$phone = '9876543221';
$department = 'Artificial Intelligence';
$walletBalance = 200.00;

$passwordHash = password_hash($password, PASSWORD_BCRYPT);

try {
    // Check if user exists
    $stmt = $pdo->prepare("SELECT user_id FROM users WHERE email = ?");
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if ($user) {
        $userId = $user['user_id'];
        // Update existing user password and details
        $stmtUpdate = $pdo->prepare("UPDATE users SET password_hash = ?, status = 'active', role = 'STUDENT', name = ? WHERE user_id = ?");
        $stmtUpdate->execute([$passwordHash, $name, $userId]);
        echo "User student123@college.edu password updated to student123.\n";

        // Check if student profile exists
        $stmtStudent = $pdo->prepare("SELECT student_id FROM students WHERE user_id = ?");
        $stmtStudent->execute([$userId]);
        if (!$stmtStudent->fetch()) {
            $stmtAddStudent = $pdo->prepare("INSERT INTO students (user_id, college_id, department, wallet_balance) VALUES (?, ?, ?, ?)");
            $stmtAddStudent->execute([$userId, $collegeId, $department, $walletBalance]);
            echo "Student profile created.\n";
        } else {
            echo "Student profile already exists.\n";
        }
    } else {
        // Insert new user
        $pdo->beginTransaction();
        $stmtUser = $pdo->prepare("INSERT INTO users (name, email, password_hash, role, phone, status) VALUES (?, ?, ?, 'STUDENT', ?, 'active')");
        $stmtUser->execute([$name, $email, $passwordHash, $phone]);
        $userId = $pdo->lastInsertId();

        $stmtStudent = $pdo->prepare("INSERT INTO students (user_id, college_id, department, wallet_balance) VALUES (?, ?, ?, ?)");
        $stmtStudent->execute([$userId, $collegeId, $department, $walletBalance]);

        $pdo->commit();
        echo "Successfully added student student123@college.edu with password student123.\n";
    }
} catch (Exception $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo "Error: " . $e->getMessage() . "\n";
}
