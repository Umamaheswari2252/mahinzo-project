<?php
// check_cancel_eligibility.php
// Returns whether user can cancel order (anti-abuse check)

require_once '../db.php';
header('Content-Type: application/json');

$userId = $_GET['user_id'] ?? null;
$orderId = $_GET['order_id'] ?? null;

if (!$userId || !$orderId) {
    echo json_encode([
        'success' => false,
        'message' => 'Missing parameters'
    ]);
    exit;
}

try {
    // Check order status
    $orderQuery = "SELECT * FROM orders WHERE id = ? AND order_status NOT IN ('Cancelled', 'Delivered')";
    $orderStmt = $pdo->prepare($orderQuery);
    $orderStmt->execute([$orderId]);
    $order = $orderStmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$order) {
        echo json_encode([
            'can_cancel' => false,
            'reason' => 'ORDER_NOT_CANCELLABLE',
            'message' => 'This order cannot be cancelled'
        ]);
        exit;
    }
    
    // Calculate time since order
    $orderCreatedAt = new DateTime($order['created_at']);
    $currentTime = new DateTime();
    $timeDiffSeconds = $currentTime->getTimestamp() - $orderCreatedAt->getTimestamp();
    
    // NOTE: No time limit - can cancel anytime before delivery staff accepts or order is packed
    
    // Check cancel history (anti-abuse)
    $cancelCountQuery = "SELECT COUNT(*) as cancel_count FROM user_cancel_history 
                        WHERE user_id = ? AND cancel_timestamp >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
    $cancelCountStmt = $pdo->prepare($cancelCountQuery);
    $cancelCountStmt->execute([$userId]);
    $cancelData = $cancelCountStmt->fetch(PDO::FETCH_ASSOC);
    
    $cancelCount = $cancelData['cancel_count'];
    
    // Block after 2 cancellations
    if ($cancelCount >= 2) {
        echo json_encode([
            'can_cancel' => false,
            'reason' => 'CANCEL_LIMIT_EXCEEDED',
            'message' => 'You have reached the maximum cancel limit for this month.',
            'cancel_count' => $cancelCount,
            'max_cancels' => 2
        ]);
        exit;
    }
    
    // Determine refund type based on time
    $refundType = '';
    $refundSpeed = '';
    $refundMessage = '';
    
    if ($timeDiffSeconds <= 5) {
        $refundType = 'void';
        $refundSpeed = 'instant';
        $refundMessage = 'Your order will be cancelled and amount refunded instantly!';
    } else {
        // After 5 seconds, all cancellations are delayed refunds
        $refundType = 'refund';
        $refundSpeed = 'delayed';
        $refundMessage = 'Your order will be cancelled. Refund will be processed within 2-4 hours.';
    }
    
    echo json_encode([
        'can_cancel' => true,
        'reason' => 'ELIGIBLE',
        'message' => 'You can cancel this order',
        'cancel_count' => $cancelCount,
        'max_cancels' => 2,
        'remaining_cancels' => 2 - $cancelCount,
        'time_since_order_seconds' => $timeDiffSeconds,
        'refund_type' => $refundType,
        'refund_speed' => $refundSpeed,
        'refund_message' => $refundMessage,
        'warning_message' => ($cancelCount === 1) ? 'This is your last available cancel for this month.' : null
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Error: ' . $e->getMessage()
    ]);
}
