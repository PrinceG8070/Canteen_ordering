<?php
require_once __DIR__ . '/../includes/db_connect.php';
$stmt = $pdo->query('SELECT s.*, u.email, u.name FROM students s JOIN users u ON s.user_id = u.user_id');
print_r($stmt->fetchAll(PDO::FETCH_ASSOC));
