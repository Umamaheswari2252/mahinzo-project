<?php
// smart_cancel_order.php
// Implements intelligent order cancellation with instant/delayed refunds

require_once '../db.php';
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

$orderId = $_POST['order_id'] ?? null;
$reasonCategory = $_POST['reason_category'] ?? 'customer_request';
$reason = $_POST['reason'] ?? '';
$userId = $_POST['user_id'] ?? null;

if (!$orderId) {
    echo json_encode(['success' => false, 'message' => 'Order ID is required']);
    exit;
}

try {
    $pdo->beginTransaction();
    
    // ========================================
    // STEP 1: GET ORDER DETAILS
    // ========================================
    $orderQuery = "SELECT * FROM orders WHERE id = ?";
    $orderStmt = $pdo->prepare($orderQuery);
    $orderStmt->execute([$orderId]);
    $order = $orderStmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$order) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'Order not found']);
        exit;
    }
    
    if ($order['order_status'] === 'Cancelled') {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'Order is already cancelled']);
        exit;
    }
    
    // ========================================
    // STEP 2: CHECK ANTI-ABUSE LIMITS
    // ========================================
    if ($userId) {
        $cancelCountQuery = "SELECT COUNT(*) as cancel_count FROM user_cancel_history 
                            WHERE user_id = ? AND cancel_timestamp >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
        $cancelCountStmt = $pdo->prepare($cancelCountQuery);
        $cancelCountStmt->execute([$userId]);
        $cancelData = $cancelCountStmt->fetch(PDO::FETCH_ASSOC);
        
        // Block after 2 cancellations in 30 days
        if ($cancelData['cancel_count'] >= 2) {
            $pdo->rollBack();
            echo json_encode([
                'success' => false,
                'message' => 'Cancel limit reached. You cannot cancel more orders at this time.',
                'reason' => 'abuse_prevention',
                'cancel_count' => $cancelData['cancel_count']
            ]);
            exit;
        }
    }
    
    // ========================================
    // STEP 3: CALCULATE TIME SINCE ORDER  
    // ========================================
    $orderCreatedAt = new DateTime($order['created_at']);
    $currentTime = new DateTime();
    $timeDiffSeconds = $currentTime->getTimestamp() - $orderCreatedAt->getTimestamp();
    
    // ========================================
    // STEP 4: DETERMINE REFUND TYPE & SPEED
    // ========================================
    $refundType = '';
    $refundSpeed = '';
    $refundMessage = '';
    $estimatedCompletionTime = null;
    
    // 🚀 CASE 1: Within 5 seconds → INSTANT REFUND (VOID)
    if ($timeDiffSeconds <= 5) {
        $refundType = 'void';
        $refundSpeed = 'instant';
        $refundMessage = '✅ Order cancelled & amount refunded instantly!';
        $payment_capture_status = 'void';
        
    // ⏱️ CASE 2: After 5 seconds → DELAYED REFUND (anytime before delivery staff accepts)
    } else {
        $refundType = 'refund';
        $refundSpeed = 'delayed';
        $refundMessage = 'Order cancelled. Refund will be processed within 2-4 hours.';
        $estimatedCompletionTime = new DateTime('+4 hours');
        $payment_capture_status = 'refunded';
    }
    
    // ========================================
    // STEP 5: PROCESS REFUND
    // ========================================
    $refundAmount = $order['total_amount'];
    
    // Simulate payment gateway operation
    $gatewayResponse = processPaymentGatewayRefund($order, $refundType, $refundAmount);
    
    if (!$gatewayResponse['success']) {
        $pdo->rollBack();
        echo json_encode([
            'success' => false,
            'message' => 'Payment gateway error: ' . $gatewayResponse['message']
        ]);
        exit;
    }
    
    // ========================================
    // STEP 6: UPDATE ORDER STATUS
    // ========================================
    $updateOrderQuery = "UPDATE orders SET 
        order_status = 'Cancelled',
        cancellation_reason = ?,
        payment_capture_status = ?,
        refund_processed_at = CURRENT_TIMESTAMP,
        refund_method = ?,
        refund_speed = ?,
        updated_at = CURRENT_TIMESTAMP
    WHERE id = ?";
    
    $updateOrderStmt = $pdo->prepare($updateOrderQuery);
    $updateOrderStmt->execute([
        $reason,
        $payment_capture_status,
        $refundType,
        $refundSpeed,
        $orderId
    ]);
    
    // ========================================
    // STEP 7: LOG CANCEL HISTORY (ANTI-ABUSE)
    // ========================================
    if ($userId) {
        $logCancelQuery = "INSERT INTO user_cancel_history 
            (user_id, order_id, time_since_order_seconds, refund_type, refund_speed, cancel_reason) 
            VALUES (?, ?, ?, ?, ?, ?)";
        $logCancelStmt = $pdo->prepare($logCancelQuery);
        $logCancelStmt->execute([
            $userId,
            $orderId,
            $timeDiffSeconds,
            $refundType,
            $refundSpeed,
            $reason
        ]);
    }
    
    // ========================================
    // STEP 8: CREATE REFUND ENTRY
    // ========================================
    $refundStatus = ($refundSpeed === 'instant') ? 'completed' : 'processing';
    $actualCompletionTime = ($refundSpeed === 'instant') ? new DateTime() : null;
    
    $refundQuery = "INSERT INTO order_refunds 
        (order_id, refund_type, refund_amount, status, refund_method, refund_speed, 
         estimated_completion_time, actual_completion_time, reason, reason_category, 
         requested_by, gateway_refund_id, gateway_response) 
        VALUES (?, 'Full', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
    
    $refundStmt = $pdo->prepare($refundQuery);
    $refundStmt->execute([
        $orderId,
        $refundAmount,
        $refundStatus,
        $refundType,
        $refundSpeed,
        $estimatedCompletionTime ? $estimatedCompletionTime->format('Y-m-d H:i:s') : null,
        $actualCompletionTime ? $actualCompletionTime->format('Y-m-d H:i:s') : null,
        $reason,
        $reasonCategory,
        $userId,
        $gatewayResponse['transaction_id'] ?? null,
        json_encode($gatewayResponse)
    ]);
    
    // ========================================
    // STEP 9: LOG PAYMENT GATEWAY OPERATION
    // ========================================
    $gatewayLogQuery = "INSERT INTO payment_gateway_logs 
        (order_id, operation_type, gateway_response, gateway_transaction_id, amount, status, processing_time_ms) 
        VALUES (?, ?, ?, ?, ?, 'success', ?)";
    $gatewayLogStmt = $pdo->prepare($gatewayLogQuery);
    $gatewayLogStmt->execute([
        $orderId,
        $refundType,
        json_encode($gatewayResponse),
        $gatewayResponse['transaction_id'] ?? null,
        $refundAmount,
        $gatewayResponse['processing_time_ms'] ?? 0
    ]);
    
    // ========================================
    // STEP 10: QUEUE SMS NOTIFICATION
    // ========================================
    $smsType = ($refundSpeed === 'instant') ? 'refund_instant' : 'refund_delayed';
    $smsMessage = generateSMSMessage($smsType, $order, $refundMessage, $estimatedCompletionTime);
    
    $smsQuery = "INSERT INTO sms_notification_queue 
        (user_id, phone_number, message, sms_type, order_id, status) 
        VALUES (?, ?, ?, ?, ?, 'pending')";
    $smsStmt = $pdo->prepare($smsQuery);
    $smsStmt->execute([
        $userId,
        $order['customer_phone'],
        $smsMessage,
        $smsType,
        $orderId
    ]);
    
    $pdo->commit();
    
    // ========================================
    // STEP 11: SEND IMMEDIATE SMS
    // ========================================
    sendSMS($order['customer_phone'], $smsMessage, $orderId);
    
    // ========================================
    // RETURN SUCCESS RESPONSE
    // ========================================
    echo json_encode([
        'success' => true,
        'message' => $refundMessage,
        'refund_type' => $refundType,
        'refund_speed' => $refundSpeed,
        'refund_amount' => $refundAmount,
        'time_since_order_seconds' => $timeDiffSeconds,
        'estimated_completion_time' => $estimatedCompletionTime ? $estimatedCompletionTime->format('Y-m-d H:i:s') : null,
        'gateway_transaction_id' => $gatewayResponse['transaction_id'] ?? null
    ]);
    
} catch (Exception $e) {
    $pdo->rollBack();
    echo json_encode([
        'success' => false,
        'message' => 'Error processing cancellation: ' . $e->getMessage()
    ]);
}

// ========================================
// HELPER FUNCTIONS
// ========================================

/**
 * Process payment gateway refund (void or refund)
 */
function processPaymentGatewayRefund($order, $refundType, $amount) {
    // Simulate Razorpay/Stripe API call
    // In production, call actual gateway API
    
    $startTime = microtime(true);
    
    if ($refundType === 'void') {
        // VOID/CANCEL AUTHORIZATION (instant)
        // API: $razorpay->payment->fetch($payment_id)->cancel();
        $response = [
            'success' => true,
            'transaction_id' => 'VOID_' . uniqid(),
            'type' => 'authorization_void',
            'message' => 'Payment authorization cancelled',
            'processing_time_ms' => 50 // Instant
        ];
    } else {
        // REFUND (takes time)
        // API: $razorpay->payment->fetch($payment_id)->refund();
        $response = [
            'success' => true,
            'transaction_id' => 'REFUND_' . uniqid(),
            'type' => 'refund_initiated',
            'message' => 'Refund initiated, processing in 2-4 hours',
            'processing_time_ms' => 2000 // Delayed
        ];
    }
    
    $endTime = microtime(true);
    $response['processing_time_ms'] = round(($endTime - $startTime) * 1000);
    
    return $response;
}

/**
 * Generate SMS message based on refund type
 */
function generateSMSMessage($smsType, $order, $refundMessage, $estimatedTime) {
    $orderNumber = $order['order_number'];
    $amount = number_format($order['total_amount'], 2);
    
    switch ($smsType) {
        case 'refund_instant':
            return "Mahinzo: Order #{$orderNumber} cancelled. ₹{$amount} refunded instantly to your account. Thank you!";
            
        case 'refund_delayed':
            $timeMsg = $estimatedTime ? ' by ' . $estimatedTime->format('h:i A') : ' within 2-4 hours';
            return "Mahinzo: Order #{$orderNumber} cancelled. ₹{$amount} will be refunded{$timeMsg}. Track: mahinzo.com/orders";
            
        default:
            return $refundMessage;
    }
}

/**
 * Send SMS via gateway (SMS API integration)
 */
function sendSMS($phoneNumber, $message, $orderId) {
    // TODO: Integrate with SMS gateway (MSG91, Twilio, etc.)
    // For now, just log
    error_log("SMS to {$phoneNumber}: {$message}");
    
    // Example MSG91 integration:
    /*
    $authKey = 'YOUR_MSG91_AUTH_KEY';
    $senderId = 'MHINZO';
    $route = 4; // Transactional
    
    $url = "https://api.msg91.com/api/sendhttp.php";
    $params = [
        'authkey' => $authKey,
        'mobiles' => $phoneNumber,
        'message' => $message,
        'sender' => $senderId,
        'route' => $route
    ];
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url . '?' . http_build_query($params));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    $response = curl_exec($ch);
    curl_close($ch);
    
    return json_decode($response, true);
    */
    
    return ['success' => true];
}
