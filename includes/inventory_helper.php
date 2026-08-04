<?php
/**
 * Inventory & Auto-Sold-Out Helper
 * College Canteen Ordering & Management System
 */

// Safety check
if (count(get_included_files()) === 1) {
    http_response_code(403);
    exit('Direct access not permitted.');
}

require_once __DIR__ . '/db_connect.php';

/**
 * Checks and updates the is_available status for all menu items
 * based on ingredient inventory levels and remaining menu item counts.
 * @param PDO $pdo
 */
function checkSoldOutStatus($pdo) {
    try {
        // Fetch all menu items
        $stmtItems = $pdo->query("SELECT id, name, remaining_quantity, is_available FROM menu_items");
        $items = $stmtItems->fetchAll();
        
        $stmtCheck = $pdo->prepare("
            SELECT mii.quantity_needed, i.current_stock, i.item_name 
            FROM menu_item_ingredients mii 
            JOIN inventory i ON mii.inventory_id = i.id 
            WHERE mii.menu_item_id = ?
        ");
        
        $stmtUpdate = $pdo->prepare("UPDATE menu_items SET is_available = ? WHERE id = ?");
        
        foreach ($items as $item) {
            $isAvailable = 1;
            
            // Check if item remaining quantity is 0 or less
            if ($item['remaining_quantity'] <= 0) {
                $isAvailable = 0;
            } else {
                // Check if any mapped ingredients are insufficient
                $stmtCheck->execute([$item['id']]);
                $ingredients = $stmtCheck->fetchAll();
                
                foreach ($ingredients as $ing) {
                    if ($ing['current_stock'] < $ing['quantity_needed']) {
                        $isAvailable = 0;
                        break; // No need to check further ingredients
                    }
                }
            }
            
            // Update DB if the status has changed
            if ((int)$item['is_available'] !== $isAvailable) {
                $stmtUpdate->execute([$isAvailable, $item['id']]);
            }
        }
    } catch (PDOException $e) {
        error_log("Error in checkSoldOutStatus: " . $e->getMessage());
    }
}

/**
 * Reduces inventory ingredients and menu item remaining quantities for an order
 * @param PDO $pdo
 * @param int $orderId
 */
function reduceInventoryForOrder($pdo, $orderId) {
    try {
        // Get order items
        $stmtItems = $pdo->prepare("SELECT menu_item_id, quantity FROM order_items WHERE order_id = ?");
        $stmtItems->execute([$orderId]);
        $orderItems = $stmtItems->fetchAll();
        
        $stmtReduceItem = $pdo->prepare("UPDATE menu_items SET remaining_quantity = remaining_quantity - ? WHERE id = ?");
        $stmtGetIng = $pdo->prepare("SELECT inventory_id, quantity_needed FROM menu_item_ingredients WHERE menu_item_id = ?");
        $stmtReduceIng = $pdo->prepare("UPDATE inventory SET current_stock = current_stock - ? WHERE id = ?");
        
        foreach ($orderItems as $oi) {
            // Reduce food item remaining quantity
            $stmtReduceItem->execute([$oi['quantity'], $oi['menu_item_id']]);
            
            // Reduce mapped ingredients in stock
            $stmtGetIng->execute([$oi['menu_item_id']]);
            $ingredients = $stmtGetIng->fetchAll();
            foreach ($ingredients as $ing) {
                $totalNeeded = $ing['quantity_needed'] * $oi['quantity'];
                $stmtReduceIng->execute([$totalNeeded, $ing['inventory_id']]);
            }
        }
        
        // Re-evaluate Sold Out states
        checkSoldOutStatus($pdo);
    } catch (PDOException $e) {
        error_log("Error in reduceInventoryForOrder: " . $e->getMessage());
    }
}

/**
 * Adds back inventory ingredients and menu item remaining quantities for cancelled orders
 * @param PDO $pdo
 * @param int $orderId
 */
function refundInventoryForOrder($pdo, $orderId) {
    try {
        // Get order items
        $stmtItems = $pdo->prepare("SELECT menu_item_id, quantity FROM order_items WHERE order_id = ?");
        $stmtItems->execute([$orderId]);
        $orderItems = $stmtItems->fetchAll();
        
        $stmtRefundItem = $pdo->prepare("UPDATE menu_items SET remaining_quantity = remaining_quantity + ? WHERE id = ?");
        $stmtGetIng = $pdo->prepare("SELECT inventory_id, quantity_needed FROM menu_item_ingredients WHERE menu_item_id = ?");
        $stmtRefundIng = $pdo->prepare("UPDATE inventory SET current_stock = current_stock + ? WHERE id = ?");
        
        foreach ($orderItems as $oi) {
            // Refund food item quantity
            $stmtRefundItem->execute([$oi['quantity'], $oi['menu_item_id']]);
            
            // Refund ingredients
            $stmtGetIng->execute([$oi['menu_item_id']]);
            $ingredients = $stmtGetIng->fetchAll();
            foreach ($ingredients as $ing) {
                $totalRefund = $ing['quantity_needed'] * $oi['quantity'];
                $stmtRefundIng->execute([$totalRefund, $ing['inventory_id']]);
            }
        }
        
        // Re-evaluate Sold Out states
        checkSoldOutStatus($pdo);
    } catch (PDOException $e) {
        error_log("Error in refundInventoryForOrder: " . $e->getMessage());
    }
}
