<?php
// ============================================================
// admin/marketing_campaigns.php — Marketing Campaigns Management
// Stage 14: Customer Growth & Marketing
// ============================================================
$currentPage = 'marketing_campaigns';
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
        $campaignId = (int)($_POST['campaign_id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $type = $_POST['type'] ?? 'email';
        $segmentId = (int)($_POST['segment_id'] ?? 0);
        $startDate = $_POST['start_date'] ?? null;
        $endDate = $_POST['end_date'] ?? null;
        $budget = (float)($_POST['budget'] ?? 0);
        $targetAudience = trim($_POST['target_audience'] ?? '');
        $content = trim($_POST['content'] ?? '');
        $status = $_POST['status'] ?? 'draft';
        $isActive = (bool)($_POST['is_active'] ?? true);
        
        if (!$name) {
            $message = 'Campaign name is required.';
            $messageType = 'danger';
        } else {
            try {
                if ($postAction === 'create') {
                    $stmt = $pdo->prepare("
                        INSERT INTO marketing_campaigns (name, description, type, segment_id, start_date, end_date, budget, target_audience, content, status, is_active, created_at)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                    ");
                    $stmt->execute([$name, $description, $type, $segmentId ?: null, $startDate ?: null, $endDate ?: null, $budget, $targetAudience, $content, $status, $isActive]);
                    $message = 'Marketing campaign created successfully.';
                } else {
                    $stmt = $pdo->prepare("
                        UPDATE marketing_campaigns 
                        SET name = ?, description = ?, type = ?, segment_id = ?, start_date = ?, end_date = ?, budget = ?, target_audience = ?, content = ?, status = ?, is_active = ?
                        WHERE id = ?
                    ");
                    $stmt->execute([$name, $description, $type, $segmentId ?: null, $startDate ?: null, $endDate ?: null, $budget, $targetAudience, $content, $status, $isActive, $campaignId]);
                    $message = 'Marketing campaign updated successfully.';
                }
                header("Location: marketing_campaigns.php");
                exit;
            } catch (PDOException $e) {
                $message = 'Error: ' . $e->getMessage();
                $messageType = 'danger';
            }
        }
    } elseif ($postAction === 'delete') {
        $campaignId = (int)($_POST['campaign_id'] ?? 0);
        try {
            $pdo->prepare("DELETE FROM marketing_campaigns WHERE id = ?")->execute([$campaignId]);
            $message = 'Marketing campaign deleted successfully.';
            header("Location: marketing_campaigns.php");
            exit;
        } catch (PDOException $e) {
            $message = 'Error: ' . $e->getMessage();
            $messageType = 'danger';
        }
    }
}

// Fetch marketing campaigns with stats
$campaigns = [];
try {
    $campaigns = $pdo->query("
        SELECT mc.*, 
               cs.name as segment_name,
               (SELECT COUNT(*) FROM marketing_campaign_events mce WHERE mce.campaign_id = mc.id) as event_count,
               (SELECT COUNT(*) FROM marketing_campaign_events mce WHERE mce.campaign_id = mc.id AND mce.event_type = 'sent') as sent_count,
               (SELECT COUNT(*) FROM marketing_campaign_events mce WHERE mce.campaign_id = mc.id AND mce.event_type = 'opened') as opened_count,
               (SELECT COUNT(*) FROM marketing_campaign_events mce WHERE mce.campaign_id = mc.id AND mce.event_type = 'clicked') as clicked_count
        FROM marketing_campaigns mc
        LEFT JOIN customer_segments cs ON mc.segment_id = cs.id
        ORDER BY mc.created_at DESC
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {}

// Fetch segments for dropdown
$segments = [];
try {
    $segments = $pdo->query("SELECT id, name FROM customer_segments WHERE is_active = 1 ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {}

// Fetch campaign for view/edit
$viewCampaign = null;
$editCampaign = null;
if ($viewId > 0) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM marketing_campaigns WHERE id = ?");
        $stmt->execute([$viewId]);
        $viewCampaign = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {}
}
if ($editId > 0) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM marketing_campaigns WHERE id = ?");
        $stmt->execute([$editId]);
        $editCampaign = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {}
}

require_once 'inc/header.php';
?>
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2><i class="fas fa-bullhorn text-warning"></i> Marketing Campaigns</h2>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createCampaignModal">
            <i class="fas fa-plus me-1"></i> Create Campaign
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
                            <th>Type</th>
                            <th>Segment</th>
                            <th>Dates</th>
                            <th>Budget</th>
                            <th>Events<br><small>(Sent/Open/Click)</small></th>
                            <th>Status</th>
                            <th>Created</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($campaigns)): ?>
                            <tr><td colspan="10" class="text-center py-4 text-muted">No marketing campaigns found.</td></tr>
                        <?php else: ?>
                            <?php foreach ($campaigns as $c): ?>
                                <tr>
                                    <td>#<?= $c['id'] ?></td>
                                    <td><strong><?= htmlspecialchars($c['name']) ?></strong></td>
                                    <td><span class="badge bg-<?= match($c['type']) { 'email' => 'primary', 'sms' => 'success', 'push' => 'info', 'whatsapp' => 'warning', default => 'secondary' } ?>"><?= ucfirst($c['type']) ?></span></td>
                                    <td><?= htmlspecialchars($c['segment_name'] ?? 'All Customers') ?></td>
                                    <td>
                                        <small>
                                            Start: <?= $c['start_date'] ? date('M j', strtotime($c['start_date'])) : '—' ?><br>
                                            End: <?= $c['end_date'] ? date('M j', strtotime($c['end_date'])) : '—' ?>
                                        </small>
                                    </td>
                                    <td>₹<?= number_format($c['budget'], 2) ?></td>
                                    <td>
                                        <small>
                                            <span class="badge bg-secondary"><?= $c['sent_count'] ?></span>
                                            <span class="badge bg-success"><?= $c['opened_count'] ?></span>
                                            <span class="badge bg-info"><?= $c['clicked_count'] ?></span>
                                        </small>
                                    </td>
                                    <td>
                                        <span class="badge bg-<?= match($c['status']) { 'draft' => 'secondary', 'active' => 'success', 'paused' => 'warning', 'completed' => 'info', default => 'secondary' } ?>">
                                            <?= ucfirst($c['status']) ?>
                                        </span>
                                        <?php if ($c['is_active']): ?><br><small class="text-success">Active</small><?php else: ?><br><small class="text-muted">Inactive</small><?php endif; ?>
                                    </td>
                                    <td><small><?= date('M j, Y', strtotime($c['created_at'])) ?></small></td>
                                    <td>
                                        <a href="?view=<?= $c['id'] ?>" class="btn btn-sm btn-outline-info"><i class="fas fa-eye"></i></a>
                                        <a href="?edit=<?= $c['id'] ?>" class="btn btn-sm btn-outline-primary"><i class="fas fa-edit"></i></a>
                                        <form method="POST" class="d-inline" onsubmit="return confirm('Delete this marketing campaign?')">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="campaign_id" value="<?= $c['id'] ?>">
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

<!-- Create Campaign Modal -->
<div class="modal fade" id="createCampaignModal" tabindex="-1">
    <div class="modal-dialog modal-xl">
        <form method="POST" class="modal-content">
            <input type="hidden" name="action" value="create">
            <div class="modal-header">
                <h5 class="modal-title">Create Marketing Campaign</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Campaign Name *</label>
                        <input type="text" name="name" class="form-control" placeholder="e.g., Diwali Sale 2024" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Type *</label>
                        <select name="type" class="form-select" required>
                            <option value="email">Email</option>
                            <option value="sms">SMS</option>
                            <option value="push">Push Notification</option>
                            <option value="whatsapp">WhatsApp</option>
                        </select>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Target Segment</label>
                        <select name="segment_id" class="form-select">
                            <option value="">All Customers</option>
                            <?php foreach ($segments as $seg): ?>
                                <option value="<?= $seg['id'] ?>"><?= htmlspecialchars($seg['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Budget (₹)</label>
                        <input type="number" name="budget" class="form-control" value="0" step="0.01" min="0">
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Start Date</label>
                        <input type="date" name="start_date" class="form-control">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">End Date</label>
                        <input type="date" name="end_date" class="form-control">
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Description</label>
                    <textarea name="description" class="form-control" rows="2" placeholder="Campaign description and goals"></textarea>
                </div>
                <div class="mb-3">
                    <label class="form-label">Target Audience Details</label>
                    <textarea name="target_audience" class="form-control" rows="2" placeholder="Additional targeting criteria"></textarea>
                </div>
                <div class="mb-3">
                    <label class="form-label">Content / Template</label>
                    <textarea name="content" class="form-control" rows="4" placeholder="Message content, template, or creative details"></textarea>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Status</label>
                        <select name="status" class="form-select">
                            <option value="draft">Draft</option>
                            <option value="active">Active</option>
                            <option value="paused">Paused</option>
                        </select>
                    </div>
                    <div class="col-md-6 mb-3">
                        <div class="form-check form-switch mt-4">
                            <input class="form-check-input" type="checkbox" name="is_active" id="is_active" value="1" checked>
                            <label class="form-check-label" for="is_active">Active</label>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Create Campaign</button>
            </div>
        </form>
    </div>
</div>

<?php if ($viewCampaign): ?>
<!-- View Campaign Modal -->
<div class="modal fade" id="viewCampaignModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><?= htmlspecialchars($viewCampaign['name']) ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row mb-3">
                    <div class="col-6"><strong>Type</strong></div>
                    <div class="col-6"><span class="badge bg-<?= match($viewCampaign['type']) { 'email' => 'primary', 'sms' => 'success', 'push' => 'info', 'whatsapp' => 'warning', default => 'secondary' } ?>"><?= ucfirst($viewCampaign['type']) ?></span></div>
                </div>
                <div class="row mb-3">
                    <div class="col-6"><strong>Segment</strong></div>
                    <div class="col-6"><?= $viewCampaign['segment_id'] ? 'Segment #' . $viewCampaign['segment_id'] : 'All Customers' ?></div>
                </div>
                <div class="row mb-3">
                    <div class="col-6"><strong>Dates</strong></div>
                    <div class="col-6"><?= $viewCampaign['start_date'] ? date('M j, Y', strtotime($viewCampaign['start_date'])) : '—' ?> to <?= $viewCampaign['end_date'] ? date('M j, Y', strtotime($viewCampaign['end_date'])) : '—' ?></div>
                </div>
                <div class="row mb-3">
                    <div class="col-6"><strong>Budget</strong></div>
                    <div class="col-6">₹<?= number_format($viewCampaign['budget'], 2) ?></div>
                </div>
                <div class="row mb-3">
                    <div class="col-6"><strong>Status</strong></div>
                    <div class="col-6"><span class="badge bg-<?= match($viewCampaign['status']) { 'draft' => 'secondary', 'active' => 'success', 'paused' => 'warning', 'completed' => 'info', default => 'secondary' } ?>"><?= ucfirst($viewCampaign['status']) ?></span></div>
                </div>
                <hr>
                <div class="mb-3">
                    <strong>Description</strong>
                    <p><?= htmlspecialchars($viewCampaign['description'] ?? '—') ?></p>
                </div>
                <div class="mb-3">
                    <strong>Target Audience</strong>
                    <p><?= htmlspecialchars($viewCampaign['target_audience'] ?? '—') ?></p>
                </div>
                <div class="mb-3">
                    <strong>Content</strong>
                    <pre class="bg-light p-3 rounded"><code><?= htmlspecialchars($viewCampaign['content'] ?? '—') ?></code></pre>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
<script>document.addEventListener('DOMContentLoaded',()=>{new bootstrap.Modal(document.getElementById('viewCampaignModal')).show();});</script>
<?php endif; ?>

<?php if ($editCampaign): ?>
<!-- Edit Campaign Modal -->
<div class="modal fade" id="editCampaignModal" tabindex="-1">
    <div class="modal-dialog modal-xl">
        <form method="POST" class="modal-content">
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="campaign_id" value="<?= $editCampaign['id'] ?>">
            <div class="modal-header">
                <h5 class="modal-title">Edit Marketing Campaign</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Campaign Name *</label>
                        <input type="text" name="name" class="form-control" value="<?= htmlspecialchars($editCampaign['name']) ?>" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Type *</label>
                        <select name="type" class="form-select" required>
                            <option value="email" <?= $editCampaign['type'] === 'email' ? 'selected' : '' ?>>Email</option>
                            <option value="sms" <?= $editCampaign['type'] === 'sms' ? 'selected' : '' ?>>SMS</option>
                            <option value="push" <?= $editCampaign['type'] === 'push' ? 'selected' : '' ?>>Push Notification</option>
                            <option value="whatsapp" <?= $editCampaign['type'] === 'whatsapp' ? 'selected' : '' ?>>WhatsApp</option>
                        </select>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Target Segment</label>
                        <select name="segment_id" class="form-select">
                            <option value="">All Customers</option>
                            <?php foreach ($segments as $seg): ?>
                                <option value="<?= $seg['id'] ?>" <?= $editCampaign['segment_id'] == $seg['id'] ? 'selected' : '' ?>><?= htmlspecialchars($seg['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Budget (₹)</label>
                        <input type="number" name="budget" class="form-control" value="<?= $editCampaign['budget'] ?>" step="0.01" min="0">
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Start Date</label>
                        <input type="date" name="start_date" class="form-control" value="<?= $editCampaign['start_date'] ?? '' ?>">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">End Date</label>
                        <input type="date" name="end_date" class="form-control" value="<?= $editCampaign['end_date'] ?? '' ?>">
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Description</label>
                    <textarea name="description" class="form-control" rows="2"><?= htmlspecialchars($editCampaign['description'] ?? '') ?></textarea>
                </div>
                <div class="mb-3">
                    <label class="form-label">Target Audience Details</label>
                    <textarea name="target_audience" class="form-control" rows="2"><?= htmlspecialchars($editCampaign['target_audience'] ?? '') ?></textarea>
                </div>
                <div class="mb-3">
                    <label class="form-label">Content / Template</label>
                    <textarea name="content" class="form-control" rows="4"><?= htmlspecialchars($editCampaign['content'] ?? '') ?></textarea>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Status</label>
                        <select name="status" class="form-select">
                            <option value="draft" <?= $editCampaign['status'] === 'draft' ? 'selected' : '' ?>>Draft</option>
                            <option value="active" <?= $editCampaign['status'] === 'active' ? 'selected' : '' ?>>Active</option>
                            <option value="paused" <?= $editCampaign['status'] === 'paused' ? 'selected' : '' ?>>Paused</option>
                            <option value="completed" <?= $editCampaign['status'] === 'completed' ? 'selected' : '' ?>>Completed</option>
                        </select>
                    </div>
                    <div class="col-md-6 mb-3">
                        <div class="form-check form-switch mt-4">
                            <input class="form-check-input" type="checkbox" name="is_active" id="is_active" value="1" <?= $editCampaign['is_active'] ? 'checked' : '' ?>>
                            <label class="form-check-label" for="is_active">Active</label>
                        </div>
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
<script>document.addEventListener('DOMContentLoaded',()=>{new bootstrap.Modal(document.getElementById('editCampaignModal')).show();});</script>
<?php endif; ?>

<?php require_once 'inc/footer.php'; ?>