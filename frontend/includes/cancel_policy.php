<?php

if (!function_exists('mhnz_ensure_user_cancel_history_table')) {
    function mhnz_ensure_user_cancel_history_table(PDO $pdo): void
    {
        try {
            $pdo->exec(
                "CREATE TABLE IF NOT EXISTS user_cancel_history (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    user_id INT NOT NULL,
                    order_id INT NOT NULL,
                    cancel_timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    time_since_order_seconds INT NOT NULL DEFAULT 0,
                    refund_type ENUM('void', 'refund') NOT NULL DEFAULT 'refund',
                    refund_speed ENUM('instant', 'delayed') NOT NULL DEFAULT 'delayed',
                    cancel_reason TEXT NULL,
                    INDEX idx_user_cancel (user_id, cancel_timestamp),
                    INDEX idx_order_cancel (order_id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
            );
        } catch (Throwable $e) {
            // Keep cancellation flow alive even if schema sync fails.
        }
    }
}

if (!function_exists('mhnz_get_user_cancel_count')) {
    function mhnz_get_user_cancel_count(PDO $pdo, int $userId, int $windowDays = 30): int
    {
        mhnz_ensure_user_cancel_history_table($pdo);

        try {
            $stmt = $pdo->prepare(
                "SELECT COUNT(*)
                 FROM user_cancel_history
                 WHERE user_id = ?
                   AND cancel_timestamp >= DATE_SUB(NOW(), INTERVAL ? DAY)"
            );
            $stmt->execute([$userId, max(1, $windowDays)]);
            return (int) $stmt->fetchColumn();
        } catch (Throwable $e) {
            return 0;
        }
    }
}

if (!function_exists('mhnz_get_cancel_eligibility')) {
    function mhnz_get_cancel_eligibility(PDO $pdo, int $userId, array $order): array
    {
        $maxCancels = 2;
        $cancelCount = mhnz_get_user_cancel_count($pdo, $userId, 30);
        $remaining = max(0, $maxCancels - $cancelCount);

        if ($cancelCount >= $maxCancels) {
            return [
                'can_cancel' => false,
                'reason_code' => 'cancel_limit_exceeded',
                'cancel_count' => $cancelCount,
                'remaining_cancels' => 0,
                'refund_type' => 'refund',
                'refund_speed' => 'delayed',
                'time_since_order_seconds' => null,
            ];
        }

        $createdAtRaw = (string) ($order['created_at'] ?? '');
        $createdTs = $createdAtRaw !== '' ? strtotime($createdAtRaw) : false;
        $nowTs = time();
        $timeSinceOrderSeconds = $createdTs ? max(0, $nowTs - $createdTs) : 999999;

        $cancelAttemptNumber = $cancelCount + 1;
        $isFirstCancelAttempt = $cancelAttemptNumber === 1;
        $refundSpeed = $isFirstCancelAttempt ? 'instant' : 'delayed';
        $refundType = $isFirstCancelAttempt ? 'void' : 'refund';
        $sendRefundSms = $cancelAttemptNumber === 2;

        return [
            'can_cancel' => true,
            'reason_code' => 'eligible',
            'cancel_count' => $cancelCount,
            'remaining_cancels' => $remaining,
            'cancel_attempt_number' => $cancelAttemptNumber,
            'refund_type' => $refundType,
            'refund_speed' => $refundSpeed,
            'send_refund_sms' => $sendRefundSms,
            'time_since_order_seconds' => $timeSinceOrderSeconds,
        ];
    }
}

if (!function_exists('mhnz_should_send_refund_sms_for_order')) {
    function mhnz_should_send_refund_sms_for_order(PDO $pdo, int $orderId): bool
    {
        mhnz_ensure_user_cancel_history_table($pdo);

        try {
            $stmt = $pdo->prepare(
                "SELECT refund_speed
                 FROM user_cancel_history
                 WHERE order_id = ?
                 ORDER BY id DESC
                 LIMIT 1"
            );
            $stmt->execute([$orderId]);
            $refundSpeed = strtolower((string) $stmt->fetchColumn());

            return $refundSpeed === 'delayed';
        } catch (Throwable $e) {
            return false;
        }
    }
}

if (!function_exists('mhnz_record_cancel_history')) {
    function mhnz_record_cancel_history(
        PDO $pdo,
        int $userId,
        int $orderId,
        int $timeSinceOrderSeconds,
        string $refundType,
        string $refundSpeed,
        string $reason
    ): void {
        mhnz_ensure_user_cancel_history_table($pdo);

        try {
            $stmt = $pdo->prepare(
                "INSERT INTO user_cancel_history
                 (user_id, order_id, time_since_order_seconds, refund_type, refund_speed, cancel_reason)
                 VALUES (?, ?, ?, ?, ?, ?)"
            );
            $stmt->execute([
                $userId,
                $orderId,
                max(0, $timeSinceOrderSeconds),
                $refundType === 'void' ? 'void' : 'refund',
                $refundSpeed === 'instant' ? 'instant' : 'delayed',
                trim($reason),
            ]);
        } catch (Throwable $e) {
            // Do not block customer flow for analytics logging failure.
        }
    }
}
