<?php
require_once __DIR__ . '/../includes/auth_helper.php';

session_start();
$_SESSION['user_id'] = 1;
$_SESSION['user_role'] = 'admin';

echo "=== WALLET ADJUSTMENT SIMULATION TEST ===\n";

// 1. Get sample student
$stmt = $pdo->query("SELECT u.user_id, u.name, s.college_id, s.wallet_balance FROM students s JOIN users u ON s.user_id = u.user_id LIMIT 1");
$student = $stmt->fetch(PDO::FETCH_ASSOC);
echo "Initial Student: {$student['name']} ({$student['college_id']}) | Balance: ₹{$student['wallet_balance']}\n";

$userId = $student['user_id'];
$initialBal = (float)$student['wallet_balance'];

// Test A: Add ₹50.00
$pdo->beginTransaction();
$stmtUser = $pdo->prepare("SELECT wallet_balance FROM students WHERE user_id = ? FOR UPDATE");
$stmtUser->execute([$userId]);
$curBal = (float)$stmtUser->fetchColumn();
$newBal = $curBal + 50.00;
$stmtUpd = $pdo->prepare("UPDATE students SET wallet_balance = ? WHERE user_id = ?");
$stmtUpd->execute([$newBal, $userId]);
$actionMsg = "Admin adjusted wallet by +₹50.00 for user: {$student['college_id']} (Reason: Automated Test Addition)";
logAudit($pdo, 1, $actionMsg);
$pdo->commit();

$stmtCheck = $pdo->prepare("SELECT wallet_balance FROM students WHERE user_id = ?");
$stmtCheck->execute([$userId]);
$afterAddBal = (float)$stmtCheck->fetchColumn();
echo "After Add ₹50: New Balance = ₹{$afterAddBal} (Expected: " . ($initialBal + 50) . ") -> " . ($afterAddBal == $initialBal + 50 ? "PASS" : "FAIL") . "\n";

// Test B: Deduct ₹50.00 to revert to original
$pdo->beginTransaction();
$stmtUser = $pdo->prepare("SELECT wallet_balance FROM students WHERE user_id = ? FOR UPDATE");
$stmtUser->execute([$userId]);
$curBal = (float)$stmtUser->fetchColumn();
$newBal = $curBal - 50.00;
$stmtUpd = $pdo->prepare("UPDATE students SET wallet_balance = ? WHERE user_id = ?");
$stmtUpd->execute([$newBal, $userId]);
$actionMsg = "Admin adjusted wallet by -₹50.00 for user: {$student['college_id']} (Reason: Automated Test Deduction Revert)";
logAudit($pdo, 1, $actionMsg);
$pdo->commit();

$stmtCheck->execute([$userId]);
$afterDeductBal = (float)$stmtCheck->fetchColumn();
echo "After Deduct ₹50: Reverted Balance = ₹{$afterDeductBal} (Expected: {$initialBal}) -> " . ($afterDeductBal == $initialBal ? "PASS" : "FAIL") . "\n";

// Check audit log count & last log
$stmtLog = $pdo->query("SELECT * FROM audit_logs WHERE action LIKE '%Automated Test%' ORDER BY id DESC LIMIT 2");
$logs = $stmtLog->fetchAll(PDO::FETCH_ASSOC);
echo "Audit logs created: " . count($logs) . "\n";
foreach ($logs as $l) {
    echo "- Log ID {$l['id']}: {$l['action']}\n";
}
