<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/b2b_notifications.php';
require_once dirname(__DIR__) . '/admin/inc/whatsapp/CloudApiWhatsAppProvider.php';
require_once dirname(__DIR__) . '/admin/inc/page_permissions.php';

$tests = 0;
$failed = 0;
$assert = static function (string $name, bool $ok, string $detail = '') use (&$tests, &$failed): void {
    $tests++;
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $name . ($ok || $detail === '' ? '' : ' — ' . $detail) . PHP_EOL;
    if (!$ok) {
        $failed++;
    }
};

$tempFiles = [];
$makeTempFile = static function (string $prefix) use (&$tempFiles): string {
    $path = tempnam(sys_get_temp_dir(), $prefix);
    if ($path === false) {
        throw new RuntimeException('Could not allocate temporary test file.');
    }
    $tempFiles[] = $path;
    return $path;
};

try {
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    ksrB2bEnsureSchema($pdo);

    // 1. Detailed 10k-shop registration + anti-spoofing + explicit opt-in
    $registration = ksrB2bSaveShopRegistration($pdo, 9001, [
        'business_name'       => 'Test Local Shop',
        'owner_name'          => 'Test Owner',
        'contact_name'        => 'Test Owner',
        'phone'               => '9876543210',
        'whatsapp_number'     => '9876543210',
        'email'               => 'owner@example.test',
        'address'             => '1 Test Street',
        'city'                => 'Gadag',
        'state'               => 'Karnataka',
        'pincode'             => '582101',
        'shop_category'       => 'Grocery',
        'shop_type'           => 'wholesaler',
        'gst_number'          => '29ABCDE1234F1Z5',
        'pan_number'          => 'ABCDE1234F',
        'fssai_number'        => '11223344556677',
        'bank_account_holder' => 'Test Owner',
        'bank_account_number' => '998877665544',
        'bank_ifsc'           => 'SBIN0001234',
        'bank_name'           => 'State Bank',
        'upi_id'              => 'testshop@upi',
        'delivery_radius_km'  => '25',
        'min_order_amount'    => '500',
        'preferences_submitted' => '1',
        // Spoofed privileged fields that must be ignored
        'approved'            => 1,
        'kyc_status'          => 'approved',
        'user_id'             => 9999,
    ]);
    $shopId = (int)($registration['shop']['id'] ?? 0);
    $assert(
        'Detailed registration strips spoofed approved/kyc_status/user_id',
        !empty($registration['ok'])
            && (int)$registration['shop']['approved'] === 0
            && ($registration['shop']['kyc_status'] ?? '') === 'submitted'
            && (int)$registration['shop']['user_id'] === 9001
            && ($registration['shop']['pan_number'] ?? '') === 'ABCDE1234F'
    );
    $assert('Registration requires explicit WhatsApp opt-in', (int)$registration['shop']['whatsapp_opt_in'] === 0);

    $unapproved = ksrB2bSendOwnerDigest($pdo, $registration['shop'], 'daily', ['reference_date' => '2026-12-12', 'dry_run' => true]);
    $assert('Unapproved shops are skipped by digest dispatch', ($unapproved['status'] ?? '') === 'skipped_unapproved');

    // 2. Review workflow + revocation sync (both ksrB2bAdminReviewShop and legacy approved=0)
    $underReview = ksrB2bAdminReviewShop($pdo, $shopId, 'under_review', 'Verifying GST');
    $approved    = ksrB2bAdminReviewShop($pdo, $shopId, 'approved');
    $assert(
        'Admin review handles under_review and approved states cleanly',
        !empty($underReview['ok'])
            && ($underReview['shop']['kyc_status'] ?? '') === 'under_review'
            && (int)$underReview['shop']['approved'] === 0
            && !empty($approved['ok'])
            && (int)$approved['shop']['approved'] === 1
            && ($approved['shop']['kyc_status'] ?? '') === 'approved'
            && ($approved['shop']['rejection_reason'] ?? null) === ''
    );

    $revoked = ksrB2bAdminReviewShop($pdo, $shopId, 'rejected', 'Revoked by admin');
    $afterRevokedSave = ksrB2bSaveShopRegistration($pdo, 9001, [
        'business_name' => 'Test Local Shop',
        'owner_name'    => 'Test Owner',
        'contact_name'  => 'Test Owner',
        'phone'         => '9876543210',
        'address'       => '1 Test Street',
        'city'          => 'Gadag',
        'pincode'       => '582101',
    ]);
    // Simulate legacy admin/b2b.php setting approved=0 without resetting kyc_status
    $pdo->prepare("UPDATE b2b_customers SET approved = 1, kyc_status = 'approved' WHERE id = ?")->execute([$shopId]);
    $pdo->prepare("UPDATE b2b_customers SET approved = 0 WHERE id = ?")->execute([$shopId]);
    $afterLegacyRevokeSave = ksrB2bSaveShopRegistration($pdo, 9001, [
        'business_name' => 'Test Local Shop',
        'owner_name'    => 'Test Owner',
        'contact_name'  => 'Test Owner',
        'phone'         => '9876543210',
        'address'       => '1 Test Street Updated',
        'city'          => 'Gadag',
        'pincode'       => '582101',
    ]);
    $assert(
        'Revoked shops cannot self-reapprove via ksrB2bSaveShopRegistration()',
        !empty($revoked['ok'])
            && (int)$revoked['shop']['approved'] === 0
            && (int)$afterRevokedSave['shop']['approved'] === 0
            && (int)$afterLegacyRevokeSave['shop']['approved'] === 0
            && ($afterLegacyRevokeSave['shop']['kyc_status'] ?? '') === 'submitted'
    );

    $pdoLegacy = new PDO('sqlite::memory:');
    $pdoLegacy->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdoLegacy->exec("CREATE TABLE b2b_customers (
        id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INT NOT NULL, business_name VARCHAR(150) NOT NULL,
        gst_number VARCHAR(20) NULL, contact_name VARCHAR(100) NOT NULL, phone VARCHAR(15) NOT NULL,
        email VARCHAR(150) NULL, address TEXT NOT NULL, city VARCHAR(80) NOT NULL,
        state VARCHAR(80) NOT NULL DEFAULT 'Karnataka', pincode VARCHAR(10) NOT NULL,
        approved INTEGER NOT NULL DEFAULT 0, kyc_status TEXT NOT NULL DEFAULT 'approved', created_at TEXT NOT NULL DEFAULT (datetime('now'))
    )");
    $pdoLegacy->exec("CREATE TABLE b2b_order_items (
        id INTEGER PRIMARY KEY AUTOINCREMENT, order_id INT NOT NULL, product_id INT NULL,
        product_name VARCHAR(200) NOT NULL, unit_price DECIMAL(10,2) NOT NULL, qty INT NOT NULL, total DECIMAL(12,2) NOT NULL
    )");
    $pdoLegacy->exec("INSERT INTO b2b_customers (user_id, business_name, contact_name, phone, address, city, pincode, approved, kyc_status)
        VALUES (1, 'Revoked Legacy', 'Owner', '9876543210', 'Addr', 'Gadag', '582101', 0, 'approved')");
    ksrB2bEnsureSchema($pdoLegacy);
    $legacyApproved = (int)$pdoLegacy->query("SELECT approved FROM b2b_customers WHERE id = 1")->fetchColumn();
    $assert(
        'Schema ensure preserves approved=0 on revoked rows and adds seller_shop_id',
        $legacyApproved === 0 && in_array('seller_shop_id', ksrB2bTableColumns($pdoLegacy, 'b2b_order_items'), true)
    );

    $approved = ksrB2bAdminReviewShop($pdo, $shopId, 'approve');
    $assert('Admin approval re-publishes the shop', !empty($approved['ok']) && (int)$approved['shop']['approved'] === 1);

    // 3. CSV template & bulk import + strict bool parser + simultaneous tags + partial upsert preservation
    $csv = $makeTempFile('ksr_b2b_tpl_');
    file_put_contents($csv, ksrB2bGenerateCsvTemplate());
    $import = ksrB2bImportProductsCsv($pdo, $shopId, $csv, 'test-products.csv');
    $assert('CSV template imports both products', !empty($import['ok']) && (int)$import['imported_rows'] === 2 && (int)$import['failed_rows'] === 0);

    $items = ksrB2bListOwnerProducts($pdo, $shopId, [], 1, 10);
    $flags = array_map(static fn(array $p): array => [(int)$p['is_unique'], (int)$p['is_best_seller']], $items['items']);
    $assert(
        'CSV import preserves unique and best-seller tags',
        (int)$items['total'] === 2
            && count(array_filter($flags, static fn(array $f): bool => $f[0] === 1)) === 1
            && count(array_filter($flags, static fn(array $f): bool => $f[1] === 1)) === 1
    );

    $boolOk = ksrB2bParseBool('false') === 0
        && ksrB2bParseBool('no') === 0
        && ksrB2bParseBool('0') === 0
        && ksrB2bParseBool('off') === 0
        && ksrB2bParseBool('') === 0
        && ksrB2bParseBool('true') === 1
        && ksrB2bParseBool('yes') === 1
        && ksrB2bParseBool('1') === 1
        && ksrB2bParseBool('on') === 1;
    $assert('ksrB2bParseBool handles string booleans strictly', $boolOk);

    $dualSave = ksrB2bSaveShopProduct($pdo, $shopId, [
        'product_name'      => 'Dual Flag Signature Masala',
        'sku'               => 'DUAL-001',
        'brand'             => 'Gadag Heritage',
        'category'          => 'Spices',
        'description'       => 'Single-origin cold ground spice blend',
        'selling_price'     => '150.00',
        'mrp'               => '180.00',
        'wholesale_min_qty' => '5',
        'wholesale_price'   => '125.00',
        'stock'             => '30',
        'is_unique'         => '1',
        'is_best_seller'    => '1',
    ]);
    $dualId = (int)($dualSave['id'] ?? 0);
    $falseFlagSave = ksrB2bSaveShopProduct($pdo, $shopId, [
        'product_name'   => 'Standard Crystal Salt',
        'sku'            => 'STD-001',
        'selling_price'  => '22.00',
        'stock'          => '40',
        'is_unique'      => 'false',
        'is_best_seller' => 'no',
    ]);
    $stdId = (int)($falseFlagSave['id'] ?? 0);
    $assert(
        'Product supports simultaneous is_unique + is_best_seller and string false/no flags',
        !empty($dualSave['ok'])
            && (int)$dualSave['product']['is_unique'] === 1
            && (int)$dualSave['product']['is_best_seller'] === 1
            && !empty($falseFlagSave['ok'])
            && (int)$falseFlagSave['product']['is_unique'] === 0
            && (int)$falseFlagSave['product']['is_best_seller'] === 0
    );

    $csvPartial = $makeTempFile('ksr_b2b_part_');
    file_put_contents($csvPartial, "sku,product_name,selling_price,stock\nDUAL-001,Dual Flag Signature Masala Pro,160.00,25\nBAD-ROW,Broken Item,0,10\n");
    $partialImport = ksrB2bImportProductsCsv($pdo, $shopId, $csvPartial, 'partial-upsert.csv');
    $dualAfterCsv  = ksrB2bGetShopProductForOwner($pdo, $shopId, $dualId);
    $assert(
        'CSV SKU upsert preserves omitted flags/metadata and returns errors + error_summary',
        !empty($partialImport['ok'])
            && (int)$partialImport['updated_rows'] === 1
            && (int)$partialImport['failed_rows'] === 1
            && !empty($partialImport['errors'])
            && trim((string)($partialImport['error_summary'] ?? '')) !== ''
            && $dualAfterCsv !== null
            && (int)$dualAfterCsv['is_unique'] === 1
            && (int)$dualAfterCsv['is_best_seller'] === 1
            && ($dualAfterCsv['brand'] ?? '') === 'Gadag Heritage'
            && ($dualAfterCsv['category'] ?? '') === 'Spices'
            && ($dualAfterCsv['description'] ?? '') === 'Single-origin cold ground spice blend'
            && (float)$dualAfterCsv['mrp'] === 180.0
            && (int)$dualAfterCsv['wholesale_min_qty'] === 5
            && (float)$dualAfterCsv['wholesale_price'] === 125.0
    );

    // 4. Strict tenant isolation (read / update / delete)
    $other = ksrB2bSaveShopRegistration($pdo, 9002, [
        'business_name' => 'Other Shop',
        'owner_name'    => 'Other Owner',
        'contact_name'  => 'Other Owner',
        'phone'         => '9123456780',
        'address'       => '2 Test Street',
        'city'          => 'Gadag',
        'pincode'       => '582101',
        'preferences_submitted' => '1',
    ]);
    $otherShopId = (int)($other['shop']['id'] ?? 0);
    $crossRead   = ksrB2bGetShopProductForOwner($pdo, $otherShopId, $dualId);
    $crossEdit   = ksrB2bSaveShopProduct($pdo, $otherShopId, ['product_name' => 'Unauthorized update', 'selling_price' => '1.00'], null, $dualId);
    $crossDelete = ksrB2bDeleteShopProduct($pdo, $otherShopId, $dualId);
    $ownerDelete = ksrB2bDeleteShopProduct($pdo, $shopId, $stdId);
    $assert(
        'Owners cannot read, edit, or delete another shop product (while owner delete works)',
        $crossRead === null && empty($crossEdit['ok']) && $crossDelete === false && $ownerDelete === true
    );

    // 5. Public catalogue & sensitive field stripping
    foreach ($items['items'] as $itemRow) {
        ksrB2bAdminReviewProduct($pdo, (int)$itemRow['id'], 'approve');
    }
    ksrB2bAdminReviewProduct($pdo, $dualId, 'approve');
    $public = ksrB2bListPublicShopProducts($pdo, ['shop_id' => $shopId, 'tag' => 'unique'], 1, 10);
    $pubShops = ksrB2bListApprovedShops($pdo, ['city' => 'Gadag'], 1, 10);
    $sensitiveShopKeys = ['bank_account_number', 'bank_ifsc', 'pan_number', 'upi_id', 'bank_account_holder', 'bank_name', 'rejection_reason'];
    $sensitiveProdKeys = ['bank_account_number', 'bank_ifsc', 'pan_number', 'upi_id', 'bank_account_holder', 'bank_name'];
    $noSensitiveInShop = !empty($pubShops['items'][0]);
    $noSensitiveInProd = !empty($public['items'][0]) && empty($public['items'][0]['rejection_reason']);
    foreach ($sensitiveShopKeys as $sKey) {
        if ($noSensitiveInShop && array_key_exists($sKey, $pubShops['items'][0])) {
            $noSensitiveInShop = false;
        }
    }
    foreach ($sensitiveProdKeys as $sKey) {
        if ($noSensitiveInProd && array_key_exists($sKey, $public['items'][0])) {
            $noSensitiveInProd = false;
        }
    }
    $assert('Approved unique listings appear in public catalogue (count=2)', (int)$public['total'] === 2);
    $assert('Public shop and product responses strip bank/PAN/UPI/rejection_reason fields', $noSensitiveInShop && $noSensitiveInProd);

    // 6. Product views, order placement, stock decrement, seller attribution, and buyer-order exclusion
    ksrB2bRecordShopProductView($pdo, $dualId);
    $viewedProd = ksrB2bGetShopProductForOwner($pdo, $shopId, $dualId);
    $assert('ksrB2bRecordShopProductView() increments views_count for approved active product', (int)($viewedProd['views_count'] ?? 0) === 1);

    $today = date('Y-m-d');
    $spoofBuyerShop = ksrB2bPlaceShopOrder($pdo, 9502, $otherShopId, $dualId, 1);
    $retailOrder    = ksrB2bPlaceShopOrder($pdo, 9501, null, $dualId, 2);
    $wholesaleOrder = ksrB2bPlaceShopOrder($pdo, 9002, $otherShopId, $dualId, 5);
    $afterOrders    = ksrB2bGetShopProductForOwner($pdo, $shopId, $dualId);
    $itemAttrib     = !empty($wholesaleOrder['order_id'])
        ? $pdo->query('SELECT seller_shop_id, b2b_customer_id, b2b_shop_product_id FROM b2b_order_items WHERE order_id = ' . (int)$wholesaleOrder['order_id'])->fetch()
        : [];

    $assert(
        'ksrB2bPlaceShopOrder() enforces buyerShopId ownership, decrements stock, applies wholesale tier, attributes seller_shop_id, and tracks sales_count',
        empty($spoofBuyerShop['ok'])
            && !empty($retailOrder['ok'])
            && (float)$retailOrder['unit_price'] === 160.0
            && (float)$retailOrder['total'] === 320.0
            && !empty($wholesaleOrder['ok'])
            && (float)$wholesaleOrder['unit_price'] === 125.0
            && (float)$wholesaleOrder['total'] === 625.0
            && (int)($afterOrders['stock'] ?? 0) === 18
            && (int)($afterOrders['sales_count'] ?? 0) === 7
            && (int)($itemAttrib['seller_shop_id'] ?? 0) === $shopId
            && (int)($itemAttrib['b2b_customer_id'] ?? 0) === $shopId
            && (int)($itemAttrib['b2b_shop_product_id'] ?? 0) === $dualId
    );

    // Insert a wholesale PURCHASE order where $shopId is the BUYER (b2b_customer_id = $shopId), NOT seller
    $pdo->prepare("INSERT INTO b2b_orders (b2b_customer_id, user_id, order_number, status, subtotal, delivery_charge, total, created_at)
        VALUES (?, 9001, 'B2B-BUYER-ONLY-01', 'confirmed', 5000.00, 0, 5000.00, ?)")
        ->execute([$shopId, $today . ' 10:00:00']);
    $buyerOrderId = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO b2b_order_items (order_id, product_id, b2b_shop_product_id, b2b_customer_id, seller_shop_id, product_name, unit_price, qty, total)
        VALUES (?, 1, NULL, ?, ?, 'Wholesale Supply Bought By Shop', 500.00, 10, 5000.00)")
        ->execute([$buyerOrderId, $otherShopId, $otherShopId]);

    $sellerMetrics = ksrB2bBuildOwnerDigestMetrics($pdo, $shopId, 'daily', $today, 'current');
    $assert(
        'ksrB2bBuildOwnerDigestMetrics() aggregates seller b2b_order_items and excludes buyer purchases',
        (int)$sellerMetrics['orders_count'] === 2 && abs((float)$sellerMetrics['gross_sales'] - 945.0) < 0.01
    );

    // 7. Period windows (current vs completed), opt-out, dedup & CloudApi template sanitization
    $pdo->prepare('UPDATE b2b_customers SET whatsapp_opt_in = 1, notify_daily = 1 WHERE id = ?')->execute([$shopId]);
    $shop = ksrB2bFindShopById($pdo, $shopId);
    $dailyCurrent    = ksrB2bResolvePeriodWindow('daily', '2026-03-31', 'current');
    $dailyCompleted  = ksrB2bResolvePeriodWindow('daily', '2026-03-31', 'completed');
    $weeklyCurrent   = ksrB2bResolvePeriodWindow('weekly', '2026-03-31', 'current');
    $weeklyCompleted = ksrB2bResolvePeriodWindow('weekly', '2026-03-31', 'completed');
    $monthlyCurrent  = ksrB2bResolvePeriodWindow('monthly', '2026-03-31', 'current');
    $monthlyComplete = ksrB2bResolvePeriodWindow('monthly', '2026-03-31', 'completed');
    $assert(
        'Daily, weekly, and monthly current vs completed reporting windows resolve cleanly',
        $dailyCurrent['period_key'] === '2026-03-31'
            && $dailyCompleted['period_key'] === '2026-03-30'
            && $weeklyCurrent['period_key'] === '2026-W14'
            && $weeklyCompleted['period_key'] === '2026-W13'
            && $monthlyCurrent['period_key'] === '2026-03'
            && $monthlyComplete['period_key'] === '2026-02'
    );

    $preview = ksrB2bSendOwnerDigest($pdo, $shop, 'daily', ['reference_date' => '2026-12-12', 'dry_run' => true]);
    $assert('Digest dry run returns metrics and shop message', ($preview['status'] ?? '') === 'dry_run' && !empty($preview['metrics']) && str_contains((string)$preview['message'], 'Test Local Shop'));

    $pdo->prepare('UPDATE b2b_customers SET whatsapp_opt_in = 0 WHERE id = ?')->execute([$shopId]);
    $optedOut = ksrB2bSendOwnerDigest($pdo, ksrB2bFindShopById($pdo, $shopId), 'daily', ['reference_date' => '2026-12-12', 'dry_run' => true]);
    $assert('Opted-out owners receive no digest', ($optedOut['status'] ?? '') === 'skipped_opted_out');

    $pdo->prepare('UPDATE b2b_customers SET whatsapp_opt_in = 1, notify_daily = 1 WHERE id = ?')->execute([$shopId]);
    $shop = ksrB2bFindShopById($pdo, $shopId);
    $provider = new class implements WhatsAppProviderInterface {
        public function sendMessage(string $to, string $message): bool { return $to === '919876543210' && $message !== ''; }
        public function sendOtp(string $to, string $code): bool { return false; }
        public function name(): string { return 'test'; }
    };
    $sent = ksrB2bSendOwnerDigest($pdo, $shop, 'daily', ['reference_date' => '2026-12-12', 'provider' => $provider]);
    $duplicate = ksrB2bSendOwnerDigest($pdo, $shop, 'daily', ['reference_date' => '2026-12-12', 'provider' => $provider]);
    $uniqDbBlocked = false;
    try {
        $pdo->prepare("INSERT INTO b2b_owner_notification_logs (b2b_customer_id, period_type, period_key, channel, delivery_status) VALUES (?, 'daily', '2026-12-12', 'whatsapp', 'sent')")
            ->execute([$shopId]);
    } catch (PDOException $e) {
        $uniqDbBlocked = true;
    }
    $assert(
        'Digest delivery is logged and duplicate sends are prevented by app & uniq_b2b_notif_period',
        ($sent['status'] ?? '') === 'sent' && ($duplicate['status'] ?? '') === 'skipped_duplicate' && $uniqDbBlocked
    );

    $bell = $pdo->query('SELECT link FROM notifications WHERE user_id = 9001 ORDER BY id DESC LIMIT 1')->fetchColumn();
    $assert('Successful digest creates owner portal notification', $bell === '/b2b/owner.php');

    $captured = null;
    $cloud = new CloudApiWhatsAppProvider('123456789', 'test-token', 'v25.0', 'otp_template', 'en_US', static function ($url, $headers, $payload, $method) use (&$captured): array {
        $captured = $payload;
        return ['status' => 200, 'body' => '{"messages":[{"id":"wamid.test"}]}'];
    }, 'b2b_owner_digest', 'en_US');
    $multilineDigest = "*KSR GURU JI - Shop Update*\r\nPeriod: Daily\t(12 Dec 2026)\n\nShop: Test      Local Shop\nOrders: 2 | Sales: Rs. 945.00";
    $templateSent = $cloud->sendDigestMessage('919876543210', $multilineDigest);
    $paramText = (string)($captured['template']['components'][0]['parameters'][0]['text'] ?? '');
    $assert(
        'CloudApiWhatsAppProvider collapses multiline digest body to zero newlines/tabs and <=4 spaces',
        $templateSent
            && ($captured['template']['name'] ?? '') === 'b2b_owner_digest'
            && $paramText !== ''
            && preg_match('/[\r\n\t]/', $paramText) === 0
            && preg_match('/ {5,}/', $paramText) === 0
            && str_contains($paramText, ' | ')
    );

    // 8. Admin RBAC permission mapping check for b2b-marketplace & b2b
    $readonlyPerms = ['customers.view'];
    $assert(
        'Admin RBAC maps b2b-marketplace to customers.view and blocks read-only write actions',
        admin_page_permission('b2b-marketplace') === 'customers.view'
            && admin_action_permission('review_shop', 'b2b-marketplace') === 'customers.edit'
            && admin_action_permission('review_product', 'b2b-marketplace') === 'customers.edit'
            && admin_action_permission('send_digest', 'b2b-marketplace') === 'customers.edit'
            && admin_page_requires_edit_for_post('b2b-marketplace') === true
            && admin_action_permission('edit', 'b2b-marketplace') === 'customers.edit'
            && !in_array(admin_action_permission('review_shop', 'b2b-marketplace'), $readonlyPerms, true)
    );
} catch (Throwable $e) {
    $tests++;
    $failed++;
    echo '[FAIL] B2B integration setup/execution — ' . get_class($e) . ': ' . $e->getMessage() . PHP_EOL;
} finally {
    foreach ($tempFiles as $tmpPath) {
        if (is_file($tmpPath)) {
            @unlink($tmpPath);
        }
    }
}

echo "B2B assertions: {$tests}; failures: {$failed}." . PHP_EOL;
exit($failed === 0 ? 0 : 1);
