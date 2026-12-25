<?php
declare(strict_types=1);

$currentPage = 'b2b-marketplace';
require_once __DIR__ . '/inc/auth_check.php';
require_once dirname(__DIR__) . '/config.php';
require_once __DIR__ . '/inc/functions.php';
require_once dirname(__DIR__) . '/includes/b2b_marketplace.php';
require_once dirname(__DIR__) . '/includes/b2b_notifications.php';

$pdo = getDBConnection();
ksrB2bEnsureSchema($pdo);

$csrf = admin_auth()->csrfToken();

function b2bAdminH(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function b2bAdminSafeImagePath(?string $path): ?string
{
    $raw = trim((string)$path);
    if ($raw === '') {
        return null;
    }
    $norm = ltrim(str_replace('\\', '/', $raw), '/');
    if (str_contains($norm, '..') || preg_match('/^[a-z]+:/i', $norm) === 1) {
        return null;
    }
    if (preg_match('#^uploads/b2b/[a-zA-Z0-9_/-]+\.(?:jpe?g|png|webp)$#i', $norm) !== 1) {
        return null;
    }
    return '/' . $norm;
}

function b2bAdminMaskAccount(?string $account): string
{
    $clean = preg_replace('/\s+/', '', trim((string)$account)) ?? '';
    if ($clean === '') {
        return '—';
    }
    $len = strlen($clean);
    if ($len <= 4) {
        return str_repeat('*', $len);
    }
    return str_repeat('*', $len - 4) . substr($clean, -4);
}

$shopQ = is_scalar($_GET['shop_q'] ?? null) ? trim((string)$_GET['shop_q']) : '';
$shopKyc = is_scalar($_GET['shop_kyc'] ?? null) ? strtolower(trim((string)$_GET['shop_kyc'])) : 'all';
if (!in_array($shopKyc, ['all', 'submitted', 'under_review', 'approved', 'rejected', 'draft'], true)) {
    $shopKyc = 'all';
}
$shopApproved = is_scalar($_GET['shop_approved'] ?? null) ? trim((string)$_GET['shop_approved']) : 'all';
if (!in_array($shopApproved, ['all', '1', '0'], true)) {
    $shopApproved = 'all';
}
$shopPage = max(1, (int)($_GET['shop_page'] ?? 1));

$productQ = is_scalar($_GET['product_q'] ?? null) ? trim((string)$_GET['product_q']) : '';
$productStatus = is_scalar($_GET['product_status'] ?? null) ? strtolower(trim((string)$_GET['product_status'])) : 'pending';
if (!in_array($productStatus, ['pending', 'approved', 'rejected', 'all'], true)) {
    $productStatus = 'pending';
}
$productTag = is_scalar($_GET['product_tag'] ?? null) ? strtolower(trim((string)$_GET['product_tag'])) : 'all';
if (!in_array($productTag, ['all', 'unique', 'best_selling', 'new_arrival', 'standard'], true)) {
    $productTag = 'all';
}
$productShopId = max(0, (int)($_GET['product_shop_id'] ?? 0));
$productPage = max(1, (int)($_GET['product_page'] ?? 1));
$digestPage = max(1, (int)($_GET['digest_page'] ?? 1));

$currentStateParams = [
    'shop_q'          => $shopQ,
    'shop_kyc'        => $shopKyc,
    'shop_approved'   => $shopApproved,
    'shop_page'       => $shopPage,
    'product_q'       => $productQ,
    'product_status'  => $productStatus,
    'product_tag'     => $productTag,
    'product_shop_id' => $productShopId,
    'product_page'    => $productPage,
    'digest_page'     => $digestPage,
];

function b2bAdminMarketUrl(array $overrides = []): string
{
    global $currentStateParams;
    $params = array_merge($currentStateParams, $overrides);

    if (($params['shop_q'] ?? '') === '') {
        unset($params['shop_q']);
    }
    if (($params['shop_kyc'] ?? 'all') === 'all') {
        unset($params['shop_kyc']);
    }
    if (($params['shop_approved'] ?? 'all') === 'all') {
        unset($params['shop_approved']);
    }
    if ((int)($params['shop_page'] ?? 1) <= 1) {
        unset($params['shop_page']);
    }
    if (($params['product_q'] ?? '') === '') {
        unset($params['product_q']);
    }
    if (($params['product_status'] ?? 'pending') === 'pending') {
        unset($params['product_status']);
    }
    if (($params['product_tag'] ?? 'all') === 'all') {
        unset($params['product_tag']);
    }
    if ((int)($params['product_shop_id'] ?? 0) <= 0) {
        unset($params['product_shop_id']);
    }
    if ((int)($params['product_page'] ?? 1) <= 1) {
        unset($params['product_page']);
    }
    if ((int)($params['digest_page'] ?? 1) <= 1) {
        unset($params['digest_page']);
    }

    foreach ($params as $k => $v) {
        if ($v === null || $v === '') {
            unset($params[$k]);
        }
    }

    return '/admin/b2b-marketplace.php' . ($params !== [] ? '?' . http_build_query($params) : '');
}

$notice = (string)($_SESSION['_b2b_admin_notice'] ?? '');
$error = (string)($_SESSION['_b2b_admin_error'] ?? '');
$digestPreview = is_array($_SESSION['_b2b_admin_digest_preview'] ?? null) ? $_SESSION['_b2b_admin_digest_preview'] : null;
unset($_SESSION['_b2b_admin_notice'], $_SESSION['_b2b_admin_error'], $_SESSION['_b2b_admin_digest_preview']);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_admin_permission('customers.edit');

    if (!admin_auth()->verifyCsrf(is_scalar($_POST['csrf_token'] ?? null) ? (string)$_POST['csrf_token'] : null)) {
        http_response_code(419);
        exit('Session expired. Please reload this page and try again.');
    }

    $action = strtolower(trim((string)($_POST['action'] ?? '')));
    $anchor = '';

    if ($action === 'review_shop') {
        $anchor = '#shop-queue';
        $shopId = (int)($_POST['shop_id'] ?? $_POST['id'] ?? 0);
        $decision = strtolower(trim((string)($_POST['decision'] ?? '')));
        $reason = trim((string)($_POST['reason'] ?? ''));
        if (in_array($decision, ['revoke', 'revoked'], true) && $reason === '') {
            $reason = 'Revoked by admin';
        }

        $result = ksrB2bAdminReviewShop($pdo, $shopId, $decision, $reason);
        if (!empty($result['ok'])) {
            $notice = (string)($result['message'] ?? 'Shop moderation status updated.');
            admin_audit(
                'b2b_review_shop_' . ($decision !== '' ? $decision : 'update'),
                'b2b-marketplace',
                'b2b_customers',
                $shopId,
                [
                    'decision'         => $decision,
                    'approved'         => (int)($result['shop']['approved'] ?? 0),
                    'kyc_status'       => (string)($result['shop']['kyc_status'] ?? ''),
                    'rejection_reason' => (string)($result['shop']['rejection_reason'] ?? $reason),
                    'business_name'    => (string)($result['shop']['business_name'] ?? ''),
                ]
            );
        } else {
            $error = (string)($result['error'] ?? 'Shop moderation failed.');
        }
    } elseif ($action === 'review_product') {
        $anchor = '#product-queue';
        $productId = (int)($_POST['product_id'] ?? $_POST['id'] ?? 0);
        $decision = strtolower(trim((string)($_POST['decision'] ?? '')));
        $reason = trim((string)($_POST['reason'] ?? ''));

        $result = ksrB2bAdminReviewProduct($pdo, $productId, $decision, $reason);
        if (!empty($result['ok'])) {
            $notice = (string)($result['message'] ?? 'Product moderation status updated.');
            admin_audit(
                'b2b_review_product_' . ($decision !== '' ? $decision : 'update'),
                'b2b-marketplace',
                'b2b_shop_products',
                $productId,
                [
                    'decision'        => $decision,
                    'approval_status' => (string)($result['product']['approval_status'] ?? ''),
                    'shop_id'         => (int)($result['product']['b2b_customer_id'] ?? 0),
                    'product_name'    => (string)($result['product']['product_name'] ?? ''),
                    'reason'          => (string)($result['product']['rejection_reason'] ?? $reason),
                ]
            );
        } else {
            $error = (string)($result['error'] ?? 'Product moderation failed.');
        }
    } elseif ($action === 'send_digest') {
        $anchor = '#digest-console';
        $shopId = (int)($_POST['shop_id'] ?? $_POST['id'] ?? 0);
        $periodType = strtolower(trim((string)($_POST['period_type'] ?? 'daily')));
        $windowMode = strtolower(trim((string)($_POST['window'] ?? 'current')));
        $dryRun = !empty($_POST['dry_run']);
        $force = !empty($_POST['force']);

        if (!in_array($periodType, ['daily', 'weekly', 'monthly'], true)) {
            $error = 'Invalid digest period selected.';
        } elseif (!in_array($windowMode, ['current', 'completed'], true)) {
            $error = 'Invalid digest window mode selected.';
        } else {
            $targetShop = ksrB2bFindShopById($pdo, $shopId);
            if ($targetShop === null) {
                $error = 'Shop not found for WhatsApp digest dispatch.';
            } else {
                $res = ksrB2bSendOwnerDigest($pdo, $targetShop, $periodType, [
                    'window'  => $windowMode,
                    'dry_run' => $dryRun,
                    'force'   => $force,
                ]);
                $status = (string)($res['status'] ?? 'failed');

                admin_audit(
                    'b2b_send_owner_digest',
                    'b2b-marketplace',
                    'b2b_owner_notification_logs',
                    isset($res['log_id']) ? (int)$res['log_id'] : null,
                    [
                        'shop_id'         => $shopId,
                        'business_name'   => (string)($targetShop['business_name'] ?? ''),
                        'period_type'     => $periodType,
                        'period_key'      => (string)($res['period_key'] ?? ''),
                        'window_mode'     => $windowMode,
                        'dry_run'         => $dryRun,
                        'force'           => $force,
                        'status'          => $status,
                        'phone'           => $res['phone'] ?? null,
                        'provider_driver' => $res['provider_driver'] ?? null,
                        'error'           => $res['error'] ?? null,
                    ]
                );

                if ($status === 'sent') {
                    $notice = sprintf(
                        'WhatsApp %s digest sent to %s for %s (%s).',
                        $periodType,
                        (string)($res['phone'] ?? ''),
                        (string)($targetShop['business_name'] ?? 'shop'),
                        (string)($res['period_key'] ?? '')
                    );
                } elseif ($status === 'dry_run') {
                    $notice = sprintf(
                        'Dry-run %s digest preview generated for %s (%s).',
                        $periodType,
                        (string)($targetShop['business_name'] ?? 'shop'),
                        (string)($res['period_key'] ?? '')
                    );
                    $digestPreview = [
                        'shop_name'   => (string)($targetShop['business_name'] ?? ''),
                        'period_type' => $periodType,
                        'period_key'  => (string)($res['period_key'] ?? ''),
                        'phone'       => (string)($res['phone'] ?? ''),
                        'message'     => (string)($res['message'] ?? ''),
                    ];
                } elseif ($status === 'skipped_duplicate') {
                    $error = sprintf(
                        'A %s digest for %s (%s) was already sent. Enable "Force resend" to dispatch another manual copy.',
                        $periodType,
                        (string)($targetShop['business_name'] ?? 'shop'),
                        (string)($res['period_key'] ?? '')
                    );
                } elseif ($status === 'skipped_unapproved') {
                    $error = 'Digest skipped: shop is not approved.';
                } elseif ($status === 'skipped_opted_out') {
                    $error = 'Digest skipped: shop is opted out of WhatsApp or this period frequency.';
                } elseif ($status === 'skipped_no_phone') {
                    $error = 'Digest skipped: shop does not have a valid 10+ digit WhatsApp/phone number.';
                } else {
                    $error = (string)($res['error'] ?? 'WhatsApp digest dispatch failed.');
                }
            }
        }
    } else {
        $error = 'Unsupported moderation action.';
    }

    if (!headers_sent()) {
        $_SESSION['_b2b_admin_notice'] = $notice;
        $_SESSION['_b2b_admin_error'] = $error;
        $_SESSION['_b2b_admin_digest_preview'] = $digestPreview;
        header('Location: ' . b2bAdminMarketUrl() . $anchor);
        exit;
    }
}

$canModerate = current_admin_can('customers.edit');

$shopFilters = ['q' => $shopQ];
if ($shopKyc !== 'all') {
    $shopFilters['kyc_status'] = $shopKyc;
}
if ($shopApproved !== 'all') {
    $shopFilters['approved'] = (int)$shopApproved;
}
$shops = ksrB2bAdminListShops($pdo, $shopFilters, $shopPage, 25);

$productFilters = [
    'approval_status' => $productStatus,
    'q'               => $productQ,
    'tag'             => $productTag,
];
if ($productShopId > 0) {
    $productFilters['shop_id'] = $productShopId;
}
$products = ksrB2bAdminListProductsForModeration($pdo, $productFilters, $productPage, 25);

$digestLogs = ksrB2bListOwnerNotificationLogs($pdo, $productShopId > 0 ? $productShopId : null, $digestPage, 15);
$waStatus = class_exists('WhatsAppFactory')
    ? WhatsAppFactory::configurationStatus($pdo)
    : ['provider' => 'unavailable', 'configured' => false, 'b2b_digest_template_configured' => false];

$shopStats = $pdo->query("SELECT
    COUNT(*) AS total_shops,
    COALESCE(SUM(CASE WHEN `approved` = 1 THEN 1 ELSE 0 END), 0) AS approved_shops,
    COALESCE(SUM(CASE WHEN `kyc_status` IN ('submitted','under_review') THEN 1 ELSE 0 END), 0) AS pending_shops,
    COALESCE(SUM(CASE WHEN `kyc_status` = 'rejected' THEN 1 ELSE 0 END), 0) AS rejected_shops
    FROM `b2b_customers`")->fetch(PDO::FETCH_ASSOC) ?: [];

$prodStats = $pdo->query("SELECT
    COUNT(*) AS total_products,
    COALESCE(SUM(CASE WHEN `approval_status` = 'pending' THEN 1 ELSE 0 END), 0) AS pending_products,
    COALESCE(SUM(CASE WHEN `approval_status` = 'approved' THEN 1 ELSE 0 END), 0) AS approved_products,
    COALESCE(SUM(CASE WHEN `approval_status` = 'rejected' THEN 1 ELSE 0 END), 0) AS rejected_products
    FROM `b2b_shop_products`")->fetch(PDO::FETCH_ASSOC) ?: [];

$digestShopChoices = $pdo->query("SELECT `id`, `business_name`, `city`, `whatsapp_number`, `phone`, `whatsapp_opt_in`
    FROM `b2b_customers`
    WHERE `approved` = 1
    ORDER BY `business_name` ASC
    LIMIT 200")->fetchAll(PDO::FETCH_ASSOC) ?: [];

$pageTitle = 'B2B 10K Marketplace Moderation';
require_once __DIR__ . '/inc/header.php';
?>
<style>
.market-wrap{max-width:1360px;margin:0 auto;padding:0 4px 48px}
.market-head{display:flex;justify-content:space-between;align-items:flex-start;gap:16px;flex-wrap:wrap;margin-bottom:18px}
.market-head h1{font-size:1.55rem;font-weight:700;margin:0 0 4px;color:#0f172a}
.market-links{display:flex;gap:10px;flex-wrap:wrap;align-items:center}
.market-kpi{display:grid;grid-template-columns:repeat(auto-fit,minmax(175px,1fr));gap:12px;margin-bottom:18px}
.market-kpi-box{background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:14px 16px;box-shadow:0 4px 14px rgba(15,23,42,.04)}
.market-kpi-box .lbl{font-size:.78rem;color:#64748b;font-weight:600;text-transform:uppercase;letter-spacing:.03em}
.market-kpi-box .val{font-size:1.35rem;font-weight:800;color:#0f172a;margin-top:4px}
.market-card{background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:18px;margin:16px 0;box-shadow:0 6px 18px rgba(15,23,42,.04)}
.market-card h2{font-size:1.15rem;font-weight:700;margin:0 0 4px;color:#0f172a}
.market-note{padding:12px 15px;border-radius:10px;margin:12px 0;font-size:.92rem}
.market-ok{background:#e9f8ef;color:#145b34;border:1px solid #bbf7d0}
.market-err{background:#fff0f0;color:#8f2020;border:1px solid #fecaca}
.market-warn{background:#fffbeb;color:#92400e;border:1px solid #fde68a}
.market-filter{display:flex;gap:10px;flex-wrap:wrap;align-items:end;margin:12px 0 14px;padding:12px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px}
.market-filter .fg{display:flex;flex-direction:column;gap:4px;min-width:155px;flex:1 1 170px}
.market-filter label{font-size:.76rem;font-weight:600;color:#475569;margin:0}
.market-filter input,.market-filter select{padding:7px 10px;border:1px solid #cbd5e1;border-radius:8px;font-size:.86rem;background:#fff}
.market-scroll{overflow-x:auto}
.market-table{border-collapse:collapse;width:100%;font-size:.85rem}
.market-table th,.market-table td{padding:10px;border-bottom:1px solid #e5e7eb;text-align:left;vertical-align:top}
.market-table th{background:#f8fafc;color:#475569;font-weight:700;font-size:.78rem;text-transform:uppercase;letter-spacing:.02em}
.market-sub{color:#64748b;font-size:.78rem;line-height:1.4}
.chip{display:inline-block;padding:2px 8px;border-radius:999px;font-size:.72rem;font-weight:700;background:#e2e8f0;color:#1e293b;margin:2px 4px 2px 0;white-space:nowrap}
.chip-ok{background:#dcfce7;color:#166534}
.chip-warn{background:#fef3c7;color:#92400e}
.chip-err{background:#fee2e2;color:#991b1b}
.chip-info{background:#dbeafe;color:#1e40af}
.chip-unique{background:#ede9fe;color:#5b21b6}
.chip-best{background:#ffedd5;color:#9a3412}
.chip-muted{background:#f1f5f9;color:#64748b}
.thumb-logo{width:46px;height:46px;border-radius:8px;object-fit:cover;border:1px solid #cbd5e1;background:#f8fafc}
.thumb-banner{width:116px;height:46px;border-radius:8px;object-fit:cover;border:1px solid #cbd5e1;background:#f8fafc}
.thumb-prod{width:58px;height:58px;border-radius:8px;object-fit:cover;border:1px solid #cbd5e1;background:#f8fafc;flex-shrink:0}
.thumb-empty{width:58px;height:58px;border-radius:8px;border:1px dashed #cbd5e1;background:#f8fafc;color:#94a3b8;display:flex;align-items:center;justify-content:center;font-size:.72rem;flex-shrink:0}
.media-row{display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-top:6px}
.prod-cell{display:flex;gap:10px;align-items:flex-start}
.review-form{min-width:210px;display:flex;flex-direction:column;gap:6px}
.review-form input[type=text],.review-form input:not([type]),.review-form select{padding:6px 8px;border:1px solid #cbd5e1;border-radius:6px;font-size:.82rem;width:100%}
.btn-row{display:flex;gap:5px;flex-wrap:wrap}
.m-btn{border:0;border-radius:6px;padding:5px 10px;font-size:.78rem;font-weight:700;cursor:pointer;text-decoration:none;display:inline-flex;align-items:center;gap:4px}
.m-btn-approve{background:#0f7b3a;color:#fff}
.m-btn-review{background:#d97706;color:#fff}
.m-btn-reject{background:#dc2626;color:#fff}
.m-btn-primary{background:#1d4ed8;color:#fff}
.m-btn-muted{background:#e2e8f0;color:#1e293b}
.digest-inline{margin-top:8px;padding-top:8px;border-top:1px dashed #e2e8f0}
.pager{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-top:12px;font-size:.85rem}
.pager-links{display:flex;gap:8px;align-items:center}
.preview-pre{margin:8px 0 0;padding:10px 12px;background:#fff;border:1px solid #bbf7d0;border-radius:8px;white-space:pre-wrap;font:12.5px/1.45 ui-monospace,SFMono-Regular,Consolas,monospace;color:#0f172a}
</style>

<div class="market-wrap">
    <div class="market-head">
        <div>
            <h1><i class="fas fa-store"></i> B2B 10K Marketplace Moderation</h1>
            <p class="subtitle">Review shop KYC registrations, moderate shop products, and dispatch WhatsApp owner digests.</p>
        </div>
        <div class="market-links">
            <a href="/admin/b2b.php" class="m-btn m-btn-muted"><i class="fas fa-arrow-left"></i> B2B Wholesale Admin</a>
            <a href="/b2b/marketplace.php" class="m-btn m-btn-primary" target="_blank" rel="noopener noreferrer"><i class="fas fa-external-link-alt"></i> View Public Marketplace</a>
        </div>
    </div>

    <?php if (!$canModerate): ?>
        <div class="market-note market-warn">
            <strong>Read-only access (<code>customers.view</code>):</strong> You can inspect KYC applications, products, and digest logs, but approving/rejecting shops, moderating products, and sending WhatsApp digests require <code>customers.edit</code>.
        </div>
    <?php endif; ?>

    <?php if ($notice !== ''): ?>
        <div class="market-note market-ok">
            <strong><?= b2bAdminH($notice) ?></strong>
            <?php if ($digestPreview !== null): ?>
                <div class="market-sub" style="margin-top:6px;">
                    Preview recipient: <code><?= b2bAdminH($digestPreview['phone'] ?? '') ?></code> ·
                    <?= b2bAdminH($digestPreview['shop_name'] ?? '') ?> (<?= b2bAdminH(strtoupper((string)($digestPreview['period_type'] ?? ''))) ?> <?= b2bAdminH($digestPreview['period_key'] ?? '') ?>)
                </div>
                <pre class="preview-pre"><?= b2bAdminH($digestPreview['message'] ?? '') ?></pre>
            <?php endif; ?>
        </div>
    <?php endif; ?>
    <?php if ($error !== ''): ?><div class="market-note market-err"><?= b2bAdminH($error) ?></div><?php endif; ?>

    <div class="market-kpi">
        <div class="market-kpi-box">
            <div class="lbl">Registered Shops</div>
            <div class="val"><?= (int)($shopStats['total_shops'] ?? 0) ?></div>
            <div class="market-sub"><?= (int)($shopStats['approved_shops'] ?? 0) ?> approved · <?= (int)($shopStats['pending_shops'] ?? 0) ?> pending KYC</div>
        </div>
        <div class="market-kpi-box">
            <div class="lbl">Rejected / Revoked Shops</div>
            <div class="val"><?= (int)($shopStats['rejected_shops'] ?? 0) ?></div>
            <div class="market-sub">Hidden from marketplace</div>
        </div>
        <div class="market-kpi-box">
            <div class="lbl">Pending Products</div>
            <div class="val"><?= (int)($prodStats['pending_products'] ?? 0) ?></div>
            <div class="market-sub">Awaiting moderation</div>
        </div>
        <div class="market-kpi-box">
            <div class="lbl">Live / Rejected Products</div>
            <div class="val"><?= (int)($prodStats['approved_products'] ?? 0) ?></div>
            <div class="market-sub"><?= (int)($prodStats['total_products'] ?? 0) ?> total · <?= (int)($prodStats['rejected_products'] ?? 0) ?> rejected</div>
        </div>
    </div>

    <!-- =========================================================
         SHOP REGISTRATION & KYC REVIEW QUEUE
    ========================================================== -->
    <section class="market-card" id="shop-queue">
        <h2>Shop Registration &amp; KYC Review Queue</h2>
        <p class="market-sub">Inspect full owner KYC, tax identifiers, branding media, payout details, and WhatsApp digest opt-ins before approving a shop.</p>

        <form method="get" action="/admin/b2b-marketplace.php#shop-queue" class="market-filter">
            <?php if ($productQ !== ''): ?><input type="hidden" name="product_q" value="<?= b2bAdminH($productQ) ?>"><?php endif; ?>
            <?php if ($productStatus !== 'pending'): ?><input type="hidden" name="product_status" value="<?= b2bAdminH($productStatus) ?>"><?php endif; ?>
            <?php if ($productTag !== 'all'): ?><input type="hidden" name="product_tag" value="<?= b2bAdminH($productTag) ?>"><?php endif; ?>
            <?php if ($productShopId > 0): ?><input type="hidden" name="product_shop_id" value="<?= $productShopId ?>"><?php endif; ?>
            <?php if ($productPage > 1): ?><input type="hidden" name="product_page" value="<?= $productPage ?>"><?php endif; ?>
            <?php if ($digestPage > 1): ?><input type="hidden" name="digest_page" value="<?= $digestPage ?>"><?php endif; ?>
            <input type="hidden" name="shop_page" value="1">

            <div class="fg">
                <label>Search Shops</label>
                <input name="shop_q" value="<?= b2bAdminH($shopQ) ?>" placeholder="Shop, owner, phone, GST, city, pincode">
            </div>
            <div class="fg" style="max-width:185px;">
                <label>KYC Status</label>
                <select name="shop_kyc">
                    <?php foreach (['all' => 'All KYC statuses', 'submitted' => 'Submitted', 'under_review' => 'Under Review', 'approved' => 'Approved', 'rejected' => 'Rejected / Revoked', 'draft' => 'Draft'] as $kVal => $kLbl): ?>
                        <option value="<?= b2bAdminH($kVal) ?>" <?= $shopKyc === $kVal ? 'selected' : '' ?>><?= b2bAdminH($kLbl) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="fg" style="max-width:170px;">
                <label>Approval</label>
                <select name="shop_approved">
                    <option value="all" <?= $shopApproved === 'all' ? 'selected' : '' ?>>All</option>
                    <option value="1" <?= $shopApproved === '1' ? 'selected' : '' ?>>Approved Only</option>
                    <option value="0" <?= $shopApproved === '0' ? 'selected' : '' ?>>Not Approved</option>
                </select>
            </div>
            <div class="btn-row">
                <button type="submit" class="m-btn m-btn-primary" style="padding:8px 14px;">Filter Shops</button>
                <a href="<?= b2bAdminH(b2bAdminMarketUrl(['shop_q' => '', 'shop_kyc' => 'all', 'shop_approved' => 'all', 'shop_page' => 1])) ?>#shop-queue" class="m-btn m-btn-muted" style="padding:8px 12px;">Reset</a>
            </div>
        </form>

        <div class="market-scroll">
            <table class="market-table">
                <thead>
                    <tr>
                        <th>Shop &amp; Media</th>
                        <th>Owner, Contact &amp; WhatsApp Opt-In</th>
                        <th>KYC &amp; Address</th>
                        <th>Bank / UPI Details</th>
                        <th>Status &amp; Moderation</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach (($shops['items'] ?? []) as $shop):
                        $shopId = (int)$shop['id'];
                        $isApproved = (int)($shop['approved'] ?? 0) === 1;
                        $kyc = strtolower(trim((string)($shop['kyc_status'] ?? ($isApproved ? 'approved' : 'pending'))));
                        $kycChip = $isApproved && $kyc === 'approved' ? 'chip-ok' : ($kyc === 'rejected' ? 'chip-err' : 'chip-warn');
                        $logoSrc = b2bAdminSafeImagePath($shop['shop_logo'] ?? null);
                        $bannerSrc = b2bAdminSafeImagePath($shop['shop_banner'] ?? null);
                        $waOptIn = (int)($shop['whatsapp_opt_in'] ?? 0) === 1;
                        $dailyOn = (int)($shop['notify_daily'] ?? 0) === 1;
                        $weeklyOn = (int)($shop['notify_weekly'] ?? 0) === 1;
                        $monthlyOn = (int)($shop['notify_monthly'] ?? 0) === 1;
                        $ownerDisplay = trim((string)($shop['owner_name'] ?? ''));
                        if ($ownerDisplay === '') {
                            $ownerDisplay = trim((string)($shop['contact_name'] ?? '—'));
                        }
                    ?>
                    <tr>
                        <td style="min-width:220px;">
                            <strong><?= b2bAdminH($shop['business_name']) ?></strong>
                            <span class="chip chip-muted">#<?= $shopId ?></span>
                            <div class="market-sub">
                                Category: <?= b2bAdminH($shop['shop_category'] ?: '—') ?> · Type: <?= b2bAdminH($shop['shop_type'] ?: 'retailer') ?><br>
                                <?php if (!empty($shop['shop_slug'])): ?>Slug: <code><?= b2bAdminH($shop['shop_slug']) ?></code><br><?php endif; ?>
                                <?php if (!empty($shop['opening_hours'])): ?>Hours: <?= b2bAdminH($shop['opening_hours']) ?><br><?php endif; ?>
                                Radius: <?= number_format((float)($shop['delivery_radius_km'] ?? 10), 1) ?> km · Min order: ₹<?= number_format((float)($shop['min_order_amount'] ?? 0), 2) ?>
                            </div>
                            <?php if ($logoSrc !== null || $bannerSrc !== null): ?>
                                <div class="media-row">
                                    <?php if ($logoSrc !== null): ?>
                                        <a href="<?= b2bAdminH($logoSrc) ?>" target="_blank" rel="noopener noreferrer" title="Shop Logo">
                                            <img class="thumb-logo" src="<?= b2bAdminH($logoSrc) ?>" alt="Logo" onerror="this.style.display='none'">
                                        </a>
                                    <?php endif; ?>
                                    <?php if ($bannerSrc !== null): ?>
                                        <a href="<?= b2bAdminH($bannerSrc) ?>" target="_blank" rel="noopener noreferrer" title="Shop Banner">
                                            <img class="thumb-banner" src="<?= b2bAdminH($bannerSrc) ?>" alt="Banner" onerror="this.style.display='none'">
                                        </a>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                            <div style="margin-top:6px;">
                                <a class="m-btn m-btn-muted" href="<?= b2bAdminH(b2bAdminMarketUrl(['product_shop_id' => $shopId, 'product_status' => 'all', 'product_page' => 1])) ?>#product-queue">View products</a>
                            </div>
                        </td>
                        <td style="min-width:220px;">
                            <div><strong>Owner:</strong> <?= b2bAdminH($ownerDisplay) ?></div>
                            <?php if (!empty($shop['contact_name']) && $shop['contact_name'] !== $ownerDisplay): ?>
                                <div class="market-sub">Contact: <?= b2bAdminH($shop['contact_name']) ?></div>
                            <?php endif; ?>
                            <div class="market-sub">
                                Phone: <?= b2bAdminH($shop['phone'] ?: '—') ?><br>
                                <?php if (!empty($shop['secondary_phone'])): ?>Alt Phone: <?= b2bAdminH($shop['secondary_phone']) ?><br><?php endif; ?>
                                WhatsApp: <?= b2bAdminH($shop['whatsapp_number'] ?: ($shop['phone'] ?: '—')) ?><br>
                                Email: <?= b2bAdminH($shop['email'] ?: '—') ?>
                            </div>
                            <div style="margin-top:6px;">
                                <span class="chip <?= $waOptIn ? 'chip-ok' : 'chip-err' ?>">WA <?= $waOptIn ? 'Opted In' : 'Opted Out' ?></span>
                                <span class="chip <?= ($waOptIn && $dailyOn) ? 'chip-info' : 'chip-muted' ?>">Daily: <?= $dailyOn ? 'On' : 'Off' ?></span>
                                <span class="chip <?= ($waOptIn && $weeklyOn) ? 'chip-info' : 'chip-muted' ?>">Weekly: <?= $weeklyOn ? 'On' : 'Off' ?></span>
                                <span class="chip <?= ($waOptIn && $monthlyOn) ? 'chip-info' : 'chip-muted' ?>">Monthly: <?= $monthlyOn ? 'On' : 'Off' ?></span>
                            </div>
                        </td>
                        <td style="min-width:230px;">
                            <div class="market-sub">
                                <strong>GSTIN:</strong> <?= b2bAdminH($shop['gst_number'] ?: '—') ?><br>
                                <strong>PAN:</strong> <?= b2bAdminH($shop['pan_number'] ?: '—') ?><br>
                                <strong>FSSAI:</strong> <?= b2bAdminH($shop['fssai_number'] ?: '—') ?>
                            </div>
                            <div class="market-sub" style="margin-top:6px;">
                                <strong>Address:</strong> <?= b2bAdminH($shop['address'] ?: '—') ?><br>
                                <?= b2bAdminH($shop['city'] ?: '—') ?><?= !empty($shop['state']) ? ', ' . b2bAdminH($shop['state']) : '' ?> - <?= b2bAdminH($shop['pincode'] ?: '—') ?>
                            </div>
                        </td>
                        <td style="min-width:190px;">
                            <div class="market-sub">
                                <strong>Holder:</strong> <?= b2bAdminH($shop['bank_account_holder'] ?: '—') ?><br>
                                <strong>Account:</strong> <code><?= b2bAdminH(b2bAdminMaskAccount($shop['bank_account_number'] ?? null)) ?></code><br>
                                <strong>Bank:</strong> <?= b2bAdminH($shop['bank_name'] ?: '—') ?><br>
                                <strong>IFSC:</strong> <?= b2bAdminH($shop['bank_ifsc'] ?: '—') ?><br>
                                <strong>UPI:</strong> <?= b2bAdminH($shop['upi_id'] ?: '—') ?>
                            </div>
                        </td>
                        <td style="min-width:235px;">
                            <div>
                                <span class="chip <?= $kycChip ?>"><?= b2bAdminH(ucwords(str_replace('_', ' ', $kyc))) ?></span>
                                <span class="chip <?= $isApproved ? 'chip-ok' : 'chip-muted' ?>"><?= $isApproved ? 'Approved' : 'Not Approved' ?></span>
                            </div>
                            <?php if (!empty($shop['approved_at'])): ?>
                                <div class="market-sub" style="margin-top:4px;">Approved at: <?= b2bAdminH($shop['approved_at']) ?></div>
                            <?php endif; ?>
                            <?php if (!empty($shop['rejection_reason'])): ?>
                                <div class="market-note market-err" style="padding:6px 8px;margin:6px 0;font-size:.76rem;">
                                    <strong>Previous note:</strong> <?= b2bAdminH($shop['rejection_reason']) ?>
                                </div>
                            <?php endif; ?>

                            <?php if ($canModerate): ?>
                            <form method="post" action="<?= b2bAdminH(b2bAdminMarketUrl()) ?>" class="review-form" style="margin-top:6px;">
                                <input type="hidden" name="csrf_token" value="<?= b2bAdminH($csrf) ?>">
                                <input type="hidden" name="action" value="review_shop">
                                <input type="hidden" name="shop_id" value="<?= $shopId ?>">
                                <input type="text" name="reason" placeholder="Reason if rejecting / note">
                                <div class="btn-row">
                                    <button type="submit" name="decision" value="approve" class="m-btn m-btn-approve">Approve</button>
                                    <button type="submit" name="decision" value="under_review" class="m-btn m-btn-review">Under Review</button>
                                    <button type="submit" name="decision" value="<?= $isApproved ? 'revoke' : 'reject' ?>" class="m-btn m-btn-reject"><?= $isApproved ? 'Revoke' : 'Reject' ?></button>
                                </div>
                            </form>

                            <?php if ($isApproved): ?>
                            <form method="post" action="<?= b2bAdminH(b2bAdminMarketUrl()) ?>" class="digest-inline">
                                <input type="hidden" name="csrf_token" value="<?= b2bAdminH($csrf) ?>">
                                <input type="hidden" name="action" value="send_digest">
                                <input type="hidden" name="shop_id" value="<?= $shopId ?>">
                                <div class="btn-row" style="align-items:center;">
                                    <select name="period_type" style="width:auto;padding:4px 6px;font-size:.76rem;">
                                        <option value="daily">Daily</option>
                                        <option value="weekly">Weekly</option>
                                        <option value="monthly">Monthly</option>
                                    </select>
                                    <label style="font-size:.74rem;display:flex;align-items:center;gap:3px;margin:0;">
                                        <input type="checkbox" name="force" value="1"> Force
                                    </label>
                                    <button type="submit" class="m-btn m-btn-primary">Send Digest</button>
                                    <button type="submit" name="dry_run" value="1" class="m-btn m-btn-muted">Preview</button>
                                </div>
                            </form>
                            <?php endif; ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if (empty($shops['items'])): ?>
                        <tr><td colspan="5" style="text-align:center;color:#64748b;padding:24px;">No shops match the current filters.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="pager">
            <span class="market-sub">
                Shop queue page <?= (int)$shops['page'] ?> of <?= (int)$shops['total_pages'] ?> (<?= (int)$shops['total'] ?> shop<?= (int)$shops['total'] === 1 ? '' : 's' ?>)
            </span>
            <div class="pager-links">
                <?php if ($shopPage > 1): ?>
                    <a class="m-btn m-btn-muted" href="<?= b2bAdminH(b2bAdminMarketUrl(['shop_page' => $shopPage - 1])) ?>#shop-queue">Previous Shops</a>
                <?php endif; ?>
                <?php if ($shopPage < (int)$shops['total_pages']): ?>
                    <a class="m-btn m-btn-muted" href="<?= b2bAdminH(b2bAdminMarketUrl(['shop_page' => $shopPage + 1])) ?>#shop-queue">Next Shops</a>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <!-- =========================================================
         PRODUCT MODERATION QUEUE
    ========================================================== -->
    <section class="market-card" id="product-queue">
        <h2>Product Moderation Queue</h2>
        <p class="market-sub">Only approved products from approved shops are visible on <code>/b2b/marketplace.php</code>.</p>

        <form method="get" action="/admin/b2b-marketplace.php#product-queue" class="market-filter">
            <?php if ($shopQ !== ''): ?><input type="hidden" name="shop_q" value="<?= b2bAdminH($shopQ) ?>"><?php endif; ?>
            <?php if ($shopKyc !== 'all'): ?><input type="hidden" name="shop_kyc" value="<?= b2bAdminH($shopKyc) ?>"><?php endif; ?>
            <?php if ($shopApproved !== 'all'): ?><input type="hidden" name="shop_approved" value="<?= b2bAdminH($shopApproved) ?>"><?php endif; ?>
            <?php if ($shopPage > 1): ?><input type="hidden" name="shop_page" value="<?= $shopPage ?>"><?php endif; ?>
            <?php if ($productShopId > 0): ?><input type="hidden" name="product_shop_id" value="<?= $productShopId ?>"><?php endif; ?>
            <?php if ($digestPage > 1): ?><input type="hidden" name="digest_page" value="<?= $digestPage ?>"><?php endif; ?>
            <input type="hidden" name="product_page" value="1">

            <div class="fg">
                <label>Search Products</label>
                <input name="product_q" value="<?= b2bAdminH($productQ) ?>" placeholder="Product, SKU, brand, category, shop">
            </div>
            <div class="fg" style="max-width:185px;">
                <label>Moderation Status</label>
                <select name="product_status">
                    <?php foreach (['pending' => 'Pending Review', 'approved' => 'Approved', 'rejected' => 'Rejected', 'all' => 'All Products'] as $stVal => $stLbl): ?>
                        <option value="<?= b2bAdminH($stVal) ?>" <?= $productStatus === $stVal ? 'selected' : '' ?>><?= b2bAdminH($stLbl) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="fg" style="max-width:170px;">
                <label>Tag Filter</label>
                <select name="product_tag">
                    <?php foreach (['all' => 'All tags', 'unique' => 'Unique', 'best_selling' => 'Best Seller', 'new_arrival' => 'New Arrival', 'standard' => 'Standard'] as $tVal => $tLbl): ?>
                        <option value="<?= b2bAdminH($tVal) ?>" <?= $productTag === $tVal ? 'selected' : '' ?>><?= b2bAdminH($tLbl) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="btn-row">
                <button type="submit" class="m-btn m-btn-primary" style="padding:8px 14px;">Filter Products</button>
                <a href="<?= b2bAdminH(b2bAdminMarketUrl(['product_q' => '', 'product_status' => 'pending', 'product_tag' => 'all', 'product_shop_id' => 0, 'product_page' => 1])) ?>#product-queue" class="m-btn m-btn-muted" style="padding:8px 12px;">Reset</a>
            </div>
        </form>

        <?php if ($productShopId > 0): ?>
            <div class="market-sub" style="margin-bottom:10px;">
                Filtering products for Shop #<?= $productShopId ?> ·
                <a href="<?= b2bAdminH(b2bAdminMarketUrl(['product_shop_id' => 0, 'product_page' => 1])) ?>#product-queue">Show all shops</a>
            </div>
        <?php endif; ?>

        <div class="market-scroll">
            <table class="market-table">
                <thead>
                    <tr>
                        <th>Product &amp; Specifications</th>
                        <th>Shop</th>
                        <th>Pricing, Wholesale &amp; Stock</th>
                        <th>Badges &amp; Status</th>
                        <th>Review</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach (($products['items'] ?? []) as $product):
                        $prodId = (int)$product['id'];
                        $imgSrc = b2bAdminSafeImagePath($product['image_path'] ?? null);
                        $appStat = strtolower(trim((string)($product['approval_status'] ?? 'pending')));
                        $appChip = $appStat === 'approved' ? 'chip-ok' : ($appStat === 'rejected' ? 'chip-err' : 'chip-warn');
                        $isUnique = (int)($product['is_unique'] ?? 0) === 1;
                        $isBest = (int)($product['is_best_seller'] ?? 0) === 1;
                        $wMin = (int)($product['wholesale_min_qty'] ?? 0);
                        $wPrice = (float)($product['wholesale_price'] ?? 0);
                        $mrp = (float)($product['mrp'] ?? 0);
                        $stock = (int)($product['stock'] ?? 0);
                        $lowThresh = (int)($product['low_stock_threshold'] ?? 5);
                    ?>
                    <tr>
                        <td style="min-width:270px;">
                            <div class="prod-cell">
                                <?php if ($imgSrc !== null): ?>
                                    <a href="<?= b2bAdminH($imgSrc) ?>" target="_blank" rel="noopener noreferrer">
                                        <img class="thumb-prod" src="<?= b2bAdminH($imgSrc) ?>" alt="<?= b2bAdminH($product['product_name']) ?>" onerror="this.style.display='none'">
                                    </a>
                                <?php else: ?>
                                    <div class="thumb-empty">No img</div>
                                <?php endif; ?>
                                <div>
                                    <strong><?= b2bAdminH($product['product_name']) ?></strong>
                                    <span class="chip chip-muted">#<?= $prodId ?></span>
                                    <div class="market-sub">
                                        <strong>Brand:</strong> <?= b2bAdminH($product['brand'] ?: '—') ?> ·
                                        <strong>Category:</strong> <?= b2bAdminH($product['category'] ?: '—') ?><br>
                                        <strong>SKU:</strong> <?= b2bAdminH($product['sku'] ?: '—') ?> ·
                                        <strong>Barcode:</strong> <?= b2bAdminH($product['barcode'] ?: '—') ?><br>
                                        <strong>Unit:</strong> <?= b2bAdminH($product['unit'] ?: 'unit') ?> ·
                                        <strong>Listing Status:</strong> <?= b2bAdminH(ucwords(str_replace('_', ' ', (string)($product['status'] ?? 'active')))) ?>
                                    </div>
                                    <?php if (!empty($product['description'])): ?>
                                        <div class="market-sub" style="margin-top:4px;"><?= b2bAdminH(mb_strimwidth((string)$product['description'], 0, 180, '...')) ?></div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </td>
                        <td style="min-width:170px;">
                            <strong><?= b2bAdminH($product['shop_name'] ?? 'Shop') ?></strong>
                            <div class="market-sub">
                                Shop #<?= (int)($product['b2b_customer_id'] ?? 0) ?> · <?= b2bAdminH($product['shop_city'] ?? '—') ?><br>
                                <?= b2bAdminH($product['shop_phone'] ?? '') ?>
                            </div>
                            <span class="chip <?= (int)($product['shop_approved'] ?? 0) === 1 ? 'chip-ok' : 'chip-warn' ?>">
                                <?= (int)($product['shop_approved'] ?? 0) === 1 ? 'Shop Approved' : 'Shop ' . b2bAdminH($product['shop_kyc_status'] ?? 'Pending') ?>
                            </span>
                        </td>
                        <td style="min-width:190px;">
                            <div><strong>₹<?= number_format((float)$product['selling_price'], 2) ?></strong> <span class="market-sub">/ <?= b2bAdminH($product['unit'] ?: 'unit') ?></span></div>
                            <?php if ($mrp > 0): ?>
                                <div class="market-sub">MRP: ₹<?= number_format($mrp, 2) ?></div>
                            <?php endif; ?>
                            <?php if ($wMin > 0 && $wPrice > 0): ?>
                                <div class="market-sub" style="color:#145b34;font-weight:600;">Wholesale: ₹<?= number_format($wPrice, 2) ?> (<?= $wMin ?>+ qty)</div>
                            <?php else: ?>
                                <div class="market-sub">Wholesale min qty: <?= max(1, $wMin) ?> (no tier price)</div>
                            <?php endif; ?>
                            <div class="market-sub" style="margin-top:4px;">
                                <strong>Stock:</strong> <?= $stock ?>
                                <?php if ($stock <= $lowThresh): ?><span class="chip chip-warn">Low (&le;<?= $lowThresh ?>)</span><?php endif; ?><br>
                                <?= (int)($product['views_count'] ?? 0) ?> views · <?= (int)($product['sales_count'] ?? 0) ?> sold
                            </div>
                        </td>
                        <td style="min-width:170px;">
                            <div>
                                <span class="chip <?= $appChip ?>"><?= b2bAdminH(ucfirst($appStat)) ?></span>
                                <span class="chip chip-muted"><?= b2bAdminH(ucwords(str_replace('_', ' ', (string)($product['listing_tag'] ?? 'standard')))) ?></span>
                            </div>
                            <div style="margin-top:4px;">
                                <?php if ($isUnique): ?><span class="chip chip-unique">Unique</span><?php endif; ?>
                                <?php if ($isBest): ?><span class="chip chip-best">Best Seller</span><?php endif; ?>
                            </div>
                            <?php if (!empty($product['rejection_reason'])): ?>
                                <div class="market-note market-err" style="padding:6px 8px;margin:6px 0;font-size:.76rem;">
                                    <strong>Note:</strong> <?= b2bAdminH($product['rejection_reason']) ?>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td style="min-width:215px;">
                            <?php if ($canModerate): ?>
                            <form method="post" action="<?= b2bAdminH(b2bAdminMarketUrl()) ?>" class="review-form">
                                <input type="hidden" name="csrf_token" value="<?= b2bAdminH($csrf) ?>">
                                <input type="hidden" name="action" value="review_product">
                                <input type="hidden" name="product_id" value="<?= $prodId ?>">
                                <input type="text" name="reason" placeholder="Reason if rejecting">
                                <div class="btn-row">
                                    <button type="submit" name="decision" value="approve" class="m-btn m-btn-approve">Approve</button>
                                    <button type="submit" name="decision" value="reject" class="m-btn m-btn-reject">Reject</button>
                                    <?php if ($appStat !== 'pending'): ?>
                                        <button type="submit" name="decision" value="pending" class="m-btn m-btn-review">Pending</button>
                                    <?php endif; ?>
                                </div>
                            </form>
                            <?php else: ?>
                                <span class="market-sub">Read-only</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if (empty($products['items'])): ?>
                        <tr><td colspan="5" style="text-align:center;color:#64748b;padding:24px;">No products found for this moderation filter.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="pager">
            <span class="market-sub">
                Product queue page <?= (int)$products['page'] ?> of <?= (int)$products['total_pages'] ?> (<?= (int)$products['total'] ?> product<?= (int)$products['total'] === 1 ? '' : 's' ?>)
            </span>
            <div class="pager-links">
                <?php if ($productPage > 1): ?>
                    <a class="m-btn m-btn-muted" href="<?= b2bAdminH(b2bAdminMarketUrl(['product_page' => $productPage - 1])) ?>#product-queue">Previous Products</a>
                <?php endif; ?>
                <?php if ($productPage < (int)$products['total_pages']): ?>
                    <a class="m-btn m-btn-muted" href="<?= b2bAdminH(b2bAdminMarketUrl(['product_page' => $productPage + 1])) ?>#product-queue">Next Products</a>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <!-- =========================================================
         WHATSAPP OWNER DIGEST DISPATCH & LOGS
    ========================================================== -->
    <section class="market-card" id="digest-console">
        <h2>WhatsApp Owner Digest Dispatch &amp; Delivery Logs</h2>
        <p class="market-sub">
            Provider: <code><?= b2bAdminH($waStatus['provider'] ?? 'log') ?></code> ·
            Cloud API: <span class="chip <?= !empty($waStatus['configured']) ? 'chip-ok' : 'chip-warn' ?>"><?= !empty($waStatus['configured']) ? 'Configured' : 'Not Configured / Dev Mode' ?></span> ·
            Digest Template: <span class="chip <?= !empty($waStatus['b2b_digest_template_configured']) ? 'chip-ok' : 'chip-warn' ?>"><?= !empty($waStatus['b2b_digest_template_configured']) ? 'Set' : 'Missing' ?></span>
        </p>

        <?php if ($canModerate && !empty($digestShopChoices)): ?>
        <form method="post" action="<?= b2bAdminH(b2bAdminMarketUrl()) ?>" class="market-filter">
            <input type="hidden" name="csrf_token" value="<?= b2bAdminH($csrf) ?>">
            <input type="hidden" name="action" value="send_digest">
            <div class="fg">
                <label>Approved Shop</label>
                <select name="shop_id" required>
                    <?php foreach ($digestShopChoices as $choice): ?>
                        <option value="<?= (int)$choice['id'] ?>">
                            <?= b2bAdminH($choice['business_name']) ?> (<?= b2bAdminH($choice['city']) ?>) — <?= (int)$choice['whatsapp_opt_in'] === 1 ? 'Opted In' : 'Opted Out' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="fg" style="max-width:145px;">
                <label>Period</label>
                <select name="period_type">
                    <option value="daily">Daily</option>
                    <option value="weekly">Weekly</option>
                    <option value="monthly">Monthly</option>
                </select>
            </div>
            <div class="fg" style="max-width:155px;">
                <label>Window</label>
                <select name="window">
                    <option value="current">Current Window</option>
                    <option value="completed">Last Completed</option>
                </select>
            </div>
            <div class="fg" style="max-width:130px;justify-content:center;">
                <label style="display:flex;align-items:center;gap:6px;cursor:pointer;">
                    <input type="checkbox" name="force" value="1"> Force resend
                </label>
            </div>
            <div class="btn-row">
                <button type="submit" class="m-btn m-btn-primary" style="padding:8px 14px;">Send WhatsApp Digest</button>
                <button type="submit" name="dry_run" value="1" class="m-btn m-btn-muted" style="padding:8px 12px;">Dry-Run Preview</button>
            </div>
        </form>
        <?php endif; ?>

        <div class="market-scroll">
            <table class="market-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Shop</th>
                        <th>Period</th>
                        <th>Channel / Recipient</th>
                        <th>Status &amp; Provider</th>
                        <th>Timestamp</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach (($digestLogs['items'] ?? []) as $log):
                        $delivStat = strtolower((string)($log['delivery_status'] ?? 'pending'));
                        $delivChip = $delivStat === 'sent' ? 'chip-ok' : ($delivStat === 'failed' ? 'chip-err' : 'chip-warn');
                    ?>
                    <tr>
                        <td>#<?= (int)$log['id'] ?></td>
                        <td>
                            <strong><?= b2bAdminH($log['shop_name'] ?: ('Shop #' . (int)$log['b2b_customer_id'])) ?></strong>
                            <div class="market-sub"><?= b2bAdminH($log['shop_city'] ?? '') ?></div>
                        </td>
                        <td><?= b2bAdminH(ucfirst((string)$log['period_type'])) ?> · <code><?= b2bAdminH($log['period_key']) ?></code></td>
                        <td>
                            <code><?= b2bAdminH($log['channel'] ?? 'whatsapp') ?></code><br>
                            <span class="market-sub"><?= b2bAdminH($log['recipient_phone'] ?? '—') ?></span>
                        </td>
                        <td>
                            <span class="chip <?= $delivChip ?>"><?= b2bAdminH(ucfirst($delivStat)) ?></span>
                            <span class="market-sub"><?= b2bAdminH($log['provider_driver'] ?? '') ?></span>
                            <?php if (!empty($log['error_message'])): ?>
                                <div class="market-sub" style="color:#991b1b;"><?= b2bAdminH($log['error_message']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="market-sub">
                            <?= b2bAdminH($log['sent_at'] ?: ($log['created_at'] ?? '—')) ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if (empty($digestLogs['items'])): ?>
                        <tr><td colspan="6" style="text-align:center;color:#64748b;padding:18px;">No owner digest deliveries logged yet.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ((int)$digestLogs['total_pages'] > 1): ?>
        <div class="pager">
            <span class="market-sub">Digest log page <?= (int)$digestLogs['page'] ?> of <?= (int)$digestLogs['total_pages'] ?> (<?= (int)$digestLogs['total'] ?> logs)</span>
            <div class="pager-links">
                <?php if ($digestPage > 1): ?>
                    <a class="m-btn m-btn-muted" href="<?= b2bAdminH(b2bAdminMarketUrl(['digest_page' => $digestPage - 1])) ?>#digest-console">Previous Logs</a>
                <?php endif; ?>
                <?php if ($digestPage < (int)$digestLogs['total_pages']): ?>
                    <a class="m-btn m-btn-muted" href="<?= b2bAdminH(b2bAdminMarketUrl(['digest_page' => $digestPage + 1])) ?>#digest-console">Next Logs</a>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>
    </section>
</div>
<?php require_once __DIR__ . '/inc/footer.php'; ?>
