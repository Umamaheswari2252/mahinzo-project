<?php
$page_title = 'Delivery Audit Logs';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/delivery_workflow.php';
require_once __DIR__ . '/../location/header.php';

mhnz_reconcile_delivery_assignments($pdo);

$where = [];
$params = [];

if (!empty($_GET['order_id'])) {
    $where[] = 'l.order_id = ?';
    $params[] = (int) $_GET['order_id'];
}

if (!empty($_GET['staff_id'])) {
    $where[] = 'l.staff_id = ?';
    $params[] = (int) $_GET['staff_id'];
}

if (!empty($_GET['status'])) {
    $where[] = 'l.status = ?';
    $params[] = $_GET['status'];
}

if (!empty($_GET['date_from'])) {
    $where[] = 'DATE(l.timestamp) >= ?';
    $params[] = $_GET['date_from'];
}

if (!empty($_GET['date_to'])) {
    $where[] = 'DATE(l.timestamp) <= ?';
    $params[] = $_GET['date_to'];
}

if (!empty($_GET['search'])) {
    $where[] = '(o.customer_name LIKE ? OR o.customer_phone LIKE ? OR o.address LIKE ?)';
    $search = '%' . trim((string) $_GET['search']) . '%';
    $params[] = $search;
    $params[] = $search;
    $params[] = $search;
}

$sql = "
    SELECT
        l.*,
        s.full_name AS staff_name,
        o.customer_name,
        o.customer_phone,
        o.address,
        o.delivery_status
    FROM delivery_logs l
    LEFT JOIN delivery_staff s ON s.id = l.staff_id
    LEFT JOIN orders o ON o.id = l.order_id
";

if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}

$sql .= ' ORDER BY l.timestamp DESC';

$logs = [];
$staff = [];
$statusMix = [];

try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $logs = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $staff = $pdo->query("SELECT id, full_name FROM delivery_staff ORDER BY full_name")->fetchAll(PDO::FETCH_ASSOC);
    $statusMix = $pdo->query("
        SELECT status, COUNT(*) AS total
        FROM delivery_logs
        WHERE DATE(timestamp) = CURDATE()
        GROUP BY status
        ORDER BY total DESC, status ASC
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
}
?>

<style>
.audit-page {
    display: grid;
    gap: 24px;
}

.audit-panel {
    background: #ffffff;
    border-radius: 18px;
    padding: 26px;
    box-shadow: 0 14px 32px rgba(36, 19, 80, 0.1);
}

.audit-panel h1,
.audit-panel h2 {
    margin: 0 0 10px;
    color: #531d8c;
}

.audit-panel p {
    margin: 0;
    color: #707084;
}

.filter-grid,
.status-grid {
    display: grid;
    gap: 14px;
}

.filter-grid {
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
    margin-top: 16px;
}

.filter-group label {
    display: block;
    margin-bottom: 6px;
    color: #636277;
    font-size: 13px;
    font-weight: 700;
}

.filter-group input,
.filter-group select {
    width: 100%;
    padding: 10px 12px;
    border-radius: 10px;
    border: 1px solid #d8d3ea;
}

.actions {
    display: flex;
    gap: 10px;
    align-items: end;
}

.btn {
    display: inline-block;
    padding: 10px 16px;
    border-radius: 10px;
    border: 0;
    background: #531d8c;
    color: #ffffff;
    text-decoration: none;
    font-weight: 700;
    cursor: pointer;
}

.btn.secondary {
    background: #e7def8;
    color: #531d8c;
}

.status-grid {
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
    margin-top: 16px;
}

.status-card {
    border-radius: 16px;
    padding: 18px;
    background: #faf9fd;
    border: 1px solid rgba(83, 29, 140, 0.08);
}

.status-card .value {
    font-size: 28px;
    font-weight: 700;
    color: #531d8c;
}

.status-card .label {
    margin-top: 8px;
    color: #707084;
    font-size: 14px;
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
</style>

<div class="audit-page">
    <section class="audit-panel">
        <h1>Delivery Audit Logs</h1>
        <p>Track every delivery state change with rider, customer, location, and timestamp context.</p>
    </section>

    <section class="audit-panel">
        <h2>Filters</h2>
        <form method="get">
            <div class="filter-grid">
                <div class="filter-group">
                    <label>Order ID</label>
                    <input type="number" name="order_id" value="<?= htmlspecialchars($_GET['order_id'] ?? '') ?>">
                </div>
                <div class="filter-group">
                    <label>Staff</label>
                    <select name="staff_id">
                        <option value="">All Staff</option>
                        <?php foreach ($staff as $member): ?>
                            <option value="<?= (int) $member['id'] ?>" <?= (($_GET['staff_id'] ?? '') == $member['id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($member['full_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-group">
                    <label>Status</label>
                    <select name="status">
                        <option value="">All Status</option>
                        <?php foreach (['Assigned', 'Out for Delivery', 'Delivered', 'Failed', 'Returned'] as $status): ?>
                            <option value="<?= htmlspecialchars($status) ?>" <?= (($_GET['status'] ?? '') === $status) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($status) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-group">
                    <label>Date From</label>
                    <input type="date" name="date_from" value="<?= htmlspecialchars($_GET['date_from'] ?? '') ?>">
                </div>
                <div class="filter-group">
                    <label>Date To</label>
                    <input type="date" name="date_to" value="<?= htmlspecialchars($_GET['date_to'] ?? '') ?>">
                </div>
                <div class="filter-group">
                    <label>Customer / Address</label>
                    <input type="text" name="search" value="<?= htmlspecialchars($_GET['search'] ?? '') ?>" placeholder="Search text">
                </div>
            </div>
            <div class="actions" style="margin-top: 16px;">
                <button class="btn" type="submit">Apply Filters</button>
                <a class="btn secondary" href="delivery_logs.php">Reset</a>
            </div>
        </form>
    </section>

    <section class="audit-panel">
        <h2>Today's Status Mix</h2>
        <div class="status-grid">
            <?php if ($statusMix): ?>
                <?php foreach ($statusMix as $item): ?>
                    <div class="status-card">
                        <div class="value"><?= number_format((int) $item['total']) ?></div>
                        <div class="label"><?= htmlspecialchars($item['status']) ?></div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="status-card">
                    <div class="value">0</div>
                    <div class="label">No logs today</div>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <section class="audit-panel">
        <h2>Log History</h2>
        <table>
            <thead>
                <tr>
                    <th>Timestamp</th>
                    <th>Order</th>
                    <th>Customer</th>
                    <th>Staff</th>
                    <th>Log Status</th>
                    <th>Current Delivery Status</th>
                    <th>Location</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($logs): ?>
                    <?php foreach ($logs as $log): ?>
                        <tr>
                            <td><?= htmlspecialchars($log['timestamp']) ?></td>
                            <td>#<?= (int) $log['order_id'] ?></td>
                            <td>
                                <?= htmlspecialchars($log['customer_name'] ?: '-') ?><br>
                                <small><?= htmlspecialchars($log['customer_phone'] ?: '-') ?></small>
                            </td>
                            <td><?= htmlspecialchars($log['staff_name'] ?: '-') ?></td>
                            <td><?= htmlspecialchars($log['status']) ?></td>
                            <td><?= htmlspecialchars($log['delivery_status'] ?: '-') ?></td>
                            <td>
                                <?= htmlspecialchars($log['location'] ?: '-') ?><br>
                                <small><?= htmlspecialchars($log['address'] ?: '-') ?></small>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="7">No delivery log records found for the current filters.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </section>
</div>

<?php require_once __DIR__ . '/../location/footer.php'; ?>
