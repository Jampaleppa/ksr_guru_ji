<?php
/**
 * Stage 24: AI Enterprise Platform - Integration Tests
 * 
 * Tests the AI Enterprise Platform components:
 * - Database schema
 * - Public page references
 * - API endpoints
 * - Navigation connections
 */

declare(strict_types=1);

$passed = 0;
$failed = 0;

function test($name, $condition) {
    global $passed, $failed;
    if ($condition) {
        echo "[PASS] $name\n";
        $passed++;
    } else {
        echo "[FAIL] $name\n";
        $failed++;
    }
}

// Test 1: Schema file exists
test("Schema file exists", file_exists(__DIR__ . '/../database/migrations/024_stage24_ai_enterprise_platform.sql'));

// Test 2: Public index.php exists
test("AI Enterprise public index.php exists", file_exists(__DIR__ . '/../ai-enterprise/public/index.php'));

// Test 3: Public app.js exists
test("AI Enterprise public app.js exists", file_exists(__DIR__ . '/../ai-enterprise/public/app.js'));

// Test 4: Public dashboard.css exists
test("AI Enterprise public dashboard.css exists", file_exists(__DIR__ . '/../ai-enterprise/public/dashboard.css'));

// Test 5: API file exists
test("AI Enterprise api.php exists", file_exists(__DIR__ . '/../ai-enterprise/api.php'));

// Test 6: App bootstrap exists
test("AI Enterprise app.php exists", file_exists(__DIR__ . '/../ai-enterprise/app.php'));

// Test 7: Schema contains core tables
$schema = file_get_contents(__DIR__ . '/../database/migrations/024_stage24_ai_enterprise_platform.sql');
test("Schema contains ai_roles table", strpos($schema, 'ai_roles') !== false);
test("Schema contains ai_users table", strpos($schema, 'ai_users') !== false);
test("Schema contains ai_chat_sessions table", strpos($schema, 'ai_chat_sessions') !== false);
test("Schema contains ai_chat_messages table", strpos($schema, 'ai_chat_messages') !== false);
test("Schema contains ai_tools table", strpos($schema, 'ai_tools') !== false);
test("Schema contains ai_agents table", strpos($schema, 'ai_agents') !== false);
test("Schema contains ai_categories table", strpos($schema, 'ai_categories') !== false);
test("Schema contains ai_usage_logs table", strpos($schema, 'ai_usage_logs') !== false);
test("Schema contains ai_analytics_daily table", strpos($schema, 'ai_analytics_daily') !== false);
test("Schema contains ai_public_directories table", strpos($schema, 'ai_public_directories') !== false);
test("Schema contains ai_settings table", strpos($schema, 'ai_settings') !== false);

// Test 8: Public page has key UI elements
$publicPage = file_get_contents(__DIR__ . '/../ai-enterprise/public/index.php');
test("Public page has sidebar", strpos($publicPage, 'sidebar') !== false);
test("Public page has panels", strpos($publicPage, 'panel-') !== false);
test("Public page has chat panel", strpos($publicPage, 'panel-chat') !== false);
test("Public page has search panel", strpos($publicPage, 'panel-search') !== false);
test("Public page has analytics panel", strpos($publicPage, 'panel-analytics') !== false);
// No directory panel in current implementation
test("Public page has category buttons", strpos($publicPage, 'selectCategoryBtn') !== false);
test("Public page has search input", strpos($publicPage, 'searchInput') !== false);
test("Public page has chat input", strpos($publicPage, 'chatInput') !== false);

// Test 9: App.js has core functions
$appJs = file_get_contents(__DIR__ . '/../ai-enterprise/public/app.js');
test("App.js has showPanel function", strpos($appJs, 'function showPanel') !== false);
test("App.js has sendMessage function", strpos($appJs, 'function sendMessage') !== false);
test("App.js has performSearch function", strpos($appJs, 'function performSearch') !== false);
test("App.js has loadAnalytics function", strpos($appJs, 'function loadAnalytics') !== false);
test("App.js has loadModels function", strpos($appJs, 'function loadModels') !== false);

// Test 10: Navigation connection in main index.php
$mainIndex = file_get_contents(__DIR__ . '/../index.php');
test("Main index.php links to AI Enterprise Platform in nav", strpos($mainIndex, '/ai-enterprise/public/index.php') !== false);
test("Main index.php has AI Enterprise card in showcase", strpos($mainIndex, 'AI Enterprise Platform') !== false);

// Test 11: API endpoints
$api = file_get_contents(__DIR__ . '/../ai-enterprise/api.php');
test("API has chat action", strpos($api, "case 'chat'") !== false);
test("API has search action", strpos($api, "case 'search'") !== false);
test("API has analytics action", strpos($api, "case 'analytics'") !== false);
test("API has public-directory-search action", strpos($api, 'public-directory-search') !== false);

// Summary
echo "\n========================================================\n";
if ($failed === 0) {
    echo "ALL STAGE 24 TESTS PASSED.\n";
} else {
    echo "$failed TESTS FAILED OUT OF " . ($passed + $failed) . ".\n";
}
echo "========================================================\n";

exit($failed > 0 ? 1 : 0);