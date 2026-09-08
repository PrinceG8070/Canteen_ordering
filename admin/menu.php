<?php
/**
 * Admin Menu Management
 * College Canteen Ordering & Management System
 */

$pageTitle = "Menu Management";
require_once __DIR__ . '/../includes/header.php';
requireRole('admin');

$error = '';
$success = '';

// Create upload directory if it doesn't exist
$uploadDir = __DIR__ . '/../uploads/';
if (!file_exists($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

// 1. Process Menu Actions (Add / Edit / Delete / Toggle)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate CSRF
    if (!isset($_POST['csrf_token']) || !validateCSRFToken($_POST['csrf_token'])) {
        die("CSRF Token validation failed.");
    }

    if (isset($_POST['action'])) {
        $action = $_POST['action'];

        // Add or Edit Menu Item
        if ($action === 'add' || $action === 'edit') {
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
                $fileType = $_FILES['image']['type'];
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
                            (name, category_id, description, price, prep_time, calories, ingredients, allergens, image_path, is_veg, is_available, daily_limit, remaining_quantity, is_high_protein, is_low_cal) 
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                        ");
                        $stmt->execute([
                            $name, $category_id, $description, $price, $prep_time, $calories, $ingredients, $allergens, $image_path, $is_veg, $is_available, $daily_limit, $remaining_quantity, $is_high_protein, $is_low_cal
                        ]);
                        $success = "Menu item added successfully.";
                        logAudit($pdo, $_SESSION['user_id'], "Added menu item: " . $name);
                    } else {
                        $id = (int)$_POST['id'];
                        $stmt = $pdo->prepare("
                            UPDATE menu_items SET 
                                name = ?, category_id = ?, description = ?, price = ?, prep_time = ?, calories = ?, ingredients = ?, 
                                allergens = ?, image_path = ?, is_veg = ?, is_available = ?, daily_limit = ?, remaining_quantity = ?, 
                                is_high_protein = ?, is_low_cal = ?
                            WHERE id = ?
                        ");
                        $stmt->execute([
                            $name, $category_id, $description, $price, $prep_time, $calories, $ingredients, $allergens, $image_path, $is_veg, $is_available, $daily_limit, $remaining_quantity, $is_high_protein, $is_low_cal, $id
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
}

// Handle deletion
if (isset($_GET['delete'])) {
    if (!isset($_GET['csrf_token']) || !validateCSRFToken($_GET['csrf_token'])) {
        $error = "CSRF Token validation failed.";
    } else {
        $delId = (int)$_GET['delete'];
        try {
            // Find item name for log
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
?>

<?php require_once __DIR__ . '/../includes/navbar.php'; ?>

<div class="container yg-container my-5">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-3">
        <div>
            <h2 class="text-primary mb-0" style="font-family: var(--font-heading);">Menu Management</h2>
            <p class="text-secondary small mb-0" style="font-family: var(--font-body);">Manage food items, pricing, availability, and tags</p>
        </div>
        <button class="yg-btn yg-btn-primary" data-bs-toggle="modal" data-bs-target="#menuModal" onclick="openAddModal()"><i class="bi bi-plus-lg me-1"></i>Add Food Item</button>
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

    <!-- Menu Items Table -->
    <div class="card-glass p-4 mb-5" style="border-radius: var(--border-radius-lg);">
        <div class="table-responsive">
            <table class="table align-middle" style="font-family: var(--font-body);">
                <thead>
                    <tr style="font-family: var(--font-heading); font-weight: 700; color: var(--text-primary);">
                        <th>Image</th>
                        <th>Name</th>
                        <th>Category</th>
                        <th>Price</th>
                        <th>Prep Time</th>
                        <th>Stock (Qty/Limit)</th>
                        <th>Badges</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($menuItems) === 0): ?>
                        <tr>
                            <td colspan="9" class="text-center text-secondary py-5">No menu items found.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($menuItems as $item): ?>
                            <tr style="border-color: var(--border-glass) !important;">
                                <td>
                                    <img src="<?php echo getProductImageUrl($item['image_path']); ?>" alt="food" style="width: 50px; height: 50px; object-fit: cover; border-radius: 8px; border: 1px solid var(--border-glass);">
                                </td>
                                <td>
                                    <h6 class="mb-0 fw-bold"><?php echo sanitize($item['name']); ?></h6>
                                    <span class="small text-muted d-block" style="max-width: 250px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;"><?php echo sanitize($item['description']); ?></span>
                                </td>
                                <td><span class="badge bg-secondary-subtle text-secondary-emphasis" style="border-radius: 6px;"><?php echo sanitize($item['category_name'] ?? 'Uncategorized'); ?></span></td>
                                <td class="fw-bold">₹<?php echo number_format($item['price'], 2); ?></td>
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
                                    <?php if ($item['is_available']): ?>
                                        <span class="yg-badge yg-badge-veg px-3 py-1 fw-bold" style="border-radius: 20px;">Active</span>
                                    <?php else: ?>
                                        <span class="yg-badge yg-badge-nonveg px-3 py-1 fw-bold" style="border-radius: 20px;">Disabled</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <div class="d-flex justify-content-end gap-2 align-items-center">
                                        <button class="yg-btn yg-btn-outline btn-sm py-1 px-3" 
                                                data-bs-toggle="modal" 
                                                data-bs-target="#menuModal" 
                                                style="font-size: 12px; border-radius: 8px;"
                                                onclick='openEditModal(<?php echo json_encode($item); ?>)'>
                                            Edit
                                        </button>
                                        <a href="menu.php?delete=<?php echo $item['id']; ?>&csrf_token=<?php echo getCSRFToken(); ?>" class="yg-btn yg-btn-outline btn-sm py-1 px-3 border-danger" style="font-size: 12px; border-radius: 8px; color: #EF4444 !important;" onclick="return confirm('Delete this menu item?');">Delete</a>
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

<!-- Modal for Adding / Editing Menu Items -->
<div class="modal fade" id="menuModal" tabindex="-1" aria-labelledby="menuModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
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
                
                <div class="modal-body py-4">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="modal-name" class="form-label text-secondary small fw-bold">Food Name</label>
                            <input type="text" class="yg-input form-glass-input" id="modal-name" name="name" required style="border-radius: 8px;">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="modal-category" class="form-label text-secondary small fw-bold">Category</label>
                            <select class="yg-input form-glass-input" id="modal-category" name="category_id" required style="border-radius: 8px; padding: 10px 14px;">
                                <option value="">Select Category</option>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?php echo $cat['id']; ?>"><?php echo sanitize($cat['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="modal-description" class="form-label text-secondary small fw-bold">Description</label>
                        <textarea class="yg-input form-glass-input" id="modal-description" name="description" rows="3" required style="border-radius: 8px;"></textarea>
                    </div>

                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label for="modal-price" class="form-label text-secondary small fw-bold">Price (₹)</label>
                            <input type="number" step="0.01" class="yg-input form-glass-input" id="modal-price" name="price" required style="border-radius: 8px;">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label for="modal-prep" class="form-label text-secondary small fw-bold">Prep Time (Mins)</label>
                            <input type="number" class="yg-input form-glass-input" id="modal-prep" name="prep_time" required style="border-radius: 8px;">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label for="modal-calories" class="form-label text-secondary small fw-bold">Calories</label>
                            <input type="number" class="yg-input form-glass-input" id="modal-calories" name="calories" style="border-radius: 8px;">
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="modal-limit" class="form-label text-secondary small fw-bold">Daily Limit</label>
                            <input type="number" class="yg-input form-glass-input" id="modal-limit" name="daily_limit" required style="border-radius: 8px;">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="modal-qty" class="form-label text-secondary small fw-bold">Remaining Qty</label>
                            <input type="number" class="yg-input form-glass-input" id="modal-qty" name="remaining_quantity" required style="border-radius: 8px;">
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="modal-ingredients" class="form-label text-secondary small fw-bold">Ingredients (comma-separated)</label>
                            <input type="text" class="yg-input form-glass-input" id="modal-ingredients" name="ingredients" placeholder="Paneer, Butter, Onions" style="border-radius: 8px;">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="modal-allergens" class="form-label text-secondary small fw-bold">Allergens</label>
                            <input type="text" class="yg-input form-glass-input" id="modal-allergens" name="allergens" placeholder="Dairy, Nuts, Gluten" style="border-radius: 8px;">
                        </div>
                    </div>

                    <div class="row align-items-center mt-2 mb-3">
                        <div class="col-md-3">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="modal-veg" name="is_veg" checked>
                                <label class="form-check-label text-secondary small fw-bold" for="modal-veg">Is Vegetarian</label>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="modal-protein" name="is_high_protein">
                                <label class="form-check-label text-secondary small fw-bold" for="modal-protein">High Protein</label>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="modal-lowcal" name="is_low_cal">
                                <label class="form-check-label text-secondary small fw-bold" for="modal-lowcal">Low Calorie</label>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="modal-available" name="is_available" checked>
                                <label class="form-check-label text-secondary small fw-bold" for="modal-available">Is Active</label>
                            </div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="modal-image" class="form-label text-secondary small fw-bold">Food Image</label>
                        <input type="file" class="yg-input form-glass-input" id="modal-image" name="image" style="border-radius: 8px; padding: 10px 14px;">
                        <span class="small text-muted d-block mt-1">Upload an image file (JPG, PNG, WEBP). Leave empty to keep existing.</span>
                    </div>
                </div>

                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="yg-btn yg-btn-outline" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="yg-btn yg-btn-primary" id="modal-submit-btn">Add Food</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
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
