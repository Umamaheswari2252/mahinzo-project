<?php

// Auto-added by path updater
if (!defined('BASE_PATH')) {
    require_once __DIR__ . '/../config.php';
}
/**
 * Rejected Orders Queue - Shows all orders rejected by delivery staff
 * Helps manage reassignment process
 */

$page_title = 'Rejected Orders Queue';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/delivery_workflow.php';
require_once __DIR__ . '/../location/header.php';

$filters = [
    'order_id' => $_GET['order_id'] ?? '',
    'reason' => $_GET['reason'] ?? '',
    'date_from' => $_GET['date_from'] ?? '',
    'date_to' => $_GET['date_to'] ?? '',
    'search' => $_GET['search'] ?? '',
];

$where = [];
$params = [];

// Get all PENDING orders that were previously assigned (rejected)
$where[] = "o.delivery_status = 'Pending'";
$where[] = "o.delivery_staff_id IS NULL";
$where[] = "(SELECT COUNT(*) FROM order_assignments oa WHERE oa.order_id = o.id AND oa.is_active = 0) > 0";

// Apply filters
if (!empty($filters['order_id'])) {
    $where[] = 'o.id = ?';
    $params[] = (int) $filters['order_id'];
}

if (!empty($filters['reason'])) {
    $where[] = "on.note_text LIKE ?";
    $params[] = '%' . $filters['reason'] . '%';
}

if (!empty($filters['date_from'])) {
    $where[] = 'DATE(o.created_at) >= ?';
    $params[] = $filters['date_from'];
}

if (!empty($filters['date_to'])) {
    $where[] = 'DATE(o.created_at) <= ?';
    $params[] = $filters['date_to'];
}

if (!empty($filters['search'])) {
    $where[] = '(o.customer_name LIKE ? OR o.customer_phone LIKE ? OR o.address LIKE ?)';
    $search = '%' . trim((string) $filters['search']) . '%';
    $params[] = $search;
    $params[] = $search;
    $params[] = $search;
}

$sql = "
    SELECT DISTINCT
        o.id,
        o.customer_name,
        o.customer_phone,
        o.address,
        o.city,
        o.state,
        o.pincode,
        o.total_amount,
        o.order_status,
        o.delivery_status,
        o.created_at,
        COUNT(DISTINCT oa.id) as rejection_count,
        GROUP_CONCAT(DISTINCT SUBSTRING_INDEX(SUBSTRING_INDEX(on.note_text, 'Reason: ', -1), '.', 1) SEPARATOR ' | ') as rejection_reasons,
        MAX(oa.rejected_at) as last_rejection_at,
        GROUP_CONCAT(DISTINCT CONCAT(ds.full_name, ' (', DATE_FORMAT(oa.rejected_at, '%H:%i'), ')') SEPARATOR ' → ') as rejected_by
    FROM orders o
    LEFT JOIN order_assignments oa ON oa.order_id = o.id AND oa.is_active = 0
    LEFT JOIN delivery_staff ds ON ds.id = oa.delivery_staff_id
    LEFT JOIN order_notes on ON on.order_id = o.id AND on.note_text LIKE '%rejected%'
    WHERE " . implode(' AND ', $where) . "
    GROUP BY o.id
    ORDER BY o.created_at DESC
";

$rejectedOrders = [];
$rejectionReasons = [];
$stats = [
    'total_rejected' => 0,
    'awaiting_reassignment' => 0,
    'rejected_today' => 0,
];

try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rejectedOrders = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Get stats
    $stats['total_rejected'] = (int) $pdo->query(
        "SELECT COUNT(DISTINCT oa.order_id)
         FROM order_assignments oa
         WHERE oa.is_active = 0 AND oa.rejection_reason IS NOT NULL"
    )->fetchColumn();

    $stats['rejected_today'] = (int) $pdo->query(
        "SELECT COUNT(DISTINCT oa.order_id)
         FROM order_assignments oa
         WHERE oa.is_active = 0 
           AND oa.rejection_reason IS NOT NULL
           AND DATE(oa.rejected_at) = CURDATE()"
    )->fetchColumn();

    // Get rejection reason breakdown
    $rejectionReasons = $pdo->query(
        "SELECT 
            rejection_reason,
            COUNT(*) as count
         FROM order_assignments
         WHERE is_active = 0 AND rejection_reason IS NOT NULL
         GROUP BY rejection_reason
         ORDER BY count DESC"
    )->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
}
?>

<section class="delivery-shell">
    <article class="delivery-panel">
        <div class="panel-head">
            <div>
                <h1>Rejected Orders Queue</h1>
                <p>Orders rejected by delivery staff - Awaiting reassignment</p>
            </div>
            <div class="stat-badges">
                <span class="badge"><?= count($rejectedOrders) ?> Pending</span>
                <span class="badge badge-info"><?= $stats['total_rejected'] ?> Total</span>
                <span class="badge badge-warning"><?= $stats['rejected_today'] ?> Today</span>
            </div>
        </div>

        <!-- Rejection Reason Breakdown -->
        <?php if (!empty($rejectionReasons)): ?>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 10px; margin-bottom: 20px;">
                <?php foreach ($rejectionReasons as $reason_stat): ?>
                    <div style="background: #f5f3ff; padding: 10px; border-radius: 8px; text-align: center;">
                        <div style="font-weight: bold; color: #531d8c;"><?= htmlspecialchars($reason_stat['rejection_reason']) ?></div>
                        <div style="font-size: 20px; color: #d63f4b; font-weight: bold;"><?= $reason_stat['count'] ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <!-- Filters -->
        <form method="get" style="margin-bottom: 20px;">
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 10px;">
                <input type="text" name="search" placeholder="Search by customer name, phone, or address" value="<?= htmlspecialchars($filters['search']) ?>" style="padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
                <select name="reason" style="padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
                    <option value="">All Rejection Reasons</option>
                    <option value="Too far" <?= $filters['reason'] === 'Too far' ? 'selected' : '' ?>>Too far</option>
                    <option value="Busy / Already on order" <?= $filters['reason'] === 'Busy / Already on order' ? 'selected' : '' ?>>Busy / Already on order</option>
                    <option value="Vehicle capacity issue" <?= $filters['reason'] === 'Vehicle capacity issue' ? 'selected' : '' ?>>Vehicle capacity issue</option>
                    <option value="Store not ready" <?= $filters['reason'] === 'Store not ready' ? 'selected' : '' ?>>Store not ready</option>
                    <option value="App / Network issue" <?= $filters['reason'] === 'App / Network issue' ? 'selected' : '' ?>>App / Network issue</option>
                    <option value="Other" <?= $filters['reason'] === 'Other' ? 'selected' : '' ?>>Other</option>
                </select>
                <input type="date" name="date_from" value="<?= htmlspecialchars($filters['date_from']) ?>" style="padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
                <input type="date" name="date_to" value="<?= htmlspecialchars($filters['date_to']) ?>" style="padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
                <button type="submit" style="padding: 8px 16px; background: #531d8c; color: white; border: none; border-radius: 4px; cursor: pointer; font-weight: bold;">Filter</button>
                <a href="rejected_orders.php" style="padding: 8px 16px; background: #999; color: white; border: none; border-radius: 4px; cursor: pointer; text-decoration: none; text-align: center; font-weight: bold;">Clear</a>
            </div>
        </form>

        <!-- Rejected Orders Table -->
        <?php if (empty($rejectedOrders)): ?>
            <div style="text-align: center; padding: 40px; color: #999;">
                <p style="font-size: 16px;">No rejected orders found</p>
            </div>
        <?php else: ?>
            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse;">
                    <thead>
                        <tr style="background: #f5f3ff; border-bottom: 2px solid #ddd;">
                            <th style="padding: 12px; text-align: left; font-weight: bold; color: #531d8c;">Order ID</th>
                            <th style="padding: 12px; text-align: left; font-weight: bold; color: #531d8c;">Customer</th>
                            <th style="padding: 12px; text-align: left; font-weight: bold; color: #531d8c;">Address</th>
                            <th style="padding: 12px; text-align: left; font-weight: bold; color: #531d8c;">Amount</th>
                            <th style="padding: 12px; text-align: left; font-weight: bold; color: #531d8c;">Rejections</th>
                            <th style="padding: 12px; text-align: left; font-weight: bold; color: #531d8c;">Reasons</th>
                            <th style="padding: 12px; text-align: left; font-weight: bold; color: #531d8c;">Rejected By</th>
                            <th style="padding: 12px; text-align: left; font-weight: bold; color: #531d8c;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rejectedOrders as $order): ?>
                            <tr style="border-bottom: 1px solid #eee; hover: {background: #fafafa;}">
                                <td style="padding: 12px; font-weight: bold;">#<?= $order['id'] ?></td>
                                <td style="padding: 12px;">
                                    <div style="font-weight: bold;"><?= htmlspecialchars($order['customer_name']) ?></div>
                                    <div style="font-size: 12px; color: #999;"><?= htmlspecialchars($order['customer_phone']) ?></div>
                                </td>
                                <td style="padding: 12px;">
                                    <div style="font-size: 13px;"><?= htmlspecialchars($order['address']) ?></div>
                                    <div style="font-size: 11px; color: #999;"><?= htmlspecialchars($order['city']) ?>, <?= htmlspecialchars($order['state']) ?> <?= $order['pincode'] ?></div>
                                </td>
                                <td style="padding: 12px; font-weight: bold; color: #d63f4b;">₹<?= number_format($order['total_amount'], 2) ?></td>
                                <td style="padding: 12px; text-align: center;">
                                    <span style="background: #ffe0e0; padding: 4px 8px; border-radius: 12px; font-weight: bold; color: #d63f4b;"><?= $order['rejection_count'] ?></span>
                                </td>
                                <td style="padding: 12px;">
                                    <div style="font-size: 12px; color: #531d8c; font-weight: bold;">
                                        <?php 
                                        $reasons = explode(' | ', $order['rejection_reasons']);
                                        foreach ($reasons as $r) {
                                            if (!empty(trim($r))) {
                                                echo '<div style="background: #f5f3ff; padding: 4px 8px; margin: 2px 0; border-radius: 4px;">' . htmlspecialchars(trim($r)) . '</div>';
                                            }
                                        } 
                                        ?>
                                    </div>
                                </td>
                                <td style="padding: 12px; font-size: 12px; color: #666;">
                                    <?= htmlspecialchars($order['rejected_by']) ?>
                                </td>
                                <td style="padding: 12px;">
                                    <a href="<?php echo BASE_PATH; ?>order_management/?order_id=<?= (int) $order['id'] ?>" style="background: #531d8c; color: white; padding: 6px 12px; border-radius: 4px; text-decoration: none; font-size: 12px; font-weight: bold; display: inline-block;">
                                        Reassign
                                    </a>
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
.delivery-shell {
    max-width: 100%;
    margin: 0 auto;
    padding: 20px;
}

.delivery-panel {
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
}

.badge {
    background: #e8e3f3;
    padding: 8px 12px;
    border-radius: 6px;
    font-size: 12px;
    font-weight: bold;
    color: #531d8c;
}

.badge-info {
    background: #d3e5f5;
    color: #1976d2;
}

.badge-warning {
    background: #fff3e0;
    color: #f57c00;
}

table {
    font-size: 14px;
}

table th {
    background: #f5f3ff;
}

table tr:hover {
    background: #fafafa;
}
</style>

<?php require_once __DIR__ . '/../location/footer.php'; ?>
