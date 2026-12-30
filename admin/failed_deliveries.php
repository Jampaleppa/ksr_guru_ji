<?php
// ============================================================
// admin/failed_deliveries.php — Failed Delivery Management
// Stage 17: Delivery, Logistics & Fleet
// ============================================================
$currentPage = 'failed_deliveries';
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once 'inc/auth_check.php';
require_once '../config.php';
require_once 'inc/functions.php';

$pdo = getDBConnection();
$message = '';
$messageType = 'success';
$action = $_GET['action'] ?? 'list';
$viewId = (int)($_GET['view'] ?? 0);
$editId = (int)($_GET['edit'] ?? 0);

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postAction = $_POST['action'] ?? '';
    
    if ($postAction === 'create' || $postAction === 'update') {
        $fdId = (int)($_POST['fd_id'] ?? 0);
        $assignmentId = (int)($_POST['assignment_id'] ?? 0);
        $failureReason = trim($_POST['failure_reason'] ?? '');
        $failureDetails = trim($_POST['failure_details'] ?? '');
        $reattemptScheduled = $_POST['reattempt_scheduled'] ?? '';
        $resolutionAction = trim($_POST['resolution_action'] ?? '');
        $resolutionNotes = trim($_POST['resolution_notes'] ?? '');
        $resolved = isset($_POST['resolved']) ? 1 : 0;
        $resolvedBy = $resolved ? ($_SESSION['admin_id'] ?? $_SESSION['admin_auth_id'] ?? null) : null;
        $resolvedAt = $resolved ? date('Y-m-d H:i:s') : null;
        
        if (!$assignmentId || !$failureReason) {
            $message = 'Assignment and Failure Reason are required.';
            $messageType = 'danger';
        } else {
            try {
                if ($postAction === 'create') {
                    $stmt = $pdo->prepare("
                        INSERT INTO failed_deliveries (assignment_id, failure_reason, failure_details, reattempt_scheduled, resolution_action, resolution_notes, resolved, resolved_by, resolved_at, created_at)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                    ");
                    $stmt->execute([$assignmentId, $failureReason, $failureDetails, $reattemptScheduled ?: null, $resolutionAction, $resolutionNotes, $resolved, $resolvedBy, $resolvedAt]);
                    $message = 'Failed delivery recorded successfully.';
                } else {
                    $stmt = $pdo->prepare("
                        UPDATE failed_deliveries 
                        SET assignment_id = ?, failure_reason = ?, failure_details = ?, reattempt_scheduled = ?, resolution_action = ?, resolution_notes = ?, resolved = ?, resolved_by = ?, resolved_at = ?
                        WHERE id = ?
                    ");
                    $stmt->execute([$assignmentId, $failureReason, $failureDetails, $reattemptScheduled ?: null, $resolutionAction, $resolutionNotes, $resolved, $resolvedBy, $resolvedAt, $fdId]);
                    $message = 'Failed delivery updated successfully.';
                }
                header("Location: failed_deliveries.php");
                exit;
            } catch (PDOException $e) {
                $message = 'Error: ' . $e->getMessage();
                $messageType = 'danger';
            }
        }
    } elseif ($postAction === 'delete') {
        $fdId = (int)($_POST['fd_id'] ?? 0);
        try {
            $pdo->prepare("DELETE FROM failed_deliveries WHERE id = ?")->execute([$fdId]);
            $message = 'Failed delivery record deleted successfully.';
            header("Location: failed_deliveries.php");
            exit;
        } catch (PDOException $e) {
            $message = 'Error: ' . $e->getMessage();
            $messageType = 'danger';
        }
    }
}

// Fetch failed deliveries
$failedDeliveries = [];
try {
    $failedDeliveries = $pdo->query("
        SELECT fd.*, da.id as assignment_id, o.order_number, o.customer_name, dp.name as partner_name
        FROM failed_deliveries fd
        LEFT JOIN delivery_assignments da ON fd.assignment_id = da.id
        LEFT JOIN orders o ON da.order_id = o.id
        LEFT JOIN delivery_partners dp ON da.partner_id = dp.id
        ORDER BY fd.created_at DESC
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {}

// Fetch assignments for dropdown
$assignments = [];
try {
    $assignments = $pdo->query("
        SELECT da.id, o.order_number, o.customer_name, dp.name as partner_name, da.status
        FROM delivery_assignments da
        LEFT JOIN orders o ON da.order_id = o.id
        LEFT JOIN delivery_partners dp ON da.partner_id = dp.id
        WHERE da.status IN ('failed', 'attempted', 'in_transit', 'picked_up')
        ORDER BY da.created_at DESC
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {}

// Fetch failed delivery for view/edit
$viewFD = null;
$editFD = null;
if ($viewId > 0) {
    try {
        $stmt = $pdo->prepare("SELECT fd.*, da.id as assignment_id, o.order_number, o.customer_name, dp.name as partner_name FROM failed_deliveries fd LEFT JOIN delivery_assignments da ON fd.assignment_id = da.id LEFT JOIN orders o ON da.order_id = o.id LEFT JOIN delivery_partners dp ON da.partner_id = dp.id WHERE fd.id = ?");
        $stmt->execute([$viewId]);
        $viewFD = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {}
}
if ($editId > 0) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM failed_deliveries WHERE id = ?");
        $stmt->execute([$editId]);
        $editFD = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {}
}

require_once 'inc/header.php';
?>
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2><i class="fas fa-exclamation-triangle text-danger"></i> Failed Deliveries</h2>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createFDModal">
            <i class="fas fa-plus me-1"></i> Record Failed Delivery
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
                            <th>Assignment</th>
                            <th>Order</th>
                            <th>Customer</th>
                            <th>Partner</th>
                            <th>Failure Reason</th>
                            <th>Reattempt Scheduled</th>
                            <th>Resolved</th>
                            <th>Resolved By</th>
                            <th>Resolved At</th>
                            <th>Created At</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($failedDeliveries)): ?>
                            <tr><td colspan="12" class="text-center py-4 text-muted">No failed delivery records found.</td></tr>
                        <?php else: ?>
                            <?php foreach ($failedDeliveries as $f): ?>
                                <tr class="<?= $f['resolved'] ? 'table-success' : '' ?>">
                                    <td>#<?= $f['id'] ?></td>
                                    <td><code><?= htmlspecialchars($f['assignment_id'] ?? 'N/A') ?></code></td>
                                    <td><code><?= htmlspecialchars($f['order_number'] ?? 'N/A') ?></code></td>
                                    <td><?= htmlspecialchars($f['customer_name'] ?? '—') ?></td>
                                    <td><?= htmlspecialchars($f['partner_name'] ?? '—') ?></td>
                                    <td>
                                        <span class="badge bg-danger"><?= htmlspecialchars($f['failure_reason']) ?></span>
                                        <?php if ($f['failure_details']): ?>
                                            <br><small class="text-muted"><?= htmlspecialchars($f['failure_details']) ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($f['reattempt_scheduled']): ?>
                                            <span class="text-primary fw-bold"><?= date('M j, H:i', strtotime($f['reattempt_scheduled'])) ?></span>
                                        <?php else: ?>
                                            <span class="text-muted">Not scheduled</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($f['resolved']): ?>
                                            <span class="badge bg-success">Resolved</span>
                                        <?php else: ?>
                                            <span class="badge bg-warning text-dark">Pending</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><small>#<?= $f['resolved_by'] ?? '—' ?></small></td>
                                    <td><small><?= $f['resolved_at'] ? date('M j, H:i', strtotime($f['resolved_at'])) : '—' ?></small></td>
                                    <td><small><?= date('M j, H:i', strtotime($f['created_at'])) ?></small></td>
                                    <td>
                                        <a href="?view=<?= $f['id'] ?>" class="btn btn-sm btn-outline-info"><i class="fas fa-eye"></i></a>
                                        <a href="?edit=<?= $f['id'] ?>" class="btn btn-sm btn-outline-primary"><i class="fas fa-edit"></i></a>
                                        <form method="POST" class="d-inline" onsubmit="return confirm('Delete this record?')">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="fd_id" value="<?= $f['id'] ?>">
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

<!-- Create Failed Delivery Modal -->
<div class="modal fade" id="createFDModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form method="POST" class="modal-content">
            <input type="hidden" name="action" value="create">
            <div class="modal-header">
                <h5 class="modal-title">Record Failed Delivery</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Delivery Assignment *</label>
                    <select name="assignment_id" class="form-select" required>
                        <option value="">Select Assignment</option>
                        <?php foreach ($assignments as $a): ?>
                            <option value="<?= $a['id'] ?>">#<?= $a['id'] ?> - Order: <?= htmlspecialchars($a['order_number']) ?> - <?= htmlspecialchars($a['customer_name']) ?> (<?= htmlspecialchars($a['partner_name']) ?>) [<?= ucfirst($a['status']) ?>]</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">Failure Reason *</label>
                    <select name="failure_reason" class="form-select" required>
                        <option value="">Select Reason</option>
                        <option value="customer_unavailable">Customer Unavailable</option>
                        <option value="address_not_found">Address Not Found</option>
                        <option value="refused_delivery">Refused Delivery</option>
                        <option value="damaged_goods">Damaged Goods</option>
                        <option value="payment_issue">Payment Issue</option>
                        <option value="vehicle_breakdown">Vehicle Breakdown</option>
                        <option value="weather_conditions">Weather Conditions</option>
                        <option value="access_denied">Access Denied (Gated Community)</option>
                        <option value="wrong_items">Wrong Items</option>
                        <option value="other">Other</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">Failure Details</label>
                    <textarea name="failure_details" class="form-control" rows="3" placeholder="Additional details about the failure"></textarea>
                </div>
                <div class="mb-3">
                    <label class="form-label">Reattempt Scheduled</label>
                    <input type="datetime-local" name="reattempt_scheduled" class="form-control">
                </div>
                <div class="mb-3">
                    <label class="form-label">Resolution Action</label>
                    <select name="resolution_action" class="form-select">
                        <option value="">Select Action</option>
                        <option value="reattempt">Reattempt Delivery</option>
                        <option value="reschedule">Reschedule</option>
                        <option value="return_to_warehouse">Return to Warehouse</option>
                        <option value="customer_pickup">Customer Pickup</option>
                        <option value="refund_issued">Refund Issued</option>
                        <option value="replacement_sent">Replacement Sent</option>
                        <option value="escalated">Escalated to Manager</option>
                        <option value="other">Other</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">Resolution Notes</label>
                    <textarea name="resolution_notes" class="form-control" rows="2"></textarea>
                </div>
                <div class="mb-3 form-check">
                    <input type="checkbox" name="resolved" class="form-check-input" id="resolvedCheck">
                    <label class="form-check-label" for="resolvedCheck">Mark as Resolved</label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Record Failed Delivery</button>
            </div>
        </form>
    </div>
</div>

<?php if ($viewFD): ?>
<!-- View Failed Delivery Modal -->
<div class="modal fade" id="viewFDModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">View Failed Delivery #<?= $viewFD['id'] ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label fw-bold">Assignment</label>
                        <p>#<?= $viewFD['assignment_id'] ?> - Order: <?= htmlspecialchars($viewFD['order_number'] ?? 'N/A') ?></p>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label fw-bold">Partner</label>
                        <p><?= htmlspecialchars($viewFD['partner_name'] ?? '—') ?></p>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label fw-bold">Customer</label>
                        <p><?= htmlspecialchars($viewFD['customer_name'] ?? '—') ?></p>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label fw-bold">Failure Reason</label>
                        <p><span class="badge bg-danger"><?= htmlspecialchars($viewFD['failure_reason']) ?></span></p>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label fw-bold">Failure Details</label>
                        <p><?= htmlspecialchars($viewFD['failure_details'] ?? '—') ?></p>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label fw-bold">Reattempt Scheduled</label>
                        <p><?= $viewFD['reattempt_scheduled'] ? date('M j, Y H:i', strtotime($viewFD['reattempt_scheduled'])) : 'Not scheduled' ?></p>
                    </div>
                </div>
                <hr>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label fw-bold">Resolution Action</label>
                        <p><?= htmlspecialchars($viewFD['resolution_action'] ?? '—') ?></p>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label fw-bold">Status</label>
                        <p>
                            <?php if ($viewFD['resolved']): ?>
                                <span class="badge bg-success">Resolved</span>
                            <?php else: ?>
                                <span class="badge bg-warning text-dark">Pending</span>
                            <?php endif; ?>
                        </p>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label fw-bold">Resolved By</label>
                        <p>Admin #<?= $viewFD['resolved_by'] ?? '—' ?></p>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label fw-bold">Resolved At</label>
                        <p><?= $viewFD['resolved_at'] ? date('M j, Y H:i', strtotime($viewFD['resolved_at'])) : '—' ?></p>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-bold">Resolution Notes</label>
                    <p><?= htmlspecialchars($viewFD['resolution_notes'] ?? '—') ?></p>
                </div>
                <hr>
                <div class="mb-3">
                    <label class="form-label fw-bold">Recorded At</label>
                    <p><?= date('M j, Y H:i', strtotime($viewFD['created_at'])) ?></p>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
<script>document.addEventListener('DOMContentLoaded',()=>{new bootstrap.Modal(document.getElementById('viewFDModal')).show();});</script>
<?php endif; ?>

<?php if ($editFD): ?>
<!-- Edit Failed Delivery Modal -->
<div class="modal fade" id="editFDModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form method="POST" class="modal-content">
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="fd_id" value="<?= $editFD['id'] ?>">
            <div class="modal-header">
                <h5 class="modal-title">Edit Failed Delivery</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Delivery Assignment *</label>
                    <select name="assignment_id" class="form-select" required>
                        <option value="">Select Assignment</option>
                        <?php foreach ($assignments as $a): ?>
                            <option value="<?= $a['id'] ?>" <?= $editFD['assignment_id'] == $a['id'] ? 'selected' : '' ?>>#<?= $a['id'] ?> - Order: <?= htmlspecialchars($a['order_number']) ?> - <?= htmlspecialchars($a['customer_name']) ?> (<?= htmlspecialchars($a['partner_name']) ?>) [<?= ucfirst($a['status']) ?>]</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">Failure Reason *</label>
                    <select name="failure_reason" class="form-select" required>
                        <option value="customer_unavailable" <?= $editFD['failure_reason'] === 'customer_unavailable' ? 'selected' : '' ?>>Customer Unavailable</option>
                        <option value="address_not_found" <?= $editFD['failure_reason'] === 'address_not_found' ? 'selected' : '' ?>>Address Not Found</option>
                        <option value="refused_delivery" <?= $editFD['failure_reason'] === 'refused_delivery' ? 'selected' : '' ?>>Refused Delivery</option>
                        <option value="damaged_goods" <?= $editFD['failure_reason'] === 'damaged_goods' ? 'selected' : '' ?>>Damaged Goods</option>
                        <option value="payment_issue" <?= $editFD['failure_reason'] === 'payment_issue' ? 'selected' : '' ?>>Payment Issue</option>
                        <option value="vehicle_breakdown" <?= $editFD['failure_reason'] === 'vehicle_breakdown' ? 'selected' : '' ?>>Vehicle Breakdown</option>
                        <option value="weather_conditions" <?= $editFD['failure_reason'] === 'weather_conditions' ? 'selected' : '' ?>>Weather Conditions</option>
                        <option value="access_denied" <?= $editFD['failure_reason'] === 'access_denied' ? 'selected' : '' ?>>Access Denied (Gated Community)</option>
                        <option value="wrong_items" <?= $editFD['failure_reason'] === 'wrong_items' ? 'selected' : '' ?>>Wrong Items</option>
                        <option value="other" <?= $editFD['failure_reason'] === 'other' ? 'selected' : '' ?>>Other</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">Failure Details</label>
                    <textarea name="failure_details" class="form-control" rows="3"><?= htmlspecialchars($editFD['failure_details'] ?? '') ?></textarea>
                </div>
                <div class="mb-3">
                    <label class="form-label">Reattempt Scheduled</label>
                    <input type="datetime-local" name="reattempt_scheduled" class="form-control" value="<?= $editFD['reattempt_scheduled'] ? date('Y-m-d\TH:i', strtotime($editFD['reattempt_scheduled'])) : '' ?>">
                </div>
                <div class="mb-3">
                    <label class="form-label">Resolution Action</label>
                    <select name="resolution_action" class="form-select">
                        <option value="">Select Action</option>
                        <option value="reattempt" <?= $editFD['resolution_action'] === 'reattempt' ? 'selected' : '' ?>>Reattempt Delivery</option>
                        <option value="reschedule" <?= $editFD['resolution_action'] === 'reschedule' ? 'selected' : '' ?>>Reschedule</option>
                        <option value="return_to_warehouse" <?= $editFD['resolution_action'] === 'return_to_warehouse' ? 'selected' : '' ?>>Return to Warehouse</option>
                        <option value="customer_pickup" <?= $editFD['resolution_action'] === 'customer_pickup' ? 'selected' : '' ?>>Customer Pickup</option>
                        <option value="refund_issued" <?= $editFD['resolution_action'] === 'refund_issued' ? 'selected' : '' ?>>Refund Issued</option>
                        <option value="replacement_sent" <?= $editFD['resolution_action'] === 'replacement_sent' ? 'selected' : '' ?>>Replacement Sent</option>
                        <option value="escalated" <?= $editFD['resolution_action'] === 'escalated' ? 'selected' : '' ?>>Escalated to Manager</option>
                        <option value="other" <?= $editFD['resolution_action'] === 'other' ? 'selected' : '' ?>>Other</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">Resolution Notes</label>
                    <textarea name="resolution_notes" class="form-control" rows="2"><?= htmlspecialchars($editFD['resolution_notes'] ?? '') ?></textarea>
                </div>
                <div class="mb-3 form-check">
                    <input type="checkbox" name="resolved" class="form-check-input" id="resolvedCheck" <?= $editFD['resolved'] ? 'checked' : '' ?>>
                    <label class="form-check-label" for="resolvedCheck">Mark as Resolved</label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Changes</button>
            </div>
        </form>
    </div>
</div>
<script>document.addEventListener('DOMContentLoaded',()=>{new bootstrap.Modal(document.getElementById('editFDModal')).show();});</script>
<?php endif; ?>

<?php require_once 'inc/footer.php'; ?>