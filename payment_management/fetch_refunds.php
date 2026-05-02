<?php
require_once '../db.php';

header('Content-Type: application/json');

try {
    // Check if order_refunds table exists
    $tableCheck = $pdo->query("SHOW TABLES LIKE 'order_refunds'");
    $tableExists = $tableCheck->rowCount() > 0;

    if (!$tableExists) {
        // Return empty data if table doesn't exist yet
        echo json_encode([
            'success' => true,
            'refunds' => [],
            'stats' => [
                'pending_amount' => 0,
                'pending_count' => 0,
                'approved_amount' => 0,
                'approved_count' => 0,
                'processing_amount' => 0,
                'processing_count' => 0,
                'completed_amount' => 0,
                'completed_count' => 0,
                'rejected_amount' => 0,
                'rejected_count' => 0
            ]
        ]);
        exit;
    }

    // Fetch all refunds with order information
    $query = "SELECT 
        r.*,
        o.id as order_id,
        o.created_at as order_created_at,
        o.customer_name,
        o.customer_phone,
        o.customer_email
    FROM order_refunds r
    LEFT JOIN orders o ON r.order_id = o.id
    ORDER BY r.created_at DESC";

    $stmt = $pdo->query($query);
    $refunds = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Generate order numbers
    foreach ($refunds as &$refund) {
        $refund['order_number'] = generate_order_number($refund['order_id'], $refund['order_created_at']);
    }
    unset($refund);

    // Calculate statistics
    $stats = [
        'pending_amount' => 0,
        'pending_count' => 0,
        'approved_amount' => 0,
        'approved_count' => 0,
        'processing_amount' => 0,
        'processing_count' => 0,
        'completed_amount' => 0,
        'completed_count' => 0,
        'rejected_amount' => 0,
        'rejected_count' => 0
    ];

    foreach ($refunds as $refund) {
        $amount = floatval($refund['refund_amount']);
        $status = $refund['status'];
        
        switch ($status) {
            case 'pending':
                $stats['pending_amount'] += $amount;
                $stats['pending_count']++;
                break;
            case 'approved':
                $stats['approved_amount'] += $amount;
                $stats['approved_count']++;
                break;
            case 'processing':
                $stats['processing_amount'] += $amount;
                $stats['processing_count']++;
                break;
            case 'completed':
                $stats['completed_amount'] += $amount;
                $stats['completed_count']++;
                break;
            case 'rejected':
                $stats['rejected_amount'] += $amount;
                $stats['rejected_count']++;
                break;
        }
    }

    echo json_encode([
        'success' => true,
        'refunds' => $refunds,
        'stats' => $stats
    ]);

} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
}
?>
