<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../functions.php';
require_once __DIR__ . '/../includes/delivery_workflow.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$scanCode = trim((string)($_POST['scan_code'] ?? $_GET['scan_code'] ?? ''));
$returnTo = trim((string)($_POST['return_to'] ?? $_GET['return_to'] ?? 'godown_scan.php'));
if ($returnTo === '' || str_contains($returnTo, '://') || str_starts_with($returnTo, '/')) {
    $returnTo = 'godown_scan.php';
}

function mhnz_find_order_id_from_scan_code(PDO $pdo, string $scanCode): int
{
    if ($scanCode === '') {
        return 0;
    }

    if (preg_match('/^GDN-(\d+)$/i', $scanCode, $m)) {
        return (int)$m[1];
    }

    if (preg_match('/^MHNZ-\d{6}-(\d+)$/i', $scanCode, $m)) {
        $candidateId = (int)$m[1];
        if ($candidateId > 0) {
            $stmt = $pdo->prepare('SELECT id, created_at, order_number FROM orders WHERE id = ? LIMIT 1');
            $stmt->execute([$candidateId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $expected = strtoupper(generate_order_number((int)$row['id'], $row['created_at'] ?? null));
                $rawOrderNumber = strtoupper((string)($row['order_number'] ?? ''));
                $incoming = strtoupper($scanCode);
                if ($incoming === $expected || $incoming === $rawOrderNumber) {
                    return (int)$row['id'];
                }
            }
        }
    }

    if (preg_match('/^\d+$/', $scanCode)) {
        $candidateId = (int)$scanCode;
        if ($candidateId > 0) {
            $stmt = $pdo->prepare('SELECT id FROM orders WHERE id = ? LIMIT 1');
            $stmt->execute([$candidateId]);
            if ($stmt->fetchColumn()) {
                return $candidateId;
            }
        }
    }

    $stmt = $pdo->prepare('SELECT id FROM orders WHERE order_number = ? LIMIT 1');
    $stmt->execute([$scanCode]);
    return (int)($stmt->fetchColumn() ?: 0);
}

function mhnz_scan_ship_result(string $status, string $message, int $orderId = 0): void
{
    $isJson = isset($_SERVER['HTTP_ACCEPT']) && str_contains((string)$_SERVER['HTTP_ACCEPT'], 'application/json');
    if ($isJson) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'status' => $status,
            'message' => $message,
            'order_id' => $orderId,
        ]);
        exit;
    }

    $query = http_build_query([
        'status' => $status,
        'message' => $message,
        'order_id' => $orderId,
    ]);
    header('Location: godown_scan.php?' . $query);
    exit;
}

if ($scanCode === '') {
    mhnz_scan_ship_result('error', 'Please scan or enter a godown bill code.');
}

$orderId = mhnz_find_order_id_from_scan_code($pdo, $scanCode);
if ($orderId <= 0) {
    mhnz_scan_ship_result('error', 'Order not found for this scan code.');
}

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare('SELECT id, order_status, delivery_status FROM orders WHERE id = ? LIMIT 1 FOR UPDATE');
    $stmt->execute([$orderId]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$order) {
        $pdo->rollBack();
        mhnz_scan_ship_result('error', 'Order not found.', $orderId);
    }

    $oldStatus = mhnz_normalize_order_status($order['order_status'] ?? 'pending');
    $oldDeliveryStatus = mhnz_normalize_delivery_status($order['delivery_status'] ?? 'Pending');

    if (in_array($oldStatus, ['cancelled', 'returned', 'delivered'], true) || in_array($oldDeliveryStatus, ['Delivered', 'Returned'], true)) {
        $pdo->rollBack();
        mhnz_scan_ship_result('error', 'This order cannot be scanned for shipment now.', $orderId);
    }

    $alreadyScanned = in_array($oldStatus, ['packed', 'shipped', 'out_for_delivery'], true);
    $targetStatus = 'packed';

    // Keep the order in the dispatch-ready state that existing delivery assignment pages expect.
    $update = $pdo->prepare("UPDATE orders
        SET order_status = ?,
            shipped_at = COALESCE(shipped_at, CURRENT_TIMESTAMP),
            updated_at = CURRENT_TIMESTAMP
        WHERE id = ?");
    $update->execute([$targetStatus, $orderId]);

    $historyExists = (bool)$pdo->query("SHOW TABLES LIKE 'order_status_history'")->fetchColumn();
    if ($historyExists && $oldStatus !== $targetStatus && function_exists('mhnz_record_status_history')) {
        mhnz_record_status_history(
            $pdo,
            $orderId,
            $oldStatus,
            $targetStatus,
            'Godown bill barcode scan',
            'Warehouse scan completed',
            'System',
            null,
            'Godown Scan'
        );
    }

    if (function_exists('mhnz_record_order_note')) {
        $noteText = $alreadyScanned
            ? 'Godown bill re-scanned. Customer-facing status remains Shipped.'
            : 'Godown bill scanned. Customer-facing status now shows Shipped.';
        mhnz_record_order_note($pdo, $orderId, $noteText, 'Delivery', null, 'Godown Scan');
    }

    if (function_exists('mhnz_record_order_timeline')) {
        $timelineText = $alreadyScanned
            ? 'Godown bill re-scanned and shipment readiness confirmed.'
            : 'Godown bill scanned and the order is ready for dispatch.';
        mhnz_record_order_timeline($pdo, $orderId, 'shipment', 'Godown Bill Scanned', $timelineText, null, 'Godown Scan');
    }

    $pdo->commit();
    
    // Log the action
    if (function_exists('log_action')) {
        log_action(
            $pdo,
            'order',
            'godown_bill_scanned',
            $orderId,
            [
                'scan_code' => $scanCode,
                'old_status' => $oldStatus,
                'new_status' => $targetStatus,
                'delivery_status' => $oldDeliveryStatus,
                'source' => 'Godown Scan',
            ]
        );
    }
    
    $successMessage = $alreadyScanned
        ? 'Order already scanned. Customer-facing status is already Shipped.'
        : 'Order scanned successfully. Customer-facing status updated to Shipped.';
    mhnz_scan_ship_result('success', $successMessage, $orderId);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('godown_scan_ship failed for order #' . $orderId . ': ' . $e->getMessage());
    mhnz_scan_ship_result('error', 'Unable to mark shipped right now. Please try again.', $orderId);
}
