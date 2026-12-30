<?php
// ============================================================
// admin/route_plans.php — Route Plans Management
// Stage 17: Delivery, Logistics & Fleet
// ============================================================
$currentPage = 'route_plans';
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
        $rpId = (int)($_POST['rp_id'] ?? 0);
        $partnerId = (int)($_POST['partner_id'] ?? 0);
        $routeDate = $_POST['route_date'] ?? '';
        $routeName = trim($_POST['route_name'] ?? '');
        $startLocation = trim($_POST['start_location'] ?? '');
        $endLocation = trim($_POST['end_location'] ?? '');
        $estimatedDistanceKm = trim($_POST['estimated_distance_km'] ?? '');
        $estimatedDurationMinutes = (int)($_POST['estimated_duration_minutes'] ?? 0);
        $actualDistanceKm = trim($_POST['actual_distance_km'] ?? '');
        $actualDurationMinutes = (int)($_POST['actual_duration_minutes'] ?? 0);
        $status = $_POST['status'] ?? 'planned';
        $notes = trim($_POST['notes'] ?? '');
        $optimizedBy = $_SESSION['admin_id'] ?? $_SESSION['admin_auth_id'] ?? null;
        
        if (!$partnerId || !$routeDate || !$routeName) {
            $message = 'Partner, Route Date, and Route Name are required.';
            $messageType = 'danger';
        } else {
            try {
                if ($postAction === 'create') {
                    $stmt = $pdo->prepare("
                        INSERT INTO route_plans (partner_id, route_date, route_name, start_location, end_location, estimated_distance_km, estimated_duration_minutes, actual_distance_km, actual_duration_minutes, status, notes, optimized_by, created_at)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                    ");
                    $stmt->execute([$partnerId, $routeDate, $routeName, $startLocation, $endLocation, $estimatedDistanceKm ?: null, $estimatedDurationMinutes ?: null, $actualDistanceKm ?: null, $actualDurationMinutes ?: null, $status, $notes, $optimizedBy]);
                    $message = 'Route plan created successfully.';
                } else {
                    $stmt = $pdo->prepare("
                        UPDATE route_plans 
                        SET partner_id = ?, route_date = ?, route_name = ?, start_location = ?, end_location = ?, estimated_distance_km = ?, estimated_duration_minutes = ?, actual_distance_km = ?, actual_duration_minutes = ?, status = ?, notes = ?, optimized_by = ?
                        WHERE id = ?
                    ");
                    $stmt->execute([$partnerId, $routeDate, $routeName, $startLocation, $endLocation, $estimatedDistanceKm ?: null, $estimatedDurationMinutes ?: null, $actualDistanceKm ?: null, $actualDurationMinutes ?: null, $status, $notes, $optimizedBy, $rpId]);
                    $message = 'Route plan updated successfully.';
                }
                header("Location: route_plans.php");
                exit;
            } catch (PDOException $e) {
                $message = 'Error: ' . $e->getMessage();
                $messageType = 'danger';
            }
        }
    } elseif ($postAction === 'delete') {
        $rpId = (int)($_POST['rp_id'] ?? 0);
        try {
            $pdo->prepare("DELETE FROM route_plans WHERE id = ?")->execute([$rpId]);
            $message = 'Route plan deleted successfully.';
            header("Location: route_plans.php");
            exit;
        } catch (PDOException $e) {
            $message = 'Error: ' . $e->getMessage();
            $messageType = 'danger';
        }
    }
}

// Fetch route plans
$routePlans = [];
try {
    $routePlans = $pdo->query("
        SELECT rp.*, dp.name as partner_name, dp.phone as partner_phone, dp.vehicle_type,
               (SELECT COUNT(*) FROM route_plan_stops rps WHERE rps.route_plan_id = rp.id) as stop_count,
               (SELECT COUNT(*) FROM route_plan_stops rps WHERE rps.route_plan_id = rp.id AND rps.status = 'completed') as completed_stops
        FROM route_plans rp
        LEFT JOIN delivery_partners dp ON rp.partner_id = dp.id
        ORDER BY rp.route_date DESC, rp.created_at DESC
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {}

// Fetch partners for dropdown
$partners = [];
try {
    $partners = $pdo->query("SELECT id, name, phone, vehicle_type FROM delivery_partners WHERE status = 'active' ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {}

// Fetch route plan for view/edit
$viewRP = null;
$editRP = null;
if ($viewId > 0) {
    try {
        $stmt = $pdo->prepare("SELECT rp.*, dp.name as partner_name, dp.phone as partner_phone, dp.vehicle_type FROM route_plans rp LEFT JOIN delivery_partners dp ON rp.partner_id = dp.id WHERE rp.id = ?");
        $stmt->execute([$viewId]);
        $viewRP = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {}
}
if ($editId > 0) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM route_plans WHERE id = ?");
        $stmt->execute([$editId]);
        $editRP = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {}
}

// Fetch stops for view
$viewStops = [];
if ($viewId > 0) {
    try {
        $viewStops = $pdo->prepare("SELECT * FROM route_plan_stops WHERE route_plan_id = ? ORDER BY stop_order");
        $viewStops->execute([$viewId]);
        $viewStops = $viewStops->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {}
}

require_once 'inc/header.php';
?>
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2><i class="fas fa-map-marked-alt text-primary"></i> Route Plans</h2>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createRPModal">
            <i class="fas fa-plus me-1"></i> Create Route Plan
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
                            <th>Route Name</th>
                            <th>Date</th>
                            <th>Partner</th>
                            <th>Vehicle</th>
                            <th>Stops</th>
                            <th>Distance (km)</th>
                            <th>Duration (min)</th>
                            <th>Status</th>
                            <th>Optimized By</th>
                            <th>Created At</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($routePlans)): ?>
                            <tr><td colspan="12" class="text-center py-4 text-muted">No route plans found.</td></tr>
                        <?php else: ?>
                            <?php foreach ($routePlans as $r): ?>
                                <tr>
                                    <td>#<?= $r['id'] ?></td>
                                    <td><strong><?= htmlspecialchars($r['route_name']) ?></strong></td>
                                    <td><?= date('M j, Y', strtotime($r['route_date'])) ?></td>
                                    <td>
                                        <?= htmlspecialchars($r['partner_name'] ?? '—') ?>
                                        <br><small><?= htmlspecialchars($r['partner_phone'] ?? '') ?></small>
                                    </td>
                                    <td><?= htmlspecialchars($r['vehicle_type'] ?? '—') ?></td>
                                    <td>
                                        <span class="badge bg-<?= $r['completed_stops'] == $r['stop_count'] && $r['stop_count'] > 0 ? 'success' : 'info' ?>">
                                            <?= $r['completed_stops'] ?> / <?= $r['stop_count'] ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if ($r['actual_distance_km']): ?>
                                            <span class="text-success fw-bold"><?= $r['actual_distance_km'] ?></span>
                                            <small class="text-muted ms-1">(est: <?= $r['estimated_distance_km'] ?? '—' ?>)</small>
                                        <?php else: ?>
                                            <span class="text-muted"><?= $r['estimated_distance_km'] ?? '—' ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($r['actual_duration_minutes']): ?>
                                            <span class="text-success fw-bold"><?= $r['actual_duration_minutes'] ?></span>
                                            <small class="text-muted ms-1">(est: <?= $r['estimated_duration_minutes'] ?? '—' ?>)</small>
                                        <?php else: ?>
                                            <span class="text-muted"><?= $r['estimated_duration_minutes'] ?? '—' ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="badge bg-<?= match($r['status']) { 'planned' => 'secondary', 'in_progress' => 'primary', 'completed' => 'success', 'cancelled' => 'danger', default => 'secondary' } ?>">
                                            <?= ucfirst(str_replace('_', ' ', $r['status'])) ?>
                                        </span>
                                    </td>
                                    <td><small>#<?= $r['optimized_by'] ?? '—' ?></small></td>
                                    <td><small><?= date('M j, H:i', strtotime($r['created_at'])) ?></small></td>
                                    <td>
                                        <a href="?view=<?= $r['id'] ?>" class="btn btn-sm btn-outline-info"><i class="fas fa-eye"></i></a>
                                        <a href="?edit=<?= $r['id'] ?>" class="btn btn-sm btn-outline-primary"><i class="fas fa-edit"></i></a>
                                        <form method="POST" class="d-inline" onsubmit="return confirm('Delete this route plan?')">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="rp_id" value="<?= $r['id'] ?>">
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

<!-- Create Route Plan Modal -->
<div class="modal fade" id="createRPModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form method="POST" class="modal-content">
            <input type="hidden" name="action" value="create">
            <div class="modal-header">
                <h5 class="modal-title">Create Route Plan</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Delivery Partner *</label>
                        <select name="partner_id" class="form-select" required>
                            <option value="">Select Partner</option>
                            <?php foreach ($partners as $p): ?>
                                <option value="<?= $p['id'] ?>"><?= htmlspecialchars($p['name']) ?> (<?= htmlspecialchars($p['vehicle_type']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Route Date *</label>
                        <input type="date" name="route_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Route Name *</label>
                    <input type="text" name="route_name" class="form-control" placeholder="e.g., North Bangalore Morning Route" required>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Start Location</label>
                        <input type="text" name="start_location" class="form-control" placeholder="Warehouse / Depot address">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">End Location</label>
                        <input type="text" name="end_location" class="form-control" placeholder="Final destination / Return to warehouse">
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Estimated Distance (km)</label>
                        <input type="number" name="estimated_distance_km" class="form-control" placeholder="0.0" step="0.1">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Estimated Duration (minutes)</label>
                        <input type="number" name="estimated_duration_minutes" class="form-control" placeholder="0">
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select">
                        <option value="planned">Planned</option>
                        <option value="in_progress">In Progress</option>
                        <option value="completed">Completed</option>
                        <option value="cancelled">Cancelled</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">Notes</label>
                    <textarea name="notes" class="form-control" rows="2"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Create Route Plan</button>
            </div>
        </form>
    </div>
</div>

<?php if ($viewRP): ?>
<!-- View Route Plan Modal -->
<div class="modal fade" id="viewRPModal" tabindex="-1">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">View Route Plan #<?= $viewRP['id'] ?>: <?= htmlspecialchars($viewRP['route_name']) ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row mb-4">
                    <div class="col-md-3 mb-3">
                        <label class="form-label fw-bold">Partner</label>
                        <p><?= htmlspecialchars($viewRP['partner_name'] ?? '—') ?> (<?= htmlspecialchars($viewRP['vehicle_type'] ?? '—') ?>)</p>
                    </div>
                    <div class="col-md-3 mb-3">
                        <label class="form-label fw-bold">Date</label>
                        <p><?= date('M j, Y', strtotime($viewRP['route_date'])) ?></p>
                    </div>
                    <div class="col-md-3 mb-3">
                        <label class="form-label fw-bold">Status</label>
                        <p><span class="badge bg-<?= match($viewRP['status']) { 'planned' => 'secondary', 'in_progress' => 'primary', 'completed' => 'success', 'cancelled' => 'danger', default => 'secondary' } ?>"><?= ucfirst(str_replace('_', ' ', $viewRP['status'])) ?></span></p>
                    </div>
                    <div class="col-md-3 mb-3">
                        <label class="form-label fw-bold">Optimized By</label>
                        <p>Admin #<?= $viewRP['optimized_by'] ?? '—' ?></p>
                    </div>
                </div>
                <div class="row mb-4">
                    <div class="col-md-4 mb-3">
                        <label class="form-label fw-bold">Start Location</label>
                        <p><?= htmlspecialchars($viewRP['start_location'] ?? '—') ?></p>
                    </div>
                    <div class="col-md-4 mb-3">
                        <label class="form-label fw-bold">End Location</label>
                        <p><?= htmlspecialchars($viewRP['end_location'] ?? '—') ?></p>
                    </div>
                    <div class="col-md-4 mb-3">
                        <label class="form-label fw-bold">Distance / Duration</label>
                        <p>
                            <?php if ($viewRP['actual_distance_km']): ?>
                                Actual: <?= $viewRP['actual_distance_km'] ?> km / <?= $viewRP['actual_duration_minutes'] ?> min<br>
                                Est: <?= $viewRP['estimated_distance_km'] ?? '—' ?> km / <?= $viewRP['estimated_duration_minutes'] ?? '—' ?> min
                            <?php else: ?>
                                Est: <?= $viewRP['estimated_distance_km'] ?? '—' ?> km / <?= $viewRP['estimated_duration_minutes'] ?? '—' ?> min
                            <?php endif; ?>
                        </p>
                    </div>
                </div>
                <hr>
                <h6>Route Stops</h6>
                <?php if (empty($viewStops)): ?>
                    <p class="text-muted">No stops defined for this route.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm table-hover">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Order</th>
                                    <th>Customer</th>
                                    <th>Address</th>
                                    <th>ETA</th>
                                    <th>Status</th>
                                    <th>Actual Time</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($viewStops as $s): ?>
                                    <tr>
                                        <td><?= $s['stop_order'] ?></td>
                                        <td><code><?= htmlspecialchars($s['order_number'] ?? 'N/A') ?></code></td>
                                        <td><?= htmlspecialchars($s['customer_name'] ?? '—') ?></td>
                                        <td><?= htmlspecialchars($s['address'] ?? '—') ?></td>
                                        <td><?= $s['estimated_time'] ? date('H:i', strtotime($s['estimated_time'])) : '—' ?></td>
                                        <td><span class="badge bg-<?= match($s['status']) { 'pending' => 'secondary', 'in_progress' => 'primary', 'completed' => 'success', 'failed' => 'danger', 'skipped' => 'warning', default => 'secondary' } ?>"><?= ucfirst($s['status']) ?></span></td>
                                        <td><?= $s['actual_time'] ? date('H:i', strtotime($s['actual_time'])) : '—' ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
                <hr>
                <div class="mb-3">
                    <label class="form-label fw-bold">Notes</label>
                    <p><?= htmlspecialchars($viewRP['notes'] ?? '—') ?></p>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
<script>document.addEventListener('DOMContentLoaded',()=>{new bootstrap.Modal(document.getElementById('viewRPModal')).show();});</script>
<?php endif; ?>

<?php if ($editRP): ?>
<!-- Edit Route Plan Modal -->
<div class="modal fade" id="editRPModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form method="POST" class="modal-content">
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="rp_id" value="<?= $editRP['id'] ?>">
            <div class="modal-header">
                <h5 class="modal-title">Edit Route Plan</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Delivery Partner *</label>
                        <select name="partner_id" class="form-select" required>
                            <option value="">Select Partner</option>
                            <?php foreach ($partners as $p): ?>
                                <option value="<?= $p['id'] ?>" <?= $editRP['partner_id'] == $p['id'] ? 'selected' : '' ?>><?= htmlspecialchars($p['name']) ?> (<?= htmlspecialchars($p['vehicle_type']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Route Date *</label>
                        <input type="date" name="route_date" class="form-control" value="<?= date('Y-m-d', strtotime($editRP['route_date'])) ?>" required>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Route Name *</label>
                    <input type="text" name="route_name" class="form-control" value="<?= htmlspecialchars($editRP['route_name']) ?>" required>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Start Location</label>
                        <input type="text" name="start_location" class="form-control" value="<?= htmlspecialchars($editRP['start_location'] ?? '') ?>">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">End Location</label>
                        <input type="text" name="end_location" class="form-control" value="<?= htmlspecialchars($editRP['end_location'] ?? '') ?>">
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Estimated Distance (km)</label>
                        <input type="number" name="estimated_distance_km" class="form-control" value="<?= htmlspecialchars($editRP['estimated_distance_km'] ?? '') ?>" step="0.1">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Estimated Duration (minutes)</label>
                        <input type="number" name="estimated_duration_minutes" class="form-control" value="<?= htmlspecialchars($editRP['estimated_duration_minutes'] ?? '') ?>">
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select">
                        <option value="planned" <?= $editRP['status'] === 'planned' ? 'selected' : '' ?>>Planned</option>
                        <option value="in_progress" <?= $editRP['status'] === 'in_progress' ? 'selected' : '' ?>>In Progress</option>
                        <option value="completed" <?= $editRP['status'] === 'completed' ? 'selected' : '' ?>>Completed</option>
                        <option value="cancelled" <?= $editRP['status'] === 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">Notes</label>
                    <textarea name="notes" class="form-control" rows="2"><?= htmlspecialchars($editRP['notes'] ?? '') ?></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Changes</button>
            </div>
        </form>
    </div>
</div>
<script>document.addEventListener('DOMContentLoaded',()=>{new bootstrap.Modal(document.getElementById('editRPModal')).show();});</script>
<?php endif; ?>

<?php require_once 'inc/footer.php'; ?>