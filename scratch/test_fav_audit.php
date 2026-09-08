<?php
$_SESSION['user_id'] = 3;
$_SESSION['user_role'] = 'student';
$_SESSION['username'] = 'AIML24015';
$_SESSION['cart'] = [];

require_once __DIR__ . '/../includes/db_connect.php';
require_once __DIR__ . '/../includes/auth_helper.php';

function renderFoodCardTest($item, $cartQty, $isSoldOut) {
    $badgesHtml = '';
    if ($item['is_veg']) {
        $badgesHtml .= '<span class="food-badge food-badge-veg">Veg</span>';
    } else {
        $badgesHtml .= '<span class="food-badge food-badge-nonveg">Non-Veg</span>';
    }
    if (isset($item['category_name']) && $item['category_name']) {
        $badgesHtml .= '<span class="food-badge food-badge-category">' . sanitize($item['category_name']) . '</span>';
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

    $btnText = $isSoldOut ? 'Sold Out' : 'Add to Cart';
    $qtyControls = '
        <button type="button" class="btn-add-to-cart-yellow" onclick="buyNow(' . $itemId . ', this, event)" ' . ($isSoldOut ? 'disabled' : '') . ' aria-label="Add ' . $name . ' to cart" title="Add ' . $name . ' to cart">
            <i class="bi bi-cart-plus"></i>
            <span>' . $btnText . '</span>
        </button>';

    return '
    <div class="food-card" data-food-card-id="' . $itemId . '">
        <div class="food-card-img-container">
            <button type="button" class="btn-favorite-circle' . $favoritedClass . '" data-favorite-id="' . $itemId . '" onclick="toggleFavorite(this, ' . $itemId . ', event)" aria-label="Save ' . $name . ' to favorites" title="Save ' . $name . ' to favorites">
                <i class="bi ' . $starIcon . '"></i>
            </button>
            <img src="' . getProductImageUrl($imgPath) . '" alt="' . $name . '" class="food-card-img" onload="this.classList.add(\'loaded\')" loading="lazy">
            ' . $soldOutOverlay . '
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

$userId = 3;
$queryStr = "
    SELECT m.*, c.name AS category_name, 
           (SELECT COUNT(*) FROM favorites f WHERE f.user_id = ? AND f.menu_item_id = m.id) AS is_favorited
    FROM menu_items m 
    LEFT JOIN categories c ON m.category_id = c.id 
    ORDER BY is_favorited DESC, m.is_available DESC, m.name ASC
    LIMIT 2
";
$stmt = $pdo->prepare($queryStr);
$stmt->execute([$userId]);
$items = $stmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($items as $item) {
    echo "=== HTML for Item {$item['name']} (Favorited: {$item['is_favorited']}) ===\n";
    echo renderFoodCardTest($item, 0, false) . "\n\n";
}
