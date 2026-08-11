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
    echo "âœ” Schema imported successfully.\n";
    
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
    echo "âœ” System Settings seeded.\n";

    // 3. Seed Categories
    $categories = ['Maggi Specials', 'Crunchy Bites', 'Hot Beverages', 'Cold Drinks', 'Desserts'];
    $stmt = $pdo->prepare("INSERT INTO categories (name) VALUES (?) ON DUPLICATE KEY UPDATE name=name");
    foreach ($categories as $cat) {
        $stmt->execute([$cat]);
    }
    echo "âœ” Food Categories seeded.\n";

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

    foreach ($users as $u) {
        $hash = password_hash($u['password'], PASSWORD_DEFAULT);
        
        // Insert into users registry
        $stmt = $pdo->prepare("INSERT INTO users (name, email, password_hash, role, phone) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash), name = VALUES(name), role = VALUES(role), phone = VALUES(phone)");
        $stmt->execute([$u['full_name'], $u['email'], $hash, strtoupper($u['role']), $u['phone']]);
        
        // Fetch generated ID
        $stmtGetId = $pdo->prepare("SELECT user_id FROM users WHERE email = ?");
        $stmtGetId->execute([$u['email']]);
        $uid = $stmtGetId->fetchColumn();
        
        // Insert into role sub-table
        if ($u['role'] === 'admin') {
            $stmtSub = $pdo->prepare("INSERT INTO admins (user_id, department) VALUES (?, ?) ON DUPLICATE KEY UPDATE department = VALUES(department)");
            $stmtSub->execute([$uid, $u['department']]);
        } elseif ($u['role'] === 'teacher') {
            $stmtSub = $pdo->prepare("INSERT INTO teachers (user_id, college_id, department, wallet_balance) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE college_id = VALUES(college_id), department = VALUES(department), wallet_balance = VALUES(wallet_balance)");
            $stmtSub->execute([$uid, $u['college_id'], $u['department'], $u['wallet_balance']]);
        } else { // student
            $stmtSub = $pdo->prepare("INSERT INTO students (user_id, college_id, department, wallet_balance) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE college_id = VALUES(college_id), department = VALUES(department), wallet_balance = VALUES(wallet_balance)");
            $stmtSub->execute([$uid, $u['college_id'], $u['department'], $u['wallet_balance']]);
        }
    }
    echo "âœ” Default users seeded (admin, teacher1, teacher2, student1, student2).\n";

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
    echo "âœ” Inventory ingredients seeded.\n";

    // Retrieve inventory IDs
    $invMap = [];
    $res = $pdo->query("SELECT id, item_name FROM inventory")->fetchAll();
    foreach ($res as $row) {
        $invMap[$row['item_name']] = $row['id'];
    }

    // 6. Seed Menu Items (18 items matching Phase 4 and Phase 6)
    $menuItems = [
        // 1. Maggi Specials
        [
            'name' => 'Classic Maggi',
            'category_name' => 'Maggi Specials',
            'description' => 'Your favorite instant noodles cooked to perfection with standard tastemaker.',
            'price' => 40.00,
            'prep_time' => 10,
            'calories' => 300,
            'ingredients' => 'Noodles, Spices',
            'allergens' => 'Gluten',
            'image_path' => 'classic_maggi.jpg',
            'is_veg' => 1,
            'is_available' => 1,
            'daily_limit' => 100,
            'remaining_quantity' => 100,
            'is_high_protein' => 0,
            'is_low_cal' => 0,
            'rating' => 4.5
        ],
        [
            'name' => 'Cheese Maggi',
            'category_name' => 'Maggi Specials',
            'description' => 'Classic Maggi loaded with grated cheddar and mozzarella cheese for a rich experience.',
            'price' => 50.00,
            'prep_time' => 10,
            'calories' => 400,
            'ingredients' => 'Noodles, Cheese, Spices',
            'allergens' => 'Gluten, Dairy',
            'image_path' => 'cheese_maggi.jpg',
            'is_veg' => 1,
            'is_available' => 1,
            'daily_limit' => 80,
            'remaining_quantity' => 80,
            'is_high_protein' => 0,
            'is_low_cal' => 0,
            'rating' => 5.0
        ],
        [
            'name' => 'Veggie Masala Maggi',
            'category_name' => 'Maggi Specials',
            'description' => 'Instant Maggi noodles cooked with finely chopped onions, tomatoes, and peas.',
            'price' => 45.00,
            'prep_time' => 10,
            'calories' => 350,
            'ingredients' => 'Noodles, Vegetables, Spices',
            'allergens' => 'Gluten',
            'image_path' => 'veggie_maggi.jpg',
            'is_veg' => 1,
            'is_available' => 1,
            'daily_limit' => 80,
            'remaining_quantity' => 80,
            'is_high_protein' => 0,
            'is_low_cal' => 0,
            'rating' => 4.7
        ],
        // 2. Crunchy Bites
        [
            'name' => 'Samosa',
            'category_name' => 'Crunchy Bites',
            'description' => 'Crispy triangular pastry stuffed with spicy potato mash, served with chutney.',
            'price' => 15.00,
            'prep_time' => 5,
            'calories' => 150,
            'ingredients' => 'Potato, Flour, Oil, Spices',
            'allergens' => 'Gluten',
            'image_path' => 'samosa.jpg',
            'is_veg' => 1,
            'is_available' => 1,
            'daily_limit' => 150,
            'remaining_quantity' => 150,
            'is_high_protein' => 0,
            'is_low_cal' => 0,
            'rating' => 4.6
        ],
        [
            'name' => 'French Fries',
            'category_name' => 'Crunchy Bites',
            'description' => 'Golden fried potato sticks, salted and served with tomato ketchup.',
            'price' => 50.00,
            'prep_time' => 8,
            'calories' => 280,
            'ingredients' => 'Potato, Oil, Salt',
            'allergens' => NULL,
            'image_path' => 'fries.jpg',
            'is_veg' => 1,
            'is_available' => 1,
            'daily_limit' => 100,
            'remaining_quantity' => 100,
            'is_high_protein' => 0,
            'is_low_cal' => 0,
            'rating' => 4.3
        ],
        [
            'name' => 'Veg Sandwich',
            'category_name' => 'Crunchy Bites',
            'description' => 'Crispy grilled sandwich with stuffed green veggies, butter, and cheese.',
            'price' => 40.00,
            'prep_time' => 8,
            'calories' => 220,
            'ingredients' => 'Bread, Vegetables, Butter, Cheese',
            'allergens' => 'Gluten, Dairy',
            'image_path' => 'sandwich.jpg',
            'is_veg' => 1,
            'is_available' => 1,
            'daily_limit' => 120,
            'remaining_quantity' => 120,
            'is_high_protein' => 0,
            'is_low_cal' => 1,
            'rating' => 4.4
        ],
        [
            'name' => 'Paneer Roll',
            'category_name' => 'Crunchy Bites',
            'description' => 'Soft wrap stuffed with spicy sautÃ©ed paneer chunks, onions, and sauces.',
            'price' => 60.00,
            'prep_time' => 12,
            'calories' => 380,
            'ingredients' => 'Paneer, Flour, Vegetables, Spices',
            'allergens' => 'Gluten, Dairy',
            'image_path' => 'paneer_roll.jpg',
            'is_veg' => 1,
            'is_available' => 1,
            'daily_limit' => 60,
            'remaining_quantity' => 60,
            'is_high_protein' => 1,
            'is_low_cal' => 0,
            'rating' => 4.8
        ],
        [
            'name' => 'Aloo Tikki',
            'category_name' => 'Crunchy Bites',
            'description' => 'Fried spiced potato patties, served crispy with mint and tamarind chutneys.',
            'price' => 25.00,
            'prep_time' => 6,
            'calories' => 180,
            'ingredients' => 'Potato, Oil, Spices',
            'allergens' => NULL,
            'image_path' => 'aloo_tikki.jpg',
            'is_veg' => 1,
            'is_available' => 1,
            'daily_limit' => 100,
            'remaining_quantity' => 100,
            'is_high_protein' => 0,
            'is_low_cal' => 0,
            'rating' => 4.2
        ],
        // 3. Hot Beverages
        [
            'name' => 'Classic Hot Coffee',
            'category_name' => 'Hot Beverages',
            'description' => 'Hot brewed coffee made with premium beans and steamed milk.',
            'price' => 20.00,
            'prep_time' => 5,
            'calories' => 120,
            'ingredients' => 'Milk, Coffee Powder, Sugar',
            'allergens' => 'Dairy',
            'image_path' => 'hot_coffee.jpg',
            'is_veg' => 1,
            'is_available' => 1,
            'daily_limit' => 200,
            'remaining_quantity' => 200,
            'is_high_protein' => 0,
            'is_low_cal' => 0,
            'rating' => 4.5
        ],
        [
            'name' => 'Masala Chai',
            'category_name' => 'Hot Beverages',
            'description' => 'Spiced milk tea brewed with cardamom, ginger, and cloves.',
            'price' => 15.00,
            'prep_time' => 5,
            'calories' => 90,
            'ingredients' => 'Milk, Tea Leaves, Ginger, Cardamom',
            'allergens' => 'Dairy',
            'image_path' => 'masala_chai.jpg',
            'is_veg' => 1,
            'is_available' => 1,
            'daily_limit' => 300,
            'remaining_quantity' => 300,
            'is_high_protein' => 0,
            'is_low_cal' => 0,
            'rating' => 4.9
        ],
        [
            'name' => 'Hot Chocolate',
            'category_name' => 'Hot Beverages',
            'description' => 'Creamy steamed milk blended with rich dark chocolate syrup and cocoa powder.',
            'price' => 35.00,
            'prep_time' => 7,
            'calories' => 200,
            'ingredients' => 'Milk, Chocolate, Cocoa Powder',
            'allergens' => 'Dairy',
            'image_path' => 'hot_chocolate.jpg',
            'is_veg' => 1,
            'is_available' => 1,
            'daily_limit' => 100,
            'remaining_quantity' => 100,
            'is_high_protein' => 0,
            'is_low_cal' => 0,
            'rating' => 4.7
        ],
        // 4. Cold Drinks
        [
            'name' => 'Iced Cold Coffee',
            'category_name' => 'Cold Drinks',
            'description' => 'Rich, creamy blended cold coffee served with vanilla ice cream scoop on top.',
            'price' => 40.00,
            'prep_time' => 6,
            'calories' => 250,
            'ingredients' => 'Milk, Coffee, Ice Cream, Sugar',
            'allergens' => 'Dairy',
            'image_path' => 'iced_coffee.jpg',
            'is_veg' => 1,
            'is_available' => 1,
            'daily_limit' => 150,
            'remaining_quantity' => 150,
            'is_high_protein' => 0,
            'is_low_cal' => 0,
            'rating' => 4.8
        ],
        [
            'name' => 'Fresh Lime Soda',
            'category_name' => 'Cold Drinks',
            'description' => 'Refreshing lime drink made with fresh lemon juice, soda, salt, and sugar.',
            'price' => 25.00,
            'prep_time' => 5,
            'calories' => 80,
            'ingredients' => 'Lemon, Soda, Sugar, Salt',
            'allergens' => NULL,
            'image_path' => 'lime_soda.jpg',
            'is_veg' => 1,
            'is_available' => 1,
            'daily_limit' => 200,
            'remaining_quantity' => 200,
            'is_high_protein' => 0,
            'is_low_cal' => 1,
            'rating' => 4.4
        ],
        [
            'name' => 'Cold Drink',
            'category_name' => 'Cold Drinks',
            'description' => 'Chilled carbonated soft drinks (Coca-Cola, Sprite, Thums Up).',
            'price' => 20.00,
            'prep_time' => 2,
            'calories' => 150,
            'ingredients' => 'Soft Drink Can',
            'allergens' => NULL,
            'image_path' => 'cold_drink.jpg',
            'is_veg' => 1,
            'is_available' => 1,
            'daily_limit' => 250,
            'remaining_quantity' => 250,
            'is_high_protein' => 0,
            'is_low_cal' => 0,
            'rating' => 4.1
        ],
        [
            'name' => 'Cold Coffee',
            'category_name' => 'Cold Drinks',
            'description' => 'Simple blended cold coffee made with milk, sugar, and ice.',
            'price' => 35.00,
            'prep_time' => 5,
            'calories' => 220,
            'ingredients' => 'Milk, Coffee Powder, Sugar',
            'allergens' => 'Dairy',
            'image_path' => 'cold_coffee.jpg',
            'is_veg' => 1,
            'is_available' => 1,
            'daily_limit' => 150,
            'remaining_quantity' => 150,
            'is_high_protein' => 0,
            'is_low_cal' => 0,
            'rating' => 4.5
        ],
        // 5. Desserts
        [
            'name' => 'Chocolate Brownie',
            'category_name' => 'Desserts',
            'description' => 'Fudgy and rich chocolate brownie, baked fresh and loaded with chocolate chips.',
            'price' => 60.00,
            'prep_time' => 5,
            'calories' => 350,
            'ingredients' => 'Flour, Cocoa Powder, Sugar, Butter',
            'allergens' => 'Gluten, Dairy',
            'image_path' => 'brownie.jpg',
            'is_veg' => 1,
            'is_available' => 1,
            'daily_limit' => 50,
            'remaining_quantity' => 50,
            'is_high_protein' => 0,
            'is_low_cal' => 0,
            'rating' => 4.9
        ],
        [
            'name' => 'Ice Cream',
            'category_name' => 'Desserts',
            'description' => 'A single scoop of premium Vanilla, Chocolate, or Strawberry ice cream.',
            'price' => 30.00,
            'prep_time' => 2,
            'calories' => 180,
            'ingredients' => 'Milk, Cream, Sugar',
            'allergens' => 'Dairy',
            'image_path' => 'ice_cream.jpg',
            'is_veg' => 1,
            'is_available' => 1,
            'daily_limit' => 100,
            'remaining_quantity' => 100,
            'is_high_protein' => 0,
            'is_low_cal' => 0,
            'rating' => 4.6
        ],
        [
            'name' => 'Chocolate Shake',
            'category_name' => 'Desserts',
            'description' => 'Chilled milk blended with premium chocolate sauce and chocolate ice cream.',
            'price' => 50.00,
            'prep_time' => 5,
            'calories' => 300,
            'ingredients' => 'Milk, Chocolate Syrup, Ice Cream',
            'allergens' => 'Dairy',
            'image_path' => 'chocolate_shake.jpg',
            'is_veg' => 1,
            'is_available' => 1,
            'daily_limit' => 80,
            'remaining_quantity' => 80,
            'is_high_protein' => 0,
            'is_low_cal' => 0,
            'rating' => 4.7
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
    echo "âœ” Menu items seeded.\n";

    // Retrieve menu item IDs
    $menuMap = [];
    $res = $pdo->query("SELECT id, name FROM menu_items")->fetchAll();
    foreach ($res as $row) {
        $menuMap[$row['name']] = $row['id'];
    }

    // 7. Seed Menu Item Ingredients (Mappings for auto-sold-out checks)
    $ingredientsMap = [
        'Cheese Maggi' => [
            'Cheese' => 20.00
        ],
        'Veg Sandwich' => [
            'Bread' => 2.00,
            'Vegetables' => 30.00,
            'Butter' => 10.00,
            'Cheese' => 15.00
        ],
        'Masala Chai' => [
            'Milk' => 100.00
        ],
        'Classic Hot Coffee' => [
            'Milk' => 150.00
        ],
        'Paneer Roll' => [
            'Cheese' => 50.00,
            'Vegetables' => 20.00,
            'Butter' => 10.00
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
    echo "âœ” Menu Item Ingredients mappings seeded.\n";

    // 8. Seed some initial reviews
    $reviews = [
        ['AIML24015', 'Veg Sandwich', 5, 'Absolutely delicious! The cheese was melted perfectly.'],
        ['CS24089', 'Masala Chai', 5, 'Very refreshing, ginger taste is nice.'],
        ['FAC102', 'Cheese Maggi', 5, 'Best cheese Maggi on campus! Extremely rich and cheesy.']
    ];

    // Get user IDs from sub-tables
    $userMap = [];
    $res = $pdo->query("
        SELECT user_id, college_id FROM students
        UNION
        SELECT user_id, college_id FROM teachers
    ")->fetchAll();
    foreach ($res as $row) {
        $userMap[$row['college_id']] = $row['user_id'];
    }

    $stmt = $pdo->prepare("INSERT INTO ratings_reviews (user_id, menu_item_id, rating, review) VALUES (?, ?, ?, ?)");
    foreach ($reviews as $rev) {
        if (isset($userMap[$rev[0]]) && isset($menuMap[$rev[1]])) {
            $stmt->execute([$userMap[$rev[0]], $menuMap[$rev[1]], $rev[2], $rev[3]]);
        }
    }
    echo "âœ” Food Ratings & Reviews seeded.\n";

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
    echo "âœ” Coupons seeded.\n";

    echo "âœ” Database seeding completed successfully.\n";

} catch (PDOException $e) {
    echo "âœ– Seeding failed: " . $e->getMessage() . "\n";
}