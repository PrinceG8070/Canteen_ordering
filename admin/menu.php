<?php
/**
 * Admin Menu Management
 * College Canteen Ordering & Management System
 */

$pageTitle = "Menu Management";
require_once __DIR__ . '/../includes/auth_helper.php';
requireRole('admin');
require_once __DIR__ . '/../includes/inventory_helper.php';

$error = '';
$success = '';

// Create upload directory if it doesn't exist
$uploadDir = __DIR__ . '/../uploads/';
if (!file_exists($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

// 1. Process Menu Actions (Add / Edit / Delete / Toggle Availability)
if ($_SERVER['REQUEST_METHOD'] === 'POST' || isset($_REQUEST['action'])) {
    $action = $_REQUEST['action'] ?? '';
    
    // AJAX Quick Toggle Availability (Zero Page Reload)
    if ($action === 'toggle_availability') {
        $itemId = (int)($_REQUEST['id'] ?? 0);
        $newStatus = (int)($_REQUEST['status'] ?? 0);
        
        try {
            $stmt = $pdo->prepare("UPDATE menu_items SET is_available = ? WHERE id = ?");
            $stmt->execute([$newStatus, $itemId]);
            
            $stmtItem = $pdo->prepare("SELECT name FROM menu_items WHERE id = ?");
            $stmtItem->execute([$itemId]);
            $itemName = $stmtItem->fetchColumn() ?: 'Item';
            
            logAudit($pdo, $_SESSION['user_id'], ($newStatus ? "Enabled" : "Disabled") . " availability for food item: " . $itemName);
            
            header('Content-Type: application/json');
            echo json_encode([
                'success' => true,
                'id' => $itemId,
                'is_available' => $newStatus,
                'message' => $itemName . " is now " . ($newStatus ? "Available" : "Disabled / Unavailable")
            ]);
            exit();
        } catch (PDOException $e) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
            exit();
        }
    }

    // Add or Edit Menu Item via Form Submit
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($action === 'add' || $action === 'edit')) {
        // Validate CSRF
        if (!isset($_POST['csrf_token']) || !validateCSRFToken($_POST['csrf_token'])) {
            die("CSRF Token validation failed.");
        }

        $name = trim($_POST['name'] ?? '');
        $category_id = (int)($_POST['category_id'] ?? 0);
        $description = trim($_POST['description'] ?? '');
        $price = (float)($_POST['price'] ?? 0.00);
        $prep_time = (int)($_POST['prep_time'] ?? 0);
        $calories = (int)($_POST['calories'] ?? 0);
        $ingredients = trim($_POST['ingredients'] ?? '');
        $allergens = trim($_POST['allergens'] ?? '');
        $is_veg = isset($_POST['is_veg']) ? 1 : 0;
        $is_available = isset($_POST['is_available']) ? 1 : 0;
        $available_from = !empty($_POST['available_from']) ? $_POST['available_from'] : null;
        $available_until = !empty($_POST['available_until']) ? $_POST['available_until'] : null;
        $daily_limit = (int)($_POST['daily_limit'] ?? 100);
        $remaining_quantity = (int)($_POST['remaining_quantity'] ?? 100);
        $is_high_protein = isset($_POST['is_high_protein']) ? 1 : 0;
        $is_low_cal = isset($_POST['is_low_cal']) ? 1 : 0;
        
        // Image Upload Handling
        $image_path = $_POST['existing_image'] ?? 'default_food.jpg';
        if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
            $fileTmpPath = $_FILES['image']['tmp_name'];
            $fileName = $_FILES['image']['name'];
            $fileSize = $_FILES['image']['size'];
            $fileNameCmps = explode(".", $fileName);
            $fileExtension = strtolower(end($fileNameCmps));
            
            $allowedExtensions = ['jpg', 'jpeg', 'png', 'webp'];
            if (in_array($fileExtension, $allowedExtensions)) {
                if ($fileSize <= 2 * 1024 * 1024) { // Max 2MB
                    $newFileName = uniqid('food_', true) . '.' . $fileExtension;
                    $dest_path = $uploadDir . $newFileName;
                    
                    if (move_uploaded_file($fileTmpPath, $dest_path)) {
                        $image_path = $newFileName;
                    } else {
                        $error = 'Error moving uploaded file.';
                    }
                } else {
                    $error = 'Uploaded file is too large. Max size is 2MB.';
                }
            } else {
                $error = 'Invalid image file type. Allowed: JPG, PNG, WEBP.';
            }
        }

        if ($price <= 0) {
            $error = 'Price must be a positive number.';
        }
        if ($prep_time <= 0) {
            $error = 'Preparation time must be a positive integer.';
        }

        if (empty($error)) {
            try {
                if ($action === 'add') {
                    $stmt = $pdo->prepare("
                        INSERT INTO menu_items 
                        (name, category_id, description, price, prep_time, calories, ingredients, allergens, image_path, is_veg, is_available, available_from, available_until, daily_limit, remaining_quantity, is_high_protein, is_low_cal) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ");
                    $stmt->execute([
                        $name, $category_id, $description, $price, $prep_time, $calories, $ingredients, $allergens, $image_path, $is_veg, $is_available, $available_from, $available_until, $daily_limit, $remaining_quantity, $is_high_protein, $is_low_cal
                    ]);
                    $success = "Menu item added successfully.";
                    logAudit($pdo, $_SESSION['user_id'], "Added menu item: " . $name);
                } else {
                    $id = (int)$_POST['id'];
                    $stmt = $pdo->prepare("
                        UPDATE menu_items SET 
                            name = ?, category_id = ?, description = ?, price = ?, prep_time = ?, calories = ?, ingredients = ?, 
                            allergens = ?, image_path = ?, is_veg = ?, is_available = ?, available_from = ?, available_until = ?, daily_limit = ?, remaining_quantity = ?, 
                            is_high_protein = ?, is_low_cal = ?
                        WHERE id = ?
                    ");
                    $stmt->execute([
                        $name, $category_id, $description, $price, $prep_time, $calories, $ingredients, $allergens, $image_path, $is_veg, $is_available, $available_from, $available_until, $daily_limit, $remaining_quantity, $is_high_protein, $is_low_cal, $id
                    ]);
                    $success = "Menu item updated successfully.";
                    logAudit($pdo, $_SESSION['user_id'], "Updated menu item ID: " . $id);
                }
            } catch (PDOException $e) {
                $error = "Database error: " . $e->getMessage();
            }
        }
    }
}

// Handle deletion
if (isset($_GET['delete'])) {
    if (!isset($_GET['csrf_token']) || !validateCSRFToken($_GET['csrf_token'])) {
        $error = "CSRF Token validation failed.";
    } else {
        $delId = (int)$_GET['delete'];
        try {
            $stmt = $pdo->prepare("SELECT name FROM menu_items WHERE id = ?");
            $stmt->execute([$delId]);
            $delItem = $stmt->fetch();
            
            if ($delItem) {
                $stmt = $pdo->prepare("DELETE FROM menu_items WHERE id = ?");
                $stmt->execute([$delId]);
                $success = "Menu item deleted successfully.";
                logAudit($pdo, $_SESSION['user_id'], "Deleted menu item: " . $delItem['name']);
            }
        } catch (PDOException $e) {
            $error = "Cannot delete item. It may be linked to previous orders.";
        }
    }
}

// 2. Fetch Categories and Menu Items
try {
    $categories = $pdo->query("SELECT * FROM categories ORDER BY name ASC")->fetchAll();
    
    $menuItems = $pdo->query("
        SELECT m.*, c.name AS category_name 
        FROM menu_items m 
        LEFT JOIN categories c ON m.category_id = c.id 
        ORDER BY m.id DESC
    ")->fetchAll();
} catch (PDOException $e) {
    die("DB error: " . $e->getMessage());
}

require_once __DIR__ . '/../includes/header.php';
?>

<?php require_once __DIR__ . '/../includes/navbar.php'; ?>

<!-- Toast Alert Container -->
<div id="menu-toast-container" style="position: fixed; bottom: 24px; right: 24px; z-index: 9999; display: flex; flex-direction: column; gap: 8px;"></div>

<div class="container yg-container my-4">
    <!-- Header Row -->
    <div class="admin-header-row mb-4">
        <div>
            <div class="d-flex align-items-center gap-2 mb-1">
                <span class="badge" style="background: linear-gradient(135deg, #FF6B35, #E65A28); color: #fff; font-size: 11px; font-weight: 700; letter-spacing: 0.5px; padding: 4px 8px; border-radius: 6px;">CATALOG</span>
                <h2 class="text-primary mb-0" style="font-family: var(--font-heading); font-size: clamp(1.4rem, 3vw, 1.9rem);">Menu Management</h2>
            </div>
            <p class="text-secondary small mb-0" style="font-family: var(--font-body);">Manage food availability toggles, serving time schedules, and pricing</p>
        </div>
        <button class="yg-btn yg-btn-primary d-flex align-items-center justify-content-center gap-2" data-bs-toggle="modal" data-bs-target="#menuModal" onclick="openAddModal()" style="min-height: 44px;">
            <i class="bi bi-plus-circle-fill fs-5"></i> Add Food Item
        </button>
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

    <!-- Search & Filter Controls -->
    <div class="admin-search-bar mb-4">
        <div class="admin-search-input-wrap flex-grow-1">
            <i class="bi bi-search"></i>
            <input type="text" id="menuSearchInput" placeholder="Search food by name, description, ingredients..." onkeyup="filterMenuItems()">
        </div>
        <div style="min-width: 180px;">
            <select class="form-select form-glass-input" id="menuCategoryFilter" onchange="filterMenuItems()" style="height: 46px; border-radius: 12px; font-size: 14px;">
                <option value="">All Categories (<?php echo count($menuItems); ?>)</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?php echo sanitize($cat['name']); ?>"><?php echo sanitize($cat['name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>

    <!-- Menu Items Container -->
    <div class="card-glass p-3 p-md-4 mb-5" style="border-radius: var(--border-radius-lg);">
        
        <?php if (count($menuItems) === 0): ?>
            <div class="text-center text-secondary py-5">
                <i class="bi bi-egg-fried text-muted" style="font-size: 3rem;"></i>
                <p class="mt-3 fw-bold">No menu items found. Click 'Add Food Item' to create one!</p>
            </div>
        <?php else: ?>

            <!-- 1. Desktop Table View (>= 992px) -->
            <div class="desktop-table-view table-responsive">
                <table class="table align-middle" id="desktopMenuTable" style="font-family: var(--font-body); font-size: 14px;">
                    <thead>
                        <tr style="font-family: var(--font-heading); font-weight: 700; color: var(--text-primary);">
                            <th>Image</th>
                            <th>Food Name</th>
                            <th>Category</th>
                            <th>Price</th>
                            <th>Prep Time</th>
                            <th>Stock</th>
                            <th>Badges</th>
                            <th>Availability & Schedule</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($menuItems as $item): ?>
                            <tr class="menu-item-row" 
                                data-name="<?php echo strtolower(sanitize($item['name'] . ' ' . $item['description'] . ' ' . $item['ingredients'])); ?>" 
                                data-category="<?php echo sanitize($item['category_name'] ?? ''); ?>"
                                style="border-color: var(--border-glass) !important;">
                                <td>
                                    <img src="<?php echo getProductImageUrl($item['image_path']); ?>" alt="food" style="width: 48px; height: 48px; object-fit: cover; border-radius: 10px; border: 1px solid var(--border-glass);">
                                </td>
                                <td>
                                    <h6 class="mb-0 fw-bold"><?php echo sanitize($item['name']); ?></h6>
                                    <span class="small text-muted d-block" style="max-width: 200px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: 12px;"><?php echo sanitize($item['description']); ?></span>
                                </td>
                                <td><span class="badge bg-secondary-subtle text-secondary-emphasis" style="border-radius: 6px;"><?php echo sanitize($item['category_name'] ?? 'Uncategorized'); ?></span></td>
                                <td class="fw-bold text-success fs-6">₹<?php echo number_format($item['price'], 2); ?></td>
                                <td><?php echo $item['prep_time']; ?> min</td>
                                <td>
                                    <span class="<?php echo $item['remaining_quantity'] <= 10 ? 'text-danger fw-bold' : ''; ?>">
                                        <?php echo $item['remaining_quantity']; ?>
                                    </span> / <?php echo $item['daily_limit']; ?>
                                </td>
                                <td>
                                    <div class="d-flex flex-wrap gap-1">
                                        <span class="<?php echo $item['is_veg'] ? 'yg-badge-veg' : 'yg-badge-nonveg'; ?> px-2 py-0.5 small fw-bold" style="border-radius: 12px; font-size: 11px;">
                                            <?php echo $item['is_veg'] ? 'Veg' : 'Non-Veg'; ?>
                                        </span>
                                        <?php if ($item['is_high_protein']): ?>
                                            <span class="badge bg-info text-white" style="font-size: 10px; border-radius: 12px; padding: 3px 8px;">Protein</span>
                                        <?php endif; ?>
                                        <?php if ($item['is_low_cal']): ?>
                                            <span class="badge bg-success text-white" style="font-size: 10px; border-radius: 12px; padding: 3px 8px;">Low Cal</span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td>
                                    <!-- Interactive 1-Click Availability Switch Toggle -->
                                    <div class="d-flex align-items-center gap-2">
                                        <label class="yg-toggle-btn" for="toggle-avail-desktop-<?php echo $item['id']; ?>" title="Toggle availability">
                                            <input class="yg-toggle-input" type="checkbox" id="toggle-avail-desktop-<?php echo $item['id']; ?>" <?php echo $item['is_available'] ? 'checked' : ''; ?> onchange="toggleItemAvailability(<?php echo $item['id']; ?>, this.checked, '<?php echo addslashes(sanitize($item['name'])); ?>')">
                                            <span class="yg-toggle-track">
                                                <span class="yg-toggle-thumb"></span>
                                            </span>
                                        </label>
                                        <span id="avail-status-text-desktop-<?php echo $item['id']; ?>" class="<?php echo $item['is_available'] ? 'text-success fw-bold' : 'text-secondary'; ?>" style="font-size: 12px;">
                                            <?php echo $item['is_available'] ? 'Available' : 'Disabled'; ?>
                                        </span>
                                    </div>

                                    <!-- Time Schedule Badge (if configured) -->
                                    <?php if (!empty($item['available_from']) || !empty($item['available_until'])): ?>
                                        <div class="mt-1">
                                            <span class="badge bg-warning-subtle text-warning-emphasis" style="font-size: 10px; border-radius: 6px; font-weight: 600;">
                                                <i class="bi bi-clock me-1"></i>
                                                <?php 
                                                if (!empty($item['available_from']) && !empty($item['available_until'])) {
                                                    echo date('h:i A', strtotime($item['available_from'])) . ' - ' . date('h:i A', strtotime($item['available_until']));
                                                } elseif (!empty($item['available_until'])) {
                                                    echo 'Till ' . date('h:i A', strtotime($item['available_until']));
                                                } elseif (!empty($item['available_from'])) {
                                                    echo 'From ' . date('h:i A', strtotime($item['available_from']));
                                                }
                                                ?>
                                            </span>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <div class="d-flex justify-content-end gap-2 align-items-center">
                                        <button class="btn btn-outline-primary btn-sm px-3" 
                                                data-bs-toggle="modal" 
                                                data-bs-target="#menuModal" 
                                                onclick='openEditModal(<?php echo json_encode($item); ?>)'
                                                style="border-radius: 8px;">
                                            <i class="bi bi-pencil-square me-1"></i>Edit
                                        </button>
                                        <a href="menu.php?delete=<?php echo $item['id']; ?>&csrf_token=<?php echo getCSRFToken(); ?>" class="btn btn-outline-danger btn-sm px-3" onclick="return confirm('Delete this menu item?');" style="border-radius: 8px;">
                                            <i class="bi bi-trash me-1"></i>Delete
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- 2. Mobile Cards View (< 992px) -->
            <div class="mobile-cards-view" id="mobileMenuCards">
                <?php foreach ($menuItems as $item): ?>
                    <div class="mobile-queue-card menu-item-card" 
                         data-name="<?php echo strtolower(sanitize($item['name'] . ' ' . $item['description'] . ' ' . $item['ingredients'])); ?>" 
                         data-category="<?php echo sanitize($item['category_name'] ?? ''); ?>">
                        <div class="d-flex gap-3 align-items-start mb-2">
                            <img src="<?php echo getProductImageUrl($item['image_path']); ?>" alt="food" style="width: 64px; height: 64px; object-fit: cover; border-radius: 12px; border: 1px solid var(--border-glass); flex-shrink: 0;">
                            <div class="flex-grow-1">
                                <div class="d-flex justify-content-between align-items-start">
                                    <h6 class="mb-1 fw-bold"><?php echo sanitize($item['name']); ?></h6>
                                    <span class="fw-bold text-success fs-6">₹<?php echo number_format($item['price'], 2); ?></span>
                                </div>
                                <span class="badge bg-secondary-subtle text-secondary-emphasis mb-1" style="border-radius: 6px;"><?php echo sanitize($item['category_name'] ?? 'Uncategorized'); ?></span>
                                <div class="d-flex flex-wrap gap-1 mt-1">
                                    <span class="<?php echo $item['is_veg'] ? 'yg-badge-veg' : 'yg-badge-nonveg'; ?> px-2 py-0.5 small fw-bold" style="border-radius: 12px; font-size: 11px;">
                                        <?php echo $item['is_veg'] ? 'Veg' : 'Non-Veg'; ?>
                                    </span>
                                    <?php if ($item['is_high_protein']): ?>
                                        <span class="badge bg-info text-white" style="font-size: 10px; border-radius: 12px; padding: 2px 6px;">Protein</span>
                                    <?php endif; ?>
                                    <?php if ($item['is_low_cal']): ?>
                                        <span class="badge bg-success text-white" style="font-size: 10px; border-radius: 12px; padding: 2px 6px;">Low Cal</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Mobile Availability Switch & Schedule -->
                        <div class="d-flex justify-content-between align-items-center py-2 border-top border-bottom my-2" style="border-color: var(--border-glass) !important;">
                            <div class="d-flex align-items-center gap-2">
                                <label class="yg-toggle-btn" for="toggle-avail-mobile-<?php echo $item['id']; ?>" title="Toggle availability">
                                    <input class="yg-toggle-input" type="checkbox" id="toggle-avail-mobile-<?php echo $item['id']; ?>" <?php echo $item['is_available'] ? 'checked' : ''; ?> onchange="toggleItemAvailability(<?php echo $item['id']; ?>, this.checked, '<?php echo addslashes(sanitize($item['name'])); ?>')">
                                    <span class="yg-toggle-track">
                                        <span class="yg-toggle-thumb"></span>
                                    </span>
                                </label>
                                <span id="avail-status-text-mobile-<?php echo $item['id']; ?>" class="<?php echo $item['is_available'] ? 'text-success fw-bold' : 'text-secondary'; ?> small" style="font-size: 12px;">
                                    <?php echo $item['is_available'] ? 'Available' : 'Disabled'; ?>
                                </span>
                            </div>

                            <?php if (!empty($item['available_from']) || !empty($item['available_until'])): ?>
                                <span class="badge bg-warning-subtle text-warning-emphasis" style="font-size: 10px; border-radius: 6px;">
                                    <i class="bi bi-clock me-1"></i>
                                    <?php 
                                    if (!empty($item['available_from']) && !empty($item['available_until'])) {
                                        echo date('h:i A', strtotime($item['available_from'])) . ' - ' . date('h:i A', strtotime($item['available_until']));
                                    } elseif (!empty($item['available_until'])) {
                                        echo 'Till ' . date('h:i A', strtotime($item['available_until']));
                                    } elseif (!empty($item['available_from'])) {
                                        echo 'From ' . date('h:i A', strtotime($item['available_from']));
                                    }
                                    ?>
                                </span>
                            <?php else: ?>
                                <span class="small text-secondary"><i class="bi bi-box-seam me-1"></i>Stock: <?php echo $item['remaining_quantity']; ?></span>
                            <?php endif; ?>
                        </div>

                        <div class="mobile-queue-actions">
                            <button class="btn btn-primary" 
                                    data-bs-toggle="modal" 
                                    data-bs-target="#menuModal" 
                                    onclick='openEditModal(<?php echo json_encode($item); ?>)'>
                                <i class="bi bi-pencil-square me-1"></i>Edit Food
                            </button>
                            <a href="menu.php?delete=<?php echo $item['id']; ?>&csrf_token=<?php echo getCSRFToken(); ?>" class="btn btn-outline-danger" onclick="return confirm('Delete this menu item?');">
                                <i class="bi bi-trash me-1"></i>Delete
                            </a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

        <?php endif; ?>
    </div>
</div>

<!-- Modal for Adding / Editing Menu Items with Time Scheduling -->
<div class="modal fade" id="menuModal" tabindex="-1" aria-labelledby="menuModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content yg-modal-content border-0 card-glass" style="border-radius: var(--border-radius-lg);">
            <form action="menu.php" method="POST" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?php echo getCSRFToken(); ?>">
                <input type="hidden" id="modal-action" name="action" value="add">
                <input type="hidden" id="modal-id" name="id" value="">
                <input type="hidden" id="modal-existing-image" name="existing_image" value="default_food.jpg">

                <div class="modal-header border-0 pb-0">
                    <h5 class="modal-title fw-bold text-primary" id="menuModalLabel">Add Food Item</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                
                <div class="modal-body py-3">
                    <div class="row">
                        <div class="col-12 col-md-6 mb-3">
                            <label for="modal-name" class="form-label text-secondary small fw-bold">Food Name</label>
                            <input type="text" class="form-control form-glass-input" id="modal-name" name="name" required style="border-radius: 10px; height: 46px;">
                        </div>
                        <div class="col-12 col-md-6 mb-3">
                            <label for="modal-category" class="form-label text-secondary small fw-bold">Category</label>
                            <select class="form-select form-glass-input" id="modal-category" name="category_id" required style="border-radius: 10px; height: 46px;">
                                <option value="">Select Category</option>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?php echo $cat['id']; ?>"><?php echo sanitize($cat['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="modal-description" class="form-label text-secondary small fw-bold">Description</label>
                        <textarea class="form-control form-glass-input" id="modal-description" name="description" rows="2" required style="border-radius: 10px;"></textarea>
                    </div>

                    <div class="row">
                        <div class="col-6 col-md-4 mb-3">
                            <label for="modal-price" class="form-label text-secondary small fw-bold">Price (₹)</label>
                            <input type="number" step="0.01" class="form-control form-glass-input" id="modal-price" name="price" required style="border-radius: 10px; height: 46px;">
                        </div>
                        <div class="col-6 col-md-4 mb-3">
                            <label for="modal-prep" class="form-label text-secondary small fw-bold">Prep Time (Min)</label>
                            <input type="number" class="form-control form-glass-input" id="modal-prep" name="prep_time" required style="border-radius: 10px; height: 46px;">
                        </div>
                        <div class="col-12 col-md-4 mb-3">
                            <label for="modal-calories" class="form-label text-secondary small fw-bold">Calories (kcal)</label>
                            <input type="number" class="form-control form-glass-input" id="modal-calories" name="calories" style="border-radius: 10px; height: 46px;">
                        </div>
                    </div>

                    <!-- Availability Scheduling Window -->
                    <div class="card p-3 mb-3" style="background: rgba(255, 107, 53, 0.05); border: 1px dashed rgba(255, 107, 53, 0.3); border-radius: 12px;">
                        <h6 class="fw-bold text-primary mb-2" style="font-size: 13px;"><i class="bi bi-clock-history me-1"></i>Food Serving Schedule (Optional)</h6>
                        <div class="row">
                            <div class="col-12 col-md-6 mb-2">
                                <label for="modal-available-from" class="form-label text-secondary small fw-bold">Available From (Start Time)</label>
                                <input type="time" class="form-control form-glass-input" id="modal-available-from" name="available_from" style="border-radius: 10px; height: 44px;">
                                <span class="small text-muted d-block mt-1" style="font-size: 11px;">Leave empty for all-day service</span>
                            </div>
                            <div class="col-12 col-md-6 mb-2">
                                <label for="modal-available-until" class="form-label text-secondary small fw-bold">Available Until / Cutoff Time</label>
                                <input type="time" class="form-control form-glass-input" id="modal-available-until" name="available_until" style="border-radius: 10px; height: 44px;">
                                <span class="small text-muted d-block mt-1" style="font-size: 11px;">E.g. 11:30 for Breakfast, 15:30 for Lunch</span>
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-6 mb-3">
                            <label for="modal-limit" class="form-label text-secondary small fw-bold">Daily Limit</label>
                            <input type="number" class="form-control form-glass-input" id="modal-limit" name="daily_limit" required style="border-radius: 10px; height: 46px;">
                        </div>
                        <div class="col-6 mb-3">
                            <label for="modal-qty" class="form-label text-secondary small fw-bold">Remaining Qty</label>
                            <input type="number" class="form-control form-glass-input" id="modal-qty" name="remaining_quantity" required style="border-radius: 10px; height: 46px;">
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-12 col-md-6 mb-3">
                            <label for="modal-ingredients" class="form-label text-secondary small fw-bold">Ingredients</label>
                            <input type="text" class="form-control form-glass-input" id="modal-ingredients" name="ingredients" placeholder="Paneer, Butter, Spices" style="border-radius: 10px; height: 46px;">
                        </div>
                        <div class="col-12 col-md-6 mb-3">
                            <label for="modal-allergens" class="form-label text-secondary small fw-bold">Allergens</label>
                            <input type="text" class="form-control form-glass-input" id="modal-allergens" name="allergens" placeholder="Dairy, Nuts, Gluten" style="border-radius: 10px; height: 46px;">
                        </div>
                    </div>

                    <div class="row g-2 align-items-center mt-1 mb-3">
                        <div class="col-6 col-md-3">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="modal-veg" name="is_veg" checked>
                                <label class="form-check-label text-secondary small fw-bold" for="modal-veg">Vegetarian</label>
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="modal-protein" name="is_high_protein">
                                <label class="form-check-label text-secondary small fw-bold" for="modal-protein">High Protein</label>
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="modal-lowcal" name="is_low_cal">
                                <label class="form-check-label text-secondary small fw-bold" for="modal-lowcal">Low Calorie</label>
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="modal-available" name="is_available" checked>
                                <label class="form-check-label text-secondary small fw-bold" for="modal-available">Active / Available</label>
                            </div>
                        </div>
                    </div>

                    <div class="mb-2">
                        <label for="modal-image" class="form-label text-secondary small fw-bold">Food Image</label>
                        <input type="file" class="form-control form-glass-input" id="modal-image" name="image" style="border-radius: 10px; padding: 10px 14px;">
                        <span class="small text-muted d-block mt-1">Upload JPG, PNG, or WEBP image. Leave empty to keep current image.</span>
                    </div>
                </div>

                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn btn-outline-secondary px-3" data-bs-dismiss="modal" style="border-radius: 10px; min-height: 42px;">Close</button>
                    <button type="submit" class="btn btn-primary px-4" id="modal-submit-btn" style="border-radius: 10px; min-height: 42px; font-weight: 600;">Save Food Item</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// 1. Toast Alert Helper
function showMenuToast(message, type = 'success') {
    const container = document.getElementById('menu-toast-container');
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
        opacity: 0;
        transform: translateY(20px);
        transition: all 0.3s cubic-bezier(0.16, 1, 0.3, 1);
    `;
    toast.innerHTML = `
        <i class="bi ${isSuccess ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill'} fs-5"></i>
        <span>${message}</span>
    `;
    
    container.appendChild(toast);
    
    requestAnimationFrame(() => {
        toast.style.opacity = '1';
        toast.style.transform = 'translateY(0)';
    });
    
    setTimeout(() => {
        toast.style.opacity = '0';
        toast.style.transform = 'translateY(10px)';
        setTimeout(() => toast.remove(), 300);
    }, 3500);
}

// 2. Interactive AJAX Toggle Availability (Zero Page Reload)
async function toggleItemAvailability(itemId, isChecked, itemName) {
    const statusVal = isChecked ? 1 : 0;
    
    // Update both desktop & mobile status labels immediately for instant responsiveness
    const textDesk = document.getElementById(`avail-status-text-desktop-${itemId}`);
    const textMob = document.getElementById(`avail-status-text-mobile-${itemId}`);
    const toggleDesk = document.getElementById(`toggle-avail-desktop-${itemId}`);
    const toggleMob = document.getElementById(`toggle-avail-mobile-${itemId}`);
    
    if (toggleDesk) toggleDesk.checked = isChecked;
    if (toggleMob) toggleMob.checked = isChecked;
    
    const labelText = isChecked ? 'Available' : 'Disabled';
    const labelClass = isChecked ? 'text-success fw-bold' : 'text-secondary';
    
    if (textDesk) {
        textDesk.innerText = labelText;
        textDesk.className = labelClass + ' small';
    }
    if (textMob) {
        textMob.innerText = labelText;
        textMob.className = labelClass + ' small';
    }
    
    try {
        const response = await fetch('menu.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: `action=toggle_availability&id=${encodeURIComponent(itemId)}&status=${statusVal}`
        });
        
        const data = await response.json();
        if (data.success) {
            showMenuToast(data.message, 'success');
        } else {
            showMenuToast(data.message || 'Error updating availability', 'error');
            // Revert checkboxes on error
            if (toggleDesk) toggleDesk.checked = !isChecked;
            if (toggleMob) toggleMob.checked = !isChecked;
        }
    } catch (err) {
        showMenuToast('Network error updating item status', 'error');
        if (toggleDesk) toggleDesk.checked = !isChecked;
        if (toggleMob) toggleMob.checked = !isChecked;
    }
}

// 3. Search & Category Filter
function filterMenuItems() {
    const searchVal = document.getElementById('menuSearchInput').value.toLowerCase().trim();
    const catVal = document.getElementById('menuCategoryFilter').value;

    // Desktop rows
    const rows = document.querySelectorAll('.menu-item-row');
    rows.forEach(r => {
        const text = r.getAttribute('data-name') || '';
        const cat = r.getAttribute('data-category') || '';
        const matchSearch = (searchVal === '' || text.includes(searchVal));
        const matchCat = (catVal === '' || cat === catVal);
        r.style.display = (matchSearch && matchCat) ? '' : 'none';
    });

    // Mobile cards
    const cards = document.querySelectorAll('.menu-item-card');
    cards.forEach(c => {
        const text = c.getAttribute('data-name') || '';
        const cat = c.getAttribute('data-category') || '';
        const matchSearch = (searchVal === '' || text.includes(searchVal));
        const matchCat = (catVal === '' || cat === catVal);
        c.style.display = (matchSearch && matchCat) ? '' : 'none';
    });
}

function openAddModal() {
    document.getElementById('menuModalLabel').innerText = "Add Food Item";
    document.getElementById('modal-action').value = "add";
    document.getElementById('modal-id').value = "";
    document.getElementById('modal-existing-image').value = "default_food.jpg";
    document.getElementById('modal-submit-btn').innerText = "Add Food";
    
    // Clear fields
    document.getElementById('modal-name').value = "";
    document.getElementById('modal-category').value = "";
    document.getElementById('modal-description').value = "";
    document.getElementById('modal-price').value = "";
    document.getElementById('modal-prep').value = "";
    document.getElementById('modal-calories').value = "";
    document.getElementById('modal-available-from').value = "";
    document.getElementById('modal-available-until').value = "";
    document.getElementById('modal-limit').value = "100";
    document.getElementById('modal-qty').value = "100";
    document.getElementById('modal-ingredients').value = "";
    document.getElementById('modal-allergens').value = "";
    document.getElementById('modal-veg').checked = true;
    document.getElementById('modal-protein').checked = false;
    document.getElementById('modal-lowcal').checked = false;
    document.getElementById('modal-available').checked = true;
}

function openEditModal(item) {
    document.getElementById('menuModalLabel').innerText = "Edit Food Item";
    document.getElementById('modal-action').value = "edit";
    document.getElementById('modal-id').value = item.id;
    document.getElementById('modal-existing-image').value = item.image_path;
    document.getElementById('modal-submit-btn').innerText = "Update Food";
    
    // Populate fields
    document.getElementById('modal-name').value = item.name;
    document.getElementById('modal-category').value = item.category_id;
    document.getElementById('modal-description').value = item.description;
    document.getElementById('modal-price').value = item.price;
    document.getElementById('modal-prep').value = item.prep_time;
    document.getElementById('modal-calories').value = item.calories;
    document.getElementById('modal-available-from').value = item.available_from ? item.available_from.substring(0, 5) : "";
    document.getElementById('modal-available-until').value = item.available_until ? item.available_until.substring(0, 5) : "";
    document.getElementById('modal-limit').value = item.daily_limit;
    document.getElementById('modal-qty').value = item.remaining_quantity;
    document.getElementById('modal-ingredients').value = item.ingredients;
    document.getElementById('modal-allergens').value = item.allergens;
    
    document.getElementById('modal-veg').checked = parseInt(item.is_veg) === 1;
    document.getElementById('modal-protein').checked = parseInt(item.is_high_protein) === 1;
    document.getElementById('modal-lowcal').checked = parseInt(item.is_low_cal) === 1;
    document.getElementById('modal-available').checked = parseInt(item.is_available) === 1;
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

