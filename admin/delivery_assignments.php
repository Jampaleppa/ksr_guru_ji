<?php
// ============================================================
// admin/delivery_assignments.php — Delivery Assignments Management
// Stage 17: Delivery, Logistics & Fleet
// ============================================================
$currentPage = 'delivery_assignments';
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once 'inc/auth_check.php';
require_once '../config.php';
require_once 'inc/functions.php';

$pdo = getDBConnection();
$message = '';
$messageType = 'success';
$action = $_GET['action'] ?? 'list';
$editId = (int)($_GET['edit'] ?? 0);

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postAction = $_POST['action'] ?? '';
    
    if ($postAction === 'create' || $postAction === 'update') {
        $assignmentId = (int)($_POST['assignment_id'] ?? 0);
        $orderId = (int)($_POST['order_id'] ?? 0);
        $partnerId = (int)($_POST['partner_id'] ?? 0);
        $driverName = trim($_POST['driver_name'] ?? '');
        $driverPhone = trim($_POST['driver_phone'] ?? '');
        $driverVehicle = trim($_POST['driver_vehicle'] ?? '');
        $status = $_POST['status'] ?? 'assigned';
        $priority = $_POST['priority'] ?? 'normal';
        $scheduledAt = $_POST['scheduled_at'] ?? null;
        $notes = trim($_POST['notes'] ?? '');
        
        if (!$orderId || !$partnerId) {
            $message = 'Order and Partner are required.';
            $messageType = 'danger';
        } else {
            try {
                if ($postAction === 'create') {
                    $stmt = $pdo->prepare("
                        INSERT INTO delivery_assignments (order_id, partner_id, driver_name, driver_phone, driver_vehicle, status, priority, scheduled_at, notes, created_at)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                    ");
                    $stmt->execute([$orderId, $partnerId, $driverName, $driverPhone, $driverVehicle, $status, $priority, $scheduledAt, $notes]);
                    $message = 'Delivery assignment created successfully.';
                } else {
                    $stmt = $pdo->prepare("
                        UPDATE delivery_assignments 
                        SET order_id = ?, partner_id = ?, driver_name = ?, driver_phone = ?, driver_vehicle = ?, status = ?, priority = ?, scheduled_at = ?, notes = ?, updated_at = NOW()
                        WHERE id = ?
                    ");
                    $stmt->execute([$orderId, $partnerId, $driverName, $driverPhone, $driverVehicle, $status, $priority, $scheduledAt, $notes, $assignmentId]);
                    $message = 'Delivery assignment updated successfully.';
                }
                header("Location: delivery_assignments.php");
                exit;
            } catch (PDOException $e) {
                $message = 'Error: ' . $e->getMessage();
                $messageType = 'danger';
            }
        }
    } elseif ($postAction === 'delete') {
        $assignmentId = (int)($_POST['assignment_id'] ?? 0);
        try {
            $pdo->prepare("DELETE FROM delivery_assignments WHERE id = ?")->execute([$assignmentId]);
            $message = 'Delivery assignment deleted successfully.';
            header("Location: delivery_assignments.php");
            exit;
        } catch (PDOException $e) {
            $message = 'Error: ' . $e->getMessage();
            $messageType = 'danger';
        }
    }
}

// Fetch assignments
$assignments = [];
try {
    $assignments = $pdo->query("
        SELECT da.*, o.order_number, o.customer_name, dp.name as partner_name, dp.code as partner_code
        FROM delivery_assignments da
        LEFT JOIN orders o ON da.order_id = o.id
        LEFT JOIN delivery_partners dp ON da.partner_id = dp.id
        ORDER BY da.created_at DESC
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {}

// Fetch partners for dropdown
$partners = [];
try {
    $partners = $pdo->query("SELECT id, name, code FROM delivery_partners WHERE status = 'active' ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {}

// Fetch orders for dropdown
$orders = [];
try {
    $orders = $pdo->query("SELECT id, order_number, customer_name FROM orders WHERE status IN ('confirmed', 'processing', 'shipped') ORDER BY created_at DESC LIMIT 200")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {}

// Fetch assignment for edit
$editAssignment = null;
if ($editId > 0) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM delivery_assignments WHERE id = ?");
        $stmt->execute([$editId]);
        $editAssignment = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {}
}

require_once 'inc/header.php';
?>
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2><i class="fas fa-tasks text-primary"></i> Delivery Assignments</h2>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createAssignmentModal">
            <i class="fas fa-plus me-1"></i> Create Assignment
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
                            <th>Order</th>
                            <th>Customer</th>
                            <th>Partner</th>
                            <th>Driver</th>
                            <th>Vehicle</th>
                            <th>Status</th>
                            <th>Priority</th>
                            <th>Scheduled</th>
                            <th>Created</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($assignments)): ?>
                            <tr><td colspan="11" class="text-center py-4 text-muted">No delivery assignments found.</td></tr>
                        <?php else: ?>
                            <?php foreach ($assignments as $a): ?>
                                <tr>
                                    <td>#<?= $a['id'] ?></td>
                                    <td><code><?= htmlspecialchars($a['order_number'] ?? 'N/A') ?></code></td>
                                    <td><?= htmlspecialchars($a['customer_name'] ?? '—') ?></td>
                                    <td><?= htmlspecialchars($a['partner_name'] ?? '—') ?> <small class="text-muted">(<?= htmlspecialchars($a['partner_code'] ?? '') ?>)</small></td>
                                    <td><?= htmlspecialchars($a['driver_name'] ?? '—') ?></td>
                                    <td><?= htmlspecialchars($a['driver_vehicle'] ?? '—') ?></td>
                                    <td>
                                        <span class="badge bg-<?= 
                                            $a['status'] === 'assigned' ? 'primary' : 
                                            ($a['status'] === 'picked_up' ? 'info' :
                                            ($a['status'] === 'in_transit' ? 'warning' :
                                            ($a['status'] === 'delivered' ? 'success' :
                                            ($a['status'] === 'failed' ? 'danger' : 'secondary')))) ?>">
                                            <?= ucfirst(str_replace('_', ' ', htmlspecialchars($a['status']))) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="badge bg-<?= 
                                            $a['priority'] === 'high' ? 'danger' : 
                                            ($a['priority'] === 'urgent' ? 'dark' : 'secondary') ?>">
                                            <?= ucfirst(htmlspecialchars($a['priority'])) ?>
                                        </span>
                                    </td>
                                    <td><small><?= $a['scheduled_at'] ? date('M j, H:i', strtotime($a['scheduled_at'])) : '—' ?></small></td>
                                    <td><small><?= date('M j, H:i', strtotime($a['created_at'])) ?></small></td>
                                    <td>
                                        <a href="?edit=<?= $a['id'] ?>" class="btn btn-sm btn-outline-primary"><i class="fas fa-edit"></i></a>
                                        <form method="POST" class="d-inline" onsubmit="return confirm('Delete this assignment?')">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="assignment_id" value="<?= $a['id'] ?>">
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

<!-- Create Assignment Modal -->
<div class="modal fade" id="createAssignmentModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form method="POST" class="modal-content">
            <input type="hidden" name="action" value="create">
            <div class="modal-header">
                <h5 class="modal-title">Create Delivery Assignment</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Order *</label>
                        <select name="order_id" class="form-select" required>
                            <option value="">Select Order</option>
                            <?php foreach ($orders as $o): ?>
                                <option value="<?= $o['id'] ?>">#<?= htmlspecialchars($o['order_number']) ?> - <?= htmlspecialchars($o['customer_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Delivery Partner *</label>
                        <select name="partner_id" class="form-select" required>
                            <option value="">Select Partner</option>
                            <?php foreach ($partners as $p): ?>
                                <option value="<?= $p['id'] ?>"><?= htmlspecialchars($p['name']) ?> (<?= htmlspecialchars($p['code']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Driver Name</label>
                        <input type="text" name="driver_name" class="form-control">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Driver Phone</label>
                        <input type="tel" name="driver_phone" class="form-control">
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Driver Vehicle</label>
                        <input type="text" name="driver_vehicle" class="form-control" placeholder="e.g., KA-01-AB-1234">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Priority</label>
                        <select name="priority" class="form-select">
                            <option value="normal">Normal</option>
                            <option value="high">High</option>
                            <option value="urgent">Urgent</option>
                        </select>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Scheduled At</label>
                        <input type="datetime-local" name="scheduled_at" class="form-control">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Status</label>
                        <select name="status" class="form-select">
                            <option value="assigned">Assigned</option>
                            <option value="picked_up">Picked Up</option>
                            <option value="in_transit">In Transit</option>
                            <option value="delivered">Delivered</option>
                            <option value="failed">Failed</option>
                        </select>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Notes</label>
                    <textarea name="notes" class="form-control" rows="3"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Create Assignment</button>
            </div>
        </form>
    </div>
</div>

<?php if ($editAssignment): ?>
<!-- Edit Assignment Modal -->
<div class="modal fade" id="editAssignmentModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form method="POST" class="modal-content">
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="assignment_id" value="<?= $editAssignment['id'] ?>">
            <div class="modal-header">
                <h5 class="modal-title">Edit Delivery Assignment</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Order *</label>
                        <select name="order_id" class="form-select" required>
                            <option value="">Select Order</option>
                            <?php foreach ($orders as $o): ?>
                                <option value="<?= $o['id'] ?>" <?= $editAssignment['order_id'] == $o['id'] ? 'selected' : '' ?>>#<?= htmlspecialchars($o['order_number']) ?> - <?= htmlspecialchars($o['customer_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Delivery Partner *</label>
                        <select name="partner_id" class="form-select" required>
                            <option value="">Select Partner</option>
                            <?php foreach ($partners as $p): ?>
                                <option value="<?= $p['id'] ?>" <?= $editAssignment['partner_id'] == $p['id'] ? 'selected' : '' ?>><?= htmlspecialchars($p['name']) ?> (<?= htmlspecialchars($p['code']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Driver Name</label>
                        <input type="text" name="driver_name" class="form-control" value="<?= htmlspecialchars($editAssignment['driver_name'] ?? '') ?>">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Driver Phone</label>
                        <input type="tel" name="driver_phone" class="form-control" value="<?= htmlspecialchars($editAssignment['driver_phone'] ?? '') ?>">
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Driver Vehicle</label>
                        <input type="text" name="driver_vehicle" class="form-control" value="<?= htmlspecialchars($editAssignment['driver_vehicle'] ?? '') ?>" placeholder="e.g., KA-01-AB-1234">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Priority</label>
                        <select name="priority" class="form-select">
                            <option value="normal" <?= $editAssignment['priority'] === 'normal' ? 'selected' : '' ?>>Normal</option>
                            <option value="high" <?= $editAssignment['priority'] === 'high' ? 'selected' : '' ?>>High</option>
                            <option value="urgent" <?= $editAssignment['priority'] === 'urgent' ? 'selected' : '' ?>>Urgent</option>
                        </select>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Scheduled At</label>
                        <input type="datetime-local" name="scheduled_at" class="form-control" value="<?= $editAssignment['scheduled_at'] ? date('Y-m-d\TH:i', strtotime($editAssignment['scheduled_at'])) : '' ?>">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Status</label>
                        <select name="status" class="form-select">
                            <option value="assigned" <?= $editAssignment['status'] === 'assigned' ? 'selected' : '' ?>>Assigned</option>
                            <option value="picked_up" <?= $editAssignment['status'] === 'picked_up' ? 'selected' : '' ?>>Picked Up</option>
                            <option value="in_transit" <?= $editAssignment['status'] === 'in_transit' ? 'selected' : '' ?>>In Transit</option>
                            <option value="delivered" <?= $editAssignment['status'] === 'delivered' ? 'selected' : '' ?>>Delivered</option>
                            <option value="failed" <?= $editAssignment['status'] === 'failed' ? 'selected' : '' ?>>Failed</option>
                        </select>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Notes</label>
                    <textarea name="notes" class="form-control" rows="3"><?= htmlspecialchars($editAssignment['notes'] ?? '') ?></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Changes</button>
            </div>
        </form>
    </div>
</div>
<script>document.addEventListener('DOMContentLoaded',()=>{new bootstrap.Modal(document.getElementById('editAssignmentModal')).show();});</script>
<?php endif; ?>

<?php require_once 'inc/footer.php'; ?>