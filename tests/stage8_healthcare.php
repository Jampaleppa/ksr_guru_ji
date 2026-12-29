<?php
/**
 * Stage 8: Healthcare Directory Tests
 *
 * Verifies:
 *  - Migration 008_stage8_healthcare.sql exists,
 *  - Creates health_facility_profiles + health_appointment_consents tables (idempotent),
 *  - Facility columns: destination_url, review_expires_at, reviewer_notes,
 *    is_emergency, operates_24x7, has_ambulance, has_icu, has_blood_bank,
 *    trauma_care, maternity_services, dialysis,
 *  - Emergency facilities seeded (112 tel: fallback retained),
 *  - Migration idempotent (CREATE TABLE IF NOT EXISTS, ON DUPLICATE KEY UPDATE),
 *  - HealthcareDirectoryService class exists,
 *  - Stage 8 API actions registered: healthcare-directory-search,
 *    healthcare-emergency-contacts, admin-healthcare-items,
 *    admin-healthcare-set-status,
 *  - Consent log table present (phone/email withheld unless verified +
 *    review current),
 *
 * Run via CLI: php tests/stage8_healthcare.php
 */

declare(strict_types=1);

echo "========================================================\n";
echo "KSR GURU JI — Stage 8 Healthcare Directory Tests\n";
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
$migrationPath = $baseDir . '/database/migrations/008_stage8_healthcare.sql';
assertCondition(file_exists($migrationPath), 'Migration 008_stage8_healthcare.sql exists');
$migration = file_get_contents($migrationPath);

// -------------------------------------------------------------------
// 2. Stage 8 tables exist (idempotent)
// -------------------------------------------------------------------
echo "\n2. Stage 8 tables...\n";
$expectedTables = [
    'health_facility_profiles' => 'CREATE TABLE IF NOT EXISTS `health_facility_profiles`',
    'health_appointment_consents' => 'CREATE TABLE IF NOT EXISTS `health_appointment_consents`',
];
foreach ($expectedTables as $table => $createStmt) {
    assertCondition(strpos($migration, $createStmt) !== false,
        "Migration creates `{$table}` table");
}

// -------------------------------------------------------------------
// 3. Facility profile columns present
// -------------------------------------------------------------------
echo "\n3. Facility profile columns...\n";
$facilityCols = [
    'destination_url',
    'review_expires_at',
    'reviewer_notes',
    'is_emergency',
    'operates_24x7',
    'has_ambulance',
    'has_icu',
    'has_blood_bank',
    'trauma_care',
    'maternity_services',
    'dialysis',
];
foreach ($facilityCols as $col) {
    assertCondition(strpos($migration, ' `'.$col.'`') !== false ||
        strpos($migration, '`'.$col.'` ') !== false,
        "`{$col}` column present on health_facility_profiles");
}

// -------------------------------------------------------------------
// 4. Emergency records present (112 tel: fallback retained)
// -------------------------------------------------------------------
echo "\n4. Emergency facilities seeded...\n";
assertCondition(strpos($migration, '112') !== false,
    'Emergency 112 number referenced in seeded data');
assertCondition(strpos($migration, 'is_emergency') !== false,
    'is_emergency flag used in seeded data');

// -------------------------------------------------------------------
// 5. Consent log table present
// -------------------------------------------------------------------
echo "\n5. Consent log table...\n";
assertCondition(strpos($migration, 'health_appointment_consents') !== false,
    'health_appointment_consents table created');
assertCondition(strpos($migration, 'consent_text') !== false,
    'consent_text column present on health_appointment_consents');
assertCondition(strpos($migration, 'ip_address') !== false,
    'ip_address column present on health_appointment_consents');

// -------------------------------------------------------------------
// 6. Migration idempotent
// -------------------------------------------------------------------
echo "\n6. Migration idempotency...\n";
assertCondition(strpos($migration, 'CREATE TABLE IF NOT EXISTS') !== false,
    'Uses CREATE TABLE IF NOT EXISTS (idempotent)');
assertCondition(strpos($migration, 'ON DUPLICATE KEY UPDATE') !== false,
    'Uses ON DUPLICATE KEY UPDATE (idempotent upserts)');

// -------------------------------------------------------------------
// 7. HealthcareDirectoryService class exists
// -------------------------------------------------------------------
echo "\n7. Healthcare directory service class...\n";
assertCondition(file_exists($baseDir . '/ai-enterprise/app/AI/HealthcareDirectoryService.php'),
    'HealthcareDirectoryService exists');

// -------------------------------------------------------------------
// 8. Stage 8 API actions registered
// -------------------------------------------------------------------
echo "\n8. Stage 8 API actions...\n";
$apiPath = $baseDir . '/ai-enterprise/api.php';
$api = file_get_contents($apiPath);
$actions = [
    'healthcare-directory-search',
    'healthcare-emergency-contacts',
    'admin-healthcare-items',
    'admin-healthcare-set-status',
];
foreach ($actions as $action) {
    assertCondition(strpos($api, "case '{$action}':") !== false,
        "API action '{$action}' registered");
}

// -------------------------------------------------------------------
// 9. Frontend page exists
// -------------------------------------------------------------------
echo "\n9. Frontend pages...\n";
assertCondition(file_exists($baseDir . '/essential-services.php'),
    'essential-services.php page exists');
assertCondition(file_exists($baseDir . '/admin/essential-admin.php'),
    'admin/essential-admin.php page exists');

// -------------------------------------------------------------------
echo "\n========================================================\n";
if ($failures === 0) {
    echo "ALL STAGE 8 TESTS PASSED.\n";
    echo "========================================================\n";
    exit(0);
}
echo "TEST SUITE FAILED with {$failures} failure(s).\n";
echo "========================================================\n";
exit(1);
