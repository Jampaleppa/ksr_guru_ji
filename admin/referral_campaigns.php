<?php
// ============================================================
// admin/referral_campaigns.php — Referral Campaigns Management
// Stage 14: Customer Growth & Marketing
// ============================================================
$currentPage = 'referral_campaigns';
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
        $referrerRewardType = $_POST['referrer_reward_type'] ?? 'points';
        $referrerRewardValue = (float)($_POST['referrer_reward_value'] ?? 0);
        $refereeRewardType = $_POST['referee_reward_type'] ?? 'discount';
        $refereeRewardValue = (float)($_POST['referee_reward_value'] ?? 0);
        $maxReferrals = (int)($_POST['max_referrals'] ?? 0);
        $minOrderAmount = (float)($_POST['min_order_amount'] ?? 0);
        $expiresAt = $_POST['expires_at'] ?? null;
        $isActive = (bool)($_POST['is_active'] ?? true);
        
        if (!$name) {
            $message = 'Campaign name is required.';
            $messageType = 'danger';
        } else {
            try {
                if ($postAction === 'create') {
                    $stmt = $pdo->prepare("
                        INSERT INTO referral_campaigns (name, description, referrer_reward_type, referrer_reward_value, referee_reward_type, referee_reward_value, max_referrals, min_order_amount, expires_at, is_active, created_at)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                    ");
                    $stmt->execute([$name, $description, $referrerRewardType, $referrerRewardValue, $refereeRewardType, $refereeRewardValue, $maxReferrals ?: null, $minOrderAmount ?: null, $expiresAt ?: null, $isActive]);
                    $message = 'Referral campaign created successfully.';
                } else {
                    $stmt = $pdo->prepare("
                        UPDATE referral_campaigns 
                        SET name = ?, description = ?, referrer_reward_type = ?, referrer_reward_value = ?, referee_reward_type = ?, referee_reward_value = ?, max_referrals = ?, min_order_amount = ?, expires_at = ?, is_active = ?
                        WHERE id = ?
                    ");
                    $stmt->execute([$name, $description, $referrerRewardType, $referrerRewardValue, $refereeRewardType, $refereeRewardValue, $maxReferrals ?: null, $minOrderAmount ?: null, $expiresAt ?: null, $isActive, $campaignId]);
                    $message = 'Referral campaign updated successfully.';
                }
                header("Location: referral_campaigns.php");
                exit;
            } catch (PDOException $e) {
                $message = 'Error: ' . $e->getMessage();
                $messageType = 'danger';
            }
        }
    } elseif ($postAction === 'delete') {
        $campaignId = (int)($_POST['campaign_id'] ?? 0);
        try {
            $pdo->prepare("DELETE FROM referral_campaigns WHERE id = ?")->execute([$campaignId]);
            $message = 'Referral campaign deleted successfully.';
            header("Location: referral_campaigns.php");
            exit;
        } catch (PDOException $e) {
            $message = 'Error: ' . $e->getMessage();
            $messageType = 'danger';
        }
    }
}

// Fetch referral campaigns with stats
$campaigns = [];
try {
    $campaigns = $pdo->query("
        SELECT rc.*, 
               (SELECT COUNT(*) FROM referrals r WHERE r.campaign_id = rc.id) as total_referrals,
               (SELECT COUNT(*) FROM referrals r WHERE r.campaign_id = rc.id AND r.status = 'completed') as completed_referrals,
               (SELECT COUNT(*) FROM referrals r WHERE r.campaign_id = rc.id AND r.status = 'pending') as pending_referrals
        FROM referral_campaigns rc
        ORDER BY rc.created_at DESC
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {}

// Fetch campaign for view/edit
$viewCampaign = null;
$editCampaign = null;
if ($viewId > 0) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM referral_campaigns WHERE id = ?");
        $stmt->execute([$viewId]);
        $viewCampaign = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {}
}
if ($editId > 0) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM referral_campaigns WHERE id = ?");
        $stmt->execute([$editId]);
        $editCampaign = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {}
}

require_once 'inc/header.php';
?>
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2><i class="fas fa-users text-primary"></i> Referral Campaigns</h2>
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
                            <th>Referrer Reward</th>
                            <th>Referee Reward</th>
                            <th>Min Order</th>
                            <th>Max Referrals</th>
                            <th>Expires</th>
                            <th>Referrals<br><small>(Total/Completed/Pending)</small></th>
                            <th>Status</th>
                            <th>Created</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($campaigns)): ?>
                            <tr><td colspan="11" class="text-center py-4 text-muted">No referral campaigns found.</td></tr>
                        <?php else: ?>
                            <?php foreach ($campaigns as $c): ?>
                                <tr>
                                    <td>#<?= $c['id'] ?></td>
                                    <td>
                                        <strong><?= htmlspecialchars($c['name']) ?></strong>
                                        <br><small class="text-muted"><?= htmlspecialchars($c['description'] ?? '—') ?></small>
                                    </td>
                                    <td>
                                        <span class="badge bg-info"><?= ucfirst($c['referrer_reward_type']) ?></span>
                                        <strong><?= $c['referrer_reward_value'] ?></strong>
                                    </td>
                                    <td>
                                        <span class="badge bg-success"><?= ucfirst($c['referee_reward_type']) ?></span>
                                        <strong><?= $c['referee_reward_value'] ?></strong>
                                    </td>
                                    <td><?= $c['min_order_amount'] ? '₹' . number_format($c['min_order_amount'], 2) : '—' ?></td>
                                    <td><?= $c['max_referrals'] ? $c['max_referrals'] : 'Unlimited' ?></td>
                                    <td><?= $c['expires_at'] ? date('M j, Y', strtotime($c['expires_at'])) : 'Never' ?></td>
                                    <td>
                                        <small>
                                            <span class="badge bg-secondary"><?= $c['total_referrals'] ?></span>
                                            <span class="badge bg-success"><?= $c['completed_referrals'] ?></span>
                                            <span class="badge bg-warning"><?= $c['pending_referrals'] ?></span>
                                        </small>
                                    </td>
                                    <td>
                                        <span class="badge bg-<?= $c['is_active'] ? 'success' : 'secondary' ?>">
                                            <?= $c['is_active'] ? 'Active' : 'Inactive' ?>
                                        </span>
                                    </td>
                                    <td><small><?= date('M j, Y', strtotime($c['created_at'])) ?></small></td>
                                    <td>
                                        <a href="?view=<?= $c['id'] ?>" class="btn btn-sm btn-outline-info"><i class="fas fa-eye"></i></a>
                                        <a href="?edit=<?= $c['id'] ?>" class="btn btn-sm btn-outline-primary"><i class="fas fa-edit"></i></a>
                                        <form method="POST" class="d-inline" onsubmit="return confirm('Delete this referral campaign?')">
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
    <div class="modal-dialog modal-lg">
        <form method="POST" class="modal-content">
            <input type="hidden" name="action" value="create">
            <div class="modal-header">
                <h5 class="modal-title">Create Referral Campaign</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Campaign Name *</label>
                        <input type="text" name="name" class="form-control" placeholder="e.g., Summer Referral 2024" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Min Order Amount</label>
                        <input type="number" name="min_order_amount" class="form-control" value="0" step="0.01" min="0" placeholder="0 for no minimum">
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Description</label>
                    <textarea name="description" class="form-control" rows="2" placeholder="Campaign details and terms"></textarea>
                </div>
                
                <h6 class="mb-3">Referrer Reward (Person who refers)</h6>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Reward Type</label>
                        <select name="referrer_reward_type" class="form-select">
                            <option value="points">Points</option>
                            <option value="cash">Cash</option>
                            <option value="discount">Discount %</option>
                            <option value="credit">Store Credit</option>
                        </select>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Reward Value</label>
                        <input type="number" name="referrer_reward_value" class="form-control" value="100" step="0.01" min="0">
                    </div>
                </div>
                
                <h6 class="mb-3">Referee Reward (Person referred)</h6>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Reward Type</label>
                        <select name="referee_reward_type" class="form-select">
                            <option value="discount">Discount %</option>
                            <option value="cash">Cash</option>
                            <option value="points">Points</option>
                            <option value="credit">Store Credit</option>
                        </select>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Reward Value</label>
                        <input type="number" name="referee_reward_value" class="form-control" value="10" step="0.01" min="0">
                    </div>
                </div>
                
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Max Referrals per User (0 = unlimited)</label>
                        <input type="number" name="max_referrals" class="form-control" value="0" min="0">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Expires At (optional)</label>
                        <input type="date" name="expires_at" class="form-control">
                    </div>
                </div>
                
                <div class="form-check form-switch mb-3">
                    <input class="form-check-input" type="checkbox" name="is_active" id="is_active" value="1" checked>
                    <label class="form-check-label" for="is_active">Active</label>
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
                    <div class="col-6"><strong>Referrer Reward</strong></div>
                    <div class="col-6"><?= ucfirst($viewCampaign['referrer_reward_type']) ?>: <?= $viewCampaign['referrer_reward_value'] ?></div>
                </div>
                <div class="row mb-3">
                    <div class="col-6"><strong>Referee Reward</strong></div>
                    <div class="col-6"><?= ucfirst($viewCampaign['referee_reward_type']) ?>: <?= $viewCampaign['referee_reward_value'] ?></div>
                </div>
                <div class="row mb-3">
                    <div class="col-6"><strong>Min Order Amount</strong></div>
                    <div class="col-6"><?= $viewCampaign['min_order_amount'] ? '₹' . number_format($viewCampaign['min_order_amount'], 2) : 'None' ?></div>
                </div>
                <div class="row mb-3">
                    <div class="col-6"><strong>Max Referrals</strong></div>
                    <div class="col-6"><?= $viewCampaign['max_referrals'] ? $viewCampaign['max_referrals'] : 'Unlimited' ?></div>
                </div>
                <div class="row mb-3">
                    <div class="col-6"><strong>Expires</strong></div>
                    <div class="col-6"><?= $viewCampaign['expires_at'] ? date('M j, Y', strtotime($viewCampaign['expires_at'])) : 'Never' ?></div>
                </div>
                <div class="row mb-3">
                    <div class="col-6"><strong>Status</strong></div>
                    <div class="col-6"><span class="badge bg-<?= $viewCampaign['is_active'] ? 'success' : 'secondary' ?>"><?= $viewCampaign['is_active'] ? 'Active' : 'Inactive' ?></span></div>
                </div>
                <div class="row mb-3">
                    <div class="col-6"><strong>Created</strong></div>
                    <div class="col-6"><?= date('M j, Y H:i', strtotime($viewCampaign['created_at'])) ?></div>
                </div>
                <hr>
                <div class="mb-3">
                    <strong>Description</strong>
                    <p><?= htmlspecialchars($viewCampaign['description'] ?? '—') ?></p>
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
    <div class="modal-dialog modal-lg">
        <form method="POST" class="modal-content">
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="campaign_id" value="<?= $editCampaign['id'] ?>">
            <div class="modal-header">
                <h5 class="modal-title">Edit Referral Campaign</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Campaign Name *</label>
                        <input type="text" name="name" class="form-control" value="<?= htmlspecialchars($editCampaign['name']) ?>" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Min Order Amount</label>
                        <input type="number" name="min_order_amount" class="form-control" value="<?= $editCampaign['min_order_amount'] ?? 0 ?>" step="0.01" min="0">
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Description</label>
                    <textarea name="description" class="form-control" rows="2"><?= htmlspecialchars($editCampaign['description'] ?? '') ?></textarea>
                </div>
                
                <h6 class="mb-3">Referrer Reward</h6>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Reward Type</label>
                        <select name="referrer_reward_type" class="form-select">
                            <option value="points" <?= $editCampaign['referrer_reward_type'] === 'points' ? 'selected' : '' ?>>Points</option>
                            <option value="cash" <?= $editCampaign['referrer_reward_type'] === 'cash' ? 'selected' : '' ?>>Cash</option>
                            <option value="discount" <?= $editCampaign['referrer_reward_type'] === 'discount' ? 'selected' : '' ?>>Discount %</option>
                            <option value="credit" <?= $editCampaign['referrer_reward_type'] === 'credit' ? 'selected' : '' ?>>Store Credit</option>
                        </select>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Reward Value</label>
                        <input type="number" name="referrer_reward_value" class="form-control" value="<?= $editCampaign['referrer_reward_value'] ?>" step="0.01" min="0">
                    </div>
                </div>
                
                <h6 class="mb-3">Referee Reward</h6>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Reward Type</label>
                        <select name="referee_reward_type" class="form-select">
                            <option value="discount" <?= $editCampaign['referee_reward_type'] === 'discount' ? 'selected' : '' ?>>Discount %</option>
                            <option value="cash" <?= $editCampaign['referee_reward_type'] === 'cash' ? 'selected' : '' ?>>Cash</option>
                            <option value="points" <?= $editCampaign['referee_reward_type'] === 'points' ? 'selected' : '' ?>>Points</option>
                            <option value="credit" <?= $editCampaign['referee_reward_type'] === 'credit' ? 'selected' : '' ?>>Store Credit</option>
                        </select>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Reward Value</label>
                        <input type="number" name="referee_reward_value" class="form-control" value="<?= $editCampaign['referee_reward_value'] ?>" step="0.01" min="0">
                    </div>
                </div>
                
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Max Referrals per User (0 = unlimited)</label>
                        <input type="number" name="max_referrals" class="form-control" value="<?= $editCampaign['max_referrals'] ?? 0 ?>" min="0">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Expires At (optional)</label>
                        <input type="date" name="expires_at" class="form-control" value="<?= $editCampaign['expires_at'] ?? '' ?>">
                    </div>
                </div>
                
                <div class="form-check form-switch mb-3">
                    <input class="form-check-input" type="checkbox" name="is_active" id="is_active" value="1" <?= $editCampaign['is_active'] ? 'checked' : '' ?>>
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
<script>document.addEventListener('DOMContentLoaded',()=>{new bootstrap.Modal(document.getElementById('editCampaignModal')).show();});</script>
<?php endif; ?>

<?php require_once 'inc/footer.php'; ?>