<?php
/**
 * Student Browse Menu
 * College Canteen Ordering & Management System
 */

$pageTitle = "Browse Menu";
require_once __DIR__ . '/../includes/header.php';
requireRole(['student', 'teacher']); // Allow both roles to access this template logic

$userId = $_SESSION['user_id'];

// Helper function to render a food card matching Phase 5 specifications
function renderFoodCard($item, $cartQty, $isSoldOut) {
    $badgesHtml = '';
    if ($item['is_veg']) {
        $badgesHtml .= '<span class="food-badge food-badge-veg">Veg</span>';
    } else {
        $badgesHtml .= '<span class="food-badge food-badge-nonveg">Non-Veg</span>';
    }
    if ($item['is_high_protein']) {
        $badgesHtml .= '<span class="food-badge food-badge-protein">High Protein</span>';
    }
    if ($item['is_low_cal']) {
        $badgesHtml .= '<span class="food-badge food-badge-cal">Low Cal</span>';
    }
    if ($item['rating'] >= 4.8) {
        $badgesHtml .= '<span class="food-badge food-badge-bestseller">Bestseller</span>';
    }
    if (isset($item['category_name']) && $item['category_name']) {
        $badgesHtml .= '<span class="food-badge food-badge-category">' . sanitize($item['category_name']) . '</span>';
    }

    $favoritedClass = $item['is_favorited'] ? ' favorited' : '';
    $starIcon = $item['is_favorited'] ? 'bi-star-fill text-warning' : 'bi-star';
    $baseUrl = BASE_URL;
    $imgPath = sanitize($item['image_path']);
    $name = sanitize($item['name']);
    $price = number_format($item['price'], 2);
    $desc = sanitize($item['description']);
    $rating = $item['rating'];
    $calories = $item['calories'];
    $prep = $item['prep_time'];
    $itemId = $item['id'];

    $soldOutOverlay = $isSoldOut ? '
        <div class="food-card-sold-out-overlay">
            <span>SOLD OUT</span>
        </div>' : '';

    $qtyControls = '
        <button class="btn-add-to-cart-gradient" onclick="buyNow(' . $itemId . ')" ' . ($isSoldOut ? 'disabled' : '') . '>
            Buy
        </button>';

    return '
    <div class="food-card">
        <button class="btn-favorite-circle' . $favoritedClass . '" onclick="toggleFavorite(this, ' . $itemId . ')" aria-label="Add to favorites">
            <i class="bi ' . $starIcon . '"></i>
        </button>

        <div class="food-card-img-container">
            <img src="' . $baseUrl . 'uploads/' . $imgPath . '" alt="' . $name . '" class="food-card-img" onload="this.classList.add(\'loaded\')" loading="lazy" onerror="this.onerror=null; this.src=\'https://images.unsplash.com/photo-1498837167922-ddd27525d352?auto=format&fit=crop&w=400&h=300&q=80\';">
            ' . $soldOutOverlay . '
        </div>

        <div class="food-card-body">
            <div class="food-card-header">
                <h3 class="food-card-title">' . $name . '</h3>
                <span class="food-card-price">₹' . $price . '</span>
            </div>
            
            <p class="food-card-desc">' . $desc . '</p>

            <div class="food-card-badges">' . $badgesHtml . '</div>

            <div class="food-card-info-row">
                <div class="info-item text-warning">
                    <i class="bi bi-star-fill text-warning"></i>
                    <span>' . $rating . '</span>
                </div>
                <div class="info-item text-danger">
                    <i class="bi bi-fire"></i>
                    <span>' . $calories . ' Cal</span>
                </div>
                <div class="info-item">
                    <i class="bi bi-clock"></i>
                    <span>' . $prep . ' min</span>
                </div>
            </div>

            <div id="qty-container-' . $itemId . '" class="mt-auto w-100">' . $qtyControls . '</div>
        </div>
    </div>';
}

// 1. Process Favorite Toggle via AJAX or POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_favorite'])) {
    $itemId = (int)$_POST['menu_item_id'];
    
    // Check if already favorited
    $stmt = $pdo->prepare("SELECT * FROM favorites WHERE user_id = ? AND menu_item_id = ?");
    $stmt->execute([$userId, $itemId]);
    if ($stmt->fetch()) {
        // Remove
        $stmtDel = $pdo->prepare("DELETE FROM favorites WHERE user_id = ? AND menu_item_id = ?");
        $stmtDel->execute([$userId, $itemId]);
        echo json_encode(['status' => 'removed']);
    } else {
        // Add
        $stmtAdd = $pdo->prepare("INSERT INTO favorites (user_id, menu_item_id) VALUES (?, ?)");
        $stmtAdd->execute([$userId, $itemId]);
        echo json_encode(['status' => 'added']);
    }
    exit();
}

// 2. Fetch filters and construct query
$search = trim($_GET['search'] ?? '');
$category_filter = (int)($_GET['category'] ?? 0);
$is_veg_filter = isset($_GET['veg_only']) ? 1 : 0;
$max_price = (float)($_GET['max_price'] ?? 0);
$high_protein = isset($_GET['high_protein']) ? 1 : 0;
$low_cal = isset($_GET['low_cal']) ? 1 : 0;
$sort_filter = $_GET['sort'] ?? 'name';

// Helper function to build pagination URLs preserving active query filters
function getPaginationUrl($pageNum) {
    $params = $_GET;
    $params['page'] = $pageNum;
    return 'browse.php?' . http_build_query($params);
}

// Build WHERE clause fragments dynamically
$whereClause = "";
$whereParams = [];

if (!empty($search)) {
    $whereClause .= " AND (m.name LIKE ? OR m.ingredients LIKE ? OR c.name LIKE ?)";
    $searchWild = '%' . $search . '%';
    $whereParams[] = $searchWild;
    $whereParams[] = $searchWild;
    $whereParams[] = $searchWild;
}

if ($category_filter > 0) {
    $whereClause .= " AND m.category_id = ?";
    $whereParams[] = $category_filter;
}

if ($is_veg_filter) {
    $whereClause .= " AND m.is_veg = 1";
}

if ($max_price > 0) {
    $whereClause .= " AND m.price <= ?";
    $whereParams[] = $max_price;
}

if ($high_protein) {
    $whereClause .= " AND m.is_high_protein = 1";
}

if ($low_cal) {
    $whereClause .= " AND m.is_low_cal = 1";
}

try {
    // 1. Calculate matching rows for pagination count
    $countStmt = $pdo->prepare("
        SELECT COUNT(*) as total
        FROM menu_items m 
        LEFT JOIN categories c ON m.category_id = c.id 
        WHERE 1=1" . $whereClause
    );
    $countStmt->execute($whereParams);
    $totalItems = (int)$countStmt->fetch()['total'];

    // Define paging boundaries (9 items per page)
    $itemsPerPage = 9;
    $totalPages = ceil($totalItems / $itemsPerPage);
    $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
    if ($page < 1) $page = 1;
    if ($totalPages > 0 && $page > $totalPages) $page = $totalPages;
    $offset = ($page - 1) * $itemsPerPage;

    // 2. Fetch page menu items
    $queryStr = "
        SELECT m.*, c.name AS category_name, 
               (SELECT COUNT(*) FROM favorites f WHERE f.user_id = ? AND f.menu_item_id = m.id) AS is_favorited
        FROM menu_items m 
        LEFT JOIN categories c ON m.category_id = c.id 
        WHERE 1=1" . $whereClause;

    $params = array_merge([$userId], $whereParams);

    // Handle dynamic sorting
    $orderBy = "m.is_available DESC";
    if ($sort_filter === 'price_low') {
        $orderBy .= ", m.price ASC";
    } elseif ($sort_filter === 'price_high') {
        $orderBy .= ", m.price DESC";
    } elseif ($sort_filter === 'rating') {
        $orderBy .= ", m.rating DESC";
    } elseif ($sort_filter === 'prep_time') {
        $orderBy .= ", m.prep_time ASC";
    } else {
        $orderBy .= ", m.name ASC";
    }
    $queryStr .= " ORDER BY " . $orderBy;

    // Append limit bounds safely
    $queryStr .= " LIMIT $itemsPerPage OFFSET $offset";

    $stmt = $pdo->prepare($queryStr);
    $stmt->execute($params);
    $foodItems = $stmt->fetchAll();

    // Fetch popular items today (highly rated)
    $popularStmt = $pdo->prepare("
        SELECT m.*, c.name AS category_name, 
               (SELECT COUNT(*) FROM favorites f WHERE f.user_id = ? AND f.menu_item_id = m.id) AS is_favorited
        FROM menu_items m 
        LEFT JOIN categories c ON m.category_id = c.id 
        WHERE m.is_available = 1 
        ORDER BY m.rating DESC 
        LIMIT 6
    ");
    $popularStmt->execute([$userId]);
    $popularToday = $popularStmt->fetchAll();

    // Fetch high protein items
    $proteinStmt = $pdo->prepare("
        SELECT m.*, c.name AS category_name, 
               (SELECT COUNT(*) FROM favorites f WHERE f.user_id = ? AND f.menu_item_id = m.id) AS is_favorited
        FROM menu_items m 
        LEFT JOIN categories c ON m.category_id = c.id 
        WHERE m.is_available = 1 AND m.is_high_protein = 1
        LIMIT 6
    ");
    $proteinStmt->execute([$userId]);
    $highProteinItems = $proteinStmt->fetchAll();

    // Fetch low calorie items
    $lowCalStmt = $pdo->prepare("
        SELECT m.*, c.name AS category_name, 
               (SELECT COUNT(*) FROM favorites f WHERE f.user_id = ? AND f.menu_item_id = m.id) AS is_favorited
        FROM menu_items m 
        LEFT JOIN categories c ON m.category_id = c.id 
        WHERE m.is_available = 1 AND m.is_low_cal = 1
        LIMIT 6
    ");
    $lowCalStmt->execute([$userId]);
    $lowCalItems = $lowCalStmt->fetchAll();
    
    // Fetch categories for search filter dropdown
    $categories = $pdo->query("SELECT * FROM categories ORDER BY name ASC")->fetchAll();
} catch (PDOException $e) {
    die("DB error: " . $e->getMessage());
}

// Check if this is an AJAX partial render request
if (isset($_GET['ajax']) && $_GET['ajax'] == 1) {
    // Render only the cards/grid items
    if (count($foodItems) === 0) {
        echo '
            <div class="col-12 text-center py-5 text-secondary">
                <i class="bi bi-search text-muted" style="font-size: 3rem;"></i>
                <h5 class="mt-3 fw-bold">No food items found</h5>
                <p class="small">Try resetting your filters or adjusting your keywords.</p>
            </div>';
    } else {
        foreach ($foodItems as $item) {
            $isSoldOut = !$item['is_available'];
            $cartQty = $_SESSION['cart'][$item['id']] ?? 0;
            echo renderFoodCard($item, $cartQty, $isSoldOut);
        }
    }
    exit();
}
?>

<?php require_once __DIR__ . '/../includes/navbar.php'; ?>

<div class="menu-page-container pt-4">
    <!-- Header banner noting priority boost if user is teacher -->
    <?php if ($_SESSION['user_role'] === 'teacher'): ?>
        <div class="alert alert-info border border-info rounded-3 mb-4 d-flex align-items-center gap-3" style="background: rgba(99, 102, 241, 0.1); border-color: rgba(99, 102, 241, 0.2);">
            <i class="bi bi-lightning-charge-fill text-warning fs-3 animate-pulse"></i>
            <div>
                <h6 class="mb-0 fw-bold text-white">Teacher Priority Mode Active</h6>
                <span class="small text-secondary">Your orders are automatically placed higher in the counter queue to minimize waiting time during teaching hours.</span>
            </div>
        </div>
    <?php endif; ?>

    <div class="row g-3 align-items-center justify-content-between mb-4 header-row px-0">
        <div class="col-12 col-md-8 text-start">
            <h1 class="menu-page-title mb-1">Browse Menu</h1>
            <p class="text-secondary small mb-0">Select and pre-schedule food items for direct counter pickup</p>
        </div>
        <div class="col-12 col-md-4 d-flex justify-content-md-end justify-content-start">
            <a href="cart.php" class="btn btn-add-to-cart-gradient d-flex align-items-center justify-content-center gap-2 w-100 w-md-auto" style="padding: 0 24px; height: 52px; border-radius: 12px;">
                <i class="bi bi-cart3"></i> View Cart
            </a>
        </div>
    </div>

    <!-- Search & Filters Row (Phase 1 & Phase 3 Redesign) -->
    <div class="card-glass p-3 mb-4">
        <form action="browse.php" method="GET" id="filter-form" class="w-100">
            <!-- Desktop one-row layout container -->
            <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 filter-bar-row">
                <!-- 1. Search Box -->
                <div class="flex-grow-1 min-w-200" style="flex: 2;">
                    <div class="input-group" style="height: 52px; border-radius: 12px; overflow: hidden; border: 1px solid rgba(255,255,255,0.08); background-color: #151B2D;">
                        <span class="input-group-text bg-transparent border-0 text-secondary" style="padding-left: 16px;"><i class="bi bi-search"></i></span>
                        <input type="text" class="form-control bg-transparent border-0 text-white" id="search-input" name="search" value="<?php echo sanitize($search); ?>" placeholder="Search name or ingredients..." style="height: 50px;">
                    </div>
                </div>

                <!-- 2. Category Dropdown -->
                <div class="min-w-130" style="flex: 1;">
                    <select class="form-select" id="cat-select" name="category" style="height: 52px; border-radius: 12px; border: 1px solid rgba(255,255,255,0.08); background-color: #151B2D; color: #FFFFFF;">
                        <option value="0">Category</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?php echo $cat['id']; ?>" <?php echo $category_filter === (int)$cat['id'] ? 'selected' : ''; ?>>
                                <?php echo sanitize($cat['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- 3. Budget Dropdown -->
                <div class="min-w-120" style="flex: 1;">
                    <select class="form-select" id="price-select" name="max_price" style="height: 52px; border-radius: 12px; border: 1px solid rgba(255,255,255,0.08); background-color: #151B2D; color: #FFFFFF;">
                        <option value="0">Budget</option>
                        <option value="50" <?php echo $max_price === 50.0 ? 'selected' : ''; ?>>Under ₹50</option>
                        <option value="100" <?php echo $max_price === 100.0 ? 'selected' : ''; ?>>Under ₹100</option>
                        <option value="150" <?php echo $max_price === 150.0 ? 'selected' : ''; ?>>Under ₹150</option>
                        <option value="200" <?php echo $max_price === 200.0 ? 'selected' : ''; ?>>Under ₹200</option>
                        <option value="300" <?php echo $max_price === 300.0 ? 'selected' : ''; ?>>Under ₹300</option>
                    </select>
                </div>

                <!-- 4. Sort Dropdown -->
                <div class="min-w-130" style="flex: 1;">
                    <select class="form-select" id="sort-select" name="sort" style="height: 52px; border-radius: 12px; border: 1px solid rgba(255,255,255,0.08); background-color: #151B2D; color: #FFFFFF;">
                        <option value="name" <?php echo $sort_filter === 'name' ? 'selected' : ''; ?>>Sort: A-Z</option>
                        <option value="price_low" <?php echo $sort_filter === 'price_low' ? 'selected' : ''; ?>>Price: Low-High</option>
                        <option value="price_high" <?php echo $sort_filter === 'price_high' ? 'selected' : ''; ?>>Price: High-Low</option>
                        <option value="rating" <?php echo $sort_filter === 'rating' ? 'selected' : ''; ?>>Best Rated</option>
                        <option value="prep_time" <?php echo $sort_filter === 'prep_time' ? 'selected' : ''; ?>>Fastest Prep</option>
                    </select>
                </div>

                <!-- 5. Veg Checkbox (Styled as a premium check-button) -->
                <div>
                    <input type="checkbox" class="btn-check" id="veg-switch" name="veg_only" value="1" <?php echo $is_veg_filter ? 'checked' : ''; ?>>
                    <label class="btn btn-outline-success d-flex align-items-center justify-content-center gap-1" for="veg-switch" style="height: 52px; border-radius: 12px; min-width: 80px; border: 1px solid rgba(255,255,255,0.08); background-color: #151B2D; color: #FFFFFF;">
                        <i class="bi bi-leaf"></i> Veg
                    </label>
                </div>

                <!-- 6. High Protein Checkbox -->
                <div>
                    <input type="checkbox" class="btn-check" id="protein-switch" name="high_protein" value="1" <?php echo $high_protein ? 'checked' : ''; ?>>
                    <label class="btn btn-outline-info d-flex align-items-center justify-content-center gap-1" for="protein-switch" style="height: 52px; border-radius: 12px; min-width: 90px; border: 1px solid rgba(255,255,255,0.08); background-color: #151B2D; color: #FFFFFF;">
                        <i class="bi bi-egg-fried"></i> Protein
                    </label>
                </div>

                <!-- 7. Low Calories Checkbox -->
                <div>
                    <input type="checkbox" class="btn-check" id="lowcal-switch" name="low_cal" value="1" <?php echo $low_cal ? 'checked' : ''; ?>>
                    <label class="btn btn-outline-warning d-flex align-items-center justify-content-center gap-1" for="lowcal-switch" style="height: 52px; border-radius: 12px; min-width: 80px; border: 1px solid rgba(255,255,255,0.08); background-color: #151B2D; color: #FFFFFF;">
                        <i class="bi bi-fire"></i> Cal
                    </label>
                </div>

                <!-- 8. Apply Action -->
                <div class="min-w-80">
                    <button type="submit" class="btn btn-primary w-100 d-flex align-items-center justify-content-center fw-bold" style="height: 52px; border-radius: 12px; background: linear-gradient(135deg, #6366F1 0%, #4F46E5 100%); border: none;">
                        Apply
                    </button>
                </div>

                <!-- 9. Reset Action -->
                <div>
                    <a href="browse.php" class="btn btn-secondary d-flex align-items-center justify-content-center" style="width: 52px; height: 52px; border-radius: 12px; background-color: rgba(255,255,255,0.08); border: 1px solid rgba(255,255,255,0.08); color: #FFFFFF;" title="Reset Filters">
                        <i class="bi bi-arrow-counterclockwise"></i>
                    </a>
                </div>
            </div>
        </form>
    </div>

    <!-- Food Menu Grid (CSS Grid Redesigned) -->
    <div class="menu-grid" id="food-menu-grid">
        <?php if (count($foodItems) === 0): ?>
            <div class="col-12 text-center py-5 text-secondary" style="grid-column: 1 / -1;">
                <i class="bi bi-search text-muted" style="font-size: 3rem;"></i>
                <h5 class="mt-3 fw-bold">No food items found</h5>
                <p class="small">Try resetting your filters or adjusting your keywords.</p>
            </div>
        <?php else: ?>
            <?php foreach ($foodItems as $item): ?>
                <?php 
                $isSoldOut = !$item['is_available'];
                $cartQty = $_SESSION['cart'][$item['id']] ?? 0;
                echo renderFoodCard($item, $cartQty, $isSoldOut);
                ?>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <!-- Pagination controls (Phase 1 Layout specification) -->
    <?php if ($totalPages > 1): ?>
        <nav aria-label="Menu navigation" class="d-flex justify-content-center mt-4 mb-5">
            <ul class="pagination pagination-custom gap-2">
                <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                    <a class="page-link" href="<?php echo $page <= 1 ? '#' : getPaginationUrl($page - 1); ?>" aria-label="Previous">
                        <span>&laquo; Prev</span>
                    </a>
                </li>
                <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                    <li class="page-item <?php echo $page === $i ? 'active' : ''; ?>">
                        <a class="page-link" href="<?php echo getPaginationUrl($i); ?>"><?php echo $i; ?></a>
                    </li>
                <?php endfor; ?>
                <li class="page-item <?php echo $page >= $totalPages ? 'disabled' : ''; ?>">
                    <a class="page-link" href="<?php echo $page >= $totalPages ? '#' : getPaginationUrl($page + 1); ?>" aria-label="Next">
                        <span>Next &raquo;</span>
                    </a>
                </li>
            </ul>
        </nav>
    <?php endif; ?>

    <!-- Phase 15 Recommended Sections -->
    <div class="recommended-sections-wrapper border-top border-secondary border-opacity-10 mt-5 pt-4">
        
        <!-- Section 1: Popular Today -->
        <?php if (count($popularToday) > 0): ?>
            <div class="recommended-section">
                <h3 class="recommended-section-title"><i class="bi bi-fire text-danger"></i> Popular Today</h3>
                <div class="horizontal-scroll-container">
                    <?php foreach ($popularToday as $item): ?>
                        <?php 
                        $isSoldOut = !$item['is_available'];
                        $cartQty = $_SESSION['cart'][$item['id']] ?? 0;
                        echo renderFoodCard($item, $cartQty, $isSoldOut);
                        ?>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <!-- Section 2: High Protein -->
        <?php if (count($highProteinItems) > 0): ?>
            <div class="recommended-section">
                <h3 class="recommended-section-title"><i class="bi bi-egg text-warning"></i> High Protein Choices</h3>
                <div class="horizontal-scroll-container">
                    <?php foreach ($highProteinItems as $item): ?>
                        <?php 
                        $isSoldOut = !$item['is_available'];
                        $cartQty = $_SESSION['cart'][$item['id']] ?? 0;
                        echo renderFoodCard($item, $cartQty, $isSoldOut);
                        ?>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <!-- Section 3: Healthy Choices (Low Cal) -->
        <?php if (count($healthyChoices) > 0): ?>
            <div class="recommended-section">
                <h3 class="recommended-section-title"><i class="bi bi-heart-pulse-fill text-success"></i> Healthy & Low Calories</h3>
                <div class="horizontal-scroll-container">
                    <?php foreach ($healthyChoices as $item): ?>
                        <?php 
                        $isSoldOut = !$item['is_available'];
                        $cartQty = $_SESSION['cart'][$item['id']] ?? 0;
                        echo renderFoodCard($item, $cartQty, $isSoldOut);
                        ?>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Modal: Canteen Announcements / Alerts -->
<div class="modal fade" id="announcementsModal" tabindex="-1" aria-labelledby="announcementsModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content" style="background-color: #151B2D; color: #FFFFFF; border: 1px solid rgba(255, 255, 255, 0.08);">
            <div class="modal-header" style="border-bottom: 1px solid rgba(255, 255, 255, 0.08);">
                <h5 class="modal-title fw-bold" id="announcementsModalLabel"><i class="bi bi-bell me-2 text-primary"></i>Canteen Announcements</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body px-4">
                <?php if (count($announcements) === 0): ?>
                    <p class="text-secondary text-center my-4">No recent announcements or alerts.</p>
                <?php else: ?>
                    <div class="d-flex flex-column gap-3 py-2">
                        <?php foreach ($announcements as $ann): ?>
                            <div class="border-bottom border-secondary border-opacity-20 pb-2">
                                <span class="badge bg-primary mb-1"><?php echo ucfirst($ann['type']); ?></span>
                                <h6 class="fw-bold mb-1"><?php echo sanitize($ann['title']); ?></h6>
                                <p class="small text-secondary mb-1"><?php echo sanitize($ann['message']); ?></p>
                                <span class="text-muted" style="font-size: 0.75rem;"><i class="bi bi-clock me-1"></i><?php echo date('M d, Y h:i A', strtotime($ann['created_at'])); ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
            <div class="modal-footer" style="border-top: 1px solid rgba(255, 255, 255, 0.08);">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal" style="border-radius: 10px;">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- Cart Scripts and Favorites Logic -->
<script src="<?php echo BASE_URL; ?>assets/js/cart.js"></script>
<script>
window.cartState = <?php echo json_encode($_SESSION['cart'] ?? new stdClass()); ?>;
</script>
<script>
function toggleFavorite(btn, itemId) {
    const icon = btn.querySelector('i');
    
    // Check toggle status and apply pop effect
    btn.classList.add('pop');
    setTimeout(() => btn.classList.remove('pop'), 300);

    const formData = new FormData();
    formData.append('toggle_favorite', '1');
    formData.append('menu_item_id', itemId);
    
    fetch('browse.php', {
        method: 'POST',
        body: formData,
        headers: {
            'X-Requested-With': 'XMLHttpRequest'
        }
    })
    .then(r => r.json())
    .then(data => {
        if (data.status === 'added') {
            btn.classList.add('favorited');
            icon.className = 'bi bi-star-fill text-warning';
            showToast('Favorite Added', 'Item saved to favorites.', 'success');
        } else if (data.status === 'removed') {
            btn.classList.remove('favorited');
            icon.className = 'bi bi-star';
            showToast('Favorite Removed', 'Item removed from favorites.', 'info');
        }
    })
    .catch(err => console.error(err));
}

// Instant Search with Debounce and Filter Listeners
document.addEventListener('DOMContentLoaded', function() {
    const searchForm = document.getElementById('filter-form');
    if (!searchForm) return;

    searchForm.addEventListener('submit', function(e) {
        e.preventDefault();
        performSearch();
    });

    const searchInput = document.getElementById('search-input');
    const hiddenSearch = document.getElementById('hidden-search-input');
    const catSelect = document.getElementById('cat-select');
    const priceSelect = document.getElementById('price-select');
    const sortSelect = document.getElementById('sort-select');
    const vegSwitch = document.getElementById('veg-switch');
    const proteinSwitch = document.getElementById('protein-switch');
    const lowcalSwitch = document.getElementById('lowcal-switch');

    let debounceTimer;
    if (searchInput) {
        searchInput.addEventListener('input', function() {
            if (hiddenSearch) hiddenSearch.value = searchInput.value;
            clearTimeout(debounceTimer);
            debounceTimer = setTimeout(performSearch, 300);
        });
    }

    [catSelect, priceSelect, sortSelect, vegSwitch, proteinSwitch, lowcalSwitch].forEach(element => {
        if (element) {
            element.addEventListener('change', performSearch);
        }
    });

    function performSearch() {
        const params = new URLSearchParams();
        params.append('ajax', '1');
        if (searchInput && searchInput.value.trim()) params.append('search', searchInput.value.trim());
        if (catSelect && catSelect.value !== '0') params.append('category', catSelect.value);
        if (priceSelect && priceSelect.value !== '0') params.append('max_price', priceSelect.value);
        if (sortSelect && sortSelect.value !== 'name') params.append('sort', sortSelect.value);
        if (vegSwitch && vegSwitch.checked) params.append('veg_only', '1');
        if (proteinSwitch && proteinSwitch.checked) params.append('high_protein', '1');
        if (lowcalSwitch && lowcalSwitch.checked) params.append('low_cal', '1');

        const grid = document.getElementById('food-menu-grid');
        if (grid) {
            // Skeleton Loader cards output (Phase 6, 13)
            grid.innerHTML = `
                <div class="food-card skeleton-card">
                    <div class="food-card-img-container"><div class="skeleton-box"></div></div>
                    <div class="food-card-body">
                        <div style="height:24px; width:70%; margin-bottom:10px;"><div class="skeleton-box"></div></div>
                        <div style="height:44px; width:100%; margin-bottom:10px;"><div class="skeleton-box"></div></div>
                        <div style="height:28px; width:50%; margin-bottom:10px;"><div class="skeleton-box"></div></div>
                        <div style="height:44px; width:100%; margin-top:auto;"><div class="skeleton-box"></div></div>
                    </div>
                </div>
                <div class="food-card skeleton-card">
                    <div class="food-card-img-container"><div class="skeleton-box"></div></div>
                    <div class="food-card-body">
                        <div style="height:24px; width:70%; margin-bottom:10px;"><div class="skeleton-box"></div></div>
                        <div style="height:44px; width:100%; margin-bottom:10px;"><div class="skeleton-box"></div></div>
                        <div style="height:28px; width:50%; margin-bottom:10px;"><div class="skeleton-box"></div></div>
                        <div style="height:44px; width:100%; margin-top:auto;"><div class="skeleton-box"></div></div>
                    </div>
                </div>
                <div class="food-card skeleton-card">
                    <div class="food-card-img-container"><div class="skeleton-box"></div></div>
                    <div class="food-card-body">
                        <div style="height:24px; width:70%; margin-bottom:10px;"><div class="skeleton-box"></div></div>
                        <div style="height:44px; width:100%; margin-bottom:10px;"><div class="skeleton-box"></div></div>
                        <div style="height:28px; width:50%; margin-bottom:10px;"><div class="skeleton-box"></div></div>
                        <div style="height:44px; width:100%; margin-top:auto;"><div class="skeleton-box"></div></div>
                    </div>
                </div>
            `;
        }

        fetch('browse.php?' + params.toString())
        .then(r => r.text())
        .then(html => {
            if (grid) {
                grid.innerHTML = html;
            }
        })
        .catch(err => {
            console.error('Search error:', err);
            showToast('Search Failed', 'Failed to retrieve food menu items.', 'danger');
        });
    }
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
