<?php
/**
 * Database Connection Utility with Auto-Import Schema Recovery
 * College Canteen Ordering & Management System
 */

// Safety check
if (count(get_included_files()) === 1) {
    http_response_code(403);
    exit('Direct access not permitted.');
}

require_once __DIR__ . '/../config/config.php';

try {
    $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4";
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];
    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    
    // Auto-Recovery Check: If tables are missing, import schema.sql automatically
    $checkTable = $pdo->query("SHOW TABLES LIKE 'users'")->fetch();
    if (!$checkTable) {
        importSchema($pdo);
    }
} catch (PDOException $e) {
    // If the database canteen_db doesn't exist yet, we attempt to connect to MySQL to create it (for setup phase)
    try {
        $dsnTemp = "mysql:host=" . DB_HOST . ";charset=utf8mb4";
        $pdoTemp = new PDO($dsnTemp, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
        ]);
        $pdoTemp->exec("CREATE DATABASE IF NOT EXISTS `" . DB_NAME . "` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        
        // Re-try primary connection
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        
        // Import schema
        importSchema($pdo);
    } catch (PDOException $ex) {
        // Failed completely
        error_log($ex->getMessage());
        die("Critical Error: Database connection failed. Please ensure MySQL is running in XAMPP.");
    }
}

/**
 * Parses and imports the schema.sql file into the active database
 * @param PDO $pdo
 */
function importSchema($pdo) {
    $schemaPath = __DIR__ . '/../database/schema.sql';
    if (file_exists($schemaPath)) {
        try {
            $sql = file_get_contents($schemaPath);
            // Remove comments and lines
            $sql = preg_replace('/--.*\n/', '', $sql);
            $sql = preg_replace('/\/\*.*?\*\//s', '', $sql);
            $queries = array_filter(array_map('trim', explode(';', $sql)));
            
            foreach ($queries as $query) {
                if (!empty($query)) {
                    $pdo->exec($query);
                }
            }
        } catch (Exception $e) {
            error_log("Schema auto-import failed: " . $e->getMessage());
        }
    }
}

// Auto-include Composer autoloader if it exists
$autoloader = __DIR__ . '/../vendor/autoload.php';
if (file_exists($autoloader)) {
    require_once $autoloader;
}
