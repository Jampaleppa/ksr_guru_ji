-- ============================================================
-- KSR GURU JI - Unified Suggestions & Smart Multi-Item Ordering System
-- Database Schema Extensions
-- Compatible with MySQL 5.7+ / 8.0+
-- Run AFTER deploy_database.sql
-- ============================================================

SET FOREIGN_KEY_CHECKS = 0;
SET NAMES utf8mb4;

-- --------------------------------------------------------
-- Table: order_suggestions (Unified suggestions from customers)
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `order_suggestions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT NULL,
  `customer_name` varchar(150) NOT NULL,
  `customer_phone` varchar(20) NOT NULL,
  `customer_email` varchar(150) DEFAULT NULL,
  `category_id` int(11) DEFAULT NULL,
  `product_id` int(11) DEFAULT NULL,
  `suggestion_type` enum('new_product','restock','complaint','feedback','custom_order') NOT NULL DEFAULT 'new_product',
  `title` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `preferred_brand` varchar(100) DEFAULT NULL,
  `preferred_quantity` varchar(50) DEFAULT NULL,
  `preferred_price_range` varchar(50) DEFAULT NULL,
  `urgency` enum('low','normal','high') NOT NULL DEFAULT 'normal',
  `status` enum('pending','reviewed','approved','rejected','ordered','delivered') NOT NULL DEFAULT 'pending',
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
  KEY `idx_sugg_user` (`user_id`),
  CONSTRAINT `fk_sugg_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_sugg_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_sugg_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_sugg_reviewer` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_sugg_delivery` FOREIGN KEY (`assigned_delivery_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------
-- Table: suggestion_items (Multi-item suggestions per submission)
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `suggestion_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `suggestion_id` int(11) NOT NULL,
  `product_id` int(11) DEFAULT NULL,
  `category_id` int(11) DEFAULT NULL,
  `custom_name` varchar(200) DEFAULT NULL,
  `custom_description` text DEFAULT NULL,
  `quantity` varchar(50) NOT NULL,
  `unit` varchar(50) DEFAULT NULL,
  `preferred_price` decimal(10,2) DEFAULT NULL,
  `priority` int(11) NOT NULL DEFAULT 1,
  `status` enum('pending','sourced','added_to_catalog','unavailable') NOT NULL DEFAULT 'pending',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_si_suggestion` (`suggestion_id`),
  KEY `fk_si_product` (`product_id`),
  KEY `fk_si_category` (`category_id`),
  CONSTRAINT `fk_si_suggestion` FOREIGN KEY (`suggestion_id`) REFERENCES `order_suggestions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_si_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_si_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------
-- Table: cart_extended (Enhanced cart for cross-category ordering)
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `cart_extended` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `session_id` varchar(128) DEFAULT NULL,
  `product_id` int(11) NOT NULL,
  `quantity` int(11) NOT NULL DEFAULT 1,
  `unit_price` decimal(10,2) NOT NULL,
  `discount` decimal(10,2) DEFAULT 0.00,
  `notes` text DEFAULT NULL,
  `added_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_cart_item_ext` (`user_id`,`product_id`),
  KEY `fk_cart_ext_user` (`user_id`),
  KEY `fk_cart_ext_product` (`product_id`),
  KEY `fk_cart_ext_session` (`session_id`),
  CONSTRAINT `fk_cart_ext_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_cart_ext_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------
-- Table: delivery_addresses (Multiple saved addresses per user)
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `delivery_addresses` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `label` varchar(50) DEFAULT 'Home',
  `full_name` varchar(150) NOT NULL,
  `phone` varchar(20) NOT NULL,
  `address_line1` varchar(255) NOT NULL,
  `address_line2` varchar(255) DEFAULT NULL,
  `landmark` varchar(255) DEFAULT NULL,
  `city` varchar(100) NOT NULL,
  `state` varchar(100) NOT NULL,
  `pincode` varchar(10) NOT NULL,
  `latitude` decimal(10,8) DEFAULT NULL,
  `longitude` decimal(11,8) DEFAULT NULL,
  `is_default` tinyint(1) NOT NULL DEFAULT 0,
  `address_type` enum('home','office','other') NOT NULL DEFAULT 'home',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_addr_user` (`user_id`),
  KEY `idx_addr_default` (`user_id`,`is_default`),
  CONSTRAINT `fk_addr_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------
-- Table: payment_qr_codes (QR Code management for UPI payments)
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `payment_qr_codes` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `merchant_name` varchar(150) NOT NULL,
  `upi_id` varchar(100) NOT NULL,
  `qr_image_path` varchar(255) DEFAULT NULL,
  `qr_data` text DEFAULT NULL,
  `amount_type` enum('fixed','variable') NOT NULL DEFAULT 'variable',
  `fixed_amount` decimal(10,2) DEFAULT NULL,
  `description` varchar(255) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `display_order` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_qr_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------
-- Table: payment_methods_config (Configurable payment methods)
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `payment_methods_config` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `method_key` varchar(50) NOT NULL UNIQUE,
  `display_name` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `icon` varchar(50) DEFAULT NULL,
  `requires_qr` tinyint(1) NOT NULL DEFAULT 0,
  `requires_upi_id` tinyint(1) NOT NULL DEFAULT 0,
  `is_online` tinyint(1) NOT NULL DEFAULT 1,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `display_order` int(11) NOT NULL DEFAULT 0,
  `config_json` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_pm_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------
-- Table: order_payment_details (Extended payment tracking)
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `order_payment_details` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_id` int(11) NOT NULL,
  `payment_id` int(11) DEFAULT NULL,
  `method` enum('cod','upi','qr_code','card','bank_transfer') NOT NULL,
  `upi_id` varchar(100) DEFAULT NULL,
  `qr_code_id` int(11) DEFAULT NULL,
  `transaction_ref` varchar(100) DEFAULT NULL,
  `amount` decimal(10,2) NOT NULL,
  `status` enum('pending','initiated','processing','success','failed','refunded','cod_pending','cod_collected') NOT NULL DEFAULT 'pending',
  `gateway_response` text DEFAULT NULL,
  `collected_by` int(11) DEFAULT NULL,
  `collected_at` timestamp NULL DEFAULT NULL,
  `verified_by` int(11) DEFAULT NULL,
  `verified_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_opd_order` (`order_id`),
  KEY `fk_opd_payment` (`payment_id`),
  KEY `fk_opd_qr` (`qr_code_id`),
  KEY `fk_opd_collected_by` (`collected_by`),
  KEY `fk_opd_verified_by` (`verified_by`),
  CONSTRAINT `fk_opd_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_opd_payment` FOREIGN KEY (`payment_id`) REFERENCES `payments` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_opd_qr` FOREIGN KEY (`qr_code_id`) REFERENCES `payment_qr_codes` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_opd_collected_by` FOREIGN KEY (`collected_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_opd_verified_by` FOREIGN KEY (`verified_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------
-- Table: whatsapp_notifications (WhatsApp message log & queue)
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `whatsapp_notifications` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `recipient_phone` varchar(20) NOT NULL,
  `recipient_type` enum('customer','delivery_boy','admin') NOT NULL,
  `recipient_user_id` int(11) DEFAULT NULL,
  `message_type` enum('order_confirmation','order_status','delivery_assignment','delivery_update','payment_status','suggestion_status','custom') NOT NULL,
  `template_name` varchar(100) DEFAULT NULL,
  `message_content` text NOT NULL,
  `order_id` int(11) DEFAULT NULL,
  `suggestion_id` int(11) DEFAULT NULL,
  `delivery_boy_id` int(11) DEFAULT NULL,
  `status` enum('queued','sent','delivered','read','failed') NOT NULL DEFAULT 'queued',
  `whatsapp_message_id` varchar(100) DEFAULT NULL,
  `error_message` text DEFAULT NULL,
  `sent_at` timestamp NULL DEFAULT NULL,
  `delivered_at` timestamp NULL DEFAULT NULL,
  `read_at` timestamp NULL DEFAULT NULL,
  `retry_count` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_wa_recipient` (`recipient_phone`),
  KEY `idx_wa_status` (`status`),
  KEY `idx_wa_order` (`order_id`),
  KEY `idx_wa_delivery` (`delivery_boy_id`),
  KEY `idx_wa_type` (`message_type`),
  CONSTRAINT `fk_wa_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_wa_suggestion` FOREIGN KEY (`suggestion_id`) REFERENCES `order_suggestions` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_wa_delivery` FOREIGN KEY (`delivery_boy_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------
-- Table: delivery_assignments (Delivery boy assignment tracking)
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `delivery_assignments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_id` int(11) NOT NULL,
  `delivery_boy_id` int(11) NOT NULL,
  `assigned_by` int(11) DEFAULT NULL,
  `status` enum('assigned','accepted','picked_up','in_transit','delivered','failed','returned') NOT NULL DEFAULT 'assigned',
  `pickup_latitude` decimal(10,8) DEFAULT NULL,
  `pickup_longitude` decimal(11,8) DEFAULT NULL,
  `delivery_latitude` decimal(10,8) DEFAULT NULL,
  `delivery_longitude` decimal(11,8) DEFAULT NULL,
  `pickup_at` timestamp NULL DEFAULT NULL,
  `delivered_at` timestamp NULL DEFAULT NULL,
  `failed_reason` text DEFAULT NULL,
  `customer_otp` varchar(6) DEFAULT NULL,
  `otp_verified_at` timestamp NULL DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_da_order` (`order_id`),
  KEY `fk_da_delivery` (`delivery_boy_id`),
  KEY `fk_da_assigned_by` (`assigned_by`),
  KEY `idx_da_status` (`status`),
  CONSTRAINT `fk_da_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_da_delivery` FOREIGN KEY (`delivery_boy_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_da_assigned_by` FOREIGN KEY (`assigned_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------
-- Table: payment_reconciliation (Admin payment reconciliation)
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `payment_reconciliation` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `reconciliation_date` date NOT NULL,
  `payment_method` enum('cod','upi','qr_code','card','bank_transfer') NOT NULL,
  `total_orders` int(11) NOT NULL DEFAULT 0,
  `total_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `collected_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `pending_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `failed_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `refunded_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `delivery_boy_collections` decimal(12,2) NOT NULL DEFAULT 0.00,
  `online_collections` decimal(12,2) NOT NULL DEFAULT 0.00,
  `discrepancy_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `discrepancy_notes` text DEFAULT NULL,
  `reconciled_by` int(11) DEFAULT NULL,
  `reconciled_at` timestamp NULL DEFAULT NULL,
  `status` enum('draft','finalized','disputed') NOT NULL DEFAULT 'draft',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_recon_date_method` (`reconciliation_date`,`payment_method`),
  KEY `fk_recon_by` (`reconciled_by`),
  CONSTRAINT `fk_recon_by` FOREIGN KEY (`reconciled_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------
-- Table: category_analytics (Category-wise performance tracking)
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `category_analytics` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `category_id` int(11) NOT NULL,
  `date` date NOT NULL,
  `views` int(11) NOT NULL DEFAULT 0,
  `orders_count` int(11) NOT NULL DEFAULT 0,
  `items_sold` int(11) NOT NULL DEFAULT 0,
  `revenue` decimal(12,2) NOT NULL DEFAULT 0.00,
  `suggestions_count` int(11) NOT NULL DEFAULT 0,
  `conversion_rate` decimal(5,2) DEFAULT 0.00,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_cat_date` (`category_id`,`date`),
  KEY `fk_ca_category` (`category_id`),
  CONSTRAINT `fk_ca_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------
-- Insert default payment methods
-- --------------------------------------------------------
INSERT IGNORE INTO `payment_methods_config` (`method_key`, `display_name`, `description`, `icon`, `requires_qr`, `requires_upi_id`, `is_online`, `is_active`, `display_order`) VALUES
('cod', 'Cash on Delivery', 'Pay with cash when your order is delivered', 'fa-money-bill-wave', 0, 0, 0, 1, 1),
('upi', 'UPI Payment', 'Pay using any UPI app (PhonePe, GPay, Paytm, etc.)', 'fa-qrcode', 0, 1, 1, 1, 2),
('qr_code', 'QR Code Scan', 'Scan QR code to pay via UPI', 'fa-qrcode', 1, 0, 1, 1, 3),
('card', 'Card Payment', 'Credit/Debit card payment', 'fa-credit-card', 0, 0, 1, 1, 4),
('bank_transfer', 'Bank Transfer', 'Direct bank transfer (NEFT/IMPS/RTGS)', 'fa-university', 0, 0, 1, 0, 5);

-- --------------------------------------------------------
-- Insert default QR code (placeholder - admin to configure)
-- --------------------------------------------------------
INSERT IGNORE INTO `payment_qr_codes` (`merchant_name`, `upi_id`, `description`, `amount_type`, `is_active`, `display_order`) VALUES
('KSR GURU JI', 'ksrguruji@upi', 'Main UPI QR for KSR GURU JI payments', 'variable', 1, 1);

-- --------------------------------------------------------
-- Views for Admin Dashboard
-- --------------------------------------------------------

-- View: order_summary (Orders with full details)
CREATE OR REPLACE VIEW `order_summary` AS
SELECT 
    o.`id`,
    o.`order_number`,
    o.`user_id`,
    u.`name` AS customer_name,
    u.`phone` AS customer_phone,
    u.`email` AS customer_email,
    o.`total_amount`,
    o.`discount`,
    o.`net_amount`,
    o.`delivery_charge`,
    o.`payment_method`,
    o.`payment_status`,
    o.`order_status`,
    o.`delivery_boy_id`,
    db.`name` AS delivery_boy_name,
    db.`phone` AS delivery_boy_phone,
    o.`shipping_address`,
    o.`placed_at`,
    o.`delivered_at`,
    COUNT(oi.`id`) AS item_count,
    GROUP_CONCAT(CONCAT(p.`name`, ' x', oi.`quantity`) SEPARATOR '; ') AS items_summary
FROM `orders` o
LEFT JOIN `users` u ON o.`user_id` = u.`id`
LEFT JOIN `users` db ON o.`delivery_boy_id` = db.`id`
LEFT JOIN `order_items` oi ON o.`id` = oi.`order_id`
LEFT JOIN `products` p ON oi.`product_id` = p.`id`
GROUP BY o.`id`;

-- View: suggestion_summary (Suggestions with details)
CREATE OR REPLACE VIEW `suggestion_summary` AS
SELECT 
    s.`id`,
    s.`customer_name`,
    s.`customer_phone`,
    s.`customer_email`,
    s.`category_id`,
    c.`name` AS category_name,
    c.`slug` AS category_slug,
    s.`suggestion_type`,
    s.`title`,
    s.`description`,
    s.`urgency`,
    s.`status`,
    s.`admin_notes`,
    s.`reviewed_by`,
    rb.`name` AS reviewer_name,
    s.`assigned_delivery_id`,
    db.`name` AS delivery_boy_name,
    s.`created_at`,
    s.`updated_at`,
    COUNT(si.`id`) AS item_count,
    GROUP_CONCAT(CONCAT(COALESCE(p.`name`, si.`custom_name`), ' x', si.`quantity`) SEPARATOR '; ') AS items_summary
FROM `order_suggestions` s
LEFT JOIN `categories` c ON s.`category_id` = c.`id`
LEFT JOIN `users` rb ON s.`reviewed_by` = rb.`id`
LEFT JOIN `users` db ON s.`assigned_delivery_id` = db.`id`
LEFT JOIN `suggestion_items` si ON s.`id` = si.`suggestion_id`
LEFT JOIN `products` p ON si.`product_id` = p.`id`
GROUP BY s.`id`;

-- View: delivery_performance (Delivery boy performance)
CREATE OR REPLACE VIEW `delivery_performance` AS
SELECT 
    db.`id` AS delivery_boy_id,
    u.`name` AS delivery_boy_name,
    u.`phone` AS delivery_boy_phone,
    db.`vehicle_type`,
    db.`rating`,
    db.`total_deliveries`,
    db.`earnings`,
    COUNT(da.`id`) AS assigned_orders,
    SUM(CASE WHEN da.`status` = 'delivered' THEN 1 ELSE 0 END) AS completed_deliveries,
    SUM(CASE WHEN da.`status` = 'failed' THEN 1 ELSE 0 END) AS failed_deliveries,
    AVG(CASE 
        WHEN da.`delivered_at` IS NOT NULL AND da.`pickup_at` IS NOT NULL 
        THEN TIMESTAMPDIFF(MINUTE, da.`pickup_at`, da.`delivered_at`) 
        ELSE NULL 
    END) AS avg_delivery_time_minutes
FROM `delivery_boys` db
LEFT JOIN `users` u ON db.`user_id` = u.`id`
LEFT JOIN `delivery_assignments` da ON db.`id` = da.`delivery_boy_id`
GROUP BY db.`id`;

-- --------------------------------------------------------
-- Triggers for auto-updating timestamps and counts
-- --------------------------------------------------------

DELIMITER //

-- Update order_items count on insert
CREATE TRIGGER `trg_order_items_after_insert` AFTER INSERT ON `order_items`
FOR EACH ROW
BEGIN
    UPDATE `orders` SET `updated_at` = CURRENT_TIMESTAMP WHERE `id` = NEW.`order_id`;
END//

-- Update delivery_boy stats on delivery completion
CREATE TRIGGER `trg_delivery_assignment_after_update` AFTER UPDATE ON `delivery_assignments`
FOR EACH ROW
BEGIN
    IF NEW.`status` = 'delivered' AND OLD.`status` != 'delivered' THEN
        UPDATE `delivery_boys` 
        SET `total_deliveries` = `total_deliveries` + 1,
            `earnings` = `earnings` + (
                SELECT COALESCE(`delivery_charge`, 0) FROM `orders` WHERE `id` = NEW.`order_id`
            )
        WHERE `id` = NEW.`delivery_boy_id`;
    END IF;
END//

-- Update category analytics on order
CREATE TRIGGER `trg_order_items_analytics` AFTER INSERT ON `order_items`
FOR EACH ROW
BEGIN
    DECLARE cat_id INT;
    SELECT `category_id` INTO cat_id FROM `products` WHERE `id` = NEW.`product_id`;
    
    IF cat_id IS NOT NULL THEN
        INSERT INTO `category_analytics` (`category_id`, `date`, `orders_count`, `items_sold`, `revenue`)
        VALUES (cat_id, CURDATE(), 1, NEW.`quantity`, NEW.`total`)
        ON DUPLICATE KEY UPDATE
            `orders_count` = `orders_count` + 1,
            `items_sold` = `items_sold` + NEW.`quantity`,
            `revenue` = `revenue` + NEW.`total`,
            `updated_at` = CURRENT_TIMESTAMP;
    END IF;
END//

DELIMITER ;

-- --------------------------------------------------------
-- Stored Procedures for Admin Operations
-- --------------------------------------------------------

DELIMITER //

-- Procedure: Generate daily payment reconciliation
CREATE PROCEDURE `sp_generate_reconciliation`(IN p_date DATE)
BEGIN
    DECLARE done INT DEFAULT FALSE;
    DECLARE v_method VARCHAR(50);
    DECLARE v_total_orders INT;
    DECLARE v_total_amount DECIMAL(12,2);
    DECLARE v_collected DECIMAL(12,2);
    DECLARE v_pending DECIMAL(12,2);
    DECLARE v_failed DECIMAL(12,2);
    DECLARE v_refunded DECIMAL(12,2);
    DECLARE v_db_collections DECIMAL(12,2);
    DECLARE v_online_collections DECIMAL(12,2);
    
    DECLARE cur CURSOR FOR 
        SELECT DISTINCT `payment_method` FROM `orders` WHERE DATE(`placed_at`) = p_date;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET done = TRUE;
    
    OPEN cur;
    read_loop: LOOP
        FETCH cur INTO v_method;
        IF done THEN LEAVE read_loop; END IF;
        
        SELECT 
            COUNT(*),
            SUM(`net_amount`),
            SUM(CASE WHEN `payment_status` = 'paid' THEN `net_amount` ELSE 0 END),
            SUM(CASE WHEN `payment_status` = 'pending' THEN `net_amount` ELSE 0 END),
            SUM(CASE WHEN `payment_status` = 'failed' THEN `net_amount` ELSE 0 END),
            SUM(CASE WHEN `payment_status` = 'refunded' THEN `net_amount` ELSE 0 END),
            SUM(CASE WHEN `payment_method` = 'cod' AND `payment_status` = 'paid' THEN `net_amount` ELSE 0 END),
            SUM(CASE WHEN `payment_method` != 'cod' AND `payment_status` = 'paid' THEN `net_amount` ELSE 0 END)
        INTO v_total_orders, v_total_amount, v_collected, v_pending, v_failed, v_refunded, v_db_collections, v_online_collections
        FROM `orders` 
        WHERE DATE(`placed_at`) = p_date AND `payment_method` = v_method;
        
        INSERT INTO `payment_reconciliation` (
            `reconciliation_date`, `payment_method`, `total_orders`, `total_amount`,
            `collected_amount`, `pending_amount`, `failed_amount`, `refunded_amount`,
            `delivery_boy_collections`, `online_collections`, `discrepancy_amount`, `status`
        ) VALUES (
            p_date, v_method, v_total_orders, v_total_amount,
            v_collected, v_pending, v_failed, v_refunded,
            v_db_collections, v_online_collections,
            (v_total_amount - v_collected - v_pending - v_failed - v_refunded), 'draft'
        ) ON DUPLICATE KEY UPDATE
            `total_orders` = v_total_orders,
            `total_amount` = v_total_amount,
            `collected_amount` = v_collected,
            `pending_amount` = v_pending,
            `failed_amount` = v_failed,
            `refunded_amount` = v_refunded,
            `delivery_boy_collections` = v_db_collections,
            `online_collections` = v_online_collections,
            `discrepancy_amount` = (v_total_amount - v_collected - v_pending - v_failed - v_refunded),
            `updated_at` = CURRENT_TIMESTAMP;
    END LOOP;
    CLOSE cur;
END//

-- Procedure: Assign delivery boy to order
CREATE PROCEDURE `sp_assign_delivery`(IN p_order_id INT, IN p_delivery_boy_id INT, IN p_assigned_by INT)
BEGIN
    DECLARE v_exists INT DEFAULT 0;
    
    SELECT COUNT(*) INTO v_exists FROM `delivery_assignments` WHERE `order_id` = p_order_id;
    
    IF v_exists = 0 THEN
        INSERT INTO `delivery_assignments` (`order_id`, `delivery_boy_id`, `assigned_by`, `status`)
        VALUES (p_order_id, p_delivery_boy_id, p_assigned_by, 'assigned');
        
        UPDATE `orders` SET `delivery_boy_id` = p_delivery_boy_id, `order_status` = 'confirmed' WHERE `id` = p_order_id;
        
        INSERT INTO `order_timeline` (`order_id`, `status`, `notes`, `created_by`)
        VALUES (p_order_id, 'confirmed', CONCAT('Assigned to delivery boy ID: ', p_delivery_boy_id), p_assigned_by);
    END IF;
END//

DELIMITER ;

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================
-- End of Unified Schema
-- ============================================================