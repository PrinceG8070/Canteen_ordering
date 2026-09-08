<?php
require_once __DIR__ . '/../includes/db_connect.php';
$stmt = $pdo->query('DESCRIBE users');
print_r($stmt->fetchAll(PDO::FETCH_ASSOC));
$stmt2 = $pdo->query('SELECT * FROM users LIMIT 5');
print_r($stmt2->fetchAll(PDO::FETCH_ASSOC));
