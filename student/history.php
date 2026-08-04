<?php
/**
 * User Order History & Receipts
 * College Canteen Ordering & Management System
 */

$pageTitle = "Order History";
require_once __DIR__ . '/../includes/header.php';
requireRole(['student', 'teacher']);

$userId = $_SESSION['user_id'];

try {
    // Fetch all orders for this user
    $stmt = $pdo->prepare("
        SELECT o.*, 
               (SELECT SUM(quantity) FROM order_items WHERE order_id = o.id) AS total_items
        FROM orders o 
        WHERE o.user_id = ? 
        ORDER BY o.created_at DESC
    ");
    $stmt->execute([$userId]);
    $orders = $stmt->fetchAll();

} catch (PDOException $e) {
    die("DB error: " . $e->getMessage());
}
?>

<?php require_once __DIR__ . '/../includes/navbar.php'; ?>

<div class="container px-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="text-primary mb-0">My Order History</h2>
            <p class="text-secondary small mb-0">View all past receipts, track active orders, or download invoices</p>
        </div>
        <a href="browse.php" class="btn btn-primary btn-sm"><i class="bi bi-search me-1"></i>Order More Food</a>
    </div>

    <!-- Orders History List -->
    <div class="row g-4 mb-5">
        <div class="col-12">
            <div class="card-glass p-4">
                <?php if (count($orders) === 0): ?>
                    <div class="text-center py-5 text-secondary">
                        <i class="bi bi-journal-x text-muted" style="font-size: 3rem;"></i>
                        <h5 class="mt-3 fw-bold">No orders placed yet</h5>
                        <p class="small">Your complete order history will appear here once you place your first order.</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table align-middle">
                            <thead>
                                <tr>
                                    <th>Token</th>
                                    <th>Date & Time</th>
                                    <th>Pickup Slot</th>
                                    <th>Items Qty</th>
                                    <th>Total Price</th>
                                    <th>Payment Status</th>
                                    <th>Order Status</th>
                                    <th class="text-end">Invoice / Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($orders as $ord): ?>
                                    <tr>
                                        <td><strong><?php echo $ord['token_number']; ?></strong></td>
                                        <td><?php echo date('M d, Y h:i A', strtotime($ord['created_at'])); ?></td>
                                        <td><?php echo date('h:i A', strtotime($ord['pickup_time'])); ?></td>
                                        <td><?php echo $ord['total_items']; ?> items</td>
                                        <td>₹<?php echo number_format($ord['total_price'], 2); ?></td>
                                        <td>
                                            <span class="badge <?php echo $ord['payment_status'] === 'completed' ? 'bg-success' : 'bg-warning text-dark'; ?>">
                                                <?php echo ucfirst($ord['payment_status']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="status-badge status-<?php echo $ord['status']; ?>">
                                                <?php echo ucfirst($ord['status']); ?>
                                            </span>
                                        </td>
                                        <td class="text-end">
                                            <div class="d-flex justify-content-end gap-1.5">
                                                <!-- Invoice Download (only for completed orders) -->
                                                <?php if ($ord['status'] === 'collected'): ?>
                                                    <a href="../reports/invoice.php?order_id=<?php echo $ord['id']; ?>" class="btn btn-sm btn-outline-secondary" target="_blank">
                                                        <i class="bi bi-file-earmark-pdf me-1"></i>Invoice
                                                    </a>
                                                <?php endif; ?>

                                                <a href="../auth/reorder.php?order_id=<?php echo $ord['id']; ?>" class="btn btn-sm btn-primary">
                                                    Reorder
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
