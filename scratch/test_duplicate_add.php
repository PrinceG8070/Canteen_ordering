<?php
// Test script for backend duplicate add throttling logic
session_start();
$_SESSION['cart'] = [];
unset($_SESSION['last_add_request']);

function simulateAdd($itemId, $quantity = 1) {
    $nowTime = microtime(true);
    if (isset($_SESSION['last_add_request']) 
        && $_SESSION['last_add_request']['item_id'] === $itemId 
        && ($nowTime - $_SESSION['last_add_request']['time']) < 0.8) {
        
        return [
            'duplicate_ignored' => true,
            'cart' => $_SESSION['cart'],
            'total_qty' => array_sum($_SESSION['cart'])
        ];
    }

    $_SESSION['last_add_request'] = [
        'item_id' => $itemId,
        'time' => $nowTime
    ];

    $currentCartQty = (int)($_SESSION['cart'][$itemId] ?? 0);
    $newQty = ($currentCartQty <= 0) ? $quantity : ($currentCartQty + $quantity);
    $_SESSION['cart'][$itemId] = $newQty;

    return [
        'duplicate_ignored' => false,
        'cart' => $_SESSION['cart'],
        'total_qty' => array_sum($_SESSION['cart'])
    ];
}

echo "1. First Add Call for Item #5:\n";
var_dump(simulateAdd(5, 1));

echo "\n2. Rapid 2nd Add Call (50ms later) for Item #5:\n";
usleep(50000); // 50ms delay
var_dump(simulateAdd(5, 1));

echo "\n3. Third Add Call (1 second later) for Item #5:\n";
usleep(1000000); // 1s delay
var_dump(simulateAdd(5, 1));
