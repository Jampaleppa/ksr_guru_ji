<?php
/**
 * Stage 21: Agriculture, Farmers & Rural Business Centre Tests
 *
 * Verifies:
 *  - Migration 021_stage21_agriculture_rural_business.sql exists,
 *  - Creates agri_farmer_profiles, agri_crop_seasons, agri_listings,
 *    agri_trade_requests, agri_source_registry tables (idempotent),
 *  - Farmer profile columns: farmer_reference, consent_reference, district,
 *    farm_size_acres, primary_crop, language_pref, status,
 *  - Crop season columns: season_name, crop_type, district, planting_from,
 *    planting_to, harvest_from, harvest_to, source_url, review_expires_at,
 *  - Listing columns: category, title, district, price, status, approved_by,
 *  - Trade request columns: buyer_reference, category, district, status,
 *  - Source registry columns: source_type, official_url, jurisdiction,
 *    source_verified_at, review_expires_at, status,
 *  - Migration idempotent (CREATE TABLE IF NOT EXISTS, ON DUPLICATE KEY UPDATE),
 *  - Feature flag row inserted with enabled=0,
 *  - Public preview page public/agriculture-centre.html exists,
 *  - No direct identifiers in farmer profile tables (phone/email columns absent),
 *  - No payment columns in listings or trade requests,
 *
 * Run via CLI: php tests/stage21_agriculture_rural_business.php
 */

declare(strict_types=1);

echo "========================================================\n";
echo "KSR GURU JI — Stage 21 Agriculture, Farmers & Rural Business Centre Tests\n";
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
$migrationPath = $baseDir . '/database/migrations/021_stage21_agriculture_rural_business.sql';
assertCondition(file_exists($migrationPath), 'Migration 021_stage21_agriculture_rural_business.sql exists');
$migration = file_get_contents($migrationPath);

// -------------------------------------------------------------------
// 2. Stage 21 tables exist (idempotent)
// -------------------------------------------------------------------
echo "\n2. Stage 21 tables...\n";
$expectedTables = [
    'agri_farmer_profiles'    => 'CREATE TABLE IF NOT EXISTS `agri_farmer_profiles`',
    'agri_crop_seasons'       => 'CREATE TABLE IF NOT EXISTS `agri_crop_seasons`',
    'agri_listings'           => 'CREATE TABLE IF NOT EXISTS `agri_listings`',
    'agri_trade_requests'     => 'CREATE TABLE IF NOT EXISTS `agri_trade_requests`',
    'agri_source_registry'    => 'CREATE TABLE IF NOT EXISTS `agri_source_registry`',
];
foreach ($expectedTables as $table => $createStmt) {
    assertCondition(strpos($migration, $createStmt) !== false,
        "Migration creates `{$table}` table");
}

// -------------------------------------------------------------------
// 3. Farmer profile columns present
// -------------------------------------------------------------------
echo "\n3. Farmer profile columns...\n";
$farmerCols = [
    'farmer_reference',
    'consent_reference',
    'district',
    'farm_size_acres',
    'primary_crop',
    'language_pref',
    'status',
];
foreach ($farmerCols as $col) {
    assertCondition(strpos($migration, ' `'.$col.'`') !== false ||
        strpos($migration, '`'.$col.'` ') !== false,
        "`{$col}` column present on agri_farmer_profiles");
}

// -------------------------------------------------------------------
// 4. No direct identifiers in farmer profile table
// -------------------------------------------------------------------
echo "\n4. No direct identifiers in farmer profiles...\n";
assertCondition(strpos($migration, ' `phone_number`') === false &&
    strpos($migration, ' `email_address`') === false,
    'No phone_number or email_address columns in agri_farmer_profiles');

// -------------------------------------------------------------------
// 5. Crop season columns present
// -------------------------------------------------------------------
echo "\n5. Crop season columns...\n";
$cropCols = [
    'season_name',
    'crop_type',
    'district',
    'planting_from',
    'planting_to',
    'harvest_from',
    'harvest_to',
    'source_url',
    'review_expires_at',
];
foreach ($cropCols as $col) {
    assertCondition(strpos($migration, ' `'.$col.'`') !== false ||
        strpos($migration, '`'.$col.'` ') !== false,
        "`{$col}` column present on agri_crop_seasons");
}

// -------------------------------------------------------------------
// 6. Listing columns present
// -------------------------------------------------------------------
echo "\n6. Listing columns...\n";
$listingCols = [
    'category',
    'title',
    'district',
    'price',
    'status',
    'approved_by',
    'source_verified',
];
foreach ($listingCols as $col) {
    assertCondition(strpos($migration, ' `'.$col.'`') !== false ||
        strpos($migration, '`'.$col.'` ') !== false,
        "`{$col}` column present on agri_listings");
}

// -------------------------------------------------------------------
// 7. Trade request columns present
// -------------------------------------------------------------------
echo "\n7. Trade request columns...\n";
$tradeCols = [
    'buyer_reference',
    'category',
    'district',
    'status',
];
foreach ($tradeCols as $col) {
    assertCondition(strpos($migration, ' `'.$col.'`') !== false ||
        strpos($migration, '`'.$col.'` ') !== false,
        "`{$col}` column present on agri_trade_requests");
}

// -------------------------------------------------------------------
// 8. Source registry columns present
// -------------------------------------------------------------------
echo "\n8. Source registry columns...\n";
$sourceCols = [
    'source_type',
    'official_url',
    'jurisdiction',
    'source_verified_at',
    'review_expires_at',
    'status',
];
foreach ($sourceCols as $col) {
    assertCondition(strpos($migration, ' `'.$col.'`') !== false ||
        strpos($migration, '`'.$col.'` ') !== false,
        "`{$col}` column present on agri_source_registry");
}

// -------------------------------------------------------------------
// 9. Migration idempotent
// -------------------------------------------------------------------
echo "\n9. Migration idempotency...\n";
assertCondition(strpos($migration, 'CREATE TABLE IF NOT EXISTS') !== false,
    'Uses CREATE TABLE IF NOT EXISTS (idempotent)');
assertCondition(strpos($migration, 'ON DUPLICATE KEY UPDATE') !== false,
    'Uses ON DUPLICATE KEY UPDATE (idempotent upserts)');

// -------------------------------------------------------------------
// 10. Feature flag row present, disabled by default
// -------------------------------------------------------------------
echo "\n10. Feature flag...\n";
assertCondition(strpos($migration, 'agriculture_rural_business') !== false,
    'agriculture_rural_business feature flag referenced');
assertCondition((bool) preg_match("/'agriculture_rural_business',\s*0\s*,/", $migration),
    'Feature flag defaults to disabled (enabled=0)');

// -------------------------------------------------------------------
// 11. No payment columns in listings or trade requests
// -------------------------------------------------------------------
echo "\n11. No payment columns...\n";
assertCondition(strpos($migration, ' `payment_id`') === false &&
    strpos($migration, ' `razorpay`') === false,
    'No payment columns in Stage 21 tables');

// -------------------------------------------------------------------
// 12. Public preview page exists
// -------------------------------------------------------------------
echo "\n12. Frontend page...\n";
assertCondition(file_exists($baseDir . '/public/agriculture-centre.html'),
    'public/agriculture-centre.html exists');
$page = file_get_contents($baseDir . '/public/agriculture-centre.html');
assertCondition(strpos($page, 'Agriculture') !== false,
    'Public page references Agriculture');

// -------------------------------------------------------------------
echo "\n========================================================\n";
if ($failures === 0) {
    echo "ALL STAGE 21 TESTS PASSED.\n";
    echo "========================================================\n";
    exit(0);
}
echo "TEST SUITE FAILED with {$failures} failure(s).\n";
echo "========================================================\n";
exit(1);
