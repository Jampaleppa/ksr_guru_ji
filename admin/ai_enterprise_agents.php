<?php
$currentPage = 'ai_enterprise_agents';
$pageTitle = 'AI Agents';
require_once __DIR__ . '/inc/auth_check.php';
require_once __DIR__ . '/inc/header.php';
require_once __DIR__ . '/inc/sidebar.php';
require_once __DIR__ . '/../ai-enterprise/app.php';

$db = Database::getInstance();
$agents = $db->fetchAll("SELECT * FROM ai_agents ORDER BY is_default DESC, display_order ASC, name ASC");
?>
<div class="main-content">
    <header class="content-header">
        <h1><i class="fas fa-robot"></i> AI Agents</h1>
        <a href="ai_enterprise_agents.php?action=add" class="btn btn-primary"><i class="fas fa-plus"></i> Add Agent</a>
    </header>

    <?php if (isset($_GET['action']) && $_GET['action'] === 'add'): ?>
    <div class="card">
        <div class="card-header"><h2>Add New AI Agent</h2></div>
        <div class="card-body">
            <form method="POST" action="ai_enterprise_agents.php?action=save">
                <div class="form-grid">
                    <div class="form-group">
                        <label>Agent Key <span class="required">*</span></label>
                        <input type="text" name="agent_key" required placeholder="e.g., code_assistant">
                    </div>
                    <div class="form-group">
                        <label>Display Name <span class="required">*</span></label>
                        <input type="text" name="name" required placeholder="e.g., Code Assistant">
                    </div>
                    <div class="form-group">
                        <label>Model <span class="required">*</span></label>
                        <select name="model_id" required>
                            <option value="">Select Model</option>
                            <?php foreach ($db->fetchAll("SELECT model_id, name FROM ai_models WHERE is_active = 1") as $m): ?>
                                <option value="<?= e($m['model_id']) ?>"><?= e($m['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Category</label>
                        <select name="category_id">
                            <option value="">No Category</option>
                            <?php foreach ($db->fetchAll("SELECT category_key, name FROM ai_categories WHERE is_active = 1") as $c): ?>
                                <option value="<?= e($c['category_key']) ?>"><?= e($c['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label>Description</label>
                    <textarea name="description" rows="3" placeholder="What this agent does..."></textarea>
                </div>
                <div class="form-group">
                    <label>System Prompt <span class="required">*</span></label>
                    <textarea name="system_prompt" rows="6" required placeholder="You are a helpful coding assistant..."></textarea>
                </div>
                <div class="form-grid">
                    <div class="form-group">
                        <label>Tools (JSON array of tool keys)</label>
                        <textarea name="tools" rows="3" placeholder='["code_interpreter", "web_search", "file_reader"]'></textarea>
                    </div>
                    <div class="form-group">
                        <label>Temperature</label>
                        <input type="number" name="temperature" value="0.7" step="0.1" min="0" max="2">
                    </div>
                    <div class="form-group">
                        <label>Max Tokens</label>
                        <input type="number" name="max_tokens" value="4096" min="1">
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
                            <input type="checkbox" name="is_default" value="1"> Default Agent
                        </label>
                    </div>
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Save Agent</button>
                    <a href="ai_enterprise_agents.php" class="btn btn-secondary">Cancel</a>
                </div>
            </form>
        </div>
    </div>

    <?php elseif (isset($_GET['action']) && $_GET['action'] === 'edit' && isset($_GET['id'])): ?>
    <?php
    $agent = $db->fetchOne("SELECT * FROM ai_agents WHERE id = ?", [$_GET['id']]);
    if (!$agent) { header('Location: ai_enterprise_agents.php'); exit; }
    ?>
    <div class="card">
        <div class="card-header"><h2>Edit Agent: <?= e($agent['name']) ?></h2></div>
        <div class="card-body">
            <form method="POST" action="ai_enterprise_agents.php?action=save&id=<?= e($agent['id']) ?>">
                <div class="form-grid">
                    <div class="form-group">
                        <label>Agent Key <span class="required">*</span></label>
                        <input type="text" name="agent_key" value="<?= e($agent['agent_key']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Display Name <span class="required">*</span></label>
                        <input type="text" name="name" value="<?= e($agent['name']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Model <span class="required">*</span></label>
                        <select name="model_id" required>
                            <option value="">Select Model</option>
                            <?php foreach ($db->fetchAll("SELECT model_id, name FROM ai_models WHERE is_active = 1") as $m): ?>
                                <option value="<?= e($m['model_id']) ?>" <?= $agent['model_id'] === $m['model_id'] ? 'selected' : '' ?>><?= e($m['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Category</label>
                        <select name="category_id">
                            <option value="">No Category</option>
                            <?php foreach ($db->fetchAll("SELECT category_key, name FROM ai_categories WHERE is_active = 1") as $c): ?>
                                <option value="<?= e($c['category_key']) ?>" <?= $agent['category_id'] === $c['category_key'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label>Description</label>
                    <textarea name="description" rows="3"><?= e($agent['description'] ?? '') ?></textarea>
                </div>
                <div class="form-group">
                    <label>System Prompt <span class="required">*</span></label>
                    <textarea name="system_prompt" rows="6" required><?= e($agent['system_prompt'] ?? '') ?></textarea>
                </div>
                <div class="form-grid">
                    <div class="form-group">
                        <label>Tools (JSON array of tool keys)</label>
                        <textarea name="tools" rows="3"><?= e($agent['tools'] ?? '[]') ?></textarea>
                    </div>
                    <div class="form-group">
                        <label>Temperature</label>
                        <input type="number" name="temperature" value="<?= e($agent['temperature'] ?? 0.7) ?>" step="0.1" min="0" max="2">
                    </div>
                    <div class="form-group">
                        <label>Max Tokens</label>
                        <input type="number" name="max_tokens" value="<?= e($agent['max_tokens'] ?? 4096) ?>" min="1">
                    </div>
                    <div class="form-group">
                        <label>Display Order</label>
                        <input type="number" name="display_order" value="<?= e($agent['display_order'] ?? 0) ?>">
                    </div>
                    <div class="form-group">
                        <label>
                            <input type="checkbox" name="is_active" value="1" <?= ($agent['is_active'] ?? 1) ? 'checked' : '' ?>> Active
                        </label>
                    </div>
                    <div class="form-group">
                        <label>
                            <input type="checkbox" name="is_default" value="1" <?= ($agent['is_default'] ?? 0) ? 'checked' : '' ?>> Default Agent
                        </label>
                    </div>
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Save Changes</button>
                    <a href="ai_enterprise_agents.php" class="btn btn-secondary">Cancel</a>
                </div>
            </form>
        </div>
    </div>

    <?php else: ?>
    <?php if (isset($_GET['action']) && $_GET['action'] === 'save'): ?>
        <?php
        $data = [
            'agent_key' => $_POST['agent_key'],
            'name' => $_POST['name'],
            'model_id' => $_POST['model_id'],
            'category_id' => $_POST['category_id'] ?? null,
            'description' => $_POST['description'] ?? null,
            'system_prompt' => $_POST['system_prompt'],
            'tools' => $_POST['tools'] ?? '[]',
            'temperature' => (float)($_POST['temperature'] ?? 0.7),
            'max_tokens' => (int)($_POST['max_tokens'] ?? 4096),
            'display_order' => (int)($_POST['display_order'] ?? 0),
            'is_active' => isset($_POST['is_active']) ? 1 : 0,
            'is_default' => isset($_POST['is_default']) ? 1 : 0,
        ];
        if (isset($_GET['id'])) {
            if ($data['is_default']) {
                $db->execute("UPDATE ai_agents SET is_default = 0 WHERE is_default = 1");
            }
            $db->update('ai_agents', $data, 'id = ?', [$_GET['id']]);
        } else {
            if ($data['is_default']) {
                $db->execute("UPDATE ai_agents SET is_default = 0 WHERE is_default = 1");
            }
            $db->insert('ai_agents', $data);
        }
        header('Location: ai_enterprise_agents.php');
        exit;
    ?>

    <?php elseif (isset($_GET['action']) && $_GET['action'] === 'delete' && isset($_GET['id'])): ?>
        <?php $db->delete('ai_agents', 'id = ?', [$_GET['id']]); header('Location: ai_enterprise_agents.php'); exit; ?>

    <?php else: ?>
    <div class="card">
        <div class="card-body">
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Agent Key</th>
                            <th>Name</th>
                            <th>Model</th>
                            <th>Category</th>
                            <th>Tools</th>
                            <th>Default</th>
                            <th>Active</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($agents as $agent): ?>
                        <tr>
                            <td><code><?= e($agent['agent_key']) ?></code></td>
                            <td><?= e($agent['name']) ?></td>
                            <td><?= e($agent['model_id']) ?></td>
                            <td><?= e($agent['category_id'] ?? '-') ?></td>
                            <td><?= e(substr($agent['tools'] ?? '[]', 0, 30)) ?><?= strlen($agent['tools'] ?? '') > 30 ? '...' : '' ?></td>
                            <td><?= $agent['is_default'] ? '<i class="fas fa-star text-warning"></i>' : '' ?></td>
                            <td><?= $agent['is_active'] ? '<span class="badge badge-success">Active</span>' : '<span class="badge badge-secondary">Inactive</span>' ?></td>
                            <td>
                                <a href="ai_enterprise_agents.php?action=edit&id=<?= e($agent['id']) ?>" class="btn btn-sm btn-outline"><i class="fas fa-edit"></i></a>
                                <a href="ai_enterprise_agents.php?action=delete&id=<?= e($agent['id']) ?>" class="btn btn-sm btn-danger" onclick="return confirm('Delete this agent?')"><i class="fas fa-trash"></i></a>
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