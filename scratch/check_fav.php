<?php
require_once __DIR__ . '/../includes/auth_helper.php';
echo "=== FAVORITES TABLE SCHEMA ===\n";
print_r($pdo->query('DESCRIBE favorites')->fetchAll(PDO::FETCH_ASSOC));
echo "\n=== FAVORITES DATA ===\n";
print_r($pdo->query('SELECT * FROM favorites')->fetchAll(PDO::FETCH_ASSOC));
