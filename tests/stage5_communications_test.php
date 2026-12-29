<?php
/**
 * Stage 5: Communications Tests
 *
 * Verifies:
 *  - Migration 005_stage5_communications.sql exists,
 *  - Creates communications, whatsapp_policy_templates,
 *    whatsapp_webhook_security, customer_service_window tables,
 *  - Communications table has direction, channel, status, webhook_verified,
 *    service_window_ok, consent_ok fields (policy gates),
 *  - whatsapp_policy_templates seeded with approved templates only,
 *  - whatsapp_webhook_security supports signature + replay detection,
 *  - customer_service_window has service window + consent/opt-out columns,
 *  - Feature flags for Stage 5 exist and are DISABLED by default,
 *  - No OTPs, passwords or sensitive documents stored in communication tables,
 *  - Migration is idempotent (CREATE IF NOT EXISTS + INSERT IGNORE).
 *
 * Run via CLI: php tests/stage5_communications_test.php
 */

declare(strict_types=1);

echo "========================================================\n";
echo "KSR GURU JI — Stage 5 Communications Tests\n";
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
$migrationPath = $baseDir . '/database/migrations/005_stage5_communications.sql';
assertCondition(file_exists($migrationPath), 'Migration 005_stage5_communications.sql exists');
$migration = file_get_contents($migrationPath);

// -------------------------------------------------------------------
// 2. Communication tables exist
// -------------------------------------------------------------------
echo "\n2. Communication tables...\n";
$expectedTables = [
    'communications'             => 'CREATE TABLE IF NOT EXISTS `communications`',
    'whatsapp_policy_templates'  => 'CREATE TABLE IF NOT EXISTS `whatsapp_policy_templates`',
    'whatsapp_webhook_security'  => 'CREATE TABLE IF NOT EXISTS `whatsapp_webhook_security`',
    'customer_service_window'    => 'CREATE TABLE IF NOT EXISTS `customer_service_window`',
];

foreach ($expectedTables as $table => $createStmt) {
    assertCondition(strpos($migration, $createStmt) !== false,
        "Migration creates `{$table}` table");
}

// -------------------------------------------------------------------
// 3. Communications: policy gates present
// -------------------------------------------------------------------
echo "\n3. Communications: policy gate columns...\n";
$gateColumns = [
    'webhook_verified',   // webhook passed signature check
    'service_window_ok',  // within 24h service window
    'consent_ok',         // user consented to channel
];
foreach ($gateColumns as $col) {
    assertCondition(strpos($migration, "`{$col}`") !== false,
        "communications has `{col}` policy gate column");
}

$policyCols = ['channel', 'direction', 'status', 'error_code', 'provider'];
foreach ($policyCols as $col) {
    assertCondition(strpos($migration, "`{$col}`") !== false,
        "communications has `{col}` column");
}

// -------------------------------------------------------------------
// 4. Communications: no sensitive documents/passwords/OTPs stored
// -------------------------------------------------------------------
echo "\n4. Communications: no sensitive raw data...\n";
$sensitiveCols = ['password','otp','otp_code','verification_code','cvv','card_number','bank_account'];
foreach ($sensitiveCols as $rawCol) {
    assertCondition(strpos($migration, $rawCol) === false,
        "No raw `{rawCol}` column stored in communications");
}

// -------------------------------------------------------------------
// 5. WhatsApp policy templates: seeded approved templates
// -------------------------------------------------------------------
echo "\n5. WhatsApp policy templates: seeded and approved...\n";
assertCondition(strpos($migration, 'template_name') !== false,
    'whatsapp_policy_templates has template_name');
assertCondition(strpos($migration, 'is_active') !== false,
    'whatsapp_policy_templates has is_active');
assertCondition(strpos($migration, 'category') !== false,
    'whatsapp_policy_templates has category');
assertCondition(strpos($migration, "'text'") !== false || strpos($migration, '"text"') !== false,
    'whatsapp_policy_templates seeded with text template');
assertCondition(strpos($migration, "'approved'") !== false || strpos($migration, '"approved"') !== false,
    'whatsapp_policy_templates seeded with approved status');

// -------------------------------------------------------------------
// 6. Webhook security: signature + replay detection
// -------------------------------------------------------------------
echo "\n6. Webhook security: signature + replay...\n";
assertCondition(strpos($migration, 'webhook_id') !== false &&
    strpos($migration, 'UNIQUE') !== false,
    'whatsapp_webhook_security has unique webhook_id (idempotency)');
assertCondition(strpos($migration, 'signature_valid') !== false,
    'whatsapp_webhook_security records signature_valid');
assertCondition(strpos($migration, 'replay_detected') !== false,
    'whatsapp_webhook_security records replay_detected');

// -------------------------------------------------------------------
// 7. Customer service window: 24h window + consent/opt-out
// -------------------------------------------------------------------
echo "\n7. Customer service window: window + consent/opt-out...\n";
assertCondition(strpos($migration, 'window_expires_at') !== false,
    'customer_service_window has window_expires_at');
assertCondition(strpos($migration, 'last_inbound_at') !== false,
    'customer_service_window has last_inbound_at');
assertCondition(strpos($migration, 'opted_out_at') !== false,
    'customer_service_window has opted_out_at');
assertCondition(strpos($migration, 'consent_whatsapp') !== false,
    'customer_service_window has consent_whatsapp');
assertCondition(strpos($migration, 'consent_version') !== false,
    'customer_service_window has consent_version');

// -------------------------------------------------------------------
// 8. Feature flags present and DISABLED (staging only)
// -------------------------------------------------------------------
echo "\n8. Stage 5 feature flags exist and are DISABLED...\n";
$flags = [
    'ai_whatsapp_inbound_enabled',
    'ai_whatsapp_outbound_enabled',
    'ai_consent_required_for_outbound',
    'ai_service_window_enforcement',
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
// 9. Migration is idempotent
// -------------------------------------------------------------------
echo "\n9. Migration idempotency...\n";
assertCondition(strpos($migration, 'CREATE TABLE IF NOT EXISTS') !== false,
    'Uses CREATE TABLE IF NOT EXISTS (idempotent)');
assertCondition(strpos($migration, 'INSERT IGNORE INTO') !== false,
    'Uses INSERT IGNORE INTO feature_flags (idempotent seed)');
assertCondition(strpos($migration, 'SET FOREIGN_KEY_CHECKS = 1') !== false,
    'Restores FOREIGN_KEY_CHECKS at end');

// -------------------------------------------------------------------
// 10. Staging-only safety markers present
// -------------------------------------------------------------------
echo "\n10. Staging-only safety markers...\n";
assertCondition(stripos($migration, 'STAGING ONLY') !== false,
    'Migration marked STAGING ONLY');
assertCondition(stripos($migration, 'explicit approval') !== false,
    'Migration references explicit approval before production use');
assertCondition(stripos($migration, 'synthetic') !== false,
    'Migration references synthetic/staging-only data');

// -------------------------------------------------------------------
echo "\n========================================================\n";
if ($failures === 0) {
    echo "ALL STAGE 5 TESTS PASSED.\n";
    echo "========================================================\n";
    exit(0);
}
echo "TEST SUITE FAILED with {$failures} failure(s).\n";
echo "========================================================\n";
exit(1);
