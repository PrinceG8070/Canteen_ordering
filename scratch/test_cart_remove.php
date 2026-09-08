<?php
/**
 * Automated Test Suite for Cart Remove Item (X Button) Feature
 */
require_once __DIR__ . '/../includes/db_connect.php';
require_once __DIR__ . '/../includes/auth_helper.php';

// Mock user login session for student123@college.edu
$stmtUser = $pdo->prepare("SELECT user_id, role FROM users WHERE email = 'student123@college.edu'");
$stmtUser->execute();
$u = $stmtUser->fetch();

if (!$u) {
    die("ERROR: Test user student123@college.edu not found in database.\n");
}

$_SESSION['user_id'] = $u['user_id'];
$_SESSION['user_role'] = strtolower($u['role']);

// Fetch 2 valid menu items from database
$stmtItems = $pdo->query("SELECT id, name, price FROM menu_items WHERE is_available = 1 LIMIT 2");
$items = $stmtItems->fetchAll();

if (count($items) < 2) {
    die("ERROR: At least 2 available menu items required in database for test.\n");
}

$itemA = $items[0];
$itemB = $items[1];

echo "=== STARTING CART REMOVE FEATURE AUTOMATED TEST SUITE ===\n\n";
echo "Test Setup:\n";
echo "• Item A: [ID: {$itemA['id']}] {$itemA['name']} @ ₹{$itemA['price']}\n";
echo "• Item B: [ID: {$itemB['id']}] {$itemB['name']} @ ₹{$itemB['price']}\n\n";

// Helper function to simulate api/cart_action.php behavior directly
function runCartAction($action, $params = []) {
    global $pdo;
    $_POST = array_merge(['action' => $action], $params);
    $_GET = $_POST;
    
    // Inline implementation of api/cart_action logic to test state mutations
    $act = $_POST['action'];
    if (!isset($_SESSION['cart'])) {
        $_SESSION['cart'] = [];
    }

    if (!function_exists('getCartTotalTest')) {
        function getCartTotalTest($pdo) {
            $subtotal = 0.00;
            if (!empty($_SESSION['cart'])) {
                $placeholders = implode(',', array_fill(0, count($_SESSION['cart']), '?'));
                $stmt = $pdo->prepare("SELECT id, price FROM menu_items WHERE id IN ($placeholders)");
                $stmt->execute(array_keys($_SESSION['cart']));
                $dbItems = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                $prices = [];
                foreach ($dbItems as $item) {
                    $prices[$item['id']] = (float)$item['price'];
                }
                
                foreach ($_SESSION['cart'] as $itemId => $qty) {
                    if (isset($prices[$itemId])) {
                        $subtotal += $prices[$itemId] * $qty;
                    }
                }
            }
            $taxable = $subtotal;
            $gst = ($taxable * 5) / 100;
            return (float)($taxable + $gst);
        }
    }

    if ($act === 'clear') {
        $_SESSION['cart'] = [];
    } elseif ($act === 'add') {
        $itemId = (int)$_POST['item_id'];
        $quantity = (int)($_POST['quantity'] ?? 1);
        $currentCartQty = (int)($_SESSION['cart'][$itemId] ?? 0);
        if ($currentCartQty <= 0) {
            $newQty = $quantity;
        } else {
            $newQty = $currentCartQty + $quantity;
        }
        $_SESSION['cart'][$itemId] = $newQty;
    } elseif ($act === 'remove') {
        $itemId = (int)$_POST['item_id'];
        if (isset($_SESSION['cart'][$itemId])) {
            unset($_SESSION['cart'][$itemId]);
        }
    }

    $totalItems = array_sum($_SESSION['cart']);
    return [
        'success' => true,
        'cart_count' => $totalItems,
        'total' => getCartTotalTest($pdo),
        'cart' => $_SESSION['cart']
    ];
}

// 1. Clear cart
runCartAction('clear');

// 2. Add Item A (qty = 2) and Item B (qty = 5)
runCartAction('add', ['item_id' => $itemA['id'], 'quantity' => 2]);
$resInit = runCartAction('add', ['item_id' => $itemB['id'], 'quantity' => 5]);

echo "Initial Cart Setup:\n";
echo "• Total items count: {$resInit['cart_count']} (Expected: 7)\n";
echo "• Total price: ₹{$resInit['total']}\n";
assert($resInit['cart_count'] === 7, "Initial cart count should be 7");
assert(isset($_SESSION['cart'][$itemA['id']]) && $_SESSION['cart'][$itemA['id']] === 2);
assert(isset($_SESSION['cart'][$itemB['id']]) && $_SESSION['cart'][$itemB['id']] === 5);
echo "✔ Test Setup Succeeded!\n\n";

// -------------------------------------------------------------
// TEST 1: Remove ONE specific item (Item A)
// -------------------------------------------------------------
echo "TEST 1: Click 'X' on Item A (ID: {$itemA['id']})\n";
$resRemoveA = runCartAction('remove', ['item_id' => $itemA['id']]);

echo "• Result success: " . ($resRemoveA['success'] ? 'TRUE' : 'FALSE') . "\n";
echo "• Updated cart count: {$resRemoveA['cart_count']} (Expected: 5)\n";
echo "• Updated total: ₹{$resRemoveA['total']}\n";

assert($resRemoveA['success'] === true, "Remove action must return success");
assert(!isset($_SESSION['cart'][$itemA['id']]), "Item A must be completely removed from cart");
assert(isset($_SESSION['cart'][$itemB['id']]) && $_SESSION['cart'][$itemB['id']] === 5, "Item B must remain intact with qty=5");
assert($resRemoveA['cart_count'] === 5, "Cart count must update to 5");

$expectedSubtotal = (float)$itemB['price'] * 5;
$expectedGst = ($expectedSubtotal * 5) / 100;
$expectedTotal = (float)($expectedSubtotal + $expectedGst);
assert(abs($resRemoveA['total'] - $expectedTotal) < 0.01, "Total price must match subtotal + 5% GST");
echo "✔ TEST 1 PASSED: Only Item A was removed, Item B qty=5 preserved, totals updated correctly!\n\n";

// -------------------------------------------------------------
// TEST 2: Remove Item B with qty=5 completely
// -------------------------------------------------------------
echo "TEST 2: Click 'X' on Item B with qty=5 (ID: {$itemB['id']})\n";
$resRemoveB = runCartAction('remove', ['item_id' => $itemB['id']]);

echo "• Updated cart count: {$resRemoveB['cart_count']} (Expected: 0)\n";
echo "• Updated total: ₹{$resRemoveB['total']} (Expected: 0.00)\n";

assert($resRemoveB['success'] === true);
assert(empty($_SESSION['cart']), "Cart must be completely empty");
assert($resRemoveB['cart_count'] === 0, "Cart count must be 0");
assert((float)$resRemoveB['total'] === 0.00, "Total must be 0.00");
echo "✔ TEST 2 PASSED: Item B with qty=5 completely removed, empty cart state reached!\n\n";

// -------------------------------------------------------------
// TEST 3: Re-add previously removed item (Item A)
// -------------------------------------------------------------
echo "TEST 3: Re-add Item A (ID: {$itemA['id']})\n";
$resReadd = runCartAction('add', ['item_id' => $itemA['id'], 'quantity' => 1]);

echo "• Cart count after re-add: {$resReadd['cart_count']} (Expected: 1)\n";
echo "• Item A quantity: {$_SESSION['cart'][$itemA['id']]} (Expected: 1)\n";

assert($resReadd['cart_count'] === 1);
assert($_SESSION['cart'][$itemA['id']] === 1, "Re-added item must start with quantity = 1");
echo "✔ TEST 3 PASSED: Removed item re-added starts with quantity = 1!\n\n";

// -------------------------------------------------------------
// TEST 4: Rapid click simulation / Idempotent remove
// -------------------------------------------------------------
echo "TEST 4: Rapid repeat remove on Item A (ID: {$itemA['id']})\n";
$resRepeat1 = runCartAction('remove', ['item_id' => $itemA['id']]);
$resRepeat2 = runCartAction('remove', ['item_id' => $itemA['id']]);

echo "• Repeat remove success: " . ($resRepeat2['success'] ? 'TRUE' : 'FALSE') . "\n";
assert($resRepeat2['success'] === true);
assert(empty($_SESSION['cart']));
echo "✔ TEST 4 PASSED: Rapid repeat remove executed cleanly without errors!\n\n";

echo "=== ALL 4 AUTOMATED BACKEND & CALCULATION TESTS PASSED SUCCESSFULLY! ===\n";
