<?php
require_once __DIR__ . '/../includes/auth_helper.php';
$userId = 3;
$stmt = $pdo->prepare("
    SELECT m.id, m.name, 
           (SELECT COUNT(*) FROM favorites f WHERE f.user_id = ? AND f.menu_item_id = m.id) AS is_favorited
    FROM menu_items m 
    ORDER BY is_favorited DESC, m.is_available DESC, m.name ASC
");
$stmt->execute([$userId]);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
print_r($rows);
