<?php

// Auto-added by path updater
if (!defined('BASE_PATH')) {
    require_once __DIR__ . '/../config.php';
}
/**
 * Delivery Logs with Rejection Tracking
 * Shows all delivery activities including rejection reasons
 */

$page_title = 'Delivery Logs & Rejection History';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/delivery_workflow.php';
require_once __DIR__ . '/../location/header.php';

mhnz_reconcile_delivery_assignments($pdo);

$filters = [
    'type' => $_GET['type'] ?? '', // 'all', 'rejections', 'attempts', 'deliveries'
    'order_id' => $_GET['order_id'] ?? '',
    'staff_id' => $_GET['staff_id'] ?? '',
    'reason' => $_GET['reason'] ?? '',
    'date_from' => $_GET['date_from'] ?? '',
    'date_to' => $_GET['date_to'] ?? '',
    'search' => $_GET['search'] ?? '',
];

$where = [];
$params = [];

// Filter by type
if ($filters['type'] === 'rejections') {
    $where[] = "on.note_text LIKE '%rejected%'";
} elseif ($filters['type'] === 'attempts') {
    $where[] = "on.note_text LIKE '%attempt%'";
} elseif ($filters['type'] === 'deliveries') {
    $where[] = "on.note_text LIKE '%delivered%'";
}

if (!empty($filters['order_id'])) {
    $where[] = 'o.id = ?';
    $params[] = (int) $filters['order_id'];
}

if (!empty($filters['staff_id'])) {
    $where[] = 'on.staff_id = ?';
    $params[] = (int) $filters['staff_id'];
}

if (!empty($filters['reason'])) {
    $where[] = "on.note_text LIKE ?";
    $params[] = '%' . $filters['reason'] . '%';
}

if (!empty($filters['date_from'])) {
    $where[] = 'DATE(on.created_at) >= ?';
    $params[] = $filters['date_from'];
}

if (!empty($filters['date_to'])) {
    $where[] = 'DATE(on.created_at) <= ?';
    $params[] = $filters['date_to'];
}

if (!empty($filters['search'])) {
    $where[] = '(o.customer_name LIKE ? OR o.customer_phone LIKE ?)';
    $search = '%' . trim((string) $filters['search']) . '%';
    $params[] = $search;
    $params[] = $search;
}

$sql = "
    SELECT
        on.id,
        on.order_id,
        o.customer_name,
        o.customer_phone,
        on.note_text,
        on.staff_id,
        on.staff_name,
        on.created_at,
        o.total_amount,
        o.order_status
    FROM order_notes on
    LEFT JOIN orders o ON o.id = on.order_id
";

if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}

$sql .= ' ORDER BY on.created_at DESC LIMIT 500';

$logs = [];
$stats = [
    'total_logs' => 0,
    'rejections' => 0,
    'attempts' => 0,
    'deliveries' => 0,
];

// Get stats
try {
    $statsQuery = "
        SELECT 
            COUNT(*) as total,
            SUM(CASE WHEN note_text LIKE '%rejected%' THEN 1 ELSE 0 END) as rejections,
            SUM(CASE WHEN note_text LIKE '%attempt%' THEN 1 ELSE 0 END) as attempts,
            SUM(CASE WHEN note_text LIKE '%delivered%' THEN 1 ELSE 0 END) as deliveries
        FROM order_notes
        WHERE DATE(created_at) >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
    ";
    $statsResult = $pdo->query($statsQuery)->fetch(PDO::FETCH_ASSOC);
    $stats = [
        'total_logs' => (int) $statsResult['total'],
        'rejections' => (int) $statsResult['rejections'],
        'attempts' => (int) $statsResult['attempts'],
        'deliveries' => (int) $statsResult['deliveries'],
    ];

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $logs = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
}

// Helper function to detect log type
function getLogType($noteText) {
    if (stripos($noteText, 'rejected') !== false) {
        return 'rejection';
    } elseif (stripos($noteText, 'attempt') !== false) {
        return 'attempt';
    } elseif (stripos($noteText, 'delivered') !== false) {
        return 'delivery';
    } elseif (stripos($noteText, 'assigned') !== false) {
        return 'assignment';
    }
    return 'other';
}

// Helper to format rejection reason
function extractRejectionReason($noteText) {
    if (preg_match('/Reason:\s*(.+?)(?:\.|$)/i', $noteText, $matches)) {
        return trim($matches[1]);
    }
    return '';
}
?>

<section class="logs-shell">
    <article class="logs-panel">
        <div class="panel-head">
            <div>
                <h1>Delivery Logs & Rejection History</h1>
                <p>Complete activity log with rejection tracking</p>
            </div>
            <div class="stat-badges">
                <span class="badge"><?= $stats['total_logs'] ?> Total</span>
                <span class="badge badge-danger"><?= $stats['rejections'] ?> Rejections</span>
                <span class="badge badge-warning"><?= $stats['attempts'] ?> Attempts</span>
                <span class="badge badge-success"><?= $stats['deliveries'] ?> Delivered</span>
            </div>
        </div>

        <!-- Quick Filters -->
        <div style="display: flex; gap: 8px; margin-bottom: 15px; flex-wrap: wrap;">
            <a href="delivery_logs_advanced.php?type=all" class="filter-btn <?= $filters['type'] === '' || $filters['type'] === 'all' ? 'active' : '' ?>">All Logs</a>
            <a href="delivery_logs_advanced.php?type=rejections" class="filter-btn <?= $filters['type'] === 'rejections' ? 'active' : '' ?>">🚫 Rejections</a>
            <a href="delivery_logs_advanced.php?type=attempts" class="filter-btn <?= $filters['type'] === 'attempts' ? 'active' : '' ?>">⚠ Attempts</a>
            <a href="delivery_logs_advanced.php?type=deliveries" class="filter-btn <?= $filters['type'] === 'deliveries' ? 'active' : '' ?>">✓ Delivered</a>
        </div>

        <!-- Advanced Filters -->
        <form method="get" style="margin-bottom: 20px;">
            <input type="hidden" name="type" value="<?= htmlspecialchars($filters['type']) ?>">
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); gap: 10px;">
                <input type="text" name="search" placeholder="Search customer or phone" value="<?= htmlspecialchars($filters['search']) ?>" style="padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
                <select name="reason" style="padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
                    <option value="">All Reasons</option>
                    <option value="Too far" <?= $filters['reason'] === 'Too far' ? 'selected' : '' ?>>Too far</option>
                    <option value="Busy / Already on order" <?= $filters['reason'] === 'Busy / Already on order' ? 'selected' : '' ?>>Busy / Already on order</option>
                    <option value="Vehicle capacity issue" <?= $filters['reason'] === 'Vehicle capacity issue' ? 'selected' : '' ?>>Vehicle capacity issue</option>
                    <option value="Store not ready" <?= $filters['reason'] === 'Store not ready' ? 'selected' : '' ?>>Store not ready</option>
                    <option value="App / Network issue" <?= $filters['reason'] === 'App / Network issue' ? 'selected' : '' ?>>App / Network issue</option>
                </select>
                <input type="date" name="date_from" value="<?= htmlspecialchars($filters['date_from']) ?>" style="padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
                <input type="date" name="date_to" value="<?= htmlspecialchars($filters['date_to']) ?>" style="padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
                <button type="submit" style="padding: 8px 16px; background: #531d8c; color: white; border: none; border-radius: 4px; cursor: pointer; font-weight: bold;">Search</button>
            </div>
        </form>

        <!-- Logs Table -->
        <?php if (empty($logs)): ?>
            <div style="text-align: center; padding: 40px; color: #999;">
                <p>No logs found</p>
            </div>
        <?php else: ?>
            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse; font-size: 13px;">
                    <thead>
                        <tr style="background: #f5f3ff; border-bottom: 2px solid #ddd;">
                            <th style="padding: 10px; text-align: left; font-weight: bold; color: #531d8c;">Type</th>
                            <th style="padding: 10px; text-align: left; font-weight: bold; color: #531d8c;">Order</th>
                            <th style="padding: 10px; text-align: left; font-weight: bold; color: #531d8c;">Customer</th>
                            <th style="padding: 10px; text-align: left; font-weight: bold; color: #531d8c;">Activity</th>
                            <th style="padding: 10px; text-align: left; font-weight: bold; color: #531d8c;">Reason</th>
                            <th style="padding: 10px; text-align: left; font-weight: bold; color: #531d8c;">Staff</th>
                            <th style="padding: 10px; text-align: left; font-weight: bold; color: #531d8c;">Time</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($logs as $log): 
                            $logType = getLogType($log['note_text']);
                            $reason = extractRejectionReason($log['note_text']);
                            $typeIcon = match($logType) {
                                'rejection' => '🚫',
                                'attempt' => '⚠',
                                'delivery' => '✓',
                                'assignment' => '📦',
                                default => '📝'
                            };
                            $typeColor = match($logType) {
                                'rejection' => '#d63f4b',
                                'attempt' => '#f57c00',
                                'delivery' => '#00b894',
                                'assignment' => '#531d8c',
                                default => '#999'
                            };
                        ?>
                            <tr style="border-bottom: 1px solid #eee;">
                                <td style="padding: 10px; text-align: center; font-size: 16px;">
                                    <span title="<?= ucfirst($logType) ?>" style="color: <?= $typeColor ?>;"><?= $typeIcon ?></span>
                                </td>
                                <td style="padding: 10px; font-weight: bold;">
                                    <a href="<?php echo BASE_PATH; ?>order_management/?order_id=<?= (int) $log['order_id'] ?>" style="color: #531d8c; text-decoration: none;">
                                        #<?= $log['order_id'] ?>
                                    </a>
                                </td>
                                <td style="padding: 10px;">
                                    <div><?= htmlspecialchars($log['customer_name']) ?></div>
                                    <div style="font-size: 11px; color: #999;"><?= htmlspecialchars($log['customer_phone']) ?></div>
                                </td>
                                <td style="padding: 10px; max-width: 250px;">
                                    <div style="font-size: 12px; color: #333;">
                                        <?= htmlspecialchars($log['note_text']) ?>
                                    </div>
                                </td>
                                <td style="padding: 10px;">
                                    <?php if (!empty($reason)): ?>
                                        <span style="background: #ffe0e0; padding: 4px 8px; border-radius: 4px; font-size: 11px; font-weight: bold; color: #d63f4b;">
                                            <?= htmlspecialchars($reason) ?>
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td style="padding: 10px; font-size: 12px;">
                                    <?= htmlspecialchars($log['staff_name']) ?>
                                </td>
                                <td style="padding: 10px; font-size: 12px; color: #999;">
                                    <?= date('M d, H:i', strtotime($log['created_at'])) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </article>
</section>

<style>
.logs-shell {
    max-width: 100%;
    margin: 0 auto;
    padding: 20px;
}

.logs-panel {
    background: white;
    border-radius: 12px;
    padding: 20px;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
}

.panel-head {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 20px;
    padding-bottom: 15px;
    border-bottom: 2px solid #f0f0f0;
}

.panel-head h1 {
    margin: 0;
    color: #531d8c;
    font-size: 24px;
}

.panel-head p {
    margin: 4px 0 0;
    color: #999;
    font-size: 14px;
}

.stat-badges {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
}

.badge {
    background: #e8e3f3;
    padding: 6px 10px;
    border-radius: 6px;
    font-size: 12px;
    font-weight: bold;
    color: #531d8c;
}

.badge-danger {
    background: #ffe0e0;
    color: #d63f4b;
}

.badge-warning {
    background: #fff3e0;
    color: #f57c00;
}

.badge-success {
    background: #e0f2f1;
    color: #00b894;
}

.filter-btn {
    padding: 6px 12px;
    border-radius: 6px;
    background: #f5f3ff;
    color: #531d8c;
    text-decoration: none;
    font-size: 13px;
    font-weight: bold;
    border: 1px solid #e8e3f3;
    cursor: pointer;
    transition: all 0.2s;
}

.filter-btn:hover,
.filter-btn.active {
    background: #531d8c;
    color: white;
}
</style>

<?php require_once __DIR__ . '/../location/footer.php'; ?>
