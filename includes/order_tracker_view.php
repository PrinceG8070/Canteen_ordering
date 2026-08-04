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
    echo "<div class='container text-center py-5'><h4>Invalid Order ID.</h4><a href='dashboard.php'>Back to Dashboard</a></div>";
    return;
}

try {
    // 1. Fetch Order Details
    $stmt = $pdo->prepare("
        SELECT o.*, u.username, u.role, u.email 
        FROM orders o 
        JOIN users u ON o.user_id = u.id 
        WHERE o.id = ?
    ");
    $stmt->execute([$orderId]);
    $order = $stmt->fetch();

    if (!$order) {
        echo "<div class='container text-center py-5'><h4>Order not found.</h4><a href='dashboard.php'>Back to Dashboard</a></div>";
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
            $stmtRefund = $pdo->prepare("UPDATE users SET wallet_balance = wallet_balance + ? WHERE id = ?");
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
        SELECT SUM(m.prep_time * oi.quantity) AS wait_time 
        FROM orders o
        JOIN order_items oi ON oi.order_id = o.id
        JOIN menu_items m ON oi.menu_item_id = m.id
        JOIN users u ON o.user_id = u.id
        WHERE o.status IN ('placed', 'accepted', 'preparing')
          AND (
              o.pickup_time < :pickup_time
              OR (o.pickup_time = :pickup_time AND o.queue_priority < :priority)
              OR (o.pickup_time = :pickup_time AND o.queue_priority = :priority AND o.created_at < :created_at)
          )
    ");
    
    $stmtWait->execute([
        'pickup_time' => $order['pickup_time'],
        'priority' => $order['queue_priority'],
        'created_at' => $order['created_at']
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
    die("Error loading tracking data.");
}
?>

<div class="container py-2">
    <div class="row justify-content-center">
        <!-- 1. Live Tracking Progress Tracker -->
        <div class="col-md-8 mb-4">
            <div class="card-glass p-4 mb-4">
                <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
                    <div>
                        <h4 class="mb-0 text-primary fw-bold">Live Order Status</h4>
                        <span class="small text-secondary">Token Number: <strong><?php echo $order['token_number']; ?></strong></span>
                    </div>
                    <span class="status-badge status-<?php echo $order['status']; ?>" id="live-status-badge">
                        <?php echo ucfirst($order['status']); ?>
                    </span>
                </div>

                <!-- Status Progress Nodes -->
                <div class="d-flex justify-content-between align-items-center position-relative my-4 px-2" style="z-index: 1;">
                    <!-- Line connector background -->
                    <div class="position-absolute top-50 start-0 w-100 bg-secondary-subtle" style="height: 4px; transform: translateY(-50%); z-index: -1;"></div>
                    <!-- Line connector active progress bar -->
                    <div id="progress-bar-line" class="position-absolute top-50 start-0 bg-primary" style="height: 4px; transform: translateY(-50%); z-index: -1; transition: width 0.5s ease; width: 0%;"></div>

                    <!-- Step Placed -->
                    <div class="text-center" id="step-placed">
                        <div class="rounded-circle bg-primary text-white d-flex align-items-center justify-content-center mx-auto shadow-sm" style="width: 40px; height: 40px;">
                            <i class="bi bi-file-earmark-check"></i>
                        </div>
                        <span class="small fw-bold d-block mt-2">Ordered</span>
                    </div>
                    <!-- Step Accepted -->
                    <div class="text-center" id="step-accepted">
                        <div class="rounded-circle bg-secondary text-white d-flex align-items-center justify-content-center mx-auto shadow-sm" style="width: 40px; height: 40px;" id="node-accepted">
                            <i class="bi bi-check-lg"></i>
                        </div>
                        <span class="small fw-bold d-block mt-2">Accepted</span>
                    </div>
                    <!-- Step Preparing -->
                    <div class="text-center" id="step-preparing">
                        <div class="rounded-circle bg-secondary text-white d-flex align-items-center justify-content-center mx-auto shadow-sm" style="width: 40px; height: 40px;" id="node-preparing">
                            <i class="bi bi-fire"></i>
                        </div>
                        <span class="small fw-bold d-block mt-2">Preparing</span>
                    </div>
                    <!-- Step Ready -->
                    <div class="text-center" id="step-ready">
                        <div class="rounded-circle bg-secondary text-white d-flex align-items-center justify-content-center mx-auto shadow-sm" style="width: 40px; height: 40px;" id="node-ready">
                            <i class="bi bi-gift"></i>
                        </div>
                        <span class="small fw-bold d-block mt-2">Ready</span>
                    </div>
                    <!-- Step Collected -->
                    <div class="text-center" id="step-collected">
                        <div class="rounded-circle bg-secondary text-white d-flex align-items-center justify-content-center mx-auto shadow-sm" style="width: 40px; height: 40px;" id="node-collected">
                            <i class="bi bi-bag-check"></i>
                        </div>
                        <span class="small fw-bold d-block mt-2">Collected</span>
                    </div>
                </div>

                <?php if ($order['status'] === 'cancelled'): ?>
                    <div class="alert alert-danger mt-4 border border-danger rounded-3">
                        <h6 class="fw-bold mb-1"><i class="bi bi-x-circle-fill me-2"></i>Order Cancelled</h6>
                        <span class="small">Reason: <?php echo sanitize($order['cancellation_reason']); ?></span>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Order Details summary -->
            <div class="card-glass p-4">
                <h5 class="fw-bold text-primary mb-3"><i class="bi bi-receipt me-2"></i>Order Summary</h5>
                <div class="mb-3">
                    <?php foreach ($orderItems as $item): ?>
                        <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                            <div class="d-flex align-items-center gap-2">
                                <span class="<?php echo $item['is_veg'] ? 'badge-veg' : 'badge-nonveg'; ?> p-1 fs-9"></span>
                                <span class="fw-bold"><?php echo sanitize($item['name']); ?></span>
                                <span class="text-muted small">x <?php echo $item['quantity']; ?></span>
                            </div>
                            <span class="fw-bold text-secondary">₹<?php echo number_format($item['price'] * $item['quantity'], 2); ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="d-flex justify-content-between fw-bold text-primary fs-5 pt-2 mb-3">
                    <span>Amount Paid</span>
                    <span>₹<?php echo number_format($order['total_price'], 2); ?></span>
                </div>
                
                <div class="small text-secondary mb-3">
                    <div>Payment Method: <strong><?php echo strtoupper($order['payment_method']); ?></strong></div>
                    <div>Payment Status: <strong><?php echo ucfirst($order['payment_status']); ?></strong></div>
                </div>

                <!-- Cancel Order section -->
                <?php if ($order['status'] === 'placed'): ?>
                    <div class="border-top pt-3 text-center">
                        <button class="btn btn-outline-danger w-100" data-bs-toggle="collapse" data-bs-target="#cancelCollapse">
                            Cancel Order (Allowed before preparation starts)
                        </button>
                        
                        <div class="collapse mt-3" id="cancelCollapse">
                            <form action="" method="POST" class="card card-body form-glass-input text-start">
                                <input type="hidden" name="csrf_token" value="<?php echo getCSRFToken(); ?>">
                                <div class="mb-3">
                                    <label class="form-label text-secondary small">Reason for Cancellation</label>
                                    <input type="text" class="form-control form-glass-input" name="cancel_reason" required placeholder="Change of mind, wrong slot, etc.">
                                </div>
                                <button type="submit" name="cancel_order" class="btn btn-danger w-100">Confirm Cancellation</button>
                            </form>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- 2. Digital Token Column -->
        <div class="col-md-4">
            <div class="card-glass p-4 text-center sticky-top" style="top: 100px;">
                <div class="border-bottom pb-3 mb-3">
                    <span class="text-secondary small fw-bold uppercase">Digital Receipt Token</span>
                    <h1 class="display-3 fw-bold text-primary my-2" id="token-display"><?php echo $order['token_number']; ?></h1>
                    <span class="badge bg-secondary-subtle text-secondary-emphasis">Pickup at <?php echo date('h:i A', strtotime($order['pickup_time'])); ?></span>
                </div>

                <!-- QR Code Rendering -->
                <div class="p-3 bg-white rounded shadow-sm d-inline-block mb-3">
                    <img src="<?php echo $qrSvgURI; ?>" alt="Verification QR Code" style="width: 180px; height: 180px;">
                </div>
                <p class="small text-muted mb-4">Show this QR code at the counter to verify payment and collect your food.</p>

                <!-- Dynamic Estimated Wait time -->
                <div class="bg-primary-light p-3 rounded text-primary fw-bold text-center">
                    <div class="small uppercase font-weight-normal text-secondary mb-1">Est. Waiting Time</div>
                    <div class="fs-4" id="wait-time-display"><?php echo $estWaitTime; ?> Minutes</div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Dynamic wizard state mapping function
    function updateTrackerUI(status) {
        const pLine = document.getElementById('progress-bar-line');
        const nodeAccepted = document.getElementById('node-accepted');
        const nodePreparing = document.getElementById('node-preparing');
        const nodeReady = document.getElementById('node-ready');
        const nodeCollected = document.getElementById('node-collected');

        // Reset all secondary nodes
        [nodeAccepted, nodePreparing, nodeReady, nodeCollected].forEach(node => {
            node.classList.remove('bg-primary');
            node.classList.add('bg-secondary');
        });

        if (status === 'placed') {
            pLine.style.width = '0%';
        } else if (status === 'accepted') {
            pLine.style.width = '25%';
            nodeAccepted.className = nodeAccepted.className.replace('bg-secondary', 'bg-primary');
        } else if (status === 'preparing') {
            pLine.style.width = '50%';
            nodeAccepted.className = nodeAccepted.className.replace('bg-secondary', 'bg-primary');
            nodePreparing.className = nodePreparing.className.replace('bg-secondary', 'bg-primary');
        } else if (status === 'ready') {
            pLine.style.width = '75%';
            nodeAccepted.className = nodeAccepted.className.replace('bg-secondary', 'bg-primary');
            nodePreparing.className = nodePreparing.className.replace('bg-secondary', 'bg-primary');
            nodeReady.className = nodeReady.className.replace('bg-secondary', 'bg-primary');
        } else if (status === 'collected') {
            pLine.style.width = '100%';
            nodeAccepted.className = nodeAccepted.className.replace('bg-secondary', 'bg-primary');
            nodePreparing.className = nodePreparing.className.replace('bg-secondary', 'bg-primary');
            nodeReady.className = nodeReady.className.replace('bg-secondary', 'bg-primary');
            nodeCollected.className = nodeCollected.className.replace('bg-secondary', 'bg-primary');
        }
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
                    // Update Status Badge text
                    const badge = document.getElementById('live-status-badge');
                    badge.innerText = data.status.charAt(0).toUpperCase() + data.status.slice(1);
                    badge.className = 'status-badge status-' + data.status;

                    // Update Wait Time text
                    document.getElementById('wait-time-display').innerText = data.wait_time + ' Minutes';

                    // Update visual node trackers
                    updateTrackerUI(data.status);

                    // Reload page if collected or cancelled to trigger alerts/forms states
                    if (data.status === 'collected' || data.status === 'cancelled') {
                        clearInterval(intervalId);
                        setTimeout(() => { window.location.reload(); }, 1500);
                    }
                }
            })
            .catch(err => console.error(err));
        }, 5000); // Check every 5 seconds
    }
});
</script>
