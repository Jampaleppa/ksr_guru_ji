<?php
// ============================================================
// admin/suggestions.php - Missing Product Suggestion Management
// ============================================================
$currentPage = 'suggestions';
require_once __DIR__ . '/inc/auth_check.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/inc/functions.php';

$pdo = getDBConnection();
$message = '';
$error = '';

// Handle Actions (Approve, Reject, Sourced, Assign Delivery, Add to Catalog)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    $suggId = (int)($_POST['id'] ?? 0);

    if ($suggId > 0) {
        if ($action === 'update_status') {
            $newStatus = trim((string)($_POST['status'] ?? 'pending'));
            $adminNotes = trim((string)($_POST['admin_notes'] ?? ''));
            $supplierInfo = trim((string)($_POST['supplier_info'] ?? ''));
            $deliveryId = !empty($_POST['assigned_delivery_id']) ? (int)$_POST['assigned_delivery_id'] : null;

            $allowedStatuses = ['pending', 'under_review', 'approved', 'sourced', 'added_to_catalog', 'rejected', 'cancelled'];
            if (in_array($newStatus, $allowedStatuses, true)) {
                $stmt = $pdo->prepare("
                    UPDATE product_suggestions
                    SET status = ?, admin_notes = ?, supplier_info = ?,
                        assigned_delivery_id = ?, reviewed_by = ?, reviewed_at = CURRENT_TIMESTAMP
                    WHERE id = ?
                ");
                $adminId = $_SESSION['admin_auth_id'] ?? $_SESSION['admin_user_id'] ?? null;
                $stmt->execute([$newStatus, $adminNotes, $supplierInfo, $deliveryId, $adminId, $suggId]);
                $message = "Suggestion updated successfully to status: " . strtoupper($newStatus);
            } else {
                $error = "Invalid status selected.";
            }
        } elseif ($action === 'delete') {
            $stmt = $pdo->prepare("DELETE FROM product_suggestions WHERE id = ?");
            $stmt->execute([$suggId]);
            $message = "Suggestion removed.";
        }
    }
}

// Fetch Delivery Agents for assignment
$deliveryAgents = [];
try {
    $deliveryAgents = $pdo->query("SELECT id, name, phone FROM delivery_boys ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

// Filter by status
$statusFilter = trim((string)($_GET['status'] ?? ''));
$search = trim((string)($_GET['search'] ?? ''));
$sql = "SELECT s.*, db.name AS delivery_agent_name, db.phone AS delivery_agent_phone
        FROM product_suggestions s
        LEFT JOIN delivery_boys db ON s.assigned_delivery_id = db.id";
$params = [];
$where = [];
if ($statusFilter !== '') {
    $where[] = "s.status = ?";
    $params[] = $statusFilter;
}
if ($search !== '') {
    $where[] = "(s.product_name LIKE ? OR s.customer_name LIKE ? OR s.request_id LIKE ?)";
    $like = "%{$search}%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
if ($where) {
    $sql .= " WHERE " . implode(' AND ', $where);
}
$sql .= " ORDER BY s.id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$suggestions = $stmt->fetchAll(PDO::FETCH_ASSOC);

$counts = [
    'all' => 0, 'pending' => 0, 'under_review' => 0, 'approved' => 0,
    'sourced' => 0, 'added_to_catalog' => 0, 'rejected' => 0
];
try {
    $st = $pdo->query("SELECT status, COUNT(*) as c FROM product_suggestions GROUP BY status");
    while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
        if (isset($counts[$r['status']])) {
            $counts[$r['status']] = (int)$r['c'];
        }
        $counts['all'] += (int)$r['c'];
    }
} catch (Throwable $e) {}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Product Suggestions · KSR GURU JI Admin</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="css/admin.css">
    <style>
        .badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 0.72rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }
        .badge-pending { background: #fef3c7; color: #b45309; }
        .badge-under_review { background: #e0f2fe; color: #0369a1; }
        .badge-approved { background: #dcfce7; color: #15803d; }
        .badge-sourced { background: #f3e8ff; color: #7e22ce; }
        .badge-added_to_catalog { background: #bbf7d0; color: #166534; }
        .badge-rejected { background: #fee2e2; color: #b91c1c; }
        .badge-cancelled { background: #f1f5f9; color: #64748b; }
        .filter-bar {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            align-items: center;
            margin-bottom: 18px;
            background: #fff;
            padding: 14px 16px;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
        }
        .filter-tabs {
            display: flex;
            gap: 6px;
            flex-wrap: wrap;
            flex: 1 1 auto;
        }
        .filter-tab {
            padding: 7px 14px;
            border-radius: 999px;
            background: #fff;
            text-decoration: none;
            color: #475569;
            font-size: 0.84rem;
            font-weight: 600;
            border: 1px solid #cbd5e1;
            white-space: nowrap;
        }
        .filter-tab:hover { border-color: #0f7b3a; color: #0f7b3a; }
        .filter-tab.active { background: #0f7b3a; color: #fff; border-color: #0f7b3a; }
        .search-box {
            flex: 0 0 240px;
            display: flex;
            gap: 6px;
        }
        .search-box input {
            flex: 1;
            padding: 8px 12px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            font-size: 0.9rem;
        }
        .search-box button {
            padding: 8px 14px;
            border: none;
            background: #0f7b3a;
            color: #fff;
            border-radius: 8px;
            font-weight: 700;
            font-size: 0.88rem;
            cursor: pointer;
        }
        .search-box button:hover { background: #0d6633; }
        .empty-state {
            text-align: center;
            padding: 48px 20px;
            color: #64748b;
        }
        .empty-state i { font-size: 3rem; margin-bottom: 12px; color: #cbd5e1; }
        .empty-state h3 { margin: 0 0 6px; color: #334155; }
        .table-wrap {
            overflow-x: auto;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            background: #fff;
        }
        table.sugg-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 700px;
        }
        table.sugg-table th,
        table.sugg-table td {
            padding: 11px 14px;
            text-align: left;
            border-bottom: 1px solid #f1f5f9;
            font-size: 0.88rem;
        }
        table.sugg-table th {
            background: #f8fafc;
            color: #475569;
            font-weight: 700;
            text-transform: uppercase;
            font-size: 0.75rem;
            letter-spacing: 0.5px;
            position: sticky;
            top: 0;
            z-index: 2;
        }
        table.sugg-table tr:last-child td { border-bottom: none; }
        table.sugg-table tr:hover td { background: #f8fafc; }
        .req-id {
            font-family: ui-monospace, SFMono-Regular, monospace;
            font-size: 0.8rem;
            font-weight: 700;
            color: #0f7b3a;
        }
        .agent-chip {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: #eef2ff;
            color: #3730a3;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 0.78rem;
            font-weight: 700;
        }
        .agent-chip i { color: #4338ca; }
        .no-agent { color: #94a3b8; font-size: 0.82rem; font-style: italic; }
        .actions-cell {
            display: flex;
            gap: 6px;
            flex-wrap: wrap;
        }
        .btn-sm {
            padding: 5px 11px;
            font-size: 0.8rem;
            font-weight: 700;
            border-radius: 6px;
            border: 1px solid transparent;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            line-height: 1;
        }
        .btn-sm-primary { background: #0f7b3a; color: #fff; border-color: #0f7b3a; }
        .btn-sm-primary:hover { background: #0d6633; }
        .btn-sm-outline { background: #fff; color: #475569; border-color: #cbd5e1; }
        .btn-sm-outline:hover { background: #f1f5f9; border-color: #94a3b8; }
        .btn-sm-danger { background: #fee2e2; color: #b91c1c; border-color: #fecaca; }
        .btn-sm-danger:hover { background: #fecaca; }
        /* Modal */
        .modal-overlay {
            position: fixed;
            inset: 0;
            background: rgba(2, 6, 23, 0.45);
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 1000;
            padding: 20px;
        }
        .modal-overlay.open { display: flex; }
        .modal {
            background: #fff;
            border-radius: 12px;
            width: 100%;
            max-width: 460px;
            max-height: 90vh;
            overflow-y: auto;
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
        }
        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 16px 20px;
            border-bottom: 1px solid #e2e8f0;
        }
        .modal-header h3 { margin: 0; font-size: 1.05rem; }
        .modal-close {
            background: none;
            border: none;
            font-size: 1.3rem;
            color: #64748b;
            cursor: pointer;
            line-height: 1;
        }
        .modal-body { padding: 18px 20px; }
        .modal-body label {
            display: block;
            font-size: 0.82rem;
            font-weight: 700;
            color: #475569;
            margin-bottom: 6px;
        }
        .modal-body select,
        .modal-body input,
        .modal-body textarea {
            width: 100%;
            padding: 9px 12px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            font-size: 0.92rem;
            font-family: inherit;
            margin-bottom: 14px;
            background: #fff;
        }
        .modal-body select:focus,
        .modal-body input:focus,
        .modal-body textarea:focus {
            outline: none;
            border-color: #0f7b3a;
        }
        .req-id-chip {
            display: inline-block;
            background: #ecfdf5;
            color: #065f46;
            padding: 5px 10px;
            border-radius: 6px;
            font-size: 0.8rem;
            font-weight: 700;
            font-family: ui-monospace, SFMono-Regular, monospace;
            margin-bottom: 10px;
        }
        .modal-footer {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            padding: 14px 20px;
            border-top: 1px solid #e2e8f0;
        }
        .alert {
            padding: 11px 16px;
            border-radius: 8px;
            margin-bottom: 16px;
            font-size: 0.92rem;
            font-weight: 600;
        }
        .alert-success { background: #dcfce7; color: #15803d; border: 1px solid #bbf7d0; }
        .alert-error { background: #fee2e2; color: #b91c1c; border: 1px solid #fecaca; }
        @media (max-width: 640px) {
            .filter-bar { flex-direction: column; align-items: stretch; }
            .search-box { flex: 1 1 auto; }
            .table-wrap { border: none; }
            table.sugg-table th,
            table.sugg-table td {
                padding: 10px 12px;
                font-size: 0.82rem;
            }
            .modal { margin: 12px; width: auto; }
        }
    </style>
</head>
<body>
    <?php include 'inc/header.php'; ?>
    <div class="admin-container">
        <?php include 'inc/sidebar.php'; ?>
        <main class="main-content">
            <div class="page-header" style="display:flex; justify-content:space-between; align-items:center; margin-bottom:20px;">
                <div>
                    <h1><i class="fas fa-lightbulb"></i> Customer Product Suggestions</h1>
                    <p style="color:#64748b;">Review missing product requests from customers across all categories</p>
                </div>
                <a href="index.php" class="btn-sm btn-sm-outline" style="margin-left:auto;"><i class="fas fa-arrow-left"></i> Back</a>
            </div>

            <?php if ($error): ?>
                <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>
            <?php if ($message): ?>
                <div class="alert alert-success"><?= htmlspecialchars($message) ?></div>
            <?php endif; ?>

            <div class="filter-bar">
                <div class="filter-tabs">
                    <a href="suggestions.php<?= $search ? '&' : '?' ?>status=" class="filter-tab <?= $statusFilter === '' ? 'active' : '' ?>">
                        All (<?= $counts['all']; ?>)
                    </a>
                    <a href="suggestions.php<?= $search ? '&' : '?' ?>status=pending" class="filter-tab <?= $statusFilter === 'pending' ? 'active' : '' ?>">
                        Pending (<?= $counts['pending']; ?>)
                    </a>
                    <a href="suggestions.php<?= $search ? '&' : '?' ?>status=under_review" class="filter-tab <?= $statusFilter === 'under_review' ? 'active' : '' ?>">
                        Under Review (<?= $counts['under_review']; ?>)
                    </a>
                    <a href="suggestions.php<?= $search ? '&' : '?' ?>status=approved" class="filter-tab <?= $statusFilter === 'approved' ? 'active' : '' ?>">
                        Approved (<?= $counts['approved']; ?>)
                    </a>
                    <a href="suggestions.php<?= $search ? '&' : '?' ?>status=sourced" class="filter-tab <?= $statusFilter === 'sourced' ? 'active' : '' ?>">
                        Sourced (<?= $counts['sourced']; ?>)
                    </a>
                    <a href="suggestions.php<?= $search ? '&' : '?' ?>status=added_to_catalog" class="filter-tab <?= $statusFilter === 'added_to_catalog' ? 'active' : '' ?>">
                        Added to Catalog (<?= $counts['added_to_catalog']; ?>)
                    </a>
                    <a href="suggestions.php<?= $search ? '&' : '?' ?>status=rejected" class="filter-tab <?= $statusFilter === 'rejected' ? 'active' : '' ?>">
                        Rejected (<?= $counts['rejected']; ?>)
                    </a>
                </div>
                <div class="search-box">
                    <input type="text" name="search" placeholder="Search product, customer, request ID…" value="<?= htmlspecialchars($search) ?>">
                    <button><i class="fas fa-search"></i> Search</button>
                </div>
            </div>

            <?php if (empty($suggestions)): ?>
                <div class="empty-state">
                    <i class="fas fa-inbox"></i>
                    <h3>No suggestions found</h3>
                    <p style="margin:0;">There are no product suggestions matching your filters.</p>
                </div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="sugg-table">
                        <thead>
                            <tr>
                                <th style="width:14%">Request ID</th>
                                <th>Product / Customer</th>
                                <th style="width:13%">Status</th>
                                <th style="width:15%">Delivery Agent</th>
                                <th style="width:14%">Created</th>
                                <th style="width:18%">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($suggestions as $row): ?>
                                <tr>
                                    <td><span class="req-id"><?= htmlspecialchars($row['request_id'] ?? '—') ?></span></td>
                                    <td>
                                        <div style="font-weight:700; color:#0f172a;"><?= htmlspecialchars($row['product_name'] ?? '—') ?></div>
                                        <div style="color:#64748b; font-size:0.82rem;"><?= htmlspecialchars($row['customer_name'] ?? '—') ?></div>
                                        <?php if ($row['category_name']): ?>
                                            <div style="color:#94a3b8; font-size:0.8rem;"><?= htmlspecialchars($row['category_name']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="badge badge-<?= str_replace(' ', '_', htmlspecialchars($row['status'] ?? 'pending')) ?>">
                                            <?= htmlspecialchars(ucfirst($row['status'] ?? 'pending')) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if (!empty($row['delivery_agent_name'])): ?>
                                            <span class="agent-chip"><i class="fas fa-user"></i> <?= htmlspecialchars($row['delivery_agent_name']) ?></span>
                                        <?php else: ?>
                                            <span class="no-agent">Unassigned</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= htmlspecialchars(date('d M Y', strtotime($row['created_at'] ?? ''))) ?></td>
                                    <td>
                                        <div class="actions-cell">
                                            <button type="button" class="btn-sm btn-sm-outline" onclick="openUpdateModal(<?= htmlspecialchars(json_encode([
                                                'id' => (int)$row['id'],
                                                'request_id' => htmlspecialchars($row['request_id'] ?? ''),
                                                'status' => $row['status'] ?? 'pending',
                                                'assigned_delivery_id' => $row['assigned_delivery_id'] ?? '',
                                                'supplier_info' => $row['supplier_info'] ?? '',
                                                'admin_notes' => $row['admin_notes'] ?? '',
                                            ])) ?>)" title="Edit suggestion">
                                                <i class="fas fa-pen"></i> Edit
                                            </button>
                                            <form action="" method="post" style="margin:0; display:inline;" onsubmit="return confirm('Delete this suggestion? This cannot be undone.');">
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                                <button type="submit" class="btn-sm btn-sm-danger" title="Delete"><i class="fas fa-trash"></i></button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

        </main>
    </div>

    <!-- Edit Modal -->
    <div class="modal-overlay" id="manageModal">
        <div class="modal">
            <div class="modal-header">
                <h3><i class="fas fa-pen"></i> Update Suggestion</h3>
                <button type="button" class="modal-close" onclick="closeModal()">&times;</button>
            </div>
            <form method="post" action="" novalidate>
                <input type="hidden" name="action" value="update_status">
                <input type="hidden" name="id" id="modalId">
                <div class="modal-body">
                    <div class="req-id-chip" id="modalReqId"></div>
                    <label>Status</label>
                    <select name="status" id="modalStatus" required>
                        <option value="pending">Pending</option>
                        <option value="under_review">Under Review</option>
                        <option value="approved">Approved</option>
                        <option value="sourced">Sourced</option>
                        <option value="added_to_catalog">Added to Catalog</option>
                        <option value="rejected">Rejected</option>
                        <option value="cancelled">Cancelled</option>
                    </select>
                    <label>Delivery Agent Assignment</label>
                    <select name="assigned_delivery_id" id="modalDelivery">
                        <option value="">— Unassigned —</option>
                        <?php foreach ($deliveryAgents as $agent): ?>
                            <option value="<?= (int)$agent['id'] ?>"><?= htmlspecialchars($agent['name']) ?> (<?= htmlspecialchars($agent['phone']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                    <label>Supplier & Cost Information</label>
                    <input type="text" name="supplier_info" id="modalSupplier" placeholder="e.g. Metro Cash & Carry, Local APMC wholesale, unit cost ₹120...">
                    <label>Admin Notes (Internal)</label>
                    <textarea name="admin_notes" id="modalNotes" rows="3" placeholder="Notes on procurement, stock arrival, customer notification..."></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn-sm btn-sm-outline" onclick="closeModal()">Cancel</button>
                    <button type="submit" class="btn-sm btn-sm-primary">Save Changes</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function openUpdateModal(data) {
            document.getElementById('modalId').value = data.id;
            document.getElementById('modalReqId').textContent = data.request_id;
            document.getElementById('modalStatus').value = data.status;
            document.getElementById('modalDelivery').value = data.assigned_delivery_id || '';
            document.getElementById('modalSupplier').value = data.supplier_info || '';
            document.getElementById('modalNotes').value = data.admin_notes || '';
            document.getElementById('manageModal').classList.add('open');
        }
        function closeModal() {
            document.getElementById('manageModal').classList.remove('open');
        }
        window.addEventListener('click', function(e) {
            if (e.target === document.getElementById('manageModal')) closeModal();
        });
    </script>
</body>
</html>
