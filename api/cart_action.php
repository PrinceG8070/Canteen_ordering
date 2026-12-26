<?php
/**
 * Cart AJAX Actions Handler API
 * College Canteen Ordering & Management System
 */

// Return JSON headers
header('Content-Type: application/json');

require_once __DIR__ . '/../includes/auth_helper.php';
require_once __DIR__ . '/../includes/inventory_helper.php';

// Allow only student and teacher roles
if (!isLoggedIn() || !hasRole(['student', 'teacher'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized access.']);
    exit();
}

$action = $_POST['action'] ?? $_GET['action'] ?? '';

if (empty($action)) {
    echo json_encode(['success' => false, 'message' => 'No action specified.']);
    exit();
}

// Ensure cart array exists in session
if (!isset($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

/**
 * Helper function to calculate total cart price (including taxes/discounts)
 */
if (!function_exists('getCartTotal')) {
    function getCartTotal($pdo) {
        $subtotal = 0.00;
        if (!empty($_SESSION['cart'])) {
            $placeholders = implode(',', array_fill(0, count($_SESSION['cart']), '?'));
            $stmt = $pdo->prepare("SELECT id, price FROM menu_items WHERE id IN ($placeholders)");
            $stmt->execute(array_keys($_SESSION['cart']));
            $dbItems = $stmt->fetchAll();

            $priceMap = [];
            foreach ($dbItems as $row) {
                $priceMap[$row['id']] = (float)$row['price'];
            }

            foreach ($_SESSION['cart'] as $itemId => $qty) {
                if (isset($priceMap[$itemId])) {
                    $subtotal += $priceMap[$itemId] * $qty;
                }
            }
        }
        
        $discount = 0.00;
        $couponCode = $_SESSION['coupon_code'] ?? '';
        if ($couponCode && !empty($_SESSION['cart'])) {
            $stmt = $pdo->prepare("SELECT discount_percent FROM coupons WHERE code = ? AND expiry_date >= CURDATE() AND is_active = 1");
            $stmt->execute([$couponCode]);
            $coupon = $stmt->fetch();
            if ($coupon) {
                $discount = ($subtotal * $coupon['discount_percent']) / 100;
            }
        }
        
        $taxable = $subtotal - $discount;
        $gst = ($taxable * 5) / 100;
        return (float)($taxable + $gst);
    }
}

try {
    switch ($action) {
        case 'add':
            $itemId = (int)($_POST['item_id'] ?? 0);
            $quantity = (int)($_POST['quantity'] ?? 1);
            
            if ($itemId <= 0 || $quantity <= 0) {
                echo json_encode(['success' => false, 'message' => 'Invalid parameters.']);
                exit();
            }

            // Check availability, schedule and stock
            $stmt = $pdo->prepare("SELECT id, remaining_quantity, is_available, available_from, available_until, name FROM menu_items WHERE id = ?");
            $stmt->execute([$itemId]);
            $item = $stmt->fetch();

            if (!$item) {
                echo json_encode(['success' => false, 'message' => 'Food item not found.']);
                exit();
            }

            $availStatus = getItemAvailabilityStatus($item);
            if (!$availStatus['available']) {
                $errReason = !empty($availStatus['schedule_text']) 
                    ? "{$item['name']} is only {$availStatus['schedule_text']}."
                    : "{$item['name']} is currently {$availStatus['reason']}.";
                echo json_encode(['success' => false, 'message' => $errReason]);
                exit();
            }

            // Backend duplicate request lock: ignore duplicate 'add' requests for the same item within 800ms
            $nowTime = microtime(true);
            if (isset($_SESSION['last_add_request']) 
                && $_SESSION['last_add_request']['item_id'] === $itemId 
                && ($nowTime - $_SESSION['last_add_request']['time']) < 0.8) {
                
                $totalItems = array_sum($_SESSION['cart']);
                echo json_encode([
                    'success' => true, 
                    'message' => "Added {$item['name']} to cart.", 
                    'cart_count' => $totalItems,
                    'total' => getCartTotal($pdo),
                    'cart' => $_SESSION['cart']
                ]);
                exit();
            }

            $_SESSION['last_add_request'] = [
                'item_id' => $itemId,
                'time' => $nowTime
            ];

            // Calculate current total quantity in cart
            $currentCartQty = (int)($_SESSION['cart'][$itemId] ?? 0);
            if ($currentCartQty <= 0) {
                // Product does not exist: quantity = 1 (or requested delta)
                $newQty = $quantity;
            } else {
                // Product already exists: quantity = previousQuantity + 1 (or requested delta)
                $newQty = $currentCartQty + $quantity;
            }

            if ($newQty > $item['remaining_quantity']) {
                echo json_encode([
                    'success' => false, 
                    'message' => "Only {$item['remaining_quantity']} servings of {$item['name']} are left."
                ]);
                exit();
            }

            $_SESSION['cart'][$itemId] = $newQty;
            $totalItems = array_sum($_SESSION['cart']);
            echo json_encode([
                'success' => true, 
                'message' => "Added {$item['name']} to cart.", 
                'cart_count' => $totalItems,
                'total' => getCartTotal($pdo),
                'cart' => $_SESSION['cart']
            ]);
            break;
 
        case 'update':
            $itemId = (int)($_POST['item_id'] ?? 0);
            $quantity = (int)($_POST['quantity'] ?? 0);
 
            if ($itemId <= 0 || $quantity < 0) {
                echo json_encode(['success' => false, 'message' => 'Invalid parameters.']);
                exit();
            }
 
            if ($quantity === 0) {
                unset($_SESSION['cart'][$itemId]);
                $msg = "Item removed.";
            } else {
                // Check availability, schedule and stock
                $stmt = $pdo->prepare("SELECT id, remaining_quantity, is_available, available_from, available_until, name FROM menu_items WHERE id = ?");
                $stmt->execute([$itemId]);
                $item = $stmt->fetch();

                if (!$item) {
                    echo json_encode(['success' => false, 'message' => 'Food item not found.']);
                    exit();
                }

                $availStatus = getItemAvailabilityStatus($item);
                if (!$availStatus['available']) {
                    $errReason = !empty($availStatus['schedule_text']) 
                        ? "{$item['name']} is only {$availStatus['schedule_text']}."
                        : "{$item['name']} is currently {$availStatus['reason']}.";
                    echo json_encode(['success' => false, 'message' => $errReason]);
                    exit();
                }

                if ($quantity > $item['remaining_quantity']) {
                    echo json_encode([
                        'success' => false, 
                        'message' => "Only {$item['remaining_quantity']} servings of {$item['name']} are available."
                    ]);
                    exit();
                }
                $_SESSION['cart'][$itemId] = $quantity;
                $msg = "Quantity updated.";
            }
 
            $totalItems = array_sum($_SESSION['cart']);
            echo json_encode([
                'success' => true, 
                'message' => $msg, 
                'cart_count' => $totalItems,
                'total' => getCartTotal($pdo),
                'cart' => $_SESSION['cart']
            ]);
            break;
 
        case 'remove':
            $itemId = (int)($_POST['item_id'] ?? 0);
            if (isset($_SESSION['cart'][$itemId])) {
                unset($_SESSION['cart'][$itemId]);
            }
            $totalItems = array_sum($_SESSION['cart']);
            echo json_encode([
                'success' => true, 
                'message' => 'Item removed from cart.', 
                'cart_count' => $totalItems,
                'total' => getCartTotal($pdo),
                'cart' => $_SESSION['cart']
            ]);
            break;
 
        case 'clear':
            $_SESSION['cart'] = [];
            echo json_encode([
                'success' => true, 
                'message' => 'Cart cleared.', 
                'cart_count' => 0,
                'total' => 0.00,
                'cart' => []
            ]);
            break;

        case 'get':
            // Fetch detailed cart info
            $cartItems = [];
            $subtotal = 0.00;
            
            if (!empty($_SESSION['cart'])) {
                // Prepare IN clause placeholders
                $placeholders = implode(',', array_fill(0, count($_SESSION['cart']), '?'));
                $stmt = $pdo->prepare("
                    SELECT m.*, c.name AS category_name 
                    FROM menu_items m
                    LEFT JOIN categories c ON m.category_id = c.id
                    WHERE m.id IN ($placeholders)
                ");
                $stmt->execute(array_keys($_SESSION['cart']));
                $dbItems = $stmt->fetchAll();

                foreach ($dbItems as $item) {
                    $qty = $_SESSION['cart'][$item['id']];
                    $itemTotal = $item['price'] * $qty;
                    $subtotal += $itemTotal;
                    
                    $cartItems[] = [
                        'id' => $item['id'],
                        'name' => $item['name'],
                        'price' => (float)$item['price'],
                        'quantity' => $qty,
                        'total' => $itemTotal,
                        'image_path' => $item['image_path'],
                        'prep_time' => $item['prep_time']
                    ];
                }
            }

            // Coupon Code Handling
            $discount = 0.00;
            $couponCode = $_SESSION['coupon_code'] ?? '';
            $discountPct = 0;

            if ($couponCode) {
                $stmt = $pdo->prepare("SELECT discount_percent FROM coupons WHERE code = ? AND expiry_date >= CURDATE() AND is_active = 1");
                $stmt->execute([$couponCode]);
                $cData = $stmt->fetch();
                if ($cData) {
                    $discountPct = (int)$cData['discount_percent'];
                    $discount = ($subtotal * $discountPct) / 100;
                } else {
                    unset($_SESSION['coupon_code']); // Expired or inactive
                }
            }

            $taxable = $subtotal - $discount;
            $gst = ($taxable * 5) / 100;
            $total = $taxable + $gst;

            echo json_encode([
                'success' => true,
                'items' => $cartItems,
                'subtotal' => $subtotal,
                'discount' => $discount,
                'discount_percent' => $discountPct,
                'coupon_code' => $couponCode,
                'gst' => $gst,
                'total' => $total,
                'cart_count' => array_sum($_SESSION['cart'])
            ]);
            break;

        case 'apply_coupon':
            $code = strtoupper(trim($_POST['coupon_code'] ?? ''));
            if (empty($code)) {
                echo json_encode(['success' => false, 'message' => 'Please enter coupon code.']);
                exit();
            }

            $stmt = $pdo->prepare("SELECT * FROM coupons WHERE code = ? AND expiry_date >= CURDATE() AND is_active = 1");
            $stmt->execute([$code]);
            $coupon = $stmt->fetch();

            if ($coupon) {
                // Check if user already used it in a placed order
                $stmtCheck = $pdo->prepare("SELECT COUNT(*) FROM coupon_usage WHERE user_id = ? AND coupon_id = ?");
                $stmtCheck->execute([$_SESSION['user_id'], $coupon['id']]);
                if ($stmtCheck->fetchColumn() > 0) {
                    echo json_encode(['success' => false, 'message' => 'You have already used this coupon code.']);
                    exit();
                }

                $_SESSION['coupon_code'] = $code;
                echo json_encode(['success' => true, 'message' => 'Coupon code applied successfully!']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Invalid or expired coupon code.']);
            }
            break;

        case 'toggle_favorite':
        case 'favorite':
            $itemId = (int)($_POST['menu_item_id'] ?? $_POST['item_id'] ?? $_GET['menu_item_id'] ?? $_GET['item_id'] ?? 0);
            $userId = $_SESSION['user_id'] ?? 0;
            $favAction = $_POST['action_type'] ?? $_POST['fav_action'] ?? null;
            if ($userId > 0 && $itemId > 0) {
                $stmt = $pdo->prepare("SELECT COUNT(*) FROM favorites WHERE user_id = ? AND menu_item_id = ?");
                $stmt->execute([$userId, $itemId]);
                $exists = ((int)$stmt->fetchColumn()) > 0;

                if ($favAction === 'add' || (!$favAction && !$exists)) {
                    if (!$exists) {
                        $stmtAdd = $pdo->prepare("INSERT IGNORE INTO favorites (user_id, menu_item_id) VALUES (?, ?)");
                        $stmtAdd->execute([$userId, $itemId]);
                    }
                    echo json_encode(['success' => true, 'status' => 'added', 'item_id' => $itemId]);
                } else {
                    if ($exists) {
                        $stmtDel = $pdo->prepare("DELETE FROM favorites WHERE user_id = ? AND menu_item_id = ?");
                        $stmtDel->execute([$userId, $itemId]);
                    }
                    echo json_encode(['success' => true, 'status' => 'removed', 'item_id' => $itemId]);
                }
            } else {
                echo json_encode(['success' => false, 'status' => 'error', 'message' => 'Invalid user or item']);
            }
            break;

        default:
            echo json_encode(['success' => false, 'message' => 'Invalid action.']);
            break;
    }
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
}
