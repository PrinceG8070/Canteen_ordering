<?php
/**
 * Admin Inventory Management
 * College Canteen Ordering & Management System
 */

$pageTitle = "Inventory Management";
require_once __DIR__ . '/../includes/header.php';
requireRole('admin');
require_once __DIR__ . '/../includes/inventory_helper.php';

$error = '';
$success = '';

// 1. Process Actions (Add Stock / Add Ingredient / Edit Ingredient)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate CSRF
    if (!isset($_POST['csrf_token']) || !validateCSRFToken($_POST['csrf_token'])) {
        die("CSRF Token validation failed.");
    }

    if (isset($_POST['action'])) {
        $action = $_POST['action'];

        // Add New Ingredient
        if ($action === 'add') {
            $name = trim($_POST['item_name'] ?? '');
            $stock = (float)($_POST['current_stock'] ?? 0);
            $unit = trim($_POST['unit'] ?? 'g');
            $limit = (float)($_POST['low_stock_limit'] ?? 0);

            if (empty($name)) {
                $error = "Ingredient name cannot be empty.";
            } else {
                try {
                    $stmt = $pdo->prepare("INSERT INTO inventory (item_name, current_stock, unit, low_stock_limit) VALUES (?, ?, ?, ?)");
                    $stmt->execute([$name, $stock, $unit, $limit]);
                    $success = "Ingredient added successfully.";
                    logAudit($pdo, $_SESSION['user_id'], "Added ingredient: " . $name);
                    
                    // Trigger sold-out recalculation
                    checkSoldOutStatus($pdo);
                } catch (PDOException $e) {
                    $error = "Ingredient already exists or database error occurred.";
                }
            }
        }
        
        // Update Existing Stock / Edit details
        elseif ($action === 'edit') {
            $id = (int)$_POST['id'];
            $stock = (float)$_POST['current_stock'];
            $limit = (float)$_POST['low_stock_limit'];
            
            try {
                $stmt = $pdo->prepare("UPDATE inventory SET current_stock = ?, low_stock_limit = ? WHERE id = ?");
                $stmt->execute([$stock, $limit, $id]);
                $success = "Inventory stock updated successfully.";
                logAudit($pdo, $_SESSION['user_id'], "Updated stock for ingredient ID: " . $id);
                
                // Trigger sold-out recalculation
                checkSoldOutStatus($pdo);
            } catch (PDOException $e) {
                $error = "Failed to update inventory.";
            }
        }
    }
}

// Handle deletion of ingredient
if (isset($_GET['delete'])) {
    if (!isset($_GET['csrf_token']) || !validateCSRFToken($_GET['csrf_token'])) {
        $error = "CSRF Token validation failed.";
    } else {
        $delId = (int)$_GET['delete'];
        try {
            $stmt = $pdo->prepare("SELECT item_name FROM inventory WHERE id = ?");
            $stmt->execute([$delId]);
            $delItem = $stmt->fetch();
            
            if ($delItem) {
                $stmt = $pdo->prepare("DELETE FROM inventory WHERE id = ?");
                $stmt->execute([$delId]);
                $success = "Ingredient deleted successfully.";
                logAudit($pdo, $_SESSION['user_id'], "Deleted ingredient: " . $delItem['item_name']);
                
                checkSoldOutStatus($pdo);
            }
        } catch (PDOException $e) {
            $error = "Cannot delete ingredient. It is currently linked to one or more menu items.";
        }
    }
}

// 2. Fetch inventory list
try {
    $inventory = $pdo->query("SELECT * FROM inventory ORDER BY item_name ASC")->fetchAll();
} catch (PDOException $e) {
    die("DB error: " . $e->getMessage());
}
?>

<?php require_once __DIR__ . '/../includes/navbar.php'; ?>

<div class="container yg-container my-5">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-3">
        <div>
            <h2 class="text-primary mb-0" style="font-family: var(--font-heading);">Inventory Tracking</h2>
            <p class="text-secondary small mb-0" style="font-family: var(--font-body);">Track kitchen ingredients, trigger stock alerts, and control item availabilities</p>
        </div>
        <button class="yg-btn yg-btn-primary" data-bs-toggle="modal" data-bs-target="#inventoryModal" onclick="openAddModal()"><i class="bi bi-plus-lg me-1"></i>Add New Ingredient</button>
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

    <!-- Inventory Stock Table -->
    <div class="card-glass p-4 mb-5" style="border-radius: var(--border-radius-lg);">
        <div class="table-responsive">
            <table class="table align-middle" style="font-family: var(--font-body);">
                <thead>
                    <tr style="font-family: var(--font-heading); font-weight: 700; color: var(--text-primary);">
                        <th>ID</th>
                        <th>Ingredient Name</th>
                        <th>Current Stock Level</th>
                        <th>Unit</th>
                        <th>Low Stock Limit</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($inventory) === 0): ?>
                        <tr>
                            <td colspan="7" class="text-center text-secondary py-5">No ingredients registered.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($inventory as $item): ?>
                            <?php 
                            $isLow = $item['current_stock'] <= $item['low_stock_limit'];
                            ?>
                            <tr class="<?php echo $isLow ? 'table-danger-subtle' : ''; ?>" style="border-color: var(--border-glass) !important;">
                                <td>#<?php echo $item['id']; ?></td>
                                <td><h6 class="mb-0 fw-bold"><?php echo sanitize($item['item_name']); ?></h6></td>
                                <td>
                                    <span class="fw-bold <?php echo $isLow ? 'text-danger' : 'text-success'; ?>">
                                        <?php echo number_format($item['current_stock'], 1); ?>
                                    </span>
                                </td>
                                <td><span class="badge bg-secondary-subtle text-secondary-emphasis" style="border-radius: 6px;"><?php echo sanitize($item['unit']); ?></span></td>
                                <td><?php echo number_format($item['low_stock_limit'], 1); ?></td>
                                <td>
                                    <?php if ($isLow): ?>
                                        <span class="yg-badge yg-badge-nonveg px-3 py-1 fw-bold" style="border-radius: 20px;"><i class="bi bi-exclamation-triangle me-1"></i>Low Stock</span>
                                    <?php else: ?>
                                        <span class="yg-badge yg-badge-veg px-3 py-1 fw-bold" style="border-radius: 20px;"><i class="bi bi-check-circle me-1"></i>Sufficient</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <div class="d-flex justify-content-end gap-2 align-items-center">
                                        <button class="yg-btn yg-btn-outline btn-sm py-1 px-3" 
                                                data-bs-toggle="modal" 
                                                data-bs-target="#inventoryModal" 
                                                style="font-size: 12px; border-radius: 8px;"
                                                onclick='openEditModal(<?php echo json_encode($item); ?>)'>
                                            Update Stock
                                        </button>
                                        <a href="inventory.php?delete=<?php echo $item['id']; ?>&csrf_token=<?php echo getCSRFToken(); ?>" class="yg-btn yg-btn-outline btn-sm py-1 px-3 border-danger" style="font-size: 12px; border-radius: 8px; color: #EF4444 !important;" onclick="return confirm('Delete this ingredient? This will clear its associations with menu items.');">Delete</a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal for Adding / Editing Inventory Item -->
<div class="modal fade" id="inventoryModal" tabindex="-1" aria-labelledby="inventoryModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content yg-modal-content border-0 card-glass" style="border-radius: var(--border-radius-lg);">
            <form action="inventory.php" method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo getCSRFToken(); ?>">
                <input type="hidden" id="modal-action" name="action" value="add">
                <input type="hidden" id="modal-id" name="id" value="">

                <div class="modal-header border-0 pb-0">
                    <h5 class="modal-title fw-bold text-primary" id="inventoryModalLabel">Add Ingredient</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                
                <div class="modal-body py-4">
                    <div class="mb-3" id="name-group">
                        <label for="modal-name" class="form-label text-secondary small fw-bold">Ingredient Name</label>
                        <input type="text" class="yg-input form-glass-input" id="modal-name" name="item_name" required placeholder="Bread, Cheese, Vegetables" style="border-radius: 8px;">
                      </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="modal-stock" class="form-label text-secondary small fw-bold">Current Stock</label>
                            <input type="number" step="0.1" class="yg-input form-glass-input" id="modal-stock" name="current_stock" required style="border-radius: 8px;">
                        </div>
                        <div class="col-md-6 mb-3" id="unit-group">
                            <label for="modal-unit" class="form-label text-secondary small fw-bold">Unit</label>
                            <select class="yg-input form-glass-input" id="modal-unit" name="unit" required style="border-radius: 8px; padding: 10px 14px;">
                                <option value="g">Grams (g)</option>
                                <option value="ml">Milliliters (ml)</option>
                                <option value="pcs">Pieces (pcs)</option>
                            </select>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="modal-limit" class="form-label text-secondary small fw-bold">Low Stock Threshold Limit</label>
                        <input type="number" step="0.1" class="yg-input form-glass-input" id="modal-limit" name="low_stock_limit" required style="border-radius: 8px;">
                    </div>
                </div>

                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="yg-btn yg-btn-outline" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="yg-btn yg-btn-primary" id="modal-submit-btn">Add Ingredient</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function openAddModal() {
    document.getElementById('inventoryModalLabel').innerText = "Add Ingredient";
    document.getElementById('modal-action').value = "add";
    document.getElementById('modal-id').value = "";
    document.getElementById('modal-submit-btn').innerText = "Add Ingredient";
    
    // Show fields
    document.getElementById('name-group').style.display = 'block';
    document.getElementById('unit-group').style.display = 'block';
    
    // Reset values
    document.getElementById('modal-name').value = "";
    document.getElementById('modal-stock').value = "";
    document.getElementById('modal-unit').value = "g";
    document.getElementById('modal-limit').value = "";
}

function openEditModal(item) {
    document.getElementById('inventoryModalLabel').innerText = "Update Ingredient Stock";
    document.getElementById('modal-action').value = "edit";
    document.getElementById('modal-id').value = item.id;
    document.getElementById('modal-submit-btn').innerText = "Update Stock";
    
    // Hide name & unit (they shouldn't change normally, or are read-only)
    document.getElementById('name-group').style.display = 'none';
    document.getElementById('unit-group').style.display = 'none';
    
    // Fill values
    document.getElementById('modal-stock').value = item.current_stock;
    document.getElementById('modal-limit').value = item.low_stock_limit;
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
