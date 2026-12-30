<?php
/**
 * Stage 22: Healthcare, Pharmacy & Emergency Services Centre Tests
 *
 * Verifies:
 *  - Migration 022_stage22_healthcare_emergency_services.sql exists,
 *  - Creates health_provider_capabilities, health_referral_requests,
 *    health_emergency_directory tables (idempotent),
 *  - Provider capability columns: provider_reference, category, capability_type,
 *    capability_title, evidence_url, district, jurisdiction, verified_at,
 *    review_expires_at, status, reviewer_notes, is_emergency_ready,
 *    operates_24x7,
 *  - Referral request columns: requester_reference, consent_reference,
 *    provider_reference, referral_type, reason_category, priority, status,
 *    provider_response, responded_by, responded_at, district, language_pref,
 *  - Emergency directory columns: entry_title, entry_type, jurisdiction,
 *    district, city, official_url, contact_channel, source_title, source_url,
 *    source_verified_at, review_expires_at, is_24x7, status, reviewer_notes,
 *    language,
 *  - No patient contact data columns in referral table,
 *  - No diagnosis, prescription, medicine dispensing or ambulance dispatch columns,
 *  - Migration idempotent (CREATE TABLE IF NOT EXISTS, ON DUPLICATE KEY UPDATE),
 *  - Feature flag row inserted with enabled=0,
 *  - Public preview page public/healthcare-emergency-centre.html exists,
 *  - Emergency banner references 112,
 *
 * Run via CLI: php tests/stage22_healthcare_emergency_services.php
 */

declare(strict_types=1);

echo "========================================================\n";
echo "KSR GURU JI — Stage 22 Healthcare Pharmacy Emergency Services Tests\n";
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
$migrationPath = $baseDir . '/database/migrations/022_stage22_healthcare_emergency_services.sql';
assertCondition(file_exists($migrationPath), 'Migration 022_stage22_healthcare_emergency_services.sql exists');
$migration = file_get_contents($migrationPath);

// -------------------------------------------------------------------
// 2. Stage 22 tables exist (idempotent)
// -------------------------------------------------------------------
echo "\n2. Stage 22 tables...\n";
$expectedTables = [
    'health_provider_capabilities' => 'CREATE TABLE IF NOT EXISTS `health_provider_capabilities`',
    'health_referral_requests'     => 'CREATE TABLE IF NOT EXISTS `health_referral_requests`',
    'health_emergency_directory'   => 'CREATE TABLE IF NOT EXISTS `health_emergency_directory`',
];
foreach ($expectedTables as $table => $createStmt) {
    assertCondition(strpos($migration, $createStmt) !== false,
        "Migration creates `{$table}` table");
}

// -------------------------------------------------------------------
// 3. Provider capability columns present
// -------------------------------------------------------------------
echo "\n3. Provider capability columns...\n";
$capCols = [
    'provider_reference',
    'category',
    'capability_type',
    'capability_title',
    'evidence_url',
    'district',
    'jurisdiction',
    'verified_at',
    'review_expires_at',
    'status',
    'reviewer_notes',
    'is_emergency_ready',
    'operates_24x7',
];
foreach ($capCols as $col) {
    assertCondition(strpos($migration, ' `'.$col.'`') !== false ||
        strpos($migration, '`'.$col.'` ') !== false,
        "`{$col}` column present on health_provider_capabilities");
}

// -------------------------------------------------------------------
// 4. Referral request columns present
// -------------------------------------------------------------------
echo "\n4. Referral request columns...\n";
$referralCols = [
    'requester_reference',
    'consent_reference',
    'provider_reference',
    'referral_type',
    'reason_category',
    'priority',
    'status',
    'provider_response',
    'responded_by',
    'responded_at',
    'district',
    'language_pref',
];
foreach ($referralCols as $col) {
    assertCondition(strpos($migration, ' `'.$col.'`') !== false ||
        strpos($migration, '`'.$col.'` ') !== false,
        "`{$col}` column present on health_referral_requests");
}

// -------------------------------------------------------------------
// 5. No patient contact data in referral table
// -------------------------------------------------------------------
echo "\n5. No patient contact data in referrals...\n";
assertCondition(strpos($migration, ' `patient_phone`') === false &&
    strpos($migration, ' `patient_email`') === false &&
    strpos($migration, ' `patient_name`') === false,
    'No patient contact data columns in health_referral_requests');

// -------------------------------------------------------------------
// 6. No diagnosis/prescription/ambulance columns
// -------------------------------------------------------------------
echo "\n6. No diagnosis/prescription/ambulance columns...\n";
assertCondition(strpos($migration, ' `diagnosis`') === false &&
    strpos($migration, ' `prescription`') === false &&
    strpos($migration, ' `medicine_dispensed`') === false &&
    strpos($migration, ' `ambulance_dispatch`') === false,
    'No diagnosis, prescription, medicine dispensing or ambulance dispatch columns');

// -------------------------------------------------------------------
// 7. Emergency directory columns present
// -------------------------------------------------------------------
echo "\n7. Emergency directory columns...\n";
$emergCols = [
    'entry_title',
    'entry_type',
    'jurisdiction',
    'district',
    'city',
    'official_url',
    'contact_channel',
    'source_title',
    'source_url',
    'source_verified_at',
    'review_expires_at',
    'is_24x7',
    'status',
    'reviewer_notes',
    'language',
];
foreach ($emergCols as $col) {
    assertCondition(strpos($migration, ' `'.$col.'`') !== false ||
        strpos($migration, '`'.$col.'` ') !== false,
        "`{$col}` column present on health_emergency_directory");
}

// -------------------------------------------------------------------
// 8. Migration idempotent
// -------------------------------------------------------------------
echo "\n8. Migration idempotency...\n";
assertCondition(strpos($migration, 'CREATE TABLE IF NOT EXISTS') !== false,
    'Uses CREATE TABLE IF NOT EXISTS (idempotent)');
assertCondition(strpos($migration, 'ON DUPLICATE KEY UPDATE') !== false,
    'Uses ON DUPLICATE KEY UPDATE (idempotent upserts)');

// -------------------------------------------------------------------
// 9. Feature flag row present, disabled by default
// -------------------------------------------------------------------
echo "\n9. Feature flag...\n";
assertCondition(strpos($migration, 'healthcare_emergency_services') !== false,
    'healthcare_emergency_services feature flag referenced');
assertCondition((bool) preg_match("/'healthcare_emergency_services',\s*0\s*,/", $migration),
    'Feature flag defaults to disabled (enabled=0)');

// -------------------------------------------------------------------
// 10. Public preview page exists
// -------------------------------------------------------------------
echo "\n10. Frontend page...\n";
assertCondition(file_exists($baseDir . '/public/healthcare-emergency-centre.html'),
    'public/healthcare-emergency-centre.html exists');
$page = file_get_contents($baseDir . '/public/healthcare-emergency-centre.html');
assertCondition(strpos($page, 'Healthcare') !== false,
    'Public page references Healthcare');
assertCondition(strpos($page, '112') !== false,
    'Public page references emergency number 112');

// -------------------------------------------------------------------
echo "\n========================================================\n";
if ($failures === 0) {
    echo "ALL STAGE 22 TESTS PASSED.\n";
    echo "========================================================\n";
    exit(0);
}
echo "TEST SUITE FAILED with {$failures} failure(s).\n";
echo "========================================================\n";
exit(1);
