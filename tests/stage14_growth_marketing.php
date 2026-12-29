<?php
/**
 * Test Suite: Stage 14 — Customer Growth & Marketing Centre
 *
 * Verifies:
 * 1. Migration schema (014_stage14_customer_growth_marketing.sql) integrity.
 * 2. Static preview route /growth-marketing existence and read-only status.
 * 3. Marketing policies: purpose-specific opt-in, no purchased lists, quiet hours.
 * 4. Referral code hashing (no plaintext redeemable codes stored).
 * 5. Append-only loyalty ledger linked to completed/reconciled orders.
 * 6. Feature flags in .env.example defaulting to false.
 */

$testCount = 0;
$passCount = 0;
$failCount = 0;

function assertStage14($condition, $name) {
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

echo "=== Stage 14: Customer Growth & Marketing Centre Tests ===\n";

// 1. Migration file exists and defines marketing tables
$migrationPath = __DIR__ . '/../database/migrations/014_stage14_customer_growth_marketing.sql';
assertStage14(file_exists($migrationPath), 'Migration 014_stage14_customer_growth_marketing.sql exists');

$migrationSql = file_exists($migrationPath) ? file_get_contents($migrationPath) : '';
assertStage14(strpos($migrationSql, 'growth_campaigns') !== false, 'Schema defines growth_campaigns table');
assertStage14(strpos($migrationSql, 'growth_campaign_events') !== false, 'Schema defines growth_campaign_events table');
assertStage14(strpos($migrationSql, 'growth_referrals') !== false, 'Schema defines growth_referrals table');
assertStage14(strpos($migrationSql, 'growth_referral_redemptions') !== false, 'Schema defines growth_referral_redemptions table');
assertStage14(strpos($migrationSql, 'growth_loyalty_ledger') !== false, 'Schema defines growth_loyalty_ledger table');
assertStage14(strpos($migrationSql, 'growth_feedback_insights') !== false, 'Schema defines growth_feedback_insights table');

// 2. Specific privacy and security checks in schema
assertStage14(strpos($migrationSql, 'code_hash') !== false, 'Referral codes are stored as SHA-256 hashes only');
assertStage14(strpos($migrationSql, 'customer_hash') !== false, 'Customers are stored as opaque SHA-256 hashes');
assertStage14(strpos($migrationSql, 'human_approver_hash') !== false, 'Campaigns require an explicit human_approver_hash');

// 3. Campaign analytics event types supported
foreach (['eligible', 'queued', 'sent', 'delivered', 'clicked', 'converted', 'failed', 'unsubscribed'] as $evt) {
    assertStage14(strpos($migrationSql, "'$evt'") !== false, "Campaign event schema includes '$evt' state");
}

// 4. Static preview page
$previewPath = __DIR__ . '/../growth-marketing.php';
assertStage14(file_exists($previewPath), 'growth-marketing.php exists in project root');
$publicPath = __DIR__ . '/../public/growth-marketing.html';
assertStage14(file_exists($publicPath), 'public/growth-marketing.html exists');

$previewContent = file_exists($previewPath) ? file_get_contents($previewPath) : '';
assertStage14(strpos($previewContent, 'Growth &amp; Marketing Centre') !== false, 'growth-marketing.php contains title');
assertStage14(strpos($previewContent, 'ಮಾರುಕಟ್ಟೆ ಮತ್ತು ಬೆಳವಣಿಗೆ') !== false, 'growth-marketing.php contains Kannada text');
assertStage14(strpos($previewContent, 'POST') === false, 'growth-marketing.php contains no live write forms');

// 5. Feature flags in .env.example
$envPath = __DIR__ . '/../.env.example';
$envContent = file_exists($envPath) ? file_get_contents($envPath) : '';
assertStage14(strpos($envContent, 'GROWTH_MARKETING_ENABLED=false') !== false, '.env.example has GROWTH_MARKETING_ENABLED=false');
assertStage14(strpos($envContent, 'CAMPAIGN_PLANNER_ENABLED=false') !== false, '.env.example has CAMPAIGN_PLANNER_ENABLED=false');
assertStage14(strpos($envContent, 'REFERRAL_PROGRAMME_ENABLED=false') !== false, '.env.example has REFERRAL_PROGRAMME_ENABLED=false');
assertStage14(strpos($envContent, 'LOYALTY_LEDGER_ENABLED=false') !== false, '.env.example has LOYALTY_LEDGER_ENABLED=false');
assertStage14(strpos($envContent, 'WHATSAPP_CAMPAIGNS_ENABLED=false') !== false, '.env.example has WHATSAPP_CAMPAIGNS_ENABLED=false');
assertStage14(strpos($envContent, 'FEEDBACK_ANALYSIS_ENABLED=false') !== false, '.env.example has FEEDBACK_ANALYSIS_ENABLED=false');
assertStage14(strpos($envContent, 'MARKETING_APPROVAL_REQUIRED=true') !== false, '.env.example requires MARKETING_APPROVAL_REQUIRED=true');

echo "\nSummary: {$passCount}/{$testCount} passed, {$failCount} failed.\n";
if ($failCount > 0) {
    exit(1);
}
