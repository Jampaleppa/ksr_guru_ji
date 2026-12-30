<?php
/**
 * Stage 23: Citizen Help & Public Information Centre Tests
 *
 * Verifies:
 *  - Migration 023_stage23_citizen_help_public_info.sql exists,
 *  - Creates ksr_citizen_service_sources, ksr_citizen_assistance_cases,
 *    ksr_citizen_grievance_refs tables (idempotent),
 *  - Source columns: source_title, official_url, jurisdiction,
 *    source_verified_at, review_expires_at, language, human_review_status,
 *    reviewed_by, reviewed_at, is_active, notes,
 *  - Case columns: customer_reference (opaque), consent_reference,
 *    redacted_summary, human_review_status, reviewed_by, reviewed_at,
 *    language, is_high_impact,
 *  - Grievance columns: customer_reference, official_portal_ref,
 *    grievance_category, language, source_portal, portal_url, status,
 *  - No Aadhaar/PAN, OTPs, passwords, bank credentials or document scans,
 *  - Migration idempotent (CREATE TABLE IF NOT EXISTS, ON DUPLICATE KEY UPDATE),
 *  - Feature flag row inserted with enabled=0,
 *  - Public preview page public/citizen-services-centre.html exists,
 *  - Page includes fraud awareness, no government endorsement claim,
 *  - Page references Kannada/English languages,
 *
 * Run via CLI: php tests/stage23_citizen_help_public_info.php
 */

declare(strict_types=1);

echo "========================================================\n";
echo "KSR GURU JI — Stage 23 Citizen Help & Public Information Tests\n";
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
$migrationPath = $baseDir . '/database/migrations/023_stage23_citizen_help_public_info.sql';
assertCondition(file_exists($migrationPath), 'Migration 023_stage23_citizen_help_public_info.sql exists');
$migration = file_get_contents($migrationPath);

// -------------------------------------------------------------------
// 2. Stage 23 tables exist (idempotent)
// -------------------------------------------------------------------
echo "\n2. Stage 23 tables...\n";
$expectedTables = [
    'ksr_citizen_service_sources'   => 'CREATE TABLE IF NOT EXISTS `ksr_citizen_service_sources`',
    'ksr_citizen_assistance_cases'  => 'CREATE TABLE IF NOT EXISTS `ksr_citizen_assistance_cases`',
    'ksr_citizen_grievance_refs'    => 'CREATE TABLE IF NOT EXISTS `ksr_citizen_grievance_refs`',
];
foreach ($expectedTables as $table => $createStmt) {
    assertCondition(strpos($migration, $createStmt) !== false,
        "Migration creates `{$table}` table");
}

// -------------------------------------------------------------------
// 3. Source table columns present
// -------------------------------------------------------------------
echo "\n3. Citizen service source columns...\n";
$sourceCols = [
    'source_title',
    'official_url',
    'jurisdiction',
    'source_verified_at',
    'review_expires_at',
    'language',
    'human_review_status',
    'reviewed_by',
    'reviewed_at',
    'is_active',
    'notes',
];
foreach ($sourceCols as $col) {
    assertCondition(strpos($migration, ' `'.$col.'`') !== false ||
        strpos($migration, '`'.$col.'` ') !== false,
        "`{$col}` column present on ksr_citizen_service_sources");
}

// -------------------------------------------------------------------
// 4. Assistance case columns present
// -------------------------------------------------------------------
echo "\n4. Citizen assistance case columns...\n";
$caseCols = [
    'customer_reference',
    'consent_reference',
    'redacted_summary',
    'human_review_status',
    'reviewed_by',
    'reviewed_at',
    'language',
    'is_high_impact',
];
foreach ($caseCols as $col) {
    assertCondition(strpos($migration, ' `'.$col.'`') !== false ||
        strpos($migration, '`'.$col.'` ') !== false,
        "`{$col}` column present on ksr_citizen_assistance_cases");
}

// -------------------------------------------------------------------
// 5. Grievance reference columns present
// -------------------------------------------------------------------
echo "\n5. Citizen grievance reference columns...\n";
$grievanceCols = [
    'customer_reference',
    'official_portal_ref',
    'grievance_category',
    'language',
    'source_portal',
    'portal_url',
    'status',
];
foreach ($grievanceCols as $col) {
    assertCondition(strpos($migration, ' `'.$col.'`') !== false ||
        strpos($migration, '`'.$col.'` ') !== false,
        "`{$col}` column present on ksr_citizen_grievance_refs");
}

// -------------------------------------------------------------------
// 6. No Aadhaar/PAN/OTP/password/bank/document columns
// -------------------------------------------------------------------
echo "\n6. No sensitive credential columns...\n";
assertCondition(strpos($migration, ' `aadhaar`') === false &&
    strpos($migration, ' `pan`') === false &&
    strpos($migration, ' `otp`') === false &&
    strpos($migration, ' `password`') === false &&
    strpos($migration, ' `bank`') === false &&
    strpos($migration, ' `credential`') === false &&
    strpos($migration, ' `document`') === false,
    'No Aadhaar/PAN/OTP/password/bank/credential/document columns in migration');

// -------------------------------------------------------------------
// 7. Migration idempotent
// -------------------------------------------------------------------
echo "\n7. Migration idempotency...\n";
assertCondition(strpos($migration, 'CREATE TABLE IF NOT EXISTS') !== false,
    'Uses CREATE TABLE IF NOT EXISTS (idempotent)');
assertCondition(strpos($migration, 'ON DUPLICATE KEY UPDATE') !== false,
    'Uses ON DUPLICATE KEY UPDATE (idempotent upserts)');

// -------------------------------------------------------------------
// 8. Feature flag row present, disabled by default
// -------------------------------------------------------------------
echo "\n8. Feature flag...\n";
assertCondition(strpos($migration, 'citizen_help_public_information') !== false,
    'citizen_help_public_information feature flag referenced');
assertCondition((bool) preg_match("/'citizen_help_public_information',\s*0\s*,/", $migration),
    'Feature flag defaults to disabled (enabled=0)');

// -------------------------------------------------------------------
// 9. Public preview page exists
// -------------------------------------------------------------------
echo "\n9. Frontend page...\n";
assertCondition(file_exists($baseDir . '/public/citizen-services-centre.html'),
    'public/citizen-services-centre.html exists');
$page = file_get_contents($baseDir . '/public/citizen-services-centre.html');
assertCondition(strpos($page, 'Citizen') !== false,
    'Public page references Citizen Help');
assertCondition(strpos($page, 'Kannada') !== false && strpos($page, 'English') !== false,
    'Public page supports Kannada and English');
assertCondition(strpos($page, 'government agency') !== false &&
    strpos($page, 'Not a government agency') !== false,
    'Public page disclaims government endorsement');
assertCondition(strpos($page, 'official portals') !== false,
    'Public page directs to official portals');
assertCondition(strpos($page, 'OTP') !== false ||
    strpos($page, 'otp') !== false,
    'Public page references OTP safety');

// -------------------------------------------------------------------
echo "\n========================================================\n";
if ($failures === 0) {
    echo "ALL STAGE 23 TESTS PASSED.\n";
    echo "========================================================\n";
    exit(0);
}
echo "TEST SUITE FAILED with {$failures} failure(s).\n";
echo "========================================================\n";
exit(1);
