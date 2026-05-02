<?php
$page_title = 'Delivery Management Dashboard';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/delivery_workflow.php';
require_once __DIR__ . '/../location/header.php';

mhnz_reconcile_delivery_assignments($pdo);
mhnz_reconcile_cod_collections($pdo);

$stats = [
    'active_staff' => 0,
    'available_staff' => 0,
    'on_road_staff' => 0,
    'assignment_queue' => 0,
    'awaiting_acceptance' => 0,
    'out_for_delivery' => 0,
    'delivered_today' => 0,
    'failed_today' => 0,
    'proof_today' => 0,
    'pending_cod_amount' => 0,
    'attendance_today' => 0,
    'zones_count' => 0,
];
$attentionItems = [];
$teamBoard = [];
$zoneBoard = [];

try {
    $stats['active_staff'] = (int) $pdo->query("SELECT COUNT(*) FROM delivery_staff WHERE status IN ('Active', 'On Delivery')")->fetchColumn();
    $stats['available_staff'] = (int) $pdo->query("SELECT COUNT(*) FROM delivery_staff WHERE current_availability = 'Available'")->fetchColumn();
    $stats['on_road_staff'] = (int) $pdo->query("SELECT COUNT(*) FROM delivery_staff WHERE status = 'On Delivery' OR current_assigned_orders_count > 0")->fetchColumn();

    $stats['assignment_queue'] = (int) $pdo->query(
        "SELECT COUNT(*)
         FROM orders o
         LEFT JOIN order_assignments oa ON oa.order_id = o.id AND oa.is_active = 1
         WHERE LOWER(REPLACE(COALESCE(o.order_status, ''), ' ', '_')) = 'packed'
           AND COALESCE(o.delivery_status, 'Pending') = 'Pending'
           AND oa.id IS NULL"
    )->fetchColumn();

    $stats['awaiting_acceptance'] = (int) $pdo->query(
        "SELECT COUNT(*)
         FROM order_assignments oa
         JOIN orders o ON o.id = oa.order_id
         WHERE oa.is_active = 1
           AND oa.accepted_at IS NULL
           AND o.delivery_status = 'Assigned'"
    )->fetchColumn();

    $stats['out_for_delivery'] = (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE delivery_status = 'Out for Delivery'")->fetchColumn();

    $stats['delivered_today'] = (int) $pdo->query(
        "SELECT COUNT(*)
         FROM orders
         WHERE delivery_status = 'Delivered'
           AND DATE(COALESCE(delivered_at, delivery_completed_at, updated_at)) = CURDATE()"
    )->fetchColumn();

    $stats['failed_today'] = (int) $pdo->query("SELECT COUNT(*) FROM delivery_attempts WHERE DATE(attempt_date) = CURDATE()")->fetchColumn();
    $stats['proof_today'] = (int) $pdo->query("SELECT COUNT(*) FROM delivery_proof WHERE DATE(delivered_at) = CURDATE()")->fetchColumn();
    $stats['pending_cod_amount'] = (float) $pdo->query("SELECT COALESCE(SUM(COALESCE(collected_amount, cod_amount)), 0) FROM cod_collections WHERE collection_status IN ('Pending', 'Collected', 'Submitted', 'Partial')")->fetchColumn();
    $stats['attendance_today'] = (int) $pdo->query("SELECT COUNT(*) FROM staff_attendance WHERE attendance_date = CURDATE() AND status IN ('Present', 'Half Day')")->fetchColumn();

    $attentionItems = $pdo->query(
        "SELECT
            o.id AS order_id,
            o.customer_name,
            o.delivery_status,
            oa.assigned_at,
            ds.full_name AS staff_name,
            TIMESTAMPDIFF(MINUTE, oa.assigned_at, CURRENT_TIMESTAMP) AS age_minutes
         FROM order_assignments oa
         JOIN orders o ON o.id = oa.order_id
         LEFT JOIN delivery_staff ds ON ds.id = oa.delivery_staff_id
         WHERE oa.is_active = 1
           AND o.delivery_status = 'Assigned'
           AND oa.accepted_at IS NULL
         ORDER BY age_minutes DESC, oa.assigned_at ASC
         LIMIT 6"
    )->fetchAll(PDO::FETCH_ASSOC);

    $teamBoard = $pdo->query(
        "SELECT
            ds.full_name,
            ds.service_zone,
            ds.status,
            ds.current_availability,
            ds.current_assigned_orders_count,
            ds.last_active_time,
            GROUP_CONCAT(CASE WHEN oa.is_active = 1 THEN oa.order_id END ORDER BY oa.assigned_at SEPARATOR ', ') AS active_orders
         FROM delivery_staff ds
         LEFT JOIN order_assignments oa ON oa.delivery_staff_id = ds.id AND oa.is_active = 1
         WHERE ds.status IN ('Active', 'On Delivery')
         GROUP BY ds.id
         ORDER BY ds.current_assigned_orders_count DESC, ds.full_name ASC
         LIMIT 6"
    )->fetchAll(PDO::FETCH_ASSOC);

    $zoneBoard = $pdo->query(
        "SELECT
            z.zone_name,
            z.city,
            z.min_delivery_time_minutes,
            z.max_delivery_time_minutes,
            COUNT(DISTINCT ds.id) AS staff_count,
            SUM(CASE WHEN ds.current_assigned_orders_count > 0 THEN ds.current_assigned_orders_count ELSE 0 END) AS active_orders
         FROM delivery_zones z
         LEFT JOIN delivery_staff ds ON ds.service_zone = z.zone_name AND ds.status IN ('Active', 'On Delivery')
         GROUP BY z.id
         ORDER BY z.zone_name ASC
         LIMIT 6"
    )->fetchAll(PDO::FETCH_ASSOC);

    $stats['zones_count'] = count($zoneBoard);
} catch (PDOException $e) {
}

$workflowButtons = [
    ['href' => '../order_management/order_assignment.php?return_module=delivery_management', 'title' => 'Assignment Desk', 'desc' => 'Assign packed orders to riders and balance dispatch workload across the team.'],
    ['href' => 'delivery_staff_dashboard.php', 'title' => 'Delivery Boy Orders', 'desc' => 'Delivery boy login and view assigned orders, accept orders, start trip, complete delivery with proof.'],
    ['href' => 'proof_of_delivery.php', 'title' => 'Proof Of Delivery', 'desc' => 'Review delivery proof records, receiver details, signatures, and photo capture.'],
    ['href' => 'delivery_attempts.php', 'title' => 'Failed Attempts', 'desc' => 'Track doorstep exceptions, retry schedules, and failed delivery reasons.'],
    ['href' => 'cod_collections.php', 'title' => 'COD Reconciliation', 'desc' => 'Monitor collected cash, submissions, verification, and settlement gaps.'],
];

$monitorButtons = [
    ['href' => 'delivery_live_tracking.php', 'title' => 'Dispatch Monitor', 'desc' => 'Watch live delivery movement, active riders, and in-progress order execution.'],
    ['href' => 'delivery_reports.php', 'title' => 'Delivery Reports', 'desc' => 'Review performance, success rate, rider productivity, and operational exceptions.'],
    ['href' => 'delivery_logs_advanced.php', 'title' => 'Delivery Logs & Rejections', 'desc' => 'Track all delivery activities with rejection reasons, attempts, and staff history.'],
    ['href' => 'rejected_orders.php', 'title' => 'Rejected Orders Queue', 'desc' => 'View orders rejected by delivery staff with reasons - ready for reassignment.'],
    ['href' => 'delivery_logs.php', 'title' => 'Audit Logs', 'desc' => 'Search delivery status changes with rider, order, and timestamp history.'],
];

$setupButtons = [
    
    ['href' => 'delivery_zones.php', 'title' => 'Delivery Zones', 'desc' => 'Configure service areas, ETA ranges, and rider-to-zone coverage setup.'],
    
];
?>

<style>
body {
    font-family: 'Times New Roman', Times, serif;
    background: #f5f5f5;
    margin: 0;
    padding: 0;
}

.page-wrapper {
    max-width: 1400px;
    margin: 20px auto;
    padding: 20px;
}

.page-title {
    background: white;
    color: #333;
    padding: 25px 30px;
    border-radius: 15px;
    font-size: 32px;
    font-weight: 700;
    margin-bottom: 30px;
    text-align: center;
    box-shadow: 0 10px 40px rgba(0, 0, 0, 0.2);
}

.section-title {
    color: #333;
    font-size: 20px;
    font-weight: 600;
    margin: 30px 0 15px 0;
    padding-left: 10px;
    border-left: 4px solid #667eea;
}

.dashboard-box {
    background: white;
    padding: 30px;
    border-radius: 15px;
    box-shadow: 0 10px 40px rgba(0, 0, 0, 0.2);
    margin-bottom: 20px;
}

.button-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
    gap: 20px;
    margin-top: 10px;
}

.menu-btn {
    background: linear-gradient(135deg, #7b1fa2 0%, #4b0d73 100%);
    color: white;
    padding: 25px 20px;
    border: none;
    border-radius: 12px;
    font-size: 16px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.3s;
    text-align: left;
    text-decoration: none;
    display: block;
    position: relative;
    overflow: hidden;
}

.menu-btn:hover {
    transform: translateY(-5px);
    box-shadow: 0 10px 25px rgba(75, 13, 115, 0.4);
    color: white;
    text-decoration: none;
}

.menu-btn h3 {
    margin: 0 0 8px 0;
    font-size: 18px;
}

.menu-btn p {
    margin: 0;
    font-size: 13px;
    opacity: 0.92;
    font-weight: 400;
    line-height: 1.5;
}

.stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
    gap: 20px;
}

.stat-card {
    color: white;
    padding: 20px;
    border-radius: 10px;
    text-align: center;
}

.stat-value {
    font-size: 32px;
    font-weight: 700;
}

.stat-label {
    font-size: 14px;
    opacity: 0.92;
}

.watch-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
    gap: 20px;
}

.mini-title {
    margin: 0 0 16px 0;
    color: #333;
    font-size: 20px;
}

.info-row {
    background: #f8f9fa;
    border-left: 4px solid #667eea;
    border-radius: 8px;
    padding: 14px 16px;
    margin-bottom: 12px;
}

.info-row.warn {
    border-left-color: #dc3545;
}

.info-row strong {
    display: block;
    margin-bottom: 6px;
    color: #333;
}

.info-row p {
    margin: 0;
    color: #6c757d;
    font-size: 14px;
    line-height: 1.5;
}

.section-note {
    margin-top: 16px;
    color: #6c757d;
    font-size: 14px;
}
</style>

<div class="page-wrapper">
    <div class="page-title">Delivery Management Dashboard</div>

    <div class="dashboard-box" style="margin-top: 30px;">
        <h3 style="margin: 0 0 20px 0; color: #333; font-size: 22px;">Quick Overview</h3>
        <div class="stats-grid">
            <div class="stat-card" style="background: linear-gradient(135deg, #667eea, #764ba2);">
                <div class="stat-value"><?= $stats['active_staff'] ?></div>
                <div class="stat-label">Active Riders</div>
            </div>
            <div class="stat-card" style="background: linear-gradient(135deg, #ffc107, #ff9800);">
                <div class="stat-value"><?= $stats['assignment_queue'] ?></div>
                <div class="stat-label">Ready For Assignment</div>
            </div>
            <div class="stat-card" style="background: linear-gradient(135deg, #17a2b8, #0dcaf0);">
                <div class="stat-value"><?= $stats['awaiting_acceptance'] ?></div>
                <div class="stat-label">Awaiting Acceptance</div>
            </div>
            <div class="stat-card" style="background: linear-gradient(135deg, #fd7e14, #f03e3e);">
                <div class="stat-value"><?= $stats['out_for_delivery'] ?></div>
                <div class="stat-label">Out For Delivery</div>
            </div>
            <div class="stat-card" style="background: linear-gradient(135deg, #28a745, #20c997);">
                <div class="stat-value"><?= $stats['delivered_today'] ?></div>
                <div class="stat-label">Delivered Today</div>
            </div>
            <div class="stat-card" style="background: linear-gradient(135deg, #6f42c1, #d63384);">
                <div class="stat-value">Rs. <?= number_format($stats['pending_cod_amount'], 0) ?></div>
                <div class="stat-label">Pending COD Settlement</div>
            </div>
        </div>
    </div>

    <h2 class="section-title">Delivery Workflow</h2>
    <div class="dashboard-box">
        <div class="button-grid">
            <?php foreach ($workflowButtons as $button): ?>
                <a href="<?= htmlspecialchars($button['href']) ?>" class="menu-btn">
                    <h3><?= htmlspecialchars($button['title']) ?></h3>
                    <p><?= htmlspecialchars($button['desc']) ?></p>
                </a>
            <?php endforeach; ?>
        </div>
        <p class="section-note">Use these pages for the actual delivery flow: dispatch, rider execution, proof capture, failed attempt handling, and COD closure.</p>
    </div>

    <h2 class="section-title">Monitoring & Compliance</h2>
    <div class="dashboard-box">
        <div class="button-grid">
            <?php foreach ($monitorButtons as $button): ?>
                <a href="<?= htmlspecialchars($button['href']) ?>" class="menu-btn">
                    <h3><?= htmlspecialchars($button['title']) ?></h3>
                    <p><?= htmlspecialchars($button['desc']) ?></p>
                </a>
            <?php endforeach; ?>
        </div>
    </div>

    <h2 class="section-title">Team & Coverage Setup</h2>
    <div class="dashboard-box">
        <div class="button-grid">
            <?php foreach ($setupButtons as $button): ?>
                <a href="<?= htmlspecialchars($button['href']) ?>" class="menu-btn">
                    <h3><?= htmlspecialchars($button['title']) ?></h3>
                    <p><?= htmlspecialchars($button['desc']) ?></p>
                </a>
            <?php endforeach; ?>
        </div>
        <p class="section-note">Current availability snapshot: <?= number_format($stats['available_staff']) ?> riders available, <?= number_format($stats['attendance_today']) ?> attendance marked, <?= number_format($stats['zones_count']) ?> zones configured.</p>
    </div>

    <h2 class="section-title">Dispatch Watchlist</h2>
    <div class="dashboard-box">
        <div class="watch-grid">
            <div>
                <h3 class="mini-title">Orders Waiting For Rider Acceptance</h3>
                <?php if ($attentionItems): ?>
                    <?php foreach ($attentionItems as $item): ?>
                        <div class="info-row warn">
                            <strong>Order #<?= (int) $item['order_id'] ?> | <?= htmlspecialchars($item['customer_name'] ?: 'Customer') ?></strong>
                            <p>Assigned to <?= htmlspecialchars($item['staff_name'] ?: 'Unassigned') ?> | Waiting <?= number_format((int) $item['age_minutes']) ?> mins | Status <?= htmlspecialchars($item['delivery_status']) ?></p>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="info-row">
                        <strong>No delayed rider acceptances</strong>
                        <p>All assigned orders are moving normally right now.</p>
                    </div>
                <?php endif; ?>
            </div>

            <div>
                <h3 class="mini-title">Top Active Riders</h3>
                <?php if ($teamBoard): ?>
                    <?php foreach ($teamBoard as $member): ?>
                        <div class="info-row">
                            <strong><?= htmlspecialchars($member['full_name']) ?></strong>
                            <p>Zone <?= htmlspecialchars($member['service_zone'] ?: 'Not mapped') ?> | Status <?= htmlspecialchars($member['status']) ?> | Availability <?= htmlspecialchars($member['current_availability'] ?: 'Unknown') ?> | Active Orders <?= number_format((int) $member['current_assigned_orders_count']) ?></p>
                            <p>Current Queue <?= htmlspecialchars($member['active_orders'] ?: 'None') ?> | Last Active <?= htmlspecialchars($member['last_active_time'] ?: 'Not recorded') ?></p>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="info-row">
                        <strong>No active delivery staff</strong>
                        <p>The delivery team board is empty right now.</p>
                    </div>
                <?php endif; ?>
            </div>

            <div>
                <h3 class="mini-title">Zone Coverage Snapshot</h3>
                <?php if ($zoneBoard): ?>
                    <?php foreach ($zoneBoard as $zone): ?>
                        <div class="info-row">
                            <strong><?= htmlspecialchars($zone['zone_name']) ?></strong>
                            <p><?= htmlspecialchars($zone['city'] ?: 'City not set') ?> | Staff <?= number_format((int) $zone['staff_count']) ?> | Active Orders <?= number_format((int) $zone['active_orders']) ?></p>
                            <p>ETA <?= number_format((int) $zone['min_delivery_time_minutes']) ?> to <?= number_format((int) $zone['max_delivery_time_minutes']) ?> mins</p>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="info-row">
                        <strong>No delivery zones configured</strong>
                        <p>Create service zones to manage delivery coverage properly.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../location/footer.php'; ?>
