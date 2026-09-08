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
    $loggedIn = isset($_SESSION['user_id']) && isset($_SESSION['user_role']);
    if ($loggedIn && !isset($_SESSION['last_activity'])) {
        $_SESSION['last_activity'] = time();
    }
    return $loggedIn;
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
 * Alias for getCSRFToken()
 * @return string
 */
function generateCSRFToken() {
    return getCSRFToken();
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

/**
 * Resolves a food item image URL. If local file exists, uses uploads path.
 * Otherwise, maps to a curated, high-quality Unsplash image.
 * @param string|null $imagePath
 * @return string
 */
function getProductImageUrl($imagePath) {
    if (!$imagePath) {
        return 'https://images.unsplash.com/photo-1546069901-ba9599a7e63c?auto=format&fit=crop&w=500&q=80';
    }

    // Check if the file exists locally in uploads
    $localFile = __DIR__ . '/../uploads/' . $imagePath;
    if (file_exists($localFile)) {
        return BASE_URL . 'uploads/' . $imagePath;
    }

    // Unsplash curated fallback mappings matching the names
    $unsplashMappings = [
        'classic_maggi.jpg' => 'https://images.unsplash.com/photo-1612927601601-6638404737ce?auto=format&fit=crop&w=500&q=80',
        'cheese_maggi.jpg' => 'https://images.unsplash.com/photo-1551183053-bf91a1d81141?auto=format&fit=crop&w=500&q=80',
        'veggie_maggi.jpg' => 'https://images.unsplash.com/photo-1569718212165-3a8278d5f624?auto=format&fit=crop&w=500&q=80',
        'samosa.jpg' => 'https://images.unsplash.com/photo-1601050690597-df056fb4ce78?auto=format&fit=crop&w=500&q=80',
        'fries.jpg' => 'https://images.unsplash.com/photo-1573080496219-bb080dd4f877?auto=format&fit=crop&w=500&q=80',
        'sandwich.jpg' => 'https://images.unsplash.com/photo-1528735602780-2552fd46c7af?auto=format&fit=crop&w=500&q=80',
        'paneer_roll.jpg' => 'https://images.unsplash.com/photo-1668236543090-82eba5ee5976?auto=format&fit=crop&w=500&q=80',
        'aloo_tikki.jpg' => 'https://images.unsplash.com/photo-1589301760014-d929f3979dbc?auto=format&fit=crop&w=500&q=80',
        'hot_coffee.jpg' => 'https://images.unsplash.com/photo-1541167760496-1628856ab772?auto=format&fit=crop&w=500&q=80',
        'masala_chai.jpg' => 'https://images.unsplash.com/photo-1576092768241-dec231879fc3?auto=format&fit=crop&w=500&q=80',
        'hot_chocolate.jpg' => 'https://images.unsplash.com/photo-1544787219-7f47ccb76574?auto=format&fit=crop&w=500&q=80',
        'iced_coffee.jpg' => 'https://images.unsplash.com/photo-1517701604599-bb29b565090c?auto=format&fit=crop&w=500&q=80',
        'lime_soda.jpg' => 'https://images.unsplash.com/photo-1513558161293-cdaf765ed2fd?auto=format&fit=crop&w=500&q=80',
        'cold_drink.jpg' => 'https://images.unsplash.com/photo-1622483767028-3f66f32aef97?auto=format&fit=crop&w=500&q=80',
        'cold_coffee.jpg' => 'https://images.unsplash.com/photo-1541658016709-82535e94bc69?auto=format&fit=crop&w=500&q=80',
        'brownie.jpg' => 'https://images.unsplash.com/photo-1564355808539-22fda35bed7e?auto=format&fit=crop&w=500&q=80',
        'ice_cream.jpg' => 'https://images.unsplash.com/photo-1497034825429-c343d7c6a68f?auto=format&fit=crop&w=500&q=80',
        'chocolate_shake.jpg' => 'https://images.unsplash.com/photo-1572490122747-3968b75cc699?auto=format&fit=crop&w=500&q=80'
    ];

    return $unsplashMappings[$imagePath] ?? 'https://images.unsplash.com/photo-1546069901-ba9599a7e63c?auto=format&fit=crop&w=500&q=80';
}
