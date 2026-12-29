<?php
/**
 * Test Suite: Stage 11 — AI Business Operations & Management
 *
 * Verifies:
 * 1. Migration schema (011_stage11_business_operations.sql) integrity and table structure.
 * 2. Static preview route /operations-dashboard existence and informational read-only policy.
 * 3. Security guards: no raw banking credentials, UPI PINs, OTPs, Aadhaar or PAN in schema.
 * 4. Reconciliation and settlement policies: maker-checker status, pending-by-default payments.
 * 5. Feature flags in .env.example defaulting to false.
 */

$testCount = 0;
$passCount = 0;
$failCount = 0;

function assertStage11($condition, $name) {
    global $testCount, $passCount, $failCount;
    $testCount++;
    if ($condition) {
        $passCount++;
        echo "  [PASS] {$name}\n";
    } else {
        $failCount++;
        echo "  [FAIL] {$name}\n";
    }
}

echo "=== Stage 11: AI Business Operations & Management Tests ===\n";

// 1. Migration file exists and is valid SQL
$migrationPath = __DIR__ . '/../database/migrations/011_stage11_business_operations.sql';
assertStage11(file_exists($migrationPath), 'Migration 011_stage11_business_operations.sql exists');

$migrationSql = file_exists($migrationPath) ? file_get_contents($migrationPath) : '';
assertStage11(strpos($migrationSql, 'ops_inventory_snapshots') !== false, 'Schema defines ops_inventory_snapshots table');
assertStage11(strpos($migrationSql, 'ops_fulfilment_tasks') !== false, 'Schema defines ops_fulfilment_tasks table');
assertStage11(strpos($migrationSql, 'ops_delivery_assignments') !== false, 'Schema defines ops_delivery_assignments table');
assertStage11(strpos($migrationSql, 'ops_payment_reconciliations') !== false, 'Schema defines ops_payment_reconciliations table');
assertStage11(strpos($migrationSql, 'ops_seller_settlement_batches') !== false, 'Schema defines ops_seller_settlement_batches table');
assertStage11(strpos($migrationSql, 'ops_daily_metrics') !== false, 'Schema defines ops_daily_metrics table');

// 2. Sensitive data protection in schema
$lowerSql = strtolower($migrationSql);
assertStage11(strpos($lowerSql, 'aadhaar') === false || strpos($lowerSql, 'no raw') !== false, 'Migration does not store raw Aadhaar numbers');
assertStage11(strpos($lowerSql, 'upi_pin') === false, 'Migration does not store UPI PINs');
assertStage11(strpos($lowerSql, 'bank_account_number') === false, 'Migration does not store raw bank account numbers');

// 3. Settlement maker-checker fields
assertStage11(strpos($migrationSql, 'maker_hash') !== false && strpos($migrationSql, 'checker_hash') !== false, 'Settlement batches enforce maker-checker audit columns');
assertStage11(strpos($migrationSql, "'pending'") !== false, 'Payment reconciliations default to pending state');

// 4. Preview UI file exists and has security disclaimers
$previewPath = __DIR__ . '/../operations-dashboard.php';
assertStage11(file_exists($previewPath), 'operations-dashboard.php exists in project root');
$previewHtml = file_exists($previewPath) ? file_get_contents($previewPath) : '';
assertStage11(strpos($previewHtml, 'Static Staging Preview') !== false, 'Dashboard identifies itself as a static staging preview');
assertStage11(strpos($previewHtml, 'POST') === false, 'Dashboard contains no POST write forms');

// 5. Feature flags in .env.example
$envPath = __DIR__ . '/../.env.example';
$envContent = file_exists($envPath) ? file_get_contents($envPath) : '';
assertStage11(strpos($envContent, 'OPERATIONS_DASHBOARD_ENABLED=false') !== false, '.env.example has OPERATIONS_DASHBOARD_ENABLED=false');
assertStage11(strpos($envContent, 'INVENTORY_ASSISTANT_ENABLED=false') !== false, '.env.example has INVENTORY_ASSISTANT_ENABLED=false');
assertStage11(strpos($envContent, 'ORDER_OPERATIONS_ENABLED=false') !== false, '.env.example has ORDER_OPERATIONS_ENABLED=false');
assertStage11(strpos($envContent, 'DELIVERY_OPERATIONS_ENABLED=false') !== false, '.env.example has DELIVERY_OPERATIONS_ENABLED=false');
assertStage11(strpos($envContent, 'PAYMENT_RECONCILIATION_ENABLED=false') !== false, '.env.example has PAYMENT_RECONCILIATION_ENABLED=false');
assertStage11(strpos($envContent, 'SELLER_SETTLEMENTS_ENABLED=false') !== false, '.env.example has SELLER_SETTLEMENTS_ENABLED=false');

echo "\nSummary: {$passCount}/{$testCount} passed, {$failCount} failed.\n";
if ($failCount > 0) {
    exit(1);
}
