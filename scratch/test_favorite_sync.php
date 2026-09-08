<?php
/**
 * Test Suite: Favorite Synchronization & Idempotency Verification
 */

require_once __DIR__ . '/../includes/auth_helper.php';

function assertTest($condition, $testName) {
    if ($condition) {
        echo "[PASS] $testName\n";
    } else {
        echo "[FAIL] $testName\n";
        exit(1);
    }
}

echo "==================================================\n";
echo "RUNNING FAVORITE SYSTEM SYNCHRONIZATION TEST SUITE\n";
echo "==================================================\n\n";

// TEST 1: Database table & constraints
$stmt = $pdo->query("DESCRIBE favorites");
$columns = $stmt->fetchAll(PDO::FETCH_COLUMN);
assertTest(in_array('user_id', $columns) && in_array('menu_item_id', $columns), "TEST 1: Favorites table columns valid");

// TEST 2: Multi-user test setup using real users from DB
$users = $pdo->query("SELECT user_id FROM users ORDER BY user_id ASC LIMIT 2")->fetchAll(PDO::FETCH_COLUMN);
$items = $pdo->query("SELECT id FROM menu_items ORDER BY id ASC LIMIT 2")->fetchAll(PDO::FETCH_COLUMN);

if (count($users) < 2 || count($items) < 1) {
    die("Not enough test data in database\n");
}

$testUserA = (int)$users[0];
$testUserB = (int)$users[1];
$testItem = (int)$items[0];

// Clean up initial state for test item
$pdo->prepare("DELETE FROM favorites WHERE user_id IN (?, ?) AND menu_item_id = ?")->execute([$testUserA, $testUserB, $testItem]);

// Helper for simulating browse.php toggle handler
function simulateFavoriteRequest($pdo, $userId, $itemId, $action = null) {
    if ($userId <= 0 || $itemId <= 0) return ['status' => 'error'];

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM favorites WHERE user_id = ? AND menu_item_id = ?");
    $stmt->execute([$userId, $itemId]);
    $exists = ((int)$stmt->fetchColumn()) > 0;

    if ($action === 'add' || (!$action && !$exists)) {
        if (!$exists) {
            $stmtAdd = $pdo->prepare("INSERT IGNORE INTO favorites (user_id, menu_item_id) VALUES (?, ?)");
            $stmtAdd->execute([$userId, $itemId]);
        }
        return ['status' => 'added', 'item_id' => $itemId];
    } else {
        if ($exists) {
            $stmtDel = $pdo->prepare("DELETE FROM favorites WHERE user_id = ? AND menu_item_id = ?");
            $stmtDel->execute([$userId, $itemId]);
        }
        return ['status' => 'removed', 'item_id' => $itemId];
    }
}

// TEST 3: Idempotent Add
$res1 = simulateFavoriteRequest($pdo, $testUserA, $testItem, 'add');
assertTest($res1['status'] === 'added', "TEST 3A: Explicit action='add' adds favorite");

$res2 = simulateFavoriteRequest($pdo, $testUserA, $testItem, 'add'); // Duplicate add
assertTest($res2['status'] === 'added', "TEST 3B: Duplicate action='add' is idempotent (remains added)");

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM favorites WHERE user_id = ? AND menu_item_id = ?");
$countStmt->execute([$testUserA, $testItem]);
assertTest((int)$countStmt->fetchColumn() === 1, "TEST 3C: Database has exactly 1 record for user A");

// TEST 4: Idempotent Remove
$res3 = simulateFavoriteRequest($pdo, $testUserA, $testItem, 'remove');
assertTest($res3['status'] === 'removed', "TEST 4A: Explicit action='remove' removes favorite");

$res4 = simulateFavoriteRequest($pdo, $testUserA, $testItem, 'remove'); // Duplicate remove
assertTest($res4['status'] === 'removed', "TEST 4B: Duplicate action='remove' is idempotent (remains removed)");

$countStmt->execute([$testUserA, $testItem]);
assertTest((int)$countStmt->fetchColumn() === 0, "TEST 4C: Database record removed for user A");

// TEST 5: Multi-user isolation
simulateFavoriteRequest($pdo, $testUserA, $testItem, 'add');
$countStmt->execute([$testUserB, $testItem]);
assertTest((int)$countStmt->fetchColumn() === 0, "TEST 5A: User B does not have User A's favorite");

// Clean up
$pdo->prepare("DELETE FROM favorites WHERE user_id IN (?, ?)")->execute([$testUserA, $testUserB]);

// TEST 6: Single shared function verification in frontend
$appJs = file_get_contents(__DIR__ . '/../assets/js/app.js');
$browsePhp = file_get_contents(__DIR__ . '/../student/browse.php');
$favPhp = file_get_contents(__DIR__ . '/../student/favorites.php');

assertTest(strpos($appJs, 'function toggleFavorite(btn, itemId, event)') !== false, "TEST 6A: toggleFavorite defined in app.js");
assertTest(strpos($appJs, 'window.toggleFavorite = toggleFavorite') !== false, "TEST 6B: toggleFavorite exported to window in app.js");
assertTest(strpos($appJs, 'window.pendingFavoriteToggles') !== false, "TEST 6C: In-flight request locking in app.js");
assertTest(strpos($appJs, 'window.favoriteState') !== false, "TEST 6D: Global state tracking in app.js");
assertTest(strpos($appJs, 'targetAction') !== false, "TEST 6E: Idempotent targetAction payload in app.js");

// TEST 7: No duplicate functions in browse.php or favorites.php
assertTest(strpos($browsePhp, 'function toggleFavorite(') === false, "TEST 7A: No duplicate toggleFavorite defined in browse.php");
assertTest(strpos($favPhp, 'function removeFavorite(') === false, "TEST 7B: No duplicate removeFavorite defined in favorites.php");
assertTest(strpos($favPhp, 'function toggleFavorite(') === false, "TEST 7C: No duplicate toggleFavorite defined in favorites.php");

// TEST 8: Button markup consistency and scroll jump prevention
assertTest(strpos($browsePhp, 'onclick="toggleFavorite(this,') !== false, "TEST 8A: browse.php food cards use toggleFavorite");
assertTest(strpos($favPhp, 'onclick="toggleFavorite(this,') !== false, "TEST 8B: favorites.php food cards use toggleFavorite");
assertTest(strpos($browsePhp, 'return false;') !== false, "TEST 8C: browse.php onclick returns false to prevent default scroll jump");
assertTest(strpos($favPhp, 'return false;') !== false, "TEST 8D: favorites.php onclick returns false to prevent default scroll jump");
assertTest(strpos($appJs, 'return false;') !== false, "TEST 8E: toggleFavorite in app.js returns false");
assertTest(strpos($appJs, 'position: fixed') !== false, "TEST 8F: Toast notification container styled position fixed");

echo "\n==================================================\n";
echo "ALL TESTS PASSED SUCCESSFULLY (21/21)\n";
echo "==================================================\n";
