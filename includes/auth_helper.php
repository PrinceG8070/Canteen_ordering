<?php
/**
 * Authentication & Security Helper
 * College Canteen Ordering & Management System
 */

// Safety check
if (count(get_included_files()) === 1) {
    http_response_code(403);
    exit('Direct access not permitted.');
}

require_once __DIR__ . '/db_connect.php';

/**
 * Checks if user is logged in
 * @return bool
 */
function isLoggedIn() {
    return isset($_SESSION['user_id']) && isset($_SESSION['user_role']);
}

/**
 * Validates if the current logged-in user matches the expected roles
 * @param array|string $allowedRoles Single role string or array of role strings
 * @return bool
 */
function hasRole($allowedRoles) {
    if (!isLoggedIn()) {
        return false;
    }
    
    if (is_array($allowedRoles)) {
        return in_array($_SESSION['user_role'], $allowedRoles);
    }
    
    return $_SESSION['user_role'] === $allowedRoles;
}

/**
 * Restricts page access based on user roles
 * @param array|string $allowedRoles Single role string or array of role strings
 */
function requireRole($allowedRoles) {
    if (!isLoggedIn()) {
        // Redirect to login page
        header("Location: " . BASE_URL . "login.php");
        exit();
    }

    // Session inactivity timeout check (30 minutes = 1800 seconds)
    $timeout = 1800;
    if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > $timeout)) {
        session_unset();
        session_destroy();
        header("Location: " . BASE_URL . "login.php?err=required");
        exit();
    }
    $_SESSION['last_activity'] = time(); // Update activity timestamp
    
    
    if (!hasRole($allowedRoles)) {
        // Forbidden page
        http_response_code(403);
        echo "<div style='text-align:center; padding:50px; font-family:sans-serif;'>";
        echo "<h2>403 Forbidden</h2>";
        echo "<p>You do not have permission to access this resource.</p>";
        echo "<a href='" . BASE_URL . "index.php'>Go to Homepage</a>";
        echo "</div>";
        exit();
    }
}

/**
 * Sanitizes input values to prevent Cross-Site Scripting (XSS)
 * @param string $data
 * @return string
 */
function sanitize($data) {
    if ($data === null) {
        return '';
    }
    return htmlspecialchars(trim($data), ENT_QUOTES, 'UTF-8');
}

/**
 * Sanitizes an array of inputs recursively
 * @param array $arr
 * @return array
 */
function sanitizeArray($arr) {
    $result = [];
    foreach ($arr as $key => $value) {
        if (is_array($value)) {
            $result[$key] = sanitizeArray($value);
        } else {
            $result[$key] = sanitize($value);
        }
    }
    return $result;
}

/**
 * Generates and returns a CSRF token for forms
 * @return string
 */
function getCSRFToken() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Validates the provided CSRF token
 * @param string $token
 * @return bool
 */
function validateCSRFToken($token) {
    if (empty($_SESSION['csrf_token']) || empty($token)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Logs an action in the database audit log
 * @param PDO $pdo
 * @param int|null $userId
 * @param string $action
 * @return bool
 */
function logAudit($pdo, $userId, $action) {
    try {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        $stmt = $pdo->prepare("INSERT INTO audit_logs (user_id, action, ip_address) VALUES (?, ?, ?)");
        return $stmt->execute([$userId, $action, $ip]);
    } catch (PDOException $e) {
        // Log to php error log if DB write fails
        error_log("Audit log failed: " . $e->getMessage());
        return false;
    }
}

/**
 * Gets a setting value from the system_settings table, falling back to constant if unavailable
 * @param PDO $pdo
 * @param string $key
 * @param mixed $fallback
 * @return string
 */
function getSystemSetting($pdo, $key, $fallback) {
    try {
        $stmt = $pdo->prepare("SELECT setting_value FROM system_settings WHERE setting_key = ?");
        $stmt->execute([$key]);
        $row = $stmt->fetch();
        return $row ? $row['setting_value'] : $fallback;
    } catch (PDOException $e) {
        return $fallback;
    }
}
