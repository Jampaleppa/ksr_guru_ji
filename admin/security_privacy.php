<?php
// ============================================================
// admin/security_privacy.php — Security & Privacy Governance
// ============================================================
$currentPage = 'security_privacy';
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once 'inc/auth_check.php';
require_once '../config.php';
require_once 'inc/functions.php';

$pdo = getDBConnection();
$message = '';
$messageType = 'success';

// Handle Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'update_deletion') {
        $id = (int)($_POST['id'] ?? 0);
        $status = $_POST['status'] ?? 'pending';
        $notes = trim($_POST['notes'] ?? '');
        $processedAt = in_array($status, ['completed', 'rejected']) ? date('Y-m-d H:i:s') : null;
        try {
            $stmt = $pdo->prepare("UPDATE data_deletion_requests SET status = ?, notes = ?, processed_at = ? WHERE id = ?");
            $stmt->execute([$status, $notes, $processedAt, $id]);
            $message = "Data deletion request #$id updated successfully.";
        } catch (PDOException $e) {
            $message = "Error: " . $e->getMessage();
            $messageType = 'danger';
        }
    } elseif ($action === 'update_export') {
        $id = (int)($_POST['id'] ?? 0);
        $status = $_POST['status'] ?? 'pending';
        $downloadUrl = trim($_POST['download_url'] ?? '');
        $completedAt = ($status === 'completed') ? date('Y-m-d H:i:s') : null;
        try {
            $stmt = $pdo->prepare("UPDATE data_export_requests SET status = ?, download_url = ?, completed_at = ? WHERE id = ?");
            $stmt->execute([$status, $downloadUrl, $completedAt, $id]);
            $message = "Data export request #$id updated successfully.";
        } catch (PDOException $e) {
            $message = "Error: " . $e->getMessage();
            $messageType = 'danger';
        }
    } elseif ($action === 'resolve_alert') {
        $id = (int)($_POST['id'] ?? 0);
        $status = $_POST['status'] ?? 'resolved';
        try {
            $stmt = $pdo->prepare("UPDATE security_alerts SET status = ? WHERE id = ?");
            $stmt->execute([$status, $id]);
            $message = "Security alert #$id status set to $status.";
        } catch (PDOException $e) {
            $message = "Error: " . $e->getMessage();
            $messageType = 'danger';
        }
    }
}

$activeTab = $_GET['tab'] ?? 'deletion';

// Fetch data safely
$deletionRequests = [];
$exportRequests = [];
$consentLogs = [];
$apiClients = [];
$securityAlerts = [];

try {
    $deletionRequests = $pdo->query("SELECT * FROM data_deletion_requests ORDER BY id DESC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {}

try {
    $exportRequests = $pdo->query("SELECT * FROM data_export_requests ORDER BY id DESC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {}

try {
    $consentLogs = $pdo->query("SELECT * FROM consent_logs ORDER BY id DESC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {}

try {
    $apiClients = $pdo->query("SELECT * FROM api_clients ORDER BY id DESC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {}

try {
    $securityAlerts = $pdo->query("SELECT * FROM security_alerts ORDER BY id DESC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {}

require_once 'inc/header.php';
?>
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2><i class="fas fa-user-shield text-primary"></i> Data Privacy & Governance (Stage 15)</h2>
    </div>

    <?php if (!empty($message)): ?>
        <div class="alert alert-<?= $messageType ?> alert-dismissible fade show" role="alert">
            <?= htmlspecialchars($message) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <ul class="nav nav-tabs mb-4" id="privacyTabs" role="tablist">
        <li class="nav-item">
            <a class="nav-link <?= $activeTab === 'deletion' ? 'active' : '' ?>" href="?tab=deletion">
                <i class="fas fa-user-slash me-1"></i> Deletion Requests (<?= count($deletionRequests) ?>)
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $activeTab === 'export' ? 'active' : '' ?>" href="?tab=export">
                <i class="fas fa-download me-1"></i> Data Exports (<?= count($exportRequests) ?>)
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $activeTab === 'consent' ? 'active' : '' ?>" href="?tab=consent">
                <i class="fas fa-file-contract me-1"></i> Consent Logs (<?= count($consentLogs) ?>)
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $activeTab === 'api' ? 'active' : '' ?>" href="?tab=api">
                <i class="fas fa-key me-1"></i> API Clients (<?= count($apiClients) ?>)
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $activeTab === 'alerts' ? 'active' : '' ?>" href="?tab=alerts">
                <i class="fas fa-bell me-1"></i> Security Alerts (<?= count($securityAlerts) ?>)
            </a>
        </li>
    </ul>

    <div class="tab-content">
        <!-- Deletion Requests -->
        <?php if ($activeTab === 'deletion'): ?>
            <div class="card shadow-sm">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0 align-middle">
                            <thead class="table-dark">
                                <tr>
                                    <th>ID</th>
                                    <th>User Email</th>
                                    <th>Reason</th>
                                    <th>Status</th>
                                    <th>Requested At</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($deletionRequests)): ?>
                                    <tr><td colspan="6" class="text-center py-4 text-muted">No deletion requests found.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($deletionRequests as $req): ?>
                                        <tr>
                                            <td>#<?= $req['id'] ?></td>
                                            <td><?= htmlspecialchars($req['user_email'] ?? $req['user_id'] ?? '—') ?></td>
                                            <td><?= htmlspecialchars($req['reason'] ?? 'N/A') ?></td>
                                            <td>
                                                <span class="badge bg-<?= $req['status'] === 'completed' ? 'success' : ($req['status'] === 'pending' ? 'warning' : 'secondary') ?>">
                                                    <?= htmlspecialchars($req['status'] ?? 'pending') ?>
                                                </span>
                                            </td>
                                            <td><?= htmlspecialchars($req['requested_at'] ?? '—') ?></td>
                                            <td>
                                                <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editDelModal<?= $req['id'] ?>">Update</button>
                                                <!-- Edit Modal -->
                                                <div class="modal fade" id="editDelModal<?= $req['id'] ?>" tabindex="-1">
                                                    <div class="modal-dialog">
                                                        <form method="POST" class="modal-content">
                                                            <input type="hidden" name="action" value="update_deletion">
                                                            <input type="hidden" name="id" value="<?= $req['id'] ?>">
                                                            <div class="modal-header">
                                                                <h5 class="modal-title">Process Deletion Request #<?= $req['id'] ?></h5>
                                                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                            </div>
                                                            <div class="modal-body">
                                                                <div class="mb-3">
                                                                    <label class="form-label">Status</label>
                                                                    <select name="status" class="form-select">
                                                                        <option value="pending" <?= $req['status'] === 'pending' ? 'selected' : '' ?>>Pending</option>
                                                                        <option value="processing" <?= $req['status'] === 'processing' ? 'selected' : '' ?>>Processing</option>
                                                                        <option value="completed" <?= $req['status'] === 'completed' ? 'selected' : '' ?>>Completed</option>
                                                                        <option value="rejected" <?= $req['status'] === 'rejected' ? 'selected' : '' ?>>Rejected</option>
                                                                    </select>
                                                                </div>
                                                                <div class="mb-3">
                                                                    <label class="form-label">Notes</label>
                                                                    <textarea name="notes" class="form-control" rows="3"><?= htmlspecialchars($req['notes'] ?? '') ?></textarea>
                                                                </div>
                                                            </div>
                                                            <div class="modal-footer">
                                                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                                                                <button type="submit" class="btn btn-primary">Save Changes</button>
                                                            </div>
                                                        </form>
                                                    </div>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- Export Requests -->
        <?php if ($activeTab === 'export'): ?>
            <div class="card shadow-sm">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0 align-middle">
                            <thead class="table-dark">
                                <tr>
                                    <th>ID</th>
                                    <th>User Email</th>
                                    <th>Status</th>
                                    <th>Download URL</th>
                                    <th>Requested At</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($exportRequests)): ?>
                                    <tr><td colspan="6" class="text-center py-4 text-muted">No export requests found.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($exportRequests as $req): ?>
                                        <tr>
                                            <td>#<?= $req['id'] ?></td>
                                            <td><?= htmlspecialchars($req['user_email'] ?? $req['user_id'] ?? '—') ?></td>
                                            <td>
                                                <span class="badge bg-<?= $req['status'] === 'completed' ? 'success' : 'warning' ?>">
                                                    <?= htmlspecialchars($req['status'] ?? 'pending') ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?php if (!empty($req['download_url'])): ?>
                                                    <a href="<?= htmlspecialchars($req['download_url']) ?>" target="_blank" class="btn btn-sm btn-link"><i class="fas fa-external-link-alt"></i> Download</a>
                                                <?php else: ?>
                                                    <span class="text-muted">None</span>
                                                <?php endif; ?>
                                            </td>
                                            <td><?= htmlspecialchars($req['requested_at'] ?? '—') ?></td>
                                            <td>
                                                <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editExpModal<?= $req['id'] ?>">Update</button>
                                                <!-- Edit Modal -->
                                                <div class="modal fade" id="editExpModal<?= $req['id'] ?>" tabindex="-1">
                                                    <div class="modal-dialog">
                                                        <form method="POST" class="modal-content">
                                                            <input type="hidden" name="action" value="update_export">
                                                            <input type="hidden" name="id" value="<?= $req['id'] ?>">
                                                            <div class="modal-header">
                                                                <h5 class="modal-title">Update Export Request #<?= $req['id'] ?></h5>
                                                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                            </div>
                                                            <div class="modal-body">
                                                                <div class="mb-3">
                                                                    <label class="form-label">Status</label>
                                                                    <select name="status" class="form-select">
                                                                        <option value="pending" <?= $req['status'] === 'pending' ? 'selected' : '' ?>>Pending</option>
                                                                        <option value="processing" <?= $req['status'] === 'processing' ? 'selected' : '' ?>>Processing</option>
                                                                        <option value="completed" <?= $req['status'] === 'completed' ? 'selected' : '' ?>>Completed</option>
                                                                        <option value="failed" <?= $req['status'] === 'failed' ? 'selected' : '' ?>>Failed</option>
                                                                    </select>
                                                                </div>
                                                                <div class="mb-3">
                                                                    <label class="form-label">Download URL</label>
                                                                    <input type="text" name="download_url" class="form-control" value="<?= htmlspecialchars($req['download_url'] ?? '') ?>">
                                                                </div>
                                                            </div>
                                                            <div class="modal-footer">
                                                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                                                                <button type="submit" class="btn btn-primary">Save Changes</button>
                                                            </div>
                                                        </form>
                                                    </div>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- Consent Logs -->
        <?php if ($activeTab === 'consent'): ?>
            <div class="card shadow-sm">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0 align-middle">
                            <thead class="table-dark">
                                <tr>
                                    <th>ID</th>
                                    <th>User</th>
                                    <th>Consent Type</th>
                                    <th>Status</th>
                                    <th>IP Address</th>
                                    <th>Date</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($consentLogs)): ?>
                                    <tr><td colspan="6" class="text-center py-4 text-muted">No consent logs found.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($consentLogs as $log): ?>
                                        <tr>
                                            <td>#<?= $log['id'] ?></td>
                                            <td><?= htmlspecialchars($log['user_email'] ?? $log['user_id'] ?? '—') ?></td>
                                            <td><span class="badge bg-info text-dark"><?= htmlspecialchars($log['consent_type'] ?? 'general') ?></span></td>
                                            <td>
                                                <span class="badge bg-<?= $log['status'] === 'accepted' ? 'success' : 'danger' ?>">
                                                    <?= htmlspecialchars($log['status'] ?? 'accepted') ?>
                                                </span>
                                            </td>
                                            <td><code><?= htmlspecialchars($log['ip_address'] ?? '—') ?></code></td>
                                            <td><?= htmlspecialchars($log['created_at'] ?? '—') ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- API Clients -->
        <?php if ($activeTab === 'api'): ?>
            <div class="card shadow-sm">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0 align-middle">
                            <thead class="table-dark">
                                <tr>
                                    <th>ID</th>
                                    <th>Client Name</th>
                                    <th>Client ID</th>
                                    <th>Scopes</th>
                                    <th>Rate Limit</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($apiClients)): ?>
                                    <tr><td colspan="6" class="text-center py-4 text-muted">No API clients registered.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($apiClients as $client): ?>
                                        <tr>
                                            <td>#<?= $client['id'] ?></td>
                                            <td><strong><?= htmlspecialchars($client['client_name'] ?? '—') ?></strong></td>
                                            <td><code><?= htmlspecialchars($client['client_id'] ?? '—') ?></code></td>
                                            <td><small><?= htmlspecialchars($client['scopes'] ?? 'read') ?></small></td>
                                            <td><?= htmlspecialchars($client['rate_limit'] ?? 1000) ?> /hr</td>
                                            <td>
                                                <span class="badge bg-<?= $client['status'] === 'active' ? 'success' : 'secondary' ?>">
                                                    <?= htmlspecialchars($client['status'] ?? 'active') ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- Security Alerts -->
        <?php if ($activeTab === 'alerts'): ?>
            <div class="card shadow-sm">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0 align-middle">
                            <thead class="table-dark">
                                <tr>
                                    <th>ID</th>
                                    <th>Alert Type</th>
                                    <th>Severity</th>
                                    <th>Description</th>
                                    <th>Status</th>
                                    <th>Created At</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($securityAlerts)): ?>
                                    <tr><td colspan="7" class="text-center py-4 text-muted">No security alerts.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($securityAlerts as $alert): ?>
                                        <tr>
                                            <td>#<?= $alert['id'] ?></td>
                                            <td><strong><?= htmlspecialchars($alert['alert_type'] ?? 'General') ?></strong></td>
                                            <td>
                                                <?php
                                                $sevBg = match($alert['severity'] ?? 'low') {
                                                    'critical' => 'danger',
                                                    'high' => 'warning',
                                                    'medium' => 'info',
                                                    default => 'secondary'
                                                };
                                                ?>
                                                <span class="badge bg-<?= $sevBg ?>"><?= strtoupper(htmlspecialchars($alert['severity'] ?? 'low')) ?></span>
                                            </td>
                                            <td><?= htmlspecialchars($alert['description'] ?? '') ?></td>
                                            <td>
                                                <span class="badge bg-<?= $alert['status'] === 'resolved' ? 'success' : 'danger' ?>">
                                                    <?= htmlspecialchars($alert['status'] ?? 'open') ?>
                                                </span>
                                            </td>
                                            <td><?= htmlspecialchars($alert['created_at'] ?? '—') ?></td>
                                            <td>
                                                <?php if (($alert['status'] ?? 'open') !== 'resolved'): ?>
                                                    <form method="POST" style="display:inline-block;">
                                                        <input type="hidden" name="action" value="resolve_alert">
                                                        <input type="hidden" name="id" value="<?= $alert['id'] ?>">
                                                        <input type="hidden" name="status" value="resolved">
                                                        <button type="submit" class="btn btn-sm btn-outline-success">Mark Resolved</button>
                                                    </form>
                                                <?php else: ?>
                                                    <span class="text-muted small">Resolved</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php require_once 'inc/footer.php'; ?>