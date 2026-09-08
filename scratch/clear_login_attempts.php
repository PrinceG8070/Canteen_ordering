<?php
require_once __DIR__ . '/../includes/db_connect.php';
$pdo->exec('DELETE FROM login_attempts');
echo "Login attempts cleared.\n";
