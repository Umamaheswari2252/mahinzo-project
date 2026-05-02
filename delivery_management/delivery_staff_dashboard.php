<?php
$page_title = 'Rider Execution Console';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../frontend/includes/sms_config.php';
require_once __DIR__ . '/../includes/delivery_workflow.php';
require_once __DIR__ . '/../staff_management/staff_auth.php';

staff_auth_bootstrap($pdo);

// Allow access without strict login - delivery boys can access with staff_id parameter
// If logged in as owner, use session. If not logged in, use staff_id from URL
$isDeliveryStaffLogin = false;
$loggedInStaffId = 0;

if (staff_is_logged_in()) {
    // If logged in as owner, require owner privileges
    if (!staff_is_delivery_boy() && !staff_is_owner()) {
        header('Location: ' . BASE_PATH . 'staff_management/admin_login.php?error=' . urlencode('Access denied - Delivery staff or Owner only'));
        exit;
    }
    $isDeliveryStaffLogin = true;
    $loggedInStaffId = (int) ($_SESSION['staff_auth_staff_id'] ?? 0);
}

if (!function_exists('mhnz_staff_console_redirect')) {
    function mhnz_staff_console_redirect($staffId, array $result, $successMessage = null)
    {
        $message = $result['success'] ? ($successMessage ?: ($result['message'] ?? 'Action completed')) : ($result['message'] ?? 'Action failed');
        header('Location: delivery_staff_dashboard.php?staff_id=' . (int) $staffId . '&' . ($result['success'] ? 'msg=' : 'error=') . urlencode($message));
        exit;
    }
}

if (!function_exists('mhnz_build_map_url')) {
    function mhnz_build_map_url(array $order): string
    {
        $lat = isset($order['latitude']) ? trim((string) $order['latitude']) : '';
        $lng = isset($order['longitude']) ? trim((string) $order['longitude']) : '';

        if ($lat !== '' && $lng !== '') {
            return 'https://www.google.com/maps?q=' . rawurlencode($lat . ',' . $lng);
        }

        $parts = [
            (string) ($order['address'] ?? ''),
            (string) ($order['landmark'] ?? ''),
            (string) ($order['city'] ?? ''),
            (string) ($order['state'] ?? ''),
            (string) ($order['pincode'] ?? ''),
        ];
        $query = trim(implode(', ', array_filter(array_map('trim', $parts), static fn($v) => $v !== '')));

        if ($query === '') {
            return '';
        }

        return 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($query);
    }
}

if (!function_exists('mhnz_table_column_exists')) {
    function mhnz_table_column_exists(PDO $pdo, string $tableName, string $columnName): bool
    {
        try {
            $stmt = $pdo->prepare("SHOW COLUMNS FROM `$tableName` LIKE ?");
            $stmt->execute([$columnName]);
            return (bool) $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            return false;
        }
    }
}

if (!function_exists('mhnz_resend_delivery_otp_for_staff')) {
    function mhnz_resend_delivery_otp_for_staff(PDO $pdo, int $orderId, int $staffId, string $otpAction = 'send'): array
    {
        if ($orderId <= 0 || $staffId <= 0) {
            return ['success' => false, 'message' => 'Invalid order or staff'];
        }

        $order = mhnz_fetch_order($pdo, $orderId);
        if (!$order) {
            return ['success' => false, 'message' => 'Order not found'];
        }

        $assignment = mhnz_fetch_active_assignment($pdo, $orderId, $staffId);
        $isAssignedStaff = ((int)($order['delivery_staff_id'] ?? 0) === $staffId);
        if (!$assignment && !$isAssignedStaff) {
            return ['success' => false, 'message' => 'This order is not assigned to this delivery staff'];
        }

        $deliveryStatus = mhnz_normalize_delivery_status($order['delivery_status'] ?? 'Pending');
        if (!in_array($deliveryStatus, ['Assigned', 'Out for Delivery'], true)) {
            return ['success' => false, 'message' => 'OTP can be resent only for assigned or out-for-delivery orders'];
        }

        $otpAction = strtolower(trim($otpAction));
        if (!in_array($otpAction, ['send', 'resend'], true)) {
            $otpAction = 'send';
        }

        mhnz_ensure_delivery_otp_table($pdo);
        $otpStmt = $pdo->prepare("SELECT otp_code, status, expires_at, otp_resend_count FROM delivery_order_otps WHERE order_id = ? LIMIT 1");
        $otpStmt->execute([$orderId]);
        $otpRow = $otpStmt->fetch(PDO::FETCH_ASSOC) ?: null;
        $currentResendCount = (int) ($otpRow['otp_resend_count'] ?? 0);

        if ($otpRow) {
            $otpStatus = trim((string)($otpRow['status'] ?? 'Pending'));
            $expiresAt = trim((string)($otpRow['expires_at'] ?? ''));
            $isExpiredByTime = ($expiresAt !== '' && strtotime($expiresAt) < time());
            $isStillActive = ($otpStatus === 'Pending' && !$isExpiredByTime);

            if ($isExpiredByTime && $otpStatus === 'Pending') {
                $pdo->prepare("UPDATE delivery_order_otps SET status = 'Expired' WHERE order_id = ?")->execute([$orderId]);
                $otpStatus = 'Expired';
                $isStillActive = false;
            }

            if ($otpAction === 'send' && $isStillActive) {
                return ['success' => false, 'message' => 'OTP already sent and still active. Use it or wait for timeout.'];
            }

            if ($otpAction === 'resend' && $currentResendCount >= 3) {
                return ['success' => false, 'message' => 'Resend limit reached. Maximum 3 resends allowed.'];
            }
        } elseif ($otpAction === 'resend') {
            return ['success' => false, 'message' => 'Send OTP first, then use resend if needed.'];
        }

        $otpResult = mhnz_generate_delivery_otp($pdo, $orderId, trim((string)($order['customer_phone'] ?? '')), $staffId, $otpAction === 'resend');
        if (empty($otpResult['success'])) {
            return ['success' => false, 'message' => $otpResult['message'] ?? 'Unable to resend OTP'];
        }

        $remainingResends = max(0, 3 - (int)($otpResult['otp_resend_count'] ?? 0));

        return [
            'success' => true,
            'message' => ($otpAction === 'resend' ? 'Delivery OTP resent successfully to customer' : 'Delivery OTP sent successfully to customer')
                . ' | Resends left: ' . $remainingResends
        ];
    }
}

$staffId = (int) ($_POST['staff_id'] ?? $_GET['staff_id'] ?? 0);
if ($loggedInStaffId > 0) {
    // Delivery staff users are always scoped to their own rider board.
    $staffId = $loggedInStaffId;
}
if ($staffId > 0) {
    mhnz_reconcile_delivery_assignments($pdo, $staffId);
    mhnz_reconcile_cod_collections($pdo);
}

if (isset($_POST['accept_assignment'], $_POST['order_id'])) {
    mhnz_staff_console_redirect($staffId, mhnz_accept_order_assignment($pdo, (int) $_POST['order_id'], $staffId, 'Delivery Staff'));
}
if (isset($_POST['reject_assignment'], $_POST['order_id'])) {
    mhnz_staff_console_redirect(
        $staffId,
        mhnz_reject_order_assignment($pdo, (int) $_POST['order_id'], $staffId, trim((string) ($_POST['reject_reason'] ?? '')), 'Delivery Staff')
    );
}
if (isset($_POST['start_delivery'], $_POST['order_id'])) {
    mhnz_staff_console_redirect(
        $staffId,
        mhnz_update_delivery_progress($pdo, (int) $_POST['order_id'], $staffId, 'Out for Delivery', 'Dispatch route started', 'Order picked up and route started', 'Delivery Staff'),
        'Delivery trip started'
    );
}
if (isset($_POST['resend_delivery_otp'], $_POST['order_id'])) {
    mhnz_staff_console_redirect(
        $staffId,
        mhnz_resend_delivery_otp_for_staff($pdo, (int) $_POST['order_id'], $staffId, (string)($_POST['otp_action'] ?? 'send'))
    );
}
if (isset($_POST['submit_proof'])) {
    mhnz_staff_console_redirect($staffId, mhnz_save_delivery_proof($pdo, $_POST, $_FILES, 'Delivery Staff'));
}
if (isset($_POST['log_attempt'])) {
    mhnz_staff_console_redirect($staffId, mhnz_log_delivery_attempt($pdo, $_POST, 'Delivery Staff'), 'Failed delivery attempt logged');
}

require_once __DIR__ . '/../location/header.php';

$staff = null;
$staffList = [];
$summary = ['pending' => 0, 'active' => 0, 'on_trip' => 0, 'done' => 0, 'failed' => 0, 'cod' => 0];
$pendingOrders = [];
$activeOrders = [];
$history = [];
$deliveryOtpTableExists = false;

try {
    if ($staffId === 0) {
        $staffList = $pdo->query(
            "SELECT ds.id, ds.staff_id, ds.full_name, ds.status, ds.current_availability, ds.service_zone,
                    COUNT(CASE WHEN oa.is_active = 1 AND oa.accepted_at IS NULL THEN 1 END) AS awaiting_acceptance
             FROM delivery_staff ds
             LEFT JOIN order_assignments oa ON oa.delivery_staff_id = ds.id
             WHERE ds.status IN ('Active', 'On Delivery')
             GROUP BY ds.id
             ORDER BY ds.full_name"
        )->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $stmt = $pdo->prepare("SELECT id, staff_id, full_name, phone_primary, status, current_availability, service_zone, city, area FROM delivery_staff WHERE id = ? LIMIT 1");
        $stmt->execute([$staffId]);
        $staff = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

        if ($staff) {
            mhnz_ensure_delivery_otp_table($pdo);
            $deliveryOtpTableExists = (bool) $pdo->query("SHOW TABLES LIKE 'delivery_order_otps'")->fetchColumn();

            $stmt = $pdo->prepare(
                "SELECT
                    SUM(CASE WHEN oa.is_active = 1 AND oa.accepted_at IS NULL THEN 1 ELSE 0 END) AS pending_count,
                    SUM(CASE WHEN oa.is_active = 1 AND oa.accepted_at IS NOT NULL THEN 1 ELSE 0 END) AS active_count
                 FROM order_assignments oa
                 JOIN orders o ON o.id = oa.order_id
                 WHERE oa.delivery_staff_id = ?
                   AND LOWER(REPLACE(COALESCE(o.order_status, ''), ' ', '_')) NOT IN ('delivered', 'cancelled', 'returned')
                   AND COALESCE(o.delivery_status, 'Pending') NOT IN ('Delivered', 'Failed', 'Returned')"
            );
            $stmt->execute([$staffId]);
            $counts = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $summary['pending'] = (int) ($counts['pending_count'] ?? 0);
            $summary['active'] = (int) ($counts['active_count'] ?? 0);

            $stmt = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE delivery_staff_id = ? AND delivery_status = 'Out for Delivery'");
            $stmt->execute([$staffId]);
            $summary['on_trip'] = (int) $stmt->fetchColumn();

            $stmt = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE delivery_staff_id = ? AND delivery_status = 'Delivered' AND DATE(COALESCE(delivered_at, delivery_completed_at, updated_at)) = CURDATE()");
            $stmt->execute([$staffId]);
            $summary['done'] = (int) $stmt->fetchColumn();

            $stmt = $pdo->prepare("SELECT COUNT(*) FROM delivery_attempts WHERE staff_id = ? AND DATE(attempt_date) = CURDATE()");
            $stmt->execute([$staffId]);
            $summary['failed'] = (int) $stmt->fetchColumn();

            $stmt = $pdo->prepare("SELECT COALESCE(SUM(COALESCE(collected_amount, cod_amount)), 0) FROM cod_collections WHERE staff_id = ? AND collection_status IN ('Pending', 'Collected', 'Submitted', 'Partial')");
            $stmt->execute([$staffId]);
            $summary['cod'] = (float) $stmt->fetchColumn();

            $stmt = $pdo->prepare(
                "SELECT o.id, o.order_number, o.created_at, o.customer_name, o.customer_phone, o.address, o.landmark, o.city, o.state, o.pincode, o.latitude, o.longitude,
                    o.total_amount, o.payment_method, oa.assigned_at, oa.assignment_notes,
                        TIMESTAMPDIFF(MINUTE, oa.assigned_at, CURRENT_TIMESTAMP) AS age_minutes
                 FROM order_assignments oa
                 JOIN orders o ON o.id = oa.order_id
                 WHERE oa.delivery_staff_id = ?
                   AND oa.is_active = 1
                   AND oa.accepted_at IS NULL
                   AND COALESCE(o.delivery_status, 'Pending') = 'Assigned'
                 ORDER BY oa.assigned_at ASC"
            );
            $stmt->execute([$staffId]);
            $pendingOrders = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $hasOtpSendCount = $deliveryOtpTableExists && mhnz_table_column_exists($pdo, 'delivery_order_otps', 'otp_send_count');
            $hasOtpResendCount = $deliveryOtpTableExists && mhnz_table_column_exists($pdo, 'delivery_order_otps', 'otp_resend_count');
            $otpSelect = $deliveryOtpTableExists
                ? ", doo.otp_code AS delivery_otp_code, doo.status AS delivery_otp_status, doo.expires_at AS delivery_otp_expires_at"
                    . ($hasOtpSendCount ? ", doo.otp_send_count AS delivery_otp_send_count" : ", 0 AS delivery_otp_send_count")
                    . ($hasOtpResendCount ? ", doo.otp_resend_count AS delivery_otp_resend_count" : ", 0 AS delivery_otp_resend_count")
                : ", NULL AS delivery_otp_code, NULL AS delivery_otp_status, NULL AS delivery_otp_expires_at, 0 AS delivery_otp_send_count, 0 AS delivery_otp_resend_count";
            $otpJoin = $deliveryOtpTableExists
                ? " LEFT JOIN delivery_order_otps doo ON doo.order_id = o.id "
                : " ";

            $stmt = $pdo->prepare(
                "SELECT o.id, o.order_number, o.created_at, o.customer_name, o.customer_phone, o.address, o.landmark, o.city, o.state, o.pincode, o.latitude, o.longitude,
                    o.total_amount, o.payment_method, o.delivery_status, oa.assignment_notes,
                        COALESCE(attempt_stats.attempt_count, 0) AS attempt_count,
                        COALESCE(attempt_stats.next_attempt_number, 1) AS next_attempt_number,
                        CASE WHEN dp.id IS NULL THEN 0 ELSE 1 END AS has_proof,
                        TIMESTAMPDIFF(MINUTE, COALESCE(o.out_for_delivery_at, oa.accepted_at, oa.assigned_at, o.created_at), CURRENT_TIMESTAMP) AS route_age_minutes
                        {$otpSelect}
                 FROM orders o
                 JOIN order_assignments oa ON oa.order_id = o.id AND oa.delivery_staff_id = ? AND oa.is_active = 1
                 LEFT JOIN (
                    SELECT order_id, COUNT(*) AS attempt_count, COALESCE(MAX(attempt_number), 0) + 1 AS next_attempt_number
                    FROM delivery_attempts GROUP BY order_id
                 ) attempt_stats ON attempt_stats.order_id = o.id
                 LEFT JOIN delivery_proof dp ON dp.order_id = o.id
                 {$otpJoin}
                 WHERE COALESCE(o.delivery_status, 'Pending') IN ('Assigned', 'Out for Delivery')
                   AND (
                     COALESCE(o.delivery_status, 'Pending') = 'Out for Delivery'
                     OR oa.accepted_at IS NOT NULL
                   )
                 ORDER BY CASE WHEN o.delivery_status = 'Out for Delivery' THEN 0 ELSE 1 END, COALESCE(o.out_for_delivery_at, oa.accepted_at, oa.assigned_at, o.created_at) ASC"
            );
            $stmt->execute([$staffId]);
            $activeOrders = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $stmt = $pdo->prepare(
                "SELECT o.id, o.order_number, o.created_at, o.customer_name, o.address, o.total_amount, o.payment_method, o.delivery_status, o.delivery_completed_at,
                        dp.delivered_at AS proof_logged_at, latest_attempt.status AS last_attempt_status
                 FROM orders o
                 LEFT JOIN delivery_proof dp ON dp.order_id = o.id
                 LEFT JOIN (
                    SELECT da.order_id, da.status
                    FROM delivery_attempts da
                    INNER JOIN (SELECT order_id, MAX(id) AS latest_id FROM delivery_attempts GROUP BY order_id) latest_map ON latest_map.latest_id = da.id
                 ) latest_attempt ON latest_attempt.order_id = o.id
                 WHERE o.delivery_staff_id = ?
                   AND o.delivery_status IN ('Delivered', 'Failed', 'Returned')
                 ORDER BY COALESCE(o.delivery_completed_at, o.updated_at, o.created_at) DESC
                 LIMIT 10"
            );
            $stmt->execute([$staffId]);
            $history = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
    }
} catch (PDOException $e) {
}
?>
<style>
.console{display:grid;gap:22px}.hero,.panel,.metric,.card,.picker{background:#fff;border:1px solid #dbe3ef;border-radius:20px;box-shadow:0 12px 30px rgba(15,23,42,.08)}.hero,.panel{padding:24px}.hero{background:linear-gradient(135deg,#ecfeff 0%,#eff6ff 58%,#fff7ed 100%)}.row,.card-head,.card-actions,.head{display:flex;gap:12px;flex-wrap:wrap;justify-content:space-between;align-items:center}.hero h1,.panel h2,.card h3,.picker h3{margin:0;color:#0f172a}.muted,.card p,.picker p{margin:0;color:#475569}.rules,.metrics,.grid,.pickers{display:grid;gap:14px}.rules{grid-template-columns:repeat(auto-fit,minmax(220px,1fr))}.rule,.pill,.status{display:inline-flex;align-items:center;padding:8px 12px;border-radius:999px;font-size:13px;font-weight:700}.rule{background:#fff7ed;border:1px solid #fed7aa;color:#9a3412}.pill{background:#f8fafc;border:1px solid #dbe3ef;color:#0f172a}.metrics{grid-template-columns:repeat(auto-fit,minmax(160px,1fr))}.metric{padding:18px 20px}.value{font-size:28px;font-weight:800;color:#0f172a}.label{margin-top:6px;color:#475569;font-size:13px}.grid,.pickers{grid-template-columns:repeat(auto-fit,minmax(320px,1fr))}.stack{display:grid;gap:14px}.card,.picker{padding:18px;background:#f8fafc}.details{display:grid;gap:10px}.detail{display:grid;grid-template-columns:110px 1fr;gap:10px;font-size:14px}.detail strong{color:#0f172a}.empty{padding:26px;border:1px dashed #cbd5e1;border-radius:18px;text-align:center;background:#f8fafc;color:#475569}.btn{display:inline-flex;align-items:center;justify-content:center;padding:10px 15px;border:none;border-radius:12px;text-decoration:none;font-weight:700;font-size:14px;cursor:pointer}.btn-primary{background:#0f766e;color:#fff}.btn-secondary{background:#e2e8f0;color:#0f172a}.btn-danger{background:#dc2626;color:#fff}.btn-accent{background:#ea580c;color:#fff}.alert{padding:14px 18px;border-radius:16px;font-weight:700}.ok{background:#dcfce7;color:#166534;border:1px solid #bbf7d0}.bad{background:#fee2e2;color:#b91c1c;border:1px solid #fecaca}.status-assigned{background:#fef3c7;color:#92400e}.status-out-for-delivery{background:#dbeafe;color:#1d4ed8}.status-delivered{background:#dcfce7;color:#166534}.status-failed,.status-returned{background:#fee2e2;color:#b91c1c}.modal{display:none;position:fixed;inset:0;z-index:1000;background:rgba(15,23,42,.55);padding:20px;overflow-y:auto}.modal-box{max-width:760px;margin:30px auto;background:#fff;border-radius:22px;padding:24px;box-shadow:0 24px 60px rgba(15,23,42,.24)}.form-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px}.full{grid-column:1 / -1}.group{display:grid;gap:7px}.group label{font-size:13px;font-weight:700;color:#0f172a}.group input,.group select,.group textarea{width:100%;padding:11px 12px;border:1px solid #cbd5e1;border-radius:12px;font-size:14px}.group textarea{min-height:100px;resize:vertical}.actions{display:flex;justify-content:flex-end;gap:10px;flex-wrap:wrap;margin-top:18px}table{width:100%;border-collapse:collapse;margin-top:12px}th,td{padding:13px 10px;border-bottom:1px solid #e2e8f0;text-align:left;vertical-align:top}th{font-size:13px;text-transform:uppercase;letter-spacing:.04em;color:#0f172a}@media(max-width:820px){.detail{grid-template-columns:1fr}table,thead,tbody,th,td,tr{display:block}thead{display:none}td{padding:10px 0}}
.otp-code{display:inline-block;padding:3px 10px;border-radius:999px;background:#fff7ed;border:1px solid #fed7aa;color:#9a3412;font-weight:700;letter-spacing:.08em}
.otp-meta{font-size:12px;color:#475569}
.modal-box--compact{max-width:520px}
.form-grid--compact{grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}
.modal-box--compact .group textarea{min-height:78px}
@media(max-width:820px){.form-grid--compact{grid-template-columns:1fr}}
</style>
<?php if ($staffId === 0): ?>
<div class="console">
    <section class="hero">
        <div class="row">
            <div>
                <h1>Rider Execution Console</h1>
                <p class="muted">This is the clean working flow for delivery staff: accept assignments, start the trip, capture proof, and log failed doorstep attempts from one place.</p>
            </div>
            
        </div>
        <div class="rules" style="margin-top:18px">
            <div class="rule">1. Accept the order</div>
            <div class="rule">2. Start the trip from dispatch</div>
            <div class="rule">3. Complete only with POD</div>
            <div class="rule">4. Log failed attempts with retry notes</div>
        </div>
    </section>
    <section class="panel">
        <div class="head"><div><h2>Select Delivery Staff</h2><p class="muted">Choose a rider to open the live execution board.</p></div></div>
        <?php if (empty($staffList)): ?>
            <div class="empty">No active delivery staff found.</div>
        <?php else: ?>
            <div class="pickers">
                <?php foreach ($staffList as $member): ?>
                    <article class="picker">
                        <h3><?= htmlspecialchars($member['full_name']) ?></h3>
                        <p style="margin-top:8px"><?= htmlspecialchars($member['staff_id']) ?> | <?= htmlspecialchars($member['service_zone'] ?: 'Zone not mapped') ?></p>
                        <div class="row" style="margin-top:14px">
                            <span class="pill"><?= htmlspecialchars($member['status']) ?></span>
                            <span class="pill"><?= (int) $member['awaiting_acceptance'] ?> awaiting acceptance</span>
                        </div>
                        <div class="row" style="margin-top:14px">
                            <span class="muted"><?= htmlspecialchars($member['current_availability'] ?: 'Availability not set') ?></span>
                            <a href="?staff_id=<?= (int) $member['id'] ?>" class="btn btn-primary">Open Console</a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>
<?php require_once __DIR__ . '/../location/footer.php'; exit; endif; ?>

<div class="console">
    <?php if (isset($_GET['msg'])): ?><div class="alert ok"><?= htmlspecialchars((string) $_GET['msg']) ?></div><?php endif; ?>
    <?php if (isset($_GET['error'])): ?><div class="alert bad"><?= htmlspecialchars((string) $_GET['error']) ?></div><?php endif; ?>

    <?php if (!$staff): ?>
        <section class="panel"><h2>Delivery Staff Not Found</h2><p class="muted">The selected rider could not be loaded.</p><div class="card-actions" style="margin-top:14px"><a href="delivery_staff_dashboard.php" class="btn btn-secondary">Choose Another Rider</a></div></section>
        <?php require_once __DIR__ . '/../location/footer.php'; exit; ?>
    <?php endif; ?>

    <section class="hero">
        <div class="row">
            <div>
                <h1><?= htmlspecialchars($staff['full_name']) ?></h1>
                <p class="muted">Rider flow: accept the assignment, move it to Out for Delivery, complete with proof, and log any failed attempt instead of manually jumping statuses.</p>
            </div>
           
        </div>
        <div class="row" style="margin-top:18px">
            <span class="pill"><?= htmlspecialchars($staff['staff_id']) ?></span>
            <span class="pill"><?= htmlspecialchars($staff['status']) ?></span>
            <span class="pill"><?= htmlspecialchars($staff['current_availability'] ?: 'Availability not set') ?></span>
            <span class="pill"><?= htmlspecialchars($staff['service_zone'] ?: 'Zone not mapped') ?></span>
            <span class="pill"><?= htmlspecialchars($staff['city'] ?: 'City not set') ?></span>
        </div>
        <div class="rules" style="margin-top:18px">
            <div class="rule">Pending acceptance: <?= $summary['pending'] ?></div>
            <div class="rule">Trips on road: <?= $summary['on_trip'] ?></div>
            <div class="rule">Delivered today: <?= $summary['done'] ?></div>
            <div class="rule">Pending COD: Rs. <?= number_format($summary['cod'], 0) ?></div>
        </div>
    </section>

    <section class="metrics">
        <article class="metric"><div class="value"><?= $summary['pending'] ?></div><div class="label">Need acceptance</div></article>
        <article class="metric"><div class="value"><?= $summary['active'] ?></div><div class="label">Active orders</div></article>
        <article class="metric"><div class="value"><?= $summary['on_trip'] ?></div><div class="label">Out for delivery</div></article>
        <article class="metric"><div class="value"><?= $summary['done'] ?></div><div class="label">Delivered today</div></article>
        <article class="metric"><div class="value"><?= $summary['failed'] ?></div><div class="label">Failed attempts today</div></article>
    </section>

    <section class="grid">
        <article class="panel">
            <div class="head"><div><h2>Assignment Queue</h2><p class="muted">Packed orders waiting for the rider to accept or reject.</p></div><span class="pill"><?= count($pendingOrders) ?> orders</span></div>
            <?php if (empty($pendingOrders)): ?>
                <div class="empty">No assignments are waiting for acceptance.</div>
            <?php else: ?>
                <div class="stack">
                    <?php foreach ($pendingOrders as $order):
                        $displayOrderNumber = function_exists('mhnz_resolve_order_number')
                            ? mhnz_resolve_order_number((int) $order['id'], $order['created_at'] ?? null, $order['order_number'] ?? null)
                            : generate_order_number((int) $order['id'], $order['created_at'] ?? null);
                        $addressLine = trim((string)($order['address'] ?? ''));
                        if ($addressLine === '') {
                            $addressLine = trim(implode(', ', array_filter([
                                (string)($order['landmark'] ?? ''),
                                (string)($order['city'] ?? ''),
                                (string)($order['state'] ?? ''),
                                (string)($order['pincode'] ?? ''),
                            ])));
                        }
                        $destinationQuery = trim(implode(', ', array_filter([
                            (string)($order['address'] ?? ''),
                            (string)($order['landmark'] ?? ''),
                            (string)($order['city'] ?? ''),
                            (string)($order['state'] ?? ''),
                            (string)($order['pincode'] ?? ''),
                        ])));
                        if ($destinationQuery === '') {
                            $destinationQuery = $addressLine;
                        }
                        $mapUrl = mhnz_build_map_url($order);
                    ?>
                        <article class="card">
                            <div class="card-head"><h3>Order <?= htmlspecialchars($displayOrderNumber) ?></h3><span class="status status-assigned">Assigned</span></div>
                            <div class="details">
                                <div class="detail"><strong>Customer</strong><span><?= htmlspecialchars($order['customer_name']) ?> | <?= htmlspecialchars($order['customer_phone']) ?></span></div>
                                <div class="detail"><strong>Address</strong><span><?= htmlspecialchars($addressLine !== '' ? $addressLine : 'Address not available') ?></span></div>
                                <div class="detail"><strong>Payment</strong><span><?= htmlspecialchars($order['payment_method'] ?: 'N/A') ?> | Rs. <?= number_format((float) $order['total_amount'], 2) ?></span></div>
                                <div class="detail"><strong>Assigned</strong><span><?= htmlspecialchars((string) $order['assigned_at']) ?> | <?= (int) $order['age_minutes'] ?> mins ago</span></div>
                                <?php if (!empty($order['assignment_notes'])): ?><div class="detail"><strong>Dispatch notes</strong><span><?= htmlspecialchars($order['assignment_notes']) ?></span></div><?php endif; ?>
                            </div>
                            <div class="row">
                                <form method="post" class="card-actions">
                                    <input type="hidden" name="staff_id" value="<?= (int) $staffId ?>"><input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                                    <button type="submit" name="accept_assignment" value="1" class="btn btn-primary">Accept Assignment</button>
                                </form>
                                <?php if ($mapUrl !== ''): ?>
                                <div class="card-actions">
                                    <button
                                        type="button"
                                        class="btn btn-secondary"
                                        data-dest-lat="<?= htmlspecialchars((string)($order['latitude'] ?? ''), ENT_QUOTES) ?>"
                                        data-dest-lng="<?= htmlspecialchars((string)($order['longitude'] ?? ''), ENT_QUOTES) ?>"
                                        data-dest-query="<?= htmlspecialchars($destinationQuery, ENT_QUOTES) ?>"
                                        data-fallback-map-url="<?= htmlspecialchars($mapUrl, ENT_QUOTES) ?>"
                                        onclick="openRouteFromCurrentLocation(this)">
                                        Route From My Location
                                    </button>
                                </div>
                                <?php endif; ?>
                                <form method="post" class="card-actions">
                                    <input type="hidden" name="staff_id" value="<?= (int) $staffId ?>"><input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                                    <select name="reject_reason" required style="flex: 1; padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
                                        <option value="">Select rejection reason...</option>
                                        <option value="Too far">Too far</option>
                                        <option value="Busy / Already on order">Busy / Already on order</option>
                                        <option value="Vehicle capacity issue">Vehicle capacity issue</option>
                                        <option value="Store not ready">Store not ready</option>
                                        <option value="App / Network issue">App / Network issue</option>
                                        <option value="Other">Other</option>
                                    </select>
                                    <button type="submit" name="reject_assignment" value="1" class="btn btn-danger">Reject</button>
                                </form>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </article>

        <article class="panel">
            <div class="head"><div><h2>Live Route Queue</h2><p class="muted">Start the trip first. Delivery completion happens only through POD, and doorstep failures should be logged as attempts.</p></div><span class="pill"><?= count($activeOrders) ?> active</span></div>
            <?php if (empty($activeOrders)): ?>
                <div class="empty">No active orders for this rider right now.</div>
            <?php else: ?>
                <div class="stack">
                    <?php foreach ($activeOrders as $order):
                        $displayOrderNumber = function_exists('mhnz_resolve_order_number')
                            ? mhnz_resolve_order_number((int) $order['id'], $order['created_at'] ?? null, $order['order_number'] ?? null)
                            : generate_order_number((int) $order['id'], $order['created_at'] ?? null);
                        $statusClass = strtolower(str_replace(' ', '-', (string) $order['delivery_status']));
                        $addressLine = trim((string)($order['address'] ?? ''));
                        if ($addressLine === '') {
                            $addressLine = trim(implode(', ', array_filter([
                                (string)($order['landmark'] ?? ''),
                                (string)($order['city'] ?? ''),
                                (string)($order['state'] ?? ''),
                                (string)($order['pincode'] ?? ''),
                            ])));
                        }
                        $destinationQuery = trim(implode(', ', array_filter([
                            (string)($order['address'] ?? ''),
                            (string)($order['landmark'] ?? ''),
                            (string)($order['city'] ?? ''),
                            (string)($order['state'] ?? ''),
                            (string)($order['pincode'] ?? ''),
                        ])));
                        if ($destinationQuery === '') {
                            $destinationQuery = $addressLine;
                        }
                        $mapUrl = mhnz_build_map_url($order);
                        $otpCode = trim((string)($order['delivery_otp_code'] ?? ''));
                        $otpStatus = trim((string)($order['delivery_otp_status'] ?? ''));
                        $otpIsExpiredByTime = !empty($order['delivery_otp_expires_at']) && strtotime((string)$order['delivery_otp_expires_at']) < time();
                        if ($otpStatus === '' && $otpCode !== '') {
                            $otpStatus = 'Pending';
                        }
                        if ($otpStatus === 'Pending' && $otpIsExpiredByTime) {
                            $otpStatus = 'Expired';
                        }
                        $otpExpiryLabel = !empty($order['delivery_otp_expires_at']) ? date('d-m-Y h:i A', strtotime((string)$order['delivery_otp_expires_at'])) : '';
                        $otpResendCount = (int)($order['delivery_otp_resend_count'] ?? 0);
                        $otpResendLeft = max(0, 3 - $otpResendCount);
                    ?>
                        <article class="card">
                            <div class="card-head"><h3>Order <?= htmlspecialchars($displayOrderNumber) ?></h3><span class="status status-<?= htmlspecialchars($statusClass) ?>"><?= htmlspecialchars((string) $order['delivery_status']) ?></span></div>
                            <div class="details">
                                <div class="detail"><strong>Customer</strong><span><?= htmlspecialchars($order['customer_name']) ?> | <?= htmlspecialchars($order['customer_phone']) ?></span></div>
                                <div class="detail"><strong>Address</strong><span><?= htmlspecialchars($addressLine !== '' ? $addressLine : 'Address not available') ?></span></div>
                                <div class="detail"><strong>Order value</strong><span><?= htmlspecialchars($order['payment_method'] ?: 'N/A') ?> | Rs. <?= number_format((float) $order['total_amount'], 2) ?></span></div>
                                <div class="detail"><strong>Route age</strong><span><?= max(0, (int) $order['route_age_minutes']) ?> mins active</span></div>
                                <div class="detail"><strong>Proof / attempts</strong><span><?= (int) $order['has_proof'] === 1 ? 'POD captured' : 'POD pending' ?> | <?= (int) $order['attempt_count'] ?> attempts</span></div>
                                <?php if ((string)$order['delivery_status'] === 'Out for Delivery'): ?>
                                <div class="detail">
                                    <strong>Delivery OTP</strong>
                                    <span>
                                        <?php if ($otpCode !== ''): ?>
                                            <span class="otp-code"><?= htmlspecialchars($otpCode) ?></span>
                                            <span class="otp-meta">Status: <?= htmlspecialchars($otpStatus !== '' ? $otpStatus : 'Pending') ?><?= $otpExpiryLabel !== '' ? ' | Expires: ' . htmlspecialchars($otpExpiryLabel) : '' ?> | Resends Left: <?= (int) $otpResendLeft ?></span>
                                        <?php else: ?>
                                            OTP not generated yet. Use Send OTP.
                                        <?php endif; ?>
                                    </span>
                                </div>
                                <?php endif; ?>
                                <?php if (!empty($order['assignment_notes'])): ?><div class="detail"><strong>Dispatch notes</strong><span><?= htmlspecialchars($order['assignment_notes']) ?></span></div><?php endif; ?>
                            </div>
                            <div class="row">
                                <div class="card-actions">
                                    <?php if ((string) $order['delivery_status'] === 'Assigned'): ?>
                                        <form method="post"><input type="hidden" name="staff_id" value="<?= (int) $staffId ?>"><input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>"><button type="submit" name="start_delivery" value="1" class="btn btn-accent">Start Delivery Trip</button></form>
                                    <?php endif; ?>
                                    <?php if ((string) $order['delivery_status'] === 'Out for Delivery'): ?>
                                        <button type="button" class="btn btn-primary" data-order-id="<?= (int) $order['id'] ?>" data-order-number="<?= htmlspecialchars($displayOrderNumber, ENT_QUOTES) ?>" data-customer-name="<?= htmlspecialchars((string) $order['customer_name'], ENT_QUOTES) ?>" data-customer-phone="<?= htmlspecialchars((string) $order['customer_phone'], ENT_QUOTES) ?>" data-address="<?= htmlspecialchars((string) $order['address'], ENT_QUOTES) ?>" onclick="openProofModal(this)">Complete With POD</button>
                                        <?php if (!empty($order['customer_phone'])): ?>
                                            <a href="tel:<?= htmlspecialchars((string)$order['customer_phone']) ?>" class="btn btn-secondary">Call Customer</a>
                                        <?php endif; ?>
                                        <?php if ($otpCode !== ''): ?>
                                            <button type="button" class="btn btn-secondary" onclick="copyOtpToClipboard('<?= htmlspecialchars($otpCode, ENT_QUOTES) ?>')">Copy OTP</button>
                                        <?php endif; ?>
                                        <?php if ($otpCode === ''): ?>
                                            <form method="post">
                                                <input type="hidden" name="staff_id" value="<?= (int) $staffId ?>">
                                                <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                                                <input type="hidden" name="otp_action" value="send">
                                                <button type="submit" name="resend_delivery_otp" value="1" class="btn btn-accent">Send OTP</button>
                                            </form>
                                        <?php elseif ($otpResendLeft > 0): ?>
                                            <form method="post">
                                                <input type="hidden" name="staff_id" value="<?= (int) $staffId ?>">
                                                <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                                                <input type="hidden" name="otp_action" value="resend">
                                                <button type="submit" name="resend_delivery_otp" value="1" class="btn btn-accent">Resend OTP (<?= (int) $otpResendLeft ?> left)</button>
                                            </form>
                                        <?php else: ?>
                                            <button type="button" class="btn btn-secondary" disabled>Resend Limit Reached</button>
                                        <?php endif; ?>
                                        <button type="button" class="btn btn-danger" data-order-id="<?= (int) $order['id'] ?>" data-order-number="<?= htmlspecialchars($displayOrderNumber, ENT_QUOTES) ?>" data-next-attempt="<?= (int) $order['next_attempt_number'] ?>" data-customer-name="<?= htmlspecialchars((string) $order['customer_name'], ENT_QUOTES) ?>" data-address="<?= htmlspecialchars((string) $order['address'], ENT_QUOTES) ?>" onclick="openAttemptModal(this)">Log Failed Attempt</button>
                                    <?php endif; ?>
                                    <?php if ($mapUrl !== ''): ?>
                                        <button
                                            type="button"
                                            class="btn btn-secondary"
                                            data-dest-lat="<?= htmlspecialchars((string)($order['latitude'] ?? ''), ENT_QUOTES) ?>"
                                            data-dest-lng="<?= htmlspecialchars((string)($order['longitude'] ?? ''), ENT_QUOTES) ?>"
                                            data-dest-query="<?= htmlspecialchars($destinationQuery, ENT_QUOTES) ?>"
                                            data-fallback-map-url="<?= htmlspecialchars($mapUrl, ENT_QUOTES) ?>"
                                            onclick="openRouteFromCurrentLocation(this)">
                                            Route From My Location
                                        </button>
                                    <?php endif; ?>
                                </div>
                                <div class="card-actions">
                                    <a href="proof_of_delivery.php?staff_id=<?= (int) $staffId ?>" class="btn btn-secondary">POD Audit</a>
                                    <a href="delivery_attempts.php?staff_id=<?= (int) $staffId ?>" class="btn btn-secondary">Attempts Audit</a>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </article>
    </section>

    <section class="panel">
        <div class="head"><div><h2>Closed Orders and Exceptions</h2><p class="muted">Recent completed, failed, or returned orders for this rider.</p></div><div class="card-actions"><a href="delivery_logs.php?staff_id=<?= (int) $staffId ?>" class="btn btn-secondary">Audit Logs</a><a href="cod_collections.php?staff_id=<?= (int) $staffId ?>" class="btn btn-secondary">COD Reconciliation</a></div></div>
        <?php if (empty($history)): ?>
            <div class="empty">No completed or exception orders found yet.</div>
        <?php else: ?>
            <table>
                <thead><tr><th>Order</th><th>Status</th><th>Customer</th><th>Payment</th><th>Proof / Attempt</th><th>Closed At</th></tr></thead>
                <tbody>
                    <?php foreach ($history as $item): $historyClass = strtolower(str_replace(' ', '-', (string) $item['delivery_status']));
                        $historyOrderNumber = function_exists('mhnz_resolve_order_number')
                            ? mhnz_resolve_order_number((int) $item['id'], $item['created_at'] ?? null, $item['order_number'] ?? null)
                            : generate_order_number((int) $item['id'], $item['created_at'] ?? null);
                    ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($historyOrderNumber) ?></strong><br><small><?= htmlspecialchars($item['address']) ?></small></td>
                            <td><span class="status status-<?= htmlspecialchars($historyClass) ?>"><?= htmlspecialchars((string) $item['delivery_status']) ?></span></td>
                            <td><?= htmlspecialchars((string) $item['customer_name']) ?></td>
                            <td><?= htmlspecialchars((string) ($item['payment_method'] ?: 'N/A')) ?> | Rs. <?= number_format((float) $item['total_amount'], 2) ?></td>
                            <td><?php if ((string) $item['delivery_status'] === 'Delivered'): ?><?= $item['proof_logged_at'] ? 'POD captured' : 'Proof missing' ?><?php else: ?><?= htmlspecialchars((string) ($item['last_attempt_status'] ?: 'No attempt detail')) ?><?php endif; ?></td>
                            <td><?= htmlspecialchars((string) ($item['delivery_completed_at'] ?: 'Not closed')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>
</div>

<div id="proofModal" class="modal"><div class="modal-box modal-box--compact">
    <div class="row"><h3>Complete Delivery With POD</h3><button type="button" class="btn btn-secondary" onclick="closeModal('proofModal')">Close</button></div>
    <p class="muted" id="proofSummary" style="margin:10px 0 16px">Enter customer OTP to complete delivery.</p>
    <form method="post" enctype="multipart/form-data">
        <input type="hidden" name="staff_id" value="<?= (int) $staffId ?>"><input type="hidden" name="submit_proof" value="1">
        <input type="hidden" name="receiver_relation" value="Self">
        <input type="hidden" name="receiver_name" value="">
        <input type="hidden" name="receiver_phone" value="">
        <input type="hidden" name="location_lat" value="">
        <input type="hidden" name="location_lng" value="">
        <div class="form-grid form-grid--compact">
            <div class="group"><label for="proof_order_id">Order ID</label><input type="number" id="proof_order_id" name="order_id" readonly required></div>
            <div class="group"><label for="proof_otp">Delivery OTP *</label><input type="text" id="proof_otp" name="delivery_otp" maxlength="6" pattern="[0-9]{6}" inputmode="numeric" placeholder="Enter customer OTP" required></div>
            <div class="group full"><label for="proof_notes">Delivery Notes (optional)</label><textarea id="proof_notes" name="delivery_notes" placeholder="Optional notes"></textarea></div>
            <div class="group full"><label>If the OTP is valid, the order will be marked as Delivered immediately.</label></div>
        </div>
        <div class="actions"><button type="button" class="btn btn-secondary" onclick="closeModal('proofModal')">Cancel</button><button type="submit" class="btn btn-primary">Mark Delivered</button></div>
    </form>
</div></div>

<div id="attemptModal" class="modal"><div class="modal-box">
    <div class="row"><h3>Log Failed Delivery Attempt</h3><button type="button" class="btn btn-secondary" onclick="closeModal('attemptModal')">Close</button></div>
    <p class="muted" id="attemptSummary" style="margin:10px 0 18px">Record the reason, customer feedback, and retry plan.</p>
    <form method="post">
        <input type="hidden" name="staff_id" value="<?= (int) $staffId ?>"><input type="hidden" name="log_attempt" value="1">
        <div class="form-grid">
            <div class="group"><label for="attempt_order_id">Order ID</label><input type="number" id="attempt_order_id" name="order_id" readonly required></div>
            <div class="group"><label for="attempt_number">Attempt Number</label><input type="number" id="attempt_number" name="attempt_number" min="1" readonly required></div>
            <div class="group"><label for="attempt_status">Attempt Status</label><select id="attempt_status" name="status" required><option value="">Choose a reason</option><option value="Customer Not Available">Customer Not Available</option><option value="Wrong Address">Wrong Address</option><option value="Payment Issue">Payment Issue</option><option value="Refused">Refused</option><option value="Cancelled">Cancelled</option><option value="Failed">Failed</option></select></div>
            <div class="group"><label for="attempt_next">Next Attempt Date</label><input type="date" id="attempt_next" name="next_attempt_date"></div>
            <div class="group"><label for="attempt_lat">Latitude</label><input type="text" id="attempt_lat" name="location_lat" placeholder="Optional latitude"></div>
            <div class="group"><label for="attempt_lng">Longitude</label><input type="text" id="attempt_lng" name="location_lng" placeholder="Optional longitude"></div>
            <div class="group full"><label for="attempt_reason">Failure Reason</label><textarea id="attempt_reason" name="failure_reason" placeholder="Door locked, unreachable number, address mismatch, payment refused, etc."></textarea></div>
            <div class="group full"><label for="attempt_feedback">Customer Feedback</label><textarea id="attempt_feedback" name="customer_feedback" placeholder="Retry time, landmark, or special instruction."></textarea></div>
        </div>
        <div class="actions"><button type="button" class="btn btn-secondary" onclick="closeModal('attemptModal')">Cancel</button><button type="submit" class="btn btn-danger">Save Failed Attempt</button></div>
    </form>
</div></div>

<script>
function copyOtpToClipboard(otp){
    if (!otp) { return; }
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(otp).then(function(){
            alert('OTP copied: ' + otp);
        }).catch(function(){
            alert('OTP: ' + otp);
        });
    } else {
        alert('OTP: ' + otp);
    }
}

function openRouteFromCurrentLocation(button){
    var destLat = (button.dataset.destLat || '').trim();
    var destLng = (button.dataset.destLng || '').trim();
    var destQuery = (button.dataset.destQuery || '').trim();
    var fallbackMapUrl = (button.dataset.fallbackMapUrl || '').trim();

    function openFallback(){
        if (fallbackMapUrl !== '') {
            window.open(fallbackMapUrl, '_blank', 'noopener');
        } else if (destQuery !== '') {
            window.open('https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(destQuery), '_blank', 'noopener');
        } else {
            alert('Destination location is not available for this order.');
        }
    }

    if (!navigator.geolocation) {
        openFallback();
        return;
    }

    navigator.geolocation.getCurrentPosition(function(position){
        var origin = position.coords.latitude + ',' + position.coords.longitude;
        var destination = '';

        if (destLat !== '' && destLng !== '') {
            destination = destLat + ',' + destLng;
        } else if (destQuery !== '') {
            destination = destQuery;
        }

        if (destination === '') {
            openFallback();
            return;
        }

        var routeUrl = 'https://www.google.com/maps/dir/?api=1&origin=' + encodeURIComponent(origin) + '&destination=' + encodeURIComponent(destination) + '&travelmode=driving';
        window.open(routeUrl, '_blank', 'noopener');
    }, function(){
        openFallback();
    }, {enableHighAccuracy:true, timeout:10000, maximumAge:15000});
}

function openProofModal(button){var displayOrderNumber=(button.dataset.orderNumber||('#'+button.dataset.orderId)).trim();document.getElementById('proof_order_id').value=button.dataset.orderId;document.getElementById('proofSummary').textContent='Order '+displayOrderNumber+' | '+button.dataset.customerName+' | '+button.dataset.customerPhone;document.getElementById('proof_otp').value='';document.getElementById('proof_notes').value='';document.getElementById('proofModal').style.display='block';}
function openAttemptModal(button){var displayOrderNumber=(button.dataset.orderNumber||('#'+button.dataset.orderId)).trim();document.getElementById('attempt_order_id').value=button.dataset.orderId;document.getElementById('attempt_number').value=button.dataset.nextAttempt;document.getElementById('attemptSummary').textContent='Order '+displayOrderNumber+' | '+button.dataset.customerName+' | '+button.dataset.address;document.getElementById('attemptModal').style.display='block';}
function closeModal(modalId){document.getElementById(modalId).style.display='none';}
window.addEventListener('click',function(event){['proofModal','attemptModal'].forEach(function(id){var modal=document.getElementById(id);if(event.target===modal){modal.style.display='none';}});});
</script>

<?php require_once __DIR__ . '/../location/footer.php'; ?>
<style>
    /* ================= MOBILE OPTIMIZATION ================= */
html, body {
    max-width: 100%;
    overflow-x: hidden;
}

*, *::before, *::after {
    box-sizing: border-box;
}

img, table, input, select, textarea, button {
    max-width: 100%;
}

@media (max-width: 820px) {
    .lm-topbar {
        padding: 8px 12px;
        gap: 10px;
    }

    .lm-brand {
        min-width: 0;
        padding: 4px 10px;
    }

    .lm-brand img {
        height: 38px;
    }

    .lm-nav a {
        margin-left: 8px;
        padding: 6px 10px;
        font-size: 16px;
    }

    .menu-dots {
        font-size: 24px;
        padding: 4px 8px;
    }

    .lm-wrapper,
    .page-container {
        width: 100%;
        max-width: 100%;
        min-width: 0;
    }

    .lm-wrapper {
        padding: 0 10px;
    }

    .page-container {
        padding: 0;
        margin: 0;
    }

    .mhz-page-actions {
        margin: 12px 0 10px;
    }

    .mhz-auto-back-link {
        width: 100%;
        justify-content: center;
        text-align: center;
        padding: 10px 14px;
    }

    .console {
        width: 100%;
        max-width: 100%;
        gap: 16px;
        padding: 10px;
        margin: 0;
    }

    .pickers,
    .grid {
        grid-template-columns: minmax(0, 1fr);
    }

    .rules {
        grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
    }

    .head,
    .card-head {
        align-items: flex-start;
    }

    .picker,
    .card,
    .panel,
    .hero,
    .metric,
    .modal-box {
        min-width: 0;
        width: 100%;
    }

    .detail span,
    .muted,
    .otp-meta,
    td,
    .group label {
        overflow-wrap: anywhere;
        word-break: break-word;
    }

    .btn {
        white-space: normal;
        text-align: center;
        line-height: 1.35;
    }
}

@media (max-width: 600px) {

    body {
        font-size: 13px;
    }

    .lm-topbar {
        padding: 8px 10px;
        min-height: 64px;
        height: auto;
    }

    .lm-brand {
        padding: 4px 8px;
        border-radius: 6px;
    }

    .lm-brand img {
        height: 30px;
    }

    .lm-nav a {
        margin-left: 6px;
        padding: 6px 8px;
        font-size: 13px;
        border-radius: 8px;
    }

    .menu-dots {
        font-size: 22px;
        padding: 4px 6px;
    }

    .dropdown-content {
        right: 0;
        left: auto;
        min-width: min(220px, calc(100vw - 24px));
        max-width: calc(100vw - 24px);
    }

    .lm-wrapper {
        margin-top: 74px;
        padding: 0 8px;
    }

    .mhz-page-actions {
        margin: 10px 0 8px;
    }

    .mhz-auto-back-link {
        padding: 9px 12px;
        font-size: 12px;
        border-radius: 10px;
    }

    .console {
        gap: 12px;
        padding: 0;
    }

    .hero, .panel, .picker, .card, .metric {
        padding: 14px;
        border-radius: 16px;
    }

    .hero h1 {
        font-size: 18px;
        line-height: 1.2;
    }

    .panel h2 {
        font-size: 16px;
        line-height: 1.25;
    }

    .card h3,
    .picker h3 {
        font-size: 15px;
        line-height: 1.25;
    }

    .muted {
        font-size: 12px;
        line-height: 1.45;
    }

    /* ===== METRICS ===== */
    .metrics {
        grid-template-columns: repeat(2, 1fr);
        gap: 10px;
    }

    .metric {
        padding: 12px;
    }

    .value {
        font-size: 20px;
    }

    .label {
        font-size: 11px;
    }

    .pickers,
    .grid,
    .rules {
        grid-template-columns: minmax(0, 1fr);
        gap: 10px;
    }

    .row,
    .head,
    .card-head,
    .card-actions,
    .actions {
        flex-direction: column;
        align-items: stretch;
        justify-content: flex-start;
    }

    .head > div,
    .card-head > h3,
    .card-head > div,
    .row > div {
        min-width: 0;
        width: 100%;
    }

    /* ===== BUTTONS ===== */
    .btn {
        width: 100%;
        padding: 9px 10px;
        font-size: 12px;
        border-radius: 8px;
    }

    .card-actions {
        flex-direction: column;
        width: 100%;
        gap: 8px;
    }

    .card-actions .btn,
    .card-actions form,
    .row form {
        width: 100%;
    }

    .card-actions form {
        display: grid;
        gap: 8px;
    }

    /* ===== CARD ===== */
    .card {
        padding: 12px;
        border-radius: 14px;
    }

    .details {
        gap: 6px;
    }

    .detail {
        grid-template-columns: 1fr;
        font-size: 12px;
        gap: 4px;
    }

    .detail strong {
        font-size: 12px;
    }

    .picker p,
    .card p {
        font-size: 12px;
        line-height: 1.45;
    }

    /* ===== STATUS BADGES ===== */
    .status, .pill {
        font-size: 11px;
        padding: 5px 8px;
        justify-content: center;
        width: 100%;
    }

    .picker .row .muted {
        font-size: 11px;
        text-align: left;
    }

    /* ===== OTP ===== */
    .otp-code {
        font-size: 12px;
        padding: 4px 8px;
    }

    .otp-meta {
        font-size: 10px;
    }

    /* ===== TABLE → MOBILE CARD ===== */
    table {
        display: block;
    }

    thead {
        display: none;
    }

    tbody, tr {
        display: block;
        width: 100%;
    }

    tr {
        background: #fff;
        margin-bottom: 10px;
        padding: 10px;
        border-radius: 10px;
        box-shadow: 0 2px 6px rgba(0,0,0,0.08);
    }

    td {
        display: block;
        padding: 5px 0;
        font-size: 12px;
    }

    td strong {
        font-size: 13px;
    }

    /* ===== MODAL ===== */
    .modal-box {
        padding: 14px;
        border-radius: 14px;
        margin: 8px auto;
    }

    .form-grid {
        grid-template-columns: 1fr;
        gap: 10px;
    }

    .group input,
    .group select,
    .group textarea {
        font-size: 13px;
        padding: 9px;
    }

    .actions {
        flex-direction: column;
    }

    .actions .btn {
        width: 100%;
    }

    .group input,
    .group select,
    .group textarea,
    select[name="reject_reason"] {
        min-width: 0;
    }

}

/* EXTRA SMALL DEVICES (300px–400px) */
@media (max-width: 400px) {

    body {
        font-size: 12px;
    }

    .lm-topbar {
        padding: 6px 8px;
        min-height: 58px;
    }

    .lm-brand {
        padding: 3px 6px;
        max-width: 46%;
    }

    .lm-brand img {
        height: 24px;
    }

    .lm-nav a {
        margin-left: 4px;
        padding: 5px 6px;
        font-size: 11px;
    }

    .menu-dots {
        font-size: 20px;
        padding: 2px 4px;
    }

    .dropdown-content {
        top: 42px;
        min-width: min(200px, calc(100vw - 16px));
        max-width: calc(100vw - 16px);
    }

    .lm-wrapper {
        margin-top: 66px;
        padding: 0 6px;
    }

    .mhz-auto-back-link {
        padding: 8px 10px;
        font-size: 11px;
    }

    .console {
        gap: 10px;
        padding: 0;
    }

    .hero, .panel, .picker, .card, .metric {
        padding: 10px;
        border-radius: 12px;
    }

    .hero h1 {
        font-size: 16px;
    }

    .panel h2 {
        font-size: 14px;
    }

    .picker h3,
    .card h3 {
        font-size: 13px;
    }

    .value {
        font-size: 17px;
    }

    .btn {
        font-size: 10.5px;
        padding: 8px 8px;
    }

    .muted,
    .picker p,
    .card p,
    .detail,
    td,
    .group input,
    .group select,
    .group textarea {
        font-size: 12px;
    }

    .rule,
    .pill,
    .status {
        font-size: 11px;
        padding: 5px 7px;
    }

    .metrics {
        grid-template-columns: 1fr;
        gap: 8px;
    }

    .label,
    .otp-meta {
        font-size: 10px;
    }

    .otp-code {
        font-size: 11px;
        padding: 4px 7px;
    }

    .modal {
        padding: 10px;
    }

    .modal-box {
        padding: 10px;
        border-radius: 12px;
    }

}

@media (max-width: 360px) {
    .lm-topbar {
        display: grid;
        grid-template-columns: minmax(0, 1fr) auto;
        align-items: center;
        overflow: hidden;
    }

    .lm-brand {
        min-width: 0;
        max-width: calc(100vw - 72px);
    }

    .lm-nav {
        min-width: 0;
        display: flex;
        align-items: center;
        justify-content: flex-end;
        gap: 4px;
    }
    .metrics,
    .rules
     {
        grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
        gap: 8px;
    }

    .lm-nav a {
        margin-left: 0;
        min-width: 42px;
        width: 42px;
        padding: 6px 4px;
        font-size: 0;
        overflow: hidden;
    }

    .lm-nav a::before {
        content: 'Dash';
        font-size: 9px;
        font-weight: 700;
        line-height: 1;
    }

    .menu-dropdown {
        flex: 0 0 auto;
    }

    .dropdown-content a {
        font-size: 11px;
        padding: 10px 12px;
    }

    .page-container,
    .console,
    .pickers,
    .grid,
    .stack,
    .rules,
    .row,
    .card-actions,
    .head,
    .card-head,
    .details,
    .detail,
    .modal-box,
    .form-grid {
        width: 100%;
        max-width: 100%;
        min-width: 0;
    }

    .hero,
    .panel,
    .picker,
    .card,
    .metric {
        overflow: hidden;
    }

    .hero,
    .panel,
    .picker,
    .card,
    .metric,
    .modal-box {
        padding: 8px;
        border-radius: 10px;
    }

    .hero h1 {
        font-size: 19px;
    }

    .panel h2,
    .picker h3,
    .card h3 {
        font-size: 15px;
        line-height: 1.2;
    }

    .muted,
    .picker p,
    .card p,
    .detail,
    .detail strong,
    td,
    td strong,
    .group label,
    .group input,
    .group select,
    .group textarea {
        font-size: 14px;
        line-height: 1.35;
    }

    .rule,
    .pill,
    .status,
    .btn,
    .mhz-auto-back-link {
        width: 100%;
        max-width: 100%;
        overflow-wrap: anywhere;
        word-break: break-word;
    }

    .rule,
    .pill,
    .status {
        font-size: 11px;
        padding: 4px 6px;
    }

    .btn {
        font-size: 12.5px;
        padding: 7px 6px;
        border-radius: 7px;
    }

    .value {
        font-size: 14px;
    }

    .label,
    .otp-meta {
        font-size: 14px;
    }

    .otp-code {
        font-size: 10px;
        padding: 3px 6px;
    }

    .metrics {
        grid-template-columns: 1fr;
        gap: 6px;
    }

    .rules,
    .pickers,
    .grid {
        gap: 8px;
    }

    .console {
        gap: 8px;
    }
}
</style>