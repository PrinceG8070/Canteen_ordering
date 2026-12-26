<?php
require_once __DIR__ . '/../includes/auth_helper.php';

// 1. Total Wallet Balance
$stmtBal = $pdo->query("SELECT (SELECT COALESCE(SUM(wallet_balance),0) FROM students) + (SELECT COALESCE(SUM(wallet_balance),0) FROM teachers) AS total_balance");
$totalBalance = (float)$stmtBal->fetchColumn();

// 2. Today's Credits & Debits calculation
// Let's fetch today's financial logs
$today = date('Y-m-d');
$stmtTodayLogs = $pdo->prepare("
    SELECT action FROM audit_logs 
    WHERE DATE(created_at) = ? 
      AND (action LIKE '%wallet%' OR action LIKE '%credit%' OR action LIKE '%recharge%' OR action LIKE '%adjusted%' OR action LIKE '%refund%')
");
$stmtTodayLogs->execute([$today]);
$todayLogs = $stmtTodayLogs->fetchAll(PDO::FETCH_COLUMN);

$todayCredits = 0.00;
$todayDebits = 0.00;

foreach ($todayLogs as $act) {
    if (preg_match('/adjusted wallet by ₹\s*([0-9,\.]+)/i', $act, $m)) {
        $amt = (float)str_replace(',', '', $m[1]);
        if (strpos($act, '-₹') !== false || strpos($act, 'by -') !== false) {
            $todayDebits += abs($amt);
        } else {
            $todayCredits += abs($amt);
        }
    } elseif (preg_match('/recharged wallet with credits: ₹\s*([0-9,\.]+)/i', $act, $m)) {
        $todayCredits += (float)str_replace(',', '', $m[1]);
    }
}

// Add today's wallet orders to today's debits
$stmtTodayOrders = $pdo->prepare("
    SELECT COALESCE(SUM(total_price),0) FROM orders 
    WHERE payment_method = 'wallet' 
      AND payment_status = 'completed' 
      AND DATE(created_at) = ?
");
$stmtTodayOrders->execute([$today]);
$todayDebits += (float)$stmtTodayOrders->fetchColumn();

// Total transactions count
$stmtTotalCount = $pdo->query("
    SELECT COUNT(*) FROM audit_logs 
    WHERE action LIKE '%wallet%' 
       OR action LIKE '%credit%' 
       OR action LIKE '%recharge%' 
       OR action LIKE '%refund%' 
       OR action LIKE '%adjusted%'
       OR action LIKE '%Placed order%'
       OR action LIKE '%Cancelled order%'
");
$totalTxCount = (int)$stmtTotalCount->fetchColumn();

echo "Total Wallet Balance: ₹" . number_format($totalBalance, 2) . "\n";
echo "Today Credits: ₹" . number_format($todayCredits, 2) . "\n";
echo "Today Debits: ₹" . number_format($todayDebits, 2) . "\n";
echo "Total Transactions: " . $totalTxCount . "\n";
