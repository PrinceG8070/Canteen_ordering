<?php
require_once __DIR__ . '/../includes/auth_helper.php';
$pdo->query("DELETE FROM audit_logs WHERE action LIKE '%Automated Test%'");
echo "Cleaned test logs.\n";
