<?php
/**
 * Stage 10: Business & Employment Ecosystem Tests
 *
 * Verifies:
 *  - Migration 010_stage10_business_employment.sql exists,
 *  - Creates business_enquiries, seller_onboarding, job_listings,
 *    job_applications tables (idempotent),
 *  - All records default to pending_review / pending status,
 *  - No Aadhaar/PAN, bank details, OTPs, passwords, identity document
 *    images or resume file blobs stored,
 *  - Job application has consent + pseudonymous applicant reference hash,
 *  - Feature flags disabled by default in .env.example,
 *  - Frontend page /business-services exists.
 */

echo "Stage 10: Business & Employment Ecosystem Tests\n";

$baseDir = dirname(__DIR__);
$pass = 0;
$fail = 0;
$total = 0;

function check(bool $c, string $m): void {
    global $pass, $fail, $total;
    $total++;
    if ($c) { $pass++; echo "  ✓ $m\n"; }
    else { $fail++; echo "  ✕ $m\n"; }
}

// -------------------------------------------------------------------
echo "\n1. Migration file exists...\n";
$mig10 = "$baseDir/database/migrations/010_stage10_business_employment.sql";
check(file_exists($mig10), '010_stage10_business_employment.sql exists');
$m10 = file_get_contents($mig10);

// -------------------------------------------------------------------
echo "\n2. Tables created (idempotent)...\n";
$tables = [
    'business_enquiries',
    'seller_onboarding',
    'job_listings',
    'job_applications',
];
foreach ($tables as $t) {
    check(strpos($m10, "CREATE TABLE IF NOT EXISTS `$t`") !== false,
        "`$t` table created (idempotent)");
}

// -------------------------------------------------------------------
echo "\n3. Default pending-review status...\n";
check(strpos($m10, 'pending_review') !== false,
    'pending_review default status present');
check(strpos($m10, 'pending') !== false, 'pending default status present');
check(stripos($m10, 'reviewed_by') !== false, 'reviewed_by column present');

// -------------------------------------------------------------------
echo "\n4. Seller onboarding / verification columns...\n";
$sellerCols = ['business_name', 'category', 'city', 'verification_status'];
foreach ($sellerCols as $c) {
    check(strpos($m10, "`$c`") !== false, "seller column `$c` present");
}

// -------------------------------------------------------------------
echo "\n5. Job listing / application columns...\n";
$jobCols = ['job_title', 'employer_name', 'city', 'status'];
foreach ($jobCols as $c) {
    check(strpos($m10, "`$c`") !== false, "job column `$c` present");
}
check(strpos($m10, 'applicant_ref_hash') !== false,
    'pseudonymous applicant_ref_hash present');
check(strpos($m10, 'consent_text') !== false,
    'job application consent_text present');

// -------------------------------------------------------------------
echo "\n6. No sensitive personal/financial data stored...\n";
$sensitive = ['aadhaar', 'pan', 'bank_account', 'ifsc', 'upi_pin', 'otp',
    'password', 'resume_blob', 'identity_document'];
foreach ($sensitive as $s) {
    check(stripos($m10, $s) === false, "no sensitive field '$s' anywhere in migration");
}

// -------------------------------------------------------------------
echo "\n7. Feature flags disabled by default...\n";
$env = file_get_contents("$baseDir/.env.example");
$flags = [
    'BUSINESS_ENQUIRIES_ENABLED=false',
    'SELLER_ONBOARDING_ENABLED=false',
    'BUSINESS_CAMPAIGNS_ENABLED=false',
    'JOB_LISTINGS_ENABLED=false',
    'JOB_APPLICATIONS_ENABLED=false',
    'PARTNER_ENQUIRIES_ENABLED=false',
];
foreach ($flags as $f) {
    check(strpos($env, $f) !== false, "flag '$f' present and disabled");
}

// -------------------------------------------------------------------
echo "\n8. Frontend page exists...\n";
check(file_exists("$baseDir/business-services.php"), '/business-services page exists');

// -------------------------------------------------------------------
echo "\n========================================================\n";
$total = $pass + $fail;
if ($fail === 0) {
    echo "ALL STAGE 10 TESTS PASSED.\n";
    echo "========================================================\n";
    exit(0);
}
echo "TEST SUITE FAILED with {$fail} failure(s) of {$total}.\n";
echo "========================================================\n";
exit(1);
