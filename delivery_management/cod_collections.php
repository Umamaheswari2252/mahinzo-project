<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/delivery_workflow.php';

mhnz_reconcile_cod_collections($pdo);

if (!function_exists('mhnz_store_cod_payment_proof')) {
    function mhnz_store_cod_payment_proof(array $file, $existingPath = null)
    {
        if (empty($file['name']) || empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            return ['success' => true, 'path' => $existingPath];
        }

        $uploadDir = dirname(__DIR__) . '/uploads/cod_collections/';
        if (!is_dir($uploadDir) && !mkdir($uploadDir, 0777, true) && !is_dir($uploadDir)) {
            return ['success' => false, 'message' => 'Unable to create the COD proof upload folder'];
        }

        $proofName = time() . '_cod_' . uniqid('', true) . '_' . basename((string) $file['name']);
        $relativePath = 'uploads/cod_collections/' . $proofName;

        if (!move_uploaded_file($file['tmp_name'], $uploadDir . $proofName)) {
            return ['success' => false, 'message' => 'COD payment proof upload failed'];
        }

        if (!empty($existingPath) && file_exists(dirname(__DIR__) . '/' . $existingPath)) {
            @unlink(dirname(__DIR__) . '/' . $existingPath);
        }

        return ['success' => true, 'path' => $relativePath];
    }
}

/* =====================================================
   1) MARK COD AS COLLECTED
===================================================== */
if (isset($_POST['mark_collected'])) {
    $collectionId = (int) ($_POST['id'] ?? 0);
    $collectedAmount = (float) ($_POST['collected_amount'] ?? 0);
    if ($collectionId <= 0 || $collectedAmount <= 0) {
        header('Location: cod_collections.php?error=' . urlencode('Enter a valid collected COD amount'));
        exit;
    }

    $collectionStmt = $pdo->prepare("SELECT c.order_id, c.staff_id, c.cod_amount, c.payment_proof, c.notes, ds.full_name as staff_name FROM cod_collections c LEFT JOIN delivery_staff ds ON ds.id = c.staff_id WHERE c.id = ? LIMIT 1");
    $collectionStmt->execute([$collectionId]);
    $collection = $collectionStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$collection) {
        header('Location: cod_collections.php?error=' . urlencode('COD collection record not found'));
        exit;
    }

    $proofUpload = mhnz_store_cod_payment_proof($_FILES['payment_proof'] ?? [], $collection['payment_proof'] ?? null);
    if (!$proofUpload['success']) {
        header('Location: cod_collections.php?error=' . urlencode($proofUpload['message']));
        exit;
    }

    $notes = trim((string) ($_POST['notes'] ?? ''));
    $paymentStatus = $collectedAmount >= (float) ($collection['cod_amount'] ?? 0) ? 'paid' : 'pending';

    $stmt = $pdo->prepare("
        UPDATE cod_collections 
        SET collection_status='Collected', collected_amount=?, collected_date=NOW(), payment_proof=?, notes=?
        WHERE id=?
    ");
    $stmt->execute([$collectedAmount, $proofUpload['path'], $notes, $collectionId]);

    if ($collection) {
        $orderStmt = $pdo->prepare(
            "UPDATE orders
             SET cod_collected = 1,
                 cod_collected_amount = ?,
                 cod_collected_at = CURRENT_TIMESTAMP,
                 cod_collected_by = ?,
                 payment_status = ?,
                 updated_at = CURRENT_TIMESTAMP
             WHERE id = ?"
        );
        $orderStmt->execute([
            $collectedAmount,
            $collection['staff_name'] ?: 'Delivery Staff',
            $paymentStatus,
            $collection['order_id'],
        ]);
    }

    header('Location: cod_collections.php?msg=Marked as collected');
    exit;
}

/* =====================================================
   2) SUBMIT COD TO OFFICE
===================================================== */
if (isset($_POST['submit_cod'])) {
    $ids = $_POST['collection_ids'] ?? [];
    if (!empty($ids)) {
        $in = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $pdo->prepare("UPDATE cod_collections SET collection_status='Submitted', submitted_date=NOW(), submitted_to=? WHERE id IN ($in)");
        $stmt->execute(array_merge([$_POST['submitted_to']], $ids));
        header('Location: cod_collections.php?msg=COD submitted successfully');
        exit;
    }
}

/* =====================================================
   3) VERIFY COD
===================================================== */
if (isset($_POST['verify_cod'])) {
    $collectionId = (int) ($_POST['id'] ?? 0);
    $collectionStmt = $pdo->prepare("SELECT order_id, collected_amount, cod_amount FROM cod_collections WHERE id = ? LIMIT 1");
    $collectionStmt->execute([$collectionId]);
    $collection = $collectionStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$collection) {
        header('Location: cod_collections.php?error=' . urlencode('COD collection record not found'));
        exit;
    }

    $collectedAmount = (float) ($collection['collected_amount'] ?: 0);
    $expectedAmount = (float) ($collection['cod_amount'] ?: 0);
    $rawDiscrepancy = trim((string) ($_POST['discrepancy_amount'] ?? ''));
    $discrepancyAmount = $rawDiscrepancy !== '' ? (float) $rawDiscrepancy : ($collectedAmount - $expectedAmount);
    if (abs($discrepancyAmount) < 0.01 && abs($collectedAmount - $expectedAmount) >= 0.01) {
        $discrepancyAmount = $collectedAmount - $expectedAmount;
    }

    $discrepancyReason = trim((string) ($_POST['discrepancy_reason'] ?? ''));
    if (abs($discrepancyAmount) >= 0.01 && $discrepancyReason === '') {
        $discrepancyReason = 'Collected amount does not match the COD expected amount';
    }

    $verificationStatus = abs($discrepancyAmount) >= 0.01 ? 'Partial' : 'Verified';
    $paymentStatus = ($verificationStatus === 'Verified' && $collectedAmount >= $expectedAmount) ? 'paid' : 'pending';

    $stmt = $pdo->prepare("
        UPDATE cod_collections 
        SET collection_status=?, verified_by=?, verification_date=NOW(), discrepancy_amount=?, discrepancy_reason=?
        WHERE id=?
    ");
    $stmt->execute([
        $verificationStatus,
        $_SESSION['admin_id'] ?? 1, // Admin ID
        $discrepancyAmount,
        $discrepancyReason,
        $collectionId
    ]);

    if ($collection) {
        $finalAmount = $collectedAmount > 0 ? $collectedAmount : $expectedAmount;
        $orderStmt = $pdo->prepare(
            "UPDATE orders
             SET cod_collected = ?,
                 cod_collected_amount = ?,
                 payment_status = ?,
                 updated_at = CURRENT_TIMESTAMP
             WHERE id = ?"
        );
        $orderStmt->execute([
            $finalAmount > 0 ? 1 : 0,
            $finalAmount,
            $paymentStatus,
            $collection['order_id'],
        ]);
    }

    header('Location: cod_collections.php?msg=' . urlencode($verificationStatus === 'Verified' ? 'COD verified' : 'COD settled with discrepancy'));
    exit;
}

require_once __DIR__ . '/../location/header.php';

/* =====================================================
   FETCH COLLECTIONS WITH FILTERS
===================================================== */
$where = [];
$params = [];

if (!empty($_GET['staff_id'])) {
    $where[] = "c.staff_id = ?";
    $params[] = $_GET['staff_id'];
}

if (!empty($_GET['status'])) {
    $where[] = "c.collection_status = ?";
    $params[] = $_GET['status'];
}

if (!empty($_GET['date'])) {
    $where[] = "DATE(c.collected_date) = ?";
    $params[] = $_GET['date'];
}

if (!empty($_GET['search'])) {
    $where[] = "(o.id LIKE ? OR o.customer_name LIKE ? OR ds.full_name LIKE ?)";
    $search = '%' . $_GET['search'] . '%';
    $params[] = $search;
    $params[] = $search;
    $params[] = $search;
}

$sql = "
    SELECT c.*, ds.full_name as staff_name, ds.staff_id as staff_code, o.customer_name, o.id as order_id_ref, o.order_number as raw_order_number, o.created_at as order_created_at
    FROM cod_collections c
    JOIN delivery_staff ds ON c.staff_id = ds.id
    LEFT JOIN orders o ON c.order_id = o.id
";

if (!empty($where)) {
    $sql .= " WHERE " . implode(' AND ', $where);
}

$sql .= " ORDER BY c.collected_date DESC, c.id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$collections = $stmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($collections as &$collection) {
    $collection['order_number'] = mhnz_resolve_order_number(
        (int) ($collection['order_id'] ?? $collection['order_id_ref'] ?? 0),
        $collection['order_created_at'] ?? null,
        $collection['raw_order_number'] ?? null
    );
}
unset($collection);

/* =====================================================
   FETCH ALL STAFF FOR FILTER
===================================================== */
$staff = $pdo->query("SELECT id, full_name, staff_id FROM delivery_staff WHERE status='Active' ORDER BY full_name")->fetchAll(PDO::FETCH_ASSOC);

/* =====================================================
   SUMMARY STATISTICS
===================================================== */
$summaryStmt = $pdo->query("
    SELECT 
        collection_status,
        COUNT(*) as count,
        SUM(cod_amount) as total_cod,
        SUM(collected_amount) as total_collected,
        SUM(discrepancy_amount) as total_discrepancy
    FROM cod_collections
    WHERE DATE(collected_date) = CURDATE()
    GROUP BY collection_status
");
$summary = $summaryStmt->fetchAll(PDO::FETCH_ASSOC);

$settlementSignals = [
    'cash_with_rider' => 0.0,
    'awaiting_verify' => 0.0,
    'discrepancy_cases' => 0,
    'proof_attached' => 0,
    'partial_cases' => 0,
];
$cashExposureByStaff = [];
$officeHandoffQueue = [];
$discrepancyQueue = [];

foreach ($collections as $collection) {
    $expectedAmount = (float) ($collection['cod_amount'] ?? 0);
    $effectiveCollected = (float) (($collection['collected_amount'] ?? 0) > 0 ? $collection['collected_amount'] : $collection['cod_amount']);
    $status = (string) ($collection['collection_status'] ?? '');

    if (!empty($collection['payment_proof'])) {
        $settlementSignals['proof_attached']++;
    }

    if (in_array($status, ['Collected', 'Partial'], true)) {
        $settlementSignals['cash_with_rider'] += $effectiveCollected;
        $staffKey = trim((string) ($collection['staff_name'] ?? 'Delivery Staff'));
        if (!isset($cashExposureByStaff[$staffKey])) {
            $cashExposureByStaff[$staffKey] = 0.0;
        }
        $cashExposureByStaff[$staffKey] += $effectiveCollected;
    }

    if ($status === 'Submitted') {
        $settlementSignals['awaiting_verify'] += $effectiveCollected;
        if (count($officeHandoffQueue) < 6) {
            $officeHandoffQueue[] = $collection;
        }
    }

    $hasMismatch =
        abs((float) ($collection['discrepancy_amount'] ?? 0)) >= 0.01 ||
        abs($effectiveCollected - $expectedAmount) >= 0.01 ||
        $status === 'Partial';

    if ($hasMismatch) {
        $settlementSignals['discrepancy_cases']++;
        if ($status === 'Partial') {
            $settlementSignals['partial_cases']++;
        }
        if (count($discrepancyQueue) < 6) {
            $discrepancyQueue[] = $collection;
        }
    }
}

arsort($cashExposureByStaff);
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
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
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

.stat-card.pending {
    background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
}

.stat-card.collected {
    background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
}

.stat-card.submitted {
    background: linear-gradient(135deg, #43e97b 0%, #38f9d7 100%);
}

.stat-card.verified {
    background: linear-gradient(135deg, #fa709a 0%, #fee140 100%);
}

.stat-card h4 {
    margin: 0 0 10px0;
    font-size: 14px;
    opacity: 0.9;
}

.stat-card .value {
    font-size: 28px;
    font-weight: bold;
    margin-bottom: 5px;
}

.stat-card .count {
    font-size: 14px;
    opacity: 0.9;
}

.ops-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
    gap: 18px;
    margin: 10px 0 24px;
}

.ops-card {
    background: #f8f9fa;
    border: 1px solid #e9ecef;
    border-radius: 10px;
    padding: 18px;
}

.ops-card h3 {
    margin: 0 0 12px;
    color: #530862;
    font-size: 18px;
}

.ops-list {
    display: grid;
    gap: 10px;
}

.ops-item {
    background: #fff;
    border: 1px solid #ececec;
    border-left: 4px solid #530862;
    border-radius: 8px;
    padding: 12px 14px;
}

.ops-item strong {
    display: block;
    color: #333;
    margin-bottom: 4px;
}

.ops-item p {
    margin: 3px 0 0;
    font-size: 13px;
    color: #666;
    line-height: 1.45;
}

.signal-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(120px, 1fr));
    gap: 12px;
}

.signal-box {
    background: #fff;
    border: 1px solid #ececec;
    border-radius: 8px;
    padding: 14px;
}

.signal-box .count {
    font-size: 22px;
    font-weight: 700;
    color: #530862;
}

.signal-box .name {
    margin-top: 6px;
    font-size: 13px;
    color: #666;
}

@media (max-width: 980px) {
    .ops-grid {
        grid-template-columns: 1fr;
    }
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
.btn-danger { background: #dc3545; }
.btn-danger:hover { background: #c82333; }
.btn-warning { background: #ffc107; color: #000; }
.btn-warning:hover { background: #e0a800; }

table {
    width: 100%;
    border-collapse: collapse;
    margin: 20px 0;
    font-size: 14px;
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

.status-pending { background: #fff3cd; color: #856404; }
.status-collected { background: #cce5ff; color: #004085; }
.status-submitted { background: #d1ecf1; color: #0c5460; }
.status-verified { background: #d4edda; color: #155724; }
.status-partial { background: #f8d7da; color: #721c24; }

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
}

.modal-content {
    background-color: #fefefe;
    margin: 10% auto;
    padding: 30px;
    border-radius: 10px;
    width: 90%;
    max-width: 500px;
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
</style>

<div class="container">
    <h2>COD Reconciliation</h2>
    <p style="color: #666; margin-bottom: 20px;">Track rider cash, office handoffs, proof attachments, and settlement discrepancies across the COD pipeline.</p>

    <?php if(isset($_GET['msg'])): ?>
        <div class="alert alert-success">
            <?= htmlspecialchars($_GET['msg']) ?>
        </div>
    <?php endif; ?>
    <?php if(isset($_GET['error'])): ?>
        <div class="alert" style="background:#fee2e2;color:#991b1b;border:1px solid #fecaca;">
            <?= htmlspecialchars($_GET['error']) ?>
        </div>
    <?php endif; ?>

    <!-- SUMMARY STATISTICS -->
    <div class="stats-grid">
        <?php
        $totals = [
            'Pending' => ['count' => 0, 'amount' => 0],
            'Collected' => ['count' => 0, 'amount' => 0],
            'Submitted' => ['count' => 0, 'amount' => 0],
            'Verified' => ['count' => 0, 'amount' => 0],
            'Partial' => ['count' => 0, 'amount' => 0]
        ];
        
        foreach ($summary as $row) {
            $status = $row['collection_status'];
            if (isset($totals[$status])) {
                $totals[$status]['count'] = $row['count'];
                $totals[$status]['amount'] = $row['total_collected'] ?? $row['total_cod'];
            }
        }
        ?>
        
        <div class="stat-card pending">
            <h4>Pending Collection</h4>
            <div class="value">₹<?= number_format($totals['Pending']['amount'], 0) ?></div>
            <div class="count"><?= $totals['Pending']['count'] ?> orders</div>
        </div>
        
        <div class="stat-card collected">
            <h4>Collected (Not Submitted)</h4>
            <div class="value">₹<?= number_format($totals['Collected']['amount'], 0) ?></div>
            <div class="count"><?= $totals['Collected']['count'] ?> orders</div>
        </div>
        
        <div class="stat-card submitted">
            <h4>Submitted (Pending Verify)</h4>
            <div class="value">₹<?= number_format($totals['Submitted']['amount'], 0) ?></div>
            <div class="count"><?= $totals['Submitted']['count'] ?> orders</div>
        </div>
        
        <div class="stat-card verified">
            <h4>Verified & Settled</h4>
            <div class="value">₹<?= number_format($totals['Verified']['amount'], 0) ?></div>
            <div class="count"><?= $totals['Verified']['count'] ?> orders</div>
        </div>

        <div class="stat-card" style="background: linear-gradient(135deg, #f97316 0%, #fb7185 100%);">
            <h4>Partial / Disputed</h4>
            <div class="value">₹<?= number_format($totals['Partial']['amount'], 0) ?></div>
            <div class="count"><?= $totals['Partial']['count'] ?> orders</div>
        </div>
    </div>

    <div class="ops-grid">
        <div class="ops-card">
            <h3>Settlement Signals</h3>
            <div class="signal-grid">
                <div class="signal-box">
                    <div class="count">₹<?= number_format($settlementSignals['cash_with_rider'], 0) ?></div>
                    <div class="name">Cash still with riders</div>
                </div>
                <div class="signal-box">
                    <div class="count">₹<?= number_format($settlementSignals['awaiting_verify'], 0) ?></div>
                    <div class="name">Awaiting office verification</div>
                </div>
                <div class="signal-box">
                    <div class="count"><?= $settlementSignals['discrepancy_cases'] ?></div>
                    <div class="name">Mismatch or dispute cases</div>
                </div>
                <div class="signal-box">
                    <div class="count"><?= $settlementSignals['proof_attached'] ?></div>
                    <div class="name">Collections with payment proof</div>
                </div>
                <div class="signal-box">
                    <div class="count"><?= $settlementSignals['partial_cases'] ?></div>
                    <div class="name">Partial settlements</div>
                </div>
            </div>
        </div>

        <div class="ops-card">
            <h3>Rider Cash Exposure</h3>
            <?php if (!empty($cashExposureByStaff)): ?>
                <div class="ops-list">
                    <?php foreach (array_slice($cashExposureByStaff, 0, 6, true) as $staffName => $exposureAmount): ?>
                        <div class="ops-item">
                            <strong><?= htmlspecialchars($staffName) ?></strong>
                            <p>Outstanding COD in transit: ₹<?= number_format($exposureAmount, 2) ?></p>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="ops-item"><strong>No rider cash exposure</strong><p>All currently visible COD cash is either pending collection or already handed over.</p></div>
            <?php endif; ?>
        </div>

        <div class="ops-card">
            <h3>Office Handoff Queue</h3>
            <?php if (!empty($officeHandoffQueue)): ?>
                <div class="ops-list">
                    <?php foreach ($officeHandoffQueue as $handoff): ?>
                        <div class="ops-item">
                            <strong>Order #<?= (int) $handoff['order_number'] ?> | <?= htmlspecialchars($handoff['staff_name'] ?? 'Staff') ?></strong>
                            <p>Submitted to <?= htmlspecialchars($handoff['submitted_to'] ?? 'Office') ?> on <?= !empty($handoff['submitted_date']) ? date('d M Y, h:i A', strtotime($handoff['submitted_date'])) : 'pending timestamp' ?></p>
                            <p>Collected amount: ₹<?= number_format((float) ($handoff['collected_amount'] ?: $handoff['cod_amount']), 2) ?></p>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="ops-item"><strong>No office queue pending</strong><p>No submitted cash bags are waiting for verification right now.</p></div>
            <?php endif; ?>
        </div>

        <div class="ops-card">
            <h3>Discrepancy Desk</h3>
            <?php if (!empty($discrepancyQueue)): ?>
                <div class="ops-list">
                    <?php foreach ($discrepancyQueue as $issue): ?>
                        <div class="ops-item">
                            <strong>Order #<?= (int) $issue['order_number'] ?> | <?= htmlspecialchars($issue['collection_status']) ?></strong>
                            <p>Expected ₹<?= number_format((float) $issue['cod_amount'], 2) ?> | Collected ₹<?= number_format((float) $issue['collected_amount'], 2) ?></p>
                            <p><?= htmlspecialchars($issue['discrepancy_reason'] ?: $issue['notes'] ?: 'Review cash proof and rider notes before final settlement') ?></p>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="ops-item"><strong>No discrepancy cases</strong><p>The visible COD records are currently aligned with expected collection values.</p></div>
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
                    <option value="Pending" <?= ($_GET['status'] ?? '') == 'Pending' ? 'selected' : '' ?>>Pending</option>
                    <option value="Collected" <?= ($_GET['status'] ?? '') == 'Collected' ? 'selected' : '' ?>>Collected</option>
                    <option value="Submitted" <?= ($_GET['status'] ?? '') == 'Submitted' ? 'selected' : '' ?>>Submitted</option>
                    <option value="Verified" <?= ($_GET['status'] ?? '') == 'Verified' ? 'selected' : '' ?>>Verified</option>
                    <option value="Partial" <?= ($_GET['status'] ?? '') == 'Partial' ? 'selected' : '' ?>>Partial</option>
                </select>
            </div>

            <div class="filter-group">
                <label>Date</label>
                <input type="date" name="date" value="<?= htmlspecialchars($_GET['date'] ?? '') ?>">
            </div>

            <div class="filter-group">
                <label>Search</label>
                <input type="text" name="search" value="<?= htmlspecialchars($_GET['search'] ?? '') ?>" placeholder="Order, customer, rider...">
            </div>

            <div class="filter-group">
                <label>&nbsp;</label>
                <button type="submit" class="btn">Filter</button>
                <a href="cod_collections.php" class="btn btn-success">Reset</a>
            </div>
        </form>
    </div>

    <!-- BULK ACTIONS -->
    <?php if(!empty($collections)): ?>
    <form method="post" id="bulkForm">
        <div style="margin-bottom: 15px;">
            <button type="button" onclick="submitSelected()" class="btn btn-success">Submit Selected to Office</button>
        </div>

        <table>
            <thead>
                <tr>
                    <th><input type="checkbox" onclick="toggleAll(this)"></th>
                    <th>Order ID</th>
                    <th>Staff</th>
                    <th>Customer</th>
                    <th>COD Amount</th>
                    <th>Collected</th>
                    <th>Status</th>
                    <th>Dates</th>
                    <th>Discrepancy</th>
                    <th>Proof / Notes</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($collections as $c): ?>
                    <tr>
                        <td>
                            <?php if ($c['collection_status'] == 'Collected'): ?>
                                <input type="checkbox" name="selected[]" value="<?= $c['id'] ?>" class="collection-checkbox">
                            <?php endif; ?>
                        </td>
                        <td><strong>#<?= $c['order_number'] ?></strong></td>
                        <td>
                            <?= htmlspecialchars($c['staff_name']) ?><br>
                            <small style="color: #999;"><?= $c['staff_code'] ?></small>
                        </td>
                        <td><?= htmlspecialchars($c['customer_name'] ?? '-') ?></td>
                        <td><strong>₹<?= number_format($c['cod_amount'], 2) ?></strong></td>
                        <td>₹<?= number_format($c['collected_amount'], 2) ?></td>
                        <td>
                            <span class="status-badge status-<?= strtolower($c['collection_status']) ?>">
                                <?= $c['collection_status'] ?>
                            </span>
                        </td>
                        <td style="font-size: 12px;">
                            <?php if ($c['collected_date']): ?>
                                Collected: <?= date('d M, H:i', strtotime($c['collected_date'])) ?><br>
                            <?php endif; ?>
                            <?php if ($c['submitted_date']): ?>
                                Submitted: <?= date('d M, H:i', strtotime($c['submitted_date'])) ?> to <?= htmlspecialchars($c['submitted_to'] ?? 'Office') ?><br>
                            <?php endif; ?>
                            <?php if ($c['verification_date']): ?>
                                Verified: <?= date('d M, H:i', strtotime($c['verification_date'])) ?>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($c['discrepancy_amount'] != 0): ?>
                                <span style="color: red; font-weight: 600;">₹<?= number_format($c['discrepancy_amount'], 2) ?></span><br>
                                <small><?= htmlspecialchars($c['discrepancy_reason'] ?? '') ?></small>
                            <?php else: ?>
                                <span style="color: green;">✓ OK</span>
                            <?php endif; ?>
                        </td>
                        <td style="font-size: 12px;">
                            <?php if (!empty($c['payment_proof'])): ?>
                                <a href="../<?= htmlspecialchars($c['payment_proof']) ?>" target="_blank" class="btn" style="background:#6f42c1; margin-bottom:6px;">Proof</a><br>
                            <?php endif; ?>
                            <?= $c['notes'] ? htmlspecialchars($c['notes']) : '<span style="color:#999;">No notes</span>' ?>
                        </td>
                        <td style="white-space: nowrap;">
                            <?php if ($c['collection_status'] == 'Pending'): ?>
                                <button type="button" class="btn btn-success" onclick="markCollected(<?= $c['id'] ?>, <?= $c['cod_amount'] ?>)">Collect</button>
                            <?php elseif ($c['collection_status'] == 'Submitted'): ?>
                                <button type="button" class="btn btn-warning" onclick="verifyCOD(<?= $c['id'] ?>, <?= (float) $c['collected_amount'] ?>, <?= (float) $c['cod_amount'] ?>)">Verify</button>
                            <?php elseif ($c['collection_status'] == 'Verified'): ?>
                                <span style="color: green; font-weight: 600;">Settled</span>
                            <?php elseif ($c['collection_status'] == 'Partial'): ?>
                                <span style="color: #b45309; font-weight: 600;">Discrepancy Locked</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </form>
    <?php else: ?>
        <div style="text-align: center; padding: 40px; color: #999;">
            <div style="font-size: 48px;">💰</div>
            <div style="margin-top: 15px;">No COD collections found</div>
        </div>
    <?php endif; ?>
</div>

<!-- MODAL: Mark as Collected -->
<div id="collectModal" class="modal">
    <div class="modal-content">
        <span class="close" onclick="closeModal('collectModal')">&times;</span>
        <h3>Mark COD as Collected</h3>
        <form method="post" enctype="multipart/form-data">
            <input type="hidden" name="id" id="collect_id">
            <div class="form-group">
                <label>Collected Amount (₹) *</label>
                <input type="number" name="collected_amount" id="collect_amount" step="0.01" required>
            </div>
            <div class="form-group">
                <label>Payment Proof</label>
                <input type="file" name="payment_proof" accept="image/*,.pdf">
                <small style="color:#666;">Upload cash handover slip, receipt image, or sealed bag proof.</small>
            </div>
            <div class="form-group">
                <label>Collector Notes</label>
                <textarea name="notes" placeholder="Cash denomination, sealed bag number, shortage note, or office handoff remarks"></textarea>
            </div>
            <button type="submit" name="mark_collected" class="btn btn-success">Mark as Collected</button>
            <button type="button" class="btn" onclick="closeModal('collectModal')">Cancel</button>
        </form>
    </div>
</div>

<!-- MODAL: Submit to Office -->
<div id="submitModal" class="modal">
    <div class="modal-content">
        <span class="close" onclick="closeModal('submitModal')">&times;</span>
        <h3>Submit COD to Office</h3>
        <form method="post">
            <div id="selectedCollections"></div>
            <div class="form-group">
                <label>Submitted To (Name) *</label>
                <input type="text" name="submitted_to" required placeholder="Admin name or office">
            </div>
            <button type="submit" name="submit_cod" class="btn btn-success">Submit to Office</button>
            <button type="button" class="btn" onclick="closeModal('submitModal')">Cancel</button>
        </form>
    </div>
</div>

<!-- MODAL: Verify COD -->
<div id="verifyModal" class="modal">
    <div class="modal-content">
        <span class="close" onclick="closeModal('verifyModal')">&times;</span>
        <h3>Verify COD Collection</h3>
        <form method="post">
            <input type="hidden" name="id" id="verify_id">
            <div class="form-group">
                <label>Expected Amount: <span id="verify_expected">₹0</span></label>
            </div>
            <div class="form-group">
                <label>Collected Amount: <span id="verify_collected">₹0</span></label>
            </div>
            <div class="form-group">
                <label>Discrepancy Amount (if any)</label>
                <input type="number" name="discrepancy_amount" step="0.01" value="0" placeholder="0.00">
                <small>Enter positive for excess, negative for shortage</small>
            </div>
            <div class="form-group">
                <label>Discrepancy Reason</label>
                <textarea name="discrepancy_reason" placeholder="Explain any discrepancy"></textarea>
            </div>
            <button type="submit" name="verify_cod" class="btn btn-success">Verify And Settle</button>
            <button type="button" class="btn" onclick="closeModal('verifyModal')">Cancel</button>
        </form>
    </div>
</div>

<script>
function toggleAll(source) {
    const checkboxes = document.querySelectorAll('.collection-checkbox');
    checkboxes.forEach(cb => cb.checked = source.checked);
}

function markCollected(id, amount) {
    document.getElementById('collect_id').value = id;
    document.getElementById('collect_amount').value = amount;
    document.getElementById('collectModal').style.display = 'block';
}

function submitSelected() {
    const checked = document.querySelectorAll('.collection-checkbox:checked');
    if (checked.length === 0) {
        alert('Please select at least one collection to submit');
        return;
    }
    
    let html = '<input type="hidden" name="collection_ids[]" value="' + checked[0].value + '">';
    for (let i = 1; i < checked.length; i++) {
        html += '<input type="hidden" name="collection_ids[]" value="' + checked[i].value + '">';
    }
    html += '<p>Submitting <strong>' + checked.length + ' collections</strong> to office</p>';
    
    document.getElementById('selectedCollections').innerHTML = html;
    document.getElementById('submitModal').style.display = 'block';
}

function verifyCOD(id, collectedAmount, expectedAmount) {
    document.getElementById('verify_id').value = id;
    document.getElementById('verify_expected').textContent = '₹' + expectedAmount.toFixed(2);
    document.getElementById('verify_collected').textContent = '₹' + collectedAmount.toFixed(2);
    document.getElementById('verifyModal').style.display = 'block';
}

function closeModal(modalId) {
    document.getElementById(modalId).style.display = 'none';
}

// Close modal when clicking outside
window.onclick = function(event) {
    const modals = ['collectModal', 'submitModal', 'verifyModal'];
    modals.forEach(modalId => {
        const modal = document.getElementById(modalId);
        if (event.target == modal) {
            modal.style.display = 'none';
        }
    });
}
</script>

<?php require_once __DIR__ . '/../location/footer.php'; ?>
