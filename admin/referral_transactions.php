<?php
// ============================================================
// admin/referral_transactions.php — Referral Transactions
// Stage 14: Customer Growth & Marketing
// ============================================================
$currentPage = 'referral_transactions';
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
        $transactionId = (int)($_POST['transaction_id'] ?? 0);
        $referrerId = (int)($_POST['referrer_id'] ?? 0);
        $referredId = (int)($_POST['referred_id'] ?? 0);
        $campaignId = (int)($_POST['campaign_id'] ?? 0);
        $orderId = (int)($_POST['order_id'] ?? 0);
        $amount = (float)($_POST['amount'] ?? 0);
        $status = $_POST['status'] ?? 'pending';
        $rewardType = $_POST['reward_type'] ?? 'credit';
        $description = trim($_POST['description'] ?? '');
        
        if (!$referrerId || !$referredId) {
            $message = 'Referrer and Referred customer are required.';
            $messageType = 'danger';
        } else {
            try {
                if ($postAction === 'create') {
                    $stmt = $pdo->prepare("
                        INSERT INTO referral_transactions (referrer_id, referred_id, campaign_id, order_id, amount, status, reward_type, description, created_at)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
                    ");
                    $stmt->execute([$referrerId, $referredId, $campaignId ?: null, $orderId ?: null, $amount, $status, $rewardType, $description]);
                    $message = 'Referral transaction created successfully.';
                } else {
                    $stmt = $pdo->prepare("
                        UPDATE referral_transactions 
                        SET referrer_id = ?, referred_id = ?, campaign_id = ?, order_id = ?, amount = ?, status = ?, reward_type = ?, description = ?
                        WHERE id = ?
                    ");
                    $stmt->execute([$referrerId, $referredId, $campaignId ?: null, $orderId ?: null, $amount, $status, $rewardType, $description, $transactionId]);
                    $message = 'Referral transaction updated successfully.';
                }
                header("Location: referral_transactions.php");
                exit;
            } catch (PDOException $e) {
                $message = 'Error: ' . $e->getMessage();
                $messageType = 'danger';
            }
        }
    } elseif ($postAction === 'delete') {
        $transactionId = (int)($_POST['transaction_id'] ?? 0);
        try {
            $pdo->prepare("DELETE FROM referral_transactions WHERE id = ?")->execute([$transactionId]);
            $message = 'Referral transaction deleted successfully.';
            header("Location: referral_transactions.php");
            exit;
        } catch (PDOException $e) {
            $message = 'Error: ' . $e->getMessage();
            $messageType = 'danger';
        }
    }
}

// Fetch referral transactions with related data
$transactions = [];
try {
    $transactions = $pdo->query("
        SELECT rt.*, 
               cr.name as referrer_name, cr.email as referrer_email,
               cd.name as referred_name, cd.email as referred_email,
               rc.name as campaign_name
        FROM referral_transactions rt
        LEFT JOIN customers cr ON rt.referrer_id = cr.id
        LEFT JOIN customers cd ON rt.referred_id = cd.id
        LEFT JOIN referral_campaigns rc ON rt.campaign_id = rc.id
        ORDER BY rt.created_at DESC
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {}

// Fetch customers for dropdowns
$customers = [];
try {
    $customers = $pdo->query("SELECT id, name, email FROM customers ORDER BY name LIMIT 200")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {}

// Fetch campaigns for dropdown
$campaigns = [];
try {
    $campaigns = $pdo->query("SELECT id, name FROM referral_campaigns WHERE is_active = 1 ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {}

// Fetch transaction for view/edit
$viewTransaction = null;
$editTransaction = null;
if ($viewId > 0) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM referral_transactions WHERE id = ?");
        $stmt->execute([$viewId]);
        $viewTransaction = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {}
}
if ($editId > 0) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM referral_transactions WHERE id = ?");
        $stmt->execute([$editId]);
        $editTransaction = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {}
}

// Calculate summary stats
$totalEarned = 0;
$totalPaid = 0;
$pendingCount = 0;
foreach ($transactions as $t) {
    $totalEarned += $t['amount'];
    if ($t['status'] === 'paid') $totalPaid += $t['amount'];
    if ($t['status'] === 'pending') $pendingCount++;
}

require_once 'inc/header.php';
?>
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2><i class="fas fa-share-alt text-purple"></i> Referral Transactions</h2>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createTransactionModal">
            <i class="fas fa-plus me-1"></i> Add Transaction
        </button>
    </div>

    <!-- Summary Cards -->
    <div class="row g-3 mb-4">
        <div class="col-md-3">
            <div class="card bg-primary text-white">
                <div class="card-body">
                    <h6 class="card-title">Total Earned</h6>
                    <h3>₹<?= number_format($totalEarned, 2) ?></h3>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card bg-success text-white">
                <div class="card-body">
                    <h6 class="card-title">Total Paid</h6>
                    <h3>₹<?= number_format($totalPaid, 2) ?></h3>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card bg-warning text-dark">
                <div class="card-body">
                    <h6 class="card-title">Pending</h6>
                    <h3><?= $pendingCount ?></h3>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card bg-info text-white">
                <div class="card-body">
                    <h6 class="card-title">Total Transactions</h6>
                    <h3><?= count($transactions) ?></h3>
                </div>
            </div>
        </div>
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
                            <th>Referrer</th>
                            <th>Referred</th>
                            <th>Campaign</th>
                            <th>Order</th>
                            <th>Amount</th>
                            <th>Reward Type</th>
                            <th>Status</th>
                            <th>Created</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($transactions)): ?>
                            <tr><td colspan="10" class="text-center py-4 text-muted">No referral transactions found.</td></tr>
                        <?php else: ?>
                            <?php foreach ($transactions as $t): ?>
                                <tr>
                                    <td>#<?= $t['id'] ?></td>
                                    <td>
                                        <strong><?= htmlspecialchars($t['referrer_name'] ?? 'Unknown') ?></strong><br>
                                        <small class="text-muted"><?= htmlspecialchars($t['referrer_email'] ?? '') ?></small>
                                    </td>
                                    <td>
                                        <strong><?= htmlspecialchars($t['referred_name'] ?? 'Unknown') ?></strong><br>
                                        <small class="text-muted"><?= htmlspecialchars($t['referred_email'] ?? '') ?></small>
                                    </td>
                                    <td><?= htmlspecialchars($t['campaign_name'] ?? '—') ?></td>
                                    <td><?= $t['order_id'] ? '#' . $t['order_id'] : '—' ?></td>
                                    <td><strong>₹<?= number_format($t['amount'], 2) ?></strong></td>
                                    <td><span class="badge bg-<?= $t['reward_type'] === 'credit' ? 'primary' : ($t['reward_type'] === 'discount' ? 'success' : ($t['reward_type'] === 'cash' ? 'info' : 'secondary')) ?>"><?= ucfirst($t['reward_type']) ?></span></td>
                                    <td>
                                        <span class="badge bg-<?= match($t['status']) { 'pending' => 'warning', 'paid' => 'success', 'cancelled' => 'danger', 'failed' => 'dark', default => 'secondary' } ?>">
                                            <?= ucfirst($t['status']) ?>
                                        </span>
                                    </td>
                                    <td><small><?= date('M j, Y H:i', strtotime($t['created_at'])) ?></small></td>
                                    <td>
                                        <a href="?view=<?= $t['id'] ?>" class="btn btn-sm btn-outline-info"><i class="fas fa-eye"></i></a>
                                        <a href="?edit=<?= $t['id'] ?>" class="btn btn-sm btn-outline-primary"><i class="fas fa-edit"></i></a>
                                        <form method="POST" class="d-inline" onsubmit="return confirm('Delete this referral transaction?')">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="transaction_id" value="<?= $t['id'] ?>">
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

<!-- Create Transaction Modal -->
<div class="modal fade" id="createTransactionModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form method="POST" class="modal-content">
            <input type="hidden" name="action" value="create">
            <div class="modal-header">
                <h5 class="modal-title">Add Referral Transaction</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Referrer (Existing Customer) *</label>
                        <select name="referrer_id" class="form-select" required>
                            <option value="">-- Select Referrer --</option>
                            <?php foreach ($customers as $c): ?>
                                <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['name']) ?> (<?= htmlspecialchars($c['email']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Referred (New Customer) *</label>
                        <select name="referred_id" class="form-select" required>
                            <option value="">-- Select Referred --</option>
                            <?php foreach ($customers as $c): ?>
                                <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['name']) ?> (<?= htmlspecialchars($c['email']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-4 mb-3">
                        <label class="form-label">Campaign</label>
                        <select name="campaign_id" class="form-select">
                            <option value="">-- Select Campaign --</option>
                            <?php foreach ($campaigns as $c): ?>
                                <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4 mb-3">
                        <label class="form-label">Order ID</label>
                        <input type="number" name="order_id" class="form-control" placeholder="Optional">
                    </div>
                    <div class="col-md-4 mb-3">
                        <label class="form-label">Amount (₹) *</label>
                        <input type="number" name="amount" class="form-control" step="0.01" min="0" required>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Status</label>
                        <select name="status" class="form-select">
                            <option value="pending">Pending</option>
                            <option value="paid">Paid</option>
                            <option value="cancelled">Cancelled</option>
                            <option value="failed">Failed</option>
                        </select>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Reward Type</label>
                        <select name="reward_type" class="form-select">
                            <option value="credit">Credit</option>
                            <option value="discount">Discount</option>
                            <option value="cash">Cash</option>
                            <option value="points">Points</option>
                        </select>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Description</label>
                    <textarea name="description" class="form-control" rows="2" placeholder="Notes about this referral transaction"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Create Transaction</button>
            </div>
        </form>
    </div>
</div>

<?php if ($viewTransaction): ?>
<!-- View Transaction Modal -->
<div class="modal fade" id="viewTransactionModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Referral Transaction #<?= $viewTransaction['id'] ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row mb-3">
                    <div class="col-6"><strong>Referrer</strong></div>
                    <div class="col-6"><?= htmlspecialchars($viewTransaction['referrer_name'] ?? 'Unknown') ?></div>
                </div>
                <div class="row mb-3">
                    <div class="col-6"><strong>Referred</strong></div>
                    <div class="col-6"><?= htmlspecialchars($viewTransaction['referred_name'] ?? 'Unknown') ?></div>
                </div>
                <div class="row mb-3">
                    <div class="col-6"><strong>Campaign</strong></div>
                    <div class="col-6"><?= htmlspecialchars($viewTransaction['campaign_name'] ?? '—') ?></div>
                </div>
                <div class="row mb-3">
                    <div class="col-6"><strong>Order</strong></div>
                    <div class="col-6">#<?= $viewTransaction['order_id'] ?? '—' ?></div>
                </div>
                <div class="row mb-3">
                    <div class="col-6"><strong>Amount</strong></div>
                    <div class="col-6"><strong>₹<?= number_format($viewTransaction['amount'], 2) ?></strong></div>
                </div>
                <div class="row mb-3">
                    <div class="col-6"><strong>Reward Type</strong></div>
                    <div class="col-6"><span class="badge bg-<?= $viewTransaction['reward_type'] === 'credit' ? 'primary' : 'secondary' ?>"><?= ucfirst($viewTransaction['reward_type']) ?></span></div>
                </div>
                <div class="row mb-3">
                    <div class="col-6"><strong>Status</strong></div>
                    <div class="col-6"><span class="badge bg-<?= match($viewTransaction['status']) { 'pending' => 'warning', 'paid' => 'success', 'cancelled' => 'danger', 'failed' => 'dark', default => 'secondary' } ?>"><?= ucfirst($viewTransaction['status']) ?></span></div>
                </div>
                <div class="row mb-3">
                    <div class="col-6"><strong>Created</strong></div>
                    <div class="col-6"><?= date('M j, Y H:i', strtotime($viewTransaction['created_at'])) ?></div>
                </div>
                <hr>
                <div class="mb-3">
                    <strong>Description</strong>
                    <p><?= htmlspecialchars($viewTransaction['description'] ?? '—') ?></p>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
<script>document.addEventListener('DOMContentLoaded',()=>{new bootstrap.Modal(document.getElementById('viewTransactionModal')).show();});</script>
<?php endif; ?>

<?php if ($editTransaction): ?>
<!-- Edit Transaction Modal -->
<div class="modal fade" id="editTransactionModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form method="POST" class="modal-content">
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="transaction_id" value="<?= $editTransaction['id'] ?>">
            <div class="modal-header">
                <h5 class="modal-title">Edit Referral Transaction</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Referrer *</label>
                        <select name="referrer_id" class="form-select" required>
                            <option value="">-- Select Referrer --</option>
                            <?php foreach ($customers as $c): ?>
                                <option value="<?= $c['id'] ?>" <?= $editTransaction['referrer_id'] == $c['id'] ? 'selected' : '' ?>><?= htmlspecialchars($c['name']) ?> (<?= htmlspecialchars($c['email']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Referred *</label>
                        <select name="referred_id" class="form-select" required>
                            <option value="">-- Select Referred --</option>
                            <?php foreach ($customers as $c): ?>
                                <option value="<?= $c['id'] ?>" <?= $editTransaction['referred_id'] == $c['id'] ? 'selected' : '' ?>><?= htmlspecialchars($c['name']) ?> (<?= htmlspecialchars($c['email']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-4 mb-3">
                        <label class="form-label">Campaign</label>
                        <select name="campaign_id" class="form-select">
                            <option value="">-- Select Campaign --</option>
                            <?php foreach ($campaigns as $c): ?>
                                <option value="<?= $c['id'] ?>" <?= $editTransaction['campaign_id'] == $c['id'] ? 'selected' : '' ?>><?= htmlspecialchars($c['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4 mb-3">
                        <label class="form-label">Order ID</label>
                        <input type="number" name="order_id" class="form-control" value="<?= $editTransaction['order_id'] ?? '' ?>" placeholder="Optional">
                    </div>
                    <div class="col-md-4 mb-3">
                        <label class="form-label">Amount (₹) *</label>
                        <input type="number" name="amount" class="form-control" value="<?= $editTransaction['amount'] ?>" step="0.01" min="0" required>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Status</label>
                        <select name="status" class="form-select">
                            <option value="pending" <?= $editTransaction['status'] === 'pending' ? 'selected' : '' ?>>Pending</option>
                            <option value="paid" <?= $editTransaction['status'] === 'paid' ? 'selected' : '' ?>>Paid</option>
                            <option value="cancelled" <?= $editTransaction['status'] === 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
                            <option value="failed" <?= $editTransaction['status'] === 'failed' ? 'selected' : '' ?>>Failed</option>
                        </select>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Reward Type</label>
                        <select name="reward_type" class="form-select">
                            <option value="credit" <?= $editTransaction['reward_type'] === 'credit' ? 'selected' : '' ?>>Credit</option>
                            <option value="discount" <?= $editTransaction['reward_type'] === 'discount' ? 'selected' : '' ?>>Discount</option>
                            <option value="cash" <?= $editTransaction['reward_type'] === 'cash' ? 'selected' : '' ?>>Cash</option>
                            <option value="points" <?= $editTransaction['reward_type'] === 'points' ? 'selected' : '' ?>>Points</option>
                        </select>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Description</label>
                    <textarea name="description" class="form-control" rows="2"><?= htmlspecialchars($editTransaction['description'] ?? '') ?></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Changes</button>
            </div>
        </form>
    </div>
</div>
<script>document.addEventListener('DOMContentLoaded',()=>{new bootstrap.Modal(document.getElementById('editTransactionModal')).show();});</script>
<?php endif; ?>

<?php require_once 'inc/footer.php'; ?>