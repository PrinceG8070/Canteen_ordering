<?php
// Scratch test script to verify cart addition logic
session_start();
$_SESSION['cart'] = [];

require_once __DIR__ . '/../includes/auth_helper.php';

echo "--- TEST 1: Initial state ---\n";
var_dump($_SESSION['cart']);

// Simulate add item #1 (qty = 1)
$itemId = 1;
$quantity = 1;
$currentCartQty = (int)($_SESSION['cart'][$itemId] ?? 0);
if ($currentCartQty <= 0) {
    $newQty = $quantity;
} else {
    $newQty = $currentCartQty + $quantity;
}
$_SESSION['cart'][$itemId] = $newQty;

echo "--- TEST 2: After 1st add of Item #1 ---\n";
echo "Item #1 quantity in cart: " . $_SESSION['cart'][$itemId] . "\n";
echo "Total cart count: " . array_sum($_SESSION['cart']) . "\n";

// Simulate add item #1 again (qty = 1)
$currentCartQty = (int)($_SESSION['cart'][$itemId] ?? 0);
if ($currentCartQty <= 0) {
    $newQty = $quantity;
} else {
    $newQty = $currentCartQty + $quantity;
}
$_SESSION['cart'][$itemId] = $newQty;

echo "--- TEST 3: After 2nd add of Item #1 ---\n";
echo "Item #1 quantity in cart: " . $_SESSION['cart'][$itemId] . "\n";
echo "Total cart count: " . array_sum($_SESSION['cart']) . "\n";
