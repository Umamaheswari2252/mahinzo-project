<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/cancel_policy.php';
require_once __DIR__ . '/includes/sms_config.php';
require_once __DIR__ . '/includes/refund_service.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

if (!function_exists('mhnz_frontend_cancel_redirect')) {
    function mhnz_frontend_cancel_redirect($orderId, array $params = [], bool $isEmbed = false): void
    {
        $base = $orderId > 0
            ? 'order-details.php?order_id=' . (int) $orderId
            : 'orders.php';

        if ($isEmbed) {
            $params['embed'] = '1';
        }

        $query = http_build_query($params);
        if ($query !== '') {
            $base .= ($orderId > 0 ? '&' : '?') . $query;
        }

        header('Location: ' . $base);
        exit;
    }
}

if (!function_exists('mhnz_customer_cancel_allowed')) {
    function mhnz_customer_cancel_allowed($stage, $rawStatus = null): bool
    {
        $stage = mhnz_normalize_order_status($stage);
        $rawStatus = $rawStatus !== null ? mhnz_normalize_order_status($rawStatus) : $stage;

        return !in_array($stage, ['processing', 'out_for_delivery', 'delivered', 'cancelled', 'returned'], true)
            && !in_array($rawStatus, ['processing', 'packed', 'shipped', 'out_for_delivery', 'delivered', 'cancelled', 'returned'], true);
    }
}

$userId = (int) $_SESSION['user_id'];
$orderId = (int) ($_POST['order_id'] ?? $_GET['order_id'] ?? 0);
$itemId = (int) ($_POST['item_id'] ?? $_GET['item_id'] ?? 0);
$is_embed = (isset($_REQUEST['embed']) && $_REQUEST['embed'] === '1')
    || (($_SERVER['HTTP_SEC_FETCH_DEST'] ?? '') === 'iframe');

if ($orderId <= 0 || $itemId <= 0) {
    mhnz_frontend_cancel_redirect(0, ['error' => 'invalid_request'], $is_embed);
}

try {
    $stmt = $pdo->prepare("
        SELECT
            oi.*,
            o.user_id,
            o.order_status,
            o.delivery_status,
            o.customer_name,
            o.total_amount AS order_total_amount,
            o.customer_phone,
            o.created_at
        FROM order_items oi
        INNER JOIN orders o ON o.id = oi.order_id
        WHERE oi.id = ?
          AND oi.order_id = ?
          AND o.user_id = ?
        LIMIT 1
    ");
    $stmt->execute([$itemId, $orderId, $userId]);
    $item = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$item) {
        mhnz_frontend_cancel_redirect($orderId, ['error' => 'item_not_found'], $is_embed);
    }

    $trackingStage = mhnz_get_tracking_stage($item);
    if ($trackingStage === 'cancelled') {
        mhnz_frontend_cancel_redirect($orderId, ['error' => 'already_cancelled'], $is_embed);
    }

    if (!mhnz_customer_cancel_allowed($trackingStage, $item['order_status'] ?? null)) {
        mhnz_frontend_cancel_redirect($orderId, ['error' => 'not_allowed'], $is_embed);
    }

    $cancelEligibility = mhnz_get_cancel_eligibility($pdo, $userId, $item);
    if (empty($cancelEligibility['can_cancel'])) {
        mhnz_frontend_cancel_redirect($orderId, ['error' => 'cancel_limit_exceeded'], $is_embed);
    }

    if ((int) ($item['is_cancelled'] ?? 0) === 1) {
        mhnz_frontend_cancel_redirect($orderId, ['error' => 'item_already_cancelled'], $is_embed);
    }

    $oldStatus = mhnz_normalize_order_status($item['order_status'] ?? 'pending');
    $customerName = $_SESSION['user_name'] ?? $_SESSION['customer_name'] ?? ($item['customer_name'] ?? 'Customer');
    $productLabel = trim((string) ($item['product_name'] ?? 'Product'));
    $variantLabel = trim((string) ($item['variant_name'] ?? ''));
    if ($variantLabel !== '' && strtoupper($variantLabel) !== 'SYSTEM') {
        $productLabel .= ' (' . $variantLabel . ')';
    }

    mhnz_ensure_order_item_inventory_columns($pdo);
    $pdo->beginTransaction();

    $pdo->prepare("
        UPDATE order_items
        SET is_cancelled = 1
        WHERE id = ?
    ")->execute([$itemId]);

    mhnz_restore_order_item_inventory($pdo, $itemId);

    $totalStmt = $pdo->prepare("
        SELECT COALESCE(SUM(COALESCE(total_amount, price * qty)), 0)
        FROM order_items
        WHERE order_id = ?
          AND COALESCE(is_cancelled, 0) = 0
    ");
    $totalStmt->execute([$orderId]);
    $remainingTotal = (float) $totalStmt->fetchColumn();

    $countStmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM order_items
        WHERE order_id = ?
          AND COALESCE(is_cancelled, 0) = 0
    ");
    $countStmt->execute([$orderId]);
    $remainingActiveItems = (int) $countStmt->fetchColumn();

    if ($remainingActiveItems === 0) {
        $note = 'Customer cancelled the last active item from order details.';

        $refundAmount = (float) ($item['order_total_amount'] ?? 0);
        $refundInitiated = $refundAmount > 0 ? 1 : 0;
        $refundCompleted = ($refundAmount > 0 && (($cancelEligibility['refund_speed'] ?? 'delayed') === 'instant')) ? 1 : 0;

        $pdo->prepare("
            UPDATE orders
            SET order_status = 'cancelled',
                delivery_status = 'Pending',
                total_amount = 0,
                updated_at = CURRENT_TIMESTAMP,
                cancelled_at = COALESCE(cancelled_at, CURRENT_TIMESTAMP),
                delivery_completed_at = NULL,
                delivery_staff_id = NULL,
                delivery_staff_name = NULL,
                delivery_assigned_at = NULL,
                assigned_at = NULL
            WHERE id = ?
        ")->execute([$orderId]);

        try {
            $tableCheck = $pdo->query("SHOW TABLES LIKE 'order_cancellations'");
            if ($tableCheck->rowCount() > 0) {
                $cancelInsert = $pdo->prepare("
                    INSERT INTO order_cancellations
                    (order_id, cancelled_by, cancelled_by_id, cancelled_by_name, cancellation_reason, reason, cancellation_category, reason_category, refund_eligible, refund_amount, refund_initiated, refund_completed, cancelled_at, admin_notes, created_at)
                    VALUES (?, 'Customer', ?, ?, ?, ?, 'Customer Changed Mind', 'changed_mind', ?, ?, ?, ?, CURRENT_TIMESTAMP, 'Cancelled by customer', CURRENT_TIMESTAMP)
                ");
                $cancelInsert->execute([
                    $orderId,
                    $userId,
                    $customerName,
                    $note,
                    $note,
                    $refundAmount > 0 ? 1 : 0,
                    $refundAmount,
                    $refundInitiated,
                    $refundCompleted
                ]);
            }
        } catch (PDOException $e) {
            // Continue even if cancellation history cannot be recorded.
        }

        mhnz_close_active_assignments($pdo, $orderId, 'Order cancelled after all items were cancelled by customer');

        if ($oldStatus !== 'cancelled') {
            mhnz_record_status_history(
                $pdo,
                $orderId,
                $oldStatus,
                'cancelled',
                'Customer cancellation',
                $note,
                'Customer',
                $userId,
                $customerName
            );
        }

        mhnz_record_order_note($pdo, $orderId, $note, 'Customer', $userId, $customerName);
        mhnz_record_order_timeline($pdo, $orderId, 'cancellation', 'Order Cancelled', $note, $userId, $customerName);

        $successKey = (($cancelEligibility['refund_speed'] ?? 'delayed') === 'instant')
            ? 'order_cancelled_instant_refund'
            : 'order_cancelled_delayed_refund';
    } else {
        $note = 'Customer cancelled item: ' . $productLabel . '.';

        $pdo->prepare("
            UPDATE orders
            SET total_amount = ?,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = ?
        ")->execute([$remainingTotal, $orderId]);

        mhnz_record_order_note($pdo, $orderId, $note, 'Customer', $userId, $customerName);
        mhnz_record_order_timeline($pdo, $orderId, 'item_cancelled', 'Order Item Cancelled', $note, $userId, $customerName);

        $successKey = 'item_cancelled';
    }

    $pdo->commit();

    mhnz_record_cancel_history(
        $pdo,
        $userId,
        $orderId,
        (int) ($cancelEligibility['time_since_order_seconds'] ?? 0),
        (string) ($cancelEligibility['refund_type'] ?? 'refund'),
        (string) ($cancelEligibility['refund_speed'] ?? 'delayed'),
        $note
    );

    if (strpos($successKey, 'order_cancelled_') === 0) {
        $refundAmountForGateway = (float) ($item['order_total_amount'] ?? 0);
        $orderForRefund = [
            'id' => $orderId,
            'created_at' => $item['created_at'] ?? null,
            'order_number' => $item['order_number'] ?? null,
            'total_amount' => $item['order_total_amount'] ?? $refundAmountForGateway,
            'payment_status' => $item['payment_status'] ?? ($item['order_payment_status'] ?? ''),
            'payment_method' => $item['payment_method'] ?? ($item['order_payment_method'] ?? ''),
            'razorpay_payment_id' => $item['razorpay_payment_id'] ?? null,
            'razorpay_order_id' => $item['razorpay_order_id'] ?? null,
        ];

        try {
            $orderFetch = $pdo->prepare(
                "SELECT id, total_amount, payment_status, payment_method, razorpay_payment_id, razorpay_order_id
                 FROM orders
                 WHERE id = ?
                 LIMIT 1"
            );
            $orderFetch->execute([$orderId]);
            $dbOrder = $orderFetch->fetch(PDO::FETCH_ASSOC);
            if (is_array($dbOrder) && !empty($dbOrder)) {
                $orderForRefund = $dbOrder;
            }
        } catch (Throwable $e) {
            // Keep fallback order payload.
        }

        $refundResult = mhnz_process_phase2_refund(
            $pdo,
            $orderForRefund,
            $userId,
            $refundAmountForGateway,
            (string) ($cancelEligibility['refund_speed'] ?? 'delayed'),
            $note
        );

        if (!empty($refundResult['success']) && (($cancelEligibility['refund_speed'] ?? 'delayed') === 'instant')) {
            try {
                $pdo->prepare("UPDATE orders SET payment_status = 'refunded', updated_at = CURRENT_TIMESTAMP WHERE id = ?")
                    ->execute([$orderId]);
            } catch (Throwable $e) {
                // Ignore payment status update failures.
            }

            try {
                if (mhnz_table_exists($pdo, 'order_cancellations')) {
                    $pdo->prepare(
                        "UPDATE order_cancellations
                         SET refund_initiated = 1,
                             refund_completed = 1,
                             updated_at = CURRENT_TIMESTAMP
                         WHERE order_id = ?
                         ORDER BY id DESC
                         LIMIT 1"
                    )->execute([$orderId]);
                }
            } catch (Throwable $e) {
                // Ignore cancellation table sync failures.
            }
        }
    }

    $displayOrderNumber = function_exists('mhnz_resolve_order_number')
        ? mhnz_resolve_order_number((int) $orderId, $item['created_at'] ?? null, $item['order_number'] ?? null)
        : (string) $orderId;

    if (strpos($successKey, 'order_cancelled_') === 0 && !empty($cancelEligibility['send_refund_sms']) && !empty($item['customer_phone']) && function_exists('send_order_cancel_status_sms')) {
        $cleanPhone = preg_replace('/[^0-9]/', '', (string) $item['customer_phone']);
        if (strlen($cleanPhone) >= 10) {
            $smsRefundAmount = (float) ($item['order_total_amount'] ?? 0);
            send_order_cancel_status_sms(
                $cleanPhone,
                $displayOrderNumber,
                (string) $customerName,
                number_format($smsRefundAmount, 2, '.', ''),
                (string) ($cancelEligibility['refund_speed'] ?? 'delayed')
            );
        }
    }

    mhnz_frontend_cancel_redirect($orderId, ['success' => $successKey], $is_embed);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    mhnz_frontend_cancel_redirect($orderId, ['error' => 'failed'], $is_embed);
}
