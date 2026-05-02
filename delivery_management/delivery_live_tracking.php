<?php
$page_title = 'Dispatch Monitor';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/delivery_workflow.php';
require_once __DIR__ . '/../location/header.php';

mhnz_reconcile_delivery_assignments($pdo);

$staffRows = [];
$orderRows = [];
$summary = [
    'gps_live' => 0,
    'gps_missing' => 0,
    'assigned_waiting' => 0,
    'out_for_delivery' => 0,
];

try {
    $staffStmt = $pdo->query("
        SELECT
            ds.id,
            ds.full_name,
            ds.service_zone,
            ds.status,
            ds.current_availability,
            ds.current_assigned_orders_count,
            ds.last_active_time,
            COALESCE(loc.latitude, ds.current_latitude) AS live_latitude,
            COALESCE(loc.longitude, ds.current_longitude) AS live_longitude,
            COALESCE(loc.updated_at, ds.last_active_time) AS live_updated_at
        FROM delivery_staff ds
        LEFT JOIN (
            SELECT l1.staff_id, l1.latitude, l1.longitude, l1.updated_at
            FROM delivery_staff_locations l1
            INNER JOIN (
                SELECT staff_id, MAX(id) AS latest_id
                FROM delivery_staff_locations
                GROUP BY staff_id
            ) latest ON latest.latest_id = l1.id
        ) loc ON loc.staff_id = ds.id
        WHERE ds.status IN ('Active', 'On Delivery')
        ORDER BY ds.current_assigned_orders_count DESC, ds.full_name ASC
    ");
    $staffRows = $staffStmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($staffRows as $row) {
        if (!empty($row['live_latitude']) && !empty($row['live_longitude'])) {
            $summary['gps_live']++;
        } else {
            $summary['gps_missing']++;
        }
    }

    $ordersStmt = $pdo->query("
        SELECT
            o.id,
            o.customer_name,
            o.customer_phone,
            o.address,
            o.total_amount,
            o.delivery_status,
            o.assigned_at,
            o.out_for_delivery_at,
            o.delivery_staff_name,
            ds.service_zone,
            oa.accepted_at,
            TIMESTAMPDIFF(MINUTE, COALESCE(o.out_for_delivery_at, o.assigned_at, o.created_at), CURRENT_TIMESTAMP) AS state_age_minutes
        FROM orders o
        LEFT JOIN delivery_staff ds ON ds.id = o.delivery_staff_id
        LEFT JOIN order_assignments oa ON oa.order_id = o.id AND oa.is_active = 1
        WHERE o.delivery_status IN ('Assigned', 'Out for Delivery')
        ORDER BY FIELD(o.delivery_status, 'Out for Delivery', 'Assigned'), state_age_minutes DESC, o.id DESC
    ");
    $orderRows = $ordersStmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($orderRows as $row) {
        if (($row['delivery_status'] ?? '') === 'Assigned' && empty($row['accepted_at'])) {
            $summary['assigned_waiting']++;
        }
        if (($row['delivery_status'] ?? '') === 'Out for Delivery') {
            $summary['out_for_delivery']++;
        }
    }
} catch (PDOException $e) {
}
?>

<style>
.dispatch-page {
    display: grid;
    gap: 24px;
}

.dispatch-panel {
    background: #ffffff;
    border-radius: 18px;
    padding: 26px;
    box-shadow: 0 14px 32px rgba(36, 19, 80, 0.1);
}

.dispatch-panel h1,
.dispatch-panel h2 {
    margin: 0 0 10px;
    color: #531d8c;
}

.dispatch-panel p {
    margin: 0;
    color: #6f6f83;
    line-height: 1.6;
}

.summary-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
    gap: 16px;
}

.summary-card {
    border-radius: 16px;
    padding: 20px;
    background: linear-gradient(180deg, #ffffff 0%, #faf8ff 100%);
    border: 1px solid rgba(83, 29, 140, 0.1);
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

.monitor-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 22px;
}

.data-list {
    display: grid;
    gap: 12px;
}

.data-card {
    border-radius: 14px;
    padding: 16px;
    background: #faf9fd;
    border: 1px solid rgba(83, 29, 140, 0.08);
}

.data-card strong {
    color: #2f2251;
}

.meta {
    margin-top: 8px;
    color: #7b7a8d;
    font-size: 13px;
    line-height: 1.55;
}

.status-pill {
    display: inline-flex;
    padding: 4px 10px;
    border-radius: 999px;
    background: #f6f0ff;
    color: #531d8c;
    font-size: 12px;
    font-weight: 700;
}

@media (max-width: 980px) {
    .monitor-grid {
        grid-template-columns: 1fr;
    }
}
</style>

<div class="dispatch-page">
    <section class="dispatch-panel">
        <h1>Dispatch Monitor</h1>
        <p>This page replaces the old demo map. It shows the live operational board that dispatch teams actually need: rider availability, GPS freshness, active delivery queue, and orders waiting for movement.</p>
    </section>

    <section class="dispatch-panel">
        <h2>Live Summary</h2>
        <div class="summary-grid">
            <div class="summary-card">
                <div class="value"><?= number_format(count($staffRows)) ?></div>
                <div class="label">Tracked Riders</div>
            </div>
            <div class="summary-card">
                <div class="value"><?= number_format($summary['gps_live']) ?></div>
                <div class="label">GPS Available</div>
            </div>
            <div class="summary-card">
                <div class="value"><?= number_format($summary['gps_missing']) ?></div>
                <div class="label">GPS Missing</div>
            </div>
            <div class="summary-card">
                <div class="value"><?= number_format($summary['assigned_waiting']) ?></div>
                <div class="label">Assigned but Not Accepted</div>
            </div>
            <div class="summary-card">
                <div class="value"><?= number_format($summary['out_for_delivery']) ?></div>
                <div class="label">Orders on the Road</div>
            </div>
        </div>
    </section>

    <section class="monitor-grid">
        <div class="dispatch-panel">
            <h2>Rider Watchboard</h2>
            <div class="data-list">
                <?php if ($staffRows): ?>
                    <?php foreach ($staffRows as $row): ?>
                        <div class="data-card">
                            <strong><?= htmlspecialchars($row['full_name']) ?></strong>
                            <div class="meta">
                                Zone: <?= htmlspecialchars($row['service_zone'] ?: 'Not mapped') ?> |
                                Status: <?= htmlspecialchars($row['status']) ?> |
                                Availability: <?= htmlspecialchars($row['current_availability'] ?: 'Unknown') ?>
                            </div>
                            <div class="meta">
                                Active Orders: <?= number_format((int) $row['current_assigned_orders_count']) ?> |
                                Last Activity: <?= htmlspecialchars($row['live_updated_at'] ?: 'Not recorded') ?>
                            </div>
                            <div class="meta">
                                GPS: <?php if (!empty($row['live_latitude']) && !empty($row['live_longitude'])): ?>
                                    <?= htmlspecialchars($row['live_latitude']) ?>, <?= htmlspecialchars($row['live_longitude']) ?>
                                <?php else: ?>
                                    GPS not available
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="data-card">No active delivery staff found.</div>
                <?php endif; ?>
            </div>
        </div>

        <div class="dispatch-panel">
            <h2>Active Order Board</h2>
            <div class="data-list">
                <?php if ($orderRows): ?>
                    <?php foreach ($orderRows as $row): ?>
                        <div class="data-card">
                            <strong>Order #<?= (int) $row['id'] ?> - <?= htmlspecialchars($row['customer_name'] ?: 'Customer') ?></strong>
                            <div class="meta">
                                <span class="status-pill"><?= htmlspecialchars($row['delivery_status']) ?></span>
                            </div>
                            <div class="meta">
                                Staff: <?= htmlspecialchars($row['delivery_staff_name'] ?: 'Not assigned') ?> |
                                Zone: <?= htmlspecialchars($row['service_zone'] ?: 'Not mapped') ?>
                            </div>
                            <div class="meta">
                                Phone: <?= htmlspecialchars($row['customer_phone'] ?: '-') ?> |
                                Age in Current State: <?= number_format((int) $row['state_age_minutes']) ?> mins
                            </div>
                            <div class="meta">
                                Address: <?= htmlspecialchars($row['address'] ?: 'Address not available') ?>
                            </div>
                            <div class="meta">
                                Total: Rs. <?= number_format((float) ($row['total_amount'] ?? 0), 2) ?> |
                                Accepted: <?= !empty($row['accepted_at']) ? 'Yes' : 'No' ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="data-card">No assigned or out-for-delivery orders right now.</div>
                <?php endif; ?>
            </div>
        </div>
    </section>
</div>

<?php require_once __DIR__ . '/../location/footer.php'; ?>
