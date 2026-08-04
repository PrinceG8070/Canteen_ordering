<?php
/**
 * Strict Role-Based Login Processor
 * College Canteen Ordering & Management System
 */

require_once __DIR__ . '/../includes/auth_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: ../login.php");
    exit();
}

// Validate CSRF
if (!isset($_POST['csrf_token']) || !validateCSRFToken($_POST['csrf_token'])) {
    http_response_code(403);
    die("CSRF Token validation failed.");
}

$identity = trim($_POST['identity'] ?? '');
$password = $_POST['password'] ?? '';
$selectedRole = trim($_POST['role'] ?? 'student'); // Selected role option ('student', 'teacher', 'admin')

if (empty($identity) || empty($password)) {
    header("Location: ../login.php?err=invalid");
    exit();
}

$ipAddress = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';

try {
    // 1. Security: Clear rate-limit attempts older than 15 minutes
    $pdo->exec("DELETE FROM login_attempts WHERE last_attempt < DATE_SUB(NOW(), INTERVAL 15 MINUTE)");

    // 2. Security: Check if current IP/user is locked due to too many failed attempts (>= 5)
    $stmt = $pdo->prepare("SELECT attempts FROM login_attempts WHERE ip_address = ? AND identity = ?");
    $stmt->execute([$ipAddress, $identity]);
    $failedAttempts = (int)$stmt->fetchColumn();

    if ($failedAttempts >= 5) {
        header("Location: ../login.php?err=locked");
        exit();
    }

    // 3. Database Lookup: Users can query by College ID (Roll No / Faculty ID / Admin ID) OR Email
    $stmt = $pdo->prepare("SELECT * FROM users WHERE college_id = ? OR email = ?");
    $stmt->execute([$identity, $identity]);
    $user = $stmt->fetch();

    if ($user) {
        // Verify Password first
        if (password_verify($password, $user['password_hash'])) {
            
            // Check: Role verification (Strict match constraint)
            if ($user['role'] !== $selectedRole) {
                // Increment login attempts for role mismatches as a precaution
                $stmt = $pdo->prepare("INSERT INTO login_attempts (ip_address, identity, attempts) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE attempts = attempts + 1");
                $stmt->execute([$ipAddress, $identity]);
                
                logAudit($pdo, $user['id'], "Failed login: Role mismatch. Selected: {$selectedRole}, Actual: {$user['role']}");
                header("Location: ../login.php?err=unauthorized");
                exit();
            }

            // Check: Account Active status
            if ($user['status'] === 'inactive') {
                logAudit($pdo, $user['id'], "Failed login: Account deactivated.");
                header("Location: ../login.php?err=inactive");
                exit();
            }

            // Success: Clean up failed attempts logs
            $stmt = $pdo->prepare("DELETE FROM login_attempts WHERE ip_address = ? AND identity = ?");
            $stmt->execute([$ipAddress, $identity]);

            // Clear and establish secure session
            session_unset();
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['college_id']; // Using College ID as unique session username key
            $_SESSION['user_role'] = $user['role'];
            $_SESSION['email'] = $user['email'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['last_activity'] = time(); // For session timeout check

            logAudit($pdo, $user['id'], "Logged in successfully as: " . $selectedRole);

            // Redirect based on authorized dashboard routes
            if ($user['role'] === 'admin') {
                header("Location: ../admin/dashboard.php");
            } elseif ($user['role'] === 'teacher') {
                header("Location: ../teacher/dashboard.php");
            } else {
                header("Location: ../student/dashboard.php");
            }
            exit();
            
        } else {
            // Password invalid
            logAudit($pdo, $user['id'], "Failed login: Password mismatch for ID: " . $identity);
        }
    } else {
        // Identity not found
        logAudit($pdo, null, "Failed login: Identity not found: " . $identity);
    }

    // Failed Attempt Tracker increment
    $stmt = $pdo->prepare("INSERT INTO login_attempts (ip_address, identity, attempts) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE attempts = attempts + 1");
    $stmt->execute([$ipAddress, $identity]);

    header("Location: ../login.php?err=invalid");
    exit();

} catch (PDOException $e) {
    error_log("Login error: " . $e->getMessage());
    header("Location: ../login.php?err=db");
    exit();
}
