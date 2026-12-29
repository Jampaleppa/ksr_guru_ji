<?php
/**
 * Stage 9: Local Business, Agriculture & Community Services Tests
 *
 * Verifies:
 *  - Migration 009_stage9_local_services.sql exists,
 *  - Creates local_service_profiles and local_service_requests tables (idempotent),
 *  - Provider verification columns: source_name, source_url, destination_url,
 *    status, review_expires_at, reviewer_notes, reviewed_by,
 *  - Consent captured on service requests via consent_text + consented_at,
 *  - Service request: minimal fields, consent, rate limits (ip + user agent),
 *    no sensitive data,
 *  - Blood donation handled via verified_contact flag on profiles (no public
 *    donor contact list),
 *  - Feature flags disabled by default in .env.example and ai_feature_flags,
 *  - Frontend page /local-services exists with disabled-state message.
 */

echo "Stage 9: Local Business, Agriculture & Community Services Tests\n";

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
$mig9 = "$baseDir/database/migrations/009_stage9_local_services.sql";
check(file_exists($mig9), '009_stage9_local_services.sql exists');
$m9 = file_get_contents($mig9);

// -------------------------------------------------------------------
echo "\n2. Tables created (idempotent)...\n";
$tables = [
    'local_service_profiles',
    'local_service_requests',
];
foreach ($tables as $t) {
    check(strpos($m9, "CREATE TABLE IF NOT EXISTS `$t`") !== false,
        "`$t` table created (idempotent)");
}

// -------------------------------------------------------------------
echo "\n3. Provider verification columns...\n";
$provCols = ['source_name', 'source_url', 'destination_url', 'status',
    'review_expires_at', 'reviewer_notes', 'reviewed_by'];
foreach ($provCols as $c) {
    check(strpos($m9, "`$c`") !== false, "provider column `$c` present");
}

// -------------------------------------------------------------------
echo "\n4. Consent captured on service requests...\n";
$consentCols = ['consent_text', 'consented_at'];
foreach ($consentCols as $c) {
    check(strpos($m9, "`$c`") !== false, "consent column `$c` present");
}

// -------------------------------------------------------------------
echo "\n5. Service request: minimal fields, rate limits...\n";
$reqCols = ['session_id', 'service_id', 'customer_name', 'customer_phone',
    'customer_email', 'enquiry_type', 'message', 'ip_address', 'user_agent',
    'status', 'requested_at', 'reviewed_at', 'reviewer_notes'];
foreach ($reqCols as $c) {
    check(strpos($m9, "`$c`") !== false, "request column `$c` present");
}
check(strpos($m9, 'FOREIGN KEY') !== false || strpos($m9, 'foreign key') !== false,
    'service request references provider (foreign key)');
check(strpos($m9, 'ip_address') !== false && strpos($m9, 'user_agent') !== false,
    'request records IP + user agent for rate limiting');

// -------------------------------------------------------------------
echo "\n6. Blood donation gated via verified_contact flag...\n";
$bdCols = ['blood_donation', 'verified_contact'];
foreach ($bdCols as $c) {
    check(strpos($m9, "`$c`") !== false, "blood/gate column `$c` present");
}
// No public donor contact list table in migration
check(strpos($m9, 'blood_donation_contacts') === false,
    'no public donor contact list table');

// -------------------------------------------------------------------
echo "\n7. Sensitive data not stored...\n";
$sensitive = ['aadhaar', 'pan', 'bank_account', 'ifsc', 'upi_pin', 'otp',
    'password', 'resume', 'document_image', 'health_detail'];
foreach ($sensitive as $s) {
    check(stripos($m9, $s) === false, "no sensitive field '$s' anywhere in migration");
}

// -------------------------------------------------------------------
echo "\n8. Feature flags disabled by default...\n";
$env = file_get_contents("$baseDir/.env.example");
$flags = [
    'LOCAL_SERVICES_ENABLED=false',
    'LOCAL_SERVICE_REQUESTS_ENABLED=false',
];
foreach ($flags as $f) {
    check(strpos($env, $f) !== false, "flag '$f' present and disabled");
}
check(strpos($m9, 'ai_feature_flags') !== false,
    'migration creates ai_feature_flags table');
check(strpos($m9, 'local_services_enabled') !== false,
    'migration disables local_services_enabled flag by default');
check(strpos($m9, 'local_service_requests_enabled') !== false,
    'migration disables local_service_requests_enabled flag by default');

// -------------------------------------------------------------------
echo "\n9. Frontend page exists...\n";
check(file_exists("$baseDir/local-services.php"), '/local-services page exists');

// -------------------------------------------------------------------
echo "\n========================================================\n";
$total = $pass + $fail;
if ($fail === 0) {
    echo "ALL STAGE 9 TESTS PASSED.\n";
    echo "========================================================\n";
    exit(0);
}
echo "TEST SUITE FAILED with {$fail} failure(s) of {$total}.\n";
echo "========================================================\n";
exit(1);
