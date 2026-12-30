<?php
$currentPage = 'ai_enterprise_tools';
$pageTitle = 'AI Tools';
require_once __DIR__ . '/inc/auth_check.php';
require_once __DIR__ . '/inc/header.php';
require_once __DIR__ . '/inc/sidebar.php';
require_once __DIR__ . '/../ai-enterprise/app.php';

$db = Database::getInstance();
$tools = $db->fetchAll("SELECT * FROM ai_tools ORDER BY category ASC, display_order ASC, name ASC");
?>
<div class="main-content">
    <header class="content-header">
        <h1><i class="fas fa-tools"></i> AI Tools</h1>
        <a href="ai_enterprise_tools.php?action=add" class="btn btn-primary"><i class="fas fa-plus"></i> Add Tool</a>
    </header>

    <?php if (isset($_GET['action']) && $_GET['action'] === 'add'): ?>
    <div class="card">
        <div class="card-header"><h2>Add New AI Tool</h2></div>
        <div class="card-body">
            <form method="POST" action="ai_enterprise_tools.php?action=save">
                <div class="form-grid">
                    <div class="form-group">
                        <label>Tool Key <span class="required">*</span></label>
                        <input type="text" name="tool_key" required placeholder="e.g., code_interpreter">
                    </div>
                    <div class="form-group">
                        <label>Display Name <span class="required">*</span></label>
                        <input type="text" name="name" required placeholder="e.g., Code Interpreter">
                    </div>
                    <div class="form-group">
                        <label>Category <span class="required">*</span></label>
                        <select name="category" required>
                            <option value="builtin">Built-in</option>
                            <option value="function">Function Calling</option>
                            <option value="external">External API</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Display Order</label>
                        <input type="number" name="display_order" value="0">
                    </div>
                </div>
                <div class="form-group">
                    <label>Description</label>
                    <textarea name="description" rows="3" placeholder="What this tool does..."></textarea>
                </div>
                <div class="form-group">
                    <label>Parameters Schema (JSON)</label>
                    <textarea name="parameters" rows="6" placeholder='{"type": "object", "properties": {"code": {"type": "string"}}, "required": ["code"]}'></textarea>
                </div>
                <div class="form-group">
                    <label>Handler Function (for builtin tools)</label>
                    <input type="text" name="handler" placeholder="e.g., executeCode">
                </div>
                <div class="form-group">
                    <label>External API Endpoint (for external tools)</label>
                    <input type="text" name="api_endpoint" placeholder="https://api.example.com/tool">
                </div>
                <div class="form-group">
                    <label>
                        <input type="checkbox" name="requires_auth" value="1"> Requires Authentication
                    </label>
                </div>
                <div class="form-group">
                    <label>
                        <input type="checkbox" name="is_active" value="1" checked> Active
                    </label>
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Save Tool</button>
                    <a href="ai_enterprise_tools.php" class="btn btn-secondary">Cancel</a>
                </div>
            </form>
        </div>
    </div>

    <?php elseif (isset($_GET['action']) && $_GET['action'] === 'edit' && isset($_GET['id'])): ?>
    <?php
    $tool = $db->fetchOne("SELECT * FROM ai_tools WHERE id = ?", [$_GET['id']]);
    if (!$tool) { header('Location: ai_enterprise_tools.php'); exit; }
    ?>
    <div class="card">
        <div class="card-header"><h2>Edit Tool: <?= e($tool['name']) ?></h2></div>
        <div class="card-body">
            <form method="POST" action="ai_enterprise_tools.php?action=save&id=<?= e($tool['id']) ?>">
                <div class="form-grid">
                    <div class="form-group">
                        <label>Tool Key <span class="required">*</span></label>
                        <input type="text" name="tool_key" value="<?= e($tool['tool_key']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Display Name <span class="required">*</span></label>
                        <input type="text" name="name" value="<?= e($tool['name']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Category <span class="required">*</span></label>
                        <select name="category" required>
                            <option value="builtin" <?= $tool['category'] === 'builtin' ? 'selected' : '' ?>>Built-in</option>
                            <option value="function" <?= $tool['category'] === 'function' ? 'selected' : '' ?>>Function Calling</option>
                            <option value="external" <?= $tool['category'] === 'external' ? 'selected' : '' ?>>External API</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Display Order</label>
                        <input type="number" name="display_order" value="<?= e($tool['display_order'] ?? 0) ?>">
                    </div>
                </div>
                <div class="form-group">
                    <label>Description</label>
                    <textarea name="description" rows="3"><?= e($tool['description'] ?? '') ?></textarea>
                </div>
                <div class="form-group">
                    <label>Parameters Schema (JSON)</label>
                    <textarea name="parameters" rows="6"><?= e($tool['parameters'] ?? '{}') ?></textarea>
                </div>
                <div class="form-group">
                    <label>Handler Function (for builtin tools)</label>
                    <input type="text" name="handler" value="<?= e($tool['handler'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label>External API Endpoint (for external tools)</label>
                    <input type="text" name="api_endpoint" value="<?= e($tool['api_endpoint'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label>
                        <input type="checkbox" name="requires_auth" value="1" <?= ($tool['requires_auth'] ?? 0) ? 'checked' : '' ?>> Requires Authentication
                    </label>
                </div>
                <div class="form-group">
                    <label>
                        <input type="checkbox" name="is_active" value="1" <?= ($tool['is_active'] ?? 1) ? 'checked' : '' ?>> Active
                    </label>
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Save Changes</button>
                    <a href="ai_enterprise_tools.php" class="btn btn-secondary">Cancel</a>
                </div>
            </form>
        </div>
    </div>

    <?php else: ?>
    <?php if (isset($_GET['action']) && $_GET['action'] === 'save'): ?>
        <?php
        $data = [
            'tool_key' => $_POST['tool_key'],
            'name' => $_POST['name'],
            'category' => $_POST['category'],
            'description' => $_POST['description'] ?? null,
            'parameters' => $_POST['parameters'] ?? '{}',
            'handler' => $_POST['handler'] ?? null,
            'api_endpoint' => $_POST['api_endpoint'] ?? null,
            'requires_auth' => isset($_POST['requires_auth']) ? 1 : 0,
            'display_order' => (int)($_POST['display_order'] ?? 0),
            'is_active' => isset($_POST['is_active']) ? 1 : 0,
        ];
        if (isset($_GET['id'])) {
            $db->update('ai_tools', $data, 'id = ?', [$_GET['id']]);
        } else {
            $db->insert('ai_tools', $data);
        }
        header('Location: ai_enterprise_tools.php');
        exit;
    ?>

    <?php elseif (isset($_GET['action']) && $_GET['action'] === 'delete' && isset($_GET['id'])): ?>
        <?php $db->delete('ai_tools', 'id = ?', [$_GET['id']]); header('Location: ai_enterprise_tools.php'); exit; ?>

    <?php else: ?>
    <div class="card">
        <div class="card-body">
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Tool Key</th>
                            <th>Name</th>
                            <th>Category</th>
                            <th>Description</th>
                            <th>Handler / Endpoint</th>
                            <th>Auth</th>
                            <th>Active</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($tools as $tool): ?>
                        <tr>
                            <td><code><?= e($tool['tool_key']) ?></code></td>
                            <td><?= e($tool['name']) ?></td>
                            <td><span class="badge badge-<?= $tool['category'] === 'builtin' ? 'primary' : ($tool['category'] === 'function' ? 'info' : 'warning') ?>"><?= e($tool['category']) ?></span></td>
                            <td><?= e(substr($tool['description'] ?? '', 0, 60)) ?><?= strlen($tool['description'] ?? '') > 60 ? '...' : '' ?></td>
                            <td>
                                <?php if ($tool['handler']): ?>
                                    <code><?= e($tool['handler']) ?></code>
                                <?php elseif ($tool['api_endpoint']): ?>
                                    <code><?= e($tool['api_endpoint']) ?></code>
                                <?php else: ?>
                                    -
                                <?php endif; ?>
                            </td>
                            <td><?= ($tool['requires_auth'] ?? 0) ? '<i class="fas fa-lock text-info"></i>' : '<i class="fas fa-unlock text-muted"></i>' ?></td>
                            <td><?= $tool['is_active'] ? '<span class="badge badge-success">Active</span>' : '<span class="badge badge-secondary">Inactive</span>' ?></td>
                            <td>
                                <a href="ai_enterprise_tools.php?action=edit&id=<?= e($tool['id']) ?>" class="btn btn-sm btn-outline"><i class="fas fa-edit"></i></a>
                                <a href="ai_enterprise_tools.php?action=delete&id=<?= e($tool['id']) ?>" class="btn btn-sm btn-danger" onclick="return confirm('Delete this tool?')"><i class="fas fa-trash"></i></a>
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