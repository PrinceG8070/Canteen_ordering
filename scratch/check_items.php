<?php
require_once __DIR__ . '/../includes/db_connect.php';
$stmt = $pdo->query('SELECT id, name, price, remaining_quantity FROM menu_items LIMIT 10');
print_r($stmt->fetchAll(PDO::FETCH_ASSOC));
