<?php
require_once __DIR__ . '/../includes/auth_helper.php';
$stmt = $pdo->query("SELECT * FROM audit_logs WHERE action LIKE '%wallet%' OR action LIKE '%order%' OR action LIKE '%refund%' OR action LIKE '%adjusted%' OR action LIKE '%credit%' OR action LIKE '%recharge%' ORDER BY id DESC LIMIT 50");
$logs = $stmt->fetchAll(PDO::FETCH_ASSOC);
echo "Count: " . count($logs) . "\n";
foreach ($logs as $l) {
    echo "[{$l['id']}] {$l['created_at']} | User {$l['user_id']} | {$l['action']}\n";
}
