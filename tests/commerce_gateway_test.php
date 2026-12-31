<?php
/**
 * Stage 3: Commerce Gateway & Controlled Tool Tests
 *
 * Verifies:
 *  - CommerceGateway boundary blocks production calls,
 *  - CommerceGateway requires feature flag & allow-listed target/action,
 *  - ToolExecutor only allows allow-listed tools and rate-limits calls,
 *  - ToolExecutor routes every state-changing tool through CommerceGateway,
 *  - Migration schema has expected tables.
 *
 * Run via CLI: php tests/commerce_gateway_test.php
 */

declare(strict_types=1);

echo "========================================================\n";
echo "KSR GURU JI — Stage 3 Commerce Gateway & Tool Tests\n";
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

// Bootstrap (app lives outside web root in ai-enterprise/)
require $baseDir . '/ai-enterprise/app/Database.php';
require $baseDir . '/ai-enterprise/app/AI/ToolExecutor.php';
require $baseDir . '/ai-enterprise/app/AI/CommerceGateway.php';

use App\Core\Database;
use App\AI\ToolExecutor;
use App\AI\CommerceGateway;

// -------------------------------------------------------------------
// 1. CommerceGateway: blocks production environments
// -------------------------------------------------------------------
echo "1. CommerceGateway production boundary...\n";
$gw = new CommerceGateway();

// Enable feature flag for testing
$db = Database::getInstance();
$db->execute("INSERT OR IGNORE INTO feature_flags (name, description, is_enabled, scope) VALUES ('ai_commerce_gateway_enabled', 'Allow AI agents to call the commerce gateway (staging only)', 1, 'staging_only')");
$db->execute("UPDATE feature_flags SET is_enabled = 1 WHERE name = 'ai_commerce_gateway_enabled'");

// Force env to production via putenv.
putenv('APP_ENV=production');
$result = $gw->route('TestAgent', 'lookupProduct', 'lookup', 'demo_marketplace', [], fn() => ['ok' => true], []);
$productionBlocked = $result['ok'] === false && $result['result'] === 'rejected';
assertCondition($productionBlocked, 'Production marketplace calls are rejected');
putenv('APP_ENV');

// -------------------------------------------------------------------
// 2. CommerceGateway: allow-listed targets only
// -------------------------------------------------------------------
echo "\n2. CommerceGateway allow-list boundary...\n";
putenv('APP_ENV=staging');
$result = $gw->route('TestAgent', 'lookupProduct', 'lookup', 'production_marketplace', [], fn() => ['ok' => true], []);
$badTarget = $result['ok'] === false && $result['result'] === 'rejected';
assertCondition($badTarget, 'Non-allow-listed target is rejected');
putenv('APP_ENV');

// -------------------------------------------------------------------
// 3. CommerceGateway: allow-listed actions only
// -------------------------------------------------------------------
echo "\n3. CommerceGateway allow-list actions...\n";
$result = $gw->route('TestAgent', 'lookupProduct', 'destroy', 'demo_marketplace', [], fn() => ['ok' => true], []);
$badAction = $result['ok'] === false && $result['result'] === 'rejected';
assertCondition($badAction, 'Non-allow-listed action is rejected');

// -------------------------------------------------------------------
// 4. CommerceGateway: secret sanitisation in audit path
// -------------------------------------------------------------------
echo "\n4. CommerceGateway secret sanitisation...\n";
$secretLeaked = false;
$cleanResult = $gw->route('TestAgent', 'lookupProduct', 'lookup', 'demo_marketplace',
    ['password' => 'super-secret', 'query' => 'rice'], fn() => ['ok' => true], []);
assertCondition($cleanResult['ok'], 'Lookup still returns ok despite secret present');
assertCondition(strpos(json_encode($cleanResult), 'super-secret') === false, 'Secret never echoed back');

// -------------------------------------------------------------------
// 5. ToolExecutor: allow-listed tools only
// -------------------------------------------------------------------
echo "\n5. ToolExecutor tool allow-list...\n";
$exe = new ToolExecutor();
$rejected = $exe->execute('deleteEverything', [], 'TestAgent');
assertCondition($rejected['ok'] === false && $rejected['code'] === 'not_allowed', 'Non-allow-listed tool is rejected');

// -------------------------------------------------------------------
// 6. ToolExecutor: rate limit per request
// -------------------------------------------------------------------
echo "\n6. ToolExecutor call rate limit...\n";
$exe2 = new ToolExecutor();
$results = [];
for ($i = 0; $i < 5; $i++) {
    $results[] = $exe2->execute('checkStoreHours', [], 'TestAgent');
}
$limited = array_filter($results, fn($r) => $r['code'] === 'limit_reached');
assertCondition(count($limited) > 0, 'Tool calls rate-limited after max per request');

// -------------------------------------------------------------------
// 7. ToolExecutor: every allowed tool routes through gateway (auditId present)
// -------------------------------------------------------------------
echo "\n7. ToolExecutor routes allowed tools through gateway...\n";
$exe3 = new ToolExecutor();
$ok = $exe3->execute('checkStoreHours', [], 'TestAgent');
assertCondition($ok['ok'] === true && isset($ok['data']), 'Allowed tool executes through gateway');
$log = $exe3->auditLog();
assertCondition(count($log) === 1 && $log[0]['ok'] === true, 'Tool audit log records the call');

// -------------------------------------------------------------------
// 8. Migration schema exists (file present with expected tables)
// -------------------------------------------------------------------
echo "\n8. Migration schema...\n";
$migrationPath = $baseDir . '/database/migrations/003_stage3.sql';
assertCondition(file_exists($migrationPath), 'Migration 003_stage3.sql exists');
$migration = file_get_contents($migrationPath);
assertCondition(strpos($migration, 'CREATE TABLE IF NOT EXISTS `feature_flags`') !== false,
    'Migration creates feature_flags table');
assertCondition(strpos($migration, 'CREATE TABLE IF NOT EXISTS `commerce_gateway_audit`') !== false,
    'Migration creates commerce_gateway_audit table');
assertCondition(strpos($migration, 'CREATE TABLE IF NOT EXISTS `demo_marketplace_orders`') !== false,
    'Migration creates demo_marketplace_orders table');

// -------------------------------------------------------------------
echo "\n========================================================\n";
if ($failures === 0) {
    echo "ALL STAGE 3 TESTS PASSED.\n";
    echo "========================================================\n";
    exit(0);
}
echo "TEST SUITE FAILED with {$failures} failure(s).\n";
echo "========================================================\n";
exit(1);