<?php
/**
 * Admin Wallet & Transaction Logs
 * College Canteen Ordering & Management System
 */

$pageTitle = "Wallets & Transaction Logs";
require_once __DIR__ . '/../includes/auth_helper.php';
requireRole('admin');
require_once __DIR__ . '/../includes/header.php';

$error = '';
$success = '';

// 1. Process Manual Wallet Adjustment Action
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate CSRF
    if (!isset($_POST['csrf_token']) || !validateCSRFToken($_POST['csrf_token'])) {
        die("CSRF Token validation failed.");
    }

    if (isset($_POST['action']) && $_POST['action'] === 'adjust_wallet') {
        $targetUserId = (int)($_POST['user_id'] ?? 0);
        $amount = (float)($_POST['amount'] ?? 0.00);
        $reason = trim($_POST['reason'] ?? 'Manual admin adjustment');

        if ($targetUserId <= 0) {
            $error = "Please select a valid user.";
        } elseif ($amount === 0.00) {
            $error = "Adjustment amount cannot be zero.";
        } else {
            try {
                $pdo->beginTransaction();
                
                // Get target user role first
                $stmtRole = $pdo->prepare("SELECT role FROM users WHERE user_id = ?");
                $stmtRole->execute([$targetUserId]);
                $targetRole = $stmtRole->fetchColumn();
                
                if (!$targetRole || strcasecmp($targetRole, 'admin') === 0) {
                    throw new Exception("User not found or is an administrator.");
                }
                
                $walletTable = (strcasecmp($targetRole, 'teacher') === 0) ? 'teachers' : 'students';
                
                // Get target user details
                $stmtUser = $pdo->prepare("SELECT u.name AS full_name, w.college_id, w.wallet_balance FROM $walletTable w JOIN users u ON w.user_id = u.user_id WHERE w.user_id = ? FOR UPDATE");
                $stmtUser->execute([$targetUserId]);
                $targetUser = $stmtUser->fetch();
                
                if (!$targetUser) {
                    throw new Exception("User not found.");
                }

                $newBalance = $targetUser['wallet_balance'] + $amount;
                if ($newBalance < 0) {
                    throw new Exception("Insufficient wallet balance. User balance cannot go below ₹0.00.");
                }

                // Update user wallet balance in role sub-table
                $stmtUpdate = $pdo->prepare("UPDATE $walletTable SET wallet_balance = ? WHERE user_id = ?");
                $stmtUpdate->execute([$newBalance, $targetUserId]);

                // Log audit trail
                $actionMsg = "Admin adjusted wallet by ₹" . number_format($amount, 2) . " for user: " . $targetUser['college_id'] . " (Reason: " . $reason . ")";
                logAudit($pdo, $_SESSION['user_id'], $actionMsg);

                // Add system notification for target user
                $notifTitle = $amount > 0 ? "Credits Added" : "Credits Debited";
                $notifMsg = "Your wallet balance was adjusted by admin. Amount: ₹" . number_format(abs($amount), 2) . ($amount > 0 ? " added" : " debited") . ". New Balance: ₹" . number_format($newBalance, 2) . ".";
                $stmtNotify = $pdo->prepare("INSERT INTO notifications (user_id, title, message, type) VALUES (?, ?, ?, 'broadcast')");
                $stmtNotify->execute([$targetUserId, $notifTitle, $notifMsg]);

                $pdo->commit();
                $success = "Wallet adjusted successfully for " . sanitize($targetUser['full_name']) . ". Current Balance: ₹" . number_format($newBalance, 2);
            } catch (Exception $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $error = $e->getMessage();
            }
        }
    }
}

// 2. Fetch Student & Teacher User Accounts for Dropdown/Table
try {
    $sqlUsers = "
        SELECT u.user_id AS id, LOWER(u.role) AS role,
               u.name AS full_name,
               COALESCE(t.college_id, s.college_id) AS college_id,
               COALESCE(t.wallet_balance, s.wallet_balance) AS wallet_balance
        FROM users u
        LEFT JOIN teachers t ON u.user_id = t.user_id AND u.role = 'TEACHER'
        LEFT JOIN students s ON u.user_id = s.user_id AND u.role = 'STUDENT'
        WHERE u.role IN ('student', 'teacher', 'STUDENT', 'TEACHER')
        ORDER BY u.role ASC, full_name ASC
    ";
    $stmtUsers = $pdo->query($sqlUsers);
    $allUsers = $stmtUsers->fetchAll();
} catch (PDOException $e) {
    die("Error fetching users: " . $e->getMessage());
}

// 3. Fetch Transaction/Recharge Logs from audit_logs
// We check for actions containing keywords like "wallet", "credit", "recharge", "adjusted", "payment", "refunded"
try {
    $logQuery = "
        SELECT a.*, 
               u.name AS admin_name, 
               COALESCE(t.college_id, s.college_id, 'ADM001') AS admin_cid
        FROM audit_logs a
        LEFT JOIN users u ON a.user_id = u.user_id
        LEFT JOIN admins adm ON u.user_id = adm.user_id AND u.role = 'ADMIN'
        LEFT JOIN teachers t ON u.user_id = t.user_id AND u.role = 'TEACHER'
        LEFT JOIN students s ON u.user_id = s.user_id AND u.role = 'STUDENT'
        WHERE a.action LIKE :wallet 
           OR a.action LIKE :credit 
           OR a.action LIKE :recharge
           OR a.action LIKE :refund
           OR a.action LIKE :adjust
        ORDER BY a.created_at DESC
        LIMIT 100
    ";
    $stmtLogs = $pdo->prepare($logQuery);
    $stmtLogs->execute([
        ':wallet' => '%wallet%',
        ':credit' => '%credit%',
        ':recharge' => '%recharged%',
        ':refund' => '%Refunded%',
        ':adjust' => '%adjusted%'
    ]);
    $rechargeLogs = $stmtLogs->fetchAll();
} catch (PDOException $e) {
    die("Error fetching transaction logs: " . $e->getMessage());
}
?>

<?php require_once __DIR__ . '/../includes/navbar.php'; ?>

<div class="container yg-container my-5">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-3">
        <div>
            <h2 class="text-primary mb-0" style="font-family: var(--font-heading);">Wallet & Recharge Management</h2>
            <p class="text-secondary small mb-0" style="font-family: var(--font-body);">Perform wallet adjustments, verify balances, and audit credit recharge transactions</p>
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

    <div class="row g-4">
        <!-- Left: Quick Adjustments Panel -->
        <div class="col-lg-4">
            <div class="card-glass p-4" style="border-radius: var(--border-radius-lg);">
                <h5 class="fw-bold text-primary mb-3" style="font-family: var(--font-heading);"><i class="bi bi-wallet2 me-2"></i>Adjust Wallet Balance</h5>
                <form action="transactions.php" method="POST" style="font-family: var(--font-body);">
                    <input type="hidden" name="csrf_token" value="<?php echo getCSRFToken(); ?>">
                    <input type="hidden" name="action" value="adjust_wallet">

                    <div class="mb-3">
                        <label for="user_id" class="form-label text-secondary small fw-bold">Select User</label>
                        <select class="yg-input form-glass-input" id="user_id" name="user_id" required style="border-radius: 8px; padding: 10px 14px;">
                            <option value="">Choose User...</option>
                            <?php foreach ($allUsers as $u): ?>
                                <option value="<?php echo $u['id']; ?>">
                                    [<?php echo ucfirst($u['role']); ?>] <?php echo sanitize($u['full_name']); ?> (<?php echo sanitize($u['college_id']); ?>) - Balance: ₹<?php echo number_format($u['wallet_balance'], 2); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label for="amount" class="form-label text-secondary small fw-bold">Adjustment Amount (₹)</label>
                        <input type="number" step="0.01" class="yg-input form-glass-input" id="amount" name="amount" required placeholder="Use + for Add, - for Deduct" style="border-radius: 8px;">
                        <span class="small text-muted d-block mt-1">E.g., enter 150.00 to add credits, or -50.00 to deduct.</span>
                    </div>

                    <div class="mb-3">
                        <label for="reason" class="form-label text-secondary small fw-bold">Reason / Reference</label>
                        <input type="text" class="yg-input form-glass-input" id="reason" name="reason" placeholder="E.g., Cash top-up at counter, correction" style="border-radius: 8px;">
                    </div>

                    <button type="submit" class="yg-btn yg-btn-primary w-100 py-2.5 mt-2">Apply Adjustment</button>
                </form>
            </div>
        </div>

        <!-- Right: Recent Transaction Audit Log -->
        <div class="col-lg-8">
            <div class="card-glass p-4" style="border-radius: var(--border-radius-lg); min-height: 480px;">
                <h5 class="fw-bold text-primary mb-3" style="font-family: var(--font-heading);"><i class="bi bi-clock-history me-2"></i>Wallet Transaction Audit Trail</h5>
                <div class="table-responsive">
                    <table class="table align-middle" style="font-family: var(--font-body); font-size: 13px;">
                        <thead>
                            <tr style="font-family: var(--font-heading); font-weight: 700; color: var(--text-primary);">
                                <th>Timestamp</th>
                                <th>Operator</th>
                                <th>Action/Details</th>
                                <th>IP Address</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($rechargeLogs) === 0): ?>
                                <tr>
                                    <td colspan="4" class="text-center text-secondary py-5">No wallet transaction logs found.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($rechargeLogs as $log): ?>
                                    <tr style="border-color: var(--border-glass) !important;">
                                        <td class="text-secondary"><?php echo date('M d, h:i A', strtotime($log['created_at'])); ?></td>
                                        <td>
                                            <?php if ($log['admin_cid']): ?>
                                                <span class="badge bg-secondary-subtle text-secondary-emphasis" style="border-radius: 6px;"><?php echo sanitize($log['admin_cid']); ?></span>
                                            <?php else: ?>
                                                <span class="badge bg-light text-secondary" style="border-radius: 6px;">System</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="fw-medium text-dark-emphasis"><?php echo sanitize($log['action']); ?></td>
                                        <td class="text-muted"><?php echo sanitize($log['ip_address']); ?></td>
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