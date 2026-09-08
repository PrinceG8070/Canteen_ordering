<?php
/**
 * Test script to verify favorite items appear at top of menu
 */
require_once __DIR__ . '/../includes/db_connect.php';

// Fetch test user
$stmt = $pdo->prepare("SELECT user_id FROM users WHERE email = 'student123@college.edu'");
$stmt->execute();
$u = $stmt->fetch();

if (!$u) {
    die("User student123@college.edu not found.\n");
}

$userId = $u['user_id'];

// Get all menu items with is_favorited status
$queryStr = "
    SELECT m.id, m.name, m.price, m.is_available,
           (SELECT COUNT(*) FROM favorites f WHERE f.user_id = ? AND f.menu_item_id = m.id) AS is_favorited
    FROM menu_items m 
    ORDER BY is_favorited DESC, m.is_available DESC, m.name ASC
";

$stmt = $pdo->prepare($queryStr);
$stmt->execute([$userId]);
$items = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "=== MENU ITEM ORDER FOR USER {$userId} ===\n";
foreach ($items as $idx => $item) {
    $favStatus = $item['is_favorited'] ? "⭐ FAVORITE" : "   NORMAL  ";
    echo sprintf("#%02d | %s | [ID: %02d] %s (₹%.2f)\n", $idx + 1, $favStatus, $item['id'], $item['name'], $item['price']);
}
