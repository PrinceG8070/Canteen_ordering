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

<div class="container yg-container my-4">
    <div class="admin-header-row mb-4">
        <div>
            <div class="d-flex align-items-center gap-2 mb-1">
                <span class="badge" style="background: linear-gradient(135deg, #FF6B35, #E65A28); color: #fff; font-size: 11px; font-weight: 700; letter-spacing: 0.5px; padding: 4px 8px; border-radius: 6px;">SUPPORT</span>
                <h2 class="text-primary mb-0" style="font-family: var(--font-heading); font-size: clamp(1.4rem, 3vw, 1.9rem);">Feedback & Support Portal</h2>
            </div>
            <p class="text-secondary small mb-0" style="font-family: var(--font-body);">Manage problem reports, review resolutions, and monitor student ratings</p>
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
    <ul class="nav nav-pills gap-2 mb-4 flex-nowrap overflow-x-auto pb-2" id="supportTabs" role="tablist" style="font-family: var(--font-heading);">
        <li class="nav-item" role="presentation">
            <button class="nav-link active yg-btn yg-btn-primary px-3 py-2 d-flex align-items-center gap-2" id="tickets-tab" data-bs-toggle="tab" data-bs-target="#tickets-pane" type="button" role="tab" aria-controls="tickets-pane" aria-selected="true" style="border-radius: 10px; font-size: 14px; min-height: 42px;">
                <i class="bi bi-chat-left-text-fill"></i> Problem Reports <span class="badge bg-dark text-light" style="border-radius: 6px; font-size: 11px;"><?php echo count($tickets); ?></span>
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link yg-btn yg-btn-outline px-3 py-2 d-flex align-items-center gap-2" id="reviews-tab" data-bs-toggle="tab" data-bs-target="#reviews-pane" type="button" role="tab" aria-controls="reviews-pane" aria-selected="false" style="border-radius: 10px; font-size: 14px; min-height: 42px;">
                <i class="bi bi-star-fill text-warning"></i> Food Reviews <span class="badge bg-secondary text-light" style="border-radius: 6px; font-size: 11px;"><?php echo count($reviews); ?></span>
            </button>
        </li>
    </ul>

    <div class="tab-content" id="supportTabsContent">
        <!-- Tab 1: Reported Problems -->
        <div class="tab-pane fade show active" id="tickets-pane" role="tabpanel" aria-labelledby="tickets-tab" tabindex="0">
            <div class="card-glass p-3 p-md-4" style="border-radius: var(--border-radius-lg);">
                <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom" style="border-color: rgba(255,255,255,0.08) !important;">
                    <h5 class="fw-bold text-primary mb-0" style="font-family: var(--font-heading); font-size: 1.1rem;"><i class="bi bi-exclamation-octagon me-2"></i>Reported Issue Tickets</h5>
                </div>

                <!-- Desktop Table View (>= 992px) -->
                <div class="desktop-table-view table-responsive">
                    <table class="table align-middle" style="font-family: var(--font-body); font-size: 13px;">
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
                                                    <button type="submit" class="yg-btn yg-btn-primary btn-sm py-1 px-3" style="font-size: 12px; border-radius: 8px; min-height: 34px;">Mark Resolved</button>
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

                <!-- Mobile Cards View (< 992px) -->
                <div class="mobile-cards-view">
                    <?php if (count($tickets) === 0): ?>
                        <div class="text-center text-secondary py-5">No reported problems found. Canteen is operating smoothly!</div>
                    <?php else: ?>
                        <?php foreach ($tickets as $ticket): ?>
                            <div class="mobile-queue-card p-3 mb-3" style="background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.08); border-radius: 14px;">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <div>
                                        <span class="badge bg-secondary-subtle text-secondary-emphasis me-1" style="border-radius: 6px;">#<?php echo $ticket['id']; ?></span>
                                        <strong class="text-primary"><?php echo sanitize($ticket['college_id']); ?></strong>
                                    </div>
                                    <?php if ($ticket['status'] === 'open'): ?>
                                        <span class="yg-badge yg-badge-nonveg px-2.5 py-0.5 fw-bold" style="font-size: 11px; border-radius: 12px;"><i class="bi bi-clock me-1"></i>Open</span>
                                    <?php else: ?>
                                        <span class="yg-badge yg-badge-veg px-2.5 py-0.5 fw-bold" style="font-size: 11px; border-radius: 12px;"><i class="bi bi-check-circle me-1"></i>Resolved</span>
                                    <?php endif; ?>
                                </div>
                                <div class="small text-muted mb-1"><?php echo sanitize($ticket['full_name']); ?> <?php if ($ticket['token_number']): ?>• Token: <strong class="text-light">#<?php echo sanitize($ticket['token_number']); ?></strong><?php endif; ?></div>
                                <div class="fw-bold text-light mb-1"><?php echo sanitize($ticket['title']); ?></div>
                                <p class="text-secondary small mb-3"><?php echo sanitize($ticket['description']); ?></p>
                                
                                <?php if ($ticket['status'] === 'open'): ?>
                                    <form action="support.php" method="POST" onsubmit="return confirm('Mark this support ticket as resolved?');">
                                        <input type="hidden" name="csrf_token" value="<?php echo getCSRFToken(); ?>">
                                        <input type="hidden" name="action" value="resolve_ticket">
                                        <input type="hidden" name="ticket_id" value="<?php echo $ticket['id']; ?>">
                                        <button type="submit" class="yg-btn yg-btn-primary w-100 py-2 d-flex align-items-center justify-content-center gap-2" style="font-size: 13px; font-weight: 600; min-height: 44px; border-radius: 10px;">
                                            <i class="bi bi-check-circle-fill"></i> Mark Ticket Resolved
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <div class="text-success text-center small fw-bold py-1 bg-success-subtle rounded-3"><i class="bi bi-check-all me-1"></i>Resolved & Archived</div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Tab 2: Food Reviews -->
        <div class="tab-pane fade" id="reviews-pane" role="tabpanel" aria-labelledby="reviews-tab" tabindex="0">
            <div class="card-glass p-3 p-md-4" style="border-radius: var(--border-radius-lg);">
                <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom" style="border-color: rgba(255,255,255,0.08) !important;">
                    <h5 class="fw-bold text-primary mb-0" style="font-family: var(--font-heading); font-size: 1.1rem;"><i class="bi bi-star me-2"></i>Item Ratings & Customer Reviews</h5>
                </div>

                <!-- Desktop Table View (>= 992px) -->
                <div class="desktop-table-view table-responsive">
                    <table class="table align-middle" style="font-family: var(--font-body); font-size: 13px;">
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

                <!-- Mobile Cards View (< 992px) -->
                <div class="mobile-cards-view">
                    <?php if (count($reviews) === 0): ?>
                        <div class="text-center text-secondary py-5">No reviews submitted yet.</div>
                    <?php else: ?>
                        <?php foreach ($reviews as $rev): ?>
                            <div class="mobile-queue-card p-3 mb-2" style="background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.08); border-radius: 12px;">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <strong class="text-light"><?php echo sanitize($rev['item_name']); ?></strong>
                                    <div class="text-warning small d-flex gap-0.5" style="color: var(--color-warm-yellow) !important;">
                                        <?php for ($i = 1; $i <= 5; $i++): ?>
                                            <i class="bi <?php echo $i <= $rev['rating'] ? 'bi-star-fill' : 'bi-star'; ?>"></i>
                                        <?php endfor; ?>
                                    </div>
                                </div>
                                <div class="d-flex justify-content-between align-items-center text-muted small mb-2" style="font-size: 11px;">
                                    <span><?php echo sanitize($rev['college_id']); ?> (<?php echo sanitize($rev['full_name']); ?>)</span>
                                    <span><?php echo date('M d, Y', strtotime($rev['created_at'])); ?></span>
                                </div>
                                <p class="text-secondary small mb-0 fst-italic">"<?php echo sanitize($rev['review']); ?>"</p>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Handle nav pills active class toggling
document.querySelectorAll('#supportTabs button[data-bs-toggle="tab"]').forEach(btn => {
    btn.addEventListener('shown.bs.tab', function(e) {
        document.querySelectorAll('#supportTabs button').forEach(b => {
            b.classList.remove('yg-btn-primary');
            b.classList.add('yg-btn-outline');
        });
        e.target.classList.remove('yg-btn-outline');
        e.target.classList.add('yg-btn-primary');
    });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>