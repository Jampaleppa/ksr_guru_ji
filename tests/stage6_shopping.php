<?php
/**
 * Stage 6: WhatsApp Shopping Tests
 *
 * Verifies:
 *  - Migration 006_stage6_voice_shopping.sql exists,
 *  - Creates ai_wa_search_results, ai_wa_cart, ai_wa_order_drafts,
 *    ai_feature_flags tables (idempotent),
 *  - Feature flags for Stage 6 exist and are DISABLED by default,
 *  - Cart/search/order drafts are keyed per WhatsApp contact (not shared),
 *  - Order drafts carry status staging_draft_only (never live),
 *  - Migration marked STAGING ONLY with explicit approval requirement,
 *  - WhatsAppShoppingAgent + WhatsAppMarketplaceConnector classes exist,
 *  - CommunicationWorker routes shopping commands before the general agent,
 *  - No production order/payment fields stored (no COD/UPI/payment/card).
 *
 * Run via CLI: php tests/stage6_shopping.php
 */

declare(strict_types=1);

echo "========================================================\n";
echo "KSR GURU JI — Stage 6 WhatsApp Shopping Tests\n";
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
$migrationPath = $baseDir . '/database/migrations/006_stage6_voice_shopping.sql';
assertCondition(file_exists($migrationPath), 'Migration 006_stage6_voice_shopping.sql exists');
$migration = file_get_contents($migrationPath);

// -------------------------------------------------------------------
// 2. Stage 6 tables exist (idempotent)
// -------------------------------------------------------------------
echo "\n2. Stage 6 tables...\n";
$expectedTables = [
    'ai_wa_search_results'   => 'CREATE TABLE IF NOT EXISTS `ai_wa_search_results`',
    'ai_wa_cart'             => 'CREATE TABLE IF NOT EXISTS `ai_wa_cart`',
    'ai_wa_order_drafts'     => 'CREATE TABLE IF NOT EXISTS `ai_wa_order_drafts`',
    'ai_feature_flags'       => 'CREATE TABLE IF NOT EXISTS `ai_feature_flags`',
];
foreach ($expectedTables as $table => $createStmt) {
    assertCondition(strpos($migration, $createStmt) !== false,
        "Migration creates `{$table}` table");
}

// -------------------------------------------------------------------
// 3. Order draft status is staging_draft_only (never live)
// -------------------------------------------------------------------
echo "\n3. Order draft status is staging_draft_only...\n";
assertCondition(strpos($migration, 'staging_draft_only') !== false,
    'ai_wa_order_drafts status defaults to staging_draft_only');
assertCondition(strpos($migration, 'ai_wa_order_drafts') !== false,
    'ai_wa_order_drafts table present');

// -------------------------------------------------------------------
// 4. Per-contact scoping (search/cart/draft keyed by contact)
// -------------------------------------------------------------------
echo "\n4. Per-contact scoping...\n";
assertCondition(strpos($migration, '`contact_id`') !== false,
    'Tables keyed by contact_id (per WhatsApp recipient)');
assertCondition(strpos($migration, 'UNIQUE KEY `uk_contact_sku`') !== false,
    'ai_wa_cart unique per contact+sku');
assertCondition(strpos($migration, 'UNIQUE KEY `uk_contact_latest_draft`') !== false,
    'ai_wa_order_drafts one latest draft per contact');

// -------------------------------------------------------------------
// 5. Feature flags present and DISABLED (staging only)
// -------------------------------------------------------------------
echo "\n5. Stage 6 feature flags exist and are DISABLED...\n";
$flags = [
    'whatsapp_shopping' => 0,
    'voice_bridge'      => 0,
];
foreach ($flags as $flagName => $expected) {
    $needle = "'{$flagName}',";
    $pos = strpos($migration, $needle);
    $seeded = $pos !== false;
    $disabled = false;
    if ($seeded) {
        $tail = substr($migration, $pos, 220);
        $disabled = strpos($tail, ' 0)') !== false;
    }
    assertCondition($seeded, "Feature flag `{flagName}` seeded");
    assertCondition($disabled, "Feature flag `{$flagName}` defaults to disabled (0)");
}

// -------------------------------------------------------------------
// 6. No live order/payment production fields
// -------------------------------------------------------------------
echo "\n6. No live order/payment production fields...\n";
$liveOrderCols = ['cod','upi','payment_method','card_number','cvv','bank_account','order_api_url'];
foreach ($liveOrderCols as $col) {
    assertCondition(strpos($migration, ' `'.$col.'`') === false &&
        strpos($migration, '`'.$col.'` ') === false,
        "No `{$col}` production order/payment column in Stage 6 migration");
}

// -------------------------------------------------------------------
// 7. Marketplace connector + shopping agent exist
// -------------------------------------------------------------------
echo "\n7. WhatsApp shopping classes...\n";
assertCondition(file_exists($baseDir . '/WhatsApp/app/Services/WhatsAppMarketplaceConnector.php'),
    'WhatsAppMarketplaceConnector exists');
assertCondition(file_exists($baseDir . '/WhatsApp/app/Services/WhatsAppShoppingAgent.php'),
    'WhatsAppShoppingAgent exists');

// -------------------------------------------------------------------
// 8. Worker routes shopping commands before general agent
// -------------------------------------------------------------------
echo "\n8. Worker routes shopping commands...\n";
$worker = file_get_contents($baseDir . '/WhatsApp/app/Services/CommunicationWorker.php');
assertCondition(strpos($worker, 'WhatsAppShoppingAgent') !== false,
    'CommunicationWorker instantiates WhatsAppShoppingAgent');
assertCondition(strpos($worker, 'isShoppingCommand') !== false,
    'CommunicationWorker has isShoppingCommand');
assertCondition(strpos($worker, 'Route explicit WhatsApp shopping commands') !== false,
    'Worker routes shopping commands before general agent');

// -------------------------------------------------------------------
// 9. Migration idempotent
// -------------------------------------------------------------------
echo "\n9. Migration idempotency...\n";
assertCondition(strpos($migration, 'CREATE TABLE IF NOT EXISTS') !== false,
    'Uses CREATE TABLE IF NOT EXISTS (idempotent)');
assertCondition(strpos($migration, 'ON DUPLICATE KEY UPDATE') !== false,
    'Uses ON DUPLICATE KEY UPDATE (idempotent upserts)');

// -------------------------------------------------------------------
// 10. Staging-only safety markers
// -------------------------------------------------------------------
echo "\n10. Staging-only safety markers...\n";
assertCondition(stripos($migration, 'STAGING ONLY') !== false,
    'Migration marked STAGING ONLY');
assertCondition(stripos($migration, 'explicit approval') !== false,
    'Migration references explicit approval before production use');
assertCondition(stripos($migration, 'production') !== false,
    'Migration references production protection');

echo "\n========================================================\n";
if ($failures === 0) {
    echo "ALL STAGE 6 TESTS PASSED.\n";
    echo "========================================================\n";
    exit(0);
}
echo "TEST SUITE FAILED with {$failures} failure(s).\n";
echo "========================================================\n";
exit(1);
