<?php
require_once '../db.php';

header('Content-Type: application/json');

try {
    // Fetch all orders with payment information
    $query = "SELECT 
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
        updated_at,
        razorpay_payment_id,
        razorpay_order_id,
        is_cod,
        cod_collected,
        cod_collected_at,
        cod_collected_by
    FROM orders
    ORDER BY created_at DESC";

    $stmt = $pdo->query($query);
    $payments = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($payments as &$payment) {
        $payment['order_number'] = generate_order_number(
            (int) ($payment['id'] ?? 0),
            $payment['created_at'] ?? null
        );
    }
    unset($payment);

    // Calculate statistics
    $stats = [
        'total_revenue' => 0,
        'pending_amount' => 0,
        'pending_count' => 0,
        'cod_amount' => 0,
        'cod_count' => 0,
        'online_amount' => 0,
        'online_count' => 0,
        'cod_uncollected' => 0,
        'cod_uncollected_count' => 0,
        'failed_amount' => 0,
        'failed_count' => 0
    ];

    foreach ($payments as $payment) {
        $amount = floatval($payment['total_amount']);
        
        // Total revenue (only paid orders)
        if ($payment['payment_status'] === 'paid') {
            $stats['total_revenue'] += $amount;
        }
        
        // Pending payments
        if ($payment['payment_status'] === 'pending') {
            $stats['pending_amount'] += $amount;
            $stats['pending_count']++;
        }
        
        // COD payments
        if ($payment['payment_method'] === 'COD') {
            $stats['cod_amount'] += $amount;
            $stats['cod_count']++;
            
            // COD not collected
            if (!$payment['cod_collected']) {
                $stats['cod_uncollected'] += $amount;
                $stats['cod_uncollected_count']++;
            }
        }
        
        // Online payments
        if ($payment['payment_method'] === 'ONLINE') {
            $stats['online_amount'] += $amount;
            $stats['online_count']++;
        }
        
        // Failed payments
        if ($payment['payment_status'] === 'failed') {
            $stats['failed_amount'] += $amount;
            $stats['failed_count']++;
        }
    }

    echo json_encode([
        'success' => true,
        'payments' => $payments,
        'stats' => $stats
    ]);

} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
}
?>
