<?php
// ============================================================================
// marketplace/install.php
// One-shot installer: creates/refreshes the marketplace database, applies
// database/schema.sql, then seeds realistic demo data + one login per role.
// Run once: php marketplace/install.php
// ============================================================================
declare(strict_types=1);

require_once __DIR__ . '/init.php';

$driver = MKT_DB_DRIVER;
echo "Installing KSR GURU JI marketplace ($driver)...\n";

$db   = getMarketplaceDB();
$db->exec("PRAGMA foreign_keys = OFF;");

$sql = file_get_contents(__DIR__ . '/database/schema.sql');

// Strip SQL comments, then split on semicolons
$sql = preg_replace('/--[^\r\n]*/', '', $sql);
$sql = preg_replace('/\/\/[^\r\n]*/', '', $sql);
$sql = preg_replace('/#.*/', '', $sql);
$statements = array_map('trim', preg_split('/;\s*(\r?\n|$)/', $sql));
$statements = array_filter($statements, fn($s) => $s !== '');

$applied = 0;
foreach ($statements as $stmt) {
    try {
        $db->exec($stmt);
        $applied++;
    } catch (Throwable $e) {
        // Ignore "already exists" style errors for idempotency, report others
        $msg = $e->getMessage();
        if (stripos($msg, 'already exists') === false && stripos($msg, 'duplicate') === false) {
            echo "  SKIP: " . substr($stmt, 0, 60) . "... -> " . $msg . "\n";
        }
    }
}
echo "Schema applied: $applied statements.\n";

// ---------------- Seed demo data ----------------
$seed = function (string $table, array $rows) use ($db): void {
    if (count($rows) === 0) {
        return;
    }
    // Idempotent: clear table first so re-runs don't hit unique constraints
    $db->exec("DELETE FROM $table");
    $cols   = array_keys($rows[0]);
    $placeholders = implode(',', array_fill(0, count($cols), '?'));
    $colList = implode(',', $cols);
    $stmt = $db->prepare("INSERT INTO $table ($colList) VALUES ($placeholders)");
    foreach ($rows as $row) {
        $stmt->execute(array_values($row));
    }
    echo "  Seeded $table: " . count($rows) . " rows.\n";
};

$now = date('Y-m-d H:i:s');

// ---- Users (one login per role) ----
$hashCust = password_hash('customer123', PASSWORD_DEFAULT);
$hashSell = password_hash('seller123', PASSWORD_DEFAULT);
$hashAdmin = password_hash('admin123', PASSWORD_DEFAULT);
$hashDlv = password_hash('delivery123', PASSWORD_DEFAULT);

$seed('users', [
    ['id' => 1, 'name' => 'Ramesh Customer', 'mobile' => '9876543210', 'email' => 'ramesh@example.com', 'password_hash' => $hashCust, 'role' => 'customer', 'status' => 'active', 'preferred_lang' => 'en', 'created_at' => $now, 'updated_at' => $now],
    ['id' => 2, 'name' => 'Sunita Seller', 'mobile' => '9876543211', 'email' => 'sunita@example.com', 'password_hash' => $hashSell, 'role' => 'seller', 'status' => 'active', 'preferred_lang' => 'kn', 'created_at' => $now, 'updated_at' => $now],
    ['id' => 3, 'name' => 'Admin User', 'mobile' => '9876543212', 'email' => 'admin@example.com', 'password_hash' => $hashAdmin, 'role' => 'admin', 'status' => 'active', 'preferred_lang' => 'en', 'created_at' => $now, 'updated_at' => $now],
    ['id' => 4, 'name' => 'Ravi Delivery', 'mobile' => '9876543213', 'email' => 'ravi@example.com', 'password_hash' => $hashDlv, 'role' => 'delivery', 'status' => 'active', 'preferred_lang' => 'kn', 'created_at' => $now, 'updated_at' => $now],
    ['id' => 5, 'name' => 'Ravi Kumar Seller', 'mobile' => '9876543214', 'email' => 'ravi.kumar@example.com', 'password_hash' => $hashSell, 'role' => 'seller', 'status' => 'active', 'preferred_lang' => 'kn', 'created_at' => $now, 'updated_at' => $now],
]);

// ---- Sellers ----
$seed('sellers', [
    ['id' => 1, 'user_id' => 2, 'owner_name' => 'Sunita Seller', 'business_name' => 'Sunita General Store', 'mobile' => '9876543211', 'email' => 'sunita@example.com', 'gst_number' => '29ABCDE1234F1Z5', 'pan_number' => 'ABCDE1234F', 'bank_account_name' => 'Sunita Seller', 'bank_account_number' => '123456789012', 'bank_ifsc' => 'SBIN0001234', 'bank_name' => 'State Bank of India', 'upi_id' => 'sunita@upi', 'commission_rate' => 5.00, 'approval_status' => 'approved', 'rejection_reason' => null, 'approved_by' => 3, 'approved_at' => $now, 'created_at' => $now, 'updated_at' => $now],
    ['id' => 2, 'user_id' => 5, 'owner_name' => 'Ravi Kumar', 'business_name' => 'Ravi Medicals', 'mobile' => '9876543214', 'email' => 'ravi.medicals@example.com', 'gst_number' => '', 'pan_number' => '', 'bank_account_name' => '', 'bank_account_number' => '', 'bank_ifsc' => '', 'bank_name' => '', 'upi_id' => '', 'commission_rate' => 5.00, 'approval_status' => 'pending', 'rejection_reason' => null, 'approved_by' => null, 'approved_at' => null, 'created_at' => $now, 'updated_at' => $now],
]);

// ---- Seller documents ----
$seed('seller_documents', [
    ['id' => 1, 'seller_id' => 1, 'doc_type' => 'gst_certificate', 'doc_number' => '29ABCDE1234F1Z5', 'file_path' => 'uploads/docs/seller1_gst.pdf', 'status' => 'verified', 'reviewed_by' => 3, 'reviewed_at' => $now],
    ['id' => 2, 'seller_id' => 1, 'doc_type' => 'shop_license', 'doc_number' => 'SL-001', 'file_path' => 'uploads/docs/seller1_license.pdf', 'status' => 'verified', 'reviewed_by' => 3, 'reviewed_at' => $now],
    ['id' => 3, 'seller_id' => 2, 'doc_type' => 'gst_certificate', 'doc_number' => '', 'file_path' => 'uploads/docs/seller2_gst.pdf', 'status' => 'pending', 'reviewed_by' => null, 'reviewed_at' => null],
]);

// ---- Shops ----
$seed('shops', [
    ['id' => 1, 'seller_id' => 1, 'shop_name' => 'Sunita General Store', 'slug' => 'sunita-general-store', 'tagline' => 'Daily needs at fair prices', 'description' => 'Groceries, household items and daily needs in Gajendragad.', 'logo_path' => 'uploads/shops/sunita-logo.png', 'banner_path' => 'uploads/shops/sunita-banner.jpg', 'address' => 'Main Road, Gajendragad, Karnataka 582114', 'city' => 'Gajendragad', 'pincode' => '582114', 'delivery_locations' => '582114', 'category_ids' => '1,2,3', 'is_active' => 1, 'rating_avg' => 4.50, 'created_at' => $now, 'updated_at' => $now],
]);

// ---- Categories ----
$seed('categories', [
    ['id' => 1, 'name' => 'Groceries', 'name_kn' => 'ಅನ್ನذية', 'slug' => 'groceries', 'icon' => '🛒', 'image_path' => null, 'sort_order' => 1, 'is_active' => 1, 'created_at' => $now],
    ['id' => 2, 'name' => 'Household', 'name_kn' => 'ಮನೆ', 'slug' => 'household', 'icon' => '🏠', 'image_path' => null, 'sort_order' => 2, 'is_active' => 1, 'created_at' => $now],
    ['id' => 3, 'name' => 'Personal Care', 'name_kn' => 'ವ್ಯಕ್ತಿಕರತ್ಯ', 'slug' => 'personal-care', 'icon' => '🧴', 'image_path' => null, 'sort_order' => 3, 'is_active' => 1, 'created_at' => $now],
    ['id' => 4, 'name' => 'Medicines', 'name_kn' => 'ಔಷಧಿ', 'slug' => 'medicines', 'icon' => '💊', 'image_path' => null, 'sort_order' => 4, 'is_active' => 1, 'created_at' => $now],
    ['id' => 5, 'name' => 'Stationery', 'name_kn' => 'ಲಿಖನ', 'slug' => 'stationery', 'icon' => '✏️', 'image_path' => null, 'sort_order' => 5, 'is_active' => 1, 'created_at' => $now],
]);

// ---- Products ----
$seed('products', [
    ['id' => 1, 'seller_id' => 1, 'shop_id' => 1, 'category_id' => 1, 'name' => 'Sona Masoori Rice 5kg', 'name_kn' => '', 'slug' => 'sona-masoori-rice-5kg', 'description' => 'Premium Sona Masoori rice, ideal for daily meals.', 'description_kn' => '', 'sku' => 'RICE-SM-5KG', 'barcode' => '', 'selling_price' => 420.00, 'mrp' => 450.00, 'wholesale_price' => 400.00, 'wholesale_min_qty' => 10, 'unit' => '5 kg pack', 'offer_label' => null, 'offer_percent' => 0.00, 'update_frequency' => 'as_needed', 'is_active' => 1, 'approval_status' => 'approved', 'is_trending' => 1, 'sales_count' => 120, 'rating_avg' => 4.60, 'created_at' => $now, 'updated_at' => $now],
    ['id' => 2, 'seller_id' => 1, 'shop_id' => 1, 'category_id' => 1, 'name' => 'Toor Dal 1kg', 'name_kn' => '', 'slug' => 'toor-dal-1kg', 'description' => 'Polished toor dal for everyday cooking.', 'description_kn' => '', 'sku' => 'DAL-TOD-1KG', 'barcode' => '', 'selling_price' => 110.00, 'mrp' => 120.00, 'wholesale_price' => 105.00, 'wholesale_min_qty' => 10, 'unit' => '1 kg pack', 'offer_label' => null, 'offer_percent' => 0.00, 'update_frequency' => 'as_needed', 'is_active' => 1, 'approval_status' => 'approved', 'is_trending' => 1, 'sales_count' => 95, 'rating_avg' => 4.50, 'created_at' => $now, 'updated_at' => $now],
    ['id' => 3, 'seller_id' => 1, 'shop_id' => 1, 'category_id' => 1, 'name' => 'Cooking Oil 1L', 'name_kn' => '', 'slug' => 'cooking-oil-1l', 'description' => 'Refined sunflower cooking oil 1 litre pouch.', 'description_kn' => '', 'sku' => 'OIL-SUN-1L', 'barcode' => '', 'selling_price' => 140.00, 'mrp' => 150.00, 'wholesale_price' => 132.00, 'wholesale_min_qty' => 10, 'unit' => '1 litre pack', 'offer_label' => null, 'offer_percent' => 0.00, 'update_frequency' => 'as_needed', 'is_active' => 1, 'approval_status' => 'approved', 'is_trending' => 0, 'sales_count' => 60, 'rating_avg' => 4.40, 'created_at' => $now, 'updated_at' => $now],
    ['id' => 4, 'seller_id' => 1, 'shop_id' => 1, 'category_id' => 2, 'name' => 'Laundry Detergent 1kg', 'name_kn' => '', 'slug' => 'laundry-detergent-1kg', 'description' => 'Matic front-load detergent powder 1 kg.', 'description_kn' => '', 'sku' => 'DET-MAT-1KG', 'barcode' => '', 'selling_price' => 180.00, 'mrp' => 200.00, 'wholesale_price' => 170.00, 'wholesale_min_qty' => 10, 'unit' => '1 kg pack', 'offer_label' => null, 'offer_percent' => 0.00, 'update_frequency' => 'as_needed', 'is_active' => 1, 'approval_status' => 'approved', 'is_trending' => 0, 'sales_count' => 45, 'rating_avg' => 4.30, 'created_at' => $now, 'updated_at' => $now],
    ['id' => 5, 'seller_id' => 1, 'shop_id' => 1, 'category_id' => 3, 'name' => 'Bathing Soap 4pc', 'name_kn' => '', 'slug' => 'bathing-soap-4pc', 'description' => 'Pack of 4 bathing soaps.', 'description_kn' => '', 'sku' => 'SOAP-BTH-4PC', 'barcode' => '', 'selling_price' => 60.00, 'mrp' => 80.00, 'wholesale_price' => 55.00, 'wholesale_min_qty' => 10, 'unit' => 'pack of 4', 'offer_label' => null, 'offer_percent' => 0.00, 'update_frequency' => 'as_needed', 'is_active' => 1, 'approval_status' => 'approved', 'is_trending' => 1, 'sales_count' => 200, 'rating_avg' => 4.70, 'created_at' => $now, 'updated_at' => $now],
    ['id' => 6, 'seller_id' => 1, 'shop_id' => 1, 'category_id' => 4, 'name' => 'Paracetamol 500mg 10tab', 'name_kn' => '', 'slug' => 'paracetamol-500mg-10tab', 'description' => 'Paracetamol tablets for fever and pain relief.', 'description_kn' => '', 'sku' => 'MED-PAR-500', 'barcode' => '', 'selling_price' => 25.00, 'mrp' => 30.00, 'wholesale_price' => 22.00, 'wholesale_min_qty' => 10, 'unit' => 'strip of 10', 'offer_label' => null, 'offer_percent' => 0.00, 'update_frequency' => 'as_needed', 'is_active' => 1, 'approval_status' => 'approved', 'is_trending' => 0, 'sales_count' => 300, 'rating_avg' => 4.80, 'created_at' => $now, 'updated_at' => $now],
    ['id' => 7, 'seller_id' => 1, 'shop_id' => 1, 'category_id' => 5, 'name' => 'Ball Pen (Blue) 10pc', 'name_kn' => '', 'slug' => 'ball-pen-blue-10pc', 'description' => 'Smooth blue ball pens, pack of 10.', 'description_kn' => '', 'sku' => 'PEN-BLU-10PC', 'barcode' => '', 'selling_price' => 50.00, 'mrp' => 60.00, 'wholesale_price' => 45.00, 'wholesale_min_qty' => 10, 'unit' => 'pack of 10', 'offer_label' => null, 'offer_percent' => 0.00, 'update_frequency' => 'as_needed', 'is_active' => 1, 'approval_status' => 'approved', 'is_trending' => 0, 'sales_count' => 150, 'rating_avg' => 4.20, 'created_at' => $now, 'updated_at' => $now],
]);

// ---- Product images ----
$seed('product_images', [
    ['id' => 1, 'product_id' => 1, 'seller_id' => 1, 'image_path' => 'uploads/products/rice-5kg.jpg', 'is_primary' => 1, 'sort_order' => 1, 'created_at' => $now],
    ['id' => 2, 'product_id' => 2, 'seller_id' => 1, 'image_path' => 'uploads/products/toor-dal.jpg', 'is_primary' => 1, 'sort_order' => 1, 'created_at' => $now],
    ['id' => 3, 'product_id' => 3, 'seller_id' => 1, 'image_path' => 'uploads/products/cooking-oil.jpg', 'is_primary' => 1, 'sort_order' => 1, 'created_at' => $now],
    ['id' => 4, 'product_id' => 4, 'seller_id' => 1, 'image_path' => 'uploads/products/detergent.jpg', 'is_primary' => 1, 'sort_order' => 1, 'created_at' => $now],
    ['id' => 5, 'product_id' => 5, 'seller_id' => 1, 'image_path' => 'uploads/products/soap-4pc.jpg', 'is_primary' => 1, 'sort_order' => 1, 'created_at' => $now],
    ['id' => 6, 'product_id' => 6, 'seller_id' => 1, 'image_path' => 'uploads/products/paracetamol.jpg', 'is_primary' => 1, 'sort_order' => 1, 'created_at' => $now],
    ['id' => 7, 'product_id' => 7, 'seller_id' => 1, 'image_path' => 'uploads/products/ball-pen.jpg', 'is_primary' => 1, 'sort_order' => 1, 'created_at' => $now],
]);

// ---- Price history ----
$rows = [];
foreach ([1, 2, 3, 4, 5, 6, 7] as $pid) {
    $rows[] = ['id' => null, 'product_id' => $pid, 'seller_id' => 1, 'old_price' => 0.00, 'new_price' => 100.00, 'old_wholesale' => null, 'new_wholesale' => null, 'changed_by' => 2, 'reason' => 'Initial price set', 'created_at' => $now];
}
$seed('price_history', $rows);

// ---- Platform config ----
$seed('platform_config', [
    ['config_key' => 'platform_charge_per_product', 'config_value' => '5.00', 'description' => '₹5 per-product platform charge.', 'updated_by' => 3, 'updated_at' => $now],
    ['config_key' => 'delivery_flat_gajendragad', 'config_value' => '15.00', 'description' => 'Flat delivery fee within Gajendragad.', 'updated_by' => 3, 'updated_at' => $now],
    ['config_key' => 'delivery_outside_fee_per_km', 'config_value' => '10.00', 'description' => 'Per-km delivery fee outside Gajendragad.', 'updated_by' => 3, 'updated_at' => $now],
    ['config_key' => 'gajendragad_pincodes', 'config_value' => '582114', 'description' => 'Comma-separated Gajendragad pincodes.', 'updated_by' => 3, 'updated_at' => $now],
    ['config_key' => 'notes', 'config_value' => 'Only ₹5 per-product platform charge applies.', 'description' => 'Platform policy note.', 'updated_by' => 3, 'updated_at' => $now],
]);

// ---- Inventory ----
$seed('inventory', [
    ['id' => 1, 'product_id' => 1, 'seller_id' => 1, 'shop_id' => 1, 'stock_qty' => 50, 'reserved_qty' => 0, 'low_stock_alert' => 5, 'updated_at' => $now],
    ['id' => 2, 'product_id' => 2, 'seller_id' => 1, 'shop_id' => 1, 'stock_qty' => 40, 'reserved_qty' => 0, 'low_stock_alert' => 5, 'updated_at' => $now],
    ['id' => 3, 'product_id' => 3, 'seller_id' => 1, 'shop_id' => 1, 'stock_qty' => 30, 'reserved_qty' => 0, 'low_stock_alert' => 5, 'updated_at' => $now],
    ['id' => 4, 'product_id' => 4, 'seller_id' => 1, 'shop_id' => 1, 'stock_qty' => 25, 'reserved_qty' => 0, 'low_stock_alert' => 5, 'updated_at' => $now],
    ['id' => 5, 'product_id' => 5, 'seller_id' => 1, 'shop_id' => 1, 'stock_qty' => 60, 'reserved_qty' => 0, 'low_stock_alert' => 5, 'updated_at' => $now],
    ['id' => 6, 'product_id' => 6, 'seller_id' => 1, 'shop_id' => 1, 'stock_qty' => 100, 'reserved_qty' => 0, 'low_stock_alert' => 5, 'updated_at' => $now],
    ['id' => 7, 'product_id' => 7, 'seller_id' => 1, 'shop_id' => 1, 'stock_qty' => 80, 'reserved_qty' => 0, 'low_stock_alert' => 5, 'updated_at' => $now],
]);

echo "Demo data seeded.\n";
echo "\n=== Demo logins ===\n";
echo "Customer : 9876543210 / customer123\n";
echo "Seller   : 9876543211 / seller123\n";
echo "Admin    : 9876543212 / admin123\n";
echo "Delivery : 9876543213 / delivery123\n";
echo "\nInstall complete.\n";
