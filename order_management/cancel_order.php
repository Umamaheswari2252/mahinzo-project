<?php
require_once '../db.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

$orderId = $_POST['order_id'] ?? null;
$reasonCategory = $_POST['reason_category'] ?? null;
$reason = $_POST['reason'] ?? '';
$cancelledBy = $_POST['cancelled_by'] ?? 'admin';
$initiateRefund = $_POST['initiate_refund'] ?? 'yes';

if (!$orderId || !$reasonCategory) {
    echo json_encode(['success' => false, 'message' => 'Order ID and reason category are required']);
    exit;
}

try {
    $pdo->beginTransaction();

    // Check if order exists
    $orderQuery = "SELECT * FROM orders WHERE id = ?";
    $orderStmt = $pdo->prepare($orderQuery);
    $orderStmt->execute([$orderId]);
    $order = $orderStmt->fetch(PDO::FETCH_ASSOC);

    if (!$order) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'Order not found']);
        exit;
    }

    // Check if order is already cancelled
    if ($order['order_status'] === 'Cancelled') {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'Order is already cancelled']);
        exit;
    }

    // Check if order can be cancelled (not delivered/completed)
    if (in_array($order['order_status'], ['Delivered', 'Completed'])) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'Delivered orders cannot be cancelled. Please use Return Management instead.']);
        exit;
    }

    // Calculate refund amount
    $refundAmount = ($initiateRefund === 'yes') ? $order['total_amount'] : 0;
    $refundStatus = ($refundAmount > 0) ? 'initiated' : 'not_applicable';

    // Check if order_cancellations table exists
    $tableCheck = $pdo->query("SHOW TABLES LIKE 'order_cancellations'");
    if ($tableCheck->rowCount() > 0) {
        // Insert into order_cancellations table
        $cancelQuery = "INSERT INTO order_cancellations 
            (order_id, cancelled_by, reason_category, reason, status, refund_amount, refund_status, approved_by, approved_at, admin_notes, cancelled_at) 
            VALUES (?, ?, ?, ?, 'Approved', ?, ?, 1, CURRENT_TIMESTAMP, 'Cancelled by admin', CURRENT_TIMESTAMP)";
        $cancelStmt = $pdo->prepare($cancelQuery);
        $cancelStmt->execute([
            $orderId,
            $cancelledBy,
            $reasonCategory,
            $reason,
            $refundAmount,
            $refundStatus
        ]);
    }

    // Update order status to Cancelled
    $updateQuery = "UPDATE orders SET 
        order_status = 'Cancelled',
        cancellation_reason = ?,
        updated_at = CURRENT_TIMESTAMP
    WHERE id = ?";
    $updateStmt = $pdo->prepare($updateQuery);
    $updateStmt->execute([$reason, $orderId]);

    // Create refund entry if applicable
    if ($refundAmount > 0) {
        try {
            $tableCheck = $pdo->query("SHOW TABLES LIKE 'order_refunds'");
            if ($tableCheck->rowCount() > 0) {
                $refundQuery = "INSERT INTO order_refunds 
                    (order_id, refund_type, refund_amount, status, reason, reason_category, requested_by, requested_at, customer_note) 
                    VALUES (?, 'Full', ?, 'processing', ?, ?, 1, CURRENT_TIMESTAMP, 'Order cancelled - auto refund')";
                $refundStmt = $pdo->prepare($refundQuery);
                $refundStmt->execute([
                    $orderId,
                    $refundAmount,
                    $reason,
                    $reasonCategory
                ]);
            }
        } catch (PDOException $e) {
            // Continue without error
        }
    }

    // Add note to order_notes table
    try {
        $noteQuery = "INSERT INTO order_notes 
            (order_id, note_type, note, created_by, created_at) 
            VALUES (?, 'internal', ?, 'admin', CURRENT_TIMESTAMP)";
        $noteStmt = $pdo->prepare($noteQuery);
        $noteText = "Order cancelled by " . $cancelledBy . ". Reason: " . $reason;
        if ($refundAmount > 0) {
            $noteText .= ". Refund of ₹" . number_format($refundAmount, 2) . " initiated.";
        }
        $noteStmt->execute([$orderId, $noteText]);
    } catch (PDOException $e) {
        // Continue without error
    }

    // Add timeline entry
    try {
        $timelineQuery = "INSERT INTO order_timeline 
            (order_id, event_type, title, description, created_by, created_at) 
            VALUES (?, 'cancellation', 'Order Cancelled', ?, 'admin', CURRENT_TIMESTAMP)";
        $timelineStmt = $pdo->prepare($timelineQuery);
        $timelineStmt->execute([$orderId, $noteText]);
    } catch (PDOException $e) {
        // Continue without error
    }

    $pdo->commit();

    $message = 'Order cancelled successfully';
    if ($refundAmount > 0) {
        $message .= '. Refund of ₹' . number_format($refundAmount, 2) . ' has been initiated.';
    }

    echo json_encode([
        'success' => true,
        'message' => $message
    ]);

} catch (PDOException $e) {
    $pdo->rollBack();
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
}
?>
