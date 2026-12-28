<?php
/**
 * payment-core/bootstrap.php
 * Include this at the top of every payment page / API endpoint.
 * Provides: $pdo, all KsrPay classes, and ksrPaymentStates() etc.
 */
declare(strict_types=1);

// Locate the project root regardless of where this file is included from
$_ksrRoot = dirname(__DIR__);

// Config + DB
if (file_exists($_ksrRoot . '/config.php')) {
    require_once $_ksrRoot . '/config.php';
}
require_once $_ksrRoot . '/includes/db.php';

// Central state machine (functions, not class)
require_once $_ksrRoot . '/payment_state.php';

// KsrPay classes
require_once __DIR__ . '/AuditLogger.php';
require_once __DIR__ . '/AmountCalculator.php';
require_once __DIR__ . '/PaymentValidator.php';
require_once __DIR__ . '/IdempotencyManager.php';
require_once __DIR__ . '/TransactionManager.php';
require_once __DIR__ . '/PaymentStateMachine.php';
require_once __DIR__ . '/ReconciliationManager.php';
require_once __DIR__ . '/RefundManager.php';
require_once __DIR__ . '/SecurityManager.php';
require_once __DIR__ . '/ReceiptGenerator.php';
require_once __DIR__ . '/PaymentMethodEvaluator.php';
require_once __DIR__ . '/PaymentRouter.php';
require_once __DIR__ . '/PaymentSessionManager.php';
require_once __DIR__ . '/PaymentManager.php';
if (file_exists($_ksrRoot . '/payment-methods/cod/CodManager.php')) {
    require_once $_ksrRoot . '/payment-methods/cod/CodManager.php';
}

// Obtain PDO
$pdo = getDBConnection();

// Idempotently ensure online payment methods (razorpay, card, netbanking) are seeded
if (!function_exists('ksrEnsureOnlinePaymentMethodsSeeded')) {
    function ksrEnsureOnlinePaymentMethodsSeeded(\PDO $pdo): void
    {
        static $seeded = false;
        if ($seeded) {
            return;
        }
        $seeded = true;
        try {
            $isSqlite = ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite');
            $prefix   = $isSqlite ? 'INSERT OR IGNORE' : 'INSERT IGNORE';
            $pdo->exec(
                "{$prefix} INTO payment_methods (code, label, description, icon, is_enabled, display_order) VALUES
                ('razorpay',   'Razorpay (UPI / Cards / NetBanking)', 'Pay securely online via Razorpay (UPI, Cards, Wallets, NetBanking)', 'fa-bolt',        1, 15),
                ('card',       'Debit / Credit Card',                 'Pay via Visa, Mastercard, RuPay (powered by Razorpay)',              'fa-credit-card', 1, 25),
                ('netbanking', 'Net Banking',                         'Pay via all major Indian banks (powered by Razorpay)',               'fa-university',  1, 28)"
            );
        } catch (\Throwable $e) {
            // Non-fatal if payment_methods table does not exist yet
        }
    }
}
ksrEnsureOnlinePaymentMethodsSeeded($pdo);

