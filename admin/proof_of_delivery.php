<?php
// ============================================================
// admin/proof_of_delivery.php — Proof of Delivery Records
// Stage 17: Delivery, Logistics & Fleet
// ============================================================
$currentPage = 'proof_of_delivery';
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
        $podId = (int)($_POST['pod_id'] ?? 0);
        $assignmentId = (int)($_POST['assignment_id'] ?? 0);
        $recipientName = trim($_POST['recipient_name'] ?? '');
        $recipientPhone = trim($_POST['recipient_phone'] ?? '');
        $signatureData = trim($_POST['signature_data'] ?? '');
        $photoUrl = trim($_POST['photo_url'] ?? '');
        $deliveryLatitude = trim($_POST['delivery_latitude'] ?? '');
        $deliveryLongitude = trim($_POST['delivery_longitude'] ?? '');
        $deliveryAddress = trim($_POST['delivery_address'] ?? '');
        $notes = trim($_POST['notes'] ?? '');
        $verifiedBy = $_SESSION['admin_id'] ?? $_SESSION['admin_auth_id'] ?? null;
        
        if (!$assignmentId || !$recipientName) {
            $message = 'Assignment and Recipient Name are required.';
            $messageType = 'danger';
        } else {
            try {
                if ($postAction === 'create') {
                    $stmt = $pdo->prepare("
                        INSERT INTO proof_of_delivery (assignment_id, recipient_name, recipient_phone, signature_data, photo_url, delivery_latitude, delivery_longitude, delivery_address, notes, verified_by, delivered_at)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                    ");
                    $stmt->execute([$assignmentId, $recipientName, $recipientPhone, $signatureData, $photoUrl, $deliveryLatitude ?: null, $deliveryLongitude ?: null, $deliveryAddress, $notes, $verifiedBy]);
                    $message = 'Proof of delivery recorded successfully.';
                } else {
                    $stmt = $pdo->prepare("
                        UPDATE proof_of_delivery 
                        SET assignment_id = ?, recipient_name = ?, recipient_phone = ?, signature_data = ?, photo_url = ?, delivery_latitude = ?, delivery_longitude = ?, delivery_address = ?, notes = ?, verified_by = ?
                        WHERE id = ?
                    ");
                    $stmt->execute([$assignmentId, $recipientName, $recipientPhone, $signatureData, $photoUrl, $deliveryLatitude ?: null, $deliveryLongitude ?: null, $deliveryAddress, $notes, $verifiedBy, $podId]);
                    $message = 'Proof of delivery updated successfully.';
                }
                header("Location: proof_of_delivery.php");
                exit;
            } catch (PDOException $e) {
                $message = 'Error: ' . $e->getMessage();
                $messageType = 'danger';
            }
        }
    } elseif ($postAction === 'delete') {
        $podId = (int)($_POST['pod_id'] ?? 0);
        try {
            $pdo->prepare("DELETE FROM proof_of_delivery WHERE id = ?")->execute([$podId]);
            $message = 'Proof of delivery deleted successfully.';
            header("Location: proof_of_delivery.php");
            exit;
        } catch (PDOException $e) {
            $message = 'Error: ' . $e->getMessage();
            $messageType = 'danger';
        }
    }
}

// Fetch POD records
$pods = [];
try {
    $pods = $pdo->query("
        SELECT pod.*, da.id as assignment_id, o.order_number, o.customer_name, dp.name as partner_name
        FROM proof_of_delivery pod
        LEFT JOIN delivery_assignments da ON pod.assignment_id = da.id
        LEFT JOIN orders o ON da.order_id = o.id
        LEFT JOIN delivery_partners dp ON da.partner_id = dp.id
        ORDER BY pod.delivered_at DESC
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
        WHERE da.status IN ('delivered', 'in_transit', 'picked_up')
        ORDER BY da.created_at DESC
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {}

// Fetch POD for view/edit
$viewPod = null;
$editPod = null;
if ($viewId > 0) {
    try {
        $stmt = $pdo->prepare("SELECT pod.*, da.id as assignment_id, o.order_number, o.customer_name, dp.name as partner_name FROM proof_of_delivery pod LEFT JOIN delivery_assignments da ON pod.assignment_id = da.id LEFT JOIN orders o ON da.order_id = o.id LEFT JOIN delivery_partners dp ON da.partner_id = dp.id WHERE pod.id = ?");
        $stmt->execute([$viewId]);
        $viewPod = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {}
}
if ($editId > 0) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM proof_of_delivery WHERE id = ?");
        $stmt->execute([$editId]);
        $editPod = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {}
}

require_once 'inc/header.php';
?>
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2><i class="fas fa-signature text-primary"></i> Proof of Delivery</h2>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createPodModal">
            <i class="fas fa-plus me-1"></i> Record POD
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
                            <th>Recipient</th>
                            <th>Signature</th>
                            <th>Photo</th>
                            <th>Location</th>
                            <th>Delivered At</th>
                            <th>Verified By</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($pods)): ?>
                            <tr><td colspan="12" class="text-center py-4 text-muted">No proof of delivery records found.</td></tr>
                        <?php else: ?>
                            <?php foreach ($pods as $p): ?>
                                <tr>
                                    <td>#<?= $p['id'] ?></td>
                                    <td><code><?= htmlspecialchars($p['assignment_id'] ?? 'N/A') ?></code></td>
                                    <td><code><?= htmlspecialchars($p['order_number'] ?? 'N/A') ?></code></td>
                                    <td><?= htmlspecialchars($p['customer_name'] ?? '—') ?></td>
                                    <td><?= htmlspecialchars($p['partner_name'] ?? '—') ?></td>
                                    <td><strong><?= htmlspecialchars($p['recipient_name']) ?></strong><br><small><?= htmlspecialchars($p['recipient_phone'] ?? '—') ?></small></td>
                                    <td>
                                        <?php if ($p['signature_data']): ?>
                                            <button class="btn btn-sm btn-outline-primary" onclick="showSignature('<?= addslashes($p['signature_data']) ?>')"><i class="fas fa-signature"></i> View</button>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($p['photo_url']): ?>
                                            <a href="<?= htmlspecialchars($p['photo_url']) ?>" target="_blank" class="btn btn-sm btn-outline-secondary"><i class="fas fa-image"></i> View</a>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($p['delivery_latitude'] && $p['delivery_longitude']): ?>
                                            <small><?= htmlspecialchars($p['delivery_latitude']) ?>, <?= htmlspecialchars($p['delivery_longitude']) ?></small>
                                            <a href="https://maps.google.com/?q=<?= urlencode($p['delivery_latitude'].','.$p['delivery_longitude']) ?>" target="_blank" class="btn btn-sm btn-outline-secondary ms-1"><i class="fas fa-map-marker-alt"></i></a>
                                        <?php else: ?>
                                            <small class="text-muted"><?= htmlspecialchars($p['delivery_address'] ?? '—') ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td><small><?= date('M j, H:i', strtotime($p['delivered_at'])) ?></small></td>
                                    <td><small>#<?= $p['verified_by'] ?? '—' ?></small></td>
                                    <td>
                                        <a href="?view=<?= $p['id'] ?>" class="btn btn-sm btn-outline-info"><i class="fas fa-eye"></i></a>
                                        <a href="?edit=<?= $p['id'] ?>" class="btn btn-sm btn-outline-primary"><i class="fas fa-edit"></i></a>
                                        <form method="POST" class="d-inline" onsubmit="return confirm('Delete this POD record?')">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="pod_id" value="<?= $p['id'] ?>">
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

<!-- Signature View Modal -->
<div class="modal fade" id="signatureModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Signature</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body text-center">
                <div id="signatureCanvas" style="max-width: 100%; border: 1px solid #dee2e6; background: #f8f9fa;"></div>
            </div>
        </div>
    </div>
</div>

<!-- Create POD Modal -->
<div class="modal fade" id="createPodModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form method="POST" class="modal-content">
            <input type="hidden" name="action" value="create">
            <div class="modal-header">
                <h5 class="modal-title">Record Proof of Delivery</h5>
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
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Recipient Name *</label>
                        <input type="text" name="recipient_name" class="form-control" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Recipient Phone</label>
                        <input type="tel" name="recipient_phone" class="form-control">
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Signature Data (Base64)</label>
                    <textarea name="signature_data" class="form-control" rows="3" placeholder="Paste base64 encoded signature data"></textarea>
                    <div class="form-text">Signature captured from driver's mobile app</div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Photo URL</label>
                    <input type="url" name="photo_url" class="form-control" placeholder="https://example.com/delivery-photo.jpg">
                </div>
                <div class="row">
                    <div class="col-md-3 mb-3">
                        <label class="form-label">Latitude</label>
                        <input type="text" name="delivery_latitude" class="form-control" placeholder="12.9716" step="any">
                    </div>
                    <div class="col-md-3 mb-3">
                        <label class="form-label">Longitude</label>
                        <input type="text" name="delivery_longitude" class="form-control" placeholder="77.5946" step="any">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Delivery Address</label>
                        <input type="text" name="delivery_address" class="form-control" placeholder="Full delivery address">
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Notes</label>
                    <textarea name="notes" class="form-control" rows="2"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Record POD</button>
            </div>
        </form>
    </div>
</div>

<?php if ($viewPod): ?>
<!-- View POD Modal -->
<div class="modal fade" id="viewPodModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">View Proof of Delivery #<?= $viewPod['id'] ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label fw-bold">Assignment</label>
                        <p>#<?= $viewPod['assignment_id'] ?> - Order: <?= htmlspecialchars($viewPod['order_number'] ?? 'N/A') ?></p>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label fw-bold">Partner</label>
                        <p><?= htmlspecialchars($viewPod['partner_name'] ?? '—') ?></p>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label fw-bold">Recipient</label>
                        <p><strong><?= htmlspecialchars($viewPod['recipient_name']) ?></strong><br><small><?= htmlspecialchars($viewPod['recipient_phone'] ?? '—') ?></small></p>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label fw-bold">Delivered At</label>
                        <p><?= date('M j, Y H:i', strtotime($viewPod['delivered_at'])) ?></p>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label fw-bold">Location</label>
                        <p>
                            <?php if ($viewPod['delivery_latitude'] && $viewPod['delivery_longitude']): ?>
                                <?= htmlspecialchars($viewPod['delivery_latitude']) ?>, <?= htmlspecialchars($viewPod['delivery_longitude']) ?>
                                <a href="https://maps.google.com/?q=<?= urlencode($viewPod['delivery_latitude'].','.$viewPod['delivery_longitude']) ?>" target="_blank" class="ms-2"><i class="fas fa-map-marker-alt"></i> Map</a>
                            <?php else: ?>
                                <?= htmlspecialchars($viewPod['delivery_address'] ?? '—') ?>
                            <?php endif; ?>
                        </p>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label fw-bold">Verified By</label>
                        <p>Admin #<?= $viewPod['verified_by'] ?? '—' ?></p>
                    </div>
                </div>
                <hr>
                <div class="mb-3">
                    <label class="form-label fw-bold">Signature</label>
                    <div id="viewSignatureCanvas" style="border: 1px solid #dee2e6; background: #f8f9fa; min-height: 100px; max-width: 100%;"></div>
                </div>
                <?php if ($viewPod['photo_url']): ?>
                <div class="mb-3">
                    <label class="form-label fw-bold">Photo</label>
                    <a href="<?= htmlspecialchars($viewPod['photo_url']) ?>" target="_blank">
                        <img src="<?= htmlspecialchars($viewPod['photo_url']) ?>" alt="Delivery Photo" style="max-width: 100%; max-height: 300px; border: 1px solid #dee2e6;">
                    </a>
                </div>
                <?php endif; ?>
                <div class="mb-3">
                    <label class="form-label fw-bold">Notes</label>
                    <p><?= htmlspecialchars($viewPod['notes'] ?? '—') ?></p>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
<script>document.addEventListener('DOMContentLoaded',()=>{new bootstrap.Modal(document.getElementById('viewPodModal')).show();});</script>
<?php endif; ?>

<?php if ($editPod): ?>
<!-- Edit POD Modal -->
<div class="modal fade" id="editPodModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form method="POST" class="modal-content">
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="pod_id" value="<?= $editPod['id'] ?>">
            <div class="modal-header">
                <h5 class="modal-title">Edit Proof of Delivery</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Delivery Assignment *</label>
                    <select name="assignment_id" class="form-select" required>
                        <option value="">Select Assignment</option>
                        <?php foreach ($assignments as $a): ?>
                            <option value="<?= $a['id'] ?>" <?= $editPod['assignment_id'] == $a['id'] ? 'selected' : '' ?>>#<?= $a['id'] ?> - Order: <?= htmlspecialchars($a['order_number']) ?> - <?= htmlspecialchars($a['customer_name']) ?> (<?= htmlspecialchars($a['partner_name']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Recipient Name *</label>
                        <input type="text" name="recipient_name" class="form-control" value="<?= htmlspecialchars($editPod['recipient_name']) ?>" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Recipient Phone</label>
                        <input type="tel" name="recipient_phone" class="form-control" value="<?= htmlspecialchars($editPod['recipient_phone'] ?? '') ?>">
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Signature Data (Base64)</label>
                    <textarea name="signature_data" class="form-control" rows="3"><?= htmlspecialchars($editPod['signature_data'] ?? '') ?></textarea>
                </div>
                <div class="mb-3">
                    <label class="form-label">Photo URL</label>
                    <input type="url" name="photo_url" class="form-control" value="<?= htmlspecialchars($editPod['photo_url'] ?? '') ?>">
                </div>
                <div class="row">
                    <div class="col-md-3 mb-3">
                        <label class="form-label">Latitude</label>
                        <input type="text" name="delivery_latitude" class="form-control" value="<?= htmlspecialchars($editPod['delivery_latitude'] ?? '') ?>" placeholder="12.9716" step="any">
                    </div>
                    <div class="col-md-3 mb-3">
                        <label class="form-label">Longitude</label>
                        <input type="text" name="delivery_longitude" class="form-control" value="<?= htmlspecialchars($editPod['delivery_longitude'] ?? '') ?>" placeholder="77.5946" step="any">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Delivery Address</label>
                        <input type="text" name="delivery_address" class="form-control" value="<?= htmlspecialchars($editPod['delivery_address'] ?? '') ?>">
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Notes</label>
                    <textarea name="notes" class="form-control" rows="2"><?= htmlspecialchars($editPod['notes'] ?? '') ?></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Changes</button>
            </div>
        </form>
    </div>
</div>
<script>document.addEventListener('DOMContentLoaded',()=>{new bootstrap.Modal(document.getElementById('editPodModal')).show();});</script>
<?php endif; ?>

<?php require_once 'inc/footer.php'; ?>
<script>
// Simple signature canvas rendering for base64 data
function showSignature(base64) {
    const canvas = document.getElementById('signatureCanvas');
    const ctx = canvas.getContext('2d');
    const img = new Image();
    img.onload = function() {
        canvas.width = img.width;
        canvas.height = img.height;
        ctx.drawImage(img, 0, 0);
    };
    img.src = 'data:image/png;base64,' + base64;
    new bootstrap.Modal(document.getElementById('signatureModal')).show();
}

document.addEventListener('DOMContentLoaded', function() {
    // Render signature in view modal
    const viewSig = document.getElementById('viewSignatureCanvas');
    <?php if ($viewPod && $viewPod['signature_data']): ?>
    const img = new Image();
    img.onload = function() {
        viewSig.innerHTML = '';
        const canvas = document.createElement('canvas');
        canvas.width = img.width;
        canvas.height = img.height;
        canvas.getContext('2d').drawImage(img, 0, 0);
        viewSig.appendChild(canvas);
    };
    img.src = 'data:image/png;base64,<?= addslashes($viewPod['signature_data']) ?>';
    <?php else: ?>
    viewSig.innerHTML = '<p class="text-muted text-center py-4">No signature available</p>';
    <?php endif; ?>
});
</script>