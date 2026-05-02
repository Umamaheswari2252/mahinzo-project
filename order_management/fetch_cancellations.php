<?php
require_once '../db.php';

header('Content-Type: application/json');

try {
    // Check if order_cancellations table exists
    $tableCheck = $pdo->query("SHOW TABLES LIKE 'order_cancellations'");
    $tableExists = $tableCheck->rowCount() > 0;

    if (!$tableExists) {
        echo json_encode([
            'success' => true,
            'cancellations' => [],
            'stats' => [
                'customer_count' => 0,
                'admin_count' => 0,
                'system_count' => 0,
                'refunded_count' => 0,
                'rejected_count' => 0,
                'total_count' => 0
            ]
        ]);
        exit;
    }

    // Fetch all cancellations with order information
    $query = "SELECT 
        c.*,
        LOWER(c.cancelled_by) AS cancelled_by,
        COALESCE(c.reason_category, c.cancellation_category) AS reason_category,
        COALESCE(c.reason, c.cancellation_reason) AS reason,
        COALESCE(c.status,
            CASE
                WHEN c.refund_completed = 1 THEN 'Refunded'
                WHEN c.refund_initiated = 1 THEN 'Approved'
                ELSE 'Pending'
            END
        ) AS status,
        COALESCE(c.refund_status,
            CASE
                WHEN c.refund_completed = 1 THEN 'completed'
                WHEN c.refund_initiated = 1 THEN 'initiated'
                ELSE 'pending'
            END
        ) AS refund_status,
        o.id as order_id,
        o.created_at as order_created_at,
        o.customer_name,
        o.customer_phone,
        NULL as customer_email,
        o.total_amount
    FROM order_cancellations c
    LEFT JOIN orders o ON c.order_id = o.id
    ORDER BY c.cancelled_at DESC";

    $stmt = $pdo->query($query);
    $cancellations = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Format order numbers
    foreach ($cancellations as &$cancellation) {
        $cancellation['order_number'] = generate_order_number($cancellation['order_id'], $cancellation['order_created_at']);
    }
    unset($cancellation); // Break reference

    // Calculate statistics
    $stats = [
        'customer_count' => 0,
        'admin_count' => 0,
        'system_count' => 0,
        'refunded_count' => 0,
        'rejected_count' => 0,
        'total_count' => count($cancellations)
    ];

    foreach ($cancellations as $cancellation) {
        // Count by source
        $cancelledBy = strtolower($cancellation['cancelled_by']);
        if ($cancelledBy === 'customer') {
            $stats['customer_count']++;
        } elseif ($cancelledBy === 'admin') {
            $stats['admin_count']++;
        } elseif ($cancelledBy === 'system') {
            $stats['system_count']++;
        }

        // Count by status
        $status = strtolower($cancellation['status']);
        if ($status === 'refunded') {
            $stats['refunded_count']++;
        } elseif ($status === 'rejected') {
            $stats['rejected_count']++;
        }
    }

    echo json_encode([
        'success' => true,
        'cancellations' => $cancellations,
        'stats' => $stats
    ]);

} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
}
?>
