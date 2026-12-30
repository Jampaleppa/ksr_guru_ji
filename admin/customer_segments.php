<?php
// ============================================================
// admin/customer_segments.php — Customer Segments Management
// Stage 14: Customer Growth & Marketing
// ============================================================
$currentPage = 'customer_segments';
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
        $segmentId = (int)($_POST['segment_id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $criteria = trim($_POST['criteria'] ?? '');
        $isActive = (bool)($_POST['is_active'] ?? true);
        
        if (!$name) {
            $message = 'Segment name is required.';
            $messageType = 'danger';
        } else {
            try {
                if ($postAction === 'create') {
                    $stmt = $pdo->prepare("
                        INSERT INTO customer_segments (name, description, criteria, is_active, created_at)
                        VALUES (?, ?, ?, ?, NOW())
                    ");
                    $stmt->execute([$name, $description, $criteria, $isActive]);
                    $message = 'Customer segment created successfully.';
                } else {
                    $stmt = $pdo->prepare("
                        UPDATE customer_segments 
                        SET name = ?, description = ?, criteria = ?, is_active = ?
                        WHERE id = ?
                    ");
                    $stmt->execute([$name, $description, $criteria, $isActive, $segmentId]);
                    $message = 'Customer segment updated successfully.';
                }
                header("Location: customer_segments.php");
                exit;
            } catch (PDOException $e) {
                $message = 'Error: ' . $e->getMessage();
                $messageType = 'danger';
            }
        }
    } elseif ($postAction === 'delete') {
        $segmentId = (int)($_POST['segment_id'] ?? 0);
        try {
            $pdo->prepare("DELETE FROM customer_segments WHERE id = ?")->execute([$segmentId]);
            $message = 'Customer segment deleted successfully.';
            header("Location: customer_segments.php");
            exit;
        } catch (PDOException $e) {
            $message = 'Error: ' . $e->getMessage();
            $messageType = 'danger';
        }
    } elseif ($postAction === 'preview') {
        $criteria = trim($_POST['criteria'] ?? '');
        if ($criteria) {
            try {
                $whereClause = 'WHERE 1=1';
                $params = [];
                
                // Parse simple criteria (e.g., "city:Delhi", "total_orders>5", "avg_order_value>1000")
                $conditions = array_map('trim', explode(',', $criteria));
                foreach ($conditions as $cond) {
                    if (str_contains($cond, ':')) {
                        [$field, $value] = explode(':', $cond, 2);
                        $field = trim($field);
                        $value = trim($value);
                        if ($field === 'city') {
                            $whereClause .= " AND c.city = ?";
                            $params[] = $value;
                        }
                    } elseif (str_contains($cond, '>')) {
                        [$field, $value] = explode('>', $cond, 2);
                        $field = trim($field);
                        $value = trim($value);
                        if ($field === 'total_orders') {
                            $whereClause .= " AND (SELECT COUNT(*) FROM orders o WHERE o.customer_id = c.id) > ?";
                            $params[] = (int)$value;
                        } elseif ($field === 'avg_order_value') {
                            $whereClause .= " AND (SELECT AVG(total_amount) FROM orders o WHERE o.customer_id = c.id) > ?";
                            $params[] = (float)$value;
                        }
                    }
                }
                
                $stmt = $pdo->prepare("SELECT COUNT(*) FROM customers c $whereClause");
                $stmt->execute($params);
                $count = $stmt->fetchColumn();
                
                $message = "Segment preview: $count customers match this criteria.";
                $messageType = 'info';
            } catch (PDOException $e) {
                $message = 'Error in criteria: ' . $e->getMessage();
                $messageType = 'danger';
            }
        }
    }
}

// Fetch customer segments with stats
$segments = [];
try {
    $segments = $pdo->query("
        SELECT cs.*, 
               (SELECT COUNT(*) FROM customer_segment_members csm WHERE csm.segment_id = cs.id) as member_count
        FROM customer_segments cs
        ORDER BY cs.created_at DESC
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {}

// Fetch segment for view/edit
$viewSegment = null;
$editSegment = null;
if ($viewId > 0) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM customer_segments WHERE id = ?");
        $stmt->execute([$viewId]);
        $viewSegment = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {}
}
if ($editId > 0) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM customer_segments WHERE id = ?");
        $stmt->execute([$editId]);
        $editSegment = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {}
}

require_once 'inc/header.php';
?>
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2><i class="fas fa-layer-group text-info"></i> Customer Segments</h2>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createSegmentModal">
            <i class="fas fa-plus me-1"></i> Create Segment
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
                            <th>Description</th>
                            <th>Criteria</th>
                            <th>Members</th>
                            <th>Status</th>
                            <th>Created</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($segments)): ?>
                            <tr><td colspan="8" class="text-center py-4 text-muted">No customer segments found.</td></tr>
                        <?php else: ?>
                            <?php foreach ($segments as $s): ?>
                                <tr>
                                    <td>#<?= $s['id'] ?></td>
                                    <td><strong><?= htmlspecialchars($s['name']) ?></strong></td>
                                    <td><small><?= htmlspecialchars($s['description'] ?? '—') ?></small></td>
                                    <td><code class="small"><?= htmlspecialchars($s['criteria'] ?? '—') ?></code></td>
                                    <td><span class="badge bg-primary"><?= $s['member_count'] ?></span></td>
                                    <td>
                                        <span class="badge bg-<?= $s['is_active'] ? 'success' : 'secondary' ?>">
                                            <?= $s['is_active'] ? 'Active' : 'Inactive' ?>
                                        </span>
                                    </td>
                                    <td><small><?= date('M j, Y', strtotime($s['created_at'])) ?></small></td>
                                    <td>
                                        <a href="?view=<?= $s['id'] ?>" class="btn btn-sm btn-outline-info"><i class="fas fa-eye"></i></a>
                                        <a href="?edit=<?= $s['id'] ?>" class="btn btn-sm btn-outline-primary"><i class="fas fa-edit"></i></a>
                                        <form method="POST" class="d-inline" onsubmit="return confirm('Delete this segment?')">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="segment_id" value="<?= $s['id'] ?>">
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

<!-- Create Segment Modal -->
<div class="modal fade" id="createSegmentModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form method="POST" class="modal-content">
            <input type="hidden" name="action" value="create">
            <div class="modal-header">
                <h5 class="modal-title">Create Customer Segment</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Segment Name *</label>
                    <input type="text" name="name" class="form-control" placeholder="e.g., High Value Customers, Delhi Customers" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">Description</label>
                    <textarea name="description" class="form-control" rows="2" placeholder="What defines this segment?"></textarea>
                </div>
                <div class="mb-3">
                    <label class="form-label">Criteria (JSON or simple format) *</label>
                    <textarea name="criteria" class="form-control" rows="4" placeholder='Simple format: city:Delhi, total_orders>5, avg_order_value>1000
JSON format: {"city": "Delhi", "total_orders": {"gt": 5}, "avg_order_value": {"gt": 1000}}' required></textarea>
                    <div class="form-text">Simple format: comma-separated conditions. Use : for equals, > for greater than. Fields: city, total_orders, avg_order_value, loyalty_tier_id.</div>
                </div>
                <div class="d-flex gap-2 mb-3">
                    <button type="button" class="btn btn-outline-secondary" onclick="previewCriteria('create')"><i class="fas fa-search me-1"></i> Preview Criteria</button>
                    <div class="form-check form-switch mt-2">
                        <input class="form-check-input" type="checkbox" name="is_active" id="is_active" value="1" checked>
                        <label class="form-check-label" for="is_active">Active</label>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Create Segment</button>
            </div>
        </form>
    </div>
</div>

<?php if ($viewSegment): ?>
<!-- View Segment Modal -->
<div class="modal fade" id="viewSegmentModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><?= htmlspecialchars($viewSegment['name']) ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row mb-3">
                    <div class="col-6"><strong>Status</strong></div>
                    <div class="col-6"><span class="badge bg-<?= $viewSegment['is_active'] ? 'success' : 'secondary' ?>"><?= $viewSegment['is_active'] ? 'Active' : 'Inactive' ?></span></div>
                </div>
                <div class="row mb-3">
                    <div class="col-6"><strong>Created</strong></div>
                    <div class="col-6"><?= date('M j, Y H:i', strtotime($viewSegment['created_at'])) ?></div>
                </div>
                <hr>
                <div class="mb-3">
                    <strong>Description</strong>
                    <p><?= htmlspecialchars($viewSegment['description'] ?? '—') ?></p>
                </div>
                <div class="mb-3">
                    <strong>Criteria</strong>
                    <pre class="bg-light p-3 rounded"><code><?= htmlspecialchars($viewSegment['criteria'] ?? '—') ?></code></pre>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
<script>document.addEventListener('DOMContentLoaded',()=>{new bootstrap.Modal(document.getElementById('viewSegmentModal')).show();});</script>
<?php endif; ?>

<?php if ($editSegment): ?>
<!-- Edit Segment Modal -->
<div class="modal fade" id="editSegmentModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form method="POST" class="modal-content">
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="segment_id" value="<?= $editSegment['id'] ?>">
            <div class="modal-header">
                <h5 class="modal-title">Edit Customer Segment</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Segment Name *</label>
                    <input type="text" name="name" class="form-control" value="<?= htmlspecialchars($editSegment['name']) ?>" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">Description</label>
                    <textarea name="description" class="form-control" rows="2"><?= htmlspecialchars($editSegment['description'] ?? '') ?></textarea>
                </div>
                <div class="mb-3">
                    <label class="form-label">Criteria (JSON or simple format) *</label>
                    <textarea name="criteria" class="form-control" rows="4" required><?= htmlspecialchars($editSegment['criteria'] ?? '') ?></textarea>
                </div>
                <div class="d-flex gap-2 mb-3">
                    <button type="button" class="btn btn-outline-secondary" onclick="previewCriteria('edit')"><i class="fas fa-search me-1"></i> Preview Criteria</button>
                    <div class="form-check form-switch mt-2">
                        <input class="form-check-input" type="checkbox" name="is_active" id="is_active" value="1" <?= $editSegment['is_active'] ? 'checked' : '' ?>>
                        <label class="form-check-label" for="is_active">Active</label>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Changes</button>
            </div>
        </form>
    </div>
</div>
<script>document.addEventListener('DOMContentLoaded',()=>{new bootstrap.Modal(document.getElementById('editSegmentModal')).show();});</script>
<?php endif; ?>

<script>
function previewCriteria(prefix) {
    const criteria = document.querySelector(`[name="${prefix}[criteria]"]`)?.value 
        || document.querySelector(`[name="criteria"]`)?.value;
    if (!criteria) return alert('Enter criteria first');
    
    // Submit to preview
    const form = document.createElement('form');
    form.method = 'POST';
    form.innerHTML = `
        <input type="hidden" name="action" value="preview">
        <input type="hidden" name="criteria" value="${criteria.replace(/"/g, '&quot;')}">
    `;
    document.body.appendChild(form);
    form.submit();
}
</script>

<?php require_once 'inc/footer.php'; ?>