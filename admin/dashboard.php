<?php
/**
 * Admin Dashboard
 * College Canteen Ordering & Management System
 */

$pageTitle = "Admin Dashboard";
$loadCharts = true;
require_once __DIR__ . '/../includes/auth_helper.php';
requireRole('admin');
require_once __DIR__ . '/../includes/inventory_helper.php';

// Handle status updates from the queue panel before header output
if (isset($_REQUEST['action']) && isset($_REQUEST['order_id'])) {
    $ordId = (int)$_REQUEST['order_id'];
    $action = $_REQUEST['action'];
    $validStatuses = ['accepted', 'preparing', 'ready', 'collected', 'cancelled'];
    $isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') 
           || (isset($_REQUEST['ajax']) && $_REQUEST['ajax'] == '1');
    
    if (in_array($action, $validStatuses)) {
        try {
            $pdo->beginTransaction();
            
            // Get order details first with payment information
            $stmt = $pdo->prepare("SELECT user_id, token_number, status, total_price, payment_method, payment_status FROM orders WHERE id = ? FOR UPDATE");
            $stmt->execute([$ordId]);
            $orderObj = $stmt->fetch();
            
            if ($orderObj) {
                $prevStatus = $orderObj['status'];
                
                // Update Order Status
                $stmtUpdate = $pdo->prepare("UPDATE orders SET status = ? WHERE id = ?");
                $stmtUpdate->execute([$action, $ordId]);
                
                // If cancelling an order, process refund & inventory restoral
                if ($action === 'cancelled' && $prevStatus !== 'cancelled') {
                    // 1. Refund wallet if paid via wallet or completed
                    if ($orderObj['payment_method'] === 'wallet' || $orderObj['payment_status'] === 'completed') {
                        $stmtUser = $pdo->prepare("SELECT role FROM users WHERE user_id = ?");
                        $stmtUser->execute([$orderObj['user_id']]);
                        $uRole = strtolower($stmtUser->fetchColumn() ?: 'student');
                        $walletTable = ($uRole === 'teacher') ? 'teachers' : 'students';
                        
                        $stmtRefund = $pdo->prepare("UPDATE $walletTable SET wallet_balance = wallet_balance + ? WHERE user_id = ?");
                        $stmtRefund->execute([$orderObj['total_price'], $orderObj['user_id']]);
                        
                        $stmtUpdatePay = $pdo->prepare("UPDATE orders SET payment_status = 'refunded' WHERE id = ?");
                        $stmtUpdatePay->execute([$ordId]);
                    }
                    
                    // 2. Restore stock quantities & raw ingredients
                    refundInventoryForOrder($pdo, $ordId);
                }
                
                // Add system notification for user
                $notifyMsg = "Your order " . $orderObj['token_number'] . " is now " . ucfirst($action) . ".";
                if ($action === 'ready') {
                    $notifyMsg = "Your order " . $orderObj['token_number'] . " is ready! Please collect it at the counter.";
                } elseif ($action === 'cancelled') {
                    $notifyMsg = "Your order " . $orderObj['token_number'] . " was cancelled by the canteen staff." . ($orderObj['payment_method'] === 'wallet' ? " ₹" . number_format($orderObj['total_price'], 2) . " has been refunded to your wallet." : "");
                }
                
                $stmtNotify = $pdo->prepare("INSERT INTO notifications (user_id, title, message, type) VALUES (?, ?, ?, 'order_status')");
                $stmtNotify->execute([$orderObj['user_id'], "Order " . ucfirst($action), $notifyMsg]);
                
                logAudit($pdo, $_SESSION['user_id'], "Updated order #{$ordId} status from {$prevStatus} to {$action}." . ($action === 'cancelled' ? " Restored inventory and processed refund if applicable." : ""));
                $pdo->commit();
                
                if ($isAjax) {
                    header('Content-Type: application/json');
                    echo json_encode([
                        'success' => true,
                        'order_id' => $ordId,
                        'token_number' => $orderObj['token_number'],
                        'new_status' => $action,
                        'message' => "Order #{$orderObj['token_number']} marked as " . ucfirst($action) . "!"
                    ]);
                    exit();
                } else {
                    header("Location: dashboard.php?updated=1");
                    exit();
                }
            } else {
                $pdo->rollBack();
                if ($isAjax) {
                    header('Content-Type: application/json');
                    echo json_encode(['success' => false, 'message' => 'Order not found.']);
                    exit();
                }
            }
        } catch (Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($isAjax) {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'message' => $e->getMessage()]);
                exit();
            }
        }
    }
}

require_once __DIR__ . '/../includes/header.php';

// 1. Fetch Today's Metrics
try {
    // Today's Revenue (Completed Payments, Not Cancelled)
    $stmt = $pdo->prepare("SELECT SUM(total_price) AS revenue FROM orders WHERE DATE(created_at) = CURDATE() AND status != 'cancelled' AND payment_status = 'completed'");
    $stmt->execute();
    $todayRevenue = $stmt->fetch()['revenue'] ?? 0.00;

    // Today's Orders Count
    $stmt = $pdo->prepare("SELECT COUNT(*) AS count FROM orders WHERE DATE(created_at) = CURDATE()");
    $stmt->execute();
    $todayOrders = $stmt->fetch()['count'] ?? 0;

    // Active Orders (Placed, Accepted, Preparing, Ready)
    $stmt = $pdo->prepare("SELECT COUNT(*) AS count FROM orders WHERE status IN ('placed', 'accepted', 'preparing', 'ready')");
    $stmt->execute();
    $activeOrders = $stmt->fetch()['count'] ?? 0;

    // Completed Orders Today (Collected)
    $stmt = $pdo->prepare("SELECT COUNT(*) AS count FROM orders WHERE status = 'collected' AND DATE(created_at) = CURDATE()");
    $stmt->execute();
    $completedOrders = $stmt->fetch()['count'] ?? 0;

    // Cancelled Orders Today
    $stmt = $pdo->prepare("SELECT COUNT(*) AS count FROM orders WHERE status = 'cancelled' AND DATE(created_at) = CURDATE()");
    $stmt->execute();
    $cancelledOrders = $stmt->fetch()['count'] ?? 0;

    // Teachers Waiting
    $stmt = $pdo->prepare("SELECT COUNT(*) AS count FROM orders o JOIN users u ON o.user_id = u.user_id WHERE o.status IN ('placed', 'accepted', 'preparing', 'ready') AND u.role = 'TEACHER'");
    $stmt->execute();
    $teachersWaiting = $stmt->fetch()['count'] ?? 0;

    // Students Waiting
    $stmt = $pdo->prepare("SELECT COUNT(*) AS count FROM orders o JOIN users u ON o.user_id = u.user_id WHERE o.status IN ('placed', 'accepted', 'preparing', 'ready') AND u.role = 'STUDENT'");
    $stmt->execute();
    $studentsWaiting = $stmt->fetch()['count'] ?? 0;

    // Average Waiting Time (in minutes) for orders collected today
    $stmt = $pdo->prepare("SELECT AVG(TIMESTAMPDIFF(MINUTE, created_at, updated_at)) AS avg_wait FROM orders WHERE status = 'collected' AND DATE(created_at) = CURDATE()");
    $stmt->execute();
    $avgWait = round($stmt->fetch()['avg_wait'] ?? 0);

    // Today's Popular Item
    $stmt = $pdo->prepare("
        SELECT m.name, SUM(oi.quantity) as total_qty 
        FROM order_items oi 
        JOIN menu_items m ON oi.menu_item_id = m.id 
        JOIN orders o ON oi.order_id = o.id 
        WHERE DATE(o.created_at) = CURDATE() AND o.status != 'cancelled'
        GROUP BY oi.menu_item_id 
        ORDER BY total_qty DESC 
        LIMIT 1
    ");
    $stmt->execute();
    $popularItem = $stmt->fetch();

    // 2. Fetch Kitchen Orders for 3 Horizontal Sections (Preparing, Ready, Complete) with Absolute Teacher Priority
    $stmt = $pdo->prepare("
        SELECT o.*, u.name AS full_name, COALESCE(s.college_id, t.college_id, u.email) AS username, LOWER(u.role) AS role,
               GROUP_CONCAT(CONCAT(oi.quantity, 'x ', m.name) SEPARATOR ', ') AS item_summary
        FROM orders o 
        JOIN users u ON o.user_id = u.user_id 
        LEFT JOIN students s ON u.user_id = s.user_id
        LEFT JOIN teachers t ON u.user_id = t.user_id
        LEFT JOIN order_items oi ON o.id = oi.order_id
        LEFT JOIN menu_items m ON oi.menu_item_id = m.id
        WHERE o.status IN ('placed', 'accepted', 'preparing', 'ready') 
           OR (o.status = 'collected' AND (DATE(o.updated_at) = CURDATE() OR DATE(o.created_at) = CURDATE()))
        GROUP BY o.id
        ORDER BY (CASE WHEN LOWER(u.role) = 'teacher' THEN 0 ELSE 1 END) ASC, o.created_at ASC
    ");
    $stmt->execute();
    $allKitchenOrders = $stmt->fetchAll();

    $preparingOrders = array_values(array_filter($allKitchenOrders, fn($o) => in_array($o['status'], ['placed', 'accepted', 'preparing'])));
    $readyOrders = array_values(array_filter($allKitchenOrders, fn($o) => $o['status'] === 'ready'));
    $completeOrders = array_values(array_filter($allKitchenOrders, fn($o) => $o['status'] === 'collected'));
    $activeQueue = array_merge($preparingOrders, $readyOrders);

    // 3. Fetch Weekly Sales Chart Data (Last 7 Days)
    $stmt = $pdo->prepare("
        SELECT DATE(created_at) as order_date, SUM(total_price) as daily_revenue 
        FROM orders 
        WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY) AND status != 'cancelled' AND payment_status = 'completed'
        GROUP BY DATE(created_at) 
        ORDER BY order_date ASC
    ");
    $stmt->execute();
    $salesData = $stmt->fetchAll();

    $salesChartDates = [];
    $salesChartTotals = [];
    foreach ($salesData as $row) {
        $salesChartDates[] = date('D (M d)', strtotime($row['order_date']));
        $salesChartTotals[] = (float)$row['daily_revenue'];
    }

    // 4. Fetch Top 5 Food Items for Donut Chart
    $stmt = $pdo->prepare("
        SELECT m.name, SUM(oi.quantity) as total_qty 
        FROM order_items oi 
        JOIN menu_items m ON oi.menu_item_id = m.id 
        JOIN orders o ON oi.order_id = o.id 
        WHERE o.status != 'cancelled'
        GROUP BY oi.menu_item_id 
        ORDER BY total_qty DESC 
        LIMIT 5
    ");
    $stmt->execute();
    $topFood = $stmt->fetchAll();

    $topFoodNames = [];
    $topFoodQtys = [];
    foreach ($topFood as $f) {
        $topFoodNames[] = $f['name'];
        $topFoodQtys[] = (int)$f['total_qty'];
    }

} catch (PDOException $e) {
    die("Database query error: " . $e->getMessage());
}
?>

<?php require_once __DIR__ . '/../includes/navbar.php'; ?>
<div class="menu-page-container pt-4">

<!-- Toast Alert Container -->
<div id="dashboard-toast-container" style="position: fixed; bottom: 24px; right: 24px; z-index: 9999; display: flex; flex-direction: column; gap: 8px;"></div>

<div class="container yg-container my-4">
    <!-- Header with Live Stats -->
    <div class="admin-header-row mb-4">
        <div>
            <div class="d-flex align-items-center gap-2 mb-1">
                <span class="badge" style="background: linear-gradient(135deg, #FF6B35, #E65A28); color: #fff; font-size: 11px; font-weight: 700; letter-spacing: 0.5px; padding: 4px 8px; border-radius: 6px;">ADMIN PORTAL</span>
                <h2 class="text-primary mb-0" style="font-family: var(--font-heading); font-size: clamp(1.4rem, 3vw, 1.9rem);">Kitchen Live Dashboard</h2>
            </div>
            <p class="text-secondary small mb-0" style="font-family: var(--font-body);">Manage real-time kitchen queues, priority slots, and performance metrics</p>
        </div>
        <div class="d-flex gap-2 align-items-center flex-wrap">
            <span class="badge bg-success-subtle text-success-emphasis border border-success px-3 py-2" style="border-radius: 20px; font-size: 12px;">
                <i class="bi bi-circle-fill me-1" style="font-size: 8px; animation: pulse 1.5s infinite;"></i> System Operational
            </span>
            <a href="<?php echo BASE_URL; ?>display.php" target="_blank" class="yg-btn yg-btn-outline px-3 py-2" style="font-size: 13px; border-radius: 10px;">
                <i class="bi bi-tv me-1"></i>TV Queue Display
            </a>
        </div>
    </div>

    <!-- 1. KPI Stats Responsive Cards Grid (col-12 col-sm-6 col-xl-3) -->
    <div class="row g-3 mb-4">
        <!-- Card 1: Today Revenue -->
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="admin-kpi-card">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <span class="text-secondary small fw-bold text-uppercase d-block" style="font-size: 11px; letter-spacing: 0.5px;">Today's Revenue</span>
                        <h3 class="fw-bold mb-0 text-success mt-1" style="font-family: var(--font-heading); font-size: 1.7rem;">₹<?php echo number_format($todayRevenue, 2); ?></h3>
                    </div>
                    <div class="p-3 bg-success-subtle text-success rounded-4" style="width: 52px; height: 52px; display: flex; align-items: center; justify-content: center;">
                        <i class="bi bi-currency-rupee fs-4"></i>
                    </div>
                </div>
                <div class="mt-2 text-secondary small" style="font-size: 12px;">
                    <i class="bi bi-receipt me-1"></i><?php echo $todayOrders; ?> total orders placed today
                </div>
            </div>
        </div>

        <!-- Card 2: Active Kitchen Queue -->
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="admin-kpi-card">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <span class="text-secondary small fw-bold text-uppercase d-block" style="font-size: 11px; letter-spacing: 0.5px;">Active Queue</span>
                        <h3 class="fw-bold mb-0 text-primary mt-1" style="font-family: var(--font-heading); font-size: 1.7rem;" id="kpi-active-orders-count"><?php echo $activeOrders; ?></h3>
                    </div>
                    <div class="p-3 rounded-4" style="background: rgba(255, 107, 53, 0.15); color: #FF6B35; width: 52px; height: 52px; display: flex; align-items: center; justify-content: center;">
                        <i class="bi bi-hourglass-split fs-4"></i>
                    </div>
                </div>
                <div class="mt-2 text-secondary small" style="font-size: 12px;">
                    <span class="text-danger fw-bold"><i class="bi bi-person-badge me-1"></i><?php echo $teachersWaiting; ?> Teachers</span> | <span class="text-primary"><i class="bi bi-mortarboard me-1"></i><?php echo $studentsWaiting; ?> Students</span>
                </div>
            </div>
        </div>

        <!-- Card 3: Avg Wait Time -->
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="admin-kpi-card">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <span class="text-secondary small fw-bold text-uppercase d-block" style="font-size: 11px; letter-spacing: 0.5px;">Average Wait Time</span>
                        <h3 class="fw-bold mb-0 text-warning mt-1" style="font-family: var(--font-heading); font-size: 1.7rem;"><?php echo $avgWait; ?> <span class="fs-6 fw-normal text-secondary">Mins</span></h3>
                    </div>
                    <div class="p-3 bg-warning-subtle text-warning rounded-4" style="width: 52px; height: 52px; display: flex; align-items: center; justify-content: center;">
                        <i class="bi bi-speedometer2 fs-4"></i>
                    </div>
                </div>
                <div class="mt-2 text-secondary small" style="font-size: 12px;">
                    <i class="bi bi-check-circle me-1 text-success"></i><?php echo $completedOrders; ?> completed | <?php echo $cancelledOrders; ?> cancelled
                </div>
            </div>
        </div>

        <!-- Card 4: Top Seller Food -->
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="admin-kpi-card">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <span class="text-secondary small fw-bold text-uppercase d-block" style="font-size: 11px; letter-spacing: 0.5px;">Today's Bestseller</span>
                        <h4 class="fw-bold mb-0 text-dark-emphasis mt-1 text-truncate" style="font-family: var(--font-heading); font-size: 1.25rem; max-width: 140px;">
                            <?php echo $popularItem ? sanitize($popularItem['name']) : 'N/A'; ?>
                        </h4>
                    </div>
                    <div class="p-3 bg-info-subtle text-info rounded-4" style="width: 52px; height: 52px; display: flex; align-items: center; justify-content: center;">
                        <i class="bi bi-star-fill fs-4 text-warning"></i>
                    </div>
                </div>
                <div class="mt-2 text-secondary small" style="font-size: 12px;">
                    <i class="bi bi-fire text-danger me-1"></i><?php echo $popularItem ? $popularItem['total_qty'] . ' orders today' : 'No sales yet'; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- 2. Interactive Charts Row -->
    <div class="row g-4 mb-4">
        <!-- Left: Sales Revenue Trend -->
        <div class="col-12 col-lg-8">
            <div class="card-glass p-3 p-md-4 h-100" style="border-radius: var(--border-radius-lg);">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="text-primary mb-0 fw-bold" style="font-family: var(--font-heading);"><i class="bi bi-graph-up me-2"></i>Weekly Revenue Trend</h5>
                    <span class="badge bg-secondary-subtle text-secondary-emphasis" style="border-radius: 6px;">Last 7 Days</span>
                </div>
                <div style="height: 240px; position: relative;">
                    <canvas id="revenueChart"></canvas>
                </div>
            </div>
        </div>

        <!-- Right: Top 5 Items Distribution -->
        <div class="col-12 col-lg-4">
            <div class="card-glass p-3 p-md-4 h-100" style="border-radius: var(--border-radius-lg);">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="text-primary mb-0 fw-bold" style="font-family: var(--font-heading);"><i class="bi bi-pie-chart me-2"></i>Popular Items</h5>
                    <span class="badge bg-secondary-subtle text-secondary-emphasis" style="border-radius: 6px;">Top 5</span>
                </div>
                <div style="height: 240px; position: relative;">
                    <canvas id="popularFoodChart"></canvas>
                </div>
            </div>
        </div>
    </div>

    <!-- 3. Live 3-Stage Horizontal Kitchen Workflow (Preparing | Ready | Complete) -->
    <div class="row g-3 g-xl-4 mb-5" id="kitchen-kanban-board">

        <!-- ══════════════════════════════════════════════════════════════
             SECTION 1: 🍳 PREPARING (Cooking & In Kitchen)
             ══════════════════════════════════════════════════════════════ -->
        <div class="col-12 col-lg-4">
            <div class="card-glass p-3 p-xl-4 h-100" style="border-radius: var(--border-radius-lg); border-top: 4px solid #F59E0B; background: var(--bg-card);">
                <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom" style="border-color: rgba(245,158,11,0.2) !important;">
                    <div class="d-flex align-items-center gap-2">
                        <div style="width: 36px; height: 36px; border-radius: 10px; background: rgba(245,158,11,0.15); display: flex; align-items: center; justify-content: center; color: #F59E0B;">
                            <i class="bi bi-fire fs-5"></i>
                        </div>
                        <div>
                            <h5 class="mb-0 fw-bold text-primary" style="font-family: var(--font-heading); font-size: 1.15rem;">Preparing</h5>
                            <span class="text-secondary small" style="font-size: 11.5px;">Cooking & Packing</span>
                        </div>
                    </div>
                    <span class="badge" id="count-badge-preparing" style="background: rgba(245,158,11,0.15); color: #F59E0B; border: 1px solid rgba(245,158,11,0.3); font-size: 12px; font-weight: 700; border-radius: 20px; padding: 5px 12px;">
                        <?php echo count($preparingOrders); ?> Orders
                    </span>
                </div>

                <div class="kanban-cards-container d-flex flex-column gap-3" id="kanban-column-preparing">
                    <div class="text-center text-secondary py-5 <?php echo count($preparingOrders) > 0 ? 'd-none' : ''; ?>" id="empty-preparing">
                        <i class="bi bi-check2-all text-muted" style="font-size: 2.2rem;"></i>
                        <p class="small fw-semibold mt-2 mb-0">No orders being prepared</p>
                    </div>

                    <?php foreach ($preparingOrders as $ord): ?>
                        <?php $isTeacher = ($ord['role'] === 'teacher'); ?>
                        <?php $cardClass = $isTeacher ? 'mobile-card-teacher' : 'mobile-card-student'; ?>
                        <div class="mobile-queue-card <?php echo $cardClass; ?> kanban-order-card" id="order-card-<?php echo $ord['id']; ?>" data-order-id="<?php echo $ord['id']; ?>" data-token="<?php echo sanitize($ord['token_number']); ?>">
                            <div class="d-flex justify-content-between align-items-start mb-2">
                                <div class="d-flex align-items-center gap-2">
                                    <?php if ($isTeacher): ?>
                                        <span class="token-badge-teacher">#<?php echo sanitize($ord['token_number']); ?></span>
                                        <span class="badge" style="background: linear-gradient(135deg, #2563EB, #3B82F6) !important; color: #FFFFFF !important; font-weight: 700; border-radius: 6px; padding: 4px 8px; font-size: 11px;">
                                            <i class="bi bi-person-badge-fill me-1"></i>Teacher
                                        </span>
                                    <?php else: ?>
                                        <span class="token-badge-student">#<?php echo sanitize($ord['token_number']); ?></span>
                                        <span class="badge" style="background: linear-gradient(135deg, #F59E0B, #F97316) !important; color: #FFFFFF !important; font-weight: 700; border-radius: 6px; padding: 4px 8px; font-size: 11px;">
                                            <i class="bi bi-mortarboard-fill me-1"></i>Student
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <span class="pickup-slot small"><i class="bi bi-clock me-1"></i><?php echo date('h:i A', strtotime($ord['pickup_time'])); ?></span>
                            </div>

                            <div class="mb-2">
                                <strong class="customer-name d-block"><?php echo sanitize($ord['full_name'] ?? $ord['username']); ?></strong>
                                <?php if (!empty($ord['item_summary'])): ?>
                                    <div class="text-secondary small mt-1" style="font-size: 12.5px; line-height: 1.4;">
                                        <i class="bi bi-basket me-1 text-primary"></i><?php echo sanitize($ord['item_summary']); ?>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <div class="d-flex justify-content-between align-items-center py-2 border-top border-bottom my-2" style="border-color: rgba(0,0,0,0.08) !important;">
                                <span class="fw-bold" style="color: #15803D; font-size: 0.95rem;">₹<?php echo number_format($ord['total_price'], 2); ?></span>
                                <span class="badge" style="<?php echo $ord['payment_status'] === 'completed' ? 'background: #DCFCE7; color: #166534; border: 1px solid #BBF7D0;' : 'background: #FEF3C7; color: #92400E; border: 1px solid #FDE68A;'; ?> font-weight: 700; border-radius: 6px; padding: 3px 7px; font-size: 10.5px;">
                                    <?php echo ucfirst($ord['payment_status']); ?> (<?php echo strtoupper($ord['payment_method']); ?>)
                                </span>
                            </div>

                            <div class="d-flex gap-2 mt-2 card-actions-wrap" id="actions-order-<?php echo $ord['id']; ?>">
                                <button type="button" onclick="updateOrderStatus(event, <?php echo $ord['id']; ?>, 'ready', '<?php echo sanitize($ord['token_number']); ?>')" class="btn btn-action-ready flex-grow-1" data-order-action-btn="<?php echo $ord['id']; ?>">
                                    <i class="bi bi-bell-fill me-1"></i>Mark Ready
                                </button>
                                <button type="button" onclick="updateOrderStatus(event, <?php echo $ord['id']; ?>, 'cancelled', '<?php echo sanitize($ord['token_number']); ?>')" class="btn btn-action-cancel px-2" data-order-action-btn="<?php echo $ord['id']; ?>" title="Cancel Order">
                                    <i class="bi bi-x-circle"></i>
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <!-- ══════════════════════════════════════════════════════════════
             SECTION 2: 🔔 READY (Waiting for Pickup)
             ══════════════════════════════════════════════════════════════ -->
        <div class="col-12 col-lg-4">
            <div class="card-glass p-3 p-xl-4 h-100" style="border-radius: var(--border-radius-lg); border-top: 4px solid #10B981; background: var(--bg-card);">
                <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom" style="border-color: rgba(16,185,129,0.2) !important;">
                    <div class="d-flex align-items-center gap-2">
                        <div style="width: 36px; height: 36px; border-radius: 10px; background: rgba(16,185,129,0.15); display: flex; align-items: center; justify-content: center; color: #10B981;">
                            <i class="bi bi-bell-fill fs-5"></i>
                        </div>
                        <div>
                            <h5 class="mb-0 fw-bold text-primary" style="font-family: var(--font-heading); font-size: 1.15rem;">Ready</h5>
                            <span class="text-secondary small" style="font-size: 11.5px;">Waiting for Customer Pickup</span>
                        </div>
                    </div>
                    <span class="badge" id="count-badge-ready" style="background: rgba(16,185,129,0.15); color: #10B981; border: 1px solid rgba(16,185,129,0.3); font-size: 12px; font-weight: 700; border-radius: 20px; padding: 5px 12px;">
                        <?php echo count($readyOrders); ?> Orders
                    </span>
                </div>

                <div class="kanban-cards-container d-flex flex-column gap-3" id="kanban-column-ready">
                    <div class="text-center text-secondary py-5 <?php echo count($readyOrders) > 0 ? 'd-none' : ''; ?>" id="empty-ready">
                        <i class="bi bi-bell-slash text-muted" style="font-size: 2.2rem;"></i>
                        <p class="small fw-semibold mt-2 mb-0">No orders waiting for pickup</p>
                    </div>

                    <?php foreach ($readyOrders as $ord): ?>
                        <?php $isTeacher = ($ord['role'] === 'teacher'); ?>
                        <?php $cardClass = $isTeacher ? 'mobile-card-teacher' : 'mobile-card-student'; ?>
                        <div class="mobile-queue-card <?php echo $cardClass; ?> kanban-order-card" id="order-card-<?php echo $ord['id']; ?>" data-order-id="<?php echo $ord['id']; ?>" data-token="<?php echo sanitize($ord['token_number']); ?>">
                            <div class="d-flex justify-content-between align-items-start mb-2">
                                <div class="d-flex align-items-center gap-2">
                                    <?php if ($isTeacher): ?>
                                        <span class="token-badge-teacher">#<?php echo sanitize($ord['token_number']); ?></span>
                                        <span class="badge" style="background: linear-gradient(135deg, #2563EB, #3B82F6) !important; color: #FFFFFF !important; font-weight: 700; border-radius: 6px; padding: 4px 8px; font-size: 11px;">
                                            <i class="bi bi-person-badge-fill me-1"></i>Teacher
                                        </span>
                                    <?php else: ?>
                                        <span class="token-badge-student">#<?php echo sanitize($ord['token_number']); ?></span>
                                        <span class="badge" style="background: linear-gradient(135deg, #F59E0B, #F97316) !important; color: #FFFFFF !important; font-weight: 700; border-radius: 6px; padding: 4px 8px; font-size: 11px;">
                                            <i class="bi bi-mortarboard-fill me-1"></i>Student
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <span class="badge bg-success-subtle text-success border border-success px-2 py-1" style="font-size: 11px; border-radius: 6px;"><i class="bi bi-bell-fill me-1"></i>Ready</span>
                            </div>

                            <div class="mb-2">
                                <strong class="customer-name d-block"><?php echo sanitize($ord['full_name'] ?? $ord['username']); ?></strong>
                                <?php if (!empty($ord['item_summary'])): ?>
                                    <div class="text-secondary small mt-1" style="font-size: 12.5px; line-height: 1.4;">
                                        <i class="bi bi-basket me-1 text-primary"></i><?php echo sanitize($ord['item_summary']); ?>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <div class="d-flex justify-content-between align-items-center py-2 border-top border-bottom my-2" style="border-color: rgba(0,0,0,0.08) !important;">
                                <span class="fw-bold" style="color: #15803D; font-size: 0.95rem;">₹<?php echo number_format($ord['total_price'], 2); ?></span>
                                <span class="small pickup-slot"><i class="bi bi-clock me-1"></i>Slot: <?php echo date('h:i A', strtotime($ord['pickup_time'])); ?></span>
                            </div>

                            <div class="d-flex gap-2 mt-2 card-actions-wrap" id="actions-order-<?php echo $ord['id']; ?>">
                                <button type="button" onclick="updateOrderStatus(event, <?php echo $ord['id']; ?>, 'collected', '<?php echo sanitize($ord['token_number']); ?>')" class="btn btn-action-accept flex-grow-1" data-order-action-btn="<?php echo $ord['id']; ?>">
                                    <i class="bi bi-bag-check-fill me-1"></i>Mark Complete
                                </button>
                                <button type="button" onclick="updateOrderStatus(event, <?php echo $ord['id']; ?>, 'cancelled', '<?php echo sanitize($ord['token_number']); ?>')" class="btn btn-action-cancel px-2" data-order-action-btn="<?php echo $ord['id']; ?>" title="Cancel Order">
                                    <i class="bi bi-x-circle"></i>
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <!-- ══════════════════════════════════════════════════════════════
             SECTION 3: ✅ COMPLETE (Picked Up Today)
             ══════════════════════════════════════════════════════════════ -->
        <div class="col-12 col-lg-4">
            <div class="card-glass p-3 p-xl-4 h-100" style="border-radius: var(--border-radius-lg); border-top: 4px solid #3B82F6; background: var(--bg-card);">
                <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom" style="border-color: rgba(59,130,246,0.2) !important;">
                    <div class="d-flex align-items-center gap-2">
                        <div style="width: 36px; height: 36px; border-radius: 10px; background: rgba(59,130,246,0.15); display: flex; align-items: center; justify-content: center; color: #3B82F6;">
                            <i class="bi bi-check2-circle fs-5"></i>
                        </div>
                        <div>
                            <h5 class="mb-0 fw-bold text-primary" style="font-family: var(--font-heading); font-size: 1.15rem;">Complete</h5>
                            <span class="text-secondary small" style="font-size: 11.5px;">Picked Up Today</span>
                        </div>
                    </div>
                    <span class="badge" id="count-badge-complete" style="background: rgba(59,130,246,0.15); color: #3B82F6; border: 1px solid rgba(59,130,246,0.3); font-size: 12px; font-weight: 700; border-radius: 20px; padding: 5px 12px;">
                        <?php echo count($completeOrders); ?> Orders
                    </span>
                </div>

                <div class="kanban-cards-container d-flex flex-column gap-3" id="kanban-column-complete" style="max-height: 650px; overflow-y: auto;">
                    <div class="text-center text-secondary py-5 <?php echo count($completeOrders) > 0 ? 'd-none' : ''; ?>" id="empty-complete">
                        <i class="bi bi-inbox text-muted" style="font-size: 2.2rem;"></i>
                        <p class="small fw-semibold mt-2 mb-0">No completed orders yet today</p>
                    </div>

                    <?php foreach ($completeOrders as $ord): ?>
                        <?php $isTeacher = ($ord['role'] === 'teacher'); ?>
                        <?php $cardClass = $isTeacher ? 'mobile-card-teacher' : 'mobile-card-student'; ?>
                        <div class="mobile-queue-card <?php echo $cardClass; ?> kanban-order-card opacity-75" id="order-card-<?php echo $ord['id']; ?>" data-order-id="<?php echo $ord['id']; ?>" data-token="<?php echo sanitize($ord['token_number']); ?>">
                            <div class="d-flex justify-content-between align-items-start mb-2">
                                <div class="d-flex align-items-center gap-2">
                                    <?php if ($isTeacher): ?>
                                        <span class="token-badge-teacher">#<?php echo sanitize($ord['token_number']); ?></span>
                                    <?php else: ?>
                                        <span class="token-badge-student">#<?php echo sanitize($ord['token_number']); ?></span>
                                    <?php endif; ?>
                                </div>
                                <span class="badge bg-success text-white px-2 py-1" style="font-size: 11px; border-radius: 6px;"><i class="bi bi-check2 me-1"></i>Collected</span>
                            </div>

                            <div class="mb-1">
                                <strong class="customer-name d-block"><?php echo sanitize($ord['full_name'] ?? $ord['username']); ?></strong>
                                <?php if (!empty($ord['item_summary'])): ?>
                                    <div class="text-secondary small mt-1" style="font-size: 12px; line-height: 1.3;">
                                        <i class="bi bi-basket me-1 text-primary"></i><?php echo sanitize($ord['item_summary']); ?>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <div class="d-flex justify-content-between align-items-center pt-2 mt-2 border-top" style="border-color: rgba(0,0,0,0.08) !important;">
                                <span class="fw-bold text-success" style="font-size: 0.95rem;">₹<?php echo number_format($ord['total_price'], 2); ?></span>
                                <span class="small text-muted" style="font-size: 11px;"><i class="bi bi-check-circle me-1"></i><?php echo date('h:i A', strtotime($ord['updated_at'] ?: $ord['created_at'])); ?></span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

    </div>
</div>

<script>
// 1. Interactive Toast Notification
function showDashboardToast(message, type = 'success') {
    const container = document.getElementById('dashboard-toast-container');
    if (!container) return;
    
    const toast = document.createElement('div');
    const isSuccess = type === 'success';
    toast.style.cssText = `
        background: ${isSuccess ? 'linear-gradient(135deg, #10B981, #059669)' : 'linear-gradient(135deg, #EF4444, #DC2626)'};
        color: #fff;
        padding: 12px 20px;
        border-radius: 12px;
        box-shadow: 0 8px 24px rgba(0, 0, 0, 0.35);
        display: flex;
        align-items: center;
        gap: 10px;
        font-family: var(--font-body);
        font-size: 14px;
        font-weight: 600;
        z-index: 9999;
        transition: all 0.3s ease;
        opacity: 0;
        transform: translateY(10px);
    `;
    
    toast.innerHTML = `
        <i class="bi ${isSuccess ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill'} fs-5"></i>
        <span>${message}</span>
    `;
    
    container.appendChild(toast);
    
    // Trigger animation
    requestAnimationFrame(() => {
        toast.style.opacity = '1';
        toast.style.transform = 'translateY(0)';
    });
    
    // Auto remove after 3.5s
    setTimeout(() => {
        toast.style.opacity = '0';
        toast.style.transform = 'translateY(10px)';
        setTimeout(() => toast.remove(), 300);
    }, 3500);
}

// 2. Update Kanban Column Counters & Empty States
function updateAllKanbanCounters() {
    const prepCards = document.querySelectorAll('#kanban-column-preparing .kanban-order-card').length;
    const readyCards = document.querySelectorAll('#kanban-column-ready .kanban-order-card').length;
    const compCards = document.querySelectorAll('#kanban-column-complete .kanban-order-card').length;
    
    const badgePrep = document.getElementById('count-badge-preparing');
    const badgeReady = document.getElementById('count-badge-ready');
    const badgeComp = document.getElementById('count-badge-complete');
    
    if (badgePrep) badgePrep.innerText = `${prepCards} Orders`;
    if (badgeReady) badgeReady.innerText = `${readyCards} Orders`;
    if (badgeComp) badgeComp.innerText = `${compCards} Orders`;
    
    const emptyPrep = document.getElementById('empty-preparing');
    const emptyReady = document.getElementById('empty-ready');
    const emptyComp = document.getElementById('empty-complete');
    
    if (emptyPrep) emptyPrep.classList.toggle('d-none', prepCards > 0);
    if (emptyReady) emptyReady.classList.toggle('d-none', readyCards > 0);
    if (emptyComp) emptyComp.classList.toggle('d-none', compCards > 0);
    
    // Update KPI active queue count
    const kpi = document.getElementById('kpi-active-orders-count');
    if (kpi) kpi.innerText = prepCards + readyCards;
}

// 3. AJAX Order Status Handler with Seamless Column Transition
async function updateOrderStatus(e, orderId, action, token) {
    if (e) e.preventDefault();
    
    if (action === 'cancelled') {
        if (!confirm(`Are you sure you want to cancel order #${token} and refund the user?`)) {
            return;
        }
    }
    
    // Set loading state on clicked buttons
    const actionButtons = document.querySelectorAll(`[data-order-action-btn="${orderId}"]`);
    actionButtons.forEach(btn => {
        btn.disabled = true;
        btn.dataset.prevHtml = btn.innerHTML;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>';
    });
    
    try {
        const response = await fetch(`dashboard.php?action=${encodeURIComponent(action)}&order_id=${encodeURIComponent(orderId)}&ajax=1`, {
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            }
        });
        
        const result = await response.json();
        
        if (result.success) {
            showDashboardToast(result.message, 'success');
            
            const card = document.getElementById(`order-card-${orderId}`);
            
            if (action === 'cancelled') {
                if (card) {
                    card.style.transition = 'all 0.35s ease';
                    card.style.opacity = '0';
                    card.style.transform = 'scale(0.92)';
                    setTimeout(() => {
                        card.remove();
                        updateAllKanbanCounters();
                    }, 350);
                }
            } else if (action === 'ready') {
                if (card) {
                    // Update actions inside card to Mark Complete & Cancel
                    const actionsWrap = document.getElementById(`actions-order-${orderId}`);
                    if (actionsWrap) {
                        actionsWrap.innerHTML = `
                            <button type="button" onclick="updateOrderStatus(event, ${orderId}, 'collected', '${token}')" class="btn btn-action-accept flex-grow-1" data-order-action-btn="${orderId}">
                                <i class="bi bi-bag-check-fill me-1"></i>Mark Complete
                            </button>
                            <button type="button" onclick="updateOrderStatus(event, ${orderId}, 'cancelled', '${token}')" class="btn btn-action-cancel px-2" data-order-action-btn="${orderId}" title="Cancel Order">
                                <i class="bi bi-x-circle"></i>
                            </button>
                        `;
                    }
                    // Transition card smoothly into Ready column
                    card.style.transition = 'all 0.25s ease';
                    card.style.opacity = '0';
                    card.style.transform = 'scale(0.95)';
                    setTimeout(() => {
                        const readyCol = document.getElementById('kanban-column-ready');
                        if (readyCol) {
                            readyCol.appendChild(card);
                            card.style.opacity = '1';
                            card.style.transform = 'scale(1)';
                        }
                        updateAllKanbanCounters();
                    }, 250);
                }
            } else if (action === 'collected') {
                if (card) {
                    // Remove action buttons and add collected styling
                    const actionsWrap = document.getElementById(`actions-order-${orderId}`);
                    if (actionsWrap) {
                        actionsWrap.remove();
                    }
                    card.classList.add('opacity-75');
                    card.style.transition = 'all 0.25s ease';
                    card.style.opacity = '0';
                    card.style.transform = 'scale(0.95)';
                    setTimeout(() => {
                        const completeCol = document.getElementById('kanban-column-complete');
                        if (completeCol) {
                            const firstChild = completeCol.querySelector('.kanban-order-card');
                            if (firstChild) {
                                completeCol.insertBefore(card, firstChild);
                            } else {
                                completeCol.appendChild(card);
                            }
                            card.style.opacity = '0.75';
                            card.style.transform = 'scale(1)';
                        }
                        updateAllKanbanCounters();
                    }, 250);
                }
            }
        } else {
            showDashboardToast(result.message || 'Failed to update order status.', 'error');
            actionButtons.forEach(btn => {
                btn.disabled = false;
                if (btn.dataset.prevHtml) btn.innerHTML = btn.dataset.prevHtml;
            });
        }
    } catch (err) {
        showDashboardToast('Network error while updating order.', 'error');
        actionButtons.forEach(btn => {
            btn.disabled = false;
            if (btn.dataset.prevHtml) btn.innerHTML = btn.dataset.prevHtml;
        });
    }
}

document.addEventListener('DOMContentLoaded', function() {
    // 1. Weekly Revenue Line Chart
    const ctxRevenue = document.getElementById('revenueChart').getContext('2d');
    new Chart(ctxRevenue, {
        type: 'line',
        data: {
            labels: <?php echo json_encode($salesChartDates); ?>,
            datasets: [{
                label: 'Revenue (₹)',
                data: <?php echo json_encode($salesChartTotals); ?>,
                borderColor: '#FF6B35',
                backgroundColor: 'rgba(255, 107, 53, 0.15)',
                borderWidth: 3,
                fill: true,
                tension: 0.3,
                pointBackgroundColor: '#FF6B35',
                pointRadius: 4
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    grid: { color: 'rgba(148, 163, 184, 0.1)' }
                },
                x: {
                    grid: { display: false }
                }
            }
        }
    });

    // 2. Top Food Items Pie Chart
    const ctxFood = document.getElementById('popularFoodChart').getContext('2d');
    new Chart(ctxFood, {
        type: 'doughnut',
        data: {
            labels: <?php echo json_encode($topFoodNames); ?>,
            datasets: [{
                data: <?php echo json_encode($topFoodQtys); ?>,
                backgroundColor: [
                    '#FF6B35',
                    '#10b981',
                    '#f59e0b',
                    '#ef4444',
                    '#0ea5e9'
                ],
                borderWidth: 0
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    position: 'bottom',
                    labels: { boxWidth: 12, padding: 15 }
                }
            }
        }
    });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>