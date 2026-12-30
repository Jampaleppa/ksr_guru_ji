<?php
// ============================================================
// admin/omnichannel_support.php — Omnichannel Support & Helpdesk
// ============================================================
$currentPage = 'support_threads';
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once 'inc/auth_check.php';
require_once '../config.php';
require_once 'inc/functions.php';

$pdo = getDBConnection();
$message = '';
$messageType = 'success';

// Handle Thread Status / Assignment updates
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'update_thread') {
        $threadId = (int)($_POST['thread_id'] ?? 0);
        $status = $_POST['status'] ?? 'open';
        $priority = $_POST['priority'] ?? 'medium';
        $assignedTo = !empty($_POST['assigned_to']) ? (int)$_POST['assigned_to'] : null;
        
        try {
            $stmt = $pdo->prepare("UPDATE support_threads SET status = ?, priority = ?, assigned_to = ?, updated_at = NOW() WHERE id = ?");
            $stmt->execute([$status, $priority, $assignedTo, $threadId]);
            $message = "Support thread #$threadId updated successfully.";
        } catch (PDOException $e) {
            $message = "Error: " . $e->getMessage();
            $messageType = 'danger';
        }
    } elseif ($action === 'add_reply') {
        $threadId = (int)($_POST['thread_id'] ?? 0);
        $replyBody = trim($_POST['message_body'] ?? '');
        $isInternal = isset($_POST['is_internal_note']) ? 1 : 0;
        $agentId = $_SESSION['admin_id'] ?? 1;
        
        if (!empty($replyBody) && $threadId > 0) {
            try {
                $stmt = $pdo->prepare("INSERT INTO support_messages (thread_id, sender_type, sender_id, message_body, is_internal_note, created_at) VALUES (?, 'agent', ?, ?, ?, NOW())");
                $stmt->execute([$threadId, $agentId, $replyBody, $isInternal]);
                
                // Update thread updated_at
                $pdo->prepare("UPDATE support_threads SET updated_at = NOW() WHERE id = ?")->execute([$threadId]);
                $message = "Reply posted successfully.";
            } catch (PDOException $e) {
                $message = "Error posting reply: " . $e->getMessage();
                $messageType = 'danger';
            }
        }
    }
}

$activeTab = $_GET['tab'] ?? 'threads';
$filterThreadId = (int)($_GET['thread_id'] ?? 0);

// Fetch data safely
$threads = [];
$messages = [];
$handoffs = [];
$feedbacks = [];
$consents = [];
$agents = [];

try {
    $threads = $pdo->query("SELECT t.*, u.name as customer_name, u.email as customer_email FROM support_threads t LEFT JOIN users u ON t.customer_id = u.id ORDER BY t.updated_at DESC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {}

try {
    $agents = $pdo->query("SELECT id, name FROM admins ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {}

if ($filterThreadId > 0) {
    try {
        $stmt = $pdo->prepare("SELECT m.*, a.name as agent_name FROM support_messages m LEFT JOIN admins a ON m.sender_type = 'agent' AND m.sender_id = a.id WHERE m.thread_id = ? ORDER BY m.created_at ASC");
        $stmt->execute([$filterThreadId]);
        $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {}
}

try {
    $handoffs = $pdo->query("SELECT h.*, t.title as thread_title FROM support_handoffs h LEFT JOIN support_threads t ON h.thread_id = t.id ORDER BY h.id DESC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {}

try {
    $feedbacks = $pdo->query("SELECT f.*, t.title as thread_title FROM support_feedback f LEFT JOIN support_threads t ON f.thread_id = t.id ORDER BY f.id DESC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {}

try {
    $consents = $pdo->query("SELECT c.*, u.name as customer_name, u.email as customer_email FROM channel_consents c LEFT JOIN users u ON c.customer_id = u.id ORDER BY c.id DESC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {}

require_once 'inc/header.php';
?>
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2><i class="fas fa-headset text-primary"></i> Omnichannel Support & Helpdesk (Stage 16)</h2>
    </div>

    <?php if (!empty($message)): ?>
        <div class="alert alert-<?= $messageType ?> alert-dismissible fade show" role="alert">
            <?= htmlspecialchars($message) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <ul class="nav nav-tabs mb-4">
        <li class="nav-item">
            <a class="nav-link <?= $activeTab === 'threads' ? 'active' : '' ?>" href="?tab=threads">
                <i class="fas fa-comments me-1"></i> Support Threads (<?= count($threads) ?>)
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $activeTab === 'handoffs' ? 'active' : '' ?>" href="?tab=handoffs">
                <i class="fas fa-robot me-1"></i> Bot Handoffs (<?= count($handoffs) ?>)
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $activeTab === 'feedback' ? 'active' : '' ?>" href="?tab=feedback">
                <i class="fas fa-star me-1"></i> Support Feedback (<?= count($feedbacks) ?>)
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $activeTab === 'consents' ? 'active' : '' ?>" href="?tab=consents">
                <i class="fas fa-sliders-h me-1"></i> Channel Consents (<?= count($consents) ?>)
            </a>
        </li>
    </ul>

    <div class="tab-content">
        <!-- Support Threads -->
        <?php if ($activeTab === 'threads'): ?>
            <div class="row">
                <div class="<?= $filterThreadId > 0 ? 'col-md-6' : 'col-md-12' ?>">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white font-weight-bold">
                            <i class="fas fa-list me-1"></i> All Support Tickets
                        </div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-hover mb-0 align-middle">
                                    <thead class="table-dark">
                                        <tr>
                                            <th>ID</th>
                                            <th>Channel</th>
                                            <th>Subject / Title</th>
                                            <th>Customer</th>
                                            <th>Priority</th>
                                            <th>Status</th>
                                            <th>Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($threads)): ?>
                                            <tr><td colspan="7" class="text-center py-4 text-muted">No support threads found.</td></tr>
                                        <?php else: ?>
                                            <?php foreach ($threads as $t): ?>
                                                <tr class="<?= $t['id'] == $filterThreadId ? 'table-active' : '' ?>">
                                                    <td>#<?= $t['id'] ?></td>
                                                    <td>
                                                        <span class="badge bg-secondary"><?= strtoupper(htmlspecialchars($t['channel'] ?? 'web')) ?></span>
                                                    </td>
                                                    <td><strong><?= htmlspecialchars($t['title'] ?? 'No Title') ?></strong></td>
                                                    <td><small><?= htmlspecialchars($t['customer_name'] ?? $t['customer_email'] ?? 'Guest') ?></small></td>
                                                    <td>
                                                        <?php
                                                        $pBadge = match($t['priority'] ?? 'medium') {
                                                            'urgent' => 'danger',
                                                            'high' => 'warning',
                                                            'low' => 'info',
                                                            default => 'secondary'
                                                        };
                                                        ?>
                                                        <span class="badge bg-<?= $pBadge ?>"><?= ucfirst(htmlspecialchars($t['priority'] ?? 'medium')) ?></span>
                                                    </td>
                                                    <td>
                                                        <span class="badge bg-<?= $t['status'] === 'resolved' ? 'success' : ($t['status'] === 'open' ? 'danger' : 'warning') ?>">
                                                            <?= ucfirst(htmlspecialchars($t['status'] ?? 'open')) ?>
                                                        </span>
                                                    </td>
                                                    <td>
                                                        <a href="?tab=threads&thread_id=<?= $t['id'] ?>" class="btn btn-sm btn-primary"><i class="fas fa-eye"></i> View</a>
                                                        <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#editThreadModal<?= $t['id'] ?>"><i class="fas fa-edit"></i></button>

                                                        <!-- Edit Modal -->
                                                        <div class="modal fade" id="editThreadModal<?= $t['id'] ?>" tabindex="-1">
                                                            <div class="modal-dialog">
                                                                <form method="POST" class="modal-content">
                                                                    <input type="hidden" name="action" value="update_thread">
                                                                    <input type="hidden" name="thread_id" value="<?= $t['id'] ?>">
                                                                    <div class="modal-header">
                                                                        <h5 class="modal-title">Update Ticket #<?= $t['id'] ?></h5>
                                                                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                                    </div>
                                                                    <div class="modal-body">
                                                                        <div class="mb-3">
                                                                            <label class="form-label">Status</label>
                                                                            <select name="status" class="form-select">
                                                                                <option value="open" <?= $t['status'] === 'open' ? 'selected' : '' ?>>Open</option>
                                                                                <option value="pending" <?= $t['status'] === 'pending' ? 'selected' : '' ?>>Pending</option>
                                                                                <option value="resolved" <?= $t['status'] === 'resolved' ? 'selected' : '' ?>>Resolved</option>
                                                                                <option value="closed" <?= $t['status'] === 'closed' ? 'selected' : '' ?>>Closed</option>
                                                                            </select>
                                                                        </div>
                                                                        <div class="mb-3">
                                                                            <label class="form-label">Priority</label>
                                                                            <select name="priority" class="form-select">
                                                                                <option value="low" <?= $t['priority'] === 'low' ? 'selected' : '' ?>>Low</option>
                                                                                <option value="medium" <?= $t['priority'] === 'medium' ? 'selected' : '' ?>>Medium</option>
                                                                                <option value="high" <?= $t['priority'] === 'high' ? 'selected' : '' ?>>High</option>
                                                                                <option value="urgent" <?= $t['priority'] === 'urgent' ? 'selected' : '' ?>>Urgent</option>
                                                                            </select>
                                                                        </div>
                                                                        <div class="mb-3">
                                                                            <label class="form-label">Assign Agent</label>
                                                                            <select name="assigned_to" class="form-select">
                                                                                <option value="">-- Unassigned --</option>
                                                                                <?php foreach ($agents as $ag): ?>
                                                                                    <option value="<?= $ag['id'] ?>" <?= $t['assigned_to'] == $ag['id'] ? 'selected' : '' ?>><?= htmlspecialchars($ag['name']) ?></option>
                                                                                <?php endforeach; ?>
                                                                            </select>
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
                </div>

                <?php if ($filterThreadId > 0): ?>
                    <div class="col-md-6">
                        <div class="card shadow-sm">
                            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                                <span><i class="fas fa-comments me-1"></i> Messages for Ticket #<?= $filterThreadId ?></span>
                                <a href="?tab=threads" class="btn btn-sm btn-outline-secondary"><i class="fas fa-times"></i> Close</a>
                            </div>
                            <div class="card-body p-3" style="max-height: 400px; overflow-y: auto;">
                                <?php if (empty($messages)): ?>
                                    <p class="text-muted text-center py-4">No messages in this thread yet.</p>
                                <?php else: ?>
                                    <?php foreach ($messages as $msg): ?>
                                        <div class="mb-3 p-3 rounded <?= $msg['is_internal_note'] ? 'bg-warning bg-opacity-25 border border-warning' : ($msg['sender_type'] === 'agent' ? 'bg-light border text-end ms-5' : 'bg-white border me-5') ?>">
                                            <div class="d-flex justify-content-between mb-1">
                                                <small class="fw-bold">
                                                    <?= $msg['sender_type'] === 'agent' ? ($msg['agent_name'] ?? 'Agent') : ucfirst($msg['sender_type']) ?>
                                                    <?= $msg['is_internal_note'] ? '<span class="badge bg-warning text-dark me-1">INTERNAL NOTE</span>' : '' ?>
                                                </small>
                                                <small class="text-muted"><?= htmlspecialchars($msg['created_at']) ?></small>
                                            </div>
                                            <div><?= nl2br(htmlspecialchars($msg['message_body'])) ?></div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                            <div class="card-footer bg-white">
                                <form method="POST">
                                    <input type="hidden" name="action" value="add_reply">
                                    <input type="hidden" name="thread_id" value="<?= $filterThreadId ?>">
                                    <div class="mb-2">
                                        <textarea name="message_body" class="form-control" rows="3" placeholder="Type your response or internal note..." required></textarea>
                                    </div>
                                    <div class="d-flex justify-content-between align-items-center">
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="is_internal_note" id="internalNoteCheck">
                                            <label class="form-check-label text-muted small" for="internalNoteCheck">
                                                Internal Note (Not visible to customer)
                                            </label>
                                        </div>
                                        <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-paper-plane me-1"></i> Send Reply</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <!-- Handoffs Tab -->
        <?php if ($activeTab === 'handoffs'): ?>
            <div class="card shadow-sm">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0 align-middle">
                            <thead class="table-dark">
                                <tr>
                                    <th>ID</th>
                                    <th>Thread / Subject</th>
                                    <th>Bot Session ID</th>
                                    <th>Handoff Reason</th>
                                    <th>Status</th>
                                    <th>Handoff Time</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($handoffs)): ?>
                                    <tr><td colspan="6" class="text-center py-4 text-muted">No chatbot handoffs found.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($handoffs as $h): ?>
                                        <tr>
                                            <td>#<?= $h['id'] ?></td>
                                            <td><strong><?= htmlspecialchars($h['thread_title'] ?? 'Thread #' . $h['thread_id']) ?></strong></td>
                                            <td><code><?= htmlspecialchars($h['bot_session_id'] ?? '—') ?></code></td>
                                            <td><?= htmlspecialchars($h['reason'] ?? 'Customer requested human agent') ?></td>
                                            <td><span class="badge bg-info"><?= ucfirst(htmlspecialchars($h['handoff_status'] ?? 'pending')) ?></span></td>
                                            <td><?= htmlspecialchars($h['handed_off_at'] ?? $h['created_at'] ?? '—') ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- Feedback Tab -->
        <?php if ($activeTab === 'feedback'): ?>
            <div class="card shadow-sm">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0 align-middle">
                            <thead class="table-dark">
                                <tr>
                                    <th>ID</th>
                                    <th>Ticket Title</th>
                                    <th>Rating</th>
                                    <th>Comments</th>
                                    <th>Submitted At</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($feedbacks)): ?>
                                    <tr><td colspan="5" class="text-center py-4 text-muted">No support feedback found.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($feedbacks as $f): ?>
                                        <tr>
                                            <td>#<?= $f['id'] ?></td>
                                            <td><strong><?= htmlspecialchars($f['thread_title'] ?? 'Thread #' . $f['thread_id']) ?></strong></td>
                                            <td>
                                                <span class="text-warning">
                                                    <?= str_repeat('★', (int)($f['rating'] ?? 5)) ?>
                                                </span>
                                                <small class="text-muted">(<?= (int)($f['rating'] ?? 5) ?>/5)</small>
                                            </td>
                                            <td><?= htmlspecialchars($f['comments'] ?? 'No comments') ?></td>
                                            <td><?= htmlspecialchars($f['created_at'] ?? '—') ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- Channel Consents Tab -->
        <?php if ($activeTab === 'consents'): ?>
            <div class="card shadow-sm">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0 align-middle">
                            <thead class="table-dark">
                                <tr>
                                    <th>ID</th>
                                    <th>Customer</th>
                                    <th>Channel</th>
                                    <th>Opt-in Status</th>
                                    <th>Opted In At</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($consents)): ?>
                                    <tr><td colspan="5" class="text-center py-4 text-muted">No channel consents recorded.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($consents as $c): ?>
                                        <tr>
                                            <td>#<?= $c['id'] ?></td>
                                            <td><?= htmlspecialchars($c['customer_name'] ?? $c['customer_email'] ?? 'User #' . $c['customer_id']) ?></td>
                                            <td><span class="badge bg-secondary"><?= strtoupper(htmlspecialchars($c['channel'] ?? 'email')) ?></span></td>
                                            <td>
                                                <span class="badge bg-<?= !empty($c['is_opted_in']) ? 'success' : 'danger' ?>">
                                                    <?= !empty($c['is_opted_in']) ? 'OPTED IN' : 'OPTED OUT' ?>
                                                </span>
                                            </td>
                                            <td><?= htmlspecialchars($c['opted_in_at'] ?? $c['created_at'] ?? '—') ?></td>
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