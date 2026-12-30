<?php
// ============================================================
// admin/delivery_partners.php — Delivery Partners Management
// Stage 17: Delivery, Logistics & Fleet
// ============================================================
$currentPage = 'delivery_partners';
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
        $partnerId = (int)($_POST['partner_id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $code = trim($_POST['code'] ?? '');
        $contactPerson = trim($_POST['contact_person'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $apiEndpoint = trim($_POST['api_endpoint'] ?? '');
        $apiKey = trim($_POST['api_key'] ?? '');
        $status = $_POST['status'] ?? 'active';
        $serviceAreas = $_POST['service_areas'] ?? '';
        $capabilities = $_POST['capabilities'] ?? '';
        
        if (empty($name) || empty($code)) {
            $message = 'Partner name and code are required.';
            $messageType = 'danger';
        } else {
            try {
                if ($postAction === 'create') {
                    $stmt = $pdo->prepare("
                        INSERT INTO delivery_partners (name, code, contact_person, phone, email, api_endpoint, api_key, status, service_areas, capabilities, created_at)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                    ");
                    $stmt->execute([$name, $code, $contactPerson, $phone, $email, $apiEndpoint, $apiKey, $status, $serviceAreas, $capabilities]);
                    $message = 'Delivery partner created successfully.';
                } else {
                    $stmt = $pdo->prepare("
                        UPDATE delivery_partners 
                        SET name = ?, code = ?, contact_person = ?, phone = ?, email = ?, api_endpoint = ?, api_key = ?, status = ?, service_areas = ?, capabilities = ?, updated_at = NOW()
                        WHERE id = ?
                    ");
                    $stmt->execute([$name, $code, $contactPerson, $phone, $email, $apiEndpoint, $apiKey, $status, $serviceAreas, $capabilities, $partnerId]);
                    $message = 'Delivery partner updated successfully.';
                }
                header("Location: delivery_partners.php");
                exit;
            } catch (PDOException $e) {
                $message = 'Error: ' . $e->getMessage();
                $messageType = 'danger';
            }
        }
    } elseif ($postAction === 'delete') {
        $partnerId = (int)($_POST['partner_id'] ?? 0);
        try {
            $pdo->prepare("DELETE FROM delivery_partners WHERE id = ?")->execute([$partnerId]);
            $message = 'Delivery partner deleted successfully.';
            header("Location: delivery_partners.php");
            exit;
        } catch (PDOException $e) {
            $message = 'Error: ' . $e->getMessage();
            $messageType = 'danger';
        }
    }
}

// Fetch partners
$partners = [];
try {
    $partners = $pdo->query("SELECT * FROM delivery_partners ORDER BY created_at DESC")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {}

// Fetch partner for edit
$editPartner = null;
if ($editId > 0) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM delivery_partners WHERE id = ?");
        $stmt->execute([$editId]);
        $editPartner = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {}
}

require_once 'inc/header.php';
?>
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2><i class="fas fa-user-friends text-primary"></i> Delivery Partners</h2>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createPartnerModal">
            <i class="fas fa-plus me-1"></i> Add Partner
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
                            <th>Code</th>
                            <th>Contact Person</th>
                            <th>Phone</th>
                            <th>Email</th>
                            <th>Status</th>
                            <th>Service Areas</th>
                            <th>Created</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($partners)): ?>
                            <tr><td colspan="10" class="text-center py-4 text-muted">No delivery partners found.</td></tr>
                        <?php else: ?>
                            <?php foreach ($partners as $p): ?>
                                <tr>
                                    <td>#<?= $p['id'] ?></td>
                                    <td><strong><?= htmlspecialchars($p['name']) ?></strong></td>
                                    <td><code><?= htmlspecialchars($p['code']) ?></code></td>
                                    <td><?= htmlspecialchars($p['contact_person'] ?? '—') ?></td>
                                    <td><?= htmlspecialchars($p['phone'] ?? '—') ?></td>
                                    <td><?= htmlspecialchars($p['email'] ?? '—') ?></td>
                                    <td>
                                        <span class="badge bg-<?= $p['status'] === 'active' ? 'success' : ($p['status'] === 'inactive' ? 'secondary' : 'warning') ?>">
                                            <?= ucfirst(htmlspecialchars($p['status'])) ?>
                                        </span>
                                    </td>
                                    <td><small><?= htmlspecialchars($p['service_areas'] ?? '—') ?></small></td>
                                    <td><small><?= htmlspecialchars($p['created_at'] ?? '—') ?></small></td>
                                    <td>
                                        <a href="?edit=<?= $p['id'] ?>" class="btn btn-sm btn-outline-primary"><i class="fas fa-edit"></i></a>
                                        <form method="POST" class="d-inline" onsubmit="return confirm('Delete this partner?')">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="partner_id" value="<?= $p['id'] ?>">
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

<!-- Create Partner Modal -->
<div class="modal fade" id="createPartnerModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form method="POST" class="modal-content">
            <input type="hidden" name="action" value="create">
            <div class="modal-header">
                <h5 class="modal-title">Add Delivery Partner</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Partner Name *</label>
                        <input type="text" name="name" class="form-control" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Partner Code *</label>
                        <input type="text" name="code" class="form-control" required>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Contact Person</label>
                        <input type="text" name="contact_person" class="form-control">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Phone</label>
                        <input type="tel" name="phone" class="form-control">
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Email</label>
                    <input type="email" name="email" class="form-control">
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">API Endpoint</label>
                        <input type="url" name="api_endpoint" class="form-control">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">API Key</label>
                        <input type="text" name="api_key" class="form-control">
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select">
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                        <option value="pending">Pending</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">Service Areas (comma separated)</label>
                    <textarea name="service_areas" class="form-control" rows="2" placeholder="e.g., Bangalore, Mumbai, Delhi"></textarea>
                </div>
                <div class="mb-3">
                    <label class="form-label">Capabilities (comma separated)</label>
                    <textarea name="capabilities" class="form-control" rows="2" placeholder="e.g., same_day, next_day, cod, heavy_items"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Create Partner</button>
            </div>
        </form>
    </div>
</div>

<?php if ($editPartner): ?>
<!-- Edit Partner Modal -->
<div class="modal fade" id="editPartnerModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form method="POST" class="modal-content">
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="partner_id" value="<?= $editPartner['id'] ?>">
            <div class="modal-header">
                <h5 class="modal-title">Edit Delivery Partner</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Partner Name *</label>
                        <input type="text" name="name" class="form-control" value="<?= htmlspecialchars($editPartner['name']) ?>" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Partner Code *</label>
                        <input type="text" name="code" class="form-control" value="<?= htmlspecialchars($editPartner['code']) ?>" required>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Contact Person</label>
                        <input type="text" name="contact_person" class="form-control" value="<?= htmlspecialchars($editPartner['contact_person'] ?? '') ?>">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Phone</label>
                        <input type="tel" name="phone" class="form-control" value="<?= htmlspecialchars($editPartner['phone'] ?? '') ?>">
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Email</label>
                    <input type="email" name="email" class="form-control" value="<?= htmlspecialchars($editPartner['email'] ?? '') ?>">
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">API Endpoint</label>
                        <input type="url" name="api_endpoint" class="form-control" value="<?= htmlspecialchars($editPartner['api_endpoint'] ?? '') ?>">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">API Key</label>
                        <input type="text" name="api_key" class="form-control" value="<?= htmlspecialchars($editPartner['api_key'] ?? '') ?>">
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select">
                        <option value="active" <?= $editPartner['status'] === 'active' ? 'selected' : '' ?>>Active</option>
                        <option value="inactive" <?= $editPartner['status'] === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                        <option value="pending" <?= $editPartner['status'] === 'pending' ? 'selected' : '' ?>>Pending</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">Service Areas (comma separated)</label>
                    <textarea name="service_areas" class="form-control" rows="2"><?= htmlspecialchars($editPartner['service_areas'] ?? '') ?></textarea>
                </div>
                <div class="mb-3">
                    <label class="form-label">Capabilities (comma separated)</label>
                    <textarea name="capabilities" class="form-control" rows="2"><?= htmlspecialchars($editPartner['capabilities'] ?? '') ?></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Changes</button>
            </div>
        </form>
    </div>
</div>
<script>document.addEventListener('DOMContentLoaded',()=>{new bootstrap.Modal(document.getElementById('editPartnerModal')).show();});</script>
<?php endif; ?>

<?php require_once 'inc/footer.php'; ?>