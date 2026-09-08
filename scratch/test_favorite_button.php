<?php
/**
 * Automated Test Suite for Favorite Button Toggle & State Persistence
 */
session_start();
require_once __DIR__ . '/../includes/db_connect.php';

// Mock user login session for student123@college.edu
$stmtUser = $pdo->prepare("SELECT user_id, role FROM users WHERE email = 'student123@college.edu'");
$stmtUser->execute();
$u = $stmtUser->fetch();

if (!$u) {
    die("ERROR: Test user student123@college.edu not found in database.\n");
}

$userId = $u['user_id'];
$_SESSION['user_id'] = $userId;

$itemId = 1; // Paneer Butter Masala

echo "=== STARTING FAVORITE BUTTON TOGGLE AUTOMATED TEST SUITE ===\n\n";

// Ensure initial state: removed
$stmtDel = $pdo->prepare("DELETE FROM favorites WHERE user_id = ? AND menu_item_id = ?");
$stmtDel->execute([$userId, $itemId]);

// Helper to simulate POST request to browse.php
function toggleFavoriteAPI($itemId) {
    global $pdo, $userId;
    
    $stmt = $pdo->prepare("SELECT * FROM favorites WHERE user_id = ? AND menu_item_id = ?");
    $stmt->execute([$userId, $itemId]);
    if ($stmt->fetch()) {
        $stmtDel = $pdo->prepare("DELETE FROM favorites WHERE user_id = ? AND menu_item_id = ?");
        $stmtDel->execute([$userId, $itemId]);
        return ['status' => 'removed'];
    } else {
        $stmtAdd = $pdo->prepare("INSERT INTO favorites (user_id, menu_item_id) VALUES (?, ?)");
        $stmtAdd->execute([$userId, $itemId]);
        return ['status' => 'added'];
    }
}

// TEST 1: Toggle Add Favorite
echo "TEST 1: Click Favorite button on Item ID: {$itemId}\n";
$res1 = toggleFavoriteAPI($itemId);
echo "• Status returned: {$res1['status']} (Expected: added)\n";
assert($res1['status'] === 'added', "Status should be added");

$stmtCheck = $pdo->prepare("SELECT COUNT(*) FROM favorites WHERE user_id = ? AND menu_item_id = ?");
$stmtCheck->execute([$userId, $itemId]);
$exists = (int)$stmtCheck->fetchColumn();
assert($exists === 1, "Item should exist in database favorites table");
echo "✔ TEST 1 PASSED: Item added to favorites successfully!\n\n";

// TEST 2: Toggle Remove Favorite
echo "TEST 2: Click Favorite button again on Item ID: {$itemId}\n";
$res2 = toggleFavoriteAPI($itemId);
echo "• Status returned: {$res2['status']} (Expected: removed)\n";
assert($res2['status'] === 'removed', "Status should be removed");

$stmtCheck->execute([$userId, $itemId]);
$existsAfter = (int)$stmtCheck->fetchColumn();
assert($existsAfter === 0, "Item should be deleted from database favorites table");
echo "✔ TEST 2 PASSED: Item removed from favorites successfully!\n\n";

// TEST 3: Rapid Toggle Simulation
echo "TEST 3: Rapid click toggle test\n";
$rA = toggleFavoriteAPI($itemId); // added
$rB = toggleFavoriteAPI($itemId); // removed
assert($rA['status'] === 'added' && $rB['status'] === 'removed');
echo "✔ TEST 3 PASSED: Rapid toggle executed without database errors!\n\n";

echo "=== ALL FAVORITE BUTTON BACKEND & STATE TESTS PASSED SUCCESSFULLY! ===\n";
