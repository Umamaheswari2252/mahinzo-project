<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../frontend/includes/payment_config.php';
require_once __DIR__ . '/../frontend/includes/cancel_policy.php';
require_once __DIR__ . '/../frontend/includes/sms_config.php';

header('Content-Type: application/json');

$rawPayload = file_get_contents('php://input');
$signature = (string) ($_SERVER['HTTP_X_RAZORPAY_SIGNATURE'] ?? '');

if (!verifyRazorpayWebhookSignature($rawPayload ?: '', $signature)) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Invalid webhook signature']);
    exit;
}

$payload = json_decode($rawPayload ?: '', true);
if (!is_array($payload)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid JSON payload']);
    exit;
}

$event = (string) ($payload['event'] ?? '');
$entity = $payload['payload'] ?? [];

try {
    if ($event === 'refund.processed' || $event === 'refund.failed') {
        $refund = $entity['refund']['entity'] ?? [];
        $payment = $entity['payment']['entity'] ?? [];

        $gatewayRefundId = (string) ($refund['id'] ?? '');
        $gatewayPaymentId = (string) ($refund['payment_id'] ?? ($payment['id'] ?? ''));
        $refundStatus = strtolower((string) ($refund['status'] ?? ''));

        if ($gatewayRefundId === '' && $gatewayPaymentId === '') {
            throw new RuntimeException('Missing refund identifiers');
        }

        $pdo->beginTransaction();

        $refundRow = null;
        if ($gatewayRefundId !== '') {
            $stmt = $pdo->prepare(
                "SELECT * FROM order_refunds WHERE gateway_refund_id = ? ORDER BY id DESC LIMIT 1"
            );
            $stmt->execute([$gatewayRefundId]);
            $refundRow = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        }

        if (!$refundRow && $gatewayPaymentId !== '') {
            $stmt = $pdo->prepare(
                "SELECT * FROM order_refunds WHERE gateway_response LIKE ? ORDER BY id DESC LIMIT 1"
            );
            $stmt->execute(['%' . $gatewayPaymentId . '%']);
            $refundRow = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        }

        if ($refundRow) {
            $orderId = (int) $refundRow['order_id'];
            $isCompleted = ($event === 'refund.processed') || in_array($refundStatus, ['processed', 'completed'], true);
            $newStatus = $isCompleted ? 'completed' : 'failed';

            $upd = $pdo->prepare(
                "UPDATE order_refunds
                 SET status = ?,
                     completed_at = CASE WHEN ? = 'completed' THEN CURRENT_TIMESTAMP ELSE completed_at END,
                     rejected_at = CASE WHEN ? = 'failed' THEN CURRENT_TIMESTAMP ELSE rejected_at END,
                     gateway_response = ?,
                     updated_at = CURRENT_TIMESTAMP
                 WHERE id = ?"
            );
            $upd->execute([
                $newStatus,
                $newStatus,
                $newStatus,
                $rawPayload,
                (int) $refundRow['id'],
            ]);

            $tx = $pdo->prepare(
                "UPDATE payment_transactions
                 SET status = ?,
                     gateway_transaction_id = COALESCE(?, gateway_transaction_id),
                     gateway_response = ?,
                     error_message = CASE WHEN ? = 'failed' THEN 'Refund failed at gateway' ELSE NULL END,
                     updated_at = CURRENT_TIMESTAMP
                 WHERE order_id = ?
                   AND transaction_type = 'Refund'
                 ORDER BY id DESC
                 LIMIT 1"
            );
            $tx->execute([
                $isCompleted ? 'success' : 'failed',
                $gatewayRefundId !== '' ? $gatewayRefundId : null,
                $rawPayload,
                $newStatus,
                $orderId,
            ]);

            if ($isCompleted) {
                $pdo->prepare(
                    "UPDATE orders
                     SET payment_status = 'refunded',
                         refund_processed_at = COALESCE(refund_processed_at, CURRENT_TIMESTAMP),
                         updated_at = CURRENT_TIMESTAMP
                     WHERE id = ?"
                )->execute([$orderId]);

                $orderStmt = $pdo->prepare(
                    "SELECT customer_phone, customer_name, id, total_amount, created_at, order_number
                     FROM orders
                     WHERE id = ?
                     LIMIT 1"
                );
                $orderStmt->execute([$orderId]);
                $order = $orderStmt->fetch(PDO::FETCH_ASSOC);

                if ($order
                    && !empty($order['customer_phone'])
                    && function_exists('send_order_refund_completed_sms')
                    && function_exists('mhnz_should_send_refund_sms_for_order')
                    && mhnz_should_send_refund_sms_for_order($pdo, $orderId)
                ) {
                    $mobile = preg_replace('/[^0-9]/', '', (string) $order['customer_phone']);
                    if (strlen($mobile) >= 10) {
                        $displayOrderNumber = function_exists('mhnz_resolve_order_number')
                            ? mhnz_resolve_order_number((int) $orderId, $order['created_at'] ?? null, $order['order_number'] ?? null)
                            : (string) $orderId;
                        send_order_refund_completed_sms(
                            $mobile,
                            $displayOrderNumber,
                            (string) ($order['customer_name'] ?? 'Customer'),
                            number_format((float) ($order['total_amount'] ?? 0), 2, '.', '')
                        );
                    }
                }
            }
        }

        $pdo->commit();
    }

    echo json_encode(['success' => true, 'event' => $event]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    http_response_code(500);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
