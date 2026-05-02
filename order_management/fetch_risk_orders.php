<?php
header('Content-Type: application/json');
require_once '../db.php';

try {
    if (!isset($pdo)) {
        throw new RuntimeException('Database connection not available');
    }

    ensureRiskTables($pdo);
    syncRiskOrders($pdo);

    $ordersStmt = $pdo->query("
        SELECT
            r.id,
            r.order_id,
            r.risk_level,
            r.risk_score,
            r.risk_flags,
            r.status,
            r.reviewed_by,
            r.reviewed_at,
            r.created_at,
            o.order_number,
            o.customer_name,
            o.customer_phone,
            o.customer_email,
            o.total_amount,
            o.payment_method,
            o.payment_status,
            o.order_status,
            o.created_at AS order_created_at
        FROM risk_orders r
        INNER JOIN orders o ON o.id = r.order_id
        WHERE o.deleted_at IS NULL
          AND LOWER(COALESCE(o.order_status, '')) NOT IN ('cancelled', 'delivered', 'returned')
        ORDER BY
            FIELD(r.risk_level, 'high', 'medium', 'low'),
            r.risk_score DESC,
            r.created_at DESC
    ");

    $orders = $ordersStmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($orders as &$order) {
        $flags = json_decode((string) ($order['risk_flags'] ?? '[]'), true);
        $order['risk_flags'] = is_array($flags) ? array_values($flags) : [];
        if (empty($order['order_number'])) {
            $order['order_number'] = generate_order_number((int) $order['order_id'], $order['order_created_at'] ?? null);
        }
        $order['total_amount'] = (float) ($order['total_amount'] ?? 0);
        $order['risk_score'] = (int) ($order['risk_score'] ?? 0);
    }
    unset($order);

    $stats = [
        'high_risk' => 0,
        'medium_risk' => 0,
        'low_risk' => 0,
        'flagged' => 0,
        'blocked' => 0,
    ];

    foreach ($orders as $order) {
        if (isset($stats[$order['risk_level'] . '_risk'])) {
            $stats[$order['risk_level'] . '_risk']++;
        }
        if (($order['status'] ?? '') === 'pending_review') {
            $stats['flagged']++;
        }
    }

    if (tableExists($pdo, 'blocked_customers')) {
        $blockedCountStmt = $pdo->query("SELECT COUNT(*) FROM blocked_customers");
        $stats['blocked'] = (int) $blockedCountStmt->fetchColumn();
    }

    echo json_encode([
        'success' => true,
        'orders' => $orders,
        'stats' => $stats,
    ]);
} catch (Throwable $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Fraud data error: ' . $e->getMessage(),
    ]);
}

function ensureRiskTables(PDO $pdo): void
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS risk_orders (
            id INT AUTO_INCREMENT PRIMARY KEY,
            order_id INT NOT NULL,
            risk_level ENUM('low', 'medium', 'high') NOT NULL DEFAULT 'low',
            risk_score INT NOT NULL DEFAULT 0,
            risk_flags JSON NULL,
            status ENUM('pending_review', 'approved', 'blocked') NOT NULL DEFAULT 'pending_review',
            reviewed_by INT NULL,
            reviewed_at DATETIME NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_risk_order_id (order_id),
            KEY idx_risk_level (risk_level),
            KEY idx_risk_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS blocked_customers (
            id INT AUTO_INCREMENT PRIMARY KEY,
            customer_email VARCHAR(255) NULL,
            customer_phone VARCHAR(30) NULL,
            reason TEXT NULL,
            blocked_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY idx_blocked_email (customer_email),
            KEY idx_blocked_phone (customer_phone)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
}

function syncRiskOrders(PDO $pdo): void
{
    $pdo->exec("
        DELETE r
        FROM risk_orders r
        INNER JOIN orders o ON o.id = r.order_id
        WHERE o.deleted_at IS NOT NULL
           OR LOWER(COALESCE(o.order_status, '')) IN ('cancelled', 'delivered', 'returned')
    ");

    $orders = $pdo->query("
        SELECT
            id,
            order_number,
            customer_name,
            customer_phone,
            customer_email,
            total_amount,
            payment_method,
            payment_status,
            order_status,
            created_at,
            is_first_order
        FROM orders
        WHERE deleted_at IS NULL
          AND LOWER(COALESCE(order_status, '')) NOT IN ('cancelled', 'delivered', 'returned')
        ORDER BY created_at DESC
        LIMIT 500
    ")->fetchAll(PDO::FETCH_ASSOC);

    $existingRows = $pdo->query("SELECT order_id, status FROM risk_orders")->fetchAll(PDO::FETCH_ASSOC);
    $existingStatusByOrderId = [];
    foreach ($existingRows as $row) {
        $existingStatusByOrderId[(int) $row['order_id']] = $row['status'];
    }

    $emailCounts = loadDuplicateCounts($pdo, 'customer_email');
    $phoneCounts = loadDuplicateCounts($pdo, 'customer_phone');

    $upsertStmt = $pdo->prepare("
        INSERT INTO risk_orders (order_id, risk_level, risk_score, risk_flags, status, reviewed_at)
        VALUES (?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            risk_level = VALUES(risk_level),
            risk_score = VALUES(risk_score),
            risk_flags = VALUES(risk_flags),
            status = VALUES(status),
            reviewed_at = VALUES(reviewed_at)
    ");
    $deleteStmt = $pdo->prepare("DELETE FROM risk_orders WHERE order_id = ?");
    $updateOrderStmt = $pdo->prepare("
        UPDATE orders
        SET fraud_score = ?, fraud_check_status = ?
        WHERE id = ?
    ");

    foreach ($orders as $order) {
        $analysis = analyzeOrderRisk($order, $emailCounts, $phoneCounts);
        $orderId = (int) $order['id'];
        $currentStatus = $existingStatusByOrderId[$orderId] ?? null;

        if ($analysis['risk_score'] <= 0) {
            if ($currentStatus === 'blocked') {
                $updateOrderStmt->execute([0, 'Blocked', $orderId]);
                continue;
            }

            $deleteStmt->execute([$orderId]);
            $updateOrderStmt->execute([0, 'Verified', $orderId]);
            continue;
        }

        $status = determineRiskStatus($analysis['risk_level'], $currentStatus);
        $reviewedAt = in_array($status, ['approved', 'blocked'], true) ? date('Y-m-d H:i:s') : null;

        $upsertStmt->execute([
            $orderId,
            $analysis['risk_level'],
            $analysis['risk_score'],
            json_encode($analysis['risk_flags'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            $status,
            $reviewedAt,
        ]);

        $orderFraudStatus = 'Verified';
        if ($status === 'pending_review') {
            $orderFraudStatus = 'Suspicious';
        } elseif ($status === 'blocked') {
            $orderFraudStatus = 'Blocked';
        }

        $updateOrderStmt->execute([
            $analysis['risk_score'],
            $orderFraudStatus,
            $orderId,
        ]);
    }
}

function loadDuplicateCounts(PDO $pdo, string $column): array
{
    $stmt = $pdo->query("
        SELECT {$column} AS value, COUNT(*) AS order_count
        FROM orders
        WHERE deleted_at IS NULL
          AND {$column} IS NOT NULL
          AND TRIM({$column}) <> ''
        GROUP BY {$column}
    ");

    $counts = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $counts[strtolower(trim((string) $row['value']))] = (int) $row['order_count'];
    }

    return $counts;
}

function analyzeOrderRisk(array $order, array $emailCounts, array $phoneCounts): array
{
    $riskScore = 0;
    $flags = [];

    $amount = (float) ($order['total_amount'] ?? 0);
    $paymentMethod = strtoupper(trim((string) ($order['payment_method'] ?? '')));
    $paymentStatus = strtolower(trim((string) ($order['payment_status'] ?? '')));
    $email = strtolower(trim((string) ($order['customer_email'] ?? '')));
    $phone = strtolower(trim((string) ($order['customer_phone'] ?? '')));
    $createdAt = !empty($order['created_at']) ? strtotime((string) $order['created_at']) : false;
    $ageHours = $createdAt ? max(0, (time() - $createdAt) / 3600) : 0;

    if ($amount >= 10000) {
        $riskScore += 20;
        $flags[] = 'High value order above Rs 10,000';
    }

    if ($amount >= 25000) {
        $riskScore += 15;
        $flags[] = 'Very high value order above Rs 25,000';
    }

    if ($paymentMethod === 'COD' && $amount >= 5000) {
        $riskScore += 20;
        $flags[] = 'Higher-value COD order';
    }

    if ($paymentMethod === 'ONLINE' && $paymentStatus === 'pending' && $ageHours >= 24) {
        $riskScore += 15;
        $flags[] = 'Online payment still pending after 24 hours';
    }

    if ($paymentStatus === 'failed') {
        $riskScore += 25;
        $flags[] = 'Payment failed on this order';
    }

    if ($email !== '' && ($emailCounts[$email] ?? 0) > 3) {
        $riskScore += 10;
        $flags[] = 'Multiple orders from the same email';
    }

    if ($phone !== '' && ($phoneCounts[$phone] ?? 0) > 3) {
        $riskScore += 15;
        $flags[] = 'Multiple orders from the same phone number';
    }

    if ((int) ($order['is_first_order'] ?? 0) === 1 && $amount >= 5000) {
        $riskScore += 10;
        $flags[] = 'High-value first order';
    }

    $riskLevel = 'low';
    if ($riskScore >= 50) {
        $riskLevel = 'high';
    } elseif ($riskScore >= 25) {
        $riskLevel = 'medium';
    }

    return [
        'risk_score' => $riskScore,
        'risk_level' => $riskLevel,
        'risk_flags' => $flags,
    ];
}

function determineRiskStatus(string $riskLevel, ?string $existingStatus): string
{
    if ($existingStatus === 'blocked') {
        return 'blocked';
    }

    if ($existingStatus === 'approved') {
        return 'approved';
    }

    return $riskLevel === 'high' ? 'pending_review' : 'approved';
}

function tableExists(PDO $pdo, string $tableName): bool
{
    return (bool) $pdo->query("SHOW TABLES LIKE " . $pdo->quote($tableName))->fetchColumn();
}
