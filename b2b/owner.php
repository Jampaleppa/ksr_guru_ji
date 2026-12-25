<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/session.php';
require_once dirname(__DIR__) . '/includes/b2b_marketplace.php';
require_once dirname(__DIR__) . '/includes/b2b_notifications.php';

if (empty($_SESSION['user_id'])) {
    header('Location: /login.php?redirect=' . urlencode('/b2b/owner.php'));
    exit;
}

$pdo = getDBConnection();
$userId = (int)$_SESSION['user_id'];
$shop = ksrB2bFindOwnerShop($pdo, $userId);
$csrf = (string)($_SESSION['csrf_token'] ??= bin2hex(random_bytes(32)));
$notice = (string)($_SESSION['_b2b_owner_notice'] ?? '');
$error = (string)($_SESSION['_b2b_owner_error'] ?? '');
$importErrors = is_array($_SESSION['_b2b_owner_import_errors'] ?? null) ? $_SESSION['_b2b_owner_import_errors'] : [];
unset($_SESSION['_b2b_owner_notice'], $_SESSION['_b2b_owner_error'], $_SESSION['_b2b_owner_import_errors']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    $redirectEditId = 0;

    if (!hash_equals($csrf, (string)($_POST['csrf_token'] ?? ''))) {
        $error = 'Your session token expired. Reload this page and try again.';
    } else {
        try {
            if ($action === 'save_shop') {
                $result = ksrB2bSaveShopRegistration(
                    $pdo,
                    $userId,
                    $_POST,
                    $_FILES['shop_logo'] ?? null,
                    $_FILES['shop_banner'] ?? null
                );
                if (empty($result['ok'])) {
                    $error = (string)($result['error'] ?? 'Shop details could not be saved.');
                } else {
                    $notice = (string)($result['message'] ?? 'Shop details saved.');
                    $shop = ksrB2bFindOwnerShop($pdo, $userId);
                }
            } elseif ($action === 'save_product') {
                if (!$shop) {
                    throw new RuntimeException('Register your shop before adding products.');
                }
                $productId = (int)($_POST['product_id'] ?? 0);
                $productInput = $_POST;
                $productInput['is_unique'] = isset($_POST['is_unique']) ? '1' : '0';
                $productInput['is_best_seller'] = isset($_POST['is_best_seller']) ? '1' : '0';
                $result = ksrB2bSaveShopProduct(
                    $pdo,
                    (int)$shop['id'],
                    $productInput,
                    $_FILES['image'] ?? null,
                    $productId > 0 ? $productId : null
                );
                if (empty($result['ok'])) {
                    $error = (string)($result['error'] ?? 'Product could not be saved.');
                    if ($productId > 0) {
                        $redirectEditId = $productId;
                    }
                } else {
                    $notice = (string)($result['message'] ?? 'Product saved.');
                }
            } elseif ($action === 'delete_product') {
                if (!$shop || !ksrB2bDeleteShopProduct($pdo, (int)$shop['id'], (int)($_POST['product_id'] ?? 0))) {
                    throw new RuntimeException('Product was not found in your shop.');
                }
                $notice = 'Product removed from your catalogue.';
            } elseif ($action === 'import_csv') {
                if (!$shop) {
                    throw new RuntimeException('Register your shop before importing products.');
                }
                $file = $_FILES['products_csv'] ?? [];
                if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || empty($file['tmp_name'])) {
                    throw new RuntimeException('Choose a CSV file to import.');
                }
                if ((int)($file['size'] ?? 0) > 5 * 1024 * 1024 || strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION)) !== 'csv') {
                    throw new RuntimeException('CSV files only, up to 5 MB.');
                }
                $result = ksrB2bImportProductsCsv($pdo, (int)$shop['id'], (string)$file['tmp_name'], (string)($file['name'] ?? 'products.csv'));
                if (empty($result['ok'])) {
                    throw new RuntimeException((string)($result['error'] ?? 'CSV import failed.'));
                }

                $importSummary = sprintf(
                    'Import complete: %d added, %d updated, %d failed.',
                    (int)($result['imported_rows'] ?? 0),
                    (int)($result['updated_rows'] ?? 0),
                    (int)($result['failed_rows'] ?? 0)
                );

                $rowErrors = [];
                if (!empty($result['errors']) && is_array($result['errors'])) {
                    foreach ($result['errors'] as $rowErr) {
                        $line = trim((string)$rowErr);
                        if ($line !== '') {
                            $rowErrors[] = $line;
                        }
                    }
                }
                $summaryText = trim((string)($result['error_summary'] ?? ''));
                if ($summaryText !== '') {
                    foreach (preg_split('/\r?\n/', $summaryText) ?: [] as $sumLine) {
                        $sumLine = trim((string)$sumLine);
                        if ($sumLine !== '' && !in_array($sumLine, $rowErrors, true)) {
                            $rowErrors[] = $sumLine;
                        }
                    }
                }

                if ((int)($result['failed_rows'] ?? 0) > 0 || $rowErrors !== []) {
                    $error = $importSummary;
                    $importErrors = $rowErrors;
                    $notice = '';
                } else {
                    $notice = $importSummary;
                    $importErrors = [];
                }
            } elseif ($action === 'save_preferences') {
                if (!$shop) {
                    throw new RuntimeException('Register your shop before changing notification preferences.');
                }
                $input = $shop;
                $input['preferences_submitted'] = '1';
                $input['whatsapp_opt_in'] = isset($_POST['whatsapp_opt_in']) ? '1' : '0';
                foreach (['daily', 'weekly', 'monthly'] as $frequency) {
                    $input['notify_' . $frequency] = isset($_POST['notify_' . $frequency]) ? '1' : '0';
                }
                $result = ksrB2bSaveShopRegistration($pdo, $userId, $input);
                if (empty($result['ok'])) {
                    throw new RuntimeException((string)($result['error'] ?? 'Preferences could not be saved.'));
                }
                $shop = ksrB2bFindOwnerShop($pdo, $userId);
                $notice = 'WhatsApp update preferences saved.';
            }
        } catch (Throwable $e) {
            if ($error === '') {
                $error = $e->getMessage();
            }
            if ($action === 'save_product' && (int)($_POST['product_id'] ?? 0) > 0) {
                $redirectEditId = (int)$_POST['product_id'];
            }
        }
    }

    $_SESSION['_b2b_owner_notice'] = $notice;
    $_SESSION['_b2b_owner_error'] = $error;
    $_SESSION['_b2b_owner_import_errors'] = $importErrors;

    $queryParams = [];
    if (isset($_GET['product_page']) && (int)$_GET['product_page'] > 1) {
        $queryParams['product_page'] = (int)$_GET['product_page'];
    }
    if ($redirectEditId > 0) {
        $queryParams['edit_product'] = $redirectEditId;
    }
    $returnUrl = '/b2b/owner.php' . ($queryParams !== [] ? '?' . http_build_query($queryParams) : '');
    if ($redirectEditId > 0) {
        $returnUrl .= '#product-form';
    }
    header('Location: ' . $returnUrl);
    exit;
}

$shop = ksrB2bFindOwnerShop($pdo, $userId);
$products = ['items' => [], 'total' => 0, 'page' => 1, 'total_pages' => 1];
$productPage = max(1, (int)($_GET['product_page'] ?? 1));
$editProductId = max(0, (int)($_GET['edit_product'] ?? 0));
$editingProduct = null;
$logs = ['items' => [], 'total' => 0];
$importJobs = [];
$metricsWindows = [];
$digestPreviews = [];

if ($shop) {
    $products = ksrB2bListOwnerProducts($pdo, (int)$shop['id'], [], $productPage, 50);
    $logs = ksrB2bListOwnerNotificationLogs($pdo, (int)$shop['id'], 1, 10);
    $importJobs = ksrB2bListImportJobs($pdo, (int)$shop['id'], 10);
    if ($editProductId > 0) {
        $editingProduct = ksrB2bGetShopProductForOwner($pdo, (int)$shop['id'], $editProductId);
        if ($editingProduct === null && $error === '') {
            $error = 'The selected product was not found in your shop.';
        }
    }
    foreach (['daily' => 'Today', 'weekly' => 'This Week', 'monthly' => 'This Month'] as $periodKey => $periodTitle) {
        $m = ksrB2bBuildOwnerDigestMetrics($pdo, (int)$shop['id'], $periodKey, null, 'current');
        $metricsWindows[$periodKey] = $m;
        $digestPreviews[$periodKey] = [
            'title'   => $periodTitle,
            'metrics' => $m,
            'message' => ksrB2bFormatOwnerWhatsAppMessage($shop, $m),
        ];
    }
}

$shopApproved = $shop ? ((int)($shop['approved'] ?? 0) === 1) : false;
$shopKycStatus = $shop ? strtolower(trim((string)($shop['kyc_status'] ?? ($shopApproved ? 'approved' : 'pending')))) : 'draft';
$shopRejectionReason = $shop ? trim((string)($shop['rejection_reason'] ?? '')) : '';

function b2bOwnerH(mixed $value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function b2bOwnerChecked(array $row, string $key, int $default = 0): string {
    $val = $row[$key] ?? null;
    if ($val === null || $val === '') {
        return $default === 1 ? 'checked' : '';
    }
    return (int)$val === 1 ? 'checked' : '';
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Shop Owner Portal | KSR GURU JI</title>
<style>
:root{--ink:#15243a;--muted:#64748b;--line:#e2e8f0;--bg:#f3f6fb;--blue:#17447a;--green:#137547;--amber:#a15c00}*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--ink);font:15px/1.5 system-ui,-apple-system,"Segoe UI",sans-serif}header{background:var(--blue);color:#fff;padding:18px max(20px,calc((100% - 1120px)/2));display:flex;justify-content:space-between;align-items:center;gap:20px}header h1{font-size:1.15rem;margin:0}header a{color:#fff}.wrap{max-width:1120px;margin:24px auto;padding:0 16px 60px}.card{background:#fff;border:1px solid var(--line);border-radius:14px;padding:20px;margin:16px 0;box-shadow:0 4px 16px #10233b08}.grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}.grid .wide{grid-column:1/-1}.kpi-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px;margin-top:12px}.kpi-box{border:1px solid var(--line);border-radius:12px;padding:14px;background:#f8fafc}.kpi-box h3{margin:0 0 4px;font-size:.98rem}.kpi-val{font-size:1.25rem;font-weight:800;color:var(--blue);margin:4px 0}.preview-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;margin-top:14px}.preview-box{border:1px solid var(--line);border-radius:10px;padding:12px;background:#f8fafc}.preview-box pre{margin:8px 0 0;white-space:pre-wrap;word-break:break-word;font:12.5px/1.45 ui-monospace,SFMono-Regular,Consolas,monospace;color:#1e293b}label{display:block;font-weight:650;font-size:.88rem;margin:0 0 5px}input,select,textarea{width:100%;padding:10px 11px;border:1px solid #cbd5e1;border-radius:8px;font:inherit;background:#fff}textarea{min-height:82px}input[type=checkbox]{width:auto}.checks{display:flex;flex-wrap:wrap;gap:14px 22px;margin:8px 0}.checks label{font-weight:500}.btn{display:inline-block;background:var(--blue);color:#fff;text-decoration:none;border:0;border-radius:8px;padding:10px 15px;font-weight:700;cursor:pointer;font-size:.9rem}.btn.secondary{background:#e8eef6;color:var(--blue)}.btn.danger{background:#a52a2a}.btn.sm{padding:6px 10px;font-size:.82rem}.section{display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap}.section h2{font-size:1.08rem;margin:0}.muted{color:var(--muted);font-size:.9rem}.alert{padding:12px 15px;border-radius:9px;margin:12px 0}.ok{background:#e9f8ef;color:#145b34}.err{background:#fff0f0;color:#8f2020}.pending{background:#fff7e5;color:#77510c}.badge{display:inline-block;padding:3px 8px;border-radius:20px;background:#edf2f7;font-size:.77rem;white-space:nowrap}.badge.approved{background:#dcfce7;color:#166534}.badge.pending,.badge.submitted,.badge.under_review,.badge.draft{background:#fef3c7;color:#92400e}.badge.rejected{background:#fee2e2;color:#991b1b}.actions-cell{display:flex;gap:6px;flex-wrap:wrap;align-items:center}.thumb{max-height:44px;max-width:88px;border-radius:6px;display:block;margin-top:6px;border:1px solid var(--line);object-fit:cover}table{width:100%;border-collapse:collapse;margin-top:12px}th,td{text-align:left;padding:10px 8px;border-bottom:1px solid var(--line);vertical-align:top}th{font-size:.82rem;color:#475569}td small{color:var(--muted)}.scroll{overflow:auto}.inline{display:inline}.product-form{margin-top:14px;padding-top:14px;border-top:1px solid var(--line)}@media(max-width:860px){.kpi-grid,.preview-grid{grid-template-columns:1fr}}@media(max-width:700px){.grid{grid-template-columns:1fr}.grid .wide{grid-column:auto}header{align-items:flex-start}.scroll{font-size:.88rem}th,td{padding:8px 6px}}
</style>
</head>
<body>
<header><h1>Shop Owner Portal</h1><nav><a href="/b2b/marketplace.php">Marketplace</a> &nbsp;·&nbsp; <a href="/b2b/">Wholesale</a> &nbsp;·&nbsp; <a href="/">Store</a></nav></header>
<main class="wrap">
<?php if ($notice !== ''): ?><div class="alert ok"><?= b2bOwnerH($notice) ?></div><?php endif; ?>
<?php if ($error !== ''): ?>
<div class="alert err">
    <div><?= b2bOwnerH($error) ?></div>
    <?php if ($importErrors !== []): ?>
    <ul style="margin:8px 0 0 18px;padding:0;font-size:.88rem">
        <?php foreach (array_slice($importErrors, 0, 50) as $impErr): ?>
        <li><?= b2bOwnerH($impErr) ?></li>
        <?php endforeach; ?>
        <?php if (count($importErrors) > 50): ?>
        <li>...and <?= count($importErrors) - 50 ?> more row error(s).</li>
        <?php endif; ?>
    </ul>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($shop): ?>
<section class="card section">
    <div>
        <h2><?= b2bOwnerH($shop['business_name']) ?></h2>
        <div class="muted">Shop ID <?= (int)$shop['id'] ?> · <?= b2bOwnerH($shop['city']) ?> · <?= (int)$products['total'] ?> listed products</div>
    </div>
    <span class="badge <?= ($shopApproved && $shopKycStatus === 'approved') ? 'approved' : ($shopKycStatus === 'rejected' ? 'rejected' : 'pending') ?>">
        <?= b2bOwnerH(ucwords(str_replace('_', ' ', $shopKycStatus))) ?>
    </span>
</section>

<?php if (!$shopApproved || $shopKycStatus === 'rejected'): ?>
    <?php if ($shopKycStatus === 'rejected'): ?>
    <div class="alert err">
        <strong>Shop verification rejected / revoked.</strong>
        Your shop and its products are currently hidden from the marketplace. Review the note below, update your profile if needed, and save to resubmit for verification.
        <?php if ($shopRejectionReason !== ''): ?><br><strong>Reason:</strong> <?= b2bOwnerH($shopRejectionReason) ?><?php endif; ?>
    </div>
    <?php else: ?>
    <div class="alert pending">
        Your shop profile is awaiting review (<?= b2bOwnerH(ucwords(str_replace('_', ' ', $shopKycStatus))) ?>). You can build your catalogue now; products go live after shop and product approval.
        <?php if ($shopRejectionReason !== ''): ?><br><strong>Review note:</strong> <?= b2bOwnerH($shopRejectionReason) ?><?php endif; ?>
    </div>
    <?php endif; ?>
<?php endif; ?>

<section class="card" id="kpi-overview">
    <div class="section">
        <h2>Live Shop Performance (Current Window)</h2>
        <span class="muted">Intraday seller sales &amp; catalogue summary</span>
    </div>
    <div class="kpi-grid">
        <?php foreach ($digestPreviews as $periodKey => $preview):
            $m = $preview['metrics'];
        ?>
        <article class="kpi-box">
            <h3><?= b2bOwnerH($preview['title']) ?></h3>
            <div class="muted"><?= b2bOwnerH($m['period_label'] ?? '') ?></div>
            <div class="kpi-val">₹<?= number_format((float)($m['gross_sales'] ?? 0), 2) ?></div>
            <div><strong><?= (int)($m['orders_count'] ?? 0) ?></strong> seller order(s) · <strong><?= (int)($m['pending_fulfillment_count'] ?? 0) ?></strong> pending fulfillment</div>
            <div class="muted" style="margin-top:4px">
                Catalogue: <?= (int)($m['approved_products'] ?? 0) ?> live (<?= (int)($m['pending_products'] ?? 0) ?> pending) ·
                Unique: <?= (int)($m['unique_products_count'] ?? 0) ?> ·
                Best sellers: <?= (int)($m['best_sellers_count'] ?? 0) ?> ·
                Low stock: <?= (int)($m['low_stock_count'] ?? 0) ?>
            </div>
        </article>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>

<section class="card" id="shop-profile"><div class="section"><h2><?= $shop ? 'Shop and owner details' : 'Register your shop' ?></h2></div><p class="muted">Submit your shop details for verification. Add tax and payout details when applicable.</p>
<form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf_token" value="<?= b2bOwnerH($csrf) ?>"><input type="hidden" name="action" value="save_shop"><input type="hidden" name="preferences_submitted" value="1">
<div class="grid">
<div><label>Shop / business name *</label><input name="business_name" required maxlength="150" value="<?= b2bOwnerH($shop['business_name'] ?? '') ?>"></div>
<div><label>Owner name *</label><input name="owner_name" required maxlength="120" value="<?= b2bOwnerH($shop['owner_name'] ?? $shop['contact_name'] ?? '') ?>"></div>
<div><label>Shop category *</label><input name="shop_category" required placeholder="Grocery, clothing, home goods..." value="<?= b2bOwnerH($shop['shop_category'] ?? '') ?>"></div>
<div><label>Shop type</label><select name="shop_type"><?php foreach (['retailer'=>'Retail shop','wholesaler'=>'Wholesaler','manufacturer'=>'Manufacturer','distributor'=>'Distributor','other'=>'Other'] as $v=>$t): ?><option value="<?= $v ?>" <?= ($shop['shop_type'] ?? 'retailer') === $v ? 'selected' : '' ?>><?= $t ?></option><?php endforeach; ?></select></div>
<div><label>Contact name *</label><input name="contact_name" required value="<?= b2bOwnerH($shop['contact_name'] ?? '') ?>"></div>
<div><label>Phone *</label><input name="phone" required inputmode="tel" value="<?= b2bOwnerH($shop['phone'] ?? '') ?>"></div>
<div><label>WhatsApp number</label><input name="whatsapp_number" inputmode="tel" placeholder="Defaults to phone" value="<?= b2bOwnerH($shop['whatsapp_number'] ?? '') ?>"></div>
<div><label>Secondary phone</label><input name="secondary_phone" inputmode="tel" value="<?= b2bOwnerH($shop['secondary_phone'] ?? '') ?>"></div>
<div><label>Email</label><input type="email" name="email" value="<?= b2bOwnerH($shop['email'] ?? '') ?>"></div>
<div><label>GST number</label><input name="gst_number" value="<?= b2bOwnerH($shop['gst_number'] ?? '') ?>"></div>
<div><label>PAN number</label><input name="pan_number" value="<?= b2bOwnerH($shop['pan_number'] ?? '') ?>"></div>
<div><label>FSSAI number (if applicable)</label><input name="fssai_number" value="<?= b2bOwnerH($shop['fssai_number'] ?? '') ?>"></div>
<div class="wide"><label>Shop address *</label><textarea name="address" required><?= b2bOwnerH($shop['address'] ?? '') ?></textarea></div>
<div><label>City *</label><input name="city" required value="<?= b2bOwnerH($shop['city'] ?? '') ?>"></div>
<div><label>State</label><input name="state" value="<?= b2bOwnerH($shop['state'] ?? 'Karnataka') ?>"></div>
<div><label>Pincode *</label><input name="pincode" required inputmode="numeric" maxlength="6" value="<?= b2bOwnerH($shop['pincode'] ?? '') ?>"></div>
<div><label>Opening hours</label><input name="opening_hours" placeholder="e.g. Mon-Sat, 9 am-8 pm" value="<?= b2bOwnerH($shop['opening_hours'] ?? '') ?>"></div>
<div><label>Delivery radius (km)</label><input type="number" step="0.1" min="0" max="500" name="delivery_radius_km" value="<?= b2bOwnerH($shop['delivery_radius_km'] ?? '10') ?>"></div>
<div><label>Minimum order amount (₹)</label><input type="number" step="0.01" min="0" name="min_order_amount" value="<?= b2bOwnerH($shop['min_order_amount'] ?? '0') ?>"></div>
<div class="wide"><label>About the shop</label><textarea name="shop_description" maxlength="4000"><?= b2bOwnerH($shop['shop_description'] ?? '') ?></textarea></div>
<div>
    <label>Shop logo (JPG, PNG or WebP; max 3 MB)</label>
    <input type="file" name="shop_logo" accept="image/jpeg,image/png,image/webp">
    <?php if (!empty($shop['shop_logo'])): ?>
        <small>Current: <?= b2bOwnerH($shop['shop_logo']) ?></small>
        <img class="thumb" src="/<?= b2bOwnerH(ltrim((string)$shop['shop_logo'], '/')) ?>" alt="Shop logo">
    <?php endif; ?>
</div>
<div>
    <label>Shop banner (JPG, PNG or WebP; max 3 MB)</label>
    <input type="file" name="shop_banner" accept="image/jpeg,image/png,image/webp">
    <?php if (!empty($shop['shop_banner'])): ?>
        <small>Current: <?= b2bOwnerH($shop['shop_banner']) ?></small>
        <img class="thumb" src="/<?= b2bOwnerH(ltrim((string)$shop['shop_banner'], '/')) ?>" alt="Shop banner">
    <?php endif; ?>
</div>
<div><label>Bank account holder</label><input name="bank_account_holder" value="<?= b2bOwnerH($shop['bank_account_holder'] ?? '') ?>"></div>
<div><label>Bank account number</label><input name="bank_account_number" autocomplete="off" value="<?= b2bOwnerH($shop['bank_account_number'] ?? '') ?>"></div>
<div><label>IFSC</label><input name="bank_ifsc" value="<?= b2bOwnerH($shop['bank_ifsc'] ?? '') ?>"></div>
<div><label>Bank name</label><input name="bank_name" value="<?= b2bOwnerH($shop['bank_name'] ?? '') ?>"></div>
<div><label>UPI ID</label><input name="upi_id" value="<?= b2bOwnerH($shop['upi_id'] ?? '') ?>"></div>
<div class="wide"><label>WhatsApp shop updates</label><div class="checks"><label><input type="checkbox" name="whatsapp_opt_in" <?= b2bOwnerChecked($shop ?? [], 'whatsapp_opt_in', 1) ?>> I agree to receive shop performance updates on WhatsApp</label><label><input type="checkbox" name="notify_daily" <?= b2bOwnerChecked($shop ?? [], 'notify_daily', 1) ?>> Daily</label><label><input type="checkbox" name="notify_weekly" <?= b2bOwnerChecked($shop ?? [], 'notify_weekly', 1) ?>> Weekly</label><label><input type="checkbox" name="notify_monthly" <?= b2bOwnerChecked($shop ?? [], 'notify_monthly', 1) ?>> Monthly</label></div></div>
</div><p><button class="btn" type="submit">Save shop details</button></p></form></section>

<?php if ($shop): ?>
<section class="card" id="products"><div class="section"><h2>Product catalogue</h2><a class="btn secondary" href="/b2b/products-template.php">CSV format</a></div><p class="muted">Unique and best-selling tags help customers discover your products. New listings are reviewed before they go live.</p>
<form method="post" enctype="multipart/form-data" class="grid"><input type="hidden" name="csrf_token" value="<?= b2bOwnerH($csrf) ?>"><input type="hidden" name="action" value="import_csv"><div><label>Import products CSV (up to 5 MB)</label><input type="file" name="products_csv" accept=".csv,text/csv" required></div><div style="align-self:end"><button class="btn secondary" type="submit">Import CSV</button></div></form>

<details class="product-form" id="product-form" <?= $editingProduct ? 'open' : '' ?>>
<summary><strong><?= $editingProduct ? 'Edit product: ' . b2bOwnerH($editingProduct['product_name']) : 'Add a product' ?></strong></summary>
<?php if ($editingProduct): ?>
<p class="muted" style="margin:8px 0">Editing Product #<?= (int)$editingProduct['id'] ?> · <a href="/b2b/owner.php<?= $productPage > 1 ? '?product_page=' . $productPage : '' ?>#products">Cancel edit</a></p>
<?php endif; ?>
<form method="post" enctype="multipart/form-data">
    <input type="hidden" name="csrf_token" value="<?= b2bOwnerH($csrf) ?>">
    <input type="hidden" name="action" value="save_product">
    <input type="hidden" name="product_id" value="<?= $editingProduct ? (int)$editingProduct['id'] : 0 ?>">
    <div class="grid">
        <div><label>Product name *</label><input name="product_name" required maxlength="200" value="<?= b2bOwnerH($editingProduct['product_name'] ?? '') ?>"></div>
        <div><label>Brand</label><input name="brand" value="<?= b2bOwnerH($editingProduct['brand'] ?? '') ?>"></div>
        <div><label>Category</label><input name="category" value="<?= b2bOwnerH($editingProduct['category'] ?? '') ?>"></div>
        <div><label>SKU</label><input name="sku" maxlength="80" value="<?= b2bOwnerH($editingProduct['sku'] ?? '') ?>"></div>
        <div><label>Barcode</label><input name="barcode" maxlength="80" value="<?= b2bOwnerH($editingProduct['barcode'] ?? '') ?>"></div>
        <div><label>Status</label><select name="status"><?php foreach (['active' => 'Active', 'inactive' => 'Inactive', 'out_of_stock' => 'Out of stock'] as $sv => $sl): ?><option value="<?= $sv ?>" <?= ($editingProduct['status'] ?? 'active') === $sv ? 'selected' : '' ?>><?= $sl ?></option><?php endforeach; ?></select></div>
        <div class="wide"><label>Description</label><textarea name="description"><?= b2bOwnerH($editingProduct['description'] ?? '') ?></textarea></div>
        <div><label>Selling price (₹) *</label><input type="number" step="0.01" min="0.01" name="selling_price" required value="<?= b2bOwnerH($editingProduct['selling_price'] ?? '') ?>"></div>
        <div><label>MRP (₹)</label><input type="number" step="0.01" min="0" name="mrp" value="<?= b2bOwnerH($editingProduct['mrp'] ?? '0') ?>"></div>
        <div><label>Unit</label><input name="unit" value="<?= b2bOwnerH($editingProduct['unit'] ?? 'unit') ?>"></div>
        <div><label>Stock</label><input type="number" min="0" name="stock" value="<?= b2bOwnerH($editingProduct['stock'] ?? '0') ?>"></div>
        <div><label>Wholesale minimum quantity</label><input type="number" min="1" name="wholesale_min_qty" value="<?= b2bOwnerH($editingProduct['wholesale_min_qty'] ?? '1') ?>"></div>
        <div><label>Wholesale price (₹)</label><input type="number" step="0.01" min="0" name="wholesale_price" value="<?= b2bOwnerH($editingProduct['wholesale_price'] ?? '0') ?>"></div>
        <div><label>Low-stock alert at</label><input type="number" min="0" name="low_stock_threshold" value="<?= b2bOwnerH($editingProduct['low_stock_threshold'] ?? '5') ?>"></div>
        <div><label>Primary listing tag</label><select name="listing_tag"><?php foreach (['standard' => 'Standard', 'unique' => 'Unique product', 'best_selling' => 'Best seller', 'new_arrival' => 'New arrival'] as $tv => $tl): ?><option value="<?= $tv ?>" <?= ($editingProduct['listing_tag'] ?? 'standard') === $tv ? 'selected' : '' ?>><?= $tl ?></option><?php endforeach; ?></select></div>
        <div class="wide">
            <label>Highlight flags</label>
            <div class="checks">
                <label><input type="checkbox" name="is_unique" value="1" <?= b2bOwnerChecked($editingProduct ?? [], 'is_unique', 0) ?>> Mark as Unique product</label>
                <label><input type="checkbox" name="is_best_seller" value="1" <?= b2bOwnerChecked($editingProduct ?? [], 'is_best_seller', 0) ?>> Mark as Best seller</label>
            </div>
            <small class="muted">You can enable both Unique and Best seller together independently alongside the primary listing tag.</small>
        </div>
        <div class="wide">
            <label>Product image (JPG, PNG or WebP)</label>
            <input type="file" name="image" accept="image/jpeg,image/png,image/webp">
            <?php if (!empty($editingProduct['image_path'])): ?>
                <small>Current: <?= b2bOwnerH($editingProduct['image_path']) ?></small>
                <img class="thumb" src="/<?= b2bOwnerH(ltrim((string)$editingProduct['image_path'], '/')) ?>" alt="Product image">
            <?php endif; ?>
        </div>
    </div>
    <p>
        <button class="btn" type="submit"><?= $editingProduct ? 'Save product changes' : 'Add product' ?></button>
        <?php if ($editingProduct): ?>
        <a class="btn secondary" href="/b2b/owner.php<?= $productPage > 1 ? '?product_page=' . $productPage : '' ?>#products">Cancel</a>
        <?php endif; ?>
    </p>
</form>
</details>

<div class="scroll"><table><thead><tr><th>Product</th><th>Price</th><th>Stock</th><th>Tags &amp; Engagement</th><th>Review</th><th>Actions</th></tr></thead><tbody>
<?php foreach ($products['items'] as $product): ?>
<tr>
    <td>
        <strong><?= b2bOwnerH($product['product_name']) ?></strong>
        <?php if (!empty($product['sku'])): ?><br><small>SKU <?= b2bOwnerH($product['sku']) ?></small><?php endif; ?>
        <?php if (($product['status'] ?? 'active') !== 'active'): ?><br><small>Status: <?= b2bOwnerH($product['status']) ?></small><?php endif; ?>
    </td>
    <td>
        ₹<?= number_format((float)$product['selling_price'], 2) ?>
        <?php if ((int)($product['wholesale_min_qty'] ?? 0) > 0 && (float)($product['wholesale_price'] ?? 0) > 0): ?>
            <br><small>Wholesale ₹<?= number_format((float)$product['wholesale_price'], 2) ?> (<?= (int)$product['wholesale_min_qty'] ?>+)</small>
        <?php endif; ?>
    </td>
    <td><?= (int)$product['stock'] ?></td>
    <td>
        <span class="badge"><?= b2bOwnerH(ucwords(str_replace('_', ' ', (string)$product['listing_tag']))) ?></span>
        <?php if ((int)($product['is_unique'] ?? 0) === 1): ?><span class="badge">Unique</span><?php endif; ?>
        <?php if ((int)($product['is_best_seller'] ?? 0) === 1): ?><span class="badge">Best seller</span><?php endif; ?>
        <br><small><?= (int)($product['views_count'] ?? 0) ?> views · <?= (int)($product['sales_count'] ?? 0) ?> sold</small>
    </td>
    <td>
        <span class="badge <?= b2bOwnerH($product['approval_status']) ?>"><?= b2bOwnerH(ucfirst((string)$product['approval_status'])) ?></span>
        <?php if (!empty($product['rejection_reason'])): ?><br><small><?= b2bOwnerH($product['rejection_reason']) ?></small><?php endif; ?>
    </td>
    <td>
        <div class="actions-cell">
            <a class="btn secondary sm" href="?edit_product=<?= (int)$product['id'] ?><?= $productPage > 1 ? '&product_page=' . $productPage : '' ?>#product-form">Edit</a>
            <form method="post" class="inline" onsubmit="return confirm('Remove this product?')">
                <input type="hidden" name="csrf_token" value="<?= b2bOwnerH($csrf) ?>">
                <input type="hidden" name="action" value="delete_product">
                <input type="hidden" name="product_id" value="<?= (int)$product['id'] ?>">
                <button class="btn danger sm" type="submit">Delete</button>
            </form>
        </div>
    </td>
</tr>
<?php endforeach; ?>
<?php if (!$products['items']): ?><tr><td colspan="6" class="muted">No products yet. Add one above or import a CSV.</td></tr><?php endif; ?>
</tbody></table>
<?php if ((int)$products['total_pages'] > 1): ?><p class="muted">Page <?= (int)$products['page'] ?> of <?= (int)$products['total_pages'] ?> · <?php if ($productPage > 1): ?><a href="?product_page=<?= $productPage - 1 ?>#products">Previous</a><?php endif; ?> <?php if ($productPage < (int)$products['total_pages']): ?><a href="?product_page=<?= $productPage + 1 ?>#products">Next</a><?php endif; ?></p><?php endif; ?>
</div>

<h3 style="margin-top:22px">Recent CSV import batches</h3>
<div class="scroll">
    <table>
        <thead><tr><th>Batch</th><th>File</th><th>Total</th><th>Added</th><th>Updated</th><th>Failed</th><th>Error details</th><th>Date</th></tr></thead>
        <tbody>
        <?php foreach ($importJobs as $job): ?>
            <tr>
                <td>#<?= (int)$job['id'] ?></td>
                <td><?= b2bOwnerH($job['filename'] ?? '') ?></td>
                <td><?= (int)($job['total_rows'] ?? 0) ?></td>
                <td><?= (int)($job['imported_rows'] ?? 0) ?></td>
                <td><?= (int)($job['updated_rows'] ?? 0) ?></td>
                <td><?= (int)($job['failed_rows'] ?? 0) ?></td>
                <td>
                    <?php if (!empty($job['error_summary'])): ?>
                        <small style="white-space:pre-line;color:#8f2020"><?= b2bOwnerH($job['error_summary']) ?></small>
                    <?php else: ?>
                        <span class="muted">—</span>
                    <?php endif; ?>
                </td>
                <td><?= b2bOwnerH($job['created_at'] ?? '') ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$importJobs): ?>
            <tr><td colspan="8" class="muted">No bulk CSV imports yet.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>
</section>

<section class="card"><h2>WhatsApp owner updates</h2><p class="muted">Choose which shop summaries to receive. WhatsApp updates require a valid WhatsApp number and opt-in.</p><form method="post"><input type="hidden" name="csrf_token" value="<?= b2bOwnerH($csrf) ?>"><input type="hidden" name="action" value="save_preferences"><div class="checks"><label><input type="checkbox" name="whatsapp_opt_in" <?= b2bOwnerChecked($shop, 'whatsapp_opt_in', 1) ?>> WhatsApp updates</label><label><input type="checkbox" name="notify_daily" <?= b2bOwnerChecked($shop, 'notify_daily', 1) ?>> Daily</label><label><input type="checkbox" name="notify_weekly" <?= b2bOwnerChecked($shop, 'notify_weekly', 1) ?>> Weekly</label><label><input type="checkbox" name="notify_monthly" <?= b2bOwnerChecked($shop, 'notify_monthly', 1) ?>> Monthly</label></div><button class="btn" type="submit">Save preferences</button></form>
<h3 style="margin-top:18px">Live WhatsApp digest previews (current window)</h3>
<div class="preview-grid">
    <?php foreach ($digestPreviews as $preview): ?>
    <div class="preview-box">
        <strong><?= b2bOwnerH($preview['title']) ?></strong>
        <pre><?= b2bOwnerH($preview['message']) ?></pre>
    </div>
    <?php endforeach; ?>
</div>
<h3 style="margin-top:18px">Recent delivery history</h3><div class="scroll"><table><thead><tr><th>Period</th><th>Sent to</th><th>Status</th><th>Date</th></tr></thead><tbody><?php foreach ($logs['items'] as $log): ?><tr><td><?= b2bOwnerH(ucfirst((string)$log['period_type'])) ?> · <?= b2bOwnerH($log['period_key']) ?></td><td><?= b2bOwnerH($log['recipient_phone'] ?? '') ?></td><td><?= b2bOwnerH(ucfirst((string)$log['delivery_status'])) ?><?php if (!empty($log['error_message'])): ?><br><small><?= b2bOwnerH($log['error_message']) ?></small><?php endif; ?></td><td><?= b2bOwnerH($log['created_at'] ?? '') ?></td></tr><?php endforeach; ?><?php if (!$logs['items']): ?><tr><td colspan="4" class="muted">No WhatsApp digests sent yet.</td></tr><?php endif; ?></tbody></table></div></section>
<?php endif; ?>
</main></body></html>
