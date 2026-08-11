<?php
/**
 * Admin Support & Feedback Portal
 * College Canteen Ordering & Management System
 */

$pageTitle = "Support & Feedback";
require_once __DIR__ . '/../includes/auth_helper.php';
requireRole('admin');
require_once __DIR__ . '/../includes/header.php';

$error = '';
$success = '';

// 1. Process Actions (Resolve Support Ticket)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate CSRF
    if (!isset($_POST['csrf_token']) || !validateCSRFToken($_POST['csrf_token'])) {
        die("CSRF Token validation failed.");
    }

    if (isset($_POST['action']) && $_POST['action'] === 'resolve_ticket') {
        $ticketId = (int)($_POST['ticket_id'] ?? 0);
        
        try {
            $pdo->beginTransaction();
            
            // Get ticket details
            $stmtTicket = $pdo->prepare("
                SELECT p.*, u.role, 
                       u.name AS full_name, 
                       COALESCE(t.college_id, s.college_id) AS college_id 
                FROM problems_reported p 
                JOIN users u ON p.user_id = u.user_id 
                LEFT JOIN teachers t ON u.user_id = t.user_id AND u.role = 'TEACHER'
                LEFT JOIN students s ON u.user_id = s.user_id AND u.role = 'STUDENT'
                WHERE p.id = ? FOR UPDATE
            ");
            $stmtTicket->execute([$ticketId]);
            $ticketObj = $stmtTicket->fetch();
            
            if ($ticketObj) {
                // Update status
                $stmtUpdate = $pdo->prepare("UPDATE problems_reported SET status = 'resolved' WHERE id = ?");
                $stmtUpdate->execute([$ticketId]);
                
                // Add system notification for user
                $notifMsg = "Your support ticket regarding '" . $ticketObj['title'] . "' has been marked as RESOLVED by the canteen administration.";
                $stmtNotify = $pdo->prepare("INSERT INTO notifications (user_id, title, message, type) VALUES (?, 'Ticket Resolved', ?, 'broadcast')");
                $stmtNotify->execute([$ticketObj['user_id'], $notifMsg]);
                
                logAudit($pdo, $_SESSION['user_id'], "Resolved support ticket ID: " . $ticketId);
                $pdo->commit();
                $success = "Support ticket resolved successfully.";
            } else {
                $pdo->rollBack();
                $error = "Ticket not found.";
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = "Failed to resolve support ticket: " . $e->getMessage();
        }
    }
}

// 2. Fetch Support Tickets
try {
    $stmtTickets = $pdo->query("
        SELECT p.*, u.role, o.token_number,
               u.name AS full_name, 
               COALESCE(t.college_id, s.college_id) AS college_id
        FROM problems_reported p
        JOIN users u ON p.user_id = u.user_id
        LEFT JOIN teachers t ON u.user_id = t.user_id AND u.role = 'TEACHER'
        LEFT JOIN students s ON u.user_id = s.user_id AND u.role = 'STUDENT'
        LEFT JOIN orders o ON p.order_id = o.id
        ORDER BY p.status ASC, p.created_at DESC
    ");
    $tickets = $stmtTickets->fetchAll();
} catch (PDOException $e) {
    die("Error fetching support tickets: " . $e->getMessage());
}

// 3. Fetch Food Reviews & Ratings
try {
    $stmtReviews = $pdo->query("
        SELECT r.*, m.name AS item_name, u.role,
               u.name AS full_name, 
               COALESCE(t.college_id, s.college_id) AS college_id
        FROM ratings_reviews r
        JOIN users u ON r.user_id = u.user_id
        LEFT JOIN teachers t ON u.user_id = t.user_id AND u.role = 'TEACHER'
        LEFT JOIN students s ON u.user_id = s.user_id AND u.role = 'STUDENT'
        JOIN menu_items m ON r.menu_item_id = m.id
        ORDER BY r.created_at DESC
    ");
    $reviews = $stmtReviews->fetchAll();
} catch (PDOException $e) {
    die("Error fetching food reviews: " . $e->getMessage());
}
?>

<?php require_once __DIR__ . '/../includes/navbar.php'; ?>

<div class="container yg-container my-5">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-3">
        <div>
            <h2 class="text-primary mb-0" style="font-family: var(--font-heading);">Feedback & Support Portal</h2>
            <p class="text-secondary small mb-0" style="font-family: var(--font-body);">Address student/teacher complaints, track problem reports, and monitor food reviews</p>
        </div>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i> <?php echo sanitize($error); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i> <?php echo sanitize($success); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <!-- Navigation tabs for tickets vs reviews -->
    <ul class="nav nav-tabs border-0 gap-2 mb-4" id="supportTabs" role="tablist" style="font-family: var(--font-heading);">
        <li class="nav-item" role="presentation">
            <button class="nav-link active yg-btn yg-btn-outline px-4 py-2" id="tickets-tab" data-bs-toggle="tab" data-bs-target="#tickets-pane" type="button" role="tab" aria-controls="tickets-pane" aria-selected="true" style="border-radius: 20px;"><i class="bi bi-chat-left-text me-2"></i>Reported Problems (<?php echo count($tickets); ?>)</button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link yg-btn yg-btn-outline px-4 py-2" id="reviews-tab" data-bs-toggle="tab" data-bs-target="#reviews-pane" type="button" role="tab" aria-controls="reviews-pane" aria-selected="false" style="border-radius: 20px;"><i class="bi bi-star me-2"></i>Food Reviews (<?php echo count($reviews); ?>)</button>
        </li>
    </ul>

    <div class="tab-content" id="supportTabsContent">
        <!-- Tab 1: Reported Problems -->
        <div class="tab-pane fade show active" id="tickets-pane" role="tabpanel" aria-labelledby="tickets-tab" tabindex="0">
            <div class="card-glass p-4" style="border-radius: var(--border-radius-lg);">
                <div class="table-responsive">
                    <table class="table align-middle" style="font-family: var(--font-body);">
                        <thead>
                            <tr style="font-family: var(--font-heading); font-weight: 700; color: var(--text-primary);">
                                <th>Ticket</th>
                                <th>User</th>
                                <th>Order Token</th>
                                <th>Details</th>
                                <th>Status</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($tickets) === 0): ?>
                                <tr>
                                    <td colspan="6" class="text-center text-secondary py-5">No reported problems found. Canteen is operating smoothly!</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($tickets as $ticket): ?>
                                    <tr style="border-color: var(--border-glass) !important;">
                                        <td><strong>#<?php echo $ticket['id']; ?></strong></td>
                                        <td>
                                            <strong><?php echo sanitize($ticket['college_id']); ?></strong><br>
                                            <span class="small text-muted"><?php echo sanitize($ticket['full_name']); ?></span>
                                        </td>
                                        <td>
                                            <?php if ($ticket['token_number']): ?>
                                                <span class="badge bg-secondary-subtle text-secondary-emphasis" style="border-radius: 6px;"><?php echo sanitize($ticket['token_number']); ?></span>
                                            <?php else: ?>
                                                <span class="text-muted small">N/A</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <h6 class="mb-1 fw-bold text-dark-emphasis"><?php echo sanitize($ticket['title']); ?></h6>
                                            <p class="small text-secondary mb-0" style="max-width: 350px;"><?php echo sanitize($ticket['description']); ?></p>
                                        </td>
                                        <td>
                                            <?php if ($ticket['status'] === 'open'): ?>
                                                <span class="yg-badge yg-badge-nonveg px-3 py-1 fw-bold" style="border-radius: 20px;"><i class="bi bi-clock me-1"></i>Open</span>
                                            <?php else: ?>
                                                <span class="yg-badge yg-badge-veg px-3 py-1 fw-bold" style="border-radius: 20px;"><i class="bi bi-check-circle me-1"></i>Resolved</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end">
                                            <?php if ($ticket['status'] === 'open'): ?>
                                                <form action="support.php" method="POST" class="d-inline" onsubmit="return confirm('Mark this support ticket as resolved?');">
                                                    <input type="hidden" name="csrf_token" value="<?php echo getCSRFToken(); ?>">
                                                    <input type="hidden" name="action" value="resolve_ticket">
                                                    <input type="hidden" name="ticket_id" value="<?php echo $ticket['id']; ?>">
                                                    <button type="submit" class="yg-btn yg-btn-primary btn-sm py-1 px-3" style="font-size: 12px; border-radius: 8px;">Mark Resolved</button>
                                                </form>
                                            <?php else: ?>
                                                <span class="text-success small fw-bold"><i class="bi bi-check-all me-1"></i>Completed</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Tab 2: Food Reviews -->
        <div class="tab-pane fade" id="reviews-pane" role="tabpanel" aria-labelledby="reviews-tab" tabindex="0">
            <div class="card-glass p-4" style="border-radius: var(--border-radius-lg);">
                <div class="table-responsive">
                    <table class="table align-middle" style="font-family: var(--font-body);">
                        <thead>
                            <tr style="font-family: var(--font-heading); font-weight: 700; color: var(--text-primary);">
                                <th>Date</th>
                                <th>Food Item</th>
                                <th>User</th>
                                <th>Rating</th>
                                <th>Review Message</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($reviews) === 0): ?>
                                <tr>
                                    <td colspan="5" class="text-center text-secondary py-5">No reviews submitted yet.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($reviews as $rev): ?>
                                    <tr style="border-color: var(--border-glass) !important;">
                                        <td class="text-secondary small"><?php echo date('M d, Y', strtotime($rev['created_at'])); ?></td>
                                        <td><strong><?php echo sanitize($rev['item_name']); ?></strong></td>
                                        <td>
                                            <strong><?php echo sanitize($rev['college_id']); ?></strong><br>
                                            <span class="small text-muted"><?php echo sanitize($rev['full_name']); ?></span>
                                        </td>
                                        <td>
                                            <div class="text-warning small d-flex gap-0.5" style="color: var(--color-warm-yellow) !important;">
                                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                                    <i class="bi <?php echo $i <= $rev['rating'] ? 'bi-star-fill' : 'bi-star'; ?>"></i>
                                                <?php endfor; ?>
                                            </div>
                                        </td>
                                        <td class="text-dark-emphasis font-italic">"<?php echo sanitize($rev['review']); ?>"</td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>