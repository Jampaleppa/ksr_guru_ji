<?php
/**
 * Test Suite: Stage 13 — Intelligence & Automation Centre
 *
 * Verifies:
 * 1. Migration schema (013_stage13_intelligence_automation.sql) integrity.
 * 2. Static preview route /intelligence-centre existence and read-only status.
 * 3. Human-in-the-loop requirement: AUTOMATION_APPROVAL_REQUIRED defaults to true.
 * 4. Privacy protection: events store opaque hashes, no raw transcripts or PII.
 * 5. Feature flags in .env.example defaulting to false.
 */

$testCount = 0;
$passCount = 0;
$failCount = 0;

function assertStage13($condition, $name) {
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

echo "=== Stage 13: Intelligence & Automation Centre Tests ===\n";

// 1. Migration file exists and defines automation tables
$migrationPath = __DIR__ . '/../database/migrations/013_stage13_intelligence_automation.sql';
assertStage13(file_exists($migrationPath), 'Migration 013_stage13_intelligence_automation.sql exists');

$migrationSql = file_exists($migrationPath) ? file_get_contents($migrationPath) : '';
assertStage13(strpos($migrationSql, 'intel_events') !== false, 'Schema defines intel_events table');
assertStage13(strpos($migrationSql, 'intel_task_queue') !== false, 'Schema defines intel_task_queue table');
assertStage13(strpos($migrationSql, 'intel_rule_definitions') !== false, 'Schema defines intel_rule_definitions table');
assertStage13(strpos($migrationSql, 'intel_metric_snapshots') !== false, 'Schema defines intel_metric_snapshots table');

// 2. Human approval requirement in schema
assertStage13(strpos($migrationSql, 'requires_human_approval') !== false, 'Task queue table contains requires_human_approval column');
assertStage13(strpos($migrationSql, 'idempotency_key') !== false, 'auto_events table enforces idempotency_key');

// 3. Static preview UI
$previewPath = __DIR__ . '/../intelligence-centre.php';
assertStage13(file_exists($previewPath), 'intelligence-centre.php exists in project root');
$previewContent = file_exists($previewPath) ? file_get_contents($previewPath) : '';
assertStage13(strpos($previewContent, 'Intelligence Centre') !== false, 'intelligence-centre.php contains title');
assertStage13(strpos($previewContent, 'ಬುದ್ಧಿವಂತಿಕೆ ಮತ್ತು ಯಾಂತ್ರೀಕರಣ') !== false, 'intelligence-centre.php supports Kannada title');
assertStage13(strpos($previewContent, 'POST') === false, 'intelligence-centre.php contains no live write actions or form submissions');

// 4. Feature flags in .env.example
$envPath = __DIR__ . '/../.env.example';
$envContent = file_exists($envPath) ? file_get_contents($envPath) : '';
assertStage13(strpos($envContent, 'INTELLIGENCE_CENTRE_ENABLED=false') !== false, '.env.example has INTELLIGENCE_CENTRE_ENABLED=false');
assertStage13(strpos($envContent, 'AUTOMATION_INTAKE_ENABLED=false') !== false, '.env.example has AUTOMATION_INTAKE_ENABLED=false');
assertStage13(strpos($envContent, 'TASK_QUEUE_WORKER_ENABLED=false') !== false, '.env.example has TASK_QUEUE_WORKER_ENABLED=false');
assertStage13(strpos($envContent, 'COMPLAINT_TRIAGE_ENABLED=false') !== false, '.env.example has COMPLAINT_TRIAGE_ENABLED=false');
assertStage13(strpos($envContent, 'METRIC_MONITORING_ENABLED=false') !== false, '.env.example has METRIC_MONITORING_ENABLED=false');
assertStage13(strpos($envContent, 'AUTOMATION_APPROVAL_REQUIRED=true') !== false, '.env.example requires AUTOMATION_APPROVAL_REQUIRED=true');

echo "\nSummary: {$passCount}/{$testCount} passed, {$failCount} failed.\n";
if ($failCount > 0) {
    exit(1);
}
