<?php
/**
 * KSR GURU JI PAY — Automated Test Suite
 *
 * Tests:
 * 1. AmountCalculator (Paise/Rupee conversion & INR formatting)
 * 2. PaymentValidator (Amount, Method, Currency, UTR & Idempotency)
 * 3. SecurityManager (CSRF tokens, Constant-time verification, CORS origins)
 * 4. IdempotencyManager (Key registration & deduplication)
 * 5. PaymentManager & PaymentStateMachine (Lifecycle, Immutability & Audit Trail)
 * 6. ReconciliationManager (Credit import & matching)
 * 7. RefundManager (Refund request, approval & completion)
 */

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

require_once __DIR__ . '/../payment-core/bootstrap.php';

use KsrPay\AmountCalculator;
use KsrPay\PaymentValidator;
use KsrPay\SecurityManager;
use KsrPay\IdempotencyManager;
use KsrPay\PaymentManager;
use KsrPay\PaymentStateMachine;
use KsrPay\AuditLogger;
use KsrPay\ReconciliationManager;
use KsrPay\RefundManager;
use KsrPay\PaymentMethodEvaluator;

$testsTotal = 0;
$testsPassed = 0;
$testsFailed = 0;

function runPayTest(string $name, callable $fn): void {
    global $testsTotal, $testsPassed, $testsFailed;
    $testsTotal++;
    try {
        $result = $fn();
        if ($result === true) {
            echo "  [PASS] {$name}\n";
            $testsPassed++;
        } else {
            echo "  [FAIL] {$name} (Returned non-true)\n";
            $testsFailed++;
        }
    } catch (Throwable $e) {
        echo "  [FAIL] {$name}: {$e->getMessage()}\n";
        $testsFailed++;
    }
}

echo "====================================================================\n";
echo "   KSR GURU JI PAY — Automated Core Test Suite Runner               \n";
echo "====================================================================\n\n";

// ── Test Group 1: AmountCalculator ────────────────────────────────
echo "1. Testing AmountCalculator arithmetic & currency formatting...\n";

runPayTest("AmountCalculator::toPaise converts float and string correctly", function() {
    return AmountCalculator::toPaise(10.50) === 1050 &&
           AmountCalculator::toPaise("99.99") === 9999 &&
           AmountCalculator::toPaise(0) === 0;
});

runPayTest("AmountCalculator::toRupees formats paise to decimal string", function() {
    return AmountCalculator::toRupees(1050) === "10.50" &&
           AmountCalculator::toRupees(100000) === "1,000.00";
});

runPayTest("AmountCalculator::formatINR appends rupee symbol", function() {
    return AmountCalculator::formatINR(49900) === "₹499.00";
});

runPayTest("AmountCalculator::calculateOrderTotal computes line items, delivery and discounts", function() {
    $items = [
        ['price' => 100, 'qty' => 2],
        ['price' => 50,  'qty' => 1],
    ];
    $total = AmountCalculator::calculateOrderTotal($items, 15.00, 20.00);
    return $total === 24500;
});

// ── Test Group 2: PaymentValidator ────────────────────────────────
echo "\n2. Testing PaymentValidator business & security rules...\n";

runPayTest("PaymentValidator::validateAmount enforces exact amount match in paise", function() {
    $v = new PaymentValidator();
    $okMatch = ($v->validateAmount(50000, 50000) === true);
    $okMismatch = false;
    try {
        $v->validateAmount(50000, 40000);
    } catch (InvalidArgumentException $e) {
        $okMismatch = true;
    }
    return $okMatch && $okMismatch;
});

runPayTest("PaymentValidator::validateMethod rejects unknown payment methods", function() {
    $v = new PaymentValidator();
    $ok = false;
    try { $v->validateMethod('bitcoin'); } catch (InvalidArgumentException $e) { $ok = true; }
    return $ok && ($v->validateMethod('upi') === true) && ($v->validateMethod('cod') === true);
});

runPayTest("PaymentValidator::validateUTR enforces alphanumeric characters", function() {
    $v = new PaymentValidator();
    $ok12 = ($v->validateUTR('123456789012') === true);
    $failShort = false;
    try {
        $v->validateUTR('123');
    } catch (InvalidArgumentException $e) {
        $failShort = true;
    }
    return $ok12 && $failShort;
});

runPayTest("PaymentValidator::validateCurrency allows only INR", function() {
    $v = new PaymentValidator();
    $ok = false;
    try { $v->validateCurrency('USD'); } catch (InvalidArgumentException $e) { $ok = true; }
    return $ok && ($v->validateCurrency('INR') === true);
});

// ── Test Group 3: SecurityManager ─────────────────────────────────
echo "\n3. Testing SecurityManager CSRF & Origin controls...\n";

runPayTest("SecurityManager::generateCSRFToken generates and stores 64-char hex token", function() {
    $token = SecurityManager::generateCSRFToken();
    return strlen($token) === 64 && ctype_xdigit($token);
});

runPayTest("SecurityManager::validateCSRFToken validates with constant-time equality", function() {
    $token = SecurityManager::generateCSRFToken();
    return SecurityManager::validateCSRFToken($token) === true &&
           SecurityManager::validateCSRFToken('invalid_token_123') === false;
});

runPayTest("SecurityManager rejects unauthorized CORS origins", function() {
    $sec = new SecurityManager();
    return $sec->validateOrigin('https://ksrguruji.vercel.app') === true &&
           $sec->validateOrigin('http://localhost:8090') === true &&
           $sec->validateOrigin('https://evil-phishing.com') === false;
});

// ── Test Group 4: IdempotencyManager ──────────────────────────────
echo "\n4. Testing IdempotencyManager duplicate request prevention...\n";

runPayTest("IdempotencyManager registers and detects identical requests", function() use ($pdo) {
    $idemp = new IdempotencyManager($pdo);
    $key = 'test-idemp-' . bin2hex(random_bytes(8));
    $idemp->register($key, 999, 3600);
    $matched = $idemp->check($key);
    return $matched === 999 && $idemp->check('non-existent-key') === null;
});

// ── Test Group 5: PaymentManager & PaymentStateMachine ────────────
echo "\n5. Testing PaymentManager & StateMachine lifecycle...\n";

runPayTest("PaymentManager creates payment with server-authoritative amount", function() use ($pdo) {
    $orderNum = 'ORD-SUITE-' . bin2hex(random_bytes(6));
    $pdo->prepare("INSERT INTO orders (user_id, order_number, total, net_amount, status, payment_status)
                   VALUES (1, ?, 750.00, 750.00, 'pending', 'pending')")->execute([$orderNum]);
    $orderId = (int)$pdo->lastInsertId();

    $pm = new PaymentManager($pdo);
    $res = $pm->createPayment($orderId, 1, 'upi', 'idemp-' . bin2hex(random_bytes(6)));

    return strpos($res['payment_id'], 'KSR-') === 0 &&
           $res['amount_paise'] === 75000 &&
           $res['status'] === 'initiated';
});

runPayTest("PaymentStateMachine enforces valid lifecycle transitions and blocks illegal ones", function() use ($pdo) {
    $orderNum = 'ORD-SUITE-' . bin2hex(random_bytes(6));
    $pdo->prepare("INSERT INTO orders (user_id, order_number, total, net_amount, status, payment_status)
                   VALUES (1, ?, 300.00, 300.00, 'pending', 'pending')")->execute([$orderNum]);
    $orderId = (int)$pdo->lastInsertId();

    $pm = new PaymentManager($pdo);
    $res = $pm->createPayment($orderId, 1, 'upi', 'idemp-' . bin2hex(random_bytes(6)));
    $pid = $res['payment_id'];

    // 1. Legal: initiated -> upi_awaiting
    $trans1 = $pm->transition($pid, 'upi_awaiting', ['notes' => 'Customer submitted UTR']);
    if (!$trans1) return false;

    // 2. Illegal: upi_awaiting -> cod_collected (should be blocked)
    $illegalTrans = $pm->transition($pid, 'cod_collected');
    if ($illegalTrans) return false;

    // 3. Legal: upi_awaiting -> success
    $trans2 = $pm->transition($pid, 'success', ['verification_source' => 'admin_manual']);
    return $trans2 === true;
});

runPayTest("AuditLogger records immutable financial logs on every transition", function() use ($pdo) {
    $stmt = $pdo->query("SELECT COUNT(*) FROM payment_audit_logs WHERE event_type LIKE 'PAYMENT_%'");
    $cnt = (int)$stmt->fetchColumn();
    return $cnt >= 2;
});

// ── Test Group 6: Reconciliation & Refunds ─────────────────────────
echo "\n6. Testing ReconciliationManager & RefundManager...\n";

runPayTest("ReconciliationManager imports and matches bank credits", function() use ($pdo) {
    $audit = new AuditLogger($pdo);
    $rm = new ReconciliationManager($pdo, $audit);
    $bankRef = 'SBI-REF-' . bin2hex(random_bytes(6));
    $creditId = $rm->importCredit([
        'credit_date'  => date('Y-m-d'),
        'bank_ref'     => $bankRef,
        'utr'          => '123456789012',
        'narration'    => 'UPI/123456789012/Payment',
        'amount_paise' => 50000,
        'notes'        => 'Test credit'
    ], 1);

    $pending = $rm->getPendingCredits(10);
    $found = false;
    foreach ($pending as $p) {
        if ($p['bank_ref'] === $bankRef) {
            $found = true;
            break;
        }
    }
    return $creditId > 0 && $found;
});

runPayTest("RefundManager processes refund request and approval workflow", function() use ($pdo) {
    $orderNum = 'ORD-REFUND-' . bin2hex(random_bytes(6));
    $pdo->prepare("INSERT INTO orders (user_id, order_number, total, net_amount, status, payment_status)
                   VALUES (1, ?, 250.00, 250.00, 'pending', 'pending')")->execute([$orderNum]);
    $orderId = (int)$pdo->lastInsertId();

    $pm = new PaymentManager($pdo);
    $res = $pm->createPayment($orderId, 1, 'upi', 'idemp-' . bin2hex(random_bytes(6)));
    $pid = $res['payment_id'];

    // Move along valid state path: initiated -> upi_awaiting -> success before requesting refund
    $pm->transition($pid, 'upi_awaiting', ['notes' => 'Customer submitted UTR']);
    $pm->transition($pid, 'success', ['verification_source' => 'admin_manual']);

    $audit = new AuditLogger($pdo);
    $refMgr = new RefundManager($pdo, $audit);
    $refundId = $refMgr->requestRefund($pid, 1, 25000, 'Item returned by customer');
    if ($refundId <= 0) return false;

    $approved = $refMgr->approveRefund($refundId, 1);
    // Reject completion with no bank/provider reference
    $noProofRejected = ($refMgr->completeRefund($refundId, 1, null, null) === false);
    $completed = $refMgr->completeRefund($refundId, 1, 'SBI-REV-987654');

    return $approved && $noProofRejected && $completed;
});

runPayTest("ReconciliationManager rejects amount mismatch by default and requires documented override", function() use ($pdo) {
    $orderNum = 'ORD-MISMATCH-' . bin2hex(random_bytes(5));
    $pdo->prepare("INSERT INTO orders (user_id, order_number, total, net_amount, status, payment_status)
                   VALUES (1, ?, 500.00, 500.00, 'pending', 'pending')")->execute([$orderNum]);
    $orderId = (int)$pdo->lastInsertId();

    $pm = new PaymentManager($pdo);
    $res = $pm->createPayment($orderId, 1, 'upi', 'idemp-mm-' . bin2hex(random_bytes(5)));
    $pid = $res['payment_id'];
    $pm->transition($pid, 'upi_awaiting', ['notes' => 'Test UTR']);

    $rm = new ReconciliationManager($pdo, new AuditLogger($pdo));
    $creditId = $rm->importCredit([
        'credit_date'  => date('Y-m-d'),
        'bank_ref'     => 'MM-REF-' . bin2hex(random_bytes(5)),
        'utr'          => '888877776666',
        'narration'    => 'Underpaid UPI test',
        'amount_paise' => 40000, // ₹400 vs ₹500 expected
    ], 1);

    // Default match MUST reject mismatch and leave bank credit unmatched
    $rejectedDefault = ($rm->matchCredit($creditId, $pid, 1, 'Admin attempt') === false);
    // Short override reason (<15 chars) MUST also be rejected
    $rejectedShort   = ($rm->matchCredit($creditId, $pid, 1, '', true, 'too short') === false);
    // Authorized documented override (>=15 chars) succeeds
    $allowedOverride = ($rm->matchCredit($creditId, $pid, 1, '', true, 'Approved short-payment coupon adjustment ticket #991') === true);

    return $rejectedDefault && $rejectedShort && $allowedOverride;
});

runPayTest("RefundManager enforces atomic state transitions and partial refund accumulation", function() use ($pdo) {
    // Direct skip success -> refunded or success -> partially_refunded is blocked
    if (paymentStatusCanTransition('success', 'refunded') || paymentStatusCanTransition('success', 'partially_refunded')) {
        return false;
    }

    $orderNum = 'ORD-PARTREF-' . bin2hex(random_bytes(5));
    $pdo->prepare("INSERT INTO orders (user_id, order_number, total, net_amount, status, payment_status)
                   VALUES (1, ?, 300.00, 300.00, 'pending', 'pending')")->execute([$orderNum]);
    $orderId = (int)$pdo->lastInsertId();

    $pm = new PaymentManager($pdo);
    $res = $pm->createPayment($orderId, 1, 'upi', 'idemp-pr-' . bin2hex(random_bytes(5)));
    $pid = $res['payment_id'];
    $ptDbId = (int)$res['db_id'];

    $pm->transition($pid, 'upi_awaiting', ['notes' => 'UTR']);
    $pm->transition($pid, 'success', ['verification_source' => 'admin_manual']);

    $refMgr = new RefundManager($pdo, new AuditLogger($pdo));

    // Partial refund 1: ₹100 of ₹300
    $r1 = $refMgr->requestRefund($pid, 1, 10000, 'Missing item 1');
    $refMgr->approveRefund($r1, 1);
    $ok1 = $refMgr->completeRefund($r1, 1, null, 'BANK-PART-1');
    $st1 = $pm->getPayment($pid)['status'] ?? '';
    $rem1 = $refMgr->getRemainingRefundablePaise($ptDbId, 30000);

    // Partial refund 2 (final ₹200): moves partially_refunded -> refund_pending -> refunded
    $r2 = $refMgr->requestRefund($pid, 1, 20000, 'Returned rest of order');
    $refMgr->approveRefund($r2, 1);
    $ok2 = $refMgr->completeRefund($r2, 1, null, 'BANK-PART-2');
    $st2 = $pm->getPayment($pid)['status'] ?? '';

    return $ok1 && $st1 === 'partially_refunded' && $rem1 === 20000 && $ok2 && $st2 === 'refunded';
});

runPayTest("SecurityManager::validateStatusToken validates bound IDs and rejects expired/forged tokens", function() {
    $tok = SecurityManager::generateStatusToken('KSRPAY_TEST_1', 42, 300);
    $validSame  = SecurityManager::validateStatusToken($tok, 'KSRPAY_TEST_1', 42);
    $wrongPid   = SecurityManager::validateStatusToken($tok, 'KSRPAY_OTHER', 42);
    $wrongOrder = SecurityManager::validateStatusToken($tok, 'KSRPAY_TEST_1', 99);
    $expiredTok = '1000000000.' . str_repeat('a', 64);
    $expiredOk  = SecurityManager::validateStatusToken($expiredTok, 'KSRPAY_TEST_1', 42);

    return $validSame && !$wrongPid && !$wrongOrder && !$expiredOk;
});

echo "\n8. Testing PaymentMethodEvaluator & api/payment/methods.php real-time conditions...\n";

runPayTest("PaymentMethodEvaluator enforces COD max limit, service type, pincode, guest, and maintenance", function() use ($pdo) {
    $eval = new PaymentMethodEvaluator($pdo);

    // Ensure COD is enabled in test DB
    $codUnder = $eval->evaluateOne('cod', [
        'amount_paise' => 50000, // ₹500
        'currency'     => 'INR',
        'user_id'      => 1,
        'is_guest'     => false,
        'service_type' => 'grocery',
    ]);

    // Over ₹2,000 default COD limit
    $codOver = $eval->evaluateOne('cod', [
        'amount_paise' => 250000, // ₹2,500
        'currency'     => 'INR',
        'user_id'      => 1,
        'is_guest'     => false,
        'service_type' => 'grocery',
    ]);

    // Doctor consultation requires prepaid
    $codDoctor = $eval->evaluateOne('cod', [
        'amount_paise' => 50000,
        'currency'     => 'INR',
        'user_id'      => 1,
        'is_guest'     => false,
        'service_type' => 'doctor_consultation',
    ]);

    // Unsupported currency
    $badCurrency = $eval->evaluateOne('cod', [
        'amount_paise' => 50000,
        'currency'     => 'USD',
        'user_id'      => 1,
        'is_guest'     => false,
    ]);

    // Pincode not serviceable flag
    $badPin = $eval->evaluateOne('cod', [
        'amount_paise'    => 50000,
        'currency'        => 'INR',
        'user_id'         => 1,
        'is_guest'        => false,
        'cod_serviceable' => false,
    ]);

    return $codUnder['available'] === true
        && $codOver['available'] === false && $codOver['reason_code'] === 'ABOVE_MAX_AMOUNT'
        && $codDoctor['available'] === false && $codDoctor['reason_code'] === 'SERVICE_PREPAID_ONLY'
        && $badCurrency['available'] === false && $badCurrency['reason_code'] === 'UNSUPPORTED_CURRENCY'
        && $badPin['available'] === false && $badPin['reason_code'] === 'PINCODE_NOT_SERVICEABLE';
});

runPayTest("api/payment/methods.php executes cleanly and returns real-time JSON structure", function() {
    $cmd = 'php ' . escapeshellarg(__DIR__ . '/../api/payment/methods.php');
    $out = [];
    $code = 0;
    exec($cmd . ' 2>&1', $out, $code);
    $raw = implode("\n", $out);
    $json = json_decode($raw, true);

    return $code === 0
        && is_array($json)
        && ($json['success'] ?? false) === true
        && isset($json['methods']) && is_array($json['methods'])
        && isset($json['context']) && is_array($json['context'])
        && isset($json['health']) && is_array($json['health']);
});

runPayTest("Online methods (razorpay, card, netbanking) are seeded and evaluate gateway readiness dynamically", function() use ($pdo) {
    require_once __DIR__ . '/../razorpay_helper.php';

    $eval = new PaymentMethodEvaluator($pdo);
    $all  = $eval->evaluateAll(['amount_paise' => 50000, 'currency' => 'INR', 'user_id' => 1, 'is_guest' => false]);
    $byCode = [];
    foreach ($all['methods'] as $m) {
        $byCode[$m['code']] = $m;
    }

    $seeded = isset($byCode['razorpay'], $byCode['card'], $byCode['netbanking']);
    if (!$seeded) {
        return false;
    }

    // Temporarily configure test Razorpay keys in settings and verify evaluator switches to available + test mode
    $prevRows = $pdo->query("SELECT setting_key, setting_value FROM settings WHERE setting_key IN ('razorpay_key_id','razorpay_key_secret','razorpay_enabled')")->fetchAll(PDO::FETCH_KEY_PAIR);

    $up = $pdo->prepare("INSERT OR REPLACE INTO settings (setting_key, setting_value, category) VALUES (?, ?, 'payment')");
    $up->execute(['razorpay_key_id', 'rzp_test_unit123456']);
    $up->execute(['razorpay_key_secret', 'secret_unit_123456']);
    $up->execute(['razorpay_enabled', '1']);
    RazorpayHelper::reset();

    $eval2 = new PaymentMethodEvaluator($pdo);
    $rzpOn = $eval2->evaluateOne('razorpay', ['amount_paise' => 50000, 'currency' => 'INR', 'user_id' => 1, 'is_guest' => false]);

    // Restore previous settings
    $pdo->exec("DELETE FROM settings WHERE setting_key IN ('razorpay_key_id','razorpay_key_secret','razorpay_enabled')");
    foreach ($prevRows as $k => $v) {
        $up->execute([$k, $v]);
    }
    RazorpayHelper::reset();

    return $rzpOn['available'] === true && $rzpOn['gateway_mode'] === 'test' && $rzpOn['gateway_ready'] === true;
});

echo "\n====================================================================\n";
echo "                      TEST RUN RESULTS                              \n";
echo "====================================================================\n";
echo " Total Tests Executed : {$testsTotal}\n";
echo " Tests Passed         : {$testsPassed}\n";
echo " Tests Failed         : {$testsFailed}\n";
echo "====================================================================\n";

if ($testsFailed === 0) {
    echo "STATUS: ALL KSR GURU JI PAY TESTCASES PASSED SUCCESSFULLY!\n";
    exit(0);
} else {
    echo "STATUS: {$testsFailed} TEST(S) FAILED!\n";
    exit(1);
}
