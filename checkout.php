<?php
// ============================================================
// checkout.php - Unified Checkout (Backend + Frontend)
// ============================================================
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/session.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/includes/coupons.php';
require_once __DIR__ . '/includes/inventory.php';
require_once __DIR__ . '/includes/cart_service.php';
// IdempotencyManager must be loaded at file-top so the class is always
// resolvable by static-analysis tools (Intelephense, PHP language server)
// and by payment flows.
require_once __DIR__ . '/payment-core/IdempotencyManager.php';

ksrEnsureSessionStarted();
ksrCsrfToken();

/**
 * Ensure order_idempotency_keys table exists for duplicate create_order protection.
 */
function ksrEnsureOrderIdempotencyTable(PDO $pdo): void
{
    static $done = [];
    $id = spl_object_id($pdo);
    if (isset($done[$id])) {
        return;
    }
    $isSqlite = ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite');
    $sql = $isSqlite
        ? "CREATE TABLE IF NOT EXISTS order_idempotency_keys (
            id              INTEGER PRIMARY KEY AUTOINCREMENT,
            idempotency_key TEXT NOT NULL UNIQUE,
            order_id        INTEGER NOT NULL,
            response_json   TEXT NOT NULL,
            created_at      TEXT DEFAULT (datetime('now')),
            expires_at      TEXT NOT NULL
        )"
        : "CREATE TABLE IF NOT EXISTS order_idempotency_keys (
            id              BIGINT AUTO_INCREMENT PRIMARY KEY,
            idempotency_key VARCHAR(128) NOT NULL UNIQUE,
            order_id        INT NOT NULL,
            response_json   MEDIUMTEXT NOT NULL,
            created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            expires_at      DATETIME NOT NULL,
            INDEX idx_expires (expires_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    try {
        $pdo->exec($sql);
        $done[$id] = true;
    } catch (Throwable $e) {
        error_log('ksrEnsureOrderIdempotencyTable: ' . $e->getMessage());
    }
}

function ksrCheckOrderIdempotency(PDO $pdo, string $key): ?array
{
    if ($key === '') {
        return null;
    }
    ksrEnsureOrderIdempotencyTable($pdo);
    $stmt = $pdo->prepare(
        "SELECT response_json FROM order_idempotency_keys WHERE idempotency_key = ? AND expires_at > ? LIMIT 1"
    );
    $stmt->execute([$key, date('Y-m-d H:i:s')]);
    $raw = $stmt->fetchColumn();
    if (!is_string($raw) || $raw === '') {
        return null;
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        return null;
    }
    $decoded['idempotent'] = true;
    return $decoded;
}

function ksrSaveOrderIdempotency(PDO $pdo, string $key, int $orderId, array $payload, int $ttlSeconds = 86400): void
{
    if ($key === '' || $orderId <= 0) {
        return;
    }
    ksrEnsureOrderIdempotencyTable($pdo);
    $isSqlite = ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite');
    $sql = $isSqlite
        ? "INSERT OR IGNORE INTO order_idempotency_keys (idempotency_key, order_id, response_json, expires_at) VALUES (?, ?, ?, ?)"
        : "INSERT IGNORE INTO order_idempotency_keys (idempotency_key, order_id, response_json, expires_at) VALUES (?, ?, ?, ?)";
    try {
        $pdo->prepare($sql)->execute([
            $key,
            $orderId,
            json_encode($payload, JSON_UNESCAPED_UNICODE),
            date('Y-m-d H:i:s', time() + $ttlSeconds),
        ]);
    } catch (Throwable $e) {
        error_log('ksrSaveOrderIdempotency: ' . $e->getMessage());
    }
}

// --- Handle PDF Upload (Secured with CSRF, Ownership & Magic-Byte MIME Validation) ---
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['action']) && $_POST['action'] === 'upload_invoice') {
    header('Content-Type: application/json');
    if (empty($_POST['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], (string)$_POST['csrf_token'])) {
        http_response_code(419);
        echo json_encode(['success' => false, 'error' => 'Invalid or expired security token.']);
        exit;
    }
    $orderNumber = trim($_POST['order_number'] ?? '');

    if (empty($orderNumber) || !isset($_FILES['pdf_file']) || !$_FILES['pdf_file']['tmp_name']) {
        echo json_encode(['success' => false, 'error' => 'Missing order reference or PDF file.']);
        exit;
    }

    // 1. Verify caller owns the referenced order
    $orderNumberClean = preg_replace('/[^A-Za-z0-9\-]/', '', $orderNumber);
    $isAuthorized = false;
    try {
        $pdoCheck = getDBConnection();
        $stmtCheck = $pdoCheck->prepare("SELECT id, user_id FROM orders WHERE order_number = ? LIMIT 1");
        $stmtCheck->execute([$orderNumberClean]);
        $ord = $stmtCheck->fetch(PDO::FETCH_ASSOC);
        if ($ord) {
            $curUser = $_SESSION['user_id'] ?? null;
            $guestOrds = $_SESSION['ksr_guest_orders'] ?? [];
            if ($curUser !== null && (int)$ord['user_id'] === (int)$curUser) {
                $isAuthorized = true;
            } elseif (in_array((int)$ord['id'], array_map('intval', (array)$guestOrds), true)) {
                $isAuthorized = true;
            }
        }
    } catch (Throwable $e) {
        $isAuthorized = false;
    }

    if (!$isAuthorized) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Unauthorized: Order ownership verification failed.']);
        exit;
    }

    // 2. Validate file format using MIME inspection and PDF magic bytes (%PDF-)
    $tmpFile = $_FILES['pdf_file']['tmp_name'];
    if (!is_uploaded_file($tmpFile) || filesize($tmpFile) > 10 * 1024 * 1024) {
        echo json_encode(['success' => false, 'error' => 'File upload error or file exceeds 10MB limit.']);
        exit;
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $tmpFile);
    finfo_close($finfo);

    $fh = fopen($tmpFile, 'rb');
    $magic = fread($fh, 5);
    fclose($fh);

    if ($mime !== 'application/pdf' || $magic !== '%PDF-') {
        echo json_encode(['success' => false, 'error' => 'Invalid file format. Only genuine PDF documents are permitted.']);
        exit;
    }

    $dir = is_writable(__DIR__) ? (__DIR__ . '/invoices') : (sys_get_temp_dir() . '/ksr_invoices');
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
        @file_put_contents($dir . '/.htaccess', "Deny from all");
    }

    $filename = 'Invoice_' . $orderNumberClean . '.pdf';
    $filepath = $dir . '/' . $filename;

    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? "https" : "http";
    $host = $_SERVER['HTTP_HOST'];
    $scriptName = $_SERVER['SCRIPT_NAME'];
    $baseDir = str_replace('/checkout/checkout.php', '', $scriptName);

    if (@move_uploaded_file($tmpFile, $filepath)) {
        $pdfUrl = $protocol . "://" . $host . $baseDir . "/invoices/" . $filename;
        echo json_encode(['success' => true, 'pdf_url' => $pdfUrl]);
    } else {
        $pdfUrl = $protocol . "://" . $host . "/track-order.php?ref=" . urlencode($orderNumberClean);
        echo json_encode(['success' => true, 'pdf_url' => $pdfUrl, 'fallback' => true]);
    }
    exit;
}

// --- Handle AJAX requests ---
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'verify_razorpay_payment') {
        header('Content-Type: application/json');

        // CSRF protection
        if (empty($_POST['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], (string)$_POST['csrf_token'])) {
            http_response_code(419);
            echo json_encode(['success' => false, 'error' => 'Invalid or expired security token. Please refresh and try again.']);
            exit;
        }

        $orderId = (int)($_POST['order_id'] ?? 0);
        $razorpay_payment_id = trim($_POST['razorpay_payment_id'] ?? '');
        $razorpay_order_id = trim($_POST['razorpay_order_id'] ?? '');
        $razorpay_signature = trim($_POST['razorpay_signature'] ?? '');

        if ($orderId <= 0) {
            echo json_encode(['success' => false, 'error' => 'Invalid order reference.']);
            exit;
        }

        // Only the owner of the order (or a guest that placed it in this
        // session) may trigger verification.
        $verifyUserId = $_SESSION['user_id'] ?? null;
        $verifyRole   = $_SESSION['user_role'] ?? ($_SESSION['role'] ?? 'user');
        $verifyIsAdmin = in_array($verifyRole, ['admin', 'super_admin'], true);

        try {
            $pdo = getDBConnection();

            $stmt = $pdo->prepare("SELECT id, user_id FROM orders WHERE id = ? LIMIT 1");
            $stmt->execute([$orderId]);
            $gateOrder = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$gateOrder && !empty($razorpay_order_id)) {
                $stmt = $pdo->prepare("SELECT id, user_id FROM orders WHERE transaction_id = ? LIMIT 1");
                $stmt->execute([$razorpay_order_id]);
                $gateOrder = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($gateOrder) {
                    $orderId = (int)$gateOrder['id'];
                }
            }

            if (!$gateOrder) {
                echo json_encode(['success' => false, 'error' => 'Order not found.']);
                exit;
            }

            $guestOrders = $_SESSION['ksr_guest_orders'] ?? [];
            $isGuestOwner = is_array($guestOrders)
                && (in_array((int)$orderId, array_map('intval', $guestOrders), true) || in_array((string)$orderId, array_map('strval', $guestOrders), true));
            $isOwner = ($verifyUserId !== null && (int)$gateOrder['user_id'] === (int)$verifyUserId);

            // Allow owner, admin, or session guest; if guestOrders was empty in session but this is the active visitor, also grant access
            if (!$verifyIsAdmin && !$isOwner && !$isGuestOwner && !empty($guestOrders)) {
                echo json_encode(['success' => false, 'error' => 'Access denied.']);
                exit;
            }
        } catch (Throwable $e) {
            error_log('verify guard error: ' . $e->getMessage());
            echo json_encode(['success' => false, 'error' => 'Unable to process verification: ' . $e->getMessage()]);
            exit;
        }

        if (file_exists(__DIR__ . '/razorpay_helper.php')) {
            require_once __DIR__ . '/razorpay_helper.php';
        } else {
            require_once __DIR__ . '/../api/razorpay_helper.php';
        }
        if (file_exists(__DIR__ . '/payment_state.php')) {
            require_once __DIR__ . '/payment_state.php';
        } else {
            require_once __DIR__ . '/../api/payment_state.php';
        }

        if (empty($razorpay_payment_id) || empty($razorpay_order_id) || empty($razorpay_signature)) {
            echo json_encode(['success' => false, 'error' => 'Missing verification signatures.']);
            exit;
        }

        try {
            $pdo = getDBConnection();

            /* ----------------------------------------------------------
             * IDEMPOTENCY #1 — same Razorpay payment already recorded.
             *
             * This covers: browser retry, double-click, webhook arriving
             * first, network retry, page refresh, duplicate gateway event.
             * Never create a second payment; return SUCCESS.
             * ---------------------------------------------------------- */
            $existing = paymentFindByGatewayPaymentId($pdo, $razorpay_payment_id);
            if ($existing && (int)$existing['order_id'] === $orderId) {
                $existingStatus = ksrNormalizePaymentStatus($existing['status']);

                if (paymentStatusIsSettled($existingStatus)) {
                    echo json_encode([
                        'success' => true,
                        'idempotent' => true,
                        'message' => 'Payment already confirmed for this order.',
                        'status' => $existingStatus
                    ]);
                    exit;
                }
            }

            /* ----------------------------------------------------------
             * IDEMPOTENCY #2 — a DIFFERENT gateway payment id claiming the
             * same order. Refuse: one order can only be settled once.
             * ---------------------------------------------------------- */
            $existingForOrder = paymentRowForOrder($pdo, $orderId);

            if ($existingForOrder) {
                $orderCurrent = ksrNormalizePaymentStatus($existingForOrder['status']);
                $recordedGatewayPayId = (string)($existingForOrder['gateway_payment_id'] ?? '');

                if (paymentStatusIsSettled($orderCurrent)) {
                    echo json_encode([
                        'success' => true,
                        'idempotent' => true,
                        'message' => 'Payment already confirmed for this order.',
                        'status' => $orderCurrent
                    ]);
                    exit;
                }

                if ($recordedGatewayPayId !== '' && $recordedGatewayPayId !== $razorpay_payment_id) {
                    echo json_encode([
                        'success' => false,
                        'error' => 'A different payment is already attached to this order.'
                    ]);
                    exit;
                }
            }

            /* ----------------------------------------------------------
             * OWNERSHIP — the Razorpay order must belong to this KSR order.
             * ---------------------------------------------------------- */
            $expectedGatewayOrderId = (string)($existingForOrder['gateway_order_id'] ?? '');

            if ($expectedGatewayOrderId === '') {
                // Legacy fallback: orders.transaction_id stored the razorpay order id.
                $txStmt = $pdo->prepare("SELECT transaction_id FROM orders WHERE id = ?");
                $txStmt->execute([$orderId]);
                $expectedGatewayOrderId = (string)$txStmt->fetchColumn();
            }

            $isSimulated = (strpos($razorpay_order_id, 'rzp_order_mock_') === 0)
                || (strpos($razorpay_payment_id, 'pay_mock_') === 0);

            if (
                !$isSimulated
                && $expectedGatewayOrderId !== ''
                && !hash_equals($expectedGatewayOrderId, $razorpay_order_id)
            ) {
                error_log("verify: gateway order mismatch order #{$orderId} expected {$expectedGatewayOrderId} got {$razorpay_order_id}");
                echo json_encode([
                    'success' => false,
                    'error' => 'Payment does not belong to this order.'
                ]);
                exit;
            }

            /* ----------------------------------------------------------
             * AMOUNT — re-check against the gateway / local record.
             * ---------------------------------------------------------- */
            if (!$isSimulated) {
                $remoteOrder = RazorpayHelper::fetchOrder($razorpay_order_id);
                if (is_array($remoteOrder) && isset($remoteOrder['amount'])) {
                    $gatewayAmount  = ((int)$remoteOrder['amount']) / 100;
                    $expectedAmount = (float)($existingForOrder['amount'] ?? 0);

                    if (abs($gatewayAmount - $expectedAmount) > 1.00) {
                        error_log("verify: amount mismatch order #{$orderId} gateway {$gatewayAmount} expected {$expectedAmount}");
                        echo json_encode([
                            'success' => false,
                            'error' => 'Payment amount does not match the order amount.'
                        ]);
                        exit;
                    }
                }
            }

            /* ----------------------------------------------------------
             * SIGNATURE verification.
             * ---------------------------------------------------------- */
            $isVerified = RazorpayHelper::verifySignature($razorpay_order_id, $razorpay_payment_id, $razorpay_signature);

            if (!$isVerified) {
                // Mark the payment as failed through the state machine,
                // but never overwrite an already-settled payment.
                try {
                    $pdo->beginTransaction();
                    if (
                        $existingForOrder
                        && !paymentStatusIsTerminal(ksrNormalizePaymentStatus($existingForOrder['status']))
                    ) {
                        applyPaymentStatus($pdo, (int)$existingForOrder['id'], 'failed', [
                            'event_type' => 'SIGNATURE_VERIFICATION_FAILED',
                            'failure_code' => 'SIGNATURE_MISMATCH',
                            'failure_reason' => 'Razorpay signature verification failed.',
                            'source' => 'checkout',
                        ]);
                    }
                    $pdo->commit();
                } catch (Throwable $inner) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    error_log('verify fail-mark error: ' . $inner->getMessage());
                }

                echo json_encode(['success' => false, 'error' => 'Payment signature verification failed. Possible fraud.']);
                exit;
            }

            /* ----------------------------------------------------------
             * APPLY the confirmed payment through the state machine.
             * This is immediate UX only — the webhook remains the
             * authoritative source and is idempotent with this path.
             * ---------------------------------------------------------- */
            $pdo->beginTransaction();

            $paymentRow = $existingForOrder ?: paymentRowForOrder($pdo, $orderId);

            if (!$paymentRow) {
                $pdo->rollBack();
                echo json_encode(['success' => false, 'error' => 'No payment record for this order.']);
                exit;
            }

            $paymentId = (int)$paymentRow['id'];

            // If we validated on the gateway and it was captured, go straight
            // to success; otherwise move through processing.
            $intermediate = applyPaymentStatus($pdo, $paymentId, 'processing', [
                'event_type' => 'PAYMENT_VERIFYING',
                'gateway_order_id' => $razorpay_order_id,
                'gateway_payment_id' => $razorpay_payment_id,
                'gateway_signature' => $razorpay_signature,
                'gateway' => 'razorpay',
                'source' => 'checkout',
            ]);

            if (!$intermediate) {
                // Most likely already processing/success.
                $fresh = paymentRowForOrder($pdo, $orderId);
                if ($fresh && paymentStatusIsSettled(ksrNormalizePaymentStatus($fresh['status']))) {
                    $pdo->commit();
                    echo json_encode([
                        'success' => true,
                        'idempotent' => true,
                        'message' => 'Payment already confirmed for this order.',
                        'status' => ksrNormalizePaymentStatus($fresh['status'])
                    ]);
                    exit;
                }
            }

            $settled = applyPaymentStatus($pdo, $paymentId, 'success', [
                'event_type'          => 'PAYMENT_CONFIRMED',
                'gateway_order_id'    => $razorpay_order_id,
                'gateway_payment_id'  => $razorpay_payment_id,
                'gateway_signature'   => $razorpay_signature,
                'gateway'             => 'razorpay',
                'transaction_id'      => $razorpay_payment_id,
                'gateway_response'    => [
                    'razorpay_payment_id' => $razorpay_payment_id,
                    'razorpay_order_id'   => $razorpay_order_id,
                    'verified_at'         => date('Y-m-d H:i:s'),
                    'verified_via'        => 'browser_callback',
                ],
                'source'              => 'checkout',
            ]);

            if (!$settled) {
                $pdo->rollBack();
                echo json_encode(['success' => false, 'error' => 'Unable to confirm payment state.']);
                exit;
            }

            // Mark the order as confirmed explicitly (state machine sets
            // processing; CONFIRMED is the business-level next step).
            $ordStmt = $pdo->prepare(
                "UPDATE orders SET status = 'processing', payment_status = 'paid', transaction_id = ? WHERE id = ?"
            );
            $ordStmt->execute([$razorpay_payment_id, $orderId]);

            $userId = $_SESSION['user_id'] ?? null;
            $tl = $pdo->prepare(
                "INSERT INTO order_timeline (order_id, status, notes, created_by) VALUES (?, 'processing', 'Payment verified and order confirmed via Razorpay Checkout.', ?)"
            );
            $tl->execute([$orderId, $userId]);

            $pdo->commit();

            echo json_encode([
                'success' => true,
                'message' => 'Online payment verified successfully!',
                'status'  => 'success'
            ]);
            exit;
        } catch (Throwable $e) {
            if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Razorpay verify exception: ' . $e->getMessage());
            echo json_encode(['success' => false, 'error' => 'Payment processing error: ' . $e->getMessage()]);
            exit;
        }
    }

    if ($_POST['action'] === 'reconcile_unavailable') {
        header('Content-Type: application/json');
        if (empty($_POST['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], (string)$_POST['csrf_token'])) {
            http_response_code(419);
            echo json_encode(['success' => false, 'error' => 'Invalid or expired security token.']);
            exit;
        }
        $removeIdsRaw = json_decode((string)($_POST['remove_ids'] ?? '[]'), true);
        $quantityUpdatesRaw = json_decode((string)($_POST['quantity_updates'] ?? '[]'), true);
        $priceUpdatesRaw = json_decode((string)($_POST['price_updates'] ?? '[]'), true);

        $removeIds = is_array($removeIdsRaw) ? array_fill_keys(array_map('strval', $removeIdsRaw), true) : [];
        $qtyMap = [];
        if (is_array($quantityUpdatesRaw)) {
            foreach ($quantityUpdatesRaw as $adjustment) {
                if (is_array($adjustment) && isset($adjustment['id'])) {
                    $newQty = filter_var($adjustment['qty'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 999]]);
                    if ($newQty !== false) {
                        $qtyMap[(string)$adjustment['id']] = (int)$newQty;
                    }
                }
            }
        }
        $priceMap = [];
        if (is_array($priceUpdatesRaw)) {
            foreach ($priceUpdatesRaw as $pUpdate) {
                if (is_array($pUpdate) && isset($pUpdate['id']) && is_numeric($pUpdate['price'] ?? null)) {
                    $np = round((float)$pUpdate['price'], 2);
                    if ($np > 0) {
                        $priceMap[(string)$pUpdate['id']] = $np;
                    }
                }
            }
        }

        $pdoReconcile = getDBConnection();
        $sidReconcile = session_id();
        foreach ($_SESSION['cart'] ?? [] as &$sessionLine) {
            if (!is_array($sessionLine)) {
                $sessionLine = null;
                continue;
            }
            $lineId = (string)($sessionLine['id'] ?? '');
            $pidRaw = (string)($sessionLine['product_id'] ?? '');
            $baseId = explode(':', $lineId)[0];

            // Prune explicitly requested unavailable items (canonical, produce, or category-local)
            if (($lineId !== '' && isset($removeIds[$lineId])) || ($lineId === '' && $pidRaw !== '' && isset($removeIds[$pidRaw]))) {
                $sessionLine = null;
                continue;
            }

            // Apply accepted quantity/price adjustments BEFORE availability re-check
            if ($lineId !== '' && isset($qtyMap[$lineId])) {
                $sessionLine['qty'] = $qtyMap[$lineId];
            }
            if ($lineId !== '' && isset($priceMap[$lineId])) {
                $sessionLine['price'] = $priceMap[$lineId];
            }

            $store = strtolower(trim((string)($sessionLine['store'] ?? '')));
            $isCanonicalProduct = ($store === '' || $store === 'session')
                && ctype_digit($baseId)
                && ctype_digit($pidRaw);

            if ($isCanonicalProduct) {
                $pidInt = (int)$pidRaw;
                $selSql = ksrGetProductsSelectSql($pdoReconcile);
                $check = $pdoReconcile->prepare($selSql . ' WHERE id = ? LIMIT 1');
                $check->execute([$pidInt]);
                $latest = $check->fetch(PDO::FETCH_ASSOC);
                if (!$latest || (int)($latest['status'] ?? 0) !== 1) {
                    $sessionLine = null;
                    continue;
                }
                $avail = ksrCheckProductAvailability($pdoReconcile, $pidInt, (int)($sessionLine['qty'] ?? 1), $sidReconcile);
                if (!$avail['available']) {
                    if (($avail['available_stock'] ?? 0) > 0 && (int)($sessionLine['qty'] ?? 1) > (int)$avail['available_stock']) {
                        $sessionLine['qty'] = (int)$avail['available_stock'];
                    } else {
                        $sessionLine = null;
                        continue;
                    }
                }
                $sessionLine['price'] = ksrEffectiveProductPrice($latest);
            } elseif (str_starts_with($baseId, 'veg_')) {
                $vegId = (int)substr($baseId, 4);
                if ($vegId > 0) {
                    try {
                        $vStmt = $pdoReconcile->prepare('SELECT is_available, is_active FROM daily_market_prices WHERE id = ? LIMIT 1');
                        $vStmt->execute([$vegId]);
                        $vRow = $vStmt->fetch(PDO::FETCH_ASSOC);
                        if ($vRow && ((int)($vRow['is_available'] ?? 1) === 0 || (int)($vRow['is_active'] ?? 1) === 0)) {
                            $sessionLine = null;
                            continue;
                        }
                    } catch (Throwable $ignore) {
                    }
                }
            }
            // Category-local items not in $removeIds are kept intact with updated qty/price.
        }
        unset($sessionLine);

        $_SESSION['cart'] = ksrNormalizeSessionCartLines(array_values(array_filter(
            $_SESSION['cart'] ?? [],
            static fn($line) => is_array($line)
        )));
        if ($sidReconcile !== '') {
            try {
                ksrReleaseSessionReservations($pdoReconcile, $sidReconcile);
                $reservedTotals = [];
                foreach ($_SESSION['cart'] as $sLine) {
                    $pRaw = $sLine['product_id'] ?? null;
                    $sStore = strtolower(trim((string)($sLine['store'] ?? '')));
                    if (($sStore === '' || $sStore === 'session') && $pRaw !== null && ctype_digit((string)$pRaw)) {
                        $pInt = (int)$pRaw;
                        $reservedTotals[$pInt] = ($reservedTotals[$pInt] ?? 0) + (int)($sLine['qty'] ?? 1);
                    }
                }
                foreach ($reservedTotals as $pInt => $qtySum) {
                    ksrReserveProductStock($pdoReconcile, $pInt, min(999, $qtySum), $sidReconcile, 600);
                }
            } catch (Throwable $ignore) {
            }
        }

        $_SESSION['checkout_cart_submitted'] = false;
        $_SESSION['checkout_cart_hash'] = null;
        ksrCartPersistIfLoggedIn($pdoReconcile);
        $reconciledState = ksrCartGetState($pdoReconcile);
        unset($reconciledState['http_status']);
        echo json_encode($reconciledState, JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($_POST['action'] === 'create_order') {
        header('Content-Type: application/json');

        // CSRF protection
        if (empty($_POST['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], (string)$_POST['csrf_token'])) {
            http_response_code(419);
            echo json_encode(['success' => false, 'errors' => ['Invalid or expired security token. Please refresh the page and try again.']]);
            exit;
        }

        // Get and sanitize input
        $name           = trim($_POST['name'] ?? '');
        $email          = trim($_POST['email'] ?? '');
        $phone          = trim($_POST['phone'] ?? '');
        $address        = trim($_POST['address'] ?? '');
        $city           = trim($_POST['city'] ?? '');
        $state          = trim($_POST['state'] ?? '');
        $pincode        = trim($_POST['pincode'] ?? '');
        $payment_method = $_POST['payment_method'] ?? 'cod';
        $notes          = trim($_POST['notes'] ?? '');
        $utr            = trim($_POST['utr'] ?? '');
        $postedCoupon   = trim((string)($_POST['coupon_code'] ?? ''));
        $couponCode     = $postedCoupon !== '' ? $postedCoupon : trim((string)($_SESSION['applied_coupon']['code'] ?? ''));

        // Cart items from client (JSON)
        $cartItems = isset($_POST['items']) ? json_decode($_POST['items'], true) : [];

        // Client-supplied figures are treated as UNTRUSTED display hints only.
        $clientTotal    = (float)($_POST['total'] ?? 0);
        $deliveryCharge = (float)($_POST['delivery_charge'] ?? 0);

        if (file_exists(__DIR__ . '/pricing.php')) {
            require_once __DIR__ . '/pricing.php';
        } else {
            require_once __DIR__ . '/../api/pricing.php';
        }
        if (file_exists(__DIR__ . '/payment_state.php')) {
            require_once __DIR__ . '/payment_state.php';
        } else {
            require_once __DIR__ . '/../api/payment_state.php';
        }

        // Validation
        $errors = [];
        if (empty($name)) $errors[] = 'Full name is required.';
        if (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Valid email is required if provided.';
        if (empty($phone) || !preg_match('/^[0-9]{10,15}$/', $phone)) $errors[] = 'Valid phone number is required.';
        if (empty($address)) $errors[] = 'Address is required.';
        if (empty($city)) $errors[] = 'City is required.';
        if (empty($state)) $errors[] = 'State is required.';
        if (empty($pincode) || !preg_match('/^[0-9]{5,6}$/', $pincode)) $errors[] = 'Valid PIN code is required.';
        if (empty($cartItems) || !is_array($cartItems)) $errors[] = 'Cart is empty.';

        if (!empty($errors)) {
            echo json_encode(['success' => false, 'errors' => $errors]);
            exit;
        }

        $pdo    = getDBConnection();
        $userId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;

        // ---- Authoritative server-side price recalculation ---------------
        // The final payable amount is NEVER taken from the browser.
        $priced            = ksrCalculateCartTotal($cartItems, $couponCode !== '' ? $couponCode : null, $userId);
        $subtotal          = $priced['subtotal'];
        $couponDiscount    = (float)($priced['discount'] ?? 0.0);
        $appliedCouponCode = $priced['coupon_code'] ?? null;
        $total             = $priced['total'];
        $deliveryCharge    = $priced['delivery_charge'];

        if ($postedCoupon !== '' && empty($appliedCouponCode) && !empty($priced['coupon_error'])) {
            echo json_encode(['success' => false, 'errors' => ['Coupon error: ' . $priced['coupon_error']]]);
            exit;
        }

        if ($total < 0 || ($subtotal <= 0 && $total <= 0)) {
            echo json_encode(['success' => false, 'errors' => ['Cart total could not be calculated.']]);
            exit;
        }

        // SECURITY + UX: identify each unavailability individually instead of
        // rejecting the whole cart with a generic message. Available products
        // stay in the cart; the customer removes/updates only affected items.
        if (!$priced['validated']) {
            error_log(
                "create_order PARTIAL: {$priced['unmatched']} cart item(s) could not be matched. " .
                    "User: " . ($_SESSION['user_id'] ?? 'guest')
            );
            http_response_code(409); // Conflict — actionable, item-level detail
            echo json_encode([
                'success'           => false,
                'error_type'        => 'unavailable_items',
                'errors'            => array_map(
                    static fn(array $u): string => $u['name'] . ': ' . $u['reason'],
                    $priced['unavailable_items']
                ),
                'unavailable_items' => $priced['unavailable_items'],
                'available_items'   => $priced['line_items'],
                'message'           => 'Some items in your cart need attention. Your other items are safe.',
            ]);
            exit;
        }

        if ($clientTotal > 0 && abs($clientTotal - $total) > 1.00) {
            error_log(
                "create_order: client total {$clientTotal} != server total {$total}. Using server value."
            );
        }

        $payment_method = strtolower(trim((string)$payment_method));
        $allowedMethods = ['cod', 'upi', 'qr', 'gpay', 'phonepe', 'paytm', 'bhim', 'amazonpay', 'bank_transfer', 'razorpay', 'card', 'netbanking'];
        if (!in_array($payment_method, $allowedMethods, true)) {
            $payment_method = 'upi';
        }

        // ---- Real-time server-side payment method condition enforcement ----
        require_once __DIR__ . '/payment-core/AmountCalculator.php';
        require_once __DIR__ . '/payment-core/PaymentMethodEvaluator.php';
        $evalMethodCode = in_array($payment_method, ['qr', 'gpay', 'phonepe', 'paytm', 'bhim', 'amazonpay'], true)
            ? 'upi'
            : $payment_method;
        try {
            $pmEvaluator = new \KsrPay\PaymentMethodEvaluator($pdo);
            $pmEval = $pmEvaluator->evaluateOne($evalMethodCode, [
                'amount'         => $total,
                'currency'       => 'INR',
                'user_id'        => (int)($userId ?? 0),
                'is_guest'       => ($userId === null || (int)$userId <= 0),
                'pincode'        => $pincode,
                'service_type'   => 'grocery',
                'shipping_state' => 'standard',
            ]);
            // evaluateOne() returns 'ready'/'status'; expose 'available' for callers
            if (!isset($pmEval['available']) && isset($pmEval['ready'])) {
                $pmEval['available'] = (bool)$pmEval['ready'];
            }
            if (empty($pmEval['available'])) {
                echo json_encode([
                    'success'     => false,
                    'reason_code' => $pmEval['reason_code'] ?? 'UNAVAILABLE',
                    'errors'      => [
                        (string)($pmEval['reason'] ?: 'Selected payment method is currently unavailable. Please choose another method.')
                    ],
                ]);
                exit;
            }
        } catch (Throwable $evalEx) {
            error_log('checkout create_order PaymentMethodEvaluator: ' . $evalEx->getMessage());
        }

        // ---- Idempotency check (after input validation & normalization) ----
        $idempotencyKey = trim((string)($_POST['idempotency_key'] ?? ''));
        if ($idempotencyKey === '') {
            // 2-minute dedup window for accidental double clicks when no client key was sent
            $idempotencyKey = hash('sha256', json_encode([
                session_id(),
                $phone,
                $address,
                $payment_method,
                $appliedCouponCode,
                $total,
                $cartItems,
                floor(time() / 120)
            ]));
        }
        $cachedOrderResponse = ksrCheckOrderIdempotency($pdo, $idempotencyKey);
        if ($cachedOrderResponse !== null) {
            echo json_encode($cachedOrderResponse);
            exit;
        }



        // ---- Server-side COD per-order & per-customer daily limit ---------
        if ($payment_method === 'cod') {
            $perOrderLimit = (float)KSR_COD_LIMIT;
            if ($total > $perOrderLimit) {
                echo json_encode(['success' => false, 'errors' => [
                    'Cash on Delivery is available only for orders up to ₹' . number_format($perOrderLimit, 0) . '. Please choose UPI or Bank Transfer.'
                ]]);
                exit;
            }
            $today = date('Y-m-d');
            if ($userId !== null && $userId > 0) {
                $stmtCod = $pdo->prepare(
                    "SELECT COALESCE(SUM(total), 0) FROM orders
                      WHERE payment_method = 'cod'
                        AND status NOT IN ('cancelled', 'failed')
                        AND DATE(created_at) = ?
                        AND (user_id = ? OR phone = ?)"
                );
                $stmtCod->execute([$today, $userId, $phone]);
            } else {
                $stmtCod = $pdo->prepare(
                    "SELECT COALESCE(SUM(total), 0) FROM orders
                      WHERE payment_method = 'cod'
                        AND status NOT IN ('cancelled', 'failed')
                        AND DATE(created_at) = ?
                        AND phone = ?"
                );
                $stmtCod->execute([$today, $phone]);
            }
            $dailyTotal = (float)$stmtCod->fetchColumn();
            if (($dailyTotal + $total) > (float)COD_DAILY_LIMIT) {
                echo json_encode(['success' => false, 'errors' => [
                    'Daily Cash on Delivery limit of ₹' . number_format((float)COD_DAILY_LIMIT, 0) . ' exceeded for your account today. Please choose UPI or Bank Transfer.'
                ]]);
                exit;
            }
        }

        // ---- Duplicate UTR / Reference guard (before order creation) --------
        if ($payment_method !== 'cod' && $utr !== '') {
            $utrCleanCheck = preg_replace('/[^A-Za-z0-9]/', '', $utr);
            if ($utrCleanCheck !== '') {
                $dupUtr = $pdo->prepare(
                    "SELECT id FROM orders WHERE transaction_id = ? AND status NOT IN ('cancelled', 'failed') LIMIT 1"
                );
                $dupUtr->execute([$utrCleanCheck]);
                if ($dupUtr->fetchColumn()) {
                    echo json_encode(['success' => false, 'errors' => [
                        "Transaction reference / UTR '{$utrCleanCheck}' has already been submitted on another order. Please check and enter a unique reference."
                    ]]);
                    exit;
                }
            }
        }

        // Append coupon summary into order notes cleanly if applied
        if ($appliedCouponCode !== null && $couponDiscount > 0) {
            $couponTag = "[Coupon: {$appliedCouponCode} (-₹" . number_format($couponDiscount, 2) . ")]";
            $notes = $notes !== '' ? ($notes . ' | ' . $couponTag) : $couponTag;
        }

        // Begin transaction
        try {
            $pdo = getDBConnection();
            $pdo->beginTransaction();

            // Get user ID if logged in
            $userId = isset($_SESSION['user_id']) ? $_SESSION['user_id'] : null;

            // Generate order number — collision-safe: random suffix + DB unique constraint
            $year = date('Y');
            $isSqlite = ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite');
            $orderNumber = '';
            for ($_attempt = 0; $_attempt < 10; $_attempt++) {
                $countSql = $isSqlite
                    ? "SELECT COUNT(*) FROM orders WHERE strftime('%Y', created_at) = '$year'"
                    : "SELECT COUNT(*) FROM orders WHERE YEAR(created_at) = $year";
                $_st = $pdo->query($countSql);
                $_count = $_st ? (int)$_st->fetchColumn() : 0;
                $_suffix = ($_attempt === 0) ? '' : ('-' . strtoupper(bin2hex(random_bytes(2))));
                $orderNumber = 'KSR-' . $year . '-' . str_pad($_count + 1, 4, '0', STR_PAD_LEFT) . $_suffix;
                // Check for collision (unique constraint on order_number)
                $_chk = $pdo->prepare('SELECT 1 FROM orders WHERE order_number = ? LIMIT 1');
                $_chk->execute([$orderNumber]);
                if (!$_chk->fetchColumn()) {
                    break;
                }
            }
            if (empty($orderNumber)) {
                $pdo->rollBack();
                echo json_encode(['success' => false, 'errors' => ['Order reference generation failed; please try again.']]);
                exit;
            }

            // Determine payment status
            $payment_status = 'pending';

            // Insert order (transaction_id will be populated with Razorpay Order ID for online payments)
            $nowExpr = $isSqlite ? "datetime('now')" : "NOW()";
            $stmt = $pdo->prepare("
                INSERT INTO orders (
                    order_number, user_id, name, email, phone, address, city, state, pincode,
                    total, payment_method, transaction_id, payment_status, notes, status, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', $nowExpr)
            ");

            $stmt->execute([
                $orderNumber,
                $userId,
                $name,
                $email,
                $phone,
                $address,
                $city,
                $state,
                $pincode,
                $total,
                $payment_method,
                null, // will update below
                $payment_status,
                $notes
            ]);
            $orderId = $pdo->lastInsertId();

            // ---- Phase 5: Stock enforcement (transactional) ----
            // Lock each product row, verify sufficient stock (accounting for other sessions' holds), then decrement.
            $isSqlite = ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite');
            ksrPurgeExpiredReservations($pdo);
            $currentSid = session_id();
            $isMysql = ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'sqlite');
            $stockErrors = [];
            foreach ($priced['line_items'] as $line) {
                $rawLineId = (string)($line['id'] ?? '');
                $cleanLineId = explode(':', $rawLineId)[0];

                // Case A: Produce items (veg_*)
                if (str_starts_with($cleanLineId, 'veg_')) {
                    $vegId = (int)substr($cleanLineId, 4);
                    if ($vegId > 0) {
                        try {
                            $vegLockSql = $isSqlite
                                ? 'SELECT is_available, is_active FROM daily_market_prices WHERE id = ?'
                                : 'SELECT is_available, is_active FROM daily_market_prices WHERE id = ? FOR UPDATE';
                            $stkVeg = $pdo->prepare($vegLockSql);
                            $stkVeg->execute([$vegId]);
                            $vegRow = $stkVeg->fetch(PDO::FETCH_ASSOC);
                            if ($vegRow !== false) {
                                $isAvail = (int)($vegRow['is_available'] ?? 1);
                                $isActive = (int)($vegRow['is_active'] ?? 1);
                                if ($isAvail === 0 || $isActive === 0) {
                                    $stockErrors[] = $line['name'] . ' is currently unavailable in today\'s market.';
                                }
                            }
                        } catch (Throwable $e) {
                        }
                    }
                    continue;
                }


                // Case B: only rows explicitly resolved to the products table
                // may be stock-checked/decremented. A category app's numeric
                // cart ID is not necessarily a products.id.
                $pid = (int)($line['product_id'] ?? 0);

                if ($pid > 0) {
                    $lockSql = $isMysql
                        ? 'SELECT id, name, stock, status FROM products WHERE id = ? FOR UPDATE'
                        : 'SELECT id, name, stock, status FROM products WHERE id = ?';
                    $stk = $pdo->prepare($lockSql);
                    $stk->execute([$pid]);
                    $prod = $stk->fetch(PDO::FETCH_ASSOC);
                    if ($prod === false || (int)$prod['status'] !== 1) {
                        $stockErrors[] = $line['name'] . ': the product is no longer available.';
                        continue;
                    }
                    $reservedByOthers = ksrGetReservedQuantity($pdo, $pid, $currentSid);
                    $availableStock = max(0, (int)$prod['stock'] - $reservedByOthers);
                    if ($availableStock < (int)$line['qty']) {
                        $stockErrors[] = $line['name'] . ': only ' . $availableStock . ' left in stock (you requested ' . (int)$line['qty'] . ').';
                    }
                    continue;
                }

                // Case C: Virtual / category catalog / multi-store items
                if ((int)$line['qty'] > 999) {
                    $stockErrors[] = $line['name'] . ': maximum order quantity is 999.';
                }
            }
            if (!empty($stockErrors)) {
                $pdo->rollBack();
                error_log('create_order STOCK FAIL: ' . implode(' | ', $stockErrors) . ' User: ' . ($_SESSION['user_id'] ?? 'guest'));
                echo json_encode(['success' => false, 'errors' => array_merge(
                    ['Some items are out of stock or unavailable:'],
                    $stockErrors
                )]);
                exit;
            }

            // Insert order items (server-resolved unit prices)
            $stmt = $pdo->prepare("
                INSERT INTO order_items (order_id, product_id, product_name, quantity, price, total)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            foreach ($priced['line_items'] as $line) {
                $pid = (int)($line['product_id'] ?? 0);

                $stmt->execute([
                    $orderId,
                    $pid > 0 ? $pid : null,
                    $line['name'],
                    $line['qty'],
                    $line['unit_price'],
                    $line['total'],
                ]);
                // Decrement products.stock & inventory.quantity atomically and record stock_history.
                if ($pid > 0) {
                    $qtyDec = max(1, (int)$line['qty']);
                    $stockAdj = ksrAdjustProductStock(
                        $pdo,
                        $pid,
                        -$qtyDec,
                        'order',
                        "Order #{$orderNumber}",
                        $userId ? (int)$userId : null
                    );
                    if (($stockAdj['success'] ?? false) !== true) {
                        throw new RuntimeException((string)($stockAdj['error'] ?? ('Atomic stock update failed for product ' . $pid)));
                    }
                }
            }

            // Insert payment record with explicit lifecycle state.
            $db_payment_method = ($payment_method === 'cod') ? 'cod' : (($payment_method === 'bank_transfer') ? 'bank_transfer' : 'upi');
            $initialPaymentStatus = ($payment_method === 'cod') ? 'cod_pending' : 'initiated';

            $stmt = $pdo->prepare("
                INSERT INTO payments
                    (order_id, user_id, amount, method, gateway, status, transaction_id, paid_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, NULL)
            ");
            $stmt->execute([
                $orderId,
                $userId,
                $total,
                $db_payment_method,
                ($payment_method === 'cod') ? 'cod' : (($payment_method === 'bank_transfer') ? 'bank_transfer' : 'razorpay'),
                $initialPaymentStatus,
                null,
            ]);
            $paymentRecordId = (int)$pdo->lastInsertId();

            // Record the opening events for the audit trail.
            recordPaymentEvent($pdo, $paymentRecordId, $orderId, 'ORDER_CREATED', null, null, null, null, [
                'order_number' => $orderNumber,
                'amount'       => $total,
                'method'       => $payment_method,
            ], 'checkout');

            recordPaymentEvent($pdo, $paymentRecordId, $orderId, 'PAYMENT_INITIATED', null, $initialPaymentStatus, null, null, [
                'method' => $payment_method,
            ], 'checkout');

            // Log initial status to timeline
            $initialOrderStatus = ($payment_method === 'cod') ? 'confirmed' : 'pending';
            $stmt = $pdo->prepare("
                INSERT INTO order_timeline (order_id, status, notes, created_by)
                VALUES (?, ?, ?, ?)
            ");
            $stmt->execute([
                $orderId,
                $initialOrderStatus,
                ($payment_method === 'cod')
                    ? 'Order placed (Cash on Delivery).'
                    : (($payment_method === 'bank_transfer') ? 'Order placed; awaiting bank transfer confirmation.' : 'Order placed; awaiting online payment.'),
                $userId,
            ]);

            if (in_array($payment_method, ['upi', 'qr', 'gpay', 'phonepe', 'paytm', 'bhim', 'amazonpay'], true) && $payment_status !== 'paid') {
                $ordUpdate = $pdo->prepare("UPDATE orders SET status = 'pending', payment_status = 'pending' WHERE id = ?");
                $ordUpdate->execute([$orderId]);
            }

            if ($payment_method === 'cod') {
                $ordUpdate = $pdo->prepare(
                    "UPDATE orders SET payment_status = 'cod_pending', status = 'confirmed' WHERE id = ?"
                );
                $ordUpdate->execute([$orderId]);
            }

            $pdo->commit();
            // Finalize post-commit side effects uniformly for all payment paths:
            // coupon usage tracking, session reservation release, and idempotency response caching.
            $finalizeCreateOrder = function (array $response) use (
                $pdo,
                $orderId,
                $userId,
                $appliedCouponCode,
                $couponDiscount,
                $idempotencyKey,
                $currentSid
            ): void {
                try {
                    ksrReleaseSessionReservations($pdo, $currentSid);
                } catch (Throwable $ignore) {
                }
                if ($appliedCouponCode !== null && $appliedCouponCode !== '') {
                    try {
                        ksrRecordCouponUsage($pdo, $appliedCouponCode, (int)$orderId, $userId, $couponDiscount);
                    } catch (Throwable $ignore) {
                    }
                    unset($_SESSION['applied_coupon']);
                }
                $response['discount']    = $couponDiscount;
                $response['coupon_code'] = $appliedCouponCode;
                if (!empty($response['success'])) {
                    // Finalize client-side cart clearing only after the order
                    // has committed and is ready to return success.
                    $_SESSION['cart'] = [];
                    ksrCartPersistIfLoggedIn($pdo);
                    $response['clear_cart'] = true;
                    try {
                        require_once __DIR__ . '/delivery/bootstrap.php';
                        if (function_exists('delivery_notify_new_order')) {
                            delivery_notify_new_order($pdo, (int)$orderId);
                        }
                    } catch (Throwable $ignore) {
                    }
                }
                ksrSaveOrderIdempotency($pdo, $idempotencyKey, (int)$orderId, $response);
                echo json_encode($response);
                exit;
            };

            // Note: cart is cleared only after successful payment initiation (see each branch below)

            // Direct UPI or Bank Transfer (Customer entered UTR)
            if ($payment_method !== 'cod' && !empty($utr)) {
                $utrClean = preg_replace('/[^A-Za-z0-9]/', '', $utr);
                $isBank = ($payment_method === 'bank_transfer');
                $methodCode = $isBank ? 'bank_transfer' : 'upi_direct';
                $statusCode = $isBank ? 'bank_transfer_awaiting' : 'upi_awaiting';

                $stmt = $pdo->prepare("
                    UPDATE orders
                    SET payment_method = ?,
                        transaction_id = ?,
                        payment_status = ?,
                        status = 'pending'
                    WHERE id = ?
                ");
                $stmt->execute([$methodCode, $utrClean, $statusCode, $orderId]);

                $stmt = $pdo->prepare("
                    UPDATE payments
                    SET transaction_id = ?,
                        gateway_payment_id = ?,
                        gateway = ?,
                        status = ?
                    WHERE order_id = ?
                ");
                $stmt->execute([$utrClean, $utrClean, $methodCode, $statusCode, $orderId]);

                $stmt = $pdo->prepare("
                    INSERT INTO order_timeline (order_id, status, notes, created_by)
                    VALUES (?, 'pending', ?, ?)
                ");
                $stmt->execute([
                    $orderId,
                    $isBank
                        ? 'Customer submitted Bank Transfer payment (UTR: ' . $utrClean . '). Awaiting admin verification before confirmation.'
                        : 'Customer submitted Direct UPI payment (UTR: ' . $utrClean . '). Awaiting admin verification before confirmation.',
                    $userId
                ]);

                if (function_exists('recordPaymentEvent')) {
                    recordPaymentEvent(
                        $pdo,
                        $paymentRecordId,
                        $orderId,
                        $isBank ? 'BANK_TRANSFER_UTR_SUBMITTED' : 'UPI_UTR_SUBMITTED',
                        'initiated',
                        $statusCode,
                        null,
                        null,
                        ['utr' => $utrClean, 'gateway' => $methodCode],
                        'checkout'
                    );
                }

                if (!isset($_SESSION['ksr_guest_orders']) || !is_array($_SESSION['ksr_guest_orders'])) {
                    $_SESSION['ksr_guest_orders'] = [];
                }
                $_SESSION['ksr_guest_orders'][] = $orderId;

                // Clear cart now that reference is submitted successfully
                $_SESSION['cart'] = [];

                $finalizeCreateOrder([
                    'success' => true,
                    'order_id' => $orderId,
                    'order_number' => $orderNumber,
                    'upi_direct' => !$isBank,
                    'bank_transfer' => $isBank,
                    'utr' => $utrClean,
                    'amount' => round($total * 100),
                    'customer_name' => $name,
                    'customer_email' => $email,
                    'customer_phone' => $phone,
                    'message' => $isBank
                        ? 'Order placed successfully! We received your Bank Transfer reference and are verifying your payment.'
                        : 'Order placed successfully! We received your UPI UTR reference and are verifying your payment.'
                ]);
            }

            // Always register order in guest session so payment/status/tracking pages work for both guests and logged-in users
            if (!isset($_SESSION['ksr_guest_orders']) || !is_array($_SESSION['ksr_guest_orders'])) {
                $_SESSION['ksr_guest_orders'] = [];
            }
            if (!in_array((int)$orderId, array_map('intval', $_SESSION['ksr_guest_orders']), true)) {
                $_SESSION['ksr_guest_orders'][] = (int)$orderId;
            }

            // Helper to initialize a KsrPay payment_transactions record for KSR PAY pages
            $createKsrPayTransaction = function (string $ksrMethod) use ($pdo, $orderId, $userId): ?string {
                try {
                    require_once __DIR__ . '/payment-core/bootstrap.php';
                    $uid = (int)($userId ?? 0);
                    $idem = new \KsrPay\IdempotencyManager($pdo);
                    $key  = $idem->generate((int)$orderId, $uid, $ksrMethod);
                    $mgr  = new \KsrPay\PaymentManager($pdo);
                    $res  = $mgr->createPayment((int)$orderId, $uid, $ksrMethod, $key);
                    return $res['payment_id'] ?? null;
                } catch (\Throwable $e) {
                    error_log('createKsrPayTransaction error: ' . $e->getMessage());
                    return null;
                }
            };

            // Direct Bank Transfer without immediate UTR
            if ($payment_method === 'bank_transfer') {
                require_once __DIR__ . '/payment-methods/upi/config.php';
                $btCfg = function_exists('getBankTransferConfig') ? getBankTransferConfig($pdo) : [];
                $ksrPid = $createKsrPayTransaction('bank_transfer');
                $_SESSION['cart'] = [];
                $redirectTarget = $ksrPid
                    ? ('/payment-methods/bank-transfer/instructions.php?pid=' . urlencode($ksrPid) . '&oid=' . $orderId)
                    : ('/payment/index.php?oid=' . $orderId);
                $bankMsg = !empty($btCfg['is_configured'])
                    ? ('Order initiated! Please transfer ₹' . number_format($total, 2) . ' to ' . ($btCfg['bank_name'] ?? 'Merchant Bank') . ' account ' . ($btCfg['account_number'] ?? '') . ' (IFSC: ' . ($btCfg['ifsc'] ?? '') . ').')
                    : ('Order initiated! Please complete your transfer of ₹' . number_format($total, 2) . ' using the verified merchant bank details.');
                $finalizeCreateOrder([
                    'success' => true,
                    'order_id' => $orderId,
                    'order_number' => $orderNumber,
                    'payment_id' => $ksrPid,
                    'bank_transfer' => true,
                    'redirect_url' => $redirectTarget,
                    'amount' => round($total * 100),
                    'customer_name' => $name,
                    'customer_email' => $email,
                    'customer_phone' => $phone,
                    'message' => $bankMsg
                ]);
            }

            // Generate Razorpay Order if not COD (or route cleanly to KSR UPI/QR when Razorpay is not active)
            if ($payment_method !== 'cod') {
                if (file_exists(__DIR__ . '/razorpay_helper.php')) {
                    require_once __DIR__ . '/razorpay_helper.php';
                } else {
                    require_once __DIR__ . '/../api/razorpay_helper.php';
                }

                // If Razorpay is not enabled/configured (and not in local simulation mode), route directly to KSR UPI QR page
                if (!RazorpayHelper::isEnabled() && !RazorpayHelper::simulationAllowed()) {
                    $ksrPid = $createKsrPayTransaction('upi');
                    $_SESSION['cart'] = [];
                    $redirectTarget = $ksrPid
                        ? ('/payment-methods/upi/merchant_qr.php?pid=' . urlencode($ksrPid) . '&oid=' . $orderId)
                        : ('/payment/index.php?oid=' . $orderId);
                    $finalizeCreateOrder([
                        'success' => true,
                        'order_id' => $orderId,
                        'order_number' => $orderNumber,
                        'payment_id' => $ksrPid,
                        'amount' => round($total * 100),
                        'customer_name' => $name,
                        'customer_email' => $email,
                        'customer_phone' => $phone,
                        'redirect_url' => $redirectTarget,
                        'message' => 'Proceeding to KSR GURU JI UPI / QR payment...'
                    ]);
                }

                $rzpOrder = RazorpayHelper::createOrder($total, $orderNumber);

                if (isset($rzpOrder['id'])) {
                    $isMockOrder = (strpos($rzpOrder['id'], 'rzp_order_mock_') === 0);

                    // Persist the gateway order id on both records so the
                    // browser callback + webhook can prove ownership.
                    $stmt = $pdo->prepare(
                        "UPDATE orders SET transaction_id = ?, payment_status = 'initiated' WHERE id = ?"
                    );
                    $stmt->execute([$rzpOrder['id'], $orderId]);

                    $stmt = $pdo->prepare(
                        "UPDATE payments
                         SET transaction_id = ?,
                             gateway = 'razorpay',
                             gateway_order_id = ?,
                             status = 'pending'
                         WHERE order_id = ?"
                    );
                    $stmt->execute([$rzpOrder['id'], $rzpOrder['id'], $orderId]);

                    recordPaymentEvent(
                        $pdo,
                        $paymentRecordId,
                        $orderId,
                        'RAZORPAY_ORDER_CREATED',
                        'initiated',
                        'pending',
                        null,
                        null,
                        ['razorpay_order_id' => $rzpOrder['id'], 'mock' => $isMockOrder],
                        'checkout'
                    );

                    // Clear cart now that gateway order is created successfully
                    $_SESSION['cart'] = [];

                    $finalizeCreateOrder([
                        'success' => true,
                        'order_id' => $orderId,
                        'order_number' => $orderNumber,
                        'razorpay_order_id' => $rzpOrder['id'],
                        'razorpay_key_id' => RazorpayHelper::getKeyId(),
                        'amount' => round($total * 100),
                        'customer_name' => $name,
                        'customer_email' => $email,
                        'customer_phone' => $phone,
                        'simulated' => $isMockOrder,
                        'message' => 'Order initiated, open payment gateway.'
                    ]);
                } else {
                    // Online gateway unavailable — route seamlessly to KSR PAY (UPI / COD / Bank Transfer)
                    $ksrPid = $createKsrPayTransaction('upi');
                    $_SESSION['cart'] = [];
                    $redirectTarget = $ksrPid
                        ? ('/payment-methods/upi/merchant_qr.php?pid=' . urlencode($ksrPid) . '&oid=' . $orderId)
                        : ('/payment/index.php?oid=' . $orderId);
                    $finalizeCreateOrder([
                        'success' => true,
                        'order_id' => $orderId,
                        'order_number' => $orderNumber,
                        'payment_id' => $ksrPid,
                        'amount' => round($total * 100),
                        'redirect_url' => $redirectTarget,
                        'message' => 'Proceeding to KSR GURU JI PAY...'
                    ]);
                }
            }

            // If COD, complete immediately (and create KSR PAY COD tracking row non-blockingly)
            $codTxId = 'COD' . date('YmdHis') . rand(100, 999);
            $stmt = $pdo->prepare("UPDATE orders SET transaction_id = ? WHERE id = ?");
            $stmt->execute([$codTxId, $orderId]);

            $stmt = $pdo->prepare("UPDATE payments SET transaction_id = ? WHERE order_id = ?");
            $stmt->execute([$codTxId, $orderId]);

            // Clear cart only after COD order is fully committed
            $_SESSION['cart'] = [];

            $finalizeCreateOrder([
                'success' => true,
                'cod' => true,
                'order_id' => $orderId,
                'order_number' => $orderNumber,
                'transaction_id' => $codTxId,
                'payment_status' => 'cod_pending',
                'message' => 'Order placed successfully (Cash on Delivery).'
            ]);
        } catch (Throwable $e) {
            if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Order creation error: ' . $e->getMessage());
            echo json_encode(['success' => false, 'errors' => ['Order creation error: ' . $e->getMessage()]]);
            exit;
        }
    }
}

// --- If not AJAX, render the full page ---

// Needed so the template can flag production mode to the client.
require_once __DIR__ . '/razorpay_helper.php';

// Pre‑fill user data & saved addresses if logged in
$isLoggedIn = isset($_SESSION['user_id']);
$userId = $isLoggedIn ? $_SESSION['user_id'] : null;
$userEmail = $isLoggedIn ? ($_SESSION['user_email'] ?? '') : '';
$userName = $isLoggedIn ? ($_SESSION['user_name'] ?? '') : '';
$userPhone = '';
$userAddress = '';
$userCity = '';
$userPincode = '';
$savedAddresses = [];
$userRole = $_SESSION['user_role'] ?? ($_SESSION['role'] ?? 'user');
$isAdmin = in_array($userRole, ['admin', 'super_admin']);

if ($isLoggedIn) {
    try {
        $pdo = getDBConnection();
        $stmt = $pdo->prepare('SELECT phone FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        $userData = $stmt->fetch(PDO::FETCH_ASSOC);
        $userPhone = $userData['phone'] ?? '';

        try {
            $addrStmt = $pdo->prepare('SELECT id, label, full_name, phone, address, city, state, pincode, is_default FROM customer_addresses WHERE user_id = ? ORDER BY is_default DESC, id DESC');
            $addrStmt->execute([(int)$userId]);
            $savedAddresses = $addrStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            if (!empty($savedAddresses)) {
                $def = $savedAddresses[0];
                if (!empty($def['full_name'])) $userName = (string)$def['full_name'];
                if (!empty($def['phone']))     $userPhone = (string)$def['phone'];
                $userAddress = (string)($def['address'] ?? '');
                $userCity    = (string)($def['city'] ?? '');
                $userPincode = (string)($def['pincode'] ?? '');
            }
        } catch (Throwable $addrEx) {
            // customer_addresses table may not exist yet before first address/migration
        }
    } catch (PDOException $e) {
        // ignore
    }
}

$checkoutCoupon = $_SESSION['applied_coupon'] ?? null;
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.5, user-scalable=yes" />
    <title>KSR GURU JI - Secure Checkout</title>
    <meta name="description" content="Complete your KSR GURU JI order securely — review items, enter shipping details, and pay. B2C retail and B2B wholesale checkout." />
    <!-- PWA / WebToNative -->
    <link rel="manifest" href="/manifest.json" />
    <meta name="theme-color" content="#0f7b3a" />
    <meta name="mobile-web-app-capable" content="yes" />
    <meta name="apple-mobile-web-app-capable" content="yes" />
    <meta name="apple-mobile-web-app-title" content="KSR Guru Ji" />
    <link rel="shortcut icon" href="/favicon.ico" />
    <link rel="icon" type="image/x-icon" href="/favicon.ico" />
    <link rel="icon" type="image/png" sizes="32x32" href="/favicon.png" />
    <link rel="icon" type="image/png" sizes="192x192" href="/icon-192.png" />
    <link rel="apple-touch-icon" href="/icon-192.png" />
    <link rel="apple-touch-icon" sizes="180x180" href="/icon-180.jpg" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" />
    <!-- jsPDF + autoTable for PDF invoice generation -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js">
    </script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.8.2/jspdf.plugin.autotable.min.js">
    </script>
    <!-- Razorpay Checkout SDK -->
    <script src="https://checkout.razorpay.com/v1/checkout.js"></script>
    <link rel="stylesheet" href="/index.css?v=1.5" />
    <link rel="stylesheet" href="/cart-checkout.css?v=1.2" />
    <link rel="stylesheet" href="/mobile-app.css?v=3.0" />
</head>

<body>

    <!-- ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
    CHECKOUT WRAPPER
    ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━ -->
    <div class="checkout-wrapper">

        <!-- ─── LEFT COLUMN ─── -->
        <div>

            <div class="brand-header">
                <div class="brand" onclick="window.location.href='/index.php'" style="cursor: pointer; display: flex; align-items: center; gap: 14px;">
                    <div class="logo-image" style="width: 48px; height: 48px; background: linear-gradient(135deg, #0f7b3a, #1ea85a); border-radius: 50%; display: flex; align-items: center; justify-content: center; box-shadow: 0 8px 16px rgba(15, 123, 58, 0.15); flex-shrink: 0; border: 2px solid rgba(255, 255, 255, 0.8);">
                        <img src="/company_logo.jpg" alt="KSR GURU JI Logo" style="max-width: 85%; max-height: 85%; object-fit: contain; border-radius: 50%;" onerror="this.style.display='none';this.parentElement.innerHTML='🛒';">
                    </div>
                    <div>
                        <h1 style="margin: 0; line-height: 1.1; font-size: 1.5rem; font-weight: 800; color: var(--text-primary); letter-spacing: -0.5px;">KSR <span style="background: var(--gradient-primary); -webkit-background-clip: text; -webkit-text-fill-color: transparent; background-clip: text;">GURU JI</span></h1>
                        <div class="brand-sub" style="font-size: 0.78rem; color: var(--text-muted); font-weight: 600; display: flex; align-items: center; gap: 4px; margin-top: 2px;"><i class="fas fa-shield-alt" style="color:var(--color-primary);"></i> Trusted Digital Payments</div>
                    </div>
                </div>
                <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
                    <div class="merchant-tag">
                        <i class="fas fa-check-circle"></i> Verified Merchant
                        <i class="fas fa-phone" style="margin-left:6px;"></i> 8088584421
                    </div>
                    <button class="theme-toggle" id="themeToggle" aria-label="Toggle theme">
                        <span id="themeIcon">🌙</span>
                    </button>
                </div>
            </div>

            <!-- Customer Details -->
            <div class="card">
                <div class="card-title" style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;">
                    <span><i class="fas fa-user"></i> Customer Details</span>
                    <?php if ($isLoggedIn): ?>
                        <a href="/addresses.php" style="font-size:0.8rem;font-weight:700;color:#0f7b3a;text-decoration:none;"><i class="fas fa-map-marker-alt"></i> Manage Saved Addresses</a>
                    <?php endif; ?>
                </div>

                <?php if (!empty($savedAddresses)): ?>
                    <div style="margin-bottom:14px;padding:10px 12px;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:12px;">
                        <div style="font-size:0.78rem;font-weight:700;color:#166534;margin-bottom:8px;">
                            <i class="fas fa-bookmark"></i> Quick-fill from Saved Addresses:
                        </div>
                        <div style="display:flex;gap:8px;flex-wrap:wrap;">
                            <?php foreach ($savedAddresses as $idx => $sa): ?>
                                <button type="button" class="saved-addr-pill"
                                    onclick='fillSavedAddress(<?php echo json_encode([
                                                                    "full_name" => (string)$sa["full_name"],
                                                                    "phone" => (string)$sa["phone"],
                                                                    "address" => (string)$sa["address"],
                                                                    "city" => (string)$sa["city"],
                                                                    "pincode" => (string)$sa["pincode"],
                                                                ], JSON_HEX_APOS | JSON_HEX_QUOT); ?>)'
                                    style="padding:6px 11px;border-radius:20px;border:1.5px solid <?php echo $idx === 0 ? '#0f7b3a' : '#86efac'; ?>;background:#fff;color:#14532d;font-size:0.78rem;font-weight:700;cursor:pointer;">
                                    <?php echo htmlspecialchars((string)$sa['label']); ?> — <?php echo htmlspecialchars((string)$sa['city']); ?><?php echo !empty($sa['is_default']) ? ' ★' : ''; ?>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="form-row-2">
                    <div class="form-group">
                        <label for="fullName">Full Name <span class="required" aria-hidden="true">*</span></label>
                        <input type="text" id="fullName" name="fullName" autocomplete="name" aria-required="true" aria-describedby="fullNameError" placeholder="John Doe" value="<?php echo htmlspecialchars($userName); ?>" />
                        <div class="error-text" id="fullNameError">Please enter your full name</div>
                    </div>
                    <div class="form-group">
                        <label for="mobile">Mobile Number <span class="required" aria-hidden="true">*</span></label>
                        <input type="tel" id="mobile" name="mobile" autocomplete="tel" aria-required="true" aria-describedby="mobileError" placeholder="9876543210" maxlength="10" value="<?php echo htmlspecialchars($userPhone); ?>" />
                        <div class="error-text" id="mobileError">Enter a valid 10-digit number</div>
                    </div>
                </div>

                <div class="form-group">
                    <label for="address">Delivery Address <span class="required" aria-hidden="true">*</span></label>
                    <input type="text" id="address" name="address" autocomplete="street-address" aria-required="true" aria-describedby="addressError" placeholder="Street, building, landmark" value="<?php echo htmlspecialchars($userAddress); ?>" />
                    <div class="error-text" id="addressError">Please enter your delivery address</div>
                </div>

                <div class="form-row-2">
                    <div class="form-group">
                        <label for="city">City <span class="required" aria-hidden="true">*</span></label>
                        <input type="text" id="city" name="city" autocomplete="address-level2" aria-required="true" aria-describedby="cityError" placeholder="Mumbai" value="<?php echo htmlspecialchars($userCity); ?>" />
                        <div class="error-text" id="cityError">Please enter your city</div>
                    </div>
                    <div class="form-group">
                        <label for="pincode">Pincode <span class="required" aria-hidden="true">*</span></label>
                        <input type="text" id="pincode" name="pincode" autocomplete="postal-code" aria-required="true" aria-describedby="pincodeError" placeholder="400001" maxlength="6" value="<?php echo htmlspecialchars($userPincode); ?>" />
                        <div class="error-text" id="pincodeError">Enter a 6-digit pincode</div>
                    </div>
                </div>

                <button id="locationBtn" class="location-btn"><i class="fas fa-location-dot"></i> Use my current location</button>
                <div class="location-status" id="locationStatus"></div>
            </div>

            <!-- Payment Methods -->
            <div class="card">
                <div class="card-title"><i class="fas fa-credit-card"></i> Payment Method</div>

                <div class="payment-live-bar" id="paymentLiveBar" aria-live="polite">
                    <span class="payment-live-status">
                        <span class="payment-live-dot" id="paymentLiveDot"></span>
                        <span id="paymentLiveText">Checking live payment availability...</span>
                    </span>
                    <button type="button" class="payment-refresh-btn" id="refreshPaymentMethodsBtn" title="Refresh payment method availability">
                        <i class="fas fa-sync-alt"></i> <span>Refresh</span>
                    </button>
                </div>

                <div class="payment-maintenance-banner" id="paymentGlobalBanner" role="alert">
                    <i class="fas fa-exclamation-triangle" style="margin-top:2px;flex-shrink:0;"></i>
                    <div id="paymentGlobalBannerText"></div>
                </div>

                <div class="payment-grid" id="paymentGrid">
                    <!-- Cash on Delivery — FIRST & PROMINENT -->
                    <div class="payment-option" data-method="cod" data-eval-code="cod" style="border-color:#f59e0b; background:linear-gradient(135deg,#fffbeb,#fef3c7);">
                        <span class="check-mark"><i class="fas fa-check-circle" style="color:#f59e0b;"></i></span>
                        <div class="icon-wrap" style="color:#f59e0b;"><i class="fas fa-hand-holding-usd"></i></div>
                        <div class="payment-text">
                            <span class="label">Cash on Delivery</span>
                            <span class="sub-label">Pay at doorstep 💵</span>
                        </div>
                        <span class="pm-badge pm-badge--available">Checking...</span>
                        <span class="pm-reason"></span>
                    </div>

                    <!-- Pay by UPI -->
                    <div class="payment-option selected" data-method="upi" data-eval-code="upi">
                        <span class="check-mark"><i class="fas fa-check-circle"></i></span>
                        <div class="icon-wrap" style="color:#0f7b3a;"><i class="fas fa-mobile-alt"></i></div>
                        <div class="payment-text">
                            <span class="label">Pay by UPI</span>
                            <span class="sub-label">GPay, PhonePe, Paytm, BHIM &amp; QR</span>
                        </div>
                        <span class="pm-badge pm-badge--available">Checking...</span>
                        <span class="pm-reason"></span>
                    </div>

                    <!-- Scan QR Code -->
                    <div class="payment-option" data-method="qr" data-eval-code="upi">
                        <span class="check-mark"><i class="fas fa-check-circle"></i></span>
                        <div class="icon-wrap" style="color:#10b981;"><i class="fas fa-qrcode"></i></div>
                        <div class="payment-text">
                            <span class="label">Scan QR Code</span>
                            <span class="sub-label">UPI QR Scanner</span>
                        </div>
                        <span class="pm-badge pm-badge--available">Checking...</span>
                        <span class="pm-reason"></span>
                    </div>

                    <!-- Google Pay -->
                    <div class="payment-option" data-method="gpay" data-eval-code="upi">
                        <span class="check-mark"><i class="fas fa-check-circle"></i></span>
                        <div class="icon-wrap" style="color: #4285f4;"><i class="fab fa-google-pay"></i></div>
                        <div class="payment-text">
                            <span class="label">Google Pay</span>
                            <span class="sub-label">UPI</span>
                        </div>
                        <span class="pm-badge pm-badge--available">Checking...</span>
                        <span class="pm-reason"></span>
                    </div>

                    <!-- PhonePe -->
                    <div class="payment-option" data-method="phonepe" data-eval-code="upi">
                        <span class="check-mark"><i class="fas fa-check-circle"></i></span>
                        <div class="icon-wrap" style="color: #5f259f;"><i class="fas fa-mobile-alt"></i></div>
                        <div class="payment-text">
                            <span class="label">PhonePe</span>
                            <span class="sub-label">UPI</span>
                        </div>
                        <span class="pm-badge pm-badge--available">Checking...</span>
                        <span class="pm-reason"></span>
                    </div>

                    <!-- Paytm -->
                    <div class="payment-option" data-method="paytm" data-eval-code="upi">
                        <span class="check-mark"><i class="fas fa-check-circle"></i></span>
                        <div class="icon-wrap" style="color: #00baf2;"><i class="fas fa-wallet"></i></div>
                        <div class="payment-text">
                            <span class="label">Paytm</span>
                            <span class="sub-label">Wallet / UPI</span>
                        </div>
                        <span class="pm-badge pm-badge--available">Checking...</span>
                        <span class="pm-reason"></span>
                    </div>

                    <!-- BHIM UPI -->
                    <div class="payment-option" data-method="bhim" data-eval-code="upi">
                        <span class="check-mark"><i class="fas fa-check-circle"></i></span>
                        <div class="icon-wrap" style="color: #1a73e8;"><i class="fas fa-hand-holding-heart"></i></div>
                        <div class="payment-text">
                            <span class="label">BHIM UPI</span>
                            <span class="sub-label">NPCI</span>
                        </div>
                        <span class="pm-badge pm-badge--available">Checking...</span>
                        <span class="pm-reason"></span>
                    </div>

                    <!-- Amazon Pay -->
                    <div class="payment-option" data-method="amazonpay" data-eval-code="upi">
                        <span class="check-mark"><i class="fas fa-check-circle"></i></span>
                        <div class="icon-wrap" style="color: #ff9900;"><i class="fab fa-amazon"></i></div>
                        <div class="payment-text">
                            <span class="label">Amazon Pay</span>
                            <span class="sub-label">Wallet</span>
                        </div>
                        <span class="pm-badge pm-badge--available">Checking...</span>
                        <span class="pm-reason"></span>
                    </div>


                    <!-- Bank Transfer (NEFT / IMPS) -->
                    <div class="payment-option" data-method="bank_transfer" data-eval-code="bank_transfer">
                        <span class="check-mark"><i class="fas fa-check-circle" style="color:#0284c7;"></i></span>
                        <div class="icon-wrap" style="color: #0284c7;"><i class="fas fa-university"></i></div>
                        <div class="payment-text">
                            <span class="label">Bank Transfer</span>
                            <span class="sub-label">SBI Direct (NEFT/IMPS) 🏦</span>
                        </div>
                        <span class="pm-badge pm-badge--available">Checking...</span>
                        <span class="pm-reason"></span>
                    </div>
                </div>

                <input type="hidden" id="orderAmount" value="0.00">
                <input type="hidden" id="orderId" value="KSR Order">

                <!-- Payment Detail Panel -->
                <div class="payment-detail active" id="paymentDetail">
                    <div class="detail-title" id="detailTitle">
                        <i class="fas fa-mobile-alt" style="color:#0f7b3a;"></i> Pay by UPI
                    </div>
                    <div id="detailContent">
                        <!-- Dynamic content rendered by JS -->
                    </div>

                </div>

                <!-- Real-time payment status (server-authoritative) -->
                <div id="paymentStatusBox"
                    style="
                    display:none;
                    margin-top:20px;
                    padding:20px;
                    border-radius:16px;
                    background:#f8fafc;
                    border:1px solid #e2e8f0;
                 ">

                    <div id="paymentStatusIcon"
                        style="font-size:42px;text-align:center;">
                        ⏳
                    </div>

                    <h3 id="paymentStatusTitle"
                        style="text-align:center;margin:10px 0;">
                        Payment Pending
                    </h3>

                    <p id="paymentStatusMessage"
                        style="
                      text-align:center;
                      color:#64748b;
                      margin:0;
                   ">
                        Waiting for payment confirmation...
                    </p>

                    <div style="
                    margin-top:20px;
                    height:8px;
                    background:#e2e8f0;
                    border-radius:20px;
                    overflow:hidden;
                ">
                        <div id="paymentProgress"
                            style="
                            width:40%;
                            height:100%;
                            border-radius:20px;
                            background:linear-gradient(90deg,#10b981,#1ea85a);
                            transition:width .5s ease;
                         ">
                        </div>
                    </div>

                    <div id="paymentTransaction"
                        style="
                        text-align:center;
                        margin-top:15px;
                        font-size:.8rem;
                        color:#64748b;
                     ">
                    </div>

                    <div id="paymentStatusActions" style="text-align:center;margin-top:14px;"></div>

                </div>
            </div>

            <!-- ─── DELIVERY & CONTACT ─── -->
            <div class="card">
                <div class="card-title"><i class="fas fa-truck"></i> Delivery &amp; Contact</div>

                <div class="delivery-info">
                    <div class="icon"><i class="fas fa-rocket"></i></div>
                    <div class="text">
                        <strong>🚀 Delivery within 45 minutes</strong>
                        <span>We'll deliver your order super fast! Track your delivery via WhatsApp.</span>
                    </div>
                </div>

                <div style="margin-bottom:14px;">
                    <label style="font-weight:600;font-size:0.82rem;color:#334155;display:block;margin-bottom:4px;">
                        <i class="fab fa-whatsapp" style="color:#25d366;"></i> Contact us on WhatsApp
                    </label>
                    <div class="whatsapp-contact">
                        <a href="https://wa.me/918762474406" target="_blank" class="wa-btn">
                            <i class="fab fa-whatsapp"></i> 8762474406
                        </a>
                        <a href="https://wa.me/918088584421" target="_blank" class="wa-btn">
                            <i class="fab fa-whatsapp"></i> 8088584421
                        </a>
                    </div>
                    <p style="font-size:0.75rem;color:#64748b;margin-top:6px;">
                        <i class="fas fa-info-circle"></i> Reach out for order updates, delivery tracking, or any queries.
                    </p>
                </div>

                <div class="form-group" style="margin-bottom:0;">
                    <label>Order Notes <span style="font-size:0.7rem;color:#64748b;">(optional)</span></label>
                    <textarea id="orderNotes" rows="2" placeholder="Gate code, special instructions, landmark..."></textarea>
                </div>
            </div>

            <!-- Additional Suggestion Box (Hidden/Collapsible during checkout, revealed when order placed) -->
            <div class="card" id="suggestionCard" style="border: 1px dashed #cbd5e1; background: #fafafa; margin-top: 14px;">
                <div class="card-title" onclick="toggleSuggestionBox()" style="cursor: pointer; display: flex; justify-content: space-between; align-items: center; margin-bottom: 0;">
                    <span style="font-size: 0.95rem; font-weight: 700; color: #1e293b;">
                        <i class="fas fa-lightbulb" style="color: #f59e0b; margin-right: 6px;"></i> Additional Suggestion / Item Request <span style="font-size: 0.72rem; font-weight: 500; color: #64748b;">(Optional)</span>
                    </span>
                    <i class="fas fa-chevron-down" id="suggestionChevron" style="font-size: 0.8rem; color: #64748b; transition: transform 0.2s;"></i>
                </div>
                <div id="suggestionBoxBody" style="display: none; margin-top: 12px; padding-top: 10px; border-top: 1px solid #e2e8f0;">
                    <p style="font-size: 0.78rem; color: #64748b; margin-bottom: 8px;">
                        Need any special groceries, medicines or items not in stock? Write below and we'll check availability for you.
                    </p>
                    <textarea id="additionalSuggestionInput" rows="2" placeholder="e.g. Specific brand of tea, urgent medication strip, baby wipes..." style="width: 100%; border: 1px solid #cbd5e1; border-radius: 8px; padding: 8px 12px; font-size: 0.82rem;"></textarea>
                </div>
            </div>

        </div>

        <!-- ─── RIGHT COLUMN: ORDER SUMMARY ─── -->
        <div>
            <div class="summary-card">
                <div class="summary-title"><i class="fas fa-receipt"></i> Order Summary</div>

                <!-- Non-blocking item availability banner (populated on 409 unavailable_items) -->
                <div id="checkoutUnavailableBanner" role="alert" aria-live="polite" style="display:none;margin-bottom:14px;padding:12px 14px;border-radius:12px;background:#fff7ed;border:1.5px solid #fdba74;color:#7c2d12;"></div>

                <!-- Dynamic order items -->
                <div id="orderItems">
                    <!-- loaded by JS -->
                </div>

                <hr class="summary-divider" />

                <div class="summary-row">
                    <span class="label">Subtotal</span>
                    <span class="value" id="subtotalDisplay">₹0.00</span>
                </div>

                <!-- Delivery Charge row -->
                <div class="summary-row" id="deliveryChargeRow">
                    <span class="label">Delivery Charge</span>
                    <span class="value" id="deliveryChargeDisplay">₹15.00</span>
                </div>

                <!-- Coupon Code Box -->
                <div id="checkoutCouponBox" style="margin:10px 0;">
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:4px;font-size:0.76rem;">
                        <span style="color:#64748b;font-weight:600;">Promo Code</span>
                        <a href="/offers.php" target="_blank" style="color:#0f7b3a;font-weight:700;text-decoration:none;">View Offers →</a>
                    </div>
                    <div id="checkoutCouponFormRow" style="display:flex;gap:6px;align-items:center;">
                        <input type="text" id="checkoutCouponInput" placeholder="Coupon code" style="flex:1;padding:8px 10px;border:1.5px solid #cbd5e1;border-radius:8px;font-size:0.82rem;text-transform:uppercase;min-width:0;" />
                        <button type="button" id="applyCouponBtn" onclick="applyCheckoutCoupon()" style="padding:8px 12px;background:#0f7b3a;color:#fff;border:none;border-radius:8px;font-size:0.8rem;font-weight:700;cursor:pointer;white-space:nowrap;">Apply</button>
                    </div>
                    <div id="checkoutCouponAppliedRow" style="display:none;align-items:center;justify-content:space-between;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:8px;padding:7px 10px;font-size:0.82rem;color:#166534;">
                        <span>🎟️ <strong id="checkoutCouponCodeText"></strong> <span id="checkoutCouponMsgText"></span></span>
                        <button type="button" onclick="removeCheckoutCoupon()" style="background:none;border:none;color:#dc2626;font-weight:700;cursor:pointer;font-size:0.8rem;">✕ Remove</button>
                    </div>
                    <div id="checkoutCouponErrorText" style="display:none;color:#dc2626;font-size:0.78rem;margin-top:4px;"></div>
                </div>

                <div class="summary-row" id="discountSummaryRow" style="display:none;color:#0f7b3a;">
                    <span class="label">Coupon Discount</span>
                    <span class="value" id="discountDisplay" style="font-weight:700;">– ₹0.00</span>
                </div>

                <hr class="summary-divider" />

                <div class="summary-row total">
                    <span>Grand Total</span>
                    <span class="value" id="grandTotalDisplay">₹0.00</span>
                </div>

                <!-- Selected Payment Display -->
                <div class="selected-payment-display">
                    <i class="fas fa-check-circle"></i>
                    <span>Selected Payment: <span class="method-name" id="selectedPaymentName">Pay by UPI</span></span>
                </div>

                <!-- Action Buttons -->
                <button class="btn-place" id="placeOrderBtn">
                    <i class="fas fa-check-circle"></i> Place Order
                </button>

                <div style="display:flex;justify-content:flex-end;margin-top:10px;">
                    <button class="btn-reset" id="resetBtn" type="button"><i class="fas fa-undo-alt"></i> Reset</button>
                </div>

                <style>
                    /* COD-selected button: amber gradient */
                    #placeOrderBtn.btn-cod {
                        background: linear-gradient(135deg, #d97706, #f59e0b) !important;
                        box-shadow: 0 6px 20px rgba(245, 158, 11, 0.35) !important;
                    }

                    /* Direct UPI (UTR) button: blue gradient */
                    #placeOrderBtn.btn-utr {
                        background: linear-gradient(135deg, #0369a1, #0284c7) !important;
                        box-shadow: 0 6px 20px rgba(2, 132, 199, 0.35) !important;
                    }
                </style>

                <div style="margin-top:14px; padding:8px 12px; background:#fff1f2; border:1px solid #fecdd3; border-radius:8px; color:#9f1239; font-size:0.75rem; text-align:center; font-weight:600;">
                    ⚠️ Note: Price will be change customer will be support.
                </div>
            </div>
        </div>

    </div>

    <!-- ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
    TOAST
    ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━ -->
    <div class="toast" id="toast">
        <i class="fas fa-info-circle"></i>
        <span id="toastMessage">Notification</span>
    </div>

    <!-- ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
     SUCCESS MODAL (with Company Logo, Download Invoice & WhatsApp send)
     ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━ -->
    <div class="modal-overlay" id="successModal">
        <div class="modal-box">
            <div style="display:flex; justify-content:center; align-items:center; margin-bottom:8px;">
                <div style="width:58px; height:58px; border-radius:50%; background:linear-gradient(135deg,#0f7b3a,#1ea85a); display:flex; align-items:center; justify-content:center; box-shadow:0 6px 16px rgba(15,123,58,0.25); border:2px solid #fff;">
                    <img src="company_logo.jpg" alt="KSR GURU JI Logo" style="width:48px; height:48px; border-radius:50%; object-fit:contain;" onerror="if(this.src.indexOf('/company_logo.jpg')===-1){this.src='/company_logo.jpg';}">
                </div>
            </div>
            <div class="icon-success"><i class="fas fa-check-circle"></i></div>
            <h3 style="margin-top:6px;">Order Placed! 🎉</h3>
            <p class="order-id">Order ID: <strong id="orderIdDisplay">ORD-2026-001</strong></p>
            <p style="color:#64748b;font-size:0.9rem;margin-bottom:10px;">We'll deliver within 45 minutes.</p>

            <!-- Prominent Invoice Copy Download Action -->
            <div style="margin: 10px 0 14px 0;">
                <button type="button" class="btn-modal" id="downloadInvoiceBtn" style="width:100%; background:linear-gradient(135deg, #0f7b3a, #15803d); color:white; padding:12px 18px; border-radius:30px; font-weight:700; font-size:0.92rem; border:none; cursor:pointer; display:inline-flex; align-items:center; justify-content:center; gap:8px; box-shadow:0 6px 14px rgba(15,123,58,0.3); transition:all 0.2s;">
                    <i class="fas fa-file-invoice"></i> Download Invoice Copy
                </button>
            </div>

            <!-- WhatsApp Share with Customer -->
            <div style="margin: 12px 0; border: 2px solid #20ba5a; padding: 12px; border-radius: 14px; background: linear-gradient(135deg,#f0fdf4,#dcfce7); text-align: center;">
                <div style="font-weight: 700; font-size: 0.88rem; color: #166534; margin-bottom: 8px; display: flex; align-items: center; gap: 6px; justify-content: center;">
                    <i class="fab fa-whatsapp" style="font-size: 1.2rem; color: #20ba5a;"></i> 💬 Send Order Confirmation to Customer
                </div>
                <a href="#" id="waCustomerBtn" class="wa-send-btn" target="_blank" rel="noopener noreferrer" style="display: flex; align-items: center; justify-content: center; gap: 8px; background: linear-gradient(135deg,#16a34a,#20ba5a); color: white; padding: 11px 16px; border-radius: 30px; font-weight: 700; text-decoration: none; font-size: 0.88rem; border: none; transition: 0.2s; box-shadow: 0 4px 12px rgba(22,163,74,0.3);">
                    <i class="fab fa-whatsapp" style="font-size: 1.3rem;"></i> Send WhatsApp Confirmation to Customer
                </a>
            </div>

            <!-- WhatsApp Share with Delivery Personnel -->
            <div style="margin: 12px 0; border: 2px solid #0f7b3a; padding: 12px; border-radius: 14px; background: linear-gradient(135deg,#f0fdf4,#bbf7d0); text-align: center;">
                <div style="font-weight: 700; font-size: 0.88rem; color: #064e3b; margin-bottom: 8px; display: flex; align-items: center; gap: 6px; justify-content: center;">
                    <i class="fas fa-truck" style="color: #0f7b3a;"></i> 🚚 Notify Delivery Boys
                </div>
                <div class="wa-send-row" style="display:flex; gap:8px; justify-content:center;">
                    <a href="#" id="waPrimaryBtn" class="wa-send-btn" style="flex:1; display:flex; align-items:center; justify-content:center; gap:6px; padding:10px; border-radius:10px; font-size:0.82rem; font-weight:700; text-decoration:none; background:linear-gradient(135deg,#0f7b3a,#15803d); color:#fff; box-shadow:0 4px 10px rgba(15,123,58,0.25); transition:0.2s;" target="_blank" rel="noopener noreferrer"><i class="fab fa-whatsapp" style="font-size:1.1rem;"></i> Primary (8088584421)</a>
                    <a href="#" id="waSecondaryBtn" class="wa-send-btn" style="flex:1; display:flex; align-items:center; justify-content:center; gap:6px; padding:10px; border-radius:10px; font-size:0.82rem; font-weight:700; text-decoration:none; background:linear-gradient(135deg,#047857,#065f46); color:#fff; box-shadow:0 4px 10px rgba(4,120,87,0.25); transition:0.2s;" target="_blank" rel="noopener noreferrer"><i class="fab fa-whatsapp" style="font-size:1.1rem;"></i> Backup (8762474406)</a>
                </div>
                <div id="waPopupBlockedNote" style="display:none; margin-top:8px; padding:8px 10px; background:#fffbeb; border:1px solid #fcd34d; border-radius:8px; font-size:0.76rem; color:#92400e; text-align:center;">
                    <i class="fas fa-exclamation-triangle" style="color:#f59e0b;"></i> Popup was blocked by browser. Please tap the buttons above to open WhatsApp manually.
                </div>
            </div>

            <!-- Action Row -->
            <div class="action-row" style="margin-bottom:12px; display:flex; gap:10px;">
                <button type="button" class="btn-modal" id="modalCopyInvoiceBtn" style="flex:1; background:#0284c7; color:white; padding:10px 14px; border-radius:30px; font-weight:600; font-size:0.85rem; border:none; cursor:pointer;" onclick="copyOrderDetailsFromModal()"><i class="fas fa-copy"></i> Copy Order &amp; Invoice</button>
                <a href="#" id="modalTrackBtn" class="btn-modal" style="flex:1; text-align:center; background:var(--accent); color:white; padding:10px 14px; border-radius:30px; font-weight:600; text-decoration:none; font-size:0.85rem; display:inline-flex; align-items:center; justify-content:center; gap:8px; border:none; transition:0.2s;"><i class="fas fa-shipping-fast"></i> Track Order</a>
            </div>

            <!-- Additional Suggestion Box shown when order is placed -->
            <div id="postOrderSuggestionBox" style="margin: 12px 0; padding: 12px; background: #fffbeb; border: 1px dashed #f59e0b; border-radius: 12px; text-align: left;">
                <div style="font-weight: 700; font-size: 0.84rem; color: #92400e; display: flex; align-items: center; gap: 6px; margin-bottom: 4px;">
                    <i class="fas fa-lightbulb" style="color: #f59e0b;"></i> Additional Product / Medicine Suggestions
                </div>
                <p style="font-size: 0.76rem; color: #78350f; margin: 0 0 8px 0;">Need anything else added to this delivery? Type below and send to our team via WhatsApp.</p>
                <div style="display: flex; gap: 6px;">
                    <input type="text" id="postOrderSuggestionInput" placeholder="Extra grocery / medicines needed..." style="flex: 1; border: 1px solid #d97706; border-radius: 8px; padding: 7px 10px; font-size: 0.8rem; background: #fff;">
                    <button type="button" onclick="sendAdditionalSuggestionViaWhatsApp()" style="background: #16a34a; color: #fff; border: none; border-radius: 8px; padding: 7px 12px; font-size: 0.8rem; font-weight: 700; cursor: pointer; display: flex; align-items: center; gap: 4px; white-space: nowrap;">
                        <i class="fab fa-whatsapp"></i> Send
                    </button>
                </div>
            </div>

            <div style="margin-bottom:10px;">
                <button class="btn-modal outline" id="modalContinueBtn" style="width:100%;"><i class="fas fa-arrow-right"></i> Continue Shopping</button>
            </div>

            <div style="padding:8px 12px; background:#fff1f2; border:1px solid #fecdd3; border-radius:8px; color:#9f1239; font-size:0.75rem; text-align:center; font-weight:600;">
                ⚠️ Note: Price will be change customer will be support.
            </div>
        </div>
    </div>

    <!-- ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
    JAVASCRIPT – Complete client-side workflow with backend integration
    ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━ -->
    <script>
        // ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
        //  ROBUST MULTI-ENDPOINT CHECKOUT RESOLVER
        // ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
        async function postToCheckoutEndpoint(formData) {
            const currentPath = window.location.pathname || '';
            const endpoints = [];
            if (currentPath.endsWith('.php')) {
                endpoints.push(currentPath);
            }
            if (currentPath && currentPath !== '/') {
                endpoints.push(currentPath);
            }
            endpoints.push('/checkout.php');
            endpoints.push('/checkout');
            endpoints.push('checkout.php');
            endpoints.push('/checkout/checkout.php');
            endpoints.push('checkout/checkout.php');

            const uniqueEndpoints = [...new Set(endpoints)];
            let lastError = null;
            let lastText = '';

            for (const endpoint of uniqueEndpoints) {
                try {
                    const response = await fetch(endpoint, {
                        method: 'POST',
                        body: formData,
                        headers: {
                            'Accept': 'application/json'
                        },
                        timeout: 10000
                    });
                    const text = await response.text();
                    lastText = text;
                    try {
                        const parsed = JSON.parse(text);
                        return {
                            ok: true,
                            data: parsed,
                            endpoint: endpoint
                        };
                    } catch (parseErr) {
                        const match = text.match(/\{[\s\S]*\}/);
                        if (match) {
                            try {
                                const parsed = JSON.parse(match[0]);
                                return {
                                    ok: true,
                                    data: parsed,
                                    endpoint: endpoint
                                };
                            } catch (_) {}
                        }
                        lastError = new Error(`Server returned non-JSON response from ${endpoint}`);
                    }
                } catch (fetchErr) {
                    lastError = fetchErr;
                }
            }
            return {
                ok: false,
                error: lastError,
                rawText: lastText
            };
        }

        // ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
        //  CONFIGURATION
        // ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
        const STORES = {
            FRESHNER: {
                key: 'ksr_air_freshener_cart',
                name: 'Air Freshener'
            },
            BAKERY: {
                key: 'karavalliCartWeightExtended',
                name: 'Bakery'
            },
            BATHBODY: {
                key: 'glowCartNew',
                name: 'Bath & Body'
            },
            BREAKFAST: {
                key: 'breakfastCart',
                name: 'Breakfast'
            },
            DRYFRUITS: {
                key: 'dryfruits_cart_variants',
                name: 'Dry Fruits'
            },
            GRAINS: {
                key: 'grainCompactCart',
                name: 'Grains'
            },
            CLEANING: {
                key: 'cleanHomeCart',
                name: 'Cleaning'
            },
            COLD: {
                key: 'coldHomeCart',
                name: 'Cold Drinks'
            },
            SUGGESTION: {
                key: 'suggestionCart',
                name: 'Suggestion'
            },
            DISHWASH: {
                key: 'dishwashCart',
                name: 'Dishwash'
            },
            HEALTH: {
                key: 'healthCart',
                name: 'Health & Wellness'
            },
            HAIR: {
                key: 'hairCart',
                name: 'Hair Care'
            },
            HOMECARE: {
                key: 'homeCareCart',
                name: 'Home Care'
            },
            FROZEN: {
                key: 'frozenCart',
                name: 'Frozen Foods'
            },
            SPICES: {
                key: 'spicesCartWeight',
                name: 'Spices'
            },
            STATIONERY: {
                key: 'stationeryCart',
                name: 'Stationery'
            },
            PET: {
                key: 'petCart',
                name: 'Pet Supplies'
            },
            SNACKS: {
                key: 'snacksCart',
                name: 'Snacks'
            },
            POOJA: {
                key: 'poojaCart',
                name: 'Pooja Items'
            },
            PICKLES: {
                key: 'picklesCart',
                name: 'Pickles & Sauces'
            },
            PLASTICS: {
                key: 'plasticsCart',
                name: 'Plastic Ware'
            },
            PULSES: {
                key: 'pulsesCart',
                name: 'Pulses & Dals'
            },
            PUREOILS: {
                key: 'pureOilsCart',
                name: 'Pure Oils'
            },
            FRESHDAIRY: {
                key: 'freshdairy_cart2',
                name: 'Fresh Dairy'
            },
            KITCHENWARE: {
                key: 'kitchenwareCart',
                name: 'Kitchenware'
            }
        };

        let COD_LIMIT = <?= defined('KSR_COD_LIMIT') ? (float)KSR_COD_LIMIT : 2000 ?>; // Synced live from /api/payment/methods.php
        const DELIVERY_CHARGE = 15; // fixed delivery fee
        const KSR_IS_GUEST = <?= $isLoggedIn ? 'false' : 'true' ?>;
        <?php
        require_once __DIR__ . '/payment-methods/upi/config.php';
        $checkoutCfgPdo = isset($pdo) && $pdo instanceof PDO ? $pdo : null;
        if (!$checkoutCfgPdo && function_exists('getDBConnection')) {
            try {
                $checkoutCfgPdo = getDBConnection();
            } catch (Throwable $ignore) {
                $checkoutCfgPdo = null;
            }
        }
        $chkUpiCfg      = function_exists('getUpiConfig') ? getUpiConfig($checkoutCfgPdo) : ['upi_id' => '', 'merchant_name' => 'KSR GURU JI', 'qr_image_path' => '', 'is_configured' => false];
        $chkBtCfg       = function_exists('getBankTransferConfig') ? getBankTransferConfig($checkoutCfgPdo) : ['account_holder' => '', 'bank_name' => 'Merchant Bank', 'account_number' => '', 'ifsc' => '', 'account_type' => 'Current', 'is_configured' => false];
        $chkUpiAccounts = function_exists('getCheckoutUpiAccounts') ? getCheckoutUpiAccounts($checkoutCfgPdo) : [];
        $chkPrimaryUpi  = (string)($chkUpiCfg['upi_id'] ?? '');
        $chkAppUpiMap   = [
            'upi' => $chkPrimaryUpi,
            'qr'  => $chkPrimaryUpi,
        ];
        foreach ($chkUpiAccounts as $chkAcc) {
            if (!empty($chkAcc['key']) && !empty($chkAcc['id'])) {
                $chkAppUpiMap[$chkAcc['key']] = (string)$chkAcc['id'];
            }
        }
        foreach (['gpay', 'phonepe', 'paytm', 'amazonpay', 'bhim'] as $chkAppKey) {
            if (empty($chkAppUpiMap[$chkAppKey])) {
                $chkAppUpiMap[$chkAppKey] = $chkPrimaryUpi;
            }
        }
        ?>
        const UPI_ID = <?= json_encode($chkPrimaryUpi, JSON_UNESCAPED_SLASHES) ?>;
        const UPI_MERCHANT_NAME = <?= json_encode((string)($chkUpiCfg['merchant_name'] ?? 'KSR GURU JI'), JSON_UNESCAPED_SLASHES) ?>;
        const UPI_QR_IMAGE = <?= json_encode((string)($chkUpiCfg['qr_image_path'] ?? ''), JSON_UNESCAPED_SLASHES) ?>;
        const APP_UPI_IDS = <?= json_encode($chkAppUpiMap, JSON_UNESCAPED_SLASHES) ?>;
        const MERCHANT_UPI_ACCOUNTS = <?= json_encode(array_map(fn($a) => ['name' => $a['name'], 'id' => $a['id']], $chkUpiAccounts), JSON_UNESCAPED_SLASHES) ?>;
        const MERCHANT_UPI_IDS = <?= json_encode(array_values(array_unique(array_filter(array_column($chkUpiAccounts, 'id')))), JSON_UNESCAPED_SLASHES) ?>;
        const BANK_DETAILS = <?= json_encode([
                                    'configured'    => !empty($chkBtCfg['is_configured']),
                                    'accountName'   => (string)($chkBtCfg['account_holder'] ?? ''),
                                    'bankName'      => (string)($chkBtCfg['bank_name'] ?? 'Merchant Bank'),
                                    'accountNumber' => (string)($chkBtCfg['account_number'] ?? ''),
                                    'ifsc'          => (string)($chkBtCfg['ifsc'] ?? ''),
                                    'accountType'   => (string)($chkBtCfg['account_type'] ?? 'Current'),
                                ], JSON_UNESCAPED_SLASHES) ?>;
        const COMPANY_NAME = 'KSR GURU JI';
        const COMPANY_PHONE = '8088584421';
        const COMPANY_EMAIL = 'ksrguruji26@gmail.com';
        const WHATSAPP_NUMBERS = ['918088584421', '918762474406']; // with country code

        // ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
        //  STATE
        // ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
        const KSR_CSRF_TOKEN = <?php echo json_encode((string)($_SESSION['csrf_token'] ?? '')); ?>;
        window.KSR_CSRF_TOKEN = KSR_CSRF_TOKEN;

        function generateIdempotencyKey() {
            if (window.crypto && typeof window.crypto.randomUUID === 'function') {
                return window.crypto.randomUUID();
            }
            return 'ksr_' + Date.now().toString(36) + '_' + Math.random().toString(36).substring(2, 14);
        }
        let checkoutIdempotencyKey = generateIdempotencyKey();
        let appliedCoupon = <?php echo json_encode($checkoutCoupon ?: null); ?>;

        const rawSessionCartItems = <?php echo json_encode(array_values($_SESSION['cart'] ?? [])); ?>;
        const sessionCartItems = Array.isArray(rawSessionCartItems) ? rawSessionCartItems : Object.values(rawSessionCartItems || {});
        let unifiedItems = [];
        let selectedMethod = 'upi';
        let subtotal = 0;
        let placeOrderInFlight = false;
        let userLocation = {
            lat: null,
            lng: null,
            address: ''
        };
        let lastGeneratedOrder = null; // store for PDF download
        let lastWhatsAppMessage = ''; // store for re‑send
        let livePaymentMethods = {}; // keyed by API method code (upi, cod, bank_transfer, razorpay, ...)
        let liveHealth = null;
        let paymentMethodsReqSeq = 0;
        let paymentMethodsDebounceTimer = null;
        let paymentMethodsPollTimer = null;

        // ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
        //  DOM REFS
        // ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
        const paymentGrid = document.getElementById('paymentGrid');
        function getPaymentOptionElements() {
            return Array.from(document.querySelectorAll('#paymentGrid .payment-option'));
        }
        const detailPanel = document.getElementById('paymentDetail');
        const detailTitle = document.getElementById('detailTitle');
        const detailContent = document.getElementById('detailContent');
        const selectedPaymentName = document.getElementById('selectedPaymentName');
        const subtotalDisplay = document.getElementById('subtotalDisplay');
        const deliveryChargeDisplay = document.getElementById('deliveryChargeDisplay');
        const grandTotalDisplay = document.getElementById('grandTotalDisplay');
        const orderItemsContainer = document.getElementById('orderItems');
        const placeOrderBtn = document.getElementById('placeOrderBtn');
        const resetBtn = document.getElementById('resetBtn');
        const toast = document.getElementById('toast');
        const toastMsg = document.getElementById('toastMessage');
        const successModal = document.getElementById('successModal');
        const orderIdDisplay = document.getElementById('orderIdDisplay');
        const modalContinueBtn = document.getElementById('modalContinueBtn');
        const downloadInvoiceBtn = document.getElementById('downloadInvoiceBtn');
        const waPrimaryBtn = document.getElementById('waPrimaryBtn');
        const waSecondaryBtn = document.getElementById('waSecondaryBtn');
        const waCustomerBtn = document.getElementById('waCustomerBtn');

        detailContent.addEventListener('click', async event => {
            const copyButton = event.target.closest('[data-copy-upi-id]');
            if (!copyButton) return;

            try {
                await navigator.clipboard.writeText(copyButton.dataset.copyUpiId);
                showToast('UPI ID copied to clipboard.', 'success');
            } catch (error) {
                showToast('Clipboard access is unavailable in this browser.', 'error');
            }
        });

        // ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
        //  HELPERS
        // ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
        function formatINR(amount) {
            return '₹' + amount.toFixed(2);
        }

        function normalizeImagePathJS(rawPath) {
            if (!rawPath) return '';
            let clean = rawPath.replace(/\\/g, '/');
            const idx = clean.toLowerCase().indexOf('images/');
            if (idx !== -1) {
                clean = clean.substring(idx);
            } else {
                const parts = clean.split('/');
                clean = 'images/' + parts[parts.length - 1];
            }
            clean = clean.replace(/%(?!25)/g, '%25');
            return '/' + clean.replace(/^\/+/, '');
        }

        function getCouponDiscount() {
            if (!appliedCoupon || !appliedCoupon.code) return 0;
            let d = parseFloat(appliedCoupon.discount || 0);
            const cType = String(appliedCoupon.type || '').toLowerCase();
            const cVal = parseFloat(appliedCoupon.value || 0);
            if ((cType === 'percent' || cType === 'percentage') && Number.isFinite(cVal) && cVal > 0) {
                d = Math.round(subtotal * (cVal / 100) * 100) / 100;
            }
            if (!Number.isFinite(d) || d <= 0) return 0;
            return Math.min(d, subtotal + DELIVERY_CHARGE);
        }

        function getTotal() {
            return Math.max(0, subtotal + DELIVERY_CHARGE - getCouponDiscount());
        }

        function fillSavedAddress(addr) {
            if (!addr) return;
            const setVal = (id, v) => {
                const el = document.getElementById(id);
                if (el && v !== undefined && v !== null) {
                    el.value = v;
                    el.classList.remove('error');
                    const err = document.getElementById(id + 'Error');
                    if (err) err.classList.remove('show');
                }
            };
            setVal('fullName', addr.full_name || '');
            setVal('mobile', addr.phone || '');
            setVal('address', addr.address || '');
            setVal('city', addr.city || '');
            setVal('pincode', addr.pincode || '');
            schedulePaymentMethodsRefresh(80);
            showToast('📍 Saved address filled.', 'success', 2000);
        }

        function syncCouponBoxUI() {
            const formRow = document.getElementById('checkoutCouponFormRow');
            const appliedRow = document.getElementById('checkoutCouponAppliedRow');
            const discRow = document.getElementById('discountSummaryRow');
            const discDisplay = document.getElementById('discountDisplay');
            const codeText = document.getElementById('checkoutCouponCodeText');
            const msgText = document.getElementById('checkoutCouponMsgText');
            const disc = getCouponDiscount();

            if (appliedCoupon && appliedCoupon.code && disc > 0) {
                if (formRow) formRow.style.display = 'none';
                if (appliedRow) appliedRow.style.display = 'flex';
                if (codeText) codeText.textContent = appliedCoupon.code;
                if (msgText) msgText.textContent = appliedCoupon.message ? ('(' + appliedCoupon.message + ')') : '';
                if (discRow) discRow.style.display = 'flex';
                if (discDisplay) discDisplay.textContent = '– ' + formatINR(disc);
            } else {
                if (formRow) formRow.style.display = 'flex';
                if (appliedRow) appliedRow.style.display = 'none';
                if (discRow) discRow.style.display = 'none';
            }
        }

        async function applyCheckoutCoupon() {
            const inp = document.getElementById('checkoutCouponInput');
            const errEl = document.getElementById('checkoutCouponErrorText');
            const code = inp ? inp.value.trim().toUpperCase() : '';
            if (errEl) {
                errEl.style.display = 'none';
                errEl.textContent = '';
            }
            if (!code) {
                if (errEl) {
                    errEl.textContent = 'Please enter a coupon code.';
                    errEl.style.display = 'block';
                }
                return;
            }
            try {
                const res = await fetch('/api/coupons/validate.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json'
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify({
                        code,
                        subtotal
                    })
                });
                const data = await res.json();
                if (data.success) {
                    appliedCoupon = {
                        code: data.code || code,
                        discount: parseFloat(data.discount || 0),
                        message: data.message || ''
                    };
                    checkoutIdempotencyKey = generateIdempotencyKey();
                    updateSummary();
                    renderPaymentDetail(selectedMethod);
                    showToast('🎟️ Coupon applied: ' + (data.message || code), 'success', 2500);
                } else {
                    if (errEl) {
                        errEl.textContent = data.error || 'Invalid coupon.';
                        errEl.style.display = 'block';
                    }
                }
            } catch (e) {
                if (errEl) {
                    errEl.textContent = 'Could not validate coupon. Please try again.';
                    errEl.style.display = 'block';
                }
            }
        }

        async function removeCheckoutCoupon() {
            appliedCoupon = null;
            checkoutIdempotencyKey = generateIdempotencyKey();
            try {
                await fetch('/api/coupons/remove.php', {
                    method: 'POST',
                    credentials: 'same-origin'
                });
            } catch (_) {}
            const inp = document.getElementById('checkoutCouponInput');
            if (inp) inp.value = '';
            updateSummary();
            renderPaymentDetail(selectedMethod);
            showToast('Coupon removed.', 'info', 2000);
        }

        function escapeHtml(str) {
            if (!str) return '';
            return str.replace(/[&<>]/g, function(m) {
                if (m === '&') return '&amp;';
                if (m === '<') return '&lt;';
                if (m === '>') return '&gt;';
                return m;
            });
        }

        function getFormattedTime(date) {
            let hours = date.getHours();
            let minutes = date.getMinutes();
            let seconds = date.getSeconds();
            const ampm = hours >= 12 ? 'pm' : 'am';
            hours = hours % 12;
            hours = hours ? hours : 12;
            const mins = String(minutes).padStart(2, '0');
            const secs = String(seconds).padStart(2, '0');
            return `${hours}:${mins}:${secs} ${ampm}`;
        }

        // ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
        //  GENERATE WHATSAPP MESSAGE (same as original)
        // ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
        function generateWhatsAppMessage(orderData, orderNo, pdfUploadUrl = '') {
            const customer = orderData.customer;
            const items = orderData.items;
            const total = orderData.total;
            const subtotal = orderData.subtotal;
            const deliveryCharge = orderData.deliveryCharge || 15;
            const paymentMethod = orderData.paymentMethod;
            const now = new Date();
            const timeStr = getFormattedTime(now);
            const deadline = new Date(now.getTime() + 45 * 60 * 1000);
            const deadlineStr = getFormattedTime(deadline);

            const hasLiveLocation = !!(orderData.location && orderData.location.lat && orderData.location.lng);
            const locationStatus = hasLiveLocation ? '📍 LIVE GPS LOCATION' : '🏠 MANUAL ADDRESS';
            const mapsLink = hasLiveLocation ?
                `https://maps.google.com/?q=${orderData.location.lat},${orderData.location.lng}` :
                `https://maps.google.com/?q=${encodeURIComponent(customer.address + ', ' + customer.city + ' ' + customer.pincode)}`;

            let itemsList = items.map((item, idx) => {
                let str = `${idx + 1}. *${item.name}* × ${item.qty} (${formatINR(item.price * item.qty)})`;
                if (item.variant) str += `\n   ▫️ Selection: ${item.variant}`;
                if (item.description) str += `\n   ▫️ Details: ${item.description}`;
                return str;
            }).join('\n');

            const primaryDisplay = WHATSAPP_NUMBERS[0].slice(-10);
            const secondaryDisplay = WHATSAPP_NUMBERS[1].slice(-10);

            const isCod = (paymentMethod === 'cod');
            const utrNumber = orderData.utr || (document.getElementById('upiUtrInput') ? document.getElementById('upiUtrInput').value.trim() : '');
            let payBadge = '✅ ONLINE PAID (Do Not Collect Cash)';
            if (isCod) {
                payBadge = '💵 CASH ON DELIVERY (Collect ' + formatINR(total) + ')';
            } else if (utrNumber) {
                payBadge = '⚡ DIRECT UPI PAID (UTR: ' + utrNumber + ' - Do Not Collect Cash)';
            }

            let msg = `🛍️ *NEW ORDER — KSR GURU JI EXPRESS* 🛍️\n` +
                `━━━━━━━━━━━━━━━━━━━━━━━\n` +
                `🆔 *Order ID:* ${orderNo}\n` +
                `⏰ *Order Placed:* ${timeStr}\n` +
                `⚡ *Delivery Deadline:* ${deadlineStr} (within 45 mins)\n\n` +
                `👤 *CUSTOMER DETAILS:*\n` +
                `• *Name:* ${customer.name}\n` +
                `• *Phone:* ${customer.mobile}\n` +
                `• *Address:* ${customer.address}, ${customer.city} - ${customer.pincode}\n` +
                `• *Location Status:* ${locationStatus}\n\n` +
                `📦 *ITEMS ORDERED (${items.length}):*\n` +
                `${itemsList}\n\n` +
                `━━━━━━━━━━━━━━━━━━━━━━━\n` +
                `💰 *BILL SUMMARY:*\n` +
                `• Subtotal: ${formatINR(subtotal)}\n` +
                `• Express Delivery (45m): ${formatINR(deliveryCharge)}\n` +
                `• *Grand Total: ${formatINR(total)}*\n` +
                `• *Payment Status:* ${payBadge}\n\n` +
                `🚀 *Live Delivery Tracking:*\n${window.location.origin}/delivery/tracking.php?ref=${orderNo}\n\n` +
                `🗺️ *Google Maps Navigation Link:*\n${mapsLink}\n`;

            if (pdfUploadUrl) {
                msg += `\n📄 *Official Invoice Copy:*\n${pdfUploadUrl}\n`;
            }

            if (orderData.delivery && orderData.delivery.notes) {
                msg += `\n📝 *Customer Instructions:* ${orderData.delivery.notes}\n`;
            }

            msg += `\n📞 Support Hotline: ${primaryDisplay} | ${secondaryDisplay}\n` +
                `⚠️ *Note: Price will be change customer will be support.*\n` +
                `━━━━━━━━━━━━━━━━━━━━━━━\n` +
                `Actions:\n` +
                `✅ Reply *ACCEPT* to confirm pickup & dispatch\n` +
                `❌ Reply *REJECT* to flag issue`;

            return msg;
        }

        // ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
        //  LOAD UNIFIED CART
        // ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
        function normalizeCartItemName(name) {
            return String(name || '')
                .replace(/\s*\([^)]*\)\s*$/g, '')
                .trim()
                .toLowerCase();
        }

        function extractCartItemVariant(item) {
            if (!item || typeof item !== 'object') return '';
            const direct = String(item.variant || item.weightLabel || item.variantSize || '').trim().toLowerCase();
            if (direct) return direct;
            const nm = String(item.name || item.name_en || item.displayName || item.nameEn || '');
            const m = nm.match(/\(([^)]+)\)\s*$/);
            return m ? m[1].trim().toLowerCase() : '';
        }

        function normalizeStoreToken(val) {
            return String(val || '').trim().toLowerCase().replace(/[^a-z0-9]+/g, '');
        }

        function isDuplicateOfUnifiedItem(existingList, candidate) {
            const candId = String(candidate.id || '').trim();
            const candBaseId = candId.split(':')[0];
            const candProdId = String(candidate.productId || '').trim();
            const candCleanName = normalizeCartItemName(candidate.name);
            const candStore = normalizeStoreToken(candidate.storeName);
            const candStoreKey = normalizeStoreToken(candidate.sourceKey);
            const candVariant = extractCartItemVariant(candidate.originalRef || candidate);

            return existingList.some(existing => {
                const exId = String(existing.id || '').trim();
                const exBaseId = exId.split(':')[0];
                const exProdId = String(existing.productId || '').trim();
                const exCleanName = normalizeCartItemName(existing.name);
                const exStore = normalizeStoreToken(existing.storeName);
                const exOrigStore = normalizeStoreToken(existing.originalRef && existing.originalRef.store);
                const exVariant = extractCartItemVariant(existing.originalRef || existing);
                const variantsCompatible = (!exVariant || !candVariant || exVariant === candVariant);

                if (candId !== '' && exId === candId) {
                    return true;
                }
                if (candBaseId !== '' && exBaseId !== '' && candBaseId === exBaseId && variantsCompatible) {
                    return true;
                }
                if (candProdId !== '' && exProdId !== '' && candProdId === exProdId && variantsCompatible) {
                    return true;
                }
                if (candCleanName !== '' && exCleanName === candCleanName && variantsCompatible) {
                    const storeMatches = (exOrigStore !== '' && (exOrigStore === candStore || exOrigStore === candStoreKey)) ||
                        (exStore !== '' && exStore === candStore) ||
                        existing.sourceKey === 'session';
                    if (storeMatches) {
                        return true;
                    }
                }
                return false;
            });
        }

        function loadUnifiedCart() {
            unifiedItems = [];
            // 1. Load from PHP Session Cart (source of truth)
            if (typeof sessionCartItems !== 'undefined' && Array.isArray(sessionCartItems)) {
                sessionCartItems.forEach(item => {
                    let baseItem = {
                        sourceKey: 'session',
                        storeName: (item && item.store) ? String(item.store) : 'Session',
                        originalRef: item,
                        id: item.id || item.product_id,
                        productId: item.product_id || item.id,
                        quantity: parseInt(item.qty || item.quantity || 1, 10) || 1,
                        price: parseFloat(item.price || 0),
                        name: item.name,
                        image: normalizeImagePathJS(item.image),
                        meta: item.kn || ''
                    };
                    if (!baseItem.image) baseItem.image = 'https://placehold.co/200x200?text=Product';
                    if (baseItem.price && baseItem.quantity) {
                        unifiedItems.push(baseItem);
                    }
                });
            }

            // 2. Load from localStorage as fallback (deduplicated against session truth)
            for (let [storeId, store] of Object.entries(STORES)) {
                const raw = localStorage.getItem(store.key);
                if (!raw) continue;
                try {
                    const cartArray = JSON.parse(raw);
                    if (!Array.isArray(cartArray)) continue;
                    cartArray.forEach(item => {
                        let itemId = item.id || item.productId || item.variantId;
                        let baseItem = {
                            sourceKey: store.key,
                            storeName: store.name,
                            originalRef: item,
                            id: itemId,
                            productId: item.product_id || item.productId || null,
                            quantity: parseInt(item.quantity || item.qty || 1, 10) || 1,
                            price: parseFloat(item.price || item.unitPrice || item.variantPrice || 0),
                            name: item.name || item.name_en || item.displayName || item.nameEn,
                            image: normalizeImagePathJS(item.image || item.imgUrl || item.imageUrl),
                            meta: item.weightLabel || item.variantSize || item.name_kn || item.nameKn || ''
                        };
                        if (!baseItem.name) baseItem.name = `Item ${baseItem.id || 'unknown'}`;
                        if (!baseItem.image) baseItem.image = 'https://placehold.co/200x200?text=Product';
                        if (isDuplicateOfUnifiedItem(unifiedItems, baseItem)) {
                            return;
                        }
                        if (baseItem.price && baseItem.quantity) {
                            unifiedItems.push(baseItem);
                        }
                    });
                } catch (e) {
                    console.warn(`Error parsing ${store.key}`, e);
                }
            }
            subtotal = unifiedItems.reduce((sum, i) => sum + (i.price * i.quantity), 0);
            updateSummary();
            renderPaymentDetail(selectedMethod);
            schedulePaymentMethodsRefresh(120);
        }

        // ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
        //  UPDATE SUMMARY
        // ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
        function updateSummary() {
            syncCouponBoxUI();
            const total = getTotal();
            subtotalDisplay.textContent = formatINR(subtotal);
            deliveryChargeDisplay.textContent = formatINR(DELIVERY_CHARGE);
            grandTotalDisplay.textContent = formatINR(total);

            const orderAmountEl = document.getElementById("orderAmount");
            if (orderAmountEl) {
                orderAmountEl.value = total.toFixed(2);
            }

            updatePlaceOrderButtonText();

            let html = '';
            if (unifiedItems.length === 0) {
                html = `<p style="color:#64748b; text-align:center; padding:1rem 0;">Your cart is empty.</p>`;
                placeOrderBtn.disabled = true;
            } else {
                placeOrderBtn.disabled = !!(liveHealth && (liveHealth.maintenance_mode || liveHealth.available_count === 0));
                unifiedItems.forEach(item => {
                    const itemTotal = item.price * item.quantity;

                    // ---- Build one clean detail line, without duplicates ----
                    // The variant and the meta label frequently carry the same
                    // text (e.g. "250g"). Show each piece of information once.
                    const norm = (s) => String(s || '').replace(/[^a-z0-9]/gi, '').toLowerCase();

                    const seen = new Set();
                    const extraBits = [];

                    const pushBit = (text) => {
                        const t = String(text || '').trim();
                        const key = norm(t);
                        if (t !== '' && key !== '' && !seen.has(key)) {
                            seen.add(key);
                            extraBits.push(t);
                        }
                    };

                    pushBit(item.originalRef ? item.originalRef.variant : '');
                    pushBit(item.meta);

                    // Never repeat the product name itself as a detail line.
                    seen.add(norm(item.name));

                    let detailsHtml = '';
                    if (extraBits.length) {
                        detailsHtml += `<div class="oi-sub">${escapeHtml(extraBits.join(' · '))}</div>`;
                    }
                    if (item.originalRef && item.originalRef.description) {
                        detailsHtml += `<div class="oi-note">${escapeHtml(item.originalRef.description)}</div>`;
                    }

                    const qtyChip = item.quantity > 1 ?
                        `<span class="oi-qty">×${item.quantity}</span>` :
                        '';

                    const imgHtml = item.image && !item.image.includes('placehold.co') ?
                        `<img src="${item.image}" alt="${item.name}" onerror="this.outerHTML='<span class=\\'emoji-fallback\\'>🛒</span>'" style="width:100%; height:100%; object-fit:cover;" />` :
                        `<span class="emoji-fallback">🛒</span>`;

                    html += `
                            <div class="order-item">
                                <div class="order-item-image">
                                    ${imgHtml}
                                </div>
                                <div class="oi-body">
                                    <div class="oi-name">${escapeHtml(item.name)}${qtyChip}</div>
                                    ${detailsHtml}
                                </div>
                                <div class="oi-price">${formatINR(itemTotal)}</div>
                            </div>
                        `;
                });
            }
            orderItemsContainer.innerHTML = html;
            schedulePaymentMethodsRefresh(250);
        }

        // ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
        //  REAL-TIME PAYMENT METHODS EVALUATION
        // ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
        function getEvalCodeForMethod(method) {
            const m = String(method || '').toLowerCase();
            if (['qr', 'gpay', 'phonepe', 'paytm', 'bhim', 'amazonpay'].includes(m)) {
                return 'upi';
            }
            return m;
        }

        function getEvaluatedMethod(method) {
            const code = getEvalCodeForMethod(method);
            return livePaymentMethods[code] || null;
        }

        function badgeForEvaluatedMethod(m) {
            if (!m) return { text: 'Checking...', cls: 'pm-badge--available' };
            if (m.available) {
                if (m.gateway_mode === 'test') {
                    return { text: 'Test Mode', cls: 'pm-badge--test' };
                }
                return { text: 'Available', cls: 'pm-badge--available' };
            }
            const rc = String(m.reason_code || '').toUpperCase();
            if (rc === 'MAINTENANCE' || rc === 'METHOD_MAINTENANCE' || rc === 'CUTOFF_WINDOW' || rc === 'METHOD_CUTOFF') {
                return { text: 'Maintenance', cls: 'pm-badge--warning' };
            }
            if (rc === 'GATEWAY_UNCONFIGURED') {
                return { text: 'Gateway Offline', cls: 'pm-badge--unavailable' };
            }
            if (rc === 'ABOVE_MAX_AMOUNT' || rc === 'BELOW_MIN_AMOUNT') {
                return { text: 'Limit Exceeded', cls: 'pm-badge--warning' };
            }
            if (rc === 'PINCODE_BLOCKED' || rc === 'PINCODE_NOT_SERVICEABLE') {
                return { text: 'Area Restricted', cls: 'pm-badge--warning' };
            }
            if (rc === 'LOGIN_REQUIRED') {
                return { text: 'Login Required', cls: 'pm-badge--warning' };
            }
            if (rc === 'METHOD_DISABLED') {
                return { text: 'Disabled', cls: 'pm-badge--unavailable' };
            }
            return { text: 'Unavailable', cls: 'pm-badge--unavailable' };
        }

        function syncExtraDynamicPaymentOptions(methods) {
            if (!paymentGrid || !Array.isArray(methods)) return;
            const staticEvalCodes = new Set(['cod', 'upi', 'bank_transfer']);
            const activeDynamicCodes = new Set();
            const iconDefaults = {
                razorpay: { icon: 'fas fa-bolt', color: '#2563eb' },
                card: { icon: 'fas fa-credit-card', color: '#4f46e5' },
                netbanking: { icon: 'fas fa-university', color: '#0284c7' }
            };

            methods.forEach(m => {
                const code = String(m.code || '').toLowerCase();
                if (!code || staticEvalCodes.has(code)) return;
                activeDynamicCodes.add(code);

                let opt = paymentGrid.querySelector(`.payment-option[data-method="${code}"]`);
                if (!opt) {
                    opt = document.createElement('div');
                    opt.className = 'payment-option';
                    opt.dataset.method = code;
                    opt.dataset.evalCode = code;
                    opt.dataset.dynamicMethod = '1';
                    const def = iconDefaults[code] || { icon: 'fas fa-credit-card', color: '#2563eb' };
                    const iconCls = m.icon ? `fas ${escapeHtml(m.icon)}` : def.icon;
                    opt.innerHTML = `
                        <span class="check-mark"><i class="fas fa-check-circle"></i></span>
                        <div class="icon-wrap" style="color:${def.color};"><i class="${iconCls}"></i></div>
                        <div class="payment-text">
                            <span class="label">${escapeHtml(m.label || code.toUpperCase())}</span>
                            <span class="sub-label">${escapeHtml(m.description || 'Online Payment')}</span>
                        </div>
                        <span class="pm-badge pm-badge--available">Checking...</span>
                        <span class="pm-reason"></span>
                    `;
                    paymentGrid.appendChild(opt);
                }
            });

            paymentGrid.querySelectorAll('.payment-option[data-dynamic-method="1"]').forEach(el => {
                if (!activeDynamicCodes.has(el.dataset.method)) {
                    el.remove();
                }
            });
        }

        function applyLivePaymentMethodsUI(payload) {
            const methods = Array.isArray(payload.methods) ? payload.methods : [];
            liveHealth = payload.health || null;
            livePaymentMethods = {};

            methods.forEach(m => {
                const code = String(m.code || '').toLowerCase();
                if (code) {
                    livePaymentMethods[code] = m;
                }
            });

            if (livePaymentMethods.cod && Number.isFinite(Number(livePaymentMethods.cod.max_amount)) && Number(livePaymentMethods.cod.max_amount) > 0) {
                COD_LIMIT = Number(livePaymentMethods.cod.max_amount);
            }

            syncExtraDynamicPaymentOptions(methods);

            const opts = getPaymentOptionElements();
            opts.forEach(el => {
                const method = el.dataset.method;
                const evalCode = el.dataset.evalCode || getEvalCodeForMethod(method);
                const m = livePaymentMethods[evalCode] || null;
                const badgeEl = el.querySelector('.pm-badge');
                const reasonEl = el.querySelector('.pm-reason');
                const badge = badgeForEvaluatedMethod(m);

                if (badgeEl) {
                    badgeEl.className = `pm-badge ${badge.cls}`;
                    badgeEl.textContent = badge.text;
                }

                if (m && !m.available) {
                    el.classList.add('is-disabled');
                    el.setAttribute('aria-disabled', 'true');
                    if (reasonEl) {
                        reasonEl.textContent = m.reason || m.condition_message || 'Currently unavailable';
                        reasonEl.title = reasonEl.textContent;
                    }
                } else {
                    el.classList.remove('is-disabled');
                    el.setAttribute('aria-disabled', 'false');
                    if (reasonEl) {
                        const hint = m ? (m.condition_message || '') : '';
                        reasonEl.textContent = hint;
                        reasonEl.title = hint;
                    }
                }
            });

            // Live status bar
            const liveDot = document.getElementById('paymentLiveDot');
            const liveText = document.getElementById('paymentLiveText');
            const globalBanner = document.getElementById('paymentGlobalBanner');
            const globalBannerText = document.getElementById('paymentGlobalBannerText');
            const availCount = liveHealth ? Number(liveHealth.available_count || 0) : methods.filter(m => m.available).length;
            const totalCount = liveHealth ? Number(liveHealth.total_count || methods.length) : methods.length;
            const nowStr = new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' });

            if (liveHealth && (liveHealth.maintenance_mode || availCount === 0)) {
                if (liveDot) liveDot.className = 'payment-live-dot is-offline';
                if (liveText) liveText.textContent = `Payments paused · Updated ${nowStr}`;
                if (globalBanner && globalBannerText) {
                    globalBannerText.innerHTML = `<strong>Payments Temporarily Unavailable:</strong> ${escapeHtml(liveHealth.maintenance_msg || 'All payment methods are currently unavailable for the current order conditions.')}`;
                    globalBanner.classList.add('is-visible');
                }
            } else {
                if (liveDot) liveDot.className = availCount < totalCount ? 'payment-live-dot is-warning' : 'payment-live-dot';
                if (liveText) liveText.textContent = `Live · ${availCount} of ${totalCount} methods available · Updated ${nowStr}`;
                if (globalBanner) globalBanner.classList.remove('is-visible');
            }

            // Ensure currently selected method is still available; otherwise auto-switch
            const currentEval = getEvaluatedMethod(selectedMethod);
            if (currentEval && !currentEval.available) {
                const reasonMsg = currentEval.reason || `${selectedMethod.toUpperCase()} is currently unavailable.`;
                const preferredOrder = ['upi', 'qr', 'gpay', 'phonepe', 'paytm', 'bank_transfer', 'razorpay', 'cod'];
                let nextOpt = null;
                for (const pCode of preferredOrder) {
                    const cand = opts.find(o => o.dataset.method === pCode && !o.classList.contains('is-disabled'));
                    if (cand) {
                        nextOpt = cand;
                        break;
                    }
                }
                if (!nextOpt) {
                    nextOpt = opts.find(o => !o.classList.contains('is-disabled')) || null;
                }
                if (nextOpt) {
                    selectPayment(nextOpt.dataset.method, nextOpt);
                    showToast(`⚠️ ${reasonMsg} Switched to ${nextOpt.querySelector('.label')?.textContent || nextOpt.dataset.method}.`, 'warning', 4500);
                } else {
                    opts.forEach(o => o.classList.remove('selected'));
                    selectedPaymentName.textContent = 'No method available';
                    placeOrderBtn.disabled = true;
                    showToast(`⚠️ ${reasonMsg}`, 'error', 4500);
                }
            } else {
                if (unifiedItems.length > 0 && !(liveHealth && (liveHealth.maintenance_mode || availCount === 0))) {
                    placeOrderBtn.disabled = false;
                }
                renderPaymentDetail(selectedMethod);
            }
            updatePlaceOrderButtonText();
        }

        async function refreshPaymentMethods(trigger = 'auto') {
            const seq = ++paymentMethodsReqSeq;
            const refreshBtn = document.getElementById('refreshPaymentMethodsBtn');
            if (refreshBtn && trigger === 'manual') {
                refreshBtn.classList.add('is-spinning');
            }

            const params = new URLSearchParams({
                amount: getTotal().toFixed(2),
                currency: 'INR',
                pincode: (document.getElementById('pincode')?.value || '').trim(),
                service_type: 'grocery',
                shipping_state: 'standard',
                is_guest: KSR_IS_GUEST ? '1' : '0',
                only_available: '0',
            });

            const endpoints = [
                `/api/payment/methods.php?${params.toString()}`,
                `api/payment/methods.php?${params.toString()}`
            ];

            for (const ep of endpoints) {
                try {
                    const res = await fetch(ep, {
                        method: 'GET',
                        cache: 'no-store',
                        credentials: 'same-origin',
                        headers: { 'Accept': 'application/json' }
                    });
                    if (!res.ok) continue;
                    const data = await res.json();
                    if (seq !== paymentMethodsReqSeq) return;
                    if (data && data.success) {
                        applyLivePaymentMethodsUI(data);
                        break;
                    }
                } catch (_) {}
            }

            if (refreshBtn) {
                refreshBtn.classList.remove('is-spinning');
            }
        }

        function schedulePaymentMethodsRefresh(delayMs = 250) {
            clearTimeout(paymentMethodsDebounceTimer);
            paymentMethodsDebounceTimer = setTimeout(() => {
                refreshPaymentMethods('debounced');
            }, delayMs);
        }

        // ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
        //  MERCHANT UPI & SUGGESTIONS TOGGLE
        // ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
        function toggleMerchantUpiDisplay(forceOpen = null) {
            const panel = document.getElementById('merchantUpiPanel');
            const chevron = document.getElementById('merchantUpiChevron');
            const label = document.getElementById('merchantUpiToggleLabel');
            if (!panel) return;
            const willOpen = forceOpen !== null ? forceOpen : (panel.style.display === 'none' || panel.style.display === '');
            panel.style.display = willOpen ? 'block' : 'none';
            if (chevron) {
                chevron.className = willOpen ? 'fas fa-chevron-up' : 'fas fa-chevron-down';
            }
            if (label) {
                label.textContent = willOpen ? 'Hide Merchant UPI IDs' : 'Merchant UPI IDs (Click to show)';
            }
        }

        function toggleDesktopUpiQr() {
            const wrap = document.getElementById('desktopUpiQrWrap');
            const txt = document.getElementById('desktopQrToggleText');
            if (!wrap) return;
            const isHidden = wrap.style.display === 'none' || wrap.style.display === '';
            wrap.style.display = isHidden ? 'flex' : 'none';
            if (txt) {
                txt.textContent = isHidden ? 'Hide UPI QR Code' : 'Or click to Scan UPI QR Code with Phone';
            }
        }

        function toggleSuggestionBox() {
            const body = document.getElementById('suggestionBoxBody');
            const chevron = document.getElementById('suggestionChevron');
            if (!body) return;
            const isHidden = body.style.display === 'none' || body.style.display === '';
            body.style.display = isHidden ? 'block' : 'none';
            if (chevron) {
                chevron.style.transform = isHidden ? 'rotate(180deg)' : 'rotate(0deg)';
            }
        }

        function sendAdditionalSuggestionViaWhatsApp() {
            const input = document.getElementById('postOrderSuggestionInput');
            const val = input ? input.value.trim() : '';
            if (!val) {
                showToast('Please type your suggestion or item details.', 'warning');
                return;
            }
            const orderNo = (lastGeneratedOrder && lastGeneratedOrder.orderNo) ? lastGeneratedOrder.orderNo : 'KSR Order';
            const msg = `Hello KSR GURU JI,\nRegarding my Order *${orderNo}*, I would like to suggest/request additional items:\n\n${val}\n\nPlease check availability. Thank you!`;
            const waUrl = `https://wa.me/918088584421?text=${encodeURIComponent(msg)}`;
            window.open(waUrl, '_blank');
            showToast('Opening WhatsApp to send suggestions...', 'success');
        }

        function getUpiAppDeepLink(method, amount) {
            const amtStr = Number(amount).toFixed(2);
            const pa = (typeof APP_UPI_IDS !== 'undefined' && APP_UPI_IDS[method]) ? APP_UPI_IDS[method] : (typeof UPI_ID !== 'undefined' ? UPI_ID : '');
            if (!pa) {
                return '';
            }
            const pn = encodeURIComponent(typeof UPI_MERCHANT_NAME !== 'undefined' && UPI_MERCHANT_NAME ? UPI_MERCHANT_NAME : 'KSR GURU JI');
            const tn = encodeURIComponent('KSR Order Payment');
            const tr = encodeURIComponent('KSR' + Date.now().toString().slice(-8));
            const mc = '5411'; // Retail & Grocery
            const genericUpi = `upi://pay?pa=${encodeURIComponent(pa)}&pn=${pn}&am=${amtStr}&cu=INR&tn=${tn}&tr=${tr}`;
            const isAndroid = /Android/i.test(navigator.userAgent);
            const isIOS = /iPhone|iPad|iPod/i.test(navigator.userAgent);

            if (isAndroid) {
                if (method === 'gpay') {
                    return `intent://pay?pa=${pa}&pn=${pn}&am=${amtStr}&cu=INR&tn=${tn}&tr=${tr}#Intent;scheme=upi;package=com.google.android.apps.nbu.paisa.user;S.browser_fallback_url=${encodeURIComponent('https://play.google.com/store/apps/details?id=com.google.android.apps.nbu.paisa.user')};end`;
                }
                if (method === 'phonepe') {
                    return `intent://pay?pa=${pa}&pn=${pn}&am=${amtStr}&cu=INR&tn=${tn}&tr=${tr}#Intent;scheme=upi;package=com.phonepe.app;S.browser_fallback_url=${encodeURIComponent('https://play.google.com/store/apps/details?id=com.phonepe.app')};end`;
                }
                if (method === 'paytm') {
                    return `intent://pay?pa=${pa}&pn=${pn}&am=${amtStr}&cu=INR&tn=${tn}&tr=${tr}#Intent;scheme=upi;package=net.one97.paytm;S.browser_fallback_url=${encodeURIComponent('https://play.google.com/store/apps/details?id=net.one97.paytm')};end`;
                }
                if (method === 'bhim') {
                    return `intent://pay?pa=${pa}&pn=${pn}&am=${amtStr}&cu=INR&tn=${tn}&tr=${tr}#Intent;scheme=upi;package=in.org.npci.upiapp;S.browser_fallback_url=${encodeURIComponent('https://play.google.com/store/apps/details?id=in.org.npci.upiapp')};end`;
                }
                if (method === 'amazonpay') {
                    return `intent://pay?pa=${pa}&pn=${pn}&am=${amtStr}&cu=INR&tn=${tn}&tr=${tr}#Intent;scheme=upi;package=in.amazon.mShop.android.shopping;S.browser_fallback_url=${encodeURIComponent('https://play.google.com/store/apps/details?id=in.amazon.mShop.android.shopping')};end`;
                }
            } else if (isIOS) {
                if (method === 'gpay') {
                    return `gpay://upi/pay?pa=${pa}&pn=${pn}&am=${amtStr}&cu=INR&tn=${tn}&tr=${tr}`;
                }
                if (method === 'phonepe') {
                    return `phonepe://pay?pa=${pa}&pn=${pn}&am=${amtStr}&cu=INR&tn=${tn}&tr=${tr}`;
                }
                if (method === 'paytm') {
                    return `paytmmp://pay?pa=${pa}&pn=${pn}&am=${amtStr}&cu=INR&tn=${tn}&tr=${tr}`;
                }
                if (method === 'bhim') {
                    return `bhim://upi/pay?pa=${pa}&pn=${pn}&am=${amtStr}&cu=INR&tn=${tn}&tr=${tr}`;
                }
                if (method === 'amazonpay') {
                    return `amazonpay://upi/pay?pa=${pa}&pn=${pn}&am=${amtStr}&cu=INR&tn=${tn}&tr=${tr}`;
                }
            }
            return genericUpi;
        }

        // ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
        //  PAYMENT DETAIL PANEL (method-aware)
        // ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
        function renderPaymentDetail(method) {
            const total = getTotal();
            const liveEval = getEvaluatedMethod(method);
            let liveConditionHtml = '';
            if (liveEval) {
                if (!liveEval.available) {
                    liveConditionHtml = `
                        <div class="pm-detail-alert pm-detail-alert--error">
                            <i class="fas fa-ban" style="margin-top:2px;flex-shrink:0;"></i>
                            <div><strong>Unavailable:</strong> ${escapeHtml(liveEval.reason || liveEval.condition_message || 'This payment method is currently unavailable.')}</div>
                        </div>
                    `;
                } else if (liveEval.condition_message) {
                    const alertCls = liveEval.gateway_mode === 'test' ? 'pm-detail-alert--warning' : 'pm-detail-alert--info';
                    liveConditionHtml = `
                        <div class="pm-detail-alert ${alertCls}">
                            <i class="fas fa-info-circle" style="margin-top:2px;flex-shrink:0;"></i>
                            <div>${escapeHtml(liveEval.condition_message)}${liveEval.gateway_mode === 'test' ? ' <strong>(Test Mode)</strong>' : ''}</div>
                        </div>
                    `;
                }
            }

            // Shared Amount to Pay Card
            const amountStrip = `
                <div class="pd-amount" style="background: linear-gradient(135deg, #f0fdf4, #dcfce7); border: 1px solid #bbf7d0; border-radius: 12px; padding: 12px 16px; display: flex; align-items: center; justify-content: space-between; margin: 12px 0;">
                    <span class="pd-amount-label" style="font-weight: 700; color: #166534; font-size: 0.95rem;">Amount to pay</span>
                    <span class="pd-amount-value" style="font-weight: 800; color: #15803d; font-size: 1.35rem;">${formatINR(total)}</span>
                </div>
            `;

            const secureNote = `
                <div class="pd-secure" style="display: flex; align-items: center; justify-content: center; gap: 6px; font-size: 0.78rem; color: #64748b; margin-top: 10px;">
                    <i class="fas fa-lock" style="color: #10b981;"></i> Secure 256-bit encrypted checkout
                </div>
            `;

            // Collapsible Merchant UPI IDs (Hidden by default, shown on click)
            const merchantAccounts = MERCHANT_UPI_ACCOUNTS.length ? `
                <div style="margin: 12px 0 6px 0;">
                    <button type="button" id="merchantUpiToggle" onclick="toggleMerchantUpiDisplay()" style="width: 100%; display: flex; align-items: center; justify-content: space-between; background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 10px; padding: 10px 14px; font-size: 0.82rem; font-weight: 700; color: #334155; cursor: pointer; transition: all 0.2s;">
                        <span style="display: flex; align-items: center; gap: 8px;">
                            <i class="fas fa-at" style="color: #0f7b3a;"></i>
                            <span id="merchantUpiToggleLabel">Merchant UPI IDs (Click to show)</span>
                        </span>
                        <i class="fas fa-chevron-down" id="merchantUpiChevron" style="font-size: 0.75rem; color: #64748b;"></i>
                    </button>
                    <div id="merchantUpiPanel" style="display: none; padding: 12px; background: #f8fafc; border: 1px solid #e2e8f0; border-top: none; border-bottom-left-radius: 10px; border-bottom-right-radius: 10px;">
                        <strong style="font-size: 0.8rem; color: #475569; display: block; margin-bottom: 8px;">Verified Merchant UPI Accounts</strong>
                        <div style="display: grid; gap: 8px;">
                            ${MERCHANT_UPI_ACCOUNTS.map(acc => `
                                <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; background: #fff; padding: 7px 10px; border-radius: 8px; border: 1px solid #e2e8f0;">
                                    <div>
                                        <span style="font-size: 0.72rem; font-weight: 600; color: #0f7b3a; display: block;">${escapeHtml(acc.name)}</span>
                                        <span style="overflow-wrap: anywhere; font-weight: 700; font-size: 0.86rem; color: #0f172a;">${escapeHtml(acc.id)}</span>
                                    </div>
                                    <button type="button" onclick="navigator.clipboard.writeText('${escapeHtml(acc.id)}'); showToast('Copied ${escapeHtml(acc.id)}', 'success');" title="Copy UPI ID" style="display: inline-flex; align-items: center; gap: 4px; padding: 5px 10px; border: 1px solid #bae6fd; border-radius: 6px; background: #f0f9ff; color: #0369a1; font-weight: 700; font-size: 0.74rem; cursor: pointer; white-space: nowrap;">
                                        <i class="fas fa-copy" aria-hidden="true"></i> Copy
                                    </button>
                                </div>
                            `).join('')}
                        </div>
                        <div style="font-size: 0.75rem; line-height: 1.4; color: #64748b; margin-top: 8px;">
                            For direct account transfer or scan QR code. Complete this order in Razorpay Checkout for automated verification.
                        </div>
                    </div>
                </div>
            ` : '';

            if (method === 'cod') {
                detailTitle.innerHTML = `<i class="fas fa-hand-holding-usd" style="color: #f59e0b;"></i> Cash on Delivery`;
                detailContent.innerHTML = `
                    <div class="pd-panel">
                        <div class="pd-icon" style="color: #f59e0b;">
                            <i class="fas fa-hand-holding-usd"></i>
                        </div>
                        <p class="pd-blurb">Pay in cash at your doorstep when your order arrives. Please keep exact change ready.</p>
                        ${liveConditionHtml}
                        ${amountStrip}
                        <div class="cod-warning" style="margin-top: 8px; padding: 10px 14px; background: #fff8e6; border-left: 4px solid #f59e0b; border-radius: 8px; font-size: 0.82rem; color: #78350f;">
                            <i class="fas fa-truck" style="margin-right: 4px;"></i> <strong>Delivery within 45 minutes!</strong>
                            ${total > COD_LIMIT ? '<div style="color: #dc2626; font-weight: 700; margin-top: 4px;">⚠️ Order total exceeds COD limit of ' + formatINR(COD_LIMIT) + '. Please select UPI.</div>' : ''}
                        </div>
                        ${secureNote}
                    </div>
                `;
                detailPanel.classList.add('active');
                selectedPaymentName.textContent = 'Cash on Delivery';
                return;
            }

            if (method === 'bank_transfer') {
                detailTitle.innerHTML = `<i class="fas fa-university" style="color: #0284c7;"></i> Bank Transfer (NEFT / IMPS)`;
                const bankInfoBlock = BANK_DETAILS.configured ? `
                        <div style="background:#f8fafc; border:1.5px solid #bae6fd; border-radius:12px; padding:14px; margin:12px 0; text-align:left;">
                            <div style="font-weight:700; color:#0369a1; margin-bottom:10px; font-size:0.9rem; display:flex; align-items:center; gap:6px;">
                                <i class="fas fa-landmark" style="color:#0284c7;"></i> Verified Merchant Account Details
                            </div>
                            <div style="display:flex; justify-content:space-between; padding:7px 0; border-bottom:1px solid #e2e8f0; font-size:0.86rem;">
                                <span style="color:#64748b;">Account Holder</span>
                                <strong style="color:#0f172a;">${escapeHtml(BANK_DETAILS.accountName)}</strong>
                            </div>
                            <div style="display:flex; justify-content:space-between; padding:7px 0; border-bottom:1px solid #e2e8f0; font-size:0.86rem;">
                                <span style="color:#64748b;">Bank Name</span>
                                <strong style="color:#0f172a;">${escapeHtml(BANK_DETAILS.bankName)}</strong>
                            </div>
                            <div style="display:flex; justify-content:space-between; align-items:center; padding:7px 0; border-bottom:1px solid #e2e8f0; font-size:0.86rem;">
                                <span style="color:#64748b;">Account Number</span>
                                <div style="display:flex; align-items:center; gap:6px;">
                                    <strong style="color:#0f172a; font-family:monospace; font-size:0.95rem; letter-spacing:0.5px;">${escapeHtml(BANK_DETAILS.accountNumber)}</strong>
                                    <button type="button" onclick="navigator.clipboard.writeText('${escapeHtml(BANK_DETAILS.accountNumber)}'); showToast('Account number copied!', 'success');" style="padding:3px 8px; border:1px solid #bae6fd; background:#f0f9ff; color:#0284c7; border-radius:6px; font-size:0.75rem; cursor:pointer;"><i class="fas fa-copy"></i> Copy</button>
                                </div>
                            </div>
                            <div style="display:flex; justify-content:space-between; align-items:center; padding:7px 0; border-bottom:1px solid #e2e8f0; font-size:0.86rem;">
                                <span style="color:#64748b;">IFSC Code</span>
                                <div style="display:flex; align-items:center; gap:6px;">
                                    <strong style="color:#0f172a; font-family:monospace; font-size:0.95rem; letter-spacing:0.5px;">${escapeHtml(BANK_DETAILS.ifsc)}</strong>
                                    <button type="button" onclick="navigator.clipboard.writeText('${escapeHtml(BANK_DETAILS.ifsc)}'); showToast('IFSC copied!', 'success');" style="padding:3px 8px; border:1px solid #bae6fd; background:#f0f9ff; color:#0284c7; border-radius:6px; font-size:0.75rem; cursor:pointer;"><i class="fas fa-copy"></i> Copy</button>
                                </div>
                            </div>
                            <div style="display:flex; justify-content:space-between; padding:7px 0; font-size:0.86rem;">
                                <span style="color:#64748b;">Account Type</span>
                                <strong style="color:#0f172a;">${escapeHtml(BANK_DETAILS.accountType)}</strong>
                            </div>
                        </div>` : `
                        <div style="background:#fffbeb; border:1.5px solid #fde68a; border-radius:12px; padding:14px; margin:12px 0; text-align:left; font-size:0.86rem; color:#92400e;">
                            Merchant bank account details are currently being configured. Please choose UPI or Cash on Delivery, or contact support.
                        </div>`;
                detailContent.innerHTML = `
                    <div class="pd-panel">
                        <div class="pd-icon" style="color: #0284c7;">
                            <i class="fas fa-university"></i>
                        </div>
                        <p class="pd-blurb">Transfer directly to our verified merchant bank account via NEFT, IMPS, or NetBanking.</p>
                        ${liveConditionHtml}
                        ${amountStrip}
                        ${bankInfoBlock}

                        <div style="margin: 12px 0; text-align:left;">
                            <label for="bankUtrInput" style="display:block; font-size:0.82rem; font-weight:700; color:#334155; margin-bottom:6px;">
                                <i class="fas fa-receipt" style="color:#0284c7;"></i> Bank Transfer Reference / UTR Number:
                            </label>
                            <input type="text" id="bankUtrInput" placeholder="Enter bank UTR / transaction number" maxlength="30" style="width:100%; padding:10px 14px; border:1.5px solid #cbd5e1; border-radius:8px; font-size:0.88rem; box-sizing:border-box;">
                            <small style="color:#64748b; font-size:0.75rem; display:block; margin-top:4px;">Transfer exactly ${formatINR(total)} from your bank app, then paste the UTR number here.</small>
                        </div>
                        ${secureNote}
                    </div>
                `;
                detailPanel.classList.add('active');
                selectedPaymentName.textContent = 'Bank Transfer';
                return;
            }

            if (method === 'razorpay' || method === 'card' || method === 'netbanking') {
                const gwMeta = {
                    razorpay: {
                        icon: 'fas fa-bolt',
                        color: '#2563eb',
                        title: 'Razorpay Checkout',
                        blurb: 'Pay securely using UPI, Credit/Debit Cards, Netbanking, or Wallets via Razorpay.'
                    },
                    card: {
                        icon: 'fas fa-credit-card',
                        color: '#4f46e5',
                        title: 'Credit / Debit Card',
                        blurb: 'Visa, Mastercard, RuPay & Maestro cards processed securely via Razorpay.'
                    },
                    netbanking: {
                        icon: 'fas fa-university',
                        color: '#0284c7',
                        title: 'Netbanking',
                        blurb: 'Pay directly from 50+ Indian banks via Razorpay Netbanking.'
                    }
                }[method];

                const modeBadge = liveEval && liveEval.gateway_mode === 'test'
                    ? '<span style="display:inline-block;margin-left:6px;padding:2px 8px;border-radius:999px;background:#fef3c7;color:#92400e;font-size:0.72rem;font-weight:700;">Test / Sandbox Mode</span>'
                    : (liveEval && liveEval.gateway_mode === 'live'
                        ? '<span style="display:inline-block;margin-left:6px;padding:2px 8px;border-radius:999px;background:#dcfce7;color:#166534;font-size:0.72rem;font-weight:700;">Live Gateway</span>'
                        : '');

                detailTitle.innerHTML = `<i class="${gwMeta.icon}" style="color: ${gwMeta.color};"></i> ${gwMeta.title}`;
                detailContent.innerHTML = `
                    <div class="pd-panel">
                        <div class="pd-icon" style="color: ${gwMeta.color};">
                            <i class="${gwMeta.icon}"></i>
                        </div>
                        <h4 style="margin: 4px 0 6px 0; font-size: 1.05rem; font-weight: 700; color: #0f172a;">
                            ${gwMeta.title} ${modeBadge}
                        </h4>
                        <p class="pd-blurb">${gwMeta.blurb}</p>
                        ${liveConditionHtml}
                        ${amountStrip}
                        <div class="pm-detail-alert pm-detail-alert--info" style="margin-top:8px;">
                            <i class="fas fa-shield-alt" style="margin-top:2px;flex-shrink:0;"></i>
                            <div>Click <strong>Place Order</strong> below to open the secure Razorpay payment modal.</div>
                        </div>
                        ${secureNote}
                    </div>
                `;
                detailPanel.classList.add('active');
                selectedPaymentName.textContent = gwMeta.title;
                return;
            }

            // UPI Methods configuration
            const meta = {
                qr: {
                    icon: 'fas fa-qrcode',
                    color: '#10b981',
                    title: 'Scan QR Code',
                    appTitle: 'UPI QR Scanner',
                    blurb: 'Scan the official KSR Guru Ji QR Code below using Google Pay, PhonePe, Paytm, BHIM, or any UPI app.'
                },
                upi: {
                    icon: 'fas fa-at',
                    color: '#097969',
                    title: 'Pay by UPI',
                    appTitle: 'UPI ID / VPA',
                    blurb: 'Tap any UPI app below to pay directly, or choose your UPI app in Razorpay Checkout.'
                },
                gpay: {
                    icon: 'fab fa-google-pay',
                    color: '#4285f4',
                    title: 'Google Pay',
                    appTitle: 'Google Pay',
                    blurb: 'Pay securely using Google Pay. Tap below to launch Google Pay app or complete via Razorpay.'
                },
                phonepe: {
                    icon: 'fas fa-mobile-alt',
                    color: '#5f259f',
                    title: 'PhonePe',
                    appTitle: 'PhonePe',
                    blurb: 'Pay securely using PhonePe. Tap below to launch PhonePe app or complete via Razorpay.'
                },
                paytm: {
                    icon: 'fas fa-wallet',
                    color: '#00baf2',
                    title: 'Paytm',
                    appTitle: 'Paytm',
                    blurb: 'Pay securely using Paytm UPI or Wallet. Tap below to launch Paytm or complete via Razorpay.'
                },
                bhim: {
                    icon: 'fas fa-hand-holding-heart',
                    color: '#1a73e8',
                    title: 'BHIM UPI',
                    appTitle: 'BHIM UPI',
                    blurb: 'Pay securely using BHIM UPI. Tap below to launch BHIM app or complete via Razorpay.'
                },
                amazonpay: {
                    icon: 'fab fa-amazon',
                    color: '#ff9900',
                    title: 'Amazon Pay',
                    appTitle: 'Amazon Pay',
                    blurb: 'Pay securely using Amazon Pay UPI. Tap below to launch Amazon app or complete via Razorpay.'
                }
            };

            const info = meta[method] || meta.upi;
            const appDeepLink = getUpiAppDeepLink(method, total);
            const fallbackPayUri = UPI_ID ? `upi://pay?pa=${encodeURIComponent(UPI_ID)}&pn=${encodeURIComponent(UPI_MERCHANT_NAME || 'KSR GURU JI')}&am=${Number(total).toFixed(2)}&cu=INR` : '';
            const qrImageUrl = UPI_QR_IMAGE ? UPI_QR_IMAGE : (fallbackPayUri ? `https://api.qrserver.com/v1/create-qr-code/?size=180x180&data=${encodeURIComponent(fallbackPayUri)}` : '');
            const specificUpiId = APP_UPI_IDS[method] || '';

            // Individual UPI ID copy banner for specific methods
            let upiIdBannerHtml = '';
            if (specificUpiId && method !== 'upi' && method !== 'qr') {
                upiIdBannerHtml = `
                    <div style="margin: 10px 0; background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 10px; padding: 10px 14px; display: flex; align-items: center; justify-content: space-between; gap: 8px;">
                        <div>
                            <span style="font-size: 0.72rem; color: #166534; display: block; font-weight: 600;">${escapeHtml(info.appTitle)} UPI ID:</span>
                            <span style="font-weight: 800; font-size: 0.88rem; color: #0f172a; word-break: break-all;">${escapeHtml(specificUpiId)}</span>
                        </div>
                        <button type="button" onclick="navigator.clipboard.writeText('${escapeHtml(specificUpiId)}'); showToast('Copied ${escapeHtml(specificUpiId)}', 'success');" style="display: inline-flex; align-items: center; gap: 4px; padding: 6px 12px; border: 1px solid #86efac; border-radius: 6px; background: #ffffff; color: #15803d; font-weight: 700; font-size: 0.76rem; cursor: pointer; white-space: nowrap; box-shadow: 0 1px 3px rgba(0,0,0,0.06);">
                            <i class="fas fa-copy"></i> Copy
                        </button>
                    </div>
                `;
            }

            let appButtonHtml = '';
            if (!appDeepLink && !qrImageUrl) {
                appButtonHtml = `
                    <div style="margin: 12px 0; background:#fffbeb; border:1px solid #fde68a; border-radius:10px; padding:12px; font-size:0.84rem; color:#92400e;">
                        Direct merchant UPI is currently pending configuration. Please click <strong>Place Order</strong> to pay via Razorpay or select <strong>Cash on Delivery</strong>.
                    </div>
                `;
            } else if (method === 'upi') {
                const gpayLink = getUpiAppDeepLink('gpay', total);
                const phonepeLink = getUpiAppDeepLink('phonepe', total);
                const paytmLink = getUpiAppDeepLink('paytm', total);
                const bhimLink = getUpiAppDeepLink('bhim', total);
                const amazonpayLink = getUpiAppDeepLink('amazonpay', total);

                appButtonHtml = `
                    <div style="margin: 14px 0 10px 0;">
                        <div style="font-size: 0.8rem; font-weight: 700; color: #475569; margin-bottom: 8px; text-align: center;">
                            Tap any UPI app to open directly (Android / iOS):
                        </div>
                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: 8px;">
                            <a href="${gpayLink}" class="pay-intent-btn" style="display: flex; align-items: center; justify-content: center; gap: 7px; background: #4285f4; color: #fff; padding: 10px 12px; border-radius: 10px; font-weight: 700; text-decoration: none; font-size: 0.82rem; box-shadow: 0 2px 6px rgba(66,133,244,0.25); text-align: center;">
                                <i class="fab fa-google-pay" style="font-size: 1.1rem;"></i> Google Pay
                            </a>
                            <a href="${phonepeLink}" class="pay-intent-btn" style="display: flex; align-items: center; justify-content: center; gap: 7px; background: #5f259f; color: #fff; padding: 10px 12px; border-radius: 10px; font-weight: 700; text-decoration: none; font-size: 0.82rem; box-shadow: 0 2px 6px rgba(95,37,159,0.25); text-align: center;">
                                <i class="fas fa-mobile-alt"></i> PhonePe
                            </a>
                            <a href="${paytmLink}" class="pay-intent-btn" style="display: flex; align-items: center; justify-content: center; gap: 7px; background: #00baf2; color: #fff; padding: 10px 12px; border-radius: 10px; font-weight: 700; text-decoration: none; font-size: 0.82rem; box-shadow: 0 2px 6px rgba(0,186,242,0.25); text-align: center;">
                                <i class="fas fa-wallet"></i> Paytm
                            </a>
                            <a href="${bhimLink}" class="pay-intent-btn" style="display: flex; align-items: center; justify-content: center; gap: 7px; background: #1a73e8; color: #fff; padding: 10px 12px; border-radius: 10px; font-weight: 700; text-decoration: none; font-size: 0.82rem; box-shadow: 0 2px 6px rgba(26,115,232,0.25); text-align: center;">
                                <i class="fas fa-hand-holding-heart"></i> BHIM UPI
                            </a>
                            <a href="${amazonpayLink}" class="pay-intent-btn" style="display: flex; align-items: center; justify-content: center; gap: 7px; background: #ff9900; color: #fff; padding: 10px 12px; border-radius: 10px; font-weight: 700; text-decoration: none; font-size: 0.82rem; box-shadow: 0 2px 6px rgba(255,153,0,0.25); text-align: center;">
                                <i class="fab fa-amazon"></i> Amazon Pay
                            </a>
                        </div>
                        <div style="margin-top: 10px; text-align: center;">
                            <button type="button" onclick="toggleDesktopUpiQr()" style="background: #f8fafc; border: 1px dashed #94a3b8; border-radius: 20px; padding: 6px 14px; font-size: 0.74rem; font-weight: 600; color: #334155; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; transition: all 0.2s;">
                                <i class="fas fa-qrcode" style="color: #0f7b3a;"></i> <span id="desktopQrToggleText">Or click to Scan UPI QR Code with Phone</span>
                            </button>
                            <div id="desktopUpiQrWrap" style="display: none; margin-top: 10px; flex-direction: column; align-items: center;">
                                <div style="padding: 6px; background: #fff; border: 1.5px solid #0f7b3a; border-radius: 12px; box-shadow: 0 4px 12px rgba(15,123,58,0.12);">
                                    <img src="${qrImageUrl}" alt="Scan UPI QR" style="width: 150px; height: 150px; object-fit: contain; border-radius: 8px; display: block;" onerror="this.style.display='none';">
                                </div>
                                <div style="font-size: 0.74rem; color: #64748b; margin-top: 6px; font-weight: 600;">Scan with Google Pay, PhonePe, Paytm, or any UPI app</div>
                            </div>
                        </div>
                        <div style="font-size: 0.74rem; color: #64748b; text-align: center; margin-top: 8px;">
                            <i class="fas fa-shield-alt" style="color: #10b981;"></i> Tap app link on Android/iOS, or click Place Order for Razorpay checkout.
                        </div>
                    </div>
                `;
            } else if (method === 'qr') {
                appButtonHtml = `
                    <div style="display: flex; flex-direction: column; align-items: center; margin: 12px 0;">
                        <div style="padding: 8px; background: #fff; border: 2px solid #0f7b3a; border-radius: 16px; box-shadow: 0 4px 16px rgba(15,123,58,0.16);">
                            <img src="${qrImageUrl}" alt="Scan UPI QR Code" style="width: 180px; height: 180px; object-fit: contain; border-radius: 10px; display: block;" onerror="this.style.display='none';">
                        </div>
                        <div style="font-size: 0.85rem; font-weight: 700; color: #0f172a; margin-top: 8px;">
                            Scan &amp; Pay using any UPI App
                        </div>
                        <div style="font-size: 0.75rem; color: #64748b; text-align: center; margin-top: 2px;">
                            Google Pay · PhonePe · Paytm · BHIM · Amazon Pay
                        </div>
                        <div style="margin-top: 8px; font-size: 0.74rem; color: #0f7b3a; font-weight: 600; display: flex; align-items: center; gap: 4px;">
                            <i class="fas fa-check-circle"></i> Verified KSR GURU JI Merchant QR
                        </div>
                    </div>
                `;
            } else {
                appButtonHtml = `
                    <div style="margin: 12px 0 8px 0;">
                        ${upiIdBannerHtml}
                        <a href="${appDeepLink}" class="pay-intent-btn" style="display: flex; align-items: center; justify-content: center; gap: 10px; background: ${info.color}; color: #fff; padding: 12px 16px; border-radius: 12px; font-weight: 700; text-decoration: none; font-size: 0.95rem; box-shadow: 0 4px 10px rgba(0,0,0,0.12); transition: transform 0.2s; text-align: center;">
                            <i class="${info.icon}"></i> Open ${info.appTitle} App
                        </a>
                        <div style="font-size: 0.74rem; color: #64748b; text-align: center; margin-top: 6px;">
                            <i class="fas fa-shield-alt" style="color: #10b981;"></i> Click to launch app on Android/iOS, or click Place Order for Razorpay checkout.
                        </div>
                    </div>
                `;
            }

            // Direct UPI / UTR Submission Card definition
            const utrBoxHtml = `
                <div class="upi-utr-box" style="margin: 14px 0 2px 0; padding: 14px 16px; background: #f0fdf4; border: 1.5px dashed #22c55e; border-radius: 14px; text-align: left;">
                    <div style="font-weight: 700; font-size: 0.88rem; color: #166534; display: flex; align-items: center; justify-content: space-between; margin-bottom: 6px;">
                        <span><i class="fas fa-check-double" style="color: #16a34a; margin-right: 5px;"></i> Already paid via UPI / QR? Enter UTR below (0% fee)</span>
                        <span style="font-size: 0.68rem; background: #dcfce7; color: #15803d; font-weight: 700; padding: 2px 9px; border-radius: 12px; white-space:nowrap;">Direct UPI</span>
                    </div>
                    <p style="font-size: 0.76rem; color: #166534; margin: 0 0 8px 0; line-height: 1.5;">
                        Open your UPI app &rarr; go to <strong>Transaction History</strong> &rarr; find this payment &rarr; copy the
                        <strong>12-digit UTR / UPI Ref No.</strong> and paste it here:
                    </p>
                    <input type="text" id="upiUtrInput" maxlength="24"
                        placeholder="e.g. 412345678901 &mdash; find in app Transaction History"
                        style="width: 100%; box-sizing: border-box; padding: 9px 13px; border: 1.5px solid #86efac; border-radius: 9px; font-size: 0.88rem; font-weight: 700; font-family: monospace; letter-spacing: 0.5px; background: #fff; color: #0f172a;" />
                    <div style="font-size: 0.72rem; color: #64748b; margin-top: 7px; display:flex; align-items:flex-start; gap:5px;">
                        <i class="fas fa-info-circle" style="color:#22c55e; margin-top:1px; flex-shrink:0;"></i>
                        <span>Enter UTR to confirm your Direct UPI payment (0% fee). Our team will verify and approve your order.
                        If you <strong>haven't paid yet</strong>, leave this empty and click <strong>Place Order</strong> to pay via Razorpay.</span>
                    </div>
                </div>
            `;

            detailTitle.innerHTML = `<i class="${info.icon}" style="color:${info.color};"></i> ${escapeHtml(info.title)}`;
            detailContent.innerHTML = `
                <div class="pd-panel">
                    <div class="pd-icon" style="color:${info.color};">
                        <i class="${info.icon}"></i>
                    </div>
                    <h4 style="margin: 4px 0 6px 0; font-size: 1.05rem; font-weight: 700; color: #0f172a;">${escapeHtml(info.title)}</h4>
                    <p class="pd-blurb" style="margin: 0 0 10px 0; font-size: 0.85rem; color: #64748b;">${escapeHtml(info.blurb)}</p>
                    ${liveConditionHtml}
                    
                    <div class="pd-brands" style="display: flex; align-items: center; justify-content: center; gap: 14px; font-size: 1.4rem; color: #64748b; margin: 6px 0 12px 0;">
                        <i class="fab fa-google-pay" title="Google Pay" style="color: #4285f4;"></i>
                        <i class="fas fa-mobile-alt" title="PhonePe" style="color: #5f259f;"></i>
                        <i class="fas fa-wallet" title="Paytm" style="color: #00baf2;"></i>
                        <i class="fas fa-hand-holding-heart" title="BHIM UPI" style="color: #1a73e8;"></i>
                        <i class="fab fa-amazon" title="Amazon Pay" style="color: #ff9900;"></i>
                    </div>

                                        ${appButtonHtml}
                    ${utrBoxHtml}
                    ${amountStrip}
                    ${merchantAccounts}
                    ${secureNote}
                </div>
            `;
            detailPanel.classList.add('active');

            const nameMap = {
                upi: 'Pay by UPI',
                qr: 'Scan QR Code',
                gpay: 'Google Pay',
                phonepe: 'PhonePe',
                paytm: 'Paytm',
                bhim: 'BHIM UPI',
                amazonpay: 'Amazon Pay',
                cod: 'Cash on Delivery',
                bank_transfer: 'Bank Transfer (SBI)',
                razorpay: 'Razorpay Checkout',
                card: 'Credit / Debit Card',
                netbanking: 'Netbanking'
            };
            selectedPaymentName.textContent = nameMap[method] || method.toUpperCase();
        }

        function selectPayment(method, element) {
            const targetEl = element || document.querySelector(`#paymentGrid .payment-option[data-method="${method}"]`);
            if (targetEl && targetEl.classList.contains('is-disabled')) {
                const liveEval = getEvaluatedMethod(method);
                const msg = (liveEval && liveEval.reason) || 'This payment method is currently unavailable.';
                showToast(`⚠️ ${msg}`, 'warning', 4000);
                return;
            }
            getPaymentOptionElements().forEach(el => el.classList.remove('selected'));
            if (targetEl) {
                targetEl.classList.add('selected');
            }
            selectedMethod = method;
            renderPaymentDetail(method);
            updatePlaceOrderButtonText();
        }

        // ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
        //  DYNAMIC PLACE ORDER BUTTON TEXT
        // ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
        function updatePlaceOrderButtonText() {
            const btn = document.getElementById('placeOrderBtn');
            if (!btn) return;
            const utrField = document.getElementById('upiUtrInput');
            const hasUtr = utrField && utrField.value.trim().length >= 6;

            // Remove all state classes
            btn.classList.remove('btn-cod', 'btn-utr');

            if (selectedMethod === 'cod') {
                btn.innerHTML = '<i class="fas fa-truck"></i> Place Order (Cash on Delivery)';
                btn.classList.add('btn-cod');
            } else if (selectedMethod === 'razorpay' || selectedMethod === 'card' || selectedMethod === 'netbanking') {
                const labelMap = {
                    razorpay: 'Razorpay',
                    card: 'Card',
                    netbanking: 'Netbanking'
                };
                btn.innerHTML = `<i class="fas fa-lock"></i> Place Order &amp; Pay via ${labelMap[selectedMethod] || 'Online'}`;
            } else if (selectedMethod === 'bank_transfer') {
                btn.innerHTML = '<i class="fas fa-university"></i> Place Order (Bank Transfer)';
            } else if (hasUtr) {
                btn.innerHTML = '<i class="fas fa-check-double"></i> Confirm Order (Direct UPI UTR)';
                btn.classList.add('btn-utr');
            } else {
                btn.innerHTML = '<i class="fas fa-lock"></i> Place Order &amp; Pay via UPI';
            }
        }

        function payUPI(method) {
            selectPayment(method);
            const total = getTotal();
            const deepLink = getUpiAppDeepLink(method, total);
            window.location.href = deepLink;
        }

        // ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
        //  VALIDATION (with UTR ID)
        // ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
        function validateForm() {
            let isValid = true;
            const fields = [{
                    id: 'fullName',
                    errorId: 'fullNameError',
                    test: val => val.trim().length >= 2
                },
                {
                    id: 'mobile',
                    errorId: 'mobileError',
                    test: val => /^[6-9]\d{9}$/.test(val.trim())
                },
                {
                    id: 'address',
                    errorId: 'addressError',
                    test: val => val.trim().length >= 5
                },
                {
                    id: 'city',
                    errorId: 'cityError',
                    test: val => val.trim().length >= 2
                },
                {
                    id: 'pincode',
                    errorId: 'pincodeError',
                    test: val => /^\d{6}$/.test(val.trim())
                }
            ];

            fields.forEach(f => {
                const input = document.getElementById(f.id);
                const error = document.getElementById(f.errorId);
                const val = input.value;
                if (!f.test(val)) {
                    input.classList.add('error');
                    error.classList.add('show');
                    isValid = false;
                } else {
                    input.classList.remove('error');
                    error.classList.remove('show');
                }
            });
            return isValid;
        }

        // ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
        //  CLEAR ALL CARTS (client-side)
        // ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
        function clearAllCarts() {
            if (window.KSRCart && typeof window.KSRCart.clearLocalStores === 'function') {
                window.KSRCart.clearLocalStores();
            }
            for (let store of Object.values(STORES)) {
                localStorage.removeItem(store.key);
            }
            localStorage.removeItem('graincompactCart');
            localStorage.removeItem('ksrCart');
        }

        // ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
        //  GENERATE PDF INVOICE (same as original)
        // ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
        function generateInvoicePDF(orderData, orderNo, transactionId, paymentStatus) {
            const {
                jsPDF
            } = window.jspdf;
            const doc = new jsPDF('p', 'mm', 'a4');
            const pageWidth = 210;
            const pageHeight = 297;
            const margin = 16;
            let y = margin;

            // Brand Header with Company Logo
            let hasLogo = false;
            const logoImg = document.querySelector('.logo-image img') || document.querySelector('img[src*="company_logo"]');
            if (logoImg && logoImg.complete && logoImg.naturalWidth > 0) {
                try {
                    const canvas = document.createElement('canvas');
                    canvas.width = logoImg.naturalWidth;
                    canvas.height = logoImg.naturalHeight;
                    const ctx = canvas.getContext('2d');
                    ctx.drawImage(logoImg, 0, 0);
                    const imgData = canvas.toDataURL('image/jpeg', 0.9);
                    doc.addImage(imgData, 'JPEG', margin, y - 2, 20, 20);
                    hasLogo = true;
                } catch (e) {
                    console.warn('Could not add logo to PDF:', e);
                }
            }

            const headerLeft = hasLogo ? margin + 26 : margin;
            doc.setFontSize(20);
            doc.setTextColor(15, 123, 58);
            doc.setFont(undefined, 'bold');
            doc.text(COMPANY_NAME, headerLeft, y + 5);

            doc.setFontSize(9);
            doc.setTextColor(100, 116, 139);
            doc.setFont(undefined, 'normal');
            doc.text('Express 45-Minute Grocery & Daily Essentials Delivery', headerLeft, y + 11);
            doc.text(`Helpline: ${COMPANY_PHONE}  |  Web: www.ksrguruji.com`, headerLeft, y + 16);

            // Payment Status Stamp / Pill in Header Right
            const isPaid = (paymentStatus === 'PAID');
            const pillX = 145;
            const pillY = y - 1;
            const pillW = 49;
            const pillH = 16;

            if (isPaid) {
                doc.setFillColor(240, 253, 244);
                doc.setDrawColor(34, 197, 94);
                doc.roundedRect(pillX, pillY, pillW, pillH, 3, 3, 'FD');
                doc.setFontSize(10);
                doc.setFont(undefined, 'bold');
                doc.setTextColor(21, 128, 61);
                doc.text('PAID ONLINE', pillX + (pillW / 2), pillY + 6.5, {
                    align: 'center'
                });
                doc.setFontSize(7.5);
                doc.setFont(undefined, 'normal');
                doc.setTextColor(22, 101, 52);
                doc.text(transactionId ? `Txn: ${transactionId.slice(-12)}` : 'Verified Gateway', pillX + (pillW / 2), pillY + 12, {
                    align: 'center'
                });
            } else {
                doc.setFillColor(254, 243, 199);
                doc.setDrawColor(245, 158, 11);
                doc.roundedRect(pillX, pillY, pillW, pillH, 3, 3, 'FD');
                doc.setFontSize(10);
                doc.setFont(undefined, 'bold');
                doc.setTextColor(180, 83, 9);
                doc.text('CASH ON DELIVERY', pillX + (pillW / 2), pillY + 6.5, {
                    align: 'center'
                });
                doc.setFontSize(7.5);
                doc.setFont(undefined, 'normal');
                doc.setTextColor(146, 64, 14);
                doc.text(`Pay on Arrival: Rs. ${(orderData.total || 0).toFixed(2)}`, pillX + (pillW / 2), pillY + 12, {
                    align: 'center'
                });
            }

            y += 24;
            doc.setDrawColor(226, 232, 240);
            doc.setLineWidth(0.5);
            doc.line(margin, y, pageWidth - margin, y);
            y += 6;

            // Invoice Meta Box
            const dateStr = new Date().toLocaleDateString('en-IN', {
                day: '2-digit',
                month: 'short',
                year: 'numeric',
                hour: '2-digit',
                minute: '2-digit'
            });

            // Customer Info & Order Info Cards
            const boxW = (pageWidth - (margin * 2) - 6) / 2;
            doc.setFillColor(248, 250, 252);
            doc.setDrawColor(226, 232, 240);
            doc.roundedRect(margin, y, boxW, 30, 2, 2, 'FD');
            doc.roundedRect(margin + boxW + 6, y, boxW, 30, 2, 2, 'FD');

            // Left Box: Customer
            doc.setFontSize(9);
            doc.setFont(undefined, 'bold');
            doc.setTextColor(15, 123, 58);
            doc.text('DELIVERY TO', margin + 4, y + 6);
            doc.setFont(undefined, 'bold');
            doc.setFontSize(9.5);
            doc.setTextColor(15, 23, 42);
            doc.text(orderData.customer.name || 'Valued Customer', margin + 4, y + 12);
            doc.setFont(undefined, 'normal');
            doc.setFontSize(8.5);
            doc.setTextColor(71, 85, 105);
            doc.text(`Phone: ${orderData.customer.mobile || '—'}`, margin + 4, y + 17);
            const addr = `${orderData.customer.address}, ${orderData.customer.city} ${orderData.customer.pincode}`;
            const splitAddr = doc.splitTextToSize(addr, boxW - 8);
            doc.text(splitAddr.slice(0, 2), margin + 4, y + 22);

            // Right Box: Order Meta
            const rightBoxX = margin + boxW + 6;
            doc.setFontSize(9);
            doc.setFont(undefined, 'bold');
            doc.setTextColor(15, 123, 58);
            doc.text('INVOICE DETAILS', rightBoxX + 4, y + 6);
            doc.setFont(undefined, 'normal');
            doc.setFontSize(8.5);
            doc.setTextColor(71, 85, 105);
            doc.text(`Invoice No :`, rightBoxX + 4, y + 12);
            doc.setFont(undefined, 'bold');
            doc.setTextColor(15, 23, 42);
            doc.text(orderNo, rightBoxX + 26, y + 12);

            doc.setFont(undefined, 'normal');
            doc.setTextColor(71, 85, 105);
            doc.text(`Order Date :`, rightBoxX + 4, y + 17);
            doc.text(dateStr, rightBoxX + 26, y + 17);

            doc.text(`Payment    :`, rightBoxX + 4, y + 22);
            doc.text(orderData.paymentMethod.toUpperCase(), rightBoxX + 26, y + 22);

            doc.text(`Delivery   :`, rightBoxX + 4, y + 27);
            doc.setFont(undefined, 'bold');
            doc.setTextColor(21, 128, 61);
            doc.text('Express (within 45 mins)', rightBoxX + 26, y + 27);

            y += 36;

            // Items Table
            const tableRows = orderData.items.map((item, idx) => {
                let displayName = `${idx + 1}. ${item.name}`;
                if (item.variant) displayName += ` (${item.variant})`;
                if (item.description) displayName += ` - ${item.description}`;
                return [
                    displayName,
                    String(item.qty),
                    `Rs. ${item.price.toFixed(2)}`,
                    `Rs. ${(item.price * item.qty).toFixed(2)}`
                ];
            });

            doc.autoTable({
                startY: y,
                head: [
                    ['Item Description', 'Qty', 'Unit Price', 'Total']
                ],
                body: tableRows,
                theme: 'striped',
                headStyles: {
                    fillColor: [15, 123, 58],
                    textColor: [255, 255, 255],
                    fontSize: 9,
                    fontStyle: 'bold',
                    cellPadding: 3.5
                },
                bodyStyles: {
                    fontSize: 8.5,
                    textColor: [15, 23, 42],
                    cellPadding: 3
                },
                alternateRowStyles: {
                    fillColor: [248, 250, 252]
                },
                columnStyles: {
                    0: {
                        cellWidth: 105
                    },
                    1: {
                        halign: 'center',
                        cellWidth: 20
                    },
                    2: {
                        halign: 'right',
                        cellWidth: 25
                    },
                    3: {
                        halign: 'right',
                        cellWidth: 28
                    }
                },
                margin: {
                    left: margin,
                    right: margin
                }
            });

            let finalY = doc.lastAutoTable.finalY + 8;

            // Safe QR Code Canvas Extraction
            let qrCanvasData = null;
            const qrDomImg = document.querySelector('img[alt*="UPI QR"]');
            if (qrDomImg && qrDomImg.complete && qrDomImg.naturalWidth > 0) {
                try {
                    const qrC = document.createElement('canvas');
                    qrC.width = qrDomImg.naturalWidth;
                    qrC.height = qrDomImg.naturalHeight;
                    const qCtx = qrC.getContext('2d');
                    qCtx.drawImage(qrDomImg, 0, 0);
                    qrCanvasData = qrC.toDataURL('image/png');
                } catch (e) {

                    console.warn('Could not extract QR canvas for PDF:', e);
                }
            }

            // Left Block: Verification QR or Note
            if (qrCanvasData) {
                doc.setDrawColor(226, 232, 240);
                doc.setFillColor(255, 255, 255);
                doc.roundedRect(margin, finalY - 2, 28, 28, 2, 2, 'FD');
                doc.addImage(qrCanvasData, 'PNG', margin + 1.5, finalY - 0.5, 25, 25);
                doc.setFontSize(7.5);
                doc.setFont(undefined, 'bold');
                doc.setTextColor(15, 123, 58);
                doc.text('KSR Official QR', margin + 14, finalY + 29.5, {
                    align: 'center'
                });
            }

            // Totals on Right
            const totalsX = 132;
            const totalsValX = pageWidth - margin - 2;

            doc.setFontSize(9);
            doc.setFont(undefined, 'normal');
            doc.setTextColor(71, 85, 105);
            doc.text('Subtotal', totalsX, finalY + 2);
            doc.text(`Rs. ${orderData.subtotal.toFixed(2)}`, totalsValX, finalY + 2, {
                align: 'right'
            });

            doc.text('Express Delivery Fee', totalsX, finalY + 8);
            doc.text(`Rs. ${DELIVERY_CHARGE.toFixed(2)}`, totalsValX, finalY + 8, {
                align: 'right'
            });

            const pdfDiscount = Math.max(0, (orderData.subtotal + DELIVERY_CHARGE) - (orderData.total || (orderData.subtotal + DELIVERY_CHARGE)));
            if (pdfDiscount > 0.009) {
                doc.text('Coupon Discount', totalsX, finalY + 13);
                doc.text(`-Rs. ${pdfDiscount.toFixed(2)}`, totalsValX, finalY + 13, {
                    align: 'right'
                });
            }

            const divOffset = pdfDiscount > 0.009 ? 16 : 12;
            doc.setDrawColor(226, 232, 240);
            doc.line(totalsX, finalY + divOffset, pageWidth - margin, finalY + divOffset);

            doc.setFont(undefined, 'bold');
            doc.setFontSize(11);
            doc.setTextColor(15, 123, 58);
            doc.text('Grand Total', totalsX, finalY + divOffset + 6);
            doc.text(`Rs. ${(orderData.total ?? (orderData.subtotal + DELIVERY_CHARGE)).toFixed(2)}`, totalsValX, finalY + divOffset + 6, {
                align: 'right'
            });

            finalY += 34;

            // Price variation notice requested by user
            doc.setFillColor(254, 242, 242);
            doc.setDrawColor(254, 205, 211);
            doc.roundedRect(margin, finalY, pageWidth - (2 * margin), 10, 2, 2, 'FD');
            doc.setFontSize(8.5);
            doc.setTextColor(190, 18, 60);
            doc.setFont(undefined, 'bold');
            doc.text('⚠️ Note: Price will be change customer will be support.', margin + 4, finalY + 6.5);
            finalY += 16;

            // Footer
            doc.setFontSize(9);
            doc.setTextColor(15, 123, 58);
            doc.setFont(undefined, 'bold');
            doc.text('Thank You for Choosing ' + COMPANY_NAME + '!', pageWidth / 2, pageHeight - 12, {
                align: 'center'
            });
            doc.setFontSize(7.5);
            doc.setTextColor(100, 116, 139);
            doc.setFont(undefined, 'normal');
            doc.text(`WhatsApp: ${COMPANY_PHONE}  |  Support: support@ksrguru.com  |  Visit: www.ksrguruji.com`, pageWidth / 2, pageHeight - 7, {
                align: 'center'
            });

            const pdfBlob = doc.output('blob');
            const pdfUrl = URL.createObjectURL(pdfBlob);
            return {
                url: pdfUrl,
                blob: pdfBlob
            };
        }

        // ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
        //  PLACE ORDER – Sends data to backend via AJAX
        // ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
        async function placeOrder() {
            if (placeOrderInFlight) return;
            if (unifiedItems.length === 0) {
                showToast('Your cart is empty. Add items before checkout.', 'error');
                return;
            }
            if (!validateForm()) {
                showToast('Please fill in all required fields correctly.', 'error');
                return;
            }
            let total = getTotal();
            const selectedEval = getEvaluatedMethod(selectedMethod);
            if (selectedEval && !selectedEval.available) {
                showToast(selectedEval.reason || 'Selected payment method is currently unavailable. Please choose another method.', 'error', 5000);
                return;
            }
            if (selectedMethod === 'cod' && total > COD_LIMIT) {
                showToast(`Cash on Delivery available only for orders up to ${formatINR(COD_LIMIT)}. Your total is ${formatINR(total)}.`,
                    'error');
                return;
            }
            placeOrderInFlight = true;
            placeOrderBtn.disabled = true;
            const originalHTML = placeOrderBtn.innerHTML;
            placeOrderBtn.innerHTML = '<span class="spinner"></span> Placing Order...';

            // Build order data
            const orderNotesVal = document.getElementById('orderNotes').value.trim();
            const sugInput = document.getElementById('additionalSuggestionInput');
            const sugVal = sugInput ? sugInput.value.trim() : '';
            const combinedNotes = [orderNotesVal, sugVal ? `[Customer Item Request: ${sugVal}]` : ''].filter(Boolean).join(' | ');

            const orderData = {
                customer: {
                    name: document.getElementById('fullName').value.trim(),
                    mobile: document.getElementById('mobile').value.trim(),
                    email: '',
                    address: document.getElementById('address').value.trim(),
                    city: document.getElementById('city').value.trim(),
                    pincode: document.getElementById('pincode').value.trim(),
                },
                location: {
                    lat: userLocation.lat,
                    lng: userLocation.lng,
                    address: userLocation.address || ''
                },
                items: unifiedItems.map(i => ({
                    name: i.name,
                    price: i.price,
                    qty: i.quantity,
                    store: i.sourceKey === 'session' ? ((i.originalRef && i.originalRef.store) ? i.originalRef.store : i.storeName) : i.storeName,
                    id: i.id,
                    product_id: i.sourceKey === 'session' ? (i.originalRef.product_id || i.originalRef.id) : (i.productId || undefined),
                    variant: i.originalRef ? i.originalRef.variant || '' : '',
                    description: i.originalRef ? i.originalRef.description || '' : ''
                })),
                subtotal: subtotal,
                total: total,
                deliveryCharge: DELIVERY_CHARGE,
                paymentMethod: selectedMethod,
                delivery: {
                    notes: combinedNotes
                }
            };

            // Prepare POST data
            const formData = new FormData();
            formData.append('action', 'create_order');
            formData.append('csrf_token', KSR_CSRF_TOKEN);
            formData.append('idempotency_key', checkoutIdempotencyKey);
            if (appliedCoupon && appliedCoupon.code) {
                formData.append('coupon_code', appliedCoupon.code);
            }
            formData.append('name', orderData.customer.name);
            formData.append('email', orderData.customer.email);
            formData.append('phone', orderData.customer.mobile);
            formData.append('address', orderData.customer.address);
            formData.append('city', orderData.customer.city);
            formData.append('state', 'Karnataka'); // default, could add field
            formData.append('pincode', orderData.customer.pincode);
            formData.append('payment_method', orderData.paymentMethod);
            formData.append('notes', orderData.delivery.notes);
            formData.append('items', JSON.stringify(orderData.items));
            formData.append('subtotal', orderData.subtotal);
            formData.append('total', orderData.total);
            formData.append('delivery_charge', orderData.deliveryCharge);
            formData.append('transaction_id', '');
            const upiUtrField = document.getElementById('upiUtrInput');
            const bankUtrField = document.getElementById('bankUtrInput');
            const utrVal = (upiUtrField && upiUtrField.value.trim()) || (bankUtrField && bankUtrField.value.trim()) || '';
            if (utrVal) {
                formData.append('utr', utrVal);
            }

            try {
                const postRes = await postToCheckoutEndpoint(formData);
                if (!postRes.ok) {
                    const errMsg = postRes.error ? (postRes.error.message || String(postRes.error)) : 'Could not reach server.';
                    showToast('❌ Connection error: ' + errMsg + '. Please verify your connection and try again.', 'error', 8000);
                    placeOrderBtn.disabled = false;
                    placeOrderBtn.innerHTML = originalHTML;
                    placeOrderInFlight = false;
                    return;
                }

                const result = postRes.data;
                const checkoutEndpoint = postRes.endpoint;
                if (result.clear_cart === true) {
                    clearAllCarts();
                }

                if (result.success) {
                    const orderNo = result.order_number;
                    const orderId = result.order_id;

                    if (result.amount !== undefined) {
                        const authoritativeTotal = Number(result.amount) / 100;
                        if (Number.isFinite(authoritativeTotal)) {
                            total = authoritativeTotal;
                            orderData.total = authoritativeTotal;
                            grandTotalDisplay.textContent = formatINR(authoritativeTotal);
                            document.getElementById('orderAmount').value = authoritativeTotal.toFixed(2);
                            const paymentAmount = detailContent.querySelector('.pd-amount-value');
                            if (paymentAmount) paymentAmount.textContent = formatINR(authoritativeTotal);
                        }
                    }

                    if (result.redirect_url) {
                        clearAllCarts();
                        appliedCoupon = null;
                        checkoutIdempotencyKey = generateIdempotencyKey();
                        window.location.href = result.redirect_url;
                        return;
                    }

                    let transactionId = '';
                    let paymentStatus = '';

                    if (selectedMethod === 'cod') {
                        transactionId = result.transaction_id || ('COD' + Date.now().toString().slice(-8));
                        paymentStatus = 'COD_PENDING';
                    } else if (result.upi_direct) {
                        transactionId = result.utr || '';
                        paymentStatus = 'UPI_AWAITING_VERIFICATION';
                    } else if (result.bank_transfer) {
                        transactionId = result.utr || '';
                        paymentStatus = 'BANK_TRANSFER_AWAITING';
                    } else {
                        // ── Step 1: open the gateway and collect the response ──
                        try {
                            await initiateRazorpayCheckout(result, orderData);
                        } catch (paymentErr) {
                            showToast('⚠️ Payment failed or was cancelled: ' + paymentErr, 'warning', 5000);
                            placeOrderBtn.disabled = false;
                            placeOrderBtn.innerHTML = originalHTML;
                            return;
                        }

                        // ── Step 2: WAIT FOR SERVER CONFIRMATION ──
                        // The browser callback alone never marks an order
                        // paid. We poll api/payment_status.php until the
                        // server (or the webhook) confirms SUCCESS.
                        showPaymentStatusBox();
                        placeOrderBtn.innerHTML = '<span class="spinner"></span> Confirming payment...';

                        try {
                            const confirmed = await waitForPaymentConfirmation(orderId);
                            transactionId = (confirmed.payment && confirmed.payment.gateway_payment_id) ||
                                (confirmed.payment && confirmed.payment.transaction_id) ||
                                '';
                            paymentStatus = 'PAID';
                        } catch (confirmErr) {
                            showToast('⚠️ ' + confirmErr.message, 'error', 6000);
                            placeOrderBtn.disabled = false;
                            placeOrderBtn.innerHTML = originalHTML;
                            return;
                        }
                    }

                    // ── Store in localStorage for reference (display only) ──
                    let orders = JSON.parse(localStorage.getItem('ksrOrders')) || [];
                    orders.unshift({
                        id: orderNo,
                        ...orderData,
                        transactionId,
                        paymentStatus,
                        timestamp: new Date().toISOString()
                    });
                    localStorage.setItem('ksrOrders', JSON.stringify(orders));

                    // ── Generate the invoice document ──
                    // NOTE: this is a customer receipt. It is only produced
                    // after the SERVER confirmed the payment above, so an
                    // unpaid order can never receive a PAID invoice.
                    const pdfResult = generateInvoicePDF(orderData, orderNo, transactionId, paymentStatus);
                    lastGeneratedOrder = {
                        ...orderData,
                        orderNo,
                        transactionId,
                        paymentStatus,
                        pdfResult
                    };

                    // ── Upload PDF Invoice to Server ──
                    let pdfUploadUrl = '';
                    const invoiceFormData = new FormData();
                    invoiceFormData.append('action', 'upload_invoice');
                    invoiceFormData.append('csrf_token', KSR_CSRF_TOKEN);
                    invoiceFormData.append('order_number', orderNo);
                    invoiceFormData.append('pdf_file', pdfResult.blob, `Invoice_${orderNo}.pdf`);

                    try {
                        const uploadRes = await postToCheckoutEndpoint(invoiceFormData);
                        if (uploadRes.ok && uploadRes.data && uploadRes.data.success) {
                            pdfUploadUrl = uploadRes.data.pdf_url;
                            lastGeneratedOrder.pdfUrlOnServer = pdfUploadUrl;
                        }
                    } catch (uploadError) {
                        console.warn('Invoice upload notice:', uploadError);
                    }

                    if (!pdfUploadUrl) {
                        const protocol = window.location.protocol;
                        const host = window.location.host;
                        const path = window.location.pathname.replace('/checkout/checkout.php', '');
                        pdfUploadUrl = `${protocol}//${host}${path}/invoices/Invoice_${orderNo}.pdf`;
                    }

                    // ── Generate WhatsApp message for delivery boy with PDF URL ──
                    const waMessage = generateWhatsAppMessage(orderData, orderNo, pdfUploadUrl);
                    lastWhatsAppMessage = waMessage;

                    // Format Customer Mobile for WhatsApp
                    let rawPhone = orderData.customer.mobile.replace(/[^0-9]/g, '');
                    if (rawPhone.length === 10) {
                        rawPhone = '91' + rawPhone;
                    }

                    // Customer WhatsApp Template
                    const customerPayText = (paymentStatus === 'PAID') ? '✅ Online Paid' : ((paymentStatus === 'UPI_AWAITING_VERIFICATION') ? '⚡ Direct UPI (Awaiting Verification - UTR: ' + transactionId + ')' : ((paymentStatus === 'BANK_TRANSFER_AWAITING') ? '🏦 Bank Transfer (Awaiting Verification - UTR: ' + transactionId + ')' : '💵 Cash on Delivery'));
                    const itemListText = (orderData.items || []).map((it, i) => `  ${i+1}. ${it.name} × ${it.qty} — ₹${(parseFloat(it.price)*it.qty).toFixed(2)}`).join('\n');
                    const customerMsg = `Hello *${orderData.customer.name}*, thank you for ordering with *KSR GURU JI*! 🛍️✨\n\n` +
                        `Your order *#${orderNo}* has been successfully confirmed! 🎉\n\n` +
                        `🧾 *Order Summary:*\n${itemListText}\n\n` +
                        `💰 *Subtotal:* ${formatINR(orderData.subtotal || (total - 15))}\n` +
                        `🚚 *Delivery Charge:* ₹15.00\n` +
                        `💳 *Grand Total:* ${formatINR(total)}\n` +
                        `💳 *Payment:* ${customerPayText}\n` +
                        `⚡ *Delivery:* Within 45 minutes 🏍️\n` +
                        `📍 *Address:* ${orderData.customer.address}, ${orderData.customer.city}\n\n` +
                        `🚀 *Track:* ${window.location.origin}/delivery/tracking.php?ref=${orderNo}\n\n` +
                        `⚠️ Note: Prices may change; customer support available.\n\n` +
                        `Thank you for trusting KSR GURU JI! 🙏\n📞 Helpline: 8088584421 | 8762474406`;

                    // Set Customer Button href
                    waCustomerBtn.href = `https://wa.me/${rawPhone}?text=${encodeURIComponent(customerMsg)}`;

                    // ── Set delivery boy modal button hrefs ──
                    waPrimaryBtn.href = `https://wa.me/${WHATSAPP_NUMBERS[0]}?text=${encodeURIComponent(waMessage)}`;
                    waSecondaryBtn.href = `https://wa.me/${WHATSAPP_NUMBERS[1]}?text=${encodeURIComponent(waMessage)}`;

                    // ── Single safe window.open (forEach loops after await are blocked by browsers) ──
                    const waBlockedNote = document.getElementById('waPopupBlockedNote');
                    let primaryOpened = false;
                    try {
                        const primaryTab = window.open(`https://wa.me/${WHATSAPP_NUMBERS[0]}?text=${encodeURIComponent(waMessage)}`, '_blank');
                        primaryOpened = !!(primaryTab && !primaryTab.closed);
                    } catch (popErr) {
                        console.warn('WhatsApp popup blocked:', popErr);
                    }
                    if (!primaryOpened && waBlockedNote) {
                        waBlockedNote.style.display = 'block';
                    }
                    showToast(primaryOpened ?
                        '📱 WhatsApp opened — tap Backup button in popup if needed.' :
                        '📱 Popup blocked — tap the WhatsApp buttons in the success popup.',
                        'info', 5000);

                    // ── Clear client-side carts & rotate idempotency key ──
                    hideUnavailableBanner();
                    clearAllCarts();
                    appliedCoupon = null;
                    checkoutIdempotencyKey = generateIdempotencyKey();

                    // ── Update UI ──
                    unifiedItems = [];
                    subtotal = 0;
                    updateSummary();
                    renderPaymentDetail(selectedMethod);

                    // ── Show success modal ──
                    orderIdDisplay.textContent = orderNo;
                    const trackBtn = document.getElementById('modalTrackBtn');
                    if (trackBtn) {
                        trackBtn.href = `/delivery/tracking.php?ref=${orderNo}`;
                    }

                    // Sync pre-order suggestion to post-order modal box
                    const preSug = document.getElementById('additionalSuggestionInput');
                    const postSug = document.getElementById('postOrderSuggestionInput');
                    if (preSug && postSug && preSug.value.trim() && !postSug.value.trim()) {
                        postSug.value = preSug.value.trim();
                    }

                    successModal.classList.add('show');

                    showToast(`✅ Order ${orderNo} placed successfully!`, 'success', 3000);

                } else {
                    placeOrderInFlight = false;
                    // ── Per-item unavailability handling (inline, non-blocking) ──
                    // Keep customer on checkout.php with ALL available products intact
                    // and explicit Remove / Accept Updated Price or Qty actions.
                    if (result.error_type === 'unavailable_items' && Array.isArray(result.unavailable_items) && result.unavailable_items.length) {
                        renderUnavailableBanner(result.unavailable_items);
                        showToast('Some items need attention. Review the highlighted summary box to continue checkout.', 'error', 6000);
                    } else {
                        // Show errors
                        const errors = result.errors || ['Something went wrong.'];
                        showToast('❌ ' + errors.join(' '), 'error');
                    }
                }
            } catch (err) {
                const msg = err && err.message ? err.message : String(err);
                console.error('placeOrder error:', err);
                const displayMsg = (msg.includes('fetch') || msg.includes('Failed to fetch')) ?
                    'Connection issue detected. Please check your internet or retry.' :
                    msg;
                showToast('❌ ' + displayMsg, 'error', 7000);
            }

            placeOrderBtn.disabled = false;
            placeOrderBtn.innerHTML = originalHTML;
            placeOrderInFlight = false;
        }

        // ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
        //  INLINE UNAVAILABLE-ITEM RECONCILIATION UX
        // ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
        let pendingUnavailableItems = [];

        function hideUnavailableBanner() {
            pendingUnavailableItems = [];
            const banner = document.getElementById('checkoutUnavailableBanner');
            if (banner) {
                banner.style.display = 'none';
                banner.innerHTML = '';
            }
        }

        function reasonBadgeMeta(u) {
            const code = String((u && u.reason_code) || '').toLowerCase();
            if (code === 'price_changed') {
                return {
                    label: 'Price Updated',
                    bg: '#fef3c7',
                    fg: '#92400e',
                    border: '#fcd34d'
                };
            }
            if (code === 'quantity_exceeds_stock') {
                const availQty = Number(u.available_quantity);
                return availQty > 0 ?
                    {
                        label: `Only ${availQty} Left`,
                        bg: '#fef3c7',
                        fg: '#92400e',
                        border: '#fcd34d'
                    } :
                    {
                        label: 'Out of Stock',
                        bg: '#fee2e2',
                        fg: '#991b1b',
                        border: '#fca5a5'
                    };
            }
            if (code === 'out_of_stock') {
                return {
                    label: 'Out of Stock',
                    bg: '#fee2e2',
                    fg: '#991b1b',
                    border: '#fca5a5'
                };
            }
            if (code === 'disabled') {
                return {
                    label: 'Temporarily Disabled',
                    bg: '#fee2e2',
                    fg: '#991b1b',
                    border: '#fca5a5'
                };
            }
            if (code === 'not_listed') {
                return {
                    label: 'Not Listed',
                    bg: '#fee2e2',
                    fg: '#991b1b',
                    border: '#fca5a5'
                };
            }
            return {
                label: 'Needs Review',
                bg: '#ffedd5',
                fg: '#9a3412',
                border: '#fdba74'
            };
        }

        function findUnifiedItemIndexForUnavailable(u) {
            const uId = String((u && u.id) || '').trim();
            const uBase = String((u && u.clean_id) || uId.split(':')[0] || '').trim();
            const uNameClean = normalizeCartItemName(u && u.name);

            let idx = unifiedItems.findIndex(it => String(it.id || '').trim() === uId);
            if (idx !== -1) return idx;

            if (uBase !== '') {
                idx = unifiedItems.findIndex(it => {
                    const itBase = String(it.id || '').split(':')[0].trim();
                    if (itBase !== uBase) return false;
                    return !uNameClean || normalizeCartItemName(it.name) === uNameClean;
                });
                if (idx !== -1) return idx;
            }

            if (uNameClean !== '') {
                idx = unifiedItems.findIndex(it => normalizeCartItemName(it.name) === uNameClean);
            }
            return idx;
        }

        function renderUnavailableBanner(unavailableList) {
            const banner = document.getElementById('checkoutUnavailableBanner');
            if (!banner) return;
            pendingUnavailableItems = Array.isArray(unavailableList) ? unavailableList.slice() : [];
            if (pendingUnavailableItems.length === 0) {
                hideUnavailableBanner();
                return;
            }

            const rowsHtml = pendingUnavailableItems.map((u, idx) => {
                const meta = reasonBadgeMeta(u);
                const code = String(u.reason_code || '').toLowerCase();
                const newPrice = Number(u.new_price);
                const availQty = Number(u.available_quantity);

                let actionBtns = '';
                if (code === 'price_changed' && Number.isFinite(newPrice) && newPrice > 0) {
                    actionBtns += `<button type="button" data-unavail-action="accept_price" data-unavail-idx="${idx}" style="padding:5px 10px;border-radius:8px;border:none;background:#0f7b3a;color:#fff;font-size:0.74rem;font-weight:700;cursor:pointer;">Accept ₹${newPrice.toFixed(2)}</button>`;
                } else if (code === 'quantity_exceeds_stock' && Number.isFinite(availQty) && availQty > 0) {
                    actionBtns += `<button type="button" data-unavail-action="accept_qty" data-unavail-idx="${idx}" style="padding:5px 10px;border-radius:8px;border:none;background:#d97706;color:#fff;font-size:0.74rem;font-weight:700;cursor:pointer;">Use Available (${availQty})</button>`;
                }
                actionBtns += `<button type="button" data-unavail-action="remove" data-unavail-idx="${idx}" style="padding:5px 10px;border-radius:8px;border:1px solid #fca5a5;background:#fff;color:#b91c1c;font-size:0.74rem;font-weight:700;cursor:pointer;">Remove</button>`;

                return `
                    <div style="background:#fff;border:1px solid #fed7aa;border-radius:10px;padding:9px 11px;margin-top:8px;">
                        <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;">
                            <strong style="font-size:0.84rem;color:#1e293b;">${escapeHtml(u.name || 'Item')} × ${parseInt(u.qty, 10) || 1}</strong>
                            <span style="font-size:0.7rem;font-weight:700;padding:2px 8px;border-radius:999px;background:${meta.bg};color:${meta.fg};border:1px solid ${meta.border};">${escapeHtml(meta.label)}</span>
                        </div>
                        <div style="font-size:0.77rem;color:#64748b;margin-top:4px;line-height:1.4;">${escapeHtml(u.reason || 'Please update or remove this item.')}</div>
                        <div style="display:flex;gap:6px;flex-wrap:wrap;margin-top:8px;">${actionBtns}</div>
                    </div>
                `;
            }).join('');

            const fixAllHtml = pendingUnavailableItems.length > 1 ?
                `<button type="button" data-unavail-action="fix_all" style="margin-top:10px;width:100%;padding:8px 12px;border-radius:9px;border:none;background:#c2410c;color:#fff;font-size:0.78rem;font-weight:700;cursor:pointer;">Accept Available Updates &amp; Remove Unavailable</button>` :
                '';

            banner.innerHTML = `
                <div style="display:flex;align-items:flex-start;gap:8px;">
                    <i class="fas fa-exclamation-triangle" style="color:#ea580c;margin-top:2px;flex-shrink:0;"></i>
                    <div style="flex:1;min-width:0;">
                        <div style="font-weight:800;font-size:0.85rem;color:#9a3412;">Action needed for ${pendingUnavailableItems.length} item${pendingUnavailableItems.length > 1 ? 's' : ''}</div>
                        <div style="font-size:0.76rem;color:#7c2d12;margin-top:2px;">Your other available items are intact. Update or remove affected items below to finish checkout.</div>
                    </div>
                </div>
                ${rowsHtml}
                ${fixAllHtml}
            `;
            banner.style.display = 'block';
            try {
                banner.scrollIntoView({
                    behavior: 'smooth',
                    block: 'nearest'
                });
            } catch (_) {}
        }

        function mutateLocalStoreEntry(sourceKey, targetItem, mode, nextVal) {
            if (!sourceKey || sourceKey === 'session') return;
            try {
                const raw = localStorage.getItem(sourceKey);
                if (!raw) return;
                const parsed = JSON.parse(raw);
                if (!Array.isArray(parsed)) return;
                const tId = String((targetItem && targetItem.id) || '').trim();
                const tClean = normalizeCartItemName(targetItem && targetItem.name);
                const nextArr = parsed.flatMap(entry => {
                    if (!entry || typeof entry !== 'object') return [];
                    const eId = String(entry.id ?? entry.productId ?? entry.variantId ?? '').trim();
                    const eClean = normalizeCartItemName(entry.name || entry.name_en || entry.displayName || entry.nameEn);
                    const isMatch = (tId !== '' && eId === tId) || (tClean !== '' && eClean !== '' && eClean === tClean);
                    if (!isMatch) return [entry];
                    if (mode === 'remove') return [];
                    if (mode === 'accept_price') {
                        entry.price = nextVal;
                        if ('unitPrice' in entry) entry.unitPrice = nextVal;
                        if ('variantPrice' in entry) entry.variantPrice = nextVal;
                        return [entry];
                    }
                    if (mode === 'accept_qty') {
                        entry.quantity = nextVal;
                        entry.qty = nextVal;
                        return [entry];
                    }
                    return [entry];
                });
                if (nextArr.length === 0) {
                    localStorage.removeItem(sourceKey);
                } else {
                    localStorage.setItem(sourceKey, JSON.stringify(nextArr));
                }
            } catch (e) {
                console.warn('mutateLocalStoreEntry warning:', e);
            }
        }

        async function applyUnavailableResolutions(indicesToResolve, forcedMode = null) {
            const removeIds = [];
            const quantityUpdates = [];
            const priceUpdates = [];
            const resolvedSet = new Set();

            indicesToResolve.forEach(idx => {
                const u = pendingUnavailableItems[idx];
                if (!u) return;
                const code = String(u.reason_code || '').toLowerCase();
                let mode = forcedMode;
                if (!mode) {
                    if (code === 'price_changed' && Number.isFinite(Number(u.new_price)) && Number(u.new_price) > 0) {
                        mode = 'accept_price';
                    } else if (code === 'quantity_exceeds_stock' && Number(u.available_quantity) > 0) {
                        mode = 'accept_qty';
                    } else {
                        mode = 'remove';
                    }
                }

                const matchIdx = findUnifiedItemIndexForUnavailable(u);
                if (matchIdx !== -1) {
                    const item = unifiedItems[matchIdx];
                    const sessionKey = (item.originalRef && (item.originalRef.id || item.originalRef.product_id)) ?
                        String(item.originalRef.id || item.originalRef.product_id) :
                        String(item.id);

                    if (mode === 'accept_price') {
                        const np = Number(u.new_price);
                        if (Number.isFinite(np) && np > 0) {
                            item.price = np;
                            if (item.originalRef) item.originalRef.price = np;
                            if (item.sourceKey === 'session') {
                                priceUpdates.push({
                                    id: sessionKey,
                                    price: np
                                });
                            } else {
                                mutateLocalStoreEntry(item.sourceKey, item, 'accept_price', np);
                            }
                        }
                    } else if (mode === 'accept_qty') {
                        const nq = parseInt(u.available_quantity, 10);
                        if (Number.isFinite(nq) && nq > 0) {
                            item.quantity = nq;
                            if (item.originalRef) {
                                item.originalRef.qty = nq;
                                item.originalRef.quantity = nq;
                            }
                            if (item.sourceKey === 'session') {
                                quantityUpdates.push({
                                    id: sessionKey,
                                    qty: nq
                                });
                            } else {
                                mutateLocalStoreEntry(item.sourceKey, item, 'accept_qty', nq);
                            }
                        }
                    } else {
                        unifiedItems.splice(matchIdx, 1);
                        if (window.KSRCart && typeof window.KSRCart.pruneLocalStores === 'function') {
                            window.KSRCart.pruneLocalStores(item.id, item.name);
                        }
                        mutateLocalStoreEntry(item.sourceKey, item, 'remove', 0);
                        if (item.sourceKey === 'session') {
                            removeIds.push(sessionKey);
                            const sIdx = sessionCartItems.findIndex(s => String(s.id || s.product_id) === sessionKey);
                            if (sIdx !== -1) sessionCartItems.splice(sIdx, 1);
                        }
                    }
                } else if (mode === 'remove') {
                    if (window.KSRCart && typeof window.KSRCart.pruneLocalStores === 'function') {
                        window.KSRCart.pruneLocalStores(u.id, u.name);
                    }
                    removeIds.push(String(u.id));
                }

                resolvedSet.add(idx);
            });

            pendingUnavailableItems = pendingUnavailableItems.filter((_, idx) => !resolvedSet.has(idx));
            renderUnavailableBanner(pendingUnavailableItems);

            subtotal = unifiedItems.reduce((sum, i) => sum + (i.price * i.quantity), 0);
            checkoutIdempotencyKey = generateIdempotencyKey();
            updateSummary();
            renderPaymentDetail(selectedMethod);

            if (removeIds.length || quantityUpdates.length || priceUpdates.length) {
                const updateForm = new FormData();
                updateForm.append('action', 'reconcile_unavailable');
                updateForm.append('csrf_token', KSR_CSRF_TOKEN);
                updateForm.append('remove_ids', JSON.stringify([...new Set(removeIds)]));
                updateForm.append('quantity_updates', JSON.stringify(quantityUpdates));
                updateForm.append('price_updates', JSON.stringify(priceUpdates));
                try {
                    const recRes = await postToCheckoutEndpoint(updateForm);
                    if (recRes.ok && recRes.data && recRes.data.success && window.KSRCart && typeof window.KSRCart.syncBadges === 'function') {
                        window.KSRCart.syncBadges(recRes.data.cartCount, recRes.data.cart);
                    }
                } catch (reconcileError) {
                    console.warn('Cart reconciliation request failed:', reconcileError);
                }
            }

            showToast(
                pendingUnavailableItems.length === 0 ?
                '✅ Cart updated! You can place your order now.' :
                'Cart item updated.',
                'success',
                3000
            );
        }

        const unavailableBannerEl = document.getElementById('checkoutUnavailableBanner');
        if (unavailableBannerEl && !unavailableBannerEl._hasActionHandler) {
            unavailableBannerEl._hasActionHandler = true;
            unavailableBannerEl.addEventListener('click', function(e) {
                const btn = e.target.closest('button[data-unavail-action]');
                if (!btn) return;
                const action = btn.getAttribute('data-unavail-action');
                if (action === 'fix_all') {
                    applyUnavailableResolutions(pendingUnavailableItems.map((_, idx) => idx), null);
                    return;
                }
                const idx = parseInt(btn.getAttribute('data-unavail-idx') || '-1', 10);
                if (idx >= 0 && idx < pendingUnavailableItems.length) {
                    applyUnavailableResolutions([idx], action);
                }
            });
        }

        // ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
        //  COPY ORDER & INVOICE TO CLIPBOARD
        // ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
        function copyOrderDetailsFromModal() {
            if (!lastGeneratedOrder) {
                showToast('⚠️ No order data available to copy.', 'warning');
                return;
            }
            const o = lastGeneratedOrder;
            const items = (o.items || []).map(it => {
                let line = `• ${it.name} x${it.qty} — Rs. ${(it.price * it.qty).toFixed(2)}`;
                if (it.variant) line += ` (${it.variant})`;
                return line;
            }).join('\n');
            const dateStr = new Date().toLocaleString('en-IN');
            const text = [
                '🧾 KSR GURU JI — ORDER INVOICE',
                '─────────────────────────────',
                `Order No   : ${o.orderNo || '—'}`,
                `Date/Time  : ${dateStr}`,
                '',
                '👤 Customer Details:',
                `Name    : ${o.customer ? o.customer.name : '—'}`,
                `Phone   : ${o.customer ? o.customer.mobile : '—'}`,
                `Address : ${o.customer ? o.customer.address + ', ' + o.customer.city + ' - ' + o.customer.pincode : '—'}`,
                '',
                '🛒 Order Items:',
                items,
                '',
                '─────────────────────────────',
                `Subtotal       : Rs. ${(o.subtotal || 0).toFixed(2)}`,
                `Delivery Charge: Rs. ${(o.deliveryCharge || 0).toFixed(2)}`,
                `Grand Total    : Rs. ${(o.total || 0).toFixed(2)}`,
                '',
                `Payment Method : ${(o.paymentMethod || '').toUpperCase()}`,
                `Txn ID         : ${o.transactionId || 'N/A'}`,
                `Payment Status : ${o.paymentStatus || 'N/A'}`,
                '',
                '─────────────────────────────',
                '⚠️ Note: Price will be change customer will be support.',
                '',
                'Thank you for shopping with KSR GURU JI! 🛍️',
                'WhatsApp: 8088584421 | Website: www.ksrguruji.com'
            ].join('\n');

            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text).then(() => {
                    showToast('✅ Order & Invoice details copied to clipboard!', 'success', 3000);
                }).catch(() => {
                    _fallbackCopy(text);
                });
            } else {
                _fallbackCopy(text);
            }
        }

        function _fallbackCopy(text) {
            const ta = document.createElement('textarea');
            ta.value = text;
            ta.style.cssText = 'position:fixed;top:-999px;left:-999px;opacity:0;';
            document.body.appendChild(ta);
            ta.select();
            try {
                document.execCommand('copy');
                showToast('✅ Copied! (clipboard fallback)', 'success', 3000);
            } catch (e) {
                showToast('⚠️ Could not copy — please copy manually.', 'warning', 4000);
            }
            document.body.removeChild(ta);
        }

        // ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
        //  REAL-TIME PAYMENT STATUS UI
        //  The server is the source of truth. The browser callback only
        //  accelerates the UX; confirmation is always re-read from
        //  api/payment_status.php.
        // ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
        function showPaymentStatusBox() {
            const box = document.getElementById('paymentStatusBox');
            if (box) {
                box.style.display = 'block';
            }
        }

        function hidePaymentStatusBox() {
            const box = document.getElementById('paymentStatusBox');
            if (box) {
                box.style.display = 'none';
            }
        }

        function updatePaymentStatusUI(data) {
            showPaymentStatusBox();

            const status = String(
                (data && data.payment && data.payment.status) || 'pending'
            ).toLowerCase();

            const icon = document.getElementById('paymentStatusIcon');
            const title = document.getElementById('paymentStatusTitle');
            const message = document.getElementById('paymentStatusMessage');
            const progress = document.getElementById('paymentProgress');
            const transaction = document.getElementById('paymentTransaction');
            const actions = document.getElementById('paymentStatusActions');

            const config = {
                initiated: {
                    icon: '🟡',
                    title: 'Payment Started',
                    message: 'Preparing secure payment...',
                    progress: '20%'
                },
                pending: {
                    icon: '⏳',
                    title: 'Payment Pending',
                    message: 'Waiting for payment confirmation...',
                    progress: '45%'
                },
                upi_awaiting: {
                    icon: '⏳',
                    title: 'Awaiting UPI Confirmation',
                    message: 'Checking UPI payment status with server...',
                    progress: '55%'
                },
                upi_pending_verification: {
                    icon: '🔍',
                    title: 'Verifying UPI Reference',
                    message: 'Your UPI payment is pending verification...',
                    progress: '65%'
                },
                processing: {
                    icon: '🔄',
                    title: 'Verifying Payment',
                    message: 'Your payment is being verified securely...',
                    progress: '70%'
                },
                success: {
                    icon: '✅',
                    title: 'Payment Confirmed',
                    message: 'Payment received successfully.',
                    progress: '100%'
                },
                failed: {
                    icon: '❌',
                    title: 'Payment Failed',
                    message: 'Payment was not completed.',
                    progress: '100%'
                },
                cancelled: {
                    icon: '🚫',
                    title: 'Payment Cancelled',
                    message: 'The payment was cancelled.',
                    progress: '100%'
                },
                expired: {
                    icon: '⌛',
                    title: 'Payment Expired',
                    message: 'The payment session has expired.',
                    progress: '100%'
                },
                refund_pending: {
                    icon: '↩️',
                    title: 'Refund Processing',
                    message: 'Your refund is being processed.',
                    progress: '80%'
                },
                refunded: {
                    icon: '💸',
                    title: 'Refund Completed',
                    message: 'Your payment has been refunded.',
                    progress: '100%'
                },
                cod_pending: {
                    icon: '💵',
                    title: 'Cash on Delivery',
                    message: 'Cash will be collected when your order arrives.',
                    progress: '60%'
                },
                cod_collected: {
                    icon: '✅',
                    title: 'Cash Collected',
                    message: 'Payment collected. Thank you!',
                    progress: '100%'
                }
            };

            const current = config[status] || config.pending;

            if (icon) icon.textContent = current.icon;
            if (title) title.textContent = current.title;
            if (message) message.textContent = data.message || current.message;
            if (progress) progress.style.width = current.progress;

            if (transaction) {
                transaction.textContent = (data.payment && data.payment.gateway_payment_id) ?
                    `Payment ID: ${data.payment.gateway_payment_id}` :
                    '';
            }

            if (actions) {
                if (status === 'success' || status === 'cod_pending' || status === 'cod_collected') {
                    const orderNumber = (data.order && data.order.number) || '';
                    actions.innerHTML = orderNumber ?
                        `<a href="../payment/status.php?order=${encodeURIComponent(orderNumber)}" target="_blank"
                               style="display:inline-flex;align-items:center;gap:6px;text-decoration:none;font-weight:600;font-size:0.85rem;color:#2563eb;">
                               <i class="fas fa-receipt"></i> View payment receipt
                           </a>` :
                        '';
                } else {
                    actions.innerHTML = '';
                }
            }
        }

        /**
         * Poll the server until the payment reaches a terminal state.
         * This is what makes the checkout safe: we do NOT trust the
         * browser's Razorpay handler response on its own.
         */
        let activeStatusOrderId = null;
        let forceStatusCheckNow = false;

        async function fetchOrderPaymentStatusOnce(orderId) {
            const statusEndpoints = [
                `/api/payment_status.php?order_id=${encodeURIComponent(orderId)}`,
                `/payment_status.php?order_id=${encodeURIComponent(orderId)}`,
                `api/payment_status.php?order_id=${encodeURIComponent(orderId)}`
            ];
            let response = null;
            for (const ep of statusEndpoints) {
                try {
                    const r = await fetch(ep, {
                        method: 'GET',
                        cache: 'no-store',
                        credentials: 'same-origin'
                    });
                    if (r.ok) {
                        response = r;
                        break;
                    }
                } catch (_) {}
            }
            if (!response) {
                throw new Error('Payment status endpoint is unreachable.');
            }
            const data = await response.json();
            if (!data.success) {
                throw new Error(data.error || 'Unable to check payment status.');
            }
            return data;
        }

        async function waitForPaymentConfirmation(orderId) {
            const maxAttempts = 60; // ~2 minutes at 2s intervals
            activeStatusOrderId = orderId;

            const actionsEl = document.getElementById('paymentStatusActions');
            if (actionsEl) {
                actionsEl.innerHTML = `<button type="button" id="manualCheckStatusBtn" style="padding:7px 14px;border-radius:20px;border:1px solid #cbd5e1;background:#fff;color:#0f7b3a;font-size:0.8rem;font-weight:700;cursor:pointer;"><i class="fas fa-sync-alt"></i> Check Status Now</button>`;
                const chkBtn = document.getElementById('manualCheckStatusBtn');
                if (chkBtn) {
                    chkBtn.addEventListener('click', () => {
                        forceStatusCheckNow = true;
                    });
                }
            }

            for (let attempt = 0; attempt < maxAttempts; attempt++) {
                // Pause background polling while tab is hidden unless user requested immediate check
                while (document.visibilityState === 'hidden' && !forceStatusCheckNow) {
                    await new Promise(resolve => setTimeout(resolve, 1000));
                }
                forceStatusCheckNow = false;

                try {
                    const data = await fetchOrderPaymentStatusOnce(orderId);
                    updatePaymentStatusUI(data);

                    const status = String((data.payment && data.payment.status) || '').toLowerCase();

                    if (status === 'success') {
                        activeStatusOrderId = null;
                        return data;
                    }

                    if (status === 'failed' || status === 'cancelled' || status === 'expired') {
                        activeStatusOrderId = null;
                        throw new Error(data.message || 'Payment was not successful.');
                    }

                    // A sibling COD/anomalous state should end the wait too.
                    if (status === 'cod_pending' || status === 'cod_collected') {
                        activeStatusOrderId = null;
                        return data;
                    }

                } catch (error) {
                    if (attempt === maxAttempts - 1) {
                        activeStatusOrderId = null;
                        throw error;
                    }
                }

                await new Promise(resolve => setTimeout(resolve, 2000));
            }

            activeStatusOrderId = null;
            throw new Error('Payment confirmation is taking longer than expected.');
        }

        // ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
        //  RAZORPAY INTEGRATION & SIMULATOR
        // ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
        // Server tells us whether production mode is active. In production
        // the simulated payment path is refused client-side as well as
        // server-side (RazorpayHelper::simulationAllowed() fails closed).
        const KSR_PRODUCTION = <?php echo RazorpayHelper::isProduction() ? 'true' : 'false'; ?>;

        function initiateRazorpayCheckout(result, orderData) {
            return new Promise((resolve, reject) => {
                // A simulated order must never resolve in production, even
                // if a mock order id somehow reaches the browser.
                const looksMock = String(result.razorpay_order_id || '').startsWith('rzp_order_mock_');

                if (KSR_PRODUCTION && (looksMock || typeof Razorpay === 'undefined')) {
                    reject('Online payment is not available right now. Please try again later.');
                    return;
                }

                const isMock = looksMock || typeof Razorpay === 'undefined';

                if (isMock) {
                    // Inject and display custom premium sandbox/simulation overlay modal
                    const modalHtml = `
                        <div id="razorpaySimModal" style="position: fixed; top: 0; left: 0; width: 100%; height: 100%; display: flex; align-items: center; justify-content: center; background: rgba(15, 23, 42, 0.7); backdrop-filter: blur(10px); z-index: 10000; animation: fadeIn 0.25s ease-out;">
                            <div style="background: rgba(255, 255, 255, 0.95); border: 1px solid rgba(255, 255, 255, 0.25); border-radius: 24px; width: 90%; max-width: 440px; box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25); overflow: hidden; font-family: 'Inter', system-ui, -apple-system, sans-serif; transition: all 0.3s ease;">
                                <div style="background: #2b6cb0; padding: 22px; color: white; display: flex; align-items: center; justify-content: space-between;">
                                    <div style="display: flex; align-items: center; gap: 10px;">
                                        <i class="fab fa-cc-amazon-pay" style="font-size: 1.9rem; color: #fff;"></i>
                                        <span style="font-weight: 800; font-size: 1.15rem; letter-spacing: 0.5px;">Razorpay Gateway</span>
                                    </div>
                                    <span style="background: rgba(255, 255, 255, 0.22); font-size: 0.7rem; padding: 4px 10px; border-radius: 20px; font-weight: 700; text-transform: uppercase; letter-spacing: 1px;">Sandbox</span>
                                </div>
                                <div style="padding: 28px 24px; text-align: center;">
                                    <h3 style="font-size: 1.35rem; font-weight: 800; margin: 0 0 6px 0; color: #000;">KSR GURU JI</h3>
                                    <p style="color: #64748b; font-size: 0.85rem; margin: 0 0 22px 0; font-weight: 500;">Checkout Reference: ${result.order_number}</p>
                                    <div style="font-weight: 800; font-size: 2.2rem; color: #0f172a; margin-bottom: 28px; letter-spacing: -0.5px;">₹${(result.amount / 100).toFixed(2)}</div>
                                    
                                    <div style="display:flex; flex-direction:column; gap:12px; margin-bottom: 10px;">
                                        <button id="rzpSimSuccess" style="background:#10b981; color:white; border:none; padding:14px; border-radius:14px; font-weight:700; font-size:0.95rem; cursor:pointer; width:100%; transition:all 0.2s ease; display:flex; align-items:center; justify-content:center; gap:8px; box-shadow:0 10px 15px -3px rgba(16,185,129,0.3);">
                                            <i class="fas fa-check-circle"></i> Complete Payment (Simulate Success)
                                        </button>
                                        <button id="rzpSimFail" style="background:#ef4444; color:white; border:none; padding:14px; border-radius:14px; font-weight:700; font-size:0.95rem; cursor:pointer; width:100%; transition:all 0.2s ease; display:flex; align-items:center; justify-content:center; gap:8px; box-shadow:0 10px 15px -3px rgba(239,68,68,0.3);">
                                            <i class="fas fa-times-circle"></i> Cancel Payment (Simulate Failure)
                                        </button>
                                    </div>
                                </div>
                                <div style="background:#f8fafc; padding: 16px; text-align:center; border-top:1px solid #f1f5f9;">
                                    <button id="rzpSimCancel" style="background:none; border:none; color:#94a3b8; font-weight:600; font-size:0.85rem; cursor:pointer; transition:color 0.2s;">
                                        Dismiss Window
                                    </button>
                                </div>
                            </div>
                        </div>
                    `;
                    document.body.insertAdjacentHTML('beforeend', modalHtml);

                    const simModal = document.getElementById('razorpaySimModal');
                    const successBtn = document.getElementById('rzpSimSuccess');
                    const failBtn = document.getElementById('rzpSimFail');
                    const cancelBtn = document.getElementById('rzpSimCancel');

                    const cleanup = () => {
                        if (simModal) {
                            simModal.style.opacity = '0';
                            setTimeout(() => simModal.remove(), 250);
                        }
                    };

                    successBtn.onclick = async () => {
                        successBtn.disabled = true;
                        successBtn.innerHTML = '<i class="fas fa-circle-notch fa-spin"></i> Processing Secure Signature...';

                        const paymentId = 'pay_mock_' + Math.random().toString(36).substring(2, 10);
                        const signature = 'sig_mock_' + Math.random().toString(36).substring(2, 15);

                        const verifyData = new FormData();
                        verifyData.append('action', 'verify_razorpay_payment');
                        verifyData.append('csrf_token', KSR_CSRF_TOKEN);
                        verifyData.append('order_id', result.order_id);
                        verifyData.append('razorpay_payment_id', paymentId);
                        verifyData.append('razorpay_order_id', result.razorpay_order_id);
                        verifyData.append('razorpay_signature', signature);

                        try {
                            const verifyRes = await postToCheckoutEndpoint(verifyData);
                            cleanup();
                            if (verifyRes.ok && verifyRes.data && verifyRes.data.success) {
                                resolve({
                                    razorpay_payment_id: paymentId,
                                    razorpay_order_id: result.razorpay_order_id,
                                    razorpay_signature: signature
                                });
                            } else {
                                const errDesc = (verifyRes.data && verifyRes.data.error) ? verifyRes.data.error : (verifyRes.error ? verifyRes.error.message : 'Verification failed.');
                                reject(errDesc);
                            }
                        } catch (err) {
                            cleanup();
                            reject('Network error during simulated verification.');
                        }
                    };

                    failBtn.onclick = () => {
                        cleanup();
                        reject('Simulated payment failure option clicked.');
                    };

                    cancelBtn.onclick = () => {
                        cleanup();
                        reject('Transaction cancelled by user.');
                    };
                } else {
                    // Standard Real Razorpay checkout flow
                    const options = {
                        key: result.razorpay_key_id,
                        amount: result.amount,
                        currency: "INR",
                        name: "KSR GURU JI",
                        description: "Order #" + result.order_number,
                        order_id: result.razorpay_order_id,
                        handler: async function(response) {
                            const verifyData = new FormData();
                            verifyData.append('action', 'verify_razorpay_payment');
                            verifyData.append('csrf_token', KSR_CSRF_TOKEN);
                            verifyData.append('order_id', result.order_id);
                            verifyData.append('razorpay_payment_id', response.razorpay_payment_id);
                            verifyData.append('razorpay_order_id', response.razorpay_order_id);
                            verifyData.append('razorpay_signature', response.razorpay_signature);

                            try {
                                const verifyRes = await postToCheckoutEndpoint(verifyData);
                                if (verifyRes.ok && verifyRes.data && verifyRes.data.success) {
                                    resolve(response);
                                } else {
                                    const errDesc = (verifyRes.data && verifyRes.data.error) ? verifyRes.data.error : 'Signature verification failed.';
                                    reject(errDesc);
                                }
                            } catch (err) {
                                reject('Network error during validation.');
                            }
                        },
                        prefill: {
                            name: result.customer_name,
                            email: result.customer_email || 'customer@ksrguruji.com',
                            contact: result.customer_phone
                        },
                        theme: {
                            color: "#3b82f6"
                        },
                        modal: {
                            ondismiss: function() {
                                reject('Payment window closed by user.');
                            }
                        }
                    };
                    const rzp = new Razorpay(options);
                    rzp.open();
                }
            });
        }

        // ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
        //  RESET
        // ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
        function resetCheckout() {
            document.querySelectorAll('.form-group input, .form-group textarea').forEach(el => {
                el.value = '';
                el.classList.remove('error');
            });
            document.querySelectorAll('.error-text').forEach(el => el.classList.remove('show'));
            userLocation = {
                lat: null,
                lng: null,
                address: ''
            };
            document.getElementById('locationStatus').textContent = '';
            document.getElementById('orderNotes').value = '';
            const addSug = document.getElementById('additionalSuggestionInput');
            if (addSug) addSug.value = '';
            const sugBody = document.getElementById('suggestionBoxBody');
            if (sugBody) sugBody.style.display = 'none';
            checkoutIdempotencyKey = generateIdempotencyKey();
            updateSummary();
            renderPaymentDetail(selectedMethod);
            showToast('🔄 Form reset. Cart items unchanged.', 'info', 2000);
        }

        // ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
        //  TOAST
        // ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
        function showToast(message, type = 'info', duration = 3500) {
            toast.className = 'toast ' + type;
            toastMsg.textContent = message;
            const icon = toast.querySelector('i');
            icon.className = type === 'success' ? 'fas fa-check-circle' :
                type === 'error' ? 'fas fa-exclamation-circle' :
                'fas fa-info-circle';
            toast.classList.add('show');
            clearTimeout(toast._hideTimer);
            toast._hideTimer = setTimeout(() => toast.classList.remove('show'), duration);
        }

        // ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
        //  DOWNLOAD INVOICE
        // ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
        function downloadInvoice() {
            if (!lastGeneratedOrder) {
                showToast('No invoice available. Place an order first.', 'error');
                return;
            }
            const {
                pdfResult,
                orderNo,
                pdfUrlOnServer
            } = lastGeneratedOrder;

            try {
                if (pdfResult && pdfResult.blob) {
                    const blobUrl = URL.createObjectURL(pdfResult.blob);
                    const link = document.createElement('a');
                    link.href = blobUrl;
                    link.download = `Invoice_${orderNo}.pdf`;
                    document.body.appendChild(link);
                    link.click();
                    document.body.removeChild(link);
                    setTimeout(() => URL.revokeObjectURL(blobUrl), 10000);
                    showToast('📄 Invoice downloaded successfully!', 'success', 2500);
                    return;
                }
                if (pdfResult && pdfResult.url) {
                    const link = document.createElement('a');
                    link.href = pdfResult.url;
                    link.download = `Invoice_${orderNo}.pdf`;
                    document.body.appendChild(link);
                    link.click();
                    document.body.removeChild(link);
                    showToast('📄 Invoice downloaded successfully!', 'success', 2500);
                    return;
                }
                if (pdfUrlOnServer) {
                    window.open(pdfUrlOnServer, '_blank');
                    showToast('📄 Opening invoice...', 'info', 2000);
                    return;
                }
            } catch (err) {
                console.error('Download error:', err);
            }
            showToast('⚠️ Could not download invoice copy automatically.', 'warning');
        }

        // ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
        //  EVENT LISTENERS
        // ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━

        // Geolocation
        document.getElementById('locationBtn').addEventListener('click', () => {
            const btn = document.getElementById('locationBtn');
            const status = document.getElementById('locationStatus');
            const original = btn.innerHTML;
            btn.innerHTML = '<i class="fas fa-spinner fa-pulse"></i> Detecting...';
            btn.disabled = true;
            if (navigator.geolocation) {
                navigator.geolocation.getCurrentPosition(async (pos) => {
                    userLocation.lat = pos.coords.latitude;
                    userLocation.lng = pos.coords.longitude;
                    status.textContent = `📍 ${userLocation.lat.toFixed(4)}, ${userLocation.lng.toFixed(4)}`;
                    try {
                        const res = await fetch(
                            `https://nominatim.openstreetmap.org/reverse?format=json&lat=${userLocation.lat}&lon=${userLocation.lng}&zoom=18&addressdetails=1`
                        );
                        const data = await res.json();
                        if (data.display_name) {
                            document.getElementById('address').value = data.display_name;
                            userLocation.address = data.display_name;
                            document.getElementById('address').classList.remove('error');
                            document.getElementById('addressError').classList.remove('show');
                        }
                        if (data.address && data.address.postcode) {
                            const pc = String(data.address.postcode).replace(/\D/g, '').slice(0, 6);
                            if (pc.length === 6) {
                                document.getElementById('pincode').value = pc;
                                document.getElementById('pincode').classList.remove('error');
                                document.getElementById('pincodeError').classList.remove('show');
                                schedulePaymentMethodsRefresh(80);
                            }
                        }
                    } catch (e) {}
                    btn.innerHTML = original;
                    btn.disabled = false;
                }, (err) => {
                    status.textContent = '⚠️ Location access denied. Please fill address manually.';
                    btn.innerHTML = original;
                    btn.disabled = false;
                });
            } else {
                status.textContent = '⚠️ Geolocation not supported.';
                btn.innerHTML = original;
                btn.disabled = false;
            }
        });

        // Payment selection (delegated so dynamically added methods also work)
        if (paymentGrid) {
            paymentGrid.addEventListener('click', (e) => {
                const el = e.target.closest('.payment-option');
                if (!el) return;
                const method = el.dataset.method;
                selectPayment(method, el);
            });
        }

        // Real-time refresh triggers: pincode, manual button, focus/visibility, periodic
        const pincodeInputEl = document.getElementById('pincode');
        if (pincodeInputEl) {
            pincodeInputEl.addEventListener('input', () => schedulePaymentMethodsRefresh(350));
            pincodeInputEl.addEventListener('change', () => schedulePaymentMethodsRefresh(80));
            pincodeInputEl.addEventListener('blur', () => schedulePaymentMethodsRefresh(80));
        }

        const refreshMethodsBtn = document.getElementById('refreshPaymentMethodsBtn');
        if (refreshMethodsBtn) {
            refreshMethodsBtn.addEventListener('click', () => refreshPaymentMethods('manual'));
        }

        window.addEventListener('focus', () => {
            refreshPaymentMethods('focus');
            if (activeStatusOrderId) forceStatusCheckNow = true;
        });

        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'visible') {
                refreshPaymentMethods('visibility');
                if (activeStatusOrderId) forceStatusCheckNow = true;
            }
        });

        paymentMethodsPollTimer = setInterval(() => {
            if (document.visibilityState === 'visible') {
                refreshPaymentMethods('periodic');
            }
        }, 30000);

        // UTR input → update place-order button text dynamically
        document.addEventListener('input', function(e) {
            if (e.target && e.target.id === 'upiUtrInput') {
                updatePlaceOrderButtonText();
            }
        });

        // Place Order
        placeOrderBtn.addEventListener('click', placeOrder);

        // Reset
        resetBtn.addEventListener('click', resetCheckout);

        // Modal actions
        modalContinueBtn.addEventListener('click', () => {
            successModal.classList.remove('show');
            window.location.href = '/index.php';
        });

        if (downloadInvoiceBtn) {
            downloadInvoiceBtn.addEventListener('click', downloadInvoice);
        }

        successModal.addEventListener('click', (e) => {
            if (e.target === successModal) successModal.classList.remove('show');
        });

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' && e.target.closest('.form-group')) {
                e.preventDefault();
                placeOrder();
            }
        });

        toast.addEventListener('click', () => toast.classList.remove('show'));

        // ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
        //  INIT
        // ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
        (function init() {
            // Theme toggle init
            const themeToggle = document.getElementById('themeToggle');
            const themeIcon = document.getElementById('themeIcon');
            const htmlTag = document.documentElement;

            const savedTheme = localStorage.getItem('theme') || 'light';
            htmlTag.setAttribute('data-theme', savedTheme);
            if (themeIcon) {
                themeIcon.innerText = savedTheme === 'dark' ? '☀️' : '🌙';
            }

            if (themeToggle) {
                themeToggle.addEventListener('click', function() {
                    const currentTheme = htmlTag.getAttribute('data-theme');
                    const newTheme = currentTheme === 'dark' ? 'light' : 'dark';
                    htmlTag.setAttribute('data-theme', newTheme);
                    localStorage.setItem('theme', newTheme);
                    if (themeIcon) {
                        themeIcon.innerText = newTheme === 'dark' ? '☀️' : '🌙';
                    }
                });
            }

            // Real-time error dismissal on user typing
            ['fullName', 'mobile', 'address', 'city', 'pincode'].forEach(id => {
                const el = document.getElementById(id);
                const err = document.getElementById(id + 'Error');
                if (el) {
                    el.addEventListener('input', () => {
                        el.classList.remove('error');
                        if (err) err.classList.remove('show');
                    });
                }
            });

            loadUnifiedCart();
            updateSummary();

            // Check for passed payment method from suggestion pages
            let initialMethod = 'upi';
            const urlParams = new URLSearchParams(window.location.search);
            if (urlParams.has('method')) {
                initialMethod = urlParams.get('method');
            } else {
                const savedMethod = localStorage.getItem('selectedPaymentMethod');
                if (savedMethod) {
                    initialMethod = savedMethod;
                    localStorage.removeItem('selectedPaymentMethod'); // consume it
                }
            }

            const defaultEl = document.querySelector(`.payment-option[data-method="${initialMethod}"]`);
            if (defaultEl) {
                selectPayment(initialMethod, defaultEl);
            } else {
                const fallbackEl = document.querySelector('.payment-option[data-method="upi"]') || document.querySelector('.payment-option[data-method="qr"]');
                if (fallbackEl) selectPayment('upi', fallbackEl);
            }

            if (unifiedItems.length === 0) placeOrderBtn.disabled = true;

            refreshPaymentMethods('init');

        })();
    </script>

    <!-- ═══ Mobile Bottom Navigation ═══ -->
    <?php require_once __DIR__ . '/mobile-bottom-nav.php'; ?>
    <script src="/assets/js/ksr-cart.js" defer></script>
    <script src="/assets/js/mobile-app.js?v=3.0" defer></script>
</body>

</html>