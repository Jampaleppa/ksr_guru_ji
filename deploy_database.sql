-- ============================================================
-- KSR GURU JI — Complete Deployment Database Schema
-- Compatible with InfinityFree, cPanel, and MySQL 5.7+ / 8.0+
-- (No CREATE DATABASE / USE statement so it imports cleanly into your assigned database)
-- ============================================================

SET FOREIGN_KEY_CHECKS = 0;
SET NAMES utf8mb4;

-- --------------------------------------------------------
-- Table: users (E-commerce + Patient Portal + Delivery Staff)
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `fullname` varchar(150) DEFAULT NULL,
  `email` varchar(100) NOT NULL UNIQUE,
  `password` varchar(255) NOT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `mobile` varchar(20) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `role` enum('admin','customer','delivery','delivery_boy') NOT NULL DEFAULT 'customer',
  `account_status` enum('PENDING_VERIFICATION','ACTIVE','SUSPENDED','LOCKED') NOT NULL DEFAULT 'ACTIVE',
  `reset_token` varchar(255) DEFAULT NULL,
  `reset_expiry` datetime DEFAULT NULL,
  `verified_at` timestamp NULL DEFAULT NULL,
  `failed_logins` int(11) NOT NULL DEFAULT 0,
  `last_login_at` timestamp NULL DEFAULT NULL,
  `profile_pic` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_email` (`email`),
  KEY `idx_mobile` (`mobile`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------
-- Table: categories (with Kannada names & icons)
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `categories` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `kn_name` varchar(100) NOT NULL,
  `slug` varchar(100) NOT NULL UNIQUE,
  `icon` varchar(50) NOT NULL,
  `description` text DEFAULT NULL,
  `parent_id` int(11) DEFAULT NULL,
  `image` varchar(255) DEFAULT NULL,
  `status` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `fk_category_parent` (`parent_id`),
  CONSTRAINT `fk_category_parent` FOREIGN KEY (`parent_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------
-- Table: main_categories (groupings)
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `main_categories` (
  `id` varchar(50) NOT NULL,
  `name` varchar(100) NOT NULL,
  `kn` varchar(100) NOT NULL,
  `emoji` varchar(10) NOT NULL,
  `sub_ids` text NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------
-- Table: products
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `products` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(200) NOT NULL,
  `kn_name` varchar(200) NOT NULL,
  `slug` varchar(200) NOT NULL UNIQUE,
  `description` text DEFAULT NULL,
  `category_id` int(11) NOT NULL,
  `price` decimal(10,2) NOT NULL,
  `discount` decimal(10,2) DEFAULT 0.00,
  `stock` int(11) NOT NULL DEFAULT 0,
  `unit` varchar(50) DEFAULT NULL,
  `icon` varchar(50) DEFAULT 'fa-box',
  `emoji` varchar(10) DEFAULT '📦',
  `is_featured` tinyint(1) DEFAULT 0,
  `images` text DEFAULT NULL,
  `status` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_product_category` (`category_id`),
  CONSTRAINT `fk_product_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------
-- Table: cart
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `cart` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `quantity` int(11) NOT NULL DEFAULT 1,
  `added_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_cart_item` (`user_id`,`product_id`),
  KEY `fk_cart_user` (`user_id`),
  KEY `fk_cart_product` (`product_id`),
  CONSTRAINT `fk_cart_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_cart_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------
-- Table: orders
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `orders` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_number` varchar(50) NOT NULL UNIQUE,
  `user_id` int(11) DEFAULT NULL,
  `name` varchar(150) DEFAULT NULL,
  `email` varchar(150) DEFAULT NULL,
  `phone` varchar(30) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `city` varchar(100) DEFAULT NULL,
  `state` varchar(100) DEFAULT NULL,
  `pincode` varchar(20) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `total` decimal(10,2) NOT NULL DEFAULT 0.00,
  `total_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `discount` decimal(10,2) DEFAULT 0.00,
  `net_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `delivery_charge` decimal(10,2) DEFAULT 0.00,
  `payment_method` enum('cod','card','upi','bank_transfer') NOT NULL,
  `payment_status` enum('pending','paid','failed','refunded') NOT NULL DEFAULT 'pending',
  `transaction_id` varchar(100) DEFAULT NULL,
  `status` enum('pending','confirmed','processing','shipped','out_for_delivery','delivered','cancelled','returned') NOT NULL DEFAULT 'pending',
  `order_status` enum('pending','confirmed','processed','shipped','out_for_delivery','delivered','cancelled','returned') NOT NULL DEFAULT 'pending',
  `driver_id` int(11) DEFAULT NULL,
  `delivery_boy_id` int(11) DEFAULT NULL,
  `shipping_address` text DEFAULT NULL,
  `billing_address` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `placed_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `delivered_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_order_user` (`user_id`),
  KEY `fk_order_driver` (`driver_id`),
  KEY `fk_order_delivery_boy` (`delivery_boy_id`),
  CONSTRAINT `fk_order_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------
-- Table: order_items
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `order_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `quantity` int(11) NOT NULL,
  `price` decimal(10,2) NOT NULL,
  `total` decimal(10,2) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_order_item_order` (`order_id`),
  KEY `fk_order_item_product` (`product_id`),
  CONSTRAINT `fk_order_item_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_order_item_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------
-- Table: order_timeline
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `order_timeline` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_id` int(11) NOT NULL,
  `status` varchar(50) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_timeline_order` (`order_id`),
  CONSTRAINT `fk_timeline_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------
-- Table: payments (Full lifecycle + COD + Gateway support)
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `payments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `method` enum('cod','card','upi','bank_transfer') NOT NULL,
  `gateway` varchar(50) DEFAULT NULL,
  `gateway_order_id` varchar(100) DEFAULT NULL,
  `gateway_payment_id` varchar(100) DEFAULT NULL,
  `gateway_signature` varchar(255) DEFAULT NULL,
  `gateway_response` text DEFAULT NULL,
  `status` enum(
      'pending','success','failed','refunded',
      'initiated','processing','cancelled','expired',
      'refund_pending','refund_failed',
      'cod_pending','cod_collected','upi_awaiting'
  ) NOT NULL DEFAULT 'pending',
  `failure_code` varchar(100) DEFAULT NULL,
  `failure_reason` text DEFAULT NULL,
  `transaction_id` varchar(100) DEFAULT NULL,
  `webhook_received_at` datetime DEFAULT NULL,
  `confirmed_at` datetime DEFAULT NULL,
  `failed_at` datetime DEFAULT NULL,
  `cancelled_at` datetime DEFAULT NULL,
  `expired_at` datetime DEFAULT NULL,
  `refund_status` varchar(30) DEFAULT NULL,
  `refund_transaction_id` varchar(100) DEFAULT NULL,
  `refunded_at` datetime DEFAULT NULL,
  `collected_amount` decimal(10,2) DEFAULT NULL,
  `collected_by` varchar(100) DEFAULT NULL,
  `collected_at` datetime DEFAULT NULL,
  `collection_reference` varchar(100) DEFAULT NULL,
  `paid_at` timestamp NULL DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_payment_order` (`order_id`),
  KEY `fk_payment_user` (`user_id`),
  CONSTRAINT `fk_payment_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_payment_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------
-- Table: payment_events
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `payment_events` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `payment_id` bigint(20) unsigned DEFAULT NULL,
  `order_id` bigint(20) unsigned NOT NULL,
  `event_type` varchar(100) NOT NULL,
  `old_status` varchar(30) DEFAULT NULL,
  `new_status` varchar(30) DEFAULT NULL,
  `gateway_event_id` varchar(150) DEFAULT NULL,
  `gateway_payment_id` varchar(150) DEFAULT NULL,
  `payload` longtext DEFAULT NULL,
  `source` varchar(30) NOT NULL DEFAULT 'system',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_payment_id` (`payment_id`),
  KEY `idx_order_id` (`order_id`),
  KEY `idx_event_type` (`event_type`),
  KEY `idx_gateway_event_id` (`gateway_event_id`),
  KEY `idx_gateway_payment_id` (`gateway_payment_id`),
  KEY `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------
-- Table: refunds
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `refunds` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `order_id` bigint(20) unsigned NOT NULL,
  `payment_id` bigint(20) unsigned DEFAULT NULL,
  `refund_id` varchar(100) DEFAULT NULL,
  `amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `status` enum('pending','processed','failed') NOT NULL DEFAULT 'pending',
  `reason` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_refund_order` (`order_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------
-- Table: delivery_boys
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `delivery_boys` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL UNIQUE,
  `vehicle_type` varchar(50) DEFAULT NULL,
  `license_number` varchar(50) DEFAULT NULL,
  `availability` tinyint(1) NOT NULL DEFAULT 1,
  `rating` decimal(3,2) DEFAULT 0.00,
  `total_deliveries` int(11) DEFAULT 0,
  `earnings` decimal(10,2) DEFAULT 0.00,
  PRIMARY KEY (`id`),
  KEY `fk_delivery_boy_user` (`user_id`),
  CONSTRAINT `fk_delivery_boy_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------
-- Table: coupons
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `coupons` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `code` varchar(50) NOT NULL UNIQUE,
  `discount_type` enum('percentage','fixed') NOT NULL,
  `discount_value` decimal(10,2) NOT NULL,
  `min_order` decimal(10,2) DEFAULT 0.00,
  `max_discount` decimal(10,2) DEFAULT NULL,
  `expiry_date` date NOT NULL,
  `usage_limit` int(11) DEFAULT NULL,
  `used_count` int(11) NOT NULL DEFAULT 0,
  `status` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------
-- Table: banners
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `banners` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(100) NOT NULL,
  `image` varchar(255) NOT NULL,
  `link` varchar(255) DEFAULT NULL,
  `position` enum('home','category','product') DEFAULT 'home',
  `status` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------
-- Table: notifications
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `notifications` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `title` varchar(200) NOT NULL,
  `message` text NOT NULL,
  `type` enum('order','promo','system','delivery') NOT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_notification_user` (`user_id`),
  CONSTRAINT `fk_notification_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------
-- Table: audit_logs & View
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `audit_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT NULL,
  `action` varchar(100) NOT NULL,
  `target_table` varchar(100) DEFAULT NULL,
  `record_id` int(11) DEFAULT NULL,
  `details` text DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_audit_user` (`user_id`),
  KEY `idx_audit_action` (`action`),
  KEY `idx_audit_created_at` (`created_at`),
  CONSTRAINT `fk_audit_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE OR REPLACE VIEW `audit_log` AS SELECT * FROM `audit_logs`;

-- --------------------------------------------------------
-- Table: settings
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `settings` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `key` varchar(100) NOT NULL UNIQUE,
  `value` text DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------
-- Patient Portal Tables
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `patients` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `patient_name` varchar(150) NOT NULL,
  `date_of_birth` date DEFAULT NULL,
  `gender` enum('Male','Female','Other') DEFAULT 'Male',
  `blood_group` varchar(5) DEFAULT NULL,
  `mobile_number` varchar(20) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `emergency_contact` varchar(150) DEFAULT NULL,
  `medical_history` text DEFAULT NULL,
  `allergies` text DEFAULT NULL,
  `current_medications` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_patient_user` (`user_id`),
  KEY `idx_patient_mobile` (`mobile_number`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `patient_otps` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `channel` enum('whatsapp','sms','email') NOT NULL DEFAULT 'whatsapp',
  `destination` varchar(120) NOT NULL,
  `code_hash` varchar(255) NOT NULL,
  `purpose` enum('registration','login','reset_password','change_mobile') NOT NULL DEFAULT 'registration',
  `attempts` int(11) NOT NULL DEFAULT 0,
  `is_used` tinyint(1) NOT NULL DEFAULT 0,
  `expires_at` datetime NOT NULL,
  `verified_at` datetime NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_otp_user` (`user_id`),
  KEY `idx_otp_expires` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `patient_remember_tokens` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `selector` varchar(64) NOT NULL,
  `validator_hash` varchar(255) NOT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `last_used_at` datetime NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_remember_selector` (`selector`),
  KEY `idx_remember_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `patient_login_attempts` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `identifier` varchar(120) NOT NULL,
  `ip_address` varchar(45) NOT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `attempt_type` enum('password','otp') NOT NULL DEFAULT 'password',
  `was_successful` tinyint(1) NOT NULL DEFAULT 0,
  `attempted_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_attempt_lookup` (`identifier`, `attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `patient_captcha` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `token` varchar(64) NOT NULL,
  `answer_hash` varchar(255) NOT NULL,
  `expires_at` datetime NOT NULL,
  `consumed` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_captcha_token` (`token`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------
-- Table: product_suggestions
-- Stores customer requests for missing products across all 36+ categories.
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `product_suggestions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `request_id` varchar(50) NOT NULL UNIQUE,
  `user_id` int(11) DEFAULT NULL,
  `product_name` varchar(255) NOT NULL,
  `category_id` int(11) DEFAULT NULL,
  `category_name` varchar(100) DEFAULT NULL,
  `details` text DEFAULT NULL,
  `preferred_price` decimal(10,2) DEFAULT NULL,
  `customer_name` varchar(150) DEFAULT NULL,
  `customer_phone` varchar(30) NOT NULL,
  `customer_email` varchar(150) DEFAULT NULL,
  `status` enum('pending','under_review','approved','sourced','added_to_catalog','rejected','cancelled') NOT NULL DEFAULT 'pending',
  `admin_notes` text DEFAULT NULL,
  `reviewed_by` int(11) DEFAULT NULL,
  `reviewed_at` timestamp NULL DEFAULT NULL,
  `assigned_delivery_id` int(11) DEFAULT NULL,
  `supplier_info` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_sugg_status` (`status`),
  KEY `idx_sugg_phone` (`customer_phone`),
  KEY `idx_sugg_category` (`category_id`),
  KEY `idx_sugg_delivery` (`assigned_delivery_id`),
  CONSTRAINT `fk_sugg_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_sugg_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------
-- Performance Indexes
-- --------------------------------------------------------
CREATE INDEX IF NOT EXISTS idx_orders_user_status ON orders(user_id, order_status);
CREATE INDEX IF NOT EXISTS idx_orders_delivery_boy ON orders(delivery_boy_id);
CREATE INDEX IF NOT EXISTS idx_products_category_status ON products(category_id, status);
CREATE INDEX IF NOT EXISTS idx_cart_user ON cart(user_id);
CREATE INDEX IF NOT EXISTS idx_notifications_user_read ON notifications(user_id, is_read);

-- ========================================================
-- SEED DATA
-- ========================================================

-- Default Admin User (Password: admin123)
INSERT INTO `users` (`name`, `email`, `password`, `phone`, `mobile`, `role`, `account_status`)
VALUES ('Admin', 'admin@ksrguruji.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', '9876543210', '9876543210', 'admin', 'ACTIVE')
ON DUPLICATE KEY UPDATE `role` = 'admin';

-- Categories
INSERT IGNORE INTO `categories` (`id`, `name`, `kn_name`, `slug`, `icon`, `status`) VALUES
(1, 'Air Freshener', 'ಏರ್ ಫ್ರೆಶ್ನರ್', 'air-freshner', 'fa-wind', 1),
(2, 'Bakery', 'ಬೇಕರಿ', 'bakery', 'fa-bread-slice', 1),
(3, 'Bath & Body', 'ಸ್ನಾನ ಮತ್ತು ದೇಹ', 'bath-body', 'fa-bath', 1),
(4, 'Cleaning Supplies', 'ಶುಚಿಗೊಳಿಸುವ ಸರಬರಾಜು', 'cleaning', 'fa-soap', 1),
(5, 'Cold Drinks', 'ಪಾನೀಯಗಳು', 'cold-drinks', 'fa-mug-hot', 1),
(6, 'Cooking Oil', 'ಅಡುಗೆ ಎಣ್ಣೆ', 'cooking-oil', 'fa-oil-can', 1),
(7, 'Dairy', 'ಡೈರಿ', 'dairy', 'fa-cheese', 1),
(8, 'Dishwash', 'ಡಿಶ್ವಾಶ್', 'dishwash', 'fa-hand-sparkles', 1),
(9, 'Dry Fruits', 'ಒಣ ಹಣ್ಣುಗಳು', 'dry-fruits', 'fa-seedling', 1),
(10, 'Grains & Cereals', 'ಧಾನ್ಯಗಳು', 'grains', 'fa-wheat-alt', 1),
(11, 'Hair Care', 'ಹೇರ್ ಕೇರ್', 'hair-care', 'fa-user-tie', 1),
(12, 'Health & Pharmacy', 'ಆರೋಗ್ಯ ಮತ್ತು ಔಷಧ', 'health-pharmacy', 'fa-capsules', 1),
(13, 'Home Care', 'ಮನೆ ಆರೈಕೆ', 'home-care', 'fa-home', 1),
(14, 'Kitchenware', 'ಅಡುಗೆ ಸಾಮಾನು', 'kitchen', 'fa-utensils', 1),
(15, 'Laundry', 'ಲಾಂಡ್ರಿ', 'laundry', 'fa-jug-detergent', 1),
(16, 'Paper Products', 'ಪೇಪರ್ ಉತ್ಪನ್ನಗಳು', 'paper-products', 'fa-toilet-paper', 1),
(17, 'Personal Care', 'ವೈಯಕ್ತಿಕ ಆರೈಕೆ', 'personal-care', 'fa-hand-holding-heart', 1),
(18, 'Pet Supplies', 'ಪಿಇಟಿ ಸರಬರಾಜು', 'pet-supplies', 'fa-dog', 1),
(19, 'Pickles', 'ಉಪ್ಪಿನಕಾಯಿ', 'pickles', 'fa-jar', 1),
(20, 'Plastic Household', 'ಪ್ಲಾಸ್ಟಿಕ್ ಗೃಹೋಪಯೋಗಿ', 'plastic-household', 'fa-cube', 1),
(21, 'Pooja Items', 'ಪೂಜಾ ಸಾಮಗ್ರಿಗಳು', 'pooja', 'fa-pray', 1),
(22, 'Ready to Eat', 'ಸಿದ್ಧ ಊಟ', 'ready-to-eat', 'fa-utensil-spoon', 1),
(23, 'Seasonal Items', 'ಋತುಮಾನದ ವಸ್ತುಗಳು', 'seasonal', 'fa-calendar-alt', 1),
(24, 'Snacks', 'ತಿಂಡಿಗಳು', 'snacks', 'fa-cookie', 1),
(25, 'Spices', 'ಮಸಾಲೆಗಳು', 'spices', 'fa-mortar-pestle', 1),
(26, 'Stationery', 'ಸ್ಟೇಷನರಿ', 'stationery', 'fa-pen', 1),
(27, 'Vegetables & Fruits', 'ಹಣ್ಣುಗಳು ಮತ್ತು ತರಕಾರಿಗಳು', 'vegetables-fruits', 'fa-carrot', 1);

-- Main Categories Groupings
INSERT IGNORE INTO `main_categories` (`id`, `name`, `kn`, `emoji`, `sub_ids`) VALUES
('fruits-veg', 'Fruits & Vegetables', 'ಹಣ್ಣುಗಳು ಮತ್ತು ತರಕಾರಿಗಳು', '🍎', 'vegetables-fruits,seasonal'),
('grains-pulses', 'Grains, Pulses & Staples', 'ಧಾನ್ಯಗಳು, ಬೇಳೆಗಳು ಮತ್ತು ಸ್ಟೇಪಲ್ಸ್', '🌾', 'grains,ready-to-eat'),
('spices-oils', 'Spices, Oils & Essentials', 'ಮಸಾಲೆಗಳು, ಎಣ್ಣೆ ಮತ್ತು ಅಗತ್ಯಗಳು', '🧂', 'spices,cooking-oil,pickles'),
('dairy-bakery', 'Dairy & Bakery', 'ಡೈರಿ ಮತ್ತು ಬೇಕರಿ', '🥛', 'dairy,bakery'),
('snacks-beverages', 'Snacks & Beverages', 'ತಿಂಡಿಗಳು ಮತ್ತು ಪಾನೀಯಗಳು', '🍪', 'snacks,cold-drinks,dry-fruits'),
('personal-beauty', 'Personal Care & Beauty', 'ವೈಯಕ್ತಿಕ ಆರೈಕೆ ಮತ್ತು ಸೌಂದರ್ಯ', '🧴', 'bath-body,hair-care,personal-care'),
('health-baby', 'Baby & Health Care', 'ಬೇಬಿ ಮತ್ತು ಆರೋಗ್ಯ ಆರೈಕೆ', '👶', 'health-pharmacy'),
('home-cleaning', 'Home Cleaning & Laundry', 'ಮನೆ ಶುಚಿಗೊಳಿಸುವಿಕೆ ಮತ್ತು ಲಾಂಡ್ರಿ', '🧹', 'cleaning,dishwash,laundry,air-freshner'),
('household-kitchen', 'Household & Kitchen', 'ಗೃಹೋಪಯೋಗಿ ಮತ್ತು ಅಡುಗೆಮನೆ', '🏠', 'kitchen,plastic-household,paper-products'),
('pet-supplies', 'Pet Supplies', 'ಪಿಇಟಿ ಸರಬರಾಜು', '🐕', 'pet-supplies'),
('pooja', 'Pooja & Religious Items', 'ಪೂಜಾ ಮತ್ತು ಧಾರ್ಮಿಕ ವಸ್ತುಗಳು', '🪔', 'pooja'),
('office-school', 'Office & School', 'ಕಚೇರಿ ಮತ್ತು ಶಾಲೆ', '✏️', 'stationery');

-- Default Site Settings
INSERT IGNORE INTO `settings` (`key`, `value`) VALUES
('site_name', 'KSR GURU JI'),
('site_email', 'info@ksrguruji.com'),
('delivery_charge', '15.00'),
('currency', '₹'),
('tax_percent', '5.00');

SET FOREIGN_KEY_CHECKS = 1;

-- ========================================================
-- B2B 10K-SHOP MARKETPLACE & OWNER DIGEST SCHEMA (ADDITIVE)
-- Compatible with MySQL 5.7+, MySQL 8.0+, MariaDB, and TiDB
-- ========================================================

SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE IF NOT EXISTS `b2b_customers` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `business_name` varchar(150) NOT NULL,
  `shop_slug` varchar(160) DEFAULT NULL,
  `shop_category` varchar(100) DEFAULT NULL,
  `shop_type` varchar(60) DEFAULT NULL,
  `owner_name` varchar(120) DEFAULT NULL,
  `gst_number` varchar(20) DEFAULT NULL,
  `pan_number` varchar(20) DEFAULT NULL,
  `fssai_number` varchar(30) DEFAULT NULL,
  `contact_name` varchar(100) NOT NULL,
  `phone` varchar(15) NOT NULL,
  `whatsapp_number` varchar(20) DEFAULT NULL,
  `secondary_phone` varchar(20) DEFAULT NULL,
  `email` varchar(150) DEFAULT NULL,
  `address` text NOT NULL,
  `city` varchar(80) NOT NULL,
  `state` varchar(80) NOT NULL DEFAULT 'Karnataka',
  `pincode` varchar(10) NOT NULL,
  `shop_description` text DEFAULT NULL,
  `opening_hours` varchar(120) DEFAULT NULL,
  `delivery_radius_km` decimal(6,2) DEFAULT 10.00,
  `min_order_amount` decimal(10,2) DEFAULT 0.00,
  `shop_logo` varchar(255) DEFAULT NULL,
  `shop_banner` varchar(255) DEFAULT NULL,
  `bank_account_holder` varchar(120) DEFAULT NULL,
  `bank_account_number` varchar(40) DEFAULT NULL,
  `bank_ifsc` varchar(20) DEFAULT NULL,
  `bank_name` varchar(120) DEFAULT NULL,
  `upi_id` varchar(120) DEFAULT NULL,
  `approved` tinyint(1) NOT NULL DEFAULT 0,
  `kyc_status` varchar(30) NOT NULL DEFAULT 'draft',
  `rejection_reason` text DEFAULT NULL,
  `approved_at` datetime DEFAULT NULL,
  `whatsapp_opt_in` tinyint(1) NOT NULL DEFAULT 1,
  `notify_daily` tinyint(1) NOT NULL DEFAULT 1,
  `notify_weekly` tinyint(1) NOT NULL DEFAULT 1,
  `notify_monthly` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_b2b_cust_app_kyc_id` (`approved`, `kyc_status`, `id`),
  KEY `idx_b2b_cust_kyc_app_id` (`kyc_status`, `approved`, `id`),
  KEY `idx_b2b_cust_user` (`user_id`),
  KEY `idx_b2b_cust_cat_app` (`shop_category`, `approved`),
  KEY `idx_b2b_cust_city_app` (`city`, `approved`),
  KEY `idx_b2b_cust_pin_app` (`pincode`, `approved`),
  KEY `idx_b2b_cust_slug` (`shop_slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `b2b_orders` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `b2b_customer_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `order_number` varchar(30) NOT NULL,
  `status` varchar(30) NOT NULL DEFAULT 'pending',
  `subtotal` decimal(12,2) NOT NULL DEFAULT 0.00,
  `delivery_charge` decimal(10,2) NOT NULL DEFAULT 0.00,
  `total` decimal(12,2) NOT NULL DEFAULT 0.00,
  `notes` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_b2b_order_number` (`order_number`),
  KEY `idx_b2b_ord_cust_created` (`b2b_customer_id`, `created_at`),
  KEY `idx_b2b_ord_user` (`user_id`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `b2b_order_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_id` int(11) NOT NULL,
  `product_id` int(11) DEFAULT NULL,
  `b2b_shop_product_id` int(11) DEFAULT NULL,
  `b2b_customer_id` int(11) DEFAULT NULL,
  `seller_shop_id` int(11) DEFAULT NULL,
  `product_name` varchar(200) NOT NULL,
  `unit_price` decimal(10,2) NOT NULL,
  `qty` int(11) NOT NULL,
  `total` decimal(12,2) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_b2b_oi_order` (`order_id`),
  KEY `idx_b2b_oi_cust_order` (`b2b_customer_id`, `order_id`),
  KEY `idx_boi_seller_shop` (`seller_shop_id`, `order_id`),
  KEY `idx_boi_shop_prod` (`b2b_shop_product_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `b2b_price_tiers` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `product_id` int(11) NOT NULL,
  `min_qty` int(11) NOT NULL DEFAULT 1,
  `price` decimal(10,2) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_b2b_pt_prod_qty` (`product_id`, `min_qty`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `b2b_shop_products` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `b2b_customer_id` int(11) NOT NULL,
  `catalogue_product_id` int(11) DEFAULT NULL,
  `product_name` varchar(200) NOT NULL,
  `slug` varchar(220) DEFAULT NULL,
  `sku` varchar(80) DEFAULT NULL,
  `barcode` varchar(80) DEFAULT NULL,
  `brand` varchar(120) DEFAULT NULL,
  `category` varchar(100) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `unit` varchar(40) NOT NULL DEFAULT 'unit',
  `selling_price` decimal(12,2) NOT NULL DEFAULT 0.00,
  `mrp` decimal(12,2) DEFAULT 0.00,
  `wholesale_min_qty` int(11) NOT NULL DEFAULT 1,
  `wholesale_price` decimal(12,2) DEFAULT 0.00,
  `stock` int(11) NOT NULL DEFAULT 0,
  `low_stock_threshold` int(11) NOT NULL DEFAULT 5,
  `image_path` varchar(255) DEFAULT NULL,
  `listing_tag` varchar(30) NOT NULL DEFAULT 'standard',
  `is_unique` tinyint(1) NOT NULL DEFAULT 0,
  `is_best_seller` tinyint(1) NOT NULL DEFAULT 0,
  `sales_count` int(11) NOT NULL DEFAULT 0,
  `views_count` int(11) NOT NULL DEFAULT 0,
  `approval_status` varchar(30) NOT NULL DEFAULT 'pending',
  `rejection_reason` text DEFAULT NULL,
  `status` varchar(30) NOT NULL DEFAULT 'active',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_b2b_sp_shop_app_stat_id` (`b2b_customer_id`, `approval_status`, `status`, `id`),
  KEY `idx_b2b_sp_unique_app_stat_id` (`is_unique`, `approval_status`, `status`, `id`),
  KEY `idx_b2b_sp_best_sales_app` (`is_best_seller`, `sales_count`, `approval_status`),
  KEY `idx_b2b_sp_cat_app_stat` (`category`, `approval_status`, `status`),
  KEY `idx_b2b_sp_shop_sku` (`b2b_customer_id`, `sku`),
  KEY `idx_b2b_sp_barcode` (`barcode`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `b2b_import_jobs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `b2b_customer_id` int(11) NOT NULL,
  `filename` varchar(255) NOT NULL,
  `total_rows` int(11) NOT NULL DEFAULT 0,
  `imported_rows` int(11) NOT NULL DEFAULT 0,
  `updated_rows` int(11) NOT NULL DEFAULT 0,
  `failed_rows` int(11) NOT NULL DEFAULT 0,
  `error_summary` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_b2b_imp_shop_id` (`b2b_customer_id`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `b2b_owner_notification_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `b2b_customer_id` int(11) NOT NULL,
  `period_type` varchar(20) NOT NULL,
  `period_key` varchar(20) NOT NULL,
  `channel` varchar(40) NOT NULL DEFAULT 'whatsapp',
  `recipient_phone` varchar(30) DEFAULT NULL,
  `message_text` text DEFAULT NULL,
  `metrics_json` text DEFAULT NULL,
  `delivery_status` varchar(30) NOT NULL DEFAULT 'pending',
  `provider_driver` varchar(60) DEFAULT NULL,
  `error_message` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `sent_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_b2b_notif_period` (`b2b_customer_id`, `period_type`, `period_key`, `channel`),
  KEY `idx_b2b_notif_status` (`delivery_status`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Idempotent additive columns for existing b2b_customers & b2b_order_items tables
SET @b2b_ddl = IF((SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'b2b_customers' AND COLUMN_NAME = 'shop_slug') = 0, 'ALTER TABLE `b2b_customers` ADD COLUMN `shop_slug` varchar(160) NULL DEFAULT NULL', 'SELECT 1');
PREPARE ksr_b2b_stmt FROM @b2b_ddl; EXECUTE ksr_b2b_stmt; DEALLOCATE PREPARE ksr_b2b_stmt;

SET @b2b_ddl = IF((SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'b2b_customers' AND COLUMN_NAME = 'shop_category') = 0, 'ALTER TABLE `b2b_customers` ADD COLUMN `shop_category` varchar(100) NULL DEFAULT NULL', 'SELECT 1');
PREPARE ksr_b2b_stmt FROM @b2b_ddl; EXECUTE ksr_b2b_stmt; DEALLOCATE PREPARE ksr_b2b_stmt;

SET @b2b_ddl = IF((SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'b2b_customers' AND COLUMN_NAME = 'shop_type') = 0, 'ALTER TABLE `b2b_customers` ADD COLUMN `shop_type` varchar(60) NULL DEFAULT NULL', 'SELECT 1');
PREPARE ksr_b2b_stmt FROM @b2b_ddl; EXECUTE ksr_b2b_stmt; DEALLOCATE PREPARE ksr_b2b_stmt;

SET @b2b_ddl = IF((SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'b2b_customers' AND COLUMN_NAME = 'owner_name') = 0, 'ALTER TABLE `b2b_customers` ADD COLUMN `owner_name` varchar(120) NULL DEFAULT NULL', 'SELECT 1');
PREPARE ksr_b2b_stmt FROM @b2b_ddl; EXECUTE ksr_b2b_stmt; DEALLOCATE PREPARE ksr_b2b_stmt;

SET @b2b_ddl = IF((SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'b2b_customers' AND COLUMN_NAME = 'whatsapp_number') = 0, 'ALTER TABLE `b2b_customers` ADD COLUMN `whatsapp_number` varchar(20) NULL DEFAULT NULL', 'SELECT 1');
PREPARE ksr_b2b_stmt FROM @b2b_ddl; EXECUTE ksr_b2b_stmt; DEALLOCATE PREPARE ksr_b2b_stmt;

SET @b2b_ddl = IF((SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'b2b_customers' AND COLUMN_NAME = 'secondary_phone') = 0, 'ALTER TABLE `b2b_customers` ADD COLUMN `secondary_phone` varchar(20) NULL DEFAULT NULL', 'SELECT 1');
PREPARE ksr_b2b_stmt FROM @b2b_ddl; EXECUTE ksr_b2b_stmt; DEALLOCATE PREPARE ksr_b2b_stmt;

SET @b2b_ddl = IF((SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'b2b_customers' AND COLUMN_NAME = 'pan_number') = 0, 'ALTER TABLE `b2b_customers` ADD COLUMN `pan_number` varchar(20) NULL DEFAULT NULL', 'SELECT 1');
PREPARE ksr_b2b_stmt FROM @b2b_ddl; EXECUTE ksr_b2b_stmt; DEALLOCATE PREPARE ksr_b2b_stmt;

SET @b2b_ddl = IF((SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'b2b_customers' AND COLUMN_NAME = 'fssai_number') = 0, 'ALTER TABLE `b2b_customers` ADD COLUMN `fssai_number` varchar(30) NULL DEFAULT NULL', 'SELECT 1');
PREPARE ksr_b2b_stmt FROM @b2b_ddl; EXECUTE ksr_b2b_stmt; DEALLOCATE PREPARE ksr_b2b_stmt;

SET @b2b_ddl = IF((SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'b2b_customers' AND COLUMN_NAME = 'shop_description') = 0, 'ALTER TABLE `b2b_customers` ADD COLUMN `shop_description` text NULL', 'SELECT 1');
PREPARE ksr_b2b_stmt FROM @b2b_ddl; EXECUTE ksr_b2b_stmt; DEALLOCATE PREPARE ksr_b2b_stmt;

SET @b2b_ddl = IF((SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'b2b_customers' AND COLUMN_NAME = 'opening_hours') = 0, 'ALTER TABLE `b2b_customers` ADD COLUMN `opening_hours` varchar(120) NULL DEFAULT NULL', 'SELECT 1');
PREPARE ksr_b2b_stmt FROM @b2b_ddl; EXECUTE ksr_b2b_stmt; DEALLOCATE PREPARE ksr_b2b_stmt;

SET @b2b_ddl = IF((SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'b2b_customers' AND COLUMN_NAME = 'delivery_radius_km') = 0, 'ALTER TABLE `b2b_customers` ADD COLUMN `delivery_radius_km` decimal(6,2) NULL DEFAULT 10.00', 'SELECT 1');
PREPARE ksr_b2b_stmt FROM @b2b_ddl; EXECUTE ksr_b2b_stmt; DEALLOCATE PREPARE ksr_b2b_stmt;

SET @b2b_ddl = IF((SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'b2b_customers' AND COLUMN_NAME = 'min_order_amount') = 0, 'ALTER TABLE `b2b_customers` ADD COLUMN `min_order_amount` decimal(10,2) NULL DEFAULT 0.00', 'SELECT 1');
PREPARE ksr_b2b_stmt FROM @b2b_ddl; EXECUTE ksr_b2b_stmt; DEALLOCATE PREPARE ksr_b2b_stmt;

SET @b2b_ddl = IF((SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'b2b_customers' AND COLUMN_NAME = 'shop_logo') = 0, 'ALTER TABLE `b2b_customers` ADD COLUMN `shop_logo` varchar(255) NULL DEFAULT NULL', 'SELECT 1');
PREPARE ksr_b2b_stmt FROM @b2b_ddl; EXECUTE ksr_b2b_stmt; DEALLOCATE PREPARE ksr_b2b_stmt;

SET @b2b_ddl = IF((SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'b2b_customers' AND COLUMN_NAME = 'shop_banner') = 0, 'ALTER TABLE `b2b_customers` ADD COLUMN `shop_banner` varchar(255) NULL DEFAULT NULL', 'SELECT 1');
PREPARE ksr_b2b_stmt FROM @b2b_ddl; EXECUTE ksr_b2b_stmt; DEALLOCATE PREPARE ksr_b2b_stmt;

SET @b2b_ddl = IF((SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'b2b_customers' AND COLUMN_NAME = 'bank_account_holder') = 0, 'ALTER TABLE `b2b_customers` ADD COLUMN `bank_account_holder` varchar(120) NULL DEFAULT NULL', 'SELECT 1');
PREPARE ksr_b2b_stmt FROM @b2b_ddl; EXECUTE ksr_b2b_stmt; DEALLOCATE PREPARE ksr_b2b_stmt;

SET @b2b_ddl = IF((SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'b2b_customers' AND COLUMN_NAME = 'bank_account_number') = 0, 'ALTER TABLE `b2b_customers` ADD COLUMN `bank_account_number` varchar(40) NULL DEFAULT NULL', 'SELECT 1');
PREPARE ksr_b2b_stmt FROM @b2b_ddl; EXECUTE ksr_b2b_stmt; DEALLOCATE PREPARE ksr_b2b_stmt;

SET @b2b_ddl = IF((SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'b2b_customers' AND COLUMN_NAME = 'bank_ifsc') = 0, 'ALTER TABLE `b2b_customers` ADD COLUMN `bank_ifsc` varchar(20) NULL DEFAULT NULL', 'SELECT 1');
PREPARE ksr_b2b_stmt FROM @b2b_ddl; EXECUTE ksr_b2b_stmt; DEALLOCATE PREPARE ksr_b2b_stmt;

SET @b2b_ddl = IF((SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'b2b_customers' AND COLUMN_NAME = 'bank_name') = 0, 'ALTER TABLE `b2b_customers` ADD COLUMN `bank_name` varchar(120) NULL DEFAULT NULL', 'SELECT 1');
PREPARE ksr_b2b_stmt FROM @b2b_ddl; EXECUTE ksr_b2b_stmt; DEALLOCATE PREPARE ksr_b2b_stmt;

SET @b2b_ddl = IF((SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'b2b_customers' AND COLUMN_NAME = 'upi_id') = 0, 'ALTER TABLE `b2b_customers` ADD COLUMN `upi_id` varchar(120) NULL DEFAULT NULL', 'SELECT 1');
PREPARE ksr_b2b_stmt FROM @b2b_ddl; EXECUTE ksr_b2b_stmt; DEALLOCATE PREPARE ksr_b2b_stmt;

SET @b2b_ddl = IF((SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'b2b_customers' AND COLUMN_NAME = 'kyc_status') = 0, 'ALTER TABLE `b2b_customers` ADD COLUMN `kyc_status` varchar(30) NOT NULL DEFAULT ''draft''', 'SELECT 1');
PREPARE ksr_b2b_stmt FROM @b2b_ddl; EXECUTE ksr_b2b_stmt; DEALLOCATE PREPARE ksr_b2b_stmt;

SET @b2b_ddl = IF((SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'b2b_customers' AND COLUMN_NAME = 'rejection_reason') = 0, 'ALTER TABLE `b2b_customers` ADD COLUMN `rejection_reason` text NULL', 'SELECT 1');
PREPARE ksr_b2b_stmt FROM @b2b_ddl; EXECUTE ksr_b2b_stmt; DEALLOCATE PREPARE ksr_b2b_stmt;

SET @b2b_ddl = IF((SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'b2b_customers' AND COLUMN_NAME = 'approved_at') = 0, 'ALTER TABLE `b2b_customers` ADD COLUMN `approved_at` datetime NULL DEFAULT NULL', 'SELECT 1');
PREPARE ksr_b2b_stmt FROM @b2b_ddl; EXECUTE ksr_b2b_stmt; DEALLOCATE PREPARE ksr_b2b_stmt;

SET @b2b_ddl = IF((SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'b2b_customers' AND COLUMN_NAME = 'whatsapp_opt_in') = 0, 'ALTER TABLE `b2b_customers` ADD COLUMN `whatsapp_opt_in` tinyint(1) NOT NULL DEFAULT 1', 'SELECT 1');
PREPARE ksr_b2b_stmt FROM @b2b_ddl; EXECUTE ksr_b2b_stmt; DEALLOCATE PREPARE ksr_b2b_stmt;

SET @b2b_ddl = IF((SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'b2b_customers' AND COLUMN_NAME = 'notify_daily') = 0, 'ALTER TABLE `b2b_customers` ADD COLUMN `notify_daily` tinyint(1) NOT NULL DEFAULT 1', 'SELECT 1');
PREPARE ksr_b2b_stmt FROM @b2b_ddl; EXECUTE ksr_b2b_stmt; DEALLOCATE PREPARE ksr_b2b_stmt;

SET @b2b_ddl = IF((SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'b2b_customers' AND COLUMN_NAME = 'notify_weekly') = 0, 'ALTER TABLE `b2b_customers` ADD COLUMN `notify_weekly` tinyint(1) NOT NULL DEFAULT 1', 'SELECT 1');
PREPARE ksr_b2b_stmt FROM @b2b_ddl; EXECUTE ksr_b2b_stmt; DEALLOCATE PREPARE ksr_b2b_stmt;

SET @b2b_ddl = IF((SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'b2b_customers' AND COLUMN_NAME = 'notify_monthly') = 0, 'ALTER TABLE `b2b_customers` ADD COLUMN `notify_monthly` tinyint(1) NOT NULL DEFAULT 1', 'SELECT 1');
PREPARE ksr_b2b_stmt FROM @b2b_ddl; EXECUTE ksr_b2b_stmt; DEALLOCATE PREPARE ksr_b2b_stmt;

SET @b2b_ddl = IF((SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'b2b_customers' AND COLUMN_NAME = 'updated_at') = 0, 'ALTER TABLE `b2b_customers` ADD COLUMN `updated_at` datetime NULL DEFAULT NULL', 'SELECT 1');
PREPARE ksr_b2b_stmt FROM @b2b_ddl; EXECUTE ksr_b2b_stmt; DEALLOCATE PREPARE ksr_b2b_stmt;

SET @b2b_ddl = IF((SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'b2b_customers' AND INDEX_NAME = 'idx_b2b_cust_app_kyc_id') = 0, 'ALTER TABLE `b2b_customers` ADD INDEX `idx_b2b_cust_app_kyc_id` (`approved`, `kyc_status`, `id`)', 'SELECT 1');
PREPARE ksr_b2b_stmt FROM @b2b_ddl; EXECUTE ksr_b2b_stmt; DEALLOCATE PREPARE ksr_b2b_stmt;

SET @b2b_ddl = IF((SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'b2b_customers' AND INDEX_NAME = 'idx_b2b_cust_kyc_app_id') = 0, 'ALTER TABLE `b2b_customers` ADD INDEX `idx_b2b_cust_kyc_app_id` (`kyc_status`, `approved`, `id`)', 'SELECT 1');
PREPARE ksr_b2b_stmt FROM @b2b_ddl; EXECUTE ksr_b2b_stmt; DEALLOCATE PREPARE ksr_b2b_stmt;

SET @b2b_ddl = IF((SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'b2b_customers' AND INDEX_NAME = 'idx_b2b_cust_user') = 0, 'ALTER TABLE `b2b_customers` ADD INDEX `idx_b2b_cust_user` (`user_id`)', 'SELECT 1');
PREPARE ksr_b2b_stmt FROM @b2b_ddl; EXECUTE ksr_b2b_stmt; DEALLOCATE PREPARE ksr_b2b_stmt;

SET @b2b_ddl = IF((SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'b2b_customers' AND INDEX_NAME = 'idx_b2b_cust_cat_app') = 0, 'ALTER TABLE `b2b_customers` ADD INDEX `idx_b2b_cust_cat_app` (`shop_category`, `approved`)', 'SELECT 1');
PREPARE ksr_b2b_stmt FROM @b2b_ddl; EXECUTE ksr_b2b_stmt; DEALLOCATE PREPARE ksr_b2b_stmt;

SET @b2b_ddl = IF((SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'b2b_customers' AND INDEX_NAME = 'idx_b2b_cust_city_app') = 0, 'ALTER TABLE `b2b_customers` ADD INDEX `idx_b2b_cust_city_app` (`city`, `approved`)', 'SELECT 1');
PREPARE ksr_b2b_stmt FROM @b2b_ddl; EXECUTE ksr_b2b_stmt; DEALLOCATE PREPARE ksr_b2b_stmt;

SET @b2b_ddl = IF((SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'b2b_customers' AND INDEX_NAME = 'idx_b2b_cust_pin_app') = 0, 'ALTER TABLE `b2b_customers` ADD INDEX `idx_b2b_cust_pin_app` (`pincode`, `approved`)', 'SELECT 1');
PREPARE ksr_b2b_stmt FROM @b2b_ddl; EXECUTE ksr_b2b_stmt; DEALLOCATE PREPARE ksr_b2b_stmt;

SET @b2b_ddl = IF((SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'b2b_customers' AND INDEX_NAME = 'idx_b2b_cust_slug') = 0, 'ALTER TABLE `b2b_customers` ADD INDEX `idx_b2b_cust_slug` (`shop_slug`)', 'SELECT 1');
PREPARE ksr_b2b_stmt FROM @b2b_ddl; EXECUTE ksr_b2b_stmt; DEALLOCATE PREPARE ksr_b2b_stmt;

SET @b2b_ddl = IF((SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'b2b_order_items' AND COLUMN_NAME = 'b2b_shop_product_id') = 0, 'ALTER TABLE `b2b_order_items` ADD COLUMN `b2b_shop_product_id` int(11) NULL DEFAULT NULL', 'SELECT 1');
PREPARE ksr_b2b_stmt FROM @b2b_ddl; EXECUTE ksr_b2b_stmt; DEALLOCATE PREPARE ksr_b2b_stmt;

SET @b2b_ddl = IF((SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'b2b_order_items' AND COLUMN_NAME = 'b2b_customer_id') = 0, 'ALTER TABLE `b2b_order_items` ADD COLUMN `b2b_customer_id` int(11) NULL DEFAULT NULL', 'SELECT 1');
PREPARE ksr_b2b_stmt FROM @b2b_ddl; EXECUTE ksr_b2b_stmt; DEALLOCATE PREPARE ksr_b2b_stmt;

SET @b2b_ddl = IF((SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'b2b_order_items' AND COLUMN_NAME = 'seller_shop_id') = 0, 'ALTER TABLE `b2b_order_items` ADD COLUMN `seller_shop_id` int(11) NULL DEFAULT NULL', 'SELECT 1');
PREPARE ksr_b2b_stmt FROM @b2b_ddl; EXECUTE ksr_b2b_stmt; DEALLOCATE PREPARE ksr_b2b_stmt;

SET @b2b_ddl = IF((SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'b2b_order_items' AND INDEX_NAME = 'idx_b2b_oi_order') = 0, 'ALTER TABLE `b2b_order_items` ADD INDEX `idx_b2b_oi_order` (`order_id`)', 'SELECT 1');
PREPARE ksr_b2b_stmt FROM @b2b_ddl; EXECUTE ksr_b2b_stmt; DEALLOCATE PREPARE ksr_b2b_stmt;

SET @b2b_ddl = IF((SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'b2b_order_items' AND INDEX_NAME = 'idx_b2b_oi_cust_order') = 0, 'ALTER TABLE `b2b_order_items` ADD INDEX `idx_b2b_oi_cust_order` (`b2b_customer_id`, `order_id`)', 'SELECT 1');
PREPARE ksr_b2b_stmt FROM @b2b_ddl; EXECUTE ksr_b2b_stmt; DEALLOCATE PREPARE ksr_b2b_stmt;

SET @b2b_ddl = IF((SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'b2b_order_items' AND INDEX_NAME = 'idx_boi_seller_shop') = 0, 'ALTER TABLE `b2b_order_items` ADD INDEX `idx_boi_seller_shop` (`seller_shop_id`, `order_id`)', 'SELECT 1');
PREPARE ksr_b2b_stmt FROM @b2b_ddl; EXECUTE ksr_b2b_stmt; DEALLOCATE PREPARE ksr_b2b_stmt;

SET @b2b_ddl = IF((SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'b2b_order_items' AND INDEX_NAME = 'idx_boi_shop_prod') = 0, 'ALTER TABLE `b2b_order_items` ADD INDEX `idx_boi_shop_prod` (`b2b_shop_product_id`)', 'SELECT 1');
PREPARE ksr_b2b_stmt FROM @b2b_ddl; EXECUTE ksr_b2b_stmt; DEALLOCATE PREPARE ksr_b2b_stmt;

UPDATE `b2b_customers` SET `kyc_status` = 'approved' WHERE `approved` = 1 AND (`kyc_status` IS NULL OR `kyc_status` = '' OR `kyc_status` = 'draft') AND `id` > 0;

SET FOREIGN_KEY_CHECKS = 1;

