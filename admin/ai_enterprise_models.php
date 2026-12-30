<?php
$currentPage = 'ai_enterprise_models';
$pageTitle = 'AI Models';
require_once __DIR__ . '/inc/auth_check.php';
require_once __DIR__ . '/inc/header.php';
require_once __DIR__ . '/inc/sidebar.php';
require_once __DIR__ . '/../ai-enterprise/app.php';

$db = Database::getInstance();
$models = $db->fetchAll("SELECT * FROM ai_models ORDER BY is_default DESC, display_order ASC, name ASC");
?>
<div class="main-content">
    <header class="content-header">
        <h1><i class="fas fa-cube"></i> AI Models</h1>
        <a href="ai_enterprise_models.php?action=add" class="btn btn-primary"><i class="fas fa-plus"></i> Add Model</a>
    </header>

    <?php if (isset($_GET['action']) && $_GET['action'] === 'add'): ?>
    <!-- Add/Edit Model Form -->
    <div class="card">
        <div class="card-header"><h2>Add New AI Model</h2></div>
        <div class="card-body">
            <form method="POST" action="ai_enterprise_models.php?action=save">
                <div class="form-grid">
                    <div class="form-group">
                        <label>Model ID <span class="required">*</span></label>
                        <input type="text" name="model_id" required placeholder="e.g., gemini-1.5-pro">
                    </div>
                    <div class="form-group">
                        <label>Display Name <span class="required">*</span></label>
                        <input type="text" name="name" required placeholder="e.g., Gemini 1.5 Pro">
                    </div>
                    <div class="form-group">
                        <label>Provider <span class="required">*</span></label>
                        <select name="provider" required>
                            <option value="gemini">Gemini (Google)</option>
                            <option value="openai">OpenAI</option>
                            <option value="anthropic">Anthropic</option>
                            <option value="custom">Custom</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>API Endpoint</label>
                        <input type="text" name="api_endpoint" placeholder="https://api.example.com/v1">
                    </div>
                </div>
                <div class="form-grid">
                    <div class="form-group">
                        <label>Max Tokens</label>
                        <input type="number" name="max_tokens" value="8192" min="1">
                    </div>
                    <div class="form-group">
                        <label>Temperature</label>
                        <input type="number" name="temperature" value="0.7" step="0.1" min="0" max="2">
                    </div>
                    <div class="form-group">
                        <label>Capabilities (JSON)</label>
                        <textarea name="capabilities" rows="3" placeholder='["text", "image", "code", "function_calling"]'></textarea>
                    </div>
                    <div class="form-group">
                        <label>Pricing (per 1M tokens)</label>
                        <input type="text" name="pricing" placeholder='{"input": 2.50, "output": 10.00}'>
                    </div>
                </div>
                <div class="form-grid">
                    <div class="form-group">
                        <label>Description</label>
                        <textarea name="description" rows="3" placeholder="Model description..."></textarea>
                    </div>
                    <div class="form-group">
                        <label>Display Order</label>
                        <input type="number" name="display_order" value="0">
                    </div>
                    <div class="form-group">
                        <label>
                            <input type="checkbox" name="is_active" value="1" checked> Active
                        </label>
                    </div>
                    <div class="form-group">
                        <label>
                            <input type="checkbox" name="is_default" value="1"> Default Model
                        </label>
                    </div>
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Save Model</button>
                    <a href="ai_enterprise_models.php" class="btn btn-secondary">Cancel</a>
                </div>
            </form>
        </div>
    </div>

    <?php elseif (isset($_GET['action']) && $_GET['action'] === 'edit' && isset($_GET['id'])): ?>
    <!-- Edit Model Form -->
    <?php
    $model = $db->fetchOne("SELECT * FROM ai_models WHERE id = ?", [$_GET['id']]);
    if (!$model) { header('Location: ai_enterprise_models.php'); exit; }
    ?>
    <div class="card">
        <div class="card-header"><h2>Edit AI Model: <?= e($model['name']) ?></h2></div>
        <div class="card-body">
            <form method="POST" action="ai_enterprise_models.php?action=save&id=<?= e($model['id']) ?>">
                <div class="form-grid">
                    <div class="form-group">
                        <label>Model ID <span class="required">*</span></label>
                        <input type="text" name="model_id" value="<?= e($model['model_id']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Display Name <span class="required">*</span></label>
                        <input type="text" name="name" value="<?= e($model['name']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Provider <span class="required">*</span></label>
                        <select name="provider" required>
                            <option value="gemini" <?= $model['provider'] === 'gemini' ? 'selected' : '' ?>>Gemini (Google)</option>
                            <option value="openai" <?= $model['provider'] === 'openai' ? 'selected' : '' ?>>OpenAI</option>
                            <option value="anthropic" <?= $model['provider'] === 'anthropic' ? 'selected' : '' ?>>Anthropic</option>
                            <option value="custom" <?= $model['provider'] === 'custom' ? 'selected' : '' ?>>Custom</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>API Endpoint</label>
                        <input type="text" name="api_endpoint" value="<?= e($model['api_endpoint'] ?? '') ?>">
                    </div>
                </div>
                <div class="form-grid">
                    <div class="form-group">
                        <label>Max Tokens</label>
                        <input type="number" name="max_tokens" value="<?= e($model['max_tokens'] ?? 8192) ?>" min="1">
                    </div>
                    <div class="form-group">
                        <label>Temperature</label>
                        <input type="number" name="temperature" value="<?= e($model['temperature'] ?? 0.7) ?>" step="0.1" min="0" max="2">
                    </div>
                    <div class="form-group">
                        <label>Capabilities (JSON)</label>
                        <textarea name="capabilities" rows="3"><?= e($model['capabilities'] ?? '[]') ?></textarea>
                    </div>
                    <div class="form-group">
                        <label>Pricing (per 1M tokens)</label>
                        <input type="text" name="pricing" value="<?= e($model['pricing'] ?? '') ?>">
                    </div>
                </div>
                <div class="form-grid">
                    <div class="form-group">
                        <label>Description</label>
                        <textarea name="description" rows="3"><?= e($model['description'] ?? '') ?></textarea>
                    </div>
                    <div class="form-group">
                        <label>Display Order</label>
                        <input type="number" name="display_order" value="<?= e($model['display_order'] ?? 0) ?>">
                    </div>
                    <div class="form-group">
                        <label>
                            <input type="checkbox" name="is_active" value="1" <?= ($model['is_active'] ?? 1) ? 'checked' : '' ?>> Active
                        </label>
                    </div>
                    <div class="form-group">
                        <label>
                            <input type="checkbox" name="is_default" value="1" <?= ($model['is_default'] ?? 0) ? 'checked' : '' ?>> Default Model
                        </label>
                    </div>
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Save Changes</button>
                    <a href="ai_enterprise_models.php" class="btn btn-secondary">Cancel</a>
                </div>
            </form>
        </div>
    </div>

    <?php else: ?>
    <!-- Models List -->
    <?php if (isset($_GET['action']) && $_GET['action'] === 'save'): ?>
        <?php
        $data = [
            'model_id' => $_POST['model_id'],
            'name' => $_POST['name'],
            'provider' => $_POST['provider'],
            'api_endpoint' => $_POST['api_endpoint'] ?? null,
            'max_tokens' => (int)($_POST['max_tokens'] ?? 8192),
            'temperature' => (float)($_POST['temperature'] ?? 0.7),
            'capabilities' => $_POST['capabilities'] ?? '[]',
            'pricing' => $_POST['pricing'] ?? null,
            'description' => $_POST['description'] ?? null,
            'display_order' => (int)($_POST['display_order'] ?? 0),
            'is_active' => isset($_POST['is_active']) ? 1 : 0,
            'is_default' => isset($_POST['is_default']) ? 1 : 0,
        ];
        if (isset($_GET['id'])) {
            if ($data['is_default']) {
                $db->execute("UPDATE ai_models SET is_default = 0 WHERE is_default = 1");
            }
            $db->update('ai_models', $data, 'id = ?', [$_GET['id']]);
        } else {
            if ($data['is_default']) {
                $db->execute("UPDATE ai_models SET is_default = 0 WHERE is_default = 1");
            }
            $db->insert('ai_models', $data);
        }
        header('Location: ai_enterprise_models.php');
        exit;
    ?>

    <?php elseif (isset($_GET['action']) && $_GET['action'] === 'delete' && isset($_GET['id'])): ?>
        <?php $db->delete('ai_models', 'id = ?', [$_GET['id']]); header('Location: ai_enterprise_models.php'); exit; ?>

    <?php else: ?>
    <div class="card">
        <div class="card-body">
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Model ID</th>
                            <th>Name</th>
                            <th>Provider</th>
                            <th>Max Tokens</th>
                            <th>Temp</th>
                            <th>Pricing</th>
                            <th>Default</th>
                            <th>Active</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($models as $model): ?>
                        <tr>
                            <td><code><?= e($model['model_id']) ?></code></td>
                            <td><?= e($model['name']) ?></td>
                            <td><span class="badge badge-<?= $model['provider'] === 'gemini' ? 'primary' : ($model['provider'] === 'openai' ? 'success' : ($model['provider'] === 'anthropic' ? 'warning' : 'info')) ?>"><?= e(ucfirst($model['provider'])) ?></span></td>
                            <td><?= number_format($model['max_tokens']) ?></td>
                            <td><?= e($model['temperature']) ?></td>
                            <td><?= e($model['pricing'] ? substr($model['pricing'], 0, 40) . '...' : '-' ) ?></td>
                            <td><?= $model['is_default'] ? '<i class="fas fa-star text-warning"></i>' : '' ?></td>
                            <td><?= $model['is_active'] ? '<span class="badge badge-success">Active</span>' : '<span class="badge badge-secondary">Inactive</span>' ?></td>
                            <td>
                                <a href="ai_enterprise_models.php?action=edit&id=<?= e($model['id']) ?>" class="btn btn-sm btn-outline"><i class="fas fa-edit"></i></a>
                                <a href="ai_enterprise_models.php?action=delete&id=<?= e($model['id']) ?>" class="btn btn-sm btn-danger" onclick="return confirm('Delete this model?')"><i class="fas fa-trash"></i></a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>
    <?php endif; ?>
</div>
<?php require_once __DIR__ . '/inc/footer.php'; ?>