<?php
// ============================================================
// admin/delivery_status_events.php — Delivery Status Events
// Stage 17: Delivery, Logistics & Fleet
// ============================================================
$currentPage = 'delivery_status_events';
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
        $eventId = (int)($_POST['event_id'] ?? 0);
        $assignmentId = (int)($_POST['assignment_id'] ?? 0);
        $status = $_POST['status'] ?? '';
        $location = trim($_POST['location'] ?? '');
        $latitude = trim($_POST['latitude'] ?? '');
        $longitude = trim($_POST['longitude'] ?? '');
        $notes = trim($_POST['notes'] ?? '');
        $recordedBy = $_SESSION['admin_id'] ?? $_SESSION['admin_auth_id'] ?? null;
        
        if (!$assignmentId || !$status) {
            $message = 'Assignment and Status are required.';
            $messageType = 'danger';
        } else {
            try {
                if ($postAction === 'create') {
                    $stmt = $pdo->prepare("
                        INSERT INTO delivery_status_events (assignment_id, status, location, latitude, longitude, notes, recorded_by, recorded_at)
                        VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
                    ");
                    $stmt->execute([$assignmentId, $status, $location, $latitude ?: null, $longitude ?: null, $notes, $recordedBy]);
                    $message = 'Status event recorded successfully.';
                } else {
                    $stmt = $pdo->prepare("
                        UPDATE delivery_status_events 
                        SET assignment_id = ?, status = ?, location = ?, latitude = ?, longitude = ?, notes = ?, recorded_by = ?
                        WHERE id = ?
                    ");
                    $stmt->execute([$assignmentId, $status, $location, $latitude ?: null, $longitude ?: null, $notes, $recordedBy, $eventId]);
                    $message = 'Status event updated successfully.';
                }
                header("Location: delivery_status_events.php");
                exit;
            } catch (PDOException $e) {
                $message = 'Error: ' . $e->getMessage();
                $messageType = 'danger';
            }
        }
    } elseif ($postAction === 'delete') {
        $eventId = (int)($_POST['event_id'] ?? 0);
        try {
            $pdo->prepare("DELETE FROM delivery_status_events WHERE id = ?")->execute([$eventId]);
            $message = 'Status event deleted successfully.';
            header("Location: delivery_status_events.php");
            exit;
        } catch (PDOException $e) {
            $message = 'Error: ' . $e->getMessage();
            $messageType = 'danger';
        }
    }
}

// Fetch events
$events = [];
try {
    $events = $pdo->query("
        SELECT dse.*, da.id as assignment_id, o.order_number, o.customer_name, dp.name as partner_name
        FROM delivery_status_events dse
        LEFT JOIN delivery_assignments da ON dse.assignment_id = da.id
        LEFT JOIN orders o ON da.order_id = o.id
        LEFT JOIN delivery_partners dp ON da.partner_id = dp.id
        ORDER BY dse.recorded_at DESC
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {}

// Fetch assignments for dropdown
$assignments = [];
try {
    $assignments = $pdo->query("
        SELECT da.id, o.order_number, o.customer_name, dp.name as partner_name
        FROM delivery_assignments da
        LEFT JOIN orders o ON da.order_id = o.id
        LEFT JOIN delivery_partners dp ON da.partner_id = dp.id
        ORDER BY da.created_at DESC
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {}

// Fetch event for edit
$editEvent = null;
if ($editId > 0) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM delivery_status_events WHERE id = ?");
        $stmt->execute([$editId]);
        $editEvent = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {}
}

require_once 'inc/header.php';
?>
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2><i class="fas fa-history text-primary"></i> Delivery Status Events</h2>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createEventModal">
            <i class="fas fa-plus me-1"></i> Record Event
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
                            <th>Status</th>
                            <th>Location</th>
                            <th>Coordinates</th>
                            <th>Notes</th>
                            <th>Recorded By</th>
                            <th>Recorded At</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($events)): ?>
                            <tr><td colspan="12" class="text-center py-4 text-muted">No status events found.</td></tr>
                        <?php else: ?>
                            <?php foreach ($events as $e): ?>
                                <tr>
                                    <td>#<?= $e['id'] ?></td>
                                    <td><code><?= htmlspecialchars($e['assignment_id'] ?? 'N/A') ?></code></td>
                                    <td><code><?= htmlspecialchars($e['order_number'] ?? 'N/A') ?></code></td>
                                    <td><?= htmlspecialchars($e['customer_name'] ?? '—') ?></td>
<td>
                                        <?php
                                        $statusClass = match($e['status']) {
                                            'assigned' => 'primary',
                                            'picked_up' => 'info',
                                            'in_transit' => 'warning',
                                            'delivered' => 'success',
                                            'failed' => 'danger',
                                            'attempted' => 'warning',
                                            'returned' => 'secondary',
                                            default => 'secondary'
                                        };
                                        ?>
                                        <span class="badge bg-<?= $statusClass ?>">
                                            <?= ucfirst(str_replace('_', ' ', htmlspecialchars($e['status']))) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if ($e['latitude'] && $e['longitude']): ?>
                                            <small><?= htmlspecialchars($e['latitude']) ?>, <?= htmlspecialchars($e['longitude']) ?></small>
                                            <a href="https://maps.google.com/?q=<?= urlencode($e['latitude'].','.$e['longitude']) ?>" target="_blank" class="btn btn-sm btn-outline-secondary ms-1" title="View on Map"><i class="fas fa-map-marker-alt"></i></a>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><small><?= htmlspecialchars($e['notes'] ?? '—') ?></small></td>
                                    <td><small>#<?= $e['recorded_by'] ?? '—' ?></small></td>
                                    <td><small><?= date('M j, H:i', strtotime($e['recorded_at'])) ?></small></td>
                                    <td>
                                        <a href="?edit=<?= $e['id'] ?>" class="btn btn-sm btn-outline-primary"><i class="fas fa-edit"></i></a>
                                        <form method="POST" class="d-inline" onsubmit="return confirm('Delete this event?')">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="event_id" value="<?= $e['id'] ?>">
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

<!-- Create Event Modal -->
<div class="modal fade" id="createEventModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form method="POST" class="modal-content">
            <input type="hidden" name="action" value="create">
            <div class="modal-header">
                <h5 class="modal-title">Record Status Event</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Delivery Assignment *</label>
                    <select name="assignment_id" class="form-select" required>
                        <option value="">Select Assignment</option>
                        <?php foreach ($assignments as $a): ?>
                            <option value="<?= $a['id'] ?>">#<?= $a['id'] ?> - Order: <?= htmlspecialchars($a['order_number']) ?> - <?= htmlspecialchars($a['customer_name']) ?> (<?= htmlspecialchars($a['partner_name']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">Status *</label>
                    <select name="status" class="form-select" required>
                        <option value="assigned">Assigned</option>
                        <option value="picked_up">Picked Up</option>
                        <option value="in_transit">In Transit</option>
                        <option value="attempted">Delivery Attempted</option>
                        <option value="delivered">Delivered</option>
                        <option value="failed">Failed</option>
                        <option value="returned">Returned</option>
                    </select>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Location</label>
                        <input type="text" name="location" class="form-control" placeholder="e.g., Warehouse A, Customer Address">
                    </div>
                    <div class="col-md-3 mb-3">
                        <label class="form-label">Latitude</label>
                        <input type="text" name="latitude" class="form-control" placeholder="12.9716" step="any">
                    </div>
                    <div class="col-md-3 mb-3">
                        <label class="form-label">Longitude</label>
                        <input type="text" name="longitude" class="form-control" placeholder="77.5946" step="any">
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Notes</label>
                    <textarea name="notes" class="form-control" rows="3"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Record Event</button>
            </div>
        </form>
    </div>
</div>

<?php if ($editEvent): ?>
<!-- Edit Event Modal -->
<div class="modal fade" id="editEventModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form method="POST" class="modal-content">
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="event_id" value="<?= $editEvent['id'] ?>">
            <div class="modal-header">
                <h5 class="modal-title">Edit Status Event</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Delivery Assignment *</label>
                    <select name="assignment_id" class="form-select" required>
                        <option value="">Select Assignment</option>
                        <?php foreach ($assignments as $a): ?>
                            <option value="<?= $a['id'] ?>" <?= $editEvent['assignment_id'] == $a['id'] ? 'selected' : '' ?>>#<?= $a['id'] ?> - Order: <?= htmlspecialchars($a['order_number']) ?> - <?= htmlspecialchars($a['customer_name']) ?> (<?= htmlspecialchars($a['partner_name']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">Status *</label>
                    <select name="status" class="form-select" required>
                        <option value="assigned" <?= $editEvent['status'] === 'assigned' ? 'selected' : '' ?>>Assigned</option>
                        <option value="picked_up" <?= $editEvent['status'] === 'picked_up' ? 'selected' : '' ?>>Picked Up</option>
                        <option value="in_transit" <?= $editEvent['status'] === 'in_transit' ? 'selected' : '' ?>>In Transit</option>
                        <option value="attempted" <?= $editEvent['status'] === 'attempted' ? 'selected' : '' ?>>Delivery Attempted</option>
                        <option value="delivered" <?= $editEvent['status'] === 'delivered' ? 'selected' : '' ?>>Delivered</option>
                        <option value="failed" <?= $editEvent['status'] === 'failed' ? 'selected' : '' ?>>Failed</option>
                        <option value="returned" <?= $editEvent['status'] === 'returned' ? 'selected' : '' ?>>Returned</option>
                    </select>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Location</label>
                        <input type="text" name="location" class="form-control" value="<?= htmlspecialchars($editEvent['location'] ?? '') ?>" placeholder="e.g., Warehouse A, Customer Address">
                    </div>
                    <div class="col-md-3 mb-3">
                        <label class="form-label">Latitude</label>
                        <input type="text" name="latitude" class="form-control" value="<?= htmlspecialchars($editEvent['latitude'] ?? '') ?>" placeholder="12.9716" step="any">
                    </div>
                    <div class="col-md-3 mb-3">
                        <label class="form-label">Longitude</label>
                        <input type="text" name="longitude" class="form-control" value="<?= htmlspecialchars($editEvent['longitude'] ?? '') ?>" placeholder="77.5946" step="any">
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Notes</label>
                    <textarea name="notes" class="form-control" rows="3"><?= htmlspecialchars($editEvent['notes'] ?? '') ?></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Changes</button>
            </div>
        </form>
    </div>
</div>
<script>document.addEventListener('DOMContentLoaded',()=>{new bootstrap.Modal(document.getElementById('editEventModal')).show();});</script>
<?php endif; ?>

<?php require_once 'inc/footer.php'; ?>