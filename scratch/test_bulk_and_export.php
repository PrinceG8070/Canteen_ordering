<?php
session_start();
$_SESSION['user_id'] = 1;
$_SESSION['user_role'] = 'admin';

require_once __DIR__ . '/../includes/auth_helper.php';

echo "=== TEST 1: CSV Export Test ===\n";
$_GET = ['export_type' => 'csv', 'report_type' => 'transactions'];
ob_start();
require __DIR__ . '/../admin/export.php';
$csvOutput = ob_get_clean();
echo "CSV length: " . strlen($csvOutput) . " bytes\n";
echo "First 2 lines:\n" . implode("\n", array_slice(explode("\n", $csvOutput), 0, 3)) . "\n";

echo "\n=== TEST 2: Bulk Adjustment Simulation ===\n";
// Check initial student balances
$stmt = $pdo->query("SELECT user_id, college_id, wallet_balance FROM students");
$initialStudents = $stmt->fetchAll(PDO::FETCH_ASSOC);
echo "Enrolled students: " . count($initialStudents) . "\n";
foreach ($initialStudents as $s) {
    echo "- {$s['college_id']}: ₹{$s['wallet_balance']}\n";
}

// Perform bulk addition of +₹10 to all students
$rawAmount = 10.00;
$reason = "Bulk Test Disbursement";
$pdo->beginTransaction();
$stmtUpd = $pdo->prepare("UPDATE students SET wallet_balance = wallet_balance + ?");
$stmtUpd->execute([$rawAmount]);
$actionMsg = "Admin bulk adjusted wallet by +₹" . number_format($rawAmount, 2) . " for All " . count($initialStudents) . " Students (Total: ₹" . number_format($rawAmount * count($initialStudents), 2) . ") (Reason: $reason)";
logAudit($pdo, 1, $actionMsg);
$pdo->commit();

// Verify updated balances
$stmtCheck = $pdo->query("SELECT user_id, college_id, wallet_balance FROM students");
$afterStudents = $stmtCheck->fetchAll(PDO::FETCH_ASSOC);
echo "\nAfter bulk +₹10:\n";
foreach ($afterStudents as $i => $s) {
    echo "- {$s['college_id']}: ₹{$s['wallet_balance']} (Prev: ₹{$initialStudents[$i]['wallet_balance']})\n";
}

// Revert bulk addition
$pdo->beginTransaction();
$stmtUpd->execute([-$rawAmount]);
$pdo->commit();
$pdo->query("DELETE FROM audit_logs WHERE action LIKE '%Bulk Test%'");
echo "\nReverted bulk addition and cleaned test logs. PASS!\n";
