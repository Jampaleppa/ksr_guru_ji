<?php
/**
 * Stage 4: Identity & Request Security Tests
 *
 * Verifies:
 *  - Migration 004_stage4_identity.sql exists,
 *  - Creates identity_reference, identity_verification_audit,
 *    platform_api_keys, platform_signed_requests tables,
 *  - Feature flags for Stage 4 exist and are DISABLED by default,
 *  - No raw ID numbers/credentials stored (hash/reference columns only),
 *  - Migration is idempotent (CREATE IF NOT EXISTS + INSERT IGNORE).
 *
 * Run via CLI: php tests/stage4_identity_test.php
 */

declare(strict_types=1);

echo "========================================================\n";
echo "KSR GURU JI — Stage 4 Identity & Request Security Tests\n";
echo "========================================================\n\n";

$baseDir = dirname(__DIR__);
$failures = 0;

function assertCondition(bool $cond, string $desc, ?string $detail = null): void
{
    global $failures;
    if ($cond) {
        echo "  [PASS] {$desc}\n";
    } else {
        echo "  [FAIL] {$desc}\n";
        if ($detail) {
            echo "         -> {$detail}\n";
        }
        $failures++;
    }
}

// -------------------------------------------------------------------
// 1. Migration file exists
// -------------------------------------------------------------------
echo "1. Migration file presence...\n";
$migrationPath = $baseDir . '/database/migrations/004_stage4_identity.sql';
assertCondition(file_exists($migrationPath), 'Migration 004_stage4_identity.sql exists');
$migration = file_get_contents($migrationPath);

// -------------------------------------------------------------------
// 2. Identity tables exist
// -------------------------------------------------------------------
echo "\n2. Identity & request security tables...\n";
$expectedTables = [
    'identity_reference'      => 'CREATE TABLE IF NOT EXISTS `identity_reference`',
    'identity_verification_audit' => 'CREATE TABLE IF NOT EXISTS `identity_verification_audit`',
    'platform_api_keys'       => 'CREATE TABLE IF NOT EXISTS `platform_api_keys`',
    'platform_signed_requests'=> 'CREATE TABLE IF NOT EXISTS `platform_signed_requests`',
];

foreach ($expectedTables as $table => $createStmt) {
    assertCondition(strpos($migration, $createStmt) !== false,
        "Migration creates `{$table}` table");
}

// -------------------------------------------------------------------
// 3. Identity reference uses hashes/references, not raw credentials
// -------------------------------------------------------------------
echo "\n3. Identity reference: no raw ID numbers or credentials...\n";
assertCondition(strpos($migration, 'id_reference_hash') !== false,
    'identity_reference stores id_reference_hash (not raw ID number)');
assertCondition(strpos($migration, 'id_document_url') !== false,
    'identity_reference stores id_document_url (reference only)');
$rawIdColumns = ['aadhaar_number','pan_number','passport_number','license_number','id_number'];
foreach ($rawIdColumns as $rawCol) {
    assertCondition(strpos($migration, $rawCol) === false,
        "No raw `{rawCol}` column stored in identity_reference");
}

// -------------------------------------------------------------------
// 4. Feature flags present and DISABLED (staging only)
// -------------------------------------------------------------------
echo "\n4. Stage 4 feature flags exist and are DISABLED...\n";
$flags = [
    'ai_identity_verification_enabled',
    'ai_platform_signed_requests_enabled',
    'ai_admin_auth_require_signed_request',
];
foreach ($flags as $flagName) {
    $needle = "'{$flagName}',";
    $pos = strpos($migration, $needle);
    $seeded = $pos !== false;
    $disabled = false;
    $stagingOnly = false;
    if ($seeded) {
        $tail = substr($migration, $pos, 220);
        $disabled = strpos($tail, ', 0,') !== false;
        $stagingOnly = strpos($tail, "'staging_only'") !== false;
    }
    assertCondition($seeded, "Feature flag `{flagName}` seeded");
    assertCondition($disabled, "Feature flag `{flagName}` defaults to disabled (0)");
    assertCondition($stagingOnly, "Feature flag `{flagName}` scoped to staging_only");
}

// -------------------------------------------------------------------
// 5. Signed request infrastructure: request_id uniqueness + status audit
// -------------------------------------------------------------------
echo "\n5. Signed request: idempotency + status audit...\n";
assertCondition(strpos($migration, 'request_id') !== false &&
    strpos($migration, 'UNIQUE') !== false,
    'platform_signed_requests has unique request_id (idempotency)');
assertCondition(strpos($migration, "ENUM('valid','invalid_signature','replay','expired','rate_limited','blocked')") !== false,
    'Signed request status covers replay/expired/rate_limited/blocked');
assertCondition(strpos($migration, 'api_key_id') !== false,
    'Signed requests link to platform_api_keys');

// -------------------------------------------------------------------
// 6. Audit trail: structured details (JSON), actor + action
// -------------------------------------------------------------------
echo "\n6. Audit trail: actor, action and structured details...\n";
assertCondition(strpos($migration, 'identity_verification_audit') !== false,
    'Audit table for identity operations exists');
assertCondition(strpos($migration, "ENUM('admin','customer','system')") !== false,
    'Audit records actor_type (admin/customer/system)');
assertCondition(strpos($migration, '`details`') !== false && strpos($migration, 'JSON') !== false,
    'Audit details stored as structured JSON (no secrets)');
assertCondition(strpos($migration, '`request_id`') !== false,
    'Audit links to signed platform request');

// -------------------------------------------------------------------
// 7. Migration is idempotent
// -------------------------------------------------------------------
echo "\n7. Migration idempotency...\n";
assertCondition(strpos($migration, 'CREATE TABLE IF NOT EXISTS') !== false,
    'Uses CREATE TABLE IF NOT EXISTS (idempotent)');
assertCondition(strpos($migration, 'INSERT IGNORE INTO') !== false,
    'Uses INSERT IGNORE INTO feature_flags (idempotent seed)');
assertCondition(strpos($migration, 'SET FOREIGN_KEY_CHECKS = 1') !== false,
    'Restores FOREIGN_KEY_CHECKS at end');

// -------------------------------------------------------------------
// 8. Staging-only safety markers present
// -------------------------------------------------------------------
echo "\n8. Staging-only safety markers...\n";
assertCondition(stripos($migration, 'STAGING ONLY') !== false,
    'Migration marked STAGING ONLY');
assertCondition(stripos($migration, 'explicit approval') !== false,
    'Migration references explicit approval before production use');
assertCondition(stripos($migration, 'synthetic') !== false,
    'Migration references synthetic/staging-only data');

// -------------------------------------------------------------------
echo "\n========================================================\n";
if ($failures === 0) {
    echo "ALL STAGE 4 TESTS PASSED.\n";
    echo "========================================================\n";
    exit(0);
}
echo "TEST SUITE FAILED with {$failures} failure(s).\n";
echo "========================================================\n";
exit(1);
