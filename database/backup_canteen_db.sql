-- MariaDB dump 10.19  Distrib 10.4.32-MariaDB, for Win64 (AMD64)
--
-- Host: localhost    Database: canteen_db
-- ------------------------------------------------------
-- Server version	10.4.32-MariaDB

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Table structure for table `audit_logs`
--

DROP TABLE IF EXISTS `audit_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `audit_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT NULL,
  `action` varchar(255) NOT NULL,
  `ip_address` varchar(45) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `audit_logs_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=16 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `audit_logs`
--

LOCK TABLES `audit_logs` WRITE;
/*!40000 ALTER TABLE `audit_logs` DISABLE KEYS */;
INSERT INTO `audit_logs` VALUES (1,3,'Failed login: Password mismatch for ID: student123@college.edu','::1','2026-08-07 15:35:08'),(2,1,'Failed login: Password mismatch for ID: ADM001','::1','2026-08-07 15:35:43'),(3,3,'Logged in successfully as: student','::1','2026-08-07 15:38:06'),(4,1,'Failed login: Password mismatch for ID: ADM001','::1','2026-08-07 15:38:12'),(5,1,'Failed login: Password mismatch for ID: ADM001','::1','2026-08-07 15:38:53'),(6,3,'User logged out.','::1','2026-08-07 15:39:10'),(7,1,'Failed login: Password mismatch for ID: ADM001','::1','2026-08-07 15:39:49'),(8,NULL,'Failed login: Identity not found: student','::1','2026-08-07 15:40:13'),(9,3,'Logged in successfully as: student','::1','2026-08-07 15:40:23'),(10,3,'User logged out.','::1','2026-08-07 15:45:01'),(11,3,'Logged in successfully as: student','::1','2026-08-08 10:50:22'),(12,3,'User logged out.','::1','2026-08-08 11:03:16'),(13,3,'Logged in successfully as: student','::1','2026-08-08 11:03:42'),(14,3,'Placed order ID #1 with Token: S001. Pay: upi.','::1','2026-08-08 12:42:26'),(15,3,'Logged in successfully as: student','::1','2026-08-08 13:35:23');
/*!40000 ALTER TABLE `audit_logs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `categories`
--

DROP TABLE IF EXISTS `categories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `categories` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(50) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `categories`
--

LOCK TABLES `categories` WRITE;
/*!40000 ALTER TABLE `categories` DISABLE KEYS */;
INSERT INTO `categories` VALUES (1,'Breakfast','2026-08-07 14:43:12'),(2,'Lunch','2026-08-07 14:43:12'),(3,'Snacks','2026-08-07 14:43:12'),(4,'Beverages','2026-08-07 14:43:12'),(5,'Dessert','2026-08-07 14:43:12'),(6,'Maggi Specials','2026-08-07 14:43:12'),(7,'Crunchy Bites','2026-08-07 14:43:12'),(8,'Hot Beverages','2026-08-07 14:43:12'),(9,'Cold Drinks','2026-08-07 14:43:12'),(10,'Desserts','2026-08-07 14:43:12');
/*!40000 ALTER TABLE `categories` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `coupon_usage`
--

DROP TABLE IF EXISTS `coupon_usage`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `coupon_usage` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `coupon_id` int(11) NOT NULL,
  `used_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `user_coupon_unique` (`user_id`,`coupon_id`),
  KEY `coupon_id` (`coupon_id`),
  CONSTRAINT `coupon_usage_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `coupon_usage_ibfk_2` FOREIGN KEY (`coupon_id`) REFERENCES `coupons` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `coupon_usage`
--

LOCK TABLES `coupon_usage` WRITE;
/*!40000 ALTER TABLE `coupon_usage` DISABLE KEYS */;
/*!40000 ALTER TABLE `coupon_usage` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `coupons`
--

DROP TABLE IF EXISTS `coupons`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `coupons` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `code` varchar(20) NOT NULL,
  `discount_percent` int(11) NOT NULL,
  `expiry_date` date NOT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `coupons`
--

LOCK TABLES `coupons` WRITE;
/*!40000 ALTER TABLE `coupons` DISABLE KEYS */;
INSERT INTO `coupons` VALUES (1,'WELCOME10',10,'2027-12-31',1);
/*!40000 ALTER TABLE `coupons` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `favorites`
--

DROP TABLE IF EXISTS `favorites`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `favorites` (
  `user_id` int(11) NOT NULL,
  `menu_item_id` int(11) NOT NULL,
  PRIMARY KEY (`user_id`,`menu_item_id`),
  KEY `menu_item_id` (`menu_item_id`),
  CONSTRAINT `favorites_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `favorites_ibfk_2` FOREIGN KEY (`menu_item_id`) REFERENCES `menu_items` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `favorites`
--

LOCK TABLES `favorites` WRITE;
/*!40000 ALTER TABLE `favorites` DISABLE KEYS */;
/*!40000 ALTER TABLE `favorites` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `inventory`
--

DROP TABLE IF EXISTS `inventory`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `inventory` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `item_name` varchar(50) NOT NULL,
  `current_stock` decimal(10,2) NOT NULL,
  `unit` varchar(10) NOT NULL DEFAULT 'g',
  `low_stock_limit` decimal(10,2) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `item_name` (`item_name`),
  KEY `item_name_2` (`item_name`)
) ENGINE=InnoDB AUTO_INCREMENT=15 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `inventory`
--

LOCK TABLES `inventory` WRITE;
/*!40000 ALTER TABLE `inventory` DISABLE KEYS */;
INSERT INTO `inventory` VALUES (1,'Bread',100.00,'pcs',20.00,'2026-08-07 14:43:12'),(2,'Rice',10000.00,'g',2000.00,'2026-08-07 14:43:12'),(3,'Vegetables',5000.00,'g',1000.00,'2026-08-07 14:43:12'),(4,'Oil',2000.00,'ml',500.00,'2026-08-07 14:43:12'),(5,'Cheese',1420.00,'g',300.00,'2026-08-07 14:43:12'),(6,'Milk',5000.00,'ml',1000.00,'2026-08-07 14:43:12'),(7,'Butter',1000.00,'g',200.00,'2026-08-07 14:43:12');
/*!40000 ALTER TABLE `inventory` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `login_attempts`
--

DROP TABLE IF EXISTS `login_attempts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `login_attempts` (
  `ip_address` varchar(45) NOT NULL,
  `identity` varchar(100) NOT NULL,
  `attempts` int(11) DEFAULT 1,
  `last_attempt` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`ip_address`,`identity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `login_attempts`
--

LOCK TABLES `login_attempts` WRITE;
/*!40000 ALTER TABLE `login_attempts` DISABLE KEYS */;
/*!40000 ALTER TABLE `login_attempts` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `menu_item_ingredients`
--

DROP TABLE IF EXISTS `menu_item_ingredients`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `menu_item_ingredients` (
  `menu_item_id` int(11) NOT NULL,
  `inventory_id` int(11) NOT NULL,
  `quantity_needed` decimal(10,2) NOT NULL,
  PRIMARY KEY (`menu_item_id`,`inventory_id`),
  KEY `inventory_id` (`inventory_id`),
  CONSTRAINT `menu_item_ingredients_ibfk_1` FOREIGN KEY (`menu_item_id`) REFERENCES `menu_items` (`id`) ON DELETE CASCADE,
  CONSTRAINT `menu_item_ingredients_ibfk_2` FOREIGN KEY (`inventory_id`) REFERENCES `inventory` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `menu_item_ingredients`
--

LOCK TABLES `menu_item_ingredients` WRITE;
/*!40000 ALTER TABLE `menu_item_ingredients` DISABLE KEYS */;
INSERT INTO `menu_item_ingredients` VALUES (1,5,100.00),(1,7,20.00),(2,1,2.00),(2,3,50.00),(2,5,15.00),(2,7,10.00),(3,2,50.00),(3,3,30.00),(4,6,150.00),(6,5,20.00),(10,1,2.00),(10,3,30.00),(10,5,15.00),(10,7,10.00),(11,3,20.00),(11,5,50.00),(11,7,10.00),(13,6,150.00),(14,6,100.00);
/*!40000 ALTER TABLE `menu_item_ingredients` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `menu_items`
--

DROP TABLE IF EXISTS `menu_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `menu_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `category_id` int(11) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `price` decimal(10,2) NOT NULL,
  `prep_time` int(11) NOT NULL,
  `calories` int(11) DEFAULT 0,
  `ingredients` text DEFAULT NULL,
  `allergens` varchar(255) DEFAULT NULL,
  `image_path` varchar(255) DEFAULT 'default_food.jpg',
  `is_veg` tinyint(1) DEFAULT 1,
  `is_available` tinyint(1) DEFAULT 1,
  `daily_limit` int(11) DEFAULT 100,
  `remaining_quantity` int(11) DEFAULT 100,
  `is_high_protein` tinyint(1) DEFAULT 0,
  `is_low_cal` tinyint(1) DEFAULT 0,
  `rating` decimal(3,2) DEFAULT 5.00,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `name` (`name`),
  KEY `is_available` (`is_available`),
  KEY `category_id` (`category_id`),
  CONSTRAINT `menu_items_ibfk_1` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=23 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `menu_items`
--

LOCK TABLES `menu_items` WRITE;
/*!40000 ALTER TABLE `menu_items` DISABLE KEYS */;
INSERT INTO `menu_items` VALUES (1,'Paneer Butter Masala',2,'Rich & creamy paneer cooked in a tomato-butter based gravy.',120.00,15,450,'Paneer, Tomato, Butter, Spices','Dairy','paneer.jpg',1,1,40,40,1,0,4.80,'2026-08-07 14:43:12'),(2,'Veg Grilled Sandwich',3,'Crispy grilled sandwich with stuffed green veggies and cheese.',45.00,8,250,'Bread, Vegetables, Butter, Cheese','Dairy, Gluten','sandwich.jpg',1,1,50,50,0,1,4.50,'2026-08-07 14:43:12'),(3,'Idli Sambhar',1,'Steamed fluffy rice cakes served with hot lentil vegetable stew.',35.00,5,180,'Rice, Lentils, Spices, Vegetables',NULL,'idli.jpg',1,1,60,60,0,1,4.20,'2026-08-07 14:43:12'),(4,'Masala Tea',4,'Spiced milk tea brewed with cardamom, ginger, and cloves.',15.00,5,90,'Milk, Tea Leaves, Ginger, Cardamom','Dairy','tea.jpg',1,1,100,100,0,0,4.70,'2026-08-07 14:43:12'),(5,'Classic Maggi',6,'Your favorite instant noodles cooked to perfection with standard tastemaker.',40.00,10,300,'Noodles, Spices','Gluten','classic_maggi.jpg',1,1,100,99,0,0,4.50,'2026-08-07 14:43:13'),(6,'Cheese Maggi',6,'Classic Maggi loaded with grated cheddar and mozzarella cheese for a rich experience.',50.00,10,400,'Noodles, Cheese, Spices','Gluten, Dairy','cheese_maggi.jpg',1,1,80,76,0,0,5.00,'2026-08-07 14:43:13'),(7,'Veggie Masala Maggi',6,'Instant Maggi noodles cooked with finely chopped onions, tomatoes, and peas.',45.00,10,350,'Noodles, Vegetables, Spices','Gluten','veggie_maggi.jpg',1,1,80,80,0,0,4.70,'2026-08-07 14:43:13'),(8,'Samosa',7,'Crispy triangular pastry stuffed with spicy potato mash, served with chutney.',15.00,5,150,'Potato, Flour, Oil, Spices','Gluten','samosa.jpg',1,1,150,150,0,0,4.60,'2026-08-07 14:43:13'),(9,'French Fries',7,'Golden fried potato sticks, salted and served with tomato ketchup.',50.00,8,280,'Potato, Oil, Salt',NULL,'fries.jpg',1,1,100,100,0,0,4.30,'2026-08-07 14:43:13'),(10,'Veg Sandwich',7,'Crispy grilled sandwich with stuffed green veggies, butter, and cheese.',40.00,8,220,'Bread, Vegetables, Butter, Cheese','Gluten, Dairy','sandwich.jpg',1,1,120,120,0,1,4.40,'2026-08-07 14:43:13'),(11,'Paneer Roll',7,'Soft wrap stuffed with spicy sautéed paneer chunks, onions, and sauces.',60.00,12,380,'Paneer, Flour, Vegetables, Spices','Gluten, Dairy','paneer_roll.jpg',1,1,60,60,1,0,4.80,'2026-08-07 14:43:13'),(12,'Aloo Tikki',7,'Fried spiced potato patties, served crispy with mint and tamarind chutneys.',25.00,6,180,'Potato, Oil, Spices',NULL,'aloo_tikki.jpg',1,1,100,100,0,0,4.20,'2026-08-07 14:43:13'),(13,'Classic Hot Coffee',8,'Hot brewed coffee made with premium beans and steamed milk.',20.00,5,120,'Milk, Coffee Powder, Sugar','Dairy','hot_coffee.jpg',1,1,200,200,0,0,4.50,'2026-08-07 14:43:13'),(14,'Masala Chai',8,'Spiced milk tea brewed with cardamom, ginger, and cloves.',15.00,5,90,'Milk, Tea Leaves, Ginger, Cardamom','Dairy','masala_chai.jpg',1,1,300,300,0,0,4.90,'2026-08-07 14:43:13'),(15,'Hot Chocolate',8,'Creamy steamed milk blended with rich dark chocolate syrup and cocoa powder.',35.00,7,200,'Milk, Chocolate, Cocoa Powder','Dairy','hot_chocolate.jpg',1,1,100,100,0,0,4.70,'2026-08-07 14:43:13'),(16,'Iced Cold Coffee',9,'Rich, creamy blended cold coffee served with vanilla ice cream scoop on top.',40.00,6,250,'Milk, Coffee, Ice Cream, Sugar','Dairy','iced_coffee.jpg',1,1,150,150,0,0,4.80,'2026-08-07 14:43:13'),(17,'Fresh Lime Soda',9,'Refreshing lime drink made with fresh lemon juice, soda, salt, and sugar.',25.00,5,80,'Lemon, Soda, Sugar, Salt',NULL,'lime_soda.jpg',1,1,200,200,0,1,4.40,'2026-08-07 14:43:13'),(18,'Cold Drink',9,'Chilled carbonated soft drinks (Coca-Cola, Sprite, Thums Up).',20.00,2,150,'Soft Drink Can',NULL,'cold_drink.jpg',1,1,250,250,0,0,4.10,'2026-08-07 14:43:13'),(19,'Cold Coffee',9,'Simple blended cold coffee made with milk, sugar, and ice.',35.00,5,220,'Milk, Coffee Powder, Sugar','Dairy','cold_coffee.jpg',1,1,150,150,0,0,4.50,'2026-08-07 14:43:13'),(20,'Chocolate Brownie',10,'Fudgy and rich chocolate brownie, baked fresh and loaded with chocolate chips.',60.00,5,350,'Flour, Cocoa Powder, Sugar, Butter','Gluten, Dairy','brownie.jpg',1,1,50,50,0,0,4.90,'2026-08-07 14:43:13'),(21,'Ice Cream',10,'A single scoop of premium Vanilla, Chocolate, or Strawberry ice cream.',30.00,2,180,'Milk, Cream, Sugar','Dairy','ice_cream.jpg',1,1,100,100,0,0,4.60,'2026-08-07 14:43:13'),(22,'Chocolate Shake',10,'Chilled milk blended with premium chocolate sauce and chocolate ice cream.',50.00,5,300,'Milk, Chocolate Syrup, Ice Cream','Dairy','chocolate_shake.jpg',1,1,80,80,0,0,4.70,'2026-08-07 14:43:13');
/*!40000 ALTER TABLE `menu_items` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `notifications`
--

DROP TABLE IF EXISTS `notifications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `notifications` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT NULL,
  `title` varchar(100) NOT NULL,
  `message` text NOT NULL,
  `type` enum('broadcast','order_status','stock_alert','emergency') DEFAULT 'broadcast',
  `is_read` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  KEY `is_read` (`is_read`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `notifications`
--

LOCK TABLES `notifications` WRITE;
/*!40000 ALTER TABLE `notifications` DISABLE KEYS */;
INSERT INTO `notifications` VALUES (1,NULL,'Welcome to the Canteen!','Students and Teachers can pre-order online, schedule pickup, and track counter queue in real time.','broadcast',0,'2026-08-07 14:43:12'),(2,NULL,'Special Launch Promo!','Use promo code WELCOME10 at checkout to receive an instant 10% discount on any order.','broadcast',0,'2026-08-07 14:43:12'),(3,NULL,'Welcome to the New Canteen Ordering System!','Students and Teachers can now order online, choose pickup slots, and track meals in real time.','broadcast',0,'2026-08-07 14:43:13'),(4,NULL,'Special Coupon Available!','Use code WELCOME10 at checkout to get a 10% discount on your order.','broadcast',0,'2026-08-07 14:43:13');
/*!40000 ALTER TABLE `notifications` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `order_items`
--

DROP TABLE IF EXISTS `order_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `order_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_id` int(11) DEFAULT NULL,
  `menu_item_id` int(11) DEFAULT NULL,
  `quantity` int(11) NOT NULL,
  `price` decimal(10,2) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `order_id` (`order_id`),
  KEY `menu_item_id` (`menu_item_id`),
  CONSTRAINT `order_items_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE,
  CONSTRAINT `order_items_ibfk_2` FOREIGN KEY (`menu_item_id`) REFERENCES `menu_items` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `order_items`
--

LOCK TABLES `order_items` WRITE;
/*!40000 ALTER TABLE `order_items` DISABLE KEYS */;
INSERT INTO `order_items` VALUES (1,1,5,1,40.00),(2,1,6,4,50.00);
/*!40000 ALTER TABLE `order_items` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `orders`
--

DROP TABLE IF EXISTS `orders`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `orders` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `token_number` varchar(10) NOT NULL,
  `pickup_time` datetime NOT NULL,
  `status` enum('placed','accepted','preparing','ready','collected','cancelled') DEFAULT 'placed',
  `total_price` decimal(10,2) NOT NULL,
  `payment_method` enum('cash','upi','card','wallet') NOT NULL,
  `payment_status` enum('pending','completed','refunded') DEFAULT 'pending',
  `queue_priority` int(11) DEFAULT 0,
  `cancellation_reason` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `token_number` (`token_number`),
  KEY `user_id` (`user_id`),
  KEY `status` (`status`),
  KEY `pickup_time` (`pickup_time`),
  KEY `queue_priority` (`queue_priority`),
  CONSTRAINT `orders_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `orders`
--

LOCK TABLES `orders` WRITE;
/*!40000 ALTER TABLE `orders` DISABLE KEYS */;
INSERT INTO `orders` VALUES (1,3,'S001','2026-08-08 15:15:00','placed',252.00,'upi','pending',1,NULL,'2026-08-08 12:42:26','2026-08-08 12:42:26');
/*!40000 ALTER TABLE `orders` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `problems_reported`
--

DROP TABLE IF EXISTS `problems_reported`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `problems_reported` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT NULL,
  `order_id` int(11) DEFAULT NULL,
  `title` varchar(100) NOT NULL,
  `description` text NOT NULL,
  `status` enum('open','resolved') DEFAULT 'open',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  KEY `order_id` (`order_id`),
  CONSTRAINT `problems_reported_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `problems_reported_ibfk_2` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `problems_reported`
--

LOCK TABLES `problems_reported` WRITE;
/*!40000 ALTER TABLE `problems_reported` DISABLE KEYS */;
/*!40000 ALTER TABLE `problems_reported` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `ratings_reviews`
--

DROP TABLE IF EXISTS `ratings_reviews`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `ratings_reviews` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT NULL,
  `menu_item_id` int(11) DEFAULT NULL,
  `rating` int(11) DEFAULT NULL CHECK (`rating` >= 1 and `rating` <= 5),
  `review` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  KEY `menu_item_id` (`menu_item_id`),
  CONSTRAINT `ratings_reviews_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `ratings_reviews_ibfk_2` FOREIGN KEY (`menu_item_id`) REFERENCES `menu_items` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `ratings_reviews`
--

LOCK TABLES `ratings_reviews` WRITE;
/*!40000 ALTER TABLE `ratings_reviews` DISABLE KEYS */;
INSERT INTO `ratings_reviews` VALUES (1,3,10,5,'Absolutely delicious! The cheese was melted perfectly.','2026-08-07 14:43:13'),(2,8,14,5,'Very refreshing, ginger taste is nice.','2026-08-07 14:43:13'),(3,2,6,5,'Best cheese Maggi on campus! Extremely rich and cheesy.','2026-08-07 14:43:13');
/*!40000 ALTER TABLE `ratings_reviews` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `system_settings`
--

DROP TABLE IF EXISTS `system_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `system_settings` (
  `setting_key` varchar(50) NOT NULL,
  `setting_value` varchar(255) NOT NULL,
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `system_settings`
--

LOCK TABLES `system_settings` WRITE;
/*!40000 ALTER TABLE `system_settings` DISABLE KEYS */;
INSERT INTO `system_settings` VALUES ('kitchen_capacity','15'),('max_orders_per_slot','5'),('max_queue_size','30'),('pickup_interval_mins','15'),('teacher_priority_pct','70');
/*!40000 ALTER TABLE `system_settings` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `full_name` varchar(100) NOT NULL,
  `college_id` varchar(50) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role` enum('admin','teacher','student') NOT NULL,
  `department` varchar(100) DEFAULT NULL,
  `phone` varchar(15) NOT NULL,
  `status` enum('active','inactive') DEFAULT 'active',
  `wallet_balance` decimal(10,2) DEFAULT 0.00,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `college_id` (`college_id`),
  UNIQUE KEY `email` (`email`),
  KEY `role` (`role`),
  KEY `status` (`status`),
  KEY `college_id_2` (`college_id`),
  KEY `email_2` (`email`)
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `users`
--

LOCK TABLES `users` WRITE;
/*!40000 ALTER TABLE `users` DISABLE KEYS */;
INSERT INTO `users` VALUES (1,'System Administrator','ADM001','admin@college.edu','$2y$10$kGYcM64JKXrHwEaT.k/Aue0jbDarVtCHo1LmrvYwQGen6vgnh5/K2','admin','IT','9876543210','active',0.00,'2026-08-07 14:43:12','2026-08-07 14:43:12'),(2,'Dr. Amit Sharma','FAC102','teacher@college.edu','$2y$10$5fBa8S45.F4AdVDZ70Oz5.9K9.jWgGztZK7elcBtZnMVA.LddAIJy','teacher','Computer Science','9876543211','active',500.00,'2026-08-07 14:43:12','2026-08-07 14:43:12'),(3,'Rahul Gupta','AIML24015','student123@college.edu','$2y$10$Q14jkiJsyUuwd1IL2MrqouD5xgqVdSoxWaj0D13LPuAgg5lQI9ZCW','student','Artificial Intelligence','9876543221','active',200.00,'2026-08-07 14:43:12','2026-08-07 14:43:13'),(6,'Prof. S. K. Bose','FAC103','teacher2@college.edu','$2y$10$3AGlraOX.uCPUf3DmqgPouYYX6pDryapct28yMN1JE3mzVqJXeDy2','teacher','Electronics','9876543212','active',300.00,'2026-08-07 14:43:12','2026-08-07 14:43:12'),(8,'Priya Patel','CS24089','student2@college.edu','$2y$10$rCvGQwBVCySaC3AgbNM5eeFsVjYK432w5lW4AspoLzIPabmzuOS1C','student','Computer Science','9876543222','active',50.00,'2026-08-07 14:43:13','2026-08-07 14:43:13');
/*!40000 ALTER TABLE `users` ENABLE KEYS */;
UNLOCK TABLES;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-08-09 18:46:30
