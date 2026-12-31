-- ============================================================================
-- KSR GURU JI B2B Marketplace - Initial Seed Data
-- Includes: 25 B2B Categories, 12 Standard Units, Gajendragad Admin & Demo Data
-- ============================================================================

SET NAMES utf8mb4;

-- ----------------------------------------------------------------------------
-- 1. 25 B2B CATEGORIES
-- ----------------------------------------------------------------------------
INSERT INTO categories (id, parent_id, name, slug, description, default_gst_rate, sort_order, is_active) VALUES
(1,  NULL, 'Grocery',          'grocery',          'Staples, pulses, grains, flours, sugar, and bulk kirana essentials', 5.00,  1,  1),
(2,  NULL, 'Edible oils',      'edible-oils',      'Sunflower, groundnut, palm, mustard, and cold-pressed bulk oils',    5.00,  2,  1),
(3,  NULL, 'Spices',           'spices',           'Whole spices, masalas, chilli, turmeric, and commercial blends',     5.00,  3,  1),
(4,  NULL, 'Vegetables',       'vegetables',       'Farm-fresh wholesale vegetables, onions, potatoes, and seasonal produce', 0.00, 4, 1),
(5,  NULL, 'Fruits',           'fruits',           'Wholesale fresh fruits, mangoes, bananas, and crate lots',           0.00,  5,  1),
(6,  NULL, 'Dairy',            'dairy',            'Milk, paneer, butter, ghee, curd, and commercial dairy',             5.00,  6,  1),
(7,  NULL, 'FMCG',             'fmcg',             'Fast-moving consumer goods, personal care, and packaged foods',       18.00, 7,  1),
(8,  NULL, 'Cleaning',         'cleaning',         'Detergents, phenyl, sanitizers, mops, and janitorial supplies',      18.00, 8,  1),
(9,  NULL, 'Bakery',           'bakery',           'Commercial flour, yeast, cocoa, whipping cream, and bakery inputs',  12.00, 9,  1),
(10, NULL, 'Hotel supplies',   'hotel-supplies',   'HORECA cookware, disposables, housekeeping, and bulk catering',    18.00, 10, 1),
(11, NULL, 'Beverages',        'beverages',        'Tea, coffee, mineral water cases, juices, and soft drink crates',    12.00, 11, 1),
(12, NULL, 'Clothing',         'clothing',         'Wholesale garments, uniforms, textiles, and ready-made lots',        12.00, 12, 1),
(13, NULL, 'Footwear',         'footwear',         'Bulk footwear, safety shoes, sandals, and retail assortments',       12.00, 13, 1),
(14, NULL, 'Electronics',      'electronics',      'Commercial appliances, LED lighting, cables, and POS hardware',      18.00, 14, 1),
(15, NULL, 'Hardware',         'hardware',         'Fasteners, locks, hand tools, plumbing, and electrical fittings',    18.00, 15, 1),
(16, NULL, 'Construction',     'construction',     'Cement, steel, tiles, paints, adhesives, and building materials',    28.00, 16, 1),
(17, NULL, 'Agriculture',      'agriculture',      'Seeds, fertilizers, drip irrigation, sprayers, and farm tools',      5.00,  17, 1),
(18, NULL, 'Packaging',        'packaging',        'Corrugated boxes, BOPP tapes, pouches, stretch film, and bags',      18.00, 18, 1),
(19, NULL, 'Stationery',       'stationery',       'Notebooks, registers, pens, paper reams, and school supplies',       12.00, 19, 1),
(20, NULL, 'Furniture',        'furniture',        'Office chairs, steel racks, hotel tables, and modular fixtures',     18.00, 20, 1),
(21, NULL, 'Medical supplies', 'medical-supplies', 'Gloves, masks, surgical consumables, and clinic essentials',         12.00, 21, 1),
(22, NULL, 'Office supplies',  'office-supplies',  'Printer cartridges, shredders, pantry supplies, and deskware',       18.00, 22, 1),
(23, NULL, 'Automotive',       'automotive',       'Lubricants, spare parts, tyres, batteries, and workshop tools',      28.00, 23, 1),
(24, NULL, 'Industrial',       'industrial',       'Safety gear, motors, bearings, lubricants, and factory consumables', 18.00, 24, 1),
(25, NULL, 'Institutional',    'institutional',    'Bulk procurement for schools, hospitals, hostels, and trusts',      18.00, 25, 1)
ON DUPLICATE KEY UPDATE name = VALUES(name), sort_order = VALUES(sort_order), is_active = 1;

-- ----------------------------------------------------------------------------
-- 2. 12 STANDARD UNITS OF MEASUREMENT
-- ----------------------------------------------------------------------------
INSERT INTO product_units (id, product_id, code, name, symbol, is_base, conversion_factor, is_active) VALUES
(1,  NULL, 'PCS', 'Piece',      'pc',   1, 1.0000,   1),
(2,  NULL, 'BOX', 'Box',        'box',  0, 1.0000,   1),
(3,  NULL, 'PKT', 'Packet',     'pkt',  0, 1.0000,   1),
(4,  NULL, 'CTN', 'Carton',     'ctn',  0, 1.0000,   1),
(5,  NULL, 'KG',  'Kilogram',   'kg',   1, 1.0000,   1),
(6,  NULL, 'GM',  'Gram',       'g',    0, 0.0010,   1),
(7,  NULL, 'LTR', 'Litre',      'L',    1, 1.0000,   1),
(8,  NULL, 'ML',  'Millilitre', 'ml',   0, 0.0010,   1),
(9,  NULL, 'DZN', 'Dozen',      'dz',   0, 12.0000,  1),
(10, NULL, 'BAG', 'Bag',        'bag',  0, 1.0000,   1),
(11, NULL, 'BND', 'Bundle',     'bdl',  0, 1.0000,   1),
(12, NULL, 'PLT', 'Pallet',     'plt',  0, 1.0000,   1)
ON DUPLICATE KEY UPDATE name = VALUES(name), symbol = VALUES(symbol), is_active = 1;

-- ----------------------------------------------------------------------------
-- 3. GAJENDRAGAD ADMIN & DEMO ACCOUNTS (Password: Admin@123456)
-- ----------------------------------------------------------------------------
INSERT INTO users (id, full_name, email, phone, password_hash, email_verified_at, phone_verified_at, status) VALUES
(1, 'KSR Platform Admin',     'admin@ksrguruji.com',    '9845000001', '$2y$12$KIX0p8u2vF7T7hQ6kU9B3e9k1p0cX3z5R8yT2wQ4vN6mB8xZ1cK2u', NOW(), NOW(), 'active'),
(2, 'Gajendragad Wholesale',  'seller@ksrguruji.com',   '9845000002', '$2y$12$KIX0p8u2vF7T7hQ6kU9B3e9k1p0cX3z5R8yT2wQ4vN6mB8xZ1cK2u', NOW(), NOW(), 'active'),
(3, 'Annapurna Hotel Buyer',  'buyer@ksrguruji.com',    '9845000003', '$2y$12$KIX0p8u2vF7T7hQ6kU9B3e9k1p0cX3z5R8yT2wQ4vN6mB8xZ1cK2u', NOW(), NOW(), 'active')
ON DUPLICATE KEY UPDATE full_name = VALUES(full_name);

INSERT INTO user_roles (user_id, role, is_active) VALUES
(1, 'super_admin', 1),
(1, 'admin', 1),
(1, 'verifier', 1),
(2, 'business_seller', 1),
(3, 'business_buyer', 1)
ON DUPLICATE KEY UPDATE is_active = 1;

-- Verified Seller Business in Gajendragad (Gadag District, Karnataka 582114)
INSERT INTO business_profiles (id, owner_user_id, legal_name, trade_name, business_type, business_role, gstin, pan, business_email, business_phone, verification_status, status, verified_at) VALUES
(1, 2, 'KSR Guru Ji Wholesale Enterprises', 'KSR Wholesale Gajendragad', 'proprietorship', 'seller', '29AABCK1234F1Z5', 'AABCK1234F', 'seller@ksrguruji.com', '9845000002', 'approved', 'active', NOW()),
(2, 3, 'Sri Annapurna Grand Hotel & Catering', 'Annapurna Hotel Supplies', 'partnership', 'buyer', '29AABFA5678G1Z2', 'AABFA5678G', 'buyer@ksrguruji.com', '9845000003', 'approved', 'active', NOW())
ON DUPLICATE KEY UPDATE trade_name = VALUES(trade_name);

INSERT INTO business_users (business_id, user_id, role_in_business, is_active) VALUES
(1, 2, 'owner', 1),
(2, 3, 'owner', 1)
ON DUPLICATE KEY UPDATE is_active = 1;

INSERT INTO business_addresses (business_id, address_type, label, address_line1, city, district, state, pincode, country, is_default) VALUES
(1, 'registered', 'Main Mandi Yard', 'Plot 14, APMC Market Yard, Ron Road', 'Gajendragad', 'Gadag', 'Karnataka', '582114', 'India', 1),
(2, 'registered', 'Hotel Main Branch', 'Station Road, Near Bus Stand', 'Gajendragad', 'Gadag', 'Karnataka', '582114', 'India', 1);

INSERT INTO supplier_profiles (id, business_id, supplier_code, dispatch_sla_hours, min_order_value, service_pincodes, is_featured, is_active) VALUES
(1, 1, 'SUP-GDG-001', 12, 2000.00, '["582114", "582101", "582111", "582209", "583231"]', 1, 1)
ON DUPLICATE KEY UPDATE dispatch_sla_hours = 12;

INSERT INTO warehouses (id, business_id, name, code, address_line1, city, state, pincode, contact_name, contact_phone, is_primary, is_active) VALUES
(1, 1, 'Gajendragad APMC Central Warehouse', 'WH-GDG-01', 'Godown 7, APMC Yard, Ron Road', 'Gajendragad', 'Karnataka', '582114', 'Ramesh Kulkarni', '9845000002', 1, 1)
ON DUPLICATE KEY UPDATE name = VALUES(name);

-- Sample B2B Wholesale Products
INSERT INTO products (id, business_id, category_id, unit_id, sku, name, slug, hsn_code, gst_rate, short_description, lead_time_days, status) VALUES
(1, 1, 1, 10, 'KSR-RICE-25KG', 'Sona Masoori Steam Rice (25 kg Bag)', 'sona-masoori-steam-rice-25kg', '1006', 5.00, 'Aged Karnataka Sona Masoori rice for hotels & kirana stores', 1, 'active'),
(2, 1, 2, 2,  'KSR-OIL-15L',   'Refined Sunflower Oil (15 L Tin)',     'refined-sunflower-oil-15l-tin', '1512', 5.00, 'Commercial kitchen grade refined sunflower oil tin', 1, 'active'),
(3, 1, 3, 10, 'KSR-CHIL-10KG', 'Byadgi Whole Red Chilli (10 kg Bag)', 'byadgi-whole-red-chilli-10kg', '0904', 5.00, 'Authentic Gadag/Byadgi stemless red chilli bulk lot', 2, 'active')
ON DUPLICATE KEY UPDATE name = VALUES(name);

INSERT INTO wholesale_prices (id, product_id, variant_id, business_id, base_price, mrp, gst_rate, tax_inclusive, currency, is_active) VALUES
(1, 1, NULL, 1, 1320.00, 1550.00, 5.00, 0, 'INR', 1),
(2, 2, NULL, 1, 2150.00, 2450.00, 5.00, 0, 'INR', 1),
(3, 3, NULL, 1, 2800.00, 3200.00, 5.00, 0, 'INR', 1)
ON DUPLICATE KEY UPDATE base_price = VALUES(base_price);

INSERT INTO price_tiers (wholesale_price_id, min_qty, max_qty, unit_price, discount_percent) VALUES
(1, 5,   19,  1280.00, 3.03),
(1, 20,  49,  1240.00, 6.06),
(1, 50,  NULL,1190.00, 9.85),
(2, 5,   19,  2100.00, 2.33),
(2, 20,  NULL,2040.00, 5.12),
(3, 5,   14,  2700.00, 3.57),
(3, 15,  NULL,2580.00, 7.86);

INSERT INTO minimum_order_rules (product_id, variant_id, business_id, min_order_qty, qty_step, min_order_value, is_active) VALUES
(1, NULL, 1, 5, 1, NULL, 1),
(2, NULL, 1, 4, 1, NULL, 1),
(3, NULL, 1, 3, 1, NULL, 1);

INSERT INTO inventory (id, warehouse_id, business_id, product_id, variant_id, sku, qty_on_hand, qty_reserved, reorder_level) VALUES
(1, 1, 1, 1, NULL, 'KSR-RICE-25KG', 250, 0, 25),
(2, 1, 1, 2, NULL, 'KSR-OIL-15L',   120, 0, 15),
(3, 1, 1, 3, NULL, 'KSR-CHIL-10KG', 80,  0, 10)
ON DUPLICATE KEY UPDATE qty_on_hand = VALUES(qty_on_hand);
