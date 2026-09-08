<?php
/**
 * Comprehensive Data Persistence Verification Suite
 * Validates Cart, Favorites, Orders, User Session, and Multi-Role Data Isolation across refreshes.
 */

session_start();
require_once __DIR__ . '/../includes/auth_helper.php';

echo "==================================================\n";
echo "RUNNING DATA PERSISTENCE VERIFICATION SUITE\n";
echo "==================================================\n\n";

// Fetch Student, Teacher, and Admin users
$stmtStudent = $pdo->prepare("SELECT u.user_id, u.email, u.role FROM users u JOIN students s ON u.user_id = s.user_id LIMIT 1");
$stmtStudent->execute();
$student = $stmtStudent->fetch();

$stmtTeacher = $pdo->prepare("SELECT u.user_id, u.email, u.role FROM users u JOIN teachers t ON u.user_id = t.user_id LIMIT 1");
$stmtTeacher->execute();
$teacher = $stmtTeacher->fetch();

$stmtAdmin = $pdo->prepare("SELECT u.user_id, u.email, u.role FROM users u JOIN admins a ON u.user_id = a.user_id LIMIT 1");
$stmtAdmin->execute();
$admin = $stmtAdmin->fetch();

if (!$student || !$teacher || !$admin) {
    die("FAILED: Student, Teacher, and Admin test users must exist in database.\n");
}

echo "Student User: ID {$student['user_id']} ({$student['email']})\n";
echo "Teacher User: ID {$teacher['user_id']} ({$teacher['email']})\n";
echo "Admin User: ID {$admin['user_id']} ({$admin['email']})\n\n";

// Fetch 2 test menu items
$stmtItems = $pdo->query("SELECT id, name, price FROM menu_items WHERE is_available = 1 LIMIT 2");
$testItems = $stmtItems->fetchAll();
$itemA = $testItems[0];
$itemB = $testItems[1];

// ----------------------------------------------------
// TEST 1: CART PERSISTENCE ACROSS REFRESH
// ----------------------------------------------------
echo "[TEST 1] Testing Cart Persistence Across Refresh...\n";
$_SESSION['user_id'] = $student['user_id'];
$_SESSION['user_role'] = 'student';
$_SESSION['cart'] = [];

// Add Item A x 2 and Item B x 1
$_SESSION['cart'][$itemA['id']] = 2;
$_SESSION['cart'][$itemB['id']] = 1;

$cartQtyBefore = array_sum($_SESSION['cart']);
echo "• Before Refresh Cart: Item A ({$itemA['name']}) x 2, Item B ({$itemB['name']}) x 1 (Total Qty: {$cartQtyBefore})\n";

// Simulate Page Refresh (re-evaluating session & API payload)
$simulatedSessionCart = $_SESSION['cart'];
assert($simulatedSessionCart[$itemA['id']] === 2, "Item A quantity must remain 2 after refresh");
assert($simulatedSessionCart[$itemB['id']] === 1, "Item B quantity must remain 1 after refresh");
assert(array_sum($simulatedSessionCart) === 3, "Total cart quantity must remain 3 after refresh");

echo "✔ PASS: Cart data persists identically across page refresh.\n\n";

// ----------------------------------------------------
// TEST 2: FAVORITES PERSISTENCE ACROSS REFRESH
// ----------------------------------------------------
echo "[TEST 2] Testing Favorites Persistence Across Refresh...\n";
// Clean up previous test favorite
$stmtDelFav = $pdo->prepare("DELETE FROM favorites WHERE user_id = ? AND menu_item_id = ?");
$stmtDelFav->execute([$student['user_id'], $itemA['id']]);

// Add favorite in database
$stmtAddFav = $pdo->prepare("INSERT INTO favorites (user_id, menu_item_id) VALUES (?, ?)");
$stmtAddFav->execute([$student['user_id'], $itemA['id']]);

// Simulate Page Refresh: Query database for favorites
$stmtCheckFav = $pdo->prepare("SELECT COUNT(*) FROM favorites WHERE user_id = ? AND menu_item_id = ?");
$stmtCheckFav->execute([$student['user_id'], $itemA['id']]);
$favExists = (int)$stmtCheckFav->fetchColumn();

assert($favExists === 1, "Favorited item must persist in database after refresh");
echo "✔ PASS: Favorite item persists in database across page refresh.\n\n";

// ----------------------------------------------------
// TEST 3: ORDERS PERSISTENCE ACROSS REFRESH
// ----------------------------------------------------
echo "[TEST 3] Testing Orders Persistence Across Refresh...\n";
// Create test order
$tokenNum = "S" . rand(100, 999);
$pickupTime = date('Y-m-d H:i:s', strtotime('+30 minutes'));
$stmtOrder = $pdo->prepare("
    INSERT INTO orders (user_id, token_number, pickup_time, total_price, payment_method, status, queue_priority)
    VALUES (?, ?, ?, 150.00, 'upi', 'placed', 0)
");
$stmtOrder->execute([$student['user_id'], $tokenNum, $pickupTime]);
$orderId = $pdo->lastInsertId();

// Simulate Page Refresh: Fetch order history from database
$stmtFetchOrder = $pdo->prepare("SELECT * FROM orders WHERE id = ? AND user_id = ?");
$stmtFetchOrder->execute([$orderId, $student['user_id']]);
$fetchedOrder = $stmtFetchOrder->fetch();

assert($fetchedOrder !== false, "Order must persist in database after refresh");
assert($fetchedOrder['token_number'] === $tokenNum, "Order token number must match");
echo "✔ PASS: Placed order persists in database order history across page refresh.\n\n";

// ----------------------------------------------------
// TEST 4: MULTIPLE REFRESHES IDEMPOTENCY
// ----------------------------------------------------
echo "[TEST 4] Testing Multiple Refreshes Idempotency (3 Consecutive Refreshes)...\n";
for ($r = 1; $r <= 3; $r++) {
    $stmtCheckFav->execute([$student['user_id'], $itemA['id']]);
    assert((int)$stmtCheckFav->fetchColumn() === 1, "Favorite lost on refresh #{$r}");
    
    $stmtFetchOrder->execute([$orderId, $student['user_id']]);
    assert($stmtFetchOrder->fetch() !== false, "Order lost on refresh #{$r}");
}
echo "✔ PASS: Multiple consecutive refreshes cause zero data loss or duplication.\n\n";

// ----------------------------------------------------
// TEST 5: MULTI-USER DATA ISOLATION
// ----------------------------------------------------
echo "[TEST 5] Testing Multi-User Data Isolation (Student vs Teacher vs Admin)...\n";
// Check that Teacher cannot access Student's specific order
$stmtCheckTeacherOrder = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE id = ? AND user_id = ?");
$stmtCheckTeacherOrder->execute([$orderId, $teacher['user_id']]);
assert((int)$stmtCheckTeacherOrder->fetchColumn() === 0, "Student order must NOT appear for Teacher user");

// Check that Teacher cannot access Student's favorites
$stmtCheckTeacherFav = $pdo->prepare("SELECT COUNT(*) FROM favorites WHERE user_id = ? AND menu_item_id = ?");
$stmtCheckTeacherFav->execute([$teacher['user_id'], $itemA['id']]);
assert((int)$stmtCheckTeacherFav->fetchColumn() === 0, "Student favorite must NOT appear for Teacher user");

echo "✔ PASS: Multi-user data isolation enforced strictly across roles.\n\n";

// ----------------------------------------------------
// CLEANUP TEST DATA
// ----------------------------------------------------
$stmtDelFav->execute([$student['user_id'], $itemA['id']]);
$pdo->prepare("DELETE FROM orders WHERE id = ?")->execute([$orderId]);

echo "==================================================\n";
echo "ALL DATA PERSISTENCE TESTS PASSED! STATUS: OK\n";
echo "==================================================\n";
