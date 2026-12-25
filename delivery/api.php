<?php
// ============================================================
// delivery/api.php
// Single JSON endpoint used by every delivery page for real-time
// data, actions and WhatsApp / notification dispatch.
// ============================================================

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../payment-methods/upi/config.php';
delivery_ensure_whatsapp_logs_table(delivery_db());

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

function api_out(array $data, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function api_fail(string $error, int $code = 400): void
{
    api_out(['success' => false, 'error' => $error], $code);
}

$action = (string) ($_GET['action'] ?? $_POST['action'] ?? '');

// Public actions (login + customer-facing tracking)
if (in_array($action, ['login', 'roster', 'track'], true)) {
    if ($action === 'roster') {
        api_out(['success' => true, 'roster' => DELIVERY_ROSTER]);
    }
    if ($action === 'login') {
        handle_login();
    }
    // 'track' falls through to the switch below and enforces tracking authorization
} else {
    // Everything else needs a session
    if (!delivery_is_logged_in()) {
        api_fail('Unauthorized — please sign in again.', 401);
    }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'
        && in_array($action, ['accept', 'collect_payment', 'status', 'notify_agent', 'notify_all', 'update_profile', 'read', 'read_all'], true)
    ) {
        $csrfSubmitted = trim((string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_POST['csrf_token'] ?? ''));
        if (!delivery_verify_csrf($csrfSubmitted)) {
            api_fail('Invalid or missing security token.', 403);
        }
    }
}

try {
    switch ($action) {

        // ---------------------------------------------------------
        // Dashboard
        // ---------------------------------------------------------
        case 'dashboard':
            $id = delivery_id();
            $pdo = delivery_db();
            $today = date('Y-m-d');

            $deliveredToday = (int) scalar(
                $pdo,
                "SELECT COUNT(*) FROM orders WHERE (driver_id = ? OR delivery_boy_id = ?) AND status = 'delivered' AND DATE(delivered_at) = ?",
                [$id, $id, $today]
            );

            $activeOrders = (int) scalar(
                $pdo,
                "SELECT COUNT(*) FROM orders WHERE (driver_id = ? OR delivery_boy_id = ?) AND status NOT IN ('delivered','cancelled')",
                [$id, $id]
            );

            $unassigned = delivery_unassigned_count();

            $earnedToday = (float) scalar(
                $pdo,
                "SELECT COALESCE(SUM(total),0) FROM orders WHERE (driver_id = ? OR delivery_boy_id = ?) AND status = 'delivered' AND DATE(delivered_at) = ?",
                [$id, $id, $today]
            );

            $sevenDaysAgo = date('Y-m-d H:i:s', strtotime('-7 days'));
            $earnedWeek = (float) scalar(
                $pdo,
                "SELECT COALESCE(SUM(total),0) FROM orders WHERE (driver_id = ? OR delivery_boy_id = ?) AND status = 'delivered' AND delivered_at >= ?",
                [$id, $id, $sevenDaysAgo]
            );

            // Last 7 days delivered count (sparkline)
            $sixDaysAgo = date('Y-m-d', strtotime('-6 days'));
            $trend = [];
            $stmt = $pdo->prepare(
                "SELECT DATE(delivered_at) d, COUNT(*) c, COALESCE(SUM(total),0) amt
                 FROM orders
                 WHERE (driver_id = ? OR delivery_boy_id = ?)
                   AND status = 'delivered'
                   AND DATE(delivered_at) >= ?
                 GROUP BY DATE(delivered_at)"
            );
            $stmt->execute([$id, $id, $sixDaysAgo]);
            $byDay = [];
            foreach ($stmt->fetchAll() as $r) {
                $byDay[$r['d']] = ['c' => (int) $r['c'], 'amt' => (float) $r['amt']];
            }
            for ($i = 6; $i >= 0; $i--) {
                $d  = date('Y-m-d', strtotime("-$i day"));
                $lbl = strtoupper(substr(date('D', strtotime($d)), 0, 2));
                $trend[] = [
                    'label'  => $lbl,
                    'date'   => $d,
                    'count'  => $byDay[$d]['c'] ?? 0,
                    'amount' => $byDay[$d]['amt'] ?? 0.0,
                ];
            }

            $recent = fetch_all(
                "SELECT id, order_number, name, city, total, status, created_at
                 FROM orders
                 WHERE driver_id = ? OR delivery_boy_id = ?
                 ORDER BY created_at DESC LIMIT 6",
                [$id, $id]
            );

            api_out([
                'success' => true,
                'agent'   => ['name' => delivery_name(), 'phone' => delivery_my_phone()],
                'stats'   => [
                    'delivered_today' => $deliveredToday,
                    'active_orders'   => $activeOrders,
                    'unassigned'      => $unassigned,
                    'earned_today'    => $earnedToday,
                    'earned_week'     => $earnedWeek,
                    'unread'          => delivery_unread_count(),
                ],
                'trend'   => $trend,
                'recent'  => $recent,
                'server_time' => date('c'),
            ]);
            break;

        // ---------------------------------------------------------
        // Order list
        // ---------------------------------------------------------
        case 'orders':
            $id   = delivery_id();
            $pdo  = delivery_db();
            $mine = ($_GET['scope'] ?? 'mine') === 'mine';

            $where = $mine
                ? "(o.driver_id = ? OR o.delivery_boy_id = ?)"
                : "(o.driver_id IS NULL AND o.delivery_boy_id IS NULL)";
            $params = $mine ? [$id, $id] : [];

            $status = (string) ($_GET['status'] ?? 'all');
            if ($status !== 'all') {
                $allowed = status_filter_map($status);
                if ($allowed) {
                    $where .= ' AND o.status IN (' . implode(',', array_fill(0, count($allowed), '?')) . ')';
                    $params = array_merge($params, $allowed);
                }
            }

            $q = trim((string) ($_GET['q'] ?? ''));
            if ($q !== '') {
                $where .= ' AND (o.order_number LIKE ? OR o.name LIKE ? OR o.phone LIKE ?)';
                $like = '%' . $q . '%';
                $params = array_merge($params, [$like, $like, $like]);
            }

            $rows = fetch_all(
                "SELECT o.id, o.order_number, o.name, o.phone, o.address, o.city, o.state, o.pincode,
                        o.total, o.payment_method, o.payment_status, o.status, o.created_at, o.placed_at,
                        o.driver_id, o.delivery_boy_id
                 FROM orders o
                 WHERE $where
                 ORDER BY CASE o.status
                            WHEN 'pending' THEN 1
                            WHEN 'confirmed' THEN 2
                            WHEN 'accepted' THEN 3
                            WHEN 'picked_up' THEN 4
                            WHEN 'in_transit' THEN 5
                            WHEN 'delivered' THEN 6
                            WHEN 'cancelled' THEN 7
                            ELSE 8
                          END,
                          o.created_at DESC
                 LIMIT 200",
                $params
            );

            $counts = ['all' => count($rows)];
            foreach (delivery_status_buckets() as $k => $label) {
                $counts[$k] = 0;
            }
            foreach ($rows as $r) {
                $counts['all']++;
                foreach (delivery_status_buckets() as $k => $lbl) {
                    if (bucket_matches($k, (string) $r['status'])) {
                        $counts[$k]++;
                    }
                }
            }

            api_out(['success' => true, 'orders' => $rows, 'counts' => $counts, 'server_time' => date('c')]);
            break;

        // ---------------------------------------------------------
        // Single order + items + timeline
        // ---------------------------------------------------------
        case 'order':
            $orderId = (int) ($_GET['id'] ?? 0);
            $data    = load_order($orderId);
            if (!$data) {
                api_fail('Order not found', 404);
            }
            $delivId = delivery_id();
            $assignedId = (int) ($data['driver_id'] ?? 0);
            $assignedBoyId = (int) ($data['delivery_boy_id'] ?? 0);
            $isUnassigned = ($assignedId === 0 && $assignedBoyId === 0);
            $isMine = ($assignedId === $delivId || $assignedBoyId === $delivId);
            if (!$isUnassigned && !$isMine) {
                api_fail('Access denied — order belongs to a different delivery partner.', 403);
            }
            api_out(['success' => true, 'order' => $data, 'server_time' => date('c')]);
            break;

        // ---------------------------------------------------------
        // Accept an unassigned order
        // ---------------------------------------------------------
        case 'accept':
            $orderId = (int) ($_POST['id'] ?? 0);
            $pdo = delivery_db();
            $id  = delivery_id();

            $row = fetch_row("SELECT id, status, driver_id, delivery_boy_id, order_number FROM orders WHERE id = ?", [$orderId]);
            if (!$row) {
                api_fail('Order not found', 404);
            }
            if ($row['driver_id'] || $row['delivery_boy_id']) {
                api_fail('This order was already taken by another agent.', 409);
            }

            set_order_agent($orderId, $id);
            set_order_status($orderId, 'accepted', $id, 'Accepted by ' . delivery_name());

            $order = load_order($orderId);
            $invoiceUrl = $order['invoice_url'] ?? (function_exists('ksr_invoice_url') ? ksr_invoice_url($order, true) : '');
            $agentPhone = delivery_my_phone();
            $custWaMsg = delivery_customer_confirm_message($order, delivery_name(), $agentPhone, $invoiceUrl);
            $custWaLink = delivery_wa_link((string) ($order['phone'] ?? ''), $custWaMsg);
            $custWaSent = delivery_send_whatsapp((string) ($order['phone'] ?? ''), $custWaMsg, 'order_accepted_customer');

            // Notify the customer in-app + broadcast claim to other delivery boys
            $customerUserId = (int) scalar($pdo, 'SELECT user_id FROM orders WHERE id = ?', [$orderId]);
            if ($customerUserId > 0) {
                delivery_notify_user(
                    $customerUserId,
                    'Order Confirmed & Delivery Partner Assigned',
                    ($order['order_number'] ?? '') . ' — ' . delivery_name() . ($agentPhone ? " ({$agentPhone})" : '') . ' accepted your order. Invoice: ' . ($order['invoice_rel_url'] ?? $invoiceUrl),
                    'delivery'
                );
            }
            broadcast_others($orderId, delivery_name());

            api_out([
                'success' => true,
                'order' => $order,
                'invoice_url' => $invoiceUrl,
                'customer_message' => $custWaMsg,
                'whatsapp_customer_link' => $custWaLink,
                'whatsapp_sent' => $custWaSent,
                'message' => 'Order accepted! Confirmation & invoice sent to customer.',
            ]);
            break;

        // ---------------------------------------------------------
        // Doorstep payment collection (COD Cash / QR Code / UPI ID)
        // ---------------------------------------------------------
        case 'collect_payment':
            $orderId = (int) ($_POST['id'] ?? 0);
            $mode    = strtolower(trim((string) ($_POST['mode'] ?? 'cash')));
            $utrRaw  = trim((string) ($_POST['utr'] ?? ''));
            $utr     = preg_replace('/[^A-Za-z0-9]/', '', $utrRaw) ?? '';
            $otpVal  = trim((string) ($_POST['otp'] ?? ''));
            $notes   = trim((string) ($_POST['notes'] ?? ''));

            if (!in_array($mode, ['cash', 'qr', 'upi'], true)) {
                api_fail('Invalid payment collection mode. Use cash, qr, or upi.');
            }
            if (in_array($mode, ['qr', 'upi'], true) && strlen($utr) < 8) {
                api_fail('Please enter the customer UPI/QR transaction reference (UTR, minimum 8 characters).', 422);
            }

            $pdo = delivery_db();
            $id  = delivery_id();
            $row = fetch_row('SELECT * FROM orders WHERE id = ? LIMIT 1', [$orderId]);
            if (!$row) {
                api_fail('Order not found', 404);
            }
            $assigned = (int) ($row['driver_id'] ?: 0) === $id || (int) ($row['delivery_boy_id'] ?: 0) === $id;
            if (!$assigned) {
                api_fail('Accept or be assigned to this order before collecting payment.', 403);
            }

            // Execute validation and collection updates atomically inside a DB transaction
            $pdo->beginTransaction();
            try {
                $nowSql = ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') ? "datetime('now')" : 'NOW()';

                $ptRow = null;
                try {
                    $ptRow = fetch_row('SELECT id, payment_id, amount_paise, method, status FROM payment_transactions WHERE order_id = ? ORDER BY id DESC LIMIT 1', [$orderId]);
                } catch (Throwable $ignore) {
                }

                $codColl = null;
                if ($ptRow) {
                    try {
                        $codColl = fetch_row('SELECT id, delivery_otp, otp_verified, expected_amount_paise FROM cod_collections WHERE payment_transaction_id = ? LIMIT 1', [(int) $ptRow['id']]);
                    } catch (Throwable $ignore) {
                    }
                }

                // For cash COD, validate ALL OTP requirements BEFORE mutating any database row
                if ($mode === 'cash') {
                    $otpChecked = false;
                    try {
                        $otpSt = $pdo->prepare('SELECT otp_hash, verified_at FROM delivery_otps WHERE order_id = ? LIMIT 1');
                        $otpSt->execute([$orderId]);
                        $otpRow = $otpSt->fetch();
                        if ($otpRow) {
                            if (empty($otpRow['verified_at'])) {
                                if ($otpVal === '' || !password_verify($otpVal, (string) $otpRow['otp_hash'])) {
                                    $pdo->rollBack();
                                    api_fail('Valid 4-digit delivery OTP required for cash collection.', 422);
                                }
                                $pdo->prepare("UPDATE delivery_otps SET verified_at = {$nowSql} WHERE order_id = ?")
                                    ->execute([$orderId]);
                            }
                            $otpChecked = true;
                        }
                    } catch (Throwable $ignore) {
                    }

                    if ($codColl) {
                        if (empty($codColl['otp_verified'])) {
                            if ($otpVal === '' || !hash_equals((string) ($codColl['delivery_otp'] ?? ''), $otpVal)) {
                                $pdo->rollBack();
                                api_fail('Valid customer 4-digit COD delivery OTP required.', 422);
                            }
                            $pdo->prepare("UPDATE cod_collections SET delivery_partner_id = ?, collection_status = 'cod_collected', collected_amount_paise = ?, discrepancy_paise = ?, otp_verified = 1, collected_at = {$nowSql}, delivered_at = {$nowSql} WHERE id = ?")
                                ->execute([$id, (int) ($codColl['expected_amount_paise'] ?? ($ptRow['amount_paise'] ?? 0)), 0, (int) $codColl['id']]);
                        }
                        $otpChecked = true;
                    }

                    if (!$otpChecked && $otpVal === '') {
                        $pdo->rollBack();
                        api_fail('Customer 4-digit delivery OTP is required to confirm COD cash collection.', 422);
                    }
                }

                // Doorstep UPI/QR UTRs remain pending bank reconciliation (never self-approved as paid/success)
                $newPayStatus = ($mode === 'cash') ? 'cod_collected' : 'upi_pending_verification';
                $newPayMethod = ($mode === 'cash') ? 'cod' : ($mode === 'qr' ? 'upi_qr' : 'upi_direct');
                $refToSave    = ($mode === 'cash') ? ($utr !== '' ? $utr : ('CASH-' . $orderId . '-' . date('His'))) : $utr;

                if ($utr !== '') {
                    $pdo->prepare('UPDATE orders SET payment_status = ?, payment_method = ?, transaction_id = ? WHERE id = ?')
                        ->execute([$newPayStatus, $newPayMethod, $refToSave, $orderId]);
                } else {
                    $pdo->prepare('UPDATE orders SET payment_status = ?, payment_method = ? WHERE id = ?')
                        ->execute([$newPayStatus, $newPayMethod, $orderId]);
                }

                // Sync payments table
                try {
                    $pRow = fetch_row('SELECT id FROM payments WHERE order_id = ? ORDER BY id DESC LIMIT 1', [$orderId]);
                    $orderAmt = (float) ($row['net_amount'] ?? $row['total'] ?? 0);
                    if ($pRow) {
                        $pdo->prepare(
                            "UPDATE payments SET method = ?, gateway = ?, transaction_id = ?, status = ?, collected_at = {$nowSql}, collected_by = ?, collected_amount = ? WHERE id = ?"
                        )->execute([$newPayMethod, $newPayMethod, $refToSave, $newPayStatus, delivery_name(), $orderAmt, (int) $pRow['id']]);
                    } else {
                        $pdo->prepare(
                            "INSERT INTO payments (order_id, amount, method, gateway, transaction_id, status, collected_at, collected_by, collected_amount, created_at)
                             VALUES (?, ?, ?, ?, ?, ?, {$nowSql}, ?, ?, {$nowSql})"
                        )->execute([$orderId, $orderAmt, $newPayMethod, $newPayMethod, $refToSave, $newPayStatus, delivery_name(), $orderAmt]);
                    }
                } catch (Throwable $ignore) {
                }

                // Sync payment_transactions cleanly
                if ($ptRow) {
                    $src = ($mode === 'cash') ? 'delivery_cod' : ('delivery_' . $mode);
                    if ($mode === 'cash') {
                        $pdo->prepare("UPDATE payment_transactions SET status = 'cod_collected', verified_by_admin_id = ?, verified_at = {$nowSql}, verification_source = ? WHERE id = ?")
                            ->execute([$id, $src, (int) $ptRow['id']]);
                    } else {
                        $pdo->prepare("UPDATE payment_transactions SET status = 'upi_pending_verification', customer_utr = ?, verification_source = ? WHERE id = ?")
                            ->execute([$refToSave, $src, (int) $ptRow['id']]);
                    }
                }

                $pdo->commit();
            } catch (Throwable $txErr) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('delivery/api collect_payment tx error: ' . $txErr->getMessage());
                api_fail('Could not record collection. Please verify OTP and try again.', 500);
            }

            $labelMap = ['cash' => 'Cash on Delivery', 'qr' => 'Merchant QR Scan', 'upi' => 'UPI ID Transfer'];
            $tlNote = $labelMap[$mode] . ' recorded by ' . delivery_name()
                . ($utr !== '' ? " (UTR/Ref: {$utr})" : '')
                . ($notes !== '' ? " — {$notes}" : '')
                . ($mode !== 'cash' ? ' [Pending Bank Verification]' : '');
            try {
                $nowTl = ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') ? "datetime('now')" : 'NOW()';
                $pdo->prepare("INSERT INTO order_timeline (order_id, status, notes, created_by, created_at) VALUES (?, ?, ?, ?, {$nowTl})")
                    ->execute([$orderId, (string) ($row['status'] ?? 'confirmed'), $tlNote, $id]);
            } catch (Throwable $ignore) {
            }

            $updatedOrder = load_order($orderId);
            $invoiceUrl = $updatedOrder['invoice_url'] ?? '';
            if ($mode === 'cash') {
                $paidWaMsg = "*KSR GURU JI — Payment Receipt & Invoice*\n\n"
                    . "Order: *{$updatedOrder['order_number']}*\n"
                    . "Amount Collected: *₹" . number_format((float) ($updatedOrder['total'] ?? 0), 2) . "*\n"
                    . "Mode: *{$labelMap[$mode]}*\n"
                    . "Collected by: " . delivery_name() . "\n"
                    . ($invoiceUrl !== '' ? "Download / View Invoice: {$invoiceUrl}\n" : '')
                    . "\nThank you for shopping with KSR GURU JI!";
            } else {
                $paidWaMsg = "*KSR GURU JI — UPI Reference Submitted*\n\n"
                    . "Order: *{$updatedOrder['order_number']}*\n"
                    . "Amount: *₹" . number_format((float) ($updatedOrder['total'] ?? 0), 2) . "*\n"
                    . "Mode: *{$labelMap[$mode]}*\nUTR/Ref: *{$utr}*\n"
                    . "Status: *Pending bank credit verification*\n"
                    . "\nThank you for shopping with KSR GURU JI!";
            }
            $waSent = delivery_send_whatsapp((string) ($updatedOrder['phone'] ?? ''), $paidWaMsg, 'payment_collected_invoice');
            $waLink = delivery_wa_link((string) ($updatedOrder['phone'] ?? ''), $paidWaMsg);

            $custUid = (int) scalar($pdo, 'SELECT user_id FROM orders WHERE id = ?', [$orderId]);
            if ($custUid > 0) {
                delivery_notify_user(
                    $custUid,
                    $mode === 'cash' ? 'Payment Collected (' . $labelMap[$mode] . ')' : 'UPI Reference Recorded (' . $labelMap[$mode] . ')',
                    ($updatedOrder['order_number'] ?? '') . ($mode === 'cash'
                        ? ' — ₹' . number_format((float) ($updatedOrder['total'] ?? 0), 2) . ' collected.'
                        : ' — Reference submitted; awaiting bank reconciliation.'),
                    'payment'
                );
            }

            api_out([
                'success' => true,
                'order' => $updatedOrder,
                'invoice_url' => $invoiceUrl,
                'whatsapp_customer_link' => $waLink,
                'whatsapp_sent' => $waSent,
                'message' => $mode === 'cash'
                    ? ($labelMap[$mode] . ' verified with OTP! Pending finance handover.')
                    : ($labelMap[$mode] . ' UTR recorded; awaiting bank reconciliation.'),
            ]);
            break;

        // ---------------------------------------------------------
        // Status update
        // ---------------------------------------------------------
        case 'status':
            $orderId = (int) ($_POST['id'] ?? 0);
            $status  = (string) ($_POST['status'] ?? '');
            if (!isset(DELIVERY_FLOW[$status])) {
                api_fail('Unknown status: ' . $status);
            }

            $row = fetch_row('SELECT id, driver_id, delivery_boy_id, status FROM orders WHERE id = ?', [$orderId]);
            if (!$row) {
                api_fail('Order not found', 404);
            }
            $id = delivery_id();
            $assigned = (int) ($row['driver_id'] ?: 0) === $id || (int) ($row['delivery_boy_id'] ?: 0) === $id;
            if (!$assigned) {
                api_fail('Accept or be assigned to this order before collecting payment.', 403);
            }

            $alreadyDone = in_array((string) $row['status'], ['delivered', 'cancelled'], true);
            if ($alreadyDone && (string) $row['status'] !== $status) {
                api_fail('Order is already ' . delivery_status_meta($row['status'])['label'] . '.', 409);
            }

            if ($status === 'delivered') {
                // Verify OTP if a pending delivery_otps record exists for this order
                $submittedOtp = trim((string) ($_POST['otp'] ?? ''));
                try {
                    $otpSt = delivery_db()->prepare('SELECT otp_hash, verified_at FROM delivery_otps WHERE order_id = ? LIMIT 1');
                    $otpSt->execute([$orderId]);
                    $otpRow = $otpSt->fetch();
                    if ($otpRow && empty($otpRow['verified_at'])) {
                        if ($submittedOtp === '' || !password_verify($submittedOtp, (string) $otpRow['otp_hash'])) {
                            api_fail('Valid 4-digit delivery OTP required to complete delivery.', 422);
                        }
                        $nowExpr = (delivery_db()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') ? "datetime('now')" : 'NOW()';
                        delivery_db()->prepare("UPDATE delivery_otps SET verified_at = {$nowExpr} WHERE order_id = ?")
                            ->execute([$orderId]);
                    }
                } catch (Throwable $ignore) {
                }
            }

            set_order_status($orderId, $status, $id, 'Status → ' . delivery_status_meta($status)['label']);

            if ($status === 'delivered') {
                mark_delivered($orderId, $id);
            }

            $order = load_order($orderId);

            // In-app notification for the customer
            $customerUserId = (int) scalar(delivery_db(), 'SELECT user_id FROM orders WHERE id = ?', [$orderId]);
            if ($customerUserId > 0) {
                delivery_notify_user(
                    $customerUserId,
                    'Order ' . delivery_status_meta($status)['label'],
                    ($order['order_number'] ?? '') . ' — ' . delivery_status_meta($status)['label'],
                    'delivery'
                );
            }

            // WhatsApp: status update to the customer + roster broadcast
            $waCustomer = delivery_send_whatsapp(
                (string) ($order['phone'] ?? ''),
                delivery_status_message($order, $status, delivery_name()),
                'order_status_' . $status
            );
            $waRoster = delivery_broadcast_roster(
                '📦 ' . ($order['order_number'] ?? '') . ' → ' . delivery_status_meta($status)['label']
                    . ' by ' . delivery_name(),
                'order_status_broadcast'
            );

            api_out([
                'success' => true,
                'order'   => $order,
                'whatsapp' => ['customer' => $waCustomer, 'roster' => $waRoster],
                'message' => 'Marked as ' . delivery_status_meta($status)['label'] . '.',
            ]);
            break;

        // ---------------------------------------------------------
        // Earnings
        // ---------------------------------------------------------
        case 'earnings':
            $id  = delivery_id();
            $pdo = delivery_db();
            $range = (string) ($_GET['range'] ?? 'week');

            [$from, $to, $label] = earnings_range($range);

            $daily = fetch_all(
                "SELECT DATE(delivered_at) d, COUNT(*) c, COALESCE(SUM(total),0) amt
                 FROM orders
                 WHERE (driver_id = ? OR delivery_boy_id = ?)
                   AND status = 'delivered'
                   AND DATE(delivered_at) BETWEEN ? AND ?
                 GROUP BY DATE(delivered_at)
                 ORDER BY d ASC",
                [$id, $id, $from, $to]
            );

            $totals = fetch_row(
                "SELECT COUNT(*) c, COALESCE(SUM(total),0) amt
                 FROM orders
                 WHERE (driver_id = ? OR delivery_boy_id = ?) AND status = 'delivered'
                   AND DATE(delivered_at) BETWEEN ? AND ?",
                [$id, $id, $from, $to]
            ) ?: ['c' => 0, 'amt' => 0];

            $byMethod = fetch_all(
                "SELECT payment_method m, COUNT(*) c, COALESCE(SUM(total),0) amt
                 FROM orders
                 WHERE (driver_id = ? OR delivery_boy_id = ?) AND status = 'delivered'
                   AND DATE(delivered_at) BETWEEN ? AND ?
                 GROUP BY payment_method",
                [$id, $id, $from, $to]
            );

            $deliveredList = fetch_all(
                "SELECT id, order_number, name, city, total, payment_method, delivered_at
                 FROM orders
                 WHERE (driver_id = ? OR delivery_boy_id = ?) AND status = 'delivered'
                   AND DATE(delivered_at) BETWEEN ? AND ?
                 ORDER BY delivered_at DESC LIMIT 100",
                [$id, $id, $from, $to]
            );

            $pendingPayout = (float) scalar(
                $pdo,
                "SELECT COALESCE(SUM(total),0) FROM orders
                 WHERE (driver_id = ? OR delivery_boy_id = ?)
                   AND status IN ('accepted','picked_up','in_transit')",
                [$id, $id]
            );

            $cashToCollect = (float) scalar(
                $pdo,
                "SELECT COALESCE(SUM(total),0) FROM orders
                 WHERE (driver_id = ? OR delivery_boy_id = ?)
                   AND payment_method = 'cod'
                   AND status IN ('accepted','picked_up','in_transit')",
                [$id, $id]
            );

            api_out([
                'success' => true,
                'range'   => ['key' => $range, 'label' => $label, 'from' => $from, 'to' => $to],
                'summary' => [
                    'deliveries'      => (int) $totals['c'],
                    'amount'          => (float) $totals['amt'],
                    'avg_per_order'   => (int) $totals['c'] > 0 ? (float) $totals['amt'] / (int) $totals['c'] : 0.0,
                    'pending_payout'  => $pendingPayout,
                    'cash_to_collect' => $cashToCollect,
                ],
                'daily'      => $daily,
                'by_method'  => $byMethod,
                'deliveries' => $deliveredList,
                'server_time' => date('c'),
            ]);
            break;

        // ---------------------------------------------------------
        // Notifications
        // ---------------------------------------------------------
        case 'notifications':
            $id  = delivery_id();
            $rows = fetch_all(
                'SELECT id, title, message, type, is_read, created_at
                 FROM notifications WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT 100',
                [$id]
            );
            $wa = fetch_all(
                "SELECT id, recipient, template, message, status, created_at
                 FROM whatsapp_logs ORDER BY id DESC LIMIT 40"
            );
            api_out([
                'success'      => true,
                'notifications' => $rows,
                'whatsapp_log' => $wa,
                'unread'       => delivery_unread_count(),
                'server_time'  => date('c'),
            ]);
            break;

        case 'read_all':
            $stmt = delivery_db()->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ?');
            $stmt->execute([delivery_id()]);
            api_out(['success' => true, 'unread' => 0]);
            break;

        case 'read':
            $nid = (int) ($_POST['id'] ?? 0);
            $stmt = delivery_db()->prepare('UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?');
            $stmt->execute([$nid, delivery_id()]);
            api_out(['success' => true]);
            break;

        // ---------------------------------------------------------
        // WhatsApp: notify one agent, or all three
        // ---------------------------------------------------------
        case 'notify_agent':
            $sessRole = strtolower((string) ($_SESSION['user_role'] ?? $_SESSION['role'] ?? ''));
            if (empty($_SESSION['admin_auth_id']) && !in_array($sessRole, ['admin', 'super_admin'], true)) {
                api_fail('Forbidden — admin privileges required for WhatsApp dispatch.', 403);
            }
            $who   = (string) ($_POST['agent'] ?? '');
            $order = trim((string) ($_POST['message'] ?? ''));
            if ($who === '') {
                api_fail('Pick an agent first.');
            }
            $body = $order !== '' ? $order : 'Test notification from KSR GURU JI delivery portal.';
            $res  = delivery_notify_agent($who, $body, 'manual_agent_notify');
            api_out([
                'success' => true,
                'sent'    => $res,
                'link'    => delivery_wa_link(
                    (delivery_roster_by_phone($who) ?? delivery_roster_by_name($who))['phone'] ?? '',
                    $body
                ),
                'message' => $res['ok']
                    ? 'Message dispatched (' . $res['mode'] . ').'
                    : 'Recorded in the WhatsApp log. Open WhatsApp to send it manually.',
            ]);
            break;

        case 'notify_all':
            $sessRole = strtolower((string) ($_SESSION['user_role'] ?? $_SESSION['role'] ?? ''));
            if (empty($_SESSION['admin_auth_id']) && !in_array($sessRole, ['admin', 'super_admin'], true)) {
                api_fail('Forbidden — admin privileges required for roster broadcast.', 403);
            }
            $msg = trim((string) ($_POST['message'] ?? ''));
            if ($msg === '') {
                api_fail('Message cannot be empty.');
            }
            $results = delivery_broadcast_roster($msg, 'manual_broadcast');
            api_out(['success' => true, 'results' => $results, 'message' => 'Broadcast sent to all three agents.']);
            break;

        // ---------------------------------------------------------
        // Profile update
        // ---------------------------------------------------------
        case 'update_profile':
            $id    = delivery_id();
            $phone = trim((string) ($_POST['phone'] ?? ''));
            $email = trim((string) ($_POST['email'] ?? ''));
            $name  = trim((string) ($_POST['name'] ?? ''));

            $phoneDigits = preg_replace('/\D+/', '', $phone);
            $allowed = array_column(DELIVERY_ROSTER, 'phone');
            $isRosterPhone = $phoneDigits !== '' && in_array(substr($phoneDigits, -10), array_map(fn($p) => substr($p, -10), $allowed), true);
            if ($phone !== '' && !$isRosterPhone) {
                api_fail('Phone must be one of the registered delivery agents: JK (8088584421), jampaleppa (8762474406), shankar (9590902742).');
            }
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                api_fail('Invalid email address.');
            }

            try {
                $stmt = delivery_db()->prepare('UPDATE users SET name = ?, phone = ?, email = ? WHERE id = ? AND role = \'delivery\'');
                $stmt->execute([
                    $name !== '' ? $name : delivery_name(),
                    $phone !== '' ? $phone : delivery_my_phone(),
                    $email !== '' ? $email : (string) ($_SESSION['delivery_boy_email'] ?? ''),
                    $id,
                ]);
            } catch (Throwable $e) {
                error_log('delivery/api update_profile error: ' . $e->getMessage());
                api_fail('Could not save profile changes.', 500);
            }

            $_SESSION['delivery_boy_name']  = $name !== '' ? $name : delivery_name();
            $_SESSION['delivery_boy_phone'] = $phone !== '' ? $phone : delivery_my_phone();
            $_SESSION['delivery_boy_email'] = $email !== '' ? $email : (string) ($_SESSION['delivery_boy_email'] ?? '');
            $_SESSION['user_name'] = $_SESSION['delivery_boy_name'];
            $_SESSION['user_phone'] = $_SESSION['delivery_boy_phone'];

            api_out(['success' => true, 'message' => 'Profile updated.']);
            break;

        case 'profile':
            $id  = delivery_id();
            $row = fetch_row("SELECT id, name, fullname, email, phone, role FROM users WHERE id = ?", [$id]) ?: [];
            $stats = fetch_row(
                "SELECT COUNT(*) c, COALESCE(SUM(total),0) amt FROM orders
                 WHERE (driver_id = ? OR delivery_boy_id = ?) AND status = 'delivered'",
                [$id, $id]
            ) ?: ['c' => 0, 'amt' => 0];
            $recentWa = fetch_all(
                "SELECT recipient, template, message, status, created_at
                 FROM whatsapp_logs ORDER BY id DESC LIMIT 15"
            );
            api_out([
                'success'  => true,
                'profile'  => [
                    'name'   => $row['name'] ?? delivery_name(),
                    'email'  => $row['email'] ?? '',
                    'phone'  => $row['phone'] ?? delivery_my_phone(),
                    'role'   => 'Delivery Agent',
                ],
                'stats'    => ['deliveries' => (int) $stats['c'], 'amount' => (float) $stats['amt']],
                'roster'   => DELIVERY_ROSTER,
                'wa_log'   => $recentWa,
                'server_time' => date('c'),
            ]);
            break;

        // ---------------------------------------------------------
        // Tracking (customer-facing live status)
        // ---------------------------------------------------------
        case 'track':
            $ref = (string) ($_GET['ref'] ?? $_GET['order'] ?? '');
            $tokenParam = trim((string) ($_GET['token'] ?? $_GET['st'] ?? ''));
            if ($ref === '') {
                api_fail('Provide an order number.');
            }
            $stmt = delivery_db()->prepare(
                'SELECT * FROM orders WHERE id = ? OR order_number = ? LIMIT 1'
            );
            $stmt->execute([ctype_digit($ref) ? (int) $ref : 0, $ref]);
            $order = $stmt->fetch();
            if (!$order) {
                api_fail('No order found for "' . $ref . '".', 404);
            }
            $trackOrderId = (int) $order['id'];
            $curUid = $_SESSION['user_id'] ?? null;
            $guestList = array_map('intval', (array) ($_SESSION['ksr_guest_orders'] ?? []));
            $trackAuth = ($curUid !== null && (int) ($order['user_id'] ?? 0) === (int) $curUid)
                || in_array($trackOrderId, $guestList, true)
                || !empty($_SESSION['admin_logged_in'])
                || !empty($_SESSION['admin_auth_id'])
                || !empty($_SESSION['delivery_boy_id'])
                || !empty($_SESSION['delivery_logged_in'])
                || !empty($_SESSION['verified_tracking_' . $trackOrderId]);

            if (!$trackAuth && $tokenParam !== '') {
                require_once __DIR__ . '/../payment-core/SecurityManager.php';
                $trackSecret = '';
                foreach (['KSR_STATUS_TOKEN_SECRET', 'APP_SECRET', 'KSR_HMAC_SECRET', 'RAZORPAY_KEY_SECRET', 'KSR_INTERNAL_API_KEY'] as $ek) {
                    $ev = getenv($ek);
                    if ($ev !== false && trim($ev) !== '') {
                        $trackSecret = trim($ev);
                        break;
                    }
                }
                if ($trackSecret === '') {
                    $trackSecret = hash_hmac('sha256', (string) (realpath(__DIR__ . '/..') ?: __DIR__), 'ksr-delivery-tracking-hmac-v1');
                }
                $trackAuth = hash_equals(hash_hmac('sha256', (string) $order['order_number'], $trackSecret), $tokenParam)
                    || \KsrPay\SecurityManager::validateStatusToken($tokenParam, (string) $order['order_number'], $trackOrderId);
            }

            if (!$trackAuth) {
                api_fail('Verification required to view tracking details.', 403);
            }
            $agentName = '—';
            $agentPhone = '';
            if (!empty($order['driver_id'])) {
                $a = fetch_row('SELECT name, phone FROM users WHERE id = ?', [(int) $order['driver_id']]);
                if ($a) {
                    $agentName  = (string) $a['name'];
                    $agentPhone = (string) $a['phone'];
                }
            }
            $timeline = fetch_all(
                'SELECT status, notes, created_at FROM order_timeline WHERE order_id = ? ORDER BY created_at ASC',
                [(int) $order['id']]
            );
            api_out([
                'success' => true,
                'order'   => [
                    'id'            => (int) $order['id'],
                    'order_number'  => $order['order_number'],
                    'status'        => $order['status'],
                    'name'          => $order['name'],
                    'address'       => trim(($order['address'] ?? '') . ', ' . ($order['city'] ?? '')),
                    'total'         => (float) $order['total'],
                    'payment_method' => $order['payment_method'],
                    'placed_at'     => $order['placed_at'] ?? $order['created_at'],
                    'delivered_at'  => $order['delivered_at'],
                    'agent_name'    => $agentName,
                    'agent_phone'   => $agentPhone,
                ],
                'timeline' => $timeline,
                'server_time' => date('c'),
            ]);
            break;

        // ---------------------------------------------------------
        // Idle ping (keeps the session alive + returns unread count)
        // ---------------------------------------------------------
        case 'ping':
            api_out([
                'success' => true,
                'unread'  => delivery_unread_count(),
                'open'    => delivery_open_orders_count(delivery_id()),
                'server_time' => date('c'),
            ]);
            break;

        default:
            api_fail('Unknown action: ' . $action);
    }
} catch (Throwable $e) {
    error_log('delivery/api error: ' . $e->getMessage());
    api_fail('Internal server error.', 500);
}

// ============================================================
// Helpers
// ============================================================

function scalar(PDO $pdo, string $sql, array $params = [])
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $v = $stmt->fetchColumn();
    return $v === false ? 0 : $v;
}

function fetch_all(string $sql, array $params = []): array
{
    $stmt = delivery_db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function fetch_row(string $sql, array $params = []): ?array
{
    $stmt = delivery_db()->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

function status_filter_map(string $filter): array
{
    $map = [
        'pending'   => ['pending', 'confirmed'],
        'accepted'  => ['accepted'],
        'picked'    => ['picked_up'],
        'out'       => ['in_transit'],
        'delivered' => ['delivered'],
        'cancelled' => ['cancelled'],
    ];
    return $map[$filter] ?? [];
}

function delivery_status_buckets(): array
{
    return [
        'pending'   => 'Pending',
        'accepted'  => 'Accepted',
        'picked'    => 'Picked Up',
        'out'       => 'Out',
        'delivered' => 'Delivered',
        'cancelled' => 'Cancelled',
    ];
}

function bucket_matches(string $bucket, string $status): bool
{
    $m = status_filter_map($bucket);
    return in_array($status, $m, true);
}

function earnings_range(string $range): array
{
    switch ($range) {
        case 'today':
            return [date('Y-m-d'), date('Y-m-d'), 'Today'];
        case 'month':
            return [date('Y-m-01'), date('Y-m-d'), 'This Month'];
        case 'all':
            return ['1970-01-01', date('Y-m-d'), 'All Time'];
        case 'week':
        default:
            return [date('Y-m-d', strtotime('-6 day')), date('Y-m-d'), 'Last 7 Days'];
    }
}

function set_order_agent(int $orderId, int $agentId): void
{
    $stmt = delivery_db()->prepare(
        'UPDATE orders SET driver_id = ?, delivery_boy_id = ? WHERE id = ?'
    );
    $stmt->execute([$agentId, $agentId, $orderId]);
}

function set_order_status(int $orderId, string $status, ?int $by, string $note = ''): void
{
    $pdo = delivery_db();
    $nowSql = ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') ? "datetime('now')" : 'NOW()';
    $pdo->prepare('UPDATE orders SET status = ? WHERE id = ?')->execute([$status, $orderId]);
    try {
        $pdo->prepare("INSERT INTO order_timeline (order_id, status, notes, created_by, created_at) VALUES (?, ?, ?, ?, {$nowSql})")
            ->execute([$orderId, $status, $note, $by]);
    } catch (Throwable $e) {
        error_log('timeline insert: ' . $e->getMessage());
    }
}

function mark_delivered(int $orderId, int $agentId): void
{
    $pdo = delivery_db();
    $nowSql = ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') ? "datetime('now')" : 'NOW()';
    $pdo->prepare("UPDATE orders SET status = 'delivered', delivered_at = {$nowSql} WHERE id = ?")
        ->execute([$orderId]);

    // COD collected
    try {
        $pdo->prepare(
            "UPDATE payments SET status = 'cod_collected', collected_at = {$nowSql}, collected_by = ?, collected_amount = amount
             WHERE order_id = ? AND method = 'cod' AND status <> 'cod_collected'"
        )->execute([delivery_name(), $orderId]);
    } catch (Throwable $e) {
        // payments may not have a row — fine
    }

    try {
        $pdo->prepare(
            "INSERT INTO order_delivery (order_id, delivery_user_id, delivery_time) VALUES (?, ?, {$nowSql})"
        )->execute([$orderId, $agentId]);
    } catch (Throwable $e) {
        // duplicate delivery row — ignore
    }
}

function delivery_resolve_qr_path(array $upiCfg): string
{
    $rel = trim((string) ($upiCfg['qr_image_path'] ?? ''));
    if ($rel === '') {
        return '';
    }
    $norm = '/' . ltrim($rel, '/');
    return is_file(__DIR__ . '/..' . $norm) ? $norm : '';
}

function delivery_customer_confirm_message(array $order, string $agentName, string $agentPhone, string $invoiceUrl): string
{
    $totalAmt = number_format((float) ($order['net_amount'] ?? $order['total'] ?? 0), 2);
    $payMethod = strtoupper(str_replace('_', ' ', (string) ($order['payment_method'] ?? 'COD')));
    $payStatus = strtolower((string) ($order['payment_status'] ?? 'pending'));
    $payText = in_array($payStatus, ['paid', 'success', 'cod_collected'], true)
        ? "{$payMethod} (PAID)"
        : "{$payMethod} (Collect ₹{$totalAmt} on delivery via Cash / QR / UPI)";

    return implode("\n", array_filter([
        '*KSR GURU JI — Order Confirmed!*',
        '',
        'Hello *' . ($order['name'] ?? 'Customer') . '*, your order *' . ($order['order_number'] ?? ('#' . ($order['id'] ?? ''))) . '* has been accepted and is being prepared for delivery.',
        'Total Amount: *₹' . $totalAmt . '*',
        'Payment: ' . $payText,
        'Delivery Partner: *' . $agentName . '*' . ($agentPhone !== '' ? " ({$agentPhone})" : ''),
        $invoiceUrl !== '' ? 'Invoice Copy: ' . $invoiceUrl : '',
        '',
        'Thank you for choosing KSR GURU JI!',
    ]));
}

function load_order(int $orderId): ?array
{
    $pdo = delivery_db();
    $row = fetch_row(
        'SELECT * FROM orders WHERE id = ?',
        [$orderId]
    );
    if (!$row) {
        return null;
    }
    $row['items'] = fetch_all(
        'SELECT id, product_name, quantity, price, total FROM order_items WHERE order_id = ?',
        [$orderId]
    );
    $row['timeline'] = fetch_all(
        'SELECT status, notes, created_at FROM order_timeline WHERE order_id = ? ORDER BY created_at ASC',
        [$orderId]
    );
    $row['payment'] = fetch_row(
        'SELECT method, status, amount, transaction_id FROM payments WHERE order_id = ? ORDER BY id DESC LIMIT 1',
        [$orderId]
    );
    try {
        $row['payment_tx'] = fetch_row(
            'SELECT payment_id, method, status, amount_paise, customer_utr, bank_confirmed_ref FROM payment_transactions WHERE order_id = ? ORDER BY id DESC LIMIT 1',
            [$orderId]
        );
    } catch (Throwable $ignore) {
        $row['payment_tx'] = null;
    }
    if (!empty($row['driver_id'])) {
        $a = fetch_row('SELECT name, phone FROM users WHERE id = ?', [(int) $row['driver_id']]);
        $row['agent_name']  = $a['name'] ?? '—';
        $row['agent_phone'] = $a['phone'] ?? '';
    } else {
        $row['agent_name']  = 'Unassigned';
        $row['agent_phone'] = '';
    }

    $upiCfg = function_exists('getUpiConfig') ? getUpiConfig($pdo) : [
        'upi_id' => '',
        'merchant_name' => 'KSR GURU JI',
        'qr_image_path' => '',
    ];
    $upiId = (string) ($upiCfg['upi_id'] ?? '');
    $upiName = (string) ($upiCfg['merchant_name'] ?? 'KSR GURU JI');
    $amt = number_format((float) ($row['net_amount'] ?? $row['total'] ?? 0), 2, '.', '');

    $row['upi_id'] = $upiId;
    $row['upi_merchant'] = $upiName;
    $row['qr_image_path'] = ($upiId !== '') ? delivery_resolve_qr_path($upiCfg) : '';
    $row['upi_deep_link'] = ($upiId !== '')
        ? ('upi://pay?pa=' . rawurlencode($upiId)
            . '&pn=' . rawurlencode($upiName)
            . '&am=' . $amt
            . '&tn=' . rawurlencode('Order ' . ($row['order_number'] ?? $orderId))
            . '&cu=INR')
        : '';
    $row['invoice_url'] = function_exists('ksr_invoice_url') ? ksr_invoice_url($row, true) : '';
    $row['invoice_rel_url'] = function_exists('ksr_invoice_url') ? ksr_invoice_url($row, false) : '';

    $confirmText = delivery_customer_confirm_message(
        $row,
        (string) ($row['agent_name'] !== 'Unassigned' ? $row['agent_name'] : delivery_name()),
        (string) ($row['agent_phone'] ?: delivery_my_phone()),
        $row['invoice_url']
    );
    $row['whatsapp_confirm_link'] = delivery_wa_link((string) ($row['phone'] ?? ''), $confirmText);

    return $row;
}

/** Tell the other two agents about this order. */
function broadcast_others(int $orderId, string $exceptName): void
{
    $order = load_order($orderId);
    if (!$order) {
        return;
    }
    $msg = '📦 ' . ($order['order_number'] ?? '') . ' taken by ' . $exceptName
        . ' — status ' . delivery_status_meta((string) $order['status'])['label'];
    foreach (DELIVERY_ROSTER as $boy) {
        if (strcasecmp($boy['name'], $exceptName) === 0) {
            continue;
        }
        delivery_send_whatsapp($boy['phone'], $msg, 'order_claimed');
    }
}

// ============================================================
// Login
// ============================================================
function handle_login(): void
{
    $identifier = trim((string) ($_POST['identifier'] ?? ''));
    $password   = (string) ($_POST['password'] ?? '');

    if ($identifier === '' || $password === '') {
        api_fail('Enter your phone/email and password.');
    }

    $pdo  = delivery_db();
    $stmt = $pdo->prepare(
        "SELECT id, name, fullname, email, phone, password
         FROM users
         WHERE role = 'delivery' AND (phone = ? OR email = ?)
         LIMIT 1"
    );
    $stmt->execute([$identifier, $identifier]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, (string) $user['password'])) {
        api_fail('Invalid credentials.');
    }

    $name = (string) ($user['name'] ?: $user['fullname'] ?: 'Delivery Agent');
    delivery_login((int) $user['id'], $name, (string) $user['phone'], (string) $user['email']);

    api_out([
        'success' => true,
        'agent'   => ['name' => $name, 'phone' => (string) $user['phone']],
        'message' => 'Welcome, ' . $name . '!',
    ]);
}
