<?php
$currentPage = 'ai_enterprise_settings';
$pageTitle = 'AI Platform Settings';
require_once __DIR__ . '/inc/auth_check.php';
require_once __DIR__ . '/inc/header.php';
require_once __DIR__ . '/inc/sidebar.php';
require_once __DIR__ . '/../ai-enterprise/app.php';

$db = Database::getInstance();

// Handle settings save
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_settings'])) {
    $settings = [
        'gemini_api_key' => $_POST['gemini_api_key'] ?? '',
        'default_model' => $_POST['default_model'] ?? 'gemini-2.5-flash',
        'max_tokens' => (int)($_POST['max_tokens'] ?? 8192),
        'temperature' => (float)($_POST['temperature'] ?? 0.7),
        'top_p' => (float)($_POST['top_p'] ?? 0.95),
        'top_k' => (int)($_POST['top_k'] ?? 40),
        'enable_search' => isset($_POST['enable_search']) ? 1 : 0,
        'enable_analytics' => isset($_POST['enable_analytics']) ? 1 : 0,
        'enable_directory' => isset($_POST['enable_directory']) ? 1 : 0,
        'rate_limit_per_minute' => (int)($_POST['rate_limit_per_minute'] ?? 60),
        'rate_limit_per_day' => (int)($_POST['rate_limit_per_day'] ?? 1000),
        'max_file_size_mb' => (int)($_POST['max_file_size_mb'] ?? 20),
        'allowed_file_types' => $_POST['allowed_file_types'] ?? 'image/*,application/pdf,text/*',
        'system_prompt' => $_POST['system_prompt'] ?? '',
        'maintenance_mode' => isset($_POST['maintenance_mode']) ? 1 : 0,
    ];

    foreach ($settings as $key => $value) {
        $db->upsert('ai_settings', ['setting_key' => $key, 'setting_value' => $value], 'setting_key');
    }

    $_SESSION['flash'] = ['type' => 'success', 'message' => 'Settings saved successfully'];
    header('Location: ai_enterprise_settings.php');
    exit;
}

// Load current settings
$settings = [];
$rows = $db->fetchAll("SELECT * FROM ai_settings");
foreach ($rows as $row) {
    $settings[$row['setting_key']] = $row['setting_value'];
}

// Get available models from ai_models table
$models = $db->fetchAll("SELECT model_id, name FROM ai_models WHERE is_active = 1 ORDER BY display_order");
?>
<div class="main-content">
    <header class="content-header">
        <h1><i class="fas fa-cog"></i> AI Platform Settings</h1>
    </header>

    <?php if (isset($_SESSION['flash'])): ?>
        <div class="alert alert-<?= e($_SESSION['flash']['type']) ?>">
            <?= e($_SESSION['flash']['message']) ?>
        </div>
        <?php unset($_SESSION['flash']); ?>
    <?php endif; ?>

    <form method="POST" action="ai_enterprise_settings.php">
        <input type="hidden" name="save_settings" value="1">

        <!-- API Configuration -->
        <div class="card mb-4">
            <div class="card-header"><h2><i class="fas fa-key"></i> API Configuration</h2></div>
            <div class="card-body">
                <div class="form-grid">
                    <div class="form-group">
                        <label>Gemini API Key <span class="required">*</span></label>
                        <input type="password" name="gemini_api_key" value="<?= e($settings['gemini_api_key'] ?? '') ?>" placeholder="Enter your Google Gemini API Key" required>
                        <small class="form-text">Get your API key from <a href="https://aistudio.google.com/apikey" target="_blank">Google AI Studio</a></small>
                    </div>
                    <div class="form-group">
                        <label>Default Model <span class="required">*</span></label>
                        <select name="default_model" required>
                            <?php foreach ($models as $model): ?>
                                <option value="<?= e($model['model_id']) ?>" <?= ($settings['default_model'] ?? '') === $model['model_id'] ? 'selected' : '' ?>>
                                    <?= e($model['name']) ?> (<?= e($model['model_id']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>
        </div>

        <!-- Model Parameters -->
        <div class="card mb-4">
            <div class="card-header"><h2><i class="fas fa-sliders-h"></i> Model Parameters</h2></div>
            <div class="card-body">
                <div class="form-grid">
                    <div class="form-group">
                        <label>Max Output Tokens</label>
                        <input type="number" name="max_tokens" value="<?= e($settings['max_tokens'] ?? 8192) ?>" min="1" max="32768">
                    </div>
                    <div class="form-group">
                        <label>Temperature</label>
                        <input type="number" name="temperature" value="<?= e($settings['temperature'] ?? 0.7) ?>" min="0" max="2" step="0.1">
                    </div>
                    <div class="form-group">
                        <label>Top P</label>
                        <input type="number" name="top_p" value="<?= e($settings['top_p'] ?? 0.95) ?>" min="0" max="1" step="0.01">
                    </div>
                    <div class="form-group">
                        <label>Top K</label>
                        <input type="number" name="top_k" value="<?= e($settings['top_k'] ?? 40) ?>" min="1" max="100">
                    </div>
                </div>
            </div>
        </div>

        <!-- Feature Toggles -->
        <div class="card mb-4">
            <div class="card-header"><h2><i class="fas fa-toggle-on"></i> Feature Toggles</h2></div>
            <div class="card-body">
                <div class="form-grid">
                    <div class="form-group form-check">
                        <label>
                            <input type="checkbox" name="enable_search" value="1" <?= ($settings['enable_search'] ?? 1) ? 'checked' : '' ?>> Enable Web Search
                        </label>
                    </div>
                    <div class="form-group form-check">
                        <label>
                            <input type="checkbox" name="enable_analytics" value="1" <?= ($settings['enable_analytics'] ?? 1) ? 'checked' : '' ?>> Enable Analytics
                        </label>
                    </div>
                    <div class="form-group form-check">
                        <label>
                            <input type="checkbox" name="enable_directory" value="1" <?= ($settings['enable_directory'] ?? 1) ? 'checked' : '' ?>> Enable Public Directory
                        </label>
                    </div>
                    <div class="form-group form-check">
                        <label>
                            <input type="checkbox" name="maintenance_mode" value="1" <?= ($settings['maintenance_mode'] ?? 0) ? 'checked' : '' ?>> Maintenance Mode
                        </label>
                    </div>
                </div>
            </div>
        </div>

        <!-- Rate Limits -->
        <div class="card mb-4">
            <div class="card-header"><h2><i class="fas fa-tachometer-alt"></i> Rate Limits</h2></div>
            <div class="card-body">
                <div class="form-grid">
                    <div class="form-group">
                        <label>Requests per Minute</label>
                        <input type="number" name="rate_limit_per_minute" value="<?= e($settings['rate_limit_per_minute'] ?? 60) ?>" min="1">
                    </div>
                    <div class="form-group">
                        <label>Requests per Day</label>
                        <input type="number" name="rate_limit_per_day" value="<?= e($settings['rate_limit_per_day'] ?? 1000) ?>" min="1">
                    </div>
                </div>
            </div>
        </div>

        <!-- File Upload Settings -->
        <div class="card mb-4">
            <div class="card-header"><h2><i class="fas fa-file-upload"></i> File Upload Settings</h2></div>
            <div class="card-body">
                <div class="form-grid">
                    <div class="form-group">
                        <label>Max File Size (MB)</label>
                        <input type="number" name="max_file_size_mb" value="<?= e($settings['max_file_size_mb'] ?? 20) ?>" min="1" max="100">
                    </div>
                    <div class="form-group">
                        <label>Allowed File Types (MIME)</label>
                        <input type="text" name="allowed_file_types" value="<?= e($settings['allowed_file_types'] ?? 'image/*,application/pdf,text/*') ?>">
                        <small class="form-text">Comma-separated MIME types or wildcards (e.g., image/*, application/pdf)</small>
                    </div>
                </div>
            </div>
        </div>

        <!-- System Prompt -->
        <div class="card mb-4">
            <div class="card-header"><h2><i class="fas fa-comment-alt"></i> System Prompt</h2></div>
            <div class="card-body">
                <div class="form-group">
                    <label>Default System Prompt</label>
                    <textarea name="system_prompt" rows="8" class="form-control" placeholder="You are a helpful AI assistant..."><?= e($settings['system_prompt'] ?? '') ?></textarea>
                    <small class="form-text">This prompt is prepended to all conversations. Leave empty for default behavior.</small>
                </div>
            </div>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Save Settings</button>
        </div>
    </form>
</div>
<?php require_once __DIR__ . '/inc/footer.php'; ?>