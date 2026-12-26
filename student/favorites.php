<?php
/**
 * Student Favorites Page
 * College Canteen Ordering & Management System
 */

$pageTitle = "My Favorites";
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/inventory_helper.php';
requireRole(['student', 'teacher']);

$userId = $_SESSION['user_id'];

// Helper function to render a food card matching specifications
function renderFoodCard($item, $cartQty = 0, $isSoldOut = false) {
    // Evaluate availability & schedule status
    $availStatus = function_exists('getItemAvailabilityStatus') ? getItemAvailabilityStatus($item) : [
        'available' => !empty($item['is_available']),
        'is_sold_out' => !empty($isSoldOut),
        'is_disabled' => empty($item['is_available']),
        'badge' => (!empty($item['is_available']) ? 'Active' : 'Unavailable'),
        'schedule_text' => ''
    ];

    $isUnavailable = !$availStatus['available'];
    $isItemSoldOut = !empty($availStatus['is_sold_out']) || $isSoldOut;
    $isScheduledClosed = !empty($availStatus['is_scheduled_closed']);
    $isItemDisabled = !empty($availStatus['is_disabled']);

    $badgesHtml = '';
    if (!empty($item['is_veg'])) {
        $badgesHtml .= '<span class="food-badge food-badge-veg">Veg</span>';
    } else {
        $badgesHtml .= '<span class="food-badge food-badge-nonveg">Non-Veg</span>';
    }
    if (isset($item['category_name']) && $item['category_name']) {
        $badgesHtml .= '<span class="food-badge food-badge-category">' . sanitize($item['category_name']) . '</span>';
    }
    if (!empty($item['is_high_protein'])) {
        $badgesHtml .= '<span class="food-badge food-badge-protein">High Protein</span>';
    }
    if (!empty($item['is_low_cal'])) {
        $badgesHtml .= '<span class="food-badge food-badge-cal">Low Cal</span>';
    }
    if (!empty($item['rating']) && (float)$item['rating'] >= 4.8) {
        $badgesHtml .= '<span class="food-badge food-badge-bestseller">Bestseller</span>';
    }
    if (!empty($availStatus['schedule_text'])) {
        $scheduleBadgeTitle = sanitize($availStatus['schedule_text']);
        $scheduleBadgeLabel = sanitize($availStatus['badge']);
        $badgesHtml .= '<span class="food-badge food-badge-schedule" title="' . $scheduleBadgeTitle . '"><i class="bi bi-clock me-1"></i>' . $scheduleBadgeLabel . '</span>';
    }

    $favoritedClass = !empty($item['is_favorited']) ? ' favorited' : '';
    $starIcon = !empty($item['is_favorited']) ? 'bi-star-fill text-warning' : 'bi-star';
    $baseUrl = BASE_URL;
    $imgPath = sanitize($item['image_path'] ?? '');
    $name = sanitize($item['name'] ?? '');
    $price = number_format((float)($item['price'] ?? 0), 2);
    $desc = sanitize($item['description'] ?? '');
    $rating = $item['rating'] ?? '4.5';
    $calories = $item['calories'] ?? '350';
    $prep = $item['prep_time'] ?? '15';
    $itemId = (int)($item['id'] ?? 0);

    $overlayHtml = '';
    $btnText = 'Add to Cart';
    $btnDisabled = false;

    if ($isItemSoldOut) {
        $overlayHtml = '<div class="food-card-sold-out-overlay"><span>SOLD OUT</span></div>';
        $btnText = 'Sold Out';
        $btnDisabled = true;
    } elseif ($isScheduledClosed) {
        $overlayHtml = '<div class="food-card-sold-out-overlay" style="color:#0284C7; font-size:0.85rem; text-align:center; padding:0 10px;"><span>CLOSED FOR SLOT</span></div>';
        $btnText = 'Closed for Slot';
        $btnDisabled = true;
    } elseif ($isItemDisabled || $isUnavailable) {
        $overlayHtml = '<div class="food-card-sold-out-overlay"><span>UNAVAILABLE</span></div>';
        $btnText = 'Unavailable';
        $btnDisabled = true;
    }

    $qtyControls = '
        <button type="button" class="btn-add-to-cart-yellow" onclick="buyNow(' . $itemId . ', this, event)" ' . ($btnDisabled ? 'disabled' : '') . ' aria-label="Add ' . $name . ' to cart" title="' . ($btnDisabled ? $btnText : 'Add ' . $name . ' to cart') . '">
            <i class="bi bi-cart-plus"></i>
            <span>' . $btnText . '</span>
        </button>';

    return '
    <div class="food-card" id="fav-card-' . $itemId . '" data-food-card-id="' . $itemId . '">
        <div class="food-card-img-container">
            <button type="button" class="btn-favorite-circle favorited" data-favorite-id="' . $itemId . '" onclick="toggleFavorite(this, ' . $itemId . ', event); return false;" title="Remove ' . $name . ' from Favorites" aria-label="Remove ' . $name . ' from Favorites">
                <i class="bi ' . $starIcon . '"></i>
            </button>
            <img src="' . getProductImageUrl($imgPath) . '" alt="' . $name . '" class="food-card-img" onload="this.classList.add(\'loaded\')" loading="lazy">
            ' . $overlayHtml . '
        </div>

        <div class="food-card-body">
            <div class="food-card-header">
                <h3 class="food-card-title" title="' . $name . '">' . $name . '</h3>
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

            <div id="qty-container-' . $itemId . '" class="food-card-action-wrap">' . $qtyControls . '</div>
        </div>
    </div>';
}

// Fetch favorites
try {
    $stmt = $pdo->prepare("
        SELECT m.*, c.name AS category_name, 1 AS is_favorited
        FROM favorites f 
        JOIN menu_items m ON f.menu_item_id = m.id 
        LEFT JOIN categories c ON m.category_id = c.id
        WHERE f.user_id = ?
        ORDER BY m.name ASC
    ");
    $stmt->execute([$userId]);
    $favorites = $stmt->fetchAll();
} catch (PDOException $e) {
    die("DB error: " . $e->getMessage());
}
?>

<?php require_once __DIR__ . '/../includes/navbar.php'; ?>

<div class="menu-page-container pt-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="menu-page-title">My Favorites</h1>
            <p class="text-secondary small mb-0">Your saved food items for quick access</p>
        </div>
        <a href="browse.php" class="btn-add-to-cart-gradient d-flex align-items-center justify-content-center gap-2" style="width: auto; padding: 0 24px;"><i class="bi bi-arrow-left me-1"></i>Back to Menu</a>
    </div>

    <!-- Favorites Grid (CSS Grid Redesigned) -->
    <div class="menu-grid" id="favorites-grid">
        <?php if (count($favorites) === 0): ?>
            <div class="col-12 text-center py-5 text-secondary" style="grid-column: 1 / -1;">
                <i class="bi bi-star text-muted" style="font-size: 3rem;"></i>
                <h5 class="mt-3 fw-bold">No favorites saved yet</h5>
                <p class="small mb-4">Tap the star icon on any food item in the browse menu to save it here!</p>
                <a href="browse.php" class="btn-add-to-cart-gradient d-flex align-items-center justify-content-center" style="width: 200px; margin: 0 auto;">Browse Menu</a>
            </div>
        <?php else: ?>
            <?php foreach ($favorites as $item): ?>
                <?php 
                $isSoldOut = !$item['is_available'];
                $cartQty = $_SESSION['cart'][$item['id']] ?? 0;
                echo renderFoodCard($item, $cartQty, $isSoldOut);
                ?>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<script>
window.cartState = <?php echo json_encode($_SESSION['cart'] ?? new stdClass()); ?>;
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

