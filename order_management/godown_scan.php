<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/delivery_workflow.php';

$status = trim((string) ($_GET['status'] ?? ''));
$message = trim((string) ($_GET['message'] ?? ''));
$orderId = (int) ($_GET['order_id'] ?? 0);
$page_title = 'Godown Bill Scan';

$lastScannedOrder = null;
$recentScans = [];

if ($orderId > 0) {
    try {
        $stmt = $pdo->prepare(
            "SELECT id, order_number, customer_name, order_status, delivery_status, shipped_at, updated_at, created_at
             FROM orders
             WHERE id = ?
             LIMIT 1"
        );
        $stmt->execute([$orderId]);
        $lastScannedOrder = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (Throwable $e) {
        $lastScannedOrder = null;
    }
}

try {
    $hasAuditLog = (bool) $pdo->query("SHOW TABLES LIKE 'audit_log'")->fetchColumn();

    if ($hasAuditLog) {
        $scanStmt = $pdo->query(
            "SELECT
                al.record_id AS order_id,
                al.details,
                al.created_at AS scanned_at,
                o.order_number,
                o.customer_name,
                o.order_status,
                o.delivery_status,
                o.shipped_at,
                o.created_at
             FROM audit_log al
             LEFT JOIN orders o
               ON o.id = al.record_id
             WHERE al.entity = 'order'
               AND al.action = 'godown_bill_scanned'
             ORDER BY al.created_at DESC
             LIMIT 15"
        );

        foreach ($scanStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $details = json_decode((string) ($row['details'] ?? ''), true);
            $rawOrderStatus = mhnz_normalize_order_status($row['order_status'] ?? 'pending');
            $visibleStatus = in_array($rawOrderStatus, ['packed', 'shipped', 'out_for_delivery'], true)
                ? 'Shipped'
                : mhnz_format_order_stage_label(mhnz_get_tracking_stage($row));

            $recentScans[] = [
                'order_id' => (int) ($row['order_id'] ?? 0),
                'order_number' => mhnz_resolve_order_number(
                    (int) ($row['order_id'] ?? 0),
                    $row['created_at'] ?? null,
                    $row['order_number'] ?? null
                ),
                'customer_name' => trim((string) ($row['customer_name'] ?? 'Customer')),
                'scan_code' => trim((string) (($details['scan_code'] ?? '') ?: '')),
                'scanned_at' => $row['scanned_at'] ?? null,
                'internal_status' => mhnz_format_order_stage_label($rawOrderStatus),
                'visible_status' => $visibleStatus,
            ];
        }
    }
} catch (Throwable $e) {
    $recentScans = [];
}

require_once __DIR__ . '/../location/header.php';
?>
<style>
.wrap{max-width:860px;margin:24px auto;color:#13263a}
.card{background:#fff;border:1px solid #d8e1ef;border-radius:16px;padding:22px;box-shadow:0 10px 28px rgba(19,38,58,.08)}
h1{margin:0 0 8px;font-size:34px}
p{margin:0;color:#4e6278}
.alert{margin-top:16px;padding:12px 14px;border-radius:10px;font-weight:700}
.ok{background:#dcfce7;border:1px solid #bbf7d0;color:#166534}
.bad{background:#fee2e2;border:1px solid #fecaca;color:#991b1b}
form{margin-top:18px;display:grid;gap:12px}
label{font-weight:700}
input[type=text]{height:50px;border:1px solid #c7d5e8;border-radius:10px;padding:0 14px;font-size:18px;font-family:inherit}
button{height:48px;border:none;border-radius:10px;background:#145f7b;color:#fff;font-size:16px;font-weight:700;cursor:pointer;transition:0.3s all}
button:hover{background:#0f4558;transform:translateY(-2px);box-shadow:0 4px 12px rgba(20,95,123,0.3)}
.note{margin-top:14px;font-size:14px;color:#596d84;line-height:1.6}
.status-info{margin-top:18px;padding:14px;background:#f0f7ff;border:1px solid #d4e5f5;border-radius:10px;font-size:13px}
.status-info h3{margin:0 0 10px;font-size:14px;color:#145f7b}
.status-info ul{margin:0;padding-left:20px}
.status-info li{margin:5px 0;color:#4e6278}
.scan-summary{margin-top:18px;padding:16px;border:1px solid #cfe3f6;border-radius:12px;background:linear-gradient(180deg,#f7fbff 0%,#eef6ff 100%)}
.scan-summary h3{margin:0 0 12px;font-size:18px;color:#145f7b}
.summary-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px}
.summary-item{padding:12px;border-radius:10px;background:#fff;border:1px solid #dbe8f6}
.summary-item span{display:block;font-size:12px;font-weight:700;color:#6a7d92;text-transform:uppercase;letter-spacing:.04em}
.summary-item strong{display:block;margin-top:6px;font-size:16px;color:#13263a}
.history-wrap{margin-top:18px}
.history-toggle{background:#e8eef8;color:#12263a}
.history-toggle:hover{background:#d4deef;box-shadow:none}
.history-panel{margin-top:14px;padding:16px;border-radius:12px;border:1px solid #d8e1ef;background:#fbfdff}
.history-panel[hidden]{display:none}
.history-head{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:14px}
.history-head h3{margin:0;font-size:18px;color:#145f7b}
.history-list{display:grid;gap:10px}
.history-item{display:grid;grid-template-columns:minmax(0,1.4fr) minmax(0,1fr);gap:12px;padding:14px;border:1px solid #dce6f1;border-radius:12px;background:#fff}
.history-main strong,.history-side strong{display:block;color:#13263a}
.history-main small,.history-side small{display:block;margin-top:4px;color:#5f7287}
.history-links{margin-top:8px;display:flex;gap:8px;flex-wrap:wrap}
.chip{display:inline-flex;align-items:center;gap:6px;padding:4px 10px;border-radius:999px;font-size:12px;font-weight:700}
.chip-visible{background:#dcfce7;color:#166534}
.chip-internal{background:#eff6ff;color:#1d4ed8}
.empty-state{padding:16px;border:1px dashed #c9d8ea;border-radius:12px;background:#fff;color:#596d84}
.actions{margin-top:14px;display:flex;gap:10px;flex-wrap:wrap}
.a-btn{display:inline-flex;align-items:center;justify-content:center;height:40px;padding:0 14px;border-radius:10px;text-decoration:none;background:#e8eef8;color:#12263a;font-weight:700;transition:0.3s all}
.a-btn:hover{background:#d4deef;transform:translateY(-2px)}
@media (max-width:640px){
    .history-item{grid-template-columns:1fr}
}
</style>

<div class="wrap">
    <div class="card">
        <h1>Godown Bill Scan</h1>
        <p>Scan the Godown bill barcode. The order will be marked ready for dispatch and customers will see <strong>Shipped</strong>.</p>

        <?php if ($message !== ''): ?>
            <div class="alert <?= $status === 'success' ? 'ok' : 'bad' ?>">
                <?= htmlspecialchars($message) ?>
                <?php if ($orderId > 0): ?>
                    <br><small>(Order #<?= (int) $orderId ?>)</small>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <form method="post" action="godown_scan_ship.php" autocomplete="off">
            <label for="scan_code">Scan Code or Order ID</label>
            <input type="text" id="scan_code" name="scan_code" placeholder="Scan barcode here (e.g. GDN-32 or order ID)" autofocus required>
            <button type="submit">Scan and Update Status</button>
        </form>

        <div class="note">
            <strong>Tip:</strong> Most barcode scanners type the value and press Enter automatically.
            This keeps the delivery workflow safe while updating the customer-facing status to "Shipped".
        </div>

        <div class="status-info">
            <h3>What Gets Updated:</h3>
            <ul>
                <li>Dispatch stage is marked from the Godown scan</li>
                <li>Shipment time is recorded</li>
                <li>Delivery assignment workflow stays intact</li>
                <li>Customer can see "Shipped" status</li>
            </ul>
        </div>

        <?php if ($lastScannedOrder): ?>
            <?php
            $lastRawStatus = mhnz_normalize_order_status($lastScannedOrder['order_status'] ?? 'pending');
            $lastVisibleStatus = in_array($lastRawStatus, ['packed', 'shipped', 'out_for_delivery'], true)
                ? 'Shipped'
                : mhnz_format_order_stage_label(mhnz_get_tracking_stage($lastScannedOrder));
            $scanTimeLabel = !empty($lastScannedOrder['shipped_at'])
                ? date('d M Y, h:i A', strtotime($lastScannedOrder['shipped_at']))
                : (!empty($lastScannedOrder['updated_at']) ? date('d M Y, h:i A', strtotime($lastScannedOrder['updated_at'])) : 'Just now');
            ?>
            <div class="scan-summary">
                <h3>Last Scanned Bill</h3>
                <div class="summary-grid">
                    <div class="summary-item">
                        <span>Order</span>
                        <strong>#<?= (int) $lastScannedOrder['id'] ?> / <?= htmlspecialchars(!empty($lastScannedOrder['order_number']) ? $lastScannedOrder['order_number'] : generate_order_number((int) $lastScannedOrder['id'], $lastScannedOrder['created_at'] ?? null)) ?></strong>
                    </div>
                    <div class="summary-item">
                        <span>Customer</span>
                        <strong><?= htmlspecialchars($lastScannedOrder['customer_name'] ?? 'Customer') ?></strong>
                    </div>
                    <div class="summary-item">
                        <span>Customer Visible Status</span>
                        <strong><?= htmlspecialchars($lastVisibleStatus) ?></strong>
                    </div>
                    <div class="summary-item">
                        <span>Internal Dispatch Status</span>
                        <strong><?= htmlspecialchars(mhnz_format_order_stage_label($lastRawStatus)) ?></strong>
                    </div>
                    <div class="summary-item">
                        <span>Scanned Time</span>
                        <strong><?= htmlspecialchars($scanTimeLabel) ?></strong>
                    </div>
                </div>
                <div class="actions">
                    <a href="order_view.php?id=<?= (int) $lastScannedOrder['id'] ?>" class="a-btn">Open Order View</a>
                    <a href="order_master_list.php?search=<?= (int) $lastScannedOrder['id'] ?>" class="a-btn">Find In Order List</a>
                </div>
            </div>
        <?php endif; ?>

        <div class="history-wrap">
            <button type="button" class="a-btn history-toggle" id="toggle-scanned-bills">View Scanned Bills</button>
            <div class="history-panel" id="scanned-bills-panel" hidden>
                <div class="history-head">
                    <h3>Recently Scanned Bills</h3>
                    <small><?= count($recentScans) ?> recent scan<?= count($recentScans) === 1 ? '' : 's' ?></small>
                </div>

                <?php if (empty($recentScans)): ?>
                    <div class="empty-state">No godown bills have been scanned yet.</div>
                <?php else: ?>
                    <div class="history-list">
                        <?php foreach ($recentScans as $scan): ?>
                            <?php
                            $scannedAtLabel = !empty($scan['scanned_at'])
                                ? date('d M Y, h:i A', strtotime($scan['scanned_at']))
                                : 'Unknown time';
                            ?>
                            <div class="history-item">
                                <div class="history-main">
                                    <strong>Order #<?= (int) $scan['order_id'] ?> - <?= htmlspecialchars($scan['order_number']) ?></strong>
                                    <small><?= htmlspecialchars($scan['customer_name']) ?></small>
                                    <div class="history-links">
                                        <span class="chip chip-visible">Customer: <?= htmlspecialchars($scan['visible_status']) ?></span>
                                        <span class="chip chip-internal">Internal: <?= htmlspecialchars($scan['internal_status']) ?></span>
                                    </div>
                                    <div class="history-links">
                                        <a href="order_view.php?id=<?= (int) $scan['order_id'] ?>" class="a-btn">View Order</a>
                                        <a href="order_master_list.php?search=<?= (int) $scan['order_id'] ?>" class="a-btn">Open In Order List</a>
                                    </div>
                                </div>
                                <div class="history-side">
                                    <strong>Scanned At</strong>
                                    <small><?= htmlspecialchars($scannedAtLabel) ?></small>
                                    <strong style="margin-top:10px">Scan Code</strong>
                                    <small><?= htmlspecialchars($scan['scan_code'] !== '' ? $scan['scan_code'] : 'Order ID scan') ?></small>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="actions">
            <a href="order_master_list.php" class="a-btn">Back to Orders</a>
            <a href="order_print_preview.php" class="a-btn">Open Print Preview</a>
        </div>
    </div>
</div>

<script>
const toggleScannedBillsBtn = document.getElementById('toggle-scanned-bills');
const scannedBillsPanel = document.getElementById('scanned-bills-panel');

if (toggleScannedBillsBtn && scannedBillsPanel) {
    toggleScannedBillsBtn.addEventListener('click', () => {
        const isHidden = scannedBillsPanel.hasAttribute('hidden');
        if (isHidden) {
            scannedBillsPanel.removeAttribute('hidden');
            toggleScannedBillsBtn.textContent = 'Hide Scanned Bills';
        } else {
            scannedBillsPanel.setAttribute('hidden', 'hidden');
            toggleScannedBillsBtn.textContent = 'View Scanned Bills';
        }
    });
}
</script>

<?php require_once __DIR__ . '/../location/footer.php'; ?>
