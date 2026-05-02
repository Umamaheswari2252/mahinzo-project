<?php
header('Content-Type: application/json');
require_once '../db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

$riskId = isset($_POST['risk_id']) ? (int) $_POST['risk_id'] : 0;
$status = trim((string) ($_POST['status'] ?? ''));

if ($riskId <= 0 || $status === '') {
    echo json_encode(['success' => false, 'message' => 'Missing required fields']);
    exit;
}

if (!in_array($status, ['approved', 'blocked'], true)) {
    echo json_encode(['success' => false, 'message' => 'Invalid status']);
    exit;
}

try {
    if (!isset($pdo)) {
        throw new RuntimeException('Database connection not available');
    }

    $pdo->beginTransaction();

    $riskStmt = $pdo->prepare("
        SELECT
            r.id,
            r.order_id,
            r.risk_score,
            o.customer_email,
            o.customer_phone
        FROM risk_orders r
        INNER JOIN orders o ON o.id = r.order_id
        WHERE r.id = ?
        LIMIT 1
    ");
    $riskStmt->execute([$riskId]);
    $riskOrder = $riskStmt->fetch(PDO::FETCH_ASSOC);

    if (!$riskOrder) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'Risk order not found']);
        exit;
    }

    $reviewedAt = date('Y-m-d H:i:s');

    $updateRiskStmt = $pdo->prepare("
        UPDATE risk_orders
        SET status = ?, reviewed_at = ?
        WHERE id = ?
    ");
    $updateRiskStmt->execute([$status, $reviewedAt, $riskId]);

    $orderFraudStatus = $status === 'blocked' ? 'Blocked' : 'Verified';
    $updateOrderStmt = $pdo->prepare("
        UPDATE orders
        SET fraud_check_status = ?, fraud_score = ?
        WHERE id = ?
    ");
    $updateOrderStmt->execute([
        $orderFraudStatus,
        (int) ($riskOrder['risk_score'] ?? 0),
        (int) $riskOrder['order_id'],
    ]);

    if ($status === 'blocked') {
        ensureBlockedCustomersTable($pdo);
        upsertBlockedCustomer(
            $pdo,
            trim((string) ($riskOrder['customer_email'] ?? '')),
            trim((string) ($riskOrder['customer_phone'] ?? '')),
            'Fraud detection review marked this customer as blocked'
        );
    }

    $pdo->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Risk status updated successfully',
    ]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    echo json_encode([
        'success' => false,
        'message' => 'Risk update failed: ' . $e->getMessage(),
    ]);
}

function ensureBlockedCustomersTable(PDO $pdo): void
{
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

function upsertBlockedCustomer(PDO $pdo, string $email, string $phone, string $reason): void
{
    if ($email === '' && $phone === '') {
        return;
    }

    $conditions = [];
    $params = [];

    if ($email !== '') {
        $conditions[] = 'customer_email = ?';
        $params[] = $email;
    }

    if ($phone !== '') {
        $conditions[] = 'customer_phone = ?';
        $params[] = $phone;
    }

    $selectSql = "SELECT id FROM blocked_customers WHERE " . implode(' OR ', $conditions) . " LIMIT 1";
    $selectStmt = $pdo->prepare($selectSql);
    $selectStmt->execute($params);
    $existingId = $selectStmt->fetchColumn();

    if ($existingId) {
        $updateStmt = $pdo->prepare("
            UPDATE blocked_customers
            SET customer_email = ?, customer_phone = ?, reason = ?, blocked_at = NOW()
            WHERE id = ?
        ");
        $updateStmt->execute([
            $email !== '' ? $email : null,
            $phone !== '' ? $phone : null,
            $reason,
            $existingId,
        ]);
        return;
    }

    $insertStmt = $pdo->prepare("
        INSERT INTO blocked_customers (customer_email, customer_phone, reason, blocked_at)
        VALUES (?, ?, ?, NOW())
    ");
    $insertStmt->execute([
        $email !== '' ? $email : null,
        $phone !== '' ? $phone : null,
        $reason,
    ]);
}
