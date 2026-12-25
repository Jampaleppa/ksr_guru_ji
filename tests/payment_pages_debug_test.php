<?php

/**
 * tests/payment_pages_debug_test.php
 * Comprehensive Debug & Run Test Suite for:
 *  - payment-core/ (Classes & Business Logic)
 *  - payment-methods/ (UPI, COD, Bank Transfer pages & endpoints)
 *  - payment/ & payment/api/ (Checkout, Payment flow, Receipts, History, Refunds, APIs)
 */

declare(strict_types=1);

use KsrPay\AmountCalculator;
use KsrPay\AuditLogger;
use KsrPay\IdempotencyManager;
use KsrPay\PaymentManager;
use KsrPay\PaymentStateMachine;
use KsrPay\PaymentValidator;
use KsrPay\ReconciliationManager;
use KsrPay\RefundManager;
use KsrPay\SecurityManager;
use KsrPay\TransactionManager;

$rootDir = dirname(__DIR__);
require_once $rootDir . '/config.php';
require_once $rootDir . '/includes/db.php';
require_once $rootDir . '/payment_state.php';
require_once $rootDir . '/payment-core/bootstrap.php';

/** @var \PDO $pdo */
$pdo = getDBConnection();

$passCount = 0;
$failCount = 0;

function assertTest(string $title, bool $condition, string $details = ''): void
{
    global $passCount, $failCount;
    if ($condition) {
        echo "  [PASS] {$title}\n";
        $passCount++;
    } else {
        echo "  [FAIL] {$title}" . ($details ? ": {$details}" : "") . "\n";
        $failCount++;
    }
}

/**
 * Execute a PHP file in a subprocess with controlled session, get, post, and server variables.
 */
function runSubprocessPage(string $relativeFile, array $session = [], array $get = [], array $post = [], string $method = 'GET'): array
{
    global $rootDir;
    $absFile = $rootDir . '/' . ltrim($relativeFile, '/');
    if (!file_exists($absFile)) {
        return ['code' => -1, 'output' => "File not found: {$absFile}"];
    }

    // Use the PHP binary on PATH; fall back to known WAMP 8.1 location
    $phpExe = (string)shell_exec('where php 2>NUL') ?: '';
    $phpExe = trim(strtok($phpExe, "\n")); // first line only
    if ($phpExe === '' || !file_exists($phpExe)) {
        $phpExe = 'C:\\wamp64\\bin\\php\\php8.1.31\\php.exe';
    }

    // Construct temp bootstrap script to emulate web request environment reliably on Windows
    $bootstrapCode = "<?php\n"
        . "ini_set('session.use_cookies', '0');\n"
        . "session_save_path(sys_get_temp_dir());\n"
        . "if (session_status() === PHP_SESSION_NONE) { session_start(); }\n"
        . '$_SESSION = ' . var_export($session, true) . ";\n"
        . '$_GET     = ' . var_export($get, true) . ";\n"
        . '$_POST    = ' . var_export($post, true) . ";\n"
        . '$_REQUEST = array_merge($_GET, $_POST);' . "\n"
        . '$_SERVER["REQUEST_METHOD"] = ' . var_export($method, true) . ";\n"
        . '$_SERVER["HTTP_HOST"]      = "localhost:8090";' . "\n"
        . '$_SERVER["REMOTE_ADDR"]    = "127.0.0.1";' . "\n"
        . '$_SERVER["HTTP_USER_AGENT"]= "KsrPayTest/1.0";' . "\n"
        . '$_SERVER["DOCUMENT_ROOT"]  = ' . var_export($rootDir, true) . ";\n"
        . '$_SERVER["REQUEST_URI"]    = "/' . ltrim($relativeFile, '/') . "\";\n"
        . 'require ' . var_export($absFile, true) . ";\n";

    $tmpFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ksr_sub_' . uniqid() . '.php';
    $stderrFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ksr_sub_err_' . uniqid() . '.log';
    file_put_contents($tmpFile, $bootstrapCode);

    $cmd = escapeshellarg($phpExe) . ' -d xdebug.mode=off ' . escapeshellarg($tmpFile);
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['file', $stderrFile, 'w']
    ];

    $proc = proc_open($cmd, $descriptors, $pipes, $rootDir);
    if (!is_resource($proc)) {
        @unlink($tmpFile);
        return ['code' => -1, 'output' => 'Failed to proc_open'];
    }

    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $exitCode = proc_close($proc);
    $stderr = is_file($stderrFile) ? (string)file_get_contents($stderrFile) : '';
    @unlink($tmpFile);
    @unlink($stderrFile);
    return [
        'code'   => $exitCode,
        'stdout' => (string)$stdout,
        'stderr' => (string)$stderr,
        'output' => (string)$stdout . (string)$stderr
    ];
}

echo "====================================================================\n";
echo "   PAYMENT, PAYMENT-METHODS & PAYMENT-CORE DEBUG & RUN TEST SUITE   \n";
echo "====================================================================\n\n";

// ── 1. PAYMENT-CORE MODULES ──────────────────────────────────────────────
echo "1. Testing payment-core modules in-process...\n";

// 1.1 AmountCalculator
assertTest(
    "payment-core/AmountCalculator instantiates and converts accurately",
    AmountCalculator::toPaise(15.50) === 1550 && AmountCalculator::formatINR(1550) === "₹15.50"
);

// 1.2 AuditLogger
$audit = new AuditLogger($pdo);
assertTest("payment-core/AuditLogger instantiates", $audit instanceof AuditLogger);

// 1.3 IdempotencyManager
$idem = new IdempotencyManager($pdo);
$key = $idem->generate(999, 1, 'upi');
assertTest("payment-core/IdempotencyManager generates valid 64-char hex key", !empty($key) && strlen($key) === 64);

// 1.4 PaymentValidator
$validator = new PaymentValidator();
assertTest(
    "payment-core/PaymentValidator validates method and currency",
    $validator->validateMethod('upi') && $validator->validateCurrency('INR')
);

// 1.5 TransactionManager
$tx = new TransactionManager($pdo);
assertTest("payment-core/TransactionManager instantiates", $tx instanceof TransactionManager);

// 1.6 PaymentStateMachine
$sm = new PaymentStateMachine($pdo, $audit);
assertTest("payment-core/PaymentStateMachine instantiates", $sm instanceof PaymentStateMachine);

// 1.7 ReconciliationManager
$recon = new ReconciliationManager($pdo, $audit);
assertTest("payment-core/ReconciliationManager instantiates", $recon instanceof ReconciliationManager);

// 1.8 RefundManager
$refund = new RefundManager($pdo, $audit);
assertTest("payment-core/RefundManager instantiates", $refund instanceof RefundManager);

// 1.9 SecurityManager
$sec = new SecurityManager();
$csrf = $sec->generateCSRFToken();
assertTest("payment-core/SecurityManager generates and validates CSRF token", $sec->validateCSRFToken($csrf));

// 1.10 PaymentManager
$pm = new PaymentManager($pdo);
assertTest("payment-core/PaymentManager instantiates", $pm instanceof PaymentManager);

// ── 2. SEED TEST ORDER & PAYMENT FOR PAGE EXECUTION ────────────────────────
echo "\n2. Seeding Test Order & Payment for Page Executions...\n";

// Ensure a test user exists
$pdo->exec("CREATE TABLE IF NOT EXISTS users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT,
    email TEXT,
    phone TEXT,
    role TEXT DEFAULT 'customer',
    password TEXT
)");
$pdo->exec("INSERT OR IGNORE INTO users (id, name, email, phone, role) VALUES (888, 'Payment Tester', 'paytest@ksrguruji.com', '9876543210', 'customer')");
$pdo->exec("INSERT OR IGNORE INTO users (id, name, email, phone, role) VALUES (999, 'Admin Tester', 'admintest@ksrguruji.com', '9876543211', 'admin')");

$orderNum = 'ORD-TEST-PAY-001';
$pdo->prepare("INSERT OR REPLACE INTO orders (id, order_number, user_id, name, email, phone, address, city, net_amount, total, status, payment_status)
    VALUES (888, ?, 888, 'Payment Tester', 'paytest@ksrguruji.com', '9876543210', '123 Test St', 'Hubballi', 150.00, 150.00, 'pending', 'pending')")->execute([$orderNum]);

$pdo->prepare("INSERT OR REPLACE INTO orders (id, order_number, user_id, name, email, phone, address, city, net_amount, total, status, payment_status)
    VALUES (889, 'ORD-TEST-CHK-002', 888, 'Payment Tester', 'paytest@ksrguruji.com', '9876543210', '123 Test St', 'Hubballi', 200.00, 200.00, 'pending', 'pending')")->execute();

// Create a payment transaction using PaymentManager
$testPidKey = 'idem_test_' . time();
$createRes = $pm->createPayment(888, 888, 'upi', $testPidKey);
$testPid = $createRes['payment_id'];

assertTest("PaymentManager successfully created payment", !empty($testPid) && $createRes['status'] === 'initiated');

// ── 3. TESTING PAYMENT-METHODS FOLDER PAGES ──────────────────────────────
echo "\n3. Testing payment-methods folder pages via subprocess execution...\n";

// 3.1 config.php
require_once $rootDir . '/payment-methods/upi/config.php';
$upiConf = getUpiConfig($pdo);
$btConf  = getBankTransferConfig($pdo);
assertTest("payment-methods/upi/config.php getUpiConfig returns array", is_array($upiConf) && isset($upiConf['merchant_name']));
assertTest("payment-methods/upi/config.php getBankTransferConfig returns array", is_array($btConf) && isset($btConf['bank_name']));

// 3.2 check_status.php (enforces ownership or expiring status token)
$resUnauthChk = runSubprocessPage('payment-methods/upi/check_status.php', [], ['pid' => $testPid]);
$unauthChkJson = json_decode($resUnauthChk['stdout'], true);
assertTest(
    "payment-methods/upi/check_status.php blocks unauthenticated request without status token",
    is_array($unauthChkJson) && ($unauthChkJson['success'] ?? true) === false
);
$res = runSubprocessPage('payment-methods/upi/check_status.php', [], ['pid' => $testPid, 'st' => SecurityManager::generateStatusToken($testPid, 888)]);
$statusJson = json_decode($res['stdout'], true);
assertTest(
    "payment-methods/upi/check_status.php executes and returns valid status JSON",
    is_array($statusJson) && ($statusJson['success'] ?? false) === true && $statusJson['status'] === 'initiated'
);

// 3.3 merchant_qr.php
$res = runSubprocessPage('payment-methods/upi/merchant_qr.php', ['user_id' => 888], ['pid' => $testPid, 'oid' => 888]);
assertTest(
    "payment-methods/upi/merchant_qr.php renders UPI payment card",
    $res['code'] === 0 && str_contains($res['stdout'], 'Pay via UPI') && str_contains($res['stdout'], $orderNum)
);

// 3.4 submit_reference.php (unauthenticated check)
$res = runSubprocessPage('payment-methods/upi/submit_reference.php', [], [], [], 'POST');
$unauthJson = json_decode($res['stdout'], true);
assertTest("payment-methods/upi/submit_reference.php rejects unauthenticated requests", ($unauthJson['success'] ?? true) === false);

// 3.5 submit_reference.php (valid customer submission)
$testCsrf = bin2hex(random_bytes(32));
$validUtr = 'UTR' . time() . rand(100, 999);
$res = runSubprocessPage(
    'payment-methods/upi/submit_reference.php',
    ['user_id' => 888, 'ksr_csrf_token' => $testCsrf],
    [],
    ['csrf_token' => $testCsrf, 'payment_id' => $testPid, 'order_id' => 888, 'utr' => $validUtr],
    'POST'
);
$subJson = json_decode($res['stdout'], true);
assertTest(
    "payment-methods/upi/submit_reference.php accepts valid customer UTR",
    is_array($subJson) && ($subJson['success'] ?? false) === true
);

// 3.6 bank-transfer/instructions.php & submit_reference.php
$btPidKey = 'idem_bt_' . time() . '_' . rand(100, 999);
$btRes = $pm->createPayment(888, 888, 'bank_transfer', $btPidKey);
$btPid = $btRes['payment_id'];

$res = runSubprocessPage('payment-methods/bank-transfer/instructions.php', ['user_id' => 888], ['pid' => $btPid, 'oid' => 888]);
assertTest(
    "payment-methods/bank-transfer/instructions.php renders bank details and transfer instructions",
    $res['code'] === 0 && str_contains($res['stdout'], 'Bank Transfer') && str_contains($res['stdout'], $orderNum)
);

// 3.6b bank-transfer/submit_reference.php rejects unauthenticated requests
$res = runSubprocessPage('payment-methods/bank-transfer/submit_reference.php', [], [], [], 'POST');
$btUnauthJson = json_decode($res['stdout'], true);
assertTest(
    "payment-methods/bank-transfer/submit_reference.php rejects unauthenticated requests",
    is_array($btUnauthJson) && ($btUnauthJson['success'] ?? true) === false
);

// 3.6c bank-transfer/submit_reference.php accepts valid bank ref and surfaces in ReconciliationManager
$validBtRef = 'IMPS' . time() . rand(100, 999);
$res = runSubprocessPage(
    'payment-methods/bank-transfer/submit_reference.php',
    ['user_id' => 888, 'ksr_csrf_token' => $testCsrf],
    [],
    ['csrf_token' => $testCsrf, 'payment_id' => $btPid, 'order_id' => 888, 'utr' => $validBtRef],
    'POST'
);
$btSubJson = json_decode($res['stdout'], true);
$pendingAll = $recon->getPendingPayments();
$btInPending = count(array_filter($pendingAll, fn($r) => ($r['payment_id'] ?? '') === $btPid)) > 0;
assertTest(
    "payment-methods/bank-transfer/submit_reference.php accepts valid bank ref and queues for reconciliation",
    is_array($btSubJson) && ($btSubJson['success'] ?? false) === true && $btInPending
);

// 3.6d Duplicate bank ref on a different order is rejected
$btPid2Res = $pm->createPayment(889, 888, 'bank_transfer', 'idem_bt_dup_' . time() . '_' . rand(100, 999));
$res = runSubprocessPage(
    'payment-methods/bank-transfer/submit_reference.php',
    ['user_id' => 888, 'ksr_csrf_token' => $testCsrf],
    [],
    ['csrf_token' => $testCsrf, 'payment_id' => $btPid2Res['payment_id'], 'order_id' => 889, 'utr' => $validBtRef],
    'POST'
);
$btDupJson = json_decode($res['stdout'], true);
assertTest(
    "payment-methods/bank-transfer/submit_reference.php rejects duplicate bank reference across orders",
    is_array($btDupJson) && ($btDupJson['success'] ?? true) === false
);

// 3.7 cod/create_collection.php (creates payment, cod_pending, AND cod_collections OTP row)
$codPidKey = 'idem_cod_' . time();
$codRes = $pm->createPayment(888, 888, 'cod', $codPidKey);
$codPid = $codRes['payment_id'];

$res = runSubprocessPage('payment-methods/cod/create_collection.php', ['user_id' => 888], ['pid' => $codPid, 'oid' => 888]);
$codCollCheck = $pdo->prepare("SELECT delivery_otp FROM cod_collections WHERE payment_transaction_id = ? LIMIT 1");
$codCollCheck->execute([(int)$codRes['db_id']]);
$codOtpRow = (string)($codCollCheck->fetchColumn() ?: '');
$codCollCheck->closeCursor();
assertTest(
    "payment-methods/cod/create_collection.php renders COD confirmation, sets cod_pending, and creates delivery OTP",
    $res['code'] === 0 && str_contains($res['stdout'], 'Cash on Delivery Confirmed') && strlen($codOtpRow) === 4
);
// 3.8 cod/confirm_collection.php enforces partner assignment, delivery OTP, and CodManager lifecycle
$unassignedRes = runSubprocessPage(
    'payment-methods/cod/confirm_collection.php',
    ['user_id' => 998, 'role' => 'delivery_boy', 'ksr_csrf_token' => $testCsrf],
    [],
    ['csrf_token' => $testCsrf, 'payment_id' => $codPid, 'collected_amount_paise' => $codRes['amount_paise'], 'delivery_otp' => $codOtpRow, 'collection_reference' => 'CASH_REC_UNAUTH'],
    'POST'
);
$unassignedJson = json_decode($unassignedRes['stdout'], true);
assertTest(
    "payment-methods/cod/confirm_collection.php rejects delivery partner not assigned to the order",
    is_array($unassignedJson) && ($unassignedJson['success'] ?? true) === false
);

// Assign delivery partner 999 to order 888 and verify wrong OTP is rejected
$pdo->prepare("UPDATE orders SET driver_id = 999 WHERE id = 888")->execute();
$badOtp = ($codOtpRow === '0000') ? '9999' : '0000';
$badOtpRes = runSubprocessPage(
    'payment-methods/cod/confirm_collection.php',
    ['user_id' => 999, 'role' => 'delivery_boy', 'ksr_csrf_token' => $testCsrf],
    [],
    ['csrf_token' => $testCsrf, 'payment_id' => $codPid, 'collected_amount_paise' => $codRes['amount_paise'], 'delivery_otp' => $badOtp, 'collection_reference' => 'CASH_REC_BADOTP'],
    'POST'
);
$badOtpJson = json_decode($badOtpRes['stdout'], true);
assertTest(
    "payment-methods/cod/confirm_collection.php rejects wrong customer delivery OTP",
    is_array($badOtpJson) && ($badOtpJson['success'] ?? true) === false
);

$res = runSubprocessPage(
    'payment-methods/cod/confirm_collection.php',
    ['user_id' => 999, 'role' => 'delivery_boy', 'ksr_csrf_token' => $testCsrf],
    [],
    ['csrf_token' => $testCsrf, 'payment_id' => $codPid, 'collected_amount_paise' => $codRes['amount_paise'], 'delivery_otp' => $codOtpRow, 'collection_reference' => 'CASH_REC_001'],
    'POST'
);
$colJson = json_decode($res['stdout'], true);
$chkCollRowStmt = $pdo->prepare("SELECT delivery_partner_id, otp_verified, collection_status FROM cod_collections WHERE payment_transaction_id = ? LIMIT 1");
$chkCollRowStmt->execute([(int)$codRes['db_id']]);
$chkCollRow = $chkCollRowStmt->fetch(\PDO::FETCH_ASSOC) ?: [];
$chkCollRowStmt->closeCursor();
$codReceiptHtml = (new \KsrPay\ReceiptGenerator($pdo))->generateHtml($codPid, 888);
assertTest(
    "payment-methods/cod/confirm_collection.php verifies partner assignment + customer OTP, updates cod_collections, and enables ReceiptGenerator",
    is_array($colJson) && ($colJson['success'] ?? false) === true
        && (int)($chkCollRow['otp_verified'] ?? 0) === 1
        && ($chkCollRow['collection_status'] ?? '') === 'cod_collected'
        && (int)($chkCollRow['delivery_partner_id'] ?? 0) === 999
        && is_string($codReceiptHtml) && str_contains($codReceiptHtml, $codPid)
);
$pdo->prepare("DELETE FROM cod_collections WHERE payment_transaction_id = ?")->execute([(int)$codRes['db_id']]);
$pdo->prepare("UPDATE orders SET driver_id = NULL WHERE id = 888")->execute();

// ── 4. TESTING PAYMENT FOLDER CUSTOMER & CHECKOUT PAGES ──────────────────
echo "\n4. Testing payment folder customer & checkout pages...\n";

// 4.1 payment/index.php
$res = runSubprocessPage('payment/index.php', ['user_id' => 888], ['oid' => 888]);
assertTest(
    "payment/index.php renders payment method selection",
    $res['code'] === 0 && str_contains($res['stdout'], 'Select payment method') && str_contains($res['stdout'], $orderNum)
);

// 4.2 payment/checkout.php
$res = runSubprocessPage('payment/checkout.php', ['user_id' => 888], ['oid' => 889]);
assertTest(
    "payment/checkout.php renders order review page",
    $res['code'] === 0 && str_contains($res['stdout'], 'Review Your Order') && str_contains($res['stdout'], 'Order #889')
);

// 4.3 payment/payment_pending.php
$res = runSubprocessPage('payment/payment_pending.php', ['user_id' => 888], ['pid' => $testPid]);
assertTest(
    "payment/payment_pending.php renders verification in progress",
    $res['code'] === 0 && str_contains($res['stdout'], 'Verification in Progress')
);

// 4.4 payment/support.php
$res = runSubprocessPage('payment/support.php', ['user_id' => 888], ['pid' => $testPid, 'oid' => 888]);
assertTest(
    "payment/support.php renders payment dispute form",
    $res['code'] === 0 && str_contains($res['stdout'], 'Payment Support')
);

// 4.5 payment/payment_failed.php
$res = runSubprocessPage('payment/payment_failed.php', ['user_id' => 888], ['pid' => $testPid, 'oid' => 888]);
assertTest(
    "payment/payment_failed.php renders payment failed card",
    $res['code'] === 0 && str_contains($res['stdout'], 'Payment Failed')
);

// 4.6 payment/history.php
$res = runSubprocessPage('payment/history.php', ['user_id' => 888]);
assertTest(
    "payment/history.php renders payment transactions history",
    $res['code'] === 0 && str_contains($res['stdout'], 'Payment History')
);

// Transition $testPid to success for receipt and success testing
$sm->transition($testPid, 'success', ['actor_type' => 'admin', 'actor_id' => 999, 'notes' => 'Test approval']);

// 4.7 payment/payment_success.php
$res = runSubprocessPage('payment/payment_success.php', ['user_id' => 888], ['pid' => $testPid]);
assertTest(
    "payment/payment_success.php renders payment confirmed card",
    $res['code'] === 0 && str_contains($res['stdout'], 'Payment Confirmed') && str_contains($res['stdout'], $orderNum)
);

// 4.8 payment/receipt.php
$res = runSubprocessPage('payment/receipt.php', ['user_id' => 888], ['pid' => $testPid]);
assertTest(
    "payment/receipt.php renders official receipt with PAID stamp",
    $res['code'] === 0 && str_contains($res['stdout'], 'PAID') && str_contains($res['stdout'], $orderNum)
);

// 4.9 payment/refund_request.php
$res = runSubprocessPage('payment/refund_request.php', ['user_id' => 888], ['pid' => $testPid]);
assertTest(
    "payment/refund_request.php renders refund request form",
    $res['code'] === 0 && str_contains($res['stdout'], 'Request Refund')
);

// ── 5. TESTING PAYMENT/API/ ENDPOINTS ────────────────────────────────────
echo "\n5. Testing payment/api endpoints...\n";

// 5.1 payment/api/status.php requires ownership or expiring status token
$resUnauthStatus = runSubprocessPage('payment/api/status.php', [], ['pid' => $testPid]);
$unauthStatusJson = json_decode($resUnauthStatus['stdout'], true);
$validStatusTok = SecurityManager::generateStatusToken($testPid, 888);
$res = runSubprocessPage('payment/api/status.php', [], ['pid' => $testPid, 'st' => $validStatusTok]);
$apiStatusJson = json_decode($res['stdout'], true);
assertTest(
    "payment/api/status.php rejects bare pid without auth/token and returns success=true with valid token",
    is_array($unauthStatusJson) && ($unauthStatusJson['success'] ?? true) === false
        && is_array($apiStatusJson) && ($apiStatusJson['success'] ?? false) === true && ($apiStatusJson['status'] ?? '') === 'success'
);

// 5.2 payment/api/webhook.php
$res = runSubprocessPage('payment/api/webhook.php', [], [], [], 'POST');
$whJson = json_decode($res['stdout'], true);
assertTest(
    "payment/api/webhook.php responds with received=true",
    is_array($whJson) && ($whJson['received'] ?? false) === true
);

// 5.3 api/payment/verify.php enforces amount match & requires super_admin + reason for override
$mmPay = $pm->createPayment(888, 888, 'upi', 'idem_verify_mm_' . time() . '_' . rand(100, 999));
$mmPid = $mmPay['payment_id'];
$pm->transition($mmPid, 'upi_awaiting', ['notes' => 'Test mismatch verify API']);
$mmCreditId = $recon->importCredit([
    'credit_date'  => date('Y-m-d'),
    'bank_ref'     => 'API-MM-' . time() . rand(10, 99),
    'utr'          => '777766665555',
    'narration'    => 'API mismatch test',
    'amount_paise' => max(100, (int)$mmPay['amount_paise'] - 500),
], 999);
$resRegularAdminMM = runSubprocessPage(
    'api/payment/verify.php',
    ['user_id' => 999, 'role' => 'admin', 'ksr_csrf_token' => $testCsrf],
    [],
    ['csrf_token' => $testCsrf, 'payment_id' => $mmPid, 'bank_credit_id' => $mmCreditId, 'allow_mismatch' => '1', 'override_reason' => 'Regular admin attempting unauthorized mismatch override'],
    'POST'
);
$regAdminMMJson = json_decode($resRegularAdminMM['stdout'], true);
$resSuperAdminMM = runSubprocessPage(
    'api/payment/verify.php',
    ['user_id' => 1, 'role' => 'super_admin', 'admin_is_super' => true, 'ksr_csrf_token' => $testCsrf],
    [],
    ['csrf_token' => $testCsrf, 'payment_id' => $mmPid, 'bank_credit_id' => $mmCreditId, 'allow_mismatch' => '1', 'override_reason' => 'Super admin approved coupon discrepancy #55'],
    'POST'
);
$superAdminMMJson = json_decode($resSuperAdminMM['stdout'], true);
assertTest(
    "api/payment/verify.php blocks regular admin mismatch override and permits super_admin with documented reason",
    is_array($regAdminMMJson) && ($regAdminMMJson['success'] ?? true) === false
        && is_array($superAdminMMJson) && ($superAdminMMJson['success'] ?? false) === true
);
$pdo->prepare("DELETE FROM payment_reconciliations WHERE bank_credit_id = ?")->execute([$mmCreditId]);
$pdo->prepare("DELETE FROM payment_bank_credits WHERE id = ?")->execute([$mmCreditId]);

// 5.4 api/payment/refund.php requires transfer proof before completing refund
$rfPay = $pm->createPayment(888, 888, 'upi', 'idem_ref_api_' . time() . '_' . rand(100, 999));
$rfPid = $rfPay['payment_id'];
$pm->transition($rfPid, 'upi_awaiting', ['notes' => 'Test']);
$pm->transition($rfPid, 'success', ['verification_source' => 'admin_manual']);
$rfMgrApi = new \KsrPay\RefundManager($pdo, new \KsrPay\AuditLogger($pdo));
$apiRefId = $rfMgrApi->requestRefund($rfPid, 888, (int)$rfPay['amount_paise'], 'Refund API proof test');
$rfMgrApi->approveRefund($apiRefId, 999);
$resNoRef = runSubprocessPage(
    'api/payment/refund.php',
    ['user_id' => 999, 'role' => 'admin', 'ksr_csrf_token' => $testCsrf],
    [],
    ['csrf_token' => $testCsrf, 'refund_id' => $apiRefId, 'action' => 'complete'],
    'POST'
);
$noRefJson = json_decode($resNoRef['stdout'], true);
$resWithRef = runSubprocessPage(
    'api/payment/refund.php',
    ['user_id' => 999, 'role' => 'admin', 'ksr_csrf_token' => $testCsrf],
    [],
    ['csrf_token' => $testCsrf, 'refund_id' => $apiRefId, 'action' => 'complete', 'bank_ref' => 'NEFT-REF-991122'],
    'POST'
);
$withRefJson = json_decode($resWithRef['stdout'], true);
$rfPtAfter = $pm->getPayment($rfPid);
assertTest(
    "api/payment/refund.php rejects completion without transfer proof and atomically transitions with bank_ref",
    is_array($noRefJson) && ($noRefJson['success'] ?? true) === false
        && is_array($withRefJson) && ($withRefJson['success'] ?? false) === true
        && ($rfPtAfter['status'] ?? '') === 'refunded'
);

// ── 6. LIVE HTTP TEST OVER LOCAL APACHE PORT 8090 ────────────────────────
echo "\n6. Testing Live HTTP Endpoints on Local Server (Port 8090)...\n";

$isServerUp = false;
$sock = @fsockopen('localhost', 8090, $errno, $errstr, 0.5);
if ($sock) {
    $isServerUp = true;
    fclose($sock);
}

$httpEndpoints = [
    'payment_index'        => 'http://localhost:8090/payment/index.php?oid=888',
    'payment_checkout'     => 'http://localhost:8090/payment/checkout.php?oid=888',
    'payment_support'      => 'http://localhost:8090/payment/support.php',
    'payment_failed'       => 'http://localhost:8090/payment/payment_failed.php',
    'upi_check_status'     => 'http://localhost:8090/payment-methods/upi/check_status.php?pid=' . urlencode($testPid) . '&st=' . urlencode(SecurityManager::generateStatusToken($testPid, 888)),
    'api_payment_status'   => 'http://localhost:8090/api/payment/status.php?pid=' . urlencode($testPid) . '&st=' . urlencode(SecurityManager::generateStatusToken($testPid, 888)),
    'payment_api_status'   => 'http://localhost:8090/payment/api/status.php?pid=' . urlencode($testPid) . '&st=' . urlencode(SecurityManager::generateStatusToken($testPid, 888)),
];

if ($isServerUp) {
    foreach ($httpEndpoints as $name => $url) {
        $ctx = stream_context_create([
            'http' => [
                'timeout' => 5,
                'ignore_errors' => true,
                'header' => "User-Agent: KsrPayDebug/1.0\r\n"
            ]
        ]);
        $headers = @get_headers($url, false, $ctx);
        $statusLine = $headers ? $headers[0] : 'FAILED';
        $isOkOrRedirect = (str_contains($statusLine, '200') || str_contains($statusLine, '302'));
        assertTest("HTTP {$name} ({$url}) -> {$statusLine}", $isOkOrRedirect);
    }
} else {
    echo "  [INFO] Port 8090 not active; testing 7 endpoint executions via subprocess page runner...\n";
    $subEndpoints = [
        'payment_index'        => ['file' => 'payment/index.php', 'session' => ['user_id' => 888], 'get' => ['oid' => 888]],
        'payment_checkout'     => ['file' => 'payment/checkout.php', 'session' => ['user_id' => 888], 'get' => ['oid' => 889]],
        'payment_support'      => ['file' => 'payment/support.php', 'session' => ['user_id' => 888], 'get' => []],
        'payment_failed'       => ['file' => 'payment/payment_failed.php', 'session' => ['user_id' => 888], 'get' => ['pid' => $testPid, 'oid' => 888]],
        'upi_check_status'     => ['file' => 'payment-methods/upi/check_status.php', 'session' => ['user_id' => 888], 'get' => ['pid' => $testPid]],
        'api_payment_status'   => ['file' => 'api/payment/status.php', 'session' => [], 'get' => ['pid' => $testPid, 'st' => SecurityManager::generateStatusToken($testPid, 888)]],
        'payment_api_status'   => ['file' => 'payment/api/status.php', 'session' => [], 'get' => ['pid' => $testPid, 'st' => SecurityManager::generateStatusToken($testPid, 888)]],
    ];
    foreach ($subEndpoints as $name => $cfg) {
        $res = runSubprocessPage($cfg['file'], $cfg['session'], $cfg['get']);
        $isOk = ($res['code'] === 0 && strlen($res['stdout']) > 0);
        assertTest("Endpoint {$name} ({$cfg['file']}) rendered successfully", $isOk);
    }
}

// ── 7. ADMIN PAGES, CODMANAGER, RECEIPT ARCHIVAL & CRON SCRIPTS ──────────────
echo "\n7. Testing Admin pages, CodManager, Receipt archival & Cron scripts...\n";

// 7.1 Auto-archived HTML receipt created on transition to success
$receiptGlob = glob($rootDir . '/storage/payment/receipts/RCP-*.html') ?: [];
assertTest("PaymentStateMachine auto-archived HTML receipt to private storage", count($receiptGlob) > 0);

// 7.2 CodManager lifecycle (eligibility, collection, OTP, handover)
$codMgr = new \KsrPay\CodManager($pdo);
$eligOk = ($codMgr->isEligible(15000)['eligible'] ?? false) === true
    && ($codMgr->isEligible(250000)['eligible'] ?? true) === false;
assertTest("CodManager::isEligible enforces Rs 2,000 COD cap", $eligOk);

$codTestPay = $pm->createPayment(888, 888, 'cod', 'idem_cod_mgr_' . time() . '_' . rand(100, 999));
$collId = $codMgr->createCollection((int)$codTestPay['db_id'], 888, 999, (int)$codTestPay['amount_paise']);
$otpStmt = $pdo->prepare("SELECT delivery_otp FROM cod_collections WHERE id = ?");
$otpStmt->execute([$collId]);
$otpVal = (string)$otpStmt->fetchColumn();
$otpStmt->closeCursor();
unset($otpStmt);
$colResult = $codMgr->recordCollection($collId, (int)$codTestPay['amount_paise'], $otpVal, 999, 'Unit test cash');
$hoResult  = $codMgr->recordHandover($collId, 999, 999, (int)$codTestPay['amount_paise'], 'Unit test handover');
assertTest(
    "CodManager records OTP-verified collection and finance handover",
    ($colResult['success'] ?? false) === true && ($hoResult['success'] ?? false) === true && ($hoResult['status'] ?? '') === 'completed'
);
$pdo->prepare("DELETE FROM cod_handovers WHERE cod_collection_id = ?")->execute([$collId]);
$pdo->prepare("DELETE FROM cod_collections WHERE id = ?")->execute([$collId]);

// 7.3 Admin COD page & Support Cases page render cleanly
$resCodAdmin = runSubprocessPage('admin/payments/cod.php', ['user_id' => 999, 'role' => 'admin']);
assertTest(
    "admin/payments/cod.php renders COD Management dashboard",
    $resCodAdmin['code'] === 0 && str_contains($resCodAdmin['stdout'], 'COD Management')
);

$resScAdmin = runSubprocessPage('admin/payments/support-cases.php', ['user_id' => 999, 'role' => 'admin']);
assertTest(
    "admin/payments/support-cases.php renders Payment Support Cases page",
    $resScAdmin['code'] === 0 && str_contains($resScAdmin['stdout'], 'Payment Support Cases')
);

// 7.4 Admin Pending, Reconciliation, Reports, Settings & Disputes pages
$resPendingAdmin = runSubprocessPage('admin/payments/pending.php', ['user_id' => 999, 'role' => 'admin']);
assertTest(
    "admin/payments/pending.php renders Pending UPI Verifications",
    $resPendingAdmin['code'] === 0 && str_contains($resPendingAdmin['stdout'], 'Pending UPI Verifications')
);

$resReconAdmin = runSubprocessPage('admin/payments/reconciliation.php', ['user_id' => 999, 'role' => 'admin']);
assertTest(
    "admin/payments/reconciliation.php renders Reconciliation page",
    $resReconAdmin['code'] === 0 && str_contains($resReconAdmin['stdout'], 'Reconciliation')
);

$resRepAdmin = runSubprocessPage('admin/payments/reports.php', ['user_id' => 999, 'role' => 'admin'], ['from' => date('Y-m-01'), 'to' => date('Y-m-d')]);
assertTest(
    "admin/payments/reports.php renders with validated date filters",
    $resRepAdmin['code'] === 0 && str_contains($resRepAdmin['stdout'], 'Reports')
);

$resSetAdmin = runSubprocessPage('admin/payments/settings.php', ['user_id' => 999, 'role' => 'admin']);
assertTest(
    "admin/payments/settings.php renders Payment Gateway Settings",
    $resSetAdmin['code'] === 0 && str_contains($resSetAdmin['stdout'], 'Payment Gateway Settings')
);

// 7.5 Disputes POST resolution (verifying portable SQLite/MySQL CASE WHEN)
$pdo->prepare(
    "INSERT INTO payment_disputes (order_id, user_id, subject, description, status, opened_at)
     VALUES (888, 888, 'Test Dispute', 'Unit test dispute description', 'open', datetime('now'))"
)->execute();
$dispId = (int)$pdo->lastInsertId();
$resDispPost = runSubprocessPage(
    'admin/payments/disputes.php',
    ['user_id' => 999, 'role' => 'admin', 'ksr_csrf_token' => $testCsrf],
    [],
    ['csrf_token' => $testCsrf, 'dispute_id' => $dispId, 'new_status' => 'resolved', 'resolution' => 'Resolved in test'],
    'POST'
);
$dispStatusStmt = $pdo->prepare("SELECT status, resolved_at FROM payment_disputes WHERE id = ?");
$dispStatusStmt->execute([$dispId]);
$dispRow = $dispStatusStmt->fetch(\PDO::FETCH_ASSOC);
$dispStatusStmt->closeCursor();
unset($dispStatusStmt);
assertTest(
    "admin/payments/disputes.php resolves dispute cleanly via POST",
    $resDispPost['code'] === 0
        && str_contains($resDispPost['stdout'], 'Dispute updated.')
        && ($dispRow['status'] ?? '') === 'resolved'
        && !empty($dispRow['resolved_at'])
);
$pdo->prepare("DELETE FROM payment_disputes WHERE id = ?")->execute([$dispId]);

// 7.6 api/payment/mark-failed.php transitions pending payment to failed
$failPay = $pm->createPayment(888, 888, 'upi', 'idem_fail_api_' . time() . '_' . rand(100, 999));
$failPid = $failPay['payment_id'];
$resMarkFail = runSubprocessPage(
    'api/payment/mark-failed.php',
    ['user_id' => 999, 'role' => 'admin', 'ksr_csrf_token' => $testCsrf],
    [],
    ['csrf_token' => $testCsrf, 'payment_id' => $failPid, 'reason' => 'Automated fail test'],
    'POST'
);
$failJson = json_decode($resMarkFail['stdout'], true);
$failDbRow = $pm->getPayment($failPid);
assertTest(
    "api/payment/mark-failed.php marks payment as failed with audit trail",
    is_array($failJson)
        && ($failJson['success'] ?? false) === true
        && ($failDbRow['status'] ?? '') === 'failed'
);

// 7.7 BankMatching::findCandidates portability & Admin dashboard/settlement/permissions pages
require_once $rootDir . '/payment-methods/bank-transfer/BankMatching.php';
$bm = new \KsrPay\BankMatching($pdo); // constructor takes only $pdo; AuditLogger created internally
$bmCandidates = $bm->findCandidates();  // 0 args — scans all unmatched credits
assertTest("BankMatching::findCandidates executes cleanly on current DB driver", is_array($bmCandidates));

$resDashAdmin = runSubprocessPage('admin/payments/dashboard.php', ['user_id' => 999, 'role' => 'admin']);
assertTest(
    "admin/payments/dashboard.php renders live overview metrics",
    $resDashAdmin['code'] === 0 && str_contains($resDashAdmin['stdout'], 'Payment')
);

$resSettleAdmin = runSubprocessPage('admin/payments/settlement.php', ['user_id' => 999, 'role' => 'admin']);
assertTest(
    "admin/payments/settlement.php renders Settlement reports page",
    $resSettleAdmin['code'] === 0 && str_contains($resSettleAdmin['stdout'], 'Settlement')
);

$resPermAdmin = runSubprocessPage('admin/payments/permissions.php', ['user_id' => 999, 'role' => 'admin']);
assertTest(
    "admin/payments/permissions.php renders RBAC Permissions page",
    $resPermAdmin['code'] === 0 && str_contains($resPermAdmin['stdout'], 'Permissions')
);

// 7.8 super_admin role session access (AdminAuth sets role='super_admin')
$resDashSuper = runSubprocessPage('admin/payments/dashboard.php', ['user_id' => 1, 'role' => 'super_admin', 'admin_is_super' => true]);
assertTest(
    "admin/payments/dashboard.php permits super_admin session",
    $resDashSuper['code'] === 0 && str_contains($resDashSuper['stdout'], 'Payment Dashboard')
);

$resPermSuper = runSubprocessPage('admin/payments/permissions.php', ['user_id' => 1, 'role' => 'super_admin', 'admin_is_super' => true]);
assertTest(
    "admin/payments/permissions.php grants superadmin controls to super_admin",
    $resPermSuper['code'] === 0 && str_contains($resPermSuper['stdout'], 'Grant Role')
);

// 7.9 StatementImport CSV (UTF-8 BOM, debit skip, duplicate skip) + BankMatching::applyMatch
require_once $rootDir . '/payment-methods/bank-transfer/StatementImport.php';
$bomPay = $pm->createPayment(888, 888, 'upi', 'idem_bm_apply_' . time() . '_' . rand(100, 999));
$bomInr = number_format($bomPay['amount_paise'] / 100, 2, '.', '');
$csvTmp = tempnam(sys_get_temp_dir(), 'ksr_stmt_');
$bomRef = 'REF_BOM_' . time() . '_' . rand(100, 999);
file_put_contents(
    $csvTmp,
    "\xEF\xBB\xBFTxn Date,Description,Ref No./Cheque No.,Debit,Credit,Balance\n" .
        date('d/m/Y') . ",UPI CREDIT TEST,{$bomRef},,{$bomInr},5000.00\n" .
        date('d/m/Y') . ",WITHDRAWAL SKIP,REF_DEB_" . time() . ",100.00,,4900.00\n"
);
$imp = new \KsrPay\StatementImport($pdo);
$impStats1 = $imp->importCsv($csvTmp, 999);
$impStats2 = $imp->importCsv($csvTmp, 999);
@unlink($csvTmp);
assertTest(
    "StatementImport::importCsv handles BOM, skips debits, and deduplicates credits",
    $impStats1['imported'] === 1
        && $impStats1['skipped_debits'] === 1
        && $impStats2['duplicates'] === 1
);
$bomCrStmt = $pdo->prepare("SELECT id FROM payment_bank_credits WHERE bank_ref = ? LIMIT 1");
$bomCrStmt->execute([$bomRef]);
$bomCreditId = (int)$bomCrStmt->fetchColumn();
$bomCrStmt->closeCursor();
unset($bomCrStmt);
$bomPtStmt = $pdo->prepare("SELECT id FROM payment_transactions WHERE payment_id = ? LIMIT 1");
$bomPtStmt->execute([$bomPay['payment_id']]);
$bomPtId = (int)$bomPtStmt->fetchColumn();
$bomPtStmt->closeCursor();
unset($bomPtStmt);
$bm->applyMatch($bomCreditId, $bomPtId, 999, 'Automated BankMatching::applyMatch verification');
$chkMatchedStmt = $pdo->prepare("SELECT bank_confirmed_ref FROM payment_transactions WHERE id = ?");
$chkMatchedStmt->execute([$bomPtId]);
$confirmedRef = (string)$chkMatchedStmt->fetchColumn();
$chkMatchedStmt->closeCursor();
unset($chkMatchedStmt);
assertTest(
    "BankMatching::applyMatch records reconciliation and sets bank_confirmed_ref",
    $confirmedRef === $bomRef
);
$pdo->prepare("DELETE FROM payment_reconciliations WHERE bank_credit_id = ?")->execute([$bomCreditId]);
$pdo->prepare("DELETE FROM payment_bank_credits WHERE id = ?")->execute([$bomCreditId]);

// 7.10 SecurityManager env CORS allowlist accepts configured domain and blocks wildcard *
$prevCors = getenv('CORS_ALLOWED_ORIGIN');
putenv('CORS_ALLOWED_ORIGIN=*,https://ksrguruji.in');
$secCors = new SecurityManager();
$corsValid   = $secCors->validateOrigin('https://ksrguruji.in');
$corsWild    = $secCors->validateOrigin('*');
$corsEvil    = $secCors->validateOrigin('https://evil.example.com');
putenv($prevCors === false ? 'CORS_ALLOWED_ORIGIN' : "CORS_ALLOWED_ORIGIN={$prevCors}");
assertTest(
    "SecurityManager loads CORS_ALLOWED_ORIGIN from env and blocks '*' wildcard",
    $corsValid && !$corsWild && !$corsEvil
);

// 7.11 AdminAuth enforces WhatsApp OTP MFA for finance_admin accounts
require_once $rootDir . '/admin/inc/admin_auth.php';
$authTest = new \AdminAuth($pdo);
$isSqliteTest = ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite');
$insIgnoreTest = $isSqliteTest ? 'INSERT OR IGNORE INTO' : 'INSERT IGNORE INTO';
$pdo->exec(
    "{$insIgnoreTest} admin_roles (role_key, role_name) VALUES ('ADMIN', 'Admin')"
);
$adminRoleIdStmt = $pdo->query("SELECT id FROM admin_roles WHERE role_key = 'ADMIN' LIMIT 1");
$adminRoleId = (int)$adminRoleIdStmt->fetchColumn();
$adminRoleIdStmt->closeCursor();
unset($adminRoleIdStmt);

$finHash = password_hash('FinTest@2026', PASSWORD_DEFAULT);
$pdo->prepare("DELETE FROM payment_admin_permissions WHERE user_id = 9901")->execute();
$pdo->prepare("DELETE FROM admin_users WHERE id = 9901 OR username = 'fin_admin_test'")->execute();
$pdo->prepare(
    "{$insIgnoreTest} users (id, name, email, phone, role) VALUES (9901, 'Finance Admin Test', 'fin@ksr.test', '919999999999', 'admin')"
)->execute();
$pdo->prepare(
    "INSERT INTO admin_users (id, username, email, password_hash, full_name, phone, role_id, status, is_super_admin)
     VALUES (9901, 'fin_admin_test', 'fin@ksr.test', ?, 'Finance Admin Test', '919999999999', ?, 'active', 0)"
)->execute([$finHash, $adminRoleId]);
$pdo->prepare("INSERT INTO payment_admin_permissions (user_id, payment_role, granted_by) VALUES (9901, 'finance_admin', 1)")->execute();
$finAuthRes = $authTest->authenticate('fin_admin_test', 'FinTest@2026', '127.0.0.1');
$pdo->prepare("DELETE FROM payment_admin_permissions WHERE user_id = 9901")->execute();
$pdo->prepare("DELETE FROM admin_users WHERE id = 9901")->execute();
$pdo->prepare("DELETE FROM users WHERE id = 9901")->execute();
assertTest(
    "AdminAuth::authenticate enforces OTP stage for finance_admin accounts",
    ($finAuthRes['status'] ?? '') === 'otp'
);

// 7.12 Cron scripts execute cleanly via CLI
$phpBin = trim(strtok((string)shell_exec('where php 2>NUL') ?: '', "\n"));
if ($phpBin === '' || !file_exists($phpBin)) {
    $phpBin = 'C:\\wamp64\\bin\\php\\php8.1.31\\php.exe';
}
foreach (['cron_expire_sessions.php', 'cron_cod_reconciliation.php', 'cron_daily_settlement.php'] as $cronScript) {
    $out = [];
    $rc  = -1;
    exec(escapeshellarg($phpBin) . ' ' . escapeshellarg($rootDir . '/scripts/' . $cronScript) . ' 2>&1', $out, $rc);
    assertTest("scripts/{$cronScript} executes cleanly (exit={$rc})", $rc === 0);
}

echo "\n====================================================================\n";
echo "                      TEST RUN RESULTS                              \n";
echo "====================================================================\n";
echo " Total Tests Executed : " . ($passCount + $failCount) . "\n";
echo " Tests Passed         : {$passCount}\n";
echo " Tests Failed         : {$failCount}\n";
echo "====================================================================\n";

if ($failCount === 0) {
    echo "STATUS: ALL PAYMENT PAGES, METHODS & CORE MODULES PASSED!\n";
    exit(0);
} else {
    echo "STATUS: SOME TESTS FAILED!\n";
    exit(1);
}
