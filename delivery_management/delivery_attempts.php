<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/delivery_workflow.php';

mhnz_reconcile_delivery_assignments($pdo);

/* =====================================================
   1) LOG NEW DELIVERY ATTEMPT
===================================================== */
if (isset($_POST['log_attempt'])) {
    $result = mhnz_log_delivery_attempt($pdo, $_POST, 'Delivery Staff', $_FILES);
    header('Location: delivery_attempts.php?' . ($result['success'] ? 'msg=' : 'error=') . urlencode($result['success'] ? 'Attempt logged successfully' : $result['message']));
    exit;
}

/* =====================================================
   2) UPDATE ATTEMPT
===================================================== */
if (isset($_POST['update_attempt'])) {
    $stmt = $pdo->prepare("
        UPDATE delivery_attempts 
        SET status=?, failure_reason=?, customer_feedback=?, next_attempt_date=?
        WHERE id=?
    ");

    $stmt->execute([
        $_POST['status'],
        $_POST['failure_reason'] ?? '',
        trim((string) ($_POST['customer_feedback'] ?? '')),
        $_POST['next_attempt_date'] ?: null,
        $_POST['id']
    ]);

    $attemptStateStmt = $pdo->prepare("SELECT order_id, staff_id, status, location_lat, location_lng FROM delivery_attempts WHERE id = ?");
    $attemptStateStmt->execute([$_POST['id']]);
    $attemptState = $attemptStateStmt->fetch(PDO::FETCH_ASSOC);

    if ($attemptState) {
        mhnz_update_delivery_progress(
            $pdo,
            (int)$attemptState['order_id'],
            (int)$attemptState['staff_id'],
            'Failed',
            (!empty($attemptState['location_lat']) && !empty($attemptState['location_lng']))
                ? $attemptState['location_lat'] . ',' . $attemptState['location_lng']
                : 'Updated from delivery attempts',
            'Attempt status: ' . trim((string) $attemptState['status']),
            'Delivery Staff'
        );
    }

    header('Location: delivery_attempts.php?msg=Attempt updated');
    exit;
}

require_once __DIR__ . '/../location/header.php';

/* =====================================================
   FETCH ATTEMPTS WITH FILTERS
===================================================== */
$where = [];
$params = [];

if (!empty($_GET['staff_id'])) {
    $where[] = "da.staff_id = ?";
    $params[] = $_GET['staff_id'];
}

if (!empty($_GET['status'])) {
    $where[] = "da.status = ?";
    $params[] = $_GET['status'];
}

if (!empty($_GET['date'])) {
    $where[] = "DATE(da.attempt_date) = ?";
    $params[] = $_GET['date'];
}

if (!empty($_GET['search'])) {
    $where[] = "(o.id LIKE ? OR o.customer_name LIKE ? OR o.customer_phone LIKE ?)";
    $search = '%' . $_GET['search'] . '%';
    $params[] = $search;
    $params[] = $search;
    $params[] = $search;
}

$sql = "
    SELECT da.*, ds.full_name as staff_name, ds.staff_id as staff_code, ds.phone_primary,
           o.id as order_id_ref, o.order_number as raw_order_number, o.created_at as order_created_at, o.customer_name, o.customer_phone, o.address, 
           o.total_amount, o.payment_method
    FROM delivery_attempts da
    JOIN delivery_staff ds ON da.staff_id = ds.id
    LEFT JOIN orders o ON da.order_id = o.id
";

if (!empty($where)) {
    $sql .= " WHERE " . implode(' AND ', $where);
}

$sql .= " ORDER BY da.attempt_date DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$attempts = $stmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($attempts as &$attempt) {
    $attempt['order_number'] = mhnz_resolve_order_number(
        (int) ($attempt['order_id'] ?? $attempt['order_id_ref'] ?? 0),
        $attempt['order_created_at'] ?? null,
        $attempt['raw_order_number'] ?? null
    );
}
unset($attempt);

/* =====================================================
   FETCH ALL STAFF FOR FILTER
===================================================== */
$staff = $pdo->query("SELECT id, full_name, staff_id FROM delivery_staff WHERE status IN ('Active', 'On Delivery') ORDER BY full_name")->fetchAll(PDO::FETCH_ASSOC);

/* =====================================================
   TODAY'S STATISTICS
===================================================== */
$stats = $pdo->query("
    SELECT 
        COUNT(*) as total_attempts,
        COUNT(CASE WHEN status='Customer Not Available' THEN 1 END) as customer_unavailable_count,
        COUNT(CASE WHEN status='Wrong Address' THEN 1 END) as wrong_address_count,
        COUNT(CASE WHEN next_attempt_date IS NOT NULL THEN 1 END) as retry_scheduled_count,
        ROUND(AVG(attempt_number), 1) as avg_attempts
    FROM delivery_attempts 
    WHERE DATE(attempt_date) = CURDATE()
")->fetch(PDO::FETCH_ASSOC);

$retryQueue = [];
$repeatFailures = [];
$interventionQueue = [];
$customerCallbackQueue = [];
$attemptSignals = [
    'overdue_retries' => 0,
    'due_today' => 0,
    'payment_issues' => 0,
    'refusals' => 0,
    'with_proof' => 0,
];

try {
    $retryStmt = $pdo->query("
        SELECT
            da.order_id,
            da.attempt_number,
            da.status,
            da.next_attempt_date,
            ds.full_name AS staff_name,
            o.customer_name,
            o.customer_phone,
            o.address
        FROM delivery_attempts da
        JOIN (
            SELECT order_id, MAX(id) AS latest_id
            FROM delivery_attempts
            WHERE next_attempt_date IS NOT NULL
            GROUP BY order_id
        ) latest_attempts ON latest_attempts.latest_id = da.id
        JOIN delivery_staff ds ON ds.id = da.staff_id
        LEFT JOIN orders o ON o.id = da.order_id
        WHERE da.next_attempt_date IS NOT NULL
        ORDER BY da.next_attempt_date ASC
        LIMIT 8
    ");
    $retryQueue = $retryStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
}

foreach ($attempts as $attempt) {
    if ((int) ($attempt['attempt_number'] ?? 0) >= 2 && count($repeatFailures) < 6) {
        $repeatFailures[] = $attempt;
    }

    if (!empty($attempt['next_attempt_date'])) {
        $nextAttempt = strtotime((string) $attempt['next_attempt_date']);
        if ($nextAttempt !== false) {
            if ($nextAttempt < time()) {
                $attemptSignals['overdue_retries']++;
            } elseif (date('Y-m-d', $nextAttempt) === date('Y-m-d')) {
                $attemptSignals['due_today']++;
            }
        }
    }

    if (($attempt['status'] ?? '') === 'Payment Issue') {
        $attemptSignals['payment_issues']++;
    }

    if (in_array(($attempt['status'] ?? ''), ['Refused', 'Cancelled'], true)) {
        $attemptSignals['refusals']++;
    }

    if (!empty($attempt['photo_proof'])) {
        $attemptSignals['with_proof']++;
    }

    $attemptStatus = (string) ($attempt['status'] ?? '');
    $requiresIntervention =
        in_array($attemptStatus, ['Wrong Address', 'Payment Issue', 'Refused', 'Cancelled'], true) ||
        (int) ($attempt['attempt_number'] ?? 0) >= 3 ||
        empty($attempt['next_attempt_date']);

    if ($requiresIntervention && count($interventionQueue) < 6) {
        $interventionQueue[] = $attempt;
    }

    if (in_array($attemptStatus, ['Customer Not Available', 'Refused', 'Payment Issue'], true) && count($customerCallbackQueue) < 6) {
        $customerCallbackQueue[] = $attempt;
    }
}
?>

<style>
body { font-family: 'Times New Roman', Times, serif; }
.container {
    max-width: 1400px;
    margin: 20px auto;
    background: #fff;
    border-radius: 10px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    padding: 25px;
}

h2 {
    color: #530862;
    margin-bottom: 20px;
    border-bottom: 3px solid #530862;
    padding-bottom: 10px;
}

.stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
    gap: 15px;
    margin: 20px 0;
}

.stat-card {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    padding: 20px;
    border-radius: 10px;
    color: white;
    text-align: center;
}

.stat-card.success {
    background: linear-gradient(135deg, #43e97b 0%, #38f9d7 100%);
}

.stat-card.failed {
    background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
}

.stat-card.rescheduled {
    background: linear-gradient(135deg, #fbc2eb 0%, #a6c1ee 100%);
}

.stat-card .value {
    font-size: 32px;
    font-weight: bold;
    margin-bottom: 5px;
}

.stat-card .label {
    font-size: 13px;
    opacity: 0.9;
}

.btn {
    padding: 8px 16px;
    border-radius: 6px;
    border: none;
    background: #530862;
    color: #fff;
    cursor: pointer;
    margin-right: 8px;
    text-decoration: none;
    display: inline-block;
    font-size: 14px;
}

.btn:hover { background: #670a6e; }
.btn-success { background: #28a745; }
.btn-success:hover { background: #218838; }
.btn-warning { background: #ffc107; color: #000; }
.btn-warning:hover { background: #e0a800; }

.filter-bar {
    background: #f8f9fa;
    padding: 15px;
    border-radius: 8px;
    margin-bottom: 20px;
}

.filter-bar form {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    align-items: end;
}

.filter-group {
    display: flex;
    flex-direction: column;
}

.filter-group label {
    font-size: 12px;
    font-weight: 600;
    color: #666;
    margin-bottom: 5px;
}

.filter-group select,
.filter-group input {
    padding: 6px 10px;
    border: 1px solid #ddd;
    border-radius: 4px;
}

table {
    width: 100%;
    border-collapse: collapse;
    margin: 20px 0;
    font-size: 13px;
}

th, td {
    border: 1px solid #ddd;
    padding: 10px;
    text-align: left;
}

th {
    background: #f3eaff;
    font-weight: 600;
    color: #530862;
}

tbody tr:hover {
    background: #f9f9f9;
}

.status-badge {
    padding: 4px 10px;
    border-radius: 12px;
    font-size: 12px;
    font-weight: 600;
    display: inline-block;
}

.status-success { background: #d4edda; color: #155724; }
.status-failed { background: #f8d7da; color: #721c24; }
.status-rescheduled { background: #fff3cd; color: #856404; }
.status-customer-unavailable { background: #e2e3e5; color: #383d41; }
.status-wrong-address { background: #ffe8cc; color: #7c4700; }
.status-payment-issue { background: #f8d7da; color: #721c24; }
.status-refused { background: #fde2e4; color: #8f1d21; }
.status-cancelled { background: #e9ecef; color: #495057; }

.attempt-badge {
    background: #530862;
    color: white;
    padding: 3px 8px;
    border-radius: 50%;
    font-weight: bold;
    font-size: 12px;
}

.alert {
    padding: 12px 20px;
    border-radius: 6px;
    margin-bottom: 20px;
}

.alert-success {
    background: #d4edda;
    color: #155724;
    border: 1px solid #c3e6cb;
}

.modal {
    display: none;
    position: fixed;
    z-index: 1000;
    left: 0;
    top: 0;
    width: 100%;
    height: 100%;
    background-color: rgba(0,0,0,0.5);
    overflow-y: auto;
}

.modal-content {
    background-color: #fefefe;
    margin: 30px auto;
    padding: 30px;
    border-radius: 10px;
    width: 90%;
    max-width: 600px;
    box-shadow: 0 4px 20px rgba(0,0,0,0.3);
}

.close {
    color: #aaa;
    float: right;
    font-size: 28px;
    font-weight: bold;
    cursor: pointer;
}

.close:hover {
    color: #000;
}

.form-group {
    margin-bottom: 15px;
}

.form-group label {
    display: block;
    font-weight: 600;
    margin-bottom: 5px;
    color: #333;
}

.form-group input,
.form-group select,
.form-group textarea {
    width: 100%;
    padding: 8px 12px;
    border: 1px solid #ddd;
    border-radius: 4px;
}

.ops-grid {
    display: grid;
    grid-template-columns: 1.15fr 0.85fr;
    gap: 18px;
    margin-bottom: 20px;
}

.ops-card {
    background: #f8f9fa;
    border: 1px solid #e9ecef;
    border-radius: 10px;
    padding: 18px;
}

.ops-card h3 {
    margin: 0 0 12px 0;
    color: #530862;
    font-size: 18px;
}

.ops-list {
    display: grid;
    gap: 10px;
}

.ops-item {
    background: white;
    border: 1px solid #ececec;
    border-left: 4px solid #530862;
    border-radius: 8px;
    padding: 12px 14px;
}

.ops-item strong {
    display: block;
    color: #333;
    margin-bottom: 5px;
}

.ops-item p {
    margin: 0;
    font-size: 13px;
    color: #666;
    line-height: 1.5;
}

.signal-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px;
}

.signal-box {
    background: white;
    border-radius: 8px;
    border: 1px solid #ececec;
    padding: 14px;
}

.signal-box .count {
    font-size: 24px;
    font-weight: 700;
    color: #530862;
}

.signal-box .name {
    font-size: 13px;
    color: #666;
}

@media (max-width: 980px) {
    .ops-grid {
        grid-template-columns: 1fr;
    }
}
</style>

<div class="container">
    <h2>Failed Delivery Attempts</h2>
    <p style="color: #666; margin-bottom: 20px;">Manage retry windows, customer callbacks, and exception resolution before orders fall out of SLA.</p>

    <?php if(isset($_GET['msg'])): ?>
        <div class="alert alert-success">
            ✓ <?= htmlspecialchars($_GET['msg']) ?>
        </div>
    <?php endif; ?>
    <?php if(isset($_GET['error'])): ?>
        <div class="alert" style="background:#fee2e2;color:#991b1b;border:1px solid #fecaca;">
            <?= htmlspecialchars($_GET['error']) ?>
        </div>
    <?php endif; ?>

    <!-- STATISTICS -->
    <div class="stats-grid">
        <div class="stat-card">
            <div class="value"><?= $stats['total_attempts'] ?></div>
            <div class="label">Total Attempts Today</div>
        </div>
        <div class="stat-card success">
            <div class="value"><?= $stats['customer_unavailable_count'] ?></div>
            <div class="label">Customer Not Available</div>
        </div>
        <div class="stat-card failed">
            <div class="value"><?= $stats['wrong_address_count'] ?></div>
            <div class="label">Wrong Address Cases</div>
        </div>
        <div class="stat-card rescheduled">
            <div class="value"><?= $stats['retry_scheduled_count'] ?></div>
            <div class="label">Retry Scheduled</div>
        </div>
        <div class="stat-card" style="background: linear-gradient(135deg, #fa709a 0%, #fee140 100%);">
            <div class="value"><?= $stats['avg_attempts'] ?></div>
            <div class="label">Avg Attempts/Order</div>
        </div>
    </div>

    <div class="ops-grid">
        <div class="ops-card">
            <h3>Retry Queue</h3>
            <?php if (!empty($retryQueue)): ?>
                <div class="ops-list">
                    <?php foreach ($retryQueue as $retry): ?>
                        <div class="ops-item">
                            <strong>Order #<?= (int) $retry['order_id'] ?> | Attempt <?= (int) $retry['attempt_number'] ?></strong>
                            <p><?= htmlspecialchars($retry['customer_name'] ?? 'Customer') ?> | <?= htmlspecialchars($retry['staff_name'] ?? 'Staff') ?> | <?= htmlspecialchars($retry['status']) ?></p>
                            <p>Next retry: <?= htmlspecialchars((string) $retry['next_attempt_date']) ?> | <?= htmlspecialchars($retry['address'] ?? 'Address unavailable') ?></p>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="ops-item"><strong>No scheduled retries</strong><p>There are no pending retry windows right now.</p></div>
            <?php endif; ?>
        </div>

        <div class="ops-card">
            <h3>Exception Control</h3>
            <div class="signal-grid">
                <div class="signal-box">
                    <div class="count"><?= $attemptSignals['overdue_retries'] ?></div>
                    <div class="name">Overdue retries</div>
                </div>
                <div class="signal-box">
                    <div class="count"><?= $attemptSignals['due_today'] ?></div>
                    <div class="name">Due today</div>
                </div>
                <div class="signal-box">
                    <div class="count"><?= $attemptSignals['payment_issues'] ?></div>
                    <div class="name">Payment issues</div>
                </div>
                <div class="signal-box">
                    <div class="count"><?= $attemptSignals['refusals'] ?></div>
                    <div class="name">Refused or cancelled</div>
                </div>
                <div class="signal-box">
                    <div class="count"><?= count($repeatFailures) ?></div>
                    <div class="name">Repeat failures shown</div>
                </div>
                <div class="signal-box">
                    <div class="count"><?= $attemptSignals['with_proof'] ?></div>
                    <div class="name">Attempts with proof photo</div>
                </div>
            </div>

            <div class="ops-list" style="margin-top: 14px;">
                <?php if (!empty($repeatFailures)): ?>
                    <?php foreach ($repeatFailures as $repeat): ?>
                        <div class="ops-item">
                            <strong>Order #<?= (int) $repeat['order_number'] ?> | Attempt <?= (int) $repeat['attempt_number'] ?></strong>
                            <p><?= htmlspecialchars($repeat['customer_name'] ?? 'Customer') ?> | <?= htmlspecialchars($repeat['status']) ?></p>
                            <p><?= htmlspecialchars($repeat['failure_reason'] ?: 'No reason recorded') ?></p>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="ops-item"><strong>No repeat-failure watchlist</strong><p>There are no multi-attempt delivery failures in the current filtered result.</p></div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="ops-grid">
        <div class="ops-card">
            <h3>Intervention Desk</h3>
            <?php if (!empty($interventionQueue)): ?>
                <div class="ops-list">
                    <?php foreach ($interventionQueue as $intervention): ?>
                        <div class="ops-item">
                            <strong>Order #<?= (int) $intervention['order_number'] ?> | Attempt <?= (int) $intervention['attempt_number'] ?></strong>
                            <p><?= htmlspecialchars($intervention['customer_name'] ?? 'Customer') ?> | <?= htmlspecialchars($intervention['status']) ?> | <?= htmlspecialchars($intervention['staff_name'] ?? 'Staff') ?></p>
                            <p><?= htmlspecialchars($intervention['failure_reason'] ?: 'No reason recorded') ?></p>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="ops-item"><strong>No escalations pending</strong><p>There are no address, payment, or high-attempt exceptions in the current result.</p></div>
            <?php endif; ?>
        </div>

        <div class="ops-card">
            <h3>Customer Callback Queue</h3>
            <?php if (!empty($customerCallbackQueue)): ?>
                <div class="ops-list">
                    <?php foreach ($customerCallbackQueue as $callback): ?>
                        <div class="ops-item">
                            <strong>Order #<?= (int) $callback['order_number'] ?> | <?= htmlspecialchars($callback['customer_name'] ?? 'Customer') ?></strong>
                            <p><?= htmlspecialchars($callback['customer_phone'] ?? 'Phone unavailable') ?> | <?= htmlspecialchars($callback['status']) ?></p>
                            <p>Next retry: <?= !empty($callback['next_attempt_date']) ? htmlspecialchars((string) $callback['next_attempt_date']) : 'Not yet scheduled' ?></p>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="ops-item"><strong>No callback queue</strong><p>Failed attempts are either already scheduled or do not need customer reconfirmation right now.</p></div>
            <?php endif; ?>
        </div>
    </div>

    <!-- FILTERS -->
    <div class="filter-bar">
        <form method="get">
            <div class="filter-group">
                <label>Staff</label>
                <select name="staff_id">
                    <option value="">All Staff</option>
                    <?php foreach ($staff as $s): ?>
                        <option value="<?= $s['id'] ?>" <?= ($_GET['staff_id'] ?? '') == $s['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($s['full_name']) ?> (<?= $s['staff_id'] ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="filter-group">
                <label>Status</label>
                <select name="status">
                    <option value="">All Status</option>
                    <option value="Failed" <?= ($_GET['status'] ?? '') == 'Failed' ? 'selected' : '' ?>>Failed</option>
                    <option value="Customer Not Available" <?= ($_GET['status'] ?? '') == 'Customer Not Available' ? 'selected' : '' ?>>Customer Not Available</option>
                    <option value="Wrong Address" <?= ($_GET['status'] ?? '') == 'Wrong Address' ? 'selected' : '' ?>>Wrong Address</option>
                    <option value="Payment Issue" <?= ($_GET['status'] ?? '') == 'Payment Issue' ? 'selected' : '' ?>>Payment Issue</option>
                    <option value="Refused" <?= ($_GET['status'] ?? '') == 'Refused' ? 'selected' : '' ?>>Refused</option>
                    <option value="Cancelled" <?= ($_GET['status'] ?? '') == 'Cancelled' ? 'selected' : '' ?>>Cancelled</option>
                </select>
            </div>

            <div class="filter-group">
                <label>Date</label>
                <input type="date" name="date" value="<?= htmlspecialchars($_GET['date'] ?? '') ?>">
            </div>

            <div class="filter-group">
                <label>Search</label>
                <input type="text" name="search" value="<?= htmlspecialchars($_GET['search'] ?? '') ?>" placeholder="Order, customer...">
            </div>

            <div class="filter-group">
                <label>&nbsp;</label>
                <button type="submit" class="btn">Filter</button>
                <a href="delivery_attempts.php" class="btn btn-success">Reset</a>
                <button type="button" class="btn btn-success" onclick="document.getElementById('logModal').style.display='block'">+ Log Attempt</button>
            </div>
        </form>
    </div>

    <!-- ATTEMPTS TABLE -->
    <?php if (!empty($attempts)): ?>
        <table>
            <thead>
                <tr>
                    <th>Attempt #</th>
                    <th>Order</th>
                    <th>Customer</th>
                    <th>Staff</th>
                    <th>Status</th>
                    <th>Failure Reason</th>
                    <th>Attempt Time</th>
                    <th>Next Scheduled</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($attempts as $a): ?>
                    <tr>
                        <td>
                            <span class="attempt-badge"><?= $a['attempt_number'] ?></span>
                        </td>
                        <td>
                            <strong>#<?= $a['order_number'] ?></strong><br>
                            <small style="color: #666;">₹<?= number_format($a['total_amount'], 2) ?> (<?= $a['payment_method'] ?>)</small>
                        </td>
                        <td>
                            <?= htmlspecialchars($a['customer_name'] ?? 'N/A') ?><br>
                            <small style="color: #666;"><?= htmlspecialchars($a['customer_phone'] ?? '') ?></small>
                        </td>
                        <td>
                            <?= htmlspecialchars($a['staff_name']) ?><br>
                            <small style="color: #666;"><?= $a['staff_code'] ?></small>
                        </td>
                        <td>
                            <span class="status-badge status-<?= strtolower(str_replace(' ', '-', $a['status'])) ?>">
                                <?= $a['status'] ?>
                            </span>
                        </td>
                        <td>
                            <?= $a['failure_reason'] ? htmlspecialchars($a['failure_reason']) : '-' ?>
                            <?php if ($a['customer_feedback']): ?>
                                <br><small style="color: #666;"><?= htmlspecialchars($a['customer_feedback']) ?></small>
                            <?php endif; ?>
                        </td>
                        <td style="font-size: 12px;">
                            <?= date('d M Y<br>h:i A', strtotime($a['attempt_date'])) ?>
                        </td>
                        <td style="font-size: 12px;">
                            <?= $a['next_attempt_date'] ? date('d M Y<br>h:i A', strtotime($a['next_attempt_date'])) : '-' ?>
                        </td>
                        <td style="white-space: nowrap;">
                            <button class="btn btn-warning" onclick="editAttempt(<?= htmlspecialchars(json_encode($a)) ?>)">Edit</button>
                            <?php if (!empty($a['photo_proof'])): ?>
                                <a href="../<?= htmlspecialchars($a['photo_proof']) ?>" target="_blank" class="btn" style="background:#6f42c1;">Proof</a>
                            <?php endif; ?>
                            <?php if ($a['location_lat'] && $a['location_lng']): ?>
                                <a href="https://www.google.com/maps?q=<?= $a['location_lat'] ?>,<?= $a['location_lng'] ?>" 
                                   target="_blank" class="btn" style="background: #17a2b8;">Map</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php else: ?>
        <div style="text-align: center; padding: 60px; color: #999;">
            <div style="font-size: 64px;">📦</div>
            <div style="margin-top: 15px; font-size: 18px;">No delivery attempts found</div>
            <button class="btn btn-success" style="margin-top: 20px;" onclick="document.getElementById('logModal').style.display='block'">
                + Log First Attempt
            </button>
        </div>
    <?php endif; ?>
</div>

<!-- MODAL: Log Attempt -->
<div id="logModal" class="modal">
    <div class="modal-content">
        <span class="close" onclick="closeModal('logModal')">&times;</span>
        <h3>Log Delivery Attempt</h3>
        <form method="post" enctype="multipart/form-data">
            <div class="form-group">
                <label>Order ID *</label>
                <input type="number" name="order_id" required>
            </div>

            <div class="form-group">
                <label>Delivery Staff *</label>
                <select name="staff_id" required>
                    <option value="">Select Staff</option>
                    <?php foreach ($staff as $s): ?>
                        <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['full_name']) ?> (<?= $s['staff_id'] ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label>Attempt Number *</label>
                <select name="attempt_number" required>
                    <option value="1">1st Attempt</option>
                    <option value="2">2nd Attempt</option>
                    <option value="3">3rd Attempt</option>
                    <option value="4">4th Attempt</option>
                    <option value="5">5th Attempt</option>
                </select>
            </div>

            <div class="form-group">
                <label>Attempt Status *</label>
                <select name="status" required>
                    <option value="Failed">Failed</option>
                    <option value="Customer Not Available">Customer Not Available</option>
                    <option value="Wrong Address">Wrong Address</option>
                    <option value="Payment Issue">Payment Issue</option>
                    <option value="Refused">Refused</option>
                    <option value="Cancelled">Cancelled</option>
                </select>
            </div>

            <div class="form-group" id="failureReasonGroup">
                <label>Failure Reason</label>
                <select name="failure_reason">
                    <option value="">Select reason</option>
                    <option value="Customer not home">Customer not home</option>
                    <option value="Wrong address">Wrong address</option>
                    <option value="Customer refused">Customer refused</option>
                    <option value="No cash available (COD)">No cash available (COD)</option>
                    <option value="Customer asked to reschedule">Customer asked to reschedule</option>
                    <option value="Security restricted access">Security restricted access</option>
                    <option value="Weather conditions">Weather conditions</option>
                    <option value="Vehicle breakdown">Vehicle breakdown</option>
                    <option value="Area unreachable">Area unreachable</option>
                    <option value="Other">Other</option>
                </select>
            </div>

            <div class="form-group">
                <label>Next Attempt Scheduled</label>
                <input type="datetime-local" name="next_attempt_date">
            </div>

            <div class="form-group">
                <label>Location (GPS)</label>
                <input type="text" name="location_lat" placeholder="Latitude" id="log_lat">
                <input type="text" name="location_lng" placeholder="Longitude" id="log_lng" style="margin-top: 5px;">
                <button type="button" class="btn" onclick="captureLocation('log')" style="margin-top: 5px;">Get GPS</button>
            </div>

            <div class="form-group">
                <label>Doorstep Proof Photo</label>
                <input type="file" name="photo_proof" accept="image/*">
                <small style="color: #666;">Capture locked gate, closed shop, address issue, or payment refusal evidence.</small>
            </div>

            <div class="form-group">
                <label>Customer Feedback / Notes</label>
                <textarea name="customer_feedback" placeholder="What happened at the doorstep?"></textarea>
            </div>

            <button type="submit" name="log_attempt" class="btn btn-success">Log Attempt</button>
            <button type="button" class="btn" onclick="closeModal('logModal')">Cancel</button>
        </form>
    </div>
</div>

<!-- MODAL: Edit Attempt -->
<div id="editModal" class="modal">
    <div class="modal-content">
        <span class="close" onclick="closeModal('editModal')">&times;</span>
        <h3>Edit Delivery Attempt</h3>
        <form method="post">
            <input type="hidden" name="id" id="edit_id">
            
            <div class="form-group">
                <label>Attempt Status *</label>
                <select name="status" id="edit_status" required>
                    <option value="Failed">Failed</option>
                    <option value="Customer Not Available">Customer Not Available</option>
                    <option value="Wrong Address">Wrong Address</option>
                    <option value="Payment Issue">Payment Issue</option>
                    <option value="Refused">Refused</option>
                    <option value="Cancelled">Cancelled</option>
                </select>
            </div>

            <div class="form-group" id="editFailureReasonGroup">
                <label>Failure Reason</label>
                <select name="failure_reason" id="edit_failure_reason">
                    <option value="">Select reason</option>
                    <option value="Customer not home">Customer not home</option>
                    <option value="Wrong address">Wrong address</option>
                    <option value="Customer refused">Customer refused</option>
                    <option value="No cash available (COD)">No cash available (COD)</option>
                    <option value="Security restricted access">Security restricted access</option>
                    <option value="Weather conditions">Weather conditions</option>
                    <option value="Vehicle breakdown">Vehicle breakdown</option>
                    <option value="Area unreachable">Area unreachable</option>
                    <option value="Other">Other</option>
                </select>
            </div>

            <div class="form-group">
                <label>Next Attempt Scheduled</label>
                <input type="datetime-local" name="next_attempt_date" id="edit_next_scheduled">
            </div>

            <div class="form-group">
                <label>Customer Feedback / Notes</label>
                <textarea name="customer_feedback" id="edit_notes" placeholder="Additional details"></textarea>
            </div>

            <button type="submit" name="update_attempt" class="btn btn-success">Update</button>
            <button type="button" class="btn" onclick="closeModal('editModal')">Cancel</button>
        </form>
    </div>
</div>

<script>
function editAttempt(attempt) {
    document.getElementById('edit_id').value = attempt.id;
    document.getElementById('edit_status').value = attempt.status;
    document.getElementById('edit_failure_reason').value = attempt.failure_reason || '';
    document.getElementById('edit_next_scheduled').value = attempt.next_attempt_date ? attempt.next_attempt_date.replace(' ', 'T').substring(0, 16) : '';
    document.getElementById('edit_notes').value = attempt.customer_feedback || '';
    document.getElementById('editModal').style.display = 'block';
}

function captureLocation(prefix) {
    if (navigator.geolocation) {
        navigator.geolocation.getCurrentPosition(function(position) {
            document.getElementById(prefix + '_lat').value = position.coords.latitude.toFixed(6);
            document.getElementById(prefix + '_lng').value = position.coords.longitude.toFixed(6);
            alert('Location captured!');
        }, function() {
            alert('Unable to get location. Please enter manually.');
        });
    } else {
        alert('Geolocation not supported.');
    }
}

function closeModal(modalId) {
    document.getElementById(modalId).style.display = 'none';
}

// Close modal when clicking outside
window.onclick = function(event) {
    const modals = ['logModal', 'editModal'];
    modals.forEach(modalId => {
        const modal = document.getElementById(modalId);
        if (event.target == modal) {
            modal.style.display = 'none';
        }
    });
}
</script>

<?php require_once __DIR__ . '/../location/footer.php'; ?>
