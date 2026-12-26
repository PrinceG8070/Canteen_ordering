<?php
// Simulate Admin Session
session_start();
$_SESSION['user_id'] = 1;
$_SESSION['user_role'] = 'admin';
$_SESSION['role'] = 'admin';
$_SESSION['name'] = 'System Admin';

// Test 1: Render default view
ob_start();
$_GET = [];
require __DIR__ . '/../admin/transactions.php';
$html = ob_get_clean();

echo "Test 1 (Default view): Render length: " . strlen($html) . " bytes\n";
echo "Contains 'Total Wallet Balance': " . (strpos($html, 'Total Wallet Balance') !== false ? 'YES' : 'NO') . "\n";
echo "Contains 'Today\'s Credits': " . (strpos($html, "Today's Credits") !== false ? 'YES' : 'NO') . "\n";
echo "Contains 'Today\'s Debits': " . (strpos($html, "Today's Debits") !== false ? 'YES' : 'NO') . "\n";
echo "Contains 'Total Transactions': " . (strpos($html, 'Total Transactions') !== false ? 'YES' : 'NO') . "\n";
echo "Contains 'confirmAdjustmentModal': " . (strpos($html, 'confirmAdjustmentModal') !== false ? 'YES' : 'NO') . "\n";
echo "Contains 'txDetailModal': " . (strpos($html, 'txDetailModal') !== false ? 'YES' : 'NO') . "\n";
echo "Contains 'Add Money': " . (strpos($html, 'Add Money') !== false ? 'YES' : 'NO') . "\n";
echo "Contains 'Deduct Money': " . (strpos($html, 'Deduct Money') !== false ? 'YES' : 'NO') . "\n";

// Test 2: Search filter
ob_start();
$_GET = ['search' => 'wallet'];
require __DIR__ . '/../admin/transactions.php';
$htmlSearch = ob_get_clean();
echo "\nTest 2 (Search 'wallet'): Render length: " . strlen($htmlSearch) . " bytes\n";

// Test 3: Type filter
ob_start();
$_GET = ['type' => 'adjustment'];
require __DIR__ . '/../admin/transactions.php';
$htmlType = ob_get_clean();
echo "\nTest 3 (Type 'adjustment'): Render length: " . strlen($htmlType) . " bytes\n";

// Test 4: Date filter
ob_start();
$_GET = ['date_range' => 'today'];
require __DIR__ . '/../admin/transactions.php';
$htmlDate = ob_get_clean();
echo "\nTest 4 (Date 'today'): Render length: " . strlen($htmlDate) . " bytes\n";
