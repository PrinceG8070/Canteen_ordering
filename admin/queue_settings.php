<?php
/**
 * Admin Queue & System Settings
 * College Canteen Ordering & Management System
 */

$pageTitle = "Queue Settings";
require_once __DIR__ . '/../includes/header.php';
requireRole('admin');

$error = '';
$success = '';

// 1. Save Settings
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate CSRF
    if (!isset($_POST['csrf_token']) || !validateCSRFToken($_POST['csrf_token'])) {
        die("CSRF Token validation failed.");
    }

    $keys = [
        'teacher_priority_pct', 
        'max_orders_per_slot', 
        'pickup_interval_mins', 
        'kitchen_capacity', 
        'max_queue_size'
    ];
    
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare("INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?");
        
        foreach ($keys as $key) {
            $val = trim($_POST[$key] ?? '');
            if ($val === '') continue;
            
            // Validate inputs are positive integers
            if (!is_numeric($val) || (int)$val < 0) {
                throw new Exception("Setting '{$key}' must be a valid positive number.");
            }
            
            $stmt->execute([$key, $val, $val]);
        }
        
        logAudit($pdo, $_SESSION['user_id'], "Updated system configuration settings.");
        $pdo->commit();
        $success = "System settings updated successfully.";
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $error = $e->getMessage();
    }
}

// 2. Fetch current configurations
$configVals = [
    'teacher_priority_pct' => DEFAULT_TEACHER_PRIORITY_PCT,
    'max_orders_per_slot' => DEFAULT_MAX_ORDERS_PER_SLOT,
    'pickup_interval_mins' => DEFAULT_SLOT_INTERVAL_MINS,
    'kitchen_capacity' => DEFAULT_KITCHEN_CAPACITY,
    'max_queue_size' => DEFAULT_MAX_QUEUE_SIZE
];

try {
    $res = $pdo->query("SELECT * FROM system_settings")->fetchAll();
    foreach ($res as $row) {
        $configVals[$row['setting_key']] = $row['setting_value'];
    }
} catch (PDOException $e) {
    $error = "Failed to load settings: " . $e->getMessage();
}
?>

<?php require_once __DIR__ . '/../includes/navbar.php'; ?>

<div class="container yg-container my-4">
    <div class="admin-header-row mb-4">
        <div>
            <div class="d-flex align-items-center gap-2 mb-1">
                <span class="badge" style="background: linear-gradient(135deg, #FF6B35, #E65A28); color: #fff; font-size: 11px; font-weight: 700; letter-spacing: 0.5px; padding: 4px 8px; border-radius: 6px;">CONFIGURATION</span>
                <h2 class="text-primary mb-0" style="font-family: var(--font-heading); font-size: clamp(1.4rem, 3vw, 1.9rem);">System & Queue Settings</h2>
            </div>
            <p class="text-secondary small mb-0" style="font-family: var(--font-body);">Fine-tune kitchen throughput, slot limits, and teacher priority algorithms</p>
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

    <div class="row g-4 mb-5 justify-content-center">
        <div class="col-12 col-lg-8">
            <div class="card-glass p-3 p-md-5" style="border-radius: var(--border-radius-lg);">
                <form action="queue_settings.php" method="POST" style="font-family: var(--font-body);">
                    <input type="hidden" name="csrf_token" value="<?php echo getCSRFToken(); ?>">

                    <!-- 1. Teacher Priority Ratio -->
                    <div class="mb-4 pb-3 border-bottom" style="border-color: rgba(255,255,255,0.08) !important;">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label for="teacher_priority_pct" class="form-label text-secondary small fw-bold mb-0">Teacher Priority Ratio (%)</label>
                            <span class="badge bg-warning-subtle text-warning-emphasis" style="border-radius: 6px;">Algorithm Weight</span>
                        </div>
                        <div class="input-group">
                            <input type="number" class="yg-input form-glass-input" id="teacher_priority_pct" name="teacher_priority_pct" value="<?php echo (int)$configVals['teacher_priority_pct']; ?>" required min="0" max="100" style="border-radius: 8px 0 0 8px;">
                            <span class="input-group-text bg-transparent text-secondary border-start-0" style="border-color: var(--border-glass); border-radius: 0 8px 8px 0;">%</span>
                        </div>
                        <span class="small text-muted d-block mt-1">Determines preferential order position calculated dynamically in kitchen queue.</span>
                    </div>

                    <!-- 2. Orders Capacity Limit Per 15-Minute Slot -->
                    <div class="mb-4 pb-3 border-bottom" style="border-color: rgba(255,255,255,0.08) !important;">
                        <label for="max_orders_per_slot" class="form-label text-secondary small fw-bold">Maximum Orders Per Time Slot</label>
                        <input type="number" class="yg-input form-glass-input" id="max_orders_per_slot" name="max_orders_per_slot" value="<?php echo (int)$configVals['max_orders_per_slot']; ?>" required min="1" style="border-radius: 8px;">
                        <span class="small text-muted d-block mt-1">Caps checkout capacity. Slots exceeding this will show "Slot Full" to students.</span>
                    </div>

                    <!-- 3. Pickup Intervals Offset Mins -->
                    <div class="mb-4 pb-3 border-bottom" style="border-color: rgba(255,255,255,0.08) !important;">
                        <label for="pickup_interval_mins" class="form-label text-secondary small fw-bold">Pickup Time Interval Steps (Minutes)</label>
                        <select class="yg-input form-glass-input" id="pickup_interval_mins" name="pickup_interval_mins" required style="border-radius: 8px; padding: 10px 14px;">
                            <option value="5" <?php echo (int)$configVals['pickup_interval_mins'] === 5 ? 'selected' : ''; ?>>5 Minutes</option>
                            <option value="10" <?php echo (int)$configVals['pickup_interval_mins'] === 10 ? 'selected' : ''; ?>>10 Minutes</option>
                            <option value="15" <?php echo (int)$configVals['pickup_interval_mins'] === 15 ? 'selected' : ''; ?>>15 Minutes (Recommended)</option>
                            <option value="30" <?php echo (int)$configVals['pickup_interval_mins'] === 30 ? 'selected' : ''; ?>>30 Minutes</option>
                        </select>
                        <span class="small text-muted d-block mt-1">Interval step between selectable pickup slots at checkout.</span>
                    </div>

                    <!-- 4. Kitchen Capacity (Max active orders cooked concurrently) -->
                    <div class="mb-4 pb-3 border-bottom" style="border-color: rgba(255,255,255,0.08) !important;">
                        <label for="kitchen_capacity" class="form-label text-secondary small fw-bold">Concurrently Active Kitchen Capacity</label>
                        <input type="number" class="yg-input form-glass-input" id="kitchen_capacity" name="kitchen_capacity" value="<?php echo (int)$configVals['kitchen_capacity']; ?>" required min="1" style="border-radius: 8px;">
                        <span class="small text-muted d-block mt-1">Parallel cooking limits used to compute estimated wait time counters.</span>
                    </div>

                    <!-- 5. Max Queue Buffer Size -->
                    <div class="mb-4">
                        <label for="max_queue_size" class="form-label text-secondary small fw-bold">Maximum Allowed Queue Capacity Size</label>
                        <input type="number" class="yg-input form-glass-input" id="max_queue_size" name="max_queue_size" value="<?php echo (int)$configVals['max_queue_size']; ?>" required min="1" style="border-radius: 8px;">
                        <span class="small text-muted d-block mt-1">Global hard ceiling of active pending orders before system triggers backpressure.</span>
                    </div>

                    <button type="submit" class="yg-btn yg-btn-primary w-100 py-3 mt-3 d-flex align-items-center justify-content-center gap-2" style="min-height: 48px; font-weight: 700;">
                        <i class="bi bi-check2-circle fs-5"></i> Save System Configurations
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
