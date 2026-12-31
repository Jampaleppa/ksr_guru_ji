-- ============================================================================
-- KSR GURU JI B2C Consumer Marketplace - Initial Seed Data
-- Includes: 12 B2C Categories (EN + KN), Gajendragad Shops, Products, Variants,
--           Inventory, Demo Customer, Loyalty & Sample Coupons
-- ============================================================================

SET NAMES utf8mb4;

-- 1. 12 B2C CATEGORIES (English + Kannada)
INSERT INTO categories (id, parent_id, name, name_kn, slug, icon, sort_order, is_active) VALUES
(1,  NULL, 'Grocery & Food',           'ಕಿರಾಣಿ ಮತ್ತು ಆಹಾರ',       'grocery-food',           '🛒', 1,  1),
(2,  NULL, 'Fruits & Vegetables',      'ಹಣ್ಣು ಮತ್ತು ತರಕಾರಿಗಳು',    'fruits-vegetables',      '🥬', 2,  1),
(3,  NULL, 'Dairy & Bakery',           'ಹಾಲು ಮತ್ತು ಬೇಕರಿ',         'dairy-bakery',           '🥛', 3,  1),
(4,  NULL, 'Household',                'ಗೃಹೋಪಯೋಗಿ ವಸ್ತುಗಳು',      'household',              '🧹', 4,  1),
(5,  NULL, 'Fashion',                  'ಫ್ಯಾಷನ್ ಮತ್ತು ಉಡುಪು',     'fashion',                '👕', 5,  1),
(6,  NULL, 'Electronics',              'ಎಲೆಕ್ಟ್ರಾನಿಕ್ಸ್',          'electronics',            '📱', 6,  1),
(7,  NULL, 'Books & Education',        'ಪುಸ್ತಕ ಮತ್ತು ಶಿಕ್ಷಣ',     'books-education',        '📚', 7,  1),
(8,  NULL, 'Hardware',                 'ಹಾರ್ಡ್‌ವೇರ್',             'hardware',               '🔧', 8,  1),
(9,  NULL, 'Home & Kitchen',           'ಮನೆ ಮತ್ತು ಅಡುಗೆಮನೆ',      'home-kitchen',           '🍳', 9,  1),
(10, NULL, 'Beauty & Personal Care',   'ಸೌಂದರ್ಯ ಮತ್ತು ಆರೈಕೆ',      'beauty-personal-care',   '✨', 10, 1),
(11, NULL, 'Pet Supplies',             'ಸಾಕುಪ್ರಾಣಿ ಸಾಮಗ್ರಿ',       'pet-supplies',           '🐾', 11, 1),
(12, NULL, 'Agriculture',              'ಕೃಷಿ ಸಾಮಗ್ರಿ',             'agriculture',            '🌾', 12, 1)
ON DUPLICATE KEY UPDATE name = VALUES(name), name_kn = VALUES(name_kn), sort_order = VALUES(sort_order), is_active = 1;

-- 2. DEMO VERIFIED SELLERS & GAJENDRAGAD SHOPS (bridged to B2B seller #1 where applicable)
INSERT INTO sellers (id, b2b_seller_id, business_name, owner_name, phone, email, gstin, verification_status, status) VALUES
(1, 1,    'KSR Guru Ji Super Mart',     'Ramesh Kulkarni', '9845000002', 'seller@ksrguruji.com', '29AABCK1234F1Z5', 'approved', 'active'),
(2, NULL, 'Gajendragad Fresh Farms',    'Basavaraj Patil', '9845223344', 'fresh@ksrguruji.com',  NULL,              'approved', 'active'),
(3, NULL, 'Nandi Electronics & Home',   'Suresh Shetty',   '9845334455', 'nandi@ksrguruji.com',  '29AABCN9876K1Z1', 'approved', 'active')
ON DUPLICATE KEY UPDATE business_name = VALUES(business_name), verification_status = 'approved';

INSERT INTO shops (id, seller_id, name, slug, description, address_line1, city, state, pincode, delivery_eta_mins, min_order_amount, rating_avg, is_featured, status) VALUES
(1, 1, 'KSR Kirana & Family Mart',    'ksr-kirana-gajendragad',    'Daily groceries, staples, edible oils & household essentials', 'APMC Ron Road',      'Gajendragad', 'Karnataka', '582114', 35, 99.00,  4.80, 1, 'active'),
(2, 2, 'Gajendragad Farm Fresh',      'gajendragad-farm-fresh',    'Morning-harvested local vegetables, fruits & dairy',             'Kalakaleshwar Road', 'Gajendragad', 'Karnataka', '582114', 30, 49.00,  4.70, 1, 'active'),
(3, 3, 'Nandi Home & Electronics',    'nandi-home-electronics',    'Kitchen appliances, LED bulbs, fans & mobile accessories',       'Station Road',       'Gajendragad', 'Karnataka', '582114', 60, 199.00, 4.60, 1, 'active')
ON DUPLICATE KEY UPDATE name = VALUES(name), status = 'active';

-- 3. SAMPLE B2C PRODUCTS (bridged to B2B products #1..#3 where applicable)
INSERT INTO products (id, b2b_product_id, seller_id, shop_id, category_id, sku, name, name_kn, slug, short_description, mrp, sale_price, tax_rate, unit_label, is_featured, status) VALUES
(1, 1,    1, 1, 1, 'B2C-RICE-5KG',   'Sona Masoori Steam Rice (5 kg)',     'ಸೋನಾ ಮಸೂರಿ ಅಕ್ಕಿ (5 ಕೆಜಿ)',   'sona-masoori-rice-5kg',    'Aged Karnataka Sona Masoori rice for daily family meals', 340.00,  285.00, 5.00,  '5 kg Pack',   1, 'active'),
(2, 2,    1, 1, 1, 'B2C-OIL-1L',     'Refined Sunflower Oil (1 L Pouch)',  'ಸೂರ್ಯಕಾಂತಿ ಎಣ್ಣೆ (1 ಲೀಟರ್)',  'refined-sunflower-oil-1l', 'Pure refined cooking oil pouch',                          165.00,  142.00, 5.00,  '1 L Pouch',   1, 'active'),
(3, NULL, 2, 2, 2, 'B2C-ONION-2KG',  'Gadag Red Onion (2 kg)',             'ಗದಗ ಕೆಂಪು ಈರುಳ್ಳಿ (2 ಕೆಜಿ)',  'gadag-red-onion-2kg',      'Fresh farm-grade red onions from Gadag',                  90.00,   68.00,  0.00,  '2 kg Pack',   1, 'active'),
(4, NULL, 2, 2, 3, 'B2C-MILK-1L',    'Nandini GoodLife Milk (1 L)',        'ನಂದಿನಿ ಹಾಲು (1 ಲೀಟರ್)',       'nandini-goodlife-milk-1l', 'UHT treated toned milk tetra pack',                       70.00,   66.00,  0.00,  '1 L Pack',    1, 'active'),
(5, NULL, 3, 3, 6, 'B2C-LED-9W',     'Philips 9W LED Bulb (Pack of 2)',    'ಫಿಲಿಪ್ಸ್ 9W ಎಲ್‌ಇಡಿ ಬಲ್ಬ್',    'philips-9w-led-bulb-2pk',  'Cool daylight B22 energy saver LED bulbs',                260.00,  189.00, 18.00, 'Pack of 2',   1, 'active'),
(6, NULL, 3, 3, 9, 'B2C-KETTLE-15L', 'Prestige Electric Kettle (1.5 L)',   'ಪ್ರೆಸ್ಟೀಜ್ ಎಲೆಕ್ಟ್ರಿಕ್ ಕೆಟಲ್','prestige-kettle-15l',      'Stainless steel 1500W rapid-boil kettle',                 1195.00, 799.00, 18.00, '1 Unit',      1, 'active')
ON DUPLICATE KEY UPDATE sale_price = VALUES(sale_price), status = 'active';

INSERT INTO product_variants (id, product_id, sku, variant_name, mrp, sale_price, is_active) VALUES
(1, 1, 'B2C-RICE-5KG-STD',  '5 kg Family Pack', 340.00, 285.00, 1),
(2, 1, 'B2C-RICE-10KG-STD', '10 kg Saver Pack', 660.00, 550.00, 1),
(3, 5, 'B2C-LED-9W-CDL',    'Cool Daylight (6500K)', 260.00, 189.00, 1)
ON DUPLICATE KEY UPDATE sale_price = VALUES(sale_price);

INSERT INTO inventory (id, shop_id, product_id, variant_id, qty_on_hand, qty_reserved, reorder_level) VALUES
(1, 1, 1, NULL, 120, 0, 10),
(2, 1, 2, NULL, 90,  0, 10),
(3, 2, 3, NULL, 150, 0, 15),
(4, 2, 4, NULL, 80,  0, 10),
(5, 3, 5, NULL, 60,  0, 5),
(6, 3, 6, NULL, 25,  0, 3)
ON DUPLICATE KEY UPDATE qty_on_hand = VALUES(qty_on_hand);

-- 4. DEMO CUSTOMER, ADDRESS & COUPONS (Password: Admin@123456)
INSERT INTO customers (id, full_name, email, phone, password_hash, phone_verified_at, status) VALUES
(1, 'Deepa Kulkarni', 'customer@ksrguruji.com', '9845000010', '$2y$12$KIX0p8u2vF7T7hQ6kU9B3e9k1p0cX3z5R8yT2wQ4vN6mB8xZ1cK2u', NOW(), 'active')
ON DUPLICATE KEY UPDATE full_name = VALUES(full_name);

INSERT INTO customer_addresses (id, customer_id, label, recipient_name, phone, address_line1, city, state, pincode, is_default) VALUES
(1, 1, 'Home', 'Deepa Kulkarni', '9845000010', 'House 12, Jayanagar Extension', 'Gajendragad', 'Karnataka', '582114', 1)
ON DUPLICATE KEY UPDATE address_line1 = VALUES(address_line1);

INSERT INTO loyalty_accounts (id, customer_id, points_balance, lifetime_points, tier) VALUES
(1, 1, 150, 150, 'silver')
ON DUPLICATE KEY UPDATE points_balance = VALUES(points_balance);

INSERT INTO coupons (id, code, title, discount_type, discount_value, min_order_amount, max_discount, is_active) VALUES
(1, 'GAJENDRAGAD50', 'Flat ₹50 Off on Orders ₹499+', 'flat',    50.00, 499.00, 50.00,  1),
(2, 'KSRWELCOME10',  '10% Off up to ₹100',           'percent', 10.00, 299.00, 100.00, 1)
ON DUPLICATE KEY UPDATE is_active = 1;
