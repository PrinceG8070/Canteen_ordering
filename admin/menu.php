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

<div class="container px-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="text-primary mb-0">Menu Management</h2>
            <p class="text-secondary small">Manage food items, pricing, availability, and tags</p>
        </div>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#menuModal" onclick="openAddModal()"><i class="bi bi-plus-lg me-1"></i>Add Food Item</button>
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
    <div class="card-glass p-4 mb-5">
        <div class="table-responsive">
            <table class="table align-middle">
                <thead>
                    <tr>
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
                            <td colspan="9" class="text-center text-secondary py-4">No menu items found.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($menuItems as $item): ?>
                            <tr>
                                <td>
                                    <img src="<?php echo BASE_URL; ?>uploads/<?php echo sanitize($item['image_path']); ?>" alt="food" style="width: 50px; height: 50px; object-fit: cover; border-radius: 8px;">
                                </td>
                                <td>
                                    <h6 class="mb-0 fw-bold"><?php echo sanitize($item['name']); ?></h6>
                                    <span class="small text-muted"><?php echo sanitize(substr($item['description'], 0, 50)) . (strlen($item['description']) > 50 ? '...' : ''); ?></span>
                                </td>
                                <td><?php echo sanitize($item['category_name'] ?? 'Uncategorized'); ?></td>
                                <td>₹<?php echo number_format($item['price'], 2); ?></td>
                                <td><?php echo $item['prep_time']; ?> min</td>
                                <td>
                                    <span class="<?php echo $item['remaining_quantity'] <= 10 ? 'text-danger fw-bold' : ''; ?>">
                                        <?php echo $item['remaining_quantity']; ?>
                                    </span> / <?php echo $item['daily_limit']; ?>
                                </td>
                                <td>
                                    <span class="<?php echo $item['is_veg'] ? 'badge-veg' : 'badge-nonveg'; ?> me-1">
                                        <?php echo $item['is_veg'] ? 'Veg' : 'Non-Veg'; ?>
                                    </span>
                                    <?php if ($item['is_high_protein']): ?>
                                        <span class="badge bg-info text-white me-1" style="font-size: 0.7rem;">Protein</span>
                                    <?php endif; ?>
                                    <?php if ($item['is_low_cal']): ?>
                                        <span class="badge bg-success text-white" style="font-size: 0.7rem;">Low Cal</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge <?php echo $item['is_available'] ? 'bg-success' : 'bg-danger'; ?>">
                                        <?php echo $item['is_available'] ? 'Active' : 'Disabled'; ?>
                                    </span>
                                </td>
                                <td class="text-end">
                                    <button class="btn btn-sm btn-outline-primary me-1" 
                                            data-bs-toggle="modal" 
                                            data-bs-target="#menuModal" 
                                            onclick='openEditModal(<?php echo json_encode($item); ?>)'>
                                        Edit
                                    </button>
                                    <a href="menu.php?delete=<?php echo $item['id']; ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('Delete this menu item?');">Delete</a>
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
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form action="menu.php" method="POST" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?php echo getCSRFToken(); ?>">
                <input type="hidden" id="modal-action" name="action" value="add">
                <input type="hidden" id="modal-id" name="id" value="">
                <input type="hidden" id="modal-existing-image" name="existing_image" value="default_food.jpg">

                <div class="modal-header">
                    <h5 class="modal-title fw-bold" id="menuModalLabel">Add Food Item</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                
                <div class="modal-body px-4">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="modal-name" class="form-label">Food Name</label>
                            <input type="text" class="form-control form-glass-input" id="modal-name" name="name" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="modal-category" class="form-label">Category</label>
                            <select class="form-select form-glass-input" id="modal-category" name="category_id" required>
                                <option value="">Select Category</option>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?php echo $cat['id']; ?>"><?php echo sanitize($cat['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="modal-description" class="form-label">Description</label>
                        <textarea class="form-control form-glass-input" id="modal-description" name="description" rows="3" required></textarea>
                    </div>

                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label for="modal-price" class="form-label">Price (₹)</label>
                            <input type="number" step="0.01" class="form-control form-glass-input" id="modal-price" name="price" required>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label for="modal-prep" class="form-label">Prep Time (Mins)</label>
                            <input type="number" class="form-control form-glass-input" id="modal-prep" name="prep_time" required>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label for="modal-calories" class="form-label">Calories</label>
                            <input type="number" class="form-control form-glass-input" id="modal-calories" name="calories">
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="modal-limit" class="form-label">Daily Limit</label>
                            <input type="number" class="form-control form-glass-input" id="modal-limit" name="daily_limit" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="modal-qty" class="form-label">Remaining Qty</label>
                            <input type="number" class="form-control form-glass-input" id="modal-qty" name="remaining_quantity" required>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="modal-ingredients" class="form-label">Ingredients (comma-separated)</label>
                            <input type="text" class="form-control form-glass-input" id="modal-ingredients" name="ingredients" placeholder="Paneer, Butter, Onions">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="modal-allergens" class="form-label">Allergens</label>
                            <input type="text" class="form-control form-glass-input" id="modal-allergens" name="allergens" placeholder="Dairy, Nuts, Gluten">
                        </div>
                    </div>

                    <div class="row align-items-center mt-2 mb-3">
                        <div class="col-md-3">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="modal-veg" name="is_veg" checked>
                                <label class="form-check-label" for="modal-veg">Is Vegetarian</label>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="modal-protein" name="is_high_protein">
                                <label class="form-check-label" for="modal-protein">High Protein</label>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="modal-lowcal" name="is_low_cal">
                                <label class="form-check-label" for="modal-lowcal">Low Calorie</label>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="modal-available" name="is_available" checked>
                                <label class="form-check-label" for="modal-available">Is Active</label>
                            </div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="modal-image" class="form-label">Food Image</label>
                        <input type="file" class="form-control form-glass-input" id="modal-image" name="image">
                        <span class="small text-muted">Upload an image file (JPG, PNG, WEBP). Leave empty to keep existing.</span>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-primary" id="modal-submit-btn">Add Food</button>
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
