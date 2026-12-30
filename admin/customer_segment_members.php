<?php
// ============================================================
// admin/customer_segment_members.php — Customer Segment Members
// Stage 14: Customer Growth & Marketing
// ============================================================
$currentPage = 'customer_segment_members';
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once 'inc/auth_check.php';
require_once '../config.php';
require_once 'inc/functions.php';

$pdo = getDBConnection();
$message = '';
$messageType = 'success';
$action = $_GET['action'] ?? 'list';
$segmentId = (int)($_GET['segment_id'] ?? 0);

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postAction = $_POST['action'] ?? '';
    
    if ($postAction === 'add_member') {
        $customerId = (int)($_POST['customer_id'] ?? 0);
        $segId = (int)($_POST['segment_id'] ?? 0);
        try {
            $pdo->prepare("
                INSERT IGNORE INTO customer_segment_members (segment_id, customer_id, added_at)
                VALUES (?, ?, NOW())
            ")->execute([$segId, $customerId]);
            $message = 'Customer added to segment.';
            header("Location: customer_segment_members.php?segment_id=$segId");
            exit;
        } catch (PDOException $e) {
            $message = 'Error: ' . $e->getMessage();
            $messageType = 'danger';
        }
    } elseif ($postAction === 'remove_member') {
        $memberId = (int)($_POST['member_id'] ?? 0);
        $segId = (int)($_POST['segment_id'] ?? 0);
        try {
            $pdo->prepare("DELETE FROM customer_segment_members WHERE id = ?")->execute([$memberId]);
            $message = 'Customer removed from segment.';
            header("Location: customer_segment_members.php?segment_id=$segId");
            exit;
        } catch (PDOException $e) {
            $message = 'Error: ' . $e->getMessage();
            $messageType = 'danger';
        }
    } elseif ($postAction === 'bulk_remove') {
        $segId = (int)($_POST['segment_id'] ?? 0);
        $memberIds = $_POST['member_ids'] ?? [];
        if (!empty($memberIds)) {
            $placeholders = implode(',', array_fill(0, count($memberIds), '?'));
            $stmt = $pdo->prepare("DELETE FROM customer_segment_members WHERE id IN ($placeholders)");
            $stmt->execute($memberIds);
            $message = count($memberIds) . ' customers removed from segment.';
            header("Location: customer_segment_members.php?segment_id=$segId");
            exit;
        }
    }
}

// Fetch all segments for filter
$segments = [];
try {
    $segments = $pdo->query("SELECT id, name FROM customer_segments WHERE is_active = 1 ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {}

// Fetch members for selected segment
$members = [];
$selectedSegment = null;
if ($segmentId > 0) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM customer_segments WHERE id = ?");
        $stmt->execute([$segmentId]);
        $selectedSegment = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {}
    
    try {
        $members = $pdo->prepare("
            SELECT csm.*, c.name as customer_name, c.email, c.phone, c.city, c.created_at as customer_created,
                   (SELECT COUNT(*) FROM orders o WHERE o.customer_id = c.id) as total_orders,
                   (SELECT COALESCE(SUM(total_amount), 0) FROM orders o WHERE o.customer_id = c.id) as total_spent
            FROM customer_segment_members csm
            JOIN customers c ON csm.customer_id = c.id
            WHERE csm.segment_id = ?
            ORDER BY csm.added_at DESC
        ");
        $stmt->execute([$segmentId]);
        $members = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {}
}

// Fetch available customers not in segment
$availableCustomers = [];
if ($segmentId > 0) {
    try {
        $availableCustomers = $pdo->prepare("
            SELECT c.id, c.name, c.email, c.phone, c.city
            FROM customers c
            WHERE c.id NOT IN (SELECT customer_id FROM customer_segment_members WHERE segment_id = ?)
            ORDER BY c.name
            LIMIT 100
        ");
        $availableCustomers->execute([$segmentId]);
        $availableCustomers = $availableCustomers->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {}
}

require_once 'inc/header.php';
?>
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2><i class="fas fa-users text-info"></i> Segment Members</h2>
    </div>

    <div class="card shadow-sm mb-4">
        <div class="card-body">
            <form method="GET" class="row g-3 align-items-end">
                <div class="col-md-4">
                    <label class="form-label">Select Segment *</label>
                    <select name="segment_id" class="form-select" required onchange="this.form.submit()">
                        <option value="">-- Select a Segment --</option>
                        <?php foreach ($segments as $seg): ?>
                            <option value="<?= $seg['id'] ?>" <?= $segmentId == $seg['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($seg['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php if ($segmentId > 0): ?>
                <div class="col-md-3">
                    <button type="button" class="btn btn-primary w-100" data-bs-toggle="modal" data-bs-target="#addMemberModal">
                        <i class="fas fa-user-plus me-1"></i> Add Member
                    </button>
                </div>
                <?php endif; ?>
            </form>
        </div>
    </div>

    <?php if (!empty($message)): ?>
        <div class="alert alert-<?= $messageType ?> alert-dismissible fade show" role="alert">
            <?= htmlspecialchars($message) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if ($segmentId > 0): ?>
    <div class="card shadow-sm">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="mb-0">
                <?= htmlspecialchars($selectedSegment['name'] ?? 'Unknown Segment') ?>
                <span class="badge bg-primary ms-2"><?= count($members) ?> Members</span>
            </h5>
            <?php if (!empty($members)): ?>
            <form method="POST" class="d-inline">
                <input type="hidden" name="action" value="bulk_remove">
                <input type="hidden" name="segment_id" value="<?= $segmentId ?>">
                <button type="submit" class="btn btn-sm btn-outline-danger" onclick="return confirm('Remove selected members from segment?')">
                    <i class="fas fa-user-minus me-1"></i> Remove Selected
                </button>
            </form>
            <?php endif; ?>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0 align-middle">
                    <thead class="table-dark">
                        <tr>
                            <th style="width: 40px;"><input type="checkbox" id="selectAll" class="form-check-input"></th>
                            <th>ID</th>
                            <th>Customer</th>
                            <th>Contact</th>
                            <th>Location</th>
                            <th>Orders</th>
                            <th>Total Spent</th>
                            <th>Added</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($members)): ?>
                            <tr><td colspan="9" class="text-center py-4 text-muted">No members in this segment.</td></tr>
                        <?php else: ?>
                            <?php foreach ($members as $m): ?>
                                <tr>
                                    <td><input type="checkbox" name="member_ids[]" value="<?= $m['id'] ?>" class="form-check-input member-checkbox"></td>
                                    <td>#<?= $m['id'] ?></td>
                                    <td><strong><?= htmlspecialchars($m['customer_name']) ?></strong></td>
                                    <td>
                                        <small><?= htmlspecialchars($m['email']) ?></small><br>
                                        <small class="text-muted"><?= htmlspecialchars($m['phone']) ?></small>
                                    </td>
                                    <td><small><?= htmlspecialchars($m['city'] ?? '—') ?></small></td>
                                    <td><?= $m['total_orders'] ?></td>
                                    <td>₹<?= number_format($m['total_spent'], 2) ?></td>
                                    <td><small><?= date('M j, Y', strtotime($m['added_at'])) ?></small></td>
                                    <td>
                                        <form method="POST" class="d-inline" onsubmit="return confirm('Remove this member from segment?')">
                                            <input type="hidden" name="action" value="remove_member">
                                            <input type="hidden" name="member_id" value="<?= $m['id'] ?>">
                                            <input type="hidden" name="segment_id" value="<?= $segmentId ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger"><i class="fas fa-user-minus"></i></button>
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
    <?php endif; ?>
</div>

<!-- Add Member Modal -->
<?php if ($segmentId > 0): ?>
<div class="modal fade" id="addMemberModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form method="POST" class="modal-content">
            <input type="hidden" name="action" value="add_member">
            <input type="hidden" name="segment_id" value="<?= $segmentId ?>">
            <div class="modal-header">
                <h5 class="modal-title">Add Member to <?= htmlspecialchars($selectedSegment['name'] ?? 'Segment') ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Select Customer(s) *</label>
                    <select name="customer_id" class="form-select" required>
                        <option value="">-- Select Customer --</option>
                        <?php foreach ($availableCustomers as $c): ?>
                            <option value="<?= $c['id'] ?>">
                                <?= htmlspecialchars($c['name']) ?> (<?= htmlspecialchars($c['email']) ?>) - <?= htmlspecialchars($c['city'] ?? 'N/A') ?>
                            </option>
                        <?php endforeach; ?>
                        <?php if (empty($availableCustomers)): ?>
                            <option value="" disabled>All customers are already in this segment</option>
                        <?php endif; ?>
                    </select>
                </div>
                <?php if (empty($availableCustomers)): ?>
                    <div class="alert alert-info">All customers are already members of this segment.</div>
                <?php endif; ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary" <?= empty($availableCustomers) ? 'disabled' : '' ?>>Add Member</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<script>
document.getElementById('selectAll')?.addEventListener('change', function() {
    document.querySelectorAll('.member-checkbox').forEach(cb => cb.checked = this.checked);
});
</script>

<?php require_once 'inc/footer.php'; ?>