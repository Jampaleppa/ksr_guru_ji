<?php
$currentPage = 'ai_enterprise_categories';
$pageTitle = 'AI Categories';
require_once __DIR__ . '/inc/auth_check.php';
require_once __DIR__ . '/inc/header.php';
require_once __DIR__ . '/inc/sidebar.php';
require_once __DIR__ . '/../ai-enterprise/app.php';

$db = Database::getInstance();
$categories = $db->fetchAll("SELECT * FROM ai_categories ORDER BY display_order ASC, name ASC");
?>
<div class="main-content">
    <header class="content-header">
        <h1><i class="fas fa-tags"></i> AI Categories</h1>
        <a href="ai_enterprise_categories.php?action=add" class="btn btn-primary"><i class="fas fa-plus"></i> Add Category</a>
    </header>

    <?php if (isset($_GET['action']) && $_GET['action'] === 'add'): ?>
    <div class="card">
        <div class="card-header"><h2>Add New AI Category</h2></div>
        <div class="card-body">
            <form method="POST" action="ai_enterprise_categories.php?action=save">
                <div class="form-grid">
                    <div class="form-group">
                        <label>Category Key <span class="required">*</span></label>
                        <input type="text" name="category_key" required placeholder="e.g., programming">
                    </div>
                    <div class="form-group">
                        <label>Display Name <span class="required">*</span></label>
                        <input type="text" name="name" required placeholder="e.g., Programming">
                    </div>
                    <div class="form-group">
                        <label>Icon</label>
                        <input type="text" name="icon" placeholder="fas fa-code" value="fas fa-tag">
                    </div>
                    <div class="form-group">
                        <label>Color</label>
                        <input type="color" name="color" value="#667eea">
                    </div>
                </div>
                <div class="form-group">
                    <label>Description</label>
                    <textarea name="description" rows="3" placeholder="Category description..."></textarea>
                </div>
                <div class="form-grid">
                    <div class="form-group">
                        <label>System Prompt</label>
                        <textarea name="system_prompt" rows="4" placeholder="Custom system prompt for this category..."></textarea>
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
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Save Category</button>
                    <a href="ai_enterprise_categories.php" class="btn btn-secondary">Cancel</a>
                </div>
            </form>
        </div>
    </div>

    <?php elseif (isset($_GET['action']) && $_GET['action'] === 'edit' && isset($_GET['id'])): ?>
    <?php
    $category = $db->fetchOne("SELECT * FROM ai_categories WHERE id = ?", [$_GET['id']]);
    if (!$category) { header('Location: ai_enterprise_categories.php'); exit; }
    ?>
    <div class="card">
        <div class="card-header"><h2>Edit Category: <?= e($category['name']) ?></h2></div>
        <div class="card-body">
            <form method="POST" action="ai_enterprise_categories.php?action=save&id=<?= e($category['id']) ?>">
                <div class="form-grid">
                    <div class="form-group">
                        <label>Category Key <span class="required">*</span></label>
                        <input type="text" name="category_key" value="<?= e($category['category_key']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Display Name <span class="required">*</span></label>
                        <input type="text" name="name" value="<?= e($category['name']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Icon</label>
                        <input type="text" name="icon" value="<?= e($category['icon'] ?? 'fas fa-tag') ?>">
                    </div>
                    <div class="form-group">
                        <label>Color</label>
                        <input type="color" name="color" value="<?= e($category['color'] ?? '#667eea') ?>">
                    </div>
                </div>
                <div class="form-group">
                    <label>Description</label>
                    <textarea name="description" rows="3"><?= e($category['description'] ?? '') ?></textarea>
                </div>
                <div class="form-grid">
                    <div class="form-group">
                        <label>System Prompt</label>
                        <textarea name="system_prompt" rows="4"><?= e($category['system_prompt'] ?? '') ?></textarea>
                    </div>
                    <div class="form-group">
                        <label>Display Order</label>
                        <input type="number" name="display_order" value="<?= e($category['display_order'] ?? 0) ?>">
                    </div>
                    <div class="form-group">
                        <label>
                            <input type="checkbox" name="is_active" value="1" <?= ($category['is_active'] ?? 1) ? 'checked' : '' ?>> Active
                        </label>
                    </div>
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Save Changes</button>
                    <a href="ai_enterprise_categories.php" class="btn btn-secondary">Cancel</a>
                </div>
            </form>
        </div>
    </div>

    <?php else: ?>
    <?php if (isset($_GET['action']) && $_GET['action'] === 'save'): ?>
        <?php
        $data = [
            'category_key' => $_POST['category_key'],
            'name' => $_POST['name'],
            'icon' => $_POST['icon'] ?? 'fas fa-tag',
            'color' => $_POST['color'] ?? '#667eea',
            'description' => $_POST['description'] ?? null,
            'system_prompt' => $_POST['system_prompt'] ?? null,
            'display_order' => (int)($_POST['display_order'] ?? 0),
            'is_active' => isset($_POST['is_active']) ? 1 : 0,
        ];
        if (isset($_GET['id'])) {
            $db->update('ai_categories', $data, 'id = ?', [$_GET['id']]);
        } else {
            $db->insert('ai_categories', $data);
        }
        header('Location: ai_enterprise_categories.php');
        exit;
    ?>

    <?php elseif (isset($_GET['action']) && $_GET['action'] === 'delete' && isset($_GET['id'])): ?>
        <?php $db->delete('ai_categories', 'id = ?', [$_GET['id']]); header('Location: ai_enterprise_categories.php'); exit; ?>

    <?php else: ?>
    <div class="card">
        <div class="card-body">
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Key</th>
                            <th>Name</th>
                            <th>Icon</th>
                            <th>Color</th>
                            <th>Description</th>
                            <th>Active</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($categories as $cat): ?>
                        <tr>
                            <td><code><?= e($cat['category_key']) ?></code></td>
                            <td><?= e($cat['name']) ?></td>
                            <td><i class="<?= e($cat['icon'] ?? 'fas fa-tag') ?>" style="color: <?= e($cat['color'] ?? '#667eea') ?>"></i></td>
                            <td><span class="color-badge" style="background: <?= e($cat['color'] ?? '#667eea') ?>"></span> <?= e($cat['color'] ?? '#667eea') ?></td>
                            <td><?= e(substr($cat['description'] ?? '', 0, 60)) ?><?= strlen($cat['description'] ?? '') > 60 ? '...' : '' ?></td>
                            <td><?= $cat['is_active'] ? '<span class="badge badge-success">Active</span>' : '<span class="badge badge-secondary">Inactive</span>' ?></td>
                            <td>
                                <a href="ai_enterprise_categories.php?action=edit&id=<?= e($cat['id']) ?>" class="btn btn-sm btn-outline"><i class="fas fa-edit"></i></a>
                                <a href="ai_enterprise_categories.php?action=delete&id=<?= e($cat['id']) ?>" class="btn btn-sm btn-danger" onclick="return confirm('Delete this category?')"><i class="fas fa-trash"></i></a>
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