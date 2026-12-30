<?php
$currentPage = 'ai_enterprise_usage';
$pageTitle = 'AI Usage Analytics';
require_once __DIR__ . '/inc/auth_check.php';
require_once __DIR__ . '/inc/header.php';
require_once __DIR__ . '/inc/sidebar.php';
require_once __DIR__ . '/../ai-enterprise/app.php';

$db = Database::getInstance();

// Date range filter
$dateFrom = $_GET['date_from'] ?? date('Y-m-d', strtotime('-30 days'));
$dateTo = $_GET['date_to'] ?? date('Y-m-d');

// Summary stats
$totalChats = $db->fetchOne("SELECT COUNT(*) as count FROM ai_chat_sessions WHERE DATE(created_at) BETWEEN ? AND ?", [$dateFrom, $dateTo])['count'];
$totalMessages = $db->fetchOne("SELECT COUNT(*) as count FROM ai_chat_messages WHERE DATE(created_at) BETWEEN ? AND ?", [$dateFrom, $dateTo])['count'];
$totalTokens = $db->fetchOne("SELECT COALESCE(SUM(total_tokens), 0) as total FROM ai_usage_logs WHERE DATE(created_at) BETWEEN ? AND ?", [$dateFrom, $dateTo])['total'];
$totalCost = $db->fetchOne("SELECT COALESCE(SUM(cost_usd), 0) as total FROM ai_usage_logs WHERE DATE(created_at) BETWEEN ? AND ?", [$dateFrom, $dateTo])['total'];
$uniqueUsers = $db->fetchOne("SELECT COUNT(DISTINCT user_id) as count FROM ai_usage_logs WHERE DATE(created_at) BETWEEN ? AND ?", [$dateFrom, $dateTo])['count'];

// Daily breakdown
$dailyStats = $db->fetchAll("
    SELECT DATE(created_at) as date,
           COUNT(DISTINCT session_id) as sessions,
           COUNT(*) as messages,
           COALESCE(SUM(total_tokens), 0) as tokens,
           COALESCE(SUM(cost_usd), 0) as cost
    FROM ai_usage_logs
    WHERE DATE(created_at) BETWEEN ? AND ?
    GROUP BY DATE(created_at)
    ORDER BY date DESC
", [$dateFrom, $dateTo]);

// Model breakdown
$modelStats = $db->fetchAll("
    SELECT model_id,
           COUNT(*) as requests,
           COALESCE(SUM(total_tokens), 0) as tokens,
           COALESCE(SUM(cost_usd), 0) as cost,
           COALESCE(AVG(latency_ms), 0) as avg_latency
    FROM ai_usage_logs
    WHERE DATE(created_at) BETWEEN ? AND ?
    GROUP BY model_id
    ORDER BY requests DESC
", [$dateFrom, $dateTo]);

// Category breakdown
$categoryStats = $db->fetchAll("
    SELECT c.name as category,
           COUNT(*) as requests,
           COALESCE(SUM(total_tokens), 0) as tokens
    FROM ai_usage_logs ul
    LEFT JOIN ai_categories c ON ul.category = c.category_key
    WHERE DATE(ul.created_at) BETWEEN ? AND ?
    GROUP BY c.name
    ORDER BY requests DESC
", [$dateFrom, $dateTo]);

// Top users
$topUsers = $db->fetchAll("
    SELECT u.name, u.email,
           COUNT(*) as requests,
           COALESCE(SUM(total_tokens), 0) as tokens,
           COALESCE(SUM(cost_usd), 0) as cost
    FROM ai_usage_logs ul
    JOIN users u ON ul.user_id = u.id
    WHERE DATE(ul.created_at) BETWEEN ? AND ?
    GROUP BY u.id
    ORDER BY tokens DESC
    LIMIT 20
", [$dateFrom, $dateTo]);
?>
<div class="main-content">
    <header class="content-header">
        <h1><i class="fas fa-chart-bar"></i> AI Usage Analytics</h1>
    </header>

    <!-- Date Range Filter -->
    <div class="card mb-4">
        <div class="card-body">
            <form method="GET" class="form-inline">
                <div class="form-group">
                    <label>From</label>
                    <input type="date" name="date_from" value="<?= e($dateFrom) ?>" class="form-control">
                </div>
                <div class="form-group">
                    <label>To</label>
                    <input type="date" name="date_to" value="<?= e($dateTo) ?>" class="form-control">
                </div>
                <button type="submit" class="btn btn-primary"><i class="fas fa-filter"></i> Apply</button>
                <a href="ai_enterprise_usage.php" class="btn btn-secondary">Reset</a>
            </form>
        </div>
    </div>

    <!-- Summary Cards -->
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-icon"><i class="fas fa-comments"></i></div>
            <div class="stat-info">
                <span class="stat-value"><?= number_format($totalChats) ?></span>
                <span class="stat-label">Chat Sessions</span>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon"><i class="fas fa-envelope"></i></div>
            <div class="stat-info">
                <span class="stat-value"><?= number_format($totalMessages) ?></span>
                <span class="stat-label">Messages</span>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon"><i class="fas fa-brain"></i></div>
            <div class="stat-info">
                <span class="stat-value"><?= number_format($totalTokens) ?></span>
                <span class="stat-label">Tokens Used</span>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon"><i class="fas fa-dollar-sign"></i></div>
            <div class="stat-info">
                <span class="stat-value">$<?= number_format($totalCost, 4) ?></span>
                <span class="stat-label">Estimated Cost</span>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon"><i class="fas fa-users"></i></div>
            <div class="stat-info">
                <span class="stat-value"><?= number_format($uniqueUsers) ?></span>
                <span class="stat-label">Active Users</span>
            </div>
        </div>
    </div>

    <!-- Daily Trend -->
    <div class="card mt-4">
        <div class="card-header"><h2>Daily Usage Trend</h2></div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Sessions</th>
                            <th>Messages</th>
                            <th>Tokens</th>
                            <th>Cost (USD)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($dailyStats as $day): ?>
                        <tr>
                            <td><?= e($day['date']) ?></td>
                            <td><?= number_format($day['sessions']) ?></td>
                            <td><?= number_format($day['messages']) ?></td>
                            <td><?= number_format($day['tokens']) ?></td>
                            <td>$<?= number_format($day['cost'], 4) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Model Breakdown -->
    <div class="card mt-4">
        <div class="card-header"><h2>Usage by Model</h2></div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Model</th>
                            <th>Requests</th>
                            <th>Tokens</th>
                            <th>Cost (USD)</th>
                            <th>Avg Latency (ms)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($modelStats as $model): ?>
                        <tr>
                            <td><code><?= e($model['model_id']) ?></code></td>
                            <td><?= number_format($model['requests']) ?></td>
                            <td><?= number_format($model['tokens']) ?></td>
                            <td>$<?= number_format($model['cost'], 4) ?></td>
                            <td><?= number_format($model['avg_latency'], 0) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Category Breakdown -->
    <div class="card mt-4">
        <div class="card-header"><h2>Usage by Category</h2></div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Category</th>
                            <th>Requests</th>
                            <th>Tokens</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($categoryStats as $cat): ?>
                        <tr>
                            <td><?= e($cat['category'] ?? 'Uncategorized') ?></td>
                            <td><?= number_format($cat['requests']) ?></td>
                            <td><?= number_format($cat['tokens']) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Top Users -->
    <div class="card mt-4">
        <div class="card-header"><h2>Top Users by Token Usage</h2></div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>User</th>
                            <th>Email</th>
                            <th>Requests</th>
                            <th>Tokens</th>
                            <th>Cost (USD)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($topUsers as $user): ?>
                        <tr>
                            <td><?= e($user['name']) ?></td>
                            <td><?= e($user['email']) ?></td>
                            <td><?= number_format($user['requests']) ?></td>
                            <td><?= number_format($user['tokens']) ?></td>
                            <td>$<?= number_format($user['cost'], 4) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/inc/footer.php'; ?>