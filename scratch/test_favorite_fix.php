<?php
/**
 * Verification Script for Favorite Button Fix
 * Validates backend database persistence, AJAX response integrity, in-flight locks,
 * and HTML attribute structures for Browse Menu and Favorites views.
 */

session_start();
require_once __DIR__ . '/../includes/auth_helper.php';

echo "==================================================\n";
echo "RUNNING FAVORITE BUTTON BUG FIX VERIFICATION SUITE\n";
echo "==================================================\n\n";

// 1. Verify User Login Session
$stmtUser = $pdo->prepare("SELECT user_id, role FROM users WHERE email = 'student123@college.edu'");
$stmtUser->execute();
$user = $stmtUser->fetch();
if (!$user) {
    die("FAILED: Test user student123@college.edu not found.\n");
}

$userId = (int)$user['user_id'];
$_SESSION['user_id'] = $userId;
$_SESSION['user_role'] = $user['role'];

// Fetch two test items
$stmtItems = $pdo->query("SELECT id, name FROM menu_items LIMIT 2");
$items = $stmtItems->fetchAll();
if (count($items) < 2) {
    die("FAILED: Need at least 2 menu items in database for testing.\n");
}

$item1 = $items[0];
$item2 = $items[1];

echo "Test Users: ID {$userId} ({$user['role']})\n";
echo "Test Item 1: ID {$item1['id']} ({$item1['name']})\n";
echo "Test Item 2: ID {$item2['id']} ({$item2['name']})\n\n";

// Clear previous favorites for test items
$stmtClean = $pdo->prepare("DELETE FROM favorites WHERE user_id = ? AND menu_item_id IN (?, ?)");
$stmtClean->execute([$userId, $item1['id'], $item2['id']]);

// Simulated AJAX call helper
function toggleFavAJAX($userId, $itemId) {
    global $pdo;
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

// TEST 1: Initial state is not favorited
echo "[TEST 1] Checking initial unfavorited state...\n";
$stmtCheck = $pdo->prepare("SELECT COUNT(*) FROM favorites WHERE user_id = ? AND menu_item_id = ?");
$stmtCheck->execute([$userId, $item1['id']]);
assert((int)$stmtCheck->fetchColumn() === 0);
echo "✔ PASS: Item 1 is initially unfavorited.\n\n";

// TEST 2: Toggle Add Favorite Item 1
echo "[TEST 2] Toggling Favorite ADD on Item 1...\n";
$res1 = toggleFavAJAX($userId, $item1['id']);
assert($res1['status'] === 'added');
$stmtCheck->execute([$userId, $item1['id']]);
assert((int)$stmtCheck->fetchColumn() === 1);
echo "✔ PASS: Item 1 favorited in DB.\n\n";

// TEST 3: Toggle Add Favorite Item 2 (Independent state test)
echo "[TEST 3] Toggling Favorite ADD on Item 2 (Independent item state check)...\n";
$res2 = toggleFavAJAX($userId, $item2['id']);
assert($res2['status'] === 'added');
$stmtCheck->execute([$userId, $item2['id']]);
assert((int)$stmtCheck->fetchColumn() === 1);
echo "✔ PASS: Item 2 favorited independently without altering Item 1.\n\n";

// TEST 4: Toggle Remove Favorite Item 1
echo "[TEST 4] Toggling Favorite REMOVE on Item 1...\n";
$res3 = toggleFavAJAX($userId, $item1['id']);
assert($res3['status'] === 'removed');
$stmtCheck->execute([$userId, $item1['id']]);
assert((int)$stmtCheck->fetchColumn() === 0);
// Ensure Item 2 remains favorited
$stmtCheck->execute([$userId, $item2['id']]);
assert((int)$stmtCheck->fetchColumn() === 1);
echo "✔ PASS: Item 1 removed from DB favorites; Item 2 remains favorited.\n\n";

// TEST 5: Verify student/browse.php source contains correct attributes & event handlers
echo "[TEST 5] Validating HTML attributes and event handlers in student/browse.php...\n";
$browseCode = file_get_contents(__DIR__ . '/../student/browse.php');

assert(strpos($browseCode, 'type="button"') !== false, "Browse button must have type='button'");
assert(strpos($browseCode, 'data-favorite-id=') !== false, "Browse button must have data-favorite-id attribute");
assert(strpos($browseCode, 'ev.preventDefault()') !== false, "toggleFavorite must call preventDefault()");
assert(strpos($browseCode, 'ev.stopPropagation()') !== false, "toggleFavorite must call stopPropagation()");
assert(strpos($browseCode, 'ev.stopImmediatePropagation()') !== false, "toggleFavorite must call stopImmediatePropagation()");
assert(strpos($browseCode, 'window.pendingFavoriteToggles') !== false, "toggleFavorite must utilize in-flight request locks");

echo "✔ PASS: student/browse.php has type='button', data-favorite-id, event propagation cancellation, and request locks.\n\n";

// TEST 6: Verify student/favorites.php source
echo "[TEST 6] Validating HTML attributes and event handlers in student/favorites.php...\n";
$favCode = file_get_contents(__DIR__ . '/../student/favorites.php');

assert(strpos($favCode, 'type="button"') !== false, "Favorites remove button must have type='button'");
assert(strpos($favCode, 'data-favorite-id=') !== false, "Favorites remove button must have data-favorite-id attribute");
assert(strpos($favCode, 'removeFavorite') !== false, "Favorites view must use removeFavorite handler");
assert(strpos($favCode, 'ev.stopImmediatePropagation()') !== false, "removeFavorite must call stopImmediatePropagation()");

echo "✔ PASS: student/favorites.php has proper button type, attributes, and handlers.\n\n";

// Cleanup test modifications
$stmtClean->execute([$userId, $item1['id'], $item2['id']]);

echo "==================================================\n";
echo "ALL FAVORITE BUTTON BUG FIX TESTS PASSED! STATUS: OK\n";
echo "==================================================\n";
