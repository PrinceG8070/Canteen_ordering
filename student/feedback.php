<?php
/**
 * Feedback & Suggestions Portal
 * College Canteen Ordering & Management System
 */

$pageTitle = "Feedback & Suggestions";
require_once __DIR__ . '/../includes/auth_helper.php';
requireRole(['student', 'teacher']);

$userId = $_SESSION['user_id'];
$userRole = $_SESSION['user_role'];

$error = '';
$success = '';

// Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !validateCSRFToken($_POST['csrf_token'])) {
        die("CSRF Token validation failed.");
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'submit_feedback') {
        $category = trim($_POST['category'] ?? 'General Suggestion');
        $subject = trim($_POST['subject'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $order_id = !empty($_POST['order_id']) ? (int)$_POST['order_id'] : null;

        if (empty($subject) || empty($description)) {
            $error = "Please provide both a subject and details for your feedback.";
        } else {
            $fullTitle = "[" . $category . "] " . $subject;
            try {
                $stmt = $pdo->prepare("INSERT INTO problems_reported (user_id, order_id, title, description) VALUES (?, ?, ?, ?)");
                $stmt->execute([$userId, $order_id, $fullTitle, $description]);
                $success = "Thank you! Your feedback and suggestion have been submitted to the canteen administration.";
                logAudit($pdo, $userId, "Submitted feedback: " . $fullTitle);
            } catch (PDOException $e) {
                $error = "Failed to submit feedback. Please try again.";
            }
        }
    }
}

// Fetch user's submitted feedback history
try {
    $stmtHistory = $pdo->prepare("
        SELECT p.*, o.token_number 
        FROM problems_reported p
        LEFT JOIN orders o ON p.order_id = o.id
        WHERE p.user_id = ?
        ORDER BY p.created_at DESC
    ");
    $stmtHistory->execute([$userId]);
    $myFeedbackList = $stmtHistory->fetchAll();
} catch (PDOException $e) {
    $myFeedbackList = [];
}

// Fetch user's recent orders for optional reference
try {
    $stmtOrders = $pdo->prepare("SELECT id, token_number, created_at FROM orders WHERE user_id = ? ORDER BY created_at DESC LIMIT 10");
    $stmtOrders->execute([$userId]);
    $recentOrders = $stmtOrders->fetchAll();
} catch (PDOException $e) {
    $recentOrders = [];
}

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';
?>

<div class="container px-3 px-sm-4 my-4">
    <!-- Clean Page Header -->
    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 mb-4">
        <div>
            <h2 class="text-primary mb-0 font-poppins fw-bold">Feedback & Suggestions</h2>
            <p class="text-secondary small mb-0">Help us improve the food quality, menu variety, and canteen pickup experience</p>
        </div>
        <a href="browse.php" class="btn btn-outline-primary btn-sm d-none d-sm-inline-flex align-items-center gap-2">
            <i class="bi bi-egg-fried"></i>Browse Menu
        </a>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show mb-4" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i> <?php echo sanitize($error); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="alert alert-success alert-dismissible fade show mb-4" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i> <?php echo sanitize($success); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <div class="row g-4 mb-5">
        <!-- Submission Form Column -->
        <div class="col-lg-6">
            <div class="card-glass p-3 p-sm-4 h-100">
                <h5 class="fw-bold text-primary mb-2 font-poppins">
                    <i class="bi bi-pencil-square me-2"></i>Submit Your Feedback
                </h5>
                <p class="text-secondary small mb-4">We value your input. Share your thoughts, report an issue, or suggest new food items below.</p>

                <form action="" method="POST">
                    <input type="hidden" name="csrf_token" value="<?php echo getCSRFToken(); ?>">
                    <input type="hidden" name="action" value="submit_feedback">

                    <!-- Category Selector -->
                    <div class="mb-3">
                        <label for="category" class="form-label small fw-semibold text-secondary">Feedback Category</label>
                        <select class="form-select yg-input" id="category" name="category" required>
                            <option value="General Feedback" selected>General Feedback & Suggestions</option>
                            <option value="Food Quality & Taste">Food Quality & Taste</option>
                            <option value="Menu & Dish Request">New Menu & Dish Request</option>
                            <option value="Pickup & Counter Service">Pickup Slot & Counter Service</option>
                            <option value="Website & App">Website & Ordering System</option>
                        </select>
                    </div>

                    <!-- Subject / Title -->
                    <div class="mb-3">
                        <label for="subject" class="form-label small fw-semibold text-secondary">Subject / Title</label>
                        <input type="text" class="form-control yg-input" id="subject" name="subject" required placeholder="e.g. Add more fresh juice or healthy snack options">
                    </div>

                    <!-- Optional Order Reference -->
                    <?php if (!empty($recentOrders)): ?>
                        <div class="mb-3">
                            <label for="order_id" class="form-label small fw-semibold text-secondary">Related Order (Optional)</label>
                            <select class="form-select yg-input" id="order_id" name="order_id">
                                <option value="">-- No specific order --</option>
                                <?php foreach ($recentOrders as $ord): ?>
                                    <option value="<?php echo $ord['id']; ?>">
                                        Token #<?php echo sanitize($ord['token_number']); ?> (<?php echo date('M d, h:i A', strtotime($ord['created_at'])); ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>

                    <!-- Description / Message -->
                    <div class="mb-4">
                        <label for="description" class="form-label small fw-semibold text-secondary">Detailed Feedback / Suggestion</label>
                        <textarea class="form-control yg-input" id="description" name="description" rows="5" required placeholder="Describe your suggestion or feedback in detail..."></textarea>
                    </div>

                    <button type="submit" class="btn btn-primary w-100 py-2.5 fw-semibold font-poppins">
                        <i class="bi bi-send-fill me-2"></i>Send Feedback
                    </button>
                </form>
            </div>
        </div>

        <!-- Feedback History Column -->
        <div class="col-lg-6">
            <div class="card-glass p-3 p-sm-4 h-100">
                <div class="d-flex align-items-center justify-content-between mb-3">
                    <h5 class="fw-bold text-primary mb-0 font-poppins">
                        <i class="bi bi-clock-history me-2"></i>My Submissions
                    </h5>
                    <span class="badge bg-primary-subtle text-primary rounded-pill px-3 py-1.5 fw-semibold"><?php echo count($myFeedbackList); ?> Total</span>
                </div>

                <?php if (empty($myFeedbackList)): ?>
                    <div class="text-center py-5 text-secondary">
                        <i class="bi bi-chat-square-dots text-muted" style="font-size: 3rem;"></i>
                        <h6 class="mt-3 fw-bold">No feedback submitted yet</h6>
                        <p class="small text-secondary mb-0">Your suggestions and problem reports will appear here after submission.</p>
                    </div>
                <?php else: ?>
                    <div class="d-flex flex-column gap-3 overflow-y-auto pe-1" style="max-height: 480px;">
                        <?php foreach ($myFeedbackList as $item): ?>
                            <div class="p-3 rounded border" style="background: var(--bg-card); border-color: var(--border-color) !important;">
                                <div class="d-flex align-items-start justify-content-between gap-2 mb-2">
                                    <h6 class="mb-0 fw-bold text-primary font-poppins" style="font-size: 0.95rem;"><?php echo sanitize($item['title']); ?></h6>
                                    <?php if ($item['status'] === 'open'): ?>
                                        <span class="badge bg-warning-subtle text-warning border border-warning-subtle rounded-pill px-2.5 py-1 small" style="font-size: 11px;">
                                            <i class="bi bi-clock me-1"></i>Under Review
                                        </span>
                                    <?php else: ?>
                                        <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2.5 py-1 small" style="font-size: 11px;">
                                            <i class="bi bi-check-circle-fill me-1"></i>Reviewed
                                        </span>
                                    <?php endif; ?>
                                </div>

                                <p class="small text-secondary mb-2" style="white-space: pre-line; line-height: 1.5;"><?php echo sanitize($item['description']); ?></p>

                                <div class="d-flex align-items-center justify-content-between text-muted small" style="font-size: 11px;">
                                    <span>
                                        <i class="bi bi-calendar3 me-1"></i><?php echo date('M d, Y · h:i A', strtotime($item['created_at'])); ?>
                                    </span>
                                    <?php if (!empty($item['token_number'])): ?>
                                        <span class="badge bg-secondary bg-opacity-10 text-secondary">
                                            Token #<?php echo sanitize($item['token_number']); ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
