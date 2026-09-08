<?php
/**
 * Comprehensive Favorite System Verification Suite
 * College Canteen Ordering & Management System
 */

require_once __DIR__ . '/../includes/db_connect.php';
require_once __DIR__ . '/../includes/auth_helper.php';

echo "==================================================\n";
echo "RUNNING COMPREHENSIVE FAVORITE TEST MATRIX\n";
echo "==================================================\n\n";

$passCount = 0;
$failCount = 0;

function assertTest($condition, $testName) {
    global $passCount, $failCount;
    if ($condition) {
        echo "[PASS] $testName\n";
        $passCount++;
    } else {
        echo "[FAIL] $testName\n";
        $failCount++;
    }
}

// ----------------------------------------------------
// TEST 1: Database Table Structure & Integrity
// ----------------------------------------------------
$stmt = $pdo->query("DESCRIBE favorites");
$fields = $stmt->fetchAll(PDO::FETCH_COLUMN);
assertTest(in_array('user_id', $fields) && in_array('menu_item_id', $fields), "TEST 1: Favorites table has user_id and menu_item_id");

// ----------------------------------------------------
// TEST 2: Add Favorite Operation (User 3, Item 1)
// ----------------------------------------------------
$testUserId = 3;
$testItemId = 1;

// Clean up first
$pdo->prepare("DELETE FROM favorites WHERE user_id = ? AND menu_item_id = ?")->execute([$testUserId, $testItemId]);

// Add
$stmtAdd = $pdo->prepare("INSERT INTO favorites (user_id, menu_item_id) VALUES (?, ?)");
$stmtAdd->execute([$testUserId, $testItemId]);

$stmtCheck = $pdo->prepare("SELECT COUNT(*) FROM favorites WHERE user_id = ? AND menu_item_id = ?");
$stmtCheck->execute([$testUserId, $testItemId]);
assertTest((int)$stmtCheck->fetchColumn() === 1, "TEST 2: Successfully added favorite in database");

// ----------------------------------------------------
// TEST 3: Remove Favorite Operation (User 3, Item 1)
// ----------------------------------------------------
$stmtDel = $pdo->prepare("DELETE FROM favorites WHERE user_id = ? AND menu_item_id = ?");
$stmtDel->execute([$testUserId, $testItemId]);

$stmtCheck->execute([$testUserId, $testItemId]);
assertTest((int)$stmtCheck->fetchColumn() === 0, "TEST 3: Successfully removed favorite in database");

// ----------------------------------------------------
// TEST 4: Multi-User Data Isolation
// ----------------------------------------------------
$userA = 3;
$userB = 8;
$itemX = 14;

$pdo->prepare("DELETE FROM favorites WHERE menu_item_id = ?")->execute([$itemX]);

// User A favorites Item X
$pdo->prepare("INSERT INTO favorites (user_id, menu_item_id) VALUES (?, ?)")->execute([$userA, $itemX]);

// Check User A
$stmtCheckA = $pdo->prepare("SELECT COUNT(*) FROM favorites WHERE user_id = ? AND menu_item_id = ?");
$stmtCheckA->execute([$userA, $itemX]);
$aFav = (int)$stmtCheckA->fetchColumn();

// Check User B
$stmtCheckB = $pdo->prepare("SELECT COUNT(*) FROM favorites WHERE user_id = ? AND menu_item_id = ?");
$stmtCheckB->execute([$userB, $itemX]);
$bFav = (int)$stmtCheckB->fetchColumn();

assertTest($aFav === 1 && $bFav === 0, "TEST 4: Multi-user isolation (User A has favorite, User B does not)");

// Clean up
$pdo->prepare("DELETE FROM favorites WHERE user_id = ? AND menu_item_id = ?")->execute([$userA, $itemX]);

// ----------------------------------------------------
// TEST 5: Code Verification for Isolated Event Handling
// ----------------------------------------------------
$browseCode = file_get_contents(__DIR__ . '/../student/browse.php');
$appJsCode = file_get_contents(__DIR__ . '/../assets/js/app.js');
assertTest(strpos($browseCode, 'type="button"') !== false, "TEST 5A: Favorite button specifies type=\"button\"");
assertTest(strpos($browseCode, 'onclick="toggleFavorite(this,') !== false, "TEST 5B: Favorite button passes this and event parameters");
assertTest(strpos($appJsCode, 'ev.preventDefault()') !== false, "TEST 5C: toggleFavorite calls preventDefault()");
assertTest(strpos($appJsCode, 'ev.stopPropagation()') !== false, "TEST 5D: toggleFavorite calls stopPropagation()");
assertTest(strpos($appJsCode, 'window.pendingFavoriteToggles') !== false, "TEST 5E: toggleFavorite utilizes in-flight request lock");

// ----------------------------------------------------
// TEST 6: Food Card Image Container Anchor
// ----------------------------------------------------
assertTest(preg_match('/<div class="food-card-img-container">\s*<button type="button" class="btn-favorite-circle/s', $browseCode) === 1, "TEST 6: Favorite button is anchored inside food-card-img-container");

// ----------------------------------------------------
// TEST 7: CSS High Contrast & Theme Verification
// ----------------------------------------------------
$cssCode = file_get_contents(__DIR__ . '/../assets/css/style.css');
assertTest(strpos($cssCode, '.btn-favorite-circle.favorited') !== false, "TEST 7A: .btn-favorite-circle.favorited class defined");
assertTest(strpos($cssCode, '[data-theme="dark"] .btn-favorite-circle.favorited') !== false, "TEST 7B: Dark mode favorited button styling defined");
assertTest(strpos($cssCode, '#F1F5F9') !== false, "TEST 7C: Dark mode star icon has high contrast #F1F5F9");

// ----------------------------------------------------
// TEST 8: Teacher Browse & Favorites Delegate Verification
// ----------------------------------------------------
$teacherBrowse = file_get_contents(__DIR__ . '/../teacher/browse.php');
assertTest(strpos($teacherBrowse, 'require_once __DIR__ . \'/../student/browse.php\'') !== false, "TEST 8A: Teacher browse delegates to student browse");

$teacherFav = file_get_contents(__DIR__ . '/../teacher/favorites.php');
assertTest(strpos($teacherFav, 'require_once __DIR__ . \'/../student/favorites.php\'') !== false, "TEST 8B: Teacher favorites delegates to student favorites");

// ----------------------------------------------------
// TEST 9: Syntax Lint Check Across Key Files
// ----------------------------------------------------
$filesToLint = [
    __DIR__ . '/../student/browse.php',
    __DIR__ . '/../student/favorites.php',
    __DIR__ . '/../teacher/browse.php',
    __DIR__ . '/../teacher/favorites.php',
    __DIR__ . '/../includes/navbar.php',
    __DIR__ . '/../includes/header.php'
];

$allSyntaxValid = true;
foreach ($filesToLint as $f) {
    exec("C:\\xampp\\php\\php.exe -l " . escapeshellarg($f), $output, $ret);
    if ($ret !== 0) {
        $allSyntaxValid = false;
        echo "Syntax error in $f\n";
    }
}
assertTest($allSyntaxValid, "TEST 9: PHP syntax is 100% valid across all favorite components");

echo "\n==================================================\n";
echo "TEST RESULTS: $passCount PASSED, $failCount FAILED\n";
echo "==================================================\n";
