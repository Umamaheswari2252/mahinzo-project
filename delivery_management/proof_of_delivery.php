<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/delivery_workflow.php';

mhnz_reconcile_delivery_assignments($pdo);
mhnz_reconcile_cod_collections($pdo);

/* =====================================================
   1) UPLOAD PROOF OF DELIVERY
===================================================== */
if (isset($_POST['upload_proof'])) {
    $result = mhnz_save_delivery_proof($pdo, $_POST, $_FILES, 'Delivery Staff');
    header('Location: proof_of_delivery.php?' . ($result['success'] ? 'msg=' : 'error=') . urlencode($result['message']));
    exit;
}

/* =====================================================
   2) DELETE PROOF
===================================================== */
if (isset($_GET['delete'])) {
    $stmt = $pdo->prepare("SELECT delivery_photo, signature_image FROM delivery_proof WHERE id=?");
    $stmt->execute([$_GET['delete']]);
    $proof = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($proof) {
        // Delete files
        if ($proof['delivery_photo'] && file_exists(__DIR__ . '/../' . $proof['delivery_photo'])) {
            unlink(__DIR__ . '/../' . $proof['delivery_photo']);
        }
        if ($proof['signature_image'] && file_exists(__DIR__ . '/../' . $proof['signature_image'])) {
            unlink(__DIR__ . '/../' . $proof['signature_image']);
        }

        // Delete record
        $pdo->prepare("DELETE FROM delivery_proof WHERE id=?")->execute([$_GET['delete']]);
        header('Location: proof_of_delivery.php?msg=Proof deleted');
        exit;
    }
}

require_once __DIR__ . '/../location/header.php';

/* =====================================================
   FETCH PROOFS WITH FILTERS
===================================================== */
$where = [];
$params = [];

if (!empty($_GET['staff_id'])) {
    $where[] = "dp.staff_id = ?";
    $params[] = $_GET['staff_id'];
}

if (!empty($_GET['date'])) {
    $where[] = "DATE(dp.delivered_at) = ?";
    $params[] = $_GET['date'];
}

if (!empty($_GET['search'])) {
    $where[] = "(o.id LIKE ? OR dp.receiver_name LIKE ? OR dp.receiver_phone LIKE ?)";
    $search = '%' . $_GET['search'] . '%';
    $params[] = $search;
    $params[] = $search;
    $params[] = $search;
}

$sql = "
    SELECT dp.*, ds.full_name as staff_name, ds.staff_id as staff_code, 
           o.customer_name, o.address, o.total_amount, o.payment_method
    FROM delivery_proof dp
    JOIN delivery_staff ds ON dp.staff_id = ds.id
    LEFT JOIN orders o ON dp.order_id = o.id
";

if (!empty($where)) {
    $sql .= " WHERE " . implode(' AND ', $where);
}

$sql .= " ORDER BY dp.delivered_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$proofs = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =====================================================
   FETCH ALL STAFF FOR FILTER
===================================================== */
$staff = $pdo->query("SELECT id, full_name, staff_id FROM delivery_staff WHERE status IN ('Active', 'On Delivery') ORDER BY full_name")->fetchAll(PDO::FETCH_ASSOC);

/* =====================================================
   TODAY'S STATISTICS
===================================================== */
$todayStats = $pdo->query("
    SELECT COUNT(*) as total_proofs, 
           COUNT(DISTINCT staff_id) as active_staff,
           COUNT(CASE WHEN delivery_photo IS NOT NULL THEN 1 END) as with_photo,
           COUNT(CASE WHEN signature_image IS NOT NULL THEN 1 END) as with_signature
    FROM delivery_proof 
    WHERE DATE(delivered_at) = CURDATE()
")->fetch(PDO::FETCH_ASSOC);

$proofSignals = [
    'otp_verified' => 0,
    'geo_tagged' => 0,
    'third_party' => 0,
    'complete_evidence' => 0,
    'review_required' => 0,
];
$proofReviewQueue = [];
$handoverMix = [];
$staffEvidence = [];

foreach ($proofs as $proof) {
    $hasPhoto = !empty($proof['delivery_photo']);
    $hasSignature = !empty($proof['signature_image']);
    $hasGeo = !empty($proof['latitude']) && !empty($proof['longitude']);
    $otpVerified = strtolower(trim((string) ($proof['otp_verified'] ?? 'No'))) === 'yes';
    $receiverRelation = trim((string) ($proof['relation_to_customer'] ?? 'Self'));
    $relationKey = $receiverRelation !== '' ? $receiverRelation : 'Self';
    $isThirdParty = strcasecmp($relationKey, 'Self') !== 0;
    $completeEvidence = $hasPhoto && ($hasSignature || $otpVerified);
    $needsReview = !$hasPhoto || !$hasGeo || ($isThirdParty && empty($proof['receiver_phone'])) || (!$otpVerified && !$hasSignature);

    if ($otpVerified) {
        $proofSignals['otp_verified']++;
    }
    if ($hasGeo) {
        $proofSignals['geo_tagged']++;
    }
    if ($isThirdParty) {
        $proofSignals['third_party']++;
    }
    if ($completeEvidence) {
        $proofSignals['complete_evidence']++;
    }
    if ($needsReview) {
        $proofSignals['review_required']++;
        if (count($proofReviewQueue) < 6) {
            $proofReviewQueue[] = $proof;
        }
    }

    $handoverMix[$relationKey] = ($handoverMix[$relationKey] ?? 0) + 1;

    $staffKey = trim((string) ($proof['staff_name'] ?? 'Delivery Staff'));
    if (!isset($staffEvidence[$staffKey])) {
        $staffEvidence[$staffKey] = ['count' => 0, 'complete' => 0];
    }
    $staffEvidence[$staffKey]['count']++;
    if ($completeEvidence) {
        $staffEvidence[$staffKey]['complete']++;
    }
}

arsort($handoverMix);
uasort($staffEvidence, static function (array $left, array $right): int {
    return $right['count'] <=> $left['count'];
});
$staffEvidence = array_slice($staffEvidence, 0, 5, true);

$proofBacklog = [];
try {
    $backlogStmt = $pdo->query("
        SELECT
            o.id,
            o.customer_name,
            o.customer_phone,
            o.address,
            o.payment_method,
            o.delivery_staff_name,
            o.delivered_at
        FROM orders o
        LEFT JOIN delivery_proof dp ON dp.order_id = o.id
        WHERE dp.id IS NULL
          AND (
              LOWER(COALESCE(o.order_status, '')) = 'delivered'
              OR o.delivery_status = 'Delivered'
          )
        ORDER BY COALESCE(o.delivered_at, o.updated_at, o.created_at) DESC
        LIMIT 8
    ");
    $proofBacklog = $backlogStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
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

.stat-card .value {
    font-size: 32px;
    font-weight: bold;
    margin-bottom: 5px;
}

.stat-card .label {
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
    border: 1px solid #e7dff1;
    border-radius: 12px;
    padding: 18px;
    background: #fcfbff;
}

.ops-card h3 {
    margin: 0 0 14px;
    color: #530862;
    font-size: 18px;
}

.signal-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(120px, 1fr));
    gap: 12px;
}

.signal-box {
    background: #f4ebff;
    border-radius: 10px;
    padding: 14px;
}

.signal-box .count {
    font-size: 22px;
    font-weight: 700;
    color: #3b0a45;
}

.signal-box .name {
    margin-top: 6px;
    color: #5f5f5f;
    font-size: 13px;
}

.ops-list {
    display: grid;
    gap: 12px;
}

.ops-item {
    border: 1px solid #ece4f4;
    border-radius: 10px;
    padding: 12px 14px;
    background: #fff;
}

.ops-item strong {
    display: block;
    margin-bottom: 4px;
    color: #2f2436;
}

.ops-item p {
    margin: 4px 0 0;
    color: #666;
    font-size: 13px;
    line-height: 1.45;
}

.mini-list {
    display: grid;
    gap: 10px;
}

.mini-row {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    font-size: 13px;
    padding-bottom: 8px;
    border-bottom: 1px dashed #e4d9ef;
}

.mini-row:last-child {
    border-bottom: none;
    padding-bottom: 0;
}

.mini-row strong {
    color: #2f2436;
}

.tag {
    display: inline-flex;
    align-items: center;
    padding: 4px 9px;
    border-radius: 999px;
    font-size: 11px;
    font-weight: 700;
    background: #efe5fb;
    color: #530862;
}

.proof-flag {
    display: inline-flex;
    align-items: center;
    margin-top: 8px;
    padding: 4px 10px;
    border-radius: 999px;
    font-size: 11px;
    font-weight: 700;
}

.proof-flag.ok {
    background: #d4edda;
    color: #155724;
}

.proof-flag.review {
    background: #fff3cd;
    color: #856404;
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
.btn-view { background: #17a2b8; }
.btn-view:hover { background: #138496; }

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

.proof-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
    gap: 20px;
    margin-top: 20px;
}

.proof-card {
    border: 1px solid #ddd;
    border-radius: 10px;
    overflow: hidden;
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
    transition: transform 0.2s;
}

.proof-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
}

.proof-header {
    background: #530862;
    color: white;
    padding: 12px 15px;
}

.proof-header h4 {
    margin: 0 0 5px 0;
    font-size: 16px;
}

.proof-header .meta {
    font-size: 12px;
    opacity: 0.9;
}

.proof-images {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 10px;
    padding: 15px;
    background: #f9f9f9;
}

.proof-image {
    position: relative;
    aspect-ratio: 4/3;
    background: #e0e0e0;
    border-radius: 6px;
    overflow: hidden;
}

.proof-image img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    cursor: pointer;
}

.proof-image .label {
    position: absolute;
    top: 5px;
    left: 5px;
    background: rgba(0,0,0,0.7);
    color: white;
    padding: 3px 8px;
    border-radius: 4px;
    font-size: 11px;
}

.proof-image .no-image {
    display: flex;
    align-items: center;
    justify-content: center;
    height: 100%;
    color: #999;
    font-size: 12px;
}

.proof-details {
    padding: 15px;
}

.proof-details .row {
    display: flex;
    justify-content: space-between;
    margin-bottom: 8px;
    font-size: 13px;
}

.proof-details .row .label {
    color: #666;
    font-weight: 600;
}

.proof-details .row .value {
    color: #333;
    text-align: right;
}

.proof-actions {
    padding: 10px 15px;
    border-top: 1px solid #eee;
    display: flex;
    gap: 10px;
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

.modal-content img {
    max-width: 100%;
    border-radius: 8px;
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
    <h2>Proof of Delivery</h2>
    <p style="color: #666; margin-bottom: 20px;">Audit delivery evidence, close proof gaps, and review high-risk handovers before settlement closes.</p>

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
        <div class="stat-card" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);">
            <div class="value"><?= $todayStats['total_proofs'] ?></div>
            <div class="label">Today's Deliveries</div>
        </div>
        <div class="stat-card" style="background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);">
            <div class="value"><?= $todayStats['active_staff'] ?></div>
            <div class="label">Active Delivery Staff</div>
        </div>
        <div class="stat-card" style="background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);">
            <div class="value"><?= number_format(($todayStats['with_photo'] / max($todayStats['total_proofs'], 1)) * 100, 0) ?>%</div>
            <div class="label">With Photos</div>
        </div>
        <div class="stat-card" style="background: linear-gradient(135deg, #43e97b 0%, #38f9d7 100%);">
            <div class="value"><?= number_format(($todayStats['with_signature'] / max($todayStats['total_proofs'], 1)) * 100, 0) ?>%</div>
            <div class="label">With Signatures</div>
        </div>
    </div>

    <div class="ops-grid">
        <div class="ops-card">
            <h3>Compliance Signals</h3>
            <div class="signal-grid">
                <div class="signal-box">
                    <div class="count"><?= $proofSignals['otp_verified'] ?></div>
                    <div class="name">OTP-verified proofs</div>
                </div>
                <div class="signal-box">
                    <div class="count"><?= $proofSignals['geo_tagged'] ?></div>
                    <div class="name">Geo-tagged drops</div>
                </div>
                <div class="signal-box">
                    <div class="count"><?= $proofSignals['third_party'] ?></div>
                    <div class="name">Third-party handovers</div>
                </div>
                <div class="signal-box">
                    <div class="count"><?= $proofSignals['complete_evidence'] ?></div>
                    <div class="name">Complete evidence packs</div>
                </div>
                <div class="signal-box">
                    <div class="count"><?= $proofSignals['review_required'] ?></div>
                    <div class="name">Manual review required</div>
                </div>
            </div>
        </div>

        <div class="ops-card">
            <h3>Proof Review Queue</h3>
            <?php if (!empty($proofReviewQueue)): ?>
                <div class="ops-list">
                    <?php foreach ($proofReviewQueue as $reviewProof): ?>
                        <div class="ops-item">
                            <strong>Order #<?= (int) $reviewProof['order_id'] ?> | <?= htmlspecialchars($reviewProof['staff_name'] ?? 'Delivery Staff') ?></strong>
                            <p><?= htmlspecialchars($reviewProof['customer_name'] ?? 'Customer') ?> | <?= htmlspecialchars($reviewProof['relation_to_customer'] ?: 'Self') ?></p>
                            <p>
                                <?= empty($reviewProof['delivery_photo']) ? 'Missing photo' : 'Photo captured' ?> |
                                <?= empty($reviewProof['signature_image']) ? 'Signature or OTP weak' : 'Signature captured' ?> |
                                <?= (empty($reviewProof['latitude']) || empty($reviewProof['longitude'])) ? 'Geo-tag missing' : 'Geo-tag OK' ?>
                            </p>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="ops-item">
                    <strong>No proofs waiting for review</strong>
                    <p>The current proof set is well-covered with receiver and location evidence.</p>
                </div>
            <?php endif; ?>
        </div>

        <div class="ops-card">
            <h3>Delivered Orders Missing POD</h3>
            <?php if (!empty($proofBacklog)): ?>
                <div class="ops-list">
                    <?php foreach ($proofBacklog as $backlogOrder): ?>
                        <div class="ops-item">
                            <strong>Order #<?= (int) $backlogOrder['id'] ?> | <?= htmlspecialchars($backlogOrder['delivery_staff_name'] ?: 'Unassigned staff') ?></strong>
                            <p><?= htmlspecialchars($backlogOrder['customer_name'] ?? 'Customer') ?> | <?= htmlspecialchars($backlogOrder['payment_method'] ?? 'COD') ?></p>
                            <p><?= htmlspecialchars($backlogOrder['address'] ?? 'Address unavailable') ?></p>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="ops-item">
                    <strong>No backlog pending</strong>
                    <p>Every delivered order currently has a proof record attached.</p>
                </div>
            <?php endif; ?>
        </div>

        <div class="ops-card">
            <h3>Receiver Mix And Staff Coverage</h3>
            <div class="mini-list" style="margin-bottom: 16px;">
                <?php if (!empty($handoverMix)): ?>
                    <?php foreach (array_slice($handoverMix, 0, 4, true) as $relation => $count): ?>
                        <div class="mini-row">
                            <strong><?= htmlspecialchars($relation) ?></strong>
                            <span class="tag"><?= (int) $count ?> proofs</span>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="mini-row">
                        <strong>No receiver trend yet</strong>
                        <span class="tag">0 proofs</span>
                    </div>
                <?php endif; ?>
            </div>

            <div class="mini-list">
                <?php if (!empty($staffEvidence)): ?>
                    <?php foreach ($staffEvidence as $staffName => $staffStats): ?>
                        <div class="mini-row">
                            <strong><?= htmlspecialchars($staffName) ?></strong>
                            <span class="tag"><?= (int) $staffStats['complete'] ?>/<?= (int) $staffStats['count'] ?> complete</span>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="mini-row">
                        <strong>No staff evidence trend yet</strong>
                        <span class="tag">Awaiting proofs</span>
                    </div>
                <?php endif; ?>
            </div>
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
                <label>Date</label>
                <input type="date" name="date" value="<?= htmlspecialchars($_GET['date'] ?? '') ?>">
            </div>

            <div class="filter-group">
                <label>Search</label>
                <input type="text" name="search" value="<?= htmlspecialchars($_GET['search'] ?? '') ?>" placeholder="Order ID, receiver...">
            </div>

            <div class="filter-group">
                <label>&nbsp;</label>
                <button type="submit" class="btn">Filter</button>
                <a href="proof_of_delivery.php" class="btn btn-success">Reset</a>
                <button type="button" class="btn btn-success" onclick="document.getElementById('uploadModal').style.display='block'">+ Upload Proof</button>
            </div>
        </form>
    </div>

    <!-- PROOFS GRID -->
    <?php if (!empty($proofs)): ?>
        <div class="proof-grid">
            <?php foreach ($proofs as $p): ?>
                <?php
                $hasPhoto = !empty($p['delivery_photo']);
                $hasSignature = !empty($p['signature_image']);
                $otpVerified = strtolower(trim((string) ($p['otp_verified'] ?? 'No'))) === 'yes';
                $hasGeo = !empty($p['latitude']) && !empty($p['longitude']);
                $isThirdParty = strcasecmp(trim((string) ($p['relation_to_customer'] ?? 'Self')), 'Self') !== 0;
                $needsReview = !$hasPhoto || !$hasGeo || ($isThirdParty && empty($p['receiver_phone'])) || (!$otpVerified && !$hasSignature);
                ?>
                <div class="proof-card">
                    <div class="proof-header">
                        <h4>Order #<?= $p['order_id'] ?></h4>
                        <div class="meta">
                            <?= htmlspecialchars($p['staff_name']) ?> |
                            <?= date('d M Y, h:i A', strtotime($p['delivered_at'])) ?>
                        </div>
                        <span class="proof-flag <?= $needsReview ? 'review' : 'ok' ?>">
                            <?= $needsReview ? 'Review Required' : 'Evidence Complete' ?>
                        </span>
                    </div>

                    <div class="proof-images">
                        <div class="proof-image">
                            <div class="label">Photo</div>
                            <?php if ($hasPhoto): ?>
                                <img src="../<?= htmlspecialchars($p['delivery_photo']) ?>" 
                                     onclick="showImage('../<?= htmlspecialchars($p['delivery_photo']) ?>', 'Delivery Photo')"
                                     alt="Delivery Photo">
                            <?php else: ?>
                                <div class="no-image">No photo uploaded</div>
                            <?php endif; ?>
                        </div>

                        <div class="proof-image">
                            <div class="label">Signature</div>
                            <?php if ($hasSignature): ?>
                                <img src="../<?= htmlspecialchars($p['signature_image']) ?>" 
                                     onclick="showImage('../<?= htmlspecialchars($p['signature_image']) ?>', 'Signature')"
                                     alt="Signature">
                            <?php else: ?>
                                <div class="no-image">No signature</div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="proof-details">
                        <div class="row">
                            <span class="label">Receiver:</span>
                            <span class="value"><?= htmlspecialchars($p['receiver_name'] ?: '-') ?></span>
                        </div>
                        <div class="row">
                            <span class="label">Phone:</span>
                            <span class="value"><?= htmlspecialchars($p['receiver_phone'] ?: '-') ?></span>
                        </div>
                        <div class="row">
                            <span class="label">Relation:</span>
                            <span class="value"><?= htmlspecialchars($p['relation_to_customer'] ?: 'Self') ?></span>
                        </div>
                        <div class="row">
                            <span class="label">Customer:</span>
                            <span class="value"><?= htmlspecialchars($p['customer_name'] ?? '-') ?></span>
                        </div>
                        <div class="row">
                            <span class="label">Payment:</span>
                            <span class="value"><?= htmlspecialchars($p['payment_method'] ?: 'COD') ?></span>
                        </div>
                        <div class="row">
                            <span class="label">OTP Verified:</span>
                            <span class="value"><?= htmlspecialchars($p['otp_verified'] ?? 'No') ?></span>
                        </div>
                        <?php if ($p['delivery_notes']): ?>
                            <div class="row">
                                <span class="label">Notes:</span>
                                <span class="value"><?= htmlspecialchars($p['delivery_notes']) ?></span>
                            </div>
                        <?php endif; ?>
                        <?php if ($p['latitude'] && $p['longitude']): ?>
                            <div class="row">
                                <span class="label">Location:</span>
                                <span class="value">
                                    <a href="https://www.google.com/maps?q=<?= $p['latitude'] ?>,<?= $p['longitude'] ?>" 
                                       target="_blank" style="color: #17a2b8;">View Map</a>
                                </span>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="proof-actions">
                        <?php if ($hasPhoto): ?>
                            <button class="btn btn-view" onclick="showImage('../<?= htmlspecialchars($p['delivery_photo']) ?>', 'Delivery Photo')">Preview Photo</button>
                        <?php endif; ?>
                        <?php if ($hasSignature): ?>
                            <button class="btn" style="background:#6f42c1;" onclick="showImage('../<?= htmlspecialchars($p['signature_image']) ?>', 'Signature')">Preview Signature</button>
                        <?php endif; ?>
                        <?php if ($hasGeo): ?>
                            <a href="https://www.google.com/maps?q=<?= $p['latitude'] ?>,<?= $p['longitude'] ?>" target="_blank" class="btn" style="background:#0d6efd;">Map</a>
                        <?php endif; ?>
                        <a href="?delete=<?= $p['id'] ?>" 
                           onclick="return confirm('Delete this proof? This cannot be undone!')" 
                           class="btn btn-danger">Delete</a>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div style="text-align: center; padding: 60px; color: #999;">
            <div style="font-size: 18px; font-weight: 600;">No proof of delivery records found</div>
            <button class="btn btn-success" style="margin-top: 20px;" onclick="document.getElementById('uploadModal').style.display='block'">
                + Upload First Proof
            </button>
        </div>
    <?php endif; ?>
</div>

<!-- MODAL: Upload Proof -->
<div id="uploadModal" class="modal">
    <div class="modal-content">
        <span class="close" onclick="closeModal('uploadModal')">&times;</span>
        <h3>Upload Proof of Delivery</h3>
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
                <label>Delivery Photo</label>
                <input type="file" name="delivery_photo" accept="image/*">
                <small style="color: #666;">Photo of delivered package</small>
            </div>

            <div class="form-group">
                <label>Customer Signature</label>
                <input type="file" name="signature_image" accept="image/*">
                <small style="color: #666;">Customer signature or digital sign</small>
            </div>

            <div class="form-group">
                <label>Receiver Name</label>
                <input type="text" name="receiver_name" placeholder="Who received the order">
            </div>

            <div class="form-group">
                <label>Receiver Phone</label>
                <input type="tel" name="receiver_phone" placeholder="Receiver contact number">
            </div>

            <div class="form-group">
                <label>Receiver Relation</label>
                <select name="receiver_relation">
                    <option value="Self">Self (Customer)</option>
                    <option value="Family Member">Family Member</option>
                    <option value="Friend">Friend</option>
                    <option value="Neighbor">Neighbor</option>
                    <option value="Security Guard">Security Guard</option>
                    <option value="Other">Other</option>
                </select>
            </div>

            <div class="form-group">
                <label>Delivery Notes</label>
                <textarea name="delivery_notes" placeholder="Any additional notes"></textarea>
            </div>

            <div class="form-group">
                <label>Delivery OTP</label>
                <input type="text" name="delivery_otp" maxlength="6" placeholder="Optional OTP">
                <label style="margin-top: 8px; font-weight: 500;">
                    <input type="checkbox" name="otp_verified" value="1">
                    OTP was verified at doorstep
                </label>
            </div>

            <div class="form-group">
                <label>Location (Auto-fill if GPS enabled)</label>
                <input type="text" name="location_lat" placeholder="Latitude" id="lat">
                <input type="text" name="location_lng" placeholder="Longitude" id="lng" style="margin-top: 5px;">
                <button type="button" class="btn" onclick="getLocation()" style="margin-top: 5px;">Get Current Location</button>
            </div>

            <button type="submit" name="upload_proof" class="btn btn-success">Upload Proof</button>
            <button type="button" class="btn" onclick="closeModal('uploadModal')">Cancel</button>
        </form>
    </div>
</div>

<!-- MODAL: Image Viewer -->
<div id="imageModal" class="modal">
    <div class="modal-content">
        <span class="close" onclick="closeModal('imageModal')">&times;</span>
        <h3 id="imageTitle">Image</h3>
        <img id="modalImage" src="" style="width: 100%;">
    </div>
</div>

<script>
function showImage(src, title) {
    document.getElementById('modalImage').src = src;
    document.getElementById('imageTitle').textContent = title;
    document.getElementById('imageModal').style.display = 'block';
}

function closeModal(modalId) {
    document.getElementById(modalId).style.display = 'none';
}

function getLocation() {
    if (navigator.geolocation) {
        navigator.geolocation.getCurrentPosition(function(position) {
            document.getElementById('lat').value = position.coords.latitude.toFixed(6);
            document.getElementById('lng').value = position.coords.longitude.toFixed(6);
            alert('Location captured successfully!');
        }, function() {
            alert('Unable to retrieve location. Please enter manually.');
        });
    } else {
        alert('Geolocation is not supported by this browser.');
    }
}

// Close modal when clicking outside
window.onclick = function(event) {
    const modals = ['uploadModal', 'imageModal'];
    modals.forEach(modalId => {
        const modal = document.getElementById(modalId);
        if (event.target == modal) {
            modal.style.display = 'none';
        }
    });
}
</script>

<?php require_once __DIR__ . '/../location/footer.php'; ?>
