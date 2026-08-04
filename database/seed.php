<?php
/**
 * Database Seeder Script
 * Run this to reset/initialize the database with structure and dummy data.
 */

// Only allow execution via CLI or Admin session
if (php_sapi_name() !== 'cli') {
    // If not CLI, check if logged in as Admin
    require_once __DIR__ . '/../includes/auth_helper.php';
    if (!hasRole('admin')) {
        die("Unauthorized access. Seeder must be run from CLI or by an Admin.");
    }
} else {
    require_once __DIR__ . '/../includes/db_connect.php';
}

echo "Starting Database Seeding...\n";

try {
    // 1. Read and execute schema.sql
    $schemaFile = __DIR__ . '/schema.sql';
    if (!file_exists($schemaFile)) {
        die("Error: schema.sql file not found.\n");
    }
    
    $sql = file_get_contents($schemaFile);
    // Execute raw multi-queries
    $pdo->exec($sql);
    echo "✔ Schema imported successfully.\n";
    
    // Re-verify connection to the created database
    $pdo->exec("USE `canteen_db`");

    // 2. Seed System Settings
    $settings = [
        'teacher_priority_pct' => '70',
        'max_orders_per_slot' => '5',
        'pickup_interval_mins' => '15',
        'kitchen_capacity' => '15',
        'max_queue_size' => '30'
    ];
    
    $stmt = $pdo->prepare("INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?");
    foreach ($settings as $key => $val) {
        $stmt->execute([$key, $val, $val]);
    }
    echo "✔ System Settings seeded.\n";

    // 3. Seed Categories
    $categories = ['Breakfast', 'Lunch', 'Snacks', 'Beverages', 'Dessert'];
    $stmt = $pdo->prepare("INSERT INTO categories (name) VALUES (?) ON DUPLICATE KEY UPDATE name=name");
    foreach ($categories as $cat) {
        $stmt->execute([$cat]);
    }
    echo "✔ Food Categories seeded.\n";

    // Retrieve category IDs
    $catMap = [];
    $res = $pdo->query("SELECT id, name FROM categories")->fetchAll();
    foreach ($res as $row) {
        $catMap[$row['name']] = $row['id'];
    }

    // 4. Seed Users (passwords are role + '123' / 'admin123')
    $users = [
        [
            'full_name' => 'System Administrator',
            'college_id' => 'ADM001',
            'email' => 'admin@college.edu',
            'password' => 'admin123',
            'role' => 'admin',
            'department' => 'IT',
            'phone' => '9876543210',
            'wallet_balance' => 0.00
        ],
        [
            'full_name' => 'Dr. Amit Sharma',
            'college_id' => 'FAC102',
            'email' => 'teacher@college.edu',
            'password' => 'teacher123',
            'role' => 'teacher',
            'department' => 'Computer Science',
            'phone' => '9876543211',
            'wallet_balance' => 500.00
        ],
        [
            'full_name' => 'Prof. S. K. Bose',
            'college_id' => 'FAC103',
            'email' => 'teacher2@college.edu',
            'password' => 'teacher123',
            'role' => 'teacher',
            'department' => 'Electronics',
            'phone' => '9876543212',
            'wallet_balance' => 300.00
        ],
        [
            'full_name' => 'Rahul Gupta',
            'college_id' => 'AIML24015',
            'email' => 'student123@college.edu',
            'password' => 'student123',
            'role' => 'student',
            'department' => 'Artificial Intelligence',
            'phone' => '9876543221',
            'wallet_balance' => 200.00
        ],
        [
            'full_name' => 'Priya Patel',
            'college_id' => 'CS24089',
            'email' => 'student2@college.edu',
            'password' => 'student123',
            'role' => 'student',
            'department' => 'Computer Science',
            'phone' => '9876543222',
            'wallet_balance' => 50.00
        ]
    ];

    $stmt = $pdo->prepare("INSERT INTO users (full_name, college_id, email, password_hash, role, department, phone, wallet_balance) VALUES (?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash), full_name = VALUES(full_name), email = VALUES(email), role = VALUES(role), department = VALUES(department), phone = VALUES(phone), wallet_balance = VALUES(wallet_balance)");
    foreach ($users as $u) {
        $hash = password_hash($u['password'], PASSWORD_DEFAULT);
        $stmt->execute([$u['full_name'], $u['college_id'], $u['email'], $hash, $u['role'], $u['department'], $u['phone'], $u['wallet_balance']]);
    }
    echo "✔ Default users seeded (admin, teacher1, teacher2, student1, student2).\n";

    // 5. Seed Inventory
    $inventory = [
        ['item_name' => 'Bread', 'current_stock' => 100, 'unit' => 'pcs', 'low_stock_limit' => 20],
        ['item_name' => 'Rice', 'current_stock' => 10000, 'unit' => 'g', 'low_stock_limit' => 2000],
        ['item_name' => 'Vegetables', 'current_stock' => 5000, 'unit' => 'g', 'low_stock_limit' => 1000],
        ['item_name' => 'Oil', 'current_stock' => 2000, 'unit' => 'ml', 'low_stock_limit' => 500],
        ['item_name' => 'Cheese', 'current_stock' => 1500, 'unit' => 'g', 'low_stock_limit' => 300],
        ['item_name' => 'Milk', 'current_stock' => 5000, 'unit' => 'ml', 'low_stock_limit' => 1000],
        ['item_name' => 'Butter', 'current_stock' => 1000, 'unit' => 'g', 'low_stock_limit' => 200]
    ];

    $stmt = $pdo->prepare("INSERT INTO inventory (item_name, current_stock, unit, low_stock_limit) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE current_stock = VALUES(current_stock)");
    foreach ($inventory as $i) {
        $stmt->execute([$i['item_name'], $i['current_stock'], $i['unit'], $i['low_stock_limit']]);
    }
    echo "✔ Inventory ingredients seeded.\n";

    // Retrieve inventory IDs
    $invMap = [];
    $res = $pdo->query("SELECT id, item_name FROM inventory")->fetchAll();
    foreach ($res as $row) {
        $invMap[$row['item_name']] = $row['id'];
    }

    // 6. Seed Menu Items
    $menuItems = [
        [
            'name' => 'Paneer Butter Masala',
            'category_name' => 'Lunch',
            'description' => 'Rich & creamy paneer cooked in a tomato-butter based gravy.',
            'price' => 120.00,
            'prep_time' => 15,
            'calories' => 450,
            'ingredients' => 'Paneer, Tomato, Butter, Spices',
            'allergens' => 'Dairy',
            'image_path' => 'paneer.jpg',
            'is_veg' => 1,
            'is_available' => 1,
            'daily_limit' => 40,
            'remaining_quantity' => 40,
            'is_high_protein' => 1,
            'is_low_cal' => 0,
            'rating' => 4.8
        ],
        [
            'name' => 'Veg Grilled Sandwich',
            'category_name' => 'Snacks',
            'description' => 'Crispy grilled sandwich with stuffed green veggies and cheese.',
            'price' => 45.00,
            'prep_time' => 8,
            'calories' => 250,
            'ingredients' => 'Bread, Vegetables, Butter, Cheese',
            'allergens' => 'Dairy, Gluten',
            'image_path' => 'sandwich.jpg',
            'is_veg' => 1,
            'is_available' => 1,
            'daily_limit' => 50,
            'remaining_quantity' => 50,
            'is_high_protein' => 0,
            'is_low_cal' => 1,
            'rating' => 4.5
        ],
        [
            'name' => 'Idli Sambhar',
            'category_name' => 'Breakfast',
            'description' => 'Steamed fluffy rice cakes served with hot lentil vegetable stew (Sambhar).',
            'price' => 35.00,
            'prep_time' => 5,
            'calories' => 180,
            'ingredients' => 'Rice, Lentils, Spices, Vegetables',
            'allergens' => NULL,
            'image_path' => 'idli.jpg',
            'is_veg' => 1,
            'is_available' => 1,
            'daily_limit' => 60,
            'remaining_quantity' => 60,
            'is_high_protein' => 0,
            'is_low_cal' => 1,
            'rating' => 4.2
        ],
        [
            'name' => 'Masala Tea',
            'category_name' => 'Beverages',
            'description' => 'Spiced milk tea brewed with cardamom, ginger, and cloves.',
            'price' => 15.00,
            'prep_time' => 5,
            'calories' => 90,
            'ingredients' => 'Milk, Tea Leaves, Ginger, Cardamom',
            'allergens' => 'Dairy',
            'image_path' => 'tea.jpg',
            'is_veg' => 1,
            'is_available' => 1,
            'daily_limit' => 100,
            'remaining_quantity' => 100,
            'is_high_protein' => 0,
            'is_low_cal' => 0,
            'rating' => 4.7
        ],
        [
            'name' => 'Chicken Biryani',
            'category_name' => 'Lunch',
            'description' => 'Aromatic basmati rice cooked with succulent chicken pieces and spices.',
            'price' => 140.00,
            'prep_time' => 20,
            'calories' => 650,
            'ingredients' => 'Chicken, Rice, Oil, Spices',
            'allergens' => NULL,
            'image_path' => 'biryani.jpg',
            'is_veg' => 0,
            'is_available' => 1,
            'daily_limit' => 30,
            'remaining_quantity' => 30,
            'is_high_protein' => 1,
            'is_low_cal' => 0,
            'rating' => 4.9
        ]
    ];

    $stmt = $pdo->prepare("INSERT INTO menu_items (name, category_id, description, price, prep_time, calories, ingredients, allergens, image_path, is_veg, is_available, daily_limit, remaining_quantity, is_high_protein, is_low_cal, rating) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE name=name");
    
    foreach ($menuItems as $m) {
        $catId = $catMap[$m['category_name']] ?? null;
        $stmt->execute([
            $m['name'], $catId, $m['description'], $m['price'], $m['prep_time'],
            $m['calories'], $m['ingredients'], $m['allergens'], $m['image_path'],
            $m['is_veg'], $m['is_available'], $m['daily_limit'], $m['remaining_quantity'],
            $m['is_high_protein'], $m['is_low_cal'], $m['rating']
        ]);
    }
    echo "✔ Menu items seeded.\n";

    // Retrieve menu item IDs
    $menuMap = [];
    $res = $pdo->query("SELECT id, name FROM menu_items")->fetchAll();
    foreach ($res as $row) {
        $menuMap[$row['name']] = $row['id'];
    }

    // 7. Seed Menu Item Ingredients (Mappings for auto-sold-out checks)
    // - Paneer Butter Masala needs: Cheese(Paneer) (100g), Butter (20g)
    // - Veg Grilled Sandwich needs: Bread (2 slices), Vegetables (50g), Butter (10g), Cheese (15g)
    // - Idli Sambhar needs: Rice (50g), Vegetables (30g)
    // - Masala Tea needs: Milk (150ml)
    // - Chicken Biryani needs: Rice (150g), Oil (20ml)
    
    $ingredientsMap = [
        'Paneer Butter Masala' => [
            'Cheese' => 100.00,
            'Butter' => 20.00
        ],
        'Veg Grilled Sandwich' => [
            'Bread' => 2.00,
            'Vegetables' => 50.00,
            'Butter' => 10.00,
            'Cheese' => 15.00
        ],
        'Idli Sambhar' => [
            'Rice' => 50.00,
            'Vegetables' => 30.00
        ],
        'Masala Tea' => [
            'Milk' => 150.00
        ],
        'Chicken Biryani' => [
            'Rice' => 150.00,
            'Oil' => 20.00
        ]
    ];

    $stmt = $pdo->prepare("INSERT INTO menu_item_ingredients (menu_item_id, inventory_id, quantity_needed) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE quantity_needed = VALUES(quantity_needed)");
    
    foreach ($ingredientsMap as $itemName => $ingList) {
        if (!isset($menuMap[$itemName])) continue;
        $menuId = $menuMap[$itemName];
        foreach ($ingList as $ingName => $qty) {
            if (!isset($invMap[$ingName])) continue;
            $invId = $invMap[$ingName];
            $stmt->execute([$menuId, $invId, $qty]);
        }
    }
    echo "✔ Menu Item Ingredients mappings seeded.\n";

    // 8. Seed some initial reviews
    $reviews = [
        ['AIML24015', 'Veg Grilled Sandwich', 5, 'Absolutely delicious! The cheese was melted perfectly.'],
        ['CS24089', 'Masala Tea', 4, 'Very refreshing, ginger taste is nice.'],
        ['FAC102', 'Paneer Butter Masala', 5, 'Authentic taste. Highly recommended.']
    ];

    // Get user IDs
    $userMap = [];
    $res = $pdo->query("SELECT id, college_id FROM users")->fetchAll();
    foreach ($res as $row) {
        $userMap[$row['college_id']] = $row['id'];
    }

    $stmt = $pdo->prepare("INSERT INTO ratings_reviews (user_id, menu_item_id, rating, review) VALUES (?, ?, ?, ?)");
    foreach ($reviews as $rev) {
        if (isset($userMap[$rev[0]]) && isset($menuMap[$rev[1]])) {
            $stmt->execute([$userMap[$rev[0]], $menuMap[$rev[1]], $rev[2], $rev[3]]);
        }
    }
    echo "✔ Food Ratings & Reviews seeded.\n";

    // 9. Seed System Notifications
    $notifications = [
        [
            'user_id' => NULL,
            'title' => 'Welcome to the New Canteen Ordering System!',
            'message' => 'Students and Teachers can now order online, choose pickup slots, and track meals in real time.',
            'type' => 'broadcast'
        ],
        [
            'user_id' => NULL,
            'title' => 'Special Coupon Available!',
            'message' => 'Use code WELCOME10 at checkout to get a 10% discount on your order.',
            'type' => 'broadcast'
        ]
    ];
    $stmt = $pdo->prepare("INSERT INTO notifications (user_id, title, message, type) VALUES (?, ?, ?, ?)");
    foreach ($notifications as $n) {
        $stmt->execute([$n['user_id'], $n['title'], $n['message'], $n['type']]);
    }

    // 10. Seed Coupons
    $stmt = $pdo->prepare("INSERT INTO coupons (code, discount_percent, expiry_date) VALUES ('WELCOME10', 10, '2027-12-31') ON DUPLICATE KEY UPDATE discount_percent=10");
    $stmt->execute();
    echo "✔ Coupons seeded.\n";

    echo "✔ Database seeding completed successfully.\n";

} catch (PDOException $e) {
    echo "✖ Seeding failed: " . $e->getMessage() . "\n";
}
