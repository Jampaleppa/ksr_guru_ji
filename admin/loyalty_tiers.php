<?php
// ============================================================
// admin/loyalty_tiers.php — Loyalty Tiers Management
// Stage 14: Customer Growth & Marketing
// ============================================================
$currentPage = 'loyalty_tiers';
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once 'inc/auth_check.php';
require_once '../config.php';
require_once 'inc/functions.php';

$pdo = getDBConnection();
$message = '';
$messageType = 'success';
$action = $_GET['action'] ?? 'list';
$editId = (int)($_GET['edit'] ?? 0);
$viewId = (int)($_GET['view'] ?? 0);

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postAction = $_POST['action'] ?? '';
    
    if ($postAction === 'create' || $postAction === 'update') {
        $tierId = (int)($_POST['tier_id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $minPoints = (int)($_POST['min_points'] ?? 0);
        $maxPoints = (int)($_POST['max_points'] ?? 0);
        $discountPercent = (float)($_POST['discount_percent'] ?? 0);
        $freeDelivery = (bool)($_POST['free_delivery'] ?? false);
        $prioritySupport = (bool)($_POST['priority_support'] ?? false);
        $exclusiveAccess = (bool)($_POST['exclusive_access'] ?? false);
        $color = $_POST['color'] ?? '#3498db';
        $icon = $_POST['icon'] ?? 'fa-star';
        $isActive = (bool)($_POST['is_active'] ?? true);
        
        if (!$name) {
            $message = 'Tier name is required.';
            $messageType = 'danger';
        } else {
            try {
                if ($postAction === 'create') {
                    $stmt = $pdo->prepare("
                        INSERT INTO loyalty_tiers (name, description, min_points, max_points, discount_percent, free_delivery, priority_support, exclusive_access, color, icon, is_active, created_at)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                    ");
                    $stmt->execute([$name, $description, $minPoints, $maxPoints ?: null, $discountPercent, $freeDelivery, $prioritySupport, $exclusiveAccess, $color, $icon, $isActive]);
                    $message = 'Loyalty tier created successfully.';
                } else {
                    $stmt = $pdo->prepare("
                        UPDATE loyalty_tiers 
                        SET name = ?, description = ?, min_points = ?, max_points = ?, discount_percent = ?, free_delivery = ?, priority_support = ?, exclusive_access = ?, color = ?, icon = ?, is_active = ?
                        WHERE id = ?
                    ");
                    $stmt->execute([$name, $description, $minPoints, $maxPoints ?: null, $discountPercent, $freeDelivery, $prioritySupport, $exclusiveAccess, $color, $icon, $isActive, $tierId]);
                    $message = 'Loyalty tier updated successfully.';
                }
                header("Location: loyalty_tiers.php");
                exit;
            } catch (PDOException $e) {
                $message = 'Error: ' . $e->getMessage();
                $messageType = 'danger';
            }
        }
    } elseif ($postAction === 'delete') {
        $tierId = (int)($_POST['tier_id'] ?? 0);
        try {
            $pdo->prepare("DELETE FROM loyalty_tiers WHERE id = ?")->execute([$tierId]);
            $message = 'Loyalty tier deleted successfully.';
            header("Location: loyalty_tiers.php");
            exit;
        } catch (PDOException $e) {
            $message = 'Error: ' . $e->getMessage();
            $messageType = 'danger';
        }
    }
}

// Fetch loyalty tiers
$tiers = [];
try {
    $tiers = $pdo->query("
        SELECT lt.*, 
               (SELECT COUNT(*) FROM customers c WHERE c.loyalty_tier_id = lt.id) as customer_count
        FROM loyalty_tiers lt
        ORDER BY lt.min_points ASC
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {}

// Fetch tier for view/edit
$viewTier = null;
$editTier = null;
if ($viewId > 0) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM loyalty_tiers WHERE id = ?");
        $stmt->execute([$viewId]);
        $viewTier = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {}
}
if ($editId > 0) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM loyalty_tiers WHERE id = ?");
        $stmt->execute([$editId]);
        $editTier = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {}
}

require_once 'inc/header.php';
?>
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2><i class="fas fa-medal text-warning"></i> Loyalty Tiers</h2>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createTierModal">
            <i class="fas fa-plus me-1"></i> Create Tier
        </button>
    </div>

    <?php if (!empty($message)): ?>
        <div class="alert alert-<?= $messageType ?> alert-dismissible fade show" role="alert">
            <?= htmlspecialchars($message) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="card shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0 align-middle">
                    <thead class="table-dark">
                        <tr>
                            <th>ID</th>
                            <th>Name</th>
                            <th>Points Range</th>
                            <th>Discount</th>
                            <th>Benefits</th>
                            <th>Color</th>
                            <th>Customers</th>
                            <th>Status</th>
                            <th>Created</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($tiers)): ?>
                            <tr><td colspan="10" class="text-center py-4 text-muted">No loyalty tiers found.</td></tr>
                        <?php else: ?>
                            <?php foreach ($tiers as $t): ?>
                                <tr>
                                    <td>#<?= $t['id'] ?></td>
                                    <td>
                                        <strong><i class="fas <?= htmlspecialchars($t['icon']) ?> me-1" style="color: <?= htmlspecialchars($t['color']) ?>"></i><?= htmlspecialchars($t['name']) ?></strong>
                                        <br><small class="text-muted"><?= htmlspecialchars($t['description']) ?></small>
                                    </td>
                                    <td>
                                        <span class="badge bg-secondary"><?= number_format($t['min_points']) ?>+</span>
                                        <?php if ($t['max_points']): ?>
                                            <span class="text-muted mx-1">-</span>
                                            <span class="badge bg-info"><?= number_format($t['max_points']) ?></span>
                                        <?php else: ?>
                                            <span class="text-muted">+</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($t['discount_percent'] > 0): ?>
                                            <span class="badge bg-success"><?= $t['discount_percent'] ?>%</span>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="d-flex flex-wrap gap-1">
                                            <?php if ($t['free_delivery']): ?><span class="badge bg-info">Free Delivery</span><?php endif; ?>
                                            <?php if ($t['priority_support']): ?><span class="badge bg-warning">Priority Support</span><?php endif; ?>
                                            <?php if ($t['exclusive_access']): ?><span class="badge bg-purple">Exclusive Access</span><?php endif; ?>
                                        </div>
                                        <?php if (!$t['free_delivery'] && !$t['priority_support'] && !$t['exclusive_access']): ?>
                                            <span class="text-muted small">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="badge" style="background-color: <?= htmlspecialchars($t['color']) ?>; color: white;">
                                            <i class="fas fa-circle me-1"></i><?= htmlspecialchars($t['color']) ?>
                                        </span>
                                    </td>
                                    <td><span class="badge bg-primary"><?= $t['customer_count'] ?></span></td>
                                    <td>
                                        <span class="badge bg-<?= $t['is_active'] ? 'success' : 'secondary' ?>">
                                            <?= $t['is_active'] ? 'Active' : 'Inactive' ?>
                                        </span>
                                    </td>
                                    <td><small><?= date('M j, Y', strtotime($t['created_at'])) ?></small></td>
                                    <td>
                                        <a href="?view=<?= $t['id'] ?>" class="btn btn-sm btn-outline-info"><i class="fas fa-eye"></i></a>
                                        <a href="?edit=<?= $t['id'] ?>" class="btn btn-sm btn-outline-primary"><i class="fas fa-edit"></i></a>
                                        <form method="POST" class="d-inline" onsubmit="return confirm('Delete this loyalty tier?')">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="tier_id" value="<?= $t['id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger"><i class="fas fa-trash"></i></button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Create Tier Modal -->
<div class="modal fade" id="createTierModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form method="POST" class="modal-content">
            <input type="hidden" name="action" value="create">
            <div class="modal-header">
                <h5 class="modal-title">Create Loyalty Tier</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Tier Name *</label>
                        <input type="text" name="name" class="form-control" placeholder="e.g., Gold, Silver, Bronze" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Icon Class</label>
                        <input type="text" name="icon" class="form-control" value="fa-star" placeholder="fa-star, fa-gem, fa-crown, fa-medal">
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Description</label>
                    <textarea name="description" class="form-control" rows="2" placeholder="Tier benefits description"></textarea>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Min Points *</label>
                        <input type="number" name="min_points" class="form-control" value="0" min="0" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Max Points (optional)</label>
                        <input type="number" name="max_points" class="form-control" placeholder="Leave empty for unlimited" min="0">
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Discount %</label>
                        <input type="number" name="discount_percent" class="form-control" value="0" min="0" max="100" step="0.1">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Color</label>
                        <input type="color" name="color" class="form-control form-control-color" value="#3498db">
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-4 mb-3">
                        <div class="form-check form-switch mt-3">
                            <input class="form-check-input" type="checkbox" name="free_delivery" id="free_delivery" value="1">
                            <label class="form-check-label" for="free_delivery">Free Delivery</label>
                        </div>
                    </div>
                    <div class="col-md-4 mb-3">
                        <div class="form-check form-switch mt-3">
                            <input class="form-check-input" type="checkbox" name="priority_support" id="priority_support" value="1">
                            <label class="form-check-label" for="priority_support">Priority Support</label>
                        </div>
                    </div>
                    <div class="col-md-4 mb-3">
                        <div class="form-check form-switch mt-3">
                            <input class="form-check-input" type="checkbox" name="exclusive_access" id="exclusive_access" value="1">
                            <label class="form-check-label" for="exclusive_access">Exclusive Access</label>
                        </div>
                    </div>
                </div>
                <div class="form-check form-switch mb-3">
                    <input class="form-check-input" type="checkbox" name="is_active" id="is_active" value="1" checked>
                    <label class="form-check-label" for="is_active">Active</label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Create Tier</button>
            </div>
        </form>
    </div>
</div>

<?php if ($viewTier): ?>
<!-- View Tier Modal -->
<div class="modal fade" id="viewTierModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="fas <?= htmlspecialchars($viewTier['icon']) ?> me-2" style="color: <?= htmlspecialchars($viewTier['color']) ?>"></i>
                    <?= htmlspecialchars($viewTier['name']) ?>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row mb-3">
                    <div class="col-6"><strong>Points Range</strong></div>
                    <div class="col-6"><?= number_format($viewTier['min_points']) ?><?= $viewTier['max_points'] ? ' - ' . number_format($viewTier['max_points']) : '+' ?></div>
                </div>
                <div class="row mb-3">
                    <div class="col-6"><strong>Discount</strong></div>
                    <div class="col-6"><?= $viewTier['discount_percent'] > 0 ? $viewTier['discount_percent'] . '%' : 'None' ?></div>
                </div>
                <div class="row mb-3">
                    <div class="col-6"><strong>Free Delivery</strong></div>
                    <div class="col-6"><?= $viewTier['free_delivery'] ? 'Yes' : 'No' ?></div>
                </div>
                <div class="row mb-3">
                    <div class="col-6"><strong>Priority Support</strong></div>
                    <div class="col-6"><?= $viewTier['priority_support'] ? 'Yes' : 'No' ?></div>
                </div>
                <div class="row mb-3">
                    <div class="col-6"><strong>Exclusive Access</strong></div>
                    <div class="col-6"><?= $viewTier['exclusive_access'] ? 'Yes' : 'No' ?></div>
                </div>
                <div class="row mb-3">
                    <div class="col-6"><strong>Color</strong></div>
                    <div class="col-6"><span class="badge" style="background-color: <?= htmlspecialchars($viewTier['color']) ?>"><?= htmlspecialchars($viewTier['color']) ?></span></div>
                </div>
                <div class="row mb-3">
                    <div class="col-6"><strong>Status</strong></div>
                    <div class="col-6"><span class="badge bg-<?= $viewTier['is_active'] ? 'success' : 'secondary' ?>"><?= $viewTier['is_active'] ? 'Active' : 'Inactive' ?></span></div>
                </div>
                <div class="row mb-3">
                    <div class="col-6"><strong>Created</strong></div>
                    <div class="col-6"><?= date('M j, Y H:i', strtotime($viewTier['created_at'])) ?></div>
                </div>
                <hr>
                <div class="mb-3">
                    <strong>Description</strong>
                    <p><?= htmlspecialchars($viewTier['description'] ?? '—') ?></p>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
<script>document.addEventListener('DOMContentLoaded',()=>{new bootstrap.Modal(document.getElementById('viewTierModal')).show();});</script>
<?php endif; ?>

<?php if ($editTier): ?>
<!-- Edit Tier Modal -->
<div class="modal fade" id="editTierModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form method="POST" class="modal-content">
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="tier_id" value="<?= $editTier['id'] ?>">
            <div class="modal-header">
                <h5 class="modal-title">Edit Loyalty Tier</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Tier Name *</label>
                        <input type="text" name="name" class="form-control" value="<?= htmlspecialchars($editTier['name']) ?>" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Icon Class</label>
                        <input type="text" name="icon" class="form-control" value="<?= htmlspecialchars($editTier['icon']) ?>">
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Description</label>
                    <textarea name="description" class="form-control" rows="2"><?= htmlspecialchars($editTier['description'] ?? '') ?></textarea>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Min Points *</label>
                        <input type="number" name="min_points" class="form-control" value="<?= $editTier['min_points'] ?>" min="0" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Max Points (optional)</label>
                        <input type="number" name="max_points" class="form-control" value="<?= $editTier['max_points'] ?? '' ?>" min="0">
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Discount %</label>
                        <input type="number" name="discount_percent" class="form-control" value="<?= $editTier['discount_percent'] ?>" min="0" max="100" step="0.1">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Color</label>
                        <input type="color" name="color" class="form-control form-control-color" value="<?= htmlspecialchars($editTier['color']) ?>">
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-4 mb-3">
                        <div class="form-check form-switch mt-3">
                            <input class="form-check-input" type="checkbox" name="free_delivery" id="free_delivery" value="1" <?= $editTier['free_delivery'] ? 'checked' : '' ?>>
                            <label class="form-check-label" for="free_delivery">Free Delivery</label>
                        </div>
                    </div>
                    <div class="col-md-4 mb-3">
                        <div class="form-check form-switch mt-3">
                            <input class="form-check-input" type="checkbox" name="priority_support" id="priority_support" value="1" <?= $editTier['priority_support'] ? 'checked' : '' ?>>
                            <label class="form-check-label" for="priority_support">Priority Support</label>
                        </div>
                    </div>
                    <div class="col-md-4 mb-3">
                        <div class="form-check form-switch mt-3">
                            <input class="form-check-input" type="checkbox" name="exclusive_access" id="exclusive_access" value="1" <?= $editTier['exclusive_access'] ? 'checked' : '' ?>>
                            <label class="form-check-label" for="exclusive_access">Exclusive Access</label>
                        </div>
                    </div>
                </div>
                <div class="form-check form-switch mb-3">
                    <input class="form-check-input" type="checkbox" name="is_active" id="is_active" value="1" <?= $editTier['is_active'] ? 'checked' : '' ?>>
                    <label class="form-check-label" for="is_active">Active</label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Changes</button>
            </div>
        </form>
    </div>
</div>
<script>document.addEventListener('DOMContentLoaded',()=>{new bootstrap.Modal(document.getElementById('editTierModal')).show();});</script>
<?php endif; ?>

<?php require_once 'inc/footer.php'; ?>