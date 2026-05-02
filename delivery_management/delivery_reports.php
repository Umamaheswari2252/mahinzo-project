<?php
$page_title = 'Delivery Reports';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/delivery_workflow.php';
require_once __DIR__ . '/../location/header.php';

mhnz_reconcile_delivery_assignments($pdo);
mhnz_reconcile_cod_collections($pdo);

$period = $_GET['period'] ?? '7d';
$periodMap = [
    'today' => "DATE(COALESCE(o.delivery_completed_at, o.delivered_at, o.updated_at, o.created_at)) = CURDATE()",
    '7d' => "DATE(COALESCE(o.delivery_completed_at, o.delivered_at, o.updated_at, o.created_at)) >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)",
    '30d' => "DATE(COALESCE(o.delivery_completed_at, o.delivered_at, o.updated_at, o.created_at)) >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)",
    'all' => '1 = 1',
];
$periodCondition = $periodMap[$period] ?? $periodMap['7d'];

$summary = [
    'completed' => 0,
    'success_rate' => 0,
    'avg_minutes' => 0,
    'pod_coverage' => 0,
    'cod_pending' => 0,
];
$staffPerformance = [];
$reasonBreakdown = [];
$dailyTrend = [];

try {
    $summaryStmt = $pdo->query("
        SELECT
            COUNT(CASE WHEN o.delivery_status = 'Delivered' THEN 1 END) AS delivered_count,
            COUNT(CASE WHEN o.delivery_status IN ('Delivered', 'Failed', 'Returned') THEN 1 END) AS closed_count,
            AVG(
                CASE
                    WHEN o.delivery_status = 'Delivered'
                     AND o.assigned_at IS NOT NULL
                     AND COALESCE(o.delivered_at, o.delivery_completed_at) IS NOT NULL
                    THEN TIMESTAMPDIFF(MINUTE, o.assigned_at, COALESCE(o.delivered_at, o.delivery_completed_at))
                    ELSE NULL
                END
            ) AS avg_minutes,
            COUNT(CASE WHEN p.order_id IS NOT NULL THEN 1 END) AS pod_count
        FROM orders o
        LEFT JOIN delivery_proof p ON p.order_id = o.id
        WHERE $periodCondition
    ");
    $summaryData = $summaryStmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $deliveredCount = (int) ($summaryData['delivered_count'] ?? 0);
    $closedCount = (int) ($summaryData['closed_count'] ?? 0);

    $summary['completed'] = $deliveredCount;
    $summary['success_rate'] = $closedCount > 0 ? round(($deliveredCount * 100) / $closedCount, 1) : 0;
    $summary['avg_minutes'] = (int) round((float) ($summaryData['avg_minutes'] ?? 0));
    $summary['pod_coverage'] = $deliveredCount > 0 ? round((((int) ($summaryData['pod_count'] ?? 0)) * 100) / $deliveredCount, 1) : 0;

    $summary['cod_pending'] = (float) $pdo
        ->query("
            SELECT COALESCE(SUM(COALESCE(collected_amount, cod_amount)), 0)
            FROM cod_collections
            WHERE collection_status IN ('Pending', 'Collected', 'Submitted', 'Partial')
        ")
        ->fetchColumn();

    $staffStmt = $pdo->query("
        SELECT
            ds.full_name,
            ds.service_zone,
            ds.total_deliveries_completed,
            ds.average_delivery_time_minutes,
            ds.current_assigned_orders_count,
            SUM(CASE WHEN o.delivery_status = 'Delivered' AND $periodCondition THEN 1 ELSE 0 END) AS delivered_in_period,
            SUM(CASE WHEN o.delivery_status IN ('Failed', 'Returned') AND $periodCondition THEN 1 ELSE 0 END) AS exceptions_in_period,
            SUM(CASE WHEN p.order_id IS NOT NULL AND $periodCondition THEN 1 ELSE 0 END) AS pod_in_period
        FROM delivery_staff ds
        LEFT JOIN orders o ON o.delivery_staff_id = ds.id
        LEFT JOIN delivery_proof p ON p.order_id = o.id
        WHERE ds.status IN ('Active', 'On Delivery', 'Inactive')
        GROUP BY ds.id
        ORDER BY delivered_in_period DESC, ds.full_name ASC
    ");
    $staffPerformance = $staffStmt->fetchAll(PDO::FETCH_ASSOC);

    $reasonStmt = $pdo->query("
        SELECT status, COUNT(*) AS total
        FROM delivery_attempts
        WHERE DATE(attempt_date) >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)
        GROUP BY status
        ORDER BY total DESC, status ASC
    ");
    $reasonBreakdown = $reasonStmt->fetchAll(PDO::FETCH_ASSOC);

    $trendStmt = $pdo->query("
        SELECT
            DATE(COALESCE(o.delivery_completed_at, o.delivered_at, o.updated_at, o.created_at)) AS report_date,
            SUM(CASE WHEN o.delivery_status = 'Delivered' THEN 1 ELSE 0 END) AS delivered_count,
            SUM(CASE WHEN o.delivery_status IN ('Failed', 'Returned') THEN 1 ELSE 0 END) AS exception_count
        FROM orders o
        WHERE DATE(COALESCE(o.delivery_completed_at, o.delivered_at, o.updated_at, o.created_at)) >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
        GROUP BY report_date
        ORDER BY report_date ASC
    ");
    $dailyTrend = $trendStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
}
?>

<style>
.reports-page {
    display: grid;
    gap: 24px;
}

.report-panel {
    background: #ffffff;
    border-radius: 18px;
    padding: 26px;
    box-shadow: 0 14px 32px rgba(36, 19, 80, 0.1);
}

.report-panel h1,
.report-panel h2 {
    margin: 0 0 10px;
    color: #531d8c;
}

.report-panel p {
    margin: 0;
    color: #707084;
    line-height: 1.6;
}

.summary-grid,
.split-grid {
    display: grid;
    gap: 18px;
}

.summary-grid {
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
}

.split-grid {
    grid-template-columns: 1.2fr 0.8fr;
}

.summary-card,
.breakdown-card {
    background: linear-gradient(180deg, #ffffff 0%, #faf8ff 100%);
    border: 1px solid rgba(83, 29, 140, 0.1);
    border-radius: 16px;
    padding: 20px;
}

.summary-card .value {
    font-size: 30px;
    font-weight: 700;
    color: #531d8c;
}

.summary-card .label {
    margin-top: 8px;
    color: #6e6d80;
    font-size: 14px;
}

.filter-row {
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
    align-items: center;
    margin-top: 14px;
}

.filter-row a {
    padding: 8px 14px;
    border-radius: 999px;
    text-decoration: none;
    background: #f6f0ff;
    color: #531d8c;
    font-weight: 700;
}

.filter-row a.active {
    background: #531d8c;
    color: #ffffff;
}

table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 16px;
}

th,
td {
    border-bottom: 1px solid #ece8f7;
    padding: 12px 10px;
    text-align: left;
    font-size: 14px;
}

th {
    color: #531d8c;
    background: #fbf9ff;
}

.list {
    display: grid;
    gap: 12px;
}

.list-item {
    border-radius: 14px;
    padding: 14px 16px;
    background: #faf9fd;
    border: 1px solid rgba(83, 29, 140, 0.08);
}

.list-item strong {
    color: #2f2251;
}

.meta {
    margin-top: 6px;
    color: #78788b;
    font-size: 13px;
}

@media (max-width: 980px) {
    .split-grid {
        grid-template-columns: 1fr;
    }
}
</style>

<div class="reports-page">
    <section class="report-panel">
        <h1>Delivery Reports</h1>
        <p>Success rate, rider output, POD compliance, exception mix, and COD exposure in one place.</p>
        <div class="filter-row">
            <a href="?period=today" class="<?= $period === 'today' ? 'active' : '' ?>">Today</a>
            <a href="?period=7d" class="<?= $period === '7d' ? 'active' : '' ?>">Last 7 Days</a>
            <a href="?period=30d" class="<?= $period === '30d' ? 'active' : '' ?>">Last 30 Days</a>
            <a href="?period=all" class="<?= $period === 'all' ? 'active' : '' ?>">All Time</a>
        </div>
    </section>

    <section class="report-panel">
        <h2>Performance Summary</h2>
        <div class="summary-grid">
            <div class="summary-card">
                <div class="value"><?= number_format($summary['completed']) ?></div>
                <div class="label">Delivered Orders</div>
            </div>
            <div class="summary-card">
                <div class="value"><?= number_format($summary['success_rate'], 1) ?>%</div>
                <div class="label">Success Rate</div>
            </div>
            <div class="summary-card">
                <div class="value"><?= number_format($summary['avg_minutes']) ?></div>
                <div class="label">Average Delivery Minutes</div>
            </div>
            <div class="summary-card">
                <div class="value"><?= number_format($summary['pod_coverage'], 1) ?>%</div>
                <div class="label">POD Coverage</div>
            </div>
            <div class="summary-card">
                <div class="value">Rs. <?= number_format($summary['cod_pending'], 0) ?></div>
                <div class="label">COD Pending Settlement</div>
            </div>
        </div>
    </section>

    <section class="split-grid">
        <div class="report-panel">
            <h2>Staff Performance</h2>
            <table>
                <thead>
                    <tr>
                        <th>Staff</th>
                        <th>Zone</th>
                        <th>Delivered</th>
                        <th>Exceptions</th>
                        <th>POD</th>
                        <th>Active Orders</th>
                        <th>Avg Minutes</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($staffPerformance as $row): ?>
                        <tr>
                            <td><?= htmlspecialchars($row['full_name']) ?></td>
                            <td><?= htmlspecialchars($row['service_zone'] ?: '-') ?></td>
                            <td><?= number_format((int) $row['delivered_in_period']) ?></td>
                            <td><?= number_format((int) $row['exceptions_in_period']) ?></td>
                            <td><?= number_format((int) $row['pod_in_period']) ?></td>
                            <td><?= number_format((int) $row['current_assigned_orders_count']) ?></td>
                            <td><?= number_format((int) ($row['average_delivery_time_minutes'] ?? 0)) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="report-panel">
            <h2>Exception Breakdown</h2>
            <div class="list">
                <?php if ($reasonBreakdown): ?>
                    <?php foreach ($reasonBreakdown as $reason): ?>
                        <div class="list-item">
                            <strong><?= htmlspecialchars($reason['status']) ?></strong>
                            <div class="meta"><?= number_format((int) $reason['total']) ?> cases in the last 30 days</div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="list-item">No exception records found yet.</div>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <section class="report-panel">
        <h2>Last 7 Days Trend</h2>
        <div class="list">
            <?php if ($dailyTrend): ?>
                <?php foreach ($dailyTrend as $day): ?>
                    <div class="list-item">
                        <strong><?= htmlspecialchars($day['report_date']) ?></strong>
                        <div class="meta">
                            Delivered: <?= number_format((int) $day['delivered_count']) ?> |
                            Exceptions: <?= number_format((int) $day['exception_count']) ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="list-item">No trend data available yet.</div>
            <?php endif; ?>
        </div>
    </section>
</div>

<?php require_once __DIR__ . '/../location/footer.php'; ?>
