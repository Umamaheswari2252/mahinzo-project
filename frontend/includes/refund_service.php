<?php

if (!function_exists('mhnz_table_exists')) {
    function mhnz_table_exists(PDO $pdo, string $tableName): bool
    {
        try {
            $stmt = $pdo->prepare("SHOW TABLES LIKE ?");
            $stmt->execute([$tableName]);
            return (bool) $stmt->fetchColumn();
        } catch (Throwable $e) {
            return false;
        }
    }
}

if (!function_exists('mhnz_generate_refund_number')) {
    function mhnz_generate_refund_number(): string
    {
        return 'REF' . date('YmdHis') . mt_rand(1000, 9999);
    }
}

if (!function_exists('mhnz_attempt_razorpay_refund')) {
    function mhnz_attempt_razorpay_refund(array $order, float $refundAmount, string $reason): array
    {
        $paymentId = trim((string) ($order['razorpay_payment_id'] ?? ''));
        $orderId = (int) ($order['id'] ?? 0);

        if ($paymentId === '') {
            return [
                'attempted' => false,
                'success' => false,
                'mode' => 'manual',
                'message' => 'No Razorpay payment id available',
            ];
        }

        try {
            require_once __DIR__ . '/payment_config.php';

            if (!function_exists('getRazorpayInstance')) {
                return [
                    'attempted' => false,
                    'success' => false,
                    'mode' => 'manual',
                    'message' => 'Razorpay helper not available',
                ];
            }

            $api = getRazorpayInstance();
            if (!$api) {
                return [
                    'attempted' => true,
                    'success' => false,
                    'mode' => 'manual',
                    'message' => 'Razorpay init failed',
                ];
            }

            $payment = $api->payment->fetch($paymentId);
            $paymentStatus = strtolower((string) ($payment['status'] ?? ''));

            $mode = $paymentStatus === 'authorized' ? 'void' : 'refund';
            $amountPaise = (int) round(max(0, $refundAmount) * 100);
            if ($amountPaise <= 0) {
                return [
                    'attempted' => false,
                    'success' => false,
                    'mode' => 'manual',
                    'message' => 'Refund amount is zero',
                ];
            }

            if ($paymentStatus === 'authorized') {
                // For uncaptured payments, capture then refund gives close-to-instant reversal behavior.
                try {
                    $captureAmount = (int) round(max(0, (float) ($order['total_amount'] ?? $refundAmount)) * 100);
                    if ($captureAmount > 0) {
                        $payment->capture(['amount' => $captureAmount, 'currency' => 'INR']);
                    }
                } catch (Throwable $captureError) {
                    // Continue; refund attempt below may still succeed if already captured.
                }
            }

            $refund = $api->payment->fetch($paymentId)->refund([
                'amount' => $amountPaise,
                'speed' => 'optimum',
                'notes' => [
                    'order_id' => (string) $orderId,
                    'reason' => mb_substr($reason, 0, 120),
                ],
            ]);

            $refundId = (string) ($refund['id'] ?? '');
            $refundStatus = strtolower((string) ($refund['status'] ?? 'processed'));

            return [
                'attempted' => true,
                'success' => $refundId !== '',
                'mode' => $mode,
                'message' => $refundId !== '' ? 'Gateway refund initiated' : 'Gateway refund response missing id',
                'gateway_refund_id' => $refundId !== '' ? $refundId : null,
                'gateway_status' => $refundStatus,
                'gateway_response' => json_encode($refund),
            ];
        } catch (Throwable $e) {
            return [
                'attempted' => true,
                'success' => false,
                'mode' => 'manual',
                'message' => $e->getMessage(),
            ];
        }
    }
}

if (!function_exists('mhnz_store_refund_record')) {
    function mhnz_store_refund_record(
        PDO $pdo,
        array $order,
        int $userId,
        float $refundAmount,
        string $refundSpeed,
        string $reason,
        array $gatewayResult
    ): void {
        if (!mhnz_table_exists($pdo, 'order_refunds')) {
            return;
        }

        $status = !empty($gatewayResult['success']) ? 'processing' : 'pending';
        $method = !empty($gatewayResult['mode']) ? (string) $gatewayResult['mode'] : 'refund';
        $refundNumber = mhnz_generate_refund_number();

        $stmt = $pdo->prepare(
            "INSERT INTO order_refunds
            (refund_number, order_id, refund_type, refund_amount, original_amount, refund_method, reason, reason_category, status, requested_by, requested_at, gateway_refund_id, gateway_response, admin_notes, customer_note)
            VALUES (?, ?, 'full', ?, ?, ?, ?, 'Customer Request', ?, ?, CURRENT_TIMESTAMP, ?, ?, ?, ?)"
        );

        $gatewayMessage = trim((string) ($gatewayResult['message'] ?? ''));
        $adminNotes = 'Phase-2 auto refund flow [' . $refundSpeed . '].';
        if ($gatewayMessage !== '') {
            $adminNotes .= ' Gateway: ' . $gatewayMessage;
        }

        $stmt->execute([
            $refundNumber,
            (int) ($order['id'] ?? 0),
            $refundAmount,
            (float) ($order['total_amount'] ?? $refundAmount),
            $method,
            $reason,
            $status,
            $userId,
            $gatewayResult['gateway_refund_id'] ?? null,
            $gatewayResult['gateway_response'] ?? json_encode($gatewayResult),
            $adminNotes,
            $reason,
        ]);
    }
}

if (!function_exists('mhnz_store_refund_transaction')) {
    function mhnz_store_refund_transaction(PDO $pdo, array $order, float $refundAmount, array $gatewayResult): void
    {
        if (!mhnz_table_exists($pdo, 'payment_transactions')) {
            return;
        }

        $transactionNumber = 'TXNREF' . date('YmdHis') . mt_rand(1000, 9999);
        $status = !empty($gatewayResult['success']) ? 'pending' : 'failed';

        $stmt = $pdo->prepare(
            "INSERT INTO payment_transactions
            (transaction_number, order_id, transaction_type, payment_method, payment_gateway, amount, currency, status, gateway_transaction_id, gateway_payment_id, gateway_order_id, gateway_response, error_message, transaction_date, notes)
            VALUES (?, ?, 'Refund', ?, 'Razorpay', ?, 'INR', ?, ?, ?, ?, ?, ?, NOW(), ?)"
        );

        $stmt->execute([
            $transactionNumber,
            (int) ($order['id'] ?? 0),
            (string) ($order['payment_method'] ?? 'online'),
            $refundAmount,
            $status,
            $gatewayResult['gateway_refund_id'] ?? null,
            (string) ($order['razorpay_payment_id'] ?? null),
            (string) ($order['razorpay_order_id'] ?? null),
            $gatewayResult['gateway_response'] ?? json_encode($gatewayResult),
            !empty($gatewayResult['success']) ? null : (string) ($gatewayResult['message'] ?? 'Gateway refund failed'),
            'Auto refund from customer cancellation',
        ]);
    }
}

if (!function_exists('mhnz_process_phase2_refund')) {
    function mhnz_process_phase2_refund(PDO $pdo, array $order, int $userId, float $refundAmount, string $refundSpeed, string $reason): array
    {
        $paymentStatus = strtolower((string) ($order['payment_status'] ?? ''));
        $paymentMethod = strtolower((string) ($order['payment_method'] ?? ''));

        $isGatewayEligible = $refundAmount > 0
            && $paymentStatus === 'paid'
            && in_array($paymentMethod, ['online', 'razorpay', 'upi', 'card', 'netbanking'], true)
            && !empty($order['razorpay_payment_id']);

        $gatewayResult = [
            'attempted' => false,
            'success' => false,
            'mode' => 'manual',
            'message' => 'Refund queued for manual processing',
        ];

        if ($isGatewayEligible) {
            $gatewayResult = mhnz_attempt_razorpay_refund($order, $refundAmount, $reason);
        }

        try {
            mhnz_store_refund_record($pdo, $order, $userId, $refundAmount, $refundSpeed, $reason, $gatewayResult);
        } catch (Throwable $e) {
            // Ignore record write issues to preserve customer cancellation success.
        }

        try {
            mhnz_store_refund_transaction($pdo, $order, $refundAmount, $gatewayResult);
        } catch (Throwable $e) {
            // Ignore transaction log issues.
        }

        return $gatewayResult;
    }
}
