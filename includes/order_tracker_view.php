<?php
/**
 * Shared Order Tracker View Component
 * College Canteen Ordering & Management System
 */

// Safety check
if (count(get_included_files()) === 1) {
    http_response_code(403);
    exit('Direct access not permitted.');
}

require_once __DIR__ . '/auth_helper.php';
require_once __DIR__ . '/inventory_helper.php';

use chillerlan\QRCode\QRCode;

$orderId = (int)($_GET['id'] ?? 0);
if ($orderId <= 0) {
    echo "
    <div class='container py-5 d-flex justify-content-center'>
        <div class='card-glass p-5 text-center' style='max-width: 480px; width: 100%;'>
            <i class='bi bi-exclamation-triangle text-warning' style='font-size: 3rem;'></i>
            <h3 class='fw-bold text-primary mt-3 mb-2'>Invalid Order ID</h3>
            <p class='text-secondary small mb-4'>The tracking link is broken or the requested order ID is invalid. Please check your order history.</p>
            <a href='dashboard.php' class='btn btn-primary w-100' style='border-radius: 12px;'>Back to Dashboard</a>
        </div>
    </div>";
    return;
}

try {
    // 1. Fetch Order Details
    $stmt = $pdo->prepare("
        SELECT o.*, u.role, 
               u.email AS email, 
               COALESCE(s.college_id, t.college_id) AS username,
               u.name AS full_name
         FROM orders o 
         JOIN users u ON o.user_id = u.user_id 
         LEFT JOIN students s ON u.user_id = s.user_id AND u.role = 'STUDENT'
         LEFT JOIN teachers t ON u.user_id = t.user_id AND u.role = 'TEACHER'
         WHERE o.id = ?
    ");
    $stmt->execute([$orderId]);
    $order = $stmt->fetch();

    if (!$order) {
        echo "
        <div class='container py-5 d-flex justify-content-center'>
            <div class='card-glass p-5 text-center' style='max-width: 480px; width: 100%;'>
                <i class='bi bi-question-circle text-danger' style='font-size: 3rem;'></i>
                <h3 class='fw-bold text-primary mt-3 mb-2'>Order Not Found</h3>
                <p class='text-secondary small mb-4'>We couldn't find any order matching this ID. It may have been deleted or archived.</p>
                <a href='dashboard.php' class='btn btn-primary w-100' style='border-radius: 12px;'>Back to Dashboard</a>
            </div>
        </div>";
        return;
    }

    // Security: Only order owner or admin can track
    if ($_SESSION['user_role'] !== 'admin' && (int)$order['user_id'] !== (int)$_SESSION['user_id']) {
        echo "<div class='container text-center py-5'><h4>Access Denied.</h4><a href='dashboard.php'>Back to Dashboard</a></div>";
        return;
    }

    // 2. Handle order cancellation by user (Only allowed if status is 'placed')
    if (isset($_POST['cancel_order']) && $order['status'] === 'placed') {
        // Validate CSRF
        if (!isset($_POST['csrf_token']) || !validateCSRFToken($_POST['csrf_token'])) {
            die("CSRF Token validation failed.");
        }

        $reason = sanitize($_POST['cancel_reason'] ?? 'Cancelled by customer');
        
        $pdo->beginTransaction();
        
        // Update order status
        $stmtCancel = $pdo->prepare("UPDATE orders SET status = 'cancelled', cancellation_reason = ? WHERE id = ?");
        $stmtCancel->execute([$reason, $orderId]);
        
        // Refund Wallet if paid via wallet
        if ($order['payment_method'] === 'wallet' && $order['payment_status'] === 'completed') {
            $walletTable = ($order['role'] === 'teacher') ? 'teachers' : 'students';
            $stmtRefund = $pdo->prepare("UPDATE $walletTable SET wallet_balance = wallet_balance + ? WHERE user_id = ?");
            $stmtRefund->execute([$order['total_price'], $order['user_id']]);
            
            $stmtPayStatus = $pdo->prepare("UPDATE orders SET payment_status = 'refunded' WHERE id = ?");
            $stmtPayStatus->execute([$orderId]);
        }
        
        // Refund inventory items
        refundInventoryForOrder($pdo, $orderId);
        
        // Log Audit
        logAudit($pdo, $_SESSION['user_id'], "Cancelled order #{$orderId}. Refunded inventory & wallet if applicable.");
        
        $pdo->commit();
        
        header("Location: track.php?id=" . $orderId . "&cancelled=1");
        exit();
    }

    // 3. Calculate Estimated Waiting Time (Minutes)
    // Sum prep_time of active orders ahead in the priority queue
    // Priority order: pickup_time ASC, user_priority ASC, created_at ASC
    $stmtWait = $pdo->prepare("
        SELECT COALESCE(SUM(m.prep_time * oi.quantity), 0) AS wait_time 
        FROM orders o
        JOIN order_items oi ON oi.order_id = o.id
        JOIN menu_items m ON oi.menu_item_id = m.id
        WHERE o.status IN ('placed', 'accepted', 'preparing')
          AND (
              o.pickup_time < ?
              OR (o.pickup_time = ? AND o.queue_priority < ?)
              OR (o.pickup_time = ? AND o.queue_priority = ? AND o.created_at < ?)
          )
    ");
    
    $stmtWait->execute([
        $order['pickup_time'],
        $order['pickup_time'],
        $order['queue_priority'],
        $order['pickup_time'],
        $order['queue_priority'],
        $order['created_at']
    ]);
    
    $waitingAhead = (int)$stmtWait->fetch()['wait_time'];
    
    // Add current order's preparation time
    $stmtCurrentPrep = $pdo->prepare("
        SELECT SUM(m.prep_time * oi.quantity) AS prep_time 
        FROM order_items oi 
        JOIN menu_items m ON oi.menu_item_id = m.id 
        WHERE oi.order_id = ?
    ");
    $stmtCurrentPrep->execute([$orderId]);
    $currentPrep = (int)$stmtCurrentPrep->fetch()['prep_time'];
    
    $estWaitTime = $waitingAhead + $currentPrep;

    // 4. Fetch Order Items
    $stmtItems = $pdo->prepare("
        SELECT oi.*, m.name, m.image_path, m.is_veg 
        FROM order_items oi 
        JOIN menu_items m ON oi.menu_item_id = m.id 
        WHERE oi.order_id = ?
    ");
    $stmtItems->execute([$orderId]);
    $orderItems = $stmtItems->fetchAll();

    // 5. Generate secure QR code data URI
    $qrData = json_encode([
        'token' => $order['token_number'],
        'order_id' => $order['id'],
        'total' => $order['total_price'],
        'pay_status' => $order['payment_status'],
        'signature' => hash_hmac('sha256', $order['token_number'] . '|' . $order['id'], 'canteen_secret_key')
    ]);
    
    $qrcode = new QRCode();
    $qrSvgURI = $qrcode->render($qrData);

} catch (PDOException $e) {
    error_log("Tracking page DB error: " . $e->getMessage());
    echo "
    <div class='container py-5 d-flex justify-content-center'>
        <div class='card-glass p-5 text-center' style='max-width: 480px; width: 100%;'>
            <i class='bi bi-exclamation-octagon text-danger' style='font-size: 3rem;'></i>
            <h3 class='fw-bold text-primary mt-3 mb-2'>Error Loading Tracking</h3>
            <p class='text-secondary small mb-4'>An unexpected database error occurred while fetching order status.</p>
            <a href='dashboard.php' class='btn btn-primary w-100' style='border-radius: 12px;'>Back to Dashboard</a>
        </div>
    </div>";
    return;
}
?>

<?php
$statusTitles = [
    'placed' => 'Ordered',
    'accepted' => 'Accepted by Kitchen',
    'preparing' => 'Preparing in Kitchen',
    'ready' => 'Ready for Pickup',
    'collected' => 'Order Collected',
    'cancelled' => 'Order Cancelled'
];
$currentStatusTitle = $statusTitles[$order['status']] ?? ucfirst($order['status']);
?>

<div class="track-page-wrapper">
    <div class="track-container">
        
        <!-- ═══════════ 1. LIVE ORDER STATUS CARD ═══════════ -->
        <div class="tracker-card card-glass track-card-status">
            <!-- Header: Title + Token Number + Badge -->
            <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                <div>
                    <h4 class="mb-1 text-primary fw-bold" style="font-family: var(--font-primary, 'Poppins', sans-serif); font-size: 20px;">Live Order Status</h4>
                    <span class="text-secondary small fw-medium">Token Number: <strong class="text-primary fw-bold"><?php echo sanitize($order['token_number']); ?></strong></span>
                </div>
                <span class="status-badge status-<?php echo $order['status']; ?>" id="live-status-badge">
                    <?php echo ucfirst($order['status']); ?>
                </span>
            </div>

            <!-- Current Status Highlight Box -->
            <div class="current-status-banner mb-3">
                <div class="d-flex align-items-center gap-3">
                    <span class="status-pulse-dot"></span>
                    <div>
                        <span class="current-status-label">CURRENT STATUS</span>
                        <div class="current-status-val" id="current-status-text"><?php echo $currentStatusTitle; ?></div>
                    </div>
                </div>
            </div>

            <!-- 5-Step Order Progress Timeline -->
            <div class="yg-timeline-container">
                <div class="yg-timeline-track">
                    <div class="yg-timeline-line-bg"></div>
                    <div id="progress-bar-line" class="yg-timeline-line-active" style="width: 0%;"></div>
                </div>
                <div class="yg-timeline-steps">
                    <!-- Step 1: Ordered -->
                    <div class="yg-timeline-step" id="step-placed">
                        <div class="yg-timeline-node-wrap">
                            <div class="yg-timeline-node" id="node-placed">
                                <i class="bi bi-file-earmark-check"></i>
                            </div>
                        </div>
                        <div class="yg-timeline-content">
                            <span class="yg-timeline-label">Ordered</span>
                            <span class="yg-timeline-sub">Order submitted</span>
                        </div>
                    </div>
                    <!-- Step 2: Accepted -->
                    <div class="yg-timeline-step" id="step-accepted">
                        <div class="yg-timeline-node-wrap">
                            <div class="yg-timeline-node" id="node-accepted">
                                <i class="bi bi-patch-check"></i>
                            </div>
                        </div>
                        <div class="yg-timeline-content">
                            <span class="yg-timeline-label">Accepted</span>
                            <span class="yg-timeline-sub">Kitchen confirmed</span>
                        </div>
                    </div>
                    <!-- Step 3: Preparing -->
                    <div class="yg-timeline-step" id="step-preparing">
                        <div class="yg-timeline-node-wrap">
                            <div class="yg-timeline-node" id="node-preparing">
                                <i class="bi bi-fire"></i>
                            </div>
                        </div>
                        <div class="yg-timeline-content">
                            <span class="yg-timeline-label">Preparing</span>
                            <span class="yg-timeline-sub">Cooking in progress</span>
                        </div>
                    </div>
                    <!-- Step 4: Ready -->
                    <div class="yg-timeline-step" id="step-ready">
                        <div class="yg-timeline-node-wrap">
                            <div class="yg-timeline-node" id="node-ready">
                                <i class="bi bi-bag-check"></i>
                            </div>
                        </div>
                        <div class="yg-timeline-content">
                            <span class="yg-timeline-label">Ready</span>
                            <span class="yg-timeline-sub">Ready for pickup</span>
                        </div>
                    </div>
                    <!-- Step 5: Collected -->
                    <div class="yg-timeline-step" id="step-collected">
                        <div class="yg-timeline-node-wrap">
                            <div class="yg-timeline-node" id="node-collected">
                                <i class="bi bi-check2-all"></i>
                            </div>
                        </div>
                        <div class="yg-timeline-content">
                            <span class="yg-timeline-label">Collected</span>
                            <span class="yg-timeline-sub">Order completed</span>
                        </div>
                    </div>
                </div>
            </div>

            <?php if ($order['status'] === 'cancelled'): ?>
                <div class="alert alert-danger mt-3 mb-0 border border-danger rounded-3" style="background: rgba(239, 68, 68, 0.1); border-color: rgba(239, 68, 68, 0.2) !important;">
                    <h6 class="fw-bold mb-1" style="color: #EF4444 !important;"><i class="bi bi-x-circle-fill me-2"></i>Order Cancelled</h6>
                    <span class="small text-secondary">Reason: <?php echo sanitize($order['cancellation_reason']); ?></span>
                </div>
            <?php endif; ?>
        </div>

        <!-- ═══════════ 2. DIGITAL RECEIPT TOKEN CARD ═══════════ -->
        <div class="tracker-card card-glass text-center receipt-card track-card-receipt">
            <!-- Header -->
            <div class="receipt-header border-bottom pb-3 mb-3 border-secondary border-opacity-10">
                <div class="receipt-card-tag">DIGITAL RECEIPT TOKEN</div>
                <h1 class="token-number-display" id="token-display"><?php echo sanitize($order['token_number']); ?></h1>
                <div class="pickup-time-pill mt-1">
                    <i class="bi bi-clock-history me-1 text-primary"></i>
                    <span>Pickup at <strong><?php echo date('h:i A', strtotime($order['pickup_time'])); ?></strong></span>
                </div>
            </div>

            <!-- QR Code Container -->
            <div class="qr-code-section">
                <div class="qr-code-box">
                    <img src="<?php echo $qrSvgURI; ?>" alt="Verification QR Code" class="qr-code-img">
                </div>
                <p class="qr-instructions">
                    Show this QR code at the counter to verify payment and collect your food.
                </p>
            </div>

            <!-- Estimated Waiting Time -->
            <div class="est-wait-box">
                <div class="est-wait-label">
                    <i class="bi bi-hourglass-split me-1"></i> ESTIMATED WAITING TIME
                </div>
                <div class="est-wait-val" id="wait-time-display"><?php echo $estWaitTime; ?> min</div>
            </div>
        </div>

        <!-- ═══════════ 3. ORDER SUMMARY & PAYMENT DETAILS CARD ═══════════ -->
        <div class="tracker-card card-glass track-card-summary">
            <!-- Order Summary Header -->
            <div class="summary-card-header">
                <h5 class="summary-card-title">
                    <i class="bi bi-receipt-cutoff text-primary"></i> ORDER SUMMARY
                </h5>
                <span class="badge bg-secondary-subtle text-secondary fw-semibold">
                    <?php echo count($orderItems); ?> <?php echo count($orderItems) === 1 ? 'item' : 'items'; ?>
                </span>
            </div>

            <!-- Items List -->
            <div class="summary-items-list mb-2">
                <?php foreach ($orderItems as $item): ?>
                    <div class="summary-item-row">
                        <div class="summary-item-info">
                            <span class="<?php echo $item['is_veg'] ? 'food-badge-veg' : 'food-badge-nonveg'; ?> badge-dot" title="<?php echo $item['is_veg'] ? 'Veg' : 'Non-Veg'; ?>"></span>
                            <span class="summary-item-name"><?php echo sanitize($item['name']); ?></span>
                            <span class="summary-item-qty">×<?php echo $item['quantity']; ?></span>
                        </div>
                        <span class="summary-item-price">₹<?php echo number_format($item['price'] * $item['quantity'], 2); ?></span>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- Amount Paid (Clear Visual Hierarchy) -->
            <div class="summary-total-row">
                <span class="summary-total-label">Amount Paid</span>
                <span class="summary-total-val">₹<?php echo number_format($order['total_price'], 2); ?></span>
            </div>
            
            <!-- Payment Info Box -->
            <div class="payment-info-box">
                <div class="payment-info-row">
                    <span class="payment-info-label">Payment Method</span>
                    <strong class="text-primary fw-bold text-uppercase d-flex align-items-center gap-1.5">
                        <i class="bi bi-credit-card-2-front text-secondary"></i>
                        <?php echo sanitize($order['payment_method']); ?>
                    </strong>
                </div>
                <div class="payment-info-row">
                    <span class="payment-info-label">Payment Status</span>
                    <?php
                    $pStatus = strtolower($order['payment_status']);
                    $badgeClass = ($pStatus === 'completed' || $pStatus === 'paid') ? 'completed' : (($pStatus === 'refunded') ? 'refunded' : 'pending');
                    ?>
                    <span class="payment-status-badge <?php echo $badgeClass; ?>">
                        <?php if ($badgeClass === 'completed'): ?>
                            <i class="bi bi-check-circle-fill"></i>
                        <?php elseif ($badgeClass === 'pending'): ?>
                            <i class="bi bi-clock-fill"></i>
                        <?php else: ?>
                            <i class="bi bi-arrow-counterclockwise"></i>
                        <?php endif; ?>
                        <?php echo ucfirst($order['payment_status']); ?>
                    </span>
                </div>
            </div>

            <!-- Cancellation Action / State Notice -->
            <?php if ($order['status'] === 'placed'): ?>
                <div class="border-top border-secondary border-opacity-10 pt-3">
                    <button class="btn btn-outline-danger w-100 py-2.5 d-flex align-items-center justify-content-center gap-2" data-bs-toggle="collapse" data-bs-target="#cancelCollapse" style="border-radius: 12px; font-weight: 600; font-size: 14px;">
                        <i class="bi bi-x-circle"></i> Cancel Order
                    </button>
                    <div class="text-center small text-secondary mt-2">
                        <i class="bi bi-shield-check me-1 text-success"></i> Cancellation is permitted before kitchen preparation begins.
                    </div>
                    
                    <div class="collapse mt-3" id="cancelCollapse">
                        <form action="" method="POST" class="card card-body text-start p-3" style="background: var(--bg-primary); border-radius: 14px; border: 1px solid var(--border-color);">
                            <input type="hidden" name="csrf_token" value="<?php echo getCSRFToken(); ?>">
                            <div class="mb-3">
                                <label class="form-label text-secondary small fw-bold">Reason for Cancellation</label>
                                <input type="text" class="form-control" name="cancel_reason" required placeholder="Change of mind, wrong slot, etc." style="border-radius: 8px;">
                            </div>
                            <button type="submit" name="cancel_order" class="btn btn-danger w-100 justify-content-center py-2 d-flex align-items-center gap-2" style="border-radius: 8px; font-weight: 600;">
                                <i class="bi bi-check-circle"></i> Confirm Cancellation
                            </button>
                        </form>
                    </div>
                </div>
            <?php elseif ($order['status'] !== 'cancelled' && $order['status'] !== 'collected'): ?>
                <div class="border-top border-secondary border-opacity-10 pt-3 text-center">
                    <div class="p-2.5 rounded-3 border border-secondary border-opacity-15" style="background: rgba(255, 255, 255, 0.02);">
                        <span class="small text-secondary"><i class="bi bi-lock-fill me-1 text-warning"></i> Cancellation is locked once kitchen preparation has started.</span>
                    </div>
                </div>
            <?php endif; ?>
        </div>

    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Dynamic wizard state mapping function
    function updateTrackerUI(status) {
        const pLine = document.getElementById('progress-bar-line');
        const statusText = document.getElementById('current-status-text');
        const badge = document.getElementById('live-status-badge');

        const steps = [
            { id: 'step-placed', name: 'Ordered', title: 'Ordered', defaultIcon: '<i class="bi bi-file-earmark-check"></i>' },
            { id: 'step-accepted', name: 'Accepted', title: 'Accepted by Kitchen', defaultIcon: '<i class="bi bi-patch-check"></i>' },
            { id: 'step-preparing', name: 'Preparing', title: 'Preparing in Kitchen', defaultIcon: '<i class="bi bi-fire"></i>' },
            { id: 'step-ready', name: 'Ready', title: 'Ready for Pickup', defaultIcon: '<i class="bi bi-bag-check"></i>' },
            { id: 'step-collected', name: 'Collected', title: 'Order Collected', defaultIcon: '<i class="bi bi-check2-all"></i>' }
        ];

        const statusMap = {
            'placed': 0,
            'accepted': 1,
            'preparing': 2,
            'ready': 3,
            'collected': 4
        };

        const currentIndex = statusMap[status] !== undefined ? statusMap[status] : 0;
        const widths = ['0%', '25%', '50%', '75%', '100%'];
        if (pLine) pLine.style.width = widths[currentIndex];

        if (statusText) {
            if (status === 'cancelled') {
                statusText.innerText = 'Order Cancelled';
            } else {
                statusText.innerText = steps[currentIndex] ? steps[currentIndex].title : 'Ordered';
            }
        }

        if (badge) {
            badge.innerText = status.charAt(0).toUpperCase() + status.slice(1);
            badge.className = 'status-badge status-' + status;
        }

        steps.forEach((step, idx) => {
            const stepEl = document.getElementById(step.id);
            if (!stepEl) return;
            const nodeEl = stepEl.querySelector('.yg-timeline-node');

            stepEl.classList.remove('active', 'completed', 'pending');
            if (nodeEl) nodeEl.classList.remove('active', 'completed', 'pending');

            if (idx < currentIndex) {
                stepEl.classList.add('completed');
                if (nodeEl) {
                    nodeEl.classList.add('completed');
                    nodeEl.innerHTML = '<i class="bi bi-check-lg"></i>';
                }
            } else if (idx === currentIndex) {
                stepEl.classList.add('active');
                if (nodeEl) {
                    nodeEl.classList.add('active');
                    nodeEl.innerHTML = step.defaultIcon;
                }
            } else {
                stepEl.classList.add('pending');
                if (nodeEl) {
                    nodeEl.classList.add('pending');
                    nodeEl.innerHTML = step.defaultIcon;
                }
            }
        });
    }

    // Set initial progress bar state
    const currentStatus = '<?php echo $order['status']; ?>';
    updateTrackerUI(currentStatus);

    // Dynamic polling checker
    if (currentStatus !== 'collected' && currentStatus !== 'cancelled') {
        const intervalId = setInterval(function() {
            fetch('../api/order_status.php?id=<?php echo $orderId; ?>')
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    // Update Wait Time text
                    const waitDisplay = document.getElementById('wait-time-display');
                    if (waitDisplay) {
                        waitDisplay.innerText = data.wait_time + ' min';
                    }

                    // Update visual node trackers & current status text
                    updateTrackerUI(data.status);

                    // Reload page if collected or cancelled to trigger alerts/forms states
                    if (data.status === 'collected' || data.status === 'cancelled') {
                        clearInterval(intervalId);
                        setTimeout(() => { window.location.reload(); }, 1500);
                    }
                }
            })
            .catch(err => console.error('Status poll error:', err));
        }, 5000); // Check every 5 seconds
    }
});
</script>