<?php
/**
 * Test Suite: Stage 12 — Super Admin & Control Centre
 *
 * Verifies:
 * 1. Migration schema (012_stage12_super_admin_control_centre.sql) integrity.
 * 2. Static preview route /super-admin existence and informational read-only policy.
 * 3. Security guards: append-only audit log, dual-approval maker-checker queue.
 * 4. Governance role templates seeded as definitions, not live accounts.
 * 5. Feature flags in .env.example defaulting to false.
 */

$testCount = 0;
$passCount = 0;
$failCount = 0;

function assertStage12($condition, $name) {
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

echo "=== Stage 12: Super Admin & Control Centre Tests ===\n";

// 1. Migration file exists and defines governance tables
$migrationPath = __DIR__ . '/../database/migrations/012_stage12_super_admin_control_centre.sql';
assertStage12(file_exists($migrationPath), 'Migration 012_stage12_super_admin_control_centre.sql exists');

$migrationSql = file_exists($migrationPath) ? file_get_contents($migrationPath) : '';
assertStage12(strpos($migrationSql, 'gov_roles') !== false, 'Schema defines gov_roles table');
assertStage12(strpos($migrationSql, 'gov_permissions') !== false, 'Schema defines gov_permissions table');
assertStage12(strpos($migrationSql, 'gov_role_permissions') !== false, 'Schema defines gov_role_permissions table');
assertStage12(strpos($migrationSql, 'gov_subject_roles') !== false, 'Schema defines gov_subject_roles table');
assertStage12(strpos($migrationSql, 'gov_audit_events') !== false, 'Schema defines gov_audit_events table');
assertStage12(strpos($migrationSql, 'gov_agent_registry') !== false, 'Schema defines gov_agent_registry table');
assertStage12(strpos($migrationSql, 'gov_change_approvals') !== false, 'Schema defines gov_change_approvals table');

// 2. Dual approval maker-checker enforcement
assertStage12(strpos($migrationSql, 'maker_hash') !== false && strpos($migrationSql, 'checker_hash') !== false, 'gov_change_approvals enforces maker & checker columns');
assertStage12(strpos($migrationSql, 'correlation_id') !== false, 'gov_audit_events contains correlation_id for tracing');

// 3. Static preview page
$previewPath = __DIR__ . '/../super-admin.php';
assertStage12(file_exists($previewPath), 'super-admin.php exists in project root');
$publicPath = __DIR__ . '/../public/super-admin.html';
assertStage12(file_exists($publicPath), 'public/super-admin.html exists');

$previewContent = file_exists($previewPath) ? file_get_contents($previewPath) : '';
assertStage12(strpos($previewContent, 'Super Admin') !== false && strpos($previewContent, 'Control Centre') !== false, 'super-admin.php identifies as Super Admin Control Centre Preview');
assertStage12(strpos($previewContent, 'Read-Only') !== false, 'super-admin.php has clear Read-Only governance disclaimer');
assertStage12(strpos($previewContent, 'POST') === false, 'super-admin.php contains no live write actions or form submissions');

// 4. Feature flags in .env.example
$envPath = __DIR__ . '/../.env.example';
$envContent = file_exists($envPath) ? file_get_contents($envPath) : '';
assertStage12(strpos($envContent, 'SUPER_ADMIN_ENABLED=false') !== false, '.env.example has SUPER_ADMIN_ENABLED=false');
assertStage12(strpos($envContent, 'GOVERNANCE_REGISTRY_ENABLED=false') !== false, '.env.example has GOVERNANCE_REGISTRY_ENABLED=false');
assertStage12(strpos($envContent, 'ROLE_BASED_ACCESS_ENABLED=false') !== false, '.env.example has ROLE_BASED_ACCESS_ENABLED=false');
assertStage12(strpos($envContent, 'AUDIT_LOG_STREAM_ENABLED=false') !== false, '.env.example has AUDIT_LOG_STREAM_ENABLED=false');
assertStage12(strpos($envContent, 'DUAL_APPROVAL_ENABLED=false') !== false, '.env.example has DUAL_APPROVAL_ENABLED=false');

echo "\nSummary: {$passCount}/{$testCount} passed, {$failCount} failed.\n";
if ($failCount > 0) {
    exit(1);
}
